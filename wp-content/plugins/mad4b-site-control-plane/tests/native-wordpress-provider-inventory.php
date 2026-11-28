<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
function get_option($key,$default=null){return $default;}
function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}
class FixtureAbility{private string $name; function __construct(string $name){$this->name=$name;}function get_name(){return $this->name;}}
require dirname(__DIR__).'/includes/class-mad4b-authority-enrollment-read-interface.php';
function ck($ok,$label){if(!$ok)throw new Exception($label);echo "PASS $label\n";}
$c=MAD4B_Authority_Enrollment_Read_Interface::class;
$r=$c::native_provider_inventory();ck(!$r['provider_loaded']&&!$r['registration_complete'],'missing provider');
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
$names=MAD4B_SCP_Delegation_Mode::native_write_abilities();$GLOBALS['abilities']=[];
foreach($names as $name)$GLOBALS['abilities'][$name]=new FixtureAbility($name);
$GLOBALS['abilities']['mad4b/unreviewed-fixture']=new FixtureAbility('mad4b/unreviewed-fixture');
$r=$c::native_provider_inventory();ck($r['registered_abilities']===$names&&$r['registration_complete'],'exact original list only');
ck(!$r['execution_ready']&&!$r['authorization_conferred'],'registration is not authority');
$GLOBALS['abilities'][$names[0]]=new FixtureAbility('different-name');unset($GLOBALS['abilities'][$names[1]]);
$r=$c::native_provider_inventory();ck(!$r['registration_complete']&&$r['unobserved_abilities']===array_slice($names,0,2),'missing or mismatched registrations');
ck($c::authority_mode_review()['native_provider_inventory']===$r,'shared review uses original inventory');

ck($r['management_page_slug']===MAD4B_SCP_Delegation_Mode::PAGE_SLUG,'reuse original management page');
ck($r['scope']==='local_wordpress_only','local provider inventory is not fleet authorization');

ck(!$r['write_catalog_observed']&&!$r['registered_not_mounted'],'unavailable catalog is not a negative observation');
if(!class_exists("MAD4B_SCP_Servers",false)){class MAD4B_SCP_Servers{
    static $snapshot=array();static $fail=false;
    static function live_write_provider_snapshot(){if(self::$fail)throw new RuntimeException('fixture unavailable');return self::$snapshot;}
}}
MAD4B_SCP_Servers::$snapshot=[$names[0]=>'core',$names[2]=>'core','mad4b/unreviewed-fixture'=>'core'];
$r=$c::native_provider_inventory();
ck($r['write_catalog_observed']&&$r['mounted_write_providers']===[$names[2]=>'core'],'only registered reviewed abilities in mounted projection');
ck($r['registered_not_mounted']===array_slice($names,3),'registered unmounted separated');
ck(!$r['execution_ready']&&!$r['authorization_conferred'],'mounted is not execution authority');
MAD4B_SCP_Servers::$fail=true;
$r=$c::native_provider_inventory();
ck(!$r['write_catalog_observed']&&!$r['registered_not_mounted']&&!$r['mounted_write_providers'],'catalog error remains unknown');
