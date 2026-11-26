<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
require dirname(__DIR__).'/includes/transport-source-candidates.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$x=require dirname(__DIR__).'/data/transport-pdf-2026-localized.php';
$original=require dirname(__DIR__).'/data/transportation-2026-source-candidates.php';
$expected=[1=> [1600, 1400], 2=> [1700, 1500], 3=> [2100, 1700], 5=> [2650, 2400], 6=> [2800, 2450], 7=> [3000, 2700], 8=> [5800, 5000], 9=> [5800, 5200], 10=> [5500, 4600], 11=> [8600, null], 12=> [9950, null], 13=> [9350, null], 14=> [3600, 2900]];
ck($x['source_sha256']==='c3bde2be4ac89f1b7b9671720b552d39646c93ea9fa5a786fe2a9bde8f1644cd','original document identity');
foreach($x['rows'] as $row){
 if($row['city']!=='Cairo')continue;
 $n=$row['source_row'];$v=$row['vehicle_rates_unverified'];
 ck(isset($expected[$n])&&[$v['hiace'],$v['luxury_7_seats']]===$expected[$n],'PDF Cairo row '.$n);
 unset($expected[$n]);
}
ck(!$expected,'all thirteen Cairo rows verified');
$a=MAD4B_Transport_Source_Candidates_V1::snapshot()['localized_consistency'];
ck($a['status']==='transcriptions_match'&&$a['compared_cells']===255&&$a['mismatches']===[]&&!$a['commercial_approval'],'255 cells agree; no commercial approval');

$compare=new ReflectionMethod(MAD4B_Transport_Source_Candidates_V1::class,'localized_consistency');
$changed=$original;
foreach($changed['rows'] as &$row){
 if($row['origin_city']==='Cairo'&&(int)$row['source_row']===1){
  [$row['hiace'],$row['luxury_7_seats']]=[$row['luxury_7_seats'],$row['hiace']];
 }
}
unset($row);
$a=$compare->invoke(null,$changed);
ck($a['status']==='transcription_conflict'&&count($a['mismatches'])===2&&!$a['commercial_approval'],'future column inversion remains detectable');
$changed=$original;$changed['source_sha256']=str_repeat('0',64);
$a=$compare->invoke(null,$changed);
ck($a['status']==='unverified'&&!$a['same_pdf_sha256'],'different document cannot certify consistency');
