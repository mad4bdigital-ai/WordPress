<?php
namespace DynamicFilterSEOBridge\Runtime;

final class BootGuard {
    const OPTION_NAME = 'etg_dfsb_boot_guard_v1';
    const RETRY_ACTION = 'etg_dfsb_retry_full_boot';

    private static $build = '';
    private static $monitoring = false;

    public static function register(string $build): void {
        self::$build = trim($build);
        register_shutdown_function(array(__CLASS__, 'shutdown'));
        add_action('admin_notices', array(__CLASS__, 'adminNotice'));
        add_action('admin_post_' . self::RETRY_ACTION, array(__CLASS__, 'retryFullBoot'));
    }

    public static function holdOnFirstLoad(string $reason = 'package_change'): void {
        self::writeState(array(
            'build' => self::$build,
            'hold' => true,
            'faulted' => false,
            'reason' => sanitize_key($reason),
            'updated_at' => time(),
        ));
    }

    // Runtime admission is local integrity + health, not release approval.
    // A new build receives its first guarded boot automatically; existing
    // faults and explicit holds for the same build survive subsequent requests.
    private static function stateHeld(array $state): bool {
        if (self::$build === '') { return true; }
        if ((string)($state['build'] ?? '') !== self::$build) { return false; }
        if (!empty($state['faulted'])) { return true; }
        if (in_array($state['reason'] ?? '', array('activation', 'package_change'), true)) { return false; }
        return !empty($state['hold']);
    }

    public static function shouldHold(): bool {
        return empty(self::releaseReadiness()['ready']) || self::stateHeld(self::state());
    }

    public static function run(callable $boot): bool {
        if (self::shouldHold()) { return false; }
        self::$monitoring = true;
        try {
            $boot();
            self::$monitoring = false;
            $state = self::state();
            if (($state['build'] ?? '') !== self::$build || !empty($state['hold'])
                || !empty($state['faulted']) || ($state['reason'] ?? '') !== 'boot_ok') {
                self::writeState(array(
                    'build' => self::$build,
                    'hold' => false,
                    'faulted' => false,
                    'reason' => 'boot_ok',
                    'updated_at' => time(),
                ));
            }
            return true;
        } catch (\Throwable $e) {
            self::$monitoring = false;
            self::recordThrowable('bootstrap', $e);
            return false;
        }
    }

    public static function recordThrowable(string $surface, \Throwable $e): void {
        $row = array(
            'build' => self::$build,
            'hold' => true,
            'faulted' => true,
            'reason' => 'throwable',
            'surface' => sanitize_key($surface),
            'error_type' => get_class($e),
            'message' => self::safeMessage($e->getMessage()),
            'file' => self::relativeFile($e->getFile()),
            'line' => (int)$e->getLine(),
            'updated_at' => time(),
        );
        self::writeState($row);
        if (function_exists('error_log')) { error_log('[Dynamic Filter SEO Bridge safe boot] ' . wp_json_encode($row)); }
    }

    public static function shutdown(): void {
        if (!self::$monitoring) { return; }
        $error = error_get_last();
        if (!is_array($error) || !in_array((int)($error['type'] ?? 0), array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true)) { return; }
        $row = array(
            'build' => self::$build,
            'hold' => true,
            'faulted' => true,
            'reason' => 'fatal_shutdown',
            'surface' => 'request',
            'error_type' => (int)($error['type'] ?? 0),
            'message' => self::safeMessage((string)($error['message'] ?? 'fatal error')),
            'file' => self::relativeFile((string)($error['file'] ?? '')),
            'line' => (int)($error['line'] ?? 0),
            'updated_at' => time(),
        );
        self::writeState($row);
        if (function_exists('error_log')) { error_log('[Dynamic Filter SEO Bridge fatal guard] ' . (function_exists('wp_json_encode') ? wp_json_encode($row) : json_encode($row))); }
    }

    public static function retryFullBoot(): void {
        if (!current_user_can('manage_options')) { wp_die('Forbidden', 'Forbidden', array('response' => 403)); }
        check_admin_referer(self::RETRY_ACTION);
        // A successful nonce is not proof of installed content integrity.
        // Keep capability, nonce and exact local integrity independent.
        $release = self::releaseReadiness();
        if (empty($release['ready'])) {
            wp_die('Installed package integrity is invalid. Repair the installation before retrying.',
                'Package integrity required', array('response' => 409));
        }
        self::writeState(array(
            'build' => self::$build,
            'hold' => false,
            'faulted' => false,
            'reason' => 'manual_retry',
            'updated_at' => time(),
        ));
        wp_safe_redirect(admin_url('plugins.php?etg_dfsb_boot_retry=1'));
        exit;
    }

    public static function adminNotice(): void {
        if (!current_user_can('manage_options') || !self::shouldHold()) { return; }
        $state = self::state();
        $url = wp_nonce_url(admin_url('admin-post.php?action=' . self::RETRY_ACTION), self::RETRY_ACTION);
        echo '<div class="notice notice-warning"><p><strong>Dynamic Filter SEO Bridge is in Safe Boot mode.</strong> SEO Full Boot and advanced integrations remain held. Independently source-verified, read-only Elementor context and native filter context can still operate; public SEO publication is disabled.</p>';
        if (!empty($state['faulted'])) {
            echo '<p>Last guarded failure: <code>' . esc_html((string)($state['surface'] ?? 'boot')) . '</code> — ' . esc_html((string)($state['message'] ?? 'unknown error'));
            if (!empty($state['file'])) { echo ' <code>' . esc_html((string)$state['file']) . ':' . esc_html((string)($state['line'] ?? 0)) . '</code>'; }
            echo '</p>';
        }
        $release = self::releaseReadiness();
        if (empty($release['ready'])) {
            $message = 'Installed package integrity is not verified.';
            echo '<p><strong>Full boot blocked:</strong> ' . esc_html($message) . ' <code>'
                . esc_html((string) $release['reason']) . '</code></p></div>';
            return;
        }
        echo '<p><a class="button button-primary" href="' . esc_url($url) . '">Run guarded full boot</a> <span class="description">If a fatal occurs, the next request returns to Safe Boot automatically.</span></p></div>';
    }

    public static function state(): array {
        $state = function_exists('get_option') ? get_option(self::OPTION_NAME, array()) : array();
        return is_array($state) ? $state : array();
    }

    /**
     * Compatibility projection of local runtime readiness, NOT certification.
     * Distribution verifies GitHub release evidence at install/update time.
     * Runtime never consults a host binding, provider certificate, remote
     * service or WordPress-writable approval receipt for permission to boot.
     * A missing/invalid embedded identity, manifest or contradictory detached
     * provenance remains an integrity fault. No publishing/write grant follows.
     */
    public static function releaseReadiness(): array {
        $identity = \DynamicFilterSEOBridge\Diagnostics\BuildIdentity::collect();
        $integrity = !empty($identity['valid'])
            && !empty($identity['installed_content_valid'])
            && !empty($identity['provenance_complete'])
            && ($identity['exact_build_reason'] ?? '') === 'ok';
        return array(
            'ready' => $integrity,
            'reason' => $integrity ? 'ok' : (string)($identity['exact_build_reason'] ?? 'installed_integrity_invalid'),
            'package_integrity_valid' => $integrity,
            'installed_content_valid' => !empty($identity['installed_content_valid']),
            'provenance_complete' => !empty($identity['provenance_complete']),
            'package_provenance_valid' => !empty($identity['package_provenance_valid']),
            // Legacy fields remain explicit: runtime did not certify anything.
            'first_party_release_valid' => false,
            'provider_certificate_valid' => false,
            'release_evidence_checked' => false,
            'release_authority' => 'not_required_for_runtime',
            'authorizing' => false,
        );
    }

    public static function status(): array {
        $state = self::state();
        $registeredBuild = trim( self::$build );
        $stateBuild = trim( (string) ( $state['build'] ?? '' ) );
        $buildMatches = '' !== $registeredBuild && '' !== $stateBuild && $registeredBuild === $stateBuild;
        $stateHold = ! empty( $state['hold'] );
        $faulted = ! empty( $state['faulted'] );
        $forced = defined( 'DFSB_FORCE_FULL_BOOT' ) && DFSB_FORCE_FULL_BOOT;
        $release = self::releaseReadiness();
        $effectiveHold = empty($release['ready']) || self::stateHeld($state);
        $reason = sanitize_key( (string) ( $state['reason'] ?? '' ) );
        return array(
            'contract' => 'etg.dfsb.safe-boot-status.v1',
            'canonical_contract' => 'dfsb.safe-boot-status.v1',
            'authorizing' => false,
            'read_only' => true,
            'mutation_exposed' => false,
            'registered_build' => $registeredBuild,
            'state_build' => $stateBuild,
            'build_matches' => $buildMatches,
            'state_hold' => $stateHold,
            'effective_hold' => $effectiveHold,
            'release_ready' => !empty($release['ready']),
            'release_reason' => (string)($release['reason'] ?? 'unverified'),
            'package_integrity_valid' => !empty($release['package_integrity_valid']),
            'provider_certificate_valid' => !empty($release['provider_certificate_valid']),
            'first_party_release_valid' => !empty($release['first_party_release_valid']),
            'release_authority' => (string) ($release['release_authority'] ?? 'none'),
            'release_evidence_checked' => false,
            'force_full_boot_effective' => false,
            'faulted' => $faulted,
            'force_full_boot' => $forced,
            'monitoring' => self::$monitoring,
            'reason' => $reason,
            'boot_ok' => $buildMatches && ! $effectiveHold && ! $faulted && 'boot_ok' === $reason,
            'updated_at' => (int) ( $state['updated_at'] ?? 0 ),
        );
    }

    private static function writeState(array $state): void {
        if (function_exists('update_option')) { update_option(self::OPTION_NAME, $state, false); }
    }

    private static function safeMessage(string $message): string {
        $message = trim(strip_tags($message));
        if (strlen($message) > 500) { $message = substr($message, 0, 497) . '...'; }
        return $message;
    }

    private static function relativeFile(string $file): string {
        if (defined('ABSPATH') && 0 === strpos($file, ABSPATH)) { return ltrim(substr($file, strlen(ABSPATH)), '/\\'); }
        return basename($file);
    }
}
