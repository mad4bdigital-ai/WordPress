<?php
/**
 * Plugin Name: MAD4B Archive Single Mobile Dock Authority
 * Description: Uses one viewport-anchored mobile archive dock; prevents three Elementor sticky engines from controlling the same CTA.
 * Source module: live WordPress implementation, generalized by site profile.
 */
defined('ABSPATH') || exit;
if (!MAD4B_Presentation_Experience::enabled('archive-mobile-dock')) return;
add_filter('elementor/frontend/builder_content_data', static function($nodes, $document_id) {
    // CSS handles the breakpoint. Keep original desktop Elementor sticky behavior;
    // only prevent nested mobile sticky controllers on real mobile user agents.
    if (!is_array($nodes) || is_admin() || !is_post_type_archive('tours-and-activities')
        || !wp_is_mobile()) return $nodes;
    // Do not remove native sticky controllers if their replacement cannot load.
    if (!is_callable(['MAD4B_Mobile_Scroll_Action','enhancement_ready'])
        || !MAD4B_Mobile_Scroll_Action::enhancement_ready()) return $nodes;
    // Native editor classes are semantic bindings. Never guess a new CTA.
    $classes=static function(array $node):array {
        $raw=$node['settings']['css_classes']??'';
        return is_string($raw)?preg_split('/\s+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY):[];
    };
    $count=0;
    $inspect=static function(array $rows) use (&$inspect,&$count,$classes):void {
        foreach($rows as $node){
            if(!is_array($node))continue;
            if(in_array('mad4b-archive-dock',$classes($node),true))$count++;
            if(is_array($node['elements']??null))$inspect($node['elements']);
        }
    };
    $inspect($nodes);
    if($count>1)return $nodes;
    $target=['650c69'=>true,'5194c112'=>true,'5f71a5d5'=>true];
    $walk=static function(array $rows,bool $within=false) use (&$walk,$target,$classes,$count):array {
        foreach($rows as &$node){
            if (!is_array($node)) continue;
            $roles=$classes($node);
            $root=in_array('mad4b-archive-dock',$roles,true);
            $owned=$within||$root;
            $marked=$root||($owned&&(bool)array_intersect($roles,['mad4b-archive-dock-inner','mad4b-archive-dock-surface']));
            if ($count===1?$marked:isset($target[(string)($node['id']??'')])){
                $settings=(array)($node['settings']??[]);
                foreach(['sticky','sticky_on','sticky_offset','sticky_offset_mobile','sticky_offset_tablet','sticky_effects_offset','sticky_effects_offset_mobile','sticky_effects_offset_tablet','sticky_parent','sticky_anchor_link_offset'] as $key)
                    unset($settings[$key]);
                $node['settings']=$settings;
            }
            if (!empty($node['elements'])&&is_array($node['elements']))
                $node['elements']=$walk($node['elements'],$owned);
        }
        unset($node);
        return $rows;
    };
    return $walk($nodes);
}, 4500, 2);
