<?php
define('ABSPATH',__DIR__);
$GLOBALS['opts']=[];$GLOBALS['events']=[];$GLOBALS['deps']=[];
class MAD4B_Presentation_Experience { static function enabled($key){return $key==='brand-pattern-library';} }
class MAD4B_Page_Dependency_Cache {
 static function depend($key){$GLOBALS['deps'][]=$key;}
 static function invalidate($keys,$cause){$GLOBALS['events'][]=['invalidate',$keys,$cause];return ['status'=>'ok'];}
}
function add_action(...$args){}
function add_filter(...$args){}
function do_action(...$args){$GLOBALS['events'][]=$args;}
function get_option($key,$default=[]){return $GLOBALS['opts'][$key]??$default;}
function get_post_type($id){return $id===10?'attachment':'post';}
function wp_get_attachment_url($id){return $id===10?'https://local.test/art.png':false;}
function check($v,$msg){if(!$v)throw new RuntimeException($msg);}
require __DIR__.'/../src/presentation/modules/brand-pattern-library.php';
check(class_exists('MAD4B_Brand_Pattern_Library'),'owner missing');
check(MAD4B_Brand_Pattern_Library::image('orbit-ivory')===[],'foreign fallback');
check($GLOBALS['deps']===['brand_pattern:orbit-ivory'],'missing dependency');
$row=['key'=>'local-shape','media'=>['id'=>10],'kind'=>'shape'];
$GLOBALS['opts']['look-and-feel']=['company_pattern_library'=>[$row,['key'=>'invalid-asset','media'=>11]]];
check(MAD4B_Brand_Pattern_Library::image('local-shape')===['id'=>10,'url'=>'https://local.test/art.png'],'native asset');
check(MAD4B_Brand_Pattern_Library::image('invalid-asset')===[],'nonattachment');
$fields=MAD4B_Brand_Pattern_Library::raw_fields([], (object)['slug'=>'look-and-feel']);
check(count($fields)===2 && MAD4B_Brand_Pattern_Library::raw_fields($fields,(object)['slug'=>'look-and-feel'])===$fields,'schema duplication');
$old=['company_pattern_library'=>[$row]];$new=['company_pattern_library'=>[$row+['title'=>'Local']]];
mad4b_brand_pattern_library_invalidate($old,$old,'look-and-feel');
check(!$GLOBALS['events'],'unchanged invalidation');
mad4b_brand_pattern_library_invalidate($old,$new,'look-and-feel');
check($GLOBALS['events'][0]===['invalidate',['brand_pattern:local-shape'],'brand_pattern_changed'],'incorrect scope');
check($GLOBALS['events'][1][1]['generated_css_verified']===false,'false CSS proof');
echo "PASS brand pattern candidate\n";
