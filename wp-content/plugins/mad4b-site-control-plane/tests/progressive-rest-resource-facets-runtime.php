<?php
/** Real source REST declarations with isolated WordPress registration fixtures. */
define('ABSPATH',__DIR__);
class WP_Error {public function __construct(...$args){}}
class WP_REST_Server {const READABLE='GET';const CREATABLE='POST';}
class MAD4B_SCP_Operation_Registry {public static function status(){return ['operations'=>[]];}}
function add_action($tag,$callback,$priority=10){$GLOBALS['hooks'][$tag][]=$callback;}
function register_rest_route($namespace,$route,$args){
    $args['methods']=array_fill_keys(explode(',',$args['methods']),true);
    $args['show_in_index']=true;
    $GLOBALS['routes']['/'.$namespace.$route][]=$args;
    $GLOBALS['namespaces'][$namespace]=$namespace;
}
function rest_get_server(){return new class {
    public function get_routes(){return $GLOBALS['routes'];}
    public function get_namespaces(){return array_values($GLOBALS['namespaces']);}
};}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
require dirname(__DIR__).'/includes/class-mad4b-scp-progressive-operation-discovery.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-site-lifecycle-rest.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-company-migration-decisions.php';
MAD4B_SCP_Site_Lifecycle_REST::routes();
foreach($GLOBALS['hooks']['rest_api_init'] as $fn)$fn();
$base=MAD4B_SCP_Progressive_Operation_Discovery::catalog();
$c=MAD4B_SCP_Progressive_Operation_Discovery::class;
$catalog=$c::federated_catalog($base);
ck($catalog['source_coverage']['rest_routes']['count']===9,'nine original lifecycle and migration route declarations');
$groups=$c::select($catalog,'',null,0,['source'=>'rest_routes'],'rest_resource');
ck($groups['group_count']===2,'two independently discovered route resources');
$counts=array_column($groups['results'],'operation_count','group');
ck($counts===['company-migration-decisions'=>2,'site-lifecycle'=>7],'resource counts from original registration');
foreach($groups['results'] as $g){$d=$c::select($catalog,'',null,0,$g['drilldown_filters'],'',[],$g['drilldown_primary_filters']);ck($d['match_count']===$g['operation_count'],'resource drilldown matches count');}
$write=$c::select($catalog,'',null,0,['rest_namespace'=>'mad4b/v1','rest_resource'=>'site-lifecycle','rest_method'=>'POST','rest_leaf'=>'reenroll-staging']);
ck($write['match_count']===1&&$write['auto_selection']===null,'write declaration is not auto selected');
$r=$write['results'][0];ck(!$r['available']&&!$r['permission_evaluated']&&!$r['callbacks_executed']&&$r['executor']==='','no permission or callback invocation');
register_rest_route('fixture/v1','/other/(?P<id>[0-9]+)/run',['methods'=>'GET']);
register_rest_route('fixture/v1/deep','/new/status',['methods'=>'GET']);
$GLOBALS['routes']['/unknown/v1/path/status']=[['show_in_index'=>true,'methods'=>['GET'=>true]]];
$GLOBALS['routes']['/fixture/v1/hidden']=[['show_in_index'=>false,'methods'=>['GET'=>true]]];
$catalog=$c::federated_catalog($base);
$regex=$c::select($catalog,'',null,0,['rest_namespace'=>'fixture/v1','rest_resource'=>'other']);
ck($regex['match_count']===1&&$regex['results'][0]['classification']['rest_leaf']==='unclassified','regex route retained without leaf guess');
$deep=$c::select($catalog,'',null,0,['rest_namespace'=>'fixture/v1/deep','rest_resource'=>'new','rest_leaf'=>'status']);ck($deep['match_count']===1,'longest registered namespace wins');
$unknown=$c::select($catalog,'',null,0,['source'=>'rest_routes','rest_namespace'=>'unclassified']);ck($unknown['match_count']===1&&$unknown['results'][0]['classification']['rest_resource']==='unclassified','unknown namespace remains unclassified');
ck($c::select($catalog,'',null,0,['rest_resource'=>'hidden'])['match_count']===0,'non-indexed route remains excluded');

$exact=$c::select($catalog,'',null,0,['source'=>'rest_routes'],'',[],[],'/mad4b/v1/site-lifecycle/status');
ck($exact['match_count']===1&&$exact['auto_selection']===null,'exact original REST path lookup, no selection');
ck($c::select($catalog,'',null,0,[],'',[],[],'/mad4b/v1/site-lifecycle')['match_count']===0,'no prefix equivalence');
$native=$c::native_host_rows(['contract'=>'mad4b.native-host-catalog-observation.v1','authorizing'=>false,'execution_performed'=>false,'observed_at'=>time(),'operations'=>[['operation_id'=>'fixture.native.read','provider'=>'fixture','version'=>1]],'count'=>1,'state'=>'OBSERVED_FIRST_PARTY_REGISTRY']);
ck($native['state']==='OBSERVED_FIRST_PARTY_REGISTRY','native observation fixture valid');
$native_catalog=['operations'=>$native['rows']];
$n=$c::select($native_catalog,'',null,0,[],'',[],[],'fixture.native.read');
ck($n['match_count']===1&&$n['auto_selection']===null&&!$n['results'][0]['available'],'exact native identity is descriptive');
$native_catalog['operations'][]=['id'=>'other:fixture.native.read','source_identity'=>'fixture.native.read','discovery_only'=>true];
$n=$c::select($native_catalog,'',null,0,[],'',[],[],'fixture.native.read');
ck($n['match_count']===2&&$n['ambiguous_selection_rejected']&&$n['auto_selection']===null,'shared identity across surfaces not equivalence');
