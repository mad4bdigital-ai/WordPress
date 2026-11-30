"""Private filesystem primitives for future signed CREATE transaction.

Not an executor or authority interface. No CLI or registry registration.
Caller must hold the original owner lock throughout create/readback/rollback,
and must persist signed transaction intent before calling. This per-file journal\nis additional evidence, not signed authority. V1 publisher never calls this.
"""
import hashlib,json,os,re,stat
from uuid import uuid4

MAX_BYTES=2_000_000
NAME=re.compile(r'^[A-Za-z0-9][A-Za-z0-9._-]{0,239}$')
SHA=re.compile(r'^[a-f0-9]{64}$')

class CreateUncertain(RuntimeError):
    """An effect may exist; require durable intent reconciliation, no replay."""

def _name(name):
    if not isinstance(name,str) or not NAME.fullmatch(name) or name in ('.','..'):
        raise ValueError('CREATE_BASENAME_INVALID')

def _directory(fd):
    s=os.fstat(fd)
    if not stat.S_ISDIR(s.st_mode) or s.st_uid!=0 or s.st_gid!=0 or s.st_mode&0o077:
        raise ValueError('CREATE_DIRECTORY_NOT_ROOT_PRIVATE')
    return (s.st_dev,s.st_ino)

def _inspect(fd,name,*,_staged=False,_links=(1,)):
    if _staged:
        if not isinstance(name,str) or not re.fullmatch(r"\.mad4b-create-[a-f0-9]{32}",name):
            raise ValueError("CREATE_STAGED_NAME_INVALID")
    else:_name(name)
    parent=_directory(fd)
    file=os.open(name,os.O_RDONLY|os.O_NONBLOCK|os.O_NOFOLLOW|os.O_CLOEXEC,dir_fd=fd)
    try:
        s=os.fstat(file)
        if not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_gid!=0 or s.st_nlink not in _links or s.st_size>MAX_BYTES:
            raise ValueError('CREATE_FILE_NOT_EXACT_PRIVATE_REGULAR')
        with os.fdopen(file,'rb',closefd=False) as stream:
            data=stream.read(MAX_BYTES+1)
        end=os.fstat(file)
        identity=(s.st_dev,s.st_ino,s.st_size,s.st_mtime_ns,s.st_ctime_ns,s.st_mode,s.st_nlink)
        if identity!=(end.st_dev,end.st_ino,end.st_size,end.st_mtime_ns,end.st_ctime_ns,end.st_mode,end.st_nlink) or len(data)!=s.st_size:
            raise ValueError('CREATE_FILE_CHANGED_DURING_READ')
        named=os.stat(name,dir_fd=fd,follow_symlinks=False)
        if (named.st_dev,named.st_ino)!=(s.st_dev,s.st_ino):
            raise ValueError('CREATE_FILE_NAME_CHANGED')
        return {'parent_dev':parent[0],'parent_ino':parent[1],'dev':s.st_dev,'ino':s.st_ino,
                'mode':stat.S_IMODE(s.st_mode),'sha256':hashlib.sha256(data).hexdigest()}
    finally:os.close(file)

def _prepared_name(plan_sha256,name):
    _name(name)
    if not isinstance(plan_sha256,str) or not SHA.fullmatch(plan_sha256):
        raise ValueError('CREATE_PLAN_DIGEST_INVALID')
    return plan_sha256+'.'+hashlib.sha256(name.encode()).hexdigest()+'.create-intent.json'

def _record_prepared(journal_fd,plan_sha256,name,record):
    _directory(journal_fd)
    path=_prepared_name(plan_sha256,name)
    data=json.dumps(record,sort_keys=True,separators=(',',':')).encode()
    f=os.open(path,os.O_CREAT|os.O_EXCL|os.O_WRONLY|os.O_NOFOLLOW|os.O_CLOEXEC,0o600,dir_fd=journal_fd)
    with os.fdopen(f,'wb') as out:
        os.fchmod(out.fileno(),0o600)
        out.write(data);out.flush();os.fsync(out.fileno())
    os.fsync(journal_fd)

def _atomic_create(fd,name,data,expected_sha256,mode=0o600,*,journal_fd,plan_sha256):
    """Publish completed bytes with link(2), which refuses existing targets."""
    _name(name);parent=_directory(fd)
    if (not isinstance(data,bytes) or not 0<len(data)<=MAX_BYTES or mode!=0o600 or
        not isinstance(expected_sha256,str) or not SHA.fullmatch(expected_sha256) or
        hashlib.sha256(data).hexdigest()!=expected_sha256):
        raise ValueError('CREATE_SOURCE_INVALID')
    _directory(journal_fd)
    _prepared_name(plan_sha256,name)
    if _directory(journal_fd)==parent:raise ValueError('CREATE_JOURNAL_MUST_BE_SEPARATE')
    temp='.mad4b-create-'+uuid4().hex
    staged=False;linked=False
    try:
        f=os.open(temp,os.O_CREAT|os.O_EXCL|os.O_WRONLY|os.O_NOFOLLOW|os.O_CLOEXEC,mode,dir_fd=fd)
        staged=True
        with os.fdopen(f,'wb') as out:
            os.fchmod(out.fileno(),mode)
            s=os.fstat(out.fileno())
            if s.st_uid!=0 or s.st_gid!=0 or s.st_nlink!=1:
                raise ValueError('CREATE_STAGED_OWNER_INVALID')
            out.write(data);out.flush();os.fsync(out.fileno())
        # Persist the identity before link. No successful intent may be reused,
        # including after a conflict or interrupted attempt.
        record={'contract':'mad4b.host-create-prepared.v1','plan_sha256':plan_sha256,
                'name':name,'staged_name':temp,'parent_dev':parent[0],'parent_ino':parent[1],
                'dev':s.st_dev,'ino':s.st_ino,'mode':mode,'sha256':expected_sha256,
                'publication_authorized':False}
        _record_prepared(journal_fd,plan_sha256,name,record)
        # Both names are anchored to the same verified directory descriptor.
        os.link(temp,name,src_dir_fd=fd,dst_dir_fd=fd,follow_symlinks=False)
        linked=True
        os.unlink(temp,dir_fd=fd);staged=False
        os.fsync(fd)
        proof=_inspect(fd,name)
        if ((proof['parent_dev'],proof['parent_ino'])!=parent or
            proof['sha256']!=expected_sha256 or proof['mode']!=mode or
            (proof['dev'],proof['ino'])!=(s.st_dev,s.st_ino)):
            raise ValueError('CREATE_READBACK_MISMATCH')
        return proof
    except Exception as exc:
        # After successful link, cleanup cannot claim the target was never created.
        # Leave the target for reconciliation; never overwrite or blindly remove it.
        if staged:
            try:os.unlink(temp,dir_fd=fd)
            except OSError:raise CreateUncertain('CREATE_STAGING_CLEANUP_UNCONFIRMED') from exc
        if linked:raise CreateUncertain('CREATE_EFFECT_UNCONFIRMED') from exc
        raise

def _verify_created(fd,name,proof):
    if not isinstance(proof,dict) or _inspect(fd,name)!=proof:
        raise ValueError('CREATE_READBACK_DRIFT')
    return True

def _rollback_created(fd,name,proof):
    """Only remove an exact created inode under the original exclusive owner lock.

    The lock must exclude all participating writers. No filesystem CAS unlink
    exists here; arbitrary concurrent root writers are outside that guarantee.
    """
    _verify_created(fd,name,proof)
    try:
        os.unlink(name,dir_fd=fd)
        os.fsync(fd)
    except OSError as exc:
        raise CreateUncertain('CREATE_ROLLBACK_UNCONFIRMED') from exc
    try:os.stat(name,dir_fd=fd,follow_symlinks=False)
    except FileNotFoundError:return True
    raise CreateUncertain('CREATE_ROLLBACK_ABSENCE_UNCONFIRMED')
