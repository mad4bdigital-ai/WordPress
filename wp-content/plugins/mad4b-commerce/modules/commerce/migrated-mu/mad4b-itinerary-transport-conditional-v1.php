<?php
/**
 * Plugin Name: MAD4B Itinerary Transport — Conditional Editorial Fields
 * Description: Keeps the day-level transport status visible and reveals route/mode/vehicle fields only for required or optional transport. Hides legacy direct post selection without deleting prior values.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Itinerary_Transport_Conditional_V1', false)) {
final class MAD4B_Itinerary_Transport_Conditional_V1 {
    public const CONTRACT='mad4b.itinerary-transport-status-ui.v1';
    public const NEED='mad4b_transport_need_v1';
    public const SHOW=['required','optional'];
    public const MODES=['auto','road','mixed'];
    public static function condition(string $field,array $values):array {
        return ['field'=>$field,'operator'=>'in','values'=>array_values($values),
            'id'=>917651];
    }
    public static function set(array &$field,array $conditions):void {
        $field['conditional_logic']=true;
        $field['conditional_relation']='AND';
        $field['conditions']=$conditions;
        $field['is_required']=false;
    }
    private static function label(array $translations):string {
        $locale=substr((string)(function_exists('get_user_locale')?get_user_locale():get_locale()),0,2);
        return (string)($translations[$locale]??$translations['en']);
    }
    public static function apply($fields,$manager=null) {
        if(!is_array($fields))return $fields;
        foreach($fields as &$outer) {
            if(!is_array($outer)||
               !in_array(($outer['name']??''),['itinerary_item','program_itinerary'],true)||
               !is_array($outer['repeater-fields']??null))continue;
            $names=array_column($outer['repeater-fields'],'name');
            if(!in_array(self::NEED,$names,true)||!in_array('mad4b_transport_from_term_v1',$names,true))continue;
            $base=[self::condition(self::NEED,self::SHOW)];
            foreach($outer['repeater-fields'] as &$field) {
                if(!is_array($field))continue;
                $name=(string)($field['name']??'');
                if($name===self::NEED) {
                    // Status is always visible and is the ONLY editorial switch.
                    unset($field['conditional_logic'],$field['conditions'],$field['conditional_relation']);
                    $field['title']=self::label([
                        'en'=>'Transport required for this day?',
                        'ar'=>'هل يوجد انتقال مطلوب لهذا اليوم؟',
                        'es'=>'¿Se necesita transporte este día?',
                        'fr'=>'Transport nécessaire ce jour ?',
                        'de'=>'Transport an diesem Tag erforderlich?',
                        'it'=>'Trasporto necessario per questo giorno?'
                    ]);
                    $field['description']=self::label([
                        'en'=>'Choose Required or Optional to reveal transport details. Review and No transport keep the editor compact.',
                        'ar'=>'اختر «مطلوب» أو «اختياري» لإظهار التفاصيل. «بحاجة إلى مراجعة» و«لا يحتاج نقل» يخفيانها.',
                        'es'=>'Elige Obligatorio u Opcional para mostrar los detalles.',
                        'fr'=>'Choisissez Obligatoire ou Facultatif pour afficher les détails.',
                        'de'=>'Erforderlich oder Optional auswählen, um Details anzuzeigen.',
                        'it'=>'Scegli Obbligatorio o Facoltativo per mostrare i dettagli.'
                    ]);
                } elseif(in_array($name,[
                    'mad4b_transport_from_term_v1','mad4b_transport_to_term_v1',
                    'mad4b_transport_mode_v1','mad4b_transport_service_v1',
                    'mad4b_transport_notes_v1','mad4b_transport_scope_v2',
                    'mad4b_transport_subtype_v2'],true)) {
                    self::set($field,$base);
                } elseif($name==='mad4b_transport_vehicle_v1') {
                    self::set($field,array_merge($base,[
                        self::condition('mad4b_transport_mode_v1',self::MODES)
                    ]));
                } elseif($name==='mad4b_transport_sources_v1') {
                    // Legacy direct Transportation assignments must not be a routine field.
                    // JetEngine still receives the field so persisted values survive round-trips.
                    self::set($field,[
                        ['field'=>self::NEED,'operator'=>'equal',
                         'value'=>'__legacy_direct_transport_review_only__',
                         'values'=>[],'id'=>917652]
                    ]);
                }
            }
            unset($field);
        }
        unset($outer);
        return $fields;
    }
    public static function boot():void {
        add_filter('jet-engine/meta-boxes/raw-fields',[__CLASS__,'apply'],97,2);
    }
}
MAD4B_Itinerary_Transport_Conditional_V1::boot();
}

