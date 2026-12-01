#!/usr/bin/env python3
"""Audit numeric ID collisions and Elementor references before cross-site mutation."""
import argparse,collections,json,pathlib,re
REF=re.compile(r'(?:^|_)(?:template|listing|post|query|filter|popup|form|image|attachment|term|relation)_?ids?$',re.I)
def audit(manifest,source,target):
 src=source['templates'];dst=target['templates'];source_ids=set(src);target_ids=set(dst)
 ops=manifest['create']+manifest['update'];create_ids={str(x['source_id']) for x in manifest['create']}
 refs=[];invalid=[]
 for op in ops:
  sid=str(op['source_id']);raw=op['source']['meta'].get('_elementor_data',[])
  if not raw or not isinstance(raw[0],str) or not raw[0].strip():continue
  try:data=json.loads(raw[0])
  except (ValueError,TypeError):invalid.append(sid);continue
  def walk(node,path=''):
   if isinstance(node,dict):
    for key,val in node.items():
     p=path+'/'+str(key)
     if REF.search(str(key)) and isinstance(val,(str,int)) and str(val).isdigit():
      v=str(val);refs.append({'source_id':sid,'path':p,'field':key,'value':v,'source_template':v in source_ids,'target_template':v in target_ids,'needs_new_mapping':v in create_ids})
     walk(val,p)
   elif isinstance(node,list):
    for i,val in enumerate(node):walk(val,path+'/'+str(i))
  walk(data)
 collisions=[r for r in refs if r['source_template'] and r['target_template'] and r['value'] in create_ids]
 return {'contract':'mad4b.elementor.reference-preflight.v1','mutation_performed':False,'write_admitted':False,'summary':{'operations':len(ops),'created_source_ids_already_present_as_target_ids':len(create_ids&target_ids),'candidate_numeric_references':len(refs),'ambiguous_cross_site_template_references':len(collisions),'invalid_json':len(invalid)},'collision_source_ids':sorted(create_ids&target_ids,key=int),'ambiguous_reference_examples':collisions[:30],'invalid_json_source_ids':invalid,'note':'Numeric equality across WordPress sites does not establish identity. Create destination IDs first, then remap verified references.'}
if __name__=='__main__':
 p=argparse.ArgumentParser()
 for k in ('manifest','source','target','output'):p.add_argument('--'+k,required=True)
 a=p.parse_args();data={k:json.loads(pathlib.Path(getattr(a,k)).read_text()) for k in ('manifest','source','target')};out=audit(**data);pathlib.Path(a.output).write_text(json.dumps(out,ensure_ascii=False,indent=2));print(json.dumps(out['summary']))
