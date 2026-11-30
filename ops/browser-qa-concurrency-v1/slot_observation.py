"""Observe the original shared browser lock without acquiring it."""
import os,re,stat,time
from pathlib import Path
LOCK='/run/lock/mad4b-native-lazy-browser-global.lock'

def classify(raw,identity):
    if not isinstance(raw,str) or len(raw)>2097152:raise ValueError('LOCK_TABLE_LIMIT')
    if not isinstance(identity,tuple) or len(identity)!=3 or any(type(x) is not int or x<0 for x in identity):raise ValueError('LOCK_IDENTITY')
    held=waiting=0
    for line in raw.splitlines():
        fields=line.split()
        if len(fields)<8:raise ValueError('LOCK_TABLE_SHAPE')
        queued=fields[1]=='->'
        if queued:fields.pop(1)
        if len(fields)!=8 or not re.fullmatch(r'[0-9a-fA-F]+:[0-9a-fA-F]+:[0-9]+',fields[5]):raise ValueError('LOCK_TABLE_ROW')
        major,minor,inode=fields[5].split(':')
        if (int(major,16),int(minor,16),int(inode))!=identity:continue
        if fields[1]!='FLOCK':continue
        if queued:waiting+=1
        else:held+=1
    return {'state':'LOCK_HELD_OBSERVED' if held else 'NO_FLOCK_HOLDER_OBSERVED',
            'holder_count':held,'waiting_count':waiting,'slot_busy':bool(held)}

def identity():
    p=Path(LOCK)
    if any(x.is_symlink() for x in (p,*p.parents) if x!=Path('/run/lock')):raise ValueError('LOCK_PATH')
    s=p.stat()
    if not stat.S_ISREG(s.st_mode) or s.st_uid!=0 or s.st_gid!=0 or s.st_mode&0o022:raise ValueError('LOCK_FILE_SCOPE')
    return os.major(s.st_dev),os.minor(s.st_dev),s.st_ino

def observe():
    now=int(time.time())
    try:
        before=identity()
        with open('/proc/locks','r',encoding='ascii') as f:raw=f.read(2097153)
        after=identity()
        if before!=after:raise ValueError('LOCK_IDENTITY_DRIFT')
        result=classify(raw,before)
    except (OSError,ValueError):
        result={'state':'LOCK_STATE_UNOBSERVED','holder_count':None,'waiting_count':None,'slot_busy':None}
    result.update(contract='mad4b.browser-slot-kernel-observation.v1',observed_at=now,
        scope='local kernel FLOCK snapshot; not a reservation or guarantee of availability',
        lock_acquired=False,authorizing=False,execution_performed=False)
    return result
