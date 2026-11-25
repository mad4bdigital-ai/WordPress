#!/usr/bin/env python3
"""One non-authorizing inventory of source identity, pinned references and live drift."""
import argparse,ast,hashlib,json,os,re,stat,subprocess,tempfile
from pathlib import Path
R=Path('/opt/mad4b-company-provisioning'); G=R/'local-git/toursdev-control-plane-rc128'; INDEX=G.parent/'selected-control-plane-candidate.json'; P=R/'spec-kit/company-reconcile-orchestrator/scripts'; H=Path('/opt/mad4b-company-transport/native-313-independent'); STORE=R/'local-git/verified-source-references'; GUARDS=('305_intake','328','313_v4','305_sealed_helper','306_broker','313_worker_preclaim','full_wpcli_independent_reader','full_wpcli_receipt_resume')

def sha(b):return hashlib.sha256(b).hexdigest()
def read(p,limit=4*1024*1024):
    if any(x.is_symlink() for x in (p,*p.parents)):raise ValueError('symlink_path')
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
    with os.fdopen(fd,'rb') as f:
        a=os.fstat(f.fileno());b=f.read(limit+1);z=os.fstat(f.fileno())
        if not stat.S_ISREG(a.st_mode) or len(b)>limit or a.st_size!=len(b) or (a.st_mtime_ns,a.st_size)!=(z.st_mtime_ns,z.st_size):raise ValueError('unstable_source')
        return b

def path_value(n,guard):
    if isinstance(n,ast.Call) and isinstance(n.func,ast.Name) and n.func.id=='Path' and len(n.args)==1 and isinstance(n.args[0],ast.Constant):
        p=Path(n.args[0].value)
        if p.is_absolute():return p
    if isinstance(n,ast.BinOp) and isinstance(n.op,ast.Div) and isinstance(n.right,ast.Constant):
        if ast.unparse(n.left)=='Path(__file__).resolve().parents[1]':return guard.parent.parent/n.right.value
    raise ValueError('unsupported_guard_path')

def guard_fields(raw,path):
    fields={}
    for n in ast.parse(raw).body:
        if not isinstance(n,ast.Assign) or len(n.targets)!=1:continue
        t=n.targets[0];k=t.id if isinstance(t,ast.Name) else t.attr if isinstance(t,ast.Attribute) and isinstance(t.value,ast.Name) and t.value.id=='guard' else None
        if k in ('CORE','VETTED','EXPECTED_NEW'):
            if k in fields:raise ValueError('ambiguous_pin')
            fields[k]=ast.literal_eval(n.value) if k=='EXPECTED_NEW' else path_value(n.value,path)
    if set(fields)!={'CORE','VETTED','EXPECTED_NEW'} or not re.fullmatch('[a-f0-9]{64}',fields['EXPECTED_NEW']):raise ValueError('invalid_pin')
    return fields

def store_verified(raw,expected):
    if sha(raw)!=expected:raise ValueError('reference_hash_mismatch')
    STORE.mkdir(mode=0o700,exist_ok=True)
    st=STORE.lstat()
    if not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077:raise ValueError('untrusted_store')
    dest=STORE/expected
    if not dest.exists():
        fd,tmp=tempfile.mkstemp(dir=STORE,prefix='.object-')
        try:
            with os.fdopen(fd,'wb') as f:f.write(raw);f.flush();os.fsync(f.fileno())
            try:os.link(tmp,dest)
            except FileExistsError:pass
        finally:os.unlink(tmp)
    if sha(read(dest))!=expected:raise ValueError('store_hash_mismatch')
    return str(dest)

def classify(live,pin):return 'matches_pinned_reference' if live==pin else 'different_requires_review'
def git(*args):return subprocess.check_output(['git','-C',str(G),*args],text=True,timeout=15).strip()

def run(materialize=False):
    index=json.loads(read(INDEX));head=git('rev-parse','HEAD');selected=index['exact_local_commit_sha'];rows=[]
    for name in GUARDS:
        path=P/('guard_original_'+name+'_release.py');fields=guard_fields(read(path),path);expected=fields['EXPECTED_NEW'];reference=read(fields['VETTED']);live=sha(read(fields['CORE']));actual=sha(reference);item={'component':name,'live_sha256':live,'pinned_sha256':expected,'reference_integrity':actual==expected,'source_state':classify(live,expected),'original_reference':str(fields['VETTED'])}
        if materialize and actual==expected:item['immutable_reference']=store_verified(reference,expected)
        rows.append(item)
    registry=H/'dynamic-operation-registry-v1/enrolled/index.json';hold=H/'host-source-v1/original305-readiness-ambiguous-write-HOLD.json';hold_raw=read(hold)
    result={'contract':'mad4b.unified-source-inventory.v1','authoritative_candidate_index':str(INDEX),'development_head':head,'selected_candidate':selected,'head_matches_candidate':head==selected,'selected_artifact_sha256':index['archive_sha256'],'selected_tag':index['immutable_local_tag'],'git_clean':not git('status','--porcelain','--untracked-files=all'),'external_remotes_present':bool(git('remote','-v')),'original_references':rows,'registry_sha256':sha(read(registry)),'hold_sha256':sha(hold_raw),'hold_reason':json.loads(hold_raw)['reason_code'],'release_authorized':False,'write_authorized':False,'approval_created':False,'source_guard_modified':False,'live_source_modified':False}
    policy=index.get('release_checkout_policy','exact_development_checkout_v1')
    result['release_checkout_policy']=policy
    result['selected_checkout_verified']=False
    if policy=='locked_release_snapshot_v1':
        try:
            status=json.loads(subprocess.check_output(['python3','-B',str(G/'tools/mad4b_local_release_router.py'),'status'],text=True,timeout=25,stderr=subprocess.DEVNULL))
            result['selected_checkout_verified']=(status['release_checkout_policy']==policy and status['local_git_head']==selected and status['package_sha256']==index['archive_sha256'] and status['write_authorized'] is False and all(x['source_integrity_passed'] is True and x['eligible_to_install_on_site'] is False for x in status['targets'].values()))
        except (OSError,ValueError,KeyError,subprocess.SubprocessError):pass
    elif policy=='exact_development_checkout_v1':result['selected_checkout_verified']=result['head_matches_candidate'] and result['git_clean'] and not result['external_remotes_present']
    if git('rev-parse','HEAD')!=head or json.loads(read(INDEX))!=index:raise ValueError('source_changed_during_observation')
    return result
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--materialize-references',action='store_true');a=p.parse_args();print(json.dumps(run(a.materialize_references),indent=2))
