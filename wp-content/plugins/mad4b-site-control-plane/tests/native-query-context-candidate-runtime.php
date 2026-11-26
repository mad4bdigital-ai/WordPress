<?php
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
require_once dirname(__DIR__).'/includes/class-mad4b-scp-native-query-context-candidate.php';
function qc_check($v,$n){if(!$v)throw new RuntimeException($n);echo 'PASS '.$n.PHP_EOL;}
$c='MAD4B_SCP_Native_Query_Context_Candidate';
qc_check($c::positive_ids(array('12',12,'15'))===array(12,15),'positive integer selector deduplicated');
foreach(array('',false,null,0,'0','12,15',array('12','invalid'),array('key'=>'12'),'-1','9999999999999999999999999') as $v)qc_check($c::positive_ids($v)===array(),'empty or malformed selector rejected');
$m=\Jet_Engine\Query_Builder\Manager::instance();
$q=clone $m->get_query_by_id(350);
$q->final_query=array('taxonomy'=>array('package_levels'),'include'=>'');
$old=$q->final_query;
$contract=array('350'=>array('sha256'=>$c::fingerprint($q),'argument'=>'include','taxonomy'=>'package_levels'));
qc_check(!$c::apply($q,array())&&$q->final_query===$old,'unselected query unchanged');
$wrong=$contract;$wrong['350']['sha256']=str_repeat('0',64);
qc_check(!$c::apply($q,$wrong)&&$q->final_query===$old,'stale fingerprint unchanged');
$q->cache_query=true;
qc_check(!$c::apply($q,$contract)&&$q->final_query===$old,'cache-enabled candidate excluded');
$q->cache_query=false;
qc_check($c::apply($q,$contract)&&$q->final_query['include']===array('not-found'),'native empty sentinel applied');
$q->final_query['include']=array('2354');
qc_check($c::apply($q,$contract)&&$q->final_query['include']===array('2354'),'valid selector preserved');
$q=clone $m->get_query_by_id(323);
$q->final_query=array('taxonomy'=>array('schudle-days-of-weak'),'object_ids'=>'','include'=>array(1));
$old=$q->final_query;
$contract=array('323'=>array('sha256'=>$c::fingerprint($q),'argument'=>'object_ids','taxonomy'=>'schudle-days-of-weak','strategy'=>'object_terms_include'));
qc_check(!$c::apply($q,$contract)&&$q->final_query===$old,'existing include never overwritten');
unset($q->final_query['include']);
qc_check($c::apply($q,$contract)&&!isset($q->final_query['object_ids'])&&$q->final_query['include']===array('not-found'),'empty relationship selector remains empty');
