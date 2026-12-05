<?php
define('ABSPATH',__DIR__);
require_once __DIR__.'/../../../wp-content/mu-plugins/422-mad4b-public-critical-css-v2-consumer.php';
$class=MAD4B_Public_Critical_CSS_Consumer_V2::class;
$links=new ReflectionProperty($class,'expected_links');$styles=new ReflectionProperty($class,'expected_styles');
function ck($name,$html,$expected){
 global $class,$links,$styles;$links->setValue(null,2);$styles->setValue(null,1);
 if($class::readback($html)!==$expected)throw new RuntimeException($name);echo "PASS $name\n";
}
$style='<style data-mad4b-ccss-v2-critical="1" media="(max-width:767px)">h1{color:red}</style>';
$link='<link data-mad4b-ccss-v2-rest="1" media="not all and (max-width:767px)" rel="stylesheet">';
$recover='<script id="mad4b-public-ccss-v2-recovery"></script>';
$html=$style.$link.$link.$recover;
ck('complete complementary ordered readback',$html,true);
ck('old integer media rejected',str_replace('not all and (max-width:767px)','(min-width:768px)',$html),false);
ck('missing full CSS link rejected',$style.$link.$recover,false);
ck('missing recovery rejected',$style.$link.$link,false);
ck('unrelated media cannot replace real link media',$style.$link.str_replace('media=','data-original-media=',$link).$recover,false);
ck('wrong critical style media rejected',str_replace('media="(max-width:767px)"','media="(max-width:680px)"',$html),false);
ck('duplicate critical slot rejected',$style.$html,false);
echo "V2_MEDIA_READBACK: PASS 7\n";
