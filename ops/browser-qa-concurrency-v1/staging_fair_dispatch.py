"""Opt-in dispatch through explicitly enrolled systemd workers; no new browser owner.

Preview is the default. Applying requires a private state directory and both
original timers disabled and inactive. Existing worker resource checks and
shared browser locks remain authoritative. A service exit is not certification.
"""
import argparse,fcntl,json,math,os,re,subprocess,tempfile,time
from pathlib import Path
from renderer_queue_observation import (UNIT as RENDERER, ROOT as RENDERER_ROOT,
    STATE_CONTRACT, bound_service, read_private, project)
from scheduling_observation import coordinator_job
from slot_observation import observe as observe_slot

ASSET='mad4b-native-asset-qualification.service'
ASSET_CANDIDATE='/opt/mad4b-company-transport/renderer-release/ops/native-asset-qualification-v1/asset_observation_service.py'

def bound_asset_service(properties):
    if coordinator_job(properties)=='asset-staging':return True
    expected=r'\{ path=/usr/bin/python3 ; argv\[\]=/usr/bin/python3 -B '+re.escape(ASSET_CANDIDATE)+r' --dispatch ; [^{}]* \}'
    return (properties.get('LoadState')=='loaded'
            and properties.get('NeedDaemonReload')=='no'
            and re.fullmatch(expected,properties.get('ExecStart','')) is not None)

INTERVALS={ASSET:90,RENDERER:120}
RECHECK_SECONDS=30
ASSET_LOAD_CEILING=5.6
PREFLIGHT_DEFERRED='preflight_deferred'
WORKER_FAILED='worker_failed'
WORKER_DEFERRED='worker_deferred'
ASSET_DEFER_MARKERS=frozenset({'MAD4B_BROWSER_QA_DEFERRED_CPU job=asset-staging','MAD4B_BROWSER_QA_DEFERRED_LOCK job=asset-staging'})
CONTRACT='mad4b.browser-qa-staging-dispatch.v1'
ROOT=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/browser-qa-staging-dispatch')
GUARD='/opt/mad4b-company-transport/renderer-release/ops/dynamic-critical-css-20261116/public-route-cpu-guard.py'

def initial():
    return {'contract':CONTRACT,'jobs':{},'inflight':None}

def select(state,properties,renderer_pending,now,slot_busy,resource_ok,*,asset_budget_ok=True):
    if state.get('contract')!=CONTRACT or not isinstance(state.get('jobs'),dict):
        raise ValueError('DISPATCH_STATE_CONTRACT')
    if state.get('inflight') is not None:return None,'hold_uncertain_dispatch'
    if not resource_ok:return None,'deferred_resource_budget'
    if slot_busy is not False:return None,'deferred_shared_slot'
    if not bound_service(properties.get(RENDERER,{})) or not bound_asset_service(properties.get(ASSET,{})):
        return None,'hold_worker_identity'
    # A running worker blocks concurrent dispatch. A conclusively failed,
    # inactive worker does not prevent the other worker from making progress.
    if any(properties[u].get('ActiveState') not in ('inactive','failed')
           or properties[u].get('Type')!='oneshot' for u in INTERVALS):
        return None,'hold_worker_state'
    candidates=[];quarantined=False;asset_deferred=False
    for unit in INTERVALS:
        if unit==RENDERER and not renderer_pending:continue
        row=state['jobs'].get(unit,{'last_attempt':0,'due':0})
        if (row.get('quarantined') is True or properties[unit].get('ActiveState')!='inactive'
                or properties[unit].get('Result')!='success'):
            quarantined=True;continue
        last,due=row['last_attempt'],row['due']
        if any(type(v) is not int or v<0 for v in (last,due)) or last>now:
            raise ValueError('DISPATCH_STATE_TIMING')
        if due<=now:
            if unit==ASSET and asset_budget_ok is not True:
                asset_deferred=True;continue
            candidates.append((last,due,unit))
    if not candidates:return None,'deferred_asset_resource_budget' if asset_deferred else 'hold_worker_state' if quarantined else 'idle'
    return min(candidates)[2],'ready'

def tick(state,properties,renderer_pending,now,slot_busy,resource_ok,save,execute,*,apply=False,timers_retired=False,clock=None,asset_budget_ok=True):
    unit,reason=select(state,properties,renderer_pending,now,slot_busy,resource_ok,asset_budget_ok=asset_budget_ok)
    result={'contract':CONTRACT,'state':reason,'unit':unit,'execution_performed':False,'dispatch_attempted':False,'timers_retired':timers_retired,'certificate_verified':False}
    if unit is None or not apply:return result
    if not timers_retired:return dict(result,state='hold_original_timers_active')
    state['inflight']={'unit':unit,'started_at':now}
    save(state)
    # If the call times out or its outcome cannot be established, preserve the
    # dispatch intent. Do not replay it automatically.
    try:ok=execute(unit)
    except (OSError,ValueError,subprocess.SubprocessError):ok=False
    finished=max(now,int(clock())) if clock is not None else now
    if ok==PREFLIGHT_DEFERRED:
        # No systemctl start was issued. Clear the intent and retain the
        # previous fairness age; a transient admission race is not uncertainty.
        row=state['jobs'].setdefault(unit,{'last_attempt':0,'due':0})
        row.update(due=finished+RECHECK_SECONDS,last_outcome=PREFLIGHT_DEFERRED)
        state['inflight']=None;save(state)
        return dict(result,state=PREFLIGHT_DEFERRED,dispatch_attempted=False)
    if ok==WORKER_DEFERRED:
        # A bound coordinator deferral is not completed browser work.
        # Preserve fairness age and release the known-completed dispatch.
        row=state['jobs'].setdefault(unit,{'last_attempt':0,'due':0})
        row.update(due=finished+RECHECK_SECONDS,last_outcome=WORKER_DEFERRED)
        state['inflight']=None;save(state)
        return dict(result,state=WORKER_DEFERRED,dispatch_attempted=True,execution_performed=False)
    if ok==WORKER_FAILED:
        state['jobs'][unit]={'last_attempt':now,'due':finished+INTERVALS[unit],
                             'quarantined':True,'last_outcome':WORKER_FAILED}
        state['inflight']=None;save(state)
        return dict(result,state=WORKER_FAILED,dispatch_attempted=True,execution_performed=True)
    if ok is not True:return dict(result,state='hold_uncertain_dispatch',dispatch_attempted=True,execution_performed=None)
    state['jobs'][unit]={'last_attempt':now,'due':finished+INTERVALS[unit]}
    state['inflight']=None
    save(state)
    return dict(result,state='worker_returned_not_certified',dispatch_attempted=True,execution_performed=True)

def props(unit,*fields,timeout=10):
    raw=subprocess.check_output(['systemctl','show',unit,*[a for f in fields for a in ('-p',f)]],text=True,timeout=timeout)
    return dict(line.split('=',1) for line in raw.splitlines() if '=' in line)

def workers():
    return {u:props(u,'LoadState','NeedDaemonReload','ExecStart','ActiveState','Result','Type') for u in INTERVALS}

def retired(*,timeout=10):
    return all(props(u.replace('.service','.timer'),'ActiveState','UnitFileState',timeout=timeout)==
               {'ActiveState':'inactive','UnitFileState':'disabled'} for u in INTERVALS)

def resource_ok():
    return subprocess.run(['python3',GUARD],capture_output=True,timeout=6).returncode==0

def asset_resource_ok():
    # Mirror the stricter existing asset service ceiling; never relax either guard.
    try:load=os.getloadavg()[0]
    except (OSError,ValueError,IndexError):return False
    return math.isfinite(load) and 0<=load<ASSET_LOAD_CEILING

def renderer_pending(now):
    queue=read_private(RENDERER_ROOT/'queue.json')
    try:state=read_private(RENDERER_ROOT/'state.json')
    except FileNotFoundError:state={'contract':STATE_CONTRACT,'jobs':{}}
    observed=project(queue,state,now)
    # An explicitly queued new environment has no historical state until
    # the worker runs. Give it an opportunity; the worker still validates
    # identity and initializes its own record, not the observation layer.
    return bool(observed['pending_review_order'] or
                any(row['state']=='unobserved' for row in observed['jobs']))

def atomic(state):
    with tempfile.NamedTemporaryFile(dir=ROOT,delete=False) as f:
        name=f.name
        f.write(json.dumps(state,sort_keys=True).encode());f.flush();os.fsync(f.fileno())
    os.replace(name,ROOT/'state.json')
    fd=os.open(ROOT,os.O_RDONLY|os.O_DIRECTORY)
    try:os.fsync(fd)
    finally:os.close(fd)

def journal_completed(unit,rows,started_us,finished_us):
    """Require one exact manager start/finish pair in the current call window."""
    if unit not in INTERVALS or not 0<started_us<=finished_us:return False
    starts=[];ends=[]
    for row in rows:
        if row.get('_PID')!='1' or row.get('_UID')!='0' or row.get('UNIT')!=unit or row.get('JOB_TYPE')!='start':continue
        try:stamp=int(row['__MONOTONIC_TIMESTAMP'])
        except (KeyError,ValueError,TypeError):return False
        if not started_us<=stamp<=finished_us:continue
        identity=row.get('INVOCATION_ID')
        if not isinstance(identity,str) or not re.fullmatch('[a-f0-9]{32}',identity):return False
        event=(stamp,identity,row.get('_BOOT_ID'))
        if row.get('MESSAGE_ID')=='7d4958e842da4a758f6c1cdc7b36dcc5':starts.append(event)
        elif row.get('MESSAGE_ID')=='39f53479d3a045ac8e11786248231fbf' and row.get('JOB_RESULT')=='done':ends.append(event)
        else:return False
    return (len(starts)==len(ends)==1 and starts[0][0]<=ends[0][0]
            and starts[0][1:]==ends[0][1:] and bool(starts[0][2]))

def asset_journal_deferred(rows,started_us,finished_us):
    # Require the same exact successful manager pair used by the existing
    # completion verifier plus one root-owned worker marker in that invocation.
    if not journal_completed(ASSET,rows,started_us,finished_us):return False
    starts=[r for r in rows if r.get('_PID')=='1' and r.get('_UID')=='0'
        and r.get('UNIT')==ASSET and r.get('JOB_TYPE')=='start'
        and r.get('MESSAGE_ID')=='7d4958e842da4a758f6c1cdc7b36dcc5'
        and started_us<=int(r['__MONOTONIC_TIMESTAMP'])<=finished_us]
    start=starts[0]
    ends=[r for r in rows if r.get('_PID')=='1' and r.get('_UID')=='0'
        and r.get('UNIT')==ASSET and r.get('JOB_TYPE')=='start'
        and r.get('MESSAGE_ID')=='39f53479d3a045ac8e11786248231fbf'
        and started_us<=int(r['__MONOTONIC_TIMESTAMP'])<=finished_us]
    lower,upper=int(start['__MONOTONIC_TIMESTAMP']),int(ends[0]['__MONOTONIC_TIMESTAMP'])
    worker=[]
    for r in rows:
        if (r.get('_SYSTEMD_UNIT')!=ASSET or r.get('_UID')!='0'
            or r.get('_SYSTEMD_INVOCATION_ID')!=start['INVOCATION_ID']
            or r.get('_BOOT_ID')!=start['_BOOT_ID']):continue
        try:stamp=int(r['__MONOTONIC_TIMESTAMP'])
        except (ValueError,KeyError,TypeError):return False
        if lower<=stamp<=upper:worker.append(r.get('MESSAGE'))
    # The coordinator returns immediately on either marker, without admitting
    # its child. Any other worker message makes this classification ambiguous.
    return len(worker)==1 and isinstance(worker[0],str) and worker[0] in ASSET_DEFER_MARKERS

def completed_worker_outcome(unit,started_us,finished_us):
    if unit!=ASSET:return True
    try:
        raw=subprocess.check_output(['journalctl','-b','-u',unit,'-n','128',
            '-o','json','--no-pager',
            '--output-fields=UNIT,JOB_TYPE,JOB_RESULT,MESSAGE_ID,INVOCATION_ID,_PID,_UID,_BOOT_ID,_SYSTEMD_UNIT,_SYSTEMD_INVOCATION_ID,MESSAGE'],
            text=True,timeout=3)
        rows=[json.loads(line) for line in raw.splitlines()]
        if asset_journal_deferred(rows,started_us,finished_us):return WORKER_DEFERRED
    except (OSError,ValueError,TypeError,KeyError,subprocess.SubprocessError):pass
    # Unavailable supplemental journal never claims a deferral or certificate.
    # Retain the pre-existing verified manager completion semantics.
    return True

def manager_journal_completed(unit,started_us,finished_us,*,timeout=10):
    # Current boot only, bounded manager records, no message text persisted.
    raw=subprocess.check_output(['journalctl','-b','-u',unit,'_PID=1',
        '-n','64','-o','json','--no-pager',
        '--output-fields=UNIT,JOB_TYPE,JOB_RESULT,MESSAGE_ID,INVOCATION_ID,_PID,_UID,_BOOT_ID'],
        text=True,timeout=timeout)
    return journal_completed(unit,[json.loads(line) for line in raw.splitlines()],
                             started_us,finished_us)

def settled_manager_completion(unit,started_us,returned_us):
    # systemctl can return before journald has made the final manager record
    # queryable. Never start the worker again; re-observe within a bounded
    # window only, while the dispatcher owns its lock.
    deadline=returned_us+2_000_000
    for attempt in range(5):
        now=time.monotonic_ns()//1000
        if now>deadline:return False
        current=props(unit,'ActiveState','Result','ExecMainStartTimestampMonotonic',timeout=1)
        if current.get('ActiveState')!='inactive' or current.get('Result')!='success':
            return False
        if not retired(timeout=1):return False
        if manager_journal_completed(unit,started_us,min(now,deadline),timeout=1):
            return True
        if attempt<4:time.sleep(0.25)
    return False

def execute(unit):
    # Re-check identity, timer state and admission before the original service.
    # The service still acquires its own shared lock; this is not a reservation.
    if unit not in INTERVALS:return False
    if not retired() or not resource_ok() or observe_slot()['slot_busy'] is not False:return PREFLIGHT_DEFERRED
    if unit==ASSET and not asset_resource_ok():return PREFLIGHT_DEFERRED
    current=workers()
    if (not bound_service(current[RENDERER]) or not bound_asset_service(current[ASSET])
        or any(p['ActiveState'] not in ('inactive','failed') or p['Type']!='oneshot' for p in current.values())
        or current[unit]['ActiveState']!='inactive' or current[unit]['Result']!='success'):return PREFLIGHT_DEFERRED
    before=props(unit,'ExecMainStartTimestampMonotonic').get('ExecMainStartTimestampMonotonic')
    if before is None:return PREFLIGHT_DEFERRED
    if unit==ASSET and not asset_resource_ok():return PREFLIGHT_DEFERRED
    started_us=time.monotonic_ns()//1000
    proc=subprocess.run(['systemctl','start',unit],check=False,timeout=1170,capture_output=True)
    finished_us=time.monotonic_ns()//1000
    after=props(unit,'ExecMainStartTimestampMonotonic','ActiveState','Result')
    # Inactive oneshots can be garbage-collected when no original timer
    # retains them. A zero timestamp is not proof of a missing invocation.
    if after.get('ExecMainStartTimestampMonotonic') in (None,'0'):
        if (proc.returncode==0 and after.get('ActiveState')=='inactive'
                and after.get('Result')=='success'
                and settled_manager_completion(unit,started_us,finished_us)):
            return completed_worker_outcome(unit,started_us,time.monotonic_ns()//1000)
        return False
    if after.get('ExecMainStartTimestampMonotonic')==before:return False
    if proc.returncode==0 and after.get('ActiveState')=='inactive' and after.get('Result')=='success':
        return completed_worker_outcome(unit,started_us,finished_us)
    if (proc.returncode!=0 and after.get('ActiveState') in ('inactive','failed')
        and after.get('Result') in ('exit-code','signal','core-dump','timeout','resources','oom-kill')):
        return WORKER_FAILED
    return False

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--dispatch',action='store_true');a=p.parse_args()
    def run():
        try:state=read_private(ROOT/'state.json')
        except FileNotFoundError:state=initial()
        now=int(time.time())
        result=tick(state,workers(),renderer_pending(now),now,observe_slot()['slot_busy'],
            resource_ok(),atomic,execute,apply=a.dispatch,timers_retired=retired(),clock=time.time,asset_budget_ok=asset_resource_ok())
        print(json.dumps(result,sort_keys=True))
    if not a.dispatch:
        run();return
    st=ROOT.stat()
    if ROOT.resolve()!=ROOT or not ROOT.is_dir() or st.st_uid!=0 or (st.st_mode&0o777)!=0o700:
        raise ValueError('PRIVATE_DISPATCH_ROOT_REQUIRED')
    with os.fdopen(os.open(ROOT/'dispatch.lock',os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW,0o600),'a+') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        run()

if __name__=='__main__':main()
