<?php
/** Load native activity presentation only from existing eligibility owners. */
defined('ABSPATH')||exit;
final class MAD4B_Native_Destination_Activity_Loader_V1 {
    private static array $status=[];
    public static function boot():void {
        $required=['service_channel_allowed','destinations_activation_allowed',
            'registry_extra_trip_child_active','registry_extra_trip_parent_tours',
            'registry_extra_trip_view_tour_url','jet_engine'];
        foreach($required as $symbol)if(!function_exists($symbol)){
            self::$status=['activity'=>'dependency_missing','count'=>'dependency_missing','missing'=>$symbol];
            return;
        }
        if(did_action('elementor/dynamic_tags/register')){
            self::$status=['activity'=>'registration_already_completed','count'=>'registration_already_completed'];
            return;
        }
        $root=dirname(__DIR__).'/modules/operations/';
        $owners=[
            'activity'=>['registry-destination-activity.php',[
                'registry_destination_activity_term_ready','registry_destination_activity_term_matches_post',
                'registry_destination_activity_parent','registry_destination_activity_ids',
                'registry_destination_activity_current_term','registry_destination_activity_link']],
            'count'=>['registry-destination-activity-count.php',[
                'registry_destination_activity_descendants','registry_destination_activity_visible_count']],
        ];
        foreach($owners as $group=>[$file,$symbols]){
            $n=count(array_filter($symbols,'function_exists'));
            if($n===count($symbols)){self::$status[$group]='existing_owner';continue;}
            if($n!==0){self::$status[$group]='partial_existing_owner';return;}
            if(!is_readable($root.$file)){self::$status[$group]='file_missing';return;}
            require_once $root.$file;
            if(count(array_filter($symbols,'function_exists'))!==count($symbols)){
                self::$status[$group]='symbol_missing_after_load';return;
            }
            self::$status[$group]='loaded';
        }
    }
    public static function status():array{return self::$status;}
}
