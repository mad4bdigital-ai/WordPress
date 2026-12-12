#!/usr/bin/env python3
"""Bounded permanent company source-template canary Critical CSS admission.

One source canary and one anonymous browser at a time. No request can bypass
WooCommerce/WCML/authorization partitioning. Source/locale/page/CSS revisions
are re-read before publishing; safe native CSS remains for unproven contexts.
"""
import fcntl,hashlib,json,os,pathlib,subprocess,sys,time,re
from pathlib import Path
ROOT=Path('/opt/mad4b-company-provisioning')
TOOLS=Path(__file__).resolve().parent
IMAGE='mad4b-firecrawl-playwright:20261107-lifecycle-v3'
CONFIG={
 'source':('tours.dev.mad4b.com','php-wkgtkzta35wkkgouwt6ruljc',
           Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content'),'staging'),
 'wayfa':('wayfatours.com','php-guxhp9y6vgh7oouuw8plxrlr',
          Path('/opt/wayfa-rebuild-20261102/site-copy/wp-content'),'production')
}
def run(args,timeout=150,stdout=None,env=None):
    kwargs={'timeout':timeout,'check':True,'env':env}
    if stdout is not None:
        with Path(stdout).open('wb') as f:subprocess.run(args,stdout=f,stderr=subprocess.STDOUT,**kwargs)
        return ''
    return subprocess.run(args,capture_output=True,text=True,**kwargs).stdout.strip()
def wp_eval(php,code,timeout=150):
    # Busy WordPress sites can transiently fail bootstrap while cache jobs
    # contend. A bounded retry is cheaper than a false operator alarm.
    for attempt in range(2):
        try:
            result=run(['docker','exec',php,'wp','--allow-root','eval',code],timeout=timeout)
            parsed=json.loads(result)
            if not isinstance(parsed,dict):raise ValueError('WPCLI_RETURNED_NON_OBJECT')
            return parsed
        except subprocess.CalledProcessError as e:
            detail=(e.stderr or '')[-300:].replace(chr(10),' ')
            print('PUBLIC_CCSS_WORDPRESS_BOOT_HOLD',php,e.returncode,detail,flush=True)
            if attempt:raise
            time.sleep(2)
    raise ValueError('WORDPRESS_BOOT_UNAVAILABLE')
def obs(php,host,env):
    data=wp_eval(php,r'''
$s=get_option("icl_sitepress_settings",[]);
$owner="MAD4B_SCP_Browser_Context_Coverage";
$plan=is_callable([$owner,"native_mobile_critical_css_plan"])?$owner::native_mobile_critical_css_plan():null;
$bp=$plan["native_mobile_breakpoint"]??null;
global $woocommerce_wpml;
$wcml_active=function_exists("wcml_is_multi_currency_on") && wcml_is_multi_currency_on();
$wcml_engine=is_object($woocommerce_wpml) && isset($woocommerce_wpml->multi_currency)
    ?$woocommerce_wpml->multi_currency:null;
$codes=($wcml_active && $wcml_engine && method_exists($wcml_engine,"get_currencies"))
    ?array_keys((array)$wcml_engine->get_currencies(true)):[];
$base=(string)get_option("woocommerce_currency","USD");
$css_opt_config=[
 (string)get_option("litespeed.conf.optm-css_comb",""),
 (string)get_option("litespeed.conf.optm-css_min",""),
 (string)get_option("litespeed.conf.optm-css_comb_ext_inl",""),
 (string)get_option("litespeed.conf.optm-css_async",""),
 (string)get_option("litespeed.conf.optm-ucss",""),
 is_file(WPMU_PLUGIN_DIR."/406-mad4b-shared-performance-parity.php")
 ?(string)hash_file("sha256",WPMU_PLUGIN_DIR."/406-mad4b-shared-performance-parity.php"):"missing",
];
$codes=array_values(array_unique(array_filter($wcml_active?$codes:[$base],
    static fn($value)=>is_string($value) && preg_match("/^[A-Z]{3}$/D",$value))));
sort($codes,SORT_STRING);
echo wp_json_encode([
 "site_host"=>(string)wp_parse_url(home_url("/"),PHP_URL_HOST),
 "environment"=>wp_get_environment_type(),
 "critical_css"=>(string)get_option("mad4b_perf_critical_css_v1","off"),
 "all_public_css"=>(string)get_option("mad4b_perf_critical_css_all_public_v1","off"),
 "native_breakpoint"=>$bp,
 "breakpoint_digest"=>$plan["breakpoint_digest"]??null,
 "css_epoch"=>(int)get_option("mad4b_css_ai_epoch_v1",0),
 "wcml_multi_currency"=>(bool)$wcml_active,
 "enabled_currencies"=>$codes,
 "base_currency"=>$base,
 "source_optimizer_sha"=>hash("sha256",wp_json_encode($css_opt_config,JSON_UNESCAPED_SLASHES)),
 "global_generation"=>(int)get_option("mad4b_ccss_global_generation_v1",0),
 "listing_generation"=>(int)get_option("mad4b_ccss_listing_generation_v1",0),
 "wpml_languages"=>array_values((array)($s["active_languages"]??[])),
 "default_language"=>(string)($s["default_language"]??"")
],JSON_UNESCAPED_SLASHES),"\n";
''')
    if (data['site_host']!=host or data['environment']!=env
        or data['critical_css']!='on' or data['all_public_css']!='on'
        or data['native_breakpoint']!=767 or data['css_epoch']<=0
        or not isinstance(data.get('enabled_currencies'),list)
        or not 1<=len(data['enabled_currencies'])<=20
        or data.get('base_currency') not in data['enabled_currencies']
        or not re.fullmatch('[a-f0-9]{64}',str(data.get('source_optimizer_sha','')))):
        raise ValueError('SITE_ENVIRONMENT_OR_DEFAULT_POLICY_HOLD')
    return data
def route_graph_observation(php,host,env,route):
    path=route['path'];lang=route['language']
    if not re.fullmatch(r'/[A-Za-z0-9/_%.\-]{0,349}',path) or not re.fullmatch(r'[a-z]{2}(?:-[a-z]{2})?',lang):
        raise ValueError('ROUTE_GRAPH_CONTEXT_INVALID')
    data=wp_eval(php,'$owner="MAD4B_Page_Dependency_Cache";'
        'echo wp_json_encode(is_callable([$owner,"route_revision"])?$owner::route_revision('
        +json.dumps(path)+','+json.dumps(lang)+',"mobile"):["state"=>"owner_unavailable"]);')
    if data.get('state')!='observed':return None
    if (data.get('site_host')!=host or data.get('environment')!=env
        or data.get('path')!=path or data.get('language')!=lang or data.get('device')!='mobile'):
        raise ValueError('ROUTE_GRAPH_CONTEXT_DRIFT')
    return data

def graph_source_pair(php,host,env,route,before):
    after=route_graph_observation(php,host,env,route)
    if before!=after:raise ValueError('ROUTE_GRAPH_SOURCE_CHANGED')
    return {} if before is None else {'route_graph_before':before,'route_graph_after':after}

def catalog(php,host):
    out=wp_eval(php,r'''
if(!class_exists("MAD4B_Public_Critical_CSS_Coverage_V1",false)) exit(3);
echo wp_json_encode(MAD4B_Public_Critical_CSS_Coverage_V1::catalog(),JSON_UNESCAPED_SLASHES),"\n";
''',timeout=210)
    if out.get('contract')!='mad4b.public-critical-css.routes.v1' or out.get('host')!=host:
        raise ValueError('CATALOG_HOST_UNTRUSTED')
    return out
def jsonsave(p,obj):
    p.write_text(json.dumps(obj,indent=2,sort_keys=True)+'\n')
def optimizer_bundle_missing(capture_index,route):
    """Classify only four original Chromium HTTP-200 no-bundle captures."""
    if capture_index.is_symlink() or not capture_index.is_file() or capture_index.stat().st_size>200000:
        return False
    try:
        proof=json.loads(capture_index.read_text())
        if proof.get('contract')!='mad4b.mobile-critical.capture.v1':return False
        rows=proof.get('scenarios')
        return (isinstance(rows,list) and len(rows)==4
            and {r.get('width') for r in rows}=={320,390,414,768}
            and all(r.get('uri')==route.get('path')
                    and r.get('lang')==route.get('language')
                    and r.get('error')=='Error: status=200 bundles=0'
                    for r in rows))
    except (OSError,ValueError,TypeError,KeyError,json.JSONDecodeError):
        return False

def locked(file):
    f=open(file,'a+');fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB);return f
def browser(job,wp,site,env,script,output,extra=None,limit=1320):
    opts={
      'NODE_PATH':'/usr/src/app/node_modules',
      'MAD4B_SOURCE_SITE':'https://'+site,
      'MAD4B_DEFAULT_LANG':job['language'],
      'MAD4B_PUBLIC_CSS_ROUTE':job['path'],
      'MAD4B_PUBLIC_CSS_LANG':job['language'],
      'MAD4B_PUBLIC_CSS_OBJECT_ID':str(job['id']),
      'MAD4B_PUBLIC_CSS_TYPE':job['type'],
    }
    opts.update(extra or {})
    args=['docker','run','--rm','--user','0:0','--memory=1024m','--cpus=1.3',
          '--pids-limit=250','--security-opt=no-new-privileges',
          '-v',str(TOOLS/'tools')+':/tools:ro','-v',str(output.parent)+':/out']
    if script=='capture.js':args+=['-v',str(wp/'litespeed/css')+':/source-css:ro']
    for k,v in opts.items():args+=['-e',k+'='+v]
    args+=[IMAGE,'node','/tools/'+script]
    return run(args,timeout=limit,stdout=output)
def planned_measurement(route,jobdir,observe_plan,run_stage,read_source_css,*,native_source_directory):
    """Explicit experimental runner. Caller owns resource and route admission.

    No queue writes, cache release, certificate publishing or runtime changes.
    run_stage receives the existing browser script name and its environment.
    observe_plan must read the same native Elementor manager before and after.
    """
    import importlib.util
    spec=importlib.util.spec_from_file_location('planned_preflight',Path(__file__).resolve().parent/'public-route-capture-preflight.py')
    preflight=importlib.util.module_from_spec(spec);spec.loader.exec_module(preflight)
    plan=preflight.validate_plan(observe_plan())
    jobdir=Path(jobdir)
    if jobdir.is_symlink() or not jobdir.is_dir() or any(jobdir.iterdir()):
        raise ValueError('PLANNED_QA_REQUIRES_EMPTY_EVIDENCE_DIRECTORY')
    lang=route.get('language')
    if not isinstance(lang,str) or not re.fullmatch(r'[a-z]{2}',lang):
        raise ValueError('PLANNED_QA_INVALID_ROUTE_LOCALE')
    jsonsave(jobdir/'viewport-plan.json',plan)
    jsonsave(jobdir/'route.json',route)
    common={'MAD4B_OUTPUT':'/out','MAD4B_VIEWPORT_PLAN':json.dumps(plan,separators=(',',':'))}
    capture={**common,'MAD4B_CSS_ROOT':'/source-css','MAD4B_LANGS':lang,
        'MAD4B_WIDTHS':','.join(map(str,plan['capture_widths']))}
    verify={**common,'MAD4B_QA_LANGS':lang,'MAD4B_QA_WIDTHS':','.join(map(str,plan['qa_widths'])),
        'MAD4B_CSS_ADAPTIVE_MAX':str(plan['critical_cap_px']),'MAD4B_CSS_PRIORITY':'high',
        'MAD4B_CSS_PRELOAD':'1','MAD4B_HERO_900_CANDIDATE':'0','MAD4B_FIRST_CITY_DEFER_CANDIDATE':'0'}
    def finish(decision,reason):
        result={'contract':'mad4b.public-critical-css.experimental-measurement.v1',
            'decision':decision,'reason':reason,'viewport_plan_digest':plan['digest'],
            'performance_certified':False,'publish_allowed':False}
        jsonsave(jobdir/'experimental-result.json',result)
        return result
    run_stage('capture.js',capture)
    run_stage('assemble.js',common)
    captured=preflight.read(jobdir/'capture-index.json');candidates=preflight.read(jobdir/'candidates.json')
    gate=preflight.examine(captured,candidates,route,plan)
    jsonsave(jobdir/'capture-preflight.json',gate)
    if gate['decision']!='admit_experimental_qa':return finish('hold',gate['reason'])
    # Reuse native qualification; a planned cohort remains non-publishable.
    try:
        run(['node',str(TOOLS/'tools/candidate-qualification.js'),str(jobdir),
            captured['host'],str(native_source_directory)],timeout=20,
            env={**os.environ,'MAD4B_CANDIDATES_FILE':'candidates.json'})
        qualified=(jobdir/'qualification.json').read_bytes()
        qualification_sha=hashlib.sha256(qualified).hexdigest()
        candidate_sha=hashlib.sha256((jobdir/'candidates.json').read_bytes()).hexdigest()
        receipt=json.loads(qualified)
        if (receipt.get('contract')!='mad4b.ccss.qualification.v1'
            or receipt.get('status')!='qualified' or receipt.get('device')!='mobile'
            or receipt.get('host')!=captured['host'] or receipt.get('candidates_sha256')!=candidate_sha):
            return finish('hold','native_qualification_identity_mismatch')
    except (OSError,ValueError,subprocess.SubprocessError):
        return finish('hold','native_qualification_failed')
    run_stage('verify.js',verify)
    proof=preflight.read(jobdir/'verification.json')
    if (proof.get('qualification_sha256')!=qualification_sha
        or hashlib.sha256((jobdir/'qualification.json').read_bytes()).hexdigest()!=qualification_sha
        or hashlib.sha256((jobdir/'candidates.json').read_bytes()).hexdigest()!=candidate_sha):
        return finish('hold','native_qualification_drift')
    if (proof.get('contract')!='mad4b.mobile-critical.qa.planned.v1'
        or preflight.validate_plan(proof.get('viewport_plan'))!=plan):
        return finish('hold','qa_plan_mismatch')
    if preflight.validate_plan(observe_plan())!=plan:return finish('hold','native_breakpoint_drift')
    rows=proof.get('results',[]);gates=proof.get('gates',{});widths=plan['qa_widths']
    if (not isinstance(rows,list) or not isinstance(gates,dict) or set(gates)!={lang}
        or len(rows)!=len(widths) or proof.get('tested')!=len(widths)
        or [r.get('width') for r in rows]!=widths
        or any(r.get('lang')!=lang or r.get('pass') is not True for r in rows)
        or gates[lang].get('decision')!='passed_evidence'
        or gates[lang].get('widths')!=widths
        or gates[lang].get('adaptiveMaxWidth')!=plan['critical_cap_px']
        or gates[lang].get('cssPriority')!='high' or gates[lang].get('fullCssPreload') is not True):
        return finish('hold','incomplete_or_failed_measurement')
    # A passing browser flag alone is not enough. Independently read the
    # exact origin bundle and the generated critical asset before review.
    try:
        spec=importlib.util.spec_from_file_location('planned_manifest',Path(__file__).resolve().parent/'public-route-certificate.py')
        reviewer=importlib.util.module_from_spec(spec);spec.loader.exec_module(reviewer)
        row=candidates['candidates'][0]
        if not re.fullmatch(r'[a-f0-9]{32}\.css',row.get('css_file','')) or not re.fullmatch(r'[a-f0-9]{64}\.css',row.get('critical_file','')):
            raise ValueError('invalid-planned-asset-name')
        asset=jobdir/row['critical_file']
        if asset.is_symlink() or not asset.is_file() or not 16000<=asset.stat().st_size<=1048576:
            raise ValueError('invalid-planned-critical-asset')
        source=read_source_css(row['css_file'])
        critical=asset.read_bytes()
        review=reviewer.review_planned_manifest(captured,candidates,proof,route,plan,observe_plan(),source,critical)
        if review.get('status')!='structurally_reviewed_not_certified' or review.get('publish_allowed') is not False or review.get('performance_certified') is not False:
            raise ValueError('unexpected-planned-review-contract')
        jsonsave(jobdir/'manifest-review.json',review)
    except (OSError,ValueError,TypeError,KeyError) as exc:
        return finish('hold','manifest_review_failed:'+str(exc)[:160])
    return finish('measured_not_certified','exact_planned_qa_and_manifest_review_complete')

def run_core(site):
    if site not in CONFIG:raise ValueError('UNKNOWN_COMPANY')
    host,php,wp,env=CONFIG[site]
    base=ROOT/'reports/public-critical-css-v1'/site
    base.mkdir(parents=True,exist_ok=True,mode=0o700)
    a=locked('/run/lock/mad4b-public-critical-css-'+site+'.lock')
    # Home owns first recovery opportunity while native full CSS is in use.
    # Advisory evidence is local and per-company; no queue item is consumed.
    if site=='wayfa':
        import importlib.util
        spec=importlib.util.spec_from_file_location('home_css_priority',TOOLS/'home-recovery-priority.py')
        priority=importlib.util.module_from_spec(spec);spec.loader.exec_module(priority)
        policy,reason=priority.from_file()
        if policy=='defer':
            print('DEFER_PUBLIC_CCSS_HOME_RECOVERY',site,reason)
            return
    try:b=locked('/run/lock/mad4b-native-lazy-browser-global.lock')
    except BlockingIOError:
        print('SKIP_PUBLIC_CCSS_BROWSER_BUSY',site);return
    # Never use a staging source code that was changed concurrently with
    # publishing or a production runtime version out of sync with Git.
    for name in ['421-mad4b-public-critical-css-coverage.php',
                 '422-mad4b-public-critical-css-runtime.php']:
        src=ROOT/'worktrees/pr814-converged-local-20261115/wp-content/mu-plugins'/name
        dst=wp/'mu-plugins'/name
        if not src.is_file() or not dst.is_file() or src.read_bytes()!=dst.read_bytes():
            raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:'+name)
    # Borrow the host's existing 45-second CPU sensor instead of starting a
    # Chromium run at 51-100% guest CPU (or with two original WPCLI slots).
    # A deferred run never selects a route, mutates the ledger or changes a
    # certificate. The next calendar opportunity retries automatically.
    try:
        admission=subprocess.run(['python3',str(TOOLS/'public-route-cpu-guard.py')],
            capture_output=True,text=True,timeout=6)
        if admission.returncode!=0:
            print('DEFER_PUBLIC_CCSS_RESOURCE_WINDOW',site,
                  admission.stdout.strip()[:140] or 'sensor_error')
            return
    except (OSError,subprocess.TimeoutExpired):
        print('DEFER_PUBLIC_CCSS_RESOURCE_SENSOR_UNAVAILABLE',site)
        return
    cores=os.cpu_count() or 1
    pressure=os.getloadavg()[0]
    if pressure>max(4,cores*1.35):
        print('HOLD_PUBLIC_CCSS_HIGH_LOAD',round(pressure,2));return
    state=obs(php,host,env)
    state['runtime_sha']=hashlib.sha256(
        (wp/'mu-plugins/422-mad4b-public-critical-css-runtime.php').read_bytes()).hexdigest()
    listing=catalog(php,host)
    stamp=time.strftime('%Y%m%dT%H%M%SZ',time.gmtime())
    jobdir=base/stamp
    jobdir.mkdir(mode=0o700)
    statefile=jobdir/'site.json';catfile=jobdir/'catalog.json'
    ledger=base/'route-ledger.json';jobfile=jobdir/'selected.json'
    jsonsave(statefile,state);jsonsave(catfile,listing)
    if any('source_profile' not in route for route in listing['routes']):
        raise ValueError('UNQUALIFIED_LEGACY_SOURCE_CATALOG_NO_FAMILY_IDENTITY')
    # The sole automatic route QA queue now selects *source canaries*.
    # Source groups are built from WP-owned shared templates, real original
    # browser certification receipts and the immutable CSS/Elementor assets;
    # a route with different dynamic data is never silently given its sibling
    # page's certificate. No extra Chromium run after a qualified cohort.
    import importlib.util
    spec=importlib.util.spec_from_file_location('source_families',TOOLS/'public-source-families.py')
    family=importlib.util.module_from_spec(spec);spec.loader.exec_module(family)
    report=family.build(site,listing,state,
        family.queue.read_ledger(ledger,site),wp)
    report['refreshed_at_utc']=time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())
    family.queue.atom(base/'source-families-latest.json',report)
    preferred=report.get('next_canary_route_key')
    print('PUBLIC_CCSS_SOURCE_FAMILIES',site,'total',report['source_groups_total'],
        'qualified',report['source_canary_qualified_groups'],
        'next',preferred[:12] if preferred else 'none',flush=True)
    if not preferred:
        print('READY_PUBLIC_CCSS_SOURCE_FAMILIES',site,
              'NO_UNPROVEN_TEMPLATE_CANARY_ELIGIBLE_NATIVE_PAGE_FALLBACKS_REMAIN')
        return
    run(['python3',str(TOOLS/'public-route-queue.py'),'select',site,
        str(catfile),str(statefile),str(ledger),str(jobfile),preferred])
    job=json.loads(jobfile.read_text())
    route=job['route']
    if route is None:
        print('READY_PUBLIC_CCSS_QUEUE_EMPTY',site,len(listing['routes']));return
    print('PUBLIC_CCSS_SELECTED',site,route['language'],route['type'],route['path'])
    def record(result,listing_hint=None):
        args=['python3',str(TOOLS/'public-route-queue.py'),'record',site,
              str(catfile),str(statefile),str(ledger),str(jobfile),result]
        if listing_hint:args.append(listing_hint)
        print(run(args,timeout=25))
    supported={'page','post','tours-and-activities','properties','destinations',
         'tour-types','property-types','tour-categories','category',
         'archive:tours-and-activities','archive:properties'}
    if route['type'] not in supported:
        record('unsupported')
        print('HOLD_PUBLIC_ROUTE_TYPE_NOT_ADMITTED',route['type'])
        return
    lang=route['language'];jobpath=route['path'];rid=route['id']
    jsonsave(jobdir/'route.json',route)
    graph_before=route_graph_observation(php,host,env,route)
    # The public path may still be an HTML generation from before the
    # latest 421/422 runtime or market-header update. Only this single
    # authenticated WPML page's cache generation is renewed, never cart,
    # checkout, user variants or a global CDN/object cache.
    try:
        print(run(['python3',str(TOOLS/'public-route-cache-release.py'),
          'before_capture',site,str(wp),str(catfile),
          str(jobdir/'route.json'),'-',
          str(jobdir/'cache-before-capture.json'),php],timeout=80))
    except (subprocess.CalledProcessError,subprocess.TimeoutExpired,OSError,ValueError) as exc:
        print('HOLD_PUBLIC_CCSS_PRECAPTURE_CACHE',site,jobpath,str(exc)[:200])
        record('hold')
        return
    # A previously issued certificate may already be active while the
    # incremental queue was marked HOLD by a transient Chromium readback
    # error, or its PHP consumer SHA changed without changing this page's
    # actual Critical CSS, Elementor graph or WCML market.
    # Before running a second expensive FCP/LCP series, use a single public
    # Chromium readback to confirm the *exact installed* certificate and
    # visible inline CSS. This never invents new proof: the original five
    # measured viewports remain bound to the existing content-addressed
    # certificate. A mismatch immediately falls through to full QA.
    prior=None
    if ledger.is_file():
        try:
            prior=json.loads(ledger.read_text()).get('routes',{}).get(route['route_key'])
        except (OSError,ValueError,TypeError):
            prior=None
    if isinstance(prior,dict) and prior.get('status') in ('certified','hold'):
        resdir=jobdir/'existing-certificate'
        resdir.mkdir(mode=0o700)
        try:
            browser(route,wp,host,env,'probe-public.js',
                    jobdir/'existing-certificate.log',
                    {'MAD4B_PROBE_OUTPUT':'/out/existing-certificate',
                     'MAD4B_PROBE_LANGS':lang},limit=190)
            proofout=jobdir/'existing-certificate-proof.json'
            resume_state=dict(state)
            resume_state.update(graph_source_pair(php,host,env,route,graph_before))
            resume_file=jobdir/'resume-site.json'
            jsonsave(resume_file,resume_state)
            print(run(['python3',str(TOOLS/'public-route-resume.py'),
                       site,str(wp),str(catfile),str(jobdir/'route.json'),
                       str(resume_file),str(resdir/(lang+'.headers')),
                       str(resdir/(lang+'.html')),str(proofout)],timeout=25))
            fresh_state=obs(php,host,env)
            fresh_state['runtime_sha']=hashlib.sha256(
                (wp/'mu-plugins/422-mad4b-public-critical-css-runtime.php').read_bytes()).hexdigest()
            fresh_catalog=catalog(php,host)
            current=next((r for r in fresh_catalog['routes']
                          if r['route_key']==route['route_key']),None)
            if (fresh_state!=state or current!=route
                or fresh_catalog.get('global_generation')!=listing.get('global_generation')
                or fresh_catalog.get('listing_generation')!=listing.get('listing_generation')):
                raise ValueError('SOURCE_REVISION_CHANGED_DURING_REUSE_READBACK')
            graph_source_pair(php,host,env,route,graph_before)
            resumed=json.loads(proofout.read_text())
            record('certified','listing' if resumed['depends_on_listings'] else 'no-listing')
            print('CERTIFIED_PUBLIC_CCSS_REUSED',site,lang,jobpath,
                  resumed['market'],resumed['currency'],'NO_REPEATED_PERFORMANCE_QA')
            return
        except (subprocess.CalledProcessError,subprocess.TimeoutExpired,
                OSError,ValueError,KeyError,TypeError,json.JSONDecodeError) as exc:
            print('PUBLIC_CCSS_OLD_CERTIFICATE_NEEDS_FRESH_QA',
                  site,lang,jobpath,str(exc)[:180])
    envcapture={'MAD4B_OUTPUT':'/out','MAD4B_CSS_ROOT':'/source-css',
                'MAD4B_LANGS':lang,'MAD4B_WIDTHS':'320,390,414,768'}
    qaenv={'MAD4B_OUTPUT':'/out','MAD4B_QA_LANGS':lang,
           'MAD4B_QA_WIDTHS':'320,390,414,767,768',
           'MAD4B_CSS_PRIORITY':'high','MAD4B_CSS_PRELOAD':'1',
           'MAD4B_CSS_ADAPTIVE_MAX':'767',
           'MAD4B_HERO_900_CANDIDATE':'0',
           'MAD4B_FIRST_CITY_DEFER_CANDIDATE':'0'}
    try:
        browser(route,wp,host,env,'capture.js',jobdir/'capture.log',envcapture,limit=500)
        browser(route,wp,host,env,'assemble.js',jobdir/'assemble.log',{'MAD4B_OUTPUT':'/out'},limit=90)
        # Four individually captured viewport sources must agree in CSS
        # filename/bytes, Elementor graph and trusted WCML market. Do not
        # waste an expensive FCP/LCP run on a volatile JetEngine listing
        # graph, or report missing verification.json as a browser failure.
        preflight=run(['python3',str(TOOLS/'public-route-capture-preflight.py'),
          str(jobdir/'capture-index.json'),str(jobdir/'candidates.json'),
          str(jobdir/'route.json')],timeout=20)
        print(preflight)
        gate=json.loads(preflight.split(' ',1)[1])
        if gate.get('decision')!='admit_qa':
            reason=gate.get('reason','capture_error')
            print('HOLD_PUBLIC_CCSS_SOURCE_UNSTABLE',site,lang,jobpath,reason)
            record('hold',reason)
            return
        print(run(['node',str(TOOLS/'tools/candidate-qualification.js'),
                   str(jobdir),host,str(wp/'litespeed/css')],timeout=20))
        browser(route,wp,host,env,'verify.js',jobdir/'verification.log',qaenv,limit=1100)
        proof=jobdir/'verification.json'
        if not proof.is_file():
            raise ValueError('BROWSER_QA_EVIDENCE_MISSING_AFTER_ZERO_EXIT')
        q=json.loads(proof.read_text())
        v=q.get('results',[]);g=q.get('gates',{}).get(lang,{})
        if (q.get('tested')==0 and len(v)==0 and
            g.get('decision')=='hold' and
            g.get('reason') in ('source_html_drift','country_or_currency_context_drift')):
            print('HOLD_PUBLIC_CCSS_QA_SOURCE_DRIFT',site,lang,jobpath,g['reason'])
            record('hold',g['reason'])
            return
        if (len(v)!=5 or q.get('tested')!=5 or {z['width'] for z in v}!={320,390,414,767,768}
            or any(z.get('pass') is not True for z in v)
            or g.get('decision')!='passed_evidence'):
            # A complete, stable, interaction-safe measurement may prove
            # that native CSS is preferable. Retain this negative evidence
            # under the exact route+runtime+epoch+dependency fingerprint.
            # Never promote a failed CSS candidate or repeatedly spend CPU
            # proving the same non-benefit on an unchanged page.
            import importlib.util
            modspec=importlib.util.spec_from_file_location('negative_css',TOOLS/'public-route-native-preferred.py')
            mod=importlib.util.module_from_spec(modspec);modspec.loader.exec_module(mod)
            if mod.is_native_preferred(q,lang):
                fresh=obs(php,host,env)
                fresh['runtime_sha']=hashlib.sha256(
                    (wp/'mu-plugins/422-mad4b-public-critical-css-runtime.php').read_bytes()).hexdigest()
                current=next((x for x in catalog(php,host)['routes']
                              if x['route_key']==route['route_key']),None)
                if fresh==state and current==route:
                    record('native_candidate','listing')
                    print('NATIVE_CSS_NONBENEFIT_MEASURED',site,lang,jobpath,
                          'FULL_NATIVE_CSS_KEPT_PENDING_INDEPENDENT_CONFIRMATION')
                    return
            raise ValueError('CHROMIUM_FCP_LCP_CLS_OR_INTERACTION_FAILED')
        # Real server-resolved market/currency in same Chromium profile.
        probe=jobdir/'recheck';probe.mkdir(mode=0o700)
        browser(route,wp,host,env,'probe-public.js',jobdir/'recheck.log',
                {'MAD4B_PROBE_OUTPUT':'/out/recheck','MAD4B_PROBE_LANGS':lang},limit=190)
        run(['python3',str(TOOLS/'observed-currency-state.py'),
             str(statefile),str(probe/(lang+'.headers')),str(jobdir/'measured-site.json')])
        # Re-read global + route-specific revision before admission.
        fresh_state=obs(php,host,env)
        fresh_state['runtime_sha']=hashlib.sha256(
            (wp/'mu-plugins/422-mad4b-public-critical-css-runtime.php').read_bytes()).hexdigest()
        fresh_catalog=catalog(php,host)
        current=next((x for x in fresh_catalog['routes'] if x['route_key']==route['route_key']),None)
        if (fresh_state!=state or current!=route):
            raise ValueError('SOURCE_REVISIONS_CHANGED_DURING_QA')
        measured=json.loads((jobdir/'measured-site.json').read_text())
        measured.update(graph_source_pair(php,host,env,route,graph_before))
        jsonsave(jobdir/'measured-site.json',measured)
        # Require every newly issued certificate to originate from its own
        # exact public CSS SHA and native WCML currency, not the CLI base.
        baseargs=['python3',str(TOOLS/'public-route-certificate.py'),
                  str(catfile),str(jobdir/'route.json'),str(jobdir/'candidates.json'),
                  str(jobdir/'verification.json'),str(probe),
                  str(jobdir/'measured-site.json'),str(wp)]
        print(run(baseargs+['dryrun']))
        print(run(baseargs+['publish']))
        # Separate fresh receipt; never substitute the pre-publication snapshot.
        release_state=dict(measured)
        release_pair=graph_source_pair(php,host,env,route,graph_before)
        if release_pair:release_state['route_graph_post_release']=release_pair['route_graph_after']
        release_file=jobdir/'measured-site-cache-release.json'
        jsonsave(release_file,release_state)
        # The source certificate is now on disk, but FastCGI may serve a
        # pre-certificate HTML snapshot. Confirm the installed certificate,
        # CSS source SHA, critical asset SHA, route revision, market and
        # currency before advancing this one page's generation.
        print(run(['python3',str(TOOLS/'public-route-cache-release.py'),
          'after_promotion',site,str(wp),str(catfile),
          str(jobdir/'route.json'),str(release_file),
          str(jobdir/'cache-after-promotion.json'),php],timeout=80))
        # Critical CSS may still be hidden by an older public HTML FastCGI
        # snapshot. Recheck rather than claiming live certification.
        readback=jobdir/'readback';readback.mkdir(mode=0o700)
        browser(route,wp,host,env,'probe-public.js',jobdir/'readback.log',
                {'MAD4B_PROBE_OUTPUT':'/out/readback','MAD4B_PROBE_LANGS':lang},limit=190)
        # Reuse the exact existing certificate verifier for fresh publication
        # too: same media contract, CSS bytes, native fallback, DOM and scope.
        readback_state=jobdir/'fresh-readback-site.json'
        jsonsave(readback_state,{**state,**graph_source_pair(php,host,env,route,graph_before)})
        proofout=jobdir/'fresh-readback-proof.json'
        print(run(['python3',str(TOOLS/'public-route-resume.py'),
                   site,str(wp),str(catfile),str(jobdir/'route.json'),
                   str(readback_state),str(readback/(lang+'.headers')),
                   str(readback/(lang+'.html')),str(proofout)],timeout=25))
        proof=json.loads(proofout.read_text())
        if (proof.get('market')!=measured['market_country']
            or proof.get('currency')!=measured['currency']):
            raise ValueError('CERTIFICATE_READBACK_MARKET_OR_CURRENCY_CHANGED')
        fresh_state=obs(php,host,env)
        fresh_state['runtime_sha']=hashlib.sha256((wp/'mu-plugins/422-mad4b-public-critical-css-runtime.php').read_bytes()).hexdigest()
        fresh_catalog=catalog(php,host)
        current=next((r for r in fresh_catalog['routes'] if r['route_key']==route['route_key']),None)
        if fresh_state!=state or current!=route:
            raise ValueError('SOURCE_REVISION_CHANGED_DURING_PUBLIC_READBACK')
        graph_source_pair(php,host,env,route,graph_before)
        record('certified','listing' if proof['depends_on_listings'] else 'no-listing')
        print('CERTIFIED_PUBLIC_CCSS',site,lang,jobpath,'MARKET_CURRENCY_BOUND')
    except (subprocess.CalledProcessError,subprocess.TimeoutExpired,
            OSError,ValueError,KeyError,json.JSONDecodeError) as exc:
        no_bundle=optimizer_bundle_missing(jobdir/'capture-index.json',route)
        print('HOLD_PUBLIC_CCSS',site,lang,jobpath,
              'SOURCE_ORIGINAL_CSS_BUNDLE_UNAVAILABLE' if no_bundle else str(exc)[:270])
        try:record('hold','source_css_bundle_unavailable' if no_bundle else None)
        except Exception as ledger_error:print('HOLD_QUEUE_LEDGER',str(ledger_error)[:180])
        # Do not declare service success as proof of a particular page.
def main():
    if len(sys.argv)!=2:raise ValueError('USAGE: run-public-route.py source|wayfa')
    run_core(sys.argv[1])
if __name__=='__main__':
    try:main()
    except BlockingIOError:print('SKIP_PUBLIC_CCSS_ALREADY_RUNNING')
    except (OSError,ValueError,KeyError,subprocess.CalledProcessError) as e:
        print('HOLD_PUBLIC_CCSS_WORKER',str(e)[:300],file=sys.stderr)
        sys.exit(4)
