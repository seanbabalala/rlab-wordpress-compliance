<?php
/**
 * Plugin Name: rlab.works EU E-Invoice for WooCommerce
 * Plugin URI: https://sente.in/
 * Description: Generate EN 16931 compliant XRechnung 3.0 UBL and Peppol BIS 3.0 XML electronic invoices for WooCommerce orders, collect EU VAT ID and German Leitweg-ID at checkout, and optionally export Hybrid PDF/A-3 (ZUGFeRD/Factur-X) via rlab.works API.
 * Version: 1.0.0
 * Author: rlab.works
 * Author URI: https://rlab.works
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rlab-eu-einvoice-woocommerce
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rlab_EU_EInvoice_WC {
	const OPTION_KEY = 'rlab_einvoice_wc_settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'add_checkout_fields' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( __CLASS__, 'save_checkout_fields' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'render_admin_download_button' ) );
		add_action( 'admin_post_rlab_download_einvoice_xml', array( __CLASS__, 'handle_xml_download' ) );
		add_action( 'admin_post_rlab_download_einvoice_pdf', array( __CLASS__, 'handle_pro_pdf_download' ) );
	}

	public static function get_settings() {
		$defaults = array(
			'seller_name'    => get_bloginfo( 'name' ),
			'seller_vat'     => '',
			'seller_iban'    => '',
			'seller_bic'     => '',
			'seller_email'   => get_option( 'admin_email' ),
			'seller_street'  => '',
			'seller_city'    => '',
			'seller_zip'     => '',
			'seller_country' => 'DE',
			'format'         => 'xrechnung',
			'pro_api_key'    => '',
		);
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	public static function add_settings_page() {
		add_submenu_page(
			'woocommerce',
			'rlab.works EU E-Invoice',
			'EU E-Invoice (rlab.works)',
			'manage_woocommerce',
			'rlab-eu-einvoice',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'rlab_einvoice_group',
			self::OPTION_KEY,
			array( __CLASS__, 'sanitize_settings' )
		);
	}

	public static function sanitize_settings( $input ) {
		$out    = array();
		$fields = array( 'seller_name', 'seller_vat', 'seller_iban', 'seller_bic', 'seller_email', 'seller_street', 'seller_city', 'seller_zip', 'seller_country', 'format', 'pro_api_key' );
		foreach ( $fields as $f ) {
			$out[ $f ] = isset( $input[ $f ] ) ? sanitize_text_field( wp_unslash( $input[ $f ] ) ) : '';
		}
		return $out;
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s = self::get_settings();
		?>
		<div class="wrap">
			<h1>rlab.works EU E-Invoice for WooCommerce</h1>
			<p>Generates EN 16931 XRechnung 3.0 UBL and Peppol BIS 3.0 XML natively on your server. Built by <a href="https://rlab.works" target="_blank" rel="noopener">rlab.works</a> · <a href="https://sente.in/pricing" target="_blank" rel="noopener">Get Pro Key for ZUGFeRD/Factur-X Hybrid PDF/A-3 ($49/yr)</a>.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'rlab_einvoice_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th><label for="seller_name">Seller Legal Name</label></th><td><input id="seller_name" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_name]" value="<?php echo esc_attr( $s['seller_name'] ); ?>" /></td></tr>
					<tr><th><label for="seller_vat">Seller EU VAT ID</label></th><td><input id="seller_vat" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_vat]" value="<?php echo esc_attr( $s['seller_vat'] ); ?>" placeholder="DE123456789" /></td></tr>
					<tr><th><label for="seller_iban">Seller IBAN</label></th><td><input id="seller_iban" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_iban]" value="<?php echo esc_attr( $s['seller_iban'] ); ?>" placeholder="DE89370400440532013000" /></td></tr>
					<tr><th><label for="seller_bic">Seller BIC</label></th><td><input id="seller_bic" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_bic]" value="<?php echo esc_attr( $s['seller_bic'] ); ?>" placeholder="COBADEFFXXX" /></td></tr>
					<tr><th><label for="seller_email">Seller Electronic Address</label></th><td><input id="seller_email" class="regular-text" type="email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_email]" value="<?php echo esc_attr( $s['seller_email'] ); ?>" /></td></tr>
					<tr><th><label for="seller_street">Street / City / ZIP / Country</label></th><td>
						<input id="seller_street" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_street]" value="<?php echo esc_attr( $s['seller_street'] ); ?>" placeholder="Street" />
						<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_zip]" value="<?php echo esc_attr( $s['seller_zip'] ); ?>" placeholder="ZIP" style="width:90px;" />
						<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_city]" value="<?php echo esc_attr( $s['seller_city'] ); ?>" placeholder="City" />
						<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_country]" value="<?php echo esc_attr( $s['seller_country'] ); ?>" placeholder="DE" style="width:60px;" />
					</td></tr>
					<tr><th><label for="format">Default XML Profile</label></th><td>
						<select id="format" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[format]">
							<option value="xrechnung" <?php selected( $s['format'], 'xrechnung' ); ?>>XRechnung 3.0 (UBL 2.1)</option>
							<option value="peppol" <?php selected( $s['format'], 'peppol' ); ?>>Peppol BIS Billing 3.0 (UBL 2.1)</option>
						</select>
					</td></tr>
					<tr><th><label for="pro_api_key">rlab.works Pro API Key (Optional)</label></th><td><input id="pro_api_key" type="password" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[pro_api_key]" value="<?php echo esc_attr( $s['pro_api_key'] ); ?>" placeholder="snt_addons_... or snt_suite_..." /><p class="description">Unlocks ZUGFeRD 2.5 / Factur-X 1.09 Hybrid PDF/A-3 export via https://sente.in/v1/generate.</p></td></tr>
				</table>
				<?php submit_button( 'Save E-Invoice Settings' ); ?>
			</form>
		</div>
		<?php
	}

	public static function add_checkout_fields( $fields ) {
		$fields['billing']['billing_rlab_vat_id'] = array(
			'type'        => 'text',
			'label'       => __( 'EU VAT ID (Optional, B2B)', 'rlab-eu-einvoice-woocommerce' ),
			'placeholder' => 'DE123456789',
			'required'    => false,
			'priority'    => 115,
		);
		$fields['billing']['billing_rlab_leitweg_id'] = array(
			'type'        => 'text',
			'label'       => __( 'Buyer Reference / German Leitweg-ID (Optional)', 'rlab-eu-einvoice-woocommerce' ),
			'placeholder' => '991-12345-67',
			'required'    => false,
			'priority'    => 116,
		);
		return $fields;
	}

	public static function save_checkout_fields( $order_id ) {
		if ( isset( $_POST['billing_rlab_vat_id'] ) ) {
			update_post_meta( $order_id, '_rlab_vat_id', sanitize_text_field( wp_unslash( $_POST['billing_rlab_vat_id'] ) ) );
		}
		if ( isset( $_POST['billing_rlab_leitweg_id'] ) ) {
			update_post_meta( $order_id, '_rlab_leitweg_id', sanitize_text_field( wp_unslash( $_POST['billing_rlab_leitweg_id'] ) ) );
		}
	}

	public static function render_admin_download_button( $order ) {
		$order_id = $order->get_id();
		$xml_url  = wp_nonce_url( admin_url( 'admin-post.php?action=rlab_download_einvoice_xml&order_id=' . $order_id ), 'rlab_einvoice_' . $order_id );
		$pdf_url  = wp_nonce_url( admin_url( 'admin-post.php?action=rlab_download_einvoice_pdf&order_id=' . $order_id ), 'rlab_einvoice_' . $order_id );
		echo '<p style="margin-top:12px;"><strong>rlab.works EU E-Invoice:</strong><br/>';
		echo '<a class="button" href="' . esc_url( $xml_url ) . '">Download EN 16931 XML</a> ';
		echo '<a class="button button-primary" href="' . esc_url( $pdf_url ) . '">Hybrid PDF/A-3 (Pro)</a></p>';
	}

	private static function xml_esc( $str ) {
		return htmlspecialchars( (string) $str, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	public static function build_ubl_xml( $order ) {
		$s           = self::get_settings();
		$inv_num     = 'INV-' . $order->get_order_number();
		$issue_date  = $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$currency    = $order->get_currency();
		$buyer_ref   = get_post_meta( $order->get_id(), '_rlab_leitweg_id', true );
		$buyer_vat   = get_post_meta( $order->get_id(), '_rlab_vat_id', true );
		$cust_id     = 'peppol' === $s['format']
			? 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0'
			: 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';

		$total_gross = (float) $order->get_total();
		$total_tax   = (float) $order->get_total_tax();
		$total_net   = max( 0.0, $total_gross - $total_tax );
		$tax_rate    = $total_net > 0 ? round( ( $total_tax / $total_net ) * 100, 2 ) : 0.0;
		$tax_cat     = $tax_rate > 0 ? 'S' : 'Z';

		$lines_xml = '';
		$line_idx  = 1;
		foreach ( $order->get_items() as $item ) {
			$qty        = max( 1, (float) $item->get_quantity() );
			$line_net   = (float) $item->get_total();
			$unit_price = $line_net / $qty;
			$lines_xml .= '  <cac:InvoiceLine>' . "\n"
				. '    <cbc:ID>' . $line_idx . '</cbc:ID>' . "\n"
				. '    <cbc:InvoicedQuantity unitCode="H87">' . number_format( $qty, 2, '.', '' ) . '</cbc:InvoicedQuantity>' . "\n"
				. '    <cbc:LineExtensionAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $line_net, 2, '.', '' ) . '</cbc:LineExtensionAmount>' . "\n"
				. '    <cac:Item><cbc:Name>' . self::xml_esc( $item->get_name() ) . '</cbc:Name><cac:ClassifiedTaxCategory><cbc:ID>' . $tax_cat . '</cbc:ID><cbc:Percent>' . number_format( $tax_rate, 2, '.', '' ) . '</cbc:Percent><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:ClassifiedTaxCategory></cac:Item>' . "\n"
				. '    <cac:Price><cbc:PriceAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $unit_price, 2, '.', '' ) . '</cbc:PriceAmount></cac:Price>' . "\n"
				. '  </cac:InvoiceLine>' . "\n";
			$line_idx++;
		}

		$buyer_name = trim( $order->get_billing_company() ? $order->get_billing_company() : $order->get_formatted_billing_full_name() );
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">' . "\n"
			. '  <cbc:CustomizationID>' . self::xml_esc( $cust_id ) . '</cbc:CustomizationID>' . "\n"
			. '  <cbc:ProfileID>urn:fdc:peppol.eu:2017:poacc:billing:01:1.0</cbc:ProfileID>' . "\n"
			. '  <cbc:ID>' . self::xml_esc( $inv_num ) . '</cbc:ID>' . "\n"
			. '  <cbc:IssueDate>' . self::xml_esc( $issue_date ) . '</cbc:IssueDate>' . "\n"
			. '  <cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>' . "\n"
			. '  <cbc:DocumentCurrencyCode>' . self::xml_esc( $currency ) . '</cbc:DocumentCurrencyCode>' . "\n"
			. '  <cbc:BuyerReference>' . self::xml_esc( $buyer_ref ? $buyer_ref : 'ORDER-' . $order->get_order_number() ) . '</cbc:BuyerReference>' . "\n"
			. '  <cac:AccountingSupplierParty><cac:Party>'
			. '<cbc:EndpointID schemeID="EM">' . self::xml_esc( $s['seller_email'] ) . '</cbc:EndpointID>'
			. '<cac:PostalAddress><cbc:StreetName>' . self::xml_esc( $s['seller_street'] ) . '</cbc:StreetName><cbc:CityName>' . self::xml_esc( $s['seller_city'] ) . '</cbc:CityName><cbc:PostalZone>' . self::xml_esc( $s['seller_zip'] ) . '</cbc:PostalZone><cac:Country><cbc:IdentificationCode>' . self::xml_esc( strtoupper( $s['seller_country'] ) ) . '</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
			. ( $s['seller_vat'] ? '<cac:PartyTaxScheme><cbc:CompanyID>' . self::xml_esc( $s['seller_vat'] ) . '</cbc:CompanyID><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>' : '' )
			. '<cac:PartyLegalEntity><cbc:RegistrationName>' . self::xml_esc( $s['seller_name'] ) . '</cbc:RegistrationName></cac:PartyLegalEntity>'
			. '</cac:Party></cac:AccountingSupplierParty>' . "\n"
			. '  <cac:AccountingCustomerParty><cac:Party>'
			. '<cbc:EndpointID schemeID="EM">' . self::xml_esc( $order->get_billing_email() ) . '</cbc:EndpointID>'
			. '<cac:PostalAddress><cbc:StreetName>' . self::xml_esc( $order->get_billing_address_1() ) . '</cbc:StreetName><cbc:CityName>' . self::xml_esc( $order->get_billing_city() ) . '</cbc:CityName><cbc:PostalZone>' . self::xml_esc( $order->get_billing_postcode() ) . '</cbc:PostalZone><cac:Country><cbc:IdentificationCode>' . self::xml_esc( strtoupper( $order->get_billing_country() ) ) . '</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
			. ( $buyer_vat ? '<cac:PartyTaxScheme><cbc:CompanyID>' . self::xml_esc( $buyer_vat ) . '</cbc:CompanyID><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>' : '' )
			. '<cac:PartyLegalEntity><cbc:RegistrationName>' . self::xml_esc( $buyer_name ) . '</cbc:RegistrationName></cac:PartyLegalEntity>'
			. '</cac:Party></cac:AccountingCustomerParty>' . "\n"
			. ( $s['seller_iban'] ? '  <cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode><cac:PayeeFinancialAccount><cbc:ID>' . self::xml_esc( $s['seller_iban'] ) . '</cbc:ID></cac:PayeeFinancialAccount></cac:PaymentMeans>' . "\n" : '' )
			. '  <cac:TaxTotal><cbc:TaxAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_tax, 2, '.', '' ) . '</cbc:TaxAmount><cac:TaxSubtotal><cbc:TaxableAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_net, 2, '.', '' ) . '</cbc:TaxableAmount><cbc:TaxAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_tax, 2, '.', '' ) . '</cbc:TaxAmount><cac:TaxCategory><cbc:ID>' . $tax_cat . '</cbc:ID><cbc:Percent>' . number_format( $tax_rate, 2, '.', '' ) . '</cbc:Percent><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>' . "\n"
			. '  <cac:LegalMonetaryTotal><cbc:LineExtensionAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_net, 2, '.', '' ) . '</cbc:LineExtensionAmount><cbc:TaxExclusiveAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_net, 2, '.', '' ) . '</cbc:TaxExclusiveAmount><cbc:TaxInclusiveAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_gross, 2, '.', '' ) . '</cbc:TaxInclusiveAmount><cbc:PayableAmount currencyID="' . self::xml_esc( $currency ) . '">' . number_format( $total_gross, 2, '.', '' ) . '</cbc:PayableAmount></cac:LegalMonetaryTotal>' . "\n"
			. $lines_xml
			. '</Invoice>';
	}

	public static function handle_xml_download() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'rlab_einvoice_' . $order_id );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Unauthorized' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( 'Order not found' );
		}
		$xml = self::build_ubl_xml( $order );
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rlab-einvoice-' . $order_id . '.xml"' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	public static function handle_pro_pdf_download() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'rlab_einvoice_' . $order_id );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Unauthorized' );
		}
		$s = self::get_settings();
		if ( empty( $s['pro_api_key'] ) ) {
			wp_die( 'Enter an rlab.works Pro API key in WooCommerce -> EU E-Invoice (rlab.works) to generate Hybrid PDF/A-3 (ZUGFeRD / Factur-X). Get a key at https://mcp.sente.in/#pricing' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( 'Order not found' );
		}
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			$qty     = max( 1, (float) $item->get_quantity() );
			$lines[] = array(
				'name'      => $item->get_name(),
				'quantity'  => $qty,
				'unitCode'  => 'H87',
				'unitPrice' => round( (float) $item->get_total() / $qty, 2 ),
				'taxRate'   => 19,
			);
		}
		$payload = array(
			'includeHybridPdf' => true,
			'invoiceData'      => array(
				'format'         => 'zugferd',
				'invoiceNumber'  => 'INV-' . $order->get_order_number(),
				'issueDate'      => gmdate( 'Y-m-d' ),
				'currencyCode'   => $order->get_currency(),
				'buyerReference' => get_post_meta( $order_id, '_rlab_leitweg_id', true ) ?: 'ORDER-' . $order->get_order_number(),
				'seller'         => array(
					'name'              => $s['seller_name'],
					'vatId'             => $s['seller_vat'],
					'electronicAddress' => $s['seller_email'],
					'address'           => array( 'street' => $s['seller_street'], 'city' => $s['seller_city'], 'postalCode' => $s['seller_zip'], 'countryCode' => $s['seller_country'] ),
				),
				'buyer'          => array(
					'name'              => $order->get_billing_company() ?: $order->get_formatted_billing_full_name(),
					'vatId'             => get_post_meta( $order_id, '_rlab_vat_id', true ),
					'electronicAddress' => $order->get_billing_email(),
					'address'           => array( 'street' => $order->get_billing_address_1(), 'city' => $order->get_billing_city(), 'postalCode' => $order->get_billing_postcode(), 'countryCode' => $order->get_billing_country() ),
				),
				'paymentMeans'   => array( 'typeCode' => '58', 'iban' => $s['seller_iban'], 'bic' => $s['seller_bic'] ),
				'lines'          => $lines,
			),
		);
		$resp = wp_remote_post(
			'https://sente.in/v1/generate',
			array(
				'timeout' => 25,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $s['pro_api_key'],
				),
				'body'    => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			wp_die( esc_html( $resp->get_error_message() ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $data['pdfBase64'] ) ) {
			wp_die( esc_html( isset( $data['error'] ) ? $data['error'] : 'PDF/A-3 generation failed.' ) );
		}
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="rlab-zugferd-' . $order_id . '.pdf"' );
		echo base64_decode( $data['pdfBase64'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}

add_action( 'plugins_loaded', array( 'Rlab_EU_EInvoice_WC', 'init' ) );
