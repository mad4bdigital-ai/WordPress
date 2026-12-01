#!/usr/bin/env python3
"""Read-only, resumable complete Elementor export through enrolled WP-CLI transport."""
import argparse,hashlib,json,os,pathlib
from elementor_live_fingerprints import inspect
from wpml_census import census

def export(target,out,batch=12):
 root=pathlib.Path(out);root.mkdir(parents=True,exist_ok=True)
 fingerprint=inspect(target);rows=fingerprint['rows'];ids=sorted(int(r['id']) for r in rows)
 for start in range(0,len(ids),batch):
  chunk=ids[start:start+batch];file=root/('batch-%06d.json'%start)
  if file.exists():
   old=json.loads(file.read_text())
   if old.get('ids')==chunk and len(old.get('templates',{}))==len(chunk):continue
  php='''$ids=IDS;$out=[];foreach($ids as $id){$p=get_post($id);if(!$p||$p->post_type!=='elementor_library')continue;$m=[];foreach(get_post_meta($id) as $key=>$values){if(str_starts_with($key,'_elementor_')||$key==='_wp_page_template')$m[$key]=array_map('maybe_unserialize',$values);} $out[(string)$id]=['post'=>['id'=>$id,'title'=>$p->post_title,'slug'=>$p->post_name,'status'=>$p->post_status,'parent'=>$p->post_parent,'content'=>$p->post_content],'meta'=>$m];}echo 'MAD4B_ELEMENTOR_EXPORT:'.wp_json_encode(['site'=>home_url('/'),'templates'=>$out]);'''.replace('IDS',json.dumps(chunk))
  data=census(target,php,'MAD4B_ELEMENTOR_EXPORT:')
  if len(data.get('templates',{}))!=len(chunk):raise ValueError('INCOMPLETE_EXPORT_BATCH:'+str(start))
  tmp=file.with_suffix('.tmp');tmp.write_text(json.dumps({'ids':chunk,'templates':data['templates']},ensure_ascii=False));os.replace(tmp,file)
 templates={}
 for start in range(0,len(ids),batch):templates.update(json.loads((root/('batch-%06d.json'%start)).read_text())['templates'])
 if set(templates)!=set(map(str,ids)):raise ValueError('INCOMPLETE_EXPORT')
 manifest={'contract':'mad4b.elementor.full-export.v1','site':fingerprint['site'],'count':len(ids),'mutation_performed':False,'templates':templates,'fingerprint_sha256':hashlib.sha256(json.dumps(rows,sort_keys=True).encode()).hexdigest()}
 tmp=root/'full.tmp';tmp.write_text(json.dumps(manifest,ensure_ascii=False));os.replace(tmp,root/'full.json');return {'site':manifest['site'],'count':len(ids),'path':str(root/'full.json')}
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--target',required=True);p.add_argument('--out',required=True);p.add_argument('--batch',type=int,default=12);a=p.parse_args();print(json.dumps(export(a.target,a.out,a.batch)))
