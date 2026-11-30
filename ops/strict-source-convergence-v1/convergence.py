#!/usr/bin/env python3
"""Strict physical parity worklist over existing receipts; never authorizes a release."""
import argparse, collections, hashlib, json, pathlib, re
P=pathlib.Path
H=re.compile(r'[a-f0-9]{64}\Z'); C=re.compile(r'[a-f0-9]{40}\Z')
def require(ok,reason):
 if not ok:raise ValueError(reason)
def sha(b):return hashlib.sha256(b).hexdigest()
def canonical(x):return (json.dumps(x,sort_keys=True,separators=(',',':'))+'\n').encode()
def safe_path(p):
 require(isinstance(p,str) and p and not p.startswith('/') and '\\' not in p and '\x00' not in p and all(x not in ('','.','..') for x in p.split('/')),'unsafe path')
 return p
def normalize(x,scope):
 p=safe_path(x['path']);a=x.get('source_sha256') if scope=='expanded' else x.get('selected_sha256');b=x.get('live_sha256') if scope=='expanded' else x.get('target_sha256')
 require(all(v is None or isinstance(v,str) and H.fullmatch(v) for v in (a,b)) and a!=b,'invalid difference digest')
 if scope=='expanded':
  require(p.startswith('wp-content/plugins/') and len(p.split('/'))>=4,'bad expanded path');component=p.split('/')[2]
 else:
  require(p.startswith(('mu/','plugin/')),'bad original path');component='mad4b-site-control-plane' if p.startswith('plugin/') else 'mu:'+p.split('/')[1]
 state='live_only' if a is None else 'source_only' if b is None else 'changed'
 return {'scope':scope,'path':p,'component':component,'source_sha256':a,'live_sha256':b,'difference':state,'original_category':x.get('category'),'original_action':x.get('default_action',x.get('action')),'closed':False}
def plan(report,base,base_raw,policy):
 require(policy['contract']=='mad4b.strict-source-convergence-policy.v1' and policy['source_parity']=='strict_byte_identity' and policy['runtime_source_drift_allowed'] is False and policy['semantic_equivalence_closes_physical_drift'] is False and policy['auto_deploy'] is False and policy['auto_delete'] is False,'invalid policy')
 require(report['contract']=='mad4b.expanded-commercial-inventory.v1' and report['release_authorized'] is False and report['authorization_gate_modified'] is False,'invalid inventory')
 require(report['baseline_receipt_sha256']==sha(base_raw),'baseline digest mismatch')
 commit=report['source_commit'];require(C.fullmatch(commit) and base['source']['immutable_git_sha']==commit,'commit mismatch')
 require(set(report['targets'])==set(policy['scope_targets'])==set(base['targets']),'target scope mismatch')
 merged={};targets={};groups={}
 for site,t in report['targets'].items():
  original=base['targets'][site]['reconciliation'];require(t['original_differences']==original['reconciliation_actions'] and t['original_plan_sha256']==original['reconciliation_plan_sha256'],'original evidence mismatch')
  require(len(t['differences'])==t['difference_count'] and len(t['original_differences'])==t['original_difference_count'] and t['combined_difference_count']==t['difference_count']+t['original_difference_count'],'difference count mismatch')
  rows=[normalize(x,'expanded') for x in t['differences']]+[normalize(x,'original') for x in t['original_differences']];seen=set();counts=collections.Counter()
  for r in rows:
   key=(r['scope'],r['path']);require(key not in seen,'duplicate difference');seen.add(key);g=merged.setdefault(key,{'scope':r['scope'],'path':r['path'],'component':r['component'],'source_sha256':r['source_sha256'],'sites':{}});require(g['source_sha256']==r['source_sha256'],'inconsistent source digest');g['sites'][site]=r;counts[r['difference']]+=1
  targets[site]={'strict_parity_in_observed_scope':not rows,'open_differences':len(rows),'counts':dict(counts),'physical_inventory_sha256':t['inventory_sha256'],'excluded_paths':len(t['live_excluded_paths'])}
 for g in merged.values():
  rs=list(g['sites'].values());states={r['difference'] for r in rs};component=g['component'];protected=any(r['original_category'] in ('site_role_overlay','protected_conflict') or r['scope']=='original' for r in rs)
  if protected:action='RECONCILE_ORIGINAL_CONTRACT_REVIEW'
  elif component in policy['known_third_party_components']:action='PIN_UPSTREAM_AND_VERIFY_LOCAL_PATCHES'
  elif component in policy['retired_component_candidates']:action='VERIFY_RETIREMENT_AND_ARCHIVE'
  elif states=={'source_only'}:action='PLAN_CANONICAL_PACKAGE_INSTALL'
  elif states=={'live_only'} and len(rs)==len(targets) and len({r['live_sha256'] for r in rs})==1:action='RECOVER_SHARED_LIVE_SOURCE_WITH_PROVENANCE'
  elif states=={'live_only'}:action='REVIEW_LIVE_ONLY_SOURCE_OR_RETIREMENT'
  else:action='RECONCILE_COMPONENT_BEHAVIOR_AND_SOURCE'
  g.update(action=action,closed=False,mutation_authorized=False)
  k=(g['scope'],component);b=groups.setdefault(k,{'scope':g['scope'],'component':component,'unique_paths':0,'site_differences':0,'actions':collections.Counter(),'sites':collections.Counter()});b['unique_paths']+=1;b['site_differences']+=len(rs);b['actions'][action]+=1;b['sites'].update(g['sites'].keys())
 batches=sorted(groups.values(),key=lambda x:(-x['site_differences'],x['component']));manifest=base['source']['package_manifest'];manifest_ok=manifest.get('present') is True and manifest.get('self_digest_valid') is True and manifest.get('source_commit_matches_pin') is True and manifest.get('missing_or_mismatched')==0
 return {'contract':'mad4b.strict-source-convergence-plan.v1','source_commit':commit,'policy_sha256':sha(canonical(policy)),'source_manifest_matches_commit':manifest_ok,'targets':targets,'component_batches':batches,'open_site_differences':sum(t['open_differences'] for t in targets.values()),'unique_open_paths':len(merged),'worklist':list(merged.values()),'coverage':{'observed_scope':'original preflight plus expanded commercial runtime inventory','all_plugin_assets_verified':False,'all_enrolled_sites_verified':False,'database_schema_verified':False,'source_excluded_paths':len(report['source_excluded_paths'])},'strict_parity_certified':False,'release_authorized':False,'mutation_performed':False,'next_action':'RESOLVE_COMPONENT_BATCHES_AND_RECHECK_EXACT_PARITY'}
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--inventory',type=P,required=True);ap.add_argument('--baseline',type=P,required=True);ap.add_argument('--policy',type=P,required=True);ap.add_argument('--output',type=P,required=True);a=ap.parse_args();raw=a.baseline.read_bytes();p=plan(json.loads(a.inventory.read_bytes()),json.loads(raw),raw,json.loads(a.policy.read_bytes()));
 with a.output.open('x') as f:json.dump(p,f,indent=2);f.write('\n')
 print(json.dumps({k:p[k] for k in ('source_commit','source_manifest_matches_commit','targets','open_site_differences','unique_open_paths','strict_parity_certified','release_authorized')}))
if __name__=='__main__':main()
