#!/usr/bin/env python3
"""Read-only, top-level reconciliation source observations, not ownership claims."""
import argparse
import ast
from collections import Counter, defaultdict
from functools import lru_cache
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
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

class SourceContext:
    """Bounded lexical candidates. No filesystem resolution, imports or evaluation."""
    def __init__(self,tree):
        self.bindings={}
        writes=Counter(n.id for n in ast.walk(tree)
                       if isinstance(n,ast.Name) and isinstance(n.ctx,(ast.Store,ast.Del)))
        # A name bound in a nested scope or via an import is not a stable
        # module-level constant candidate.
        for n in ast.walk(tree):
            if isinstance(n,ast.arg):writes[n.arg]+=1
            elif isinstance(n,(ast.FunctionDef,ast.AsyncFunctionDef,ast.ClassDef)):writes[n.name]+=1
            elif isinstance(n,ast.alias):writes[n.asname or n.name.split('.')[0]]+=1
            elif isinstance(n,ast.ExceptHandler) and n.name:writes[n.name]+=1
            elif isinstance(n,(ast.MatchAs,ast.MatchStar)) and n.name:writes[n.name]+=1
            elif isinstance(n,ast.MatchMapping) and n.rest:writes[n.rest]+=1
        for n in tree.body:
            if isinstance(n,ast.Assign) and len(n.targets)==1 and isinstance(n.targets[0],ast.Name):
                name=n.targets[0].id
                if writes[name]==1:self.bindings[name]=(n.lineno,n.value)
            elif isinstance(n,ast.AnnAssign) and isinstance(n.target,ast.Name) and n.value is not None:
                name=n.target.id
                if writes[name]==1:self.bindings[name]=(n.lineno,n.value)

    def value(self,node,before,depth=0):
        if node is None or depth>12:return None
        def sub(n,at=before):return self.value(n,at,depth+1)
        if isinstance(node,ast.Constant) and isinstance(node.value,str):
            return node.value if len(node.value)<=4096 else None
        if isinstance(node,ast.Name):
            binding=self.bindings.get(node.id)
            return sub(binding[1],binding[0]) if binding and binding[0]<before else None
        if isinstance(node,ast.Attribute) and node.attr=='parent':
            base=node.value
            if isinstance(base,ast.Call) and not base.args and not base.keywords and isinstance(base.func,ast.Attribute) and base.func.attr=='resolve':
                base=base.func.value
            if (isinstance(base,ast.Call) and ast.unparse(base.func) in {'Path','pathlib.Path'}
                and len(base.args)==1 and not base.keywords and isinstance(base.args[0],ast.Name)
                and base.args[0].id=='__file__'):
                return ('source_directory',)
        if (isinstance(node,ast.Call) and ast.unparse(node.func) in {'Path','pathlib.Path'}
            and len(node.args)==1 and not node.keywords):
            value=sub(node.args[0])
            if isinstance(value,str) and value.startswith('/'):
                return ('absolute_base_unbound',)
        if isinstance(node,ast.BinOp) and isinstance(node.op,ast.Div):
            left,right=sub(node.left),sub(node.right)
            if left==('absolute_base_unbound',) and isinstance(right,str):
                return ('absolute_base_unbound',)
            if left==('source_directory',) and isinstance(right,str) and re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*',right):
                return ('source_directory',right)
        if isinstance(node,ast.Call) and ast.unparse(node.func)=='str' and len(node.args)==1 and not node.keywords:
            return sub(node.args[0])
        return None

    def argv_prefix(self,node,before,depth=0):
        if node is None or depth>12:return []
        if isinstance(node,(ast.List,ast.Tuple)):
            return list(node.elts[:3])
        if isinstance(node,ast.Name):
            binding=self.bindings.get(node.id)
            if binding and binding[0]<before:
                # Resolve only immutable tuples. A list may be appended to or
                # modified after its declaration without rebinding the name.
                if isinstance(binding[1],ast.Tuple):
                    return self.argv_prefix(binding[1],binding[0],depth+1)
            return []
        if isinstance(node,ast.BinOp) and isinstance(node.op,ast.Add):
            # A literal nonempty left prefix is retained even when the tail
            # is unknown. Never join through an unresolved leading sequence.
            if isinstance(node.left,(ast.List,ast.Tuple)):
                left=self.argv_prefix(node.left,before,depth+1)
                return left if left else self.argv_prefix(node.right,before,depth+1)
        return []

def dynamic_import_observation(data,local_modules):
    """Recognize literal import targets and direct syntax; never run imports."""
    rows=[]
    tree=ast.parse(data);context=SourceContext(tree)
    for node in ast.walk(tree):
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
        elif arg is not None:
            value=context.value(arg,node.lineno)
            if call in {'runpy.run_path','importlib.util.spec_from_file_location'} and isinstance(value,tuple) and len(value)==2 and value[0]=='source_directory':
                row['state']='local_context_candidate' if value[1] in local_modules.values() else 'local_context_target_unobserved'
                if value[1] in local_modules.values():row['local_file']=value[1]
            elif call in {'runpy.run_path','importlib.util.spec_from_file_location'} and value==('absolute_base_unbound',):
                row['state']='absolute_context_unbound'
            elif call not in {'runpy.run_path','importlib.util.spec_from_file_location'} and isinstance(value,str):
                row['state']='local_context_candidate' if value in local_modules else 'literal_outside_scope'
                if value in local_modules:row['local_file']=local_modules[value]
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

@lru_cache(maxsize=4)
def php_tokenizer_prefix(executable):
    # Keep the no-ini boundary. Some builds supply Tokenizer as a shared
    # extension rather than a built-in module. Discover that capability
    # once per executable, without running any observed source.
    prefix=(executable,'-n')
    probe='echo function_exists("token_get_all") ? "TOKENIZER_READY" : "TOKENIZER_MISSING";'
    result=subprocess.run([*prefix,'-r',probe],capture_output=True,timeout=10,check=True)
    if result.stdout==b'TOKENIZER_READY':
        return prefix
    if result.stdout!=b'TOKENIZER_MISSING':
        raise ValueError('PHP_TOKENIZER_PROBE_INVALID')
    prefix=(*prefix,'-d','extension=tokenizer')
    result=subprocess.run([*prefix,'-r',probe],capture_output=True,timeout=10,check=True)
    if result.stdout!=b'TOKENIZER_READY':
        raise ValueError('PHP_TOKENIZER_UNAVAILABLE')
    return prefix

def php_dependency_observation(data,local_files):
    executable=shutil.which('php')
    if not executable:
        raise FileNotFoundError('PHP_TOKENIZER_EXECUTABLE_MISSING')
    proc=subprocess.run([*php_tokenizer_prefix(executable),'-r',PHP_TOKENIZER],input=data,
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

PROCESS_CALLS={'subprocess.run','subprocess.Popen','subprocess.check_output',
               'subprocess.check_call','subprocess.call','os.system','os.popen'}
INTERPRETERS={'python':'python','python3':'python','php':'php','bash':'shell','sh':'shell','wp':'wpcli'}

def process_dependency_observation(data,local_files):
    """Classify direct argv syntax only; never retain or execute command text."""
    rows=[]
    tree=ast.parse(data);context=SourceContext(tree)
    for node in ast.walk(tree):
        if not isinstance(node,ast.Call):continue
        call=ast.unparse(node.func)
        if call not in PROCESS_CALLS:continue
        row={'call':call,'line':node.lineno,'state':'unresolved_process_expression'}
        arg=node.args[0] if node.args else next((k.value for k in node.keywords if k.arg=='args'),None)
        if call in {'os.system','os.popen'} or any(k.arg=='shell' and not
            (isinstance(k.value,ast.Constant) and k.value.value is False) for k in node.keywords):
            row['state']='shell_expression_unresolved'
        elif (prefix:=context.argv_prefix(arg,node.lineno)):
            first=prefix[0]
            executable=first.value if isinstance(first,ast.Constant) and isinstance(first.value,str) else None
            if ast.unparse(first)=='sys.executable':executable='python3'
            kind=INTERPRETERS.get(executable)
            if kind:
                row.update(interpreter=kind,state='interpreter_observed_target_unresolved')
                # A literal relative filename is only a candidate, not proof
                # of CWD, interpreter identity or actual execution.
                target=prefix[1] if len(prefix)>1 else None
                if isinstance(target,ast.Constant) and isinstance(target.value,str):
                    name=target.value
                    suffix={'python':'.py','php':'.php','shell':'.sh'}.get(kind)
                    if suffix and name.endswith(suffix) and Path(name).name==name:
                        row['state']='local_argv_candidate' if name in local_files else 'local_argv_target_unobserved'
                        if name in local_files:row['local_file']=name
                elif target is not None:
                    value=context.value(target,node.lineno)
                    suffix={'python':'.py','php':'.php','shell':'.sh'}.get(kind)
                    if (suffix and isinstance(value,tuple) and len(value)==2 and value[0]=='source_directory' and value[1].endswith(suffix)):
                        row['state']='local_context_argv_candidate' if value[1] in local_files else 'local_argv_target_unobserved'
                        if value[1] in local_files:row['local_file']=value[1]
            elif executable is not None:row['state']='other_executable_observed'
        rows.append(row)
    return sorted(rows,key=lambda row:(row['line'],row['call']))

def selective_test_plan(previous,current):
    """Use both graphs so deleting an edge cannot conceal old consumers."""
    old={r['file']:r for r in previous['files']}
    new={r['file']:r for r in current['files']}
    changed=sorted(n for n in old.keys()|new.keys()
                   if n not in old or n not in new or
                   old[n].get('sha256')!=new[n].get('sha256') or
                   not new[n].get('sha256'))
    tests=set();uncovered=[];removed_tests=set()
    for name in changed:
        candidates=set()
        for report in (previous,current):
            candidates.update(report['dependency_graph']['impact'].get(name,{}).get('test_candidates',[]))
        available={t for t in candidates if t in new and new[t].get('sha256') and new[t]['role']=='test'}
        tests.update(available);removed_tests.update(candidates-new.keys())
        if not available:uncovered.append(name)
    # File equality alone misses changes in observed edges, tokenizer results
    # and the externally supplied environment identity. Compare both graphs'
    # existing test fingerprints without treating a matching digest as PASS.
    old_fingerprints=previous['dependency_graph'].get('test_input_fingerprints',{})
    new_fingerprints=current['dependency_graph'].get('test_input_fingerprints',{})
    def observed_digest(index,name):
        row=index.get(name)
        value=row.get('observed_input_sha256') if isinstance(row,dict) else None
        return value if isinstance(value,str) and re.fullmatch(r'[a-f0-9]{64}',value) else None
    old_tests={n for n,r in old.items() if r.get('role')=='test'}
    new_tests={n for n,r in new.items() if r.get('role')=='test'}
    input_changes=[]
    for name in sorted(old_tests|new_tests):
        before=observed_digest(old_fingerprints,name)
        after=observed_digest(new_fingerprints,name)
        if name not in new_tests:
            state='REMOVED'
            removed_tests.add(name)
        elif name not in old_tests:
            state='NEW'
        elif not before or not after:
            state='OBSERVATION_UNAVAILABLE'
        elif before!=after:
            state='OBSERVED_INPUTS_CHANGED'
        else:
            state='MATCHING_OBSERVATION_ONLY'
        if state not in {'REMOVED','MATCHING_OBSERVATION_ONLY'} and new[name].get('sha256'):
            tests.add(name)
        input_changes.append({'test':name,'state':state,
                              'previous_observed_input_sha256':before,
                              'current_observed_input_sha256':after,
                              'result_reuse_authorized':False})
    return {'changed_files':changed,'test_candidates':sorted(tests),
            'test_input_changes':input_changes,
            'test_input_change_counts':dict(Counter(row['state'] for row in input_changes)),
            'result_reuse_authorized':False,
            'removed_test_candidates':sorted(removed_tests),'changes_without_test_candidate':uncovered,
            'baseline_atomic_snapshot_verified':previous.get('atomic_snapshot_verified') is True,
            'current_atomic_snapshot_verified':current.get('atomic_snapshot_verified') is True,
            'full_regression_required':True,'selective_test_sufficiency_verified':False,
            'tests_executed':False,'write_admitted':False}

def advisory_test_schedule(plan,current,duration_history=(),budget_ms=None):
    """Use observed timing history; never invent a duration or waive a test."""
    if budget_ms is not None and (type(budget_ms) is not int or budget_ms<1):
        raise ValueError('INVALID_TEST_SCHEDULE_BUDGET')
    tests={r['file']:r for r in current['files'] if r.get('role')=='test'}
    affected=set(plan['test_candidates'])
    changed=set(plan['changed_files'])
    graph=current['dependency_graph']
    samples=defaultdict(list);ignored=0
    for sample in duration_history:
        if not isinstance(sample,dict):
            raise ValueError('INVALID_TEST_DURATION_SAMPLE')
        name=sample.get('test');value=sample.get('duration_ms')
        if not isinstance(name,str) or type(value) is not int or value<1:
            raise ValueError('INVALID_TEST_DURATION_SAMPLE')
        fingerprint=graph.get('test_input_fingerprints',{}).get(name,{}).get('observed_input_sha256')
        if (name not in tests or not fingerprint or sample.get('observed_input_sha256')!=fingerprint
                or sample.get('complete') is not True):
            ignored+=1;continue
        samples[name].append(value)
    # Upper median of matching measurements, not a constant fallback.
    estimates={name:sorted(values)[len(values)//2] for name,values in samples.items()}
    budget_source='explicit_time_budget' if budget_ms is not None else 'longest_observed_estimate'
    if budget_ms is None:
        budget_ms=max(estimates.values(),default=None)
        if budget_ms is None:budget_source='measurement_required'
    rows=[]
    for name,row in sorted(tests.items()):
        inputs={name,*graph['impact'].get(name,{}).get('dependencies',[])}
        rows.append({'test':name,'affected_candidate':name in affected,
                     'changed_input_count':len(inputs&changed),
                     'estimated_duration_ms':estimates.get(name),
                     'matching_sample_count':len(samples[name]),
                     'source_observed':bool(row.get('sha256'))})
    rows.sort(key=lambda r:(not r['affected_candidate'],-r['changed_input_count'],
                            r['estimated_duration_ms'] is not None,
                            r['estimated_duration_ms'] or 0,r['test']))
    batches=[];blocked=[]
    for row in rows:
        if not row['source_observed']:
            blocked.append(row);continue
        cost=row['estimated_duration_ms']
        if cost is None:
            batches.append({'tests':[row['test']],'estimated_duration_ms':None,
                            'over_budget':None,'measurement_required':True})
            continue
        if (not batches or batches[-1]['measurement_required'] or
                batches[-1]['estimated_duration_ms']+cost>budget_ms):
            batches.append({'tests':[],'estimated_duration_ms':0,'measurement_required':False})
        batch=batches[-1]
        batch['tests'].append(row['test'])
        batch['estimated_duration_ms']+=cost
        batch['over_budget']=batch['estimated_duration_ms']>budget_ms
    return {'contract':'mad4b.advisory-test-schedule.v1','budget_ms':budget_ms,
            'budget_source':budget_source,'test_count':len(rows),
            'ordered_tests':rows,'batches':batches,'blocked_tests':blocked,
            'ignored_timing_sample_count':ignored,
            'measurement_required_count':sum(b['measurement_required'] for b in batches),
            'full_regression_required':True,'resource_capacity_verified':False,
            'duration_estimates_verified':False,'tests_executed':False,
            'result_reuse_authorized':False,'authorizing':False}


def source_role(name):
    return 'test' if name.startswith('test_') or name.endswith(('_test.py','_test.php')) else 'source'

def source_read_observations(data,local_files):
    """Recognize bounded read_text/read_bytes sibling paths in test syntax.

    These are test input candidates, not evidence that a test executed or
    that all branches of a loop were reached.
    """
    tree=ast.parse(data);context=SourceContext(tree)
    parents={child:parent for parent in ast.walk(tree) for child in ast.iter_child_nodes(parent)}
    rows=[]
    def candidates(node,before,call):
        if isinstance(node,ast.Call) and isinstance(node.func,ast.Attribute) and node.func.attr=='with_name':
            base=node.func.value
            if (isinstance(base,ast.Call) and ast.unparse(base.func) in {'Path','pathlib.Path'}
                and len(base.args)==1 and not base.keywords and ast.unparse(base.args[0])=='__file__'
                and len(node.args)==1 and not node.keywords):
                value=context.value(node.args[0],before)
                if isinstance(value,str):return [value]
        value=context.value(node,before)
        if isinstance(value,tuple) and len(value)==2 and value[0]=='source_directory':
            return [value[1]]
        if isinstance(node,ast.BinOp) and isinstance(node.op,ast.Div) and isinstance(node.right,ast.Name):
            if context.value(node.left,before)!=('source_directory',):return []
            # A directly enclosing finite literal for-loop is a bounded
            # candidate; never evaluate its body or arbitrary expressions.
            parent=parents.get(call)
            while parent is not None:
                if isinstance(parent,(ast.FunctionDef,ast.AsyncFunctionDef,ast.Lambda,ast.ClassDef)):break
                if isinstance(parent,ast.For) and isinstance(parent.target,ast.Name) and parent.target.id==node.right.id:
                    if not isinstance(parent.iter,(ast.List,ast.Tuple)) or len(parent.iter.elts)>64:return []
                    if any(not isinstance(x,ast.Constant) or not isinstance(x.value,str) for x in parent.iter.elts):return []
                    if any(isinstance(x,ast.Name) and x.id==node.right.id and isinstance(x.ctx,(ast.Store,ast.Del))
                           and x is not parent.target for x in ast.walk(parent)):return []
                    return [x.value for x in parent.iter.elts]
                parent=parents.get(parent)
        return []
    for node in ast.walk(tree):
        if not isinstance(node,ast.Call) or not isinstance(node.func,ast.Attribute) or node.func.attr not in {'read_text','read_bytes'}:continue
        for name in candidates(node.func.value,node.lineno,node):
            if name in local_files and Path(name).name==name:
                rows.append({'line':node.lineno,'call':node.func.attr,'state':'local_source_read_candidate','local_file':name})
    return sorted(rows,key=lambda row:(row['line'],row['local_file'],row['call']))

def import_context_observations(data,local_modules):
    tree=ast.parse(data)
    parents={child:parent for parent in ast.walk(tree) for child in ast.iter_child_nodes(parent)}
    result=[]
    for node in ast.walk(tree):
        names=[]
        if isinstance(node,ast.Import):names=[n.name.split('.')[0] for n in node.names]
        elif isinstance(node,ast.ImportFrom) and node.level==0 and node.module:names=[node.module.split('.')[0]]
        if not names:continue
        scope='module_or_class_context'
        parent=parents.get(node)
        while parent is not None:
            if isinstance(parent,(ast.FunctionDef,ast.AsyncFunctionDef,ast.Lambda)):
                scope='function_local';break
            parent=parents.get(parent)
        for name in names:
            if name in local_modules:result.append({'local_file':local_modules[name],'line':node.lineno,'scope':scope})
    return sorted(result,key=lambda row:(row['line'],row['local_file']))

def canonical_sha256(value):
    return hashlib.sha256(json.dumps(value,sort_keys=True,separators=(',',':'),
                                     ensure_ascii=False).encode('utf-8')).hexdigest()

def component_groups(nodes,forward,reverse,impact):
    """Weak components and mutual reachability are topology, not ownership."""
    remaining=set(nodes);groups=[]
    while remaining:
        seed=min(remaining);seen={seed};pending=[seed]
        while pending:
            name=pending.pop()
            for target in (forward[name]|reverse[name])-seen:
                seen.add(target);pending.append(target)
        remaining-=seen
        members=sorted(seen)
        groups.append({'group_id':canonical_sha256(members),'members':members,
                       'source_count':sum(nodes[n]['role']=='source' for n in members),
                       'test_count':sum(nodes[n]['role']=='test' for n in members),
                       'internal_edges':sum(len(forward[n]) for n in members),
                       'ownership_verified':False})
    groups.sort(key=lambda row:(-len(row['members']),row['members'][0]))
    remaining=set(nodes);cycles=[]
    while remaining:
        seed=min(remaining)
        mutual={seed}|(set(impact[seed]['dependencies'])&set(impact[seed]['dependents']))
        remaining-=mutual
        if len(mutual)>1 or seed in forward[seed]:
            cycles.append(sorted(mutual))
    return {'connected_groups':groups,'cyclic_groups':cycles,
            'component_count':len(groups),'isolated_node_count':sum(len(g['members'])==1 and not g['internal_edges'] for g in groups),
            'largest_group_size':len(groups[0]['members']) if groups else 0,
            'cyclic_group_count':len(cycles),'cyclic_node_count':sum(map(len,cycles)),
            'source_without_test_candidate_count':sum(nodes[n]['role']=='source' and not impact[n]['test_candidates'] for n in nodes)}

def test_input_fingerprints(nodes,forward,impact,environment_sha256=None):
    """Advisory identity of observed test inputs, never a cached PASS receipt."""
    if environment_sha256 is not None and not re.fullmatch(r'[a-f0-9]{64}',environment_sha256):
        raise ValueError('INVALID_TEST_ENVIRONMENT_DIGEST')
    result={}
    for name,row in sorted(nodes.items()):
        if row['role']!='test':continue
        closure=sorted({name,*impact[name]['dependencies']})
        inputs=[{'file':n,'sha256':nodes[n]['sha256'],
                 'dependencies':sorted(forward[n]),
                 'dependency_state':nodes[n].get('dependency_state'),
                 'dynamic_import_observations':nodes[n].get('dynamic_import_observations',[]),
                 'php_dependency_observations':nodes[n].get('php_dependency_observations',[]),
                 'process_dependency_observations':nodes[n].get('process_dependency_observations',[]),
                 'source_read_observations':nodes[n].get('source_read_observations',[]),
                 'import_context_observations':nodes[n].get('import_context_observations',[])}
                for n in closure]
        identity={'contract':'mad4b.observed-test-inputs.v1','test':name,
                  'environment_sha256':environment_sha256,'inputs':inputs}
        result[name]={'observed_input_sha256':canonical_sha256(identity),'input_count':len(inputs),
                      'environment_digest_supplied':environment_sha256 is not None,
                      'environment_verified':False,'coverage_complete':False,
                      'result_reuse_authorized':False}
    return result

def dependency_graph(rows,environment_sha256=None):
    """Observed local edges only; reverse traversal is cycle-safe."""
    nodes={r['file']:r for r in rows if 'sha256' in r}
    forward={name:set() for name in nodes}
    reverse={name:set() for name in nodes}
    for name,row in nodes.items():
        targets=set(row.get('local_static_imports',[]))
        targets.update(x['local_file'] for x in row.get('dynamic_import_observations',[])
                       if x['state'] in {'local_literal_candidate','local_context_candidate'})
        targets.update(x['local_file'] for x in row.get('php_dependency_observations',[])
                       if x['state']=='local_directory_candidate')
        targets.update(x['local_file'] for x in row.get('process_dependency_observations',[])
                       if x['state'] in {'local_argv_candidate','local_context_argv_candidate'})
        targets.update(x['local_file'] for x in row.get('source_read_observations',[])
                       if x['state']=='local_source_read_candidate')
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
    groups=component_groups(nodes,forward,reverse,impact)
    fingerprints=test_input_fingerprints(nodes,forward,impact,environment_sha256)
    cycle_import_context=[]
    for group in groups['cyclic_groups']:
        members=set(group)
        for name in group:
            for item in nodes[name].get('import_context_observations',[]):
                if item['local_file'] in members:cycle_import_context.append({'file':name,**item})
    ranked=sorted(nodes,key=lambda name:(-len(impact[name]['dependents']),name))
    hubs=[{'file':name,'dependent_count':len(impact[name]['dependents']),
           'test_candidate_count':len(impact[name]['test_candidates'])} for name in ranked[:15]]

    return {'node_count':len(nodes),'edge_count':sum(map(len,forward.values())),
            'component_groups':groups,'test_input_fingerprints':fingerprints,
            'cycle_import_context':cycle_import_context,'impact_hubs':hubs,
            'coverage_complete':False,'selective_test_sufficiency_verified':False,
            'impact':impact}

def observe(root,repo,head,additional_sources=(),environment_sha256=None):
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
        row={'file':name,'role':source_role(name),'ownership_verified':False}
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
                row['import_context_observations']=import_context_observations(data,modules)
                if row['role']=='test':row['source_read_observations']=source_read_observations(data,set(inventory))
                row['dynamic_import_observations']=dynamic_import_observation(data,modules)
                row['process_dependency_observations']=process_dependency_observation(data,set(inventory))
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
    graph=dependency_graph(rows,environment_sha256)
    process_rows=[item for row in rows for item in row.get('process_dependency_observations',[])]
    php_rows=[item for row in rows for item in row.get('php_dependency_observations',[])]
    return {'contract':'mad4b.reconciliation-runtime-source-observation.v1',
            'process_dependency_counts':dict(Counter(item['state'] for item in process_rows)),
            'process_interpreter_counts':dict(Counter(item['interpreter'] for item in process_rows if 'interpreter' in item)),
            'test_source_read_candidate_count':sum(len(row.get('source_read_observations',[])) for row in rows),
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
    parser.add_argument('--baseline',type=Path,help='Previous full observation for advisory test planning')
    parser.add_argument('--test-environment-sha256',help='External advisory environment digest; not verified by this tool')
    parser.add_argument('--schedule-budget-ms',type=int,help='Advisory batch time budget; requires --baseline')
    parser.add_argument('--test-duration-history',type=Path,help='JSON list of completed fingerprint-bound timing observations')
    parser.add_argument('--summary',action='store_true')
    args=parser.parse_args()
    report=observe(args.runtime_root,args.repo,args.head,args.additional_source,args.test_environment_sha256)
    if args.baseline:
        previous=json.loads(args.baseline.read_text())
        if previous.get('contract')!=report['contract']:
            raise ValueError('BASELINE_CONTRACT_MISMATCH')
        report['selective_test_plan']=selective_test_plan(previous,report)
    if args.baseline:
        history=json.loads(args.test_duration_history.read_text()) if args.test_duration_history else []
        if not isinstance(history,list):raise ValueError('INVALID_TEST_DURATION_HISTORY')
        report['advisory_test_schedule']=advisory_test_schedule(report['selective_test_plan'],report,history,args.schedule_budget_ms)
    elif args.schedule_budget_ms is not None or args.test_duration_history:
        parser.error('test scheduling requires --baseline')
    if args.summary:
        report.pop('files')
        report['dependency_graph'].pop('impact')
        graph=report['dependency_graph']
        graph['fingerprinted_test_count']=len(graph.pop('test_input_fingerprints'))
        graph['component_groups'].pop('connected_groups')
        graph['component_groups'].pop('cyclic_groups')
    print(json.dumps(report,sort_keys=True))
if __name__=='__main__':main()
