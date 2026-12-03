#!/usr/bin/env python3
"""Read-only, top-level reconciliation source observations, not ownership claims."""
import argparse
import ast
from collections import Counter, defaultdict
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess

SUFFIXES={'.py','.php','.sh','.js'}
MAX_FILE=8*1024*1024

def blob_id(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()

def read_stable(path):
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK),'rb') as stream:
        before=os.fstat(stream.fileno())
        if not stat.S_ISREG(before.st_mode) or before.st_size>MAX_FILE:
            raise ValueError('NOT_BOUNDED_REGULAR_FILE')
        data=stream.read(MAX_FILE+1)
        after=os.fstat(stream.fileno())
    key=lambda s:(s.st_dev,s.st_ino,s.st_size,s.st_mtime_ns,s.st_ctime_ns)
    if len(data)!=before.st_size or key(before)!=key(after) or key(after)!=key(path.stat(follow_symlinks=False)):
        raise ValueError('SOURCE_CHANGED_DURING_READ')
    return data

def git_inventory(repo,head):
    if not re.fullmatch(r'[a-f0-9]{40}',head):
        raise ValueError('EXACT_GIT_COMMIT_REQUIRED')
    def git(*args):
        return subprocess.check_output(['git','-C',str(repo),*args],timeout=30)
    if git('rev-parse','--show-object-format').decode().strip()!='sha1':
        raise ValueError('UNSUPPORTED_GIT_OBJECT_FORMAT')
    if git('rev-parse',head+'^{commit}').decode().strip()!=head:
        raise ValueError('EXACT_GIT_COMMIT_REQUIRED')
    by_name=defaultdict(list);by_blob=defaultdict(list)
    for entry in git('ls-tree','-r','-z',head).split(b'\0'):
        if not entry:continue
        meta,path=entry.split(b'\t',1)
        mode,kind,oid=meta.decode('ascii').split()
        path=path.decode('utf-8')
        if mode not in {'100644','100755'} or kind!='blob' or Path(path).suffix not in SUFFIXES:continue
        by_name[Path(path).name].append(path)
        by_blob[oid].append(path)
    return by_name,by_blob

def static_imports(data,local_modules):
    """Syntax only: do not import or execute any observed module."""
    tree=ast.parse(data)
    names=set()
    for node in ast.walk(tree):
        if isinstance(node,ast.Import):
            names.update(n.name.split('.')[0] for n in node.names)
        elif isinstance(node,ast.ImportFrom) and node.level==0 and node.module:
            names.add(node.module.split('.')[0])
    return sorted(local_modules[n] for n in names if n in local_modules)

DYNAMIC_CALLS={'importlib.import_module','__import__','importlib.util.spec_from_file_location',
               'runpy.run_path','runpy.run_module'}

def dynamic_import_observation(data,local_modules):
    """Recognize literal import targets and direct syntax; never run imports."""
    rows=[]
    for node in ast.walk(ast.parse(data)):
        if not isinstance(node,ast.Call):continue
        call=ast.unparse(node.func)
        if call not in DYNAMIC_CALLS:continue
        index=1 if call=='importlib.util.spec_from_file_location' else 0
        arg=node.args[index] if len(node.args)>index else None
        row={'call':call,'line':node.lineno,'state':'unresolved_expression'}
        if isinstance(arg,ast.Constant) and isinstance(arg.value,str):
            if call in {'runpy.run_path','importlib.util.spec_from_file_location'}:
                # An arbitrary absolute path or sibling path is not a local binding.
                name=arg.value
                if name in local_modules.values() and Path(name).name==name:
                    row.update(state='local_literal_candidate',local_file=name)
                else:row['state']='literal_outside_scope'
            elif arg.value in local_modules:
                row.update(state='local_literal_candidate',local_file=local_modules[arg.value])
            else:row['state']='literal_outside_scope'
        rows.append(row)
    return sorted(rows,key=lambda row:(row['line'],row['call']))

# Tokenize input as data; never evaluate PHP source or include its files.
PHP_TOKENIZER = r"""
$tokens=token_get_all(stream_get_contents(STDIN));
$out=[];
foreach($tokens as $i=>$token){
 if(!is_array($token)||!in_array($token[0],[T_INCLUDE,T_INCLUDE_ONCE,T_REQUIRE,T_REQUIRE_ONCE],true))continue;
 $parts=[];
 for($j=$i+1;$j<count($tokens)&&count($parts)<8;$j++){
  $t=$tokens[$j];
  if($t===';'){$parts[]=['end',';'];break;}
  if(is_array($t)&&in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
  $parts[]=is_array($t)?[token_name($t[0]),$t[1]]:['symbol',$t];
 }
 $out[]=['call'=>token_name($token[0]),'line'=>$token[2],'parts'=>$parts];
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""

def php_dependency_observation(data,local_files):
    proc=subprocess.run(['php','-n','-r',PHP_TOKENIZER],input=data,
                        capture_output=True,timeout=10,check=True)
    rows=[]
    for token in json.loads(proc.stdout):
        parts=token['parts']
        row={'call':token['call'],'line':token['line'],'state':'unresolved_expression'}
        # Only the exact __DIR__ . '/basename.php'; grammar establishes a
        # same-directory candidate. CWD, WP constants and dynamic expressions
        # are not equivalent to the observed source directory.
        if (len(parts)==4 and parts[0][0]=='T_DIR' and parts[1]==['symbol','.']
                and parts[2][0]=='T_CONSTANT_ENCAPSED_STRING' and parts[3]==['end',';']):
            match=re.fullmatch(r"/([a-zA-Z0-9_.-]+[.]php)",parts[2][1][1:-1])
            if match:
                name=match.group(1)
                row['state']='local_directory_candidate' if name in local_files else 'local_target_unobserved'
                if name in local_files:row['local_file']=name
        elif len(parts)==2 and parts[0][0]=='T_CONSTANT_ENCAPSED_STRING' and parts[1]==['end',';']:
            row['state']='literal_outside_directory_binding'
        rows.append(row)
    return rows

def dependency_graph(rows):
    """Observed local edges only; reverse traversal is cycle-safe."""
    nodes={r['file']:r for r in rows if 'sha256' in r}
    forward={name:set() for name in nodes}
    reverse={name:set() for name in nodes}
    for name,row in nodes.items():
        targets=set(row.get('local_static_imports',[]))
        targets.update(x['local_file'] for x in row.get('dynamic_import_observations',[])
                       if x['state']=='local_literal_candidate')
        targets.update(x['local_file'] for x in row.get('php_dependency_observations',[])
                       if x['state']=='local_directory_candidate')
        for target in targets & nodes.keys():
            forward[name].add(target);reverse[target].add(name)
    def closure(seed,edges):
        seen={seed};pending=[seed]
        while pending:
            for target in edges[pending.pop()]-seen:
                seen.add(target);pending.append(target)
        return sorted(seen-{seed})
    impact={}
    for name in sorted(nodes):
        dependencies=closure(name,forward)
        dependents=closure(name,reverse)
        impact[name]={'dependencies':dependencies,'dependents':dependents,
                      'test_candidates':sorted(n for n in [name,*dependents] if nodes[n]['role']=='test')}
    return {'node_count':len(nodes),'edge_count':sum(map(len,forward.values())),
            'coverage_complete':False,'selective_test_sufficiency_verified':False,
            'impact':impact}

def observe(root,repo,head,additional_sources=()):
    root=Path(root).absolute()
    if any(p.is_symlink() for p in [root,*root.parents]) or not root.is_dir():
        raise ValueError('UNSAFE_RUNTIME_ROOT')
    names,blobs=git_inventory(repo,head)
    indexes={'primary':(head,names,blobs)}
    for label,other_repo,other_head in additional_sources:
        if not re.fullmatch(r'[a-zA-Z0-9_-]{1,64}',label) or label in indexes:
            raise ValueError('DUPLICATE_OR_INVALID_SOURCE_LABEL')
        other_names,other_blobs=git_inventory(other_repo,other_head)
        indexes[label]=(other_head,other_names,other_blobs)
    def entries():
        return sorted(p.name for p in root.iterdir() if p.suffix in SUFFIXES)
    inventory=entries()
    modules={Path(n).stem:n for n in inventory if n.endswith('.py') and (root/n).is_file() and not (root/n).is_symlink()}
    rows=[]
    for name in inventory:
        path=root/name
        row={'file':name,'role':'test' if name.startswith('test_') else 'source','ownership_verified':False}
        if path.is_symlink():
            row.update(state='symlink_unobserved',dependency_state='unobserved');rows.append(row);continue
        try:
            data=read_stable(path)
        except (OSError,ValueError):
            row.update(state='file_unobserved',dependency_state='unobserved');rows.append(row);continue
        oid=blob_id(data);same_bytes=sorted(blobs.get(oid,[]));same_name=sorted(names.get(name,[]))
        state='exact_bytes_candidate' if same_bytes else 'same_name_different_bytes' if same_name else 'no_named_or_byte_candidate'
        row.update(state=state,sha256=hashlib.sha256(data).hexdigest(),git_blob_candidate=oid,
                   byte_candidates=same_bytes,name_candidates=same_name,dependency_state='unsupported_language')
        row['repository_candidates']=[]
        for label,(revision,source_names,source_blobs) in indexes.items():
            byte_paths=sorted(source_blobs.get(oid,[]))
            name_paths=sorted(source_names.get(name,[]))
            if byte_paths or name_paths:
                row['repository_candidates'].append({'source':label,'git_head':revision,
                    'byte_candidates':byte_paths,'name_candidates':name_paths})
        if path.suffix=='.py':
            try:
                row['local_static_imports']=static_imports(data,modules)
                row['dynamic_import_observations']=dynamic_import_observation(data,modules)
                row['dependency_state']='python_static_imports_only'
            except (SyntaxError,ValueError,UnicodeError):
                row['dependency_state']='parse_failed'
        elif path.suffix=='.php':
            try:
                row['php_dependency_observations']=php_dependency_observation(data,set(inventory))
                row['dependency_state']='php_tokenized_includes_only'
            except (OSError,ValueError,subprocess.SubprocessError):
                row['dependency_state']='php_tokenizer_unavailable_or_failed'
        rows.append(row)
    stable_membership=entries()==inventory
    duplicate_groups=defaultdict(list)
    for row in rows:
        if 'sha256' in row:duplicate_groups[row['sha256']].append(row['file'])
    dynamic=[item for row in rows for item in row.get('dynamic_import_observations',[])]
    graph=dependency_graph(rows)
    php_rows=[item for row in rows for item in row.get('php_dependency_observations',[])]
    return {'contract':'mad4b.reconciliation-runtime-source-observation.v1',
            'php_dependency_counts':dict(Counter(item['state'] for item in php_rows)),
            'dependency_graph':graph,
            'git_head':head,'scope':'top_level_code_and_tests_multiple_repositories' if additional_sources else 'top_level_code_and_tests_single_repository',
            'source_revisions':{label:entry[0] for label,entry in indexes.items()},
            'any_repository_byte_match_count':sum(any(c['byte_candidates'] for c in row.get('repository_candidates',[])) for row in rows),
            'any_repository_named_match_count':sum(any(c['name_candidates'] for c in row.get('repository_candidates',[])) for row in rows),
            'dynamic_import_counts':dict(Counter(item['state'] for item in dynamic)),
            'dynamic_import_syntax_counts':dict(Counter(item['call'] for item in dynamic)),
            'local_duplicate_byte_groups':[group for group in duplicate_groups.values() if len(group)>1],
            'dynamic_dependency_coverage_complete':False,
            'counts':dict(Counter(row['state'] for row in rows)),
            'role_counts':dict(Counter(row['role'] for row in rows)),
            'dependency_counts':dict(Counter(row['dependency_state'] for row in rows)),
            'static_local_edges':sum(len(row.get('local_static_imports',[])) for row in rows),
            'stable_membership_observed':stable_membership,
            'atomic_snapshot_verified':False,'ownership_verified':False,
            'runtime_execution_verified':False,'mutation_performed':False,'write_admitted':False,
            'files':rows}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--runtime-root',type=Path,required=True)
    parser.add_argument('--repo',type=Path,required=True)
    parser.add_argument('--head',required=True)
    parser.add_argument('--additional-source',nargs=3,action='append',default=[],metavar=('LABEL','REPO','HEAD'))
    parser.add_argument('--summary',action='store_true')
    args=parser.parse_args()
    report=observe(args.runtime_root,args.repo,args.head,args.additional_source)
    if args.summary:
        report.pop('files')
        report['dependency_graph'].pop('impact')
    print(json.dumps(report,sort_keys=True))
if __name__=='__main__':main()
