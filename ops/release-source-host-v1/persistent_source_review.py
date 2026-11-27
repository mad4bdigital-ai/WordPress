"""Private cross-process cache for advisory Git review, never for admission."""
import fcntl
import json
import os
import re
import stat
import tempfile
import time
from pathlib import Path
import source_preflight as pre
from incremental_source_review import ReviewSession, tree_index

CONTRACT='mad4b.incremental-review-cache.v1'
MAX_CACHE_BYTES=8*1024*1024
MAX_AGE=86400

def private_directory(path):
    path.mkdir(mode=0o700,exist_ok=True)
    info=path.lstat()
    if not stat.S_ISDIR(info.st_mode) or info.st_uid!=os.geteuid() or stat.S_IMODE(info.st_mode)!=0o700:
        raise pre.Blocked('review_cache_directory_untrusted')

def identity(repo,policy):
    common=pre.command(['git','-C',str(repo),'rev-parse','--path-format=absolute','--git-common-dir']).decode()
    # Bind policy and implementation, not a mutable worktree name.
    implementation=Path(__file__).with_name('incremental_source_review.py').read_bytes()
    return pre.digest(pre.canonical({'repository':str(Path(common).resolve(strict=True)),
        'policy':policy,'implementation_sha256':pre.digest(implementation),
        'cache_contract':CONTRACT}))

def restore(session,path,key,now):
    try:
        fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
        with os.fdopen(fd,'rb') as f:
            info=os.fstat(f.fileno())
            if not stat.S_ISREG(info.st_mode) or info.st_uid!=os.geteuid() or stat.S_IMODE(info.st_mode)!=0o600 or info.st_size>MAX_CACHE_BYTES:
                return 'REBUILT_UNTRUSTED'
            raw=f.read(MAX_CACHE_BYTES+1)
        if len(raw)>MAX_CACHE_BYTES:return 'REBUILT_OVERSIZE'
        envelope=json.loads(raw); body=envelope['body']
        if envelope['sha256']!=pre.digest(pre.canonical(body)) or body['contract']!=CONTRACT or body['identity']!=key:
            return 'REBUILT_INVALID'
        if type(body['observed_at']) is not int or not 0<=now-body['observed_at']<=MAX_AGE:
            return 'REBUILT_EXPIRED'
        # Re-discover previous tree metadata from the actual immutable commit.
        entries=tree_index(session.repo,body['commit'],session.policy)
        wanted={(v[1],v[2]) for v in entries.values()}
        rows=body['hashes']
        if not isinstance(rows,list) or len(rows)!=len(wanted):return 'REBUILT_INVALID'
        hashes={}
        for oid,size,sha in rows:
            if not isinstance(oid,str) or type(size) is not int or not isinstance(sha,str) or not re.fullmatch('[a-f0-9]{64}',sha):
                return 'REBUILT_INVALID'
            k=(oid,size)
            if k not in wanted or k in hashes:return 'REBUILT_INVALID'
            hashes[k]=sha
        if hashes.keys()!=wanted:return 'REBUILT_INVALID'
        session.entries,session.hashes,session.commit=entries,hashes,body['commit']
        return 'RESTORED'
    except FileNotFoundError:return 'COLD'
    except (OSError,ValueError,TypeError,KeyError,pre.Blocked):return 'REBUILT_INVALID'

def save(session,path,key,now):
    body={'contract':CONTRACT,'identity':key,'commit':session.commit,'observed_at':now,
          'hashes':[[oid,size,sha] for (oid,size),sha in sorted(session.hashes.items())]}
    raw=pre.canonical({'body':body,'sha256':pre.digest(pre.canonical(body))})
    if len(raw)>MAX_CACHE_BYTES:raise pre.Blocked('review_cache_budget')
    fd,tmp=tempfile.mkstemp(prefix='.review-',dir=path.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(raw);f.flush();os.fsync(f.fileno())
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

def observe(config,policy,ref,expected_head,site,now=None):
    if site not in ('toursdev','wayfa'):raise pre.Blocked('review_cache_site_invalid')
    branch,pinned=pre.local_reference(ref); repo=Path(config['repo'])
    resolve=lambda:pre.resolve_local_reference(repo,ref)[0]
    if resolve()!=expected_head:raise pre.Blocked('review_head_moved')
    now=int(time.time()) if now is None else now
    directory=Path(config['reports_dir'])/'incremental-review-cache'
    private_directory(directory)
    key=identity(repo,policy)
    # One bounded slot per site; switching refs never creates unbounded files.
    # Keep historical comparisons separate from the canonical HEAD cache.
    slot=site+('-pinned' if pinned else '')
    path=directory/(slot+'.json')
    lock=os.open(directory/(slot+'.lock'),os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW|os.O_NONBLOCK,0o600)
    try:
        info=os.fstat(lock)
        if not stat.S_ISREG(info.st_mode) or info.st_uid!=os.geteuid() or stat.S_IMODE(info.st_mode)!=0o600:
            raise pre.Blocked('review_cache_lock_untrusted')
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        session=ReviewSession(repo,policy)
        state=restore(session,path,key,now)
        _,result=session.observe(expected_head)
        # Keep completed, immutable Git blob work even if the branch advances.
        # This private cache is not current-source evidence and is never used
        # by admission. The next observation reindexes its own exact commit.
        # Exact unchanged inventory retains its original cache age.
        if state!='RESTORED' or result['previous_commit']!=expected_head or result['blobs_hashed'] or result['changed_physical_paths']:
            save(session,path,key,now)
        if resolve()!=expected_head:raise pre.Blocked('review_head_moved')
        result.update(cache_state=state,source_reference=ref,observed_at=now,archive_equivalence='NOT_VERIFIED')
        return result
    finally:os.close(lock)
