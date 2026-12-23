<?php
/**
 * Guru Engine WooCommerce Integration: Membership Activation, Order Points & My Account Tab.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_WooCommerce {

	/**
	 * Registers WooCommerce hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_account_endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'ensure_explorer_product' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'intercept_seeker_plus_registration' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_direct_checkout_redirect' ) );
		add_action( 'template_redirect', array( __CLASS__, 'auto_login_on_order_received' ), 20 );
		add_filter( 'pre_option_woocommerce_enable_guest_checkout', array( __CLASS__, 'allow_guest_checkout_for_pending' ) );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'prefill_checkout_from_pending' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'attach_pending_reg_to_order' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_account_menu_item' ) );
		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'add_mylisting_user_menu_item' ), 10, 2 );
		add_action( 'woocommerce_account_explorer-card_endpoint', array( __CLASS__, 'render_account_card_tab' ) );

		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'handle_order_completed' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'handle_order_completed' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'handle_order_completed' ) );

		add_filter( 'body_class', array( __CLASS__, 'add_checkout_body_class' ) );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'filter_seeker_plus_checkout_fields' ) );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'filter_order_button_text' ) );
		add_action( 'woocommerce_checkout_before_customer_details', array( __CLASS__, 'render_checkout_editorial_header' ), 5 );
		add_action( 'woocommerce_checkout_before_order_review', array( __CLASS__, 'render_navy_membership_summary' ), 5 );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render_checkout_terms_checkbox' ), 10 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_checkout_terms' ) );

		add_action( 'wp_ajax_guru_apply_key_to_checkout', array( __CLASS__, 'ajax_apply_key_to_checkout' ) );
		add_action( 'wp_ajax_guru_remove_applied_key', array( __CLASS__, 'ajax_remove_applied_key' ) );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_key_to_cart_fees' ), 20 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'render_checkout_applied_key_notice' ), 5 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'consume_applied_key_on_order' ), 20 );
	}

	/**
	 * Registers explorer-card in WooCommerce query vars.
	 *
	 * @param array $vars WooCommerce query vars.
	 * @return array
	 */
	public static function add_query_vars( $vars ) {
		$vars['explorer-card'] = 'explorer-card';
		return $vars;
	}

	/**
	 * Injects Explorer+ Card link into My Listing's custom mylisting-user-menu nav menu.
	 *
	 * @param string   $items Menu HTML.
	 * @param stdClass $args  Menu args.
	 * @return string
	 */
	public static function add_mylisting_user_menu_item( $items, $args ) {
		if ( empty( $args->theme_location ) || 'mylisting-user-menu' !== $args->theme_location ) {
			return $items;
		}
		if ( false !== strpos( $items, 'explorer-card' ) ) {
			return $items;
		}

		$url        = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'explorer-card' ) : home_url( '/my-account-2/explorer-card/' );
		$is_current = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'explorer-card' );
		$cls        = 'menu-item' . ( $is_current ? ' current-menu-item' : '' );
		$new_item   = '<li class="' . esc_attr( $cls ) . '"><a href="' . esc_url( $url ) . '"><i class="mi card_membership"></i> Blue Card</a></li>';

		$updated = preg_replace(
			'/(<li\b[^>]*>(?:(?!<\/li>).)*(?:customer-logout|Logout)<\/a><\/li>)/is',
			$new_item . '$1',
			$items,
			1,
			$count
		);

		return ( $count > 0 && null !== $updated ) ? $updated : ( $items . $new_item );
	}

	/**
	 * Renders role-appropriate overview directly on the My Account Dashboard tab.
	 */
	public static function render_dashboard_card_widget() {
		$user_id = get_current_user_id();
		$tier    = class_exists( 'Guru_Engine_Roles' ) ? Guru_Engine_Roles::get_user_tier( $user_id ) : 'seeker';

		if ( 'guru_partner' === $tier ) {
			echo '<div style="margin-top:20px; padding:20px; border:1px solid #e2e8f0; background:#ffffff;">';
			echo '<h3 style="margin:0 0 8px; color:#13266E;">Guru Partner / Business Dashboard</h3>';
			echo '<p style="margin:0;">Manage your approved listings, view Marketing Tools &amp; Analytics, and verify Seeker + Keys Redemptions from the navigation tabs above.</p>';
			echo '</div>';
			return;
		}

		if ( 'seeker' === $tier && ! current_user_can( 'manage_options' ) ) {
			echo '<div style="margin-top:20px; padding:20px; border:1px solid #e2e8f0; background:#ffffff;">';
			echo '<p style="margin:0 0 12px;">Current Account Type: <strong>Seeker (Free)</strong></p>';
			echo '<a href="' . esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ) . '" class="buttons button-2" style="background:#13266E; color:#ffffff;">Switch To: Seeker + (US$199/yr)</a>';
			echo '</div>';
			return;
		}

		echo '<div style="margin-top:20px;">' . do_shortcode( '[guru_member_card]' ) . '</div>';
	}

	/**
	 * Ensures an Explorer+ Annual Membership ($199) WooCommerce product exists and returns its ID.
	 *
	 * @return int
	 */
	public static function ensure_explorer_product() {
		$product_id = (int) get_option( 'guru_explorer_product_id', 0 );
		if ( $product_id > 0 && 'product' === get_post_type( $product_id ) && 'publish' === get_post_status( $product_id ) ) {
			if ( 'Explorer+ Annual Membership' === get_the_title( $product_id ) ) {
				wp_update_post( array( 'ID' => $product_id, 'post_title' => 'Seeker + Annual Membership' ) );
			}
			return $product_id;
		}

		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			return 0;
		}

		$product = new WC_Product_Simple();
		$product->set_name( 'Seeker + Annual Membership' );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_regular_price( '199.00' );
		$product->set_price( '199.00' );
		$product->set_virtual( true );
		$product->set_sold_individually( true );
		$product->set_description( 'Annual Seeker + membership (US$199/year) unlocking exclusive Keys, curated privileges, your Seeker + Blue Card, and Guru Points.' );

		$new_id = $product->save();
		if ( $new_id > 0 ) {
			update_option( 'guru_explorer_product_id', $new_id );
		}

		return (int) $new_id;
	}

	/**
	 * Adds the Explorer+ product to cart and redirects directly to Checkout when ?guru_upgrade=1 is visited.
	 */
	public static function handle_direct_checkout_redirect() {
		if ( empty( $_GET['guru_upgrade'] ) || '1' !== $_GET['guru_upgrade'] ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_get_checkout_url' ) ) {
			return;
		}

		// Section 3.3: Guru Partner cannot upgrade to Seeker Plus on the same email (Admin exempt).
		if ( is_user_logged_in() && ! current_user_can( 'manage_options' ) && class_exists( 'Guru_Engine_Roles' ) && 'guru_partner' === Guru_Engine_Roles::get_user_tier( get_current_user_id() ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( 'Guru Partner accounts cannot become Seeker Plus on the same email address. Please create a separate account using a different email address.', 'error' );
			}
			$redirect = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
			wp_safe_redirect( $redirect );
			exit;
		}

		$product_id = self::ensure_explorer_product();
		if ( $product_id <= 0 ) {
			return;
		}

		if ( null === WC()->cart ) {
			wc_load_cart();
		}

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product_id, 1 );

		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Auto-logs in the newly created Seeker+ customer when viewing their order-received page.
	 */
	public static function auto_login_on_order_received() {
		if ( is_user_logged_in() || ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return;
		}
		$order_id = absint( get_query_var( 'order-received' ) );
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		if ( ! $order_id || '' === $key ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) ) {
			return;
		}
		$user_id = (int) $order->get_user_id();
		if ( $user_id > 0 && ( $order->has_status( array( 'processing', 'completed' ) ) || $order->get_meta( '_guru_membership_activated' ) ) ) {
			if ( function_exists( 'wc_set_customer_auth_cookie' ) ) {
				wc_set_customer_auth_cookie( $user_id );
				wp_set_current_user( $user_id );
			}
		}
	}

	/**
	 * Registers the /my-account/explorer-card/ rewrite endpoint.
	 */
	public static function register_account_endpoint() {
		add_rewrite_endpoint( 'explorer-card', EP_ROOT | EP_PAGES );
	}

	/**
	 * Adds Explorer+ Card item to WooCommerce My Account navigation.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	public static function add_account_menu_item( $items ) {
		$new_items = array();
		foreach ( $items as $key => $label ) {
			$new_items[ $key ] = $label;
			if ( 'dashboard' === $key ) {
				$new_items['explorer-card'] = __( 'Blue Card', 'thecaribbean-addon' );
			}
		}
		if ( ! isset( $new_items['explorer-card'] ) ) {
			$new_items['explorer-card'] = __( 'Blue Card', 'thecaribbean-addon' );
		}
		return $new_items;
	}

	/**
	 * Renders the Explorer+ Digital QR Card & Points tab in My Account.
	 */
	public static function render_account_card_tab() {
		echo do_shortcode( '[guru_member_card]' );
	}

	/**
	 * Handles Explorer+ membership activation and Guru Points accrual on completed WooCommerce orders.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public static function handle_order_completed( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$user_id = (int) $order->get_user_id();
		if ( $user_id <= 0 ) {
			$token = (string) $order->get_meta( '_guru_pending_reg_token' );
			if ( $token ) {
				$pending = get_transient( 'guru_reg_' . $token );
				if ( is_array( $pending ) && ! empty( $pending['email'] ) ) {
					$existing = get_user_by( 'email', $pending['email'] );
					if ( $existing ) {
						$user_id = (int) $existing->ID;
					} else {
						$base_user = sanitize_user( current( explode( '@', $pending['email'] ) ), true );
						if ( empty( $base_user ) ) {
							$base_user = 'seeker';
						}
						$username = $base_user;
						if ( username_exists( $username ) ) {
							$username = $base_user . wp_rand( 100, 9999 );
						}
						$new_uid = wp_create_user( $username, $pending['password'], $pending['email'] );
						if ( ! is_wp_error( $new_uid ) && $new_uid > 0 ) {
							$user_id   = (int) $new_uid;
							$full_name = trim( $pending['first_name'] . ' ' . $pending['last_name'] );
							wp_update_user(
								array(
									'ID'           => $user_id,
									'first_name'   => $pending['first_name'],
									'last_name'    => $pending['last_name'],
									'display_name' => $full_name ?: $username,
									'role'         => 'seeker_plus',
								)
							);
							if ( ! empty( $pending['phone_whatsapp'] ) ) {
								update_user_meta( $user_id, '_guru_phone_whatsapp', sanitize_text_field( $pending['phone_whatsapp'] ) );
								update_user_meta( $user_id, 'billing_phone', sanitize_text_field( $pending['phone_whatsapp'] ) );
							}
							if ( ! empty( $pending['social_profiles'] ) ) {
								update_user_meta( $user_id, '_guru_social_profiles', sanitize_text_field( $pending['social_profiles'] ) );
							}
							if ( ! is_user_logged_in() && function_exists( 'wc_set_customer_auth_cookie' ) ) {
								wc_set_customer_auth_cookie( $user_id );
							}
						}
					}
					if ( $user_id > 0 ) {
						$order->set_customer_id( $user_id );
						$order->save();
						delete_transient( 'guru_reg_' . $token );
						if ( function_exists( 'WC' ) && WC()->session ) {
							WC()->session->set( 'guru_pending_seeker_plus', null );
						}
					}
				}
			}
		}

		if ( $user_id <= 0 ) {
			return;
		}

		// 1. Activate Explorer+ membership if the configured membership product was purchased.
		$membership_product_id = (int) get_option( 'guru_explorer_product_id', 0 );
		if ( $membership_product_id > 0 && ! $order->get_meta( '_guru_membership_activated' ) ) {
			$is_partner = ! user_can( $user_id, 'manage_options' ) && class_exists( 'Guru_Engine_Roles' ) && 'guru_partner' === Guru_Engine_Roles::get_user_tier( $user_id );
			if ( ! $is_partner ) {
				foreach ( $order->get_items() as $item ) {
					if ( (int) $item->get_product_id() === $membership_product_id ) {
						update_user_meta( $user_id, '_guru_explorer_status', 'active' );
						update_user_meta( $user_id, '_guru_subscription_expiry', gmdate( 'Y-m-d H:i:s', strtotime( '+1 year' ) ) );
						if ( ! get_user_meta( $user_id, '_guru_card_code', true ) ) {
							update_user_meta( $user_id, '_guru_card_code', Guru_Engine_DB::generate_unique_card_code() );
						}
						if ( ! get_user_meta( $user_id, '_guru_card_status', true ) ) {
							update_user_meta( $user_id, '_guru_card_status', 'active' );
						}
						if ( ! user_can( $user_id, 'manage_options' ) ) {
							$u = new WP_User( $user_id );
							$u->set_role( 'seeker_plus' );
						}
						$order->update_meta_data( '_guru_membership_activated', '1' );
						$order->save();
						break;
					}
				}
			}
		}

		// 2. Award 1 Guru Point per $10 USD spent for active Explorer+ members (idempotent).
		if ( $order->get_meta( '_guru_points_awarded_order' ) ) {
			return;
		}

		$status = Guru_Engine_DB::get_member_status( $user_id );
		if ( ! $status['valid'] ) {
			return;
		}

		$points = (int) floor( (float) $order->get_total() / 10 );
		if ( $points > 0 ) {
			$cur_bal  = (int) get_user_meta( $user_id, '_guru_points_balance', true );
			$cur_life = (int) get_user_meta( $user_id, '_guru_points_lifetime', true );
			update_user_meta( $user_id, '_guru_points_balance', $cur_bal + $points );
			update_user_meta( $user_id, '_guru_points_lifetime', $cur_life + $points );
		}

		$order->update_meta_data( '_guru_points_awarded_order', (string) $points );
		$order->save();
	}

	/**
	 * Intercepts Seeker+ registration before WooCommerce creates a user,
	 * stores pending details in session, and redirects directly to Checkout.
	 */
	public static function intercept_seeker_plus_registration() {
		if ( ! isset( $_POST['register'], $_POST['guru_register_tier'] ) ) {
			return;
		}
		if ( 'seeker_plus' !== sanitize_key( wp_unslash( $_POST['guru_register_tier'] ) ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_get_checkout_url' ) ) {
			return;
		}

		// Section 3.3: Guru Partner cannot upgrade to Seeker Plus on the same email (Admin exempt).
		if ( is_user_logged_in() && ! current_user_can( 'manage_options' ) && class_exists( 'Guru_Engine_Roles' ) && 'guru_partner' === Guru_Engine_Roles::get_user_tier( get_current_user_id() ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( 'Guru Partner accounts cannot become Seeker Plus on the same email address. Please create a separate account using a different email address.', 'error' );
			}
			$redirect = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
			wp_safe_redirect( $redirect );
			exit;
		}

		$nonce_val = isset( $_POST['woocommerce-register-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-register-nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce_val, 'woocommerce-register' ) ) {
			return;
		}

		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$first_name = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$password   = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';

		if ( empty( $_POST['guru_agree_terms'] ) ) {
			unset( $_POST['register'] );
			wc_add_notice( 'Please agree to the terms and the privacy policy to continue.', 'error' );
			return;
		}
		if ( ! is_email( $email ) ) {
			unset( $_POST['register'] );
			wc_add_notice( 'Please provide a valid email address.', 'error' );
			return;
		}
		if ( email_exists( $email ) ) {
			unset( $_POST['register'] );
			wc_add_notice( 'An account is already registered with your email address. Please log in.', 'error' );
			return;
		}
		if ( '' === $password ) {
			unset( $_POST['register'] );
			wc_add_notice( 'Please enter an account password.', 'error' );
			return;
		}

		$product_id = self::ensure_explorer_product();
		if ( $product_id <= 0 ) {
			return;
		}

		$phone_wa   = isset( $_POST['guru_phone_whatsapp'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_phone_whatsapp'] ) ) : '';
		$social     = isset( $_POST['guru_social_profiles'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_social_profiles'] ) ) : '';

		if ( null === WC()->session ) {
			WC()->initialize_session();
		}
		WC()->session->set_customer_session_cookie( true );
		WC()->session->set(
			'guru_pending_seeker_plus',
			array(
				'first_name'      => $first_name,
				'last_name'       => $last_name,
				'email'           => $email,
				'password'        => $password,
				'phone_whatsapp'  => $phone_wa,
				'social_profiles' => $social,
			)
		);

		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product_id, 1 );

		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Enables guest checkout when a pending Seeker+ registration is in session.
	 *
	 * @param mixed $val Option value.
	 * @return string
	 */
	public static function allow_guest_checkout_for_pending( $val ) {
		if ( function_exists( 'WC' ) && WC()->session && WC()->session->get( 'guru_pending_seeker_plus' ) ) {
			return 'yes';
		}
		return $val;
	}

	/**
	 * Pre-fills Checkout billing fields from pending Seeker+ registration.
	 *
	 * @param mixed  $value Current field value.
	 * @param string $input Field key.
	 * @return mixed
	 */
	public static function prefill_checkout_from_pending( $value, $input ) {
		if ( ! empty( $value ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return $value;
		}
		$pending = WC()->session->get( 'guru_pending_seeker_plus' );
		if ( ! is_array( $pending ) ) {
			return $value;
		}
		$map = array(
			'billing_first_name' => 'first_name',
			'billing_last_name'  => 'last_name',
			'billing_email'      => 'email',
		);
		if ( isset( $map[ $input ] ) && ! empty( $pending[ $map[ $input ] ] ) ) {
			return $pending[ $map[ $input ] ];
		}
		return $value;
	}

	/**
	 * Attaches pending Seeker+ registration token to the WooCommerce order
	 * so the user account is created only upon payment completion.
	 *
	 * @param WC_Order $order WooCommerce order.
	 */
	public static function attach_pending_reg_to_order( $order ) {
		if ( ! $order || $order->get_user_id() > 0 || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$pending = WC()->session->get( 'guru_pending_seeker_plus' );
		if ( is_array( $pending ) && ! empty( $pending['email'] ) ) {
			$token = wp_generate_password( 20, false, false );
			set_transient( 'guru_reg_' . $token, $pending, 2 * HOUR_IN_SECONDS );
			$order->update_meta_data( '_guru_pending_reg_token', $token );
			$order->save();
		}
	}

	/**
	 * Checks whether the current WooCommerce Checkout is for Seeker+ membership.
	 *
	 * @return bool
	 */
	public static function is_seeker_plus_checkout() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) ) {
			return false;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		$membership_id = (int) get_option( 'guru_explorer_product_id', 0 );
		if ( $membership_id <= 0 ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === $membership_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds body class for Seeker+ editorial checkout styling.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function add_checkout_body_class( $classes ) {
		if ( self::is_seeker_plus_checkout() ) {
			$classes[] = 'guru-seeker-plus-checkout';
		}
		return $classes;
	}

	/**
	 * Simplifies Checkout fields to First Name, Last Name, Email & Country for Seeker+ membership.
	 *
	 * @param array $fields Checkout fields.
	 * @return array
	 */
	public static function filter_seeker_plus_checkout_fields( $fields ) {
		if ( ! self::is_seeker_plus_checkout() ) {
			return $fields;
		}

		$keep_billing = array( 'billing_first_name', 'billing_last_name', 'billing_email', 'billing_country' );
		if ( isset( $fields['billing'] ) ) {
			foreach ( $fields['billing'] as $key => $cfg ) {
				if ( ! in_array( $key, $keep_billing, true ) ) {
					unset( $fields['billing'][ $key ] );
				}
			}
		}
		unset( $fields['order']['order_comments'] );
		return $fields;
	}

	/**
	 * Sets editorial order button text on Seeker+ checkout.
	 *
	 * @param string $text Default button text.
	 * @return string
	 */
	public static function filter_order_button_text( $text ) {
		if ( self::is_seeker_plus_checkout() ) {
			return 'Join Seeker+ · US$199';
		}
		return $text;
	}

	/**
	 * Renders "SEEKER+ / Join Seeker+" header above checkout form.
	 */
	public static function render_checkout_editorial_header() {
		if ( ! self::is_seeker_plus_checkout() ) {
			return;
		}
		echo '<div class="guru-ed-checkout-head">';
		echo '<div class="guru-ed-eyebrow">Seeker+</div>';
		echo '<h1 class="guru-ed-title" style="font-size:34px; margin-bottom:20px;">Join Seeker+</h1>';
		echo '</div>';
		echo '<style id="guru-seeker-plus-checkout-fix">
			body.guru-seeker-plus-checkout .ts-billing-details.element,
			body.guru-seeker-plus-checkout #customer_details,
			body.guru-seeker-plus-checkout #customer_details > .col-1,
			body.guru-seeker-plus-checkout #customer_details .woocommerce-billing-fields,
			body.guru-seeker-plus-checkout #customer_details .woocommerce-billing-fields__field-wrapper {
				display: block !important;
				width: 100% !important;
				max-width: 100% !important;
				min-width: 100% !important;
				float: none !important;
				flex: 1 1 100% !important;
				margin: 0 !important;
				padding: 0 !important;
				box-shadow: none !important;
				background: transparent !important;
				border: none !important;
				box-sizing: border-box !important;
			}
			body.guru-seeker-plus-checkout .ts-billing-details.element {
				grid-column: 1 !important;
				grid-row: 2 !important;
			}
			body.guru-seeker-plus-checkout #customer_details .woocommerce-billing-fields__field-wrapper {
				display: flex !important;
				flex-wrap: wrap !important;
				gap: 0 20px !important;
			}
		</style>';
	}

	/**
	 * Renders the navy "YOUR MEMBERSHIP / Seeker+" summary card in the right checkout column.
	 */
	public static function render_navy_membership_summary() {
		if ( ! self::is_seeker_plus_checkout() ) {
			return;
		}
		?>
		<div class="guru-checkout-navy-card">
			<div class="guru-ed-eyebrow" style="color:#bfdbfe;">Your Membership</div>
			<h3>Seeker+</h3>
			<p class="guru-chk-sub">12 months from activation</p>
			<ul class="guru-chk-perks">
				<li>Keys at Guru Partners</li>
				<li>Guru Points</li>
				<li>The Seeker+ Blue Card</li>
				<li>Direct messages with Guru Partners</li>
			</ul>
			<div class="guru-chk-total">
				<span>Total</span>
				<strong>US$199</strong>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders required Seeker+ Terms & Privacy checkbox above Place Order button.
	 */
	public static function render_checkout_terms_checkbox() {
		if ( ! self::is_seeker_plus_checkout() ) {
			return;
		}
		?>
		<label class="guru-chk-terms" style="display:flex; align-items:center; gap:10px; margin:16px 0 18px; font-size:13px; color:#475569; cursor:pointer;">
			<input type="checkbox" name="guru_checkout_terms" value="1" required style="width:16px; height:16px; margin:0; accent-color:#13266E; flex-shrink:0;" />
			<span>I agree to the terms of Seeker+ and the privacy policy.</span>
		</label>
		<?php
	}

	/**
	 * Server-side validation for Seeker+ checkout terms checkbox.
	 */
	public static function validate_checkout_terms() {
		if ( self::is_seeker_plus_checkout() && empty( $_POST['guru_checkout_terms'] ) ) {
			wc_add_notice( 'Please agree to the terms of Seeker+ and the privacy policy.', 'error' );
		}
	}

	/**
	 * AJAX handler: applies a Seeker+ Key to the member's checkout session.
	 */
	public static function ajax_apply_key_to_checkout() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in first.' ), 401 );
		}
		check_ajax_referer( 'guru_apply_key_nonce', 'nonce' );

		$user_id = get_current_user_id();
		$status  = Guru_Engine_DB::get_member_status( $user_id );
		if ( empty( $status['valid'] ) ) {
			wp_send_json_error( array( 'message' => 'Seeker+ membership is required.' ), 403 );
		}

		$value_usd  = isset( $_POST['value_usd'] ) ? round( (float) $_POST['value_usd'], 2 ) : 0;
		$scope      = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'global';
		$index      = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
		$listing_id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;

		if ( $value_usd <= 0 ) {
			wp_send_json_error( array( 'message' => 'Invalid Key value.' ), 400 );
		}

		// Enforce 1 redemption per user per Key card and available qty > 0.
		$card_key   = $scope . ':' . ( 'global' === $scope ? 0 : $listing_id ) . ':' . $index;
		$used_cards = get_user_meta( $user_id, '_guru_used_key_cards', true );
		if ( ! is_array( $used_cards ) ) {
			$used_cards = array();
		}
		if ( in_array( $card_key, $used_cards, true ) ) {
			wp_send_json_error( array( 'message' => 'You have already redeemed this Key.' ), 400 );
		}

		if ( 'global' === $scope ) {
			$global_keys = get_option( 'guru_global_keys_tiers', array() );
			if ( ! is_array( $global_keys ) || ! isset( $global_keys[ $index ] ) || (int) $global_keys[ $index ]['qty'] <= 0 ) {
				wp_send_json_error( array( 'message' => 'This Key is fully redeemed.' ), 400 );
			}
			$global_keys[ $index ]['qty'] = (int) $global_keys[ $index ]['qty'] - 1;
			update_option( 'guru_global_keys_tiers', $global_keys );
		} elseif ( 'listing' === $scope && $listing_id > 0 ) {
			$tiers = get_post_meta( $listing_id, '_guru_keys_tiers', true );
			if ( ! is_array( $tiers ) || ! isset( $tiers[ $index ] ) || (int) $tiers[ $index ]['qty'] <= 0 ) {
				wp_send_json_error( array( 'message' => 'This Key is fully redeemed.' ), 400 );
			}
			$tiers[ $index ]['qty'] = (int) $tiers[ $index ]['qty'] - 1;
			update_post_meta( $listing_id, '_guru_keys_tiers', $tiers );
		}

		$used_cards[] = $card_key;
		update_user_meta( $user_id, '_guru_used_key_cards', $used_cards );

		$payload = array(
			'value_usd'  => $value_usd,
			'scope'      => $scope,
			'index'      => $index,
			'listing_id' => $listing_id,
		);
		update_user_meta( $user_id, '_guru_active_checkout_key', $payload );
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'guru_applied_key', $payload );
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					'Seeker+ Key Privilege (US$%s) applied — it will be deducted from your total at checkout.',
					number_format( $value_usd, 0 )
				),
			)
		);
	}

	/**
	 * AJAX/GET handler: removes the active Key from checkout.
	 */
	public static function ajax_remove_applied_key() {
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			$key     = get_user_meta( $user_id, '_guru_active_checkout_key', true );
			if ( is_array( $key ) && isset( $key['scope'], $key['index'] ) ) {
				$scope      = $key['scope'];
				$index      = (int) $key['index'];
				$listing_id = isset( $key['listing_id'] ) ? (int) $key['listing_id'] : 0;
				$card_key   = $scope . ':' . ( 'global' === $scope ? 0 : $listing_id ) . ':' . $index;
				$used_cards = get_user_meta( $user_id, '_guru_used_key_cards', true );
				if ( is_array( $used_cards ) && in_array( $card_key, $used_cards, true ) ) {
					$used_cards = array_values( array_diff( $used_cards, array( $card_key ) ) );
					update_user_meta( $user_id, '_guru_used_key_cards', $used_cards );
					if ( 'global' === $scope ) {
						$global_keys = get_option( 'guru_global_keys_tiers', array() );
						if ( is_array( $global_keys ) && isset( $global_keys[ $index ]['qty'] ) ) {
							$global_keys[ $index ]['qty'] = (int) $global_keys[ $index ]['qty'] + 1;
							update_option( 'guru_global_keys_tiers', $global_keys );
						}
					} elseif ( 'listing' === $scope && $listing_id > 0 ) {
						$tiers = get_post_meta( $listing_id, '_guru_keys_tiers', true );
						if ( is_array( $tiers ) && isset( $tiers[ $index ]['qty'] ) ) {
							$tiers[ $index ]['qty'] = (int) $tiers[ $index ]['qty'] + 1;
							update_post_meta( $listing_id, '_guru_keys_tiers', $tiers );
						}
					}
				}
			}
			delete_user_meta( $user_id, '_guru_active_checkout_key' );
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'guru_applied_key', null );
		}
		$redirect = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Returns the currently applied Key for the logged-in Seeker+ member.
	 *
	 * @return array|null
	 */
	private static function get_applied_key() {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		$user_id = get_current_user_id();
		$status  = Guru_Engine_DB::get_member_status( $user_id );
		if ( empty( $status['valid'] ) ) {
			return null;
		}
		$key = null;
		if ( function_exists( 'WC' ) && WC()->session ) {
			$key = WC()->session->get( 'guru_applied_key' );
		}
		if ( ! is_array( $key ) || empty( $key['value_usd'] ) ) {
			$key = get_user_meta( $user_id, '_guru_active_checkout_key', true );
		}
		if ( is_array( $key ) && ! empty( $key['value_usd'] ) && (float) $key['value_usd'] > 0 ) {
			return $key;
		}
		return null;
	}

	/**
	 * Deducts the applied Key value from WooCommerce totals using a smart non-discount label.
	 *
	 * @param WC_Cart $cart WooCommerce cart object.
	 */
	public static function apply_key_to_cart_fees( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( self::is_seeker_plus_checkout() ) {
			return;
		}
		$key = self::get_applied_key();
		if ( ! $key ) {
			return;
		}
		$val       = (float) $key['value_usd'];
		$subtotal  = (float) $cart->get_subtotal() + (float) $cart->get_shipping_total();
		$deduction = min( $val, max( 0, $subtotal ) );
		if ( $deduction <= 0 ) {
			return;
		}
		$label = sprintf( 'Seeker+ Key Privilege (US$%s)', number_format( $val, 0 ) );
		$cart->add_fee( $label, -$deduction, false );
	}

	/**
	 * Displays a concise smart notice on Checkout when a Seeker+ Key Privilege is active.
	 */
	public static function render_checkout_applied_key_notice() {
		if ( self::is_seeker_plus_checkout() ) {
			return;
		}
		$key = self::get_applied_key();
		if ( ! $key ) {
			return;
		}
		$remove_url = add_query_arg( 'action', 'guru_remove_applied_key', admin_url( 'admin-ajax.php' ) );
		?>
		<div style="border:1px solid #171D5C; background:#f8fafc; color:#171D5C; padding:12px 16px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; gap:12px; font-size:13px;">
			<span><strong>Seeker+ Key Privilege:</strong> US$<?php echo esc_html( number_format( (float) $key['value_usd'], 0 ) ); ?> applied to your order total.</span>
			<a href="<?php echo esc_url( $remove_url ); ?>" style="color:#171D5C; text-decoration:underline; font-size:12px; font-weight:600;">Remove</a>
		</div>
		<?php
	}

	/**
	 * Decrements Key quantity and clears applied Key once a WooCommerce order is placed.
	 *
	 * @param WC_Order $order WooCommerce order.
	 */
	public static function consume_applied_key_on_order( $order ) {
		if ( self::is_seeker_plus_checkout() ) {
			return;
		}
		$key = self::get_applied_key();
		if ( ! $key ) {
			return;
		}
		$order->update_meta_data( '_guru_used_key_value', (float) $key['value_usd'] );
		$order->save();

		if ( is_user_logged_in() ) {
			delete_user_meta( get_current_user_id(), '_guru_active_checkout_key' );
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'guru_applied_key', null );
		}
	}
}
