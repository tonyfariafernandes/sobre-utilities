<?php
/**
 * Boot: loads translations, the settings page and the enabled modules.
 */

namespace Sobre\Utilities;

defined('ABSPATH') || exit;

final class Plugin {

	/** Module key => class. */
	const MODULES = [
		'duplication' => Modules\ContentDuplication::class,
		'svg' => Modules\SvgUpload::class,
		'code_injection' => Modules\CodeInjection::class,
		'revisions' => Modules\RevisionsControl::class,
		'email_obfuscation' => Modules\EmailObfuscation::class,
		'indexnow' => Modules\IndexNow::class,
		'new_tab' => Modules\NewTabLinks::class,
	];

	public static function boot(): void {
		// Regular plugins: WordPress loads the bundled translations itself (Domain Path header). Not for must-use plugins.
		if (strpos(wp_normalize_path(SOBRE_UTILITIES_FILE), wp_normalize_path(WPMU_PLUGIN_DIR) . '/') === 0) {
			add_action('init', function () {
				load_textdomain('sobre-utilities', SOBRE_UTILITIES_DIR . '/languages/sobre-utilities-' . determine_locale() . '.mo');
			}, 0);
		}

		if (is_admin()) {
			new Admin\SettingsPage();
		}

		foreach (self::MODULES as $key => $class) {
			if (Settings::enabled($key)) {
				new $class();
			}
		}
	}
}
