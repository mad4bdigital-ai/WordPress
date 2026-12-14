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
BROWSER_LOCK='/run/lock/mad4b-native-lazy-browser-global.lock'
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

def guest_isolation_valid(data):
    return (isinstance(data,dict) and set(data)=={'contract','mode','fixture_responses','fixture_origin_requests','live_negotiation_verified','publication_authorized'}
        and data['contract']=='mad4b.guest-negotiation-isolation.v1'
        and data['mode']=='local_fixture_only'
        and type(data['fixture_responses']) is int and 0<=data['fixture_responses']<=100
        and type(data['fixture_origin_requests']) is int and data['fixture_origin_requests']==0
        and data['live_negotiation_verified'] is False
        and data['publication_authorized'] is False)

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
        guest=data.get('guest_negotiation')
        if guest_isolation_valid(guest):row['guest_negotiation']=guest
        row['artifact_contract_valid']=bool(valid and guest_isolation_valid(guest) and
            data.get('host')==report['origin'].removeprefix('https://') and
            data.get('path',data.get('pathname'))==report['route']['path'])
    return row

def checkpoint_identity(report):
    source={k:report[k] for k in
        ('scope','origin','site_uuid','route','source_html_sha256','manifest_sha256','compiled_sha256')}
    source['qa_tool_sha256']={name:ordered.sha((HERE/'tools'/name).read_bytes()) for name in
        ('capture-ordered-critical.js','verify-ordered-css.js','verify-native-ordered-critical.js',
         'assemble.js','lcp-observation-window.js','performance-policy.js','performance-policy.json',
         'diagnostic-network-policy.js','capture-failure-observation.js')}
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


# Keep the diagnostic vocabulary bounded. Browser stderr can contain URLs
# or page content; only recognized failure classes and stream digests persist.
FAILURE_CODES=(
    'PUBLIC_CSS_CAPTURE_BROWSER_FAILED','COMPILED_CSS_COVERAGE_SOURCE_IDENTITY_DRIFT',
    'UNTRUSTED_MULTI_CSS_CRITICAL_ASSEMBLY_SLOT','MULTI_CSS_CRITICAL_EXCEEDS_ONE_MIB_LIMIT',
    'SOURCE_MANIFEST_CAPTURE_MISMATCH','SOURCE_CHUNKS_INVALID',
    'COMPILED_CSS_CHUNK_SHA_MISMATCH','ORIGINAL_CSS_MANIFEST_SOURCE_DRIFT',
    'UNMATCHED_CASCADE_SLOT','SOURCE_STYLESHEET_COUNT_DRIFT',
    'INVALID_BOUNDED_CAPTURE_NAV_TIMEOUT','FOUR_SOURCE_CAPTURES_REQUIRED',
)

def capture_failure_observation(stderr):
    # Accept a single exact structured line. Do not retain free-form browser data.
    prefix=b'MAD4B_CAPTURE_FAILURE_OBSERVATION '
    lines=[line[len(prefix):] for line in stderr.splitlines() if line.startswith(prefix)]
    if len(lines)!=1 or len(lines[0])>4096:return None
    try:doc=json.loads(lines[0])
    except (ValueError,UnicodeError):return None
    counters={'css_policy_blocked','css_transport_failed','css_http_failed','page_js_errors'}
    types={'document','stylesheet','script','image','font','media','xhr','fetch','other'}
    names={'TypeError','ReferenceError','SyntaxError','RangeError','URIError','EvalError','Error','other'}
    def count(x):return type(x) is int and 0<=x<=1_000_000
    if (not isinstance(doc,dict) or set(doc)!=counters|{'contract','width','status','blocked_types','error_names','codes'}
        or doc['contract']!='mad4b.capture.failure-observation.v1'
        or type(doc['width']) is not int or doc['width'] not in (320,390,414,767,768)
        or type(doc['status']) is not int or not 100<=doc['status']<=599
        or not all(count(doc[k]) for k in counters)):return None
    for key,allowed in (('blocked_types',types),('error_names',names)):
        if not isinstance(doc[key],dict) or set(doc[key])!=allowed or not all(count(v) for v in doc[key].values()):return None
    if sum(doc['error_names'].values())!=doc['page_js_errors'] or doc['css_policy_blocked']>sum(doc['blocked_types'].values()):return None
    expected=[]
    if doc['status']!=200:expected.append('CAPTURE_DOCUMENT_HTTP_NOT_200')
    for key,code in (('css_policy_blocked','CAPTURE_CSS_POLICY_BLOCKED'),('css_transport_failed','CAPTURE_CSS_TRANSPORT_FAILED'),
        ('css_http_failed','CAPTURE_CSS_HTTP_FAILED'),('page_js_errors','CAPTURE_PAGE_JS_ERROR')):
        if doc[key]:expected.append(code)
    if not expected or doc['codes']!=expected:return None
    return doc

def failure_receipt(directory,report,script,exit_code,stdout,stderr,*,timed_out=False):
    def as_bytes(value):
        return value if isinstance(value,bytes) else (value or '').encode('utf-8',errors='replace')
    out,err=as_bytes(stdout),as_bytes(stderr)
    combined=out+err
    codes=[code for code in FAILURE_CODES if code.encode() in combined]
    for token,code in ((b'Executable doesn\'t exist','browser_executable_missing'),
                       (b'browserType.launch','browser_launch_error'),
                       (b'Target page, context or browser has been closed','browser_closed'),
                       (b'TimeoutError','browser_navigation_timeout'),
                       (b'Cannot find module','node_dependency_missing'),
                       (b'permission denied','permission_denied')):
        if token in combined:codes.append(code)
    if script=='capture-ordered-critical.js' and b'ENOENT' in combined and b'/out/capture-index.json' in combined:
        codes.append('legacy_capture_index_missing')
    if timed_out:codes.append('stage_timeout')
    if exit_code==137:codes.append('process_killed')
    if exit_code==125:codes.append('container_start_failed')
    receipt={'contract':'mad4b.renderer.browser-failure.v1',
             'scope':report['scope'],'path':report['route']['path'],
             'manifest_sha256':report['manifest_sha256'],'stage':script,
             'exit_code':exit_code,'codes':codes or ['unclassified_stage_failure'],
             'stdout_sha256':ordered.sha(out),'stdout_bytes':len(out),
             'stderr_sha256':ordered.sha(err),'stderr_bytes':len(err),
             'timed_out':timed_out,'publication_authorized':False}
    if script=='capture-ordered-critical.js':
        observation=capture_failure_observation(err)
        if observation is not None:
            receipt['capture_observation']=observation
            receipt['codes']=list(dict.fromkeys(codes+observation['codes']))
    prefix=b'MAD4B_GUEST_NEGOTIATION_ISOLATION '
    lines=[line[len(prefix):] for line in err.splitlines() if line.startswith(prefix)]
    if len(lines)==1 and len(lines[0])<=1024:
        try:guest=json.loads(lines[0])
        except (ValueError,UnicodeError):guest=None
        if guest_isolation_valid(guest):receipt['guest_negotiation']=guest
    # Atomic private, content-addressed record; no raw browser log persists.
    payload=ordered.canonical(receipt)+b'\n'
    name='failure-'+ordered.sha(payload)+'.json'
    destination=directory/name
    if destination.exists():
        if destination.is_symlink() or not destination.is_file() or destination.read_bytes()!=payload:
            raise ValueError('FAILURE_RECEIPT_IDENTITY_DRIFT')
    else:
        fd=os.open(destination,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
        with os.fdopen(fd,'wb') as f:
            f.write(payload);f.flush();os.fsync(f.fileno())
    return dict(receipt,receipt_file=name)

def chromium_diagnostics(directory,report,*,resume=False,max_stages=3):
    """Standalone diagnostic entry point, owning the shared slot."""
    with open(BROWSER_LOCK,'a+') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            return dict(chromium_executed=False,browser_performance_certified=False,
                        stages=[],qa_state='deferred_browser_busy')
        return _chromium_diagnostics_reserved(directory,report,resume=resume,max_stages=max_stages)

def _chromium_diagnostics_reserved(directory,report,*,resume=False,max_stages=3):
    """Execute only under the caller's continuous browser reservation."""
    result={'chromium_executed':False,'browser_performance_certified':False,'stages':[]}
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
              '-e','MAD4B_DIAGNOSTIC_PUBLIC_ONLY=1',
              '-e','MAD4B_FROZEN_SOURCE_GUEST_FIXTURE=1',
              '-e','MAD4B_SOURCE_SITE='+report['origin'],
              '-e','MAD4B_PUBLIC_CSS_ROUTE='+report['route']['path'],
              'mad4b-firecrawl-playwright:20261107-lifecycle-v3','node','/tools/'+script]
        result['chromium_executed']=True
        try:
            proc=subprocess.run(args,capture_output=True,text=True,timeout=limit)
        except subprocess.TimeoutExpired as exc:
            failure=failure_receipt(directory,report,script,None,exc.stdout,exc.stderr,timed_out=True)
            return dict(result,qa_state='hold_browser_timeout',stage=script,failure=failure)
        try:row=artifact_row(directory,report,script,artifact,proc.returncode)
        except (ValueError,TypeError,KeyError,OSError):
            row={'script':script,'exit_code':proc.returncode,'artifact_contract_valid':False}
        if proc.returncode or not row.get('manifest_match') or not row.get('artifact_contract_valid'):
            failure=failure_receipt(directory,report,script,proc.returncode,proc.stdout,proc.stderr)
            return dict(result,qa_state='hold_browser_stage',stage=script,failed_stage=row,failure=failure)
        result['stages'].append(row);executed+=1
        if resume:checkpoint_write(directory,report,result['stages'])
    return dict(result,qa_state='diagnostic_stages_completed_not_certified')


def run_reserved_qa(scope,path,work):
    """Admit once, retain the slot across preparation and capture, close on all exits."""
    guard=subprocess.run(['python3',str(HERE/'public-route-cpu-guard.py')],
                         capture_output=True,text=True,timeout=6)
    base={'scope':scope,'path':path,'chromium_executed':False,'publication_authorized':False}
    if guard.returncode:
        return dict(base,qa_state='deferred_resource_budget',reason=guard.stdout.strip()[:180])
    with open(BROWSER_LOCK,'a+') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            return dict(base,qa_state='deferred_browser_busy',reason='shared_browser_slot_busy_before_source')
        return work()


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
        report=run_reserved_qa(args.scope,args.path,lambda: _run_evidence(args,root))
    else:
        report=_run_evidence(args,root)
    print(json.dumps(report,sort_keys=True))

# Preparation is read-only and has not started Chromium. Do not turn a
# known preparation failure into an ambiguous browser execution outcome.
SOURCE_REASONS=frozenset({
    'REMOTE_REGISTERED_SCOPE_REQUIRED','REMOTE_IDENTITY_UNVERIFIED',
    'REMOTE_CATALOG_ROUTE_MISMATCH','REMOTE_PRIVATE_OR_INVALID_ROUTE',
    'REMOTE_CSS_BATCH_INCOMPLETE','REMOTE_CSS_BATCH_SIZE_INVALID',
    'REMOTE_CSS_SOURCE_CHANGED','REMOTE_CSS_WIRE_SIZE_INVALID',
    'REMOTE_CSS_DUPLICATE_PATH','REMOTE_CSS_WIRE_INVALID',
    'REGISTERED_SOURCE_BINDING_CHANGED','REMOTE_RUNTIME_UNAVAILABLE',
    'REMOTE_ROUTE_OR_ROOT_NOT_UNIQUE','REMOTE_PUBLIC_HTML_UNAVAILABLE',
    'REMOTE_HTML_SIZE_INVALID','ORDERED_SOURCE_PROVIDER_UNKNOWN',
    'REMOTE_CATALOG_CHANGED','REMOTE_IDENTITY_CHANGED',
    'REMOTE_OBSERVATION_NOT_BOUND','REMOTE_SNAPSHOT_MANIFEST_DRIFT',
    'PRIVATE_EMPTY_JOB_REQUIRED',
})

def preparation_failure(args,phase,exc):
    # Never copy raw exception text or provider output into a public receipt.
    reason='PREPARATION_ERROR'
    state='hold_source_preparation' if phase=='source' else 'hold_input_validation'
    if isinstance(exc,subprocess.TimeoutExpired) or isinstance(exc,TimeoutError):
        reason='PREPARATION_TIMEOUT'
        if phase=='source':
            state='deferred_source_timeout'
    elif isinstance(exc,subprocess.CalledProcessError):
        reason='PREPARATION_COMMAND_FAILED'
    elif isinstance(exc,RuntimeError) and phase=='source' and str(exc).startswith('WPCLI_CENSUS_FAILED:'):
        reason='WPCLI_CENSUS_FAILED'
        try:
            data=json.loads(str(exc).split(':',1)[1])
            if (isinstance(data,dict) and data.get('exit_code')==75 and
                re.search(r'(?<![A-Z0-9_])(?:STAGING_)?WPCLI_BUSY(?![A-Z0-9_])',
                          str(data.get('stderr_tail','')))):
                reason='WPCLI_SOURCE_BUSY';state='deferred_source_busy'
        except (ValueError,TypeError):pass
    elif isinstance(exc,ValueError) and str(exc) in SOURCE_REASONS:
        reason=str(exc)
    elif isinstance(exc,ValueError) and phase=='input_validation' and str(exc) in (
            'BROWSER_INPUT_VALIDATION_FAILED','BROWSER_INPUT_VALIDATION_MISSING'):
        reason=str(exc)
    elif isinstance(exc,OSError):
        reason='PREPARATION_IO_ERROR'
    receipt={'scope':args.scope,'path':args.path,'qa_state':state,
            'preparation_phase':phase,'preparation_reason':reason,
            'chromium_executed':False,'publication_authorized':False,
            'mutation_performed':False,'browser_performance_certified':False}
    if phase=='source' and isinstance(exc,remote.SourcePhaseTimeout):
        receipt.update(source_timeout_phase=exc.phase,source_timeout_elapsed_ms=exc.elapsed_ms)
    return receipt

def _run_evidence(args,root):
    with tempfile.TemporaryDirectory(prefix='prepare-',dir=root) as tmp:
        directory=Path(tmp);report={}
        def snapshot(result,html,files):report.update(prepare(result,html,files,directory))
        try:
            remote.observe_registered_scope(args.scope,args.path,snapshot=snapshot)
        except (ValueError,RuntimeError,OSError,subprocess.SubprocessError,KeyError,TypeError) as exc:
            if not args.qa:raise
            return preparation_failure(args,'source',exc)
        # Existing QA input validator only: no network, no Chromium launch.
        try:
            checked=subprocess.run(['docker','run','--rm','--pull','never','--network','none',
                '--user','0:0','--cap-drop','ALL','--security-opt=no-new-privileges',
                '-v',str(HERE/'tools')+':/tools:ro','-v',str(directory)+':/out:ro',
                '-e','NODE_PATH=/usr/src/app/node_modules','-e','MAD4B_VALIDATE_ONLY=1',
                '-e','MAD4B_SOURCE_SITE='+report['origin'],'-e','MAD4B_PUBLIC_CSS_ROUTE='+report['route']['path'],
                'mad4b-firecrawl-playwright:20261107-lifecycle-v3','node','/tools/verify-ordered-css.js'],
                capture_output=True,text=True,timeout=30)
            if checked.returncode:
                raise ValueError("BROWSER_INPUT_VALIDATION_FAILED")
            if 'PASS_SOURCE_HTML_ORDER' not in checked.stdout:raise ValueError('BROWSER_INPUT_VALIDATION_MISSING')
        except (ValueError,RuntimeError,OSError,subprocess.SubprocessError,KeyError,TypeError) as exc:
            if not args.qa:raise
            return preparation_failure(args,'input_validation',exc)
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
                report.update(_chromium_diagnostics_reserved(job,report,resume=True,max_stages=args.max_stages))
                report['checkpoint_id']=key
        return report

if __name__=='__main__':main()
