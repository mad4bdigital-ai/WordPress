from pathlib import Path
p = Path(__file__).resolve().parents[1] / 'includes/adapters/class-mad4b-scp-full-content-operations-adapter.php'
s = p.read_text()
assert "'mad4b/content-export-post-index'" in s
assert "'next_after_id'" in s and "'has_more'" in s
assert "'mad4b_after_post_id'" in s and "'posts_where'" in s and "'no_found_rows' => true" in s
assert "current_user_can( 'read_post'" in s
assert "'maximum' => 200, 'default' => 200" in s
assert "max( 1, min( 200, absint( $input['limit'] ) ) )" in s
print('PASS complete source index cursor contract')
