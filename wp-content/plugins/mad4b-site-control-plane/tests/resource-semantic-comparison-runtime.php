<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-portable-identity.php';
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-semantic-comparison.php';
function sc_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function sc_snapshot($family,$site,$rows){
    $p=array('site_uuid'=>$site,'origin'=>'https://'.$site.'.invalid','environment'=>'staging','profile_digest'=>hash('sha256',$site),'enrolled'=>true);
    $n=hash('sha256',serialize($rows));
    return array('contract'=>'mad4b.resource-portable-identity.v1','family'=>$family,'profile'=>$p,'total'=>count($rows),'items'=>$rows,'next_offset'=>null,'native_snapshot_sha256'=>$n,'snapshot_sha256'=>hash('sha256',serialize(array($p,$n,$rows))));
}
function sc_row($family,$id,$slug,$name='',$lang=null,$subtype=''){
    return MAD4B_SCP_Resource_Portable_Identity::project($family,array('id'=>$id,'slug'=>$slug,'name'=>$name,'subtype'=>$subtype,'definition_sha256'=>hash('sha256',$id)),$lang);
}
$c='MAD4B_SCP_Resource_Semantic_Comparison';
$a=sc_snapshot('post_type','source',array(sc_row('post_type','15','tours'),sc_row('post_type','20','rates'),sc_row('post_type','30','source-only'),sc_row('post_type','31','ambiguous'),sc_row('post_type','32','ambiguous'),sc_row('post_type','33','')));
$b=sc_snapshot('post_type','target',array(sc_row('post_type','90','tours'),sc_row('post_type','95','rates'),sc_row('post_type','15','target-only'),sc_row('post_type','96','ambiguous')));
$r=$c::compare($a,$b);
sc_check(!is_wp_error($r)&&!$r['authorizing'],'advisory comparison');
sc_check($r['candidate_pairs']===array('post_type:15'=>'post_type:90','post_type:20'=>'post_type:95')||$r['candidate_pairs']===array('post_type:20'=>'post_type:95','post_type:15'=>'post_type:90'),'different local IDs paired by slug');
sc_check($r['counts']['ambiguous']===1&&$r['counts']['source_only_review']===1&&$r['counts']['target_only_preserve']===1&&$r['source_unresolved']===array('33'),'collision and scope-only classification');
sc_check(!in_array('post_type:15',$r['candidate_pairs'],true),'same numeric ID never forces a match');
$q1=sc_snapshot('query','source',array(sc_row('query','4','','Tour query',null,'posts')));
$q2=sc_snapshot('query','target',array(sc_row('query','44','','Tour query',null,'posts')));
$q=$c::compare($q1,$q2);
sc_check(!is_wp_error($q)&&$q['counts']['label_match_review']===1&&!$q['candidate_pairs'],'label matches cannot rebind automatically');
$l1=sc_snapshot('listing','source',array(sc_row('listing','6','tour','Tour','en','listing'),sc_row('listing','7','tour','Tour','es','listing')));
$l2=sc_snapshot('listing','target',array(sc_row('listing','60','tour','Tour','es','listing'),sc_row('listing','70','tour','Tour','en','listing')));
$l=$c::compare($l1,$l2);
sc_check($l['candidate_pairs']['listing:6']==='listing:70'&&$l['candidate_pairs']['listing:7']==='listing:60','translation-specific reference candidates');
$preview=$c::reference_preview(array(array('from'=>'listing:6','to'=>'post_type:15','path'=>'source'),array('from'=>'listing:7','to'=>'query:4','path'=>'query_id')),array($r,$q,$l));
sc_check($preview['counts']===array('candidate_rebind_review'=>1,'unresolved_rebind'=>1),'only resolved candidate endpoints translated');
sc_check($preview['references'][0]['target_from']==='listing:70'&&$preview['references'][0]['target_to']==='post_type:90'&&!$preview['execution_ready'],'preview exact target IDs and non-authorizing');
$changed=$a;$changed['items'][0]['local_id']='999';
sc_check(is_wp_error($c::compare($changed,$b)),'tampered snapshot rejected');
$partial=$a;array_pop($partial['items']);
sc_check(is_wp_error($c::compare($partial,$b)),'partial snapshot rejected');
$dup=sc_snapshot('post_type','source',array(sc_row('post_type','15','tours'),sc_row('post_type','15','rates')));
sc_check(is_wp_error($c::compare($dup,$b)),'duplicate local identity rejected');
sc_check(is_wp_error($c::compare($a,$a)),'same site rejected');
sc_check(is_wp_error($c::compare($a,$l2)),'mixed resource family rejected');
$other=$c::compare($a,sc_snapshot('post_type','other',array(sc_row('post_type','120','tours'))));
sc_check(is_wp_error($c::reference_preview(array(),array($r,$other))),'mixed target profile rejected');
sc_check(is_wp_error($c::reference_preview(array(),array($r,$r))),'duplicate mapping rejected');
$live=MAD4B_SCP_Resource_Portable_Identity::inventory(array('family'=>'post_type','limit'=>200));
sc_check(!is_wp_error($live)&&$live['next_offset']===null,'native source snapshot available');
$fixture_rows=array();foreach($live['items'] as $i){$i['local_id']='fixture_'.$i['local_id'];$fixture_rows[]=$i;}
$fixture=sc_snapshot('post_type','fixture-target',$fixture_rows);
$live_cmp=$c::compare($live,$fixture);
sc_check(!is_wp_error($live_cmp)&&count($live_cmp['candidate_pairs'])===$live['total'],'real source snapshot compared with synthetic ID remapping');
echo 'SOURCE_FIXTURE_PAIRS='.count($live_cmp['candidate_pairs']).PHP_EOL;
