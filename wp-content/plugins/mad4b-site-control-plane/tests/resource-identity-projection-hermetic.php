<?php
/** Pure native resource projection contracts. No WP bootstrap, JetEngine, DB or writes. */
define('ABSPATH', __DIR__ . '/');
class WP_Error {
    private $code;
    public function __construct($code, $message = '', $data = array()) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function is_serialized($value) {
    if (!is_string($value)) return false;
    return 'N;' === $value || (bool) preg_match('/^(?:a|O|s|i|b|d):/', $value);
}
function maybe_unserialize($value) {
    return is_serialized($value) ? @unserialize($value, array('allowed_classes' => false)) : $value;
}
function resource_check($condition, $label) {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS ' . $label . PHP_EOL;
}
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-portable-identity.php';
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-semantic-identity.php';
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-dependency-identity.php';
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-definition-normalization.php';
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-reference-review.php';

// Portable identity: local IDs and raw definition hashes never establish identity.
$p = 'MAD4B_SCP_Resource_Portable_Identity';
$a = array('id'=>'15','slug'=>'tours','name'=>'Tours','subtype'=>'','definition_sha256'=>str_repeat('a',64));
$b = array_replace($a, array('id'=>'990','definition_sha256'=>str_repeat('b',64)));
$pa = $p::project('post_type', $a);
$pb = $p::project('post_type', $b);
resource_check($pa['candidate_key'] === $pb['candidate_key'] && $pa['local_id'] !== $pb['local_id'], 'portable candidate independent of local IDs and hashes');
resource_check($pa['portable_identity_verified'] === false, 'portable candidate never verifies identity authority');
resource_check($pa['candidate_key'] !== $p::project('taxonomy', $a)['candidate_key'], 'portable identity remains family separated');
resource_check($p::project('listing', $a, 'en')['candidate_key'] !== $p::project('listing', $a, 'es')['candidate_key'], 'listing identity remains locale separated');
resource_check($p::project('listing', $a, null)['candidate_key'] === null, 'missing locale remains unresolved');
resource_check($p::project('query', $a)['basis'] === 'label_only_candidate', 'query label is only a candidate');

// Semantic identity: only the explicit family-specific functional projection is compared.
$s = 'MAD4B_SCP_Resource_Semantic_Identity';
$rows = array(
    'query' => array('id'=>'1','labels'=>serialize(array('name'=>'Original')),'args'=>serialize(array('query_type'=>'posts','posts'=>array('post_type'=>array('tours'),'posts_per_page'=>5),'description'=>'Original')),'meta_fields'=>serialize(array())),
    'glossary' => array('id'=>'2','labels'=>serialize(array('name'=>'Original')),'args'=>serialize(array('source'=>'manual')),'meta_fields'=>serialize(array(array('value'=>'gold','label'=>'Gold'),array('value'=>'silver','label'=>'Silver')))),
    'relation' => array('id'=>'3','args'=>serialize(array('name'=>'Original','parent_object'=>'posts::tours','child_object'=>'posts::rates','type'=>'one_to_many')),'meta_fields'=>serialize(array())),
    'meta_box' => array('id'=>'4','args'=>serialize(array('name'=>'Original','object_type'=>'post','allowed_post_type'=>array('tours'))),'meta_fields'=>serialize(array(array('name'=>'price','type'=>'number','id'=>10))))
);
foreach ($rows as $family => $row) {
    $renamed = $row; $renamed['id'] = '999';
    $labels = maybe_unserialize($renamed['labels'] ?? array()); $labels['name'] = 'Renamed';
    if (array_key_exists('labels', $renamed)) $renamed['labels'] = serialize($labels);
    $args = maybe_unserialize($renamed['args'] ?? array());
    foreach (array('name','description') as $key) if (array_key_exists($key, $args)) $args[$key] = 'Renamed';
    $renamed['args'] = serialize($args);
    $first = $s::project($family, $row); $second = $s::project($family, $renamed);
    resource_check(is_string($first['candidate_key']) && $first['candidate_key'] === $second['candidate_key'] && $first['definition_sha256'] !== $second['definition_sha256'], 'semantic candidate ignores labels/local IDs for ' . $family);
    resource_check($first['reference_mapping_eligible'] === false && $first['portable_identity_verified'] === false, 'semantic candidate remains non-authorizing for ' . $family);
}
$glossary = $rows['glossary'];
$glossary_fields = maybe_unserialize($glossary['meta_fields']); $glossary_fields[0]['label'] = 'Oro';
$translated = $glossary; $translated['meta_fields'] = serialize($glossary_fields);
resource_check($s::project('glossary', $glossary)['candidate_key'] === $s::project('glossary', $translated)['candidate_key'], 'glossary labels may translate while values remain stable');
$glossary_fields[] = $glossary_fields[0]; $duplicate = $glossary; $duplicate['meta_fields'] = serialize($glossary_fields);
resource_check($s::project('glossary', $duplicate)['candidate_key'] === null, 'duplicate glossary values remain unresolved');

// Dependency identity: typed references are resolved recursively, cycles and missing edges fail closed.
$d = 'MAD4B_SCP_Resource_Dependency_Identity';
$make_query = static function($id, $type, $config) { return array('id'=>$id,'args'=>serialize(array('query_type'=>$type,$type=>$config)),'meta_fields'=>serialize(array())); };
$make_relation = static function($id,$parent,$child,$ancestor=null) { return array('id'=>$id,'args'=>serialize(array('parent_object'=>$parent,'child_object'=>$child,'type'=>'one_to_many','parent_rel'=>$ancestor)),'meta_fields'=>serialize(array())); };
$families = array(
    'query' => array($make_query('1','posts',array('posts_per_page'=>5)), $make_query('2','merged-query',array('queries'=>array(array('_id'=>10,'query_id'=>'1'))))),
    'relation' => array($make_relation('3','posts::tour','posts::rate'), $make_relation('4','posts::rate','posts::extra','3'))
);
$projected = $d::project($families);
resource_check(!is_wp_error($projected) && isset($projected['query:1'],$projected['query:2'],$projected['relation:3'],$projected['relation:4']), 'dependency identity projects native query and relation families');
resource_check($projected['query:2']['state'] === 'unique_dependency_candidate' && count($projected['query:2']['references']) === 1, 'merged query dependency is explicitly recorded');
$changed = $families; $changed['query'][0] = $make_query('1','posts',array('posts_per_page'=>10));
$changed_projection = $d::project($changed);
resource_check($projected['query:2']['candidate_key'] !== $changed_projection['query:2']['candidate_key'], 'dependency change propagates into consumer identity');
$cycle = $families; $cycle['relation'][0] = $make_relation('3','posts::tour','posts::rate','4');
$cycle_projection = $d::project($cycle);
resource_check($cycle_projection['relation:3']['candidate_key'] === null && $cycle_projection['relation:4']['candidate_key'] === null, 'relation dependency cycle remains unresolved');
$duplicate = $families; $duplicate['query'][] = $duplicate['query'][0];
resource_check(is_wp_error($d::project($duplicate)), 'duplicate native dependency identity rejected');

// Definition normalization: exact snapshots and unique candidate pairs are mandatory.
$n = 'MAD4B_SCP_Resource_Definition_Normalization';
$profile = static function($key) { return array('site_uuid'=>$key,'origin'=>'https://'.$key.'.invalid','environment'=>'staging','profile_digest'=>hash('sha256',$key),'enrolled'=>true); };
$snapshot = static function($family,$profile,$rows) use ($p) {
    $items = array();
    foreach ($rows as $row) {
        $labels = maybe_unserialize($row['labels'] ?? array()); $args = maybe_unserialize($row['args'] ?? array());
        $items[] = $p::project($family,array('id'=>(string)$row['id'],'slug'=>$row['slug']??'','name'=>$labels['name']??$args['name']??'','subtype'=>$args['query_type']??'','definition_sha256'=>hash('sha256',serialize($row))));
    }
    $counts = array_count_values(array_filter(array_column($items,'candidate_key'),'is_string'));
    foreach ($items as &$item) $item['state'] = $item['candidate_key'] === null ? 'unresolved' : ($counts[$item['candidate_key']] > 1 ? 'ambiguous' : 'unique_candidate');
    unset($item); $native = hash('sha256',serialize($rows));
    return array('contract'=>'mad4b.resource-portable-identity.v1','family'=>$family,'profile'=>$profile,'total'=>count($items),'items'=>$items,'next_offset'=>null,'native_snapshot_sha256'=>$native,'snapshot_sha256'=>hash('sha256',serialize(array($profile,$native,$items))));
};
$source_profile = $profile('source'); $target_profile = $profile('target');
$source_row = array('id'=>'15','slug'=>'tours','status'=>'publish','labels'=>serialize(array('name'=>'Tours')),'args'=>serialize(array('public'=>true,'extension'=>array('b'=>1,'a'=>2))),'meta_fields'=>serialize(array(array('name'=>'title','type'=>'text','id'=>100))));
$target_row = $source_row; $target_row['id'] = '990'; $target_row['args'] = serialize(array('extension'=>array('a'=>2,'b'=>1),'public'=>true));
$source_snapshot = $snapshot('post_type',$source_profile,array($source_row));
$target_snapshot = $snapshot('post_type',$target_profile,array($target_row));
$normalized = $n::compare($source_snapshot,$target_snapshot,$source_row,$target_row);
resource_check(!is_wp_error($normalized) && $normalized['projection_equal'] && $normalized['semantic_equivalence_verified'] === false && $normalized['authorizing'] === false, 'definition normalization reports projection only, never semantic equivalence or authority');
$modified = $target_row; $args = maybe_unserialize($modified['args']); $args['extension']['a'] = 7; $modified['args'] = serialize($args);
$modified_snapshot = $snapshot('post_type',$target_profile,array($modified));
$diff = $n::compare($source_snapshot,$modified_snapshot,$source_row,$modified);
resource_check(!is_wp_error($diff) && !$diff['projection_equal'] && !empty($diff['difference_paths']), 'unknown extension values remain in the definition diff');
resource_check(is_wp_error($n::compare($source_snapshot,$target_snapshot,$modified,$target_row)), 'changed native preimage is rejected');

// Reference activity is a narrow pure observation; missing/dynamic toggles remain unknown.
$r = 'MAD4B_SCP_Resource_Reference_Review';
$tree = array(array('settings'=>array('jedv_enabled'=>'yes','jedv_conditions'=>array(array('query_id'=>'42')))));
$path = array(0,'settings','jedv_conditions',0,'query_id');
resource_check($r::visibility_activity($tree,$path) === 'visibility_explicitly_enabled', 'explicit native visibility enabled');
$tree[0]['settings']['jedv_enabled'] = 'no';
resource_check($r::visibility_activity($tree,$path) === 'visibility_explicitly_disabled', 'explicit native visibility disabled');
$tree[0]['settings']['__dynamic__'] = array('jedv_enabled'=>'dynamic');
resource_check($r::visibility_activity($tree,$path) === 'not_proven', 'dynamic visibility remains unknown');
unset($tree[0]['settings']['__dynamic__'],$tree[0]['settings']['jedv_enabled']);
resource_check($r::visibility_activity($tree,$path) === 'not_proven', 'missing visibility toggle remains unknown');
resource_check($r::visibility_activity($tree,array(0,'settings','field_fallback')) === 'not_proven', 'unrelated field is not treated as visibility');

echo "RESOURCE_IDENTITY_PROJECTION_HERMETIC: PASS" . PHP_EOL;
