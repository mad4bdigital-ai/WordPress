<?php
/** In-memory additive rehearsal for a reviewed JetEngine plain text descriptor. */
function mad4b_rehearse_text_field(array $before, array $source) {
    $expected = ['title','name','object_type','width','options','repeater-fields','type',
                 'collapsed','id','isNested','options_source'];
    if (array_diff(array_keys($source), $expected) || array_diff($expected, array_keys($source))
        || $source['type'] !== 'text' || $source['object_type'] !== 'field'
        || $source['options'] !== [] || $source['repeater-fields'] !== []
        || $source['isNested'] !== false || $source['options_source'] !== 'manual') {
        throw new RuntimeException('unsupported_descriptor');
    }
    $ids = [];
    foreach ($before as $field) {
        if (!is_array($field) || !isset($field['name'], $field['id'])
            || !ctype_digit((string)$field['id']) || isset($ids[(int)$field['id']])
            || $field['name'] === $source['name']) {
            throw new RuntimeException('target_identity_conflict');
        }
        $ids[(int)$field['id']] = true;
    }
    $id = 1;
    while (isset($ids[$id]) || $id === (int)$source['id']) ++$id;
    $source['id'] = $id;
    $after = $before;
    $after[] = $source;
    $roundtrip = unserialize(serialize($after), ['allowed_classes'=>false]);
    $added = array_pop($roundtrip);
    if ($added !== $source || serialize($roundtrip) !== serialize($before)) {
        throw new RuntimeException('isolated_restore_mismatch');
    }
    return ['prior_fields'=>count($before),'candidate_fields'=>count($after),
            'editor_id_remapped'=>true,'serialized_roundtrip_verified'=>true,
            'isolated_restore_verified'=>true,'database_write'=>false];
}
