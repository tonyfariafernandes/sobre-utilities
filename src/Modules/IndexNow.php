<?php
/**
 * IndexNow: tells Bing and the other IndexNow search engines (not Google) when public content of the selected post
 * types is published or updated. URLs of one request are sent together at the end of it, without waiting.
 * The key is public by nature; its proof file must be at the root of the site: /<key>.txt is served by WordPress,
 * no file on disk. Content excluded from search engines by Yoast SEO or Rank Math is not sent.
 * Production only (wp_get_environment_type()).
 */

namespace Sobre\Utilities\Modules;

use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class IndexNow {

	const OPTION = 'sobre_utilities_indexnow_key';
	const API = 'https://api.indexnow.org/indexnow';

	/** @var array<string, true> URLs to send at the end of the request */
	private static $queue = [];

	public function __construct() {
		add_action('transition_post_status', [$this, 'queue'], 10, 3);
		add_action('shutdown', [$this, 'send_queue']);
		add_action('parse_request', [$this, 'serve_key'], 0);
	}

	/** Answers /<key>.txt with the key, as plain text. */
	public function serve_key(): void {
		$key = get_option(self::OPTION);
		if (!is_string($key) || $key === '') {
			return;
		}
		$path = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ($path !== '/' . $key . '.txt') {
			return;
		}
		status_header(200);
		header('Content-Type: text/plain; charset=utf-8');
		header('X-Robots-Tag: noindex');
		echo esc_html($key);
		exit;
	}

	public function queue($new, $old, $post): void {
		if ($new !== 'publish' || wp_is_post_revision($post) || wp_is_post_autosave($post) || !is_post_publicly_viewable($post)) {
			return;
		}

		$types = (array) Settings::get('indexnow_post_types');
		if ($types && !in_array($post->post_type, $types, true)) {
			return;
		}

		// Excluded from search engines by an SEO plugin: nothing to announce
		$noindex = get_post_meta($post->ID, '_yoast_wpseo_meta-robots-noindex', true) === '1'
			|| in_array('noindex', (array) get_post_meta($post->ID, 'rank_math_robots', true), true);
		if (apply_filters('sobre_utilities_indexnow_skip', $noindex, $post)) {
			return;
		}

		$url = get_permalink($post);
		if ($url) {
			self::$queue[$url] = true;
		}
	}

	public function send_queue(): void {
		if (self::$queue) {
			self::send(array_keys(self::$queue), false);
			self::$queue = [];
		}
	}

	/**
	 * Sends URLs of this site to IndexNow. Blocking: returns the HTTP code (200 or 202 = accepted), otherwise 0.
	 */
	public static function send(array $urls, bool $blocking = true): int {
		if (wp_get_environment_type() !== 'production') {
			return 0;
		}
		$host = wp_parse_url(home_url(), PHP_URL_HOST);
		// URLs of this site only, 10,000 at most per request (protocol limit)
		$urls = array_slice(array_values(array_unique(array_filter($urls, function ($u) use ($host) {
			return is_string($u) && wp_parse_url($u, PHP_URL_HOST) === $host;
		}))), 0, 10000);
		$key = self::key();
		if (!$urls) {
			return 0;
		}
		$response = wp_remote_post(self::API, [
			'timeout' => $blocking ? 20 : 2,
			'blocking' => $blocking,
			'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
			'body' => wp_json_encode([
				'host' => $host,
				'key' => $key,
				'keyLocation' => home_url('/' . $key . '.txt'),
				'urlList' => $urls,
			]),
		]);

		return $blocking ? (int) wp_remote_retrieve_response_code($response) : 0;
	}

	/** The key, created on first use. */
	public static function key(): string {
		$key = get_option(self::OPTION);
		if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/', $key)) {
			$key = self::regenerate_key();
		}

		return $key;
	}

	public static function regenerate_key(): string {
		$key = bin2hex(random_bytes(16));
		update_option(self::OPTION, $key, false);

		return $key;
	}
}
