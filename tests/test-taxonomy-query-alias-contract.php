<?php
if(PHP_SAPI!=='cli')exit;
define('ABSPATH',__DIR__.'/');
define('ICL_SITEPRESS_VERSION','test');
$GLOBALS['options']=['home'=>'https://example.test/'];
$GLOBALS['hooks']=[];
$GLOBALS['terms']=[];
$GLOBALS['taxonomies']=[];
function add_action($hook,$fn,$priority=10,$args=1){$GLOBALS['hooks'][]=[$hook,$priority];}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function get_taxonomy($tax){return $GLOBALS['taxonomies'][$tax]??false;}
function apply_filters($hook,$value,...$args){
    if($hook==='wpml_element_language_code')return $GLOBALS['languages'][$args[0]['element_id']]??null;
    return $value;
}
class WP_Term {
    public function __construct(public int $term_id,public int $term_taxonomy_id,public string $taxonomy,public string $slug){}
    public static function get_instance($id,$tax){return $GLOBALS['terms'][$tax][$id]??false;}
}
function get_term_link($term,$tax=null){return $GLOBALS['links'][$term->term_id]??false;}
require __DIR__.'/../wp-content/plugins/mad4b-platform/modules/compat/destination-url-aliases.php';
$passed=0;
function eq($got,$want,$case){global $passed;if($got!==$want)throw new RuntimeException($case.': '.var_export($got,true));$passed++;}
function resolve_alias($uri='/?type=old',$lang='en'){return mad4b_taxonomy_query_alias_target_v1($uri,$lang);}
$GLOBALS['taxonomies']['type']=(object)['publicly_queryable'=>true,'query_var'=>'type','rewrite'=>false];
$GLOBALS['terms']['type'][2]=new WP_Term(2,102,'type','new');
$GLOBALS['languages']=[102=>'en'];
$GLOBALS['links']=[2=>'https://example.test/?type=new'];
$map=['en'=>['type'=>['/'=>['old'=>['term_id'=>2,'slug'=>'new']]]]];
eq(resolve_alias(),'','absent map');
$GLOBALS['options']['mad4b_taxonomy_query_aliases_v1']=$map;
eq(resolve_alias(),'https://example.test/?type=new','exact alias');
eq(resolve_alias('/?type=old','fr'),'','other language');
eq(resolve_alias('/?type=new'),'','canonical');
eq(resolve_alias('/?type=old&type=new'),'','duplicate parameter');
eq(resolve_alias('/?type=old&city=cairo'),'','mixed filters');
eq(resolve_alias('/other/?type=old'),'','other path');
eq(resolve_alias('/?other=old'),'','other taxonomy');
eq(resolve_alias('/?type=old%2Fnew'),'','malformed slug');
$GLOBALS['languages'][102]='fr';
eq(resolve_alias(),'','target language drift');
$GLOBALS['languages'][102]='en';
$GLOBALS['links'][2]='https://other.test/?type=new';
eq(resolve_alias(),'','cross origin');
$GLOBALS['links'][2]='https://example.test/?type=new';
$GLOBALS['taxonomies']['type']->publicly_queryable=false;
eq(resolve_alias(),'','nonpublic taxonomy');
$GLOBALS['taxonomies']['type']->publicly_queryable=true;
$GLOBALS['terms']['type'][2]->slug='changed';
eq(resolve_alias(),'','target identity drift');
$GLOBALS['terms']['type'][2]->slug='new';
$GLOBALS['options']['mad4b_taxonomy_query_aliases_v1']['en']['type']['/']['new']=['term_id'=>3,'slug'=>'other'];
eq(resolve_alias(),'','chain rejected');
eq(in_array(['parse_request',-1],$GLOBALS['hooks'],true),true,'pre-query registration');
echo "$passed cases PASS\n";
