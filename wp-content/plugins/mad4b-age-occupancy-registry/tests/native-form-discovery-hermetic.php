<?php
namespace FluentForm\App\Models {
 class Form {
  public static array $rows=[];
  public static function where($key,$value){
   if($key!=='status'||$value!=='published')throw new \RuntimeException('unexpected query');
   return new self;
  }
  public function get($columns){return array_values(array_filter(self::$rows,fn($row)=>$row->status==='published'));}
 }
}
namespace {
 define('ABSPATH','/fixture/');
 function absint($v){return abs((int)$v);}
 function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
 function apply_filters($hook,$value){return $value;}
 function add_action(...$args){}
 function add_filter(...$args){}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
 function field($name,$element='input_number'){return ['element'=>$element,'attributes'=>['name'=>$name,'type'=>'number']];}
 function row($id,$fields,$status='published',$json=false){$d=['fields'=>$fields];return (object)['id'=>$id,'status'=>$status,'form_fields'=>$json?json_encode($d):$d];}
 $canonical=[field('no_of_adults'),field('no_of_children'),field('no_of_infants')];
 \FluentForm\App\Models\Form::$rows=[
  row(61,$canonical),row(97,[['columns'=>[['fields'=>$canonical]]]],'published',true),
  row(5,[field('numeric_field_1'),field('numeric_field_2')]),
  row(9,[$canonical[0],$canonical[1]]),
  row(10,[$canonical[0],field('no_of_children','input_text'),$canonical[2]]),
  row(11,array_merge($canonical,[$canonical[1]])),
  row(12,$canonical,'draft'),row(13,array_merge($canonical,[field('mad4b_age_contract','input_hidden')]))
 ];
 require dirname(__DIR__).'/includes/fluent-forms.php';
 $key=MAD4B_Age_Fluent_Forms::OPTION;
 $GLOBALS['options']=[];
 $defaults=MAD4B_Age_Fluent_Forms::forms();
 check(array_keys($defaults)===[61,97],'discovery_only_canonical_published_unique_schema');
 check($defaults[61]===['children'=>'no_of_children','infants'=>'no_of_infants','strict'=>true,'context_mode'=>'adaptive'],'default_mapping');
 check(MAD4B_Age_Fluent_Forms::config(97)===$defaults[61],'nested_json_schema');
 foreach([5,9,10,11,12,13] as $id)check(MAD4B_Age_Fluent_Forms::config($id)===null,'exclude_'.$id);
 check($GLOBALS['options']===[],'no_option_write');
 $GLOBALS['options'][$key]=[];
 check(MAD4B_Age_Fluent_Forms::forms()===[],'explicit_empty_disables_discovery');
 $GLOBALS['options'][$key]=[5=>['children'=>'numeric_field_1','infants'=>'numeric_field_2','strict'=>false,'context_mode'=>'collect_only'],61=>['children'=>'no_of_children','infants'=>'no_of_infants','context_mode'=>'disabled']];
 check(MAD4B_Age_Fluent_Forms::config(5)['context_mode']==='collect_only','preserve_custom_mapping');
 check(MAD4B_Age_Fluent_Forms::config(61)['context_mode']==='disabled','preserve_disabled');
 check(MAD4B_Age_Fluent_Forms::config(97)===null,'explicit_mapping_not_extended');
 $GLOBALS['options'][$key]='invalid';
 check(MAD4B_Age_Fluent_Forms::forms()===[],'invalid_explicit_option_no_fallback');
}
