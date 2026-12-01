#!/usr/bin/env python3
"""Conservative typed Elementor template references; unresolved references fail closed."""
import argparse,json,pathlib,re
TEMPLATE_KEYS={'template_id','saved_template','template','popup_id'}
def rewrite(node,mapping,source_template_ids,path=''):
 changes=[];unresolved=[]
 def visit(value,p):
  if isinstance(value,dict):
   for k,v in list(value.items()):
    key=str(k);q=p+'/'+key
    if key in TEMPLATE_KEYS and isinstance(v,(int,str)) and str(v).isdigit():
     old=str(v)
     if old in source_template_ids:
      if old in mapping:
       new=str(mapping[old]);value[k]=int(new) if isinstance(v,int) else new
       if old!=new:changes.append({'path':q,'from':old,'to':new})
      else:unresolved.append({'path':q,'source_id':old})
    else:visit(v,q)
  elif isinstance(value,list):
   for i,v in enumerate(value):visit(v,p+'/'+str(i))
 visit(node,path)
 return changes,unresolved

def prepare(manifest,identity,allocation,source):
 mapping=dict(identity['existing_identity_map']);mapping.update(allocation['source_to_target']);source_ids=set(source['templates']);reports=[]
 for op in manifest['create']+manifest['update']:
  sid=str(op['source_id']);raw=op['source']['meta']['_elementor_data'][0];data=json.loads(raw);changes,unresolved=rewrite(data,mapping,source_ids);reports.append({'source_id':sid,'target_id':mapping.get(sid),'changes':changes,'unresolved':unresolved})
 return {'contract':'mad4b.elementor.typed-reference-rewrite.v1','mutation_performed':False,'write_admitted':False,'summary':{'mapped_source_templates':len(mapping),'templates_checked':len(reports),'references_rewritten':sum(len(r['changes']) for r in reports),'unresolved_references':sum(len(r['unresolved']) for r in reports),'templates_without_destination_id':sum(r['target_id'] is None for r in reports)},'templates':reports}
if __name__=='__main__':
 p=argparse.ArgumentParser()
 for k in ('manifest','identity','allocation','source','output'):p.add_argument('--'+k,required=True)
 a=p.parse_args();d={k:json.loads(pathlib.Path(getattr(a,k)).read_text()) for k in ('manifest','identity','allocation','source')};result=prepare(**d);pathlib.Path(a.output).write_text(json.dumps(result,indent=2));print(json.dumps(result['summary']))
