<?php
namespace Elementor\Core\DynamicTags { class Tag {public array $settings=[];function get_settings($key){return $this->settings[$key]??'';}} }
namespace {
 define('ABSPATH',__DIR__);$mode=$argv[1]??'native';
 if($mode!=='disabled')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 if($mode==='conflict')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($mode==='router'){class MAD4B_MU_File_Resolver_V1{}}
 $hooks=[];$options=['destination-activation'=>['active_countries'=>[1],'active_governorates'=>[2]]];$public=[1=>'1',2=>'1',3=>'1'];$parents=[1=>0,2=>1,3=>2];$types=[1=>'country',2=>'state_governorate',3=>'city'];$names=[1=>'Egypt',2=>'Aswan Governorate',3=>'Aswan'];$current=3;
 class WP_Term { public string $taxonomy='destinations';public int $parent;public string $name;public function __construct(public int $term_id){$this->parent=$GLOBALS['parents'][$term_id];$this->name=$GLOBALS['names'][$term_id];}static function get_instance($id,$tax='destinations'){return isset($GLOBALS['parents'][$id])?new self($id):null;}}
 function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][$h][$p][]=$cb;}function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}function did_action($h){return (int)($GLOBALS['mode']==='late'&&$h==='init');}
 function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}function get_term_meta($id,$key,$single){return $key==='is_public'?($GLOBALS['public'][$id]??''):($key==='destination_type'?($GLOBALS['types'][$id]??''):'');}function apply_filters($h,$v,...$a){return $v;}function get_locale(){return 'en_US';}function get_current_blog_id(){return 1;}function is_tax($tax){return $tax==='destinations'&&$GLOBALS['current']>0;}function get_queried_object(){return WP_Term::get_instance($GLOBALS['current']);}function get_term($id,$tax){return WP_Term::get_instance($id,$tax);}function get_ancestors($id,$tax,$kind){$out=[];while(($p=$GLOBALS['parents'][$id]??0)>0&&!in_array($p,$out,true)){$out[]=$p;$id=$p;}return $out;}function get_term_link($term,$tax){return 'https://fixture.invalid/destination/'.$term->term_id;}function is_wp_error($v){return false;}function esc_html($v){return htmlspecialchars($v,ENT_QUOTES);}function esc_url($v){return $v;}function __($v,$d){return $v;}
 function check($ok,$name){if(!$ok)throw new \RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
 $root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';require $root.'/modules/presentation/product-navigation-native-destinations.php';require $root.'/includes/class-mad4b-native-presentation-loader.php';$before=$hooks;MAD4B_Native_Presentation_Loader_V1::boot_destination_hierarchy_tags();
 if(in_array($mode,['router','late'],true)){check($hooks===$before&&!function_exists('shared_destination_tag_current'),'closed '.$mode);exit;}
 $manager=new class{public array $tags=[];function register($t){$this->tags[$t->get_name()]=$t;}};
 foreach([51,52] as $priority)foreach($hooks['elementor/dynamic_tags/register'][$priority]??[] as $fn)$fn($manager);
 check(count($manager->tags)===2,'exact two native tags');$old=$hooks;MAD4B_Native_Presentation_Loader_V1::boot_destination_hierarchy_tags();check($old===$hooks,'idempotent');
 $render=static function($name,$settings)use($manager){$tag=$manager->tags[$name];$tag->settings=$settings;ob_start();$tag->render();return ob_get_clean();};
 check($render('shared-destination-ancestor',['term_level'=>'country','link_to_term'=>'yes'])==='<a href="https://fixture.invalid/destination/1">Egypt</a>','ancestor link');
 check($render('shared-destination-hierarchy-heading',['heading_kind'=>'regional_attractions'])==='Explore Attractions Around Aswan Governorate','regional heading');
 check($render('shared-destination-hierarchy-heading',['heading_kind'=>'tree'])==='Explore Aswan &amp; Nearby Destinations','current heading');
 $public[2]='0';check($render('shared-destination-hierarchy-heading',['heading_kind'=>'tree'])===''&&$render('shared-destination-ancestor',['term_level'=>'country'])==='','hidden ancestor denied');$public[2]='1';$options['destination-activation']['active_countries']=[];check($render('shared-destination-ancestor',['term_level'=>'country'])==='','inactive root denied');$options['destination-activation']['active_countries']=[1];$current=0;check($render('shared-destination-hierarchy-heading',[])==='','no context denied');
 check((defined('MAD4B_COMMERCE_RUNTIME_ENABLED')===($mode==='conflict'))&&($before['elementor/frontend/builder_content_data']??[])===($hooks['elementor/frontend/builder_content_data']??[]),'runtime mode unchanged; no template hooks');
}
