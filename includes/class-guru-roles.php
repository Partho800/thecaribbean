<?php
/**
 * Guru Engine User Classifications, Permissions & Role-Based Dashboards (Note 1).
 *
 * Roles:
 * - seeker       : Free membership (default for direct registration)
 * - seeker_plus  : Paid membership ($199/yr)
 * - guru_partner : Approved business managing listings (invitation & approval required)
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Roles {

	const PARTNER_ROLE = 'guru_partner';

	/**
	 * Registers role, permission, and dashboard hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_roles_and_endpoints' ) );
		add_action( 'set_user_role', array( __CLASS__, 'sync_meta_on_role_change' ), 10, 2 );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'filter_mylisting_user_menu' ), 20, 2 );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'filter_wc_account_menu' ), 20 );
		add_filter( 'option_options_messages_enabled', array( __CLASS__, 'gate_direct_messaging_option' ) );
		add_action( 'mylisting_ajax_mylisting_recipients', array( __CLASS__, 'filter_message_recipients_to_admins' ), 1 );
		add_filter( 'mylisting/user-can-add-listings', array( __CLASS__, 'gate_listing_creation' ) );
		add_filter( 'user_has_cap', array( __CLASS__, 'filter_user_capabilities' ), 10, 4 );
		add_action( 'woocommerce_after_edit_account_form', array( __CLASS__, 'render_account_type_box' ) );
		add_action( 'woocommerce_register_form_start', array( __CLASS__, 'render_register_tier_picker' ) );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_register_optional_contact_fields' ), 5 );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_register_terms_checkbox' ), 10 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'save_register_optional_contact_fields' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'render_admin_user_contact_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_admin_user_contact_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_admin_user_contact_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_admin_user_contact_fields' ) );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'validate_register_terms' ), 10, 3 );
		add_filter( 'woocommerce_registration_redirect', array( __CLASS__, 'redirect_seeker_plus_after_register' ), 50 );
		add_filter( 'pre_option_woocommerce_registration_generate_password', array( __CLASS__, 'force_register_password_field' ) );
		add_filter( 'mylisting/dashboard/greeting/username', array( __CLASS__, 'filter_dashboard_greeting_name' ) );
		add_filter( 'body_class', array( __CLASS__, 'add_header_cart_body_class' ) );

		// Dashboard endpoint renderers.
		add_action( 'woocommerce_account_guru-messages_endpoint', array( __CLASS__, 'render_messages_tab' ) );
		add_action( 'woocommerce_account_my-keys_endpoint', array( __CLASS__, 'render_my_keys_tab' ) );
		add_action( 'woocommerce_account_guru-points_endpoint', array( __CLASS__, 'render_guru_points_tab' ) );
		add_action( 'woocommerce_account_partner-analytics_endpoint', array( __CLASS__, 'render_partner_analytics_tab' ) );
		add_action( 'woocommerce_account_partner-redemptions_endpoint', array( __CLASS__, 'render_partner_redemptions_tab' ) );
		add_action( 'woocommerce_account_merchant-portal_endpoint', array( __CLASS__, 'render_merchant_portal_tab' ) );
		add_action( 'woocommerce_account_trips_endpoint', array( __CLASS__, 'render_trips_tab' ) );
		add_action( 'woocommerce_account_my-listings_endpoint', array( __CLASS__, 'render_my_listings_total_banner' ), 5 );
	}

	/**
	 * Registers the Guru Partner WordPress role and dashboard rewrite endpoints.
	 */
	public static function register_roles_and_endpoints() {
		if ( null === get_role( self::PARTNER_ROLE ) ) {
			add_role(
				self::PARTNER_ROLE,
				__( 'Guru Partner / Business', 'thecaribbean-addon' ),
				array(
					'read'                      => true,
					'upload_files'              => true,
					'edit_posts'                => true,
					'mylisting_can_add_listings' => true,
				)
			);
		}
		if ( null === get_role( 'seeker_plus' ) ) {
			add_role(
				'seeker_plus',
				__( 'Seeker Plus', 'thecaribbean-addon' ),
				array(
					'read' => true,
				)
			);
		}
		if ( null === get_role( 'seeker' ) ) {
			add_role(
				'seeker',
				__( 'Seeker', 'thecaribbean-addon' ),
				array(
					'read' => true,
				)
			);
		}

		$endpoints = array(
			'guru-messages',
			'my-keys',
			'guru-points',
			'partner-analytics',
			'partner-redemptions',
			'merchant-portal',
			'trips',
		);
		foreach ( $endpoints as $ep ) {
			add_rewrite_endpoint( $ep, EP_ROOT | EP_PAGES );
		}
		if ( ! get_option( 'guru_roles_endpoints_v31' ) ) {
			flush_rewrite_rules( false );
			update_option( 'guru_roles_endpoints_v31', '1' );
		}
	}

	/**
	 * Registers custom WooCommerce query vars.
	 *
	 * @param array $vars Existing query vars.
	 * @return array
	 */
	public static function add_query_vars( $vars ) {
		foreach ( array( 'guru-messages', 'my-keys', 'guru-points', 'partner-analytics', 'partner-redemptions', 'merchant-portal', 'trips' ) as $ep ) {
			$vars[ $ep ] = $ep;
		}
		return $vars;
	}

	/**
	 * Determines a user's classification: 'guru_partner', 'seeker_plus', or 'seeker'.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	public static function get_user_tier( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( ! $user_id ) {
			return 'seeker';
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return 'seeker';
		}

		$roles = (array) $user->roles;
		if ( in_array( self::PARTNER_ROLE, $roles, true ) || 'approved' === get_user_meta( $user_id, '_guru_partner_status', true ) ) {
			return 'guru_partner';
		}

		$status = Guru_Engine_DB::get_member_status( $user_id );
		if ( in_array( 'seeker_plus', $roles, true ) || $status['valid'] ) {
			return 'seeker_plus';
		}

		return 'seeker';
	}

	/**
	 * Syncs membership & partner meta when an Admin updates a user's WordPress role.
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    New role slug.
	 */
	public static function sync_meta_on_role_change( $user_id, $role ) {
		if ( ! $user_id ) {
			return;
		}
		if ( 'seeker_plus' === $role ) {
			delete_user_meta( $user_id, '_guru_partner_status' );
			update_user_meta( $user_id, '_guru_explorer_status', 'active' );
			if ( ! get_user_meta( $user_id, '_guru_subscription_expiry', true ) ) {
				update_user_meta( $user_id, '_guru_subscription_expiry', gmdate( 'Y-m-d H:i:s', strtotime( '+1 year' ) ) );
			}
			if ( ! get_user_meta( $user_id, '_guru_card_code', true ) ) {
				update_user_meta( $user_id, '_guru_card_code', Guru_Engine_DB::generate_unique_card_code() );
			}
		} elseif ( 'seeker' === $role ) {
			delete_user_meta( $user_id, '_guru_partner_status' );
			update_user_meta( $user_id, '_guru_explorer_status', 'inactive' );
		} elseif ( self::PARTNER_ROLE === $role ) {
			update_user_meta( $user_id, '_guru_partner_status', 'approved' );
			update_user_meta( $user_id, '_guru_explorer_status', 'inactive' );
		}
	}

	/**
	 * Returns human-readable label for a user tier.
	 *
	 * @param string $tier Tier key.
	 * @return string
	 */
	public static function get_tier_label( $tier ) {
		switch ( $tier ) {
			case 'guru_partner':
				return 'Guru Partner / Business';
			case 'seeker_plus':
				return 'Seeker +';
			default:
				return 'Seeker';
		}
	}

	/**
	 * Gates My Listing direct messaging option on the frontend for Seeker / logged-out visitors.
	 *
	 * @param mixed $val Option value.
	 * @return mixed
	 */
	public static function gate_direct_messaging_option( $val ) {
		if ( is_admin() ) {
			return $val;
		}
		if ( ! is_user_logged_in() ) {
			return '0';
		}
		if ( current_user_can( 'manage_options' ) ) {
			return $val;
		}
		$tier = self::get_user_tier( get_current_user_id() );
		return in_array( $tier, array( 'seeker_plus', 'guru_partner' ), true ) ? $val : '0';
	}

	/**
	 * Restricts Compose -> Select a User in My Listing messages to administrator accounts for non-admins.
	 */
	public static function filter_message_recipients_to_admins() {
		if ( ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
			return;
		}

		$current_id = get_current_user_id();
		$args       = array(
			'role'    => 'administrator',
			'exclude' => array( $current_id ),
			'number'  => 20,
		);

		if ( ! empty( $_POST['term'] ) ) {
			$args['search']         = '*' . sanitize_text_field( wp_unslash( $_POST['term'] ) ) . '*';
			$args['search_columns'] = array( 'user_login', 'user_nicename', 'display_name' );
		} elseif ( ! empty( $_POST['user_id'] ) ) {
			$args['include'] = array( absint( $_POST['user_id'] ) );
		}

		$admins      = get_users( $args );
		$return_list = array();

		foreach ( $admins as $user ) {
			$user_link = class_exists( '\MyListing\Src\User' ) ? ( new \MyListing\Src\User( $user->ID ) )->get_link() : '';
			$return_list[ $user->ID ] = array(
				'id'      => $user->ID,
				'login'   => $user->user_login,
				'name'    => wp_specialchars_decode( $user->display_name ? $user->display_name : $user->user_nicename ),
				'avatar'  => get_avatar( $user->ID ) ?: '',
				'uri'     => esc_url( $user_link ),
				'blocked' => false,
				'seckey'  => wp_create_nonce( "block-user-{$user->ID}" ),
			);
		}

		wp_send_json_success( $return_list );
	}

	/**
	 * Only Guru Partners (and admins) can add/manage listings.
	 *
	 * @param bool $can Current permission.
	 * @return bool
	 */
	public static function gate_listing_creation( $can ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		return 'guru_partner' === self::get_user_tier( get_current_user_id() );
	}

	/**
	 * Filters My Listing capabilities for Seeker and Seeker + so they cannot switch roles or add listings.
	 *
	 * @param array   $allcaps All user capabilities.
	 * @param array   $caps    Required capabilities.
	 * @param array   $args    Capability arguments.
	 * @param WP_User $user    User object.
	 * @return array
	 */
	public static function filter_user_capabilities( $allcaps, $caps, $args, $user ) {
		if ( empty( $user->ID ) || ! empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}

		// Disable My Listing's built-in role switcher; handled by Note 1 Account Type box.
		$allcaps['mylisting_can_switch_role'] = false;

		$tier = self::get_user_tier( $user->ID );
		if ( 'guru_partner' !== $tier ) {
			$allcaps['mylisting_can_add_listings'] = false;
		} else {
			$allcaps['mylisting_can_add_listings'] = true;
		}

		return $allcaps;
	}

	/**
	 * Builds the ordered dashboard navigation items for the current user's classification.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array{slug:string,label:string,icon:string,url:string}>
	 */
	public static function get_dashboard_items_for_user( $user_id ) {
		$is_admin = user_can( $user_id, 'manage_options' );
		$tier     = self::get_user_tier( $user_id );
		$base     = function ( $ep ) {
			return function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( $ep ) : home_url( '/my-account-2/' . $ep . '/' );
		};

		// Section 3.4: Administrator sees all 8 menu items across Seeker Plus & Guru Partner.
		if ( $is_admin ) {
			return array(
				array( 'slug' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'icon-laptop-1', 'url' => $base( '' ) ),
				array( 'slug' => 'my-listings', 'label' => 'My Listings', 'icon' => 'mi list', 'url' => $base( 'my-listings' ) ),
				array( 'slug' => 'promotions', 'label' => 'Promotions', 'icon' => 'icon-flash', 'url' => $base( 'promotions' ) ),
				array( 'slug' => 'my-bookmarks', 'label' => 'Bookmarks', 'icon' => 'mi bookmark_border', 'url' => $base( 'my-bookmarks' ) ),
				array( 'slug' => 'edit-account', 'label' => 'Account Details', 'icon' => 'icon-cog-box', 'url' => $base( 'edit-account' ) ),
				array( 'slug' => 'explorer-card', 'label' => 'Guru Blue Card', 'icon' => 'mi card_membership', 'url' => $base( 'explorer-card' ) ),
				array( 'slug' => 'merchant-portal', 'label' => 'Merchant Portal', 'icon' => 'mi store', 'url' => $base( 'merchant-portal' ) ),
				array( 'slug' => 'trips', 'label' => 'Trips', 'icon' => 'mi flight_takeoff', 'url' => $base( 'trips' ) ),
				array( 'slug' => 'customer-logout', 'label' => 'Logout', 'icon' => 'mi lock_outline', 'url' => wc_logout_url() ),
			);
		}

		// Section 3.1: Guru Partner menu items (no Guru Blue Card, no Trips).
		if ( 'guru_partner' === $tier ) {
			return array(
				array( 'slug' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'icon-laptop-1', 'url' => $base( '' ) ),
				array( 'slug' => 'my-listings', 'label' => 'My Listings', 'icon' => 'mi list', 'url' => $base( 'my-listings' ) ),
				array( 'slug' => 'promotions', 'label' => 'Promotions', 'icon' => 'icon-flash', 'url' => $base( 'promotions' ) ),
				array( 'slug' => 'my-bookmarks', 'label' => 'Bookmarks', 'icon' => 'mi bookmark_border', 'url' => $base( 'my-bookmarks' ) ),
				array( 'slug' => 'edit-account', 'label' => 'Account Details', 'icon' => 'icon-cog-box', 'url' => $base( 'edit-account' ) ),
				array( 'slug' => 'merchant-portal', 'label' => 'Merchant Portal', 'icon' => 'mi store', 'url' => $base( 'merchant-portal' ) ),
				array( 'slug' => 'customer-logout', 'label' => 'Logout', 'icon' => 'mi lock_outline', 'url' => wc_logout_url() ),
			);
		}

		// Section 3.1: Seeker Plus menu items.
		if ( 'seeker_plus' === $tier ) {
			return array(
				array( 'slug' => 'my-bookmarks', 'label' => 'Bookmarks', 'icon' => 'mi bookmark_border', 'url' => $base( 'my-bookmarks' ) ),
				array( 'slug' => 'edit-account', 'label' => 'Account Details', 'icon' => 'icon-cog-box', 'url' => $base( 'edit-account' ) ),
				array( 'slug' => 'explorer-card', 'label' => 'Guru Blue Card', 'icon' => 'mi card_membership', 'url' => $base( 'explorer-card' ) ),
				array( 'slug' => 'trips', 'label' => 'Trips', 'icon' => 'mi flight_takeoff', 'url' => $base( 'trips' ) ),
				array( 'slug' => 'customer-logout', 'label' => 'Logout', 'icon' => 'mi lock_outline', 'url' => wc_logout_url() ),
			);
		}

		// Section 3.1: Seeker (Free) — Bookmarks & Account Details only.
		return array(
			array( 'slug' => 'my-bookmarks', 'label' => 'Bookmarks', 'icon' => 'mi bookmark_border', 'url' => $base( 'my-bookmarks' ) ),
			array( 'slug' => 'edit-account', 'label' => 'Account Details', 'icon' => 'icon-cog-box', 'url' => $base( 'edit-account' ) ),
			array( 'slug' => 'customer-logout', 'label' => 'Logout', 'icon' => 'mi lock_outline', 'url' => wc_logout_url() ),
		);
	}

	/**
	 * Replaces My Listing's custom mylisting-user-menu items with role-specific dashboard items.
	 *
	 * @param string   $items Menu HTML.
	 * @param stdClass $args  Menu args.
	 * @return string
	 */
	public static function filter_mylisting_user_menu( $items, $args ) {
		if ( empty( $args->theme_location ) || 'mylisting-user-menu' !== $args->theme_location || ! is_user_logged_in() ) {
			return $items;
		}

		$role_items = self::get_dashboard_items_for_user( get_current_user_id() );
		$out        = '';

		foreach ( $role_items as $item ) {
			$is_current = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( $item['slug'] );
			$cls        = 'menu-item' . ( $is_current ? ' current-menu-item' : '' );
			$out       .= '<li class="' . esc_attr( $cls ) . '"><a href="' . esc_url( $item['url'] ) . '"><i class="' . esc_attr( $item['icon'] ) . '"></i> ' . esc_html( $item['label'] ) . '</a></li>';
		}

		return $out;
	}

	/**
	 * Filters standard WooCommerce account menu items for role-based dashboards.
	 *
	 * @param array $items Existing menu items.
	 * @return array
	 */
	public static function filter_wc_account_menu( $items ) {
		if ( ! is_user_logged_in() ) {
			return $items;
		}

		$filtered = array();
		foreach ( self::get_dashboard_items_for_user( get_current_user_id() ) as $item ) {
			$filtered[ $item['slug'] ] = $item['label'];
		}
		return $filtered;
	}

	/**
	 * Renders the Account Type box under Account Details per Note 1.2, 1.3, 1.4.
	 */
	public static function render_account_type_box() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$user_id    = get_current_user_id();
		$tier       = self::get_user_tier( $user_id );
		$tier_label = self::get_tier_label( $tier );
		?>
		<div class="guru-account-type-box" style="margin-top:24px; padding:20px; border:1px solid #e2e8f0; background:#ffffff;">
			<h4 style="margin:0 0 8px; color:#13266E;">Account Type</h4>
			<p style="margin:0 0 12px; font-size:14px;">
				Current Account Type: <strong><?php echo esc_html( $tier_label ); ?></strong>
			</p>
			<?php if ( 'seeker' === $tier ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" class="buttons button-2" style="background:#13266E; color:#ffffff;">
					Switch To: Seeker + (US$199/yr)
				</a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders Seeker + Messages tab with direct trigger to My Listing's Messages Inbox modal.
	 */
	public static function render_messages_tab() {
		if ( ! in_array( self::get_user_tier(), array( 'seeker_plus', 'guru_partner' ), true ) && ! current_user_can( 'manage_options' ) ) {
			echo '<div class="guru-dashboard-panel"><p>Messages are exclusive to Seeker + members.</p></div>';
			return;
		}
		?>
		<div class="guru-dashboard-panel" style="padding:24px; border:1px solid #e2e8f0; background:#ffffff;">
			<h3 style="margin:0 0 8px; color:#13266E;">Direct Messages</h3>
			<p style="margin:0 0 16px; color:#4b5563;">View your conversations with Guru Partners or message any venue directly from its listing page.</p>
			<a href="#" class="buttons button-2" data-toggle="modal" data-target="#ml-messages-modal" style="background:#13266E; color:#ffffff; display:inline-block;">
				Open Messages Inbox
			</a>
		</div>
		<?php
	}

	/**
	 * Renders Seeker + My Keys tab with Available Venue Keys & Redemption History.
	 */
	public static function render_my_keys_tab() {
		if ( 'seeker_plus' !== self::get_user_tier() && ! current_user_can( 'manage_options' ) ) {
			echo '<div class="guru-dashboard-panel"><p>My Keys is exclusive to Seeker + members.</p></div>';
			return;
		}

		global $wpdb;
		$table = Guru_Engine_DB::table_name();
		$logs  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, p.post_title AS listing_title
				FROM {$table} r
				LEFT JOIN {$wpdb->posts} p ON p.ID = r.listing_post_id
				WHERE r.member_user_id = %d
				ORDER BY r.created_at DESC
				LIMIT 25",
				get_current_user_id()
			)
		);

		$raw_venues = get_posts(
			array(
				'post_type'      => 'job_listing',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'meta_query'     => array(
					array(
						'key'     => '_guru_merchant_pin',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$published_types = get_posts(
			array(
				'post_type'      => 'case27_listing_type',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		$valid_slugs = wp_list_pluck( $published_types, 'post_name' );
		$venues      = array();
		foreach ( $raw_venues as $rv ) {
			$lt = (string) get_post_meta( $rv->ID, '_case27_listing_type', true );
			if ( '' !== $lt && in_array( $lt, $valid_slugs, true ) ) {
				$venues[] = $rv;
			}
		}
		?>
		<div class="guru-dashboard-panel" style="padding:24px; border:1px solid #e2e8f0; background:#ffffff;">
			<h3 style="margin:0 0 12px; color:#13266E;">Available Keys at Participating Venues</h3>
			<?php if ( empty( $venues ) ) : ?>
				<p style="color:#64748b;">No venues have configured Keys yet.</p>
			<?php else : ?>
				<table class="shop_table shop_table_responsive" style="margin-bottom:24px;">
					<thead><tr><th>Venue</th><th>Key Value</th><th>Partner Privilege</th><th>Action</th></tr></thead>
					<tbody>
						<?php foreach ( $venues as $v ) : $offers = Guru_Engine_DB::get_listing_offers( $v->ID ); ?>
							<tr>
								<td><strong><?php echo esc_html( $v->post_title ); ?></strong></td>
								<td><?php echo $offers['guru_voucher']['available'] ? '$' . esc_html( number_format( $offers['guru_voucher']['value_usd'], 2 ) ) : '—'; ?></td>
								<td><?php echo $offers['partner_privilege']['available'] ? esc_html( $offers['partner_privilege']['description'] ) : '—'; ?></td>
								<td><a href="<?php echo esc_url( get_permalink( $v->ID ) . '#key' ); ?>">View Keys</a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h3 style="margin:0 0 12px; color:#13266E;">My Redeemed Keys &amp; History</h3>
			<?php if ( empty( $logs ) ) : ?>
				<p style="color:#64748b;">No Keys redeemed yet.</p>
			<?php else : ?>
				<table class="shop_table shop_table_responsive">
					<thead>
						<tr><th>Reference</th><th>Venue</th><th>Type</th><th>Key Value</th><th>Bill</th><th>Date</th></tr>
					</thead>
					<tbody>
						<?php foreach ( $logs as $log ) : ?>
							<tr>
								<td><code><?php echo esc_html( $log->reference_code ); ?></code></td>
								<td><?php echo esc_html( $log->listing_title ?: '#' . $log->listing_post_id ); ?></td>
								<td><?php echo esc_html( $log->offer_type ); ?></td>
								<td>$<?php echo esc_html( number_format( (float) $log->voucher_value_usd, 2 ) ); ?></td>
								<td>$<?php echo esc_html( number_format( (float) $log->purchase_amount_usd, 2 ) ); ?></td>
								<td><?php echo esc_html( $log->created_at ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders Seeker + Guru Points tab.
	 */
	public static function render_guru_points_tab() {
		if ( 'seeker_plus' !== self::get_user_tier() && ! current_user_can( 'manage_options' ) ) {
			echo '<p>Guru Points are exclusive to Seeker + members.</p>';
			return;
		}

		$user_id  = get_current_user_id();
		$balance  = (int) get_user_meta( $user_id, '_guru_points_balance', true );
		$lifetime = (int) get_user_meta( $user_id, '_guru_points_lifetime', true );
		?>
		<div class="guru-dashboard-panel">
			<h3>Guru Points &amp; Balance</h3>
			<div style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:20px;">
				<div style="padding:16px 24px; border:1px solid #e2e8f0; min-width:160px;">
					<div style="font-size:12px; color:#64748b;">Available Balance</div>
					<strong style="font-size:26px; color:#13266E;"><?php echo number_format( $balance ); ?></strong>
				</div>
				<div style="padding:16px 24px; border:1px solid #e2e8f0; min-width:160px;">
					<div style="font-size:12px; color:#64748b;">Lifetime Earned</div>
					<strong style="font-size:26px; color:#13266E;"><?php echo number_format( $lifetime ); ?></strong>
				</div>
			</div>
			<p style="margin-bottom:20px;">
				<a href="<?php echo esc_url( Guru_Engine_Rewards::get_portal_url() ); ?>" class="button" style="background:#13266E; color:#ffffff; padding:10px 20px; text-decoration:none; font-weight:600;">
					Browse Guru Points Rewards Store
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders Guru Partner Marketing Tools & Analytics tab.
	 */
	public static function render_partner_analytics_tab() {
		if ( 'guru_partner' !== self::get_user_tier() && ! current_user_can( 'manage_options' ) ) {
			echo '<p>Access restricted to approved Guru Partners.</p>';
			return;
		}

		$user_id  = get_current_user_id();
		$listings = get_posts(
			array(
				'post_type'      => 'job_listing',
				'post_status'    => array( 'publish', 'pending' ),
				'author'         => $user_id,
				'posts_per_page' => 50,
			)
		);
		?>
		<div class="guru-dashboard-panel">
			<h3>Marketing Tools &amp; Listing Analytics</h3>
			<?php if ( empty( $listings ) ) : ?>
				<p>No listings assigned to your account yet.</p>
			<?php else : ?>
				<table class="shop_table shop_table_responsive">
					<thead><tr><th>Listing</th><th>Status</th><th>Keys Pool Remaining</th><th>Quick Verify</th></tr></thead>
					<tbody>
						<?php foreach ( $listings as $l ) : ?>
							<?php $rem = (float) get_post_meta( $l->ID, '_guru_voucher_pool_remaining', true ); ?>
							<tr>
								<td><a href="<?php echo esc_url( get_permalink( $l->ID ) ); ?>"><?php echo esc_html( $l->post_title ); ?></a></td>
								<td><?php echo esc_html( ucfirst( $l->post_status ) ); ?></td>
								<td>$<?php echo esc_html( number_format( $rem, 2 ) ); ?></td>
								<td><a href="<?php echo esc_url( home_url( '/verify/?listing_id=' . $l->ID ) ); ?>" target="_blank">Verify Scanner</a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders Guru Partner Keys Redemptions & Seeker + Customer Spending / Guru Points Analytics.
	 */
	public static function render_partner_redemptions_tab() {
		if ( 'guru_partner' !== self::get_user_tier() && ! current_user_can( 'manage_options' ) ) {
			echo '<p>Access restricted to approved Guru Partners.</p>';
			return;
		}

		global $wpdb;
		$user_id      = get_current_user_id();
		$table        = Guru_Engine_DB::table_name();
		$current_year = (int) gmdate( 'Y' );

		// Fetch all listings associated with this partner's account.
		$partner_listings = get_posts(
			array(
				'post_type'      => 'job_listing',
				'post_status'    => array( 'publish', 'pending', 'draft' ),
				'author'         => $user_id,
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		// Resolve or initialize the Partner's 4-digit Merchant PIN.
		$merchant_pin = (string) get_user_meta( $user_id, '_guru_partner_pin', true );
		if ( '' === $merchant_pin && ! empty( $partner_listings ) ) {
			foreach ( $partner_listings as $pl ) {
				$pl_pin = (string) get_post_meta( $pl->ID, '_guru_merchant_pin_plain', true );
				if ( '' !== $pl_pin ) {
					$merchant_pin = $pl_pin;
					update_user_meta( $user_id, '_guru_partner_pin', $merchant_pin );
					break;
				}
			}
		}
		if ( '' === $merchant_pin ) {
			$merchant_pin = str_pad( (string) wp_rand( 1000, 9999 ), 4, '0', STR_PAD_LEFT );
			update_user_meta( $user_id, '_guru_partner_pin', $merchant_pin );
		}

		// Sync Merchant PIN hash onto any partner listing that does not yet have one.
		foreach ( $partner_listings as $pl ) {
			if ( ! get_post_meta( $pl->ID, '_guru_merchant_pin', true ) ) {
				update_post_meta( $pl->ID, '_guru_merchant_pin', wp_hash_password( $merchant_pin ) );
				update_post_meta( $pl->ID, '_guru_merchant_pin_plain', $merchant_pin );
			}
		}

		// Complete history of Guru Blue Card scans / swipes across partner's listings.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, p.post_title AS listing_title
				FROM {$table} r
				INNER JOIN {$wpdb->posts} p ON p.ID = r.listing_post_id
				WHERE p.post_author = %d
				ORDER BY r.created_at DESC",
				$user_id
			)
		);

		// Annual cumulative expenditure per listing & across all partner listings for the current year.
		$annual_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.listing_post_id,
					COALESCE(SUM(r.purchase_amount_usd), 0) AS annual_spend,
					COUNT(*) AS annual_scans,
					COALESCE(SUM(r.points_awarded), 0) AS annual_points
				FROM {$table} r
				INNER JOIN {$wpdb->posts} p ON p.ID = r.listing_post_id
				WHERE p.post_author = %d
				AND YEAR(r.created_at) = %d
				GROUP BY r.listing_post_id",
				$user_id,
				$current_year
			)
		);

		$annual_by_listing   = array();
		$annual_total_spend  = 0.00;
		$annual_total_scans  = 0;
		$annual_total_points = 0;
		foreach ( $annual_rows as $ar ) {
			$annual_by_listing[ (int) $ar->listing_post_id ] = $ar;
			$annual_total_spend  += (float) $ar->annual_spend;
			$annual_total_scans  += (int) $ar->annual_scans;
			$annual_total_points += (int) $ar->annual_points;
		}
		?>
		<div class="guru-dashboard-panel" style="background:#ffffff; padding:24px; border:1px solid #e2e8f0;">
			<h3 style="margin:0 0 18px; color:#13266E; font-weight:400;">Merchant Portal</h3>

			<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:16px; margin-bottom:28px;">
				<div style="padding:16px 20px; border:1px solid #13266E; background:#13266E; color:#ffffff;">
					<div style="font-size:10px; font-weight:600; letter-spacing:0.14em; text-transform:uppercase; color:#bfdbfe; margin-bottom:6px;">Merchant PIN</div>
					<strong style="font-size:28px; letter-spacing:0.18em; font-weight:600;"><?php echo esc_html( $merchant_pin ); ?></strong>
				</div>
				<div style="padding:16px 20px; border:1px solid #e2e8f0; background:#ffffff;">
					<div style="font-size:10px; font-weight:600; letter-spacing:0.14em; text-transform:uppercase; color:#64748b; margin-bottom:6px;">Annual Spend (<?php echo (int) $current_year; ?>) — All Listings</div>
					<strong style="font-size:26px; font-weight:400; color:#13266E;">US$<?php echo esc_html( number_format( $annual_total_spend, 2 ) ); ?></strong>
				</div>
				<div style="padding:16px 20px; border:1px solid #e2e8f0; background:#ffffff;">
					<div style="font-size:10px; font-weight:600; letter-spacing:0.14em; text-transform:uppercase; color:#64748b; margin-bottom:6px;">Total Blue Card Scans</div>
					<strong style="font-size:26px; font-weight:400; color:#13266E;"><?php echo number_format( count( $rows ) ); ?></strong>
				</div>
				<div style="padding:16px 20px; border:1px solid #e2e8f0; background:#ffffff;">
					<div style="font-size:10px; font-weight:600; letter-spacing:0.14em; text-transform:uppercase; color:#64748b; margin-bottom:6px;">Annual Points Issued (<?php echo (int) $current_year; ?>)</div>
					<strong style="font-size:26px; font-weight:400; color:#13266E;"><?php echo number_format( $annual_total_points ); ?></strong>
				</div>
			</div>

			<h4 style="margin:0 0 12px; color:#0f172a; font-weight:500;">Annual Cumulative Seeker Plus Expenditure by Listing (<?php echo (int) $current_year; ?>)</h4>
			<?php if ( empty( $partner_listings ) ) : ?>
				<p style="color:#64748b; margin-bottom:24px;">No listings associated with your account yet.</p>
			<?php else : ?>
				<div class="guru-bc-table-wrap" style="margin-bottom:28px;">
					<table class="guru-bc-activity-table">
						<thead>
							<tr>
								<th>Listing</th>
								<th>Listing PIN</th>
								<th>Scans (<?php echo (int) $current_year; ?>)</th>
								<th class="is-right">Annual Spend (USD)</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $partner_listings as $pl ) : ?>
								<?php
								$stat    = isset( $annual_by_listing[ (int) $pl->ID ] ) ? $annual_by_listing[ (int) $pl->ID ] : null;
								$l_spend = $stat ? (float) $stat->annual_spend : 0.00;
								$l_scans = $stat ? (int) $stat->annual_scans : 0;
								$l_pin   = (string) get_post_meta( $pl->ID, '_guru_merchant_pin_plain', true ) ?: $merchant_pin;
								?>
								<tr>
									<td><strong><?php echo esc_html( $pl->post_title ); ?></strong></td>
									<td><code><?php echo esc_html( $l_pin ); ?></code></td>
									<td><?php echo number_format( $l_scans ); ?></td>
									<td class="is-right">US$<?php echo esc_html( number_format( $l_spend, 2 ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<h4 style="margin:0 0 12px; color:#0f172a; font-weight:500;">Complete Guru Blue Card Scan &amp; Swipe History</h4>
			<?php if ( empty( $rows ) ) : ?>
				<p style="color:#64748b; margin:0;">No Guru Blue Card scans or swipes recorded for your listings yet.</p>
			<?php else : ?>
				<div class="guru-bc-table-wrap">
					<table class="guru-bc-activity-table">
						<thead>
							<tr><th>Date</th><th>Ref</th><th>Listing</th><th>Card</th><th>Offer</th><th>Key Value</th><th>Spend (USD)</th><th class="is-right">Points</th></tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td><?php echo esc_html( gmdate( 'd M Y', strtotime( $row->created_at ) ) ); ?></td>
									<td><code><?php echo esc_html( $row->reference_code ); ?></code></td>
									<td><?php echo esc_html( $row->listing_title ); ?></td>
									<td><?php echo esc_html( $row->card_code ); ?></td>
									<td><?php echo esc_html( ucwords( str_replace( '_', ' ', $row->offer_type ) ) ); ?></td>
									<td>US$<?php echo esc_html( number_format( (float) $row->voucher_value_usd, 2 ) ); ?></td>
									<td>US$<?php echo esc_html( number_format( (float) $row->purchase_amount_usd, 2 ) ); ?></td>
									<td class="is-right"><?php echo (int) $row->points_awarded; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the Merchant Portal tab (Guru Partner & Administrator).
	 */
	public static function render_merchant_portal_tab() {
		self::render_partner_redemptions_tab();
	}

	/**
	 * Renders the Trips tab (Seeker Plus & Administrator).
	 */
	public static function render_trips_tab() {
		if ( class_exists( 'Guru_Engine_Trips' ) ) {
			Guru_Engine_Trips::render_account_trips_tab();
			return;
		}
		echo '<p>Your trip planner will appear here once configured.</p>';
	}

	/**
	 * Displays the total number of listings associated with the Guru Partner / Administrator account on My Listings.
	 */
	public static function render_my_listings_total_banner() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$user_id  = get_current_user_id();
		$listings = get_posts(
			array(
				'post_type'      => 'job_listing',
				'post_status'    => array( 'publish', 'pending', 'draft', 'expired' ),
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$total = is_array( $listings ) ? count( $listings ) : 0;
		?>
		<div style="margin-bottom:16px; padding:12px 16px; border:1px solid #e2e8f0; background:#ffffff; display:flex; justify-content:space-between; align-items:center;">
			<span style="font-size:13px; color:#475569;">Listings associated with your account</span>
			<strong style="font-size:14px; color:#13266E;">Total Listings: <?php echo (int) $total; ?></strong>
		</div>
		<?php
	}

	/**
	 * Renders Choose Your Membership (Seeker vs Seeker+) picker on WooCommerce Register form.
	 */
	public static function render_register_tier_picker() {
		?>
		<p class="guru-ed-eyebrow" style="margin-bottom:8px;">Choose Your Membership</p>
		<div class="guru-tier-picker">
			<label class="guru-tier-option is-selected">
				<input type="radio" name="guru_register_tier" value="seeker" checked />
				<strong>Seeker</strong>
				<span>Browse, search and bookmark.</span>
				<em>Free</em>
			</label>
			<label class="guru-tier-option">
				<input type="radio" name="guru_register_tier" value="seeker_plus" />
				<strong>Seeker+</strong>
				<span>Keys, Guru Points, messages and the Blue Card.</span>
				<em>US$199 A Year</em>
			</label>
		</div>
		<script>
		document.addEventListener('DOMContentLoaded', function() {
			var options = document.querySelectorAll('.guru-tier-picker .guru-tier-option');
			var form = document.querySelector('form.register.mylisting-register, form.woocommerce-form-register');
			var submitBtn = form ? form.querySelector('button[type="submit"], input[type="submit"]') : null;
			var noteEl = document.getElementById('guru-register-free-note');
			if (!noteEl && submitBtn && submitBtn.parentNode) {
				noteEl = document.createElement('p');
				noteEl.id = 'guru-register-free-note';
				noteEl.style.cssText = 'text-align:center; font-size:12px; color:#64748b; margin-top:12px; display:none;';
				noteEl.textContent = 'Choose Seeker to create a free account.';
				submitBtn.parentNode.appendChild(noteEl);
			}
			function syncLabel(val) {
				if (submitBtn) {
					var txt = (val === 'seeker_plus') ? 'Continue to Payment' : 'Create Account';
					if (submitBtn.tagName === 'INPUT') { submitBtn.value = txt; } else { submitBtn.textContent = txt; }
				}
				if (noteEl) {
					noteEl.style.display = (val === 'seeker_plus') ? 'block' : 'none';
				}
			}
			options.forEach(function(opt) {
				opt.addEventListener('click', function() {
					options.forEach(function(o) { o.classList.remove('is-selected'); });
					opt.classList.add('is-selected');
					var radio = opt.querySelector('input[type="radio"]');
					if (radio) syncLabel(radio.value);
				});
			});
			var checked = document.querySelector('.guru-tier-picker input[type="radio"]:checked');
			syncLabel(checked ? checked.value : 'seeker');
		});
		</script>
		<?php
	}

	/**
	 * Renders optional Telephone / WhatsApp Number, Social Media Profiles,
	 * Date of Birth, and Country fields on the Register form.
	 */
	public static function render_register_optional_contact_fields() {
		$phone_val   = isset( $_POST['guru_phone_whatsapp'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_phone_whatsapp'] ) ) : '';
		$social_val  = isset( $_POST['guru_social_profiles'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_social_profiles'] ) ) : '';
		$dob_val     = isset( $_POST['guru_dob'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_dob'] ) ) : '';
		$country_val = isset( $_POST['guru_country'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_country'] ) ) : '';
		$countries   = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		?>
		<style>
		#reg_guru_phone_whatsapp::placeholder,
		#reg_guru_social_profiles::placeholder,
		#reg_guru_dob::placeholder {
			font-size: 10px !important;
			font-weight: 600 !important;
			letter-spacing: 0.14em !important;
			text-transform: uppercase !important;
			color: #64748b !important;
			opacity: 1 !important;
		}
		#reg_guru_country {
			width: 100%;
			border: none;
			border-bottom: 1px solid #cbd5e1;
			background: transparent;
			padding: 10px 0;
			font-size: 14px;
			color: #0f172a;
			outline: none;
		}
		#reg_guru_country.is-empty {
			font-size: 10px !important;
			font-weight: 600 !important;
			letter-spacing: 0.14em !important;
			text-transform: uppercase !important;
			color: #64748b !important;
		}
		</style>
		<div class="form-group">
			<input
				type="text"
				class="input-text"
				name="guru_phone_whatsapp"
				id="reg_guru_phone_whatsapp"
				value="<?php echo esc_attr( $phone_val ); ?>"
				placeholder="Telephone / WhatsApp"
			/>
		</div>
		<div class="form-group">
			<input
				type="text"
				class="input-text"
				name="guru_social_profiles"
				id="reg_guru_social_profiles"
				value="<?php echo esc_attr( $social_val ); ?>"
				placeholder="Social Media Profiles"
			/>
		</div>
		<div class="form-group">
			<input
				type="<?php echo $dob_val ? 'date' : 'text'; ?>"
				class="input-text"
				name="guru_dob"
				id="reg_guru_dob"
				value="<?php echo esc_attr( $dob_val ); ?>"
				placeholder="Date of Birth"
				onfocus="this.type='date'"
				onblur="if(!this.value)this.type='text'"
			/>
		</div>
		<div class="form-group">
			<?php if ( ! empty( $countries ) ) : ?>
				<select name="guru_country" id="reg_guru_country" class="input-text<?php echo '' === $country_val ? ' is-empty' : ''; ?>" onchange="this.classList.toggle('is-empty', !this.value)">
					<option value="">COUNTRY</option>
					<?php foreach ( $countries as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $country_val, $name ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php else : ?>
				<input
					type="text"
					class="input-text"
					name="guru_country"
					id="reg_guru_country"
					value="<?php echo esc_attr( $country_val ); ?>"
					placeholder="Country"
				/>
			<?php endif; ?>
		</div>
		<script>
		document.addEventListener('DOMContentLoaded', function() {
			var pwdInput = document.querySelector('form.register input[name="password"], form.woocommerce-form-register input[name="password"]');
			var ids = ['reg_guru_phone_whatsapp', 'reg_guru_social_profiles', 'reg_guru_dob', 'reg_guru_country'];
			if (pwdInput) {
				var pwdGroup = pwdInput.closest('.form-group, .md-group, p');
				if (pwdGroup && pwdGroup.parentNode) {
					ids.forEach(function(id) {
						var el = document.getElementById(id);
						var grp = el ? el.closest('.form-group') : null;
						if (grp) {
							pwdGroup.parentNode.insertBefore(grp, pwdGroup);
						}
					});
				}
			}
		});
		</script>
		<?php
	}

	/**
	 * Saves optional Telephone / WhatsApp Number and Social Media Profiles on free registration.
	 *
	 * @param int $customer_id Newly created user ID.
	 */
	public static function save_register_optional_contact_fields( $customer_id ) {
		if ( ! $customer_id ) {
			return;
		}
		if ( ! user_can( $customer_id, 'manage_options' ) && self::PARTNER_ROLE !== self::get_user_tier( $customer_id ) ) {
			$u = new WP_User( $customer_id );
			if ( ! in_array( 'seeker_plus', (array) $u->roles, true ) ) {
				$u->set_role( 'seeker' );
			}
		}
		if ( isset( $_POST['guru_phone_whatsapp'] ) ) {
			$phone = sanitize_text_field( wp_unslash( $_POST['guru_phone_whatsapp'] ) );
			if ( '' !== $phone ) {
				update_user_meta( $customer_id, '_guru_phone_whatsapp', $phone );
				if ( '' === (string) get_user_meta( $customer_id, 'billing_phone', true ) ) {
					update_user_meta( $customer_id, 'billing_phone', $phone );
				}
			}
		}
		if ( isset( $_POST['guru_social_profiles'] ) ) {
			$social = sanitize_text_field( wp_unslash( $_POST['guru_social_profiles'] ) );
			if ( '' !== $social ) {
				update_user_meta( $customer_id, '_guru_social_profiles', $social );
			}
		}
		if ( isset( $_POST['guru_dob'] ) ) {
			$dob = sanitize_text_field( wp_unslash( $_POST['guru_dob'] ) );
			if ( '' !== $dob ) {
				update_user_meta( $customer_id, '_guru_dob', $dob );
			}
		}
		if ( isset( $_POST['guru_country'] ) ) {
			$country = sanitize_text_field( wp_unslash( $_POST['guru_country'] ) );
			if ( '' !== $country ) {
				update_user_meta( $customer_id, '_guru_country', $country );
			}
		}
	}

	/**
	 * Displays Telephone / WhatsApp, Social Media, Date of Birth & Country on WP Admin User Profile.
	 *
	 * @param WP_User $user User object.
	 */
	public static function render_admin_user_contact_fields( $user ) {
		?>
		<h3>The Caribbean Guru — Contact &amp; Social Profiles</h3>
		<table class="form-table">
			<tr>
				<th><label for="guru_phone_whatsapp">Telephone / WhatsApp Number</label></th>
				<td><input type="text" name="guru_phone_whatsapp" id="guru_phone_whatsapp" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, '_guru_phone_whatsapp', true ) ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="guru_social_profiles">Social Media Profiles</label></th>
				<td><input type="text" name="guru_social_profiles" id="guru_social_profiles" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, '_guru_social_profiles', true ) ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="guru_dob">Date of Birth</label></th>
				<td><input type="date" name="guru_dob" id="guru_dob" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, '_guru_dob', true ) ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="guru_country">Country</label></th>
				<td><input type="text" name="guru_country" id="guru_country" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, '_guru_country', true ) ); ?>" class="regular-text" /></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Saves Telephone / WhatsApp, Social Media, Date of Birth & Country from WP Admin User Profile.
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_admin_user_contact_fields( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( isset( $_POST['guru_phone_whatsapp'] ) ) {
			update_user_meta( $user_id, '_guru_phone_whatsapp', sanitize_text_field( wp_unslash( $_POST['guru_phone_whatsapp'] ) ) );
		}
		if ( isset( $_POST['guru_social_profiles'] ) ) {
			update_user_meta( $user_id, '_guru_social_profiles', sanitize_text_field( wp_unslash( $_POST['guru_social_profiles'] ) ) );
		}
		if ( isset( $_POST['guru_dob'] ) ) {
			update_user_meta( $user_id, '_guru_dob', sanitize_text_field( wp_unslash( $_POST['guru_dob'] ) ) );
		}
		if ( isset( $_POST['guru_country'] ) ) {
			update_user_meta( $user_id, '_guru_country', sanitize_text_field( wp_unslash( $_POST['guru_country'] ) ) );
		}
	}

	/**
	 * Renders required Terms & Privacy Policy checkbox on Register form.
	 */
	public static function render_register_terms_checkbox() {
		?>
		<label class="guru-terms-check" style="display:flex; align-items:center; gap:10px; margin:14px 0 18px; font-size:13px; color:#475569; cursor:pointer;">
			<input type="checkbox" name="guru_agree_terms" value="1" required style="width:16px; height:16px; margin:0; accent-color:#13266E; flex-shrink:0;" />
			<span>I agree to the terms and the privacy policy.</span>
		</label>
		<?php
	}

	/**
	 * Server-side validation ensuring Terms & Privacy Policy checkbox is checked.
	 *
	 * @param WP_Error $errors   Registration errors.
	 * @param string   $username Username.
	 * @param string   $email    Email.
	 * @return WP_Error
	 */
	public static function validate_register_terms( $errors, $username, $email ) {
		if ( empty( $_POST['guru_agree_terms'] ) ) {
			$errors->add( 'guru_terms_required', 'Please agree to the terms and the privacy policy to continue.' );
		}
		return $errors;
	}

	/**
	 * Ensures WooCommerce shows the Password field on the Register form.
	 *
	 * @return string
	 */
	public static function force_register_password_field() {
		return 'no';
	}

	/**
	 * Shows the logged-in user's dynamic display name (or username) in Dashboard "Hello, ...!" greeting.
	 *
	 * @param string $name Default greeting name.
	 * @return string
	 */
	public static function filter_dashboard_greeting_name( $name ) {
		$user = wp_get_current_user();
		if ( $user && $user->exists() ) {
			return $user->display_name ?: $user->user_login;
		}
		return $name;
	}

	/**
	 * Shows header cart icon only for Seeker+ members and Administrators.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function add_header_cart_body_class( $classes ) {
		if ( is_user_logged_in() && ( current_user_can( 'manage_options' ) || 'seeker_plus' === self::get_user_tier() ) ) {
			$classes[] = 'guru-show-header-cart';
		}
		return $classes;
	}

	/**
	 * Redirects new registrants who chose Seeker+ directly to the US$199 checkout.
	 *
	 * @param string $redirect Default redirect URL.
	 * @return string
	 */
	public static function redirect_seeker_plus_after_register( $redirect ) {
		if ( ! empty( $_POST['guru_register_tier'] ) && 'seeker_plus' === sanitize_key( wp_unslash( $_POST['guru_register_tier'] ) ) ) {
			return add_query_arg( 'guru_upgrade', '1', home_url( '/' ) );
		}
		return $redirect;
	}
}
