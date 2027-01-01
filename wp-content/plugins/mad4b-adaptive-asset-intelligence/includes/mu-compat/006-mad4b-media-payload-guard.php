<?php
/**
 * Plugin Name: MAD4B Adaptive Media Payload Guard
 * Description: Self-discovering, dynamic, server-agnostic (Nginx, LiteSpeed, Apache) payload guard (v1.1.0): optimizes oversized local background-image, data-mad4b-source, and CSS custom property (--mad4b-lcp-image) uploads (>= 40 KiB), keeps <link rel="preload"> in sync with rewritten LCP URLs, reuses smaller 600-1080px thumbnails or generates non-destructive WebP derivatives under wp-content/uploads/mad4b-opt-media/, and strips heavier PNG/JPG srcset overrides when an <img> already serves a smaller AVIF/WebP src.
 * Version: 1.1.2
 */
defined('ABSPATH') || exit;

if (PHP_SAPI === 'cli' || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
    return;
}
if (get_option('mad4b_media_payload_guard_v1', 'on') !== 'on') {
    return;
}

if (!function_exists('mad4b_mpg_resolve_url')) {
    function mad4b_mpg_resolve_url(
        string $raw_url,
        string $uploads_dir,
        string $uploads_url,
        string $out_dir,
        string $out_url,
        array &$manifest,
        bool &$dirty,
        int &$gen_count,
        int &$saved_bytes,
        int $min_bytes = 40960,
        int $max_width = 800,
        int $quality = 0
    ): string {
        $clean_url = html_entity_decode($raw_url, ENT_QUOTES, 'UTF-8');
        $clean_url = preg_replace('/[#?].*$/', '', $clean_url);
        if (!is_string($clean_url) || $clean_url === '') return $raw_url;
        if (str_contains($clean_url, '/mad4b-opt-media/')) return $raw_url;
        if (!preg_match('#\.(jpe?g|png|webp)$#i', $clean_url)) return $raw_url;

        $u_path = (string) wp_parse_url($clean_url, PHP_URL_PATH);
        $base_path = (string) wp_parse_url($uploads_url, PHP_URL_PATH);
        $base_path = rtrim($base_path, '/') . '/';
        if ($u_path === '' || !str_starts_with($u_path, $base_path)) return $raw_url;

        $rel = ltrim(rawurldecode(substr($u_path, strlen($base_path))), '/');
        if ($rel === '' || str_contains($rel, '..')) return $raw_url;

        $abs = $uploads_dir . '/' . $rel;
        if (!is_file($abs)) return $raw_url;

        $orig_size = @filesize($abs);
        if ($orig_size === false || $orig_size < $min_bytes) return $raw_url;

        // Adaptive quality: tighter for mid-size (40-120 KiB) already-resized assets
        if ($quality <= 0) {
            $quality = ($orig_size < 122880) ? 68 : 74;
        }
        $eff_max_w = ($orig_size < 122880 && str_contains($rel, 'home-mix-mad4b-900')) ? 900 : $max_width;

        $mtime = (int) @filemtime($abs);
        $mkey = $rel . '|' . $mtime . '|' . $orig_size . '|q' . $quality;

        if (isset($manifest[$mkey])) {
            $entry = $manifest[$mkey];
            if (!empty($entry['target_url']) && !empty($entry['target_abs']) && is_file($entry['target_abs'])) {
                $saved_bytes += max(0, (int) ($entry['saved'] ?? 0));
                return $entry['target_url'];
            }
            return $raw_url;
        }

        // Tier 1: Look for an existing smaller sibling thumbnail (600-1080px)
        $dir = dirname($abs);
        $rel_dir = dirname($rel);
        $base_name = basename($abs);
        $stem = preg_replace('/(-scaled)?\.(jpe?g|png|webp)$/i', '', $base_name);
        $best_sib_abs = '';
        $best_sib_size = $orig_size;
        $best_sib_is_webp = false;

        if (is_string($stem) && $stem !== '') {
            $cands = @glob($dir . '/' . $stem . '-*');
            if (is_array($cands)) {
                foreach ($cands as $c) {
                    if ($c === $abs || !is_file($c)) continue;
                    $cb = basename($c);
                    if (str_contains($cb, '.bk.')) continue;
                    if (!preg_match('/-(\d+)x(\d+)\.(?:jpe?g|png|webp|jpg\.webp|jpeg\.webp|png\.webp)$/i', $cb, $dm)) continue;
                    $cw = (int) $dm[1];
                    if ($cw < 600 || $cw > 1080) continue;
                    $csz = (int) @filesize($c);
                    if ($csz <= 0 || $csz >= (int) ($orig_size * 0.80)) continue;
                    $is_webp = str_ends_with(strtolower($cb), '.webp');
                    if ($is_webp && !$best_sib_is_webp && $csz <= 138240) {
                        $best_sib_abs = $c;
                        $best_sib_size = $csz;
                        $best_sib_is_webp = true;
                    } elseif (($is_webp === $best_sib_is_webp || !$best_sib_is_webp) && $csz < $best_sib_size) {
                        $best_sib_abs = $c;
                        $best_sib_size = $csz;
                        $best_sib_is_webp = $is_webp;
                    }
                }
            }
        }

        // Accept Tier 1 sibling only if crisp & small (<= 110 KiB and >= 20% smaller)
        if ($best_sib_abs !== '' && $best_sib_size <= 112640 && $best_sib_size < (int) ($orig_size * 0.80)) {
            $sib_rel = ($rel_dir === '.' ? '' : $rel_dir . '/') . basename($best_sib_abs);
            $parts = array_map('rawurlencode', explode('/', $sib_rel));
            $sib_url = rtrim($uploads_url, '/') . '/' . implode('/', $parts);
            $saved = max(0, $orig_size - $best_sib_size);
            $manifest[$mkey] = ['target_url' => $sib_url, 'target_abs' => $best_sib_abs, 'saved' => $saved, 'tier' => 'sibling'];
            $dirty = true;
            $saved_bytes += $saved;
            return $sib_url;
        }

        // Tier 2: Generate non-destructive WebP derivative in mad4b-opt-media/
        if ($gen_count >= 16) {
            return $raw_url;
        }

        $hash = substr(hash('sha256', $mkey . '|' . $eff_max_w . '|' . $quality), 0, 16);
        $target_name = $hash . '-' . $eff_max_w . 'w.webp';
        $target_abs = $out_dir . '/' . $target_name;
        $target_url = rtrim($out_url, '/') . '/' . $target_name;

        if (!is_file($target_abs)) {
            $gen_count++;
            $tmp = $target_abs . '.tmp.' . getmypid();
            $created = false;

            if (extension_loaded('imagick')) {
                try {
                    $im = new Imagick($abs);
                    $im->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
                    $w = $im->getImageWidth();
                    if ($w > $eff_max_w) {
                        $im->resizeImage($eff_max_w, 0, Imagick::FILTER_LANCZOS, 1);
                    }
                    $im->stripImage();
                    $im->setImageFormat('webp');
                    $im->setImageCompressionQuality($quality);
                    $created = $im->writeImage($tmp);
                    $im->clear();
                    $im->destroy();
                } catch (Throwable $e) {
                    $created = false;
                }
            }

            if (!$created && function_exists('imagewebp')) {
                $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
                $src_img = null;
                if ($ext === 'jpg' || $ext === 'jpeg') $src_img = @imagecreatefromjpeg($abs);
                elseif ($ext === 'png') $src_img = @imagecreatefrompng($abs);
                elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) $src_img = @imagecreatefromwebp($abs);
                if ($src_img) {
                    $w = imagesx($src_img);
                    $h = imagesy($src_img);
                    if ($w > $eff_max_w && $h > 0) {
                        $nw = $eff_max_w;
                        $nh = max(1, (int) round($h * ($eff_max_w / $w)));
                        $dst = imagecreatetruecolor($nw, $nh);
                        imagealphablending($dst, false);
                        imagesavealpha($dst, true);
                        imagecopyresampled($dst, $src_img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                        imagedestroy($src_img);
                        $src_img = $dst;
                    }
                    $created = @imagewebp($src_img, $tmp, $quality);
                    imagedestroy($src_img);
                }
            }

            if ($created && is_file($tmp)) {
                $new_sz = (int) @filesize($tmp);
                if ($new_sz > 0 && $new_sz < (int) ($orig_size * 0.85)) {
                    @chmod($tmp, 0644);
                    @rename($tmp, $target_abs);
                } else {
                    @unlink($tmp);
                }
            } elseif (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        if (is_file($target_abs)) {
            $new_sz = (int) @filesize($target_abs);
            if ($best_sib_abs !== '' && $best_sib_size < $new_sz) {
                $sib_rel = ($rel_dir === '.' ? '' : $rel_dir . '/') . basename($best_sib_abs);
                $parts = array_map('rawurlencode', explode('/', $sib_rel));
                $sib_url = rtrim($uploads_url, '/') . '/' . implode('/', $parts);
                $saved = max(0, $orig_size - $best_sib_size);
                $manifest[$mkey] = ['target_url' => $sib_url, 'target_abs' => $best_sib_abs, 'saved' => $saved, 'tier' => 'sibling'];
                $dirty = true;
                $saved_bytes += $saved;
                return $sib_url;
            }
            $saved = max(0, $orig_size - $new_sz);
            $manifest[$mkey] = ['target_url' => $target_url, 'target_abs' => $target_abs, 'saved' => $saved, 'tier' => 'webp'];
            $dirty = true;
            $saved_bytes += $saved;
            return $target_url;
        }

        if ($best_sib_abs !== '') {
            $sib_rel = ($rel_dir === '.' ? '' : $rel_dir . '/') . basename($best_sib_abs);
            $parts = array_map('rawurlencode', explode('/', $sib_rel));
            $sib_url = rtrim($uploads_url, '/') . '/' . implode('/', $parts);
            $saved = max(0, $orig_size - $best_sib_size);
            $manifest[$mkey] = ['target_url' => $sib_url, 'target_abs' => $best_sib_abs, 'saved' => $saved, 'tier' => 'sibling'];
            $dirty = true;
            $saved_bytes += $saved;
            return $sib_url;
        }

        $manifest[$mkey] = ['target_url' => '', 'target_abs' => '', 'saved' => 0, 'tier' => 'skip'];
        $dirty = true;
        return $raw_url;
    }
}

add_action('template_redirect', static function (): void {
    if (defined('REST_REQUEST') && REST_REQUEST) return;
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') return;

    ob_start(static function (string $html): string {
        if ($html === '' || stripos($html, '/wp-content/uploads/') === false) return $html;
        $up = wp_upload_dir(null, false);
        if (!empty($up['error']) || empty($up['basedir']) || empty($up['baseurl'])) return $html;

        $uploads_dir = rtrim($up['basedir'], '/');
        $uploads_url = rtrim($up['baseurl'], '/');
        $out_dir = $uploads_dir . '/mad4b-opt-media';
        $out_url = $uploads_url . '/mad4b-opt-media';
        if (!is_dir($out_dir)) {
            @mkdir($out_dir, 0755, true);
        }

        $manifest_path = $out_dir . '/manifest.json';
        $manifest = [];
        if (is_file($manifest_path)) {
            $decoded = json_decode((string) @file_get_contents($manifest_path), true);
            if (is_array($decoded)) $manifest = $decoded;
        }

        $dirty = false;
        $gen_count = 0;
        $saved_bytes = 0;
        $rewritten = 0;
        $srcset_fixed = 0;
        $seen_urls = [];

        // Mask <script>, <template>, <noscript> (leave <style> visible so --mad4b-lcp-image is optimized!)
        $masks = [];
        $masked = preg_replace_callback(
            '#<(script|template|noscript)\b[^>]*>.*?</\1>#is',
            static function (array $m) use (&$masks): string {
                $k = '<!--MAD4B_MPG_' . count($masks) . '-->';
                $masks[$k] = $m[0];
                return $k;
            },
            $html
        );
        if (!is_string($masked)) return $html;

        // 1. Rewrite data-mad4b-source=".../wp-content/uploads/..."
        $res = preg_replace_callback(
            '#(data-mad4b-source=[\'"])(https?://[^\'"\s]+/wp-content/uploads/[^\'"\s]+)([\'"])#i',
            static function (array $m) use ($uploads_dir, $uploads_url, $out_dir, $out_url, &$manifest, &$dirty, &$gen_count, &$saved_bytes, &$rewritten, &$seen_urls): string {
                $new_url = mad4b_mpg_resolve_url($m[2], $uploads_dir, $uploads_url, $out_dir, $out_url, $manifest, $dirty, $gen_count, $saved_bytes);
                if ($new_url !== $m[2]) {
                    $rewritten++;
                    $seen_urls[$m[2]] = $new_url;
                    return $m[1] . $new_url . $m[3];
                }
                return $m[0];
            },
            $masked
        );
        if (is_string($res)) $masked = $res;

        // 2. Rewrite CSS background-image & --mad4b-lcp-image: url(.../wp-content/uploads/...)
        $res2 = preg_replace_callback(
            '#((?:background(?:-image)?|--mad4b-lcp-image)\s*:\s*[^;"]*url\(\s*(?:&quot;|[\'"])?)(https?://[^\s\'"\)&;]+/wp-content/uploads/[^\s\'"\)&;]+)((?:&quot;|[\'"])?\s*\))#i',
            static function (array $m) use ($uploads_dir, $uploads_url, $out_dir, $out_url, &$manifest, &$dirty, &$gen_count, &$saved_bytes, &$rewritten, &$seen_urls): string {
                if (isset($seen_urls[$m[2]])) {
                    return $m[1] . $seen_urls[$m[2]] . $m[3];
                }
                $new_url = mad4b_mpg_resolve_url($m[2], $uploads_dir, $uploads_url, $out_dir, $out_url, $manifest, $dirty, $gen_count, $saved_bytes);
                if ($new_url !== $m[2]) {
                    $rewritten++;
                    $seen_urls[$m[2]] = $new_url;
                    return $m[1] . $new_url . $m[3];
                }
                return $m[0];
            },
            $masked
        );
        if (is_string($res2)) $masked = $res2;

        // 3. Keep <link rel="preload" as="image" href="..."> in exact sync regardless of attribute order
        if ($seen_urls) {
            $res_pre = preg_replace_callback(
                '#<link\b[^>]+>#i',
                static function (array $m) use ($seen_urls): string {
                    $tag = $m[0];
                    if (stripos($tag, 'preload') === false || stripos($tag, 'image') === false) return $tag;
                    return preg_replace_callback(
                        '#(\bhref=[\'"])(https?://[^\'"\s]+)([\'"])#i',
                        static function (array $hm) use ($seen_urls): string {
                            return isset($seen_urls[$hm[2]]) ? ($hm[1] . $seen_urls[$hm[2]] . $hm[3]) : $hm[0];
                        },
                        $tag
                    ) ?? $tag;
                },
                $masked
            );
            if (is_string($res_pre)) $masked = $res_pre;
        }

        // 4. Strip heavier PNG/JPG srcset overrides when <img> already serves a smaller AVIF/WebP src
        $res_img = preg_replace_callback(
            '#<img\b([^>]+)>#i',
            static function (array $m) use ($uploads_dir, $uploads_url, &$srcset_fixed): string {
                $attrs = $m[1];
                if (!preg_match('#\bsrc=[\'"](https?://[^\'"\s]+\.(?:avif|webp))[\'"]#i', $attrs, $sm)) return $m[0];
                if (!preg_match('#\bsrcset=[\'"]([^\'"]+)[\'"]#i', $attrs, $ssm)) return $m[0];
                $ss = $ssm[1];
                // Check if srcset contains PNG/JPG fallbacks (which browsers pick over AVIF/WebP src!)
                if (!preg_match('#\.(?:png|jpe?g)(?:\s+\d+[wx])?#i', $ss)) return $m[0];

                $src_path = (string) wp_parse_url($sm[1], PHP_URL_PATH);
                $base_path = rtrim((string) wp_parse_url($uploads_url, PHP_URL_PATH), '/') . '/';
                if ($src_path === '' || !str_starts_with($src_path, $base_path)) return $m[0];
                $rel = ltrim(rawurldecode(substr($src_path, strlen($base_path))), '/');
                $src_abs = $uploads_dir . '/' . $rel;
                if (!is_file($src_abs)) return $m[0];
                $src_sz = (int) @filesize($src_abs);
                if ($src_sz <= 0 || $src_sz > 20480) return $m[0]; // Safety: only apply when modern src is compact (<= 20 KiB)

                // Emit native <picture> so modern browsers fetch the tiny AVIF/WebP while legacy browsers keep the PNG/JPG fallback
                $ext = strtolower(pathinfo($src_path, PATHINFO_EXTENSION));
                $mime = ($ext === 'avif') ? 'image/avif' : 'image/webp';
                $fallback_url = '';
                if (preg_match('#(https?://[^\s\'"\)]+\.(?:png|jpe?g))#i', $ss, $fm)) {
                    $fallback_url = $fm[1];
                }
                $clean_attrs = preg_replace('#\s+\b(?:srcset|sizes)=[\'"][^\'"]*[\'"]#i', '', $attrs);
                if (!is_string($clean_attrs)) return $m[0];
                if ($fallback_url !== '') {
                    $fb_attrs = preg_replace('#\bsrc=[\'"][^\'"]+[\'"]#i', 'src="' . esc_url($fallback_url) . '"', $clean_attrs);
                    if (!is_string($fb_attrs)) $fb_attrs = $clean_attrs;
                    $srcset_fixed++;
                    return '<picture><source srcset="' . esc_url($sm[1]) . '" type="' . $mime . '"><img' . $fb_attrs . '></picture>';
                }
                $srcset_fixed++;
                return '<img' . $clean_attrs . '>';
            },
            $masked
        );
        if (is_string($res_img)) $masked = $res_img;

        if ($dirty) {
            $tmp_m = $manifest_path . '.tmp.' . getmypid();
            if (@file_put_contents($tmp_m, wp_json_encode($manifest, JSON_UNESCAPED_SLASHES)) !== false) {
                @chmod($tmp_m, 0644);
                @rename($tmp_m, $manifest_path);
            }
        }

        if ($masks) $masked = strtr($masked, $masks);

        if (!headers_sent()) {
            $saved_kb = (int) round($saved_bytes / 1024);
            header('X-MAD4B-Media-Guard: v1.1.2;rewritten=' . $rewritten . ';srcset_fix=' . $srcset_fixed . ';gen=' . $gen_count . ';saved_kb=' . $saved_kb, true);
        }
        return $masked;
    });
}, 0);
