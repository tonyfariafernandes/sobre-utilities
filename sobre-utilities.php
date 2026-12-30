<?php
/**
 * Plugin Name:       Sobre Utilities
 * Plugin URI:        https://github.com/tonyfariafernandes/sobre-utilities
 * Description:       Small, focused utilities in one plugin: content duplication, sanitized SVG uploads, code injection, revisions limit, e-mail obfuscation, IndexNow and accessible new-tab links. Each module can be turned on or off.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Tony Faria-Fernandes
 * Author URI:        https://adoptunsite.fr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sobre-utilities
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('SOBRE_UTILITIES_VERSION', '1.1.0');
define('SOBRE_UTILITIES_FILE', __FILE__);
define('SOBRE_UTILITIES_DIR', __DIR__);

spl_autoload_register(function ($class) {
	// Valid class names only: class_exists() may receive any string
	if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $class)) {
		return;
	}

	$map = [
		'Sobre\\Utilities\\' => __DIR__ . '/src/',
		// Bundled SVG sanitizer (enshrined/svg-sanitize, GPL-2.0-or-later), loaded only when an SVG is uploaded
		'enshrined\\svgSanitize\\' => __DIR__ . '/lib/svg-sanitize/src/',
	];

	foreach ($map as $prefix => $dir) {
		if (strncmp($class, $prefix, strlen($prefix)) === 0) {
			$file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file)) {
				require $file;
			}
			return;
		}
	}
});

add_action('plugins_loaded', ['Sobre\\Utilities\\Plugin', 'boot']);

if (!function_exists('sobre_utilities_obfuscate_email')) {
	/** Obfuscated mailto link for templates: echo sobre_utilities_obfuscate_email('contact@example.com', 'Write to us'); */
	function sobre_utilities_obfuscate_email($email, $label = null) {
		return \Sobre\Utilities\Modules\EmailObfuscation::email_link($email, $label);
	}
}
