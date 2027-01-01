<?php
declare( strict_types=1 );

/**
 * Hermetic native dependency review fixture for PR #1354:
 * MAD4B_SCP_Admin_Bar_Page_Context::find_reverse_links (field_storage read-only query)
 * and REST permission boundary (can_view).
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['__mad4b_test_logged_in'] = false;
$GLOBALS['__mad4b_test_caps']      = array();
$GLOBALS['__mad4b_test_meta']      = array(
	10 => array( 'related_tour_id' => '20' ),
	11 => array( 'related_tour_id' => '20' ),
);
$GLOBALS['__mad4b_test_titles']    = array(
	10 => 'Sample Rate A',
	11 => 'Sample Rate B',
	20 => '<b>Sample Tour</b>',
);

function is_user_logged_in(): bool {
	return (bool) $GLOBALS['__mad4b_test_logged_in'];
}

function current_user_can( string $cap ): bool {
	return ! empty( $GLOBALS['__mad4b_test_caps'][ $cap ] );
}

function wp_strip_all_tags( string $text ): string {
	return trim( strip_tags( $text ) );
}

function get_the_title( int $post_id ): string {
	return $GLOBALS['__mad4b_test_titles'][ $post_id ] ?? '';
}

function get_edit_post_link( int $post_id, string $context = 'display' ): string {
	return 'https://example.invalid/wp-admin/post.php?post=' . $post_id . '&action=edit';
}

function get_permalink( int $post_id ): string {
	return 'https://example.invalid/tours/' . $post_id . '/';
}

function get_post_meta( int $post_id, string $key, bool $single = false ) {
	return $GLOBALS['__mad4b_test_meta'][ $post_id ][ $key ] ?? ( $single ? '' : array() );
}

class FakeWpdb {
	public string $postmeta = 'wp_postmeta';
	public string $posts    = 'wp_posts';
	public array $prepared  = array();
	public array $queries   = array();

	public function prepare( string $query, ...$args ): string {
		$this->prepared[] = array( 'query' => $query, 'args' => $args );
		$out = $query;
		foreach ( $args as $arg ) {
			$out = preg_replace( '/%s/', "'" . addslashes( (string) $arg ) . "'", $out, 1 );
		}
		return $out;
	}

	public function get_col( string $query ): array {
		$this->queries[] = $query;
		return array( '10', '11' );
	}
}

$wpdb = new FakeWpdb();
$GLOBALS['wpdb'] = $wpdb;

require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-admin-bar-page-context.php';

function assert_true( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. Permission boundary checks.
assert_true( ! MAD4B_SCP_Admin_Bar_Page_Context::can_view(), 'logged-out user must be denied' );

$GLOBALS['__mad4b_test_logged_in'] = true;
$GLOBALS['__mad4b_test_caps']      = array( 'read' => true );
assert_true( ! MAD4B_SCP_Admin_Bar_Page_Context::can_view(), 'subscriber must be denied' );

$GLOBALS['__mad4b_test_caps'] = array( 'edit_others_posts' => true );
assert_true( MAD4B_SCP_Admin_Bar_Page_Context::can_view(), 'editor must be allowed' );

$GLOBALS['__mad4b_test_caps'] = array( 'manage_options' => true );
assert_true( MAD4B_SCP_Admin_Bar_Page_Context::can_view(), 'admin must be allowed' );

// 2. Read-only reverse-link query checks.
$ref = new ReflectionMethod( MAD4B_SCP_Admin_Bar_Page_Context::class, 'find_reverse_links' );
if ( PHP_VERSION_ID < 80100 ) { $ref->setAccessible( true ); }
$result = $ref->invoke( null, 30 );

assert_true( count( $wpdb->prepared ) === 1, 'find_reverse_links must use wpdb->prepare once' );
$prep = $wpdb->prepared[0];
assert_true( stripos( $prep['query'], 'SELECT DISTINCT' ) === 0, 'query must be read-only SELECT DISTINCT' );
assert_true( strpos( $prep['query'], "p.post_type = 'tour-rates'" ) !== false, 'query must filter tour-rates' );
assert_true( strpos( $prep['query'], "p.post_status = 'publish'" ) !== false, 'query must filter published posts' );
assert_true( strpos( $prep['query'], 'LIMIT 25' ) !== false, 'query must be bounded with LIMIT 25' );
assert_true( $prep['args'] === array( '(^|[^0-9])30([^0-9]|$)' ), 'query must bind word-boundary regex' );

assert_true( count( $result['rates'] ) === 2, 'must return two linked rates' );
assert_true( count( $result['tours'] ) === 1, 'must deduplicate parent tours' );
assert_true( $result['tours'][0]['id'] === 20, 'parent tour id must be cast to int' );
assert_true( $result['tours'][0]['title'] === 'Sample Tour', 'parent tour title must be stripped' );
assert_true( $result['tours'][0]['permalink'] === 'https://example.invalid/tours/20/', 'permalink must be included' );
assert_true( strpos( $result['rates'][0]['edit_url'], 'post=10' ) !== false, 'rate edit_url must be included' );

echo "PASS: pr1354-admin-bar-page-context-ndc-hermetic\n";
