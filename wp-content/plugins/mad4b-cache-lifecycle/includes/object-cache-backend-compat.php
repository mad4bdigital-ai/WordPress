<?php
/**
 * Backend-agnostic object cache compatibility, Memcached 1 MB / 250B key guards,
 * dynamic backend labels, read-only connectivity probe, and WP-CLI diagnostics.
 *
 * Package-owned under mad4b-cache-lifecycle (never mu-plugins).
 */
defined('ABSPATH') || exit;

final class MAD4B_Object_Cache_Backend_Compat_V1 {
    public const VERSION = '1.0.0';
    public const MEMCACHED_MAX_ITEM_BYTES = 1048576;   // 1 MB hard slab limit
    public const MEMCACHED_SAFE_ITEM_BYTES = 950000;   // ~950 KB headroom for header/key/flags
    public const MEMCACHED_MAX_KEY_BYTES = 250;        // Memcached protocol key limit
    public const ENVELOPE_KEY = '__mad4b_oc_enc';

    /** @var array<string,int> */
    private static $counters = [
        'key_hashed' => 0,
        'compressed' => 0,
        'skipped_oversize' => 0,
        'decompressed' => 0,
        'decompress_fail' => 0,
    ];

    /** @var array<string,mixed>|null */
    private static $detected_cache = null;

    /**
     * Detect active persistent object cache backend without side effects.
     *
     * @return array<string,mixed>
     */
    public static function detect_backend(bool $fresh = false): array {
        if (!$fresh && is_array(self::$detected_cache)) {
            return self::$detected_cache;
        }
        $using_ext = function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
        $ls_enabled = function_exists('get_option') && (string) get_option('litespeed.conf.object', '') === '1';
        $ls_kind = function_exists('get_option') ? (string) get_option('litespeed.conf.object-kind', '') : '';
        $host = function_exists('get_option') ? (string) get_option('litespeed.conf.object-host', '') : '';
        $port = function_exists('get_option') ? (int) get_option('litespeed.conf.object-port', 0) : 0;

        $backend = 'none';
        $source = 'none';
        if ($using_ext || $ls_enabled) {
            if ($ls_kind === '0') {
                $backend = 'memcached';
                $source = 'litespeed.conf.object-kind=0';
            } elseif ($ls_kind === '1') {
                $backend = 'redis';
                $source = 'litespeed.conf.object-kind=1';
            } else {
                // Inspect active drop-in class name safely when LiteSpeed kind is unset.
                global $wp_object_cache;
                if (is_object($wp_object_cache)) {
                    $cls = strtolower(get_class($wp_object_cache));
                    if (strpos($cls, 'memcached') !== false || strpos($cls, 'memcache') !== false) {
                        $backend = 'memcached';
                        $source = 'dropin:' . get_class($wp_object_cache);
                    } elseif (strpos($cls, 'redis') !== false) {
                        $backend = 'redis';
                        $source = 'dropin:' . get_class($wp_object_cache);
                    } elseif ($using_ext) {
                        $backend = 'external';
                        $source = 'dropin:' . get_class($wp_object_cache);
                    }
                } elseif ($using_ext) {
                    $backend = 'external';
                    $source = 'wp_using_ext_object_cache';
                }
            }
        }

        $is_memcached = ($backend === 'memcached');
        $labels = [
            'memcached' => 'Memcached',
            'redis' => 'Redis',
            'external' => 'Object Cache',
            'none' => 'None',
        ];

        $info = [
            'contract' => 'mad4b.object-cache-backend.v1',
            'version' => self::VERSION,
            'backend' => $backend,
            'label' => $labels[$backend] ?? 'Object Cache',
            'source' => $source,
            'using_ext_object_cache' => $using_ext,
            'litespeed_object_enabled' => $ls_enabled,
            'litespeed_object_kind' => $ls_kind,
            'host' => $host,
            'port' => $port,
            'max_item_bytes' => $is_memcached ? self::MEMCACHED_MAX_ITEM_BYTES : 0,
            'safe_item_bytes' => $is_memcached ? self::MEMCACHED_SAFE_ITEM_BYTES : 0,
            'max_key_bytes' => $is_memcached ? self::MEMCACHED_MAX_KEY_BYTES : 0,
            'supports_large_values' => !$is_memcached,
            'compression_available' => function_exists('gzcompress') && function_exists('gzuncompress'),
            'memcached_ext' => class_exists('Memcached', false) || class_exists('Memcached'),
            'redis_ext' => class_exists('Redis', false) || class_exists('Redis'),
        ];

        if (!$fresh) {
            self::$detected_cache = $info;
        }
        return $info;
    }

    public static function backend_label(): string {
        $info = self::detect_backend();
        return (string) ($info['label'] ?? 'Object Cache');
    }

    public static function scope_prefix(): string {
        $info = self::detect_backend();
        $backend = (string) ($info['backend'] ?? 'none');
        if ($backend === 'memcached' || $backend === 'redis') {
            return $backend;
        }
        return 'object_cache';
    }

    /**
     * Deterministically guard cache keys against Memcached's 250-byte key limit.
     * Preserves readable prefix while hashing overflow via SHA-256.
     */
    public static function normalize_key(string $key, ?array $backend = null): string {
        $info = $backend ?? self::detect_backend();
        $max = (int) ($info['max_key_bytes'] ?? 0);
        if ($max <= 0 || strlen($key) <= $max) {
            return $key;
        }
        ++self::$counters['key_hashed'];
        $prefix_len = max(0, $max - 67); // ":h:" (3) + sha256 (64)
        return substr($key, 0, $prefix_len) . ':h:' . hash('sha256', $key);
    }

    /**
     * Guard cache payloads against Memcached's 1 MB slab limit.
     * Compresses oversized values via gzcompress+base64 when beneficial;
     * returns action='skip' if the payload still exceeds the safe budget.
     *
     * @param mixed $value
     * @return array<string,mixed>
     */
    public static function encode_value($value, ?array $backend = null): array {
        $info = $backend ?? self::detect_backend();
        $safe_max = (int) ($info['safe_item_bytes'] ?? 0);
        if ($safe_max <= 0) {
            return [
                'action' => 'passthrough',
                'value' => $value,
                'raw_bytes' => 0,
                'stored_bytes' => 0,
            ];
        }
        $serialized = serialize($value);
        $raw_bytes = strlen($serialized);
        if ($raw_bytes <= $safe_max) {
            return [
                'action' => 'passthrough',
                'value' => $value,
                'raw_bytes' => $raw_bytes,
                'stored_bytes' => $raw_bytes,
            ];
        }
        if (!empty($info['compression_available'])) {
            $gz = gzcompress($serialized, 3);
            if (is_string($gz) && $gz !== '') {
                $envelope = [
                    self::ENVELOPE_KEY => 'gz',
                    'raw' => $raw_bytes,
                    'b' => base64_encode($gz),
                ];
                $enc_bytes = strlen(serialize($envelope));
                if ($enc_bytes <= $safe_max) {
                    ++self::$counters['compressed'];
                    return [
                        'action' => 'compress',
                        'value' => $envelope,
                        'raw_bytes' => $raw_bytes,
                        'stored_bytes' => $enc_bytes,
                    ];
                }
            }
        }
        ++self::$counters['skipped_oversize'];
        return [
            'action' => 'skip',
            'value' => null,
            'raw_bytes' => $raw_bytes,
            'stored_bytes' => $raw_bytes,
        ];
    }

    /**
     * Transparently decode compressed cache envelopes produced by encode_value().
     *
     * @param mixed $stored
     * @return mixed
     */
    public static function decode_value($stored, ?bool &$ok = null) {
        $ok = true;
        if (!is_array($stored) || ($stored[self::ENVELOPE_KEY] ?? null) !== 'gz') {
            return $stored;
        }
        if (!function_exists('gzuncompress') || !is_string($stored['b'] ?? null)) {
            $ok = false;
            ++self::$counters['decompress_fail'];
            return false;
        }
        $bin = base64_decode($stored['b'], true);
        if (!is_string($bin)) {
            $ok = false;
            ++self::$counters['decompress_fail'];
            return false;
        }
        $raw = @gzuncompress($bin);
        if (!is_string($raw)) {
            $ok = false;
            ++self::$counters['decompress_fail'];
            return false;
        }
        ++self::$counters['decompressed'];
        return @unserialize($raw);
    }

    /**
     * Safe drop-in wrapper for wp_cache_set() with Memcached key/value guards.
     *
     * @param mixed $value
     */
    public static function safe_set(string $key, $value, string $group = '', int $ttl = 0): bool {
        if (!function_exists('wp_cache_set')) {
            return false;
        }
        $info = self::detect_backend();
        $norm_key = self::normalize_key($key, $info);
        $encoded = self::encode_value($value, $info);
        if ($encoded['action'] === 'skip') {
            return false;
        }
        return (bool) wp_cache_set($norm_key, $encoded['value'], $group, $ttl);
    }

    /**
     * Safe drop-in wrapper for wp_cache_get() with envelope decompression.
     *
     * @return mixed
     */
    public static function safe_get(string $key, string $group = '', bool &$found = false) {
        $found = false;
        if (!function_exists('wp_cache_get')) {
            return false;
        }
        $info = self::detect_backend();
        $norm_key = self::normalize_key($key, $info);
        $raw = wp_cache_get($norm_key, $group, false, $found);
        if (!$found) {
            return false;
        }
        $ok = true;
        $val = self::decode_value($raw, $ok);
        if (!$ok) {
            $found = false;
            return false;
        }
        return $val;
    }

    /**
     * Read-only TCP or Unix socket connectivity probe (never flushes or writes keys).
     *
     * @return array<string,mixed>
     */
    public static function probe_connectivity(?string $host = null, ?int $port = null, ?string $backend = null): array {
        $info = self::detect_backend();
        $use_host = $host !== null && $host !== '' ? $host : (string) ($info['host'] ?: 'localhost');
        $use_backend = $backend !== null && $backend !== '' ? $backend : (string) $info['backend'];
        $default_port = ($use_backend === 'redis') ? 6379 : 11211;
        $use_port = $port !== null ? $port : ((int) $info['port'] > 0 ? (int) $info['port'] : $default_port);

        $is_unix = (strpos($use_host, '/') === 0) || (stripos($use_host, 'unix://') === 0);
        if ($is_unix) {
            $path = preg_replace('#^unix://#i', '', $use_host);
            $endpoint = 'unix://' . $path;
            $errno = 0;
            $errstr = '';
            $fp = @fsockopen($endpoint, -1, $errno, $errstr, 1.0);
            if ($fp) {
                fclose($fp);
                return [
                    'reachable' => true,
                    'backend' => $use_backend,
                    'transport' => 'unix',
                    'endpoint' => $endpoint,
                    'detail' => 'socket_open_ok',
                ];
            }
            return [
                'reachable' => false,
                'backend' => $use_backend,
                'transport' => 'unix',
                'endpoint' => $endpoint,
                'detail' => $errstr !== '' ? $errstr : 'socket_unreachable',
            ];
        }

        $is_ipv6 = (strpos($use_host, ':') !== false) && ($use_host[0] !== '[');
        $connect_host = $is_ipv6 ? '[' . $use_host . ']' : $use_host;
        $endpoint = $connect_host . ':' . $use_port;
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($connect_host, $use_port, $errno, $errstr, 1.0);
        if ($fp) {
            fclose($fp);
            return [
                'reachable' => true,
                'backend' => $use_backend,
                'transport' => 'tcp',
                'endpoint' => $endpoint,
                'detail' => 'tcp_connect_ok',
            ];
        }
        return [
            'reachable' => false,
            'backend' => $use_backend,
            'transport' => 'tcp',
            'endpoint' => $endpoint,
            'detail' => $errstr !== '' ? $errstr : 'tcp_unreachable',
        ];
    }

    /**
     * Exact LiteSpeed object-cache option map for Hostinger/VPS parity switching.
     *
     * @return array<string,string>
     */
    public static function recommended_litespeed_object_config(string $backend, string $host = 'localhost', int $port = 11211): array {
        $kind = ($backend === 'redis') ? '1' : '0';
        return [
            'litespeed.conf.object' => '1',
            'litespeed.conf.object-kind' => $kind,
            'litespeed.conf.object-host' => $host,
            'litespeed.conf.object-port' => (string) $port,
            'litespeed.conf.object-persistent' => '1',
            'litespeed.conf.object-life' => '360',
            'litespeed.conf.object-admin' => '1',
        ];
    }

    /**
     * @return array<string,int>
     */
    public static function counters(): array {
        return self::$counters;
    }

    public static function reset_counters(): void {
        self::$counters = [
            'key_hashed' => 0,
            'compressed' => 0,
            'skipped_oversize' => 0,
            'decompressed' => 0,
            'decompress_fail' => 0,
        ];
    }

    public static function cli_status(): void {
        $info = self::detect_backend(true);
        $report = [
            'backend' => $info,
            'probe' => self::probe_connectivity(),
            'counters' => self::counters(),
        ];
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::line(wp_json_encode($report, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    public static function boot(): void {
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('mad4b object-cache-status', [self::class, 'cli_status']);
        }
    }
}
