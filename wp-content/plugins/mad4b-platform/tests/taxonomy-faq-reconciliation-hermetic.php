<?php
// Isolated term metadata fixture, deliberately no persistence functions.
define('ABSPATH',__DIR__);
class WP_Term {public $term_id=192,$taxonomy='tour-types',$name='Day Tours',$parent=0,$count=26;}
function add_action(...$args){} function add_filter(...$args){} function add_shortcode(...$args){}
function get_option($key,$default=null){return $default;} function sanitize_key($s){return strtolower(preg_replace('/[^a-z0-9_-]/i','',$s));}
function wp_strip_all_tags($s){return strip_tags($s);} function wp_kses_post($s){return strip_tags($s,'<p><b>');}
function wp_json_encode($v){return json_encode($v);} function metadata_exists($type,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$id]??[]);}
function get_term_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';} function get_queried_object(){return $GLOBALS['term'];}
function apply_filters($hook,$v,...$args){return $hook==='wpml_current_language'?'en':$v;}
function is_singular($type){return false;} function taxonomy_exists($tax){return true;} function get_terms($args){return $args['taxonomy']==='tour-types'?[$GLOBALS['term']]:[];}
function is_wp_error($v){return false;} function get_current_blog_id(){return 1;} function wp_parse_url($url,$part){return parse_url($url,$part);}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=($argv[1]??'native')==='mu'?dirname(__DIR__,3).'/mu-plugins':dirname(__DIR__).'/modules/presentation/mu-batch';
require $root.'/mad4b-taxonomy-faq-source.php';require $root.'/mad4b-taxonomy-faq-readiness.php';
$c=MAD4B_Taxonomy_FAQ_Source::class;$GLOBALS['term']=$term=new WP_Term();
$raw=['item-0'=>['faq_title'=>'How long does a day tour usually last?','faq_answer'=>'<p>Most day tours range from 4 to 12 hours.</p>'],'item-1'=>['faq_title'=>'Is transportation included?','faq_answer'=>'<p>In most cases, yes.</p>'],'item-2'=>['faq_title'=>'Are day tours family-friendly?','faq_answer'=>'<p>Yes, they are suitable for families.</p>']];
$GLOBALS['meta']=[192=>['faq'=>$raw]];$before=$GLOBALS['meta'];$p=$c::legacy_reconciliation_plan($term);
ck($p['state']==='legacy_review_required'&&$p['candidate_count']===3,'all three native repeater rows detected');
ck($p['rows'][0]['faq_question']===$raw['item-0']['faq_title']&&$p['rows'][0]['faq_answer']===$raw['item-0']['faq_answer'],'original questions and answers preserved');
ck(count(array_unique(array_column($p['rows'],'faq_uid')))===3&&$c::legacy_reconciliation_plan($term)===$p,'stable candidate identity and repeatable plan');
ck(!$p['authorizing']&&!$p['mutation_performed']&&$GLOBALS['meta']===$before,'preview has no write authority or side effects');
ck(count(array_filter($p['rows'],fn($r)=>$r['faq_review']==='draft'&&$r['faq_enabled']==='0'))===3,'legacy candidates remain disabled drafts');
ck($c::items()===[],'legacy source never bypasses approved rendering');
$issues=MAD4B_Taxonomy_FAQ_Readiness::scan();ck(count($issues)===1&&str_contains($issues[0]['label'],'reconcile 3 existing JetEngine FAQ rows'),'readiness prefers reconciliation over rewriting content');
$GLOBALS['meta'][192]['mad4b_term_faq_items']=[];ck($c::legacy_reconciliation_plan($term)['state']==='canonical_field_exists','intentional empty canonical field not overwritten');
$GLOBALS['meta'][192]['mad4b_term_faq_items']=[array_merge($p['rows'][0],['faq_review'=>'approved','faq_enabled'=>'1'])];ck(count($c::items())===1&&MAD4B_Taxonomy_FAQ_Readiness::scan()===[],'approved canonical content remains authoritative');
unset($GLOBALS['meta'][192]['mad4b_term_faq_items']);$GLOBALS['meta'][192]['faq']['duplicate']=$raw['item-0'];ck($c::legacy_reconciliation_plan($term)['candidate_count']===3,'identical duplicates coalesced');
$GLOBALS['meta'][192]['faq']['duplicate']['faq_answer']='Different';$conflict=$c::legacy_reconciliation_plan($term);ck($conflict['state']==='legacy_question_conflict'&&$conflict['rows']===[],'conflicting answers require manual reconciliation');
$GLOBALS['meta'][192]['faq']=array_fill(0,31,$raw['item-0']);ck($c::legacy_reconciliation_plan($term)['state']==='legacy_source_exceeds_review_scope','oversized source not silently truncated');
$GLOBALS['meta'][192]=[];ck($c::legacy_reconciliation_plan($term)['state']==='legacy_source_missing','missing native rows distinguished');
$term->term_id=3300;$GLOBALS['meta'][3300]['faq']=$raw;ck($c::legacy_reconciliation_plan($term)['rows']===$p['rows'],'same source identity independent of local term ID');
$term->taxonomy='unrelated';ck($c::legacy_reconciliation_plan($term)['state']==='unsupported_term','unrelated taxonomy denied');
echo "FAQ_SOURCE_RECONCILIATION: PASS\n";
