#!/usr/bin/env python3
"""Prepare private Chromium inputs from a stable, registered remote source.

Diagnostic only. Never emits an issuer-compatible source report, runs a
publication step, or represents a cached HTML observation as fresh origin.
"""
import argparse
import fcntl
import importlib.util
import json
import os
import stat
import subprocess
import tempfile
import time
import re
from pathlib import Path

HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('remote_source',HERE/'renderer-remote-source.py')
remote=importlib.util.module_from_spec(spec);spec.loader.exec_module(remote)
ordered=remote.ordered

def prepare(result,html,files,directory):
    directory=Path(directory)
    st=directory.stat()
    if (directory.resolve()!=directory or not directory.is_dir() or st.st_uid!=os.getuid()
            or stat.S_IMODE(st.st_mode)!=0o700 or any(directory.iterdir())):
        raise ValueError('PRIVATE_EMPTY_JOB_REQUIRED')
    if (result.get('contract')!='mad4b.renderer.remote-source-observation.v1'
            or result.get('source_bytes_stable') is not True
            or result.get('catalog_stable') is not True
            or result.get('rendered_object_verified') is not True
            or result.get('publication_authorized') is not False
            or result.get('mutation_performed') is not False):
        raise ValueError('REMOTE_OBSERVATION_NOT_BOUND')
    manifest=result['manifest']
    reconstructed=ordered.inspect_from_reader(html,manifest['host'],files.__getitem__)
    if reconstructed!=manifest or set(files)!={x['path'] for x in manifest['files']}:
        raise ValueError('REMOTE_SNAPSHOT_MANIFEST_DRIFT')
    compiled=ordered.compile_from_reader(manifest,files.__getitem__)
    report={'contract':'mad4b.renderer.remote-browser-input.v1',
            'scope':result['scope'],'origin':result['origin'],'site_uuid':result['site_uuid'],
            'route':result['route'],'source_html_sha256':ordered.sha(html.encode()),
            'manifest_sha256':manifest['manifest_sha256'],'compiled_sha256':compiled['compiled_sha256'],
            'css_files':len(manifest['files']),'cascade_slots':len(compiled['chunks']),
            'origin_freshness_verified':False,'browser_performance_certified':False,
            'publication_authorized':False,'mutation_performed':False}
    payloads={'source.html':html.encode(),
              'css-dependencies.json':ordered.canonical(manifest)+b'\n',
              'compiled-chunks.json':ordered.canonical({'contract':ordered.CONTRACT,
                'manifest_sha256':manifest['manifest_sha256'],
                'chunks':[{k:v for k,v in c.items() if k!='css'} for c in compiled['chunks']]})+b'\n'}
    for chunk in compiled['chunks']:payloads[chunk['sha256']+'.css']=chunk['css']
    payloads['remote-browser-input.json']=ordered.canonical(report)+b'\n'
    for name,blob in payloads.items():
        fd=os.open(directory/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
        with os.fdopen(fd,'wb') as f:f.write(blob)
    return report

STEPS=[
    ('capture-ordered-critical.js',390,'ordered-critical-candidate.json'),
    ('verify-ordered-css.js',260,'browser-parity.json'),
    ('verify-native-ordered-critical.js',880,'ordered-native-critical-qa.json'),
]

def artifact_row(directory,report,script,artifact,exit_code):
    row={'script':script,'exit_code':exit_code}
    p=directory/artifact
    if p.is_file() and not p.is_symlink() and p.stat().st_size<=2_000_000:
        raw=p.read_bytes();data=json.loads(raw)
        row.update(artifact_sha256=ordered.sha(raw),artifact_pass=data.get('pass'),
                   manifest_match=data.get('manifest_sha256')==report['manifest_sha256'])
        widths=[320,390,414,767,768]
        if script=='capture-ordered-critical.js':
            valid=(data.get('contract')=='mad4b.public-css.ordered-critical-candidate.v1'
                   and data.get('observation_count')==5 and data.get('viewports')==widths
                   and data.get('public_route_certificate_issued') is False)
            # The candidate's content-addressed chunks are consumed by later
            # stages. Revalidate each actual byte, not just the JSON receipt.
            slots=data.get('critical_slots',[])
            valid=valid and isinstance(slots,list) and bool(slots)
            for slot in slots:
                n=slot.get('critical_bytes');digest=slot.get('critical_sha256')
                if type(n) is not int or n<0 or n>1048576 or not isinstance(digest,str) or not re.fullmatch('[a-f0-9]{64}',digest):
                    valid=False;break
                if n:
                    f=directory/(digest+'.css')
                    if slot.get('critical_file')!=f.name or f.is_symlink() or not f.is_file() or f.stat().st_size!=n or ordered.sha(f.read_bytes())!=digest:
                        valid=False;break
                elif digest!=ordered.sha(b'') or slot.get('critical_file') is not None:
                    valid=False;break
        elif script=='verify-ordered-css.js':
            valid=(data.get('contract')=='mad4b.ordered-css.browser-parity.qa.v1'
                   and data.get('widths')==widths and data.get('pass') is True
                   and data.get('css_certificate_issued') is False)
        else:
            candidate=directory/'ordered-critical-candidate.json'
            valid=(data.get('contract')=='mad4b.public-css.ordered-critical-real-origin-qa.v1'
                   and [x.get('width') for x in data.get('viewport_results',[])]==widths
                   and data.get('pass') is True and data.get('smoke_only') is False
                   and data.get('public_certificate_issued') is False
                   and candidate.is_file() and not candidate.is_symlink()
                   and data.get('critical_candidate_sha256')==ordered.sha(candidate.read_bytes())
                   and data.get('performance_policy_sha256')==ordered.sha((HERE/'tools/performance-policy.json').read_bytes()))
        row['artifact_contract_valid']=bool(valid and
            data.get('host')==report['origin'].removeprefix('https://') and
            data.get('path',data.get('pathname'))==report['route']['path'])
    return row

def checkpoint_identity(report):
    source={k:report[k] for k in
        ('scope','origin','site_uuid','route','source_html_sha256','manifest_sha256','compiled_sha256')}
    source['qa_tool_sha256']={name:ordered.sha((HERE/'tools'/name).read_bytes()) for name in
        ('capture-ordered-critical.js','verify-ordered-css.js','verify-native-ordered-critical.js',
         'assemble.js','lcp-observation-window.js','performance-policy.js','performance-policy.json')}
    source['checkpoint_contract']='mad4b.renderer.remote-diagnostic-checkpoint.v1'
    return ordered.sha(ordered.canonical(source))

def checkpoint_read(directory,report):
    p=directory/'qa-checkpoint.json'
    if not p.exists():return []
    if p.is_symlink() or not p.is_file() or p.stat().st_uid!=os.getuid() or p.stat().st_mode&0o077 or p.stat().st_size>65536:
        raise ValueError('UNTRUSTED_QA_CHECKPOINT')
    doc=json.loads(p.read_text())
    if (doc.get('identity')!=checkpoint_identity(report)
        or type(doc.get('created')) is not int or not 0<=time.time()-doc['created']<=21600
        or not isinstance(doc.get('stages'),list) or len(doc['stages'])>len(STEPS)):
        raise ValueError('QA_CHECKPOINT_EXPIRED_OR_CHANGED')
    for row,(script,_,artifact) in zip(doc['stages'],STEPS):
        if row!=artifact_row(directory,report,script,artifact,0) or not row.get('artifact_contract_valid') or not row.get('manifest_match'):
            raise ValueError('QA_CHECKPOINT_ARTIFACT_DRIFT')
    return doc['stages']

def checkpoint_write(directory,report,stages):
    p=directory/'qa-checkpoint.json'
    created=json.loads(p.read_text())['created'] if p.exists() else int(time.time())
    with tempfile.NamedTemporaryFile(dir=directory,delete=False) as f:
        name=f.name
        f.write(ordered.canonical({'identity':checkpoint_identity(report),'created':created,'stages':stages}))
        f.flush();os.fsync(f.fileno())
    os.replace(name,p)


def chromium_diagnostics(directory,report,*,resume=False,max_stages=3):
    """Preserve only validated diagnostic stages across resource deferrals."""
    result={'chromium_executed':False,'browser_performance_certified':False,'stages':[]}
    with open('/run/lock/mad4b-native-lazy-browser-global.lock','a+') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            return dict(result,qa_state='deferred_browser_busy')
        completed=checkpoint_read(directory,report) if resume else []
        result['stages']=list(completed)
        executed=0
        for script,limit,artifact in STEPS[len(completed):]:
            if executed>=max_stages:return dict(result,qa_state='checkpoint_ready')
            guard=subprocess.run(['python3',str(HERE/'public-route-cpu-guard.py')],
                capture_output=True,text=True,timeout=6)
            if guard.returncode:
                return dict(result,qa_state='deferred_resource_budget',reason=guard.stdout.strip()[:180])
            p=directory/artifact
            if p.exists() or p.is_symlink():p.unlink()
            args=['docker','run','--rm','--pull','never','--user','0:0','--cap-drop','ALL',
                  '--security-opt=no-new-privileges','--pids-limit=250',
                  '--memory=1024m','--cpus=1.3',
                  '-v',str(HERE/'tools')+':/tools:ro','-v',str(directory)+':/out',
                  '-e','NODE_PATH=/usr/src/app/node_modules',
                  '-e','MAD4B_WIDTHS=320,390,414,767,768',
                  '-e','MAD4B_SOURCE_SITE='+report['origin'],
                  '-e','MAD4B_PUBLIC_CSS_ROUTE='+report['route']['path'],
                  'mad4b-firecrawl-playwright:20261107-lifecycle-v3','node','/tools/'+script]
            result['chromium_executed']=True
            try:
                proc=subprocess.run(args,capture_output=True,text=True,timeout=limit)
            except subprocess.TimeoutExpired:
                return dict(result,qa_state='hold_browser_timeout',stage=script)
            row=artifact_row(directory,report,script,artifact,proc.returncode)
            if proc.returncode or not row.get('manifest_match') or not row.get('artifact_contract_valid'):
                return dict(result,qa_state='hold_browser_stage',stage=script,failed_stage=row)
            result['stages'].append(row);executed+=1
            if resume:checkpoint_write(directory,report,result['stages'])
    return dict(result,qa_state='diagnostic_stages_completed_not_certified')


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--scope',required=True);p.add_argument('--path',required=True)
    p.add_argument('--qa',action='store_true',help='Run guarded diagnostic Chromium stages; never publish')
    p.add_argument('--max-stages',type=int,choices=(1,2,3),default=1)
    args=p.parse_args()
    # Fixed root-private diagnostic directory. No live paths or configurable
    # publication destinations. Individual jobs are created exclusively.
    root=Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs/renderer-remote-browser-evidence')
    root.mkdir(mode=0o700,exist_ok=True)
    if root.resolve()!=root or root.stat().st_uid!=os.getuid() or stat.S_IMODE(root.stat().st_mode)!=0o700:
        raise ValueError('PRIVATE_DIAGNOSTIC_ROOT_REQUIRED')
    if args.qa:
        guard=subprocess.run(['python3',str(HERE/'public-route-cpu-guard.py')],capture_output=True,text=True,timeout=6)
        if guard.returncode:
            print(json.dumps({'scope':args.scope,'path':args.path,'qa_state':'deferred_resource_budget','reason':guard.stdout.strip(),'chromium_executed':False,'publication_authorized':False}));return
    with tempfile.TemporaryDirectory(prefix='prepare-',dir=root) as tmp:
        directory=Path(tmp);report={}
        def snapshot(result,html,files):report.update(prepare(result,html,files,directory))
        remote.observe_registered_scope(args.scope,args.path,snapshot=snapshot)
        # Existing QA input validator only: no network, no Chromium launch.
        checked=subprocess.run(['docker','run','--rm','--pull','never','--network','none',
            '--user','0:0','--cap-drop','ALL','--security-opt=no-new-privileges',
            '-v',str(HERE/'tools')+':/tools:ro','-v',str(directory)+':/out:ro',
            '-e','NODE_PATH=/usr/src/app/node_modules','-e','MAD4B_VALIDATE_ONLY=1',
            '-e','MAD4B_SOURCE_SITE='+report['origin'],'-e','MAD4B_PUBLIC_CSS_ROUTE='+report['route']['path'],
            'mad4b-firecrawl-playwright:20261107-lifecycle-v3','node','/tools/verify-ordered-css.js'],
            capture_output=True,text=True,timeout=30)
        if checked.returncode:
            raise ValueError("BROWSER_INPUT_VALIDATION_FAILED:"+checked.stderr[-800:])
        if 'PASS_SOURCE_HTML_ORDER' not in checked.stdout:raise ValueError('BROWSER_INPUT_VALIDATION_MISSING')
        report['browser_input_validation_passed']=True
        report['chromium_executed']=False
        if args.qa:
            # Snapshot identity includes exact HTML, manifest, scope and route.
            # Never reuse stages for a different or expired source snapshot.
            key=checkpoint_identity(report)
            job=root/('qa-'+key)
            job.mkdir(mode=0o700,exist_ok=True)
            if job.resolve()!=job or job.stat().st_uid!=os.getuid() or stat.S_IMODE(job.stat().st_mode)!=0o700:
                raise ValueError('PRIVATE_CHECKPOINT_ROOT_REQUIRED')
            lock_fd=os.open(job/'job.lock',os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
            with os.fdopen(lock_fd,'a+') as job_lock:
                fcntl.flock(job_lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
                for src in directory.iterdir():
                    dest=job/src.name
                    if dest.is_symlink():raise ValueError('CHECKPOINT_INPUT_SYMLINK')
                    if dest.exists():
                        if not dest.is_file() or dest.read_bytes()!=src.read_bytes():
                            raise ValueError('CHECKPOINT_INPUT_DRIFT')
                    else:
                        fd=os.open(dest,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
                        with os.fdopen(fd,'wb') as f:f.write(src.read_bytes())
                report.update(chromium_diagnostics(job,report,resume=True,max_stages=args.max_stages))
                report['checkpoint_id']=key
        print(json.dumps(report,sort_keys=True))

if __name__=='__main__':main()
