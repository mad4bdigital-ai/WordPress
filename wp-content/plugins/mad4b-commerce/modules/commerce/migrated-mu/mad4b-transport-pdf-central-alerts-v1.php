<?php
/**
 * Plugin Name: MAD4B PDF Transportation — Central Readiness Alerts
 * Description: Source-backed, WPML-deduplicated Transportation PDF route/cost/rate alerts in the native MAD4B Content Readiness ledger.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Transport_PDF_Central_Alerts_V1', false)) {
final class MAD4B_Transport_PDF_Central_Alerts_V1 {
    public const SOURCE='mad4b-transport-pdf-alerts';
    public const CONTRACT='mad4b.transport-pdf-central-readiness.v1';
    public const CODES=[
      'route'=>'transport_route_review',
      'cost'=>'transport_cost_missing',
      'rate'=>'transport_rate_unapproved'
    ];
    private static bool $complete=false;
    private static array $issued=[];
    private static array $covered=[];
    private static array $conditions=[];
    private static array $last=[];
    public static function boot():void{
        add_filter('mad4b/content_readiness/external_issues',[__CLASS__,'external_issues'],46,2);
    }
    private static function loaded():bool{
        return class_exists('MAD4B_Transport_Tour_Rate_Routing_V1',false)
         && class_exists('MAD4B_Transport_Source_Operations_Readiness_V1',false)
         && class_exists('MAD4B_SCP_Site_Profile',false)
         && taxonomy_exists('transportation-types') && post_type_exists('transportations');
    }
    private static function site():string{
        return (string)MAD4B_SCP_Site_Profile::site_uuid();
    }
    private static function codeReason(string $code):string {
        return array_search($code,self::CODES,true) ?: '';
    }
    private static function existingRateIssue(int $id,array $ledger):bool{
        foreach($ledger as $issue){
            if(!is_array($issue))continue;
            if(($issue['code']??'')!=='pricing_transport_rate_unapproved'
               || ($issue['source']??'')!=='mad4b-pricing-workbench'
               || ($issue['post_type']??'')!=='transportations'
               || (int)($issue['object_id']??0)!==$id
               || ($issue['status']??'')==='resolved')continue;
            return true;
        }
        return false;
    }
    private static function canonicalRows(array $pdf):array{
        // Native EN source post is the sole issue owner; translated siblings never issue.
        $posts=get_posts([
          'post_type'=>'transportations','post_status'=>'publish',
          'posts_per_page'=>650,'fields'=>'ids','suppress_filters'=>true,
          'no_found_rows'=>true,
          'meta_key'=>'_mad4b_transfer_pdf_2026_sha256',
          'meta_value'=>MAD4B_Transport_Tour_Rate_Routing_V1::PDF
        ]);
        $index=[];
        foreach($posts as $post){
            $id=(int)$post;
            if((string)get_post_meta($id,'_mad4b_transfer_pdf_2026_provider_id',true)!=='self')continue;
            $key=(string)get_post_meta($id,'_mad4b_transfer_pdf_2026_source_key',true);
            $language=(string)get_post_meta($id,'_mad4b_transfer_pdf_2026_editorial_language',true);
            if(!isset($pdf['pdf'][$key])||!in_array($language,['en','es','ar','de','fr','it'],true))
                return [];
            $index[$key][$language][]=$id;
        }
        $host=(string)wp_parse_url(home_url('/'),PHP_URL_HOST);
        $wanted=$host==='wayfatours.com'?['en','es']:
           ($host==='tours.dev.mad4b.com'?['en','es','ar','de','fr','it']:[]);
        if(!$wanted || count($pdf['pdf'])!==51 || count($index)!==51)return [];
        $en=[];
        foreach($pdf['pdf'] as $key=>$row){
            $groups=$index[$key]??[];
            if(count($groups)!==count($wanted))return [];
            foreach($wanted as $lang)if(count($groups[$lang]??[])!==1)return [];
            $canonical=(int)$groups['en'][0];
            if(get_post_status($canonical)!=='publish')return [];
            $wpml=apply_filters('wpml_post_language_details',null,$canonical);
            if(!is_array($wpml)||($wpml['language_code']??'')!=='en')return [];
            $en[$key]=$canonical;
        }
        return $en;
    }
    private static function state(string $key,int $post,array $source,array $ops):array{
        $row=(array)($source['pdf'][$key]??[]);
        $route=(array)($source['route']['entries'][$key]??[]);
        $kind=(string)($row['service_kind']??'');
        $shape=(string)($route['route_shape']??'');
        $typeId=(int)get_post_meta($post,'trans_type',true);
        $type=$typeId>0?get_term($typeId,'transportation-types'):null;
        $reviewSubtype=$type instanceof WP_Term &&
            $type->slug==='private-road-route-review';
        $routeIssue=$kind==='other'||$shape==='mixed_unpriced'||$reviewSubtype;
        $priced=array_filter((array)($row['vehicle_rates_unverified']??[]),
            static fn($n)=>is_numeric($n) && (float)$n>0);
        $costMissing=count($priced)===0;
        $rateApproved=(bool)($ops['approved_native_rate_present']??false);
        return [
          'route'=>$routeIssue,'cost'=>$costMissing,'rate'=>!$rateApproved,
          'source_key'=>$key,'service_kind'=>$kind,'route_shape'=>$shape,
          'vehicle_rates_count'=>count($priced),
          'review_subtype'=>$reviewSubtype,
          'approved_native_rate_present'=>$rateApproved,
          'source_sha256'=>(string)($source['route']['source_sha256']??''),
          'native_post_id'=>$post
        ];
    }
    private static function issue(int $post,string $key,string $kind,array $state,string $site):array{
        $code=self::CODES[$kind];
        $id=hash('sha256',get_current_blog_id().'|transportations|'.$post.'|'.$code);
        $label=match($kind) {
          'route'=>'Transport '.$key.': route/direction or service scope needs source-backed review. Verify the exact route and included visits before Tour Rate assignment.',
          'cost'=>'Transport '.$key.': original PDF has no positive vehicle cost. Request a verified tariff; do not substitute zero or approve a Rate.',
          'rate'=>'Transport '.$key.': no approved native Transport Rate. Verify supplier cost, service date, capacity and approval before booking.',
        };
        $severity=$kind==='route'?'medium':'high';
        return [
          'id'=>$id,'post_type'=>'transportations','object_id'=>$post,
          'code'=>$code,'severity'=>$severity,'label'=>substr($label,0,239),
          'source'=>self::SOURCE,
          'source_evidence'=>[
            'contract'=>self::CONTRACT,'site_uuid'=>$site,
            'source_key'=>$key,'canonical_post_id'=>$post,
            'pdf_sha256'=>$state['source_sha256'],
            'service_kind'=>$state['service_kind'],
            'route_shape'=>$state['route_shape'],
            'review_subtype'=>$state['review_subtype'],
            'priced_vehicle_count'=>$state['vehicle_rates_count'],
            'approved_native_rate_present'=>$state['approved_native_rate_present'],
            'issue_kind'=>$kind,
            'owner_group'=>$kind==='route'?'Transportation Operations':'Transport Pricing & Contracting',
            'supplier_inventory_verified'=>false,
            'checkout_authorized'=>false,'price_published'=>false,
            'translations_merged'=>true
          ]
        ];
    }
    public static function discover():array{
        self::$issued=[];self::$complete=false;self::$covered=[];self::$conditions=[];
        $error=['complete'=>false,'issues'=>[],'reason'=>'provider_or_source_unavailable',
            'contract'=>self::CONTRACT];
        if(!self::loaded())return self::$last=$error;
        $site=self::site();
        $source=MAD4B_Transport_Tour_Rate_Routing_V1::source();
        if(!$source || $site==='' ||
           ($source['route']['source_sha256']??'')!==MAD4B_Transport_Tour_Rate_Routing_V1::PDF)
             return self::$last=$error;
        $posts=self::canonicalRows($source);
        if(count($posts)!==51)return self::$last=array_merge($error,[
          'reason'=>'canonical_51_source_wpml_coverage_incomplete']);
        $ops=MAD4B_Transport_Source_Operations_Readiness_V1::map(array_values($posts));
        $ledger=(array)get_option('mad4b_content_readiness_issues_v1',[]);
        $rows=[];$covered=[];$stateById=[];
        $skippedRate=0;$types=['route'=>0,'cost'=>0,'rate'=>0];
        foreach($posts as $key=>$post){
            $state=self::state($key,$post,$source,(array)($ops[$post]??[]));
            $covered[$post]=$key;
            $stateById[$post]=$state;
            foreach(self::CODES as $kind=>$code){
                if(empty($state[$kind]))continue;
                if($kind==='rate' && self::existingRateIssue($post,$ledger)){
                    ++$skippedRate;continue; // Existing, active first-party Rate alert owns this post.
                }
                $issue=self::issue($post,$key,$kind,$state,$site);
                $rows[]=$issue;self::$issued[$issue['id']]=$issue;
                $types[$kind]++;
            }
        }
        self::$complete=true;self::$covered=$covered;self::$conditions=$stateById;
        return self::$last=['complete'=>true,'issues'=>$rows,'canonical_sources'=>count($posts),
            'counts'=>$types,'existing_rate_alerts_reused'=>$skippedRate,
            'source'=>self::SOURCE,'contract'=>self::CONTRACT,
            'commercial_approved'=>false,'booking_authorized'=>false,
            'site_uuid'=>$site];
    }
    public static function external_issues($previous,$config=null){
        if(!is_array($previous))return $previous;
        $found=self::discover();
        if(empty($found['complete']))return $previous;
        return array_merge($previous,$found['issues']);
    }
    public static function admissible(array $row):bool{
        if(!self::$complete)return false;
        $id=(string)($row['id']??'');
        return isset(self::$issued[$id])&&self::$issued[$id]===$row
           && ($row['source']??'')===self::SOURCE
           && ($row['post_type']??'')==='transportations'
           && in_array((string)($row['code']??''),array_values(self::CODES),true)
           && !isset($row['status'])&&!isset($row['board_task_id']);
    }
    public static function can_resolve(array $old):bool{
        if(!self::$complete || ($old['source']??'')!==self::SOURCE)return false;
        $post=(int)($old['object_id']??0);
        $key=(string)($old['source_evidence']['source_key']??'');
        $kind=self::codeReason((string)($old['code']??''));
        $site=(string)($old['source_evidence']['site_uuid']??'');
        if(!$post||$key===''||$kind===''||$site===''||
           !hash_equals($site,self::site()) ||
           ($old['source_evidence']['contract']??'')!==self::CONTRACT ||
           ($old['source_evidence']['canonical_post_id']??null)!==$post ||
           !isset(self::$covered[$post])||self::$covered[$post]!==$key ||
           get_post_status($post)!=='publish')return false;
        // An alert only resolves on a complete 51-source scan and demonstrable
        // removal of the original blocker. A changed taxonomy label alone is
        // not sufficient if PDF source still marks the route unresolved.
        $s=self::$conditions[$post]??null;
        return is_array($s) && empty($s[$kind]) && !empty($s['source_key']) &&
           $s['source_key']===$key;
    }
    public static function last():array{return self::$last;}
}
MAD4B_Transport_PDF_Central_Alerts_V1::boot();
}

