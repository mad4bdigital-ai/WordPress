<?php
define('ABSPATH','/fixture/');
function maybe_unserialize($v){return $v;}
function get_option($k,$default=null){$GLOBALS['reads'][]=$k;return $GLOBALS['options'][$k]??$default;}
class FixtureOptionsData {function get_items(){return $GLOBALS['pages'];}}
class Jet_Engine_Options_Page_Factory {
 public $slug='pricing-controls',$storage_type='separate',$page=['slug'=>'pricing-controls','option_prefix'=>true],$meta_box=[];
}
function jet_engine(){return $GLOBALS['jet'];}
require dirname(__DIR__,2).'/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/page-options-provider.php';
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
function fields($names){return array_map(static fn($n)=>['name'=>$n],$names);}
$stored=fields(['pricing_engine_enabled','tax_percent','service_fee_percent','tour_formula']);
$GLOBALS['pages']=[['slug'=>'pricing-controls','args'=>['storage_type'=>'separate','option_prefix'=>true],'meta_fields'=>$stored]];
$GLOBALS['jet']=(object)['options_pages'=>(object)['data'=>new FixtureOptionsData,'registered_pages'=>[]]];
$GLOBALS['options']=['pricing-controls_pricing_engine_enabled'=>'1','pricing-controls_booking_enabled'=>'0','pricing-controls_tour_formula'=>'base*travelers','pricing-controls_secret_token'=>'not-read'];
$GLOBALS['reads']=[];
$r=shared_product_pricing_field_inventory_v1();
check($r['state']==='stored_definition_only'&&count($r['effective_names'])===4,'stored_before_factory');
check(shared_product_pricing_controls_raw_v1()['booking_enabled']===null,'unregistered_value_not_read');
$f=new Jet_Engine_Options_Page_Factory;
$f->meta_box=array_merge($stored,fields(['booking_enabled','fixture_repeater','secret_token']),[['type'=>'html']]);
$GLOBALS['jet']->options_pages->registered_pages=['pricing-controls'=>$f];
$r=shared_product_pricing_field_inventory_v1();
check($r['state']==='native_runtime_observed'&&$r['runtime_added_names']===['booking_enabled','fixture_repeater','secret_token'],'runtime_additions_discovered');
check($r['runtime_removed_names']===[]&&$r['mutation_performed']===false,'observation_only');
check(shared_product_pricing_controls_raw_v1()['booking_enabled']==='0','runtime_registered_control_value');
check(!in_array('pricing-controls_secret_token',$GLOBALS['reads'],true)&&!in_array('pricing-controls_fixture_repeater',$GLOBALS['reads'],true),'inventory_does_not_read_unapproved_values');
$f->meta_box=array_values(array_filter($f->meta_box,static fn($x)=>($x['name']??'')!=='tour_formula'));
$r=shared_product_pricing_field_inventory_v1();
check($r['runtime_removed_names']===['tour_formula']&&shared_product_pricing_controls_raw_v1()['tour_formula']===null,'removed_field_not_read');
$f->meta_box[]=['name'=>'booking_enabled'];
$GLOBALS['reads']=[];
check(shared_product_pricing_field_inventory_v1()===null&&shared_product_pricing_controls_raw_v1()['pricing_engine_enabled']===null&&!$GLOBALS['reads'],'duplicate_runtime_field_rejected');
$f->meta_box=$stored;$f->storage_type='default';
check(shared_product_pricing_field_inventory_v1()===null,'storage_mismatch_rejected');
$f->storage_type='separate';$f->page['option_prefix']=false;
check(shared_product_pricing_field_inventory_v1()===null,'prefix_mismatch_rejected');
$f->page['option_prefix']=true;$f->page['slug']='other';
check(shared_product_pricing_field_inventory_v1()===null,'identity_mismatch_rejected');
$f->page['slug']=$f->slug;$f->meta_box=fields(['tax_percent','service_fee_percent']);
check(shared_product_pricing_field_inventory_v1()===null,'runtime_signature_missing_rejected');
$GLOBALS['jet']->options_pages->registered_pages=['pricing-controls'=>new stdClass];
check(shared_product_pricing_field_inventory_v1()===null,'unexpected_factory_rejected');
