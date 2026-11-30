<?php
define('ABSPATH','/fixture/');
class Jet_Engine_Options_Page_Factory {
 public $slug='fixture',$page=['slug'=>'fixture'],$show_in_rest=[];
}
class MAD4B_SCP_Runtime_Maintenance_Lease {
 static function preflight($r){return ['contract'=>'fixture','classification'=>'CLEAR','active'=>false,'safe_to_acquire'=>true,'token'=>'not-for-output','read_only'=>true,'mutation_performed'=>false];}
}
function shared_product_pricing_options_page(){return $GLOBALS['definition'];}
function jet_engine(){return $GLOBALS['jet'];}
function rest_get_server(){return new class{
 function get_routes(){return [
 '/jet-engine/v2/edit-options-page/(?P<id>[\d]+)'=>[['methods'=>['POST'=>true]]],
 '/jet-engine/v2/get-options-pages'=>[['methods'=>['GET'=>true]]],
 '/wp/v2/settings'=>[['methods'=>['GET'=>true]],['methods'=>['POST'=>true]]],
 '/unrelated'=>[['methods'=>['POST'=>true]]],
 ];}};}
function has_action($a,$b){return false;}
function wp_using_ext_object_cache(){return true;}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
require dirname(__DIR__).'/pricing-writer-inventory.php';
$definition=['slug'=>'fixture'];$factory=new Jet_Engine_Options_Page_Factory;
$jet=(object)['options_pages'=>(object)['registered_pages'=>['fixture'=>$factory]]];
$r=mad4b_pricing_writer_inventory_v1();
ck($r['state']==='OBSERVED_SURFACES_ONLY'&&$r['native_factory_observed'],'native_factory_discovered');
ck(count($r['definition_mutation_routes'])===1&&$r['settings_mutation_route_observed'],'mutation_routes_observed_without_dispatch');
ck($r['rest_exposed_fields']===[]&&!$r['admin_save_callback_registered'],'cli_context_not_admin_registration');
ck(!$r['writer_quiescence_verified']&&!$r['authorization_issued']&&!$r['mutation_performed'],'no_authority_or_quiescence_inferred');
ck(!isset($r['maintenance']['token'])&&$r['maintenance']['safe_to_acquire'],'lease_summary_only');
$factory->show_in_rest=[['name'=>'fixture_field']];
$r=mad4b_pricing_writer_inventory_v1();ck($r['rest_exposed_fields']===['fixture_field'],'dynamic_field_exposure');
$factory->show_in_rest[]=['name'=>'fixture_field'];
ck(mad4b_pricing_writer_inventory_v1()['state']==='UNVERIFIED','duplicate_fields_rejected');
$factory->show_in_rest=[];$factory->page['slug']='other';
ck(mad4b_pricing_writer_inventory_v1()['state']==='UNVERIFIED','factory_mismatch_rejected');
$definition=null;ck(mad4b_pricing_writer_inventory_v1()['state']==='UNVERIFIED','missing_definition_rejected');
