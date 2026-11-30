<?php
/** In-memory additive rehearsal for a reviewed JetEngine plain text descriptor. */
function mad4b_rehearse_text_field(array $before, array $source) {
    $expected = ['title','name','object_type','width','options','repeater-fields','type',
                 'collapsed','id','isNested','options_source'];
    if (array_diff(array_keys($source), $expected) || array_diff($expected, array_keys($source))
        || !is_string($source['name']) || trim($source['name']) === ''
        || !ctype_digit((string)$source['id']) || $source['type'] !== 'text' || $source['object_type'] !== 'field'
        || $source['options'] !== [] || $source['repeater-fields'] !== []
        || $source['isNested'] !== false || $source['options_source'] !== 'manual') {
        throw new RuntimeException('unsupported_descriptor');
    }
    $ids = [];
    $match = null;
    foreach ($before as $field) {
        if (!is_array($field) || !isset($field['name'], $field['id'])
            || !ctype_digit((string)$field['id']) || isset($ids[(int)$field['id']])
            || ($field['name'] === $source['name'] && $match !== null)) {
            throw new RuntimeException('target_identity_conflict');
        }
        $ids[(int)$field['id']] = true;
        if ($field['name'] === $source['name']) $match = $field;
    }
    if ($match !== null) {
        // The editor ID and translated title belong to the target.
        $local = $match;
        $shared = $source;
        unset($local['id'], $local['title'], $shared['id'], $shared['title']);
        ksort($local);
        ksort($shared);
        if ($local !== $shared) throw new RuntimeException('target_descriptor_conflict');
        return ['state'=>'already_present', 'prior_fields'=>count($before),
                'candidate_fields'=>count($before), 'database_write'=>false];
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
    return ['state'=>'addition_rehearsed','prior_fields'=>count($before),'candidate_fields'=>count($after),
            'editor_id_remapped'=>true,'serialized_roundtrip_verified'=>true,
            'isolated_restore_verified'=>true,'database_write'=>false];
}
