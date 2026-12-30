<?php
/**
 * Content duplication: a "Duplicate" link in the lists of the selected post types.
 * The copy is a draft with the same terms and meta. WooCommerce products keep their own duplication.
 * WordPress 7.2+: also the "Duplicate" action of WordPress itself in the block editor and the site editor.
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
		add_action('wp_entity_actions_api_init', [$this, 'entity_actions']);
	}

	/**
	 * WordPress 7.2 has a "Duplicate" action for the block editor and the site editor (Entity Actions API), with its
	 * script module, but only registers it when the Gutenberg plugin is active. The same action, with the module of
	 * WordPress, is registered for the post types that can be duplicated: no script of ours. Where it is already
	 * registered (Gutenberg), nothing is added. The copy is made by the REST API with the rights of the user: a draft
	 * with its title, content, excerpt, featured image, terms and the meta shown in the REST API.
	 */
	public function entity_actions(): void {
		foreach (get_post_types(['show_in_rest' => true], 'objects') as $type) {
			if (in_array($type->name, ['attachment', 'wp_block', 'wp_template', 'wp_template_part'], true) || !$this->type_allowed($type->name)) {
				continue;
			}
			if (in_array('duplicate-post', array_column(wp_get_registered_entity_actions('postType', $type->name), 'id'), true)) {
				continue;
			}
			wp_register_entity_actions('sobre-utilities', 'postType', $type->name, [[
				'id' => 'duplicate-post',
				'label' => __('Duplicate', 'sobre-utilities'),
				'modalHeader' => __('Duplicate', 'sobre-utilities'),
				'modalFocusOnMount' => 'firstContentElement',
			]], '@wordpress/core-actions/post_type_supports');
		}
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

	/** The post type can be duplicated, and the user can create contents of this type. */
	private function type_allowed(string $post_type): bool {
		// WooCommerce has its own product duplication (SKU, variations, stock): a raw meta copy would break it
		if ($post_type === 'product' && class_exists('WooCommerce')) {
			return false;
		}

		$types = (array) Settings::get('duplication_post_types');
		if ($types && !in_array($post_type, $types, true)) {
			return false;
		}

		$object = get_post_type_object($post_type);

		return $object && current_user_can($object->cap->create_posts);
	}

	private function can_duplicate($post): bool {
		// Creating this post type is not enough: the user must also be able to edit the original,
		// otherwise a contributor could read someone else's drafts or protected content through the copy.
		return $this->type_allowed($post->post_type) && current_user_can('edit_post', $post->ID);
	}
}
