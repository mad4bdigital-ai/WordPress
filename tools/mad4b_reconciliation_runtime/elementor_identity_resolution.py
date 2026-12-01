#!/usr/bin/env python3
"""Resolve Elementor source IDs to target IDs without cross-site numeric fallback."""
import argparse,collections,json,pathlib

def resolve(plan,manifest,source,target):
 src=source['templates'];dst=target['templates'];raw=plan['elementor']['identity_candidates']
 mapped={};issues=[]
 for sid,tid in raw.items():
  sid=str(sid);tid=str(tid)
  if sid not in src or tid not in dst:issues.append({'source_id':sid,'target_id':tid,'reason':'missing_identity_endpoint'});continue
  mapped[sid]=tid
 # Existing mapped identities are reserved. A newly created source ID must never be reused directly.
 for op in manifest['update']:
  sid=str(op['source_id']);tid=str(op['target_id'])
  if mapped.get(sid)!=tid:issues.append({'source_id':sid,'target_id':tid,'reason':'update_identity_mismatch'})
 creates={str(op['source_id']) for op in manifest['create']}
 duplicate_target=collections.defaultdict(list)
 for sid,tid in mapped.items():duplicate_target[tid].append(sid)
 for tid,sids in duplicate_target.items():
  if len(sids)>1:issues.append({'target_id':tid,'source_ids':sids,'reason':'many_to_one_identity'})
 reserved={str(k) for k in dst}
 collisions=sorted(creates&reserved,key=int)
 return {'contract':'mad4b.elementor.identity-resolution.v1','write_admitted':False,'mutation_performed':False,'existing_identity_map':mapped,'create_source_ids':sorted(creates,key=int),'source_id_collisions_with_target':collisions,'issues':issues,'summary':{'existing_mappings':len(mapped),'create_pending_destination_ids':len(creates),'source_id_collisions_with_target':len(collisions),'identity_issues':len(issues)},'note':'New target IDs must be allocated on destination and recorded before reference rewriting; never use source numeric ID as fallback.'}
if __name__=='__main__':
 p=argparse.ArgumentParser()
 for k in ('plan','manifest','source','target','output'):p.add_argument('--'+k,required=True)
 a=p.parse_args();d={k:json.loads(pathlib.Path(getattr(a,k)).read_text()) for k in ('plan','manifest','source','target')};r=resolve(**d);pathlib.Path(a.output).write_text(json.dumps(r,ensure_ascii=False,indent=2));print(json.dumps(r['summary']))
