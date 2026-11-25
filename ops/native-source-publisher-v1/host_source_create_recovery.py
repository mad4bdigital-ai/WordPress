"""Read-only reconciliation of CREATE preparation evidence.

No retry, cleanup, authority, final receipt or runtime registration.
Caller must hold the original owner lock for a coherent observation.
"""
import json,os,re,stat
import host_source_create_filesystem as fs

FIELDS={'contract','plan_sha256','name','staged_name','parent_dev','parent_ino',
        'dev','ino','mode','sha256','publication_authorized'}
MAX_RECORD=8192

def _unique(pairs):
    result={}
    for k,v in pairs:
        if k in result:raise ValueError('DUPLICATE_INTENT_KEY')
        result[k]=v
    return result

def _record(journal_fd,plan_sha256,name):
    fs._directory(journal_fd)
    path=fs._prepared_name(plan_sha256,name)
    fd=os.open(path,os.O_RDONLY|os.O_NONBLOCK|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=journal_fd)
    try:
        s=os.fstat(fd)
        if (not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_gid!=0 or
            s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o600 or not 0<s.st_size<=MAX_RECORD):
            raise ValueError('INTENT_NOT_PRIVATE_REGULAR')
        with os.fdopen(fd,'rb',closefd=False) as stream:raw=stream.read(MAX_RECORD+1)
        after=os.fstat(fd)
        named=os.stat(path,dir_fd=journal_fd,follow_symlinks=False)
        def stamp(x):return (x.st_dev,x.st_ino,x.st_size,x.st_mtime_ns,x.st_ctime_ns,x.st_mode,x.st_nlink)
        if stamp(s)!=stamp(after) or stamp(after)!=stamp(named) or len(raw)!=s.st_size:
            raise ValueError('INTENT_CHANGED_DURING_READ')
        v=json.loads(raw,object_pairs_hook=_unique)
        if (not isinstance(v,dict) or set(v)!=FIELDS or
            v['contract']!='mad4b.host-create-prepared.v1' or
            v['plan_sha256']!=plan_sha256 or v['name']!=name or
            v['publication_authorized'] is not False or v['mode']!=0o600 or
            not isinstance(v['sha256'],str) or not fs.SHA.fullmatch(v['sha256']) or
            not isinstance(v['staged_name'],str) or not re.fullmatch(r'\.mad4b-create-[a-f0-9]{32}',v['staged_name']) or
            any(type(v[k]) is not int or v[k]<0 for k in ('parent_dev','parent_ino','dev','ino'))):
            raise ValueError('INTENT_BINDING_INVALID')
        return v
    finally:os.close(fd)

def _observe(fd,name,staged=False):
    try:
        proof=fs._inspect(fd,name,_staged=staged,_links=(1,2))
        link_count=os.stat(name,dir_fd=fd,follow_symlinks=False).st_nlink
        return proof,link_count
    except FileNotFoundError:return None,None

def observe(fd,journal_fd,plan_sha256,name,expected_sha256):
    fs._name(name)
    if not isinstance(expected_sha256,str) or not fs.SHA.fullmatch(expected_sha256):
        raise ValueError('EXPECTED_SOURCE_INVALID')
    parent=fs._directory(fd)
    if fs._directory(journal_fd)==parent:raise ValueError('CREATE_JOURNAL_MUST_BE_SEPARATE')
    result={'contract':'mad4b.host-create-recovery-observation.v1','plan_sha256':plan_sha256,
            'name':name,'state':'RECOVERY_REQUIRED','reason':None,'read_only':True,
            'automatic_retry_allowed':False,'publication_authorized':False,
            'original_313_signed_receipt':False,'mutation_performed':False}
    try:
        try:r=_record(journal_fd,plan_sha256,name)
        except FileNotFoundError:
            result['reason']='PREPARED_RECORD_UNAVAILABLE';return result
        if (r['parent_dev'],r['parent_ino'])!=parent or r['sha256']!=expected_sha256:
            result['reason']='PREPARED_BINDING_MISMATCH';return result
        expected={k:r[k] for k in ('parent_dev','parent_ino','dev','ino','mode','sha256')}
        target,tl=_observe(fd,name)
        staged,sl=_observe(fd,r['staged_name'],True)
        if target is None and staged is None:
            result.update(state='BOTH_NAMES_ABSENT_OBSERVED',reason='NO_CURRENT_EFFECT_OBSERVED')
        elif target is None and staged==expected and sl==1:
            result.update(state='STAGED_ONLY_OBSERVED',reason='PUBLICATION_NOT_OBSERVED')
        elif target==expected and staged==expected and tl==sl==2:
            result.update(state='TWO_LINKS_OBSERVED',reason='PUBLICATION_AND_STAGING_NAMES_PRESENT')
        elif target==expected and staged is None and tl==1:
            result.update(state='EXPECTED_TARGET_OBSERVED',reason='MATCHES_PREPARED_FILE_IDENTITY')
        else:result['reason']='CURRENT_FILE_IDENTITY_OR_LINKS_DIFFER'
    except (OSError,ValueError,TypeError,KeyError,UnicodeError):
        result['reason']='OBSERVATION_UNAVAILABLE_OR_INVALID'
    return result
