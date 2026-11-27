"""Read-only component inventory adapter for the original lifecycle review."""
import ast,json,re,stat,subprocess
from pathlib import Path
import native_host_source_ownership as original
import host_source_lifecycle_review as lifecycle

def git_review_bytes(repo,commit,source):
    digest=lifecycle.git_review_blob(repo,commit,source)
    data=subprocess.run(['git','-C',str(repo),'show',commit+':'+source],
                        capture_output=True,check=True,timeout=22).stdout
    if len(data)>original.MAX_BYTES or original.digest(data)!=digest:
        raise ValueError('COMPONENT_SOURCE_BYTES_DRIFT')
    return data

def worker_manifest_members(manifest):
    """Strict checksum format shared by source and live preimage review."""
    if not isinstance(manifest,bytes) or not 0<len(manifest)<=original.MAX_BYTES:
        raise ValueError('COMPONENT_MANIFEST_BYTES_INVALID')
    files={}
    for line in manifest.decode('utf-8').splitlines():
        match=re.fullmatch(r'([a-f0-9]{64})  ([A-Za-z0-9_.-]+)',line)
        if not match:raise ValueError('COMPONENT_MANIFEST_ROW_INVALID')
        digest,name=match.groups()
        if name in ('.','..','SHA256SUMS') or name in files:
            raise ValueError('COMPONENT_MANIFEST_DUPLICATE')
        files[name]=digest
    if not files or len(files)>=original.MAX_FILES:
        raise ValueError('COMPONENT_MANIFEST_BUDGET')
    return files


def worker_live_manifest_review(candidate):
    """Check the old checksum baseline against the same observed preimages."""
    root=Path(candidate['target_root'])
    rows={row['target']:row['observed_before'] for row in candidate['files']}
    baseline=rows.get('SHA256SUMS',{})
    result={'state':'LIVE_MANIFEST_UNAVAILABLE','verified_members':0,
            'publication_authorized':False,'read_only':True}
    if baseline.get('state')!='PRESENT':return result
    try:
        path=root/'SHA256SUMS'
        original.root_owned(path,file=True)
        if path.stat().st_size>original.MAX_BYTES:
            raise ValueError('COMPONENT_MANIFEST_BYTES_INVALID')
        raw=path.read_bytes()
        if original.digest(raw)!=baseline['sha256']:
            raise ValueError('LIVE_MANIFEST_PREIMAGE_DRIFT')
        members=worker_manifest_members(raw)
        allowed=lifecycle.PREFLIGHT_WORKER_FILES-{'SHA256SUMS'}
        if set(members)-allowed:
            raise ValueError('LIVE_MANIFEST_MEMBER_NOT_QUALIFIED')
        # Every existing in-scope file must be accounted for by the old
        # manifest, even if a candidate manifest omits that member.
        present=set()
        for name in sorted(allowed):
            observed=lifecycle.observed_file(root,Path(name))
            if name in rows and observed!=rows[name]:
                raise ValueError('LIVE_MANIFEST_PREIMAGE_DRIFT')
            if observed['state']=='PRESENT':
                present.add(name)
        if set(members)!=present:
            raise ValueError('LIVE_MANIFEST_SCOPE_INCOMPLETE')
        for name,digest in members.items():
            observed=lifecycle.observed_file(root,Path(name))
            if observed.get('state')!='PRESENT' or observed['sha256']!=digest:
                raise ValueError('LIVE_MANIFEST_MEMBER_DRIFT')
            if name in rows and observed!=rows[name]:
                raise ValueError('LIVE_MANIFEST_PREIMAGE_DRIFT')
        result.update(state='LIVE_MANIFEST_VERIFIED',verified_members=len(members),
                      manifest_sha256=baseline['sha256'])
    except (ValueError,UnicodeError,OSError,original.HostSourceDenied):
        result['state']='LIVE_MANIFEST_NOT_QUALIFIED'
    return result


def worker_policy_format_review(before,after):
    """Review exact policy format and safety-relevant changes, not a write admission."""
    def unique(pairs):
        result={}
        for k,v in pairs:
            if k in result:raise ValueError('DUPLICATE_POLICY_KEY')
            result[k]=v
        return result
    fixed={'contract':'mad4b.release-source-preflight-policy.v1',
           'repository':'mad4bdigital-ai/WordPress',
           'release_admission_default':False,'source_identity_required':True,
           'immutable_git_commit_required_for_package':True}
    lists=('allowed_sources','site_specific_paths','protected_components','protected_path_fragments')
    budgets=('max_files','max_bytes','max_differences_returned')
    def parse(raw):
        if not isinstance(raw,bytes) or not 0<len(raw)<=original.MAX_BYTES:raise ValueError('POLICY_BYTES_INVALID')
        row=json.loads(raw,object_pairs_hook=unique)
        if not isinstance(row,dict) or set(row)!=set(fixed)|set(lists)|set(budgets):
            raise ValueError('POLICY_FIELDS_NOT_QUALIFIED')
        if any(type(row[k]) is not type(v) or row[k]!=v for k,v in fixed.items()):
            raise ValueError('POLICY_FIXED_INVARIANT_CHANGED')
        for k in lists:
            v=row[k]
            if not isinstance(v,list) or not v or len(v)>6000 or any(not isinstance(x,str) or not x or len(x)>240 for x in v) or len(set(v))!=len(v):
                raise ValueError('POLICY_LIST_INVALID')
        if set(row['allowed_sources'])-{'local_integration','live_toursdev','github_master','github_candidate'}:
            raise ValueError('POLICY_SOURCE_KIND_NOT_QUALIFIED')
        for k in ('protected_components','site_specific_paths'):
            for value in row[k]:
                if not value.startswith('plugin/') or str(lifecycle.review_path(value))!=value:raise ValueError('POLICY_PATH_INVALID')
        if any(type(row[k]) is not int or not 0<row[k]<=2**31 for k in budgets):raise ValueError('POLICY_BUDGET_INVALID')
        return row
    a,b=parse(before),parse(after)
    changes={k:{'added':sorted(set(b[k])-set(a[k])),'removed':sorted(set(a[k])-set(b[k]))} for k in lists}
    budget_changes={k:{'before':a[k],'after':b[k]} for k in budgets if a[k]!=b[k]}
    review_required=bool(changes['allowed_sources']['added'] or any(changes[k]['removed'] for k in lists[1:]) or budget_changes)
    return {'contract':'mad4b.worker-policy-format-review.v1',
            'before_sha256':original.digest(before),'after_sha256':original.digest(after),
            'fixed_invariants_preserved':True,'list_changes':changes,'budget_changes':budget_changes,
            'additional_semantic_review_required':review_required,
            'format_validated':True,'publication_authorized':False,'read_only':True}

def worker_execution_preconditions(candidate):
    """Explain compatibility with existing primitives, never admit execution."""
    root=Path(candidate['target_root'])
    original.root_owned(root,file=False)
    mode=stat.S_IMODE(root.stat().st_mode)
    blockers=set()
    rows=[]
    for item in candidate['files']:
        if item['action']=='UNCHANGED':continue
        name=item['target']; reasons=set(item['blockers'])
        if item['action']=='CREATE':
            if mode&0o077:reasons.add('CREATE_DIRECTORY_NOT_ROOT_PRIVATE')
            if not name.endswith('.py'):reasons.add('CREATE_FORMAT_NOT_QUALIFIED')
        elif not name.endswith(('.py','.sh')):
            reasons.add('ORIGINAL_REPLACE_VALIDATOR_NOT_QUALIFIED')
        blockers.update(reasons)
        rows.append({'target':name,'action':item['action'],'blockers':sorted(reasons)})
    return {'contract':'mad4b.host-worker-execution-preconditions-review.v1',
            'target_directory_mode':mode,'files':rows,'blockers':sorted(blockers),
            'original_authority_verified':False,'execution_authorized':False,
            'read_only':True}

FAORE_COMPONENT='faore-detached-runtime'
FAORE_SOURCE='ops/mad4b-faore-v1'
FAORE_MEMBERS=('broker_313_readiness.py','stdio_probe_auto.py',
               'stdio_read_probe.py','stdio_routing.py','stdio_scope.py')

def faore_detached_review(catalog,commit):
    """Derive exact release evidence, without creating or enrolling anything."""
    repo=Path(catalog['git_root'])
    root=original.HOST_OWNER_BASE/'faore-runtime-v1'
    release=root/commit
    files=[]
    for name in FAORE_MEMBERS:
        source=FAORE_SOURCE+'/'+name
        raw=git_review_bytes(repo,commit,source)
        compile(raw,source,'exec',dont_inherit=True)
        files.append({'source':source,'target':commit+'/'+name,
                      'source_sha256':original.digest(raw),'mode':0o600})
    enrolled=catalog['owners'].get('faore-runtime')
    claims={(r['source'],r['target']) for r in enrolled['file_claims']} if enrolled else set()
    matches=bool(enrolled and enrolled['target_root']==str(root)
                 and '/run/lock/mad4b-central-wpcli-site.lock' in enrolled['locks']
                 and all((r['source'],r['target']) in claims for r in files))
    return {'component_id':FAORE_COMPONENT,'discovery':'EXACT_DETACHED_SOURCE_MEMBERS',
            'git_commit':commit,'release_root':str(release),'files':files,
            'owner_id':'faore-runtime','exact_owner_claims_present':matches,
            'required_admission':['ORIGINAL_HOST_OWNER_ENROLLMENT',
                                  'ORIGINAL_CREATE_AND_DIRECTORY_ADMISSION',
                                  'ORIGINAL_SYSTEMD_CONFIG_ADMISSION',
                                  'INDEPENDENT_READBACK'],
            'review_scope':'source bytes only; no live directory or service admission',
            'publication_authorized':False,'execution_authorized':False}


DATABASE_ROUTER_COMPONENT='database-router'
DATABASE_ROUTER_SOURCE='ops/company-reconcile/resource-inventory-v1/router-integration'
DATABASE_ROUTER_OPERATION='database.schema.inventory.read'

def database_router_review(catalog,commit):
    """Observe the existing single-file release; never enroll or publish it."""
    repo=Path(catalog['git_root'])
    manifest_raw=git_review_bytes(repo,commit,DATABASE_ROUTER_SOURCE+'/manifest.json')
    manifest=json.loads(manifest_raw)
    spec=manifest['single_file_release']
    operation=manifest['database_operation']
    source=DATABASE_ROUTER_SOURCE+'/router.single.py'
    if (manifest.get('contract')!='mad4b.pinned-resource-read.source-candidate.v1'
        or spec.get('source')!=source or spec.get('target')!='router.py'
        or spec.get('requires_existing_owner_claim') is not True
        or spec.get('policy_admission_required') is not True
        or operation.get('operation_id')!=DATABASE_ROUTER_OPERATION
        or operation.get('effect')!='read_only'
        or operation.get('policy_admission_required') is not True
        or not re.fullmatch(r'[a-f0-9]{64}',str(spec.get('expected_before_sha256','')))):
        raise ValueError('DATABASE_ROUTER_MANIFEST_CONTRACT_INVALID')
    data=git_review_bytes(repo,commit,source)
    digest=original.digest(data)
    if digest!=spec.get('sha256'):raise ValueError('DATABASE_ROUTER_SOURCE_DRIFT')
    compile(data,source,'exec',dont_inherit=True)
    root=original.HOST_OWNER_BASE/'unified-execution-router-v1'
    review=lifecycle.review(catalog,commit,root,[{'source':source,'target':'router.py','sha256':digest}])
    row=review['files'][0]
    before=row['observed_before']
    state=('SOURCE_ALREADY_INSTALLED' if before['sha256']==digest else
           'LIVE_PREIMAGE_MATCHED' if before['sha256']==spec['expected_before_sha256'] else
           'LIVE_PREIMAGE_DRIFT')
    return {'component_id':DATABASE_ROUTER_COMPONENT,'discovery':'EXACT_SINGLE_FILE_RELEASE_MANIFEST',
            'manifest_sha256':original.digest(manifest_raw),'operation_id':DATABASE_ROUTER_OPERATION,
            'state':state,'exact_owner_claims_present':row['owner_id'] is not None,
            'reviews':[review],'required_admission':['ORIGINAL_HOST_OWNER_ENROLLMENT',
                    'ORIGINAL_SOURCE_RELEASE_ADMISSION','EXACT_TARGET_READ_POLICY','INDEPENDENT_READBACK'],
            'read_only':True,'publication_authorized':False,'execution_authorized':False}

def component_catalog(catalog,commit,component_id=None):
    """Derive review groups from original owner claims and the existing worker manifest.

    Catalog claims are not write grants. The provisioning worker remains outside
    V1 admission; discovery never edits the trusted catalog or a live file.
    """
    original.catalog_data_validate(catalog)
    if not isinstance(commit,str) or not original.COMMIT.fullmatch(commit):raise ValueError('INVALID_COMMIT')
    if component_id is not None and not isinstance(component_id,str):raise ValueError('COMPONENT_SELECTOR_INVALID')
    repo=Path(catalog['git_root'])
    groups=[]
    worker_id='release-source-preflight-worker'
    if {worker_id,FAORE_COMPONENT,DATABASE_ROUTER_COMPONENT}&set(catalog['owners']):raise ValueError('COMPONENT_ID_COLLISION')
    if component_id is not None and component_id not in {*catalog['owners'],worker_id,FAORE_COMPONENT,DATABASE_ROUTER_COMPONENT}:
        raise ValueError('COMPONENT_NOT_DISCOVERED')
    for oid,entry in sorted(catalog['owners'].items()):
        if component_id is not None and component_id!=oid:continue
        rows=[];unresolved=[];batches=[]
        for claim in entry['file_claims']:
            try:
                rows.append({**claim,'sha256':lifecycle.git_review_blob(repo,commit,claim['source'])})
            except (ValueError,original.HostSourceDenied,OSError,subprocess.SubprocessError):
                unresolved.append({**claim,'state':'SOURCE_NOT_VERIFIED'})
        if not unresolved:
            for i in range(0,len(rows),original.MAX_FILES):
                try:
                    batches.append(lifecycle.review(catalog,commit,entry['target_root'],rows[i:i+original.MAX_FILES]))
                except (ValueError,original.HostSourceDenied,OSError,subprocess.SubprocessError):
                    unresolved.extend({**row,'state':'LIVE_REVIEW_NOT_VERIFIED'} for row in rows[i:i+original.MAX_FILES])
        groups.append({'component_id':oid,'discovery':'EXISTING_OWNER_CLAIMS',
                       'scope':entry['scope'],'locks':sorted(entry['locks']),
                       'unresolved_members':unresolved,'review_complete':not unresolved,
                       'reviews':batches,'publication_authorized':False})
    if component_id is None or component_id==worker_id:
        manifest_path=lifecycle.PREFLIGHT_SOURCE_ROOT+'/SHA256SUMS'
        manifest=git_review_bytes(repo,commit,manifest_path)
        files=worker_manifest_members(manifest)
        # Only the existing reviewed worker file scope is inspected. A future
        # manifest member cannot silently expand that scope or delete a live file.
        expected=lifecycle.PREFLIGHT_WORKER_FILES-{'SHA256SUMS'}
        unknown=sorted(set(files)-expected)
        omitted=sorted(expected-set(files))
        rows=[{'source':manifest_path,'target':'SHA256SUMS','sha256':original.digest(manifest)}]
        dependencies={}
        modules={Path(n).stem for n in expected if n.endswith('.py')}
        for name in sorted(set(files)&expected):
            source=lifecycle.PREFLIGHT_SOURCE_ROOT+'/'+name
            data=git_review_bytes(repo,commit,source)
            if original.digest(data)!=files[name]:raise ValueError('COMPONENT_MANIFEST_DIGEST_MISMATCH')
            if name.endswith('.py'):
                # AST parsing alone accepts some non-executable Python.
                # Compile source without importing or running it.
                compile(data,source,'exec',dont_inherit=True)
                imports=set()
                for node in ast.walk(ast.parse(data)):
                    if isinstance(node,ast.Import):
                        imports.update(alias.name.split('.')[0] for alias in node.names)
                    elif isinstance(node,ast.ImportFrom) and node.module:
                        imports.add(node.module.split('.')[0])
                dependencies[name]=sorted(x+'.py' for x in imports&modules)
            elif name.endswith('.json'):
                if not isinstance(json.loads(data),dict):raise ValueError('COMPONENT_JSON_OBJECT_REQUIRED')
            rows.append({'source':source,'target':name,'sha256':files[name]})
        candidate=lifecycle.review(catalog,commit,lifecycle.PREFLIGHT_WORKER_ROOT,rows)
        policy_review={'state':'POLICY_PREIMAGE_NOT_AVAILABLE','format_validated':False,'publication_authorized':False}
        policy_row=next((x for x in candidate['files'] if x['target']=='policy.json'),None)
        if policy_row and policy_row['observed_before']['state']=='PRESENT':
            try:
                before=(lifecycle.PREFLIGHT_WORKER_ROOT/'policy.json').read_bytes()
                after=git_review_bytes(repo,commit,lifecycle.PREFLIGHT_SOURCE_ROOT+'/policy.json')
                if original.digest(before)!=policy_row['observed_before']['sha256'] or original.digest(after)!=policy_row['source_sha256']:
                    raise ValueError('POLICY_REVIEW_BYTES_DRIFT')
                policy_review=worker_policy_format_review(before,after)
            except (ValueError,UnicodeError,OSError,original.HostSourceDenied,subprocess.SubprocessError):
                policy_review={'state':'POLICY_FORMAT_NOT_QUALIFIED','format_validated':False,'publication_authorized':False}
        groups.append({'component_id':worker_id,
                       'discovery':'SOURCE_CHECKSUM_MANIFEST',
                       'scope':'OBSERVATION_ONLY_NOT_ENROLLED',
                       'manifest_sha256':original.digest(manifest),
                       'unreviewed_members':unknown,'omitted_members_preserve_live':omitted,
                       'local_python_imports':dependencies,
                       'missing_local_dependencies':sorted({d for ds in dependencies.values() for d in ds if d not in files}),
                       'manifest_scope_complete':not unknown and not omitted,
                       'reviews':[candidate],'execution_preconditions':worker_execution_preconditions(candidate),
                       'policy_format_review':policy_review,
                       'live_manifest_review':worker_live_manifest_review(candidate),
                       'publication_authorized':False})
    if component_id==FAORE_COMPONENT:
        groups.append(faore_detached_review(catalog,commit))
    if component_id==DATABASE_ROUTER_COMPONENT:
        groups.append(database_router_review(catalog,commit))
    result={'contract':'mad4b.host-component-lifecycle-catalog-review.v1','git_commit':commit,
            'owner_catalog_sha256':original.digest(original.canon(catalog)),
            'component_filter':component_id,'components':groups,'read_only':True,'publication_authorized':False,
            'mutation_performed':False}
    result['review_sha256']=original.digest(original.canon(result))
    return result

def verify_component_review(report,catalog):
    """Verify exact read-only evidence against immutable source and fresh live preimages."""
    if (not isinstance(report,dict) or report.get('contract')!='mad4b.host-component-lifecycle-catalog-review.v1'
        or report.get('read_only') is not True or report.get('publication_authorized') is not False
        or report.get('mutation_performed') is not False or 'component_filter' not in report):
        raise ValueError('COMPONENT_REVIEW_CONTRACT_INVALID')
    digest=report.get('review_sha256')
    if not isinstance(digest,str) or original.digest(original.canon({k:v for k,v in report.items() if k!='review_sha256'}))!=digest:
        raise ValueError('COMPONENT_REVIEW_DIGEST_MISMATCH')
    current=component_catalog(catalog,report.get('git_commit'),report['component_filter'])
    if current!=report:raise ValueError('COMPONENT_REVIEW_SOURCE_OR_LIVE_DRIFT')
    return {'state':'EXACT_COMPONENT_REVIEW_REVERIFIED','review_sha256':digest,
            'component_filter':report['component_filter'],'read_only':True,
            'execution_authorized':False,'publication_authorized':False}

REQUEST='mad4b.host-component-lifecycle-review-request.v1'


def plan_request(request,catalog):
    """Use the same read-only component review through the original publisher."""
    if (not isinstance(request,dict) or
        set(request)!={'contract','git_commit','component_id'} or
        request['contract']!=REQUEST or not isinstance(request['component_id'],str)):
        raise ValueError('COMPONENT_REVIEW_REQUEST_INVALID')
    return component_catalog(catalog,request['git_commit'],request['component_id'])


def main():
    import argparse,sys
    ap=argparse.ArgumentParser(description='Read-only native host component lifecycle evidence')
    ap.add_argument('action',choices=('review','verify'))
    ap.add_argument('--commit')
    ap.add_argument('--component')
    args=ap.parse_args()
    catalog=original.checked_host_catalog()
    if args.action=='review':
        if not args.commit:ap.error('exact commit required')
        result=component_catalog(catalog,args.commit,args.component)
    else:
        if args.commit or args.component:ap.error('verify uses the supplied review only')
        raw=sys.stdin.buffer.read(1024*1024+1)
        if len(raw)>1024*1024:raise ValueError('COMPONENT_REVIEW_INPUT_OVERSIZE')
        result=verify_component_review(json.loads(raw),catalog)
    print(json.dumps(result,sort_keys=True))
    return 0

if __name__=='__main__':
    raise SystemExit(main())
