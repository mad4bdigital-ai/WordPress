<?php
/** The fixture environment and native writer below are test doubles.
 * This is a control-flow test, not a real vendor/database acceptance test. */
define('ABSPATH','/fixture-wp/');
define('MAD4B_JE_ISOLATED_FIXTURE',true);
require __DIR__.'/presentation-native-index-reconciliation-hermetic.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-native-index-fixture-executor.php';
function wp_using_ext_object_cache(){return $GLOBALS['external_cache']??false;}
function current_user_can($cap,$id=null){return $cap==='manage_options'?($GLOBALS['admin_allowed']??true):$id!==($GLOBALS['denied_post']??null);}
class TransactionDatabase extends SourceDatabase {
    public $postmeta='wp_postmeta',$prefix='fixture_',$database='resource_fixture',$in_transaction=false,$commands=[],$saved=[],$fail_commit=false;
    public function get_var($sql){
        if($sql==='SELECT DATABASE()')return $this->database;
        if($sql==='SELECT @@in_transaction')return $this->in_transaction?'1':'0';
        if(str_contains($sql,'information_schema.TABLES'))return 'InnoDB';
        return null;
    }
    public function query($sql){
        $this->commands[]=$sql;
        if($sql==='START TRANSACTION'){
            $this->saved=[$this->index,$this->full_index];$this->in_transaction=true;
        }elseif($sql==='COMMIT'){
            if($this->fail_commit)return false;
            $this->in_transaction=false;
        }elseif($sql==='ROLLBACK'&&$this->in_transaction){
            [$this->index,$this->full_index]=$this->saved;$this->in_transaction=false;
        }
        return true;
    }
}
class FixtureWriter extends Jet_Smart_Filters_Indexer_Manager {
    public $calls=[],$bad_readback=false;
    public function post_updated($id=null,$post=null){
        global $wpdb;
        $this->calls[]=$id;
        $wpdb->index=array_values(array_filter($wpdb->index,static fn($r)=>$r['item_id']!==$id));
        foreach($wpdb->source as $row)if($row['item_id']===$id)$wpdb->index[]=$row;
        foreach($wpdb->full_index as &$row){
            if($row['item_id']===$id&&$row['item_key']==='destinations'){
                $row['item_value']=$id===11?'21':'22';
                $row['item_value_num']=$row['item_value'].'.000000';
            }
            if($this->bad_readback&&$row['item_id']===$id&&$row['item_key']==='duration')$row['item_value_num']='99.000000';
        }
        unset($row);
    }
}
$executor=MAD4B_SCP_Native_Index_Fixture_Executor::class;
function fixture_reset(){
    global $wpdb,$manager,$row,$full;
    $wpdb=new TransactionDatabase;
    $manager=new FixtureWriter;
    $wpdb->scope=[['item_id'=>11],['item_id'=>12],['item_id'=>13]];
    $wpdb->source=[$row(11,21),$row(12,22)];
    $wpdb->index=[$row(12,21),$row(11,22)];
    $wpdb->full_index=[
        $full(11,'tax_query','destinations','22'),$full(12,'tax_query','destinations','21'),
        $full(11,'tax_query','tour-types','31'),$full(11,'meta_query','service_status','active'),
        $full(12,'meta_query','service_status','inactive'),$full(11,'meta_query','duration','0'),
        $full(12,'meta_query','duration','10')
    ];
}
fixture_reset();
$local=$c::plan_taxonomy($context,$budget);
$baseline=$c::qualify_full_object_scope($context,$local,$wide);
expect($baseline['state']==='FULL_OBJECT_SCOPE_PROJECTED','fixture preflight');
$r=$executor::execute_fixture($context,$local,$baseline,$wide);
expect($r['state']==='FIXTURE_VERIFIED'&&$r['processed']===2&&$manager->calls===[11,12],'only exact candidates sent to native writer double');
expect($wpdb->commands===['START TRANSACTION','COMMIT'],'successful verified transaction');
fixture_reset();
$manager->bad_readback=true;
$original=$wpdb->full_index;
$r=$executor::execute_fixture($context,$local,$baseline,$wide);
expect($r['state']==='READBACK_NOT_VERIFIED'&&!$r['verified']&&$wpdb->full_index===$original,'mismatched numeric readback rolled back');
expect($wpdb->commands===['START TRANSACTION','ROLLBACK'],'rollback on mismatch');
fixture_reset();
$stale=$baseline;$stale['revision']=str_repeat('a',64);
$r=$executor::execute_fixture($context,$local,$stale,$wide);
expect($r['state']==='STALE_PLAN'&&!$manager->calls,'stale plan never invokes native writer');
fixture_reset();
$GLOBALS['denied_post']=12;
$r=$executor::execute_fixture($context,$local,$baseline,$wide);
expect($r['state']==='OBJECT_NOT_EDITABLE'&&!$manager->calls,'all objects authorized before native writer');
unset($GLOBALS['denied_post']);
fixture_reset();
$wpdb->database='production';
$r=$executor::execute_fixture($context,$local,$baseline,$wide);
expect($r['state']==='FIXTURE_NOT_ADMITTED'&&!$manager->calls&&!$wpdb->commands,'production not admitted');
fixture_reset();
$wpdb->fail_commit=true;
$r=$executor::execute_fixture($context,$local,$baseline,$wide);
expect($r['state']==='COMMIT_UNCERTAIN'&&!$r['verified']&&end($wpdb->commands)==='ROLLBACK','commit failure does not claim success');
echo "PRESENTATION_NATIVE_INDEX_FIXTURE_EXECUTION: PASS mocked native writer, transaction, stale plan, readback and fixture isolation\n";
