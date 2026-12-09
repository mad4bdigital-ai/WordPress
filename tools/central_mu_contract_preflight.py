#!/usr/bin/env python3
"""Read-only source/runtime lint inventory for contract-test migration queues."""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

HOOKS=re.compile(r"\badd_(action|filter)\s*\(\s*['\"]([^'\"]+)['\"]")

def inspect(plan, mu, php='php', container=None, runtime_mu='/var/www/html/wp-content/mu-plugins'):
    records=[]
    for batch in plan['qualification_batches']:
        for name in batch['files']:
            path=mu/name
            data=path.read_bytes()
            command=([ 'docker','exec',container,php,'-l',runtime_mu.rstrip('/')+'/'+name] if container else [php,'-l',str(path)])
            check=subprocess.run(command,capture_output=True,text=True,timeout=20)
            hooks=[{'kind':m.group(1),'name':m.group(2)} for m in HOOKS.finditer(data.decode('utf-8','replace'))]
            records.append({'file':name,'batch':batch['batch'],'sha256':hashlib.sha256(data).hexdigest(),
                            'php_lint':'PASS' if check.returncode==0 else 'FAIL',
                            'php_lint_message':(check.stderr or check.stdout).strip()[-250:],
                            'static_hooks':hooks,'static_hook_count':len(hooks),
                            'behavioral_contract':'NOT_TESTED','migration_authorized':False})
    return {'schema':'central-mu-contract-preflight.v1','total':len(records),
            'lint_pass':sum(x['php_lint']=='PASS' for x in records),
            'lint_fail':sum(x['php_lint']=='FAIL' for x in records),
            'behavioral_contracts_pass':0,'migration_authorized':False,'files':records}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--plan',type=Path,required=True);p.add_argument('--mu',type=Path,required=True);p.add_argument('--output',type=Path,required=True);p.add_argument('--php',default='php');p.add_argument('--container');a=p.parse_args()
    result=inspect(json.loads(a.plan.read_text()),a.mu,a.php,a.container)
    a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(result,indent=2)+'\n')
    print(json.dumps({k:v for k,v in result.items() if k!='files'}))
