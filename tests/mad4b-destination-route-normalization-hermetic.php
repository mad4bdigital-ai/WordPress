<?php
/** Hermetic regression for native destination route encoding and locale identity. */
define('ABSPATH', __DIR__);
define('ARRAY_A','ARRAY_A');
function taxonomy_exists($t){return $t==='destinations';}
function sanitize_title($s){return strtolower(rawurlencode(rawurldecode($s)));}
function is_wp_error($v){return false;}
function get_term_parents_list(){return '';}
function get_ancestors($id,$t,$type){global $parents;return $parents[$id]??[];}
function get_term($id,$t){global $terms;return $terms[$id]??null;}
function get_term_by($k,$slug,$t){global $terms;foreach($terms as $x)if($x->slug===sanitize_title($slug))return $x;return false;}
function has_filter($tag,$cb=null){return true;}
function add_filter(...$args){}
function apply_filters($tag,$value,$args=null){global $locale,$terms;return $tag==='wpml_current_language'?$locale:($tag==='wpml_element_language_code'?($terms[$args['element_id']]->lang??null):$value);}
class FakeDB {
    public $terms='terms';
    public $term_taxonomy='tt';
    public function prepare($q,...$a){return [$q,$a];}
    public function get_col($q){global $terms;return array_values(array_map(fn($r)=>$r->term_id,array_filter($terms,fn($x)=>$x->slug===$q[1][0])));}
    public function get_results($q,$mode){global $terms;return array_values(array_map(fn($r)=>['term_id'=>$r->term_id,'term_taxonomy_id'=>$r->term_taxonomy_id],array_filter($terms,fn($x)=>$x->slug===$q[1][0])));}
    public function get_var($q){return count($this->get_col($q));}
}
$wpdb=new FakeDB();
$locale='ar';
$terms=[];
foreach([[3214,'africa-containent-ar','ar'],[2833,sanitize_title('مصر-ar-loc'),'ar'],[2822,sanitize_title('أسوان-ar-loc'),'ar'],[1,'africa-containent','en'],[2,'egypt','en'],[3,'aswan-gov','en'],[4,'shared','en'],[5,'shared','ar']] as [$i,$slug,$lang]) {
    $terms[$i]=(object)['term_id'=>$i,'term_taxonomy_id'=>$i,'slug'=>$slug,'lang'=>$lang];
}
$parents=[2822=>[2833,3214],2833=>[3214],3=>[2,1],2=>[1],4=>[1],5=>[3214]];
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php';
function test($name,$path,$want){
    $v=mad4b_destination_taxonomy_query_fix(['destination'=>$path]);
    $got=$v['tax_query'][0]['terms'][0]??($v['error']??null);
    if($got!==$want){echo "FAIL $name ".json_encode($v,JSON_UNESCAPED_UNICODE)."\n";exit(1);}
    echo "PASS $name\n";
}
test('decoded Arabic','africa-containent-ar/مصر-ar-loc/أسوان-ar-loc',2822);
test('encoded Arabic','africa-containent-ar/'.sanitize_title('مصر-ar-loc').'/'.sanitize_title('أسوان-ar-loc'),2822);
test('mixed encoding','africa-containent-ar/'.sanitize_title('مصر-ar-loc').'/أسوان-ar-loc',2822);
test('valid suffix','مصر-ar-loc/أسوان-ar-loc',2822);
test('wrong parent','unrelated/أسوان-ar-loc','404');
test('encoded slash','unrelated%2Fمصر-ar-loc/أسوان-ar-loc','404');
test('encoded dot segment','africa-containent-ar/%2e%2e/أسوان-ar-loc','404');
test('English','africa-containent/egypt/aswan-gov',3);
test('shared slug Arabic','africa-containent-ar/shared',5);
$locale='en';
test('shared slug English','africa-containent/shared',4);
test('wrong shared language path','africa-containent-ar/shared','404');
