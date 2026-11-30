"""Prepare only an exact original Host Source release plan, never grant or apply."""
import json
import re
import subprocess
import sys
from pathlib import Path
from database_release_readiness import HERE,LIVE,SOURCE,release_review,trusted_bytes
from build_single_router import build

def prepare(manifest,candidate,live_bytes,catalog,setup,commit,ownership):
    if not isinstance(commit,str) or not re.fullmatch('[a-f0-9]{40}',commit):
        raise ValueError('EXACT_GIT_COMMIT_REQUIRED')
    release=release_review(manifest,candidate,live_bytes,catalog)
    blockers=[]
    if release['state']=='LIVE_PREIMAGE_DRIFT':
        blockers.append('ROUTER_LIVE_PREIMAGE_CHANGED')
    if not release['owner_claim_verified']:
        blockers.append('EXACT_ROUTER_OWNER_CLAIM_MISSING')
    if setup.get('state')!='SETUP_GATES_PRESENT_NEEDS_SIGNED_JOB' or setup.get('blockers')!=[]:
        blockers.extend('ORIGINAL_SETUP:'+str(k) for k in setup.get('blockers',[]))
        if not setup.get('blockers'):
            blockers.append('ORIGINAL_SETUP_UNVERIFIED')
    result={'contract':'mad4b.database.router-original-release-handoff.v1',
            'git_commit':commit,'candidate_sha256':release['candidate_sha256'],
            'live_sha256':release['live_sha256'],'owner_id':release['owner_id'],
            'blockers':blockers,'publication_authorized':False,'mutation_performed':False}
    if blockers:
        return {**result,'state':'WAITING_ORIGINAL_ADMISSION','plan':None}
    if release['state']=='SOURCE_ALREADY_INSTALLED':
        return {**result,'state':'ALREADY_INSTALLED','plan':None}
    # The source must resolve to the exact immutable Git blob from the
    # original catalog's root, not a worktree file or a caller payload.
    source=ownership.git_blob(Path(catalog['git_root']),commit,SOURCE)
    if source!=candidate:
        raise ValueError('EXACT_ORIGINAL_GIT_BLOB_MISMATCH')
    request={'contract':ownership.REQUEST,'owner_id':release['owner_id'],
             'git_commit':commit,'files':[{'source':SOURCE,'target':LIVE.name,
                'expected_before_sha256':release['live_sha256']}]}
    plan=ownership.create_host_plan(request,catalog)
    ownership.verify_host_plan(plan,catalog)
    if (plan.get('publication_authorized') is not False
        or len(plan.get('files',[]))!=1
        or plan['files'][0].get('source_sha256')!=release['candidate_sha256']):
        raise ValueError('ORIGINAL_PLAN_BINDING_INVALID')
    return {**result,'state':'ORIGINAL_PLAN_PREPARED_NEEDS_SIGNED_JOB','plan':plan}

def main():
    sys.path.insert(0,str(HERE.parents[2]/'native-source-publisher-v1'))
    import native_host_source_ownership as ownership
    import host_source_activation_doctor_v4 as doctor
    manifest=json.loads((HERE/'manifest.json').read_text())
    candidate=build()
    if candidate!=(HERE/'router.single.py').read_bytes():
        raise ValueError('ROUTER_PACKAGE_NOT_REPRODUCIBLE')
    commit=subprocess.check_output(['git','-C',str(HERE),'rev-parse','HEAD'],text=True,timeout=10).strip()
    result=prepare(manifest,candidate,trusted_bytes(LIVE),ownership.checked_host_catalog(),
                   doctor.actual_status(),commit,ownership)
    print(json.dumps(result,sort_keys=True))
if __name__=='__main__':main()
