<?php
/** Isolated native dependency behavior; no WP installation or network. */
define('ABSPATH',__DIR__.'/');
define('HOUR_IN_SECONDS',3600);
class WP_Error {public function __construct(public string $code){}}
function add_action(...$a){} function add_filter(...$a){}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['writes'][]=['option',$key];if(!$GLOBALS['write_ok'])return false;$GLOBALS['options'][$key]=$value;return true;}
function taxonomy_exists($t){return in_array($t,['destinations','category'],true);}
function is_admin(){return $GLOBALS['admin'];}
function wp_doing_ajax(){return $GLOBALS['ajax'];}
function wp_using_ext_object_cache(){return $GLOBALS['cache'];}
function absint($x){return abs((int)$x);}
function get_num_queries(){return 0;}
function get_attached_file($id){return $GLOBALS['files'][$id]??false;}
function get_post_type($id){return $GLOBALS['types'][$id]??'';}
function apply_filters($hook,$v,...$args){return $hook==='wpml_element_language_code'?($GLOBALS['langs'][$args[0]['element_id']]??null):$v;}
function get_post_meta($id,$key,$single=true){$GLOBALS['reads']++;if($GLOBALS['drift']&&$GLOBALS['reads']===2)$GLOBALS['meta'][$id][$key]=[999];return $GLOBALS['meta'][$id][$key]??'';}
function update_post_meta($id,$key,$value,$before){$GLOBALS['writes'][]=['meta',$id,$key];if(!$GLOBALS['write_ok']||$GLOBALS['meta'][$id][$key]!==$before)return false;$GLOBALS['meta'][$id][$key]=$value;return true;}
class WPML_Term_Translation {public int $calls=0;function prefetch_ids($ids){$this->calls++;}}
class FixtureDB {
 public string $posts='fixture_posts',$postmeta='fixture_postmeta',$term_taxonomy='fixture_term_taxonomy',$last_error='';
 public array $ids=[],$queries=[],$args=[];
 function prepare($query,...$args){$this->args=$args;return $query;}
 function get_col($sql){$this->queries[]=$sql;return $this->ids;}
}
function check($name,$pass){if(!$pass)throw new RuntimeException($name);echo "PASS ".$name.PHP_EOL;}
$GLOBALS['options']=[];$GLOBALS['writes']=[];$GLOBALS['write_ok']=true;$GLOBALS['admin']=false;$GLOBALS['ajax']=false;$GLOBALS['cache']=true;$GLOBALS['reads']=0;$GLOBALS['drift']=false;
$GLOBALS['wpdb']=new FixtureDB;$GLOBALS['wpml_term_translations']=new WPML_Term_Translation;
$root=dirname(__DIR__).'/modules/presentation/mu-batch/';
foreach(['mad4b-elementor-wpml-schema-guard.php','mad4b-frontend-contract-monitor.php','mad4b-media-gallery-identity-v1.php'] as $f)require $root.$f;
$c=MAD4B_Elementor_WPML_Schema_Guard_V1::class;$args=['hide_empty'=>true];$field=['name'=>'fixture'];
check('prefetch disabled preserves args',$c::jetengine_taxonomy_prefetch($args,$field,'destinations')===$args&&!$wpdb->queries);
$GLOBALS['options']['mad4b_wpml_jetengine_taxonomy_prefetch_mode']='active';
$GLOBALS['admin']=true;check('admin excluded',$c::jetengine_taxonomy_prefetch($args,$field,'destinations')===$args&&!$wpdb->queries);$GLOBALS['admin']=false;
$GLOBALS['ajax']=true;check('AJAX excluded',$c::jetengine_taxonomy_prefetch($args,$field,'destinations')===$args&&!$wpdb->queries);$GLOBALS['ajax']=false;
check('unknown taxonomy excluded',$c::jetengine_taxonomy_prefetch($args,$field,'not-found')===$args&&!$wpdb->queries);
check('unreviewed vendor implementation never called',$c::jetengine_taxonomy_prefetch($args,$field,'destinations')===$args&&!$wpdb->queries&&$wpml_term_translations->calls===0);
check('repeat remains read-only',$c::jetengine_taxonomy_prefetch($args,$field,'destinations')===$args&&!$wpdb->queries&&!$GLOBALS['writes']);
$c=MAD4B_Frontend_Contract_Monitor_V1::class;
$payload=['contract'=>$c::CONTRACT,'site_uuid'=>'fixture-site','checked_epoch'=>time(),'checks'=>array_fill_keys($c::CHECKS,'pass'),'evidence_sha256'=>str_repeat('a',64)];
function input($payload){return json_encode($payload);}
function denied($result,$code){return $result instanceof WP_Error&&$result->code===$code;}
check('wrong site rejected',denied($c::import(input($payload)),'frontend_contract_site_mismatch')&&!$GLOBALS['writes']);
check('empty identity rejected',denied($c::import(input(array_replace($payload,['site_uuid'=>'']))),'frontend_contract_site_mismatch'));
$GLOBALS['options']['mad4b_scp_site_profile_v2']=['site_uuid'=>'fixture-site'];
check('oversized rejected',denied($c::import(str_repeat('x',8193)),'frontend_contract_evidence_too_large'));
check('old observation rejected',denied($c::import(input(array_replace($payload,['checked_epoch'=>time()-601]))),'frontend_contract_time_invalid'));
check('incomplete inventory rejected',denied($c::import(input(array_replace($payload,['checks'=>[]]))),'frontend_contract_missing_checks'));
$GLOBALS['write_ok']=false;
check('failed persistence not reported stored',denied($c::import(input($payload)),'frontend_contract_write_failed'));
$GLOBALS['write_ok']=true;$GLOBALS['writes']=[];
$result=$c::import(input($payload));
check('valid exact-site inventory stored',$result['status']==='stored'&&$GLOBALS['writes']===[['option',$c::OPTION]]&&$GLOBALS['options'][$c::OPTION]['checks']===$payload['checks']);
$GLOBALS['writes']=[];
check('stale write rejected',denied($c::import(input(array_replace($payload,['checked_epoch'=>time()-20]))),'frontend_contract_stale_write')&&!$GLOBALS['writes']);
$c=MAD4B_Media_Gallery_Identity_V1::class;
$tmp=tempnam(sys_get_temp_dir(),'mad4b-gallery-');file_put_contents($tmp,'fixture media');
try{
 $sha=hash_file('sha256',$tmp);$entry=['source_id'=>100,'relative_file'=>'2026/01/photo.jpg','sha256'=>$sha,'language'=>'en'];
 $GLOBALS['files']=[21=>$tmp,22=>$tmp];$GLOBALS['types']=[21=>'attachment',22=>'attachment',70=>'elementor_library'];$GLOBALS['langs']=[21=>'es',22=>'en'];
 $wpdb->ids=[21,22];$GLOBALS['meta']=[70=>['dfsb_background_gallery'=>[100]]];$GLOBALS['options'][$c::OPTION]=['templates'=>['70'=>['meta_key'=>'dfsb_background_gallery','images'=>[$entry]]]];
 check('path traversal denied',$c::local_media(array_replace($entry,['relative_file'=>'2026/01/../photo.jpg']))===0);
 check('wrong digest rejected',$c::local_media(array_replace($entry,['sha256'=>str_repeat('b',64)]))===0);
 check('exact language and digest selects local media',$c::local_media($entry)===22&&$wpdb->args===['2026/01/photo.jpg']);
 check('inspect does not mutate',$c::inspect(70)['status']==='remappable'&&!$GLOBALS['writes']);
 $GLOBALS['reads']=0;
 $r=$c::repair(70);
 check('repair uses exact prior value and verifies readback',$r['status']==='repaired'&&$GLOBALS['meta'][70]['dfsb_background_gallery']===[22]&&$GLOBALS['writes']===[['meta',70,'dfsb_background_gallery']]);
 $GLOBALS['writes']=[];
 check('valid company gallery preserved',$c::repair(70)['status']==='valid_local_gallery'&&!$GLOBALS['writes']);
 $GLOBALS['meta'][70]['dfsb_background_gallery']=[777];
 check('unrecognized source gallery preserved',$c::repair(70)['reason']==='unknown_source_ids'&&!$GLOBALS['writes']);
 $GLOBALS['meta'][70]['dfsb_background_gallery']=[100];$GLOBALS['drift']=true;$GLOBALS['reads']=0;
 check('concurrent company edit preserved',$c::repair(70)['reason']==='gallery_changed_since_inspection'&&$GLOBALS['meta'][70]['dfsb_background_gallery']===[999]&&!$GLOBALS['writes']);
 $GLOBALS['drift']=false;$GLOBALS['meta'][70]['dfsb_background_gallery']=[100];$GLOBALS['write_ok']=false;
 check('failed update not reported repaired',$c::repair(70)['status']==='update_failed'&&$GLOBALS['meta'][70]['dfsb_background_gallery']===[100]);
}finally{unlink($tmp);}
echo "NATIVE_REMAINING_DEPENDENCIES_PASS\n";
