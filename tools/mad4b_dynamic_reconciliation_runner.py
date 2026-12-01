#!/usr/bin/env python3
"""Run inventory + validation on an explicitly chosen WP-CLI runtime; never mutates WP."""
import argparse,fcntl,json,os,pathlib,subprocess,sys,tempfile,time
HERE=pathlib.Path(__file__).resolve().parent
ROOT=pathlib.Path(os.environ.get('MAD4B_RECONCILIATION_RUN_ROOT',str(HERE.parent/'artifacts'/'dynamic-reconciliation-runs')))

def execute(cmd,output=None,timeout=900):
    with open(output,'w') if output else open(os.devnull,'w') as out:
        return subprocess.run(cmd,stdout=out,stderr=subprocess.PIPE,text=True,timeout=timeout,check=False)

def main():
    p=argparse.ArgumentParser()
    p.add_argument('--wp-command',nargs='+',help='Executable and fixed WP-CLI args')
    p.add_argument('--docker-container',help='Docker container with wp in PATH')
    p.add_argument('--timeout',type=int,default=900)
    p.add_argument('--label',required=True)
    a=p.parse_args()
    if a.timeout<1: p.error('timeout must be positive')
    if bool(a.wp_command)==bool(a.docker_container):p.error('choose exactly one of --wp-command and --docker-container')
    label=''.join(c if c.isalnum() or c in '-_' else '_' for c in a.label)
    if not label.strip('_'):p.error('invalid label')
    directory=ROOT/'runs'/label
    directory.mkdir(mode=0o700,parents=True,exist_ok=True)
    with open(directory/'.lock','w') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:raise SystemExit('another run is active for this label')
        stamp=time.strftime('%Y%m%dT%H%M%SZ',time.gmtime())
        run=pathlib.Path(tempfile.mkdtemp(prefix=stamp+'-',dir=directory))
        inventory=run/'inventory.jsonl'
        script=str(HERE/'mad4b_dynamic_reconciliation_inventory.php')
        if a.docker_container:
            copied=subprocess.run(['docker','cp',script,a.docker_container+':/tmp/mad4b-dynamic-inventory.php'],capture_output=True,text=True)
            if copied.returncode:raise SystemExit('docker copy failed: '+copied.stderr)
            cmd=['docker','exec',a.docker_container,'wp','eval-file','/tmp/mad4b-dynamic-inventory.php','--allow-root']
        else:
            cmd=a.wp_command+['eval-file',script,'--allow-root']
        # Custom WP command requires the script to be accessible in that runtime.
        result=execute(cmd,inventory,a.timeout)
        (run/'inventory.stderr').write_text(result.stderr)
        if result.returncode:
            (run/'status.json').write_text(json.dumps({'complete':False,'exit_code':result.returncode,'stage':'inventory'}))
            print(run);return 2
        with open(run/'report.json','w') as out:
            proc=subprocess.run([sys.executable,str(HERE/'mad4b_dynamic_reconciliation.py'),str(inventory)],stdout=out,stderr=subprocess.PIPE,text=True)
        if proc.returncode:
            (run/'status.json').write_text(json.dumps({'complete':False,'stage':'analyze','error':proc.stderr}))
            print(run);return 3
        report=json.loads((run/'report.json').read_text())
        (run/'status.json').write_text(json.dumps({'complete':report['inventory_complete'],'counts':report['inventory_counts'],'findings':len(report['findings'])},indent=2))
        print(run)
        return 0 if report['inventory_complete'] else 4
if __name__=='__main__':sys.exit(main())
