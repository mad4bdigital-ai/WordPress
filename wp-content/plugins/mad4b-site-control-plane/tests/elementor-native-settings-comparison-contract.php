<?php
// Standalone comparison regression; no database or network access.
define('ABSPATH', __DIR__);
class MAD4B_SCP_Adapter_Base {}
require __DIR__ . '/../includes/adapters/class-mad4b-scp-elementor-adapter.php';
$cases = array(
 array('responsive', array('hide_mobile'=>'yes'), array('hide_mobile'=>''), array(array('setting'=>'hide_mobile','kind'=>'value_drift'))),
 array('carousel', array('autoplay'=>'yes','speed'=>5000), array('autoplay'=>'no','speed'=>3000), array(array('setting'=>'autoplay','kind'=>'value_drift'),array('setting'=>'speed','kind'=>'value_drift'))),
 array('map order', array('margin'=>array('top'=>1,'bottom'=>2)), array('margin'=>array('bottom'=>2,'top'=>1)), array()),
 array('list order', array('items'=>array(1,2)), array('items'=>array(2,1)), array(array('setting'=>'items','kind'=>'value_drift'))),
 array('missing vs null', array('a'=>null), array('b'=>null), array(array('setting'=>'a','kind'=>'source_only'),array('setting'=>'b','kind'=>'target_only'))),
 array('globals', array('__globals__'=>array('color'=>'a')), array('__globals__'=>array('color'=>'b')), array(array('setting'=>'__globals__','kind'=>'value_drift')))
);
foreach ($cases as [$name,$source,$target,$expected]) {
 if (MAD4B_SCP_Elementor_Adapter::compare_native_settings($source,$target)!==$expected) { fwrite(STDERR,'FAIL '.$name.PHP_EOL); exit(1); }
 echo 'PASS '.$name.PHP_EOL;
}
$controls = array('spacing_tablet'=>array('type'=>'dimensions','responsive'=>array('max'=>'tablet'),'condition'=>array('layout'=>'grid')), 'title'=>array('type'=>'text'));
$source = array('__dynamic__'=>array('title'=>'source-binding'));
$target = array('__globals__'=>array('title'=>'target-binding'));
$meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('spacing_tablet',$controls,$source,$target);
if (!$meta['registered'] || !$meta['responsive'] || !$meta['conditional'] || $meta['type']!=='dimensions' || $meta['write_qualified']) exit(1);
echo 'PASS registered responsive conditional control'.PHP_EOL;
$meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('title',$controls,$source,$target);
if (!$meta['dynamic_bound'] || !$meta['global_bound'] || $meta['authority']!=='unresolved') exit(1);
echo 'PASS source and target bindings'.PHP_EOL;
$meta = MAD4B_SCP_Elementor_Adapter::describe_native_control('unknown',array(),$source,$target);
if ($meta['registered'] || $meta['responsive']!==null || $meta['conditional']!==null || $meta['write_qualified']) exit(1);
echo 'PASS unavailable provider remains unknown'.PHP_EOL;
