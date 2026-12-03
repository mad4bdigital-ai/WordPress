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

def observe(root,repo,head):
    root=Path(root).absolute()
    if any(p.is_symlink() for p in [root,*root.parents]) or not root.is_dir():
        raise ValueError('UNSAFE_RUNTIME_ROOT')
    names,blobs=git_inventory(repo,head)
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
        if path.suffix=='.py':
            try:
                row['local_static_imports']=static_imports(data,modules)
                row['dependency_state']='python_static_imports_only'
            except (SyntaxError,ValueError,UnicodeError):
                row['dependency_state']='parse_failed'
        rows.append(row)
    stable_membership=entries()==inventory
    return {'contract':'mad4b.reconciliation-runtime-source-observation.v1',
            'git_head':head,'scope':'top_level_code_and_tests_single_repository',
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
    parser.add_argument('--summary',action='store_true')
    args=parser.parse_args()
    report=observe(args.runtime_root,args.repo,args.head)
    if args.summary:report.pop('files')
    print(json.dumps(report,sort_keys=True))
if __name__=='__main__':main()
