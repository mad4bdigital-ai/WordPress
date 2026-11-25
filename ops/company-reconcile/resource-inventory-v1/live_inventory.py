"""Host-side read-only staging inventory using the existing pinned Cross-SSH reader.

Run from an exact reviewed source tree; never use a caller-provided PHP command,
SSH endpoint, target database name, or WordPress filesystem path.
"""
import argparse,importlib.util,json,os,subprocess
from pathlib import Path
from compare import plan
HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]
CENTRAL=['docker','exec','-u','33:33','php-wkgtkzta35wkkgouwt6ruljc','wp','eval']
def central(php):
    raw=subprocess.check_output(CENTRAL+[php,'--path=/var/www/html','--skip-themes'],text=True,timeout=55)
    rows=[line for line in raw.splitlines() if line.startswith('{')]
    if len(rows)!=1:raise ValueError('CENTRAL_JSON_NOT_EXACT')
    return json.loads(rows[0])
def collect(company, previous=None):
    reader=ROOT/'ops/company-readiness-workflow/cross-ssh-host-proof-v1/company-native-host-proof-cross-ssh.py'
    spec=importlib.util.spec_from_file_location('registered_cross_ssh_reader',reader)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
    if os.geteuid()!=0 or not m.CNAME.fullmatch(company):raise ValueError('EXACT_HOST_SCOPE_REQUIRED')
    policy=json.loads(m.root_file(m.POLICY,65536))
    if policy.get('contract')!='mad4b.native-vps-operator.v1' or policy.get('host_id')!='srv2030908' or policy.get('revoked') is not False:raise ValueError('HOST_POLICY_INVALID')
    scope=policy['scopes'][company+':staging']
    identity=central("$t=MAD4B_Company_Environment_Registry_V2::target("+json.dumps(company)+",'staging');echo wp_json_encode(['site_uuid'=>$t['site_uuid']??null,'origin'=>$t['canonical_origin']??null,'environment'=>$t['environment']??null,'company'=>$t['company_id']??null]);")
    if identity!={'site_uuid':scope.get('site_uuid'),'origin':scope.get('canonical_origin'),'environment':'staging','company':company}:raise ValueError('CENTRAL_AND_HOST_SCOPE_MISMATCH')
    php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
    target,_=m.remote_wordpress_read(scope,company,'staging',php)
    source=central(php)
    completeness=json.loads((ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
    return plan(source,target,completeness,identity['site_uuid'],identity['origin'],previous)
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--company',required=True);p.add_argument('--previous-report',type=Path);a=p.parse_args()
    print(json.dumps(collect(a.company,json.loads(a.previous_report.read_text())['inventory_baseline'] if a.previous_report else None),ensure_ascii=False,indent=2))
