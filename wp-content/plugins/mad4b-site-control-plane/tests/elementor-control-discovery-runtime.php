<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-elementor-control-discovery.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$c=MAD4B_SCP_Elementor_Control_Discovery::class;
$legacy=new class {function get_controls(){return ['title'=>['type'=>'text'],'gap_mobile'=>['responsive'=>['max'=>'mobile']]];}};
ck(count($c::definitions($legacy))===2,'legacy combined controls unchanged');
$provider=new class {
 function get_controls(){return ['title'=>['type'=>'text'],'duplicate'=>['type'=>'number'],'invalid'=>false];}
 function get_stack(){return ['controls'=>['title'=>['type'=>'text']], 'style_controls'=>['align'=>['type'=>'choose','is_responsive'=>true],'restricted'=>['type'=>'choose','is_responsive'=>true,'responsive'=>['devices'=>['tablet']]],'duplicate'=>['type'=>'color'],'color'=>['type'=>'color']]];}
};
$d=$c::definitions($provider);
ck(isset($d['title'],$d['align'],$d['color'])&&!isset($d['invalid']),'native split registry including inactive style definitions');
ck($d['duplicate']['type']==='number','canonical provider control precedence');
ck($c::responsive($d['align'])&&$c::responsive(['responsive'=>['max'=>'tablet']])&&!$c::responsive($d['title']),'modern and legacy responsive metadata');
$e=$c::observed_storage($d,['align_mobile','align_mobile_extra','align_bad','title_mobile','restricted_mobile','restricted_tablet','align_mobile_mobile'],['mobile','tablet']);
ck(($e['align_mobile']['mad4b_observed_storage_base']??null)==='align'&&$e['align_mobile']['mad4b_observed_storage_device']==='mobile','observed modern storage key');
ck(!isset($e['align_mobile_extra'])&&!isset($e['align_bad'])&&!isset($e['title_mobile'])&&!isset($e['align_mobile_mobile']),'unknown and recursive aliases refused');
ck(!isset($e['restricted_mobile'])&&isset($e['restricted_tablet']),'native device restriction retained');
ck($c::observed_storage($d,['align_mobile'],[])===$d,'missing breakpoint evidence does not invent alias');
ck($c::observed_storage($d+['align_mobile'=>['type'=>'exact']],['align_mobile'],['mobile'])['align_mobile']['type']==='exact','explicit native definition wins');
ck($c::definitions(null)===[],'missing provider stays unknown');
