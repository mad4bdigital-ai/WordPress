<?php
/**
 * MAD4B Package Stage Sourcing — source-backed editorial discovery only.
 * Version: 1.0.2
 * NOT an authoring store, supplier tariff, Rate selector or booking authority.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Package_Stage_Sourcing_V1', false)) {
final class MAD4B_Package_Stage_Sourcing_V1 {
    private static array $hotelCache=[];
    private static function edit(int $id):string {
        return (string) get_edit_post_link($id,'raw');
    }
    private static function relationStatusCounts(int $property,array $map):array {
        global $wpdb;

        $zero=['publish'=>0,'draft'=>0,'other'=>0];
        if(empty($map['relation_id'])||empty($map['unit_post_type']))return $zero;
        $name=$wpdb->prefix.$map['relation_table_suffix'];
        if(!preg_match('/^[A-Za-z0-9_]+$/D',$name))return $zero;
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT p.post_status,COUNT(DISTINCT r.child_object_id) count_units
             FROM {$name} r JOIN {$wpdb->posts} p
               ON p.ID=r.child_object_id AND p.post_type=%s
             WHERE r.rel_id=%d AND r.parent_object_id=%d
             GROUP BY p.post_status",
             $map['unit_post_type'],(int)$map['relation_id'],$property),ARRAY_A);
        foreach((array)$rows as $row){
            $k=$row['post_status']==='publish'?'publish':
               ($row['post_status']==='draft'?'draft':'other');
            $zero[$k]+=(int)($row['count_units']??0);
        }
        return $zero;
    }
    private static function hotel(int $tour,array $stage,int $tier):array {
        $scope=class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false)
            ?MAD4B_Package_Stage_Rate_Guard_V1::stageScope($tour,$stage)
            :['status'=>'unmapped','accepted_term_ids'=>[],'destination'=>''];
        $map=function_exists('abk_entity_map')?abk_entity_map():null;
        $out=['type'=>'published_hotel_property_pool','status'=>'editorial_discovery_only',
            'destination'=>$scope['destination']??'','tier_id'=>$tier,
            'source'=>'native_properties_destinations_stars_package_levels_and_entity_map',
            'properties'=>[],'source_property_count'=>0,
            'tier_matched_count'=>0,'tier_unclassified_count'=>0,
            'missing_native_units_count'=>0,'draft_native_units_discovered'=>0,
            'published_native_units_discovered'=>0,'excluded_wrong_locality'=>0,
            'city_location_unverified_count'=>0,
            'supplier_cost_total'=>null,'ready'=>false,'writes'=>false];
        if(!is_array($map)){$out['status']='native_entity_map_unavailable';return $out;}
        $terms=array_map('absint',(array)($scope['accepted_term_ids']??[]));
        $key=hash('sha256',wp_json_encode([get_current_blog_id(),$tour,$tier,$scope,$stage['lodging_kind']??'',$map]));
        if(isset(self::$hotelCache[$key]))return self::$hotelCache[$key];
        if(($scope['status']??'unmapped')!=='mapped'||!$terms)
            return self::$hotelCache[$key]=$out;
        $ids=get_posts(['post_type'=>$map['property_post_type'],'post_status'=>'publish',
            'fields'=>'ids','posts_per_page'=>-1,'no_found_rows'=>true,'orderby'=>'ID','order'=>'ASC',
            'suppress_filters'=>true,'tax_query'=>[[
                'taxonomy'=>'destinations','field'=>'term_id',
                'terms'=>$terms,'operator'=>'IN','include_children'=>false
            ]]]);
        foreach($ids as $id){
            $id=(int)$id;
            if(get_post_type($id)!==$map['property_post_type']||get_post_status($id)!=='publish')continue;
            if(get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')continue;
            $kind=wp_get_object_terms($id,'property-types',['fields'=>'slugs']);
            if(is_wp_error($kind)||!array_intersect((array)$kind,['hotel','resort']))continue;
            $dest=wp_get_object_terms($id,'destinations',['fields'=>'slugs']);
            if(is_wp_error($dest))continue;
            // Aswan governorate is too broad: Abu Simbel is another city.
            if(($scope['destination']??'')==='aswan' &&
                in_array('abu-simbel-temples',(array)$dest,true)){
                $out['excluded_wrong_locality']++;continue;
            }
            $stars=wp_get_object_terms($id,'stars',['fields'=>'slugs']);
            $levels=wp_get_object_terms($id,'package_levels',['fields'=>'ids']);
            if(is_wp_error($stars))$stars=[];
            if(is_wp_error($levels))$levels=[];
            $eligible=class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false)
                ? MAD4B_Package_Stage_Rate_Guard_V1::propertyEligibility($id,$tier,$scope,
                    (string)($stage['lodging_kind']??'hotel'))
                : ['eligible'=>false,'reason'=>'generator_guard_unavailable'];
            $unitStatus=self::relationStatusCounts($id,$map);
            $unitCount=array_sum($unitStatus);
            $cityVerified=($scope['destination']??'')!=='aswan' ||
                in_array('aswan-city',(array)$dest,true);
            $out['source_property_count']++;
            if(!$cityVerified)$out['city_location_unverified_count']++;
            if($eligible['eligible'])$out['tier_matched_count']++;
            elseif(!$levels)$out['tier_unclassified_count']++;
            if(!$unitStatus['publish'])$out['missing_native_units_count']++;
            $out['draft_native_units_discovered']+=$unitStatus['draft'];
            $out['published_native_units_discovered']+=$unitStatus['publish'];
            $draftEditors=[];
            if($unitStatus['draft']>0){
                global $wpdb;
                $relationTable=$wpdb->prefix.$map['relation_table_suffix'];
                if(!empty($map['relation_id'])&&!empty($map['unit_post_type'])&&preg_match('/^[A-Za-z0-9_]+$/D',$relationTable)){
                    $draftIds=$wpdb->get_col($wpdb->prepare(
                       "SELECT DISTINCT p.ID FROM {$relationTable} r
                        JOIN {$wpdb->posts} p ON p.ID=r.child_object_id
                        WHERE r.rel_id=%d AND r.parent_object_id=%d
                          AND p.post_type=%s AND p.post_status='draft'
                        ORDER BY p.ID ASC",(int)$map['relation_id'],$id,$map['unit_post_type']));
                    foreach((array)$draftIds as $uid){
                        $uid=(int)$uid;
                        $r=get_post_meta($uid,'_mad4b_room_source_receipt_v1',true);
                        $capacity=get_post_meta($uid,'unit_max_occupancy',true);
                        $draftEditors[]=[
                            'id'=>$uid,
                            'title'=>wp_strip_all_tags(html_entity_decode(
                                get_the_title($uid),ENT_QUOTES,'UTF-8')),
                            'capacity'=>(is_numeric($capacity)&&(int)$capacity>0)
                                ?(int)$capacity:null,
                            'source_verified'=>is_array($r) &&
                                (int)($r['property_id']??0)===$id &&
                                !empty($r['source_url']),
                            'ready'=>false,
                            'supplier_cost_verified'=>false,
                            'edit_url'=>current_user_can('edit_post',$uid)
                                ?self::edit($uid):''
                        ];
                    }
                }
            }
            $out['properties'][]=[
                'id'=>$id,'title'=>wp_strip_all_tags(html_entity_decode(
                    get_the_title($id),ENT_QUOTES,'UTF-8')),
                'stars'=>array_values((array)$stars),
                'native_tiers'=>array_values(array_map('intval',(array)$levels)),
                'native_unit_count'=>$unitCount,
                'native_published_unit_count'=>$unitStatus['publish'],
                'native_draft_unit_count'=>$unitStatus['draft'],
                'source_unit_draft_editors'=>$draftEditors,
                'stage_city_location_verified'=>$cityVerified,
                'tier_eligible'=>$eligible['eligible'],
                'tier_status'=>$eligible['eligible']?'tier_matched':
                    (!$levels?'tier_unclassified':$eligible['reason']),
                'edit_url'=>self::edit($id),
                'supplier_cost_verified'=>false
            ];
        }
        usort($out['properties'],static function($a,$b){
            if($a['tier_eligible']!==$b['tier_eligible'])return $a['tier_eligible']?-1:1;
            if($a['native_unit_count']!==$b['native_unit_count'])
                return $b['native_unit_count']<=>$a['native_unit_count'];
            return strcmp($a['title'],$b['title']);
        });
        return self::$hotelCache[$key]=$out;
    }
    /** Read source itinerary wording; this is NOT train/timetable approval. */
    private static function trainRoute(int $tour,array $stage):array {
        $source=class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false)
            ?MAD4B_Package_Stage_Rate_Guard_V1::canonicalTour($tour):$tour;
        $raw=get_post_meta($source,'itinerary_item',true);
        $day=(int)($stage['source_day_start']??0);
        // JetEngine repeaters are keyed by "item-0", "item-1", not by
        // integer day. Preserve original order before day-index lookup.
        $days=is_array($raw)?array_values($raw):[];
        $entry=(array)($days[$day-1]??[]);
        $title=html_entity_decode(wp_strip_all_tags((string)($entry['title']??'')),ENT_QUOTES,'UTF-8');
        $body=html_entity_decode(wp_strip_all_tags((string)($entry['description']??'')),ENT_QUOTES,'UTF-8');
        $short=mb_substr(preg_replace('/\s+/u',' ',$title.' '.$body),0,1500);
        $to='';
        if(preg_match('/sleeper train\s+to\s+aswan|train to aswan/iu',$short))$to='aswan';
        elseif(preg_match('/sleeper train\s+(?:back\s+)?to\s+cairo|train back to cairo/iu',$short))$to='cairo';
        // In 60623 the return sleeper departs Luxor; no implication that a
        // train from Aswan itself is the booking segment.
        $from=$to==='aswan'&&preg_match('/cairo/iu',$short)?'cairo':'';
        $originEvidence=$from?'itinerary_text_explicit_city':null;
        if($to==='cairo'&&preg_match('/luxor/iu',$short)){
            $from='luxor';$originEvidence='original_itinerary_explicit_luxor';
        }
        // The outbound Day-2 source header says "to Aswan"; its previous
        // verified Cairo hotel stay ends on Day 2. Use that *saved Tour
        // stage geometry*, not a guessed origin from a sightseeing place.
        if(!$from&&$to==='aswan'){
            $plan=get_post_meta($source,'_mad4b_package_accommodation_source_plan_v1',true);
            $matches=[];
            foreach((array)($plan['stages']??[]) as $previous){
                if(!is_array($previous)||!in_array($previous['lodging_kind']??'',
                    ['hotel','resort'],true))continue;
                $end=(int)($previous['source_day_start']??0)+(int)($previous['nights']??0);
                if($end===$day&&($previous['destination_key']??'')==='cairo')
                    $matches[]=$previous;
            }
            if(count($matches)===1){$from='cairo';$originEvidence='adjacent_verified_cairo_hotel_stage';}
        }
        return ['from'=>$from,'to'=>$to,
            'origin_evidence'=>$originEvidence,'source_day'=>$day,
            'source_title'=>mb_substr($title,0,160),
            'status'=>$from&&$to?'itinerary_route_proposal':'route_not_explicitly_resolved'];
    }
    private static function bashtilStation():int {
        // JetEngine CPT IDs are site-local. Match the exact published
        // native Station identity and real Giza location, not a foreign ID.
        $p=get_page_by_path('upper-egypt-railway-station-bashteel',OBJECT,'stations');
        if(!$p instanceof WP_Post || $p->post_type!=='stations' ||
           $p->post_status!=='publish' ||
           $p->post_title!=='Upper Egypt Railway Station (Bashteel)')
            return 0;
        $slugs=wp_get_object_terms((int)$p->ID,'destinations',['fields'=>'slugs']);
        if(is_wp_error($slugs) || !in_array('giza-city',(array)$slugs,true))
            return 0;
        return (int)$p->ID;
    }
    private static function ramsesStation():int {
        $p=get_page_by_path('ramses-station',OBJECT,'stations');
        if(!$p instanceof WP_Post || $p->post_type!=='stations' ||
           $p->post_status!=='publish' || $p->post_title!=='Ramses Station')return 0;
        $slugs=wp_get_object_terms((int)$p->ID,'destinations',['fields'=>'slugs']);
        return !is_wp_error($slugs)&&in_array('cairo-city',(array)$slugs,true)?(int)$p->ID:0;
    }
    private static function stationCities(int $station):array {
        $terms=wp_get_object_terms($station,'destinations',['fields'=>'slugs']);
        if(is_wp_error($terms))return [];
        $cities=[];
        foreach((array)$terms as $slug){
            if(in_array($slug,['cairo-city','cairo'],true))$cities['cairo']=true;
            if(in_array($slug,['aswan-city','aswan-gov'],true))$cities['aswan']=true;
            if(in_array($slug,['luxor-city','luxor'],true))$cities['luxor']=true;
        }
        // Bashtil is in Giza, but officially serves as Greater Cairo's
        // Upper Egypt train terminal. The exception is ONE verified station
        // identity, not a general Giza/Cairo destination substitution.
        if($station>0 && $station===self::bashtilStation())
            $cities['cairo']=true;
        return array_keys($cities);
    }
    private static function train(int $tour,array $stage):array {
        $route=self::trainRoute($tour,$stage);
        $out=['type'=>'published_sleeper_train_route_candidates',
            'status'=>'editorial_discovery_only',
            'source'=>'native_transportations_stations_sleeper_taxonomy',
            'route'=>$route,'train_candidates'=>[],
            'supplier_cabin_rate_verified'=>false,'schedule_verified'=>false,
            'checkout_ready'=>false,'cost_total'=>null,'writes'=>false];
        if($route['status']!=='itinerary_route_proposal')return $out;
        $bashtil=self::bashtilStation();
        $ramses=self::ramsesStation();
        $ids=get_posts(['post_type'=>'transportations','post_status'=>'publish',
            'fields'=>'ids','posts_per_page'=>-1,'no_found_rows'=>true,'suppress_filters'=>true,
            'tax_query'=>[
                'relation'=>'AND',
                ['taxonomy'=>'transportation-types','field'=>'slug',
                 'terms'=>['train'],'include_children'=>false],
                ['taxonomy'=>'transportation-types','field'=>'slug',
                 'terms'=>['sleeping'],'include_children'=>false]
            ]]);
        foreach($ids as $id){
            $id=(int)$id;
            if(stripos(get_the_title($id),'QA ONLY')!==false ||
                get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')continue;
            $stops=get_post_meta($id,'trans_train_stops',true);
            $nativeStationIds=[];
            $pos=[];
            foreach((array)$stops as $stop){
                if(!is_array($stop))continue;
                $station=(int)($stop['station_id']??0);
                $nativeStationIds[$station]=true;
                if(get_post_type($station)!=='stations' ||
                    get_post_status($station)!=='publish')continue;
                $order=$stop['sort_num']??null;
                if(!is_numeric($order))continue;
                foreach(self::stationCities($station) as $city)
                    $pos[$city][]=(int)$order;
            }
            $valid=false;
            foreach((array)($pos[$route['from']]??[]) as $from)
                foreach((array)($pos[$route['to']]??[]) as $to)
                    if($from<$to)$valid=true;
            if(!$valid)continue;
            // A route candidate is NOT a booked train. Extract a unique segment
            // from the original native stop order, including intermediate boarding.
            // The source itinerary can board 87 in Luxor although its origin is Aswan.
            $origins=[];$destinations=[];
            foreach((array)$stops as $stop){
                if(!is_array($stop))continue;
                $station=(int)($stop['station_id']??0);
                $order=$stop['sort_num']??null;
                $time=(string)($stop['time']??'');
                if($station<=0 || !is_numeric($order) || (int)$order<=0 ||
                   !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time) ||
                   get_post_type($station)!=='stations' ||
                   get_post_status($station)!=='publish')continue;
                $item=['station_id'=>$station,'sort_num'=>(int)$order,'time'=>$time];
                $cities=self::stationCities($station);
                if(in_array($route['from'],$cities,true))$origins[]=$item;
                if(in_array($route['to'],$cities,true))$destinations[]=$item;
            }
            $segments=[];
            foreach($origins as $from)foreach($destinations as $to)
                if($from['sort_num']<$to['sort_num'])
                    $segments[]=[
                        'boarding_station_id'=>$from['station_id'],
                        'arrival_station_id'=>$to['station_id'],
                        'boarding_time'=>$from['time'],
                        'arrival_time'=>$to['time'],
                        'boarding_stop_order'=>$from['sort_num'],
                        'arrival_stop_order'=>$to['sort_num'],
                        'source'=>'native_train_stops_and_original_itinerary',
                        'commercially_assigned'=>false,
                        'supplier_timetable_confirmed'=>false
                    ];
            $segment=count($segments)===1?$segments[0]:null;
            $rates=get_posts(['post_type'=>'transport-rates','post_status'=>'publish',
                'fields'=>'ids','posts_per_page'=>-1,'no_found_rows'=>true,'meta_key'=>'source_post_id',
                'meta_value'=>(string)$id,'suppress_filters'=>true]);
            $number=(string)get_post_meta($id,'trans_train_number',true);
            // Publicly published late-2026 train 86/87 reference lists
            // Bashtil/Upper Egypt, not the old Ramses terminal. This is
            // an editorial warning, NEVER an operator-approved timetable.
            $staleTerminal=in_array($number,['86','87'],true) &&
                ($ramses>0 && isset($nativeStationIds[$ramses])) &&
                ($bashtil===0 || !isset($nativeStationIds[$bashtil]));
            $out['train_candidates'][]=[
                'id'=>$id,'title'=>wp_strip_all_tags(html_entity_decode(get_the_title($id),ENT_QUOTES,'UTF-8')),
                'number'=>$number,
                // Original transport CPT identifies a potential operator;
                // it is NOT a signed supplier relationship or valid ticket.
                'declared_train_operator'=>trim((string)get_post_meta($id,'trans_train_operator',true)),
                'tour_rate_generation_enabled'=>in_array((string)
                    get_post_meta($id,'trans_use_in_tour_rate_generation',true),
                    ['1','true','yes','on'],true),
                'service_nights'=>1,
                'cabin_classes_for_qualification'=>['Standard','Elite'],
                'cost_basis_options'=>['per_person_trip','per_cabin_trip'],
                'source_meal_claim'=>'original_tour_itinerary_dinner_and_breakfast',
                'supplier_contract_approved'=>false,
                'cabin_occupancy_verified'=>false,
                'child_and_infant_cabin_policy_verified'=>false,
                'meal_inclusions_contract_verified'=>false,
                'date_specific_train_inventory_verified'=>false,
                'native_route_order_verified'=>true,
                'proposed_travel_segment'=>$segment,
                'proposed_segment_ambiguous'=>count($segments)!==1,
                'native_terminal_needs_schedule_revalidation'=>$staleTerminal,
                'native_terminal_source_station_id'=>($ramses>0 && isset($nativeStationIds[$ramses]))?$ramses:0,
                'public_timetable_terminal_station_id'=>$bashtil,
                'native_bashtil_station_in_route'=>$bashtil>0 && isset($nativeStationIds[$bashtil]),
                'public_timetable_reference'=>'https://egypttrains.com/trains/'.$number.'?lang=en',
                'official_operator_booking_url'=>'https://abelatrains.com/',
                'reference_reviewed_on'=>'2026-11-21',
                'operator_timetable_confirmed'=>false,
                'published_transport_rate_count'=>count($rates),
                'cabin_supplier_contract_verified'=>false,
                'edit_url'=>self::edit($id)
            ];
        }
        $valid=array_values(array_filter($out['train_candidates'],
            static fn($t)=>is_array($t['proposed_travel_segment']??null)
                && !$t['proposed_segment_ambiguous']
                && !$t['native_terminal_needs_schedule_revalidation']));
        $out['operational_route_proposal']=count($valid)===1?[
            'contract'=>'mad4b.sleeper-route-editorial-proposal.v1',
            'tour_id'=>$tour,
            'stage_key'=>(string)($stage['stage_key']??''),
            'day_number'=>(int)($stage['source_day_start']??0),
            'day_offset'=>max(0,(int)($stage['day_offset']??0)),
            'train_id'=>(int)$valid[0]['id'],
            'train_number'=>(string)$valid[0]['number'],
            'declared_operator'=>(string)$valid[0]['declared_train_operator'],
            'route_from'=>$route['from'],'route_to'=>$route['to'],
            'segment'=>$valid[0]['proposed_travel_segment'],
            'suggested_cabin_classes'=>['Standard','Elite'],
            'fare_basis_options'=>['per_person_trip','per_cabin_trip'],
            'missing_evidence'=>[
                'operator_confirmed_current_date_timetable',
                'supplier_agreement_or_actual_ticket_quote',
                'cabin_class_and_number_of_passengers',
                'adults_children_infants_cabin_rules',
                'ticket_cost_currency_meals_and_cancellation_terms',
                'date_specific_cabin_availability_reference',
                'signed_supplier_cost_approval'
            ],
            'company_rate_generator_opted_in'=>(bool)$valid[0]['tour_rate_generation_enabled'],
            // Native Company Source Priority policy ranks direct vs Rate;
            // never equate a marketing price to a supplier approval.
            'direct_or_rate_price_source_review'=>
                class_exists('MAD4B_Transport_Start_Price_Roles_V1',false)
                    ?MAD4B_Transport_Start_Price_Roles_V1::inspect((int)$valid[0]['id'])
                    :['contract'=>'transport_source_role_module_not_loaded',
                       'tour_rate_generation_authorized'=>false],
            'source_role'=>'staff_quote_request_only',
            'commercially_selected'=>false,
            'rate_generation_authorized'=>false,
            'checkout_authorized'=>false,
        ]:null;
        return $out;
    }
    /**
     * The one source-owned lookup used by rate admission and readiness alerts.
     * A travel-leg candidate is NOT a commercial Rate or booking assignment.
     * Never infer a selected train from itinerary text alone.
     */
    public static function stageTrainSegment(int $tour,array $binding):?array {
        $train=(int)($binding['selected_train_id']??0);
        $key=(string)($binding['stage_key']??'');
        if($train<=0 || $key==='' ||
            ($binding['lodging_kind']??'')!=='sleeper_train')return null;
        $plan=get_post_meta($tour,'_mad4b_package_accommodation_source_plan_v1',true);
        $results=[];
        foreach((array)($plan['stages']??[]) as $stage){
            if(!is_array($stage)||($stage['stage_key']??'')!==$key ||
                ($stage['lodging_kind']??'')!=='sleeper_train')continue;
            $source=self::inspect($tour,$stage,0);
            foreach((array)($source['train_candidates']??[]) as $candidate)
                if((int)($candidate['id']??0)===$train &&
                   is_array($candidate['proposed_travel_segment']??null))
                    $results[]=$candidate['proposed_travel_segment'];
        }
        return count($results)===1?$results[0]:null;
    }
    public static function inspect(int $tour,array $stage,int $tier):array {
        $kind=sanitize_key((string)($stage['lodging_kind']??''));
        if(in_array($kind,['hotel','resort'],true))return self::hotel($tour,$stage,$tier);
        if($kind==='sleeper_train')return self::train($tour,$stage);
        if($kind==='cruise'){
            $source=class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false)
                ?MAD4B_Package_Stage_Rate_Guard_V1::canonicalTour($tour):$tour;
            $binding=get_post_meta($source,
                '_mad4b_package_stay_verified_room_program_links_v1',true);
            $program=null;
            foreach((array)($binding['bindings']??[]) as $row)
                if(($row['stage_key']??'')===($stage['stage_key']??''))
                    $program=$row['cruise_program']??null;
            $programId=(int)($program['program_term_id_en']??0);
            $term=$programId?get_term($programId,'programs'):null;
            return ['type'=>'cruise_native_program_source',
                'status'=>'program_only_not_ship_sailing_priced',
                'program_id'=>$programId,
                'program_title'=>$term instanceof WP_Term?(string)$term->name:'',
                'route_from'=>$program['route_from']??null,
                'route_to'=>$program['route_to']??null,
                'program_days'=>(int)($program['native_program_day_count']??0),
                'vessel_id'=>(int)($program['vessel_id']??0),
                'cabin_unit_id'=>(int)($program['cabin_unit_id']??0),
                'source_verified_direction_only'=>!empty($program['source_first_and_last_days_direction_checked']),
                'sailing_confirmed'=>!empty($program['explicit_supplier_sailing_confirmed']),
                'supplier_cost_total'=>null,'writes'=>false];
        }
        return ['type'=>'unhandled_nonhotel_source','status'=>'needs_specialized_provider',
                'writes'=>false,'supplier_cost_total'=>null];
    }
}
}
