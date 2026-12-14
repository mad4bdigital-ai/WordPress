<?php
/** Standalone contract test: php tests/tour-rate-season-filter-identity-v386.php */
define('ABSPATH', __DIR__);
define('MAD4B_COMMERCE_RUNTIME_ENABLED', true);
class WP_Term {
    public function __construct(public int $term_id, public string $name) {}
}
$meta=['_filter_type'=>'select','_data_source'=>'taxonomies','_source_taxonomy'=>'season','_query_var'=>'season','_source_post_type'=>'tour-rates'];
$posts=[66030=>$meta,66244=>$meta,
    70000=>array_replace($meta,['_filter_type'=>'checkboxes']),
    70001=>array_replace($meta,['_source_post_type'=>'tours-and-activities']),
    70002=>array_replace($meta,['_query_var'=>'category']),
    70003=>$meta,
    70004=>array_replace($meta,['_source_taxonomy'=>'category']),
    70005=>array_replace($meta,['_data_source'=>'query_builder'])];
function absint($x){return abs((int)$x);}
function get_post_type($id){global $posts;return isset($posts[$id])?'jet-smart-filters':($id===123?'tours-and-activities':false);}
function get_post_status($id){return $id===70003?'draft':'publish';}
function get_post_meta($id,$k,$single){global $posts;return $posts[$id][$k]??'';}
function add_filter($hook,$cb,$p,$n){$GLOBALS['callback']=$cb;}
function get_post(){return (object)['post_type'=>'tours-and-activities','ID'=>123];}
function get_queried_object_id(){return 0;}
function shared_product_eligible_tour_rate_ids($id){return $id===123?[1,2]:[];}
function wp_get_post_terms($id,$tax){return $id===1?[new WP_Term(3878,'Summer')]:[new WP_Term(3884,'Winter')];}
function __($s,$d){return $s;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters/tour-rate-season-filter-options.php';
$input=[''=>'All Seasons',9=>'Unrelated'];
$expected=[''=>'All Seasons',3878=>'Summer',3884=>'Winter'];
$cases=[66030=>$expected,66244=>$expected,70000=>$input,70001=>$input,70002=>$input,
    70003=>$input,70004=>$input,70005=>$input,99999=>$input];
foreach($cases as $id=>$wanted){
    if(($GLOBALS['callback'])($input,$id)!==$wanted)throw new RuntimeException('FAIL '.$id);
    echo "PASS $id\n";
}
if(($GLOBALS['callback'])([],66244)!==[''=>'Select Season',3878=>'Summer',3884=>'Winter'])throw new RuntimeException('placeholder');
echo "PASS placeholder\n";
