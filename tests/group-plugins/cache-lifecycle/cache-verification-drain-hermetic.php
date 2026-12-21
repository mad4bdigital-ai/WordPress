<?php
// Isolated source test: no WordPress, network, database or purge provider.
define('ABSPATH', '/fixture/');
define('WP_CLI', true);
define('HOUR_IN_SECONDS', 3600);
ini_set('max_execution_time', '0');
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
class FixtureDB {
    public $events = [];
    public $busy = false;
    public function prepare($sql, $lock) { return [$sql, $lock]; }
    public function get_var($query) {
        $this->events[] = $query[0];
        return strpos($query[0], 'GET_LOCK') !== false && $this->busy ? '0' : '1';
    }
}
class MAD4B_Cache_Lifecycle_V1 {
    public static $rows = [];
    public static $available = true;
    public static function ledger_connection($unused) { return self::$available ? $GLOBALS['wpdb'] : null; }
    public static function read_route_ledger() { return self::$rows; }
    public static function safe_url($url) { return strpos($url, 'https://fixture.invalid/') === 0; }
    public static function mutate_route_ledger($callback) {
        $next = $callback(self::$rows);
        if ($next === null) return false;
        self::$rows = $next;
        return true;
    }
}
class FixtureError { public function get_error_code() { return 'fixture_timeout'; } }
$GLOBALS['wpdb'] = new FixtureDB();
$GLOBALS['http'] = [];
$GLOBALS['writes'] = [];
function wp_generate_uuid4() { return 'fixture'; }
function update_option($key, $value, $autoload) {
    $GLOBALS['writes'][] = [$key, $value, $autoload];
    return true;
}
function wp_remote_get($url, $args) {
    $GLOBALS['http'][] = [$url, $args];
    if (substr($url, -6) === '/throw') throw new RuntimeException('fixture_transport_exception');
    if (substr($url, -6) === '/stale') MAD4B_Cache_Lifecycle_V1::$rows['stale']['revision'] = 'new';
    if (substr($url, -5) === '/fail') return new FixtureError();
    return ['code'=>200,'headers'=>['x-mad4b-content-revision'=>'rev','cache-control'=>'public']];
}
function is_wp_error($value) { return $value instanceof FixtureError; }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_header($r,$name) { return $r['headers'][$name] ?? ''; }
require dirname(__DIR__, 3).'/wp-content/plugins/mad4b-cache-lifecycle/includes/control.php';
function row($path,$state='PENDING_INVALIDATION',$extra=[]) {
    return array_merge(['url'=>'https://fixture.invalid/'.$path,'state'=>$state,'revision'=>'rev','updated'=>1,'checked'=>0,'delivery_state'=>'HOOK_RETURNED'], $extra);
}
MAD4B_Cache_Lifecycle_V1::$rows = [
    'fast'=>row('fast'), 'stale'=>row('stale'), 'fail'=>row('fail'),
    'slow'=>row('slow','TRANSPORT_RETRY',['proof'=>['http'=>0,'timeout_seconds'=>40,'elapsed_ms'=>40000]]),
    'future'=>row('future','VERIFY_FAILED',['retry_after'=>time()+3600]),
    'ready'=>row('ready','PENDING_INVALIDATION',['delivery_state'=>'READY']),
];
$before = MAD4B_Cache_Lifecycle_V1::$rows;
$out=MAD4B_Cache_Lifecycle_Control_V1::drain_operator(25);
$rows=MAD4B_Cache_Lifecycle_V1::$rows;
check($out['checked']===3 && $out['verified']===1 && $out['transport_retry']===1 && $out['stale_revision_skipped']===1,'unexpected verifier outcome');
check($out['verification_budget']['due_routes']===4 && $out['timeout_budget_deferred']===1 && $out['budget_deferred']===1,'adaptive budget or deferral incorrect');
check($rows['fast']['state']==='VERIFIED' && $rows['stale']['revision']==='new' && !isset($rows['stale']['proof']),'CAS must not acknowledge a replaced revision');
check($rows['fail']['state']==='TRANSPORT_RETRY' && $rows['fail']['retry_after']>time() && $rows['fail']['proof']['transport_error_code']==='fixture_timeout','transport retry receipt not preserved');
foreach (['slow','future','ready'] as $key) check($rows[$key]===$before[$key],'deferred/undelivered row changed: '.$key);
check(count($GLOBALS['http'])===3 && $out['purge_reissued']===false,'unexpected HTTP or purge');
foreach($GLOBALS['http'] as $call) check($call[1]['timeout']>0 && $call[1]['timeout']<=25 && $call[1]['redirection']===0,'unsafe request budget');
check(count($GLOBALS['writes'])===1 && $GLOBALS['writes'][0]===['mad4b_cache_lifecycle_last_run_v1',$out,false],'only exact non-autoload receipt may be written');
check($GLOBALS['wpdb']->events===['SELECT GET_LOCK(%s,0)','SELECT RELEASE_LOCK(%s)'],'site lock not released');
$GLOBALS['wpdb']->busy=true;
check(MAD4B_Cache_Lifecycle_Control_V1::drain_operator(25)['state']==='BUSY' && count($GLOBALS['http'])===3,'busy lock must not dispatch');
$GLOBALS['wpdb']->busy=false;
MAD4B_Cache_Lifecycle_V1::$rows=['throw'=>row('throw')];
try { MAD4B_Cache_Lifecycle_Control_V1::drain_operator(25); throw new LogicException('exception expected'); }
catch (RuntimeException $e) { check($e->getMessage()==='fixture_transport_exception','unexpected exception'); }
check(end($GLOBALS['wpdb']->events)==='SELECT RELEASE_LOCK(%s)' && count($GLOBALS['writes'])===1,'exception must release lock without certifying run');
MAD4B_Cache_Lifecycle_V1::$available=false;
check(MAD4B_Cache_Lifecycle_Control_V1::drain_operator(25)['state']==='LEDGER_UNAVAILABLE','missing ledger must not dispatch');
echo "PASS: adaptive native drain, untouched deferred rows, CAS, bounded HTTP, receipt and lock release\n";
