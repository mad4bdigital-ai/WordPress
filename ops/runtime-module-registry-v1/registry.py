#!/usr/bin/env python3
"""Read-only runtime registry; classifications are review hints, not load grants."""
import argparse,collections,hashlib,json,os,pathlib,re,subprocess
P=pathlib.Path;R=P('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress');REF='refs/heads/fix/local-source-mcp-prepare-reconcile-20261124';ROOTS={'toursdev':P('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy/wp-content'),'wayfa':P('/opt/wayfa-rebuild-20261102/site-copy/wp-content')};ENV={**os.environ,'GIT_NO_LAZY_FETCH':'1','GIT_OPTIONAL_LOCKS':'0','GIT_TERMINAL_PROMPT':'0'}
def ck(ok,msg):
 if not ok:raise ValueError(msg)
def sha(b):return hashlib.sha256(b).hexdigest()
def git(*args):return subprocess.check_output(['git','-C',str(R),*args],env=ENV,timeout=35,stderr=subprocess.PIPE)
def verify(m):
 rows=m['ordered_entries'];ck(m['contract']=='mad4b.mu-ordered-map-integrity.v1' and type(m['expected_count']) is int and m['expected_count']==len(rows),'invalid map contract');ck(sha(json.dumps(rows,separators=(',',':'),ensure_ascii=False).encode())==m['ordered_entries_sha256'],'map digest mismatch');seen=set();families=collections.Counter()
 for n,p in rows:
  ck(re.fullmatch(r'[a-zA-Z0-9._-]+\.php',n) and re.fullmatch(r'mad4b-(?:platform|commerce)/modules/[a-z-]+/[a-zA-Z0-9._-]+\.php',p) and p.rsplit('/',1)[-1]==n and n not in seen,'invalid or duplicate module');seen.add(n);families[p.split('/')[0]]+=1
 ck(dict(families)==m['by_family'],'family count mismatch');return rows
PATTERNS={'authority_review':r'\b(?:register_rest_route|current_user_can|permission_callback|wp_verify_nonce|openssl_verify|sodium_crypto_sign_verify_detached)\b','data_mutation_review':r'\b(?:update_option|add_option|delete_option|update_post_meta|delete_post_meta|wp_insert_post|wp_update_post|wp_delete_post|dbDelta|wp_set_object_terms)\b|\$wpdb\s*->\s*(?:query|insert|update|delete|replace)\b','financial_review':r'\b(?:wc_create_order|wc_get_order|payment_complete|process_payment|WC_Order|wc_get_payment_gateway_by_order|refund|checkout)\b','external_execution_review':r'\b(?:exec|shell_exec|proc_open|passthru|wp_remote_post|wp_remote_request|curl_exec)\s*\(','background_review':r'\b(?:wp_schedule_event|wp_schedule_single_event|as_enqueue_async_action|as_schedule_single_action|wp_mail)\b','dynamic_include_review':r'\b(?:require|include)(?:_once)?\s*\$','hook_registration_review':r'\b(?:add_action|add_filter|add_shortcode)\s*\('}
def hints(src,group):
 t=src.decode('utf-8',errors='replace');flags=[k for k,p in PATTERNS.items() if re.search(p,t,re.I)];
 if group in ('authority','operations','early','bootstrap','diagnostics'):flags.append('sensitive_group_review')
 return sorted(set(flags))
def state(l,c):return 'both_paths_loaded' if l and c else 'canonical_loaded' if c else 'legacy_loaded' if l else 'not_observed_loaded'
def live(p):
 if not p.exists():return None
 ck(p.is_file() and not p.is_symlink(),'unexpected path '+str(p));st=p.stat();b=p.read_bytes();end=p.stat();ck((st.st_ino,st.st_mtime_ns,st.st_size)==(end.st_ino,end.st_mtime_ns,end.st_size),'unstable read');return sha(b)
def build(commit,obs):
 ck(re.fullmatch('[0-9a-f]{40}',commit) and git('rev-parse',REF).decode().strip()==commit,'stale source');raw=git('show',commit+':wp-content/plugins/mad4b-platform/config/ordered-mu-map-contract.json');m=json.loads(raw);rows=verify(m);out=[];counts={s:collections.Counter() for s in ROOTS};group_counts=collections.Counter();hint_counts=collections.Counter();files={s:set(o['included_files']) for s,o in obs.items()}
 for i,(n,p) in enumerate(rows):
  b=git('show',commit+':wp-content/plugins/'+p);h=sha(b);family,_,group,_=p.split('/');flags=hints(b,group);hint_counts.update(flags);group_counts[group]+=1;sites={}
  for s,root in ROOTS.items():
   c=live(root/'plugins'/p);l=live(root/'mu-plugins'/n);cl='plugin/'+p in files[s];ll='mu/'+n in files[s];st=state(ll,cl);counts[s][st]+=1;sites[s]={'canonical_sha256':c,'legacy_sha256':l,'canonical_matches':c==h,'legacy_matches':l==h,'cli_load_state':st,'canonical_present':c is not None,'legacy_present':l is not None,'loaded_bytes_verified':(cl and c==h or ll and l==h) and not (cl and ll)}
  out.append({'ordinal':i+1,'module':n,'path':p,'family':family,'group':group,'source_sha256':h,'review_hints':flags,'classification_status':'UNQUALIFIED_REVIEW_REQUIRED','load_policy':'PRESERVE_EXISTING_RUNTIME','sites':sites,'activation_authorized':False})
 ck(git('rev-parse',REF).decode().strip()==commit,'source moved');return {'contract':'mad4b.runtime-module-registry.v1','source_commit':commit,'map_digest':m['ordered_entries_sha256'],'module_count':len(out),'groups':dict(group_counts),'review_hint_counts':dict(hint_counts),'sites':{s:{'cli_load_counts':dict(counts[s]),'flags':obs[s]['flags'],'environment':obs[s]['environment']} for s in ROOTS},'modules':out,'classification_complete':False,'runtime_policy_enforced':False,'release_authorized':False,'mutation_performed':False,'observation_scope':'WP-CLI included-file snapshot and current physical hashes; not all HTTP/admin/cron execution paths. Static regex hints can over- or under-match.'}
def main():
 a=argparse.ArgumentParser();a.add_argument('--commit',required=True);a.add_argument('--observations',type=P,required=True);a.add_argument('--output',type=P,required=True);x=a.parse_args();o={s:json.loads((x.observations/(s+'-included.json')).read_text()) for s in ROOTS};r=build(x.commit,o);os.umask(0o077)
 with x.output.open('x') as f:json.dump(r,f,indent=2);f.write('\n')
 print(json.dumps({k:r[k] for k in ('source_commit','module_count','groups','review_hint_counts','sites','release_authorized')}))
if __name__=='__main__':main()
