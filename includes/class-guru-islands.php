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
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 26 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_media' ) );
		add_action( 'admin_post_guru_save_island', array( __CLASS__, 'handle_admin_save' ) );
		add_action( 'admin_post_guru_delete_island', array( __CLASS__, 'handle_admin_delete' ) );
		add_shortcode( 'guru_explore_islands', array( __CLASS__, 'render_shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_single_island_content' ) );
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
	 * Enqueues WordPress Media Library scripts on the Islands admin page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_admin_media( $hook_suffix ) {
		if ( false !== strpos( (string) $hook_suffix, 'guru-engine-islands' ) ) {
			wp_enqueue_media();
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
		?>
		<div class="wrap">
			<h1>Explore by Island</h1>
			<p>Use shortcode <code>[guru_explore_islands]</code> on any page to display the 4-card horizontal carousel.</p>

			<h2><?php echo $edit_post ? 'Edit Island' : 'Add New Island'; ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff; border:1px solid #ccd0d4; padding:16px; max-width:760px; display:grid; gap:10px;">
				<input type="hidden" name="action" value="guru_save_island" />
				<?php wp_nonce_field( 'guru_save_island' ); ?>
				<?php if ( $edit_post ) : ?>
					<input type="hidden" name="island_id" value="<?php echo (int) $edit_post->ID; ?>" />
				<?php endif; ?>

				<div style="display:grid; grid-template-columns:2fr 1fr; gap:10px;">
					<input type="text" name="island_name" required placeholder="Island Name (e.g. Saint Lucia)" value="<?php echo $edit_post ? esc_attr( $edit_post->post_title ) : ''; ?>" />
					<input type="number" name="menu_order" min="0" placeholder="Order (e.g. 1)" value="<?php echo $edit_post ? (int) $edit_post->menu_order : ( count( $islands ) + 1 ); ?>" />
				</div>

				<?php $edit_img = $edit_post ? (string) get_post_meta( $edit_post->ID, '_guru_island_image', true ) : ''; ?>
				<div style="display:flex; gap:8px; align-items:center;">
					<input type="url" id="guru_island_image_url" name="image_url" placeholder="Card Image URL (or choose from WordPress Media Library)" value="<?php echo esc_attr( $edit_img ); ?>" style="flex:1;" />
					<button type="button" id="guru_island_media_btn" class="button">Select Image</button>
				</div>
				<div id="guru_island_image_preview" style="<?php echo $edit_img ? '' : 'display:none;'; ?>">
					<img src="<?php echo esc_url( $edit_img ); ?>" alt="" style="max-width:100px; height:auto; border:1px solid #ccd0d4;" />
				</div>

				<?php $cur_art = $edit_post ? (string) get_post_meta( $edit_post->ID, '_guru_island_art', true ) : 'peaks'; ?>
				<select name="art_style" style="width:100%; max-width:100%;">
					<option value="peaks" <?php selected( $cur_art, 'peaks' ); ?>>Default Illustration: Twin Peaks</option>
					<option value="pier" <?php selected( $cur_art, 'pier' ); ?>>Default Illustration: Palm &amp; Pier</option>
					<option value="sail" <?php selected( $cur_art, 'sail' ); ?>>Default Illustration: Sailboat</option>
					<option value="sunset" <?php selected( $cur_art, 'sunset' ); ?>>Default Illustration: Horizon Sunset</option>
				</select>

				<textarea name="details_note" rows="2" placeholder="Short introduction to the island..." style="width:100%;"><?php echo $edit_post ? esc_textarea( (string) get_post_meta( $edit_post->ID, '_guru_island_note', true ) ) : ''; ?></textarea>

				<div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
					<input type="text" name="best_time" placeholder="Best Time to Visit (e.g. December – May)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_best_time', true ) ) : ''; ?>" />
					<input type="text" name="getting_there" placeholder="Getting There (e.g. Airports)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_getting_there', true ) ) : ''; ?>" />
					<input type="text" name="language" placeholder="Language (e.g. English)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_language', true ) ) : ''; ?>" />
					<input type="text" name="currency" placeholder="Currency (e.g. XCD)" value="<?php echo $edit_post ? esc_attr( (string) get_post_meta( $edit_post->ID, '_guru_island_currency', true ) ) : ''; ?>" />
				</div>

				<div style="display:flex; gap:10px; align-items:center;">
					<button type="submit" class="button button-primary"><?php echo $edit_post ? 'Update Island' : 'Add Island'; ?></button>
					<?php if ( $edit_post ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=guru-engine-islands' ) ); ?>" class="button">Cancel</a>
					<?php endif; ?>
				</div>
			</form>

			<h2 style="margin-top:24px;">Active Islands (<?php echo count( $islands ); ?>)</h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Order</th>
						<th>Island Name</th>
						<th>Details Page URL</th>
						<th>Artwork / Image</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $islands ) ) : ?>
						<tr><td colspan="5">No islands found.</td></tr>
					<?php else : ?>
						<?php foreach ( $islands as $isl ) : ?>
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
							?>
							<tr>
								<td><?php echo (int) $isl->menu_order; ?></td>
								<td><strong><?php echo esc_html( $isl->post_title ); ?></strong></td>
								<td><a href="<?php echo esc_url( get_permalink( $isl->ID ) ); ?>" target="_blank"><?php echo esc_html( get_permalink( $isl->ID ) ); ?></a></td>
								<td><?php echo $img_url ? '<a href="' . esc_url( $img_url ) . '" target="_blank">Custom Image</a>' : 'Illustration (' . esc_html( $art ?: 'peaks' ) . ')'; ?></td>
								<td>
									<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit</a>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline; margin-left:4px;">
										<input type="hidden" name="action" value="guru_delete_island" />
										<input type="hidden" name="island_id" value="<?php echo (int) $isl->ID; ?>" />
										<?php wp_nonce_field( 'guru_delete_island_' . $isl->ID ); ?>
										<button type="submit" class="button button-small button-link-delete" onclick="return confirm('Delete this island?');">Delete</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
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
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-islands' ) );
		exit;
	}

	/**
	 * Handles deleting an island from WP Admin.
	 */
	public static function handle_admin_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		$island_id = isset( $_POST['island_id'] ) ? absint( $_POST['island_id'] ) : 0;
		check_admin_referer( 'guru_delete_island_' . $island_id );

		if ( $island_id > 0 && self::CPT_SLUG === get_post_type( $island_id ) ) {
			wp_delete_post( $island_id, true );
		}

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

		$uid = wp_unique_id( 'guru-islands-' );
		ob_start();
		?>
		<section class="guru-isl-section" id="<?php echo esc_attr( $uid ); ?>">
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
		</section>
		<script>
		(function() {
			var root = document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
			if (!root) return;
			var track = root.querySelector('.guru-isl-track');
			if (!track) return;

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
				<nav class="guru-isl-breadcrumb" aria-label="Breadcrumb">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>">HOME</a>
					<span>/</span>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>">ISLANDS</a>
					<span>/</span>
					<span><?php echo esc_html( strtoupper( $title ) ); ?></span>
				</nav>
				<h1 class="guru-isl-hero-title"><?php echo esc_html( $title ); ?></h1>
				<div class="guru-isl-presented-box">
					<span class="guru-isl-presented-label">PRESENTED BY</span>
					<span class="guru-isl-presented-badge">THE CARIBBEAN GURU</span>
				</div>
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
		return ob_get_clean();
	}
}
