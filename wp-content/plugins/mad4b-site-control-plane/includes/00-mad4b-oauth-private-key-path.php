<?php
/**
 * Wayfatours: persistent OAuth key path in existing private host mount.
 * No token or key is placed under the HTTP or WordPress document root.
 * The signed Host WP-CLI execution lane is not modified.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! defined( 'MAD4B_MCP_LOCAL_OAUTH_PRIVATE_KEY_PATH' ) ) {
    define( 'MAD4B_MCP_LOCAL_OAUTH_PRIVATE_KEY_PATH', '/var/www/.mad4b-private-host/oauth/wordpress-local-rs256-private.pem' );
}
