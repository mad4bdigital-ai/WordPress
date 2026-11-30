<?php
/** Structural discovery of the real source class; no authority is exercised. */
define('ABSPATH',__DIR__.'/');
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__,2);
require dirname(__DIR__).'/includes/class-mad4b-company-native-recovery-discovery.php';
$c=MAD4B_Company_Native_Recovery_Discovery_V1::class;
$m=new ReflectionMethod($c,'operation');
ck($m->invoke(null)===null,'source absent means no discovery');
$d=new ReflectionMethod($c,'descriptor');
ck($d->invoke(null)===null,'missing source yields no descriptor');
ck($c::permission()===false,'missing company context denies read');
require $root.'/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-receipt-only-finalizer.php';
$source=MAD4B_Original_313_Receipt_Recovery_Finalizer_V1::class;
ck($m->invoke(null)===$source::OPERATION,'operation identity follows actual loaded source');
ck($source::status()['operational_ready']===false,'original source not enrolled in isolated process');
ck($c::permission()===false,'source presence does not confer read permission');

$row=$d->invoke(null);$def=$row['definition'];
ck($row['name']==='mad4b/'.str_replace('.','-',$source::OPERATION).'-status','ability identity derived from native operation');
ck($def['meta']['annotations']['readonly']===true&&$def['meta']['mcp']['surface']==='read'&&$def['meta']['mcp']['public']===false,'private read descriptor');
ck($def['permission_callback']===[$c,'permission']&&$def['execute_callback']===[$c,'status'],'original permission and status callbacks bound');
ck($def['input_schema']['additionalProperties']===false,'no caller provided operation or target accepted');

$catalog=new ReflectionMethod($c,'catalog_descriptor');
ck($catalog->invoke(null)===null,'catalog absent means no catalog descriptor');
require $root.'/mad4b-site-control-plane/includes/class-mad4b-scp-progressive-operation-discovery.php';
$disc=MAD4B_SCP_Progressive_Operation_Discovery::class;
$spec=$catalog->invoke(null)['definition'];
ck($spec['input_schema']['properties']['group_by']['enum']===$disc::facet_fields(),'group schema uses actual core facets');
ck(array_keys($spec['input_schema']['properties']['filters']['properties'])===$disc::facet_fields(),'filters dynamically use actual core facets');
ck($spec['meta']['annotations']['readonly']===true&&$spec['permission_callback']===[$c,'permission'],'native catalog remains private read');
ck($disc::native_operation_catalog()['state']==='SOURCE_PERMISSION_REQUIRED','core catalog accessor denies missing admin context');
ck($spec['input_schema']['properties']['catalog_scope']['enum']===['native','release','resource'],'release and resource scopes derive from available core method');
