#!/usr/bin/env python3
"""Read-only execution-channel contract and runtime preflight.

The connector key_name=shell_access belongs to the MCP tool envelope,
never to bash, Docker, WP-CLI or a URL. This CLI cannot mint grants or
use a second route after a security/authority denial.
"""
import argparse
import datetime
import json
import pathlib
import subprocess
import sys
from central_staging_container import resolve_container

ROOT=pathlib.Path('/opt/mad4b-company-provisioning')
POLICY=ROOT/'policies/mad4b-execution-command-contract.v1.json'
HOST_PROOF=pathlib.Path('/opt/mad4b-company-transport/broker-v1/company-native-host-proof.py')
ALLOWED={'channel_contract','central_identity','wayfa_host_proof_plan'}
def validate(d):
    if d.get('contract')!='mad4b.execution-channel-command.v1':
        raise RuntimeError('CHANNEL_CONTRACT_MISMATCH')
    if (d.get('shell_connector')!='mcp__registry_infra_mad4b__exec_root_shell'
        or d.get('shell_key_name')!='shell_access'):
        raise RuntimeError('REGISTERED_CONNECTOR_KEY_NOT_MATCHED')
    w=d.get('wordpress_runtime',{})
    if (w.get('container')!='dynamic_central_staging_php_mount'
        or w.get('user')!='33:33'
        or w.get('wordpress_root')!='/var/www/html'
        or w.get('wpcli')!='/usr/local/bin/wp'):
        raise RuntimeError('EXACT_CENTRAL_WPCLI_RUNTIME_MISMATCH')
    if (d.get('live_execution_authorized_by_policy') is not False
       or d.get('route_policy',{}).get('do_not_switch_routes_after_security_or_authority_denial') is not True):
        raise RuntimeError('EXECUTION_POLICY_NO_BYPASS_INVARIANT')
    return w
def run(args,timeout):
    p=subprocess.run(args,capture_output=True,text=True,timeout=timeout)
    if p.returncode:
        raise RuntimeError('READ_ONLY_PREFLIGHT_FAILED_'+str(p.returncode)+':'+p.stderr[-140:])
    return p.stdout.strip()
def probe(op):
    if op not in ALLOWED:raise RuntimeError('TYPED_READ_OPERATION_ONLY')
    d=json.loads(POLICY.read_text())
    w=validate(d)
    row={'contract':'mad4b.execution-channel-preflight.v1','operation':op,
      'connector_name':d['shell_connector'],'required_key_name':d['shell_key_name'],
      'wpcli_user':'33:33','company_permission_granted_by_ssh':False,
      'original_native_execution_authorized':False,
      'tenant_production_mutated':False}
    if op=='channel_contract':
        # This validates the original connector envelope policy, not an
        # actual connector authentication. The registered host action itself
        # still requires key_name=shell_access on every external call.
        if (d.get('native_execution',{}).get('authority')!='original_mad4b_core_305_306_312_313'
          or d.get('native_execution',{}).get('independent_readback_required') is not True
          or d.get('native_execution',{}).get('company_site_binding_required') is not True
          or d.get('route_policy',{}).get('semantic_writes')!='registered_executor'
          or d.get('route_policy',{}).get('host_administration')!='separately_authorized_vps_ssh'):
            raise RuntimeError('ORIGINAL_EXECUTION_AUTHORITY_CONTRACT_DRIFT')
        row['state']='REGISTERED_SHELL_ACCESS_CONTRACT_VERIFIED'
        row['connector_live_authorization_proved_by_this_host_check']=False
        row['preflight_only']=True
    elif op=='central_identity':
        result=run(['docker','exec','-u','33:33',resolve_container(),w['wpcli'],
                    'option','get','home','--path='+w['wordpress_root'],'--skip-themes'],25)
        if result!='https://tours.dev.mad4b.com':
            raise RuntimeError('CENTRAL_WORDPRESS_ORIGIN_MISMATCH')
        row['state']='CENTRAL_WPCLI_READ_CONFIRMED'
        row['origin_verified']=True
    else:
        raw=run([sys.executable,str(HOST_PROOF),'plan','--company','wayfatours',
            '--environment','production'],85)
        info=json.loads(raw)
        if info.get('state')!='INDEPENDENT_HOST_SITE_PROOF_READY' or info.get('production_content_mutated') is not False:
            raise RuntimeError('HOST_PROOF_NOT_READY')
        row['state']='HOST_PROOF_READ_ONLY_PLAN_VERIFIED'
        row['site_binding_verified']=True
    row['observed_utc']=datetime.datetime.now(datetime.timezone.utc).isoformat()
    return row
def selftest():
    d=json.loads(POLICY.read_text());validate(d)
    for field,value in [('shell_key_name','wrong'),('shell_connector','wrong'),
                        ('live_execution_authorized_by_policy',True)]:
        other=json.loads(json.dumps(d));other[field]=value
        try:validate(other)
        except RuntimeError:pass
        else:raise AssertionError('INVALID_CONTRACT_ACCEPTED_'+field)
    try:probe('apply')
    except RuntimeError as e:assert str(e)=='TYPED_READ_OPERATION_ONLY'
    else:raise AssertionError('UNAPPROVED_MUTATION_ACCEPTED')
    c=probe('channel_contract')
    assert c['state']=='REGISTERED_SHELL_ACCESS_CONTRACT_VERIFIED'
    assert c['connector_live_authorization_proved_by_this_host_check'] is False
    assert c['original_native_execution_authorized'] is False
    return {'state':'SELFTEST_PASS','tests':8,'live_site_modified':False}
def main():
    ap=argparse.ArgumentParser()
    ap.add_argument('action',choices=['channel_contract','central_identity','wayfa_host_proof_plan','selftest'])
    a=ap.parse_args()
    print(json.dumps(selftest() if a.action=='selftest' else probe(a.action),ensure_ascii=False))
if __name__=='__main__':
    try:main()
    except (ValueError,RuntimeError,OSError,subprocess.SubprocessError,AssertionError) as exc:
        print('CHANNEL_PREFLIGHT_DENIED:'+str(exc)[:250],file=sys.stderr)
        sys.exit(2)
