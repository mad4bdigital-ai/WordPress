#!/usr/bin/env python3
"""Resolve runtime observation semantics without granting runtime or operation authority."""
import argparse,hashlib,json,pathlib,re,subprocess,os
P=pathlib.Path;R=P('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress');REF='refs/heads/fix/local-source-mcp-prepare-reconcile-20261124';DEST='mad4b-destination-demand-rank-v1.php';MCP='000-mad4b-mcp-adapter-bootstrap.php';SITES=('toursdev','wayfa');ENV={**os.environ,'GIT_NO_LAZY_FETCH':'1','GIT_OPTIONAL_LOCKS':'0'}
HOOKS={'transition_post_status','jet-engine/query-builder/query/items','jet-engine/listing/grid/terms-query-args','mad4b/destination_demand_rank/eligible_child_ids'}
def check(ok,msg):
 if not ok:raise ValueError(msg)
def sha(b):return hashlib.sha256(b).hexdigest()
def git(*a):return subprocess.check_output(['git','-C',str(R),*a],env=ENV,timeout=30,stderr=subprocess.PIPE)
def resolve_row(row,site,owner,bridge_hash,engine_hash):
 s=row['sites'][site];loaded=s['cli_load_state'];result={'installed':s['canonical_present'],'physical_parity':s['canonical_matches'],'enabled':None,'loaded':loaded!='not_observed_loaded','load_state':loaded,'authorized':None,'authority_source':'original_operation_authority_only','load_policy':'PRESERVE_EXISTING_RUNTIME','classification':'UNQUALIFIED_REVIEW_REQUIRED','activation_authorized':False}
 if row['module']==DEST:
  hooks=owner.get('destination_hook_counts',{});verified=owner.get('destination_owner')=='mu-plugins/'+DEST and owner.get('owner_sha256')==engine_hash and s['legacy_sha256']==engine_hash and set(hooks)==HOOKS and all(type(v) is int and v==1 for v in hooks.values()) and loaded in ('both_paths_loaded','legacy_loaded') and row['source_sha256']==bridge_hash and (loaded!='both_paths_loaded' or s['canonical_sha256']==bridge_hash)
  result['classification']='SINGLE_ENGINE_WITH_OPTIONAL_BRIDGE_VERIFIED' if verified else 'OWNER_OR_HOOK_REVIEW_REQUIRED';result['engine_owner_verified']=verified;result['duplicate_engine_observed']=False if verified else None
 elif row['module']==MCP:
  result['classification']='ORIGINAL_AUTHORITY_BOOTSTRAP_RECONCILIATION_REQUIRED';result['load_policy']='PRESERVE_ORIGINAL_AUTHORITY_PATH'
 return result

def build(commit,registry,owners):
 check(re.fullmatch('[0-9a-f]{40}',commit) and git('rev-parse',REF).decode().strip()==commit,'stale commit');check(registry['contract']=='mad4b.runtime-module-registry.v1','bad registry');old=registry['source_commit'];check(re.fullmatch('[0-9a-f]{40}',old),'bad registry commit');check(not git('diff','--name-only',old,commit,'--','wp-content/plugins/mad4b-platform','wp-content/plugins/mad4b-commerce'),'module trees changed; fresh registry required');check(set(owners)==set(SITES),'site scope mismatch');rows=registry['modules'];check(len(rows)==registry['module_count']==379 and len({r['module'] for r in rows})==len(rows),'registry coverage invalid');dest=next(r for r in rows if r['module']==DEST);bridge=sha(git('show',commit+':wp-content/plugins/'+dest['path']));engine=sha(git('show',commit+':wp-content/mu-plugins/'+DEST));out=[]
 for r in rows:
  out.append({'module':r['module'],'source_sha256':r['source_sha256'],'sites':{s:resolve_row(r,s,owners[s],bridge,engine) for s in SITES}})
 check(git('rev-parse',REF).decode().strip()==commit,'source moved');return {'contract':'mad4b.runtime-policy-resolver.v1','source_commit':commit,'registry_commit':old,'modules':out,'runtime_policy_enforced':False,'operation_authorization_evaluated':False,'release_authorized':False,'mutation_performed':False,'scope':'read-only diagnostic resolver; WP-CLI load observations, not all contexts; enabled and authorized unknown absent original decision'}
def main():
 a=argparse.ArgumentParser();a.add_argument('--commit',required=True);a.add_argument('--registry',type=P,required=True);a.add_argument('--owners',type=P,required=True);a.add_argument('--output',type=P,required=True);x=a.parse_args();r=build(x.commit,json.loads(x.registry.read_bytes()),{s:json.loads((x.owners/(s+'-owner.json')).read_text()) for s in SITES});os.umask(0o077)
 with x.output.open('x') as f:json.dump(r,f,indent=2);f.write('\n')
 print(json.dumps({'source_commit':r['source_commit'],'modules':len(r['modules']),'special_cases':[m for m in r['modules'] if m['module'] in (DEST,MCP)],'release_authorized':False}))
if __name__=='__main__':main()
