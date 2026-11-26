#!/usr/bin/env python3
"""Run only the fixed synthetic backup/restore lab in disposable containers."""
import hashlib,json,os,re,subprocess,sys,tempfile,time
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_restore_scope_review import review_fixture
from database_backup_execution import ARTIFACT,capture,restore

DOCKER='/usr/bin/docker'
LAB=Path(__file__).with_name('database-independent-restore-lab.sh')
IMAGE='mariadb:11.8.9'
CID=re.compile(r'[a-f0-9]{64}')

def run_fixture(directory,*,timed=False):
    script=LAB.read_bytes()
    image=subprocess.check_output([DOCKER,'image','inspect',IMAGE,'--format','{{.Id}}'],timeout=10,text=True).strip()
    if not re.fullmatch(r'sha256:[a-f0-9]{64}',image):
        raise ValueError('LOCAL_FIXTURE_IMAGE_REQUIRED')
    def invoke(phase,stdin,stdout,stderr):
        cidfile=directory/(phase+'.cid')
        args=[DOCKER,'run','--rm','--pull=never','--network','none','--cpus','1',
              '--memory','768m','--tmpfs','/var/lib/mysql:rw,size=384m',
              '--cidfile',str(cidfile),'--entrypoint','/bin/bash','-i',image]
        args+=['-s','capture','per-table'] if phase=='capture' else ['-c',script.decode(),'lab','restore','per-table']
        if timed and phase=='capture':args+=['timed']
        try:
            source_args={"input":script} if phase=="capture" else {"stdin":stdin}
            subprocess.run(args,**source_args,stdout=stdout,stderr=stderr,timeout=40,check=True)
        finally:
            # --rm handles normal exits. On timeout only remove the container
            # created by this invocation, never a caller-provided container.
            if cidfile.exists():
                cid=cidfile.read_text().strip()
                if not CID.fullmatch(cid):raise ValueError('FIXTURE_CONTAINER_ID_INVALID')
                result=subprocess.run([DOCKER,'container','ls','-aq','--no-trunc','--filter','id='+cid],
                                      capture_output=True,text=True,timeout=10,check=True)
                ids=result.stdout.splitlines()
                if ids==[cid]:
                    subprocess.run([DOCKER,'rm','-f',cid],stdout=subprocess.DEVNULL,
                                   stderr=subprocess.PIPE,timeout=10,check=True)
                elif ids:raise ValueError('FIXTURE_CLEANUP_ID_MISMATCH')
        return cidfile.read_text().strip()
    artifact=directory/ARTIFACT
    def capture_adapter(out):
        with (directory/'capture.log').open('xb') as err:
            return invoke('capture',None,out,err)
    def restore_adapter(inp):
        with (directory/'restore.log').open('xb') as out,(directory/'restore-error.log').open('xb') as err:
            return invoke('restore',inp,out,err)
    started=time.monotonic()
    source,verified_artifact=capture(directory,capture_adapter)
    captured=time.monotonic()
    restored=restore(directory,verified_artifact,restore_adapter)
    finished=time.monotonic()
    capture_log=(directory/'capture.log').read_bytes()
    if timed:
        from database_fixture_fence_timing import split_timing
        capture_log,timing=split_timing(capture_log,captured-started)
        with (directory/'fence-timing.json').open('x') as f:
            json.dump({'events':timing,'capture_runtime_seconds':captured-started,
                       'restore_runtime_seconds':finished-captured},f,sort_keys=True)
    result=review_fixture(capture_log,(directory/'restore.log').read_bytes(),
                          source,restored,artifact)
    result.update({'lab_source_sha256':hashlib.sha256(script).hexdigest(),
                   'image_id':image,'capture_container_id':source,'restore_container_id':restored,
                   'artifact_verified_before_restore':True,'live_provider_enrolled':False,'execution_authorized':False})
    with (directory/'result.json').open('x') as f:
        json.dump(result,f,indent=2);f.flush();os.fsync(f.fileno())
    return result

def main():
    if len(sys.argv)!=1:raise SystemExit('No caller-controlled arguments accepted')
    os.umask(0o077)
    directory=Path(tempfile.mkdtemp(prefix='mad4b-backup-fixture-',dir='/var/tmp'))
    print('FIXTURE_REPORT='+str(directory),flush=True)
    print(json.dumps(run_fixture(directory),sort_keys=True))
if __name__=='__main__':main()
