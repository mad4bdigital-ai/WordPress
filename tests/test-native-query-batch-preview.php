<?php
// Hermetic native-editor fixture; no WordPress connection or writes.
namespace Jet_Engine\Query_Builder {
 class Manager { public static $instance; public static function instance(){return self::$instance;} }
}
namespace {
 define('ABSPATH', __DIR__);
 class WP_Error { public $code; public function __construct($code,$message=''){ $this->code=$code; } }
 function is_wp_error($x){return $x instanceof WP_Error;}
 function current_user_can($x){return $GLOBALS['admin'] && $x==='manage_options';}
 function is_serialized($x){return is_string($x) && str_starts_with($x,'a:');}
 class Editor { public function editor_component_template(){return '<input v-model="query.posts_per_page"><input v-model="dynamicQuery.post__in">';} public function get_name(){return 'Posts';} }
 class NativeEditor {public function get_types(){return ['posts'=>new Editor];}}
 class Data {public $rows; public function get_raw(){return $this->rows;}}
 class NativeManager {public $editor;public $data;public function component_path($x){return __DIR__.'/nonexistent';}}
 require __DIR__.'/../wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-query-intelligence.php';
 function check($condition,$label){if(!$condition)throw new \RuntimeException($label);echo "PASS $label\n";}
 $GLOBALS['admin']=true;$m=new NativeManager;$m->editor=new NativeEditor;$m->data=new Data;
 $args=['query_type'=>'posts','posts'=>['post_type'=>['properties']],'__dynamic_posts'=>['post__in'=>'old'],'cache_expires'=>0];
 $m->data->rows=[['id'=>303,'args'=>serialize($args)]];\Jet_Engine\Query_Builder\Manager::$instance=$m;
 $c='MAD4B_SCP_Query_Intelligence';$shape=$c::read(['query_id'=>'303']);$schema=$c::discover();
 $input=['query_id'=>'303','expected_sha256'=>$shape['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'patches'=>[['path'=>['query','posts_per_page'],'value'=>'-1'],['path'=>['dynamicQuery','post__in'],'value'=>'%tour_rate_accommodation_ids%']]];
 $before=$m->data->rows;$r=$c::plan_batch($input,true);
 check(!is_wp_error($r)&&$r['candidate']['posts']['posts_per_page']==='-1'&&$r['candidate']['__dynamic_posts']['post__in']==='%tour_rate_accommodation_ids%','two control candidate');
 check($r['candidate']['cache_expires']===0&&$r['candidate']['posts']['post_type']===['properties'],'local policy preserved');
 check($m->data->rows===$before&&!$r['plan']['write_qualified'],'no mutation or authority');
 $public=$c::plan_batch($input);check(!isset($public['candidate'])&&!isset($public['row'])&&$public['patch_count']===2,'public digest only');
 $bad=$input;$bad['patches'][]=$bad['patches'][0];check($c::plan_batch($bad)->code==='query_batch_overlapping_path','duplicate rejected');
 $bad=$input;$bad['patches'][1]['path']=['dynamicQuery','unregistered'];check($c::plan_batch($bad)->code==='query_control_unobserved','unregistered rejected');
 $bad=$input;$bad['expected_sha256']=str_repeat('0',64);check($c::plan_batch($bad)->code==='query_definition_stale','stale definition rejected');
 $bad=$input;$bad['schema_sha256']=str_repeat('0',64);check($c::plan_batch($bad)->code==='query_schema_stale','stale schema rejected');
 $bad=$input;$bad['patches'][0]['value']=['a'];check($c::plan_batch($bad)->code==='query_complex_value_unqualified','complex value rejected');
 $GLOBALS['admin']=false;check($c::plan_batch($input)->code==='query_access_denied','permission preserved');
}
