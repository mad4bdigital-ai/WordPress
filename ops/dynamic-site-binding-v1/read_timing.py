"""Adaptive read-only stage budget. No operation-wide deadline or write retries."""
import fcntl, hashlib, json, math, os, stat, subprocess, tempfile, time
from pathlib import Path

class ReadTiming:
    def __init__(self,root):
        self.root=Path(root)
        self.path=self.root/'read-timing.json'
    def check_root(self):
        st=self.root.lstat()
        if self.root.resolve()!=self.root or not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
            raise ValueError('READ_TIMING_STORE_UNTRUSTED')
    def read(self):
        self.check_root()
        if not self.path.exists():return {}
        st=self.path.lstat()
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or stat.S_IMODE(st.st_mode)!=0o600 or st.st_size>200000:
            raise ValueError('READ_TIMING_STORE_UNTRUSTED')
        d=json.loads(self.path.read_text())
        if type(d) is not dict:raise ValueError('READ_TIMING_STORE_INVALID')
        return d
    def update(self,key,record):
        self.check_root()
        fd=os.open(self.root/'.read-timing.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
        try:
            fcntl.flock(fd,fcntl.LOCK_EX)
            rows=self.read()
            rows[key]=record
            # Bound telemetry storage, not operation runtime.
            if len(rows)>128:
                rows=dict(sorted(rows.items(),key=lambda kv:kv[1]['updated_epoch'])[-128:])
            fd2,tmp=tempfile.mkstemp(prefix='.read-timing-',dir=self.root)
            try:
                with os.fdopen(fd2,'w') as f:
                    json.dump(rows,f,sort_keys=True);f.flush();os.fsync(f.fileno())
                os.replace(tmp,self.path)
            finally:
                if os.path.exists(tmp):os.unlink(tmp)
        finally:os.close(fd)
    def run(self,stage,initial,callback,success=lambda value:True):
        key=hashlib.sha256(stage.encode()).hexdigest()
        row=self.read().get(key,{})
        prior=row.get('next_seconds',initial)
        if type(prior) not in (int,float) or not math.isfinite(prior) or prior<=0:
            raise ValueError('READ_TIMING_BUDGET_INVALID')
        timeout=max(initial,prior)
        started=time.monotonic()
        try:
            value=callback(timeout)
        except (subprocess.TimeoutExpired,TimeoutError):
            elapsed=time.monotonic()-started
            self.update(key,{'stage':stage,'state':'READ_TIMEOUT','elapsed_seconds':round(elapsed,3),
                'next_seconds':max(timeout*2,elapsed*4+5),'updated_epoch':int(time.time())})
            raise
        elapsed=time.monotonic()-started
        if success(value):
            self.update(key,{'stage':stage,'state':'READ_COMPLETED','elapsed_seconds':round(elapsed,3),
                'next_seconds':max(initial,elapsed*4+5),'updated_epoch':int(time.time())})
        return value
