<?php
/** Fixed plugin activation metadata. Never load or activate a plugin. */
require_once ABSPATH.'wp-admin/includes/plugin.php';
$plugins=[];
foreach(get_plugins() as $key=>$plugin){
    $plugins[$key]=['version'=>$plugin['Version'],'active'=>is_plugin_active($key)];
}
ksort($plugins,SORT_STRING);
echo wp_json_encode(['contract'=>'mad4b.database.component-observation.v1',
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>untrailingslashit(home_url()),
    'environment'=>wp_get_environment_type(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),
    'plugins'=>(object)$plugins,'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false]);
