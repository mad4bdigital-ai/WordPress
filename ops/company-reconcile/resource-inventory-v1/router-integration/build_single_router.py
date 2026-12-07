"""Deterministic packaging only; no deployment or policy changes."""
import argparse,ast,hashlib,json
from pathlib import Path

HERE=Path(__file__).resolve().parent
def sha(data):return hashlib.sha256(data).hexdigest()

def build(root=HERE):
    manifest=json.loads((root/'manifest.json').read_text())
    router=(root/'router.py').read_bytes()
    provider=(root/'pinned_resource_provider.py').read_bytes()
    probe=(root.parent/'inventory-read.php').read_bytes()
    database_probe=(root/'database-inventory-read.php').read_bytes()
    for data,key in ((router,'candidate_router_sha256'),(provider,'provider_sha256'),(probe,'probe_sha256'),(database_probe,'database_probe_sha256')):
        if sha(data)!=manifest[key]:raise ValueError('SOURCE_COMPONENT_DIGEST_DRIFT:'+key)
    if not probe.startswith(b'<?php') or len(probe)>98304:
        raise ValueError('PROBE_FORMAT_INVALID')
    module=ast.parse(provider.decode())
    names=set()
    for stmt in module.body:
        if isinstance(stmt,ast.FunctionDef):names.add(stmt.name)
        elif isinstance(stmt,ast.Assign):
            for name in stmt.targets:
                if not isinstance(name,ast.Name):raise ValueError('UNSUPPORTED_PROVIDER_ASSIGNMENT')
                names.add(name.id)
        elif not isinstance(stmt,(ast.Import,ast.Expr)):
            raise ValueError('UNSUPPORTED_PROVIDER_STATEMENT')
    class Namespace(ast.NodeTransformer):
        def visit_FunctionDef(self,node):
            if node.name in names:node.name='_resource_'+node.name
            return self.generic_visit(node)
        def visit_Name(self,node):
            if node.id in names:node.id='_resource_'+node.id
            return node
    block=ast.unparse(Namespace().visit(module))
    s=router.decode()
    start=s.index('def root_resource_probe():')
    end=s.index('def native_registration_status():',start)
    prior=s[start:end]
    owner_start=prior.index('def resource_inventory_owner():')
    owner_end=prior.index('def resource_inventory_status(',owner_start)
    owner=prior[owner_start:owner_end]
    replacement=('\n# Generated provider; canonical source digests: '+sha(provider)+' / '+sha(probe)+'\n'
        +block+'\n\n_RESOURCE_PROBE='+repr(probe)+'\n\n'
        +'def root_resource_probe():\n    return _RESOURCE_PROBE\n\n'
        +owner+'\ndef resource_inventory_status(target):\n'
        +'    return _resource_status(resource_inventory_owner(),target)\n\n'
        +'def resource_inventory(target):\n'
        +'    return _resource_read(resource_inventory_owner(),target)\n\n')
    db_owner_start=prior.index('def database_inventory_owner():')
    db_owner_end=prior.index('def database_inventory_status(',db_owner_start)
    replacement+=('\n_DATABASE_PROBE='+repr(database_probe)+'\n\n'
        +'def root_database_probe():\n    return _DATABASE_PROBE\n\n'
        +prior[db_owner_start:db_owner_end]
        +'def database_inventory_status(target):\n'
        +'    return _resource_database_status(database_inventory_owner(),target)\n\n'
        +'def database_inventory(target):\n'
        +'    return _resource_database_read(database_inventory_owner(),target)\n\n')
    result=(s[:start]+replacement+s[end:]).encode()
    compile(result,'router.single.py','exec')
    return result

def verify(root=HERE):
    """Check all declared source files and reproducible output without writing."""
    root=Path(root).resolve()
    manifest=json.loads((root/'manifest.json').read_text())
    prefix='ops/company-reconcile/resource-inventory-v1/'
    components={
        'router.py':('router-integration/router.py','candidate_router_sha256'),
        'pinned_resource_provider.py':('router-integration/pinned_resource_provider.py','provider_sha256'),
        'inventory-read.php':('inventory-read.php','probe_sha256'),
        'database-inventory-read.php':('router-integration/database-inventory-read.php','database_probe_sha256'),
    }
    rows=manifest['release_source_files']
    if not isinstance(rows,list) or len(rows)!=len(components):
        raise ValueError('RELEASE_COMPONENT_INVENTORY_INVALID')
    seen=set()
    for row in rows:
        target=row.get('target')
        if target not in components or target in seen:
            raise ValueError('RELEASE_COMPONENT_INVENTORY_INVALID')
        seen.add(target)
        relative,key=components[target]
        if row.get('source')!=prefix+relative or row.get('sha256')!=manifest[key]:
            raise ValueError('RELEASE_COMPONENT_DECLARATION_DRIFT:'+target)
        if sha((root.parent/relative).read_bytes())!=row['sha256']:
            raise ValueError('SOURCE_COMPONENT_DIGEST_DRIFT:'+key)
    output=manifest['single_file_release']
    if output.get('source')!=prefix+'router-integration/router.single.py' or output.get('target')!='router.py':
        raise ValueError('GENERATED_COMPONENT_DECLARATION_DRIFT')
    data=build(root)
    if data!=(root/'router.single.py').read_bytes():
        raise ValueError('GENERATED_COMPONENT_BYTES_DRIFT')
    if sha(data)!=output.get('sha256'):
        raise ValueError('GENERATED_COMPONENT_DIGEST_DRIFT')
    return {'contract':'mad4b.generated-router-source-parity.v1','verified_source_files':len(seen),
            'verified_generated_files':1,'generated_sha256':sha(data),'valid':True,
            'publication_authorized':False}

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check',action='store_true',help='Verify source and generated bytes without changing files.')
    args=parser.parse_args()
    if args.check:
        print(json.dumps(verify(),sort_keys=True))
    else:
        print(build().decode(),end='')
