<?php
/**
 * Settings > Sobre Utilities, in three tabs without JavaScript (native nav-tab links): modules on or off, their
 * settings, and the injected code. Each tab saves only its own values: the code has its own settings group, and the
 * two other tabs share one option merged by Settings::sanitize(). A separate action regenerates the IndexNow key.
 */

namespace Sobre\Utilities\Admin;

use Sobre\Utilities\Modules\CodeInjection;
use Sobre\Utilities\Modules\IndexNow;
use Sobre\Utilities\Settings;

defined('ABSPATH') || exit;

final class SettingsPage {

	const PAGE = 'sobre-utilities';
	const GROUP = 'sobre_utilities';
	const GROUP_CODE = 'sobre_utilities_code';
	const REGENERATE = 'sobre_utilities_indexnow_regenerate';

	public function __construct() {
		add_action('admin_menu', [$this, 'menu']);
		add_action('admin_init', [$this, 'register']);
		add_action('admin_enqueue_scripts', [$this, 'assets']);
		add_action('admin_post_' . self::REGENERATE, [$this, 'regenerate_key']);
		add_filter('plugin_action_links_' . plugin_basename(SOBRE_UTILITIES_FILE), [$this, 'action_link']);
	}

	public function menu(): void {
		add_options_page(__('Sobre Utilities', 'sobre-utilities'), __('Sobre Utilities', 'sobre-utilities'), 'manage_options', self::PAGE, [$this, 'render']);
	}

	public function register(): void {
		register_setting(self::GROUP, Settings::OPTION, ['type' => 'array', 'sanitize_callback' => [Settings::class, 'sanitize'], 'show_in_rest' => false]);
		register_setting(self::GROUP_CODE, CodeInjection::OPTION, ['type' => 'array', 'sanitize_callback' => [CodeInjection::class, 'sanitize'], 'show_in_rest' => false]);
	}

	public function action_link(array $links): array {
		array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(admin_url('options-general.php?page=' . self::PAGE)), esc_html__('Settings', 'sobre-utilities')));

		return $links;
	}

	public function assets($hook): void {
		if ($hook !== 'settings_page_' . self::PAGE) {
			return;
		}
		wp_add_inline_style('wp-admin', '.sobre-list{columns:2 16em;margin:0}.sobre-list li{break-inside:avoid}.sobre-off{opacity:.55}.form-table fieldset{border:0;margin:0;padding:0;min-width:0}');
		// WordPress's own code editor, only on the code tab
		if (sanitize_key(wp_unslash($_GET['tab'] ?? '')) !== 'code') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$editor = wp_enqueue_code_editor(['type' => 'text/html']);
		if ($editor) {
			wp_add_inline_script('code-editor', sprintf('jQuery(function($){$(".sobre-code").each(function(){wp.codeEditor.initialize(this,%s);});});', wp_json_encode($editor)));
			wp_add_inline_style('code-editor', '.CodeMirror{border:1px solid #dcdcde;min-height:160px}');
		}
	}

	/** Module key => [label, description]. */
	private function modules(): array {
		return [
			'duplication' => [__('Content duplication', 'sobre-utilities'), __('A “Duplicate” link in content lists and, from WordPress 7.2, a “Duplicate” action in the ⋮ menu of the block editor. The copy is a draft. WooCommerce products keep their own duplication.', 'sobre-utilities')],
			'svg' => [__('SVG uploads', 'sobre-utilities'), __('SVG files can be uploaded by the selected roles. Every file is sanitized on upload (scripts, events and remote references removed); a file that cannot be sanitized is rejected.', 'sobre-utilities')],
			'code_injection' => [__('Code injection', 'sobre-utilities'), __('Code typed in the “Code injection” tab is added to the public site, never to the admin.', 'sobre-utilities')],
			'revisions' => [__('Revisions limit', 'sobre-utilities'), __('Keeps a set number of revisions per content; older ones are deleted. A WP_POST_REVISIONS value set in wp-config.php always wins.', 'sobre-utilities')],
			'email_obfuscation' => [__('E-mail obfuscation', 'sobre-utilities'), __('E-mail addresses and mailto: links on the public site are hidden from address harvesters and keep working for visitors.', 'sobre-utilities')],
			'indexnow' => [__('IndexNow', 'sobre-utilities'), __('Each time public content is published or updated, its URL is sent to Bing and the other IndexNow search engines (not Google). Production sites only. Content excluded from search engines in Yoast SEO or Rank Math is not sent.', 'sobre-utilities')],
			'new_tab' => [__('New-tab links', 'sobre-utilities'), __('Links opening a new tab get a title repeating their label followed by a warning, as accessibility guidelines require, and an arrow ↗ that can be turned off.', 'sobre-utilities')],
		];
	}

	/** Tab key => label. */
	private function tabs(): array {
		return [
			'modules' => __('Modules', 'sobre-utilities'),
			'settings' => __('Settings', 'sobre-utilities'),
			'code' => __('Code injection', 'sobre-utilities'),
		];
	}

	public function render(): void {
		if (!current_user_can('manage_options')) {
			return;
		}
		$tabs = $this->tabs();
		$tab = sanitize_key(wp_unslash($_GET['tab'] ?? 'modules')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset($tabs[$tab]) ? $tab : 'modules';
		?>
		<div class="wrap">
			<h1><?php esc_html_e('Sobre Utilities', 'sobre-utilities'); ?></h1>
			<p class="description">
				<?php
				/* translators: %s: link to the author's site */
				printf(esc_html__('Small utilities, nothing more, by %s.', 'sobre-utilities'), '<a href="https://adoptunsite.fr/" target="_blank" rel="noopener">Adopt\'un site</a>');
				?>
			</p>
			<?php if (isset($_GET['sobre-key'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e('A new IndexNow key has been created.', 'sobre-utilities'); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Settings sections', 'sobre-utilities'); ?>">
				<?php foreach ($tabs as $key => $label) : ?>
					<a href="<?php echo esc_url(admin_url('options-general.php?page=' . self::PAGE . '&tab=' . $key)); ?>" class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ($tab === 'code') {
				$this->render_code();
			} else {
				$this->render_settings($tab);
			}
			?>
		</div>
		<?php
	}

	private function render_settings(string $tab): void {
		$s = Settings::all();
		$name = Settings::OPTION;
		?>
		<form method="post" action="options.php">
			<?php settings_fields(self::GROUP); ?>
			<input type="hidden" name="<?php echo esc_attr($name . '[_tab]'); ?>" value="<?php echo esc_attr($tab); ?>">
			<?php if ($tab === 'modules') : ?>
				<table class="form-table" role="presentation">
					<?php foreach ($this->modules() as $key => [$label, $description]) : ?>
						<tr>
							<th scope="row"><?php echo esc_html($label); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr($name . '[modules][' . $key . ']'); ?>" value="1" <?php checked(!empty($s['modules'][$key])); ?>> <?php esc_html_e('Enabled', 'sobre-utilities'); ?></label>
								<p class="description"><?php echo esc_html($description); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php else : ?>
				<?php $this->render_module_settings($s, $name); ?>
			<?php endif; ?>
			<?php submit_button(); ?>
		</form>
		<?php
		if ($tab === 'settings' && $s['modules']['indexnow']) {
			$this->render_indexnow_key();
		}
	}

	private function render_module_settings(array $s, string $name): void {
		$types = get_post_types(['show_ui' => true], 'objects');
		unset($types['attachment'], $types['wp_block'], $types['wp_navigation'], $types['wp_template'], $types['wp_template_part'], $types['wp_global_styles'], $types['wp_font_family'], $types['wp_font_face']);
		$public_types = get_post_types(['public' => true], 'objects');
		unset($public_types['attachment']);
		?>
		<table class="form-table" role="presentation">
					<tr class="<?php echo $s['modules']['duplication'] ? '' : 'sobre-off'; ?>">
						<th scope="row"><?php esc_html_e('Duplicate these post types', 'sobre-utilities'); ?></th>
						<td><fieldset<?php disabled(!$s['modules']['duplication']); ?>>
							<ul class="sobre-list">
								<?php foreach ($types as $type) : ?>
									<li><label><input type="checkbox" name="<?php echo esc_attr($name . '[duplication_post_types][]'); ?>" value="<?php echo esc_attr($type->name); ?>" <?php checked(in_array($type->name, $s['duplication_post_types'], true)); ?>> <?php echo esc_html($type->labels->name); ?></label></li>
								<?php endforeach; ?>
							</ul>
							<p class="description"><?php esc_html_e('None checked: every post type.', 'sobre-utilities'); ?></p>
						</fieldset><?php $this->off_note($s, 'duplication'); ?></td>
					</tr>
					<tr class="<?php echo $s['modules']['svg'] ? '' : 'sobre-off'; ?>">
						<th scope="row"><?php esc_html_e('Roles allowed to upload SVG', 'sobre-utilities'); ?></th>
						<td><fieldset<?php disabled(!$s['modules']['svg']); ?>>
							<ul class="sobre-list">
								<?php foreach (wp_roles()->get_names() as $role => $role_name) : ?>
									<li><label><input type="checkbox" name="<?php echo esc_attr($name . '[svg_roles][]'); ?>" value="<?php echo esc_attr($role); ?>" <?php checked(in_array($role, $s['svg_roles'], true)); ?>> <?php echo esc_html(translate_user_role($role_name)); ?></label></li>
								<?php endforeach; ?>
							</ul>
							<p class="description"><?php esc_html_e('The role must also be able to upload files.', 'sobre-utilities'); ?></p>
						</fieldset><?php $this->off_note($s, 'svg'); ?></td>
					</tr>
					<tr class="<?php echo $s['modules']['revisions'] ? '' : 'sobre-off'; ?>">
						<th scope="row"><label for="sobre-revisions"><?php esc_html_e('Revisions to keep', 'sobre-utilities'); ?></label></th>
						<td><fieldset<?php disabled(!$s['modules']['revisions']); ?>>
							<input type="number" id="sobre-revisions" min="0" max="100" class="small-text" name="<?php echo esc_attr($name . '[revisions_limit]'); ?>" value="<?php echo esc_attr((string) $s['revisions_limit']); ?>">
							<p class="description"><?php esc_html_e('For every post type (0 = no revisions).', 'sobre-utilities'); ?></p>
							<?php if (WP_POST_REVISIONS !== true) : ?>
								<p class="description"><strong><?php esc_html_e('WP_POST_REVISIONS is set in wp-config.php: it wins over these settings.', 'sobre-utilities'); ?></strong></p>
							<?php endif; ?>
						</fieldset><?php $this->off_note($s, 'revisions'); ?></td>
					</tr>
					<tr class="<?php echo $s['modules']['indexnow'] ? '' : 'sobre-off'; ?>">
						<th scope="row"><?php esc_html_e('IndexNow: post types', 'sobre-utilities'); ?></th>
						<td><fieldset<?php disabled(!$s['modules']['indexnow']); ?>>
							<ul class="sobre-list">
								<?php foreach ($public_types as $type) : ?>
									<li><label><input type="checkbox" name="<?php echo esc_attr($name . '[indexnow_post_types][]'); ?>" value="<?php echo esc_attr($type->name); ?>" <?php checked(in_array($type->name, $s['indexnow_post_types'], true)); ?>> <?php echo esc_html($type->labels->name); ?></label></li>
								<?php endforeach; ?>
							</ul>
							<p class="description"><?php esc_html_e('None checked: every public post type.', 'sobre-utilities'); ?></p>
						</fieldset><?php $this->off_note($s, 'indexnow'); ?></td>
					</tr>
					<tr class="<?php echo $s['modules']['new_tab'] ? '' : 'sobre-off'; ?>">
						<th scope="row"><label for="sobre-new-tab"><?php esc_html_e('New-tab warning', 'sobre-utilities'); ?></label></th>
						<td><fieldset<?php disabled(!$s['modules']['new_tab']); ?>>
							<input type="text" id="sobre-new-tab" class="regular-text" name="<?php echo esc_attr($name . '[new_tab_label]'); ?>" value="<?php echo esc_attr($s['new_tab_label']); ?>" placeholder="<?php echo esc_attr__('(new window)', 'sobre-utilities'); ?>">
							<p class="description"><?php esc_html_e('Added after the link label in its title. Empty: the default text, in the site language.', 'sobre-utilities'); ?></p>
						</fieldset><?php $this->off_note($s, 'new_tab'); ?></td>
					</tr>
					<tr class="<?php echo $s['modules']['new_tab'] ? '' : 'sobre-off'; ?>">
						<th scope="row"><?php esc_html_e('New-tab arrow', 'sobre-utilities'); ?></th>
						<td><fieldset<?php disabled(!$s['modules']['new_tab']); ?>>
							<label><input type="checkbox" name="<?php echo esc_attr($name . '[new_tab_icon]'); ?>" value="1" <?php checked($s['new_tab_icon']); ?>> <?php esc_html_e('Show an arrow ↗ after links opening a new tab', 'sobre-utilities'); ?></label>
							<p class="description"><?php esc_html_e('Not after links holding an image. Screen readers skip it: they read the title.', 'sobre-utilities'); ?></p>
						</fieldset><?php $this->off_note($s, 'new_tab'); ?></td>
					</tr>
		</table>
		<?php
	}

	/** Under the settings of a disabled module: they are kept, and changed once the module is enabled. */
	private function off_note(array $s, string $module): void {
		if (!empty($s['modules'][$module])) {
			return;
		}
		printf(
			'<p class="description">%s <a href="%s">%s</a></p>',
			esc_html__('Module disabled: its settings are kept.', 'sobre-utilities'),
			esc_url(admin_url('options-general.php?page=' . self::PAGE . '&tab=modules')),
			esc_html__('Enable it in the Modules tab', 'sobre-utilities')
		);
	}

	private function render_code(): void {
		$code = CodeInjection::snippets();
		?>
		<form method="post" action="options.php">
			<?php settings_fields(self::GROUP_CODE); ?>
			<?php if (!Settings::enabled('code_injection')) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e('The code injection module is disabled: this code is kept but not added to the site.', 'sobre-utilities'); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e('Analytics, pixels, meta tags, consent scripts... A tracking script must stay subject to the visitor’s consent.', 'sobre-utilities'); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach (CodeInjection::labels() as $zone => $label) : ?>
					<tr>
						<th scope="row"><label for="sobre-code-<?php echo esc_attr($zone); ?>"><?php echo esc_html($label); ?></label></th>
						<td><textarea id="sobre-code-<?php echo esc_attr($zone); ?>" class="sobre-code widefat" rows="8" name="<?php echo esc_attr(CodeInjection::OPTION . '[' . $zone . ']'); ?>"><?php echo esc_textarea($code[$zone]); ?></textarea></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private function render_indexnow_key(): void {
		$key = IndexNow::key();
		?>
		<h2><?php esc_html_e('IndexNow key', 'sobre-utilities'); ?></h2>
		<p>
			<?php
			/* translators: %s: URL of the key file */
			printf(esc_html__('Key file: %s', 'sobre-utilities'), '<a href="' . esc_url(home_url('/' . $key . '.txt')) . '" target="_blank" rel="noopener">' . esc_html(home_url('/' . $key . '.txt')) . '</a>');
			?>
		</p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr(self::REGENERATE); ?>">
			<?php wp_nonce_field(self::REGENERATE); ?>
			<?php submit_button(__('Create a new key', 'sobre-utilities'), 'secondary', 'submit', false); ?>
		</form>
		<?php
	}

	public function regenerate_key(): void {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You are not allowed to do this.', 'sobre-utilities'), 403);
		}
		check_admin_referer(self::REGENERATE);
		IndexNow::regenerate_key();
		wp_safe_redirect(add_query_arg('sobre-key', '1', admin_url('options-general.php?page=' . self::PAGE . '&tab=settings')));
		exit;
	}
}
