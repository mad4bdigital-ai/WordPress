<?php
/** Standalone fixture: mount ONLY copied WordPress core, no wp-config or live wp-content. */
if (PHP_SAPI !== 'cli' || __DIR__ !== '/fixture-wp' || file_exists(__DIR__.'/wp-config.php')
    || !file_exists('/fixture-socket/db.sock') || defined('ABSPATH'))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
$phase = $argv[1] ?? 'content';
if (!in_array($phase, ['content','portfolio-install','portfolio-activate','portfolio-fresh'], true))
    throw new RuntimeException('INVALID_FIXTURE_PHASE');
define('WP_INSTALLING',in_array($phase,['content','portfolio-install'],true));
if ($phase !== 'content') {
    define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
    define('WP_HTTP_BLOCK_EXTERNAL',true);
}
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME',$phase==='content'?'http://fixture.invalid':'https://fixture.invalid');
define('WP_SITEURL',WP_HOME);
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';
$_SERVER['REQUEST_URI']='/';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
if ($phase !== 'content') {
    if ($phase === 'portfolio-install') {
        $count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
        check(in_array($count,[0,'0'],true)&&!$wpdb->last_error,'empty portfolio database');
        $result=wp_install('MAD4B fixture','fixtureadmin','fixture@example.invalid',false,'',bin2hex(random_bytes(20)));
        check(!is_wp_error($result),'portfolio installation');
        exit;
    }
    require_once ABSPATH.'wp-admin/includes/plugin.php';
    $vendor=['jet-engine/jet-engine.php','sitepress-multilingual-cms/sitepress.php','woocommerce/woocommerce.php'];
    $first=['mad4b-site-control-plane','mad4b-platform','mad4b-company-portfolio-manager','mad4b-content-creation-control','mad4b-commerce','mad4b-experience'];
    $all=[];
    foreach(get_plugins() as $path=>$meta) {
        $parts=explode('/',$path);
        if(count($parts)===2&&str_starts_with($parts[0],'mad4b-')&&$parts[1]===$parts[0].'.php')$all[]=$parts[0];
    }
    check(count($all)>0,'discovered MAD4B plugin entrypoints');
    $expected=array_merge($vendor,array_map(static fn($s)=>$s.'/'.$s.'.php',array_unique(array_merge($first,$all))));
    if ($phase === 'portfolio-activate') {
        wp_set_current_user(1);
        check(current_user_can('activate_plugins'),'native fixture administrator');
        foreach($expected as $path) {
            explain(validate_plugin_requirements($path));
            $result=activate_plugin($path,'',false,false);
            // WordPress reports unexpected output after some activation hooks
            // have already persisted activation. Retain it as a warning receipt.
            if(is_wp_error($result)) {
                if($result->get_error_code()!=='unexpected_output'||!is_plugin_active($path))
                    explain($result);
                echo 'ACTIVATION_WARNING '.$path.' unexpected_output'.PHP_EOL;
            }
            check(is_plugin_active($path),'activated '.$path);
        }
        exit;
    }
    $active=get_option('active_plugins',[]);
    check(!array_diff($expected,$active)&&!array_diff($active,$expected),'exact active portfolio');
    check(!MAD4B_SCP_Site_Profile::configured(),'no central enrollment');
    check(!MAD4B_SCP_Skill_Registry::catalog_enabled(),'central catalog remains disabled');
    check(class_exists('MAD4B_Shared_Social_Rail',false)&&MAD4B_Shared_Social_Rail::scope(),'native social rail');
    check(class_exists('MAD4B_Tour_Single_CSS_Stability_V1',false)&&has_action('wp',[MAD4B_Tour_Single_CSS_Stability_V1::class,'install'])!==false,'native CSS owner');
    check(shortcode_exists('extra_select_actions'),'native extra selection');
    check(class_exists('WooCommerce',false)&&class_exists('MAD4B_Country_Switcher',false)&&shortcode_exists('mad4b_country_switcher'),'native Country Switcher');
    check(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED')||!MAD4B_COMMERCE_RUNTIME_ENABLED,'no Commerce execution mode selected');
    // Exercise existing local functions, not just class and hook presence.
    check(MAD4B_Experience_Site_Scope_V1::bound(),'native HTTPS presentation scope');
    $age=MAD4B_Age_Occupancy_Registry::normalize_age('7.25');
    check($age===7.25,'native age normalization');
    check(is_wp_error(MAD4B_Age_Occupancy_Registry::normalize_age('1e2')),'invalid age rejected');
    $policy=MAD4B_Age_Occupancy_Registry::policy();
    check(!is_wp_error($policy)&&$policy['pricing_authorized']===false,'native age policy is non-authorizing');
    $registry=MAD4B_Pricing_Source_Registry::snapshot('tour');
    check($registry['source_count']>0&&$registry['mutation_performed']===false&&$registry['quote_authorized']===false,'local pricing registry observation');
    check(is_wp_error(MAD4B_Pricing_Quote_Dispatch::preview('not_a_provider',[])),'unknown quote provider rejected');
    $country=MAD4B_Country_Switcher::context();
    check(is_array($country)&&$country['contract']===MAD4B_Country_Switcher::CONTRACT&&$country['explicit']===false,'native country context without fabricated selection');
    $workspace=MAD4B_SCP_Skills_Admin_UI::workspace_readiness(MAD4B_SCP_Skill_Registry::status(),[]);
    check($workspace['managed_catalog']==='not_enabled'&&$workspace['authorizing']===false,'local and central skill readiness remain distinct');
    $routes=rest_get_server()->get_routes();
    check(isset($routes['/mad4b-pricing/v1/sources']),'local pricing REST registered');
    wp_set_current_user(0);
    $response=rest_do_request(new WP_REST_Request('GET','/mad4b-pricing/v1/sources'));
    check(in_array($response->get_status(),[401,403],true),'anonymous pricing registry access denied');
    wp_set_current_user(1);
    check(current_user_can('manage_woocommerce'),'native administrator pricing capability');
    $response=rest_do_request(new WP_REST_Request('GET','/mad4b-pricing/v1/sources'));
    check($response->get_status()===200&&$response->get_data()['quote_authorized']===false,'local administrator pricing registry read without enrollment');
    wp_set_current_user(0);
    // Observe the native updater without contacting the release channel.
    wp_set_current_user(1);
    $updates=MAD4B_SCP_Self_Update::cached_status();
    $package=$updates['local_package_observation'];
    check($updates['projection']==='cache_only'&&$updates['outbound_network_performed']===false,'local cached update diagnostics');
    check($package['site_profile_required_for_observation']===false&&$package['authorizing']===false&&$package['integrity_verified']===false,'local package observation without release trust');
    check($updates['governed_file_upload']['ready']===false,'no unenrolled governed upload');
    $before=get_option(MAD4B_SCP_Self_Update::PROVENANCE_RECOVERY_STATUS,[]);
    MAD4B_SCP_Self_Update::run_provenance_recovery();
    check(get_option(MAD4B_SCP_Self_Update::PROVENANCE_RECOVERY_STATUS,[])===$before,'unenrolled managed recovery does not mutate state');
    check(MAD4B_SCP_Delegation_Mode::verified_wordpress_user([])===null,'programmatically selected user is not a delegated session');
    // Exercise the existing explicit local authoring policy in a disposable
    // storage directory. Do not enroll the site or enable scripts.
    define('MAD4B_SKILLS_EDITOR_ENABLED',true);
    define('MAD4B_SKILLS_PRODUCTION_EDITOR_ENABLED',true);
    $skill_root=sys_get_temp_dir().'/mad4b-portfolio-skills-'.bin2hex(random_bytes(8));
    $storage=static fn($root)=>$skill_root;
    add_filter('mad4b_scp_skill_storage_root',$storage);
    check(MAD4B_SCP_Skill_Registry::editor_enabled()&&!MAD4B_SCP_Skill_Registry::scripts_enabled(),'explicit local editor policy, no script execution');
    $input=['level'=>'site','name'=>'fixture-native-skill','description'=>'Local fixture workflow','body'=>'Read the site title.'];
    explain(MAD4B_SCP_Skill_Registry::save_skill($input));
    $saved=MAD4B_SCP_Skill_Registry::get_skill('site','_site','fixture-native-skill');
    check(!is_wp_error($saved)&&str_contains($saved['content'],'Read the site title.'),'local Skill saved and read back');
    check(!MAD4B_SCP_Skill_Registry::catalog_enabled(),'local Skill save does not enroll site');
    wp_set_current_user(0);
    $denied=MAD4B_SCP_Skill_Registry::save_skill($input);
    check(is_wp_error($denied)&&$denied->get_error_code()==='mad4b_skill_capability_denied','anonymous Skill authoring denied');
    remove_filter('mad4b_scp_skill_storage_root',$storage);
    // Actual WordPress taxonomy and option readback, on the disposable DB.
    check(function_exists('native_destination_activation_visible')&&function_exists('native_destination_service_enabled'),'native destination provider registered');
    check(!function_exists('destinations_activation_allowed')&&!function_exists('service_activation_enabled'),'no legacy provider required');
    if(!taxonomy_exists('destinations'))register_taxonomy('destinations',['post'],['public'=>true,'hierarchical'=>true]);
    $root=wp_insert_term('Fixture country','destinations',['slug'=>'fixture-country']);
    explain($root);
    $country_id=(int)$root['term_id'];
    update_term_meta($country_id,'destination_type','country');
    update_term_meta($country_id,'is_public','1');
    $child=wp_insert_term('Fixture city','destinations',['slug'=>'fixture-city','parent'=>$country_id]);
    explain($child);
    $city=(int)$child['term_id'];
    update_term_meta($city,'destination_type','city');
    update_term_meta($city,'is_public','1');
    update_option('destination-activation',['active_countries'=>[$country_id]],false);
    update_option('service-activation',['active_services'=>['tours'],'tours_channel_mode'=>'standalone_and_tour'],false);
    check(native_destination_service_enabled('tours')&&!native_destination_service_enabled('properties'),'local explicit service selection');
    check(native_destination_activation_visible($country_id)&&native_destination_activation_visible($city),'local country and child eligibility');
    update_term_meta($country_id,'is_public','0');
    check(!native_destination_activation_visible($city),'ancestor veto from actual term meta');
    update_term_meta($country_id,'is_public','1');
    update_option('destination-activation',[],false);
    check(!native_destination_activation_visible($city),'missing active country denies child');
    update_option('service-activation',['active_services'=>['tours'],'tours_channel_mode'=>'tour_only'],false);
    check(!native_destination_service_enabled('tours'),'tour-only channel not standalone');
    echo 'PORTFOLIO_NATIVE_DESTINATION_PASS env='.wp_get_environment_type().PHP_EOL;
    echo 'PORTFOLIO_LOCAL_LIFECYCLE_PASS env='.wp_get_environment_type().PHP_EOL;
    echo 'PORTFOLIO_LOCAL_FUNCTIONS_PASS env='.wp_get_environment_type().PHP_EOL;
    echo 'PORTFOLIO_ACTIVATION_PASS mad4b='.count($all).' total='.count($active).' env='.wp_get_environment_type().PHP_EOL;
    exit;
}

$count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
if (!in_array($count,[0,'0'],true) || $wpdb->last_error)
    throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('siteurl','http://fixture.invalid');
update_option('home','http://fixture.invalid');


require ABSPATH.'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php';
check(defined('MAD4B_SCP_VERSION'),'Core bootstrap reached');
require ABSPATH.'wp-content/plugins/mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php';
check(class_exists('MAD4B_Company_Portfolio_Manager_V1',false),'Company Manager bootstrap reached');
require ABSPATH.'wp-content/plugins/mad4b-content-creation-control/mad4b-content-creation-control.php';
check(in_array(wp_get_environment_type(),['staging','production'],true),'actual WordPress target environment');
check(class_exists('MAD4B_Editorial_Featured_Image_Gate',false),'editorial module loaded');
check(has_filter('wp_insert_post_data',array('MAD4B_Editorial_Featured_Image_Gate','before_save'))!==false,'editorial WordPress filter registered');
check(class_exists('MAD4B_Content_Creation_Control_Bridge',false),'content bridge class loaded');
check(has_action('plugins_loaded',array('MAD4B_Content_Creation_Control_Bridge','boot'))!==false,'bridge boot hook registered');
check(class_exists('MAD4B_SEO_Cycle_Admin',false),'SEO cycle module loaded');
check(class_exists('MAD4B_SEO_Render_Audit',false),'SEO render audit module loaded');

// Trigger the real WordPress lifecycle after the three plugin entrypoints.
do_action('plugins_loaded');
check(did_action('plugins_loaded')>0,'plugins_loaded lifecycle dispatched');
do_action('rest_api_init',rest_get_server());
check(did_action('rest_api_init')>0,'REST lifecycle dispatched');

$routes=rest_get_server()->get_routes();
check(is_array($routes)&&count($routes)>0,'real WordPress REST registry available');
$native=0;
foreach(array_keys($routes) as $path){if(str_contains($path,'mad4b'))$native++;}
echo 'INFO mad4b routes registered: '.$native.PHP_EOL;

// This fixture has no enrolled central-host identity: company mutations must not register.
$protected=[];
foreach(array_keys($routes) as $path){if(str_contains($path,'company-managers')||str_contains($path,'company-activation/commit'))$protected[]=$path;}
check(count($protected)===0,'unenrolled fixture does not expose company mutation routes');

foreach(['/mad4b/v1/adaptive-interaction/resolve','/mad4b/v1/adaptive-interaction/resume','/mad4b/v1/adaptive-interaction/native-owner'] as $path){
 check(isset($routes[$path]),'sensitive native REST route exists '.$path);
 $response=rest_do_request(new WP_REST_Request('POST',$path));
 check(in_array($response->get_status(),[401,403],true),'anonymous REST POST forbidden '.$path);
}
