#!/usr/bin/env python3
"""Native all-pages certificate publisher: immutable per-route CSS/DOM proof.

No generic 'template-level' or guessed evidence is accepted. A different
WPML route, CSS SHA, Elementor document graph, market or post revision must
be measured and re-certified separately.
"""
import hashlib,json,os,pathlib,re,stat,sys,tempfile,time,subprocess
from pathlib import Path
CONTRACT='mad4b.public-critical-css.route-certificate.v1'
CATALOG='mad4b.public-critical-css.routes.v1'
QA='mad4b.mobile-critical.qa.v1'
CANDIDATE='mad4b.mobile-critical.candidates.v1'
import importlib.util
config_spec=importlib.util.spec_from_file_location("renderer_site_config",Path(__file__).resolve().parent/"renderer-site-config.py")
site_config=importlib.util.module_from_spec(config_spec);config_spec.loader.exec_module(site_config)
# Preserve the existing publication scope; registry alone is not a grant.
PUBLICATION_ROOTS={
    '/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content',
    '/opt/wayfa-rebuild-20261102/site-copy/wp-content',
}
CONFIG=site_config.load_config()
owner_spec=importlib.util.spec_from_file_location('renderer_publisher_owner',Path(__file__).resolve().parent/'renderer-owner-observation.py')
owner=importlib.util.module_from_spec(owner_spec);owner_spec.loader.exec_module(owner)
SITE_ROOT_HOSTS={str(v[2]):v[0] for v in CONFIG.values()}
ALLOWED_HOSTS={SITE_ROOT_HOSTS[r] for r in PUBLICATION_ROOTS if r in SITE_ROOT_HOSTS}

def publication_root_matches(root,host):
    return (str(root) in PUBLICATION_ROOTS and not Path(root).is_symlink()
            and host in ALLOWED_HOSTS and SITE_ROOT_HOSTS.get(str(root))==host)
ALLOWED_PUBLIC={'page','post','tours-and-activities','properties',
                'destinations','tour-types','property-types','tour-categories',
                'category','archive:tours-and-activities','archive:properties'}
TERM_TYPES={'destinations','tour-types','property-types','tour-categories','category'}
VIEWPORTS={320,390,414,767,768}
def sha(b):return hashlib.sha256(b).hexdigest()
def load(file,limit=3_000_000):
    p=Path(file)
    if p.is_symlink() or not p.is_file() or p.stat().st_size>limit:raise ValueError('untrusted-or-absent-evidence')
    return json.loads(p.read_text())
def verify_queried_object(route,html):
    bodymatch=re.search(r'<body[^>]*class=["\x27]([^"\x27]+)',html,re.I)
    classes=set((bodymatch.group(1) if bodymatch else '').split())
    if route['type'].startswith('archive:'):
        expected='post-type-archive-'+route['type'].split(':',1)[1]
        if route['id']!=0 or expected not in classes:
            raise ValueError('source-WP-archive-body-identity-drift')
    else:
        rx=r'(?:^|\s)'+('term' if route['type'] in TERM_TYPES else r'(?:page-id|postid)')+r'-(\d+)(?:\s|$)'
        match=re.search(rx,' '.join(classes))
        if not match or int(match.group(1))!=route['id']:
            raise ValueError('source-WP-queried-object-drift')
    return True

def route_graph_binding(state,route):
    # Optional migration evidence. Missing both preserves the original gates;
    # a supplied observation must be exact and stable across the QA window.
    if 'route_graph_before' not in state and 'route_graph_after' not in state:
        return None
    before=state.get('route_graph_before');after=state.get('route_graph_after')
    if not isinstance(before,dict) or before!=after:
        raise ValueError('route-graph-source-revision-changed')
    if (before.get('contract')!='mad4b.page-dependency.route-revision.v1'
        or before.get('state')!='observed' or before.get('site_host')!=state.get('site_host')
        or before.get('environment')!=state.get('environment')
        or before.get('path')!=route['path'] or before.get('language')!=route['language']
        or before.get('device')!='mobile' or before.get('global_css_epoch')!=state.get('css_epoch')
        or before.get('requires_global_epoch') is not True
        or before.get('selective_reuse_authorized') is not False
        or not re.fullmatch(r'[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}',str(before.get('site_uuid','')))
        or not re.fullmatch(r'[1-9][0-9]*',str(before.get('graph_epoch','')))
        or any(not re.fullmatch(r'[a-f0-9]{64}',str(before.get(key,'')))
               for key in ('qualification_revision','edge_digest'))):
        raise ValueError('route-graph-context-mismatch')
    fields=('contract','site_uuid','site_host','environment','path','language','device',
            'graph_epoch','edge_digest','qualification_revision','global_css_epoch')
    return {k:before[k] for k in fields}

def proof(catalog,route,candidates,qa,source_html,source_headers,site_state,root,*,planned_review=None):
    # Explicit review mode cannot issue a runtime-consumable certificate.
    planned=planned_review is not None
    qa_contract='mad4b.mobile-critical.qa.planned.v1' if planned else QA
    if not planned and ('viewport_plan' in candidates or 'viewport_plan' in qa):
        raise ValueError('planned-evidence-requires-explicit-review')
    host=catalog.get('host')
    if (catalog.get('contract')!=CATALOG or host not in ALLOWED_HOSTS
        or candidates.get('contract')!=CANDIDATE or candidates.get('host')!=host
        or candidates.get('errors') or qa.get('contract')!=qa_contract
        or site_state.get('site_host')!=host or site_state.get('critical_css')!='on'):
        raise ValueError('site-or-evidence-contract-mismatch')
    if route not in catalog.get('routes',[]):raise ValueError('route-missing-from-authenticated-WPML-catalog')
    # Only the exact WP-CLI scoped post revision can issue a CSS proof.
    # Preserve native dependency invalidation for changed content,
    # translated terms, and market-sensitive route sources.
    revision=route.get('revision')
    if not isinstance(revision,int) or isinstance(revision,bool) or revision<0:
        raise ValueError('invalid-source-post-revision')
    runtime_sha=site_state.get('runtime_sha')
    if not isinstance(runtime_sha,str) or not re.fullmatch(r'[a-f0-9]{64}',runtime_sha):
        raise ValueError('missing-or-untrusted-original-runtime-SHA')
    if ('route_generation' in site_state
        and site_state['route_generation']!=revision):
        raise ValueError('conflicting-site-and-route-revision')
    if route['type'] not in ALLOWED_PUBLIC:
        raise ValueError('route-type-not-approved-by-public-css-market-protocol')
    if route['path']=='/' or route['path']==('/'+route['language']+'/'):
        raise ValueError('homepages-already-owned-by-native-home-critical-CSS')
    if planned:
        from_plan=planned_review['plan']
        widths=from_plan['qa_widths'];capture_widths=from_plan['capture_widths']
        cap=from_plan['critical_cap_px'];native=from_plan['native_mobile_breakpoint']
    else:
        widths=[320,390,414,767,768];capture_widths=[320,390,414,768];cap=native=767
    if (len(candidates.get('candidates',[]))!=1
        or len(qa.get('gates',{}))!=1
        or qa.get('tested')!=len(widths) or len(qa.get('results',[]))!=len(widths)):
        raise ValueError('expected-one-route-five-viewport-proofs')
    row=candidates['candidates'][0];lang=route['language']
    if (row.get('resolved_currency')!=site_state.get('currency')
        or row.get('resolved_market')!=site_state.get('market_country')):
        raise ValueError('paired-Chromium-capture-country-and-currency-mismatch')
    if (row['lang']!=lang or row['route']!=route['path']
        or row['page_id']!=route['id']
        or row['device']!='mobile'
        or row['widths']!=capture_widths
        or row['source_bytes']<16000 or row['critical_bytes']<16000
        or row['critical_bytes']>1048576):
        raise ValueError('candidate-route-binding-failed')
    gate=qa['gates'].get(lang,{})
    if (gate.get('decision')!='passed_evidence'
        or gate.get('adaptiveMaxWidth')!=cap or gate.get('cssPriority')!='high'
        or gate.get('fullCssPreload') is not True
        or set(gate.get('widths',[]))!=set(widths)
        or len(gate.get('widths',[]))!=len(widths)
        or any(x['lang']!=lang for x in qa['results'])
        or {r['width'] for r in qa['results']}!=set(widths)
        or any(x['pass'] is not True for x in qa['results'])):
        raise ValueError('paired-Chromium-performance-or-breakpoint-proof-failed')
    headers=source_headers.lower().replace('\r','')
    if not re.search(r'^http/[0-9.]+\s+200\b',headers,re.M):
        raise ValueError('source-HTTP-response-not-200')
    currency_headers=re.findall(r'^x-mad4b-public-ccss-currency:\s*([a-z]{3})\s*$',
        headers,re.M)
    market_headers=re.findall(r'^x-mad4b-public-ccss-market:\s*([a-z]{2}|static|base)\s*$',
        headers,re.M)
    expected_market=site_state.get('market_country')
    if (len(currency_headers)!=1 or len(market_headers)!=1
        or currency_headers[0].upper()!=site_state.get('currency')
        or (market_headers[0].upper() if market_headers[0] not in ['static','base'] else market_headers[0])!=expected_market):
        raise ValueError('server-WCML-country-and-currency-not-bound')
    if (not source_html.count('<body') or 'id="mad4b-public-critical-css-v1"' in source_html
        or 'id="mad4b-critical-css-v1"' in source_html):
        raise ValueError('source-must-be-native-unoptimized-HTML')
    css=list(dict.fromkeys(re.findall(r'/wp-content/litespeed/css/([a-f0-9]{32}\.css)',source_html)))
    if css!=[row['css_file']] or not re.fullmatch(r'[a-f0-9]{32}\.css',row['css_file']):
        raise ValueError('source-CSS-URL-identity-drift')
    verify_queried_object(route,source_html)
    body=source_html[source_html.lower().find('<body'):]
    docs=sorted({int(i) for i in re.findall(r'(?<![a-z0-9_-])elementor-(\d+)\b',body,re.I)})
    docsha=sha(','.join(map(str,docs)).encode())
    if docsha!=row['dom_sha']:raise ValueError('Elementor-document-graph-drift')
    origin=root/'litespeed/css'/row['css_file']
    if not origin.is_file() or origin.is_symlink() or origin.stat().st_size!=row['source_bytes']:
        raise ValueError('origin-CSS-source-not-stable')
    if sha(origin.read_bytes())!=row['source_sha']:
        raise ValueError('origin-CSS-SHA-changed')
    critical_name=row['critical_file']
    if not re.fullmatch(r'[a-f0-9]{64}\.css',critical_name):
        raise ValueError('unsafe-content-addressed-critical-filename')
    if (not isinstance(site_state.get('currency'),str) or
        not re.fullmatch(r'[A-Z]{3}|NONE',site_state['currency'])
        or site_state.get('native_breakpoint')!=native
        or not isinstance(site_state.get('css_epoch'),int)
        or site_state['css_epoch']<=0):
        raise ValueError('unbound-site-currency-or-Elementor-breakpoint')
    if (route['type']=='page' and route['path'].startswith('/wp-')
        or route['language'] not in site_state.get('wpml_languages',[])):
        raise ValueError('untrusted-page-or-removed-language')
    market_sensitive=(route['type'] not in {'page','post'} or
        any(x in body for x in [
        'jet-listing-grid','woocommerce-Price-amount',
        'mad4b-pricing','mad4b-rate','tour-rate','data-price=']))
    if market_sensitive and not (
        expected_market=='base' or
        isinstance(expected_market,str) and re.fullmatch(r'[A-Z]{2}',expected_market)):
        raise ValueError('dynamic-market-pricing-page-requires-a-trusted-country')
    if not market_sensitive and expected_market!='static':
        raise ValueError('static-page-market-proof-category-mismatch')
    if planned:
        reviewed=review_planned_manifest(planned_review['capture'],candidates,qa,route,
            from_plan,planned_review['current_plan'],origin.read_bytes(),planned_review['critical_bytes'])
        if reviewed['host']!=host or site_state.get('breakpoint_digest')!=reviewed['breakpoint_digest']:
            raise ValueError('planned-site-breakpoint-identity-mismatch')
    result={'contract':CONTRACT,'status':'certified','host':host,'path':route['path'],
        'language':lang,'type':route['type'],'object_id':route['id'],
        'market_country':site_state['market_country'],'currency':site_state['currency'],
        'css_epoch':site_state['css_epoch'],'runtime_sha':runtime_sha,
        'native_mobile_breakpoint':native,
        'critical_cap_px':cap,'css_file':row['css_file'],
        'css_sha':row['source_sha'],'critical_file':critical_name,
        'critical_sha':row['critical_sha'],'critical_bytes':row['critical_bytes'],
        'elementor_doc_fingerprint':row['dom_sha'],
        'dependencies':{'global_generation':int(site_state.get('global_generation',0)),
            'route_generation':revision,
            'listing_generation':int(site_state.get('listing_generation',0)),
            'contains_dynamic_listing':market_sensitive},
        'evidence':{'decision':'passed_evidence','viewports':widths,
            'tested':len(widths),'minimum_fcp_gain_ms':min(x['fcpGain'] for x in qa['results']),
            'worst_lcp_reg_ms':max(x['lcpReg'] for x in qa['results']),
            'worst_cls':max(x['variant']['cls'] for x in qa['results']),
            'tested_at':gate.get('testedAt')},
        'certified_at':int(time.time())}
    graph=route_graph_binding(site_state,route)
    if graph is not None:result['route_graph_revision']=graph
    if planned:
        result.pop('certified_at')
        result.update(contract='mad4b.public-critical-css.route-candidate-review.v1',
            status='reviewed_not_certified',viewport_plan_digest=reviewed['viewport_plan_digest'],
            breakpoint_digest=reviewed['breakpoint_digest'],performance_certified=False,publish_allowed=False)
    return result

policy_spec=importlib.util.spec_from_file_location('renderer_performance_policy',Path(__file__).resolve().parent/'renderer-performance-policy.py')
policy_rules=importlib.util.module_from_spec(policy_spec);policy_spec.loader.exec_module(policy_rules)

def performance_policy():
    return policy_rules.validate(load(Path(__file__).resolve().parent/'tools/performance-policy.json'))

def planned_performance_pass(policy,width,cap,gain,baseline_lcp,lcp_reg,baseline_cls,cls):
    return policy_rules.passes(policy,width,cap,gain,baseline_lcp,lcp_reg,baseline_cls,cls)

def review_planned_manifest(capture,candidates,qa,route,plan,current_plan,source_bytes,critical_bytes):
    """Validate the planned evidence shape only; never issue a certificate.

    Source/critical bytes must be read independently by the caller. Production
    route, revision, runtime and native browser provenance gates remain separate.
    """
    import importlib.util,math
    spec=importlib.util.spec_from_file_location('planned_preflight',Path(__file__).resolve().parent/'public-route-capture-preflight.py')
    preflight=importlib.util.module_from_spec(spec);spec.loader.exec_module(preflight)
    expected=preflight.validate_plan(plan)
    if preflight.validate_plan(current_plan)!=expected:raise ValueError('native-breakpoint-plan-drift')
    if preflight.examine(capture,candidates,route,expected)['decision']!='admit_experimental_qa':
        raise ValueError('planned-capture-not-stable')
    if candidates.get('errors'):raise ValueError('planned-candidate-errors')
    row=candidates['candidates'][0];lang=route['language'];widths=expected['qa_widths'];cap=expected['critical_cap_px']
    if (not isinstance(source_bytes,bytes) or not isinstance(critical_bytes,bytes)
        or not 16000<=len(source_bytes)<=6291456 or not 16000<=len(critical_bytes)<=1048576
        or row.get('source_bytes')!=len(source_bytes) or row.get('critical_bytes')!=len(critical_bytes)
        or row.get('source_sha')!=sha(source_bytes) or row.get('critical_sha')!=sha(critical_bytes)
        or row.get('critical_file')!=sha(critical_bytes)+'.css' or b'</style' in critical_bytes.lower()):
        raise ValueError('planned-css-byte-identity-mismatch')
    if (qa.get('contract')!='mad4b.mobile-critical.qa.planned.v1'
        or preflight.validate_plan(qa.get('viewport_plan'))!=expected):raise ValueError('planned-qa-identity-mismatch')
    results=qa.get('results');gates=qa.get('gates')
    if (not isinstance(results,list) or len(results)!=len(widths) or qa.get('tested')!=len(widths)
        or not isinstance(gates,dict) or set(gates)!={lang}
        or [x.get('width') for x in results]!=widths):raise ValueError('planned-qa-incomplete')
    g=gates[lang]
    if (g.get('decision')!='passed_evidence' or g.get('widths')!=widths
        or g.get('adaptiveMaxWidth')!=cap or g.get('cssPriority')!='high'
        or g.get('fullCssPreload') is not True or g.get('hero900') is not False
        or g.get('deferCity') is not False):raise ValueError('planned-qa-strategy-mismatch')
    policy=performance_policy()
    def number(v):return type(v) in (int,float) and math.isfinite(v)
    for x in results:
        a=x.get('baseline',{});b=x.get('variant',{});w=x['width']
        metrics=[a.get('fcp'),a.get('lcp'),a.get('cls'),b.get('fcp'),b.get('lcp'),b.get('cls'),b.get('overflow'),x.get('fcpGain'),x.get('lcpReg')]
        if not all(number(v) for v in metrics):raise ValueError('planned-qa-metric-missing')
        if (x.get('lang')!=lang or x.get('pass') is not True
            or a.get('width')!=w or b.get('width')!=w or a.get('language')!=lang or b.get('language')!=lang
            or a.get('variant')!='baseline' or b.get('variant')!='candidate'
            or a.get('error') or b.get('error') or a.get('status')!=200 or b.get('status')!=200
            or b.get('rewritten') is not True or b.get('styleLoaded') is not True or b.get('cssMedia')!='all'
            or b.get('failedCss')!=[] or b.get('errors')!=[] or b['overflow']>0
            or min(a['fcp'],a['lcp'],b['fcp'],b['lcp'])<=0 or min(a['cls'],b['cls'])<0
            or x['fcpGain']!=a['fcp']-b['fcp'] or x['lcpReg']!=b['lcp']-a['lcp']
            or not planned_performance_pass(policy,w,cap,x['fcpGain'],a['lcp'],x['lcpReg'],a['cls'],b['cls'])
            or 'h1' not in a or 'h1' not in b or 'hero' not in a or 'hero' not in b
            or a['h1']!=b['h1'] or a['hero']!=b['hero']
            or (a.get('popupOpened') and not b.get('popupOpened'))
            or (a.get('calendarOpened') and not b.get('calendarOpened'))):
            raise ValueError('planned-qa-performance-or-interaction-failed')
    return {'contract':'mad4b.public-critical-css.planned-evidence-review.v1',
        'status':'structurally_reviewed_not_certified','host':capture['host'],'path':route['path'],
        'language':lang,'object_id':route['id'],'viewport_plan_digest':expected['digest'],
        'breakpoint_digest':expected['breakpoint_digest'],'viewports':widths,
        'css_sha':row['source_sha'],'critical_sha':row['critical_sha'],
        'elementor_doc_fingerprint':row['dom_sha'],'performance_certified':False,'publish_allowed':False}

def prepare_public_critical_directories(root):
    # The worker runs with systemd UMask=0077. mkdir(mode=0755)
    # therefore creates root-only 0700 directories unless chmod is
    # explicitly applied. WordPress PHP runs as www-data and otherwise
    # sees certificates as missing despite successful publication/QA.
    # Only the exact public CSS assets/certs directories are adjusted;
    # no private workspaces or WordPress-wide permissions are changed.
    base=root/'mad4b-public-critical-css-v1'
    for directory in (base,base/'assets',base/'certs'):
        if directory.is_symlink():raise ValueError('public-CSS-directory-symlink-denied')
        directory.mkdir(mode=0o755,exist_ok=True)
        if directory.is_symlink() or not directory.is_dir():
            raise ValueError('public-CSS-directory-invalid')
        fd=os.open(directory,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
        try:
            existing=stat.S_IMODE(os.fstat(fd).st_mode)
            if existing & 0o022:raise ValueError('public-CSS-directory-world-writable')
            os.fchmod(fd,0o755)
            if stat.S_IMODE(os.fstat(fd).st_mode)!=0o755:
                raise ValueError('public-CSS-directory-not-readable-by-PHP')
        finally:
            os.close(fd)
    return base

def atomic_write(path,data):
    path.parent.mkdir(parents=True,mode=0o755,exist_ok=True)
    fd,name=tempfile.mkstemp(prefix='.mad4b-certified-',dir=path.parent)
    try:
        with os.fdopen(fd,'wb') as o:
            os.fchmod(o.fileno(),0o644);o.write(data);o.flush();os.fsync(o.fileno())
        os.replace(name,path)
    finally:
        if os.path.exists(name):os.unlink(name)
def main():
    if len(sys.argv)!=9:raise ValueError('expected catalog route evidence QA browser state wp-content mode')
    catalogfile,routefile,candidatefile,qafile,browser,statefile,contentroot,mode=sys.argv[1:]
    root=Path(contentroot)
    if mode not in ['dryrun','publish']:raise ValueError('unsupported-publishing-mode')
    catalog=load(catalogfile)
    if not publication_root_matches(root,catalog.get('host')):
        raise ValueError('company-WordPress-root-not-authorized')
    route=load(routefile)
    candidates=load(candidatefile)
    qa=load(qafile)
    state=load(statefile)
    htmlfile=Path(browser)/(route['language']+'.html')
    headerfile=Path(browser)/(route['language']+'.headers')
    cert=proof(catalog,route,candidates,qa,htmlfile.read_text(errors='replace'),
        headerfile.read_text(),state,root)
    origin=Path(candidatefile).parent/cert['critical_file']
    if not origin.is_file() or origin.is_symlink() or origin.stat().st_size!=cert['critical_bytes']:
        raise ValueError('critical-origin-size-drift')
    payload=origin.read_bytes()
    if sha(payload)!=cert['critical_sha']:raise ValueError('critical-origin-CSS-SHA-drift')
    base=root/'mad4b-public-critical-css-v1'
    route_key=sha((cert['host']+'|'+cert['language']+'|'+cert['path']
        +'|'+cert['market_country']+'|'+cert['currency']).encode())
    target=base/'certs'/(route_key+'.json')
    asset=base/'assets'/cert['critical_file']
    if mode=='publish':
        sites=[site for site,row in CONFIG.items() if row[0]==cert['host'] and row[2]==root]
        if len(sites)!=1:raise ValueError('publisher-runtime-site-binding-mismatch')
        name='422-mad4b-public-critical-css-runtime.php'
        live=owner.observe_local_runtime(CONFIG,sites[0],root,[name])[name]
        if sha(live.read_bytes())!=cert['runtime_sha']:
            raise ValueError('publisher-loaded-runtime-hash-drift')
        if asset.is_symlink() or target.is_symlink():raise ValueError('untrusted-content-addressed-path')
        prepare_public_critical_directories(root)
        atomic_write(asset,payload)
        atomic_write(target,(json.dumps(cert,indent=2,sort_keys=True)+'\n').encode())
        if sha(asset.read_bytes())!=cert['critical_sha'] or load(target)['css_sha']!=cert['css_sha']:
            raise ValueError('post-publish-readback-failed')
    print('PUBLIC_ROUTE_CRITICAL_CSS',json.dumps({'mode':mode,'route':cert['path'],
          'language':cert['language'],'css_sha':cert['css_sha'][:16],
          'critical_sha':cert['critical_sha'][:16],
          'fcp_gain_ms':cert['evidence']['minimum_fcp_gain_ms'],
          'worst_lcp_reg_ms':cert['evidence']['worst_lcp_reg_ms'],
          'has_dynamic_listing':cert['dependencies']['contains_dynamic_listing'],
          'certificate_path':str(target)},sort_keys=True))
if __name__=='__main__':
    try:main()
    except (ValueError,KeyError,TypeError,OSError,AssertionError,IndexError,json.JSONDecodeError,subprocess.SubprocessError) as e:
        print('HOLD_PUBLIC_ROUTE_CSS_CERTIFICATE',str(e),file=sys.stderr);sys.exit(4)
