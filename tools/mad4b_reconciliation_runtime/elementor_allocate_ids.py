#!/usr/bin/env python3
"""Allocate Elementor destination post IDs via enrolled SSH, leaving content unpublished until references resolve."""
import argparse,base64,fcntl,importlib.util,json,os,pathlib,shlex,subprocess
ROOT=pathlib.Path('/opt/mad4b-company-transport')
def main():
 p=argparse.ArgumentParser();p.add_argument('--manifest',required=True);p.add_argument('--identity',required=True);p.add_argument('--journal',required=True);p.add_argument('--apply',action='store_true');a=p.parse_args()
 m=json.loads(pathlib.Path(a.manifest).read_text());identity=json.loads(pathlib.Path(a.identity).read_text());journal=pathlib.Path(a.journal)
 lock_fd=os.open(str(journal)+'.lock',os.O_CREAT|os.O_RDWR,0o600)
 try:fcntl.flock(lock_fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
 except BlockingIOError:raise RuntimeError('ALLOCATION_ALREADY_RUNNING')
 existing=json.loads(journal.read_text()) if journal.exists() else {'contract':'mad4b.elementor.allocation.v1','source_to_target':{},'status':'in_progress'}
 spec=importlib.util.spec_from_file_location('transport',ROOT/'registry-remote-v1/registry_remote.py');remote=importlib.util.module_from_spec(spec);spec.loader.exec_module(remote)
 base,host,_,_=remote.ssh_base('hosting-2:staging');root=remote.TARGETS['hosting-2:staging']['root']
 for op in m['create']:
  sid=str(op['source_id']);post=op['source']['post'];
  if sid in existing['source_to_target']:continue
  if not a.apply:continue
  # Insert only an unpublished placeholder. The final apply must populate metadata, WPML and dependencies before publication.
  payload=base64.b64encode(json.dumps({'source_id':sid,'title':post['title'],'slug':post['slug']},ensure_ascii=False).encode()).decode()
  php='''$d=json_decode(base64_decode('PAYLOAD'),true);$key='_mad4b_elementor_source_identity';$found=get_posts(['post_type'=>'elementor_library','post_status'=>'any','meta_key'=>$key,'meta_value'=>'wayfa:'. $d['source_id'],'fields'=>'ids','posts_per_page'=>2]);if(count($found)>1){echo 'MAD4B_ALLOC:'.wp_json_encode(['error'=>'DUPLICATE_IDENTITY']);return;}if($found){$id=$found[0];}else{$id=wp_insert_post(['post_type'=>'elementor_library','post_status'=>'draft','post_title'=>$d['title'],'post_name'=>$d['slug'],'post_content'=>''],true);if(is_wp_error($id)){echo 'MAD4B_ALLOC:'.wp_json_encode(['error'=>$id->get_error_message()]);return;}update_post_meta($id,$key,'wayfa:'.$d['source_id']);}echo 'MAD4B_ALLOC:'.wp_json_encode(['source_id'=>$d['source_id'],'target_id'=>$id,'status'=>get_post_status($id)]);'''.replace('PAYLOAD',payload)
  cmd='wp --path='+shlex.quote(root)+' eval '+shlex.quote(php)
  cp=subprocess.run(base+[host,cmd],capture_output=True,text=True,timeout=65)
  rows=[line.split('MAD4B_ALLOC:',1)[1] for line in cp.stdout.splitlines() if line.startswith('MAD4B_ALLOC:')]
  if cp.returncode or len(rows)!=1:raise RuntimeError('ALLOC_TRANSPORT_ERROR:'+sid+':'+cp.stderr[-300:])
  result=json.loads(rows[0]);
  if 'error' in result or result.get('source_id')!=sid or result.get('status')!='draft':raise RuntimeError('ALLOC_RESULT_ERROR:'+str(result))
  existing['source_to_target'][sid]=str(result['target_id']);tmp=journal.with_suffix('.tmp');tmp.write_text(json.dumps(existing,indent=2));os.replace(tmp,journal)
 print(json.dumps({'apply':a.apply,'allocated':len(existing['source_to_target']),'remaining':len(m['create'])-len(existing['source_to_target']),'journal':str(journal)}))
if __name__=='__main__':main()
