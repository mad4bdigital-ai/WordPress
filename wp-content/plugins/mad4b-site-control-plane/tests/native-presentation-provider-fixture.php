<?php
/** Native Elementor/WPML fixture: fresh isolated database, no live data or network. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
$phase=$argv[1]??'';
if(!in_array($phase,['install','activate','verify'],true))exit(2);
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_HOME','http://fixture.invalid');define('WP_SITEURL','http://fixture.invalid');define('DISABLE_WP_CRON',true);define('WP_DEBUG',false);
if($phase==='install')define('WP_INSTALLING',true);
if($phase==='verify')define('WP_ADMIN',true);
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';$_SERVER['PHP_SELF']='/test.php';
// Early WordPress hooks, no outbound provider requests.
$GLOBALS['wp_filter']['pre_http_request'][10][]=['function'=>static fn()=>new WP_Error('fixture_network_disabled'),'accepted_args'=>3];
$GLOBALS['wp_filter']['pre_wp_mail'][10][]=['function'=>static fn()=>true,'accepted_args'=>1];
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function good($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().': '.$x->get_error_message());return $x;}
global $wpdb,$sitepress;
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database '.$phase);
if($phase==='install'){
 ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'fresh database');
 wp_install('Fixture Presentation','fixture_admin','fixture@example.invalid',false,'',wp_generate_password());
 update_option('template','twentytwentyfive');update_option('stylesheet','twentytwentyfive');
 ck((int)get_option('db_version')>0&&get_user_by('login','fixture_admin')!==false,'native WordPress install');
 exit(0);
}
$user=get_user_by('login','fixture_admin');ck($user!==false,'fixture administrator');wp_set_current_user($user->ID);
if($phase==='activate'){
 foreach(['elementor/elementor.php','elementor-pro/elementor-pro.php','sitepress-multilingual-cms/sitepress.php','wpml-string-translation/plugin.php'] as $plugin){
  good(activate_plugin($plugin,'',false,false));
  ck(is_plugin_active($plugin),'native activation '.$plugin);
 }
 ck(function_exists('icl_sitepress_activate')&&is_object($sitepress),'native WPML schema owner available');
 $table=$wpdb->prefix.'icl_translations';
 if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)icl_sitepress_activate();
 ck($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table,'native translation schema installed');
 $setup=wpml_get_setup_instance();
 $setup->finish_step1('en');
 ck($sitepress->get_setting('existing_content_language_verified'),'native initial language migration complete');
 ck($setup->set_active_languages(['en','es','ar','fr','de','it'])===true,'native six-language configuration');
 // Use the provider's own subscription/feature discovery, never seed an entitlement.
 \WPML\Plugins::updateTMAllowedOption();
 $setup->finish_installation();
 exit(0);
}
ck(defined('ELEMENTOR_VERSION')&&class_exists('Elementor\\Plugin')&&did_action('elementor/init')>0,'native Elementor initialized');
ck(defined('ELEMENTOR_PRO_VERSION'),'native Elementor Pro loaded');
ck(defined('ICL_SITEPRESS_VERSION')&&is_object($sitepress),'native WPML initialized');
ck(defined('WPML_ST_VERSION'),'native WPML String Translation loaded');
foreach(['icl_strings','icl_string_packages','icl_string_translations'] as $suffix){
 $table=$wpdb->prefix.$suffix;
 ck($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table,'native string schema ready '.$suffix);
}
ck($sitepress->get_default_language()==='en','English default');
$languages=array_keys($sitepress->get_active_languages());sort($languages);
ck($languages===['ar','de','en','es','fr','it'],'six real active languages');
$manager=\Elementor\Plugin::$instance->documents;
$widgets=\Elementor\Plugin::$instance->widgets_manager->get_widget_types();
ck(isset($widgets['heading']),'native heading widget registered');
$titleControl=$widgets['heading']->get_controls('title');
$alignControl=$widgets['heading']->get_controls('align');
ck(is_array($titleControl)&&is_array($alignControl),'native heading controls registered');
ck(!empty($titleControl['dynamic']['active']),'native heading dynamic capability');
ck(!empty($alignControl['is_responsive'])||!empty($alignControl['responsive']),'native responsive alignment capability');
require_once '/package/includes/class-mad4b-scp-elementor-control-discovery.php';
$discovery=MAD4B_SCP_Elementor_Control_Discovery::class;
$nativeControls=$discovery::definitions($widgets['heading']);
ck(isset($nativeControls['title'],$nativeControls['align'],$nativeControls['title_color']),'MAD4B discovers content and separate native style controls');
ck($discovery::responsive($nativeControls['align']),'MAD4B recognizes modern responsive control');
$observed=$discovery::with_observed_storage($nativeControls,['align_mobile','align_nonexistent','title_mobile']);
ck(isset($observed['align_mobile'])&&$discovery::responsive($observed['align_mobile']),'MAD4B observes native mobile storage definition');
ck(!isset($observed['align_nonexistent'])&&!isset($observed['title_mobile']),'MAD4B refuses unknown devices and nonresponsive aliases');

$ids=[];$trid=null;
foreach(['en'=>'Fixture heading','es'=>'Encabezado de prueba','ar'=>'عنوان تجريبي','fr'=>'Titre de test','de'=>'Testüberschrift','it'=>'Titolo di prova'] as $lang=>$title){
 $doc=good($manager->create('wp-page',['post_title'=>$title,'post_type'=>'page','post_status'=>'draft']));
 ck(is_object($doc),'native document created '.$lang);
 $id=$doc->get_main_id();$ids[$lang]=$id;
 $sitepress->set_element_language_details($id,'post_page',$trid,$lang,$lang==='en'?null:'en');
 if($lang==='en')$trid=(int)$sitepress->get_element_trid($id,'post_page');
 ck($trid>0&&(int)$sitepress->get_element_trid($id,'post_page')===$trid,'native translation group '.$lang);
 $elements=[['id'=>'a1b2c3d','elType'=>'widget','widgetType'=>'heading','settings'=>['title'=>$title,'align'=>'center','align_mobile'=>'start'],'elements'=>[]]];
 ck($doc->save(['elements'=>$elements])!==false,'native document save '.$lang);
 $saved=json_decode(get_post_meta($id,'_elementor_data',true),true);
 ck(is_array($saved)&&($saved[0]['settings']['title']??null)===$title,'native localized content '.$lang);
 ck(($saved[0]['settings']['align_mobile']??null)==='start','native responsive setting '.$lang);
}
ck(count(array_unique($ids))===6,'separate localized documents');
$rows=$wpdb->get_results($wpdb->prepare("SELECT element_id,language_code,source_language_code FROM {$wpdb->prefix}icl_translations WHERE trid=%d AND element_type='post_page'",$trid),ARRAY_A);
ck(count($rows)===6,'physical translation rows');
foreach($rows as $row)ck((int)$row['element_id']===$ids[$row['language_code']]&&($row['language_code']==='en'?$row['source_language_code']===null:$row['source_language_code']==='en'),'physical language mapping '.$row['language_code']);
echo "FIXTURE_ONLY_NO_LIVE_DATA\n";
