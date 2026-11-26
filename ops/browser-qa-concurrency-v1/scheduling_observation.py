"""Read-only manager and journal observation for the original coordinator."""
import json, os, re, subprocess, time
from scheduling_review import review

COORDINATOR='/opt/mad4b-company-provisioning/ops/browser-qa-concurrency-v1/qa-coordinator.sh'
UNIT=re.compile(r'mad4b-[a-z0-9_.-]+\.service')
JOB=re.compile(r'[a-z][a-z0-9_.-]{0,95}')

def coordinator_job(properties):
    if properties.get('LoadState')!='loaded' or properties.get('NeedDaemonReload')!='no':
        return None
    command=properties.get('ExecStart','')
    # Direct coordinator argv with exactly one literal job, not a shell program.
    match=re.fullmatch(r'\{ path='+re.escape(COORDINATOR)+r' ; argv\[\]='+re.escape(COORDINATOR)+r' ([a-z][a-z0-9_.-]{0,95}) ; [^{}]* \}',command)
    return match.group(1) if match and match.group(1)!='manual' else None

def journal_summary(entries,unit,job,now,start):
    events=[]
    for row in entries:
        if row.get('_SYSTEMD_UNIT')!=unit:continue
        msg=row.get('MESSAGE')
        if msg not in ('MAD4B_BROWSER_QA_ADMITTED job='+job,'MAD4B_BROWSER_QA_DEFERRED_LOCK job='+job):continue
        stamp=row.get('__REALTIME_TIMESTAMP','')
        if not isinstance(stamp,str) or not re.fullmatch(r'[0-9]{1,19}',stamp):continue
        epoch=int(stamp)//1000000
        if start<=epoch<=now:events.append((int(stamp),msg.startswith('MAD4B_BROWSER_QA_ADMITTED')))
    events.sort()
    pending=[]
    for stamp,admitted in events:
        if admitted:pending=[]
        else:pending.append(stamp//1000000)
    return {'admitted_count':sum(a for _,a in events),'deferred_count':sum(not a for _,a in events),
            'deferred_since_last_admission':len(pending),
            'first_observed_pending_deferral_at':min(pending) if pending else None,
            'last_admitted_at':max((s//1000000 for s,a in events if a),default=None),
            'verified_at':None,'journal_is_certificate':False}

def observation(timers,properties,journals,now,load):
    rows=[];jobs=[];seen=set()
    for t in timers:
        unit=t.get('activates','')
        if not isinstance(unit,str) or not UNIT.fullmatch(unit):continue
        p=properties.get(unit,{})
        job=coordinator_job(p)
        if not job:continue
        if unit in seen:raise ValueError('DUPLICATE_COORDINATOR_TIMER')
        seen.add(unit)
        next_us=t.get('next')
        next_at=next_us//1000000 if type(next_us) is int and 0<next_us<2**63 else None
        j=journal_summary(journals.get(unit,[]),unit,job,now,max(0,now-86400))
        # A pending lock deferral is an observed backlog hint, not a new
        # authoritative timer or evidence of an unsuccessful certificate.
        due=j['first_observed_pending_deferral_at']
        if due is None:due=next_at
        rows.append({'unit':unit,'timer':t.get('unit'),'job':job,'next_timer_at':next_at,
            'backlog_review_at':due,'service_state':p.get('ActiveState'),
            'service_result':p.get('Result'),'journal':j,
            'dependency_source_state':'unobserved','execution_authorized':False})
        if due is not None:
            jobs.append({'id':unit,'due_at':due,'last_verified_at':None,
                'evidence_valid_until':None,'deferred_count':j['deferred_since_last_admission'],
                'source_state':'unobserved'})
    return {'contract':'mad4b.browser-qa-live-observation.v1','observed_at':now,
        'jobs':sorted(rows,key=lambda x:x['unit']),'observed_job_count':len(rows),
        'coverage':'direct coordinator services in manager timer list; journal window 24h, bounded tail',
        'slot_observed':False,'review':review(jobs,now,slot_busy=None,load=load),
        'authorizing':False,'execution_performed':False}

def read_command(args):
    raw=subprocess.run(args,check=True,capture_output=True,timeout=15).stdout
    if len(raw)>4*1024*1024:raise ValueError('OBSERVATION_LIMIT')
    return raw.decode()

def observe():
    now=int(time.time())
    timers=json.loads(read_command(['systemctl','list-timers','--all','--no-pager','--output=json']))
    if not isinstance(timers,list) or len(timers)>512:raise ValueError('TIMER_LIMIT')
    units=sorted({t['activates'] for t in timers if isinstance(t.get('activates'),str) and UNIT.fullmatch(t['activates'])})
    props={};journals={}
    if units:
        raw=read_command(['systemctl','show','--no-pager','-p','Id','-p','LoadState','-p','NeedDaemonReload','-p','ExecStart','-p','ActiveState','-p','Result',*units])
        for block in raw.strip().split('\n\n'):
            p=dict(line.split('=',1) for line in block.splitlines() if '=' in line)
            if p.get('Id') in units:props[p['Id']]=p
    for unit,p in props.items():
        if not coordinator_job(p):continue
        raw=read_command(['journalctl','-u',unit,'--since=@'+str(now-86400),'--until=@'+str(now),'--no-pager','-n','512','-o','json','--output-fields=MESSAGE,_SYSTEMD_UNIT,__REALTIME_TIMESTAMP'])
        journals[unit]=[json.loads(line) for line in raw.splitlines() if line.startswith('{')]
    return observation(timers,props,journals,now,os.getloadavg()[0])

if __name__=='__main__':print(json.dumps(observe(),sort_keys=True,indent=2))
