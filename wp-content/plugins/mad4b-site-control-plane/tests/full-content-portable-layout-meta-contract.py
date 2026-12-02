from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'includes/adapters/class-mad4b-scp-full-content-operations-adapter.php').read_text()
for key in ('_elementor_data','_elementor_page_settings','_elementor_conditions','_thumbnail_id','_wp_page_template'):
    assert "'"+key+"'" in s
assert "current_user_can( 'manage_options' )" in s
assert "! $portable && ! apply_filters( $filter" in s
assert "if ( $this->is_sensitive_meta_key( $key ) )" in s
assert "'meta_omitted_keys'" in s
print('PASS portable layout metadata capability and sensitive-key policy contract')
