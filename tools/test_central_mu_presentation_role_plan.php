<?php
require __DIR__.'/central_mu_presentation_role_plan.php';
function verify($n,$v){if(!$v)throw new RuntimeException($n);echo "PASS ".$n.PHP_EOL;}
function node($id,$kind,$children=[],$settings=[]){return ['id'=>$id,'elType'=>$kind==='container'?'container':'widget','widgetType'=>$kind,'elements'=>$children,'settings'=>$settings];}
function states($doc){$out=[];foreach(mad4b_presentation_role_plan($doc) as $r)$out[$r['role']][]=$r['state'];return $out;}
$doc=['id'=>1,'post_type'=>'jet-engine','source_title'=>'Destination/Zone Terms Listing','elements'=>[node('85bc6bc','container')]];
$r=states($doc);verify('legacy card maps both native roles',$r['mad4b-role-destination-card']===['READY_TO_RECONCILE']&&$r['mad4b-role-listing-background']===['READY_TO_RECONCILE']);
$doc['source_title']='Unrelated copy';$r=states($doc);verify('same ID unrelated lineage is review',$r['mad4b-role-destination-card']===['REVIEW_LINEAGE']);
$doc['elements']=[node('123abcd','container',[],['css_classes'=>'existing mad4b-role-destination-card'])];$r=states($doc);verify('authored semantic class survives new element ID',$r['mad4b-role-destination-card']===['ALREADY_AUTHORED']);
$doc['elements']=[node('85bc6bc','container'),node('85bc6bc','container')];$r=states($doc);verify('duplicate local identity not admitted',$r['mad4b-role-listing-background']===['AMBIGUOUS','AMBIGUOUS']);
$doc['elements']=[node('95d1c9c','container',[node('3b68b75','jet-listing-dynamic-link'),node('402c8ca','jet-listing-dynamic-field')])];$r=states($doc);verify('scenic descendants preserve structural relation',$r['mad4b-role-scenic-title']===['READY_TO_RECONCILE']);
$doc['elements']=[node('95d1c9c','container'),node('3b68b75','jet-listing-dynamic-link'),node('402c8ca','jet-listing-dynamic-field')];$r=states($doc);verify('unrelated scenic widgets not admitted',$r['mad4b-role-scenic-title']===['REVIEW_LINEAGE']);
$doc['elements']=[node('e8501fc','heading')];verify('wrong native widget type excluded',states($doc)===[]);
