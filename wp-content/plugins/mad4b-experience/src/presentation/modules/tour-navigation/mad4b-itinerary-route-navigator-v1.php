<?php
/**
 * Plugin Name: MAD4B Itinerary Route Navigator
 * Description: Accessible route links over original JetTabs/JetAccordion/JetEngine cards, with program/tour isolation.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Itinerary_Route_Navigator_V1', false)) {
final class MAD4B_Itinerary_Route_Navigator_V1 {
    private const SHORTCODE = 'mad4b_itinerary_route';
    public static function init(): void {
        static $booted=false;
        if($booted)return;
        $booted=true;
        // Native Elementor widget (content/style controls and Dynamic Tags).
        // Keep the shortcode as an inert migration fallback for older templates.
        add_shortcode(self::SHORTCODE, [self::class, 'render']);
        add_action('elementor/widgets/register', [self::class, 'register_widget'], 35);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue'], 32);
    }
    public static function register_widget($manager): void {
        if (!is_object($manager) || !method_exists($manager,'register')) return;
        // Elementor may start widget registration before its Widget_Base has
        // been autoloaded, notably in WP-CLI and Elementor's editor. Avoid
        // permanently marking our widget file included in that state.
        if (!class_exists('\\Elementor\\Widget_Base')) return;
        if (!class_exists('MAD4B_Elementor_Itinerary_Route_Widget_V1',false)) {
            $path=__DIR__.'/mad4b-itinerary-route-elementor-widget-v1.php';
            if(!is_readable($path))return;
            require $path;
        }
        if (class_exists('MAD4B_Elementor_Itinerary_Route_Widget_V1',false)) {
            $manager->register(new MAD4B_Elementor_Itinerary_Route_Widget_V1());
        }
    }
    public static function enqueue(): void {
        if(!function_exists('mad4b_native_navigation_asset_v1'))return;
        $css=mad4b_native_navigation_asset_v1('mad4b-itinerary-route-v1-2-20261112.css');
        $js=mad4b_native_navigation_asset_v1('mad4b-itinerary-route-v1-3-20261112.js');
        if(!$css||!$js)return;
        // Elementor get_style_depends()/get_script_depends() need registered
        // handles even inside a template editor and a nested Program tab.
        wp_register_style('mad4b-itinerary-route', $css['url'], [], '1.2.0');
        wp_register_script('mad4b-itinerary-route', $js['url'], [], '1.3.0', true);
        if (is_singular('tours-and-activities') || is_preview()) {
            wp_enqueue_style('mad4b-itinerary-route');
            wp_enqueue_script('mad4b-itinerary-route');
        }
    }
    public static function render($atts = []): string {
        $atts = shortcode_atts([
            'context'=>'tour','heading_text'=>'','hint_text'=>'',
            'day_text'=>'','stage_text'=>''
        ], (array)$atts, self::SHORTCODE);
        $context = (string)$atts['context'];
        if (!in_array($context, ['tour','program'], true)) return '';
        $tour = (int) get_queried_object_id();
        if (!$tour || get_post_type($tour)!=='tours-and-activities') {
            $tour = (int) get_the_ID();
        }
        if (!$tour || get_post_type($tour)!=='tours-and-activities') return '';
        $canonical = (int)apply_filters('wpml_object_id', $tour, 'tours-and-activities', false, 'en') ?: $tour;
        $mode = (string)get_post_meta($canonical,'tour_mode',true);
        $isCruise = $mode==='cruise_tour';
        $hasPrograms = false;
        if ($isCruise && class_exists('MAD4B_Nile_Program_Itinerary_Bridge_V1',false)) {
            // Follow exactly the public JetTabs visibility contract.
            // Programs become the itinerary source for Cruise + Property
            // with verified linked Programs. Without a Property, the Tour's
            // own itinerary remains authoritative; never suppress it.
            $state = MAD4B_Nile_Program_Itinerary_Bridge_V1::audit($tour);
            $hasPrograms = !empty($state['prefer_program']);
        }
        // One navigator per actual itinerary display: Tour repeater OR
        // an independently rendered Program taxonomy term inside JetTabs.
        if ($context==='tour' && $isCruise && $hasPrograms) return '';
        if ($context==='program' && (!$isCruise || !$hasPrograms)) return '';
        $unit = 'day';
        if ($context==='tour' && class_exists('MAD4B_Gallery_Stage_Policy_V1',false)
            && MAD4B_Gallery_Stage_Policy_V1::enabled($canonical)) {
            $unit = 'stage';
        }
        $locale = (string)apply_filters('wpml_current_language','en');
        if (!in_array($locale,['ar','en','es','fr','it','de'],true)) $locale='en';
        $labels = [
          'en'=>['Route','Explore the journey','Day','Stop','Scroll to see more'],
          'ar'=>['المسار','استكشف مسار الرحلة','اليوم','المحطة','اسحب لاستكشاف باقي المراحل'],
          'es'=>['Ruta','Explora el itinerario','Día','Parada','Desliza para ver más'],
          'fr'=>['Parcours','Explorez votre itinéraire','Jour','Étape','Faire défiler pour voir plus'],
          'de'=>['Reiseroute','Entdecken Sie den Reiseverlauf','Tag','Stopp','Für weitere Stationen scrollen'],
          'it'=>['Percorso','Esplora l’itinerario','Giorno','Tappa','Scorri per vedere tutte le tappe'],
        ][$locale];
        // Content controls accept native Elementor Dynamic Tags. Fallback to
        // translated defaults for empty values, without copying Tour/Program rows.
        foreach (['heading_text'=>0,'hint_text'=>4,'day_text'=>2,'stage_text'=>3] as $setting=>$labelIndex) {
            $value=trim((string)($atts[$setting]??''));
            if ($value!=='') $labels[$labelIndex]=sanitize_text_field($value);
        }
        return '<nav class="mad4b-itinerary-route" hidden'
          . ' data-mad4b-itinerary-route="1"'
          . ' data-route-context="'.esc_attr($context).'"'
          . ' data-route-unit="'.esc_attr($unit).'"'
          . ' data-route-day-label="'.esc_attr($labels[2]).'"'
          . ' data-route-stage-label="'.esc_attr($labels[3]).'"'
          . ' aria-label="'.esc_attr($labels[1]).'">'
          . '<div class="mad4b-itinerary-route__header">'
          . '<span class="mad4b-itinerary-route__eyebrow">'.esc_html($labels[0]).'</span>'
          . '<span class="mad4b-itinerary-route__hint">'.esc_html($labels[4]).'</span>'
          . '</div><ol class="mad4b-itinerary-route__steps"></ol></nav>';
    }
}}
MAD4B_Itinerary_Route_Navigator_V1::init();
