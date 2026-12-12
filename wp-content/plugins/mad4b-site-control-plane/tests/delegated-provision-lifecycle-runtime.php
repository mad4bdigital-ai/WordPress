<?php
/** In-memory fixture; no real registry, grants or site writes. */
define('ABSPATH',__DIR__);
class WP_Error {
    public string $code;
    public string $message;
    public function __construct(string $code, string $message='') {
        $this->code = $code;
        $this->message = $message;
    }
    public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function get_current_user_id(){return $GLOBALS['uid'];}
function get_userdata($id){return in_array($id,[7,8],true)?(object)['ID'=>$id]:false;}
function user_can($u,$cap){return $cap==='read' || ($cap==='edit_posts' && $GLOBALS['can_edit']);}
class MAD4B_SCP_Site_Profile {static function origin_enrolled(){return true;}}
class MAD4B_SCP_Schema {static function is_ready(){return true;}}
class MAD4B_SCP_Environment {static function effective(){return $GLOBALS['env'];}}
class MAD4B_SCP_Policy {
 static function can_connect_user($id){return in_array($id,[7,8],true);}
 static function mutation_gate_status(){return $GLOBALS['gate'];}
}
class MAD4B_SCP_OAuth_Resource_Bridge {
 static function verified_bearer_active(){return $GLOBALS['authenticated'];}
 static function verified_bearer_has_scope($s){return in_array($s,$GLOBALS['scopes'],true);}
}
class MAD4B_SCP_OAuth_Subject_User_Bridge {static function mapped_context(){return $GLOBALS['identity'];}}
class MAD4B_SCP_Servers {
 static function provider_for_ability($server,$name){
  return $server!==($GLOBALS['missing_mount']??null)&&in_array($server,['mad4b-content','mad4b-write'],true)&&$name==='mad4b/content-apply-bundle'?'core':null;
 }
}
class MAD4B_SCP_Agent_Registry {
 static $agents=[],$subjects=[],$grants=[],$writes=0;
 static function reset(){self::$agents=self::$subjects=self::$grants=[];self::$writes=0;}
 static function subject_binding($type,$fp){return self::$subjects[$fp]??null;}
 static function resolve_agent($identity){
  $s=self::$subjects[$identity['subject_fingerprint']]??null;
  if(!$s || $s['status']!=='enabled') return new WP_Error('unbound');
  foreach(self::$agents as $a) if($a['id']===$s['agent_id'] && $a['status']==='enabled')return $a;
  return new WP_Error('unbound');
 }
 static function get_agent_by_slug($slug){return self::$agents[$slug]??null;}
 static function create_agent($a){
  self::$writes++;$a['id']=count(self::$agents)+1;$a['public_id']='fixture-'.$a['id'];$a['revision']=1;
  self::$agents[$a['slug']]=$a;return $a;
 }
 static function grants_for_agent($id,$server){return self::$grants[$id][$server]??[];}
 static function grant_ability($public,$server,$ability,$provider,$constraints,$effect,$env){
  foreach(self::$agents as $a) if($a['public_id']===$public){
   self::$writes++;self::$grants[$a['id']][$server][]=['ability_name'=>$ability,'provider'=>$provider,'effect'=>$effect,'environment'=>$env];return true;
  }
  throw new RuntimeException('wrong grant target');
 }
 static function update_agent($public,$changes,$rev){
  foreach(self::$agents as $key=>$a)if($a['public_id']===$public && $a['revision']===$rev){
   self::$writes++;self::$agents[$key]=array_replace($a,$changes,['revision'=>$rev+1]);return self::$agents[$key];
  }
  throw new RuntimeException('wrong update target');
 }
 static function bind_subject($public,$type,$fp,$label){
  if(isset(self::$subjects[$fp]))throw new RuntimeException('subject transfer attempted');
  foreach(self::$agents as $a) if($a['public_id']===$public){
   self::$writes++;self::$subjects[$fp]=['status'=>'enabled','agent_id'=>$a['id']];return true;
  }
  throw new RuntimeException('wrong subject target');
 }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
function user_identity($id,$suffix=''){
 $GLOBALS['uid']=$id;
 return $GLOBALS['identity']=['authenticated'=>true,'wp_user_id'=>$id,'subject_type'=>'oauth','auth_method'=>'oauth2_bearer','origin'=>'mcp','subject_fingerprint'=>hash('sha256',"fixture:$id:$suffix"),'token_scopes'=>['mad4b:read','mad4b:write']];
}
function init_env($env){
 MAD4B_SCP_Agent_Registry::reset();$GLOBALS['missing_mount']=null;$GLOBALS['env']=$env;$GLOBALS['authenticated']=true;$GLOBALS['can_edit']=true;$GLOBALS['scopes']=['mad4b:read','mad4b:write'];
 $GLOBALS['gate']=['environment'=>$env,'effective'=>true,'site_profile_configured'=>true,'site_profile_governed_write_ready'=>true,'explicit_kill_switch'=>false,'production_mutation_enabled'=>true,'production_auto_enable'=>true];
}
function ck($v,$msg){if(!$v)throw new RuntimeException($msg);}
function denied($identity,$code){
 $before=MAD4B_SCP_Agent_Registry::$writes;
 $r=MAD4B_SCP_Delegation_Mode::ensure_content_actor($identity);
 ck(is_wp_error($r)&&$r->get_error_code()===$code&&MAD4B_SCP_Agent_Registry::$writes===$before,'denial: '.$code);
}
$n=0;
foreach(['local','development','staging','production'] as $env){
 init_env($env);$i=user_identity(7);
 $a=MAD4B_SCP_Delegation_Mode::ensure_content_actor($i);
 ck(is_array($a)&&$a['wp_user_id']===7&&$a['environment']===$env&&$a['status']==='enabled','first enrollment');$n++;
 ck(count(MAD4B_SCP_Agent_Registry::$grants[$a['id']])===2,'two scoped mounts');$n++;
 $before=MAD4B_SCP_Agent_Registry::$writes;
 ck(MAD4B_SCP_Delegation_Mode::ensure_content_actor($i)===$a&&MAD4B_SCP_Agent_Registry::$writes===$before,'idempotent reuse');$n++;
 $j=user_identity(8);$b=MAD4B_SCP_Delegation_Mode::ensure_content_actor($j);
 ck(is_array($b)&&$b['id']!==$a['id']&&$b['wp_user_id']===8,'separate user agent');$n++;
 $j['subject_fingerprint']=$i['subject_fingerprint'];$GLOBALS['identity']=$j;
 denied($j,'mad4b_delegation_subject_owner_mismatch');$n++;
 $i=user_identity(7);MAD4B_SCP_Agent_Registry::$subjects[$i['subject_fingerprint']]['status']='disabled';
 denied($i,'mad4b_delegation_subject_revoked');$n++;
 init_env($env);$i=user_identity(7);$GLOBALS['scopes']=['mad4b:read'];
 denied($i,'mad4b_delegation_write_scope_required');$n++;
 init_env($env);$i=user_identity(7);$GLOBALS['can_edit']=false;
 denied($i,'mad4b_delegation_content_cap_denied');$n++;
 init_env($env);$i=user_identity(7);$GLOBALS['gate']['effective']=false;
 denied($i,'mad4b_delegation_site_write_disabled');$n++;
 foreach(['mad4b-content','mad4b-write'] as $mount){
  init_env($env);$i=user_identity(7);$GLOBALS['missing_mount']=$mount;
  denied($i,'mad4b_delegation_mount_unavailable');$n++;
 }

}
init_env('production');$GLOBALS['gate']['production_auto_enable']=false;
denied(user_identity(7),'mad4b_delegation_provision_environment_denied');$n++;
echo "PASS $n lifecycle cases across four environments (in-memory registry only)".PHP_EOL;
