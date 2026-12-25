<?php
/**
 * Plugin Name: MAD4B Adaptive Media Optimizer
 * Description: Dynamically discovers each site's registered image subsizes and observed rendered element dimensions to generate optimally sized, compressed WebP twins in uploads-webpc/ on upload and via WP-CLI (`wp mad4b media-optimize`). Zero hardcoded site IDs.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Adaptive_Media_Optimizer_V1', false)) {
    final class MAD4B_Adaptive_Media_Optimizer_V1 {
        public const VERSION = '1.1.0';
        public const POLICY_OPTION = 'mad4b_media_opt_policy_v1';
        public const OBSERVED_OPTION = 'mad4b_media_observed_dimensions_v1';

        /** @return array{enabled:bool,max_dim:int,quality:int,min_bytes:int,dpr_cap:float} */
        public static function policy(): array {
            $opt = function_exists('get_option') ? get_option(self::POLICY_OPTION, []) : [];
            $opt = is_array($opt) ? $opt : [];
            return [
                'enabled'   => array_key_exists('enabled', $opt) ? (bool) $opt['enabled'] : true,
                // 0 = dynamically derive from registered subsizes / observed DOM dimensions
                'max_dim'   => isset($opt['max_dim']) ? max(0, (int) $opt['max_dim']) : 0,
                'quality'   => isset($opt['quality']) ? max(40, min(90, (int) $opt['quality'])) : 70,
                'min_bytes' => isset($opt['min_bytes']) ? max(16384, (int) $opt['min_bytes']) : 65536,
                'dpr_cap'   => isset($opt['dpr_cap']) ? max(1.0, min(3.0, (float) $opt['dpr_cap'])) : 2.0,
            ];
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
                    // Ignore extreme archival/2x-scaled sizes (>= 1536) when computing card/content ceiling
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

        /**
         * Resolves effective max dimension for a specific file using:
         * 1) Explicit filename subsize suffix (e.g. -768x512.jpg -> 768)
         * 2) Site-observed rendered dimensions in mad4b_media_observed_dimensions_v1 (scaled by dpr_cap)
         * 3) Explicit policy max_dim (> 0)
         * 4) Dynamically discovered site registered content subsize ceiling
         */
        public static function resolve_effective_max_dim(string $abs_file, array $policy = [], ?array $rules = null): int {
            $p = $policy ?: self::policy();
            $base = basename($abs_file);

            // 1. Exact rendered subsize encoded in filename (e.g. image-768x512.jpg)
            if (preg_match('/-(\d{2,4})x(\d{2,4})\.[a-z0-9]+$/i', $base, $m)) {
                return max(64, max((int) $m[1], (int) $m[2]));
            }

            // 2. Observed DOM dimensions recorded for this site/asset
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

            // 3. Explicit operator override
            if (!empty($p['max_dim']) && (int) $p['max_dim'] > 0) {
                return max(400, (int) $p['max_dim']);
            }

            // 4. Auto-discovered site registered subsize ceiling
            $r = $rules ?? self::discover_registered_rules();
            return max(600, min(1440, (int) ($r['max_subsize_dim'] ?? 1024)));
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

        public static function on_generate_metadata($metadata, $attachment_id) {
            $policy = self::policy();
            if (empty($policy['enabled']) || !is_array($metadata)) {
                return $metadata;
            }
            $rules = self::discover_registered_rules();
            $main = get_attached_file((int) $attachment_id);
            if (is_string($main) && $main !== '') {
                self::optimize_file_to_webpc($main, $policy, $rules);
                $dir = dirname($main);
                if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
                    foreach ($metadata['sizes'] as $size) {
                        if (!empty($size['file'])) {
                            self::optimize_file_to_webpc($dir . '/' . $size['file'], $policy, $rules);
                        }
                    }
                }
            }
            return $metadata;
        }

        public static function boot(): void {
            add_filter('wp_generate_attachment_metadata', [__CLASS__, 'on_generate_metadata'], 20, 2);
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                \WP_CLI::add_command('mad4b media-rules', static function () {
                    $p = self::policy();
                    $r = self::discover_registered_rules();
                    \WP_CLI::line(wp_json_encode(['version' => self::VERSION, 'policy' => $p, 'discovered_max_subsize_dim' => $r['max_subsize_dim'], 'size_count' => count($r['sizes'])], JSON_PRETTY_PRINT));
                });
            }
        }
    }

    MAD4B_Adaptive_Media_Optimizer_V1::boot();
}
