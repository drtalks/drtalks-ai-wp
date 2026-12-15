<?php
/**
 * Plugin Name:       DrTalks AI: AI Chat Assistant for Your Website
 * Description:       AI chat assistant that answers visitor questions from your website content and recommends products from your connected store.
 * Version:           1.1.2
 * Requires at least: 6.4
 * Requires PHP:      7.0
 * Author:            DrTalks
 * Author URI:        https://drtalks.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       drtalks-ai
 *
 * @package DrTalks_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─── Constants ───────────────────────────────────────────────────────────────

define( 'DRTALKS_AI_VERSION', '1.1.2' );
define( 'DRTALKS_AI_OPTION',  'drtalks_ai_chat_settings' );
define( 'DRTALKS_AI_APP',     'https://drtalks.ai' );
define( 'DRTALKS_AI_CDN',    'https://cdn.drtalks.ai/v1_0_4/drtalks-doctors-widget.min.js' );
define( 'DRTALKS_AI_HANDLE', 'drtalks-ai-widget' );
define( 'DRTALKS_AI_PIXEL',        'https://drtalks.ai/dtai-pixel.js' );
define( 'DRTALKS_AI_PIXEL_HANDLE', 'drtalks-ai-pixel' );

if ( ! defined( 'DRTALKS_AI_INSTALLS_API' ) ) {
	define( 'DRTALKS_AI_INSTALLS_API', 'https://account.drtalks.com/wp-json/drtalks/v1/plugin-installs/ping' );
}
define( 'DRTALKS_AI_PING_OPTION', 'drtalks_ai_install_ping' );
define( 'DRTALKS_AI_PING_HOOK',   'drtalks_ai_daily_ping' );
define( 'DRTALKS_AI_SHARE_OPTION', 'drtalks_ai_share_versions' );

// ─── Install reporting ───────────────────────────────────────────────────────
//
// Only when the site owner has chosen Share on the plugin's first screen (or
// turned sharing on later in the settings) and a Widget ID and website domain
// are saved, tells DrTalks which version this site runs: right away, after a
// plugin, WordPress or PHP version change, once a day, and on deactivation.
// Sends the site address, the plugin, WordPress and PHP versions and the event.
// Nothing is sent while the choice is unanswered or set to Skip. Disclosed under
// External services in readme.txt.
// Developers can turn it off: add_filter( 'drtalks_ai_send_install_ping', '__return_false' );

register_activation_hook( __FILE__, 'drtalks_ai_activate' );
register_deactivation_hook( __FILE__, 'drtalks_ai_deactivate' );
add_action( 'admin_init', 'drtalks_ai_maybe_ping' );
add_action( DRTALKS_AI_PING_HOOK, 'drtalks_ai_maybe_ping' );

function drtalks_ai_ping_enabled() {
	if ( 'yes' !== get_option( DRTALKS_AI_SHARE_OPTION ) ) {
		return false;
	}
	$options = get_option( DRTALKS_AI_OPTION, [] );
	if ( empty( $options['widget_id'] ) || empty( $options['site_domain'] ) ) {
		return false;
	}
	return (bool) apply_filters( 'drtalks_ai_send_install_ping', true );
}

function drtalks_ai_maybe_ping() {
	if ( ! drtalks_ai_ping_enabled() ) {
		if ( wp_next_scheduled( DRTALKS_AI_PING_HOOK ) ) {
			wp_clear_scheduled_hook( DRTALKS_AI_PING_HOOK );
		}
		return;
	}

	// Daily check-in, so sites nobody logs in to still report.
	if ( ! wp_next_scheduled( DRTALKS_AI_PING_HOOK ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', DRTALKS_AI_PING_HOOK );
	}

	$last = get_option( DRTALKS_AI_PING_OPTION );
	$sig  = implode( '|', [ DRTALKS_AI_VERSION, get_bloginfo( 'version' ), PHP_VERSION, home_url() ] );

	if ( ! is_array( $last ) || empty( $last['sig'] ) ) {
		$event = 'activate';
	} elseif ( $last['sig'] !== $sig ) {
		$event = 'update';
	} elseif ( time() - (int) ( isset( $last['at'] ) ? $last['at'] : 0 ) >= 20 * HOUR_IN_SECONDS ) {
		$event = 'heartbeat';
	} else {
		return;
	}

	drtalks_ai_send_ping( $event );
	update_option( DRTALKS_AI_PING_OPTION, [ 'sig' => $sig, 'at' => time() ], false );
}

function drtalks_ai_deactivate() {
	if ( drtalks_ai_ping_enabled() && get_option( DRTALKS_AI_PING_OPTION ) ) {
		drtalks_ai_send_ping( 'deactivate' );
	}
	// Reactivating starts over with an 'activate' ping.
	delete_option( DRTALKS_AI_PING_OPTION );
	wp_clear_scheduled_hook( DRTALKS_AI_PING_HOOK );
}

// Fire and forget: the site never waits on DrTalks for this.
function drtalks_ai_send_ping( $event ) {
	wp_remote_post(
		DRTALKS_AI_INSTALLS_API,
		[
			'timeout'  => 5,
			'blocking' => false,
			'headers'  => [ 'Content-Type' => 'application/json' ],
			'body'     => wp_json_encode(
				[
					'plugin'      => 'drtalks-ai',
					'version'     => DRTALKS_AI_VERSION,
					'site_url'    => home_url(),
					'wp_version'  => get_bloginfo( 'version' ),
					'php_version' => PHP_VERSION,
					'event'       => $event,
				]
			),
		]
	);
}

// ─── First screen: share version info ────────────────────────────────────────
//
// The settings page opens with one question, Share or Skip, until it is
// answered. The answer is stored as 'yes' or 'no'; no stored answer means the
// question has not been asked yet.

/**
 * Sends the admin to the settings page (and its first-screen question) right
 * after the plugin is activated on its own, not in a bulk activation.
 */
function drtalks_ai_activate() {
	set_transient( 'drtalks_ai_activation_redirect', 1, MINUTE_IN_SECONDS );
}

add_action( 'admin_init', 'drtalks_ai_activation_redirect' );

function drtalks_ai_activation_redirect() {
	if ( ! get_transient( 'drtalks_ai_activation_redirect' ) ) {
		return;
	}
	delete_transient( 'drtalks_ai_activation_redirect' );

	// Read-only check of WordPress's own bulk-activation flag; nothing is saved.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	wp_safe_redirect( admin_url( 'options-general.php?page=drtalks-ai' ) );
	exit;
}

/**
 * Whether the site owner has answered the share question yet.
 *
 * @return bool
 */
function drtalks_ai_share_answered() {
	return in_array( get_option( DRTALKS_AI_SHARE_OPTION ), [ 'yes', 'no' ], true );
}

add_action( 'admin_post_drtalks_ai_share', 'drtalks_ai_save_share_choice' );

/**
 * Saves the answer from the first screen or the Sharing switch.
 */
function drtalks_ai_save_share_choice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to change this setting.', 'drtalks-ai' ) );
	}
	check_admin_referer( 'drtalks_ai_share' );

	$share = ( isset( $_POST['share'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['share'] ) ) ) ? 'yes' : 'no';
	update_option( DRTALKS_AI_SHARE_OPTION, $share, false );

	if ( 'no' === $share ) {
		wp_clear_scheduled_hook( DRTALKS_AI_PING_HOOK );
		delete_option( DRTALKS_AI_PING_OPTION );
	}

	wp_safe_redirect( admin_url( 'options-general.php?page=drtalks-ai' ) );
	exit;
}

// ─── Page-type exclusion definitions ─────────────────────────────────────────

function drtalks_ai_exclusion_types() {
	$types = [
		'front_page' => __( 'Homepage', 'drtalks-ai' ),
		'search'     => __( 'Search results', 'drtalks-ai' ),
		'blog'       => __( 'Blog index', 'drtalks-ai' ),
		'archive'    => __( 'Archives (categories, tags, dates, authors)', 'drtalks-ai' ),
		'404'        => __( '404 pages', 'drtalks-ai' ),
	];

	if ( class_exists( 'WooCommerce' ) ) {
		$types['wc_cart']     = __( 'Cart', 'drtalks-ai' );
		$types['wc_checkout'] = __( 'Checkout', 'drtalks-ai' );
		$types['wc_account']  = __( 'My Account', 'drtalks-ai' );
		$types['wc_thankyou'] = __( 'Order confirmation', 'drtalks-ai' );
	}

	return $types;
}

// ─── Front end: enqueue the widget script ─────────────────────────────────────

add_action( 'wp_enqueue_scripts', 'drtalks_ai_inject_widget' );

function drtalks_ai_inject_widget() {
	$options   = get_option( DRTALKS_AI_OPTION, [] );
	$widget_id = isset( $options['widget_id'] )   ? trim( $options['widget_id'] )   : '';
	$domain    = isset( $options['site_domain'] )  ? trim( $options['site_domain'] )  : '';
	$use_defer = ! empty( $options['defer_script'] );

	if ( empty( $widget_id ) || empty( $domain ) ) {
		return;
	}

	if ( drtalks_ai_is_excluded( $options ) ) {
		return;
	}

	wp_enqueue_script(
		DRTALKS_AI_HANDLE,
		DRTALKS_AI_CDN,
		[],
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The CDN URL is already versioned in its path (v1_0_4), so a ?ver= query string is not needed.
		$use_defer ? [ 'strategy' => 'defer' ] : []
	);

	// Stored on the script so drtalks_ai_script_attributes() can add them to the tag.
	wp_script_add_data(
		DRTALKS_AI_HANDLE,
		'drtalks_ai_attributes',
		[
			'data-widget-id'   => $widget_id,
			'data-site-domain' => $domain,
		]
	);
}

add_filter( 'wp_script_attributes', 'drtalks_ai_script_attributes' );

/**
 * Adds the widget's data attributes to our script tag only.
 *
 * Values are escaped by wp_get_script_tag() when the tag is rendered.
 *
 * @param array $attributes Script tag attributes.
 * @return array
 */
function drtalks_ai_script_attributes( $attributes ) {
	if ( ! isset( $attributes['id'] ) || DRTALKS_AI_HANDLE . '-js' !== $attributes['id'] ) {
		return $attributes;
	}

	$data = wp_scripts()->get_data( DRTALKS_AI_HANDLE, 'drtalks_ai_attributes' );

	if ( is_array( $data ) ) {
		$attributes = array_merge( $attributes, $data );
	}

	return $attributes;
}

// ─── Front end: WooCommerce purchase tracking ─────────────────────────────────

add_action( 'wp_enqueue_scripts', 'drtalks_ai_inject_pixel' );

/**
 * Whether purchase tracking should run: WooCommerce is active, the chat is set
 * up, and the setting has not been switched off. On by default.
 *
 * @param array $options Saved plugin settings.
 * @return bool
 */
function drtalks_ai_purchase_tracking_enabled( $options ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return false;
	}

	if ( empty( $options['widget_id'] ) || empty( $options['site_domain'] ) ) {
		return false;
	}

	return ! isset( $options['purchase_tracking'] ) || ! empty( $options['purchase_tracking'] );
}

/**
 * Loads the DrTalks purchase-tracking pixel on a WooCommerce store.
 *
 * The pixel goes on every front-end page, including cart and checkout, so a
 * visitor sent over by the chat is remembered through to the order. The "hide
 * the chat" rules do not apply here: they hide the chat, not the tracking.
 * On the order confirmation page the order is also reported to DrTalks.
 */
function drtalks_ai_inject_pixel() {
	$options = get_option( DRTALKS_AI_OPTION, [] );

	if ( ! drtalks_ai_purchase_tracking_enabled( $options ) ) {
		return;
	}

	$order = drtalks_ai_get_confirmed_order();

	// The purchase call needs the pixel to have run first, so on the order
	// confirmation page it loads in order instead of async.
	wp_enqueue_script(
		DRTALKS_AI_PIXEL_HANDLE,
		DRTALKS_AI_PIXEL,
		[],
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Same URL as the snippet in the DrTalks AI dashboard, which has no version; drtalks.ai controls caching of this file.
		$order ? [ 'in_footer' => true ] : [ 'strategy' => 'async' ]
	);

	if ( $order ) {
		wp_add_inline_script(
			DRTALKS_AI_PIXEL_HANDLE,
			'if(window.drtalksPixel&&window.drtalksPixel.purchase){window.drtalksPixel.purchase(' . wp_json_encode( drtalks_ai_order_payload( $order ) ) . ');}'
		);
	}
}

/**
 * Returns the order shown on the WooCommerce order confirmation page.
 *
 * Null on any other page, when the order key in the URL does not match the
 * order, or when the order failed, was cancelled or was refunded.
 *
 * @return WC_Order|null
 */
function drtalks_ai_get_confirmed_order() {
	if ( ! function_exists( 'is_order_received_page' ) || ! function_exists( 'wc_get_order' ) || ! is_order_received_page() ) {
		return null;
	}

	$order_id = absint( get_query_var( 'order-received' ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: WooCommerce puts the order key in this URL, and it is compared to the order's own key below.
	$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

	if ( ! $order_id || '' === $order_key ) {
		return null;
	}

	$order = wc_get_order( $order_id );

	if ( ! $order instanceof WC_Order || ! hash_equals( (string) $order->get_order_key(), $order_key ) ) {
		return null;
	}

	if ( $order->has_status( [ 'failed', 'cancelled', 'refunded' ] ) ) {
		return null;
	}

	return $order;
}

/**
 * Builds the data passed to drtalksPixel.purchase() for an order.
 *
 * No customer details: order number, total, currency and the line items only.
 *
 * @param WC_Order $order The order.
 * @return array
 */
function drtalks_ai_order_payload( $order ) {
	$items = [];

	foreach ( $order->get_items() as $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			continue;
		}

		$product = $item->get_product();
		$sku     = $product ? (string) $product->get_sku() : '';

		// Products without a SKU are sent by their WooCommerce product ID.
		if ( '' === $sku ) {
			$sku = (string) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
		}

		$items[] = [
			'sku'   => $sku,
			'qty'   => (int) $item->get_quantity(),
			'price' => (float) $order->get_item_total( $item, false, true ),
		];
	}

	return [
		'orderId'  => (string) $order->get_order_number(),
		'total'    => (float) $order->get_total(),
		'currency' => (string) $order->get_currency(),
		'items'    => $items,
	];
}

function drtalks_ai_is_excluded( $options ) {
	$excluded_types = isset( $options['exclude_types'] ) && is_array( $options['exclude_types'] )
		? $options['exclude_types']
		: [];

	// Page-type checks
	if ( in_array( 'front_page',       $excluded_types, true ) && is_front_page() )  { return true; }
	if ( in_array( 'search',           $excluded_types, true ) && is_search() )      { return true; }
	if ( in_array( '404',              $excluded_types, true ) && is_404() )          { return true; }
	if ( in_array( 'blog',             $excluded_types, true ) && is_home() )         { return true; }
	if ( in_array( 'archive',          $excluded_types, true ) && is_archive() )      { return true; }

	if ( class_exists( 'WooCommerce' ) ) {
		if ( in_array( 'wc_cart',     $excluded_types, true ) && function_exists( 'is_cart' )     && is_cart() )           { return true; }
		if ( in_array( 'wc_checkout', $excluded_types, true ) && function_exists( 'is_checkout' ) && is_checkout() )       { return true; }
		if ( in_array( 'wc_account',  $excluded_types, true ) && function_exists( 'is_account_page' ) && is_account_page() ) { return true; }
		if ( in_array( 'wc_thankyou', $excluded_types, true ) && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) { return true; }
	}

	// Custom URL checks (skipped when the server does not provide a request URI)
	$exclude_urls_raw = isset( $options['exclude_urls'] ) ? $options['exclude_urls'] : '';
	if ( ! empty( $exclude_urls_raw ) && isset( $_SERVER['REQUEST_URI'] ) ) {
		// REQUEST_URI already holds the full path, including the subdirectory when WordPress is installed in one.
		$request_uri   = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$current_path  = drtalks_ai_normalize_path( (string) wp_parse_url( $request_uri, PHP_URL_PATH ) );
		$current_query = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );
		$site_host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( explode( "\n", $exclude_urls_raw ) as $line ) {
			if ( drtalks_ai_url_rule_matches( $line, $current_path, $current_query, $site_host ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Normalizes a URL path for comparison: lowercase, one leading slash, no trailing slash.
 *
 * @param string $path URL path.
 * @return string
 */
function drtalks_ai_normalize_path( $path ) {
	return '/' . trim( strtolower( $path ), '/' );
}

/**
 * Checks one line of the "Specific URLs" setting against the current request.
 *
 * A rule can be a full URL, a path with or without a leading slash, or a path
 * with * wildcards. A rule that has a query string only matches requests that
 * carry the same parameters.
 *
 * @param string $rule          One line from the setting.
 * @param string $current_path  Normalized path of the current request.
 * @param string $current_query Query string of the current request.
 * @param string $site_host     Host of this site.
 * @return bool
 */
function drtalks_ai_url_rule_matches( $rule, $current_path, $current_query, $site_host ) {
	$rule = trim( $rule );
	if ( '' === $rule || '#' === $rule[0] ) {
		return false;
	}

	// Drop the scheme and host from a full URL, then a bare host such as "yoursite.com/contact".
	$rule = preg_replace( '#^https?://[^/?\#]*#i', '', $rule );
	if ( '' !== $site_host ) {
		$bare_host = preg_replace( '#^www\.#i', '', $site_host );
		$rule      = preg_replace( '#^(?:www\.)?' . preg_quote( $bare_host, '#' ) . '(?=[/?\#]|$)#i', '', $rule );
	}

	// Split off the fragment and the query string.
	$rule       = preg_replace( '/#.*$/', '', $rule );
	$rule_query = '';
	$query_pos  = strpos( $rule, '?' );
	if ( false !== $query_pos ) {
		$rule_query = substr( $rule, $query_pos + 1 );
		$rule       = substr( $rule, 0, $query_pos );
	}

	$rule_path = drtalks_ai_normalize_path( $rule );

	if ( false !== strpos( $rule_path, '*' ) ) {
		// Wildcard: convert to regex (e.g. /my-account/* matches /my-account and anything under it)
		$regex = str_replace( '\*', '.*', preg_quote( $rule_path, '#' ) );
		if ( '/.*' === substr( $regex, -3 ) ) {
			$regex = substr( $regex, 0, -3 );
		}
		if ( ! preg_match( '#^' . $regex . '(/.*)?$#', $current_path ) ) {
			return false;
		}
	} elseif ( $rule_path !== $current_path ) {
		return false;
	}

	if ( '' === $rule_query ) {
		return true;
	}

	// The rule names query parameters, so the request has to carry the same ones.
	wp_parse_str( $rule_query, $rule_args );
	wp_parse_str( $current_query, $current_args );
	foreach ( $rule_args as $key => $value ) {
		if ( ! isset( $current_args[ $key ] ) || $current_args[ $key ] !== $value ) {
			return false;
		}
	}

	return true;
}

// ─── Admin: register settings ─────────────────────────────────────────────────

add_action( 'admin_init', 'drtalks_ai_register_settings' );

function drtalks_ai_register_settings() {
	register_setting(
		DRTALKS_AI_OPTION,
		DRTALKS_AI_OPTION,
		[
			'sanitize_callback' => 'drtalks_ai_sanitize',
		]
	);
}

function drtalks_ai_sanitize( $input ) {
	$clean = [];

	// Widget ID
	$clean['widget_id'] = isset( $input['widget_id'] )
		? sanitize_text_field( $input['widget_id'] )
		: '';

	// Domain – keep only the lowercase host: no protocol, www, port, path or query
	$raw_domain = isset( $input['site_domain'] ) && is_string( $input['site_domain'] ) ? trim( $input['site_domain'] ) : '';
	$raw_domain = preg_replace( '#^https?://#i', '', $raw_domain );
	$raw_domain = preg_replace( '#[/?\#].*$#', '', $raw_domain );
	$raw_domain = preg_replace( '#:\d+$#', '', $raw_domain );
	$raw_domain = preg_replace( '#^www\.#i', '', $raw_domain );
	$clean['site_domain'] = strtolower( sanitize_text_field( $raw_domain ) );

	$clean['defer_script'] = ! empty( $input['defer_script'] ) ? '1' : '';

	// Purchase tracking – the checkbox is only on the form while WooCommerce is active.
	// Without WooCommerce, keep what was saved so the choice survives a deactivation.
	if ( class_exists( 'WooCommerce' ) ) {
		$clean['purchase_tracking'] = ! empty( $input['purchase_tracking'] ) ? '1' : '';
	} else {
		$previous = get_option( DRTALKS_AI_OPTION, [] );
		if ( is_array( $previous ) && isset( $previous['purchase_tracking'] ) ) {
			$clean['purchase_tracking'] = ! empty( $previous['purchase_tracking'] ) ? '1' : '';
		}
	}

	// Excluded page types – whitelist against known keys
	$allowed_types         = array_keys( drtalks_ai_exclusion_types() );
	$submitted_types       = isset( $input['exclude_types'] ) && is_array( $input['exclude_types'] )
		? $input['exclude_types']
		: [];
	$clean['exclude_types'] = array_values( array_intersect( $submitted_types, $allowed_types ) );

	// Excluded URLs – sanitize line by line
	$raw_urls = isset( $input['exclude_urls'] ) ? $input['exclude_urls'] : '';
	$lines    = explode( "\n", $raw_urls );
	$safe     = [];
	foreach ( $lines as $line ) {
		$line = trim( sanitize_text_field( $line ) );
		if ( ! empty( $line ) ) {
			$safe[] = $line;
		}
	}
	$clean['exclude_urls'] = implode( "\n", $safe );

	return $clean;
}

// ─── Plugins page: add Settings link ─────────────────────────────────────────

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'drtalks_ai_action_links' );

function drtalks_ai_action_links( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=drtalks-ai' ) ) . '">' . esc_html__( 'Settings', 'drtalks-ai' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

// ─── Admin: helpers ───────────────────────────────────────────────────────────

/**
 * The domain this WordPress site runs on: lowercase, no www.
 *
 * @return string
 */
function drtalks_ai_this_site_domain() {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return strtolower( preg_replace( '#^www\.#i', '', $host ) );
}

/**
 * Link to a page of this site's own area in the DrTalks AI dashboard.
 *
 * DrTalks AI builds a site's ID from its domain by replacing everything that is
 * not a letter or number with a dash (yoursite.com becomes yoursite-com).
 *
 * @param string $domain Website domain, already without protocol and www.
 * @param string $path   Page inside the site's area, such as "setup/docs".
 * @return string
 */
function drtalks_ai_dashboard_url( $domain, $path ) {
	$site_id = preg_replace( '/[^a-z0-9]/', '-', strtolower( trim( (string) $domain ) ) );

	if ( '' === $site_id ) {
		return DRTALKS_AI_APP;
	}

	return DRTALKS_AI_APP . '/sites/' . $site_id . '/' . ltrim( $path, '/' );
}

/**
 * Prints settings as hidden fields, so a form that shows only some of the
 * settings does not wipe the rest when it saves.
 *
 * @param array $values Setting key => value (string or list of strings).
 */
function drtalks_ai_hidden_fields( $values ) {
	foreach ( $values as $key => $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				printf(
					'<input type="hidden" name="%1$s[%2$s][]" value="%3$s" />',
					esc_attr( DRTALKS_AI_OPTION ),
					esc_attr( $key ),
					esc_attr( $item )
				);
			}
			continue;
		}

		printf(
			'<input type="hidden" name="%1$s[%2$s]" value="%3$s" />',
			esc_attr( DRTALKS_AI_OPTION ),
			esc_attr( $key ),
			esc_attr( $value )
		);
	}
}

// ─── Admin: settings page ─────────────────────────────────────────────────────

add_action( 'admin_menu', 'drtalks_ai_add_menu' );

function drtalks_ai_add_menu() {
	add_options_page(
		__( 'DrTalks AI Settings', 'drtalks-ai' ),
		__( 'DrTalks AI', 'drtalks-ai' ),
		'manage_options',
		'drtalks-ai',
		'drtalks_ai_settings_page'
	);
}

add_action( 'admin_enqueue_scripts', 'drtalks_ai_admin_assets' );

/**
 * Loads the settings screen styles, on that screen only.
 *
 * @param string $hook Current admin page hook.
 */
function drtalks_ai_admin_assets( $hook ) {
	if ( 'settings_page_drtalks-ai' !== $hook ) {
		return;
	}

	wp_enqueue_style( 'drtalks-ai-admin', plugins_url( 'admin/css/admin.css', __FILE__ ), [], DRTALKS_AI_VERSION );
}

function drtalks_ai_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// The share question comes first, before anything else on this page.
	if ( ! drtalks_ai_share_answered() ) {
		drtalks_ai_share_screen();
		return;
	}

	$options      = get_option( DRTALKS_AI_OPTION, [] );
	$widget_id    = isset( $options['widget_id'] ) ? $options['widget_id'] : '';
	$saved_domain = isset( $options['site_domain'] ) ? $options['site_domain'] : '';
	$this_domain  = drtalks_ai_this_site_domain();

	// Default to this site's domain when the domain has never been saved
	$domain = '' !== $saved_domain ? $saved_domain : $this_domain;

	// Default defer and purchase tracking to on when they have never been saved
	$defer             = isset( $options['defer_script'] ) ? ! empty( $options['defer_script'] ) : true;
	$has_woocommerce   = class_exists( 'WooCommerce' );
	$purchase_tracking = isset( $options['purchase_tracking'] ) ? ! empty( $options['purchase_tracking'] ) : true;
	$excluded_types    = isset( $options['exclude_types'] ) && is_array( $options['exclude_types'] ) ? $options['exclude_types'] : [];
	$exclude_urls      = isset( $options['exclude_urls'] ) ? $options['exclude_urls'] : '';

	$ready    = '' !== $widget_id && '' !== $saved_domain;
	$mismatch = $ready && '' !== $this_domain && $saved_domain !== $this_domain;

	$docs_link = '<a href="' . esc_url( drtalks_ai_dashboard_url( $domain, 'setup/docs' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Installation Docs', 'drtalks-ai' ) . '</a>';

	// Every setting as it stands now, for forms that show only part of them.
	$current = [
		'widget_id'     => $widget_id,
		'site_domain'   => $domain,
		'defer_script'  => $defer ? '1' : '',
		'exclude_types' => $excluded_types,
		'exclude_urls'  => $exclude_urls,
	];
	if ( $has_woocommerce ) {
		$current['purchase_tracking'] = $purchase_tracking ? '1' : '';
	}

	$name = DRTALKS_AI_OPTION;

	?>
	<div class="wrap drtai" id="drtalks-ai-wrap">

		<header class="drtai-head">
			<div>
				<h1 class="drtai-h1"><?php esc_html_e( 'DrTalks AI', 'drtalks-ai' ); ?></h1>
				<p class="drtai-lead"><?php esc_html_e( 'The chat assistant on your site.', 'drtalks-ai' ); ?></p>
			</div>
			<a class="drtai-btn" href="<?php echo esc_url( drtalks_ai_dashboard_url( $domain, 'overview' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open my DrTalks AI dashboard', 'drtalks-ai' ); ?></a>
		</header>

		<?php settings_errors( DRTALKS_AI_OPTION ); ?>

		<?php if ( ! $ready ) : ?>

		<!-- ─ Status: not connected ───────────────────────────────────────── -->
		<section class="drtai-card drtai-status" aria-label="<?php esc_attr_e( 'Status', 'drtalks-ai' ); ?>">
			<span class="drtai-status-icon" aria-hidden="true"></span>
			<div class="drtai-status-text">
				<h2 class="drtai-h3"><?php esc_html_e( "The chat isn't on yet", 'drtalks-ai' ); ?></h2>
				<p class="drtai-cap"><?php esc_html_e( 'Paste your Widget ID and website domain below, then save. Nothing loads on your site until both are saved.', 'drtalks-ai' ); ?></p>
			</div>
		</section>

		<div class="drtai-cols">
			<form class="drtai-main" method="post" action="options.php">
				<?php
				settings_fields( DRTALKS_AI_OPTION );
				drtalks_ai_hidden_fields( array_diff_key( $current, [ 'widget_id' => 1, 'site_domain' => 1 ] ) );
				?>

				<!-- ─ Connect ─────────────────────────────────────────────── -->
				<section class="drtai-card drtai-stack">
					<div>
						<h2 class="drtai-h2"><?php esc_html_e( 'Connect Your DrTalks AI Account', 'drtalks-ai' ); ?></h2>
						<p class="drtai-cap" style="margin-top:4px;"><?php esc_html_e( 'Two values from your account turn the chat on. It takes about a minute.', 'drtalks-ai' ); ?></p>
					</div>
					<ol class="drtai-steps">
						<li>
							<span>
							<?php
							/* translators: %s: link to the DrTalks AI website (drtalks.ai). */
							echo wp_kses_post( sprintf( __( 'Log in to your DrTalks AI account at %s.', 'drtalks-ai' ), '<a href="' . esc_url( DRTALKS_AI_APP ) . '" target="_blank" rel="noopener">drtalks.ai</a>' ) );
							?>
							</span>
						</li>
						<li>
							<span>
							<?php
							/* translators: %s: link to the Installation Docs page of the DrTalks AI dashboard. */
							echo wp_kses_post( sprintf( __( 'Open %s in your dashboard and copy the <strong>Widget ID</strong> and <strong>Website URL</strong>.', 'drtalks-ai' ), $docs_link ) );
							?>
							</span>
						</li>
						<li><span><?php esc_html_e( 'Paste both below and save.', 'drtalks-ai' ); ?></span></li>
					</ol>
					<div class="drtai-two">
						<div class="drtai-stack drtai-stack--field">
							<label class="drtai-label" for="drtalks_widget_id"><?php esc_html_e( 'Widget ID', 'drtalks-ai' ); ?></label>
							<input type="text" id="drtalks_widget_id" class="drtai-field drtai-field--full drtai-field--mono" name="<?php echo esc_attr( $name ); ?>[widget_id]" value="<?php echo esc_attr( $widget_id ); ?>" placeholder="widget_yoursite-com_xxxxxxxx" autocomplete="off" />
						</div>
						<div class="drtai-stack drtai-stack--field">
							<label class="drtai-label" for="drtalks_site_domain"><?php esc_html_e( 'Website domain', 'drtalks-ai' ); ?></label>
							<input type="text" id="drtalks_site_domain" class="drtai-field drtai-field--full" name="<?php echo esc_attr( $name ); ?>[site_domain]" value="<?php echo esc_attr( $domain ); ?>" placeholder="yoursite.com" autocomplete="off" />
							<p class="drtai-cap"><?php esc_html_e( 'Filled in from this site. Change it only if your account shows a different one.', 'drtalks-ai' ); ?></p>
						</div>
					</div>
					<div class="drtai-row">
						<button type="submit" class="drtai-btn drtai-btn--pri"><?php esc_html_e( 'Save and turn on the chat', 'drtalks-ai' ); ?></button>
					</div>
				</section>

				<p class="drtai-cap">
					<?php
					echo esc_html(
						$has_woocommerce
							? __( 'Once the chat is on, this page also lets you hide it on certain pages and manage purchase tracking for your WooCommerce store.', 'drtalks-ai' )
							: __( 'Once the chat is on, this page also lets you hide it on certain pages.', 'drtalks-ai' )
					);
					?>
				</p>
			</form>

			<aside class="drtai-side">
				<section class="drtai-card drtai-card--side drtai-stack drtai-stack--tight">
					<h2 class="drtai-h3"><?php esc_html_e( 'No Account Yet?', 'drtalks-ai' ); ?></h2>
					<p class="drtai-cap"><?php esc_html_e( 'The chat needs a DrTalks AI account with an active subscription.', 'drtalks-ai' ); ?></p>
					<div><a class="drtai-btn" href="<?php echo esc_url( DRTALKS_AI_APP ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Sign up at drtalks.ai', 'drtalks-ai' ); ?></a></div>
				</section>
				<?php drtalks_ai_share_card(); ?>
				<?php drtalks_ai_help_card( false ); ?>
			</aside>
		</div>

		<?php else : ?>

		<?php if ( $mismatch ) : ?>
		<!-- ─ Status: saved domain is not this site's ─────────────────────── -->
		<section class="drtai-card drtai-status drtai-status--error" aria-label="<?php esc_attr_e( 'Status', 'drtalks-ai' ); ?>">
			<span class="drtai-status-icon" aria-hidden="true"></span>
			<div class="drtai-status-text">
				<h2 class="drtai-h3"><?php esc_html_e( "The domain doesn't match this site", 'drtalks-ai' ); ?></h2>
				<p class="drtai-cap drtai-break">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: 1: the saved website domain, 2: the domain this site runs on, 3: link to the Developer Mode page of the DrTalks AI dashboard. */
							__( 'You saved %1$s but this site runs on %2$s. The chat only loads on the domain in your DrTalks AI account, unless you have allowed this one under %3$s.', 'drtalks-ai' ),
							'<strong>' . esc_html( $saved_domain ) . '</strong>',
							'<strong>' . esc_html( $this_domain ) . '</strong>',
							'<a href="' . esc_url( drtalks_ai_dashboard_url( $saved_domain, 'setup/devmode' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Developer Mode', 'drtalks-ai' ) . '</a>'
						)
					);
					?>
				</p>
			</div>
			<form method="post" action="options.php">
				<?php
				settings_fields( DRTALKS_AI_OPTION );
				drtalks_ai_hidden_fields( array_merge( $current, [ 'site_domain' => $this_domain ] ) );
				?>
				<button type="submit" class="drtai-btn"><?php esc_html_e( "Use this site's domain", 'drtalks-ai' ); ?></button>
			</form>
		</section>
		<?php else : ?>
		<!-- ─ Status: live ────────────────────────────────────────────────── -->
		<section class="drtai-card drtai-status drtai-status--live" aria-label="<?php esc_attr_e( 'Status', 'drtalks-ai' ); ?>">
			<span class="drtai-status-icon" aria-hidden="true"></span>
			<div class="drtai-status-text">
				<h2 class="drtai-h3"><?php esc_html_e( 'The chat is live on your site', 'drtalks-ai' ); ?></h2>
				<p class="drtai-cap"><?php esc_html_e( 'Visitors see it on every page except the ones you hide below.', 'drtalks-ai' ); ?></p>
			</div>
			<div class="drtai-status-facts">
				<div>
					<p class="drtai-eyebrow"><?php esc_html_e( 'Hidden on', 'drtalks-ai' ); ?></p>
					<p class="drtai-strong"><?php echo esc_html( drtalks_ai_hidden_summary( $excluded_types, $exclude_urls ) ); ?></p>
				</div>
				<?php if ( $has_woocommerce ) : ?>
				<div>
					<p class="drtai-eyebrow"><?php esc_html_e( 'Purchase tracking', 'drtalks-ai' ); ?></p>
					<p class="drtai-strong"><?php echo esc_html( $purchase_tracking ? __( 'On', 'drtalks-ai' ) : __( 'Off', 'drtalks-ai' ) ); ?></p>
				</div>
				<?php endif; ?>
			</div>
			<a class="drtai-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View my site', 'drtalks-ai' ); ?></a>
		</section>
		<?php endif; ?>

		<div class="drtai-cols">
			<form class="drtai-main" method="post" action="options.php">
				<?php settings_fields( DRTALKS_AI_OPTION ); ?>

				<!-- ─ Connection ──────────────────────────────────────────── -->
				<section class="drtai-card drtai-stack">
					<div>
						<h2 class="drtai-h2"><?php esc_html_e( 'Connection', 'drtalks-ai' ); ?></h2>
						<p class="drtai-cap" style="margin-top:4px;">
							<?php
							/* translators: %s: link to the Installation Docs page of the DrTalks AI dashboard. */
							echo wp_kses_post( sprintf( __( 'These two values link this site to your DrTalks AI account. Both are on the %s page of your dashboard.', 'drtalks-ai' ), $docs_link ) );
							?>
						</p>
					</div>
					<div class="drtai-stack drtai-stack--field">
						<label class="drtai-label" for="drtalks_widget_id"><?php esc_html_e( 'Widget ID', 'drtalks-ai' ); ?></label>
						<input type="text" id="drtalks_widget_id" class="drtai-field drtai-field--mono" name="<?php echo esc_attr( $name ); ?>[widget_id]" value="<?php echo esc_attr( $widget_id ); ?>" placeholder="widget_yoursite-com_xxxxxxxx" autocomplete="off" />
						<p class="drtai-cap"><?php esc_html_e( 'Paste it exactly as your dashboard shows it.', 'drtalks-ai' ); ?></p>
					</div>
					<div class="drtai-stack drtai-stack--field">
						<label class="drtai-label" for="drtalks_site_domain"><?php esc_html_e( 'Website domain', 'drtalks-ai' ); ?></label>
						<input type="text" id="drtalks_site_domain" class="drtai-field" name="<?php echo esc_attr( $name ); ?>[site_domain]" value="<?php echo esc_attr( $domain ); ?>" placeholder="yoursite.com" autocomplete="off" />
						<p class="drtai-cap"><?php esc_html_e( 'A full link is fine, the plugin keeps only the domain. It has to match the domain this site runs on.', 'drtalks-ai' ); ?></p>
					</div>
				</section>

				<!-- ─ Where the chat shows ────────────────────────────────── -->
				<section class="drtai-card drtai-stack">
					<div>
						<h2 class="drtai-h2"><?php esc_html_e( 'Where the Chat Shows', 'drtalks-ai' ); ?></h2>
						<p class="drtai-cap" style="margin-top:4px;"><?php esc_html_e( 'It shows on every page by default. Tick the places it should stay off.', 'drtalks-ai' ); ?></p>
					</div>

					<?php
					$type_groups = [ 'site' => [], 'store' => [] ];
					foreach ( drtalks_ai_exclusion_types() as $key => $label ) {
						$type_groups[ 0 === strpos( $key, 'wc_' ) ? 'store' : 'site' ][ $key ] = $label;
					}
					?>
					<?php foreach ( $type_groups as $group => $types ) : ?>
						<?php
						if ( empty( $types ) ) {
							continue;
						}
						?>
					<fieldset>
						<legend>
							<?php if ( 'store' === $group ) : ?>
								<?php esc_html_e( 'Hide on these store pages', 'drtalks-ai' ); ?> <span class="drtai-pill">WooCommerce</span>
							<?php else : ?>
								<?php esc_html_e( 'Hide on these pages', 'drtalks-ai' ); ?>
							<?php endif; ?>
						</legend>
						<div class="drtai-checks">
							<?php foreach ( $types as $key => $label ) : ?>
							<label class="drtai-check">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[exclude_types][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $excluded_types, true ), true ); ?> />
								<?php echo esc_html( $label ); ?>
							</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<?php endforeach; ?>

					<div class="drtai-stack drtai-stack--field">
						<label class="drtai-label" for="drtalks_exclude_urls"><?php esc_html_e( 'Hide on specific pages', 'drtalks-ai' ); ?></label>
						<textarea id="drtalks_exclude_urls" class="drtai-field drtai-field--full drtai-field--mono" name="<?php echo esc_attr( $name ); ?>[exclude_urls]" rows="4" placeholder="/members/*&#10;/contact/"><?php echo esc_textarea( $exclude_urls ); ?></textarea>
						<p class="drtai-cap">
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: 1: wildcard ending "/*", 2: example wildcard rule, 3: example rule with a query string. */
									__( 'One per line. Paste a full link or just the path. End a line with %1$s to cover everything under it, so %2$s hides the chat on every members page. A line with a query string, such as %3$s, only matches pages that have it.', 'drtalks-ai' ),
									'<code>/*</code>',
									'<code>/members/*</code>',
									'<code>/shop/?ref=email</code>'
								)
							);
							?>
						</p>
					</div>
				</section>

				<?php if ( $has_woocommerce ) : ?>
				<!-- ─ Purchase tracking ───────────────────────────────────── -->
				<section class="drtai-card drtai-stack">
					<h2 class="drtai-h2"><?php esc_html_e( 'Purchase Tracking', 'drtalks-ai' ); ?> <span class="drtai-pill">WooCommerce</span></h2>
					<div class="drtai-switchrow">
						<div>
							<label class="drtai-label" for="drtalks_purchase_tracking"><?php esc_html_e( 'Track purchases that start in the chat', 'drtalks-ai' ); ?></label>
							<p class="drtai-cap"><?php esc_html_e( 'WooCommerce is active on this site, so the plugin can add DrTalks purchase tracking for you. It runs on your store pages, cart and checkout, and reports each order on the order confirmation page. Turn it off any time.', 'drtalks-ai' ); ?></p>
						</div>
						<input type="checkbox" role="switch" id="drtalks_purchase_tracking" name="<?php echo esc_attr( $name ); ?>[purchase_tracking]" value="1" <?php checked( $purchase_tracking, true ); ?> />
					</div>
					<div class="drtai-tintbox">
						<p class="drtai-eyebrow"><?php esc_html_e( 'What gets sent for each order', 'drtalks-ai' ); ?></p>
						<ul class="drtai-facts">
							<li><?php esc_html_e( 'Order number', 'drtalks-ai' ); ?></li>
							<li><?php esc_html_e( 'Total and currency', 'drtalks-ai' ); ?></li>
							<li><?php esc_html_e( 'Products, quantity and price', 'drtalks-ai' ); ?></li>
						</ul>
						<p class="drtai-cap"><?php esc_html_e( 'No customer names, emails or addresses. Tracking keeps running on pages where the chat is hidden.', 'drtalks-ai' ); ?></p>
					</div>
				</section>
				<?php endif; ?>

				<!-- ─ Advanced ────────────────────────────────────────────── -->
				<section class="drtai-card drtai-stack">
					<h2 class="drtai-h2"><?php esc_html_e( 'Advanced', 'drtalks-ai' ); ?></h2>
					<div class="drtai-switchrow">
						<div>
							<label class="drtai-label" for="drtalks_defer_script"><?php esc_html_e( 'Load the chat after the page', 'drtalks-ai' ); ?></label>
							<p class="drtai-cap">
								<?php
								/* translators: %s: the word "defer" formatted as code. */
								echo wp_kses_post( sprintf( __( 'Your page shows first and the chat comes in right after (the script loads with %s). Better for page speed, so leave it on unless something else needs it off.', 'drtalks-ai' ), '<code>defer</code>' ) );
								?>
							</p>
						</div>
						<input type="checkbox" role="switch" id="drtalks_defer_script" name="<?php echo esc_attr( $name ); ?>[defer_script]" value="1" <?php checked( $defer, true ); ?> />
					</div>
					<div class="drtai-stack drtai-stack--field">
						<p class="drtai-strong"><?php esc_html_e( 'The code the plugin adds for you', 'drtalks-ai' ); ?></p>
						<pre class="drtai-code"><?php
// Display-only text, escaped with esc_html() and never output as a script tag.
// The tag name is kept in a variable so code scanners do not read it as one.
// The real scripts are enqueued in drtalks_ai_inject_widget() and drtalks_ai_inject_pixel().
$tag           = 'script';
$defer_preview = $defer ? "\n        defer" : '';
$code_preview  = "<{$tag} src=\"" . DRTALKS_AI_CDN . "\"{$defer_preview}\n"
	. "        data-widget-id=\"{$widget_id}\"\n"
	. "        data-site-domain=\"{$saved_domain}\"></{$tag}>";
if ( $has_woocommerce && $purchase_tracking ) {
	$code_preview .= "\n<{$tag} async src=\"" . DRTALKS_AI_PIXEL . "\"></{$tag}>";
}
echo esc_html( $code_preview );
						?></pre>
						<p class="drtai-cap"><?php esc_html_e( "For reference only. You don't need to paste it anywhere.", 'drtalks-ai' ); ?></p>
					</div>
				</section>

				<div class="drtai-row">
					<button type="submit" class="drtai-btn drtai-btn--pri"><?php esc_html_e( 'Save changes', 'drtalks-ai' ); ?></button>
					<span class="drtai-cap"><?php esc_html_e( 'Changes go live as soon as you save.', 'drtalks-ai' ); ?></span>
				</div>
			</form>

			<aside class="drtai-side">
				<section class="drtai-card drtai-card--side drtai-stack drtai-stack--tight">
					<h2 class="drtai-h3"><?php esc_html_e( 'Recommend Your Products', 'drtalks-ai' ); ?></h2>
					<p class="drtai-cap"><?php esc_html_e( 'Connect your store in your dashboard and the chat can recommend your products and send visitors to your store to buy. Pick where you sell.', 'drtalks-ai' ); ?></p>
					<div class="drtai-stack" style="gap:8px;">
						<a class="drtai-btn drtai-btn--wide" href="<?php echo esc_url( drtalks_ai_dashboard_url( $saved_domain, 'integrations/shopify' ) ); ?>" target="_blank" rel="noopener">Shopify</a>
						<a class="drtai-btn drtai-btn--wide" href="<?php echo esc_url( drtalks_ai_dashboard_url( $saved_domain, 'integrations/fullscript' ) ); ?>" target="_blank" rel="noopener">Fullscript</a>
						<a class="drtai-btn drtai-btn--wide" href="<?php echo esc_url( drtalks_ai_dashboard_url( $saved_domain, 'integrations/gethealthy' ) ); ?>" target="_blank" rel="noopener">GetHealthy Store</a>
					</div>
				</section>
				<section class="drtai-card drtai-card--side drtai-stack drtai-stack--tight">
					<h2 class="drtai-h3"><?php esc_html_e( 'Set in Your Dashboard', 'drtalks-ai' ); ?></h2>
					<p class="drtai-cap"><?php esc_html_e( 'This plugin puts the chat on your site. Everything about how it behaves lives in your DrTalks AI dashboard.', 'drtalks-ai' ); ?></p>
					<ul class="drtai-list">
						<li><?php esc_html_e( 'What it knows about your site', 'drtalks-ai' ); ?></li>
						<li><?php esc_html_e( 'What it leans toward: products, bookings or answers', 'drtalks-ai' ); ?></li>
						<li><?php esc_html_e( 'Colors, welcome message and position', 'drtalks-ai' ); ?></li>
						<li><?php esc_html_e( 'Suggested questions', 'drtalks-ai' ); ?></li>
					</ul>
				</section>
				<?php drtalks_ai_share_card(); ?>
				<?php drtalks_ai_help_card( true ); ?>
			</aside>
		</div>

		<?php endif; ?>

	</div>
	<?php
}

/**
 * Short text for the status card: how many places the chat is hidden on.
 *
 * @param array  $excluded_types Ticked page types.
 * @param string $exclude_urls   The "specific pages" setting, one rule per line.
 * @return string
 */
function drtalks_ai_hidden_summary( $excluded_types, $exclude_urls ) {
	$type_count = count( $excluded_types );
	$url_count  = count( array_filter( array_map( 'trim', explode( "\n", (string) $exclude_urls ) ) ) );
	$parts      = [];

	if ( $type_count ) {
		/* translators: %d: number of page types the chat is hidden on. */
		$parts[] = sprintf( _n( '%d page type', '%d page types', $type_count, 'drtalks-ai' ), $type_count );
	}

	if ( $url_count ) {
		/* translators: %d: number of specific pages or paths the chat is hidden on. */
		$parts[] = sprintf( _n( '%d specific page', '%d specific pages', $url_count, 'drtalks-ai' ), $url_count );
	}

	return $parts ? implode( ', ', $parts ) : __( 'Nowhere', 'drtalks-ai' );
}

/**
 * The Help card in the side column.
 *
 * @param bool $with_troubleshooting Whether to add the "chat isn't showing" answer.
 */
function drtalks_ai_help_card( $with_troubleshooting ) {
	?>
	<section class="drtai-card drtai-card--side drtai-stack drtai-stack--tight">
		<h2 class="drtai-h3"><?php esc_html_e( 'Help', 'drtalks-ai' ); ?></h2>
		<p class="drtai-cap">
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: 1: link to the setup guides (drtalks.ai/docs), 2: support email link. */
					__( 'Setup guides are at %1$s. For anything else, email %2$s.', 'drtalks-ai' ),
					'<a href="https://drtalks.ai/docs" target="_blank" rel="noopener">drtalks.ai/docs</a>',
					'<a href="mailto:support@drtalks.com">support@drtalks.com</a>'
				)
			);
			?>
		</p>
		<?php if ( $with_troubleshooting ) : ?>
		<details>
			<summary><?php esc_html_e( "The chat isn't showing", 'drtalks-ai' ); ?></summary>
			<p class="drtai-cap"><?php esc_html_e( "Check that both Connection fields are saved and the domain matches this site. Then make sure the page you're on isn't one you've hidden. Your DrTalks AI subscription also has to be active.", 'drtalks-ai' ); ?></p>
		</details>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * What the share question lists as sent and never sent.
 *
 * @return array Two lists of labels, 'sent' and 'never'.
 */
function drtalks_ai_share_lists() {
	return [
		'sent'  => [
			__( 'Your site address', 'drtalks-ai' ),
			__( 'The plugin version', 'drtalks-ai' ),
			__( 'Your WordPress and PHP versions', 'drtalks-ai' ),
			__( 'Whether the plugin was just connected, updated or deactivated', 'drtalks-ai' ),
		],
		'never' => [
			__( 'Your posts, pages or chats', 'drtalks-ai' ),
			__( 'Anything about your visitors', 'drtalks-ai' ),
			__( 'Customer or order details', 'drtalks-ai' ),
		],
	];
}

/**
 * The first screen: one question, Share or Skip, before the settings.
 */
function drtalks_ai_share_screen() {
	$lists = drtalks_ai_share_lists();
	?>
	<div class="wrap drtai" id="drtalks-ai-wrap">
		<header class="drtai-consent-head">
			<p class="drtai-eyebrow"><?php esc_html_e( 'Welcome to DrTalks AI', 'drtalks-ai' ); ?></p>
			<h1 class="drtai-h1"><?php esc_html_e( 'Before You Start', 'drtalks-ai' ); ?></h1>
			<p class="drtai-lead"><?php esc_html_e( 'One quick question before setup. Choose an option to continue.', 'drtalks-ai' ); ?></p>
		</header>

		<form class="drtai-card drtai-consent" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="drtalks_ai_share" />
			<?php wp_nonce_field( 'drtalks_ai_share' ); ?>
			<div class="drtai-consent-body">
				<div class="drtai-consent-intro">
					<span class="drtai-consent-icon" aria-hidden="true"></span>
					<div>
						<h2 class="drtai-h2"><?php esc_html_e( 'Help Us Support Your Site', 'drtalks-ai' ); ?></h2>
						<p class="drtai-lead"><?php esc_html_e( 'Can DrTalks AI share a few details about your site with DrTalks? It tells us which versions are in use, so we can fix problems faster.', 'drtalks-ai' ); ?></p>
					</div>
				</div>
				<div class="drtai-two">
					<div class="drtai-consent-box">
						<p class="drtai-eyebrow"><?php esc_html_e( 'What we get', 'drtalks-ai' ); ?></p>
						<ul class="drtai-consent-list drtai-consent-list--yes">
							<?php foreach ( $lists['sent'] as $item ) : ?>
							<li><?php echo esc_html( $item ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
					<div class="drtai-consent-box">
						<p class="drtai-eyebrow"><?php esc_html_e( 'What we never get', 'drtalks-ai' ); ?></p>
						<ul class="drtai-consent-list drtai-consent-list--no">
							<?php foreach ( $lists['never'] as $item ) : ?>
							<li><?php echo esc_html( $item ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>
				<p class="drtai-cap">
					<?php esc_html_e( 'Nothing is sent unless you choose Share. You can change this anytime on this settings page.', 'drtalks-ai' ); ?>
					<a href="https://drtalks.com/privacy-policy" target="_blank" rel="noopener"><?php esc_html_e( 'DrTalks privacy policy', 'drtalks-ai' ); ?></a>
				</p>
			</div>
			<div class="drtai-consent-foot">
				<button type="submit" name="share" value="yes" class="drtai-btn drtai-btn--pri"><?php esc_html_e( 'Share and continue', 'drtalks-ai' ); ?></button>
				<button type="submit" name="share" value="no" class="drtai-btn"><?php esc_html_e( 'Skip', 'drtalks-ai' ); ?></button>
				<p class="drtai-cap drtai-consent-next"><?php esc_html_e( 'Either choice takes you to setup. Next: connect your DrTalks AI account.', 'drtalks-ai' ); ?></p>
			</div>
		</form>
	</div>
	<?php
}

/**
 * The Sharing card in the side column, to change the first-screen answer.
 */
function drtalks_ai_share_card() {
	$sharing = 'yes' === get_option( DRTALKS_AI_SHARE_OPTION );
	?>
	<section class="drtai-card drtai-card--side">
		<form class="drtai-stack drtai-stack--tight" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="drtalks_ai_share" />
			<?php wp_nonce_field( 'drtalks_ai_share' ); ?>
			<h2 class="drtai-h3"><?php esc_html_e( 'Sharing', 'drtalks-ai' ); ?></h2>
			<div class="drtai-switchrow">
				<div>
					<label class="drtai-label" for="drtalks_share_versions"><?php esc_html_e( 'Share plugin and site version with DrTalks', 'drtalks-ai' ); ?></label>
					<p class="drtai-cap">
						<?php esc_html_e( 'Sends your site address and your plugin, WordPress and PHP versions, so we know which versions are in use. No content, visitor or customer data.', 'drtalks-ai' ); ?>
						<a href="https://drtalks.com/privacy-policy" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'drtalks-ai' ); ?></a>
					</p>
				</div>
				<input type="checkbox" role="switch" id="drtalks_share_versions" name="share" value="yes" <?php checked( $sharing, true ); ?> />
			</div>
			<div><button type="submit" class="drtai-btn"><?php esc_html_e( 'Save sharing choice', 'drtalks-ai' ); ?></button></div>
		</form>
	</section>
	<?php
}
