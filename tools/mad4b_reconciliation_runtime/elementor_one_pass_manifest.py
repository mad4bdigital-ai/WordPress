#!/usr/bin/env python3
"""Prepare all Elementor create/update payloads in one read-only, fail-closed pass."""
import argparse,hashlib,json,os,pathlib,collections

def build(plan,comparison,source,target):
 src=source['templates'];dst=target['templates'];mapped=plan['elementor']['identity_candidates']
 create=[];update=[];blocked=[];seen=set()
 for record in comparison['missing']:
  sid=str(record['source_id']);item=src.get(sid)
  if not item:blocked.append({'source_id':sid,'reason':'source_template_payload_missing'});continue
  if sid in mapped:blocked.append({'source_id':sid,'reason':'contradictory_missing_and_mapped'});continue
  create.append({'source_id':sid,'source_sha256':hashlib.sha256(json.dumps(item,sort_keys=True).encode()).hexdigest(),'type':item.get('type'),'slug':item.get('slug'),'payload':item});seen.add(sid)
 for record in comparison['content_or_condition_differences']:
  sid=str(record['source_id']);tid=str(record['target_id']);a=src.get(sid);b=dst.get(tid)
  if not a or not b:blocked.append({'source_id':sid,'target_id':tid,'reason':'missing_source_or_target_payload'});continue
  if sid not in mapped or str(mapped[sid])!=tid:blocked.append({'source_id':sid,'target_id':tid,'reason':'identity_not_confirmed_by_candidate_map'});continue
  update.append({'source_id':sid,'target_id':tid,'source_sha256':hashlib.sha256(json.dumps(a,sort_keys=True).encode()).hexdigest(),'target_precondition_sha256':hashlib.sha256(json.dumps(b,sort_keys=True).encode()).hexdigest(),'payload':a});seen.add(sid)
 return {'contract':'mad4b.elementor.one-pass-manifest.v1','mutation_performed':False,'write_admitted':False,'create':create,'update':update,'blocked':blocked,'summary':{'create':len(create),'update':len(update),'blocked':len(blocked),'source_templates_with_payload':len(src),'target_templates_with_payload':len(dst)},'note':'Payloads contain source IDs and references. Must remap all dependencies and validate live target preconditions before any writes.'}
def main():
 p=argparse.ArgumentParser();p.add_argument('--plan',required=True);p.add_argument('--comparison',required=True);p.add_argument('--source',required=True);p.add_argument('--target',required=True);p.add_argument('--output',required=True);a=p.parse_args()
 files={k:getattr(a,k) for k in ('plan','comparison','source','target')};data={k:json.loads(pathlib.Path(v).read_text()) for k,v in files.items()}
 out=build(**data);out['evidence_sha256']={k:hashlib.sha256(pathlib.Path(v).read_bytes()).hexdigest() for k,v in files.items()}
 dest=pathlib.Path(a.output);dest.parent.mkdir(parents=True,exist_ok=True);tmp=dest.with_suffix('.tmp');tmp.write_text(json.dumps(out,ensure_ascii=False));os.replace(tmp,dest)
 print(json.dumps({'output':str(dest),**out['summary'],'write_admitted':False}))
if __name__=='__main__':main()
