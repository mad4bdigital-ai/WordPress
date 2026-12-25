<?php
/**
 * Plugin Name: MAD4B Adaptive Media Optimizer
 * Description: Automatically generates bounded, compressed WebP twins in uploads-webpc/ on every media upload across VPS Nginx and Hostinger LiteSpeed environments. DB-configurable via mad4b_media_opt_policy_v1.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Adaptive_Media_Optimizer_V1', false)) {
    final class MAD4B_Adaptive_Media_Optimizer_V1 {
        public const VERSION = '1.0.0';
        public const POLICY_OPTION = 'mad4b_media_opt_policy_v1';

        /** @return array{enabled:bool,max_dim:int,quality:int,min_bytes:int} */
        public static function policy(): array {
            $opt = function_exists('get_option') ? get_option(self::POLICY_OPTION, []) : [];
            $opt = is_array($opt) ? $opt : [];
            return [
                'enabled'   => array_key_exists('enabled', $opt) ? (bool) $opt['enabled'] : true,
                'max_dim'   => isset($opt['max_dim']) ? max(400, (int) $opt['max_dim']) : 1000,
                'quality'   => isset($opt['quality']) ? max(40, min(90, (int) $opt['quality'])) : 70,
                'min_bytes' => isset($opt['min_bytes']) ? max(16384, (int) $opt['min_bytes']) : 65536,
            ];
        }

        public static function optimize_file_to_webpc(string $abs_file, array $policy = []): bool {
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
            $max_dim = $p['max_dim'];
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
            $main = get_attached_file((int) $attachment_id);
            if (is_string($main) && $main !== '') {
                self::optimize_file_to_webpc($main, $policy);
                $dir = dirname($main);
                if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
                    foreach ($metadata['sizes'] as $size) {
                        if (!empty($size['file'])) {
                            self::optimize_file_to_webpc($dir . '/' . $size['file'], $policy);
                        }
                    }
                }
            }
            return $metadata;
        }

        public static function boot(): void {
            add_filter('wp_generate_attachment_metadata', [__CLASS__, 'on_generate_metadata'], 20, 2);
        }
    }

    MAD4B_Adaptive_Media_Optimizer_V1::boot();
}
