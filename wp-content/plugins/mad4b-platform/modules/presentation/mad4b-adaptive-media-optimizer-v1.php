<?php
/**
 * Plugin Name: MAD4B Adaptive Media Optimizer
 * Description: AVIF-first adaptive image optimizer with three dynamic modes: (1) immediate upload conversion (wp_generate_attachment_metadata), (2) non-blocking visit-triggered priority queue, and (3) self-healing prioritized WP-Cron batch worker. Falls back to WebP in uploads-webpc/ when AVIF is unavailable or not smaller. Zero hardcoded site IDs.
 * Version: 2.1.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Adaptive_Media_Optimizer_V1', false)) {
    final class MAD4B_Adaptive_Media_Optimizer_V1 {
        public const VERSION          = '2.1.0';
        public const POLICY_OPTION    = 'mad4b_media_opt_policy_v1';
        public const OBSERVED_OPTION  = 'mad4b_media_observed_dimensions_v1';
        public const QUEUE_OPTION     = 'mad4b_avif_priority_queue_v1';
        public const CRON_HOOK        = 'mad4b_avif_cron_batch';
        public const QUEUE_TICK_HOOK  = 'mad4b_avif_queue_tick';
        public const CRON_SCHEDULE    = 'mad4b_every_15m';
        public const LOCK_TRANSIENT   = 'mad4b_avif_cron_lock';
        public const MAX_QUEUE_SIZE   = 400;

        /** @var array<string,int> */
        private static array $pending_visit_queue = [];

        /** @return array{enabled:bool,prefer_avif:bool,avif_quality:int,max_dim:int,quality:int,min_bytes:int,dpr_cap:float,cron_batch_size:int,cron_max_seconds:int} */
        public static function policy(): array {
            $opt = function_exists('get_option') ? get_option(self::POLICY_OPTION, []) : [];
            $opt = is_array($opt) ? $opt : [];
            return [
                'enabled'          => array_key_exists('enabled', $opt) ? (bool) $opt['enabled'] : true,
                'prefer_avif'      => array_key_exists('prefer_avif', $opt) ? (bool) $opt['prefer_avif'] : true,
                'avif_quality'     => isset($opt['avif_quality']) ? max(30, min(80, (int) $opt['avif_quality'])) : 52,
                // 0 = dynamically derive from registered subsizes / observed DOM dimensions
                'max_dim'          => isset($opt['max_dim']) ? max(0, (int) $opt['max_dim']) : 0,
                'quality'          => isset($opt['quality']) ? max(40, min(90, (int) $opt['quality'])) : 70,
                'min_bytes'        => isset($opt['min_bytes']) ? max(10240, (int) $opt['min_bytes']) : 16384,
                'dpr_cap'          => isset($opt['dpr_cap']) ? max(1.0, min(3.0, (float) $opt['dpr_cap'])) : 2.0,
                'cron_batch_size'  => isset($opt['cron_batch_size']) ? max(1, min(25, (int) $opt['cron_batch_size'])) : 8,
                'cron_max_seconds' => isset($opt['cron_max_seconds']) ? max(4, min(30, (int) $opt['cron_max_seconds'])) : 12,
            ];
        }

        /** @return string 'imagick'|'gd'|'none' */
        public static function avif_engine(): string {
            if (class_exists('Imagick')) {
                try {
                    if (in_array('AVIF', \Imagick::queryFormats('AVIF'), true)) {
                        return 'imagick';
                    }
                } catch (\Throwable $e) {}
            }
            if (function_exists('imageavif')) {
                return 'gd';
            }
            return 'none';
        }

        /**
         * Discovers the site's actual registered image size rules (core + theme + plugins).
         * @return array{max_subsize_dim:int,sizes:array<string,array{width:int,height:int}>}
         */
        public static function discover_registered_rules(): array {
            $sizes = [];
            $max_dim = 0;
            if (function_exists('wp_get_registered_image_subsizes')) {
                foreach ((array) wp_get_registered_image_subsizes() as $name => $meta) {
                    $w = isset($meta['width']) ? (int) $meta['width'] : 0;
                    $h = isset($meta['height']) ? (int) $meta['height'] : 0;
                    $sizes[(string) $name] = ['width' => $w, 'height' => $h];
                    $cand = max($w, $h);
                    if ($cand > $max_dim && $cand <= 1440) {
                        $max_dim = $cand;
                    }
                }
            }
            if ($max_dim < 600) {
                $max_dim = 1024;
            }
            return ['max_subsize_dim' => $max_dim, 'sizes' => $sizes];
        }

        public static function resolve_effective_max_dim(string $abs_file, array $policy = [], ?array $rules = null): int {
            $p = $policy ?: self::policy();
            $base = basename($abs_file);

            if (preg_match('/-(\d{2,4})x(\d{2,4})\.[a-z0-9]+$/i', $base, $m)) {
                return max(64, max((int) $m[1], (int) $m[2]));
            }

            $observed = function_exists('get_option') ? get_option(self::OBSERVED_OPTION, []) : [];
            if (is_array($observed)) {
                $dpr = (float) ($p['dpr_cap'] ?? 2.0);
                if (!empty($observed['assets'][$base])) {
                    $ow = (int) $observed['assets'][$base];
                    if ($ow > 0) {
                        return max(200, min(1440, (int) round($ow * $dpr)));
                    }
                }
                if (!empty($observed['default_card_width'])) {
                    $cw = (int) $observed['default_card_width'];
                    if ($cw > 0) {
                        return max(400, min(1440, (int) round($cw * $dpr)));
                    }
                }
            }

            if (!empty($p['max_dim']) && (int) $p['max_dim'] > 0) {
                return max(400, (int) $p['max_dim']);
            }

            $r = $rules ?? self::discover_registered_rules();
            return max(600, min(1440, (int) ($r['max_subsize_dim'] ?? 1024)));
        }

        public static function should_skip_filename(string $abs_file): bool {
            $bn = basename($abs_file);
            return (bool) preg_match('/-(100x100|150x150|300x\d+)\.(jpe?g|png|webp)$/i', $bn);
        }

        /**
         * Creates an atomic `<stem>.avif` sidecar beside `$abs_file` when strictly smaller (>= 5% savings).
         * Returns true if a new smaller `.avif` file was written.
         */
        public static function optimize_file_to_avif(string $abs_file, array $policy = [], ?array $rules = null): bool {
            $p = $policy ?: self::policy();
            if (empty($p['enabled']) || empty($p['prefer_avif']) || !is_file($abs_file)) {
                return false;
            }
            $engine = self::avif_engine();
            if ($engine === 'none') {
                return false;
            }
            $ext = strtolower(pathinfo($abs_file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                return false;
            }
            if (self::should_skip_filename($abs_file)) {
                return false;
            }
            $orig_size = @filesize($abs_file);
            if ($orig_size === false || $orig_size < $p['min_bytes']) {
                return false;
            }
            $dst = (string) preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $abs_file);
            if ($dst === '' || $dst === $abs_file) {
                return false;
            }
            if (is_file($dst)) {
                $existing = (int) @filesize($dst);
                if ($existing > 0 && $existing < $orig_size) {
                    return false; // already optimized
                }
            }

            $q = (int) ($p['avif_quality'] ?? 52);
            $tmp = $dst . '.tmp_' . getmypid();
            $ok = false;

            if ($engine === 'imagick') {
                try {
                    $im = new \Imagick($abs_file);
                    $im->stripImage();
                    $max_dim = self::resolve_effective_max_dim($abs_file, $p, $rules);
                    $w = $im->getImageWidth();
                    $h = $im->getImageHeight();
                    if ($w > $max_dim || $h > $max_dim) {
                        $im->thumbnailImage($max_dim, $max_dim, true);
                    }
                    $im->setImageFormat('avif');
                    $im->setImageCompressionQuality($q);
                    $ok = $im->writeImage($tmp);
                    $im->destroy();
                } catch (\Throwable $e) {
                    $ok = false;
                }
            }

            if (!$ok && function_exists('imageavif')) {
                $gd = null;
                if ($ext === 'png') {
                    $gd = @imagecreatefrompng($abs_file);
                } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
                    $gd = @imagecreatefromwebp($abs_file);
                } else {
                    $gd = @imagecreatefromjpeg($abs_file);
                }
                if ($gd) {
                    $w = imagesx($gd);
                    $h = imagesy($gd);
                    $max_dim = self::resolve_effective_max_dim($abs_file, $p, $rules);
                    if ($w > $max_dim || $h > $max_dim) {
                        $scale = min($max_dim / $w, $max_dim / $h);
                        $nw = max(1, (int) round($w * $scale));
                        $nh = max(1, (int) round($h * $scale));
                        $canvas = imagecreatetruecolor($nw, $nh);
                        imagecopyresampled($canvas, $gd, 0, 0, 0, 0, $nw, $nh, $w, $h);
                        imagedestroy($gd);
                        $gd = $canvas;
                    }
                    $ok = @imageavif($gd, $tmp, $q);
                    imagedestroy($gd);
                }
            }

            clearstatcache(true, $tmp);
            $new_size = ($ok && is_file($tmp)) ? (int) @filesize($tmp) : 0;
            if ($new_size > 0 && $new_size < (int) ($orig_size * 0.95)) {
                @rename($tmp, $dst);
                @chmod($dst, 0644);
                return true;
            }
            @unlink($tmp);
            return false;
        }

        public static function optimize_file_to_webpc(string $abs_file, array $policy = [], ?array $rules = null): bool {
            if (!function_exists('imagewebp') || !is_file($abs_file)) {
                return false;
            }
            $p = $policy ?: self::policy();
            if (empty($p['enabled'])) {
                return false;
            }
            $ext = strtolower(pathinfo($abs_file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                return false;
            }
            $orig_size = @filesize($abs_file);
            if ($orig_size === false || $orig_size < $p['min_bytes']) {
                return false;
            }
            $ud = function_exists('wp_upload_dir') ? wp_upload_dir() : null;
            if (!is_array($ud) || empty($ud['basedir'])) {
                return false;
            }
            $basedir = rtrim((string) $ud['basedir'], '/');
            if (strpos($abs_file, $basedir . '/') !== 0) {
                return false;
            }
            $rel = substr($abs_file, strlen($basedir) + 1);
            $target = dirname($basedir) . '/uploads-webpc/uploads/' . $rel . '.webp';

            $im = ($ext === 'png') ? @imagecreatefrompng($abs_file) : @imagecreatefromjpeg($abs_file);
            if (!$im) {
                return false;
            }
            $w = imagesx($im);
            $h = imagesy($im);
            $max_dim = self::resolve_effective_max_dim($abs_file, $p, $rules);
            if ($w > $max_dim || $h > $max_dim) {
                $scale = min($max_dim / $w, $max_dim / $h);
                $nw = max(1, (int) round($w * $scale));
                $nh = max(1, (int) round($h * $scale));
                $dst = imagecreatetruecolor($nw, $nh);
                if ($ext === 'png') {
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                }
                imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($im);
                $im = $dst;
            } elseif ($ext === 'png') {
                imagepalettetotruecolor($im);
                imagealphablending($im, true);
                imagesavealpha($im, true);
            }

            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                imagedestroy($im);
                return false;
            }
            $tmp = $target . '.tmp_' . getmypid();
            $ok = @imagewebp($im, $tmp, $p['quality']);
            imagedestroy($im);
            if (!$ok || !is_file($tmp)) {
                @unlink($tmp);
                return false;
            }
            $new_size = @filesize($tmp);
            $compare = is_file($target) ? (int) @filesize($target) : (int) $orig_size;
            if ($new_size > 0 && $new_size < ($compare * 0.92)) {
                @rename($tmp, $target);
                @chmod($target, 0644);
                return true;
            }
            @unlink($tmp);
            return false;
        }

        /**
         * Mode A: Immediate conversion on upload (metadata generation).
         */
        public static function on_generate_metadata($metadata, $attachment_id) {
            $policy = self::policy();
            if (empty($policy['enabled']) || !is_array($metadata)) {
                return $metadata;
            }
            $rules = self::discover_registered_rules();
            $main = get_attached_file((int) $attachment_id);
            if (is_string($main) && $main !== '') {
                self::optimize_file_to_avif($main, $policy, $rules);
                self::optimize_file_to_webpc($main, $policy, $rules);
                $dir = dirname($main);
                if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
                    foreach ($metadata['sizes'] as $size) {
                        if (!empty($size['file'])) {
                            $sf = $dir . '/' . $size['file'];
                            self::optimize_file_to_avif($sf, $policy, $rules);
                            self::optimize_file_to_webpc($sf, $policy, $rules);
                        }
                    }
                }
            }
            return $metadata;
        }

        /**
         * Mode B: Non-blocking visit-triggered queue (priority: 1=LCP/hero, 2=critical bg, 3=normal visited).
         * Never encodes during the visitor's HTTP request.
         */
        public static function enqueue_avif_candidate(string $abs_or_url, int $priority = 3): void {
            if (count(self::$pending_visit_queue) >= 20) {
                return;
            }
            $ud = function_exists('wp_upload_dir') ? wp_upload_dir() : null;
            if (!is_array($ud) || empty($ud['basedir']) || empty($ud['baseurl'])) {
                return;
            }
            $basedir = rtrim((string) $ud['basedir'], '/');
            $baseurl = rtrim((string) $ud['baseurl'], '/');
            $abs = $abs_or_url;
            if (strpos($abs_or_url, $baseurl) === 0) {
                $path = (string) parse_url($abs_or_url, PHP_URL_PATH);
                $base_path = (string) parse_url($baseurl, PHP_URL_PATH);
                $abs = $basedir . substr($path, strlen($base_path));
            }
            if (strpos($abs, $basedir . '/') !== 0 || self::should_skip_filename($abs)) {
                return;
            }
            $rel = substr($abs, strlen($basedir) + 1);
            if (!preg_match('/\.(jpe?g|png|webp)$/i', $rel)) {
                return;
            }
            $avif = (string) preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $abs);
            if (is_file($avif) || !is_file($abs)) {
                return;
            }
            $prio = max(1, min(3, $priority));
            if (!isset(self::$pending_visit_queue[$rel]) || $prio < self::$pending_visit_queue[$rel]) {
                self::$pending_visit_queue[$rel] = $prio;
            }
        }

        public static function flush_visit_queue(): void {
            if (empty(self::$pending_visit_queue) || !function_exists('get_option')) {
                return;
            }
            $q = get_option(self::QUEUE_OPTION, []);
            $q = is_array($q) ? $q : [];
            $changed = false;
            foreach (self::$pending_visit_queue as $rel => $prio) {
                if (!isset($q[$rel]) || $prio < (int) $q[$rel]) {
                    $q[$rel] = (int) $prio;
                    $changed = true;
                }
            }
            if ($changed) {
                asort($q, SORT_NUMERIC);
                if (count($q) > self::MAX_QUEUE_SIZE) {
                    $q = array_slice($q, 0, self::MAX_QUEUE_SIZE, true);
                }
                update_option(self::QUEUE_OPTION, $q, false);
                if (!wp_next_scheduled(self::QUEUE_TICK_HOOK)) {
                    wp_schedule_single_event(time() + 180, self::QUEUE_TICK_HOOK);
                }
            }
            self::$pending_visit_queue = [];
        }

        /**
         * Mode C: Bounded, lock-protected prioritized batch worker.
         * Order: (1) visit queue (prio 1->2->3), (2) hero LCP option, (3) newest uploads/ card & content images.
         * @return array<string,mixed>
         */
        public static function run_priority_batch(int $limit = 0): array {
            $p = self::policy();
            if (empty($p['enabled']) || self::avif_engine() === 'none') {
                return ['ok' => false, 'reason' => 'disabled_or_no_avif_engine', 'converted' => 0];
            }
            $is_cli = (PHP_SAPI === 'cli');
            if (!$is_cli && function_exists('sys_getloadavg')) {
                $load = @sys_getloadavg();
                if (is_array($load) && isset($load[0]) && (float) $load[0] > 16.0) {
                    return ['ok' => true, 'reason' => 'high_load_deferred', 'load' => round((float) $load[0], 2), 'converted' => 0];
                }
            }
            if (get_transient(self::LOCK_TRANSIENT)) {
                return ['ok' => true, 'reason' => 'locked', 'converted' => 0];
            }
            set_transient(self::LOCK_TRANSIENT, time(), 180);

            $start = microtime(true);
            $max_items = $limit > 0 ? $limit : (int) $p['cron_batch_size'];
            $max_secs  = (int) $p['cron_max_seconds'];
            if (!$is_cli) {
                $max_items = min($max_items, 2);
                $max_secs  = min($max_secs, 5);
            }
            $rules     = self::discover_registered_rules();
            $ud        = wp_upload_dir();
            $basedir   = rtrim((string) ($ud['basedir'] ?? ''), '/');
            $q         = get_option(self::QUEUE_OPTION, []);
            $q         = is_array($q) ? $q : [];
            $converted = 0;
            $checked   = 0;
            $processed = [];

            // 1. Seed hero LCP preload URLs at priority 1
            $hero = get_option('mad4b_hero_lcp_preload_v1', []);
            if (is_array($hero)) {
                foreach (['mobile', 'desktop'] as $slot) {
                    if (!empty($hero[$slot]) && is_string($hero[$slot])) {
                        $path = (string) parse_url($hero[$slot], PHP_URL_PATH);
                        if (strpos($path, '/wp-content/uploads/') === 0) {
                            $rel = substr($path, strlen('/wp-content/uploads/'));
                            if (preg_match('/\.(jpe?g|png|webp)$/i', $rel)) {
                                $abs = $basedir . '/' . $rel;
                                $avif = (string) preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $abs);
                                if (is_file($abs) && !is_file($avif)) {
                                    $q[$rel] = 1;
                                }
                            }
                        }
                    }
                }
            }

            // Sort queue strictly by priority (1 -> 2 -> 3)
            asort($q, SORT_NUMERIC);
            foreach (array_keys($q) as $rel) {
                if ($converted >= $max_items || (microtime(true) - $start) >= $max_secs) {
                    break;
                }
                $abs = $basedir . '/' . $rel;
                $checked++;
                if (!is_file($abs) || self::should_skip_filename($abs)) {
                    unset($q[$rel]);
                    continue;
                }
                if (self::optimize_file_to_avif($abs, $p, $rules)) {
                    $converted++;
                    $processed[] = $rel;
                }
                unset($q[$rel]);
            }

            // 2. Fallback scan of newest YYYY/MM uploads if budget remains
            if ($converted < $max_items && (microtime(true) - $start) < $max_secs && is_dir($basedir)) {
                $dirs = glob($basedir . '/20[2-3][0-9]/[0-1][0-9]', GLOB_ONLYDIR) ?: [];
                rsort($dirs);
                foreach (array_slice($dirs, 0, 6) as $ym_dir) {
                    $cands = array_merge(
                        glob($ym_dir . '/mad4b-gov-*.jpg') ?: [],
                        glob($ym_dir . '/home-mix-mad4b-*.webp') ?: [],
                        glob($ym_dir . '/*.jpg') ?: [],
                        glob($ym_dir . '/*.webp') ?: []
                    );
                    foreach ($cands as $abs) {
                        if ($converted >= $max_items || (microtime(true) - $start) >= $max_secs) {
                            break 2;
                        }
                        if (!is_file($abs) || self::should_skip_filename($abs)) {
                            continue;
                        }
                        $avif = (string) preg_replace('/\.(jpe?g|png|webp)$/i', '.avif', $abs);
                        if (is_file($avif)) {
                            continue;
                        }
                        $checked++;
                        if (self::optimize_file_to_avif($abs, $p, $rules)) {
                            $converted++;
                            $processed[] = substr($abs, strlen($basedir) + 1);
                        }
                    }
                }
            }

            update_option(self::QUEUE_OPTION, $q, false);
            delete_transient(self::LOCK_TRANSIENT);

            return [
                'ok'         => true,
                'engine'     => self::avif_engine(),
                'checked'    => $checked,
                'converted'  => $converted,
                'remaining'  => count($q),
                'elapsed_ms' => (int) round((microtime(true) - $start) * 1000),
                'processed'  => $processed,
            ];
        }

        public static function register_cron_schedule(array $schedules): array {
            if (!isset($schedules[self::CRON_SCHEDULE])) {
                $schedules[self::CRON_SCHEDULE] = [
                    'interval' => 900,
                    'display'  => 'Every 15 Minutes (MAD4B AVIF Optimizer)',
                ];
            }
            return $schedules;
        }

        public static function ensure_cron_scheduled(): void {
            if (!wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + 120, self::CRON_SCHEDULE, self::CRON_HOOK);
            }
        }

        public static function boot(): void {
            add_filter('cron_schedules', [__CLASS__, 'register_cron_schedule']);
            add_action('init', [__CLASS__, 'ensure_cron_scheduled'], 20);
            add_filter('wp_generate_attachment_metadata', [__CLASS__, 'on_generate_metadata'], 20, 2);
            add_action('shutdown', [__CLASS__, 'flush_visit_queue'], 99);
            add_action(self::CRON_HOOK, static function (): void {
                self::run_priority_batch();
            });
            add_action(self::QUEUE_TICK_HOOK, static function (): void {
                self::run_priority_batch();
            });

            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                \WP_CLI::add_command('mad4b media-rules', static function (): void {
                    $p = self::policy();
                    $r = self::discover_registered_rules();
                    $q = get_option(self::QUEUE_OPTION, []);
                    \WP_CLI::line(wp_json_encode([
                        'version'                   => self::VERSION,
                        'avif_engine'               => self::avif_engine(),
                        'policy'                    => $p,
                        'discovered_max_subsize_dim'=> $r['max_subsize_dim'],
                        'size_count'                => count($r['sizes']),
                        'queue_count'               => is_array($q) ? count($q) : 0,
                        'cron_next'                 => wp_next_scheduled(self::CRON_HOOK) ?: null,
                    ], JSON_PRETTY_PRINT));
                });
                \WP_CLI::add_command('mad4b media-avif-batch', static function (array $args, array $assoc_args): void {
                    $limit = isset($assoc_args['limit']) ? max(1, min(50, (int) $assoc_args['limit'])) : 0;
                    \WP_CLI::line(wp_json_encode(self::run_priority_batch($limit), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                });
            }
        }
    }

    MAD4B_Adaptive_Media_Optimizer_V1::boot();
}
