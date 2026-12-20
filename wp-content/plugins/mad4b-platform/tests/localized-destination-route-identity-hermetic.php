<?php
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
class WP_Term {
    public function __construct(public int $term_id,public int $term_taxonomy_id,public string $slug){}
}
class FixtureDB {
    public string $terms='terms',$term_taxonomy='term_taxonomy';
    public array $ids=[125,137];
    public function prepare($sql,...$args){return [$sql,$args];}
    public function get_var($query){return count($this->ids);}
    public function get_results($query,$mode){return array_map(fn($id)=>['term_id'=>$id,'term_taxonomy_id'=>$id+1000],$this->ids);}
}
$GLOBALS['wpdb']=new FixtureDB;
$GLOBALS['terms']=[125=>new WP_Term(125,1125,'luxor'),126=>new WP_Term(126,1126,'luxor'),665=>new WP_Term(665,1665,'egypt')];
function get_term_by($field,$slug,$tax){return $GLOBALS['terms'][125];}
function get_term($id,$tax){if($id===137)throw new RuntimeException('Foreign-language candidate hydrated before identity qualification');return $GLOBALS['terms'][$id===137?125:$id]??null;}
function taxonomy_exists($tax){return $tax==='destinations';}
function sanitize_title($s){return strtolower($s);}
function is_wp_error($v){return false;}
function get_ancestors($id,$tax,$type){return $id===665?[]:[665];}
function get_term_parents_list(){return '';}
function has_filter($h,$cb=null){return $h==='wpml_element_language_code';}
function add_filter(...$args){}
function apply_filters($h,$v,$args=null){return $h==='wpml_current_language'?'en':([1125=>'en',1126=>'en',1137=>'de'][$args['element_id']]??null);}
function check_route($ok,$message){if(!$ok)throw new RuntimeException($message);}
require_once __DIR__.'/../modules/presentation/mu-batch/mad4b-localized-destination-route.php';
$r=mad4b_destination_taxonomy_query_fix(['destination'=>'egypt/luxor']);
check_route(($r['tax_query'][0]['terms']??[])===[125],'WPML remapping must not create false ambiguity');
$r=mad4b_destination_taxonomy_query_fix(['destination'=>'wrong/luxor']);
check_route(($r['error']??'')==='404','wrong parent remains denied');
$GLOBALS['wpdb']->ids=[125,126];
$r=mad4b_destination_taxonomy_query_fix(['destination'=>'egypt/luxor']);
check_route(($r['error']??'')==='404','two exact distinct matching terms remain ambiguous');
echo "PASS: localized destination route identity and ambiguity\n";
