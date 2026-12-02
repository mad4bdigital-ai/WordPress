<?php
/** Provider evidence only; no Elementor rendering or database writes. */
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function sanitize_text_field($s){return strip_tags($s);}
function absint($v){return abs((int)$v);}
function maybe_unserialize($v){return is_string($v)&&substr($v,0,2)==='a:'?unserialize($v,['allowed_classes'=>false]):$v;}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
final class ThemeEvidenceDB {
 public $posts='wp_posts',$postmeta='wp_postmeta',$prefix='wp_',$rows=[],$translations=[];
 function prepare($sql,...$args){return $sql;}
 function get_var($sql){return 'wp_icl_translations';}
 function get_results($sql,$mode){return strpos($sql,'source_language_code')!==false?$this->translations:$this->rows;}
}
$wpdb=new ThemeEvidenceDB();
require dirname(__DIR__).'/wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/class-mad4b-scp-theme-builder-priority-plan.php';
$c=MAD4B_SCP_Theme_Builder_Priority_Plan::class;
function node($id,$widget,$settings){return ['id'=>$id,'widgetType'=>$widget,'settings'=>$settings,'elements'=>[]];}
function row($id,$rules,$nodes=[]){return ['ID'=>$id,'post_title'=>'Fixture','template_type'=>'header','conditions_data'=>$rules,'elementor_data'=>json_encode($nodes)];}
function tr($id,$group,$lang,$source){return ['element_id'=>$id,'trid'=>$group,'language_code'=>$lang,'source_language_code'=>$source];}
$nodes=[
 node('off','jet-listing-grid',['custom_query'=>'false','custom_query_id'=>'17','lisitng_id'=>'23']),
 node('on','jet-listing-grid',['custom_query'=>'yes','custom_query_id'=>'19','lisitng_id'=>'24']),
 node('dynamic','jet-listing-grid',['custom_query'=>'yes','custom_query_id'=>'20','__dynamic__'=>['custom_query_id'=>'tag']]),
 node('filter','jet-smart-filters-select',['filter_id'=>'7','query_id'=>'provider_key']),
 node('hidden','heading',['jedv_enabled'=>'false','jedv_conditions'=>[['query_id'=>99]]]),
 node('visible','heading',['jedv_enabled'=>'yes','jedv_conditions'=>[['query_id'=>21]]]),
 node('shortcode','shortcode',['shortcode'=>'[elementor-template id="44"]'])
];
$wpdb->rows=[row(1,serialize(['include/general']),$nodes),row(2,''),row(3,serialize(['malformed'])),row(4,''),row(5,'garbled'),row(6,'')];
$wpdb->translations=[tr(1,1,'en',null),tr(2,1,'es','en'),tr(3,2,'en',null),tr(4,2,'es','en'),tr(5,1,'fr','en'),tr(6,1,'de','it')];
$r=$c::compile();$docs=array_column($r['templates'],null,'document_id');
$d=$docs[1];$n=array_column($d['top_to_bottom'],null,'id');
check($n['off']['query_dependency']===0&&in_array('jetengine_query_saved_inactive',$n['off']['provider_signals'],true),'inactive query is not active');
check($n['on']['query_dependency']===19,'enabled literal query');
check($n['dynamic']['dependency_unresolved']&&$n['dynamic']['query_dependency']===0,'dynamic query is unresolved');
check($d['dependency_inventory_partial'],'unresolved binding makes inventory partial');
check($n['filter']['filter_target_query_key']==='provider_key','filter provider key preserved');
check(!$n['hidden']['conditional']&&$n['hidden']['visibility_query_references']===[],'inactive visibility rules');
check($n['visible']['conditional']&&$n['visible']['visibility_query_references']===[21],'active visibility');
check(in_array(['kind'=>'elementor_template','id'=>44],$d['typed_dependencies'],true),'typed shortcode dependency');
check($docs[2]['assignment_source_id']===1&&$docs[2]['assignment']==='translation_of_assigned_template','unique language origin');
check($docs[4]['assignment']==='unassigned','malformed source conditions prevent inheritance');
check($docs[5]['assignment']==='unassigned','malformed local conditions prevent inheritance');
check($docs[6]['assignment']==='unassigned','conflicting source language prevents inheritance');
check(!$r['render_changes_enabled']&&!$r['preload_automatic_enabled']&&!$d['route_eligibility_verified'],'evidence is not runtime authority');
$wpdb->translations[]=tr(2,1,'es',null);
$r=$c::compile();$docs=array_column($r['templates'],null,'document_id');
check($docs[2]['assignment']==='unassigned','multiple origins prevent inheritance');
echo "PASS: Theme Builder provider evidence (14 assertions)\n";
