<?php
/**
 * Settings: one option holding the enabled modules and their settings, with defaults and sanitization.
 */

namespace Sobre\Utilities;

defined('ABSPATH') || exit;

final class Settings {

	const OPTION = 'sobre_utilities_settings';

	/** Modules: key => default state. Modules that send data to a third party or change uploads are off until enabled. */
	const MODULES = [
		'duplication' => true,
		'svg' => false,
		'code_injection' => true,
		'revisions' => false,
		'email_obfuscation' => true,
		'indexnow' => false,
		'new_tab' => false,
	];

	/** Settings of each module: a disabled module shows them disabled, so the form does not send them. */
	const MODULE_SETTINGS = [
		'duplication' => ['duplication_post_types'],
		'svg' => ['svg_roles'],
		'revisions' => ['revisions_limit'],
		'indexnow' => ['indexnow_post_types'],
		'new_tab' => ['new_tab_label', 'new_tab_icon'],
	];

	/** @var array|null */
	private static $cache = null;

	public static function defaults(): array {
		return [
			'modules' => self::MODULES,
			'duplication_post_types' => [],
			'svg_roles' => ['administrator', 'editor'],
			'revisions_limit' => 3,
			'indexnow_post_types' => [],
			'new_tab_label' => '',
			'new_tab_icon' => true,
		];
	}

	public static function all(): array {
		if (self::$cache === null) {
			$saved = get_option(self::OPTION, []);
			$saved = is_array($saved) ? $saved : [];
			$settings = array_merge(self::defaults(), $saved);
			$settings['modules'] = array_merge(self::MODULES, is_array($saved['modules'] ?? null) ? $saved['modules'] : []);
			self::$cache = $settings;
		}

		return self::$cache;
	}

	public static function get(string $key) {
		return self::all()[$key] ?? null;
	}

	public static function enabled(string $module): bool {
		return !empty(self::all()['modules'][$module]);
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/** Label added to links that open a new tab; empty setting = translated default. */
	public static function new_tab_label(): string {
		$label = trim((string) self::get('new_tab_label'));

		return $label !== '' ? $label : __('(new window)', 'sobre-utilities');
	}

	public static function sanitize($input): array {
		$input = is_array($input) ? $input : [];
		$clean = self::defaults();

		foreach (array_keys(self::MODULES) as $module) {
			$clean['modules'][$module] = !empty($input['modules'][$module]);
		}

		$post_types = array_keys(get_post_types(['show_ui' => true]));
		$clean['duplication_post_types'] = self::pick($input['duplication_post_types'] ?? [], $post_types);
		$clean['indexnow_post_types'] = self::pick($input['indexnow_post_types'] ?? [], array_keys(get_post_types(['public' => true])));
		$clean['svg_roles'] = self::pick($input['svg_roles'] ?? [], array_keys(wp_roles()->roles));

		$clean['revisions_limit'] = max(0, min(100, (int) ($input['revisions_limit'] ?? 3)));

		$clean['new_tab_label'] = sanitize_text_field((string) ($input['new_tab_label'] ?? ''));
		$clean['new_tab_icon'] = !empty($input['new_tab_icon']);

		// The settings page saves one tab at a time: the other tab's values are kept as they are
		$tab = $input['_tab'] ?? null;
		if ($tab === 'modules' || $tab === 'settings') {
			self::flush();
			$stored = self::all();
			if ($tab === 'modules') {
				$stored['modules'] = $clean['modules'];
				$clean = $stored;
			} else {
				$clean['modules'] = $stored['modules'];
				// Disabled modules: their fields are not sent, their settings stay as they are
				foreach (self::MODULE_SETTINGS as $module => $keys) {
					if (empty($stored['modules'][$module])) {
						foreach ($keys as $key) {
							$clean[$key] = $stored[$key];
						}
					}
				}
			}
		}

		self::flush();

		return $clean;
	}

	/** Values of $values that belong to $allowed. */
	private static function pick($values, array $allowed): array {
		return array_values(array_intersect(array_map('strval', (array) $values), $allowed));
	}
}
