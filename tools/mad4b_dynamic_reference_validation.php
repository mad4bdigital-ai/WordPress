<?php
/** Read-only validation of reconciliation findings against raw WordPress tables. */
if (!defined('ABSPATH')) { fwrite(STDERR,"WordPress bootstrap required\n"); exit(2); }
if (!isset($args[0]) || !is_readable($args[0])) { fwrite(STDERR,"Pass findings JSON path\n"); exit(2); }
$report=json_decode(file_get_contents($args[0]),true);
if (!is_array($report) || empty($report['inventory_complete']) || !isset($report['findings'])) { fwrite(STDERR,"Incomplete or invalid report\n"); exit(2); }
global $wpdb;
$counts=array();$results=array();
foreach ($report['findings'] as $finding) {
    $kind=$finding['kind'];$found=false;
    if ($kind==='missing_post_parent') {
        $found=(bool)$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d LIMIT 1",$finding['parent']));
    } elseif ($kind==='missing_term_parent') {
        $found=(bool)$wpdb->get_var($wpdb->prepare("SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id=%d AND taxonomy=%s LIMIT 1",$finding['parent'],$finding['taxonomy']));
    } elseif ($kind==='unresolved_relation') {
        $r=$finding['relation'];
        $found=(bool)$wpdb->get_var($wpdb->prepare("SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=%d AND tt.taxonomy=%s AND tt.term_id=%d LIMIT 1",$r['post_id'],$r['taxonomy'],$r['term_id']));
    }
    $status=$found?'PRESENT_IN_DATABASE':'NOT_FOUND_IN_DATABASE';
    $counts[$kind.'_'.$status]=($counts[$kind.'_'.$status]??0)+1;
    $results[]=array('finding'=>$finding,'status'=>$status);
}
echo wp_json_encode(array('contract'=>'mad4b.dynamic-reference-validation.v1','mutation_performed'=>false,'counts'=>$counts,'results'=>$results));
