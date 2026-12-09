<?php
namespace DynamicFilterSEOBridge\SEO;

use DynamicFilterSEOBridge\Language\LanguageResolverInterface;

/** Automatic candidates, never a standalone publication or configuration grant. */
final class AutomaticPublication {
    private const MAX_CANDIDATES = 500;
    private const MAX_TERM_QUERIES = 40;

    public static function allows(array $profile, array $filters): bool {
        if (empty($profile['enabled']) || empty($profile['publication']['auto_publish'])
            || empty($profile['publication']['metadata']) || count($filters)!==1
            || count((array)($profile['routes']??array()))!==1
            || ($profile['canonical_mode']??'filtered')!=='filtered') return false;
        $taxonomy=(string)array_key_first($filters);
        return $taxonomy!=='' && !empty($filters[$taxonomy])
            && in_array($taxonomy,(array)($profile['allowed_taxonomy_sets']??array()),true)
            && !empty($profile['taxonomy_rules'][$taxonomy]['index_single']);
    }

    public static function signatures(array $profile, LanguageResolverInterface $languages): array {
        $out=array_values(array_unique((array)($profile['indexable_combinations']??array())));
        $out=array_slice($out,0,self::MAX_CANDIDATES);
        if (empty($profile['enabled']) || empty($profile['publication']['auto_publish'])
            || empty($profile['publication']['metadata']) || !function_exists('get_terms')) return $out;
        $seen=array_fill_keys(array_map('strtolower',$out),true);
        $queries=0;
        foreach (array_keys($languages->activeLanguages()) as $language) {
            $language=sanitize_key((string)$language);
            if ($language==='') continue;
            foreach (array_keys((array)($profile['taxonomy_rules']??array())) as $taxonomy) {
                if(count($out)>=self::MAX_CANDIDATES || $queries>=self::MAX_TERM_QUERIES) return $out;
                if(!self::allows($profile,array($taxonomy=>'candidate'))) continue;
                $object=get_taxonomy($taxonomy);
                if(!$object || empty($object->public) || !array_intersect((array)$object->object_type,(array)($profile['post_types']??array()))) continue;
                $queries++;
                $execution=$languages->executeInLanguage($language,static function()use($taxonomy){
                    return get_terms(array('taxonomy'=>$taxonomy,'hide_empty'=>true,'number'=>self::MAX_CANDIDATES,'orderby'=>'term_id','order'=>'ASC'));
                });
                if(empty($execution['available']) || !is_array($execution['result']??null)) continue;
                foreach($execution['result'] as $term){
                    if(count($out)>=self::MAX_CANDIDATES) return $out;
                    if(!$term instanceof \WP_Term || $term->taxonomy!==$taxonomy) continue;
                    $resolved=$languages->resolve($term,$taxonomy,$language);
                    if(!empty($resolved['translation_fallback']) || !($resolved['term']??null) instanceof \WP_Term) continue;
                    $translated=$resolved['term'];
                    if($translated->taxonomy!==$taxonomy || (int)$translated->term_id!==(int)$term->term_id) continue;
                    $slug=sanitize_title((string)$translated->slug);
                    if(!self::allows($profile,array($taxonomy=>$slug))) continue;
                    $signature=sanitize_key((string)$profile['id']).'|'.$language.'|'.$taxonomy.'='.$slug;
                    if(!isset($seen[$signature])) {$seen[$signature]=true;$out[]=$signature;}
                }
            }
        }
        return $out;
    }
}
