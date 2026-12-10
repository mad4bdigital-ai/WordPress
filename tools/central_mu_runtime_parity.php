<?php
/** Read-only runtime ownership/Hook probe; invoke with wp eval-file. */
if (!defined('ABSPATH')) { exit(2); }
$root = WP_CONTENT_DIR;
// Supply hash manifest using MAD4B_MU_PARITY_HASHES_JSON in a trusted CLI process.
$manifest = getenv('MAD4B_MU_PARITY_HASHES_JSON');
$expected = $manifest ? (json_decode((string)file_get_contents($manifest), true) ?: []) : [];
$names = ['mad4b-localized-commerce-pages.php','mad4b-nile-program-cache-guard.php','mad4b-rates-elementor-dynamic-cache.php'];
$hooks = ['woocommerce_get_cart_page_id','woocommerce_get_checkout_page_id','get_post_metadata','pre_option_elementor_element_cache_ttl','style_loader_src'];
$out = ['schema'=>'mad4b-mu-runtime-parity-v1','files'=>[],'hooks'=>[],'commerce'=>[],'errors'=>[]];
foreach ($names as $name) {
    $native = $root.'/plugins/mad4b-platform/modules/presentation/mu-batch/'.$name;
    $match = is_file($native) && isset($expected[$name]) && hash_equals($expected[$name],hash_file('sha256',$native));
    $out['files'][$name] = ['native_exists'=>is_file($native),'mu_absent'=>!is_file($root.'/mu-plugins/'.$name),'quarantine_hash_available'=>isset($expected[$name]),'sha256_equal'=>$match];
    if (!$match || is_file($root.'/mu-plugins/'.$name)) { $out['errors'][]='source_parity:'.$name; }
}
foreach ($hooks as $hook) {
    global $wp_filter;
    $items=[];
    if (isset($wp_filter[$hook])) {
        foreach ($wp_filter[$hook]->callbacks as $priority=>$callbacks) {
            foreach ($callbacks as $cb) {
                $callable=$cb['function'];
                try {
                    if (is_string($callable) && function_exists($callable)) $ref=new ReflectionFunction($callable);
                    elseif (is_array($callable)) $ref=new ReflectionMethod($callable[0],$callable[1]);
                    elseif ($callable instanceof Closure) $ref=new ReflectionFunction($callable);
                    else continue;
                    $path=$ref->getFileName();
                    if (str_contains((string)$path,'/modules/presentation/mu-batch/')) $items[]=['priority'=>(int)$priority,'file'=>basename($path)];
                } catch (Throwable $e) { $out['errors'][]='reflection:'.$hook; }
            }
        }
    }
    $out['hooks'][$hook]=$items;
    if (!$items) $out['errors'][]='native_hook_missing:'.$hook;
}
foreach (['cart','checkout'] as $kind) {
    $id=(int)get_option('woocommerce_'.$kind.'_page_id');
    $actual=(int)apply_filters('woocommerce_get_'.$kind.'_page_id',$id);
    $out['commerce'][$kind]=['configured_id'=>$id,'resolved_id'=>$actual,'published'=>get_post_status($actual)==='publish'];
    if ($id>0 && $actual<=0) $out['errors'][]='commerce_resolution:'.$kind;
}
$out['pass']=count($out['errors'])===0;
echo json_encode($out,JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT)."\n";
if (!$out['pass']) exit(1);
