<?php
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Widget_Unit_Quickview_Modal', false)) {
	class MAD4B_Widget_Unit_Quickview_Modal extends \Elementor\Widget_Base {
		public function get_name() { return 'mad4b-unit-quickview-modal'; }
		public function get_title() { return __('MAD4B · Unit Quick View Card', 'mad4b'); }
		public function get_icon() { return 'eicon-preview-medium'; }
		public function get_categories() { return ['general']; }

		protected function register_controls(): void {
			$this->start_controls_section('section_content', [
				'label' => __('Content', 'mad4b'),
			]);
			$this->add_control('kicker_text', [
				'label' => __('Kicker Label', 'mad4b'),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => __('Room & cabin details', 'mad4b'),
			]);
			$this->add_control('cta_text', [
				'label' => __('CTA Button Text', 'mad4b'),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => __('Select This Room', 'mad4b'),
			]);
			$this->add_control('show_gallery', [
				'label' => __('Show HD Gallery', 'mad4b'),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			]);
			$this->add_control('show_specs', [
				'label' => __('Show Specs Pills', 'mad4b'),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			]);
			$this->add_control('show_amenities', [
				'label' => __('Show Amenities Pills', 'mad4b'),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			]);
			$this->end_controls_section();

			$this->start_controls_section('section_style', [
				'label' => __('Style', 'mad4b'),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
			]);
			$this->add_control('accent_color', [
				'label' => __('Primary Brand Color', 'mad4b'),
				'type' => \Elementor\Controls_Manager::COLOR,
				'default' => '#0f2e4a',
				'selectors' => [
					'{{WRAPPER}} .mad4b-uqv-title' => 'color: {{VALUE}}!important;',
					'{{WRAPPER}} .mad4b-uqv-cta' => 'background-color: {{VALUE}}!important;',
					'{{WRAPPER}} .mad4b-uqv-thumb.is-active' => 'border-color: {{VALUE}}!important;',
				],
			]);
			$this->add_control('cta_radius', [
				'label' => __('CTA Border Radius (px)', 'mad4b'),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => ['px' => ['min' => 0, 'max' => 30]],
				'default' => ['unit' => 'px', 'size' => 8],
				'selectors' => [
					'{{WRAPPER}} .mad4b-uqv-cta' => 'border-radius: {{SIZE}}{{UNIT}}!important;',
				],
			]);
			$this->end_controls_section();
		}

		protected function render(): void {
			$s = $this->get_settings_for_display();
			$uid = (int)get_the_ID();
			$title = $uid > 0 ? get_the_title($uid) : '';
			$parent_id = $uid > 0 ? (int)wp_get_post_parent_id($uid) : 0;
			$parent_title = $parent_id > 0 ? get_the_title($parent_id) : '';
			$gallery = ($s['show_gallery'] ?? 'yes') === 'yes' ? MAD4B_Unit_Quickview_Elementor_V1::get_filtered_gallery($uid) : [];
			$room_type = MAD4B_Unit_Quickview_Elementor_V1::humanize_room_type((string)get_post_meta($uid, 'room_type', true));
			$board_type = MAD4B_Unit_Quickview_Elementor_V1::get_board_type($uid);
			?>
			<div class="mad4b-uqv-elementor-card" data-unit-id="<?php echo esc_attr((string)$uid); ?>">
				<?php if (!empty($s['kicker_text'])) : ?>
					<div class="mad4b-uqv-kicker"><?php echo esc_html($s['kicker_text']); ?></div>
				<?php endif; ?>
				<?php if ($title !== '') : ?>
					<h3 class="mad4b-uqv-title"><?php echo esc_html($title); ?></h3>
				<?php endif; ?>
				<?php if ($parent_title !== '') : ?>
					<div class="mad4b-uqv-sub"><?php echo esc_html($parent_title); ?></div>
				<?php endif; ?>
				<?php if (!empty($gallery)) : ?>
					<div class="mad4b-uqv-gal">
						<img class="mad4b-uqv-main" src="<?php echo esc_url($gallery[0]['url']); ?>" alt="<?php echo esc_attr($title); ?>" />
					</div>
				<?php endif; ?>
				<div class="mad4b-uqv-pills">
					<?php if ($board_type !== '') : ?><span class="mad4b-uqv-pill is-board"><?php echo esc_html($board_type); ?></span><?php endif; ?>
					<?php if ($room_type !== '') : ?><span class="mad4b-uqv-pill is-type"><?php echo esc_html($room_type); ?></span><?php endif; ?>
					<?php if (($s['show_specs'] ?? 'yes') === 'yes' && $uid > 0) :
						foreach ([['sq ft','footage_sqft'],['Beds','no_beds'],['Baths','no_bathrooms'],['Adults','no_adults'],['Children','no_children']] as [$lbl, $key]) {
							$val = trim((string)get_post_meta($uid, $key, true));
							if ($val === '' || ($val === '0' && $key !== 'no_children')) continue;
							echo '<span class="mad4b-uqv-pill">' . esc_html($val . ' ' . $lbl) . '</span>';
						}
					endif; ?>
					<?php if (($s['show_amenities'] ?? 'yes') === 'yes' && $uid > 0) :
						$terms = wp_get_object_terms($uid, 'amenities', ['fields' => 'names']);
						if (!is_wp_error($terms) && is_array($terms)) {
							foreach ($terms as $am) {
								echo '<span class="mad4b-uqv-pill is-amenity">' . esc_html($am) . '</span>';
							}
						}
					endif; ?>
				</div>
				<button type="button" class="mad4b-uqv-cta" data-unit-select="<?php echo esc_attr((string)$uid); ?>">
					<?php echo esc_html($s['cta_text'] ?? 'Select This Room'); ?>
				</button>
			</div>
			<?php
		}
	}
}
