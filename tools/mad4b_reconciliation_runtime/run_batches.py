#!/usr/bin/env python3
"""Generic resume-aware batch orchestrator for JSON-reporting reconciliation executors.

An executor must accept --mode chunk/one and --apply, and emit JSON with
eligible, verified, remaining, errors and optional snapshot. No silent retries after an
ambiguous remote timeout; journal is stored locally on VPS outside webroot.
"""
import argparse, fcntl, json, os, subprocess, sys, time
from pathlib import Path
from checkpoint_contract import validate

DEFAULT_JOURNAL = Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs')

def record(path, event):
    path.parent.mkdir(parents=True, exist_ok=True)
    with os.fdopen(os.open(path,os.O_WRONLY|os.O_CREAT|os.O_APPEND,0o600),'a',encoding='utf8') as f:
        f.write(json.dumps(event, ensure_ascii=False, sort_keys=True)+'\n')
        f.flush();os.fsync(f.fileno())

def run(executor, mode, apply, journal, max_duration=None, batch_size=None, backup=False, full_site=False):
    if mode == 'one' and max_duration is not None:
        raise ValueError('one mode cannot be interrupted by an orchestrator time budget')
    started=time.monotonic();attempt=0;previous_remaining=None
    while True:
        if max_duration is not None and time.monotonic()-started>=max_duration:
            record(journal, {'status':'paused','reason':'time_budget','attempt':attempt})
            return 0
        attempt+=1
        args=[sys.executable,executor,'--mode',mode]+(['--batch-size',str(batch_size)] if batch_size is not None and mode=='chunk' else [])+(['--apply'] if apply else [])+(['--backup'] if backup else [])
        begin=time.monotonic()
        p=subprocess.run(args,capture_output=True,text=True)
        elapsed=round(time.monotonic()-begin,3)
        lines=[line for line in p.stdout.splitlines() if line.startswith('{')]
        try:result=json.loads(lines[-1]) if lines else None
        except json.JSONDecodeError:result=None
        event={'attempt':attempt,'status':'reported' if result else 'unknown',
               'elapsed_seconds':elapsed,'returncode':p.returncode,'result':result,
               'stderr_tail':p.stderr[-400:] if p.returncode else ''}
        record(journal,event)
        print(json.dumps(event,ensure_ascii=False),flush=True)
        if not result or p.returncode or result.get('errors'):
            return 1
        if apply and result.get('eligible',0)>0 and result.get('verified',0)>0 and backup and (not isinstance(result.get('snapshot'),str) or not result['snapshot'].strip()):
            record(journal,{'status':'halted','reason':'missing_snapshot_receipt'})
            return 2
        if not apply:
            return 0
        if any(type(result.get(k)) is not int or result[k]<0 for k in ('eligible','verified','remaining')) or not isinstance(result.get('errors'),list):
            record(journal,{'status':'halted','reason':'invalid_closure_report'})
            return 2
        if previous_remaining is not None and result['remaining']>=previous_remaining:
            record(journal,{'status':'halted','reason':'remaining_not_decreasing','remaining':result['remaining']})
            return 2
        previous_remaining=result['remaining']
        if result['remaining']==0:
            if full_site:
                gaps=validate(result)
                if gaps:
                    record(journal,{'status':'halted','reason':'checkpoint_closure_failed','gaps':gaps})
                    return 2
            return 0
        if mode=='one' or result['eligible']==0:
            record(journal,{'status':'halted','reason':'unclosed_remaining','remaining':result['remaining']})
            return 2
        if result.get('verified',0)<=0:
            record(journal,{'status':'halted','reason':'no_forward_progress'})
            return 2

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--executor',required=True)
    p.add_argument('--full-site',action='store_true',help='Require all full-site checkpoints before closure')
    p.add_argument('--mode',choices=['one','chunk'],default='chunk')
    p.add_argument('--apply',action='store_true')
    p.add_argument('--backup',action='store_true',help='Request per-batch snapshot (off by default)')
    p.add_argument('--run-id',required=True)
    p.add_argument('--time-budget-seconds',type=float,default=None)
    p.add_argument('--batch-size',type=int,default=None)
    a=p.parse_args()
    if a.batch_size is not None and a.batch_size<1:p.error('batch size must be positive')
    if not a.run_id.replace('-','').replace('_','').isalnum():p.error('run-id must be alphanumeric with hyphens/underscores')
    if a.time_budget_seconds is not None and a.time_budget_seconds<=0:p.error('time budget must be positive')
    path=Path(a.executor).resolve()
    if not path.is_file():p.error('executor does not exist')
    journal=DEFAULT_JOURNAL/(a.run_id+'.jsonl')
    if a.apply and not a.backup:p.error('--apply requires --backup and a verified rollback procedure')
    if journal.exists() and a.apply:p.error('apply run-id already has a journal; inspect remote state and choose a new run-id')
    lock=DEFAULT_JOURNAL/(a.run_id+'.lock')
    lock.parent.mkdir(parents=True,exist_ok=True)
    with os.fdopen(os.open(lock,os.O_WRONLY|os.O_CREAT,0o600),'w') as f:
        try:fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            print(json.dumps({'error':'RUN_ALREADY_ACTIVE','run_id':a.run_id}))
            return 3
        return run(str(path),a.mode,a.apply,journal,a.time_budget_seconds,a.batch_size,a.backup,a.full_site)
if __name__=='__main__':sys.exit(main())
