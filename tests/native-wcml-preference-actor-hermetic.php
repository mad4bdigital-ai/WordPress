<?php
// Isolated source fixture: no WordPress database, network, or real user.
define('ABSPATH', __DIR__);
class WP_Error {public $code; function __construct($code,$message){$this->code=$code;}}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function get_option($k,$d=[]){return $k==='_wcml_settings'?['currency_options'=>['USD'=>[], 'EGP'=>[], 'GBP'=>[]]]:$d;}
function is_user_logged_in(){return $GLOBALS['actor']>0;}
function get_current_user_id(){return $GLOBALS['actor'];}
function update_user_meta($id,$key,$record){$GLOBALS['writes'][]=[$id,$key,$record];return true;}
class FixtureSession {
 private $data=[];
 function get($k,$d=null){return $this->data[$k]??$d;}
 function set($k,$v){$this->data[$k]=$v;}
 function __unset($k){unset($this->data[$k]);}
 function set_customer_session_cookie($v){}
}
function WC(){return $GLOBALS['wc'];}
class MAD4B_SCP_Market_Profiles {
 static function site_uuid(){return 'fixture-site';}
 static function enabled_languages(){return ['en'=>'English','ar'=>'Arabic'];}
 static function targeted_languages(){return ['en'=>'English'];}
 static function approved($id){return $id==='en-us'?['language'=>'en','site_uuid'=>'fixture-site','revision'=>1]:[];}
}
class MAD4B_SCP_Market_Context {
 const SESSION_KEY='market';const CONTRACT='fixture-market';static $lang='en';
 static function language(){return self::$lang;}
}
function check($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$GLOBALS['actor']=0;$GLOBALS['writes']=[];$GLOBALS['wc']=(object)['session'=>new FixtureSession()];
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-market-preferences.php';
echo "Isolated actor fixture\n";
$p=MAD4B_SCP_Market_Preferences::set('en','USD','en-us');
check($p['market_profile_id']==='en-us' && count($GLOBALS['writes'])===0,'anonymous session only');
$GLOBALS['actor']=42;
MAD4B_SCP_Market_Context::$lang='ar';
MAD4B_SCP_Market_Preferences::native_wcml_manual('EGP');
$s=MAD4B_SCP_Market_Preferences::saved();
check($s['language']==='ar' && $s['currency']==='EGP' && $s['market_profile_id']==='' && WC()->session->get('market')===null,'display only clears incompatible commercial selection');
check(count($GLOBALS['writes'])===1 && $GLOBALS['writes'][0][0]===42 && $GLOBALS['writes'][0][1]===MAD4B_SCP_Market_Preferences::SESSION && $GLOBALS['writes'][0][2]['currency']==='EGP','only current actor preference written');
foreach([['ar','USD','en-us'],['ar','USD','ar-eg'],['zz','USD',''],['ar','BAD','']] as $bad){check(MAD4B_SCP_Market_Preferences::set(...$bad) instanceof WP_Error,'reject '.implode('/',$bad));}
check(count($GLOBALS['writes'])===1 && MAD4B_SCP_Market_Preferences::saved()===$s,'rejected inputs do not mutate actor or session');
$GLOBALS['actor']=84;$GLOBALS['wc']=(object)['session'=>new FixtureSession()];
check(MAD4B_SCP_Market_Preferences::saved()===[],'independent session cannot inherit previous selection');
MAD4B_SCP_Market_Preferences::set('ar','GBP');
check(count($GLOBALS['writes'])===2 && $GLOBALS['writes'][1][0]===84 && $GLOBALS['writes'][0][2]['currency']==='EGP','second actor remains isolated');
