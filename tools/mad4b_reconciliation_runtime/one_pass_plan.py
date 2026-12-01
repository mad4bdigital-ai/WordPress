#!/usr/bin/env python3
"""Build a complete dependency-aware, non-mutating one-pass plan from inventories."""
import argparse,collections,hashlib,json,pathlib,sys,os
sys.path.insert(0,'/opt/mad4b-company-transport/dynamic-reconciliation-v1/bin')
from identity_paths import index,signatures

def key_id(key):
 return list(key) if isinstance(key,tuple) else str(key)

def match(source,target,kind):
 a=signatures(source,kind);b=signatures(target,kind)
 rev=collections.defaultdict(list);src_freq=collections.Counter(x for x in a.values() if x is not None)
 for key,sig in b.items():
  if sig is not None:rev[sig].append(key)
 matches={};unresolved=[];absent=[];ambiguous=[]
 for key,sig in a.items():
  if sig is None:unresolved.append(key_id(key))
  elif src_freq[sig]!=1 or len(rev[sig])>1:ambiguous.append(key_id(key))
  elif not rev[sig]:absent.append(key_id(key))
  else:matches[str(key) if kind=='post' else json.dumps(key_id(key),ensure_ascii=False)]=key_id(rev[sig][0])
 return {'candidate_map':matches,'missing_on_target':absent,'unresolved':unresolved,'ambiguous':ambiguous}

def plan(source,target,elementor):
 sp,st=source;tp,tt=target
 post=match(sp,tp,'post');term=match(st,tt,'term')
 # Templates may have matching titles but differing slugs: never assume ID equality.
 template_candidates={k:v for k,v in post['candidate_map'].items() if sp[k]['post_type']=='elementor_library'}
 source_missing=[m for m in elementor['missing'] if str(m['source_id']) not in template_candidates]
 template_diff=elementor['content_or_condition_differences']
 return {'contract':'mad4b.reconciliation.one-pass-plan.v1','mutation_performed':False,'write_admitted':False,
  'source_post_count':len(sp),'target_post_count':len(tp),'source_term_count':len(st),'target_term_count':len(tt),
  'posts':post,'terms':term,'post_missing_by_type':dict(collections.Counter(sp[k]['post_type'] for k in post['missing_on_target'])),'post_unresolved_by_type':dict(collections.Counter(sp[k]['post_type'] for k in post['unresolved'])),'elementor':{'source_templates':elementor['source_templates'],'target_templates':elementor['destination_templates'],'identity_candidates':template_candidates,'missing_templates_needing_create_or_manual_match':source_missing,'differences_needing_content_reconciliation':template_diff},
  'execution_phases':['resolve_ambiguous_identity','create_missing_parent_objects','create_missing_child_objects','reconcile_translations','reconcile_metadata_with_reference_rewrites','reconcile_term_relationships','reconcile_elementor_graph_and_conditions','regenerate_assets_and_invalidate_memcached','verify_site_and_dependencies'],
  'note':'Candidate maps are not confirmed identities. No write until content and dependency verification and conflict-safe executor are implemented.'}
def main():
 p=argparse.ArgumentParser();p.add_argument('--source',required=True);p.add_argument('--target',required=True);p.add_argument('--elementor',required=True);p.add_argument('--output',required=True);a=p.parse_args()
 result=plan(index(a.source),index(a.target),json.load(open(a.elementor)))
 result['evidence_sha256']={k:hashlib.sha256(pathlib.Path(v).read_bytes()).hexdigest() for k,v in [('source',a.source),('target',a.target),('elementor',a.elementor)]}
 output=pathlib.Path(a.output);output.parent.mkdir(parents=True,exist_ok=True);tmp=output.with_suffix('.tmp');tmp.write_text(json.dumps(result,ensure_ascii=False,indent=2));os.replace(tmp,output)
 print(json.dumps({'output':str(output),'posts':{k:len(v) for k,v in result['posts'].items()},'terms':{k:len(v) for k,v in result['terms'].items()},'elementor':{k:len(v) for k,v in result['elementor'].items() if isinstance(v,(dict,list))},'write_admitted':False}))
if __name__=='__main__':main()
