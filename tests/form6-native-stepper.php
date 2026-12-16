<?php
define('ABSPATH','/');
function add_action($name,$callback,...$rest){$GLOBALS['hooks'][$name]=$callback;}
function add_filter($name,$callback,...$rest){add_action($name,$callback);}
function is_admin(){return false;}
function is_feed(){return false;}
function is_singular($type){return $GLOBALS['tour'];}
function post_password_required(){return false;}
function get_post($id){return (object)['post_type'=>'elementor_library','post_status'=>'publish','post_password'=>''];}
function get_post_meta($id,$key,$single){return $key==='_elementor_template_type'?'section':'[{"id":"abc","elType":"widget","widgetType":"fluent-form-widget","settings":{"form_list":"6"}}]';}
function apply_filters($name,$value,...$args){return $value;}
function esc_attr__($s,$domain){return $s;}
class Form6Fixture {function addCustomCssJs($id){$GLOBALS['css'][]=$id;}}
class_alias(Form6Fixture::class,'FluentForm\App\Modules\Form\Settings\FormCssJs');
class MAD4B_Company_Runtime_Capability_Contract_V1 {static function tour_template_role($role){return 42;}}
class WP_HTML_Tag_Processor {
 function __construct(private $html){}
 function next_tag($tag){return true;}
 function has_class($cls){return str_contains($this->html,$cls);}
 function get_attribute($key){return preg_match('/\b'.$key.'="([^"]*)"/',$this->html,$m)?$m[1]:null;}
}
function verify($b){if(!$b)throw new Exception('form6 stepper contract');}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/compat/local-presentation-fluent-projection-v1.php';
$tour=false;$hooks['wp']();verify(empty($css));
$tour=true;$hooks['wp']();verify($css===[6]);
$filter=$hooks['fluentform/rendering_field_html_input_number'];
$form=(object)['id'=>6];
$field='<input type="number" class="ff-stepper" name="adults" value="2">';
$out=$filter($field,[],$form);
verify(substr_count($out,'<button')===2 && substr_count($out,$field)===1 && $filter($out,[],$form)===$out);
verify($filter($field,[],(object)['id'=>7])===$field);
foreach(['<input type="number">','<input type="text" class="ff-stepper">','<input type="number" class="ff-stepper" readonly="readonly">']as $x)verify($filter($x,[],$form)===$x);
echo "PASS native stepper, no duplicate controls, form and field guards\n";
