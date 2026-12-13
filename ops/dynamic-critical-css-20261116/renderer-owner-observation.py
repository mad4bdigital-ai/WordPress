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
$host=strtolower((string)wp_parse_url($site,PHP_URL_HOST));
$candidate=[];
foreach(json_decode(FILES_JSON,true,512,JSON_THROW_ON_ERROR) as $name){
 $path=$root.'/plugins/mad4b-platform/modules/critical-css/'.$name;
 $candidate[$name]=is_file($path)&&realpath($path)===$path?hash_file('sha256',$path):null;
}
$planOwner='MAD4B_SCP_Browser_Context_Coverage';
$plan=is_callable([$planOwner,'native_mobile_critical_css_plan'])?$planOwner::native_mobile_critical_css_plan():null;
$certificates=[];
foreach(['certs'=>'v1','certs-v2'=>'v2'] as $folder=>$version){
 $dir=$root.'/mad4b-public-critical-css-v1/'.$folder;
 $records=null;
 if(is_dir($dir)&&realpath($dir)===$dir){
  $records=[];
  foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $item){
   $name=$item->getFilename();
   if(!preg_match('/^[a-f0-9]{64}\.json$/D',$name)||!$item->isFile()||$item->isLink()||$item->getSize()>180000){
    $records[]=['file'=>$name,'invalid'=>true];continue;
   }
   $c=json_decode((string)file_get_contents($item->getPathname()),true);
   if(!is_array($c)||($c['contract']??null)!=='mad4b.public-critical-css.route-certificate.'.$version||($c['host']??null)!==$host){
    $records[]=['file'=>$name,'invalid'=>true];continue;
   }
   $records[]=['file'=>$name,'status'=>$c['status']??null,'runtime_sha'=>$c['runtime_sha']??null,'consumer_sha'=>$c['consumer_sha']??null];
  }
 }
 $certificates[$version]=$records;
}
echo 'RENDERER_OWNER:'.wp_json_encode([
 'contract'=>'mad4b.renderer.loaded-owner-observation.v1',
 'site'=>$site,'origin'=>$site,'environment'=>wp_get_environment_type(),
 'owners'=>$owners,'storage_files_observed'=>$storage,
 'candidate_native_sha256'=>$candidate,'viewport_plan'=>$plan,'certificate_bindings'=>$certificates,
 'options'=>['critical_css'=>get_option('mad4b_perf_critical_css_v1','off'),
 'all_public_css'=>get_option('mad4b_perf_critical_css_all_public_v1','off')],
 'mutation_performed'=>false
]);
'''.replace('MODULES_JSON', json.dumps(json.dumps(
    [s for group in MODULES.values() for s in group]))).replace('FILES_JSON',json.dumps(json.dumps(list(MODULES))))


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


def loaded_local_file(root, name, observation, origin, environment):
    """Resolve one reflected owner in an already bound local WP content mount."""
    require(name in MODULES and observation.get('site')==origin
            and observation.get('origin')==origin and observation.get('environment')==environment,
            'LOCAL_OWNER_SCOPE_MISMATCH')
    owners=observation.get('owners')
    require(isinstance(owners,dict),'LOCAL_OWNER_MISSING')
    rows=[owners.get(symbol) for symbol in MODULES[name]]
    require(all(isinstance(row,dict) for row in rows) and all(row==rows[0] for row in rows),
            'LOCAL_OWNER_MIXED_OR_MISSING')
    relative=rows[0].get('path');digest=rows[0].get('sha256')
    require(relative in [prefix+name for prefix in PREFIXES.values()]
            and isinstance(digest,str) and re.fullmatch('[a-f0-9]{64}',digest),
            'LOCAL_OWNER_PATH_OR_DIGEST_INVALID')
    root=Path(root)
    require(root.is_absolute() and root.resolve()==root and root.is_dir(),'LOCAL_OWNER_ROOT_INVALID')
    target=root/relative
    require(target.resolve()==target and target.is_file()
            and hashlib.sha256(target.read_bytes()).hexdigest()==digest,
            'LOCAL_OWNER_FILE_DRIFT')
    return target


# Lightweight live readback for existing local renderer operations. Do not
# enumerate certificates or infer the owner from the presence of a file.
RUNTIME_PHP = r"""
$names=json_decode(RUNTIME_SYMBOLS,true,512,JSON_THROW_ON_ERROR);
$root=realpath(WP_CONTENT_DIR);$owners=[];
foreach($names as $name){
 if(class_exists($name,false)){
  $p=(new ReflectionClass($name))->getFileName();
  $real=is_string($p)?realpath($p):false;
  if($root&&$real&&str_starts_with($real,$root.'/')&&is_file($real)){
   $owners[$name]=['path'=>substr($real,strlen($root)+1),'sha256'=>hash_file('sha256',$real)];
  }
 }
}
$site=rtrim(home_url('/'),'/');
echo wp_json_encode(['site'=>$site,'origin'=>$site,'environment'=>wp_get_environment_type(),'owners'=>$owners]);
""".replace('RUNTIME_SYMBOLS',json.dumps(json.dumps(
    [symbol for group in MODULES.values() for symbol in group])))


def observe_local_runtime(config, site, root, names, *, execute=None):
    """Read actual owner paths from the configured runtime, not a disk guess."""
    require(site in config,'LOCAL_OWNER_SITE_UNKNOWN')
    host,php,configured_root,environment=config[site]
    root=Path(root)
    require(root==configured_root and root.resolve()==root and root.is_dir(),
            'LOCAL_OWNER_ROOT_MISMATCH')
    if execute is None:
        execute=lambda args:subprocess.check_output(args,text=True,timeout=25)
    observation=json.loads(execute(['docker','exec',php,'wp','--allow-root','eval',RUNTIME_PHP]))
    return {name:loaded_local_file(root,name,observation,'https://'+host,environment)
            for name in names}


def transition_impact(observation, expected):
    """Report exact candidate byte compatibility, not certificate eligibility."""
    installed=observation.get('candidate_native_sha256')
    bindings=observation.get('certificate_bindings')
    if installed is None or bindings is None:
        return None
    require(isinstance(installed,dict) and set(installed)==set(MODULES)
            and isinstance(bindings,dict) and set(bindings)=={'v1','v2'},
            'INCOMPLETE_TRANSITION_OBSERVATION')
    wanted={name:expected[PREFIXES['native']+name] for name in MODULES}
    runtime=wanted['422-mad4b-public-critical-css-runtime.php']
    consumer=wanted['422-mad4b-public-critical-css-v2-consumer.php']
    result={}
    for version,rows in bindings.items():
        if rows is None:
            result[version]={'storage_present':False,'observed':0,'counts':{}}
            continue
        require(isinstance(rows,list),'INVALID_CERTIFICATE_BINDINGS')
        counts={};seen=set()
        for row in rows:
            require(isinstance(row,dict) and isinstance(row.get('file'),str)
                    and row['file'] not in seen,'INVALID_CERTIFICATE_BINDING_ROW')
            seen.add(row['file'])
            if row.get('invalid') is True or not re.fullmatch('[a-f0-9]{64}[.]json',row['file']):
                state='invalid_or_unreadable'
            elif row.get('runtime_sha')!=runtime:
                state='runtime_requalification_required'
            elif version=='v2' and row.get('consumer_sha')!=consumer:
                # Even a historical approved consumer revision is not an
                # exact-byte match. Leave its full review to the real runtime.
                state='consumer_review_required'
            elif row.get('status')!='certified':
                state='not_certified'
            else:
                state='exact_bytes_only_other_checks_required'
            counts[state]=counts.get(state,0)+1
        result[version]={'storage_present':True,'observed':len(rows),'counts':counts}
    plan=observation.get('viewport_plan')
    return {'candidate_native_exact':installed==wanted,
            'candidate_matches':{k:installed[k]==v for k,v in wanted.items()},
            'viewport_plan_observed':isinstance(plan,dict),
            'native_mobile_breakpoint':plan.get('native_mobile_breakpoint') if isinstance(plan,dict) else None,
            'qa_widths':plan.get('qa_widths') if isinstance(plan,dict) else None,
            'certificates':result,'transition_authorized':False,'certificate_reuse_authorized':False}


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
            'options':observation.get('options'),'transition_impact':transition_impact(observation,expected),
            'certificate_verified':False,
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
