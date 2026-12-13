<?php
// Standalone regression for both diagnostic scripts. No WordPress writes.
define('WP_CLI', true);
define('ARRAY_A', 'ARRAY_A');
function wp_get_environment_type(){return 'staging';}
function get_post_types($args,$output){return ['fixture'];}
function jet_engine(){return (object)['meta_boxes'=>new class {
    function get_fields_for_context($context,$subtype){return [['name'=>'fixture_list','show_in_rest'=>true]];}
}];}
class Jet_Engine_Rest_Post_Meta {
    public $field, $object_subtype;
    function get_field_type(){return 'string';}
    function get_rest_schema($type){return ['schema'=>['type'=>$type]];}
}
function rest_get_server(){}
function get_registered_meta_keys($kind,$subtype){return ['fixture_list'=>['type'=>'array','show_in_rest'=>['schema'=>['type'=>'array']]]];}
function maybe_unserialize($value){return $value;}
function rest_validate_value_from_schema($value,$schema,$param=''){return $value===null ? new RuntimeException('null') : true;}
function is_wp_error($value){return $value instanceof RuntimeException;}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
class WP_REST_Meta_Fields {
    static function prepare_value($value,$request,$args){return $value===null?null:($value===''?[]:[$value]);}
}
$wpdb=new class {
    public $postmeta='postmeta', $posts='posts', $last_error='';
    function prepare($sql,...$args){return $sql;}
    function get_col($sql){return [null,null,'42'];}
    function get_results($sql,$format){return [['meta_value'=>''],['meta_value'=>null],['meta_value'=>'42']];}
};
foreach (['native-metadata-provider-probe.php','native-metadata-projection-probe.php'] as $file) {
    $source=file_get_contents(__DIR__.'/'.$file);
    // Force a provider mismatch without modifying live provider registration.
    $source=str_replace('// INSERT_EXACT_CANDIDATE_FILTER', '', $source);
    if ($file==='native-metadata-provider-probe.php') {
        $source=str_replace('if ($after === $before) continue;', '$after = "array";', $source);
    } else {
        $source=str_replace('$after = $object->get_field_type();', '$after = "array";', $source);
    }
    ob_start();
    eval(substr($source,5));
    $result=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
    $row=$result['changed'][0]??[];
    if (($row['rows']??0)!==3 || ($row['shapes']['empty_string']??0)!==1 || ($row['shapes']['NULL']??0)!==1 || ($row['shapes']['string']??0)!==1 || ($row['validation_failures']??0)!==1) {
        throw new RuntimeException($file.' lost empty-string identity');
    }
    echo 'PASS: '.$file.PHP_EOL;
}
