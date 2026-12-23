<?php
/**
 * Guru Engine Islands: "Explore by island" Admin CRUD, Default 7 Seed, Shortcode Carousel & Coming Soon Details Page.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Islands {

	const CPT_SLUG = 'guru_island';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 10 );
		add_action( 'init', array( __CLASS__, 'maybe_seed_default_islands' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_backfill_default_island_details' ), 21 );
		add_action( 'init', array( __CLASS__, 'maybe_backfill_default_island_events' ), 22 );
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 26 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_media' ) );
		add_action( 'admin_post_guru_save_island', array( __CLASS__, 'handle_admin_save' ) );
		add_action( 'admin_post_guru_delete_island', array( __CLASS__, 'handle_admin_delete' ) );
		add_action( 'admin_post_guru_bulk_delete_islands', array( __CLASS__, 'handle_admin_bulk_delete' ) );
		add_action( 'wp_ajax_guru_reorder_islands', array( __CLASS__, 'ajax_reorder_islands' ) );
		add_action( 'admin_post_guru_save_island_arrow_style', array( __CLASS__, 'handle_admin_save_arrow_style' ) );
		add_shortcode( 'guru_explore_islands', array( __CLASS__, 'render_shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_single_island_content' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_explore_by_handpicked' ) );
		add_filter( 'mylisting/get-preview-card-cache', array( __CLASS__, 'inject_recommendation_badge_in_cache' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'render_recommendation_badges_assets' ), 30 );
	}

	/**
	 * Registers the guru_island custom post type with /island/<slug>/ permalinks.
	 */
	public static function register_post_type() {
		register_post_type(
			self::CPT_SLUG,
			array(
				'labels'             => array(
					'name'          => 'Islands',
					'singular_name' => 'Island',
				),
				'public'             => true,
				'publicly_queryable' => true,
				'show_ui'            => false,
				'show_in_menu'       => false,
				'has_archive'        => false,
				'rewrite'            => array(
					'slug'       => 'island',
					'with_front' => false,
				),
				'supports'           => array( 'title', 'editor' ),
			)
		);
	}

	/**
	 * Returns the 7 default Caribbean islands and their editorial details.
	 *
	 * @return array
	 */
	private static function get_default_islands_data() {
		return array(
			array(
				'title'         => 'Saint Lucia',
				'art'           => 'peaks',
				'order'         => 1,
				'note'          => 'Dramatic twin Pitons, rainforests and quiet coves — Saint Lucia rewards travellers who look beyond the resorts.',
				'best_time'     => 'December – May',
				'getting_there' => 'Hewanorra (UVF), George F. L. Charles (SLU)',
				'language'      => 'English, Kwéyòl',
				'currency'      => 'XCD (Eastern Caribbean Dollar)',
			),
			array(
				'title'         => 'Barbados',
				'art'           => 'pier',
				'order'         => 2,
				'note'          => 'Polished West Coast dining, Atlantic surf on the east and a culinary scene rooted in centuries of island heritage.',
				'best_time'     => 'December – April',
				'getting_there' => 'Grantley Adams International (BGI)',
				'language'      => 'English, Bajan',
				'currency'      => 'BBD (Barbadian Dollar)',
			),
			array(
				'title'         => 'Grenada',
				'art'           => 'sail',
				'order'         => 3,
				'note'          => 'The Spice Isle pairs nutmeg-scented hills with unspoiled anchorages and some of the region’s finest chocolate.',
				'best_time'     => 'January – May',
				'getting_there' => 'Maurice Bishop International (GND)',
				'language'      => 'English',
				'currency'      => 'XCD (Eastern Caribbean Dollar)',
			),
			array(
				'title'         => 'Antigua',
				'art'           => 'sunset',
				'order'         => 4,
				'note'          => 'Harbour-rich sailing waters, historic dockyards and sunlit beaches — Antigua moves to an effortless maritime rhythm.',
				'best_time'     => 'December – April',
				'getting_there' => 'V. C. Bird International (ANU)',
				'language'      => 'English',
				'currency'      => 'XCD (Eastern Caribbean Dollar)',
			),
			array(
				'title'         => 'Jamaica',
				'art'           => 'peaks',
				'order'         => 5,
				'note'          => 'From Blue Mountain coffee estates to Montego Bay’s coastline and Kingston’s music, Jamaica is vivid in every sense.',
				'best_time'     => 'November – April',
				'getting_there' => 'Sangster (MBJ), Norman Manley (KIN)',
				'language'      => 'English, Jamaican Patois',
				'currency'      => 'JMD (Jamaican Dollar)',
			),
			array(
				'title'         => 'The Bahamas',
				'art'           => 'pier',
				'order'         => 6,
				'note'          => 'Seven hundred islands of luminous shallows, Out Island hideaways and refined Nassau hospitality.',
				'best_time'     => 'December – April',
				'getting_there' => 'Lynden Pindling International (NAS)',
				'language'      => 'English',
				'currency'      => 'BSD (Bahamian Dollar)',
			),
			array(
				'title'         => 'Turks & Caicos',
				'art'           => 'sail',
				'order'         => 7,
				'note'          => 'Powder-white Grace Bay sands, world-class reef diving and discreet private-island sanctuaries.',
				'best_time'     => 'December – April',
				'getting_there' => 'Providenciales International (PLS)',
				'language'      => 'English',
				'currency'      => 'USD (US Dollar)',
			),
		);
	}

	/**
	 * Seeds 7 default Caribbean islands once on plugin load/activation.
	 */
	public static function maybe_seed_default_islands() {
		if ( get_option( 'guru_default_islands_seeded', false ) ) {
			return;
		}

		$existing = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		if ( empty( $existing ) ) {
			foreach ( self::get_default_islands_data() as $item ) {
				$pid = wp_insert_post(
					array(
						'post_type'    => self::CPT_SLUG,
						'post_status'  => 'publish',
						'post_title'   => $item['title'],
						'post_content' => '',
						'menu_order'   => (int) $item['order'],
					)
				);
				if ( $pid && ! is_wp_error( $pid ) ) {
					update_post_meta( $pid, '_guru_island_art', $item['art'] );
					update_post_meta( $pid, '_guru_island_image', '' );
					update_post_meta( $pid, '_guru_island_note', $item['note'] );
					update_post_meta( $pid, '_guru_island_best_time', $item['best_time'] );
					update_post_meta( $pid, '_guru_island_getting_there', $item['getting_there'] );
					update_post_meta( $pid, '_guru_island_language', $item['language'] );
					update_post_meta( $pid, '_guru_island_currency', $item['currency'] );
				}
			}
		}

		update_option( 'guru_default_islands_seeded', '1' );
		update_option( 'guru_default_islands_details_seeded', '1' );
		flush_rewrite_rules( false );
	}

	/**
	 * One-time backfill of editorial intro & facts for the 7 default islands if not yet populated.
	 */
	public static function maybe_backfill_default_island_details() {
		if ( get_option( 'guru_default_islands_details_seeded', false ) ) {
			return;
		}
		$by_title = array();
		foreach ( self::get_default_islands_data() as $item ) {
			$by_title[ $item['title'] ] = $item;
		}
		$islands = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'any',
				'posts_per_page' => 50,
			)
		);
		foreach ( $islands as $isl ) {
			if ( isset( $by_title[ $isl->post_title ] ) ) {
				$d = $by_title[ $isl->post_title ];
				if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_note', true ) ) {
					update_post_meta( $isl->ID, '_guru_island_note', $d['note'] );
				}
				if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_best_time', true ) ) {
					update_post_meta( $isl->ID, '_guru_island_best_time', $d['best_time'] );
				}
				if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_getting_there', true ) ) {
					update_post_meta( $isl->ID, '_guru_island_getting_there', $d['getting_there'] );
				}
				if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_language', true ) ) {
					update_post_meta( $isl->ID, '_guru_island_language', $d['language'] );
				}
				if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_currency', true ) ) {
					update_post_meta( $isl->ID, '_guru_island_currency', $d['currency'] );
				}
			}
		}
		update_option( 'guru_default_islands_details_seeded', '1' );
	}

	/**
	 * One-time backfill of default flagship & upcoming events for the 7 default islands.
	 */
	public static function maybe_backfill_default_island_events() {
		if ( get_option( 'guru_default_islands_events_seeded', false ) ) {
			return;
		}
		$islands = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'any',
				'posts_per_page' => 50,
			)
		);
		foreach ( $islands as $isl ) {
			if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_flagship_title', true ) ) {
				update_post_meta( $isl->ID, '_guru_island_flagship_title', $isl->post_title . ' Signature Festival' );
				update_post_meta( $isl->ID, '_guru_island_flagship_meta', '15 DEC · HARBOURFRONT' );
				update_post_meta( $isl->ID, '_guru_island_flagship_url', '#' );
			}
			$cur_events = get_post_meta( $isl->ID, '_guru_island_events', true );
			if ( empty( $cur_events ) || ! is_array( $cur_events ) ) {
				update_post_meta(
					$isl->ID,
					'_guru_island_events',
					array(
						array( 'day' => '18', 'month' => 'DEC', 'title' => 'Sunset Jazz & Cocktails', 'venue' => 'Marina Terrace · Waterfront', 'url' => '#' ),
						array( 'day' => '09', 'month' => 'JAN', 'title' => 'Island Culinary Showcase', 'venue' => 'Courtyard Pavilion · Capital', 'url' => '#' ),
						array( 'day' => '22', 'month' => 'FEB', 'title' => 'Coastal Regatta & Gala', 'venue' => 'Yacht Club · Bay', 'url' => '#' ),
						array( 'day' => '14', 'month' => 'MAR', 'title' => 'Artisans & Heritage Night', 'venue' => 'Historic Square · Town', 'url' => '#' ),
					)
				);
			}
			if ( '' === (string) get_post_meta( $isl->ID, '_guru_island_presented_name', true ) ) {
				update_post_meta( $isl->ID, '_guru_island_presented_name', $isl->post_title . ' Tourism Authority' );
			}
		}
		update_option( 'guru_default_islands_events_seeded', '1' );
	}

	/**
	 * Enqueues WordPress Media Library scripts on the Islands admin page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_admin_media( $hook_suffix ) {
		if ( false !== strpos( (string) $hook_suffix, 'guru-engine-islands' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'jquery-ui-sortable' );
		}
	}

	/**
	 * Registers WP Admin > Guru Engine > Islands submenu.
	 */
	public static function register_admin_menu() {
		add_submenu_page(
			'guru-engine-subscribers',
			'Islands',
			'Islands',
			'manage_options',
			'guru-engine-islands',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Renders WP Admin > Guru Engine > Islands management page.
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$islands = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
			)
		);

		$edit_id   = isset( $_GET['edit_island'] ) ? absint( $_GET['edit_island'] ) : 0;
		$edit_post = ( $edit_id > 0 && self::CPT_SLUG === get_post_type( $edit_id ) ) ? get_post( $edit_id ) : null;
		$is_new    = isset( $_GET['view'] ) && 'new' === sanitize_key( wp_unslash( $_GET['view'] ) );
		$show_form = ( $is_new || null !== $edit_post );
		$list_url  = admin_url( 'admin.php?page=guru-engine-islands' );
		$new_url   = add_query_arg( 'view', 'new', $list_url );
		?>
		<div class="wrap">
			<?php if ( $show_form ) : ?>
				<h1 class="wp-heading-inline"><?php echo $edit_post ? 'Edit Island: ' . esc_html( $edit_post->post_title ) : 'Add New Island'; ?></h1>
				<a href="<?php echo esc_url( $list_url ); ?>" class="page-title-action">&larr; Back to Islands</a>
				<hr class="wp-header-end" />

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff; border:1px solid #ccd0d4; padding:20px; width:100%; max-width:100%; box-sizing:border-box; display:grid; gap:12px; margin-top:16px;">
				<input type="hidden" name="action" value="guru_save_island" />
				<?php wp_nonce_field( 'guru_save_island' ); ?>
				<?php if ( $edit_post ) : ?>
					<input type="hidden" name="island_id" value="<?php echo (int) $edit_post->ID; ?>" />
				<?php endif; ?>

				<div style="border-bottom:1px solid #e2e8f0; padding-bottom:14px;">
					<h3 style="margin:0 0 10px; font-size:14px; color:#13266E;">1. Hero &amp; Card Settings</h3>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Island Name</label>
					<input type="text" name="island_name" required placeholder="Island Name (e.g. Saint Lucia)" value="<?php echo $edit_post ? esc_attr( $edit_post->post_title ) : ''; ?>" style="width:100%; margin-bottom:10px;" />

					<label style="display:block; font-weight:600; margin-bottom:4px;">Card &amp; Hero Image</label>
					<?php $edit_img = $edit_post ? (string) get_post_meta( $edit_post->ID, '_guru_island_image', true ) : ''; ?>
					<div style="display:flex; gap:10px; align-items:center; margin-bottom:12px;">
						<input type="hidden" id="guru_island_image_url" name="image_url" value="<?php echo esc_attr( $edit_img ); ?>" />
						<button type="button" id="guru_island_media_btn" class="button">Select Card Image</button>
						<div id="guru_island_image_preview" style="<?php echo $edit_img ? '' : 'display:none;'; ?>">
							<img src="<?php echo esc_url( $edit_img ); ?>" alt="" style="max-width:90px; height:auto; border:1px solid #ccd0d4; display:block;" />
						</div>
					</div>

					<?php
					$edit_pres_logo = $edit_post ? (string) get_post_meta( $edit_post->ID, '_guru_island_presented_logo', true ) : '';
					$edit_pres_name = $edit_post ? (string) get_post_meta( $edit_post->ID, '_guru_island_presented_name', true ) : '';
					?>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Hero &ldquo;Presented By&rdquo; Box (Logo &amp; Tourism Authority)</label>
					<div style="display:grid; grid-template-columns:auto 1fr; gap:10px; align-items:center; background:#f8fafc; border:1px solid #e2e8f0; padding:10px;">
						<div style="display:flex; gap:8px; align-items:center;">
							<input type="hidden" id="guru_island_presented_logo" name="presented_logo" value="<?php echo esc_attr( $edit_pres_logo ); ?>" />
							<button type="button" id="guru_island_presented_logo_btn" class="button">Select Presented Logo</button>
							<button type="button" id="guru_island_presented_logo_clear" class="button" style="<?php echo $edit_pres_logo ? '' : 'display:none;'; ?>">Clear</button>
							<img id="guru_island_presented_logo_preview" src="<?php echo esc_url( $edit_pres_logo ); ?>" alt="" style="max-height:32px; width:auto; <?php echo $edit_pres_logo ? '' : 'display:none;'; ?>" />
						</div>
						<input type="text" name="presented_name" placeholder="Presented By / Tourism Authority (e.g. Saint Lucia Tourism Authority)" value="<?php echo esc_attr( $edit_pres_name ); ?>" style="width:100%;" />
					</div>
				</div>

				<div style="border-bottom:1px solid #e2e8f0; padding-bottom:14px;">
					<h3 style="margin:0 0 10px; font-size:14px; color:#13266E;">2. Island Introduction &amp; Quick Facts Section</h3>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Introduction Text (Left Column)</label>
					<textarea name="details_note" rows="3" placeholder="A short, confident introduction to the island..." style="width:100%; margin-bottom:10px;"><?php echo $edit_post ? esc_textarea( (string) get_post_meta( $edit_post->ID, '_guru_island_note', true ) ) : ''; ?></textarea>

					<div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
						<div>
							<label style="display:block; font-weight:600; margin-bottom:4px;">Best Time to Visit</label>
							<input type="text" name="best_time" placeholder="e.g. December – May" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_best_time', true ) ) : ''; ?>" style="width:100%;" />
						</div>
						<div>
							<label style="display:block; font-weight:600; margin-bottom:4px;">Getting There (Airports)</label>
							<input type="text" name="getting_there" placeholder="e.g. Hewanorra (UVF)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_getting_there', true ) ) : ''; ?>" style="width:100%;" />
						</div>
						<div>
							<label style="display:block; font-weight:600; margin-bottom:4px;">Language</label>
							<input type="text" name="language" placeholder="e.g. English" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_language', true ) ) : ''; ?>" style="width:100%;" />
						</div>
						<div>
							<label style="display:block; font-weight:600; margin-bottom:4px;">Currency</label>
							<input type="text" name="currency" placeholder="e.g. XCD" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_currency', true ) ) : ''; ?>" style="width:100%;" />
						</div>
					</div>
				</div>

				<?php
				$edit_gallery = $edit_post ? get_post_meta( $edit_post->ID, '_guru_island_gallery', true ) : array();
				if ( ! is_array( $edit_gallery ) ) {
					$edit_gallery = array();
				}
				$edit_events = $edit_post ? get_post_meta( $edit_post->ID, '_guru_island_events', true ) : array();
				if ( ! is_array( $edit_events ) ) {
					$edit_events = array();
				}
				?>
				<div style="border-top:1px solid #e2e8f0; padding-top:12px; margin-top:4px;">
					<strong>Events Section — Gallery Carousel Images</strong>
					<div style="margin:6px 0 8px;">
						<button type="button" id="guru_island_gallery_btn" class="button">Add Gallery Images</button>
					</div>
					<div id="guru_island_gallery_list" style="display:flex; flex-wrap:wrap; gap:10px;">
						<?php foreach ( $edit_gallery as $g_url ) : ?>
							<div class="guru-admin-gal-item" style="position:relative; border:1px solid #ccd0d4; padding:4px; background:#f8fafc;">
								<img src="<?php echo esc_url( $g_url ); ?>" alt="" style="width:90px; height:64px; object-fit:cover; display:block;" />
								<input type="hidden" name="gallery_urls[]" value="<?php echo esc_url( $g_url ); ?>" />
								<button type="button" class="button-link-delete guru-admin-gal-remove" style="font-size:11px; display:block; margin-top:2px;">Remove</button>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div style="border-top:1px solid #e2e8f0; padding-top:12px;">
					<strong>Flagship Event</strong>
					<div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; margin-top:6px;">
						<input type="text" name="flagship_title" placeholder="Flagship Event Name" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_flagship_title', true ) ) : ''; ?>" />
						<input type="text" name="flagship_meta" placeholder="Date · Venue (e.g. 15 DEC · HARBOUR)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_flagship_meta', true ) ) : ''; ?>" />
						<input type="url" name="flagship_url" placeholder="Tickets URL (optional)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_flagship_url', true ) ) : ''; ?>" />
					</div>
				</div>

				<div style="border-top:1px solid #e2e8f0; padding-top:12px;">
					<strong>Upcoming Events List (Unlimited — each event links to an Event Listing in Find)</strong>
					<?php
					$event_listings = get_posts(
						array(
							'post_type'      => 'job_listing',
							'post_status'    => 'publish',
							'posts_per_page' => 200,
							'meta_key'       => '_case27_listing_type',
							'meta_value'     => 'event',
							'orderby'        => 'title',
							'order'          => 'ASC',
						)
					);
					?>
					<div id="guru_island_events_rows" style="display:grid; gap:6px; margin-top:6px;">
						<?php foreach ( $edit_events as $ev_idx => $ev ) : ?>
							<div class="guru-admin-ev-row" style="position:relative; display:grid; grid-template-columns:56px 64px 1.1fr 1fr 0.9fr 1fr 1fr auto auto auto; gap:6px; align-items:center;">
								<input type="date" class="guru-admin-ev-date-picker" tabindex="-1" style="position:absolute; left:0; top:0; opacity:0; pointer-events:none; width:1px; height:1px;" />
								<input type="text" name="ev_day[]" class="guru-admin-ev-pick-trigger" readonly title="Click to select date" placeholder="Day" value="<?php echo esc_attr( isset( $ev['day'] ) ? $ev['day'] : '' ); ?>" style="cursor:pointer; background:#fff;" />
								<input type="text" name="ev_month[]" class="guru-admin-ev-pick-trigger" readonly title="Click to select date" placeholder="MON" value="<?php echo esc_attr( isset( $ev['month'] ) ? $ev['month'] : '' ); ?>" style="cursor:pointer; background:#fff;" />
								<input type="text" name="ev_title[]" placeholder="Event Name" value="<?php echo esc_attr( isset( $ev['title'] ) ? $ev['title'] : '' ); ?>" />
								<input type="text" name="ev_venue[]" placeholder="Venue · Town" value="<?php echo esc_attr( isset( $ev['venue'] ) ? $ev['venue'] : '' ); ?>" />
								<?php $ev_lbl = isset( $ev['label'] ) ? $ev['label'] : 'TICKETS'; ?>
								<input type="text" name="ev_label[]" placeholder="Tickets Text" value="<?php echo esc_attr( $ev_lbl ); ?>" />
								<input type="url" name="ev_url[]" placeholder="Tickets URL (optional)" value="<?php echo esc_attr( isset( $ev['url'] ) ? $ev['url'] : '' ); ?>" />
								<?php $sel_lid = isset( $ev['listing_id'] ) ? (int) $ev['listing_id'] : 0; ?>
								<select name="ev_listing_id[]" title="Event Listing (for View &amp; Find)">
									<option value="0">Auto-create Event Listing</option>
									<?php foreach ( $event_listings as $el ) : ?>
										<option value="<?php echo (int) $el->ID; ?>" <?php selected( $sel_lid, (int) $el->ID ); ?>><?php echo esc_html( $el->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php $ev_img = isset( $ev['image'] ) ? (string) $ev['image'] : ''; ?>
								<div style="display:flex; align-items:center; gap:4px;">
									<input type="hidden" name="ev_image[]" class="guru-admin-ev-img-input" value="<?php echo esc_attr( $ev_img ); ?>" />
									<button type="button" class="button button-small guru-admin-ev-img-btn" title="Featured Event Image"><?php echo $ev_img ? 'Img ✓' : 'Image'; ?></button>
								</div>
								<label title="Featured event for this month" style="display:inline-flex; align-items:center; gap:4px; font-size:11px; white-space:nowrap; cursor:pointer;">
									<input type="hidden" name="ev_featured[]" class="guru-admin-ev-feat-val" value="<?php echo ! empty( $ev['featured'] ) ? '1' : '0'; ?>" />
									<input type="checkbox" class="guru-admin-ev-feat-cb" <?php checked( ! empty( $ev['featured'] ) ); ?> />
									<span>Feat</span>
								</label>
								<button type="button" class="button guru-admin-ev-remove">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" id="guru_island_add_ev_btn" class="button" style="margin-top:8px;">+ Add Event</button>
				</div>

				<div style="border-top:1px solid #e2e8f0; padding-top:12px;">
					<h3 style="margin:0 0 6px; font-size:14px; color:#13266E;">4. Hand-Selected Offerings (More in <?php echo $edit_post ? esc_html( $edit_post->post_title ) : 'Island'; ?> &mdash; Max 10 per category)</h3>
					<p style="margin:0 0 10px; font-size:12px; color:#64748b;">Select up to 10 Stay, 10 Dine, 10 Experiences, and 10 Property listings recommended by the Tourism Authority.</p>
					<?php
					$all_listings = get_posts(
						array(
							'post_type'      => 'job_listing',
							'post_status'    => 'publish',
							'posts_per_page' => 300,
							'orderby'        => 'title',
							'order'          => 'ASC',
						)
					);
					$handpick_cats = array(
						'stay'        => array( 'label' => 'Stay (Max 10)', 'meta' => '_guru_island_selected_stay' ),
						'dine'        => array( 'label' => 'Dine (Max 10)', 'meta' => '_guru_island_selected_dine' ),
						'experiences' => array( 'label' => 'Experiences (Max 10)', 'meta' => '_guru_island_selected_experiences' ),
						'property'    => array( 'label' => 'Property (Max 10)', 'meta' => '_guru_island_selected_property' ),
					);
					?>
					<div style="display:grid; grid-template-columns:repeat(2, 1fr); gap:12px;">
						<?php foreach ( $handpick_cats as $cat_key => $cat_cfg ) : ?>
							<?php
							$saved_ids = $edit_post ? get_post_meta( $edit_post->ID, $cat_cfg['meta'], true ) : array();
							$saved_ids = is_array( $saved_ids ) ? array_map( 'intval', $saved_ids ) : array();
							?>
							<div class="guru-handpick-box" data-cat="<?php echo esc_attr( $cat_key ); ?>" style="border:1px solid #cbd5e1; padding:10px; background:#f8fafc;">
								<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
									<strong><?php echo esc_html( $cat_cfg['label'] ); ?></strong>
									<span class="guru-handpick-count" style="font-size:11px; color:#13266E; font-weight:600;"><?php echo count( $saved_ids ); ?> / 10</span>
								</div>
								<div style="max-height:150px; overflow-y:auto; background:#fff; border:1px solid #e2e8f0; padding:6px;">
									<?php if ( empty( $all_listings ) ) : ?>
										<span style="font-size:12px; color:#64748b;">No published listings found.</span>
									<?php else : ?>
										<?php foreach ( $all_listings as $lst ) : ?>
											<?php $ltype = (string) get_post_meta( $lst->ID, '_case27_listing_type', true ); ?>
											<label style="display:flex; align-items:center; gap:6px; font-size:12px; padding:3px 0; cursor:pointer;">
												<input type="checkbox" class="guru-handpick-cb" name="handpick_<?php echo esc_attr( $cat_key ); ?>[]" value="<?php echo (int) $lst->ID; ?>" <?php checked( in_array( (int) $lst->ID, $saved_ids, true ) ); ?> />
												<span><?php echo esc_html( $lst->post_title ); ?></span>
												<?php if ( $ltype ) : ?>
													<small style="color:#64748b;">(<?php echo esc_html( $ltype ); ?>)</small>
												<?php endif; ?>
											</label>
										<?php endforeach; ?>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div style="display:flex; gap:10px; align-items:center;">
					<button type="submit" class="button button-primary"><?php echo $edit_post ? 'Update Island' : 'Add Island'; ?></button>
					<?php if ( $edit_post ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=guru-engine-islands' ) ); ?>" class="button">Cancel</a>
					<?php endif; ?>
				</div>
			</form>
			<?php else : ?>
				<h1 class="wp-heading-inline">Explore by Island</h1>
				<a href="<?php echo esc_url( $new_url ); ?>" class="page-title-action">Add New</a>
				<hr class="wp-header-end" />
				<p>Use shortcode <code>[guru_explore_islands]</code> on any page to display the 4-card horizontal carousel.</p>

				<?php $cur_arrow_style = (string) get_option( 'guru_island_arrow_style', 'style-1' ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff; border:1px solid #ccd0d4; padding:12px 16px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin:12px 0 18px;">
					<input type="hidden" name="action" value="guru_save_island_arrow_style" />
					<?php wp_nonce_field( 'guru_save_island_arrow_style' ); ?>
					<label for="guru_island_arrow_style" style="font-weight:600;">Carousel Arrow Style:</label>
					<select id="guru_island_arrow_style" name="arrow_style">
						<option value="style-1" <?php selected( $cur_arrow_style, 'style-1' ); ?>>Style 1 — Minimal Bordered Outside (Left &amp; Right)</option>
						<option value="style-2" <?php selected( $cur_arrow_style, 'style-2' ); ?>>Style 2 — Top-Right Editorial Pair</option>
						<option value="style-3" <?php selected( $cur_arrow_style, 'style-3' ); ?>>Style 3 — Bottom-Center Editorial Pair</option>
						<option value="style-4" <?php selected( $cur_arrow_style, 'style-4' ); ?>>Style 4 — Floating White Glass (Inside Edges)</option>
						<option value="style-5" <?php selected( $cur_arrow_style, 'style-5' ); ?>>Style 5 — Clean Ghost Arrows (No Box, Outside)</option>
					</select>
					<button type="submit" class="button button-primary">Save Arrow Style</button>
				</form>

				<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-top:16px; margin-bottom:8px;">
					<h2 style="margin:0;">Active Islands (<?php echo count( $islands ); ?>) <span id="guru-isl-reorder-status" style="font-size:12px; font-weight:400; color:#059669; margin-left:8px;"></span></h2>
					<span style="font-size:12px; color:#64748b;">Drag rows using <strong>&#9776;</strong> to reorder.</span>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="guru-isl-bulk-form">
					<input type="hidden" name="action" value="guru_bulk_delete_islands" />
					<?php wp_nonce_field( 'guru_bulk_delete_islands' ); ?>

					<div style="margin-bottom:8px; display:flex; align-items:center; gap:8px;">
						<button type="submit" class="button" onclick="return confirm('Delete all selected islands?');">Delete Selected</button>
					</div>

					<table class="widefat striped">
						<thead>
							<tr>
								<th style="width:30px;"><input type="checkbox" id="guru-isl-select-all" title="Select All" /></th>
								<th style="width:70px;">Order</th>
								<th>Island Name</th>
								<th>Details Page URL</th>
								<th>Artwork / Image</th>
								<th>Action</th>
							</tr>
						</thead>
						<tbody id="guru-isl-sortable-body">
							<?php if ( empty( $islands ) ) : ?>
								<tr><td colspan="6">No islands found.</td></tr>
							<?php else : ?>
								<?php foreach ( $islands as $idx => $isl ) : ?>
									<?php
									$img_url  = (string) get_post_meta( $isl->ID, '_guru_island_image', true );
									$art      = (string) get_post_meta( $isl->ID, '_guru_island_art', true );
									$edit_url = add_query_arg(
										array(
											'page'        => 'guru-engine-islands',
											'edit_island' => (int) $isl->ID,
										),
										admin_url( 'admin.php' )
									);
									$del_url  = wp_nonce_url(
										add_query_arg(
											array(
												'action'    => 'guru_delete_island',
												'island_id' => (int) $isl->ID,
											),
											admin_url( 'admin-post.php' )
										),
										'guru_delete_island_' . $isl->ID
									);
									?>
									<tr data-island-id="<?php echo (int) $isl->ID; ?>">
										<td><input type="checkbox" class="guru-isl-row-cb" name="island_ids[]" value="<?php echo (int) $isl->ID; ?>" /></td>
										<td>
											<span class="guru-isl-drag-handle" title="Drag to reorder" style="cursor:grab; color:#64748b; margin-right:6px; font-size:14px;">&#9776;</span>
											<span class="guru-isl-order-num"><?php echo (int) ( $idx + 1 ); ?></span>
										</td>
										<td><strong><?php echo esc_html( $isl->post_title ); ?></strong></td>
										<td><a href="<?php echo esc_url( get_permalink( $isl->ID ) ); ?>" target="_blank"><?php echo esc_html( get_permalink( $isl->ID ) ); ?></a></td>
										<td><?php echo $img_url ? '<a href="' . esc_url( $img_url ) . '" target="_blank">Custom Image</a>' : 'Illustration (' . esc_html( $art ?: 'peaks' ) . ')'; ?></td>
										<td>
											<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit</a>
											<a href="<?php echo esc_url( $del_url ); ?>" class="button button-small button-link-delete" style="margin-left:4px;" onclick="return confirm('Delete this island?');">Delete</a>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</form>
			<?php endif; ?>
		</div>
		<script>
		jQuery(function($) {
			var frame;
			$('#guru_island_media_btn').on('click', function(e) {
				e.preventDefault();
				if (frame) {
					frame.open();
					return;
				}
				frame = wp.media({
					title: 'Select Island Image',
					button: { text: 'Use This Image' },
					multiple: false
				});
				frame.on('select', function() {
					var attachment = frame.state().get('selection').first().toJSON();
					if (attachment && attachment.url) {
						$('#guru_island_image_url').val(attachment.url);
						$('#guru_island_image_preview img').attr('src', attachment.url);
						$('#guru_island_image_preview').show();
					}
				});
				frame.open();
			});

			var galFrame;
			$('#guru_island_gallery_btn').on('click', function(e) {
				e.preventDefault();
				if (galFrame) {
					galFrame.open();
					return;
				}
				galFrame = wp.media({
					title: 'Select Gallery Carousel Images',
					button: { text: 'Add to Gallery' },
					multiple: true
				});
				galFrame.on('select', function() {
					var selection = galFrame.state().get('selection');
					selection.each(function(att) {
						var json = att.toJSON();
						if (json && json.url) {
							var item = $('<div class="guru-admin-gal-item" style="position:relative; border:1px solid #ccd0d4; padding:4px; background:#f8fafc;"></div>');
							item.append($('<img alt="" style="width:90px; height:64px; object-fit:cover; display:block;" />').attr('src', json.url));
							item.append($('<input type="hidden" name="gallery_urls[]" />').val(json.url));
							item.append('<button type="button" class="button-link-delete guru-admin-gal-remove" style="font-size:11px; display:block; margin-top:2px;">Remove</button>');
							$('#guru_island_gallery_list').append(item);
						}
					});
				});
				galFrame.open();
			});

			$(document).on('click', '.guru-admin-gal-remove', function() {
				$(this).closest('.guru-admin-gal-item').remove();
			});

			$('#guru_island_add_ev_btn').on('click', function() {
				var row = '<div class="guru-admin-ev-row" style="position:relative; display:grid; grid-template-columns:56px 64px 1.1fr 1fr 0.9fr 1fr 1fr auto auto auto; gap:6px; align-items:center;">'
					+ '<input type="date" class="guru-admin-ev-date-picker" tabindex="-1" style="position:absolute; left:0; top:0; opacity:0; pointer-events:none; width:1px; height:1px;" />'
					+ '<input type="text" name="ev_day[]" class="guru-admin-ev-pick-trigger" readonly title="Click to select date" placeholder="Day" style="cursor:pointer; background:#fff;" />'
					+ '<input type="text" name="ev_month[]" class="guru-admin-ev-pick-trigger" readonly title="Click to select date" placeholder="MON" style="cursor:pointer; background:#fff;" />'
					+ '<input type="text" name="ev_title[]" placeholder="Event Name" />'
					+ '<input type="text" name="ev_venue[]" placeholder="Venue · Town" />'
					+ '<input type="text" name="ev_label[]" placeholder="Tickets Text" value="TICKETS" />'
					+ '<input type="url" name="ev_url[]" placeholder="Tickets URL (optional)" />'
					+ '<select name="ev_listing_id[]"><option value="0">Auto-create Event Listing</option></select>'
					+ '<div style="display:flex; align-items:center; gap:4px;"><input type="hidden" name="ev_image[]" class="guru-admin-ev-img-input" value="" /><button type="button" class="button button-small guru-admin-ev-img-btn" title="Featured Event Image">Image</button></div>'
					+ '<label title="Featured event for this month" style="display:inline-flex; align-items:center; gap:4px; font-size:11px; white-space:nowrap; cursor:pointer;"><input type="hidden" name="ev_featured[]" class="guru-admin-ev-feat-val" value="0" /><input type="checkbox" class="guru-admin-ev-feat-cb" /><span>Feat</span></label>'
					+ '<button type="button" class="button guru-admin-ev-remove">&times;</button>'
					+ '</div>';
				$('#guru_island_events_rows').append(row);
			});

			// Enforce 1 featured event per month in admin table.
			$(document).on('change', '.guru-admin-ev-feat-cb', function() {
				var row = $(this).closest('.guru-admin-ev-row');
				var isChecked = $(this).prop('checked');
				row.find('.guru-admin-ev-feat-val').val(isChecked ? '1' : '0');
				if (isChecked) {
					var mon = $.trim(row.find('input[name="ev_month[]"]').val()).toUpperCase();
					if (mon) {
						$('#guru_island_events_rows .guru-admin-ev-row').not(row).each(function() {
							var otherMon = $.trim($(this).find('input[name="ev_month[]"]').val()).toUpperCase();
							if (otherMon === mon) {
								$(this).find('.guru-admin-ev-feat-cb').prop('checked', false);
								$(this).find('.guru-admin-ev-feat-val').val('0');
							}
						});
					}
				}
			});

			// Per-event featured image picker.
			$(document).on('click', '.guru-admin-ev-img-btn', function(e) {
				e.preventDefault();
				var btn = $(this);
				var row = btn.closest('.guru-admin-ev-row');
				var evFrame = wp.media({
					title: 'Select Featured Event Image',
					button: { text: 'Use This Image' },
					multiple: false
				});
				evFrame.on('select', function() {
					var att = evFrame.state().get('selection').first().toJSON();
					if (att && att.url) {
						row.find('.guru-admin-ev-img-input').val(att.url);
						btn.text('Img ✓');
					}
				});
				evFrame.open();
			});

			var monthNames = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
			$(document).on('click', '.guru-admin-ev-pick-trigger', function() {
				var picker = $(this).closest('.guru-admin-ev-row').find('.guru-admin-ev-date-picker').get(0);
				if (!picker) return;
				if (typeof picker.showPicker === 'function') {
					picker.showPicker();
				} else {
					picker.focus();
					picker.click();
				}
			});

			$(document).on('change', '.guru-admin-ev-date-picker', function() {
				var val = $(this).val();
				if (!val) return;
				var parts = val.split('-');
				if (parts.length !== 3) return;
				var mIdx = parseInt(parts[1], 10) - 1;
				var day  = parts[2];
				var mon  = monthNames[mIdx] || '';
				var row  = $(this).closest('.guru-admin-ev-row');
				row.find('input[name="ev_day[]"]').val(day);
				row.find('input[name="ev_month[]"]').val(mon);
			});

			$(document).on('click', '.guru-admin-ev-remove', function() {
				$(this).closest('.guru-admin-ev-row').remove();
			});

			var presFrame;
			$('#guru_island_presented_logo_btn').on('click', function(e) {
				e.preventDefault();
				if (presFrame) {
					presFrame.open();
					return;
				}
				presFrame = wp.media({
					title: 'Select Presented By Logo',
					button: { text: 'Use This Logo' },
					multiple: false
				});
				presFrame.on('select', function() {
					var attachment = presFrame.state().get('selection').first().toJSON();
					if (attachment && attachment.url) {
						$('#guru_island_presented_logo').val(attachment.url);
						$('#guru_island_presented_logo_preview').attr('src', attachment.url).show();
						$('#guru_island_presented_logo_clear').show();
					}
				});
				presFrame.open();
			});

			$('#guru_island_presented_logo_clear').on('click', function() {
				$('#guru_island_presented_logo').val('');
				$('#guru_island_presented_logo_preview').attr('src', '').hide();
				$(this).hide();
			});

			// Enforce max 10 per hand-selected category.
			$(document).on('change', '.guru-handpick-cb', function() {
				var box = $(this).closest('.guru-handpick-box');
				var checked = box.find('.guru-handpick-cb:checked');
				if (checked.length > 10) {
					$(this).prop('checked', false);
					alert('You can select at most 10 offerings for this category.');
					return;
				}
				box.find('.guru-handpick-count').text(checked.length + ' / 10');
			});

			// Select All checkbox for Active Islands table.
			$('#guru-isl-select-all').on('change', function() {
				$('.guru-isl-row-cb').prop('checked', $(this).prop('checked'));
			});
			$(document).on('change', '.guru-isl-row-cb', function() {
				var total = $('.guru-isl-row-cb').length;
				var checked = $('.guru-isl-row-cb:checked').length;
				$('#guru-isl-select-all').prop('checked', total > 0 && total === checked);
			});

			// Drag & Drop sorting for Active Islands table.
			if ($.fn.sortable && $('#guru-isl-sortable-body').length) {
				var reorderNonce = <?php echo wp_json_encode( wp_create_nonce( 'guru_reorder_islands' ) ); ?>;
				$('#guru-isl-sortable-body').sortable({
					handle: '.guru-isl-drag-handle',
					axis: 'y',
					cursor: 'grabbing',
					update: function() {
						var orderIds = [];
						$('#guru-isl-sortable-body tr[data-island-id]').each(function(idx) {
							orderIds.push($(this).attr('data-island-id'));
							$(this).find('.guru-isl-order-num').text(idx + 1);
						});
						$('#guru-isl-reorder-status').text('Saving...');
						$.post(ajaxurl, {
							action: 'guru_reorder_islands',
							nonce: reorderNonce,
							order: orderIds
						}, function(res) {
							if (res && res.success) {
								$('#guru-isl-reorder-status').text('Order saved!');
								setTimeout(function() { $('#guru-isl-reorder-status').text(''); }, 2000);
							} else {
								$('#guru-isl-reorder-status').text('Failed to save order.');
							}
						});
					}
				});
			}
		});
		</script>
		<?php
	}

	/**
	 * Handles creating or updating an island from WP Admin.
	 */
	public static function handle_admin_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_save_island' );

		$island_id = isset( $_POST['island_id'] ) ? absint( $_POST['island_id'] ) : 0;
		$name      = isset( $_POST['island_name'] ) ? sanitize_text_field( wp_unslash( $_POST['island_name'] ) ) : '';
		$order     = isset( $_POST['menu_order'] ) ? absint( $_POST['menu_order'] ) : 0;
		$image_url = isset( $_POST['image_url'] ) ? esc_url_raw( wp_unslash( $_POST['image_url'] ) ) : '';
		$art_style     = isset( $_POST['art_style'] ) ? sanitize_key( wp_unslash( $_POST['art_style'] ) ) : 'peaks';
		$note          = isset( $_POST['details_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details_note'] ) ) : '';
		$best_time     = isset( $_POST['best_time'] ) ? sanitize_text_field( wp_unslash( $_POST['best_time'] ) ) : '';
		$getting_there = isset( $_POST['getting_there'] ) ? sanitize_text_field( wp_unslash( $_POST['getting_there'] ) ) : '';
		$language      = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '';
		$currency      = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '';

		if ( '' !== $name ) {
			$postarr = array(
				'post_type'   => self::CPT_SLUG,
				'post_status' => 'publish',
				'post_title'  => $name,
				'menu_order'  => $order,
			);
			if ( $island_id > 0 && self::CPT_SLUG === get_post_type( $island_id ) ) {
				$postarr['ID'] = $island_id;
				$pid           = wp_update_post( $postarr );
			} else {
				$pid = wp_insert_post( $postarr );
			}

			if ( $pid && ! is_wp_error( $pid ) ) {
				update_post_meta( $pid, '_guru_island_image', $image_url );
				update_post_meta( $pid, '_guru_island_art', $art_style );
				update_post_meta( $pid, '_guru_island_note', $note );
				update_post_meta( $pid, '_guru_island_best_time', $best_time );
				update_post_meta( $pid, '_guru_island_getting_there', $getting_there );
				update_post_meta( $pid, '_guru_island_language', $language );
				update_post_meta( $pid, '_guru_island_currency', $currency );

				$pres_logo = isset( $_POST['presented_logo'] ) ? esc_url_raw( wp_unslash( $_POST['presented_logo'] ) ) : '';
				$pres_name = isset( $_POST['presented_name'] ) ? sanitize_text_field( wp_unslash( $_POST['presented_name'] ) ) : '';
				update_post_meta( $pid, '_guru_island_presented_logo', $pres_logo );
				update_post_meta( $pid, '_guru_island_presented_name', $pres_name );

				$gallery_urls = isset( $_POST['gallery_urls'] ) && is_array( $_POST['gallery_urls'] ) ? array_values( array_filter( array_map( 'esc_url_raw', wp_unslash( $_POST['gallery_urls'] ) ) ) ) : array();
				update_post_meta( $pid, '_guru_island_gallery', $gallery_urls );

				$flag_title = isset( $_POST['flagship_title'] ) ? sanitize_text_field( wp_unslash( $_POST['flagship_title'] ) ) : '';
				$flag_meta  = isset( $_POST['flagship_meta'] ) ? sanitize_text_field( wp_unslash( $_POST['flagship_meta'] ) ) : '';
				$flag_url   = isset( $_POST['flagship_url'] ) ? esc_url_raw( wp_unslash( $_POST['flagship_url'] ) ) : '';
				update_post_meta( $pid, '_guru_island_flagship_title', $flag_title );
				update_post_meta( $pid, '_guru_island_flagship_meta', $flag_meta );
				update_post_meta( $pid, '_guru_island_flagship_url', $flag_url );

				$ev_days        = isset( $_POST['ev_day'] ) && is_array( $_POST['ev_day'] ) ? wp_unslash( $_POST['ev_day'] ) : array();
				$ev_months      = isset( $_POST['ev_month'] ) && is_array( $_POST['ev_month'] ) ? wp_unslash( $_POST['ev_month'] ) : array();
				$ev_titles      = isset( $_POST['ev_title'] ) && is_array( $_POST['ev_title'] ) ? wp_unslash( $_POST['ev_title'] ) : array();
				$ev_venues      = isset( $_POST['ev_venue'] ) && is_array( $_POST['ev_venue'] ) ? wp_unslash( $_POST['ev_venue'] ) : array();
				$ev_labels      = isset( $_POST['ev_label'] ) && is_array( $_POST['ev_label'] ) ? wp_unslash( $_POST['ev_label'] ) : array();
				$ev_urls        = isset( $_POST['ev_url'] ) && is_array( $_POST['ev_url'] ) ? wp_unslash( $_POST['ev_url'] ) : array();
				$ev_images      = isset( $_POST['ev_image'] ) && is_array( $_POST['ev_image'] ) ? wp_unslash( $_POST['ev_image'] ) : array();
				$ev_featured    = isset( $_POST['ev_featured'] ) && is_array( $_POST['ev_featured'] ) ? wp_unslash( $_POST['ev_featured'] ) : array();
				$ev_listing_ids = isset( $_POST['ev_listing_id'] ) && is_array( $_POST['ev_listing_id'] ) ? array_map( 'absint', wp_unslash( $_POST['ev_listing_id'] ) ) : array();
				$events         = array();
				$seen_feat_mon  = array();
				foreach ( $ev_titles as $idx => $ev_t ) {
					$ev_t = sanitize_text_field( $ev_t );
					if ( '' === $ev_t ) {
						continue;
					}
					$mon           = strtoupper( sanitize_text_field( isset( $ev_months[ $idx ] ) ? $ev_months[ $idx ] : 'MON' ) );
					$lbl           = isset( $ev_labels[ $idx ] ) ? sanitize_text_field( $ev_labels[ $idx ] ) : '';
					$venue_str     = sanitize_text_field( isset( $ev_venues[ $idx ] ) ? $ev_venues[ $idx ] : '' );
					$sel_lid       = isset( $ev_listing_ids[ $idx ] ) ? (int) $ev_listing_ids[ $idx ] : 0;
					$ev_listing_id = self::ensure_event_listing_id( $ev_t, $venue_str, $name, $sel_lid );
					$is_feat       = ! empty( $ev_featured[ $idx ] ) && '1' === (string) $ev_featured[ $idx ] && ! isset( $seen_feat_mon[ $mon ] );
					if ( $is_feat ) {
						$seen_feat_mon[ $mon ] = true;
					}
					$events[]      = array(
						'day'        => sanitize_text_field( isset( $ev_days[ $idx ] ) ? $ev_days[ $idx ] : '00' ),
						'month'      => $mon,
						'title'      => $ev_t,
						'venue'      => $venue_str,
						'label'      => $lbl !== '' ? $lbl : 'TICKETS',
						'url'        => esc_url_raw( isset( $ev_urls[ $idx ] ) ? $ev_urls[ $idx ] : '' ),
						'image'      => esc_url_raw( isset( $ev_images[ $idx ] ) ? $ev_images[ $idx ] : '' ),
						'featured'   => $is_feat ? '1' : '0',
						'listing_id' => $ev_listing_id,
					);
				}
				update_post_meta( $pid, '_guru_island_events', $events );

				// Section 4.2: Save hand-selected offerings (max 10 per category).
				$handpick_map = array(
					'stay'        => '_guru_island_selected_stay',
					'dine'        => '_guru_island_selected_dine',
					'experiences' => '_guru_island_selected_experiences',
					'property'    => '_guru_island_selected_property',
				);
				foreach ( $handpick_map as $cat_key => $meta_key ) {
					$field_name = 'handpick_' . $cat_key;
					$raw_ids    = isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) ? array_map( 'absint', wp_unslash( $_POST[ $field_name ] ) ) : array();
					$clean_ids  = array_slice( array_values( array_unique( array_filter( $raw_ids ) ) ), 0, 10 );
					update_post_meta( $pid, $meta_key, $clean_ids );
				}
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-islands' ) );
		exit;
	}

	/**
	 * Ensures an event has an individual published Event job_listing accessible through Find.
	 *
	 * @param string $title       Event title.
	 * @param string $venue       Venue/town string.
	 * @param string $island_name Island name.
	 * @param int    $selected_id Optional existing listing ID.
	 * @return int
	 */
	private static function ensure_event_listing_id( $title, $venue, $island_name, $selected_id = 0 ) {
		if ( $selected_id > 0 && 'job_listing' === get_post_type( $selected_id ) ) {
			return (int) $selected_id;
		}
		$existing = get_page_by_title( $title, OBJECT, 'job_listing' );
		if ( $existing && 'publish' === $existing->post_status ) {
			return (int) $existing->ID;
		}
		$new_id = wp_insert_post(
			array(
				'post_type'    => 'job_listing',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $venue ? sprintf( '%s — %s (%s)', $title, $venue, $island_name ) : $title,
			)
		);
		if ( $new_id && ! is_wp_error( $new_id ) ) {
			update_post_meta( $new_id, '_case27_listing_type', 'event' );
			$loc = trim( $venue . ( $venue && $island_name ? ', ' : '' ) . $island_name );
			if ( '' !== $loc ) {
				update_post_meta( $new_id, '_job_location', $loc );
			}
			return (int) $new_id;
		}
		return 0;
	}

	/**
	 * Handles deleting an island from WP Admin.
	 */
	public static function handle_admin_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		$island_id = isset( $_REQUEST['island_id'] ) ? absint( $_REQUEST['island_id'] ) : 0;
		check_admin_referer( 'guru_delete_island_' . $island_id );

		if ( $island_id > 0 && self::CPT_SLUG === get_post_type( $island_id ) ) {
			wp_delete_post( $island_id, true );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-islands' ) );
		exit;
	}

	/**
	 * Handles bulk deleting selected islands from WP Admin.
	 */
	public static function handle_admin_bulk_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_bulk_delete_islands' );

		$ids = isset( $_POST['island_ids'] ) && is_array( $_POST['island_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['island_ids'] ) ) : array();
		foreach ( $ids as $island_id ) {
			if ( $island_id > 0 && self::CPT_SLUG === get_post_type( $island_id ) ) {
				wp_delete_post( $island_id, true );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-islands' ) );
		exit;
	}

	/**
	 * AJAX handler: persists drag-and-drop island menu_order.
	 */
	public static function ajax_reorder_islands() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		check_ajax_referer( 'guru_reorder_islands', 'nonce' );

		$order = isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? array_map( 'absint', wp_unslash( $_POST['order'] ) ) : array();
		foreach ( $order as $pos => $island_id ) {
			if ( $island_id > 0 && self::CPT_SLUG === get_post_type( $island_id ) ) {
				wp_update_post(
					array(
						'ID'         => $island_id,
						'menu_order' => (int) ( $pos + 1 ),
					)
				);
			}
		}

		wp_send_json_success();
	}

	/**
	 * Saves the selected carousel arrow style from WP Admin > Guru Engine > Islands.
	 */
	public static function handle_admin_save_arrow_style() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_save_island_arrow_style' );

		$allowed = array( 'style-1', 'style-2', 'style-3', 'style-4', 'style-5' );
		$style   = isset( $_POST['arrow_style'] ) ? sanitize_key( wp_unslash( $_POST['arrow_style'] ) ) : 'style-1';
		if ( ! in_array( $style, $allowed, true ) ) {
			$style = 'style-1';
		}
		update_option( 'guru_island_arrow_style', $style );

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-islands' ) );
		exit;
	}

	/**
	 * Returns inline SVG illustration matching the editorial navy & mist aesthetic.
	 *
	 * @param string $art Artwork key.
	 * @return string
	 */
	private static function get_default_svg( $art ) {
		switch ( $art ) {
			case 'pier':
				return '<svg viewBox="0 0 300 400" preserveAspectRatio="xMidYMid slice" class="guru-isl-svg" aria-hidden="true"><rect width="300" height="400" fill="#EAECEF"/><circle cx="38" cy="175" r="28" fill="#FFFFFF"/><path d="M235 205 C238 165, 250 140, 268 128" stroke="#171D5C" stroke-width="5" fill="none"/><path d="M268 128 C242 118, 224 128, 214 142 M268 128 C252 108, 232 108, 218 118 M268 128 C286 116, 296 124, 300 136 M268 128 C286 138, 292 152, 290 166" stroke="#171D5C" stroke-width="4" fill="none"/><rect y="205" width="300" height="80" fill="#171D5C"/><rect y="285" width="300" height="115" fill="#7D879E"/><rect x="200" y="285" width="10" height="75" fill="#171D5C"/></svg>';
			case 'sail':
				return '<svg viewBox="0 0 300 400" preserveAspectRatio="xMidYMid slice" class="guru-isl-svg" aria-hidden="true"><rect width="300" height="400" fill="#EAECEF"/><polygon points="150,70 150,245 86,245" fill="#FFFFFF"/><polygon points="156,95 156,245 206,245" fill="#DCE1EA"/><rect x="148" y="65" width="3" height="190" fill="#171D5C"/><rect y="255" width="300" height="145" fill="#171D5C"/></svg>';
			case 'sunset':
				return '<svg viewBox="0 0 300 400" preserveAspectRatio="xMidYMid slice" class="guru-isl-svg" aria-hidden="true"><rect width="300" height="400" fill="#EAECEF"/><circle cx="255" cy="185" r="48" fill="#FFFFFF"/><path d="M0 198 Q75 186 150 205 T300 205 L300 400 L0 400 Z" fill="#171D5C"/><rect x="235" y="220" width="42" height="5" fill="#FFFFFF" opacity="0.65"/></svg>';
			case 'peaks':
			default:
				return '<svg viewBox="0 0 300 400" preserveAspectRatio="xMidYMid slice" class="guru-isl-svg" aria-hidden="true"><rect width="300" height="400" fill="#EAECEF"/><polygon points="0,275 56,115 118,275" fill="#171D5C"/><polygon points="92,275 186,150 282,275" fill="#171D5C"/><rect y="275" width="300" height="125" fill="#8C96AD"/></svg>';
		}
	}

	/**
	 * Renders [guru_explore_islands] shortcode with 4 visible cards and manual horizontal drag/swipe carousel.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		$islands = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
			)
		);

		if ( empty( $islands ) ) {
			return '';
		}

		$uid         = wp_unique_id( 'guru-islands-' );
		$arrow_style = (string) get_option( 'guru_island_arrow_style', 'style-1' );
		if ( ! in_array( $arrow_style, array( 'style-1', 'style-2', 'style-3', 'style-4', 'style-5' ), true ) ) {
			$arrow_style = 'style-1';
		}
		ob_start();
		?>
		<section class="guru-isl-section" id="<?php echo esc_attr( $uid ); ?>">
			<div class="guru-isl-carousel-wrap is-arrow-<?php echo esc_attr( $arrow_style ); ?>">
				<button type="button" class="guru-isl-nav-btn is-prev" aria-label="Previous islands">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="square" stroke-linejoin="miter" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
				</button>
				<div class="guru-isl-track" role="region" aria-label="Explore by island">
					<?php foreach ( $islands as $isl ) : ?>
						<?php
						$img_url = (string) get_post_meta( $isl->ID, '_guru_island_image', true );
						$art     = (string) get_post_meta( $isl->ID, '_guru_island_art', true );
						$url     = get_permalink( $isl->ID );
						?>
						<a href="<?php echo esc_url( $url ); ?>" class="guru-isl-card" draggable="false">
							<?php if ( $img_url ) : ?>
								<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $isl->post_title ); ?>" class="guru-isl-img" loading="lazy" draggable="false" />
							<?php else : ?>
								<?php echo self::get_default_svg( $art ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>
							<span class="guru-isl-grad" aria-hidden="true"></span>
							<span class="guru-isl-name"><?php echo esc_html( $isl->post_title ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
				<button type="button" class="guru-isl-nav-btn is-next" aria-label="Next islands">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square" stroke-linejoin="miter" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
				</button>
			</div>
		</section>
		<script>
		(function() {
			var root = document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
			if (!root) return;
			var track = root.querySelector('.guru-isl-track');
			if (!track) return;

			var prevBtn = root.querySelector('.guru-isl-nav-btn.is-prev');
			var nextBtn = root.querySelector('.guru-isl-nav-btn.is-next');
			var stepSize = function() {
				var firstCard = track.querySelector('.guru-isl-card');
				return firstCard ? (firstCard.offsetWidth + 16) : 300;
			};
			if (prevBtn) {
				prevBtn.addEventListener('click', function() {
					track.scrollBy({ left: -stepSize(), behavior: 'smooth' });
				});
			}
			if (nextBtn) {
				nextBtn.addEventListener('click', function() {
					track.scrollBy({ left: stepSize(), behavior: 'smooth' });
				});
			}

			var isDown = false, startX = 0, scrollLeft = 0, moved = false;

			track.addEventListener('mousedown', function(e) {
				isDown = true;
				moved = false;
				startX = e.pageX - track.offsetLeft;
				scrollLeft = track.scrollLeft;
				track.classList.add('is-dragging');
			});

			window.addEventListener('mouseup', function() {
				if (!isDown) return;
				isDown = false;
				track.classList.remove('is-dragging');
			});

			track.addEventListener('mousemove', function(e) {
				if (!isDown) return;
				e.preventDefault();
				var x = e.pageX - track.offsetLeft;
				var walk = (x - startX) * 1.25;
				if (Math.abs(walk) > 6) moved = true;
				track.scrollLeft = scrollLeft - walk;
			});

			track.querySelectorAll('.guru-isl-card').forEach(function(card) {
				card.addEventListener('click', function(e) {
					if (moved) {
						e.preventDefault();
						moved = false;
					}
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renders the Coming Soon details view on single /island/<slug>/ pages.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_single_island_content( $content ) {
		if ( ! is_singular( self::CPT_SLUG ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$island_id     = get_the_ID();
		$title         = get_the_title( $island_id );
		$note          = trim( (string) get_post_meta( $island_id, '_guru_island_note', true ) );
		$best_time     = trim( (string) get_post_meta( $island_id, '_guru_island_best_time', true ) );
		$getting_there = trim( (string) get_post_meta( $island_id, '_guru_island_getting_there', true ) );
		$language      = trim( (string) get_post_meta( $island_id, '_guru_island_language', true ) );
		$currency      = trim( (string) get_post_meta( $island_id, '_guru_island_currency', true ) );
		$img_url       = (string) get_post_meta( $island_id, '_guru_island_image', true );
		$art           = (string) get_post_meta( $island_id, '_guru_island_art', true );
		$pres_logo     = trim( (string) get_post_meta( $island_id, '_guru_island_presented_logo', true ) );
		$pres_name     = trim( (string) get_post_meta( $island_id, '_guru_island_presented_name', true ) );

		if ( '' === $pres_logo ) {
			$custom_logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $custom_logo_id > 0 ) {
				$pres_logo = (string) wp_get_attachment_image_url( $custom_logo_id, 'full' );
			}
		}
		if ( '' === $pres_logo && function_exists( 'c27' ) ) {
			$site_logo = c27()->get_setting( 'general_site_logo' );
			if ( is_array( $site_logo ) && ! empty( $site_logo['id'] ) ) {
				$pres_logo = (string) wp_get_attachment_image_url( (int) $site_logo['id'], 'full' );
			} elseif ( is_numeric( $site_logo ) && (int) $site_logo > 0 ) {
				$pres_logo = (string) wp_get_attachment_image_url( (int) $site_logo, 'full' );
			} elseif ( is_string( $site_logo ) && '' !== $site_logo ) {
				$pres_logo = $site_logo;
			}
		}
		if ( '' === $pres_logo ) {
			$header_logo = get_option( 'options_general_site_logo' ) ?: get_option( 'options_header_logo' );
			if ( is_numeric( $header_logo ) && (int) $header_logo > 0 ) {
				$pres_logo = (string) wp_get_attachment_image_url( (int) $header_logo, 'full' );
			} elseif ( is_string( $header_logo ) && '' !== $header_logo ) {
				$pres_logo = $header_logo;
			}
		}

		$facts = array();
		if ( '' !== $best_time ) {
			$facts[] = array( 'label' => 'BEST TIME TO VISIT', 'value' => $best_time );
		}
		if ( '' !== $getting_there ) {
			$facts[] = array( 'label' => 'GETTING THERE', 'value' => $getting_there );
		}
		if ( '' !== $language ) {
			$facts[] = array( 'label' => 'LANGUAGE', 'value' => $language );
		}
		if ( '' !== $currency ) {
			$facts[] = array( 'label' => 'CURRENCY', 'value' => $currency );
		}

		ob_start();
		?>
		<div class="guru-isl-hero">
			<?php if ( $img_url ) : ?>
				<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" class="guru-isl-hero-bg" />
			<?php else : ?>
				<?php echo str_replace( 'class="guru-isl-svg"', 'class="guru-isl-hero-bg guru-isl-svg"', self::get_default_svg( $art ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
			<div class="guru-isl-hero-overlay" aria-hidden="true"></div>
			<div class="guru-isl-hero-inner">
				<h1 class="guru-isl-hero-title"><?php echo esc_html( $title ); ?></h1>
				<?php if ( '' !== $pres_logo || '' !== $pres_name ) : ?>
					<div class="guru-isl-presented-box">
						<span class="guru-isl-presented-label">PRESENTED BY</span>
						<?php if ( '' !== $pres_logo ) : ?>
							<img src="<?php echo esc_url( $pres_logo ); ?>" alt="<?php echo esc_attr( $pres_name ); ?>" class="guru-isl-presented-logo" />
						<?php else : ?>
							<span class="guru-isl-presented-logo-placeholder">LOGO</span>
						<?php endif; ?>
						<?php if ( '' !== $pres_name ) : ?>
							<span class="guru-isl-presented-name"><?php echo esc_html( $pres_name ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( '' !== $note || ! empty( $facts ) ) : ?>
			<div class="guru-isl-intro-section">
				<div class="guru-isl-intro-grid">
					<div class="guru-isl-intro-col">
						<?php if ( '' !== $note ) : ?>
							<p class="guru-isl-intro-text"><?php echo esc_html( $note ); ?></p>
						<?php endif; ?>
					</div>
					<?php if ( ! empty( $facts ) ) : ?>
						<div class="guru-isl-facts-grid">
							<?php foreach ( $facts as $fact ) : ?>
								<div class="guru-isl-fact-item">
									<div class="guru-isl-fact-label"><?php echo esc_html( $fact['label'] ); ?></div>
									<div class="guru-isl-fact-val"><?php echo esc_html( $fact['value'] ); ?></div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>

		<?php
		$gallery     = get_post_meta( $island_id, '_guru_island_gallery', true );
		$gallery     = is_array( $gallery ) ? array_values( array_filter( $gallery ) ) : array();
		$flag_title  = trim( (string) get_post_meta( $island_id, '_guru_island_flagship_title', true ) );
		$flag_meta   = trim( (string) get_post_meta( $island_id, '_guru_island_flagship_meta', true ) );
		$flag_url    = trim( (string) get_post_meta( $island_id, '_guru_island_flagship_url', true ) );
		$events_list = get_post_meta( $island_id, '_guru_island_events', true );
		$events_list = is_array( $events_list ) ? $events_list : array();

		if ( ! empty( $gallery ) || '' !== $flag_title || ! empty( $events_list ) ) :
			$months = array();
			foreach ( $events_list as $ev ) {
				if ( ! empty( $ev['month'] ) && ! in_array( strtoupper( $ev['month'] ), $months, true ) ) {
					$months[] = strtoupper( $ev['month'] );
				}
			}
			$ev_uid = wp_unique_id( 'guru-isl-ev-' );
			?>
			<div class="guru-isl-events-section" id="<?php echo esc_attr( $ev_uid ); ?>">
				<div class="guru-isl-events-head">
					<div>
						<div class="guru-isl-fact-label">PRESENTED BY <?php echo esc_html( strtoupper( $pres_name ?: 'THE CARIBBEAN GURU' ) ); ?></div>
						<h2 class="guru-isl-events-title">Events in <?php echo esc_html( $title ); ?></h2>
					</div>
				</div>

				<?php if ( ! empty( $months ) ) : ?>
					<div class="guru-isl-months-bar">
						<button type="button" class="guru-isl-month-btn is-active" data-month="ALL">ALL</button>
						<?php foreach ( $months as $m ) : ?>
							<button type="button" class="guru-isl-month-btn" data-month="<?php echo esc_attr( $m ); ?>"><?php echo esc_html( $m ); ?></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<div class="guru-isl-events-grid">
					<?php
					$featured_map = array(
						'ALL' => array(
							'image'      => '',
							'meta'       => $flag_meta,
							'title'      => $flag_title,
							'ticket_url' => $flag_url ?: '#',
							'view_url'   => '',
						),
					);
					foreach ( $events_list as $ev ) {
						$ev_m   = ! empty( $ev['month'] ) ? strtoupper( $ev['month'] ) : 'MON';
						$ev_d   = ! empty( $ev['day'] ) ? $ev['day'] : '00';
						$ev_v   = ! empty( $ev['venue'] ) ? $ev['venue'] : '';
						$ev_lid = isset( $ev['listing_id'] ) ? (int) $ev['listing_id'] : 0;
						$ev_vu  = $ev_lid > 0 ? get_permalink( $ev_lid ) : '';
						$entry  = array(
							'image'      => ! empty( $ev['image'] ) ? $ev['image'] : '',
							'meta'       => trim( $ev_d . ' ' . $ev_m . ( $ev_v ? ' · ' . $ev_v : '' ) ),
							'title'      => $ev['title'],
							'ticket_url' => ! empty( $ev['url'] ) ? $ev['url'] : ( $ev_vu ?: '#' ),
							'view_url'   => $ev_vu,
						);
						if ( ! isset( $featured_map[ $ev_m ] ) || ! empty( $ev['featured'] ) ) {
							$featured_map[ $ev_m ] = $entry;
						}
					}
					?>
					<div class="guru-isl-flagship-col">
						<div class="guru-isl-gal-carousel">
							<div class="guru-isl-gal-track">
								<?php if ( ! empty( $gallery ) ) : ?>
									<?php foreach ( $gallery as $g_url ) : ?>
										<div class="guru-isl-gal-slide">
											<img src="<?php echo esc_url( $g_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" />
										</div>
									<?php endforeach; ?>
								<?php else : ?>
									<div class="guru-isl-gal-slide">
										<?php echo self::get_default_svg( 'sunset' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</div>
								<?php endif; ?>
							</div>
							<img src="" alt="" class="guru-isl-month-feat-img" style="display:none; position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:2;" />
							<?php if ( count( $gallery ) > 1 ) : ?>
								<button type="button" class="guru-isl-gal-arrow is-prev" aria-label="Previous image">&lsaquo;</button>
								<button type="button" class="guru-isl-gal-arrow is-next" aria-label="Next image">&rsaquo;</button>
							<?php endif; ?>
						</div>
						<div class="guru-isl-flagship-meta" style="<?php echo '' === $flag_meta ? 'display:none;' : ''; ?>"><?php echo esc_html( $flag_meta ); ?></div>
						<h3 class="guru-isl-flagship-title" style="<?php echo '' === $flag_title ? 'display:none;' : ''; ?>"><?php echo esc_html( $flag_title ); ?></h3>
						<div class="guru-isl-flagship-actions" style="display:flex; align-items:center; gap:16px;">
							<a href="<?php echo esc_url( $flag_url ?: '#' ); ?>" class="guru-isl-tickets-btn" style="<?php echo '' === $flag_title ? 'display:none;' : ''; ?>">GET TICKETS</a>
							<a href="#" class="guru-isl-ev-view-link guru-isl-flagship-view" style="display:none;" title="View Event">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
								<span>VIEW EVENT</span>
							</a>
						</div>
					</div>

					<?php if ( ! empty( $events_list ) ) : ?>
						<div class="guru-isl-ev-list">
							<?php foreach ( $events_list as $ev ) : ?>
								<?php $ev_m = ! empty( $ev['month'] ) ? strtoupper( $ev['month'] ) : 'MON'; ?>
								<div class="guru-isl-ev-row" data-month="<?php echo esc_attr( $ev_m ); ?>">
									<div class="guru-isl-ev-date">
										<span class="guru-isl-ev-day"><?php echo esc_html( ! empty( $ev['day'] ) ? $ev['day'] : '00' ); ?></span>
										<span class="guru-isl-ev-mon"><?php echo esc_html( $ev_m ); ?></span>
									</div>
									<div class="guru-isl-ev-info">
										<div class="guru-isl-ev-name"><?php echo esc_html( $ev['title'] ); ?></div>
										<?php if ( ! empty( $ev['venue'] ) ) : ?>
											<div class="guru-isl-ev-venue"><?php echo esc_html( $ev['venue'] ); ?></div>
										<?php endif; ?>
									</div>
									<?php
									$ev_ticket_label = isset( $ev['label'] ) && '' !== trim( $ev['label'] ) ? $ev['label'] : 'TICKETS';
									$ev_lid          = isset( $ev['listing_id'] ) ? (int) $ev['listing_id'] : 0;
									if ( $ev_lid <= 0 || 'job_listing' !== get_post_type( $ev_lid ) ) {
										$ev_lid = self::ensure_event_listing_id( $ev['title'], isset( $ev['venue'] ) ? $ev['venue'] : '', $title, 0 );
									}
									$ev_view_url = $ev_lid > 0 ? get_permalink( $ev_lid ) : add_query_arg( 'search_keywords', $ev['title'], home_url( '/explore/' ) );
									?>
									<div class="guru-isl-ev-actions">
										<span class="guru-isl-ev-ticket-link"><?php echo esc_html( strtoupper( $ev_ticket_label ) ); ?></span>
										<a href="<?php echo esc_url( $ev_view_url ); ?>" class="guru-isl-ev-view-link" title="View Event">
											<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
											<span>VIEW</span>
										</a>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<script>
			(function() {
				var root = document.getElementById(<?php echo wp_json_encode( $ev_uid ); ?>);
				if (!root) return;
				var track = root.querySelector('.guru-isl-gal-track');
				var prev  = root.querySelector('.guru-isl-gal-arrow.is-prev');
				var next  = root.querySelector('.guru-isl-gal-arrow.is-next');
				if (track && prev && next) {
					prev.addEventListener('click', function() {
						track.scrollBy({ left: -track.clientWidth, behavior: 'smooth' });
					});
					next.addEventListener('click', function() {
						track.scrollBy({ left: track.clientWidth, behavior: 'smooth' });
					});
				}
				var featuredMap = <?php echo wp_json_encode( $featured_map ); ?>;
				var featImgEl   = root.querySelector('.guru-isl-month-feat-img');
				var featMetaEl  = root.querySelector('.guru-isl-flagship-meta');
				var featTitleEl = root.querySelector('.guru-isl-flagship-title');
				var featTickEl  = root.querySelector('.guru-isl-tickets-btn');
				var featViewEl  = root.querySelector('.guru-isl-flagship-view');

				root.querySelectorAll('.guru-isl-month-btn').forEach(function(btn) {
					btn.addEventListener('click', function() {
						root.querySelectorAll('.guru-isl-month-btn').forEach(function(b) { b.classList.remove('is-active'); });
						btn.classList.add('is-active');
						var m = btn.getAttribute('data-month');
						root.querySelectorAll('.guru-isl-ev-row').forEach(function(row) {
							row.style.display = (m === 'ALL' || row.getAttribute('data-month') === m) ? '' : 'none';
						});
						var f = featuredMap[m] || featuredMap['ALL'];
						if (f) {
							if (featImgEl) {
								if (f.image) {
									featImgEl.src = f.image;
									featImgEl.style.display = 'block';
								} else {
									featImgEl.style.display = 'none';
								}
							}
							if (featMetaEl) {
								featMetaEl.textContent = f.meta || '';
								featMetaEl.style.display = f.meta ? '' : 'none';
							}
							if (featTitleEl) {
								featTitleEl.textContent = f.title || '';
								featTitleEl.style.display = f.title ? '' : 'none';
							}
							if (featTickEl) {
								featTickEl.href = f.ticket_url || '#';
								featTickEl.style.display = f.title ? '' : 'none';
							}
							if (featViewEl) {
								if (f.view_url) {
									featViewEl.href = f.view_url;
									featViewEl.style.display = '';
								} else {
									featViewEl.style.display = 'none';
								}
							}
						}
					});
				});
			})();
			</script>
		<?php endif; ?>

		<?php
		$explore_url   = add_query_arg( 'search_location', $title, home_url( '/explore/' ) );
		$concierge_url = home_url( '/concierge/' );
		$sel_stay      = get_post_meta( $island_id, '_guru_island_selected_stay', true );
		$sel_dine      = get_post_meta( $island_id, '_guru_island_selected_dine', true );
		$sel_exp       = get_post_meta( $island_id, '_guru_island_selected_experiences', true );
		$sel_prop      = get_post_meta( $island_id, '_guru_island_selected_property', true );
		$stay_cnt      = str_pad( (string) ( is_array( $sel_stay ) ? count( $sel_stay ) : 0 ), 2, '0', STR_PAD_LEFT );
		$dine_cnt      = str_pad( (string) ( is_array( $sel_dine ) ? count( $sel_dine ) : 0 ), 2, '0', STR_PAD_LEFT );
		$exp_cnt       = str_pad( (string) ( is_array( $sel_exp ) ? count( $sel_exp ) : 0 ), 2, '0', STR_PAD_LEFT );
		$prop_cnt      = str_pad( (string) ( is_array( $sel_prop ) ? count( $sel_prop ) : 0 ), 2, '0', STR_PAD_LEFT );
		$more_cards    = array(
			array(
				'title' => 'Stay',
				'sub'   => $stay_cnt . ' places',
				'url'   => add_query_arg( array( 'type' => 'place', 'destination_id' => $island_id, 'offering_cat' => 'stay' ), $explore_url ),
				'svg'   => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 7v11M21 18v-5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v5M3 14h18M7 10a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/></svg>',
			),
			array(
				'title' => 'Dine',
				'sub'   => $dine_cnt . ' places',
				'url'   => add_query_arg( array( 'type' => 'place', 'destination_id' => $island_id, 'offering_cat' => 'dine' ), $explore_url ),
				'svg'   => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18M16 3v18M16 3c2.5 0 4 2 4 5s-1.5 5-4 5"/></svg>',
			),
			array(
				'title' => 'Experiences',
				'sub'   => $exp_cnt . ' places',
				'url'   => add_query_arg( array( 'type' => 'event', 'destination_id' => $island_id, 'offering_cat' => 'experiences' ), $explore_url ),
				'svg'   => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
			),
			array(
				'title' => 'Property',
				'sub'   => $prop_cnt . ' listings',
				'url'   => add_query_arg( array( 'type' => 'real-estate', 'destination_id' => $island_id, 'offering_cat' => 'property' ), $explore_url ),
				'svg'   => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 10.5 12 3l9 7.5V21H3V10.5Z"/><path d="M9 21v-6h6v6"/></svg>',
			),
		);
		?>
		<div class="guru-isl-more-section">
			<div class="guru-isl-fact-label">HAND-SELECTED</div>
			<h2 class="guru-isl-events-title" style="margin-bottom:24px;">More in <?php echo esc_html( $title ); ?></h2>
			<div class="guru-isl-more-grid">
				<?php foreach ( $more_cards as $mc ) : ?>
					<a href="<?php echo esc_url( $mc['url'] ); ?>" class="guru-isl-more-card">
						<span class="guru-isl-more-icon" aria-hidden="true"><?php echo $mc['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="guru-isl-more-title"><?php echo esc_html( $mc['title'] ); ?></span>
						<span class="guru-isl-more-sub"><?php echo esc_html( $mc['sub'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="guru-isl-cta-banner">
			<div class="guru-isl-cta-inner">
				<div class="guru-isl-cta-eyebrow">BY INVITATION</div>
				<h2 class="guru-isl-cta-title">Let a guru put your <?php echo esc_html( $title ); ?> trip together.</h2>
				<a href="<?php echo esc_url( $concierge_url ); ?>" class="guru-isl-cta-btn">REQUEST AN INTRODUCTION</a>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Filters Find (/explore/) queries when opened from a More in [Island] hand-selected card.
	 *
	 * @param WP_Query $query Current query.
	 */
	public static function filter_explore_by_handpicked( $query ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( 'job_listing' !== $query->get( 'post_type' ) ) {
			return;
		}

		$island_id = isset( $_REQUEST['destination_id'] ) ? absint( $_REQUEST['destination_id'] ) : 0;
		$cat       = isset( $_REQUEST['offering_cat'] ) ? sanitize_key( wp_unslash( $_REQUEST['offering_cat'] ) ) : '';

		if ( ( ! $island_id || ! $cat ) && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$ref_q = wp_parse_url( wp_unslash( $_SERVER['HTTP_REFERER'] ), PHP_URL_QUERY );
			if ( is_string( $ref_q ) && '' !== $ref_q ) {
				parse_str( $ref_q, $ref_args );
				if ( ! $island_id && ! empty( $ref_args['destination_id'] ) ) {
					$island_id = absint( $ref_args['destination_id'] );
				}
				if ( '' === $cat && ! empty( $ref_args['offering_cat'] ) ) {
					$cat = sanitize_key( $ref_args['offering_cat'] );
				}
			}
		}

		if ( $island_id <= 0 || '' === $cat ) {
			return;
		}

		$meta_map = array(
			'stay'        => '_guru_island_selected_stay',
			'dine'        => '_guru_island_selected_dine',
			'experiences' => '_guru_island_selected_experiences',
			'property'    => '_guru_island_selected_property',
		);
		if ( ! isset( $meta_map[ $cat ] ) ) {
			return;
		}

		$selected = get_post_meta( $island_id, $meta_map[ $cat ], true );
		$selected = is_array( $selected ) ? array_values( array_filter( array_map( 'absint', $selected ) ) ) : array();
		if ( ! empty( $selected ) ) {
			$query->set( 'post__in', $selected );
			$query->set( 'meta_query', array() );
			$query->set( 'tax_query', array() );
			$query->set( 's', '' );
		} else {
			$query->set( 'post__in', array( 0 ) );
		}
	}

	/**
	 * Builds a map of listing_id => "Recommended by [Authority]" across all islands
	 * (covering Stay, Dine, Experiences, Property selections and official Calendar Events).
	 *
	 * @return array<int, string>
	 */
	public static function get_recommended_listings_map() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}

		$cache   = array();
		$islands = get_posts(
			array(
				'post_type'      => self::CPT_SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);

		$meta_keys = array(
			'_guru_island_selected_stay',
			'_guru_island_selected_dine',
			'_guru_island_selected_experiences',
			'_guru_island_selected_property',
		);

		foreach ( $islands as $island ) {
			$pres_name = trim( (string) get_post_meta( $island->ID, '_guru_island_presented_name', true ) );
			if ( '' === $pres_name ) {
				$pres_name = $island->post_title . ' Tourism Authority';
			}
			$pres_name = trim( html_entity_decode( $pres_name, ENT_QUOTES, 'UTF-8' ) );
			$label     = 'Recommended by ' . ( 0 === stripos( $pres_name, 'the ' ) ? $pres_name : 'the ' . $pres_name );

			foreach ( $meta_keys as $mk ) {
				$ids = get_post_meta( $island->ID, $mk, true );
				if ( is_array( $ids ) ) {
					foreach ( $ids as $lid ) {
						$lid = absint( $lid );
						if ( $lid > 0 && ! isset( $cache[ $lid ] ) ) {
							$cache[ $lid ] = $label;
						}
					}
				}
			}

			$events = get_post_meta( $island->ID, '_guru_island_events', true );
			if ( is_array( $events ) ) {
				foreach ( $events as $ev ) {
					$lid = ! empty( $ev['listing_id'] ) ? absint( $ev['listing_id'] ) : 0;
					if ( $lid > 0 && ! isset( $cache[ $lid ] ) ) {
						$cache[ $lid ] = $label;
					}
				}
			}
		}

		return $cache;
	}

	/**
	 * Injects the Tourism Authority recommendation badge into cached preview cards.
	 *
	 * @param string $html       Cached card HTML.
	 * @param int    $listing_id Listing ID.
	 * @return string
	 */
	public static function inject_recommendation_badge_in_cache( $html, $listing_id ) {
		$map = self::get_recommended_listings_map();
		$lid = absint( $listing_id );
		if ( ! $lid || empty( $map[ $lid ] ) || false !== strpos( $html, 'guru-ta-rec-badge' ) ) {
			return $html;
		}

		$label = esc_html( $map[ $lid ] );
		$badge = '<div class="guru-ta-rec-badge" title="' . esc_attr( $map[ $lid ] ) . '">'
			. '<span class="guru-ta-rec-icon" aria-hidden="true">&#10003;</span>'
			. '<span class="guru-ta-rec-text">' . $label . '</span>'
			. '</div>';

		$replaced = preg_replace( '/(<h4\b[^>]*class="[^"]*listing-preview-title[^"]*"[^>]*>)/i', $badge . '$1', $html, 1 );
		return is_string( $replaced ) && '' !== $replaced ? $replaced : $html;
	}

	/**
	 * Outputs CSS and lightweight JS observer so recommended listings show their
	 * Tourism Authority badge on /explore/ (SSR, AJAX, cached, or uncached).
	 */
	public static function render_recommendation_badges_assets() {
		if ( is_admin() ) {
			return;
		}

		$map = self::get_recommended_listings_map();
		if ( empty( $map ) ) {
			return;
		}
		?>
		<style id="guru-ta-rec-badge-css">
			.guru-ta-rec-badge {
				display: inline-flex;
				align-items: center;
				gap: 5px;
				background: #13266E;
				color: #ffffff;
				font-size: 10px;
				font-weight: 600;
				line-height: 1.3;
				letter-spacing: 0.04em;
				padding: 4px 8px;
				margin-bottom: 8px;
				border-radius: 0;
				max-width: 100%;
				box-shadow: 0 2px 6px rgba(19, 38, 110, 0.25);
			}
			.guru-ta-rec-icon {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				width: 13px;
				height: 13px;
				background: rgba(255, 255, 255, 0.2);
				color: #ffffff;
				font-size: 9px;
				flex-shrink: 0;
			}
			.guru-ta-rec-text {
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
			}
		</style>
		<script id="guru-ta-rec-badge-js">
			(function () {
				var map = <?php echo wp_json_encode( $map ); ?>;
				if (!map) return;

				function applyBadges(root) {
					var cards = (root || document).querySelectorAll('.listing-preview[data-id^="listing-id-"]');
					for (var i = 0; i < cards.length; i++) {
						var card = cards[i];
						if (card.querySelector('.guru-ta-rec-badge')) continue;
						var rawId = card.getAttribute('data-id') || '';
						var id = rawId.replace('listing-id-', '');
						if (!map[id]) continue;

						var titleEl = card.querySelector('.listing-preview-title');
						if (!titleEl || !titleEl.parentNode) continue;

						var badge = document.createElement('div');
						badge.className = 'guru-ta-rec-badge';
						badge.setAttribute('title', map[id]);

						var icon = document.createElement('span');
						icon.className = 'guru-ta-rec-icon';
						icon.setAttribute('aria-hidden', 'true');
						icon.innerHTML = '&#10003;';

						var text = document.createElement('span');
						text.className = 'guru-ta-rec-text';
						text.textContent = map[id];

						badge.appendChild(icon);
						badge.appendChild(text);
						titleEl.parentNode.insertBefore(badge, titleEl);
					}
				}

				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', function () { applyBadges(document); });
				} else {
					applyBadges(document);
				}

				if (window.MutationObserver && document.body) {
					var observer = new MutationObserver(function (mutations) {
						for (var i = 0; i < mutations.length; i++) {
							if (mutations[i].addedNodes && mutations[i].addedNodes.length) {
								applyBadges(document);
								break;
							}
						}
					});
					observer.observe(document.body, { childList: true, subtree: true });
				}
			})();
		</script>
		<?php
	}
}
