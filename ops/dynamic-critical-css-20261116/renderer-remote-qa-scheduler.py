#!/usr/bin/env python3
"""One bounded registered-environment diagnostic stage per tick, never publication.

The root-private operator queue selects routes. No automatic environment enrollment,
timer installation, or changes to existing services.
"""
import argparse
import fcntl
import hashlib
import json
import os
import re
import stat
import subprocess
import tempfile
import time
from pathlib import Path

HERE=Path(__file__).resolve().parent
ROOT=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/renderer-remote-qa-scheduler')
CONTRACT='mad4b.renderer.remote-qa-queue.v1'
DEFER={'deferred_resource_budget','deferred_browser_busy','deferred_source_busy'}
DONE='diagnostic_stages_completed_not_certified'
SOURCE_TIMEOUT_BACKOFF=(120,240,480)
SOURCE_TIMEOUT_PHASES=frozenset({
    'identity_initial','catalog_initial','https_html','css_batch_first',
    'css_batch_second','catalog_recheck','identity_recheck','snapshot_prepare',
})

def private_directory(path):
    st=path.stat()
    if path.resolve()!=path or not stat.S_ISDIR(st.st_mode) or st.st_uid!=os.getuid() or stat.S_IMODE(st.st_mode)!=0o700:
        raise ValueError('PRIVATE_SCHEDULER_DIRECTORY_REQUIRED')

def read_json(path):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    with os.fdopen(fd,'rb') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=os.getuid() or st.st_mode&0o077 or st.st_size>1_000_000:
            raise ValueError('PRIVATE_SCHEDULER_JSON_REQUIRED')
        return json.load(f)

def atomic(path,doc):
    with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as f:
        name=f.name
        f.write(json.dumps(doc,sort_keys=True,separators=(',',':')).encode())
        f.flush();os.fsync(f.fileno())
    os.replace(name,path)
    fd=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY)
    try:os.fsync(fd)
    finally:os.close(fd)

def jobs(doc):
    if not isinstance(doc,dict) or set(doc)!={'contract','jobs'} or doc['contract']!=CONTRACT or not isinstance(doc['jobs'],list):
        raise ValueError('QUEUE_CONTRACT')
    result={}
    for row in doc['jobs']:
        if not isinstance(row,dict) or set(row)!={'scope','path'}:
            raise ValueError('QUEUE_JOB_CONTRACT')
        scope,path=row['scope'],row['path']
        if (not isinstance(scope,str) or not re.fullmatch('[a-z0-9][a-z0-9-]*:(?:staging|production|development|local)',scope)
            or not isinstance(path,str) or not re.fullmatch('/[A-Za-z0-9/_%.-]{0,345}',path)
            or '..' in path or '//' in path or re.search('%2f|%5c',path,re.I)
            or set(path.lower().split('/'))&{'cart','checkout','my-account','wp-admin','wp-json','order-pay'}):
            raise ValueError('QUEUE_REGISTERED_PUBLIC_ROUTE_REQUIRED')
        key=hashlib.sha256((scope+'|'+path).encode()).hexdigest()
        if key in result:raise ValueError('QUEUE_DUPLICATE_JOB')
        result[key]=row
    return result

def tick(queue,state,save,guard,execute,now,*,clock=None):
    """Schedule fairly by last attempt, preserve uncertain dispatch as HOLD."""
    entries=jobs(queue)
    if state.get('contract')!='mad4b.renderer.remote-qa-scheduler.v1' or not isinstance(state.get('jobs'),dict):
        raise ValueError('SCHEDULER_STATE_CONTRACT')
    records=state['jobs']
    for key in entries:
        row=records.setdefault(key,{'status':'ready','due':0,'last_attempt':0,'deferrals':0})
        if row['status']=='dispatching':
            row['status']='hold_uncertain_dispatch'
            save(state)
    eligible=[key for key in entries if records[key]['status'] in ('ready','deferred') and records[key]['due']<=now]
    if not eligible:return {'state':'idle','publication_authorized':False}
    key=min(eligible,key=lambda k:(records[k]['last_attempt'],k))
    record=records[key];job=entries[key]
    allowed,reason=guard()
    if not allowed:
        # Global pressure: do not touch the source or claim a dispatch.
        return {'state':'deferred_resource_budget','reason':reason,'publication_authorized':False}
    record.update(status='dispatching',last_attempt=now)
    save(state)
    try:result=execute(job)
    except (ValueError,OSError,subprocess.SubprocessError):
        record.update(status='hold_uncertain_dispatch')
        save(state)
        return {'state':record['status'],'job':job,'publication_authorized':False}
    # Fairness is still ordered by dispatch start. Retry spacing is measured
    # after the synchronous worker returns, not while source preparation or
    # Chromium is consuming resources. A backward wall-clock step must not
    # shorten the interval below the original start-based bound.
    finished=max(now,int(clock())) if clock is not None else now
    record['last_finished_at']=finished
    outcome=result.get('qa_state')
    if result.get('publication_authorized') is not False or result.get('scope')!=job['scope'] or result.get('path',result.get('route',{}).get('path'))!=job['path']:
        record.update(status='hold_receipt_identity')
    elif outcome=='deferred_source_busy' and not (
        result.get('chromium_executed') is False and result.get('mutation_performed') is False
        and result.get('preparation_phase')=='source' and result.get('preparation_reason')=='WPCLI_SOURCE_BUSY'):
        record.update(status='hold_receipt_identity')
    elif outcome=='deferred_source_timeout':
        if not (result.get('chromium_executed') is False
                and result.get('mutation_performed') is False
                and result.get('preparation_phase')=='source'
                and result.get('preparation_reason')=='PREPARATION_TIMEOUT'):
            record.update(status='hold_receipt_identity')
        else:
            # A bounded number of read-only source retries, never a browser
            # replay. Capacity deferrals must not reset the timeout budget.
            prior=record.get('source_timeout_streak',0)
            if type(prior) is not int or not 0<=prior<=len(SOURCE_TIMEOUT_BACKOFF)+1:
                record.update(status='hold_receipt_identity')
            else:
                count=min(prior+1,len(SOURCE_TIMEOUT_BACKOFF)+1)
                record['source_timeout_streak']=count
                if count<=len(SOURCE_TIMEOUT_BACKOFF):
                    record.update(status='deferred',deferrals=record['deferrals']+1,
                                  due=finished+SOURCE_TIMEOUT_BACKOFF[count-1])
                else:
                    record.update(status='hold_diagnostic',reason='source_timeout_retry_exhausted')
    elif outcome in DEFER:
        count=record['deferrals']+1
        record.update(status='deferred',deferrals=count,due=finished+min(900,60*2**min(count-1,4)))
    elif outcome=='checkpoint_ready':
        record.pop('source_timeout_streak',None)
        record.update(status='ready',deferrals=0,due=finished+60)
    elif outcome==DONE:
        record.pop('source_timeout_streak',None)
        record.update(status='diagnostic_complete',deferrals=0)
    else:
        record.update(status='hold_diagnostic',reason=str(outcome)[:160])
    record['last_outcome']=str(outcome)[:160]
    if isinstance(result.get('checkpoint_id'),str):record['checkpoint_id']=result['checkpoint_id']
    failure=result.get('failure')
    summary={}
    if record['status']=='hold_diagnostic' and isinstance(failure,dict):
        filename=failure.get('receipt_file')
        codes=failure.get('codes')
        if (failure.get('contract')=='mad4b.renderer.browser-failure.v1'
            and failure.get('scope')==job['scope'] and failure.get('path')==job['path']
            and failure.get('publication_authorized') is False
            and isinstance(filename,str) and re.fullmatch(r'failure-[a-f0-9]{64}[.]json',filename)
            and isinstance(codes,list) and 0<len(codes)<=32
            and all(isinstance(code,str) and re.fullmatch(r'[A-Za-z0-9_]{1,100}',code) for code in codes)
            and (failure.get('exit_code') is None or type(failure.get('exit_code')) is int)):
            summary={'failure_receipt':filename,'failure_codes':codes,'failure_exit_code':failure.get('exit_code')}
            record.update(summary)
    # Only accept a fixed vocabulary of pre-Chromium diagnostic reasons.
    # Never copy source stderr, and never label a possibly launched browser
    # as a safely retryable preparation failure.
    for field in ('preparation_phase','preparation_reason','source_timeout_phase','source_timeout_elapsed_ms'):
        record.pop(field,None)
    phase=result.get('preparation_phase');reason=result.get('preparation_reason')
    if (record['status'] in ('deferred','hold_diagnostic') and
        outcome in ('deferred_source_busy','deferred_source_timeout','hold_source_preparation','hold_input_validation')
        and result.get('chromium_executed') is False
        and result.get('mutation_performed') is False
        and phase in ('source','input_validation') and isinstance(reason,str)
        and re.fullmatch('[A-Z][A-Z0-9_]{1,79}',reason)):
        summary.update(preparation_phase=phase,preparation_reason=reason)
        record.update(summary)
    if outcome=='deferred_source_timeout' and record['status'] in ('deferred','hold_diagnostic'):
        timeout_phase=result.get('source_timeout_phase')
        elapsed=result.get('source_timeout_elapsed_ms')
        if (isinstance(timeout_phase,str) and timeout_phase in SOURCE_TIMEOUT_PHASES
                and type(elapsed) is int and 0<=elapsed<=1_100_000):
            telemetry={'source_timeout_phase':timeout_phase,'source_timeout_elapsed_ms':elapsed}
            summary.update(telemetry)
            record.update(telemetry)
        summary['source_timeout_streak']=record['source_timeout_streak']
        if record['status']=='hold_diagnostic':
            summary['reason']='source_timeout_retry_exhausted'
    if record['status'] in ('ready','deferred'):
        summary.update(finished_at=finished,retry_due_at=record['due'])
    save(state)
    return {'state':record['status'],'job':job,'outcome':outcome,'publication_authorized':False,**summary}

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--check-queue',action='store_true')
    a=p.parse_args()
    private_directory(ROOT)
    queue=read_json(ROOT/'queue.json')
    if a.check_queue:
        print(json.dumps({'queue_jobs':len(jobs(queue)),'publication_authorized':False}));return
    fd=os.open(ROOT/'scheduler.lock',os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'a+') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            print(json.dumps({'state':'scheduler_busy','publication_authorized':False}));return
        state_path=ROOT/'state.json'
        state=read_json(state_path) if state_path.exists() else {'contract':'mad4b.renderer.remote-qa-scheduler.v1','jobs':{}}
        def guard():
            proc=subprocess.run(['python3',str(HERE/'public-route-cpu-guard.py')],capture_output=True,text=True,timeout=6)
            return proc.returncode==0,proc.stdout.strip()[:180]
        def execute(job):
            proc=subprocess.run(['python3',str(HERE/'renderer-remote-browser-evidence.py'),'--scope',job['scope'],'--path',job['path'],'--qa','--max-stages','1'],
                capture_output=True,text=True,timeout=1100,check=True)
            return json.loads(proc.stdout)
        result=tick(queue,state,lambda s:atomic(state_path,s),guard,execute,int(time.time()),clock=time.time)
        print(json.dumps(result,sort_keys=True))

if __name__=='__main__':main()
