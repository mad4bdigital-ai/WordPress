<?php
// Execute actual native authorization with WordPress API fixtures.
define('ABSPATH', __DIR__);
$GLOBALS['meta']=[7=>['tour_extras_status'=>'1','tour_optional_extras'=>'8, 9'],8=>['tour_mode'=>'activity'],9=>['tour_mode'=>'activity']];
$GLOBALS['posts']=[7=>(object)['post_status'=>'publish','post_password'=>''],8=>(object)['post_status'=>'publish','post_password'=>''],9=>(object)['post_status'=>'publish','post_password'=>'']];
$GLOBALS['langs']=[7=>'en',8=>'en',9=>'fr'];
$GLOBALS['edit']=false;
$GLOBALS['docs']=[];
function get_post_type($id){return isset($GLOBALS['docs'][$id])?'elementor_library':(isset($GLOBALS['posts'][$id])?'tours-and-activities':false);}
function get_post_status($id){return isset($GLOBALS['docs'][$id])?'publish':($GLOBALS['posts'][$id]->post_status??false);}
function absint($v){return abs((int)$v);}
function __($v,$domain){return $v;}
function get_post_meta($id,$key,$single){if($key==='_elementor_data'&&isset($GLOBALS['docs'][$id]))return json_encode($GLOBALS['docs'][$id]);return $GLOBALS['meta'][$id][$key]??'';}
function maybe_unserialize($v){return $v;}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function apply_filters($key,$default,...$args){return ['language_code'=>$GLOBALS['langs'][$args[0]]??'en'];}
function is_user_logged_in(){return $GLOBALS['edit'];}
function current_user_can($cap,$id){return $GLOBALS['edit']&&$cap==='edit_post'&&$id===7;}
function wp_verify_nonce($nonce,$action){return $nonce==='valid'&&$action==='mad4b-extra-preview:7:8';}
function add_action(...$args){}
function add_filter(...$args){}
require __DIR__.'/../../../plugins/mad4b-platform/modules/infra/mad4b-extra-quick-preview-v1.php';
function expect($actual,$expected,$label){if($actual!==$expected){fwrite(STDERR,"FAIL: $label\n");exit(1);}}
function allowed($parent=7,$extra=8,$nonce=''){return MAD4B_Extra_Quick_Preview_V1::authorized($parent,$extra,$nonce);}
expect(allowed(),true,'public authorized CSV child');
expect(allowed(7,9),false,'WPML mismatch');
expect(allowed(7,99),false,'unrelated');
$GLOBALS['meta'][8]['stop_sale']='yes';expect(allowed(),false,'stop sale');
$GLOBALS['meta'][8]['stop_sale']='';$GLOBALS['posts'][8]->post_password='secret';expect(allowed(),false,'protected child');
$GLOBALS['posts'][8]->post_password='';$GLOBALS['posts'][8]->post_status='draft';expect(allowed(),false,'draft child');
$GLOBALS['posts'][8]->post_status='publish';$GLOBALS['posts'][7]->post_status='draft';expect(allowed(),false,'public draft parent denied');
$GLOBALS['edit']=true;expect(allowed(7,8,'invalid'),false,'invalid editor nonce');
expect(allowed(7,8,'valid'),true,'authorized editor nonce');
echo "PASS native quick-preview authorization\n";

function container_node($id,$title,$children=[],$class=''){return ['id'=>$id,'elType'=>'container','settings'=>['_title'=>$title,'_css_classes'=>$class],'elements'=>$children];}
function widget_node($id,$kind,$settings=[]){return ['id'=>$id,'elType'=>'widget','widgetType'=>$kind,'settings'=>$settings,'elements'=>[]];}
function project($data,$transport=false){$m=new ReflectionMethod(MAD4B_Extra_Quick_Preview_V1::class,'project_document');return $m->invoke(null,$data,$transport);}
foreach(['en','ar','fr','de','it','es'] as $lang){
 // Distinct document and element IDs emulate independently reconciled sites.
 $heading=widget_node($lang.'heading','heading',['_css_classes'=>'mad4b-tour-consult-heading']);
 $cta=container_node($lang.'cta','Soft CTA',[$heading],'mad4b-tour-consult-cta');
 $primary=container_node($lang.'main','',[container_node($lang.'intro','About this tour'),$cta,container_node($lang.'later','Tags')]);
 $source=[container_node($lang.'root','Tour Content',[$primary,container_node($lang.'form','Side Inquery Form')])];
 $out=project($source);
 expect(count($out[0]['elements']),1,'side inquiry pruned');
 expect(count($out[0]['elements'][0]['elements']),2,'sections after CTA pruned');
 expect(str_contains($out[0]['settings']['_css_classes'],'mad4b-preview-content-root'),true,'root role');
 expect(str_contains($out[0]['elements'][0]['settings']['_css_classes'],'mad4b-preview-primary-content'),true,'primary role');
 expect($out[0]['elements'][0]['elements'][1],$cta,'authored CTA preserved');
 expect($source[0]['settings']['_css_classes'],'','source data unchanged');
 $ref=1000+strlen($lang)+ord($lang[0])*10+ord($lang[1]);$GLOBALS['docs'][$ref]=$source;
 $shell=[container_node('crumb','Breadcrumb'),container_node('content','Localized Wrapper',[widget_node('native','template',['template_id'=>$ref])]),container_node('footer','Newsletter')];
 expect(project($shell),array_slice($shell,0,2),'resolve actual native template reference');
 $ambiguous=$source;$ambiguous[0]['elements'][0]['elements'][]=$cta;
 expect(project($ambiguous),$ambiguous,'ambiguous role must not remove content');
}
$button=widget_node('local-button','button',['text'=>'Original','__dynamic__'=>['link'=>'popup'],'link'=>['url'=>'#popup']]);
$transport=[container_node('local-root','Transportation Content',[container_node('local-main','',[container_node('intro','Highlights'),container_node('tags','Tags'),container_node('mobile','Button mobile',[$button])]),container_node('form','Side Inquery Form')])];
$out=project($transport,true);
expect(count($out[0]['elements']),1,'transport side inquiry pruned');
$native=$out[0]['elements'][0]['elements'][1];
expect($native['id'],'local-button','preserve native button identity');
expect($native['settings']['link']['url'],'#','no old popup action');
expect(isset($native['settings']['__dynamic__']),false,'remove dynamic popup binding');
expect($native['settings']['_css_classes'],'mad4b-transport-preview-inline-cta','native button role');
$bad=$transport;$bad[0]['elements'][0]['elements'][2]['elements'][]=$button;
expect(project($bad,true),$bad,'ambiguous transport button must not alter rendering');
$unrelated=[container_node('other','Unrelated',[container_node('cta','Soft CTA')])];
expect(project($unrelated),$unrelated,'do not prune unrelated documents');
echo "PASS role-based projection and independent localized template references\n";
