<?php
namespace Elementor {
 class Plugin { public static $instance; }
}
namespace {
 define('ABSPATH',__DIR__.'/');
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-runtime-behavior.php';
 class WP_Post {public $ID=42,$post_type='tour';}
 class WP_Term {}
 class WP_Post_Type {}
 class WP_User {}
 class TestBreakpoint {public function get_value(){return 1234;}public function get_direction(){return 'max';}}
 class TestBreakpoints {public function get_active_breakpoints(){return ['custom_laptop'=>new TestBreakpoint];}}
 \Elementor\Plugin::$instance=(object)['breakpoints'=>new TestBreakpoints];
 $GLOBALS['test_language']='es';$GLOBALS['test_default']='fr';$GLOBALS['test_logged_in']=false;$GLOBALS['test_admin']=false;
 function is_admin(){return $GLOBALS['test_admin'];}
 function did_action($hook){return $hook==='wp'?1:0;}
 function get_locale(){return 'es_ES';}
 function has_filter($name){return 10;}
 function apply_filters($name,$default){return $name==='wpml_current_language'?$GLOBALS['test_language']:$GLOBALS['test_default'];}
 function get_option($name){return 'de_DE';}
 function get_queried_object(){return new WP_Post;}
 function get_current_blog_id(){return 12;}
 function is_archive(){return false;}
 function is_singular(){return true;}
 function is_user_logged_in(){return $GLOBALS['test_logged_in'];}
 function get_woocommerce_currency(){return 'EUR';}
 function wp_json_encode($value){return json_encode($value);}
 function verify($ok,$name){if(!$ok)throw new RuntimeException($name);}
 $c='MAD4B_SCP_Presentation_Runtime_Behavior';
 $view=['width'=>1024,'height'=>768];
 $first=$c::current_context($view,'instance-1','initial');
 verify($first['complete']&&$first['language']==='es'&&$first['default_language']==='fr','native WPML default');
 verify($first['breakpoints_complete']&&$first['breakpoints']['custom_laptop']['value']===1234,'native custom breakpoint');
 verify($first['object_id']===42&&$first['currency']==='EUR','current native object and currency');
 $next=$c::current_context($view,'instance-2','initial');
 verify($next['context_digest']!==$first['context_digest'],'instance identity');
 $GLOBALS['test_language']='ar';
 verify($c::current_context($view,'instance-1','initial')['context_digest']!==$first['context_digest'],'language identity');
 $GLOBALS['test_logged_in']=true;
 verify(!$c::current_context($view,'instance-1','initial')['complete'],'personalized context not falsely certified');
 $GLOBALS['test_admin']=true;
 verify(!$c::current_context($view,'instance-1','initial')['complete'],'admin not frontend');
 echo "PRESENTATION_RUNTIME_CONTEXT: PASS native languages, custom breakpoints, object, currency and contextual identity\n";
}
