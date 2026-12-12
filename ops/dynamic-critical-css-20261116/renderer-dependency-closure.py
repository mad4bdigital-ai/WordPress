#!/usr/bin/env python3
"""Static, read-only local renderer dependency observations; not certification."""
import ast, hashlib, json, re, sys
from pathlib import Path, PurePosixPath

ROOTS=('run-public-route-site-owned.py','bulk-postrelease-qa.py')
NAME=re.compile(r'(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+[.](?:py|js|sh)')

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
                if value and NAME.fullmatch(value):found.add((str(parent/value),'literal-path'))
            if isinstance(n,ast.Call):
                fn=call_name(n.func)
                if fn=='browser' and len(n.args)>=5:
                    value=literal(n.args[4])
                    if value and NAME.fullmatch(value):found.add(('tools/'+value,'browser-call'))
                if fn=='module' and n.args:
                    value=literal(n.args[0])
                    if value and NAME.fullmatch(value):found.add((str(parent/value),'module-call'))
    elif path.endswith('.js'):
        # Conservative literal CommonJS observations, not a full JS parser.
        for value in re.findall(r"require\s*\(\s*['\"]([.]/[A-Za-z0-9_/-]+(?:[.]js)?)['\"]\s*\)",source):
            target=str(parent/(value[2:] if value.endswith('.js') else value[2:]+'.js'))
            if NAME.fullmatch(target):found.add((target,'relative-require'))
    return found

def checked_file(root,name):
    if not isinstance(name,str) or not NAME.fullmatch(name):raise ValueError('invalid-local-dependency')
    path=root
    for part in PurePosixPath(name).parts:
        path=path/part
        if path.is_symlink():return None
    if not path.is_file() or path.stat().st_size==0:return None
    return path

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
    scanned={};missing=set();errors={}
    while known-set(scanned)-missing-set(errors):
        name=min(known-set(scanned)-missing-set(errors));p=checked_file(root,name)
        if p is None:missing.add(name);continue
        try:
            raw=p.read_bytes();refs=local_refs(name,raw.decode('utf-8'))
        except (OSError,UnicodeError,SyntaxError) as e:
            errors[name]=type(e).__name__;continue
        scanned[name]=hashlib.sha256(raw).hexdigest()
        for target,kind in refs:
            edges.add((name,target,kind));known.add(target)
    return {'contract':'mad4b.renderer.static-local-dependency-observation.v1',
            'entrypoints':list(ROOTS),'historical_direct_total':len(historical_names),
            'observed_total':len(known),'additional_observed':sorted(known-historical_names-set(ROOTS)),
            'scanned_sha256':scanned,'missing':sorted(missing),'scan_errors':errors,
            'edges':[{'caller':a,'dependency':b,'kind':c} for a,b,c in sorted(edges)],
            'observed_files_present':not missing and not errors,
            'recursive_complete':False,'deployment_ready':False,
            'limitations':['literal local paths only','JS require observations are lexical','dynamic references and external runtime dependencies not proven']}

if __name__=='__main__':
    if len(sys.argv)!=2:raise SystemExit('usage: renderer-dependency-closure.py RENDERER_ROOT')
    print(json.dumps(report(Path(sys.argv[1])),sort_keys=True))
