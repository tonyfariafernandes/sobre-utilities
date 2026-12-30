<?php
/**
 * E-mail obfuscation: rewrites e-mail addresses and mailto: links in the final HTML of public pages, so that
 * address harvesters cannot read them, while they keep working for visitors (assets/js/email-obfuscation.js).
 * The HTML is read with the HTML API of WordPress, not with regular expressions.
 * WordPress 6.9+: the output buffer of the template, which WordPress only filters for HTML responses. Before, our
 * own buffer, skipped in the admin, feeds, robots.txt, trackbacks, AJAX, REST and non-HTML responses.
 * Skipped in both cases: the Customizer preview.
 */

namespace Sobre\Utilities\Modules;

defined('ABSPATH') || exit;

final class EmailObfuscation {

	/** Inert target of obfuscated links, also used to recognize them. */
	const DECOY = 'not@spam.me';

	/** A plain e-mail address in a text. */
	const PATTERN = '/([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i';

	private $buffering = false;

	public function __construct() {
		if (function_exists('wp_start_template_enhancement_output_buffer')) {
			add_filter('wp_template_enhancement_output_buffer', [$this, 'filter_template']);
			add_action('wp_template_enhancement_output_buffer_started', function () {
				$this->buffering = !is_customize_preview();
			});
		} else {
			add_action('template_redirect', [$this, 'start_buffer'], 0);
		}
		add_action('wp_enqueue_scripts', [$this, 'enqueue_script']);
	}

	/** Before WordPress 6.9: starts the buffer that processes the final HTML of a public page. */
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

	/** Obfuscated link for templates: sobre_utilities_obfuscate_email(). */
	public static function email_link($email, $label = null) {
		return sprintf(
			'<a class="sobre-obf-mail" href="mailto:%s" data-email="%s">%s</a>',
			self::DECOY,
			base64_encode($email),
			$label ?? self::text($email)
		);
	}

	/** WordPress 6.9+: the template output buffer, HTML responses only. */
	public function filter_template($html) {
		return is_customize_preview() ? $html : self::process((string) $html);
	}

	/** Before WordPress 6.9: our own buffer. */
	public function filter_html($html) {
		// A response declared as something else than HTML (JSON containing HTML...) is left intact
		foreach (headers_list() as $header) {
			if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
				return $html;
			}
		}

		return self::process((string) $html);
	}

	/**
	 * Processing of the final HTML, in one pass of the HTML API:
	 * 1. mailto: links get the inert target, and their real target base64-encoded in data-email. An already
	 *    obfuscated link (HTML filtered twice, template function) is left as is.
	 * 2. Plain addresses in the text are obfuscated, link labels included. Comments, attributes and the content of
	 *    script, style, textarea, title and noscript are not text for the HTML API, or are skipped.
	 * On any failure, the HTML is kept intact rather than sending a blank page.
	 */
	public static function process(string $html): string {
		// Leaves non-HTML responses alone (JSON, XML, fragments...).
		if (stripos($html, '<html') === false) {
			return $html;
		}

		try {
			$processor = self::processor($html);
			$in_noscript = false;
			while ($processor->next_token()) {
				$token = $processor->get_token_name();
				if ($token === 'NOSCRIPT') {
					$in_noscript = !$processor->is_tag_closer();
				} elseif ($token === 'A' && !$processor->is_tag_closer()) {
					self::link($processor);
				} elseif ($token === '#text' && !$in_noscript) {
					$text = $processor->get_modifiable_text();
					$parts = strpos($text, '@') === false ? false : preg_split(self::PATTERN, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
					if (is_array($parts) && count($parts) > 1) {
						$obfuscated = '';
						foreach ($parts as $i => $part) {
							// Odd parts are the addresses, the rest is text encoded again
							$obfuscated .= $i % 2 ? self::text($part) : htmlspecialchars($part, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
						}
						$processor->replace_token($obfuscated);
					}
				}
			}

			return $processor->get_updated_html();
		} catch (\Throwable $e) {
			return $html;
		}
	}

	/** A mailto: link (at its opening tag): inert target, real target base64-encoded in data-email. */
	private static function link($processor): void {
		$href = $processor->get_attribute('href');
		if (!is_string($href) || stripos(trim($href), 'mailto:') !== 0) {
			return;
		}

		$target = substr(trim($href), 7);
		if ($target === '' || $target === self::DECOY) {
			return;
		}

		$processor->set_attribute('href', 'mailto:' . self::DECOY);
		$processor->set_attribute('data-email', base64_encode($target));
		$processor->add_class('sobre-obf-mail');
	}

	/**
	 * The Tag Processor of WordPress, with one method that the HTML API has no public form of yet: replacing a text
	 * node with markup. Same technique as WordPress itself (excerpt_remove_footnotes(), the template enhancement buffer).
	 */
	private static function processor(string $html) {
		return new class($html) extends \WP_HTML_Tag_Processor {
			public function replace_token(string $markup): void {
				$this->set_bookmark('here');
				$span = $this->bookmarks['here'];
				$this->lexical_updates[] = new \WP_HTML_Text_Replacement($span->start, $span->length, $markup);
			}
		};
	}
}
