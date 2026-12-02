<?php
/** Fixture MU plugin; source files mounted separately. Never deploy to live sites. */
if(wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test')return;
require ABSPATH.'observer/class-mad4b-scp-native-presentation-adapters.php';
require ABSPATH.'observer/class-mad4b-scp-native-query-consumers.php';
add_action('wp',[MAD4B_SCP_Native_Query_Consumers::class,'register'],100);
add_action('jet-engine/listings/ajax/load-more',[MAD4B_SCP_Native_Query_Consumers::class,'register_load_more'],PHP_INT_MAX);
add_action('jet-smart-filters/render/ajax/before',[MAD4B_SCP_Native_Query_Consumers::class,'register_filter_render'],PHP_INT_MAX,4);
