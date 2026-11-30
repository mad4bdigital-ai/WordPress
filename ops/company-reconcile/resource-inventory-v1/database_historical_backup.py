"""Inspect a private historical gzip backup in place, without exposing rows."""
import argparse,gzip,hashlib,json,os,re,stat
from pathlib import Path
from compare import digest

MAX_COMPRESSED=512*1024*1024
MAX_EXPANDED=2*1024*1024*1024
CHUNK=1024*1024

def stamp(st):
    return st.st_dev,st.st_ino,st.st_size,st.st_mtime_ns,st.st_ctime_ns

def open_private(path,limit):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        info=os.fstat(fd)
        if (not stat.S_ISREG(info.st_mode) or info.st_uid!=os.geteuid()
            or info.st_mode&0o077 or info.st_nlink!=1 or not 0<info.st_size<=limit):
            raise ValueError('PRIVATE_REGULAR_ARTIFACT_REQUIRED')
        return os.fdopen(fd,'rb')
    except BaseException:
        os.close(fd);raise

def inspect_stream(f):
    """Validate the exact already-open private artifact descriptor."""
    before=os.fstat(f.fileno())
    if (not stat.S_ISREG(before.st_mode) or before.st_uid!=os.geteuid()
        or before.st_mode&0o077 or before.st_nlink!=1
        or not 0<before.st_size<=MAX_COMPRESSED):
        raise ValueError('PRIVATE_REGULAR_ARTIFACT_REQUIRED')
    f.seek(0)
    h=hashlib.sha256()
    for chunk in iter(lambda:f.read(CHUNK),b''):h.update(chunk)
    f.seek(0);expanded=0
    with gzip.GzipFile(fileobj=f,mode='rb') as stream:
        for chunk in iter(lambda:stream.read(CHUNK),b''):
            expanded+=len(chunk)
            if expanded>MAX_EXPANDED:raise ValueError('EXPANSION_LIMIT_EXCEEDED')
    if expanded==0 or stamp(before)!=stamp(os.fstat(f.fileno())):
        raise ValueError('EMPTY_OR_CHANGED_ARTIFACT')
    f.seek(0)
    return {'artifact_sha256':h.hexdigest(),'compressed_bytes':before.st_size,
            'expanded_bytes':expanded,'gzip_stream_verified':True}

def inspect_artifact(path):
    with open_private(path,MAX_COMPRESSED) as f:
        return inspect_stream(f)

def read_receipt(path):
    with open_private(path,65536) as f:
        before=os.fstat(f.fileno());raw=f.read(65537)
        if len(raw)>65536 or stamp(before)!=stamp(os.fstat(f.fileno())):
            raise ValueError('RECEIPT_CHANGED')
    return json.loads(raw)

def review(receipt,artifact,company,environment):
    if (receipt.get('company')!=company or receipt.get('environment')!=environment
        or receipt.get('backup_sha256')!=artifact.get('artifact_sha256')
        or receipt.get('backup_size_bytes')!=artifact.get('compressed_bytes')
        or artifact.get('gzip_stream_verified') is not True):
        raise ValueError('HISTORICAL_RECEIPT_OR_ARTIFACT_MISMATCH')
    return {'contract':'mad4b.database.historical-backup-review.v1',
            'state':'HISTORICAL_ARTIFACT_INTEGRITY_OBSERVED',
            'company':company,'environment':environment,
            'receipt_sha256':digest(receipt),**artifact,
            'historical_capture_time_declared':receipt.get('created_utc'),
            'historical_source_counts_equal_declared':receipt.get('source_counts_pre_post_equal') is True,
            'historical_restore_success_declared':receipt.get('restore_import_success') is True,
            'current_target_identity_verified':False,'current_preimage_bound':False,
            'receipt_signature_verified':False,'restore_verified':False,
            'backup_contents_verified':False,'migration_eligible':False,
            'authorizing':False,'mutation_performed':False}

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--company',required=True);p.add_argument('--environment',required=True,choices=('staging','production'))
    p.add_argument('--artifact',required=True,type=Path);p.add_argument('--receipt',required=True,type=Path)
    a=p.parse_args()
    if a.artifact.parent.resolve()!=a.receipt.parent.resolve():
        raise ValueError('SAME_BACKUP_BUNDLE_REQUIRED')
    parent=a.artifact.parent
    info=parent.lstat()
    if not stat.S_ISDIR(info.st_mode) or info.st_uid!=os.geteuid() or info.st_mode&0o077:
        raise ValueError('PRIVATE_BACKUP_DIRECTORY_REQUIRED')
    print(json.dumps(review(read_receipt(a.receipt),inspect_artifact(a.artifact),a.company,a.environment),indent=2))
if __name__=='__main__':main()
