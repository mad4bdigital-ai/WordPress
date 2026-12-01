#!/usr/bin/env python3
"""Resumable Elementor content/meta apply; creates remain draft; preserves destination publish state."""
import argparse,base64,fcntl,hashlib,importlib.util,json,os,pathlib,shlex,subprocess
ROOT=pathlib.Path('/opt/mad4b-company-transport')
EXCLUDE={'_elementor_css','_elementor_page_assets','_elementor_controls_usage'}
TEMPLATE_KEYS={'template_id','saved_template','template','popup_id'}
def remap(node,mapping,source_ids,stats):
 if isinstance(node,dict):
  for k,v in list(node.items()):
   if str(k) in TEMPLATE_KEYS and isinstance(v,(int,str)) and str(v).isdigit() and str(v) in source_ids:
    old=str(v)
    if old not in mapping:raise ValueError('UNRESOLVED_TEMPLATE_REF:'+old)
    node[k]=int(mapping[old]) if isinstance(v,int) else mapping[old]
    if old!=str(mapping[old]):stats['references_rewritten']+=1
   else:remap(v,mapping,source_ids,stats)
 elif isinstance(node,list):
  for v in node:remap(v,mapping,source_ids,stats)
def prep(op,target_id,mapping,source_ids):
 src=op['source'];meta={}
 stats={'references_rewritten':0}
 for k,vals in src['meta'].items():
  if k in EXCLUDE:continue
  vals=list(vals)
  if k in ('_elementor_data','_elementor_page_settings'):
   for n,v in enumerate(vals):
    if isinstance(v,str):
     try:d=json.loads(v)
     except Exception:continue
     remap(d,mapping,source_ids,stats);vals[n]=json.dumps(d,ensure_ascii=False,separators=(',',':'))
    elif isinstance(v,(dict,list)):remap(v,mapping,source_ids,stats)
  meta[k]=vals
 return {'source_id':str(op['source_id']),'target_id':str(target_id),'post':src['post'],'meta':meta,'stats':stats}
def main():
 p=argparse.ArgumentParser()
 for k in ('manifest','identity','allocation','source','journal'):p.add_argument('--'+k,required=True)
 p.add_argument('--batch',type=int,default=4);p.add_argument('--apply',action='store_true');a=p.parse_args()
 m=json.load(open(a.manifest));ident=json.load(open(a.identity));alloc=json.load(open(a.allocation));source=json.load(open(a.source));mapping={**ident['existing_identity_map'],**alloc['source_to_target']};source_ids=set(source['templates'])
 ops=[]
 for op in m['create']+m['update']:
  sid=str(op['source_id']);tid=mapping.get(sid)
  if not tid:raise RuntimeError('MISSING_TARGET_ID:'+sid)
  ops.append(prep(op,tid,mapping,source_ids))
 journal=pathlib.Path(a.journal);lock=os.open(str(journal)+'.lock',os.O_CREAT|os.O_RDWR,0o600)
 try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
 except BlockingIOError:raise RuntimeError('ELEMENTOR_APPLY_ALREADY_RUNNING')
 state=json.load(open(journal)) if journal.exists() else {'contract':'mad4b.elementor.apply.v1','completed':{},'status':'in_progress'}
 if not a.apply:
  print(json.dumps({'dry_run':True,'operations':len(ops),'already_completed':len(state['completed']),'pending':len(ops)-len(state['completed']),'references_rewritten':sum(x['stats']['references_rewritten'] for x in ops)}));return
 spec=importlib.util.spec_from_file_location('transport',ROOT/'registry-remote-v1/registry_remote.py');remote=importlib.util.module_from_spec(spec);spec.loader.exec_module(remote);base,host,_,_=remote.ssh_base('hosting-2:staging');root=remote.TARGETS['hosting-2:staging']['root']
 for start in range(0,len(ops),a.batch):
  batch=[x for x in ops[start:start+a.batch] if x['source_id'] not in state['completed']]
  if not batch:continue
  remote_json='/tmp/mad4b-elementor-data-'+str(os.getpid())+'-'+str(start)+'.json'
  encoded=json.dumps(batch,ensure_ascii=False,separators=(',',':'))
  upload=subprocess.run(base+[host,'cat > '+shlex.quote(remote_json)],input=encoded,capture_output=True,text=True,timeout=60)
  if upload.returncode:raise RuntimeError('APPLY_UPLOAD_FAILED:'+upload.stderr[-500:])
  code='global $wpdb;$rows=json_decode(file_get_contents(\"'+remote_json+'\"),true);$done=[];foreach($rows as $r){$id=(int)$r["target_id"];$p=get_post($id);if(!$p){echo "MAD4B_APPLY_ERROR:".wp_json_encode(["source_id"=>$r["source_id"],"error"=>"target_missing"]);return;}if($p->post_type!=="elementor_library"){echo "MAD4B_APPLY_ERROR:".wp_json_encode(["source_id"=>$r["source_id"],"error"=>"wrong_post_type"]);return;}$post=$r["post"];$args=["ID"=>$id,"post_title"=>$post["title"],"post_name"=>$post["slug"],"post_content"=>$post["content"]];if($p->post_status==="draft")$args["post_status"]="draft";$u=wp_update_post(wp_slash($args),true);if(is_wp_error($u)){echo "MAD4B_APPLY_ERROR:".wp_json_encode(["source_id"=>$r["source_id"],"error"=>$u->get_error_message()]);return;}foreach($r["meta"] as $key=>$values){delete_post_meta($id,$key);foreach($values as $v)update_post_meta($id,$key,wp_slash($v));if($key==="_elementor_data" && count($values)===1 && is_string($values[0])){$raw=$values[0];$wpdb->query($wpdb->prepare("UPDATE ".$wpdb->postmeta." SET meta_value=%s WHERE post_id=%d AND meta_key=%s",$raw,$id,$key));wp_cache_delete($id,"post_meta");}}$data=get_post_meta($id,"_elementor_data",true);if(!$data){echo "MAD4B_APPLY_ERROR:".wp_json_encode(["source_id"=>$r["source_id"],"error"=>"elementor_data_missing_after_write"]);return;}$done[]=["source_id"=>$r["source_id"],"target_id"=>$id,"status"=>get_post_status($id),"meta_keys"=>count($r["meta"])];}echo "MAD4B_APPLY:".wp_json_encode($done);'
  cmd='wp --path='+shlex.quote(root)+' eval '+shlex.quote(code)+'; rc=$?; rm -f '+shlex.quote(remote_json)+'; exit $rc'
  cp=subprocess.run(base+[host,cmd],capture_output=True,text=True,timeout=150)
  errs=[z.split('MAD4B_APPLY_ERROR:',1)[1] for z in cp.stdout.splitlines() if z.startswith('MAD4B_APPLY_ERROR:')];oks=[z.split('MAD4B_APPLY:',1)[1] for z in cp.stdout.splitlines() if z.startswith('MAD4B_APPLY:')]
  if cp.returncode or errs or len(oks)!=1:raise RuntimeError('APPLY_BATCH_FAILED:'+str(errs)+':STDOUT:'+cp.stdout[-1800:]+':STDERR:'+cp.stderr[-500:])
  done,_end=json.JSONDecoder().raw_decode(oks[0]);
  for item in done:state['completed'][item['source_id']]=item
  state['last_batch']=start;tmp=journal.with_suffix('.tmp');tmp.write_text(json.dumps(state,ensure_ascii=False,indent=2));os.replace(tmp,journal)
 print(json.dumps({'apply':True,'completed':len(state['completed']),'total':len(ops),'pending':len(ops)-len(state['completed']),'journal':str(journal)}))
if __name__=='__main__':main()
