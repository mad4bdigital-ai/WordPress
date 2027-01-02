<?php
/**
 * Plugin Name: MAD4B Below-the-Fold Lazy Listing Grids & Skeleton Loader
 * Description: Converts below-the-fold non-navigation, non-interactive-consumer JetEngine listing grids across all public frontend pages (front page, archives, taxonomies, singulars) to native lazy_load with a fixed-height, GPU-friendly skeleton placeholder while preserving native SSR for navigation menus and interactive Tour Journey/Highlights destination groups.
 * Version: 1.6.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Below_Fold_Lazy_Grids_V1', false)) {
    final class MAD4B_Below_Fold_Lazy_Grids_V1 {
        public const VERSION = '1.6.0';
        public const OPTION = 'mad4b_perf_lazy_grids_v1';

        private static int $non_nav_rendered = 0;

        /** @return array{enabled:bool,ssr_first:int,offset_px:int,min_height_px:int} */
        public static function config(): array {
            $raw = function_exists('get_option') ? get_option(self::OPTION, []) : [];
            $cfg = is_array($raw) ? $raw : [];
            return [
                'enabled'       => !array_key_exists('enabled', $cfg) || (bool) $cfg['enabled'],
                'ssr_first'     => isset($cfg['ssr_first']) ? max(1, (int) $cfg['ssr_first']) : 3,
                'offset_px'     => isset($cfg['offset_px']) ? max(0, (int) $cfg['offset_px']) : 450,
                'min_height_px' => isset($cfg['min_height_px']) ? max(120, (int) $cfg['min_height_px']) : 300,
            ];
        }

        private static function is_eligible_request(): bool {
            if (is_admin() || is_feed() || is_preview() || is_customize_preview() || is_404() || is_search()) {
                return false;
            }
            if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (function_exists('wp_doing_cron') && wp_doing_cron())) {
                return false;
            }
            if (defined('REST_REQUEST') && REST_REQUEST) {
                return false;
            }
            if (!empty($_GET['elementor-preview']) || !empty($_GET['jet_engine_action'])) {
                return false;
            }
            if ((function_exists('is_cart') && is_cart())
                || (function_exists('is_checkout') && is_checkout())
                || (function_exists('is_account_page') && is_account_page())) {
                return false;
            }
            return (function_exists('is_front_page') && is_front_page())
                || (function_exists('is_home') && is_home())
                || (function_exists('is_singular') && is_singular())
                || (function_exists('is_archive') && is_archive())
                || (function_exists('is_tax') && is_tax());
        }

        /**
         * Dynamic semantic guard: preserve SSR for interactive JS consumers
         * that require .jet-listing-grid__items in the initial DOM (e.g., Tour
         * Highlights / Journey Discovery destination groups). Zero hardcoded IDs.
         */
        public static function requires_native_ssr($settings): bool {
            if (function_exists('mad4b_nav_grid_requires_native_ssr') && mad4b_nav_grid_requires_native_ssr($settings)) {
                return true;
            }
            if (class_exists('MAD4B_Company_Adaptive_Listing_Policy_V1', false)
                && method_exists('MAD4B_Company_Adaptive_Listing_Policy_V1', 'parent_context')
                && MAD4B_Company_Adaptive_Listing_Policy_V1::parent_context()) {
                return true;
            }
            if (function_exists('jet_engine')) {
                $je = jet_engine();
                $je_data = is_object($je) ? ($je->listings->data ?? null) : null;
                if (is_object($je_data) && method_exists($je_data, 'get_current_object')) {
                    $je_obj = $je_data->get_current_object();
                    $je_qid = (int) get_queried_object_id();
                    if ($je_obj instanceof WP_Post && (int) $je_obj->ID > 0 && (int) $je_obj->ID !== $je_qid) {
                        return true;
                    }
                    if ($je_obj instanceof WP_Term && (int) $je_obj->term_id > 0 && (int) $je_obj->term_id !== $je_qid) {
                        return true;
                    }
                }
            }
            if (class_exists('MAD4B_Tour_Highlights_V1', false)
                && method_exists('MAD4B_Tour_Highlights_V1', 'is_inside_related_group')
                && MAD4B_Tour_Highlights_V1::is_inside_related_group()) {
                return true;
            }
            if (is_array($settings)) {
                $cls = trim((string) ($settings['_css_classes'] ?? '') . ' ' . (string) ($settings['css_classes'] ?? ''));
                if ($cls !== '' && (str_contains($cls, 'tour-place-') || str_contains($cls, 'tour-journey-') || str_contains($cls, 'booking-component-'))) {
                    return true;
                }
                $listing_id = absint($settings['lisitng_id'] ?? 0);
                if ($listing_id > 0 && (string) get_post_meta($listing_id, '_mad4b_secondary_lazy_mode', true) === 'off') {
                    return true;
                }
            }
            return false;
        }

        public static function filter_is_lazy_load($is_lazy, $settings) {
            // Preserve SSR for navigation menus and interactive Journey/Highlights groups
            if (self::requires_native_ssr($settings)) {
                return false;
            }
            $cfg = self::config();
            if (!$cfg['enabled'] || !self::is_eligible_request()) {
                return $is_lazy;
            }
            if (class_exists('MAD4B_SCP_Grid_Policy',false)) {
                $decision = MAD4B_SCP_Grid_Policy::decide($is_lazy, $settings);
                if ($decision !== null) return $decision;
            }
            if ($is_lazy) {
                return true;
            }
            self::$non_nav_rendered++;
            if (self::$non_nav_rendered <= $cfg['ssr_first']) {
                return false;
            }
            return true;
        }

        public static function filter_lazy_load_options($options, $settings) {
            $cfg = self::config();
            if (!$cfg['enabled'] || !is_array($options) || !self::is_eligible_request() || self::requires_native_ssr($settings)) {
                return $options;
            }
            if (empty($options['offset']) || $options['offset'] === '0px') {
                $options['offset'] = $cfg['offset_px'] . 'px';
            }
            return $options;
        }

        private const MODE = 'mad4b_grid_skeleton_mode';
        private const MODES = [
            'cards' => 'Shape-first cards',
            'progressive' => 'Progressive reveal',
            'stages' => 'Loading stages',
            'calm' => 'Quiet outline',
            'native' => 'JetEngine default',
        ];

        public static function sanitize_mode($value): string {
            return is_string($value) && isset(self::MODES[$value]) ? $value : 'progressive';
        }

        public static function settings(): void {
            register_setting('reading', self::MODE, [
                'type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_mode'],
                'default' => 'progressive',
            ]);
            add_settings_field(self::MODE, 'MAD4B · Skeleton loading', static function () {
                $mode = self::sanitize_mode(get_option(self::MODE, 'progressive'));
                echo '<select name="' . esc_attr(self::MODE) . '">';
                foreach (self::MODES as $id => $label) {
                    echo '<option value="' . esc_attr($id) . '"' . selected($mode, $id, false) . '>' . esc_html($label) . '</option>';
                }
                echo '</select>';
            }, 'reading');
        }

        public static function refresh_grids(): void {
            if (is_callable(['MAD4B_Page_Dependency_Cache', 'invalidate'])) {
                $deps = ['presentation:lazy_grids'];
                $result = MAD4B_Page_Dependency_Cache::invalidate($deps, 'grid_settings');
                do_action('mad4b_grid_cache_refresh_result', $result, $deps);
            }
        }

        public static function register_dependency(): void {
            if (self::is_eligible_request() && is_callable(['MAD4B_Page_Dependency_Cache', 'depend'])) {
                MAD4B_Page_Dependency_Cache::depend('presentation:lazy_grids');
            }
        }

        public static function emit_skeleton_css(): void {
            $cfg = self::config();
            if (!$cfg['enabled'] || !self::is_eligible_request()) return;
            $mode = self::sanitize_mode(get_option(self::MODE, 'progressive'));
            if ($mode === 'native') return;
            echo '<style id="mad4b-lazy-grid-skeleton-v1" data-mode="' . esc_attr($mode) . '">';
            if ($mode === 'progressive') {
                echo '.jet-listing-grid--lazy-load-completed img.mad4b-grid-pending{background:color-mix(in srgb,currentColor 9%,transparent)}'
                    . '@media(prefers-reduced-motion:no-preference){.jet-listing-grid--lazy-load-completed .jet-listing-grid__item,.jet-listing-grid--lazy-load-completed img.mad4b-grid-ready{animation:mad4bReveal .24s ease-out}}'
                    . '@keyframes mad4bReveal{from{opacity:.65}to{opacity:1}}';
            }
            echo '</style>';
        }

        public static function render_loader_script(): void {
            if (!self::config()['enabled'] || !self::is_eligible_request()) return;
            $mode = self::sanitize_mode(get_option(self::MODE, 'progressive'));
            if ($mode === 'progressive') {
                echo <<<'HTML'
<script id="mad4b-grid-reveal">
(() => {
    if (!window.MutationObserver) return;
    const pending = 'mad4b-grid-pending', ready = 'mad4b-grid-ready';
    function settle(img) {
        img.classList.remove(pending);
        img.classList.toggle(ready, img.complete && img.naturalWidth > 0);
    }
    function track(img) {
        if (img.complete) { if (img.classList.contains(pending)) settle(img); return; }
        img.classList.remove(ready);
        img.classList.add(pending);
    }
    const grids = document.querySelectorAll('.jet-listing-grid--lazy-load,.jet-listing-grid--lazy-load-completed');
    if (!grids.length) return;
    const obs = new MutationObserver(records => {
        for (const r of records) {
            if (r.type === 'attributes' && r.target.tagName === 'IMG') track(r.target);
            for (const n of r.addedNodes) {
                if (n.nodeType !== 1) continue;
                if (n.tagName === 'IMG') track(n);
                else n.querySelectorAll('img').forEach(track);
            }
        }
    });
    const attach = grid => {
        if (grid.dataset.mad4bRevealInit) return;
        grid.dataset.mad4bRevealInit = '1';
        const finish = e => { if (e.target.tagName === 'IMG') settle(e.target); };
        grid.addEventListener('load',finish,true);
        grid.addEventListener('error',finish,true);
        grid.querySelectorAll('img').forEach(track);
        obs.observe(grid,{subtree:true,childList:true,attributes:true,attributeFilter:['src','srcset']});
    };
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver(entries => {
            for (const e of entries) {
                if (e.isIntersecting) { attach(e.target); io.unobserve(e.target); }
            }
        }, {rootMargin:'500px 0px'});
        for (const g of grids) io.observe(g);
    } else {
        for (const g of grids) attach(g);
    }
})();
</script>
HTML;
                return;
            }
            if ($mode !== 'stages') return;
            $labels = [
                'en'=>['Loading sections','Images pending'],
                'ar'=>['جارٍ تحميل الأقسام','صور قيد التحميل'],
                'es'=>['Cargando secciones','Imágenes pendientes'],
                'fr'=>['Chargement des sections','Images en attente'],
                'de'=>['Abschnitte werden geladen','Ausstehende Bilder'],
                'it'=>['Caricamento sezioni','Immagini in attesa'],
            ];
            $lang = apply_filters('wpml_current_language', substr(get_locale(), 0, 2));
            echo '<script id="mad4b-grid-stages">(';
            ?>
function(labels) {
    const grids = new Set(document.querySelectorAll('.jet-listing-grid--lazy-load,.jet-listing-grid--lazy-load-completed'));
    if (!grids.size || !window.IntersectionObserver || !window.MutationObserver) return;
    const visible = new Set();
    const status = document.createElement('span');
    status.setAttribute('role','status');
    status.style.cssText='position:fixed;inset-inline-end:1rem;bottom:1rem;z-index:100;background:Canvas;color:CanvasText;border:1px solid currentColor;border-radius:.5rem;padding:.5em .8em;pointer-events:none';
    let frame = 0;
    function update() {
        frame = 0;
        let pending = 0, first = null;
        const images = new Set();
        for (const g of visible) {
            if (!g.isConnected) { visible.delete(g); continue; }
            if (g.matches('.jet-listing-grid--lazy-load.jet-listing-grid-loading') &&
                !g.querySelector('.jet-listing-grid__item,.jet-listing-not-found,.jet-listing-grid__error')) {
                pending++;
                first ||= g;
            } else {
                for (const img of g.querySelectorAll('img[src],img[srcset]')) {
                    if (!img.complete && img.getClientRects().length && img.loading !== 'lazy') {
                        images.add(img);
                        first ||= g;
                    }
                }
            }
        }
        if (!first) { status.remove(); return; }
        const msg = [pending && labels[0]+' · '+pending, images.size && labels[1]+' · '+images.size].filter(Boolean).join(' / ');
        if (status.textContent !== msg) status.textContent = msg;
        if (!status.isConnected) document.body.append(status);
    }
    function queue(){ if (!frame) frame = requestAnimationFrame(update); }
    const view = new IntersectionObserver(entries => {
        for (const e of entries) e.isIntersecting ? visible.add(e.target) : visible.delete(e.target);
        queue();
    });
    const changes = new MutationObserver(queue);
    for (const g of grids) {
        view.observe(g);
        changes.observe(g,{attributes:true,attributeFilter:['class','src','srcset'],childList:true,subtree:true});
        g.addEventListener('load',queue,true);
        g.addEventListener('error',queue,true);
    }
    window.addEventListener('pageshow',queue);
}
            <?php
            echo ')(' . wp_json_encode($labels[$lang] ?? $labels['en'], JSON_HEX_TAG) . ');</script>';
        }

        public static function boot(): void {
            add_action('wp_head', [__CLASS__, 'register_dependency'], 5);
            add_action('admin_init', [__CLASS__, 'settings']);
            add_action('wp_footer', [__CLASS__, 'render_loader_script'], 99);
            foreach ([self::MODE, self::OPTION] as $option) {
                foreach (['add_option_', 'update_option_', 'delete_option_'] as $prefix) {
                    add_action($prefix . $option, [__CLASS__, 'refresh_grids'], 10, 0);
                }
            }
            // Run at priority 1002 so it applies after secondary-listing-delivery-guard (1000)
            // while explicitly preserving navigation SSR guard (1001).
            add_filter('jet-engine/listing/grid/is_lazy_load', [__CLASS__, 'filter_is_lazy_load'], 1002, 2);
            add_filter('jet-engine/listing/grid/lazy-load/options', [__CLASS__, 'filter_lazy_load_options'], 1002, 2);
            add_action('wp_head', [__CLASS__, 'emit_skeleton_css'], 6);
        }
    }

    MAD4B_Below_Fold_Lazy_Grids_V1::boot();
}


if (is_readable(__DIR__.'/mad4b-grid-shapes.php')) require_once __DIR__.'/mad4b-grid-shapes.php';
