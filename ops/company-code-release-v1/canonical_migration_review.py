"""Read-only source migration review; never changes provider enrollment or policy."""
import ast,hashlib,json,sys,subprocess,tempfile
from pathlib import Path
OPS=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(OPS/'release-source-host-v1'))
import canonical_source_read as source
sys.path.insert(0,str(OPS/'dynamic-operation-registry-v1'))
from registry import Registry,protected_file,bounded_relative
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
# Preserve prior manifest files: only the projected index refers to the
# new version-specific manifests. This helper never writes the live registry.
HOST_MANIFEST='dynamic-operation-registry-v1/providers/host.source.release/manifest.v12.CANDIDATE.json'

def manifest_refs(manifest):
    rows=[manifest[k] for k in ('handler','verifier','preclaim','finalizer','evidence') if k in manifest]
    rows+=list(manifest.get('hooks',{}).values())+manifest.get('dependencies',[])
    return rows

def reviewed_finalizer_delta(old,new,old_raw,new_raw,read_installed,read_candidate,review):
    # This permits only an advisory projection of the already tested exact
    # source delta. It is not an installer, acceptance ticket or authority.
    require(isinstance(review,dict)
            and review.get('contract')=='mad4b.host-finalizer-transition-review.v1'
            and review.get('operation')=='host.source.release'
            and old.get('operation_id')==new.get('operation_id')=='host.source.release'
            and review.get('installed_version')==old.get('version')
            and review.get('candidate_version')==new.get('version')
            and review.get('installed_manifest_sha256')==sha(old_raw)
            and review.get('candidate_manifest_sha256')==sha(new_raw)
            and review.get('installed_finalizer')==old.get('finalizer')
            and review.get('candidate_finalizer')==new.get('finalizer')
            and review.get('nondependency_changed_fields')==['finalizer']
            and review.get('original_upgrade_approved') is False
            and review.get('deployment_authorized') is False,
            'EXACT_FINALIZER_TRANSITION_REVIEW_REQUIRED')
    require({k:v for k,v in old.items() if k not in ('version','dependencies','finalizer')}==
            {k:v for k,v in new.items() if k not in ('version','dependencies','finalizer')},
            'FINALIZER_TRANSITION_OTHER_CONTRACT_CHANGED')
    previous=old['finalizer'];candidate=new['finalizer']
    require(previous['path']==candidate['path'],'FINALIZER_PATH_CHANGED')
    before=read_installed(previous['path']);after=read_candidate(candidate['path'])
    require(sha(before)==previous['sha256'] and sha(after)==candidate['sha256'],
            'FINALIZER_TRANSITION_COMPONENT_DRIFT')
    removed=b'    owner.verify_host_plan(plan,catalog)\n'
    replacement=(b'    # The transaction has already changed the live preimages. Verify plan\n'
                 b'    # identity here; the mandatory independent readback below checks the\n'
                 b'    # enrolled owner, original journal/preimages and actual postimages.\n'
                 b'    owner.verify_host_plan_identity(plan)\n')
    require(before.count(removed)==1 and before.replace(removed,replacement)==after,
            'FINALIZER_TRANSITION_NOT_EXACT_PHASE_CORRECTION')
    return {'state':'EXACT_FINALIZER_PHASE_CORRECTION_OBSERVED',
            'before_sha256':previous['sha256'],'after_sha256':candidate['sha256'],
            'historical_receipts_reinterpreted':False,'authorizing':False,
            'independent_upgrade_admission_required':True}

def selected_candidates(index,read_candidate,paths):
    # Selection is explicit; never choose the largest version or silently
    # adopt a new operation. The enrolled registry supplies operation identity.
    require(isinstance(paths,(list,tuple)) and 0<len(paths)<=128,
            'EXACT_CANDIDATE_SELECTION_REQUIRED')
    enrolled={str(Path(row['manifest']).parent) for row in index['providers']}
    result={}
    for path in paths:
        rel=bounded_relative(path)
        require(str(Path(rel).parent) in enrolled and Path(rel).name.startswith('manifest') and Path(rel).suffix=='.json',
                'CANDIDATE_PROVIDER_NOT_ENROLLED:'+rel)
        raw=read_candidate(rel);doc=json.loads(raw)
        op=doc.get('operation_id')
        require(isinstance(op,str) and op not in result and
                str(Path(rel).parent).rsplit('/',1)[-1]==op,
                'CANDIDATE_OPERATION_IDENTITY_CONFLICT')
        result[op]=(rel,raw)
    return result

def joint_registry_review(root,read_candidate,*,technical_transition_review=None,candidate_paths=None,expected_index_sha256=None):
    original=Registry(root)
    read=lambda p:protected_file(root/bounded_relative(p),root,maximum=4_000_000)
    before=read('index.json');index=json.loads(before)
    proposed={};new_rows=[];changes=[];operations=[];transition=None
    require(expected_index_sha256 is None or sha(before)==expected_index_sha256,
            'CURRENT_REGISTRY_INDEX_CAS_DRIFT')
    candidates=selected_candidates(index,read_candidate,
        [MANIFEST,HOST_MANIFEST] if candidate_paths is None else candidate_paths)
    def add(path,raw):
        path=bounded_relative(path)
        require(path not in proposed or proposed[path]==raw,'SHARED_COMPONENT_CONFLICT:'+path)
        proposed[path]=raw
    for row in index['providers']:
        old_raw=read(row['manifest']);require(sha(old_raw)==row['sha256'],'INDEX_MANIFEST_DRIFT')
        old=json.loads(old_raw);op=old['operation_id']
        if op in candidates:
            candidate_path,raw=candidates[op];new=json.loads(raw)
            require(new['version']>=old['version'],'PROVIDER_VERSION_REGRESSION')
            stable={k:v for k,v in old.items() if k not in ('version','dependencies')}=={k:v for k,v in new.items() if k not in ('version','dependencies')}
            if not stable:
                require(op=='host.source.release' and technical_transition_review is not None,
                        'ORIGINAL_PROVIDER_CONTRACT_CHANGED:'+op)
                transition=reviewed_finalizer_delta(old,new,old_raw,raw,read,read_candidate,technical_transition_review)
            require(new['version']!=old['version'] or new==old,'PROVIDER_SAME_VERSION_DRIFT')
            dest=str(Path(candidate_path).parent/('manifest.v'+str(new['version'])+'.json'))
            # Historical manifest bytes must not be replaced.
            if (root/dest).exists() or (root/dest).is_symlink():
                require(read(dest)==raw,'VERSIONED_MANIFEST_CONFLICT:'+dest)
            get=read_candidate
        else:
            raw=old_raw;new=old;dest=row['manifest'];get=read
        add(dest,raw)
        for ref in manifest_refs(new):
            path=bounded_relative(ref['path']);data=get(path)
            require(sha(data)==ref['sha256'],'PROVIDER_COMPONENT_DRIFT:'+path)
            add(path,data)
        new_rows.append({'manifest':dest,'sha256':sha(raw)})
        operations.append({'operation':op,'installed_version':old['version'],
                           'candidate_version':new['version'],'preserved':op not in candidates})
    require(set(candidates)<=set(original.manifests),'REQUIRED_PROVIDER_ABSENT')
    # Preserve the original Company helper closure when this core is selected
    # or consumed by a selected provider. Unrelated upgrades need not import it.
    pins={}
    core='company-code-release-v1/company_code_release.py'
    if any(core==ref['path'] for _,raw in candidates.values()
           for ref in manifest_refs(json.loads(raw))):
        tree=ast.parse(proposed[core])
        nodes=[n for n in tree.body if isinstance(n,ast.Assign)
               and any(isinstance(x,ast.Name) and x.id=='CANONICAL_HELPER_PINS' for x in n.targets)]
        require(len(nodes)==1,'CANONICAL_HELPER_PINS_ABSENT')
        pins=ast.literal_eval(nodes[0].value)
        require(isinstance(pins,dict) and len(pins)<=16,'CANONICAL_HELPER_PINS_INVALID')
        for name,digest in pins.items():
            require(isinstance(name,str) and Path(name).name==name,'CANONICAL_HELPER_PATH_INVALID')
            path='release-source-host-v1/'+name;raw=read_candidate(path)
            require(sha(raw)==digest,'CANONICAL_HELPER_DRIFT:'+path);add(path,raw)
    next_index=dict(index,providers=new_rows)
    new_index=json.dumps(next_index,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()
    add('index.json',new_index)
    with tempfile.TemporaryDirectory(prefix='mad4b-joint-registry-review-') as temp:
        dest=Path(temp)
        for rel,data in proposed.items():
            target=dest/rel;target.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
            target.write_bytes(data);target.chmod(0o600)
        for directory in [dest,*[p for p in dest.rglob('*') if p.is_dir()]]:directory.chmod(0o700)
        reviewed=Registry(dest)
        require(set(reviewed.manifests)==set(original.manifests),'OPERATION_SET_CHANGED')
        for op in original.manifests:
            require(reviewed.evidence_definition(op)==original.evidence_definition(op),'EVIDENCE_CONTRACT_CHANGED')
            for plan in ('a'*64,'b'*64):
                require(reviewed.command_sha256(op,plan)==original.command_sha256(op,plan),'COMMAND_BINDING_CHANGED')
            if op not in candidates:
                require(reviewed.manifests[op]==original.manifests[op],'UNRELATED_PROVIDER_CHANGED')
    # Report only hashes, never execution material or trust-anchor bytes.
    for path,raw in sorted(proposed.items()):
        target=root/path
        old=read(path) if target.exists() or target.is_symlink() else None
        if old!=raw:changes.append({'path':path,'before_sha256':sha(old) if old is not None else None,
            'after_sha256':sha(raw),'action':'REPLACE' if old is not None else 'CREATE',
            'generated_index':path=='index.json'})
    require(read('index.json')==before,'REGISTRY_INDEX_DRIFT')
    # The projection binds actual observed preimages, not a historical index.
    selection=[{'operation':op,'manifest':rel,'sha256':sha(raw)}
               for op,(rel,raw) in sorted(candidates.items())]
    for row in selection:
        require(sha(read_candidate(row['manifest']))==row['sha256'],'CANDIDATE_SELECTION_DRIFT')
    plan={'index_before_sha256':sha(before),'index_candidate_sha256':sha(new_index),
          'selection':selection,'changes':changes}
    plan_sha=sha(json.dumps(plan,sort_keys=True,separators=(',',':')).encode())
    return {'plan_sha256':plan_sha,'candidate_selection':selection,
            'state':'JOINT_REGISTRY_TECHNICAL_TRANSITION_REVIEW_ONLY' if transition else 'JOINT_REGISTRY_COMPATIBILITY_VERIFIED',
            'finalizer_transition':transition,'operations':operations,
            'operation_count':len(operations),'changes':changes,'changed_count':len(changes),
            'index_before_sha256':sha(before),'index_candidate_sha256':sha(new_index),
            'helper_count':len(pins),'historical_manifests_preserved':True,
            'authorizing':False,'registry_changed':False,'upgrade_authorized':False}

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
    joint=joint_registry_review(REGISTRY,read_candidate)
    source.controlled(POLICY,'file');policy_raw=POLICY.read_bytes();policy=json.loads(policy_raw)
    require(policy.get('contract')=='mad4b.company-code-release-policy.v1','POLICY_CONTRACT_INVALID')
    source.controlled(PLANS,'dir');paths=sorted(PLANS.glob('*.json'))
    plans=historical_inventory(paths,lambda p:protected_file(p,PLANS,maximum=4_000_000),source.historical_plan_source)
    require(paths==sorted(PLANS.glob('*.json')) and POLICY.read_bytes()==policy_raw and installed('index.json')==index_raw,'MIGRATION_OBSERVATION_CHANGED')
    require(source.git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==head,'SOURCE_REF_DRIFT')
    unresolved=sum(r['state']!='SOURCE_OBJECTS_VERIFIED' for r in plans)
    binding=source_binding_projection(policy,identity,repo)
    return {'joint_registry_review':joint,'source_binding':binding,'historical_plans_verified':len(plans)-unresolved,'historical_plans_unresolved':unresolved,'contract':'mad4b.company-code-release.canonical-migration-review.v1','source_commit':head,'integration_ref':ref,'source_git_root':policy['source_git_root'],'canonical_repository':str(repo),'installed_provider_version':live['version'],'candidate_provider_version':candidate['version'],'installed_components':l,'candidate_components':c,'historical_plans':plans,'historical_source_blobs_verified':sum(r['files_verified'] for r in plans),'blockers':['ORIGINAL_PROVIDER_UPGRADE_AND_INDEPENDENT_QUALIFICATION_REQUIRED','HISTORICAL_PLAN_LIFECYCLE_AND_ROLLBACK_REVIEW_REQUIRED']+(['SOURCE_MANIFEST_COMPONENT_DRIFT'] if not all(r['matches'] for r in c) else [])+(['ENROLLED_PROVIDER_COMPONENT_DRIFT'] if not all(r['matches'] for r in l) else [])+(['HISTORICAL_SOURCE_OBJECTS_UNVERIFIED'] if unresolved else []),'authorizing':False,'migration_ready':False,'historical_worktree_retirement_authorized':False,'release_executed':False}

def project_selected(identity,paths,*,expected_index_sha256=None,transition_review_path=None):
    # Same canonical source reader as the original migration review, with
    # explicit selection rather than an implicit newest version.
    repo=source.repository();ref=identity['integration_ref'];head=identity['resolved_commit']
    require(identity.get('contract')=='mad4b.canonical-source-identity.v1' and
            identity.get('authorizing') is False and identity.get('repository_path')==str(repo),
            'SOURCE_IDENTITY_INVALID')
    require(source.git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==head,'SOURCE_REF_DRIFT')
    read=lambda p:source.pinned_blob(repo,head,'ops/'+bounded_relative(p),ref=ref)
    transition=None
    if transition_review_path is not None:
        rel=bounded_relative(transition_review_path)
        require(rel.startswith('company-code-release-v1/review/') and rel.endswith('.json'),
                'SOURCE_TRANSITION_REVIEW_PATH_INVALID')
        transition=json.loads(read(rel))
    result=joint_registry_review(REGISTRY,read,candidate_paths=paths,
        expected_index_sha256=expected_index_sha256,technical_transition_review=transition)
    require(source.git(repo,'rev-parse','--verify',ref+'^{commit}').decode().strip()==head,'SOURCE_REF_DRIFT')
    return dict(result,source_commit=head,integration_ref=ref,
                historical_full_review='NOT_REQUESTED',execution_authorized=False)

if __name__=='__main__':
    import argparse
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--candidate',action='append',help='Exact selected source manifest, relative to ops/')
    parser.add_argument('--expected-index-sha256')
    parser.add_argument('--transition-review')
    args=parser.parse_args()
    identity=json.load(sys.stdin)
    if args.candidate:
        result=project_selected(identity,args.candidate,expected_index_sha256=args.expected_index_sha256,
                                transition_review_path=args.transition_review)
    else:
        if args.expected_index_sha256 or args.transition_review:
            parser.error('Explicit candidate selection required')
        result=review(identity)
    print(json.dumps(result,sort_keys=True,indent=2))
