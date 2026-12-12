#!/usr/bin/env python3
"""Opt-in local Docker integration; no installed WordPress or site DB access."""
import hashlib, pathlib, select, subprocess, time, uuid
NAME='mad4b-pd-test-'+uuid.uuid4().hex[:12]
IMAGE='mariadb:11.8.9'
ROOT=pathlib.Path(__file__).resolve().parents[1]
SOURCE=(ROOT/'wp-content/plugins/mad4b-cache-lifecycle/includes/page-dependency-cache.php').read_text()
assert 'LOCK IN SHARE MODE' in SOURCE and 'source_stamp(self::$collectionRevision)' in SOURCE
cid=None;clients=[]
def docker(*args):
    return subprocess.run(['docker',*args],text=True,capture_output=True,check=True,timeout=20).stdout.strip()
def check(name,ok):
    assert ok,name
    print('PASS',name,flush=True)
class Client:
    def __init__(self):
        self.p=subprocess.Popen(['docker','exec','-i',cid,'mariadb','--protocol=socket','--skip-ssl','--batch','--raw','--skip-column-names','--unbuffered','--force','fixture'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=False)
        clients.append(self);self.buf=b'';self.marker=None
    def send(self,sql):
        self.marker=('END_'+uuid.uuid4().hex).encode();self.p.stdin.write((sql+'; SELECT '+"'"+self.marker.decode()+"';\n").encode());self.p.stdin.flush()
    def recv(self,timeout=5):
        end=time.monotonic()+timeout;rows=[]
        while True:
            while b'\n' in self.buf:
                line,self.buf=self.buf.split(b'\n',1)
                if line==self.marker:return rows
                rows.append(line.decode())
            left=end-time.monotonic()
            if left<=0 or not select.select([self.p.stdout],[],[],left)[0]:raise TimeoutError('isolated DB client deadline')
            import os
            chunk=os.read(self.p.stdout.fileno(),65536)
            if not chunk:raise RuntimeError('DB client ended: '+self.p.stderr.read().decode())
            self.buf+=chunk
    def sql(self,sql):self.send(sql);return self.recv()
def h(x):return hashlib.sha256(x.encode()).hexdigest()
try:
    cid=docker('run','-d','--rm','--name',NAME,'--network','none','--read-only','--tmpfs','/var/lib/mysql:rw,size=384m','--tmpfs','/run/mysqld:rw,size=16m','--tmpfs','/tmp:rw,size=64m','--memory','512m','--cpus','1','--pids-limit','128','-e','MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1',IMAGE,'--skip-networking','--innodb-buffer-pool-size=64M','--skip-log-bin')
    for i in range(45):
        # Ignore the temporary server used by docker-entrypoint during init.
        proc=subprocess.run(['docker','exec',cid,'cat','/proc/1/comm'],capture_output=True,timeout=5)
        if proc.returncode or proc.stdout.strip()!=b'mariadbd':
            time.sleep(0.5);continue
        p=subprocess.run(['docker','exec',cid,'mariadb','--protocol=socket','--skip-ssl','-NBe','SELECT 1'],capture_output=True,timeout=5)
        if p.returncode==0:
            p=subprocess.run(['docker','exec',cid,'mariadb','--protocol=socket','--skip-ssl','-NBe','CREATE DATABASE IF NOT EXISTS fixture'],capture_output=True,timeout=5)
            if p.returncode==0:break
        time.sleep(0.5)
    else:raise RuntimeError('isolated DB failed readiness')
    a=Client();b=Client()
    a.sql("CREATE TABLE options(option_name varchar(191) PRIMARY KEY,option_value longtext NOT NULL) ENGINE=InnoDB; CREATE TABLE pages(page_hash char(64) PRIMARY KEY,epoch bigint unsigned NOT NULL,coverage varchar(20) NOT NULL) ENGINE=InnoDB; CREATE TABLE edges(dep_hash char(64) NOT NULL,page_hash char(64) NOT NULL,dep_key varchar(190) NOT NULL,PRIMARY KEY(dep_hash,page_hash),KEY(page_hash)) ENGINE=InnoDB; INSERT INTO options VALUES ('mad4b_css_ai_epoch_v1','19'); INSERT INTO pages VALUES ('"+h('page')+"',1,'unknown'); INSERT INTO edges VALUES ('"+h('post:1')+"','"+h('page')+"','post:1')")
    read="SELECT option_name,option_value FROM options WHERE option_name IN ('mad4b_css_ai_epoch_v1','mad4b_page_dependency_guard_epoch_v1')"
    a.sql('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ; START TRANSACTION')
    check('initial source snapshot',a.sql(read)==['mad4b_css_ai_epoch_v1\t19'])
    a.sql('DELETE FROM edges');a.sql("INSERT INTO edges VALUES ('"+h('post:2')+"','"+h('page')+"','post:2')")
    b.sql("UPDATE options SET option_value='20' WHERE option_name='mad4b_css_ai_epoch_v1'")
    check('ordinary transaction read is stale',a.sql(read)==['mad4b_css_ai_epoch_v1\t19'])
    locked=a.sql(read+' LOCK IN SHARE MODE')
    # MariaDB can reject a changed record (1020) instead of returning the
    # current value. The PHP owner rejects either mismatch or last_error.
    import os
    err=os.read(a.p.stderr.fileno(),65536).decode() if select.select([a.p.stderr],[],[],0.5)[0] else ''
    check('locking read rejects stale source snapshot',locked==['mad4b_css_ai_epoch_v1\t20'] or (not locked and 'ERROR 1020' in err))
    print('CONCURRENT_READ', 'record_changed_1020' if err else 'current_value',flush=True)
    a.sql('ROLLBACK');check('rollback preserves old edges',b.sql('SELECT dep_key FROM edges')==['post:1'])
    a.sql('START TRANSACTION; DELETE FROM edges')
    keys=['post:'+str(i) for i in range(1,402)]+['source_revision:'+h('fixture-epoch-20')]
    for i in range(0,len(keys),64):
        chunk=keys[i:i+64];values=','.join("('%s','%s','%s')"%(h(k),h('page'),k) for k in chunk)
        a.sql('INSERT INTO edges VALUES '+values)
    check('matching locking read permits commit',a.sql(read+' LOCK IN SHARE MODE')==['mad4b_css_ai_epoch_v1\t20'])
    b.send("UPDATE options SET option_value='21' WHERE option_name='mad4b_css_ai_epoch_v1'")
    check('source writer waits for graph commit',not select.select([b.p.stdout],[],[],0.25)[0])
    a.sql('COMMIT');b.recv();check('401 dependencies and stamp committed atomically',b.sql('SELECT COUNT(*),SUM(dep_key LIKE \'source_revision:%\') FROM edges')==['402\t1'])
    check('writer advances epoch after commit',b.sql(read)==['mad4b_css_ai_epoch_v1\t21'])
    # Query timing only, not HTTP TTFB: exact indexed option-read shape.
    a.sql('SET profiling=1; SET profiling_history_size=100')
    for _ in range(30):a.sql(read)
    times=[float(x.split('\t')[1])*1000 for x in a.sql('SHOW PROFILES') if x.split('\t')[-1].startswith('SELECT option_name')]
    times.sort();assert len(times)==30
    print('OPTION_READ_DB_MS median=%.3f p95=%.3f n=%d'%(times[len(times)//2],times[28],len(times)),flush=True)
finally:
    for c in clients:
        c.p.terminate()
        try:c.p.wait(timeout=3)
        except subprocess.TimeoutExpired:c.p.kill();c.p.wait()
    if cid:subprocess.run(['docker','stop','-t','2',cid],capture_output=True,timeout=10)
