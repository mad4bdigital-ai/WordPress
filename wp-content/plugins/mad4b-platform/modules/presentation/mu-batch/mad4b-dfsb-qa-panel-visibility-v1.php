<?php
/** Plugin Name: MAD4B DFSB QA Panel Visibility
 * Description: Keep internal DFSB QA widgets out of public archive rendering; preserve editor and explicit admin QA access.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_filter('elementor/frontend/widget/should_render',static function($shouldRender,$element){
 if(!$shouldRender||!is_object($element)||!method_exists($element,'get_id')||!method_exists($element,'get_name'))return $shouldRender;
 if($element->get_id()!=='df5b2026'||$element->get_name()!=='html')return $shouldRender;
 $class=(string)(method_exists($element,'get_settings_for_display')?$element->get_settings_for_display('_css_classes'):'');
 if(!preg_match('/(?:^|\s)dfsb-qa-only(?:\s|$)/',$class))return $shouldRender;
 if(is_admin())return $shouldRender;
 if(class_exists('Elementor\Plugin')&&isset(\Elementor\Plugin::$instance->editor)&&\Elementor\Plugin::$instance->editor->is_edit_mode())return $shouldRender;
 if(current_user_can('manage_options')&&($_GET['mad4b_dfsb_qa']??'')==='1')return $shouldRender;
 return false;
},20,2);
