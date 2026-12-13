#!/usr/bin/env python3
"""Observe loaded Critical CSS owners against an exact Git source.

Read-only discovery. A matching owner is not a certificate or a grant.
The PHP is executed through the site's existing authenticated WP-CLI read lane.
"""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

MODULES = {
    '415-mad4b-critical-css-orchestrator.php': (
        'MAD4B_Verified_Critical_CSS_V1', 'MAD4B_Predictive_CSS_Plan_V2'),
    '421-mad4b-public-critical-css-coverage.php': ('MAD4B_Public_Critical_CSS_Coverage_V1',),
    '422-mad4b-public-critical-css-runtime.php': ('MAD4B_Public_Critical_CSS_Runtime_V1',),
    '422-mad4b-public-critical-css-v2-consumer.php': ('MAD4B_Public_Critical_CSS_Consumer_V2',),
}
PREFIXES = {
    'legacy': 'mu-plugins/',
    'native': 'plugins/mad4b-platform/modules/critical-css/',
}
PHP = r'''
$root=realpath(WP_CONTENT_DIR);
$symbols=json_decode(MODULES_JSON,true,512,JSON_THROW_ON_ERROR);
$owners=[];
foreach($symbols as $name){
 $row=['path'=>null,'sha256'=>null];
 if(class_exists($name,false)){
  $ref=new ReflectionClass($name);
  $path=$ref->getFileName();
  $real=is_string($path)?realpath($path):false;
  if($root&&$real&&str_starts_with($real,$root.'/')&&is_file($real)){
   $row=['path'=>substr($real,strlen($root)+1),'sha256'=>hash_file('sha256',$real)];
  }else{$row['path']='external_or_unresolved';}
 }
 $owners[$name]=$row;
}
$storage=[];
foreach(['certs','certs-v2','assets'] as $name){
 $path=WP_CONTENT_DIR.'/mad4b-public-critical-css-v1/'.$name;
 $count=null;
 if(is_dir($path)&&!is_link($path)){
  $count=0;
  foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $item){
   if($item->isFile()&&!$item->isLink())++$count;
  }
 }
 $storage[$name]=$count;
}
$site=rtrim(home_url('/'),'/');
echo 'RENDERER_OWNER:'.wp_json_encode([
 'contract'=>'mad4b.renderer.loaded-owner-observation.v1',
 'site'=>$site,'origin'=>$site,'environment'=>wp_get_environment_type(),
 'owners'=>$owners,'storage_files_observed'=>$storage,
 'options'=>['critical_css'=>get_option('mad4b_perf_critical_css_v1','off'),
 'all_public_css'=>get_option('mad4b_perf_critical_css_all_public_v1','off')],
 'mutation_performed'=>false
]);
'''.replace('MODULES_JSON', json.dumps(json.dumps(
    [s for group in MODULES.values() for s in group])))


def require(ok, reason):
    if not ok:
        raise ValueError(reason)


def exact_hashes(repo, ref):
    require(bool(re.fullmatch('[a-f0-9]{40}', ref)), 'EXACT_GIT_COMMIT_REQUIRED')
    git = lambda *a: subprocess.check_output(['git','-C',str(repo),*a])
    require(git('rev-parse',ref+'^{commit}').decode().strip()==ref,'GIT_IDENTITY_MISMATCH')
    return {
        prefix+name: hashlib.sha256(git('show',ref+':wp-content/'+prefix+name)).hexdigest()
        for name in MODULES for prefix in PREFIXES.values()
    }


def assess(observation, expected, origin, environment):
    require(observation.get('contract')=='mad4b.renderer.loaded-owner-observation.v1'
            and observation.get('site')==origin and observation.get('origin')==origin
            and observation.get('environment')==environment
            and observation.get('mutation_performed') is False,'OBSERVATION_SCOPE_MISMATCH')
    owners=observation.get('owners')
    require(isinstance(owners,dict) and set(owners)=={s for v in MODULES.values() for s in v},
            'INCOMPLETE_SYMBOL_OBSERVATION')
    groups={}
    for name,symbols in MODULES.items():
        rows=[]
        for symbol in symbols:
            row=owners[symbol]
            path=row.get('path');digest=row.get('sha256')
            role=next((role for role,prefix in PREFIXES.items() if path==prefix+name),None)
            state=('absent' if path is None else 'unexpected_owner' if role is None else
                   'source_drift' if not isinstance(digest,str) or not re.fullmatch('[a-f0-9]{64}',digest)
                   or digest!=expected.get(path) else 'exact_'+role)
            rows.append({'symbol':symbol,'path':path,'sha256':digest,'state':state})
        states={x['state'] for x in rows}
        groups[name]={'state':next(iter(states)) if len(states)==1 and len({(x['path'],x['sha256']) for x in rows})==1 else 'mixed_or_partial',
                      'symbols':rows}
    counts={}
    for group in groups.values():
        state=group['state'];counts[state]=counts.get(state,0)+1
    return {'contract':'mad4b.renderer.owner-source-comparison.v1','origin':origin,
            'environment':environment,'modules':groups,'counts':counts,
            'all_native_exact':counts=={'exact_native':len(MODULES)},
            'storage_files_observed':observation.get('storage_files_observed'),
            'options':observation.get('options'),'certificate_verified':False,
            'mutation_performed':False,'authorizing':False}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--emit-php',action='store_true')
    p.add_argument('--observation');p.add_argument('--repo',default='.')
    p.add_argument('--ref');p.add_argument('--origin');p.add_argument('--environment')
    a=p.parse_args()
    if a.emit_php:
        print(PHP);return
    print(json.dumps(assess(json.loads(Path(a.observation).read_text()),
        exact_hashes(a.repo,a.ref),a.origin,a.environment),indent=2))


if __name__=='__main__':main()
