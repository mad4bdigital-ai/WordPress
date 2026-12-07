<?php
/** Recovered historical paging contract, site-neutral and read-only. */
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(2);
define('ABSPATH', __DIR__.'/');
final class MAD4B_SCP_Skill_Registry {
    public static $items=[];
    public static function levels(){return ['site','provider'];}
    public static function list_skills(array $filters=[]){return self::$items;}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-skill-abilities.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$c=MAD4B_SCP_Skill_Abilities::class;
MAD4B_SCP_Skill_Registry::$items=[
 ['name'=>'cruise-booking','description'=>'Nile cruise','logical_id'=>'site:travel:cruise-booking'],
 ['name'=>'company-ops','description'=>'Team operations','logical_id'=>'site:company:company-ops'],
 ['name'=>'content-audit','description'=>'Safe media audit','logical_id'=>'site:content:content-audit'],
];
$legacy=$c::skills_list();
ck($legacy['count']===3&&count($legacy['skills'])===3,'legacy full list');
ck($legacy['authority_effect']==='none'&&$legacy['read_only']===true,'read only no grant');
$p=$c::skills_list(['limit'=>2]);
ck($p['count']===2&&$p['total_count']===3,'bounded first page');
ck($p['has_more']===true&&$p['next_offset']===2,'exact continuation');
$p=$c::skills_list(['offset'=>2,'limit'=>2]);
ck($p['count']===1&&!$p['has_more']&&$p['next_offset']===null,'last page');
$p=$c::skills_list(['query'=>'NILE','limit'=>10]);
ck($p['total_count']===1&&$p['skills'][0]['name']==='cruise-booking','case insensitive query');
ck($c::skills_list(['limit'=>999])['limit']===100,'page bound');
$p=$c::skills_list(['offset'=>1000,'limit'=>10]);
ck($p['count']===0&&$p['next_offset']===null,'out of range page');
MAD4B_SCP_Skill_Registry::$items=[];
for($i=0;$i<501;$i++)MAD4B_SCP_Skill_Registry::$items[]=['name'=>'sample-'.$i,'description'=>'sample','logical_id'=>'site:sample:'.$i];
$p=$c::skills_list(['query'=>'sample','limit'=>2]);
ck($p['total_count']===501&&$p['count']===2,'no historical 500-record truncation');
ck($p['has_more']&&$p['next_offset']===2,'continuation beyond legacy ceiling');
ck(($p['scan_ceiling_reached']??false)===false,'no false scan ceiling');
$seen=[];$offset=0;
do {
 $p=$c::skills_list(['query'=>'sample','limit'=>100,'offset'=>$offset]);
 $seen=array_merge($seen,array_column($p['skills'],'logical_id'));
 $offset=$p['next_offset'];
} while($p['has_more']);
ck(count($seen)===501&&count(array_unique($seen))===501,'complete unique traversal across six pages');
ck(count($c::skills_list()['skills'])===501,'legacy complete response beyond old ceiling');
$source=file_get_contents(dirname(__DIR__).'/includes/class-mad4b-scp-skill-abilities.php');
foreach(['mad4b/skill-sources-list','mad4b/skill-source-skills','mad4b/skill-source-get','mad4b/skill-source-resource','mad4b/skill-match-task','mad4b/skill-composition-plan'] as $ability)
 ck(strpos($source,$ability)!==false,'existing ability '.$ability);
