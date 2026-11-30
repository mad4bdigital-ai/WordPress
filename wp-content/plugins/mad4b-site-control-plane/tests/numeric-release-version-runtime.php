<?php
// Exact version ordering of the existing WordPress/PHP update paths.
function ck($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
$root=dirname(__DIR__);
$main=file_get_contents($root.'/mad4b-site-control-plane.php');
preg_match('/^\s*\*\s*Version:\s*([0-9.]+)$/m',$main,$header);
preg_match("/define\( 'MAD4B_SCP_VERSION', '([0-9.]+)' \)/",$main,$constant);
$build=parse_ini_file($root.'/MAD4B-RUNTIME-BUILD.txt');
$v=$header[1]??'';
ck(preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D',$v)===1,'numeric package header');
ck($v===($constant[1]??null)&&$v===($build['release']??null),'header constant and runtime marker match');
ck(version_compare($v,'0.4.0-rc.128','>'),'current live rc128 upgrades');
ck(version_compare($v,'0.4.0-rc.129','>'),'prior source rc129 upgrades');
ck(version_compare('0.4.0-rc.129',$v,'<'),'historical RC is a downgrade after migration');
ck(version_compare('0.4.131','0.4.130','>'),'numeric successor ordering');
ck(version_compare('0.5.0','0.4.130','>'),'minor release ordering');
