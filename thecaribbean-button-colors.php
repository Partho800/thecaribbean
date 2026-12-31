<?php
/**
 * Plugin Name: The Addon
 * Description: Customizes site branding (#13266E), white scrolled header & page background, listing sq ft sync, and powers the Explorer+ Voucher Redemption, Dynamic QR Card, Guru Points, and Merchant Payouts system.
 * Version: 2.3.0
 * Author: Raju
 * Author URI: https://pnscodebd.vercel.app/
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues custom button color styles after theme and Elementor stylesheets.
 */
function thecaribbean_enqueue_button_colors() {
	$css_rel_path = 'assets/css/button-colors.css';
	$css_abs_path = plugin_dir_path( __FILE__ ) . $css_rel_path;
	$version      = file_exists( $css_abs_path ) ? (string) filemtime( $css_abs_path ) : '1.0.0';

	wp_enqueue_style(
		'thecaribbean-button-colors',
		plugin_dir_url( __FILE__ ) . $css_rel_path,
		array(),
		$version
	);

	$sharp_rel = 'assets/css/sharp-corners.css';
	$sharp_abs = plugin_dir_path( __FILE__ ) . $sharp_rel;
	$sharp_ver = file_exists( $sharp_abs ) ? (string) filemtime( $sharp_abs ) : '1.0.0';
	wp_enqueue_style(
		'thecaribbean-sharp-corners',
		plugin_dir_url( __FILE__ ) . $sharp_rel,
		array( 'thecaribbean-button-colors' ),
		$sharp_ver
	);

	$ed_rel = 'assets/css/editorial-design.css';
	$ed_abs = plugin_dir_path( __FILE__ ) . $ed_rel;
	$ed_ver = file_exists( $ed_abs ) ? (string) filemtime( $ed_abs ) : '1.0.0';
	wp_enqueue_style(
		'thecaribbean-editorial-design',
		plugin_dir_url( __FILE__ ) . $ed_rel,
		array( 'thecaribbean-sharp-corners' ),
		$ed_ver
	);

	if ( is_front_page() ) {
		$home_rel = 'assets/css/home-spacing.css';
		$home_abs = plugin_dir_path( __FILE__ ) . $home_rel;
		$home_ver = file_exists( $home_abs ) ? (string) filemtime( $home_abs ) : '1.0.0';
		wp_enqueue_style(
			'thecaribbean-home-spacing',
			plugin_dir_url( __FILE__ ) . $home_rel,
			array( 'thecaribbean-button-colors' ),
			$home_ver
		);

		$mobile_rel = 'assets/css/mobile-home.css';
		$mobile_abs = plugin_dir_path( __FILE__ ) . $mobile_rel;
		$mobile_ver = file_exists( $mobile_abs ) ? (string) filemtime( $mobile_abs ) : '1.0.0';
		wp_enqueue_style(
			'thecaribbean-mobile-home',
			plugin_dir_url( __FILE__ ) . $mobile_rel,
			array( 'thecaribbean-button-colors' ),
			$mobile_ver,
			'(max-width: 767px)'
		);
	}
}
add_action( 'wp_enqueue_scripts', 'thecaribbean_enqueue_button_colors', PHP_INT_MAX );

/**
 * Overrides the theme's dynamic brand color option on the frontend.
 *
 * @return string
 */
function thecaribbean_override_brand_color() {
	return '#13266E';
}
if ( ! is_admin() ) {
	add_filter( 'option_options_general_brand_color', 'thecaribbean_override_brand_color' );
	add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
	add_filter( 'body_class', function ( $classes ) {
		if ( is_page( 'home-page' ) ) {
			$classes[] = 'guru-transparent-header';
		}
		return $classes;
	} );
}

/**
 * Recursively replaces `m2` area unit placeholders with `sq ft` in listing type single-page options.
 *
 * @param mixed $data Serialized/unserialized metadata value.
 * @return mixed
 */
function thecaribbean_replace_m2_with_sqft( $data ) {
	if ( is_string( $data ) ) {
		return str_replace(
			array( '[[field]] m2', '[[area]] m2' ),
			array( '[[field]] sq ft', '[[area]] sq ft' ),
			$data
		);
	}

	if ( is_array( $data ) ) {
		foreach ( $data as $key => $value ) {
			$data[ $key ] = thecaribbean_replace_m2_with_sqft( $value );
		}
	}

	return $data;
}

/**
 * Syncs detail page Area unit with the preview card (`sq ft`) when the listing type card uses `sq ft`.
 *
 * @param mixed  $value     Short-circuit value.
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key.
 * @param bool   $single    Whether a single value was requested.
 * @return mixed
 */
function thecaribbean_sync_area_unit_to_sqft( $value, $object_id, $meta_key, $single ) {
	if ( 'case27_listing_type_single_page_options' !== $meta_key || is_admin() ) {
		return $value;
	}

	remove_filter( 'get_post_metadata', 'thecaribbean_sync_area_unit_to_sqft', 10 );
	$raw_options = get_post_meta( $object_id, 'case27_listing_type_single_page_options', true );
	add_filter( 'get_post_metadata', 'thecaribbean_sync_area_unit_to_sqft', 10, 4 );

	if ( empty( $raw_options ) ) {
		return $value;
	}

	$result_template = get_post_meta( $object_id, 'case27_listing_type_result_template', true );
	$has_sqft        = ! empty( $result_template ) && false !== strpos( wp_json_encode( $result_template ), 'sq ft' );

	if ( is_string( $raw_options ) && is_serialized( $raw_options ) ) {
		$unserialized = @unserialize( $raw_options );
		if ( false === $unserialized ) {
			return $value;
		}
		if ( $has_sqft ) {
			$unserialized = thecaribbean_replace_m2_with_sqft( $unserialized );
		}
		$unserialized = Guru_Engine_Frontend::inject_vouchers_tab( $unserialized );
		return array( serialize( $unserialized ) );
	}

	if ( $has_sqft ) {
		$raw_options = thecaribbean_replace_m2_with_sqft( $raw_options );
	}
	$raw_options = Guru_Engine_Frontend::inject_vouchers_tab( $raw_options );

	return array( $raw_options );
}
add_filter( 'get_post_metadata', 'thecaribbean_sync_area_unit_to_sqft', 10, 4 );

/**
 * Ensures Jobs listings render with a cover-image preview card like other homepage cards,
 * falling back to gallery/logo dynamically when no separate cover image is set.
 *
 * @param mixed  $value     Short-circuit value.
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key.
 * @param bool   $single    Whether a single value was requested.
 * @return mixed
 */
function thecaribbean_jobs_card_cover_template( $value, $object_id, $meta_key, $single ) {
	if ( is_admin() || 'case27_listing_type_result_template' !== $meta_key ) {
		return $value;
	}

	remove_filter( 'get_post_metadata', 'thecaribbean_jobs_card_cover_template', 10 );
	$raw = get_post_meta( $object_id, 'case27_listing_type_result_template', true );
	add_filter( 'get_post_metadata', 'thecaribbean_jobs_card_cover_template', 10, 4 );

	if ( empty( $raw ) ) {
		return $value;
	}

	$is_ser = is_string( $raw ) && is_serialized( $raw );
	$data   = $is_ser ? @unserialize( $raw ) : $raw;
	if ( is_array( $data ) && isset( $data['template'] ) && 'list-view' === $data['template'] ) {
		$data['template'] = 'default';
		return array( $is_ser ? serialize( $data ) : $data );
	}

	return $value;
}
add_filter( 'get_post_metadata', 'thecaribbean_jobs_card_cover_template', 10, 4 );

/**
 * Provides dynamic cover image fallback (gallery/logo) for listings without a separate cover image.
 *
 * @param string                    $cover   Default cover URL.
 * @param \MyListing\Src\Listing    $listing Listing object.
 * @return string
 */
function thecaribbean_default_listing_cover_fallback( $cover, $listing ) {
	if ( ! empty( $cover ) || ! is_object( $listing ) ) {
		return $cover;
	}
	$gallery = $listing->get_field( 'gallery' );
	if ( ! empty( $gallery ) && is_array( $gallery ) ) {
		$first = reset( $gallery );
		if ( ! empty( $first ) ) {
			return is_string( $first ) ? $first : '';
		}
	}
	$logo = method_exists( $listing, 'get_logo' ) ? $listing->get_logo( 'large' ) : '';
	return $logo ?: $cover;
}
add_filter( 'mylisting\listing\get_cover_image\default', 'thecaribbean_default_listing_cover_fallback', 10, 2 );

/**
 * Clears cached MyListing listing_feed transients once so live sites pick up the Jobs cover-card layout.
 */
add_action( 'init', function () {
	if ( get_option( 'thecaribbean_jobs_cache_flushed_v1' ) ) {
		return;
	}
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_listing\_feed\_%' OR option_name LIKE '\_transient\_timeout\_listing\_feed\_%'" );
	update_option( 'thecaribbean_jobs_cache_flushed_v1', '1', false );
} );

// Load Guru Engine modules.
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-db.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-roles.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-rest.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-woocommerce.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-frontend.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-rewards.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-islands.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-magazine.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-guru-trips.php';

Guru_Engine_DB::init();
Guru_Engine_Roles::init();
Guru_Engine_Admin::init();
Guru_Engine_REST::init();
Guru_Engine_WooCommerce::init();
Guru_Engine_Frontend::init();
Guru_Engine_Rewards::init();
Guru_Engine_Islands::init();
Guru_Engine_Magazine::init();
Guru_Engine_Trips::init();

register_activation_hook( __FILE__, function () {
	Guru_Engine_DB::create_tables();
	Guru_Engine_Roles::register_roles_and_endpoints();
	Guru_Engine_WooCommerce::register_account_endpoint();
	Guru_Engine_WooCommerce::ensure_explorer_product();
	Guru_Engine_Islands::register_post_type();
	Guru_Engine_Magazine::ensure_magazine_categories();
	flush_rewrite_rules();
} );
