"""Read-only source qualification for an explicitly requested native tour-filter route.

Not a generic asset queue entry, browser admission, or publication certificate.
"""
import argparse,base64,hashlib,json,re
from registered_asset_scope import registered_target,bind_snapshot

CONTRACT='mad4b.filtered-archive-diagnostic-preflight.v1'
ROUTE=re.compile(r'/(?:(?P<language>[a-z]{2}(?:-[a-z]{2})?)/)?tours-and-activities/jsf/jet-engine:tours_query_archive/tax/(?P<filters>[a-z][a-z0-9_-]{0,59}:[a-z0-9][a-z0-9_-]{0,79}(?:;[a-z][a-z0-9_-]{0,59}:[a-z0-9][a-z0-9_-]{0,79}){0,2})/')

def parse(path):
    if not isinstance(path,str) or len(path)>240:raise ValueError('FILTERED_ROUTE_SHAPE')
    m=ROUTE.fullmatch(path)
    if not m:raise ValueError('FILTERED_ROUTE_SHAPE')
    pairs=[x.split(':',1) for x in m['filters'].split(';')]
    if len(dict(pairs))!=len(pairs):raise ValueError('FILTERED_ROUTE_DUPLICATE_TAXONOMY')
    return {'prefix':m['language'] or '', 'filters':dict(pairs)}

PHP=r'''
$path=base64_decode('__PATH__',true);
$a='MAD4B_SCP_Adaptive_Asset_Intelligence';
$p=shared_presentation_provider_v2('tours.archive');
$l=new \DynamicFilterSEOBridge\WPML\LanguageResolver();
$tax=array_values((array)($p['taxonomies']??[]));
$parsed=(new \DynamicFilterSEOBridge\JetSmartFilters\FilterUrlParser($tax))->parse($path);
$lang=$l->languageForUri($path);$before=$l->currentLanguage();
$active=$l->activeLanguages();$default=$l->defaultLanguage();
$exec=$l->executeInLanguage($lang,static function()use($parsed,$lang,$l){
 $rows=[];
 foreach($parsed['filters']??[] as $taxonomy=>$slug){
  $t=get_taxonomy($taxonomy);$terms=get_terms(['taxonomy'=>$taxonomy,'slug'=>$slug,'hide_empty'=>false]);$matches=[];
  if($t&&!empty($t->public)&&in_array('tours-and-activities',(array)$t->object_type,true)&&is_array($terms))foreach($terms as $term){
   $resolved=$l->resolve($term,$taxonomy,$lang);
   if($term->slug===$slug&&empty($resolved['translation_fallback'])&&($resolved['term']??null) instanceof WP_Term&&(int)$resolved['term']->term_id===(int)$term->term_id)$matches[]=(int)$term->term_id;
  }
  $rows[$taxonomy]=$matches;
 }
 return ['language'=>$l->currentLanguage(),'terms'=>$rows];
});
$docs=[];
foreach(['mad4b_taxonomy_faq_template_id','mad4b_taxonomy_faq_listing_id'] as $key){$id=(int)get_option($key,0);$docs[$key]=['id'=>$id,'status'=>get_post_status($id)?:'', 'sha256'=>$id?hash('sha256',(string)get_post_meta($id,'_elementor_data',true)):''];}
$r=['site'=>home_url('/'),'environment'=>wp_get_environment_type(),'wp_root'=>realpath(ABSPATH),'identity'=>$a::identity(),'path'=>$path,'provider'=>$p['provider']??'','entity_type'=>$p['entity_type']??'','taxonomies'=>$tax,'parsed'=>$parsed,'language'=>$lang,'default_language'=>$default,'languages'=>array_keys($active),'language_before'=>$before,'language_after'=>$l->currentLanguage(),'term_source'=>$exec,'faq_documents'=>$docs];
echo 'FILTERED_ARCHIVE_PREFLIGHT:'.wp_json_encode($r).PHP_EOL;
'''

def qualify(scope,record,path,live):
    shape=parse(path);bind_snapshot(scope,record,live)
    if live.get('path')!=path:raise ValueError('FILTERED_ROUTE_SOURCE_MISMATCH')
    if live.get('provider')!='jet-engine/tours_query_archive' or live.get('entity_type')!='tours-and-activities':raise ValueError('FILTERED_ROUTE_PROVIDER_MISMATCH')
    p=live.get('parsed',{});filters=shape['filters']
    if (p.get('active') is not True or p.get('provider')!='jet-engine' or p.get('query_id')!='tours_query_archive'
        or p.get('filters')!=filters or p.get('request_path')!=path or p.get('archive_path')!=('/'+shape['prefix'] if shape['prefix'] else '')+'/tours-and-activities/'
        or any(p.get(k) for k in ('unknown_filters','malformed','duplicates','unsupported_query_params'))
        or not set(filters)<=set(live.get('taxonomies',[]))):raise ValueError('FILTERED_ROUTE_NATIVE_PARSER_MISMATCH')
    lang=shape['prefix'] or live.get('default_language')
    if not lang or lang not in live.get('languages',[]) or live.get('language')!=lang or live.get('language_before')!=live.get('language_after'):raise ValueError('FILTERED_ROUTE_LANGUAGE_MISMATCH')
    source=live.get('term_source',{});result=source.get('result') or {};terms=result.get('terms',{})
    if source.get('available') is not True or result.get('language')!=lang or set(terms)!=set(filters) or any(not isinstance(v,list) or len(v)!=1 or type(v[0]) is not int or v[0]<=0 for v in terms.values()):raise ValueError('FILTERED_ROUTE_TERM_IDENTITY_UNRESOLVED')
    docs=live.get('faq_documents',{});expected={'mad4b_taxonomy_faq_template_id','mad4b_taxonomy_faq_listing_id'}
    ready=set(docs)==expected and all(type(x.get('id')) is int and x['id']>0 and x.get('status')=='publish' and re.fullmatch('[a-f0-9]{64}',x.get('sha256','')) for x in docs.values())
    out={'contract':CONTRACT,'scope':scope,'site':live['site'],'path':path,'language':lang,'provider':live['provider'],'filters':filters,'term_ids':{k:v[0] for k,v in terms.items()},'faq_documents':docs,'faq_binding_ready':ready,'source_qualified':True,'browser_execution_performed':False,'browser_admission_authorized':False,'asset_queue_modified':False,'publication_authorized':False}
    out['source_digest']=hashlib.sha256(json.dumps(out,sort_keys=True,separators=(',',':')).encode()).hexdigest();return out

def preview(scope,path):
    parse(path)
    from environment_target import catalogue
    from wpml_census import census
    record=registered_target(scope,catalogue());live=census(scope,PHP.replace('__PATH__',base64.b64encode(path.encode()).decode()),'FILTERED_ARCHIVE_PREFLIGHT:')
    if registered_target(scope,catalogue())!=record:raise ValueError('FILTERED_ROUTE_REGISTRATION_CHANGED')
    return qualify(scope,record,path,live)

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--scope',required=True);p.add_argument('--path',required=True);a=p.parse_args();print(json.dumps(preview(a.scope,a.path),sort_keys=True))
