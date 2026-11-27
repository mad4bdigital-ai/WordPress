<?php
define('ABSPATH','/fixture/');
class WP_Term {
 function __construct(public int $term_id,public string $slug,public int $parent=0,public string $taxonomy='transportation-types'){}
}
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}
function add_filter(...$a){}
function get_term($id,$tax){return $GLOBALS['terms'][$id]??new WP_Error();}
function get_terms($a){return array_values(array_filter($GLOBALS['terms'],fn($t)=>$t->parent===0&&$t->taxonomy==='transportation-types'));}
function apply_filters($tag,$id,...$args){return $tag==='wpml_object_id'&&array_key_exists($id,$GLOBALS['translations'])?$GLOBALS['translations'][$id]:$id;}
function get_posts($a){return $a['post_type']==='transportations'&&$a['post_status']==='publish'?[100,101,102,103]:[];}
function get_post_meta($id,$k,$single=true){return $GLOBALS['meta'][$id][$k]??'';}
function get_the_title($id){return 'Fixture '.$id;}
function get_post_thumbnail_id($id){return 0;}
function get_post_status($id){return 'publish';}
function home_url($p){return 'https://fixture.invalid/';}
require dirname(__DIR__).'/includes/transport-readiness.php';
require dirname(__DIR__).'/includes/transport-enrichment-audit.php';
$c=MAD4B_Transport_Pricing_Readiness_V1::class;
function ck($ok,$label){if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$terms=[900=>new WP_Term(900,'street-transport'),901=>new WP_Term(901,'private-car',900),
  910=>new WP_Term(910,'train'),911=>new WP_Term(911,'talgo',910),
  920=>new WP_Term(920,'water-transport'),930=>new WP_Term(930,'air-transport'),
  940=>new WP_Term(940,'adventure-transport'),568=>new WP_Term(568,'unrelated'),
  950=>new WP_Term(950,'tren'),951=>new WP_Term(951,'talgo-es',950),
  960=>new WP_Term(960,'tren-missing'),961=>new WP_Term(961,'sleeping-es',960),
  970=>new WP_Term(970,'wrong-taxonomy',0,'other')];
$translations=[950=>910,951=>911,960=>null,961=>911];
ck($c::taxonomyIdentity(900,901)===['mode'=>'road','mode_slug'=>'street-transport','type_slug'=>'private-car','type_parent_verified'=>true],'road resolved from actual tenant slug');
ck($c::taxonomyIdentity(910,911)['mode']==='rail','rail root with nonhistorical ID');
ck($c::taxonomyIdentity(950,951)===['mode'=>'rail','mode_slug'=>'train','type_slug'=>'talgo','type_parent_verified'=>true],'translated parent and child use canonical source');
ck($c::taxonomyIdentity(568)['mode']==='unknown','old ID cannot confer mode identity');
ck($c::taxonomyIdentity(970)['mode']==='unknown','foreign taxonomy refused');
ck($c::taxonomyIdentity(960,961)['mode']==='unknown','unmapped translation stays unknown');
ck(!$c::taxonomyIdentity(900,911)['type_parent_verified'],'cross-mode type rejected');
$translations[951]=901;
ck(!$c::taxonomyIdentity(950,951)['type_parent_verified'],'canonical child parent drift rejected');$translations[951]=911;
ck($c::taxonomyIdentity(901)['mode']==='unknown','child cannot masquerade as root');
ck($c::discoveredModes()===[900=>'road',910=>'rail',920=>'water',930=>'air',940=>'adventure',950=>'rail'],'dynamic mode inventory excludes unrecognized roots');
$info=$c::assess_transport(['id'=>100,'mode_id'=>900,'type_id'=>901,'type_parent_id'=>900,'service_mode'=>'point_to_point']);
ck($info['status']==='structurally_valid'&&$info['mode']==='road','readiness uses verified native relation');
$info=$c::assess_transport(['id'=>100,'mode_id'=>900,'type_id'=>911,'type_parent_id'=>900,'service_mode'=>'point_to_point']);
ck(in_array('type_parent_mismatch',$info['issues'],true),'caller-supplied parent cannot conceal mismatch');
$meta=[100=>['trans_mode'=>900,'trans_type'=>901],101=>['trans_mode'=>950,'trans_type'=>951,'trans_gellery'=>'vip.webp'],102=>['trans_mode'=>568],103=>['trans_mode'=>900,'trans_type'=>911]];
$r=MAD4B_Transport_Enrichment_Audit_V1::snapshot();$items=array_column($r['items'],'issues','id');
ck(in_array('vehicle_capacity_missing',$items[100],true),'road capacity audit follows native slug');
ck(in_array('gallery_rail_class_mismatch',$items[101],true)&&in_array('train_schedule_time_missing_or_invalid',$items[101],true),'translated rail class and schedule audit');
ck(in_array('transport_mode_unknown',$items[102],true)&&!in_array('vehicle_capacity_missing',$items[102],true),'unknown mode never uses legacy ID');
ck(in_array('type_parent_mismatch',$items[103],true)&&!in_array('gallery_rail_class_mismatch',$items[103],true),'mismatched rail child not treated as rail');
ck(!$r['mutation_performed']&&!$r['checkout_authorized'],'audit remains read-only');
