#!/usr/bin/env python3
"""Read-only live WordPress hook inventory for MU contract qualification."""
import argparse
import json
import subprocess
from pathlib import Path

def build_php(records):
    names=[r['file'] for r in records]
    return '''$names=json_decode('''+json.dumps(json.dumps(names))+''',true);$out=[];foreach($names as $name){$path=WP_CONTENT_DIR.'/mu-plugins/'.$name;$hooks=[];foreach($GLOBALS['wp_filter'] as $hook=>$object){foreach($object->callbacks as $priority=>$callbacks){foreach($callbacks as $entry){$f=$entry['function'];$file=null;try{if($f instanceof Closure)$file=(new ReflectionFunction($f))->getFileName();elseif(is_array($f))$file=(new ReflectionMethod($f[0],$f[1]))->getFileName();elseif(is_string($f)&&function_exists($f))$file=(new ReflectionFunction($f))->getFileName();}catch(Throwable $e){}if($file&&realpath($file)===realpath($path))$hooks[]=['hook'=>$hook,'priority'=>$priority];}}}$out[$name]=$hooks;}echo 'MU_HOOK_INVENTORY_BEGIN'.wp_json_encode($out).'MU_HOOK_INVENTORY_END';'''

def run(records,container):
    cmd=['docker','exec','-u','www-data',container,'wp','--path=/var/www/html','eval',build_php(records),'--skip-themes']
    result=subprocess.run(cmd,capture_output=True,text=True,timeout=120)
    if result.returncode:raise RuntimeError((result.stderr or result.stdout)[-1200:])
    text=result.stdout
    if 'MU_HOOK_INVENTORY_BEGIN' not in text or 'MU_HOOK_INVENTORY_END' not in text:raise RuntimeError('missing inventory marker')
    live=json.loads(text.split('MU_HOOK_INVENTORY_BEGIN',1)[1].split('MU_HOOK_INVENTORY_END',1)[0])
    items=[]
    for r in records:
        found=live.get(r['file'],[])
        items.append({'file':r['file'],'static_hook_count':r['static_hook_count'],'runtime_hook_count':len(found),
                      'runtime_hooks':found,'php_lint':r['php_lint'],
                      'behavioral_contract':'NOT_TESTED','migration_authorized':False})
    return {'schema':'central-mu-live-hook-inventory.v1','total':len(items),
            'runtime_hook_present':sum(bool(x['runtime_hook_count']) for x in items),
            'runtime_hook_absent':sum(not x['runtime_hook_count'] for x in items),
            'behavioral_contracts_pass':0,'migration_authorized':False,'files':items}

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('--preflight',type=Path,required=True);p.add_argument('--container',required=True);p.add_argument('--output',type=Path,required=True);a=p.parse_args()
    data=json.loads(a.preflight.read_text());report=run(data['files'],a.container)
    a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,indent=2)+'\n')
    print(json.dumps({k:v for k,v in report.items() if k!='files'}))
    print('NO_RUNTIME_HOOKS',json.dumps([x['file'] for x in report['files'] if not x['runtime_hook_count']]))
