<?php
function ck($ok,$m){if(!$ok)throw new RuntimeException($m);echo "PASS $m\n";}
$root=dirname(__DIR__,2);
$prior=[
 'mad4b-commerce-suite'=>['0.1.0-dev'],
 'mad4b-content-hub'=>['0.1.0-dev'],
 'mad4b-tenant-sync'=>['0.1.0-dev'],
 'mad4b-country-switcher'=>['0.1.0-local','0.1.1-local','0.1.3-expiring-market'],
 'mad4b-company-portfolio-manager'=>['0.4.3-company-addon'],
];
foreach($prior as $slug=>$versions){
 $s=file_get_contents("$root/$slug/$slug.php");
 preg_match('/^\s*\*\s*Version:\s*([^\r\n]+)$/m',$s,$m);
 $v=trim($m[1]??'');
 ck(preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D',$v)===1,$slug.' numeric header');
 foreach($versions as $old)ck(version_compare($v,$old,'>'),$slug.' exceeds '.$old);
 if($slug==='mad4b-commerce-suite')ck(strpos($s,"$"."snapshot['version'] = '$v';")!==false,'Commerce Suite snapshot version matches');
 if($slug==='mad4b-country-switcher'){
  $r=file_get_contents("$root/$slug/readme.txt");
  ck(strpos($r,"Stable tag: $v")!==false,'Country Switcher readme version matches');
  ck(strpos($r,'not certified for public release')!==false,'Country Switcher certification status preserved');
 }
}
