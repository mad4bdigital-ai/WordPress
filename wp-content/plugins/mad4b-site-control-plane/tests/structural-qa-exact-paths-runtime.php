<?php
define('ABSPATH',__DIR__);
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
require dirname(__DIR__).'/includes/class-mad4b-scp-content-job-structural-qa.php';
$c=MAD4B_SCP_Content_Job_Structural_QA::class;
function ck($v,$why){if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
function delta($a,$b){global $c;$changes=[];$args=[$a,$b,'',&$changes];$ok=(new ReflectionMethod($c,'diff'))->invokeArgs(null,$args);return [$ok,$changes];}
function tree($settings=[],$elements=[]){return [['id'=>'a','elType'=>'container','settings'=>$settings,'elements'=>$elements]];}
$a=tree(['padding_mobile'=>['top'=>'1'],'title'=>'Localized']);
$b=$a;$b[0]['settings']['padding_mobile']['top']='2';
$r=delta($a,$b);
ck($r[0]&&count($r[1])===1&&$r[1][0]['path']==='/0/settings/padding_mobile/top','original responsive delta allowed with stable path');
$b=$a;$b[0]['settings']['_element_id']='new-anchor';
ck(delta($a,$b)[0],'new native anchor allowed');
$b=$a;$b[0]['settings']['title']='English';
ck(!delta($a,$b)[0],'localized text cannot change');
$a=tree(['payload'=>['settings'=>['padding_mobile'=>'old']]]);$b=$a;$b[0]['settings']['payload']['settings']['padding_mobile']='new';
ck(!delta($a,$b)[0],'nested false settings scope denied');
$a=tree();$b=$a;$b[0]['settings/padding_mobile']='10';
ck(!delta($a,$b)[0],'slash key cannot impersonate actual settings path');
$a=tree(['_element_id'=>['x'=>'old']]);$b=$a;$b[0]['settings']['_element_id']['x']='new';
ck(!delta($a,$b)[0],'anchor array is not scalar anchor');
$a=tree(['title'=>null]);$b=tree();
ck(!delta($a,$b)[0],'content null presence change rejected');
$a=tree(['mad4b_wpml_sync_mode'=>'detach'],tree(['padding_mobile'=>'1']));$b=$a;$b[0]['elements'][0]['settings']['padding_mobile']='2';
ck(!delta($a,$b)[0],'detached ancestor preserves child subtree');
$a=tree([],tree(['padding_mobile'=>'1']));$b=$a;$b[0]['elements'][0]['settings']['padding_mobile']='2';
ck(delta($a,$b)[0],'real nested node settings allowed');
$a=tree(['_css_classes'=>'local-class']);$b=tree(['_css_classes'=>'']);
ck(!delta($a,$b)[0],'local class removal protected');
$a=tree(['_css_classes'=>'mad4b-wpml-needs-translation']);$b=tree(['_css_classes'=>'']);
ck(delta($a,$b)[0],'original translation marker cleanup allowed');
$nodes=[];for($i=0;$i<251;$i++)$nodes[]=['id'=>'n'.$i,'settings'=>[],'elements'=>[]];
$map=[];$args=[$nodes,&$map];$ok=(new ReflectionMethod($c,'nodes'))->invokeArgs(null,$args);
ck(!$ok&&count($map)===250,'node budget enforced before insertion');
