#!/usr/bin/env python3
import argparse,base64,hashlib,importlib.util,json,os,pathlib,shlex,subprocess
ROOT=pathlib.Path('/opt/mad4b-company-transport')
def h(v):return hashlib.sha256(v.encode() if isinstance(v,str) else json.dumps(v,ensure_ascii=False,sort_keys=True,separators=(',',':')).encode()).hexdigest()
def main():
 p=argparse.ArgumentParser()
 for k in ('manifest','identity','allocation','source','journal','output'):p.add_argument('--'+k,required=True)
 p.add_argument('--batch',type=int,default=20);a=p.parse_args();m=json.load(open(a.manifest));i=json.load(open(a.identity));al=json.load(open(a.allocation));src=json.load(open(a.source));mapping={**i['existing_identity_map'],**al['source_to_target']};source_ids=set(src['templates']);ops=[]
 from elementor_one_pass_apply import prep
 for op in m['create']+m['update']:
  tid=mapping[str(op['source_id'])];x=prep(op,tid,mapping,source_ids);expected=json.loads(x['meta']['_elementor_data'][0]);ops.append({'source_id':str(op['source_id']),'target_id':str(tid),'title':x['post']['title'],'slug':x['post']['slug'],'data_sha256':h(expected),'is_created':str(op['source_id']) in al['source_to_target']})
 j=json.load(open(a.journal));done=j['completed'];ops=[x for x in ops if x['source_id'] in done]
 spec=importlib.util.spec_from_file_location('transport',ROOT/'registry-remote-v1/registry_remote.py');r=importlib.util.module_from_spec(spec);spec.loader.exec_module(r);base,host,_,_=r.ssh_base('hosting-2:staging');wp=r.TARGETS['hosting-2:staging']['root'];results=[]
 for start in range(0,len(ops),a.batch):
  batch=ops[start:start+a.batch];remote='/tmp/mad4b-elementor-verify-'+str(os.getpid())+'-'+str(start)+'.json';payload=json.dumps(batch,separators=(',',':'))
  u=subprocess.run(base+[host,'cat > '+shlex.quote(remote)],input=payload,text=True,capture_output=True,timeout=60)
  if u.returncode:raise RuntimeError(u.stderr)
  code='$rows=json_decode(file_get_contents(\"'+remote+'\"),true);$out=[];$sort=function(&$x)use(&$sort){if(is_array($x)){if(count($x)&&array_keys($x)!==range(0,count($x)-1))ksort($x);foreach($x as &$y)$sort($y);}};foreach($rows as $r){$p=get_post((int)$r[\"target_id\"]);$d=get_post_meta((int)$r[\"target_id\"],\"_elementor_data\",true);$v=json_decode($d,true);if(is_array($v))$sort($v);$out[]=[\"source_id\"=>$r[\"source_id\"],\"target_id\"=>$r[\"target_id\"],\"exists\"=>(bool)$p,\"post_type\"=>$p?$p->post_type:null,\"title\"=>$p?$p->post_title:null,\"slug\"=>$p?$p->post_name:null,\"status\"=>$p?$p->post_status:null,\"data_sha256\"=>$d?hash(\"sha256\",json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)):null];}echo \"MAD4B_VERIFY:\".wp_json_encode($out);'
  cmd='wp --path='+shlex.quote(wp)+' eval '+shlex.quote(code)+'; rc=$?; rm -f '+shlex.quote(remote)+'; exit $rc';z=subprocess.run(base+[host,cmd],text=True,capture_output=True,timeout=120)
  line=next((q.split('MAD4B_VERIFY:',1)[1] for q in z.stdout.splitlines() if 'MAD4B_VERIFY:' in q),None)
  if z.returncode or line is None:raise RuntimeError('VERIFY_TRANSPORT:'+z.stderr[-500:]+z.stdout[-500:])
  values,_=json.JSONDecoder().raw_decode(line);results.extend(values)
 failures=[]
 for expected,actual in zip(ops,results):
  for k in ('exists','post_type','title','slug','data_sha256'):
   exp={'exists':True,'post_type':'elementor_library','title':expected['title'],'slug':expected['slug'],'data_sha256':expected['data_sha256']}[k]
   if actual.get(k)!=exp:failures.append({'source_id':expected['source_id'],'field':k,'expected':exp,'actual':actual.get(k)})
 out={'contract':'mad4b.elementor.apply-verification.v1','checked':len(results),'passed':len({x['source_id'] for x in results})-len({x['source_id'] for x in failures}),'failed':len({x['source_id'] for x in failures}),'failures':failures[:100],'publication_changed':False};pathlib.Path(a.output).write_text(json.dumps(out,ensure_ascii=False,indent=2));print(json.dumps({'checked':out['checked'],'passed':out['passed'],'failed':out['failed'],'output':a.output}))
if __name__=='__main__':main()
