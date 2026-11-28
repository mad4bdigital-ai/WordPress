"""Resolve the existing enrolled Tours.dev request to a local immutable identity.

Observation only: no release admission, signing, source selection or execution.
"""
import hashlib,json,os,re,stat,sys
from pathlib import Path
import canonical_source_read as read
import source_preflight as pre
import host_worker as worker

CONTRACT='mad4b.canonical-source-identity.v1'

def observe():
    config=pre.load_host_config(worker.HOST_CONFIG)
    repo=read.repository()
    if Path(config['repo'])!=repo:
        raise read.SourceReadError('canonical_config_mismatch')
    first=worker.request_for(worker.CONTAINERS['toursdev'])
    if not first:
        raise read.SourceReadError('central_source_unselected')
    request=first['request']
    # The established worker validates enrollment/profile identity and request.
    # Only Central's actual origin can choose the shared local development ref.
    if first.get('origin')!='https://tours.dev.mad4b.com' or first.get('enrolled') is not True:
        raise read.SourceReadError('central_source_identity_mismatch')
    if request.get('type')!='local_integration' or request.get('authorizing') is not False:
        raise read.SourceReadError('central_local_source_not_selected')
    if '@' in request['reference']:
        raise read.SourceReadError('historical_comparison_is_not_canonical_development_head')
    ref=pre.branch_name(request['reference'])
    policy=json.loads((Path(pre.__file__).parent/'policy.json').read_text())
    if policy.get('repository')!=pre.REPO:
        raise read.SourceReadError('repository_policy_mismatch')
    identity,files,_=pre.source_identity('local_integration',ref,repo,policy,Path(config['toursdev']))
    head=identity['immutable_git_sha']
    if request.get('purpose')=='local_technical_review':
        target=request.get('target_commit')
        if not isinstance(target,str) or not read.SHA.fullmatch(target) or target!=head:
            raise read.SourceReadError('local_update_target_changed_new_request_required')
    # Use the sanitized Git reader as an independent confirmation.
    current=read.git(repo,'rev-parse','--verify','refs/heads/'+ref+'^{commit}').decode().strip()
    if current!=head or not read.SHA.fullmatch(head):
        raise read.SourceReadError('central_source_head_changed')
    second=worker.request_for(worker.CONTAINERS['toursdev'])
    if second!=first:
        raise read.SourceReadError('central_source_request_changed')
    tree=read.git(repo,'rev-parse',head+'^{tree}').decode().strip()
    request_digest=pre.digest(pre.canonical(request))
    return {'contract':CONTRACT,'repository_id':pre.REPO,'repository_path':str(repo),
        'git_common_dir':str(repo/'.git'),'source_kind':'local_integration',
        'integration_ref':'refs/heads/'+ref,'resolved_commit':head,'git_tree_oid':tree,
        'source_manifest_sha256':pre.inventory_digest(files),'files_observed':len(files),
        'source_site_uuid':first['site_uuid'],'source_profile_digest':first['profile_digest'],
        'source_generation':request_digest,'request_option':'mad4b_release_source_request_v1',
        'certification_state':'NOT_EVALUATED','authorizing':False,'release_authorized':False,
        'production_deployment_allowed':False}

if __name__=='__main__':
    try:print(json.dumps(observe(),sort_keys=True))
    except (read.SourceReadError,pre.Blocked,worker.WorkerBlocked,OSError,ValueError,KeyError) as e:
        print(json.dumps({'contract':CONTRACT,'state':'BLOCKED','reason':str(e),'authorizing':False,'release_authorized':False}))
        raise SystemExit(2)
