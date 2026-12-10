<?php
namespace DynamicFilterSEOBridge\Config {
    class Configuration { public $on=true,$migration='ready'; public function enabled(){return $this->on;} public function migrationStatus(){return ['state'=>$this->migration];} public function get($k,$default=null){return $default;} public function revision(){return 'fixture';} }
    class ProfileRegistry { public $profiles=[];public function all(){return $this->profiles;} public static function taxonomySetSignature($f){$keys=array_keys($f);sort($keys);return implode('+',$keys);} }
}
namespace {
    class WP_Term { public $term_id,$taxonomy,$slug,$object_id; public function __construct($id,$taxonomy,$slug,$object=0){$this->term_id=$id;$this->taxonomy=$taxonomy;$this->slug=$slug;$this->object_id=$object;} }
    function add_action($hook,$callback,$priority=10,$acceptedArgs=1){$GLOBALS['fixture_hooks'][$hook][]=['callback'=>$callback,'accepted_args'=>$acceptedArgs];}
    function get_option($k,$default=null){if(isset($GLOBALS['option_reads']))$GLOBALS['option_reads'][]=$k;return $GLOBALS['options'][$k]??$default;}
    function update_option($k,$v,$autoload=false){if(($GLOBALS['fail_option_write']??'')===$k||(!empty($GLOBALS['fail_part_write'])&&str_starts_with($k,'dfsb_topology_part_')))return false;$GLOBALS['options'][$k]=$v;return true;}
    function delete_option($k){unset($GLOBALS['options'][$k]);return true;}
    function get_transient($k){return $GLOBALS['transients'][$k]??false;}
    function set_transient($k,$v,$ttl){if(!empty($GLOBALS['fail_observation_write'])&&str_starts_with($k,'dfsb_obs_'))return false;$GLOBALS['transients'][$k]=$v;$GLOBALS['transient_ttls'][$k]=$ttl;return true;}
    function delete_transient($k){unset($GLOBALS['transients'][$k]);}
    function wp_next_scheduled($hook){return $GLOBALS['scheduled'][$hook]??false;}
    function wp_schedule_single_event($when,$hook){$GLOBALS['scheduled'][$hook]=$when;$GLOBALS['schedule_calls']++;return true;}
    function wp_clear_scheduled_hook($hook){unset($GLOBALS['scheduled'][$hook]);}
    function wp_safe_remote_get($url,$args){$GLOBALS['http_requests'][]=[$url,$args];if(isset($GLOBALS['origin_fixture']))($GLOBALS['origin_fixture'])($url,$args);return ['response'=>['code'=>$GLOBALS['http_code']??200]];}
    function is_wp_error($r){return false;}
    function wp_remote_retrieve_response_code($r){return $r['response']['code'];}
    function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
    function sanitize_title($v){return sanitize_key($v);}
    function get_taxonomy($t){return (object)['public'=>true,'object_type'=>['tour']];}
    function get_terms($args){
        $GLOBALS['queries']++;
        if(!empty($GLOBALS['fail_term_discovery']))return false;
        if(!empty($GLOBALS['large_fixture'])){
            $offset=(int)($args['offset']??0);
            if($offset>=750)return [];
            $out=[];for($i=$offset+1;$i<=min(750,$offset+$args['number']);$i++)$out[]=new WP_Term($i+100,$args['taxonomy'],'term-'.$i);
            return $out;
        }
        return [new WP_Term(1,$args['taxonomy'],'cairo'),new WP_Term(2,$args['taxonomy'],'missing-translation')];
    }
    function get_post_meta($id,$key,$single=true){if($key==='_elementor_data'){$GLOBALS['topology_reads'][]=$id;return $GLOBALS['topology_data'][$id]??'';}return $GLOBALS['fixture_filter_meta'][$id][$key]??'';}
    function get_posts($args){
        if(isset($GLOBALS['topology_data'])&&($args['meta_key']??'')==='_elementor_data'){
            check($args['fields']==='ids'&&$args['posts_per_page']===100&&$args['update_post_meta_cache']===false,'topology must page IDs');
            $GLOBALS['topology_pages'][]=$args['paged'];
            if(!empty($GLOBALS['repeat_topology_page']))return array_slice(array_keys($GLOBALS['topology_data']),0,100);
            return array_slice(array_keys($GLOBALS['topology_data']),($args['paged']-1)*100,100);
        }
        check($args['post_status']==='publish' && $args['suppress_filters']===false && $args['has_password']===false && $args['numberposts']<=120,'unsafe discovery query');
        if(!empty($GLOBALS['window_fixture'])){
            $GLOBALS['pages'][]=$args['paged'];
            if($args['paged']<=5)return range(100+120*($args['paged']-1),219+120*($args['paged']-1));
            return $args['paged']===6?[700]:[];
        }
        if(!empty($GLOBALS['paged_fixture'])){
            $GLOBALS['pages'][]=$args['paged'];
            return $args['paged']===1?range(100,219):($args['paged']===2?[220]:[]);
        }
        return [10,11,12];
    }
    function wp_get_object_terms($ids,$taxonomies,$args){
        check($args['fields']==='all_with_object_id','object membership required');
        if(!empty($GLOBALS['large_fixture'])){
            $out=[];for($i=1;$i<=25;$i++)$out[]=new WP_Term(100+$i,'destinations','location-'.$i,10);
            for($i=1;$i<=25;$i++)$out[]=new WP_Term(200+$i,'types','type-'.$i,10);
            return $out;
        }
        if(!empty($GLOBALS['window_fixture'])){
            return in_array(700,$ids,true)?[new WP_Term(17,'destinations','later',700),new WP_Term(18,'types','cruise',700)]:[];
        }
        if(!empty($GLOBALS['paged_fixture'])){
            return in_array(220,$ids,true)?[new WP_Term(7,'destinations','aswan',220),new WP_Term(8,'types','cruise',220)]:[];
        }
        return [new WP_Term(1,'destinations','cairo',10),new WP_Term(3,'types','day',10),
            new WP_Term(4,'destinations','luxor',11),new WP_Term(5,'types','package',12),
            new WP_Term(2,'destinations','missing-translation',12),
            new WP_Term(6,'types','private',99)];
    }
    function check($ok,$message){if(!$ok)throw new \RuntimeException($message);}
    $root=dirname(__DIR__).'/includes/';
    require $root.'Language/LanguageResolverInterface.php';
    require $root.'SEO/AutomaticPublication.php';
    require $root.'SEO/CombinationRegistry.php';
    require $root.'SEO/IndexingPolicy.php';
    class Languages implements \DynamicFilterSEOBridge\Language\LanguageResolverInterface {
        public function currentLanguage():string{return 'en';}
        public function languageForUri(?string $uri):string{return 'en';}
        public function activeLanguages():array{return !empty($GLOBALS['single_language'])?[]:['en'=>[], 'es'=>[]];}
        public function defaultLanguage():string{return 'en';}
        public function localizeUrl(string $url,string $language):array{return ['available'=>true,'url'=>$url];}
        public function executeInLanguage(string $language,callable $callback):array{return ['available'=>true,'result'=>$callback()];}
        public function resolve(WP_Term $term,string $taxonomy,?string $language=null):array{return ['term'=>$term,'translation_fallback'=>$term->term_id===2&&$language==='es'];}
    }
    $profile=['id'=>'tours','enabled'=>true,'publication'=>['auto_publish'=>true,'metadata'=>true,'sitemap'=>true],
        'routes'=>[['provider'=>'jet-engine','query_id'=>'archive']],'post_types'=>['tour'],'canonical_mode'=>'filtered',
        'allowed_taxonomy_sets'=>['destinations','destinations+types'],'taxonomy_rules'=>['destinations'=>['index_single'=>true,'min_results'=>3],'types'=>['index_single'=>false]],
        'require_exact_combination_approval'=>true,'require_exact_for_single'=>true,'indexable_combinations'=>['tours|en|destinations=cairo|types=day']];
    $config=new \DynamicFilterSEOBridge\Config\Configuration();
    $registry=new \DynamicFilterSEOBridge\SEO\CombinationRegistry($config);
    $policy=new \DynamicFilterSEOBridge\SEO\IndexingPolicy($config);
    $lang=new Languages();$GLOBALS['queries']=0;
    $helper=\DynamicFilterSEOBridge\SEO\AutomaticPublication::class;
    $signatures=$helper::signatures($profile,$lang);
    check(count($signatures)===6&&in_array('tours|es|destinations=cairo',$signatures,true),'automatic sitemap candidates / language scope');
    check(!in_array('tours|es|destinations=missing-translation',$signatures,true)&&$GLOBALS['queries']===2,'translation fallback or forbidden shape discovered');
    $ctx=['profile'=>$profile,'profile_id'=>'tours','language'=>'en','active'=>true,'in_scope'=>true,'scope_valid'=>true,'runtime_ready'=>true,
        'filters'=>['destinations'=>'cairo'],'provider_observed'=>true,'provider_observation_matches_url'=>true,'content_readiness'=>['ready'=>true],
        'result_count'=>3,'result_count_authoritative'=>true];
    $ctx['provider']='jet-engine';$ctx['query_id']='archive';
    $ctx['publication_count_evidence']=['authoritative'=>true,'count'=>3,'source'=>'jet_engine_query_builder_background_tax_query','post_types'=>['tour'],'provider_query_id'=>'archive','query_builder_custom_query_id'=>'archive','internal_query_id'=>'42','language'=>'en'];
    $ctx['combination_authority']=$registry->evaluate($ctx);
    check($ctx['combination_authority']['source']==='automatic_profile_policy'&&$policy->decide($ctx)['index']===true,'eligible automatic term requires no manual approval');
    foreach(['runtime_ready'] as $key){$bad=$ctx;$bad[$key]=false;check($policy->decide($bad)['index']===false,'unsafe automatic decision '.$key);}
    $bad=$ctx;$bad['result_count']=2;check($policy->decide($bad)['index']===false,'minimum count bypass');
    $bad=$ctx;$bad['content_readiness']['ready']=false;check($policy->decide($bad)['index']===false,'thin content bypass');
    $bad=$ctx;$bad['translation_fallback']=true;check($policy->decide($bad)['index']===false,'translation fallback bypass');
    $bad=$ctx;$bad['state_transport']='ajax';check($policy->decide($bad)['index']===false,'AJAX bypass');
    $bad=$ctx;$bad['evidence_only']=true;$bad['publication_evaluation']=true;$bad['provider_observed']=false;check($policy->decide($bad)['index']===true,'native publication requires a prior visit');
    $bad['publication_count_evidence']=[];check($policy->decide($bad)['index']===false,'missing native query evidence bypass');
    $bad=$ctx;$bad['provider_observation_matches_url']=false;check($policy->decide($bad)['index']===false,'observed provider mismatch bypass');
    $bad=$ctx;$bad['profile']['publication']['auto_publish']=false;$bad['combination_authority']=$registry->evaluate($bad);check($policy->decide($bad)['index']===false,'disabled auto mode bypass');
    check($helper::signatures($bad['profile'],$lang)===$profile['indexable_combinations'],'disabled auto mode discovered terms');
    check(in_array('tours|es|destinations=cairo|types=day',$signatures,true),'observed pair missing');
    check(!in_array('tours|en|destinations=luxor|types=day',$signatures,true),'unrelated objects cross-multiplied');
    check(!in_array('tours|es|destinations=missing-translation|types=package',$signatures,true),'missing translation pair admitted');
    check(!in_array('tours|en|destinations=cairo|types=private',$signatures,true),'unrequested object admitted');
    check($helper::allows($profile,['destinations'=>'cairo','types'=>'day']),'configured multi shape rejected');
    check(!$helper::allows($profile,['destinations'=>'cairo','other'=>'day']),'unconfigured shape admitted');
    $multi=$ctx;$multi['filters']=['destinations'=>'cairo','types'=>'day'];$multi['combination_authority']=$registry->evaluate($multi);
    check($multi['combination_authority']['source']==='automatic_profile_policy'&&$policy->decide($multi)['index']===true,'eligible pair required manual approval');
    $multi['content_readiness']=['ready'=>true,'required'=>false,'reasons'=>['insufficient_unique_copy']];
    check($policy->decide($multi)['index']===false,'optional-content setting must not promote thin automatic page');
    $multi['content_readiness']=['ready'=>true];$multi['result_count_authoritative']=false;$multi['publication_count_evidence']=[];
    check($policy->decide($multi)['index']===false,'unverified pair count admitted');
    $GLOBALS['single_language']=true;$GLOBALS['paged_fixture']=true;$GLOBALS['pages']=[];
    $paged=$helper::signatures($profile,$lang);
    check(in_array('tours|en|destinations=aswan|types=cruise',$paged,true),'second page or monolingual discovery missing');
    check($GLOBALS['pages']===[1,2],'discovery exceeded bounded pages or skipped next page');
    check(!in_array('tours|es|destinations=cairo',$paged,true),'invented language');
    $countContext=$ctx+['provider'=>'jet-engine','query_id'=>'archive'];
    $proof=['authoritative'=>true,'count'=>3,'source'=>'jet_engine_query_builder_background_tax_query',
        'post_types'=>['tour'],'provider_query_id'=>'archive','query_builder_custom_query_id'=>'archive','internal_query_id'=>'42','language'=>'en'];
    check($helper::freshCountMatches($countContext,$proof),'exact fresh count refused');
    foreach(['count'=>2,'language'=>'es','provider_query_id'=>'different','post_types'=>['post'],'authoritative'=>false,'internal_query_id'=>''] as $field=>$value){
        $wrong=$proof;$wrong[$field]=$value;check(!$helper::freshCountMatches($countContext,$wrong),'mismatched count proof admitted: '.$field);
    }
    $live=$countContext;
    $live['scope']=['configuration_revision'=>'fixture-revision'];$live['archive_path']='/tours/';
    $live['global_enabled']=true;$live['authorizing']=true;$live['evidence_origin']='authorizing_request';
    $live['provider_server_observed']=true;$live['result_count_source']='jet_engine_query_builder';
    $live['jet_smart_filters_provider']=['observed'=>true,'provider'=>'jet-engine','query_id'=>'archive'];
    if(!defined('DFSB_VERSION')) define('DFSB_VERSION','0.4.21');
    $now=time();$row=$helper::liveObservation($live,$proof,$now);
    check($row&&$helper::observationMatches($live,$proof,$row,$now),'valid real provider observation missing');
    foreach(['synthetic'=>true,'evidence_only'=>true,'ajax_only'=>true,'authorizing'=>false,'provider_server_observed'=>false,'global_enabled'=>false,'result_count_source'=>'legacy_filter'] as $field=>$value){
        $wrong=$live;$wrong[$field]=$value;check(!$helper::liveObservation($wrong,$proof,$now),'invalid live observation '.$field);
    }
    $wrong=$live;$wrong['jet_smart_filters_provider']['query_id']='other';
    check(!$helper::liveObservation($wrong,$proof,$now),'unrelated provider observed');
    check(!$helper::observationMatches($live,$proof,$row,$now+1801),'expired proof accepted');
    $wrong=$live;$wrong['scope']['configuration_revision']='changed';
    check(!$helper::observationMatches($wrong,$proof,$row,$now),'stale config proof accepted');
    $background=$live;$background['evidence_only']=true;$background['publication_evaluation']=true;
    $background['automatic_provider_observation']=$row;$background['publication_count_evidence']=$proof;
    check($policy->decide($background)['index']===true,'fresh exact provider observation not consumed');
    $background['profile']['publication']['require_elementor_content']=true;
    check($policy->decide($background)['index']===true,'automatic mode depends on manual Elementor evidence');
    $renderContext=$background;
    $renderContext['combo']=['title'=>'Cairo tours'];
    $renderContext['terms']=['destination'=>['description'=>'Explore the historical monuments and local culture of Cairo with a qualified guide.']];
    $render=new \DynamicFilterSEOBridge\SEO\RenderedContentObservation();
    $render->capture('<h1>Cairo tours</h1><div hidden>Explore the historical monuments and local culture of Cairo with a qualified guide.</div>');
    check($render->proof($renderContext)==='','hidden-only content admitted');
    $render->capture('<script>Explore the historical monuments and local culture of Cairo with a qualified guide.</script>');
    check($render->proof($renderContext)==='','script content admitted');
    $render->capture('<div><p>Explore the historical monuments and local culture of Cairo with a qualified guide.</p></div>');
    $digest=$render->proof($renderContext);check($digest!=='','matching server-rendered heading and copy not observed');
    $oracle=\DynamicFilterSEOBridge\SEO\RenderedContentObservation::browserOracle($renderContext,'https://example.test/tours/jsf/jet-engine:archive/tax/destinations:cairo/','tours|en|destinations=cairo');
    check($oracle['content_digest']===$digest&&$oracle['heading']==='Cairo tours'&&count($oracle['segments'])===1&&$oracle['authorizing']===false,'browser diagnostic oracle mismatch');
    $renderRow=$row;$renderRow['server_rendered_content']=true;$renderRow['rendered_content_digest']=$digest;
    $renderContext['automatic_provider_observation']=$renderRow;
    check($policy->decide($renderContext)['index']===true,'exact server render proof not consumed');
    $wrong=$renderContext;$wrong['terms']['destination']['description']='Changed content';
    check($policy->decide($wrong)['index']===true,'render evidence gated native decision');
    $wrong=$renderContext;$wrong['archive_path']='/other/';
    check($policy->decide($wrong)['index']===true,'unrelated diagnostic evidence gated native decision');
    $renderContext['profile']['publication']['require_result_count_parity_for_publication']=true;
    check($policy->decide($renderContext)['index']===true,'manual parity gated native automatic publication');
    $background['profile']['publication']['require_elementor_content']=false;
    $background['profile']['publication']['require_result_count_parity_for_publication']=true;
    check($policy->decide($background)['index']===true,'manual parity gated native decision');
    $GLOBALS['window_fixture']=true;$GLOBALS['single_language']=true;$GLOBALS['pages']=[];
    $more=false;$first=$helper::signatures($profile,$lang,0,$more);
    check($more&&$GLOBALS['pages']===[1,2,3,4,5],'first discovery window did not report continuation');
    $state=$helper::nextInventory([],$first,$more);
    check($state['window']===1&&!$state['completed_cycle'],'cursor not advanced');
    $GLOBALS['pages']=[];$next=$helper::signatures($profile,$lang,$state['window'],$more);
    check(in_array('tours|en|destinations=later|types=cruise',$next,true)&&$GLOBALS['pages']===[6],'later window not discovered');
    $state=$helper::nextInventory($state,$next,$more);
    check($state['window']===0&&$state['completed_cycle']&&in_array('tours|en|destinations=later|types=cruise',$state['signatures'],true),'cycle did not retain later candidate');
    $firstLarge=array_map('strval',range(1,2100));$secondLarge=array_map('strval',range(2000,4500));
    $large=$helper::nextInventory([],$firstLarge,true);
    $large=$helper::nextInventory($large,$secondLarge,false);
    check(count($large['signatures'])===4500&&!$large['truncated']&&in_array('1',$large['signatures'],true)&&in_array('4500',$large['signatures'],true),'inventory silently truncated');
    check($helper::nextInventory(['window'=>10000,'cycle_signatures'=>[]],[],true)['window']===10001,'artificial terminal window');
    $legacy=['window'=>19,'signatures'=>['legacy']];
    check($helper::inventoryWindow($legacy)===0,'legacy cursor must restart a complete scan');
    check(in_array('legacy',$helper::nextInventory($legacy,['new'],true)['signatures'],true),'legacy discovery lost mid-cycle');
    $pruned=$helper::nextInventory($large,['new'],false);
    check($pruned['signatures']===['new'],'completed rescan did not prune old candidates');
    $GLOBALS['window_fixture']=false;$GLOBALS['paged_fixture']=false;$GLOBALS['large_fixture']=true;$GLOBALS['single_language']=false;
    $many=$helper::signatures($profile,$lang,0,$more);
    check(count($many)>2000&&in_array('tours|es|destinations=location-25|types=type-25',$many,true),'candidate or per-object or language cap retained');
    check($more,'term page continuation missing');
    $nextTerms=$helper::signatures($profile,$lang,1,$more);
    check(in_array('tours|es|destinations=term-750',$nextTerms,true),'later term page lost');
    $GLOBALS['large_fixture']=false;$GLOBALS['window_fixture']=true;$GLOBALS['single_language']=true;
    require $root.'SEO/PublicationCache.php';require $root.'SEO/PublicationRegistry.php';
    $reflection=new \ReflectionClass(\DynamicFilterSEOBridge\SEO\PublicationRegistry::class);
    $publication=$reflection->newInstanceWithoutConstructor();
    $profiles=new \DynamicFilterSEOBridge\Config\ProfileRegistry();
    $profiles->profiles=['tours'=>$profile];
    $cache=new \DynamicFilterSEOBridge\SEO\PublicationCache($config);
    foreach(['config'=>$config,'profiles'=>$profiles,'languages'=>$lang,'cache'=>$cache] as $name=>$value){
        $reflection->getProperty($name)->setValue($publication,$value);
    }
    $GLOBALS['scheduled']=[];$GLOBALS['schedule_calls']=0;$hook=$publication::DISCOVERY_HOOK;$refreshHook=$publication::REFRESH_HOOK;
    $publication->scheduleDiscovery();$publication->scheduleDiscovery();
    check($GLOBALS['schedule_calls']===1&&wp_next_scheduled($hook)>time(),'duplicate/missing discovery event');
    $publication->scheduleRefresh();$publication->scheduleRefresh();
    check($GLOBALS['schedule_calls']===2&&wp_next_scheduled($refreshHook)>time(),'duplicate/missing refresh event');
    $refreshAt=wp_next_scheduled($refreshHook);
    unset($GLOBALS['scheduled'][$hook]);$publication->discoverNextBatch();
    check(wp_next_scheduled($refreshHook)===$refreshAt,'discovery modified refresh schedule');
    check($cache->get('automatic-discovery|tours')['window']===1&&wp_next_scheduled($hook)>time(),'worker did not persist continuation');
    unset($GLOBALS['scheduled'][$hook]);$publication->discoverNextBatch();
    $inventory=$cache->get('automatic-discovery|tours');
    check($inventory['completed_cycle']&&in_array('tours|en|destinations=later|types=cruise',$inventory['signatures'],true),'worker lost later discovery window');
    $GLOBALS['pages']=[];$queryCount=$GLOBALS['queries'];
    $cached=$reflection->getMethod('publicationSignatures')->invoke($publication,$profile);
    check(in_array('tours|en|destinations=later|types=cruise',$cached,true)&&$GLOBALS['pages']===[]&&$GLOBALS['queries']===$queryCount,'sitemap repeated discovery queries');
    $GLOBALS['fail_term_discovery']=true;
    $prior=$cache->get('automatic-discovery|tours');
    unset($GLOBALS['scheduled'][$hook]);$publication->discoverNextBatch();
    check($cache->get('automatic-discovery|tours')===$prior,'failed scan altered inventory');
    $GLOBALS['fail_term_discovery']=false;
    unset($GLOBALS['scheduled'][$refreshHook]);$pagesBefore=$GLOBALS['pages'];$queriesBefore=$GLOBALS['queries'];
    $publication->refreshEvidence();
    check(wp_next_scheduled($refreshHook)>time()&&$GLOBALS['pages']===$pagesBefore&&$GLOBALS['queries']===$queriesBefore,'refresh triggered discovery queries or failed reschedule');
    $config->migration='future_schema_unsupported';$publication->scheduleDiscovery();$publication->scheduleRefresh();
    check(wp_next_scheduled($hook)===false&&wp_next_scheduled($refreshHook)===false,'blocked migration retained job');
    $config->migration='ready';$config->on=false;$publication->scheduleDiscovery();
    check(wp_next_scheduled($hook)===false,'disabled global scheduled job');
    $config->on=true;$profiles->profiles=[];$publication->scheduleDiscovery();
    check(wp_next_scheduled($hook)===false,'no auto profiles scheduled job');
    $entry=file_get_contents(dirname(__DIR__).'/dynamic-filter-seo-bridge.php');
    $deactivation=explode('});',explode('register_deactivation_hook(__FILE__, static function () {',$entry,2)[1],2)[0];
    check(strpos($deactivation,"wp_clear_scheduled_hook('dfsb_automatic_publication_discovery')")!==false,'deactivation does not clear discovery event');
    check(strpos($deactivation,"wp_clear_scheduled_hook('dfsb_automatic_publication_refresh')")!==false,'deactivation does not clear refresh event');
    $refresh=\DynamicFilterSEOBridge\SEO\AutomaticEvidenceRefresh::class;
    $home='https://example.test/site/';
    $url='https://example.test/site/tours/jsf/jet-engine:archive/tax/destinations:cairo/';
    $GLOBALS['http_requests']=[];
    check($refresh::request($url,$home,'en'),'valid local visit not issued');
    check($refresh::eligibleUrl($url.'?lang=es',$home,'es'),'valid language query rejected');
    foreach([
        'https://other.test/site/tours/jsf/jet-engine:archive/tax/destinations:cairo/',
        str_replace('https:','http:',$url),
        str_replace('example.test','example.test:8443',$url),
        str_replace('example.test','admin@example.test',$url),
        str_replace('/site/','/outside/',$url),
        str_replace('/tours/','/../',$url),
        str_replace('/tours/','/%2e%2e/',$url),
        str_replace('cairo','cairo%2fadmin',$url),
        $url.'?action=delete',$url.'?lang=fr',$url.'#fragment'
    ] as $unsafe)check(!$refresh::request($unsafe,$home,'en'),'unsafe URL visited: '.$unsafe);
    check(count($GLOBALS['http_requests'])===1,'rejected URL reached transport');
    $args=$GLOBALS['http_requests'][0][1];
    check($args['redirection']===0&&$args['sslverify']===true&&$args['cookies']===[]&&$args['timeout']===5,'unsafe visit transport');
    $GLOBALS['http_code']=302;check(!$refresh::request($url,$home,'en'),'redirect treated as success');
    $GLOBALS['http_code']=503;check(!$refresh::request($url,$home,'en'),'failed visit treated as success');
    $GLOBALS['http_code']=200;
    $before=$cache->stats()['writes'];$refresh::request($url,$home,'en');
    check($cache->stats()['writes']===$before,'HTTP status created publication proof');
    check($args['headers']['X-MAD4B-BYPASS-CACHE']==='1'&&$args['headers']['Cache-Control']==='no-cache, no-store','missing existing origin bypass header');
    $identity='automatic-provider-observation|correlated';
    check($refresh::visit($url,$home,'en',$identity)==='origin_observation_missing','cached 200 treated as origin proof');
    $GLOBALS['origin_fixture']=static function($url,$args)use($refresh,$identity,$cache){
        $token=$args['headers']['X-DFSB-Observation-Token'];
        check($refresh::pendingMatches($token,$identity),'pending visit not visible to observer');
        check(!$refresh::pendingMatches($token,'other'),'wrong candidate accepted');
        $refresh::acknowledge($token,'other');
    };
    check($refresh::visit($url,$home,'en',$identity)==='origin_observation_missing','wrong candidate receipt accepted');
    $GLOBALS['origin_fixture']=static function($url,$args)use($refresh,$identity,$cache){
        $token=$args['headers']['X-DFSB-Observation-Token'];
        $row=['key'=>$identity,'contract'=>'dfsb.automatic-provider-observation.v1','observed_at'=>time(),'refresh_token_hash'=>hash('sha256',$token)];
        check($cache->setObservation($identity,$row),'fixture observation write failed');
        $refresh::acknowledge($token,$identity);
        $GLOBALS['last_probe_token']=$token;
    };
    check($refresh::visit($url,$home,'en',$identity)==='observed','exact origin receipt not recognized');
    check(!$refresh::pendingMatches($GLOBALS['last_probe_token'],$identity),'completed token remained pending');
    $GLOBALS['origin_fixture']=static function($url,$args)use($refresh,$identity,$cache){
        $token=$args['headers']['X-DFSB-Observation-Token'];
        $GLOBALS['fail_observation_write']=true;
        $row=['key'=>$identity,'contract'=>'dfsb.automatic-provider-observation.v1','observed_at'=>time(),'refresh_token_hash'=>hash('sha256',$token)];
        $written=$cache->setObservation($identity,$row);
        $GLOBALS['fail_observation_write']=false;
        check(!$written,'failed transient write reported success');
        if($written)$refresh::acknowledge($token,$identity);
    };
    check($refresh::visit($url,$home,'en',$identity)==='origin_observation_missing','failed evidence persistence acknowledged');
    unset($GLOBALS['origin_fixture']);
    check($refresh::visit($url,$home,'en',$identity)==='origin_observation_missing','old observation treated as fresh receipt');
    $source=file_get_contents($root.'SEO/PublicationRegistry.php');
    $writeBlock=strpos($source,"if(\$this->cache->setObservation(\$row['key'],\$row)){");
    $ackBlock=strpos($source,"if(\$correlated)AutomaticEvidenceRefresh::acknowledge(\$token,\$row['key']);");
    check($writeBlock!==false&&$ackBlock!==false&&$ackBlock>$writeBlock&&$ackBlock-$writeBlock<200,'runtime acknowledgement not bound to successful evidence persistence');
    $small=$refresh::plan(6,1,['seconds_per_candidate'=>0.2]);
    $largePlan=$refresh::plan(7500,1,['seconds_per_candidate'=>0.2]);
    $slow=$refresh::plan(7500,1,['seconds_per_candidate'=>4]);
    $backoff=$refresh::plan(7500,1,['seconds_per_candidate'=>0.2,'failures'=>2]);
    check($small['batch']===2&&$largePlan['batch']===60&&$slow['batch']===3&&$backoff['batch']===15,'adaptive batch mismatch');
    check($largePlan['capacity_limited']&&$largePlan['projected_cycle_seconds']>1800,'capacity shortfall hidden');
    check($refresh::plan(0,1)['batch']===0,'empty inventory scheduled work');
    $fastInterval=$refresh::plan(7500,1,['seconds_per_candidate'=>0.2],60);
    check($fastInterval['projected_cycle_seconds']<$largePlan['projected_cycle_seconds'],'independent faster refresh not reflected');
    check($refresh::nextInterval($largePlan,[])===60&&$refresh::nextInterval($small,[])===300&&$refresh::nextInterval($largePlan,['failures'=>1])===300,'adaptive cadence mismatch');
    $failure=$refresh::feedback([],1,5,1,1);
    check($failure['failures']===1&&$failure['retry_after']>time(),'origin failure did not back off');
    $recovered=$refresh::feedback($failure,10,1,10,0);
    check($recovered['failures']===0&&$recovered['seconds_per_candidate']<$failure['seconds_per_candidate'],'successful requests did not recover rate');
    $firstObservation='automatic-provider-observation|0';
    for($n=0;$n<750;$n++){
        $identity='automatic-provider-observation|'.$n;
        $cache->setObservation($identity,['key'=>$identity,'contract'=>'dfsb.automatic-provider-observation.v1','observed_at'=>time()]);
    }
    check($cache->getObservation($firstObservation)!==null&&$cache->getObservation('automatic-provider-observation|749')!==null,'observations evicted at old cache ceiling');
    foreach($GLOBALS['transient_ttls'] as $key=>$ttl){
        if(str_starts_with($key,'dfsb_obs_'))check($ttl>0&&$ttl<=1800,'observation TTL extended');
    }
    foreach(['expired'=>time()-1801,'future'=>time()+100] as $label=>$stamp){
        $identity='automatic-provider-observation|'.$label;
        $cache->setObservation($identity,['key'=>$identity,'contract'=>'dfsb.automatic-provider-observation.v1','observed_at'=>$stamp]);
        check($cache->getObservation($identity)===null,'invalid observation timestamp persisted');
    }
    $cache->invalidate();
    check($cache->getObservation($firstObservation)===null,'old epoch observation reused');
    $browser=\DynamicFilterSEOBridge\SEO\BrowserPublicationEvidence::class;
    $now=time();$identity=$helper::observationKey($renderContext);
    $plan=['oracle'=>$oracle,'identity'=>$identity,'issued_at'=>$now-10];
    $reports=[];
    foreach($browser::VIEWPORTS as $view){
        $reports[]=['contract'=>'dfsb.browser-publication-observation.v1','url'=>$oracle['url'],'signature'=>$oracle['signature'],
            'content_digest'=>$oracle['content_digest'],'viewport'=>$view,'observed_at'=>gmdate('Y-m-d\TH:i:s\Z',$now),
            'complete'=>true,'heading_matches'=>true,'segments_matched'=>$view['width']===400?0:1,'segments_expected'=>1,
            'language_matches'=>true,'status'=>$view['width']===400?'failed':'passed','authorizing'=>false,'certifies_publication'=>false];
    }
    $reduced=$browser::reduce($plan,$reports,$now);
    check(($reduced['status']??'')==='failed'&&$browser::failed($renderContext,$reduced,$now),'mobile failure not reduced');
    $ctx=$renderContext;$ctx['automatic_browser_evidence']=$reduced;
    $ctx['profile']['publication']['require_result_count_parity_for_publication']=false;
    check($policy->decide($ctx)['index']===true,'browser diagnostic incorrectly blocked native publication');
    $wrong=$ctx;$wrong['archive_path']='/other/';
    check(!$browser::failed($wrong,$reduced,$now),'cross candidate visual evidence reused');
    check(!$browser::failed($ctx,$reduced,$now+1800),'expired visual evidence reused');
    $wrong=$reports;$wrong[1]['url']='https://other.test/';
    check(!$browser::reduce($plan,$wrong,$now),'cross URL report accepted');
    $wrong=$reports;$wrong[1]['viewport']=$wrong[0]['viewport'];
    check(!$browser::reduce($plan,$wrong,$now),'duplicate viewport accepted');
    $wrong=$reports;$wrong[1]['status']='passed';
    check(!$browser::reduce($plan,$wrong,$now),'inconsistent status accepted');
    check(!$browser::reduce($plan,$reports,$now+901),'expired plan accepted');
    $reports[1]['status']='passed';$reports[1]['segments_matched']=1;
    $good=$browser::reduce($plan,$reports,$now);
    check(($good['status']??'')==='passed'&&!$browser::failed($ctx,$good,$now),'recovered browser observation failed');
    check($cache->setBrowserEvidence($identity,$reduced)&&$cache->getBrowserEvidence($identity)===$reduced,'visual evidence not stored');
    check($cache->setBrowserEvidence($identity,$good)&&$cache->getBrowserEvidence($identity)===$good,'visual recovery not stored');
    // Exercise the same policy and traversal used by publication: fresh
    // provider/render proof, current mobile defect, recovery, then expiry.
    $transition=$renderContext;
    $transition['profile']['publication']['require_result_count_parity_for_publication']=false;
    $transition['automatic_provider_observation']=$renderRow;
    $signature=$oracle['signature'];
    $walk=static function()use(&$transition,$policy,$cache,$identity,$signature,$oracle):iterable{
        $transition['automatic_browser_evidence']=$cache->getBrowserEvidence($identity);
        return \DynamicFilterSEOBridge\SEO\PublicationTraversal::eligible(
            [$transition['profile']],1,static fn($p)=>[$signature],
            static fn($p,$s)=>['url'=>$oracle['url'],'sitemap_included'=>$policy->decide($transition)['index']===true]);
    };
    check(count(iterator_to_array($walk(),false))===1,'fresh evidence not published');
    check($cache->setBrowserEvidence($identity,$reduced),'mobile regression not persisted');
    check(count(iterator_to_array($walk(),false))===1,'browser regression incorrectly removed native sitemap candidate');
    check($cache->setBrowserEvidence($identity,$good),'browser recovery not persisted');
    check(count(iterator_to_array($walk(),false))===1,'recovered candidate not republished');
    $transition['automatic_provider_observation']['observed_at']=$now-1801;
    check(count(iterator_to_array($walk(),false))===1,'diagnostic expiry removed native sitemap candidate');
    $transition['content_readiness']['ready']=false;check(iterator_to_array($walk(),false)===[],'ineligible native content retained');
    $cache->invalidate();check(!$cache->getBrowserEvidence($identity),'visual evidence survived invalidation');
    $source=file_get_contents($root.'SEO/PublicationRegistry.php');
    check(strpos($source,"!defined('WP_CLI')||!WP_CLI")!==false,'browser import must remain local CLI');
    check(strpos($source,"->claimRefreshBatch(\$profileId,\$this->config->revision(),1,true)")!==false,'independent browser cursor missing');
    $browserMethod=substr($source,strpos($source,'public function browserResult'),strpos($source,'public function observeElementorWidget')-strpos($source,'public function browserResult'));
    check(strpos($browserMethod,'->setBrowserEvidence(')<strpos($browserMethod,'delete_transient($key)'),'browser retry plan lost before durable evidence');
    check(strpos($source,'$persistCache=false;unset($this->candidateCache[$identity]);')!==false,'automatic candidate reused stale request cache');
    $traversal=\DynamicFilterSEOBridge\SEO\PublicationTraversal::class;
    $traverseProfiles=[
        ['id'=>'manual','enabled'=>true,'publication'=>['sitemap'=>true,'max_publication_urls'=>2]],
        ['id'=>'auto','enabled'=>true,'publication'=>['sitemap'=>true,'metadata'=>true,'auto_publish'=>true,'max_publication_urls'=>1]],
        ['id'=>'disabled','enabled'=>false,'publication'=>['sitemap'=>true,'auto_publish'=>true]],
        ['id'=>'manual2','enabled'=>true,'publication'=>['sitemap'=>true,'max_publication_urls'=>5]]
    ];
    $walk=static function()use($traversal,$traverseProfiles){
        return $traversal::eligible($traverseProfiles,3,
            static function($p){for($n=1;$n<=($p['id']==='auto'?7500:10);$n++)yield (string)$n;},
            static function($p,$s){return ['url'=>$p['id'].'/'.$s,'sitemap_included'=>$p['id']!=='auto'||(int)$s%2===0];});
    };
    check($traversal::count($walk())===3753,'automatic publication still truncated or legacy limits lost');
    check($traversal::count($walk(),500)===500,'explicit diagnostic limit lost');
    $tail=iterator_to_array($traversal::page($walk(),500,8),false);
    check(count($tail)===253&&$tail[252]['url']==='manual2/1','final sitemap page lost candidates');
    $middle=iterator_to_array($traversal::page($walk(),500,2),false);
    check(count($middle)===500&&$middle[0]['url']==='auto/998','page offset mismatch');
    check(iterator_to_array($traversal::page($walk(),500,9),false)===[],'out of range page returned links');
    check(iterator_to_array($traversal::page($walk(),1000,PHP_INT_MAX),false)===[],'page arithmetic overflow');
    $source=file_get_contents($root.'SEO/PublicationRegistry.php');
    check(strpos($source,'$inventory->eligiblePageRows($id,$revision,$epoch,$now,$offset,$take)')!==false,'SQL offset missing');
    check(strpos($source,'DiscoveryInventory::UNTIL_INVALIDATED')!==false&&strpos($source,'automatic_observation_expires_at')===false,'native eligibility expires on a diagnostic clock');
    check(strpos($source,'$inventory->installPublicationIndex();')!==false,'worker index initialization missing');
    $pageRows=range(1,10);$passes=0;$evaluated=0;
    $repaired=$traversal::repairedPage(static function(bool &$changed)use(&$pageRows,&$passes,&$evaluated):\Generator{
        $passes++;
        foreach(array_slice($pageRows,2,3) as $item){
            $evaluated++;
            if($item===3||$item===4){
                $pageRows=array_values(array_diff($pageRows,[$item]));
                $changed=true;continue;
            }
            yield $item;
        }
    });
    check($repaired===[5,6,7]&&$passes===2&&$evaluated===6,'page repair failed to refill after stale entries');
    $passes=0;
    check($traversal::repairedPage(static function(bool &$changed)use(&$passes):\Generator{$passes++;$changed=true;yield $passes;})===[2]&&$passes===2,'repair must not loop indefinitely');
    check(strpos($source,'AutomaticEvidenceRefresh::visit(')===false&&strpos($source,'indexObservedCandidate(')===false,'publication requires origin visits');
    check(strpos($source,'$inventory->discardEligibility($id,$revision,$epoch,$signature,$row[\'expires_at\'])')!==false,'conditional cleanup missing');
    function absint($v){return abs((int)$v);}
    function sanitize_text_field($v){return trim(strip_tags((string)$v));}
    require_once $root.'Runtime/RuntimeQueryBindingResolver.php';
    $nativeQuery=new class {public $id=42;public $query_id=null;public function get_query_type(){return 'posts';}public function get_query_args(){return ['post_type'=>['tour']];}};
    $queries=[$nativeQuery];
    $documents=[['id'=>12,'data'=>[
        ['id'=>'listing','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'native-grid','custom_query'=>'yes','custom_query_id'=>'42']],
        ['id'=>'filter','elType'=>'widget','widgetType'=>'jet-smart-filters-checkboxes','settings'=>['query_id'=>'native-grid','content_provider'=>'jet-engine']]
    ]]];
    $topology=new \DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer(static function()use(&$documents){return $documents;},static function()use(&$queries){return $queries;});
    $identityResolver=new \DynamicFilterSEOBridge\JetEngine\QueryIdentityResolver(static function()use(&$queries){return $queries;});
    $resolver=new \DynamicFilterSEOBridge\Runtime\RuntimeQueryBindingResolver($topology,$identityResolver);
    $topology->discover(true,false);
    $bound=$resolver->resolve('jet-engine','native-grid');
    check($bound['resolved']&&$bound['query_builder_internal_id']==='42'&&$bound['query_builder_custom_query_id']===''&&$bound['source']==='elementor_runtime_topology_internal','native listing locator failed');
    check(!$resolver->resolve('jet-engine','42')['resolved'],'bare provider number became internal locator');
    $cachedTopology=$topology->discover();
    $sharedClass=\DynamicFilterSEOBridge\Diagnostics\InventoryNativeQueryBinding::class;
    $snapshotBuilder=['identity_index_complete'=>true,'identity_index'=>[['id'=>'42','custom_query_id'=>'','type'=>'posts','post_types'=>['tour'],'post_type_bounded'=>true]]];
    $snapshotDecision=$sharedClass::resolveSnapshotTopology('jet-engine','native-grid',[],$snapshotBuilder,$cachedTopology);
    check($snapshotDecision['resolved']&&$snapshotDecision['source']===$bound['source']&&$snapshotDecision['query_builder_internal_id']===$bound['query_builder_internal_id'],'runtime and inventory topology binding disagree');
    $snapshotBuilder['identity_index'][0]['post_types']=['other'];
    check(!$sharedClass::resolveSnapshotTopology('jet-engine','native-grid',[],$snapshotBuilder,$cachedTopology)['resolved'],'changed snapshot post types accepted');
    $wrongLookup=static fn($id,$internal)=>['resolved'=>true,'internal_query_id'=>'42','custom_query_id'=>'','type'=>'posts','post_types'=>['other']];
    check(!$sharedClass::resolveTopology('jet-engine','native-grid',$cachedTopology,['reason'=>'query_identity_not_found'],$wrongLookup)['resolved'],'changed runtime post types accepted');
    $partial=$cachedTopology;$partial['bindings_truncated']=true;
    check(!$sharedClass::resolveTopology('jet-engine','native-grid',$partial,['reason'=>'query_identity_not_found'],$wrongLookup)['resolved'],'partial topology accepted');
    $internalProof=$proof;$internalProof['query_builder_custom_query_id']='';$internalProof['binding_source']=$bound['source'];
    check($helper::freshCountMatches($live,$internalProof),'native binding count proof rejected');
    unset($internalProof['binding_source']);check(!$helper::freshCountMatches($live,$internalProof),'unbound empty custom ID accepted');
    $saved=$documents;$documents[0]['data'][1]['settings']['query_id']='other-grid';$topology->discover(true,false);
    check(!$resolver->resolve('jet-engine','native-grid')['resolved'],'unmatched filter surface accepted');
    $documents=$saved;$queries[]=clone $nativeQuery;$topology->discover(true,false);
    check(!$resolver->resolve('jet-engine','native-grid')['resolved'],'duplicate internal ID accepted');
    $queries=[$nativeQuery];$documents=$saved;$second=clone $nativeQuery;$second->id=43;$queries[]=$second;
    $documents[0]['data'][]=['id'=>'second','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'native-grid','custom_query'=>'yes','custom_query_id'=>'43']];
    $topology->discover(true,false);check(!$resolver->resolve('jet-engine','native-grid')['resolved'],'ambiguous listing accepted');
    $topology->invalidate();
    // Full catalogue beyond every former binding/element/query surface ceiling.
    $queries=[];$documents=[];
    for($n=1;$n<=2105;$n++){
        $q=clone $nativeQuery;$q->id=$n;$queries[]=$q;
        if($n<=601||$n===2105){
            $nodes=[];
            for($i=0;$i<18;$i++)$nodes[]=['id'=>'heading-'.$i,'elType'=>'widget','widgetType'=>'heading','settings'=>[]];
            $nodes[]=['id'=>'listing','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'grid-'.$n,'custom_query'=>'yes','custom_query_id'=>(string)$n]];
            for($i=0;$i<4;$i++)$nodes[]=['id'=>'filter-'.$i,'elType'=>'widget','widgetType'=>'jet-smart-filters-checkboxes','settings'=>['query_id'=>'grid-'.$n,'content_provider'=>'jet-engine']];
            $documents[]=['id'=>$n,'data'=>$nodes];
        }
    }
    $large=$topology->discover(true,false);
    check(!$large['truncated']&&!$large['bindings_truncated']&&!$large['query_surfaces_truncated'],'large topology clipped');
    check($large['templates_processed']===602&&$large['query_builder_records_observed']===2105&&$large['binding_count']===602&&$large['query_surface_count']===2408&&$large['elements_scanned']===13846,'large topology coverage mismatch');
    check($resolver->resolve('jet-engine','grid-2105')['resolved'],'late binding not discovered');
    $checkpoint=[];$ticks=0;
    do{
        $resumed=new \DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer(static function()use(&$documents){return $documents;},static function()use(&$queries){return $queries;});
        $step=$resumed->scanBatch($checkpoint,100);$ticks++;
        $checkpoint=json_decode(json_encode($checkpoint),true);
        if(($step['scan_state']??'')==='pending'){
            check(!$step['available']&&!$step['bindings']&&$step['truncated'],'partial scan exposed binding');
            check($step['documents_processed']===$ticks*100,'resume cursor not monotonic');
        }
    }while(($step['scan_state']??'')==='pending'&&$ticks<10);
    check($ticks===7&&$step===$large&&$checkpoint===[],'resumed scan differs from full scan');
    $checkpoint=[];$first=$topology->scanBatch($checkpoint,100);
    $queries[0]->query_id='changed-during-scan';
    $restart=$topology->scanBatch($checkpoint,100);
    check($restart['documents_processed']===100,'query inventory change did not restart checkpoint');
    $queries[0]->query_id=null;$checkpoint=[];

    $GLOBALS['topology_data']=[];$GLOBALS['topology_pages']=[];$GLOBALS['topology_reads']=[];
    foreach($documents as $document)$GLOBALS['topology_data'][$document['id']]=json_encode($document['data']);
    $nativeCatalogue=new \DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer(null,static function()use(&$queries){return $queries;});
    $paged=$nativeCatalogue->discover(true,false);
    check($paged['templates_processed']===602&&$paged['binding_count']===602&&$GLOBALS['topology_pages']===range(1,7)&&count($GLOBALS['topology_reads'])===602,'native catalogue paging incomplete');
    $GLOBALS['repeat_topology_page']=true;$broken=$nativeCatalogue->discover(true,false);
    check(!$broken['available']&&$broken['binding_count']===0,'repeated catalogue page treated as complete');
    unset($GLOBALS['repeat_topology_page']);
    $GLOBALS['topology_data'][2105]='{broken';$broken=$nativeCatalogue->discover(true,false);
    check($broken['truncated'],'malformed document treated as complete');
    unset($GLOBALS['topology_data']);
    $documents[]=['id'=>3000,'data'=>[['id'=>'conflict','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'grid-2105','custom_query'=>'yes','custom_query_id'=>'1']]]];
    $topology->discover(true,false);
    check(!$resolver->resolve('jet-engine','grid-2105')['resolved'],'late topology conflict missed');
    $documents=[['id'=>1,'data'=>[['id'=>'ref','widgetType'=>'template','settings'=>['template_id'=>2]]]]];
    $refs=new \DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer(static function()use(&$documents){return $documents;},static fn()=>[],static fn($id)=>$id<=120?[['id'=>'ref','widgetType'=>'template','settings'=>['template_id'=>$id===120?1:$id+1]]]:[]);
    $deep=$refs->discover(true,false);
    check(!$deep['truncated']&&$deep['templates_processed']===120&&$deep['referenced_templates_scanned']===119&&$deep['template_reference_count']===120,'deep reference graph clipped');
    check(in_array('cycle_detected',array_column($deep['template_references'],'status'),true),'reference cycle not terminated');
    $topology->invalidate();
    require_once $root.'JetSmartFilters/FilterDefinitionInspector.php';
    $filterDocs=[];
    for($n=1;$n<=602;$n++){
        $nodes=[];
        for($i=0;$i<20;$i++)$nodes[]=['id'=>'heading-'.$i,'widgetType'=>'heading'];
        for($i=0;$i<2;$i++)$nodes[]=['id'=>'filter-'.$i,'widgetType'=>'jet-smart-filters-checkboxes','settings'=>['filter_id'=>$n,'query_id'=>'grid-'.$n,'content_provider'=>'jet-engine']];
        $filterDocs[]=['id'=>$n,'data'=>$nodes];
    }
    $inspector=new \DynamicFilterSEOBridge\JetSmartFilters\FilterDefinitionInspector(static fn()=>$filterDocs,static fn($id)=>['data_source'=>'taxonomies','source_taxonomy'=>'destinations','query_var'=>'_tax_query::types']);
    $report=$inspector->inspect(true);
    check($report['evidence_complete']&&!$report['surfaces_truncated']&&$report['templates_scanned']===602&&$report['elements_scanned']===13244&&$report['surface_count']===1204&&count($report['drift'])===1204,'filter inspector clipped late evidence');
    $GLOBALS['topology_data']=[];$GLOBALS['topology_pages']=[];$GLOBALS['topology_reads']=[];
    foreach($filterDocs as $document)$GLOBALS['topology_data'][$document['id']]=json_encode($document['data']);
    $nativeFilters=new \DynamicFilterSEOBridge\JetSmartFilters\FilterDefinitionInspector(null,static fn($id)=>['data_source'=>'taxonomies','source_taxonomy'=>'destinations']);
    $report=$nativeFilters->inspect(true);
    check($report['evidence_complete']&&$report['surface_count']===1204&&$GLOBALS['topology_pages']===range(1,7),'native filter catalogue incomplete');
    unset($GLOBALS['topology_data']);
    // Exercise native worker admission, checkpoint durability and atomic promotion
    // using separate instances and the WordPress option/lock interfaces.
    class TopologyFixtureManager{
        public static function instance(){return new self();}
        public function get_queries(){return $GLOBALS['worker_queries'];}
    }
    class_alias(TopologyFixtureManager::class,'Jet_Engine\Query_Builder\Manager');
    $GLOBALS['wpdb']=new class{
        public $options='fixture_options',$last_error='';
        public function prepare($sql,$args){return $sql;}
        public function get_var($sql){return str_contains($sql,'GET_LOCK')&&!empty($GLOBALS['deny_scan_lock'])?'0':'1';}
        public function esc_like($s){return $s;}
        public function get_col($sql){
            $active=$GLOBALS['options']['dfsb_topology_scan_checkpoint']['run']??'';
            $complete=$GLOBALS['options']['dfsb_topology_scan_complete']['checkpoint']['run']??'';
            return array_slice(array_values(array_filter(array_keys($GLOBALS['options']),static fn($k)=>str_starts_with($k,'dfsb_topology_part_')&&($active===''||!str_starts_with($k,'dfsb_topology_part_'.$active.'_'))&&($complete===''||!str_starts_with($k,'dfsb_topology_part_'.$complete.'_')))),0,20);
        }
    };
    $GLOBALS['worker_queries']=[];
    $GLOBALS['fixture_filter_meta']=[];
    $GLOBALS['topology_data']=[];$GLOBALS['topology_pages']=[];$GLOBALS['topology_reads']=[];
    for($n=1;$n<=205;$n++){
        $q=clone $nativeQuery;$q->id=$n;$GLOBALS['worker_queries'][]=$q;
        $GLOBALS['fixture_filter_meta'][$n]=['_data_source'=>'taxonomies','_source_taxonomy'=>'destinations','_query_var'=>'_tax_query::types'];
        $GLOBALS['topology_data'][$n]=json_encode([
            ['id'=>'listing','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>'grid-'.$n,'custom_query'=>'yes','custom_query_id'=>(string)$n]],
            ['id'=>'filter','widgetType'=>'jet-smart-filters-checkboxes','settings'=>['filter_id'=>$n,'query_id'=>'grid-'.$n,'content_provider'=>'jet-engine']]
        ]);
    }
    $class=\DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer::class;
    $worker=new $class();
    $worker->registerInvalidationHooks();
    $scheduledHook=array_values(array_filter($GLOBALS['fixture_hooks']['init'],static fn($h)=>$h['callback']===[$worker,'scheduleScan']));
    check(count($scheduledHook)===1&&$scheduledHook[0]['accepted_args']===0,'WordPress init must not pass its empty action argument into typed delay');
    ($scheduledHook[0]['callback'])(...array_slice([''],0,$scheduledHook[0]['accepted_args']));
    check(($worker->discover()['scan_state']??'')==='pending'&&wp_next_scheduled($class::SCAN_HOOK),'runtime must not build on page request');
    check(count($GLOBALS['topology_reads'])===0,'public request scanned documents');
    $tick=static function()use($class){wp_clear_scheduled_hook($class::SCAN_HOOK);(new $class())->runScan();};
    $tick();$saved=get_option($class::CHECKPOINT);
    $store=\DynamicFilterSEOBridge\Runtime\TopologyCheckpoint::class;
    $part1='dfsb_topology_part_'.$saved['run'].'_1';$firstPart=get_option($part1);
    check($saved['parts']===1&&!isset($saved['scan']['bindings'])&&count($firstPart['delta']['bindings'])===100,'manifest rewrites full graph');
    check($saved['scan']['queueIndex']===100&&!get_option($class::COMPLETE),'first checkpoint not saved');
    $GLOBALS['deny_scan_lock']=true;$tick();unset($GLOBALS['deny_scan_lock']);
    check(get_option($class::CHECKPOINT)===$saved,'contending worker advanced checkpoint');
    $GLOBALS['fail_option_write']=$class::CHECKPOINT;$tick();unset($GLOBALS['fail_option_write']);
    check(get_option($class::CHECKPOINT)===$saved,'failed write lost prior checkpoint');
    $GLOBALS['fail_part_write']=true;
    // Remove the uncommitted second part from the failed manifest write
    // to exercise a failure before any new chunk is persisted.
    delete_option('dfsb_topology_part_'.$saved['run'].'_2');
    $tick();unset($GLOBALS['fail_part_write']);
    check(get_option($class::CHECKPOINT)===$saved,'failed chunk write advanced manifest');
    $tick();$secondManifest=get_option($class::CHECKPOINT);
    check($secondManifest['scan']['queueIndex']===200&&$secondManifest['parts']===2,'worker did not resume');
    check(get_option($part1)===$firstPart,'first chunk rewritten');
    check(count($firstPart['delta']['listingDocuments'])===100&&!isset($saved['scan']['listingDocuments']),'listing evidence not checkpointed incrementally');
    check(count($firstPart['delta']['filterSurfaces'])===100&&count($firstPart['delta']['filterDefinitions'])===100,'filter inspection not persisted with topology');
    $part2='dfsb_topology_part_'.$saved['run'].'_2';$secondPart=get_option($part2);
    check(count($secondPart['delta']['bindings'])===100&&count($secondPart['delta']['querySurfaces'])===100&&!isset($secondPart['delta']['templates']),'second chunk contains earlier results');
    $working=$store::load($secondManifest,true);
    check($working['queueIndex']===200&&count($working['filterDefinitions'])===200&&count($working['scanned'])===200,'working checkpoint lost discovery state');
    foreach($store::OBSERVATIONS as $field)check($working[$field]===[],'working checkpoint restored historical '.$field);
    $historical=$store::restoreObservations($secondManifest);
    check(count($historical['bindings'])===200&&count($historical['listingDocuments'])===200&&count($historical['filterSurfaces'])===200,'historical observations lost');
    check(count($store::load($secondManifest)['bindings'])===200,'chunk replay lost earlier bindings');
    delete_option($part2);check($store::load($secondManifest)===[]&&$store::load($secondManifest,true)===[],'missing chunk accepted');
    $rejected=false;try{$store::restoreObservations($secondManifest);}catch(\RuntimeException $error){$rejected=true;}
    check($rejected,'missing historical chunk accepted at finalization');
    update_option($part2,$secondPart,false);
    $bad=$secondPart;$bad['delta']['bindings']=[];update_option($part2,$bad,false);
    check($store::load($secondManifest)===[],'corrupt chunk accepted');
    update_option($part2,$secondPart,false);
    $GLOBALS['fail_option_write']=$class::COMPLETE;$tick();unset($GLOBALS['fail_option_write']);
    $finalSaved=get_option($class::CHECKPOINT);
    check($finalSaved['scan']['queueIndex']===205&&$finalSaved['parts']===3&&!get_option($class::COMPLETE),'failed pointer publication lost final checkpoint');
    $beforeRetry=count($GLOBALS['topology_reads']);$tick();
    check(count($GLOBALS['topology_reads'])===$beforeRetry,'publication retry rescanned documents');
    $pointer=get_option($class::COMPLETE);$readsBeforeFull=count($GLOBALS['topology_reads']);$complete=['snapshot'=>(new $class())->discover()];
    check(count($GLOBALS['topology_reads'])===$readsBeforeFull,'full report rescanned documents');
    check(!isset($pointer['snapshot'])&&count($pointer['route_digests'])>1,'complete pointer contains full inventory');
    check($complete['snapshot']['templates_processed']===205&&$complete['snapshot']['binding_count']===205&&!get_option($class::CHECKPOINT),'complete snapshot not promoted');
    check(count($complete['snapshot']['listing_documents'])===205&&$complete['snapshot']['query_surface_count']===205,'final historical observations incomplete');
    check((new $class())->discover()['binding_count']===205,'complete snapshot unavailable');
    $shared=$complete['snapshot']['filter_definition_inspection'];
    check($shared['surface_count']===205&&$shared['definition_count']===205&&$shared['drift_count']===205&&$shared['evidence_complete'],'shared filter report incomplete');
    $reads=count($GLOBALS['topology_reads']);
    $GLOBALS['option_reads']=[];
    $narrow=(new $class())->discoverBinding('jet-engine','grid-205');
    $readKeys=$GLOBALS['option_reads'];unset($GLOBALS['option_reads']);
    $prefix=$class::COMPLETE_PREFIX.$pointer['run'].'_';
    check($narrow['available']&&count($narrow['bindings'])===1&&count($narrow['query_surfaces'])===1&&$narrow['bindings'][0]['provider_query_id']==='grid-205','narrow route coverage mismatch');
    check(!in_array($prefix.'inventory',$readKeys,true)&&!in_array($prefix.'filters',$readKeys,true)&&!in_array($part1,$readKeys,true)&&!in_array($part2,$readKeys,true),'binding reader loaded full report');
    $bucket=substr(hash('sha256','jet-engine|grid-205'),0,2);$key=$prefix.'route_'.$bucket.'_'.array_key_last($pointer['route_digests'][$bucket]);$section=get_option($key);
    delete_option($key);check(!(new $class())->discoverBinding('jet-engine','grid-205')['available'],'missing expected route shard accepted');
    update_option($key,[]);check(!(new $class())->discoverBinding('jet-engine','grid-205')['available'],'corrupt route shard accepted');
    update_option($key,$section);
    $absent=(new $class())->discoverBinding('jet-engine','absent-grid');
    check($absent['available']&&!$absent['bindings'],'unobserved route not represented');
    $GLOBALS['option_reads']=[];
    $read=(new \DynamicFilterSEOBridge\JetSmartFilters\FilterDefinitionInspector())->inspect();
    check($read===$shared&&count($GLOBALS['topology_reads'])===$reads,'filter reader rescanned documents');
    check(!in_array($prefix.'inventory',$GLOBALS['option_reads'],true),'filter reader loaded full inventory');unset($GLOBALS['option_reads']);
    $listingInspector=new \DynamicFilterSEOBridge\Diagnostics\ListingConfigurationInspector();
    $listingTopology=$complete['snapshot'];
    $routeShared=$listingInspector->inspectRoute('grid-205',$listingTopology,[]);
    check($routeShared['source']==='shared_topology_listing_documents'&&$routeShared['templates_scanned']===1&&$routeShared['elements_scanned']===2&&!$routeShared['truncated'],'late listing snapshot missing');
    check(count($GLOBALS['topology_reads'])===$reads,'listing reader rescanned documents');
    unset($listingTopology['listing_documents']);
    $routeExplicit=$listingInspector->inspectRoute('grid-205',$listingTopology,[]);
    $routeExplicit['source']=$routeShared['source'];
    check($routeShared===$routeExplicit,'shared and standalone listing reports differ');
    $listingTopology=$complete['snapshot'];unset($listingTopology['listing_documents'][205]);
    $missing=$listingInspector->inspectRoute('grid-205',$listingTopology,[]);
    check($missing['truncated']&&$missing['templates_scanned']===0,'missing listing document accepted');
    $explicit=(new \DynamicFilterSEOBridge\JetSmartFilters\FilterDefinitionInspector())->inspect(true);
    $explicit['cache_scope']='shared_topology_snapshot';
    check($explicit===$shared,'shared and standalone filter reports differ');
    check(get_option($part1)&&get_option($part2)&&$pointer['checkpoint']['parts']===3,'completed raw parts not retained');
    check(!get_option($prefix.'inventory')&&!get_option($prefix.'filters'),'worker materialized full diagnostic reports');
    $tick();check(get_option($class::COMPLETE)===$pointer&&get_option($class::CHECKPOINT)['scan']['queueIndex']===100,'periodic scan replaced complete snapshot early');
    check((new $class())->discoverBinding('jet-engine','grid-205')['available'],'last complete pointer not retained');
    $worker->documentMetaChanged(1,1,'_listing_data');check(($worker->discover()['scan_state']??'')==='pending','listing metadata invalidation failed');
    $worker->documentMetaChanged(1,1,'_source_taxonomy');check(($worker->discover()['scan_state']??'')==='pending','invalidated snapshot reused');
    check(!(new \DynamicFilterSEOBridge\JetSmartFilters\FilterDefinitionInspector())->inspect()['evidence_complete'],'partial filter report accepted');
    check(!(new $class())->discoverBinding('jet-engine','grid-205')['available'],'invalidated route shard reused');
    $tick();check(get_option($class::CHECKPOINT)['generation']!==$saved['generation']&&get_option($class::CHECKPOINT)['scan']['queueIndex']===100,'generation did not restart scan');
    $tick();$tick();
    $GLOBALS['worker_queries'][0]->query_id='new-native-id';
    check(($worker->discover()['scan_state']??'')==='pending','changed live query identity reused old snapshot');
    check(!(new $class())->discoverBinding('jet-engine','grid-205')['available'],'narrow query fingerprint missed custom identity change');
    unset($GLOBALS['wpdb'],$GLOBALS['topology_data'],$GLOBALS['worker_queries']);
    $entry=file_get_contents(dirname(__DIR__).'/dynamic-filter-seo-bridge.php');
    check(strpos($entry,"wp_clear_scheduled_hook('dfsb_runtime_topology_scan')")!==false,'deactivation missing topology cron cleanup');
    // Native dependency runner executes hermetic PHP fixtures. Verify the
    // actual admin source boundary here as well as in the Python UI contract.
    $admin=file_get_contents($root.'Admin/PublicationPage.php');
    $start=strpos($admin,'public function saveStructuredProfile():void{');
    $end=strpos($admin,'private function jsonDownload',$start);
    $save=substr($admin,$start,$end-$start);
    $write=strpos($save,'$pub[\'auto_publish\']=isset($_POST[\'auto_publish\'])');
    check($write!==false,'automatic publication setting not persisted');
    foreach (["current_user_can('manage_options')","checkActionNonce('etg_dfsb_save_structured_profile'","OptionMutationGate::acquire(Configuration::OPTION_NAME)",
        'hash_equals($expectedRevision,$this->config->revision())','$this->config->enabled()'] as $guard) {
        $position=strpos($save,$guard);
        check($position!==false&&$position<$write,'admin guard missing before automatic setting: '.$guard);
    }
    $persist=strpos($save,'update_option(Configuration::OPTION_NAME,$target,false)');
    check($persist!==false&&$persist>$write&&strpos($save,'get_option(Configuration::OPTION_NAME,array())!==$target')!==false,'config write/readback boundary missing');
    echo "DFSB_AUTOMATIC_PUBLICATION: PASS\n";
}
