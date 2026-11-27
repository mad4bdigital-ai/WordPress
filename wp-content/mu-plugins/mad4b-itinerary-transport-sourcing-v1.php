<?php
/**
 * Plugin Name: MAD4B Itinerary → Transportation Draft Bridge
 * Description: Adds non-commercial transport assignments to the native JetEngine itinerary and previews governed candidates within the existing Tour Rate.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Itinerary_Transport_Bridge_V1', false)) {
final class MAD4B_Itinerary_Transport_Bridge_V1 {
    const NEED='mad4b_transport_need_v1';
    const MODE='mad4b_transport_mode_v1';
    const KIND='mad4b_transport_service_v1';
    const FROM='mad4b_transport_from_term_v1';
    const TO='mad4b_transport_to_term_v1';
    const VEHICLE='mad4b_transport_vehicle_v1';
    const SOURCES='mad4b_transport_sources_v1';
    const NOTE='mad4b_transport_notes_v1';
    const KEYS=[self::NEED,self::MODE,self::KIND,self::FROM,self::TO,self::VEHICLE,self::SOURCES,self::NOTE];

    private static function words(): array {
        $lang=substr((string)(function_exists('get_user_locale')?get_user_locale():'en'),0,2);
        $v=[
          'en'=>['need'=>'Transportation needed?','mode'=>'Transport mode','kind'=>'Service type','from'=>'From destination','to'=>'To destination','vehicle'=>'Preferred road vehicle','sources'=>'Suggested Transportation services','note'=>'Route / multiple-leg notes','review'=>'Needs review','none'=>'No transport','required'=>'Required','optional'=>'Optional','auto'=>'Suggest automatically','road'=>'Road vehicle','train'=>'Train','flight'=>'Flight','boat'=>'Boat / cruise','mixed'=>'Multiple legs or modes','any'=>'Any service','transfer'=>'Point-to-point transfer','sightseeing'=>'Sightseeing vehicle','facility'=>'Airport / station / hotel','extra'=>'Additional service','choose'=>'Select destination','summary'=>'Itinerary → Transportation suggestions'],
          'ar'=>['need'=>'هل يحتاج اليوم إلى انتقال؟','mode'=>'وسيلة الانتقال','kind'=>'نوع خدمة النقل','from'=>'من وجهة','to'=>'إلى وجهة','vehicle'=>'نوع السيارة المفضل','sources'=>'خدمات النقل المقترحة','note'=>'ملاحظات المسار أو تعدد الانتقالات','review'=>'بحاجة إلى مراجعة','none'=>'لا يحتاج نقل','required'=>'نقل أساسي','optional'=>'نقل اختياري','auto'=>'ترشيح تلقائي','road'=>'سيارة / طريق بري','train'=>'قطار','flight'=>'طيران','boat'=>'قارب / كروز','mixed'=>'عدة انتقالات أو وسائل','any'=>'أي خدمة','transfer'=>'انتقال بين نقطتين','sightseeing'=>'سيارة زيارات','facility'=>'مطار / محطة / فندق','extra'=>'خدمة إضافية','choose'=>'اختر الوجهة','summary'=>'اقتراحات النقل من برنامج الرحلة'],
          'es'=>['need'=>'¿Se necesita transporte?','mode'=>'Medio de transporte','kind'=>'Tipo de servicio','from'=>'Origen','to'=>'Destino','vehicle'=>'Vehículo preferido','sources'=>'Servicios de transporte sugeridos','note'=>'Notas de ruta o varios trayectos','review'=>'Pendiente de revisión','none'=>'Sin transporte','required'=>'Obligatorio','optional'=>'Opcional','auto'=>'Sugerir automáticamente','road'=>'Vehículo por carretera','train'=>'Tren','flight'=>'Vuelo','boat'=>'Barco / crucero','mixed'=>'Varios trayectos','any'=>'Cualquier servicio','transfer'=>'Traslado','sightseeing'=>'Visitas','facility'=>'Aeropuerto / estación / hotel','extra'=>'Servicio adicional','choose'=>'Seleccionar destino','summary'=>'Sugerencias de transporte del itinerario'],
          'fr'=>['need'=>'Transport nécessaire ?','mode'=>'Mode de transport','kind'=>'Type de service','from'=>'Départ','to'=>'Destination','vehicle'=>'Véhicule préféré','sources'=>'Services de transport suggérés','note'=>'Notes de trajet / étapes multiples','review'=>'À vérifier','none'=>'Aucun transport','required'=>'Obligatoire','optional'=>'Optionnel','auto'=>'Suggestion automatique','road'=>'Véhicule routier','train'=>'Train','flight'=>'Vol','boat'=>'Bateau / croisière','mixed'=>'Plusieurs étapes','any'=>'Tout service','transfer'=>'Transfert','sightseeing'=>'Visites','facility'=>'Aéroport / gare / hôtel','extra'=>'Service supplémentaire','choose'=>'Choisir la destination','summary'=>"Suggestions de transport de l'itinéraire"],
          'de'=>['need'=>'Transport erforderlich?','mode'=>'Verkehrsmittel','kind'=>'Serviceart','from'=>'Abfahrt','to'=>'Ziel','vehicle'=>'Bevorzugtes Fahrzeug','sources'=>'Vorgeschlagene Transportdienste','note'=>'Routen- / Etappenhinweise','review'=>'Prüfung ausstehend','none'=>'Kein Transport','required'=>'Erforderlich','optional'=>'Optional','auto'=>'Automatisch vorschlagen','road'=>'Straßenfahrzeug','train'=>'Zug','flight'=>'Flug','boat'=>'Boot / Kreuzfahrt','mixed'=>'Mehrere Etappen','any'=>'Beliebiger Service','transfer'=>'Transfer','sightseeing'=>'Besichtigungsfahrt','facility'=>'Flughafen / Bahnhof / Hotel','extra'=>'Zusatzleistung','choose'=>'Ziel wählen','summary'=>'Transportvorschläge aus dem Reiseverlauf'],
          'it'=>['need'=>'Serve un trasferimento?','mode'=>'Mezzo di trasporto','kind'=>'Tipo di servizio','from'=>'Partenza','to'=>'Destinazione','vehicle'=>'Veicolo preferito','sources'=>'Trasporti suggeriti','note'=>'Note percorso / più tratte','review'=>'Da verificare','none'=>'Nessun trasporto','required'=>'Obbligatorio','optional'=>'Facoltativo','auto'=>'Suggerisci automaticamente','road'=>'Veicolo stradale','train'=>'Treno','flight'=>'Volo','boat'=>'Barca / crociera','mixed'=>'Più tratte','any'=>'Qualsiasi servizio','transfer'=>'Trasferimento','sightseeing'=>'Visite','facility'=>'Aeroporto / stazione / hotel','extra'=>'Servizio aggiuntivo','choose'=>'Scegli destinazione','summary'=>'Suggerimenti di trasporto dall’itinerario'],
        ];
        return $v[$lang]??$v['en'];
    }
    private static function choices(array $pairs): array {
        $out=[];foreach ($pairs as $k=>$v)$out[]=['key'=>(string)$k,'value'=>$v];
        return $out;
    }
    private static function destinations(): array {
        static $cache=null;
        if ($cache!==null)return $cache;
        $w=self::words();
        $cache=[['key'=>'0','value'=>'— '.$w['choose'].' —']];
        if (!taxonomy_exists('destinations'))return $cache;
        $terms=get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'number'=>0,'orderby'=>'name','order'=>'ASC']);
        if (is_wp_error($terms))return $cache;
        foreach ($terms as $t) {
            if (!($t instanceof WP_Term))continue;
            $cache[]=['key'=>(string)$t->term_id,'value'=>$t->name];
        }
        return $cache;
    }
    public static function fields($fields,$manager=null) {
        if (!is_array($fields))return $fields;
        foreach ($fields as &$outer) {
            if (!is_array($outer)||($outer['type']??'')!=='repeater'||
                !in_array($outer['name']??'',['itinerary_item','program_itinerary'],true)||
                !is_array($outer['repeater-fields']??null))continue;
            $nested=array_column($outer['repeater-fields'],'name');
            if (!in_array('title',$nested,true)||!in_array('description',$nested,true))continue;
            if (in_array(self::NEED,$nested,true))continue;
            $w=self::words();$id=($outer['name']==='itinerary_item'?907640:907660);
            $select=static function($name,$title,$value,$options,$width,$description='')use(&$id):array{
                return ['name'=>$name,'title'=>$title,'type'=>'select','object_type'=>'field',
                    'options_source'=>'manual','options'=>$options,'default_val'=>$value,
                    'width'=>$width,'id'=>++$id,'description'=>$description,'isNested'=>true,'is_searchable'=>true];
            };
            $outer['repeater-fields'][]=$select(self::NEED,$w['need'],'review',self::choices([
                'review'=>$w['review'],'none'=>$w['none'],'required'=>$w['required'],
                'optional'=>$w['optional']]),'25%',
                'Editorial demand only; not a quote, booking or approved cost.');
            $outer['repeater-fields'][]=$select(self::MODE,$w['mode'],'auto',self::choices([
                'auto'=>$w['auto'],'road'=>$w['road'],'train'=>$w['train'],
                'flight'=>$w['flight'],'boat'=>$w['boat'],'mixed'=>$w['mixed']]),'25%');
            $outer['repeater-fields'][]=$select(self::KIND,$w['kind'],'any',self::choices([
                'any'=>$w['any'],'transfer'=>$w['transfer'],'sightseeing'=>$w['sightseeing'],
                'facility'=>$w['facility'],'extra'=>$w['extra']]),'25%');
            $outer['repeater-fields'][]=$select(self::VEHICLE,$w['vehicle'],'auto',self::choices([
                'auto'=>$w['auto'],'limousine'=>'Limousine','luxury_7_seats'=>'Luxury 7 seats',
                'h1'=>'H1','hiace'=>'Hiace','coaster'=>'Coaster','bus'=>'Bus']), '25%',
                'Planning preference, not a confirmed fleet assignment.');
            $outer['repeater-fields'][]=$select(self::FROM,$w['from'],'0',self::destinations(),'50%');
            $outer['repeater-fields'][]=$select(self::TO,$w['to'],'0',self::destinations(),'50%');
            $outer['repeater-fields'][]=[
                'name'=>self::SOURCES,'title'=>$w['sources'],'type'=>'posts',
                'object_type'=>'field','search_post_type'=>['transportations'],
                'options_source'=>'manual','is_multiple'=>true,'width'=>'100%',
                'id'=>++$id,'isNested'=>true,
                'description'=>'Optional draft source choices; the Tour Rate approves exact legs, vehicle, pricing and availability.'
            ];
            $outer['repeater-fields'][]=[
                'name'=>self::NOTE,'title'=>$w['note'],'type'=>'textarea',
                'object_type'=>'field','width'=>'100%','id'=>++$id,'isNested'=>true,
                'description'=>'For multiple transfers in one day, create separate AND stages in the native Tour Rate.'
            ];
        }
        unset($outer);
        return $fields;
    }
    private static function ids($raw):array {
        if (is_string($raw)) {
            $decoded=json_decode($raw,true);
            $raw=is_array($decoded)?$decoded:preg_split('/[,|]/',$raw);
        }
        if (!is_array($raw))$raw=[$raw];
        $out=[];
        foreach ($raw as $v)if (is_scalar($v)&&ctype_digit((string)$v)&&(int)$v>0&&
            get_post_type((int)$v)==='transportations')$out[(int)$v]=(int)$v;
        return array_values($out);
    }
    public static function inspect(int $rate):array {
        $base=['contract'=>'mad4b.itinerary-transport-advisor.v1','rate_id'=>$rate,
            'read_only'=>true,'transport_rate_changed'=>false,'checkout_authorized'=>false,'days'=>[]];
        if (get_post_type($rate)!=='tour-rates')return $base+['status'=>'not_tour_rate'];
        $tour=(int)get_post_meta($rate,'related_tour_id',true);
        if (!$tour||!class_exists('MAD4B_Package_Components_Editor_Context_V1',false)||
            !MAD4B_Package_Components_Editor_Context_V1::isPackage($tour))
            return $base+['status'=>'not_package'];
        $canonical=MAD4B_Package_Components_Editor_Context_V1::canonical($tour);
        $source=class_exists('MAD4B_Guide_Service_Composition_V1',false)
            ?MAD4B_Guide_Service_Composition_V1::source($canonical):new WP_Error('itinerary_source_missing');
        if (is_wp_error($source))return $base+[
            'status'=>$source->get_error_code(),'canonical_tour_id'=>$canonical,'tour_id'=>$tour];
        $rows=($source['source_kind']==='term')
            ?get_term_meta((int)$source['source_id'],'program_itinerary',true)
            :get_post_meta((int)$source['source_id'],'itinerary_item',true);
        if (!is_array($rows))return $base+['status'=>'itinerary_not_array'];
        $rateRows=get_post_meta($rate,'_mad4b_transport_stages_v1',true);
        if (!is_array($rateRows))$rateRows=[];
        $days=[];$count=0;
        foreach ($rows as $key=>$r) {
            if (!is_array($r)||(!isset($source['days'][$key]) &&
                !in_array($source['day_unit_basis']??'', ['explicit_one_day_aggregated_stages','explicit_single_day_duration_taxonomy'],true)))continue;
            if (++$count>60)break;
            $need=(string)($r[self::NEED]??'review');
            if (!in_array($need,['review','none','required','optional'],true))$need='review';
            $mode=(string)($r[self::MODE]??'auto');
            if (!in_array($mode,['auto','road','train','flight','boat','mixed'],true))$mode='auto';
            $kind=(string)($r[self::KIND]??'any');
            if (!in_array($kind,['any','transfer','sightseeing','facility','extra'],true))$kind='any';
            $vehicle=(string)($r[self::VEHICLE]??'auto');
            if (!in_array($vehicle,['auto','limousine','luxury_7_seats','h1','hiace','coaster','bus'],true))
                $vehicle='auto';
            $from=absint($r[self::FROM]??0);$to=absint($r[self::TO]??0);
            if ($from&&!term_exists($from,'destinations'))$from=0;
            if ($to&&!term_exists($to,'destinations'))$to=0;
            $selected=self::ids($r[self::SOURCES]??[]);
            $selectedKeys=[];
            foreach($selected as $sourceId){
                $sourceKey=(string)get_post_meta($sourceId,'_mad4b_transfer_pdf_2026_source_key',true);
                if($sourceKey!=='')$selectedKeys[$sourceKey]=true;
            }
            $day=(int)($r['number']??($count));
            if ($day<1||$day>366)$day=$count;
            $title=trim(wp_strip_all_tags((string)($r['title']??'')));
            $title=$title!==''?mb_substr($title,0,160):('Itinerary row '.$count);
            $matched=[];
            foreach ($rateRows as $s) {
                if (!is_array($s)||!isset($s['day_offset'])||(int)$s['day_offset']!==($day-1))continue;
                $linked=self::ids($s['transport_ids']??[]);
                $linkedKeys=[];
                foreach($linked as $sourceId){
                    $sourceKey=(string)get_post_meta($sourceId,'_mad4b_transfer_pdf_2026_source_key',true);
                    if($sourceKey!=='')$linkedKeys[$sourceKey]=true;
                }
                if ($selected && (array_intersect($selected,$linked)||
                    array_intersect_key($selectedKeys,$linkedKeys)))$matched[]=(string)($s['key']??'');
            }
            $item=['key'=>(string)$key,'day'=>$day,'title'=>$title,'need'=>$need,
                'mode'=>$mode,'kind'=>$kind,'vehicle'=>$vehicle,'from_term_id'=>$from,
                'to_term_id'=>$to,'selected_transport_ids'=>$selected,
                'native_rate_stage_keys'=>$matched,'candidate_count'=>0,
                'candidate_names'=>[],'reference_cost_egp'=>null,'status'=>'review',
                'notes'=>mb_substr(sanitize_textarea_field((string)($r[self::NOTE]??'')),0,500)];
            if ($need==='none')$item['status']='no_transport';
            elseif ($need==='review')$item['status']='transport_need_unreviewed';
            elseif ($mode==='mixed')$item['status']='multiple_legs_require_rate_stages';
            elseif (!in_array($mode,['auto','road'],true))$item['status']='non_road_transport_requires_native_review';
            elseif (!$from||!$to)$item['status']='route_destinations_missing';
            elseif (!class_exists('MAD4B_Transport_Package_Workflow_V1',false)||
                !MAD4B_Transport_Package_Workflow_V1::permitted())
                $item['status']='candidate_provider_unavailable';
            else {
                $langDetails=apply_filters('wpml_post_language_details',null,$rate);
                $lang=is_array($langDetails)?(string)($langDetails['language_code']??'en'):'en';
                $lang=in_array($lang,['en','ar','fr','de','it','es'],true)?$lang:'en';
                $stage=['key'=>'itinerary-'.$count,'label'=>$title,'day_offset'=>$day-1,
                    'origin_term_id'=>$from,'destination_term_id'=>$to,'return_to_origin'=>false,
                    'required'=>$need==='required','join'=>'OR','service_kind'=>$kind,
                    'price_policy'=>'inquiry','transport_ids'=>$selected];
                $result=MAD4B_Transport_Package_Workflow_V1::candidates($stage,$lang);
                if (is_wp_error($result))$item['status']=$result->get_error_code();
                else {
                    $candidates=$result['draft_eligible']??[];
                    if($selected){
                        $candidates=array_values(array_filter($candidates,static function($candidate)use($selected,$selectedKeys){
                            return in_array((int)($candidate['post_id']??0),$selected,true)||
                                isset($selectedKeys[(string)($candidate['source_key']??'')]);
                        }));
                    }
                    $item['candidate_count']=count($candidates);
                    foreach(array_slice($candidates,0,3) as $candidate){
                        $item['candidate_names'][]=sanitize_text_field((string)($candidate['title']??''));
                        if ($vehicle!=='auto'&&$item['reference_cost_egp']===null&&
                            isset($candidate['available_vehicle_pdf_costs_egp'][$vehicle]))
                            $item['reference_cost_egp']=$candidate['available_vehicle_pdf_costs_egp'][$vehicle];
                    }
                    $item['status']=$candidates?'draft_candidates_need_cost_review':
                        ($selected?'selected_transport_not_route_eligible':'no_verified_route_candidate');
                }
            }
            $days[]=$item;
        }
        return array_merge($base,['status'=>'ok','tour_id'=>$tour,'canonical_tour_id'=>$canonical,
            'source_kind'=>$source['source_kind'],'source_id'=>$source['source_id'],
            'source_hash'=>$source['source_hash'],'native_rate_stage_count'=>count($rateRows),
            'days'=>$days]);
    }
    public static function addBox():void {
        global $post;
        if (!($post instanceof WP_Post)||!current_user_can('edit_post',$post->ID))return;
        $v=self::inspect((int)$post->ID);
        if (($v['status']??'')!=='ok')return;
        add_meta_box('mad4b-itinerary-transport-bridge-v1',self::words()['summary'],
            [__CLASS__,'render'],'tour-rates','normal','default');
    }
    public static function render(WP_Post $post):void {
        if (!current_user_can('edit_post',$post->ID))return;
        $v=self::inspect((int)$post->ID);
        if (($v['status']??'')!=='ok')return;
        $tour=(int)$v['canonical_tour_id'];
        echo '<p>Transport demand comes from the <strong>original itinerary rows</strong>. Road route candidates reuse the existing native Transportation advisor and vehicle cost profiles. Train, air, boat and multiple-leg days require separate native stages. This panel does not save prices, confirm availability or activate checkout.</p>';
        echo '<p><a href="'.esc_url(get_edit_post_link($tour,'raw')).'">Edit original itinerary transport fields</a> · Assign approved services and costs in the existing <strong>Transportation</strong> tab below.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Day</th><th>Demand / mode</th><th>Route</th><th>Rate recommendation</th></tr></thead><tbody>';
        foreach ($v['days'] as $d) {
            $from=$d['from_term_id']?get_term($d['from_term_id'],'destinations'):null;
            $to=$d['to_term_id']?get_term($d['to_term_id'],'destinations'):null;
            $route=($from instanceof WP_Term?$from->name:'?').' → '.($to instanceof WP_Term?$to->name:'?');
            $status=str_replace('_',' ',(string)$d['status']);
            $details=$status;
            if ($d['candidate_count'])$details.=' ('.$d['candidate_count'].')';
            if ($d['candidate_names'])$details.=' · '.implode(' / ',$d['candidate_names']);
            if ($d['reference_cost_egp']!==null)$details.=' · EGP '.number_format((float)$d['reference_cost_egp'],2).' reference only';
            if ($d['native_rate_stage_keys'])$details.=' · matched Rate stage(s): '.implode(',',$d['native_rate_stage_keys']);
            if ($d['notes']!=='')$details.=' · Note: '.$d['notes'];
            echo '<tr><td>'.esc_html((string)$d['day'].' · '.$d['title']).'</td><td>'.
                esc_html($d['need'].' / '.$d['mode'].' / '.$d['vehicle']).'</td><td>'.
                esc_html($route).'</td><td>'.esc_html($details).'</td></tr>';
        }
        echo '</tbody></table><p class="description">Planning suggestions are not Cost Receipts. Approved operational cost, vehicle capacity, travel date, currency and availability remain governed by native Transportation / Tour Rate verification.</p>';
    }
    public static function boot():void {
        add_filter('jet-engine/meta-boxes/raw-fields',[__CLASS__,'fields'],47,2);
        add_action('add_meta_boxes_tour-rates',[__CLASS__,'addBox'],88);
    }
}
MAD4B_Itinerary_Transport_Bridge_V1::boot();
}

