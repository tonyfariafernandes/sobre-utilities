<?php
/**
 * E-mail obfuscation: rewrites e-mail addresses and mailto: links in the final HTML of public pages, so that
 * address harvesters cannot read them, while they keep working for visitors (assets/js/email-obfuscation.js).
 * Skipped: admin, feeds, robots.txt, trackbacks, AJAX, Customizer, REST and non-HTML responses.
 */

namespace Sobre\Utilities\Modules;

defined('ABSPATH') || exit;

final class EmailObfuscation {

	/** Inert target of obfuscated links, also used to recognize them. */
	const DECOY = 'not@spam.me';

	private $buffering = false;

	public function __construct() {
		add_action('template_redirect', [$this, 'start_buffer'], 0);
		add_action('wp_enqueue_scripts', [$this, 'enqueue_script']);
	}

	/** Starts the buffer that processes the final HTML of a public page. */
	public function start_buffer() {
		if (is_admin() || is_feed() || is_robots() || is_trackback()
			|| wp_doing_ajax() || is_customize_preview()
			|| (defined('REST_REQUEST') && REST_REQUEST)) {
			return;
		}

		$this->buffering = true;
		ob_start([$this, 'filter_html']);
	}

	/** The restore script is loaded only when the buffer is active. */
	public function enqueue_script() {
		if (!$this->buffering) {
			return;
		}

		wp_enqueue_script(
			'sobre-utilities-email-obfuscation',
			plugins_url('assets/js/email-obfuscation.js', SOBRE_UTILITIES_FILE),
			[],
			SOBRE_UTILITIES_VERSION,
			true
		);
	}

	/** Obfuscated text: reversed, bidi-override, and an invisible decoy in the middle. */
	private static function text($text) {
		$reversed = implode('', array_reverse(mb_str_split($text)));
		$at = mb_strpos($reversed, '@');

		if ($at !== false) {
			$reversed = esc_html(mb_substr($reversed, 0, $at))
				. '<span style="display:none" aria-hidden="true">obfuscate</span>'
				. esc_html(mb_substr($reversed, $at));
		} else {
			$reversed = esc_html($reversed);
		}

		// Escaped: the address of a mailto link is decoded before getting here
		return '<span class="sobre-obf-text" style="unicode-bidi:bidi-override;direction:rtl;white-space:nowrap">'
			. $reversed . '</span>';
	}

	/** Obfuscated mailto link: inert target, real target base64-encoded in data-email. */
	private static function link($target, $attrs, $label) {
		$email = explode('?', $target)[0];

		if (preg_match('/class=(["\'])(.*?)\1/i', $attrs)) {
			$attrs = preg_replace('/class=(["\'])(.*?)\1/i', 'class="$2 sobre-obf-mail"', $attrs, 1);
		} else {
			$attrs .= ' class="sobre-obf-mail"';
		}

		// If the label IS the address, it is obfuscated too; otherwise it is kept.
		$inner = trim(wp_strip_all_tags($label)) === $email ? self::text($email) : $label;

		return sprintf(
			'<a %s href="mailto:%s" data-email="%s">%s</a>',
			trim($attrs),
			self::DECOY,
			base64_encode($target),
			$inner
		);
	}

	/** Obfuscated link for templates: sobre_utilities_obfuscate_email(). */
	public static function email_link($email, $label = null) {
		return sprintf(
			'<a class="sobre-obf-mail" href="mailto:%s" data-email="%s">%s</a>',
			self::DECOY,
			base64_encode($email),
			$label ?? self::text($email)
		);
	}

	/** Processing of the final HTML. */
	public function filter_html($html) {
		// Leaves non-HTML responses alone (JSON, XML, fragments...).
		if (stripos($html, '<html') === false) {
			return $html;
		}

		// A response declared as something else than HTML (JSON containing HTML...) is left intact
		foreach (headers_list() as $header) {
			if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
				return $html;
			}
		}

		// 1. mailto: links (link fields, hard-coded links in content or theme).
		//    An already obfuscated link (HTML filtered twice) is left as is.
		$links = preg_replace_callback(
			'/<a\s([^>]*?)href=(["\'])mailto:([^"\']+)\2([^>]*)>(.*?)<\/a>/is',
			function ($m) {
				if (html_entity_decode($m[3]) === self::DECOY) {
					return $m[0];
				}

				return self::link(
					html_entity_decode($m[3]),
					trim($m[1] . ' ' . $m[4]),
					$m[5]
				);
			},
			$html
		);

		// On a PCRE failure (backtrack limit on a very heavy page...), preg_replace_callback
		// returns null: keep the HTML intact rather than sending a blank page.
		if ($links === null) {
			return $html;
		}

		// 2. Plain addresses, outside tags, comments and sensitive areas. Link text is processed too:
		//    "Write to contact@site.fr" inside a link would stay readable otherwise. Labels obfuscated
		//    in step 1 (reversed, split by the decoy) no longer match the pattern.
		$text = preg_replace_callback(
			'/(<!--.*?-->)|(<(script|style|textarea|head|noscript)\b.*?<\/\3>)|(<[^>]+>)|([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/is',
			function ($m) {
				return !empty($m[5]) ? self::text($m[5]) : $m[0];
			},
			$links
		);

		return $text ?? $links;
	}
}
