<?php
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Tag_Unit_Room_Type_Label', false)) {
	class MAD4B_Tag_Unit_Room_Type_Label extends \Elementor\Core\DynamicTags\Tag {
		public function get_name() { return 'unit-room-type-label'; }
		public function get_title() { return __('Unit Room Type (Humanized)', 'mad4b'); }
		public function get_group() { return 'mad4b-unit'; }
		public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }
		public function render() {
			$uid = (int)get_the_ID();
			$raw = (string)get_post_meta($uid, 'room_type', true);
			echo esc_html(MAD4B_Unit_Quickview_Elementor_V1::humanize_room_type($raw));
		}
	}
}

if (!class_exists('MAD4B_Tag_Unit_Board_Type', false)) {
	class MAD4B_Tag_Unit_Board_Type extends \Elementor\Core\DynamicTags\Tag {
		public function get_name() { return 'unit-board-type'; }
		public function get_title() { return __('Unit Board Type', 'mad4b'); }
		public function get_group() { return 'mad4b-unit'; }
		public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }
		public function render() {
			echo esc_html(MAD4B_Unit_Quickview_Elementor_V1::get_board_type((int)get_the_ID()));
		}
	}
}

if (!class_exists('MAD4B_Tag_Unit_Filtered_Gallery', false)) {
	class MAD4B_Tag_Unit_Filtered_Gallery extends \Elementor\Core\DynamicTags\Data_Tag {
		public function get_name() { return 'unit-filtered-gallery'; }
		public function get_title() { return __('Unit Filtered Gallery (HD)', 'mad4b'); }
		public function get_group() { return 'mad4b-unit'; }
		public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::GALLERY_CATEGORY]; }
		public function get_value(array $options = []) {
			return MAD4B_Unit_Quickview_Elementor_V1::get_filtered_gallery((int)get_the_ID());
		}
	}
}
