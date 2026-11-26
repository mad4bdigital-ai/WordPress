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
