<?php
if (!function_exists('is_wp_error')) { function is_wp_error($thing): bool { return $thing instanceof WP_Error; } }
// Hermetic preferences, room allocation, registration and dynamic pricing checks.
define('ABSPATH',__DIR__.'/');
$hooks=[];
function add_filter($hook,$fn,...$rest){global $hooks;$hooks[$hook][]=$fn;}
function add_action(...$args){add_filter(...$args);}
function get_post_meta($id,$k,$one){return ['tour_rate_end_date'=>4102444800,'tour_rate_start_date'=>1893456000,'mad4b_cruise_property_source'=>'tree','tour_mode'=>'tour','has_properties'=>'1'][$k]??'';}
function get_post_status($id){return 'publish';}
function has_term(...$a){return false;}
function service_channel_allowed($channel,$mode){return $channel==='properties'&&$mode==='tour_component';}
function wp_get_object_terms(...$a){return [42];}
function check_stay($v){if(!$v)throw new RuntimeException('Stay contract mismatch');}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/';
require $root.'modules/presentation/vessel-preferences.php';
use function MAD4B\CruisePreferences\{arrival, room_counts, by_tier, dynamic_source, policies};
check_stay(dynamic_source(1)&&by_tier(1,45)===[]);
check_stay(isset($hooks['fluentform/validation_errors'],$hooks['woocommerce_before_order_object_save'],$hooks['wp_abilities_api_init']));
check_stay(isset(policies('tour-rates')['inherit'],policies('tours-and-activities')['lowest']));
check_stay(arrival(['datetime'=>'2025-01-01'],10)===false);
check_stay(arrival(['datetime'=>'2099-01-01'],10)==='2099-01-01');
$d=['no_of_adults'=>4,'no_of_couples'=>2,'mad4b_room_mix_json'=>json_encode(['adults'=>4,'couples'=>2,'single_rooms'=>0,'double_rooms'=>2,'triple_rooms'=>0])];
check_stay(room_counts($d)['double']===2);
$d['no_of_adults']=2;
check_stay(room_counts($d)===[]);
$generator=file_get_contents($root.'modules/commerce/native-package-commercial/mad4b-cruise-rate-generator-v1.php');
check_stay(substr_count($generator,'\MAD4B\CruisePreferences\dynamic_source(')>=2);
check_stay(str_contains($generator,"'source'=>'dynamic','updated'=>[]"));
$pricing=file_get_contents($root.'modules/commerce/native-pricing-admin/mad4b-package-ops-control-v1.php');
check_stay(str_contains($pricing,'$owner !== $tour_id')&&str_contains($pricing,'\MAD4B\CruisePreferences\candidates(')&&str_contains($pricing,'pricing_public_fx_rate('));
$policy=file_get_contents($root.'legacy-mu-tree/shared-product-core/adapters/presentation-form6-occupancy-policy-v1.php');
check_stay(str_contains($policy,'\MAD4B\CruisePreferences\stay_label($properties)'));
echo "PASS\n";
