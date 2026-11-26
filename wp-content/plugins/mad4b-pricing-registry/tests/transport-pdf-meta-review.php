<?php
define('ABSPATH',__DIR__);define('WP_CLI',true);
require dirname(__DIR__).'/tools/review-pdf-vehicle-meta-v2.php';
$c=MAD4B_Transport_PDF_Meta_Review_V2::class;
function ck($a,$label){if(!$a)throw new RuntimeException($label);echo "PASS $label\n";}
$e=['hiace'=>1600,'luxury_7_seats'=>1400,'limousine'=>1300,'coaster'=>2600,'bus'=>4650];
ck($c::classify($e,$e)==='correct','correct exact row');
$x=$e;[$x['hiace'],$x['luxury_7_seats']]=[$x['luxury_7_seats'],$x['hiace']];
ck($c::classify($x,$e)==='reversed','inverted exact row');
$x['bus']=1;ck($c::classify($x,$e)==='conflict','unrelated cell drift');
$x=$e;unset($x['hiace']);ck($c::classify($x,$e)==='conflict','missing field');
$x=$e;$x['extra']=1;ck($c::classify($x,$e)==='conflict','extra field');
$e['luxury_7_seats']=null;$x=$e;$x['luxury_7_seats']='';ck($c::classify($x,$e)==='correct','blank remains unavailable');
$x['luxury_7_seats']=0;ck($c::classify($x,$e)==='conflict','zero not missing');
ck($c::ids('[12,13,12]')===[12,13],'JSON link normalization');
ck($c::ids('12|13')===[12,13],'pipe link normalization');
ck($c::ids(['12','bad',0,13])===[12,13],'strict positive link normalization');
final class MAD4B_SCP_Site_Profile {
 static function site_urls_match_enrollment(){return $GLOBALS['enrolled'];}
 static function site_uuid(){return 'fixture-uuid';}
}
function home_url($p){return 'https://fixture.invalid'.$p;}
function wp_get_environment_type(){return 'staging';}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_posts($q){return $GLOBALS['by_type'][$q['post_type']]??[];}
function get_post_meta($id,$key,$single=true){$v=$GLOBALS['meta'][$id][$key]??'';return $single?$v:($key===MAD4B_Transport_PDF_Meta_Review_V2::FIELD&&isset($GLOBALS['duplicate'][$id])?[$v,$v]:[$v]);}
function get_post_status($id){return 'draft';}
function apply_filters($name,$v,...$args){
 if($name==='wpml_active_languages')return ['en'=>[]];
 if($name==='wpml_post_language_details')return ['language_code'=>'en'];
 return $v;
}
$GLOBALS['enrolled']=true;$GLOBALS['by_type']=['transportations'=>[],'transport-rates'=>[700],'tour-rates'=>[800,801,802,803]];
$source=require dirname(__DIR__).'/data/transport-pdf-2026-localized.php';
$i=100;
foreach($source['rows'] as $row){
 if($row['city']!=='Cairo')continue;
 $i++;$GLOBALS['by_type']['transportations'][]=$i;
 $v=$row['vehicle_rates_unverified'];[$v['hiace'],$v['luxury_7_seats']]=[$v['luxury_7_seats'],$v['hiace']];
 $GLOBALS['meta'][$i]=[$c::FIELD=>$v,$c::KEY_FIELD=>$row['source_key'],$c::LANG_FIELD=>'en',$c::SHA_FIELD=>$source['source_sha256']];
}
$GLOBALS['meta'][700]=['source_post_id'=>101];
$GLOBALS['meta'][800]=['related_transportations_id'=>'101|999'];
$GLOBALS['meta'][801]=['_mad4b_transport_stages_v1'=>[['transport_ids'=>[102]]]];
$GLOBALS['meta'][802]=['_mad4b_transport_component_cost_inputs_v1'=>[['transportation_id'=>103]]];
$GLOBALS['meta'][803]=['related_transportations_id'=>[999]];
$p=$c::review($source);
ck(count($p['entries'])===13&&!$p['issues']&&!$p['authorizing']&&!$p['mutation_performed'],'complete exact scoped preview');
ck($p['transport_rate_refs']===[700]&&$p['tour_rate_refs']===[800,801,802],'all three original tour reference forms');
ck($p['review_sha256']===$c::review($source)['review_sha256'],'deterministic review digest');
ck($p['entries'][0]['before']['bus']===$p['entries'][0]['after']['bus']&&$p['entries'][0]['before']['hiace']===$p['entries'][0]['after']['luxury_7_seats'],'only two columns exchanged');
$GLOBALS['duplicate'][101]=true;$p=$c::review($source);
ck($p['entries'][0]['state']==='conflict'&&count($p['issues'])===1,'duplicate raw metadata rejected');
$GLOBALS['duplicate']=[];$GLOBALS['meta'][101][$c::LANG_FIELD]='es';
$p=$c::review($source);ck(count($p['issues'])>0,'language mismatch detected');
$GLOBALS['enrolled']=false;
try{$c::review($source);throw new LogicException('accepted unenrolled site');}catch(RuntimeException $e){ck($e->getMessage()==='site_not_enrolled','unenrolled site rejected');}
