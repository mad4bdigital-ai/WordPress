<?php
namespace Elementor { class Plugin {public static $instance;} }
namespace Elementor\Core\DynamicTags {class Manager {const MODE_REMOVE='remove';}}
namespace {
define('ABSPATH',__DIR__);
class MAD4B_SCP_Adapter_Base {}
function get_post($id){return (object)['ID'=>$id,'post_content'=>'old'];}
function get_post_meta($id,$key,$single){return $key==='_elementor_edit_mode'?'builder':$GLOBALS['tree'];}
function get_option($key,$default=null){return $default;}
function has_filter($key){return $key==='wpml_default_language';}
function apply_filters($key,$value,...$args){
 if($key==='wpml_default_language')return 'en';
 if($key==='wpml_current_language')return $GLOBALS['active'];
 if($key==='wpml_post_language_details')return ['language_code'=>'fr'];
 return $value;
}
class FakeTags {public $mode='normal';function get_parsing_mode(){return $this->mode;}function set_parsing_mode($v){$this->mode=$v;}}
class FakeDB {
 function get_plain_text($id){
  if($GLOBALS['tags']->mode!=='remove')throw new \RuntimeException('wrong mode');
  if($GLOBALS['scenario']==='throw')throw new \RuntimeException('render failed');
  if($GLOBALS['scenario']==='drift')$GLOBALS['tree']='[]';
  if($GLOBALS['scenario']==='locale_drift')$GLOBALS['active']='en';
  if($GLOBALS['scenario']==='empty')return '';
  return '<p>Bonjour</p>';
 }
}
require __DIR__.'/../includes/adapters/class-mad4b-scp-elementor-adapter.php';
$GLOBALS['tree']='[{"id":"a"}]';$GLOBALS['active']='fr';$GLOBALS['scenario']='ok';
$GLOBALS['tags']=new FakeTags;
\Elementor\Plugin::$instance=(object)['db'=>new FakeDB,'dynamic_tags'=>$GLOBALS['tags']];
function check($value,$name){if(!$value)throw new \RuntimeException($name);echo "PASS $name\n";}
function preview($lang='fr',$sha=null){return MAD4B_SCP_Elementor_Adapter::native_plain_projection(7,$sha??hash('sha256',$GLOBALS['tree']),$lang);}
$r=preview();check($r['state']==='preview'&&$r['html']==='<p>Bonjour</p>','native preview');
check(!$r['authorizing']&&!$r['mutation_performed']&&!$r['browser_verified']&&!$r['render_context']['complete'],'no authority or browser claim');
check($GLOBALS['tags']->mode==='normal','restore mode');
check(preview('fr',str_repeat('a',64))['reason']==='document_preimage_changed','stale digest');
check(preview('en')['reason']==='document_language_unresolved','document language');
$GLOBALS['active']='en';check(preview()['reason']==='active_language_mismatch','active language');
$GLOBALS['active']='fr';$GLOBALS['scenario']='empty';check(preview()['reason']==='empty_native_projection','empty render rejected');
$GLOBALS['scenario']='throw';check(preview()['reason']==='native_projection_failed'&&$GLOBALS['tags']->mode==='normal','exception restoration');
$GLOBALS['scenario']='drift';check(preview()['reason']==='projection_preimage_changed','drift rejected');
$GLOBALS['tree']='[{"id":"a"}]';$GLOBALS['scenario']='locale_drift';
$level=ob_get_level();
$r=preview();
check($r['reason']==='projection_preimage_changed'&&!isset($r['html']),'active locale drift rejected after rendering');
check($GLOBALS['tags']->mode==='normal'&&ob_get_level()===$level,'locale drift preserves rendering mode and buffers');

}
