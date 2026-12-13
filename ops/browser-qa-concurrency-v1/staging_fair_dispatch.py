"""Opt-in staging dispatch through existing systemd workers; no new browser owner.

Preview is the default. Applying requires a private state directory and both
original timers disabled and inactive. Existing worker resource checks and
shared browser locks remain authoritative. A service exit is not certification.
"""
import argparse,fcntl,json,os,subprocess,tempfile,time
from pathlib import Path
from renderer_queue_observation import (UNIT as RENDERER, ROOT as RENDERER_ROOT,
    STATE_CONTRACT, bound_service, read_private, project)
from scheduling_observation import coordinator_job
from slot_observation import observe as observe_slot

ASSET='mad4b-native-asset-qualification.service'
INTERVALS={ASSET:90,RENDERER:120}
CONTRACT='mad4b.browser-qa-staging-dispatch.v1'
ROOT=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/browser-qa-staging-dispatch')
GUARD='/opt/mad4b-company-transport/renderer-release/ops/dynamic-critical-css-20261116/public-route-cpu-guard.py'

def initial():
    return {'contract':CONTRACT,'jobs':{},'inflight':None}

def select(state,properties,renderer_pending,now,slot_busy,resource_ok):
    if state.get('contract')!=CONTRACT or not isinstance(state.get('jobs'),dict):
        raise ValueError('DISPATCH_STATE_CONTRACT')
    if state.get('inflight') is not None:return None,'hold_uncertain_dispatch'
    if not resource_ok:return None,'deferred_resource_budget'
    if slot_busy is not False:return None,'deferred_shared_slot'
    if not bound_service(properties.get(RENDERER,{})) or coordinator_job(properties.get(ASSET,{}))!='asset-staging':
        return None,'hold_worker_identity'
    if any(properties[u].get('ActiveState')!='inactive' or properties[u].get('Result')!='success'
           or properties[u].get('Type')!='oneshot' for u in INTERVALS):
        return None,'hold_worker_state'
    candidates=[]
    for unit in INTERVALS:
        if unit==RENDERER and not renderer_pending:continue
        row=state['jobs'].get(unit,{'last_attempt':0,'due':0})
        last,due=row['last_attempt'],row['due']
        if any(type(v) is not int or v<0 for v in (last,due)) or last>now:
            raise ValueError('DISPATCH_STATE_TIMING')
        if due<=now:candidates.append((last,due,unit))
    if not candidates:return None,'idle'
    return min(candidates)[2],'ready'

def tick(state,properties,renderer_pending,now,slot_busy,resource_ok,save,execute,*,apply=False,timers_retired=False,clock=None):
    unit,reason=select(state,properties,renderer_pending,now,slot_busy,resource_ok)
    result={'contract':CONTRACT,'state':reason,'unit':unit,'execution_performed':False,'dispatch_attempted':False,'timers_retired':timers_retired,'certificate_verified':False}
    if unit is None or not apply:return result
    if not timers_retired:return dict(result,state='hold_original_timers_active')
    state['inflight']={'unit':unit,'started_at':now}
    save(state)
    # If the call times out or its outcome cannot be established, preserve the
    # dispatch intent. Do not replay it automatically.
    try:ok=execute(unit)
    except (OSError,ValueError,subprocess.SubprocessError):ok=False
    if ok is not True:return dict(result,state='hold_uncertain_dispatch',dispatch_attempted=True,execution_performed=None)
    finished=max(now,int(clock())) if clock is not None else now
    state['jobs'][unit]={'last_attempt':now,'due':finished+INTERVALS[unit]}
    state['inflight']=None
    save(state)
    return dict(result,state='worker_returned_not_certified',dispatch_attempted=True,execution_performed=True)

def props(unit,*fields):
    raw=subprocess.check_output(['systemctl','show',unit,*[a for f in fields for a in ('-p',f)]],text=True,timeout=10)
    return dict(line.split('=',1) for line in raw.splitlines() if '=' in line)

def workers():
    return {u:props(u,'LoadState','NeedDaemonReload','ExecStart','ActiveState','Result','Type') for u in INTERVALS}

def retired():
    return all(props(u.replace('.service','.timer'),'ActiveState','UnitFileState')==
               {'ActiveState':'inactive','UnitFileState':'disabled'} for u in INTERVALS)

def resource_ok():
    return subprocess.run(['python3',GUARD],capture_output=True,timeout=6).returncode==0

def renderer_pending(now):
    queue=read_private(RENDERER_ROOT/'queue.json')
    try:state=read_private(RENDERER_ROOT/'state.json')
    except FileNotFoundError:state={'contract':STATE_CONTRACT,'jobs':{}}
    observed=project(queue,state,now)
    return bool(observed['pending_review_order'])

def atomic(state):
    with tempfile.NamedTemporaryFile(dir=ROOT,delete=False) as f:
        name=f.name
        f.write(json.dumps(state,sort_keys=True).encode());f.flush();os.fsync(f.fileno())
    os.replace(name,ROOT/'state.json')
    fd=os.open(ROOT,os.O_RDONLY|os.O_DIRECTORY)
    try:os.fsync(fd)
    finally:os.close(fd)

def execute(unit):
    # Re-check identity, timer state and admission before the original service.
    # The service still acquires its own shared lock; this is not a reservation.
    if unit not in INTERVALS or not retired() or not resource_ok() or observe_slot()['slot_busy'] is not False:return False
    current=workers()
    if (not bound_service(current[RENDERER]) or coordinator_job(current[ASSET])!='asset-staging'
        or any(p['ActiveState']!='inactive' or p['Result']!='success' or p['Type']!='oneshot' for p in current.values())):return False
    before=props(unit,'ExecMainStartTimestampMonotonic').get('ExecMainStartTimestampMonotonic')
    subprocess.run(['systemctl','start',unit],check=True,timeout=1170,capture_output=True)
    after=props(unit,'ExecMainStartTimestampMonotonic','ActiveState','Result')
    return bool(after.get('ExecMainStartTimestampMonotonic') not in (None,'0',before)
                and after.get('ActiveState')=='inactive' and after.get('Result')=='success')

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--dispatch',action='store_true');a=p.parse_args()
    def run():
        try:state=read_private(ROOT/'state.json')
        except FileNotFoundError:state=initial()
        now=int(time.time())
        result=tick(state,workers(),renderer_pending(now),now,observe_slot()['slot_busy'],
            resource_ok(),atomic,execute,apply=a.dispatch,timers_retired=retired(),clock=time.time)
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
