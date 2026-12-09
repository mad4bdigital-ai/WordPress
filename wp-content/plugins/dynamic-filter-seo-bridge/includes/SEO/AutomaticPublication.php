<?php
namespace DynamicFilterSEOBridge\SEO;

use DynamicFilterSEOBridge\Language\LanguageResolverInterface;

require_once __DIR__ . '/RenderedContentObservation.php';

/** Bounded native discovery, never a standalone publication/configuration grant. */
final class AutomaticPublication {
    // Page size controls query work, never the number of retained signatures.
    private const TERM_PAGE_SIZE = 500;
    private const POST_PAGE_SIZE = 120;
    private const MAX_POST_PAGES = 5;

    public static function allows(array $profile, array $filters): bool {
        $depth=count($filters);
        if (empty($profile['enabled']) || empty($profile['publication']['auto_publish'])
            || empty($profile['publication']['metadata']) || $depth<1
            || $depth>max(1,(int)($profile['max_filters']??3))
            || count((array)($profile['routes']??array()))!==1
            || ($profile['canonical_mode']??'filtered')!=='filtered') return false;
        ksort($filters,SORT_STRING);
        if (!in_array(implode('+',array_keys($filters)),(array)($profile['allowed_taxonomy_sets']??array()),true)) return false;
        foreach ($filters as $taxonomy=>$slug) {
            if (!is_string($slug) || $slug==='' || !isset($profile['taxonomy_rules'][$taxonomy])
                || !self::publicTaxonomy($profile,(string)$taxonomy)) return false;
        }
        return $depth!==1 || !empty($profile['taxonomy_rules'][array_key_first($filters)]['index_single']);
    }

    private static function publicTaxonomy(array $profile,string $taxonomy): bool {
        if (!function_exists('get_taxonomy')) return false;
        $object=get_taxonomy($taxonomy);
        return $object && !empty($object->public)
            && (bool)array_intersect((array)$object->object_type,(array)($profile['post_types']??array()));
    }

    private static function exactSlug($term,string $taxonomy,string $language,LanguageResolverInterface $languages): string {
        if (!$term instanceof \WP_Term || $term->taxonomy!==$taxonomy) return '';
        $resolved=$languages->resolve($term,$taxonomy,$language);
        $translated=$resolved['term']??null;
        if (!empty($resolved['translation_fallback']) || !$translated instanceof \WP_Term
            || $translated->taxonomy!==$taxonomy || (int)$translated->term_id!==(int)$term->term_id) return '';
        return sanitize_title((string)$translated->slug);
    }

    public static function freshCountMatches(array $context,array $probe): bool {
        $expected=(array)($context['profile']['post_types']??[]);
        $actual=(array)($probe['post_types']??[]);
        $expected=array_values(array_unique($expected));$actual=array_values(array_unique($actual));
        sort($expected,SORT_STRING);sort($actual,SORT_STRING);
        return !empty($probe['authoritative']) && is_numeric($probe['count']??null)
            && (int)$probe['count']>=0 && $expected && $expected===$actual
            && ($context['provider']??'')==='jet-engine'
            && !empty($context['query_id']) && ($probe['provider_query_id']??'')===$context['query_id']
            && !empty($probe['internal_query_id']) && (!empty($probe['query_builder_custom_query_id'])
                || (($probe['query_builder_custom_query_id']??null)===''&&($probe['binding_source']??'')==='elementor_runtime_topology_internal'))
            && !empty($context['language']) && ($probe['language']??'')===$context['language']
            && ($probe['source']??'')==='jet_engine_query_builder_background_tax_query'
            && (empty($context['result_count_authoritative'])
                || (is_numeric($context['result_count']??null) && (int)$context['result_count']===(int)$probe['count']));
    }

    // Provider observation is a local, expiring cache of a real server
    // request, not a profile approval or a browser/Elementor parity claim.
    public const OBSERVATION_TTL = 1800;

    public static function observationKey(array $context): string {
        $filters=(array)($context['filters']??[]);ksort($filters,SORT_STRING);
        $identity=[defined('DFSB_VERSION')?DFSB_VERSION:'', (string)($context['scope']['configuration_revision']??''),
            (string)($context['profile_id']??''),(string)($context['provider']??''),
            (string)($context['query_id']??''),(string)($context['language']??''),(string)($context['archive_path']??''),$filters];
        if(in_array('',$identity,true) || !$filters) return '';
        return 'automatic-provider-observation|'.hash('sha256',json_encode($identity));
    }

    public static function liveObservation(array $context,array $probe,int $now): array {
        if (!self::allows((array)($context['profile']??[]),(array)($context['filters']??[]))
            || empty($context['active']) || empty($context['global_enabled']) || empty($context['authorizing'])
            || empty($context['in_scope']) || empty($context['scope_valid']) || empty($context['runtime_ready'])
            || !empty($context['evidence_only']) || !empty($context['synthetic']) || !empty($context['ajax_only'])
            || ($context['state_transport']??'')==='ajax' || ($context['evidence_origin']??'')!=='authorizing_request'
            || !empty($context['unsupported_query_params']) || !empty($context['malformed'])
            || !empty($context['unknown_filters']) || !empty($context['missing_terms']) || !empty($context['translation_fallback'])
            || empty($context['provider_server_observed']) || empty($context['provider_observation_matches_url'])
            || empty($context['content_readiness']['ready']) || !empty($context['content_readiness']['reasons'])
            || empty($context['result_count_authoritative']) || ($context['result_count_source']??'')!=='jet_engine_query_builder'
            || !self::freshCountMatches($context,$probe) || (int)$probe['count']<1) return [];
        $runtime=(array)($context['jet_smart_filters_provider']??[]);
        $binding=(array)($context['post_type_binding']??[]);
        if(empty($runtime['observed']) || ($runtime['provider']??'')!==($context['provider']??'')
            || ($runtime['query_id']??'')!==($context['query_id']??'')
            || (!empty($context['profile']['require_post_type_binding']) && (empty($binding['observed']) || empty($binding['matches_profile'])))) return [];
        $key=self::observationKey($context);
        if($key==='') return [];
        return ['contract'=>'dfsb.automatic-provider-observation.v1','key'=>$key,'observed_at'=>$now,
            'count'=>(int)$probe['count'],'internal_query_id'=>(string)$probe['internal_query_id'],
            'custom_query_id'=>(string)$probe['query_builder_custom_query_id'],'source'=>'live_server_request',
            'authorizing'=>false,'browser_verified'=>false,'elementor_verified'=>false];
    }

    public static function observationMatches(array $context,array $probe,array $row,int $now): bool {
        $key=self::observationKey($context);
        return $key!=='' && ($row['contract']??'')==='dfsb.automatic-provider-observation.v1'
            && ($row['source']??'')==='live_server_request' && ($row['authorizing']??null)===false
            && ($row['browser_verified']??null)===false && ($row['elementor_verified']??null)===false
            && ($row['key']??'')===$key && is_int($row['observed_at']??null)
            && $row['observed_at']<=$now && $now-$row['observed_at']<=self::OBSERVATION_TTL
            && is_int($row['count']??null) && $row['count']>0 && self::freshCountMatches($context,$probe)
            && $row['count']===(int)$probe['count'] && ($row['internal_query_id']??'')===$probe['internal_query_id']
            && ($row['custom_query_id']??'')===$probe['query_builder_custom_query_id'];
    }

    public static function renderedContentMatches(array $context,array $probe,array $row,int $now): bool {
        $digest=RenderedContentObservation::digest($context);
        return $digest!=='' && self::observationMatches($context,$probe,$row,$now)
            && ($row['server_rendered_content']??null)===true
            && ($row['rendered_content_digest']??'')===$digest;
    }

    private static function signature(array $profile,string $language,array $filters): string {
        ksort($filters,SORT_STRING);
        $parts=[sanitize_key((string)$profile['id']),$language];
        foreach ($filters as $taxonomy=>$slug) $parts[]=$taxonomy.'='.$slug;
        return implode('|',$parts);
    }

    public static function signatures(array $profile, LanguageResolverInterface $languages, int $window=0, ?bool &$more=null): array {
        $window=max(0,$window);$more=false;
        $out=array_values(array_unique((array)($profile['indexable_combinations']??array())));
        if (empty($profile['enabled']) || empty($profile['publication']['auto_publish'])
            || empty($profile['publication']['metadata']) || !function_exists('get_terms')) return $out;
        $seen=array_fill_keys(array_map('strtolower',$out),true);
        $add=static function(string $signature)use(&$out,&$seen):void{
            if(!isset($seen[strtolower($signature)])) {
                $seen[strtolower($signature)]=true;$out[]=$signature;
            }
        };
        $active=array_keys($languages->activeLanguages());
        if (!$active) $active=[$languages->currentLanguage()];
        foreach ($active as $language) {
            $language=sanitize_key((string)$language);
            if ($language==='') continue;
            foreach(self::observedMulti($profile,$languages,$language,$window,$more) as $signature) $add($signature);
            foreach (array_keys((array)($profile['taxonomy_rules']??array())) as $taxonomy) {
                if(!self::allows($profile,[$taxonomy=>'candidate'])) continue;
                $execution=$languages->executeInLanguage($language,static function()use($taxonomy,$language,$languages,$profile,$window,&$more){
                    $terms=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>true,'number'=>self::TERM_PAGE_SIZE,'offset'=>$window*self::TERM_PAGE_SIZE,'orderby'=>'term_id','order'=>'ASC']);
                    if(!is_array($terms)) throw new \RuntimeException('automatic_term_discovery_failed');
                    if(count($terms)>=self::TERM_PAGE_SIZE)$more=true;
                    $signatures=[];
                    foreach($terms as $term){
                        $slug=self::exactSlug($term,$taxonomy,$language,$languages);
                        if($slug!=='') $signatures[]=self::signature($profile,$language,[$taxonomy=>$slug]);
                    }
                    return $signatures;
                });
                if(empty($execution['available']) || !is_array($execution['result']??null)) throw new \RuntimeException('automatic_language_discovery_failed');
                foreach($execution['result'] as $signature) $add($signature);
            }
        }
        return $out;
    }

    public static function inventoryWindow(array $prior): int {
        // Old rotating inventories had no complete in-progress cycle.
        return is_array($prior['cycle_signatures']??null)?max(0,(int)($prior['window']??0)):0;
    }

    /** Retain every distinct discovered candidate; prune old candidates
     * only when the current discovery cycle finishes successfully. */
    public static function nextInventory(array $prior,array $batch,bool $more): array {
        $window=self::inventoryWindow($prior);
        $existing=array_values(array_filter((array)($prior['signatures']??[]),'is_string'));
        $cycle=$window>0?(array)($prior['cycle_signatures']??[]):[];
        $cycle=array_values(array_unique(array_merge($cycle,$batch)));
        return ['window'=>$more?$window+1:0,
            'signatures'=>$more?array_values(array_unique(array_merge($existing,$cycle))):$cycle,
            'cycle_signatures'=>$more?$cycle:[],'completed_cycle'=>!$more,
            'truncated'=>false];
    }

    /** Stream combinations of terms assigned to the same object, avoiding
     * intermediate Cartesian arrays. The profile controls allowed shapes. */
    private static function combinations(array $keys,array $assigned,int $index=0,array $row=[]): \Generator {
        if($index===count($keys)){yield $row;return;}
        $taxonomy=$keys[$index];
        foreach(array_keys((array)($assigned[$taxonomy]??[])) as $slug){
            yield from self::combinations($keys,$assigned,$index+1,$row+[$taxonomy=>$slug]);
        }
    }

    /** Only combinations attached to the SAME published object; never a
     * Cartesian product of unrelated site-wide taxonomy inventories. */
    private static function observedMulti(array $profile,LanguageResolverInterface $languages,string $language,int $window,bool &$more): array {
        if(!function_exists('get_posts') || !function_exists('wp_get_object_terms')) return [];
        $shapes=[];$taxonomies=[];
        foreach((array)($profile['allowed_taxonomy_sets']??[]) as $shape) {
            $keys=explode('+',(string)$shape);
            if(count($keys)<2 || count($keys)!==count(array_unique($keys))
                || !self::allows($profile,array_fill_keys($keys,'candidate'))) continue;
            $shapes[]=$keys;
            $taxonomies=array_merge($taxonomies,$keys);
        }
        if(!$shapes) return [];
        $execution=$languages->executeInLanguage($language,static function()use($profile,$languages,$language,$shapes,$taxonomies,$window,&$more){
            $out=[];$seenIds=[];
            $first=1+$window*self::MAX_POST_PAGES;
            for($page=$first;$page<$first+self::MAX_POST_PAGES;$page++){
            $ids=get_posts(['post_type'=>array_values((array)$profile['post_types']),'post_status'=>'publish',
                'has_password'=>false,'numberposts'=>self::POST_PAGE_SIZE,'paged'=>$page,'fields'=>'ids','orderby'=>'ID','order'=>'ASC',
                'suppress_filters'=>false,'ignore_sticky_posts'=>true]);
            if(!is_array($ids)) throw new \RuntimeException('automatic_post_discovery_failed');
            if(!$ids) break;
            $ids=array_slice(array_values(array_unique(array_filter(array_map('intval',$ids)))),0,self::POST_PAGE_SIZE);
            $short=count($ids)<self::POST_PAGE_SIZE;
            if(!$short&&$page===$first+self::MAX_POST_PAGES-1)$more=true;
            $ids=array_values(array_filter($ids,static fn($id)=>!isset($seenIds[$id])));
            if(!$ids) break;
            foreach($ids as $id) $seenIds[$id]=true;
            $terms=wp_get_object_terms($ids,array_values(array_unique($taxonomies)),['fields'=>'all_with_object_id','orderby'=>'term_id','order'=>'ASC']);
            if(!is_array($terms)) throw new \RuntimeException('automatic_object_terms_failed');
            $allowedIds=array_fill_keys($ids,true);$byPost=[];
            foreach($terms as $term) {
                if(!$term instanceof \WP_Term || !isset($allowedIds[(int)($term->object_id??0)])) continue;
                $slug=self::exactSlug($term,(string)$term->taxonomy,$language,$languages);
                if($slug==='') continue;
                $bucket=&$byPost[(int)$term->object_id][$term->taxonomy];
                if(!is_array($bucket)) $bucket=[];
                $bucket[$slug]=true;
                unset($bucket);
            }
            foreach($byPost as $assigned) {
                foreach($shapes as $keys) {
                    foreach(self::combinations($keys,$assigned) as $row) {
                        $signature=self::signature($profile,$language,$row);
                        $out[$signature]=true;
                    }
                }
            }
            if($short) break;
            }
            return array_keys($out);
        });
        if(empty($execution['available'])||!is_array($execution['result']??null))throw new \RuntimeException('automatic_object_language_discovery_failed');
        return $execution['result'];
    }
}
