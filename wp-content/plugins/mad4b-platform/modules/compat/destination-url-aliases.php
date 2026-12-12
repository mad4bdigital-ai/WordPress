<?php
defined('ABSPATH')||exit;

if(!function_exists('mad4b_legacy_destination_alias_target_v1')){
/**
 * Optional explicit per-installation SEO aliases. An absent or empty map
 * means no redirect. The retired Locations CPT, historical term IDs and
 * fixed language lists are not runtime dependencies.
 * Resolve only exact aliases to eligible local destination terms.
 */
function mad4b_legacy_destination_redirect_map_v1(): ?array {
    $map=get_option('mad4b_legacy_location_redirects_v1',null);
    if($map===null)return null;
    return is_array($map)?$map:[];
}
function mad4b_legacy_destination_alias_key_v1(string $request_uri): string {
    $path=wp_parse_url($request_uri,PHP_URL_PATH);
    if(!is_string($path)||$path===''||strlen($path)>2048)return '';
    $parts=explode('/',trim($path,'/'));
    foreach($parts as &$part){
        $part=rawurldecode($part);
        if($part===''||$part==='.'||$part==='..'||preg_match('~[\x00-\x20/\\?#]~u',$part)!==0)return '';
    }
    unset($part);
    $key='/'.implode('/',$parts);
    if(!preg_match('~^/(?:[a-zA-Z0-9_-]+/)?locations(?:/[^/]+)?$~uD',$key))return '';
    return $key;
}
function mad4b_legacy_destination_redirect_target_v1(string $request_uri): string {
    $map=mad4b_legacy_destination_redirect_map_v1();
    if($map===null)return '';
    $key=mad4b_legacy_destination_alias_key_v1($request_uri);
    return $key===''?'':mad4b_legacy_destination_alias_target_v1($key,$map[$key]??null);
}
function mad4b_legacy_destination_alias_target_v1(string $key,$id): string {
    if(!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1)return '';
    $term=WP_Term::get_instance((int)$id,'destinations');
    if(!$term instanceof WP_Term||$term->taxonomy!=='destinations')return '';
    $eligible=static function(int $id):bool {
        if(function_exists('native_destination_activation_visible'))return native_destination_activation_visible($id);
        return function_exists('destinations_activation_allowed')&&destinations_activation_allowed($id);
    };
    if(!$eligible((int)$term->term_id))return '';
    $public=(string)get_term_meta($term->term_id,'is_public',true);
    if($public!=='1'){
        // The original provider stores publication on the default-language
        // record. Inherit only an absent value and an exact WPML translation.
        // An explicit localized denial is never replaced.
        if($public!==''||!defined('ICL_SITEPRESS_VERSION'))return '';
        $default=apply_filters('wpml_default_language',null);
        if(!is_string($default)||$default==='')return '';
        $canonical=(int)apply_filters('wpml_object_id',$term->term_id,'destinations',false,$default);
        if($canonical<1||$canonical===(int)$term->term_id)return '';
        $source=WP_Term::get_instance($canonical,'destinations');
        if(!$source instanceof WP_Term||$source->taxonomy!=='destinations'
            ||(string)get_term_meta($canonical,'is_public',true)!=='1'||!$eligible($canonical))return '';
        $source_language=apply_filters('wpml_element_language_code',null,[
            'element_id'=>(int)$source->term_taxonomy_id,'element_type'=>'tax_destinations']);
        if($source_language!==$default)return '';
    }
    $url=get_term_link($term);
    if(!is_string($url)||$url==='')return '';
    $home=wp_parse_url((string)get_option('home'));
    $target=wp_parse_url($url);
    if(!is_array($home)||!is_array($target)||!isset($home['scheme'],$home['host'],$target['scheme'],$target['host'])
        ||!in_array(strtolower($target['scheme']),['http','https'],true)
        ||strtolower($home['scheme'])!==strtolower($target['scheme'])
        ||strtolower($home['host'])!==strtolower($target['host'])
        ||($home['port']??null)!==($target['port']??null)
        ||isset($target['user'])||isset($target['pass'])||isset($target['fragment']))return '';
    if(rtrim(rawurldecode((string)($target['path']??'')),'/')===$key)return '';
    return $url;
}
/**
 * Review-only migration planner. Input rows are explicit historical alias
 * evidence, not inferred from similar names. Existing local entries are
 * preserved, including ones that now fail validation. No option is written.
 */
function mad4b_legacy_destination_redirect_plan_v1(array $rows): array {
    $current=mad4b_legacy_destination_redirect_map_v1()??[];
    $proposed=$current;$groups=[];$issues=[];$verified=[];
    foreach($rows as $i=>$row){
        if(!is_array($row)||!is_string($row['alias']??null)){
            $issues[]=['row'=>$i,'reason'=>'invalid_evidence'];continue;
        }
        $key=mad4b_legacy_destination_alias_key_v1($row['alias']);
        $id=$row['term_id']??null;
        if($key===''||!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1){
            $issues[]=['row'=>$i,'reason'=>'invalid_alias_or_term'];continue;
        }
        $groups[$key][(int)$id]=true;
    }
    foreach($groups as $key=>$ids){
        if(count($ids)!==1){
            $issues[]=['alias'=>$key,'reason'=>'ambiguous_target'];continue;
        }
        $id=(int)array_key_first($ids);
        if(array_key_exists($key,$current)&&(string)$current[$key]!==(string)$id){
            $issues[]=['alias'=>$key,'reason'=>'existing_target_conflict'];continue;
        }
        $url=mad4b_legacy_destination_alias_target_v1($key,$id);
        if($url===''){
            $issues[]=['alias'=>$key,'term_id'=>$id,'reason'=>'target_not_eligible'];continue;
        }
        $proposed[$key]=$id;
        $verified[]=['alias'=>$key,'term_id'=>$id,'url'=>$url];
    }
    ksort($proposed,SORT_STRING);
    return ['contract'=>'mad4b.legacy-destination-redirect-plan.v1',
        'proposed_map'=>$proposed,'verified'=>$verified,'issues'=>$issues,
        'existing_map_present'=>mad4b_legacy_destination_redirect_map_v1()!==null,
        'mutation_performed'=>false,'authorizing'=>false];
}
add_action('template_redirect',static function(){
    if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED')||!MAD4B_COMMERCE_RUNTIME_ENABLED||is_admin())return;
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return;
    $target=mad4b_legacy_destination_redirect_target_v1((string)($_SERVER['REQUEST_URI']??''));
    if($target!==''&&wp_safe_redirect($target,301,'MAD4B-Local-Destination-Alias'))exit;
},-12000);

}

/** Exact, explicitly mapped former destination archive paths. */
function mad4b_destination_archive_alias_key_v1(string $uri): string {
    $path=wp_parse_url($uri,PHP_URL_PATH);
    if(!is_string($path)||$path===''||strlen($path)>2048||$path[0]!=='/')return '';
    $parts=explode('/',trim($path,'/'));
    foreach($parts as &$part){
        $part=rawurldecode($part);
        if($part===''||$part==='.'||$part==='..'||preg_match('~[\x00-\x20/\\\\?#%]~u',$part)!==0)return '';
    }
    unset($part);
    $key='/'.implode('/',$parts);
    return preg_match('~^/(?:[a-zA-Z0-9_-]+/)?destination/[^/]+(?:/[^/]+)*$~uD',$key)?$key:'';
}
function mad4b_destination_archive_alias_target_v1(string $uri): string {
    if(wp_parse_url($uri,PHP_URL_QUERY)!==null)return '';
    $key=mad4b_destination_archive_alias_key_v1($uri);
    $map=get_option('mad4b_destination_archive_aliases_v1',[]);
    if($key===''||!is_array($map)||!array_key_exists($key,$map))return '';
    $id=$map[$key];
    if(!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1)return '';
    $term=WP_Term::get_instance((int)$id,'destinations');
    if(!$term instanceof WP_Term||$term->taxonomy!=='destinations')return '';
    if(defined('ICL_SITEPRESS_VERSION')){
        $lang=apply_filters('wpml_current_language',null);
        $actual=apply_filters('wpml_element_language_code',null,['element_id'=>(int)$term->term_taxonomy_id,'element_type'=>'tax_destinations']);
        if(!is_string($lang)||$lang===''||$lang!==$actual)return '';
    }
    $url=mad4b_legacy_destination_alias_target_v1($key,$id);
    if($url==='')return '';
    $canonical=mad4b_destination_archive_alias_key_v1($url);
    if($canonical===''||$canonical===$key||array_key_exists($canonical,$map))return '';
    $prefix=static fn(string $path):string=>explode('/destination/',$path,2)[0];
    if($prefix($canonical)!==$prefix($key))return '';
    return $url;
}
add_action('template_redirect',static function(){
    if(is_admin()||!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return;
    $target=mad4b_destination_archive_alias_target_v1((string)($_SERVER['REQUEST_URI']??''));
    if($target!==''&&wp_safe_redirect($target,301,'MAD4B-Destination-Archive-Alias'))exit;
},-11999);


/**
 * Explicit, language-scoped aliases for non-pretty taxonomy archive links.
 * Each installation supplies its own map; an absent map has no effect.
 * A key is the exact request path plus one taxonomy query parameter.
 */
function mad4b_taxonomy_query_alias_key_v1(string $uri): ?array {
    $u=wp_parse_url($uri);
    if(!is_array($u)||isset($u['fragment'])||!isset($u['path'],$u['query'])
        ||$u['path']===''||$u['path'][0]!=='/'||strlen($uri)>2048)return null;
    $q=explode('&',$u['query']);
    if(count($q)!==1)return null;
    $pair=explode('=',$q[0],2);
    if(count($pair)!==2)return null;
    [$tax,$slug]=array_map('rawurldecode',$pair);
    if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$tax)||$slug===''
        ||preg_match('~[\x00-\x20/\\\\?#&=+]~u',$slug)!==0)return null;
    return [$u['path'],$tax,$slug];
}
function mad4b_taxonomy_query_alias_target_v1(string $uri,string $lang): string {
    if($lang===''||!defined('ICL_SITEPRESS_VERSION'))return '';
    $map=get_option('mad4b_taxonomy_query_aliases_v1',[]);
    if(!is_array($map)||!isset($map[$lang])||!is_array($map[$lang]))return '';
    $key=mad4b_taxonomy_query_alias_key_v1($uri);
    if($key===null)return '';
    [$path,$tax,$slug]=$key;
    // Destinations already have their own publication-aware compatibility provider.
    if($tax==='destinations')return '';
    $obj=get_taxonomy($tax);
    if(!$obj||!$obj->publicly_queryable||$obj->query_var!==$tax||$obj->rewrite!==false)return '';
    $rules=$map[$lang][$tax][$path]??null;
    if(!is_array($rules)||!isset($rules[$slug])||!is_array($rules[$slug]))return '';
    $rule=$rules[$slug];$id=$rule['term_id']??null;$canonical=$rule['slug']??null;
    if(!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1
        ||!is_string($canonical)||$canonical===''||$canonical===$slug||array_key_exists($canonical,$rules))return '';
    $term=WP_Term::get_instance((int)$id,$tax);
    if(!$term instanceof WP_Term||$term->taxonomy!==$tax||$term->slug!==$canonical)return '';
    $actual=apply_filters('wpml_element_language_code',null,[
        'element_id'=>(int)$term->term_taxonomy_id,'element_type'=>'tax_'.$tax]);
    if($actual!==$lang)return '';
    $url=get_term_link($term,$tax);
    if(!is_string($url)||mad4b_taxonomy_query_alias_key_v1($url)!==[$path,$tax,$canonical])return '';
    $home=wp_parse_url((string)get_option('home'));$target=wp_parse_url($url);
    if(!is_array($home)||!is_array($target)||!isset($home['scheme'],$home['host'],$target['scheme'],$target['host'])
        ||!in_array(strtolower($target['scheme']),['http','https'],true)
        ||strtolower($home['scheme'])!==strtolower($target['scheme'])
        ||strtolower($home['host'])!==strtolower($target['host'])
        ||($home['port']??null)!==($target['port']??null)
        ||isset($target['user'])||isset($target['pass'])||isset($target['fragment']))return '';
    return $url;
}
// Resolve before WPML's main-query slug translation; no query or access-policy rewrite.
add_action('parse_request',static function(){
    if(is_admin()||wp_doing_ajax()||!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return;
    $lang=apply_filters('wpml_current_language',null);
    if(!is_string($lang))return;
    $target=mad4b_taxonomy_query_alias_target_v1((string)($_SERVER['REQUEST_URI']??''),$lang);
    if($target!==''&&wp_safe_redirect($target,301,'MAD4B-Taxonomy-Query-Alias'))exit;
},-1);

/** Exact, site-local redirects for retired public taxonomy archive paths. */
function mad4b_taxonomy_archive_alias_path_v1(string $uri): string {
    if($uri===''||strlen($uri)>2048||$uri[0]!=='/'||str_starts_with($uri,'//')||str_contains($uri,'?')||str_contains($uri,'#'))return '';
    $parts=explode('/',trim($uri,'/'));
    if(count($parts)<2)return '';
    foreach($parts as &$part){
        $part=rawurldecode($part);
        if($part===''||$part==='.'||$part==='..'||preg_match('~[[:cntrl:][:space:]/%?#]|\\\\~u',$part)!==0)return '';
    }
    unset($part);
    return '/'.implode('/',$parts);
}
function mad4b_taxonomy_archive_alias_target_v1(string $uri,string $lang): string {
    if($lang===''||!defined('ICL_SITEPRESS_VERSION'))return '';
    $path=mad4b_taxonomy_archive_alias_path_v1($uri);
    $map=get_option('mad4b_taxonomy_archive_aliases_v1',[]);
    if($path===''||!is_array($map)||!is_array($map[$lang]??null))return '';
    $rules=$map[$lang];$r=$rules[$path]??null;
    if(!is_array($r))return '';
    $tax=$r['taxonomy']??null;$id=$r['term_id']??null;$slug=$r['slug']??null;
    if(!is_string($tax)||$tax==='destinations'||!is_string($slug)||$slug===''||!(is_int($id)||(is_string($id)&&ctype_digit($id)))||(int)$id<1)return '';
    $obj=get_taxonomy($tax);if(!$obj||!$obj->publicly_queryable||!is_array($obj->rewrite))return '';
    $term=WP_Term::get_instance((int)$id,$tax);
    if(!$term instanceof WP_Term||$term->taxonomy!==$tax||$term->slug!==$slug)return '';
    $actual=apply_filters('wpml_element_language_code',null,['element_id'=>(int)$term->term_taxonomy_id,'element_type'=>'tax_'.$tax]);
    if($actual!==$lang)return '';
    $url=get_term_link($term,$tax);
    if(!is_string($url))return '';
    $home=wp_parse_url((string)get_option('home'));$target=wp_parse_url($url);
    if(!is_array($home)||!is_array($target)||!isset($home['scheme'],$home['host'],$target['scheme'],$target['host'])||!in_array(strtolower($target['scheme']),['http','https'],true)||strtolower($home['scheme'])!==strtolower($target['scheme'])||strtolower($home['host'])!==strtolower($target['host'])||($home['port']??null)!==($target['port']??null)||isset($target['query'])||isset($target['fragment'])||isset($target['user'])||isset($target['pass']))return '';
    $canonical=mad4b_taxonomy_archive_alias_path_v1($target['path']??'');
    if($canonical===''||$canonical===$path||array_key_exists($canonical,$rules)||dirname($canonical)!==dirname($path))return '';
    // Scope changes to the former leaf slug, not a different archive or locale.
    if(basename($canonical)!==rawurldecode($slug))return '';
    return $url;
}
add_action('template_redirect',static function():void{
    if(is_admin()||wp_doing_ajax()||!is_404()||is_preview()||!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return;
    $lang=apply_filters('wpml_current_language',null);
    if(!is_string($lang))return;
    $url=mad4b_taxonomy_archive_alias_target_v1((string)($_SERVER['REQUEST_URI']??''),$lang);
    if($url!==''&&wp_safe_redirect($url,301,'MAD4B-Taxonomy-Archive-Alias'))exit;
},-11998);
