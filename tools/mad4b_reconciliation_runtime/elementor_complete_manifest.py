#!/usr/bin/env python3
"""Complete, non-mutating Elementor operation manifest from verified full exports."""
import argparse,hashlib,json,os,pathlib,collections

def digest(v):return hashlib.sha256(json.dumps(v,ensure_ascii=False,sort_keys=True).encode()).hexdigest()
def build(plan,comparison,source,target):
 src=source['templates'];dst=target['templates'];candidate=plan['elementor']['identity_candidates']
 create=[];update=[];blocked=[];ignored=[];seen=set()
 for record in comparison['missing']:
  sid=str(record['source_id']);s=src.get(sid)
  if not s:blocked.append({'source_id':sid,'reason':'missing_full_source'});continue
  if str(s.get('meta',{}).get('_elementor_template_type',[''])[0])=='kit':ignored.append({'source_id':sid,'reason':'preserve_destination_brand_kit'});continue
  if sid in candidate:blocked.append({'source_id':sid,'reason':'identity_candidate_conflicts_with_missing'});continue
  create.append({'source_id':sid,'source_sha256':digest(s),'source':s});seen.add(sid)
 for record in comparison['content_or_condition_differences']:
  sid=str(record['source_id']);tid=str(record['target_id']);s=src.get(sid);t=dst.get(tid)
  if not s or not t:blocked.append({'source_id':sid,'target_id':tid,'reason':'missing_full_payload'});continue
  if str(candidate.get(sid,''))!=tid:blocked.append({'source_id':sid,'target_id':tid,'reason':'identity_candidate_mismatch'});continue
  if str(s.get('meta',{}).get('_elementor_template_type',[''])[0])=='kit':ignored.append({'source_id':sid,'reason':'preserve_destination_brand_kit'});continue
  update.append({'source_id':sid,'target_id':tid,'source_sha256':digest(s),'target_precondition_sha256':digest(t),'source':s});seen.add(sid)
 return {'contract':'mad4b.elementor.complete-one-pass.v1','mutation_performed':False,'write_admitted':False,'create':create,'update':update,'blocked':blocked,'ignored':ignored,'summary':{'create':len(create),'update':len(update),'blocked':len(blocked),'ignored':len(ignored),'source_export_count':len(src),'target_export_count':len(dst)},'note':'Requires verified ID mapping, reference remap, fresh target compare and apply executor; backup optional.'}
def main():
 p=argparse.ArgumentParser()
 for k in ('plan','comparison','source','target','output'):p.add_argument('--'+k,required=True)
 a=p.parse_args();files={k:getattr(a,k) for k in ('plan','comparison','source','target')};data={k:json.loads(pathlib.Path(v).read_text()) for k,v in files.items()}
 out=build(**data);out['evidence_sha256']={k:hashlib.sha256(pathlib.Path(v).read_bytes()).hexdigest() for k,v in files.items()}
 dest=pathlib.Path(a.output);dest.parent.mkdir(parents=True,exist_ok=True);tmp=dest.with_suffix('.tmp');tmp.write_text(json.dumps(out,ensure_ascii=False));os.replace(tmp,dest);print(json.dumps({'path':str(dest),**out['summary'],'write_admitted':False}))
if __name__=='__main__':main()
