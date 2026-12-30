<?php
/**
 * New-tab links: links opening a new tab (target="_blank") get a title repeating their label followed by
 * "(new window)", so that visitors are warned (accessibility criteria such as WCAG 3.2.5 or France's RGAA 13.2).
 * Server-side in blocks, read with the HTML API of WordPress, and with a small script for links added later
 * (cookie banners, widgets). The label is editable in the settings; empty = translated default. An arrow can also be
 * shown after these links, in CSS: decorative, hidden from screen readers, which already get the title.
 */

namespace Sobre\Utilities\Modules;

use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class NewTabLinks {

	public function __construct() {
		add_filter('render_block', [$this, 'blocks']);
		add_action('wp_enqueue_scripts', [$this, 'script']);
		if (Settings::get('new_tab_icon')) {
			add_action('wp_enqueue_scripts', [$this, 'icon']);
		}
	}

	/** Labels already added by hand or by another tool, removed before adding ours. */
	private static function known_labels(): array {
		return array_unique([Settings::new_tab_label(), '(new window)', '(new tab)', '(nouvelle fenêtre)', '(nouvel onglet)']);
	}

	/** The link at the cursor opens a new tab and has no title yet. */
	private static function needs_title(\WP_HTML_Tag_Processor $processor): bool {
		$target = $processor->get_attribute('target');

		return !$processor->is_tag_closer() && is_string($target) && strtolower(trim($target)) === '_blank' && $processor->get_attribute('title') === null;
	}

	/** The label of a link: its text, otherwise its aria-label, otherwise the alt of its first image. */
	private static function label(array $link): string {
		$label = trim(preg_replace('/\s+/u', ' ', $link['text']) ?? $link['text']);

		return $label !== '' ? $label : ($link['aria'] !== '' ? $link['aria'] : $link['alt']);
	}

	public function blocks($html) {
		if (!is_string($html) || stripos($html, '_blank') === false) {
			return $html;
		}

		// 1. The labels of the links that need a title, in order (links do not nest: a link ends at the next one)
		$labels = [];
		$link = null;
		$reader = new \WP_HTML_Tag_Processor($html);
		while ($reader->next_token()) {
			$token = $reader->get_token_name();
			if ($token === 'A') {
				if ($link !== null) {
					$labels[] = self::label($link);
					$link = null;
				}
				if (self::needs_title($reader)) {
					$aria = $reader->get_attribute('aria-label');
					$link = ['text' => '', 'aria' => is_string($aria) ? $aria : '', 'alt' => ''];
				}
			} elseif ($link !== null && $token === '#text') {
				$link['text'] .= $reader->get_modifiable_text();
			} elseif ($link !== null && $token === 'IMG' && $link['alt'] === '' && is_string($reader->get_attribute('alt'))) {
				$link['alt'] = $reader->get_attribute('alt');
			}
		}
		if ($link !== null) {
			$labels[] = self::label($link);
		}
		if (!$labels) {
			return $html;
		}

		// 2. Their title: the label, without a warning already there, and ours
		$suffix = Settings::new_tab_label();
		$known = self::known_labels();
		$i = 0;
		$writer = new \WP_HTML_Tag_Processor($html);
		while ($writer->next_tag('A')) {
			if (!self::needs_title($writer)) {
				continue;
			}
			$label = $labels[$i++] ?? '';
			if ($label !== '') {
				$writer->set_attribute('title', trim(str_replace($known, '', $label)) . ' ' . $suffix);
			}
		}

		return $writer->get_updated_html();
	}

	/**
	 * A visible arrow after the links opening a new tab, also those added by scripts. Not after a link holding an image
	 * (logo, picture): it would change the layout. Empty alternative text: screen readers skip it.
	 */
	public function icon(): void {
		wp_register_style('sobre-utilities-new-tab', false, [], SOBRE_UTILITIES_VERSION);
		wp_enqueue_style('sobre-utilities-new-tab');
		wp_add_inline_style('sobre-utilities-new-tab', 'a[target="_blank" i]:not(:has(img, svg, picture))::after{content:"\\2197";content:"\\2197" / "";display:inline-block;margin-inline-start:.2em;font-size:.8em;line-height:1;text-decoration:none}');
	}

	/** Same title for links opening a new tab added by scripts after the page is built. */
	public function script(): void {
		wp_register_script('sobre-utilities-new-tab', false, [], SOBRE_UTILITIES_VERSION, ['in_footer' => true]);
		wp_enqueue_script('sobre-utilities-new-tab');
		wp_add_inline_script('sobre-utilities-new-tab', sprintf(
			'((suffix, known) => { const apply = () => { document.querySelectorAll(\'a[target="_blank"]:not([title])\').forEach((link) => { let label = link.getAttribute("aria-label") || link.textContent || ""; known.forEach((k) => { label = label.split(k).join(""); }); label = label.replace(/\s+/g, " ").trim(); if (!label) { const img = link.querySelector("img[alt]"); label = img ? img.alt : ""; } if (label) { link.title = label + " " + suffix; } }); }; document.addEventListener("DOMContentLoaded", apply); window.addEventListener("load", () => setTimeout(apply, 500)); })(%s, %s);',
			// JSON_HEX_TAG: a "</script>" in a label can never close the inline script
			wp_json_encode(Settings::new_tab_label(), JSON_HEX_TAG | JSON_HEX_AMP),
			wp_json_encode(self::known_labels(), JSON_HEX_TAG | JSON_HEX_AMP)
		));
	}
}
