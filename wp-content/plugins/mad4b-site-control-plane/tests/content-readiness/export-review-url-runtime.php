<?php
/** Isolated CSV export; no WordPress database or actual edit. */
define('ABSPATH', __DIR__);
// Standalone fixture: mirror the WordPress compatibility function on PHP 7.4.
if (!function_exists('str_starts_with')) {function str_starts_with($haystack,$needle){return $needle==='' || strpos($haystack,$needle)===0;}}
function current_user_can($cap){return $cap==='edit_others_posts';}
function check_admin_referer($action){if($action!=='mad4b_readiness_export')throw new RuntimeException('Unexpected nonce');}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_unslash($v){return $v;}
function absint($v){return abs((int)$v);}
function nocache_headers(){}
function apply_filters($name,$value,...$args){return $value;}
function wp_strip_all_tags($v){return strip_tags($v);}
function get_the_title($id){return 'Fixture';}
function get_edit_post_link($id,$context='display'){return 'post:'.$id;}
function get_edit_term_link($id,$taxonomy){return 'term:'.$taxonomy.':'.$id;}
function get_option($key,$default=[]){return $GLOBALS['rows']??$default;}
class MAD4B_Dynamic_Cost_Alerts_V1 {
    public static function costLink($row){return ($row['source']??'')==='mad4b-package-cost-readiness';}
    public static function url($id,$ctx){return 'cost:'.$id.':'.($ctx['currency']??'');}
}
require dirname(__DIR__,2).'/includes/class-mad4b-scp-content-readiness-alerts.php';
function fixture($id,$source,$e=[]){return ['id'=>'fixture-'.$id,'object_id'=>$id,'source'=>$source,'source_evidence'=>$e,'post_type'=>'fixture','code'=>'fixture','severity'=>'high','status'=>'open','label'=>'=fixture','last_seen'=>'2026-11-25'];}
$GLOBALS['rows']=[fixture(7,'mad4b-destination-term-integrity'),fixture(8,'mad4b-package-cost-readiness',['context'=>['currency'=>'EUR']]),fixture(9,'native')];
$quoted=fixture(10,'native');
$quoted['label']="Path C:\\fixture, \"quoted\"\nsecond line";
$GLOBALS['rows'][]=$quoted;

ob_start();
register_shutdown_function(static function(){
    $csv=ob_get_clean();
    if(strpos($csv,"issue_id,severity,status,")!==0 || strpos($csv,"Fatal error")!==false){fwrite(STDERR,"FAIL invalid fixture CSV".PHP_EOL);exit(1);}
    $stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);
    $header=fgetcsv($stream,0,',','"','');
    if(count($header)!==13){fwrite(STDERR,"FAIL CSV header".PHP_EOL);exit(1);}
    $rows=[];
    while(($row=fgetcsv($stream,0,',','"',''))!==false){
        if(count($row)!==13){fwrite(STDERR,"FAIL CSV row width".PHP_EOL);exit(1);}
        $rows[$row[0]]=$row;
    }
    fclose($stream);
    if(count($rows)!==4||($rows['fixture-10'][10]??null)!==$GLOBALS['rows'][3]['label']){
        fwrite(STDERR,"FAIL CSV multiline/quoted/backslash roundtrip".PHP_EOL);exit(1);
    }
    foreach(['fixture-7'=>'term:destinations:7','fixture-8'=>'cost:8:EUR','fixture-9'=>'post:9'] as $id=>$expected){
        if(($rows[$id][11]??'')!==$expected){fwrite(STDERR,"FAIL CSV review route ".$id.PHP_EOL);exit(1);}
        if(($rows[$id][10]??'')!=="'=fixture"){fwrite(STDERR,"FAIL CSV formula protection".PHP_EOL);exit(1);}
    }
    echo "PASS CSV export destination, pricing context, post routes, formula protection and quoted multiline roundtrip\n";
});
MAD4B_SCP_Content_Readiness_Alerts::handle_export();
