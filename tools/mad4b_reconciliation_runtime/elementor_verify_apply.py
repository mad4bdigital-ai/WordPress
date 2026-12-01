#!/usr/bin/env python3
import argparse,base64,hashlib,html,importlib.util,json,os,pathlib,re,shlex,subprocess,sys
ROOT=pathlib.Path('/opt/mad4b-company-transport')
def norm(v):
 if isinstance(v,dict):return {k:norm(x) for k,x in sorted(v.items())}
 if isinstance(v,list):return [norm(x) for x in v]
 if isinstance(v,str):
  v=html.unescape(v)
  def css(m):return re.sub(r'\s*:\s*',':',re.sub(r';\s*',';',m.group(1)))
  v=re.sub(r'style\s*=\s*(["\'])(.*?)\1',lambda m:'style='+m.group(1)+css(type('M',(),{'group':lambda self,n:m.group(2)})())+m.group(1),v,flags=re.I)
  return v
 return v
def digest(v):return hashlib.sha256(json.dumps(norm(v),ensure_ascii=False,sort_keys=True,separators=(',',':')).encode()).hexdigest()
def main():
 p=argparse.ArgumentParser()
 for k in ('manifest','identity','allocation','source','journal','output'):p.add_argument('--'+k,required=True)
 p.add_argument('--batch',type=int,default=20);a=p.parse_args();m=json.load(open(a.manifest));i=json.load(open(a.identity));al=json.load(open(a.allocation));src=json.load(open(a.source));mapping={**i['existing_identity_map'],**al['source_to_target']};source_ids=set(src['templates'])
 from elementor_one_pass_apply import prep
 ops=[]
 for op in m['create']+m['update']:
  tid=mapping[str(op['source_id'])];x=prep(op,tid,mapping,source_ids);expected=json.loads(x['meta']['_elementor_data'][0]);ops.append({'source_id':str(op['source_id']),'target_id':str(tid),'title':x['post']['title'],'slug':x['post']['slug'],'data_sha256':digest(expected)})
 done=json.load(open(a.journal))['completed'];ops=[x for sid,t in src['templates'].items() if sid in mapping and 'kit' not in (t.get('meta',{}).get('_elementor_template_type') or []) for x in [({'source_id':str(sid),'target_id':str(mapping[sid]),'title':t['post']['title'],'slug':t['post']['slug'],'data_sha256':digest(json.loads(prep({'source_id':str(sid),'source':t},mapping[sid],mapping,source_ids)['meta']['_elementor_data'][0]))})]]
 spec=importlib.util.spec_from_file_location('transport',ROOT/'registry-remote-v1/registry_remote.py');r=importlib.util.module_from_spec(spec);spec.loader.exec_module(r);base,host,_,_=r.ssh_base('hosting-2:staging');wp=r.TARGETS['hosting-2:staging']['root'];results=[]
 for start in range(0,len(ops),a.batch):
  batch=ops[start:start+a.batch];remote='/tmp/mad4b-elementor-verify-'+str(os.getpid())+'-'+str(start)+'.json';payload=json.dumps(batch,separators=(',',':'));u=subprocess.run(base+[host,'cat > '+shlex.quote(remote)],input=payload,text=True,capture_output=True,timeout=60)
  if u.returncode:raise RuntimeError(u.stderr)
  code='$rows=json_decode(file_get_contents("'+remote+'"),true);$out=[];foreach($rows as $r){$p=get_post((int)$r["target_id"]);$d=get_post_meta((int)$r["target_id"],"_elementor_data",true);$out[]=["source_id"=>$r["source_id"],"target_id"=>$r["target_id"],"exists"=>(bool)$p,"post_type"=>$p?$p->post_type:null,"title"=>$p?$p->post_title:null,"slug"=>$p?$p->post_name:null,"status"=>$p?$p->post_status:null,"data_b64"=>$d?base64_encode($d):null];}echo "MAD4B_VERIFY:".wp_json_encode($out);'
  cmd='wp --path='+shlex.quote(wp)+' eval '+shlex.quote(code)+'; rc=$?; rm -f '+shlex.quote(remote)+'; exit $rc';z=subprocess.run(base+[host,cmd],text=True,capture_output=True,timeout=120);line=next((q.split('MAD4B_VERIFY:',1)[1] for q in z.stdout.splitlines() if 'MAD4B_VERIFY:' in q),None)
  if z.returncode or line is None:raise RuntimeError('VERIFY_TRANSPORT:'+z.stderr[-500:]+z.stdout[-500:])
  vals,_=json.JSONDecoder().raw_decode(line)
  for v in vals:
   try:v['data_sha256']=digest(json.loads(base64.b64decode(v.pop('data_b64')))) if v.get('data_b64') else None
   except Exception as e:v['data_sha256']='INVALID_JSON:'+str(e)
  results.extend(vals)
 failures=[]
 for expected,actual in zip(ops,results):
  for k,exp in [('exists',True),('post_type','elementor_library'),('title',expected['title']),('data_sha256',expected['data_sha256'])]:
   if actual.get(k)!=exp:failures.append({'source_id':expected['source_id'],'field':k,'expected':exp,'actual':actual.get(k)})
  expected_status=done.get(expected['source_id'],{}).get('status')
  if expected_status and actual.get('status')!=expected_status:failures.append({'source_id':expected['source_id'],'field':'status','expected':expected_status,'actual':actual.get('status')})
 failed={x['source_id'] for x in failures};out={'contract':'mad4b.elementor.apply-verification.v2','checked':len(results),'passed':len({x['source_id'] for x in results})-len(failed),'failed':len(failed),'failures':failures[:100],'slug_collisions':[{'source_id':e['source_id'],'expected':e['slug'],'actual':v.get('slug')} for e,v in zip(ops,results) if v.get('slug')!=e['slug'] and v.get('slug')==e['slug']+'-2'],'publication_changed':False};pathlib.Path(a.output).write_text(json.dumps(out,ensure_ascii=False,indent=2));print(json.dumps({'checked':out['checked'],'passed':out['passed'],'failed':out['failed'],'output':a.output}))
if __name__=='__main__':main()
