<?php
define('ABSPATH',__DIR__.'/');
define('MAD4B_SCP_DIR',dirname(__DIR__,2).'/mad4b-site-control-plane/');
function ck($ok,$m){if(!$ok)throw new RuntimeException($m);echo "PASS $m\n";}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_plugins(){return $GLOBALS['fixture_plugins'];}
function get_option($key,$default=[]){return $GLOBALS['fixture_options'][$key]??$default;}
function mad4b_jetsearch_preserve_filter_context($data){return $data;}
function has_filter($name,$callback){return $name==='jet-smart-filters/filters/localized-data'&&$callback==='mad4b_jetsearch_preserve_filter_context'?20:false;}
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-provider-installed-artifact.php';
require dirname(__DIR__).'/includes/class-mad4b-company-reconcile-work-plan.php';
$root=sys_get_temp_dir().'/mad4b-solution-observation-'.bin2hex(random_bytes(8));mkdir($root);define('WP_PLUGIN_DIR',$root);
$catalog_path=MAD4B_SCP_DIR.'config/managed-compatibility-solutions.json';
$catalog=json_decode(file_get_contents($catalog_path),true);
$active=['jet-engine','jet-search'];$GLOBALS['fixture_plugins']=[];$GLOBALS['fixture_options']['active_plugins']=[];
foreach($active as $provider){
 mkdir($root.'/'.$provider);$file=$provider.'/'.$provider.'.php';
 file_put_contents($root.'/'.$file,'fixture main '.$provider);
 $GLOBALS['fixture_plugins'][$file]=['Version'=>'9.1.0'];
 $GLOBALS['fixture_options']['active_plugins'][]=$file;
}
foreach($catalog['patches'] as $patch){
 $provider=$patch['plugin'];if(!in_array($provider,$active,true))continue;
 $relative=$patch['entry'];if(str_starts_with($relative,$provider.'/'))$relative=substr($relative,strlen($provider)+1);
 $dest=$root.'/'.$provider.'/'.$relative;if(!is_dir(dirname($dest)))mkdir(dirname($dest),0777,true);
 file_put_contents($dest,'fixture '.$relative);
}
try{
 $i=MAD4B_SCP_Provider_Installed_Artifact::managed_solution_inventory();
 $rows=array_column($i['solutions'],null,'solution_id');
 ck($i['state']==='local_runtime_observed'&&count($rows)===7&&$i['catalog_sha256']===hash_file('sha256',$catalog_path),'canonical catalog and seven solutions observed');
 $block=$rows['jetengine.block-identity'];$relative='includes/components/blocks-views/dynamic-content/manager.php';
 ck($block['provider_active_bound']&&$block['installed_version']==='9.1.0'&&$block['files'][$relative]===hash('sha256','fixture '.$relative),'active provider file digest observed');
 ck($rows['jetsearch.ajax-search-context']['native_hook_registered']===true,'registered native hook observed');
 ck(!$rows['elementor.text-dynamic-tag']['provider_active_bound']&&count(array_filter($rows['elementor.text-dynamic-tag']['files']))===0,'inactive provider not treated as active');
 ck(!$i['runtime_acceptance_verified']&&!$i['authorizing']&&!$i['mutation_performed'],'file evidence is not runtime acceptance');
 unlink($root.'/jet-engine/'.$relative);symlink($root.'/jet-engine/jet-engine.php',$root.'/jet-engine/'.$relative);
 $j=MAD4B_SCP_Provider_Installed_Artifact::managed_solution_inventory();
 ck(array_column($j['solutions'],null,'solution_id')['jetengine.block-identity']['files'][$relative]===null,'symlink target not observed');
 $company='fixture-company';$environment='production';$key=$company.':'.$environment;
 $target=['site_uuid'=>'11111111-1111-4111-8111-111111111111','canonical_origin'=>'https://fixture.test','environment'=>$environment];
 $plan=$target+['plan_hash'=>str_repeat('a',64)];
 $row=$plan+['contract'=>'mad4b.company-plugin-target-readback.v1','company'=>$company,'readback_kind'=>'LIVE_COOLIFY_WPCLI_OBSERVATION',
  'native_313_certified'=>false,'production_mutated'=>false,'managed_solution_inventory'=>$i,'managed_solution_observed_epoch'=>time()];
 $GLOBALS['fixture_options']['mad4b_company_plugin_sync_plan_v1']=[$key=>$plan];$store='mad4b_company_plugin_target_inventory_readback_v1';
 $GLOBALS['fixture_options'][$store]=[$key=>$row];
 $f=[MAD4B_Company_Reconcile_Work_Plan_V1::class,'managed_solution_observation'];
 $o=$f($company,$environment,$target);
 ck($o['state']==='FRESH_HOST_WPCLI_UNSIGNED'&&$o['catalog_identity_matched']&&count($o['solutions'])===7,'central exact target inventory projection');
 ck(!$o['runtime_acceptance_verified']&&!$o['retirement_allowed']&&!$o['authorizing'],'central projection remains non-authorizing');
 foreach([['managed_solution_observed_epoch'=>time()-3601],['managed_solution_observed_epoch'=>time()+60],['site_uuid'=>'other'],['plan_hash'=>str_repeat('b',64)],['environment'=>'staging'],['managed_solution_inventory'=>array_replace($i,['authorizing'=>true])]] as $bad){
  $GLOBALS['fixture_options'][$store]=[$key=>array_replace($row,$bad)];
  ck($f($company,$environment,$target)['state']==='NOT_OBSERVED_FOR_EXACT_TARGET','reject invalid '.array_key_first($bad));
 }
 $GLOBALS['fixture_options'][$store]=[$key=>array_replace($row,['managed_solution_inventory'=>array_replace($i,['catalog_sha256'=>str_repeat('f',64)])])];
 ck($f($company,$environment,$target)['state']==='TARGET_CATALOG_DRIFT','catalog drift requires re-observation');
 $bad=$i;$bad['solutions'][0]['files']['unexpected.php']=str_repeat('b',64);
 $GLOBALS['fixture_options'][$store]=[$key=>array_replace($row,['managed_solution_inventory'=>$bad])];
 ck($f($company,$environment,$target)['state']==='NOT_OBSERVED_FOR_EXACT_TARGET','unexpected file path rejected');
 echo "MANAGED_SOLUTION_OBSERVATION 16/16 PASS\n";
 // Actual known implementation profiles are derived from pinned source archives.
 $variants=$catalog['implementation_profiles'];$digest=static function($table,$ids){
  foreach($table as $hash=>$set)if($set===$ids)return $hash;
  throw new RuntimeException('Missing variant');
 };
 $v=$i;
 foreach($v['solutions'] as &$item){
  $id=$item['solution_id'];$provider=$item['provider'];
  if(in_array($provider,['jet-engine','jet-smart-filters'],true)){
   $item['provider_active_bound']=true;$item['installed_version']='9.1.0';$item['main_file_sha256']=str_repeat('a',64);
   foreach($item['files'] as $path=>&$hash){
    $ids=($id==='jetengine.block-identity')?[$id]:[];
    if($provider==='jet-smart-filters')$ids=['jetsmartfilters.pagination-url'];
    $hash=$digest($variants[$provider][$path],$ids);
   }unset($hash);
  }
 }unset($item);
 $project=static function($inv)use($f,$company,$environment,$target,$store,$key,$row){
  $GLOBALS['fixture_options'][$store]=[$key=>array_replace($row,['managed_solution_inventory'=>$inv])];
  return $f($company,$environment,$target);
 };
 $result=$project($v);$actions=array_column($result['solutions'],'reconcile_decision','solution_id');
 ck($actions['jetengine.block-identity']['action']==='NO_REPEAT_REPAIR_VERIFY_RUNTIME','known managed repair is not repeated');
 ck($actions['jetengine.maps-case-syntax']['action']==='EXISTING_SOLUTION_REPAIR_CANDIDATE','known original implementation is repair candidate');
 ck($actions['jetsmartfilters.pagination-url']['action']==='NO_REPEAT_REPAIR_VERIFY_RUNTIME'&&$actions['jetsmartfilters.sort-type']['action']==='EXISTING_SOLUTION_REPAIR_CANDIDATE','shared file independently classifies each solution');
 ck($actions['jetsearch.ajax-search-context']['action']==='QUALIFY_REGISTERED_NATIVE_HOOK'&&$actions['jetsearch.ajax-search-context']['vendor_rewrite_needed_from_known_bytes']===false,'native hook takes precedence over vendor fallback');
 ck($actions['elementor.text-dynamic-tag']['action']==='PROVIDER_NOT_ACTIVE_OR_UNRESOLVED','inactive provider excluded from repair candidates');
 foreach($v['solutions'] as &$item)if($item['solution_id']==='jetengine.block-identity')$item['files'][$relative]=str_repeat('f',64);
 unset($item);
 $actions=array_column($project($v)['solutions'],'reconcile_decision','solution_id');
 ck($actions['jetengine.block-identity']['action']==='REVIEW_AFFECTED_SOLUTION_ONLY'&&$actions['jetengine.block-identity']['vendor_rewrite_needed_from_known_bytes']===null,'unknown bytes do not trigger blind rewrite');
 ck(!$result['authorizing']&&!$result['retirement_allowed']&&array_sum($result['decision_counts'])===7,'all solution decisions counted without authority');
 foreach($v['solutions'] as &$item)if($item['solution_id']==='jetsmartfilters.sort-type')$item['files']['includes/utils.php']=str_repeat('f',64);
 unset($item);
 ck($project($v)['state']==='NOT_OBSERVED_FOR_EXACT_TARGET','conflicting shared file observations rejected');
 ck($actions['jetengine.maps-case-syntax']['release_route']['state']==='SELECTIVE_VENDOR_OVERLAY_ADMISSION_REQUIRED'
   &&$actions['jetengine.maps-case-syntax']['release_route']['automatic_package_replacement']===false,'vendor overlay not routed to first-party or full installer');
 $v=$i;
 foreach($v['solutions'] as &$item)if($item['solution_id']==='jetsearch.ajax-search-context')$item['native_hook_registered']=false;
 unset($item);
 $native=array_column($project($v)['solutions'],'reconcile_decision','solution_id')['jetsearch.ajax-search-context'];
 ck($native['release_route']['operation']==='company.code.release'&&$native['release_route']['component']==='mad4b-platform-managed-search-context'
   &&$native['release_route']['execution_authorized']===false,'native hook maps to original release component without grant');
 echo "SELECTIVE_SOLUTION_DECISIONS 10/10 PASS\n";
 $plans=array_column($result['overlay_candidates'],null,'provider');
 ck(count($plans)===2,'only providers requiring repairs enter overlay review');
 $js=$plans['jet-smart-filters'];
 ck($js['requested_solution_ids']===['jetsmartfilters.sort-type']&&$js['changed_count']===1,'shared file single repair transition');
 $change=$js['files'][0];
 ck($change['path']==='includes/utils.php'&&$change['before_sha256']===$digest($variants['jet-smart-filters']['includes/utils.php'],['jetsmartfilters.pagination-url'])
 &&$change['after_sha256']===$digest($variants['jet-smart-filters']['includes/utils.php'],['jetsmartfilters.pagination-url','jetsmartfilters.sort-type']),'exact before and after variant digests');
 ck($change['preserved_solution_ids']===['jetsmartfilters.pagination-url']&&$change['added_solution_ids']===['jetsmartfilters.sort-type'],'preserve existing solution in transition');
 ck($plans['jet-engine']['requested_solution_ids']===['jetengine.maps-case-syntax']&&$plans['jet-engine']['changed_count']===1,'already repaired JetEngine block excluded');
 ck($js['state']==='EXACT_TRANSITION_REVIEW_CANDIDATE'&&!$js['executor_admission_verified']&&!$js['execution_authorized'],'transition remains review only');
 echo "EXACT_OVERLAY_TRANSITIONS 6/6 PASS\n";


}finally{
 $iter=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iter as $item){if($item->isLink()||$item->isFile())unlink($item->getPathname());else rmdir($item->getPathname());}rmdir($root);
}
