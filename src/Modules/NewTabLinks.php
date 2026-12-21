<?php
/**
 * New-tab links: links opening a new tab (target="_blank") get a title repeating their label followed by
 * "(new window)", so that visitors are warned (accessibility criteria such as WCAG 3.2.5 or France's RGAA 13.2).
 * Server-side in blocks, and with a small script for links added later (cookie banners, widgets).
 * The label is editable in the settings; empty = translated default.
 */

namespace Sobre\Utilities\Modules;

use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class NewTabLinks {

	public function __construct() {
		add_filter('render_block', [$this, 'blocks']);
		add_action('wp_enqueue_scripts', [$this, 'script']);
	}

	/** Labels already added by hand or by another tool, removed before adding ours. */
	private static function known_labels(): array {
		return array_unique([Settings::new_tab_label(), '(new window)', '(new tab)', '(nouvelle fenêtre)', '(nouvel onglet)']);
	}

	public function blocks($html) {
		if (strpos($html, '_blank') === false) {
			return $html;
		}

		$suffix = Settings::new_tab_label();
		$known = self::known_labels();

		return preg_replace_callback('#<a\s([^>]*target="_blank"[^>]*)>(.*?)</a>#s', function ($m) use ($suffix, $known) {
			if (preg_match('#\stitle=#', ' ' . $m[1])) {
				return $m[0];
			}
			$label = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($m[2]), ENT_QUOTES, 'UTF-8')));
			if ($label === '' && preg_match('#aria-label="([^"]*)"#', $m[1], $found)) {
				$label = html_entity_decode($found[1], ENT_QUOTES, 'UTF-8');
			}
			if ($label === '' && preg_match('#<img[^>]*\salt="([^"]+)"#', $m[2], $found)) {
				$label = html_entity_decode($found[1], ENT_QUOTES, 'UTF-8');
			}
			if ($label === '') {
				return $m[0];
			}
			$label = trim(str_replace($known, '', $label));

			return '<a ' . $m[1] . ' title="' . esc_attr($label . ' ' . $suffix) . '">' . $m[2] . '</a>';
		}, $html) ?? $html;
	}

	/** Same title for links opening a new tab added by scripts after the page is built. */
	public function script(): void {
		wp_register_script('sobre-utilities-new-tab', false, [], SOBRE_UTILITIES_VERSION, ['in_footer' => true]);
		wp_enqueue_script('sobre-utilities-new-tab');
		wp_add_inline_script('sobre-utilities-new-tab', sprintf(
			'(function(s,k){function t(){document.querySelectorAll(\'a[target="_blank"]:not([title])\').forEach(function(a){var l=(a.getAttribute("aria-label")||a.textContent||"");k.forEach(function(x){l=l.split(x).join("");});l=l.replace(/\s+/g," ").trim();if(!l){var i=a.querySelector("img[alt]");l=i?i.alt:"";}if(l)a.title=l+" "+s;});}document.addEventListener("DOMContentLoaded",t);window.addEventListener("load",function(){setTimeout(t,500);});})(%s,%s);',
			// JSON_HEX_TAG: a "</script>" in a label can never close the inline script
			wp_json_encode(Settings::new_tab_label(), JSON_HEX_TAG | JSON_HEX_AMP),
			wp_json_encode(self::known_labels(), JSON_HEX_TAG | JSON_HEX_AMP)
		));
	}
}
