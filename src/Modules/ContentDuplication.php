<?php
/**
 * Content duplication: a "Duplicate" link in the lists of the selected post types.
 * The copy is a draft with the same terms and meta. WooCommerce products keep their own duplication.
 */

namespace Sobre\Utilities\Modules;

use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class ContentDuplication {

	const ACTION = 'sobre_utilities_duplicate';

	/** Meta that must not follow the copy: edit locks, old slugs, trash state. */
	const SKIPPED_META = ['_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug'];

	public function __construct() {
		add_filter('page_row_actions', [$this, 'row_action'], 10, 2);
		add_filter('post_row_actions', [$this, 'row_action'], 10, 2);
		add_action('admin_action_' . self::ACTION, [$this, 'duplicate']);
	}

	public function row_action($actions, $post) {
		if (!$this->can_duplicate($post)) {
			return $actions;
		}

		$url = wp_nonce_url(admin_url('admin.php?action=' . self::ACTION . '&post=' . $post->ID), self::ACTION . '_' . $post->ID);

		$actions['sobre_utilities_duplicate'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url($url),
			/* translators: %s: post title */
			esc_attr(sprintf(__('Duplicate “%s”', 'sobre-utilities'), $post->post_title)),
			esc_html__('Duplicate', 'sobre-utilities')
		);

		return $actions;
	}

	public function duplicate() {
		$post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;

		check_admin_referer(self::ACTION . '_' . $post_id);

		$post = get_post($post_id);

		if (!$post) {
			wp_die(esc_html__('Content not found.', 'sobre-utilities'));
		}

		if (!$this->can_duplicate($post)) {
			wp_die(esc_html__('You are not allowed to duplicate this content.', 'sobre-utilities'));
		}

		$new_post_id = wp_insert_post([
			'post_type' => $post->post_type,
			'post_status' => 'draft',
			'post_author' => get_current_user_id(),
			/* translators: %s: original post title */
			'post_title' => sprintf(__('%s (copy)', 'sobre-utilities'), $post->post_title),
			'post_content' => wp_slash($post->post_content),
			'post_excerpt' => wp_slash($post->post_excerpt),
			'post_parent' => $post->post_parent,
			'post_password' => $post->post_password,
			'comment_status' => $post->comment_status,
			'ping_status' => $post->ping_status,
			'menu_order' => $post->menu_order,
		], true);

		if (is_wp_error($new_post_id)) {
			wp_die(esc_html($new_post_id->get_error_message()));
		}

		foreach (get_object_taxonomies($post->post_type) as $taxonomy) {
			$terms = wp_get_object_terms($post_id, $taxonomy, ['fields' => 'ids']);
			if (!is_wp_error($terms) && $terms) {
				wp_set_object_terms($new_post_id, $terms, $taxonomy);
			}
		}

		foreach (get_post_meta($post_id) as $key => $values) {
			if (in_array($key, self::SKIPPED_META, true)) {
				continue;
			}
			foreach ($values as $value) {
				add_post_meta($new_post_id, $key, wp_slash(maybe_unserialize($value)));
			}
		}

		wp_safe_redirect(admin_url('post.php?action=edit&post=' . $new_post_id));
		exit;
	}

	private function can_duplicate($post): bool {
		// WooCommerce has its own product duplication (SKU, variations, stock): a raw meta copy would break it
		if ($post->post_type === 'product' && class_exists('WooCommerce')) {
			return false;
		}

		$types = (array) Settings::get('duplication_post_types');
		if ($types && !in_array($post->post_type, $types, true)) {
			return false;
		}

		$object = get_post_type_object($post->post_type);

		// Creating this post type is not enough: the user must also be able to edit the original,
		// otherwise a contributor could read someone else's drafts or protected content through the copy.
		return $object
			&& current_user_can($object->cap->create_posts)
			&& current_user_can('edit_post', $post->ID);
	}
}
