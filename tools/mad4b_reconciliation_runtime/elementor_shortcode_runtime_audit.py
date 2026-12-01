#!/usr/bin/env python3
"""Audit Elementor shortcode widgets against registered WordPress handlers, read-only."""
import json,importlib.util,subprocess,shlex,pathlib,re,collections
R=pathlib.Path('/opt/mad4b-company-transport/reconciliation-runtime-v1/runs')
s=json.loads((R/'elementor-full-wayfa-20261201/full.json').read_text())
i=json.loads((R/'wayfa-allroyal-elementor-identity-resolution-20261201.json').read_text())
a=json.loads((R/'wayfa-allroyal-elementor-allocation-journal-20261201.json').read_text())
mp={**i['existing_identity_map'],**a['source_to_target']}
ids=sorted({int(v) for v in mp.values()})
sp=importlib.util.spec_from_file_location('transport','/opt/mad4b-company-transport/registry-remote-v1/registry_remote.py');t=importlib.util.module_from_spec(sp);sp.loader.exec_module(t)
b,h,_,_=t.ssh_base('hosting-2:staging');root=t.TARGETS['hosting-2:staging']['root'];remote='/tmp/mad4b-elementor-shortcode-audit.json'
z=subprocess.run(b+[h,'cat > '+remote],input=json.dumps(ids),capture_output=True,text=True,timeout=60);assert z.returncode==0,z.stderr
php='''$ids=json_decode(file_get_contents("/tmp/mad4b-elementor-shortcode-audit.json"),true);$out=[];foreach($ids as $id){$d=json_decode(get_post_meta((int)$id,"_elementor_data",true),true);if(!is_array($d))continue;$items=[];$walk=function($x)use(&$walk,&$items){if(!is_array($x))return;if(($x["widgetType"]??"")==="shortcode"){$raw=$x["settings"]["shortcode"]??"";if(preg_match_all("/\\[([a-zA-Z][a-zA-Z0-9_-]*)\\b/",$raw,$matches)){foreach($matches[1] as $tag)$items[$tag]=($items[$tag]??0)+1;}}foreach($x as $v)$walk($v);};$walk($d);if($items){$missing=[];foreach($items as $tag=>$n){if(!shortcode_exists($tag))$missing[$tag]=$n;}$out[]=["id"=>$id,"title"=>get_the_title($id),"status"=>get_post_status($id),"shortcodes"=>$items,"missing"=>$missing];}}echo "SHORTCODE_AUDIT:".wp_json_encode($out);'''
cmd='wp --path='+shlex.quote(root)+' eval '+shlex.quote(php)+'; rc=$?; rm -f '+remote+'; exit $rc'
z=subprocess.run(b+[h,cmd],capture_output=True,text=True,timeout=120)
line=next((q.split('SHORTCODE_AUDIT:',1)[1] for q in z.stdout.splitlines() if 'SHORTCODE_AUDIT:' in q),None)
if z.returncode or line is None:raise RuntimeError(z.stdout[-1500:]+z.stderr[-500:])
rows=json.loads(line);missing=collections.Counter()
for row in rows:missing.update(row['missing'])
out={'templates_with_shortcodes':len(rows),'templates_with_missing_handlers':sum(bool(x['missing']) for x in rows),'missing_handler_counts':dict(missing),'records':rows}
(R/'elementor-shortcode-runtime-audit-20261201.json').write_text(json.dumps(out,indent=2,ensure_ascii=False))
print(json.dumps({k:v for k,v in out.items() if k!='records'},ensure_ascii=False));print('AFFECTED',json.dumps([{'id':x['id'],'title':x['title'],'status':x['status'],'missing':x['missing']} for x in rows if x['missing']][:15],ensure_ascii=False))
