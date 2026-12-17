<?php
/**
 * Plugin Name: rlab.works EAA Accessibility Auditor & Statement
 * Plugin URI: https://mcp.sente.in/ecosystems#wordpress
 * Description: Run WCAG 2.2 / European Accessibility Act (EAA) page audits from WordPress Admin and publish a structured EU Accessibility Statement via [rlab_accessibility_statement]. Built by rlab.works.
 * Version: 1.0.0
 * Author: rlab.works
 * Author URI: https://rlab.works
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rlab-eaa-accessibility-auditor
 * Requires at least: 6.2
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rlab_EAA_Auditor {
	const OPTION_KEY = 'rlab_eaa_settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_shortcode( 'rlab_accessibility_statement', array( __CLASS__, 'render_statement_shortcode' ) );
	}

	public static function get_settings() {
		$defaults = array(
			'org_name'      => get_bloginfo( 'name' ),
			'contact_email' => get_option( 'admin_email' ),
			'country'       => 'Germany (BFSG / EAA)',
			'conformance'   => 'Partially conformant with WCAG 2.2 Level AA',
			'pro_api_key'   => '',
		);
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	public static function add_menu() {
		add_management_page(
			'rlab.works EAA Accessibility',
			'EAA Accessibility (rlab.works)',
			'manage_options',
			'rlab-eaa-auditor',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	public static function register_settings() {
		register_setting( 'rlab_eaa_group', self::OPTION_KEY, array( __CLASS__, 'sanitize' ) );
	}

	public static function sanitize( $input ) {
		$out = array();
		foreach ( array( 'org_name', 'contact_email', 'country', 'conformance', 'pro_api_key' ) as $k ) {
			$out[ $k ] = isset( $input[ $k ] ) ? sanitize_text_field( wp_unslash( $input[ $k ] ) ) : '';
		}
		return $out;
	}

	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::get_settings();
		$audit = null;
		if ( isset( $_POST['rlab_run_audit_url'] ) && check_admin_referer( 'rlab_eaa_scan' ) ) {
			$target = esc_url_raw( wp_unslash( $_POST['rlab_run_audit_url'] ) );
			$hdrs   = array( 'Content-Type' => 'application/json' );
			if ( ! empty( $s['pro_api_key'] ) ) {
				$hdrs['Authorization'] = 'Bearer ' . $s['pro_api_key'];
			}
			$resp = wp_remote_post(
				'https://mcp.sente.in/v1/tools/wcag_seo_audit',
				array(
					'timeout' => 20,
					'headers' => $hdrs,
					'body'    => wp_json_encode( array( 'url' => $target, 'mode' => 'wcag' ) ),
				)
			);
			if ( ! is_wp_error( $resp ) ) {
				$audit = json_decode( wp_remote_retrieve_body( $resp ), true );
			}
		}
		?>
		<div class="wrap">
			<h1>rlab.works EAA &amp; WCAG 2.2 Accessibility Auditor</h1>
			<p>Built by <a href="https://rlab.works" target="_blank" rel="noopener">rlab.works</a>. Unlike accessibility overlay widgets, this plugin audits real HTML markup and generates a transparent EU Directive 2019/882 Accessibility Statement using <code>[rlab_accessibility_statement]</code>.</p>

			<h2>1. Run Live WCAG 2.2 Page Audit</h2>
			<form method="post">
				<?php wp_nonce_field( 'rlab_eaa_scan' ); ?>
				<input type="url" name="rlab_run_audit_url" class="regular-text" value="<?php echo esc_attr( home_url( '/' ) ); ?>" />
				<?php submit_button( 'Audit Page Now', 'primary', 'submit', false ); ?>
			</form>
			<?php if ( is_array( $audit ) ) : ?>
				<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:16px 0;max-width:780px;">
					<strong>Score:</strong> <?php echo esc_html( isset( $audit['score'] ) ? $audit['score'] . '/100 (Grade ' . $audit['grade'] . ')' : 'Error' ); ?>
					<pre style="white-space:pre-wrap;overflow:auto;max-height:280px;"><?php echo esc_html( wp_json_encode( $audit, JSON_PRETTY_PRINT ) ); ?></pre>
				</div>
			<?php endif; ?>

			<h2>2. Accessibility Statement Settings</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'rlab_eaa_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th>Organization Name</th><td><input class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[org_name]" value="<?php echo esc_attr( $s['org_name'] ); ?>" /></td></tr>
					<tr><th>Feedback Email</th><td><input class="regular-text" type="email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[contact_email]" value="<?php echo esc_attr( $s['contact_email'] ); ?>" /></td></tr>
					<tr><th>Jurisdiction</th><td><input class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[country]" value="<?php echo esc_attr( $s['country'] ); ?>" /></td></tr>
					<tr><th>Conformance Status</th><td><input class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[conformance]" value="<?php echo esc_attr( $s['conformance'] ); ?>" /></td></tr>
					<tr><th>rlab.works Pro Key</th><td><input class="regular-text" type="password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[pro_api_key]" value="<?php echo esc_attr( $s['pro_api_key'] ); ?>" placeholder="Optional ($49/yr for 3,000 audits/mo)" /></td></tr>
				</table>
				<?php submit_button( 'Save Statement Settings' ); ?>
			</form>
		</div>
		<?php
	}

	public static function render_statement_shortcode() {
		$s = self::get_settings();
		return '<section class="rlab-eaa-statement" aria-label="Accessibility Statement">'
			. '<h2>Accessibility Statement</h2>'
			. '<p><strong>' . esc_html( $s['org_name'] ) . '</strong> is committed to ensuring digital accessibility in accordance with the European Accessibility Act (Directive (EU) 2019/882) and ' . esc_html( $s['country'] ) . '.</p>'
			. '<p><strong>Conformance status:</strong> ' . esc_html( $s['conformance'] ) . '.</p>'
			. '<p><strong>Feedback &amp; contact:</strong> If you encounter accessibility barriers, please contact <a href="mailto:' . esc_attr( $s['contact_email'] ) . '">' . esc_html( $s['contact_email'] ) . '</a>.</p>'
			. '<p style="font-size:12px;color:#6e6e76;">Last updated: ' . esc_html( gmdate( 'Y-m-d' ) ) . ' · Statement structured with rlab.works EAA Auditor.</p>'
			. '</section>';
	}
}

add_action( 'plugins_loaded', array( 'Rlab_EAA_Auditor', 'init' ) );
