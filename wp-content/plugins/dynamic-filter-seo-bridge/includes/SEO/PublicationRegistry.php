<?php
namespace DynamicFilterSEOBridge\SEO;

require_once __DIR__ . '/AutomaticPublication.php';
require_once __DIR__ . '/DiscoveryInventory.php';
require_once __DIR__ . '/AutomaticEvidenceRefresh.php';
require_once __DIR__ . '/BrowserPublicationEvidence.php';
require_once __DIR__ . '/PublicationTraversal.php';

require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';

use DynamicFilterSEOBridge\Config\Configuration;
use DynamicFilterSEOBridge\Config\ProfileRegistry;
use DynamicFilterSEOBridge\Content\ContentComposer;
use DynamicFilterSEOBridge\Content\GalleryComposer;
use DynamicFilterSEOBridge\Context\FilterContextBuilder;
use DynamicFilterSEOBridge\Identifiers\QueryId;
use DynamicFilterSEOBridge\Language\LanguageResolverInterface;
use WP_Term;

final class PublicationRegistry {
	private const MAX_PUBLICATION_URLS = 500;
	private $config; private $profiles; private $builder; private $policy; private $content; private $gallery; private $languages; private $countProbe; private $canonical; private $cache; private $candidateCache=array(); private $signatureCache=array(); private $renderObserver; private $liveObservationCache=array();
	public function __construct(Configuration $config,ProfileRegistry $profiles,FilterContextBuilder $builder,IndexingPolicy $policy,ContentComposer $content,GalleryComposer $gallery,LanguageResolverInterface $languages,PublicationResultCountProbe $countProbe,CanonicalBuilder $canonical,?PublicationCache $cache=null){$this->config=$config;$this->profiles=$profiles;$this->builder=$builder;$this->policy=$policy;$this->content=$content;$this->gallery=$gallery;$this->languages=$languages;$this->countProbe=$countProbe;$this->canonical=$canonical;$this->cache=$cache;}
    private $discoveryInventory;
    private function inventory():?DiscoveryInventory{
        if($this->discoveryInventory)return $this->discoveryInventory;
        global $wpdb;
        if(!is_object($wpdb)||!method_exists($wpdb,'get_results'))return null;
        return $this->discoveryInventory=new DiscoveryInventory($wpdb);
    }

    public const DISCOVERY_HOOK='dfsb_automatic_publication_discovery';
    public const REFRESH_HOOK='dfsb_automatic_publication_refresh';

    private function automaticProfiles(): array {
        $out=[];
        foreach($this->profiles->all() as $profile){
            if(!empty($profile['enabled'])&&!empty($profile['publication']['auto_publish'])
                &&!empty($profile['publication']['metadata'])&&!empty($profile['publication']['sitemap'])){
                $out[(string)$profile['id']]=$profile;
            }
        }
        ksort($out,SORT_STRING);
        return $out;
    }

    private function discoveryEnabled(): bool {
        if(!$this->config->enabled())return false;
        $migration=$this->config->migrationStatus();
        return !in_array((string)($migration['state']??''),['legacy_configuration_review_required','future_schema_unsupported'],true);
    }

    public function scheduleDiscovery(): void {
        if(!function_exists('wp_next_scheduled')||!function_exists('wp_schedule_single_event'))return;
        if(!$this->discoveryEnabled()||!$this->automaticProfiles()){
            if(function_exists('wp_clear_scheduled_hook')&&wp_next_scheduled(self::DISCOVERY_HOOK))wp_clear_scheduled_hook(self::DISCOVERY_HOOK);
            return;
        }
        if(!wp_next_scheduled(self::DISCOVERY_HOOK))wp_schedule_single_event(time()+AutomaticEvidenceRefresh::DISCOVERY_INTERVAL,self::DISCOVERY_HOOK);
    }

    public function discoverNextBatch(): void {
        if(!$this->cache||!$this->discoveryEnabled())return;
        $profiles=$this->automaticProfiles();
        if(!$profiles)return;
        // Single WP-Cron job, one profile per execution. Cache identity already
        // includes configuration revision and invalidation epoch.
        $cursor=$this->cache->get('automatic-discovery-cursor');
        $ids=array_keys($profiles);
        $index=array_search((string)($cursor['next']??''),$ids,true);
        if($index===false)$index=0;
        $id=$ids[$index];$profile=$profiles[$id];
        $key='automatic-discovery|'.$id;
        try {
            $inventory=$this->inventory();
            $prior=$this->cache->get($key)??[];
            if($inventory){
                $advanced=$inventory->advance($id,$this->config->revision(),function(int $window)use($profile):array{
                    $more=false;$batch=AutomaticPublication::signatures($profile,$this->languages,$window,$more);
                    return [$batch,$more];
                },(array)($prior['signatures']??[]));
                if(!$advanced)return;
                $inventory->installPublicationIndex();
            }else{
                // Standalone compatibility when no native database is present.
                $more=false;
                $batch=AutomaticPublication::signatures($profile,$this->languages,AutomaticPublication::inventoryWindow($prior),$more);
                $this->cache->set($key,AutomaticPublication::nextInventory($prior,$batch,$more));
            }
            $this->cache->set('automatic-discovery-cursor',['next'=>$ids[($index+1)%count($ids)]]);
            $this->signatureCache=[];
            // Evidence refresh runs on its independent event.
        } catch (\Throwable $error) {
            // Retain the previous cursor on discovery failure; try again on the next event.
        } finally {
            $this->scheduleDiscovery();
        }
    }

    public function scheduleRefresh():void{
        if(!function_exists('wp_next_scheduled')||!function_exists('wp_schedule_single_event'))return;
        if(!$this->discoveryEnabled()||!$this->automaticProfiles()){
            if(function_exists('wp_clear_scheduled_hook')&&wp_next_scheduled(self::REFRESH_HOOK))wp_clear_scheduled_hook(self::REFRESH_HOOK);
            return;
        }
        if(wp_next_scheduled(self::REFRESH_HOOK))return;
        $state=$this->cache?$this->cache->get('automatic-refresh-schedule'):null;
        $delay=max(AutomaticEvidenceRefresh::REFRESH_MIN_INTERVAL,min(AutomaticEvidenceRefresh::REFRESH_MAX_INTERVAL,(int)($state['interval']??AutomaticEvidenceRefresh::REFRESH_MIN_INTERVAL)));
        wp_schedule_single_event(time()+$delay,self::REFRESH_HOOK);
    }

    public function refreshEvidence():void{
        if(!$this->cache||!$this->discoveryEnabled())return;
        $profiles=$this->automaticProfiles();
        if(!$profiles)return;
        $ids=array_keys($profiles);$cursor=$this->cache->get('automatic-refresh-cursor');
        $index=array_search((string)($cursor['next']??''),$ids,true);
        if($index===false)$index=0;
        $interval=AutomaticEvidenceRefresh::REFRESH_MAX_INTERVAL;
        try{
            $inventory=$this->inventory();
            if(!$inventory||!$inventory->available())return;
            // Separate profile rotation. Skip backed-off profiles.
            for($n=0;$n<count($ids);$n++){
                $position=($index+$n)%count($ids);$id=$ids[$position];
                $feedback=$this->cache->get('automatic-refresh-feedback|'.$id)??[];
                if((int)($feedback['retry_after']??0)>time())continue;
                $this->cache->set('automatic-refresh-cursor',['next'=>$ids[($position+1)%count($ids)]]);
                $schedule=$this->cache->get('automatic-refresh-schedule')??[];
                $delay=(int)($schedule['interval']??AutomaticEvidenceRefresh::REFRESH_MIN_INTERVAL);
                $interval=$this->refreshNextBatch($inventory,$profiles[$id],count($ids),$delay);
                break;
            }
            foreach($ids as $id){
                $feedback=$this->cache->get('automatic-refresh-feedback|'.$id)??[];
                if((int)($feedback['retry_after']??0)<=time()&&!empty($feedback['plan']['capacity_limited'])){
                    $interval=AutomaticEvidenceRefresh::REFRESH_MIN_INTERVAL;break;
                }
            }
        }catch(\Throwable $error){
            // Discovery and publication stay independent of refresh failure.
        }finally{
            $this->cache->set('automatic-refresh-schedule',['interval'=>$interval]);
            $this->scheduleRefresh();
        }
    }

    private function refreshNextBatch(DiscoveryInventory $inventory,array $profile,int $profileCount,int $interval):int{
        if(!function_exists('wp_safe_remote_get')||!function_exists('home_url'))return AutomaticEvidenceRefresh::REFRESH_MAX_INTERVAL;
        require_once __DIR__ . '/NativeFeaturePriority.php';
        if(!NativeFeaturePriority::bridgeSeoFallbackAllowed())return AutomaticEvidenceRefresh::REFRESH_MAX_INTERVAL;
        $id=(string)$profile['id'];$revision=$this->config->revision();
        $inventory->installPublicationIndex();
        $inventory->prunePublicationIndex(time());
        $feedbackKey='automatic-refresh-feedback|'.$id;
        $previous=$this->cache->get($feedbackKey)??[];
        if((int)($previous['retry_after']??0)>time())return AutomaticEvidenceRefresh::REFRESH_MAX_INTERVAL;
        $plan=AutomaticEvidenceRefresh::plan($inventory->candidateCount($id,$revision),$profileCount,$previous,$interval);
        $started=microtime(true);$processed=0;$attempts=0;$failed=0;$unconfirmed=0;$observed=0;
        // Claim one at a time so a time-budget stop cannot skip an unprocessed
        // tail of a claimed batch. No DB locks are held during HTTP.
        for($n=0;$n<$plan['batch'];$n++){
            if($n>0&&microtime(true)-$started>=AutomaticEvidenceRefresh::WORK_SECONDS)break;
            $batch=$inventory->claimRefreshBatch($id,$revision,1);
            if(!$batch)break;
            $signature=$batch[0];$processed++;
            try{
                $candidate=$this->candidateForSignature($profile,$signature,true,false);
                $this->recordPublicationEligibility($inventory,$profile,$signature,$candidate);
                $parsed=$this->parseSignature($profile,$signature);
                if(empty($parsed['valid'])||!AutomaticPublication::allows($profile,$parsed['filters']))continue;
                $route=$this->singleRoute($profile);
                if(!$route)continue;
                $url=$this->buildUrl($profile,$parsed['language'],$parsed['filters'],$route);
                if(empty($url['url'])||!AutomaticEvidenceRefresh::eligibleUrl($url['url'],home_url('/'),$parsed['language']))continue;
                if(($candidate['url']??'')!==$url['url']||empty($candidate['content_ready'])
                    || empty($candidate['result_count_authoritative'])||(int)($candidate['result_count']??0)<1)continue;
                $reason=(string)($candidate['decision']['reason']??'');
                if(empty($candidate['would_index'])&&!in_array($reason,[
                    'provider_observation_not_verified','provider_observation_evidence_missing',
                    'elementor_content_not_verified','result_count_parity_not_verified','result_count_parity_evidence_missing',
                    'post_type_unobserved','browser_visibility_failed'
                ],true))continue;
                // The destination request independently observes the exact
                // provider/rendering at shutdown. Do not manufacture or
                // renew any evidence from HTTP status, headers or body here.
                $identity=(string)($candidate['automatic_observation_key']??'');
                if($identity==='')continue;
                $attempts++;
                $outcome=AutomaticEvidenceRefresh::visit($url['url'],home_url('/'),$parsed['language'],$identity);
                if($outcome==='observed'){
                    $observed++;
                    $this->candidateCache=[];
                    $this->recordPublicationEligibility($inventory,$profile,$signature,$this->candidateForSignature($profile,$signature,true,false));
                }
                elseif($outcome==='origin_observation_missing'){$unconfirmed++;}
                else{$failed++;break;}
            }catch(\Throwable $error){
                // Back off after unexpected failures instead of hammering the origin.
                $attempts++;$failed++;break;
            }
        }
        $feedback=AutomaticEvidenceRefresh::feedback($previous,$processed,microtime(true)-$started,$attempts,$failed+($attempts>0&&$unconfirmed===$attempts?1:0));
        $this->cache->set($feedbackKey,$feedback+['plan'=>$plan,'processed'=>$processed,'attempts'=>$attempts,'failed'=>$failed,'observed'=>$observed,'origin_observation_missing'=>$unconfirmed]);
        return AutomaticEvidenceRefresh::nextInterval($plan,$feedback);
    }

    // These methods are exposed only through the existing local WP-CLI command set.
    public function browserPlan(string $profileId):array{
        if(!$this->cache||!$this->discoveryEnabled()||!defined('WP_CLI')||!WP_CLI)return ['state'=>'unavailable'];
        if($profileId==='')return $this->nextBrowserPlan();
        $profile=$this->automaticProfiles()[$profileId]??null;$inventory=$this->inventory();
        if(!$profile||!$inventory)return ['state'=>'unavailable'];
        $batch=$inventory->claimRefreshBatch($profileId,$this->config->revision(),1,true);
        if(!$batch)return ['state'=>'empty'];
        $candidate=$this->candidateForSignature($profile,$batch[0],true,false);
        $oracle=(array)($candidate['automatic_render_oracle']??[]);$identity=(string)($candidate['automatic_observation_key']??'');
        if(!$oracle||$identity===''||empty($candidate['result_count_authoritative'])||(int)$candidate['result_count']<1
            ||!AutomaticEvidenceRefresh::eligibleUrl($oracle['url'],home_url('/'),$oracle['language'])
            ||parse_url($oracle['url'],PHP_URL_QUERY)!==null||parse_url($oracle['url'],PHP_URL_SCHEME)!=='https')return ['state'=>'skipped'];
        $token=bin2hex(random_bytes(16));
        $plan=['state'=>'ready','token'=>$token,'profile_id'=>$profileId,'identity'=>$identity,'scope'=>$this->cache->browserScope(),
            'issued_at'=>time(),'oracle'=>$oracle,'viewports'=>BrowserPublicationEvidence::VIEWPORTS];
        if(!set_transient('dfsb_browser_plan_'.hash('sha256',$token),$plan,BrowserPublicationEvidence::PLAN_TTL))return ['state'=>'unavailable'];
        return $plan;
    }

    /** Rotate eligible profiles independently of HTTP refresh and discovery. */
    private function nextBrowserPlan():array{
        $profiles=$this->automaticProfiles();
        if(!$profiles)return ['state'=>'empty'];
        $ids=array_keys($profiles);$cursor=$this->cache->get('automatic-browser-profile-cursor')??[];
        $index=array_search((string)($cursor['next']??''),$ids,true);
        if($index===false)$index=0;
        // One profile per scheduled cycle; empty and skipped profiles cannot starve others.
        $id=(string)$ids[$index];
        $this->cache->set('automatic-browser-profile-cursor',['next'=>(string)$ids[($index+1)%count($ids)]]);
        return $this->browserPlan($id);
    }

    public function browserResult(array $input):array{
        $reject=['state'=>'rejected','authorizing'=>false];
        if(!$this->cache||!$this->discoveryEnabled()||!defined('WP_CLI')||!WP_CLI)return $reject;
        $token=$input['token']??'';
        if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))return $reject;
        $key='dfsb_browser_plan_'.hash('sha256',$token);$plan=get_transient($key);
        if(!is_array($plan)||($plan['scope']??'')!==$this->cache->browserScope())return $reject;
        $profile=$this->automaticProfiles()[$plan['profile_id']]??null;
        if(!$profile)return $reject;
        $this->candidateCache=[];
        $candidate=$this->candidateForSignature($profile,(string)$plan['oracle']['signature'],true,false);
        if(($candidate['automatic_render_oracle']??[])!==$plan['oracle']
            ||($candidate['automatic_observation_key']??'')!==$plan['identity']
            ||empty($candidate['result_count_authoritative'])||(int)$candidate['result_count']<1)return $reject;
        $row=BrowserPublicationEvidence::reduce($plan,(array)($input['reports']??[]),time());
        if(!$row||!$this->cache->setBrowserEvidence($plan['identity'],$row))return $reject;
        delete_transient($key);
        // Re-evaluate against the newly imported evidence. A failed browser
        // check immediately removes the indexed candidate where available.
        try{
            $inventory=$this->inventory();$this->candidateCache=[];
            if($inventory)$this->recordPublicationEligibility($inventory,$profile,(string)$plan['oracle']['signature'],
                $this->candidateForSignature($profile,(string)$plan['oracle']['signature'],true,false));
        }catch(\Throwable $error){}
        return ['state'=>'stored','status'=>$row['status'],'authorizing'=>false];
    }

    public function observeElementorWidget($html,$widget) {
        if(!is_string($html) || !$this->config->enabled() || ($_SERVER['REQUEST_METHOD']??'')!=='GET'
            || (function_exists('is_admin') && is_admin()) || (function_exists('is_user_logged_in') && is_user_logged_in())
            || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) return $html;
        if(!$this->renderObserver)$this->renderObserver=new RenderedContentObservation();
        $this->renderObserver->capture($html);
        return $html;
    }

    public function withLiveRenderEvidence(array $context): array {
        if(!$this->cache || empty($context['authorizing']) || empty($context['global_enabled'])
            || !empty($context['evidence_only'])
            || !AutomaticPublication::allows((array)($context['profile']??[]),(array)($context['filters']??[]))) return $context;
        $key=AutomaticPublication::observationKey($context);
        if($key==='')return $context;
        $context['automatic_browser_evidence']=$this->cache->getBrowserEvidence($key);
        if(empty($context['profile']['publication']['require_elementor_content'])||empty($context['provider_server_observed'])
            ||empty($context['provider_observation_matches_url'])||empty($context['result_count_authoritative']))return $context;
        if(!array_key_exists($key,$this->liveObservationCache)){
            $row=$this->cache->getObservation($key);
            $this->liveObservationCache[$key]=is_array($row)&&!empty($row['server_rendered_content'])
                ? [$row,$this->countProbe->resolve($context)] : [];
        }
        [$row,$probe]=array_pad($this->liveObservationCache[$key],2,[]);
        if(AutomaticPublication::renderedContentMatches($context,$probe,$row,time())){
            $context['automatic_provider_observation']=$row;
            $context['publication_count_evidence']=$probe;
        }
        return $context;
    }

    public function observeLiveProvider(): void {
        if (!$this->cache || !$this->config->enabled()
            || (function_exists('is_admin') && is_admin())
            || (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (function_exists('wp_doing_cron') && wp_doing_cron())
            || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)
            || (function_exists('is_user_logged_in') && is_user_logged_in())
            || (function_exists('is_preview') && is_preview())
            || (function_exists('is_404') && is_404())
            || ($_SERVER['REQUEST_METHOD']??'')!=='GET' || http_response_code()!==200) return;
        try {
            // Rebuild at the end of the actual request; never use a synthetic URI.
            $context=$this->builder->build();
            if(!AutomaticPublication::allows((array)($context['profile']??[]),(array)($context['filters']??[]))
                || empty($context['provider_server_observed']) || empty($context['provider_observation_matches_url'])) return;
            $probe=$this->countProbe->resolve($context);
            $now=time();$row=AutomaticPublication::liveObservation($context,$probe,$now);
            if(!$row) return;
            $rendered=$this->renderObserver?$this->renderObserver->proof($context):'';
            if($rendered!=='') {
                $row['server_rendered_content']=true;
                $row['rendered_content_digest']=$rendered;
            }
            $token=(string)($_SERVER['HTTP_X_DFSB_OBSERVATION_TOKEN']??'');
            $correlated=AutomaticEvidenceRefresh::pendingMatches($token,$row['key']);
            if($correlated)$row['refresh_token_hash']=hash('sha256',$token);
            $prior=$this->cache->getObservation($row['key']);
            if(!$correlated&&is_array($prior) && AutomaticPublication::observationMatches($context,$probe,$prior,$now)
                && ($prior['rendered_content_digest']??'')===($row['rendered_content_digest']??'')
                && $now-$prior['observed_at']<300){
                $this->indexObservedCandidate($context,$prior);
                return;
            }
            if($this->cache->setObservation($row['key'],$row)){
                if($correlated)AutomaticEvidenceRefresh::acknowledge($token,$row['key']);
                // The worker already re-evaluates its own correlated visit.
                // Ordinary visitors can seed the index without waiting for rotation.
                if(!$correlated)$this->indexObservedCandidate($context,$row);
            }
        } catch (\Throwable $error) {
            // Observation unavailable: do not affect the response or claim proof.
        }
    }
	public function candidates(int $limit=50,bool $persistCache=true):array{$limit=max(1,min(self::MAX_PUBLICATION_URLS,$limit));$out=array();foreach($this->profiles->all() as $profile){$profileLimit=max(1,min($limit,(int)($profile['publication']['max_preview_urls']??50)));$profileCount=0;foreach($this->publicationSignatures($profile) as $signature){if(count($out)>=$limit){break 2;}if($profileCount>=$profileLimit){break;}$out[]=$this->candidateForSignature((array)$profile,(string)$signature,false,$persistCache);$profileCount++;}}return $out;}
    private function indexObservedCandidate(array $context,array $row):void{
        if(!$this->cache||!$this->discoveryEnabled()||!NativeFeaturePriority::bridgeSeoFallbackAllowed())return;
        $id=(string)($context['profile_id']??'');
        $profile=$this->automaticProfiles()[$id]??null;
        if(!$profile)return;
        $signature=$this->signature($id,(string)($context['language']??''),(array)($context['filters']??[]));
        $inventory=$this->inventory();$revision=$this->config->revision();$epoch=$this->publicationEpoch();
        if(!$inventory||!$inventory->publicationAvailable()||!$inventory->hasSignature($id,$revision,$signature))return;
        $expiry=(int)($row['observed_at']??0)+AutomaticPublication::OBSERVATION_TTL;
        if($inventory->eligibilityExpiry($id,$revision,$epoch,$signature)>=$expiry)return;
        $this->candidateCache=[];
        $candidate=$this->candidateForSignature($profile,$signature,true,false);
        if(($candidate['automatic_observation_key']??'')!==($row['key']??'')||$epoch!==$this->publicationEpoch())return;
        $this->recordPublicationEligibility($inventory,$profile,$signature,$candidate);
    }

    private function publicationEpoch():string{
        // Build identity is small, and guarded boot has already verified it.
        static $build=null;
        if($build===null){
            $path=dirname(__DIR__,2).'/build-identity.json';
            $build=is_file($path)?(string)hash_file('sha256',$path):(defined('DFSB_VERSION')?DFSB_VERSION:'source');
        }
        return hash('sha256',$this->cache->browserScope().'|'.$build);
    }
    private function recordPublicationEligibility(DiscoveryInventory $inventory,array $profile,string $signature,array $candidate):void{
        if(!$this->cache||!$this->discoveryEnabled())return;
        $epoch=$this->publicationEpoch();
        // A candidate evaluated against another epoch cannot populate this one.
        if(isset($candidate['automatic_publication_epoch'])&&$candidate['automatic_publication_epoch']!==$epoch)return;
        $expires=!empty($candidate['sitemap_included'])&&($candidate['automatic_publication_epoch']??'')===$epoch
            ?(int)($candidate['automatic_observation_expires_at']??0):0;
        $inventory->recordEligibility((string)$profile['id'],$this->config->revision(),$epoch,$signature,$expires,time());
    }

    public function hasAutomaticSitemap():bool{
        return $this->config->enabled()&&count($this->automaticProfiles())>0;
    }

    private function eligiblePublication():\Generator{
        if(!$this->config->enabled())return;
        yield from PublicationTraversal::eligible($this->profiles->all(),
            $this->effectivePublicationLimit(self::MAX_PUBLICATION_URLS),
            function(array $profile):iterable{return $this->publicationSignatures($profile);},
            function(array $profile,string $signature):array{return $this->candidateForSignature($profile,$signature,true);});
    }

    // Bounded convenience API retained for diagnostics. Sitemap count and
    // pages stream the full eligible inventory instead of building this array.
    public function published(int $limit=self::MAX_PUBLICATION_URLS):array{
        $out=[];
        if($limit<=0)return $out;
        foreach($this->eligiblePublication() as $candidate){$out[]=$candidate;if(count($out)>=$limit)break;}
        return $out;
    }
    private function manualPublication():\Generator{
        if(!$this->config->enabled())return;
        $profiles=array_filter($this->profiles->all(),static fn($p)=>empty($p['publication']['auto_publish'])||empty($p['publication']['metadata']));
        yield from PublicationTraversal::eligible($profiles,$this->effectivePublicationLimit(self::MAX_PUBLICATION_URLS),
            fn($profile)=>$this->publicationSignatures($profile),fn($profile,$signature)=>$this->candidateForSignature($profile,$signature,true));
    }
    private function indexedAutomaticCount(int $now):int{
        if(!$this->cache||!$this->discoveryEnabled())return 0;
        try{
            $inventory=$this->inventory();if(!$inventory)return 0;
            $count=0;$epoch=$this->publicationEpoch();
            foreach($this->automaticProfiles() as $id=>$profile)$count+=$inventory->eligibleCount($id,$this->config->revision(),$epoch,$now);
            return $count;
        }catch(\Throwable $error){return 0;}
    }
    public function publishedCount(int $limit=PHP_INT_MAX):int{
        if($limit<=0||!$this->config->enabled())return 0;
        $manual=PublicationTraversal::count($this->manualPublication(),$limit);
        return min($limit,$manual+$this->indexedAutomaticCount(time()));
    }
    private function indexedSitemapPass(int $size,int $page,bool &$changed):\Generator{
        if(!$this->config->enabled())return;
        $size=max(1,min(1000,$size));$page=max(1,$page);
        if($page-1>intdiv(PHP_INT_MAX,$size))return;
        $offset=($page-1)*$size;$remaining=$size;
        // Manual profiles are bounded; keep their order first. Automatic
        // offsets are resolved by SQL, not by replaying earlier candidates.
        foreach($this->manualPublication() as $candidate){
            if($offset>0){$offset--;continue;}
            yield $candidate;if(--$remaining===0)return;
        }
        if(!$this->cache||!$this->discoveryEnabled())return;
        try{
            $inventory=$this->inventory();if(!$inventory)return;
            $epoch=$this->publicationEpoch();$revision=$this->config->revision();$now=time();
            foreach($this->automaticProfiles() as $id=>$profile){
                $count=$inventory->eligibleCount($id,$revision,$epoch,$now);
                if($offset>=$count){$offset-=$count;continue;}
                $take=min($remaining,$count-$offset);
                $rows=$inventory->eligiblePageRows($id,$revision,$epoch,$now,$offset,$take);
                foreach($rows as $row){
                    $signature=$row['signature'];
                    $candidate=$this->candidateForSignature($profile,$signature,true,false);
                    // Recheck against current data; remove only the exact
                    // selected stale row, never a concurrently renewed expiry.
                    if($epoch!==$this->publicationEpoch())return;
                    if(!empty($candidate['sitemap_included'])&&($candidate['automatic_observation_expires_at']??0)>time()
                        &&($candidate['automatic_publication_epoch']??'')===$epoch)yield $candidate;
                    elseif($inventory->discardEligibility($id,$revision,$epoch,$signature,$row['expires_at']))$changed=true;
                }
                $remaining-=$take;$offset=0;
                if($remaining<=0)return;
            }
        }catch(\Throwable $error){}
    }
    public function sitemapLinks(int $maxEntries,int $currentPage):array{
        $links=[];
        $candidates=PublicationTraversal::repairedPage(function(bool &$changed)use($maxEntries,$currentPage):iterable{
            return $this->indexedSitemapPass($maxEntries,$currentPage,$changed);
        });
        foreach($candidates as $candidate){
            $publishedUrl=(string)$candidate['url'];
            if(function_exists('apply_filters'))$publishedUrl=(string)apply_filters('etg_filter_seo_publication_url',$publishedUrl);
            $link=['loc'=>$publishedUrl];
            if(!empty($candidate['images']))$link['images']=$candidate['images'];
            $links[]=$link;
        }
        return $links;
    }
	public function publicationSummary(int $limit=50):array{$limit=max(1,min(100,$limit));$start=microtime(true);$queriesBefore=function_exists('get_num_queries')?(int)get_num_queries():null;$memoryBefore=memory_get_usage(true);$candidates=$this->candidates($limit,false);$included=0;$wouldIndex=0;$readyIfEnabled=0;$reasons=array();foreach($candidates as $candidate){if(!empty($candidate['would_index'])){$wouldIndex++;}if(!empty($candidate['publication_ready_if_global_on'])){$readyIfEnabled++;}if(!empty($candidate['sitemap_included'])){$included++;}foreach((array)($candidate['exclusion_reasons']??array()) as $reason){$reasons[$reason]=($reasons[$reason]??0)+1;}}ksort($reasons,SORT_STRING);$queriesAfter=function_exists('get_num_queries')?(int)get_num_queries():null;return array('contract'=>'etg.dfsb.publication-summary.v2', 'canonical_contract' => 'dfsb.publication-summary.v2','authorizing'=>false,'read_only'=>true,'global_enabled'=>$this->config->enabled(),'configuration_revision'=>$this->config->revision(),'candidate_count'=>count($candidates),'would_index_count'=>$wouldIndex,'publication_ready_if_global_on_count'=>$readyIfEnabled,'sitemap_included_count'=>$included,'exclusion_reasons'=>$reasons,'performance'=>array('elapsed_ms'=>(int)round((microtime(true)-$start)*1000),'query_count_delta'=>null!==$queriesBefore&&null!==$queriesAfter?max(0,$queriesAfter-$queriesBefore):null,'memory_delta_bytes'=>max(0,memory_get_usage(true)-$memoryBefore),'peak_memory_bytes'=>memory_get_peak_usage(true)),'cache'=>$this->cacheStats(),'limits'=>array('preview'=>$limit,'global_publication'=>$this->effectivePublicationLimit(self::MAX_PUBLICATION_URLS),'hard_publication'=>$this->hasAutomaticSitemap()?null:self::MAX_PUBLICATION_URLS,'automatic_publication_unbounded'=>$this->hasAutomaticSitemap()),'candidates'=>$candidates);}
	public function metadataForContext(array $context):array{if(!$this->resolved($context)){return array();}$metadata=$this->candidateMetadataForContext($context);$decision=$this->policy->decide($context);$metadata['robots']=$decision;$metadata['schema']=true===($decision['index']??null)?$this->schemaForContext($context,(string)($metadata['canonical']??''),(string)($metadata['title']??''),(string)($metadata['description']??'')):array();return $metadata;}
	public function candidateMetadataForContext(array $context):array{if(!$this->resolved($context)){return array();}$title=$this->content->metaTitle($context);$description=$this->content->metaDescription($context);$canonical=$this->canonical->build($context,'');$ids=$this->gallery->ids($context,'priority');$image='';if($ids&&function_exists('wp_get_attachment_image_url')){$candidate=wp_get_attachment_image_url((int)reset($ids),'full');if(is_string($candidate)){$image=$candidate;}}return array('title'=>$title,'description'=>$description,'canonical'=>$canonical,'focus_keyword'=>$this->content->keyword($context),'og_title'=>$title,'og_description'=>$description,'og_image'=>$image,'twitter_title'=>$title,'twitter_description'=>$description,'twitter_image'=>$image);}
	public function alternatesForContext(array $context):array{if(!$this->resolved($context)){return array();}$profile=(array)($context['profile']??array());if(empty($profile['publication']['hreflang'])){return array();}$decision=$this->policy->decide($context);if(true!==($decision['index']??null)){return array();}$profileId=sanitize_key((string)($profile['id']??''));$route=$this->singleRoute($profile);if(!$route){return array();}$approved=array_fill_keys(array_map('strtolower',(array)($profile['indexable_combinations']??array())),true);$languages=$this->languages->activeLanguages();if(!$languages){return array();}$out=array();foreach(array_keys($languages) as $language){$filters=$this->translatedFilters($context,$language);if(!$filters){continue;}$signature=$this->signature($profileId,$language,$filters);if(!isset($approved[strtolower($signature)])&&!AutomaticPublication::allows($profile,$filters)){continue;}$urlResult=$this->buildUrl($profile,$language,$filters,$route);if(empty($urlResult['url'])){continue;}$candidate=$this->candidateFromParts($profile,$signature,$language,$filters,$route,$urlResult['url'],true,false);if(!empty($candidate['sitemap_included'])){$out[$language]=function_exists('apply_filters')?(string)apply_filters('etg_filter_seo_publication_url',(string)$candidate['url']):(string)$candidate['url'];}}$default=sanitize_key($this->languages->defaultLanguage());if($default&&isset($out[$default])){$out['x-default']=$out[$default];}return $out;}
	public function schemaForContext(array $context,string $canonical='',string $title='',string $description=''):array{$profile=(array)($context['profile']??array());if(empty($profile['publication']['schema'])||!$this->resolved($context)){return array();}if(''===$canonical){$canonical=$this->canonical->build($context,'');}if(''===$title){$title=$this->content->metaTitle($context);}if(''===$description){$description=$this->content->metaDescription($context);}$about=array();foreach((array)($context['terms']??array()) as $term){if(is_array($term)&&!empty($term['name'])){$about[]=array('@type'=>'Thing','name'=>(string)$term['name']);}}$schema=array('@type'=>'CollectionPage','@id'=>$canonical?$canonical.'#etg-filtered-collection':'','url'=>$canonical,'name'=>$title,'description'=>$description,'inLanguage'=>(string)($context['language']??''),'about'=>$about);return array_filter($schema,static function($value){return !(null===$value||''===$value||array()===$value);});}
	public function invalidateCache():void{$this->candidateCache=array();$this->signatureCache=array();if($this->cache){$this->cache->invalidate();}}
	public function cacheStats():array{return $this->cache?$this->cache->stats():array('contract'=>'etg.dfsb.publication-cache-stats.v1', 'canonical_contract' => 'dfsb.publication-cache-stats.v1','hits'=>0,'misses'=>0,'writes'=>0,'epoch'=>null,'ttl_seconds'=>null);}
	private function publicationSignatures(array $profile):iterable {
        $key=(string)($profile['id']??'');
        if(!empty($profile['publication']['auto_publish'])){
            try{
                $inventory=$this->inventory();
                if($inventory&&$inventory->state($key,$this->config->revision())!==null){
                    return $this->durableSignatures($inventory,$profile);
                }
            }catch(\Throwable $error){
                return (array)($profile['indexable_combinations']??[]);
            }
        }
        if(!isset($this->signatureCache[$key])){
            $inventory=$this->cache&&!empty($profile['publication']['auto_publish'])?$this->cache->get('automatic-discovery|'.$key):null;
            // Do not repeat discovery queries on each sitemap hit once the
            // scheduler has built an inventory. All publication policy remains live.
            if(is_array($inventory)&&is_array($inventory['signatures']??null)){
                $this->signatureCache[$key]=array_values(array_unique(array_merge((array)($profile['indexable_combinations']??[]),$inventory['signatures'])));
            }else{
                try{
                    $this->signatureCache[$key]=AutomaticPublication::signatures($profile,$this->languages);
                }catch(\Throwable $error){
                    // A failing discovery query must not break the sitemap or
                    // promote candidates; existing explicit rules still apply.
                    $this->signatureCache[$key]=(array)($profile['indexable_combinations']??[]);
                }
            }
        }
        return $this->signatureCache[$key];
    }
    private function durableSignatures(DiscoveryInventory $inventory,array $profile):\Generator{
        $manual=array_values(array_unique((array)($profile['indexable_combinations']??[])));
        $seen=array_fill_keys(array_map('strtolower',$manual),true);
        foreach($manual as $signature)yield $signature;
        try{
            foreach($inventory->signatures((string)$profile['id'],$this->config->revision()) as $signature){
                if(!isset($seen[strtolower($signature)]))yield $signature;
            }
        }catch(\Throwable $error){
            // Stop this stream on storage failure, never invent candidates.
        }
    }
	private function candidateForSignature(array $profile,string $signature,bool $forPublication,bool $persistCache=true):array{$identity=$this->cacheIdentity($profile,$signature,$forPublication);if(!empty($profile['publication']['auto_publish'])){$persistCache=false;unset($this->candidateCache[$identity]);}if(isset($this->candidateCache[$identity])){return $this->candidateCache[$identity];}if($persistCache&&$this->cache&&empty($profile['publication']['auto_publish'])){$cached=$this->cache->get($identity);if(is_array($cached)){return $this->candidateCache[$identity]=$cached;}}$parsed=$this->parseSignature($profile,$signature);if(!$parsed['valid']){$result=$this->baseCandidate($profile,$signature,$parsed['language'],$parsed['filters']);$result['exclusion_reasons'][]=$parsed['reason'];return $this->storeCandidate($identity,$result,$persistCache);}$route=$this->singleRoute($profile);if(!$route){$result=$this->baseCandidate($profile,$signature,$parsed['language'],$parsed['filters']);$result['exclusion_reasons'][]=count((array)($profile['routes']??array()))>1?'publication_route_ambiguous':'publication_route_missing';return $this->storeCandidate($identity,$result,$persistCache);}$urlResult=$this->buildUrl($profile,$parsed['language'],$parsed['filters'],$route);if(empty($urlResult['url'])){$result=$this->baseCandidate($profile,$signature,$parsed['language'],$parsed['filters']);$result['route']=$route;$result['exclusion_reasons'][]=(string)($urlResult['reason']??'publication_url_unavailable');return $this->storeCandidate($identity,$result,$persistCache);}$result=$this->candidateFromParts($profile,$signature,$parsed['language'],$parsed['filters'],$route,$urlResult['url'],$forPublication,true);return $this->storeCandidate($identity,$result,$persistCache);}
	private function candidateFromParts(array $profile,string $signature,string $language,array $filters,array $route,string $url,bool $forPublication,bool $includeImages):array{$execution=$this->languages->executeInLanguage($language,function()use($profile,$signature,$language,$filters,$route,$url,$forPublication,$includeImages):array{return $this->candidateFromPartsInLanguage($profile,$signature,$language,$filters,$route,$url,$forPublication,$includeImages);});if(empty($execution['available'])||!is_array($execution['result']??null)){$result=$this->baseCandidate($profile,$signature,$language,$filters);$result['route']=$route;$result['url']=$url;$result['exclusion_reasons'][]=(string)($execution['reason']??'language_context_unavailable');return$result;}return$execution['result'];}
	private function candidateFromPartsInLanguage(array $profile,string $signature,string $language,array $filters,array $route,string $url,bool $forPublication,bool $includeImages):array{$result=$this->baseCandidate($profile,$signature,$language,$filters);$result['route']=$route;$result['url']=$url;$context=$this->builder->buildEvidence($url,$language);$context['publication_evaluation']=true;$automatic=AutomaticPublication::allows($profile,$filters);
        if($automatic){
            if($this->cache)$result['automatic_publication_epoch']=$this->publicationEpoch();
            $count=$this->countProbe->resolve($context);
            $exactContext=($context['profile_id']??'')===($profile['id']??'')
                && ($context['language']??'')===$language
                && ($context['provider']??'')===($route['provider']??'')
                && ($context['query_id']??'')===($route['query_id']??'')
                && (array)($context['filters']??[])==$filters;
            if($exactContext && AutomaticPublication::freshCountMatches($context,$count)){
                $context['result_count']=$count['count'];$context['result_count_source']=$count['source'];
                $context['result_count_authoritative']=true;$context['result_count_detail']=$count['detail'];
                $context['publication_count_evidence']=$count;
                // A synthetic context cannot prove a frontend provider.
                // Load only an exact fresh observation made by our live request path.
                $key=AutomaticPublication::observationKey($context);
                $result['automatic_observation_key']=$key;
                if($key!==''&&$this->cache)$context['automatic_browser_evidence']=$this->cache->getBrowserEvidence($key);
                $result['automatic_render_oracle']=RenderedContentObservation::browserOracle($context,$url,$signature);
                $observed=$key!==''&&$this->cache?$this->cache->getObservation($key):null;
                if(is_array($observed)&&AutomaticPublication::observationMatches($context,$count,$observed,time())){
                    $context['automatic_provider_observation']=$observed;
                    $result['automatic_observation_expires_at']=$observed['observed_at']+AutomaticPublication::OBSERVATION_TTL;
                }
            }else{
                $context['result_count']=null;$context['result_count_authoritative']=false;
                $context['result_count_source']='automatic_publication_count_recheck_failed';
            }
        }elseif(empty($context['result_count_authoritative'])){$count=$this->countProbe->resolve($context);if(!empty($count['authoritative'])){$context['result_count']=$count['count'];$context['result_count_source']=$count['source'];$context['result_count_authoritative']=true;$context['result_count_detail']=$count['detail'];$context['publication_count_evidence']=$count;}}$decision=$this->policy->decide($context);$metadataCandidate=$this->candidateMetadataForContext($context);$schemaCandidate=$this->schemaForContext($context,(string)($metadataCandidate['canonical']??''),(string)($metadataCandidate['title']??''),(string)($metadataCandidate['description']??''));$wouldIndex=true===($decision['index']??null);$profileEnabled=!empty($profile['enabled']);$publicationReady=$profileEnabled&&!empty($profile['publication']['sitemap'])&&$wouldIndex;$metadataEmitted=$profileEnabled&&$wouldIndex?$this->metadataForContext($context):array();$schemaEmitted=$profileEnabled&&$wouldIndex?$schemaCandidate:array();$result['decision']=$decision;$result['would_index']=$wouldIndex;$result['publication_ready_if_global_on']=$publicationReady;$result['result_count']=$context['result_count']??null;$result['result_count_authoritative']=!empty($context['result_count_authoritative']);$result['result_count_source']=(string)($context['result_count_source']??'');$result['result_count_detail']=(string)($context['result_count_detail']??'');$result['content_ready']=!empty($context['content_readiness']['ready']);$result['content_chars']=(int)($context['content_readiness']['content_chars']??0);$result['content_unique_segments']=(int)($context['content_readiness']['unique_segments']??0);$result['metadata_candidate']=$metadataCandidate;$result['metadata_emitted_if_global_on']=$metadataEmitted;$result['schema_candidate']=$schemaCandidate;$result['schema_emitted']=$schemaEmitted;$result['metadata']=$metadataCandidate;$result['elementor_content_verified']=!empty($profile['publication']['elementor_content_verified']);$result['elementor_verification_evidence_id']=(string)($profile['publication']['elementor_verification_evidence_id']??'');$result['provider_observation_verified']=!empty($profile['publication']['provider_observation_verified']);$result['provider_observation_evidence_id']=(string)($profile['publication']['provider_observation_evidence_id']??'');$result['result_count_parity_verified']=!empty($profile['publication']['result_count_parity_verified']);$result['result_count_parity_evidence_id']=(string)($profile['publication']['result_count_parity_evidence_id']??'');if(!$profileEnabled){$result['exclusion_reasons'][]='profile_disabled';}if(!$wouldIndex){$result['exclusion_reasons'][]=(string)($decision['reason']??'not_indexable');}if(empty($profile['publication']['sitemap'])){$result['exclusion_reasons'][]='profile_sitemap_disabled';}if(!$this->config->enabled()){$result['exclusion_reasons'][]='global_bridge_off';}$result['exclusion_reasons']=array_values(array_unique(array_filter($result['exclusion_reasons'],'strlen')));$result['sitemap_included']=$forPublication&&$this->config->enabled()&&$publicationReady;if($includeImages&&!empty($profile['publication']['include_images_in_sitemap'])){$result['images']=$this->imagesForContext($context);}$result['decision_hash']=hash('sha256',$this->encode(array($result['url'],$decision,$result['sitemap_included'],$this->config->revision())));$result['content_hash']=hash('sha256',$this->encode(array($metadataCandidate,$context['content_readiness']??array(),$result['images'])));$result['last_checked_gmt']=gmdate('c');return $result;}
	private function baseCandidate(array $profile,string $signature,string $language,array $filters):array{$publication=(array)($profile['publication']??array());return array('contract'=>'etg.dfsb.publication-candidate.v2', 'canonical_contract' => 'dfsb.publication-candidate.v2','authorizing'=>false,'read_only'=>true,'profile_id'=>(string)($profile['id']??''),'profile_enabled'=>!empty($profile['enabled']),'signature'=>$signature,'language'=>$language,'filters'=>$filters,'route'=>array(),'url'=>'','would_index'=>false,'publication_ready_if_global_on'=>false,'sitemap_included'=>false,'elementor_content_verified'=>!empty($publication['elementor_content_verified']),'elementor_verification_evidence_id'=>(string)($publication['elementor_verification_evidence_id']??''),'provider_observation_verified'=>!empty($publication['provider_observation_verified']),'provider_observation_evidence_id'=>(string)($publication['provider_observation_evidence_id']??''),'result_count_parity_verified'=>!empty($publication['result_count_parity_verified']),'result_count_parity_evidence_id'=>(string)($publication['result_count_parity_evidence_id']??''),'result_count'=>null,'result_count_authoritative'=>false,'result_count_source'=>'','result_count_detail'=>'','content_ready'=>false,'content_chars'=>0,'content_unique_segments'=>0,'metadata_candidate'=>array(),'metadata_emitted_if_global_on'=>array(),'schema_candidate'=>array(),'schema_emitted'=>array(),'metadata'=>array(),'images'=>array(),'decision'=>array(),'decision_hash'=>'','content_hash'=>'','last_checked_gmt'=>'','exclusion_reasons'=>array());}
	private function parseSignature(array $profile,string $signature):array{$signature=strtolower(trim($signature));$parts=array_values(array_filter(explode('|',$signature),'strlen'));$profileId=sanitize_key((string)($profile['id']??''));if(count($parts)<3){return array('valid'=>false,'reason'=>'publication_signature_invalid','language'=>'','filters'=>array());}if(sanitize_key((string)$parts[0])!==$profileId){return array('valid'=>false,'reason'=>'profile_bound_publication_signature_required','language'=>isset($parts[1])?sanitize_key((string)$parts[1]):'','filters'=>array());}$language=sanitize_key((string)$parts[1]);$filters=array();foreach(array_slice($parts,2) as $part){if(false===strpos($part,'=')){return array('valid'=>false,'reason'=>'publication_signature_invalid','language'=>$language,'filters'=>$filters);}list($taxonomy,$slug)=explode('=',$part,2);$taxonomy=sanitize_key($taxonomy);$slug=sanitize_title($slug);if(''===$taxonomy||''===$slug||isset($filters[$taxonomy])){return array('valid'=>false,'reason'=>'publication_signature_invalid','language'=>$language,'filters'=>$filters);}$filters[$taxonomy]=$slug;}ksort($filters,SORT_STRING);if(''===$language||!$filters){return array('valid'=>false,'reason'=>'publication_signature_invalid','language'=>$language,'filters'=>$filters);}return array('valid'=>true,'reason'=>'','language'=>$language,'filters'=>$filters);}
	private function singleRoute(array $profile):array{$routes=array_values((array)($profile['routes']??array()));if(1!==count($routes)){return array();}$route=(array)$routes[0];$provider=sanitize_key((string)($route['provider']??''));$queryId=QueryId::normalize(($route['provider_query_id']??'')?:($route['query_id']??''));return $provider&&$queryId?array('provider'=>$provider,'query_id'=>$queryId,'provider_query_id'=>$queryId):array();}
	private function buildUrl(array $profile,string $language,array $filters,array $route):array{$paths=array_values(array_filter(array_map('strval',(array)($profile['archive_paths']??array())),'strlen'));if(!$paths){return array('url'=>'','reason'=>'publication_archive_path_missing');}$basePath=$this->archivePathForLanguage($paths,$language);$baseUrl=home_url($basePath);$localized=$this->languages->localizeUrl($baseUrl,$language);if(empty($localized['available'])||empty($localized['url'])){return array('url'=>'','reason'=>(string)($localized['reason']??'language_permalink_unavailable'));}$translated=(string)$localized['url'];$pairs=array();ksort($filters,SORT_STRING);foreach($filters as $taxonomy=>$slug){$pairs[]=sanitize_key((string)$taxonomy).':'.sanitize_title((string)$slug);}if(!$pairs){return array('url'=>'','reason'=>'publication_filters_empty');}$provider=sanitize_key((string)($route['provider']??''));$queryId=QueryId::normalize(($route['provider_query_id']??'')?:($route['query_id']??''));if(''===$provider||''===$queryId){return array('url'=>'','reason'=>'publication_route_invalid');}$append='jsf/'.$provider.':'.$queryId.'/tax/'.implode(';',$pairs).'/';$url=$this->appendPath($translated,$append);return array('url'=>esc_url_raw($url),'reason'=>'');}
	private function archivePathForLanguage(array $paths,string $language):string{foreach($paths as $path){if($this->pathHasLanguagePrefix($path,$language)){return $path;}}return (string)reset($paths);}
	private function pathHasLanguagePrefix(string $path,string $language):bool{$bits=array_values(array_filter(explode('/',trim($path,'/')),'strlen'));return $language&&$bits&&sanitize_key((string)$bits[0])===sanitize_key($language);}
	private function appendPath(string $url,string $append):string{$parts=parse_url($url);if(!is_array($parts)){return rtrim($url,'/').'/'.ltrim($append,'/');}$scheme=(string)($parts['scheme']??'');$host=(string)($parts['host']??'');$port=isset($parts['port'])?':'.(int)$parts['port']:'';$user=(string)($parts['user']??'');$pass=(string)($parts['pass']??'');$auth=$user?($user.($pass?':'.$pass:'').'@'):'';$origin=$scheme&&$host?$scheme.'://'.$auth.$host.$port:'';$basePath='/'.trim((string)($parts['path']??''),'/');$path=rtrim($basePath,'/').'/'.ltrim($append,'/');$query=isset($parts['query'])&&''!==(string)$parts['query']?'?'.$parts['query']:'';return ($origin?:'').$path.$query;}
	private function translatedFilters(array $context,string $language):array{$filters=array();foreach((array)($context['taxonomy_roles']??array()) as $taxonomy=>$role){$termData=(array)($context['terms'][$role]??array());$termId=(int)($termData['term_id']??0);$taxonomy=sanitize_key((string)$taxonomy);if(!$termId||!$taxonomy){return array();}$term=get_term($termId,$taxonomy);if(!$term instanceof WP_Term){return array();}$resolved=$this->languages->resolve($term,$taxonomy,$language);if(!empty($resolved['translation_fallback'])||empty($resolved['term'])||!$resolved['term'] instanceof WP_Term){return array();}$filters[$taxonomy]=sanitize_title((string)$resolved['term']->slug);}ksort($filters,SORT_STRING);return $filters;}
	private function signature(string $profileId,string $language,array $filters):string{$parts=array(sanitize_key($profileId),sanitize_key($language));ksort($filters,SORT_STRING);foreach($filters as $taxonomy=>$slug){$parts[]=sanitize_key((string)$taxonomy).'='.sanitize_title((string)$slug);}return implode('|',array_filter($parts,'strlen'));}
	private function imagesForContext(array $context):array{$ids=array_slice($this->gallery->ids($context,'priority'),0,5);$images=array();foreach($ids as $id){$src=function_exists('wp_get_attachment_image_url')?wp_get_attachment_image_url((int)$id,'full'):false;if(!$src){continue;}$title=function_exists('get_the_title')?get_the_title((int)$id):'';$row=array('src'=>$src);if($title){$row['title']=$title;}$images[]=$row;}return $images;}
	private function resolved(array $context):bool{if(empty($context['active'])||empty($context['in_scope'])||empty($context['runtime_ready'])||empty($context['filters'])){return false;}if(isset($context['scope_valid'])&&empty($context['scope_valid'])){return false;}if(!empty($context['provider_observed'])&&empty($context['provider_observation_matches_url'])){return false;}$profile=(array)($context['profile']??array());$binding=(array)($context['post_type_binding']??array());if(!empty($profile['require_post_type_binding'])&&(empty($binding['observed'])||empty($binding['matches_profile']))){return false;}return empty($context['unknown_filters'])&&empty($context['malformed'])&&empty($context['missing_terms'])&&empty($context['translation_fallback'])&&!empty($context['terms']);}
	private function storeCandidate(string $identity,array $candidate,bool $persistCache=true):array{if(count($this->candidateCache)>=500){array_shift($this->candidateCache);}$this->candidateCache[$identity]=$candidate;if($persistCache&&$this->cache){$this->cache->set($identity,$candidate);}return $candidate;}
	private function cacheIdentity(array $profile,string $signature,bool $forPublication):string{return hash('sha256',(string)($profile['id']??'').'|'.strtolower(trim($signature)).'|'.($forPublication?'publication':'preview'));}
	private function effectivePublicationLimit(int $requested):int{$configured=max(1,min(self::MAX_PUBLICATION_URLS,(int)$this->config->get('publication_max_urls',100)));return max(1,min(self::MAX_PUBLICATION_URLS,$configured,$requested));}
	private function encode($value):string{$encoded=function_exists('wp_json_encode')?wp_json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);return is_string($encoded)?$encoded:'';}
}
