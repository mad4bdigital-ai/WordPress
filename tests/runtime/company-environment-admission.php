<?php
// Execute the actual source method against isolated site/ledger doubles.
$source=file_get_contents(__DIR__.'/../../wp-content/plugins/mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php');
$start=strpos($source,'public static function staging(): bool {');
$end=strpos($source,'    private static function error(', $start);
if ($start===false || $end===false) throw new RuntimeException('admission source missing');
$method=substr($source,$start,$end-$start);
eval('class MAD4B_Company_Portfolio_Manager_V1 { '.$method.' }');
const UUID='a3a7cc36-db7e-4a14-8456-b41857def05c';
$GLOBALS['environment']='staging';
$GLOBALS['profile']=[];
$GLOBALS['scope']=[];
$GLOBALS['ledger']=true;
function wp_get_environment_type(){return $GLOBALS['environment'];}
function home_url($path='/'){return 'https://central.example.test'.$path;}
function untrailingslashit($value){return rtrim($value,'/');}
function wp_is_uuid($value){return (bool)preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$value);}
class MAD4B_SCP_Site_Profile {
    static function profile(){return $GLOBALS['profile'];}
    static function site_urls_match_enrollment(){return true;}
}
class MAD4B_Native_VPS_Principal_V1 {
    static function scope(){return $GLOBALS['scope'];}
    static function existing(){return ['principal'=>'existing'];}
    static function ledger($principal,$scope){return $GLOBALS['ledger'];}
}
function check($label,$expected){
    $actual=MAD4B_Company_Portfolio_Manager_V1::staging();
    if($actual!==$expected)throw new RuntimeException($label.' expected '.json_encode($expected).' got '.json_encode($actual));
    echo "PASS $label\n";
}
foreach(['staging','production'] as $environment){
    $GLOBALS['environment']=$environment;
    $GLOBALS['profile']=['site_uuid'=>UUID,'environment'=>$environment,'canonical_origin'=>'https://central.example.test'];
    $GLOBALS['scope']=['contract'=>'mad4b.central-host-scope.v1','scope_kind'=>'central_native_host','state'=>'CENTRAL_HOST_IDENTITY_VERIFIED','environment'=>$environment,'company_target'=>false,'site_uuid'=>UUID,'canonical_origin'=>'https://central.example.test'];
    $GLOBALS['ledger']=true;
    check($environment.' valid identity',true);
    $GLOBALS['scope']['environment']=$environment==='staging'?'production':'staging';
    check($environment.' mismatched scope',false);
    $GLOBALS['scope']['environment']=$environment;
    $GLOBALS['scope']['site_uuid']='00000000-0000-0000-0000-000000000000';
    check($environment.' mismatched site UUID',false);
    $GLOBALS['scope']['site_uuid']=UUID;
    $GLOBALS['ledger']=false;
    check($environment.' rejected ledger',false);
}
