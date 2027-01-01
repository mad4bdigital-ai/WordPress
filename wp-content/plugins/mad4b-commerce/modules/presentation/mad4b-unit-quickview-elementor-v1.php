<?php
/**
 * MAD4B Unified Unit Quick View — Native Elementor Widget & Dynamic Tags.
 * Registers 3 dynamic tags (unit-room-type-label, unit-board-type, unit-filtered-gallery)
 * and 1 native widget (mad4b-unit-quickview-modal) for full Elementor localization/styling.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Unit_Quickview_Elementor_V1', false)) {
	final class MAD4B_Unit_Quickview_Elementor_V1 {
		public static function init(): void {
			add_action('elementor/dynamic_tags/register', [__CLASS__, 'register_dynamic_tags'], 30);
			add_action('elementor/widgets/register', [__CLASS__, 'register_widgets'], 30);
		}

		public static function humanize_room_type(string $raw): string {
			$raw = trim($raw);
			if ($raw === '') {
				return '';
			}
			$map = [
				'twin_room'   => 'Twin Cabin',
				'family_room' => 'Family Suite',
			];
			$key = sanitize_key($raw);
			if (isset($map[$key])) {
				return $map[$key];
			}
			return ucwords(str_replace(['_', '-'], ' ', $key));
		}

		public static function get_board_type(int $unit_id): string {
			if ($unit_id <= 0) {
				return '';
			}
			$direct = trim((string)get_post_meta($unit_id, 'board_type', true));
			if ($direct !== '') {
				return sanitize_text_field($direct);
			}
			$parent_id = (int)wp_get_post_parent_id($unit_id);
			if ($parent_id <= 0) {
				return '';
			}
			$pru = get_post_meta($parent_id, 'property_room_units', true);
			$arr = is_string($pru) ? json_decode($pru, true) : (is_array($pru) ? $pru : []);
			if (is_array($arr)) {
				foreach ($arr as $row) {
					if (is_array($row) && (int)($row['unit_id'] ?? 0) === $unit_id && !empty($row['board_type'])) {
						return sanitize_text_field((string)$row['board_type']);
					}
				}
			}
			return '';
		}

		private static function collect_media_ids(int $post_id, array $keys): array {
			$ids = [];
			$thumb = (int)get_post_thumbnail_id($post_id);
			if ($thumb > 0) {
				$ids[] = $thumb;
			}
			foreach ($keys as $k) {
				$raw = get_post_meta($post_id, $k, true);
				if (is_array($raw)) {
					foreach ($raw as $item) {
						if (is_array($item) && isset($item['id'])) {
							$ids[] = (int)$item['id'];
						} elseif (is_numeric($item)) {
							$ids[] = (int)$item;
						}
					}
				} elseif (is_string($raw) && $raw !== '') {
					foreach (explode(',', $raw) as $part) {
						$part = trim($part);
						if (ctype_digit($part)) {
							$ids[] = (int)$part;
						}
					}
				} elseif (is_numeric($raw)) {
					$ids[] = (int)$raw;
				}
			}
			return array_values(array_unique(array_filter($ids)));
		}

		public static function get_filtered_gallery(int $unit_id): array {
			if ($unit_id <= 0) {
				return [];
			}
			$filter = static function (array $ids): array {
				$out = [];
				$seen = [];
				foreach ($ids as $aid) {
					$url = wp_get_attachment_image_url($aid, 'large') ?: wp_get_attachment_url($aid);
					if (!$url || isset($seen[$url])) {
						continue;
					}
					$meta = wp_get_attachment_metadata($aid);
					$w = (int)($meta['width'] ?? 0);
					$bn = strtolower(basename((string)parse_url($url, PHP_URL_PATH)));
					if (($w > 0 && $w < 300) || preg_match('/(^|[_-])(logo|star\d*|icon|badge)([_.-]|$)/', $bn)) {
						continue;
					}
					$seen[$url] = true;
					$out[] = ['id' => $aid, 'url' => $url];
				}
				return $out;
			};

			$items = $filter(self::collect_media_ids($unit_id, ['unit_gellery', 'gallery', 'room_gallery', 'unit_gallery']));
			if (!empty($items)) {
				return $items;
			}
			$parent_id = (int)wp_get_post_parent_id($unit_id);
			if ($parent_id > 0) {
				return $filter(self::collect_media_ids($parent_id, ['property_gallery', 'gallery']));
			}
			return [];
		}

		public static function register_dynamic_tags($dynamic_tags_manager): void {
			if (!class_exists('\Elementor\Core\DynamicTags\Tag') || !class_exists('\Elementor\Modules\DynamicTags\Module')) {
				return;
			}
			$dynamic_tags_manager->register_group('mad4b-unit', [
				'title' => __('MAD4B Unit Details', 'mad4b'),
			]);
			self::define_tags();
			$dynamic_tags_manager->register(new MAD4B_Tag_Unit_Room_Type_Label());
			$dynamic_tags_manager->register(new MAD4B_Tag_Unit_Board_Type());
			$dynamic_tags_manager->register(new MAD4B_Tag_Unit_Filtered_Gallery());
		}

		public static function register_widgets($widgets_manager): void {
			if (!class_exists('\Elementor\Widget_Base') || !class_exists('\Elementor\Controls_Manager')) {
				return;
			}
			self::define_widget();
			$widgets_manager->register(new MAD4B_Widget_Unit_Quickview_Modal());
		}

		private static function define_tags(): void {
			// Guarded top-level declarations loaded via closure outside class scope.
			mad4b_define_unit_qv_dynamic_tags();
		}

		private static function define_widget(): void {
			mad4b_define_unit_qv_widget();
		}
	}
	MAD4B_Unit_Quickview_Elementor_V1::init();
}

function mad4b_define_unit_qv_dynamic_tags(): void {
	if (!class_exists('MAD4B_Tag_Unit_Room_Type_Label', false)) {
		require_once __DIR__ . '/mad4b-unit-qv-classes/tags.php';
	}
}

function mad4b_define_unit_qv_widget(): void {
	if (!class_exists('MAD4B_Widget_Unit_Quickview_Modal', false)) {
		require_once __DIR__ . '/mad4b-unit-qv-classes/widget.php';
	}
}
