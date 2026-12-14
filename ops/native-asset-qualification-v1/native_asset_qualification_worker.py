"""Checkpointed browser observation adapter for the existing native asset queue.

No site writes, no policy certificates, no queue acknowledgement.
A new revision or breakpoint plan automatically gets a different checkpoint key.
"""
import argparse, collections, datetime, json, re, subprocess, time
from pathlib import Path
from urllib.parse import urlsplit, unquote
from mutation_guard import atomic_json, exclusive_run, stable_sha
from wpml_census import census
from environment_target import catalogue
from registered_asset_scope import registered_target,bind_snapshot,checkpoint_directory
from native_asset_public_browser import public_browser,POLICY
import presentation_browser_assets as observer

PHP=r'''
$a='MAD4B_SCP_Adaptive_Asset_Intelligence';$b='MAD4B_SCP_Browser_Context_Coverage';
$i=$a::identity();$jobs=[];
foreach($a::queue() as $j)$jobs[]=array_intersect_key($j,array_flip(['id','path','state','source_token','next_attempt_at']));
$plan=$b::native_plan();$mobile=$b::native_mobile_critical_css_plan();
echo PHP_EOL.'ASSET_WORKER_SNAPSHOT:'.wp_json_encode(['site'=>home_url('/'),'environment'=>wp_get_environment_type(),'wp_root'=>realpath(ABSPATH),'identity'=>$i,'epoch'=>(int)get_option($a::EPOCH,1),'breakpoints'=>$plan,'mobile_plan'=>$mobile,'jobs'=>$jobs]).PHP_EOL;
'''
STATES={'pending','hold','failed'}
def safe_path(path):
    return (isinstance(path,str) and bool(re.fullmatch(r'/[A-Za-z0-9/_~.\-]*',path))
            and '..' not in path and '//' not in path and len(path)<=240
            and not any(x.lower() in {'cart','checkout','booking','account','my-account','payment','order-pay','order-received','wp-admin','wp-json'} for x in path.split('/')))
def snapshot(target):
    record=registered_target(target,catalogue())
    x=census(target,PHP,'ASSET_WORKER_SNAPSHOT:')
    if registered_target(target,catalogue())!=record:
        raise ValueError('ASSET_REGISTRATION_CHANGED')
    return dict(bind_snapshot(target,record,x),scope=target)
class InitialSourceUnavailable(Exception):
    # Raised only by the initial snapshot, before any browser admission.
    def __init__(self,scope,reason,exit_code=None):
        super().__init__(reason)
        self.scope=scope
        self.reason=reason
        self.exit_code=exit_code

def initial_snapshot(target):
    try:
        return snapshot(target)
    except subprocess.TimeoutExpired:
        raise InitialSourceUnavailable(target,'INITIAL_SOURCE_TIMEOUT') from None
    except RuntimeError as exc:
        prefix='WPCLI_CENSUS_FAILED:'
        if not str(exc).startswith(prefix):raise
        try:row=json.loads(str(exc)[len(prefix):])
        except ValueError:raise exc
        if (not isinstance(row,dict) or row.get('target')!=target
                or row.get('transport') not in ('ssh','docker')
                or type(row.get('exit_code')) is not int
                or not 1<=row['exit_code']<=255
                or not isinstance(row.get('stderr_tail'),str)
                or row.get('stdout_tail')!=''):
            raise exc
        # A nonzero read is not evidence of authorization or retryability.
        # Preserve only the bound exit code and hold this scope for review.
        raise InitialSourceUnavailable(target,'INITIAL_SOURCE_READ_FAILED',row['exit_code']) from None

def plan(s,now=None):
    now=time.time() if now is None else now
    native=s['breakpoints']
    if native.get('complete') is not True or not native.get('digest'):raise ValueError('BREAKPOINT_PLAN_INCOMPLETE')
    critical=s.get('mobile_plan')
    if not isinstance(critical,dict) or critical.get('breakpoint_digest')!=native['digest'] or not critical.get('digest'):
        raise ValueError('MOBILE_CRITICAL_PLAN_MISSING_OR_DRIFTED')
    widths=sorted({390,1440}|{int(v['width']) for v in native['viewports']}|{int(w) for w in critical['qa_widths']}|{int(w) for w in critical['capture_widths']})
    if not widths or min(widths)<1 or max(widths)>10000:raise ValueError('VIEWPORT_INVALID')
    mobile=int(native['breakpoints']['mobile']['value']);groups=collections.defaultdict(list);unresolved=[]
    for j in s['jobs']:
        p=j.get('path');t=j.get('source_token')
        if j.get('state') not in STATES or not safe_path(p) or not isinstance(t,str) or not re.fullmatch('[0-9a-f]{32}',t):
            unresolved.append({'id':j.get('id'),'reason':'UNQUALIFIED_JOB_CONTEXT'});continue
        groups[p].append(j)
    contexts=[]
    for path,jobs in groups.items():
        if not any(int(j.get('next_attempt_at') or 0)<=now for j in jobs):continue
        for w in widths:
            key={'site':s['site'],'uuid':s['identity']['uuid'],'epoch':s['epoch'],'breakpoint_digest':native['digest'],'mobile_plan_digest':critical['digest'],'observer_contract':'document-generation-v3-public-network','scope':s['scope'],'network_policy':POLICY,'path':path,'width':w,'device':'mobile' if w<=mobile else 'desktop','tokens':sorted(j['source_token'] for j in jobs)}
            contexts.append({**key,'key':stable_sha(key),'job_count':len(jobs)})
    return contexts,unresolved
def source_change_reasons(context,after,current_by_route):
    # Diagnostic only. Never accept a changed key, even if the route renders
    # equivalently. Compare native fields independently; never echo tokens.
    reasons=[]
    for field,value,reason in (
        ('epoch',after['epoch'],'CSS_EPOCH_CHANGED'),
        ('breakpoint_digest',after['breakpoints']['digest'],'BREAKPOINT_PLAN_CHANGED'),
        ('mobile_plan_digest',after['mobile_plan']['digest'],'MOBILE_PLAN_CHANGED'),
    ):
        if context[field]!=value:reasons.append(reason)
    current=current_by_route.get((context['path'],context['width']))
    if current is None:
        reasons.append('ROUTE_VIEWPORT_NOT_CURRENTLY_ELIGIBLE')
    else:
        if current['tokens']!=context['tokens']:reasons.append('ROUTE_SOURCE_TOKENS_CHANGED')
        if current['device']!=context['device']:reasons.append('DEVICE_CLASSIFICATION_CHANGED')
    return reasons or ['UNCLASSIFIED_CONTEXT_CHANGE']

def assess(context,o):
    problems=[]
    if o.get('error') and o.get('error_stage')=='navigation' and not o.get('navigations'):
        return ['NAVIGATION_TRANSPORT_REVIEW' if o.get('error_category')=='navigation_transport' else 'NAVIGATION_INCOMPLETE_REVIEW']
    if o.get('error') or o.get('http')!=200 or not o.get('same_origin_final'):problems.append('HTTP_OR_BROWSER_REVIEW')
    if unquote(urlsplit(o.get('final_url','')).path)!=context['path']:problems.append('ROUTE_REDIRECT_REVIEW')
    diagnostics=o.get('page_error_diagnostics')
    if (o.get('page_error_count')!=0 or (diagnostics is not None and
            (not isinstance(diagnostics,dict) or type(diagnostics.get('count')) is not int or diagnostics['count']!=0))):
        problems.append('JS_ERROR_OR_UNKNOWN')
    if any(r['status']>=400 and r['type'] in ('script','stylesheet') for r in o.get('responses',[])):problems.append('ASSET_HTTP_ERROR')
    if observer.classify_asset_request_failures(o)['unresolved']:problems.append('ASSET_REQUEST_FAILED')
    a=o.get('after',{})
    if not a or any(g['placeholder'] and g.get('visible') for g in a.get('grids',[])):problems.append('VISIBLE_GRID_PENDING_OR_UNKNOWN')
    if not a.get('language'):problems.append('LOCALE_UNKNOWN')
    if not isinstance(a.get('scroll_width'),int) or not isinstance(a.get('viewport_width'),int):problems.append('VIEWPORT_METRICS_UNKNOWN')
    elif a['scroll_width']>a['viewport_width']:problems.append('HORIZONTAL_OVERFLOW')
    if a.get('fonts_status')!='loaded' or a.get('font_errors')!=0:problems.append('FONT_LOAD_REVIEW')
    return problems
def run(target,directory,limit,review_only=False):
    from playwright.sync_api import sync_playwright
    root=checkpoint_directory(directory,target);root.mkdir(parents=True,exist_ok=True,mode=0o700)
    with exclusive_run(root,'asset-observation'):
        s=initial_snapshot(target);contexts,unresolved=plan(s);rows=[]
        # Existing evidence is only reusable under identical context key and this observer contract.
        pending=[]
        for c in contexts:
            f=root/(c['key']+'.json')
            if f.is_file():
                x=json.loads(f.read_text())
                if x.get('context')!=c or x.get('contract')!='mad4b.asset-observation.v1':raise ValueError('CHECKPOINT_MISMATCH')
                if x.get('source_after_match') and not x.get('problems'):continue
            pending.append(c)
        # New contexts first; unresolved observations are retained for explicit review.
        pending.sort(key=lambda c: (root/(c['key']+'.json')).exists())
        # Continue across all eligible contexts, not just the first 25 jobs.
        chosen=[c for c in pending if (root/(c['key']+'.json')).exists()][:limit] if review_only else pending[:limit]
        if chosen:
            observer.JS=observer.JS.replace(' language:document.documentElement.lang,',' language:document.documentElement.lang,\n viewport_width:innerWidth,scroll_width:document.documentElement.scrollWidth,fonts_status:document.fonts?.status??"unknown",font_errors:[...(document.fonts||[])].filter(f=>f.status==="error").length,')
            with sync_playwright() as p:
                b=p.chromium.launch(headless=True,args=['--no-sandbox'])
                try:
                    for c in chosen:
                        d=p.devices['Pixel 7'].copy() if c['device']=='mobile' else {};d.pop('default_browser_type',None)
                        with public_browser(b,c['site'],c['path']) as guarded:
                            o=observer.observe(guarded,{'url':c['site'].rstrip('/')+c['path'],'type':'queued','kind':'queued'},c['width'],c['site'],d)
                            o['diagnostic_network']=guarded.evidence()
                            o['page_error_diagnostics']=guarded.page_error_evidence()
                        o['asset_delivery']=observer.asset_delivery_evidence(o)
                        o['asset_request_review']=observer.classify_asset_request_failures(o)
                        x={'contract':'mad4b.asset-observation.v1','context':c,'observation':o,'problems':assess(c,o),'source_before_match':True,'source_after_match':False,'certificate_issued':False,'queue_acknowledged':False}
                        previous=root/(c['key']+'.json')
                        if previous.is_file():
                            old=json.loads(previous.read_text())
                            stamp=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')
                            atomic_json(root/'attempt-history'/c['key']/(stamp+'.json'),old)
                        atomic_json(previous,x,replace=True);rows.append(x)
                finally:b.close()
            after=snapshot(target);after_contexts=plan(after)[0]
            current={c['key'] for c in after_contexts}
            current_by_route={(c['path'],c['width']):c for c in after_contexts}
            for x in rows:
                x['source_after_match']=x['context']['key'] in current
                x['source_change_reasons']=[]
                if not x['source_after_match']:
                    x['problems'].append('SOURCE_OR_BREAKPOINT_CHANGED')
                    x['source_change_reasons']=source_change_reasons(x['context'],after,current_by_route)
                atomic_json(root/(x['context']['key']+'.json'),x,replace=True)
        results=[{'key':x['context']['key'],'path':x['context']['path'],'width':x['context']['width'],'http':x['observation'].get('http'),'problems':x['problems'],'source_after_match':x['source_after_match'],'source_change_reasons':x['source_change_reasons'],'page_error_count':x['observation'].get('page_error_count'),'page_error_categories':sorted({r['category'] for r in x['observation'].get('page_error_diagnostics',{}).get('details',[])}),'fonts_status':x['observation'].get('after',{}).get('fonts_status'),'scroll_width':x['observation'].get('after',{}).get('scroll_width')} for x in rows]
        summary={'contract':'mad4b.asset-observation-batch.v1','site':s['site'],'scope':target,'network_policy':POLICY,'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'queued_jobs':len(s['jobs']),'eligible_contexts':len(contexts),'already_observed':len(contexts)-len(pending),'batch':results,'unqualified_jobs':unresolved,'certificate_issued':False,'queue_acknowledged':False,'mutation_performed':False}
        atomic_json(root/'latest-batch.json',summary,replace=True);return summary
