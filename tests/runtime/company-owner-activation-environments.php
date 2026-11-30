<?php
/** Source-method runtime regression; isolated WordPress and ledger doubles. */
$source=file_get_contents(__DIR__.'/../../wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-owner-activation.php');
$start=strpos($source,'public static function browserOwnerAuthorized():bool {');
$end=strpos($source,'    private static function pageSchemas()', $start);
if($start===false||$end===false)throw new RuntimeException('owner method missing');
eval('class MAD4B_SCP_Company_Owner_Activation { '.substr($source,$start,$end-$start).' }');
$GLOBALS['allowed']=true;
$GLOBALS['caps']=true;
$GLOBALS['cookie_user']=17;
$GLOBALS['current_user']=17;
$GLOBALS['session']='fixture-session';
$GLOBALS['nonce']=true;
const LOGGED_IN_COOKIE='fixture_logged_in';
$_COOKIE[LOGGED_IN_COOKIE]='fixture-cookie';
$_SERVER['HTTP_X_WP_NONCE']='fixture-nonce';
class MAD4B_Company_Portfolio_Manager_V1 {static function staging(){return $GLOBALS['allowed'];}}
function current_user_can($cap){return $GLOBALS['caps'];}
function wp_validate_auth_cookie($cookie,$scheme){return $GLOBALS['cookie_user'];}
function wp_get_session_token(){return $GLOBALS['session'];}
function get_current_user_id(){return $GLOBALS['current_user'];}
function wp_verify_nonce($nonce,$action){return $GLOBALS['nonce'];}
function check($label,$expected){$actual=MAD4B_SCP_Company_Owner_Activation::browserOwnerAuthorized();if($actual!==$expected)throw new RuntimeException("$label expected ".json_encode($expected));echo "PASS $label\n";}
foreach(['staging','production'] as $env){
    check("$env valid enrolled owner",true);
    $GLOBALS['allowed']=false;check("$env unenrolled host denied",false);$GLOBALS['allowed']=true;
    $GLOBALS['caps']=false;check("$env non-admin denied",false);$GLOBALS['caps']=true;
    $GLOBALS['cookie_user']=18;check("$env mismatched cookie denied",false);$GLOBALS['cookie_user']=17;
    $GLOBALS['session']='';check("$env missing session denied",false);$GLOBALS['session']='fixture-session';
    $GLOBALS['nonce']=false;check("$env invalid nonce denied",false);$GLOBALS['nonce']=true;
}
