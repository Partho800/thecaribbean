<?php
/**
 * Guru Engine Magazine: [guru_magazine] / [guru_blog] 3-column editorial blog grid shortcode.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Magazine {

	/**
	 * Registers hooks and shortcodes.
	 */
	public static function init() {
		add_shortcode( 'guru_magazine', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'guru_blog', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_head', array( __CLASS__, 'render_single_post_styles' ), 999 );
	}

	/**
	 * Renders the editorial 3-column blog/magazine grid.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'posts_per_page' => 9,
				'category'       => '',
				'columns'        => 3,
			),
			$atts,
			'guru_magazine'
		);

		$per_page = intval( $atts['posts_per_page'] );
		if ( 0 === $per_page ) {
			$per_page = 9;
		}
		$columns = max( 1, min( 4, absint( $atts['columns'] ) ) );
		$paged   = max( 1, get_query_var( 'paged' ) ? absint( get_query_var( 'paged' ) ) : ( get_query_var( 'page' ) ? absint( get_query_var( 'page' ) ) : 1 ) );

		$query_args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'paged'               => $paged,
			'ignore_sticky_posts' => true,
		);

		if ( '' !== trim( (string) $atts['category'] ) ) {
			$query_args['category_name'] = sanitize_text_field( $atts['category'] );
		}

		$q = new WP_Query( $query_args );

		ob_start();
		self::render_styles( $columns );
		?>
		<div class="guru-mag-wrap">
			<?php if ( $q->have_posts() ) : ?>
				<div class="guru-mag-grid guru-mag-cols-<?php echo (int) $columns; ?>">
					<?php
					while ( $q->have_posts() ) :
						$q->the_post();
						$post_id   = get_the_ID();
						$permalink = get_permalink( $post_id );
						$thumb_url = get_the_post_thumbnail_url( $post_id, 'large' );
						$date_str  = strtoupper( get_the_date( 'M / Y', $post_id ) );
						$author    = strtoupper( (string) get_the_author() );

						$raw_excerpt = has_excerpt( $post_id ) ? get_the_excerpt( $post_id ) : wp_strip_all_tags( get_the_content( null, false, $post_id ) );
						$excerpt     = wp_trim_words( $raw_excerpt, 18, '' );
						?>
						<article class="guru-mag-card">
							<a href="<?php echo esc_url( $permalink ); ?>" class="guru-mag-thumb-link" aria-label="<?php echo esc_attr( get_the_title() ); ?>">
								<?php if ( $thumb_url ) : ?>
									<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( get_the_title() ); ?>" class="guru-mag-thumb" loading="lazy" />
								<?php else : ?>
									<div class="guru-mag-thumb guru-mag-thumb-empty"></div>
								<?php endif; ?>
							</a>

							<div class="guru-mag-body">
								<div class="guru-mag-date"><?php echo esc_html( $date_str ); ?></div>

								<h3 class="guru-mag-title">
									<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( strtoupper( get_the_title() ) ); ?></a>
								</h3>

								<div class="guru-mag-author">
									<span class="guru-mag-by">BY</span><span class="guru-mag-author-name"><?php echo esc_html( $author ); ?></span>
								</div>

								<?php if ( '' !== $excerpt ) : ?>
									<p class="guru-mag-excerpt">
										<?php echo esc_html( $excerpt ); ?>...
										<a href="<?php echo esc_url( $permalink ); ?>" class="guru-mag-inline-more">[+] More</a>
									</p>
								<?php endif; ?>

								<div class="guru-mag-cta-wrap">
									<a href="<?php echo esc_url( $permalink ); ?>" class="guru-mag-read-more">READ MORE</a>
								</div>
							</div>
						</article>
					<?php endwhile; ?>
				</div>

				<?php if ( $q->max_num_pages > 1 ) : ?>
					<div class="guru-mag-pagination">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'total'     => $q->max_num_pages,
									'current'   => $paged,
									'prev_text' => '&lsaquo; Prev',
									'next_text' => 'Next &rsaquo;',
								)
							)
						);
						?>
					</div>
				<?php endif; ?>
			<?php else : ?>
				<div class="guru-mag-empty">No articles published yet.</div>
			<?php endif; ?>
		</div>
		<?php
		wp_reset_postdata();
		return ob_get_clean();
	}

	/**
	 * Prints scoped CSS once per request.
	 *
	 * @param int $columns Grid columns.
	 */
	private static function render_styles( $columns ) {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<style id="guru-magazine-css">
			.guru-mag-wrap {
				width: 100%;
				max-width: 1200px;
				margin: 0 auto;
				padding: 20px 0;
			}
			.guru-mag-grid {
				display: grid;
				grid-template-columns: repeat(3, minmax(0, 1fr));
				gap: 28px;
				align-items: stretch;
			}
			.guru-mag-grid.guru-mag-cols-2 {
				grid-template-columns: repeat(2, minmax(0, 1fr));
			}
			.guru-mag-grid.guru-mag-cols-4 {
				grid-template-columns: repeat(4, minmax(0, 1fr));
			}
			.guru-mag-card {
				background: #ffffff;
				display: flex;
				flex-direction: column;
				border-radius: 0;
			}
			.guru-mag-thumb-link {
				display: block;
				overflow: hidden;
				background: #f1f5f9;
			}
			.guru-mag-thumb {
				width: 100%;
				height: 230px;
				object-fit: cover;
				display: block;
				transition: transform 0.35s ease;
			}
			.guru-mag-card:hover .guru-mag-thumb {
				transform: scale(1.03);
			}
			.guru-mag-thumb-empty {
				background: linear-gradient(135deg, #13266E 0%, #1e3a8a 100%);
			}
			.guru-mag-body {
				padding: 24px 22px 28px;
				text-align: center;
				display: flex;
				flex-direction: column;
				flex: 1;
			}
			.guru-mag-date {
				font-size: 11px;
				font-weight: 500;
				letter-spacing: 0.14em;
				color: #777777;
				text-transform: uppercase;
				margin-bottom: 10px;
			}
			.guru-mag-title {
				font-size: 16px;
				font-weight: 700;
				letter-spacing: 0.08em;
				line-height: 1.4;
				text-transform: uppercase;
				margin: 0 0 12px;
			}
			.guru-mag-title a {
				color: #222222;
				text-decoration: none;
			}
			.guru-mag-title a:hover {
				color: #13266E;
			}
			.guru-mag-author {
				font-size: 11px;
				letter-spacing: 0.14em;
				text-transform: uppercase;
				margin-bottom: 16px;
			}
			.guru-mag-by {
				color: #777777;
				margin-right: 4px;
			}
			.guru-mag-author-name {
				color: #2e9e6b;
				font-weight: 500;
			}
			.guru-mag-excerpt {
				font-size: 13px;
				line-height: 1.65;
				color: #555555;
				margin: 0 0 22px;
				flex: 1;
			}
			.guru-mag-inline-more {
				color: #222222;
				font-weight: 700;
				text-decoration: underline;
				margin-left: 3px;
				white-space: nowrap;
			}
			.guru-mag-inline-more:hover {
				color: #13266E;
			}
			.guru-mag-cta-wrap {
				margin-top: auto;
			}
			.guru-mag-read-more {
				display: inline-block;
				border: 1.5px solid #222222;
				background: transparent;
				color: #222222;
				font-size: 11px;
				font-weight: 700;
				letter-spacing: 0.14em;
				text-transform: uppercase;
				padding: 10px 26px;
				text-decoration: none;
				border-radius: 0;
				transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease;
			}
			.guru-mag-read-more:hover {
				background: #13266E;
				border-color: #13266E;
				color: #ffffff;
			}
			.guru-mag-pagination {
				margin-top: 32px;
				text-align: center;
				display: flex;
				justify-content: center;
				gap: 8px;
				flex-wrap: wrap;
			}
			.guru-mag-pagination .page-numbers {
				display: inline-block;
				padding: 8px 14px;
				border: 1px solid #d1d5db;
				color: #222222;
				font-size: 12px;
				font-weight: 600;
				text-decoration: none;
			}
			.guru-mag-pagination .page-numbers.current,
			.guru-mag-pagination .page-numbers:hover {
				background: #13266E;
				border-color: #13266E;
				color: #ffffff;
			}
			.guru-mag-empty {
				text-align: center;
				padding: 40px 20px;
				color: #64748b;
			}
			@media (max-width: 991px) {
				.guru-mag-grid,
				.guru-mag-grid.guru-mag-cols-4 {
					grid-template-columns: repeat(2, minmax(0, 1fr));
				}
			}
			@media (max-width: 640px) {
				.guru-mag-grid,
				.guru-mag-grid.guru-mag-cols-2,
				.guru-mag-grid.guru-mag-cols-4 {
					grid-template-columns: 1fr;
				}
			}
		</style>
		<?php
	}

	/**
	 * Styles the single blog post detail page so the featured image and all text
	 * (title, meta, body, tags) are cleanly left-aligned.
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
