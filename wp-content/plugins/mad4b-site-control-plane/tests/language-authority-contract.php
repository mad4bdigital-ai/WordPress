<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-mad4b-scp-language-authority.php';
foreach ([['fr',null,'en_US','fr','wpml'],[null,'es','en_US','es','polylang'],[null,null,'ar_EG','ar_EG','wordpress'],['fr','es','en_US',null,'conflict'],[null,null,null,null,null]] as [$w,$p,$l,$expected,$provider]) {
 $r=MAD4B_SCP_Language_Authority::select($w,$p,$l);
 if($r['language']!==$expected || $r['provider']!==$provider) throw new RuntimeException('Language authority mismatch');
 echo 'PASS '.($provider??'unresolved').PHP_EOL;
}
