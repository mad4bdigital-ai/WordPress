<?php
/**
 * Plugin Name: MAD4B Package Transport Needs & Tier-Aware Draft Resolver
 * Description: Demand-based itinerary transport scope, native package-level classification, and on-demand route/vehicle candidate inspection for draft Tour Rate Generation.
 * Version: 2.1.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Package_Transport_Needs_V2', false)) {
final class MAD4B_Package_Transport_Needs_V2 {
    const CONTRACT='mad4b.package-transport-needs.v2';
    const FIELD='mad4b_transport_scope_v2';
    const TIERS=[
        'silver-package'=>['limousine','hiace','coaster','bus'],
        'gold-package'=>['luxury_7_seats','hiace','h1'],
        'platinum-package'=>['luxury_7_seats','h1'],
        'diamond-package'=>['luxury_7_seats','h1'],
    ];
    const MODES=['road'=>568,'train'=>578,'flight'=>594,'boat'=>581];
    private static array $cachedTerms=[];
    private static function words():array {
        $l=substr((string)(function_exists('get_user_locale')?get_user_locale():get_locale()),0,2);
        $names=[
            'en'=>['scope'=>'Travel boundary','auto'=>'Identify from route','city'=>'Within city','governorate'=>'Within governorate','country'=>'Between governorates / domestic','international'=>'Between countries'],
            'ar'=>['scope'=>'نطاق الانتقال','auto'=>'تحديد تلقائي من المسار','city'=>'داخل المدينة','governorate'=>'داخل المحافظة','country'=>'بين المحافظات / داخلي','international'=>'بين الدول / دولي'],
            'es'=>['scope'=>'Ámbito del traslado','auto'=>'Detectar según ruta','city'=>'Dentro de la ciudad','governorate'=>'Dentro de la provincia','country'=>'Entre provincias','international'=>'Entre países'],
            'fr'=>['scope'=>'Portée du trajet','auto'=>'Déterminer selon l’itinéraire','city'=>'Dans la ville','governorate'=>'Dans la province','country'=>'Entre provinces','international'=>'Entre pays'],
            'de'=>['scope'=>'Fahrtbereich','auto'=>'Aus der Route ableiten','city'=>'Innerhalb der Stadt','governorate'=>'In der Region','country'=>'Zwischen Regionen','international'=>'International'],
            'it'=>['scope'=>'Ambito del trasferimento','auto'=>'Rilevare dal percorso','city'=>'In città','governorate'=>'Nella provincia','country'=>'Tra province','international'=>'Tra paesi']
        ];
        return $names[$l]??$names['en'];
    }
    public static function bindTax():void {
        // Reuse the native Package Levels taxonomy instead of a shadow product-tier store.
        if(taxonomy_exists('package_levels')&&post_type_exists('transportations'))
            register_taxonomy_for_object_type('package_levels','transportations');
    }
    public static function fields($fields,$manager=null) {
        if(!is_array($fields))return $fields;
        $w=self::words();$reorder=[
          'mad4b_transport_need_v1','mad4b_transport_from_term_v1',
          'mad4b_transport_to_term_v1',self::FIELD,
          'mad4b_transport_mode_v1','mad4b_transport_service_v1',
          'mad4b_transport_vehicle_v1','mad4b_transport_notes_v1',
          'mad4b_transport_sources_v1'
        ];
        foreach($fields as &$outer) {
            if(!is_array($outer)||
                !in_array($outer['name']??'',['itinerary_item','program_itinerary'],true)||
                !is_array($outer['repeater-fields']??null))continue;
            $known=array_column($outer['repeater-fields'],'name');
            if(!in_array('mad4b_transport_need_v1',$known,true))continue;
            if(!in_array(self::FIELD,$known,true)){
                $scope=['name'=>self::FIELD,'title'=>$w['scope'],'type'=>'select','object_type'=>'field',
                    'options_source'=>'manual','default_val'=>'auto','width'=>'50%',
                    'id'=>907691,'isNested'=>true,'is_searchable'=>false,'is_required'=>false,
                    'description'=>'A planning classification, not a verified distance, travel time, permitted border crossing, or price.',
                    'options'=>[]];
                foreach(['auto','city','governorate','country','international'] as $v)
                    $scope['options'][]=['key'=>$v,'value'=>$w[$v]];
                $outer['repeater-fields'][]=$scope;
            }
            $order=array_flip($reorder);
            $indexed=[];
            foreach($outer['repeater-fields'] as $i=>$f)$indexed[]=['i'=>$i,'field'=>$f];
            usort($indexed,static function($a,$b)use($order){
                $n1=$a['field']['name']??'';$n2=$b['field']['name']??'';
                $p1=$order[$n1]??(-100+$a['i']*.001);
                $p2=$order[$n2]??(-100+$b['i']*.001);
                return ($p1<=>$p2)?:($a['i']<=>$b['i']);
            });
            $outer['repeater-fields']=array_column($indexed,'field');
        }unset($outer);
        return $fields;
    }
    public static function canonicalTerm(int $id,string $tax='destinations'):int {
        if(!$id||!($t=get_term($id,$tax)) instanceof WP_Term)return 0;
        $en=(int)apply_filters('wpml_object_id',$id,$tax,true,'en');
        return $en&&get_term($en,$tax) instanceof WP_Term?$en:$id;
    }
    private static function ancestors(int $id):array {
        $id=self::canonicalTerm($id);
        if(!$id)return [];
        if(isset(self::$cachedTerms[$id]))return self::$cachedTerms[$id];
        $all=array_merge([$id],array_map('intval',get_ancestors($id,'destinations','taxonomy')));
        return self::$cachedTerms[$id]=$all;
    }
    private static function closestCountry(int $id):int {
        $a=self::ancestors($id);
        foreach($a as $i=>$termid){
            $term=get_term($termid,'destinations');$parent=($term instanceof WP_Term)?get_term($term->parent,'destinations'):null;
            if($parent instanceof WP_Term && (int)$parent->parent===0)return $termid;
        }
        return 0;
    }
    private static function province(int $id,int $country):int {
        $a=self::ancestors($id);
        foreach($a as $termid){
            $term=get_term($termid,'destinations');
            if($term instanceof WP_Term && (int)$term->parent===$country)return $termid;
        }
        return 0;
    }
    private static function city(int $id,int $province):int {
        $a=self::ancestors($id);
        foreach($a as $termid){
            $term=get_term($termid,'destinations');
            if($term instanceof WP_Term && (int)$term->parent===$province)return $termid;
        }
        return 0;
    }
    public static function scope(int $from,int $to):array {
        $a=self::canonicalTerm($from);$b=self::canonicalTerm($to);
        if(!$a||!$b)return ['scope'=>'unknown','basis'=>'endpoints_missing','from'=>$a,'to'=>$b];
        $c1=self::closestCountry($a);$c2=self::closestCountry($b);
        if(!$c1||!$c2)return ['scope'=>'unknown','basis'=>'country_hierarchy_unverified','from'=>$a,'to'=>$b];
        if($c1!==$c2)return ['scope'=>'international','basis'=>'different_country_terms','from'=>$a,'to'=>$b];
        $p1=self::province($a,$c1);$p2=self::province($b,$c2);
        if(!$p1||!$p2)return ['scope'=>'unknown','basis'=>'governorate_hierarchy_unverified','from'=>$a,'to'=>$b];
        if($p1!==$p2)return ['scope'=>'country','basis'=>'different_governorates_same_country','from'=>$a,'to'=>$b];
        $city1=self::city($a,$p1);$city2=self::city($b,$p2);
        if($city1&&$city2&&$city1===$city2){
            // A same-city ancestor is insufficient when towns have been nested
            // under a nearby city in legacy editorial taxonomy. A direct
            // city/area relation is admissible; deeper hierarchies need review.
            $anc1=self::ancestors($a);$anc2=self::ancestors($b);
            $depth1=array_search($city1,$anc1,true);
            $depth2=array_search($city2,$anc2,true);
            if($depth1!==false&&$depth2!==false&&$depth1<=1&&$depth2<=1)
                return ['scope'=>'city','basis'=>'same_direct_city_area','from'=>$a,'to'=>$b];
            return ['scope'=>'governorate','basis'=>'nested_city_boundary_unverified','from'=>$a,'to'=>$b];
        }
        return ['scope'=>'governorate','basis'=>$city1&&$city2?'different_cities_same_governorate':'city_boundaries_unverified','from'=>$a,'to'=>$b];
    }
    public static function tierSlug(int $term):string {
        $id=self::canonicalTerm($term,'package_levels');$t=$id?get_term($id,'package_levels'):null;
        return $t instanceof WP_Term?(string)$t->slug:'';
    }
    public static function priceVehicles(int $source):array {
        // Native vehicle taxonomy + canonical Vehicle Profile km/min are the
        // sources of truth. A PDF fixed-route quotation is NOT required.
        if(get_post_type($source)!=='transportations'||
           !class_exists('MAD4B_Transport_Distance_Time_V1',false))return [];
        $types=wp_get_object_terms($source,'transport-vehicle-types',['fields'=>'slugs']);
        if(is_wp_error($types)||!$types)return [];
        $profiles=MAD4B_Transport_Distance_Time_V1::current();
        if(($profiles['vehicle_profile_owner']??'')==='invalid_term_meta_no_fallback')return [];
        $out=[];$map=['luxury-7-seats'=>'luxury_7_seats'];
        foreach($types as $slug){
            $key=$map[$slug]??(string)$slug;
            $profile=$profiles['profiles'][$key]??null;
            if(!is_array($profile)||!is_numeric($profile['per_km']??null)||
               !is_numeric($profile['per_drive_min']??null)||
               (float)$profile['per_km']<=0||(float)$profile['per_drive_min']<=0)
               continue;
            $out[$key]=['per_km'=>(float)$profile['per_km'],
                'per_drive_min'=>(float)$profile['per_drive_min'],
                'unit'=>'EGP/km + EGP/min','source'=>(string)($profile['source']??'unknown')];
        }
        return $out;
    }
    public static function sourceTierKeys(int $transport):array {
        $vehicles=self::priceVehicles($transport);$eligible=[];
        foreach(self::TIERS as $level=>$preferences)if(array_intersect(array_keys($vehicles),$preferences))
            $eligible[$level]=array_values(array_intersect($preferences,array_keys($vehicles)));
        return $eligible;
    }
    public static function tierMatch(int $post,int $tier,?array $vehicleSources=null):array {
        $slug=self::tierSlug($tier);
        if(!isset(self::TIERS[$slug]))return ['eligible'=>false,'status'=>'package_tier_not_known'];
        $native=wp_get_object_terms($post,'package_levels',['fields'=>'ids']);
        if(is_wp_error($native))return ['eligible'=>false,'status'=>'package_level_taxonomy_unavailable'];
        $attached=[];
        foreach((array)$native as $id){$t=self::tierSlug((int)$id);if($t)$attached[$t]=true;}
        $evidence=$vehicleSources===null?self::sourceTierKeys($post):[$slug=>array_values(array_intersect(self::TIERS[$slug],array_keys($vehicleSources)))];
        $hasSource=!empty($evidence[$slug]);
        if(!$hasSource)return ['eligible'=>false,'status'=>'no_tier_compatible_calibrated_vehicle'];
        if(!isset($attached[$slug]))return ['eligible'=>false,'status'=>'transport_package_level_not_assigned'];
        return ['eligible'=>true,'status'=>'tier_candidate_only',
            'vehicle_preferences'=>$evidence[$slug],'commercial_ready'=>false];
    }
    public static function inspect(int $tour,int $tier,int $program=0,string $startDate=''):array {
        $out=['contract'=>self::CONTRACT,'tour_id'=>$tour,'package_term_id'=>$tier,
            'program_id'=>$program,'trip_start_date_sample'=>$startDate?:null,'date_basis'=>'single_start_date_preview_not_full_rate_window','days'=>[],'requirements_total'=>0,
            'qualified_candidate_total'=>0,'read_only'=>true,'prices_changed'=>false,
            'checkout_ready'=>false,'commercial_cost_approved'=>false,
            'component_sale_price_applied_to_package_total'=>false,
            'company_profit_applied_once_to_certified_total_cost_only'=>true];
        $source=class_exists('MAD4B_Guide_Service_Composition_V1',false)
            ?MAD4B_Guide_Service_Composition_V1::source($tour,$program)
            :new WP_Error('itinerary_source_unavailable');
        if(is_wp_error($source))return $out+['status'=>$source->get_error_code()];
        $rows=$source['source_kind']==='term'
            ?get_term_meta((int)$source['source_id'],'program_itinerary',true)
            :get_post_meta((int)$source['source_id'],'itinerary_item',true);
        if(!is_array($rows))return $out+['status'=>'itinerary_not_array'];
        $slug=self::tierSlug($tier);
        if($tier>0&&!isset(self::TIERS[$slug]))return $out+['status'=>'package_level_invalid'];
        $language=apply_filters('wpml_post_language_details',null,$tour);
        $lang=is_array($language)?(string)($language['language_code']??'en'):'en';
        $lang=in_array($lang,['en','ar','fr','de','it','es'],true)?$lang:'en';
        // Day tours may have several itinerary STOP rows, while the certified
        // source has exactly one day key ('day-1'). Show each stop only as an
        // editorial transport demand; every explicit leg shares day_offset=0.
        $singleDayStops=in_array((string)($source['day_unit_basis']??''),[
            'explicit_one_day_aggregated_stages',
            'explicit_single_day_duration_taxonomy',
        ],true);
        foreach($rows as $key=>$row) {
            if(!is_array($row)||(!isset($source['days'][$key])&&!$singleDayStops))continue;
            $need=(string)($row['mad4b_transport_need_v1']??'review');
            if(!in_array($need,['required','optional','none','review'],true))$need='review';
            $from=absint($row['mad4b_transport_from_term_v1']??0);
            $to=absint($row['mad4b_transport_to_term_v1']??0);
            $boundary=self::scope($from,$to);
            $mode=(string)($row['mad4b_transport_mode_v1']??'auto');
            $vehicle=(string)($row['mad4b_transport_vehicle_v1']??'auto');
            $override=(string)($row[self::FIELD]??'auto');
            $overrideValid=in_array($override,['auto','city','governorate','country','international'],true);
            $review=$overrideValid&&$override!=='auto'&&
                $boundary['scope']!=='unknown'&&$override!==$boundary['scope'];
            $item=['day_key'=>(string)$key,
                'day_title'=>mb_substr(sanitize_text_field((string)($row['title']??'')),0,150),
                'itinerary_row_role'=>$singleDayStops?'stop_within_one_day':'numbered_day',
                'day_group'=>$singleDayStops?'day-1':(string)$key,
                'day_offset'=>$singleDayStops?0:min(365,count($out['days'])),
                'charge_authorized_from_row_alone'=>false,
                'need'=>$need,'from'=>$from,'to'=>$to,'boundary'=>$boundary,
                'boundary_override'=>$overrideValid?$override:'invalid',
                'boundary_conflict_requires_review'=>$review,'mode'=>$mode,
                'vehicle_preference'=>$vehicle,
                'service_kind'=>(string)($row['mad4b_transport_service_v1']??'any'),
                'package_level'=>$slug,
                'status'=>'needs_editor_review','eligible'=>[],'reviews'=>[],
                'direct_transport_post_required'=>false,
                'availability_checked'=>false,'cost_receipt_approved'=>false];
            if($need==='none')$item['status']='no_transport';
            elseif($need==='review')$item['status']='need_unreviewed';
            elseif(!$from||!$to)$item['status']='route_endpoints_missing';
            elseif($review)$item['status']='scope_override_conflict';
            elseif(!in_array($mode,['auto','road'],true))$item['status']='non_road_provider_required';
            elseif(!$tier)$item['status']='package_level_required';
            elseif(!class_exists('MAD4B_Transport_Package_Workflow_V1',false)||
                !MAD4B_Transport_Package_Workflow_V1::permitted())
                $item['status']='native_candidate_provider_unavailable';
            else {
                $stage=['key'=>'req-'.substr(hash('sha256',(string)$key),0,14),
                    'label'=>$item['day_title']?:'Daily transfer',
                    'day_offset'=>$singleDayStops?0:min(365,count($out['days'])),'origin_term_id'=>$from,
                    'destination_term_id'=>$to,'return_to_origin'=>false,
                    'required'=>$need==='required','join'=>'OR',
                    'service_kind'=>(string)($row['mad4b_transport_service_v1']??'any'),
                    'price_policy'=>'inquiry','transport_ids'=>[]];
                $candidates=MAD4B_Transport_Package_Workflow_V1::candidates($stage,$lang,$startDate);
                if(is_wp_error($candidates))$item['status']=$candidates->get_error_code();
                else {
                    $item['service_date']=$candidates['service_date']??null;
                    foreach((array)($candidates['draft_eligible']??[]) as $candidate){
                        $id=(int)($candidate['post_id']??0);
                        $sources=(array)($candidate['vehicle_price_sources']??[]);
                        $matched=self::tierMatch($id,$tier,$sources);
                        if(!$matched['eligible']) {
                            $item['reviews'][]=['transportation_id'=>$id,
                                'reason'=>$matched['status']];
                            continue;
                        }
                        $prices=$sources;
                        $preferred=$vehicle!=='auto'?$vehicle:null;
                        $options=$preferred?array_values(array_intersect([$preferred],$matched['vehicle_preferences'])):$matched['vehicle_preferences'];
                        $available=array_values(array_filter($options,static fn($v)=>isset($prices[$v])));
                        if(!$available){
                            $item['reviews'][]=['transportation_id'=>$id,
                                'reason'=>'preferred_vehicle_price_source_missing'];
                            continue;
                        }
                        $selected=$prices[$available[0]];
                        $pdfReference=null;$pdfCheck=$selected['fixed_route']??null;
                        if(is_array($pdfCheck))$pdfReference=[
                            'source_key'=>$pdfCheck['selected_source_key'],
                            'company_cost_egp'=>(float)$pdfCheck['cost_after_discount_egp'],
                            'company_selling_preview'=>(array)($pdfCheck['company_selling_preview']??[]),
                            'raw_cost_egp'=>(float)$pdfCheck['raw_pdf_cost_egp'],
                            'company_discount_pct'=>(float)$pdfCheck['company_discount_pct'],
                            'supplier_rebate_pct'=>(float)($pdfCheck['supplier_rebate_pct']??0),
                            'supplier_rebate_beneficiary'=>'company_only','traveler_discount_pct'=>0,
                            'customer_promotion_applied'=>false,'source'=>'original_2026_pdf_after_company_policy',
                            'commercial_ready'=>false,'selected_for_rate'=>false,
                        ];
                        $native=$selected['native_fixed_rate']??null;
                        $nativeReference=is_array($native)&&($native['status']??'')==='native_fixed_rate_ready'?array_intersect_key($native,array_flip(['rate_id','cost_egp','valid_from','valid_to','source_key','geographic_price_scope'])):null;
                        $item['eligible'][]=['transportation_id'=>$id,
                            'native_fixed_cost_reference'=>$nativeReference,
                            'geographic_sector'=>$candidate['geographic_sector']??null,
                            'service_date'=>$item['service_date'],
                            'source_key'=>(string)($candidate['source_key']??''),
                            'pdf_fallback_cost_reference'=>$pdfReference,
                            'vehicle_key'=>$available[0],
                            'selected_price_source'=>$selected['preferred_source'],
                            'vehicle_profile_per_km_egp'=>$selected['distance_time']['per_km']??null,
                            'vehicle_profile_per_min_egp'=>$selected['distance_time']['per_drive_min']??null,
                            'distance_and_time_source'=>'google_routes_when_available_else_low_confidence_estimate',
                            'route_cost_estimate_egp'=>$nativeReference['cost_egp']??$pdfReference['company_cost_egp']??null,
                            'cost_unit'=>'per_vehicle_per_transfer','quantity_verified'=>false,
                            'price_role'=>'native_vehicle_cost_profile',
                            'requires_occupancy_and_date_recheck'=>true,
                            'rate_assigned'=>false,'source_price_approved'=>false];
                    }
                    $item['status']=$item['eligible']?'route_and_tier_candidates_need_rate_review':
                        'no_tier_and_route_qualified_candidate';
                    $out['qualified_candidate_total']+=count($item['eligible']);
                }
            }
            if(in_array($need,['required','optional'],true))$out['requirements_total']++;
            $out['days'][]=$item;
        }
        $out['source_hash']=$source['source_hash'];
        $out['status']='ok';
        return $out;
    }
    /** One-to-one matching of declared transfer needs, not commercial receipt approval. */
    public static function coverage(array $needs,array $reference):array {
        $out=['status'=>'transport_requirements_unavailable','required_count'=>0,'matched_count'=>0,'matches'=>[],'blockers'=>[],'unmatched_saved_stages'=>[],'declared_requirements_covered'=>false,'pickup_dropoff_confirmed'=>false,'commercially_approved'=>false];
        if(($needs['status']??null)!=='ok'||empty($needs['days'])||empty($needs['source_hash']))return $out;
        $date=$needs['trip_start_date_sample']??null;
        if(!is_string($date)||$date===''||!is_callable(['MAD4B_Transport_Cost_Bridge_V1','stage_date'])||!is_callable(['MAD4B_Transport_Native_Cost_Inheritance_V1','exact_reference_id']))return $out;
        $inputs=[];$lines=[];
        if(($reference['status']??null)==='selected_transport_cost_reference_only'&&!empty($reference['saved_selection_coverage_verified'])&&($reference['trip_start_date']??null)===$date){
            foreach((array)($reference['selected_route_inputs']??[]) as $r){$key=$r['stage_key']??null;if(!is_string($key)||$key===''||isset($inputs[$key])){$out['blockers'][]='duplicate_saved_route_input';continue;}$inputs[$key]=$r;}
            foreach((array)($reference['lines']??[]) as $r){$key=$r['stage_key']??null;if(!is_string($key)||$key===''||isset($lines[$key])||!isset($inputs[$key])){$out['blockers'][]='saved_route_quote_identity_mismatch';continue;}$lines[$key]=$r;}
        }
        $options=[];$seen=[];$reverse=[];
        $exact=MAD4B_Transport_Native_Cost_Inheritance_V1::class;
        foreach($needs['days'] as $day){
            $key=$day['day_key']??null;$need=$day['need']??null;
            if(!is_string($key)||$key===''||isset($seen[$key])){$out['blockers'][]='invalid_or_duplicate_itinerary_need';continue;}$seen[$key]=true;
            if(in_array($need,['none','optional'],true))continue;
            if($need!=='required'){$out['blockers'][]=$key.':transport_need_unreviewed';continue;}
            $out['required_count']++;$options[$key]=[];
            // The current original itinerary schema declares city transfers, not exact pickup points or round trips.
            if(($day['service_kind']??null)!=='transfer'||!in_array($day['mode']??null,['auto','road'],true)||!empty($day['boundary_conflict_requires_review'])||!in_array($day['boundary']['scope']??null,['city','governorate','country'],true)){$out['blockers'][]=$key.':transport_scope_review_required';continue;}
            $from=$exact::exact_reference_id($day['from']??0);$to=$exact::exact_reference_id($day['to']??0);
            if(!$from||!$to||$from===$to){$out['blockers'][]=$key.':transport_endpoint_scope_unverified';continue;}
            $serviceDate=MAD4B_Transport_Cost_Bridge_V1::stage_date($date,$day['day_offset']??null);
            if(is_wp_error($serviceDate)||$serviceDate!==($day['service_date']??null)){$out['blockers'][]=$key.':transport_service_date_unverified';continue;}
            foreach($lines as $stage=>$line){
                $input=$inputs[$stage];$id=$exact::exact_reference_id($input['transportation_id']??0);
                if(!$id||$id!==($line['transportation_id']??null)||($input['service']??'transfer')!=='transfer'||($line['service_date']??null)!==$serviceDate||($line['day_offset']??null)!==($day['day_offset']??null)||self::canonicalTerm($exact::exact_reference_id($input['from_term_id']??0))!==self::canonicalTerm($from)||self::canonicalTerm($exact::exact_reference_id($input['to_term_id']??0))!==self::canonicalTerm($to)||!is_numeric($line['selected_line_cost_egp']??null)||!is_finite((float)$line['selected_line_cost_egp'])||(float)$line['selected_line_cost_egp']<=0)continue;
                foreach((array)($day['eligible']??[]) as $candidate){
                    if(($candidate['transportation_id']??null)!==$id||($candidate['vehicle_key']??null)!==($line['vehicle']??null))continue;
                    $options[$key][]=$stage;$reverse[$stage][]=$key;break;
                }
            }
        }
        $used=[];foreach($options as $key=>$matches){
            if(count($matches)!==1||count($reverse[$matches[0]]??[])!==1){$out['blockers'][]=$key.':'.($matches?'ambiguous_saved_transport_match':'required_transport_cost_missing');continue;}
            $stage=$matches[0];$used[$stage]=true;$out['matches'][]=['day_key'=>$key,'stage_key'=>$stage,'service_date'=>$lines[$stage]['service_date'],'transportation_id'=>$lines[$stage]['transportation_id']];$out['matched_count']++;
        }
        $out['unmatched_saved_stages']=array_values(array_diff(array_keys($inputs),array_keys($used)));
        if($out['unmatched_saved_stages'])$out['blockers'][]='saved_transport_not_mapped_to_required_itinerary';
        if(!empty($reference['selected_tour_rate_id'])&&($reference['status']??null)!=='selected_transport_cost_reference_only')$out['blockers'][]='selected_transport_cost_unavailable';
        $out['declared_requirements_covered']=!$out['blockers']&&$out['matched_count']===$out['required_count'];
        $out['status']=$out['declared_requirements_covered']?'declared_transport_requirements_matched':'transport_requirement_gaps';
        return $out;
    }
    public static function ratePreview(int $rate):array {
        $tour=(int)get_post_meta($rate,'related_tour_id',true);
        $tier=(int)get_post_meta($rate,'related_package_term_id',true);
        $program=(int)get_post_meta($rate,'related_program_term_id',true);
        $raw=get_post_meta($rate,'tour_rate_start_date',true);
        $start=is_scalar($raw)&&ctype_digit((string)$raw)&&(int)$raw>0?gmdate('Y-m-d',(int)$raw):'';
        return self::inspect($tour,$tier,$program,$start);
    }
    public static function addBox():void {
        add_meta_box('mad4b-transport-needs-v2','Transport Needs → Dynamic Tour Rate Candidates',
            [__CLASS__,'showBox'],'tour-rates','normal','default');
    }
    public static function showBox($post):void {
        if(!current_user_can('edit_post',$post->ID))return;
        $p=self::ratePreview((int)$post->ID);
        echo '<p>Demand-based suggestions only. No direct transportation assignment, price approval, stock check, or booking change.</p>';
        echo '<p><strong>Result:</strong> '.esc_html($p['status']??'unknown').
            ' · Requirements: '.(int)($p['requirements_total']??0).
            ' · Route and tier candidates: '.(int)($p['qualified_candidate_total']??0).'</p>';
        if(empty($p['days']))return;
        echo '<div style="max-height:320px;overflow:auto"><table class="widefat striped"><thead><tr><th>Day</th><th>Demand</th><th>Boundary</th><th>Draft candidates</th><th>Review</th></tr></thead><tbody>';
        foreach($p['days'] as $r){
            $refs=array_slice((array)($r['eligible']??[]),0,5);
            $labels=array_map(static function($v){
                $label=(string)($v['source_key']??'').'/'.$v['vehicle_key'];
                $native=$v['native_fixed_cost_reference']??null;
                if(is_array($native))return $label.' · Native rate #'.(int)$native['rate_id'].' · '.number_format($native['cost_egp'],2).' EGP/vehicle · '.($v['service_date']??'Date unknown');
                $pdf=$v['pdf_fallback_cost_reference']??null;
                if(is_array($pdf)){
                    $label.=' · PDF company cost '.number_format($pdf['company_cost_egp'],2).' EGP';
                    $profit=$pdf['company_selling_preview']??null;
                    if(is_array($profit)&&($profit['status']??'')==='company_indicative_selling_price_ready')
                        $label.=' · isolated indication '.number_format($profit['indicative_selling_price_egp'],2).' EGP';
                }
                return $label;
            },$refs);
            echo '<tr><td>'.esc_html($r['day_title']).'</td><td>'.esc_html($r['need']).
                '</td><td>'.esc_html($r['boundary']['scope']??'unknown').
                '</td><td>'.esc_html(implode(', ',$labels)).'</td><td>'.
                esc_html($r['status']).'</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    public static function hint($hint,$plan,$input) {
        if(!is_array($hint)||!is_array($plan)||($plan['kind']??'')!=='tour')return $hint;
        $tier=absint($input['package_term_id']??0);
        $preview=self::inspect((int)($plan['parent_id']??0),$tier,
            absint($input['program_term_id']??0),is_string($input['valid_from']??null)?$input['valid_from']:'');
        $hint['transport_need_resolution_v2']=$preview;
        if(!isset($hint['schema']))$hint['schema']='mad4b-rate-generator-hybrid-context.v1';
        return $hint;
    }
    public static function boot():void {
        add_action('init',[__CLASS__,'bindTax'],75);
        add_filter('jet-engine/meta-boxes/raw-fields',[__CLASS__,'fields'],93,2);
        add_filter('mad4b/rate_generator/plan',[__CLASS__,'hint'],42,3);
        add_action('add_meta_boxes_tour-rates',[__CLASS__,'addBox'],45);
    }
}
MAD4B_Package_Transport_Needs_V2::boot();
}

