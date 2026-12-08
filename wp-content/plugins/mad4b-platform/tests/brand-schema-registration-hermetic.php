<?php
// Run in a fresh PHP process for each Commerce/WPML combination.
define('ABSPATH', __DIR__);
define('MAD4B_COMMERCE_RUNTIME_ENABLED', (bool)($argv[1] ?? 0));
if (!empty($argv[2])) define('ICL_SITEPRESS_VERSION', 'test');
function jet_engine() {}
function is_multisite() { return false; }
function add_action(...$args) {}
function add_filter($name,$callback,$priority=10,$accepted=1) { $GLOBALS['hooks'][$name][$priority][]=$callback; }
$base=dirname(__DIR__).'/modules/';
require $base.'operations/company-brand-options.php';
require $base.'operations/company-brand-options.php';
require_once $base.'services/353-mad4b-brand-experience-core.php';
require_once $base.'services/353-mad4b-brand-experience-core.php';
$hooks=$GLOBALS['hooks']['jet-engine/options-pages/raw-fields'] ?? [];
ksort($hooks);
if (array_sum(array_map('count',$hooks)) !== 2) throw new RuntimeException('Unexpected hook count');
$page=(object)['slug'=>'look-and-feel'];
$seed=[['name'=>'mad4b_brand_name','title'=>'Local']];
$apply=static function($rows) use ($hooks,$page) { foreach($hooks as $group) foreach($group as $callback) $rows=$callback($rows,$page); return $rows; };
$rows=$apply($seed);
if(count($rows)!==93 || $rows[0]!==$seed[0] || $apply($rows)!==$rows) throw new RuntimeException('Schema registration regression');
echo "PASS brand schema registration\n";
