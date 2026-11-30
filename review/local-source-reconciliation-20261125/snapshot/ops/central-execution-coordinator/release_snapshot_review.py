"""Verify a selected detached release snapshot without changing native release admission."""
import json,re,subprocess
from pathlib import Path
from release_impact_review import load_bundle
ROOT=Path('/opt/mad4b-company-provisioning/local-git')
REPO=ROOT/'toursdev-control-plane-rc128'
INDEX=ROOT/'selected-control-plane-candidate.json'
def git(path,*args):return subprocess.check_output(['git','-C',str(path),*args],text=True,timeout=15).strip()
def check():
    index=json.loads(INDEX.read_text());commit=index['exact_local_commit_sha']
    if not re.fullmatch('[a-f0-9]{40}',commit):raise ValueError('invalid_commit')
    snapshot=ROOT/'release-snapshots'/commit
    if not snapshot.is_dir() or snapshot.resolve()!=snapshot:raise ValueError('exact_snapshot_missing')
    if git(REPO,'rev-parse','refs/tags/'+index['immutable_local_tag']+'^{commit}')!=commit:raise ValueError('tag_drift')
    if git(snapshot,'rev-parse','HEAD')!=commit or git(snapshot,'branch','--show-current') or git(snapshot,'status','--porcelain','--untracked-files=all') or git(snapshot,'remote','-v'):raise ValueError('snapshot_identity_mismatch')
    if git(snapshot,'rev-parse','--path-format=absolute','--git-common-dir')!=git(REPO,'rev-parse','--path-format=absolute','--git-common-dir'):raise ValueError('snapshot_repository_mismatch')
    r,_,files=load_bundle(Path(index['canonical_build_dir']))
    if r['source_commit_sha']!=commit or r['archive_sha256']!=index['archive_sha256'] or r['tests']['local_tests_passed'] is not True:raise ValueError('snapshot_artifact_mismatch')
    if r['build_state']!='BUILT_UNVERIFIED' or r['tests']['release_certified'] is not False or any(index[k] is not False for k in ('release_authorizing','write_grants_authorized','automatic_deploy','owner_certified')):raise ValueError('unexpected_authority_claim')
    if json.loads(INDEX.read_text())!=index or git(snapshot,'rev-parse','HEAD')!=commit or git(snapshot,'status','--porcelain','--untracked-files=all'):raise ValueError('snapshot_changed_during_review')
    return {'contract':'mad4b.release-snapshot-review.v1','snapshot_path':str(snapshot),'selected_commit':commit,'development_head':git(REPO,'rev-parse','HEAD'),'artifact_sha256':r['archive_sha256'],'files_verified':len(files),'state':'VERIFIED_UNSIGNED_SNAPSHOT','observation_only':True,'release_authorized':False,'native_admission_changed':False}
if __name__=='__main__':print(json.dumps(check(),indent=2))
