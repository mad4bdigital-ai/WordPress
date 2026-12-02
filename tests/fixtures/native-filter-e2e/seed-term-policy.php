<?php
/** Run once per isolated fixture; creates only synthetic records. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local'||is_file(ABSPATH.'term-policy-ids.json'))exit(2);
wp_set_current_user(1);
global $sitepress;if(is_object($sitepress))$sitepress->switch_lang('en');
if(!taxonomy_exists('destinations'))throw new RuntimeException('fixture taxonomy missing');
$upload=wp_get_upload_dir();$name='fixture-native-term-policy.png';
if(file_put_contents($upload['basedir'].'/'.$name,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ZPZkAAAAASUVORK5CYII='))===false)throw new RuntimeException('image');
$terms=[];
foreach(['country','a','b','disabled','unfeatured','noimage','inactive-country','inactive-child'] as $label){
 $parent=in_array($label,['country','inactive-country'],true)?0:($label==='inactive-child'?$terms['inactive-country']:$terms['country']);
 $t=wp_insert_term('Native policy fixture '.$label,'destinations',['parent'=>$parent]);
 if(is_wp_error($t))throw new RuntimeException($t->get_error_message());
 $id=$terms[$label]=(int)$t['term_id'];
 foreach(['destination_public_status'=>in_array($label,['disabled','inactive-country'],true)?'0':'1','is_featured'=>$label==='unfeatured'?'0':'1','destination_type'=>$parent?'city':'country'] as $k=>$v)update_term_meta($id,$k,$v);
 if($label!=='noimage')update_term_meta($id,'featured_image',$upload['baseurl'].'/'.$name);
}
$m=\Jet_Engine\Query_Builder\Manager::instance();
$qid=$m->data->update_item_in_db(['slug'=>null,'status'=>'query','labels'=>['name'=>'Native term policy fixture'],'args'=>[
 'query_type'=>'terms','query_id'=>'mad4b-home-authorized-states-cities','cache_query'=>false,'__dynamic_terms'=>[],
 'terms'=>['taxonomy'=>['destinations'],'include'=>implode(',',array_values($terms)),'hide_empty'=>false,'fields'=>'all','orderby'=>'include','order'=>'ASC']
],'meta_fields'=>[]]);
if(!$qid)throw new RuntimeException('query creation failed');
$docs=\Elementor\Plugin::$instance->documents;
$listing=$docs->create(jet_engine()->listings->get_id(),['post_type'=>jet_engine()->listings->post_type->slug(),'post_status'=>'publish','post_title'=>'Native term policy listing']);
if(is_wp_error($listing))throw new RuntimeException('listing creation');
$lid=$listing->get_main_id();
$listing->save(['settings'=>['listing_source'=>'terms','listing_tax'=>'destinations'],'elements'=>[['id'=>'dd11111','elType'=>'container','settings'=>[],'elements'=>[['id'=>'dd11112','elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>['dynamic_field_source'=>'object','dynamic_field_post_object'=>'name'],'elements'=>[]]]]]]);
update_post_meta($lid,'_listing_type','elementor');update_post_meta($lid,'_entry_type','listing');update_post_meta($lid,'_listing_data',['source'=>'terms','tax'=>'destinations']);
$doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Native Term Policy','post_name'=>'p1-native-term-policy']);
if(is_wp_error($doc))throw new RuntimeException('page creation');
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'dd11113','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'dd11114','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$lid,'custom_query'=>'yes','custom_query_id'=>(string)$qid,'posts_num'=>10,'columns'=>2],'elements'=>[]]
]]]]);
$manifest=['terms'=>$terms,'query'=>(int)$qid,'listing'=>$lid,'page'=>$doc->get_main_id(),'url'=>get_permalink($doc->get_main_id())];
if(file_put_contents(ABSPATH.'term-policy-ids.json',wp_json_encode($manifest))===false)throw new RuntimeException('manifest');
echo wp_json_encode($manifest).PHP_EOL;
