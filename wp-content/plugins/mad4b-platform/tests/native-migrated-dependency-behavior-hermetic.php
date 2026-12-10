<?php
/** Native-only, networkless, in-memory regression of migrated dependencies. */
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
define('ICL_SITEPRESS_VERSION','fixture');
class WP_Post { public function __construct(public int $ID, public string $post_type='tours-and-activities', public string $post_status='publish') {} }
class WP_Term { public function __construct(public int $term_id,public string $taxonomy='destinations',public string $slug='') {} }
class wpdb {
 public string $prefix='fixture_', $posts='fixture_posts', $postmeta='fixture_postmeta', $term_taxonomy='fixture_term_taxonomy', $term_relationships='fixture_term_relationships', $last_error='';
 public array $queries=[], $args=[], $rows=[], $ids=[];
 public ?array $row=null;
 function prepare($sql,...$args){$this->args=$args;return $sql;}
 function get_var($q){$this->queries[]=$q;return $this->prefix.'icl_translations';}
 function get_row($q,$format){$this->queries[]=$q;return $this->row;}
 function get_results($q,$format){$this->queries[]=$q;return $this->rows;}
 function get_col($q){$this->queries[]=$q;return $this->ids;}
 function esc_like($v){return addcslashes($v,'_%\\');}
}
$GLOBALS['wpdb']=new wpdb();
$GLOBALS['opt']=[];$GLOBALS['meta']=[];$GLOBALS['writes']=[];$GLOBALS['events']=[];$GLOBALS['admin']=false;$GLOBALS['nonce']=false;$GLOBALS['revision']=false;
function add_action(...$a){} function add_filter(...$a){} function is_admin(){return false;}
function get_option($k,$d=false){return $GLOBALS['opt'][$k]??$d;}
function update_option($k,$v,$autoload=null){$GLOBALS['opt'][$k]=$v;$GLOBALS['writes'][]=['option',$k];return true;}
function delete_option($k){unset($GLOBALS['opt'][$k]);$GLOBALS['writes'][]=['delete_option',$k];return true;}
function get_post($id){return $id===99?new WP_Post(99,'revision','inherit'):new WP_Post($id);}
function get_post_type($id){return $id===99?'revision':($id===8?'page':'tours-and-activities');}
function get_post_meta($id,$k,$single=true){return $GLOBALS['meta'][$id][$k]??'';}
function update_post_meta($id,$k,$v){$GLOBALS['meta'][$id][$k]=$v;$GLOBALS['writes'][]=['meta',$id,$k];return true;}
function delete_post_meta($id,$k){unset($GLOBALS['meta'][$id][$k]);$GLOBALS['writes'][]=['delete_meta',$id,$k];return true;}
function current_user_can($cap,...$a){return $GLOBALS['admin'];}
function wp_is_post_revision($id){return $GLOBALS['revision'];}
function wp_is_post_autosave($id){return false;}
function wp_verify_nonce($n,$action){return $GLOBALS['nonce']&&$n==='fixture'&&$action==='mad4b_gallery_stage_times_7';}
function wp_unslash($x){return $x;} function sanitize_text_field($x){return trim($x);}
function wp_strip_all_tags($x){return strip_tags($x);}
function esc_html($x){return htmlspecialchars($x,ENT_QUOTES);} function esc_attr($x){return esc_html($x);}
function do_shortcode($x){$GLOBALS['events'][]=['shortcode',$x];return '<form>fixture</form>';}
function apply_filters($h,$v,...$a){return match($h){'wpml_current_language'=>'es','wpml_default_language'=>'en','wpml_object_id'=>($a[0]??'')==='tours-and-activities'&&$v===12?11:$v,default=>$v};}
function home_url($p='/'){return 'https://fixture.invalid'.$p;}
function is_front_page(){return true;} function is_wp_error($x){return false;}
function absint($x){return abs((int)$x);} function get_current_blog_id(){return 1;}
function get_post_status($id){return 'publish';}
function get_permalink($id){return 'https://fixture.invalid/page/'.$id;}
function get_post_type_archive_link($type){return 'https://fixture.invalid/archive/'.$type;}
function metadata_exists($kind,$id,$key){return isset($GLOBALS['meta'][$id][$key]);}
function clean_post_cache($id){$GLOBALS['events'][]=['clean',$id];}
function do_action($h,...$a){$GLOBALS['events'][]=[$h,...$a];}
function ok($test,$result){if(!$result)throw new RuntimeException($test);echo "PASS ".$test.PHP_EOL;}
$root=dirname(__DIR__).'/modules/presentation/mu-batch/';
foreach(['425-mad4b-contact-page-dynamic.php','mad4b-elementor-copy-coverage.php','mad4b-gallery-stage-policy-v1.php','mad4b-home-top-cities-tour-rank-v1.php','mad4b-navigation-cache-consistency.php','mad4b-tour-gallery-presentation.php'] as $file) require $root.$file;
$db=$GLOBALS['wpdb'];
// Contact forms: only the configured published numeric form is rendered.
$c=MAD4B_Contact_Page_Dynamic::class;
$GLOBALS['opt']['look-and-feel']=['contact_page_fluent_shortcode'=>'[other id="7"]'];
ok('invalid contact shortcode visitor hidden',$c::form()===''&&!$db->queries);
$GLOBALS['admin']=true;
ok('invalid contact shortcode admin warning',str_contains($c::form(),'mad4b-contact-form-warning')&&!$db->queries);
$GLOBALS['opt']['look-and-feel']['contact_page_fluent_shortcode']='[fluentform id="7"]';
$db->row=['id'=>7,'status'=>'draft'];
ok('unpublished form not rendered',str_contains($c::form(),'warning')&&!$GLOBALS['events']);
$GLOBALS['admin']=false;$db->row=['id'=>7,'status'=>'published'];
ok('published exact form rendered',str_contains($c::form(),'<form>fixture</form>')&&$db->args===[7]&&$GLOBALS['events']===[['shortcode','[fluentform id="7"]']]);
ok('contact form no stored mutation',!$GLOBALS['writes']);
// Copy inventory: only its own options are written; preview stays read-only.
$c=MAD4B_Elementor_Copy_Coverage::class;
$c::dirty(1,7,'unrelated');$c::dirty(1,99,'_elementor_data');
ok('dirty ignores unrelated or revision',!$GLOBALS['writes']);
$c::dirty(1,7,'_elementor_data');
ok('dirty tracks exact document',isset($GLOBALS['opt'][$c::DIRTY][7])&&$GLOBALS['writes']===[['option',$c::DIRTY]]);
$db->rows=[['ID'=>7,'post_type'=>'elementor_library','post_title'=>'Fixture','post_status'=>'publish','language_code'=>'es','trid'=>1]];
$GLOBALS['meta'][7]['_elementor_data']=json_encode([['id'=>'heading1','widgetType'=>'heading','settings'=>['title'=>'Example translated heading']]]);
$GLOBALS['writes']=[];
$scan=$c::scan(false);
ok('copy scan preview has no writes',$scan['parsed']===1&&$scan['fields']===1&&!$GLOBALS['writes']&&isset($GLOBALS['opt'][$c::DIRTY]));
$scan=$c::scan(true);
ok('copy scan stores only inventory and clears dirty',$GLOBALS['writes']===[['option',$c::STORE],['delete_option',$c::DIRTY]]&&$scan['content_changes']===false);
$GLOBALS['writes']=[];
// Stage saving must preserve WordPress actor/nonce and existing itinerary row.
$c=MAD4B_Gallery_Stage_Policy_V1::class;
$GLOBALS['meta'][7]['tour_mode']='activity';$GLOBALS['meta'][7]['itinerary_item']=['visit'=>['title'=>'Museum']];
$_POST=['mad4b_gallery_stage_times_nonce'=>'fixture','mad4b_gallery_stages'=>['visit'=>['start'=>'9 AM','end'=>'11:30 AM'],'foreign'=>['start'=>'10 AM']]];
$c::save(7,new WP_Post(7));
ok('stage save denied without capability',!$GLOBALS['writes']);
$GLOBALS['admin']=true;$c::save(7,new WP_Post(7));
ok('stage save denied without nonce',!$GLOBALS['writes']);
$GLOBALS['nonce']=true;$GLOBALS['revision']=true;$c::save(7,new WP_Post(7));
ok('stage save skips revision',!$GLOBALS['writes']);
$GLOBALS['revision']=false;$c::save(7,new WP_Post(7));
$v=$GLOBALS['meta'][7][$c::META];
ok('stage save only existing itinerary row',array_keys($v)===['visit']&&$v['visit']['start']==='09:00'&&$v['visit']['end']==='11:30'&&$v['visit']['title_hash']===hash('sha256','Museum')&&$GLOBALS['writes']===[['meta',7,$c::META]]);
$GLOBALS['meta'][7]['tour_mode']='cruise_tour';$GLOBALS['writes']=[];$c::save(7,new WP_Post(7));
ok('cruise itinerary protected',!$GLOBALS['writes']);
$GLOBALS['meta'][7]['tour_mode']='activity';$_POST['mad4b_gallery_stages']['visit']=['start'=>'11 AM','end'=>'9 AM'];$c::save(7,new WP_Post(7));
ok('invalid reverse interval not saved',$GLOBALS['writes']===[['delete_meta',7,$c::META]]);
// Ranking query uses tenant-local published tours in current language.
$c=MAD4B_Home_Top_Cities_Tour_Rank_V1::class;
$db->rows=[['destination_id'=>4,'tour_count'=>3],['destination_id'=>999,'tour_count'=>100]];
$terms=[new WP_Term(3),new WP_Term(4),new WP_Term(4)];
ok('rank exact local counts',$c::published_tour_counts($terms)===[3=>0,4=>3]&&$db->args===['es',3,4]);
$sql=end($db->queries);
ok('rank query excludes draft and password protected',str_contains($sql,"p.post_status='publish'")&&str_contains($sql,"p.post_password=''")&&str_contains($sql,'COUNT(DISTINCT p.ID)'));
$before=count($db->queries);
ok('rank unrelated taxonomy not queried',$c::published_tour_counts([new WP_Term(3,'category')])===null&&count($db->queries)===$before);
$db->last_error='fixture failure';
ok('rank query failure preserves fallback',$c::published_tour_counts($terms)===null);
$db->last_error='';
// Navigation invalidation targets only exact query results, once per request.
$c=MAD4B_Navigation_Cache_Consistency_V1::class;
$db->ids=[8,9];$GLOBALS['meta'][8]['_elementor_element_cache']='cache';$GLOBALS['meta'][10]['_elementor_element_cache']='unrelated';
$GLOBALS['writes']=[];$GLOBALS['events']=[];
$result=$c::invalidate_headers();
ok('navigation exact cache invalidation',$result===['invalidated'=>1,'templates'=>[8,9]]&&$GLOBALS['writes']===[['delete_meta',8,'_elementor_element_cache']]&&isset($GLOBALS['meta'][10]['_elementor_element_cache']));
ok('navigation scoped event only',$GLOBALS['events'][0]===['clean',8]&&$GLOBALS['events'][1][0]==='mad4b/navigation/cache_invalidation'&&count($GLOBALS['events'])===2);
ok('navigation query uses native marker and published templates',$db->args===['%product-native-navigation%']&&str_contains(end($db->queries),"p.post_type='elementor_library'")&&str_contains(end($db->queries),"p.post_status='publish'"));
ok('navigation deduplicates same request',$c::invalidate_headers()['already_done']===true&&count($GLOBALS['writes'])===1);
// Read-only duplicate gallery advisory: translated family is counted once.
$c=MAD4B_Tour_Gallery_Advisory_V2::class;
$GLOBALS['writes']=[];$db->rows=[['post_id'=>11,'digest'=>str_repeat('a',64)],['post_id'=>12,'digest'=>str_repeat('a',64)],['post_id'=>13,'digest'=>str_repeat('a',64)]];
$policy=['post_types'=>['tours-and-activities']];
$before=count($db->queries);
ok('advisory ignores unrelated policy',$c::issues([],['post_types'=>['post']])===[]&&count($db->queries)===$before);
$out=$c::issues([],$policy);
ok('advisory distinct translated families',array_column($out,'object_id')===[11,13]&&array_unique(array_column($out,'code'))===['media_gallery_reused_across_tours']&&!$GLOBALS['writes']);
$db->last_error='fixture';
ok('advisory preserves incomplete scan evidence',$c::issues([],$policy)===[['source'=>'mad4b-tour-gallery-diagnostics','code'=>'media_gallery_scan_incomplete']]&&!$GLOBALS['writes']);
// Reviews refresh is scoped to the native template family and matching consumers.
require $root.'mad4b-single-reviews-native-visibility.php';
$c=MAD4B_Universal_Reviews_Visibility_V2::class;
$family=$c::family_ids();$db->ids=[8,8];$GLOBALS['writes']=[];$GLOBALS['events']=[];
$c::refresh_references();
$expected=array_map(static fn($id)=>['delete_meta',$id,'_elementor_element_cache'],array_values(array_unique(array_merge([8],$family))));
ok('review refresh exact unique consumers and source family',$GLOBALS['writes']===$expected&&isset($GLOBALS['meta'][10]['_elementor_element_cache']));
ok('review refresh queries published Elementor data',str_contains(end($db->queries),"pm.meta_key='_elementor_data'")&&str_contains(end($db->queries),"p.post_status='publish'"));
$purges=array_values(array_filter($GLOBALS['events'],static fn($e)=>$e[0]==='litespeed_purge_post'));
ok('review refresh targeted post purges',array_column($purges,1)===array_column($expected,1)&&!in_array('litespeed_purge_all',array_column($GLOBALS['events'],0),true));
echo "NATIVE_MIGRATED_DEPENDENCY_BEHAVIOR: PASS\n";
