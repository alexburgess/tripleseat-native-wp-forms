<?php
/**
 * Plugin Name: Tripleseat Forms
 * Description: Renders a native WordPress lead form and submits to the Tripleseat Lead API without an iframe.
 * Version: 1.11.0
 * Author: Alex Burgess
 * Author URI: https://thisisa.intentionallyblank.page
 */

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('Tripleseat_Native_Lead_Form')) {
	final class Tripleseat_Native_Lead_Form {
		private const NONCE_ACTION = 'tripleseat_lead_form_submit';
		private const NONCE_NAME = 'tripleseat_lead_form_nonce';
		private const ACTION_FIELD = 'tripleseat_lead_form_action';
		private const ACTION_VALUE = 'submit_tripleseat_lead';
		private const OPTION_NAME = 'tripleseat_native_lead_form_settings';
		private const SETTINGS_GROUP = 'tripleseat_native_lead_form_settings_group';
		private const SETTINGS_PAGE_SLUG = 'tripleseat-native-lead-form';
		private const DEFAULT_ENDPOINT_BASE_URL = 'https://api.tripleseat.com/v1/leads/create.js';
		private const API_BASE_URL = 'https://api.tripleseat.com/v1';
		private const API_CACHE_TTL = 300;
		private const TRACKING_COOKIE_DAYS = 30;

		public function __construct() {
			add_shortcode('tripleseat_lead_form', array($this, 'render_shortcode'));
			add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_plugin_action_links'));
			add_action('wp_ajax_tripleseat_save_shortcode_bubbles', array($this, 'ajax_save_shortcode_bubbles'));
			if (is_admin()) {
				add_action('admin_menu', array($this, 'register_settings_page'));
				add_action('admin_init', array($this, 'register_settings'));
				add_action('admin_head', array($this, 'render_admin_menu_icon_css'));
				add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
			}
		}

		public function add_plugin_action_links($links) {
			$settings_url = admin_url('admin.php?page=' . self::SETTINGS_PAGE_SLUG);
			$settings_link = '<a href="' . esc_url($settings_url) . '">Settings</a>';
			array_unshift($links, $settings_link);

			return $links;
		}

		public function register_settings_page() {
			add_menu_page(
				'Tripleseat Forms',
				'Tripleseat Forms',
				'manage_options',
				self::SETTINGS_PAGE_SLUG,
				array($this, 'render_settings_page'),
				'none',
				58
			);
		}

		public function render_admin_menu_icon_css() {
			$menu_icon_data_uri = $this->menu_icon_data_uri();
			if ('' === $menu_icon_data_uri) {
				return;
			}
			?>
			<style>
			#toplevel_page_<?php echo esc_attr(self::SETTINGS_PAGE_SLUG); ?> .wp-menu-image img {
				display: none !important;
			}
			#toplevel_page_<?php echo esc_attr(self::SETTINGS_PAGE_SLUG); ?> .wp-menu-image {
				display: flex;
				align-items: center;
				justify-content: center;
				width: 36px;
				height: 34px;
			}
			#toplevel_page_<?php echo esc_attr(self::SETTINGS_PAGE_SLUG); ?> .wp-menu-image::before {
				content: '';
				display: block;
				width: 20px;
				height: 20px;
				margin: 0 !important;
				padding: 0 !important;
				line-height: 1 !important;
				background-color: currentColor;
				-webkit-mask-image: url("<?php echo esc_attr($menu_icon_data_uri); ?>");
				-webkit-mask-repeat: no-repeat;
				-webkit-mask-position: center;
				-webkit-mask-size: 20px 20px;
				mask-image: url("<?php echo esc_attr($menu_icon_data_uri); ?>");
				mask-repeat: no-repeat;
				mask-position: center;
				mask-size: 20px 20px;
				opacity: 0.85;
			}
			#toplevel_page_<?php echo esc_attr(self::SETTINGS_PAGE_SLUG); ?>:hover .wp-menu-image::before,
			#toplevel_page_<?php echo esc_attr(self::SETTINGS_PAGE_SLUG); ?>.wp-has-current-submenu .wp-menu-image::before,
			#toplevel_page_<?php echo esc_attr(self::SETTINGS_PAGE_SLUG); ?>.current .wp-menu-image::before {
				opacity: 1;
			}
			</style>
			<?php
		}

		public function enqueue_admin_assets() {
			$page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
			if (self::SETTINGS_PAGE_SLUG !== $page) {
				return;
			}

			$active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'forms';
			if ('styles' !== $active_tab) {
				return;
			}

			$editor_settings = wp_enqueue_code_editor(array('type' => 'text/css'));
			if (!is_array($editor_settings)) {
				return;
			}

			wp_enqueue_style('wp-codemirror');
			wp_enqueue_script('wp-theme-plugin-editor');

			$inline_script = 'window.addEventListener("load", function () {' .
				'if (!window.wp || !wp.codeEditor) { return; }' .
				'wp.codeEditor.initialize("tripleseat-custom-input-css", ' . wp_json_encode($editor_settings) . ');' .
				'});';
			wp_add_inline_script('wp-theme-plugin-editor', $inline_script);
		}

		private function font_awesome_css_url() {
			$font_awesome_css_path = plugin_dir_path(__FILE__) . 'assets/fontawesome/css/all.min.css';
			if (!file_exists($font_awesome_css_path)) {
				return '';
			}

			return plugin_dir_url(__FILE__) . 'assets/fontawesome/css/all.min.css';
		}

		private function enqueue_font_awesome_style() {
			$font_awesome_css_url = $this->font_awesome_css_url();
			if ('' === $font_awesome_css_url) {
				return;
			}

			wp_enqueue_style('tripleseat-native-lead-form-fa', $font_awesome_css_url, array(), '6.5.2');

			$duotone_path = plugin_dir_path(__FILE__) . 'assets/fontawesome/css/duotone.min.css';
			if (file_exists($duotone_path)) {
				$duotone_url = plugin_dir_url(__FILE__) . 'assets/fontawesome/css/duotone.min.css';
				wp_enqueue_style('tripleseat-native-lead-form-fa-duotone', $duotone_url, array('tripleseat-native-lead-form-fa'), '6.5.2');
			}
		}

		private function menu_icon_data_uri() {
			static $data_uri = null;
			if (null !== $data_uri) {
				return $data_uri;
			}

			$icon_path = plugin_dir_path(__FILE__) . 'tripleseat.svg';
			if (!file_exists($icon_path)) {
				$data_uri = '';
				return $data_uri;
			}

			$svg_contents = file_get_contents($icon_path);
			if (false === $svg_contents || '' === trim((string) $svg_contents)) {
				$data_uri = '';
				return $data_uri;
			}

			$view_box = '0 0 20 20';
			if (preg_match('/viewBox="([^"]+)"/i', (string) $svg_contents, $view_box_match)) {
				$candidate_view_box = trim((string) $view_box_match[1]);
				$candidate_view_box = preg_replace('/[^0-9\.\-\s]/', '', $candidate_view_box);
				if (is_string($candidate_view_box) && '' !== trim($candidate_view_box)) {
					$view_box = trim($candidate_view_box);
				}
			}

			$path_data = '';
			if (preg_match('/<path(?![^>]*class=)[^>]*d="([^"]+)"/i', (string) $svg_contents, $path_match)) {
				$path_data = (string) $path_match[1];
			} elseif (preg_match('/<path[^>]*d="([^"]+)"/i', (string) $svg_contents, $fallback_path_match)) {
				$path_data = (string) $fallback_path_match[1];
			}

			$path_data = preg_replace('/[^A-Za-z0-9,\.\-\s]/', '', $path_data);
			if (!is_string($path_data) || '' === trim($path_data)) {
				$data_uri = '';
				return $data_uri;
			}

			$menu_icon_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . $view_box . '"><path fill="#000" d="' . trim($path_data) . '"/></svg>';
			$data_uri = 'data:image/svg+xml;base64,' . base64_encode($menu_icon_svg);

			return $data_uri;
		}

		public function register_settings() {
			$api_settings_page = self::SETTINGS_PAGE_SLUG . '_api';
			$styles_settings_page = self::SETTINGS_PAGE_SLUG . '_styles';

			register_setting(
				self::SETTINGS_GROUP,
				self::OPTION_NAME,
				array($this, 'sanitize_settings')
			);

			add_settings_section(
				'tripleseat_native_lead_form_api',
				'Tripleseat API Settings',
				array($this, 'render_api_settings_section_intro'),
				$api_settings_page
			);

			add_settings_field(
				'public_key',
				'Public API Key',
				array($this, 'render_public_key_field'),
				$api_settings_page,
				'tripleseat_native_lead_form_api'
			);

			add_settings_field(
				'endpoint_base_url',
				'Endpoint Base URL',
				array($this, 'render_endpoint_base_url_field'),
				$api_settings_page,
				'tripleseat_native_lead_form_api'
			);

			add_settings_field(
				'default_success_message',
				'Default Success Message',
				array($this, 'render_default_success_message_field'),
				$api_settings_page,
				'tripleseat_native_lead_form_api'
			);

			add_settings_section(
				'tripleseat_native_lead_form_styles',
				'Form Styles',
				array($this, 'render_styles_settings_section_intro'),
				$styles_settings_page
			);

			add_settings_field(
				'custom_input_css',
				'Input CSS',
				array($this, 'render_custom_input_css_field'),
				$styles_settings_page,
				'tripleseat_native_lead_form_styles'
			);
		}

			public function sanitize_settings($input) {
				$existing = $this->get_settings();
				$sanitized = $existing;

			if (is_array($input)) {
				if (isset($input['public_key'])) {
					$sanitized['public_key'] = sanitize_text_field((string) $input['public_key']);
				}
				if (isset($input['endpoint_base_url'])) {
					$sanitized['endpoint_base_url'] = esc_url_raw((string) $input['endpoint_base_url']);
				}
				if (isset($input['default_success_message'])) {
					$sanitized['default_success_message'] = sanitize_text_field((string) $input['default_success_message']);
				}
				if (isset($input['custom_input_css'])) {
					$raw_css = (string) wp_unslash($input['custom_input_css']);
					$sanitized['custom_input_css'] = trim(wp_strip_all_tags($raw_css));
				}
					if (isset($input['saved_shortcodes_json'])) {
						$decoded = json_decode((string) $input['saved_shortcodes_json'], true);
						if (is_array($decoded)) {
							$sanitized['saved_shortcodes'] = $this->sanitize_saved_shortcodes($decoded);
						}
					}
					if (isset($input['saved_shortcodes']) && is_array($input['saved_shortcodes'])) {
						$sanitized['saved_shortcodes'] = $this->sanitize_saved_shortcodes($input['saved_shortcodes']);
					}
				}

			if (empty($sanitized['endpoint_base_url'])) {
				$sanitized['endpoint_base_url'] = self::DEFAULT_ENDPOINT_BASE_URL;
			}

			return $sanitized;
		}

		public function render_settings_page() {
			if (!current_user_can('manage_options')) {
				return;
			}

			$active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'forms';
			if (!in_array($active_tab, array('forms', 'api-connection', 'styles'), true)) {
				$active_tab = 'forms';
			}

				$forms_tab_url = add_query_arg(
					array(
						'page' => self::SETTINGS_PAGE_SLUG,
						'tab'  => 'forms',
					),
					admin_url('admin.php')
				);
				$api_connection_tab_url = add_query_arg(
					array(
						'page' => self::SETTINGS_PAGE_SLUG,
						'tab'  => 'api-connection',
					),
					admin_url('admin.php')
				);
				$styles_tab_url = add_query_arg(
					array(
						'page' => self::SETTINGS_PAGE_SLUG,
						'tab'  => 'styles',
					),
					admin_url('admin.php')
				);
				$refresh_url = wp_nonce_url(
					add_query_arg(
						array(
							'page'                        => self::SETTINGS_PAGE_SLUG,
							'tab'                         => 'forms',
							'tripleseat_refresh_api_data' => '1',
						),
						admin_url('admin.php')
					),
					'tripleseat_refresh_api_data'
				);

			$api_data = array(
				'locations'        => array(),
				'lead_forms'       => array(),
				'lead_sources'     => array(),
				'referral_sources' => array(),
				'error'            => '',
			);
			if ('forms' === $active_tab) {
				$api_data = $this->get_api_reference_data();
			}

			if (isset($_GET['tripleseat_refresh_api_data']) && '1' === (string) $_GET['tripleseat_refresh_api_data'] && check_admin_referer('tripleseat_refresh_api_data')) {
				$this->clear_api_reference_cache();
				$api_data = $this->get_api_reference_data(true);
			}

				$font_awesome_css_url = $this->font_awesome_css_url();
				$settings_logo_mask_uri = $this->menu_icon_data_uri();

				?>
				<div class="wrap">
					<?php if ('' !== $font_awesome_css_url) : ?>
						<link rel="stylesheet" href="<?php echo esc_url($font_awesome_css_url); ?>">
					<?php endif; ?>
					<style>
					#tripleseat-admin-heading {
						display: flex;
						align-items: center;
						gap: 12px;
						margin-bottom: 10px;
					}
					#tripleseat-admin-heading h1 {
						margin: 0;
					}
					#tripleseat-admin-heading .tripleseat-admin-logo {
						width: 36px;
						height: 36px;
						display: inline-block;
						flex: 0 0 auto;
						background-color: #1d2327;
						-webkit-mask-repeat: no-repeat;
						-webkit-mask-position: center;
						-webkit-mask-size: contain;
						mask-repeat: no-repeat;
						mask-position: center;
						mask-size: contain;
					}
					<?php if ('' !== $settings_logo_mask_uri) : ?>
					#tripleseat-admin-heading .tripleseat-admin-logo {
						-webkit-mask-image: url("<?php echo esc_attr($settings_logo_mask_uri); ?>");
						mask-image: url("<?php echo esc_attr($settings_logo_mask_uri); ?>");
					}
					<?php endif; ?>
					#tripleseat-settings-tabs .nav-tab {
						display: inline-flex;
						align-items: center;
						gap: 4px;
					}
				#tripleseat-settings-tabs .nav-tab .ts-tab-icon {
					margin-right: 6px;
					color: #98a2b3;
					transition: color 140ms ease;
				}
				#tripleseat-settings-tabs .nav-tab:hover .ts-tab-icon,
				#tripleseat-settings-tabs .nav-tab.nav-tab-active .ts-tab-icon {
					color: var(--ts-tab-color, #2563eb);
					}
					</style>
					<div id="tripleseat-admin-heading">
						<?php if ('' !== $settings_logo_mask_uri) : ?>
							<span class="tripleseat-admin-logo" aria-hidden="true"></span>
						<?php endif; ?>
						<h1>Tripleseat Forms</h1>
					</div>
					<?php if (function_exists('settings_errors')) : ?>
						<?php settings_errors(); ?>
					<?php endif; ?>
				<h2 class="nav-tab-wrapper" id="tripleseat-settings-tabs">
					<a href="<?php echo esc_url($forms_tab_url); ?>" class="nav-tab <?php echo 'forms' === $active_tab ? 'nav-tab-active' : ''; ?>" style="--ts-tab-color:#2563eb;">
						<i class="fa-duotone fa-screwdriver-wrench ts-tab-icon" aria-hidden="true"></i>Forms
					</a>
					<a href="<?php echo esc_url($api_connection_tab_url); ?>" class="nav-tab <?php echo 'api-connection' === $active_tab ? 'nav-tab-active' : ''; ?>" style="--ts-tab-color:#16a34a;">
						<i class="fa-duotone fa-plug-circle-bolt ts-tab-icon" aria-hidden="true"></i>API connection
					</a>
					<a href="<?php echo esc_url($styles_tab_url); ?>" class="nav-tab <?php echo 'styles' === $active_tab ? 'nav-tab-active' : ''; ?>" style="--ts-tab-color:#ea580c;">
						<i class="fa-duotone fa-palette ts-tab-icon" aria-hidden="true"></i>Styles
					</a>
				</h2>

				<?php if ('forms' === $active_tab) : ?>
					<p><a class="button" href="<?php echo esc_url($refresh_url); ?>">Refresh API Data</a></p>
					<?php if (!empty($api_data['error'])) : ?>
						<div class="notice notice-warning inline"><p><?php echo esc_html($api_data['error']); ?></p></div>
					<?php endif; ?>
					<?php $this->render_shortcode_builder($api_data); ?>
				<?php elseif ('api-connection' === $active_tab) : ?>
					<form method="post" action="options.php">
						<?php
						settings_fields(self::SETTINGS_GROUP);
						do_settings_sections(self::SETTINGS_PAGE_SLUG . '_api');
						submit_button('Save API Connection');
						?>
					</form>
				<?php else : ?>
					<form method="post" action="options.php">
						<?php
						settings_fields(self::SETTINGS_GROUP);
						do_settings_sections(self::SETTINGS_PAGE_SLUG . '_styles');
						submit_button();
						?>
					</form>
				<?php endif; ?>
			</div>
			<?php
		}

		private function render_shortcode_builder(array $api_data) {
			$settings = $this->get_settings();
			$locations = isset($api_data['locations']) && is_array($api_data['locations']) ? $api_data['locations'] : array();
			$lead_forms = isset($api_data['lead_forms']) && is_array($api_data['lead_forms']) ? $api_data['lead_forms'] : array();
			$lead_sources = isset($api_data['lead_sources']) && is_array($api_data['lead_sources']) ? $api_data['lead_sources'] : array();
			$referral_sources = isset($api_data['referral_sources']) && is_array($api_data['referral_sources']) ? $api_data['referral_sources'] : array();
			$field_definitions = $this->form_field_definitions();
			$default_visible_fields = $this->default_visible_field_keys();
			$default_required_fields = $this->default_required_field_keys();
			$default_icon_fields = $this->default_icon_field_keys();
				$saved_shortcodes_raw = isset($settings['saved_shortcodes']) && is_array($settings['saved_shortcodes'])
					? $this->sanitize_saved_shortcodes($settings['saved_shortcodes'])
					: array();
				$saved_shortcodes = $this->attach_shortcode_usage($saved_shortcodes_raw);
				$builder_ajax_nonce = wp_create_nonce('tripleseat_save_shortcode_bubbles');
			?>
			<style>
			#tripleseat-shortcode-builder-wrap {
				max-width: 1100px;
			}
			#tripleseat-shortcode-builder-wrap .ts-admin-card {
				background: #fff;
				border: 1px solid #d7dce6;
				border-radius: 8px;
				padding: 16px 18px;
				margin: 0 0 16px;
				box-shadow: 0 1px 2px rgba(16, 24, 40, 0.04);
			}
			#tripleseat-shortcode-builder-wrap .ts-admin-card h3 {
				margin-top: 0;
				margin-bottom: 8px;
				display: inline-flex;
				align-items: center;
				gap: 8px;
			}
			#tripleseat-shortcode-builder-wrap .ts-icon-label {
				display: inline-flex;
				align-items: center;
				gap: 8px;
			}
			#tripleseat-shortcode-builder-wrap .ts-row-icon {
				color: #98a2b3;
				transition: color 140ms ease;
			}
			#tripleseat-shortcode-builder-wrap .ts-row-icon.is-changed {
				color: var(--ts-active-color, #2563eb);
			}
			#tripleseat-shortcode-builder .ts-builder-checklist {
				display: grid;
				grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
				gap: 6px 12px;
				max-width: 900px;
			}
			#tripleseat-shortcode-builder .ts-route-row {
				display: flex;
				flex-wrap: wrap;
				gap: 8px;
				margin-bottom: 8px;
			}
			#tripleseat-shortcode-builder .ts-field-matrix {
				display: grid;
				gap: 8px;
				max-width: 900px;
			}
			#tripleseat-shortcode-builder .ts-field-row {
				display: grid;
				grid-template-columns: minmax(220px, 1fr) 92px 92px 92px;
				gap: 12px;
				align-items: center;
				padding: 8px 10px;
				border: 1px solid #d7dce6;
				border-radius: 6px;
				background: #fff;
			}
			#tripleseat-shortcode-builder .ts-field-head {
				font-weight: 600;
				background: #f5f7fb;
			}
			#tripleseat-shortcode-builder .ts-field-row label {
				display: inline-flex;
				align-items: center;
				gap: 6px;
			}
			.ts-chip-list {
				display: flex;
				flex-wrap: wrap;
				gap: 8px;
				margin-top: 8px;
			}
			.ts-chip {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				padding: 9px 14px;
				border-radius: 999px;
				border: 1px solid #ccd2e1;
				background: #f7f9fc;
			}
			#ts-existing-forms-card .ts-chip {
				font-size: 14px;
				padding: 11px 16px;
				gap: 8px;
			}
			#ts-existing-forms-card .ts-chip code {
				font-size: 12px;
			}
			.ts-chip code {
				font-size: 11px;
			}
				.ts-chip button {
					border: 0;
					background: transparent;
				cursor: pointer;
				font-size: 11px;
				padding: 0;
					color: #1d4ed8;
				}
				#ts-existing-forms-card .ts-chip.ts-chip-saved {
					display: flex;
					flex-direction: column;
					align-items: flex-start;
					border-radius: 14px;
					gap: 6px;
					min-width: 280px;
				}
				#ts-existing-forms-card .ts-chip-title {
					display: block;
					line-height: 1.3;
				}
				#ts-existing-forms-card .ts-chip-title code {
					font-size: 13px;
				}
				#ts-existing-forms-card .ts-chip-actions {
					display: inline-flex;
					flex-wrap: wrap;
					gap: 6px;
				}
				#ts-existing-forms-card .ts-chip-usage {
					display: block;
					font-size: 11px;
					color: #475467;
					line-height: 1.45;
				}
				#ts-existing-forms-card .ts-chip-usage a {
					color: #1d4ed8;
					text-decoration: none;
				}
				#ts-existing-forms-card .ts-chip-usage a:hover {
					text-decoration: underline;
				}
			#ts-builder-duplicate-warning {
				color: #a00;
				display: none;
				margin-top: 6px;
			}
			</style>
			<div id="tripleseat-shortcode-builder-wrap">
				<div class="ts-admin-card" id="ts-existing-forms-card">
					<h3><i class="fa-duotone fa-layer-group" aria-hidden="true"></i> Existing forms</h3>
					<p class="description">Saved forms are reusable and unique by WordPress Form ID. Use <strong>edit</strong> to load one into the builder.</p>
					<div class="ts-chip-list" id="ts-builder-saved-bubbles"></div>
				</div>

				<div class="ts-admin-card">
					<h3><i class="fa-duotone fa-screwdriver-wrench" aria-hidden="true"></i> Shortcode builder</h3>
					<p class="description">Configure form behavior, then copy or save the generated shortcode.</p>
			<table class="form-table" role="presentation" id="tripleseat-shortcode-builder">
				<tbody>
					<tr id="ts-row-form-id">
						<th scope="row"><label for="ts-builder-form-id"><span class="ts-icon-label"><i class="fa-duotone fa-id-card ts-row-icon" aria-hidden="true"></i> WordPress Form ID</span></label></th>
						<td>
							<input type="text" id="ts-builder-form-id" class="regular-text" value="" placeholder="wedding-events-form">
							<p id="ts-builder-duplicate-warning"><strong>This WordPress Form ID is already saved as a form.</strong></p>
						</td>
					</tr>
					<tr id="ts-row-build-mode">
						<th scope="row"><span class="ts-icon-label"><i class="fa-duotone fa-toggle-on ts-row-icon" aria-hidden="true"></i> Targeting mode</span></th>
						<td>
							<label style="margin-right:16px;">
								<input type="radio" name="ts-builder-mode" id="ts-builder-mode-single" value="single" checked>
								Single location + form + source
							</label>
							<label>
								<input type="radio" name="ts-builder-mode" id="ts-builder-mode-routes" value="routes">
								Location routing pairs
							</label>
						</td>
					</tr>
					<tr id="ts-row-submit-label">
						<th scope="row"><label for="ts-builder-submit-label"><span class="ts-icon-label"><i class="fa-duotone fa-paper-plane ts-row-icon" aria-hidden="true"></i> Submit Button Label</span></label></th>
						<td><input type="text" id="ts-builder-submit-label" class="regular-text" value="Submit"></td>
					</tr>
					<tr id="ts-row-location-id">
						<th scope="row"><label for="ts-builder-location-id"><span class="ts-icon-label"><i class="fa-duotone fa-location-dot ts-row-icon" aria-hidden="true"></i> Single Location *</span></label></th>
						<td>
							<select id="ts-builder-location-id">
								<option value="">Select a location</option>
								<?php foreach ($locations as $location) : ?>
									<option value="<?php echo esc_attr($location['id']); ?>">
										<?php echo esc_html($location['name'] . ' (ID ' . $location['id'] . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr id="ts-row-lead-form-id">
						<th scope="row"><label for="ts-builder-lead-form-id"><span class="ts-icon-label"><i class="fa-duotone fa-file-lines ts-row-icon" aria-hidden="true"></i> Single Lead Form *</span></label></th>
						<td>
							<select id="ts-builder-lead-form-id">
								<option value="">Select a lead form</option>
								<?php foreach ($lead_forms as $lead_form) : ?>
									<option
										value="<?php echo esc_attr($lead_form['id']); ?>"
										data-location-ids="<?php echo esc_attr(implode(',', $lead_form['location_ids'])); ?>"
									>
										<?php echo esc_html($lead_form['name'] . ' (ID ' . $lead_form['id'] . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr id="ts-row-lead-source-id">
						<th scope="row"><label for="ts-builder-lead-source-id"><span class="ts-icon-label"><i class="fa-duotone fa-bullhorn ts-row-icon" aria-hidden="true"></i> Single Lead Source *</span></label></th>
						<td>
							<select id="ts-builder-lead-source-id">
								<option value="">Select a lead source</option>
								<?php foreach ($lead_sources as $lead_source) : ?>
									<option value="<?php echo esc_attr($lead_source['id']); ?>">
										<?php echo esc_html($lead_source['name'] . ' (ID ' . $lead_source['id'] . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr id="ts-row-referral-options">
						<th scope="row"><span class="ts-icon-label"><i class="fa-duotone fa-list-check ts-row-icon" aria-hidden="true"></i> Referral Dropdown Options</span></th>
						<td>
							<div class="ts-builder-checklist" id="ts-builder-referral-options">
								<?php foreach ($referral_sources as $referral_source) : ?>
									<?php $allow_other = false !== stripos((string) $referral_source['name'], 'other'); ?>
									<label>
										<input
											type="checkbox"
											class="ts-builder-referral-option"
											value="<?php echo esc_attr($referral_source['id']); ?>"
											data-name="<?php echo esc_attr($referral_source['name']); ?>"
											data-allow-other="<?php echo $allow_other ? '1' : '0'; ?>"
											checked
										>
										<?php echo esc_html($referral_source['name'] . ' (ID ' . $referral_source['id'] . ')'); ?>
									</label>
								<?php endforeach; ?>
							</div>
						</td>
					</tr>
					<tr id="ts-row-form-fields">
						<th scope="row"><span class="ts-icon-label"><i class="fa-duotone fa-table-cells-large ts-row-icon" aria-hidden="true"></i> Form Fields</span></th>
						<td>
							<div class="ts-field-matrix" id="ts-builder-field-matrix">
								<div class="ts-field-row ts-field-head">
									<span>Field</span>
									<span>Show</span>
									<span>Required</span>
									<span>Icon</span>
								</div>
								<?php foreach ($field_definitions as $field_key => $field_definition) : ?>
									<div class="ts-field-row" data-field="<?php echo esc_attr($field_key); ?>">
										<span><?php echo esc_html($field_definition['label']); ?></span>
										<label>
											<input
												type="checkbox"
												class="ts-builder-field-visible"
												value="<?php echo esc_attr($field_key); ?>"
												<?php checked(in_array($field_key, $default_visible_fields, true)); ?>
											>
											Show
										</label>
										<label>
											<input
												type="checkbox"
												class="ts-builder-field-required"
												value="<?php echo esc_attr($field_key); ?>"
												<?php checked(in_array($field_key, $default_required_fields, true)); ?>
											>
											Required
										</label>
										<label>
											<input
												type="checkbox"
												class="ts-builder-field-icon"
												value="<?php echo esc_attr($field_key); ?>"
												<?php checked(in_array($field_key, $default_icon_fields, true)); ?>
											>
											Icon
										</label>
									</div>
								<?php endforeach; ?>
							</div>
							<p class="description">Pick which API-backed inputs are shown and which are required.</p>
						</td>
					</tr>
					<tr id="ts-row-location-routes">
						<th scope="row"><span class="ts-icon-label"><i class="fa-duotone fa-route ts-row-icon" aria-hidden="true"></i> Location Routing Pairs</span></th>
						<td>
							<div class="ts-route-row">
								<select id="ts-builder-route-location-id">
									<option value="">Location</option>
									<?php foreach ($locations as $location) : ?>
										<option value="<?php echo esc_attr($location['id']); ?>">
											<?php echo esc_html($location['name'] . ' (ID ' . $location['id'] . ')'); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<select id="ts-builder-route-lead-form-id">
									<option value="">Lead Form</option>
									<?php foreach ($lead_forms as $lead_form) : ?>
										<option
											value="<?php echo esc_attr($lead_form['id']); ?>"
											data-location-ids="<?php echo esc_attr(implode(',', $lead_form['location_ids'])); ?>"
										>
											<?php echo esc_html($lead_form['name'] . ' (ID ' . $lead_form['id'] . ')'); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<select id="ts-builder-route-lead-source-id">
									<option value="">Lead Source (optional)</option>
									<?php foreach ($lead_sources as $lead_source) : ?>
										<option value="<?php echo esc_attr($lead_source['id']); ?>">
											<?php echo esc_html($lead_source['name'] . ' (ID ' . $lead_source['id'] . ')'); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<button type="button" class="button" id="ts-builder-add-route"><i class="fa-duotone fa-plus" aria-hidden="true"></i> Add Pair</button>
							</div>
							<div class="ts-chip-list" id="ts-builder-route-list"></div>
							<p class="description">Pairs become <code>location_routes</code> entries used by the form location selector.</p>
						</td>
					</tr>
					<tr id="ts-row-options">
						<th scope="row"><span class="ts-icon-label"><i class="fa-duotone fa-gears ts-row-icon" aria-hidden="true"></i> Options</span></th>
						<td>
							<label><input type="checkbox" id="ts-builder-validate-only"> Validate only</label>
						</td>
					</tr>
					<tr id="ts-row-shortcode-output">
						<th scope="row"><label for="ts-builder-shortcode-output"><span class="ts-icon-label"><i class="fa-duotone fa-code ts-row-icon" aria-hidden="true"></i> Generated Shortcode</span></label></th>
						<td>
							<textarea id="ts-builder-shortcode-output" class="large-text code" rows="3" readonly></textarea>
							<p>
								<button type="button" class="button" id="ts-builder-copy"><i class="fa-duotone fa-copy" aria-hidden="true"></i> Copy shortcode</button>
								<button type="button" class="button button-primary" id="ts-builder-save-bubble"><i class="fa-duotone fa-floppy-disk" aria-hidden="true"></i> Save form</button>
								<button type="button" class="button" id="ts-builder-cancel-edit" style="display:none;"><i class="fa-duotone fa-xmark" aria-hidden="true"></i> Cancel edit</button>
							</p>
							<p id="ts-builder-editing-label" class="description" style="margin-top:4px;"></p>
							<p class="description">Saved forms are unique by WordPress Form ID.</p>
						</td>
					</tr>
				</tbody>
			</table>
				</div>
			</div>
			<script>
			(function () {
				var builder = document.getElementById('tripleseat-shortcode-builder');
				if (!builder) {
					return;
				}

				var locationSelect = document.getElementById('ts-builder-location-id');
				var leadFormSelect = document.getElementById('ts-builder-lead-form-id');
				var leadSourceSelect = document.getElementById('ts-builder-lead-source-id');
				var formIdInput = document.getElementById('ts-builder-form-id');
				var submitLabelInput = document.getElementById('ts-builder-submit-label');
				var modeSingleRadio = document.getElementById('ts-builder-mode-single');
				var modeRoutesRadio = document.getElementById('ts-builder-mode-routes');
				var routeLocationSelect = document.getElementById('ts-builder-route-location-id');
				var routeLeadFormSelect = document.getElementById('ts-builder-route-lead-form-id');
				var routeLeadSourceSelect = document.getElementById('ts-builder-route-lead-source-id');
				var addRouteButton = document.getElementById('ts-builder-add-route');
				var routeList = document.getElementById('ts-builder-route-list');
				var validateOnlyCheckbox = document.getElementById('ts-builder-validate-only');
				var fieldRows = builder.querySelectorAll('.ts-field-row[data-field]');
				var fieldVisibleCheckboxes = builder.querySelectorAll('.ts-builder-field-visible');
				var fieldRequiredCheckboxes = builder.querySelectorAll('.ts-builder-field-required');
				var fieldIconCheckboxes = builder.querySelectorAll('.ts-builder-field-icon');
				var referralOptionCheckboxes = builder.querySelectorAll('.ts-builder-referral-option');
				var output = document.getElementById('ts-builder-shortcode-output');
				var copyButton = document.getElementById('ts-builder-copy');
				var saveBubbleButton = document.getElementById('ts-builder-save-bubble');
				var cancelEditButton = document.getElementById('ts-builder-cancel-edit');
				var editingLabel = document.getElementById('ts-builder-editing-label');
				var savedBubblesContainer = document.getElementById('ts-builder-saved-bubbles');
				var duplicateWarning = document.getElementById('ts-builder-duplicate-warning');
				var rowFormId = document.getElementById('ts-row-form-id');
				var rowBuildMode = document.getElementById('ts-row-build-mode');
				var rowSubmitLabel = document.getElementById('ts-row-submit-label');
				var rowLocationId = document.getElementById('ts-row-location-id');
				var rowLeadFormId = document.getElementById('ts-row-lead-form-id');
				var rowLeadSourceId = document.getElementById('ts-row-lead-source-id');
				var rowReferralOptions = document.getElementById('ts-row-referral-options');
				var rowFormFields = document.getElementById('ts-row-form-fields');
				var rowLocationRoutes = document.getElementById('ts-row-location-routes');
				var rowOptions = document.getElementById('ts-row-options');
				var rowShortcodeOutput = document.getElementById('ts-row-shortcode-output');
				var ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
				var ajaxNonce = <?php echo wp_json_encode($builder_ajax_nonce); ?>;
				var savedShortcodes = <?php echo wp_json_encode($saved_shortcodes); ?> || [];
				var routePairs = [];
				var editingFormId = '';

				var escapeAttr = function (value) {
					return String(value).replace(/"/g, '&quot;');
				};

				var normalizeFormId = function (value) {
					return String(value || '').toLowerCase().replace(/[^a-z0-9_-]/g, '');
				};

				var addAttr = function (parts, key, value) {
					if (!value) {
						return;
					}
					parts.push(key + '="' + escapeAttr(value) + '"');
				};

				var htmlDecode = function (value) {
					return String(value || '')
						.replace(/&quot;/g, '"')
						.replace(/&#039;/g, "'")
						.replace(/&amp;/g, '&');
				};

				var parseListValue = function (value) {
					var normalized = String(value || '').trim();
					if (!normalized || normalized === 'none') {
						return [];
					}
					var parts = normalized.split(',');
					var parsed = [];
					for (var index = 0; index < parts.length; index++) {
						var item = parts[index].trim();
						if (item) {
							parsed.push(item);
						}
					}
					return parsed;
				};

				var splitEscapedLines = function (value) {
					var normalized = String(value || '').replace(/\\r\\n/g, '\n').replace(/\\n/g, '\n').replace(/\\r/g, '\n');
					var lines = normalized.split(/\r?\n/);
					var parsed = [];
					for (var index = 0; index < lines.length; index++) {
						var line = lines[index].trim();
						if (line) {
							parsed.push(line);
						}
					}
					return parsed;
				};

				var getBuilderMode = function () {
					if (modeRoutesRadio && modeRoutesRadio.checked) {
						return 'routes';
					}
					return 'single';
				};

				var setBuilderModeVisibility = function () {
					var mode = getBuilderMode();
					var isSingleMode = mode === 'single';
					if (rowLocationId) {
						rowLocationId.style.display = isSingleMode ? '' : 'none';
					}
					if (rowLeadFormId) {
						rowLeadFormId.style.display = isSingleMode ? '' : 'none';
					}
					if (rowLeadSourceId) {
						rowLeadSourceId.style.display = isSingleMode ? '' : 'none';
					}
					if (rowLocationRoutes) {
						rowLocationRoutes.style.display = isSingleMode ? 'none' : '';
					}
				};

				var repositionBuilderRows = function () {
					var tableBody = builder ? builder.querySelector('tbody') : null;
					if (!tableBody) {
						return;
					}
					if (rowFormId && rowSubmitLabel && rowFormId.nextElementSibling !== rowSubmitLabel) {
						tableBody.insertBefore(rowSubmitLabel, rowFormId.nextElementSibling);
					}
					if (rowBuildMode && rowLocationRoutes && rowBuildMode.nextElementSibling !== rowLocationRoutes) {
						tableBody.insertBefore(rowLocationRoutes, rowBuildMode.nextElementSibling);
					}
				};

				var setRowChanged = function (rowElement, isChanged) {
					if (!rowElement) {
						return;
					}
					var icon = rowElement.querySelector('.ts-row-icon');
					if (!icon) {
						return;
					}
					icon.classList.toggle('is-changed', !!isChanged);
				};

				var initializeIconPalette = function () {
					var icons = builder.querySelectorAll('.ts-row-icon');
					for (var index = 0; index < icons.length; index++) {
						var hue = (index * 37) % 360;
						icons[index].style.setProperty('--ts-active-color', 'hsl(' + hue + ' 75% 44%)');
					}
				};

				var updateRowChangeStates = function () {
					var mode = getBuilderMode();
					var referralSignature = checkedValuesSignature(referralOptionCheckboxes);
					var fieldVisibleValue = serializeFields(fieldVisibleCheckboxes);
					var fieldRequiredValue = serializeFields(fieldRequiredCheckboxes);
					var fieldIconValue = serializeFields(fieldIconCheckboxes);
					var changedFormId = !!(formIdInput && formIdInput.value.trim() !== '');
					var changedMode = mode !== 'single';
					var changedSubmitLabel = !!(submitLabelInput && submitLabelInput.value.trim() !== 'Submit');
					var changedLocation = !!(locationSelect && locationSelect.value);
					var changedLeadForm = !!(leadFormSelect && leadFormSelect.value);
					var changedLeadSource = !!(leadSourceSelect && leadSourceSelect.value);
					var changedReferrals = referralSignature !== defaultReferralSignature;
					var changedFields = fieldVisibleValue !== defaultVisibleFieldSignature || fieldRequiredValue !== defaultRequiredFieldSignature || fieldIconValue !== defaultIconFieldSignature;
					var changedRoutes = routePairs.length > 0;
					var changedOptions = !!(validateOnlyCheckbox && validateOnlyCheckbox.checked);

					setRowChanged(rowFormId, changedFormId);
					setRowChanged(rowBuildMode, changedMode);
					setRowChanged(rowSubmitLabel, changedSubmitLabel);
					setRowChanged(rowLocationId, changedLocation);
					setRowChanged(rowLeadFormId, changedLeadForm);
					setRowChanged(rowLeadSourceId, changedLeadSource);
					setRowChanged(rowReferralOptions, changedReferrals);
					setRowChanged(rowFormFields, changedFields);
					setRowChanged(rowLocationRoutes, changedRoutes);
					setRowChanged(rowOptions, changedOptions);
					setRowChanged(
						rowShortcodeOutput,
						changedFormId || changedMode || changedSubmitLabel || changedLocation || changedLeadForm || changedLeadSource || changedReferrals || changedFields || changedRoutes || changedOptions
					);
				};

				var copyText = function (value) {
					if (!value) {
						return;
					}
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(value);
						return;
					}
					if (output) {
						output.value = value;
						output.select();
						output.setSelectionRange(0, 99999);
						document.execCommand('copy');
					}
				};

				var filterLeadFormsByLocation = function (leadFormElement, selectedLocation) {
					if (!leadFormElement) {
						return;
					}
					var options = leadFormElement.options;
					for (var i = 0; i < options.length; i++) {
						var option = options[i];
						if (!option.value) {
							option.hidden = false;
							option.disabled = false;
							continue;
						}
						var rawLocations = option.getAttribute('data-location-ids') || '';
						var optionLocations = rawLocations ? rawLocations.split(',') : [];
						var visible = !selectedLocation || optionLocations.indexOf(selectedLocation) !== -1;
						option.hidden = !visible;
						option.disabled = !visible;
						if (!visible && option.selected) {
							leadFormElement.value = '';
						}
					}
				};

				var serializeReferrals = function () {
					var lines = [];
					for (var index = 0; index < referralOptionCheckboxes.length; index++) {
						var checkbox = referralOptionCheckboxes[index];
						if (!checkbox.checked) {
							continue;
						}
						var line = checkbox.value + '|' + (checkbox.getAttribute('data-name') || '');
						if (checkbox.getAttribute('data-allow-other') === '1') {
							line += '|allow_other';
						}
						lines.push(line);
					}
					return lines.join('\\n');
				};

				var serializeRoutes = function () {
					var lines = [];
					for (var index = 0; index < routePairs.length; index++) {
						var pair = routePairs[index];
						var line = pair.label + '|' + pair.location_id + '|' + pair.lead_form_id;
						if (pair.lead_source_id) {
							line += '|' + pair.lead_source_id;
						}
						lines.push(line);
					}
					return lines.join('\\n');
				};

				var serializeFields = function (collection) {
					var selected = [];
					for (var index = 0; index < collection.length; index++) {
						if (!collection[index].checked || collection[index].disabled) {
							continue;
						}
						selected.push(collection[index].value);
					}
					return selected.join(',');
				};

				var collectDefaultCheckedValues = function (collection) {
					var values = [];
					for (var index = 0; index < collection.length; index++) {
						if (collection[index].checked) {
							values.push(collection[index].value);
						}
					}
					return values;
				};

				var checkedValuesSignature = function (collection) {
					var values = [];
					for (var index = 0; index < collection.length; index++) {
						if (collection[index].checked && !collection[index].disabled) {
							values.push(collection[index].value);
						}
					}
					return values.join(',');
				};

				var defaultVisibleFieldValues = collectDefaultCheckedValues(fieldVisibleCheckboxes);
				var defaultRequiredFieldValues = collectDefaultCheckedValues(fieldRequiredCheckboxes);
				var defaultIconFieldValues = collectDefaultCheckedValues(fieldIconCheckboxes);
				var defaultReferralValues = collectDefaultCheckedValues(referralOptionCheckboxes);
				var defaultVisibleFieldSignature = defaultVisibleFieldValues.join(',');
				var defaultRequiredFieldSignature = defaultRequiredFieldValues.join(',');
				var defaultIconFieldSignature = defaultIconFieldValues.join(',');
				var defaultReferralSignature = defaultReferralValues.join(',');

				var syncFieldRequirements = function () {
					for (var index = 0; index < fieldRows.length; index++) {
						var row = fieldRows[index];
						var visibleControl = row.querySelector('.ts-builder-field-visible');
						var requiredControl = row.querySelector('.ts-builder-field-required');
						var iconControl = row.querySelector('.ts-builder-field-icon');
						if (!visibleControl || !requiredControl) {
							continue;
						}

						if (!visibleControl.checked) {
							requiredControl.checked = false;
							requiredControl.disabled = true;
							if (iconControl) {
								iconControl.disabled = true;
							}
						} else {
							requiredControl.disabled = false;
							if (iconControl) {
								iconControl.disabled = false;
							}
						}
					}
				};

				var findSavedShortcodeIndexByFormId = function (formId) {
					for (var index = 0; index < savedShortcodes.length; index++) {
						if (savedShortcodes[index].form_id === formId) {
							return index;
						}
					}
					return -1;
				};

				var hasDuplicateSavedFormId = function (formId, ignoreFormId) {
					if (!formId) {
						return false;
					}
					for (var index = 0; index < savedShortcodes.length; index++) {
						var savedFormId = savedShortcodes[index].form_id;
						if (savedFormId === formId && (!ignoreFormId || savedFormId !== ignoreFormId)) {
							return true;
						}
					}
					return false;
				};

				var setEditingState = function (formId) {
					editingFormId = formId || '';
					if (saveBubbleButton) {
						saveBubbleButton.innerHTML = editingFormId
							? '<i class="fa-duotone fa-pen-to-square" aria-hidden="true"></i> Update form'
							: '<i class="fa-duotone fa-floppy-disk" aria-hidden="true"></i> Save form';
					}
					if (cancelEditButton) {
						cancelEditButton.style.display = editingFormId ? '' : 'none';
					}
					if (editingLabel) {
						editingLabel.textContent = editingFormId ? ('Editing form: ' + editingFormId) : '';
					}
				};

				var applyCheckboxValues = function (collection, values, hasExplicitValue, defaultValues) {
					var sourceValues = hasExplicitValue ? values : defaultValues;
					var selectedLookup = {};
					for (var index = 0; index < sourceValues.length; index++) {
						selectedLookup[sourceValues[index]] = true;
					}

					for (var checkboxIndex = 0; checkboxIndex < collection.length; checkboxIndex++) {
						var control = collection[checkboxIndex];
						control.checked = !!selectedLookup[control.value];
					}
				};

				var parseShortcodeAttributes = function (shortcode) {
					var text = String(shortcode || '');
					var attributes = {};
					var pattern = /([a-zA-Z0-9_]+)="([^"]*)"/g;
					var match = pattern.exec(text);
					while (match) {
						attributes[match[1]] = htmlDecode(match[2]);
						match = pattern.exec(text);
					}
					return attributes;
				};

				var resetBuilderState = function () {
					if (formIdInput) {
						formIdInput.value = '';
					}
					if (submitLabelInput) {
						submitLabelInput.value = 'Submit';
					}
					if (locationSelect) {
						locationSelect.value = '';
					}
					if (leadFormSelect) {
						leadFormSelect.value = '';
					}
					if (leadSourceSelect) {
						leadSourceSelect.value = '';
					}
					if (modeSingleRadio) {
						modeSingleRadio.checked = true;
					}
					if (modeRoutesRadio) {
						modeRoutesRadio.checked = false;
					}
					if (validateOnlyCheckbox) {
						validateOnlyCheckbox.checked = false;
					}

					applyCheckboxValues(fieldVisibleCheckboxes, defaultVisibleFieldValues, false, defaultVisibleFieldValues);
					applyCheckboxValues(fieldRequiredCheckboxes, defaultRequiredFieldValues, false, defaultRequiredFieldValues);
					applyCheckboxValues(fieldIconCheckboxes, defaultIconFieldValues, false, defaultIconFieldValues);
					applyCheckboxValues(referralOptionCheckboxes, defaultReferralValues, false, defaultReferralValues);
					routePairs = [];
					setEditingState('');
				};

				var applyShortcodeToBuilder = function (savedFormId, shortcodeText) {
					resetBuilderState();

					var attrs = parseShortcodeAttributes(shortcodeText);
					if (formIdInput && attrs.form_id) {
						formIdInput.value = attrs.form_id;
					}
					if (submitLabelInput && attrs.submit_label) {
						submitLabelInput.value = attrs.submit_label;
					}
					if (locationSelect && Object.prototype.hasOwnProperty.call(attrs, 'location_id')) {
						locationSelect.value = attrs.location_id;
					}
					filterLeadFormsByLocation(leadFormSelect, locationSelect ? locationSelect.value : '');
					if (leadFormSelect && Object.prototype.hasOwnProperty.call(attrs, 'lead_form_id')) {
						leadFormSelect.value = attrs.lead_form_id;
					}
					if (leadSourceSelect && Object.prototype.hasOwnProperty.call(attrs, 'lead_source_id')) {
						leadSourceSelect.value = attrs.lead_source_id;
					}
					var parsedMode = attrs.builder_mode;
					if (!parsedMode) {
						parsedMode = Object.prototype.hasOwnProperty.call(attrs, 'location_routes') ? 'routes' : 'single';
					}
					if (modeRoutesRadio && modeSingleRadio) {
						modeRoutesRadio.checked = parsedMode === 'routes';
						modeSingleRadio.checked = parsedMode !== 'routes';
					}
					if (validateOnlyCheckbox) {
						validateOnlyCheckbox.checked = String(attrs.validate_only || '').toLowerCase() === 'true';
					}

					var visibleFields = parseListValue(attrs.visible_fields);
					applyCheckboxValues(
						fieldVisibleCheckboxes,
						visibleFields,
						Object.prototype.hasOwnProperty.call(attrs, 'visible_fields'),
						defaultVisibleFieldValues
					);

					var requiredFields = parseListValue(attrs.required_fields);
					var hasRequiredFieldsAttr = Object.prototype.hasOwnProperty.call(attrs, 'required_fields');
					if (!hasRequiredFieldsAttr && String(attrs.require_referral_source || '').toLowerCase() === 'true') {
						requiredFields = defaultRequiredFieldValues.slice(0);
						if (requiredFields.indexOf('referral_source_id') === -1) {
							requiredFields.push('referral_source_id');
						}
						hasRequiredFieldsAttr = true;
					}
					applyCheckboxValues(fieldRequiredCheckboxes, requiredFields, hasRequiredFieldsAttr, defaultRequiredFieldValues);

					var iconFields = parseListValue(attrs.icon_fields);
					applyCheckboxValues(
						fieldIconCheckboxes,
						iconFields,
						Object.prototype.hasOwnProperty.call(attrs, 'icon_fields'),
						defaultIconFieldValues
					);

					var referralLines = splitEscapedLines(attrs.referral_options);
					var referralIds = [];
					for (var referralLineIndex = 0; referralLineIndex < referralLines.length; referralLineIndex++) {
						var referralParts = referralLines[referralLineIndex].split('|');
						if (referralParts.length < 2) {
							continue;
						}
						var referralId = referralParts[0].trim();
						if (referralId) {
							referralIds.push(referralId);
						}
					}
					applyCheckboxValues(
						referralOptionCheckboxes,
						referralIds,
						Object.prototype.hasOwnProperty.call(attrs, 'referral_options'),
						defaultReferralValues
					);

					var routeLines = splitEscapedLines(attrs.location_routes);
					routePairs = [];
					for (var routeIndex = 0; routeIndex < routeLines.length; routeIndex++) {
						var routeParts = routeLines[routeIndex].split('|');
						if (routeParts.length < 3) {
							continue;
						}
						var routeLabel = routeParts[0].trim();
						var routeLocationId = routeParts[1].trim();
						var routeLeadFormId = routeParts[2].trim();
						var routeLeadSourceId = routeParts.length > 3 ? routeParts[3].trim() : '';
						if (!routeLabel || !routeLocationId || !routeLeadFormId) {
							continue;
						}
						routePairs.push({
							label: routeLabel,
							location_id: routeLocationId,
							lead_form_id: routeLeadFormId,
							lead_source_id: routeLeadSourceId
						});
					}

					syncFieldRequirements();
					renderRoutePairs();
					setEditingState(savedFormId || normalizeFormId(formIdInput ? formIdInput.value : ''));
					updateShortcode();
				};

				var renderRoutePairs = function () {
					if (!routeList) {
						return;
					}
					routeList.innerHTML = '';
					for (var index = 0; index < routePairs.length; index++) {
						(function () {
							var pair = routePairs[index];
							var bubble = document.createElement('span');
							bubble.className = 'ts-chip';
							var details = pair.label + ' -> lead_form_id ' + pair.lead_form_id + (pair.lead_source_id ? ', lead_source_id ' + pair.lead_source_id : '');
							bubble.innerHTML = '<code>' + details + '</code>';
							var removeButton = document.createElement('button');
							removeButton.type = 'button';
							removeButton.textContent = 'remove';
							removeButton.addEventListener('click', function () {
								routePairs.splice(index, 1);
								renderRoutePairs();
								updateShortcode();
							});
							bubble.appendChild(removeButton);
							routeList.appendChild(bubble);
						})();
					}
				};

				var renderSavedBubbles = function () {
					if (!savedBubblesContainer) {
						return;
					}
					savedBubblesContainer.innerHTML = '';
					if (!savedShortcodes.length) {
						var empty = document.createElement('span');
						empty.textContent = 'No saved forms yet.';
						savedBubblesContainer.appendChild(empty);
						return;
					}
					for (var index = 0; index < savedShortcodes.length; index++) {
						(function () {
							var item = savedShortcodes[index];
							var bubble = document.createElement('span');
							bubble.className = 'ts-chip ts-chip-saved';

							var titleLine = document.createElement('span');
							titleLine.className = 'ts-chip-title';
							var title = document.createElement('code');
							title.textContent = item.form_id;
							titleLine.appendChild(title);
							bubble.appendChild(titleLine);

							var actions = document.createElement('span');
							actions.className = 'ts-chip-actions';

							var edit = document.createElement('button');
							edit.type = 'button';
							edit.textContent = 'edit';
							edit.addEventListener('click', function () {
								applyShortcodeToBuilder(item.form_id, item.shortcode);
							});
							actions.appendChild(edit);

							var copy = document.createElement('button');
							copy.type = 'button';
							copy.textContent = 'copy';
							copy.addEventListener('click', function () {
								copyText(item.shortcode);
							});
							actions.appendChild(copy);

							var remove = document.createElement('button');
							remove.type = 'button';
							remove.textContent = 'remove';
							remove.addEventListener('click', function () {
								var removedFormId = savedShortcodes[index].form_id;
								savedShortcodes.splice(index, 1);
								persistSavedShortcodes(function () {
									if (editingFormId && editingFormId === removedFormId) {
										resetBuilderState();
										renderRoutePairs();
										syncFieldRequirements();
										updateShortcode();
									}
								});
							});
							actions.appendChild(remove);
							bubble.appendChild(actions);

							var usage = document.createElement('span');
							usage.className = 'ts-chip-usage';
							if (item.usage && item.usage.length) {
								usage.appendChild(document.createTextNode('Used on: '));
								for (var usageIndex = 0; usageIndex < item.usage.length; usageIndex++) {
									var usageItem = item.usage[usageIndex];
									if (usageIndex > 0) {
										usage.appendChild(document.createTextNode(', '));
									}
									var usageLabel = usageItem.title || ('Post ' + usageItem.id);
									if (usageItem.post_type && usageItem.post_type !== 'page') {
										usageLabel += ' (' + usageItem.post_type + ')';
									}
									if (usageItem.edit_url) {
										var usageLink = document.createElement('a');
										usageLink.href = usageItem.edit_url;
										usageLink.textContent = usageLabel;
										usage.appendChild(usageLink);
									} else {
										usage.appendChild(document.createTextNode(usageLabel));
									}
								}
							} else {
								usage.textContent = 'Used on: not found in pages/posts yet.';
							}
							bubble.appendChild(usage);

							savedBubblesContainer.appendChild(bubble);
						})();
					}
				};

				var persistSavedShortcodes = function (onSuccess) {
					var payload = new URLSearchParams();
					payload.append('action', 'tripleseat_save_shortcode_bubbles');
					payload.append('nonce', ajaxNonce);
					payload.append('shortcodes', JSON.stringify(savedShortcodes));

					fetch(ajaxUrl, {
						method: 'POST',
						headers: {
							'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
						},
						body: payload.toString()
					})
						.then(function (response) {
							return response.json();
						})
							.then(function (data) {
								if (!data || !data.success) {
									throw new Error(data && data.data && data.data.message ? data.data.message : 'Could not save forms.');
								}
							savedShortcodes = data.data.shortcodes || [];
							renderSavedBubbles();
							updateShortcode();
							if (typeof onSuccess === 'function') {
								onSuccess();
							}
							})
							.catch(function (error) {
								alert(error.message || 'Could not save forms.');
							});
					};

				var validateBuilderConfiguration = function () {
					var mode = getBuilderMode();
					if (mode === 'single') {
						if (!locationSelect || !locationSelect.value) {
							return 'Select a Single Location.';
						}
						if (!leadFormSelect || !leadFormSelect.value) {
							return 'Select a Single Lead Form.';
						}
						if (!leadSourceSelect || !leadSourceSelect.value) {
							return 'Select a Single Lead Source.';
						}
					}
					if (mode === 'routes' && routePairs.length < 1) {
						return 'Add at least one Location Routing Pair.';
					}
					return '';
				};

				var updateShortcode = function () {
					filterLeadFormsByLocation(leadFormSelect, locationSelect ? locationSelect.value : '');
					filterLeadFormsByLocation(routeLeadFormSelect, routeLocationSelect ? routeLocationSelect.value : '');
					setBuilderModeVisibility();
					syncFieldRequirements();

					var parts = ['[tripleseat_lead_form'];
					var rawFormId = formIdInput ? formIdInput.value.trim() : '';
					var normalizedFormId = normalizeFormId(rawFormId);
					addAttr(parts, 'form_id', normalizedFormId);
					addAttr(parts, 'builder_mode', getBuilderMode());

					if ('single' === getBuilderMode()) {
						addAttr(parts, 'location_id', locationSelect ? locationSelect.value : '');
						addAttr(parts, 'lead_form_id', leadFormSelect ? leadFormSelect.value : '');
						addAttr(parts, 'lead_source_id', leadSourceSelect ? leadSourceSelect.value : '');
						addAttr(parts, 'show_location_selector', 'false');
					}

					var referralOptions = serializeReferrals();
					if (referralOptions) {
						addAttr(parts, 'referral_options', referralOptions);
					}

					var visibleFields = serializeFields(fieldVisibleCheckboxes);
					var requiredFields = serializeFields(fieldRequiredCheckboxes);
					var iconFields = serializeFields(fieldIconCheckboxes);
					var requiredFieldList = requiredFields ? requiredFields.split(',') : [];
					addAttr(parts, 'visible_fields', visibleFields || 'none');
					addAttr(parts, 'required_fields', requiredFields || 'none');
					addAttr(parts, 'icon_fields', iconFields || 'none');
					if (requiredFieldList.indexOf('referral_source_id') !== -1) {
						addAttr(parts, 'require_referral_source', 'true');
					}

					if ('routes' === getBuilderMode()) {
						var locationRoutes = serializeRoutes();
						if (locationRoutes) {
							addAttr(parts, 'location_routes', locationRoutes);
							addAttr(parts, 'show_location_selector', 'true');
						}
					}

					var submitLabel = submitLabelInput ? submitLabelInput.value.trim() : '';
					if (submitLabel && submitLabel !== 'Submit') {
						addAttr(parts, 'submit_label', submitLabel);
					}

					if (validateOnlyCheckbox && validateOnlyCheckbox.checked) {
						addAttr(parts, 'validate_only', 'true');
					}

					parts.push(']');
					if (output) {
						output.value = parts.join(' ');
					}

					if (duplicateWarning) {
						duplicateWarning.style.display = normalizedFormId && hasDuplicateSavedFormId(normalizedFormId, editingFormId) ? 'block' : 'none';
					}
					updateRowChangeStates();
				};

				if (copyButton && output) {
					copyButton.addEventListener('click', function () {
						var configError = validateBuilderConfiguration();
						if (configError) {
							alert(configError);
							return;
						}
						copyText(output.value);
					});
				}

				if (addRouteButton) {
					addRouteButton.addEventListener('click', function () {
						var locationId = routeLocationSelect ? routeLocationSelect.value : '';
						var leadFormId = routeLeadFormSelect ? routeLeadFormSelect.value : '';
						var leadSourceId = routeLeadSourceSelect ? routeLeadSourceSelect.value : '';
						if (!locationId || !leadFormId) {
							alert('Select a location and lead form before adding a routing pair.');
							return;
						}

						for (var index = 0; index < routePairs.length; index++) {
							if (routePairs[index].location_id === locationId && routePairs[index].lead_form_id === leadFormId) {
								alert('This location/lead form pair is already added.');
								return;
							}
						}

						var locationLabel = '';
						if (routeLocationSelect && routeLocationSelect.selectedIndex >= 0) {
							locationLabel = routeLocationSelect.options[routeLocationSelect.selectedIndex].text.replace(/\s+\(ID.*\)$/, '');
						}

						routePairs.push({
							label: locationLabel || ('Location ' + locationId),
							location_id: locationId,
							lead_form_id: leadFormId,
							lead_source_id: leadSourceId
						});

						renderRoutePairs();
						updateShortcode();
					});
				}

				if (saveBubbleButton) {
						saveBubbleButton.addEventListener('click', function () {
							var formId = normalizeFormId(formIdInput ? formIdInput.value : '');
							if (!formId) {
								alert('WordPress Form ID is required before saving a form.');
								return;
							}
						var configError = validateBuilderConfiguration();
						if (configError) {
							alert(configError);
							return;
						}
						if (!output || !output.value) {
							alert('No shortcode to save.');
							return;
						}

							var editingIndex = editingFormId ? findSavedShortcodeIndexByFormId(editingFormId) : -1;
							var duplicateIndex = findSavedShortcodeIndexByFormId(formId);
							if (duplicateIndex !== -1 && duplicateIndex !== editingIndex) {
								alert('A form with this WordPress Form ID already exists.');
								return;
							}

						var payload = {
							form_id: formId,
							shortcode: output.value
						};
						if (editingIndex !== -1) {
							savedShortcodes[editingIndex] = payload;
						} else {
							savedShortcodes.push(payload);
						}

						persistSavedShortcodes(function () {
							setEditingState('');
						});
					});
				}

				if (cancelEditButton) {
					cancelEditButton.addEventListener('click', function () {
						resetBuilderState();
						renderRoutePairs();
						syncFieldRequirements();
						updateShortcode();
					});
				}

				var controls = [
					locationSelect,
					leadFormSelect,
					leadSourceSelect,
					formIdInput,
					submitLabelInput,
					modeSingleRadio,
					modeRoutesRadio,
					routeLocationSelect,
					routeLeadFormSelect,
					routeLeadSourceSelect,
					validateOnlyCheckbox
				];
				for (var index = 0; index < controls.length; index++) {
					var control = controls[index];
					if (!control) {
						continue;
					}
					control.addEventListener('change', updateShortcode);
					control.addEventListener('input', updateShortcode);
				}

				for (var referralIndex = 0; referralIndex < referralOptionCheckboxes.length; referralIndex++) {
					referralOptionCheckboxes[referralIndex].addEventListener('change', updateShortcode);
				}

				for (var visibleFieldIndex = 0; visibleFieldIndex < fieldVisibleCheckboxes.length; visibleFieldIndex++) {
					fieldVisibleCheckboxes[visibleFieldIndex].addEventListener('change', updateShortcode);
				}

				for (var requiredFieldIndex = 0; requiredFieldIndex < fieldRequiredCheckboxes.length; requiredFieldIndex++) {
					fieldRequiredCheckboxes[requiredFieldIndex].addEventListener('change', updateShortcode);
				}

				for (var iconFieldIndex = 0; iconFieldIndex < fieldIconCheckboxes.length; iconFieldIndex++) {
					fieldIconCheckboxes[iconFieldIndex].addEventListener('change', updateShortcode);
				}

				initializeIconPalette();
				repositionBuilderRows();
				renderSavedBubbles();
				renderRoutePairs();
				setBuilderModeVisibility();
				syncFieldRequirements();
				setEditingState('');
				updateShortcode();
			})();
			</script>
			<?php
		}

			public function ajax_save_shortcode_bubbles() {
				if (!current_user_can('manage_options')) {
					wp_send_json_error(array('message' => 'Unauthorized.'), 403);
			}

			check_ajax_referer('tripleseat_save_shortcode_bubbles', 'nonce');

			$raw_shortcodes = isset($_POST['shortcodes']) ? wp_unslash($_POST['shortcodes']) : '[]';
			$decoded_shortcodes = json_decode((string) $raw_shortcodes, true);
			if (!is_array($decoded_shortcodes)) {
				wp_send_json_error(array('message' => 'Invalid shortcode payload.'), 400);
			}

				$settings = $this->get_settings();
				$settings['saved_shortcodes'] = $this->sanitize_saved_shortcodes($decoded_shortcodes);
				update_option(self::OPTION_NAME, $settings);

				wp_send_json_success(array('shortcodes' => $this->attach_shortcode_usage($settings['saved_shortcodes'])));
			}

		public function render_api_settings_section_intro() {
			echo '<p>Configure the Tripleseat API connection used by the Forms tab and shortcode builder.</p>';
		}

		public function render_styles_settings_section_intro() {
			echo '<p>Customize the CSS applied to form inputs, selects, and textareas.</p>';
		}

		public function render_public_key_field() {
			$settings = $this->get_settings();
			?>
			<input
				type="text"
				class="regular-text"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[public_key]"
				value="<?php echo esc_attr($settings['public_key']); ?>"
				autocomplete="off"
			/>
			<p class="description">Required. Found in your Tripleseat Lead Form configuration.</p>
			<?php
		}

		public function render_endpoint_base_url_field() {
			$settings = $this->get_settings();
			?>
			<input
				type="url"
				class="regular-text"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[endpoint_base_url]"
				value="<?php echo esc_attr($settings['endpoint_base_url']); ?>"
			/>
			<p class="description">Usually <code><?php echo esc_html(self::DEFAULT_ENDPOINT_BASE_URL); ?></code>.</p>
			<?php
		}

		public function render_default_lead_form_id_field() {
			$settings = $this->get_settings();
			?>
			<input
				type="text"
				class="regular-text"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[default_lead_form_id]"
				value="<?php echo esc_attr($settings['default_lead_form_id']); ?>"
				inputmode="numeric"
			/>
			<p class="description">Optional. Used if shortcode does not provide <code>lead_form_id</code>.</p>
			<?php
		}

		public function render_default_location_id_field() {
			$settings = $this->get_settings();
			?>
			<input
				type="text"
				class="regular-text"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[default_location_id]"
				value="<?php echo esc_attr($settings['default_location_id']); ?>"
				inputmode="numeric"
			/>
			<p class="description">Optional. Used if shortcode does not provide <code>location_id</code>.</p>
			<?php
		}

		public function render_default_lead_source_id_field() {
			$settings = $this->get_settings();
			?>
			<input
				type="text"
				class="regular-text"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[default_lead_source_id]"
				value="<?php echo esc_attr($settings['default_lead_source_id']); ?>"
				inputmode="numeric"
			/>
			<p class="description">Optional. Sent as <code>lead_source_id</code> when not overridden per shortcode/route.</p>
			<?php
		}

		public function render_referral_dropdown_options_field() {
			$settings = $this->get_settings();
			?>
			<textarea
				class="large-text code"
				rows="6"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[referral_dropdown_options]"
			><?php echo esc_textarea($settings['referral_dropdown_options']); ?></textarea>
			<p class="description">One option per line: <code>id|Label|allow_other</code>. Example: <code>1|Other|allow_other</code>.</p>
			<?php
		}

		public function render_location_routing_options_field() {
			$settings = $this->get_settings();
			?>
			<textarea
				class="large-text code"
				rows="6"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[location_routing_options]"
			><?php echo esc_textarea($settings['location_routing_options']); ?></textarea>
			<p class="description">One option per line: <code>Label|location_id|lead_form_id|lead_source_id(optional)</code>.</p>
			<?php
		}

		public function render_default_success_message_field() {
			$settings = $this->get_settings();
			?>
			<input
				type="text"
				class="regular-text"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[default_success_message]"
				value="<?php echo esc_attr($settings['default_success_message']); ?>"
			/>
			<p class="description">Optional. Fallback message shown after successful submission.</p>
			<?php
		}

		public function render_custom_input_css_field() {
			$settings = $this->get_settings();
			?>
			<textarea
				id="tripleseat-custom-input-css"
				class="large-text code"
				rows="14"
				name="<?php echo esc_attr(self::OPTION_NAME); ?>[custom_input_css]"
			><?php echo esc_textarea($settings['custom_input_css']); ?></textarea>
			<p class="description">This CSS is injected into each form render. Keep selectors scoped to <code>.tripleseat-native-lead-form</code>.</p>
			<?php
		}

		public function render_shortcode($atts = array()) {
			$this->enqueue_font_awesome_style();

			$settings = $this->get_settings();
			$default_success_message = '' !== $settings['default_success_message']
				? $settings['default_success_message']
				: 'Thanks. Your request has been submitted.';

			$atts = shortcode_atts(
				array(
					'endpoint_url'             => '',
					'lead_form_id'             => '',
					'location_id'              => '',
					'lead_source_id'           => '',
					'referral_source_id'       => '',
					'success_message'          => $default_success_message,
					'submit_label'             => 'Submit',
					'form_id'                  => 'default',
					'validate_only'            => 'false',
					'visible_fields'           => '',
					'required_fields'          => '',
					'icon_fields'              => '',
					'referral_options'         => '',
					'require_referral_source'  => 'false',
					'location_routes'          => '',
					'show_location_selector'   => 'auto',
					'location_label'           => 'Which location are you interested in?',
				),
				$atts,
				'tripleseat_lead_form'
			);

			if ('' === $atts['endpoint_url']) {
				$atts['endpoint_url'] = $this->build_endpoint_url($settings);
			}

			$atts['lead_form_id'] = $this->normalize_numeric_string($atts['lead_form_id']);
			$atts['location_id'] = $this->normalize_numeric_string($atts['location_id']);
			$atts['lead_source_id'] = $this->normalize_numeric_string($atts['lead_source_id']);
			$atts['referral_source_id'] = $this->normalize_numeric_string($atts['referral_source_id']);
			$atts['require_referral_source'] = $this->is_truthy($atts['require_referral_source']);

			$field_definitions = $this->form_field_definitions();
			$allowed_field_keys = array_keys($field_definitions);
			$raw_visible_fields = trim((string) $atts['visible_fields']);
			$visible_fields = $this->parse_form_field_list($raw_visible_fields, $allowed_field_keys);
			if ('' === $raw_visible_fields) {
				$visible_fields = $this->default_visible_field_keys();
			}

			$raw_required_fields = trim((string) $atts['required_fields']);
			$required_fields = $this->parse_form_field_list($raw_required_fields, $allowed_field_keys);
			if ('' === $raw_required_fields) {
				$required_fields = $this->default_required_field_keys();
			}
			if ($atts['require_referral_source'] && in_array('referral_source_id', $visible_fields, true) && !in_array('referral_source_id', $required_fields, true)) {
				$required_fields[] = 'referral_source_id';
			}

			$atts['visible_fields'] = array_values(array_unique($visible_fields));
			$atts['required_fields'] = array_values(array_intersect(array_unique($required_fields), $atts['visible_fields']));

			$raw_icon_fields = trim((string) $atts['icon_fields']);
			$icon_fields = $this->parse_form_field_list($raw_icon_fields, $allowed_field_keys);
			if ('' === $raw_icon_fields) {
				$icon_fields = $this->default_icon_field_keys();
			}
			$atts['icon_fields'] = array_values(array_intersect(array_unique($icon_fields), $atts['visible_fields']));

			$raw_referral_options = trim((string) $atts['referral_options']);
			if ('' === $raw_referral_options) {
				$api_data = $this->get_api_reference_data();
				if (empty($api_data['error']) && !empty($api_data['referral_sources']) && is_array($api_data['referral_sources'])) {
					$raw_referral_options = $this->serialize_referral_sources_for_shortcode($api_data['referral_sources']);
				}
			}
			$atts['referral_options'] = $this->parse_referral_options($raw_referral_options);

			$raw_location_routes = trim((string) $atts['location_routes']);
			$atts['location_routes'] = $this->parse_location_routes($raw_location_routes);

			$show_location_selector_setting = strtolower(trim((string) $atts['show_location_selector']));
			if ('auto' === $show_location_selector_setting) {
				$atts['show_location_selector'] = !empty($atts['location_routes']);
			} else {
				$atts['show_location_selector'] = $this->is_truthy($atts['show_location_selector']);
			}

			$state = array(
				'values'      => array_merge($this->empty_values(), $this->resolve_tracking_values()),
				'errors'      => array(),
				'notice'      => '',
				'notice_type' => '',
			);

			if ($this->is_form_submission($atts['form_id'])) {
				$state = $this->handle_submission($atts);
			}

			return $this->render_form($atts, $state);
		}

		private function empty_values() {
			return array(
				'first_name'             => '',
				'last_name'              => '',
				'email_address'          => '',
				'phone_number'           => '',
				'phone_extension'        => '',
				'contact_preference'     => '',
				'company'                => '',
				'event_description'      => '',
				'event_style'            => '',
				'event_date'             => '',
				'start_time'             => '',
				'end_time'               => '',
				'guest_count'            => '',
				'additional_information' => '',
				'address1'               => '',
				'address2'               => '',
				'city'                   => '',
				'state'                  => '',
				'zip_code'               => '',
				'referral_source_id'     => '',
				'referral_source_other'  => '',
				'email_opt_in'           => '1',
				'gdpr_consent_granted'   => '',
				'location_route'         => '',
				'selected_location_id'   => '',
				'selected_lead_form_id'  => '',
				'selected_lead_source_id'=> '',
				'campaign_source'        => '',
				'campaign_medium'        => '',
				'campaign_name'          => '',
				'campaign_term'          => '',
				'campaign_content'       => '',
				'gclid'                  => '',
			);
		}

		private function is_form_submission($form_id) {
			if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== strtoupper($_SERVER['REQUEST_METHOD'])) {
				return false;
			}

			$action = isset($_POST[self::ACTION_FIELD]) ? sanitize_text_field(wp_unslash($_POST[self::ACTION_FIELD])) : '';
			$post_form_id = isset($_POST['tripleseat_form_id']) ? sanitize_key(wp_unslash($_POST['tripleseat_form_id'])) : '';

			return self::ACTION_VALUE === $action && sanitize_key((string) $form_id) === $post_form_id;
		}

		private function handle_submission(array $atts) {
			$values = $this->collect_values($atts);
			$errors = $this->validate_values($values, $atts);

			if (!isset($_POST[self::NONCE_NAME]) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE_NAME])), self::NONCE_ACTION)) {
				$errors[] = 'Security check failed. Please try again.';
			}

			if (!empty($errors)) {
				return array(
					'values'      => $values,
					'errors'      => $errors,
					'notice'      => 'Please correct the fields below and try again.',
					'notice_type' => 'error',
				);
			}

			$response = wp_remote_post(
				esc_url_raw($atts['endpoint_url']),
				array(
					'method'      => 'POST',
					'timeout'     => 30,
					'redirection' => 3,
					'httpversion' => '1.1',
					'blocking'    => true,
					'headers'     => array(
						'Accept' => 'application/json',
					),
					'body'        => $this->build_request_body($values, $atts),
				)
			);

			if (is_wp_error($response)) {
				return array(
					'values'      => $values,
					'errors'      => array($response->get_error_message()),
					'notice'      => 'There was a problem sending your request.',
					'notice_type' => 'error',
				);
			}

			$status_code = (int) wp_remote_retrieve_response_code($response);
			$raw_body = wp_remote_retrieve_body($response);
			$decoded = json_decode($raw_body, true);

			if (is_array($decoded) && !empty($decoded['errors'])) {
				return array(
					'values'      => $values,
					'errors'      => $this->normalize_api_errors($decoded['errors']),
					'notice'      => 'There was a problem with your submission.',
					'notice_type' => 'error',
				);
			}

			if ($status_code < 200 || $status_code >= 300) {
				return array(
					'values'      => $values,
					'errors'      => array('Tripleseat API returned HTTP ' . $status_code . '.'),
					'notice'      => 'There was a problem sending your request.',
					'notice_type' => 'error',
				);
			}

			$success_message = !empty($decoded['success_message']) ? sanitize_text_field((string) $decoded['success_message']) : $atts['success_message'];

			return array(
				'values'      => array_merge($this->empty_values(), $this->resolve_tracking_values()),
				'errors'      => array(),
				'notice'      => $success_message,
				'notice_type' => 'success',
			);
		}

		private function collect_values(array $atts) {
			$guest_count = isset($_POST['guest_count']) ? wp_unslash($_POST['guest_count']) : '';
			$guest_count = preg_replace('/[^0-9]/', '', (string) $guest_count);
			$raw_phone_number = isset($_POST['phone_number']) ? sanitize_text_field(wp_unslash($_POST['phone_number'])) : '';
			$phone_extension = isset($_POST['phone_extension']) ? sanitize_text_field(wp_unslash($_POST['phone_extension'])) : '';
			$phone_extension = preg_replace('/[^0-9]/', '', (string) $phone_extension);
			$contact_preference = isset($_POST['contact_preference']) ? $this->normalize_contact_preference(wp_unslash($_POST['contact_preference'])) : '';
			$event_style = isset($_POST['event_style']) ? sanitize_key(wp_unslash($_POST['event_style'])) : '';
			$event_style_options = $this->event_style_options();
			if (!isset($event_style_options[$event_style])) {
				$event_style = '';
			}
			$zip_code = isset($_POST['zip_code']) ? sanitize_text_field(wp_unslash($_POST['zip_code'])) : '';
			$zip_code = preg_replace('/[^A-Za-z0-9\- ]/', '', (string) $zip_code);

			$referral_source_id = isset($_POST['referral_source_id']) ? $this->normalize_numeric_string(wp_unslash($_POST['referral_source_id'])) : '';
			$location_route = isset($_POST['location_route']) ? sanitize_key(wp_unslash($_POST['location_route'])) : '';

			$selected_location_id = '';
			$selected_lead_form_id = '';
			$selected_lead_source_id = '';
			if ('' !== $location_route) {
				$route = $this->find_location_route_by_key($location_route, $atts['location_routes']);
				if (!empty($route)) {
					$selected_location_id = $route['location_id'];
					$selected_lead_form_id = $route['lead_form_id'];
					$selected_lead_source_id = $route['lead_source_id'];
				}
			}

			return array(
				'first_name'              => isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '',
				'last_name'               => isset($_POST['last_name']) ? sanitize_text_field(wp_unslash($_POST['last_name'])) : '',
				'email_address'           => isset($_POST['email_address']) ? sanitize_email(wp_unslash($_POST['email_address'])) : '',
				'phone_number'            => $this->format_phone_number_for_display($raw_phone_number),
				'phone_extension'         => $phone_extension,
				'contact_preference'      => $contact_preference,
				'company'                 => isset($_POST['company']) ? sanitize_text_field(wp_unslash($_POST['company'])) : '',
				'event_description'       => isset($_POST['event_description']) ? sanitize_text_field(wp_unslash($_POST['event_description'])) : '',
				'event_style'             => $event_style,
				'event_date'              => isset($_POST['event_date']) ? sanitize_text_field(wp_unslash($_POST['event_date'])) : '',
				'start_time'              => isset($_POST['start_time']) ? sanitize_text_field(wp_unslash($_POST['start_time'])) : '',
				'end_time'                => isset($_POST['end_time']) ? sanitize_text_field(wp_unslash($_POST['end_time'])) : '',
				'guest_count'             => $guest_count,
				'additional_information'  => isset($_POST['additional_information']) ? sanitize_textarea_field(wp_unslash($_POST['additional_information'])) : '',
				'address1'                => isset($_POST['address1']) ? sanitize_text_field(wp_unslash($_POST['address1'])) : '',
				'address2'                => isset($_POST['address2']) ? sanitize_text_field(wp_unslash($_POST['address2'])) : '',
				'city'                    => isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '',
				'state'                   => isset($_POST['state']) ? sanitize_text_field(wp_unslash($_POST['state'])) : '',
				'zip_code'                => $zip_code,
				'referral_source_id'      => $referral_source_id,
				'referral_source_other'   => isset($_POST['referral_source_other']) ? sanitize_text_field(wp_unslash($_POST['referral_source_other'])) : '',
				'email_opt_in'            => isset($_POST['email_opt_in']) ? '1' : '0',
				'gdpr_consent_granted'    => isset($_POST['gdpr_consent_granted']) ? '1' : '0',
				'location_route'          => $location_route,
				'selected_location_id'    => $selected_location_id,
				'selected_lead_form_id'   => $selected_lead_form_id,
				'selected_lead_source_id' => $selected_lead_source_id,
				'campaign_source'         => isset($_POST['campaign_source']) ? sanitize_text_field(wp_unslash($_POST['campaign_source'])) : '',
				'campaign_medium'         => isset($_POST['campaign_medium']) ? sanitize_text_field(wp_unslash($_POST['campaign_medium'])) : '',
				'campaign_name'           => isset($_POST['campaign_name']) ? sanitize_text_field(wp_unslash($_POST['campaign_name'])) : '',
				'campaign_term'           => isset($_POST['campaign_term']) ? sanitize_text_field(wp_unslash($_POST['campaign_term'])) : '',
				'campaign_content'        => isset($_POST['campaign_content']) ? sanitize_text_field(wp_unslash($_POST['campaign_content'])) : '',
				'gclid'                   => isset($_POST['gclid']) ? sanitize_text_field(wp_unslash($_POST['gclid'])) : '',
			);
		}

		private function validate_values(array $values, array $atts) {
			$errors = array();
			$event_style_options = $this->event_style_options();

				if (empty($atts['endpoint_url'])) {
					$errors[] = 'Tripleseat endpoint is missing. Add your Public API Key in Tripleseat Forms > API connection.';
				}

			if ($this->is_form_field_required('first_name', $atts) && '' === $values['first_name']) {
				$errors[] = 'First name is required.';
			}
			if ($this->is_form_field_required('last_name', $atts) && '' === $values['last_name']) {
				$errors[] = 'Last name is required.';
			}
			if ($this->is_form_field_visible('email_address', $atts)) {
				if ($this->is_form_field_required('email_address', $atts) && '' === $values['email_address']) {
					$errors[] = 'Email address is required.';
				} elseif ('' !== $values['email_address'] && !is_email($values['email_address'])) {
					$errors[] = 'A valid email address is required.';
				}
			}
			if ($this->is_form_field_visible('phone_number', $atts)) {
				if ($this->is_form_field_required('phone_number', $atts) && '' === $values['phone_number']) {
					$errors[] = 'Phone number is required.';
				} elseif ('' !== $values['phone_number']) {
					$phone_digits = $this->phone_digits($values['phone_number']);
					if (strlen($phone_digits) < 10) {
						$errors[] = 'Phone number must include at least 10 digits.';
					}
				}
			}

			if ($this->is_form_field_visible('contact_preference', $atts)) {
				if ($this->is_form_field_required('contact_preference', $atts) && '' === $values['contact_preference']) {
					$errors[] = 'Contact preference is required.';
				} elseif ('' !== $values['contact_preference'] && '' === $this->normalize_contact_preference($values['contact_preference'])) {
					$errors[] = 'Contact preference must be Email or Phone.';
				}
			}

			if ($this->is_form_field_required('event_description', $atts) && '' === $values['event_description']) {
				$errors[] = 'Nature of this event is required.';
			}

			if ($this->is_form_field_visible('event_style', $atts)) {
				if ($this->is_form_field_required('event_style', $atts) && '' === $values['event_style']) {
					$errors[] = 'Event style is required.';
				} elseif ('' !== $values['event_style'] && !isset($event_style_options[$values['event_style']])) {
					$errors[] = 'Event style is invalid.';
				}
			}

			if ($this->is_form_field_required('event_date', $atts) && '' === $values['event_date']) {
				$errors[] = 'Event date is required.';
			}
			if ($this->is_form_field_required('start_time', $atts) && '' === $values['start_time']) {
				$errors[] = 'Start time is required.';
			}
			if ($this->is_form_field_required('end_time', $atts) && '' === $values['end_time']) {
				$errors[] = 'End time is required.';
			}
			if ($this->is_form_field_visible('guest_count', $atts)) {
				if ($this->is_form_field_required('guest_count', $atts) && '' === $values['guest_count']) {
					$errors[] = 'Number of people is required.';
				} elseif ('' !== $values['guest_count'] && (!ctype_digit($values['guest_count']) || (int) $values['guest_count'] < 1)) {
					$errors[] = 'Number of people must be a whole number greater than 0.';
				}
			}

			$text_required_fields = array(
				'company'                => 'Company is required.',
				'additional_information' => 'Additional information is required.',
				'address1'               => 'Offsite address line 1 is required.',
				'address2'               => 'Offsite address line 2 is required.',
				'city'                   => 'Offsite city is required.',
				'state'                  => 'Offsite state is required.',
				'zip_code'               => 'Offsite zip code is required.',
				'campaign_content'       => 'Campaign content is required.',
				'gclid'                  => 'Google Click ID is required.',
			);
			foreach ($text_required_fields as $field_key => $error_message) {
				if ($this->is_form_field_required($field_key, $atts) && '' === trim((string) $values[$field_key])) {
					$errors[] = $error_message;
				}
			}

			if ($this->is_form_field_required('email_opt_in', $atts) && !$this->is_truthy($values['email_opt_in'])) {
				$errors[] = 'Email opt-in consent is required.';
			}
			if ($this->is_form_field_required('gdpr_consent_granted', $atts) && !$this->is_truthy($values['gdpr_consent_granted'])) {
				$errors[] = 'GDPR consent is required.';
			}

			if ($atts['show_location_selector'] && !empty($atts['location_routes']) && '' === $values['location_route']) {
				$errors[] = 'Please select a location.';
			}

			$resolved_referral_source_id = $this->resolve_referral_source_id($values, $atts);
			if ($this->is_form_field_required('referral_source_id', $atts) && '' === $resolved_referral_source_id) {
				$errors[] = 'Please select how you heard about us.';
			}

			if ('' !== $resolved_referral_source_id && $this->is_form_field_visible('referral_source_other', $atts)) {
				$referral_option = $this->find_referral_option_by_id($resolved_referral_source_id, $atts['referral_options']);
				if (!empty($referral_option) && $referral_option['allow_other'] && '' === $values['referral_source_other']) {
					$errors[] = 'Please provide details for "Other" referral source.';
				}
			}

			return $errors;
		}

		private function build_request_body(array $values, array $atts) {
			$phone_number = $this->format_phone_number_for_display($values['phone_number']);
			if ($this->is_form_field_visible('phone_extension', $atts) && '' !== $values['phone_extension']) {
				$phone_number .= ' x' . preg_replace('/[^0-9]/', '', (string) $values['phone_extension']);
			}

			$body = array(
				'simple_error_messages'        => 'true',
			);
			if ($this->is_form_field_visible('first_name', $atts)) {
				$body['lead[first_name]'] = $values['first_name'];
			}
			if ($this->is_form_field_visible('last_name', $atts)) {
				$body['lead[last_name]'] = $values['last_name'];
			}
			if ($this->is_form_field_visible('email_address', $atts) && '' !== $values['email_address']) {
				$body['lead[email_address]'] = $values['email_address'];
			}
			if ($this->is_form_field_visible('phone_number', $atts) && '' !== $phone_number) {
				$body['lead[phone_number]'] = $phone_number;
			}
			if ($this->is_form_field_visible('contact_preference', $atts) && '' !== $values['contact_preference']) {
				$body['lead[contact_preference]'] = $values['contact_preference'];
			}
			if ($this->is_form_field_visible('company', $atts) && '' !== $values['company']) {
				$body['lead[company]'] = $values['company'];
			}
			if ($this->is_form_field_visible('event_description', $atts) && '' !== $values['event_description']) {
				$body['lead[event_description]'] = $values['event_description'];
			}
			if ($this->is_form_field_visible('event_style', $atts) && '' !== $values['event_style']) {
				$body['lead[event_style]'] = $values['event_style'];
			}
			if ($this->is_form_field_visible('event_date', $atts) && '' !== $values['event_date']) {
				$body['lead[event_date]'] = $this->normalize_date($values['event_date']);
			}
			if ($this->is_form_field_visible('start_time', $atts) && '' !== $values['start_time']) {
				$body['lead[start_time]'] = $this->normalize_time($values['start_time']);
			}
			if ($this->is_form_field_visible('end_time', $atts) && '' !== $values['end_time']) {
				$body['lead[end_time]'] = $this->normalize_time($values['end_time']);
			}
			if ($this->is_form_field_visible('guest_count', $atts) && '' !== $values['guest_count']) {
				$body['lead[guest_count]'] = (int) $values['guest_count'];
			}
			if ($this->is_form_field_visible('additional_information', $atts) && '' !== $values['additional_information']) {
				$body['lead[additional_information]'] = $values['additional_information'];
			}
			if ($this->is_form_field_visible('email_opt_in', $atts)) {
				$body['lead[email_opt_in]'] = $this->is_truthy($values['email_opt_in']) ? 'true' : 'false';
			}
			if ($this->is_form_field_visible('gdpr_consent_granted', $atts)) {
				$body['lead[gdpr_consent_granted]'] = $this->is_truthy($values['gdpr_consent_granted']) ? 1 : 0;
			}

			$offsite_address = array();
			$offsite_map = array(
				'address1' => 'address1',
				'address2' => 'address2',
				'city'     => 'city',
				'state'    => 'state',
				'zip_code' => 'zip_code',
			);
			foreach ($offsite_map as $field_key => $api_key) {
				if ($this->is_form_field_visible($field_key, $atts) && '' !== trim((string) $values[$field_key])) {
					$offsite_address[$api_key] = $values[$field_key];
				}
			}
			foreach ($offsite_address as $api_key => $offsite_value) {
				$body['lead[offsite_address_attributes][' . $api_key . ']'] = $offsite_value;
			}

			$location_id = $this->resolve_numeric_preference($values['selected_location_id'], $atts['location_id']);
			$lead_form_id = $this->resolve_numeric_preference($values['selected_lead_form_id'], $atts['lead_form_id']);
			$lead_source_id = $this->resolve_numeric_preference($values['selected_lead_source_id'], $atts['lead_source_id']);
			$referral_source_id = $this->resolve_referral_source_id($values, $atts);

			if ('' !== $location_id) {
				$body['lead[location_id]'] = (int) $location_id;
			}

			if ('' !== $lead_form_id) {
				$body['lead_form_id'] = (int) $lead_form_id;
			}

			if ('' !== $lead_source_id) {
				$body['lead_source_id'] = (int) $lead_source_id;
			}

			if ('' !== $referral_source_id) {
				$body['referral_source_id'] = (int) $referral_source_id;
			}

			if ('' !== $referral_source_id && $this->is_form_field_visible('referral_source_other', $atts) && '' !== $values['referral_source_other']) {
				$body['referral_source_other'] = $values['referral_source_other'];
			}

			$tracking_fields = array(
				'campaign_source',
				'campaign_medium',
				'campaign_name',
				'campaign_term',
				'campaign_content',
				'gclid',
			);
			foreach ($tracking_fields as $tracking_field) {
				if ('' !== $values[$tracking_field]) {
					$body['lead[' . $tracking_field . ']'] = $values[$tracking_field];
				}
			}

			if ($this->is_truthy($atts['validate_only'])) {
				$body['validate_only'] = 'true';
			}

			return $body;
		}

		private function get_api_reference_data($bypass_cache = false) {
			$settings = $this->get_settings();
			$public_key = trim((string) $settings['public_key']);

			$data = array(
				'locations'        => array(),
				'lead_forms'       => array(),
				'lead_sources'     => array(),
				'referral_sources' => array(),
				'error'            => '',
			);

			if ('' === $public_key) {
				$data['error'] = 'Add your Public API Key and save settings to load API-powered dropdowns.';
				return $data;
			}

			$cache_key = $this->api_reference_cache_key($public_key);
			if (!$bypass_cache) {
				$cached = get_transient($cache_key);
				if (is_array($cached)) {
					return array_merge($data, $cached);
				}
			}

			$sites_response = $this->fetch_api_json('/sites.json', $public_key);
			if (is_wp_error($sites_response)) {
				$data['error'] = $sites_response->get_error_message();
				return $data;
			}

			$locations_response = $this->fetch_api_json('/locations.json', $public_key);
			if (is_wp_error($locations_response)) {
				$data['error'] = $locations_response->get_error_message();
				return $data;
			}

			$lead_forms_response = $this->fetch_api_json('/lead_forms.json', $public_key);
			if (is_wp_error($lead_forms_response)) {
				$data['error'] = $lead_forms_response->get_error_message();
				return $data;
			}

			$lead_sources_map = array();
			$referral_sources_map = array();
			foreach ($sites_response as $site_item) {
				if (empty($site_item['site']) || !is_array($site_item['site'])) {
					continue;
				}
				$site = $site_item['site'];

				$site_lead_sources = !empty($site['lead_sources']) && is_array($site['lead_sources']) ? $site['lead_sources'] : array();
				foreach ($site_lead_sources as $lead_source) {
					$id = $this->normalize_numeric_string(isset($lead_source['id']) ? $lead_source['id'] : '');
					$name = sanitize_text_field(isset($lead_source['name']) ? (string) $lead_source['name'] : '');
					if ('' === $id || '' === $name) {
						continue;
					}
					$lead_sources_map[$id] = array('id' => $id, 'name' => $name);
				}

				$site_referral_sources = !empty($site['referral_sources']) && is_array($site['referral_sources']) ? $site['referral_sources'] : array();
				foreach ($site_referral_sources as $referral_source) {
					$id = $this->normalize_numeric_string(isset($referral_source['id']) ? $referral_source['id'] : '');
					$name = sanitize_text_field(isset($referral_source['name']) ? (string) $referral_source['name'] : '');
					if ('' === $id || '' === $name) {
						continue;
					}
					$referral_sources_map[$id] = array('id' => $id, 'name' => $name);
				}
			}

			$locations = array();
			foreach ($locations_response as $location_item) {
				if (empty($location_item['location']) || !is_array($location_item['location'])) {
					continue;
				}
				$location = $location_item['location'];
				$id = $this->normalize_numeric_string(isset($location['id']) ? $location['id'] : '');
				$name = sanitize_text_field(isset($location['name']) ? (string) $location['name'] : '');
				if ('' === $id || '' === $name) {
					continue;
				}
				$locations[] = array(
					'id'      => $id,
					'name'    => $name,
					'site_id' => $this->normalize_numeric_string(isset($location['site_id']) ? $location['site_id'] : ''),
				);
			}

			$lead_forms = array();
			foreach ($lead_forms_response as $lead_form_item) {
				if (empty($lead_form_item['lead_form']) || !is_array($lead_form_item['lead_form'])) {
					continue;
				}
				$lead_form = $lead_form_item['lead_form'];
				$id = $this->normalize_numeric_string(isset($lead_form['id']) ? $lead_form['id'] : '');
				$name = sanitize_text_field(isset($lead_form['name']) ? (string) $lead_form['name'] : '');
				if ('' === $id || '' === $name) {
					continue;
				}

				$location_ids = array();
				$lead_form_locations = !empty($lead_form['locations']) && is_array($lead_form['locations']) ? $lead_form['locations'] : array();
				foreach ($lead_form_locations as $lead_form_location) {
					$location_id = $this->normalize_numeric_string(isset($lead_form_location['id']) ? $lead_form_location['id'] : '');
					if ('' !== $location_id) {
						$location_ids[] = $location_id;
					}
				}

				$lead_forms[] = array(
					'id'           => $id,
					'name'         => $name,
					'location_ids' => array_values(array_unique($location_ids)),
				);
			}

			$lead_sources = array_values($lead_sources_map);
			$referral_sources = array_values($referral_sources_map);

			usort($locations, array($this, 'compare_items_by_name'));
			usort($lead_forms, array($this, 'compare_items_by_name'));
			usort($lead_sources, array($this, 'compare_items_by_name'));
			usort($referral_sources, array($this, 'compare_items_by_name'));

			$data = array(
				'locations'        => $locations,
				'lead_forms'       => $lead_forms,
				'lead_sources'     => $lead_sources,
				'referral_sources' => $referral_sources,
				'error'            => '',
			);

			set_transient($cache_key, $data, self::API_CACHE_TTL);

			return $data;
		}

		private function fetch_api_json($path, $public_key) {
			$normalized_path = '/' . ltrim((string) $path, '/');
			$url = add_query_arg(
				'public_key',
				rawurlencode((string) $public_key),
				self::API_BASE_URL . $normalized_path
			);

			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 20,
					'redirection' => 3,
					'headers'     => array(
						'Accept' => 'application/json',
					),
				)
			);

			if (is_wp_error($response)) {
				return new WP_Error('tripleseat_api_request', 'Tripleseat API request failed: ' . $response->get_error_message());
			}

			$code = (int) wp_remote_retrieve_response_code($response);
			if ($code < 200 || $code >= 300) {
				return new WP_Error('tripleseat_api_http', 'Tripleseat API returned HTTP ' . $code . ' for ' . $normalized_path . '.');
			}

			$decoded = json_decode((string) wp_remote_retrieve_body($response), true);
			if (!is_array($decoded)) {
				return new WP_Error('tripleseat_api_json', 'Tripleseat API returned invalid JSON for ' . $normalized_path . '.');
			}

			return $decoded;
		}

		private function api_reference_cache_key($public_key) {
			return 'tripleseat_nlf_api_' . md5((string) $public_key);
		}

		private function clear_api_reference_cache() {
			$settings = $this->get_settings();
			$public_key = trim((string) $settings['public_key']);
			if ('' === $public_key) {
				return;
			}
			delete_transient($this->api_reference_cache_key($public_key));
		}

		private function compare_items_by_name($first, $second) {
			$first_name = isset($first['name']) ? strtolower((string) $first['name']) : '';
			$second_name = isset($second['name']) ? strtolower((string) $second['name']) : '';
			return strcmp($first_name, $second_name);
		}

		private function form_field_definitions() {
			return array(
				'first_name'            => array('label' => 'First name', 'default_visible' => true,  'default_required' => true),
				'last_name'             => array('label' => 'Last name', 'default_visible' => true,  'default_required' => true),
				'email_address'         => array('label' => 'Email address', 'default_visible' => true,  'default_required' => true),
				'phone_number'          => array('label' => 'Phone number', 'default_visible' => true,  'default_required' => true),
				'phone_extension'       => array('label' => 'Phone extension', 'default_visible' => true,  'default_required' => false),
				'contact_preference'    => array('label' => 'Contact preference', 'default_visible' => false, 'default_required' => false),
				'company'               => array('label' => 'Company', 'default_visible' => true,  'default_required' => false),
				'event_description'     => array('label' => 'Nature of this event', 'default_visible' => true,  'default_required' => true),
				'event_style'           => array('label' => 'Event style', 'default_visible' => false, 'default_required' => false),
				'event_date'            => array('label' => 'Event date', 'default_visible' => true,  'default_required' => true),
				'start_time'            => array('label' => 'Start time', 'default_visible' => true,  'default_required' => true),
				'end_time'              => array('label' => 'End time', 'default_visible' => true,  'default_required' => true),
				'guest_count'           => array('label' => 'Number of people', 'default_visible' => true,  'default_required' => true),
				'additional_information'=> array('label' => 'Additional information', 'default_visible' => true,  'default_required' => false),
				'address1'              => array('label' => 'Offsite address line 1', 'default_visible' => false, 'default_required' => false),
				'address2'              => array('label' => 'Offsite address line 2', 'default_visible' => false, 'default_required' => false),
				'city'                  => array('label' => 'Offsite city', 'default_visible' => false, 'default_required' => false),
				'state'                 => array('label' => 'Offsite state', 'default_visible' => false, 'default_required' => false),
				'zip_code'              => array('label' => 'Offsite zip code', 'default_visible' => false, 'default_required' => false),
				'referral_source_id'    => array('label' => 'How did you hear about us?', 'default_visible' => true,  'default_required' => false),
				'referral_source_other' => array('label' => 'Referral source other text', 'default_visible' => true,  'default_required' => false),
				'email_opt_in'          => array('label' => 'Email opt-in consent', 'default_visible' => false, 'default_required' => false),
				'gdpr_consent_granted'  => array('label' => 'GDPR consent granted', 'default_visible' => false, 'default_required' => false),
				'campaign_content'      => array('label' => 'Campaign content (UTM)', 'default_visible' => false, 'default_required' => false),
				'gclid'                 => array('label' => 'Google Click ID (gclid)', 'default_visible' => false, 'default_required' => false),
			);
		}

		private function event_style_options() {
			return array(
				'onpremise' => 'On-Premise',
				'pickup'    => 'Pickup',
				'dropoff'   => 'Dropoff',
				'catering'  => 'Catering',
				'largeparty'=> 'Large Party',
			);
		}

		private function default_visible_field_keys() {
			$visible = array();
			foreach ($this->form_field_definitions() as $field_key => $definition) {
				if (!empty($definition['default_visible'])) {
					$visible[] = $field_key;
				}
			}
			return $visible;
		}

		private function default_required_field_keys() {
			$required = array();
			foreach ($this->form_field_definitions() as $field_key => $definition) {
				if (!empty($definition['default_required'])) {
					$required[] = $field_key;
				}
			}
			return $required;
		}

		private function default_icon_field_keys() {
			$icons = array();
			foreach ($this->form_field_definitions() as $field_key => $definition) {
				if (!empty($definition['default_visible'])) {
					$icons[] = $field_key;
				}
			}
			return $icons;
		}

		private function form_field_icon_map() {
			return array(
				'first_name'             => 'fa-user',
				'last_name'              => 'fa-user',
				'email_address'          => 'fa-envelope',
				'phone_number'           => 'fa-phone',
				'phone_extension'        => 'fa-hashtag',
				'contact_preference'     => 'fa-comments',
				'company'                => 'fa-building',
				'event_description'      => 'fa-calendar',
				'event_style'            => 'fa-list-ul',
				'event_date'             => 'fa-calendar-days',
				'start_time'             => 'fa-clock',
				'end_time'               => 'fa-clock',
				'guest_count'            => 'fa-users',
				'additional_information' => 'fa-comment-dots',
				'address1'               => 'fa-location-dot',
				'address2'               => 'fa-location-dot',
				'city'                   => 'fa-city',
				'state'                  => 'fa-map',
				'zip_code'               => 'fa-map-pin',
				'referral_source_id'     => 'fa-bullhorn',
				'referral_source_other'  => 'fa-pencil',
				'campaign_content'       => 'fa-megaphone',
				'gclid'                  => 'fa-link',
				'location_route'         => 'fa-location-dot',
			);
		}

		private function parse_form_field_list($raw_fields, array $allowed_field_keys) {
			$normalized = str_replace(array("\\r\\n", "\\n", "\\r"), "\n", (string) $raw_fields);
			$parts = preg_split('/[\s,;|]+/', $normalized);
			if (!is_array($parts)) {
				return array();
			}

			$allowed_lookup = array_fill_keys($allowed_field_keys, true);
			$parsed = array();
			$seen = array();
			foreach ($parts as $part) {
				$key = sanitize_key((string) $part);
				if ('' === $key || isset($seen[$key]) || !isset($allowed_lookup[$key])) {
					continue;
				}
				$parsed[] = $key;
				$seen[$key] = true;
			}

			return $parsed;
		}

		private function is_form_field_visible($field_key, array $atts) {
			return !empty($atts['visible_fields']) && in_array((string) $field_key, $atts['visible_fields'], true);
		}

		private function is_form_field_required($field_key, array $atts) {
			return $this->is_form_field_visible($field_key, $atts)
				&& !empty($atts['required_fields'])
				&& in_array((string) $field_key, $atts['required_fields'], true);
		}

		private function normalize_contact_preference($value) {
			$normalized = strtolower(trim((string) $value));
			if ('email' === $normalized) {
				return 'Email';
			}
			if ('phone' === $normalized) {
				return 'Phone';
			}
			return '';
		}

		private function default_input_css() {
			return implode(
				"\n",
				array(
					'.tripleseat-native-lead-form label {',
					'  font-size: 12pt;',
					'  line-height: 1.3;',
					'}',
					'.tripleseat-native-lead-form input[type="text"],',
					'.tripleseat-native-lead-form input[type="email"],',
					'.tripleseat-native-lead-form input[type="tel"],',
					'.tripleseat-native-lead-form input[type="date"],',
					'.tripleseat-native-lead-form input[type="time"],',
					'.tripleseat-native-lead-form input[type="number"],',
					'.tripleseat-native-lead-form select,',
					'.tripleseat-native-lead-form textarea {',
					'  width: 100%;',
					'  max-width: none;',
					'  padding: 10px 12px;',
					'  border: 1px solid #d1d5db;',
					'  border-radius: 6px;',
					'  box-sizing: border-box;',
					'  font-size: 14pt;',
					'  line-height: 1.35;',
					'}',
					'.tripleseat-native-lead-form textarea {',
					'  min-height: 120px;',
					'  resize: vertical;',
					'}',
				)
			);
		}

		private function legacy_default_input_css() {
			return implode(
				"\n",
				array(
					'.tripleseat-native-lead-form input[type="text"],',
					'.tripleseat-native-lead-form input[type="email"],',
					'.tripleseat-native-lead-form input[type="tel"],',
					'.tripleseat-native-lead-form input[type="date"],',
					'.tripleseat-native-lead-form input[type="time"],',
					'.tripleseat-native-lead-form input[type="number"],',
					'.tripleseat-native-lead-form select,',
					'.tripleseat-native-lead-form textarea {',
					'  width: 100%;',
					'  max-width: 560px;',
					'  padding: 10px 12px;',
					'  border: 1px solid #d1d5db;',
					'  border-radius: 6px;',
					'  box-sizing: border-box;',
					'}',
				)
			);
		}

		private function normalize_css_for_comparison($css) {
			$normalized = preg_replace('/\s+/', ' ', trim((string) $css));
			return is_string($normalized) ? trim($normalized) : '';
		}

		private function default_settings() {
			return array(
				'public_key'              => '',
				'endpoint_base_url'       => self::DEFAULT_ENDPOINT_BASE_URL,
				'default_success_message' => '',
				'custom_input_css'        => $this->default_input_css(),
				'saved_shortcodes'        => array(),
			);
		}

		private function get_settings() {
			$saved = get_option(self::OPTION_NAME, array());
			if (!is_array($saved)) {
				$saved = array();
			}

			if (
				isset($saved['custom_input_css'])
				&& '' !== trim((string) $saved['custom_input_css'])
				&& $this->normalize_css_for_comparison($saved['custom_input_css']) === $this->normalize_css_for_comparison($this->legacy_default_input_css())
			) {
				$saved['custom_input_css'] = $this->default_input_css();
			}

			return array_merge($this->default_settings(), $saved);
		}

		private function build_endpoint_url(array $settings) {
			$public_key = trim((string) $settings['public_key']);
			$base_url = trim((string) $settings['endpoint_base_url']);

			if ('' === $base_url) {
				$base_url = self::DEFAULT_ENDPOINT_BASE_URL;
			}

			if ('' === $public_key) {
				return '';
			}

			if (false !== strpos($base_url, '{public_key}')) {
				return str_replace('{public_key}', rawurlencode($public_key), $base_url);
			}

			if (preg_match('/(?:^|[?&])public_key=/', $base_url)) {
				return $base_url;
			}

			$joiner = false === strpos($base_url, '?') ? '?' : '&';

			return $base_url . $joiner . 'public_key=' . rawurlencode($public_key);
		}

		private function normalize_date($date_value) {
			$timestamp = strtotime((string) $date_value);
			if (false === $timestamp) {
				return $date_value;
			}

			return date('m/d/Y', $timestamp);
		}

		private function normalize_time($time_value) {
			$timestamp = strtotime((string) $time_value);
			if (false === $timestamp) {
				return $time_value;
			}

			return date('g:i A', $timestamp);
		}

		private function phone_digits($phone_value) {
			return preg_replace('/\D+/', '', (string) $phone_value);
		}

		private function format_phone_number_for_display($phone_value) {
			$trimmed_phone = trim((string) $phone_value);
			$digits = $this->phone_digits($trimmed_phone);

			if (strlen($digits) === 10) {
				return sprintf('(%s) %s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 4));
			}

			if (strlen($digits) === 11 && '1' === substr($digits, 0, 1)) {
				return sprintf('+1 (%s) %s-%s', substr($digits, 1, 3), substr($digits, 4, 3), substr($digits, 7, 4));
			}

			return '' !== $trimmed_phone ? $trimmed_phone : $digits;
		}

		private function is_truthy($value) {
			$normalized = strtolower(trim((string) $value));
			return in_array($normalized, array('1', 'true', 'yes', 'on'), true);
		}

		private function normalize_api_errors($errors) {
			$formatted = array();

			if (is_array($errors)) {
				foreach ($errors as $key => $value) {
					if (is_array($value)) {
						foreach ($value as $message) {
							$formatted[] = is_string($key) ? $key . ': ' . sanitize_text_field((string) $message) : sanitize_text_field((string) $message);
						}
						continue;
					}

					$formatted[] = sanitize_text_field((string) $value);
				}
			}

			if (empty($formatted)) {
				$formatted[] = 'An unknown error occurred.';
			}

			return $formatted;
		}

			private function sanitize_saved_shortcodes(array $saved_shortcodes) {
				$normalized = array();
				$seen_form_ids = array();

			foreach ($saved_shortcodes as $saved_shortcode) {
				if (!is_array($saved_shortcode)) {
					continue;
				}

				$form_id = isset($saved_shortcode['form_id']) ? sanitize_key((string) $saved_shortcode['form_id']) : '';
				$shortcode = isset($saved_shortcode['shortcode']) ? sanitize_text_field((string) $saved_shortcode['shortcode']) : '';
				if ('' === $form_id || '' === $shortcode || isset($seen_form_ids[$form_id])) {
					continue;
				}

				$normalized[] = array(
					'form_id'   => $form_id,
					'shortcode' => $shortcode,
				);
				$seen_form_ids[$form_id] = true;
			}

				return $normalized;
			}

			private function attach_shortcode_usage(array $saved_shortcodes) {
				if (empty($saved_shortcodes)) {
					return array();
				}

				$form_ids = array();
				foreach ($saved_shortcodes as $saved_shortcode) {
					if (!is_array($saved_shortcode) || empty($saved_shortcode['form_id'])) {
						continue;
					}
					$form_id = sanitize_key((string) $saved_shortcode['form_id']);
					if ('' !== $form_id) {
						$form_ids[$form_id] = true;
					}
				}

				$usage_map = $this->find_shortcode_usage_map(array_keys($form_ids));
				$with_usage = array();
				foreach ($saved_shortcodes as $saved_shortcode) {
					if (!is_array($saved_shortcode)) {
						continue;
					}
					$form_id = isset($saved_shortcode['form_id']) ? sanitize_key((string) $saved_shortcode['form_id']) : '';
					$saved_shortcode['usage'] = isset($usage_map[$form_id]) ? $usage_map[$form_id] : array();
					$with_usage[] = $saved_shortcode;
				}

				return $with_usage;
			}

			private function find_shortcode_usage_map(array $form_ids) {
				$usage_map = array();
				foreach ($form_ids as $form_id) {
					$normalized_form_id = sanitize_key((string) $form_id);
					if ('' !== $normalized_form_id) {
						$usage_map[$normalized_form_id] = array();
					}
				}
				if (empty($usage_map)) {
					return $usage_map;
				}

				global $wpdb;
				if (!is_object($wpdb) || !method_exists($wpdb, 'esc_like') || !method_exists($wpdb, 'get_results')) {
					return $usage_map;
				}
				$like_shortcode = '%' . $wpdb->esc_like('[tripleseat_lead_form') . '%';
				$posts = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT ID, post_title, post_type, post_status, post_content
						FROM {$wpdb->posts}
						WHERE post_content LIKE %s
						  AND post_status NOT IN ('auto-draft', 'inherit', 'trash')
						  AND post_type NOT IN ('revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache')",
						$like_shortcode
					),
					ARRAY_A
				);
				if (!is_array($posts) || empty($posts)) {
					return $usage_map;
				}

				$shortcode_pattern = get_shortcode_regex(array('tripleseat_lead_form'));
				$seen_posts_per_form = array();

				foreach ($posts as $post_row) {
					$post_id = isset($post_row['ID']) ? (int) $post_row['ID'] : 0;
					$post_content = isset($post_row['post_content']) ? (string) $post_row['post_content'] : '';
					if ($post_id <= 0 || '' === $post_content) {
						continue;
					}
					if (!preg_match_all('/' . $shortcode_pattern . '/s', $post_content, $matches, PREG_SET_ORDER)) {
						continue;
					}

					foreach ($matches as $match) {
						if (!isset($match[2]) || 'tripleseat_lead_form' !== $match[2]) {
							continue;
						}

						$parsed_attributes = shortcode_parse_atts(isset($match[3]) ? (string) $match[3] : '');
						$used_form_id = 'default';
						if (is_array($parsed_attributes) && isset($parsed_attributes['form_id'])) {
							$parsed_form_id = sanitize_key((string) $parsed_attributes['form_id']);
							if ('' !== $parsed_form_id) {
								$used_form_id = $parsed_form_id;
							}
						}

						if (!isset($usage_map[$used_form_id])) {
							continue;
						}

						if (isset($seen_posts_per_form[$used_form_id][$post_id])) {
							continue;
						}

						$post_title = isset($post_row['post_title']) ? sanitize_text_field((string) $post_row['post_title']) : '';
						$post_type = isset($post_row['post_type']) ? sanitize_key((string) $post_row['post_type']) : '';
						if ('' === $post_title) {
							$post_title = '(no title)';
						}

						$edit_url = get_edit_post_link($post_id, '');
						$usage_map[$used_form_id][] = array(
							'id'        => $post_id,
							'title'     => $post_title,
							'post_type' => $post_type,
							'edit_url'  => $edit_url ? esc_url_raw($edit_url) : '',
						);
						$seen_posts_per_form[$used_form_id][$post_id] = true;
					}
				}

				return $usage_map;
			}

			private function serialize_referral_sources_for_shortcode(array $referral_sources) {
			$lines = array();
			foreach ($referral_sources as $referral_source) {
				if (!is_array($referral_source)) {
					continue;
				}

				$id = $this->normalize_numeric_string(isset($referral_source['id']) ? $referral_source['id'] : '');
				$name = sanitize_text_field(isset($referral_source['name']) ? (string) $referral_source['name'] : '');
				if ('' === $id || '' === $name) {
					continue;
				}

				$line = $id . '|' . $name;
				if (false !== stripos($name, 'other')) {
					$line .= '|allow_other';
				}
				$lines[] = $line;
			}

			return implode("\n", $lines);
		}

		private function parse_referral_options($raw_options) {
			$options = array();
			$normalized_options = str_replace(array("\\r\\n", "\\n", "\\r"), "\n", (string) $raw_options);
			$lines = preg_split('/\r\n|\r|\n/', $normalized_options);
			if (!is_array($lines)) {
				return $options;
			}

			foreach ($lines as $line) {
				$line = trim((string) $line);
				if ('' === $line) {
					continue;
				}

				$parts = array_map('trim', explode('|', $line));
				if (count($parts) < 2) {
					continue;
				}

				$id = $this->normalize_numeric_string($parts[0]);
				$label = sanitize_text_field($parts[1]);
				$allow_other = false;
				if (isset($parts[2])) {
					$allow_other = in_array(strtolower($parts[2]), array('1', 'true', 'yes', 'allow_other', 'other'), true);
				}

				if ('' === $id || '' === $label) {
					continue;
				}

				$options[] = array(
					'id'          => $id,
					'label'       => $label,
					'allow_other' => $allow_other,
				);
			}

			return $options;
		}

		private function parse_location_routes($raw_routes) {
			$routes = array();
			$normalized_routes = str_replace(array("\\r\\n", "\\n", "\\r"), "\n", (string) $raw_routes);
			$lines = preg_split('/\r\n|\r|\n/', $normalized_routes);
			if (!is_array($lines)) {
				return $routes;
			}

			$index = 0;
			foreach ($lines as $line) {
				$line = trim((string) $line);
				if ('' === $line) {
					continue;
				}

				$parts = array_map('trim', explode('|', $line));
				if (count($parts) < 3) {
					continue;
				}

				$label = sanitize_text_field($parts[0]);
				$location_id = $this->normalize_numeric_string($parts[1]);
				$lead_form_id = $this->normalize_numeric_string($parts[2]);
				$lead_source_id = isset($parts[3]) ? $this->normalize_numeric_string($parts[3]) : '';

				if ('' === $label || '' === $location_id) {
					continue;
				}

				$routes[] = array(
					'key'            => 'route_' . $index,
					'label'          => $label,
					'location_id'    => $location_id,
					'lead_form_id'   => $lead_form_id,
					'lead_source_id' => $lead_source_id,
				);
				$index++;
			}

			return $routes;
		}

		private function find_location_route_by_key($route_key, array $routes) {
			foreach ($routes as $route) {
				if (!empty($route['key']) && $route_key === $route['key']) {
					return $route;
				}
			}

			return array();
		}

		private function find_referral_option_by_id($referral_source_id, array $options) {
			foreach ($options as $option) {
				if (!empty($option['id']) && $referral_source_id === $option['id']) {
					return $option;
				}
			}

			return array();
		}

		private function resolve_numeric_preference($primary_value, $fallback_value) {
			$primary = $this->normalize_numeric_string($primary_value);
			if ('' !== $primary) {
				return $primary;
			}

			return $this->normalize_numeric_string($fallback_value);
		}

		private function resolve_referral_source_id(array $values, array $atts) {
			return $this->resolve_numeric_preference($values['referral_source_id'], $atts['referral_source_id']);
		}

		private function normalize_numeric_string($value) {
			$normalized = preg_replace('/[^0-9]/', '', (string) $value);
			return null === $normalized ? '' : $normalized;
		}

		private function resolve_tracking_values() {
			$values = array(
				'campaign_source'  => $this->get_tracking_cookie_value('campaign_source'),
				'campaign_medium'  => $this->get_tracking_cookie_value('campaign_medium'),
				'campaign_name'    => $this->get_tracking_cookie_value('campaign_name'),
				'campaign_term'    => $this->get_tracking_cookie_value('campaign_term'),
				'campaign_content' => $this->get_tracking_cookie_value('campaign_content'),
				'gclid'            => $this->get_tracking_cookie_value('gclid'),
			);

			$query_to_field_map = array(
				'utm_source'       => 'campaign_source',
				'utm_medium'       => 'campaign_medium',
				'utm_campaign'     => 'campaign_name',
				'utm_term'         => 'campaign_term',
				'utm_content'      => 'campaign_content',
				'campaign_source'  => 'campaign_source',
				'campaign_medium'  => 'campaign_medium',
				'campaign_name'    => 'campaign_name',
				'campaign_term'    => 'campaign_term',
				'campaign_content' => 'campaign_content',
				'gclid'            => 'gclid',
			);

			foreach ($query_to_field_map as $query_key => $field_key) {
				if (!isset($_GET[$query_key])) {
					continue;
				}

				$query_value = sanitize_text_field(wp_unslash($_GET[$query_key]));
				if ('' === $query_value) {
					continue;
				}

				$values[$field_key] = $query_value;
				$this->set_tracking_cookie_value($field_key, $query_value);
			}

			return $values;
		}

		private function get_tracking_cookie_value($field_key) {
			$cookie_name = $this->tracking_cookie_name($field_key);
			if (!isset($_COOKIE[$cookie_name])) {
				return '';
			}

			return sanitize_text_field(wp_unslash($_COOKIE[$cookie_name]));
		}

		private function set_tracking_cookie_value($field_key, $value) {
			$cookie_name = $this->tracking_cookie_name($field_key);
			$expires = time() + (self::TRACKING_COOKIE_DAYS * DAY_IN_SECONDS);

			if (!headers_sent()) {
				setcookie($cookie_name, $value, $expires, '/');
			}
			$_COOKIE[$cookie_name] = $value;
		}

		private function tracking_cookie_name($field_key) {
			return 'tripleseat_nlf_' . sanitize_key((string) $field_key);
		}

		private function render_form(array $atts, array $state) {
			$values = $state['values'];
			$settings = $this->get_settings();
			$form_id = sanitize_key((string) $atts['form_id']);
			$selected_referral_source_id = '' !== $values['referral_source_id'] ? $values['referral_source_id'] : $atts['referral_source_id'];
			$has_phone_extension = '' !== trim((string) $values['phone_extension']);
			$event_style_options = $this->event_style_options();
			$email_opt_in_checked = $this->is_truthy($values['email_opt_in']);
			$gdpr_consent_checked = $this->is_truthy($values['gdpr_consent_granted']);
			$is_visible = function ($field_key) use ($atts) {
				return $this->is_form_field_visible($field_key, $atts);
			};
			$is_required = function ($field_key) use ($atts) {
				return $this->is_form_field_required($field_key, $atts);
			};
				$show_name_row = $is_visible('first_name') && $is_visible('last_name');
				$show_email_phone_row = $is_visible('email_address') && $is_visible('phone_number');
				$show_contact_company_row = $is_visible('contact_preference') && $is_visible('company');
				$show_event_style_date_row = $is_visible('event_style') && $is_visible('event_date');
				$show_time_row = $is_visible('start_time') && $is_visible('end_time');
				$show_address_lines_row = $is_visible('address1') && $is_visible('address2');
				$show_city_state_row = $is_visible('city') && $is_visible('state');
				$show_referral_other = $is_visible('referral_source_id') && $is_visible('referral_source_other');
				$show_tracking_row = $is_visible('campaign_content') && $is_visible('gclid');
				$field_icon_map = $this->form_field_icon_map();
				$enabled_icon_fields = !empty($atts['icon_fields']) && is_array($atts['icon_fields']) ? $atts['icon_fields'] : array();
				if ($atts['show_location_selector']) {
					$enabled_icon_fields[] = 'location_route';
				}
				$enabled_icon_fields = array_values(array_unique($enabled_icon_fields));
				$custom_input_css = trim((string) $settings['custom_input_css']);
			if ('' === $custom_input_css) {
				$custom_input_css = $this->default_input_css();
			}

			ob_start();
			?>
				<form method="post" class="tripleseat-native-lead-form" id="<?php echo esc_attr($form_id); ?>-tripleseat-form">
					<style>
					.tripleseat-native-lead-form {
						max-width: 680px;
						display: flex;
						flex-direction: column;
						gap: 10px;
						width: 100%;
					}
					.tripleseat-native-lead-form > p,
					.tripleseat-native-lead-form > .tripleseat-inline-row,
					.tripleseat-native-lead-form > .tripleseat-form-errors,
					.tripleseat-native-lead-form > .tripleseat-form-notice {
						margin: 0;
						width: 100%;
					}
					.tripleseat-native-lead-form p {
						margin: 0;
					}
					.tripleseat-native-lead-form label {
						display: inline-block;
						margin-bottom: 6px;
						line-height: 1.25;
					}
					.tripleseat-native-lead-form .tripleseat-inline-row {
						display: grid;
						grid-template-columns: repeat(2, minmax(0, 1fr));
						gap: 10px 16px;
						align-items: start;
						width: 100%;
					}
					.tripleseat-native-lead-form .tripleseat-inline-row > p {
						margin: 0;
						width: 100%;
						min-width: 0;
					}
					.tripleseat-native-lead-form .tripleseat-phone-extension-wrap {
						margin-top: -4px;
					}
					.tripleseat-native-lead-form .tripleseat-phone-extension-toggle {
						display: flex;
						align-items: center;
						gap: 6px;
						font-size: 14px;
						margin-top: 4px;
						margin-bottom: 0;
					}
					.tripleseat-native-lead-form .tripleseat-phone-extension-input {
						width: min(100%, 180px) !important;
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon {
						position: relative;
						display: block;
						width: 100%;
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon.is-compact {
						width: min(100%, 180px);
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon .tripleseat-input-icon {
						position: absolute;
						left: 12px;
						top: 50%;
						transform: translateY(-50%);
						pointer-events: none;
						color: #64748b;
						font-size: 14px;
						line-height: 1;
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon.is-textarea .tripleseat-input-icon {
						top: 14px;
						transform: none;
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon input,
					.tripleseat-native-lead-form .tripleseat-input-with-icon select,
					.tripleseat-native-lead-form .tripleseat-input-with-icon textarea {
						padding-left: 38px;
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon.is-textarea textarea {
						padding-left: 38px;
					}
					@media (max-width: 782px) {
						.tripleseat-native-lead-form .tripleseat-inline-row {
							grid-template-columns: 1fr;
						}
					}
					<?php echo esc_html($custom_input_css); ?>
					.tripleseat-native-lead-form p > label {
						font-size: 12pt;
					}
					.tripleseat-native-lead-form p > input[type="text"]:not(.tripleseat-phone-extension-input),
					.tripleseat-native-lead-form p > input[type="email"],
					.tripleseat-native-lead-form p > input[type="tel"],
					.tripleseat-native-lead-form p > input[type="date"],
					.tripleseat-native-lead-form p > input[type="time"],
					.tripleseat-native-lead-form p > input[type="number"],
					.tripleseat-native-lead-form p > select,
					.tripleseat-native-lead-form p > textarea {
						width: 100% !important;
						max-width: none !important;
						font-size: 14pt;
						line-height: 1.35;
						box-sizing: border-box !important;
						display: block;
					}
					.tripleseat-native-lead-form .tripleseat-input-with-icon > input[type="text"],
					.tripleseat-native-lead-form .tripleseat-input-with-icon > input[type="email"],
					.tripleseat-native-lead-form .tripleseat-input-with-icon > input[type="tel"],
					.tripleseat-native-lead-form .tripleseat-input-with-icon > input[type="date"],
					.tripleseat-native-lead-form .tripleseat-input-with-icon > input[type="time"],
					.tripleseat-native-lead-form .tripleseat-input-with-icon > input[type="number"],
					.tripleseat-native-lead-form .tripleseat-input-with-icon > select,
					.tripleseat-native-lead-form .tripleseat-input-with-icon > textarea {
						width: 100% !important;
						max-width: none !important;
						box-sizing: border-box !important;
						display: block;
					}
					</style>
				<?php if (!empty($state['notice'])) : ?>
					<div class="tripleseat-form-notice tripleseat-form-notice-<?php echo esc_attr($state['notice_type']); ?>">
						<?php echo esc_html($state['notice']); ?>
					</div>
				<?php endif; ?>

				<?php if (!empty($state['errors'])) : ?>
					<ul class="tripleseat-form-errors">
						<?php foreach ($state['errors'] as $error) : ?>
							<li><?php echo esc_html($error); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ($atts['show_location_selector'] && !empty($atts['location_routes'])) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-location_route"><?php echo esc_html($atts['location_label']); ?> *</label><br>
						<select id="<?php echo esc_attr($form_id); ?>-location_route" name="location_route" required>
							<option value="">Select a location</option>
							<?php foreach ($atts['location_routes'] as $location_route) : ?>
								<option value="<?php echo esc_attr($location_route['key']); ?>" <?php selected($values['location_route'], $location_route['key']); ?>>
									<?php echo esc_html($location_route['label']); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endif; ?>

				<?php if ($show_name_row) : ?>
					<div class="tripleseat-inline-row">
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-first_name">First name<?php echo $is_required('first_name') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-first_name" type="text" name="first_name" <?php echo $is_required('first_name') ? 'required' : ''; ?> value="<?php echo esc_attr($values['first_name']); ?>">
						</p>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-last_name">Last name<?php echo $is_required('last_name') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-last_name" type="text" name="last_name" <?php echo $is_required('last_name') ? 'required' : ''; ?> value="<?php echo esc_attr($values['last_name']); ?>">
						</p>
					</div>
				<?php else : ?>
					<?php if ($is_visible('first_name')) : ?>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-first_name">First name<?php echo $is_required('first_name') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-first_name" type="text" name="first_name" <?php echo $is_required('first_name') ? 'required' : ''; ?> value="<?php echo esc_attr($values['first_name']); ?>">
						</p>
					<?php endif; ?>
					<?php if ($is_visible('last_name')) : ?>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-last_name">Last name<?php echo $is_required('last_name') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-last_name" type="text" name="last_name" <?php echo $is_required('last_name') ? 'required' : ''; ?> value="<?php echo esc_attr($values['last_name']); ?>">
						</p>
					<?php endif; ?>
				<?php endif; ?>

					<?php if ($show_email_phone_row) : ?>
						<div class="tripleseat-inline-row">
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-email_address">Email address<?php echo $is_required('email_address') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-email_address" type="email" name="email_address" <?php echo $is_required('email_address') ? 'required' : ''; ?> value="<?php echo esc_attr($values['email_address']); ?>" autocomplete="email" inputmode="email">
							</p>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-phone_number">Phone number<?php echo $is_required('phone_number') ? ' *' : ''; ?></label><br>
								<input
									id="<?php echo esc_attr($form_id); ?>-phone_number"
									type="tel"
									name="phone_number"
									<?php echo $is_required('phone_number') ? 'required' : ''; ?>
									value="<?php echo esc_attr($values['phone_number']); ?>"
									autocomplete="tel"
									inputmode="tel"
									pattern="[0-9()\-\s\+\.]{10,20}"
								>
								<?php if ($is_visible('phone_extension')) : ?>
									<label class="tripleseat-phone-extension-toggle" for="<?php echo esc_attr($form_id); ?>-add_extension">
										<input
											id="<?php echo esc_attr($form_id); ?>-add_extension"
											type="checkbox"
											<?php checked($has_phone_extension); ?>
										>
										Add an extension?
									</label>
								<?php endif; ?>
							</p>
						</div>
					<?php else : ?>
						<?php if ($is_visible('email_address')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-email_address">Email address<?php echo $is_required('email_address') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-email_address" type="email" name="email_address" <?php echo $is_required('email_address') ? 'required' : ''; ?> value="<?php echo esc_attr($values['email_address']); ?>" autocomplete="email" inputmode="email">
							</p>
						<?php endif; ?>
						<?php if ($is_visible('phone_number')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-phone_number">Phone number<?php echo $is_required('phone_number') ? ' *' : ''; ?></label><br>
								<input
									id="<?php echo esc_attr($form_id); ?>-phone_number"
									type="tel"
									name="phone_number"
									<?php echo $is_required('phone_number') ? 'required' : ''; ?>
									value="<?php echo esc_attr($values['phone_number']); ?>"
									autocomplete="tel"
									inputmode="tel"
									pattern="[0-9()\-\s\+\.]{10,20}"
								>
								<?php if ($is_visible('phone_extension')) : ?>
									<label class="tripleseat-phone-extension-toggle" for="<?php echo esc_attr($form_id); ?>-add_extension">
										<input
											id="<?php echo esc_attr($form_id); ?>-add_extension"
											type="checkbox"
											<?php checked($has_phone_extension); ?>
										>
										Add an extension?
									</label>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					<?php endif; ?>

				<?php if ($is_visible('phone_number') && $is_visible('phone_extension')) : ?>
					<p id="<?php echo esc_attr($form_id); ?>-phone_extension_wrap" class="tripleseat-phone-extension-wrap">
						<label for="<?php echo esc_attr($form_id); ?>-phone_extension">Extension<?php echo $is_required('phone_extension') ? ' *' : ''; ?></label><br>
						<input
							id="<?php echo esc_attr($form_id); ?>-phone_extension"
							type="text"
							class="tripleseat-phone-extension-input"
							inputmode="numeric"
							pattern="[0-9]{1,10}"
							name="phone_extension"
							<?php echo $is_required('phone_extension') ? 'required' : ''; ?>
							value="<?php echo esc_attr($values['phone_extension']); ?>"
						>
					</p>
				<?php endif; ?>

					<?php if ($show_contact_company_row) : ?>
						<div class="tripleseat-inline-row">
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-contact_preference">Contact preference<?php echo $is_required('contact_preference') ? ' *' : ''; ?></label><br>
								<select id="<?php echo esc_attr($form_id); ?>-contact_preference" name="contact_preference" <?php echo $is_required('contact_preference') ? 'required' : ''; ?>>
									<option value="">Select one</option>
									<option value="Email" <?php selected($values['contact_preference'], 'Email'); ?>>Email</option>
									<option value="Phone" <?php selected($values['contact_preference'], 'Phone'); ?>>Phone</option>
								</select>
							</p>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-company">Company<?php echo $is_required('company') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-company" type="text" name="company" <?php echo $is_required('company') ? 'required' : ''; ?> value="<?php echo esc_attr($values['company']); ?>">
							</p>
						</div>
					<?php else : ?>
						<?php if ($is_visible('contact_preference')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-contact_preference">Contact preference<?php echo $is_required('contact_preference') ? ' *' : ''; ?></label><br>
								<select id="<?php echo esc_attr($form_id); ?>-contact_preference" name="contact_preference" <?php echo $is_required('contact_preference') ? 'required' : ''; ?>>
									<option value="">Select one</option>
									<option value="Email" <?php selected($values['contact_preference'], 'Email'); ?>>Email</option>
									<option value="Phone" <?php selected($values['contact_preference'], 'Phone'); ?>>Phone</option>
								</select>
							</p>
						<?php endif; ?>
						<?php if ($is_visible('company')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-company">Company<?php echo $is_required('company') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-company" type="text" name="company" <?php echo $is_required('company') ? 'required' : ''; ?> value="<?php echo esc_attr($values['company']); ?>">
							</p>
						<?php endif; ?>
					<?php endif; ?>

				<?php if ($is_visible('event_description')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-event_description">Nature of this event<?php echo $is_required('event_description') ? ' *' : ''; ?></label><br>
						<input id="<?php echo esc_attr($form_id); ?>-event_description" type="text" name="event_description" <?php echo $is_required('event_description') ? 'required' : ''; ?> value="<?php echo esc_attr($values['event_description']); ?>">
					</p>
				<?php endif; ?>

					<?php if ($show_event_style_date_row) : ?>
						<div class="tripleseat-inline-row">
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-event_style">Event style<?php echo $is_required('event_style') ? ' *' : ''; ?></label><br>
								<select id="<?php echo esc_attr($form_id); ?>-event_style" name="event_style" <?php echo $is_required('event_style') ? 'required' : ''; ?>>
									<option value="">Select one</option>
									<?php foreach ($event_style_options as $event_style_value => $event_style_label) : ?>
										<option value="<?php echo esc_attr($event_style_value); ?>" <?php selected($values['event_style'], $event_style_value); ?>>
											<?php echo esc_html($event_style_label); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</p>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-event_date">Event date<?php echo $is_required('event_date') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-event_date" type="date" name="event_date" <?php echo $is_required('event_date') ? 'required' : ''; ?> value="<?php echo esc_attr($values['event_date']); ?>">
							</p>
						</div>
					<?php else : ?>
						<?php if ($is_visible('event_style')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-event_style">Event style<?php echo $is_required('event_style') ? ' *' : ''; ?></label><br>
								<select id="<?php echo esc_attr($form_id); ?>-event_style" name="event_style" <?php echo $is_required('event_style') ? 'required' : ''; ?>>
									<option value="">Select one</option>
									<?php foreach ($event_style_options as $event_style_value => $event_style_label) : ?>
										<option value="<?php echo esc_attr($event_style_value); ?>" <?php selected($values['event_style'], $event_style_value); ?>>
											<?php echo esc_html($event_style_label); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</p>
						<?php endif; ?>
						<?php if ($is_visible('event_date')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-event_date">Event date<?php echo $is_required('event_date') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-event_date" type="date" name="event_date" <?php echo $is_required('event_date') ? 'required' : ''; ?> value="<?php echo esc_attr($values['event_date']); ?>">
							</p>
						<?php endif; ?>
					<?php endif; ?>

				<?php if ($show_time_row) : ?>
					<div class="tripleseat-inline-row">
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-start_time">Start time<?php echo $is_required('start_time') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-start_time" type="time" name="start_time" <?php echo $is_required('start_time') ? 'required' : ''; ?> value="<?php echo esc_attr($values['start_time']); ?>">
						</p>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-end_time">End time<?php echo $is_required('end_time') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-end_time" type="time" name="end_time" <?php echo $is_required('end_time') ? 'required' : ''; ?> value="<?php echo esc_attr($values['end_time']); ?>">
						</p>
					</div>
				<?php else : ?>
					<?php if ($is_visible('start_time')) : ?>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-start_time">Start time<?php echo $is_required('start_time') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-start_time" type="time" name="start_time" <?php echo $is_required('start_time') ? 'required' : ''; ?> value="<?php echo esc_attr($values['start_time']); ?>">
						</p>
					<?php endif; ?>
					<?php if ($is_visible('end_time')) : ?>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-end_time">End time<?php echo $is_required('end_time') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-end_time" type="time" name="end_time" <?php echo $is_required('end_time') ? 'required' : ''; ?> value="<?php echo esc_attr($values['end_time']); ?>">
						</p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ($is_visible('guest_count')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-guest_count">Number of people<?php echo $is_required('guest_count') ? ' *' : ''; ?></label><br>
						<input id="<?php echo esc_attr($form_id); ?>-guest_count" type="number" min="1" name="guest_count" <?php echo $is_required('guest_count') ? 'required' : ''; ?> value="<?php echo esc_attr($values['guest_count']); ?>">
					</p>
				<?php endif; ?>

				<?php if ($is_visible('additional_information')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-additional_information">Any additional information<?php echo $is_required('additional_information') ? ' *' : ''; ?></label><br>
						<textarea id="<?php echo esc_attr($form_id); ?>-additional_information" name="additional_information" rows="5" <?php echo $is_required('additional_information') ? 'required' : ''; ?>><?php echo esc_textarea($values['additional_information']); ?></textarea>
					</p>
				<?php endif; ?>

					<?php if ($show_address_lines_row) : ?>
						<div class="tripleseat-inline-row">
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-address1">Offsite address line 1<?php echo $is_required('address1') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-address1" type="text" name="address1" <?php echo $is_required('address1') ? 'required' : ''; ?> value="<?php echo esc_attr($values['address1']); ?>">
							</p>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-address2">Offsite address line 2<?php echo $is_required('address2') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-address2" type="text" name="address2" <?php echo $is_required('address2') ? 'required' : ''; ?> value="<?php echo esc_attr($values['address2']); ?>">
							</p>
						</div>
					<?php else : ?>
						<?php if ($is_visible('address1')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-address1">Offsite address line 1<?php echo $is_required('address1') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-address1" type="text" name="address1" <?php echo $is_required('address1') ? 'required' : ''; ?> value="<?php echo esc_attr($values['address1']); ?>">
							</p>
						<?php endif; ?>
						<?php if ($is_visible('address2')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-address2">Offsite address line 2<?php echo $is_required('address2') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-address2" type="text" name="address2" <?php echo $is_required('address2') ? 'required' : ''; ?> value="<?php echo esc_attr($values['address2']); ?>">
							</p>
						<?php endif; ?>
					<?php endif; ?>

				<?php if ($show_city_state_row) : ?>
					<div class="tripleseat-inline-row">
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-city">Offsite city<?php echo $is_required('city') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-city" type="text" name="city" <?php echo $is_required('city') ? 'required' : ''; ?> value="<?php echo esc_attr($values['city']); ?>">
						</p>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-state">Offsite state<?php echo $is_required('state') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-state" type="text" name="state" <?php echo $is_required('state') ? 'required' : ''; ?> value="<?php echo esc_attr($values['state']); ?>">
						</p>
					</div>
				<?php else : ?>
					<?php if ($is_visible('city')) : ?>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-city">Offsite city<?php echo $is_required('city') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-city" type="text" name="city" <?php echo $is_required('city') ? 'required' : ''; ?> value="<?php echo esc_attr($values['city']); ?>">
						</p>
					<?php endif; ?>
					<?php if ($is_visible('state')) : ?>
						<p>
							<label for="<?php echo esc_attr($form_id); ?>-state">Offsite state<?php echo $is_required('state') ? ' *' : ''; ?></label><br>
							<input id="<?php echo esc_attr($form_id); ?>-state" type="text" name="state" <?php echo $is_required('state') ? 'required' : ''; ?> value="<?php echo esc_attr($values['state']); ?>">
						</p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ($is_visible('zip_code')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-zip_code">Offsite zip code<?php echo $is_required('zip_code') ? ' *' : ''; ?></label><br>
						<input id="<?php echo esc_attr($form_id); ?>-zip_code" type="text" name="zip_code" <?php echo $is_required('zip_code') ? 'required' : ''; ?> value="<?php echo esc_attr($values['zip_code']); ?>">
					</p>
				<?php endif; ?>

				<?php if ($is_visible('referral_source_id')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-referral_source_id">How did you hear about us?<?php echo $is_required('referral_source_id') ? ' *' : ''; ?></label><br>
						<select id="<?php echo esc_attr($form_id); ?>-referral_source_id" name="referral_source_id" <?php echo $is_required('referral_source_id') ? 'required' : ''; ?>>
							<option value="">Select one</option>
							<?php foreach ($atts['referral_options'] as $referral_option) : ?>
								<option
									value="<?php echo esc_attr($referral_option['id']); ?>"
									data-allow-other="<?php echo $referral_option['allow_other'] ? '1' : '0'; ?>"
									<?php selected($selected_referral_source_id, $referral_option['id']); ?>
								>
									<?php echo esc_html($referral_option['label']); ?>
								</option>
							<?php endforeach; ?>
						</select>
							<?php if (empty($atts['referral_options'])) : ?>
								<br><small>Configure options in Tripleseat Forms &gt; API connection.</small>
							<?php endif; ?>
					</p>
				<?php endif; ?>

				<?php if ($show_referral_other) : ?>
					<p id="<?php echo esc_attr($form_id); ?>-referral_source_other-wrap">
						<label for="<?php echo esc_attr($form_id); ?>-referral_source_other">If other, please specify<?php echo $is_required('referral_source_other') ? ' *' : ''; ?></label><br>
						<input id="<?php echo esc_attr($form_id); ?>-referral_source_other" type="text" name="referral_source_other" <?php echo $is_required('referral_source_other') ? 'required' : ''; ?> value="<?php echo esc_attr($values['referral_source_other']); ?>">
					</p>
				<?php endif; ?>

				<?php if ($is_visible('email_opt_in')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-email_opt_in">
							<input id="<?php echo esc_attr($form_id); ?>-email_opt_in" type="checkbox" name="email_opt_in" value="1" <?php checked($email_opt_in_checked); ?> <?php echo $is_required('email_opt_in') ? 'required' : ''; ?>>
							Email opt-in consent<?php echo $is_required('email_opt_in') ? ' *' : ''; ?>
						</label>
					</p>
				<?php endif; ?>

				<?php if ($is_visible('gdpr_consent_granted')) : ?>
					<p>
						<label for="<?php echo esc_attr($form_id); ?>-gdpr_consent_granted">
							<input id="<?php echo esc_attr($form_id); ?>-gdpr_consent_granted" type="checkbox" name="gdpr_consent_granted" value="1" <?php checked($gdpr_consent_checked); ?> <?php echo $is_required('gdpr_consent_granted') ? 'required' : ''; ?>>
							GDPR consent granted<?php echo $is_required('gdpr_consent_granted') ? ' *' : ''; ?>
						</label>
					</p>
				<?php endif; ?>

					<?php if ($show_tracking_row) : ?>
						<div class="tripleseat-inline-row">
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-campaign_content">Campaign content<?php echo $is_required('campaign_content') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-campaign_content" type="text" name="campaign_content" <?php echo $is_required('campaign_content') ? 'required' : ''; ?> value="<?php echo esc_attr($values['campaign_content']); ?>">
							</p>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-gclid">Google Click ID (gclid)<?php echo $is_required('gclid') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-gclid" type="text" name="gclid" <?php echo $is_required('gclid') ? 'required' : ''; ?> value="<?php echo esc_attr($values['gclid']); ?>">
							</p>
						</div>
					<?php else : ?>
						<?php if ($is_visible('campaign_content')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-campaign_content">Campaign content<?php echo $is_required('campaign_content') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-campaign_content" type="text" name="campaign_content" <?php echo $is_required('campaign_content') ? 'required' : ''; ?> value="<?php echo esc_attr($values['campaign_content']); ?>">
							</p>
						<?php endif; ?>
						<?php if ($is_visible('gclid')) : ?>
							<p>
								<label for="<?php echo esc_attr($form_id); ?>-gclid">Google Click ID (gclid)<?php echo $is_required('gclid') ? ' *' : ''; ?></label><br>
								<input id="<?php echo esc_attr($form_id); ?>-gclid" type="text" name="gclid" <?php echo $is_required('gclid') ? 'required' : ''; ?> value="<?php echo esc_attr($values['gclid']); ?>">
							</p>
						<?php endif; ?>
					<?php endif; ?>

				<input type="hidden" name="campaign_source" value="<?php echo esc_attr($values['campaign_source']); ?>">
				<input type="hidden" name="campaign_medium" value="<?php echo esc_attr($values['campaign_medium']); ?>">
				<input type="hidden" name="campaign_name" value="<?php echo esc_attr($values['campaign_name']); ?>">
				<input type="hidden" name="campaign_term" value="<?php echo esc_attr($values['campaign_term']); ?>">
				<?php if (!$is_visible('campaign_content')) : ?>
					<input type="hidden" name="campaign_content" value="<?php echo esc_attr($values['campaign_content']); ?>">
				<?php endif; ?>
				<?php if (!$is_visible('gclid')) : ?>
					<input type="hidden" name="gclid" value="<?php echo esc_attr($values['gclid']); ?>">
				<?php endif; ?>

				<?php wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME); ?>
				<input type="hidden" name="<?php echo esc_attr(self::ACTION_FIELD); ?>" value="<?php echo esc_attr(self::ACTION_VALUE); ?>">
				<input type="hidden" name="tripleseat_form_id" value="<?php echo esc_attr($form_id); ?>">

				<p>
					<button type="submit"><?php echo esc_html($atts['submit_label']); ?></button>
				</p>
			</form>
			<script>
			(function () {
				var formElement = document.getElementById('<?php echo esc_js($form_id); ?>-tripleseat-form');
				var referralSelect = document.getElementById('<?php echo esc_js($form_id); ?>-referral_source_id');
				var referralOtherWrap = document.getElementById('<?php echo esc_js($form_id); ?>-referral_source_other-wrap');
				var referralOtherInput = document.getElementById('<?php echo esc_js($form_id); ?>-referral_source_other');
				var phoneInput = document.getElementById('<?php echo esc_js($form_id); ?>-phone_number');
				var extensionToggle = document.getElementById('<?php echo esc_js($form_id); ?>-add_extension');
				var extensionWrap = document.getElementById('<?php echo esc_js($form_id); ?>-phone_extension_wrap');
				var extensionInput = document.getElementById('<?php echo esc_js($form_id); ?>-phone_extension');
				var emailInput = document.getElementById('<?php echo esc_js($form_id); ?>-email_address');
				var referralOtherRequired = <?php echo $is_required('referral_source_other') ? 'true' : 'false'; ?>;
				var iconFieldMap = <?php echo wp_json_encode($field_icon_map); ?> || {};
				var enabledIconFields = <?php echo wp_json_encode($enabled_icon_fields); ?> || [];

				var setReferralVisibility = function () {
					if (!referralSelect || !referralOtherWrap) {
						return;
					}
					var selectedOption = referralSelect.options[referralSelect.selectedIndex];
					var allowOther = false;
					if (selectedOption) {
						allowOther = selectedOption.getAttribute('data-allow-other') === '1';
					}
					referralOtherWrap.style.display = allowOther ? '' : 'none';
					if (referralOtherInput) {
						referralOtherInput.required = allowOther ? referralOtherRequired : false;
						if (!allowOther) {
							referralOtherInput.value = '';
						}
					}
				};

				var setExtensionVisibility = function () {
					if (!extensionToggle || !extensionWrap || !extensionInput) {
						return;
					}
					var showExtension = extensionToggle.checked;
					extensionWrap.style.display = showExtension ? '' : 'none';
					if (!showExtension) {
						extensionInput.value = '';
						extensionInput.setCustomValidity('');
					}
				};

				var phoneDigits = function (value) {
					return String(value || '').replace(/\D+/g, '');
				};

				var formatPhone = function (value) {
					var digits = phoneDigits(value);
					if (digits.length === 10) {
						return '(' + digits.slice(0, 3) + ') ' + digits.slice(3, 6) + '-' + digits.slice(6);
					}
					if (digits.length === 11) {
						if (digits.charAt(0) === '1') {
							return '+1 (' + digits.slice(1, 4) + ') ' + digits.slice(4, 7) + '-' + digits.slice(7);
						}
					}
					return value;
				};

				var validatePhone = function () {
					if (!phoneInput) {
						return;
					}
					var rawPhone = phoneInput.value || '';
					var digits = phoneDigits(rawPhone);
					if (rawPhone.trim() === '') {
						if (!phoneInput.required) {
							phoneInput.setCustomValidity('');
							return;
						}
						phoneInput.setCustomValidity('Phone number is required.');
						return;
					}
					if (digits.length < 10) {
						phoneInput.setCustomValidity('Please enter at least 10 digits.');
						return;
					}
					phoneInput.setCustomValidity('');
				};

				var validateEmail = function () {
					if (!emailInput) {
						return;
					}
					var emailValue = String(emailInput.value || '').trim();
					if (emailValue === '') {
						if (!emailInput.required) {
							emailInput.setCustomValidity('');
							return;
						}
						emailInput.setCustomValidity('Email address is required.');
						return;
					}
					var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
					if (!emailPattern.test(emailValue)) {
						emailInput.setCustomValidity('Please enter a valid email address.');
						return;
					}
					emailInput.setCustomValidity('');
				};

				var applyFieldIcons = function () {
					if (!formElement || !enabledIconFields.length) {
						return;
					}

					var enabledLookup = {};
					for (var enabledIndex = 0; enabledIndex < enabledIconFields.length; enabledIndex++) {
						enabledLookup[String(enabledIconFields[enabledIndex])] = true;
					}

					var controls = formElement.querySelectorAll('input[name], select[name], textarea[name]');
					for (var controlIndex = 0; controlIndex < controls.length; controlIndex++) {
						var control = controls[controlIndex];
						var tagName = String(control.tagName || '').toLowerCase();
						var inputType = String(control.getAttribute('type') || '').toLowerCase();
						if (tagName === 'input') {
							if (inputType === 'hidden' || inputType === 'checkbox' || inputType === 'radio' || inputType === 'submit' || inputType === 'button') {
								continue;
							}
						}

						var fieldKey = String(control.getAttribute('name') || '');
						if (!enabledLookup[fieldKey]) {
							continue;
						}

						var iconClass = String(iconFieldMap[fieldKey] || '');
						if (!iconClass) {
							continue;
						}

						var parent = control.parentNode;
						if (!parent) {
							continue;
						}
						if (parent.classList) {
							if (parent.classList.contains('tripleseat-input-with-icon')) {
								continue;
							}
						}

						var wrapper = document.createElement('span');
						wrapper.className = 'tripleseat-input-with-icon';
						if (fieldKey === 'phone_extension') {
							wrapper.classList.add('is-compact');
						}
						if (tagName === 'textarea') {
							wrapper.classList.add('is-textarea');
						}

						var iconShell = document.createElement('span');
						iconShell.className = 'tripleseat-input-icon';
						var iconNode = document.createElement('i');
						iconNode.className = 'fa-duotone ' + iconClass;
						iconNode.setAttribute('aria-hidden', 'true');
						iconShell.appendChild(iconNode);

						parent.insertBefore(wrapper, control);
						wrapper.appendChild(iconShell);
						wrapper.appendChild(control);
						control.classList.add('tripleseat-has-icon');
					}
				};

				if (referralSelect) {
					referralSelect.addEventListener('change', setReferralVisibility);
				}

				if (extensionToggle) {
					extensionToggle.addEventListener('change', setExtensionVisibility);
				}

				if (phoneInput) {
					phoneInput.addEventListener('input', validatePhone);
					phoneInput.addEventListener('blur', function () {
						phoneInput.value = formatPhone(phoneInput.value || '');
						validatePhone();
					});
					validatePhone();
				}

				if (emailInput) {
					emailInput.addEventListener('input', validateEmail);
					emailInput.addEventListener('blur', validateEmail);
					validateEmail();
				}

				setReferralVisibility();
				setExtensionVisibility();
				applyFieldIcons();
			})();
			</script>
			<?php

			return (string) ob_get_clean();
		}
	}
}

new Tripleseat_Native_Lead_Form();
