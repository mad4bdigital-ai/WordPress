<?php
define('ABSPATH',__DIR__);
class MAD4B_Presentation_Experience {static function enabled($k){return $k==='native-page-context';}}
class WP_Term {public $term_id=11;public $taxonomy='destinations';public $name='Native destination';}
class WP_Post {public $ID=21;public $post_status='publish';}
$GLOBALS['kind']='term';$GLOBALS['language']='ar';$GLOBALS['authoring']='en';$GLOBALS['hooks']=[];
function add_filter(...$args){$GLOBALS['hooks'][]=$args[0];}
function add_action(...$args){$GLOBALS['hooks'][]=$args[0];}
function add_shortcode(...$args){$GLOBALS['hooks'][]=$args[0];}
function apply_filters($k,$d){return $k==='wpml_current_language'?$GLOBALS['language']:($k==='wpml_default_language'?'en':$d);}
function is_404(){return $GLOBALS['kind']==='404';}
function is_search(){return $GLOBALS['kind']==='search';}
function is_front_page(){return false;}
function is_home(){return false;}
function is_post_type_archive(){return $GLOBALS['kind']==='archive';}
function is_tax(){return $GLOBALS['kind']==='term';}
function is_category(){return false;}
function is_tag(){return false;}
function is_singular(){return $GLOBALS['kind']==='single';}
function get_queried_object(){return is_tax()?new WP_Term():new WP_Post();}
function get_term_meta($id,$key,$single){return $key==='_mad4b_presentation_authoring_lang'?$GLOBALS['authoring']:($key==='_mad4b_presentation_heading'?'Localized heading':'Localized intro');}
function get_post_meta($id,$key,$single){return $key==='_mad4b_presentation_authoring_lang'?$GLOBALS['authoring']:($key==='_mad4b_presentation_heading'?'Single override':'Single intro');}
function term_description($id,$tax){return 'Native intro';}
function get_query_var($key){return 'tours';}
function get_post_type_object($key){return (object)['labels'=>(object)['name'=>'Native tours']];}
function get_the_archive_description(){return 'Archive intro';}
function get_the_title($id){return 'Native post';}
function get_post_field($f,$id){return 'Native excerpt';}
function get_search_query($escaped){return 'Cairo';}
function get_option($key,$default=[]){return ['mad4b_mode_search_heading'=>'Find %search_query%','mad4b_mode_search_intro'=>'Custom intro'];}
function __($s){return $s;}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
require __DIR__.'/../src/presentation/modules/native-page-context.php';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='Native destination','unapproved translation');
$GLOBALS['authoring']='ar';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='Localized heading','approved override');
$GLOBALS['kind']='archive';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='Native tours','archive');
$GLOBALS['kind']='single';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='Single override','single');
$GLOBALS['kind']='search';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='Search Results for: Cairo','translated search');
$GLOBALS['language']='en';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='Find Cairo','source search');
$GLOBALS['kind']='404';
check(MAD4B_Experience_Page_Context_V1::text_field('heading')==='','404');
check(MAD4B_Experience_Page_Context_V1::text_field('unsafe')==='','unknown field');
check($GLOBALS['hooks']===['jet-engine/listings/dynamic-field/custom-value','mad4b_page_context','elementor/dynamic_tags/register'],'unexpected write hooks');
echo "PASS native page context\n";

check(!class_exists('MAD4B_Native_Page_Modes',false),'partial runtime claimed full owner');
