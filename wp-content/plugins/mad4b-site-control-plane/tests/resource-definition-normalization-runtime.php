<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-portable-identity.php';
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-definition-normalization.php';
function nd_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function nd_snapshot($family,$profile,$rows){
    $items=array();
    foreach($rows as $row){
        $label=maybe_unserialize($row['labels']??array());
        $args=maybe_unserialize($row['args']??array());
        $items[]=MAD4B_SCP_Resource_Portable_Identity::project($family,array('id'=>(string)$row['id'],'slug'=>$row['slug']??'','name'=>$label['name']??$args['name']??'','subtype'=>$args['query_type']??'','definition_sha256'=>hash('sha256',serialize($row))));
    }
    $counts=array_count_values(array_filter(array_column($items,'candidate_key'),'is_string'));
    foreach($items as &$i)$i['state']=null===$i['candidate_key']?'unresolved':($counts[$i['candidate_key']]>1?'ambiguous':'unique_candidate');
    unset($i);
    $n=hash('sha256',serialize($rows));
    return array('contract'=>'mad4b.resource-portable-identity.v1','family'=>$family,'profile'=>$profile,'total'=>count($items),'items'=>$items,'next_offset'=>null,'native_snapshot_sha256'=>$n,'snapshot_sha256'=>hash('sha256',serialize(array($profile,$n,$items))));
}
function nd_profile($key){return array('site_uuid'=>$key,'origin'=>'https://'.$key.'.invalid','environment'=>'staging','profile_digest'=>hash('sha256',$key),'enrolled'=>true);}
$c='MAD4B_SCP_Resource_Definition_Normalization';$sp=nd_profile('source');$tp=nd_profile('target');
$a=array('id'=>'15','slug'=>'tours','status'=>'publish','labels'=>serialize(array('name'=>'Tours')),'args'=>serialize(array('public'=>true,'extension'=>array('b'=>1,'a'=>2))),'meta_fields'=>serialize(array(array('name'=>'title','type'=>'text','id'=>100),array('name'=>'tax','type'=>'taxonomy','taxonomy'=>'locations'))));
$b=$a;$b['id']='990';$b['args']=serialize(array('extension'=>array('a'=>2,'b'=>1),'public'=>true));
$taxa=array('id'=>'20','slug'=>'locations','labels'=>serialize(array('name'=>'Locations')),'args'=>serialize(array()));
$taxb=$taxa;$taxb['id']='80';
$deps=array(array(nd_snapshot('taxonomy',$sp,array($taxa)),nd_snapshot('taxonomy',$tp,array($taxb))));
$compare=static function($a,$b,$deps=array())use($c,$sp,$tp){return $c::compare(nd_snapshot('post_type',$sp,array($a)),nd_snapshot('post_type',$tp,array($b)),$a,$b,$deps);};
$r=$compare($a,$b,$deps);
nd_check(!is_wp_error($r)&&$r['projection_equal']&&!$r['semantic_equivalence_verified'],'root ID and associative key order normalized only as projection');
nd_check(($r['reference_states']['candidate_reference']??0)===2,'taxonomy reference paired across site scopes');
$r=$compare($a,$b);nd_check(!$r['projection_equal']&&$r['reference_states']['unresolved_reference']===2,'unresolved matching local values cannot imply equality');
$changed=$b;$args=maybe_unserialize($changed['args']);$args['extension']['a']=7;$changed['args']=serialize($args);
$r=$compare($a,$changed,$deps);nd_check(!$r['projection_equal']&&in_array(array('path'=>array('args','extension','a'),'state'=>'value_differs'),$r['difference_paths'],true),'unknown extension value difference retained');
$args['target_only']='keep';$changed['args']=serialize($args);$r=$compare($a,$changed,$deps);
nd_check(in_array(array('path'=>array('args','target_only'),'state'=>'target_only_preserve'),$r['difference_paths'],true),'target-only key preserved for review');
$changed=$b;$f=maybe_unserialize($changed['meta_fields']);$changed['meta_fields']=serialize(array_reverse($f));$r=$compare($a,$changed,$deps);nd_check(!$r['projection_equal']&&count($r['difference_paths'])>0,'field order significant');
$changed=$b;$f=maybe_unserialize($changed['meta_fields']);$f[0]['id']=500;$changed['meta_fields']=serialize($f);$r=$compare($a,$changed,$deps);nd_check(!$r['projection_equal'],'internal field IDs preserved without separate qualification');
$changed=$b;$args=maybe_unserialize($changed['args']);$args['public']='true';$changed['args']=serialize($args);$r=$compare($a,$changed,$deps);nd_check(!$r['projection_equal'],'boolean and string not silently equated');
$aq=$a;$f=maybe_unserialize($aq['meta_fields']);$f[]=array('name'=>'ref','type'=>'select','options_source'=>'query','query_id'=>'16');$aq['meta_fields']=serialize($f);$bq=$aq;$bq['id']='990';
$q=array('id'=>'16','slug'=>'','labels'=>serialize(array('name'=>'Query')),'args'=>serialize(array('query_type'=>'posts')));$q2=$q;$q2['id']='90';
$r=$compare($aq,$bq,array_merge($deps,array(array(nd_snapshot('query',$sp,array($q)),nd_snapshot('query',$tp,array($q2))))));
nd_check(!$r['projection_equal']&&$r['reference_states']['unresolved_reference']===2,'label-only query references remain unresolved even for identical numeric IDs');
$changed=$b;$changed['args']=serialize(array('__mad4b_reference_projection'=>array()));
nd_check(is_wp_error($compare($a,$changed,$deps)),'reserved projection marker rejected');
nd_check(is_wp_error($c::compare(nd_snapshot('post_type',$sp,array($a)),nd_snapshot('post_type',$tp,array($b)),$a,$changed,$deps)),'changed native preimage rejected');
$j=jet_engine();
$providers=array('post_type'=>$j->cpt->data,'taxonomy'=>$j->taxonomies->data,'options_page'=>$j->options_pages->data,
    'content_type'=>\Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager->data,
    'data_store'=>\Jet_Engine\Modules\Data_Stores\Module::instance()->data);
$pairs=array();$native_rows=array();$target_rows=array();
foreach($providers as $family=>$provider){
    $live=MAD4B_SCP_Resource_Portable_Identity::inventory(array('family'=>$family,'limit'=>200));
    if(is_wp_error($live)||$live['next_offset']!==null)throw new RuntimeException('live inventory unavailable '.$family);
    $native_rows[$family]=array_values($provider->get_raw());$target_rows[$family]=array();
    foreach($native_rows[$family] as $row){$r=$row;$r['id']='fixture_'.$row['id'];$target_rows[$family][]=$r;}
    $pairs[$family]=array($live,nd_snapshot($family,$tp,$target_rows[$family]));
}
nd_check(count($pairs)===5,'five native definition families observed');
$stats=array();
foreach($pairs as $family=>[$live,$fake]){
    $dependency_pairs=array_values(array_diff_key($pairs,array($family=>true)));
    $counts=array('compared'=>0,'projection_equal'=>0,'projection_differs'=>0,'reference_states'=>array());
    foreach($native_rows[$family] as $i=>$row){
        $r=$c::compare($live,$fake,$row,$target_rows[$family][$i],$dependency_pairs);
        if(is_wp_error($r))throw new RuntimeException($family.' '.$r->get_error_code());
        $counts['compared']++;$counts[$r['projection_equal']?'projection_equal':'projection_differs']++;
        foreach($r['reference_states'] as $k=>$v)$counts['reference_states'][$k]=($counts['reference_states'][$k]??0)+$v;
        if(!$r['projection_equal']&&!$r['difference_paths'])throw new RuntimeException('difference paths missing');
    }
    nd_check($counts['compared']===$live['total'],'all native '.$family.' definitions compared with synthetic target');
    $stats[$family]=$counts;
}
echo 'LIVE_FIXTURE_STATS='.wp_json_encode($stats).PHP_EOL;
