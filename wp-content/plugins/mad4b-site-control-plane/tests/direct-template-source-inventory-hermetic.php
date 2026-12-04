<?php
if(!defined('ABSPATH'))define('ABSPATH',__DIR__.'/');
$root=sys_get_temp_dir().'/mad4b-direct-invocation-'.bin2hex(random_bytes(5));
$content=$root.'/wp-content';$plugins=$content.'/plugins';$theme=$content.'/themes/theme-a';
foreach([$plugins.'/active-a/includes',$plugins.'/inactive-b',$content.'/mu-plugins',$theme] as $dir)
    if(!mkdir($dir,0770,true)&&!is_dir($dir))throw new RuntimeException('fixture directory create failed');
define('WP_CONTENT_DIR',$content);define('WP_PLUGIN_DIR',$plugins);
$GLOBALS['fixture_theme']=$theme;
$maybe_template=0;
$GLOBALS['frontend']=new class {public function get_builder_content_for_display($id){return null;}};
function get_option($key,$default=[]){return $key==='active_plugins'?['active-a/plugin.php']:$default;}
function wp_get_active_network_plugins(){return [];}
function wp_get_active_and_valid_themes(){return [$GLOBALS['fixture_theme']];}
require dirname(__DIR__).'/includes/class-mad4b-scp-resource-dependencies.php';

$dependencySource=file_get_contents(dirname(__DIR__).'/includes/class-mad4b-scp-resource-dependencies.php');
if(!is_string($dependencySource))throw new RuntimeException('dependency source unavailable');
function dtsi_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS {$label}\n";}
$pluginSource= <<<'SOURCE'
<?php
require_once __DIR__.'/includes/direct.php';
SOURCE;
$directSource= <<<'SOURCE'
<?php
function active_direct_fixture() { $GLOBALS['frontend']->get_builder_content_for_display(771); }
$GLOBALS['frontend']->get_builder_content_for_display($maybe_template);
require_once __DIR__.'/extra.inc';
SOURCE;
$incSource= <<<'SOURCE'
<?php $GLOBALS['frontend']->get_builder_content_for_display('774');
SOURCE;
$staticInc= <<<'SOURCE'
<?php $GLOBALS['frontend']->get_builder_content_for_display(775);
SOURCE;
$inactiveSource= <<<'SOURCE'
<?php $GLOBALS['frontend']->get_builder_content_for_display(999);
SOURCE;
$muSource= <<<'SOURCE'
<?php \Elementor\Plugin::instance()->frontend->get_builder_content(772);
SOURCE;
$themeSource= <<<'SOURCE'
<?php do_shortcode('[elementor-template css="true" id="773"]');
SOURCE;
$dropinSource= <<<'SOURCE'
<?php do_shortcode($dynamic_shortcode);
SOURCE;
file_put_contents($plugins.'/active-a/plugin.php',$pluginSource);
file_put_contents($plugins.'/active-a/includes/direct.php',$directSource);
file_put_contents($plugins.'/active-a/includes/extra.inc',$incSource);
file_put_contents($plugins.'/active-a/includes/static-candidate.inc',$staticInc);
file_put_contents($plugins.'/inactive-b/inactive.php',$inactiveSource);
file_put_contents($content.'/mu-plugins/fixture.php',$muSource);
file_put_contents($theme.'/functions.php',$themeSource);
file_put_contents($content.'/object-cache.php',$dropinSource);
require $plugins.'/active-a/plugin.php';
$r=MAD4B_SCP_Resource_Dependencies::direct_template_invocation_source_inventory();
$ids=array_column($r['invocations'],'template_id');sort($ids);
dtsi_check($r['source_roots_complete']===true,'active plugin, MU plugin, theme and drop-in roots scanned');
dtsi_check($r['state']==='ACTIVE_SOURCE_CALLS_SCANNED_WITH_DYNAMIC_GAPS','complete source traversal is distinguished from unresolved computed calls');

dtsi_check($ids===[771,772,773,774,775],'PHP, nested include and .inc sources in active roots are discovered');
dtsi_check(!in_array(999,$ids,true),'inactive plugin source excluded');
dtsi_check($r['dynamic_invocation_count']===2,'computed method and shortcode payloads remain unresolved');
dtsi_check($r['consumer_coverage_complete']===false&&!$r['authorizing'],'source inventory does not claim page consumer completeness');
dtsi_check(count($r['unscanned_surfaces'])>=3,'database snippets and generated runtime code remain explicit gaps');

dtsi_check(strpos($dependencySource,'persisted_template_invocation_inventory')!==false,
    'persisted WordPress database invocation discovery is implemented');
dtsi_check(strpos($dependencySource,"unserialize(\$raw,['allowed_classes'=>false])")!==false,
    'serialized database values are decoded without instantiating stored objects');
dtsi_check(strpos($dependencySource,'third_party_custom_tables')!==false,
    'unsupported custom snippet tables remain explicit coverage gaps');
$plugin=array_values(array_filter($r['invocations'],static fn($v)=>$v['template_id']===771))[0];
dtsi_check($plugin['loaded_at_scan']===true,'loaded PHP source is distinguished from discovered but unloaded source');
$static=array_values(array_filter($r['invocations'],static fn($v)=>$v['template_id']===775))[0];
dtsi_check($static['loaded_at_scan']===false,'active but conditionally unloaded source remains a separate candidate');
$again=MAD4B_SCP_Resource_Dependencies::direct_template_invocation_source_inventory();
dtsi_check($again['snapshot_sha256']===$r['snapshot_sha256'],'source inventory cached only within current PHP request');
echo "DIRECT_TEMPLATE_SOURCE_INVENTORY: PASS\n";
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $item){$item->isDir()&&!$item->isLink()?rmdir($item->getPathname()):unlink($item->getPathname());}
rmdir($root);
