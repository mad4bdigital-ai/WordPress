#!/usr/bin/env python3
"""Bounded permanent company source-template canary Critical CSS admission.

One source canary and one anonymous browser at a time. No request can bypass
WooCommerce/WCML/authorization partitioning. Source/locale/page/CSS revisions
are re-read before publishing; safe native CSS remains for unproven contexts.
"""
import fcntl,hashlib,json,os,pathlib,subprocess,sys,time,re
from pathlib import Path
ROOT=Path('/opt/mad4b-company-provisioning')
# The original signed WordPress runtime identity remains verified separately.
# Worker helpers and Chromium scripts must come from this immutable release.
TOOLS=Path(__file__).resolve().parent
IMAGE='mad4b-firecrawl-playwright:20261107-lifecycle-v3'
import importlib.util
config_spec=importlib.util.spec_from_file_location("renderer_site_config",Path(__file__).resolve().parent/"renderer-site-config.py")
site_config=importlib.util.module_from_spec(config_spec);config_spec.loader.exec_module(site_config)
CONFIG=site_config.load_config()
identity_spec=importlib.util.spec_from_file_location("renderer_runtime_identity",TOOLS/"renderer-runtime-identity.py")
runtime_identity=importlib.util.module_from_spec(identity_spec);identity_spec.loader.exec_module(runtime_identity)
SITE_POLICIES=site_config.load_policies()
owner_spec=importlib.util.spec_from_file_location("renderer_owner",TOOLS/"renderer-owner-observation.py")
renderer_owner=importlib.util.module_from_spec(owner_spec);owner_spec.loader.exec_module(renderer_owner)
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
def management_revision_snapshot(php,path):
    """Read exact queued edit source token, without consuming or creating work."""
    if (not isinstance(path,str)
        or not re.fullmatch(r'/[A-Za-z0-9/_%.\\-]{0,349}',path)
        or '..' in path or '//' in path):
        return None
    code=(
        '$class="MAD4B_SCP_Adaptive_Asset_Intelligence";'
        'if(!class_exists($class,false)||!method_exists($class,"worker_source_for_path"))'
        '{echo wp_json_encode(["ok"=>false,"error"=>"manager_absent"]);return;}'
        '$r=$class::worker_source_for_path('+json.dumps(path)+');'
        'echo wp_json_encode($r,JSON_UNESCAPED_SLASHES);'
    )
    try:
        result=wp_eval(php,code,timeout=34)
        if (result.get('ok') is True and result.get('path')==path
            and isinstance(result.get('source_token'),str)
            and re.fullmatch('[a-f0-9]{32}',result['source_token'])
            and isinstance(result.get('updated'),int)
            and 0<result['updated']<=int(time.time())+120):
            print('PUBLIC_CCSS_MANAGEMENT_TOKEN_SNAPSHOT',path,flush=True)
            return result
    except (OSError,ValueError,subprocess.CalledProcessError,subprocess.TimeoutExpired) as exc:
        print('PUBLIC_CCSS_MANAGEMENT_SNAPSHOT_UNAVAILABLE',type(exc).__name__,flush=True)
    return None

def acknowledge_management_certified(php,path,ticket):
    """Best-effort exact-token ACK ONLY after original verified CSS readback.

    A failed WordPress call or a newer editorial source revision leaves the
    management job pending. The native CSS certificate remains independent.
    """
    if not isinstance(ticket,dict) or ticket.get('path')!=path:return False
    token=ticket.get('source_token')
    if not isinstance(token,str) or not re.fullmatch('[a-f0-9]{32}',token):
        return False
    code=(
        '$class="MAD4B_SCP_Adaptive_Asset_Intelligence";'
        'if(!class_exists($class,false)||!method_exists($class,"acknowledge_worker"))'
        '{echo wp_json_encode(["ok"=>false,"error"=>"manager_absent"]);return;}'
        '$r=$class::acknowledge_worker('+json.dumps(path)+',"certified",'
        '"source_bound_public_css_verified",'+json.dumps(token)+');'
        'echo wp_json_encode($r,JSON_UNESCAPED_SLASHES);'
    )
    try:
        reply=wp_eval(php,code,timeout=40)
        accepted=(reply.get('ok') is True
                  and int(reply.get('matched',0))==1
                  and reply.get('status')=='certified')
        print('PUBLIC_CCSS_MANAGEMENT_ACK',path,
              'source_token_matched' if accepted else
              str(reply.get('error','no_match'))[:90],flush=True)
        return accepted
    except (OSError,ValueError,subprocess.CalledProcessError,subprocess.TimeoutExpired) as exc:
        print('PUBLIC_CCSS_MANAGEMENT_ACK_DEFERRED',type(exc).__name__,flush=True)
        return False

def obs(php,host,env):
    data=wp_eval(php,r'''
$s=get_option("icl_sitepress_settings",[]);
$bp=\Elementor\Plugin::$instance->breakpoints->get_breakpoints()["mobile"]->get_value();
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
 "native_breakpoint"=>(int)$bp,
 "css_epoch"=>(int)get_option("mad4b_css_ai_epoch_v1",0),
 "wcml_multi_currency"=>(bool)$wcml_active,
 "enabled_currencies"=>$codes,
 "base_currency"=>$base,
 "source_optimizer_sha"=>hash("sha256",wp_json_encode($css_opt_config,JSON_UNESCAPED_SLASHES)),
 // A tour-specific CSS source veto is not part of the global LiteSpeed
 // options. Bind its ORIGINAL file bytes to the *tour-only* optimizer
 // negative-proof identity. After a native tour CSS repair, old
 // source_css_bundle_unavailable evidence MUST be re-evaluated, without
 // invalidating unrelated destinations, pages, or home certifications.
 "source_private_css_policy_sha"=>is_file(WPMU_PLUGIN_DIR."/424-mad4b-private-html-css-bundler-v1.php")
   ?(string)hash_file("sha256",WPMU_PLUGIN_DIR."/424-mad4b-private-html-css-bundler-v1.php"):null,
 "source_tour_css_policy_sha"=>is_file(WPMU_PLUGIN_DIR."/378-mad4b-tour-single-css-stability.php")
   ?(string)hash_file("sha256",WPMU_PLUGIN_DIR."/378-mad4b-tour-single-css-stability.php"):null,
 // WordPress core categories keep their per-render JetEngine CSS inline.
 // Bind the first-party optimizer file to category-only negative proof.
 "source_category_css_policy_sha"=>is_file(WPMU_PLUGIN_DIR."/427-mad4b-public-archive-css-source-v1.php")
   ?(string)hash_file("sha256",WPMU_PLUGIN_DIR."/427-mad4b-public-archive-css-source-v1.php"):null,
 // Destination archive dynamic Elementor selectors share the first-party
 // 427 native CSS exclusion with categories, but its negative evidence
 // must be invalidated independently from unrelated CPT/page sources.
 "source_destination_css_policy_sha"=>is_file(WPMU_PLUGIN_DIR."/428-mad4b-public-destination-css-source-v1.php")
   ?(string)hash_file("sha256",WPMU_PLUGIN_DIR."/428-mad4b-public-destination-css-source-v1.php"):null,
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
def public_service_route_scope(cat,service_channels):
    """Respect first-party Wayfa standalone service activation, never invent 200s.

    A published JetEngine Properties record is not a public URL when
    service-activation makes that channel tour-only or disabled. The
    original 004 service visibility policy intentionally returns HTTP
    404 to shoppers for standalone Properties. Such records must not
    consume an expensive Chromium critical-css source-family slot.
    """
    if not isinstance(cat,dict):
        raise ValueError('UNTRUSTED_SERVICE_CATALOG')
    if service_channels is None:
        return cat
    if (not isinstance(service_channels,dict)
        or set(service_channels)!={'tours','properties'}
        or any(not isinstance(v,bool) for v in service_channels.values())):
        raise ValueError('PUBLIC_SERVICE_POLICY_UNATTESTED')
    excluded=set()
    if not service_channels['properties']:
        excluded.update(('properties','archive:properties','property-types'))
    if not service_channels['tours']:
        excluded.update(('tours-and-activities','archive:tours-and-activities',
                         'tour-types','tour-categories'))
    rows=cat.get('routes')
    if not isinstance(rows,list):raise ValueError('INVALID_PUBLIC_SERVICE_CATALOG')
    # Filter only the original WordPress CLI catalog view, not the site's
    # public activation settings, posts, WPML translation graph or cache.
    return {**cat,'routes':[row for row in rows
            if isinstance(row,dict) and row.get('type') not in excluded]}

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

def graph_postrelease_state(measured,php,host,env,route):
    result=dict(measured)
    result.pop('route_graph_post_release',None)
    if 'route_graph_before' in measured or 'route_graph_after' in measured:
        before=measured.get('route_graph_before')
        if before is None or before!=measured.get('route_graph_after'):
            raise ValueError('ROUTE_GRAPH_RELEASE_EVIDENCE_INVALID')
        current=route_graph_observation(php,host,env,route)
        if current!=before:raise ValueError('ROUTE_GRAPH_POST_RELEASE_CHANGED')
        result['route_graph_post_release']=current
    return result

def catalog(php,host):
    admitted=wp_eval(php,r'''
if(!class_exists("MAD4B_Public_Critical_CSS_Coverage_V1",false)) exit(3);
$routes=MAD4B_Public_Critical_CSS_Coverage_V1::catalog();
$service=null;
if(function_exists("service_visibility_active")){
    // This is the first-party service visibility policy used by the
    // site's public pre_get_posts and singular-template HTTP 404 gate.
    // Do not infer visibility from published post status or permalink.
    $service=["tours"=>(bool)service_visibility_active("tours"),
              "properties"=>(bool)service_visibility_active("properties")];
}
echo wp_json_encode(["catalog"=>$routes,"public_service_channels"=>$service],
    JSON_UNESCAPED_SLASHES),"\n";
''',timeout=210)
    if not isinstance(admitted,dict):raise ValueError('CATALOG_ADMISSION_INVALID')
    out=admitted.get('catalog')
    if not isinstance(out,dict) or out.get('contract')!='mad4b.public-critical-css.routes.v1' or out.get('host')!=host:
        raise ValueError('CATALOG_HOST_UNTRUSTED')
    matches=[policy for (h,_),policy in SITE_POLICIES.items() if h==host]
    if len(matches)!=1:raise ValueError('CATALOG_HOST_UNTRUSTED')
    service=admitted.get('public_service_channels')
    if matches[0]['service_visibility_required'] and service is None:
        raise ValueError('PUBLIC_SERVICE_POLICY_UNATTESTED')
    return public_service_route_scope(out,service)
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

def approved_browser_network(site,env,script):
    return site_config.browser_args(SITE_POLICIES,site,env,script)[0]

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
    network,resource=site_config.browser_args(SITE_POLICIES,site,env,script)
    args=['docker','run','--rm','--user','0:0',*resource,
          '--pids-limit=250','--security-opt=no-new-privileges',
          '-v',str(TOOLS/'tools')+':/tools:ro','-v',str(output.parent)+':/out']
    args+=network
    if script=='capture.js':args+=['-v',str(wp/'litespeed/css')+':/source-css:ro']
    for k,v in opts.items():args+=['-e',k+'='+v]
    args+=[IMAGE,'node','/tools/'+script]
    return run(args,timeout=limit,stdout=output)
# Exact source-staging candidate tuple from merged PR #1178, master
# f20489c1d51908ef6bd1abc9f834cd82e4579097. Never inferred from live bytes.
# Source compatibility only: original route, graph and browser QA remain required.
GRAPH_SOURCE_RELEASE = {
    '421-mad4b-public-critical-css-coverage.php':'204c0c0e353c03912d86f68ef1ef02c5a9c0160f07df3946f9781589bed4c881',
    '422-mad4b-public-critical-css-runtime.php':'3c32ae92f73bfd27ea046eb76044a84bcccfdccd2cab7767e2dcf79ba41049e8',
    '422-mad4b-public-critical-css-v2-consumer.php':'f9556fcd5004aa36bc6f51908feac4a81048f7adb563d0cbc2aeab89f9f0ea6a',
}
# Exact native Platform source tuple from merged master 05584537a16294f594fa0f3c9465f038f6136c27.
# Source compatibility, not a new publication grant; all existing QA remains mandatory.
NATIVE_PLATFORM_RELEASE={
    '415-mad4b-critical-css-orchestrator.php':'b9fca180a132791a6db63360da1b8f4446daab7facd9c1099ffbb843a3b6be9b',
    '421-mad4b-public-critical-css-coverage.php':'996c3099cb949df4471819fb72fc20e0267c8ad6c857e8b86c137145b91ecd0d',
    '422-mad4b-public-critical-css-runtime.php':'3888a4d813b66451040b92f73eaad003590060d3e2e253998a833b728d849313',
    '422-mad4b-public-critical-css-v2-consumer.php':'09c7eb04df1e1dad4767124061a32a2667d099e4b2b85cad03c8700d55deeb9c',
}
RUNTIME_NAME='422-mad4b-public-critical-css-runtime.php'
CONSUMER_NAME='422-mad4b-public-critical-css-v2-consumer.php'
COVERAGE_NAME='421-mad4b-public-critical-css-coverage.php'

def observed_worker_files(site,wp,names):
    return renderer_owner.observe_local_runtime(CONFIG,site,wp,names)

def worker_owner(site,wp):
    files=observed_worker_files(site,wp,[COVERAGE_NAME,RUNTIME_NAME])
    roles={role for name,path in files.items() for role,prefix in renderer_owner.PREFIXES.items()
           if path==wp/(prefix+name)}
    if len(roles)!=1:raise ValueError('SOURCE_MIXED_RUNTIME_OWNERS')
    role=roles.pop()
    if role=='native':
        files=observed_worker_files(site,wp,list(NATIVE_PLATFORM_RELEASE))
        if any(files[n]!=wp/(renderer_owner.PREFIXES['native']+n)
               or hashlib.sha256(files[n].read_bytes()).hexdigest()!=digest
               for n,digest in NATIVE_PLATFORM_RELEASE.items()):
            raise ValueError('SOURCE_NATIVE_PLATFORM_RELEASE_DRIFT')
    return role,files

def graph_source_release_matches(site,wp,*,files=None):
    if site!='source' or wp!=CONFIG[site][2] or wp.is_symlink():return False
    try:
        files=files if files is not None else observed_worker_files(site,wp,list(GRAPH_SOURCE_RELEASE))
        return all(files[name]==wp/'mu-plugins'/name and
                   hashlib.sha256(files[name].read_bytes()).hexdigest()==expected
                   for name,expected in GRAPH_SOURCE_RELEASE.items())
    except (ValueError,OSError,KeyError,subprocess.SubprocessError):
        return False

def approved_native_runtime_sha(site,wp):
    """Exact original Git 421/422 parity shared by runner and registry.

    Source Staging 422 has one independently attested immutable source
    release SHA. Wayfatours 421/422 and Source 421 remain byte-equal to
    the original central checkout. No runtime can authorize itself merely
    by matching its own current or arbitrary installed bytes.
    """
    if site not in CONFIG or wp!=CONFIG[site][2] or wp.is_symlink():
        raise ValueError('SOURCE_NATIVE_COMPONENT_COMPANY_ROOT_MISMATCH')
    role,files=worker_owner(site,wp)
    if role=='native':return NATIVE_PLATFORM_RELEASE[RUNTIME_NAME]
    if graph_source_release_matches(site,wp):
        return GRAPH_SOURCE_RELEASE['422-mad4b-public-critical-css-runtime.php']
    approved_stage_422='254c382bb96faadda2510d75501107ac73ae80673093dd3c0a47a5f63f7f2ff6'
    # Explicitly approved source-sha pair. A locally edited or partially
    # installed v2 file cannot impersonate this pair.
    released_v2_pairs={
        'source':('13e98efebaef87918d38c1d5be30bd6cf45c9f40c0e3264a31beca79b4663a36',
                  '249083d5aa0124ea1280a88f5062945cdff2885eca63b36ba5c66682b0faf3d1'),
        'wayfa':('597a31f0ea962d2700ead68f9856596727a4e07055650705f52ba57bbaf11119',
                 '249083d5aa0124ea1280a88f5062945cdff2885eca63b36ba5c66682b0faf3d1')}
    released_v2_422,released_v2_consumer=released_v2_pairs[site]
    # Current original Git release at PR #989, first-party PHP V2
    # runtime/consumer pair validated against an immutable repository tree.
    # Preserve the legacy pairs for older host rollback receipts.
    current_git_release=('13e98efebaef87918d38c1d5be30bd6cf45c9f40c0e3264a31beca79b4663a36',
                         '249083d5aa0124ea1280a88f5062945cdff2885eca63b36ba5c66682b0faf3d1')

    # Two *exact* first-party 421 releases: original rollback + source-backed
    # batched menu-write event version. Both retain identical route and
    # taxonomy invalidation; no 422 runtime or consumer SHA is changed.
    approved_421_sha={
      'ae7936c7ad09b059375e1960d4c59144af0b4325933db34bcfa63c26e49233bb',
      '78be6cfeeff27fbf5c336372cf1bd59fc939955d0fc41777fb2d6e1c62209bf4',
      '010b0af3c27d605f5cba2e64d7a0b84c33692b1e7c44881bf06a794c6d6f40f8',
      '8779fa2cf78c2edb2654216284f19241777be92087bbb247804e454ef461c1c7',
      '204c0c0e353c03912d86f68ef1ef02c5a9c0160f07df3946f9781589bed4c881'}

    # Immutable original source Git objects, verified against GitHub.
    # Previously this trusted branch's 421/422 bytes via an ephemeral
    # /worktrees/pr814-* checkout. Worktree GC is NOT source drift.
    # The SHA256 pins below match first-party Git blobs ec5f8cf... (421)
    # and 760d254... (original 422). No dynamic observed-live SHA grant.
    approved_original_sha=runtime_identity.ORIGINAL_RELEASE

    # Both new 421 and new 422 must be installed as one Git-pinned pair.
    # Old exact 421/422 versions are independently supported for rollback.
    new_421_pair={'8779fa2cf78c2edb2654216284f19241777be92087bbb247804e454ef461c1c7','204c0c0e353c03912d86f68ef1ef02c5a9c0160f07df3946f9781589bed4c881'}
    new_422='f68813a57f02cd607864fcb9708c753ec2fd9c1694b2e6c8324588871d953c5f'
    installed_421=None
    runtime=None
    for name in ['421-mad4b-public-critical-css-coverage.php',
                 '422-mad4b-public-critical-css-runtime.php']:
        live=files[name]
        if live.is_symlink() or not live.is_file():
            raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:'+name)
        blob=live.read_bytes()
        actual_sha=hashlib.sha256(blob).hexdigest()
        if name=='422-mad4b-public-critical-css-runtime.php' and actual_sha in (released_v2_422,current_git_release[0]):
            companion=observed_worker_files(site,wp,[CONSUMER_NAME])[CONSUMER_NAME]
            if companion!=wp/'mu-plugins'/CONSUMER_NAME:raise ValueError('SOURCE_MIXED_RUNTIME_OWNERS')
            expected_companion=(new_422 if installed_421 in new_421_pair else
                                current_git_release[1] if actual_sha==current_git_release[0]
                                else released_v2_consumer)
            if (companion.is_symlink() or not companion.is_file() or
                hashlib.sha256(companion.read_bytes()).hexdigest()!=expected_companion):
                raise ValueError('MULTI_CSS_V2_RUNTIME_COMPANION_PAIR_DRIFT')
        elif site=='source' and name=='422-mad4b-public-critical-css-runtime.php':
            if actual_sha!=approved_stage_422:
                raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:'+name)
        elif name=='421-mad4b-public-critical-css-coverage.php':
            if actual_sha not in approved_421_sha:
                raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:'+name)
            installed_421=actual_sha
        else:
            if actual_sha!=approved_original_sha.get(name):
                raise ValueError('SOURCE_LIVE_NATIVE_COMPONENT_DRIFT:'+name)
        if name=='422-mad4b-public-critical-css-runtime.php':
            runtime=hashlib.sha256(blob).hexdigest()
    if not runtime:raise ValueError('SOURCE_NATIVE_RUNTIME_HASH_UNAVAILABLE')
    return runtime

def approved_v2_consumer_sha(site,wp,runtime_sha):
    if site not in CONFIG or wp!=CONFIG[site][2] or wp.is_symlink():
        raise ValueError('MULTI_CSS_V2_COMPANY_ROOT_UNTRUSTED')
    role,files=worker_owner(site,wp)
    if hashlib.sha256(files[RUNTIME_NAME].read_bytes()).hexdigest()!=runtime_sha:
        raise ValueError('MULTI_CSS_V2_RUNTIME_CHANGED')
    if role=='native':return NATIVE_PLATFORM_RELEASE[CONSUMER_NAME]
    if runtime_sha==GRAPH_SOURCE_RELEASE['422-mad4b-public-critical-css-runtime.php']:
        if not graph_source_release_matches(site,wp):
            raise ValueError('MULTI_CSS_V2_GRAPH_RELEASE_PAIR_DRIFT')
        return GRAPH_SOURCE_RELEASE['422-mad4b-public-critical-css-v2-consumer.php']
    approved_pairs={
        'source':('13e98efebaef87918d38c1d5be30bd6cf45c9f40c0e3264a31beca79b4663a36',
                  '249083d5aa0124ea1280a88f5062945cdff2885eca63b36ba5c66682b0faf3d1'),
        'wayfa':('597a31f0ea962d2700ead68f9856596727a4e07055650705f52ba57bbaf11119',
                 '249083d5aa0124ea1280a88f5062945cdff2885eca63b36ba5c66682b0faf3d1')}
    released_runtime,approved=approved_pairs[site]
    current_git_release=('13e98efebaef87918d38c1d5be30bd6cf45c9f40c0e3264a31beca79b4663a36',
                         '249083d5aa0124ea1280a88f5062945cdff2885eca63b36ba5c66682b0faf3d1')
    if runtime_sha==current_git_release[0]:
        approved=current_git_release[1]
    elif runtime_sha!=released_runtime:
        return None
    source421=files[COVERAGE_NAME]
    if source421.is_symlink() or not source421.is_file():
        raise ValueError('MULTI_CSS_V2_MISSING_421_BOUNDED_SOURCE_PROOF')
    if hashlib.sha256(source421.read_bytes()).hexdigest() in (
         '8779fa2cf78c2edb2654216284f19241777be92087bbb247804e454ef461c1c7','204c0c0e353c03912d86f68ef1ef02c5a9c0160f07df3946f9781589bed4c881'):
        approved='f68813a57f02cd607864fcb9708c753ec2fd9c1694b2e6c8324588871d953c5f'
    companion=observed_worker_files(site,wp,[CONSUMER_NAME])[CONSUMER_NAME]
    if companion!=wp/'mu-plugins'/CONSUMER_NAME:raise ValueError('SOURCE_MIXED_RUNTIME_OWNERS')
    if (companion.is_symlink() or not companion.is_file()
        or hashlib.sha256(companion.read_bytes()).hexdigest()!=approved):
        raise ValueError('MULTI_CSS_V2_COMPANION_RELEASE_SHA_UNAPPROVED')
    return approved

def qa_policy_sha():
    # Exact deployed original Chromium QA code, never a user-supplied key.
    # Invalidating negative attempts never publishes a public certificate.
    digest=hashlib.sha256(b'mad4b-public-css-qa-implementation-v1\x00')
    for name in ('verify.js','performance-policy.js','performance-policy.json','verify-native-ordered-critical.js',
                 'lcp-observation-window.js'):
        p=TOOLS/'tools'/name
        if p.is_symlink() or not p.is_file():
            raise ValueError('QA_VERIFIER_TOOL_MISSING_OR_SYMLINK:'+name)
        digest.update(name.encode()+b'\x00'+p.read_bytes()+b'\x00')
    return digest.hexdigest()

def dependency_report(root):
    """Read-only inventory of the recorded direct dependencies, not authority."""
    root=Path(root)
    inventory=json.loads((root/'site-owned-runner-direct-dependencies.json').read_text())
    if inventory.get('contract')!='mad4b.site-owned-renderer.direct-dependency-observation.v1':
        raise ValueError('RENDERER_DEPENDENCY_INVENTORY_INVALID')
    paths=set()
    for row in inventory['dependencies']:
        name=row['dependency']
        if not isinstance(name,str) or not re.fullmatch(r'(?:tools/)?[a-zA-Z0-9_-]+[.](?:py|js|sh)',name):
            raise ValueError('RENDERER_DEPENDENCY_PATH_INVALID')
        paths.add(name)
    present=[];missing=[]
    for name in sorted(paths):
        path=root/name
        valid=path.is_file() and not path.is_symlink() and path.stat().st_size>0
        if path.parent!=root and path.parent.is_symlink():valid=False
        (present if valid else missing).append(name)
    return {'contract':'mad4b.renderer.direct-dependency-report.v1',
            'present':present,'missing':missing,'direct_total':len(paths),
            'direct_complete':not missing,'recursive_complete':False,
            'deployment_ready':False}

def check_discovery_dependencies(root):
    # These are unconditional imports in the source-family discovery phase.
    # Do not block independent discovery just because browser tools are absent.
    names=('public-source-families.py','public-route-live-css-drift.py','public-template-variant-index.py','public-v2-family-canary.py')
    unavailable=[]
    for name in names:
        path=Path(root)/name
        if not path.is_file() or path.is_symlink() or not path.stat().st_size:unavailable.append(name)
    if unavailable:raise ValueError('RENDERER_DISCOVERY_DEPENDENCIES_MISSING:'+','.join(unavailable))

def run_core(site,bulk_route_key=None,publish_only=False):
    if site not in CONFIG:raise ValueError('UNKNOWN_COMPANY')
    host,php,wp,env=CONFIG[site]
    check_discovery_dependencies(TOOLS)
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
    # Shared exact first-party runtime admission; refresh registry uses
    # the same source-release identity and cannot diverge from this runner.
    verified_runtime_sha=approved_native_runtime_sha(site,wp)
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
    state['runtime_sha']=verified_runtime_sha
    consumer_sha=approved_v2_consumer_sha(site,wp,verified_runtime_sha)
    if consumer_sha:state['consumer_v2_sha']=consumer_sha
    # The optional browser verifier is NOT an activation authority for
    # the native template policy. If unavailable, keep policy discovery
    # active and defer only further expensive browser measurement.
    qa_available=True
    try:state['qa_policy_sha']=qa_policy_sha()
    except (OSError,ValueError) as exc:
        print('OBSERVE_CHROMIUM_QA_UNAVAILABLE_POLICY_REMAINS_ACTIVE',
              site,str(exc)[:150],flush=True)
        state['qa_policy_sha']='unavailable'
        qa_available=False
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
    current_ledger=family.queue.read_ledger(ledger,site)
    # One bounded, no-cookie, content-addressed source CSS audit in each
    # already admitted browser window. This repairs a certified route when
    # LiteSpeed rewrites a real CSS bundle without changing post/global
    # generations. It never bypasses independent Chromium QA or WCML scope.
    drift_spec=importlib.util.spec_from_file_location(
        'native_live_css_drift',TOOLS/'public-route-live-css-drift.py')
    drift_mod=importlib.util.module_from_spec(drift_spec)
    drift_spec.loader.exec_module(drift_mod)
    try:
        drift=drift_mod.scan(site,listing,state,current_ledger,wp,family,
            base/'live-css-drift-scan-cursor.json',count=4)
    except (OSError,ValueError,KeyError,TypeError) as exc:
        print('HOLD_PUBLIC_CCSS_DRIFT_AUDIT',site,str(exc)[:140],flush=True)
        drift=None
    selected_ledger_path=ledger
    report_ledger=current_ledger
    if drift:
        report_ledger=drift_mod.select_verified_repair(current_ledger,drift)
        selected_ledger_path=jobdir/'verified-asset-drift-selection-ledger.json'
        family.queue.atom(selected_ledger_path,report_ledger)
        if drift.get('drift_kind')=='elementor_doc_fingerprint':
            # Original 422 document-graph drift proof is independent of a
            # LiteSpeed asset filename. Logging must not require CSS keys
            # that this original authenticated proof does not contain.
            print('PUBLIC_CCSS_LIVE_DOCUMENT_GRAPH_DRIFT',site,drift['path'],
                  drift['expected_doc_sha'],drift['observed_doc_sha'],flush=True)
        else:
            # Exact original CSS asset drift still reports both filenames.
            print('PUBLIC_CCSS_LIVE_ASSET_DRIFT',site,drift['path'],
                  drift['expected_css_file'],drift['css_file'],flush=True)
    # Template policies apply at native source discovery. Chromium QA is
    # separate evidence of display/interaction quality; it must not decide
    # whether the template policy or variant index is activated.
    v_spec=importlib.util.spec_from_file_location(
        'original_template_variant_index',TOOLS/'public-template-variant-index.py')
    variants=importlib.util.module_from_spec(v_spec)
    v_spec.loader.exec_module(variants)
    vpath=base/'template-variant-index.json'
    try:
        index=variants.refresh_file(
            site,listing,state,report_ledger,wp,family,vpath,budget=4)
    except (BlockingIOError,ValueError,OSError,KeyError,TypeError) as exc:
        print('OBSERVE_TEMPLATE_HTML_NONBLOCKING',site,str(exc)[:120],flush=True)
        try:index=variants.read(vpath,site)
        except (ValueError,OSError,KeyError,TypeError):index=variants.empty(site)
    report=family.build(site,listing,state,report_ledger,wp,variant_index=index)
    report['refreshed_at_utc']=time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())
    family.queue.atom(base/'source-families-latest.json',report)
    preferred=family.plan_next_css_issuance(
        report,int(report_ledger.get('scheduler_sequence',0)),
        drift['route_key'] if drift else None)
    if bulk_route_key is not None:
        # A bulk route is only a proposal from a first-party WPML catalog;
        # the original queue 'select' independently verifies it.
        if not isinstance(bulk_route_key,str) or not re.fullmatch('[a-f0-9]{64}',bulk_route_key):
            raise ValueError('invalid-bulk-route-key')
        preferred=bulk_route_key
    if not qa_available:
        print('POLICY_ACTIVE_BROWSER_EVIDENCE_DEFERRED',site,
              report['source_groups_total'],flush=True)
        return
    print('PUBLIC_CCSS_SOURCE_FAMILIES',site,'total',report['source_groups_total'],
        'qualified',report['source_canary_qualified_groups'],
        'next',preferred[:12] if preferred else 'none',flush=True)
    if not preferred:
        print('READY_PUBLIC_CCSS_SOURCE_FAMILIES',site,
              'NO_UNPROVEN_TEMPLATE_CANARY_ELIGIBLE_NATIVE_PAGE_FALLBACKS_REMAIN')
        return
    run(['python3',str(TOOLS/'public-route-queue.py'),'select',site,
        str(catfile),str(statefile),str(selected_ledger_path),str(jobfile),preferred])
    job=json.loads(jobfile.read_text())
    route=job['route']
    if route is None:
        print('READY_PUBLIC_CCSS_QUEUE_EMPTY',site,len(listing['routes']));return
    print('PUBLIC_CCSS_SELECTED',site,route['language'],route['type'],route['path'])
    # An original public ticket and a bulk ticket can propose the same route
    # on different Cron wakes. Pending post-release QA owns that route until
    # its exact source-bound CAS result is independently recorded; never
    # overwrite a six-hour provisional cert while its QA is outstanding.
    for old_dir in base.iterdir():
        if (not old_dir.is_dir() or old_dir.is_symlink()
            or not re.fullmatch(r'20[0-9]{6}T[0-9]{6}Z',old_dir.name)
            or (old_dir/'bulk-complete.json').exists()):
            continue
        for token_name in ('bulk-pending.json','bulk-intent.json'):
            marker=old_dir/token_name
            if marker.is_symlink() or not marker.is_file() or marker.stat().st_size>8192:
                continue
            try:
                token=json.loads(marker.read_text())
            except (OSError,ValueError,json.JSONDecodeError):
                continue
            if (token.get('site')==site and token.get('host')==host
                and token.get('route_key')==route['route_key']):
                # An intent alone is NOT a publication. Require the actual
                # exact-market 422 pending certificate to exist with the
                # same original source SHA before deferring another issuer.
                market=token.get('market_country');currency=token.get('currency')
                if (not isinstance(market,str) or not isinstance(currency,str)
                    or not re.fullmatch('[a-zA-Z]{2}|static|base',market)
                    or not re.fullmatch('[A-Z]{3}|NONE',currency)):
                    continue
                certkey=hashlib.sha256((host+'|'+route['language']+'|'
                    +route['path']+'|'+market+'|'+currency).encode()).hexdigest()
                certpath=wp/'mad4b-public-critical-css-v1/certs-v2'/(certkey+'.json')
                if (certpath.is_symlink() or not certpath.is_file()
                    or certpath.stat().st_size>2000000):
                    continue
                try:active=json.loads(certpath.read_text())
                except (ValueError,OSError,json.JSONDecodeError):continue
                if (active.get('status')!='released_pending_qa'
                    or active.get('source_manifest_sha256')!=token.get('manifest_sha256')
                    or active.get('host')!=host or active.get('path')!=route['path']
                    or active.get('language')!=route['language']
                    or active.get('market_country')!=market
                    or active.get('currency')!=currency):
                    continue
                print('BULK_CCSS_ROUTE_PENDING_POST_RELEASE_QA',site,
                      route['route_key'],route['path'],flush=True)
                return
    def record(result,listing_hint=None):
        args=['python3',str(TOOLS/'public-route-queue.py'),'record',site,
              str(catfile),str(statefile),str(ledger),str(jobfile),result]
        if listing_hint:args.append(listing_hint)
        print(run(args,timeout=25))
        if result=='certified':
            try:
                updated=family.rollup_after_certified_event(
                    site,listing,state,ledger,wp,route,index,
                    base/'source-families-latest.json')
                print('SOURCE_FAMILY_AFTER_CERTIFIED_REFRESH',site,
                      'families',updated['families'],
                      'qualified',updated['qualified'],
                      'current',updated['current'],flush=True)
            except (OSError,ValueError,TypeError,KeyError) as exc:
                # The original certificate and WordPress ACK remain governed
                # independently. A read-only dashboard refresh is never
                # a reason to roll back an already verified CSS release.
                print('OBSERVE_FAMILY_POST_CERT_REFRESH_DEFERRED',site,
                      str(exc)[:130],flush=True)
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
    # Optional source-token handshake with the EXISTING management queue.
    # Snapshot before Chromium; never allow a newer edit to inherit QA
    # performed on old content. This does not execute its own CSS task.
    management_ticket=management_revision_snapshot(php,jobpath)
    # Before any new Chromium work, ask the real WP 422 Consumer whether
    # an existing V2 cert is still valid after a bounded unrelated update.
    # Bypass the shared FastCGI representation. A cached HIT is NEVER proof.
    if state.get('consumer_v2_sha'):
        try:
            print(run(['python3',str(TOOLS/'public-v2-existing-readback.py'),
                site,str(wp),str(catfile),str(jobdir/'route.json'),
                str(statefile),str(jobdir/'v2-existing-readback.json')],timeout=32))
            graph_source_pair(php,host,env,route,graph_before)
            prior_proof=json.loads((jobdir/'v2-existing-readback.json').read_text())
            record('certified','listing' if prior_proof['depends_on_listing'] else 'no-listing')
            print('CERTIFIED_PUBLIC_CCSS',site,lang,jobpath,
                  'V2_VERIFIED_REUSED_NO_BROWSER',flush=True)
            acknowledge_management_certified(php,jobpath,management_ticket)
            return
        except (subprocess.CalledProcessError,subprocess.TimeoutExpired,
                ValueError,OSError) as exc:
            print('V2_PUBLIC_CERT_NEEDS_FRESH_SOURCE',site,lang,jobpath,
                  str(exc)[:180],flush=True)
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
            resume_file=jobdir/'resume-site.json'
            jsonsave(resume_file,{**state,**graph_source_pair(php,host,env,route,graph_before)})
            print(run(['python3',str(TOOLS/'public-route-resume.py'),
                       site,str(wp),str(catfile),str(jobdir/'route.json'),
                       str(resume_file),str(resdir/(lang+'.headers')),
                       str(resdir/(lang+'.html')),str(proofout)],timeout=25))
            # Resume has the same original source/QA revision gate as
            # fresh certification. Include *all* admitted synthetic
            # fields from initial capture before comparing revisions.
            fresh_state=obs(php,host,env)
            fresh_state['runtime_sha']=approved_native_runtime_sha(site,wp)
            companion_sha=approved_v2_consumer_sha(site,wp,fresh_state['runtime_sha'])
            if companion_sha:fresh_state['consumer_v2_sha']=companion_sha
            fresh_state['qa_policy_sha']=qa_policy_sha()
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
    # Source-only ordered CSS admission is bounded to the current native
    # WP-CLI route, host and company filesystem. It is a nonblocking private
    # compiler receipt; it NEVER makes a public route READY, invalidates an
    # installed certificate, runs a second Chromium job, or purges FastCGI.
    # The existing route/currency/browser gates remain authoritative until
    # the multi-asset delivery contract is independently released.
    try:
        source_only=run(['python3',str(TOOLS/'public-css-manifest-observer.py'),
             str(catfile),str(jobdir/'route.json'),str(wp),str(jobdir)],
             timeout=28,env={**os.environ,'MAD4B_EXPECTED_SITE_HOST':host,
                 'MAD4B_FAMILY_PREPARED_SOURCE':'1' if publish_only else '0',
                 'MAD4B_FAMILY_PREPARED_EPOCH':str(state['css_epoch']),
                 'MAD4B_FAMILY_PREPARED_RUNTIME_SHA':str(state['runtime_sha']),
                 'MAD4B_FAMILY_PREPARED_CONSUMER_SHA':str(state.get('consumer_v2_sha',''))})
        print(source_only)
        receipts=[line.removeprefix('MULTICSS_SOURCE_ONLY ')
                  for line in source_only.splitlines()
                  if line.startswith('MULTICSS_SOURCE_ONLY ')]
        if len(receipts)!=1:
            raise ValueError('multi-css-source-report-missing')
        observed=json.loads(receipts[0])
        if (observed.get('contract')!='mad4b.public-css.manifest-observer.v1'
            or observed.get('host')!=host
            or observed.get('path')!=route['path']
            or observed.get('route_key')!=route['route_key']
            or observed.get('decision')!='awaiting_multi_css_route_qa'):
            raise ValueError('multi-css-source-receipt-identity-drift')
        if observed.get('css_files',0)>1:
            # The legacy Capture/QA only measures a single LiteSpeed
            # stylesheet. It cannot prove other synchronously loaded CSS.
            # Never let that partial proof publish READY for this route.
            print('MULTICSS_ROUTE_QUALITY_AWAITING',site,lang,jobpath,
                  'files',observed['css_files'],
                  'slots',observed['cascade_slots'],flush=True)
            # Existing CPU/Chrome guard and one original route job own this
            # bounded, sequential QA. Explicit opt-in admits evidence
            # generation, NEVER public promotion or FastCGI invalidation.
            release_first=os.environ.get('MAD4B_MULTI_CSS_V2_RELEASE_FIRST')=='1'
            if release_first or os.environ.get('MAD4B_MULTI_CSS_SOURCE_QA','0')=='1':
                issued_before_qa=False
                release_promoted=False
                release_args=None
                try:
                    browser(route,wp,host,env,'capture-ordered-critical.js',
                      jobdir/'ordered-critical-capture.log',{},limit=390)
                    # A first-party cached HTML body may contain an outdated
                    # Elementor popup/document graph while the live 422
                    # WordPress source has a new graph. Never issue a pending
                    # certificate based on stale cached source: prove the
                    # exact current, no-store original before release-first.
                    try:
                        print(run(['python3',str(TOOLS/'public-source-stability-before-release.py'),
                            str(catfile),str(jobdir/'route.json'),str(wp),
                            str(jobdir)],timeout=34))
                    except subprocess.CalledProcessError as origin_exc:
                        # Keep the *exact* fail-closed reason inside the
                        # root-private native worker log. Never publish
                        # the invalid candidate or issue a WordPress ACK.
                        reason=(origin_exc.stderr or '').strip()[-180:]
                        print('PUBLIC_SOURCE_PRE_RELEASE_HOLD',site,
                              route['path'],reason,flush=True)
                        raise
                    if release_first:
                        # Release the exact source/market-bound candidate
                        # to WordPress BEFORE performance QA, using the V2
                        # consumer's existing 6-hour provisional lease.
                        # The provisional HTML is strictly no-store; ordinary
                        # native CSS remains the fallback on expiry or error.
                        # The original full five-width browser QA runs AFTER
                        # this public release and can revert this exact route.
                        if (os.environ.get('MAD4B_MULTI_CSS_V2_PUBLISH')!='1'
                            or os.environ.get('MAD4B_MULTI_CSS_V2_RELEASE_APPROVED')!='1'):
                            raise ValueError('release-first-publisher-opt-in-missing')
                        fresh=obs(php,host,env)
                        fresh['runtime_sha']=approved_native_runtime_sha(site,wp)
                        companion=approved_v2_consumer_sha(site,wp,fresh['runtime_sha'])
                        if companion:fresh['consumer_v2_sha']=companion
                        fresh['qa_policy_sha']=qa_policy_sha()
                        current=next((x for x in catalog(php,host)['routes']
                            if x['route_key']==route['route_key']),None)
                        if fresh!=state or current!=route or not fresh.get('consumer_v2_sha'):
                            raise ValueError('MULTICSS_SOURCE_CHANGED_BEFORE_RELEASE')
                        market=observed['market_country'];currency=observed['currency']
                        measured={**state,'market_country':market,'currency':currency}
                        measured.update(graph_source_pair(php,host,env,route,graph_before))
                        jsonsave(jobdir/'measured-site-v2.json',measured)
                        release_args=['python3',str(TOOLS/'public-ordered-critical-certificate-v2.py'),
                            str(catfile),str(jobdir/'route.json'),str(jobdir/'measured-site-v2.json'),
                            str(jobdir),str(wp),
                            str(observed_worker_files(site,wp,[RUNTIME_NAME])[RUNTIME_NAME]),
                            str(observed_worker_files(site,wp,[CONSUMER_NAME])[CONSUMER_NAME])]
                        if publish_only:
                            # A durable intent precedes the publisher's CAS
                            # write. A crash between publish and pending is
                            # recovered only by matching the actual 422 cert.
                            jsonsave(jobdir/'bulk-intent.json',{
                                'contract':'mad4b.css.v2.bulk.intent.v1',
                                'site':site,'host':host,'route_key':route['route_key'],
                                'path':route['path'],'language':lang,
                                'jobdir':str(jobdir),'market_country':market,
                                'currency':currency,
                                'manifest_sha256':observed['manifest_sha256']})
                        print(run(release_args+['release'],timeout=35))
                        issued_before_qa=True
                        # Existing cached Native HTML must not hide the
                        # public provisional release. Invalidate only the
                        # exact registered WPML route, NEVER all FastCGI
                        # and NEVER a guessed market/currency cache key.
                        print(run(['python3',str(TOOLS/'public-route-cache-release.py'),
                            'before_capture',site,str(wp),str(catfile),
                            str(jobdir/'route.json'),'-',
                            str(jobdir/'v2-provisional-route-cache-refresh.json'),php],timeout=80))
                        print('MULTICSS_V2_PUBLIC_PENDING_POST_QA',site,
                              lang,route['path'],'LEASE_6H_NO_STORE',flush=True)
                        if publish_only:
                            # Durable root-private post-release QA ticket.
                            # Public certificate is already atomically
                            # published by the original 422 issuer.
                            pending={
                              'contract':'mad4b.css.v2.bulk.pending.v1',
                              'site':site,'host':host,'route_key':route['route_key'],
                              'path':route['path'],'language':lang,
                              'jobdir':str(jobdir),
                              'market_country':market,'currency':currency,
                              'manifest_sha256':observed['manifest_sha256'],
                              'released_at':int(time.time()),
                              'state':'pending_qa'}
                            jsonsave(jobdir/'bulk-pending.json',pending)
                            print('BULK_CCSS_RELEASED',site,route['route_key'],
                                  lang,route['path'],'POST_RELEASE_QA_QUEUED',flush=True)
                            return
                        # Browser layout/performance QA is now post-release.
                        # A failure revokes this provisional route and
                        # restores the original Native CSS presentation.
                    # Post-release QA begins only after publish above.
                    browser(route,wp,host,env,'verify-ordered-css.js',
                      jobdir/'ordered-full-cascade-qa.log',
                      {'MAD4B_WIDTHS':'320,390,414,767,768'},limit=260)
                    browser(route,wp,host,env,'verify-native-ordered-critical.js',
                      jobdir/'ordered-native-performance.log',{},limit=880)
                    result=run(['python3',str(TOOLS/'public-ordered-critical-admission.py'),
                                str(jobdir)],timeout=20)
                    print(result)
                    receipts=[line.removeprefix('ORDERED_CRITICAL_ADMISSION ')
                        for line in result.splitlines()
                        if line.startswith('ORDERED_CRITICAL_ADMISSION ')]
                    if len(receipts)!=1:raise ValueError('MULTICSS_ADMISSION_RECEIPT_MISSING')
                    admitted=json.loads(receipts[0])
                    if issued_before_qa:
                        if (admitted.get('decision')!='qualified_for_delivery_review'
                            or admitted.get('source_manifest_sha256')!=observed['manifest_sha256']):
                            print(run(release_args+['revert'],timeout=30))
                            issued_before_qa=False
                            print(run(['python3',str(TOOLS/'public-route-cache-release.py'),
                                'before_capture',site,str(wp),str(catfile),
                                str(jobdir/'route.json'),'-',
                                str(jobdir/'v2-failed-postqa-route-cache-refresh.json'),php],timeout=80))
                            # The original 421/422 market-bound consumer remains
                            # Native CSS. Two independently measured *full*
                            # V2 LCP-only failures are needed before the
                            # original queue can prefer Native permanently
                            # for this exact source/dependency/QA fingerprint.
                            # No partial, interaction-failed or source-drift
                            # evidence may take this fast path.
                            import importlib.util
                            negspec=importlib.util.spec_from_file_location(
                                'bounded_v2_lcp_nonbenefit',
                                TOOLS/'public-v2-negative-performance.py')
                            negmod=importlib.util.module_from_spec(negspec)
                            negspec.loader.exec_module(negmod)
                            negative_qa=json.loads((jobdir/'ordered-native-critical-qa.json').read_text())
                            if negmod.is_v2_lcp_negative_candidate(admitted,negative_qa):
                                current_state=obs(php,host,env)
                                current_state['runtime_sha']=approved_native_runtime_sha(site,wp)
                                still_enrolled=approved_v2_consumer_sha(
                                    site,wp,current_state['runtime_sha'])
                                if still_enrolled:current_state['consumer_v2_sha']=still_enrolled
                                current_state['qa_policy_sha']=qa_policy_sha()
                                latest_route=next((r for r in catalog(php,host)['routes']
                                                   if r['route_key']==route['route_key']),None)
                                if current_state==state and latest_route==route:
                                    depends=bool(route.get('source_listing_dependency'))
                                    record('native_candidate',
                                           'listing' if depends else 'no-listing')
                                    print('V2_NATIVE_LCP_NONBENEFIT_MEASURED',site,lang,
                                          jobpath,'PENDING_INDEPENDENT_CONFIRMATION',
                                          flush=True)
                                    return
                            raise ValueError('MULTICSS_POST_RELEASE_QA_FAILED_AND_REVERTED')
                        # Re-check current WPML/market/runtime generations AFTER
                        # browser QA. This is post-release invalidation, never
                        # a blocker to initial source-bound publication.
                        fresh=obs(php,host,env)
                        fresh['runtime_sha']=approved_native_runtime_sha(site,wp)
                        latest_consumer=approved_v2_consumer_sha(site,wp,fresh['runtime_sha'])
                        if latest_consumer:fresh['consumer_v2_sha']=latest_consumer
                        fresh['qa_policy_sha']=qa_policy_sha()
                        current=next((x for x in catalog(php,host)['routes']
                            if x['route_key']==route['route_key']),None)
                        if fresh!=state or current!=route:
                            raise ValueError('POST_RELEASE_WP_SOURCE_REVISION_CHANGED')
                        post_state=graph_postrelease_state(measured,php,host,env,route)
                        post_file=jobdir/'measured-site-v2-postrelease.json'
                        jsonsave(post_file,post_state)
                        verify_args=list(release_args);verify_args[4]=str(post_file)
                        print(run(verify_args+['verify'],timeout=40))
                        release_promoted=True
                        # Certification is distinct from cache delivery. Only
                        # the exactly attested WordPress route is renewed.
                        certkey=hashlib.sha256((host+'|'+lang+'|'+route['path']+'|'
                            +admitted['market_country']+'|'+admitted['currency']).encode()).hexdigest()
                        certpath=wp/'mad4b-public-critical-css-v1/certs-v2'/(certkey+'.json')
                        final=json.loads(certpath.read_text())
                        if (final.get('status')!='certified'
                            or final.get('source_manifest_sha256')!=observed['manifest_sha256']
                            or final.get('consumer_sha')!=state['consumer_v2_sha']
                            or final.get('object_id')!=rid):
                            raise ValueError('POST_RELEASE_PUBLIC_CERT_SOURCE_DRIFT')
                        print(run(['python3',str(TOOLS/'public-route-cache-release.py'),
                            'before_capture',site,str(wp),str(catfile),
                            str(jobdir/'route.json'),'-',
                            str(jobdir/'v2-qualified-cache-refresh.json'),php],timeout=80))
                        # Verify delivered uncacheable origin HTML after QA
                        # promotion, before granting the WordPress queue ACK.
                        if site=='wayfa':
                            print(run(['python3',str(TOOLS/'public-v2-existing-readback.py'),
                                site,str(wp),str(catfile),str(jobdir/'route.json'),
                                str(statefile),str(jobdir/'v2-postqa-origin-readback.json')],timeout=32))
                            verified_http=json.loads((jobdir/'v2-postqa-origin-readback.json').read_text())
                            depends=verified_http['depends_on_listing']
                        else:
                            depends=bool(final['dependencies']['contains_dynamic_listing'])
                        record('certified','listing' if depends else 'no-listing')
                        # The public provisional certificate has been
                        # independently verified and atomically upgraded.
                        # No private staged candidate or QA-first release.
                        print('CERTIFIED_PUBLIC_CCSS',site,lang,route['path'],
                              'V2_POST_RELEASE_VERIFIED',flush=True)
                        return
                    elif (admitted.get('decision')=='qualified_for_delivery_review'
                        and state.get('consumer_v2_sha')):
                        # QA may run several minutes: reverify native WPML,
                        # market-agnostic source revision and explicit release
                        # fingerprint before emitting a new v2 certificate.
                        fresh=obs(php,host,env)
                        fresh['runtime_sha']=approved_native_runtime_sha(site,wp)
                        fresh_consumer=approved_v2_consumer_sha(site,wp,fresh['runtime_sha'])
                        if fresh_consumer:fresh['consumer_v2_sha']=fresh_consumer
                        fresh['qa_policy_sha']=qa_policy_sha()
                        current=next((x for x in catalog(php,host)['routes']
                            if x['route_key']==route['route_key']),None)
                        if fresh!=state or current!=route:
                            raise ValueError('MULTICSS_WP_SOURCE_OR_RUNTIME_CHANGED_DURING_QA')
                        market=admitted['market_country'];currency=admitted['currency']
                        if (market!=observed['market_country']
                            or currency!=observed['currency']):
                            raise ValueError('MULTICSS_MARKET_CONTEXT_CHANGED_IN_QA')
                        measured={**state,'market_country':market,'currency':currency}
                        measured.update(graph_source_pair(php,host,env,route,graph_before))
                        jsonsave(jobdir/'measured-site-v2.json',measured)
                        args=['python3',str(TOOLS/'public-ordered-critical-certificate-v2.py'),
                            str(catfile),str(jobdir/'route.json'),
                            str(jobdir/'measured-site-v2.json'),str(jobdir),
                            str(wp),str(observed_worker_files(site,wp,[RUNTIME_NAME])[RUNTIME_NAME]),
                            str(observed_worker_files(site,wp,[CONSUMER_NAME])[CONSUMER_NAME])]
                        print(run(args+['dryrun'],timeout=24))
                        # Publication is independently owner-/runtime-gated
                        # and is OFF by default. Even a published certificate
                        # does not automatically mark FastCGI READY.
                        if (os.environ.get('MAD4B_MULTI_CSS_V2_PUBLISH')=='1'
                            and os.environ.get('MAD4B_MULTI_CSS_V2_RELEASE_APPROVED')=='1'):
                            print(run(args+['publish'],timeout=35))
                except (subprocess.CalledProcessError,subprocess.TimeoutExpired,
                        ValueError,OSError) as exc:
                    if issued_before_qa and release_args:
                        # A failed post-release browser run must never leave an
                        # unqualified certificate in shared public delivery.
                        try:
                            print(run(release_args+['revoke' if release_promoted else 'revert'],
                                      timeout=30))
                            print(run(['python3',str(TOOLS/'public-route-cache-release.py'),
                                'before_capture',site,str(wp),str(catfile),
                                str(jobdir/'route.json'),'-',
                                str(jobdir/'v2-reverted-cache-refresh.json'),php],timeout=80))
                        except (subprocess.CalledProcessError,subprocess.TimeoutExpired,
                                ValueError,OSError) as rollback_exc:
                            print('MULTICSS_POST_RELEASE_REVERT_DEFERRED',site,
                                  str(rollback_exc)[:160],flush=True)
                    print('HOLD_MULTI_CSS_QUALITY_PROOF',site,lang,jobpath,
                          str(exc)[:220],flush=True)
            record('hold')  # Original queue has no multi-CSS-specific hold enum
            return
    except (subprocess.CalledProcessError,subprocess.TimeoutExpired,OSError,ValueError) as exc:
        print('HOLD_MULTI_CSS_SOURCE_PROOF',site,lang,
              route['route_key'][:12],str(exc)[:130],flush=True)
        # Unknown CSS composition is not evidence for the legacy single-
        # bundle publisher. Preserve native CSS; retry after normal cooldown.
        record('hold','capture_error')
        return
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
                # The independent native-CSS nonbenefit decision must
                # compare the same source/QA release identity as original
                # capture, otherwise legitimate negative evidence is
                # incorrectly converted into a generic QA hold.
                fresh=obs(php,host,env)
                fresh['runtime_sha']=approved_native_runtime_sha(site,wp)
                fresh['qa_policy_sha']=qa_policy_sha()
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
        # The original QA policy is part of the initial snapshot since
        # versioned negative evidence was introduced. Recompute the same
        # admission-bound, fail-closed fields at final readback; otherwise
        # an unchanged page is always misclassified as revision drift.
        # A *real* QA source change while Chromium runs still fails here.
        fresh_state['runtime_sha']=approved_native_runtime_sha(site,wp)
        companion_sha=approved_v2_consumer_sha(site,wp,fresh_state['runtime_sha'])
        if companion_sha:fresh_state['consumer_v2_sha']=companion_sha
        fresh_state['qa_policy_sha']=qa_policy_sha()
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
        fresh_state['runtime_sha']=approved_native_runtime_sha(site,wp)
        companion_sha=approved_v2_consumer_sha(site,wp,fresh_state['runtime_sha'])
        if companion_sha:fresh_state['consumer_v2_sha']=companion_sha
        fresh_state['qa_policy_sha']=qa_policy_sha()
        fresh_catalog=catalog(php,host)
        current=next((r for r in fresh_catalog['routes'] if r['route_key']==route['route_key']),None)
        if fresh_state!=state or current!=route:
            raise ValueError('SOURCE_REVISION_CHANGED_DURING_PUBLIC_READBACK')
        graph_source_pair(php,host,env,route,graph_before)
        record('certified','listing' if proof['depends_on_listings'] else 'no-listing')
        print('CERTIFIED_PUBLIC_CCSS',site,lang,jobpath,'MARKET_CURRENCY_BOUND')
        acknowledge_management_certified(php,jobpath,management_ticket)
    except (subprocess.CalledProcessError,subprocess.TimeoutExpired,
            OSError,ValueError,KeyError,json.JSONDecodeError) as exc:
        no_bundle=optimizer_bundle_missing(jobdir/'capture-index.json',route)
        print('HOLD_PUBLIC_CCSS',site,lang,jobpath,
              'SOURCE_ORIGINAL_CSS_BUNDLE_UNAVAILABLE' if no_bundle else str(exc)[:270])
        try:record('hold','source_css_bundle_unavailable' if no_bundle else None)
        except Exception as ledger_error:print('HOLD_QUEUE_LEDGER',str(ledger_error)[:180])
        # Do not declare service success as proof of a particular page.
def main():
    if sys.argv[1:]==['--dependency-report']:
        print(json.dumps(dependency_report(TOOLS),sort_keys=True));return
    if len(sys.argv)==2:
        run_core(sys.argv[1]);return
    if (len(sys.argv)==4 and sys.argv[2]=='bulk_publish'
        and re.fullmatch('[a-f0-9]{64}',sys.argv[3])):
        run_core(sys.argv[1],bulk_route_key=sys.argv[3],publish_only=True)
        return
    raise ValueError('USAGE: run-public-route.py source|wayfa [bulk_publish routekey]')
if __name__=='__main__':
    try:main()
    except BlockingIOError:print('SKIP_PUBLIC_CCSS_ALREADY_RUNNING')
    except (OSError,ValueError,KeyError,subprocess.CalledProcessError) as e:
        print('HOLD_PUBLIC_CCSS_WORKER',str(e)[:300],file=sys.stderr)
        sys.exit(4)
