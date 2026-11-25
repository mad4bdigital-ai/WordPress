<?php
/**
 * MAD4B Trip Order — native registered-catalog query bridge.
 * WordPress/JetEngine CPTs, terms, WP_Query and WPML remain the authority.
 * This is read-side only: no separate index, rates, term ownership or JSF clone.
 */
defined('ABSPATH') || exit;

final class MAD4B_Trip_Order_Native_Query_V1 {
    private const SIZE = 12;
    private const MAX_TERM_PAGE = 12;

    public static function types(string $kind):array {
        if ($kind==='product') return post_type_exists('product')?['product']:[];
        if ($kind!=='offer') return [];
        return array_values(array_filter(
            ['tours-and-activities','transportations','units'],
            static fn($type)=>post_type_exists($type)
        ));
    }

    public static function allowedType(string $kind,string $type):bool {
        return in_array($type,self::types($kind),true);
    }

    public static function taxonomyAllowed(string $type,string $taxonomy):bool {
        if (!post_type_exists($type)||!taxonomy_exists($taxonomy)) return false;
        $registered=get_object_taxonomies($type);
        if (!in_array($taxonomy,(array)$registered,true)) return false;
        $object=get_taxonomy($taxonomy);
        return $object && ($object->show_ui || $object->public)
          && !in_array($taxonomy,['product_type','product_visibility',
             'product_shipping_class','pos_product_visibility','translation_priority'],true);
    }

    public static function facets(string $kind,string $type):array {
        if (!self::allowedType($kind,$type))return [];
        $facets=[];
        foreach(get_object_taxonomies($type,'objects') as $tax){
            if(!self::taxonomyAllowed($type,$tax->name))continue;
            // Core term registry is already shared with Elementor and JSF.
            // Skip unused facets but never hardcode their IDs/names.
            $count=get_terms(['taxonomy'=>$tax->name,'hide_empty'=>true,
                'fields'=>'count','suppress_filter'=>false]);
            if(is_wp_error($count)||(int)$count===0)continue;
            $facets[]=[
                'id'=>$tax->name,
                'text'=>wp_strip_all_tags(html_entity_decode($tax->label,ENT_QUOTES,'UTF-8')),
                'hierarchical'=>(bool)$tax->hierarchical,
                'count'=>(int)$count
            ];
        }
        usort($facets,static fn($a,$b)=>strcasecmp($a['text'],$b['text']));
        return $facets;
    }

    public static function terms(string $kind,string $type,string $taxonomy,string $search='',int $page=1):array|\WP_Error {
        if(!self::allowedType($kind,$type)||
           !self::taxonomyAllowed($type,$taxonomy))return new WP_Error('invalid_registered_facet');
        $page=max(1,$page);
        $search=trim(mb_substr($search,0,80));
        $args=['taxonomy'=>$taxonomy,'hide_empty'=>true,'number'=>self::MAX_TERM_PAGE+1,
            'offset'=>($page-1)*self::MAX_TERM_PAGE,
            'orderby'=>'name','order'=>'ASC','suppress_filter'=>false];
        if($search!=='')$args['search']=$search;
        $rows=get_terms($args);
        if(is_wp_error($rows))return $rows;
        $more=count($rows)>self::MAX_TERM_PAGE;
        $result=[];
        foreach(array_slice($rows,0,self::MAX_TERM_PAGE) as $t){
            $result[]=[
                'id'=>(int)$t->term_id,
                'text'=>wp_strip_all_tags(html_entity_decode($t->name,ENT_QUOTES,'UTF-8')),
                'parent'=>(int)$t->parent
            ];
        }
        return ['results'=>$result,'more'=>$more,'page'=>$page];
    }

    public static function search(string $kind,string $type,string $q='',
        string $taxonomy='',int $term=0,int $page=1,array $filters=[]):array|\WP_Error {
        if(!in_array($kind,['offer','product'],true))return new WP_Error('invalid_source_kind');
        $allowed=self::types($kind);
        if(!$allowed)return ['results'=>[],'more'=>false,'page'=>1];
        // Backward compatibility for prior UI sending only q and kind.
        if($type==='' && $taxonomy==='')$type='all';
        if($type!=='all' && !in_array($type,$allowed,true))return new WP_Error('invalid_source_type');
        if($type==='all' && ($taxonomy!==''||$filters))return new WP_Error('facet_requires_specific_type');
        if(!$filters && $taxonomy!=='' && $term>0)$filters=[['taxonomy'=>$taxonomy,'term'=>$term]];
        if(count($filters)>3)return new WP_Error('too_many_catalog_facets');
        $clauses=[];
        $used=[];
        foreach($filters as $filter){
            if(!is_array($filter))return new WP_Error('invalid_facet_filter');
            $facet=sanitize_key((string)($filter['taxonomy']??''));
            $chosen=absint($filter['term']??0);
            if($facet==='' || !$chosen || isset($used[$facet]) ||
               !self::taxonomyAllowed($type,$facet) || !term_exists($chosen,$facet))
                return new WP_Error('invalid_registered_facet');
            $used[$facet]=true;
            $clauses[]=[
                'taxonomy'=>$facet,'field'=>'term_id','terms'=>[$chosen],
                'include_children'=>true,'operator'=>'IN',
            ];
        }
        $q=trim(mb_substr(wp_strip_all_tags($q),0,110));
        $page=max(1,$page);
        $args=[
            'post_type'=>$type==='all'?$allowed:$type,
            'post_status'=>'publish',
            'posts_per_page'=>self::SIZE+1,
            'offset'=>($page-1)*self::SIZE,
            'orderby'=> $q!==''?'relevance':'title',
            'order'=>'ASC',
            'fields'=>'ids',
            'no_found_rows'=>true,
            'ignore_sticky_posts'=>true,
            // This search is *only* reached through authorized admin AJAX
            // (Woo manager + pricing permission + nonce). Public catalog
            // pre_get_posts filters intentionally hide inactive standalone
            // transport/unit channels. Admin selection must use the original
            // published inventory regardless of visitor channel visibility.
            // Never use this query from public/unauthenticated endpoints.
            'suppress_filters'=>true,
            'cache_results'=>true,
        ];
        if($q!==''){
            if(preg_match('/^#?([0-9]{1,10})$/D',$q,$match) && (int)$match[1]>0)
                $args['post__in']=[(int)$match[1]];
            else $args['s']=$q;
        }
        if($clauses)$args['tax_query']=array_merge(['relation'=>'AND'],$clauses);
        // Do not change WPML's global language or fork translation tables.
        // Published source records from all languages can be selected by a
        // permitted manager; label each result with WPML language metadata.
        $query=new WP_Query($args);
        $ids=(array)$query->posts;
        $more=count($ids)>self::SIZE;
        $out=[];
        foreach(array_slice($ids,0,self::SIZE) as $raw){
            $id=(int)$raw;
            if(get_post_status($id)!=='publish')continue;
            $postType=(string)get_post_type($id);
            if(!in_array($postType,$allowed,true))continue;
            if($postType==='product'){
                $product=wc_get_product($id);
                if(!$product || !$product->is_purchasable())continue;
            }
            $facetTags=[];
            foreach($clauses as $clause){
                if(!self::taxonomyAllowed($postType,$clause['taxonomy']))continue;
                $attached=get_the_terms($id,$clause['taxonomy']);
                if(is_array($attached))
                    foreach(array_slice($attached,0,2) as $attachedTerm)
                        $facetTags[]=wp_strip_all_tags(html_entity_decode($attachedTerm->name,ENT_QUOTES,'UTF-8'));
            }
            $language='';
            if(has_filter('wpml_post_language_details')){
                $details=apply_filters('wpml_post_language_details',null,$id);
                if(is_array($details) && !empty($details['language_code']))
                    $language=sanitize_key((string)$details['language_code']);
            }
            $out[]=[
                'id'=>$id,
                'text'=>wp_strip_all_tags(html_entity_decode(get_the_title($id),ENT_QUOTES,'UTF-8')),
                'type'=>$postType,
                'language'=>$language,
                'source_label'=>get_post_type_object($postType)->labels->singular_name??$postType,
                'facet_labels'=>array_slice(array_unique($facetTags),0,3),
                'edit_url'=>get_edit_post_link($id,'raw')?:'',
            ];
        }
        return ['results'=>$out,'more'=>$more,'page'=>$page];
    }

    /**
     * On-demand visual preview for ONE selected published source.
     * Tour data delegates to Pricing Workspace's original preview provider.
     * This never retrieves or certifies a sellable price for a new order line.
     */
    public static function preview(string $kind,string $type,int $id):array|\WP_Error {
        if($id<=0 || !self::allowedType($kind,$type) ||
           get_post_type($id)!==$type || get_post_status($id)!=='publish')
            return new WP_Error('source_preview_unavailable');
        if($type==='product'){
            $product=wc_get_product($id);
            if(!$product || !$product->is_purchasable())
                return new WP_Error('source_preview_unavailable');
        }

        $post=get_post($id);
        if(!$post instanceof \WP_Post)return new WP_Error('source_preview_unavailable');
        $summary=wp_trim_words(wp_strip_all_tags(
            (string)($post->post_excerpt?:$post->post_content)),34,'…');
        $photo=get_the_post_thumbnail_url($id,'medium');
        $language='';
        if(has_filter('wpml_post_language_details')){
            $languageData=apply_filters('wpml_post_language_details',null,$id);
            if(is_array($languageData))
                $language=sanitize_key((string)($languageData['language_code']??''));
        }
        $tags=[];
        $start=null;
        $rates=[];
        $source='original_post_and_native_terms';
        $currency=null;
        if($type==='tours-and-activities' &&
           class_exists('MAD4B_JetEngine_Published_Tours_Preview_V1',false) &&
           method_exists('MAD4B_JetEngine_Published_Tours_Preview_V1','preview_one')){
            $original=MAD4B_JetEngine_Published_Tours_Preview_V1::preview_one($id);
            if(!is_wp_error($original)){
                // Reuse the exact read-only pricing engine preview semantics.
                $summary=(string)($original['summary']??$summary);
                $photo=$photo?:($original['thumbnail']??'');
                $source='mad4b_published_tours_preview';
                $start=is_numeric($original['starting_price']??null)?
                    (float)$original['starting_price']:null;
                $currency=preg_match('/^[A-Z]{3}$/D',(string)($original['currency']??''))?
                    (string)$original['currency']:null;
                $language=$original['language']?:$language;
                foreach((array)($original['terms']??[]) as $tax=>$items){
                    if(!taxonomy_exists($tax))continue;
                    foreach(array_slice((array)$items,0,2) as $label){
                        $tags[]=wp_strip_all_tags((string)$label);
                        if(count($tags)>=8)break 2;
                    }
                }
                foreach(array_slice((array)($original['tour_rates']??[]),0,3) as $rate){
                    $rates[]=[
                        'id'=>(int)($rate['id']??0),
                        'season'=>sanitize_text_field((string)($rate['season']??'')),
                        'title'=>sanitize_text_field((string)($rate['canonical_title']??$rate['title']??'')),
                        'amount'=>is_numeric($rate['double_price']??null)?(float)$rate['double_price']:null,
                        'currency'=>preg_match('/^[A-Z]{3}$/D',(string)($rate['currency']??''))?
                            (string)$rate['currency']:null,
                        'start'=>sanitize_text_field((string)($rate['start']??'')),
                        'end'=>sanitize_text_field((string)($rate['end']??'')),
                        'source'=>'published_rate_not_final_quote',
                    ];
                }
            }
        }
        if(!$tags){
            foreach(get_object_taxonomies($type,'objects') as $tax){
                if(!self::taxonomyAllowed($type,$tax->name))continue;
                $assigned=get_the_terms($id,$tax->name);
                if(!is_array($assigned))continue;
                foreach(array_slice($assigned,0,2) as $term){
                    $tags[]=wp_strip_all_tags(html_entity_decode($term->name,ENT_QUOTES,'UTF-8'));
                    if(count($tags)>=8)break 2;
                }
            }
        }
        return [
            'id'=>$id,
            'type'=>$type,
            'title'=>wp_strip_all_tags(html_entity_decode(get_the_title($id),ENT_QUOTES,'UTF-8')),
            'image'=>is_string($photo)?esc_url_raw($photo):'',
            'summary'=>$summary,
            'language'=>$language,
            'tags'=>array_values(array_unique($tags)),
            'edit_url'=>get_edit_post_link($id,'raw')?:'',
            'source'=>$source,
            'price_reference'=>['amount'=>$start,'currency'=>$currency,
                'kind'=>'published_start_price_not_a_booking_quote'],
            'rate_references'=>$rates,
            'not_a_quote'=>true,
            'auto_fill_invoice_price'=>false
        ];
    }

    /**
     * Original booked tour, resolved from immutable request metadata rather
     * than Woo fee/line items (which are generic advance payment receipts).
     * This projection is read only and never re-quotes the trip.
     */
    public static function originalOrder(WC_Order $order,array $financial):array {
        $source=absint($order->get_meta('_request_source_id',true));
        $rate=absint($order->get_meta('_request_rate_id',true));
        $record=$order->get_meta('_mad4b_single_fluent_reference_v1',true);
        $reference=is_array($record)?$record:[];
        // Legacy original orders can have the signed Fluent reference alone.
        if(!$source)$source=absint($reference['source']??0);
        if(!$rate)$rate=absint($reference['rate']??0);
        $recordDate=(string)($reference['date']??'');
        $travelDate=preg_match('/^\d{4}-\d{2}-\d{2}$/D',$recordDate) &&
            checkdate((int)substr($recordDate,5,2),(int)substr($recordDate,8,2),
                (int)substr($recordDate,0,4)) ? $recordDate : '';
        $occupancy=sanitize_key((string)($reference['occupancy']??''));
        if(!in_array($occupancy,['single','double','triple','family','quad'],true))$occupancy='';
        $adults=isset($reference['adults'])?absint($reference['adults']):0;
        $details=[
            'id'=>$source,'rate_id'=>$rate,'available'=>false,
            'title'=>$source?'Tour #'.$source:'Original tour not recorded',
            'image'=>'','summary'=>'',
            'tags'=>[],'language'=>'','source_url'=>'',
            'travel_date'=>$travelDate,'occupancy'=>$occupancy,
            'adults'=>$adults>0&&$adults<=60?$adults:0,
            'original_estimate'=>max(0,(float)($financial['estimated_original']??0)),
            'currency'=>(string)($financial['currency']??$order->get_currency()),
            'record_status'=>'Original order reference',
            'booking_confirmed'=>(string)$order->get_meta('_request_booking_confirmed',true)==='yes',
            'price_not_requoted'=>true,
        ];
        if($source>0 &&
           get_post_type($source)==='tours-and-activities' &&
           get_post_status($source)==='publish'){
            $original=self::preview('offer','tours-and-activities',$source);
            if(is_array($original)){
                $details['available']=true;
                $details['title']=$original['title'];
                $details['image']=$original['image'];
                $details['summary']=$original['summary'];
                $details['tags']=array_slice((array)$original['tags'],0,5);
                $details['language']=$original['language'];
                $details['source_url']=$original['edit_url'];
                $details['record_status']='Current published tour source';
            }
        }elseif($source>0){
            $details['record_status']='Original source no longer published; receipt preserved';
        }
        $details['rate_valid']=false;
        $details['rate_title']='';
        if($rate>0 && $source>0 && get_post_type($rate)==='tour-rates' &&
           get_post_status($rate)==='publish' &&
           absint(get_post_meta($rate,'related_tour_id',true))===$source){
            $details['rate_valid']=true;
            $details['rate_title']=wp_strip_all_tags(html_entity_decode(
                get_the_title($rate),ENT_QUOTES,'UTF-8'));
        }
        return $details;
    }

    public static function dispatch(array $data):array|\WP_Error {
        $kind=sanitize_key((string)($data['kind']??''));
        $type=sanitize_key((string)($data['type']??''));
        $mode=sanitize_key((string)($data['mode']??'search'));
        $page=absint($data['page']??1);
        $tax=sanitize_key((string)($data['taxonomy']??''));
        $term=absint($data['term']??0);
        $q=sanitize_text_field((string)($data['q']??''));
        if($mode==='preview')
            return self::preview($kind,$type,absint($data['id']??0));
        if($mode==='types'){
            return ['types'=>array_map(static function($v){
                $obj=get_post_type_object($v);
                return ['id'=>$v,'text'=>$obj?wp_strip_all_tags($obj->labels->name):$v];
            },self::types($kind))];
        }
        if($mode==='facets')return ['facets'=>self::facets($kind,$type)];
        if($mode==='terms')return self::terms($kind,$type,$tax,$q,$page);
        if($mode!=='search')return new WP_Error('unsupported_query_mode');
        $filters=[];
        if(isset($data['filters']) && is_string($data['filters'])){
            if(strlen($data['filters'])>600)return new WP_Error('invalid_facet_payload');
            $decoded=json_decode($data['filters'],true);
            if(!is_array($decoded) || count($decoded)>3)
                return new WP_Error('invalid_facet_payload');
            $filters=$decoded;
        }
        return self::search($kind,$type,$q,$tax,$term,$page,$filters);
    }
}
