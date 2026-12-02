<?php
/** Load the unmodified native service policy in the isolated fixture. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
require_once ABSPATH.'observer/097-service-channel-policy.php';
add_action('init',static function(){
 foreach(['properties','transportations'] as $type)
  if(!post_type_exists($type))register_post_type($type,['public'=>true,'show_in_rest'=>true,'label'=>'Synthetic '.$type]);
},5);
