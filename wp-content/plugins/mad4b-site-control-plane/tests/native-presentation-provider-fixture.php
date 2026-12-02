<?php
/** Native Elementor/WPML fixture: fresh isolated database, no live data or network. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
$phase=$argv[1]??'';
if(!in_array($phase,['install','activate','verify','generate','readback','mutate','regenerate','final'],true))exit(2);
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
if(in_array($phase,['mutate','regenerate','final'],true)){
 $record=get_option('mad4b_fixture_presentation_documents');
 ck(is_array($record)&&count($record['ids']??[])===6,'isolated lifecycle inventory '.$phase);
 $target=$record['ids']['es'];
 $sitepress->switch_lang('es');
 $files=[];$raws=[];$metas=[];
 foreach($record['ids'] as $lang=>$id){
  $files[$lang]=\Elementor\Core\Files\CSS\Post::create($id)->get_path();
  $raws[$lang]=get_post_meta($id,'_elementor_data',true);
  $metas[$lang]=get_post_meta($id,'_elementor_css',true);
  if($lang!=='es'){
   ck(is_file($files[$lang])&&hash_file('sha256',$files[$lang])===$record['css_hashes'][$lang],'unrelated CSS preserved '.$lang.' '.$phase);
   if($phase!=='mutate')ck(hash('sha256',$raws[$lang])===$record['original_data_hashes'][$lang]&&$metas[$lang]===$record['original_css_meta'][$lang],'unrelated document and CSS metadata preserved '.$lang.' '.$phase);
  }
 }
 if($phase==='mutate'){
  // Exercise the original persistence primitive in this disposable test only.
  // Public ability admission is deliberately not simulated or certified here.
  require_once '/package/includes/adapters/class-mad4b-scp-adapter-base.php';
  require_once '/package/includes/adapters/class-mad4b-scp-elementor-adapter.php';
  $adapter=new MAD4B_SCP_Elementor_Adapter();
  $method=new ReflectionMethod($adapter,'persist_elements');
  $before=json_decode($raws['es'],true);
  $sha=hash('sha256',$raws['es']);
  $record['original_data_hashes']=array_map(static fn($raw)=>hash('sha256',$raw),$raws);
  $record['original_css_meta']=$metas;
  $noop=good($method->invoke($adapter,$target,$before,$sha));
  ck($noop['cache_invalidation']['state']==='not_needed'&&hash_file('sha256',$files['es'])===$record['css_hashes']['es'],'native no-op leaves CSS unchanged');
  $next=$before;
  $next[0]['settings']['title_color']='#654321';
  $next[0]['settings']['align_mobile']='end';
  $stale=$method->invoke($adapter,$target,$next,str_repeat('0',64));
  ck(is_wp_error($stale)&&$stale->get_error_code()==='mad4b_elementor_stale_document'&&get_post_meta($target,'_elementor_data',true)===$raws['es']&&is_file($files['es']),'stale preimage rejected before mutation');
  $after=good($method->invoke($adapter,$target,$next,$sha));
  ck($after['elements']===$next&&$after['cache_invalidation']['state']==='invalidated_pending_regeneration'&&!$after['cache_invalidation']['global_clear'],'original adapter exact mutation and scoped invalidation');
  ck(!is_file($files['es'])&&!get_post_meta($target,'_elementor_css',true),'target physical CSS and metadata invalidated');
  ck($next[1]===$before[1]&&$next[0]['settings']['title']===$before[0]['settings']['title'],'localized content and dynamic binding preserved');
  foreach($record['ids'] as $lang=>$id)if($lang!=='es')ck(get_post_meta($id,'_elementor_data',true)===$raws[$lang]&&get_post_meta($id,'_elementor_css',true)===$metas[$lang]&&hash_file('sha256',$files[$lang])===$record['css_hashes'][$lang],'mutation preserves unrelated language '.$lang);
  $record['updated_data_hash']=$after['sha256'];
  update_option('mad4b_fixture_presentation_documents',$record);
 }else{
  ck(hash('sha256',$raws['es'])===$record['updated_data_hash'],'independent updated document readback '.$phase);
  if($phase==='regenerate'){
   ck(!is_file($files['es'])&&!$metas['es'],'invalidation survives independent process');
   $css=\Elementor\Core\Files\CSS\Post::create($target);$css->update();
  }
  ck(is_file($files['es']),'regenerated CSS exists '.$phase);
  $content=file_get_contents($files['es']);
  $digest=hash('sha256',$content);
  ck($digest!==$record['css_hashes']['es']&&preg_match('/color:\s*#654321/i',$content)&&!preg_match('/color:\s*#123456/i',$content)&&preg_match('/text-align:\s*end/',$content)&&strpos($content,'@media')!==false,'regenerated CSS reflects native changed settings '.$phase);
  if($phase==='regenerate'){
   $record['updated_css_hash']=$digest;update_option('mad4b_fixture_presentation_documents',$record);
  }else{
   ck($digest===$record['updated_css_hash'],'regenerated CSS persists across processes');
   ck((get_post_meta($target,'_elementor_css',true)['status']??null)==='file','regenerated native CSS metadata');
   echo "FIXTURE_PRESENTATION_LIFECYCLE_COMPLETE\n";
  }
 }
 exit(0);
}
if(in_array($phase,['generate','readback'],true)){
 $record=get_option('mad4b_fixture_presentation_documents');
 ck(is_array($record)&&count($record['ids']??[])===6,'independent document inventory '.$phase);
 $tags=\Elementor\Plugin::$instance->dynamic_tags;
 $paths=[];$hashes=[];
 foreach($record['ids'] as $lang=>$id){
  $sitepress->switch_lang($lang);
  $post=get_post($id);$GLOBALS['post']=$post;setup_postdata($post);
  ck($post instanceof WP_Post&&$post->post_title===$record['titles'][$lang],'independent localized title '.$lang.' '.$phase);
  $data=json_decode(get_post_meta($id,'_elementor_data',true),true);
  ck(($data[0]['settings']['title_color']??null)==='#123456'&&($data[0]['settings']['align_mobile']??null)==='start','independent style storage '.$lang.' '.$phase);
  $binding=$data[1]['settings']['__dynamic__']['title']??'';
  $decoded=$tags->tag_text_to_tag_data($binding);
  ck(is_array($decoded)&&($decoded['name']??null)==='post-title'&&$binding===$record['binding'],'independent native dynamic binding '.$lang.' '.$phase);
  $css=\Elementor\Core\Files\CSS\Post::create($id);
  if($phase==='generate')$css->update();
  $path=$css->get_path();$paths[]=$path;
  ck(is_file($path)&&is_readable($path),'physical native CSS file '.$lang.' '.$phase);
  $content=file_get_contents($path);
  $meta=get_post_meta($id,'_elementor_css',true);
  ck(is_array($meta)&&($meta['status']??null)==='file'&&($meta['time']??0)>0,'native CSS metadata '.$lang.' '.$phase);
  ck(strpos($content,'.elementor-'.$id.' ')!==false&&strpos($content,'a1b2c3d')!==false&&preg_match('/color:\s*#123456/i',$content)&&preg_match('/text-align:\s*center/',$content)&&preg_match('/text-align:\s*start/',$content)&&strpos($content,'@media')!==false,'native scoped responsive CSS '.$lang.' '.$phase);
  $hashes[$lang]=hash('sha256',$content);
  if($phase==='readback'){
   ck(($record['css_hashes'][$lang]??null)===$hashes[$lang],'persisted CSS digest '.$lang);
   $html=\Elementor\Plugin::$instance->frontend->get_builder_content($id);
   $dom=new DOMDocument();
   $previous=libxml_use_internal_errors(true);
   try{$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($dom);$nodes=$xpath->query('//*[@data-id="d4e5f6a"]//*[contains(concat(" ",normalize-space(@class)," ")," elementor-heading-title ")]');}
   finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
   ck($nodes->length===1&&trim($nodes->item(0)->textContent)===$record['titles'][$lang],'native rendered dynamic post title '.$lang);
   ck(hash('sha256',file_get_contents($path))===$hashes[$lang],'render preserves generated CSS '.$lang);
  }
  wp_reset_postdata();
 }
 ck(count(array_unique($paths))===6,'independent physical CSS paths '.$phase);
 if($phase==='generate'){
  $record['css_hashes']=$hashes;
  update_option('mad4b_fixture_presentation_documents',$record);
 }else echo "FIXTURE_PRESENTATION_READBACK_COMPLETE\n";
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

$tags=\Elementor\Plugin::$instance->dynamic_tags;
$binding=$tags->tag_data_to_tag_text('b1c2d3e','post-title',[]);
ck(is_string($binding)&&$binding!=='','native post-title dynamic tag registered');
update_option('elementor_css_print_method','external');
$titles=['en'=>'Fixture heading','es'=>'Encabezado de prueba','ar'=>'عنوان تجريبي','fr'=>'Titre de test','de'=>'Testüberschrift','it'=>'Titolo di prova'];
$ids=[];$trid=null;
foreach($titles as $lang=>$title){
 $doc=good($manager->create('wp-page',['post_title'=>$title,'post_type'=>'page','post_status'=>'draft']));
 ck(is_object($doc),'native document created '.$lang);
 $id=$doc->get_main_id();$ids[$lang]=$id;
 $sitepress->set_element_language_details($id,'post_page',$trid,$lang,$lang==='en'?null:'en');
 if($lang==='en')$trid=(int)$sitepress->get_element_trid($id,'post_page');
 ck($trid>0&&(int)$sitepress->get_element_trid($id,'post_page')===$trid,'native translation group '.$lang);
 $elements=[
 ['id'=>'a1b2c3d','elType'=>'widget','widgetType'=>'heading','settings'=>['title'=>$title,'align'=>'center','align_mobile'=>'start','title_color'=>'#123456'],'elements'=>[]],
 ['id'=>'d4e5f6a','elType'=>'widget','widgetType'=>'heading','settings'=>['title'=>'STATIC-FALLBACK-NOT-DYNAMIC','__dynamic__'=>['title'=>$binding]],'elements'=>[]]
 ];
 ck($doc->save(['elements'=>$elements])!==false,'native document save '.$lang);
 $saved=json_decode(get_post_meta($id,'_elementor_data',true),true);
 ck(is_array($saved)&&($saved[0]['settings']['title']??null)===$title,'native localized content '.$lang);
 ck(($saved[0]['settings']['align_mobile']??null)==='start','native responsive setting '.$lang);
}
ck(count(array_unique($ids))===6,'separate localized documents');
$rows=$wpdb->get_results($wpdb->prepare("SELECT element_id,language_code,source_language_code FROM {$wpdb->prefix}icl_translations WHERE trid=%d AND element_type='post_page'",$trid),ARRAY_A);
ck(count($rows)===6,'physical translation rows');
foreach($rows as $row)ck((int)$row['element_id']===$ids[$row['language_code']]&&($row['language_code']==='en'?$row['source_language_code']===null:$row['source_language_code']==='en'),'physical language mapping '.$row['language_code']);
update_option('mad4b_fixture_presentation_documents',['ids'=>$ids,'titles'=>$titles,'binding'=>$binding]);
echo "FIXTURE_ONLY_NO_LIVE_DATA\n";
