<?php
/** Offline test of the installed vendor endpoint using only synthetic state.
 * No WP bootstrap, DB, live request, actual option values, or live edit.
 * Pass an exact trusted copy of JetEngine edit-options-page.php.
 */
define('ABSPATH','/fixture/');
class Jet_Engine_Base_API_Endpoint {}
class FixtureRequest {
    public function __construct(private array $params){}
    public function get_params(){return $this->params;}
}
class FixtureData {
    public array $request=[];
    public int $edits=0;
    public function set_request($r){$this->request=$r;}
    public function edit_item($redirect){$this->edits++;return true;}
}
function jet_engine(){return $GLOBALS['fixture_jet'];}
function rest_ensure_response($r){return $r;}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['allowed'];}
function get_option($key,$default=false){$GLOBALS['reads'][]=$key;return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value){$GLOBALS['writes'][]=$key;$GLOBALS['options'][$key]=$value;}
function delete_option($key){$GLOBALS['deletes'][]=$key;unset($GLOBALS['options'][$key]);}
function wp_list_pluck($a,$key){return array_column($a,$key);}
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$path=$argv[1]??'';
if(!is_file($path)||basename($path)!=='edit-options-page.php')exit(2);
$hash=hash_file('sha256',$path);
echo 'VENDOR_SHA256='.$hash.PHP_EOL;
require $path;
$data=new FixtureData();
$manager=new class($data){
    public function __construct(public FixtureData $data){}
    public function get_notices(){return [];}
};
$GLOBALS['fixture_jet']=(object)['options_pages'=>$manager];
$GLOBALS['options']=['fixture-old_zero'=>'0','fixture-old_repeater'=>[['price'=>0]],'fixture-old_unregistered'=>'keep'];
$initial=$GLOBALS['options'];
$GLOBALS['reads']=$GLOBALS['writes']=$GLOBALS['deletes']=[];
$endpoint=new Jet_Engine_Rest_Edit_Options_Page();
$request=new FixtureRequest([
    'id'=>1,'initial_storage_type'=>'separate_with_prefix','update_options'=>'update_and_delete',
    'general_settings'=>['slug'=>'fixture-new','name'=>'Fixture','storage_type'=>'separate','option_prefix'=>true],
    'fields'=>[['object_type'=>'field','type'=>'text','name'=>'zero'],
               ['object_type'=>'field','type'=>'repeater','name'=>'repeater']]
]);
$GLOBALS['allowed']=false;
ck($endpoint->permission_callback($request)===false,'original_permission_denied');
$GLOBALS['allowed']=true;
ck($endpoint->permission_callback($request)===true,'original_permission_required');
$result=$endpoint->callback($request);
ck(($result['success']??false)===true&&$data->edits===1,'native_definition_edit_reported_success');
ck($data->request['slug']==='fixture-new','new_slug_sent_to_definition_writer');
ck($GLOBALS['options']===$initial,'old_values_remain_unchanged');
ck(!$GLOBALS['reads']&&!$GLOBALS['writes']&&!$GLOBALS['deletes'],'same_storage_type_skips_value_migration');
ck(!array_key_exists('fixture-new_zero',$GLOBALS['options']),'new_prefix_not_populated');
ck(!array_key_exists('fixture-new_repeater',$GLOBALS['options']),'repeater_not_migrated_by_slug_edit');
echo "RESULT=VENDOR_SLUG_CHANGE_REQUIRES_SEPARATE_MIGRATION\n";
