<?php
namespace Elementor\Core\Files\CSS {
 final class Post {
  public static function create($id){return new self($id);}
  public function __construct(private int $id){}
  public function enqueue(){\wp_enqueue_style('elementor-post-'.$this->id);}
 }
}
namespace {
define('ABSPATH',__DIR__);
function add_action($key,$fn,...$args){if($key==='wp_print_styles')$GLOBALS['run']=$fn;}
function is_admin(){return false;}
function is_feed(){return false;}
function wp_doing_ajax(){return false;}
function is_singular(){return false;}
function wp_styles(){return (object)['queue'=>$GLOBALS['queue']];}
function wp_style_is($key,$status){return $status==='registered'||in_array($key,$GLOBALS['queue'],true);}
function wp_enqueue_style($key){$GLOBALS['queue'][]=$key;}
function get_post_meta($id,$key,$one){return $GLOBALS['meta'][$id][$key]??'';}
function get_post_type($id){return $id===5?'jet-engine':'elementor_library';}
function get_post_status($id){return $id===6?'draft':'publish';}
function absint($n){return abs((int)$n);}
function get_option($key,$default){return $key==='mad4b_taxonomy_faq_template_id'?8:$default;}
function wp_json_encode($data){return json_encode($data);}
require dirname(__DIR__).'/modules/presentation/native-elementor-css-lifecycle.php';
function refNode($id){return ['widgetType'=>'template','settings'=>['template_id'=>$id]];}
foreach(['header','footer','archive','single-post','single-page','error-404','product-archive'] as $type){
 $queue=['elementor-post-1'];
 $dynamic=refNode(7);
 $dynamic['settings']['__dynamic__']=['template_id'=>'tag'];
 $meta=[1=>['_elementor_template_type'=>$type,'_elementor_data'=>[refNode(2),refNode(2),refNode(6),$dynamic]],
  2=>['_elementor_data'=>json_encode([['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>5]]])],
  5=>['_elementor_data'=>[refNode(1)]],6=>['_elementor_data'=>[refNode(5)]],7=>['_elementor_data'=>[refNode(5)]],
  8=>['_elementor_data'=>[['widgetType'=>'nested-accordion']]]];
 $run();
 if($queue!==['elementor-post-1','elementor-post-2','elementor-post-5'])throw new Exception($type.' dependency traversal');
 $meta[1]['_elementor_data'][]=['widgetType'=>'shortcode','settings'=>['shortcode'=>'[mad4b_taxonomy_faq_archive]']];
 $run();
 if(!in_array('elementor-post-8',$queue,true)||!in_array('widget-nested-accordion',$queue,true))throw new Exception($type.' FAQ styles');
}
echo "PASS 7 template types, dependency traversal and FAQ ownership\n";
}
namespace {
function shortcode_parse_atts($text){return ['id'=>trim(explode('=',$text)[1],'"')];}
$refs=MAD4B_Elementor_Widget_CSS_Integrity_V1::document_references([
 ['widgetType'=>'shortcode','settings'=>['shortcode'=>'[elementor-template id="12"] [elementor-template id=13] [[elementor-template id=14]]']],
 ['widgetType'=>'jet-dropbar','settings'=>['template_id'=>15]],
 ['widgetType'=>'shortcode','settings'=>['shortcode'=>'[elementor-template id=16]','__dynamic__'=>['shortcode'=>'dynamic']]],
]);
if(array_column($refs['references'],'id')!==[12,13,15]||$refs['unresolved']!==['shortcode'])throw new Exception('shortcode and dropbar');
echo "PASS shortcode and dropbar dependencies\n";
}
namespace {
$grid=['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>21,'injection_items'=>[
 ['item'=>'22'],['item'=>'22'],['item'=>'23','__dynamic__'=>['item'=>'tag']],['item'=>''],null]]];
$refs=MAD4B_Elementor_Widget_CSS_Integrity_V1::document_references([$grid]);
if(array_column($refs['references'],'id')!==[21,22]||$refs['unresolved']!==['listing'])throw new Exception('grid injections');
$grid['settings']['__dynamic__']=['injection_items'=>'tag'];
$refs=MAD4B_Elementor_Widget_CSS_Integrity_V1::document_references([$grid]);
if(array_column($refs['references'],'id')!==[21]||$refs['unresolved']!==['injection_items'])throw new Exception('dynamic injections');
echo "PASS injected listings, duplicates and dynamic references\n";
$brandCss=file_get_contents(dirname(__DIR__).'/modules/presentation/assets/tour-brand.css');
if(!preg_match('/body \\.elementor \\.mad4b-ud:not\\(\\.mad4b-ud--rates\\) \\.mad4b-ud__trigger\\s*\\{([^}]+)\\}/',$brandCss,$dateRule)||strpos($dateRule[1],'background:var(--ud-bg,Canvas)!important')===false||strpos($dateRule[1],'color:var(--ud-ink,CanvasText)!important')===false)throw new Exception('native date surface and ink must be paired');
echo "PASS native date surface and ink ownership\n";
}
