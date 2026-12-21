<?php
/**
 * Uninstall: removes the plugin's options when it is deleted from the Plugins screen (not when it is deactivated).
 * Content created with the plugin (duplicated posts, uploaded SVG files) is kept.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

foreach (['sobre_utilities_settings', 'sobre_utilities_code', 'sobre_utilities_indexnow_key'] as $sobre_utilities_option) {
	delete_option($sobre_utilities_option);
}
