<?php
/** Exact home impact consumer; isolated graph snapshots, no site writes. */
define('ABSPATH',__DIR__.'/');
function add_action(...$a){} function add_filter(...$a){}
function home_url($path='/'){return 'https://fixture.invalid'.$path;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function apply_filters($name,$value,...$rest){
 if($name==='wpml_active_languages')return ['en'=>[],'fr'=>[]];
 if($name==='wpml_permalink')return $rest[0]==='en'?$value:'https://fixture.invalid/fr/';
 return $value;
}
function get_post_type($id){return $id===9999?'article':'tours-and-activities';}
function get_option($key,$default=false){return $key==='mad4b_cache_lifecycle_home_content_only_exclusions_v1'&&$GLOBALS['approved']?['article'=>['mode'=>'content_only','host'=>'fixture.invalid','expires_at'=>time()+600]]:$default;}
final class MAD4B_Page_Dependency_Cache {
 public static array $rows=[],$reads=[];public static bool $drift=false;
 public static function ready(){return true;}
 public static function route_revision($path,$lang,$device,$include=false){
  self::$reads[]=[$path,$lang,$device,$include];$key=$path.'|'.$device;$r=self::$rows[$key]??['state'=>'route_not_observed'];
  if(!$include){unset($r['dependencies']);if(self::$drift)$r['qualification_revision']='changed';}
  return $r;
 }
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
$c=MAD4B_Cache_Lifecycle_V1::class;$g=MAD4B_Page_Dependency_Cache::class;$approved=true;$checks=0;
function check($label,$yes){if(!$yes)throw new RuntimeException($label);++$GLOBALS['checks'];echo "PASS $label\n";}
foreach(['/'=>'en','/fr/'=>'fr'] as $path=>$lang)foreach(['desktop','mobile'] as $device){
 $deps=[];for($i=1;$i<=701;$i++)$deps[]='post:'.$i;
 $g::$rows[$path.'|'.$device]=['state'=>'observed','path'=>$path,'language'=>$lang,'device'=>$device,'site_host'=>'fixture.invalid','site_uuid'=>'fixture','environment'=>'staging','global_css_epoch'=>12,'guard_epoch'=>'initial','qualification_revision'=>hash('sha256',$path.$device),'coverage'=>'unknown','dependencies'=>$deps];
}
check('all four contexts and 2804 positive edges read without old total limit',$c::home_impact_preview([700])['reason']==='direct_home_card'&&count($g::$reads)===4);
check('audited exclusion cannot override incomplete coverage',$c::home_impact_preview([9999])['reason']==='home_graph_coverage_unknown');
foreach($g::$rows as &$r)$r['coverage']='complete';unset($r);
$g::$reads=[];check('complete stable fixture plus audited exclusion permits existing skip',$c::home_impact_preview([9999])['purge']===false&&count($g::$reads)===8);
$approved=false;check('no audited rule keeps purge',$c::home_impact_preview([9999])['reason']==='unapproved_unrelated_type');$approved=true;
$g::$drift=true;check('changed revision on recheck keeps purge',$c::home_impact_preview([9999])['reason']==='home_source_revision_changed');$g::$drift=false;
$g::$rows['/fr/|mobile']['global_css_epoch']=13;check('mixed source revisions reject negative proof',$c::home_impact_preview([9999])['reason']==='home_source_revision_changed');$g::$rows['/fr/|mobile']['global_css_epoch']=12;
$g::$rows['/fr/|mobile']['state']='graph_source_stale';check('stale graph keeps purge',$c::home_impact_preview([9999])['reason']==='incomplete_home_variant_graph');$g::$rows['/fr/|mobile']['state']='observed';
$g::$rows['/fr/|mobile']['language']='en';check('wrong language is not coverage',$c::home_impact_preview([9999])['reason']==='incomplete_home_variant_graph');
echo "PASS $checks/$checks home impact graph cases\n";
