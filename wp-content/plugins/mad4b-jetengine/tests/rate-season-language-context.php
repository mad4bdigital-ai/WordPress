<?php
/** Synthetic WPML context regression; no live records and no writes. */
define('ABSPATH',__DIR__);
class WP_Term {
    public function __construct(public int $term_id,public int $term_taxonomy_id,public string $name){}
}
class WP_Error {}
$language='en';$translated=true;$query_count=0;$fail_query=false;$deny_switch=false;
$bad_query=false;$throw_query=false;$last_query=[];
$terms=[];$meta=[];$rates=[];$assignments=[];
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS ".$msg.PHP_EOL;}
function apply_filters($hook,$value,...$args){
    global $language,$translated,$terms,$rates;
    if($hook==='wpml_current_language')return $language;
    if($hook==='wpml_is_translated_taxonomy')return $translated;
    if($hook==='wpml_default_language')return 'en';
    if($hook==='wpml_element_language_code'){
        $x=$args[0];
        if($x['element_type']==='post_tour-rates')return $rates[$x['element_id']]['lang']??null;
        foreach($terms as $r)if($r['tt']===$x['element_id'])return $r['lang'];
        return null;
    }
    if($hook==='wpml_object_id'){
        $term=$terms[(int)$value]??null;
        if(!$term)return null;
        foreach($terms as $id=>$r)if($r['family']===$term['family']&&$r['lang']===$args[2])return $id;
        return null;
    }
    return $value;
}
function do_action($hook,...$args){
    global $language,$deny_switch;
    if($hook==='wpml_switch_language'&&!($deny_switch&&$args[0]==='all'))$language=$args[0];
}
function get_terms($args){
    global $terms,$language,$translated,$query_count,$fail_query,$bad_query,$throw_query,$last_query;
    ++$query_count;$last_query=$args;
    if($throw_query)throw new RuntimeException('fixture query exception');
    if($fail_query)return new WP_Error;
    if($bad_query)return null;
    // Simulate WPML ignoring the lang argument in WP_Term_Query.
    $rows=[];
    foreach($terms as $id=>$r)if(!$translated||$language==='all'||$language===$r['lang'])$rows[]=make_term($id);
    return empty($args['number'])?$rows:array_slice($rows,0,$args['number']);
}
function make_term($id){global $terms;$r=$terms[$id];return new WP_Term($id,$r['tt'],$r['name']);}
function get_post_type($id){global $rates;return isset($rates[$id])?'tour-rates':null;}
function get_post_meta($id,$key,$single){global $rates;return $rates[$id][$key]??'';}
function get_term_meta($id,$key,$single){global $meta;return $meta[$id][$key]??'';}
function wp_get_post_terms($id,$tax,$args){global $assignments;return array_map('make_term',$assignments[$id]??[]);}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_text_field($s){return $s;}
function get_post_type_object($t){return (object)['cap'=>(object)['publish_posts'=>'publish_posts']];}
function current_user_can(...$args){return false;}
function get_post_status($id){return 'publish';}
require dirname(__DIR__).'/modules/functional-modes/class-rate-season-term-matcher.php';
$c='MAD4B_JetEngine_Rate_Season_Term_Matcher_V1';
$calendar=['season_enabled'=>'1','season_mode'=>'travel','season_start_month'=>'11','season_start_day'=>'1','season_end_month'=>'3','season_end_day'=>'31','season_cross_year'=>'1'];
// Enough irrelevant terms to expose a silent 200-row truncation.
for($i=1;$i<=201;$i++)$terms[$i]=['tt'=>1000+$i,'name'=>'Inactive '.$i,'lang'=>'en','family'=>$i];
foreach(['en','fr','es'] as $i=>$lang){
    $id=202+$i;$terms[$id]=['tt'=>1000+$id,'name'=>'Winter '.$lang,'lang'=>$lang,'family'=>202];
}
$meta[202]=$calendar;
foreach(['en','fr','es'] as $i=>$lang)$rates[300+$i]=['lang'=>$lang,'tour_rate_start_date'=>'2027-01-10','tour_rate_end_date'=>'2027-01-15'];
$language='es';
$v=$c::resolve(301);
ck($v['status']==='inherited'&&$v['can_bind']&&$v['term_id']===203&&$v['policy_term_id']===202,'localized default-language calendar');
ck($language==='es'&&$query_count===1,'caller context restored');
ck($last_query['number']===0,'complete season enumeration');
$v=$c::resolve(300);ck($v['term_id']===202&&$v['can_bind']&&$query_count===1,'reuse complete census across languages');
$assignments[302]=[204];$v=$c::resolve(302);ck($v['status']==='assigned'&&!$v['can_bind'],'manual assignment preserved');unset($assignments[302]);
$c::invalidate();$language='fr';$fail_query=true;$v=$c::resolve(301);ck($v['status']==='unresolved'&&$language==='fr','query error restores context');$fail_query=false;
$c::invalidate();$bad_query=true;$v=$c::resolve(301);ck($v['status']==='unresolved'&&$language==='fr','non-array result rejected');$bad_query=false;
$c::invalidate();$throw_query=true;
try{$c::resolve(301);throw new LogicException('expected query exception');}
catch(RuntimeException $e){ck($e->getMessage()==='fixture query exception'&&$language==='fr','exception restores context');}
$throw_query=false;
$c::invalidate();$deny_switch=true;$before=$query_count;$v=$c::resolve(301);ck($v['status']==='unresolved'&&$language==='fr'&&$query_count===$before,'switch failure prevents partial census');$deny_switch=false;
$c::invalidate();$language=null;$v=$c::resolve(301);ck($v['status']==='unresolved','missing caller context rejected');$language='fr';
$c::invalidate();unset($terms[203]);$v=$c::resolve(301);ck(!$v['can_bind'],'missing translation cannot bind');
ck($c::bind_if_safe(301,$v)['status']==='not_authorized','unchanged permission gate');
