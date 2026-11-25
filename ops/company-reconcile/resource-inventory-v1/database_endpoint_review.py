"""Compare a fixed WP database observation with original Native SQL readback.

No arbitrary SQL, backup or mutation is accepted by this review.
"""
import argparse,hashlib,json,re,subprocess
from pathlib import Path
import live_inventory as live
from database_native_declarations import _collect_fixed
from database_schema_census import CensusDeferred
from compare import digest

SQL=b'SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256);\n'
HASH=re.compile(r'[a-f0-9]{64}')
def sha(b):return hashlib.sha256(b).hexdigest()
def validate_wp(r,identity):
    if (r.get('contract')!='mad4b.database.wordpress-endpoint-observation.v1'
        or any(r.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment'))
        or r.get('enrolled') is not True or r.get('read_only') is not True
        or r.get('authorizing') is not False or r.get('mutation_performed') is not False
        or not HASH.fullmatch(str(r.get('endpoint_sha256','')))):
        raise ValueError('WORDPRESS_ENDPOINT_OBSERVATION_INVALID')
    return r

def review(identity,wp,receipt):
    validate_wp(wp,identity)
    expected=sha((wp['endpoint_sha256']+'\n').encode())
    if (receipt.get('contract')!='mad4b.native-vps-operator.v1'
        or receipt.get('company')!=identity['company']
        or receipt.get('environment')!=identity['environment']
        or receipt.get('kind')!='sql' or receipt.get('intent')!='diagnostic'
        or receipt.get('mutating') is not False
        or receipt.get('command_sha256')!=sha(SQL)
        or receipt.get('readback_command_sha256')!=sha(SQL)
        or receipt.get('expected_readback_sha256')!=expected):
        raise ValueError('NATIVE_SQL_RECEIPT_BINDING_INVALID')
    target=receipt.get('runtime_target') or {}
    if (target.get('company_id')!=identity['company'] or target.get('environment')!=identity['environment']
        or target.get('site_uuid')!=identity['site_uuid'] or target.get('canonical_origin')!=identity['origin']
        or target.get('contract')!='mad4b.faore.native-operator-dynamic-target.v1'
        or target.get('authorization_created') is not False
        or any(not HASH.fullmatch(str(target.get(k,''))) for k in ('database_container_id','target_container_id'))):
        raise ValueError('NATIVE_SQL_TARGET_BINDING_INVALID')
    matched=(receipt.get('state')=='VERIFIED' and receipt.get('execution_performed') is True
             and receipt.get('readback_matches_expected') is True and receipt.get('mutation_performed') is False
             and receipt.get('exit_code')==receipt.get('readback_exit_code')==0
             and receipt.get('output_sha256')==receipt.get('readback_sha256')==expected)
    return {'contract':'mad4b.database.endpoint-consistency-review.v1',
            'state':'ENDPOINT_OBSERVATIONS_MATCH' if matched else 'ENDPOINT_MATCH_NOT_ESTABLISHED',
            'company':identity['company'],'environment':identity['environment'],'site_uuid':identity['site_uuid'],
            'canonical_origin':identity['origin'],'wordpress_observation_sha256':digest(wp),
            'native_receipt_sha256':digest(receipt),'native_target_sha256':digest(target),
            'endpoint_observations_match':matched,'single_connection_proof':False,
            'backup_origin_verified':False,'restore_verified':False,
            'receipt_signature_verified':False,'migration_eligible':False,
            'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'))
    a=p.parse_args()
    try:
        r=live.registered_environments();key=a.company+':'+a.environment
        if key not in r:raise ValueError('EXACT_REGISTERED_TARGET_REQUIRED')
        identity=r[key];m,policy=live.host_reader();bindings=live.local_bindings(m)
        wp=validate_wp(_collect_fixed(identity,policy,bindings.get(key),'database_endpoint'),identity)
    except (CensusDeferred,subprocess.CalledProcessError) as exc:
        if isinstance(exc,subprocess.CalledProcessError) and exc.returncode!=75:raise
        print(json.dumps({'state':'DEFERRED','authorizing':False,'mutation_performed':False}));return 75
    print(json.dumps({'identity':identity,'wordpress':wp,'expected_native_readback_sha256':sha((wp['endpoint_sha256']+'\n').encode())},indent=2))
    return 0
if __name__=='__main__':raise SystemExit(main())
