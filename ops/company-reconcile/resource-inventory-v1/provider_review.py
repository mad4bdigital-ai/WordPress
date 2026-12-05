"""Join existing policy/inventory to Original native capability discovery.

This projection is not an executor, provider registry, resource resolver or grant.
"""
import json,re
from collections import Counter
from dependency_plan import schedule
from compare import digest

CONTRACT='mad4b.company-repair.dynamic-discovery.v1'
NAME=re.compile(r'[a-z][a-z0-9_]{1,63}\Z')
HEX=re.compile(r'[a-f0-9]{64}\Z')
OP=re.compile(r'[a-z][a-z0-9._-]{2,119}\Z')

def names(policy):
    if policy.get('contract')!='mad4b.company-start-reconcile-completeness.v1':
        raise ValueError('RECONCILE_POLICY_INVALID')
    checks=[v for rows in policy['stages'].values() for v in rows]
    if not checks or len(checks)>100 or len(set(checks))!=len(checks) or not all(isinstance(v,str) and NAME.fullmatch(v) for v in checks):
        raise ValueError('RECONCILE_CHECK_SET_INVALID')
    return checks

def observe(central,policy):
    # Fixed original readback callback. Only validated check names from the
    # existing completeness policy are interpolated, never arbitrary PHP.
    checks=names(policy)
    php='$checks=json_decode('+repr(json.dumps(checks,separators=(',',':')))+',true);'
    php+="""
    $c='MAD4B_Company_Repair_Capability_Discovery_V1';
    if(!is_callable([$c,'discover']) || !class_exists('MAD4B_SCP_Site_Profile'))
        WP_CLI::error('original capability discovery unavailable');
    $out=[];foreach($checks as $check){$out[$check]=$c::discover($check);}
    echo wp_json_encode(['site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),
      'origin'=>untrailingslashit(home_url()),
      'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
      'checks'=>$out]);
    """
    return central(php)

def validate(row,check):
    if not isinstance(row,dict) or row.get('contract')!=CONTRACT or row.get('check')!=check:
        raise ValueError('ORIGINAL_CAPABILITY_CONTRACT_INVALID')
    if any(row.get(k) is not False for k in ('native_305_issued','grant_issued','ready_for_first_mutation')):
        raise ValueError('ORIGINAL_DISCOVERY_NOT_NONAUTHORIZING')
    candidates=row.get('candidates')
    if not isinstance(candidates,list) or type(row.get('candidate_count')) is not int or row['candidate_count']!=len(candidates) or len(candidates)>100:
        raise ValueError('ORIGINAL_CANDIDATE_SET_INVALID')
    seen=set()
    for c in candidates:
        if not isinstance(c,dict) or not all(isinstance(c.get(k),str) and OP.fullmatch(c[k]) for k in ('operation','provider')) or c['operation'] in seen:
            raise ValueError('ORIGINAL_CANDIDATE_IDENTITY_INVALID')
        seen.add(c['operation'])
        types=c.get('resource_types')
        checks=c.get('supported_checks')
        if (not isinstance(types,list) or not types or not all(isinstance(t,str) and OP.fullmatch(t) for t in types) or len(types)!=len(set(types))
          or not isinstance(checks,list) or check not in checks or c.get('resource_scope')!='exact_site_resource'
          or c.get('resource_resolver_contract')!='mad4b.company-repair.resource-resolver.v2'
          or c.get('resource_resolution_read_only') is not True or c.get('writes_allowed_by_discovery') is not False
          or not all(c.get(k) is True for k in ('requires_original_305','requires_fresh_signed_312','requires_exact_313'))):
            raise ValueError('ORIGINAL_CANDIDATE_SCOPE_INVALID')
    state=('EXACT_CAPABILITY_DISCOVERED' if len(candidates)==1 else 'MULTIPLE_PROVIDERS_NEED_EXPLICIT_GOVERNED_RESOLUTION' if candidates else 'NO_TRUSTED_PROVIDER_DECLARES_REPAIR_SUPPORT')
    if row.get('state')!=state or row.get('selected')!=(candidates[0] if len(candidates)==1 else None):
        raise ValueError('ORIGINAL_DISCOVERY_SELECTION_INVALID')
    if not isinstance(row.get('capability_fingerprint'),str) or not HEX.fullmatch(row['capability_fingerprint']):
        raise ValueError('ORIGINAL_CAPABILITY_FINGERPRINT_INVALID')
    return candidates,state

def field_review_by_check(report, checks):
    # Reuse the existing advisory inventory report, never query the provider.
    absent = {'state':'NOT_OBSERVED','items':[]}
    invalid = {'state':'INVALID_OBSERVATION','items':[]}
    observations = report.get('observations')
    raw = observations.get('field_inventory_reinspection') if isinstance(observations,dict) else None
    if raw is None:
        return {name:absent for name in checks}
    if (not isinstance(raw,dict) or raw.get('scope')!='matched_native_definition_field_maps'
            or raw.get('automatic_dispatch') is not False or raw.get('authorizing') is not False
            or not isinstance(raw.get('items'),list)):
        return {name:invalid for name in checks}
    groups = {name:[] for name in checks}
    for row in raw['items']:
        if (not isinstance(row,dict) or row.get('mutation_eligible') is not False
                or not all(isinstance(row.get(k),str) and row[k] for k in ('family','identity'))
                or row.get('side') not in ('source','target')
                or row.get('reason') not in ('ambiguous_definition','field_inventory_unobserved','field_inventory_invalid')
                or not isinstance(row.get('policy_checks'),list)
                or not all(isinstance(k,str) and k in groups for k in row['policy_checks'])):
            return {name:invalid for name in checks}
        item = {k:row[k] for k in ('family','identity','side','reason')}
        for name in set(row['policy_checks']):
            groups[name].append(item)
    return {name:{'state':'SCOPED_GAPS_OBSERVED' if rows else 'NO_SCOPED_GAPS_REPORTED',
                  'items':sorted(rows,key=digest)} for name,rows in groups.items()}

def project(report,policy,observation,previous=None):
    checks=names(policy)
    if report.get('contract')!='mad4b.company.resource.reconcile.observation.v1' or report.get('policy_sha256')!=digest(policy) or any(report.get(k) is not v for k,v in (('read_only',True),('authorizing',False),('mutation_performed',False))):
        raise ValueError('INVENTORY_POLICY_BINDING_INVALID')
    if observation.get('origin')!='https://tours.dev.mad4b.com' or observation.get('site_uuid')!=report.get('source_site_uuid') or observation.get('enrolled') is not True:
        raise ValueError('ORIGINAL_DISCOVERY_SOURCE_MISMATCH')
    rows=report['checks']
    native=observation.get('checks')
    if not isinstance(native,dict) or set(native)!=set(checks) or [r['check'] for r in rows]!=checks:
        raise ValueError('ORIGINAL_DISCOVERY_CHECK_COVERAGE_MISMATCH')
    baseline=report['inventory_baseline']
    scope=digest([baseline['scope'],report['source_site_uuid'],report['target_site_uuid'],report['target_origin'],report['target_environment'],report['policy_sha256']])
    field_reviews=field_review_by_check(report,checks)
    fingerprints={}; result=[]
    for row in rows:
        name=row['check']; raw=native[name]; candidates,state=validate(raw,name)
        fingerprints[name]=digest([baseline['fingerprints'].get(name),raw['capability_fingerprint'],candidates,field_reviews[name]])
        result.append({'check':name,'inventory_state':row['state'],'ownership':row['ownership'],
          'field_inventory_review':field_reviews[name],
          'provider_discovery_state':state,'candidate_count':len(candidates),
          'candidates':[{'operation':c['operation'],'provider':c['provider'],'resource_types':c['resource_types']} for c in candidates],
          'capability_fingerprint':raw['capability_fingerprint'],
          'next_step':('EXACT_RESOURCE_AND_SCOPED_PREFLIGHT_REQUIRED' if len(candidates)==1 else 'GOVERNED_PROVIDER_SELECTION_REQUIRED' if candidates else 'NATIVE_PROVIDER_COVERAGE_REQUIRED'),
          'resource_resolution_verified':False,'target_preflight_verified':False,'write_ready':False})
    old=None
    if previous is not None:
        if previous.get('scope')!=scope or not isinstance(previous.get('fingerprints'),dict):raise ValueError('PROVIDER_BASELINE_SCOPE_MISMATCH')
        old=previous['fingerprints']
    return {'contract':'mad4b.company.resource.capability-review.v1','scope':scope,
      'source_inventory_sha256':report['source_inventory_sha256'],'target_inventory_sha256':report['target_inventory_sha256'],
      'policy_sha256':report['policy_sha256'],'checks':result,
      'counts':dict(Counter(r['provider_discovery_state'] for r in result)),
      'reinspection_order':schedule(rows,policy.get('check_dependencies',{}),fingerprints,old),
      'baseline':{'scope':scope,'fingerprints':fingerprints},
      'read_only':True,'authorizing':False,'mutation_performed':False,'reconcile_closure_accepted':False}
