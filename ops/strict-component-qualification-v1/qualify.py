#!/usr/bin/env python3
"""Read-only component dependency and runtime qualification evidence; never deploys."""
import argparse,collections,hashlib,json,pathlib,re,subprocess,os
P=pathlib.Path;REPO=P('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress');REF='refs/heads/fix/local-source-mcp-prepare-reconcile-20261124';ROOTS={'toursdev':P('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy'),'wayfa':P('/opt/wayfa-rebuild-20261102/site-copy')};MAP='wp-content/plugins/mad4b-platform/config/ordered-mu-map.php';ENV={**os.environ,'GIT_NO_LAZY_FETCH':'1','GIT_OPTIONAL_LOCKS':'0','GIT_TERMINAL_PROMPT':'0'}
ENTRIES={'mad4b-platform':'mad4b-platform.php','mad4b-commerce':'mad4b-commerce.php','mad4b-jetengine':'mad4b-jetengine.php','commerce-composition':'composition.php','mad4b-pricing-registry':'mad4b-pricing-registry.php','mad4b-commerce-suite':'mad4b-commerce-suite.php','accommodation-booking-core':'accommodation-booking-core.php','booking-experience':'booking-experience.php'}
def check(ok,msg):
 if not ok:raise ValueError(msg)
def git(*args):return subprocess.check_output(['git','-C',str(REPO),*args],env=ENV,timeout=35,stderr=subprocess.PIPE)
def digest(b):return hashlib.sha256(b).hexdigest()
def parse_map(s):
 lines=s.decode().splitlines();check(lines[:3]==['<?php',"defined('ABSPATH')||exit;",'return ['] and lines[-1]=='];','unrecognized map wrapper');out=[];names=set();paths=set()
 for line in lines[3:-1]:
  m=re.fullmatch(r"\s*\['([a-zA-Z0-9._-]+\.php)',\s*'((?:mad4b-platform|mad4b-commerce)/modules/[a-z-]+/[a-zA-Z0-9._-]+\.php)'\],\s*",line);check(m is not None,'unrecognized map row');name,path=m.groups();check(name==path.rsplit('/',1)[-1] and name not in names and path not in paths,'duplicate or mismatched module identity');names.add(name);paths.add(path);out.append((name,'wp-content/plugins/'+path))
 check(out,'empty map');return out
def classify(h,l,c):return 'canonical_match' if c==h else 'legacy_match' if l==h else 'present_different' if l or c else 'absent'
def live_hash(p):
 if not p.exists():return None
 check(not p.is_symlink() and p.is_file(),'unexpected module path type: '+str(p));before=p.stat();b=p.read_bytes();after=p.stat();check((before.st_ino,before.st_size,before.st_mtime_ns)==(after.st_ino,after.st_size,after.st_mtime_ns),'module changed during read');return digest(b)
def qualify(c,observations):
 check(git('rev-parse',REF).decode().strip()==c,'stale source');raw=git('show',c+':'+MAP);rows=parse_map(raw);m=[];counts={s:collections.Counter() for s in ROOTS}
 for name,path in rows:
  h=digest(git('show',c+':'+path));sites={}
  for site,root in ROOTS.items():
   legacy=live_hash(root/'wp-content/mu-plugins'/name);current=live_hash(root/path);state=classify(h,legacy,current);counts[site][state]+=1;sites[site]={'legacy_sha256':legacy,'canonical_sha256':current,'state':state}
  m.append({'name':name,'path':path,'sha256':h,'sites':sites})
 header={};includes=[]
 for slug,entry in ENTRIES.items():
  path='wp-content/plugins/'+slug+'/'+entry;b=git('show',c+':'+path).decode();version=re.search(r'(?m)^\s*\*\s*Version:\s*(\S+)',b);req=re.search(r'(?m)^\s*\*\s*Requires Plugins:\s*(.+)$',b);header[slug]={'entry':path,'version':version.group(1) if version else None,'requires_plugins':req.group(1).split(',') if req else []}
  for rel in re.findall(r"require_once\s+__DIR__\s*\.\s*['\"](/[^'\"]+)['\"]",b):
   p='wp-content/plugins/'+slug+rel;check('..' not in P(p).parts,'unsafe include');git('cat-file','-e',c+':'+p);includes.append({'component':slug,'path':p})
 # Explicit evidence-backed edges; capability edges are NOT activation order.
 edges=[{'consumer':'mad4b-platform','provider':'mad4b-commerce','kind':'atomic_migration_group','evidence':MAP},{'consumer':'mad4b-commerce','provider':'mad4b-platform','kind':'atomic_migration_group','evidence':MAP},{'consumer':'mad4b-jetengine','provider':'jet-engine','kind':'plugin_header','evidence':header['mad4b-jetengine']['entry']},{'consumer':'mad4b-pricing-registry','provider':'accommodation-booking-core','kind':'optional_runtime_capability','symbol':'abk_accommodation_shadow_quote'},{'consumer':'mad4b-pricing-registry','provider':'booking-experience','kind':'optional_runtime_capability','symbol':'BookingExperience\\pricing_preset_apply'},{'consumer':'accommodation-booking-core','provider':'mad4b-commerce','kind':'required_for_shared_extra_quote','symbol':'Shared_Extra_Unit_V1'},{'consumer':'mad4b-commerce-suite','provider':'shared-product-core','kind':'observational_registry','evidence':'wp-content/plugins/mad4b-commerce-suite/includes/module-registry.php'}]
 version_drift={};a,b=[observations[s] for s in ('toursdev','wayfa')]
 for slug in sorted(a['plugins'].keys() & b['plugins'].keys()):
  x,y=a['plugins'][slug]['version'],b['plugins'][slug]['version']
  if x!=y:version_drift[slug]={'toursdev':x,'wayfa':y}
 if a['wp']!=b['wp']:version_drift['wordpress']={'toursdev':a['wp'],'wayfa':b['wp']}
 targets={s:{'map_counts':dict(counts[s]),'map_physical_parity':counts[s]['canonical_match']==len(rows),'runtime':o,'shared_extra_provider_loaded':o['providers']['shared_extra'],'qualification':'REVIEW_REQUIRED'} for s,o in observations.items()};check(git('rev-parse',REF).decode().strip()==c,'source moved')
 return {'contract':'mad4b.component-runtime-qualification.v1','source_commit':c,'map_sha256':digest(raw),'ordered_modules':m,'ordered_module_count':len(m),'header_inventory':header,'direct_includes_verified':includes,'dependency_edges':edges,'atomic_migration_groups':[['mad4b-platform','mad4b-commerce']],'targets':targets,'version_drift':version_drift,'scope':'explicit source map, literal entry includes, selected live provider and version observations; not a complete call graph','release_authorized':False,'deploy_ready':False,'mutation_performed':False}
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--commit',required=True);ap.add_argument('--observations',type=P,required=True);ap.add_argument('--output',type=P,required=True);a=ap.parse_args();check(re.fullmatch('[a-f0-9]{40}',a.commit),'invalid commit');o={s:json.loads((a.observations/(s+'.json')).read_text()) for s in ROOTS};r=qualify(a.commit,o)
 with a.output.open('x') as f:json.dump(r,f,indent=2);f.write('\n')
 print(json.dumps({'source_commit':r['source_commit'],'ordered_module_count':r['ordered_module_count'],'direct_includes_verified':len(r['direct_includes_verified']),'targets':{s:t['map_counts'] for s,t in r['targets'].items()},'version_drift':r['version_drift'],'release_authorized':False}))
if __name__=='__main__':main()
