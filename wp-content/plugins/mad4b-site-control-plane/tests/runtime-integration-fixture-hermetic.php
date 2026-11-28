<?php
/** No WordPress mutation, DB access or network. */
require __DIR__.'/runtime-integration-fixture.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$good=['phase'=>'baseline','marker'=>'mad4b-ci-disposable-v1','wp_cli'=>true,'environment'=>'staging','home'=>'http://mad4b-runtime.test','siteurl'=>'http://mad4b-runtime.test','db_name'=>'wordpress','multisite'=>false,'username'=>'mad4b-ci-admin','admin'=>true,'profile_configured'=>false,'installed_test_tree_match'=>true];
ck(mad4b_runtime_integration_fixture_error($good)==='','baseline fixture');
ck(mad4b_runtime_integration_fixture_error(array_replace($good,['phase'=>'reversible']))==='','reversible fixture');
foreach(['phase'=>'arbitrary','marker'=>false,'wp_cli'=>false,'environment'=>'production','home'=>'https://tours.example.test','siteurl'=>'http://other.test','db_name'=>'company','multisite'=>true,'username'=>'owner','admin'=>false,'profile_configured'=>true,'installed_test_tree_match'=>false] as $key=>$value){
 ck(mad4b_runtime_integration_fixture_error(array_replace($good,[$key=>$value]))!=='','reject '.$key);
 $missing=$good;unset($missing[$key]);
 ck(mad4b_runtime_integration_fixture_error($missing)!=='','reject missing '.$key);
}
