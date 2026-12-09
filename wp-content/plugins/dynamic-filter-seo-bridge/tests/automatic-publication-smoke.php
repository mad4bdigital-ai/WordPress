<?php
namespace DynamicFilterSEOBridge\Config {
    class Configuration { public function get($k,$default=null){return $default;} public function revision(){return 'fixture';} }
    class ProfileRegistry { public static function taxonomySetSignature($f){$keys=array_keys($f);sort($keys);return implode('+',$keys);} }
}
namespace {
    class WP_Term { public $term_id,$taxonomy,$slug; public function __construct($id,$taxonomy,$slug){$this->term_id=$id;$this->taxonomy=$taxonomy;$this->slug=$slug;} }
    function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
    function sanitize_title($v){return sanitize_key($v);}
    function get_taxonomy($t){return (object)['public'=>true,'object_type'=>['tour']];}
    function get_terms($args){$GLOBALS['queries']++;return [new WP_Term(1,$args['taxonomy'],'cairo'),new WP_Term(2,$args['taxonomy'],'missing-translation')];}
    function check($ok,$message){if(!$ok)throw new \RuntimeException($message);}
    $root=dirname(__DIR__).'/includes/';
    require $root.'Language/LanguageResolverInterface.php';
    require $root.'SEO/AutomaticPublication.php';
    require $root.'SEO/CombinationRegistry.php';
    require $root.'SEO/IndexingPolicy.php';
    class Languages implements \DynamicFilterSEOBridge\Language\LanguageResolverInterface {
        public function currentLanguage():string{return 'en';}
        public function languageForUri(?string $uri):string{return 'en';}
        public function activeLanguages():array{return ['en'=>[], 'es'=>[]];}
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
    check(count($signatures)===4&&in_array('tours|es|destinations=cairo',$signatures,true),'automatic sitemap candidates / language scope');
    check(!in_array('tours|es|destinations=missing-translation',$signatures,true)&&$GLOBALS['queries']===2,'translation fallback or forbidden shape discovered');
    $ctx=['profile'=>$profile,'profile_id'=>'tours','language'=>'en','active'=>true,'in_scope'=>true,'scope_valid'=>true,'runtime_ready'=>true,
        'filters'=>['destinations'=>'cairo'],'provider_observed'=>true,'provider_observation_matches_url'=>true,'content_readiness'=>['ready'=>true],
        'result_count'=>3,'result_count_authoritative'=>true];
    $ctx['combination_authority']=$registry->evaluate($ctx);
    check($ctx['combination_authority']['source']==='automatic_profile_policy'&&$policy->decide($ctx)['index']===true,'eligible automatic term requires no manual approval');
    foreach(['provider_observed','result_count_authoritative','runtime_ready'] as $key){$bad=$ctx;$bad[$key]=false;check($policy->decide($bad)['index']===false,'unsafe automatic decision '.$key);}
    $bad=$ctx;$bad['result_count']=2;check($policy->decide($bad)['index']===false,'minimum count bypass');
    $bad=$ctx;$bad['content_readiness']['ready']=false;check($policy->decide($bad)['index']===false,'thin content bypass');
    $bad=$ctx;$bad['translation_fallback']=true;check($policy->decide($bad)['index']===false,'translation fallback bypass');
    $bad=$ctx;$bad['state_transport']='ajax';check($policy->decide($bad)['index']===false,'AJAX bypass');
    $bad=$ctx;$bad['evidence_only']=true;$bad['publication_evaluation']=true;check($policy->decide($bad)['index']===false,'missing background provider evidence bypass');
    $bad=$ctx;$bad['profile']['publication']['auto_publish']=false;$bad['combination_authority']=$registry->evaluate($bad);check($policy->decide($bad)['index']===false,'disabled auto mode bypass');
    check($helper::signatures($bad['profile'],$lang)===$profile['indexable_combinations'],'disabled auto mode discovered terms');
    check(!$helper::allows($profile,['destinations'=>'cairo','types'=>'day']),'unobserved multi-term discovery');
    echo "DFSB_AUTOMATIC_PUBLICATION: PASS\n";
}
