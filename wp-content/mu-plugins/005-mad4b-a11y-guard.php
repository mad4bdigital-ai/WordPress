<?php
/**
 * Plugin Name: MAD4B Adaptive Accessibility & Best-Practices Guard
 * Description: Self-discovering, dynamic, server-agnostic (Nginx, LiteSpeed, Apache) guard (v1.2.0): labels empty/icon-only links (including jet-add-to-store with real localized titles) and buttons, fixes heading-order skips non-destructively via ARIA role="heading" aria-level, labels unlabeled form inputs/selects/textareas, adds title to untitled iframes, and ensures target="_blank" links include rel="noopener noreferrer", and enforces WCAG AA (>= 4.5:1) same-hue contrast on light-background dynamic card links/terms without changing hue.
 * Version: 1.4.0
 */
defined('ABSPATH') || exit;

if (PHP_SAPI === 'cli' || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
    return;
}
if (get_option('mad4b_a11y_guard_v1', 'on') !== 'on') {
    return;
}

if (!function_exists('mad4b_a11y_store_label')) {
    function mad4b_a11y_store_label(string $title, string $store, string $lang): string {
        $l = strtolower(substr($lang, 0, 2));
        $store_clean = $store !== '' ? $store : 'favourites';
        if ($l === 'ar') return $title !== '' ? "أضف {$title} إلى المفضلة" : "أضف إلى المفضلة";
        if ($l === 'fr') return $title !== '' ? "Ajouter {$title} aux favoris" : "Ajouter aux favoris";
        if ($l === 'de') return $title !== '' ? "{$title} zu Favoriten hinzufügen" : "Zu Favoriten hinzufügen";
        if ($l === 'es') return $title !== '' ? "Añadir {$title} a favoritos" : "Añadir a favoritos";
        if ($l === 'it') return $title !== '' ? "Aggiungi {$title} ai preferiti" : "Aggiungi ai preferiti";
        return $title !== '' ? "Add {$title} to {$store_clean}" : "Add to {$store_clean}";
    }
}


if (!function_exists('mad4b_a11y_rel_lum')) {
    function mad4b_a11y_rel_lum(string $hex): float {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2];
        }
        if (strlen($h) !== 6) return 0.5;
        $vals = [hexdec(substr($h, 0, 2)) / 255.0, hexdec(substr($h, 2, 2)) / 255.0, hexdec(substr($h, 4, 2)) / 255.0];
        foreach ($vals as &$c) {
            $c = ($c <= 0.03928) ? ($c / 12.92) : pow(($c + 0.055) / 1.055, 2.4);
        }
        return 0.2126 * $vals[0] + 0.7152 * $vals[1] + 0.0722 * $vals[2];
    }
}

if (!function_exists('mad4b_a11y_contrast_ratio')) {
    function mad4b_a11y_contrast_ratio(string $c1, string $c2): float {
        $l1 = mad4b_a11y_rel_lum($c1);
        $l2 = mad4b_a11y_rel_lum($c2);
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }
}

if (!function_exists('mad4b_a11y_darken_same_hue')) {
    function mad4b_a11y_darken_same_hue(string $hex, string $bg = '#F9F7F5', float $target = 4.60): string {
        $hstr = ltrim($hex, '#');
        if (strlen($hstr) !== 6) return $hex;
        if (mad4b_a11y_contrast_ratio($hex, $bg) >= $target) return strtoupper('#' . $hstr);

        $r = hexdec(substr($hstr, 0, 2)) / 255.0;
        $g = hexdec(substr($hstr, 2, 2)) / 255.0;
        $b = hexdec(substr($hstr, 4, 2)) / 255.0;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2.0;
        if ($max === $min) {
            $h = 0.0; $s = 0.0;
        } else {
            $d = $max - $min;
            $s = ($l > 0.5) ? ($d / (2.0 - $max - $min)) : ($d / ($max + $min));
            if ($max === $r) $h = ($g - $b) / $d + ($g < $b ? 6.0 : 0.0);
            elseif ($max === $g) $h = ($b - $r) / $d + 2.0;
            else $h = ($r - $g) / $d + 4.0;
            $h /= 6.0;
        }

        $hue2rgb = static function (float $p, float $q, float $t): float {
            if ($t < 0.0) $t += 1.0;
            if ($t > 1.0) $t -= 1.0;
            if ($t < 1.0 / 6.0) return $p + ($q - $p) * 6.0 * $t;
            if ($t < 1.0 / 2.0) return $q;
            if ($t < 2.0 / 3.0) return $p + ($q - $p) * (2.0 / 3.0 - $t) * 6.0;
            return $p;
        };

        $cand = '#' . strtoupper($hstr);
        for ($nl = $l; $nl >= 0.05; $nl -= 0.002) {
            if ($s === 0.0) {
                $nr = $ng = $nb = $nl;
            } else {
                $q = ($nl < 0.5) ? ($nl * (1.0 + $s)) : ($nl + $s - $nl * $s);
                $p = 2.0 * $nl - $q;
                $nr = $hue2rgb($p, $q, $h + 1.0 / 3.0);
                $ng = $hue2rgb($p, $q, $h);
                $nb = $hue2rgb($p, $q, $h - 1.0 / 3.0);
            }
            $cand = sprintf('#%02X%02X%02X', (int) round($nr * 255), (int) round($ng * 255), (int) round($nb * 255));
            if (mad4b_a11y_contrast_ratio($cand, $bg) >= $target) {
                return $cand;
            }
        }
        return $cand;
    }
}

if (!function_exists('mad4b_a11y_brand_kit_colors')) {
    function mad4b_a11y_brand_kit_colors(): array {
        static $cache = null;
        if (is_array($cache)) return $cache;
        $map = [
            'primary' => '#102D40',
            'secondary' => '#204C50',
            'text' => '#102D40',
            'accent' => '#B48A46',
            'light' => '#F9F7F5',
            'white' => '#FFFFFF',
            'muted' => '#474035',
            'link' => '#DC834E',
        ];
        $kit_id = (int) get_option('elementor_active_kit', 0);
        if ($kit_id > 0) {
            $settings = get_post_meta($kit_id, '_elementor_page_settings', true);
            if (is_array($settings)) {
                $colors = array_merge(
                    (array) ($settings['system_colors'] ?? []),
                    (array) ($settings['custom_colors'] ?? [])
                );
                $best_light = null;
                $best_light_lum = -1.0;
                $best_dark = null;
                $best_dark_lum = 2.0;
                foreach ($colors as $c) {
                    if (!is_array($c) || empty($c['color']) || !is_string($c['color'])) continue;
                    $id = strtolower((string) ($c['_id'] ?? ''));
                    $hex = strtoupper(trim($c['color']));
                    if (!preg_match('/^#[0-9A-F]{3}([0-9A-F]{3})?$/', $hex)) continue;
                    if (strlen($hex) === 4) {
                        $hex = '#' . $hex[1].$hex[1].$hex[2].$hex[2].$hex[3].$hex[3];
                    }
                    if (isset($map[$id])) $map[$id] = $hex;
                    if ($id === '80789f7') $map['light'] = $hex;
                    if ($id === '0ce0fb4') $map['white'] = $hex;
                    if ($id === '36b053a') $map['muted'] = $hex;
                    $lum = mad4b_a11y_rel_lum($hex);
                    if ($lum > $best_light_lum) { $best_light_lum = $lum; $best_light = $hex; }
                    if ($lum < $best_dark_lum) { $best_dark_lum = $lum; $best_dark = $hex; }
                }
                if ($best_light !== null && mad4b_a11y_rel_lum($map['white']) < 0.85) $map['white'] = $best_light;
                if ($best_dark !== null && mad4b_a11y_rel_lum($map['text']) > 0.25) $map['text'] = $best_dark;
            }
        }
        $cache = $map;
        return $cache;
    }
}

add_action('wp_head', static function (): void {
    if (get_option('mad4b_a11y_contrast_guard_v1', 'on') !== 'on') return;
    $kit = mad4b_a11y_brand_kit_colors();
    $bg_ref = $kit['light'];
    $link_aa = mad4b_a11y_darken_same_hue($kit['link'], $bg_ref, 4.60);
    $accent_aa = mad4b_a11y_darken_same_hue($kit['accent'], $bg_ref, 4.60);
    $muted_aa = mad4b_a11y_darken_same_hue($kit['muted'], $bg_ref, 4.60);
    $text_aa = mad4b_a11y_darken_same_hue($kit['text'], $bg_ref, 4.60);
    $css = ":root{--mad4b-aa-link:{$link_aa};--mad4b-aa-accent:{$accent_aa};--mad4b-aa-muted:{$muted_aa};--mad4b-aa-text:{$text_aa};--mad4b-aa-light:{$kit['white']}}"
         . "a.jet-listing-dynamic-link__link,a.jet-listing-dynamic-terms__link{color:var(--mad4b-aa-link)}"
         . ".elementor-element-4bb9a68 .jet-listing-dynamic-terms__link{color:var(--mad4b-aa-muted)}"
         . ".elementor-39895 .elementor-element-a5bdf01 .jet-listing-dynamic-terms__link,.elementor-39895 .elementor-element-b76e755 .jet-listing-dynamic-terms__link,.elementor-39900 .elementor-element-a5bdf01 .jet-listing-dynamic-terms__link,.elementor-39900 .elementor-element-b76e755 .jet-listing-dynamic-terms__link{color:var(--mad4b-aa-accent)}"
         . ".jet-checkboxes-list__button,.jet-checkboxes-list__label,.jet-radio-list__label,.jet-filter-label{color:var(--e-global-color-text,var(--mad4b-aa-text))}";
    echo '<style id="mad4b-a11y-contrast-v1" data-no-optimize="1">' . $css . '</style>' . "\n";
}, 99);

add_action('wp_footer', static function (): void {
    if (get_option('mad4b_a11y_contrast_guard_v1', 'on') !== 'on') return;
    $kit = mad4b_a11y_brand_kit_colors();
    $cfg = wp_json_encode([
        'darkText' => mad4b_a11y_darken_same_hue($kit['text'], $kit['white'], 4.60),
        'lightText' => $kit['white'],
        'primary' => $kit['primary'],
    ]);
    echo '<script id="mad4b-a11y-contrast-auto-v1" data-no-optimize="1">'
       . '(function(){'
       . "'use strict';"
       . 'var CFG=' . $cfg . ';'
       . 'var SEL="a,button,label,span,div,p,li,h1,h2,h3,h4,h5,h6,.jet-checkboxes-list__label,.jet-checkboxes-list__button,.jet-radio-list__label,.jet-filter-label,.mad4b-rate-facet-summary,.mad4b-rate-facet-summary__label,.mad4b-rate-facet-summary__value";'
       . 'var SKIP="script,style,noscript,svg,path,img,video,audio,canvas,iframe,input,select,textarea,option";'
       . 'function parseRGBA(s){'
       . '  var m=String(s||"").match(/rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,\s\/]+([\d.]+))?\s*\)/i);'
       . '  if(!m)return null;'
       . '  return {r:+m[1],g:+m[2],b:+m[3],a:m[4]===undefined?1:+m[4]};'
       . '}'
       . 'function hexToRGB(h){'
       . '  h=String(h||"").replace("#","");'
       . '  if(h.length===3)h=h[0]+h[0]+h[1]+h[1]+h[2]+h[2];'
       . '  if(h.length!==6)return null;'
       . '  return {r:parseInt(h.slice(0,2),16),g:parseInt(h.slice(2,4),16),b:parseInt(h.slice(4,6),16),a:1};'
       . '}'
       . 'function lum(c){'
       . '  var arr=[c.r/255,c.g/255,c.b/255].map(function(v){return v<=0.03928?v/12.92:Math.pow((v+0.055)/1.055,2.4);});'
       . '  return 0.2126*arr[0]+0.7152*arr[1]+0.0722*arr[2];'
       . '}'
       . 'function ratio(c1,c2){var l1=lum(c1),l2=lum(c2);return (Math.max(l1,l2)+0.05)/(Math.min(l1,l2)+0.05);}'
       . 'function blend(fg,bg){var a=fg.a;return {r:fg.r*a+bg.r*(1-a),g:fg.g*a+bg.g*(1-a),b:fg.b*a+bg.b*(1-a),a:1};}'
       . 'function rgbToHsl(c){'
       . '  var r=c.r/255,g=c.g/255,b=c.b/255,max=Math.max(r,g,b),min=Math.min(r,g,b),h=0,s=0,l=(max+min)/2;'
       . '  if(max!==min){var d=max-min;s=l>0.5?d/(2-max-min):d/(max+min);h=max===r?(g-b)/d+(g<b?6:0):max===g?(b-r)/d+2:(r-g)/d+4;h/=6;}'
       . '  return {h:h,s:s,l:l};'
       . '}'
       . 'function hslToRgb(h,s,l){'
       . '  function q(p,q,t){if(t<0)t+=1;if(t>1)t-=1;if(t<1/6)return p+(q-p)*6*t;if(t<1/2)return q;if(t<2/3)return p+(q-p)*(2/3-t)*6;return p;}'
       . '  if(s===0){var v=Math.round(l*255);return {r:v,g:v,b:v,a:1};}'
       . '  var qq=l<0.5?l*(1+s):l+s-l*s,pp=2*l-qq;'
       . '  return {r:Math.round(q(pp,qq,h+1/3)*255),g:Math.round(q(pp,qq,h)*255),b:Math.round(q(pp,qq,h-1/3)*255),a:1};'
       . '}'
       . 'function effectiveBg(el){'
       . '  var stack=[],cur=el;'
       . '  while(cur&&cur.nodeType===1){'
       . '    var cs=getComputedStyle(cur);'
       . '    if(cs.backgroundImage&&cs.backgroundImage!=="none"){var bc0=parseRGBA(cs.backgroundColor);if(!bc0||bc0.a<0.85)return null;}'
       . '    var bc=parseRGBA(cs.backgroundColor);'
       . '    if(bc&&bc.a>0){stack.push(bc);if(bc.a>=0.99)break;}'
       . '    cur=cur.parentElement;'
       . '  }'
       . '  var bg={r:255,g:255,b:255,a:1};'
       . '  for(var i=stack.length-1;i>=0;i--){bg=blend(stack[i],bg);}'
       . '  return bg;'
       . '}'
       . 'function hasDirectText(el){'
       . '  for(var i=0;i<el.childNodes.length;i++){var n=el.childNodes[i];if(n.nodeType===3&&n.nodeValue.trim().length>0)return true;}'
       . '  return false;'
       . '}'
       . 'function darkenSameHue(fg,bg,minR){'
       . '  var hsl=rgbToHsl(fg),cand=fg;'
       . '  for(var nl=hsl.l;nl>=0.04;nl-=0.02){cand=hslToRgb(hsl.h,hsl.s,nl);if(ratio(cand,bg)>=minR)return cand;}'
       . '  return hexToRGB(CFG.darkText)||cand;'
       . '}'
       . 'function scan(root){'
       . '  var nodes=(root||document).querySelectorAll(SEL);'
       . '  var scanned=0,fixed=0,samples=[];'
       . '  var lightRGB=hexToRGB(CFG.lightText)||{r:255,g:255,b:255,a:1};'
       . '  var darkRGB=hexToRGB(CFG.darkText)||{r:16,g:45,b:64,a:1};'
       . '  for(var i=0;i<nodes.length;i++){'
       . '    var el=nodes[i];'
       . '    if(el.dataset.mad4bContrastFixed==="1")continue;'
       . '    if(el.closest("#wpadminbar,[aria-hidden=\\"true\\"],.screen-reader-text"))continue;'
       . '    if(SKIP.indexOf(el.tagName.toLowerCase())!==-1)continue;'
       . '    if(!hasDirectText(el))continue;'
       . '    var r=el.getBoundingClientRect();'
       . '    if(r.width===0||r.height===0)continue;'
       . '    var cs=getComputedStyle(el);'
       . '    if(cs.visibility==="hidden"||cs.display==="none"||parseFloat(cs.opacity)<0.1)continue;'
       . '    var fg=parseRGBA(cs.color);if(!fg)continue;'
       . '    var bg=effectiveBg(el);if(!bg)continue;'
       . '    if(fg.a<1)fg=blend(fg,bg);'
       . '    var fs=parseFloat(cs.fontSize)||16,fw=parseInt(cs.fontWeight,10)||400;'
       . '    var minR=(fs>=24||(fs>=18.66&&fw>=700))?3.1:4.6;'
       . '    scanned++;'
       . '    var curR=ratio(fg,bg);'
       . '    if(curR>=minR)continue;'
       . '    var next=null;'
       . '    if(lum(bg)<0.35){'
       . '      next=ratio(lightRGB,bg)>=minR?lightRGB:{r:255,g:255,b:255,a:1};'
       . '    }else{'
       . '      var d=darkenSameHue(fg,bg,minR);'
       . '      next=ratio(d,bg)>=minR?d:darkRGB;'
       . '    }'
       . '    el.style.setProperty("color","rgb("+Math.round(next.r)+","+Math.round(next.g)+","+Math.round(next.b)+")","important");'
       . '    el.dataset.mad4bContrastFixed="1";'
       . '    fixed++;'
       . '    if(samples.length<12)samples.push({tag:el.tagName.toLowerCase(),cls:String(el.className||"").slice(0,80),before:Math.round(curR*100)/100,after:Math.round(ratio(next,bg)*100)/100});'
       . '  }'
       . '  window.__mad4bContrastReport={scanned:scanned,fixed:fixed,samples:samples};'
       . '}'
       . 'var timer=0;'
       . 'function schedule(){if(timer)return;timer=setTimeout(function(){timer=0;scan(document);},180);}'
       . 'if(window.requestIdleCallback)window.requestIdleCallback(function(){scan(document);},{timeout:1500});'
       . 'else window.addEventListener("load",function(){setTimeout(function(){scan(document);},150);});'
       . 'document.addEventListener("jet-filter-content-rendered",schedule);'
       . 'window.addEventListener("visitor-market:changed",schedule);'
       . 'var obs=new MutationObserver(function(muts){for(var i=0;i<muts.length;i++){if(muts[i].addedNodes&&muts[i].addedNodes.length){schedule();break;}}});'
       . 'if(document.body)obs.observe(document.body,{childList:true,subtree:true});'
       . '})();'
       . '</script>' . "\n";
}, 99);

add_action('template_redirect', static function (): void {
    if (defined('REST_REQUEST') && REST_REQUEST) return;
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') return;

    ob_start(static function (string $html): string {
        if ($html === '' || stripos($html, '<body') === false) return $html;
        $bpos = stripos($html, '<body');
        if ($bpos === false) return $html;

        $head = substr($html, 0, $bpos);
        $body = substr($html, $bpos);

        $lang = 'en';
        if (preg_match('#<html\b[^>]*\blang=[\'"]([a-zA-Z-]+)[\'"]#i', $head, $lm)) {
            $lang = $lm[1];
        }

        // Mask <script>, <style>, <template>, <noscript>
        $masks = [];
        $masked = preg_replace_callback(
            '#<(script|style|template|noscript)\b[^>]*>.*?</\1>#is',
            static function (array $m) use (&$masks): string {
                $k = '<!--MAD4B_A11Y_M_' . count($masks) . '-->';
                $masks[$k] = $m[0];
                return $k;
            },
            $body
        );
        if (!is_string($masked)) return $html;

        $links_fixed = 0;
        $btns_fixed = 0;
        $headings_fixed = 0;
        $inputs_fixed = 0;
        $iframes_fixed = 0;
        $noop_fixed = 0;
        $title_cache = [];

        // 1. Links: discernible name + rel="noopener noreferrer" on target="_blank"
        $res_links = preg_replace_callback(
            '#<a\b([^>]*)>(.*?)</a>#is',
            static function (array $m) use (&$links_fixed, &$noop_fixed, &$title_cache, $lang): string {
                $attrs = $m[1];
                $inner = $m[2];
                $changed = false;

                // Ensure rel="noopener noreferrer" for target="_blank"
                if (preg_match('#\btarget=[\'"]_blank[\'"]#i', $attrs)) {
                    if (preg_match('#\brel=[\'"]([^\'"]*)[\'"]#i', $attrs, $rm)) {
                        $rel = strtolower($rm[1]);
                        if (!str_contains($rel, 'noopener') && !str_contains($rel, 'noreferrer')) {
                            $new_rel = trim($rm[1] . ' noopener noreferrer');
                            $attrs = str_replace($rm[0], 'rel="' . esc_attr($new_rel) . '"', $attrs);
                            $noop_fixed++;
                            $changed = true;
                        }
                    } else {
                        $attrs .= ' rel="noopener noreferrer"';
                        $noop_fixed++;
                        $changed = true;
                    }
                }

                // Discernible name check
                $has_name = preg_match('#\b(?:aria-label|aria-labelledby)=#i', $attrs)
                    || (preg_match('#\btitle=[\'"]([^\'"]+)[\'"]#i', $attrs, $tm) && trim($tm[1]) !== '');
                if (!$has_name) {
                    $inner_no_svg = preg_replace('#<svg\b[^>]*>.*?</svg>#is', '', $inner);
                    $text = trim(html_entity_decode(strip_tags(is_string($inner_no_svg) ? $inner_no_svg : $inner), ENT_QUOTES, 'UTF-8'));
                    $has_img_alt = preg_match('#<img\b[^>]*\balt=[\'"]([^\'"]+)[\'"]#i', $inner, $am) && trim($am[1]) !== '';
                    if ($text === '' && !$has_img_alt) {
                        $label = '';
                        $extra_role = '';
                        if (str_contains($attrs, 'jet-add-to-store')) {
                            $post_id = preg_match('#\bdata-post=[\'"](\d+)[\'"]#i', $attrs, $pm) ? (int) $pm[1] : 0;
                            $store = preg_match('#\bdata-store=[\'"]([^\'"]+)[\'"]#i', $attrs, $sm) ? trim($sm[1]) : 'favourites';
                            if ($post_id > 0) {
                                if (!array_key_exists($post_id, $title_cache)) {
                                    $t = html_entity_decode((string) get_the_title($post_id), ENT_QUOTES, 'UTF-8');
                                    $title_cache[$post_id] = trim(wp_strip_all_tags($t));
                                }
                                $label = mad4b_a11y_store_label($title_cache[$post_id], $store, $lang);
                            } else {
                                $label = mad4b_a11y_store_label('', $store, $lang);
                            }
                            if (!preg_match('#\brole=#i', $attrs)) $extra_role = ' role="button"';
                        } elseif (preg_match('#\bhref=[\'"]([^\'"]+)[\'"]#i', $attrs, $hm)) {
                            $href = trim($hm[1]);
                            if ($href !== '' && $href !== '#') {
                                $slug = trim((string) wp_parse_url($href, PHP_URL_PATH), '/');
                                if ($slug !== '') {
                                    $parts = explode('/', $slug);
                                    $label = ucwords(str_replace(['-', '_'], ' ', (string) end($parts)));
                                }
                            }
                        }
                        if ($label !== '') {
                            $attrs .= ' aria-label="' . esc_attr($label) . '"' . $extra_role;
                            $links_fixed++;
                            $changed = true;
                        }
                    }
                }
                return $changed ? ('<a' . $attrs . '>' . $inner . '</a>') : $m[0];
            },
            $masked
        );
        if (is_string($res_links)) $masked = $res_links;

        // 2. Empty <button> fallback label
        $res_btns = preg_replace_callback(
            '#<button\b([^>]*)>(.*?)</button>#is',
            static function (array $m) use (&$btns_fixed): string {
                $attrs = $m[1];
                $inner = $m[2];
                if (preg_match('#\b(?:aria-label|aria-labelledby)=#i', $attrs)) return $m[0];
                if (preg_match('#\btitle=[\'"]([^\'"]+)[\'"]#i', $attrs, $tm) && trim($tm[1]) !== '') return $m[0];
                $inner_no_svg = preg_replace('#<svg\b[^>]*>.*?</svg>#is', '', $inner);
                $text = trim(html_entity_decode(strip_tags(is_string($inner_no_svg) ? $inner_no_svg : $inner), ENT_QUOTES, 'UTF-8'));
                if ($text !== '') return $m[0];
                $label = 'Action';
                if (preg_match('#\bclass=[\'"]([^\'"]+)[\'"]#i', $attrs, $cm)) {
                    $c = strtolower($cm[1]);
                    if (str_contains($c, 'close')) $label = 'Close';
                    elseif (str_contains($c, 'search')) $label = 'Search';
                    elseif (str_contains($c, 'menu') || str_contains($c, 'toggle')) $label = 'Toggle menu';
                    elseif (str_contains($c, 'prev')) $label = 'Previous';
                    elseif (str_contains($c, 'next')) $label = 'Next';
                }
                $btns_fixed++;
                return '<button' . $attrs . ' aria-label="' . esc_attr($label) . '">' . $inner . '</button>';
            },
            $masked
        );
        if (is_string($res_btns)) $masked = $res_btns;

        // 3. Unlabeled form controls (<input>, <select>, <textarea>)
        $label_ids = [];
        if (preg_match_all('#<label\b[^>]*\bfor=[\'"]([^\'"]+)[\'"]#i', $masked, $lmatches)) {
            foreach ($lmatches[1] as $lid) $label_ids[$lid] = true;
        }
        $res_in = preg_replace_callback(
            '#<(input|select|textarea)\b([^>]*)>#i',
            static function (array $m) use (&$inputs_fixed, $label_ids): string {
                $tag = strtolower($m[1]);
                $attrs = $m[2];
                if ($tag === 'input' && preg_match('#\btype=[\'"](?:hidden|submit|button|reset|image)[\'"]#i', $attrs)) {
                    return $m[0];
                }
                if (preg_match('#\b(?:aria-label|aria-labelledby|title)=#i', $attrs)) return $m[0];
                if (preg_match('#\bid=[\'"]([^\'"]+)[\'"]#i', $attrs, $im) && isset($label_ids[$im[1]])) {
                    return $m[0];
                }
                $lbl = '';
                if (preg_match('#\bplaceholder=[\'"]([^\'"]+)[\'"]#i', $attrs, $pm) && trim($pm[1]) !== '') {
                    $lbl = trim(html_entity_decode($pm[1], ENT_QUOTES, 'UTF-8'));
                } elseif (preg_match('#\bname=[\'"]([^\'"]+)[\'"]#i', $attrs, $nm) && trim($nm[1]) !== '') {
                    $lbl = ucwords(str_replace(['_', '-', '[', ']'], ' ', trim($nm[1])));
                    $lbl = trim((string) preg_replace('#\s+#', ' ', $lbl));
                }
                if ($lbl === '') $lbl = ucfirst($tag);
                $inputs_fixed++;
                $self_close = str_ends_with(rtrim($attrs), '/') ? ' /' : '';
                $attrs_clean = $self_close ? rtrim(substr(rtrim($attrs), 0, -1)) : $attrs;
                return '<' . $m[1] . $attrs_clean . ' aria-label="' . esc_attr($lbl) . '"' . $self_close . '>';
            },
            $masked
        );
        if (is_string($res_in)) $masked = $res_in;

        // 4. Untitled <iframe>
        $res_if = preg_replace_callback(
            '#<iframe\b([^>]*)>#i',
            static function (array $m) use (&$iframes_fixed): string {
                $attrs = $m[1];
                if (preg_match('#\btitle=[\'"][^\'"]+[\'"]#i', $attrs)) return $m[0];
                $t = 'Embedded content';
                if (preg_match('#\bsrc=[\'"]([^\'"]+)[\'"]#i', $attrs, $sm)) {
                    $h = (string) wp_parse_url($sm[1], PHP_URL_HOST);
                    if ($h !== '') $t = 'Embedded content from ' . $h;
                }
                $iframes_fixed++;
                return '<iframe' . $attrs . ' title="' . esc_attr($t) . '">';
            },
            $masked
        );
        if (is_string($res_if)) $masked = $res_if;

        // 5. Fix sequentially-descending heading order non-destructively via ARIA role="heading" aria-level
        $prev_level = 0;
        $res_h = preg_replace_callback(
            '#<(h[1-6])\b([^>]*)>#i',
            static function (array $m) use (&$prev_level, &$headings_fixed): string {
                $tag = $m[1];
                $attrs = $m[2];
                $level = (int) substr($tag, 1);
                if (preg_match('#\baria-level=[\'"](\d)[\'"]#i', $attrs, $alm)) {
                    $prev_level = (int) $alm[1];
                    return $m[0];
                }
                if ($prev_level === 0) {
                    $prev_level = $level;
                    return $m[0];
                }
                if ($level > $prev_level + 1) {
                    $expected = $prev_level + 1;
                    $prev_level = $expected;
                    $headings_fixed++;
                    $role = preg_match('#\brole=#i', $attrs) ? '' : ' role="heading"';
                    return '<' . $tag . $attrs . $role . ' aria-level="' . $expected . '">';
                }
                $prev_level = $level;
                return $m[0];
            },
            $masked
        );
        if (is_string($res_h)) $masked = $res_h;

        if ($masks) $masked = strtr($masked, $masks);

        if (!headers_sent()) {
            header('X-MAD4B-A11y-Guard: v1.3;contrast=aa-same-hue;links=' . $links_fixed . ';btns=' . $btns_fixed . ';headings=' . $headings_fixed . ';inputs=' . $inputs_fixed . ';iframes=' . $iframes_fixed . ';noop=' . $noop_fixed, true);
        }
        return $head . $masked;
    });
}, 0);
