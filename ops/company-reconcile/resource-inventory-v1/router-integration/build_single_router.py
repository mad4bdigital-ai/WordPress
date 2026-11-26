"""Deterministic packaging only; no deployment or policy changes."""
import ast,hashlib,json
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

if __name__=='__main__':
    print(build().decode(),end='')
