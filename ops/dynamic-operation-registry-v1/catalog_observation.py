#!/usr/bin/env python3
"""Read-only catalogue projection of the installed first-party registry."""
import json
import os
from pathlib import Path
import sys
import subprocess
import tempfile
import time

ROOT = Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
OUTPUT = Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/runtime/native-ability-authority/native-host-catalog.json')
CONTRACT = 'mad4b.native-host-catalog-observation.v1'

def observe(registry):
    rows = [
        {'operation_id': name, 'provider': m['provider'], 'version': m['version']}
        for name, m in sorted(registry.manifests.items())
    ]
    return {'contract': CONTRACT, 'state': 'OBSERVED_FIRST_PARTY_REGISTRY',
            'observed_at': int(time.time()), 'count': len(rows), 'operations': rows,
            'authorizing': False, 'execution_performed': False}

def publish(record, destination=OUTPUT):
    if os.geteuid() != 0 or destination.parent.is_symlink() or not destination.parent.is_dir():
        raise RuntimeError('Trusted observation destination unavailable')
    fd, tmp = tempfile.mkstemp(prefix='.native-host-catalog-', dir=destination.parent)
    try:
        os.fchmod(fd, 0o640)
        os.fchown(fd, 0, 33)
        with os.fdopen(fd, 'w') as stream:
            json.dump(record, stream, sort_keys=True)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(tmp, destination)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def context_observation():
    # The host runner reads only fixed central runtime metadata.
    # Never pass caller arguments, route callbacks or execution inputs.
    code = '''if(home_url()!=='https://tours.dev.mad4b.com'||wp_get_environment_type()!=='staging')WP_CLI::error('central scope required');
$c=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog(MAD4B_SCP_Progressive_Operation_Discovery::catalog());
$o=['wordpress_abilities_runtime'=>[],'rest_routes'=>[]];
foreach($c['operations'] as $r){$k=$r['capability_family']??'';if(isset($o[$k]))$o[$k][]=hash('sha256',$r['id']);}
foreach($o as &$v){$v=array_values(array_unique($v));sort($v,SORT_STRING);}unset($v);
echo wp_json_encode($o);'''
    record = {'contract':'mad4b.catalog-context-observation.v1','context':'wp_cli',
              'state':'SOURCE_UNAVAILABLE','observed_at':int(time.time()),
              'authorizing':False,'identities':{}}
    try:
        proc = subprocess.run(['/usr/bin/docker','exec','-u','www-data',
            'php-wkgtkzta35wkkgouwt6ruljc','/usr/local/bin/wp','--path=/var/www/html',
            '--skip-themes','eval',code], capture_output=True,text=True,timeout=45,check=True)
        ids = json.loads(proc.stdout)
        import re
        if set(ids)!= {'wordpress_abilities_runtime','rest_routes'}:
            raise ValueError('source shape')
        for values in ids.values():
            if not isinstance(values,list) or any(not isinstance(v,str) or not re.fullmatch('[0-9a-f]{64}',v) for v in values) or len(set(values))!=len(values):
                raise ValueError('identity shape')
        record.update(state='OBSERVED',identities=ids,observed_at=int(time.time()))
    except (OSError,ValueError,TypeError,subprocess.SubprocessError):
        pass
    publish(record, OUTPUT.with_name('wpcli-catalog-context.json'))
    return record['state']

def main():
    sys.path.insert(0, str(ROOT))
    import registry
    try:
        record = observe(registry.Registry(ROOT))
    except Exception:
        record = {'contract': CONTRACT, 'state': 'SOURCE_UNAVAILABLE',
                  'observed_at': int(time.time()), 'count': 0, 'operations': [],
                  'authorizing': False, 'execution_performed': False}
    publish(record)
    print(json.dumps({'state': record['state'], 'count': record['count'], 'catalog_context':context_observation()}))

if __name__ == '__main__':
    main()
