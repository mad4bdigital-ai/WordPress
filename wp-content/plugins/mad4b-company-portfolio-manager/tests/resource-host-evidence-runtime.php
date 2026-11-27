<?php
/** Pure historical projection tests, no WordPress boot or live file import. */
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/class-mad4b-company-resource-host-evidence.php';
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-progressive-operation-discovery.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$c=MAD4B_Company_Resource_Host_Evidence::class;
function canon($v){if(is_object($v)){$a=get_object_vars($v);ksort($a,SORT_STRING);foreach($a as &$x)$x=canon($x);unset($x);return (object)$a;}if(is_array($v))return array_map('canon',$v);return $v;}
function dg($v){return hash('sha256',json_encode(canon($v),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
$id=['company'=>'fixture-source','environment'=>'staging','origin'=>'https://source.invalid','site_uuid'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
$target=['company'=>'fixture-target','environment'=>'production','origin'=>'https://target.invalid','site_uuid'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];
$registry=['fixture-source:staging'=>$id,'fixture-target:production'=>$target];
$s=(object)['contract'=>'mad4b.unified-resource-evidence-summary.v1','source_commit'=>str_repeat('a',40),'source_identity'=>(object)$id,'read_only'=>true,
    'original_review_sha256'=>str_repeat('b',64),'fresh_live_observation'=>false,'single_cross_resource_snapshot_verified'=>false,
    'complete_reconciliation_verified'=>false,'authorizing'=>false,'mutation_performed'=>false,
    'environments'=>[(object)['environment_key'=>'fixture-source:staging','target'=>(object)$id,'authorizing'=>false,'resource_state'=>'SOURCE_REFERENCE','schema_state'=>'SOURCE_REFERENCE','definition_families'=>[]],
    (object)['environment_key'=>'fixture-target:production','target'=>(object)$target,'authorizing'=>false,'resource_state'=>'COMPARED_PARTIAL','schema_state'=>'NOT_OBSERVED',
    'definition_families'=>[(object)['observed_family'=>'unclassified:glossary','state'=>'OBSERVED','catalog_family_binding_verified'=>false,'candidate_count'=>0]]]]];
$s->summary_sha256=dg($s);
$d=(object)['contract'=>'mad4b.host-resource-evidence-observation.v1','state'=>'HISTORICAL_REVIEW_PREPARED','authorizing'=>false,'execution_performed'=>false,
    'fresh_live_observation'=>false,'published'=>false,'prepared_at'=>time(),'development_head'=>str_repeat('c',40),
    'evidence_source_commit'=>$s->source_commit,'source_generation_matches'=>false,'registry_sha256'=>dg((object)array_map(static fn($r)=>(object)$r,$registry)),'summary'=>$s];
$r=$c::project(json_encode($d),$registry);
ck($r['state']==='HISTORICAL_REVIEW_OBSERVED'&&count($r['rows'])===3,'valid bound historical report');
$disc=MAD4B_SCP_Progressive_Operation_Discovery::class;
$q=$disc::select(['operations'=>$r['rows']],'',null,0,['company'=>'fixture-target','resource_kind'=>'unclassified:glossary']);
ck($q['match_count']===1&&$q['auto_selection']===null,'historical family searchable without dispatch or alias guess');
ck(!$q['results'][0]['evidence_summary']['catalog_family_binding_verified'],'unclassified identity remains unresolved');
ck($c::project(json_encode($d),['fixture-source:staging'=>$id])['rows']===[],'fleet identity change rejected');
$target['site_uuid']='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
ck($c::project(json_encode($d),['fixture-source:staging'=>$id,'fixture-target:production'=>$target])['rows']===[],'target UUID change rejected');
$d->summary->environments[1]->definition_families[0]->candidate_count=9;
ck($c::project(json_encode($d),$registry)['rows']===[],'tampered summary rejected');
ck($c::observe()['rows']===[],'missing original permission context rejected');
$e=$d->summary->environments[1];$e->definition_families[0]->candidate_count=0;
$e->schema_state='TARGET_METADATA_ONLY';
$e->database_metadata_summary=(object)['operation'=>'database.schema.inventory.read',
    'reader'=>'cross_ssh_wpcli','table_count'=>12,'provider_observation_sha256'=>str_repeat('d',64),
    'observation_sha256'=>str_repeat('e',64),'native_sql_endpoint_verified'=>false,
    'backup_execution_ready'=>false,'execution_authorized'=>false];
unset($d->summary->summary_sha256);$d->summary->summary_sha256=dg($d->summary);
$r=$c::project(json_encode($d),$registry);
ck($r['state']==='HISTORICAL_REVIEW_OBSERVED','database metadata accepted as historical evidence');
$q=$disc::select(['operations'=>$r['rows']],'',null,0,['company'=>'fixture-target','environment'=>'production']);
$env=array_values(array_filter($q['results'],static fn($x)=>$x['kind']==='historical_environment_evidence'))[0];
ck($env['evidence_summary']['database_metadata_summary']['table_count']===12&&!$env['available']&&!$env['authorizing'],'database metadata searchable without execution');
$e->database_metadata_summary->execution_authorized=true;
unset($d->summary->summary_sha256);$d->summary->summary_sha256=dg($d->summary);
ck($c::project(json_encode($d),$registry)['rows']===[],'authorizing metadata rejected even with matching digest');
if(isset($argv[1])){
    $raw=file_get_contents($argv[1]);$record=json_decode($raw,true);
    $registry=array_column($record['summary']['environments'],'target','environment_key');
    $r=$c::project($raw,$registry);
    ck($r['state']==='HISTORICAL_REVIEW_OBSERVED','prepared real report digest accepted in isolated parser');
    $env=array_filter($r['rows'],fn($x)=>$x['kind']==='historical_environment_evidence');
    $family=array_filter($r['rows'],fn($x)=>$x['kind']==='historical_definition_evidence');
    ck(count($env)===7&&count($family)===13,'real report seven environment and thirteen definition rows');
    $q=$disc::select(['operations'=>$r['rows']],'',null,0,['company'=>'wayfatours','environment'=>'production']);
    ck($q['match_count']===14,'real target filter covers summary and thirteen definitions');
    foreach($r['rows'] as $row)if($row['authorizing']||$row['available']||!$row['discovery_only'])throw new RuntimeException('unexpected admission');
    ck(true,'all historical rows nonexecuting');
}

$e->database_metadata_summary->execution_authorized=false;
$e->reader_coverage_summary=(object)['operation'=>'wordpress.resource.inventory.read','state'=>'ORIGINAL_PINNED_RESOURCE_READ',
 'local_database_binding_observed'=>false,'coverage_sha256'=>str_repeat('f',64),'host_authority_required_globally'=>false,
 'operation_specific_admission_required'=>true,'authorizing'=>false];
unset($d->summary->summary_sha256);$d->summary->summary_sha256=dg($d->summary);
$r=$c::project(json_encode($d),$registry);
ck($r['state']==='HISTORICAL_REVIEW_OBSERVED','read provider coverage projected');
$q=$disc::select(['operations'=>$r['rows']],'',null,0,['company'=>'fixture-target','environment'=>'production']);
$env=array_values(array_filter($q['results'],static fn($x)=>$x['kind']==='historical_environment_evidence'))[0];
ck($env['evidence_summary']['reader_coverage_summary']['state']==='ORIGINAL_PINNED_RESOURCE_READ'&&!$env['available']&&!$env['authorizing'],'reader state visible without new admission');
$e->reader_coverage_summary->authorizing=true;
unset($d->summary->summary_sha256);$d->summary->summary_sha256=dg($d->summary);
ck($c::project(json_encode($d),$registry)['rows']===[],'authorizing reader coverage rejected');
