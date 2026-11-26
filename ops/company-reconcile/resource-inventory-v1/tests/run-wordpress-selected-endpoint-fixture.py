#!/usr/bin/env python3
"""Disposable network-isolated MariaDB fixture, no company input."""
import json,os,re,subprocess,sys,tempfile,time
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_wordpress_endpoint import verify_selected_endpoint

DOCKER='/usr/bin/docker'
IMAGE='mariadb:11.8.9'
QUERY="SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256);"
def run():
    image=subprocess.check_output([DOCKER,'image','inspect',IMAGE,'--format','{{.Id}}'],text=True,timeout=10).strip()
    if not re.fullmatch(r'sha256:[a-f0-9]{64}',image):raise ValueError('LOCAL_FIXTURE_IMAGE_REQUIRED')
    with tempfile.TemporaryDirectory(prefix='mad4b-db-endpoint-') as tmp:
        cidfile=Path(tmp)/'container.cid'
        try:
            subprocess.run([DOCKER,'run','-d','--rm','--pull=never','--network','none',
                            '--cpus','1','--memory','768m','--tmpfs','/var/lib/mysql:rw,size=384m',
                            '--cidfile',str(cidfile),'-e','MARIADB_ROOT_PASSWORD=fixture-only',
                            '-e','MARIADB_DATABASE=fixture_default',image],check=True,
                           stdout=subprocess.DEVNULL,timeout=20)
            cid=cidfile.read_text().strip()
            if not re.fullmatch(r'[a-f0-9]{64}',cid):raise ValueError('INVALID_FIXTURE_CONTAINER')
            def query(sql,db='fixture_default'):
                return subprocess.run([DOCKER,'exec',cid,'/bin/sh','-c',
                    'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb --no-defaults -uroot --batch --skip-column-names --database="$1" -e "$2"',
                    'fixture-query',db,sql],capture_output=True,timeout=5,check=False)
            deadline=time.monotonic()+35
            while time.monotonic()<deadline:
                ready=query('SELECT 1;')
                if ready.returncode==0:break
                time.sleep(0.5)
            else:raise RuntimeError('FIXTURE_DATABASE_NOT_READY')
            q=query('CREATE DATABASE fixture_selected;')
            if q.returncode:raise RuntimeError('FIXTURE_SCHEMA_CREATE_FAILED')
            default=query(QUERY).stdout.decode().strip()
            selected=query(QUERY,'fixture_selected').stdout.decode().strip()
            if not re.fullmatch(r'[a-f0-9]{64}',default) or not re.fullmatch(r'[a-f0-9]{64}',selected) or default==selected:
                raise ValueError('FIXTURE_ENDPOINTS_NOT_DISTINCT')
            target={'database_container_id':cid}
            for endpoint in (default,selected):
                result=verify_selected_endpoint(target,{'endpoint_sha256':endpoint})
                if not result['native_schema_selection_verified']:raise ValueError('FIXTURE_SELECTION_FAILED')
            try:verify_selected_endpoint(target,{'endpoint_sha256':'0'*64})
            except ValueError:pass
            else:raise ValueError('UNKNOWN_ENDPOINT_FALLBACK')
            return {'state':'PASS','default_schema_selected':True,'nondefault_schema_selected':True,
                    'unknown_endpoint_rejected':True,'synthetic_only':True,'live_mutation':False}
        finally:
            if cidfile.exists():
                cid=cidfile.read_text().strip()
                if not re.fullmatch(r'[a-f0-9]{64}',cid):raise ValueError('INVALID_FIXTURE_CLEANUP_ID')
                ids=subprocess.check_output([DOCKER,'container','ls','-aq','--no-trunc','--filter','id='+cid],
                                            text=True,timeout=10).splitlines()
                if ids==[cid]:subprocess.run([DOCKER,'rm','-f',cid],check=True,stdout=subprocess.DEVNULL,timeout=10)
                elif ids:raise ValueError('FIXTURE_CLEANUP_ID_MISMATCH')
if __name__=='__main__':
    if len(sys.argv)!=1:raise SystemExit('No arguments accepted')
    print(json.dumps(run(),sort_keys=True))
