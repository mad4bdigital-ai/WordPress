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
    if worker_id in catalog['owners']:raise ValueError('COMPONENT_ID_COLLISION')
    if component_id is not None and component_id not in {*catalog['owners'],worker_id}:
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
        files={}
        for line in manifest.decode('utf-8').splitlines():
            match=re.fullmatch(r'([a-f0-9]{64})  ([A-Za-z0-9_.-]+)',line)
            if not match:raise ValueError('COMPONENT_MANIFEST_ROW_INVALID')
            digest,name=match.groups()
            if name=='SHA256SUMS' or name in files:raise ValueError('COMPONENT_MANIFEST_DUPLICATE')
            files[name]=digest
        if not files or len(files)>=original.MAX_FILES:raise ValueError('COMPONENT_MANIFEST_BUDGET')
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
        groups.append({'component_id':worker_id,
                       'discovery':'SOURCE_CHECKSUM_MANIFEST',
                       'scope':'OBSERVATION_ONLY_NOT_ENROLLED',
                       'manifest_sha256':original.digest(manifest),
                       'unreviewed_members':unknown,'omitted_members_preserve_live':omitted,
                       'local_python_imports':dependencies,
                       'missing_local_dependencies':sorted({d for ds in dependencies.values() for d in ds if d not in files}),
                       'manifest_scope_complete':not unknown and not omitted,
                       'reviews':[candidate],'execution_preconditions':worker_execution_preconditions(candidate),
                       'publication_authorized':False})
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
