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
 class Editor { public function editor_component_template(){++$GLOBALS['editor_reads'];$template='<input v-model="query.posts_per_page"><input v-model="dynamicQuery.post__in">';for($i=0;$i<40;++$i)$template.='<input v-model="query.control_'.$i.'">';return $template;} public function get_name(){return 'Posts';} }
 class NativeEditor {public function get_types(){return ['posts'=>new Editor];}}
 class Data {public $rows;public $reads=0;public $drift=false;public function get_raw(){++$this->reads;if($this->drift&&$this->reads===2){$rows=$this->rows;$rows[0]['name']='changed';return $rows;}return $this->rows;}}
 class NativeManager {public $editor;public $data;public function component_path($x){return __DIR__.'/nonexistent';}}
 require __DIR__.'/../wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-query-intelligence.php';
 function check($condition,$label){if(!$condition)throw new \RuntimeException($label);echo "PASS $label\n";}
 $GLOBALS['admin']=true;$GLOBALS['editor_reads']=0;$m=new NativeManager;$m->editor=new NativeEditor;$m->data=new Data;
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

 // Exercise the actual adapter registration, not a parallel schema fixture.
 // Capture WordPress bootstrap registrations without running unrelated hooks.
 function add_filter($hook,$callback,$priority=10,$accepted_args=1){$GLOBALS['fixture_hooks'][$hook][]=[$callback,$priority,$accepted_args];return true;}
 function add_action($hook,$callback,$priority=10,$accepted_args=1){return add_filter($hook,$callback,$priority,$accepted_args);}
 function wp_register_ability($name,$args){$GLOBALS['abilities'][$name]=$args;}
 require_once __DIR__.'/../wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-adapter-base.php';
 require_once __DIR__.'/../wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-jetengine-adapter.php';
 $adapter=new MAD4B_SCP_JetEngine_Adapter;
 $adapter->register_abilities();
 $name='jetengine/query-batch-plan';$ability=$GLOBALS['abilities'][$name];
 check(!empty($GLOBALS['fixture_hooks']['wp_abilities_api_init'])&&!empty($GLOBALS['fixture_hooks']['mad4b_scp_register_adapters'])&&in_array($name,$adapter->ability_names()['read'],true)&&!in_array($name,$adapter->ability_names()['admin'],true),'batch read catalog');
 check($ability['meta']['annotations']['readonly']===true&&$ability['meta']['annotations']['destructive']===false&&$ability['meta']['mcp']['surface']==='read'&&!$ability['meta']['public']&&!$ability['meta']['show_in_rest']&&!isset($ability['meta']['mcp']['mad4b_reversible_contract']),'private nonauthorizing registration');
 $schema=$ability['input_schema'];$patches=$schema['properties']['patches'];
 check($schema['additionalProperties']===false&&$patches['minItems']===1&&!isset($patches['maxItems'])&&$patches['items']['additionalProperties']===false&&$patches['items']['required']===['path','value'],'dynamic strict input schema');
 $GLOBALS['admin']=true;
 check(call_user_func($ability['permission_callback'])===true&&call_user_func($ability['execute_callback'],$input)===$public&&$m->data->rows===$before,'registered callback digest only');
 $large=$input;$large['patches']=[];for($i=0;$i<40;++$i)$large['patches'][]=['path'=>['query','control_'.$i],'value'=>$i];
 $m->data->reads=0;$GLOBALS['editor_reads']=0;$largeResult=$c::plan_batch($large,true);
 check(!is_wp_error($largeResult)&&$largeResult['plan']['patch_count']===40&&$largeResult['candidate']['posts']['control_39']===39&&$m->data->rows===$before,'dynamic batch exceeds former cap');
 check($m->data->reads===2&&$GLOBALS['editor_reads']===1,'one schema discovery with final readback');
 $m->data->reads=0;$m->data->drift=true;$drift=$c::plan_batch($large);$m->data->drift=false;
 check(is_wp_error($drift)&&$drift->code==='query_definition_stale','batch readback drift rejected');
 $GLOBALS['admin']=false;
 check(call_user_func($ability['permission_callback'])===false&&call_user_func($ability['execute_callback'],$input)->code==='query_access_denied','registered callback denies nonadmin');

}
