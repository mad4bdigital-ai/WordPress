<?php
require dirname(__DIR__).'/architecture_runtime_policy.php';
function add_action($hook,$callback,$priority,$args){$GLOBALS['observer_callback']=$callback;}
function remove_action($hook,$callback,$priority){unset($GLOBALS['observer_callback']);}
function do_action($hook,...$args){if(isset($GLOBALS['observer_callback']))($GLOBALS['observer_callback'])($hook,...array_slice($args,0,2));}
function apply_filters($hook,...$args){if(isset($GLOBALS['observer_callback']))($GLOBALS['observer_callback'])($hook,...array_slice($args,0,2));}
$root=sys_get_temp_dir().'/mad4b-policy-test-'.bin2hex(random_bytes(8));
$dir=$root.'/wp-content/plugins/test';mkdir($dir,0700,true);
$file=$dir.'/emitter.php';
$body=<<<'SOURCE'
<?php
function policy_test_emit($q){
    do_action('mad4b/native_future_policy/selection',$q,'future_selection.v7','private fixture payload');
}
function policy_test_filter($q){
    apply_filters('mad4b/native_future_policy/selection',$q,'future_selection.v7');
}
SOURCE;
file_put_contents($file,$body);
try{
    require $file;
    $o=new MAD4B_Architecture_Runtime_Policy($root);$o->attach();
    $q=new stdClass();$other=new stdClass();
    policy_test_emit($q);policy_test_emit($q);policy_test_emit($other);
    policy_test_filter($q);
    do_action('unrelated_hook',$q,'private');
    do_action('mad4b/native_future_policy/selection',$q,'future_selection.v7');
    $o->detach();policy_test_emit($q);
    $r=$o->report();$rows=$r['events'];
    if(count($rows)!==3||$r['unresolved']!==2||$r['truncated']||
        array_column($rows,'object_ordinal')!==[1,1,2]||array_column($rows,'ordinal')!==[1,2,3]||
        $rows[0]['source']['path']!=='wp-content/plugins/test/emitter.php'||
        $rows[0]['source']['line']!==3||$rows[0]['source']['blob']!==sha1('blob '.strlen($body)."\0".$body)||
        str_contains(json_encode($r),'private fixture')||$r['authorizing']||$r['ownership_certified'])
        throw new RuntimeException('unexpected runtime receipt '.json_encode($r));
    echo "RUNTIME_POLICY: PASS callsite identity, exact object order, non-action rejection, detach and privacy\n";
}finally{
    unlink($file);rmdir($dir);rmdir(dirname($dir));rmdir(dirname($dir,2));rmdir($root);
}
