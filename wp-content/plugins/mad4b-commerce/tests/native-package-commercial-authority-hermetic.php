<?php
define('ABSPATH',__DIR__);
class WP_Error{function __construct(public string $code,...$a){}function get_error_code(){return $this->code;}}
class WP_Post{function __construct(public int $ID,public string $post_type){}}
class WP_Term{function __construct(public int $term_id,public string $slug){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}function add_filter(...$a){}
function apply_filters($n,$v,...$a){return $v;}
function current_user_can($cap,...$a){return $GLOBALS['actor']&&!in_array($cap,$GLOBALS['denied'],true);}
function get_post_type($id){return [11=>'tours-and-activities',21=>'tour-rates',31=>'properties'][ $id ]??false;}
function get_post_status($id){return 'publish';}
function get_post_meta(...$a){return '';}
function get_option($k,$d=false){return $d;}
function abk_entity_map(){return ['property_post_type'=>'properties','rate_post_type'=>'property-rates'];}
function wp_get_post_terms($id,$tax,$a){return $tax==='property-types'?[1]:[];}
function get_ancestors(...$a){return [];}
function get_term($id,$tax){return new WP_Term($id,$tax==='property-types'?'hotel':'bed-breakfast');}
function get_term_by($field,$slug,$tax){return in_array($slug,['bed-breakfast','half-board'],true)?new WP_Term(10,$slug):false;}
function sanitize_text_field($v){return $v;}function wp_unslash($v){return $v;}function sanitize_key($v){return $v;}
function wp_verify_nonce($n,$a){return $n==='valid'&&$a==='mad4b_meal_base_edit_31';}
function update_post_meta(...$a){$GLOBALS['writes'][]=$a;return true;}
function add_post_meta(...$a){$GLOBALS['writes'][]=$a;return true;}
function delete_post_meta(...$a){$GLOBALS['writes'][]=$a;return true;}
function add_option($k,...$a){if($GLOBALS['busy'])return false;$GLOBALS['locks'][$k]=true;return true;}
function delete_option($k){unset($GLOBALS['locks'][$k]);}
function get_current_blog_id(){return 1;}
class FixtureDB{function prepare($s,...$a){return $s;}function get_var($s){if(str_contains($s,'GET_LOCK'))return $GLOBALS['busy']?0:1;$GLOBALS['releases']++;return 1;}}
$wpdb=new FixtureDB();$actor=false;$denied=[];$writes=[];$locks=[];$busy=false;$releases=0;$n=0;
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
function err($r,$code){return is_wp_error($r)&&$r->code===$code;}
$p=dirname(__DIR__).'/modules/commerce/native-package-commercial/';
require $p.'005-mad4b-hotel-meal-base-policy.php';
require $p.'mad4b-package-supplier-admission-v1.php';
$meal=MAD4B_Hotel_Meal_Base_Policy_V1::class;$post=new WP_Post(31,'properties');
$_POST=['mad4b_meal_base_nonce'=>'valid','mad4b_meal_base_override'=>'half-board'];
$meal::save(31,$post);ck(!$writes,'meal actor denied');
$actor=true;$_POST['mad4b_meal_base_nonce']='wrong';$meal::save(31,$post);ck(!$writes,'meal nonce denied');
$_POST['mad4b_meal_base_nonce']='valid';$meal::save(31,new WP_Post(21,'tour-rates'));ck(!$writes,'meal cross-object denied');
$_POST['mad4b_meal_base_override']='unknown';$meal::save(31,$post);ck(!$writes,'invalid board denied');
$_POST['mad4b_meal_base_override']='half-board';$meal::save(31,$post);ck($writes===[[31,$meal::OVERRIDE,'half-board']],'authorized exact property override only');
$writes=[];$_POST=[];$a=MAD4B_Package_Supplier_Admission_V1::class;$digest=str_repeat('a',64);
$cases=[
 ['stay',fn($sha)=>$a::receiptIntakeApply(11,90,'2027-01-01','hotel',[],$sha),'stay_intake_forbidden','stay_intake_busy','stay_intake_native_provider_missing'],
 ['entrance',fn($sha)=>$a::entranceReceiptIntakeApply(11,90,'2027-01-01',2,'US',[],$sha),'entrance_receipt_intake_forbidden','entrance_receipt_intake_busy','entrance_receipt_provider_missing'],
 ['road',fn($sha)=>$a::roadReceiptIntakeApply(11,90,21,'2027-01-01',2,0,[],$sha),'road_receipt_intake_forbidden','road_receipt_intake_busy','road_receipt_scope_invalid'],
];
foreach($cases as [$label,$apply,$forbidden,$locked,$missing]){
 $actor=false;ck(err($apply($digest),$forbidden)&&!$writes&&!$locks,"$label actor denied");
 $actor=true;$denied=['manage_woocommerce'];ck(err($apply($digest),$forbidden)&&!$writes&&!$locks,"$label partial capability denied");$denied=[];
 ck(err($apply('invalid'),$forbidden)&&!$writes&&!$locks,"$label invalid digest denied");
 $busy=true;ck(err($apply($digest),$locked)&&!$writes&&!$locks,"$label busy lock denied");$busy=false;
 ck(err($apply($digest),$missing)&&!$writes&&!$locks,"$label missing native provider fails closed");
}
ck($releases===1,'entrance lock released after failed review');
echo "PASS $n assertions\n";
