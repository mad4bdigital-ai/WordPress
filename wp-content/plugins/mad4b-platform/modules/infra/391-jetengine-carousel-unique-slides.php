<?php
/**
 * Plugin Name: JetEngine Carousel — Unique Slides
 * Description: Preserve JetEngine carousels while preventing loop-generated duplicate slides on every listing grid.
 * Version: 1.0.0
 */
add_action('wp_print_footer_scripts', static function () {
    $js = <<<'JS'
(function () {
  if (!window.JetPlugins || !JetPlugins.hooks || typeof JetPlugins.hooks.addFilter !== 'function') return;
  JetPlugins.hooks.addFilter('jet-engine.listing-grid.slider.swiper.options', 'mad4b/unique-carousel-slides', function (options) {
    options.loop = false;
    options.infinite = false;
    options.loopAddBlankSlides = false;
    options.loopFillGroupWithBlank = false;
    return options;
  });
  JetPlugins.hooks.addFilter('jet-engine.listing-grid.slider.slick.options', 'mad4b/unique-carousel-slides', function (options) {
    options.infinite = false;
    return options;
  });
})();
JS;
    echo '<script id="mad4b-jetengine-unique-carousel">' . $js . '</script>' . "\n";
}, 1);
