<?php
/**
 * Guru Engine Trips: Trip Planner CPT, 7.1 "+ Add to Trip" Listing Panel,
 * 7.2 "My Trips" Account Tab, and 7.3 Day-by-Day Trip Planner.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Trips {

	const CPT_SLUG = 'guru_trip';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 10 );
		add_action( 'wp_footer', array( __CLASS__, 'render_listing_add_to_trip_assets' ), 35 );
		add_action( 'wp_ajax_guru_trip_create', array( __CLASS__, 'ajax_create_trip' ) );
		add_action( 'wp_ajax_guru_trip_delete', array( __CLASS__, 'ajax_delete_trip' ) );
		add_action( 'wp_ajax_guru_trip_add_item', array( __CLASS__, 'ajax_add_item' ) );
		add_action( 'wp_ajax_guru_trip_remove_item', array( __CLASS__, 'ajax_remove_item' ) );
		add_action( 'wp_ajax_guru_trip_reorder_items', array( __CLASS__, 'ajax_reorder_items' ) );
		add_action( 'wp_ajax_guru_trip_save_cost', array( __CLASS__, 'ajax_save_item_cost' ) );
		add_action( 'wp_ajax_guru_trip_save_note', array( __CLASS__, 'ajax_save_day_note' ) );
		add_action( 'wp_ajax_guru_trip_add_day', array( __CLASS__, 'ajax_add_day' ) );
		add_action( 'wp_ajax_guru_trip_remove_day', array( __CLASS__, 'ajax_remove_day' ) );
		add_action( 'wp_ajax_guru_trip_save_all', array( __CLASS__, 'ajax_save_all' ) );
		add_action( 'wp_ajax_guru_trip_search_offerings', array( __CLASS__, 'ajax_search_offerings' ) );
		add_action( 'wp_ajax_guru_trip_ask_guru', array( __CLASS__, 'ajax_ask_guru' ) );
	}

	/**
	 * Registers the guru_trip custom post type.
	 */
	public static function register_post_type() {
		register_post_type(
			self::CPT_SLUG,
			array(
				'labels'       => array(
					'name'          => 'Trips',
					'singular_name' => 'Trip',
				),
				'public'       => false,
				'show_ui'      => false,
				'supports'     => array( 'title', 'author' ),
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * Checks whether a user can use Trips (Seeker Plus or Administrator).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_can_use_trips( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		return class_exists( 'Guru_Engine_Roles' ) && 'seeker_plus' === Guru_Engine_Roles::get_user_tier( $user_id );
	}

	/**
	 * Formats a date range like "12 to 19 March".
	 *
	 * @param string $start YYYY-MM-DD.
	 * @param string $end   YYYY-MM-DD.
	 * @return string
	 */
	public static function format_date_range( $start, $end ) {
		$ts1 = $start ? strtotime( $start ) : false;
		$ts2 = $end ? strtotime( $end ) : false;
		if ( ! $ts1 && ! $ts2 ) {
			return 'Dates not set';
		}
		if ( $ts1 && ! $ts2 ) {
			return date_i18n( 'j F', $ts1 );
		}
		if ( ! $ts1 && $ts2 ) {
			return date_i18n( 'j F', $ts2 );
		}
		if ( date( 'F Y', $ts1 ) === date( 'F Y', $ts2 ) ) {
			return date_i18n( 'j', $ts1 ) . ' to ' . date_i18n( 'j F', $ts2 );
		}
		return date_i18n( 'j M', $ts1 ) . ' to ' . date_i18n( 'j M', $ts2 );
	}

	/**
	 * Returns all trips belonging to a user in a structured array.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_user_trips( $user_id ) {
		$posts = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'publish',
				'author'         => absint( $user_id ),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$trips = array();
		foreach ( $posts as $p ) {
			$trips[] = self::format_trip_data( $p );
		}
		return $trips;
	}

	/**
	 * Formats a single guru_trip post into an array for UI/JS.
	 *
	 * @param WP_Post $post Trip post.
	 * @return array<string, mixed>
	 */
	public static function format_trip_data( $post ) {
		$start      = (string) get_post_meta( $post->ID, '_guru_trip_start_date', true );
		$end        = (string) get_post_meta( $post->ID, '_guru_trip_end_date', true );
		$travellers = max( 1, (int) get_post_meta( $post->ID, '_guru_trip_travellers', true ) ?: 2 );
		$islands    = get_post_meta( $post->ID, '_guru_trip_islands', true );
		$islands    = is_array( $islands ) ? array_values( array_filter( $islands ) ) : array();
		$cover      = (string) get_post_meta( $post->ID, '_guru_trip_cover', true );
		$days       = get_post_meta( $post->ID, '_guru_trip_days', true );
		$days       = is_array( $days ) ? array_values( $days ) : array();

		if ( empty( $days ) ) {
			$days = self::build_days_from_range( $start, $end, ! empty( $islands ) ? $islands[0] : '' );
			update_post_meta( $post->ID, '_guru_trip_days', $days );
		}

		$formatted_days = array();
		$offering_count = 0;
		foreach ( $days as $idx => $d ) {
			$num   = isset( $d['day_number'] ) ? (int) $d['day_number'] : ( $idx + 1 );
			$d_str = ! empty( $d['date'] ) ? (string) $d['date'] : '';
			$ts    = $d_str ? strtotime( $d_str ) : false;
			$label = 'Day ' . $num . ( $ts ? ', ' . date_i18n( 'l j F', $ts ) : '' );
			$items = isset( $d['items'] ) && is_array( $d['items'] ) ? $d['items'] : array();
			$offering_count += count( $items );

			$formatted_days[] = array(
				'index'      => $idx,
				'day_number' => $num,
				'date'       => $d_str,
				'label'      => $label,
				'island'     => isset( $d['island'] ) ? (string) $d['island'] : ( ! empty( $islands ) ? $islands[0] : '' ),
				'note'       => isset( $d['note'] ) ? (string) $d['note'] : '',
				'items'      => $items,
			);
		}

		return array(
			'id'             => (int) $post->ID,
			'title'          => $post->post_title,
			'start_date'     => $start,
			'end_date'       => $end,
			'date_range'     => self::format_date_range( $start, $end ),
			'travellers'     => $travellers,
			'islands'        => $islands,
			'cover'          => $cover,
			'offering_count' => $offering_count,
			'days'           => $formatted_days,
		);
	}

	/**
	 * Builds day skeletons between start and end dates (max 30 days).
	 *
	 * @param string $start  YYYY-MM-DD.
	 * @param string $end    YYYY-MM-DD.
	 * @param string $island Default island.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_days_from_range( $start, $end, $island = '' ) {
		$ts1  = $start ? strtotime( $start ) : time();
		$ts2  = $end ? strtotime( $end ) : $ts1;
		if ( $ts2 < $ts1 ) {
			$ts2 = $ts1;
		}
		$diff = min( 30, max( 1, (int) floor( ( $ts2 - $ts1 ) / DAY_IN_SECONDS ) + 1 ) );
		$days = array();
		for ( $i = 0; $i < $diff; $i++ ) {
			$days[] = array(
				'day_number' => $i + 1,
				'date'       => date( 'Y-m-d', $ts1 + ( $i * DAY_IN_SECONDS ) ),
				'island'     => $island,
				'note'       => '',
				'items'      => array(),
			);
		}
		return $days;
	}

	/**
	 * Extracts default cost info from a listing (tickets/price/menu) if available.
	 *
	 * @param int $listing_id Listing ID.
	 * @param int $travellers Number of travellers.
	 * @return array{cost_usd:?float,cost_source:string,cost_basis:string}
	 */
	public static function extract_listing_default_cost( $listing_id, $travellers = 2 ) {
		$travellers = max( 1, (int) $travellers );
		$raw_price  = get_post_meta( $listing_id, '_price', true );
		if ( '' === (string) $raw_price ) {
			$raw_price = get_post_meta( $listing_id, '_event_ticket_price', true );
		}
		if ( is_numeric( $raw_price ) && (float) $raw_price > 0 ) {
			$unit  = (float) $raw_price;
			$type  = get_post_meta( $listing_id, '_case27_listing_type', true );
			$total = round( $unit * $travellers, 2 );
			$basis = ( 'event' === $type )
				? sprintf( 'Tickets: %d at US$%s', $travellers, number_format( $unit, 0 ) )
				: sprintf( 'From listing: %d at US$%s', $travellers, number_format( $unit, 0 ) );
			return array(
				'cost_usd'    => $total,
				'cost_source' => 'auto',
				'cost_basis'  => $basis,
			);
		}

		return array(
			'cost_usd'    => null,
			'cost_source' => 'none',
			'cost_basis'  => '',
		);
	}

	/**
	 * AJAX: Creates a new trip for the logged-in Seeker Plus / Admin user.
	 */
	public static function ajax_create_trip() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Seeker + membership required.' ), 403 );
		}

		$user_id    = get_current_user_id();
		$title      = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$travellers = isset( $_POST['travellers'] ) ? max( 1, absint( $_POST['travellers'] ) ) : 2;
		$islands_in = isset( $_POST['islands'] ) ? (array) wp_unslash( $_POST['islands'] ) : array();
		$islands    = array_values( array_filter( array_map( 'sanitize_text_field', $islands_in ) ) );

		if ( '' === $title ) {
			wp_send_json_error( array( 'message' => 'Please enter a trip name.' ), 400 );
		}
		if ( '' === $start_date ) {
			$start_date = current_time( 'Y-m-d' );
		}
		if ( '' === $end_date ) {
			$end_date = date( 'Y-m-d', strtotime( $start_date . ' +3 days' ) );
		}

		$trip_id = wp_insert_post(
			array(
				'post_type'   => self::CPT_SLUG,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_author' => $user_id,
			)
		);

		if ( ! $trip_id || is_wp_error( $trip_id ) ) {
			wp_send_json_error( array( 'message' => 'Could not create trip.' ), 500 );
		}

		$days = self::build_days_from_range( $start_date, $end_date, ! empty( $islands ) ? $islands[0] : '' );
		update_post_meta( $trip_id, '_guru_trip_start_date', $start_date );
		update_post_meta( $trip_id, '_guru_trip_end_date', $end_date );
		update_post_meta( $trip_id, '_guru_trip_travellers', $travellers );
		update_post_meta( $trip_id, '_guru_trip_islands', $islands );
		update_post_meta( $trip_id, '_guru_trip_days', $days );

		wp_send_json_success( array( 'trip' => self::format_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Adds an offering (listing_id) to a specific day of a trip.
	 */
	public static function ajax_add_item() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Seeker + membership required.' ), 403 );
		}

		$user_id    = get_current_user_id();
		$trip_id    = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$day_index  = isset( $_POST['day_index'] ) ? absint( $_POST['day_index'] ) : 0;
		$listing_id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;

		$trip_post = get_post( $trip_id );
		if ( ! $trip_post || self::CPT_SLUG !== $trip_post->post_type || ( (int) $trip_post->post_author !== $user_id && ! current_user_can( 'manage_options' ) ) ) {
			wp_send_json_error( array( 'message' => 'Trip not found.' ), 404 );
		}
		if ( ! $listing_id || 'job_listing' !== get_post_type( $listing_id ) ) {
			wp_send_json_error( array( 'message' => 'Offering not found.' ), 404 );
		}

		$days = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days = is_array( $days ) ? array_values( $days ) : array();
		if ( ! isset( $days[ $day_index ] ) ) {
			$day_index = 0;
		}
		if ( ! isset( $days[ $day_index ]['items'] ) || ! is_array( $days[ $day_index ]['items'] ) ) {
			$days[ $day_index ]['items'] = array();
		}

		$travellers = max( 1, (int) get_post_meta( $trip_id, '_guru_trip_travellers', true ) ?: 2 );
		$cost_info  = self::extract_listing_default_cost( $listing_id, $travellers );

		$days[ $day_index ]['items'][] = array(
			'listing_id'  => $listing_id,
			'cost_usd'    => $cost_info['cost_usd'],
			'cost_source' => $cost_info['cost_source'],
			'cost_basis'  => $cost_info['cost_basis'],
		);

		update_post_meta( $trip_id, '_guru_trip_days', $days );

		// Set trip cover image from listing if empty.
		if ( '' === (string) get_post_meta( $trip_id, '_guru_trip_cover', true ) ) {
			$cover = get_the_post_thumbnail_url( $listing_id, 'large' );
			if ( ! $cover ) {
				$raw_cover = get_post_meta( $listing_id, '_job_cover', true );
				$cover     = is_array( $raw_cover ) ? (string) reset( $raw_cover ) : (string) $raw_cover;
			}
			if ( $cover ) {
				update_post_meta( $trip_id, '_guru_trip_cover', esc_url_raw( $cover ) );
			}
		}

		$trips_url = function_exists( 'wc_get_account_endpoint_url' )
			? add_query_arg( 'trip_id', $trip_id, wc_get_account_endpoint_url( 'trips' ) )
			: add_query_arg( 'trip_id', $trip_id, home_url( '/my-account-2/trips/' ) );

		wp_send_json_success(
			array(
				'trip'       => self::get_enriched_trip_data( get_post( $trip_id ) ),
				'day_number' => isset( $days[ $day_index ]['day_number'] ) ? (int) $days[ $day_index ]['day_number'] : ( $day_index + 1 ),
				'trips_url'  => $trips_url,
			)
		);
	}

	/**
	 * Injects "+ ADD TO TRIP" button before Directions and the Add to a Trip panel
	 * on individual offering/listing pages (7.1).
	 */
	public static function render_listing_add_to_trip_assets() {
		if ( is_admin() || ! is_singular( 'job_listing' ) ) {
			return;
		}

		$listing_id = get_queried_object_id();
		$can_trips  = self::user_can_use_trips();
		$trips      = $can_trips ? self::get_user_trips( get_current_user_id() ) : array();
		$islands    = get_posts(
			array(
				'post_type'      => 'guru_island',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$island_names = array();
		foreach ( $islands as $isl ) {
			$island_names[] = html_entity_decode( $isl->post_title, ENT_QUOTES, 'UTF-8' );
		}
		?>
		<style id="guru-add-to-trip-css">
			.guru-trip-qa-item {
				position: relative !important;
			}
			.quick-listing-actions ul.cts-carousel li.guru-trip-qa-item > a.guru-add-to-trip-btn {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				white-space: nowrap;
				cursor: pointer;
			}
			.guru-trip-panel {
				position: absolute;
				top: calc(100% + 10px);
				left: 0;
				width: 340px;
				max-width: calc(100vw - 32px);
				background: #ffffff;
				border: 1px solid #13266E;
				box-shadow: 0 12px 30px rgba(15, 23, 42, 0.16);
				padding: 20px;
				z-index: 9999;
				display: none;
				text-align: left;
				border-radius: 0;
			}
			.guru-trip-panel.is-open {
				display: block;
			}
			.guru-trip-panel-head {
				display: flex;
				align-items: center;
				justify-content: space-between;
				padding-bottom: 12px;
				border-bottom: 1px solid #e2e8f0;
				margin-bottom: 10px;
			}
			.guru-trip-panel-title {
				margin: 0;
				font-size: 17px;
				font-weight: 600;
				color: #0f172a;
			}
			.guru-trip-panel-close {
				background: none;
				border: none;
				font-size: 20px;
				line-height: 1;
				color: #64748b;
				cursor: pointer;
				padding: 0 4px;
			}
			.guru-trip-radio-list {
				max-height: 190px;
				overflow-y: auto;
			}
			.guru-trip-radio-row {
				display: flex;
				align-items: flex-start;
				gap: 10px;
				padding: 10px 0;
				border-bottom: 1px solid #e2e8f0;
				cursor: pointer;
				margin: 0;
			}
			.guru-trip-radio-row input[type="radio"] {
				margin-top: 4px;
				accent-color: #13266E;
			}
			.guru-trip-radio-name {
				display: block;
				font-size: 14px;
				font-weight: 600;
				color: #0f172a;
			}
			.guru-trip-radio-dates {
				display: block;
				font-size: 12px;
				color: #64748b;
				margin-top: 2px;
			}
			.guru-trip-new-toggle {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				background: none;
				border: none;
				color: #13266E;
				font-size: 13px;
				font-weight: 600;
				padding: 12px 0;
				cursor: pointer;
			}
			.guru-trip-new-form {
				background: #f8fafc;
				border: 1px solid #e2e8f0;
				padding: 12px;
				margin-bottom: 12px;
				display: none;
			}
			.guru-trip-new-form.is-open {
				display: block;
			}
			.guru-trip-new-form input,
			.guru-trip-new-form select {
				width: 100%;
				padding: 8px 10px;
				border: 1px solid #cbd5e1;
				font-size: 13px;
				margin-bottom: 8px;
				background: #ffffff;
			}
			.guru-trip-new-dates {
				display: grid;
				grid-template-columns: 1fr 1fr;
				gap: 8px;
			}
			.guru-trip-create-btn {
				width: 100%;
				background: #13266E;
				color: #ffffff;
				border: none;
				padding: 8px 12px;
				font-size: 12px;
				font-weight: 600;
				text-transform: uppercase;
				letter-spacing: 0.06em;
				cursor: pointer;
			}
			.guru-trip-day-label {
				display: block;
				font-size: 10px;
				font-weight: 700;
				letter-spacing: 0.1em;
				text-transform: uppercase;
				color: #64748b;
				margin: 6px 0 6px;
			}
			.guru-trip-day-select {
				width: 100%;
				border: none;
				border-bottom: 1px solid #94a3b8;
				padding: 8px 4px;
				font-size: 14px;
				color: #0f172a;
				background: transparent;
				margin-bottom: 16px;
			}
			.guru-trip-submit-btn {
				width: 100%;
				background: #13266E;
				color: #ffffff;
				border: none;
				padding: 12px 16px;
				font-size: 11px;
				font-weight: 700;
				letter-spacing: 0.12em;
				text-transform: uppercase;
				cursor: pointer;
			}
			.guru-trip-submit-btn:disabled {
				opacity: 0.55;
				cursor: not-allowed;
			}
			.guru-trip-feedback {
				margin-top: 10px;
				font-size: 12px;
				line-height: 1.5;
			}
			.guru-trip-feedback.is-ok {
				color: #065f46;
			}
			.guru-trip-feedback.is-err {
				color: #991b1b;
			}
		</style>

		<script id="guru-add-to-trip-js">
			(function () {
				var cfg = {
					listingId: <?php echo (int) $listing_id; ?>,
					canTrips: <?php echo $can_trips ? 'true' : 'false'; ?>,
					ajaxUrl: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
					nonce: <?php echo wp_json_encode( wp_create_nonce( 'guru_trips_nonce' ) ); ?>,
					upgradeUrl: <?php echo wp_json_encode( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>,
					trips: <?php echo wp_json_encode( $trips ); ?>,
					islands: <?php echo wp_json_encode( $island_names ); ?>
				};

				function esc(s) {
					return String(s || '')
						.replace(/&/g, '&amp;')
						.replace(/</g, '&lt;')
						.replace(/>/g, '&gt;')
						.replace(/"/g, '&quot;');
				}

				function initActionBar() {
					var list = document.querySelector('.quick-listing-actions ul.cts-carousel');
					if (!list || list.querySelector('.guru-trip-qa-item')) return;

					// Allow dropdown panel to overflow the quick-actions container.
					var qla = list.closest('.quick-listing-actions');
					if (qla) qla.style.overflow = 'visible';
					list.style.overflow = 'visible';

					var li = document.createElement('li');
					li.className = 'guru-trip-qa-item';

					var btn = document.createElement('a');
					btn.href = '#';
					btn.className = 'guru-add-to-trip-btn';
					btn.innerHTML = '<i class="mi add"></i><span>Add to trip</span>';
					li.appendChild(btn);

					var panel = document.createElement('div');
					panel.className = 'guru-trip-panel';
					li.appendChild(panel);

					// Insert as very first item before Directions.
					list.insertBefore(li, list.firstChild);

					var selectedTripId = cfg.trips.length ? cfg.trips[0].id : 0;

					function renderPanel() {
						if (!cfg.canTrips) {
							panel.innerHTML =
								'<div class="guru-trip-panel-head">' +
									'<h4 class="guru-trip-panel-title">Add to a trip</h4>' +
									'<button type="button" class="guru-trip-panel-close">&times;</button>' +
								'</div>' +
								'<p style="font-size:13px;color:#475569;margin:0 0 14px;">Trip planning is exclusive to Seeker + members.</p>' +
								'<a href="' + esc(cfg.upgradeUrl) + '" class="guru-trip-submit-btn" style="display:block;text-align:center;text-decoration:none;">JOIN SEEKER +</a>';
							return;
						}

						var tripsHtml = '';
						if (cfg.trips.length) {
							cfg.trips.forEach(function (t) {
								var chk = (t.id === selectedTripId) ? ' checked' : '';
								tripsHtml +=
									'<label class="guru-trip-radio-row">' +
										'<input type="radio" name="guru_selected_trip" value="' + t.id + '"' + chk + ' />' +
										'<span>' +
											'<span class="guru-trip-radio-name">' + esc(t.title) + '</span>' +
											'<span class="guru-trip-radio-dates">' + esc(t.date_range) + '</span>' +
										'</span>' +
									'</label>';
							});
						} else {
							tripsHtml = '<p style="font-size:13px;color:#64748b;margin:8px 0;">No trips yet. Create one below.</p>';
						}

						var selectedTrip = cfg.trips.find(function (t) { return t.id === selectedTripId; });
						var dayOpts = '';
						if (selectedTrip && selectedTrip.days && selectedTrip.days.length) {
							selectedTrip.days.forEach(function (d) {
								dayOpts += '<option value="' + d.index + '">' + esc(d.label) + '</option>';
							});
						} else {
							dayOpts = '<option value="0">Select or create a trip first</option>';
						}

						var islandOpts = '<option value="">Select island (optional)</option>';
						cfg.islands.forEach(function (name) {
							islandOpts += '<option value="' + esc(name) + '">' + esc(name) + '</option>';
						});

						panel.innerHTML =
							'<div class="guru-trip-panel-head">' +
								'<h4 class="guru-trip-panel-title">Add to a trip</h4>' +
								'<button type="button" class="guru-trip-panel-close">&times;</button>' +
							'</div>' +
							'<div class="guru-trip-radio-list">' + tripsHtml + '</div>' +
							'<button type="button" class="guru-trip-new-toggle">+ New trip</button>' +
							'<div class="guru-trip-new-form">' +
								'<input type="text" class="guru-nt-title" placeholder="Trip name (e.g. Saint Lucia in March)" />' +
								'<div class="guru-trip-new-dates">' +
									'<input type="date" class="guru-nt-start" />' +
									'<input type="date" class="guru-nt-end" />' +
								'</div>' +
								'<select class="guru-nt-island">' + islandOpts + '</select>' +
								'<button type="button" class="guru-trip-create-btn">Create Trip</button>' +
							'</div>' +
							'<label class="guru-trip-day-label">DAY</label>' +
							'<select class="guru-trip-day-select">' + dayOpts + '</select>' +
							'<button type="button" class="guru-trip-submit-btn"' + (selectedTrip ? '' : ' disabled') + '>ADD TO TRIP</button>' +
							'<div class="guru-trip-feedback"></div>';
					}

					renderPanel();

					btn.addEventListener('click', function (e) {
						e.preventDefault();
						e.stopPropagation();
						panel.classList.toggle('is-open');
					});

					document.addEventListener('click', function (e) {
						if (!li.contains(e.target)) {
							panel.classList.remove('is-open');
						}
					});

					panel.addEventListener('click', function (e) {
						if (e.target.classList.contains('guru-trip-panel-close')) {
							panel.classList.remove('is-open');
							return;
						}
						if (e.target.classList.contains('guru-trip-new-toggle')) {
							var nf = panel.querySelector('.guru-trip-new-form');
							if (nf) nf.classList.toggle('is-open');
							return;
						}
						if (e.target.classList.contains('guru-trip-create-btn')) {
							var title = panel.querySelector('.guru-nt-title').value.trim();
							var start = panel.querySelector('.guru-nt-start').value;
							var end = panel.querySelector('.guru-nt-end').value;
							var island = panel.querySelector('.guru-nt-island').value;
							var fb = panel.querySelector('.guru-trip-feedback');
							if (!title) {
								fb.className = 'guru-trip-feedback is-err';
								fb.textContent = 'Please enter a trip name.';
								return;
							}
							e.target.disabled = true;
							var fd = new FormData();
							fd.append('action', 'guru_trip_create');
							fd.append('nonce', cfg.nonce);
							fd.append('title', title);
							fd.append('start_date', start);
							fd.append('end_date', end);
							if (island) fd.append('islands[]', island);

							fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
								.then(function (r) { return r.json(); })
								.then(function (res) {
									if (res && res.success && res.data && res.data.trip) {
										cfg.trips.unshift(res.data.trip);
										selectedTripId = res.data.trip.id;
										renderPanel();
									} else {
										e.target.disabled = false;
										fb.className = 'guru-trip-feedback is-err';
										fb.textContent = (res && res.data && res.data.message) ? res.data.message : 'Could not create trip.';
									}
								});
							return;
						}
						if (e.target.classList.contains('guru-trip-submit-btn')) {
							var daySel = panel.querySelector('.guru-trip-day-select');
							var dayIdx = daySel ? daySel.value : 0;
							var fb2 = panel.querySelector('.guru-trip-feedback');
							e.target.disabled = true;

							var fd2 = new FormData();
							fd2.append('action', 'guru_trip_add_item');
							fd2.append('nonce', cfg.nonce);
							fd2.append('trip_id', selectedTripId);
							fd2.append('day_index', dayIdx);
							fd2.append('listing_id', cfg.listingId);

							fetch(cfg.ajaxUrl, { method: 'POST', body: fd2, credentials: 'same-origin' })
								.then(function (r) { return r.json(); })
								.then(function (res) {
									e.target.disabled = false;
									if (res && res.success && res.data) {
										fb2.className = 'guru-trip-feedback is-ok';
										fb2.innerHTML = 'Added to Day ' + res.data.day_number + ' of <strong>' + esc(res.data.trip.title) + '</strong>. <a href="' + esc(res.data.trips_url) + '" style="color:#13266E;font-weight:600;text-decoration:underline;">Open Trip &rarr;</a>';
									} else {
										fb2.className = 'guru-trip-feedback is-err';
										fb2.textContent = (res && res.data && res.data.message) ? res.data.message : 'Could not add to trip.';
									}
								});
						}
					});

					panel.addEventListener('change', function (e) {
						if (e.target.name === 'guru_selected_trip') {
							selectedTripId = parseInt(e.target.value, 10) || 0;
							renderPanel();
						}
					});
				}

				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', initActionBar);
				} else {
					initActionBar();
				}
			})();
		</script>
		<?php
	}

	/**
	 * Verifies trip ownership for AJAX mutations.
	 *
	 * @param int $trip_id Trip ID.
	 * @return WP_Post|null
	 */
	private static function get_owned_trip_or_die( $trip_id ) {
		$user_id   = get_current_user_id();
		$trip_post = get_post( absint( $trip_id ) );
		if ( ! $trip_post || self::CPT_SLUG !== $trip_post->post_type || ( (int) $trip_post->post_author !== $user_id && ! current_user_can( 'manage_options' ) ) ) {
			wp_send_json_error( array( 'message' => 'Trip not found.' ), 404 );
		}
		return $trip_post;
	}

	/**
	 * AJAX: Permanently deletes a trip (creator or Administrator).
	 */
	public static function ajax_delete_trip() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		self::get_owned_trip_or_die( $trip_id );
		wp_delete_post( $trip_id, true );
		$trips_url = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'trips' ) : home_url( '/my-account-2/trips/' );
		wp_send_json_success( array( 'deleted' => true, 'trips_url' => $trips_url ) );
	}

	/**
	 * AJAX: Removes an offering from a trip day.
	 */
	public static function ajax_remove_item() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$day_index = isset( $_POST['day_index'] ) ? absint( $_POST['day_index'] ) : 0;
		$item_idx  = isset( $_POST['item_index'] ) ? absint( $_POST['item_index'] ) : 0;
		self::get_owned_trip_or_die( $trip_id );

		$days = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days = is_array( $days ) ? array_values( $days ) : array();
		if ( isset( $days[ $day_index ]['items'][ $item_idx ] ) ) {
			array_splice( $days[ $day_index ]['items'], $item_idx, 1 );
			update_post_meta( $trip_id, '_guru_trip_days', $days );
		}
		wp_send_json_success( array( 'trip' => self::get_enriched_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Reorders offerings within a day.
	 */
	public static function ajax_reorder_items() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$day_index = isset( $_POST['day_index'] ) ? absint( $_POST['day_index'] ) : 0;
		$order     = isset( $_POST['order'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['order'] ) ) : array();
		self::get_owned_trip_or_die( $trip_id );

		$days = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days = is_array( $days ) ? array_values( $days ) : array();
		if ( isset( $days[ $day_index ]['items'] ) && is_array( $days[ $day_index ]['items'] ) ) {
			$orig      = $days[ $day_index ]['items'];
			$reordered = array();
			foreach ( $order as $old_idx ) {
				if ( isset( $orig[ $old_idx ] ) ) {
					$reordered[] = $orig[ $old_idx ];
				}
			}
			if ( count( $reordered ) === count( $orig ) ) {
				$days[ $day_index ]['items'] = $reordered;
				update_post_meta( $trip_id, '_guru_trip_days', $days );
			}
		}
		wp_send_json_success( array( 'trip' => self::get_enriched_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Saves a user-entered cost estimate for an offering.
	 */
	public static function ajax_save_item_cost() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$day_index = isset( $_POST['day_index'] ) ? absint( $_POST['day_index'] ) : 0;
		$item_idx  = isset( $_POST['item_index'] ) ? absint( $_POST['item_index'] ) : 0;
		$cost      = isset( $_POST['cost_usd'] ) ? max( 0, round( (float) $_POST['cost_usd'], 2 ) ) : 0;
		self::get_owned_trip_or_die( $trip_id );

		$days = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days = is_array( $days ) ? array_values( $days ) : array();
		if ( isset( $days[ $day_index ]['items'][ $item_idx ] ) ) {
			$days[ $day_index ]['items'][ $item_idx ]['cost_usd']    = $cost;
			$days[ $day_index ]['items'][ $item_idx ]['cost_source'] = 'user';
			$days[ $day_index ]['items'][ $item_idx ]['cost_basis']  = 'Your estimate';
			update_post_meta( $trip_id, '_guru_trip_days', $days );
		}
		wp_send_json_success( array( 'trip' => self::get_enriched_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Saves a day note.
	 */
	public static function ajax_save_day_note() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$day_index = isset( $_POST['day_index'] ) ? absint( $_POST['day_index'] ) : 0;
		$note      = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		self::get_owned_trip_or_die( $trip_id );

		$days = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days = is_array( $days ) ? array_values( $days ) : array();
		if ( isset( $days[ $day_index ] ) ) {
			$days[ $day_index ]['note'] = $note;
			update_post_meta( $trip_id, '_guru_trip_days', $days );
		}
		wp_send_json_success( array( 'saved' => true ) );
	}

	/**
	 * AJAX: Appends a new day to the trip itinerary.
	 */
	public static function ajax_add_day() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		self::get_owned_trip_or_die( $trip_id );

		$days      = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days      = is_array( $days ) ? array_values( $days ) : array();
		$last_day  = ! empty( $days ) ? end( $days ) : null;
		$next_num  = count( $days ) + 1;
		$next_date = ( $last_day && ! empty( $last_day['date'] ) ) ? date( 'Y-m-d', strtotime( $last_day['date'] . ' +1 day' ) ) : current_time( 'Y-m-d' );
		$islands   = get_post_meta( $trip_id, '_guru_trip_islands', true );
		$def_isl   = ( is_array( $islands ) && ! empty( $islands ) ) ? $islands[0] : '';

		$days[] = array(
			'day_number' => $next_num,
			'date'       => $next_date,
			'island'     => $last_day && ! empty( $last_day['island'] ) ? $last_day['island'] : $def_isl,
			'note'       => '',
			'items'      => array(),
		);
		update_post_meta( $trip_id, '_guru_trip_days', $days );
		update_post_meta( $trip_id, '_guru_trip_end_date', $next_date );

		wp_send_json_success( array( 'trip' => self::get_enriched_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Removes a day from the trip itinerary (keeps at least 1 day).
	 */
	public static function ajax_remove_day() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$day_index = isset( $_POST['day_index'] ) ? absint( $_POST['day_index'] ) : 0;
		self::get_owned_trip_or_die( $trip_id );

		$days = get_post_meta( $trip_id, '_guru_trip_days', true );
		$days = is_array( $days ) ? array_values( $days ) : array();
		if ( count( $days ) > 1 && isset( $days[ $day_index ] ) ) {
			array_splice( $days, $day_index, 1 );
			foreach ( $days as $i => &$d ) {
				$d['day_number'] = $i + 1;
			}
			unset( $d );
			update_post_meta( $trip_id, '_guru_trip_days', $days );
			$last = end( $days );
			if ( $last && ! empty( $last['date'] ) ) {
				update_post_meta( $trip_id, '_guru_trip_end_date', $last['date'] );
			}
		}

		wp_send_json_success( array( 'trip' => self::get_enriched_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Searches published offerings (job_listing) for "+ Add Offering".
	 */
	public static function ajax_search_offerings() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$q          = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$trip_id    = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$travellers = $trip_id > 0 ? max( 1, (int) get_post_meta( $trip_id, '_guru_trip_travellers', true ) ?: 2 ) : 2;
		$args = array(
			'post_type'      => 'job_listing',
			'post_status'    => 'publish',
			'posts_per_page' => '' === $q ? 50 : 25,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( '' !== $q ) {
			$args['s'] = $q;
		}
		$posts = get_posts( $args );
		$out   = array();
		foreach ( $posts as $p ) {
			$summary = self::get_listing_summary( $p->ID );
			$cost    = self::extract_listing_default_cost( $p->ID, $travellers );
			$out[]   = array_merge( $summary, $cost );
		}
		wp_send_json_success( array( 'items' => $out ) );
	}

	/**
	 * AJAX: Saves the entire Trip Planner state (days, items, costs, notes) in one fast request.
	 */
	public static function ajax_save_all() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		self::get_owned_trip_or_die( $trip_id );

		$raw_json = isset( $_POST['days_json'] ) ? wp_unslash( $_POST['days_json'] ) : '[]';
		$decoded  = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			wp_send_json_error( array( 'message' => 'Invalid trip data.' ), 400 );
		}

		$clean_days  = array();
		$first_thumb = '';
		foreach ( array_values( $decoded ) as $i => $d ) {
			$items = array();
			if ( ! empty( $d['items'] ) && is_array( $d['items'] ) ) {
				foreach ( $d['items'] as $it ) {
					$lid = isset( $it['listing_id'] ) ? absint( $it['listing_id'] ) : 0;
					if ( ! $lid ) {
						continue;
					}
					if ( '' === $first_thumb && ! empty( $it['thumb'] ) ) {
						$first_thumb = esc_url_raw( $it['thumb'] );
					}
					$has_cost = isset( $it['cost_usd'] ) && null !== $it['cost_usd'] && '' !== $it['cost_usd'] && is_numeric( $it['cost_usd'] );
					$items[]  = array(
						'listing_id'  => $lid,
						'cost_usd'    => $has_cost ? max( 0, round( (float) $it['cost_usd'], 2 ) ) : null,
						'cost_source' => isset( $it['cost_source'] ) ? sanitize_key( $it['cost_source'] ) : ( $has_cost ? 'user' : 'none' ),
						'cost_basis'  => isset( $it['cost_basis'] ) ? sanitize_text_field( $it['cost_basis'] ) : '',
					);
				}
			}
			$clean_days[] = array(
				'day_number' => $i + 1,
				'date'       => isset( $d['date'] ) ? sanitize_text_field( $d['date'] ) : '',
				'island'     => isset( $d['island'] ) ? sanitize_text_field( $d['island'] ) : '',
				'note'       => isset( $d['note'] ) ? sanitize_textarea_field( $d['note'] ) : '',
				'items'      => $items,
			);
		}

		update_post_meta( $trip_id, '_guru_trip_days', $clean_days );
		$last = end( $clean_days );
		if ( $last && ! empty( $last['date'] ) ) {
			update_post_meta( $trip_id, '_guru_trip_end_date', $last['date'] );
		}
		if ( '' === (string) get_post_meta( $trip_id, '_guru_trip_cover', true ) && '' !== $first_thumb ) {
			update_post_meta( $trip_id, '_guru_trip_cover', $first_thumb );
		}

		wp_send_json_success( array( 'trip' => self::get_enriched_trip_data( get_post( $trip_id ) ) ) );
	}

	/**
	 * AJAX: Sends a "Ask a Guru to refine this trip" request to the site concierge/admin.
	 */
	public static function ajax_ask_guru() {
		check_ajax_referer( 'guru_trips_nonce', 'nonce' );
		if ( ! self::user_can_use_trips() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}

		$trip_id   = isset( $_POST['trip_id'] ) ? absint( $_POST['trip_id'] ) : 0;
		$trip_post = self::get_owned_trip_or_die( $trip_id );
		$message   = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$user      = wp_get_current_user();
		$trip      = self::format_trip_data( $trip_post );

		$to      = get_option( 'admin_email' );
		$subject = sprintf( 'Trip Refinement Request: %s (%s)', $trip['title'], $user->display_name );
		$body    = sprintf(
			"Member: %s (%s)\nTrip: %s\nDates: %s\nDestinations: %s\nTravellers: %d\nOfferings: %d\n\nMember Notes:\n%s\n",
			$user->display_name,
			$user->user_email,
			$trip['title'],
			$trip['date_range'],
			! empty( $trip['islands'] ) ? implode( ', ', $trip['islands'] ) : 'Caribbean',
			$trip['travellers'],
			$trip['offering_count'],
			$message ? $message : '(No additional notes provided)'
		);
		@wp_mail( $to, $subject, $body );

		wp_send_json_success( array( 'message' => 'Your request has been sent to our Caribbean Guru concierge team!' ) );
	}

	/**
	 * Returns enriched metadata for a single listing (thumbnail, category, town, keys, lat/lng).
	 *
	 * @param int $listing_id Listing ID.
	 * @return array<string, mixed>
	 */
	public static function get_listing_summary( $listing_id ) {
		$listing_id = absint( $listing_id );
		$title      = get_the_title( $listing_id );
		$thumb      = get_the_post_thumbnail_url( $listing_id, 'thumbnail' );
		if ( ! $thumb ) {
			$raw_cover = get_post_meta( $listing_id, '_job_cover', true );
			$thumb     = is_array( $raw_cover ) ? (string) reset( $raw_cover ) : (string) $raw_cover;
		}
		$cats     = wp_get_post_terms( $listing_id, 'job_listing_category', array( 'fields' => 'names' ) );
		$cat_name = ( ! is_wp_error( $cats ) && ! empty( $cats ) ) ? $cats[0] : ucfirst( (string) get_post_meta( $listing_id, '_case27_listing_type', true ) ?: 'Offering' );
		$town     = (string) get_post_meta( $listing_id, '_job_location', true );
		$lat      = (float) get_post_meta( $listing_id, 'geolocation_lat', true );
		$lng      = (float) get_post_meta( $listing_id, 'geolocation_long', true );

		// Keys availability check (per-listing or global).
		$keys_avail = 0;
		$tiers      = get_post_meta( $listing_id, '_guru_keys_tiers', true );
		if ( is_array( $tiers ) ) {
			foreach ( $tiers as $t ) {
				$keys_avail += isset( $t['qty'] ) ? max( 0, (int) $t['qty'] ) : 0;
			}
		}
		if ( 0 === $keys_avail ) {
			$global = get_option( 'guru_global_keys_tiers', array() );
			if ( is_array( $global ) ) {
				foreach ( $global as $t ) {
					$keys_avail += isset( $t['qty'] ) ? max( 0, (int) $t['qty'] ) : 0;
				}
			}
		}

		return array(
			'id'             => $listing_id,
			'title'          => $title ? $title : 'Offering #' . $listing_id,
			'url'            => get_permalink( $listing_id ),
			'thumb'          => $thumb,
			'category'       => $cat_name,
			'town'           => $town,
			'keys_available' => $keys_avail > 0,
			'keys_count'     => $keys_avail,
			'lat'            => $lat,
			'lng'            => $lng,
		);
	}

	/**
	 * Enriches formatted trip data with listing details, subtotals, missing cost count, and key count.
	 *
	 * @param WP_Post $post Trip post.
	 * @return array<string, mixed>
	 */
	public static function get_enriched_trip_data( $post ) {
		$trip         = self::format_trip_data( $post );
		$total_cost   = 0.0;
		$missing_cost = 0;
		$keys_count   = 0;
		$pos          = 0;

		foreach ( $trip['days'] as &$day ) {
			$day_cost   = 0.0;
			$new_items  = array();
			$ts         = ! empty( $day['date'] ) ? strtotime( $day['date'] ) : false;
			$day['weekday_date'] = $ts ? date_i18n( 'l j F', $ts ) : '';

			foreach ( $day['items'] as $idx => $item ) {
				$pos++;
				$lid     = isset( $item['listing_id'] ) ? absint( $item['listing_id'] ) : 0;
				$summary = self::get_listing_summary( $lid );
				$c_val   = ( isset( $item['cost_usd'] ) && null !== $item['cost_usd'] && '' !== $item['cost_usd'] ) ? (float) $item['cost_usd'] : null;

				if ( null === $c_val ) {
					$missing_cost++;
				} else {
					$day_cost   += $c_val;
					$total_cost += $c_val;
				}
				if ( ! empty( $summary['keys_available'] ) ) {
					$keys_count++;
				}

				$new_items[] = array(
					'item_index'     => $idx,
					'position'       => $pos,
					'listing_id'     => $lid,
					'title'          => $summary['title'],
					'url'            => $summary['url'],
					'thumb'          => $summary['thumb'],
					'category'       => $summary['category'],
					'town'           => $summary['town'],
					'keys_available' => $summary['keys_available'],
					'lat'            => $summary['lat'],
					'lng'            => $summary['lng'],
					'cost_usd'       => $c_val,
					'cost_source'    => isset( $item['cost_source'] ) ? (string) $item['cost_source'] : 'none',
					'cost_basis'     => isset( $item['cost_basis'] ) ? (string) $item['cost_basis'] : '',
				);
			}
			$day['items']    = $new_items;
			$day['day_cost'] = round( $day_cost, 2 );
		}
		unset( $day );

		$trip['total_cost']         = round( $total_cost, 2 );
		$trip['per_person_cost']    = round( $total_cost / max( 1, $trip['travellers'] ), 2 );
		$trip['missing_cost_count'] = $missing_cost;
		$trip['keys_count']         = $keys_count;
		return $trip;
	}

	/**
	 * Renders the Trips Account Tab (7.2 My trips OR 7.3 Trip planner when ?trip_id= is present).
	 */
	public static function render_account_trips_tab() {
		if ( ! is_user_logged_in() || ! self::user_can_use_trips() ) {
			echo '<p>Trips are available exclusively to Seeker + members.</p>';
			return;
		}

		$user_id   = get_current_user_id();
		$trips_url = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'trips' ) : home_url( '/my-account-2/trips/' );
		$trip_id   = isset( $_GET['trip_id'] ) ? absint( $_GET['trip_id'] ) : 0;

		if ( $trip_id > 0 ) {
			$trip_post = get_post( $trip_id );
			if ( $trip_post && self::CPT_SLUG === $trip_post->post_type && ( (int) $trip_post->post_author === $user_id || current_user_can( 'manage_options' ) ) ) {
				self::render_trip_planner_view( $trip_post, $trips_url );
				return;
			}
		}

		self::render_my_trips_grid( $user_id, $trips_url );
	}

	/**
	 * Renders 7.2 My Trips card grid + "+ New Trip" modal.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $trips_url Base Trips tab URL.
	 */
	private static function render_my_trips_grid( $user_id, $trips_url ) {
		$trips   = self::get_user_trips( $user_id );
		$islands = get_posts(
			array(
				'post_type'      => 'guru_island',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$island_names = array();
		foreach ( $islands as $isl ) {
			$island_names[] = html_entity_decode( $isl->post_title, ENT_QUOTES, 'UTF-8' );
		}
		?>
		<style id="guru-my-trips-css">
			.guru-mt-wrap { max-width: 1080px; margin: 0 auto; }
			.guru-mt-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 24px; }
			.guru-mt-title { margin: 0; font-size: 30px; font-weight: 400; color: #0f172a; }
			.guru-mt-new-btn { background: #13266E; color: #ffffff; border: none; padding: 12px 22px; font-size: 11px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; cursor: pointer; border-radius: 0; }
			.guru-mt-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 24px; }
			.guru-mt-card { position: relative; display: block; text-decoration: none; color: inherit; background: #ffffff; border: 1px solid #e2e8f0; transition: box-shadow 0.2s ease; }
			.guru-mt-card:hover { box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08); }
			.guru-mt-del-card-btn { position: absolute; top: 10px; right: 10px; z-index: 5; width: 28px; height: 28px; background: rgba(255, 255, 255, 0.94); color: #991b1b; border: 1px solid #fecaca; font-size: 16px; line-height: 1; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; border-radius: 0; }
			.guru-mt-del-card-btn:hover { background: #dc2626; color: #ffffff; border-color: #dc2626; }
			.guru-mt-cover { width: 100%; height: 185px; object-fit: cover; display: block; background: #e2e8f0; }
			.guru-mt-cover-fallback { width: 100%; height: 185px; background: #eef2f6; display: flex; align-items: center; justify-content: center; color: #13266E; font-size: 12px; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; }
			.guru-mt-card-body { padding: 14px 16px 18px; }
			.guru-mt-card-title { margin: 0 0 6px; font-size: 17px; font-weight: 500; color: #0f172a; }
			.guru-mt-card-meta { font-size: 12px; color: #64748b; line-height: 1.5; }
			.guru-mt-start-card { border: 1px dashed #94a3b8; background: #ffffff; min-height: 265px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; color: #13266E; cursor: pointer; font-size: 14px; font-weight: 500; }
			.guru-mt-start-card:hover { background: #f8fafc; border-color: #13266E; }
			.guru-mt-modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 99999; display: none; align-items: center; justify-content: center; padding: 16px; }
			.guru-mt-modal-backdrop.is-open { display: flex; }
			.guru-mt-modal { background: #ffffff; width: 100%; max-width: 640px; padding: 28px 32px; border: 1px solid #13266E; }
			.guru-mt-modal h3 { margin: 0 0 18px; color: #13266E; font-size: 20px; }
			.guru-mt-field { margin-bottom: 14px; }
			.guru-mt-field > label { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #475569; margin-bottom: 6px; }
			.guru-mt-field input:not([type="checkbox"]) { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; font-size: 14px; }
			.guru-mt-islands-box { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 18px; max-height: 200px; overflow-y: auto; border: 1px solid #e2e8f0; padding: 12px 14px; background: #f8fafc; }
			.guru-mt-islands-box label { display: flex; align-items: center; gap: 10px; font-size: 14px; font-weight: 400; color: #0f172a; text-transform: none; letter-spacing: 0; margin: 0; cursor: pointer; white-space: nowrap; }
			.guru-mt-islands-box input[type="checkbox"] { width: 16px !important; height: 16px !important; min-width: 16px; padding: 0 !important; margin: 0 !important; flex-shrink: 0; accent-color: #13266E; cursor: pointer; }
			@media (max-width: 900px) { .guru-mt-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
			@media (max-width: 600px) { .guru-mt-grid { grid-template-columns: 1fr; } }
		</style>

		<div class="guru-mt-wrap">
			<div class="guru-mt-head">
				<h2 class="guru-mt-title">My trips</h2>
				<button type="button" class="guru-mt-new-btn" id="guru-open-new-trip-btn">+ NEW TRIP</button>
			</div>

			<div class="guru-mt-grid">
				<?php foreach ( $trips as $t ) : ?>
					<?php
					$open_url = add_query_arg( 'trip_id', $t['id'], $trips_url );
					$dest_str = ! empty( $t['islands'] ) ? implode( ', ', $t['islands'] ) : 'Caribbean';
					?>
					<a href="<?php echo esc_url( $open_url ); ?>" class="guru-mt-card" data-trip-id="<?php echo (int) $t['id']; ?>">
						<button type="button" class="guru-mt-del-card-btn" data-trip-id="<?php echo (int) $t['id']; ?>" title="Delete Trip">&times;</button>
						<?php if ( ! empty( $t['cover'] ) ) : ?>
							<img src="<?php echo esc_url( $t['cover'] ); ?>" alt="<?php echo esc_attr( $t['title'] ); ?>" class="guru-mt-cover" />
						<?php else : ?>
							<div class="guru-mt-cover-fallback"><?php echo esc_html( $dest_str ); ?></div>
						<?php endif; ?>
						<div class="guru-mt-card-body">
							<h3 class="guru-mt-card-title"><?php echo esc_html( $t['title'] ); ?></h3>
							<div class="guru-mt-card-meta">
								<div><?php echo esc_html( $t['date_range'] ); ?></div>
								<div><?php echo esc_html( $dest_str . ' · ' . (int) $t['offering_count'] . ' ' . ( 1 === (int) $t['offering_count'] ? 'offering' : 'offerings' ) ); ?></div>
							</div>
						</div>
					</a>
				<?php endforeach; ?>

				<button type="button" class="guru-mt-start-card" id="guru-start-new-trip-card">
					<span style="font-size:20px;line-height:1;">+</span>
					<span>Start a new trip</span>
				</button>
			</div>
		</div>

		<div class="guru-mt-modal-backdrop" id="guru-new-trip-modal">
			<div class="guru-mt-modal">
				<div style="display:flex;justify-content:space-between;align-items:center;">
					<h3>Start a new trip</h3>
					<button type="button" id="guru-close-new-trip-btn" style="background:none;border:none;font-size:22px;cursor:pointer;">&times;</button>
				</div>
				<form id="guru-new-trip-form">
					<div class="guru-mt-field">
						<label>Trip Name</label>
						<input type="text" name="title" required placeholder="e.g. Saint Lucia in March" />
					</div>
					<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
						<div class="guru-mt-field">
							<label>Start Date</label>
							<input type="date" name="start_date" required />
						</div>
						<div class="guru-mt-field">
							<label>End Date</label>
							<input type="date" name="end_date" required />
						</div>
					</div>
					<div class="guru-mt-field">
						<label>Number of Travellers</label>
						<input type="number" name="travellers" min="1" value="2" required />
					</div>
					<div class="guru-mt-field">
						<label>Destinations (Select one or more islands)</label>
						<div class="guru-mt-islands-box">
							<?php foreach ( $island_names as $iname ) : ?>
								<label><input type="checkbox" name="islands[]" value="<?php echo esc_attr( $iname ); ?>" /> <span><?php echo esc_html( $iname ); ?></span></label>
							<?php endforeach; ?>
						</div>
					</div>
					<button type="submit" class="guru-mt-new-btn" style="width:100%;">CREATE TRIP</button>
				</form>
			</div>
		</div>

		<script>
		(function(){
			var modal = document.getElementById('guru-new-trip-modal');
			var open1 = document.getElementById('guru-open-new-trip-btn');
			var open2 = document.getElementById('guru-start-new-trip-card');
			var close = document.getElementById('guru-close-new-trip-btn');
			var form  = document.getElementById('guru-new-trip-form');
			function openM(){ if(modal) modal.classList.add('is-open'); }
			function closeM(){ if(modal) modal.classList.remove('is-open'); }
			if(open1) open1.addEventListener('click', openM);
			if(open2) open2.addEventListener('click', openM);
			if(close) close.addEventListener('click', closeM);
			if(form){
				form.addEventListener('submit', function(e){
					e.preventDefault();
					var fd = new FormData(form);
					fd.append('action', 'guru_trip_create');
					fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'guru_trips_nonce' ) ); ?>);
					fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
						.then(function(r){ return r.json(); })
						.then(function(res){
							if(res && res.success && res.data && res.data.trip){
								window.location.href = <?php echo wp_json_encode( $trips_url ); ?> + '?trip_id=' + res.data.trip.id;
							}
						});
				});
			}
			document.querySelectorAll('.guru-mt-del-card-btn').forEach(function(btn){
				btn.addEventListener('click', function(e){
					e.preventDefault();
					e.stopPropagation();
					if(!confirm('Delete this trip? This cannot be undone.')) return;
					btn.disabled = true;
					var card = btn.closest('.guru-mt-card');
					var fd = new FormData();
					fd.append('action', 'guru_trip_delete');
					fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'guru_trips_nonce' ) ); ?>);
					fd.append('trip_id', btn.dataset.tripId);
					fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
						.then(function(r){ return r.json(); })
						.then(function(res){
							if(res && res.success && card){
								card.remove();
							} else {
								btn.disabled = false;
							}
						});
				});
			});
		})();
		</script>
		<?php
	}

	/**
	 * Renders 7.3 Day-by-Day Trip Planner view.
	 *
	 * @param WP_Post $trip_post Trip post.
	 * @param string  $trips_url Base Trips URL.
	 */
	private static function render_trip_planner_view( $trip_post, $trips_url ) {
		$trip = self::get_enriched_trip_data( $trip_post );
		?>
		<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
		<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
		<style id="guru-trip-planner-css">
			.guru-tp-wrap { max-width: 1140px; margin: 0 auto; }
			.guru-tp-back { display: inline-block; font-size: 12px; color: #64748b; text-decoration: none; margin-bottom: 10px; }
			.guru-tp-back:hover { color: #13266E; }
			.guru-tp-head { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 24px; }
			.guru-tp-title { margin: 0 0 4px; font-size: 32px; font-weight: 400; color: #0f172a; }
			.guru-tp-sub { font-size: 13px; color: #64748b; }
			.guru-tp-actions { display: flex; gap: 10px; flex-wrap: wrap; }
			.guru-tp-btn-outline { border: 1px solid #cbd5e1; background: #ffffff; color: #0f172a; padding: 10px 18px; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; cursor: pointer; text-decoration: none; }
			.guru-tp-btn-navy { background: #13266E; color: #ffffff; border: 1px solid #13266E; padding: 10px 18px; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; cursor: pointer; text-decoration: none; }
			.guru-tp-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(300px, 1fr); gap: 24px; align-items: start; }
			.guru-tp-day-card { background: #ffffff; border: 1px solid #cbd5e1; margin-bottom: 18px; }
			.guru-tp-day-head { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; border-bottom: 1px solid #e2e8f0; gap: 10px; flex-wrap: wrap; }
			.guru-tp-day-title { font-size: 18px; font-weight: 500; color: #0f172a; margin-right: 10px; }
			.guru-tp-day-date { font-size: 12px; color: #64748b; }
			.guru-tp-island-pill { border: 1px solid #cbd5e1; padding: 3px 10px; font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #475569; }
			.guru-tp-day-cost { font-size: 16px; font-weight: 600; color: #13266E; }
			.guru-tp-items { padding: 0 18px; }
			.guru-tp-item { display: grid; grid-template-columns: 18px 24px 62px minmax(0, 1fr) auto 22px; align-items: center; gap: 12px; padding: 14px 0; border-bottom: 1px solid #e2e8f0; background: #ffffff; }
			.guru-tp-drag { color: #94a3b8; cursor: grab; font-size: 14px; user-select: none; }
			.guru-tp-num { width: 22px; height: 22px; background: #13266E; color: #ffffff; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
			.guru-tp-thumb { width: 62px; height: 48px; object-fit: cover; background: #e2e8f0; display: block; }
			.guru-tp-item-name { font-size: 14px; font-weight: 600; color: #0f172a; text-decoration: none; }
			.guru-tp-key-badge { display: inline-block; background: #13266E; color: #ffffff; font-size: 9px; font-weight: 700; letter-spacing: 0.06em; padding: 2px 6px; margin-left: 6px; text-transform: uppercase; vertical-align: middle; }
			.guru-tp-item-meta { font-size: 12px; color: #64748b; margin-top: 2px; }
			.guru-tp-cost-col { text-align: right; }
			.guru-tp-cost-val { font-size: 14px; font-weight: 600; color: #0f172a; }
			.guru-tp-cost-basis { font-size: 11px; color: #64748b; }
			.guru-tp-add-cost-link { background: none; border: none; color: #13266E; font-size: 11px; font-weight: 700; text-decoration: underline; cursor: pointer; letter-spacing: 0.06em; text-transform: uppercase; }
			.guru-tp-remove-btn { background: none; border: none; color: #94a3b8; font-size: 16px; cursor: pointer; }
			.guru-tp-remove-btn:hover { color: #dc2626; }
			.guru-tp-add-offering-wrap { padding: 14px 18px; }
			.guru-tp-add-offering-btn { width: 100%; border: 1px dashed #94a3b8; background: #ffffff; color: #475569; padding: 10px; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; cursor: pointer; }
			.guru-tp-note-wrap { background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 12px 18px 16px; }
			.guru-tp-note-label { display: block; font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b; margin-bottom: 4px; }
			.guru-tp-note-input { width: 100%; border: none; border-bottom: 1px solid #cbd5e1; background: transparent; padding: 6px 0; font-size: 13px; color: #0f172a; }
			.guru-tp-add-day-btn { width: 100%; border: 1px solid #13266E; background: #ffffff; color: #13266E; padding: 12px; font-size: 11px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; cursor: pointer; }
			.guru-tp-side-card { background: #ffffff; border: 1px solid #cbd5e1; padding: 20px; margin-bottom: 20px; }
			.guru-tp-spend-big { font-size: 32px; font-weight: 400; color: #13266E; margin: 4px 0 2px; }
			.guru-tp-toggle-row { display: flex; gap: 6px; margin: 12px 0 14px; }
			.guru-tp-toggle-btn { border: 1px solid #cbd5e1; background: #ffffff; color: #475569; padding: 5px 12px; font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; cursor: pointer; }
			.guru-tp-toggle-btn.is-active { background: #13266E; border-color: #13266E; color: #ffffff; }
			.guru-tp-spend-row { display: flex; justify-content: space-between; font-size: 13px; padding: 6px 0; border-bottom: 1px solid #f1f5f9; }
			.guru-tp-map-tabs { display: flex; gap: 14px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; margin-bottom: 12px; flex-wrap: wrap; }
			.guru-tp-map-tab { background: none; border: none; padding: 0 0 4px; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b; cursor: pointer; border-bottom: 2px solid transparent; }
			.guru-tp-map-tab.is-active { color: #13266E; border-bottom-color: #13266E; }
			#guru-tp-map { width: 100%; height: 290px; background: #e2e8f0; }
			.guru-tp-map-foot { display: flex; justify-content: space-between; font-size: 12px; color: #475569; margin-top: 10px; }
			.guru-mt-modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); z-index: 99999; display: none; align-items: center; justify-content: center; padding: 16px; }
			.guru-mt-modal-backdrop.is-open { display: flex; }
			.guru-mt-modal { background: #ffffff; width: 100%; max-width: 560px; padding: 26px 28px; border: 1px solid #13266E; box-shadow: 0 16px 40px rgba(15, 23, 42, 0.22); }
			@media (max-width: 900px) { .guru-tp-grid { grid-template-columns: 1fr; } }
		</style>

		<div class="guru-tp-wrap" id="guru-tp-app"></div>

		<div class="guru-mt-modal-backdrop" id="guru-add-offering-modal">
			<div class="guru-mt-modal">
				<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
					<h3 style="margin:0;color:#13266E;font-size:19px;">Add Offering to Day</h3>
					<button type="button" id="guru-close-ao-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;">&times;</button>
				</div>
				<input type="text" id="guru-ao-search" placeholder="Search places, dining, experiences, events..." style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;margin-bottom:12px;font-size:14px;" />
				<div id="guru-ao-results" style="max-height:300px;overflow-y:auto;"></div>
			</div>
		</div>

		<div class="guru-mt-modal-backdrop" id="guru-ask-guru-modal">
			<div class="guru-mt-modal">
				<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
					<h3 style="margin:0;color:#13266E;font-size:19px;">Ask a Guru to refine this trip</h3>
					<button type="button" id="guru-close-ag-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;">&times;</button>
				</div>
				<p style="font-size:13px;color:#475569;margin:0 0 12px;">Share what you'd like adjusted—dining recommendations, transfers, hidden gems, or pacing—and our Caribbean Guru team will refine <strong><?php echo esc_html( $trip['title'] ); ?></strong> for you.</p>
				<textarea id="guru-ag-message" rows="4" placeholder="Tell us your preferences, dietary notes, or pace..." style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;margin-bottom:12px;font-size:14px;"></textarea>
				<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
					<a href="<?php echo esc_url( home_url( '/concierge/' ) ); ?>" style="font-size:12px;color:#13266E;text-decoration:underline;">Visit Concierge Page &rarr;</a>
					<button type="button" id="guru-ag-submit-btn" class="guru-tp-btn-navy">SEND REQUEST</button>
				</div>
				<div id="guru-ag-feedback" style="margin-top:10px;font-size:13px;"></div>
			</div>
		</div>

		<script>
		(function(){
			var trip = <?php echo wp_json_encode( $trip ); ?>;
			var tripsUrl = <?php echo wp_json_encode( $trips_url ); ?>;
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'guru_trips_nonce' ) ); ?>;
			var spendMode = 'total';
			var mapFilterDay = 'all';
			var activeDayForOffering = 0;
			var leafletMap = null;
			var leafletLayer = null;
			var hasUnsaved = false;
			var saveLabel = 'SAVE TRIP';
			var cachedOfferings = null;

			function recalcTrip(){
				var total = 0, missing = 0, keys = 0, count = 0, pos = 0;
				trip.days.forEach(function(d, idx){
					d.index = idx;
					d.day_number = idx + 1;
					var dCost = 0;
					(d.items || []).forEach(function(it, iIdx){
						pos++;
						count++;
						it.item_index = iIdx;
						it.position = pos;
						if(it.cost_usd !== null && it.cost_usd !== undefined && it.cost_usd !== ''){
							var v = Number(it.cost_usd) || 0;
							dCost += v;
							total += v;
						} else {
							missing++;
						}
						if(it.keys_available) keys++;
					});
					d.day_cost = Math.round(dCost * 100) / 100;
				});
				trip.offering_count = count;
				trip.total_cost = Math.round(total * 100) / 100;
				trip.per_person_cost = Math.round((total / Math.max(1, trip.travellers || 2)) * 100) / 100;
				trip.missing_cost_count = missing;
				trip.keys_count = keys;
			}

			function markDirty(){
				hasUnsaved = true;
				saveLabel = 'SAVE CHANGES *';
				recalcTrip();
				render();
			}

			function esc(s){
				return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
			}

			function postAjax(action, data, cb){
				var fd = new FormData();
				fd.append('action', action);
				fd.append('nonce', nonce);
				fd.append('trip_id', trip.id);
				Object.keys(data || {}).forEach(function(k){
					if (Array.isArray(data[k])) {
						data[k].forEach(function(v){ fd.append(k + '[]', v); });
					} else {
						fd.append(k, data[k]);
					}
				});
				fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(res){ if(res && res.success && cb) cb(res.data); });
			}

			function render(){
				var app = document.getElementById('guru-tp-app');
				if(!app) return;
				var destStr = (trip.islands && trip.islands.length) ? trip.islands.join(', ') : 'Caribbean';
				var mult = spendMode === 'per_person' ? (1 / Math.max(1, trip.travellers)) : 1;
				var mainSpend = Math.round(trip.total_cost * mult);

				var daysHtml = '';
				trip.days.forEach(function(d, dIdx){
					var itemsHtml = '';
					d.items.forEach(function(it, iIdx){
						var costHtml = '';
						if (it.cost_usd !== null && it.cost_usd !== undefined) {
							costHtml = '<div class="guru-tp-cost-val">US$' + Math.round(it.cost_usd) + '</div>' +
								(it.cost_basis ? '<div class="guru-tp-cost-basis">' + esc(it.cost_basis) + '</div>' : '');
						} else {
							costHtml = '<button type="button" class="guru-tp-add-cost-link" data-day="' + dIdx + '" data-item="' + iIdx + '">ADD COST</button>';
						}
						itemsHtml +=
							'<div class="guru-tp-item" draggable="true" data-day="' + dIdx + '" data-item="' + iIdx + '">' +
								'<span class="guru-tp-drag" title="Drag to reorder">&#8942;&#8942;</span>' +
								'<span class="guru-tp-num">' + it.position + '</span>' +
								(it.thumb ? '<img src="' + esc(it.thumb) + '" class="guru-tp-thumb" alt="" />' : '<div class="guru-tp-thumb"></div>') +
								'<div>' +
									'<div><a href="' + esc(it.url) + '" class="guru-tp-item-name" target="_blank">' + esc(it.title) + '</a>' +
									(it.keys_available ? '<span class="guru-tp-key-badge">KEY AVAILABLE</span>' : '') + '</div>' +
									'<div class="guru-tp-item-meta">' + esc(it.category + (it.town ? ' · ' + it.town : '')) + '</div>' +
								'</div>' +
								'<div class="guru-tp-cost-col">' + costHtml + '</div>' +
								'<button type="button" class="guru-tp-remove-btn" data-day="' + dIdx + '" data-item="' + iIdx + '" title="Remove">&times;</button>' +
							'</div>';
					});

					daysHtml +=
						'<div class="guru-tp-day-card">' +
							'<div class="guru-tp-day-head">' +
								'<div><span class="guru-tp-day-title">Day ' + d.day_number + '</span><span class="guru-tp-day-date">' + esc(d.weekday_date) + '</span></div>' +
								'<div style="display:flex;align-items:center;gap:14px;">' +
									(d.island ? '<span class="guru-tp-island-pill">' + esc(d.island) + '</span>' : '') +
									'<span class="guru-tp-day-cost">US$' + Math.round(d.day_cost) + '</span>' +
									(trip.days.length > 1 ? '<button type="button" class="guru-tp-remove-btn guru-tp-remove-day-btn" data-day="' + dIdx + '" title="Remove Day">&times;</button>' : '') +
								'</div>' +
							'</div>' +
							'<div class="guru-tp-items" data-day="' + dIdx + '">' + itemsHtml + '</div>' +
							'<div class="guru-tp-add-offering-wrap"><button type="button" class="guru-tp-add-offering-btn" data-day="' + dIdx + '">+ ADD OFFERING</button></div>' +
							'<div class="guru-tp-note-wrap">' +
								'<label class="guru-tp-note-label">DAY NOTE</label>' +
								'<input type="text" class="guru-tp-note-input" data-day="' + dIdx + '" value="' + esc(d.note) + '" placeholder="Write a note for the day" />' +
							'</div>' +
						'</div>';
				});

				var spendRows = '';
				trip.days.forEach(function(d){
					spendRows += '<div class="guru-tp-spend-row"><span>Day ' + d.day_number + '</span><strong>US$' + Math.round(d.day_cost * mult) + '</strong></div>';
				});

				var mapTabs = '<button type="button" class="guru-tp-map-tab ' + (mapFilterDay === 'all' ? 'is-active' : '') + '" data-mapday="all">WHOLE TRIP</button>';
				trip.days.forEach(function(d, idx){
					mapTabs += '<button type="button" class="guru-tp-map-tab ' + (mapFilterDay === String(idx) ? 'is-active' : '') + '" data-mapday="' + idx + '">DAY ' + d.day_number + '</button>';
				});

				app.innerHTML =
					'<a href="' + esc(tripsUrl) + '" class="guru-tp-back">&larr; My trips</a>' +
					'<div class="guru-tp-head">' +
						'<div>' +
							'<h1 class="guru-tp-title">' + esc(trip.title) + '</h1>' +
							'<div class="guru-tp-sub">' + esc(trip.date_range + ' · ' + destStr + ' · ' + trip.offering_count + ' ' + (trip.offering_count === 1 ? 'offering' : 'offerings')) + '</div>' +
						'</div>' +
						'<div class="guru-tp-actions">' +
							'<button type="button" class="guru-tp-btn-navy" id="guru-tp-save-btn" style="' + (hasUnsaved ? 'background:#0f766e;border-color:#0f766e;' : '') + '">' + esc(saveLabel) + '</button>' +
							'<button type="button" class="guru-tp-btn-outline" id="guru-tp-share-btn">SHARE</button>' +
							'<button type="button" class="guru-tp-btn-outline" id="guru-tp-ask-guru-btn">ASK A GURU TO REFINE THIS TRIP</button>' +
							'<button type="button" class="guru-tp-btn-outline" id="guru-tp-delete-btn" style="color:#991b1b;border-color:#fecaca;">DELETE TRIP</button>' +
						'</div>' +
					'</div>' +
					'<div class="guru-tp-grid">' +
						'<div>' + daysHtml + '<button type="button" class="guru-tp-add-day-btn" id="guru-tp-add-day-btn">+ ADD A DAY</button></div>' +
						'<div>' +
							'<div class="guru-tp-side-card">' +
								'<div style="font-size:14px;font-weight:600;color:#0f172a;">Estimated spend</div>' +
								'<div class="guru-tp-spend-big">US$' + mainSpend + '</div>' +
								'<div style="font-size:12px;color:#64748b;">for ' + trip.travellers + ' travellers</div>' +
								'<div class="guru-tp-toggle-row">' +
									'<button type="button" class="guru-tp-toggle-btn ' + (spendMode === 'total' ? 'is-active' : '') + '" data-mode="total">TOTAL</button>' +
									'<button type="button" class="guru-tp-toggle-btn ' + (spendMode === 'per_person' ? 'is-active' : '') + '" data-mode="per_person">PER PERSON</button>' +
								'</div>' +
								spendRows +
								'<p style="font-size:11px;color:#64748b;margin:12px 0 0;line-height:1.5;">Prices come from menus and ticket listings. Where there is no price, add your own estimate. ' + trip.missing_cost_count + ' offerings have no cost yet.</p>' +
							'</div>' +
							'<div class="guru-tp-side-card">' +
								'<div class="guru-tp-map-tabs">' + mapTabs + '</div>' +
								'<div id="guru-tp-map"></div>' +
								'<div class="guru-tp-map-foot"><span>' + trip.offering_count + ' offerings</span><span>' + trip.keys_count + ' Keys available</span></div>' +
							'</div>' +
						'</div>' +
					'</div>';

				bindEvents();
				renderMap();
			}

			function renderMap(){
				var mapEl = document.getElementById('guru-tp-map');
				if(!mapEl || !window.L) return;
				if(!leafletMap){
					leafletMap = L.map(mapEl).setView([13.9094, -60.9789], 10);
					L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap' }).addTo(leafletMap);
					leafletLayer = L.layerGroup().addTo(leafletMap);
				} else {
					leafletLayer.clearLayers();
				}
				var pts = [];
				trip.days.forEach(function(d, idx){
					if(mapFilterDay !== 'all' && mapFilterDay !== String(idx)) return;
					d.items.forEach(function(it){
						if(it.lat && it.lng){
							pts.push([it.lat, it.lng]);
							var icon = L.divIcon({
								className: 'guru-map-pin',
								html: '<div style="width:24px;height:24px;background:#13266E;color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;border:2px solid #fff;">' + it.position + '</div>',
								iconSize: [24, 24],
								iconAnchor: [12, 12]
							});
							L.marker([it.lat, it.lng], { icon: icon }).bindPopup('<strong>' + esc(it.title) + '</strong>').addTo(leafletLayer);
						}
					});
				});
				if(pts.length > 1){
					L.polyline(pts, { color: '#13266E', weight: 2, dashArray: '5,6' }).addTo(leafletLayer);
				}
				if(pts.length){
					leafletMap.fitBounds(pts, { padding: [25, 25], maxZoom: 13 });
				}
			}

			function bindEvents(){
				var app = document.getElementById('guru-tp-app');
				app.querySelectorAll('.guru-tp-toggle-btn').forEach(function(b){
					b.addEventListener('click', function(){ spendMode = b.dataset.mode; render(); });
				});
				app.querySelectorAll('.guru-tp-map-tab').forEach(function(b){
					b.addEventListener('click', function(){ mapFilterDay = b.dataset.mapday; render(); });
				});
				var saveBtn = document.getElementById('guru-tp-save-btn');
				if(saveBtn) saveBtn.addEventListener('click', function(){
					saveBtn.disabled = true;
					saveBtn.textContent = 'SAVING...';
					postAjax('guru_trip_save_all', { days_json: JSON.stringify(trip.days) }, function(data){
						if(data && data.trip){
							trip = data.trip;
						}
						hasUnsaved = false;
						saveLabel = 'SAVED ✓';
						render();
						setTimeout(function(){
							if(!hasUnsaved){ saveLabel = 'SAVE TRIP'; render(); }
						}, 2000);
					});
				});
				var addDayBtn = document.getElementById('guru-tp-add-day-btn');
				if(addDayBtn) addDayBtn.addEventListener('click', function(){
					var last = trip.days.length ? trip.days[trip.days.length - 1] : null;
					var nextDateStr = '', nextWeekday = '';
					if(last && last.date){
						var dt = new Date(last.date + 'T00:00:00');
						dt.setDate(dt.getDate() + 1);
						nextDateStr = dt.toISOString().slice(0, 10);
						nextWeekday = dt.toLocaleDateString('en-US', { weekday: 'long', day: 'numeric', month: 'long' });
					}
					trip.days.push({
						index: trip.days.length,
						day_number: trip.days.length + 1,
						date: nextDateStr,
						weekday_date: nextWeekday,
						island: (last && last.island) ? last.island : ((trip.islands && trip.islands[0]) ? trip.islands[0] : ''),
						note: '',
						items: [],
						day_cost: 0
					});
					markDirty();
				});
				var shareBtn = document.getElementById('guru-tp-share-btn');
				if(shareBtn) shareBtn.addEventListener('click', function(){
					if(navigator.clipboard) navigator.clipboard.writeText(window.location.href);
					shareBtn.textContent = 'LINK COPIED';
					setTimeout(function(){ shareBtn.textContent = 'SHARE'; }, 2000);
				});
				var askBtn = document.getElementById('guru-tp-ask-guru-btn');
				if(askBtn) askBtn.addEventListener('click', function(){
					var agm = document.getElementById('guru-ask-guru-modal');
					if(agm) agm.classList.add('is-open');
				});
				var delTripBtn = document.getElementById('guru-tp-delete-btn');
				if(delTripBtn) delTripBtn.addEventListener('click', function(){
					if(!confirm('Delete this entire trip? This cannot be undone.')) return;
					delTripBtn.disabled = true;
					delTripBtn.textContent = 'DELETING...';
					postAjax('guru_trip_delete', {}, function(data){
						hasUnsaved = false;
						window.location.href = (data && data.trips_url) ? data.trips_url : tripsUrl;
					});
				});
				app.querySelectorAll('.guru-tp-remove-day-btn').forEach(function(b){
					b.addEventListener('click', function(){
						var dIdx = parseInt(b.dataset.day, 10);
						if(trip.days.length <= 1 || isNaN(dIdx)) return;
						if (mapFilterDay === String(dIdx)) mapFilterDay = 'all';
						trip.days.splice(dIdx, 1);
						markDirty();
					});
				});
				app.querySelectorAll('.guru-tp-remove-btn:not(.guru-tp-remove-day-btn)').forEach(function(b){
					b.addEventListener('click', function(){
						var dIdx = parseInt(b.dataset.day, 10), iIdx = parseInt(b.dataset.item, 10);
						if(trip.days[dIdx] && trip.days[dIdx].items){
							trip.days[dIdx].items.splice(iIdx, 1);
							markDirty();
						}
					});
				});
				app.querySelectorAll('.guru-tp-add-cost-link').forEach(function(b){
					b.addEventListener('click', function(){
						var col = b.parentNode;
						var dIdx = parseInt(b.dataset.day, 10), iIdx = parseInt(b.dataset.item, 10);
						col.innerHTML = '<div style="display:inline-flex;gap:6px;align-items:center;"><span>US$</span><input type="number" step="0.01" min="0" value="0.00" style="width:74px;border:none;border-bottom:1px solid #0f172a;padding:2px 4px;text-align:right;" class="guru-tp-cost-inp" /><button type="button" class="guru-tp-btn-outline guru-tp-save-cost-btn" style="padding:4px 10px;">SAVE</button></div>';
						col.querySelector('.guru-tp-save-cost-btn').addEventListener('click', function(){
							var val = Math.max(0, parseFloat(col.querySelector('.guru-tp-cost-inp').value) || 0);
							if(trip.days[dIdx] && trip.days[dIdx].items[iIdx]){
								trip.days[dIdx].items[iIdx].cost_usd = Math.round(val * 100) / 100;
								trip.days[dIdx].items[iIdx].cost_source = 'user';
								trip.days[dIdx].items[iIdx].cost_basis = 'Your estimate';
								markDirty();
							}
						});
					});
				});
				app.querySelectorAll('.guru-tp-note-input').forEach(function(inp){
					inp.addEventListener('input', function(){
						if(trip.days[inp.dataset.day]){
							trip.days[inp.dataset.day].note = inp.value;
							hasUnsaved = true;
							saveLabel = 'SAVE CHANGES *';
							var sb = document.getElementById('guru-tp-save-btn');
							if(sb){ sb.textContent = saveLabel; sb.style.background = '#0f766e'; sb.style.borderColor = '#0f766e'; }
						}
					});
				});
				app.querySelectorAll('.guru-tp-add-offering-btn').forEach(function(b){
					b.addEventListener('click', function(){
						activeDayForOffering = parseInt(b.dataset.day, 10) || 0;
						openOfferingModal('');
					});
				});

				// Drag & drop reorder within each day (instant local).
				var dragItem = null;
				app.querySelectorAll('.guru-tp-item').forEach(function(el){
					el.addEventListener('dragstart', function(){ dragItem = el; el.style.opacity = '0.5'; });
					el.addEventListener('dragend', function(){ el.style.opacity = '1'; dragItem = null; });
					el.addEventListener('dragover', function(e){ e.preventDefault(); });
					el.addEventListener('drop', function(e){
						e.preventDefault();
						if(!dragItem || dragItem === el || dragItem.dataset.day !== el.dataset.day) return;
						var dIdx = parseInt(el.dataset.day, 10);
						var fromIdx = parseInt(dragItem.dataset.item, 10);
						var toIdx = parseInt(el.dataset.item, 10);
						if(trip.days[dIdx] && trip.days[dIdx].items){
							var moved = trip.days[dIdx].items.splice(fromIdx, 1)[0];
							trip.days[dIdx].items.splice(toIdx, 0, moved);
							markDirty();
						}
					});
				});
			}

			var aoModal = document.getElementById('guru-add-offering-modal');
			var aoClose = document.getElementById('guru-close-ao-modal');
			var aoSearch = document.getElementById('guru-ao-search');
			var aoResults = document.getElementById('guru-ao-results');
			if(aoClose) aoClose.addEventListener('click', function(){ aoModal.classList.remove('is-open'); });
			if(aoModal) aoModal.addEventListener('click', function(e){ if(e.target === aoModal) aoModal.classList.remove('is-open'); });
			if(aoSearch) aoSearch.addEventListener('input', function(){ loadOfferings(aoSearch.value); });

			var agModal = document.getElementById('guru-ask-guru-modal');
			var agClose = document.getElementById('guru-close-ag-modal');
			var agSubmit = document.getElementById('guru-ag-submit-btn');
			if(agClose) agClose.addEventListener('click', function(){ agModal.classList.remove('is-open'); });
			if(agModal) agModal.addEventListener('click', function(e){ if(e.target === agModal) agModal.classList.remove('is-open'); });
			if(agSubmit) agSubmit.addEventListener('click', function(){
				var msgEl = document.getElementById('guru-ag-message');
				var fbEl = document.getElementById('guru-ag-feedback');
				agSubmit.disabled = true;
				postAjax('guru_trip_ask_guru', { message: msgEl ? msgEl.value : '' }, function(data){
					agSubmit.disabled = false;
					if(fbEl){
						fbEl.style.color = '#065f46';
						fbEl.textContent = (data && data.message) ? data.message : 'Request sent!';
					}
					if(msgEl) msgEl.value = '';
				});
			});

			function openOfferingModal(q){
				aoModal.classList.add('is-open');
				if(aoSearch) aoSearch.value = q || '';
				if(cachedOfferings && !q){
					renderOfferingsList(cachedOfferings);
					return;
				}
				if(aoResults) aoResults.innerHTML = '<p style="color:#64748b;font-size:13px;">Loading offerings...</p>';
				loadOfferings(q || '');
			}
			function renderOfferingsList(items){
				var html = '';
				(items || []).forEach(function(it, idx){
					html += '<div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid #e2e8f0;gap:10px;">' +
						'<div><strong style="font-size:13px;">' + esc(it.title) + '</strong><div style="font-size:11px;color:#64748b;">' + esc(it.category + (it.town ? ' · ' + it.town : '')) + '</div></div>' +
						'<button type="button" class="guru-tp-btn-navy guru-ao-pick" data-idx="' + idx + '" style="padding:6px 12px;">ADD</button>' +
					'</div>';
				});
				aoResults.innerHTML = html || '<p style="color:#64748b;font-size:13px;">No offerings found.</p>';
				aoResults.querySelectorAll('.guru-ao-pick').forEach(function(btn){
					btn.addEventListener('click', function(){
						var it = items[parseInt(btn.dataset.idx, 10)];
						if(!it || !trip.days[activeDayForOffering]) return;
						trip.days[activeDayForOffering].items.push({
							listing_id: it.id,
							title: it.title,
							url: it.url,
							thumb: it.thumb,
							category: it.category,
							town: it.town,
							keys_available: it.keys_available,
							lat: it.lat,
							lng: it.lng,
							cost_usd: it.cost_usd,
							cost_source: it.cost_source,
							cost_basis: it.cost_basis
						});
						aoModal.classList.remove('is-open');
						markDirty();
					});
				});
			}
			function loadOfferings(q){
				if(cachedOfferings && q){
					var ql = q.toLowerCase();
					renderOfferingsList(cachedOfferings.filter(function(it){
						return (it.title && it.title.toLowerCase().indexOf(ql) !== -1) ||
							(it.category && it.category.toLowerCase().indexOf(ql) !== -1) ||
							(it.town && it.town.toLowerCase().indexOf(ql) !== -1);
					}));
					return;
				}
				postAjax('guru_trip_search_offerings', { q: q }, function(data){
					var items = data.items || [];
					if(!q) cachedOfferings = items;
					renderOfferingsList(items);
				});
			}

			window.addEventListener('beforeunload', function(e){
				if(hasUnsaved){ e.preventDefault(); e.returnValue = ''; }
			});

			// Preload offerings in background so "+ ADD OFFERING" is instant.
			postAjax('guru_trip_search_offerings', { q: '' }, function(data){
				if(data && data.items) cachedOfferings = data.items;
			});

			render();
		})();
		</script>
		<?php
	}
}

