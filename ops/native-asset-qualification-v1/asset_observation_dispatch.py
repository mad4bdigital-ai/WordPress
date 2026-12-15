"""Explicit-scope native asset observer; no publication, mutation or auto enrollment."""
import argparse,fcntl,hashlib,json,os,stat,subprocess,time
from pathlib import Path
from environment_target import catalogue
from mutation_guard import atomic_json,exclusive_run
from native_asset_qualification_worker import run,snapshot,plan,InitialSourceUnavailable
from registered_asset_scope import inventory,select_scope,registered_target,checkpoint_directory,scope_environment
from asset_renderer_handoff import propose_routes,private_observation

ROOT=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/asset-observation-environment-v1')
LOCK=Path('/run/lock/mad4b-native-lazy-browser-global.lock')
GUARD=Path('/opt/mad4b-company-transport/renderer-release/ops/dynamic-critical-css-20261116/public-route-cpu-guard.py')
CONTRACT='mad4b.native-asset-environment-schedule.v1'

def read_state(root):
    p=root/'state.json'
    if not p.exists() and not p.is_symlink():
        return {'contract':CONTRACT,'last_scope':None,'inflight':None}
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    with os.fdopen(fd,'rb') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077 or st.st_size>65536:
            raise ValueError('PRIVATE_ASSET_STATE_REQUIRED')
        state=json.load(f)
    if state.get('contract')!=CONTRACT or set(state) not in (
            {'contract','last_scope','inflight'},{'contract','last_scope','inflight','source_holds'}):
        raise ValueError('ASSET_SCHEDULER_STATE_CONTRACT')
    holds=state.get('source_holds',{})
    if not isinstance(holds,dict) or len(holds)>128:
        raise ValueError('ASSET_SOURCE_HOLDS_INVALID')
    for scope,row in holds.items():
        scope_environment(scope)
        if (not isinstance(row,dict) or set(row)!={'started_at','reason','exit_code'}
            or type(row['started_at']) is not int or row['started_at']<=0
            or row['reason']!='INITIAL_SOURCE_READ_FAILED'
            or type(row['exit_code']) is not int or not 1<=row['exit_code']<=255):
            raise ValueError('ASSET_SOURCE_HOLD_INVALID')
    return state

def review(records,scopes,state):
    base={'contract':CONTRACT,'execution_performed':False,'certificate_issued':False,
          'publication_authorized':False}
    if not scopes:return dict(base,state='inventory',targets=inventory(records))
    # Validate every configured target even if its source is held.
    select_scope(records,scopes,state.get('last_scope'))
    if state.get('inflight') is not None:return dict(base,state='hold_uncertain_dispatch')
    holds=state.get('source_holds',{})
    eligible=[scope for scope in scopes if scope not in holds]
    if not eligible:return dict(base,state='hold_source_review',held_scopes=sorted(set(scopes)&set(holds)))
    target=select_scope(records,eligible,state.get('last_scope'))
    return dict(base,state='ready',target=target,held_scopes=sorted(set(scopes)&set(holds)))

def finish_state(state,target,holds):
    result={'contract':CONTRACT,'last_scope':target,'inflight':None}
    if holds:result['source_holds']=holds
    return result

def initial_failure_receipt(proposal,intent,exc):
    target=intent['target']
    if (exc.scope!=target or proposal.get('target')!=target
            or exc.reason not in ('INITIAL_SOURCE_TIMEOUT','INITIAL_SOURCE_READ_FAILED')
            or (exc.reason=='INITIAL_SOURCE_TIMEOUT' and exc.exit_code is not None)
            or (exc.reason=='INITIAL_SOURCE_READ_FAILED' and
                (type(exc.exit_code) is not int or not 1<=exc.exit_code<=255))):
        raise ValueError('ASSET_INITIAL_SOURCE_FAILURE_UNBOUND')
    return dict(proposal,state='source_review_required' if exc.exit_code is not None else 'deferred_source_timeout',
                started_at=intent['started_at'],source_failure={'phase':'initial_snapshot',
                    'reason':exc.reason,'exit_code':exc.exit_code},
                browser_execution_performed=False,execution_performed=False,
                queue_acknowledged=False,mutation_performed=False)

def route_inventory(target,records):
    # No Renderer lock or admission here: the asset lane owns the shared
    # browser slot. A separate explicit handoff can admit a reviewed route.
    record=registered_target(target,records)
    current=snapshot(target)
    if catalogue()!=records:raise ValueError('ASSET_REGISTRATION_CHANGED')
    contexts,_=plan(current)
    root=checkpoint_directory(ROOT,target)
    return propose_routes(target,record,contexts,lambda c:private_observation(root,c))

def dispatch(scopes,limit,*,service_cycle=False):
    if not 1<=limit<=4:raise ValueError('INVALID_ASSET_BATCH_LIMIT')
    ROOT.mkdir(mode=0o700,exist_ok=True)
    st=ROOT.stat()
    if ROOT.resolve()!=ROOT or st.st_uid!=0 or stat.S_IMODE(st.st_mode)!=0o700:
        raise ValueError('PRIVATE_ASSET_SCHEDULER_ROOT_REQUIRED')
    with exclusive_run(ROOT,'scheduler'):
        state=read_state(ROOT)
        records=catalogue()
        proposal=review(records,scopes,state)
        if proposal['state']!='ready':return proposal
        with os.fdopen(os.open(LOCK,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW,0o600),'a+') as lock:
            try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            except BlockingIOError:return dict(proposal,state='deferred_shared_slot')
            # Keep the original asset coordinator's more conservative load
            # ceiling during a service replacement, as well as the host guard.
            if (service_cycle and os.getloadavg()[0]>=5.6) or subprocess.run(['python3',str(GUARD)],capture_output=True,timeout=6).returncode:
                return dict(proposal,state='deferred_resource_budget')
            target=proposal['target']
            if catalogue()!=records:
                return dict(proposal,state='deferred_registry_changed')
            state['inflight']={'target':target,'started_at':time.time_ns()}
            atomic_json(ROOT/'state.json',state,replace=True)
            # Keep intent on crash or exception: no silent replay.
            try:
                result=run(target,ROOT,limit)
            except InitialSourceUnavailable as exc:
                # Only the initial snapshot wrapper can raise this type.
                # A later source read failure keeps the original global intent.
                receipt=initial_failure_receipt(proposal,state['inflight'],exc)
                holds=dict(state.get('source_holds',{}))
                if exc.exit_code is not None:
                    holds[target]={'started_at':receipt['started_at'],'reason':exc.reason,'exit_code':exc.exit_code}
                atomic_json(ROOT/'receipts'/(str(receipt['started_at'])+'.json'),receipt)
                atomic_json(ROOT/'state.json',finish_state(state,target,holds),replace=True)
                return receipt
            if (result.get('scope')!=target or result.get('certificate_issued') is not False
                or result.get('queue_acknowledged') is not False or result.get('mutation_performed') is not False):
                raise ValueError('ASSET_RECEIPT_IDENTITY_MISMATCH')
            receipt=dict(proposal,state='observed_not_certified',execution_performed=True,
                         result=result,started_at=state['inflight']['started_at'])
            if service_cycle:
                try:
                    receipt['route_inventory']=route_inventory(target,records)
                except (OSError,ValueError,RuntimeError,subprocess.SubprocessError,TypeError,KeyError):
                    # Browser observation already returned with bound identity.
                    # A failed read-only inventory is not a browser replay.
                    receipt['route_inventory']={'state':'source_review_required',
                        'queue_modified':False,'publication_authorized':False,
                        'certificate_verified':False}
            atomic_json(ROOT/'receipts'/(str(state['inflight']['started_at'])+'.json'),receipt)
            atomic_json(ROOT/'state.json',finish_state(state,target,state.get('source_holds',{})),replace=True)
            return receipt

def read_hold_receipt(root,target,hold):
    directory=root/'receipts'
    st=directory.stat()
    if directory.resolve()!=directory or not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
        raise ValueError('ASSET_HOLD_RECEIPT_DIRECTORY_INVALID')
    fd=os.open(directory/(str(hold['started_at'])+'.json'),os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC)
    with os.fdopen(fd,'rb') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077 or not 0<st.st_size<=65536:
            raise ValueError('ASSET_HOLD_RECEIPT_NOT_PRIVATE')
        raw=f.read(65537);after=os.fstat(f.fileno())
        if len(raw)!=st.st_size or (st.st_size,st.st_mtime_ns)!=(after.st_size,after.st_mtime_ns):
            raise ValueError('ASSET_HOLD_RECEIPT_DRIFT')
    row=json.loads(raw)
    if (not isinstance(row,dict) or row.get('contract')!=CONTRACT or row.get('target')!=target
            or row.get('state')!='source_review_required' or row.get('started_at')!=hold['started_at']
            or row.get('source_failure')!={'phase':'initial_snapshot','reason':hold['reason'],'exit_code':hold['exit_code']}
            or any(row.get(k) is not False for k in ('browser_execution_performed','execution_performed',
                   'queue_acknowledged','mutation_performed','certificate_issued','publication_authorized'))):
        raise ValueError('ASSET_HOLD_RECEIPT_UNBOUND')
    return hashlib.sha256(raw).hexdigest()

def recover_source_hold(target,expected_started_at):
    """Explicit, exact-hold source-only recovery. Never runs a browser."""
    scope_environment(target)
    if type(expected_started_at) is not int or expected_started_at<=0:
        raise ValueError('ASSET_EXPECTED_HOLD_REQUIRED')
    st=ROOT.stat()
    if ROOT.resolve()!=ROOT or st.st_uid!=0 or not stat.S_ISDIR(st.st_mode) or stat.S_IMODE(st.st_mode)!=0o700:
        raise ValueError('PRIVATE_ASSET_SCHEDULER_ROOT_REQUIRED')
    base={'contract':'mad4b.asset-source-hold-review.v1','target':target,
          'hold_started_at':expected_started_at,'browser_execution_performed':False,
          'queue_acknowledged':False,'mutation_performed':False,'certificate_issued':False,
          'publication_authorized':False,'hold_released':False}
    with exclusive_run(ROOT,'scheduler'):
        state=read_state(ROOT);records=catalogue();registered_target(target,records)
        if state.get('inflight') is not None:return dict(base,state='hold_uncertain_dispatch')
        hold=state.get('source_holds',{}).get(target)
        if not hold or hold['started_at']!=expected_started_at:
            raise ValueError('ASSET_EXPECTED_HOLD_CHANGED')
        digest=read_hold_receipt(ROOT,target,hold)
        with os.fdopen(os.open(LOCK,os.O_RDWR|os.O_NOFOLLOW),'a+') as lock:
            try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            except BlockingIOError:return dict(base,state='deferred_shared_slot')
            if os.getloadavg()[0]>=5.6 or subprocess.run(['python3',str(GUARD)],capture_output=True,timeout=6).returncode:
                return dict(base,state='deferred_resource_budget')
            if catalogue()!=records:return dict(base,state='deferred_registry_changed')
            started=time.time_ns()
            try:
                current=snapshot(target)
                contexts,unresolved=plan(current)
                if current.get('scope')!=target or catalogue()!=records:
                    raise ValueError('ASSET_SOURCE_REVIEW_IDENTITY_CHANGED')
            except (OSError,ValueError,RuntimeError,subprocess.SubprocessError,TypeError,KeyError):
                receipt=dict(base,state='source_review_required',review_started_at=started,
                             original_receipt_sha256=digest,source_read_verified=False)
                atomic_json(ROOT/'receipts'/('source-review-'+str(started)+'.json'),receipt)
                return receipt
            if read_state(ROOT)!=state or read_hold_receipt(ROOT,target,hold)!=digest or catalogue()!=records:
                raise ValueError('ASSET_SOURCE_REVIEW_EVIDENCE_CHANGED')
            # Commit proof before releasing only this hold. No reset of history,
            # last_scope, other holds, route inventory, or renderer state.
            receipt=dict(base,state='source_verified_hold_release_ready',review_started_at=started,
                         original_receipt_sha256=digest,source_read_verified=True,
                         eligible_context_count=len(contexts),unresolved_job_count=len(unresolved))
            atomic_json(ROOT/'receipts'/('source-review-'+str(started)+'.json'),receipt)
            next_state=dict(state);holds=dict(state['source_holds']);del holds[target]
            if holds:next_state['source_holds']=holds
            else:next_state.pop('source_holds',None)
            atomic_json(ROOT/'state.json',next_state,replace=True)
            return dict(receipt,state='source_hold_released',hold_released=True)

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--scope',action='append',default=[])
    p.add_argument('--limit',type=int,default=2)
    p.add_argument('--dispatch',action='store_true')
    p.add_argument('--recover-source-hold')
    p.add_argument('--expected-hold-started-at',type=int)
    args=p.parse_args()
    if args.recover_source_hold is not None or args.expected_hold_started_at is not None:
        if args.dispatch or args.scope or args.recover_source_hold is None or args.expected_hold_started_at is None:
            p.error('exact recovery scope and hold timestamp required, without dispatch')
        print(json.dumps(recover_source_hold(args.recover_source_hold,args.expected_hold_started_at),sort_keys=True))
        return
    if args.dispatch and not args.scope:raise ValueError('EXPLICIT_SCOPE_REQUIRED')
    result=dispatch(args.scope,args.limit) if args.dispatch else review(catalogue(),args.scope,read_state(ROOT))
    print(json.dumps(result,sort_keys=True))

if __name__=='__main__':main()
