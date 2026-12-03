<?php
namespace {
    if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
    define('ABSPATH',__DIR__.'/');
    class WP_Hook {public $callbacks=[];}
    class Jet_Engine_Base_DB {public function table(){return 'fixture_custom';}}
    function jet_engine(){return new \stdClass();}
    function ck($ok,$name){if(!$ok)throw new \RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
}
namespace Jet_Engine\CPT\Custom_Tables {
    class DB extends \Jet_Engine_Base_DB {}
    class Meta_Storage {
        public $object_type='post',$object_slug='fixture_tours',$fields=['field_b','field_a'],$db;
        function __construct(){$this->db=new DB();}
        function callback(){return function(){throw new \RuntimeException('Hook must not be invoked');};}
    }
}
namespace {
    require dirname(__DIR__).'/includes/class-mad4b-scp-resource-registry.php';
    $fn=new ReflectionMethod(MAD4B_SCP_Resource_Registry::class,'instance_targets');
    if(PHP_VERSION_ID<80100)$fn->setAccessible(true);
    $a=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage();$b=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage();
    function hooks($get,$update){
        $GLOBALS['wp_filter']=[];
        foreach(['get'=>$get,'update'=>$update] as $verb=>$owners){
            if($owners===null)continue;
            $h=new WP_Hook();foreach($owners as $owner)$h->callbacks[10][]=['function'=>$owner->callback()];
            $GLOBALS['wp_filter'][$verb.'_post_metadata']=$h;
        }
    }
    function inspect($fn){$rows=[];$r=$fn->invoke(null,['provider'=>'jetengine','family'=>'post_type'],static function($table,$role,$selector)use(&$rows){$rows[]=['table'=>$table,'role'=>$role,'selector'=>$selector];});return [$r,$rows];}
    hooks([$a],[$a]);[$r,$rows]=inspect($fn);$o=$rows[0]['selector']['binding_observation'];
    ck($r['instances']===1&&$rows[0]['table']==='fixture_custom'&&$o['state']==='MATCHING_NATIVE_OWNER_FIELD_DECLARATION','Exact native table and matching owner declaration observed');
    ck($o['field_count']===2&&$o['fields_sha256']===hash('sha256',serialize(['field_a'=>true,'field_b'=>true])),'Field fingerprint matches original physical reader field set');
    ck(!$o['physical_row_verified']&&!$o['field_routing_verified']&&!$o['authorizing']&&!isset($o['fields']),'Declaration not physical row or authority proof');
    $a->fields=['field_a','field_b'];[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']===$o,'Order independent field set');
    $a->fields=['field_a','field_c'];[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']['fields_sha256']!==$o['fields_sha256'],'Field-set drift detected');
    $a->fields=['field_a','field_a'];[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']['state']==='FIELD_DECLARATION_UNCONFIRMED','Duplicate fields not accepted');
    $a->fields=['object_ID'];[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']['state']==='FIELD_DECLARATION_UNCONFIRMED','Reserved column excluded');
    foreach([[], ['field_a', 7], ['field-a'], [str_repeat('a',65)], array_map(static function($n){return 'field_'.$n;},range(1,199))] as $invalid){
        $a->fields=$invalid;[, $rows]=inspect($fn);$ob=$rows[0]['selector']['binding_observation'];
        ck($ob['state']==='FIELD_DECLARATION_UNCONFIRMED'&&$ob['field_count']===null&&$ob['fields_sha256']===null&&!$ob['authorizing'],'Malformed or over-budget field declaration remains unconfirmed');
    }
    $a->fields=['field_a'];hooks(null,[$a]);[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']['state']==='READ_WRITE_OWNER_UNCONFIRMED','Update-only candidate preserved but not matched');
    hooks([$b],[$a]);[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']['state']==='READ_WRITE_OWNER_UNCONFIRMED','Different read/write owners not matched');
    hooks([$a,$b],[$a]);[, $rows]=inspect($fn);ck($rows[0]['selector']['binding_observation']['state']==='READ_WRITE_OWNER_UNCONFIRMED','Ambiguous read owner not matched');
    hooks([$a],[$a,$b]);[, $rows]=inspect($fn);ck(count($rows)===2&&$rows[0]['selector']['binding_observation']['state']==='READ_WRITE_OWNER_UNCONFIRMED'&&$rows[1]['selector']['binding_observation']['state']==='READ_WRITE_OWNER_UNCONFIRMED','Ambiguous write owners retained only as candidates');
}
