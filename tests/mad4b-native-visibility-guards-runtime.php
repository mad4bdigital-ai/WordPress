<?php
/** Read-only runtime smoke for migrated DFSB and payment visibility guards. */
if (!defined('ABSPATH')) {fwrite(STDERR,"WORDPRESS_REQUIRED\n");exit(2);}
$class='MAD4B_Request_Pay_Token_Visibility_V1';
if (!class_exists($class)) throw new RuntimeException('PAY_GUARD_CLASS_MISSING');
$callbacks=$GLOBALS['wp_filter']['woocommerce_coming_soon_exclude']->callbacks[15]??[];
$found=0;
foreach ($callbacks as $item) {
 $fn=$item['function'];
 if (is_array($fn)&&$fn[0]===$class&&$fn[1]==='allow') $found++;
}
if ($found!==1) throw new RuntimeException('PAY_GUARD_DUPLICATED_OR_MISSING');
foreach ([null,'','invalid'] as $key) {
 if ($key===null) unset($_GET['key']); else $_GET['key']=$key;
 if ($class::allow(false)!==false) throw new RuntimeException('UNVERIFIED_PAY_KEY_ALLOWED');
}
if ($class::allow(true)!==true) throw new RuntimeException('PRIOR_ALLOW_REJECTED');
unset($_GET['key']);
$callbacks=$GLOBALS['wp_filter']['elementor/frontend/widget/should_render']->callbacks[20]??[];
$found=0;
foreach ($callbacks as $item) {
 $fn=$item['function'];
 if (!($fn instanceof Closure)) continue;
 $ref=new ReflectionFunction($fn);
 if (!str_contains($ref->getFileName(),'mad4b-dfsb-qa-panel-visibility-v1.php')) continue;
 $found++;
 $unrelated=new class {
  public function get_id():string{return 'unrelated';}
  public function get_name():string{return 'html';}
 };
 if ($fn(true,$unrelated)!==true||$fn(false,$unrelated)!==false) throw new RuntimeException('UNRELATED_WIDGET_CHANGED');
}
if ($found!==1) throw new RuntimeException('DFSB_GUARD_DUPLICATED_OR_MISSING');
echo "NATIVE_VISIBILITY_GUARDS_RUNTIME_PASS\n";
