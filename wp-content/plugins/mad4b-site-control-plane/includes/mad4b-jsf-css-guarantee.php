<?php
/* Plugin Name: MAD4B JetSmartFilters CSS Guarantee
 * Description: Natively enqueues JetSmartFilters registered stylesheet in <head> on archive and taxonomy pages so popup/drawer filters never miss their CSS.
 * Version: 1.1.0 */
defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', static function (): void {
	if (is_admin() || is_feed()) {
		return;
	}
	if (!wp_style_is('jet-smart-filters', 'registered') || wp_style_is('jet-smart-filters', 'enqueued')) {
		return;
	}
	$should = is_post_type_archive() || is_tax() || is_search();
	if (!$should && is_singular()) {
		$post = get_queried_object();
		if ($post instanceof WP_Post) {
			$has_content = is_string($post->post_content) && strpos($post->post_content, 'jet-smart-filters') !== false;
			if ($has_content) {
				$should = true;
			} else {
				$el = get_post_meta($post->ID, '_elementor_data', true);
				if (is_string($el) && strpos($el, 'jet-smart-filters-') !== false) {
					$should = true;
				}
			}
		}
	}
	if ($should) {
		wp_enqueue_style('jet-smart-filters');
	}
}, 20);
