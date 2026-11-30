<?php
/** Dynamic property type accommodation eligibility, without a WP bootstrap. */
define('ABSPATH',__DIR__);
class WP_Term {public function __construct(public int $term_id,public string $slug){}}
$GLOBALS['term_flags']=[];
function get_term_meta($id,$key,$single){return $GLOBALS['term_flags'][$id]??'';}
function wp_get_object_terms($id,$taxonomy,$args){return $GLOBALS['property_terms'][$id]??[];}
function is_wp_error($value){return false;}
require dirname(__DIR__).'/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
function check($actual,$expected,$label){if($actual!==$expected){fwrite(STDERR,"FAIL $label\n");exit(1);}}
$c='MAD4B_Package_Stage_Rate_Guard_V1';
check($c::accommodationTypeEnabled(1,'hotel'),true,'legacy hotel');
check($c::accommodationTypeEnabled(2,'resort'),true,'legacy resort');
check($c::accommodationTypeEnabled(3,'restaurant'),true,'unassigned defaults true');
$GLOBALS['term_flags'][3]='true';
check($c::accommodationTypeEnabled(3,'restaurant'),true,'explicit opt in');
$GLOBALS['term_flags'][1]='false';
check($c::accommodationTypeEnabled(1,'hotel'),false,'explicit opt out');
check($c::accommodationBooleanOptions(),['true'=>'True','false'=>'False'],'boolean fallback options');
$GLOBALS['property_terms'][100]=[new WP_Term(1,'hotel'),new WP_Term(3,'restaurant')];
check($c::propertyAccommodationEnabled(100),true,'enabled term qualifies property');
$GLOBALS['term_flags'][3]='false';
check($c::propertyAccommodationEnabled(100),false,'disabled types do not qualify');
echo "property accommodation type contract PASS\n";
