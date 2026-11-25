<?php
// Original registration evidence helper; no WP or adapter execution.
define('ABSPATH',__DIR__);
class MAD4B_SCP_Capability_Descriptor_Registry {const CONSUMER_BINDING_CONTRACT='mad4b.capability-descriptor-consumer-binding.v1';const CONTRACT='mad4b.capability-descriptor.v2';const GENERATION_CONTRACT='mad4b.capability-generation-roots.v1';}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-server-registration-evidence.php';
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name."\n";}
$n='vendor/example';$binding=['contract'=>MAD4B_SCP_Capability_Descriptor_Registry::CONSUMER_BINDING_CONTRACT,'consumer'=>'servers','descriptor_contract'=>MAD4B_SCP_Capability_Descriptor_Registry::CONTRACT,'generation_contract'=>MAD4B_SCP_Capability_Descriptor_Registry::GENERATION_CONTRACT,'ability_name'=>$n,'execution_lane'=>'read','authorizing'=>false,'authority_snapshot_is_grant'=>false,'authority_revalidation_required'=>true,'input_schema_sha256'=>str_repeat('a',64),'classification_sha256'=>str_repeat('b',64),'descriptor_sha256'=>str_repeat('c',64),'generation_roots'=>['contract_root'=>str_repeat('d',64),'site_root'=>str_repeat('e',64)]];
$base=['registered'=>true,'materialized'=>true,'capability_descriptor_evidence'=>['bindings'=>[$n=>$binding]]];
$cls='MAD4B_SCP_Server_Registration_Evidence';
$observe=static function($record,$server='mad4b-chatgpt')use($cls,$n){return $cls::observe_ability_admission($n,[$server=>$record]);};
$r=$observe($base,'mad4b-read');ck($r['servers']['mad4b-read']['state']==='SERVER_CONSTRUCTION_ACCEPTED','construction differs from adapter inventory proof');
$r=$observe($base);ck($r['servers']['mad4b-chatgpt']['state']==='ADAPTER_INVENTORY_UNVERIFIED','bound without adapter proof remains unverified');
$actual=$base+['catalog_evidence'=>['observed'=>true,'ready'=>true,'actual_abilities'=>[$n]]];$r=$observe($actual);ck($r['servers']['mad4b-chatgpt']['state']==='ADAPTER_INVENTORY_VERIFIED','exact actual adapter inventory verified');
ck(!$r['tools_list_proven']&&!$r['tools_call_proven']&&!$r['authorizing']&&!$r['execution_performed'],'inventory is not protocol or execution acceptance');
$miss=$base+['catalog_evidence'=>['observed'=>true,'ready'=>false,'missing_abilities'=>[$n]]];ck($observe($miss)['servers']['mad4b-chatgpt']['state']==='NOT_IN_ADAPTER_INVENTORY','exact missing identity reported');
$partial=$base+['catalog_evidence'=>['observed'=>true,'ready'=>false,'actual_abilities'=>[$n]]];ck($observe($partial)['servers']['mad4b-chatgpt']['state']==='ADAPTER_INVENTORY_UNVERIFIED','partial inventory never passes');
$q=$actual;$q['capability_descriptor_evidence']['quarantined_abilities']=[$n];ck($observe($q)['servers']['mad4b-chatgpt']['state']==='DESCRIPTOR_QUARANTINED','quarantine overrides positive observations');
$q=$base;$q['capability_descriptor_evidence']=['bindings'=>[],'blockers'=>[$n.':descriptor_binding_unverified']];ck($observe($q)['servers']['mad4b-chatgpt']['state']==='DESCRIPTOR_QUARANTINED','exact blocker exposed');
$other=$q;$other['capability_descriptor_evidence']['blockers']=['vendor/example-other:descriptor_binding_unverified'];ck($observe($other)['state']==='NO_EXACT_ADMISSION_OBSERVED','no prefix identity collision');
$unmat=$actual;$unmat['materialized']=false;ck($observe($unmat)['servers']['mad4b-chatgpt']['state']==='DESCRIPTOR_BOUND_ONLY','unmaterialized surface not certified');
$mal=$actual;$mal['capability_descriptor_evidence']['bindings'][$n]['authorizing']=true;ck($observe($mal)['servers']['mad4b-chatgpt']['state']==='DESCRIPTOR_NOT_VERIFIED','malformed binding cannot pass');
$mal=$base;$mal['capability_descriptor_evidence']['bindings'][$n]['execution_lane']='write';ck($observe($mal,'mad4b-read')['servers']['mad4b-read']['state']==='DESCRIPTOR_NOT_VERIFIED','cross lane binding not admitted');
ck($cls::observe_ability_admission($n,[])['state']==='NO_EXACT_ADMISSION_OBSERVED','absent observation not interpreted as denial');
