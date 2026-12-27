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

		$confirm_id = isset( $_GET['confirm_reward'] ) ? absint( $_GET['confirm_reward'] ) : 0;
		if ( $confirm_id > 0 && 'guru_reward' === get_post_type( $confirm_id ) && 'publish' === get_post_status( $confirm_id ) ) {
			return self::render_confirm_reward_page( $confirm_id, $is_logged_in, $user_id, $status, $points );
		}

		$detail_id = isset( $_GET['reward_id'] ) ? absint( $_GET['reward_id'] ) : 0;
		if ( $detail_id > 0 && 'guru_reward' === get_post_type( $detail_id ) && 'publish' === get_post_status( $detail_id ) ) {
			return self::render_single_reward_detail( $detail_id, $is_logged_in, $user_id, $status, $points, $rewards );
		}

		$categories = array();
		foreach ( $rewards as $r ) {
			$cat = trim( (string) get_post_meta( $r->ID, '_guru_reward_category', true ) );
			if ( '' !== $cat && ! in_array( $cat, $categories, true ) ) {
				$categories[] = $cat;
			}
		}

		$msg = isset( $_GET['reward_msg'] ) ? sanitize_key( wp_unslash( $_GET['reward_msg'] ) ) : '';
		ob_start();
		?>
		<style id="guru-rewards-store-css">
			.guru-rewards-portal { max-width: 1120px; margin: 36px auto; padding: 0 20px; }
			.guru-rs-head { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 20px; margin-bottom: 24px; }
			.guru-rs-title { margin: 0 0 6px; font-size: 32px; font-weight: 400; color: #0f172a; line-height: 1.2; }
			.guru-rs-sub { margin: 0; font-size: 13px; color: #64748b; }
			.guru-rs-points-box { background: #13266E; color: #ffffff; padding: 18px 26px; min-width: 240px; }
			.guru-rs-points-eyebrow { font-size: 10px; font-weight: 600; letter-spacing: 0.14em; text-transform: uppercase; color: rgba(255,255,255,0.75); }
			.guru-rs-points-num { font-size: 34px; font-weight: 400; line-height: 1.15; margin: 4px 0 8px; color: #ffffff; }
			.guru-rs-points-link { font-size: 10px; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: #ffffff; text-decoration: underline; }
			.guru-rs-tabs { display: flex; gap: 22px; flex-wrap: wrap; margin-bottom: 22px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; }
			.guru-rs-tab { background: none; border: none; padding: 0 0 4px; font-size: 11px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748b; cursor: pointer; border-bottom: 2px solid transparent; }
			.guru-rs-tab.is-active { color: #0f172a; border-bottom-color: #0f172a; }
			.guru-rewards-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 28px 24px; align-items: start; }
			.guru-rwd-card { background: #ffffff; display: flex; flex-direction: column; }
			.guru-rwd-img-box { width: 100%; height: 230px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; overflow: hidden; margin-bottom: 12px; }
			.guru-rwd-img-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-rwd-brand { font-size: 10px; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: #64748b; margin-bottom: 4px; min-height: 14px; }
			.guru-rwd-name { margin: 0 0 6px; font-size: 16px; font-weight: 500; color: #0f172a; line-height: 1.35; }
			.guru-rwd-pts { font-size: 16px; font-weight: 400; color: #0f172a; margin-bottom: 4px; }
			.guru-rwd-avail { font-size: 11px; color: #64748b; margin-bottom: 10px; min-height: 16px; }
			.guru-rwd-prog-wrap { margin-bottom: 12px; }
			.guru-rwd-prog-track { width: 100%; height: 2px; background: #e2e8f0; margin-bottom: 6px; overflow: hidden; }
			.guru-rwd-prog-fill { height: 100%; background: #13266E; }
			.guru-rwd-prog-label { font-size: 11px; color: #64748b; }
			.guru-rwd-btn-navy,
			.guru-rwd-btn-navy:visited { width: 100%; padding: 11px 14px; background: #13266E !important; color: #ffffff !important; border: 1px solid #13266E !important; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; cursor: pointer; border-radius: 0; text-decoration: none !important; display: block; text-align: center; }
			.guru-rwd-btn-navy:hover,
			.guru-rwd-btn-navy:focus,
			.guru-rwd-btn-navy:active { background: #0d1b4f !important; border-color: #0d1b4f !important; color: #ffffff !important; text-decoration: none !important; }
			.guru-rwd-btn-outline { width: 100%; padding: 11px 14px; background: #ffffff; color: #64748b; border: 1px solid #cbd5e1; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; cursor: not-allowed; border-radius: 0; }
			@media (max-width: 900px) { .guru-rewards-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
			@media (max-width: 600px) { .guru-rewards-grid { grid-template-columns: 1fr; } }
		</style>

		<div class="guru-rewards-portal">
			<div class="guru-rs-head">
				<div>
					<h1 class="guru-rs-title">Guru Rewards</h1>
					<p class="guru-rs-sub">Redeem your Guru Points for pieces from the collection.</p>
				</div>
				<?php if ( $is_logged_in && $status['valid'] ) : ?>
					<div class="guru-rs-points-box">
						<div class="guru-rs-points-eyebrow">YOUR GURU POINTS</div>
						<div class="guru-rs-points-num"><?php echo number_format( $points ); ?></div>
						<a href="#guru-points-activity" class="guru-rs-points-link">POINTS HISTORY</a>
					</div>
				<?php else : ?>
					<div class="guru-rs-points-box">
						<div class="guru-rs-points-eyebrow">SEEKER + EXCLUSIVE</div>
						<div style="font-size:14px; color:#ffffff; margin:6px 0 10px;">Unlock Guru Points &amp; Rewards</div>
						<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" class="guru-rs-points-link">JOIN SEEKER + (US$199/YR)</a>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $categories ) ) : ?>
				<div class="guru-rs-tabs">
					<button type="button" class="guru-rs-tab is-active" data-cat="all">ALL</button>
					<?php foreach ( $categories as $cat ) : ?>
						<button type="button" class="guru-rs-tab" data-cat="<?php echo esc_attr( strtolower( $cat ) ); ?>"><?php echo esc_html( strtoupper( $cat ) ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( 'redeemed' === $msg ) : ?>
				<div style="background:#ecfdf5; border:1px solid #10b981; color:#065f46; padding:12px 16px; margin-bottom:18px;">
					Reward redeemed successfully! Your Guru Points balance has been updated.
				</div>
			<?php elseif ( 'insufficient_points' === $msg ) : ?>
				<div style="background:#fef2f2; border:1px solid #ef4444; color:#991b1b; padding:12px 16px; margin-bottom:18px;">
					You do not have enough Guru Points for this reward yet.
				</div>
			<?php elseif ( 'limit_reached' === $msg ) : ?>
				<div style="background:#fef2f2; border:1px solid #ef4444; color:#991b1b; padding:12px 16px; margin-bottom:18px;">
					You have already reached the redemption limit for this reward.
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $rewards ) ) : ?>
				<div class="guru-rewards-grid">
					<?php foreach ( $rewards as $r ) : ?>
						<?php
						$pts_req      = max( 1, (int) get_post_meta( $r->ID, '_guru_reward_points', true ) );
						$stock        = (int) get_post_meta( $r->ID, '_guru_reward_stock', true );
						$init_stock   = max( $stock, (int) get_post_meta( $r->ID, '_guru_reward_initial_stock', true ) );
						$is_unlimited = ( $stock <= 0 );
						$images       = self::get_reward_images( $r->ID );
						$img_url      = ! empty( $images ) ? $images[0] : '';
						$brand        = trim( (string) get_post_meta( $r->ID, '_guru_reward_brand', true ) );
						$cat          = trim( (string) get_post_meta( $r->ID, '_guru_reward_category', true ) );
						$limit        = (int) get_post_meta( $r->ID, '_guru_reward_limit_per_user', true );
						$can_buy      = ( $is_logged_in && $status['valid'] && ( $is_unlimited || $stock > 0 ) && $points >= $pts_req );
						$pct          = min( 100, (int) round( ( $points / $pts_req ) * 100 ) );
						$need_more    = max( 0, $pts_req - $points );
						$detail_url   = add_query_arg( 'reward_id', $r->ID, self::get_portal_url() );
						?>
						<div class="guru-rwd-card" data-cat="<?php echo esc_attr( strtolower( $cat ) ); ?>">
							<a href="<?php echo esc_url( $detail_url ); ?>" style="text-decoration:none; color:inherit; display:block;">
								<div class="guru-rwd-img-box">
									<?php if ( $img_url ) : ?>
										<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $r->post_title ); ?>" />
									<?php else : ?>
										<span style="color:#64748b; font-weight:600;">Seeker + Reward</span>
									<?php endif; ?>
								</div>
								<div class="guru-rwd-brand"><?php echo esc_html( strtoupper( $brand ) ); ?></div>
								<h4 class="guru-rwd-name"><?php echo esc_html( $r->post_title ); ?></h4>
							</a>
							<div class="guru-rwd-pts"><?php echo number_format( $pts_req ); ?> points</div>
							<div class="guru-rwd-avail">
								<?php
								if ( $stock > 0 ) {
									echo esc_html( $stock . ' of ' . $init_stock . ' available' );
								}
								if ( $limit > 0 ) {
									echo ( $stock > 0 ? ' · ' : '' ) . 'Limit ' . (int) $limit;
								}
								?>
							</div>
							<?php if ( $is_logged_in && $status['valid'] && $need_more > 0 ) : ?>
								<div class="guru-rwd-prog-wrap">
									<div class="guru-rwd-prog-track">
										<div class="guru-rwd-prog-fill" style="width:<?php echo (int) $pct; ?>%;"></div>
									</div>
									<div class="guru-rwd-prog-label"><?php echo number_format( $points ); ?> of <?php echo number_format( $pts_req ); ?> points</div>
								</div>
							<?php endif; ?>

							<div style="margin-top:auto;">
								<?php if ( $is_logged_in && $status['valid'] ) : ?>
									<?php if ( $can_buy ) : ?>
										<a href="<?php echo esc_url( add_query_arg( 'confirm_reward', $r->ID, self::get_portal_url() ) ); ?>" class="guru-rwd-btn-navy">REDEEM</a>
									<?php else : ?>
										<button type="button" disabled class="guru-rwd-btn-outline"><?php echo number_format( $need_more ); ?> MORE POINTS</button>
									<?php endif; ?>
								<?php else : ?>
									<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" class="guru-rwd-btn-navy">JOIN SEEKER +</a>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<script>
				(function(){
					document.querySelectorAll('.guru-rs-tab').forEach(function(tab){
						tab.addEventListener('click', function(){
							document.querySelectorAll('.guru-rs-tab').forEach(function(t){ t.classList.remove('is-active'); });
							tab.classList.add('is-active');
							var cat = tab.getAttribute('data-cat');
							document.querySelectorAll('.guru-rwd-card').forEach(function(card){
								card.style.display = (cat === 'all' || card.getAttribute('data-cat') === cat) ? 'flex' : 'none';
							});
						});
					});
				})();
				</script>
			<?php else : ?>
				<div style="background:#f8fafc; border:1px solid #e2e8f0; padding:24px; color:#475569; text-align:center;">
					No rewards are currently available in the store. Please check back soon.
				</div>
			<?php endif; ?>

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

			<div class="guru-bc-activity-section" id="guru-points-activity">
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
	 * Renders the single Reward Details page (?reward_id=...) matching the client design.
	 *
	 * @param int   $reward_id    Reward ID.
	 * @param bool  $is_logged_in Logged in flag.
	 * @param int   $user_id      User ID.
	 * @param array $status       Member status.
	 * @param int   $points       User Guru Points balance.
	 * @param array $all_rewards  All published rewards for "More rewards".
	 * @return string
	 */
	private static function render_single_reward_detail( $reward_id, $is_logged_in, $user_id, $status, $points, $all_rewards ) {
		$r          = get_post( $reward_id );
		$portal_url = self::get_portal_url();
		$pts_req    = max( 1, (int) get_post_meta( $reward_id, '_guru_reward_points', true ) );
		$stock      = (int) get_post_meta( $reward_id, '_guru_reward_stock', true );
		$init_stock = max( $stock, (int) get_post_meta( $reward_id, '_guru_reward_initial_stock', true ) );
		$is_unlim   = ( $stock <= 0 );
		$images     = self::get_reward_images( $reward_id );
		$brand      = trim( (string) get_post_meta( $reward_id, '_guru_reward_brand', true ) );
		$cat        = trim( (string) get_post_meta( $reward_id, '_guru_reward_category', true ) );
		$type_val   = trim( (string) get_post_meta( $reward_id, '_guru_reward_type', true ) );
		if ( '' === $type_val ) {
			$type_val = $cat;
		}
		$ref        = trim( (string) get_post_meta( $reward_id, '_guru_reward_reference', true ) );
		$colours_raw = trim( (string) get_post_meta( $reward_id, '_guru_reward_colours', true ) );
		$colours    = array();
		if ( '' !== $colours_raw ) {
			foreach ( explode( ',', $colours_raw ) as $part ) {
				$pieces = array_map( 'trim', explode( ':', $part ) );
				if ( ! empty( $pieces[0] ) ) {
					$colours[] = array(
						'name' => $pieces[0],
						'hex'  => ! empty( $pieces[1] ) ? $pieces[1] : '#13266E',
					);
				}
			}
		}

		$can_buy   = ( $is_logged_in && $status['valid'] && ( $is_unlim || $stock > 0 ) && $points >= $pts_req );
		$pct       = min( 100, (int) round( ( $points / $pts_req ) * 100 ) );
		$need_more = max( 0, $pts_req - $points );
		$more      = array();
		foreach ( $all_rewards as $other ) {
			if ( (int) $other->ID !== (int) $reward_id ) {
				$more[] = $other;
			}
			if ( count( $more ) >= 3 ) {
				break;
			}
		}

		ob_start();
		?>
		<style id="guru-reward-detail-css">
			.guru-rd-wrap { max-width: 1120px; margin: 30px auto 50px; padding: 0 20px; }
			.guru-rd-back { display: inline-block; font-size: 12px; color: #64748b; text-decoration: none; margin-bottom: 20px; }
			.guru-rd-back:hover { color: #13266E; }
			.guru-rd-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 44px; align-items: start; margin-bottom: 56px; }
			.guru-rd-main-img { width: 100%; height: 430px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; overflow: hidden; margin-bottom: 12px; }
			.guru-rd-main-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-rd-thumbs { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
			.guru-rd-thumb { height: 92px; background: #f1f5f9; border: 1.5px solid transparent; overflow: hidden; cursor: pointer; padding: 0; }
			.guru-rd-thumb.is-active { border-color: #13266E; }
			.guru-rd-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-rd-brand { font-size: 10px; font-weight: 600; letter-spacing: 0.14em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
			.guru-rd-title { margin: 0 0 8px; font-size: 32px; font-weight: 400; color: #0f172a; line-height: 1.2; }
			.guru-rd-pts { font-size: 20px; font-weight: 400; color: #13266E; margin-bottom: 4px; }
			.guru-rd-avail { font-size: 12px; color: #64748b; margin-bottom: 18px; }
			.guru-rd-swatches { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
			.guru-rd-swatch { width: 22px; height: 22px; min-width: 22px; min-height: 22px; border-radius: 50% !important; border: 2px solid #cbd5e1; cursor: pointer; padding: 0 !important; }
			.guru-rd-swatch.is-active { border-color: #13266E; box-shadow: 0 0 0 2px #ffffff inset; }
			.guru-rd-desc { font-size: 14px; line-height: 1.65; color: #334155; margin: 16px 0 22px; }
			.guru-rd-specs { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; padding: 14px 0; margin-bottom: 22px; font-size: 12px; }
			.guru-rd-spec-row { display: flex; justify-content: space-between; gap: 10px; }
			.guru-rd-spec-k { color: #64748b; }
			.guru-rd-spec-v { color: #0f172a; font-weight: 500; }
			.guru-rd-box { border: 1px solid #13266E; padding: 18px 20px; margin-bottom: 10px; background: #ffffff; }
			.guru-rd-box-top { display: flex; justify-content: space-between; align-items: center; font-size: 14px; color: #0f172a; margin-bottom: 10px; }
			.guru-rd-prog-track { width: 100%; height: 2px; background: #e2e8f0; margin-bottom: 6px; }
			.guru-rd-prog-fill { height: 100%; background: #13266E; }
			.guru-rd-btn-navy,
			.guru-rd-btn-navy:visited { width: 100%; padding: 12px 16px; background: #13266E !important; color: #ffffff !important; border: 1px solid #13266E !important; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; cursor: pointer; display: block; text-align: center; text-decoration: none !important; }
			.guru-rd-btn-navy:hover,
			.guru-rd-btn-navy:focus,
			.guru-rd-btn-navy:active { background: #0d1b4f !important; border-color: #0d1b4f !important; color: #ffffff !important; text-decoration: none !important; }
			.guru-rd-btn-outline { width: 100%; padding: 12px 16px; background: #ffffff; color: #475569; border: 1px solid #94a3b8; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; cursor: not-allowed; }
			.guru-rd-more-title { font-size: 22px; font-weight: 400; color: #0f172a; margin: 0 0 18px; }
			.guru-rd-more-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 24px; }
			.guru-rd-more-card { text-decoration: none; color: inherit; display: block; }
			.guru-rd-more-img { width: 100%; height: 190px; background: #f1f5f9; overflow: hidden; margin-bottom: 10px; }
			.guru-rd-more-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
			@media (max-width: 860px) { .guru-rd-grid { grid-template-columns: 1fr; gap: 28px; } .guru-rd-more-grid { grid-template-columns: 1fr; } }
		</style>

		<div class="guru-rd-wrap">
			<a href="<?php echo esc_url( $portal_url ); ?>" class="guru-rd-back">&larr; Back to rewards</a>

			<div class="guru-rd-grid">
				<div>
					<div class="guru-rd-main-img">
						<?php if ( ! empty( $images ) ) : ?>
							<img id="guru-rd-main-photo" src="<?php echo esc_url( $images[0] ); ?>" alt="<?php echo esc_attr( $r->post_title ); ?>" />
						<?php else : ?>
							<span style="color:#64748b; font-weight:600;">Seeker + Reward</span>
						<?php endif; ?>
					</div>
					<?php if ( count( $images ) > 1 ) : ?>
						<div class="guru-rd-thumbs">
							<?php foreach ( $images as $idx => $iurl ) : ?>
								<button type="button" class="guru-rd-thumb <?php echo 0 === $idx ? 'is-active' : ''; ?>" data-src="<?php echo esc_url( $iurl ); ?>">
									<img src="<?php echo esc_url( $iurl ); ?>" alt="" />
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div>
					<?php if ( '' !== $brand ) : ?>
						<div class="guru-rd-brand"><?php echo esc_html( strtoupper( $brand ) ); ?></div>
					<?php endif; ?>
					<h1 class="guru-rd-title"><?php echo esc_html( $r->post_title ); ?></h1>
					<div class="guru-rd-pts"><?php echo number_format( $pts_req ); ?> points</div>
					<?php if ( $stock > 0 ) : ?>
						<div class="guru-rd-avail"><?php echo esc_html( $stock . ' of ' . $init_stock . ' available' ); ?></div>
					<?php endif; ?>

					<?php if ( ! empty( $colours ) ) : ?>
						<div style="margin-bottom:16px;">
							<div style="font-size:10px; font-weight:700; letter-spacing:0.1em; color:#64748b; text-transform:uppercase; margin-bottom:6px;">COLOUR</div>
							<div class="guru-rd-swatches">
								<?php foreach ( $colours as $ci => $c ) : ?>
									<button type="button" class="guru-rd-swatch <?php echo 0 === $ci ? 'is-active' : ''; ?>" data-name="<?php echo esc_attr( $c['name'] ); ?>" style="background:<?php echo esc_attr( $c['hex'] ); ?>;" title="<?php echo esc_attr( $c['name'] ); ?>"></button>
								<?php endforeach; ?>
							</div>
							<div id="guru-rd-colour-label" style="font-size:12px; color:#64748b;"><?php echo esc_html( $colours[0]['name'] ); ?></div>
						</div>
					<?php endif; ?>

					<div class="guru-rd-desc"><?php echo wp_kses_post( wpautop( $r->post_content ) ); ?></div>

					<?php if ( '' !== $brand || '' !== $ref || '' !== $type_val || ! empty( $colours ) ) : ?>
						<div class="guru-rd-specs">
							<?php if ( '' !== $brand ) : ?>
								<div class="guru-rd-spec-row"><span class="guru-rd-spec-k">Brand</span><span class="guru-rd-spec-v"><?php echo esc_html( $brand ); ?></span></div>
							<?php endif; ?>
							<?php if ( '' !== $ref ) : ?>
								<div class="guru-rd-spec-row"><span class="guru-rd-spec-k">Reference</span><span class="guru-rd-spec-v"><?php echo esc_html( $ref ); ?></span></div>
							<?php endif; ?>
							<?php if ( ! empty( $colours ) ) : ?>
								<div class="guru-rd-spec-row"><span class="guru-rd-spec-k">Colour</span><span class="guru-rd-spec-v" id="guru-rd-spec-colour"><?php echo esc_html( $colours[0]['name'] ); ?></span></div>
							<?php endif; ?>
							<?php if ( '' !== $type_val ) : ?>
								<div class="guru-rd-spec-row"><span class="guru-rd-spec-k">Type</span><span class="guru-rd-spec-v"><?php echo esc_html( $type_val ); ?></span></div>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div class="guru-rd-box">
						<?php if ( $is_logged_in && $status['valid'] ) : ?>
							<div class="guru-rd-box-top">
								<span>Your Guru Points</span>
								<strong><?php echo number_format( $points ); ?></strong>
							</div>
							<div class="guru-rd-prog-track">
								<div class="guru-rd-prog-fill" style="width:<?php echo (int) $pct; ?>%;"></div>
							</div>
							<div style="font-size:11px; color:#64748b; margin-bottom:14px;"><?php echo number_format( $points ); ?> of <?php echo number_format( $pts_req ); ?> points</div>
							<div style="margin:0 0 10px;">
								<?php if ( $can_buy ) : ?>
									<a id="guru-rd-redeem-link" href="<?php echo esc_url( add_query_arg( array( 'confirm_reward' => $reward_id, 'colour' => ! empty( $colours ) ? $colours[0]['name'] : '' ), $portal_url ) ); ?>" class="guru-rd-btn-navy">REDEEM</a>
								<?php else : ?>
									<button type="button" disabled class="guru-rd-btn-outline"><?php echo number_format( $need_more ); ?> MORE POINTS</button>
								<?php endif; ?>
							</div>
							<div style="text-align:center;">
								<a href="<?php echo esc_url( home_url( '/explore/' ) ); ?>" style="font-size:11px; color:#64748b; text-decoration:underline;">Earn more Guru Points</a>
							</div>
						<?php else : ?>
							<div style="font-size:13px; color:#475569; margin-bottom:12px;">Seeker + membership is required to redeem rewards with Guru Points.</div>
							<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" class="guru-rd-btn-navy">JOIN SEEKER + (US$199/YR)</a>
						<?php endif; ?>
					</div>
					<div style="font-size:11px; color:#64748b;">Available while stock lasts. Points have no cash value.</div>
				</div>
			</div>

			<?php if ( ! empty( $more ) ) : ?>
				<h2 class="guru-rd-more-title">More rewards</h2>
				<div class="guru-rd-more-grid">
					<?php foreach ( $more as $m ) : ?>
						<?php
						$m_imgs  = self::get_reward_images( $m->ID );
						$m_img   = ! empty( $m_imgs ) ? $m_imgs[0] : '';
						$m_brand = trim( (string) get_post_meta( $m->ID, '_guru_reward_brand', true ) );
						$m_pts   = max( 1, (int) get_post_meta( $m->ID, '_guru_reward_points', true ) );
						$m_url   = add_query_arg( 'reward_id', $m->ID, $portal_url );
						?>
						<a href="<?php echo esc_url( $m_url ); ?>" class="guru-rd-more-card">
							<div class="guru-rd-more-img">
								<?php if ( $m_img ) : ?>
									<img src="<?php echo esc_url( $m_img ); ?>" alt="<?php echo esc_attr( $m->post_title ); ?>" />
								<?php endif; ?>
							</div>
							<div style="font-size:10px; font-weight:600; letter-spacing:0.12em; text-transform:uppercase; color:#64748b; margin-bottom:3px;"><?php echo esc_html( strtoupper( $m_brand ) ); ?></div>
							<div style="font-size:16px; font-weight:500; color:#0f172a; margin-bottom:4px;"><?php echo esc_html( $m->post_title ); ?></div>
							<div style="font-size:15px; color:#0f172a;"><?php echo number_format( $m_pts ); ?> points</div>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<script>
		(function(){
			var mainPhoto = document.getElementById('guru-rd-main-photo');
			document.querySelectorAll('.guru-rd-thumb').forEach(function(th){
				th.addEventListener('click', function(){
					document.querySelectorAll('.guru-rd-thumb').forEach(function(t){ t.classList.remove('is-active'); });
					th.classList.add('is-active');
					if(mainPhoto && th.dataset.src) mainPhoto.src = th.dataset.src;
				});
			});
			document.querySelectorAll('.guru-rd-swatch').forEach(function(sw){
				sw.addEventListener('click', function(){
					document.querySelectorAll('.guru-rd-swatch').forEach(function(s){ s.classList.remove('is-active'); });
					sw.classList.add('is-active');
					var lbl = document.getElementById('guru-rd-colour-label');
					var sp = document.getElementById('guru-rd-spec-colour');
					var rl = document.getElementById('guru-rd-redeem-link');
					if(lbl) lbl.textContent = sw.dataset.name;
					if(sp) sp.textContent = sw.dataset.name;
					if(rl){
						var u = new URL(rl.href, window.location.origin);
						u.searchParams.set('colour', sw.dataset.name);
						rl.href = u.toString();
					}
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renders the "Confirm your reward" checkout/redemption page (?confirm_reward=...).
	 *
	 * @param int   $reward_id    Reward ID.
	 * @param bool  $is_logged_in Logged in flag.
	 * @param int   $user_id      User ID.
	 * @param array $status       Member status.
	 * @param int   $points       User Guru Points balance.
	 * @return string
	 */
	private static function render_confirm_reward_page( $reward_id, $is_logged_in, $user_id, $status, $points ) {
		$portal_url = self::get_portal_url();
		if ( ! $is_logged_in || ! $status['valid'] ) {
			return '<div class="guru-rewards-portal" style="max-width:720px;margin:40px auto;padding:24px;text-align:center;">'
				. '<p>Seeker + membership is required to redeem rewards.</p>'
				. '<a href="' . esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ) . '" class="guru-rwd-btn-navy" style="display:inline-block;width:auto;padding:12px 24px;">JOIN SEEKER +</a>'
				. '</div>';
		}

		$r          = get_post( $reward_id );
		$pts_req    = max( 1, (int) get_post_meta( $reward_id, '_guru_reward_points', true ) );
		$stock      = (int) get_post_meta( $reward_id, '_guru_reward_stock', true );
		$is_unlim   = ( $stock <= 0 );
		$images     = self::get_reward_images( $reward_id );
		$img_url    = ! empty( $images ) ? $images[0] : '';
		$brand      = trim( (string) get_post_meta( $reward_id, '_guru_reward_brand', true ) );
		$colour     = isset( $_GET['colour'] ) ? sanitize_text_field( wp_unslash( $_GET['colour'] ) ) : '';
		$bal_after  = max( 0, $points - $pts_req );
		$can_buy    = ( ( $is_unlim || $stock > 0 ) && $points >= $pts_req );

		$user       = wp_get_current_user();
		$def_name   = trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name;
		$def_addr   = (string) get_user_meta( $user_id, 'billing_address_1', true );
		$def_city   = (string) get_user_meta( $user_id, 'billing_city', true );
		$def_ctry   = (string) ( get_user_meta( $user_id, '_guru_country', true ) ?: get_user_meta( $user_id, 'billing_country', true ) );
		$def_phone  = (string) ( get_user_meta( $user_id, '_guru_phone_whatsapp', true ) ?: get_user_meta( $user_id, 'billing_phone', true ) );

		ob_start();
		?>
		<style id="guru-confirm-reward-css">
			.guru-cr-wrap { max-width: 1080px; margin: 34px auto 60px; padding: 0 20px; }
			.guru-cr-back { display: inline-block; font-size: 12px; color: #64748b; text-decoration: none; margin-bottom: 14px; }
			.guru-cr-back:hover { color: #13266E; }
			.guru-cr-grid { display: grid; grid-template-columns: 1.35fr 1fr; gap: 44px; align-items: start; }
			.guru-cr-title { margin: 0 0 22px; font-size: 32px; font-weight: 400; color: #0f172a; line-height: 1.2; }
			.guru-cr-card { border: 1px solid #cbd5e1; background: #ffffff; padding: 18px; display: flex; align-items: center; gap: 18px; margin-bottom: 28px; }
			.guru-cr-thumb { width: 88px; height: 88px; background: #f1f5f9; flex-shrink: 0; overflow: hidden; display: flex; align-items: center; justify-content: center; }
			.guru-cr-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
			.guru-cr-brand { font-size: 10px; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: #64748b; margin-bottom: 4px; }
			.guru-cr-name { font-size: 18px; font-weight: 500; color: #0f172a; margin-bottom: 4px; }
			.guru-cr-pts { font-size: 14px; color: #475569; }
			.guru-cr-subhead { margin: 0 0 18px; font-size: 20px; font-weight: 400; color: #0f172a; }
			.guru-cr-field { margin-bottom: 18px; }
			.guru-cr-field label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: #64748b; margin-bottom: 4px; }
			.guru-cr-field input { width: 100%; border: none; border-bottom: 1px solid #94a3b8; padding: 8px 0; font-size: 14px; color: #0f172a; background: transparent; outline: none; border-radius: 0; }
			.guru-cr-field input::placeholder { color: #94a3b8 !important; opacity: 0.65 !important; }
			.guru-cr-field input:focus { border-bottom-color: #13266E; }
			.guru-cr-two { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
			.guru-cr-box { border: 1px solid #13266E; background: #ffffff; padding: 26px 24px; }
			.guru-cr-row { display: flex; justify-content: space-between; align-items: center; padding: 11px 0; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #475569; }
			.guru-cr-row strong { color: #0f172a; font-weight: 500; }
			.guru-cr-row.is-total { border-bottom: none; padding-top: 14px; font-size: 15px; color: #0f172a; }
			.guru-cr-row.is-total strong { font-size: 16px; font-weight: 600; }
			.guru-cr-terms { display: flex; align-items: center; gap: 10px; font-size: 12px; color: #475569; margin: 18px 0 16px; cursor: pointer; }
			.guru-cr-terms input[type="checkbox"] { width: 16px !important; height: 16px !important; margin: 0; accent-color: #13266E; }
			.guru-cr-submit { width: 100%; padding: 13px 16px; background: #13266E !important; color: #ffffff !important; border: none; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; cursor: pointer; border-radius: 0; }
			.guru-cr-submit:hover,
			.guru-cr-submit:focus,
			.guru-cr-submit:active { background: #0d1b4f !important; color: #ffffff !important; }
			.guru-cr-submit:disabled { background: #94a3b8; cursor: not-allowed; }
			.guru-cr-note { font-size: 11px; color: #64748b; line-height: 1.5; margin: 14px 0 0; }
			@media (max-width: 860px) { .guru-cr-grid { grid-template-columns: 1fr; gap: 28px; } .guru-cr-two { grid-template-columns: 1fr; gap: 0; } }
		</style>

		<div class="guru-cr-wrap">
			<a href="<?php echo esc_url( $portal_url ); ?>" class="guru-cr-back">&larr; Back to rewards</a>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="guru_redeem_reward" />
				<input type="hidden" name="reward_id" value="<?php echo (int) $reward_id; ?>" />
				<input type="hidden" name="selected_colour" value="<?php echo esc_attr( $colour ); ?>" />
				<?php wp_nonce_field( 'guru_redeem_reward_' . $reward_id ); ?>

				<div class="guru-cr-grid">
					<div>
						<h1 class="guru-cr-title">Confirm your reward</h1>

						<div class="guru-cr-card">
							<div class="guru-cr-thumb">
								<?php if ( $img_url ) : ?>
									<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $r->post_title ); ?>" />
								<?php endif; ?>
							</div>
							<div>
								<?php if ( '' !== $brand ) : ?>
									<div class="guru-cr-brand"><?php echo esc_html( strtoupper( $brand ) ); ?></div>
								<?php endif; ?>
								<div class="guru-cr-name"><?php echo esc_html( $r->post_title ); ?><?php echo '' !== $colour ? ' (' . esc_html( $colour ) . ')' : ''; ?></div>
								<div class="guru-cr-pts"><?php echo number_format( $pts_req ); ?> points</div>
							</div>
						</div>

						<h2 class="guru-cr-subhead">Delivery details</h2>
						<div class="guru-cr-field">
							<label>FULL NAME</label>
							<input type="text" name="delivery_name" required placeholder="Name" value="<?php echo esc_attr( $def_name ); ?>" />
						</div>
						<div class="guru-cr-field">
							<label>ADDRESS</label>
							<input type="text" name="delivery_address" required placeholder="Street address" value="<?php echo esc_attr( $def_addr ); ?>" />
						</div>
						<div class="guru-cr-two">
							<div class="guru-cr-field">
								<label>CITY</label>
								<input type="text" name="delivery_city" required placeholder="City" value="<?php echo esc_attr( $def_city ); ?>" />
							</div>
							<div class="guru-cr-field">
								<label>COUNTRY</label>
								<input type="text" name="delivery_country" required placeholder="Country" value="<?php echo esc_attr( $def_ctry ); ?>" />
							</div>
						</div>
						<div class="guru-cr-field">
							<label>PHONE</label>
							<input type="text" name="delivery_phone" required placeholder="Phone number" value="<?php echo esc_attr( $def_phone ); ?>" />
						</div>
					</div>

					<div>
						<div class="guru-cr-box">
							<h2 class="guru-cr-subhead">Your redemption</h2>
							<div class="guru-cr-row">
								<span>Reward</span>
								<strong><?php echo esc_html( $r->post_title ); ?></strong>
							</div>
							<div class="guru-cr-row">
								<span>Points used</span>
								<strong><?php echo number_format( $pts_req ); ?></strong>
							</div>
							<div class="guru-cr-row">
								<span>Your balance now</span>
								<strong><?php echo number_format( $points ); ?></strong>
							</div>
							<div class="guru-cr-row is-total">
								<span>Balance after</span>
								<strong><?php echo number_format( $bal_after ); ?></strong>
							</div>

							<label class="guru-cr-terms">
								<input type="checkbox" name="agree_rewards_terms" value="1" required />
								<span>I agree to the rewards terms.</span>
							</label>

							<button type="submit" class="guru-cr-submit" <?php disabled( ! $can_buy ); ?>>
								<?php echo $can_buy ? 'CONFIRM REDEMPTION' : number_format( max( 0, $pts_req - $points ) ) . ' MORE POINTS REQUIRED'; ?>
							</button>

							<p class="guru-cr-note">Your points are deducted when you confirm, and the piece is reserved for you.</p>
						</div>
					</div>
				</div>
			</form>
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
		$delivery = array(
			'name'    => isset( $_POST['delivery_name'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_name'] ) ) : '',
			'address' => isset( $_POST['delivery_address'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_address'] ) ) : '',
			'city'    => isset( $_POST['delivery_city'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_city'] ) ) : '',
			'country' => isset( $_POST['delivery_country'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_country'] ) ) : '',
			'phone'   => isset( $_POST['delivery_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_phone'] ) ) : '',
			'colour'  => isset( $_POST['selected_colour'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_colour'] ) ) : '',
		);
		update_option( 'guru_redemption_meta_' . $ref, $delivery, false );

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
		add_submenu_page(
			'guru-engine-subscribers',
			'Reward Orders',
			'Reward Orders',
			'manage_options',
			'guru-engine-reward-orders',
			array( __CLASS__, 'render_reward_orders_admin_page' )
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
					<input type="text" name="title" required style="width:100%;" placeholder="e.g. Cabin luggage" value="<?php echo $edit_reward ? esc_attr( $edit_reward->post_title ) : ''; ?>" />
				</div>

				<div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Brand</label>
						<input type="text" name="brand" style="width:100%;" placeholder="e.g. RIMOWA" value="<?php echo $edit_reward ? esc_attr( (string) get_post_meta( $edit_reward->ID, '_guru_reward_brand', true ) ) : ''; ?>" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Category</label>
						<input type="text" name="category" style="width:100%;" placeholder="e.g. Luggage" value="<?php echo $edit_reward ? esc_attr( (string) get_post_meta( $edit_reward->ID, '_guru_reward_category', true ) ) : ''; ?>" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Type</label>
						<input type="text" name="reward_type" style="width:100%;" placeholder="e.g. Cabin luggage" value="<?php echo $edit_reward ? esc_attr( (string) get_post_meta( $edit_reward->ID, '_guru_reward_type', true ) ) : ''; ?>" />
					</div>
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

				<div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; align-items:start;">
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Reference Code</label>
						<input type="text" name="reference_code" style="width:100%;" placeholder="e.g. 92653004" value="<?php echo $edit_reward ? esc_attr( (string) get_post_meta( $edit_reward->ID, '_guru_reward_reference', true ) ) : ''; ?>" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Colours</label>
						<?php
						$raw_cols  = $edit_reward ? trim( (string) get_post_meta( $edit_reward->ID, '_guru_reward_colours', true ) ) : '';
						$col_items = array();
						if ( '' !== $raw_cols ) {
							foreach ( explode( ',', $raw_cols ) as $part ) {
								$p = array_map( 'trim', explode( ':', $part ) );
								if ( ! empty( $p[0] ) ) {
									$col_items[] = array( 'name' => $p[0], 'hex' => ! empty( $p[1] ) ? $p[1] : '#13266E' );
								}
							}
						}
						?>
						<div id="guru-reward-colours-list" style="display:grid; gap:6px; margin-bottom:8px;">
							<?php foreach ( $col_items as $ci ) : ?>
								<div class="guru-rwd-col-row" style="display:flex; gap:6px; align-items:center;">
									<input type="text" name="colour_names[]" value="<?php echo esc_attr( $ci['name'] ); ?>" placeholder="Colour name (e.g. Silver)" style="flex:1;" />
									<input type="color" name="colour_hexes[]" value="<?php echo esc_attr( $ci['hex'] ); ?>" style="width:42px; height:32px; padding:2px; cursor:pointer;" />
									<button type="button" class="button button-small" onclick="this.parentNode.remove();">&times;</button>
								</div>
							<?php endforeach; ?>
						</div>
						<button type="button" class="button" id="guru-reward-add-colour-btn">+ Add Colour</button>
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
				$('#guru-reward-add-colour-btn').on('click', function(){
					var row = $('<div class="guru-rwd-col-row" style="display:flex; gap:6px; align-items:center;"></div>');
					row.append('<input type="text" name="colour_names[]" placeholder="Colour name (e.g. Silver)" style="flex:1;" />');
					row.append('<input type="color" name="colour_hexes[]" value="#13266E" style="width:42px; height:32px; padding:2px; cursor:pointer;" />');
					row.append($('<button type="button" class="button button-small">&times;</button>').on('click', function(){ row.remove(); }));
					$('#guru-reward-colours-list').append(row);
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
		</div>
		<?php
	}

	/**
	 * Renders WP Admin > Guru Engine > Reward Orders page with full delivery & member details.
	 */
	public static function render_reward_orders_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table       = self::table_name();
		$redemptions = $wpdb->get_results(
			"SELECT r.*, u.display_name, u.user_email
			FROM {$table} r
			LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
			ORDER BY r.id DESC
			LIMIT 200"
		);
		?>
		<div class="wrap">
			<h1>Guru Rewards Store &mdash; Orders (<?php echo count( $redemptions ); ?>)</h1>
			<p>All member reward redemptions and delivery details. <a href="<?php echo esc_url( admin_url( 'admin.php?page=guru-engine-rewards-store' ) ); ?>">&larr; Back to Rewards Store Catalog</a></p>

			<table class="widefat striped" style="margin-top:16px;">
				<thead>
					<tr>
						<th>Reference</th>
						<th>Member</th>
						<th>Reward &amp; Colour</th>
						<th>Points Spent</th>
						<th>Delivery Details</th>
						<th>Date</th>
						<th>Status</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $redemptions ) ) : ?>
						<tr><td colspan="8">No reward orders recorded yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $redemptions as $red ) : ?>
							<?php
							$meta = get_option( 'guru_redemption_meta_' . $red->reference_code, array() );
							$meta = is_array( $meta ) ? $meta : array();
							?>
							<tr>
								<td><code><?php echo esc_html( $red->reference_code ); ?></code></td>
								<td>
									<strong><?php echo esc_html( $red->display_name ? $red->display_name : 'User #' . (int) $red->user_id ); ?></strong>
									<?php if ( ! empty( $red->user_email ) ) : ?>
										<div style="font-size:12px; color:#64748b;"><?php echo esc_html( $red->user_email ); ?></div>
									<?php endif; ?>
								</td>
								<td>
									<strong><?php echo esc_html( $red->reward_title ); ?></strong>
									<?php if ( ! empty( $meta['colour'] ) ) : ?>
										<div style="font-size:12px; color:#475569;">Colour: <?php echo esc_html( $meta['colour'] ); ?></div>
									<?php endif; ?>
								</td>
								<td><?php echo number_format( (int) $red->points_spent ); ?> pts</td>
								<td style="font-size:12px; line-height:1.5;">
									<?php if ( ! empty( $meta['name'] ) || ! empty( $meta['address'] ) || ! empty( $meta['phone'] ) ) : ?>
										<?php if ( ! empty( $meta['name'] ) ) : ?><div><strong>Name:</strong> <?php echo esc_html( $meta['name'] ); ?></div><?php endif; ?>
										<?php if ( ! empty( $meta['address'] ) ) : ?><div><strong>Address:</strong> <?php echo esc_html( $meta['address'] ); ?></div><?php endif; ?>
										<?php if ( ! empty( $meta['city'] ) || ! empty( $meta['country'] ) ) : ?><div><strong>Location:</strong> <?php echo esc_html( trim( ( $meta['city'] ?? '' ) . ', ' . ( $meta['country'] ?? '' ), ', ' ) ); ?></div><?php endif; ?>
										<?php if ( ! empty( $meta['phone'] ) ) : ?><div><strong>Phone:</strong> <?php echo esc_html( $meta['phone'] ); ?></div><?php endif; ?>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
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
		$brand  = isset( $_POST['brand'] ) ? sanitize_text_field( wp_unslash( $_POST['brand'] ) ) : '';
		$cat    = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		$rtype  = isset( $_POST['reward_type'] ) ? sanitize_text_field( wp_unslash( $_POST['reward_type'] ) ) : '';
		$desc   = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$imgs   = isset( $_POST['image_urls'] ) ? array_values( array_filter( array_map( 'esc_url_raw', (array) wp_unslash( $_POST['image_urls'] ) ) ) ) : array();
		if ( empty( $imgs ) && ! empty( $_POST['image_url'] ) ) {
			$imgs = array( esc_url_raw( wp_unslash( $_POST['image_url'] ) ) );
		}
		$img    = ! empty( $imgs ) ? $imgs[0] : '';
		$pts    = isset( $_POST['points_required'] ) ? max( 1, absint( $_POST['points_required'] ) ) : 100;
		$stock  = isset( $_POST['stock'] ) ? max( 0, absint( $_POST['stock'] ) ) : 0;
		$limit  = isset( $_POST['limit_per_user'] ) ? max( 0, absint( $_POST['limit_per_user'] ) ) : 0;
		$ref    = isset( $_POST['reference_code'] ) ? sanitize_text_field( wp_unslash( $_POST['reference_code'] ) ) : '';
		$cols   = self::parse_colour_inputs_from_post();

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
				update_post_meta( $pid, '_guru_reward_brand', $brand );
				update_post_meta( $pid, '_guru_reward_category', $cat );
				update_post_meta( $pid, '_guru_reward_type', $rtype );
				update_post_meta( $pid, '_guru_reward_reference', $ref );
				update_post_meta( $pid, '_guru_reward_colours', $cols );
				update_post_meta( $pid, '_guru_reward_images', $imgs );
				update_post_meta( $pid, '_guru_reward_image', $img );
				update_post_meta( $pid, '_guru_reward_points', $pts );
				update_post_meta( $pid, '_guru_reward_stock', $stock );
				update_post_meta( $pid, '_guru_reward_initial_stock', $stock );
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
		$brand     = isset( $_POST['brand'] ) ? sanitize_text_field( wp_unslash( $_POST['brand'] ) ) : '';
		$cat       = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		$rtype     = isset( $_POST['reward_type'] ) ? sanitize_text_field( wp_unslash( $_POST['reward_type'] ) ) : '';
		$desc      = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$imgs      = isset( $_POST['image_urls'] ) ? array_values( array_filter( array_map( 'esc_url_raw', (array) wp_unslash( $_POST['image_urls'] ) ) ) ) : array();
		if ( empty( $imgs ) && ! empty( $_POST['image_url'] ) ) {
			$imgs = array( esc_url_raw( wp_unslash( $_POST['image_url'] ) ) );
		}
		$img       = ! empty( $imgs ) ? $imgs[0] : '';
		$pts       = isset( $_POST['points_required'] ) ? max( 1, absint( $_POST['points_required'] ) ) : 100;
		$stock     = isset( $_POST['stock'] ) ? max( 0, absint( $_POST['stock'] ) ) : 0;
		$limit     = isset( $_POST['limit_per_user'] ) ? max( 0, absint( $_POST['limit_per_user'] ) ) : 0;
		$ref       = isset( $_POST['reference_code'] ) ? sanitize_text_field( wp_unslash( $_POST['reference_code'] ) ) : '';
		$cols      = self::parse_colour_inputs_from_post();

		if ( $reward_id > 0 && 'guru_reward' === get_post_type( $reward_id ) && $title ) {
			wp_update_post(
				array(
					'ID'           => $reward_id,
					'post_title'   => $title,
					'post_content' => $desc,
				)
			);
			update_post_meta( $reward_id, '_guru_reward_brand', $brand );
			update_post_meta( $reward_id, '_guru_reward_category', $cat );
			update_post_meta( $reward_id, '_guru_reward_type', $rtype );
			update_post_meta( $reward_id, '_guru_reward_reference', $ref );
			update_post_meta( $reward_id, '_guru_reward_colours', $cols );
			update_post_meta( $reward_id, '_guru_reward_images', $imgs );
			update_post_meta( $reward_id, '_guru_reward_image', $img );
			update_post_meta( $reward_id, '_guru_reward_points', $pts );
			update_post_meta( $reward_id, '_guru_reward_stock', $stock );
			update_post_meta( $reward_id, '_guru_reward_initial_stock', $stock );
			update_post_meta( $reward_id, '_guru_reward_limit_per_user', $limit );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-rewards-store' ) );
		exit;
	}

	/**
	 * Parses colour_names[] and colour_hexes[] POST arrays into "Name:#hex, ..." string.
	 *
	 * @return string
	 */
	private static function parse_colour_inputs_from_post() {
		$names = isset( $_POST['colour_names'] ) ? (array) wp_unslash( $_POST['colour_names'] ) : array();
		$hexes = isset( $_POST['colour_hexes'] ) ? (array) wp_unslash( $_POST['colour_hexes'] ) : array();
		$pairs = array();
		foreach ( $names as $i => $raw_name ) {
			$name = sanitize_text_field( $raw_name );
			if ( '' === $name ) {
				continue;
			}
			$hex     = isset( $hexes[ $i ] ) ? sanitize_hex_color( $hexes[ $i ] ) : '#13266E';
			$pairs[] = $name . ':' . ( $hex ? $hex : '#13266E' );
		}
		return implode( ', ', $pairs );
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

		wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-reward-orders' ) );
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
