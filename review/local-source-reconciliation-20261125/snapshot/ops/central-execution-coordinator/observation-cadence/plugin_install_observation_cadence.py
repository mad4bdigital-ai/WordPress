#!/usr/bin/env python3
"""Reduce repeated negative observations; never cache a signing capability.
The existing heartbeat retains all original admission and signing checks.
"""
import hashlib,json,os,re,stat,subprocess,tempfile,time
from pathlib import Path
BASE=Path('/opt/mad4b-company-transport/native-313-independent/plugin-install-v1')
HEARTBEAT=BASE/'capability-heartbeat.py'
PLAN=BASE/'plugin-install-plan.json'
REGISTRY=BASE.parent.parent/'native-operator-v1/target-runtime-bindings.v1.json'
ROOT=Path('/opt/wayfa-rebuild-20261102/site-copy')
MAIN=ROOT/'wp-content/plugins/mad4b-experience/mad4b-experience.php'
CACHE=Path('/var/lib/mad4b-plugin-install-observation/negative.json')
TTL=900

def file_digest(p,maxsize=1048576):
    st=p.lstat()
    if p.is_symlink() or not stat.S_ISREG(st.st_mode) or st.st_size>maxsize:raise ValueError('UNSTABLE_FILE')
    return hashlib.sha256(p.read_bytes()).hexdigest()

def fingerprint():
    # Scope is intentionally limited to the currently observed exact plan.
    # Unknown or changed bindings always invoke the original check.
    plan=json.loads(PLAN.read_text())
    if (plan.get('company'),plan.get('environment'),plan.get('canonical_origin'),plan.get('slug'))!=('wayfatours','production','https://wayfatours.com','mad4b-experience'):raise ValueError('OTHER_SCOPE')
    if ROOT.is_symlink() or MAIN.parent.is_symlink() or MAIN.is_symlink():raise ValueError('UNSTABLE_MOUNT')
    r=subprocess.run(['/usr/bin/docker','inspect','php-guxhp9y6vgh7oouuw8plxrlr','--format','{{json .}}'],capture_output=True,text=True,timeout=5,check=True)
    d=json.loads(r.stdout);mounts=[m for m in d['Mounts'] if m['Destination']=='/var/www/html' and m['Type']=='bind']
    if len(mounts)!=1 or mounts[0]['Source']!=str(ROOT) or not d['State']['Running']:raise ValueError('MOUNT_CHANGED')
    return [d['Id'],d['State']['StartedAt'],file_digest(PLAN),file_digest(REGISTRY),file_digest(HEARTBEAT),file_digest(BASE/'native_plugin_install_runtime.py'),file_digest(MAIN),MAIN.parent.stat().st_mtime_ns]

def superseded(row):
    return (isinstance(row,dict) and row.get('state')=='INSTALLED_NEWER_PLAN_SUPERSEDED_UNCERTIFIED'
        and row.get('existing_plugin_certified_by_this_check') is False and row.get('capability_signature_issued') is False
        and row.get('job_created') is False and row.get('new_grants')==0 and row.get('original_313_certified') is False and row.get('production_mutated') is False)

def usable(old,fp,now):
    return (fp is not None and isinstance(old,dict) and old.get('contract')=='mad4b.plugin-install.negative-observation.v1'
        and old.get('fingerprint')==fp and type(old.get('epoch')) is int and 0<=now-old['epoch']<TTL and superseded(old.get('result')))

def read_cache():
    try:
        fd=os.open(CACHE,os.O_RDONLY|os.O_NOFOLLOW)
        with os.fdopen(fd,'r') as f:
            s=os.fstat(f.fileno())
            if s.st_uid!=0 or s.st_mode&0o077 or not stat.S_ISREG(s.st_mode) or s.st_size>32768:return {}
            return json.load(f)
    except (OSError,ValueError):return {}

def save(obj):
    CACHE.parent.mkdir(mode=0o700,exist_ok=True)
    st=CACHE.parent.lstat()
    if st.st_uid!=0 or st.st_mode&0o077 or not stat.S_ISDIR(st.st_mode):raise ValueError('CACHE_DIR_UNTRUSTED')
    fd,tmp=tempfile.mkstemp(dir=CACHE.parent)
    try:
        with os.fdopen(fd,'w') as f:json.dump(obj,f);f.flush();os.fsync(f.fileno())
        os.replace(tmp,CACHE)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

def get_fp():
    try:return fingerprint()
    except (OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError):return None

def main():
    now=int(time.time());fp=get_fp();old=read_cache()
    if usable(old,fp,now):
        print(json.dumps({'state':'UNCHANGED_SUPERSEDED_NEGATIVE_OBSERVATION','wordpress_bootstrap_skipped':True,'cached_age_seconds':now-old['epoch'],'capability_signature_issued':False,'original_313_certified':False,'new_grants':0}));return 0
    # No result other than a successful negative observation is retained.
    try:CACHE.unlink()
    except FileNotFoundError:pass
    r=subprocess.run(['/usr/bin/python3','-B',str(HEARTBEAT)],capture_output=True,text=True,timeout=140)
    print(r.stdout,end='');print(r.stderr,end='',file=__import__('sys').stderr)
    if r.returncode==0 and fp is not None and get_fp()==fp:
        try:row=json.loads(r.stdout.strip().splitlines()[-1])
        except (ValueError,IndexError):row={}
        if superseded(row):save({'contract':'mad4b.plugin-install.negative-observation.v1','epoch':int(time.time()),'fingerprint':fp,'result':row})
    return r.returncode
if __name__=='__main__':raise SystemExit(main())
