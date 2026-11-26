<?php
/** Exercise actual vendor query and WP option/cache code against synthetic rows only. */
define('ABSPATH',rtrim($argv[1]??'', '/').'/');define('WPINC','wp-includes');define('ARRAY_A','ARRAY_A');
function apply_filters($tag,$value,...$rest){return $value;}
function wp_installing(){return false;}
function wp_suspend_cache_addition(){return false;}
function is_multisite(){return false;}
function esc_sql($v){return $v;}
function wp_using_ext_object_cache(){return false;}
function maybe_unserialize($v){return $v;}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
class FixtureDB {
 public $prefix='fixture_',$options='fixture_options';
 public $rows=['fixture-old_zero'=>['0','on'],'fixture-old_empty'=>['','off'],'unrelated'=>['retain','on']];
 public $definition=[['id'=>1,'slug'=>'fixture-old','status'=>'page']];
 function suppress_errors($s=true){return false;}
 function prepare($query,$key){return $key;}
 function get_row($key){return isset($this->rows[$key])?(object)['option_value'=>$this->rows[$key][0]]:null;}
 function get_results($sql,$format=null){
  if(str_contains($sql,'fixture_jet_post_types'))return $this->definition;
  if(!str_contains($sql,'fixture_options'))throw new RuntimeException('unexpected fixture query');
  $out=[];
  foreach($this->rows as $name=>[$value,$autoload]){
   if(str_contains($sql,'WHERE autoload')&&$autoload!=='on')continue;
   $out[]=(object)['option_name'=>$name,'option_value'=>$value];
  }
  return $out;
 }
}
$root=$argv[1]??'';
foreach(['/wp-includes/option.php','/wp-includes/cache.php','/wp-content/plugins/jet-engine/includes/core/db.php'] as $file){
 if(!is_file($root.$file))exit(2);
 echo basename($file).' SHA256='.hash_file('sha256',$root.$file).PHP_EOL;
 require $root.$file;
}
wp_cache_init();
$wpdb=new FixtureDB;
$jet=new Jet_Engine_DB;
ck($jet->query('post_types',['status'=>'page'])[0]['slug']==='fixture-old','original_definition_cached');
ck(get_option('fixture-old_zero','missing')==='0','autoload_old_value_cached');
ck(get_option('fixture-old_empty','missing')==='','individual_old_value_cached');
ck(get_option('fixture-new_zero','missing')==='missing'&&get_option('fixture-new_empty','missing')==='missing','destination_negative_cache_primed');
// Simulate only the committed fixture postimage, no SQL execution or writes to WP.
foreach(['zero','empty'] as $suffix){
 $wpdb->rows['fixture-new_'.$suffix]=$wpdb->rows['fixture-old_'.$suffix];
 unset($wpdb->rows['fixture-old_'.$suffix]);
}
$wpdb->definition[0]['slug']='fixture-new';
ck($jet->query('post_types',['status'=>'page'])[0]['slug']==='fixture-old','stale_vendor_query_after_storage_change');
ck(get_option('fixture-old_zero','missing')==='0'&&get_option('fixture-old_empty','missing')==='','stale_old_options_after_storage_change');
ck(get_option('fixture-new_zero','missing')==='missing'&&get_option('fixture-new_empty','missing')==='missing','stale_destination_negative_cache');
foreach(['fixture-old_zero','fixture-old_empty','fixture-new_zero','fixture-new_empty','alloptions','notoptions'] as $key)wp_cache_delete($key,'options');
unset($jet->query_cache['post_types']);
ck($jet->query('post_types',['status'=>'page'])[0]['slug']==='fixture-new','targeted_vendor_query_cache_reset');
ck(get_option('fixture-old_zero','missing')==='missing'&&get_option('fixture-old_empty','missing')==='missing','old_keys_absent_after_reset');
ck(get_option('fixture-new_zero','missing')==='0'&&get_option('fixture-new_empty','missing')==='','new_values_exact_after_reset');
ck(get_option('unrelated','missing')==='retain','unrelated_value_preserved');
echo "RESULT=ISOLATED_NATIVE_CACHE_READBACK_VERIFIED\n";
