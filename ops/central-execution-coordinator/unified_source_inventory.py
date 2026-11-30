#!/usr/bin/env python3
"""One non-authorizing inventory of source identity, pinned references and live drift."""
import argparse,ast,hashlib,json,os,re,stat,subprocess,sys
from pathlib import Path
R=Path('/opt/mad4b-company-provisioning'); P=R/'spec-kit/company-reconcile-orchestrator/scripts'; H=Path('/opt/mad4b-company-transport/native-313-independent'); GUARDS=('305_intake','328','313_v4','305_sealed_helper','306_broker','313_worker_preclaim','full_wpcli_independent_reader','full_wpcli_receipt_resume')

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

def classify(live,pin):return 'matches_pinned_reference' if live==pin else 'different_requires_review'
# Use the existing original Host selection reader; no alternative index.
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'tools'))
from selected_plugin_source_review import host_selection, selected_identity, command

def source_observation(read_selection=host_selection, run_command=command):
    repo,evidence=read_selection()
    source=evidence.get('selected_source') or {}
    # Validate the original receipt and branch identity independently of drift.
    branch,selected=selected_identity(evidence,lambda ref:source.get('immutable_git_sha'))
    def git(*args):
        return run_command(['git','-C',str(repo),*args])
    ref='refs/heads/'+branch+'^{commit}'
    head=git('rev-parse','--verify',ref)
    if not re.fullmatch('[a-f0-9]{40}',head):raise ValueError('invalid_selected_branch_head')
    result={'selected_repository':str(repo),'selected_branch':branch,'development_head':head,
            'selected_candidate':selected,'head_matches_candidate':head==selected,
            'selection_receipt_integrity_verified':True,'preflight_status':evidence.get('preflight_status'),
            'selected_artifact_sha256':None,'selected_tag':None,'release_checkout_policy':'host_selected_ref_v1',
            'selected_checkout_verified':False,'git_clean':None,
            'external_remotes_present':bool(git('remote','-v')),
            'source_selection_state':'CURRENT_RECEIPT' if head==selected else 'SOURCE_PREFLIGHT_REFRESH_REQUIRED',
            'package_certified':False,'release_authorized':False,'write_authorized':False}
    again_repo,again=read_selection()
    if again_repo!=repo or again!=evidence or git('rev-parse','--verify',ref)!=head:
        raise ValueError('source_changed_during_observation')
    return result

def run(materialize=False, service_ownership=False):
    if materialize:raise ValueError('reference_materialization_not_available_in_source_review')
    result=source_observation();rows=[]
    for name in GUARDS:
        path=P/('guard_original_'+name+'_release.py');fields=guard_fields(read(path),path);expected=fields['EXPECTED_NEW'];reference=read(fields['VETTED']);live=sha(read(fields['CORE']));actual=sha(reference);item={'component':name,'live_sha256':live,'pinned_sha256':expected,'reference_integrity':actual==expected,'source_state':classify(live,expected),'original_reference':str(fields['VETTED'])}
        rows.append(item)
    registry=H/'dynamic-operation-registry-v1/enrolled/index.json';hold=H/'host-source-v1/original305-readiness-ambiguous-write-HOLD.json';hold_raw=read(hold)
    result.update(contract='mad4b.unified-source-inventory.v1',original_references=rows,
                  registry_sha256=sha(read(registry)),hold_sha256=sha(hold_raw),
                  hold_reason=json.loads(hold_raw)['reason_code'],approval_created=False,
                  source_guard_modified=False,live_source_modified=False,
                  observation_only=True)
    if service_ownership:
        from provisioning_service_ownership import observe
        result['provisioning_service_ownership']=observe(result['development_head'])
    observed=source_observation()
    if any(result.get(k)!=v for k,v in observed.items()):raise ValueError('source_changed_during_observation')
    return result
if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--materialize-references',action='store_true');p.add_argument('--service-ownership',action='store_true',help='Observe installed provisioning service declarations; no admission');a=p.parse_args();print(json.dumps(run(a.materialize_references,a.service_ownership),indent=2))
