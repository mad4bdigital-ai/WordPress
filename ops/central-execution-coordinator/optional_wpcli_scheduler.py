#!/usr/bin/env python3
"""Bounded optional graph scheduling. No signed jobs, grants, or release actions."""
import argparse, fcntl, json, os, re, stat, subprocess, tempfile, time
from pathlib import Path
from execution_dependency_review import maintenance_order
TASKS={'source':('mad4b-graph-coverage-source.service','tours-dev'),'wayfa':('mad4b-graph-coverage-wayfa.service','wayfatours'),'faore':('mad4b-faore-stdio-observe.service',None)}
PERIODS={'source':900,'wayfa':900,'faore':300}
SHARED_LOCK=Path('/run/lock/mad4b-central-wpcli-site.lock')
STATE=Path('/var/lib/mad4b-optional-wpcli-scheduler/state.json')
SIGNALS=Path('/var/lib/mad4b-public-html-epoch')
INTERVAL=900; RETRY=90; DEBOUNCE=120; STARVATION=1800

def choose(rows,now):
    order=maintenance_order(rows,now,PERIODS,STARVATION)
    return order[0] if order else None

def note_event(row,signal,now):
    if signal is not None and signal!=row.get('event_seen'):
        if row.get('event_seen') is not None:row['due']=min(row['due'],max(now,row.get('last_success',0)+DEBOUNCE))
        row['event_seen']=signal

def journal_completion(unit,after):
    # Unit state may be garbage-collected after oneshot completion. The explicit
    # ExecStopPost receipt is emitted by systemd for this fixed unit and boot.
    try:
        p=subprocess.run(['journalctl','-b','-u',unit,'--since','@'+str(after),'-o','json','--no-pager','-n','100'],capture_output=True,text=True,check=True,timeout=8)
        for line in reversed(p.stdout.splitlines()):
            d=json.loads(line);m=d.get('MESSAGE','')
            if d.get('_SYSTEMD_UNIT')!=unit or not isinstance(m,str):continue
            if m.startswith('MAD4B_OPTIONAL_COMPLETION '):
                parts=m.split()
                return {'success':parts==['MAD4B_OPTIONAL_COMPLETION','success','exited','0'],'marker':d.get('__CURSOR','')}
    except (OSError,ValueError,subprocess.SubprocessError):pass
    return None

def outcome(row,unit,now,interval=INTERVAL,receipt=None):
    pending=row.get('pending')
    if not pending or unit['active'] in ('active','activating','deactivating','reloading'):return
    if receipt is None and unit['marker']==pending['marker'] and now-pending['at']<120:return
    success=receipt['success'] if receipt is not None else unit['marker']!=pending['marker'] and unit['result']=='success' and unit['status']=='0' and unit['started']!='0'
    row.pop('pending',None)
    if success:
        row.update(last_success=now,due=now+interval,retry_after=0,deferrals=0,last_outcome='completed')
        if row.get('event_seen')!=pending.get('event_seen'):row['due']=now+DEBOUNCE
    else:row.update(retry_after=now+RETRY,deferrals=row.get('deferrals',0)+1,last_outcome='deferred_or_failed')

def status(unit):
    p=subprocess.run(['systemctl','show',unit,'-p','ActiveState','-p','Result','-p','ExecMainStatus','-p','InactiveEnterTimestampMonotonic','-p','ExecMainStartTimestampMonotonic'],capture_output=True,text=True,check=True,timeout=8)
    d=dict(line.split('=',1) for line in p.stdout.splitlines() if '=' in line)
    return dict(active=d['ActiveState'],result=d['Result'],status=d['ExecMainStatus'],marker=d['InactiveEnterTimestampMonotonic'],started=d['ExecMainStartTimestampMonotonic'])

def epoch(site):
    p=SIGNALS/(site+'.json')
    try:
        x=p.lstat()
        if not stat.S_ISREG(x.st_mode) or x.st_uid!=0 or x.st_mode&0o022 or x.st_size>8192:return None
        d=json.loads(p.read_text());v=d.get('new_epoch')
        if d.get('contract')=='mad4b.public-html.global-epoch.v1' and d.get('site')==site and isinstance(v,str) and re.fullmatch(r'g[a-f0-9]{12}',v):return v
    except (OSError,ValueError):pass
    return None

def atomic(data):
    fd,p=tempfile.mkstemp(prefix='.state-',dir=STATE.parent)
    try:
        with os.fdopen(fd,'w') as f:json.dump(data,f,sort_keys=True);f.write('\n');f.flush();os.fsync(f.fileno())
        os.replace(p,STATE)
    finally:
        if os.path.exists(p):os.unlink(p)

def shared_slot_idle():
    # This advisory check complements (not replaces) the existing worker gates.
    try:
        fd=os.open(SHARED_LOCK,os.O_RDONLY|os.O_NOFOLLOW)
        try:
            m=os.fstat(fd)
            if not stat.S_ISREG(m.st_mode) or m.st_uid!=0 or m.st_mode&0o077:return False
            try:fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
            except BlockingIOError:return False
            finally:pass
            fcntl.flock(fd,fcntl.LOCK_UN);return True
        finally:os.close(fd)
    except OSError:return False

def renewal_window(assessment,now):
    # Existing Original312 keeper owns freshness semantics. Never sign or call the publisher here.
    if assessment.get('contract')!='mad4b.original312.adaptive-renewal.v1' or assessment.get('refresh_due') is not True:return None
    left=assessment.get('nearest_expiry_seconds');age=assessment.get('report_age_seconds');eligible=assessment.get('eligible_scopes')
    if type(left) is not int or type(age) is not int or type(eligible) is not int or eligible<1 or not 0<=age<=300 or not 0<left<=90:return None
    return now+left

def check_renewal_window(now):
    try:
        p=subprocess.run(['/usr/bin/python3','-B','/opt/mad4b-company-provisioning/bin/mad4b-original312-adaptive-keeper.py','--check-only'],capture_output=True,text=True,timeout=3,check=True)
        return renewal_window(json.loads(p.stdout),now)
    except (OSError,ValueError,subprocess.SubprocessError):return None

def reserve_renewal_window(data,expiry,now):
    # At most one short reservation per observed expiry, no extension of leases.
    if expiry is None or expiry<=now:return False
    prior=data.get('original312_maintenance_yield') or {}
    if abs(prior.get('expiry',0)-expiry)<=3:return now<prior.get('until',0)
    data['original312_maintenance_yield']={'expiry':expiry,'until':min(now+75,expiry)}
    return True

def last_cycle(now=None):
    # Reuse the committed cycle, not a second systemctl scan. Never dispatch here.
    now=int(time.time()) if now is None else now
    fd=os.open(STATE,os.O_RDONLY|os.O_NOFOLLOW)
    with os.fdopen(fd,'r') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077 or st.st_size>65536:raise ValueError('untrusted_scheduler_state')
        data=json.load(f)
    if data.get('contract')!='mad4b.optional-wpcli-scheduler.v1' or data.get('boot')!=Path('/proc/sys/kernel/random/boot_id').read_text().strip():raise ValueError('scheduler_cycle_generation_mismatch')
    cycle=data['last_cycle_observation'];r=cycle['result']
    if not 0<=now-cycle['observed_epoch']<=120 or r.get('contract')!=data['contract'] or r.get('inspect') is not False or set(r['tasks'])!=set(TASKS):raise ValueError('scheduler_cycle_stale_or_invalid')
    return r

def run(inspect=False):
    now=int(time.time());boot=Path('/proc/sys/kernel/random/boot_id').read_text().strip()
    if STATE.exists():
        data=json.loads(STATE.read_text())
        if data.get('contract')!='mad4b.optional-wpcli-scheduler.v1' or set(data.get('tasks',{})) not in ({'source','wayfa'},set(TASKS)):raise ValueError('invalid_scheduler_state')
        data['tasks'].setdefault('faore',{'due':now+120,'deferrals':0})
    else:data={'contract':'mad4b.optional-wpcli-scheduler.v1','boot':boot,'tasks':{k:{'due':now+i*90,'deferrals':0} for i,k in enumerate(TASKS)}}
    if data['boot']!=boot:
        data['boot']=boot
        for row in data['tasks'].values():row.pop('pending',None)
    rows=data['tasks'];units={k:status(unit) for k,(unit,_) in TASKS.items()}
    for k,row in rows.items():
        pending=row.get('pending'); receipt=journal_completion(TASKS[k][0],pending['at']) if pending and units[k]['active'] in ('inactive','failed') else None
        outcome(row,units[k],now,PERIODS[k],receipt)
        if TASKS[k][1] is not None:note_event(row,epoch(TASKS[k][1]),now)
    order=maintenance_order(rows,now,PERIODS,STARVATION);selected=order[0] if order else None;reason='no_due_work';dispatch=False
    if selected:
        active=any(v['active'] not in ('inactive','failed') for v in units.values()) or any(v.get('pending') for v in rows.values())
        if active:reason='optional_job_running'
        elif inspect:reason='inspect_only'
        elif reserve_renewal_window(data,check_renewal_window(now),now):reason='yield_optional_maintenance_to_original312_renewal_window'
        else:
            gate=subprocess.run(['/usr/bin/python3','/usr/local/libexec/mad4b-optional-work-admission.py'],capture_output=True,text=True,timeout=15)
            if gate.returncode:reason='resource_or_signed_priority_defer'
            else:
                if not shared_slot_idle():reason='existing_central_scheduler_busy'
                else:
                    p=subprocess.run(['systemctl','start','--no-block',TASKS[selected][0]],capture_output=True,text=True,timeout=10)
                    if p.returncode==0:
                        rows[selected]['pending']={'at':now,'marker':units[selected]['marker'],'event_seen':rows[selected].get('event_seen')};dispatch=True;reason='queued_original_unit'
                    else:reason='unit_start_failed'
            if not dispatch:
                rows[selected]['deferrals']=rows[selected].get('deferrals',0)+1;rows[selected]['retry_after']=now+RETRY
    result={'contract':data['contract'],'decision':reason,'selected':selected,'maintenance_order':order,'ordering_policy':'shared_dependency_review_period_normalized_v1','dispatched':dispatch,'tasks':{k:{'due_in_seconds':v['due']-now,'deferrals':v.get('deferrals',0),'starved':now-v['due']>=STARVATION,'pending':bool(v.get('pending')),'last_outcome':v.get('last_outcome'),'interval_seconds':PERIODS[k]} for k,v in rows.items()},'signed_jobs_unchanged':True,'inspect':inspect}
    if not inspect:
        data['last_cycle_observation']={'observed_epoch':now,'result':result}
        atomic(data)
    return result

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--inspect',action='store_true');a=p.parse_args()
    if a.inspect:print(json.dumps(run(True),sort_keys=True))
    else:
        with open(STATE.parent/'scheduler.lock','a') as f:
            fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB);print(json.dumps(run(),sort_keys=True))
