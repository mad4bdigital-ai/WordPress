"""Advisory component inventory from exact installed service declarations.
No execution, ownership enrollment, source mapping by filename, or publication.
"""
import hashlib, re, shlex, subprocess, stat, sys
from pathlib import Path, PurePosixPath

ROOT=PurePosixPath('/opt/mad4b-company-provisioning')
def sha(raw):return hashlib.sha256(raw).hexdigest()

def references(raw):
    """Literal script references only; not a systemd execution parser."""
    out=set()
    for line in raw.decode('utf-8').splitlines():
        if not re.match(r'^\s*Exec(?:Start|StartPre|StartPost)=',line):continue
        try:tokens=shlex.split(line.split('=',1)[1])
        except ValueError:continue
        for token in tokens:
            path=PurePosixPath(token)
            if (path.is_absolute() and path.is_relative_to(ROOT) and str(path)==token
                and '..' not in path.parts and path.suffix in ('.py','.sh')
                and re.fullmatch(r'/[A-Za-z0-9_./-]+',token)):
                out.add(token)
    return sorted(out)

def review(source_configs,installed_configs,owner_catalog,commit):
    if not re.fullmatch('[a-f0-9]{40}',commit):raise ValueError('EXACT_COMMIT_REQUIRED')
    if len(source_configs)>512 or len(installed_configs)>1024:raise ValueError('INVENTORY_LIMIT')
    index={}
    for path,raw in sorted(source_configs.items()):
        refs=references(raw)
        if refs:index.setdefault(sha(raw),[]).append((path,refs))
    claims={}
    for owner,row in owner_catalog['owners'].items():
        for c in row['file_claims']:
            path=str(PurePosixPath(row['target_root'])/c['target'])
            if path in claims:raise ValueError('AMBIGUOUS_OWNER')
            claims[path]=owner
    rows=[];unmatched=0
    for path,raw in sorted(installed_configs.items()):
        refs=references(raw)
        if not refs:continue
        matches=index.get(sha(raw),[])
        if len(matches)!=1:
            unmatched+=1
            rows.append({'installed_config':path,'config_sha256':sha(raw),'state':'SOURCE_DECLARATION_UNRESOLVED',
                         'candidate_count':len(matches),'components':[],'authorizing':False})
            continue
        source,refs=matches[0]
        rows.append({'installed_config':path,'config_sha256':sha(raw),'source_config':source,
                     'state':'EXACT_DECLARATION_MATCH','components':[
                         {'installed_path':ref,'owner_id':claims.get(ref),
                          'state':'REGISTERED_OWNER_CLAIM' if ref in claims else 'OWNER_CLAIM_UNOBSERVED',
                          'script_source_verified':False,'publication_authorized':False}
                         for ref in refs],'authorizing':False})
    return {'contract':'mad4b.provisioning-service-ownership-review.v1','source_commit':commit,
            'rows':rows,'exact_declaration_count':len(rows)-unmatched,'unresolved_declaration_count':unmatched,
            'coverage':'literal script references in supplied service declarations; effective execution and script source identity not verified',
            'owner_catalog_changed':False,'publication_authorized':False,'authorizing':False,'mutation_performed':False}

def observe(commit):
    """Read only bounded, root-owned on-disk MAD4B unit declarations."""
    directory=Path(__file__).resolve().parents[1]/'native-source-publisher-v1'
    sys.path.insert(0,str(directory))
    try:
        import native_host_source_ownership as original
        import host_source_lifecycle_review as lifecycle
        catalog=original.checked_host_catalog()
        repo=Path(catalog['git_root'])
        def git(*args):
            return subprocess.run(['git','-C',str(repo),*args],capture_output=True,check=True,timeout=20).stdout
        if not original.COMMIT.fullmatch(commit):raise ValueError('EXACT_COMMIT_REQUIRED')
        names=git('ls-tree','-r','--name-only',commit,'ops').decode().splitlines()
        names=[n for n in names if n.endswith(('.service','.conf'))]
        if len(names)>512:raise ValueError('SOURCE_CONFIG_LIMIT')
        sources={}
        for n in names:
            digest=lifecycle.git_review_blob(repo,commit,n)
            raw=git('show',commit+':'+n)
            if sha(raw)!=digest:raise ValueError('SOURCE_CONFIG_DRIFT')
            sources[n]=raw
        unit_root=Path('/etc/systemd/system')
        configs=sorted(set(unit_root.glob('mad4b-*.service'))|set(unit_root.glob('mad4b-*.service.d/*.conf')))
        if len(configs)>1024:raise ValueError('INSTALLED_CONFIG_LIMIT')
        installed={};skipped=0
        for f in configs:
            try:
                if f.is_symlink():raise ValueError('SYMLINK')
                original.root_owned(f,file=True)
                before=f.stat()
                if before.st_size>131072:raise ValueError('UNIT_SIZE')
                raw=f.read_bytes();after=f.stat()
                if (before.st_ino,before.st_size,before.st_mtime_ns)!=(after.st_ino,after.st_size,after.st_mtime_ns) or len(raw)!=before.st_size:raise ValueError('UNIT_DRIFT')
                installed[str(f)]=raw
            except (OSError,ValueError,original.HostSourceDenied):
                skipped+=1
        result=review(sources,installed,catalog,commit)
        if original.checked_host_catalog()!=catalog:raise ValueError('OWNER_CATALOG_DRIFT')
        result.update(source_config_count=len(sources),installed_config_count=len(installed),
                      skipped_config_count=skipped,owner_catalog_sha256=original.digest(original.canon(catalog)),
                      installed_scope='root-owned regular mad4b service and service drop-in files under /etc/systemd/system')
        result['review_sha256']=original.digest(original.canon(result))
        return result
    finally:sys.path.remove(str(directory))
