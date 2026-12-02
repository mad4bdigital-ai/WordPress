<?php
/** Run in two separate requests so the native manager reloads its definitions. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(home_url()!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
$seed=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$manager=jet_engine()->relations;
if(($argv[2]??'')==='define'){
 $id=$manager->data->update_item_in_db(['slug'=>'','status'=>'relation','labels'=>[],'args'=>[
  'name'=>'Fixture page to posts','parent_object'=>'posts::page','child_object'=>'posts::post',
  'type'=>'one_to_many','is_legacy'=>false,'parent_rel'=>null,'db_table'=>true,'meta_fields'=>[]
 ],'meta_fields'=>[]]);
 if(!$id)throw new RuntimeException('relation definition failed');
 echo wp_json_encode(['relation'=>(int)$id]).PHP_EOL;exit;
}
$definition=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
$rel=$manager->get_active_relations($definition['relation']);
if(!$rel)throw new RuntimeException('native relation not active');
$m=\Jet_Engine\Query_Builder\Manager::instance();
$qid=$m->data->update_item_in_db(['slug'=>null,'status'=>'query','labels'=>['name'=>'Fixture related posts'],'args'=>[
 'query_type'=>'relations-query','cache_query'=>false,'__dynamic_relations-query'=>[],
 'relations-query'=>['rel_id'=>$definition['relation'],'rel_object'=>'child_object','rel_object_from'=>'current_object','max_items'=>5,'orderby'=>'ID','order'=>'ASC']
 ],'meta_fields'=>[]]);
if(!$qid)throw new RuntimeException('relation query failed');
$docs=\Elementor\Plugin::$instance->documents;$pages=[];
foreach(['related','unrelated'] as $kind){
 $doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Fixture '.$kind,'post_name'=>'p1-'.$kind]);
 if(is_wp_error($doc))throw new RuntimeException('relation page creation failed');
 $pid=$doc->get_main_id();$pages[$kind]=$pid;
 if($kind==='related')foreach(array_slice($seed['posts'],0,2) as $post)if(!$rel->update($pid,$post))throw new RuntimeException('relation write failed');
 $doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'dd11111','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'dd11112','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$seed['listing'],'custom_query'=>'yes','custom_query_id'=>(string)$qid,'posts_num'=>5,'columns'=>1],'elements'=>[]]
 ]]]]);
}
$children=array_map('intval',$rel->get_children($pages['related'],'ids'));sort($children);
if($children!==array_slice($seed['posts'],0,2)||$rel->get_children($pages['unrelated'],'ids'))throw new RuntimeException('relation readback failed');
echo wp_json_encode(['relation'=>$definition['relation'],'query'=>(int)$qid,'pages'=>$pages,'children'=>$children]).PHP_EOL;
