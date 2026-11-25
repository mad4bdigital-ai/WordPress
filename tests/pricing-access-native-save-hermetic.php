<?php
namespace BookingExperience {
 function pricing_preset_templates(){return ['test'=>['strategy'=>'percent','value'=>90,'currency'=>'','revision'=>1]];}
}
namespace {
 define('ABSPATH',__DIR__);
 class WP_Error {function __construct(public string $code,public string $msg=''){}}
 class Denial extends \RuntimeException {}
 class Jet_Engine_Options_Page_Factory {public string $slug='etg-dynamic-pricing-controls';public array $page=['fields'=>[],'capability'=>'manage_options'];}
 class MAD4B_JetEngine_Pricing_Dimensions_V1 {static function language_policy(){return ['default_language'=>'en'];}}
 class MAD4B_JetEngine_Tour_Preview_Filter_Registry_V1 {static function languages(){return ['en'=>'English','es'=>'Spanish'];}static function select_markets($m){return $m;}}
 class MAD4B_JetEngine_Strategy_Schema_Bridge_V1 {static function catalog($l){return [];}static function rules($r,$c){return $r;}}
 class DB {public string $prefix='fixture_';public bool $held=false;function prepare($q,$k){return $q;}function get_var($q){if(str_contains($q,'GET_LOCK')){if($this->held)return 0;$this->held=true;return 1;}$this->held=false;return 1;}}
 function current_user_can($c){return in_array($c,$GLOBALS['caps'],true);}
 function get_current_user_id(){return $GLOBALS['uid'];}
 function get_user_meta($u,$k,$s){return $GLOBALS['suspended'];}
 function is_admin(){return true;}
 function add_action(...$a){$GLOBALS['hooks'][]=$a;}
 function jet_engine(){return $GLOBALS['jet'];}
 function wp_unslash($v){return $v;}
 function wp_verify_nonce($n,$a){return $n==='fixture-valid'&&$a==='mad4b_native_pricing_controls_save_v1';}
 function wp_die($msg,...$a){throw new Denial($msg);}
 function get_option($k,$d=[]){return $GLOBALS['options'][$k]??$d;}
 function update_option($k,$v,$a=false){if($GLOBALS['fail']&&$k==='mad4b_jetengine_pricing_lab_presets_v1')return true;$GLOBALS['options'][$k]=$v;return true;}
 function sanitize_text_field($v){return trim($v);}
 function sanitize_key($v){return strtolower($v);}
 function wp_generate_uuid4(){return '11111111-1111-4111-8111-111111111111';}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function ck($ok,$m){if(!$ok)throw new \RuntimeException($m);echo "PASS $m\n";}
 function err($v,$c){return $v instanceof WP_Error&&$v->code===$c;}
 function denied($cb){try{$cb();}catch(Denial $e){return true;}return false;}
 $p=dirname(__DIR__).'/wp-content/plugins/mad4b-jetengine/modules/functional-modes/';
 require $p.'class-pricing-controls-access.php';
 require $p.'class-pricing-lab.php';
 require $p.'class-pricing-workspace.php';
 $c='MAD4B_JetEngine_Pricing_Controls_Access_V1';$l='MAD4B_JetEngine_Pricing_Lab_V1';
 $GLOBALS['uid']=5;$GLOBALS['suspended']=false;$GLOBALS['caps']=[];$GLOBALS['hooks']=[];
 $native=new Jet_Engine_Options_Page_Factory();
 $GLOBALS['jet']=(object)['options_pages'=>(object)['registered_pages'=>[$native->slug=>$native]]];
 $GLOBALS['options']=[];$GLOBALS['fail']=false;$GLOBALS['wpdb']=new DB();
 $c::boot();ck(in_array(['admin_init',[$c,'before_native_save'],39],$GLOBALS['hooks'],true),'native save gate registered before vendor');
 $GLOBALS['caps']=['manage_woocommerce'];ck(!$c::authorized(),'Woo management alone insufficient');
 $GLOBALS['caps']=['commerce_manage_pricing'];ck(!$c::authorized(),'pricing capability alone insufficient');
 $GLOBALS['caps'][]='mad4b_manage_company_operations';ck(!$c::authorized(),'partial company delegation insufficient');
 $GLOBALS['caps'][]='mad4b_work_company_tasks';ck($c::authorized(),'existing delegated company pricing rights accepted');
 ck(MAD4B_Pricing_Workspace_V1::permitted(),'workspace uses same native policy');
 $GLOBALS['suspended']=true;ck(!$c::authorized(),'suspended company user denied');$GLOBALS['suspended']=false;
 $GLOBALS['uid']=0;ck(!$c::authorized(),'unauthenticated denied');$GLOBALS['uid']=5;
 $_GET=['page'=>$native->slug];$_REQUEST=['action'=>'jet-engine-op-save-settings'];$_POST=[];$_SERVER['REQUEST_METHOD']='POST';
 ck(denied(fn()=>$c::before_native_save()),'missing nonce refused before vendor save');
 $_POST=['mad4b_native_pricing_controls_nonce'=>'fixture-valid'];$_SERVER['REQUEST_METHOD']='GET';
 ck(denied(fn()=>$c::before_native_save()),'GET save refused');
 $_SERVER['REQUEST_METHOD']='POST';$c::before_native_save();ck($native->page['capability']==='commerce_manage_pricing','valid native POST retains vendor writer');
 $GLOBALS['caps']=[];ck(denied(fn()=>$c::before_native_save())&&$native->page['capability']==='do_not_allow','denial does not leave legacy vendor permission');
 ck(err($l::save([]),'lab_forbidden')&&err($l::stage('a',1,'x'),'lab_forbidden')&&err($l::rollback('a',1),'lab_forbidden'),'direct Lab mutators also require authorization');
 $GLOBALS['caps']=['commerce_manage_pricing','manage_woocommerce'];$GLOBALS['wpdb']->held=true;
 ck(err($l::save([]),'lab_library_busy'),'concurrent draft save refused');
 $GLOBALS['wpdb']->held=false;
 $raw=['title'=>'Parent draft','language_scope'=>'target_groups','target_groups'=>[['title'=>'Spanish group','display_languages'=>['es']]],'rules'=>[['id'=>'test']],'logic'=>'and','template_id'=>'test','value'=>90];
 $first=$l::save($raw);ck(is_array($first)&&$first['title']==='Parent draft'&&$first['target_groups'][0]['title']==='Spanish group','draft and group titles preserved');
 ck($first['revision']===1&&!$GLOBALS['wpdb']->held,'initial save verified and lock released');
 $next=$l::save($raw,$first['id'],1);ck(is_array($next)&&$next['revision']===2,'revision update verified');
 ck(err($l::save($raw,$first['id'],1),'lab_stale_version'),'stale draft revision denied');
 $GLOBALS['fail']=true;ck(err($l::save($raw,$first['id'],2),'lab_save_readback_mismatch')&&!$GLOBALS['wpdb']->held,'false persistence success detected');
 ck(!isset($GLOBALS['options']['booking_experience_pricing_preset_rows_v1']),'draft save never activates native pricing rows');
}
