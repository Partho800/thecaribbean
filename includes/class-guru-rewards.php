<?php
/**
 * Note 11: Guru Points Rewards Portal — Curated Rewards Store, Redemption & Admin Fulfillment.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Rewards {

	const DB_VERSION = '1.0.0';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_create_table' ) );
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'maybe_seed_default_keys' ), 15 );
		add_action( 'init', array( __CLASS__, 'maybe_seed_default_rewards' ), 16 );
		add_action( 'init', array( __CLASS__, 'ensure_rewards_page' ), 20 );
		add_shortcode( 'guru_rewards_portal', array( __CLASS__, 'render_portal_shortcode' ) );

		add_action( 'admin_post_guru_redeem_reward', array( __CLASS__, 'handle_redeem_reward' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_media' ) );
		add_action( 'admin_post_guru_save_key_card', array( __CLASS__, 'handle_admin_save_key_card' ) );
		add_action( 'admin_post_guru_update_key_card', array( __CLASS__, 'handle_admin_update_key_card' ) );
		add_action( 'admin_post_guru_delete_key_card', array( __CLASS__, 'handle_admin_delete_key_card' ) );
		add_action( 'admin_post_guru_save_reward_item', array( __CLASS__, 'handle_admin_save_reward' ) );
		add_action( 'admin_post_guru_update_reward_item', array( __CLASS__, 'handle_admin_update_reward' ) );
		add_action( 'admin_post_guru_delete_reward_item', array( __CLASS__, 'handle_admin_delete_reward' ) );
		add_action( 'admin_post_guru_fulfill_reward', array( __CLASS__, 'handle_admin_fulfill' ) );
	}

	/**
	 * Returns reward redemptions table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'guru_reward_redemptions';
	}

	/**
	 * Creates reward redemptions table if needed.
	 */
	public static function maybe_create_table() {
		if ( get_option( 'guru_rewards_db_version' ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			reference_code varchar(24) NOT NULL,
			user_id bigint(20) UNSIGNED NOT NULL,
			reward_id bigint(20) UNSIGNED NOT NULL,
			reward_title varchar(255) NOT NULL,
			points_spent int(11) NOT NULL DEFAULT 0,
			status varchar(24) NOT NULL DEFAULT 'pending',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY reward_id (reward_id)
		) {$charset};";
		dbDelta( $sql );
		update_option( 'guru_rewards_db_version', self::DB_VERSION );
	}

	/**
	 * Registers internal CPT for curated rewards.
	 */
	public static function register_post_type() {
		register_post_type(
			'guru_reward',
			array(
				'label'        => 'Guru Rewards',
				'public'       => false,
				'show_ui'      => false,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * Ensures /rewards/ page exists.
	 */
	public static function ensure_rewards_page() {
		$pid = (int) get_option( 'guru_rewards_page_id', 0 );
		if ( $pid > 0 && 'page' === get_post_type( $pid ) && 'publish' === get_post_status( $pid ) ) {
			return;
		}
		$existing = get_page_by_path( 'rewards' );
		if ( $existing ) {
			update_option( 'guru_rewards_page_id', (int) $existing->ID );
			return;
		}
		$new_id = wp_insert_post(
			array(
				'post_title'   => 'Guru Points Rewards Store',
				'post_name'    => 'rewards',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => '[guru_rewards_portal]',
			)
		);
		if ( $new_id && ! is_wp_error( $new_id ) ) {
			update_option( 'guru_rewards_page_id', (int) $new_id );
		}
	}

	/**
	 * Returns URL of the Rewards Portal page.
	 *
	 * @return string
	 */
	public static function get_portal_url() {
		$pid = (int) get_option( 'guru_rewards_page_id', 0 );
		if ( $pid > 0 ) {
			$url = get_permalink( $pid );
			if ( $url ) {
				return $url;
			}
		}
		return home_url( '/rewards/' );
	}

	/**
	 * Renders the [guru_rewards_portal] storefront for Seeker + members.
	 *
	 * @return string
	 */
	public static function render_portal_shortcode() {
		$is_logged_in = is_user_logged_in();
		$user_id      = get_current_user_id();
		$status       = $is_logged_in ? Guru_Engine_DB::get_member_status( $user_id ) : array( 'valid' => false );
		$points       = $is_logged_in ? (int) get_user_meta( $user_id, '_guru_points_balance', true ) : 0;

		$rewards = get_posts(
			array(
				'post_type'      => 'guru_reward',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$msg = isset( $_GET['reward_msg'] ) ? sanitize_key( wp_unslash( $_GET['reward_msg'] ) ) : '';
		ob_start();
		?>
		<div class="guru-rewards-portal" style="max-width:1100px; margin:30px auto; padding:0 16px;">
			<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; border-bottom:1px solid #e2e8f0; padding-bottom:16px; margin-bottom:24px;">
				<div>
					<h2 style="margin:0; color:#13266E;">Guru Points Rewards Store</h2>
					<p style="margin:4px 0 0; color:#64748b;">Curated rewards exclusively redeemable with Guru Points by Seeker + members.</p>
				</div>
				<?php if ( $is_logged_in && $status['valid'] ) : ?>
					<div style="background:#13266E; color:#ffffff; padding:10px 18px; font-weight:600;">
						Your Balance: <?php echo number_format( $points ); ?> Guru Points
					</div>
				<?php else : ?>
					<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" class="button" style="background:#13266E; color:#ffffff; padding:10px 18px; text-decoration:none; font-weight:600;">
						Join Seeker + (US$199/yr)
					</a>
				<?php endif; ?>
			</div>

			<?php if ( 'redeemed' === $msg ) : ?>
				<div style="background:#ecfdf5; border:1px solid #10b981; color:#065f46; padding:12px 16px; margin-bottom:18px;">
					Reward redeemed successfully! Your Guru Points balance has been updated.
				</div>
			<?php elseif ( 'insufficient_points' === $msg ) : ?>
				<div style="background:#fef2f2; border:1px solid #ef4444; color:#991b1b; padding:12px 16px; margin-bottom:18px;">
					You do not have enough Guru Points for this reward yet.
				</div>
			<?php elseif ( 'out_of_stock' === $msg ) : ?>
				<div style="background:#fef2f2; border:1px solid #ef4444; color:#991b1b; padding:12px 16px; margin-bottom:18px;">
					This reward is currently out of stock.
				</div>
			<?php elseif ( 'limit_reached' === $msg ) : ?>
				<div style="background:#fef2f2; border:1px solid #ef4444; color:#991b1b; padding:12px 16px; margin-bottom:18px;">
					You have already reached the redemption limit for this reward.
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $rewards ) ) : ?>
				<div class="guru-rewards-grid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:20px; align-items:start;">
					<?php foreach ( $rewards as $r ) : ?>
						<?php
						$pts_req      = (int) get_post_meta( $r->ID, '_guru_reward_points', true );
						$stock        = (int) get_post_meta( $r->ID, '_guru_reward_stock', true );
						$is_unlimited = ( $stock <= 0 );
						$images       = self::get_reward_images( $r->ID );
						$img_count    = count( $images );
						$limit        = (int) get_post_meta( $r->ID, '_guru_reward_limit_per_user', true );
						$can_buy      = ( $is_logged_in && $status['valid'] && ( $is_unlimited || $stock > 0 ) && $points >= $pts_req );
						$full_desc    = trim( wp_strip_all_tags( $r->post_content ) );
						$short_desc   = wp_trim_words( $full_desc, 18, '...' );
						$has_more     = ( $short_desc !== $full_desc && strlen( $full_desc ) > strlen( $short_desc ) );
						?>
						<div class="guru-rwd-card" style="background:#ffffff; border:1px solid #e2e8f0; display:flex; flex-direction:column;">
							<div class="guru-rwd-carousel" data-images="<?php echo esc_attr( wp_json_encode( $images ) ); ?>" data-title="<?php echo esc_attr( $r->post_title ); ?>" style="position:relative; width:100%; height:220px; background:#f8fafc; overflow:hidden;">
								<?php if ( $img_count > 0 ) : ?>
									<div class="guru-rwd-slides" style="display:flex; width:100%; height:100%; transition:transform 0.4s ease;">
										<?php foreach ( $images as $idx => $iurl ) : ?>
											<img src="<?php echo esc_url( $iurl ); ?>" alt="<?php echo esc_attr( $r->post_title ); ?>" data-idx="<?php echo (int) $idx; ?>" class="guru-rwd-slide-img" style="min-width:100%; width:100%; height:100%; object-fit:cover; display:block; cursor:zoom-in;" />
										<?php endforeach; ?>
									</div>
									<?php if ( $img_count > 1 ) : ?>
										<button type="button" class="guru-rwd-prev" aria-label="Previous image" style="position:absolute; left:8px; top:50%; transform:translateY(-50%); width:28px; height:28px; background:rgba(19,38,110,0.78); color:#ffffff; border:none; font-size:16px; line-height:1; cursor:pointer; z-index:3;">&lsaquo;</button>
										<button type="button" class="guru-rwd-next" aria-label="Next image" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); width:28px; height:28px; background:rgba(19,38,110,0.78); color:#ffffff; border:none; font-size:16px; line-height:1; cursor:pointer; z-index:3;">&rsaquo;</button>
										<div class="guru-rwd-dots" style="position:absolute; bottom:8px; left:0; right:0; display:flex; justify-content:center; gap:6px; z-index:3;">
											<?php for ( $d = 0; $d < $img_count; $d++ ) : ?>
												<span class="guru-rwd-dot" data-idx="<?php echo (int) $d; ?>" style="width:7px; height:7px; background:<?php echo 0 === $d ? '#ffffff' : 'rgba(255,255,255,0.45)'; ?>; cursor:pointer; display:inline-block;"></span>
											<?php endfor; ?>
										</div>
									<?php endif; ?>
								<?php else : ?>
									<div style="width:100%; height:100%; display:flex; align-items:center; justify-content:center; color:#64748b; font-weight:600;">Seeker + Reward</div>
								<?php endif; ?>
							</div>
							<div style="padding:16px; display:flex; flex-direction:column;">
								<h4 style="margin:0 0 8px; color:#0f172a; min-height:46px; line-height:1.35;"><?php echo esc_html( $r->post_title ); ?></h4>
								<div class="guru-rwd-desc-wrap" style="margin:0 0 12px; color:#475569; font-size:13px; line-height:1.55; min-height:72px;">
									<?php if ( $has_more ) : ?>
										<span class="guru-rwd-desc-short"><?php echo esc_html( $short_desc ); ?></span>
										<span class="guru-rwd-desc-full" style="display:none;"><?php echo esc_html( $full_desc ); ?></span>
										<button type="button" class="guru-rwd-read-more" onclick="var w=this.closest('.guru-rwd-desc-wrap');var s=w.querySelector('.guru-rwd-desc-short');var f=w.querySelector('.guru-rwd-desc-full');var open=f.style.display!=='none';s.style.display=open?'inline':'none';f.style.display=open?'none':'inline';this.textContent=open?'Read more':'Show less';" style="background:none; border:none; padding:0; margin-left:4px; color:#13266E; font-weight:600; font-size:12px; text-decoration:underline; cursor:pointer;">Read more</button>
									<?php else : ?>
										<span><?php echo esc_html( $full_desc ); ?></span>
									<?php endif; ?>
								</div>
								<div style="display:flex; justify-content:space-between; align-items:center; font-size:13px; margin-bottom:12px; color:#13266E; font-weight:600;">
									<span><?php echo number_format( $pts_req ); ?> Guru Points</span>
									<?php if ( $stock > 0 || $limit > 0 ) : ?>
										<span style="color:#64748b; font-weight:400;">
											<?php echo $stock > 0 ? esc_html( $stock . ' available' ) : ''; ?>
											<?php echo ( $stock > 0 && $limit > 0 ) ? ' &bull; ' : ''; ?>
											<?php echo $limit > 0 ? 'Limit ' . (int) $limit : ''; ?>
										</span>
									<?php endif; ?>
								</div>
								<?php if ( $is_logged_in && $status['valid'] ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="guru_redeem_reward" />
										<input type="hidden" name="reward_id" value="<?php echo (int) $r->ID; ?>" />
										<?php wp_nonce_field( 'guru_redeem_reward_' . $r->ID ); ?>
										<button type="submit" <?php disabled( ! $can_buy ); ?> style="width:100%; padding:10px; background:<?php echo $can_buy ? '#13266E' : '#94a3b8'; ?>; color:#ffffff; border:none; font-weight:600; cursor:<?php echo $can_buy ? 'pointer' : 'not-allowed'; ?>;">
											<?php
											if ( $points < $pts_req ) {
												echo 'Need ' . number_format( $pts_req - $points ) . ' More Points';
											} else {
												echo 'Redeem with Guru Points';
											}
											?>
										</button>
									</form>
								<?php else : ?>
									<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" style="display:block; text-align:center; padding:10px; background:#13266E; color:#ffffff; text-decoration:none; font-weight:600;">
										Seeker + Required
									</a>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div style="background:#f8fafc; border:1px solid #e2e8f0; padding:24px; color:#475569; text-align:center;">
					No rewards are currently available in the store. Please check back soon.
				</div>
			<?php endif; ?>

			<div id="guru-rwd-lightbox" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.88); z-index:999999; align-items:center; justify-content:center; padding:20px;">
				<button type="button" id="guru-rwd-lb-close" aria-label="Close" style="position:absolute; top:18px; right:22px; background:none; border:none; color:#ffffff; font-size:32px; line-height:1; cursor:pointer;">&times;</button>
				<button type="button" id="guru-rwd-lb-prev" aria-label="Previous" style="position:absolute; left:18px; top:50%; transform:translateY(-50%); width:42px; height:42px; background:rgba(255,255,255,0.16); color:#ffffff; border:none; font-size:26px; cursor:pointer;">&lsaquo;</button>
				<div style="max-width:90vw; max-height:88vh; text-align:center;">
					<img id="guru-rwd-lb-img" src="" alt="" style="max-width:90vw; max-height:78vh; object-fit:contain; display:block; margin:0 auto; background:#0f172a;" />
					<div id="guru-rwd-lb-caption" style="color:#ffffff; margin-top:10px; font-size:14px; font-weight:600;"></div>
				</div>
				<button type="button" id="guru-rwd-lb-next" aria-label="Next" style="position:absolute; right:18px; top:50%; transform:translateY(-50%); width:42px; height:42px; background:rgba(255,255,255,0.16); color:#ffffff; border:none; font-size:26px; cursor:pointer;">&rsaquo;</button>
			</div>

			<script>
			(function(){
				var lb = document.getElementById('guru-rwd-lightbox');
				var lbImg = document.getElementById('guru-rwd-lb-img');
				var lbCap = document.getElementById('guru-rwd-lb-caption');
				var lbPrev = document.getElementById('guru-rwd-lb-prev');
				var lbNext = document.getElementById('guru-rwd-lb-next');
				var lbClose = document.getElementById('guru-rwd-lb-close');
				var lbImages = [], lbTitle = '', lbIdx = 0;

				function renderLb(){
					if(!lbImages.length) return;
					lbImg.src = lbImages[lbIdx];
					lbCap.textContent = lbTitle + (lbImages.length > 1 ? ' (' + (lbIdx + 1) + ' / ' + lbImages.length + ')' : '');
					lbPrev.style.display = lbImages.length > 1 ? 'block' : 'none';
					lbNext.style.display = lbImages.length > 1 ? 'block' : 'none';
				}
				function openLb(imgs, title, idx){
					lbImages = imgs || [];
					lbTitle = title || '';
					lbIdx = idx || 0;
					renderLb();
					lb.style.display = 'flex';
				}
				function closeLb(){ lb.style.display = 'none'; }

				if(lbClose) lbClose.addEventListener('click', closeLb);
				if(lb) lb.addEventListener('click', function(e){ if(e.target === lb) closeLb(); });
				if(lbPrev) lbPrev.addEventListener('click', function(e){ e.stopPropagation(); lbIdx = (lbIdx - 1 + lbImages.length) % lbImages.length; renderLb(); });
				if(lbNext) lbNext.addEventListener('click', function(e){ e.stopPropagation(); lbIdx = (lbIdx + 1) % lbImages.length; renderLb(); });
				document.addEventListener('keydown', function(e){
					if(lb.style.display !== 'flex') return;
					if(e.key === 'Escape') closeLb();
					if(e.key === 'ArrowLeft' && lbImages.length > 1){ lbIdx = (lbIdx - 1 + lbImages.length) % lbImages.length; renderLb(); }
					if(e.key === 'ArrowRight' && lbImages.length > 1){ lbIdx = (lbIdx + 1) % lbImages.length; renderLb(); }
				});

				document.querySelectorAll('.guru-rwd-carousel').forEach(function(car){
					var imgs = [];
					try { imgs = JSON.parse(car.getAttribute('data-images') || '[]'); } catch(err){}
					var title = car.getAttribute('data-title') || '';
					var slides = car.querySelector('.guru-rwd-slides');
					var dots = car.querySelectorAll('.guru-rwd-dot');
					var cur = 0, timer = null;

					function go(n){
						if(!imgs.length || !slides) return;
						cur = (n + imgs.length) % imgs.length;
						slides.style.transform = 'translateX(-' + (cur * 100) + '%)';
						dots.forEach(function(dt, i){
							dt.style.background = (i === cur) ? '#ffffff' : 'rgba(255,255,255,0.45)';
						});
					}

					var prevBtn = car.querySelector('.guru-rwd-prev');
					var nextBtn = car.querySelector('.guru-rwd-next');
					if(prevBtn) prevBtn.addEventListener('click', function(e){ e.stopPropagation(); go(cur - 1); });
					if(nextBtn) nextBtn.addEventListener('click', function(e){ e.stopPropagation(); go(cur + 1); });
					dots.forEach(function(dt){
						dt.addEventListener('click', function(e){ e.stopPropagation(); go(parseInt(dt.getAttribute('data-idx'), 10) || 0); });
					});

					car.querySelectorAll('.guru-rwd-slide-img').forEach(function(im){
						im.addEventListener('click', function(){
							openLb(imgs, title, parseInt(im.getAttribute('data-idx'), 10) || 0);
						});
					});

					if(imgs.length > 1){
						timer = setInterval(function(){ go(cur + 1); }, 3500);
						car.addEventListener('mouseenter', function(){ if(timer) clearInterval(timer); });
						car.addEventListener('mouseleave', function(){ timer = setInterval(function(){ go(cur + 1); }, 3500); });
					}
				});
			})();
			</script>

			<?php
			if ( $is_logged_in && $user_id > 0 && class_exists( 'Guru_Engine_Frontend' ) ) {
				echo Guru_Engine_Frontend::render_invitation_link_section( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>

			<?php
			$activity_items = array();
			if ( $is_logged_in && $user_id > 0 ) {
				global $wpdb;
				$redemptions_table = Guru_Engine_DB::table_name();
				$rewards_table     = self::table_name();

				// 1. Points earned / key usage from Guru Engine redemptions.
				$earn_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT listing_post_id, offer_type, points_awarded, created_at FROM {$redemptions_table} WHERE member_user_id = %d ORDER BY created_at DESC LIMIT 20",
						$user_id
					)
				);
				if ( ! empty( $earn_rows ) ) {
					foreach ( $earn_rows as $row ) {
						$venue_name = $row->listing_post_id ? get_the_title( (int) $row->listing_post_id ) : '';
						if ( ! $venue_name ) {
							$venue_name = 'Caribbean Guru';
						}
						if ( 'guru_funded_voucher' === $row->offer_type || 'partner_perk' === $row->offer_type ) {
							$act_label = 'Key used';
						} else {
							$act_label = 'Purchase';
						}
						$pts_val          = (int) $row->points_awarded;
						$activity_items[] = array(
							'timestamp' => strtotime( $row->created_at ),
							'date'      => date_i18n( 'd M Y', strtotime( $row->created_at ) ),
							'venue'     => $venue_name,
							'activity'  => $act_label,
							'points'    => $pts_val > 0 ? '+' . $pts_val : '0',
						);
					}
				}

				// 2. Points spent on Rewards Store redemptions.
				$reward_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT reward_title, points_spent, status, created_at FROM {$rewards_table} WHERE user_id = %d ORDER BY created_at DESC LIMIT 20",
						$user_id
					)
				);
				if ( ! empty( $reward_rows ) ) {
					foreach ( $reward_rows as $r_row ) {
						$status_label     = ! empty( $r_row->status ) ? ucfirst( $r_row->status ) : 'Pending';
						$activity_items[] = array(
							'timestamp' => strtotime( $r_row->created_at ),
							'date'      => date_i18n( 'd M Y', strtotime( $r_row->created_at ) ),
							'venue'     => $r_row->reward_title ? $r_row->reward_title : 'Reward',
							'activity'  => 'Reward redeemed (' . $status_label . ')',
							'points'    => '-' . (int) $r_row->points_spent,
						);
					}
				}

				usort(
					$activity_items,
					function ( $a, $b ) {
						return $b['timestamp'] <=> $a['timestamp'];
					}
				);
				$activity_items = array_slice( $activity_items, 0, 20 );
			}
			?>

			<div class="guru-bc-activity-section">
				<h2 class="guru-bc-activity-title">Activity</h2>
				<div class="guru-bc-table-wrap">
					<table class="guru-bc-activity-table">
						<thead>
							<tr>
								<th>DATE</th>
								<th>VENUE</th>
								<th>ACTIVITY</th>
								<th class="is-right">POINTS</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! empty( $activity_items ) ) : ?>
								<?php foreach ( $activity_items as $item ) : ?>
									<tr>
										<td><?php echo esc_html( $item['date'] ); ?></td>
										<td><?php echo esc_html( $item['venue'] ); ?></td>
										<td><?php echo esc_html( $item['activity'] ); ?></td>
										<td class="is-right"><?php echo esc_html( $item['points'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php else : ?>
								<tr>
									<td colspan="4" style="color: #888888;">No activity found.</td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handles reward redemption with Guru Points.
	 */
	public static function handle_redeem_reward() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::get_portal_url() ) );
			exit;
		}

		$reward_id = isset( $_POST['reward_id'] ) ? absint( $_POST['reward_id'] ) : 0;
		check_admin_referer( 'guru_redeem_reward_' . $reward_id );

		$user_id = get_current_user_id();
		$status  = Guru_Engine_DB::get_member_status( $user_id );
		if ( ! $status['valid'] || 'guru_reward' !== get_post_type( $reward_id ) ) {
			wp_safe_redirect( self::get_portal_url() );
			exit;
		}

		$pts_req = (int) get_post_meta( $reward_id, '_guru_reward_points', true );
		$stock   = (int) get_post_meta( $reward_id, '_guru_reward_stock', true );
		$limit   = (int) get_post_meta( $reward_id, '_guru_reward_limit_per_user', true );
		$balance = (int) get_user_meta( $user_id, '_guru_points_balance', true );

		if ( $balance < $pts_req ) {
			wp_safe_redirect( add_query_arg( 'reward_msg', 'insufficient_points', self::get_portal_url() ) );
			exit;
		}

		global $wpdb;
		$table = self::table_name();

		if ( $limit > 0 ) {
			$used = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND reward_id = %d",
					$user_id,
					$reward_id
				)
			);
			if ( $used >= $limit ) {
				wp_safe_redirect( add_query_arg( 'reward_msg', 'limit_reached', self::get_portal_url() ) );
				exit;
			}
		}

		update_user_meta( $user_id, '_guru_points_balance', max( 0, $balance - $pts_req ) );
		if ( $stock > 0 ) {
			update_post_meta( $reward_id, '_guru_reward_stock', max( 0, $stock - 1 ) );
		}

		$ref = 'RWD-' . strtoupper( wp_generate_password( 6, false, false ) );
		$wpdb->insert(
			$table,
			array(
				'reference_code' => $ref,
				'user_id'        => $user_id,
				'reward_id'      => $reward_id,
				'reward_title'   => get_the_title( $reward_id ),
				'points_spent'   => $pts_req,
				'status'         => 'pending',
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%d', '%s', '%d', '%s', '%s' )
		);

		wp_safe_redirect( add_query_arg( 'reward_msg', 'redeemed', self::get_portal_url() ) );
		exit;
	}

	/**
	 * Registers WP Admin > Guru Engine > Key and Rewards Store submenus.
	 */
	public static function register_admin_menu() {
		add_submenu_page(
			'guru-engine-subscribers',
			'Key',
			'Key',
			'manage_options',
			'guru-engine-rewards',
			array( __CLASS__, 'render_admin_page' )
		);
		add_submenu_page(
			'guru-engine-subscribers',
			'Rewards Store',
			'Rewards Store',
			'manage_options',
			'guru-engine-rewards-store',
			array( __CLASS__, 'render_rewards_store_admin_page' )
		);
	}

	/**
	 * Enqueues WP Media uploader on the Rewards Store admin page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_admin_media( $hook ) {
		if ( false === strpos( (string) $hook, 'guru-engine-rewards-store' ) ) {
			return;
		}
		wp_enqueue_media();
	}

	/**
	 * Renders WP Admin > Guru Engine > Rewards Store management & redemptions.
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table       = self::table_name();
		$rewards     = get_posts(
			array(
				'post_type'      => 'guru_reward',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
			)
		);
		$redemptions = $wpdb->get_results(
			"SELECT r.*, u.display_name, u.user_email
			FROM {$table} r
			LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
			ORDER BY r.id DESC
			LIMIT 100"
		);
		$listings = get_posts(
			array(
				'post_type'      => 'job_listing',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$global_keys = get_option( 'guru_global_keys_tiers', array() );
		if ( ! is_array( $global_keys ) ) {
			$global_keys = array();
		}
		$all_key_rows = array();
		foreach ( $global_keys as $idx => $kt ) {
			$all_key_rows[] = array(
				'scope'       => 'global',
				'listing_id'  => 0,
				'venue_name'  => 'All Listings (Global)',
				'index'       => $idx,
				'value_usd'   => isset( $kt['value_usd'] ) ? (float) $kt['value_usd'] : 0,
				'qty'         => isset( $kt['qty'] ) ? (int) $kt['qty'] : 0,
				'description' => isset( $kt['description'] ) ? (string) $kt['description'] : '',
			);
		}
		foreach ( $listings as $lst ) {
			$tiers = get_post_meta( $lst->ID, '_guru_keys_tiers', true );
			if ( is_array( $tiers ) && ! empty( $tiers ) ) {
				foreach ( $tiers as $idx => $kt ) {
					$all_key_rows[] = array(
						'scope'       => 'listing',
						'listing_id'  => (int) $lst->ID,
						'venue_name'  => $lst->post_title,
						'index'       => $idx,
						'value_usd'   => isset( $kt['value_usd'] ) ? (float) $kt['value_usd'] : 0,
						'qty'         => isset( $kt['qty'] ) ? (int) $kt['qty'] : 0,
						'description' => isset( $kt['description'] ) ? (string) $kt['description'] : '',
					);
				}
			}
		}
		$edit_item = null;
		if ( isset( $_GET['edit_scope'], $_GET['edit_index'] ) ) {
			$e_scope   = sanitize_key( wp_unslash( $_GET['edit_scope'] ) );
			$e_listing = isset( $_GET['edit_listing'] ) ? absint( $_GET['edit_listing'] ) : 0;
			$e_index   = absint( $_GET['edit_index'] );
			foreach ( $all_key_rows as $krow ) {
				if ( $krow['scope'] === $e_scope && (int) $krow['listing_id'] === $e_listing && (int) $krow['index'] === $e_index ) {
					$edit_item = $krow;
					break;
				}
			}
		}
		?>
		<div class="wrap">
			<h1>Key Cards Management</h1>
			<p>Create dynamic Key cards here. They appear on listing Keys pages (3 cards per row, horizontal scroll when more than 3). Cards with <code>0</code> available show as <strong>Fully Redeemed</strong>.</p>

			<h2><?php echo $edit_item ? 'Edit Key Card' : 'Add New Key Card'; ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff; border:1px solid #ccd0d4; padding:16px; max-width:760px; display:grid; gap:10px;">
				<input type="hidden" name="action" value="<?php echo $edit_item ? 'guru_update_key_card' : 'guru_save_key_card'; ?>" />
				<?php wp_nonce_field( $edit_item ? 'guru_update_key_card' : 'guru_save_key_card' ); ?>
				<?php if ( $edit_item ) : ?>
					<input type="hidden" name="orig_scope" value="<?php echo esc_attr( $edit_item['scope'] ); ?>" />
					<input type="hidden" name="orig_listing_id" value="<?php echo (int) $edit_item['listing_id']; ?>" />
					<input type="hidden" name="orig_index" value="<?php echo (int) $edit_item['index']; ?>" />
				<?php endif; ?>
				<select name="listing_id" required style="width:100%; max-width:100%;" <?php echo $edit_item ? 'disabled' : ''; ?>>
					<option value="global" <?php selected( $edit_item && 'global' === $edit_item['scope'] ); ?>>All Listings (Global Key)</option>
					<?php foreach ( $listings as $lst ) : ?>
						<option value="<?php echo (int) $lst->ID; ?>" <?php selected( $edit_item && 'listing' === $edit_item['scope'] && (int) $edit_item['listing_id'] === (int) $lst->ID ); ?>><?php echo esc_html( $lst->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
				<div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
					<input type="number" name="value_usd" min="1" step="0.01" required placeholder="Key Value US$ (e.g. 50)" value="<?php echo $edit_item ? esc_attr( $edit_item['value_usd'] ) : ''; ?>" />
					<input type="number" name="qty" min="0" required placeholder="Available Qty (e.g. 3)" value="<?php echo $edit_item ? esc_attr( $edit_item['qty'] ) : ''; ?>" />
				</div>
				<textarea name="description" rows="2" placeholder="Short description of the Key..." style="width:100%;"><?php echo $edit_item ? esc_textarea( $edit_item['description'] ) : ''; ?></textarea>
				<div style="display:flex; gap:10px; align-items:center;">
					<button type="submit" class="button button-primary"><?php echo $edit_item ? 'Update Key Card' : 'Add Key Card'; ?></button>
					<?php if ( $edit_item ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=guru-engine-rewards' ) ); ?>" class="button">Cancel</a>
					<?php endif; ?>
				</div>
			</form>

			<h2 style="margin-top:24px;">Active Key Cards</h2>
			<table class="widefat striped" style="margin-bottom:32px;">
				<thead>
					<tr>
						<th>Venue / Scope</th>
						<th>Key Value</th>
						<th>Short Description</th>
						<th>Available</th>
						<th>Status</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $all_key_rows ) ) : ?>
						<tr><td colspan="6">No Key cards added yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $all_key_rows as $krow ) : ?>
							<?php
							$edit_url = add_query_arg(
								array(
									'page'         => 'guru-engine-rewards',
									'edit_scope'   => $krow['scope'],
									'edit_listing' => $krow['listing_id'],
									'edit_index'   => $krow['index'],
								),
								admin_url( 'admin.php' )
							);
							?>
							<tr>
								<td><strong><?php echo esc_html( $krow['venue_name'] ); ?></strong></td>
								<td>US$<?php echo esc_html( number_format( $krow['value_usd'], 0 ) ); ?></td>
								<td><?php echo esc_html( $krow['description'] ?: 'Short description of the Key' ); ?></td>
								<td><?php echo (int) $krow['qty']; ?> Available</td>
								<td><?php echo $krow['qty'] > 0 ? '<span style="color:#065f46;font-weight:600;">Active</span>' : '<span style="color:#64748b;">Fully Redeemed</span>'; ?></td>
								<td>
									<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit</a>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline; margin-left:4px;">
										<input type="hidden" name="action" value="guru_delete_key_card" />
										<input type="hidden" name="scope" value="<?php echo esc_attr( $krow['scope'] ); ?>" />
										<input type="hidden" name="listing_id" value="<?php echo (int) $krow['listing_id']; ?>" />
										<input type="hidden" name="index" value="<?php echo (int) $krow['index']; ?>" />
										<?php wp_nonce_field( 'guru_delete_key_card' ); ?>
										<button type="submit" class="button button-small button-link-delete" onclick="return confirm('Delete this Key card?');">Delete</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders WP Admin > Guru Engine > Rewards Store management & redemptions.
	 */
	public static function render_rewards_store_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table       = self::table_name();
		$rewards     = get_posts(
			array(
				'post_type'      => 'guru_reward',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$redemptions = $wpdb->get_results(
			"SELECT r.*, u.display_name, u.user_email
			FROM {$table} r
			LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
			ORDER BY r.id DESC
			LIMIT 100"
		);

		$edit_reward_id = isset( $_GET['edit_reward'] ) ? absint( $_GET['edit_reward'] ) : 0;
		$edit_reward    = $edit_reward_id > 0 && 'guru_reward' === get_post_type( $edit_reward_id ) ? get_post( $edit_reward_id ) : null;
		?>
		<div class="wrap">
			<h1>Guru Rewards Store</h1>
			<p>Manage Rewards Store products for Seeker + members. Live storefront: <a href="<?php echo esc_url( self::get_portal_url() ); ?>" target="_blank"><?php echo esc_html( self::get_portal_url() ); ?></a></p>

			<h2><?php echo $edit_reward ? 'Edit Reward Item' : 'Add New Reward Item'; ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="background:#fff; border:1px solid #ccd0d4; padding:16px; max-width:760px; display:grid; gap:12px;">
				<input type="hidden" name="action" value="<?php echo $edit_reward ? 'guru_update_reward_item' : 'guru_save_reward_item'; ?>" />
				<?php wp_nonce_field( $edit_reward ? 'guru_update_reward_item' : 'guru_save_reward_item' ); ?>
				<?php if ( $edit_reward ) : ?>
					<input type="hidden" name="reward_id" value="<?php echo (int) $edit_reward->ID; ?>" />
				<?php endif; ?>

				<div>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Product Name</label>
					<input type="text" name="title" required style="width:100%;" placeholder="e.g. Complimentary Sunset Catamaran Pass" value="<?php echo $edit_reward ? esc_attr( $edit_reward->post_title ) : ''; ?>" />
				</div>

				<div>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Product Description</label>
					<textarea name="description" rows="3" style="width:100%;" placeholder="Describe the reward and any redemption notes..."><?php echo $edit_reward ? esc_textarea( $edit_reward->post_content ) : ''; ?></textarea>
				</div>

				<div>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Product Images (Upload / Select Multiple for Carousel)</label>
					<?php $edit_imgs = $edit_reward ? self::get_reward_images( $edit_reward->ID ) : array(); ?>
					<div id="guru-reward-images-list" style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:8px;">
						<?php foreach ( $edit_imgs as $e_url ) : ?>
							<div class="guru-rwd-admin-thumb" style="position:relative; width:80px; height:80px; border:1px solid #cbd5e1; background:#f8fafc;">
								<img src="<?php echo esc_url( $e_url ); ?>" style="width:100%; height:100%; object-fit:cover; display:block;" />
								<input type="hidden" name="image_urls[]" value="<?php echo esc_url( $e_url ); ?>" />
								<button type="button" class="guru-rwd-admin-del" onclick="this.parentNode.remove();" style="position:absolute; top:2px; right:2px; width:20px; height:20px; background:#dc2666; color:#fff; border:none; font-size:13px; line-height:1; cursor:pointer;">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button" id="guru-reward-upload-btn">+ Upload / Select Images</button>
				</div>

				<div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Guru Points Required</label>
						<input type="number" name="points_required" min="1" required style="width:100%;" value="<?php echo $edit_reward ? esc_attr( (int) get_post_meta( $edit_reward->ID, '_guru_reward_points', true ) ) : '50'; ?>" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Availability (Stock, 0 = Unlimited)</label>
						<input type="number" name="stock" min="0" required style="width:100%;" value="<?php echo $edit_reward ? esc_attr( (int) get_post_meta( $edit_reward->ID, '_guru_reward_stock', true ) ) : '0'; ?>" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Limit Per User (0 = unlimited)</label>
						<input type="number" name="limit_per_user" min="0" style="width:100%;" value="<?php echo $edit_reward ? esc_attr( (int) get_post_meta( $edit_reward->ID, '_guru_reward_limit_per_user', true ) ) : '0'; ?>" />
					</div>
				</div>

				<div style="display:flex; gap:10px; align-items:center;">
					<button type="submit" class="button button-primary"><?php echo $edit_reward ? 'Update Reward Item' : 'Add Reward Item'; ?></button>
					<?php if ( $edit_reward ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=guru-engine-rewards-store' ) ); ?>" class="button">Cancel</a>
					<?php endif; ?>
				</div>
			</form>

			<script>
			jQuery(function($){
				$('#guru-reward-upload-btn').on('click', function(e){
					e.preventDefault();
					var frame = wp.media({ title: 'Select Reward Images', button: { text: 'Add Images' }, multiple: true });
					frame.on('select', function(){
						var selection = frame.state().get('selection').toJSON();
						selection.forEach(function(att){
							if (!att || !att.url) return;
							var box = $('<div class="guru-rwd-admin-thumb" style="position:relative; width:80px; height:80px; border:1px solid #cbd5e1; background:#f8fafc;"></div>');
							box.append($('<img>').attr('src', att.url).css({ width: '100%', height: '100%', objectFit: 'cover', display: 'block' }));
							box.append($('<input type="hidden" name="image_urls[]" />').val(att.url));
							box.append($('<button type="button" class="guru-rwd-admin-del" style="position:absolute; top:2px; right:2px; width:20px; height:20px; background:#dc2666; color:#fff; border:none; font-size:13px; line-height:1; cursor:pointer;">&times;</button>').on('click', function(){ box.remove(); }));
							$('#guru-reward-images-list').append(box);
						});
					});
					frame.open();
				});
			});
			</script>

			<h2 style="margin-top:28px;">Rewards Store Catalog (<?php echo count( $rewards ); ?>)</h2>
			<table class="widefat striped" style="margin-bottom:32px;">
				<thead>
					<tr>
						<th>Image</th>
						<th>Product Name</th>
						<th>Description</th>
						<th>Guru Points</th>
						<th>Availability</th>
						<th>Limit / User</th>
						<th>Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rewards ) ) : ?>
						<tr><td colspan="7">No reward items added yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $rewards as $r ) : ?>
							<?php
							$img   = (string) get_post_meta( $r->ID, '_guru_reward_image', true );
							$pts   = (int) get_post_meta( $r->ID, '_guru_reward_points', true );
							$stock = (int) get_post_meta( $r->ID, '_guru_reward_stock', true );
							$limit = (int) get_post_meta( $r->ID, '_guru_reward_limit_per_user', true );
							?>
							<tr>
								<td>
									<?php if ( $img ) : ?>
										<img src="<?php echo esc_url( $img ); ?>" alt="" style="width:56px; height:40px; object-fit:cover;" />
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
								<td><strong><?php echo esc_html( $r->post_title ); ?></strong></td>
								<td><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $r->post_content ), 14 ) ); ?></td>
								<td><?php echo number_format( $pts ); ?> pts</td>
								<td><?php echo $stock > 0 ? '<span style="color:#065f46;font-weight:600;">' . (int) $stock . ' available</span>' : '<span style="color:#13266E;font-weight:600;">Unlimited</span>'; ?></td>
								<td><?php echo $limit > 0 ? (int) $limit : 'Unlimited'; ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=guru-engine-rewards-store&edit_reward=' . (int) $r->ID ) ); ?>" class="button button-small">Edit</a>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline; margin-left:4px;">
										<input type="hidden" name="action" value="guru_delete_reward_item" />
										<input type="hidden" name="reward_id" value="<?php echo (int) $r->ID; ?>" />
										<?php wp_nonce_field( 'guru_delete_reward_item_' . $r->ID ); ?>
										<button type="submit" class="button button-small button-link-delete" onclick="return confirm('Delete this reward item?');">Delete</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2>Member Redemptions</h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Reference</th>
						<th>Member</th>
						<th>Reward</th>
						<th>Points Spent</th>
						<th>Date</th>
						<th>Status</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $redemptions ) ) : ?>
						<tr><td colspan="7">No redemptions recorded yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $redemptions as $red ) : ?>
							<tr>
								<td><code><?php echo esc_html( $red->reference_code ); ?></code></td>
								<td><?php echo esc_html( $red->display_name ? $red->display_name . ' (' . $red->user_email . ')' : 'User #' . (int) $red->user_id ); ?></td>
								<td><?php echo esc_html( $red->reward_title ); ?></td>
								<td><?php echo number_format( (int) $red->points_spent ); ?> pts</td>
								<td><?php echo esc_html( $red->created_at ); ?></td>
								<td><?php echo 'fulfilled' === $red->status ? '<span style="color:#065f46;font-weight:600;">Fulfilled</span>' : '<span style="color:#b45309;font-weight:600;">Pending</span>'; ?></td>
								<td>
									<?php if ( 'fulfilled' !== $red->status ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
											<input type="hidden" name="action" value="guru_fulfill_reward" />
											<input type="hidden" name="redemption_id" value="<?php echo (int) $red->id; ?>" />
											<?php wp_nonce_field( 'guru_fulfill_reward_' . $red->id ); ?>
											<button type="submit" class="button button-small button-primary">Mark Fulfilled</button>
										</form>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Returns all image URLs for a reward item (supports multi-image gallery + legacy single image).
	 *
	 * @param int $reward_id Reward post ID.
	 * @return array<int, string>
	 */
	public static function get_reward_images( $reward_id ) {
		$imgs = get_post_meta( $reward_id, '_guru_reward_images', true );
		if ( is_array( $imgs ) && ! empty( $imgs ) ) {
			return array_values( array_filter( array_map( 'esc_url_raw', $imgs ) ) );
		}
		$single = trim( (string) get_post_meta( $reward_id, '_guru_reward_image', true ) );
		return '' !== $single ? array( $single ) : array();
	}

	/**
	 * Saves a new reward item from WP Admin.
	 */
	public static function handle_admin_save_reward() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_save_reward_item' );

		$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$desc   = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$imgs   = isset( $_POST['image_urls'] ) ? array_values( array_filter( array_map( 'esc_url_raw', (array) wp_unslash( $_POST['image_urls'] ) ) ) ) : array();
		if ( empty( $imgs ) && ! empty( $_POST['image_url'] ) ) {
			$imgs = array( esc_url_raw( wp_unslash( $_POST['image_url'] ) ) );
		}
		$img    = ! empty( $imgs ) ? $imgs[0] : '';
		$pts    = isset( $_POST['points_required'] ) ? max( 1, absint( $_POST['points_required'] ) ) : 100;
		$stock  = isset( $_POST['stock'] ) ? max( 0, absint( $_POST['stock'] ) ) : 0;
		$limit  = isset( $_POST['limit_per_user'] ) ? max( 0, absint( $_POST['limit_per_user'] ) ) : 0;

		if ( $title ) {
			$pid = wp_insert_post(
				array(
					'post_type'    => 'guru_reward',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => $desc,
				)
			);
			if ( $pid && ! is_wp_error( $pid ) ) {
				update_post_meta( $pid, '_guru_reward_images', $imgs );
				update_post_meta( $pid, '_guru_reward_image', $img );
				update_post_meta( $pid, '_guru_reward_points', $pts );
				update_post_meta( $pid, '_guru_reward_stock', $stock );
				update_post_meta( $pid, '_guru_reward_limit_per_user', $limit );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards-store' ) );
		exit;
	}

	/**
	 * Updates an existing reward item from WP Admin.
	 */
	public static function handle_admin_update_reward() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_update_reward_item' );

		$reward_id = isset( $_POST['reward_id'] ) ? absint( $_POST['reward_id'] ) : 0;
		$title     = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$desc      = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$imgs      = isset( $_POST['image_urls'] ) ? array_values( array_filter( array_map( 'esc_url_raw', (array) wp_unslash( $_POST['image_urls'] ) ) ) ) : array();
		if ( empty( $imgs ) && ! empty( $_POST['image_url'] ) ) {
			$imgs = array( esc_url_raw( wp_unslash( $_POST['image_url'] ) ) );
		}
		$img       = ! empty( $imgs ) ? $imgs[0] : '';
		$pts       = isset( $_POST['points_required'] ) ? max( 1, absint( $_POST['points_required'] ) ) : 100;
		$stock     = isset( $_POST['stock'] ) ? max( 0, absint( $_POST['stock'] ) ) : 0;
		$limit     = isset( $_POST['limit_per_user'] ) ? max( 0, absint( $_POST['limit_per_user'] ) ) : 0;

		if ( $reward_id > 0 && 'guru_reward' === get_post_type( $reward_id ) && $title ) {
			wp_update_post(
				array(
					'ID'           => $reward_id,
					'post_title'   => $title,
					'post_content' => $desc,
				)
			);
			update_post_meta( $reward_id, '_guru_reward_images', $imgs );
			update_post_meta( $reward_id, '_guru_reward_image', $img );
			update_post_meta( $reward_id, '_guru_reward_points', $pts );
			update_post_meta( $reward_id, '_guru_reward_stock', $stock );
			update_post_meta( $reward_id, '_guru_reward_limit_per_user', $limit );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards-store' ) );
		exit;
	}

	/**
	 * Deletes a reward item from WP Admin.
	 */
	public static function handle_admin_delete_reward() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		$reward_id = isset( $_POST['reward_id'] ) ? absint( $_POST['reward_id'] ) : 0;
		check_admin_referer( 'guru_delete_reward_item_' . $reward_id );

		if ( $reward_id > 0 && 'guru_reward' === get_post_type( $reward_id ) ) {
			wp_delete_post( $reward_id, true );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards-store' ) );
		exit;
	}

	/**
	 * Seeds starter Rewards Store items once so the store is populated out of the box.
	 */
	public static function maybe_seed_default_rewards() {
		if ( get_option( 'guru_default_rewards_seeded', false ) ) {
			return;
		}
		$existing = get_posts(
			array(
				'post_type'      => 'guru_reward',
				'post_status'    => 'any',
				'posts_per_page' => 1,
			)
		);
		if ( empty( $existing ) ) {
			$upload_base = content_url( '/uploads/2026/11/' );
			$defaults    = array(
				array(
					'title'       => 'Caribbean Guru Welcome Gift Box',
					'description' => 'Curated island welcome kit featuring artisanal Caribbean spices, linen travel pouch, and Seeker + luggage tag.',
					'image'       => $upload_base . '04bca7d903381e.jpg',
					'points'      => 25,
					'stock'       => 20,
					'limit'       => 1,
				),
				array(
					'title'       => 'Sunset Catamaran Sail for Two',
					'description' => 'Complimentary golden-hour coastal sail with island refreshments at participating partner marinas.',
					'image'       => $upload_base . '0641919ee6ec18.jpg',
					'points'      => 75,
					'stock'       => 8,
					'limit'       => 1,
				),
				array(
					'title'       => 'Chef’s Tasting Table Credit (US$100)',
					'description' => 'Redeemable toward a curated multi-course dinner experience at select Guru Partner dining venues.',
					'image'       => $upload_base . '0d650ff08d9e99.jpg',
					'points'      => 100,
					'stock'       => 12,
					'limit'       => 2,
				),
				array(
					'title'       => 'Private Airport Lounge & Fast-Track Pass',
					'description' => 'Priority arrival and departure lounge access at participating Caribbean international airports.',
					'image'       => $upload_base . '0dce09658e918d.jpg',
					'points'      => 60,
					'stock'       => 15,
					'limit'       => 2,
				),
			);
			foreach ( $defaults as $item ) {
				$pid = wp_insert_post(
					array(
						'post_type'    => 'guru_reward',
						'post_status'  => 'publish',
						'post_title'   => $item['title'],
						'post_content' => $item['description'],
					)
				);
				if ( $pid && ! is_wp_error( $pid ) ) {
					update_post_meta( $pid, '_guru_reward_image', $item['image'] );
					update_post_meta( $pid, '_guru_reward_points', $item['points'] );
					update_post_meta( $pid, '_guru_reward_stock', $item['stock'] );
					update_post_meta( $pid, '_guru_reward_limit_per_user', $item['limit'] );
				}
			}
		}
		update_option( 'guru_default_rewards_seeded', '1' );
	}

	/**
	 * Marks a reward redemption as fulfilled.
	 */
	public static function handle_admin_fulfill() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		$id = isset( $_POST['redemption_id'] ) ? absint( $_POST['redemption_id'] ) : 0;
		check_admin_referer( 'guru_fulfill_reward_' . $id );

		if ( $id > 0 ) {
			global $wpdb;
			$wpdb->update( self::table_name(), array( 'status' => 'fulfilled' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards-store' ) );
		exit;
	}

	/**
	 * Saves a new Key card from WP Admin > Guru Engine > Key.
	 */
	public static function handle_admin_save_key_card() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_save_key_card' );

		$target    = isset( $_POST['listing_id'] ) ? sanitize_text_field( wp_unslash( $_POST['listing_id'] ) ) : 'global';
		$value_usd = isset( $_POST['value_usd'] ) ? round( (float) $_POST['value_usd'], 2 ) : 0;
		$qty       = isset( $_POST['qty'] ) ? max( 0, absint( $_POST['qty'] ) ) : 0;
		$desc      = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( $value_usd > 0 ) {
			$new_card = array(
				'value_usd'   => $value_usd,
				'qty'         => $qty,
				'description' => $desc,
			);
			if ( 'global' === $target ) {
				$global_keys = get_option( 'guru_global_keys_tiers', array() );
				if ( ! is_array( $global_keys ) ) {
					$global_keys = array();
				}
				$global_keys[] = $new_card;
				update_option( 'guru_global_keys_tiers', $global_keys );
			} else {
				$listing_id = absint( $target );
				if ( $listing_id > 0 ) {
					$tiers = get_post_meta( $listing_id, '_guru_keys_tiers', true );
					if ( ! is_array( $tiers ) ) {
						$tiers = array();
					}
					$tiers[] = $new_card;
					update_post_meta( $listing_id, '_guru_keys_tiers', $tiers );
					if ( ! get_post_meta( $listing_id, '_guru_voucher_unit_value', true ) ) {
						update_post_meta( $listing_id, '_guru_voucher_unit_value', number_format( $value_usd, 2, '.', '' ) );
					}
				}
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards' ) );
		exit;
	}

	/**
	 * Deletes a Key card from WP Admin > Guru Engine > Key.
	 */
	public static function handle_admin_delete_key_card() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_delete_key_card' );

		$scope      = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		$listing_id = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;
		$index      = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;

		if ( 'global' === $scope ) {
			$global_keys = get_option( 'guru_global_keys_tiers', array() );
			if ( is_array( $global_keys ) && isset( $global_keys[ $index ] ) ) {
				unset( $global_keys[ $index ] );
				update_option( 'guru_global_keys_tiers', array_values( $global_keys ) );
			}
		} elseif ( 'listing' === $scope && $listing_id > 0 ) {
			$tiers = get_post_meta( $listing_id, '_guru_keys_tiers', true );
			if ( is_array( $tiers ) && isset( $tiers[ $index ] ) ) {
				unset( $tiers[ $index ] );
				update_post_meta( $listing_id, '_guru_keys_tiers', array_values( $tiers ) );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards' ) );
		exit;
	}

	/**
	 * Seeds 3 default Key cards once on plugin activation/load so admin & frontend show them immediately.
	 */
	public static function maybe_seed_default_keys() {
		if ( get_option( 'guru_default_keys_seeded', false ) ) {
			return;
		}
		$existing = get_option( 'guru_global_keys_tiers', array() );
		if ( empty( $existing ) || ! is_array( $existing ) ) {
			$defaults = array(
				array(
					'value_usd'   => 50,
					'qty'         => 3,
					'description' => 'Short description of the Key',
				),
				array(
					'value_usd'   => 30,
					'qty'         => 4,
					'description' => 'Short description of the Key',
				),
				array(
					'value_usd'   => 15,
					'qty'         => 6,
					'description' => 'Short description of the Key',
				),
			);
			update_option( 'guru_global_keys_tiers', $defaults );
		}
		update_option( 'guru_default_keys_seeded', '1' );
	}

	/**
	 * Updates an existing Key card from WP Admin > Guru Engine > Key.
	 */
	public static function handle_admin_update_key_card() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_update_key_card' );

		$scope      = isset( $_POST['orig_scope'] ) ? sanitize_key( wp_unslash( $_POST['orig_scope'] ) ) : '';
		$listing_id = isset( $_POST['orig_listing_id'] ) ? absint( $_POST['orig_listing_id'] ) : 0;
		$index      = isset( $_POST['orig_index'] ) ? absint( $_POST['orig_index'] ) : 0;
		$value_usd  = isset( $_POST['value_usd'] ) ? round( (float) $_POST['value_usd'], 2 ) : 0;
		$qty        = isset( $_POST['qty'] ) ? max( 0, absint( $_POST['qty'] ) ) : 0;
		$desc       = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( $value_usd > 0 ) {
			$updated = array(
				'value_usd'   => $value_usd,
				'qty'         => $qty,
				'description' => $desc,
			);
			if ( 'global' === $scope ) {
				$global_keys = get_option( 'guru_global_keys_tiers', array() );
				if ( is_array( $global_keys ) && isset( $global_keys[ $index ] ) ) {
					$global_keys[ $index ] = $updated;
					update_option( 'guru_global_keys_tiers', array_values( $global_keys ) );
				}
			} elseif ( 'listing' === $scope && $listing_id > 0 ) {
				$tiers = get_post_meta( $listing_id, '_guru_keys_tiers', true );
				if ( is_array( $tiers ) && isset( $tiers[ $index ] ) ) {
					$tiers[ $index ] = $updated;
					update_post_meta( $listing_id, '_guru_keys_tiers', array_values( $tiers ) );
				}
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards' ) );
		exit;
	}
}
