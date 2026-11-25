<?php
function ck($ok,$m){if(!$ok)throw new RuntimeException($m);echo "PASS $m\n";}
$root=dirname(__DIR__,2);
$components=[
 'accommodation-booking-core/accommodation-booking-core.php'=>['0.1.2-dev','0.1.3'],
 'commerce-composition/composition.php'=>['0.16.0-qa.11','0.16.1'],
 'commerce-event-bridge/commerce-event-bridge.php'=>['0.2.0-qa','0.2.1'],
 'commerce-operations-bridge/commerce-operations-bridge.php'=>['0.1.0-lab','0.1.1'],
 'etg-traveller-nationality-switcher/etg-traveller-nationality-switcher.php'=>['0.5.5-local','0.5.6'],
];
foreach($components as $path=>[$previous,$expected]){
 $s=file_get_contents("$root/$path");
 preg_match('/^\s*\*\s*Version:\s*([^\r\n]+)$/m',$s,$m);
 $v=trim($m[1]??'');
 ck($v===$expected&&preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D',$v)===1,$path.' numeric version');
 ck(version_compare($v,$previous,'>'),$path.' monotonic from observed prior');
}
ck(strpos(file_get_contents("$root/accommodation-booking-core/accommodation-booking-core.php"),"define('ABK_CORE_VERSION', '0.1.3')")!==false,'Accommodation runtime constant matches');
ck(strpos(file_get_contents("$root/commerce-operations-bridge/commerce-operations-bridge.php"),"const VERSION = '0.1.1'")!==false,'Operations runtime constant matches');
ck(strpos(file_get_contents("$root/etg-traveller-nationality-switcher/readme.txt"),'Stable tag: 0.5.6')!==false,'Nationality readme matches');
ck(strpos(file_get_contents("$root/commerce-composition/CHANGELOG.md"),'0.16.0-qa.11')!==false,'historical commerce identity preserved');
