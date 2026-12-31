<?php
/**
 * Guru Engine Magazine: [guru_magazine] / [guru_blog] — "The Guest's List"
 * Dynamic editorial magazine layout + single post detail styling.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Magazine {

	const PROTECTED_CATS = array(
		'stay'        => 'Stay',
		'dine'        => 'Dine',
		'property'    => 'Property',
		'experiences' => 'Experiences',
		'journal'     => 'Journal',
	);

	/**
	 * Registers hooks and shortcodes.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'ensure_magazine_categories' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_clean_magazine_page' ), 21 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'protect_magazine_categories_cap' ), 10, 4 );
		add_filter( 'category_row_actions', array( __CLASS__, 'hide_delete_row_action' ), 10, 2 );
		add_action( 'pre_delete_term', array( __CLASS__, 'prevent_delete_term' ), 10, 2 );
		add_shortcode( 'guru_magazine', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'guru_blog', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_head', array( __CLASS__, 'render_single_post_styles' ), 999 );
		add_action( 'wp_ajax_guru_mag_subscribe', array( __CLASS__, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_nopriv_guru_mag_subscribe', array( __CLASS__, 'ajax_subscribe' ) );
	}

	/**
	 * Ensures Stay, Dine, Property, Experiences, and Journal blog categories always exist.
	 */
	public static function ensure_magazine_categories() {
		foreach ( self::PROTECTED_CATS as $slug => $name ) {
			if ( ! term_exists( $slug, 'category' ) ) {
				wp_insert_term( $name, 'category', array( 'slug' => $slug ) );
			}
		}
	}

	/**
	 * Checks whether a term ID belongs to a protected Magazine category.
	 *
	 * @param int $term_id Term ID.
	 * @return bool
	 */
	private static function is_protected_category( $term_id ) {
		$term = get_term( absint( $term_id ), 'category' );
		return ( $term && ! is_wp_error( $term ) && isset( self::PROTECTED_CATS[ $term->slug ] ) );
	}

	/**
	 * Blocks delete_term capability for protected Magazine categories.
	 *
	 * @param array  $caps    Mapped capabilities.
	 * @param string $cap     Capability being checked.
	 * @param int    $user_id User ID.
	 * @param array  $args    Extra args (term_id at index 0).
	 * @return array
	 */
	public static function protect_magazine_categories_cap( $caps, $cap, $user_id, $args ) {
		if ( 'delete_term' === $cap && ! empty( $args[0] ) && self::is_protected_category( $args[0] ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Removes the Delete action link on protected Magazine categories in WP Admin.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Term $tag     Category term.
	 * @return array
	 */
	public static function hide_delete_row_action( $actions, $tag ) {
		if ( $tag && isset( self::PROTECTED_CATS[ $tag->slug ] ) ) {
			unset( $actions['delete'] );
		}
		return $actions;
	}

	/**
	 * Hard-blocks deletion of protected Magazine categories even via direct calls.
	 *
	 * @param int    $term     Term ID.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function prevent_delete_term( $term, $taxonomy ) {
		if ( 'category' === $taxonomy && self::is_protected_category( $term ) ) {
			wp_die( 'This Magazine category is protected and cannot be deleted.', 'Protected Category', array( 'response' => 403 ) );
		}
	}

	/**
	 * Removes the legacy "The Caribbean Guru Magazine" intro block from /magazine/ page once.
	 */
	public static function maybe_clean_magazine_page() {
		if ( get_option( 'guru_mag_page_cleaned_v1', false ) ) {
			return;
		}
		$mag_page = get_page_by_path( 'magazine' );
		if ( $mag_page && false !== strpos( $mag_page->post_content, 'The Caribbean Guru Magazine' ) && false !== strpos( $mag_page->post_content, '[guru_magazine]' ) ) {
			wp_update_post(
				array(
					'ID'           => $mag_page->ID,
					'post_content' => '[guru_magazine]',
				)
			);
		}
		update_option( 'guru_mag_page_cleaned_v1', '1', false );
	}

	/**
	 * AJAX: Saves newsletter subscriber from "Join The Guest's List".
	 */
	public static function ajax_subscribe() {
		check_ajax_referer( 'guru_mag_sub_nonce', 'nonce' );
		$first = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => 'Please enter a valid email address.' ), 400 );
		}

		$subs = get_option( 'guru_magazine_subscribers', array() );
		if ( ! is_array( $subs ) ) {
			$subs = array();
		}
		$subs[ strtolower( $email ) ] = array(
			'first_name' => $first,
			'last_name'  => $last,
			'email'      => $email,
			'subscribed' => current_time( 'mysql' ),
		);
		update_option( 'guru_magazine_subscribers', $subs, false );

		wp_send_json_success( array( 'message' => 'Thank you for subscribing to The Guest’s List.' ) );
	}

	/**
	 * Estimates reading time for a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private static function get_reading_time( $post ) {
		$words = str_word_count( wp_strip_all_tags( (string) $post->post_content ) );
		$mins  = max( 1, (int) ceil( $words / 200 ) );
		return $mins . ' min read';
	}

	/**
	 * Formats meta line like "SAINT LUCIA · 4 MIN READ" or "BY AUTHOR · 3 MIN READ".
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private static function get_meta_line( $post ) {
		$island = trim( (string) get_post_meta( $post->ID, '_guru_mag_island', true ) );
		if ( '' === $island ) {
			$tags = get_the_tags( $post->ID );
			if ( is_array( $tags ) && ! empty( $tags ) ) {
				$island = $tags[0]->name;
			} else {
				$island = get_the_date( 'M Y', $post->ID );
			}
		}
		return strtoupper( $island . ' · ' . self::get_reading_time( $post ) );
	}

	/**
	 * Returns primary category label for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function get_primary_cat_label( $post_id ) {
		$cats = get_the_category( $post_id );
		if ( ! empty( $cats ) && 'uncategorized' !== $cats[0]->slug ) {
			return strtoupper( $cats[0]->name );
		}
		return 'JOURNAL';
	}

	/**
	 * Queries posts for a category slug, falling back to recent posts if empty.
	 *
	 * @param string $cat_slug Category slug.
	 * @param int    $count    Number of posts.
	 * @param array  $exclude  Excluded post IDs.
	 * @return array<int, WP_Post>
	 */
	private static function get_section_posts( $cat_slug, $count, $exclude = array() ) {
		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $count,
			'ignore_sticky_posts' => true,
		);
		if ( '' !== $cat_slug ) {
			$args['category_name'] = $cat_slug;
		}
		if ( ! empty( $exclude ) ) {
			$args['post__not_in'] = array_map( 'absint', $exclude );
		}
		$posts = get_posts( $args );

		if ( count( $posts ) < $count && '' !== $cat_slug ) {
			$have_ids = array_merge( $exclude, wp_list_pluck( $posts, 'ID' ) );
			$fallback = get_posts(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'posts_per_page'      => $count - count( $posts ),
					'post__not_in'        => array_map( 'absint', $have_ids ),
					'ignore_sticky_posts' => true,
				)
			);
			$posts    = array_merge( $posts, $fallback );
			if ( empty( $posts ) ) {
				$posts = get_posts(
					array(
						'post_type'           => 'post',
						'post_status'         => 'publish',
						'posts_per_page'      => $count,
						'ignore_sticky_posts' => true,
					)
				);
			}
		}

		return $posts;
	}

	/**
	 * Renders the full dynamic "The Guest's List" Magazine layout.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'category'       => '',
				'posts_per_page' => 9,
			),
			$atts,
			'guru_magazine'
		);

		$active_cat = isset( $_GET['mag_cat'] ) ? sanitize_key( wp_unslash( $_GET['mag_cat'] ) ) : sanitize_key( $atts['category'] );
		$base_url   = get_permalink() ? get_permalink() : home_url( '/magazine/' );

		$nav_cats = array(
			'stay'        => 'STAY',
			'dine'        => 'DINE',
			'property'    => 'PROPERTY',
			'experiences' => 'EXPERIENCES',
			'journal'     => 'JOURNAL',
		);

		// If a specific category tab is selected, show a clean filtered 3-column view.
		if ( '' !== $active_cat ) {
			$filtered = get_posts(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'category_name'       => $active_cat,
					'posts_per_page'      => 12,
					'ignore_sticky_posts' => true,
				)
			);
			ob_start();
			self::render_styles();
			self::render_header( $nav_cats, $active_cat, $base_url );
			?>
			<div class="guru-gl-wrap">
				<div class="guru-gl-sec-head">
					<h2 class="guru-gl-sec-title"><?php echo esc_html( ucfirst( $active_cat ) ); ?></h2>
					<a href="<?php echo esc_url( remove_query_arg( 'mag_cat', $base_url ) ); ?>" class="guru-gl-sec-link">&larr; ALL STORIES</a>
				</div>
				<?php if ( ! empty( $filtered ) ) : ?>
					<div class="guru-gl-grid-3">
						<?php foreach ( $filtered as $p ) : ?>
							<?php self::render_story_card( $p ); ?>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p style="color:#64748b; text-align:center; padding:40px 0;">No articles in this category yet.</p>
				<?php endif; ?>
			</div>
			<?php
			self::render_newsletter_section();
			return ob_get_clean();
		}

		// Full "The Guest's List" frontpage layout.
		// Top Cover Story = latest post from Stay; Dark Blue Spotlight = latest post from Dine.
		$cover_posts = self::get_section_posts( 'stay', 1 );
		$cover_post  = ! empty( $cover_posts ) ? $cover_posts[0] : null;
		$spot_posts  = self::get_section_posts( 'dine', 1, $cover_post ? array( $cover_post->ID ) : array() );
		$spot_post   = ! empty( $spot_posts ) ? $spot_posts[0] : $cover_post;

		$exclude_top = array_values( array_filter( array( $cover_post ? $cover_post->ID : 0, $spot_post ? $spot_post->ID : 0 ) ) );
		$sub_posts   = self::get_section_posts( 'stay,dine', 3, $exclude_top );

		$stay_posts  = self::get_section_posts( 'stay', 3, $cover_post ? array( $cover_post->ID ) : array() );
		$dine_posts  = self::get_section_posts( 'dine', 4, $spot_post ? array( $spot_post->ID ) : array() );
		$prop_posts  = self::get_section_posts( 'property', 2 );

		// If Property blog category has no posts yet, pull Real Estate listings dynamically.
		$prop_is_listings = false;
		$prop_cat_posts   = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'category_name' => 'property', 'posts_per_page' => 2 ) );
		if ( empty( $prop_cat_posts ) ) {
			$re_listings = get_posts(
				array(
					'post_type'      => 'job_listing',
					'post_status'    => 'publish',
					'posts_per_page' => 2,
					'meta_query'     => array(
						array(
							'key'   => '_case27_listing_type',
							'value' => 'real-estate',
						),
					),
				)
			);
			if ( ! empty( $re_listings ) ) {
				$prop_posts       = $re_listings;
				$prop_is_listings = true;
			}
		}

		$islands = get_posts(
			array(
				'post_type'      => 'guru_island',
				'post_status'    => 'publish',
				'posts_per_page' => 6,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);

		ob_start();
		self::render_styles();
		self::render_header( $nav_cats, $active_cat, $base_url );
		?>
		<div class="guru-gl-wrap">
			<?php if ( $cover_post ) : ?>
				<?php $cover_img = get_the_post_thumbnail_url( $cover_post->ID, 'full' ); ?>
				<div class="guru-gl-cover">
					<a href="<?php echo esc_url( get_permalink( $cover_post->ID ) ); ?>" class="guru-gl-cover-img-wrap">
						<?php if ( $cover_img ) : ?>
							<img src="<?php echo esc_url( $cover_img ); ?>" alt="<?php echo esc_attr( $cover_post->post_title ); ?>" />
						<?php endif; ?>
					</a>
					<div class="guru-gl-cover-body">
						<div class="guru-gl-eyebrow">COVER STORY &middot; <?php echo esc_html( self::get_primary_cat_label( $cover_post->ID ) ); ?></div>
						<h2 class="guru-gl-cover-title">
							<a href="<?php echo esc_url( get_permalink( $cover_post->ID ) ); ?>"><?php echo esc_html( $cover_post->post_title ); ?></a>
						</h2>
						<div class="guru-gl-meta"><?php echo esc_html( self::get_meta_line( $cover_post ) ); ?></div>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $sub_posts ) ) : ?>
				<div class="guru-gl-grid-3 guru-gl-divider-bottom">
					<?php foreach ( $sub_posts as $p ) : ?>
						<?php self::render_story_card( $p ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $stay_posts ) ) : ?>
				<section class="guru-gl-section">
					<div class="guru-gl-sec-head">
						<div>
							<div class="guru-gl-eyebrow">HOTELS &amp; ACCOMMODATION</div>
							<h2 class="guru-gl-sec-title">Stay</h2>
						</div>
						<a href="<?php echo esc_url( add_query_arg( 'mag_cat', 'stay', $base_url ) ); ?>" class="guru-gl-sec-link">ALL STAY &rarr;</a>
					</div>
					<div class="guru-gl-grid-3">
						<?php foreach ( $stay_posts as $p ) : ?>
							<?php self::render_story_card( $p, false ); ?>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>
		</div>

		<?php if ( $spot_post ) : ?>
			<?php $spot_img = get_the_post_thumbnail_url( $spot_post->ID, 'large' ); ?>
			<section class="guru-gl-spotlight">
				<div class="guru-gl-wrap guru-gl-spot-grid">
					<a href="<?php echo esc_url( get_permalink( $spot_post->ID ) ); ?>" class="guru-gl-spot-img">
						<?php if ( $spot_img ) : ?>
							<img src="<?php echo esc_url( $spot_img ); ?>" alt="<?php echo esc_attr( $spot_post->post_title ); ?>" />
						<?php endif; ?>
					</a>
					<div>
						<div class="guru-gl-eyebrow" style="color:rgba(255,255,255,0.75);">THE TABLE &middot; <?php echo esc_html( self::get_primary_cat_label( $spot_post->ID ) ); ?></div>
						<h2 class="guru-gl-spot-title"><?php echo esc_html( $spot_post->post_title ); ?></h2>
						<div class="guru-gl-meta" style="color:rgba(255,255,255,0.72); margin-bottom:20px;"><?php echo esc_html( self::get_meta_line( $spot_post ) ); ?></div>
						<a href="<?php echo esc_url( get_permalink( $spot_post->ID ) ); ?>" class="guru-gl-spot-btn">READ THE STORY</a>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<div class="guru-gl-wrap">
			<?php if ( ! empty( $dine_posts ) ) : ?>
				<section class="guru-gl-section guru-gl-divider-bottom">
					<div class="guru-gl-sec-head">
						<div>
							<div class="guru-gl-eyebrow">FOOD &amp; DRINK</div>
							<h2 class="guru-gl-sec-title">Dine</h2>
						</div>
						<a href="<?php echo esc_url( add_query_arg( 'mag_cat', 'dine', $base_url ) ); ?>" class="guru-gl-sec-link">ALL DINE &rarr;</a>
					</div>
					<div class="guru-gl-grid-4">
						<?php foreach ( $dine_posts as $p ) : ?>
							<?php self::render_story_card( $p, false ); ?>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $prop_posts ) ) : ?>
				<section class="guru-gl-section guru-gl-divider-bottom">
					<div class="guru-gl-sec-head">
						<div>
							<div class="guru-gl-eyebrow">REAL ESTATE</div>
							<h2 class="guru-gl-sec-title">Property</h2>
						</div>
						<a href="<?php echo esc_url( $prop_is_listings ? home_url( '/explore/?type=real-estate' ) : add_query_arg( 'mag_cat', 'property', $base_url ) ); ?>" class="guru-gl-sec-link">ALL PROPERTY &rarr;</a>
					</div>
					<div class="guru-gl-grid-2">
						<?php foreach ( $prop_posts as $p ) : ?>
							<?php
							$p_img   = get_the_post_thumbnail_url( $p->ID, 'large' );
							if ( ! $p_img && $prop_is_listings ) {
								$raw_cov = get_post_meta( $p->ID, '_job_cover', true );
								$p_img   = is_array( $raw_cov ) ? (string) reset( $raw_cov ) : (string) $raw_cov;
							}
							$p_price = trim( (string) get_post_meta( $p->ID, '_guru_mag_price', true ) );
							if ( '' === $p_price && $prop_is_listings ) {
								$raw_p   = get_post_meta( $p->ID, '_price', true );
								$p_price = is_numeric( $raw_p ) && $raw_p > 0 ? 'US$' . number_format( (float) $raw_p ) : '';
							}
							?>
							<article class="guru-gl-card">
								<a href="<?php echo esc_url( get_permalink( $p->ID ) ); ?>" class="guru-gl-card-img guru-gl-prop-img">
									<?php if ( $p_img ) : ?>
										<img src="<?php echo esc_url( $p_img ); ?>" alt="<?php echo esc_attr( $p->post_title ); ?>" />
									<?php endif; ?>
								</a>
								<h3 class="guru-gl-card-title">
									<a href="<?php echo esc_url( get_permalink( $p->ID ) ); ?>"><?php echo esc_html( $p->post_title ); ?></a>
								</h3>
								<div class="guru-gl-meta"><?php echo esc_html( self::get_meta_line( $p ) ); ?></div>
								<?php if ( '' !== $p_price ) : ?>
									<div class="guru-gl-price"><?php echo esc_html( $p_price ); ?></div>
								<?php endif; ?>
							</article>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<section class="guru-gl-section">
				<div style="text-align:center; margin-bottom:24px;">
					<div class="guru-gl-eyebrow">BEGIN ANYWHERE</div>
					<h2 class="guru-gl-sec-title">Explore by island</h2>
				</div>
				<?php echo do_shortcode( '[guru_explore_islands]' ); ?>
			</section>
		</div>

		<?php
		self::render_newsletter_section();
		return ob_get_clean();
	}

	/**
	 * Renders the centered "The Guest's List" header & category bar.
	 */
	private static function render_header( $nav_cats, $active_cat, $base_url ) {
		?>
		<header class="guru-gl-header">
			<h1 class="guru-gl-masthead"><a href="<?php echo esc_url( remove_query_arg( 'mag_cat', $base_url ) ); ?>" style="color:inherit;text-decoration:none;">The Guest’s List</a></h1>
			<div class="guru-gl-subtitle" style="margin-bottom:0;">CARIBBEAN LIVING, TRAVEL &amp; CULTURE</div>
		</header>
		<?php
	}

	/**
	 * Renders a single story card.
	 */
	private static function render_story_card( $post, $show_cat = true ) {
		$img = get_the_post_thumbnail_url( $post->ID, 'medium_large' );
		?>
		<article class="guru-gl-card">
			<a href="<?php echo esc_url( get_permalink( $post->ID ) ); ?>" class="guru-gl-card-img">
				<?php if ( $img ) : ?>
					<img src="<?php echo esc_url( $img ); ?>" alt="<?php echo esc_attr( $post->post_title ); ?>" loading="lazy" />
				<?php endif; ?>
			</a>
			<?php if ( $show_cat ) : ?>
				<div class="guru-gl-eyebrow" style="margin-top:10px;"><?php echo esc_html( self::get_primary_cat_label( $post->ID ) ); ?></div>
			<?php endif; ?>
			<h3 class="guru-gl-card-title">
				<a href="<?php echo esc_url( get_permalink( $post->ID ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a>
			</h3>
			<div class="guru-gl-meta"><?php echo esc_html( self::get_meta_line( $post ) ); ?></div>
		</article>
		<?php
	}

	/**
	 * Renders the dark navy "Join The Guest's List" newsletter banner.
	 */
	private static function render_newsletter_section() {
		?>
		<section class="guru-gl-newsletter">
			<div class="guru-gl-wrap" style="text-align:center;">
				<div class="guru-gl-eyebrow" style="color:rgba(255,255,255,0.72);">THE NEWSLETTER</div>
				<h2 class="guru-gl-nl-title">Join The Guest’s List</h2>
				<form id="guru-gl-nl-form" class="guru-gl-nl-form">
					<input type="text" name="first_name" placeholder="First name" />
					<input type="text" name="last_name" placeholder="Last name" />
					<input type="email" name="email" required placeholder="Email address" />
					<button type="submit" class="guru-gl-nl-btn">SUBSCRIBE</button>
				</form>
				<div id="guru-gl-nl-msg" style="margin-top:12px; font-size:13px; color:#ffffff;"></div>
			</div>
		</section>
		<script>
		(function(){
			var f = document.getElementById('guru-gl-nl-form');
			var m = document.getElementById('guru-gl-nl-msg');
			if(!f) return;
			f.addEventListener('submit', function(e){
				e.preventDefault();
				var fd = new FormData(f);
				fd.append('action', 'guru_mag_subscribe');
				fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'guru_mag_sub_nonce' ) ); ?>);
				fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(res){
						if(m) m.textContent = (res && res.data && res.data.message) ? res.data.message : 'Subscribed!';
						if(res && res.success) f.reset();
					});
			});
		})();
		</script>
		<?php
	}

	/**
	 * Prints scoped CSS once per request.
	 */
	private static function render_styles() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<style id="guru-magazine-css">
			.guru-gl-wrap { max-width: 1120px; margin: 0 auto; padding: 0 20px; }
			.guru-gl-header { text-align: center; padding: 38px 20px 24px; border-bottom: 1px solid #e2e8f0; margin-bottom: 34px; }
			.guru-gl-masthead { margin: 0 0 8px; font-family: 'Optima', 'Candara', 'Segoe UI', sans-serif; font-size: 90px; font-weight: 400; color: #242429; line-height: 105px; letter-spacing: -1px; }
			.guru-gl-subtitle { font-size: 10px; font-weight: 600; letter-spacing: 0.16em; text-transform: uppercase; color: #64748b; margin-bottom: 22px; }
			.guru-gl-nav { display: flex; justify-content: center; gap: 22px; flex-wrap: wrap; }
			.guru-gl-nav-link { font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #64748b; text-decoration: none; padding-bottom: 4px; border-bottom: 2px solid transparent; }
			.guru-gl-nav-link.is-active, .guru-gl-nav-link:hover { color: #13266E; border-bottom-color: #13266E; }
			.guru-gl-eyebrow { font-size: 10px; font-weight: 600; letter-spacing: 0.14em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
			.guru-gl-meta { font-size: 10px; letter-spacing: 0.12em; text-transform: uppercase; color: #64748b; }
			.guru-gl-cover { display: grid; grid-template-columns: 1.35fr 1fr; gap: 34px; align-items: center; margin-bottom: 34px; }
			.guru-gl-cover-img-wrap { display: block; width: 100%; aspect-ratio: 16 / 10; background: #e2e8f0; overflow: hidden; }
			.guru-gl-cover-img-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-gl-cover-title { margin: 0 0 12px; font-size: 32px; font-weight: 400; line-height: 1.22; }
			.guru-gl-cover-title a { color: #0f172a; text-decoration: none; }
			.guru-gl-cover-title a:hover { color: #13266E; }
			.guru-gl-divider-bottom { border-bottom: 1px solid #e2e8f0; padding-bottom: 38px; margin-bottom: 38px; }
			.guru-gl-section { padding: 10px 0 38px; }
			.guru-gl-sec-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 20px; }
			.guru-gl-sec-title { margin: 0; font-size: 26px; font-weight: 400; color: #0f172a; }
			.guru-gl-sec-link { font-size: 10px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: #13266E; text-decoration: none; border-bottom: 1px solid #13266E; padding-bottom: 2px; }
			.guru-gl-grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 24px; }
			.guru-gl-grid-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 20px; }
			.guru-gl-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; }
			.guru-gl-card-img { display: block; width: 100%; aspect-ratio: 4 / 3; background: #e2e8f0; overflow: hidden; margin-bottom: 10px; }
			.guru-gl-prop-img { aspect-ratio: 16 / 10; }
			.guru-gl-card-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-gl-card-title { margin: 4px 0 6px; font-size: 17px; font-weight: 500; line-height: 1.35; }
			.guru-gl-card-title a { color: #0f172a; text-decoration: none; }
			.guru-gl-card-title a:hover { color: #13266E; }
			.guru-gl-price { margin-top: 6px; font-size: 13px; font-weight: 600; color: #13266E; }
			.guru-gl-spotlight { background: #13266E; color: #ffffff; padding: 54px 0; margin: 16px 0 42px; }
			.guru-gl-spot-grid { display: grid; grid-template-columns: 1.15fr 1fr; gap: 38px; align-items: center; }
			.guru-gl-spot-img { display: block; width: 100%; aspect-ratio: 16 / 10; background: #1e3a8a; overflow: hidden; }
			.guru-gl-spot-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-gl-spot-title { margin: 0 0 12px; font-size: 30px; font-weight: 400; color: #ffffff; line-height: 1.25; }
			.guru-gl-spot-btn { display: inline-block; border: 1px solid #ffffff; color: #ffffff !important; padding: 10px 22px; font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; text-decoration: none !important; }
			.guru-gl-spot-btn:hover { background: #ffffff; color: #13266E !important; }
			.guru-gl-islands-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; }
			.guru-gl-island-card { position: relative; display: block; aspect-ratio: 3 / 4; background: #13266E; overflow: hidden; text-decoration: none; }
			.guru-gl-island-card img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-gl-island-overlay { position: absolute; inset: 0; background: linear-gradient(to top, rgba(19,38,110,0.82) 0%, rgba(19,38,110,0.1) 55%); }
			.guru-gl-island-name { position: absolute; left: 10px; right: 10px; bottom: 10px; color: #ffffff; font-size: 13px; font-weight: 500; text-align: left; }
			.guru-gl-newsletter { background: #13266E; color: #ffffff; padding: 52px 0; margin-top: 24px; }
			.guru-gl-nl-title { margin: 0 0 24px; font-size: 28px; font-weight: 400; color: #ffffff; }
			.guru-gl-nl-form { display: flex; justify-content: center; gap: 14px; flex-wrap: wrap; max-width: 780px; margin: 0 auto; }
			.guru-gl-nl-form input { flex: 1; min-width: 170px; background: transparent; border: none; border-bottom: 1px solid rgba(255,255,255,0.45); padding: 10px 4px; color: #ffffff; font-size: 13px; outline: none; }
			.guru-gl-nl-form input::placeholder { color: rgba(255,255,255,0.65); }
			.guru-gl-nl-btn { border: 1px solid #ffffff; background: transparent; color: #ffffff; padding: 10px 26px; font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; cursor: pointer; }
			.guru-gl-nl-btn:hover { background: #ffffff; color: #13266E; }
			@media (max-width: 960px) {
				.guru-gl-cover, .guru-gl-spot-grid, .guru-gl-grid-3 { grid-template-columns: 1fr; }
				.guru-gl-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
				.guru-gl-islands-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
			}
			@media (max-width: 600px) {
				.guru-gl-masthead { font-size: 44px; line-height: 1.15; }
				.guru-gl-grid-4, .guru-gl-grid-2, .guru-gl-islands-grid { grid-template-columns: 1fr; }
			}
		</style>
		<?php
	}

	/**
	 * Styles the single blog post detail page so the entire section is centered
	 * while the featured image and all text (title, meta, body, tags) are cleanly left-aligned.
	 */
	public static function render_single_post_styles() {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		?>
		<style id="guru-magazine-single-css">
			.single-post .blogpost-section .blog-title,
			.single-post .blogpost-section .blog-title h1,
			.single-post .blogpost-section .post-cover-buttons,
			.single-post .blogpost-section .section-body,
			.single-post .blogpost-section .c27-content-wrapper,
			.single-post .blogpost-section .c27-content-wrapper p,
			.single-post .blogpost-section .c27-content-wrapper h1,
			.single-post .blogpost-section .c27-content-wrapper h2,
			.single-post .blogpost-section .c27-content-wrapper h3,
			.single-post .blogpost-section .c27-content-wrapper h4,
			.single-post .blogpost-section .c27-content-wrapper ul,
			.single-post .blogpost-section .c27-content-wrapper ol,
			.single-post .blogpost-section .tags-list {
				text-align: left !important;
			}
			.single-post .blogpost-section .col-md-offset-2 {
				margin-left: auto !important;
				margin-right: auto !important;
				width: 100% !important;
				max-width: 900px;
				float: none !important;
			}
			.single-post .blogpost-section .post-cover-buttons ul {
				justify-content: flex-start !important;
				display: flex;
				flex-wrap: wrap;
				gap: 14px;
			}
			.single-post .blogpost-section .blog-featured-image {
				margin-bottom: 28px;
			}
			.single-post .blogpost-section .blog-featured-image .col-md-12 {
				width: 100% !important;
				max-width: 900px;
				margin-left: auto !important;
				margin-right: auto !important;
				float: none !important;
			}
			.single-post .blogpost-section .blog-featured-image img {
				width: 100%;
				height: auto;
				max-height: 520px;
				object-fit: cover;
				display: block;
				margin: 0 auto;
				border-radius: 0 !important;
			}
		</style>
		<?php
	}
}
