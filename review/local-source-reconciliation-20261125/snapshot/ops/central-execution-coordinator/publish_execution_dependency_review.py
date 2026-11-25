#!/usr/bin/env python3
"""Bounded publication of advisory dependency state; never dispatches work."""
import argparse,json,os,stat,tempfile,time
from pathlib import Path
from execution_dependency_review import run
OUT=Path('/var/lib/mad4b-optional-wpcli-scheduler/dependency-review.json')

def publish(now,runner=run):
    st=OUT.parent.lstat()
    if not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077:raise ValueError('UNTRUSTED_STATE_DIRECTORY')
    old={}
    if OUT.exists():
        with os.fdopen(os.open(OUT,os.O_RDONLY|os.O_NOFOLLOW),'r') as f:
            st=os.fstat(f.fileno())
            if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077 or st.st_size>1024*1024:raise ValueError('UNTRUSTED_STATE_FILE')
            old=json.load(f)
        if 0<=now-old.get('observed_epoch',0)<180:return {'state':'CADENCE_NOT_DUE','dispatch_attempted':False}
    result=runner();result['observed_epoch']=now;result['dependency_changed']=result['dependency_fingerprint']!=old.get('dependency_fingerprint')
    fd,tmp=tempfile.mkstemp(dir=OUT.parent,prefix='.dependency-review-')
    try:
        with os.fdopen(fd,'w') as f:json.dump(result,f,sort_keys=True);f.write('\n');f.flush();os.fsync(f.fileno())
        os.replace(tmp,OUT)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
    return {'state':'DEPENDENCY_REVIEW_PUBLISHED','dependency_changed':result['dependency_changed'],'node_count':len(result['nodes']),'fingerprint':result['dependency_fingerprint'],'dispatch_attempted':False,'new_wpcli_processes':0}
def run_from_cycle():
    from optional_wpcli_scheduler import last_cycle
    return run(last_cycle())
if __name__=='__main__':print(json.dumps(publish(int(time.time()),run_from_cycle),sort_keys=True))
