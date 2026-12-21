<?php
/**
 * SVG uploads: allowed for the selected roles, every file is sanitized on upload with enshrined/svg-sanitize
 * (scripts, event handlers and remote references removed). A file that cannot be sanitized is rejected.
 */

namespace Sobre\Utilities\Modules;

use enshrined\svgSanitize\Sanitizer;
use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class SvgUpload {

	public function __construct() {
		add_filter('upload_mimes', [$this, 'allow_mime']);
		add_filter('wp_check_filetype_and_ext', [$this, 'fix_filetype'], 10, 4);
		add_filter('wp_handle_upload_prefilter', [$this, 'sanitize_upload'], PHP_INT_MAX);
		add_filter('wp_handle_sideload_prefilter', [$this, 'sanitize_upload'], PHP_INT_MAX);
		add_filter('wp_upload_bits', [$this, 'reject_upload_bits'], PHP_INT_MAX);
		add_filter('wp_prepare_attachment_for_js', [$this, 'media_library_preview'], 10, 2);
		add_filter('wp_generate_attachment_metadata', [$this, 'add_metadata'], 10, 2);
		add_filter('image_downsize', [$this, 'image_downsize'], 10, 3);
	}

	/** The current user has one of the roles allowed in the settings, and can upload files. */
	private function user_allowed(): bool {
		if (!current_user_can('upload_files')) {
			return false;
		}
		$user = wp_get_current_user();

		return (bool) array_intersect((array) $user->roles, (array) Settings::get('svg_roles'));
	}

	public function allow_mime($mimes) {
		if ($this->user_allowed()) {
			$mimes['svg'] = 'image/svg+xml';
		}
		unset($mimes['svgz']);

		return $mimes;
	}

	/** finfo does not always recognize SVG: fix ext and type when the extension is .svg. */
	public function fix_filetype($data, $file, $filename, $mimes) {
		if (!empty($data['ext']) && !empty($data['type'])) {
			return $data;
		}

		$filetype = wp_check_filetype($filename, $mimes);

		if (strtolower((string) $filetype['ext']) === 'svg') {
			$data['ext'] = 'svg';
			$data['type'] = 'image/svg+xml';
		}

		return $data;
	}

	public function sanitize_upload($file) {
		if (!empty($file['error']) || empty($file['name']) || empty($file['tmp_name'])) {
			return $file;
		}

		$filetype = wp_check_filetype($file['name'], ['svg' => 'image/svg+xml']);

		// wp_check_filetype() returns the extension as written: "logo.SVG" gives "SVG"
		if (strtolower((string) $filetype['ext']) !== 'svg') {
			return $file;
		}

		if (!$this->user_allowed()) {
			$file['error'] = __('You are not allowed to upload SVG files.', 'sobre-utilities');
		} elseif (!$this->sanitize_file($file['tmp_name'])) {
			$file['error'] = __('This SVG file could not be sanitized and was rejected.', 'sobre-utilities');
		}

		return $file;
	}

	/** wp_upload_bits() bypasses the upload prefilters: SVG files are refused there. */
	public function reject_upload_bits($upload_bits) {
		if (!is_array($upload_bits)) {
			return $upload_bits;
		}

		$filetype = wp_check_filetype($upload_bits['name'] ?? '', ['svg' => 'image/svg+xml', 'svgz' => 'image/svg+xml']);

		if (in_array(strtolower((string) $filetype['ext']), ['svg', 'svgz'], true)) {
			return __('SVG files cannot be uploaded this way.', 'sobre-utilities');
		}

		return $upload_bits;
	}

	/** Preview of the SVG in the media library grid. */
	public function media_library_preview($response, $attachment) {
		if (($response['mime'] ?? '') !== 'image/svg+xml') {
			return $response;
		}

		$url = $response['url'];
		[$width, $height] = $this->dimensions($attachment->ID) ?? [300, 300];
		[$thumb_width, $thumb_height] = $this->fit($width, $height, 150, 150);

		$response['width'] = $width;
		$response['height'] = $height;
		$response['orientation'] = $height > $width ? 'portrait' : 'landscape';
		$response['image'] = ['src' => $url, 'width' => $width, 'height' => $height];
		$response['thumb'] = ['src' => $url, 'width' => $thumb_width, 'height' => $thumb_height];
		$response['sizes'] = ['full' => ['url' => $url, 'width' => $width, 'height' => $height, 'orientation' => $response['orientation']]];

		return $response;
	}

	/** Stores the SVG dimensions (width/height or viewBox) in its metadata, like a regular image. */
	public function add_metadata($metadata, $attachment_id) {
		if (get_post_mime_type($attachment_id) !== 'image/svg+xml') {
			return $metadata;
		}

		$file = get_attached_file($attachment_id);
		$dimensions = $file ? $this->read_dimensions($file) : null;

		if ($dimensions) {
			$metadata = (array) $metadata;
			$metadata['width'] = $dimensions[0];
			$metadata['height'] = $dimensions[1];
			$metadata['file'] = _wp_relative_upload_path($file);
		}

		return $metadata;
	}

	/** Without this, wp_get_attachment_image() shows a file icon for SVG: return the SVG URL at the requested size. */
	public function image_downsize($downsize, $attachment_id, $size) {
		if (get_post_mime_type($attachment_id) !== 'image/svg+xml') {
			return $downsize;
		}

		$url = wp_get_attachment_url($attachment_id);

		if (!$url) {
			return $downsize;
		}

		[$width, $height] = $this->dimensions($attachment_id) ?? [0, 0];
		$max = $this->size_box($size);

		if ($width && $height && $max) {
			[$width, $height] = $this->fit($width, $height, $max[0], $max[1]);
		}

		return [$url, $width, $height, false];
	}

	/** Dimensions from the metadata, computed and saved if missing (SVG uploaded before this module). */
	private function dimensions($attachment_id): ?array {
		$metadata = wp_get_attachment_metadata($attachment_id);

		if (!empty($metadata['width']) && !empty($metadata['height'])) {
			return [(int) $metadata['width'], (int) $metadata['height']];
		}

		$metadata = $this->add_metadata($metadata ?: [], $attachment_id);

		if (empty($metadata['width']) || empty($metadata['height'])) {
			return null;
		}

		wp_update_attachment_metadata($attachment_id, $metadata);

		return [(int) $metadata['width'], (int) $metadata['height']];
	}

	/** width/height in px or unitless, otherwise the viewBox. */
	private function read_dimensions(string $path): ?array {
		if (!is_readable($path)) {
			return null;
		}

		$previous = libxml_use_internal_errors(true);
		$svg = simplexml_load_file($path, 'SimpleXMLElement', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($svg === false) {
			return null;
		}

		$attributes = $svg->attributes();
		$width = $this->length((string) $attributes->width);
		$height = $this->length((string) $attributes->height);

		if ($width && $height) {
			return [$width, $height];
		}

		$viewbox = preg_split('/[\s,]+/', trim((string) $attributes->viewBox));

		if (count($viewbox) === 4 && (float) $viewbox[2] > 0 && (float) $viewbox[3] > 0) {
			return [(int) round((float) $viewbox[2]), (int) round((float) $viewbox[3])];
		}

		return null;
	}

	/** A usable SVG length: a number alone or in px (%, em... are ignored). */
	private function length(string $value): int {
		return preg_match('/^\s*([0-9.]+)\s*(px)?\s*$/i', $value, $m) && (float) $m[1] > 0 ? (int) round((float) $m[1]) : 0;
	}

	/** Largest box of a requested size ('thumbnail', [w, h]...), or null for 'full'. */
	private function size_box($size): ?array {
		if (is_array($size)) {
			return [(int) ($size[0] ?? 0), (int) ($size[1] ?? 0)];
		}

		$sizes = wp_get_registered_image_subsizes();

		return isset($sizes[$size]) ? [(int) $sizes[$size]['width'], (int) $sizes[$size]['height']] : null;
	}

	/** Shrinks width x height to fit max_w x max_h (0 = no limit), never enlarges. */
	private function fit(int $width, int $height, int $max_width, int $max_height): array {
		$ratio = 1;

		if ($max_width > 0) {
			$ratio = min($ratio, $max_width / $width);
		}
		if ($max_height > 0) {
			$ratio = min($ratio, $max_height / $height);
		}

		return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
	}

	private function sanitize_file(string $path): bool {
		if (!is_file($path) || !is_readable($path) || !wp_is_writable($path)) {
			return false;
		}

		$dirty = file_get_contents($path);

		if ($dirty === false) {
			return false;
		}

		// Any library error rejects the file
		try {
			$sanitizer = new Sanitizer();
			$sanitizer->removeRemoteReferences(true);
			$clean = $sanitizer->sanitize($dirty);
		} catch (\Throwable $e) {
			return false;
		}

		if (!is_string($clean) || trim($clean) === '') {
			return false;
		}

		// Last check, in case of a library gap: no script and no javascript: URL left anywhere (style attributes included)
		if (preg_match('/<\s*script|javascript\s*:/i', $clean)) {
			return false;
		}

		return file_put_contents($path, $clean, LOCK_EX) === strlen($clean);
	}
}
