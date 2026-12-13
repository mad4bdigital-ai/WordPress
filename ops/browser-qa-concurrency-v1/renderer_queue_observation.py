"""Read-only adapter for the existing registered-environment Renderer scheduler.

Queue intent and last dispatch outcomes are not browser evidence. This module
does not acquire the browser slot, start systemd units, or authorize execution.
"""
import hashlib,json,os,re,stat
from pathlib import Path

UNIT='mad4b-remote-renderer-qa.service'
SCRIPT='/opt/mad4b-company-transport/renderer-release/ops/dynamic-critical-css-20261116/renderer-remote-qa-scheduler.py'
ROOT=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/renderer-remote-qa-scheduler')
QUEUE_CONTRACT='mad4b.renderer.remote-qa-queue.v1'
STATE_CONTRACT='mad4b.renderer.remote-qa-scheduler.v1'
STATES={'ready','deferred','dispatching','diagnostic_complete','hold_diagnostic',
        'hold_uncertain_dispatch','hold_receipt_identity'}

def bound_service(properties):
    command=properties.get('ExecStart','')
    expected=r'\{ path=/usr/bin/python3 ; argv\[\]=/usr/bin/python3 '+re.escape(SCRIPT)+r' ; [^{}]* \}'
    return (properties.get('LoadState')=='loaded'
            and properties.get('NeedDaemonReload')=='no'
            and re.fullmatch(expected,command) is not None)

def read_private(path):
    if path.parent.resolve()!=path.parent:
        raise ValueError('RENDERER_QUEUE_PARENT_ALIAS')
    parent=path.parent.stat()
    if parent.st_uid!=0 or stat.S_IMODE(parent.st_mode)!=0o700:
        raise ValueError('RENDERER_QUEUE_PARENT_NOT_PRIVATE')
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    with os.fdopen(fd,'rb') as f:
        before=os.fstat(f.fileno())
        if (not stat.S_ISREG(before.st_mode) or before.st_uid!=0
            or before.st_mode&0o077 or before.st_size>1_000_000):
            raise ValueError('RENDERER_QUEUE_FILE_NOT_PRIVATE')
        raw=f.read(1_000_001)
        after=os.fstat(f.fileno())
        if len(raw)!=before.st_size or (before.st_size,before.st_mtime_ns)!=(after.st_size,after.st_mtime_ns):
            raise ValueError('RENDERER_QUEUE_READ_DRIFT')
    return json.loads(raw)

def project(queue,state,now):
    if (type(now) is not int or now<0 or not isinstance(queue,dict)
        or set(queue)!={'contract','jobs'} or queue['contract']!=QUEUE_CONTRACT
        or not isinstance(queue['jobs'],list)):
        raise ValueError('INVALID_RENDERER_QUEUE')
    if (not isinstance(state,dict) or state.get('contract')!=STATE_CONTRACT
        or not isinstance(state.get('jobs'),dict)):
        raise ValueError('INVALID_RENDERER_STATE')
    rows=[];seen=set()
    for job in queue['jobs']:
        if not isinstance(job,dict) or set(job)!={'scope','path'}:raise ValueError('INVALID_RENDERER_JOB')
        scope,path=job['scope'],job['path']
        if (not isinstance(scope,str) or not re.fullmatch('[a-z0-9][a-z0-9-]*:(?:staging|production|development|local)',scope)
            or not isinstance(path,str) or not re.fullmatch('/[A-Za-z0-9/_%.-]{0,345}',path)
            or '..' in path or '//' in path or re.search('%2f|%5c',path,re.I)
            or set(path.lower().split('/'))&{'cart','checkout','my-account','wp-admin','wp-json','order-pay'}):
            raise ValueError('INVALID_RENDERER_SCOPE')
        key=hashlib.sha256((scope+'|'+path).encode()).hexdigest()
        if key in seen:raise ValueError('DUPLICATE_RENDERER_JOB')
        seen.add(key)
        prior=state['jobs'].get(key)
        row={'scope':scope,'path':path,'key':key,'state':'unobserved',
             'due_at':None,'last_attempt':None,'deferred_count':None,
             'source_state':'unobserved','execution_authorized':False,
             'certificate_verified':False}
        if prior is not None:
            if not isinstance(prior,dict) or prior.get('status') not in STATES:
                raise ValueError('INVALID_RENDERER_JOB_STATE')
            due,last,count=(prior.get(k) for k in ('due','last_attempt','deferrals'))
            if any(type(v) is not int or v<0 for v in (due,last,count)) or last>now:
                raise ValueError('INVALID_RENDERER_JOB_TIMING')
            row.update(state=prior['status'],due_at=due,last_attempt=last,deferred_count=count)
            outcome=prior.get('last_outcome')
            if isinstance(outcome,str) and re.fullmatch('[a-z_]{1,96}',outcome):
                row['last_outcome']=outcome
            if row['state'] in ('ready','deferred'):
                row['overdue_seconds']=max(0,now-due)
        rows.append(row)
    pending=sorted((r for r in rows if r['state'] in ('ready','deferred') and r['due_at']<=now),
                   key=lambda r:(r['last_attempt'],r['key']))
    return {'contract':'mad4b.browser-qa-renderer-queue-observation.v1','observed_at':now,
            'state':'queue_observed','jobs':sorted(rows,key=lambda r:r['key']),
            'pending_review_order':[r['key'] for r in pending],
            'source_state':'unobserved','authorizing':False,'execution_performed':False}

def observe(timers,properties,now,*,root=ROOT):
    matches=[t for t in timers if t.get('activates')==UNIT]
    if len(matches)!=1 or not bound_service(properties.get(UNIT,{})):
        return {'state':'renderer_service_not_bound','jobs':[],'authorizing':False,'execution_performed':False}
    try:
        queue=read_private(root/'queue.json')
        try:state=read_private(root/'state.json')
        except FileNotFoundError:state={'contract':STATE_CONTRACT,'jobs':{}}
        result=project(queue,state,now)
    except (OSError,ValueError,TypeError,KeyError):
        return {'state':'renderer_queue_unobserved','jobs':[],'authorizing':False,'execution_performed':False}
    result['unit']=UNIT
    result['timer']=matches[0].get('unit')
    result['service_state']=properties[UNIT].get('ActiveState')
    return result
