<?php
/**
 * Plugin Name: MAD4B Geographic Line Editor
 * Description: Native line geographic reference discovery and draft composition preview.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Geographic_Line_Editor_V1 {
 const ROUTE='geographic-line-editor';
 const REGISTRY=MAD4B_Geographic_Route_Registry_V1::class;
 public static function permitted(int $id):bool {
  return class_exists(self::REGISTRY,false)&&$id>0&&isset(self::REGISTRY::LINES[get_post_type($id)])&&in_array(get_post_status($id),['publish','draft','pending'],true)&&current_user_can('edit_post',$id);
 }
 public static function kinds(int $id):array {
  return self::REGISTRY::LINES[get_post_type($id)][0]==='rail'?['station']:array_keys(self::REGISTRY::POINTS);
 }
 private static function scope_match(array $p,int $scope):bool {
  if(!$scope)return true;
  foreach($p['destination_term_ids'] as $term){if($term===$scope||in_array($scope,array_map('intval',get_ancestors($term,'destinations','taxonomy')),true))return true;}
  return false;
 }
 private static function summary(array $p):array {
  return array_intersect_key($p,array_flip(['kind','id','canonical_id','identity','name','destination_term_ids','coordinate_status']));
 }
 public static function search(int $id,string $kind,string $query,int $page=1,int $scope=0):array|WP_Error {
  if(!self::permitted($id))return new WP_Error('geographic_line_editor_forbidden','Line edit permission required',['status'=>403]);
  if(!in_array($kind,self::kinds($id),true)||strlen($query)>240||$page<1||$page>100||$scope<0)return new WP_Error('geographic_search_invalid','Invalid search',['status'=>400]);
  if($scope){$p=self::REGISTRY::point(['kind'=>'destination','id'=>$scope]);if(is_wp_error($p))return $p;$scope=$p['canonical_id'];}
  $query=trim($query);$type=self::REGISTRY::POINTS[$kind][0];$size=20;
  if($kind==='destination'){
   $args=['taxonomy'=>$type,'hide_empty'=>false,'search'=>$query,'orderby'=>'name','order'=>'ASC','number'=>$size+1,'offset'=>($page-1)*$size];
   $rows=get_terms($args);if(is_wp_error($rows))return $rows;$ids=array_map(static fn($t)=>(int)$t->term_id,$rows);$more=count($ids)>$size;
  }else{
   $q=new WP_Query(['post_type'=>$type,'post_status'=>'publish','s'=>$query,'fields'=>'ids','posts_per_page'=>$size,'paged'=>$page,'orderby'=>['title'=>'ASC','ID'=>'ASC'],'suppress_filters'=>false,'ignore_sticky_posts'=>true]);$ids=$q->posts;$more=$page<(int)$q->max_num_pages;
  }
  $items=[];$seen=[];
  foreach(array_slice($ids,0,$size) as $pid){$p=self::REGISTRY::point(['kind'=>$kind,'id'=>(int)$pid]);if(is_wp_error($p)||!self::scope_match($p,$scope)||isset($seen[$p['identity']]))continue;$seen[$p['identity']]=true;$items[]=self::summary($p);}
  return ['items'=>$items,'page'=>$page,'next_page'=>$more&&$page<100?$page+1:null,'scope_canonical_id'=>$scope?:null,'scope_applied_after_native_page'=>true,'write_performed'=>false];
 }
 public static function preview(int $id,$rows):array|WP_Error {
  if(!self::permitted($id))return new WP_Error('geographic_line_editor_forbidden','Line edit permission required',['status'=>403]);
  $mode=self::REGISTRY::LINES[get_post_type($id)][0];$points=self::REGISTRY::typed_points($rows,$mode);if(is_wp_error($points))return $points;
  $missing=0;foreach($points as $p)if($p['coordinates']===null)$missing++;
  return ['points'=>array_map([self::class,'summary'],$points),'point_count'=>count($points),'coordinates_missing'=>$missing,'coordinate_complete'=>$missing===0,'distance_calculated'=>false,'legacy_compatibility_checked'=>true,'legacy_compatibility_error'=>($compat=self::REGISTRY::authoring_preview($id,$rows)) instanceof WP_Error?$compat->get_error_code():null,'write_performed'=>false,'commercial_ready'=>false];
 }
 /** Reuse the native JetEngine schema contract; never save an unregistered field. */
 public static function schema_ready(int $id):bool {
  $file=WP_PLUGIN_DIR.'/mad4b-pricing-registry/tools/geographic-line-schema-preflight.php';
  if(!class_exists('MAD4B_Geographic_Line_Schema_Preflight_V1',false)&&is_readable($file))require_once $file;
  if(!class_exists('MAD4B_Geographic_Line_Schema_Preflight_V1',false))return false;
  $result=MAD4B_Geographic_Line_Schema_Preflight_V1::discover();if(is_wp_error($result))return false;
  foreach($result['schemas'] as $schema)if($schema['post_type']===get_post_type($id)&&$schema['state']==='already_present')return true;
  return false;
 }
 private static function revision(int $id):string {
  [, $prefix]=self::REGISTRY::LINES[get_post_type($id)];$values=[];
  foreach([self::REGISTRY::POINTS_FIELD,$prefix.'from_station',$prefix.'to_station',$prefix.'stops'] as $key)$values[$key]=get_post_meta($id,$key,false);
  return hash('sha256',serialize([$id,get_post_status($id),self::REGISTRY::canonical_line_id($id),$values]));
 }
 private static function save_state(int $id):array {
  $reason='';
  if(get_post_status($id)!=='draft')$reason='geographic_line_draft_required';
  elseif(self::REGISTRY::canonical_line_id($id)!==$id)$reason='geographic_edit_canonical_line_required';
  elseif(!self::schema_ready($id))$reason='geographic_line_schema_not_ready';
  elseif(count(get_post_meta($id,self::REGISTRY::POINTS_FIELD,false))>1)$reason='geographic_line_duplicate_meta';
  return ['writable'=>$reason==='','save_blocker'=>$reason?:null,'expected_hash'=>self::revision($id)];
 }
 public static function save(int $id,$rows,string $expected):array|WP_Error {
  if(!self::permitted($id))return new WP_Error('geographic_line_editor_forbidden','Line edit permission required',['status'=>403]);
  $state=self::save_state($id);if(!$state['writable'])return new WP_Error($state['save_blocker']);
  if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!hash_equals($state['expected_hash'],$expected))return new WP_Error('geographic_line_stale_editor');
  $proposed=self::REGISTRY::authoring_preview($id,$rows);if(is_wp_error($proposed))return $proposed;
  $values=array_map(static fn($p)=>['kind'=>$p['kind'],'ref_id'=>(string)$p['canonical_id']],$proposed['points']);
  $field=self::REGISTRY::POINTS_FIELD;$lock='mad4b_geographic_line_save_'.$id;$token=wp_generate_uuid4();
  if(!add_option($lock,$token,'',false))return new WP_Error('geographic_line_save_in_progress');
  try{
   $state=self::save_state($id);if(!$state['writable'])return new WP_Error($state['save_blocker']);
   if(!hash_equals($state['expected_hash'],$expected))return new WP_Error('geographic_line_stale_editor');
   $proposed=self::REGISTRY::authoring_preview($id,$values);if(is_wp_error($proposed))return $proposed;
   $prior=get_post_meta($id,$field,false);$changed=$prior!==[$values];
   if($changed){
    $ok=$prior?update_post_meta($id,$field,$values,$prior[0]):add_post_meta($id,$field,$values,true);
    if(!$ok)return new WP_Error('geographic_line_save_conflict');
   }
   $read=self::REGISTRY::authoring_line($id);
   if(get_post_meta($id,$field,false)!==[$values]||is_wp_error($read)||get_post_status($id)!=='draft'||array_column($read['points'],'identity')!==array_column($proposed['points'],'identity'))return new WP_Error('geographic_line_save_readback_failed');
   $result=self::snapshot($id);if(is_wp_error($result))return $result;
   $result['saved']=true;$result['write_performed']=$changed;$result['commercial_ready']=false;return $result;
  }finally{if(get_option($lock)===$token)delete_option($lock);}
 }
 public static function snapshot(int $id,int $page=1):array|WP_Error {
  if(!self::permitted($id))return new WP_Error('geographic_line_editor_forbidden','Line edit permission required',['status'=>403]);
  if($page<1||$page>100)return new WP_Error('geographic_search_invalid');
  $type=get_post_type($id);[$mode,$prefix,$field]=self::REGISTRY::LINES[$type];$line=self::REGISTRY::authoring_line($id);$points=[];$state=get_post_status($id)==='publish'?'saved_line_resolved':'draft_line_resolved_for_editor';$canonical=$id;
  if(is_wp_error($line)){$state=$line->get_error_code();}else{$canonical=$line['canonical_line_id'];foreach($line['points'] as $p)$points[]=self::summary($p);}
  $refs=array_values(array_unique([$id,$canonical]));$relationQuery=['relation'=>'OR',['key'=>$field,'value'=>$refs,'compare'=>'IN']];
  foreach($refs as $ref){foreach(['"'.$ref.'"','i:'.$ref.';'] as $needle)$relationQuery[]=['key'=>self::REGISTRY::LINKS_FIELD,'value'=>$needle,'compare'=>'LIKE'];}
  $q=new WP_Query(['post_type'=>'transportations','post_status'=>['publish','draft','pending'],'fields'=>'ids','posts_per_page'=>20,'paged'=>$page,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>false,'meta_query'=>$relationQuery]);
  $links=[];foreach($q->posts as $pid){$pid=(int)$pid;if(!current_user_can('edit_post',$pid)&&!current_user_can('read_post',$pid))continue;$actual=self::REGISTRY::line_references($pid);if(is_wp_error($actual)||!in_array($canonical,array_map([self::REGISTRY,'canonical_line_id'],$actual),true))continue;$links[]=['id'=>$pid,'name'=>get_the_title($pid),'status'=>get_post_status($pid)];}
  return ['line_id'=>$id,'canonical_line_id'=>$canonical,'mode'=>$mode,'kinds'=>self::kinds($id),'saved_state'=>$state,'points'=>$points,'linked_services'=>$links,'linked_services_next_page'=>$page<(int)$q->max_num_pages&&$page<100?$page+1:null,'relation_field'=>$field,'write_performed'=>false]+self::save_state($id);
 }
 public static function rest():void {
  register_rest_route('mad4b-pricing/v1','/'.self::ROUTE,[
   'methods'=>'POST','permission_callback'=>static fn($r)=>self::permitted(absint($r->get_param('line_id'))),
   'args'=>['line_id'=>['required'=>true,'type'=>'integer','minimum'=>1],'action'=>['required'=>true,'type'=>'string','enum'=>['search','preview','snapshot','save']],'kind'=>['type'=>'string'],'query'=>['type'=>'string','maxLength'=>120],'page'=>['type'=>'integer','minimum'=>1,'maximum'=>100],'scope'=>['type'=>'integer','minimum'=>0],'expected_hash'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],'points'=>['type'=>'array','maxItems'=>100,'items'=>['type'=>'object','properties'=>['kind'=>['type'=>'string'],'ref_id'=>['type'=>'integer','minimum'=>1]],'required'=>['kind','ref_id']]]],
   'callback'=>static function($r){$id=(int)$r->get_param('line_id');$page=(int)($r->get_param('page')??1);return match($r->get_param('action')){'search'=>self::search($id,(string)$r->get_param('kind'),(string)$r->get_param('query'),$page,(int)$r->get_param('scope')),'preview'=>self::preview($id,$r->get_param('points')),'snapshot'=>self::snapshot($id,$page),'save'=>self::save($id,$r->get_param('points'),(string)$r->get_param('expected_hash'))};}
  ]);
 }
 public static function register(string $type,$post):void {
  if(!self::permitted((int)$post->ID))return;
  add_meta_box('mad4b-geographic-line-editor','Geographic Line — Native Point Composer',[self::class,'render'],$type,'normal','default');
 }
 public static function render($post):void {
  $id=(int)$post->ID;if(!self::permitted($id))return;
  $asset=__DIR__.'/assets/mad4b-geographic-line-editor-v1.js';if(!is_readable($asset)){echo '<p>Geographic composer asset unavailable.</p>';return;}
  wp_enqueue_script('mad4b-geographic-line-editor',plugins_url('assets/mad4b-geographic-line-editor-v1.js',__FILE__),[],(string)filemtime($asset),true);
  $cfg=['line_id'=>$id,'endpoint'=>rest_url('mad4b-pricing/v1/'.self::ROUTE),'nonce'=>wp_create_nonce('wp_rest'),'kinds'=>self::kinds($id)];
  echo '<div data-mad4b-geographic-line="'.esc_attr(wp_json_encode($cfg)).'"><p>Compose geographic points. Explicit save is available for canonical Draft Lines with the native schema installed.</p></div>';
 }
}
add_action('rest_api_init',[MAD4B_Geographic_Line_Editor_V1::class,'rest']);
add_action('add_meta_boxes',[MAD4B_Geographic_Line_Editor_V1::class,'register'],20,2);
