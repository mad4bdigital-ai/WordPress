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
define('WP_INSTALLING',true);
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');
define('WP_SITEURL','http://fixture.invalid');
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
$count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
if (!in_array($count,[0,'0'],true) || $wpdb->last_error)
    throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('siteurl','http://fixture.invalid');
update_option('home','http://fixture.invalid');

// Actual WordPress REST/Abilities runtime. Only the upstream providers are fixtures.
class MAD4B_Host_V3_Owner_Console {
    const SITE='fixture'; static $allow=true; static $state='MISSING';
    static function view_permission(){return self::$allow?true:new WP_Error('denied','Fixture denied',array('status'=>403));}
    static function status_data(){return array('contract'=>'mad4b.original305.owner-v3-console-status.v1','company'=>'mad4b-central','environment'=>'staging','site_uuid'=>self::SITE,'site_identity_verified'=>true,'standing_write_enabled'=>false,'current'=>array('state'=>self::$state));}
    static function plan_data(){
        $p=array('contract'=>'mad4b.original305.owner-v3-review-plan.v1','company'=>'mad4b-central','environment'=>'staging','site_uuid'=>self::SITE,'original318_state'=>self::$state,'write_authorized'=>false);
        return array('contract'=>'mad4b.original305.owner-v3-review-plan-result.v1','plan'=>$p,'plan_sha256'=>hash('sha256',wp_json_encode($p,JSON_UNESCAPED_SLASHES)),'existing_request'=>null);
    }
}
class MAD4B_Host_V3_Remote_Handoff {
    static function remote_status($req){return rest_ensure_response(array('contract'=>'mad4b.original305.remote-owner-status.v1','site_uuid'=>'fixture','plan_sha256'=>MAD4B_Host_V3_Owner_Console::plan_data()['plan_sha256'],'signed_root_offer_present'=>false));}
}
add_action('wp_abilities_api_categories_init',function(){wp_register_ability_category('mad4b-read',array('label'=>'Read fixture','description'=>'Fixture read capabilities'));});
require __DIR__.'/interface.php';
function route($path,$method='GET',$query=array(),$body=''){
    $r=new WP_REST_Request($method,'/mad4b-host-v3/v1/'.$path);
    $r->set_query_params($query);$r->set_body($body);
    return rest_do_request($r);
}
foreach(array('enrollment-status','delegation-preview') as $name){
    $r=route($name);check($r->get_status()===200,'REST read '.$name);
    check(($r->get_headers()['Cache-Control']??'')==='private, no-store, max-age=0','REST no-store '.$name);
    check(route($name,'GET',array('target'=>'other:production'))->get_status()===422,'REST reject target '.$name);
    check(route($name,'GET',array(),'{}')->get_status()===422,'REST reject body '.$name);
    check(route($name,'POST')->get_status()>=400,'REST reject POST '.$name);
    MAD4B_Host_V3_Owner_Console::$allow=false;
    check(route($name)->get_status()===403,'REST original permission denied '.$name);
    MAD4B_Host_V3_Owner_Console::$allow=true;
}
foreach(array('mad4b/authority-enrollment-status','mad4b/authority-delegation-preview') as $name){
    $a=wp_get_ability($name);check($a instanceof WP_Ability,'actual ability registered '.$name);
    $v=$a->execute(array());explain($v);check(is_array($v),'actual ability empty input '.$name);
    $v=$a->execute();explain($v);check(is_array($v),'actual ability omitted input '.$name);
    check(is_wp_error($a->execute(array('target'=>'other:production'))),'ability rejects target '.$name);
    MAD4B_Host_V3_Owner_Console::$allow=false;
    check(is_wp_error($a->execute(array())),'ability permission denied '.$name);
    MAD4B_Host_V3_Owner_Console::$allow=true;
}

// The exact integration-branch descriptor implementation, if supplied.
// No server registration, transport or authority is simulated as admitted.
if (file_exists(__DIR__.'/class-mad4b-scp-capability-descriptor-registry.php')){
    require __DIR__.'/class-mad4b-scp-ability-contract-inspector.php';
    require __DIR__.'/class-mad4b-scp-capability-descriptor-registry.php';
    foreach(array('mad4b/authority-enrollment-status','mad4b/authority-delegation-preview') as $name){
        $desc=MAD4B_SCP_Capability_Descriptor_Registry::describe($name);explain($desc);
        check($desc['execution_lane']==='read' && $desc['readonly']===true,'exact branch descriptor read lane '.$name);
        $binding=MAD4B_SCP_Capability_Descriptor_Registry::binding($name,'servers');explain($binding);
        check($binding['authorizing']===false && $binding['authority_snapshot_is_grant']===false && $binding['authority_revalidation_required']===true,'descriptor not authority '.$name);
        check(preg_match('/^[a-f0-9]{64}$/D',$binding['descriptor_sha256'])===1,'descriptor digest '.$name);
        $same=MAD4B_SCP_Capability_Descriptor_Registry::assert_binding($name,$binding,'servers');explain($same);
        check($same['descriptor_sha256']===$binding['descriptor_sha256'],'descriptor repeatability '.$name);
        $bad=$binding;$bad['input_schema_sha256']=str_repeat('0',64);
        check(is_wp_error(MAD4B_SCP_Capability_Descriptor_Registry::assert_binding($name,$bad,'servers')),'descriptor rejects schema drift '.$name);
    }
}

// Actual server-registration evidence from the chosen source. This is not a
// server mount or permission check; the original catalog remains unchanged.
if (file_exists(__DIR__.'/class-mad4b-scp-server-registration-evidence.php')){
    require __DIR__.'/class-mad4b-scp-server-registration-evidence.php';
    $names=MAD4B_Authority_Enrollment_Read_Interface::read_ability_names();
    check($names===array('mad4b/authority-delegation-preview','mad4b/authority-enrollment-status'),'catalog evidence uses actual registered source-owned abilities');
    $e=MAD4B_SCP_Server_Registration_Evidence::capability_descriptor_evidence('mad4b-read',$names);
    check($e['ready']===true && $e['authorizing']===false && $e['authority_effect']==='none','original server evidence accepts exact read descriptors');
    check(count($e['bindings'])===2 && !$e['blockers'],'both descriptor bindings present');
    $repeat=MAD4B_SCP_Server_Registration_Evidence::capability_descriptor_evidence('mad4b-read',array_merge($names,$names));
    check($repeat===$e,'duplicate descriptor names deduplicated');
    $unknown='mad4b/fixture-absent-read-ability';
    $bad=MAD4B_SCP_Server_Registration_Evidence::capability_descriptor_evidence('mad4b-read',array_merge($names,array($unknown)));
    check($bad['ready']===false && count($bad['bindings'])===2 && count($bad['blockers'])===1,'absent ability blocks complete evidence');
    $subset=MAD4B_SCP_Server_Registration_Evidence::verified_subset('mad4b-read',array_merge($names,array($unknown)),$bad);
    check($subset['admitted']===false && $subset['authorizing']===false,'read server cannot use partial admission');
    check($subset['evidence']['quarantined_abilities']===array($unknown),'missing descriptor quarantined');
}

if (class_exists('MAD4B_SCP_Server_Registration_Evidence',false)){
    // Exercise the catalog's actual provider lookup loop with the core trait.
    if (file_exists(__DIR__.'/class-mad4b-scp-server-core-catalog.php')){
        require __DIR__.'/class-mad4b-scp-server-core-catalog.php';
        if(!class_exists('MAD4B_SCP_Admin_Remote_Parity',false)){
            class MAD4B_SCP_Admin_Remote_Parity { const ABILITY='mad4b/admin-remote-parity-snapshot'; }
        }
        class MAD4B_SCP_Servers {
            use MAD4B_SCP_Server_Core_Catalog;
            public static function core_tools($id){return self::declared_core_tools($id);}
            public static function provider_for_ability($id,$name){return in_array($name,self::core_tools($id),true)?'core':null;}
        }
        $names=MAD4B_Authority_Enrollment_Read_Interface::read_ability_names();
        $catalog=MAD4B_SCP_Servers::core_tools('mad4b-read');
        check(array_diff($names,$catalog)===array(),'actual core read catalog discovers source-owned tools');
        foreach(array('mad4b-chatgpt','mad4b-enrollment','mad4b-admin') as $id){
            check(array_intersect($names,MAD4B_SCP_Servers::core_tools($id))===array(),'no extra catalog surface '.$id);
        }
        $e=MAD4B_SCP_Server_Registration_Evidence::capability_descriptor_evidence('mad4b-read',$names);
        check($e['ready']===true && count($e['bindings'])===2,'descriptor resolution after catalog composition');
        MAD4B_Host_V3_Owner_Console::$allow=false;
        foreach($names as $name)check(is_wp_error(wp_get_ability($name)->execute(array())),'catalog cannot grant call '.$name);
        MAD4B_Host_V3_Owner_Console::$allow=true;
    }
    $class='MAD4B_Authority_Enrollment_Read_Interface';
    $before=$class::read_ability_names();
    $remove=$before[0];
    wp_unregister_ability($remove);
    check($class::read_ability_names()===array($before[1]),'discovery follows actual removal');
    // Simulate a same-name registration by an unrelated provider. No actual
    // authority, live registration or MCP server is created by this fixture.
    $reg=WP_Abilities_Registry::get_instance();
    $foreign=$reg->register($remove,array('label'=>'Foreign fixture','description'=>'Unowned fixture','category'=>'mad4b-read','execute_callback'=>function(){return array();},'permission_callback'=>function(){return false;},'input_schema'=>array('type'=>'object','default'=>array()),'output_schema'=>array('type'=>'object'),'meta'=>array('public'=>false,'show_in_rest'=>false,'mcp'=>array('public'=>false,'type'=>'tool','surface'=>'read'),'annotations'=>array('readonly'=>true,'destructive'=>false,'idempotent'=>true))));
    check($foreign instanceof WP_Ability && $class::read_ability_names()===array($before[1]),'foreign same-name registration excluded');
    wp_unregister_ability($before[1]);
    check($class::read_ability_names()===array(),'no registered owned tools means no discovery');
    if(class_exists('MAD4B_SCP_Servers',false))check(array_intersect($before,MAD4B_SCP_Servers::core_tools('mad4b-read'))===array(),'actual catalog follows removed and foreign registrations');
}
