<?php
define('ABSPATH',__DIR__);
define('WP_CONTENT_DIR',sys_get_temp_dir().'/mad4b-portable-'.bin2hex(random_bytes(8)));
mkdir(WP_CONTENT_DIR,0700);
function add_filter(...$args){}
function add_action(...$args){}
function is_front_page(){return $GLOBALS['front']??true;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function ok($name,$pass){if(!$pass)throw new RuntimeException($name);echo "PASS ".$name.PHP_EOL;}
$root=dirname(__DIR__).'/modules/presentation/mu-batch/';
require $root.'mad4b-home-top-cities-tour-rank-v1.php';
require $root.'147-mad4b-tour-rate-cache-lifecycle.php';
$c='MAD4B_Home_Top_Cities_Tour_Rank_V1';
$base=['taxonomy'=>['destinations'],'meta_query'=>[['key'=>'destination_type','compare'=>'=','value'=>'state_governorate']]];
$q=(object)['id'=>83416,'query_type'=>'terms','query'=>$base];
ok('arbitrary native query identity',$c::applies($q));
$q->id=19;ok('different local identity same native query',$c::applies($q));
$GLOBALS['front']=false;ok('archive unaffected',!$c::applies($q));$GLOBALS['front']=true;
$q->query['taxonomy']=['category'];ok('wrong taxonomy excluded',!$c::applies($q));
$q->query=$base;$q->query['orderby']='meta_value';ok('manual order preserved',!$c::applies($q));
$q->query=$base;$q->query['meta_query_relation']='OR';ok('ambiguous meta relation excluded',!$c::applies($q));
$q->query=$base;$q->query['meta_query'][0]['value']='attraction';ok('unrelated term type excluded',!$c::applies($q));
$q->query=$base;$q->query['meta_query'][]=['key'=>'destination_type','value'=>'city'];ok('conflicting types excluded',!$c::applies($q));
try{
 $cache='MAD4B_Tour_Rate_Cache_Lifecycle_V1';$path=WP_CONTENT_DIR.'/'.$cache::SIGNAL;
 ok('local signal without tenant identity',$cache::signal('local-policy'));
 ok('signal format preserved',str_starts_with(file_get_contents($path),'mad4b-tour-rate-cache-purge.v1 ')&&str_contains(file_get_contents($path),'local-policy'));
 unlink($path);symlink(__FILE__,$path);
 ok('symlink target refused',!$cache::signal('unsafe'));
}finally{if(file_exists($path)||is_link($path))unlink($path);rmdir(WP_CONTENT_DIR);}
foreach([
 '412-mad4b-lazy-jet-backgrounds.php'=>['listing-background'],
 '418-mad4b-destination-card-interaction.php'=>['destination-card','destination-banner'],
 'mad4b-governorate-scenic-card-v1.php'=>['top-cities-listing','scenic-label-container','scenic-title','scenic-count'],
 'mad4b-reviews-gallery-layout-v1.php'=>['reviews-section','reviews-gallery-container','reviews-gallery']
] as $file=>$roles){
 $source=file_get_contents($root.$file);
 foreach($roles as $role)ok($role.' role scoped',str_contains($source,'.mad4b-role-'.$role));
 ok($file.' no literal local selector',!preg_match('/\.elementor-(?:element-[a-f0-9]{6,12}|[1-9][0-9]{2,})\b/i',$source));
}
