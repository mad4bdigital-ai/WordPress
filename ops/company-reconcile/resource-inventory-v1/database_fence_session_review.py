"""Review a bounded session lifecycle, without acquiring a live database lock."""
import math,re
from compare import digest
from database_schema_capture import target_key

CONTRACT='mad4b.database.fence-session-review.v1'
EVENTS=('ACQUIRED','PRE_CAPTURE_CHECK','CAPTURE_COMPLETE','POST_CAPTURE_CHECK','RELEASED')

def instance_binding(identity,target):
    key=target_key(target,identity)
    if target.get('read_only') is not True or target.get('native_execution_performed') is not False:
        raise ValueError('ORIGINAL_TARGET_OBSERVATION_REQUIRED')
    return {'database_container_id':key['database_container_id'],
            'instance_key':digest({'database_container_id':key['database_container_id']}),
            'target_sha256':digest(key),'instance_wide':True,'authorizing':False}

def review(identity,target,events,hold_budget_seconds):
    binding=instance_binding(identity,target)
    if (type(hold_budget_seconds) not in (int,float) or not math.isfinite(hold_budget_seconds)
        or hold_budget_seconds<=0):raise ValueError('INVALID_FENCE_HOLD_BUDGET')
    if not isinstance(events,list) or len(events)!=len(EVENTS):
        raise ValueError('INCOMPLETE_FENCE_LIFECYCLE')
    last=None;session=None;started=None
    for expected,e in zip(EVENTS,events):
        if (not isinstance(e,dict) or e.get('event')!=expected
            or e.get('instance_key')!=binding['instance_key']
            or type(e.get('connection_id')) is not int or e['connection_id']<=0
            or type(e.get('elapsed_seconds')) not in (int,float)
            or not math.isfinite(e['elapsed_seconds']) or e['elapsed_seconds']<0
            or e.get('success') is not True):
            raise ValueError('FENCE_EVENT_INVALID')
        t=e['elapsed_seconds']
        if last is not None and (t<last or e['connection_id']!=session):
            raise ValueError('FENCE_SESSION_CHANGED_OR_TIME_INVALID')
        if started is None:started=t;session=e['connection_id']
        if t-started>hold_budget_seconds:raise ValueError('FENCE_HOLD_BUDGET_EXCEEDED')
        last=t
    return {'contract':CONTRACT,'state':'DECLARED_SESSION_LIFECYCLE_CONSISTENT',
            **binding,'events_sha256':digest(events),'elapsed_hold_seconds':last-started,
            'hold_budget_seconds':hold_budget_seconds,
            'session_continuity_independently_verified':False,'live_lock_acquired':False,
            'release_independently_verified':False,'signed_provenance_verified':False,
            'capture_authorized':False,'mutation_performed':False}
