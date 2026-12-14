<?php
define('ABSPATH',__DIR__);
class WP_Term{function __construct(public int $term_id,public string $slug,public int $parent=0,public string $name=''){}}
class WP_Error{}
$GLOBALS['hooks']=[];$GLOBALS['mode']='disabled';$GLOBALS['late']=false;$GLOBALS['queries']=[];$GLOBALS['lang']='fr';$GLOBALS['relation']=1;$GLOBALS['actor']=false;$GLOBALS['writes']=0;
function is_wp_error($x){return $x instanceof WP_Error;}
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function did_action($h){return (int)$GLOBALS['late'];}
function apply_filters($h,$v,...$args){return match($h){'wpml_current_language'=>$GLOBALS['lang'],'wpml_default_language'=>'en',default=>$v};}
function do_action($h,...$a){if($h==='wpml_switch_language')$GLOBALS['lang']=$a[0];}
function absint($v){return abs((int)$v);}
function wp_strip_all_tags($v){return strip_tags($v);}
function get_post_type($id){return match($id){1=>'properties',2=>'units',10=>'tours-and-activities',default=>'property-rates'};}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_posts($args){$GLOBALS['queries'][]=$args;return $args['post_type']==='property-rates'?range(1000,1601):range(2000,2060);}
function update_meta_cache($type,$ids){$GLOBALS['primed']=count($ids);}
function wp_get_object_terms($id,$tax,$args){return match($tax){'property-types'=>['nile-cruise'],'tour-types'=>['packages'],'programs'=>[8001],default=>[]};}
function get_term($id,$tax){return $GLOBALS['terms'][$id]??false;}
function term_exists($id,$tax){return isset($GLOBALS['terms'][$id])?$id:0;}
function get_terms($a){$out=array_values($GLOBALS['terms']);if(isset($a['slug']))$out=array_values(array_filter($out,fn($t)=>$t->slug===$a['slug']));if(isset($a['parent']))$out=array_values(array_filter($out,fn($t)=>$t->parent===$a['parent']));if(($a['fields']??'')==='ids')$out=array_column($out,'term_id');return !empty($a['number'])?array_slice($out,0,$a['number']):$out;}
function get_term_meta($id,$key,$single){if($key==='program_itinerary'&&$id>=8001&&$id!==8003)return array_map(fn($i)=>['title'=>'Day '.$i,'description'=>'Fixture','number'=>$i],range(1,$id===8001?5:4));return '';}
function get_woocommerce_currencies(){return ['USD'=>'Dollar'];}
function abk_entity_map(){return ['relation_id'=>12,'relation_table_suffix'=>'jet_rel_default'];}
function get_taxonomy($x){return (object)['cap'=>(object)['manage_terms'=>'manage_terms']];}
function current_user_can($c){return $GLOBALS['actor'];}
function wp_verify_nonce($n,$a){return $n==='valid'&&$a==='mad4b_accommodation_type';}
function sanitize_text_field($v){return $v;}
function wp_unslash($v){return $v;}
function update_term_meta(...$a){$GLOBALS['writes']++;}
class FixtureDB{public $prefix='wp_';function prepare($q,...$a){return $q;}function get_var($q){return $GLOBALS['relation'];}}$wpdb=new FixtureDB();
class MAD4B_Company_Runtime_Capability_Contract_V1{static function operational_provider_fallback_enabled(){return in_array($GLOBALS['mode'],['commerce','presentation'],true);}}
class MAD4B_Property_Cruise_Runs_V1{static function isCruise($id){return $id===1;}}
class MAD4B_Stay_Layered_Pricing_V1{static function effectiveRateWindow($id){return ['valid'=>true,'start'=>'2026-12-01','end'=>'2027-01-01'];}}
$terms=[8000=>new WP_Term(8000,'egypt-nile-cruises',0,'Nile'),8001=>new WP_Term(8001,'4-nights-5-day-itinerary',8000,'Five days'),8002=>new WP_Term(8002,'3-nights-4-day-itinerary',8000,'Four days'),8003=>new WP_Term(8003,'7-nights-8-day-itinerary',8000,'Eight days')];
for($i=8004;$i<=8170;$i++)$terms[$i]=new WP_Term($i,'program-'.$i,8000,'Program '.$i);
$base=['prop_related_property_id'=>1,'prop_price_unit'=>'per_person_night','base_amount'=>'100','currency'=>'USD','stop_sale'=>'0','mad4b_rate_scope_v1'=>'unit','prop_related_unit_id'=>2];
$meta=[1=>['prop_start_price'=>'80','prop_base_currency'=>'USD','prop_direct_price_unit'=>'per_person_night'],2=>['_mad4b_direct_cost_v1'=>['contract'=>'mad4b.private-direct-acquisition-cost.v1','amount'=>'50','currency'=>'USD','price_unit'=>'per_person_night']],10=>['tour_mode'=>'cruise_tour'],1601=>$base];
$n=0;function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
require dirname(__DIR__).'/modules/presentation/native-cruise-commercial-dependencies-loader-v1.php';
$l=MAD4B_Native_Cruise_Commercial_Dependencies_Loader_V1::class;
ck($l::boot()===['state'=>'runtime_not_selected']&&!$hooks,'disabled runtime stays unloaded');
$requested=$argv[1]??'commerce';$mode=$requested==='existing'?'commerce':$requested;$late=true;
ck($l::boot()===['state'=>'registration_already_completed']&&!$hooks,'late runtime stays unloaded');$late=false;
if($requested==='existing'){
 require dirname(__DIR__).'/modules/presentation/native-cruise-program-composer-v1.php';
 require dirname(__DIR__).'/modules/presentation/native-nile-program-first-editor-v1.php';
 require dirname(__DIR__).'/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
 require dirname(__DIR__).'/modules/presentation/native-cruise-price-source-fallback-v1.php';
 $mode='commerce';$before=count($hooks);ck(array_unique(array_values($l::boot()))===['existing_owner']&&count($hooks)===$before,'all legacy owners retained without duplicate hooks');echo "PASS $n assertions\n";exit;
}
ck(array_unique(array_values($l::boot()))===['loaded'],'four providers loaded');
$before=count($hooks);ck(array_unique(array_values($l::boot()))===['existing_owner']&&count($hooks)===$before,'repeat boot has no duplicate hooks');
$p=MAD4B_Cruise_Price_Source_Fallback_V1::class;$r=$p::preview(1,'2026-12-14',4,2,2);
ck($r['source']['id']===1601&&$r['source']['source']==='unit_rate'&&$primed===602&&$queries[0]['posts_per_page']===-1,'uncapped price catalog selects dated unit rate beyond 500');
ck($r['margin_already_included']===true&&$r['cost_reference']['amount']===50.0&&!$r['cost_certified']&&!$r['checkout_ready'],'retail and private cost remain separate without approval');
$relation=0;$p::resetCache();$r=$p::preview(1,'2026-12-14',4,2,2);
ck(($r['reason']??'')==='unit_property_relation_unverified'&&!$r['price_basis_ready'],'foreign cabin denied for all sources');
$relation=2;$p::resetCache();ck(($p::preview(1,'2026-12-14',4,2,2)['reason']??'')==='unit_property_relation_unverified','ambiguous cabin relation denied');
$relation=1;$meta[1601]['stop_sale']='1';$p::resetCache();$r=$p::preview(1,'2026-12-14',4,2,2);
ck($r['source']['source']==='unit_direct'&&!$r['cost_certified'],'stop sale falls back to private reference only');
unset($meta[2]['_mad4b_direct_cost_v1']);$p::resetCache();$r=$p::preview(1,'2026-12-14',4,2,2);
ck($r['source']['source']==='property_direct'&&$r['source']['price_kind']==='sell','historical retail is not cost');
$c=MAD4B_Cruise_Program_Composer_V1::class;
ck($c::definition(8003)['status']==='ready','combined definition uses local term identity');
ck($c::compose(8003)['status']==='route_variant_required','explicit variant required');
foreach(['luxor_roundtrip','aswan_roundtrip','luxor_to_aswan_leisure','aswan_to_luxor_leisure'] as $variant){$r=$c::compose(8003,$variant);ck($r['day_count']===8&&$r['status']==='preview_requires_supplier_confirmation'&&!$r['commercial_authority'],'composed '.$variant);}
$e=MAD4B_Nile_Program_First_Editor_V1::class;$opts=$e::program_options(10);
ck(count($opts)===169&&$lang==='fr','uncapped native program options and WPML language restored');
$r=$e::checklist(10);ck($r['programs']===[8001]&&count($r['rate_ids'])===61,'taxonomy authority and complete rate census');
$g=MAD4B_Package_Stage_Rate_Guard_V1::class;
ck($g::applies(10)&&$lang==='fr','original package source guard available');
$_POST=['mad4b_accommodation_type_nonce'=>'valid','mad4b_is_accommodation_v1'=>'true'];$g::saveAccommodationType(1);
ck($writes===0,'taxonomy write denied without capability');
$actor=true;$_POST['mad4b_accommodation_type_nonce']='invalid';$g::saveAccommodationType(1);
ck($writes===0,'taxonomy write denied without valid nonce');
$_POST['mad4b_accommodation_type_nonce']='valid';$g::saveAccommodationType(1);
ck($writes===1,'authorized explicit taxonomy write only');
echo "PASS $n assertions\n";
