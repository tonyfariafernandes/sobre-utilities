<?php
/**
 * Code injection: code typed in the settings page is printed on the public site, before </head>, after <body>
 * and before </body> (analytics, pixels, meta tags, consent scripts). Never in the admin, feeds or robots.txt.
 */

namespace Sobre\Utilities\Modules;

defined('ABSPATH') || exit;

final class CodeInjection {

	const OPTION = 'sobre_utilities_code';

	const ZONES = ['head' => 'wp_head', 'body' => 'wp_body_open', 'footer' => 'wp_footer'];

	public function __construct() {
		foreach (self::ZONES as $zone => $hook) {
			add_action($hook, function () use ($zone) {
				$this->output($zone);
			});
		}
	}

	/** Zone labels, translated when displayed. */
	public static function labels(): array {
		return [
			'head' => __('Code before </head>', 'sobre-utilities'),
			'body' => __('Code after <body>', 'sobre-utilities'),
			'footer' => __('Code before </body>', 'sobre-utilities'),
		];
	}

	private function output(string $zone): void {
		$snippet = self::snippets()[$zone];
		if (is_admin() || is_feed() || is_robots() || is_trackback() || trim($snippet) === '') {
			return;
		}

		// HTML and JavaScript typed by an administrator: printed as is (sanitized on save for other users)
		echo $snippet . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public static function snippets(): array {
		$saved = get_option(self::OPTION, []);

		return wp_parse_args(is_array($saved) ? $saved : [], array_fill_keys(array_keys(self::ZONES), ''));
	}

	public static function sanitize($input): array {
		// An administrator (unfiltered_html) may type JavaScript: tags, pixels... WP-CLI and cron have no
		// logged-in user: without this exception, an update_option() run by a script would silently strip the tags.
		$trusted = current_user_can('unfiltered_html') || (defined('WP_CLI') && WP_CLI) || wp_doing_cron();
		$input = is_array($input) ? $input : [];
		$clean = [];

		foreach (array_keys(self::ZONES) as $zone) {
			$value = is_string($input[$zone] ?? null) ? $input[$zone] : '';
			$clean[$zone] = $trusted ? $value : wp_kses_post($value);
		}

		return $clean;
	}
}
