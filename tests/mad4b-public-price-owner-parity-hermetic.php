<?php
define('ABSPATH','/');
define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
$fixture=sys_get_temp_dir().'/mad4b-price-owner-'.bin2hex(random_bytes(8));
mkdir($fixture,0700);
define('WPMU_PLUGIN_DIR',$fixture);
$file=$fixture.'/mad4b-eligible-tour-price-display-staging.php';
$bytes=base64_decode(file_get_contents(__DIR__.'/fixtures/public-price-predecessor/mad4b-eligible-tour-price-display-staging.php.b64'));
if(hash('sha256',$bytes)!=='0e3489fa717cb10f58659e1e6ab8da0794d9707553676fc071791f0ac868ba0c')throw new RuntimeException('historical fixture drift');
file_put_contents($file,$bytes);
register_shutdown_function(static function()use($file,$fixture){unlink($file);rmdir($fixture);});
class WP_Error{function __construct(private string $code){} function get_error_code(){return $this->code;}}
class Travel_Tour_Rate_Display{
 static function resolve($id,$day){return $GLOBALS['authority'];}
 static function language_ids($id){return [19];}
 static function shortcode($atts){return 'legacy';}
}
class Travel_Season_Calendar{
 static function get_config($id){return ['season_enabled'=>'1'];}
 static function validate($cfg){return true;}
 static function contains($id,$day){return true;}
}
function add_action($hook,$cb,$priority=10){$GLOBALS['hooks'][$hook][$priority][]=$cb;}
function add_shortcode($tag,$cb){$GLOBALS['shortcode_tags'][$tag]=$cb;}
function shortcode_exists($tag){return isset($GLOBALS['shortcode_tags'][$tag]);}
function get_post_type($id){return $id===19?'tours-and-activities':(in_array($id,[99,100],true)?'tour-rates':'post');}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_the_ID(){return 19;}
function absint($v){return abs((int)$v);}
function shortcode_atts($defaults,$atts,$tag=''){return array_replace($defaults,$atts);}
function current_time($format){return '2026-12-14';}
function apply_filters($tag,$v,...$args){return $tag==='wpml_current_language'?'en':$v;}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_woocommerce_currencies(){return ['USD'=>'Dollar'];}
function get_woocommerce_currency(){return 'USD';}
function pricing_currency_convert($value,$source,$target){return $source===$target&&is_numeric($value)?(float)$value:null;}
function pricing_audience_quote(...$args){return ['status'=>'unavailable'];}
class MAD4B_Tour_Rate_Language_Policy_V1{
 static function resolve_context($tour){return ['query_tour_id'=>$GLOBALS['query_parent']??$tour];}
}
class ReadonlyPriceSQL{
 public string $postmeta='wp_postmeta';
 function prepare($query,...$args){
  if($query!=="SELECT DISTINCT post_id FROM wp_postmeta WHERE meta_key='related_tour_id' AND meta_value IN (%s)"||$args!==['19'])throw new RuntimeException('Unexpected SQL or parent scope');
  return $query;
 }
 function get_col($query){return [99,100];}
}
function shared_product_eligible_tour_rate_ids($tour){return $tour===19?$GLOBALS['eligible']:[];}
function shared_product_eligible_tour_rate_ids_for_day($tour,$day){$GLOBALS['day_calls'][]=$day;return $tour===19?($GLOBALS['eligible_by_day'][$day]??$GLOBALS['eligible']):[];}
function shared_product_price_source_policy($mode){return ['fallback'=>$GLOBALS['fallback']??'next_valid'];}
function wp_get_object_terms($id,$tax,$args){return $GLOBALS['seasons'][$id]??[];}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return esc_attr($s);}
function __($s,$d){return $s;}
function number_format_i18n($n,$d){return number_format($n,$d);}
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$GLOBALS['shortcode_tags']=['etg_dynamic_tour_price'=>[Travel_Tour_Rate_Display::class,'shortcode'],'travel_dynamic_tour_price'=>[Travel_Tour_Rate_Display::class,'shortcode']];
$GLOBALS['meta']=[19=>['start_price'=>1780,'tour_base_currency'=>'USD'],99=>['tour_rate_start_date'=>strtotime('2026-10-01 UTC'),'tour_rate_end_date'=>strtotime('2027-04-30 UTC'),'base_currency'=>'USD','double_price'=>2310],100=>['tour_rate_start_date'=>strtotime('2026-10-01 UTC'),'tour_rate_end_date'=>strtotime('2027-04-30 UTC'),'base_currency'=>'USD','double_price'=>1900]];
$GLOBALS['seasons']=[99=>[1],100=>[1]];
$GLOBALS['mad4b_catalog_rate_lookup_v1']=['19'=>[99,100]];
$GLOBALS['eligible']=[99];
$GLOBALS['authority']=['source'=>'tour-rates','rates'=>['USD'=>['price'=>2310,'currency'=>'USD']]];
require $file;
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/local-tour-public-price-v1.php';
foreach($GLOBALS['hooks']['init'][85] as $cb)$cb();
$legacy=$GLOBALS['shortcode_tags']['etg_dynamic_tour_price'];
check(mad4b_public_price_known_predecessor_v1($legacy),'exact historical MU predecessor identified');
check(!mad4b_public_price_known_predecessor_v1(static fn()=>null),'unknown local callback preserved');
foreach($GLOBALS['hooks']['init'][PHP_INT_MAX] as $cb)$cb();
$r=shared_lab_tour_price_resolve_uncached(19);
check($r['source']==='tour-rates'&&$r['best']['rate_id']===99&&$r['best']['final']===2310.0,'native intersection preserves eligible rates only');
foreach(['etg_dynamic_tour_price','travel_dynamic_tour_price'] as $tag){
 $cb=$GLOBALS['shortcode_tags'][$tag];
 check($cb!==$legacy&&str_contains($cb(['tour_id'=>19]),'data-rate-id="99"'),'native renderer owns '.$tag);
}
$map=$GLOBALS['mad4b_catalog_rate_lookup_v1'];unset($GLOBALS['mad4b_catalog_rate_lookup_v1']);
$GLOBALS['wpdb']=new ReadonlyPriceSQL();
check(shared_lab_tour_price_resolve_uncached(19)===$r,'prepared parent-scoped read equals catalog map');
$GLOBALS['mad4b_catalog_rate_lookup_v1']=$map;
$GLOBALS['query_parent']=0;
check(shared_lab_tour_price_resolve_uncached(19)['reason']==='rate_unavailable','unresolved language parent does not admit rates');
unset($GLOBALS['query_parent']);
$future=shared_lab_tour_price_resolve_uncached(19,'2027-01-15');
check($future['best']['rate_id']===99&&$future['best']['final']===2310.0,'future date preserves native intersection');
check(in_array('2027-01-15',$GLOBALS['day_calls'],true),'explicit date passed to native owner');
$GLOBALS['eligible_by_day']['2027-01-15']=[];
check(shared_lab_tour_price_resolve_uncached(19,'2027-01-15')['reason']==='rate_unavailable','future date cannot bypass empty native eligibility');
unset($GLOBALS['eligible_by_day']);
$old_start=$GLOBALS['meta'][99]['tour_rate_start_date'];
$GLOBALS['meta'][99]['tour_rate_start_date']=strtotime('2027-02-01 UTC');
$GLOBALS['eligible_by_day']=['2027-01-15'=>[],'2027-02-01'=>[99]];
$future=shared_lab_tour_price_resolve_uncached(19,'2027-01-15');
check($future['period']==='upcoming'&&$future['best']['rate_id']===99,'nearest upcoming qualifies at native start day');
$GLOBALS['eligible_by_day']['2027-02-01']=[];
check(shared_lab_tour_price_resolve_uncached(19,'2027-01-15')['reason']==='rate_unavailable','upcoming also fails closed without native eligibility');
unset($GLOBALS['eligible_by_day']);
$GLOBALS['meta'][99]['tour_rate_start_date']=$old_start;
$GLOBALS['eligible']=[];
check(shared_lab_tour_price_resolve_uncached(19)['reason']==='rate_unavailable','empty native eligibility remains unavailable');
$GLOBALS['eligible']=[99];
$GLOBALS['seasons'][99]=[];
check(shared_lab_tour_price_resolve_uncached(19)['reason']==='rate_unavailable','missing season does not become eligible');
$GLOBALS['authority']=new WP_Error('etg_no_valid_tour_rate');
check(shared_lab_tour_price_resolve_uncached(19)['reason']==='etg_no_valid_tour_rate','strict source rejection preserved');
$GLOBALS['authority']=new WP_Error('etg_rate_explicitly_stopped');
check(shared_lab_tour_price_resolve_uncached(19)['reason']==='etg_rate_explicitly_stopped','stop sale rejection preserved');
$GLOBALS['authority']=new WP_Error('etg_price_unavailable');$GLOBALS['fallback']='strict';
check(shared_lab_tour_price_resolve_uncached(19)['reason']==='etg_price_unavailable','strict fallback not overridden');
$GLOBALS['fallback']='next_valid';
check(shared_lab_tour_price_resolve_uncached(19)['best']['final']===1780.0,'existing permitted fallback preserved');
$unknown=static fn()=>'custom';
$GLOBALS['shortcode_tags']['etg_dynamic_tour_price']=$unknown;
foreach($GLOBALS['hooks']['init'][PHP_INT_MAX] as $cb)$cb();
check($GLOBALS['shortcode_tags']['etg_dynamic_tour_price']===$unknown,'custom owner left untouched');
echo "PUBLIC_PRICE_OWNER_PARITY_PASS $n\n";
