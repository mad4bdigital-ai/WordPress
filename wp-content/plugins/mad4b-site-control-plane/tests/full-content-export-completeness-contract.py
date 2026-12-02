from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'includes/adapters/class-mad4b-scp-full-content-operations-adapter.php').read_text()
for token in ("'omitted_keys' => $omitted_keys", "'meta_omitted_keys'", "'meta_complete'", "if ( is_wp_error( $terms ) ) return $terms", "if ( is_wp_error( $payload ) ) return $payload"):
    assert token in s, token
print('PASS export completeness and taxonomy failure propagation contract')
