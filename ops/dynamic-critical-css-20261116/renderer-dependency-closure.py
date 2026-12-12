#!/usr/bin/env python3
"""Static, read-only local renderer dependency observations; not certification."""
import ast, hashlib, json, re, sys
from pathlib import Path, PurePosixPath

ROOTS=('run-public-route-site-owned.py','bulk-postrelease-qa.py')
CODE_NAME=re.compile(r'(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+[.](?:py|js|sh)')
NAME=re.compile(r'(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+[.](?:py|js|sh|json)')

def literal(node):
    return node.value if isinstance(node,ast.Constant) and isinstance(node.value,str) else None

def call_name(node):
    return node.id if isinstance(node,ast.Name) else node.attr if isinstance(node,ast.Attribute) else None

def local_refs(path,source):
    parent=PurePosixPath(path).parent
    found=set()
    if path.endswith('.py'):
        tree=ast.parse(source,filename=path)
        for n in ast.walk(tree):
            if isinstance(n,ast.BinOp) and isinstance(n.op,ast.Div):
                value=literal(n.right)
                if value and CODE_NAME.fullmatch(value):found.add((str(parent/value),'literal-path'))
            if isinstance(n,ast.Call):
                fn=call_name(n.func)
                if fn=='browser' and len(n.args)>=5:
                    value=literal(n.args[4])
                    if value and CODE_NAME.fullmatch(value):found.add(('tools/'+value,'browser-call'))
                if fn=='module' and n.args:
                    value=literal(n.args[0])
                    if value and CODE_NAME.fullmatch(value):found.add((str(parent/value),'module-call'))
    elif path.endswith('.js'):
        # Conservative literal CommonJS observations, not a full JS parser.
        for value in re.findall(r"require\s*\(\s*['\"]([.]/[A-Za-z0-9_/-]+(?:[.](?:js|json))?)['\"]\s*\)",source):
            target=str(parent/(value[2:] if value.endswith(('.js','.json')) else value[2:]+'.js'))
            if NAME.fullmatch(target):found.add((target,'relative-require'))
    elif path.endswith('.json'):
        json.loads(source)
    return found

def checked_file(root,name):
    if not isinstance(name,str) or not NAME.fullmatch(name):raise ValueError('invalid-local-dependency')
    path=root
    for part in PurePosixPath(name).parts:
        path=path/part
        if path.is_symlink():return None
    if not path.is_file() or path.stat().st_size==0:return None
    return path

def recovery_observation(root):
    name='renderer-source-recovery-observation.json'
    file=root/name
    if not file.exists() and not file.is_symlink():return None
    if checked_file(root,name) is None:raise ValueError('invalid-recovery-observation')
    doc=json.loads(file.read_text())
    if (doc.get('contract')!='mad4b.renderer.source-recovery-observation.v1'
        or doc.get('source_roles')!=['central','wayfa']
        or not isinstance(doc.get('files'),list)
        or not isinstance(doc.get('additional_entrypoints'),list)
        or not isinstance(doc.get('data_dependencies'),list)):
        raise ValueError('invalid-recovery-observation')
    seen=set();items=[]
    for row in doc['files']:
        name=row.get('path')
        if not isinstance(name,str) or not CODE_NAME.fullmatch(name) or name in seen:
            raise ValueError('invalid-recovery-file')
        seen.add(name);sources=row.get('sources')
        if not isinstance(sources,dict) or set(sources)!={'central','wayfa'}:
            raise ValueError('invalid-recovery-source-roles')
        for value in sources.values():
            if (not isinstance(value,dict) or set(value)!={'bytes','sha256'}
                or type(value['bytes']) is not int or value['bytes']<=0
                or not isinstance(value['sha256'],str) or not re.fullmatch('[a-f0-9]{64}',value['sha256'])):
                raise ValueError('invalid-recovery-source-identity')
        relation='identical' if sources['central']==sources['wayfa'] else 'different'
        if row.get('relation')!=relation:raise ValueError('invalid-recovery-relation')
        candidate=checked_file(root,name)
        current=hashlib.sha256(candidate.read_bytes()).hexdigest() if candidate else None
        matches=[role for role,value in sources.items() if value['sha256']==current]
        items.append({'path':name,'relation':relation,'candidate_sha256':current,
                      'matches_observed_sources':sorted(matches),'source_recovery_proven':False})
    for name in doc['additional_entrypoints']:
        if name not in seen:raise ValueError('invalid-recovery-entrypoint')
    for edge in doc['data_dependencies']:
        if (not CODE_NAME.fullmatch(edge.get('caller','')) or not NAME.fullmatch(edge.get('dependency',''))
            or not edge['dependency'].endswith('.json')):
            raise ValueError('invalid-recovery-data-edge')
    return {'entrypoints':doc['additional_entrypoints'],'data_dependencies':doc['data_dependencies'],
            'files':items,'observed_on':doc.get('observed_on'),'authorizing':False}

def report(root):
    root=Path(root)
    if root.is_symlink() or not root.is_dir():raise ValueError('invalid-renderer-root')
    manifest=root/'site-owned-runner-direct-dependencies.json'
    if manifest.is_symlink():raise ValueError('invalid-inventory')
    historical=json.loads(manifest.read_text())
    if historical.get('contract')!='mad4b.site-owned-renderer.direct-dependency-observation.v1':raise ValueError('invalid-inventory')
    edges=set();known=set(ROOTS)
    for row in historical['dependencies']:
        name=row['dependency'];caller=row.get('caller',ROOTS[0])
        if not NAME.fullmatch(name) or caller not in ROOTS:raise ValueError('invalid-inventory-edge')
        edges.add((caller,name,'historical-direct'));known.add(name)
    historical_names=known-set(ROOTS)
    recovery=recovery_observation(root)
    entrypoints=set(ROOTS)
    if recovery is not None:
        entrypoints.update(recovery['entrypoints'])
        known.update(entrypoints)
        known.update(row['path'] for row in recovery['files'])
        for row in recovery['data_dependencies']:
            caller,target=row['caller'],row['dependency']
            known.update((caller,target));edges.add((caller,target,'declared-data-dependency'))
    scanned={};missing=set();errors={}
    while known-set(scanned)-missing-set(errors):
        name=min(known-set(scanned)-missing-set(errors));p=checked_file(root,name)
        if p is None:missing.add(name);continue
        try:
            raw=p.read_bytes();refs=local_refs(name,raw.decode('utf-8'))
        except (OSError,UnicodeError,SyntaxError,json.JSONDecodeError) as e:
            errors[name]=type(e).__name__;continue
        scanned[name]=hashlib.sha256(raw).hexdigest()
        for target,kind in refs:
            edges.add((name,target,kind));known.add(target)
    return {'contract':'mad4b.renderer.static-local-dependency-observation.v1',
            'entrypoints':sorted(entrypoints),'source_recovery_observation':recovery,'historical_direct_total':len(historical_names),
            'observed_total':len(known),'additional_observed':sorted(known-historical_names-set(ROOTS)),
            'scanned_sha256':scanned,'missing':sorted(missing),'scan_errors':errors,
            'edges':[{'caller':a,'dependency':b,'kind':c} for a,b,c in sorted(edges)],
            'observed_files_present':not missing and not errors,
            'recursive_complete':False,'deployment_ready':False,
            'limitations':['literal local paths only','JS require observations are lexical','dynamic references and external runtime dependencies not proven']}

if __name__=='__main__':
    if len(sys.argv)!=2:raise SystemExit('usage: renderer-dependency-closure.py RENDERER_ROOT')
    print(json.dumps(report(Path(sys.argv[1])),sort_keys=True))
