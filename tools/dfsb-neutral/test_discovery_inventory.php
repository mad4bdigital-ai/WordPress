<?php
// Real SQL integration fixture. Run only against a disposable database.
require dirname(__DIR__,2).'/wp-content/plugins/dynamic-filter-seo-bridge/includes/SEO/DiscoveryInventory.php';
use DynamicFilterSEOBridge\SEO\DiscoveryInventory;
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
if(getenv('DFSB_DISCOVERY_TEST_DB')!=='disposable')throw new RuntimeException('explicit disposable database required');
mysqli_report(MYSQLI_REPORT_OFF);
final class FixtureDb {
    public $prefix='qa_dfsb_';
    public $last_error='';
    public $failStateWrite=false;
    public $maxRead=0;
    public function __construct(public mysqli $conn){}
    public function esc_like($v){return addcslashes($v,'_%\\');}
    public function prepare($sql,$args){
        $i=0;
        $out=preg_replace_callback('/%[sd]/',function($m)use($args,&$i){
            $v=$args[$i++];return $m[0]==='%d'?(string)(int)$v:"'".$this->conn->real_escape_string((string)$v)."'";
        },$sql);
        check($i===count($args),'placeholder mismatch');return $out;
    }
    public function query($sql){
        if($this->failStateWrite&&str_contains($sql,"'0000000000000000000000000000000000000000000000000000000000000000'")&&str_starts_with($sql,'INSERT')){
            $this->last_error='injected state write failure';return false;
        }
        $result=$this->conn->query($sql);$this->last_error=$this->conn->error;
        return $result===false?false:($result===true?$this->conn->affected_rows:$result->num_rows);
    }
    public function get_results($sql,$mode){
        $result=$this->conn->query($sql);$this->last_error=$this->conn->error;
        if(!$result instanceof mysqli_result)return null;
        $rows=$result->fetch_all(MYSQLI_ASSOC);$result->free();$this->maxRead=max($this->maxRead,count($rows));return $rows;
    }
    public function get_var($sql){
        $rows=$this->get_results($sql,'ARRAY_A');return $rows?array_values($rows[0])[0]:null;
    }
}
$db=new FixtureDb(new mysqli(getenv('DFSB_TEST_HOST')?:'db','root',getenv('DFSB_TEST_PASSWORD'),'disposable'));
check(!$db->conn->connect_errno,'disposable SQL unavailable');
$db->conn->set_charset('utf8mb4');
$store=new DiscoveryInventory($db);
check(!$store->available(),'fixture must start with empty schema');
$make=static fn($from,$to)=>array_map(static fn($i)=>"tours|en|destination=term-".$i,range($from,$to));
check($store->advance('tours','r1',static function($window)use($make){check($window===0,'first window');return [$make(1,3000),true];},['legacy']),'first advance');
check($store->state('tours','r1')['window']===1,'cursor not committed');
check(count(iterator_to_array($store->signatures('tours','r1'),false))===3001,'initial inventory mismatch');
$db->failStateWrite=true;
try{$store->advance('tours','r1',static fn($window)=>[['never-commit'],false]);throw new RuntimeException('injected failure accepted');}
catch(RuntimeException $e){check($e->getMessage()==='discovery_database_write_failed','wrong failure');}
$db->failStateWrite=false;
check($store->state('tours','r1')['window']===1,'failed write advanced cursor');
check(count(iterator_to_array($store->signatures('tours','r1'),false))===3001,'failed write changed inventory');
check($store->advance('tours','r1',static function($window)use($make){check($window===1,'resume window');return [$make(2500,7500),false];}),'second advance');
$rows=iterator_to_array($store->signatures('tours','r1'),false);
check(count($rows)===7500&&count(array_unique($rows))===7500&&!in_array('legacy',$rows,true),'dedup/prune mismatch');
check($store->candidateCount('tours','r1')===7500,'inventory count mismatch');
$epoch=str_repeat('a',64);$nextEpoch=str_repeat('b',64);$now=time();
$store->installPublicationIndex();
for($i=0;$i<7500;$i++)$store->recordEligibility('tours','r1',$epoch,$rows[$i],$now+1800,$now);
check($store->eligibleCount('tours','r1',$epoch,$now)===7500,'eligible SQL count');
check($store->eligiblePage('tours','r1',$epoch,$now,7300,200)===array_slice($rows,7300,200),'late SQL page mismatch');
check($store->eligibleCount('tours','r1',$nextEpoch,$now)===0,'old epoch exposed');
check($store->hasSignature('tours','r1',$rows[0])&&!$store->hasSignature('tours','r1','unknown'),'membership mismatch');
$selected=$store->eligiblePageRows('tours','r1',$epoch,$now,7300,200);
check($selected[0]['signature']===$rows[7300]&&$selected[0]['expires_at']===$now+1800,'selected expiry binding missing');
$store->recordEligibility('tours','r1',$epoch,$rows[7300],$now+1900,$now);
check(!$store->discardEligibility('tours','r1',$epoch,$rows[7300],$now+1800),'stale selection deleted renewed row');
check($store->eligibilityExpiry('tours','r1',$epoch,$rows[7300])===$now+1900,'renewed row lost');
check($store->discardEligibility('tours','r1',$epoch,$rows[7300],$now+1900),'conditional repair failed');
check($store->eligibleCount('tours','r1',$epoch,$now)===7499,'count not repaired');
check($store->eligiblePage('tours','r1',$epoch,$now,7300,200)===array_slice($rows,7301,199),'repaired page mismatch');
$store->recordEligibility('tours','r1',$epoch,$rows[7300],$now+1800,$now);
check($store->eligibleCount('tours','r1',$epoch,$now+1800)===0,'expired eligibility exposed');
$store->recordEligibility('tours','r1',$epoch,$rows[0],0,$now);
check($store->eligibleCount('tours','r1',$epoch,$now)===7499,'eligibility removal failed');
$store->recordEligibility('tours','r1',$epoch,'unknown-signature',$now+1800,$now);
check($store->eligibleCount('tours','r1',$epoch,$now)===7499,'non-discovered signature indexed');
$store->recordEligibility('tours','r1',$epoch,$rows[0],$now+1800,$now);
$visited=[];
for($i=0;$i<38;$i++){
    $slice=$store->claimRefreshBatch('tours','r1',200);
    check(count($slice)<=200,'unbounded visit batch');
    foreach($slice as $signature){check(!isset($visited[$signature]),'cursor repeated a candidate before end');$visited[$signature]=true;}
}
check(count($visited)===7500,'rotation did not reach all discovered candidates');
$firstAgain=$store->claimRefreshBatch('tours','r1',3);
check(count($firstAgain)===3&&$firstAgain===array_slice($rows,0,3),'visit cursor did not wrap');
$cursor=$store->state('tours','r1')['refresh_after'];
$browserVisited=[];
for($i=0;$i<38;$i++){
    $slice=$store->claimRefreshBatch('tours','r1',200,true);
    foreach($slice as $signature){check(!isset($browserVisited[$signature]),'browser cursor repeated before completion');$browserVisited[$signature]=true;}
}
check(count($browserVisited)===7500,'browser cursor did not cover inventory');
check($store->state('tours','r1')['refresh_after']===$cursor,'browser claim changed HTTP cursor');
check($store->claimRefreshBatch('tours','r1',3,true)===array_slice($rows,0,3),'browser cursor did not wrap');
$browserCursor=$store->state('tours','r1')['browser_after'];
check($store->advance('tours','r1',static fn($window)=>[['retained'],true]),'next scan start');
check($store->state('tours','r1')['refresh_after']===$cursor,'discovery overwrote visit cursor');
check($store->state('tours','r1')['browser_after']===$browserCursor,'discovery overwrote browser cursor');
// Remove the temporary next-cycle item by completing a normal scan.
check($store->advance('tours','r1',static fn($window)=>[[],false]),'fixture cycle completion');
check($store->advance('tours','r1',static fn($window)=>[$make(1,7500),false]),'fixture restore');
check($db->maxRead<=200,'unbounded SQL result');
$reopened=new DiscoveryInventory($db);
check($reopened->state('tours','r1')['completed_cycle']&&count(iterator_to_array($reopened->signatures('tours','r1'),false))===7500,'durable reopen mismatch');
check($store->advance('other','r1',static fn($window)=>[['other'],false]),'other profile');
check($store->advance('tours','r2',static fn($window)=>[['fresh'],true]),'new revision');
check(count(iterator_to_array($store->signatures('tours','r1'),false))===7500,'old revision removed before completion');
check($store->advance('tours','r2',static fn($window)=>[['fresh2'],false]),'new revision completion');
check($store->state('tours','r1')===null,'obsolete revision not pruned');
check($store->eligibleCount('tours','r1',$epoch,$now)===0,'pruned discovery still exposed in publication index');
check(count(iterator_to_array($store->signatures('tours','r2'),false))===2,'new revision rows');
check(iterator_to_array($store->signatures('other','r1'),false)===['other'],'cross-profile prune');
// Native evaluation tracks both positive and negative decisions without expiring them.
$native=['qa|en|destination=cairo','qa|en|destination=luxor','qa|en|destination=cairo|type=day','qa|en|destination=cairo-east'];
check($store->advance('qa','native',static fn($window)=>[$native,false]),'native inventory');
check(count($store->pendingNativeBatch('qa','native',$epoch,200))===4,'new candidates must be pending');
foreach($native as $signature)$store->recordNativeEvaluation('qa','native',$epoch,$signature,$signature!==$native[1]);
check($store->pendingNativeBatch('qa','native',$epoch,200)===[],'settled negative decision was reevaluated as missing');
check($store->eligibleCount('qa','native',$epoch,$now+86400)===3,'durable native eligibility expired');
$store->prunePublicationIndex($now+86400);
check($store->pendingNativeBatch('qa','native',$epoch,200)===[],'pruning removed native negative decision');
check(count($store->pendingNativeBatch('qa','native',$nextEpoch,200))===4,'changed epoch did not prioritize every stale candidate');
check($store->advance('qa','native',static fn($window)=>[array_merge($native,['qa|en|destination=aswan']),false]),'new candidate discovery');
check($store->pendingNativeBatch('qa','native',$epoch,200)===['qa|en|destination=aswan'],'new candidate must precede settled candidates');
// A content-only term update invalidates exact token matches, not slug prefixes.
$store->invalidateNativeTerm('qa','native','destination','cairo');
$pending=$store->pendingNativeBatch('qa','native',$epoch,200);sort($pending);
$expected=[$native[0],$native[2],'qa|en|destination=aswan'];sort($expected);
check($pending===$expected,'selective term invalidation mismatch');
check($store->eligibleCount('qa','native',$epoch,$now)===1,'unrelated published term was invalidated');
check($store->eligibilityExpiry('qa','native',$epoch,$native[3])===DiscoveryInventory::UNTIL_INVALIDATED,'prefix collision');
check($store->acquireNativeLock(),'native evaluation lock unavailable');
$contender=new DiscoveryInventory(new FixtureDb(new mysqli(getenv('DFSB_TEST_HOST')?:'db','root',getenv('DFSB_TEST_PASSWORD'),'disposable')));
check(!$contender->acquireNativeLock(),'concurrent native evaluation admitted');
$store->releaseNativeLock();
check($contender->acquireNativeLock(),'native lock not released');$contender->releaseNativeLock();
$store->recordNativeEvaluation('other','r1',$epoch,'other',true);
$store->invalidateNativeProfile('qa','native');
check(count($store->pendingNativeBatch('qa','native',$epoch,200))===5,'profile invalidation lost pending entries');
check($store->eligibleCount('other','r1',$epoch,$now)===1,'profile invalidation removed unrelated eligibility');
$lock='dfsb_'.substr(hash('sha256',$db->prefix.'dfsb_discovery'),0,40);
$other=new FixtureDb(new mysqli(getenv('DFSB_TEST_HOST')?:'db','root',getenv('DFSB_TEST_PASSWORD'),'disposable'));
check((string)$other->get_var($other->prepare('SELECT GET_LOCK(%s,0)',[$lock]))==='1','fixture lock failed');
check(!$store->advance('tours','r2',static function(){throw new RuntimeException('lock bypass');}),'concurrent worker admitted');
$other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)',[$lock]));
echo json_encode(['status'=>'PASS','distinct_signatures'=>7500,'max_sql_read_rows'=>$db->maxRead,'rollback'=>true,'revision_isolation'=>true,'concurrency'=>true,'visit_rotation'=>count($visited),'browser_rotation'=>count($browserVisited),'publication_index_rows'=>7500,'late_page_offset'=>7300,'conditional_index_repair'=>true]).PHP_EOL;
