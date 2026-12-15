#!/usr/bin/env python3
"""Bounded optional graph scheduling. No signed jobs, grants, or release actions."""
import argparse, fcntl, json, os, re, stat, subprocess, tempfile, time, uuid
from pathlib import Path
from execution_dependency_review import maintenance_order
TASKS={'source':('mad4b-graph-coverage-source.service','tours-dev'),'wayfa':('mad4b-graph-coverage-wayfa.service','wayfatours'),'faore':('mad4b-faore-stdio-observe.service',None)}
PERIODS={'source':900,'wayfa':900,'faore':300}
# Existing non-authorizing observation units; no original jobs or grants.
OBSERVATIONS={
 'host_scope':('mad4b-company-host-scope-refresh.service',600,'company-full-host-authority-live-current.json'),
 'identity':('mad4b-company-identity-readiness.service',1200,'company-signed-v4-enrollment-plan-current.json'),
 'self_healing':('mad4b-company-self-healing.service',900,'company-self-healing-current.json'),
 'native_contract':('mad4b-company-native-contract-reconcile.service',900,'company-native-contract-reconciliation-current.json'),
 'authority_evidence':('mad4b-company-authority-evidence.service',900,'company-authority-evidence-current.json'),
 'child_evidence':('mad4b-company-child-evidence-refresh.service',197,'company-reconcile-child-evidence-refresh-current.json'),
 'channel_projection':('mad4b-dispatch-channel-projection.service',300,'/opt/mad4b-company-transport/channel-governance-v1/integration-status.json'),
}
REPORT_ROOT=Path('/opt/mad4b-company-provisioning/reports')
TASKS.update({k:(v[0],None) for k,v in OBSERVATIONS.items()})
PERIODS.update({k:v[1] for k,v in OBSERVATIONS.items()})
DEPENDENCIES={'self_healing':{'identity':3600},
              'authority_evidence':{'self_healing':7200,'identity':7200,'native_contract':7200}}

def report_ns(task):
    if task not in OBSERVATIONS:return None
    try:
        st=(REPORT_ROOT/OBSERVATIONS[task][2]).lstat()
        if stat.S_ISREG(st.st_mode) and st.st_uid==0 and not st.st_mode&0o022:
            return st.st_mtime_ns
    except OSError:pass
    return None

def init_observation_rows(rows,now):
    for k in OBSERVATIONS:
        if k not in rows:
            stamp=report_ns(k)
            due=now if stamp is None else min(now+PERIODS[k],stamp//1000000000+PERIODS[k])
            rows[k]={'due':due,'deferrals':0}

def child_refresh_needed():
    """Use the original cheap, read-only preflight. Unknown is not success."""
    try:
        p=subprocess.run(['/usr/bin/python3',
            '/opt/mad4b-company-provisioning/bin/company-reconcile-child-evidence-refresh.py',
            '--need-refresh'],capture_output=True,text=True,timeout=8)
        d=json.loads(p.stdout)
        if (d.get('contract')!='mad4b.reconcile-child-evidence-refresh.v1'
            or d.get('jobs_created')!=0 or d.get('writes_to_tenant') is not False):
            return None
        ages=d.get('source_proof_ages_seconds')
        if not isinstance(ages,dict) or set(ages)!={'semantic','readiness','lifecycle'} or any(
            type(v) is not int or v<0 for v in ages.values()):return None
        if (p.returncode==1 and d.get('state')=='ALL_CHILDREN_RECENT'
            and d.get('selected') is None and ages['semantic']<540
            and ages['readiness']<540 and ages['lifecycle']<=1800):return False
        if p.returncode==0 and d.get('state')=='REFRESH_NEEDED' and d.get('selected') in ages:return True
    except (OSError,ValueError,AttributeError,subprocess.SubprocessError):pass
    return None

def child_report_verified():
    try:
        f=REPORT_ROOT/OBSERVATIONS['child_evidence'][2]
        st=f.lstat()
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or st.st_size>500000:return False
        d=json.loads(f.read_text())
        return (d.get('contract')=='mad4b.reconcile-child-evidence-refresh.v1'
                and d.get('state')=='ORIGINAL_LIVE_CHILD_REFRESH_VERIFIED'
                and d.get('selected') in ('semantic','readiness','lifecycle')
                and d.get('jobs_created')==0 and d.get('grants_issued') is False
                and d.get('writes_to_tenant') is False and d.get('producer_exit_code')==0)
    except (OSError,ValueError,AttributeError):return False

def shared_observation_epoch():
    # Diagnostic readback only; no original provider or WP-CLI invocation.
    try:
        import sys
        sys.path.insert(0,'/opt/mad4b-company-provisioning/bin')
        import company_shared_observation
        _,_,observed,_=company_shared_observation.load()
        return observed
    except (ImportError,OSError,ValueError,KeyError,TypeError,AttributeError):return None

def prefer_shared_observation(order,rows,now):
    # Coalesce only an already due and eligible consumer. Do not displace
    # starved work or clear any retry/admission condition.
    if not order or 'self_healing' not in order or order[0]=='self_healing':return order,False
    if any(now-rows[k]['due']>=STARVATION for k in order[:order.index('self_healing')]):
        return order,False
    observed=shared_observation_epoch()
    prior=report_ns('self_healing')
    # Require at least 30 seconds of remaining validity for service startup.
    if observed is None or not 0<=now-observed<=150 or (prior is not None and prior>=int(observed*1000000000)):
        return order,False
    return ['self_healing']+[k for k in order if k!='self_healing'],True

def request_native_priority(data,rows,now):
    # An operator-requested, bounded scheduling preference only.
    # Preserve existing retry, pending, resource and signed-job admission.
    prior=data.get('native_priority_request') or {}
    if now<prior.get('expires',0):return
    data['native_priority_request']={'requested':now,'expires':now+600,
                                     'report_before_ns':report_ns('native_contract')}
    rows['native_contract']['due']=min(rows['native_contract']['due'],now)

def native_priority_order(order,rows,data,now):
    req=data.get('native_priority_request') or {}
    stamp=report_ns('native_contract')
    before=req.get('report_before_ns')
    if not req:return order,False
    if now>=req.get('expires',0) or (stamp is not None and (before is None or stamp>before)):
        data.pop('native_priority_request',None)
        return order,False
    if 'native_contract' not in order:return order,False
    preceding=order[:order.index('native_contract')]
    if any(now-rows[k]['due']>=STARVATION for k in preceding):
        return order,False
    return ['native_contract']+[k for k in order if k!='native_contract'],True

def dependency_order(rows,now):
    blocked={}
    for k in reversed(tuple(DEPENDENCIES)):
        deps=DEPENDENCIES[k]
        if k not in rows or rows[k]['due']>now:continue
        stale=[]
        for dep,max_age in deps.items():
            stamp=report_ns(dep)
            if stamp is None or not -5<=now-stamp//1000000000<=max_age:
                stale.append(dep)
                # Do not clear retry or pending: admission and bounded backoff stay intact.
                rows[dep]['due']=min(rows[dep]['due'],now)
        if stale:blocked[k]=stale
    return [k for k in fair_order(rows,now) if k not in blocked],blocked

SHARED_LOCK=Path('/run/lock/mad4b-central-wpcli-site.lock')
STATE=Path('/var/lib/mad4b-optional-wpcli-scheduler/state.json')
SIGNALS=Path('/var/lib/mad4b-public-html-epoch')
INTERVAL=900; RETRY=90; DEBOUNCE=120; STARVATION=1800

# Keep original due dates for SLA and dependency evidence. Rotate eligible
# starved tasks by last opportunity; never clear a pending job or retry gate.
def fair_order(rows,now):
    order=maintenance_order(rows,now,PERIODS,STARVATION)
    starved=[k for k in order if now-rows[k]['due']>=STARVATION]
    starved.sort(key=lambda k:(rows[k].get('last_attempt',0),rows[k]['due'],k))
    return starved+[k for k in order if k not in starved]

RETRY_POLICY={'resource_deferred':(90,300),'slot_busy':(90,300),
              'priority_deferred':(90,300),'worker_failed':(300,3600),
              'evidence_not_advanced':(180,1800),'completion_unknown':(180,1800),
              'unit_start_failed':(180,1800)}

def note_retry(row,now,kind):
    base,cap=RETRY_POLICY[kind]
    # Historic total deferrals do not seed a new failure streak.
    streak=min(16,row.get('retry_streak',0)+1) if row.get('retry_kind')==kind else 1
    delay=min(cap,base*2**(streak-1))
    row.update(retry_kind=kind,retry_streak=streak,retry_after=now+delay,
               deferrals=row.get('deferrals',0)+1,last_attempt=now,
               last_outcome='deferred_or_failed')

def clear_retry(row):
    for key in ('retry_kind','retry_streak'):
        row.pop(key,None)

def completion_kind(result,status):
    if result=='exec-condition':return 'resource_deferred'
    if status=='75':return 'slot_busy'
    if result=='success' and status=='0':return 'completed'
    if result in ('exit-code','signal','timeout','core-dump','watchdog','oom-kill','resources'):
        return 'worker_failed'
    return 'completion_unknown'

def choose(rows,now):
    order=fair_order(rows,now)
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
                return {'success':parts==['MAD4B_OPTIONAL_COMPLETION','success','exited','0'],'marker':d.get('__CURSOR',''),
                        'kind':completion_kind(parts[1] if len(parts)>1 else '',parts[3] if len(parts)>3 else '')}
    except (OSError,ValueError,subprocess.SubprocessError):pass
    return None

def outcome(row,unit,now,interval=INTERVAL,receipt=None,report_advanced=None):
    pending=row.get('pending')
    if not pending or unit['active'] in ('active','activating','deactivating','reloading'):return
    if receipt is None and unit['marker']==pending['marker'] and now-pending['at']<120:return
    success=receipt['success'] if receipt is not None else unit['marker']!=pending['marker'] and unit['result']=='success' and unit['status']=='0' and unit['started']!='0'
    kind=receipt.get('kind','completion_unknown') if receipt is not None else (completion_kind(unit['result'],unit['status']) if unit['marker']!=pending['marker'] else 'completion_unknown')
    if success and report_advanced is False:success=False;kind='evidence_not_advanced'
    row.pop('pending',None)
    if success:
        clear_retry(row)
        row.update(last_success=now,due=now+interval,retry_after=0,deferrals=0,last_outcome='completed')
        if row.get('event_seen')!=pending.get('event_seen'):row['due']=now+DEBOUNCE
    else:note_retry(row,now,kind if kind in RETRY_POLICY else 'completion_unknown')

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

# A short, explicit operator reservation only yields this optional scheduler.
# It cannot start releases, stop workers, grant authority or waive any gate.
DEPLOYMENT_WINDOW_SECONDS=120
DEPLOYMENT_WINDOW_COOLDOWN=600
DEPLOYMENT_WINDOW_KEY='plugin_deployment_window'

def valid_deployment_window(row):
    return (isinstance(row,dict)
        and isinstance(row.get('id'),str) and re.fullmatch(r'[a-f0-9]{32}',row['id']) is not None
        and isinstance(row.get('scope'),str) and re.fullmatch(r'[a-z0-9][a-z0-9-]{0,79}:(?:staging|production)',row['scope']) is not None
        and isinstance(row.get('package_sha256'),str) and re.fullmatch(r'[a-f0-9]{64}',row['package_sha256']) is not None
        and type(row.get('requested')) is int and row['requested']>=0
        and type(row.get('expires')) is int and row['expires']==row['requested']+DEPLOYMENT_WINDOW_SECONDS
        and type(row.get('released')) is bool)

def active_deployment_window(data,now):
    row=data.get(DEPLOYMENT_WINDOW_KEY)
    if valid_deployment_window(row) and not row['released'] and row['requested']<=now<row['expires']:
        return row
    return None

def request_deployment_window(data,scope,digest,now):
    candidate={'id':uuid.uuid4().hex,'scope':scope,'package_sha256':digest,
               'requested':now,'expires':now+DEPLOYMENT_WINDOW_SECONDS,'released':False}
    if not valid_deployment_window(candidate):raise ValueError('invalid_deployment_window_request')
    prior=data.get(DEPLOYMENT_WINDOW_KEY)
    if prior is not None:
        if not valid_deployment_window(prior):raise ValueError('invalid_deployment_window_state')
        if active_deployment_window(data,now):
            return 'already_reserved' if (prior['scope'],prior['package_sha256'])==(scope,digest) else 'reservation_busy'
        if now<prior['requested']+DEPLOYMENT_WINDOW_COOLDOWN:return 'reservation_cooldown'
    data[DEPLOYMENT_WINDOW_KEY]=candidate
    return 'reserved'

def release_deployment_window(data,window_id,now):
    if not isinstance(window_id,str) or not re.fullmatch(r'[a-f0-9]{32}',window_id):
        raise ValueError('invalid_deployment_window_id')
    row=active_deployment_window(data,now)
    if row is None or row['id']!=window_id:return 'reservation_not_matched'
    row['released']=True
    return 'released'

def run(inspect=False,prioritize_native=False,reserve_deployment=None,release_deployment=None):
    now=int(time.time());boot=Path('/proc/sys/kernel/random/boot_id').read_text().strip()
    if STATE.exists():
        data=json.loads(STATE.read_text())
        known=set(data.get('tasks',{}))
        if data.get('contract')!='mad4b.optional-wpcli-scheduler.v1' or not {'source','wayfa'}<=known<=set(TASKS):raise ValueError('invalid_scheduler_state')
        data['tasks'].setdefault('faore',{'due':now+120,'deferrals':0})
    else:data={'contract':'mad4b.optional-wpcli-scheduler.v1','boot':boot,'tasks':{k:{'due':now+i*90,'deferrals':0} for i,k in enumerate(TASKS)}}
    if data['boot']!=boot:
        data['boot']=boot
        data.pop(DEPLOYMENT_WINDOW_KEY,None)
        for row in data['tasks'].values():row.pop('pending',None)
    rows=data['tasks'];init_observation_rows(rows,now);units={k:status(unit) for k,(unit,_) in TASKS.items()}
    for k,row in rows.items():
        pending=row.get('pending'); receipt=journal_completion(TASKS[k][0],pending['at']) if pending and units[k]['active'] in ('inactive','failed') else None
        advanced=None
        if pending and k in OBSERVATIONS:
            stamp=report_ns(k);prior=pending.get('report_before_ns')
            advanced=stamp is not None and (prior is None or stamp>prior)
            if k=='child_evidence' and advanced:advanced=child_report_verified()
        outcome(row,units[k],now,PERIODS[k],receipt,advanced)
        if TASKS[k][1] is not None:note_event(row,epoch(TASKS[k][1]),now)
    # A healthy child fleet needs no expensive producer run. Preserve last_success:
    # a fresh-readiness check is not a new source proof.
    child=rows['child_evidence']
    if (now>=child['due'] and now>=child.get('retry_after',0)
        and not child.get('pending') and units['child_evidence']['active'] in ('inactive','failed')):
        if child_refresh_needed() is False:
            clear_retry(child)
            child.update(due=now+PERIODS['child_evidence'],retry_after=0,deferrals=0,
                         last_outcome='already_fresh_no_dispatch')
    if prioritize_native and not inspect:request_native_priority(data,rows,now)
    order,blocked=dependency_order(rows,now)
    order,shared_preferred=prefer_shared_observation(order,rows,now)
    order,native_preferred=native_priority_order(order,rows,data,now)
    selected=order[0] if order else None;reason='dependencies_stale' if blocked else 'no_due_work';dispatch=False
    mono=int(time.monotonic())
    action=None
    if reserve_deployment is not None:
        if inspect:raise ValueError('inspect_cannot_reserve')
        action=request_deployment_window(data,*reserve_deployment,mono)
    elif release_deployment is not None:
        if inspect:raise ValueError('inspect_cannot_release')
        action=release_deployment_window(data,release_deployment,mono)
    window=active_deployment_window(data,mono)
    active=any(v['active'] not in ('inactive','failed') for v in units.values()) or any(v.get('pending') for v in rows.values())
    if action is not None:reason='plugin_deployment_'+action
    elif selected:
        if active:reason='optional_job_running'
        elif inspect:reason='inspect_only'
        elif reserve_renewal_window(data,check_renewal_window(now),now):reason='yield_optional_maintenance_to_original312_renewal_window'
        elif window is not None:reason='yield_optional_maintenance_to_plugin_deployment_window'
        else:
            gate=subprocess.run(['/usr/bin/python3','/usr/local/libexec/mad4b-optional-work-admission.py'],capture_output=True,text=True,timeout=15)
            if gate.returncode:reason='resource_or_signed_priority_defer'
            else:
                if not shared_slot_idle():reason='existing_central_scheduler_busy'
                else:
                    before=report_ns(selected)
                    p=subprocess.run(['systemctl','start','--no-block',TASKS[selected][0]],capture_output=True,text=True,timeout=10)
                    if p.returncode==0:
                        rows[selected]['last_attempt']=now
                        rows[selected]['pending']={'at':now,'marker':units[selected]['marker'],'event_seen':rows[selected].get('event_seen'),'report_before_ns':before};dispatch=True;reason='queued_original_unit'
                    else:reason='unit_start_failed'
            if not dispatch:
                note_retry(rows[selected],now,{'existing_central_scheduler_busy':'slot_busy',
                    'resource_or_signed_priority_defer':'resource_deferred','unit_start_failed':'unit_start_failed',
                    'yield_optional_maintenance_to_original312_renewal_window':'priority_deferred'}.get(reason,'completion_unknown'))
    result={'contract':data['contract'],'decision':reason,'selected':selected,'maintenance_order':order,'blocked_dependencies':blocked,'shared_observation_preferred':shared_preferred,'native_priority_preferred':native_preferred,'native_priority_expires':(data.get('native_priority_request') or {}).get('expires'),'ordering_policy':'eligible_starved_rotation_adaptive_retry_v2','dispatched':dispatch,'tasks':{k:{'due_in_seconds':v['due']-now,'deferrals':v.get('deferrals',0),'starved':now-v['due']>=STARVATION,'pending':bool(v.get('pending')),'last_outcome':v.get('last_outcome'),'interval_seconds':PERIODS[k],'retry_kind':v.get('retry_kind'),'retry_streak':v.get('retry_streak',0),'retry_in_seconds':max(0,v.get('retry_after',0)-now)} for k,v in rows.items()},'signed_jobs_unchanged':True,'inspect':inspect}
    result['plugin_deployment_window']={
        'active':window is not None,'id':window['id'] if window else None,
        'scope':window['scope'] if window else None,
        'package_sha256':window['package_sha256'] if window else None,
        'remaining_seconds':window['expires']-mono if window else 0,
        'optional_scheduler_idle':not active,
        'resource_admitted':False,'deployment_authorized':False}
    if not inspect:
        data['last_cycle_observation']={'observed_epoch':now,'result':result}
        atomic(data)
    return result

if __name__=='__main__':
    p=argparse.ArgumentParser()
    modes=p.add_mutually_exclusive_group()
    modes.add_argument('--inspect',action='store_true')
    modes.add_argument('--prioritize-native',action='store_true')
    modes.add_argument('--reserve-plugin-deployment',nargs=2,metavar=('SCOPE','SHA256'))
    modes.add_argument('--release-plugin-deployment',metavar='WINDOW_ID')
    a=p.parse_args()
    if a.inspect:print(json.dumps(run(True),sort_keys=True))
    else:
        if (a.reserve_plugin_deployment or a.release_plugin_deployment) and os.geteuid()!=0:
            p.error('deployment reservation requires the existing root operator')
        with open(STATE.parent/'scheduler.lock','a') as f:
            fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB)
            print(json.dumps(run(prioritize_native=a.prioritize_native,
                reserve_deployment=a.reserve_plugin_deployment,release_deployment=a.release_plugin_deployment),sort_keys=True))
