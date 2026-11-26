#!/usr/bin/env python3
"""Publish an advisory-only source/target file-diff scan into source admin UI.
Company and environment are arguments. No grants or tenant writes.
"""
import argparse,base64,json,subprocess,sys
from central_staging_container import resolve_container
parser=argparse.ArgumentParser();parser.add_argument('--company',required=True);parser.add_argument('--environment',choices=['production','staging'],required=True)
a=parser.parse_args()
cmd=['python3','/opt/mad4b-company-provisioning/bin/company-system-appearance-broker-reconcile.py','--company',a.company,'--environment',a.environment,'--mode','plan']
result=subprocess.run(cmd,capture_output=True,text=True,timeout=70,check=False)
if result.returncode or not result.stdout.strip():
    if 'STAGING_WPCLI_BUSY' in (result.stdout+result.stderr):
        raise RuntimeError('STAGING_WPCLI_BUSY:APPEARANCE_PLAN_DEFERRED')
    raise RuntimeError('COMPANY_RECONCILE_READ_ONLY_PLAN_FAILED:'+str(result.returncode))
plan=json.loads(result.stdout)
if not(plan.get('source_asset_hashes') and plan.get('target_uuid') and plan.get('target')):raise RuntimeError('UNTRUSTED_OR_EMPTY_PLAN')
# Distinguish presence of a verifier-only script from an actual native write
# provider. This is an advisory source snapshot; it cannot issue authority.
probe=subprocess.run([sys.executable,'/opt/mad4b-company-provisioning/bin/company-appearance-native-exact-v1.py','selftest'],
    capture_output=True,text=True,timeout=12,check=False)
ready=False
if probe.returncode==0:
    try:
        tested=json.loads(probe.stdout.strip().splitlines()[-1]);
        ready=(tested.get('state')=='SELFTEST_PASS' and tested.get('execution_supported_by_this_interface') is True)
    except (ValueError,IndexError):pass
plan['native_write_executor']={'write_capable':ready,
    'status':'WRITE_CAPABLE_VERIFIED' if ready else 'VERIFY_ONLY_OR_UNAVAILABLE',
    'origin':'host_source_runtime_selftest','authorizes_execution':False}
encoded=base64.b64encode(json.dumps(plan,separators=(',',':')).encode()).decode()
php='''$raw=getenv("MAD4B_RECONCILE_PREVIEW_BASE64");$v=json_decode(base64_decode($raw,true),true);if(!is_array($v))WP_CLI::error("SNAPSHOT_INVALID");echo wp_json_encode(MAD4B_Company_Reconcile_Owner_Actions_V1::import_plan_snapshot($v));'''
w=subprocess.run(['/usr/bin/docker','exec','-u','33:33','-e','MAD4B_RECONCILE_PREVIEW_BASE64='+encoded,resolve_container(),'/usr/local/bin/wp','--path=/var/www/html','--skip-themes','eval',php],capture_output=True,text=True,timeout=45,check=False)
if w.returncode or not w.stdout.strip():raise RuntimeError('CENTRAL_ADMIN_READONLY_INVENTORY_SAVE_FAILED:'+w.stderr[:250])
print(json.dumps({'source_plan':plan.get('state'),'company':a.company,'environment':a.environment,'snapshot':json.loads(w.stdout.strip().splitlines()[-1]),'target_mutated':False},ensure_ascii=False))
