<?php
/**
 * Guru Engine Frontend: /verify/ QR Endpoint, Single Listing Offers Tab & Digital Member Card.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Frontend {

	/**
	 * Registers frontend hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( __CLASS__, 'handle_verify_route' ), 1 );
		add_shortcode( 'guru_listing_offers', array( __CLASS__, 'render_listing_offers_shortcode' ) );
		add_shortcode( 'guru_member_card', array( __CLASS__, 'render_member_card_shortcode' ) );
	}

	/**
	 * Enqueues Guru Engine CSS & JS on frontend pages.
	 */
	public static function enqueue_assets() {
		$plugin_file = dirname( __DIR__ ) . '/thecaribbean-button-colors.php';
		$css_rel     = 'assets/css/guru-engine.css';
		$js_rel      = 'assets/js/guru-engine.js';

		$css_ver = file_exists( dirname( __DIR__ ) . '/' . $css_rel ) ? (string) filemtime( dirname( __DIR__ ) . '/' . $css_rel ) : '1.0.0';
		$js_ver  = file_exists( dirname( __DIR__ ) . '/' . $js_rel ) ? (string) filemtime( dirname( __DIR__ ) . '/' . $js_rel ) : '1.0.0';

		wp_enqueue_style( 'guru-engine-css', plugin_dir_url( $plugin_file ) . $css_rel, array(), $css_ver );
		wp_enqueue_script( 'guru-engine-js', plugin_dir_url( $plugin_file ) . $js_rel, array(), $js_ver, true );
		wp_localize_script(
			'guru-engine-js',
			'GuruEngineConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( 'guru/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Injects the Vouchers & Offers tab into My Listing single_page_options array.
	 *
	 * @param array $options Unserialized single_page_options.
	 * @return array
	 */
	public static function inject_vouchers_tab( $options ) {
		if ( ! is_array( $options ) || empty( $options['menu_items'] ) || ! is_array( $options['menu_items'] ) ) {
			return $options;
		}

		foreach ( $options['menu_items'] as $item ) {
			if ( isset( $item['slug'] ) && 'coupon' === $item['slug'] ) {
				return $options;
			}
		}

		$coupon_tab = array(
			'page'     => 'custom',
			'label'    => 'Keys',
			'slug'     => 'coupon',
			'template' => 'full-width',
			'layout'   => array(
				array(
					'type'    => 'raw',
					'title'   => 'Seeker + Keys &amp; Privileges',
					'icon'    => 'mi vpn_key',
					'content' => '[guru_listing_offers]',
				),
			),
		);

		$menu_items = array_values( $options['menu_items'] );
		array_splice( $menu_items, 2, 0, array( $coupon_tab ) );
		$options['menu_items'] = $menu_items;

		return $options;
	}

	/**
	 * Handles requests to /verify/?card=CG-XXXXXX.
	 */
	public static function handle_verify_route() {
		$req_uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$req_path = trim( (string) wp_parse_url( $req_uri, PHP_URL_PATH ), '/' );
		$base     = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$rel_path = $base && 0 === strpos( $req_path, $base ) ? trim( substr( $req_path, strlen( $base ) ), '/' ) : $req_path;

		if ( 'verify' !== $rel_path ) {
			return;
		}

		status_header( 200 );
		nocache_headers();

		$card_code  = isset( $_GET['card'] ) ? sanitize_text_field( wp_unslash( $_GET['card'] ) ) : '';
		$pre_lid    = isset( $_GET['listing_id'] ) ? absint( $_GET['listing_id'] ) : 0;
		$user       = Guru_Engine_DB::get_user_by_card_code( $card_code );
		$status     = $user ? Guru_Engine_DB::get_member_status( $user->ID ) : array(
			'valid'  => false,
			'reason' => empty( $card_code ) ? 'No Explorer+ Card Code provided.' : 'Invalid Explorer+ Card Code.',
		);

		$venues = array();
		if ( $status['valid'] ) {
			$listing_ids = get_posts(
				array(
					'post_type'      => 'job_listing',
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'     => '_guru_merchant_pin',
							'compare' => 'EXISTS',
						),
					),
				)
			);
			foreach ( $listing_ids as $lid ) {
				$venues[ $lid ] = Guru_Engine_DB::get_listing_offers( $lid );
			}
		}

		$plugin_file = dirname( __DIR__ ) . '/thecaribbean-button-colors.php';
		$css_url     = plugin_dir_url( $plugin_file ) . 'assets/css/guru-engine.css?ver=' . time();
		$js_url      = plugin_dir_url( $plugin_file ) . 'assets/js/guru-engine.js?ver=' . time();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Seeker + Card Verification &mdash; <?php bloginfo( 'name' ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( $css_url ); ?>" />
</head>
<body class="guru-verify-body">
	<div class="guru-verify-wrap">
		<div class="guru-verify-brand">
			<strong>The Caribbean Guru</strong> &bull; Seeker + Verification
		</div>

		<?php if ( ! $status['valid'] ) : ?>
			<div class="guru-card guru-card-red">
				<div class="guru-status-badge guru-badge-red">LOCKOUT &bull; INACTIVE</div>
				<h1><?php echo esc_html( $status['reason'] ); ?></h1>
				<?php if ( ! empty( $card_code ) ) : ?>
					<p class="guru-meta-line">Card ID: <code><?php echo esc_html( $card_code ); ?></code></p>
				<?php endif; ?>
				<p>Keys, Partner Privileges, and Guru Points cannot be redeemed with this card.</p>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="guru-btn guru-btn-outline">Return to The Caribbean Guru</a>
			</div>
		<?php else : ?>
			<?php
			$first_name = get_user_meta( $user->ID, 'first_name', true );
			if ( empty( $first_name ) ) {
				$first_name = $user->display_name;
			}
			$avatar_url = get_avatar_url( $user->ID, array( 'size' => 160 ) );
			?>
			<div class="guru-card guru-card-green">
				<div class="guru-status-badge guru-badge-green">SEEKER + ACTIVE</div>
				<div class="guru-member-header">
					<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $first_name ); ?>" class="guru-member-avatar" />
					<div>
						<h2><?php echo esc_html( $first_name ); ?></h2>
						<p class="guru-meta-line">Card ID: <strong><?php echo esc_html( $card_code ); ?></strong> &bull; Tier: <strong>Seeker +</strong></p>
					</div>
				</div>

				<?php if ( empty( $venues ) ) : ?>
					<div class="guru-alert guru-alert-warn">
						No merchant venues have a 4-digit Merchant PIN configured yet. Ask an administrator to set a Merchant PIN on a listing in WP Admin.
					</div>
				<?php else : ?>
					<form id="guru-verify-redeem-form" class="guru-redeem-form">
						<input type="hidden" name="card_code" value="<?php echo esc_attr( $card_code ); ?>" />
						<input type="hidden" name="redemption_method" value="qr_scan" />

						<div class="guru-field">
							<label for="guru_listing_id">Select Venue / Listing</label>
							<select id="guru_listing_id" name="listing_id" required>
								<?php foreach ( $venues as $lid => $v ) : ?>
									<option value="<?php echo (int) $lid; ?>" <?php selected( $pre_lid, $lid ); ?>>
										<?php echo esc_html( $v['listing_title'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="guru-field">
							<label>Select Offer</label>
							<div id="guru-offer-options" class="guru-offer-options"></div>
						</div>

						<div class="guru-field-row">
							<div class="guru-field">
								<label for="guru_currency">Transaction Currency</label>
								<select id="guru_currency" name="currency" required>
									<?php foreach ( Guru_Engine_DB::get_supported_currencies() as $code => $label ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="guru-field">
								<label for="guru_purchase_amount">Total Bill Amount</label>
								<input type="number" step="0.01" min="0.01" id="guru_purchase_amount" name="purchase_amount_usd" required placeholder="e.g. 270.00" />
							</div>
							<div class="guru-field">
								<label for="guru_merchant_pin">4-Digit Redemption PIN</label>
								<input type="password" maxlength="4" pattern="\d{4}" inputmode="numeric" id="guru_merchant_pin" name="merchant_pin" required placeholder="****" />
							</div>
						</div>

						<div id="guru-redeem-feedback" class="guru-feedback" style="display:none;"></div>
						<button type="submit" class="guru-btn guru-btn-primary">Verify PIN &amp; Complete Redemption</button>
					</form>
					<script>
						window.GuruEngineConfig = {
							restUrl: <?php echo wp_json_encode( esc_url_raw( rest_url( 'guru/v1/' ) ) ); ?>,
							nonce: <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>,
							venues: <?php echo wp_json_encode( $venues ); ?>
						};
					</script>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<script src="<?php echo esc_url( $js_url ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Renders [guru_listing_offers] inside the single listing Vouchers & Offers tab.
	 *
	 * @return string
	 */
	public static function render_listing_offers_shortcode() {
		$listing_id = get_the_ID();
		if ( ! $listing_id || 'job_listing' !== get_post_type( $listing_id ) ) {
			return '';
		}

		$offers       = Guru_Engine_DB::get_listing_offers( $listing_id );
		$venue_name   = get_the_title( $listing_id );
		$raw_tiers    = get_post_meta( $listing_id, '_guru_keys_tiers', true );
		$keys         = ! empty( $offers['keys'] ) && is_array( $offers['keys'] ) ? $offers['keys'] : array();
		$display_keys = ( is_array( $raw_tiers ) && ! empty( $raw_tiers ) ) ? $raw_tiers : $keys;
		$has_voucher  = ! empty( $keys );
		$has_partner  = ! empty( $offers['partner_privilege']['available'] );
		$is_logged_in = is_user_logged_in();
		$user_id      = get_current_user_id();
		$status       = $is_logged_in ? Guru_Engine_DB::get_member_status( $user_id ) : array( 'valid' => false );
		$card_code    = $is_logged_in ? (string) get_user_meta( $user_id, '_guru_card_code', true ) : '';
		$card_page_url = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'explorer-card' ) : home_url( '/my-account-2/explorer-card/' );
		$login_url     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();

		ob_start();
		?>
		<div class="guru-ed-wrap">
			<?php if ( $is_logged_in && $status['valid'] && ! empty( $card_code ) ) : ?>
				<?php $points_bal = (int) get_user_meta( $user_id, '_guru_points_balance', true ); ?>
				<div class="guru-ed-status-bar">
					<span class="guru-ed-badge-navy">Seeker+ Active</span>
					<a href="<?php echo esc_url( $card_page_url ); ?>" class="guru-ed-link-underlined">View My Blue Card</a>
				</div>

				<h2 class="guru-ed-title">Keys at <?php echo esc_html( $venue_name ); ?></h2>

				<div class="guru-ed-keys-grid" style="margin-top:20px;">
					<?php if ( ! empty( $display_keys ) ) : ?>
						<?php foreach ( $display_keys as $tier ) : ?>
							<?php
							$val = isset( $tier['value_usd'] ) ? (float) $tier['value_usd'] : 0;
							$qty = isset( $tier['qty'] ) ? (int) $tier['qty'] : 0;
							$depleted = ( $qty <= 0 );
							?>
							<div class="guru-ed-key-card <?php echo $depleted ? 'is-depleted' : ''; ?>">
								<div>
									<div class="guru-ed-key-top"><span>Key</span></div>
									<div class="guru-ed-key-val">US$<?php echo esc_html( number_format( $val, 0 ) ); ?></div>
									<div class="guru-ed-key-desc">Seeker+ exclusive privilege</div>
									<div class="guru-ed-key-avail"><?php echo (int) $qty; ?> Available</div>
								</div>
								<?php if ( $depleted ) : ?>
									<button type="button" class="guru-ed-btn-muted" disabled>Fully Redeemed</button>
								<?php else : ?>
									<button type="button" class="guru-ed-btn-navy guru-use-key-btn" data-key-value="<?php echo esc_attr( $val ); ?>">Use This Key</button>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					<?php else : ?>
						<div class="guru-ed-key-card">
							<div>
								<div class="guru-ed-key-top"><span>Key</span></div>
								<div class="guru-ed-key-val">Member Access</div>
								<div class="guru-ed-key-desc">Present your Seeker+ Blue Card to log your visit and earn Guru Points.</div>
							</div>
							<button type="button" class="guru-ed-btn-navy guru-use-key-btn" data-key-value="">Log Member Visit</button>
						</div>
					<?php endif; ?>
				</div>

				<div class="guru-ed-navy-banner" style="padding:24px 30px; margin-bottom:20px;">
					<div>
						<div class="guru-ed-eyebrow">Guru Points</div>
						<div style="font-size:36px; font-weight:400; color:#ffffff; line-height:1.1;"><?php echo esc_html( str_pad( (string) $points_bal, 2, '0', STR_PAD_LEFT ) ); ?></div>
					</div>
					<a href="<?php echo esc_url( class_exists( 'Guru_Engine_Rewards' ) ? Guru_Engine_Rewards::get_portal_url() : home_url( '/rewards/' ) ); ?>" class="guru-ed-btn-white">Browse Rewards</a>
				</div>

				<?php if ( $has_partner ) : ?>
					<div style="border:1px solid #cbd5e1; padding:18px 20px; margin-bottom:20px; background:#ffffff;">
						<div class="guru-ed-eyebrow">Partner Privilege</div>
						<div style="font-size:16px; color:#0f172a;"><?php echo esc_html( $offers['partner_privilege']['description'] ); ?></div>
					</div>
				<?php endif; ?>

				<?php if ( $offers['has_pin'] ) : ?>
					<div class="guru-device-redeem-box" style="margin-bottom:18px;">
						<form id="guru-device-redeem-form" class="guru-redeem-form" style="display:none; border:1px solid #cbd5e1; padding:20px; background:#ffffff;">
							<input type="hidden" name="card_code" value="<?php echo esc_attr( $card_code ); ?>" />
							<input type="hidden" name="listing_id" value="<?php echo (int) $listing_id; ?>" />
							<input type="hidden" name="redemption_method" value="member_device_pin" />

							<p class="guru-staff-note">Hand your device to venue staff to confirm the Key or privilege and enter their 4-digit Redemption PIN.</p>

							<div class="guru-field">
								<label>Select Key / Privilege</label>
								<div class="guru-offer-options">
									<?php if ( $has_voucher ) : ?>
										<?php foreach ( $keys as $idx => $key_tier ) : ?>
											<label class="guru-radio-card">
												<input type="radio" name="offer_type" value="guru_funded_voucher" data-key-value="<?php echo esc_attr( $key_tier['value_usd'] ); ?>" <?php checked( 0 === $idx ); ?> />
												<span><strong>Seeker + Key</strong> &mdash; US$<?php echo esc_html( number_format( (float) $key_tier['value_usd'], 2 ) ); ?></span>
											</label>
										<?php endforeach; ?>
									<?php endif; ?>
									<?php if ( $has_partner ) : ?>
										<label class="guru-radio-card">
											<input type="radio" name="offer_type" value="partner_perk" <?php checked( ! $has_voucher ); ?> />
											<span><strong>Partner Privilege</strong> &mdash; <?php echo esc_html( $offers['partner_privilege']['description'] ); ?></span>
										</label>
									<?php endif; ?>
									<label class="guru-radio-card">
										<input type="radio" name="offer_type" value="standard_purchase" <?php checked( ! $has_voucher && ! $has_partner ); ?> />
										<span><strong>Member Visit</strong> &mdash; Earn Guru Points</span>
									</label>
								</div>
							</div>

							<div class="guru-field-row">
								<div class="guru-field">
									<label for="guru_dev_currency">Currency</label>
									<select id="guru_dev_currency" name="currency" required>
										<?php foreach ( Guru_Engine_DB::get_supported_currencies() as $code => $label ) : ?>
											<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="guru-field">
									<label for="guru_dev_amount">Total Purchase Amount</label>
									<input type="number" step="0.01" min="0.01" id="guru_dev_amount" name="purchase_amount_usd" required placeholder="e.g. 270.00" />
								</div>
								<div class="guru-field">
									<label for="guru_dev_pin">4-Digit Redemption PIN</label>
									<input type="password" maxlength="4" pattern="\d{4}" inputmode="numeric" id="guru_dev_pin" name="merchant_pin" required placeholder="****" />
								</div>
							</div>

							<div id="guru-device-feedback" class="guru-feedback" style="display:none;"></div>
							<button type="submit" class="guru-ed-btn-navy" style="width:auto;">Authorize &amp; Redeem</button>
						</form>
					</div>
					<script>
					(function() {
						var form = document.getElementById('guru-device-redeem-form');
						document.querySelectorAll('.guru-use-key-btn').forEach(function(btn) {
							btn.addEventListener('click', function() {
								if (!form) return;
								form.style.display = 'block';
								var kv = btn.getAttribute('data-key-value');
								if (kv) {
									var targetRadio = form.querySelector('input[name="offer_type"][data-key-value="' + kv + '"]');
									if (targetRadio) targetRadio.checked = true;
								} else {
									var visitRadio = form.querySelector('input[name="offer_type"][value="standard_purchase"]');
									if (visitRadio) visitRadio.checked = true;
								}
								form.scrollIntoView({ behavior: 'smooth', block: 'center' });
							});
						});
					})();
					</script>
				<?php endif; ?>

				<p style="font-size:12px; color:#64748b; margin-top:10px;">
					To use a Key, show your Blue Card at <?php echo esc_html( $venue_name ); ?> and ask the team to scan it.
				</p>

			<?php else : ?>
				<div class="guru-ed-eyebrow">Exclusive to Seeker+</div>
				<h2 class="guru-ed-title">Keys at <?php echo esc_html( $venue_name ); ?></h2>
				<p class="guru-ed-sub">Keys are privileges reserved for Seeker+ members at hand-selected places.</p>

				<div class="guru-ed-keys-grid">
					<?php for ( $i = 0; $i < 3; $i++ ) : ?>
						<div class="guru-ed-key-card" style="min-height:140px;">
							<div>
								<div class="guru-ed-key-top">
									<span>Key</span>
									<span>&#128274;</span>
								</div>
								<div class="guru-ed-key-val" style="color:#64748b;">US$&bull;&bull;</div>
								<div class="guru-ed-key-desc">Curated Seeker+ member privilege</div>
							</div>
						</div>
					<?php endfor; ?>
				</div>

				<div class="guru-ed-navy-banner">
					<div>
						<div class="guru-ed-eyebrow">Seeker+ &middot; US$199 A Year</div>
						<h3>Unlock Keys and receive exclusive offers.</h3>
						<p>Seeker+ members receive Keys at hand-selected Guru Partners, earn Guru Points with every visit, and carry the Seeker+ Blue Card.</p>
					</div>
					<div style="text-align:center;">
						<a href="<?php echo esc_url( add_query_arg( 'guru_upgrade', '1', home_url( '/' ) ) ); ?>" class="guru-ed-btn-white">Join Seeker+</a>
						<div style="margin-top:10px;">
							<a href="<?php echo esc_url( $login_url ); ?>" style="color:#dbeafe; font-size:11px; text-decoration:underline;">Already a member? Sign in</a>
						</div>
					</div>
				</div>

				<div class="guru-ed-eyebrow">What You Receive</div>
				<div class="guru-ed-4col">
					<div><h5>Keys</h5><p>Exclusive privileges at hand-selected Guru Partners, each with a fixed dollar value.</p></div>
					<div><h5>Guru Points</h5><p>Earned with every verified visit, and redeemable for rewards.</p></div>
					<div><h5>The Blue Card</h5><p>Your membership card, physical and digital.</p></div>
					<div><h5>Messages</h5><p>Direct contact with Guru Partners.</p></div>
				</div>

				<div class="guru-ed-eyebrow">How It Works</div>
				<div class="guru-ed-4col">
					<div><div class="guru-ed-eyebrow">01</div><h5>Join</h5><p>Become a Seeker+ member online. Your digital Blue Card is ready in your dashboard.</p></div>
					<div><div class="guru-ed-eyebrow">02</div><h5>Show your card</h5><p>Present your Blue Card at a Guru Partner and ask the team to scan it.</p></div>
					<div><div class="guru-ed-eyebrow">03</div><h5>Use a Key</h5><p>Choose a Key on the listing and use it at the venue. Your Guru Points are added.</p></div>
					<div><div class="guru-ed-eyebrow">04</div><h5>Redeem</h5><p>Spend your Guru Points on rewards from the collection.</p></div>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renders [guru_member_card] digital QR card, points balance & redemption history.
	 *
	 * @return string
	 */
	public static function render_member_card_shortcode() {
		if ( ! is_user_logged_in() ) {
			return '<p>Please <a href="' . esc_url( wp_login_url() ) . '">log in</a> to view your Seeker + Blue Card &amp; Guru Points.</p>';
		}

		global $wpdb;
		$user_id    = get_current_user_id();
		$user       = wp_get_current_user();
		$status     = Guru_Engine_DB::get_member_status( $user_id );
		$card_code  = (string) get_user_meta( $user_id, '_guru_card_code', true );
		$points     = (int) get_user_meta( $user_id, '_guru_points_balance', true );
		$lifetime   = (int) get_user_meta( $user_id, '_guru_points_lifetime', true );
		$first_name = trim( (string) get_user_meta( $user_id, 'first_name', true ) );
		$last_name  = trim( (string) get_user_meta( $user_id, 'last_name', true ) );
		$full_name  = trim( $first_name . ' ' . $last_name );
		if ( '' === $full_name ) {
			$full_name = $user->display_name;
		}
		$verify_url = ! empty( $card_code ) ? home_url( '/verify/?card=' . rawurlencode( $card_code ) ) : '';

		$table = Guru_Engine_DB::table_name();
		$logs  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, p.post_title AS listing_title
				FROM {$table} r
				LEFT JOIN {$wpdb->posts} p ON p.ID = r.listing_post_id
				WHERE r.member_user_id = %d
				ORDER BY r.created_at DESC
				LIMIT 10",
				$user_id
			)
		);

		ob_start();
		$rewards_url = class_exists( 'Guru_Engine_Rewards' ) ? Guru_Engine_Rewards::get_portal_url() : home_url( '/rewards/' );
		?>
		<div class="guru-member-dashboard">
			<div class="guru-ed-bluecard-layout">
				<div>
					<div class="guru-digital-card guru-blue-card <?php echo $status['valid'] ? 'is-active' : 'is-inactive'; ?>"
						style="background: #13266E; color: #ffffff; border-radius: 0; padding: 28px; min-height: 265px; display:flex; flex-direction:column; justify-content:space-between;"
						data-display-name="<?php echo esc_attr( $user->display_name ); ?>"
						data-full-name="<?php echo esc_attr( $full_name ); ?>"
						data-card-number="<?php echo esc_attr( $card_code ?: 'Not Issued' ); ?>"
						data-points="<?php echo (int) $points; ?>">
						<div style="display:flex; justify-content:space-between; align-items:center;">
							<span style="font-size:11px; letter-spacing:0.14em; text-transform:uppercase; color:#dbeafe; font-weight:600;">Seeker+</span>
							<svg width="28" height="28" viewBox="0 0 28 28" fill="none" aria-hidden="true">
								<circle cx="14" cy="14" r="12.5" stroke="#ffffff" stroke-opacity="0.85" stroke-width="1.2"/>
								<polygon points="14,6 17,14 14,22 11,14" stroke="#ffffff" stroke-width="1.2" fill="none"/>
							</svg>
						</div>
						<div style="display:flex; justify-content:space-between; align-items:flex-end; gap:16px; margin-top:24px;">
							<div>
								<div style="font-size:20px; font-weight:400; color:#ffffff; margin-bottom:6px;"><?php echo esc_html( $full_name ); ?></div>
								<div style="font-size:11px; letter-spacing:0.12em; color:#bfdbfe; text-transform:uppercase;"><?php echo esc_html( $card_code ?: 'NOT ISSUED' ); ?></div>
								<?php if ( ! empty( $status['expiry'] ) ) : ?>
									<div style="font-size:11px; letter-spacing:0.08em; color:#93c5fd; margin-top:4px; text-transform:uppercase;">Valid Until <?php echo esc_html( gmdate( 'M j, Y', strtotime( $status['expiry'] ) ) ); ?></div>
								<?php endif; ?>
							</div>
							<?php if ( $status['valid'] && ! empty( $verify_url ) ) : ?>
								<div class="guru-dc-qr" style="background:#ffffff; padding:8px; border-radius:0;">
									<div class="guru-qr-box" data-qr-url="<?php echo esc_url( $verify_url ); ?>"></div>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( $status['valid'] && ! empty( $card_code ) ) : ?>
						<div class="guru-ed-wallet-row">
							<button type="button" class="guru-ed-wallet-btn is-disabled" title="Coming soon">Apple Wallet</button>
							<button type="button" class="guru-ed-wallet-btn is-disabled" title="Coming soon">Google Wallet</button>
							<button type="button" id="guru-download-blue-card" class="guru-ed-wallet-btn">Download Image</button>
						</div>
						<script>
						(function() {
							var btn = document.getElementById('guru-download-blue-card');
							if (!btn) return;
							btn.addEventListener('click', function() {
								var card = document.querySelector('.guru-blue-card');
								if (!card) return;
								var canvas = document.createElement('canvas');
								canvas.width = 900;
								canvas.height = 540;
								var ctx = canvas.getContext('2d');
								ctx.fillStyle = '#13266E';
								ctx.fillRect(0, 0, 900, 540);

								ctx.fillStyle = '#dbeafe';
								ctx.font = 'bold 20px Arial, sans-serif';
								ctx.fillText('SEEKER+', 48, 66);

								ctx.fillStyle = '#ffffff';
								ctx.font = '34px Arial, sans-serif';
								ctx.fillText(card.dataset.fullName || '', 48, 350);

								ctx.fillStyle = '#bfdbfe';
								ctx.font = 'bold 22px monospace';
								ctx.fillText(card.dataset.cardNumber || '', 48, 398);

								ctx.fillStyle = '#93c5fd';
								ctx.font = '18px Arial, sans-serif';
								ctx.fillText('GURU POINTS: ' + (card.dataset.points || '0'), 48, 456);

								var qrImg = card.querySelector('.guru-qr-box img');
								var qrCanvas = card.querySelector('.guru-qr-box canvas');
								ctx.fillStyle = '#ffffff';
								ctx.fillRect(620, 250, 220, 220);
								if (qrCanvas) {
									ctx.drawImage(qrCanvas, 635, 265, 190, 190);
								} else if (qrImg) {
									try { ctx.drawImage(qrImg, 635, 265, 190, 190); } catch (e) {}
								}

								var link = document.createElement('a');
								link.download = 'seeker-plus-blue-card-' + (card.dataset.cardNumber || 'card') + '.png';
								link.href = canvas.toDataURL('image/png');
								link.click();
							});
						})();
						</script>
					<?php endif; ?>
				</div>

				<div>
					<div class="guru-ed-eyebrow">Guru Points</div>
					<div style="font-size:52px; font-weight:400; color:#13266E; line-height:1.1; margin-bottom:6px;">
						<?php echo esc_html( str_pad( (string) $points, 2, '0', STR_PAD_LEFT ) ); ?>
					</div>
					<div style="font-size:13px; color:#64748b; margin-bottom:20px;">Your balance</div>
					<a href="<?php echo esc_url( $rewards_url ); ?>" class="guru-ed-btn-navy" style="width:auto; padding:12px 26px;">Browse Rewards</a>
				</div>
			</div>

			<h3 style="font-size:24px; font-weight:400; margin:20px 0 12px; color:#0f172a;">Activity</h3>
			<table class="shop_table shop_table_responsive">
				<thead>
					<tr>
						<th style="font-size:10px; letter-spacing:0.12em; text-transform:uppercase; color:#64748b;">Date</th>
						<th style="font-size:10px; letter-spacing:0.12em; text-transform:uppercase; color:#64748b;">Venue</th>
						<th style="font-size:10px; letter-spacing:0.12em; text-transform:uppercase; color:#64748b;">Activity</th>
						<th style="font-size:10px; letter-spacing:0.12em; text-transform:uppercase; color:#64748b; text-align:right;">Points</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr>
							<td colspan="4" style="color:#64748b; font-size:13px;">No activity recorded yet.</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $logs as $log ) : ?>
							<tr>
								<td><?php echo esc_html( gmdate( 'M j, Y', strtotime( $log->created_at ) ) ); ?></td>
								<td><?php echo esc_html( $log->listing_title ?: '#' . $log->listing_post_id ); ?></td>
								<td><?php echo ( 'guru_funded_voucher' === $log->offer_type ) ? 'Key used' : 'Purchase'; ?></td>
								<td style="text-align:right;"><?php echo (int) $log->points_awarded > 0 ? '+' . (int) $log->points_awarded : '&mdash;'; ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
		return ob_get_clean();
	}
}
