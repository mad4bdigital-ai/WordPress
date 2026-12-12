<?php
define('ABSPATH',__DIR__);define('ICL_SITEPRESS_VERSION','test');
class WP_Term {
 public $term_taxonomy_id=18;public $taxonomy='tour-types';public $slug='new';public $term_id=8;
 static function get_instance($id,$tax){return $id===8&&$tax==='tour-types'?$GLOBALS['term']:null;}
}
$GLOBALS['term']=new WP_Term;
function add_action(...$x){$GLOBALS['hook']=$x;}
function wp_parse_url($x,$component=-1){return parse_url($x,$component);}
function get_option($key,$default=null){return $key==='home'?'https://example.test':($GLOBALS['map']??$default);}
function get_taxonomy($tax){return $tax==='tour-types'?(object)['publicly_queryable'=>true,'rewrite'=>['slug'=>'tour-types']]:null;}
function apply_filters($name,$default,...$args){return $GLOBALS['lang'];}
function get_term_link($term,$tax){return $GLOBALS['url'];}
require __DIR__.'/../modules/compat/destination-url-aliases.php';
function reset_fixture(){ $GLOBALS['lang']='de';$GLOBALS['url']='https://example.test/de/tour-types/new/';$GLOBALS['map']=['de'=>['/de/tour-types/old'=>['taxonomy'=>'tour-types','term_id'=>8,'slug'=>'new']]];$GLOBALS['term']=new WP_Term;}
function check($label,$uri,$lang,$want,$change=null){reset_fixture();if($change)$change();$r=mad4b_taxonomy_archive_alias_target_v1($uri,$lang);if($r!==$want)throw new Exception($label);echo "PASS $label\n";}
$ok='https://example.test/de/tour-types/new/';
check('exact','/de/tour-types/old/','de',$ok);
check('no trailing slash','/de/tour-types/old','de',$ok);
check('wrong locale','/de/tour-types/old/','fr','');
check('wrong path','/de/other/old/','de','');
check('query rejected','/de/tour-types/old/?a=b','de','');
check('fragment rejected','/de/tour-types/old/#x','de','');
check('encoded slash rejected','/de/tour-types%2Fold/','de','');
check('dot segment rejected','/de/tour-types/../old/','de','');
check('external origin rejected','/de/tour-types/old/','de','',fn()=>$GLOBALS['url']='https://evil.test/de/tour-types/new/');
check('cross locale target rejected','/de/tour-types/old/','de','',fn()=>$GLOBALS['url']='https://example.test/fr/tour-types/new/');
check('wrong archive target rejected','/de/tour-types/old/','de','',fn()=>$GLOBALS['url']='https://example.test/de/other/new/');
check('term language drift','/de/tour-types/old/','de','',fn()=>$GLOBALS['lang']='fr');
check('term slug drift','/de/tour-types/old/','de','',fn()=>$GLOBALS['term']->slug='other');
check('target chain rejected','/de/tour-types/old/','de','',fn()=>$GLOBALS['map']['de']['/de/tour-types/new']=['taxonomy'=>'tour-types','term_id'=>8,'slug'=>'other']);
check('missing map','/de/tour-types/old/','de','',fn()=>$GLOBALS['map']=[]);
check('target query rejected','/de/tour-types/old/','de','',fn()=>$GLOBALS['url']='https://example.test/de/tour-types/new/?x=1');
function is_admin(){return $GLOBALS['admin']??false;}
function wp_doing_ajax(){return $GLOBALS['ajax']??false;}
function is_404(){return $GLOBALS['not_found']??true;}
function is_preview(){return $GLOBALS['preview']??false;}
function wp_safe_redirect($url,$code,$by){$GLOBALS['redirect']=[$url,$code,$by];return false;}
function hook_check($label,$method,$uri,$expected,$flags=[]){
 reset_fixture();
 $GLOBALS['redirect']=null;
 foreach(['admin'=>false,'ajax'=>false,'not_found'=>true,'preview'=>false] as $k=>$v)$GLOBALS[$k]=$flags[$k]??$v;
 $_SERVER['REQUEST_METHOD']=$method;$_SERVER['REQUEST_URI']=$uri;
 ($GLOBALS['hook'][1])();
 if($GLOBALS['redirect']!==$expected)throw new Exception($label);
 echo "PASS $label\n";
}
$redirect=[$ok,301,'MAD4B-Taxonomy-Archive-Alias'];
hook_check('GET 404','GET','/de/tour-types/old/',$redirect);
hook_check('HEAD 404','HEAD','/de/tour-types/old/',$redirect);
hook_check('existing route preserved','GET','/de/tour-types/old/',null,['not_found'=>false]);
hook_check('POST preserved','POST','/de/tour-types/old/',null);
hook_check('admin preserved','GET','/de/tour-types/old/',null,['admin'=>true]);
hook_check('AJAX preserved','GET','/de/tour-types/old/',null,['ajax'=>true]);
hook_check('preview preserved','GET','/de/tour-types/old/',null,['preview'=>true]);
