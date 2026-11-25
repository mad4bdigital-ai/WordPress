"""Review the original selected source separately from release artifact admission.

The archived legacy snapshot implementation is not an authority for the
current selector. This module cannot validate a detached build snapshot until
an original exact artifact record is available; a source receipt is not one.
"""
import json
import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'tools'))
from selected_plugin_source_review import host_selection, selected_identity, command

def check(read_selection=host_selection, run_command=command):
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
    again_repo,again=read_selection()
    if again_repo!=repo or again!=evidence or selected_identity(again,resolve)!=(branch,commit):
        raise ValueError('selected_source_changed_during_snapshot_review')
    return {'contract':'mad4b.release-snapshot-review.v1','selected_commit':commit,
            'selected_branch':branch,'development_head':commit,
            'source_manifest_verified':manifest_verified,'detached_snapshot_verified':False,
            'artifact_sha256':None,'files_verified':0,'source_files_verified':m['matching_files'] if manifest_verified else 0,
            'state':'EXACT_RELEASE_ARTIFACT_REQUIRED' if manifest_verified else 'SOURCE_MANIFEST_REQUIRED',
            'observation_only':True,'release_authorized':False,'native_admission_changed':False}
if __name__=='__main__':print(json.dumps(check(),indent=2))
