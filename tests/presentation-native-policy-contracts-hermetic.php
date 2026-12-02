<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-policy-contracts.php';
$c=MAD4B_SCP_Native_Policy_Contracts::class;
$keep=['lane'=>'transformation','identity'=>'public_posts','projection'=>'ordered_keep'];
$rank=['lane'=>'transformation','identity'=>'destination_terms','projection'=>'stable_descending_score'];
function policy_check($value,$label){if(!$value)throw new RuntimeException($label);}
policy_check(count($c::inventory()['contracts'])===8,'builtins');
policy_check($c::register('fixture_selection.v2',$keep),'new versioned contract');
policy_check($c::register('fixture_rank.v3',$rank),'new ranking contract');
policy_check($c::lookup('fixture_selection.v2','transformation')===$keep,'lookup');
policy_check($c::lookup('fixture_selection.v2','wp_scope')===null,'lane separation');
policy_check(!$c::register('fixture_selection.v2',$rank),'duplicate');
policy_check(!$c::register('service_channel_visibility.v1',$rank),'builtin protection');
policy_check(!$c::register('fixture_invalid.v1',['lane'=>'wp_scope','identity'=>'public_posts','projection'=>'ordered_keep']),'unsupported projection');
policy_check(!$c::register('fixture_invalid.v1',$keep+['extra'=>'value']),'descriptor schema');
policy_check($c::browser_post_chain([['policy'=>'fixture_selection.v2']])===null,'wire compatibility');
policy_check($c::browser_post_chain([['policy'=>'service_channel_visibility.v1']])===['service_channel_visibility'],'existing wire');
$c::freeze();
policy_check(!$c::register('fixture_late.v1',$keep)&&$c::inventory()['frozen'],'frozen');
echo "NATIVE_POLICY_CONTRACTS: PASS builtins, extensibility, lane isolation, immutable lifecycle and wire compatibility\n";
