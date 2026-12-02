<?php
namespace Elementor\Core\DynamicTags { class Tag {public array $settings=[];function get_settings($key){return $this->settings[$key]??'';}} }
namespace {
 define('ABSPATH',__DIR__);define('WPMU_PLUGIN_DIR',__DIR__.'/missing-mu');$mode=$argv[1]??'native';
 if($mode!=='disabled')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
 if($mode==='conflict')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
 if($mode==='router'){class MAD4B_MU_File_Resolver_V1{}}
 if($mode!=='inactive'){class MAD4B_Commerce_Modules_V1{}}
 $hooks=[];$allowed=true;$count=2;$terms=[];$queried=2;
 class WP_Term {function __construct(public int $term_id,public string $taxonomy,public string $name,public string $description=''){}}
 $terms=[1=>new WP_Term(1,'transportation-types','Parent'),2=>new WP_Term(2,'transportation-types','Child','<b>Details</b>'),3=>new WP_Term(3,'category','Unsupported')];
 class WP_Query {public int $found_posts;function __construct($args=[]){$this->found_posts=$GLOBALS['count'];if($args)$GLOBALS['last_query']=$args;}function get_queried_object(){return $GLOBALS['terms'][$GLOBALS['queried']]??null;}function is_tax($tax){return $this->get_queried_object()?->taxonomy===$tax;}}
 $wp_the_query=new WP_Query();
 function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][$h][$p][]=$cb;}function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}function did_action($h){return (int)($GLOBALS['mode']==='late'&&$h==='init');}
 function service_channel_allowed($owner,$channel){return $owner==='transportations'&&$channel==='destination_discovery'&&$GLOBALS['allowed'];}function get_taxonomy($tax){return $tax==='transportation-types'?(object)['public'=>true,'object_type'=>['transportations']]:null;}function get_ancestors($id,$tax,$kind){return $id===2?[1]:[];}function get_term($id,$tax){return $GLOBALS['terms'][$id]??null;}function wp_strip_all_tags($s){return strip_tags($s);}function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}function check($ok,$label){if(!$ok)throw new \RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
 $root=dirname(__DIR__).'/wp-content/plugins';require $root.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';require $root.'/mad4b-platform/includes/class-mad4b-native-presentation-loader.php';MAD4B_Native_Presentation_Loader_V1::boot_taxonomy_archive_tag();
 if($mode!=='native'){check(!$hooks&&!class_exists('Shared_Product_Taxonomy_Archive_Presentation_v1',false),'closed '.$mode);exit;}
 $manager=new class{public array $tags=[];function register($t){$this->tags[$t->get_name()]=$t;}};foreach($hooks['elementor/dynamic_tags/register'][55]??[] as $fn)$fn($manager);check(array_keys($manager->tags)===['shared-taxonomy-archive-context'],'native tag');$old=$hooks;MAD4B_Native_Presentation_Loader_V1::boot_taxonomy_archive_tag();check($hooks===$old,'idempotent');
 $render=static function($field)use($manager){$tag=$manager->tags['shared-taxonomy-archive-context'];$tag->settings=['field'=>$field];ob_start();$tag->render();return ob_get_clean();};
 check($render('name')==='Child','term name');check($render('parent')==='Parent','parent name');check($render('description')==='Details','description');check($render('service_state')==='Available to explore','availability');$ctx=shared_archive_presentation_current();check(!$ctx['sale_authorized']&&!$ctx['standalone_allowed'],'no sale authority');$q=$GLOBALS['last_query'];check($q['tax_query'][0]['include_children']===true&&$q['has_password']===false&&$q['meta_query'][2]['compare']==='NOT EXISTS','original eligible query');$allowed=false;check($render('service_state')==='Unavailable','disabled service');$queried=3;check($render('name')==='','unknown taxonomy denied');$queried=0;check($render('name')==='','missing context denied');check(array_keys($hooks)===['elementor/dynamic_tags/register'],'no legacy query or template hooks');
}
