"""Advisory ranking for the existing shared browser slot, never dispatch."""
import math,re
CONTRACT='mad4b.browser-qa-scheduling-review.v1'

def review(jobs,now,*,slot_busy,load,load_ceiling=5.6):
    if type(now) is not int or now<0 or (slot_busy is not None and type(slot_busy) is not bool):
        raise ValueError('INVALID_OBSERVATION')
    if any(type(x) not in (int,float) or not math.isfinite(x) for x in (load,load_ceiling)) or load<0 or load_ceiling<=0:
        raise ValueError('INVALID_LOAD')
    if not isinstance(jobs,list) or len(jobs)>128:raise ValueError('INVALID_JOBS')
    rows=[];seen=set()
    for job in jobs:
        if set(job)!={'id','due_at','last_verified_at','evidence_valid_until','deferred_count','source_state'}:raise ValueError('INVALID_JOB_FIELDS')
        name=job['id']
        if not isinstance(name,str) or not re.fullmatch('[a-z][a-z0-9_.-]{0,95}',name) or name in seen:raise ValueError('INVALID_JOB_ID')
        seen.add(name)
        due=job['due_at'];verified=job['last_verified_at'];expiry=job['evidence_valid_until'];count=job['deferred_count']
        if type(due) is not int or due<0 or type(count) is not int or not 0<=count<=1000000:raise ValueError('INVALID_TIMING')
        if verified is not None and (type(verified) is not int or not 0<=verified<=now):raise ValueError('INVALID_EVIDENCE_TIME')
        if expiry is not None and (type(expiry) is not int or verified is None or expiry<verified):raise ValueError('INVALID_EXPIRY')
        if job['source_state'] not in ('observed_match','drift','unobserved'):raise ValueError('INVALID_SOURCE_STATE')
        overdue=max(0,now-due)
        # Expiry alone is not proof validity. Unknown or drifted sources are
        # separated from the scheduling recommendation, never auto-admitted.
        if job['source_state']!='observed_match':state='SOURCE_REVIEW_REQUIRED'
        elif now<due:state='NOT_DUE'
        elif slot_busy is None:state='SHARED_SLOT_UNOBSERVED'
        elif slot_busy:state='DEFERRED_SHARED_SLOT'
        elif load>=load_ceiling:state='DEFERRED_HOST_LOAD'
        else:state='READY_FOR_ORIGINAL_PREFLIGHT_REVIEW'
        rows.append({'id':name,'state':state,'due_at':due,'overdue_seconds':overdue,
            'last_verified_at':verified,'evidence_valid_until':expiry,'deferred_count':count,
            'evidence_age_seconds':None if verified is None else now-verified,
            'expiry_remaining_seconds':None if expiry is None else expiry-now,
            'source_state':job['source_state'],'execution_authorized':False})
    # Rank overdue work by longest waiting period. Deferrals break ties,
    # then the nearest known evidence expiry; no perpetual priority class.
    candidates=sorted((x for x in rows if x['state']=='READY_FOR_ORIGINAL_PREFLIGHT_REVIEW'),
        key=lambda x:(-x['overdue_seconds'],-x['deferred_count'],
            x['evidence_valid_until'] if x['evidence_valid_until'] is not None else float('inf'),x['id']))
    return {'contract':CONTRACT,'observed_at':now,'slot_busy':slot_busy,'load':load,
        'jobs':sorted(rows,key=lambda x:x['id']),
        'recommended_review_order':[x['id'] for x in candidates],
        'evidence_reuse_authorized':False,'scheduler_invoked':False,'authorizing':False,'execution_performed':False}

def certificate_timing_review(coverage,now):
    """Historical coverage timing, not a current validator or a dispatch input."""
    if type(now) is not int or now<0 or coverage.get('contract')!='mad4b.native-lazy.auto-coverage-queue.v1' or coverage.get('has_written_certificates') is not False:
        raise ValueError('INVALID_COVERAGE_OBSERVATION')
    matrix=coverage.get('matrix')
    if not isinstance(matrix,list) or len(matrix)>256:raise ValueError('COVERAGE_SCOPE')
    groups={}
    for row in matrix:
        f=row.get('certificate_timing')
        if not isinstance(f,dict) or f.get('state')!='historical_validator_timing_observed' or f.get('authorizing') is not False:continue
        a,e,o=(f.get(k) for k in ('oldest_audited_at','earliest_expiry_at','observed_at'))
        if any(type(v) is not int for v in (a,e,o)) or not 0<a<=o<=now or e!=a+7*86400 or e<o:continue
        ids=tuple(row.get(k) for k in ('query_id','listing_id','document_id'))
        locale=row.get('locale');market=row.get('market')
        if any(type(v) is not int or v<=0 for v in ids):continue
        if not isinstance(locale,str) or not re.fullmatch(r'[a-z]{2}(?:-[a-z]{2})?',locale):continue
        if not isinstance(market,str) or not re.fullmatch(r'(?:[a-z]{2}|base)-[a-z]{3}',market):continue
        key=(*ids,locale,market)
        # Distinct public widget routes can reference the same native cohort.
        # Conflicting timing is never collapsed into a current proof.
        groups.setdefault(key,set()).add((a,e,o))
    rows=[]
    for key,values in sorted(groups.items()):
        # Observations at different times may agree on the proof timestamp.
        times={(a,e) for a,e,o in values}
        if len(times)!=1:
            rows.append({'cohort':list(key),'state':'CONFLICTING_HISTORICAL_TIMING','execution_authorized':False})
            continue
        a,e=next(iter(times));o=max(v[2] for v in values)
        due=a+4*86400
        state='HISTORICAL_EXPIRY_PASSED' if now>e else 'HISTORICAL_REFRESH_REVIEW_DUE' if now>=due else 'HISTORICAL_REFRESH_WINDOW_FUTURE'
        rows.append({'cohort':list(key),'state':state,'oldest_audited_at':a,'earliest_expiry_at':e,
            'observed_at':o,'refresh_review_at':due,'remaining_seconds':e-now,'execution_authorized':False})
    rows.sort(key=lambda r:(r.get('earliest_expiry_at',float('inf')),r['cohort']))
    return {'contract':'mad4b.browser-qa-certificate-timing-review.v1','rows':rows,
        'current_certificate_validity_verified':False,'scheduler_invoked':False,
        'evidence_reuse_authorized':False,'authorizing':False,'execution_performed':False}
