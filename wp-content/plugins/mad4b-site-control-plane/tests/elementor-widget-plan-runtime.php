<?php
if ( ! defined( 'ABSPATH' ) ) exit(1);
function ewp_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$adapter_class=$adapter_class??'MAD4B_SCP_Elementor_Adapter';
$a=new $adapter_class();
$layer_changes_method=new ReflectionMethod($a,'layer_sensitive_changes');$layer_changes_method->setAccessible(true);
$layer_before=[['id'=>'outer','elType'=>'container','settings'=>['z_index'=>'10','background_color'=>'#fff'],'elements'=>[
 ['id'=>'sticky','elType'=>'container','settings'=>['position'=>'sticky','z_index'=>'20','sticky'=>'top'],'elements'=>[]]
]]];
$layer_after=$layer_before;$layer_after[0]['elements'][0]['settings']['z_index']='99999';
$detected=$layer_changes_method->invoke($a,$layer_before,$layer_after);
ewp_check(!empty($detected),'page-layer detector catches changed z-index even when high values are intentional');
$ordinary_after=$layer_before;$ordinary_after[0]['settings']['background_color']='#000';
ewp_check($layer_changes_method->invoke($a,$layer_before,$ordinary_after)===[],'ordinary color edits do not require page-layer baseline');
$moved_after=$layer_before;$moved_after[0]['elements']=[];$moved_after[]=['id'=>'another-parent','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'sticky','elType'=>'container','settings'=>['position'=>'sticky','z_index'=>'20','sticky'=>'top'],'elements'=>[]]
]];
ewp_check(!empty($layer_changes_method->invoke($a,$layer_before,$moved_after)),'moving sticky layer between page containers changes its context lineage');
$added_after=$layer_before;$added_after[0]['elements'][]=['id'=>'floating','elType'=>'widget','widgetType'=>'heading','settings'=>['z_index'=>'2147480000']];
ewp_check(!empty($layer_changes_method->invoke($a,$layer_before,$added_after)),'new positioned or high-priority layer is detected before insertion');
$preflight_method=new ReflectionMethod($a,'layer_stack_write_preflight');$preflight_method->setAccessible(true);
$missing_context=$preflight_method->invoke($a,123,[],$layer_before,$layer_after);
ewp_check(is_wp_error($missing_context)&&$missing_context->get_error_code()==='mad4b_elementor_layer_context_required','layer-sensitive write fails closed without whole-page context');
$not_required=$preflight_method->invoke($a,123,[],$layer_before,$ordinary_after);
ewp_check(is_array($not_required)&&empty($not_required['required']),'ordinary styling change remains outside layer gate');
$forced=$preflight_method->invoke($a,123,[],$layer_before,$ordinary_after,true);
ewp_check(is_wp_error($forced)&&$forced->get_error_code()==='mad4b_elementor_layer_context_required','structural mutations require full-page baseline even without explicit z-index settings');

$j=jet_engine();
$posts=get_posts(array('post_type'=>$j->listings->post_type->slug(),'post_status'=>array('publish','draft','pending','private','future'),'posts_per_page'=>-1,'suppress_filters'=>true));
$tested=array();$responsive=false;$dynamic=false;$allowed=false;$denied=false;$nested=false;$last=null;
$widgets=\Elementor\Plugin::$instance->widgets_manager->get_widget_types();
foreach($posts as $p){
    $doc=$a->get_document(array('post_id'=>$p->ID));if(is_wp_error($doc))continue;
    $walk=function($nodes,$depth=0)use(&$walk,&$tested,&$responsive,&$dynamic,&$allowed,&$denied,&$nested,&$last,$a,$doc,$p,$widgets){
        foreach($nodes as $node){
            $type=$node['widgetType']??'';$w=$widgets[$type]??null;
            if($w){
                $keys=$w->get_controls();$stored=$node['settings']??array();
                foreach($stored as $key=>$value){
                    if(!is_string($key)||(!is_scalar($value)&&!is_array($value))||!isset($keys[$key])||preg_match('/password|secret|token|credential|api.key|private.key|nonce|authorization/i',$key))continue;
                    $is_responsive=!empty($keys[$key]['responsive']);$is_dynamic=isset($stored['__dynamic__'][$key]);$is_allowed=($type==='jet-listing-grid'&&in_array($key,array('custom_post_types','posts_query'),true))||($type==='jet-smart-filters-sorting'&&$key==='query_id');
                    if(isset($tested[$type])&&!($is_responsive&&!$responsive)&&!($is_dynamic&&!$dynamic)&&!($is_allowed&&!$allowed))continue;
                    $i=array('post_id'=>$p->ID,'widget_id'=>$node['id'],'expected_sha256'=>$doc['sha256'],'settings'=>array($key=>$value));
                    $plan=$a->plan_widget_settings($i);
                    if(is_wp_error($plan)||$plan['changed']||$plan['write_qualified'])continue;
                    if(is_array($value)){$i['settings']=array();$i['remove_settings']=array($key);}else $i['settings'][$key]=is_bool($value)?!$value:((string)$value==='fixture_preview'?'fixture_other':'fixture_preview');
                    $plan=$a->plan_widget_settings($i);
                    if(is_wp_error($plan)||!$plan['changed']||$plan['native_execution_performed'])continue;
                    $after=$a->get_document(array('post_id'=>$p->ID));
                    if($after['sha256']!==$doc['sha256'])throw new RuntimeException('unexpected write');
                    $tested[$type]=true;$responsive=$responsive||$is_responsive;$dynamic=$dynamic||$is_dynamic;$allowed=$allowed||$plan['bounded_policy_allows'];$denied=$denied||!$plan['bounded_policy_allows'];$nested=$nested||$depth>0;$last=$i;
                }
            }
            if(!empty($node['elements'])&&is_array($node['elements']))$walk($node['elements'],$depth+1);
        }
    };
    $walk($doc['elements']);
}
ewp_check(count($tested)>0,'registered controls planned across '.count($tested).' widget types');
ewp_check($nested,'nested widget plans');
ewp_check($responsive,'responsive control detected');
ewp_check($dynamic,'existing dynamic binding detected');
ewp_check($denied,'unqualified plan does not grant write permission');
if($allowed)echo "PASS existing bounded policy identified\n";else echo "NO_STORED_SCALAR_BOUNDED_SAMPLE\n";
$i=$last;$i['expected_sha256']=str_repeat('0',64);ewp_check(is_wp_error($a->plan_widget_settings($i)),'stale document rejected');
$i=$last;$i['settings']=array('fixture_unregistered_control'=>'x');ewp_check(is_wp_error($a->plan_widget_settings($i)),'unregistered control rejected');
$i=$last;$i['settings']=array('__dynamic__'=>'x');ewp_check(is_wp_error($a->plan_widget_settings($i)),'direct dynamic map edit rejected');
$i=$last;$i['widget_id']='fixture_missing';ewp_check(is_wp_error($a->plan_widget_settings($i)),'missing widget rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{ewp_check(is_wp_error($a->plan_widget_settings($last)),'unauthorized preview rejected');}finally{wp_set_current_user($uid);}
echo 'TESTED_TYPES='.implode(',',array_keys($tested)).PHP_EOL;
$dynamic_cases=array();$tag_plan=null;$tag_input=null;
foreach($posts as $post){
    $doc=$a->get_document(array('post_id'=>$post->ID));if(is_wp_error($doc))continue;
    $walk_tags=function($nodes)use(&$walk_tags,$doc,$post,$a,&$tag_plan,&$tag_input,&$dynamic_cases){
        foreach($nodes as $node){
            foreach((array)($node['settings']['__dynamic__']??array()) as $key=>$tag){
                if(!is_string($key)||!is_string($tag))continue;
                $i=array('source_post_id'=>$post->ID,'target_post_id'=>$post->ID,'source_element_id'=>$node['id'],'target_element_id'=>$node['id'],'source_setting'=>$key,'target_setting'=>$key,'expected_source_sha256'=>$doc['sha256'],'expected_target_sha256'=>$doc['sha256']);
                $plan=$a->plan_dynamic_tag($i);
                if(is_wp_error($plan)){$err=$plan->get_error_code();$dynamic_cases[$err]=($dynamic_cases[$err]??0)+1;continue;}
                if($plan['changed']||$plan['write_qualified']||$plan['native_execution_performed'])throw new RuntimeException('dynamic no-op plan invalid');
                $tag_input=$i;$tag_plan=$plan;return;
            }
            if(!empty($node['elements']))$walk_tags($node['elements']);
            if($tag_plan)return;
        }
    };
    $walk_tags($doc['elements']);if($tag_plan)break;
}
echo 'TAG_PLAN_ERRORS='.wp_json_encode($dynamic_cases).PHP_EOL;
ewp_check(is_array($tag_plan),'exact canonical native dynamic tag plan');
$i=$tag_input;$i['expected_source_sha256']=str_repeat('0',64);ewp_check(is_wp_error($a->plan_dynamic_tag($i)),'dynamic source stale rejected');
$i=$tag_input;$i['target_setting']='fixture_unregistered_control';ewp_check(is_wp_error($a->plan_dynamic_tag($i)),'unregistered dynamic target rejected');
$after=$a->get_document(array('post_id'=>$tag_input['target_post_id']));ewp_check($after['sha256']===$tag_input['expected_target_sha256'],'dynamic plan leaves document unchanged');

$changed_tag=false;
foreach($posts as $post){
    $doc=$a->get_document(array('post_id'=>$post->ID));if(is_wp_error($doc))continue;
    $walk_target=function($nodes)use(&$walk_target,$doc,$post,$a,$tag_input,$tag_plan,&$changed_tag,$widgets){
        foreach($nodes as $node){
            $w=$widgets[$node['widgetType']??'']??null;
            if($w&&is_array($node['settings']??null)){
                $key=$tag_input['source_setting'];$control=$w->get_controls($key);
                if(is_array($control)&&!empty($control['dynamic']['active'])){
                    $i=array_replace($tag_input,array('target_post_id'=>$post->ID,'target_element_id'=>$node['id'],'target_setting'=>$key,'expected_target_sha256'=>$doc['sha256']));
                    $p=$a->plan_dynamic_tag($i);
                    if(!is_wp_error($p)&&$p['changed']){
                        $after=$a->get_document(array('post_id'=>$post->ID));
                        if($p['write_qualified']||$after['sha256']!==$doc['sha256']||$p['binding_sha256']!==$tag_plan['binding_sha256'])throw new RuntimeException('changed tag plan invalid');
                        $changed_tag=true;return;
                    }
                }
            }
            if(!empty($node['elements']))$walk_target($node['elements']);
            if($changed_tag)return;
        }
    };
    $walk_target($doc['elements']);if($changed_tag)break;
}
ewp_check($changed_tag,'changed dynamic source-copy plan preserves stored target');
