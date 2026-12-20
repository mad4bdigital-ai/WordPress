<?php
// Standalone regression for public native taxonomy archive query constraints.
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$s));}
function sanitize_title($s){return sanitize_key($s);}
function sanitize_text_field($s){return trim((string)$s);}
function get_taxonomies($args,$output){return [
    (object)['publicly_queryable'=>true,'query_var'=>'tour_categories'],
    (object)['publicly_queryable'=>false,'query_var'=>'private_tax'],
    (object)['publicly_queryable'=>true,'query_var'=>false],
];}
require_once __DIR__.'/../includes/JetSmartFilters/AjaxFilterStateParser.php';
use DynamicFilterSEOBridge\JetSmartFilters\AjaxFilterStateParser;
function expect_native_archive($ok,$message){if(!$ok){throw new RuntimeException($message);}}
$p=new AjaxFilterStateParser(['destinations']);
$base=['provider'=>'jet-engine','query_id'=>'tours','archive_path'=>'/tours/','current_query'=>['_tax_query_destinations'=>'egypt']];
$r=$p->parse($base+['request_path'=>'/tours/?tour_categories=mixed']);
expect_native_archive(in_array('native_url_taxonomy_unqualified',$r['unsupported_filter_props'],true),'native taxonomy must not disappear from count qualification');
expect_native_archive(!$r['filtered_query_complete']&&$r['presentation_state_complete'],'retain scoped presentation; block incomplete count');
$r=$p->parse($base+['request_path'=>'/tours/?utm_source=x']);
expect_native_archive($r['filtered_query_complete'],'tracking must not invalidate count');
$r=$p->parse($base+['request_path'=>'/tours/?tour_categories%5B%5D=mixed']);
expect_native_archive(!$r['filtered_query_complete'],'array-shaped taxonomy constraint must not be ignored');
expect_native_archive(AjaxFilterStateParser::publicTaxonomyQueryVars()===['tour_categories'],'public native taxonomy registry only');
echo "Native taxonomy query constraint regression passed\n";
