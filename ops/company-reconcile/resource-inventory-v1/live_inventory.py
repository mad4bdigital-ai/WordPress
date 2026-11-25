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
def host_reader():
    reader=ROOT/'ops/company-readiness-workflow/cross-ssh-host-proof-v1/company-native-host-proof-cross-ssh.py'
    spec=importlib.util.spec_from_file_location('registered_cross_ssh_reader',reader)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
    if os.geteuid()!=0:raise ValueError('EXACT_HOST_SCOPE_REQUIRED')
    policy=json.loads(m.root_file(m.POLICY,65536))
    if policy.get('contract')!='mad4b.native-vps-operator.v1' or policy.get('host_id')!='srv2030908' or policy.get('revoked') is not False:raise ValueError('HOST_POLICY_INVALID')
    return m, policy

def collect(company, previous=None):
    m, policy = host_reader()
    if not m.CNAME.fullmatch(company):
        raise ValueError('EXACT_HOST_SCOPE_REQUIRED')
    scope=policy['scopes'][company+':staging']
    identity=central("$t=MAD4B_Company_Environment_Registry_V2::target("+json.dumps(company)+",'staging');echo wp_json_encode(['site_uuid'=>$t['site_uuid']??null,'origin'=>$t['canonical_origin']??null,'environment'=>$t['environment']??null,'company'=>$t['company_id']??null]);")
    if identity!={'site_uuid':scope.get('site_uuid'),'origin':scope.get('canonical_origin'),'environment':'staging','company':company}:raise ValueError('CENTRAL_AND_HOST_SCOPE_MISMATCH')
    php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
    target,_=m.remote_wordpress_read(scope,company,'staging',php)
    source=central(php)
    completeness=json.loads((ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
    return plan(source,target,completeness,identity['site_uuid'],identity['origin'],previous)

def collect_fleet():
    _, policy = host_reader()
    reports, errors = {}, {}
    for target, scope in sorted(policy['scopes'].items()):
        company, _, environment = target.partition(':')
        if environment != 'staging' or not scope.get('registry_binding'):
            continue
        try:
            reports[target] = collect(company)
        except (ValueError, KeyError, RuntimeError, OSError, subprocess.SubprocessError) as exc:
            errors[target] = type(exc).__name__
    return {'reports': reports, 'errors': errors, 'read_only': True}

if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    selector = parser.add_mutually_exclusive_group(required=True)
    selector.add_argument('--company')
    selector.add_argument('--all-remote-staging', action='store_true')
    parser.add_argument('--previous-report', type=Path)
    args = parser.parse_args()
    if args.all_remote_staging:
        if args.previous_report:
            parser.error('--previous-report requires --company')
        result = collect_fleet()
        ok = bool(result['reports']) and not result['errors']
    else:
        previous = json.loads(args.previous_report.read_text())['inventory_baseline'] if args.previous_report else None
        result = collect(args.company, previous)
        ok = True
    print(json.dumps(result, ensure_ascii=False, indent=2))
    raise SystemExit(0 if ok else 1)
