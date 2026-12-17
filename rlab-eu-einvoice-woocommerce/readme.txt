=== rlab.works EU E-Invoice for WooCommerce ===
Contributors: rlabworks
Tags: woocommerce, einvoice, xrechnung, zugferd, peppol
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate EN 16931 compliant XRechnung 3.0 UBL and Peppol BIS 3.0 XML invoices directly from WooCommerce orders. Built by rlab.works.

== Description ==
Prepare your European WooCommerce store for Germany's B2B E-Rechnung mandate (2025-2027), France's Factur-X rollout (2026-2027), and Peppol BIS 3.0 billing.

**Free Core Features (100% Local PHP):**
* Adds optional B2B EU VAT ID and German Leitweg-ID checkout fields.
* Generates valid EN 16931 UBL 2.1 XML (XRechnung 3.0 or Peppol BIS 3.0) directly inside WordPress with zero external API calls.
* One-click XML download button inside every WooCommerce order screen.

**Optional Pro API Extension (sente.in / mcp.sente.in):**
* Generate ZUGFeRD 2.5 & Factur-X 1.09 Hybrid PDF/A-3 invoices via your rlab.works Pro license key ($49/yr).

== External Services ==
The free XML generator runs 100% locally. Only if you explicitly enter a Pro API key and click "Hybrid PDF/A-3 (Pro)" does the plugin send the selected order's billing fields to `https://sente.in/v1/generate` (Privacy Policy: https://sente.in/privacy).

== Changelog ==
= 1.0.0 =
* Initial release by rlab.works.
