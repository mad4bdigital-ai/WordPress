"""Read-only manager and journal observation for the original coordinator."""
import hashlib, json, os, re, stat, subprocess, time
from pathlib import Path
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

LOCK='/run/lock/mad4b-native-lazy-browser-global.lock'
DIRECT_SKIP='SKIP: another governed browser audit owns the shared lock'
def direct_worker_path(properties):
    if properties.get('LoadState')!='loaded' or properties.get('NeedDaemonReload')!='no':return None
    m=re.fullmatch(r'\{ path=(/opt/mad4b-company-provisioning/[a-zA-Z0-9_./-]+\.sh) ; argv\[\]=([^;]+) ; [^{}]* \}',properties.get('ExecStart',''))
    if not m or m.group(1)!=m.group(2) or m.group(1)==COORDINATOR or '..' in Path(m.group(1)).parts:return None
    return m.group(1)

def direct_lock_declaration(raw):
    # Exact consecutive original shell statements, lexical observation only.
    return bool(re.search(rb"(?m)^exec ([0-9]+)>/run/lock/mad4b-native-lazy-browser-global\.lock\nif ! flock -n \1;then echo 'SKIP: another governed browser audit owns the shared lock';exit 0;fi$",raw))

def read_direct_worker(name):
    p=Path(name)
    if any(x.is_symlink() for x in (p,*p.parents)):return None
    try:
        fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
        with os.fdopen(fd,'rb') as f:
            before=os.fstat(f.fileno())
            if not stat.S_ISREG(before.st_mode) or before.st_uid!=0 or before.st_gid!=0 or before.st_mode&0o022 or before.st_size>1048576:return None
            raw=f.read(1048577);after=os.fstat(f.fileno())
            if len(raw)!=before.st_size or (before.st_ino,before.st_size,before.st_mtime_ns)!=(after.st_ino,after.st_size,after.st_mtime_ns):return None
            return raw
    except OSError:return None

def direct_observation(timers,properties,journals,workers,now):
    rows=[]
    for t in timers:
        unit=t.get('activates','')
        p=properties.get(unit,{})
        path=direct_worker_path(p)
        if path not in workers:continue
        raw=workers[path]
        if not direct_lock_declaration(raw):continue
        stamps=[]
        for event in journals.get(unit,[]):
            if event.get('_SYSTEMD_UNIT')!=unit or event.get('MESSAGE')!=DIRECT_SKIP:continue
            stamp=event.get('__REALTIME_TIMESTAMP','')
            if isinstance(stamp,str) and re.fullmatch('[0-9]{1,19}',stamp):
                epoch=int(stamp)//1000000
                if now-86400<=epoch<=now:stamps.append(epoch)
        rows.append({'unit':unit,'timer':t.get('unit'),'script_path':path,
            'script_sha256':hashlib.sha256(raw).hexdigest(),'lock_declaration_observed':True,
            'observed_lock_skips':len(stamps),'last_observed_skip_at':max(stamps,default=None),
            'last_verified_at':None,'source_state':'unobserved','service_state':p.get('ActiveState'),
            'service_result':p.get('Result'),'execution_authorized':False})
    return sorted(rows,key=lambda x:(x['unit'],x['timer'] or ''))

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

def observation(timers,properties,journals,now,load,slot_busy=None):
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
        'slot_observed':slot_busy is not None,'review':review(jobs,now,slot_busy=slot_busy,load=load),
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
    props={};journals={};workers={}
    if units:
        raw=read_command(['systemctl','show','--no-pager','-p','Id','-p','LoadState','-p','NeedDaemonReload','-p','ExecStart','-p','ActiveState','-p','Result',*units])
        for block in raw.strip().split('\n\n'):
            p=dict(line.split('=',1) for line in block.splitlines() if '=' in line)
            if p.get('Id') in units:props[p['Id']]=p
    for unit,p in props.items():
        path=direct_worker_path(p)
        if path and path not in workers:
            candidate=read_direct_worker(path)
            if candidate is not None and direct_lock_declaration(candidate):workers[path]=candidate
        if not coordinator_job(p) and path not in workers:continue
        raw=read_command(['journalctl','-u',unit,'--since=@'+str(now-86400),'--until=@'+str(now),'--no-pager','-n','512','-o','json','--output-fields=MESSAGE,_SYSTEMD_UNIT,__REALTIME_TIMESTAMP'])
        journals[unit]=[json.loads(line) for line in raw.splitlines() if line.startswith('{')]
    from slot_observation import observe as observe_slot
    slot=observe_slot()
    result=observation(timers,props,journals,now,os.getloadavg()[0],slot_busy=slot['slot_busy'])
    result['slot_observation']=slot
    from renderer_queue_observation import observe as observe_renderer
    result['remote_renderer_observation']=observe_renderer(timers,props,int(time.time()))

    result['direct_worker_observation']=direct_observation(timers,props,journals,workers,now)
    result['direct_worker_count']=len(result['direct_worker_observation'])
    from coverage_observation import observe as observe_coverage
    result['historical_coverage_review']=observe_coverage(int(time.time()))
    result['coverage']+='; direct shell worker declarations reported separately, no indirect dependency discovery'
    return result

if __name__=='__main__':print(json.dumps(observe(),sort_keys=True,indent=2))
