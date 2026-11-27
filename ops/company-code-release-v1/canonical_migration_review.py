"""Read-only source migration review; never changes provider enrollment or policy."""
import hashlib,json,sys,subprocess
from pathlib import Path
OPS=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(OPS/'release-source-host-v1'))
import canonical_source_read as source
sys.path.insert(0,str(OPS/'dynamic-operation-registry-v1'))
from registry import protected_file,bounded_relative
REGISTRY=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
POLICY=Path('/etc/mad4b/company-code-release-policy.json')
PLANS=Path('/var/lib/mad4b/company-code-release/plans')
MANIFEST='dynamic-operation-registry-v1/providers/company.code.release/manifest.json'
OP='company.code.release'

def sha(raw):return hashlib.sha256(raw).hexdigest()
def require(ok,code):
    if not ok:raise ValueError(code)
def closure(manifest,read):
    require(manifest.get('operation_id')==OP,'WRONG_PROVIDER')
    rows=[manifest['handler'],manifest['verifier'],manifest['evidence'],*manifest['dependencies']]
    names=[bounded_relative(r['path']) for r in rows]
    require(len(set(names))==len(names),'DUPLICATE_COMPONENT')
    return [{'path':name,'matches':sha(read(name))==r['sha256']} for name,r in zip(names,rows)]
def plan_review(paths,read,verify):
    rows=[]
    for path in paths:
        plan=json.loads(read(path));require(path.stem==plan.get('plan_sha256'),'PLAN_FILENAME_MISMATCH')
        evidence=verify(plan)
        require(evidence['source_objects_verified'] is True and evidence['authorizing'] is False,'PLAN_OBSERVATION_INVALID')
        rows.append({'plan_sha256':path.stem,'files_verified':evidence['files_verified'],'historical_root':evidence['historical_git_root'],'original_lifecycle_review_required':True})
    return rows

def historical_inventory(paths,read,verify):
    """Keep other observations visible when a historical plan cannot be verified."""
    rows=[]
    for path in paths:
        try:
            row=plan_review([path],read,verify)[0]
            rows.append(dict(row,state='SOURCE_OBJECTS_VERIFIED'))
        except (ValueError,OSError,KeyError,TypeError,subprocess.TimeoutExpired) as exc:
            rows.append({'plan_sha256':path.stem,'state':'HISTORICAL_SOURCE_UNVERIFIED',
                'reason':type(exc).__name__,'files_verified':0,
                'original_lifecycle_review_required':True})
    return rows

def source_binding_projection(policy,identity,repo):
    """Describe the installed binding and desired central selection; not a policy."""
    mode=policy.get('source_identity_mode')
    current=policy.get('source_git_root')
    matched=(mode=='canonical_host_v1' and current==str(repo)
             and policy.get('canonical_repository_id')==identity.get('repository_id')
             and policy.get('canonical_source_site_uuid')==identity.get('source_site_uuid'))
    return {'state':'CANONICAL_BINDING_MATCHED' if matched else 'LEGACY_OR_DIFFERENT_BINDING',
            'current_mode':mode,'current_source_root':current,
            'central_selected_ref':identity['integration_ref'],'central_selected_commit':identity['resolved_commit'],
            'canonical_repository':str(repo),'canonical_repository_id':identity['repository_id'],
            'central_source_site_uuid':identity['source_site_uuid'],
            'targets':[{'scope':key,'release_catalog_bound':bool(row.get('release_catalog'))}
                       for key,row in sorted(policy.get('targets',{}).items())],
            'policy_changed':False,'authorizing':False}

def review(identity):
    repo=source.repository();ref=identity['integration_ref'];head=identity['resolved_commit']
    require(identity.get('contract')=='mad4b.canonical-source-identity.v1' and identity.get('authorizing') is False and identity.get('repository_path')==str(repo),'SOURCE_IDENTITY_INVALID')
    require(source.git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==head,'SOURCE_REF_DRIFT')
    read_candidate=lambda p:source.pinned_blob(repo,head,'ops/'+p,ref=ref)
    installed=lambda p:protected_file(REGISTRY/bounded_relative(p),REGISTRY,maximum=4_000_000)
    index_raw=installed('index.json');index=json.loads(index_raw);found=[]
    for row in index['providers']:
        raw=installed(row['manifest']);require(sha(raw)==row['sha256'],'ENROLLED_MANIFEST_HASH_MISMATCH');m=json.loads(raw)
        if m.get('operation_id')==OP:found.append(m)
    require(len(found)==1,'ENROLLED_PROVIDER_AMBIGUOUS_OR_ABSENT')
    live=found[0];candidate=json.loads(read_candidate(MANIFEST))
    l=closure(live,installed);c=closure(candidate,read_candidate)
    source.controlled(POLICY,'file');policy_raw=POLICY.read_bytes();policy=json.loads(policy_raw)
    require(policy.get('contract')=='mad4b.company-code-release-policy.v1','POLICY_CONTRACT_INVALID')
    source.controlled(PLANS,'dir');paths=sorted(PLANS.glob('*.json'))
    plans=historical_inventory(paths,lambda p:protected_file(p,PLANS,maximum=4_000_000),source.historical_plan_source)
    require(paths==sorted(PLANS.glob('*.json')) and POLICY.read_bytes()==policy_raw and installed('index.json')==index_raw,'MIGRATION_OBSERVATION_CHANGED')
    require(source.git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==head,'SOURCE_REF_DRIFT')
    unresolved=sum(r['state']!='SOURCE_OBJECTS_VERIFIED' for r in plans)
    binding=source_binding_projection(policy,identity,repo)
    return {'source_binding':binding,'historical_plans_verified':len(plans)-unresolved,'historical_plans_unresolved':unresolved,'contract':'mad4b.company-code-release.canonical-migration-review.v1','source_commit':head,'integration_ref':ref,'source_git_root':policy['source_git_root'],'canonical_repository':str(repo),'installed_provider_version':live['version'],'candidate_provider_version':candidate['version'],'installed_components':l,'candidate_components':c,'historical_plans':plans,'historical_source_blobs_verified':sum(r['files_verified'] for r in plans),'blockers':['ORIGINAL_PROVIDER_UPGRADE_AND_INDEPENDENT_QUALIFICATION_REQUIRED','HISTORICAL_PLAN_LIFECYCLE_AND_ROLLBACK_REVIEW_REQUIRED']+(['SOURCE_MANIFEST_COMPONENT_DRIFT'] if not all(r['matches'] for r in c) else [])+(['ENROLLED_PROVIDER_COMPONENT_DRIFT'] if not all(r['matches'] for r in l) else [])+(['HISTORICAL_SOURCE_OBJECTS_UNVERIFIED'] if unresolved else []),'authorizing':False,'migration_ready':False,'historical_worktree_retirement_authorized':False,'release_executed':False}

if __name__=='__main__':
    print(json.dumps(review(json.load(sys.stdin)),sort_keys=True,indent=2))
