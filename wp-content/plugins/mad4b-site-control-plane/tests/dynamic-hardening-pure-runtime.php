<?php
define('ABSPATH',__DIR__);
class WP_Error { private $c; public function __construct($c,$m=''){ $this->c=$c; } public function get_error_code(){return $this->c;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($s){return strtolower(preg_replace('/[^a-z0-9_\-]/','',(string)$s));}
function sanitize_text_field($s){return trim((string)$s);}
function absint($v){return abs((int)$v);}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function apply_filters($tag,$v){if(!empty($GLOBALS['manifest_failure']))throw new RuntimeException('fixture');return $GLOBALS['manifest_rows']??$v;}
require dirname(__DIR__).'/includes/class-mad4b-scp-canonicalization.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-dynamic-ttl-policy.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-semantic-diff.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-dynamic-provider-contract.php';
$t=MAD4B_SCP_Dynamic_TTL_Policy::decide('mutation_lock',array('impact_level'=>'high','impact_flags'=>array('publication')));
if(is_wp_error($t)||$t['tier']!=='short'||strlen($t['policy_sha256'])!==64) exit(1);
$d=MAD4B_SCP_Semantic_Diff::compare(array('meta'=>array('secret'=>'a'),'post'=>array('title'=>'A')),array('meta'=>array('secret'=>'b'),'post'=>array('title'=>'B')));
if(empty($d['changed'])||empty($d['entries'][0])) exit(2);
$p=MAD4B_SCP_Dynamic_Provider_Contract::normalize(array('provider_id'=>'rankmath','existing_registry_identity'=>'rankmath','side_effects'=>array(array('effect_scope'=>'seo','ownership'=>'provider','reversibility'=>'reversible','compensation_support'=>'verified','externality'=>'local'))));
if(is_wp_error($p)||!empty($p['manifest_presence_authorizes'])) exit(3);
$c='MAD4B_SCP_Dynamic_Provider_Contract';
$rows=[];for($i=0;$i<129;$i++)$rows[]=['provider_id'=>'provider-'.$i,'existing_registry_identity'=>'registry-'.$i,'supports'=>['read']];
$rows[128]['supports']=[];$rows[128]['side_effects']=[];for($i=0;$i<151;$i++){$rows[128]['supports'][]='capability-'.$i;$rows[128]['side_effects'][]=['effect_scope'=>'effect-'.$i];}
$GLOBALS['manifest_rows']=$rows;$o=$c::observe();
if(count($o['manifests'])!==129||$o['raw_count']!==129||$o['authorizing'])throw new RuntimeException('provider inventory truncated');
$last=$c::normalize($rows[128]);if(count($last['supports'])!==151||count($last['side_effects'])!==151||$last['manifest_presence_authorizes'])throw new RuntimeException('capability or effect inventory truncated');
$invalid=$rows[128];$invalid['supports'][]=[];if(!is_wp_error($c::normalize($invalid)))throw new RuntimeException('invalid late support accepted');
$invalid=$rows[128];$invalid['side_effects'][]=false;if(!is_wp_error($c::normalize($invalid)))throw new RuntimeException('invalid late effect accepted');
$GLOBALS['manifest_rows'][]=$rows[0];$conflict=$rows[0];$conflict['supports']=['write'];$GLOBALS['manifest_rows'][]=$conflict;$GLOBALS['manifest_rows'][]=$rows[0];$GLOBALS['manifest_rows'][]=false;
$o=$c::observe();if(count($o['manifests'])!==128||$o['conflicting_provider_ids']!==['provider-0']||$o['duplicate_count']!==3||$o['invalid_count']!==1||$o['state']!=='PARTIAL_OR_CONFLICTED')throw new RuntimeException('conflicting identity not quarantined');
$GLOBALS['manifest_failure']=true;if($c::observe()['state']!=='UNAVAILABLE'||$c::manifests()!==[])throw new RuntimeException('failed source misclassified');
echo "mad4b.dynamic-hardening-pure-runtime.v1: PASS\n";
