from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'includes/adapters/class-mad4b-scp-full-content-operations-adapter.php').read_text()
assert "'after_key' => array( 'type' => 'string'" in s
assert "sort( $keys, SORT_STRING )" in s
assert "strcmp( (string) $key, $after ) <= 0" in s
assert "'next_after_key' => $next, 'has_more' => $has_more" in s
assert "} while ( $meta['has_more'] );" in s
assert "mad4b_export_meta_cursor_stalled" in s
print('PASS metadata cursor and complete bundle traversal contract')
