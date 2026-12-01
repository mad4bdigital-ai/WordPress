#!/usr/bin/env python3
"""Read-only Theme Builder condition and live dependency audit."""
import json,importlib.util,subprocess,shlex,pathlib,collections
R=pathlib.Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs')
s=json.loads((R/'elementor-full-wayfa-20261201/full.json').read_text())
i=json.loads((R/'wayfa-allroyal-elementor-identity-resolution-20261201.json').read_text())
a=json.loads((R/'wayfa-allroyal-elementor-allocation-journal-20261201.json').read_text())
mp={**i['existing_identity_map'],**a['source_to_target']}
page_mapping={}
repair=R/'elementor-contact-page-repair-20261201.json'
if repair.exists():
 for x in json.loads(repair.read_text()):page_mapping[str(x['source_id'])]=str(x['target_id'])
rows=[]
for sid,t in s['templates'].items():
 if sid not in mp or 'kit' in (t['meta'].get('_elementor_template_type') or []):continue
 c=t['meta'].get('_elementor_conditions') or []
 if c:
  c=[[('include/singular/page/'+page_mapping[v.split('/')[-1]]) if v.startswith('include/singular/page/') and v.split('/')[-1] in page_mapping else v for v in group] for group in c]
  rows.append({'source_id':sid,'target_id':int(mp[sid]),'conditions':c,'type':t['meta'].get('_elementor_template_type',[]),'title':t['post']['title']})
sp=importlib.util.spec_from_file_location('transport','/opt/mad4b-company-transport/registry-remote-v1/registry_remote.py');t=importlib.util.module_from_spec(sp);sp.loader.exec_module(t)
b,h,_,_=t.ssh_base('hosting-2:staging');root=t.TARGETS['hosting-2:staging']['root'];remote='/tmp/mad4b-elementor-conditions-audit.json'
u=subprocess.run(b+[h,'cat > '+remote],input=json.dumps(rows),text=True,capture_output=True,timeout=60);assert u.returncode==0,u.stderr
php='''$rows=json_decode(file_get_contents("/tmp/mad4b-elementor-conditions-audit.json"),true);$out=[];foreach($rows as $r){$id=$r["target_id"];$actual=get_post_meta($id,"_elementor_conditions",true);$expected=$r["conditions"][0]??[];$conditions=is_array($actual)?$actual:[];$invalid=[];foreach($expected as $c){$bits=explode("/",$c);$scope=$bits[1]??"";$slug=$bits[2]??"";if($scope==="singular"&&$slug&&$slug!=="post"&&$slug!=="page"&&$slug!=="not_found404"&&!post_type_exists($slug))$invalid[]=$c;if($scope==="archive"&&$slug&&$slug!=="post_archive"&&!post_type_exists(str_replace("_archive","",$slug))&&!taxonomy_exists($slug))$invalid[]=$c;}$broken=[];foreach($expected as $c){$bits=explode("/",$c);if(count($bits)>3&&$bits[1]==="singular"&&$bits[2]==="page"&&ctype_digit($bits[3])&&!get_post((int)$bits[3]))$broken[]=$c;}$lang=apply_filters("wpml_post_language_details",null,$id);$out[]=["title"=>$r["title"],"language"=>is_array($lang)?($lang["language_code"]??null):null,"broken_page_refs"=>$broken,"source_id"=>$r["source_id"],"target_id"=>$id,"expected"=>$expected,"actual"=>$conditions,"same"=>($expected===$conditions),"invalid"=>$invalid,"status"=>get_post_status($id)];}echo "CONDITIONS:".wp_json_encode($out);'''
cmd='wp --path='+shlex.quote(root)+' eval '+shlex.quote(php)+'; rc=$?; rm -f '+remote+'; exit $rc';z=subprocess.run(b+[h,cmd],capture_output=True,text=True,timeout=120)
line=next((q.split('CONDITIONS:',1)[1] for q in z.stdout.splitlines() if 'CONDITIONS:' in q),None)
if z.returncode or not line:raise RuntimeError(z.stdout[-1000:]+z.stderr[-500:])
actual,_=json.JSONDecoder().raw_decode(line)
out={'checked':len(actual),'matched':sum(x['same'] for x in actual),'mismatched':[x for x in actual if not x['same']],'invalid':[x for x in actual if x['invalid']],'broken_page_refs':[x for x in actual if x['broken_page_refs']],'language_suspects':[x for x in actual if x['language']=='en' and ('— ES' in x['title'] or '— Español' in x['title'])],'records':actual}
(R/'elementor-runtime-conditions-audit-20261201.json').write_text(json.dumps(out,ensure_ascii=False,indent=2))
print(json.dumps({k:(len(v) if isinstance(v,list) else v) for k,v in out.items() if k!='records'},ensure_ascii=False))
print('MISMATCH',json.dumps(out['mismatched'][:3],ensure_ascii=False));print('INVALID',json.dumps(out['invalid'][:3],ensure_ascii=False));print('BROKEN',json.dumps(out['broken_page_refs'],ensure_ascii=False));print('LANG',json.dumps(out['language_suspects'],ensure_ascii=False))
