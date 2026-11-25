<?php
define('ABSPATH',__DIR__);
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
require dirname(__DIR__).'/includes/class-mad4b-scp-authorization.php';
$c=MAD4B_SCP_Authorization::class;
$p=new ReflectionProperty($c,'remote_permission_denial_codes');
$p->setValue(null,['fixture/a'=>'denied']);
ck($c::remote_permission_denial_code('fixture/a')==='','no prior callback context');
$c::begin_execution_callback_observation('fixture/a');
ck($c::remote_permission_denial_code('fixture/a')==='','new callback discards stale diagnostic');
$p->setValue(null,['fixture/a'=>'denied']);
ck($c::remote_permission_denial_code('fixture/a')==='denied','scoped callback diagnostic');
ck($c::remote_permission_denial_code('fixture/b')==='','other ability cannot see diagnostic');
$c::clear_execution_callback_observation('fixture/a');
ck($c::remote_permission_denial_code('fixture/a')==='','cleared request observation');
