<?php
require_once dirname(__DIR__).'/rehearse-text-field.php';
$field = ['title'=>'Excerpt','name'=>'excerpt','object_type'=>'field','width'=>'100%',
          'options'=>[],'repeater-fields'=>[],'type'=>'text','collapsed'=>false,
          'id'=>7,'isNested'=>false,'options_source'=>'manual'];
$local = array_replace($field,['title'=>'وصف الشركة','id'=>8]);
if (mad4b_rehearse_text_field([], $field)['state'] !== 'addition_rehearsed'
    || mad4b_rehearse_text_field([$local], $field)['state'] !== 'already_present') {
    throw new RuntimeException('unexpected_rehearsal');
}
foreach ([
    [[array_replace($local,['type'=>'select'])], 'target_descriptor_conflict'],
    [[$local,array_replace($local,['id'=>9])], 'target_identity_conflict']
] as [$before,$reason]) {
    try { mad4b_rehearse_text_field($before,$field); }
    catch (RuntimeException $e) { if ($e->getMessage() === $reason) continue; throw $e; }
    throw new RuntimeException('conflict_not_detected');
}
echo "4 rehearsal cases passed\n";
