<?php
/** Hermetic review of restored dependency boundaries, no live WordPress storage. */
define('ABSPATH',__DIR__.'/');
define('WP_PLUGIN_DIR',__DIR__.'/not-a-plugin-installation');
define('MINUTE_IN_SECONDS',60);
$GLOBALS['hooks']=[];$GLOBALS['opts']=[];$GLOBALS['writes']=[];$GLOBALS['cache']=[];$GLOBALS['switches']=[];$GLOBALS['lang']='es';$GLOBALS['tour']=12;
function add_action($h,$f,$p=10,$a=1){$GLOBALS['hooks'][$h][]=$f;}
function add_filter($h,$f,$p=10,$a=1){add_action($h,$f,$p,$a);}
function has_action($h){return false;}
function apply_filters($h,$v,...$args){
 return match($h){'wpml_current_language'=>$GLOBALS['lang'],'wpml_default_language'=>'en','wpml_post_language_details'=>['language_code'=>'es'],'wpml_object_id'=>$args[0]==='programs'?71:$v,default=>$v};
}
function do_action($h,...$args){if($h==='wpml_switch_language'){$GLOBALS['lang']=$args[0];$GLOBALS['switches'][]=$args[0];}}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,$autoload=null){$GLOBALS['opts'][$k]=$v;$GLOBALS['writes'][]=$k;return true;}
function get_post_type($id){return $id===12?'tours-and-activities':'page';}
function get_post_status($id){return $id===12?'publish':'draft';}
function get_queried_object_id(){return $GLOBALS['tour'];}
function get_the_ID(){return $GLOBALS['tour'];}
function get_post_meta($id,$k,$single=true){return match($k){'tour_mode'=>'cruise_tour','tour_highlights_content'=>'Fixture highlight',default=>''};}
function get_term_meta($id,$k,$single){return $id===71?($k==='program_description'?'Canonical description':[['title'=>'Day one','description'=>'Verified program']]):'';}
function get_term($id,$tax){return new WP_Term($id);}
function is_wp_error($x){return false;}
function absint($v){return abs((int)$v);}
function wp_strip_all_tags($s){return strip_tags($s);}
function maybe_unserialize($v){return $v;}
function maybe_serialize($v){return serialize($v);}
function wp_get_object_terms(...$args){return [];}
function get_post_field(...$args){return '2026-01-01 00:00:00';}
function get_transient($k){return $GLOBALS['cache'][$k]??false;}
function set_transient($k,$v,$ttl){$GLOBALS['cache'][$k]=$v;return true;}
function wp_list_pluck($a,$k){return array_column($a,$k);}
function shared_product_cruise_assigned_programs_v1($id){return [72=>'Linked program'];}
class WP_Term {public function __construct(public int $term_id){}}
class MAD4B_Nile_Board_Property_Inheritance_V1 {public static function property($id){return 99;}}
class MAD4B_Cruise_Program_Composer_V1 {public static function day_rows($id){return ['days'=>[1]];}public static function definition($id){return null;}}
class FixtureDb {
 public $posts='fixture_posts',$termmeta='fixture_termmeta',$prefix='fixture_',$last_error='';
 public $local='';public $queries=[];
 public function prepare($q,...$a){$this->queries[]=[$q,$a];return $q;}
 public function get_var($q){return $this->local;}
 public function get_col($q){return [];}
 public function esc_like($s){return addcslashes($s,'_%');}
}
$GLOBALS['wpdb']=new FixtureDb();
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$dir=dirname(__DIR__).'/modules/presentation/tour-sections/';
require $dir.'mad4b-nile-program-itinerary-bridge-v1.php';
$n=MAD4B_Nile_Program_Itinerary_Bridge_V1::class;
check($n::term_meta_fallback('unchanged',72,'unrelated',true)==='unchanged','unrelated_metadata_preserved');
check($n::term_meta_fallback('unchanged',73,'program_description',true)==='unchanged','unlinked_program_preserved');
$GLOBALS['wpdb']->local='Translated description';
check($n::term_meta_fallback('unchanged',72,'program_description',true)==='unchanged','populated_translation_preserved');
$GLOBALS['wpdb']->local='';
check($n::term_meta_fallback(null,72,'program_description',true)==='Canonical description','linked_missing_translation_fallback');
check($n::term_meta_fallback(null,72,'program_itinerary',true)===[[['title'=>'Day one','description'=>'Verified program']]],'structured_repeater_shape_preserved');
check(!$GLOBALS['writes'],'itinerary_fallback_no_option_writes');
require $dir.'mad4b-tour-photo-quality.php';
$p=MAD4B_Tour_Photo_Quality_V1::class;
$pool=new ReflectionMethod($p,'headline_local_pool');
$before=count($GLOBALS['wpdb']->queries);
check($pool->invoke(null,12,['profile'=>'none'])===[] && count($GLOBALS['wpdb']->queries)===$before,'no_query_without_subject_profile');
$GLOBALS['wpdb']->last_error='fixture SQL failure';
check($pool->invoke(null,12,['profile'=>'nile','rules'=>['subject_hints'=>['ship','bad%input']]])===[],'failed_media_query_no_candidates');
$last=end($GLOBALS['wpdb']->queries);
check($last[1]===['%ship%','en',70],'validated_prepared_media_query');
$GLOBALS['wpdb']->last_error='';
check(($p::scan_one(99)['reason']??null)==='tour_missing'&&!$GLOBALS['writes'],'invalid_scan_one_no_writes');
$GLOBALS['opts'][$p::CURSOR]=41;
$result=$p::scan_batch(12);
check($result['cycle_complete']&&$result['cursor']===0&&$result['scanned']===0,'empty_scan_batch_resets_cursor');
check($GLOBALS['writes']===[$p::CURSOR,$p::OPTION],'batch_updates_only_scan_state');
$GLOBALS['writes']=[];
require $dir.'mad4b-tour-story-gallery.php';
$g=MAD4B_Tour_Story_Gallery_V1::class;
check($g::build(99)['sections']===[]&&!$GLOBALS['cache'],'invalid_story_no_cache');
$story=$g::build(12);
check($story['language']==='es'&&$story['canonical_post_id']===12&&$story['sections']===[],'valid_empty_story_no_invented_media');
check($GLOBALS['switches']===['en','es']&&$GLOBALS['lang']==='es','wpml_locale_restored');
check(count($GLOBALS['cache'])===1&&!$GLOBALS['writes']&&!$story['mutated_gallery']&&!$story['source_media_copied'],'story_only_writes_cache');
check($g::build(12)===$story&&count($GLOBALS['switches'])===2,'story_cache_reused');
$touch=$GLOBALS['hooks']['updated_term_meta'][0];$touch(1,72,'other_field');
check(!$GLOBALS['writes'],'unrelated_metadata_no_revision');
$touch(1,72,'image_gellery');$GLOBALS['hooks']['delete_attachment'][0]();
check($GLOBALS['writes']===array_fill(0,2,'mad4b_story_gallery_media_revision_v1')&&$GLOBALS['opts']['mad4b_story_gallery_media_revision_v1']===3,'gallery_revision_scoped');
