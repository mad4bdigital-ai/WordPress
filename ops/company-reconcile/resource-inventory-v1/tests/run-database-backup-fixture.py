#!/usr/bin/env python3
"""Run only the fixed synthetic backup/restore lab in disposable containers."""
import hashlib,json,os,re,subprocess,sys,tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_restore_scope_review import review_fixture

DOCKER='/usr/bin/docker'
LAB=Path(__file__).with_name('database-independent-restore-lab.sh')
IMAGE='mariadb:11.8.9'
CID=re.compile(r'[a-f0-9]{64}')

def run_fixture(directory):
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
    artifact=directory/'fixture.sql.gz'
    with artifact.open('xb') as out,(directory/'capture.log').open('xb') as err:
        source=invoke('capture',None,out,err)
    with artifact.open('rb') as inp,(directory/'restore.log').open('xb') as out,(directory/'restore-error.log').open('xb') as err:
        restored=invoke('restore',inp,out,err)
    result=review_fixture((directory/'capture.log').read_bytes(),(directory/'restore.log').read_bytes(),
                          source,restored,artifact)
    result.update({'lab_source_sha256':hashlib.sha256(script).hexdigest(),
                   'image_id':image,'capture_container_id':source,'restore_container_id':restored,
                   'live_provider_enrolled':False,'execution_authorized':False})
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
