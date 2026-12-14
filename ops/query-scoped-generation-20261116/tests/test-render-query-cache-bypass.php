<?php
declare(strict_types=1);
define('ABSPATH','/fixture/');
define('DAY_IN_SECONDS',86400);
$GLOBALS['hooks']=[];$GLOBALS['groups']=[];
function add_action($name,$fn,$priority=10,$args=1){$GLOBALS['hooks'][$name][$priority][]=$fn;}
function add_filter(...$args){}
function wp_generate_uuid4(){return bin2hex(random_bytes(16));}
function wp_cache_add_non_persistent_groups($groups){$GLOBALS['groups']=array_merge($GLOBALS['groups'],$groups);}
require $argv[1];
function chk($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$a=(object)['cache_query'=>true,'cache_expires'=>300,'cache_group'=>'legacy-shared'];
mad4b_render_query_bypass_cache($a);
chk($a->cache_query===false && $a->cache_expires===0,'denied cache writes disabled');
chk(str_starts_with($a->cache_group,'mad4b-rg-bypass-')&&$a->cache_group!=='legacy-shared','denied read namespace quarantined');
chk($GLOBALS['groups']===[$a->cache_group],'namespace registered nonpersistent');
$b=(object)['cache_query'=>false,'cache_expires'=>90,'cache_group'=>'previous-public-group'];
$hooks=$GLOBALS['hooks']['jet-engine/query-builder/query/after-query-setup'][PHP_INT_MAX]??[];
chk(count($hooks)===1,'final downgrade hook installed');
$hooks[0]($b);
chk($b->cache_query===false&&$b->cache_expires===0&&$b->cache_group===$a->cache_group,'late denial quarantined in same request');
$c=(object)['cache_query'=>true,'cache_expires'=>60,'cache_group'=>'eligible-public'];
$hooks[0]($c);
chk($c->cache_group==='eligible-public'&&$c->cache_query===true&&$c->cache_expires===60,'eligible query preserved');
echo "PASS 6/6 cache bypass contracts\n";
