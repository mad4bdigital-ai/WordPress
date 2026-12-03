#!/usr/bin/env python3
"""Permanent Form #6 source-backed presentation asset + public HTML reconciler.

No WordPress database writes, unsafe HTML mutation, or full-site purge.
Source-controlled canonical asset is authoritative; its immutable SHA-named
copy is served automatically. Each source-policy change versions approved
public routes via the enrolled company cache generation socket.
"""
import argparse
import datetime as dt
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import tempfile

ROOT=Path('/opt/mad4b-company-provisioning')
SITE_ROOTS={
 'source': (
  Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content'),
  'php-wkgtkzta35wkkgouwt6ruljc'
 ),
 'wayfa':(
  Path('/opt/wayfa-rebuild-20261102/site-copy/wp-content'),
  'php-guxhp9y6vgh7oouuw8plxrlr'
 )
}
BASENAME='presentation-fluent-quote-v1.js'
POLICY='presentation-form6-occupancy-policy-v1.php'
LOADER='local-presentation-fluent-projection-v1.php'
RATE_FOOTPRINT='410-mad4b-tour-rate-lazy-footprint.php'
STICKY_GUARD='407-mad4b-elementor-sticky-lifecycle-guard.php'
STICKY_ASSET_PATTERN='mad4b-elementor-sticky-lifecycle-*.js'
DIRECT_MENU='411-mad4b-direct-menu-link-contract.php'
BOTTOM_NAV='428-mad4b-mobile-bottom-action-nav-visibility.php'

def verified_regular(path:Path):
 st=path.lstat()
 if not stat.S_ISREG(st.st_mode) or st.st_size<100 or st.st_size>1_000_000:
  raise RuntimeError('UNEXPECTED_SOURCE_FILE_TYPE_OR_SIZE:'+path.name)
 return path.read_bytes()

def discover_form6_source(content):
 # Native quote and policy are one cohort. Do not publish into MU even
 # when historical files remain; legacy-only tenants need migration first.
 commerce=content/'plugins/mad4b-commerce'
 root=commerce/'legacy-mu-tree/shared-product-core'
 source=root/'assets'/BASENAME
 policy=root/'adapters'/POLICY
 if not all(p.exists() or p.is_symlink() for p in (source,policy)):
  raise RuntimeError('NATIVE_FORM6_SOURCE_INCOMPLETE')
 return source,policy,commerce/'modules/compat'/LOADER,commerce/'modules/presentation/company-runtime-capability-contract-v1.php'

def discover_sticky_asset(directory):
 candidates=sorted(directory.glob(STICKY_ASSET_PATTERN))
 if len(candidates)!=1:
  raise RuntimeError('STICKY_ASSET_NOT_UNIQUE')
 asset=candidates[0]
 match=re.fullmatch(r'mad4b-elementor-sticky-lifecycle-([a-f0-9]{16})\.js',asset.name)
 if not match:
  raise RuntimeError('STICKY_ASSET_NAME_INVALID')
 data=verified_regular(asset)
 if hashlib.sha256(data).hexdigest()[:16]!=match.group(1):
  raise RuntimeError('STICKY_ASSET_DIGEST_MISMATCH')
 return asset,data

def discover_sticky_source(content):
 # Observe which source generation is installed. Historical MU owners
 # precede Platform; the new bridge delegates to the native owner.
 legacy=content/'mu-plugins'/STICKY_GUARD
 platform=content/'plugins/mad4b-platform'
 native=platform/'modules/presentation/elementor-sticky-lifecycle.php'
 legacy_present=legacy.exists() or legacy.is_symlink()
 bridge=legacy_present and b'require_once $mad4b_sticky_owner' in verified_regular(legacy)
 if legacy_present and not (bridge and (native.exists() or native.is_symlink())):
  guard=legacy
  directory=content/'mu-plugins/assets'
 else:
  guard=native
  directory=platform/'legacy-mu-tree/assets'
 verified_regular(guard)
 asset,data=discover_sticky_asset(directory)
 return guard,asset,data


def process(cmd,content=None,limit=25):
 p=subprocess.run(cmd,input=content,stdout=subprocess.PIPE,
                  stderr=subprocess.PIPE,timeout=limit,check=False)
 if p.returncode:
  raise RuntimeError('SOURCE_SYNTAX_REJECTED:'+p.stderr.decode(errors='replace')[-270:])
 return p.stdout.decode(errors='replace')

def publish_asset(asset,source_bytes,digest):
 target=asset.with_name('presentation-fluent-quote-v1-'+digest[:16]+'.js')
 if hashlib.sha256(source_bytes).hexdigest()!=digest:
  raise RuntimeError('SOURCE_DIGEST_MISMATCH')
 if target.exists() or target.is_symlink():
  if hashlib.sha256(verified_regular(target)).hexdigest()!=digest:
   raise RuntimeError('EXISTING_CONTENT_ADDRESS_COLLISION')
  return target
 fd,tmp=tempfile.mkstemp(prefix='.mad4b-form6-immutable-',dir=asset.parent)
 try:
  os.fchmod(fd,0o644)
  with os.fdopen(fd,'wb') as out:
   out.write(source_bytes);out.flush();os.fsync(out.fileno())
  # A concurrent publisher must not replace a different artifact.
  try:os.link(tmp,target)
  except FileExistsError:pass
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
 if hashlib.sha256(verified_regular(target)).hexdigest()!=digest:
  raise RuntimeError('PUBLISHED_ASSET_MISMATCH')
 return target

def cache_module():
 module_path=ROOT/'bin/company-pricing-cache-path-invalidation-v1.py'
 spec=importlib.util.spec_from_file_location('mad4b_existing_cache_versioning',module_path)
 module=importlib.util.module_from_spec(spec)
 spec.loader.exec_module(module)
 return module

def save_receipt(path,data):
 path.parent.mkdir(parents=True,exist_ok=True)
 fd,tmp=tempfile.mkstemp(prefix='.mad4b-form6-state-',dir=path.parent)
 try:
  os.fchmod(fd,0o600)
  with os.fdopen(fd,'w') as fh:
   json.dump(data,fh,sort_keys=True,indent=2);fh.write('\n')
   fh.flush();os.fsync(fh.fileno())
  os.replace(tmp,path)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)

def run(site):
 content,php=SITE_ROOTS[site]
 source,policy,loader,resolver=discover_form6_source(content)
 rate_footprint=content/'mu-plugins'/RATE_FOOTPRINT
 sticky_guard,sticky_asset,sticky_bytes=discover_sticky_source(content)
 direct_menu=content/'mu-plugins'/DIRECT_MENU
 bottom_nav=content/'mu-plugins'/BOTTOM_NAV
 code=[verified_regular(f) for f in (
  source,policy,loader,resolver,rate_footprint,sticky_guard,sticky_asset,direct_menu,bottom_nav)]
 js,pl,ph,resolver_php,rate_php,sticky_php,sticky_js,menu_php,bottom_nav_php=code
 if sticky_js!=sticky_bytes:
  raise RuntimeError('STICKY_ASSET_CHANGED_DURING_READ')
 digest=hashlib.sha256(js).hexdigest()
 composite=hashlib.sha256(b'\0'.join(code)).hexdigest()
 if b"shared.form6.stay-ui.v1" not in pl or b"shared.form6.stay-ui.v1" not in js:
  raise RuntimeError('SERVER_CLIENT_POLICY_CONTRACT_MISSING')
 if b"::shared_asset('presentation-fluent-quote-v1.js')" not in ph or not all(
   marker in resolver_php for marker in (b'presentation-fluent-quote-v1-',b"hash_file('sha256'",b'hash_equals($contentVersion',b'packaged_commerce')):
  raise RuntimeError('IMMUTABLE_ASSET_LOADER_CONTRACT_MISSING')
 if b'mad4b-rate-lazy-footprint-v1' not in rate_php or b'jet-engine-query-count' not in rate_php:
  raise RuntimeError('RATE_LAZY_PRESENTATION_CONTRACT_MISSING')
 if b'mad4b_tour_sticky_guard_asset' not in sticky_php or b'MAD4BStickyLifecycleGuard' not in sticky_js:
  raise RuntimeError('STICKY_LIFECYCLE_CONTRACT_MISSING')
 if b'mad4b.n-menu.direct-link.v1' not in menu_php or b'link-only' not in menu_php or b'.e-n-menu-dropdown-icon' not in menu_php:
  raise RuntimeError('NATIVE_DIRECT_MENU_LINK_CONTRACT_MISSING')
 if b'mad4b-mobile-bottom-nav-policy-v1' not in bottom_nav_php or b'mad4b-archive-price-value' not in bottom_nav_php or b'aria-expanded="true"' not in bottom_nav_php:
  raise RuntimeError('MOBILE_BOTTOM_NAV_POLICY_CONTRACT_MISSING')
 process(['/usr/local/bin/node','--check',str(source)])
 process(['/usr/local/bin/node','--check',str(sticky_asset)])
 for php_source in (pl,ph,resolver_php,rate_php,sticky_php,menu_php,bottom_nav_php):
  process(['docker','exec','-i',php,'php','-l'],php_source)
 if verified_regular(source)!=js or verified_regular(policy)!=pl or verified_regular(resolver)!=resolver_php or verified_regular(loader)!=ph:
  raise RuntimeError('FORM6_SOURCE_CHANGED_DURING_VALIDATION')
 published=publish_asset(source,js,digest)
 if verified_regular(source)!=js:
  raise RuntimeError('FORM6_SOURCE_CHANGED_DURING_PUBLICATION')
 state=ROOT/'reports/form6-permanent-assets'/f'{site}.json'
 before={}
 if state.exists():
  before=json.loads(state.read_text())
 if before.get('source_composite_sha256')==composite and before.get('status')=='PASS':
  if before.get('asset_sha256')==digest and before.get('asset_source')=='packaged_commerce' and before.get('asset_path')==str(published.relative_to(content)):
   print(json.dumps({'site':site,'status':'UNCHANGED','asset':published.name}))
   return
 old_revision=before.get('source_composite_sha256')
 mod=cache_module()
 inventory=mod.routes(site)
 total,batches=mod.version(site,inventory['public_paths'])
 if total!=len(inventory['public_paths']):
  raise RuntimeError('PUBLIC_HTML_GENERATION_INCOMPLETE')
 record={
  'contract':'mad4b.form6.content-addressed-assets-and-public-route-invalidation.v1',
  'site':site,'status':'PASS','asset':published.name,'asset_sha256':digest,
  'asset_source':'packaged_commerce','asset_path':str(published.relative_to(content)),
  'browser_verified':False,
  'source_composite_sha256':composite,'previous_source_composite_sha256':old_revision,
  'paths_versioned':total,'batch_count':batches,
  'observed_utc':dt.datetime.now(dt.timezone.utc).isoformat(),
  'scope':'public_source_owned_routes_only',
  'writes_wordpress_or_payment_records':False
 }
 save_receipt(state,record)
 print(json.dumps(record,sort_keys=True))

def main():
 ap=argparse.ArgumentParser()
 ap.add_argument('site',choices=SITE_ROOTS)
 args=ap.parse_args()
 try:run(args.site);return 0
 except Exception as e:
  print(json.dumps({'site':args.site,'status':'FAILED_RETRYABLE',
   'error_type':type(e).__name__,'error_code':str(e).split(':')[0]}),
   file=sys.stderr)
  return 2
if __name__=='__main__':
 sys.exit(main())
