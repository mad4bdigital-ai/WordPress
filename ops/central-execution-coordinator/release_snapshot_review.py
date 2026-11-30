"""Review the original selected source separately from release artifact admission.

The original exact artifact review is the shared observational authority.
An archived legacy snapshot or source manifest alone cannot qualify a package.
"""
import json,subprocess
import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'tools'))
from selected_plugin_source_review import host_selection, selected_identity, command

def artifact_observation(commit):
    router=Path('/opt/mad4b-company-provisioning/bin/mad4b-release-router')
    from selected_plugin_source_review import trusted_file
    trusted_file(router)
    return json.loads(subprocess.run([str(router),'artifact-review','--source','local-git','--commit',commit],
        capture_output=True,text=True,check=True,timeout=25).stdout)

def check(read_selection=host_selection, run_command=command, read_artifact=artifact_observation):
    repo,evidence=read_selection()
    def resolve(branch):
        return run_command(['git','-C',str(repo),'rev-parse','--verify','refs/heads/'+branch+'^{commit}'])
    branch,commit=selected_identity(evidence,resolve)
    source=evidence['selected_source']; m=source.get('package_manifest') or {}
    manifest_verified=(m.get('present') is True and m.get('self_digest_valid') is True
        and m.get('source_commit_matches_pin') is True and type(m.get('declared_files')) is int
        and m['declared_files']>0 and m.get('matching_files')==m['declared_files']
        and m.get('missing_or_mismatched')==0 and m.get('source_only_candidate') is True
        and m.get('certified_release') is False and m.get('release_authorized') is False)
    artifact={}
    try:
        observed=read_artifact(commit)
        if (observed.get('contract')=='mad4b.selected-release-artifact-review.v1'
            and observed.get('selected_commit')==commit and observed.get('observation_only') is True
            and all(observed.get(k) is False for k in ('release_certified','write_authorized','authorizing','eligible_to_install_on_site'))):
            artifact=observed
    except (OSError,ValueError,AttributeError,subprocess.SubprocessError):
        pass
    again_repo,again=read_selection()
    if again_repo!=repo or again!=evidence or selected_identity(again,resolve)!=(branch,commit):
        raise ValueError('selected_source_changed_during_snapshot_review')
    return {'contract':'mad4b.release-snapshot-review.v1','selected_commit':commit,
            'selected_branch':branch,'development_head':commit,
            'source_manifest_verified':manifest_verified,'detached_snapshot_verified':False,
            'artifact_sha256':artifact.get('artifact_sha256'), 'artifact_review':artifact,'files_verified':0,'source_files_verified':m['matching_files'] if manifest_verified else 0,
            'state':artifact.get('state','EXACT_RELEASE_ARTIFACT_REQUIRED') if manifest_verified else 'SOURCE_MANIFEST_REQUIRED',
            'observation_only':True,'release_authorized':False,'native_admission_changed':False}
if __name__=='__main__':print(json.dumps(check(),indent=2))
