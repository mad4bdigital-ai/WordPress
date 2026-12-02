<?php
/** Change only synthetic service fixture settings. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local'||!is_readable(ABSPATH.'service-ids.json'))exit(2);
$mode=$argv[1]??null;
if(!in_array($mode,['standalone_and_tour','tour_only','disabled'],true))exit(2);
$settings=get_option('service-activation',[]);
$settings['transportations_channel_mode']=$mode;
update_option('service-activation',$settings);
if(service_channel_mode('transportations')!==$mode)throw new RuntimeException('native service state mismatch');
echo $mode.PHP_EOL;
