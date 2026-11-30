"""Advisory component inventory from exact installed service declarations.
No execution, ownership enrollment, source mapping by filename, or publication.
"""
import hashlib, re, shlex, subprocess, stat, sys, collections, os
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

def component_source_review(declarations, scripts, read_script, verify_blob, object_format):
    """Exact content evidence, not ownership or effective unit execution proof.

    scripts maps regular canonical source paths to Git blob IDs. The read
    callback receives only literal paths in matched service declarations.
    """
    if object_format not in ('sha1','sha256') or len(scripts)>8192:
        raise ValueError('SCRIPT_INDEX_UNAVAILABLE')
    index=collections.defaultdict(list)
    for path,oid in sorted(scripts.items()):
        index[oid].append(path)
    targets=collections.defaultdict(set)
    for row in declarations['rows']:
        if row['state']!='EXACT_DECLARATION_MATCH':continue
        for component in row['components']:
            targets[component['installed_path']].add(row['source_config'])
    if len(targets)>512:raise ValueError('COMPONENT_LIMIT')
    rows=[]
    for target,configs in sorted(targets.items()):
        path=PurePosixPath(target)
        if not path.is_absolute() or not path.is_relative_to(ROOT) or '..' in path.parts or path.suffix not in ('.py','.sh'):
            raise ValueError('COMPONENT_SCOPE_INVALID')
        row={'installed_path':target,'source_declarations':sorted(configs),
             'component_families':sorted({str(PurePosixPath(c).parent) for c in configs}),
             'source_identity_verified':False,'owner_verified':False,'publication_authorized':False}
        try:raw=read_script(target)
        except (OSError,ValueError):raw=None
        if raw is None:
            row.update(state='INSTALLED_SCRIPT_UNAVAILABLE',installed_sha256=None,exact_source_candidates=[])
        else:
            content_sha=sha(raw)
            oid=hashlib.new(object_format,b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest()
            candidates=index.get(oid,[])
            if len(candidates)>64:raise ValueError('SCRIPT_MATCH_FANOUT')
            if any(verify_blob(c)!=content_sha for c in candidates):raise ValueError('SOURCE_SCRIPT_DIGEST_MISMATCH')
            state='EXACT_SOURCE_BYTES_MATCH' if len(candidates)==1 else ('AMBIGUOUS_EXACT_SOURCE_BYTES' if candidates else 'NO_EXACT_SOURCE_BYTES')
            row.update(state=state,installed_sha256=content_sha,exact_source_candidates=candidates)
            # A literal Git-relative suffix is only a review hint, never a
            # source match or a proposed installation mapping.
            hints=[]
            parts=path.parts
            for i,part in enumerate(parts):
                if part=='ops':
                    hint='/'.join(parts[i:])
                    if hint in scripts and hint not in candidates:hints.append(hint)
            row['literal_source_path_hints']=sorted(set(hints))
        rows.append(row)
    return {'contract':'mad4b.provisioning-component-source-review.v1',
            'component_count':len(rows),'canonical_script_count':len(scripts),
            'state_counts':dict(collections.Counter(x['state'] for x in rows)),
            'components':rows,'scope':'exact byte evidence within Git ops script index; no deployment mapping or owner inference',
            'authorizing':False,'publication_authorized':False,'mutation_performed':False}

EFFECTIVE_PROPERTIES=('LoadState','ActiveState','UnitFileState','Result','NeedDaemonReload',
    'FragmentPath','DropInPaths','ExecStart','ExecStartPre','ExecStartPost','TriggeredBy')
def effective_service_review(declarations,read_unit):
    """Observe manager-loaded commands, not execution or absence of indirect references."""
    unavailable={x['installed_path'] for x in declarations['component_source_review']['components']
        if x['state']=='INSTALLED_SCRIPT_UNAVAILABLE'}
    units=collections.defaultdict(lambda: {'configs':set(),'references':set()})
    for row in declarations['rows']:
        refs={x['installed_path'] for x in row['components']} & unavailable
        if not refs:continue
        path=PurePosixPath(row['installed_config'])
        unit=path.name if path.suffix=='.service' else path.parent.name.removesuffix('.d')
        if not re.fullmatch(r'mad4b-[A-Za-z0-9_.@-]+\.service',unit):raise ValueError('UNIT_ID_INVALID')
        units[unit]['configs'].add(str(path));units[unit]['references'].update(refs)
    if len(units)>128:raise ValueError('UNIT_REVIEW_LIMIT')
    rows=[]
    for unit,group in sorted(units.items()):
        try:d=read_unit(unit)
        except (OSError,ValueError,subprocess.SubprocessError):d={}
        valid=(isinstance(d,dict) and all(isinstance(d.get(k),str) for k in EFFECTIVE_PROPERTIES)
            and d['LoadState']=='loaded' and d['NeedDaemonReload']=='no'
            and group['configs'] <= ({d['FragmentPath']}|set(d['DropInPaths'].split())))
        current=set()
        if valid:
            # Literal script tokens in the manager's serialized command properties.
            # Do not interpret shell programs, variables, escapes or dependencies.
            for key in ('ExecStart','ExecStartPre','ExecStartPost'):
                current.update(re.findall(r'(?<![A-Za-z0-9_./-])/opt/mad4b-company-provisioning/[A-Za-z0-9_./-]+\.(?:py|sh)(?=\s|;|$)',d[key]))
        for ref in sorted(group['references']):
            state=('MANAGER_COMMANDS_UNOBSERVED' if not valid else
                'OLD_REFERENCE_STILL_OBSERVED' if ref in current else 'OLD_REFERENCE_NOT_OBSERVED')
            rows.append({'unit':unit,'old_reference':ref,'state':state,
                'effective_script_references':sorted(current),
                'active_state':d.get('ActiveState') if valid else None,
                'unit_file_state':d.get('UnitFileState') if valid else None,
                'result':d.get('Result') if valid else None,
                'triggered_by':d['TriggeredBy'].split() if valid else [],
                'execution_verified':False,'retirement_authorized':False})
    return {'contract':'mad4b.provisioning-effective-service-review.v1','unit_count':len(units),
        'reference_count':len(rows),'state_counts':dict(collections.Counter(x['state'] for x in rows)),
        'rows':rows,'coverage':'manager-loaded literal command tokens only; no indirect execution or retirement proof',
        'authorizing':False,'publication_authorized':False,'mutation_performed':False}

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
        object_format=git('rev-parse','--show-object-format').decode().strip()
        scripts={}
        for entry in git('ls-tree','-r','-z',commit,'ops').split(b'\0'):
            if not entry:continue
            meta,name=entry.split(b'\t',1)
            mode,kind,oid=meta.decode().split()
            name=name.decode()
            if mode in ('100644','100755') and kind=='blob' and name.endswith(('.py','.sh')):
                scripts[name]=oid
        def read_script(target):
            p=Path(target)
            try:original.root_owned(p,file=True)
            except original.HostSourceDenied:return None
            fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
            with os.fdopen(fd,'rb') as f:
                before=os.fstat(f.fileno())
                if not stat.S_ISREG(before.st_mode) or before.st_uid!=0 or before.st_gid!=0 or before.st_mode&0o022 or before.st_size>original.MAX_BYTES:
                    raise ValueError('SCRIPT_READ_SCOPE')
                raw=f.read(original.MAX_BYTES+1)
                after=os.fstat(f.fileno())
                if len(raw)!=before.st_size or (before.st_ino,before.st_size,before.st_mtime_ns)!=(after.st_ino,after.st_size,after.st_mtime_ns):
                    raise ValueError('SCRIPT_DRIFT')
                return raw
        result['component_source_review']=component_source_review(result,scripts,read_script,
            lambda name:lifecycle.git_review_blob(repo,commit,name),object_format)
        def read_unit(unit):
            raw=subprocess.run(['systemctl','show','--no-pager',unit]+
                ['--property='+k for k in EFFECTIVE_PROPERTIES],capture_output=True,check=True,timeout=10).stdout
            if len(raw)>131072:raise ValueError('UNIT_OBSERVATION_SIZE')
            values={}
            for line in raw.decode().splitlines():
                key,sep,value=line.partition('=')
                if not sep or key not in EFFECTIVE_PROPERTIES or key in values:raise ValueError('UNIT_OBSERVATION_SHAPE')
                values[key]=value
            # systemctl omits unset command-list properties even with --all.
            for key in ('ExecStart','ExecStartPre','ExecStartPost'):
                values.setdefault(key,'')
            return values
        result['effective_service_review']=effective_service_review(result,read_unit)
        if original.checked_host_catalog()!=catalog:raise ValueError('OWNER_CATALOG_DRIFT')
        result.update(source_config_count=len(sources),installed_config_count=len(installed),
                      skipped_config_count=skipped,owner_catalog_sha256=original.digest(original.canon(catalog)),
                      installed_scope='root-owned regular mad4b service and service drop-in files under /etc/systemd/system')
        result['review_sha256']=original.digest(original.canon(result))
        return result
    finally:sys.path.remove(str(directory))
