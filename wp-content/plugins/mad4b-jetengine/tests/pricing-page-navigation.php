<?php
define('ABSPATH','/fixture/');
class Jet_Engine_Options_Page_Factory {
 public $slug='fixture-pricing',$page=['slug'=>'fixture-pricing'],$meta_box=[];
}
class MAD4B_JetEngine_Pricing_Controls_Access_V1 {
 const SOURCE_SLUG='fixture-pricing',PUBLIC_ALIAS='dynamic-pricing-controls';
 static function authorized():bool{return $GLOBALS['allowed'];}
 static function canonical_url():string{return '/wp-admin/admin.php?page='.self::PUBLIC_ALIAS;}
}
function jet_engine(){return $GLOBALS['jet'];}
function current_user_can($cap){return in_array($cap,$GLOBALS['caps'],true);}
function admin_url($s){return '/wp-admin/'.$s;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
require dirname(__DIR__).'/modules/functional-modes/class-pricing-page-navigation.php';
require dirname(__DIR__).'/modules/functional-modes/class-pricing-workspace.php';
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$allowed=true;$caps=['commerce_manage_pricing'];$menu=[];$submenu=[];
$factory=new Jet_Engine_Options_Page_Factory;
$factory->meta_box=array_map(static fn($n)=>['name'=>$n],['pricing_engine_enabled','tax_percent','service_fee_percent','runtime_added']);
$jet=(object)['options_pages'=>(object)['registered_pages'=>['fixture-pricing'=>$factory]]];
$n=MAD4B_Pricing_Page_Navigation_V1::class;
ck($n::matches('fixture-pricing')&&$n::matches('dynamic-pricing-controls')&&!$n::matches('unrelated'),'existing_route_scope');
ck($n::native_fields()===$factory->meta_box,'native_runtime_fields_exact');
ck($n::url()===null,'unregistered_menu_hidden');
$submenu=['workspace'=>[['Controls','commerce_manage_pricing','fixture-pricing']]];
ck($n::url()==='/wp-admin/admin.php?page=dynamic-pricing-controls','native_menu_alias');
ck(count(array_filter(MAD4B_Pricing_Workspace_V1::tabs(),static fn($x)=>$x['id']==='controls'))===1,'workspace_one_controls_tab');
$_GET=['page'=>'fixture-pricing'];ck(MAD4B_Pricing_Workspace_V1::active()==='controls','workspace_active_native');
$allowed=false;ck($n::url()===null,'original_access_denial');
$allowed=true;$caps=[];ck($n::url()===null,'native_menu_capability_denial');
$caps=['commerce_manage_pricing'];$factory->meta_box[]=['name'=>'tax_percent'];
ck($n::native_fields()===null&&$n::url()===null,'duplicate_factory_field_rejected');
array_pop($factory->meta_box);$factory->page['slug']='other';
ck($n::url()===null,'factory_identity_mismatch');
$factory->page['slug']=$factory->slug;$jet->options_pages->registered_pages=[];
ck($n::url()===null,'missing_factory');
