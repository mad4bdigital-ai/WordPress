#!/usr/bin/env python3
"""Read-only, site-scoped V2 delivery proof, not FastCGI HIT.

Every candidate is the exact original WordPress catalog route. All supported
types require a real certified certificate, current CSS manifest, live 422,
uncached origin READY, exact DOM source and market. Only ordinary tours can
use the original PHP consumer's bounded unrelated-Property dependency proof.
No other route inherits CSS assets and no original post-release QA is bypassed.
"""
import hashlib,importlib.util,json,re,sys,urllib.request,subprocess
from pathlib import Path

BASE=Path(__file__).resolve().parent
def mod(filename,name):
 spec=importlib.util.spec_from_file_location(name,BASE/filename)
 out=importlib.util.module_from_spec(spec);spec.loader.exec_module(out);return out
queue=mod('public-route-queue.py','mad4b_scoped_queue')
css=mod('public-css-dependency-manifest.py','mad4b_scoped_manifest')
config=mod('renderer-site-config.py','mad4b_readback_config')
owner=mod('renderer-owner-observation.py','mad4b_readback_owner')
origin=mod('public-css-manifest-observer.py','mad4b_readback_origin')
CONFIG=config.load_config()
ROOTS={site:(row[0],row[2]) for site,row in CONFIG.items()}

def require(condition,reason):
 if not condition:raise ValueError(reason)
def sha(raw):return hashlib.sha256(raw).hexdigest()
def verify(site,wp,catalog,route,state,*,runtime_files=None):
 require(site in ROOTS and ROOTS[site][1]==wp and wp.resolve()==wp,'wrong-site-boundary')
 host=ROOTS[site][0]
 require(route in queue.safe_catalog(catalog,site),'untrusted-public-catalog-route')
 # The original 422 runtime admits both singular posts and public
 # taxonomies/archives. V2 *delivery proof* must support the same enrolled
 # WordPress public contexts, not silently reject destinations after five
 # passed post-release viewports. This is NOT a cross-route CSS grant.
 commerce_types={'tours-and-activities','properties','destinations',
                 'tour-types','property-types','tour-categories','category',
                 'archive:tours-and-activities','archive:properties'}
 supported=commerce_types|{'page','post'}
 require(route['type'] in supported and route['language'] in catalog.get('wpml_languages',[])
         and route['language'] in state.get('wpml_languages',[]),
         'readback-type-or-language-unenrolled')
 require(state.get('site_host')==host
         and state.get('environment')==CONFIG[site][3]
         and state.get('critical_css')=='on'
         and state.get('all_public_css')=='on'
         and state.get('wcml_multi_currency') is False
         and state.get('enabled_currencies')==[state.get('base_currency')],
         'unsupported-reuse-market-partition')
 currency=state['base_currency']
 require(isinstance(currency,str) and re.fullmatch('[A-Z]{3}',currency),'invalid-base-currency')
 # Plain posts/pages are static unless WordPress proves another context.
 # Never infer an arbitrary country from a request or a visitor cookie.
 market='base' if route['type'] in commerce_types else 'static'
 key=sha((host+'|'+route['language']+'|'+route['path']+'|'+market+'|'+currency).encode())
 file=wp/'mad4b-public-critical-css-v1/certs-v2'/(key+'.json')
 require(file.is_file() and not file.is_symlink() and 100<file.stat().st_size<180000,
         'no-eligible-v2-certificate')
 cert=json.loads(file.read_text())
 require(all(cert.get(k)==v for k,v in {
   'contract':'mad4b.public-critical-css.route-certificate.v2',
   'status':'certified','host':host,'type':route['type'],
   'path':route['path'],'language':route['language'],'object_id':route['id'],
   'market_country':market,'currency':currency,'css_epoch':state['css_epoch']}.items()),
   'uncertified-or-unmatched-v2-route')
 names=('422-mad4b-public-critical-css-runtime.php','422-mad4b-public-critical-css-v2-consumer.php')
 if runtime_files is None:
  runtime_files=owner.observe_local_runtime(CONFIG,site,wp,names)
 runtime,consumer=(Path(runtime_files[name]) for name in names)
 require(all(path in [wp/(prefix+name) for prefix in owner.PREFIXES.values()]
          and path.resolve()==path and path.is_file() for name,path in zip(names,(runtime,consumer))),
         'untrusted-runtime-file')
 require(cert.get('runtime_sha')==sha(runtime.read_bytes())
         and cert.get('consumer_sha')==sha(consumer.read_bytes())
         and cert.get('runtime_sha')==state.get('runtime_sha')
         and cert.get('consumer_sha')==state.get('consumer_v2_sha'),
         'first-party-runtime-hash-drift')
 deps=cert['dependencies']
 require(deps.get('global_generation')==state.get('global_generation')
         and deps.get('route_generation')==route.get('revision'),
         'source-route-or-global-generation-drift')
 # A taxonomy, archive or Property page depends on current listing/term
 # generation. The PHP consumer's bounded unrelated-Property exception
 # applies only to ordinary day TOURS and must not waive destination drift.
 if route['type']!='tours-and-activities':
  require(deps.get('listing_generation')==state.get('listing_generation')
          if (route['type'] in commerce_types
              or deps.get('contains_dynamic_listing')) else True,
          'listing-or-taxonomy-generation-drift')
 # Only a qualifying TOUR may let the PHP consumer prove that unrelated
 # property updates do not change its HTML. All other routes remain exact.
 manifest=cert['source_manifest']
 built=css.compile_manifest(manifest,wp)
 require(built['manifest_sha256']==cert['source_manifest_sha256'],
         'current-native-CSS-SHA-changed')
 url='https://'+host+route['path']
 bypass=origin.BYPASS_HEADERS.get(host)
 require(bypass is not None,'origin-bypass-not-configured')
 request=urllib.request.Request(url,headers={
     'User-Agent':origin.UA,'Accept':origin.ACCEPT,'Accept-Encoding':'identity',
     'X-MAD4B-Bypass-Cache':'1'})
 with urllib.request.build_opener(origin.NoRedirect()).open(request,timeout=20) as response:
  require(response.status==200 and response.geturl()==url
          and response.headers.get('Content-Type','').lower().startswith('text/html'),
          'uncached-WordPress-route-unavailable')
  headers=response.headers
  require(origin.original_proven_fresh(host,headers)
      and headers.get('X-MAD4B-Public-CCSS-Ready')=='1'
      and headers.get('X-MAD4B-Public-CCSS-Phase')=='qualified'
      and headers.get('X-MAD4B-Public-CCSS-Currency')==currency
      and headers.get('X-MAD4B-Public-CCSS-Market')==market,
          'WordPress-did-not-qualify-current-uncached-context')
  raw=response.read(6_000_001)
  require(2000<len(raw)<=6_000_000,'html-boundary')
  html=raw.decode('utf-8','replace')
  critical=sum(1 for x in cert['critical_slots'] if x['critical_bytes']>0)
  require(html.count('data-mad4b-ccss-v2-critical="1"')==critical
          and html.count('data-mad4b-ccss-v2-rest="1"')==len(manifest['files'])
          and html.count('id="mad4b-public-ccss-v2-recovery"')==1,
          'unqualified-or-incomplete-final-HTML')
  body=html.lower().find('<body')
  require(body>=0,'missing-rendered-document')
  documents=sorted({int(x) for x in re.findall(
      r'(?<![a-z0-9_-])elementor-(\d+)\b',html[body:],re.I)})
  require(cert.get('elementor_doc_fingerprint')==sha(
      ','.join(map(str,documents)).encode()),'Elementor-source-graph-changed')
 return {'site':site,'path':route['path'],'host':host,'status':'certified',
         'css_epoch':cert['css_epoch'],'listing_from':deps.get('listing_generation'),
         'listing_now':state.get('listing_generation'),
         'source_manifest':cert['source_manifest_sha256'],
         'critical_slots':critical,'rest_links':len(manifest['files']),
         'origin_cache':'BYPASS','depends_on_listing':bool(deps.get('contains_dynamic_listing')),
         'source_reused':True}
def record_bounded_hold(site,target,error,root=None):
    # Preserve the precise original WordPress 422/Elementor/source reason in
    # the private first-party job only. A previous post-release QA failure
    # must not be erased, marked certified, or ACKed by this diagnostic.
    if site not in CONFIG:return False
    source=(Path('/opt/mad4b-company-provisioning/reports/public-critical-css-v1')/site
            if root is None else Path(root))
    output=Path(target)
    if (not output.is_absolute()
        or output.name not in ('v2-existing-readback.json',
                                'v2-postqa-origin-readback.json')
        or not re.fullmatch(r'20[0-9]{6}T[0-9]{6}Z',output.parent.name)
        or output.parent.parent!=source or source.is_symlink()
        or output.parent.is_symlink() or not output.parent.is_dir()
        or output.is_symlink()):
        return False
    receipt=output.with_name(output.stem+'.hold.json')
    if receipt.is_symlink():return False
    if receipt.exists() and (not receipt.is_file()
       or receipt.stat().st_size>4096):return False
    reason=str(error)
    data={'contract':'mad4b.public-ccss.v2.exact-origin-hold.v1',
          'status':'hold_no_qualification','site':site,
          'stage':output.stem,
          'reason':reason[:170],
          'critical_css_certificate_issued_by_this_step':False,
          'wordpress_ack_issued_by_this_step':False}
    queue.atom(receipt,data)
    return True


def main():
 if len(sys.argv)!=7:raise ValueError('USAGE site wp-root catalog route state output')
 _,site,wp,cat,route,state,target=sys.argv
 result=verify(site,Path(wp),queue.read(cat),queue.read(route),queue.read(state))
 dest=Path(target);dest.write_text(json.dumps(result,sort_keys=True,indent=2)+'\n')
 print('V2_REUSABLE_PUBLIC_CCSS',site,result['path'],result['source_manifest'],flush=True)
if __name__=='__main__':
 try:main()
 except (OSError,ValueError,KeyError,TypeError,IndexError,json.JSONDecodeError,subprocess.SubprocessError) as exc:
  try:
   if len(sys.argv)==7:
    record_bounded_hold(sys.argv[1],sys.argv[-1],exc)
  except (OSError,ValueError,TypeError):
   pass
  print('HOLD_V2_REUSE',str(exc)[:170],file=sys.stderr);sys.exit(4)
