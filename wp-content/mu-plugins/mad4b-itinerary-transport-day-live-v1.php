<?php
/**
 * Plugin Name: MAD4B Itinerary Transportation — Day-Scoped Live Suggestions
 * Description: Purely editorial instant From/To direction-aware suggestions inside JetEngine itinerary repeater. Does not mutate prices, rates, content, or availability.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Itinerary_Transport_Day_Live_V1', false)) {
final class MAD4B_Itinerary_Transport_Day_Live_V1 {
    public const CONTRACT='mad4b.itinerary-transport-direction-live.v1';
    private const JS='mad4b-itinerary-transport-day-live-v1.js';
    private static function lang():string {
        $raw=function_exists('get_user_locale')?get_user_locale():get_locale();
        $l=substr((string)$raw,0,2);
        return in_array($l,['en','ar','es','fr','de','it'],true)?$l:'en';
    }
    private static function words():array {
        $dict=[
            'en'=>['cityPair'=>'City-pair match · confirm pickup','partial'=>'Choose both endpoints','review'=>'Needs route review','old'=>'Saved option — review route','both'=>'From / To directional query','one'=>'Partial route','empty'=>'Choose From and To','matches'=>'matching services','retained'=>'saved choices retained for review'],
            'ar'=>['cityPair'=>'مسار المدن مطابق · راجع نقاط الالتقاء','partial'=>'حدّد نقطتي الانتقال','review'=>'المسار يحتاج مراجعة','old'=>'اختيار محفوظ — راجع المسار','both'=>'ترشيح حسب اتجاه الانتقال','one'=>'المسار غير مكتمل','empty'=>'اختر من وإلى','matches'=>'خدمات مطابقة','retained'=>'اختيارات محفوظة للمراجعة'],
            'es'=>['cityPair'=>'Ciudades coinciden · verificar recogida','partial'=>'Seleccione ambos destinos','review'=>'Revisar ruta','old'=>'Selección guardada — revisar','both'=>'Ruta por origen y destino','one'=>'Ruta parcial','empty'=>'Elija origen y destino','matches'=>'servicios coincidentes','retained'=>'selecciones guardadas para revisar'],
            'fr'=>['cityPair'=>'Villes conformes · vérifier le départ','partial'=>'Choisir les deux destinations','review'=>'Trajet à vérifier','old'=>'Sélection enregistrée — vérifier','both'=>'Filtre de direction','one'=>'Trajet partiel','empty'=>'Choisir départ et arrivée','matches'=>'services correspondants','retained'=>'choix enregistrés à vérifier'],
            'de'=>['cityPair'=>'Städte stimmen · Abholung prüfen','partial'=>'Beide Ziele wählen','review'=>'Route prüfen','old'=>'Gespeicherte Auswahl — prüfen','both'=>'Richtungsabhängige Auswahl','one'=>'Unvollständige Route','empty'=>'Start und Ziel wählen','matches'=>'passende Dienste','retained'=>'gespeicherte Auswahlen prüfen'],
            'it'=>['cityPair'=>'Città corrispondenti · verificare pickup','partial'=>'Selezionare entrambe le destinazioni','review'=>'Percorso da verificare','old'=>'Selezione salvata — verificare','both'=>'Filtro direzionale','one'=>'Percorso parziale','empty'=>'Scegliere partenza e arrivo','matches'=>'servizi corrispondenti','retained'=>'selezioni salvate da verificare']
        ];
        return $dict[self::lang()];
    }
    private static function editorContext(string $hook):?array {
        if (!is_admin() || !class_exists('MAD4B_Itinerary_Transport_Shared_Query_V1',false))return null;
        if ($hook==='post.php') {
            $post=absint($_GET['post']??0);
            if ($post>0 && get_post_type($post)==='tours-and-activities' && current_user_can('edit_post',$post))
                return MAD4B_Itinerary_Transport_Shared_Query_V1::contextForTour($post);
        }
        if ($hook==='term.php' && sanitize_key((string)($_GET['taxonomy']??''))==='programs') {
            $term=absint($_GET['tag_ID']??0);
            if($term && current_user_can('edit_term',$term))
                return MAD4B_Itinerary_Transport_Shared_Query_V1::contextForProgram($term);
        }
        return null;
    }
    private static function routeMode(int $transport):string {
        $id=absint(get_post_meta($transport,'trans_mode',true));
        if(!$id)return 'other';
        $term=get_term($id,'transportation-types');
        if(!($term instanceof WP_Term))return 'other';
        $canonical=(int)apply_filters('wpml_object_id',$id,'transportation-types',true,'en');
        if($canonical){
            $candidate=get_term($canonical,'transportation-types');
            if($candidate instanceof WP_Term)$term=$candidate;
        }
        $map=['street-transport'=>'road','train'=>'train','air-transport'=>'flight','water-transport'=>'boat'];
        $seen=[];
        for($depth=0;$depth<12;$depth++){
            if(isset($seen[$term->term_id]))return 'other';
            $seen[$term->term_id]=true;
            if(!$term->parent)return $map[$term->slug]??'other';
            $term=get_term((int)$term->parent,'transportation-types');
            if(!($term instanceof WP_Term))return 'other';
        }
        return 'other';
    }
    private static function serviceKind(string $shape,string $kind):string {
        if(in_array($kind,['sightseeing_disposal','full_day_disposal','half_day_disposal'],true))return 'sightseeing';
        if($kind==='overnight_extra'||$shape==='operational_extra')return 'extra';
        if(in_array($shape,['facility_unspecified','facility_to_hotel',
            'airport_to_named_hotel','hotel_unspecified_origin'],true))return 'facility';
        return 'transfer';
    }
    private static function destMap(array $ids):array {
        $map=[];
        foreach($ids as $id) {
            $id=absint($id);
            if(!$id)continue;
            $term=get_term($id,'destinations');
            if(!($term instanceof WP_Term))continue;
            $canonical=(int)apply_filters('wpml_object_id',$id,'destinations',true,'en');
            if($canonical) {
                $english=get_term($canonical,'destinations');
                if($english instanceof WP_Term)$term=$english;
            }
            $slugs=[(string)$term->slug];
            foreach(array_slice(get_ancestors((int)$term->term_id,'destinations','taxonomy'),0,10) as $parent) {
                $p=get_term((int)$parent,'destinations');
                if($p instanceof WP_Term)$slugs[]=(string)$p->slug;
            }
            $map[(string)$id]=['slugs'=>array_values(array_unique($slugs))];
        }
        return $map;
    }
    public static function payload(array $context):array {
        $baseline=['contract'=>self::CONTRACT,'read_only'=>true,'auto_select'=>false,
            'price_changes'=>false,'checkout_authorized'=>false,'services'=>[],'terms'=>[],
            'i18n'=>self::words(),'serviceNames'=>[]];
        if(!class_exists('MAD4B_Itinerary_Transport_Shared_Query_V1',false))
            return $baseline+['status'=>'query_provider_missing'];
        $matched=MAD4B_Itinerary_Transport_Shared_Query_V1::candidates($context);
        $source=(class_exists('MAD4B_Transport_Tour_Rate_Routing_V1',false))
            ?MAD4B_Transport_Tour_Rate_Routing_V1::source():[];
        $routes=is_array($source['route']['entries']??null)?$source['route']['entries']:[];
        $pdf=is_array($source['pdf']??null)?$source['pdf']:[];
        $services=[];$names=[];$selected=[];
        foreach((array)($matched['options']??[]) as $index=>$option) {
            $id=absint($option['key']??0);
            if(!$id||get_post_type($id)!=='transportations')continue;
            $name=mb_substr(sanitize_text_field(get_the_title($id)),0,150);
            $names[(string)$id]=$name;
            // Out-of-scope saved records survive as selected choices, but are never promoted.
            if($index>=(int)($matched['matched']??0)){$selected[]=$id;continue;}
            $key=(string)get_post_meta($id,'_mad4b_transfer_pdf_2026_source_key',true);
            $route=$routes[$key]??[];
            $kind=(string)($pdf[$key]['service_kind']??'');
            $shape=(string)($route['route_shape']??'unverified');
            $slugs=array_values(array_filter(array_map('sanitize_title',(array)($route['dest_slugs']??[]))));
            $services[]=[
                'id'=>$id,'title'=>$name,'sourceKey'=>$key,
                'origin'=>sanitize_title((string)($route['origin_slug']??'')),
                'destinations'=>$slugs,'shape'=>$shape,'transportMode'=>self::routeMode($id),
                'serviceKind'=>$route?self::serviceKind($shape,$kind):'unverified',
                'available'=>get_post_meta($id,'trans_available_status',true)==='1',
                'commercial_ready'=>false
            ];
        }
        $terms=array_merge((array)($context['term_ids']??[]),(array)($matched['connected_terms']??[]));
        // Keep persisted From/To choices resolvable even when missing from current taxonomy.
        foreach((array)($context['term_ids']??[]) as $id)$terms[]=absint($id);
        return array_merge($baseline,[
            'status'=>'ok','services'=>$services,'serviceNames'=>$names,
            'terms'=>self::destMap(array_values(array_unique($terms))),
            'scope_count'=>count($context['term_ids']??[]),
            'matched_service_count'=>count($services),
            'known_selected_out_of_scope'=>$selected,
            'authoritative_route_evidence'=>(bool)$routes,
        ]);
    }
    public static function enqueue(string $hook):void {
        if(!in_array($hook,['post.php','term.php'],true))return;
        $context=self::editorContext($hook);
        if(!$context)return;
        $payload=self::payload($context);
        if(($payload['status']??'')!=='ok'||!is_file(__DIR__.'/'.self::JS))return;
        $handle='mad4b-itinerary-transport-day-live-v1';
        wp_enqueue_script($handle,set_url_scheme(content_url('mu-plugins/'.self::JS),'https'),
            ['jquery','cx-interface-builder'],(string)filemtime(__DIR__.'/'.self::JS),true);
        wp_add_inline_script($handle,'window.MAD4BTransportDayLiveV1='.
            wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
        wp_register_style($handle,false,[], '1.0.0');
        wp_enqueue_style($handle);
        wp_add_inline_style($handle,'
           .mad4b-transport-day-live-status{font-size:12px;line-height:1.5;
               margin:8px 0 4px;border-inline-start:3px solid #2271b1;padding:5px 9px;
               color:#405267;background:#f3f7fc;max-width:100%}
           .mad4b-transport-day-live-empty{border-inline-start-color:#b98023;
               color:#765223;background:#fff9ee}');
    }
    public static function boot():void {
        add_action('admin_enqueue_scripts',[__CLASS__,'enqueue'],55);
    }
}
MAD4B_Itinerary_Transport_Day_Live_V1::boot();
}

