<?php
/**
 * Plugin Name: MAD4B — Tour Above-the-Fold First Paint
 * Version: 1.2.0
 * Description: Inline minimal, site-configured first-paint layout before delayed Elementor CSS; preserve native hydrated styles.
 */
defined('ABSPATH') || exit;

$mad4b_ctx = dirname(__DIR__, 2) . '/includes/class-mad4b-site-runtime-context.php';
if (is_readable($mad4b_ctx)) {
    require_once $mad4b_ctx;
}

add_action('wp_head', static function (): void {
    if (!is_singular('tours-and-activities') || is_admin() || is_preview() ||
        !class_exists('MAD4B_SCP_Site_Profile')) {
        return;
    }
    $profile = MAD4B_SCP_Site_Profile::status();
    if (empty($profile['origin_match']) || empty($profile['environment_match']) ||
        empty($profile['deployment_binding_match']) ||
        ($profile['environment'] ?? null) !== 'production') {
        return;
    }
    $config = get_option('mad4b_tour_first_paint_config', []);
    if (!is_array($config) || empty($config['enabled'])) {
        return;
    }
    $css = isset($config['css']) && is_string($config['css']) ? trim($config['css']) : '';
    if ($css === '') {
        return;
    }
    $en_id = isset($config['en_template_id']) ? (int) $config['en_template_id'] : 0;
    $es_id = isset($config['es_template_id']) ? (int) $config['es_template_id'] : $en_id;
    $en_link = $en_id > 0 ? 'elementor-post-' . $en_id . '-css' : '';
    $es_link = $es_id > 0 ? 'elementor-post-' . $es_id . '-css' : $en_link;
    if ($en_link !== '') :
        ?>
<script id="mad4b-tour-css-readiness">
(function(d){
 var root=d.documentElement;
 var target=(root.lang||'').toLowerCase().indexOf('es')===0
  ? <?php echo wp_json_encode($es_link); ?> : <?php echo wp_json_encode($en_link); ?>;
 root.classList.add('mad4b-tour-css-awaiting');
 d.addEventListener('load',function(ev){
  if(ev.target && ev.target.tagName==='LINK' && ev.target.id===target)
   root.classList.remove('mad4b-tour-css-awaiting');
 },true);
})(document);
</script>
        <?php
    endif;
    echo '<style id="mad4b-tour-first-paint-v1" data-no-optimize="1">' . $css . '</style>' . "\n";
}, 1);
