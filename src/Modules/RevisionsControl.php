<?php
/**
 * Revisions: keeps a set number of revisions per content.
 * A value set by the developer in wp-config.php (WP_POST_REVISIONS) always wins.
 */

namespace Sobre\Utilities\Modules;

use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class RevisionsControl {

	public function __construct() {
		add_filter('wp_revisions_to_keep', [$this, 'limit']);
	}

	public function limit($num) {
		// Value chosen by the developer: kept
		if (WP_POST_REVISIONS !== true) {
			return $num;
		}

		// Post type without revisions support: not turned on
		if ((int) $num === 0) {
			return 0;
		}

		return (int) Settings::get('revisions_limit');
	}
}
