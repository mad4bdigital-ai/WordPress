<?php
// Isolated preparation only. No SQL, shell execution, credentials or authority.
define('ABSPATH', __DIR__);
class WP_Error {public $code; public $message; public $data; function __construct($code,$message,$data=null){$this->code=$code;$this->message=$message;$this->data=$data;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_\\-]/','',strtolower($v));}
require dirname(__DIR__).'/includes/class-mad4b-scp-resource-constraint-set.php';
$c=MAD4B_SCP_Resource_Constraint_Set::class;
function check($ok,$label){if(!$ok)throw new Exception($label);echo 'PASS '.$label.PHP_EOL;}
function cs($input){return MAD4B_SCP_Resource_Constraint_Set::compile('mad4b/example','fixture',$input);}
$a=['table'=>'wp_posts','columns'=>['post_title','post_excerpt'],'row_key_sha256s'=>[hash('sha256','row1'),hash('sha256','row2')]];
$b=['table'=>'wp_postmeta','columns'=>['meta_value'],'row_key_sha256s'=>[hash('sha256','meta1')]];
$in=['database_resources'=>[$a,$b]];
$x=cs($in);
check(is_array($x)&&count($x['resources']['database'])===2,'per-table binding');
check($x['limits']['mutation_count_max']===3,'row count bound');
check($x['authorizing']===false,'not authority');
check($x['resources']['database'][0]['columns']===['meta_value'],'no cross-table column expansion');
$y=cs(['database_resources'=>[$b,array_replace($a,['columns'=>array_reverse($a['columns']),'row_key_sha256s'=>array_reverse($a['row_key_sha256s'])])]]);
check($x['resource_set_sha256']===$y['resource_set_sha256'],'canonical selector order');
$changed=$in;$changed['database_resources'][0]['row_key_sha256s'][0]=hash('sha256','different');
check(is_wp_error($c::assert_same($x,'mad4b/example','fixture',$changed)),'changed row invalidates preparation');
$legacy=cs(['database_table'=>'wp_posts','database_columns'=>['post_title']]);
check($legacy['resources']['database']===[['table'=>'wp_posts','columns'=>['post_title']]]&&!isset($legacy['resources']['execution']),'legacy format retained');
foreach ([
'mixed legacy'=>array_merge($in,['database_table'=>'wp_posts']),
'empty resources'=>['database_resources'=>[]],
'empty row keys'=>['database_resources'=>[array_replace($a,['row_key_sha256s'=>[]])]],
'SQL table syntax'=>['database_resources'=>[array_replace($a,['table'=>'wp_posts;DROP'])]],
'cross schema'=>['database_resources'=>[array_replace($a,['table'=>'other.wp_posts'])]],
'wildcard column'=>['database_resources'=>[array_replace($a,['columns'=>['*']])]],
'duplicate table'=>['database_resources'=>[$a,$a]],
'case alias table'=>['database_resources'=>[$a,array_replace($a,['table'=>'WP_POSTS'])]],
'duplicate column'=>['database_resources'=>[array_replace($a,['columns'=>['meta_value','META_VALUE']])]],
'duplicate row'=>['database_resources'=>[array_replace($a,['row_key_sha256s'=>array_fill(0,2,hash('sha256','same'))])]],
'row bound'=>['database_resources'=>[array_replace($a,['row_key_sha256s'=>array_map(fn($i)=>hash('sha256',(string)$i),range(1,129))])]],
] as $label=>$bad)check(is_wp_error(cs($bad)),$label);
$e=['kind'=>'shell','target_id'=>'host:fixture','payload_sha256'=>hash('sha256','example command'),'context_sha256'=>hash('sha256','fixture context')];
$x=cs(['execution_resource'=>$e]);
check(is_array($x)&&$x['resources']['execution']===$e&&$x['authorizing']===false,'general shell descriptor non-authorizing');
$q=array_replace($e,['kind'=>'sql','target_id'=>'database:fixture']);
$y=cs(['execution_resource'=>$q,'database_resources'=>[$a]]);
check(is_array($y)&&$y['resources']['execution']===$q&&$y['limits']['mutation_count_max']===3,'general SQL and exact rows share plan');
check(is_wp_error($c::assert_same($x,'mad4b/example','fixture',['execution_resource'=>$q])),'transport target change invalidates preparation');
foreach ([
'unknown kind'=>array_replace($e,['kind'=>'other']),
'wildcard host'=>array_replace($e,['target_id'=>'*']),
'raw command field'=>array_merge($e,['command'=>'example']),
'bad payload digest'=>array_replace($e,['payload_sha256'=>'example']),
'bad context digest'=>array_replace($e,['context_sha256'=>'example']),
] as $label=>$bad)check(is_wp_error(cs(['execution_resource'=>$bad])),$label);
