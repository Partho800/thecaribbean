<?php
/**
 * Guru Engine Admin: Listing Meta Box, User Profile Fields & Merchant Payouts Dashboard.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Admin {

	/**
	 * Registers admin hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_listing_meta_box' ) );
		add_action( 'save_post_job_listing', array( __CLASS__, 'save_listing_meta' ), 10, 2 );

		add_action( 'show_user_profile', array( __CLASS__, 'render_user_profile_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_user_profile_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user_profile_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_profile_fields' ) );

		add_filter( 'manage_users_columns', array( __CLASS__, 'add_users_columns' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'render_users_custom_column' ), 10, 3 );
		add_action( 'restrict_manage_users', array( __CLASS__, 'render_users_tier_filter' ) );
		add_action( 'pre_get_users', array( __CLASS__, 'filter_users_by_tier' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_user_profile_assets' ) );

		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
		add_action( 'admin_post_guru_export_payouts_csv', array( __CLASS__, 'handle_export_csv' ) );
		add_action( 'admin_post_guru_mark_batch_paid', array( __CLASS__, 'handle_mark_batch_paid' ) );
		add_action( 'admin_post_guru_admin_reply_message', array( __CLASS__, 'handle_admin_reply_message' ) );
		add_action( 'admin_post_guru_save_auth_image', array( __CLASS__, 'handle_save_auth_image' ) );
	}

	/**
	 * Adds the Guru Engine meta box to job_listing edit screens.
	 */
	public static function register_listing_meta_box() {
		add_meta_box(
			'guru_engine_listing_offers',
			__( 'Guru Engine — Keys, Pool & Redemption PIN', 'thecaribbean-addon' ),
			array( __CLASS__, 'render_listing_meta_box' ),
			'job_listing',
			'normal',
			'high'
		);
	}

	/**
	 * Renders simplified Keys management & Redemption PIN fields.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_listing_meta_box( $post ) {
		wp_nonce_field( 'guru_save_listing_meta', 'guru_listing_meta_nonce' );

		$has_pin      = ! empty( get_post_meta( $post->ID, '_guru_merchant_pin', true ) );
		$annual_fee   = (float) get_post_meta( $post->ID, '_guru_annual_fee_usd', true );
		$alloc_pct    = get_post_meta( $post->ID, '_guru_keys_allocation_pct', true );
		$alloc_pct    = ( '' !== $alloc_pct && is_numeric( $alloc_pct ) ) ? (float) $alloc_pct : 20.0;
		$pool_total   = (float) get_post_meta( $post->ID, '_guru_voucher_pool_total', true );
		if ( $pool_total <= 0 && $annual_fee > 0 ) {
			$pool_total = round( $annual_fee * ( $alloc_pct / 100 ), 2 );
		}
		$pool_remain  = get_post_meta( $post->ID, '_guru_voucher_pool_remaining', true );
		$pool_rem_num = ( '' !== $pool_remain && is_numeric( $pool_remain ) ) ? (float) $pool_remain : $pool_total;
		$redeemed_val = max( 0.0, round( $pool_total - $pool_rem_num, 2 ) );
		$min_spend    = get_post_meta( $post->ID, '_guru_voucher_min_spend', true );
		$partner_text = get_post_meta( $post->ID, '_guru_partner_privilege_text', true );

		$keys_tiers = get_post_meta( $post->ID, '_guru_keys_tiers', true );
		if ( ! is_array( $keys_tiers ) || empty( $keys_tiers ) ) {
			$legacy_unit = (float) get_post_meta( $post->ID, '_guru_voucher_unit_value', true );
			$keys_tiers  = $legacy_unit > 0
				? array( array( 'value_usd' => $legacy_unit, 'qty' => $pool_total > 0 ? max( 1, (int) floor( $pool_total / $legacy_unit ) ) : 1 ) )
				: array( array( 'value_usd' => '', 'qty' => '' ) );
		}
		?>
		<style>
			#guru_engine_listing_offers,
			#poststuff #guru_engine_listing_offers.postbox {
				width: 100%;
				max-width: 100%;
				box-sizing: border-box;
			}
			.guru-mb-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 14px; }
			.guru-mb-field label { display: block; font-weight: 600; font-size: 12px; margin-bottom: 4px; color: #1d2327; }
			.guru-mb-field input { width: 100%; box-sizing: border-box; }
			.guru-mb-badge { font-size: 11px; font-weight: 600; margin-left: 4px; }
			.guru-keys-summary { display: flex; flex-wrap: wrap; gap: 16px; background: #f6f7f7; border: 1px solid #dcdcde; padding: 10px 14px; margin-bottom: 14px; font-size: 13px; }
			.guru-keys-summary strong { color: #13266E; }
			.guru-keys-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
			.guru-keys-table th, .guru-keys-table td { padding: 8px; border: 1px solid #dcdcde; text-align: left; }
			.guru-keys-table th { background: #f6f7f7; font-size: 12px; }
			.guru-keys-over { color: #b32d2e; font-weight: 600; margin: 6px 0; display: none; }
		</style>
		<div class="guru-mb-grid">
			<div class="guru-mb-field">
				<label for="guru_merchant_pin">
					Redemption PIN (4-digit)
					<?php echo $has_pin ? '<span class="guru-mb-badge" style="color:#0a7d32;">(Set)</span>' : '<span class="guru-mb-badge" style="color:#b32d2e;">(Not set)</span>'; ?>
				</label>
				<input type="password" id="guru_merchant_pin" name="guru_merchant_pin" value="" maxlength="4" pattern="\d{4}" autocomplete="new-password" placeholder="<?php echo $has_pin ? '•••• (keep)' : 'e.g. 4921'; ?>" />
			</div>
			<div class="guru-mb-field">
				<label for="guru_annual_fee_usd">Annual Listing Fee (USD)</label>
				<input type="number" step="0.01" min="0" id="guru_annual_fee_usd" name="guru_annual_fee_usd" value="<?php echo esc_attr( $annual_fee ?: '' ); ?>" placeholder="1800" />
			</div>
			<div class="guru-mb-field">
				<label for="guru_keys_allocation_pct">Keys Allocation (%)</label>
				<input type="number" step="0.1" min="0" max="100" id="guru_keys_allocation_pct" name="guru_keys_allocation_pct" value="<?php echo esc_attr( $alloc_pct ); ?>" placeholder="20" />
			</div>
			<div class="guru-mb-field">
				<label for="guru_voucher_min_spend">Min Spend (USD, optional)</label>
				<input type="number" step="0.01" min="0" id="guru_voucher_min_spend" name="guru_voucher_min_spend" value="<?php echo esc_attr( $min_spend ); ?>" placeholder="0" />
			</div>
		</div>

		<div class="guru-keys-summary">
			<div>Keys Pool: <strong id="guru-sum-pool">US$<?php echo esc_html( number_format( $pool_total, 2 ) ); ?></strong></div>
			<div>Total Allocated: <strong id="guru-sum-alloc">US$0.00</strong> (<span id="guru-sum-qty">0</span> Keys)</div>
			<div>Unallocated Pool: <strong id="guru-sum-unalloc">US$0.00</strong></div>
			<div>Redeemed Value: <strong>US$<?php echo esc_html( number_format( $redeemed_val, 2 ) ); ?></strong></div>
			<div>Pool Remaining: <strong>US$<?php echo esc_html( number_format( $pool_rem_num, 2 ) ); ?></strong></div>
		</div>

		<p id="guru-keys-over-alert" class="guru-keys-over">Total allocated Keys value exceeds the Keys Pool. Reduce Key values or quantities before saving.</p>

		<table class="guru-keys-table" id="guru-keys-table">
			<thead>
				<tr>
					<th>Key Value (USD)</th>
					<th>Quantity</th>
					<th>Total Allocation (USD)</th>
					<th style="width:90px;">Action</th>
				</tr>
			</thead>
			<tbody id="guru-keys-tbody">
				<?php foreach ( $keys_tiers as $tier ) : ?>
					<tr class="guru-key-row">
						<td><input type="number" step="0.01" min="0" name="guru_key_value[]" class="guru-key-val" value="<?php echo esc_attr( $tier['value_usd'] ); ?>" placeholder="e.g. 50" /></td>
						<td><input type="number" step="1" min="0" name="guru_key_qty[]" class="guru-key-qty" value="<?php echo esc_attr( $tier['qty'] ); ?>" placeholder="e.g. 3" /></td>
						<td class="guru-key-subtotal">US$0.00</td>
						<td><button type="button" class="button guru-remove-key-row">Remove</button></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button" id="guru-add-key-row">+ Add Key</button></p>

		<div class="guru-mb-field" style="margin-top:12px;">
			<label for="guru_partner_privilege_text">Partner Privilege (Curated Member Experience)</label>
			<input type="text" id="guru_partner_privilege_text" name="guru_partner_privilege_text" value="<?php echo esc_attr( $partner_text ); ?>" placeholder="e.g. Complimentary welcome cocktail &amp; priority seating" />
		</div>

		<script>
		(function() {
			var feeInput = document.getElementById('guru_annual_fee_usd');
			var pctInput = document.getElementById('guru_keys_allocation_pct');
			var tbody = document.getElementById('guru-keys-tbody');
			var addBtn = document.getElementById('guru-add-key-row');
			var overAlert = document.getElementById('guru-keys-over-alert');
			var publishBtn = document.getElementById('publish');

			function recalc() {
				var fee = parseFloat(feeInput.value) || 0;
				var pct = parseFloat(pctInput.value) || 0;
				var pool = Math.round(fee * (pct / 100) * 100) / 100;
				var totalAlloc = 0;
				var totalQty = 0;

				tbody.querySelectorAll('.guru-key-row').forEach(function(row) {
					var val = parseFloat(row.querySelector('.guru-key-val').value) || 0;
					var qty = parseInt(row.querySelector('.guru-key-qty').value, 10) || 0;
					var sub = Math.round(val * qty * 100) / 100;
					totalAlloc += sub;
					totalQty += qty;
					row.querySelector('.guru-key-subtotal').textContent = 'US$' + sub.toFixed(2);
				});

				var unalloc = Math.round((pool - totalAlloc) * 100) / 100;
				document.getElementById('guru-sum-pool').textContent = 'US$' + pool.toFixed(2);
				document.getElementById('guru-sum-alloc').textContent = 'US$' + totalAlloc.toFixed(2);
				document.getElementById('guru-sum-qty').textContent = String(totalQty);
				document.getElementById('guru-sum-unalloc').textContent = 'US$' + unalloc.toFixed(2);

				var isOver = totalAlloc > pool + 0.001;
				overAlert.style.display = isOver ? 'block' : 'none';
				if (publishBtn) { publishBtn.disabled = isOver; }
			}

			if (addBtn) {
				addBtn.addEventListener('click', function() {
					var tr = document.createElement('tr');
					tr.className = 'guru-key-row';
					tr.innerHTML = '<td><input type="number" step="0.01" min="0" name="guru_key_value[]" class="guru-key-val" placeholder="e.g. 30" /></td>' +
						'<td><input type="number" step="1" min="0" name="guru_key_qty[]" class="guru-key-qty" placeholder="e.g. 4" /></td>' +
						'<td class="guru-key-subtotal">US$0.00</td>' +
						'<td><button type="button" class="button guru-remove-key-row">Remove</button></td>';
					tbody.appendChild(tr);
					recalc();
				});
			}

			tbody.addEventListener('click', function(e) {
				if (e.target && e.target.classList.contains('guru-remove-key-row')) {
					var rows = tbody.querySelectorAll('.guru-key-row');
					if (rows.length > 1) {
						e.target.closest('tr').remove();
					} else {
						e.target.closest('tr').querySelector('.guru-key-val').value = '';
						e.target.closest('tr').querySelector('.guru-key-qty').value = '';
					}
					recalc();
				}
			});

			[feeInput, pctInput, tbody].forEach(function(el) {
				if (el) el.addEventListener('input', recalc);
			});
			recalc();
		})();
		</script>
		<?php
	}

	/**
	 * Saves simplified Keys management & Redemption PIN meta (blocking over-allocation).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save_listing_meta( $post_id, $post ) {
		if ( ! isset( $_POST['guru_listing_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['guru_listing_meta_nonce'] ) ), 'guru_save_listing_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['guru_merchant_pin'] ) ) {
			$pin = preg_replace( '/\D/', '', wp_unslash( $_POST['guru_merchant_pin'] ) );
			if ( strlen( $pin ) === 4 ) {
				update_post_meta( $post_id, '_guru_merchant_pin', wp_hash_password( $pin ) );
				update_post_meta( $post_id, '_guru_merchant_pin_plain', $pin );
			}
		}

		$annual_fee = isset( $_POST['guru_annual_fee_usd'] ) ? max( 0.0, round( (float) $_POST['guru_annual_fee_usd'], 2 ) ) : 0.00;
		$alloc_pct  = isset( $_POST['guru_keys_allocation_pct'] ) ? min( 100.0, max( 0.0, round( (float) $_POST['guru_keys_allocation_pct'], 2 ) ) ) : 20.0;
		$pool_total = round( $annual_fee * ( $alloc_pct / 100 ), 2 );

		$prev_pool_total = (float) get_post_meta( $post_id, '_guru_voucher_pool_total', true );
		$prev_pool_rem   = get_post_meta( $post_id, '_guru_voucher_pool_remaining', true );

		update_post_meta( $post_id, '_guru_annual_fee_usd', number_format( $annual_fee, 2, '.', '' ) );
		update_post_meta( $post_id, '_guru_keys_allocation_pct', number_format( $alloc_pct, 2, '.', '' ) );
		update_post_meta( $post_id, '_guru_voucher_pool_total', number_format( $pool_total, 2, '.', '' ) );

		if ( '' === $prev_pool_rem || ( $pool_total > 0 && $prev_pool_total <= 0 ) ) {
			update_post_meta( $post_id, '_guru_voucher_pool_remaining', number_format( $pool_total, 2, '.', '' ) );
		}

		$vals       = isset( $_POST['guru_key_value'] ) && is_array( $_POST['guru_key_value'] ) ? array_map( 'floatval', wp_unslash( $_POST['guru_key_value'] ) ) : array();
		$qtys       = isset( $_POST['guru_key_qty'] ) && is_array( $_POST['guru_key_qty'] ) ? array_map( 'absint', wp_unslash( $_POST['guru_key_qty'] ) ) : array();
		$keys_tiers = array();
		$alloc_sum  = 0.0;

		foreach ( $vals as $idx => $val ) {
			$val = round( $val, 2 );
			$qty = isset( $qtys[ $idx ] ) ? $qtys[ $idx ] : 0;
			if ( $val > 0 && $qty > 0 ) {
				$row_sum = round( $val * $qty, 2 );
				if ( $alloc_sum + $row_sum <= $pool_total + 0.001 ) {
					$keys_tiers[] = array( 'value_usd' => $val, 'qty' => $qty );
					$alloc_sum   += $row_sum;
				}
			}
		}

		update_post_meta( $post_id, '_guru_keys_tiers', $keys_tiers );
		$first_unit = ! empty( $keys_tiers ) ? $keys_tiers[0]['value_usd'] : 0.0;
		update_post_meta( $post_id, '_guru_voucher_unit_value', number_format( $first_unit, 2, '.', '' ) );

		$min_spend = isset( $_POST['guru_voucher_min_spend'] ) ? round( (float) $_POST['guru_voucher_min_spend'], 2 ) : 0.00;
		update_post_meta( $post_id, '_guru_voucher_min_spend', number_format( max( 0, $min_spend ), 2, '.', '' ) );

		$partner_text = isset( $_POST['guru_partner_privilege_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['guru_partner_privilege_text'] ) ) : '';
		update_post_meta( $post_id, '_guru_partner_privilege_text', $partner_text );
	}

	/**
	 * Enqueues QR code library on WP User Profile edit screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_user_profile_assets( $hook ) {
		if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
			return;
		}
		$qr_rel = 'assets/js/jquery.qrcode.min.js';
		$qr_abs = dirname( __DIR__ ) . '/' . $qr_rel;
		if ( file_exists( $qr_abs ) ) {
			wp_enqueue_script(
				'guru-jquery-qrcode',
				plugins_url( $qr_rel, __DIR__ ),
				array( 'jquery' ),
				(string) filemtime( $qr_abs ),
				true
			);
		}
	}

	/**
	 * Adds Membership Status, Blue Card, Expiry, and Guru Points columns to Users -> All Users.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function add_users_columns( $columns ) {
		$columns['guru_membership'] = 'Membership Status';
		$columns['guru_blue_card']  = 'Blue Card';
		$columns['guru_expiry']     = 'Expiry';
		$columns['guru_points']     = 'Guru Points';
		return $columns;
	}

	/**
	 * Renders custom column values on Users -> All Users.
	 *
	 * @param string $output      Existing output.
	 * @param string $column_name Column key.
	 * @param int    $user_id     User ID.
	 * @return string
	 */
	public static function render_users_custom_column( $output, $column_name, $user_id ) {
		if ( 'guru_membership' === $column_name ) {
			$tier   = class_exists( 'Guru_Engine_Roles' ) ? Guru_Engine_Roles::get_user_tier( $user_id ) : '';
			$status = (string) get_user_meta( $user_id, '_guru_explorer_status', true );
			$label  = class_exists( 'Guru_Engine_Roles' ) ? Guru_Engine_Roles::get_tier_label( $tier ) : 'User';

			if ( 'active' === $status ) {
				return '<span style="display:inline-block;padding:2px 8px;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-weight:600;font-size:11px;">' . esc_html( $label . ' · Active' ) . '</span>';
			}
			if ( in_array( $status, array( 'expired', 'cancelled' ), true ) ) {
				return '<span style="display:inline-block;padding:2px 8px;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;font-weight:600;font-size:11px;">' . esc_html( $label . ' · ' . ucfirst( $status ) ) . '</span>';
			}
			return '<span style="color:#475569;font-size:12px;">' . esc_html( $label ) . '</span>';
		}

		if ( 'guru_blue_card' === $column_name ) {
			$code        = (string) get_user_meta( $user_id, '_guru_card_code', true );
			$card_status = (string) get_user_meta( $user_id, '_guru_card_status', true );
			if ( '' === $code ) {
				return '&mdash;';
			}
			$badge = ( $card_status && 'active' !== $card_status )
				? ' <span style="color:#b45309;font-size:11px;">(' . esc_html( str_replace( '_', ' ', $card_status ) ) . ')</span>'
				: '';
			return '<code>' . esc_html( $code ) . '</code>' . $badge;
		}

		if ( 'guru_expiry' === $column_name ) {
			$expiry = (string) get_user_meta( $user_id, '_guru_subscription_expiry', true );
			if ( '' === $expiry ) {
				return '&mdash;';
			}
			$ts = strtotime( $expiry );
			return $ts ? esc_html( date_i18n( 'Y-m-d', $ts ) ) : esc_html( $expiry );
		}

		if ( 'guru_points' === $column_name ) {
			$pts = (int) get_user_meta( $user_id, '_guru_points_balance', true );
			return '<strong>' . number_format( $pts ) . '</strong> pts';
		}

		return $output;
	}

	/**
	 * Renders Tier / Seeker Plus filter dropdown on Users -> All Users.
	 *
	 * @param string $which Top or bottom table nav.
	 */
	public static function render_users_tier_filter( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$selected = isset( $_GET['guru_tier_filter'] ) ? sanitize_key( wp_unslash( $_GET['guru_tier_filter'] ) ) : '';
		?>
		<label class="screen-reader-text" for="guru_tier_filter">Filter by Membership</label>
		<select name="guru_tier_filter" id="guru_tier_filter" style="float:none;margin-left:6px;">
			<option value="">All Memberships</option>
			<option value="seeker_plus_active" <?php selected( $selected, 'seeker_plus_active' ); ?>>Seeker Plus (Active)</option>
			<option value="seeker_plus" <?php selected( $selected, 'seeker_plus' ); ?>>Seeker Plus (Role)</option>
			<option value="seeker" <?php selected( $selected, 'seeker' ); ?>>Seeker (Free)</option>
			<option value="guru_partner" <?php selected( $selected, 'guru_partner' ); ?>>Guru Partner</option>
			<option value="expired_cancelled" <?php selected( $selected, 'expired_cancelled' ); ?>>Expired / Cancelled</option>
		</select>
		<?php
		submit_button( 'Filter Tier', '', 'guru_tier_submit', false );
	}

	/**
	 * Applies Tier / Seeker Plus filter to Users -> All Users query.
	 *
	 * @param WP_User_Query $query User query.
	 */
	public static function filter_users_by_tier( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'users.php' !== $pagenow || empty( $_GET['guru_tier_filter'] ) ) {
			return;
		}
		$filter = sanitize_key( wp_unslash( $_GET['guru_tier_filter'] ) );
		if ( 'seeker_plus_active' === $filter ) {
			$query->set(
				'meta_query',
				array(
					array(
						'key'   => '_guru_explorer_status',
						'value' => 'active',
					),
				)
			);
		} elseif ( in_array( $filter, array( 'seeker_plus', 'seeker', 'guru_partner' ), true ) ) {
			$query->set( 'role', $filter );
		} elseif ( 'expired_cancelled' === $filter ) {
			$query->set(
				'meta_query',
				array(
					array(
						'key'     => '_guru_explorer_status',
						'value'   => array( 'expired', 'cancelled' ),
						'compare' => 'IN',
					),
				)
			);
		}
	}

	/**
	 * Renders Explorer+ membership, card & points fields on WP User Profile.
	 *
	 * @param WP_User $user User object.
	 */
	public static function render_user_profile_fields( $user ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$explorer_status = get_user_meta( $user->ID, '_guru_explorer_status', true );
		$activated       = get_user_meta( $user->ID, '_guru_subscription_activated', true );
		$expiry          = get_user_meta( $user->ID, '_guru_subscription_expiry', true );
		$card_code       = get_user_meta( $user->ID, '_guru_card_code', true );
		$card_status     = get_user_meta( $user->ID, '_guru_card_status', true );
		$points_balance  = (int) get_user_meta( $user->ID, '_guru_points_balance', true );
		$points_lifetime = (int) get_user_meta( $user->ID, '_guru_points_lifetime', true );
		$verify_url      = $card_code ? home_url( '/verify/?card=' . rawurlencode( $card_code ) ) : '';
		?>
		<h2>Guru Engine — Seeker Plus Membership, Blue Card QR &amp; Points</h2>
		<table class="form-table">
			<tr>
				<th><label for="guru_explorer_status">Membership Status</label></th>
				<td>
					<select name="guru_explorer_status" id="guru_explorer_status">
						<option value="" <?php selected( $explorer_status, '' ); ?>>Free User</option>
						<option value="active" <?php selected( $explorer_status, 'active' ); ?>>Active</option>
						<option value="expired" <?php selected( $explorer_status, 'expired' ); ?>>Expired</option>
						<option value="cancelled" <?php selected( $explorer_status, 'cancelled' ); ?>>Cancelled</option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="guru_subscription_activated">Activation Date (YYYY-MM-DD HH:MM:SS)</label></th>
				<td>
					<input type="text" name="guru_subscription_activated" id="guru_subscription_activated" value="<?php echo esc_attr( $activated ); ?>" class="regular-text" placeholder="Auto-filled when Active" />
				</td>
			</tr>
			<tr>
				<th><label for="guru_subscription_expiry">Expiry Date (YYYY-MM-DD HH:MM:SS)</label></th>
				<td>
					<input type="text" name="guru_subscription_expiry" id="guru_subscription_expiry" value="<?php echo esc_attr( $expiry ); ?>" class="regular-text" placeholder="2027-12-31 23:59:59" />
				</td>
			</tr>
			<tr>
				<th><label for="guru_card_code">Blue Card Number</label></th>
				<td>
					<input type="text" name="guru_card_code" id="guru_card_code" value="<?php echo esc_attr( $card_code ); ?>" class="regular-text" placeholder="CG-849201 (auto-generated if Active &amp; blank)" />
					<label style="display:inline-flex;align-items:center;gap:6px;margin-left:12px;">
						<input type="checkbox" name="guru_reissue_card" value="1" />
						<span>Reissue New Card Code (invalidates old card)</span>
					</label>
					<?php if ( $verify_url ) : ?>
						<p class="description">Verification URL: <a href="<?php echo esc_url( $verify_url ); ?>" target="_blank"><?php echo esc_html( $verify_url ); ?></a></p>
						<div style="margin-top:10px;display:inline-block;padding:10px;background:#ffffff;border:1px solid #cbd5e1;">
							<div id="guru-admin-qr-preview"></div>
						</div>
						<script>
						jQuery(function($){
							if ($.fn.qrcode) {
								$('#guru-admin-qr-preview').qrcode({ width: 110, height: 110, text: <?php echo wp_json_encode( $verify_url ); ?> });
							}
						});
						</script>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="guru_card_status">Blue Card Status</label></th>
				<td>
					<select name="guru_card_status" id="guru_card_status">
						<option value="active" <?php selected( $card_status, 'active' ); ?>>Active</option>
						<option value="lost_reissued" <?php selected( $card_status, 'lost_reissued' ); ?>>Lost / Reissued (Invalidated)</option>
						<option value="suspended" <?php selected( $card_status, 'suspended' ); ?>>Suspended (Invalidated)</option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="guru_points_balance">Guru Points Balance</label></th>
				<td>
					<input type="number" name="guru_points_balance" id="guru_points_balance" value="<?php echo esc_attr( $points_balance ); ?>" class="small-text" />
				</td>
			</tr>
			<tr>
				<th><label for="guru_points_lifetime">Lifetime Guru Points</label></th>
				<td>
					<input type="number" name="guru_points_lifetime" id="guru_points_lifetime" value="<?php echo esc_attr( $points_lifetime ); ?>" class="small-text" />
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Saves Explorer+ user meta fields.
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_user_profile_fields( $user_id ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$explorer_status = isset( $_POST['guru_explorer_status'] ) ? sanitize_key( wp_unslash( $_POST['guru_explorer_status'] ) ) : '';
		$activated       = isset( $_POST['guru_subscription_activated'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_subscription_activated'] ) ) : '';
		$expiry          = isset( $_POST['guru_subscription_expiry'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_subscription_expiry'] ) ) : '';
		$card_code       = isset( $_POST['guru_card_code'] ) ? sanitize_text_field( wp_unslash( $_POST['guru_card_code'] ) ) : '';
		$reissue_card    = ! empty( $_POST['guru_reissue_card'] );
		$card_status     = isset( $_POST['guru_card_status'] ) ? sanitize_key( wp_unslash( $_POST['guru_card_status'] ) ) : 'active';
		$points_balance  = isset( $_POST['guru_points_balance'] ) ? (int) $_POST['guru_points_balance'] : 0;
		$points_lifetime = isset( $_POST['guru_points_lifetime'] ) ? (int) $_POST['guru_points_lifetime'] : 0;

		if ( 'active' === $explorer_status && '' === $activated ) {
			$activated = current_time( 'mysql' );
		}
		if ( $reissue_card || ( 'active' === $explorer_status && empty( $card_code ) ) ) {
			$card_code   = Guru_Engine_DB::generate_unique_card_code();
			$card_status = 'active';
		}

		update_user_meta( $user_id, '_guru_explorer_status', $explorer_status );
		update_user_meta( $user_id, '_guru_subscription_activated', $activated );
		update_user_meta( $user_id, '_guru_subscription_expiry', $expiry );
		update_user_meta( $user_id, '_guru_card_code', $card_code );
		update_user_meta( $user_id, '_guru_card_status', $card_status );
		update_user_meta( $user_id, '_guru_points_balance', max( 0, $points_balance ) );
		update_user_meta( $user_id, '_guru_points_lifetime', max( 0, $points_lifetime ) );
	}

	/**
	 * Registers Guru Engine admin menu and Merchant Payouts submenu.
	 */
	public static function register_admin_menu() {
		add_menu_page(
			'Guru Engine',
			'Guru Engine',
			'manage_options',
			'guru-engine-subscribers',
			array( __CLASS__, 'render_subscribers_page' ),
			'dashicons-tickets-alt',
			30
		);

		add_submenu_page(
			'guru-engine-subscribers',
			'Seeker + Subscribers',
			'Seeker + Subscribers',
			'manage_options',
			'guru-engine-subscribers',
			array( __CLASS__, 'render_subscribers_page' )
		);

		add_submenu_page(
			'guru-engine-subscribers',
			'Messages',
			'Messages',
			'manage_options',
			'guru-engine-messages',
			array( __CLASS__, 'render_messages_page' )
		);

		add_submenu_page(
			'guru-engine-subscribers',
			'Auth Page Image',
			'Auth Page Image',
			'manage_options',
			'guru-engine-auth-image',
			array( __CLASS__, 'render_auth_image_page' )
		);
	}

	/**
	 * Fetches pending payout summary grouped by listing.
	 *
	 * @return array
	 */
	private static function get_pending_payout_rows() {
		global $wpdb;
		$table = Guru_Engine_DB::table_name();

		return $wpdb->get_results(
			"SELECT
				r.listing_post_id,
				p.post_title AS listing_title,
				COUNT(*) AS redemption_count,
				AVG(r.voucher_value_usd) AS unit_value_usd,
				SUM(r.voucher_value_usd) AS total_due_usd
			FROM {$table} r
			LEFT JOIN {$wpdb->posts} p ON p.ID = r.listing_post_id
			WHERE r.offer_type = 'guru_funded_voucher'
			  AND r.payout_status = 'pending_payout'
			GROUP BY r.listing_post_id, p.post_title
			ORDER BY total_due_usd DESC"
		);
	}

	/**
	 * Renders the Merchant Payouts, Redemptions Log & Settings dashboard.
	 */
	public static function render_payouts_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table         = Guru_Engine_DB::table_name();
		$pending_rows  = self::get_pending_payout_rows();
		$total_pending = 0.00;
		foreach ( $pending_rows as $row ) {
			$total_pending += (float) $row->total_due_usd;
		}

		$recent_logs = $wpdb->get_results(
			"SELECT r.*, p.post_title AS listing_title, u.user_login
			FROM {$table} r
			LEFT JOIN {$wpdb->posts} p ON p.ID = r.listing_post_id
			LEFT JOIN {$wpdb->users} u ON u.ID = r.member_user_id
			ORDER BY r.created_at DESC
			LIMIT 25"
		);
		?>
		<div class="wrap">
			<h1>Guru Engine &mdash; Merchant Payouts &amp; Redemptions</h1>

			<?php if ( ! empty( $_GET['batch_paid'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Batch <strong><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['batch_paid'] ) ) ); ?></strong> marked as paid.</p></div>
			<?php endif; ?>

			<h2>Merchant Settlement Report (Pending Batch)</h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Listing Title</th>
						<th>Post ID</th>
						<th>Redemptions</th>
						<th>Unit Value (USD)</th>
						<th>Total Due (USD)</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $pending_rows ) ) : ?>
						<tr><td colspan="5">No pending Guru-funded voucher payouts.</td></tr>
					<?php else : ?>
						<?php foreach ( $pending_rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row->listing_title ?: '(Deleted Listing)' ); ?></td>
								<td><?php echo (int) $row->listing_post_id; ?></td>
								<td><?php echo (int) $row->redemption_count; ?></td>
								<td>$<?php echo esc_html( number_format( (float) $row->unit_value_usd, 2 ) ); ?></td>
								<td><strong>$<?php echo esc_html( number_format( (float) $row->total_due_usd, 2 ) ); ?></strong></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
				<tfoot>
					<tr>
						<th colspan="4" style="text-align:right;">TOTAL PENDING REIMBURSEMENTS:</th>
						<th>$<?php echo esc_html( number_format( $total_pending, 2 ) ); ?></th>
					</tr>
				</tfoot>
			</table>

			<div style="display:flex; gap:16px; margin:16px 0; align-items:center; flex-wrap:wrap;">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="guru_export_payouts_csv" />
					<?php wp_nonce_field( 'guru_export_payouts_csv' ); ?>
					<button type="submit" class="button button-secondary">Export Batch CSV</button>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex; gap:8px; align-items:center;">
					<input type="hidden" name="action" value="guru_mark_batch_paid" />
					<?php wp_nonce_field( 'guru_mark_batch_paid' ); ?>
					<input type="text" name="payout_batch_id" required placeholder="e.g. BATCH-<?php echo esc_attr( gmdate( 'Y-m' ) ); ?>" class="regular-text" style="width:180px;" />
					<button type="submit" class="button button-primary" <?php disabled( empty( $pending_rows ) ); ?>>Mark Batch Paid</button>
				</form>
			</div>

			<hr />
			<h2>Recent Redemptions (Latest 25)</h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Ref Code</th>
						<th>Member</th>
						<th>Card Code</th>
						<th>Listing</th>
						<th>Offer Type</th>
						<th>Voucher</th>
						<th>Bill</th>
						<th>Points</th>
						<th>Method</th>
						<th>Payout Status</th>
						<th>Batch</th>
						<th>Date (UTC)</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $recent_logs ) ) : ?>
						<tr><td colspan="12">No redemptions logged yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $recent_logs as $log ) : ?>
							<tr>
								<td><code><?php echo esc_html( $log->reference_code ); ?></code></td>
								<td><?php echo esc_html( $log->user_login ?: '#' . $log->member_user_id ); ?></td>
								<td><?php echo esc_html( $log->card_code ); ?></td>
								<td><?php echo esc_html( $log->listing_title ?: '#' . $log->listing_post_id ); ?></td>
								<td><?php echo esc_html( $log->offer_type ); ?></td>
								<td>$<?php echo esc_html( number_format( (float) $log->voucher_value_usd, 2 ) ); ?></td>
								<td>$<?php echo esc_html( number_format( (float) $log->purchase_amount_usd, 2 ) ); ?></td>
								<td><?php echo (int) $log->points_awarded; ?></td>
								<td><?php echo esc_html( $log->redemption_method ); ?></td>
								<td><?php echo esc_html( $log->payout_status ); ?></td>
								<td><?php echo esc_html( $log->payout_batch_id ?: '—' ); ?></td>
								<td><?php echo esc_html( $log->created_at ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Sanitizes a CSV cell to prevent spreadsheet formula injection.
	 *
	 * @param string $value Raw cell value.
	 * @return string
	 */
	private static function safe_csv_cell( $value ) {
		$value = (string) $value;
		if ( isset( $value[0] ) && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Exports pending payouts as CSV.
	 */
	public static function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_export_payouts_csv' );

		$rows = self::get_pending_payout_rows();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="guru-pending-payouts-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Listing Title', 'Post ID', 'Merchant Email', 'Validated Redemptions', 'Unit Value (USD)', 'Total Due (USD)' ) );

		foreach ( $rows as $row ) {
			$author_id    = (int) get_post_field( 'post_author', $row->listing_post_id );
			$author_email = $author_id ? (string) get_the_author_meta( 'user_email', $author_id ) : '';
			fputcsv(
				$out,
				array(
					self::safe_csv_cell( $row->listing_title ?: '(Deleted Listing)' ),
					(int) $row->listing_post_id,
					self::safe_csv_cell( $author_email ),
					(int) $row->redemption_count,
					number_format( (float) $row->unit_value_usd, 2, '.', '' ),
					number_format( (float) $row->total_due_usd, 2, '.', '' ),
				)
			);
		}
		fclose( $out );
		exit;
	}

	/**
	 * Marks all pending Guru-funded voucher redemptions as paid under a batch ID.
	 */
	public static function handle_mark_batch_paid() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_mark_batch_paid' );

		$batch_id = isset( $_POST['payout_batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['payout_batch_id'] ) ) : '';
		if ( empty( $batch_id ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-payouts' ) );
			exit;
		}

		global $wpdb;
		$table = Guru_Engine_DB::table_name();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				SET payout_status = 'paid', payout_batch_id = %s
				WHERE offer_type = 'guru_funded_voucher' AND payout_status = 'pending_payout'",
				$batch_id
			)
		);

		wp_safe_redirect( add_query_arg( 'batch_paid', rawurlencode( $batch_id ), admin_url( 'admin.php?page=guru-engine-payouts' ) ) );
		exit;
	}

	/**
	 * Renders WP Admin > Guru Engine > Messages inbox as a 2-pane WhatsApp/Messenger-style chat UI.
	 */
	public static function render_messages_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table       = $wpdb->prefix . 'mylisting_messages';
		$table_ready = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
		$current_id  = get_current_user_id();
		$threads     = array();

		if ( $table_ready ) {
			$all_messages = $wpdb->get_results(
				"SELECT m.*, UNIX_TIMESTAMP(m.send_time) AS send_ts, UNIX_TIMESTAMP(NOW()) AS now_ts, s.display_name AS sender_name, r.display_name AS receiver_name, p.post_title AS listing_title
				FROM {$table} m
				LEFT JOIN {$wpdb->users} s ON s.ID = m.sender_id
				LEFT JOIN {$wpdb->users} r ON r.ID = m.receiver_id
				LEFT JOIN {$wpdb->posts} p ON p.ID = m.listing_id
				ORDER BY m.message_id DESC
				LIMIT 500"
			);

			foreach ( $all_messages as $msg ) {
				$sender_id   = (int) $msg->sender_id;
				$receiver_id = (int) $msg->receiver_id;
				$peer_id     = ( $sender_id === $current_id ) ? $receiver_id : $sender_id;

				if ( $peer_id <= 0 || $peer_id === $current_id ) {
					continue;
				}

				if ( ! isset( $threads[ $peer_id ] ) ) {
					$peer_name = ( $sender_id === $peer_id ) ? $msg->sender_name : $msg->receiver_name;
					$threads[ $peer_id ] = array(
						'peer_id'      => $peer_id,
						'peer_name'    => $peer_name ?: '#' . $peer_id,
						'last_message' => wp_strip_all_tags( (string) $msg->message ),
						'last_time'    => $msg->send_time,
						'last_ts'      => (int) $msg->send_ts,
						'now_ts'       => (int) $msg->now_ts,
						'listing_id'   => (int) $msg->listing_id,
						'unread'       => 0,
						'messages'     => array(),
					);
				}

				if ( $receiver_id === $current_id && 0 === (int) $msg->seen ) {
					$threads[ $peer_id ]['unread']++;
				}

				$threads[ $peer_id ]['messages'][] = $msg;
			}
		}

		$active_peer_id = isset( $_GET['chat_user'] ) ? absint( $_GET['chat_user'] ) : 0;
		if ( ! $active_peer_id || ! isset( $threads[ $active_peer_id ] ) ) {
			$active_peer_id = ! empty( $threads ) ? (int) array_key_first( $threads ) : 0;
		}

		$active_thread = $active_peer_id && isset( $threads[ $active_peer_id ] ) ? $threads[ $active_peer_id ] : null;
		$chat_messages = $active_thread ? array_reverse( $active_thread['messages'] ) : array();

		if ( $table_ready && $active_peer_id > 0 && $active_thread && $active_thread['unread'] > 0 ) {
			$wpdb->update(
				$table,
				array( 'seen' => 1 ),
				array(
					'sender_id'   => $active_peer_id,
					'receiver_id' => $current_id,
					'seen'        => 0,
				),
				array( '%d' ),
				array( '%d', '%d', '%d' )
			);
			$threads[ $active_peer_id ]['unread'] = 0;
		}
		?>
		<div class="wrap">
			<h1>Guru Engine &mdash; Messages</h1>
			<?php if ( ! empty( $_GET['replied'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Reply sent successfully.</p></div>
			<?php endif; ?>

			<?php if ( ! $table_ready ) : ?>
				<p>Messages table is not initialized yet.</p>
			<?php elseif ( empty( $threads ) ) : ?>
				<p>No conversations found yet.</p>
			<?php else : ?>
				<style>
					.guru-chat-wrap {
						display: flex;
						height: 620px;
						max-width: 1180px;
						margin-top: 14px;
						background: #ffffff;
						border: 1px solid #dcdcde;
					}
					.guru-chat-sidebar {
						width: 310px;
						border-right: 1px solid #dcdcde;
						display: flex;
						flex-direction: column;
						background: #ffffff;
					}
					.guru-chat-sidebar-head {
						padding: 14px 16px;
						font-weight: 600;
						font-size: 14px;
						border-bottom: 1px solid #dcdcde;
						background: #f8fafc;
						color: #13266E;
					}
					.guru-chat-list {
						flex: 1;
						overflow-y: auto;
					}
					.guru-chat-item {
						display: flex;
						gap: 10px;
						align-items: center;
						padding: 12px 14px;
						border-bottom: 1px solid #f1f5f9;
						text-decoration: none;
						color: #1e293b;
					}
					.guru-chat-item:hover {
						background: #f8fafc;
						color: #13266E;
					}
					.guru-chat-item.is-active {
						background: #eef2ff;
						border-left: 3px solid #13266E;
					}
					.guru-chat-avatar img {
						display: block;
						width: 38px;
						height: 38px;
						object-fit: cover;
					}
					.guru-chat-meta {
						flex: 1;
						min-width: 0;
					}
					.guru-chat-row-top {
						display: flex;
						justify-content: space-between;
						align-items: center;
						gap: 6px;
					}
					.guru-chat-name {
						font-weight: 600;
						font-size: 13px;
						white-space: nowrap;
						overflow: hidden;
						text-overflow: ellipsis;
					}
					.guru-chat-time {
						font-size: 11px;
						color: #64748b;
						white-space: nowrap;
					}
					.guru-chat-preview {
						font-size: 12px;
						color: #64748b;
						white-space: nowrap;
						overflow: hidden;
						text-overflow: ellipsis;
						margin-top: 2px;
					}
					.guru-chat-badge {
						background: #13266E;
						color: #ffffff;
						font-size: 11px;
						font-weight: 600;
						padding: 1px 6px;
					}
					.guru-chat-main {
						flex: 1;
						display: flex;
						flex-direction: column;
						background: #ffffff;
						min-width: 0;
					}
					.guru-chat-main-head {
						display: flex;
						align-items: center;
						gap: 10px;
						padding: 12px 18px;
						border-bottom: 1px solid #dcdcde;
						background: #f8fafc;
					}
					.guru-chat-main-title {
						font-size: 15px;
						font-weight: 600;
						color: #0f172a;
					}
					.guru-chat-messages {
						flex: 1;
						overflow-y: auto;
						padding: 18px;
						background: #f8fafc;
						display: flex;
						flex-direction: column;
						gap: 10px;
					}
					.guru-bubble-row {
						display: flex;
						flex-direction: column;
						max-width: 72%;
					}
					.guru-bubble-row.is-me {
						align-self: flex-end;
						align-items: flex-end;
					}
					.guru-bubble-row.is-them {
						align-self: flex-start;
						align-items: flex-start;
					}
					.guru-bubble {
						padding: 10px 14px;
						font-size: 13px;
						line-height: 1.45;
						word-break: break-word;
					}
					.guru-bubble-row.is-me .guru-bubble {
						background: #13266E;
						color: #ffffff;
					}
					.guru-bubble-row.is-them .guru-bubble {
						background: #ffffff;
						color: #0f172a;
						border: 1px solid #e2e8f0;
					}
					.guru-bubble-meta {
						font-size: 11px;
						color: #64748b;
						margin-top: 3px;
					}
					.guru-chat-composer {
						display: flex;
						gap: 10px;
						padding: 12px 16px;
						border-top: 1px solid #dcdcde;
						background: #ffffff;
					}
					.guru-chat-composer input[type="text"] {
						flex: 1;
						height: 38px;
						padding: 0 12px;
						border: 1px solid #cbd5e1;
						border-radius: 0;
					}
					.guru-chat-composer .button-primary {
						background: #13266E;
						border-color: #13266E;
						border-radius: 0;
						height: 38px;
						padding: 0 20px;
					}
				</style>

				<div class="guru-chat-wrap">
					<div class="guru-chat-sidebar">
						<div class="guru-chat-sidebar-head">
							Conversations (<?php echo count( $threads ); ?>)
						</div>
						<div class="guru-chat-list">
							<?php foreach ( $threads as $peer_id => $thread ) : ?>
								<?php
								$url       = admin_url( 'admin.php?page=guru-engine-messages&chat_user=' . (int) $peer_id );
								$is_active = ( (int) $peer_id === (int) $active_peer_id );
								$diff      = max( 0, (int) $thread['now_ts'] - (int) $thread['last_ts'] );
								$rel_time  = ( $diff < 60 ) ? 'Just now' : human_time_diff( (int) $thread['last_ts'], (int) $thread['now_ts'] ) . ' ago';
								?>
								<a href="<?php echo esc_url( $url ); ?>" class="guru-chat-item <?php echo $is_active ? 'is-active' : ''; ?>">
									<div class="guru-chat-avatar"><?php echo get_avatar( $peer_id, 38 ); ?></div>
									<div class="guru-chat-meta">
										<div class="guru-chat-row-top">
											<span class="guru-chat-name"><?php echo esc_html( $thread['peer_name'] ); ?></span>
											<span class="guru-chat-time" title="<?php echo esc_attr( $thread['last_time'] ); ?>"><?php echo esc_html( $rel_time ); ?></span>
										</div>
										<div class="guru-chat-row-top">
											<span class="guru-chat-preview"><?php echo esc_html( $thread['last_message'] ); ?></span>
											<?php if ( $thread['unread'] > 0 ) : ?>
												<span class="guru-chat-badge"><?php echo (int) $thread['unread']; ?></span>
											<?php endif; ?>
										</div>
									</div>
								</a>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="guru-chat-main">
						<?php if ( $active_thread ) : ?>
							<div class="guru-chat-main-head">
								<div class="guru-chat-avatar"><?php echo get_avatar( $active_thread['peer_id'], 36 ); ?></div>
								<div>
									<div class="guru-chat-main-title"><?php echo esc_html( $active_thread['peer_name'] ); ?></div>
								</div>
							</div>

							<div class="guru-chat-messages" id="guru-chat-scroll">
								<?php foreach ( $chat_messages as $msg ) : ?>
									<?php
									$is_me    = ( (int) $msg->sender_id === $current_id );
									$msg_diff = max( 0, (int) $msg->now_ts - (int) $msg->send_ts );
									$msg_time = ( $msg_diff < 60 ) ? 'Just now' : human_time_diff( (int) $msg->send_ts, (int) $msg->now_ts ) . ' ago';
									?>
									<div class="guru-bubble-row <?php echo $is_me ? 'is-me' : 'is-them'; ?>">
										<div class="guru-bubble">
											<?php echo nl2br( esc_html( wp_strip_all_tags( (string) $msg->message ) ) ); ?>
										</div>
										<div class="guru-bubble-meta" title="<?php echo esc_attr( $msg->send_time ); ?>">
											<?php
											echo esc_html( $msg_time );
											if ( ! empty( $msg->listing_id ) ) {
												echo ' &middot; ' . esc_html( $msg->listing_title ?: '#' . $msg->listing_id );
											}
											?>
										</div>
									</div>
								<?php endforeach; ?>
							</div>

							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="guru-chat-composer">
								<input type="hidden" name="action" value="guru_admin_reply_message" />
								<input type="hidden" name="receiver_id" value="<?php echo (int) $active_thread['peer_id']; ?>" />
								<input type="hidden" name="listing_id" value="<?php echo (int) $active_thread['listing_id']; ?>" />
								<?php wp_nonce_field( 'guru_admin_reply_message' ); ?>
								<input type="text" name="reply_text" required placeholder="Type a message..." autocomplete="off" />
								<button type="submit" class="button button-primary">Send</button>
							</form>
							<script>
								(function() {
									var box = document.getElementById('guru-chat-scroll');
									if (box) { box.scrollTop = box.scrollHeight; }
								})();
							</script>
						<?php else : ?>
							<div style="padding:24px; color:#64748b;">Select a conversation on the left to view messages.</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handles admin reply submission into wp_mylisting_messages.
	 */
	public static function handle_admin_reply_message() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_admin_reply_message' );

		$receiver_id = isset( $_POST['receiver_id'] ) ? absint( $_POST['receiver_id'] ) : 0;
		$listing_id  = isset( $_POST['listing_id'] ) ? absint( $_POST['listing_id'] ) : 0;
		$reply_text  = isset( $_POST['reply_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reply_text'] ) ) : '';
		$sender      = wp_get_current_user();
		$receiver    = get_userdata( $receiver_id );

		if ( $receiver && '' !== trim( $reply_text ) ) {
			global $wpdb;
			$table = $wpdb->prefix . 'mylisting_messages';
			$wpdb->insert(
				$table,
				array(
					'sender_id'              => (int) $sender->ID,
					'sender_data'            => wp_json_encode( array( 'name' => $sender->display_name ) ),
					'sender_delete_status'   => 0,
					'receiver_id'            => (int) $receiver->ID,
					'receiver_data'          => wp_json_encode( array( 'name' => $receiver->display_name ) ),
					'receiver_delete_status' => 0,
					'listing_id'             => $listing_id,
					'seen'                   => 0,
					'message'                => $reply_text,
				),
				array( '%d', '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%s' )
			);
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'chat_user' => $receiver_id,
					'replied'   => '1',
				),
				admin_url( 'admin.php?page=guru-engine-messages' )
			)
		);
		exit;
	}

	/**
	 * Note 6.6: Central searchable administration view of Seeker + subscribers.
	 */
	public static function render_subscribers_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$users  = get_users(
			array(
				'number'     => 200,
				'search'     => $search ? '*' . $search . '*' : '',
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'     => '_guru_explorer_status',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_guru_card_code',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$seeker_plus_users = get_users(
			array(
				'role'   => 'seeker_plus',
				'search' => $search ? '*' . $search . '*' : '',
				'number' => 200,
			)
		);

		$by_id = array();
		foreach ( array_merge( $users, $seeker_plus_users ) as $u ) {
			$by_id[ $u->ID ] = $u;
		}
		?>
		<div class="wrap">
			<h1>Seeker + Subscribers</h1>
			<form method="get" style="margin: 12px 0; display:flex; gap:8px;">
				<input type="hidden" name="page" value="guru-engine-subscribers" />
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search by name, email or username..." class="regular-text" />
				<button type="submit" class="button">Search</button>
			</form>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Display Name</th>
						<th>Full Name</th>
						<th>WordPress Account</th>
						<th>Status</th>
						<th>Card Number</th>
						<th>QR Code</th>
						<th>Activation / Expiry</th>
						<th>Guru Points</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $by_id ) ) : ?>
						<tr><td colspan="8">No Seeker + subscribers found.</td></tr>
					<?php else : ?>
						<?php foreach ( $by_id as $u ) : ?>
							<?php
							$first      = trim( (string) get_user_meta( $u->ID, 'first_name', true ) );
							$last       = trim( (string) get_user_meta( $u->ID, 'last_name', true ) );
							$full_name  = trim( $first . ' ' . $last ) ?: '—';
							$status     = get_user_meta( $u->ID, '_guru_explorer_status', true ) ?: ( in_array( 'seeker_plus', (array) $u->roles, true ) ? 'active' : 'free' );
							$card_code  = (string) get_user_meta( $u->ID, '_guru_card_code', true );
							$activated  = (string) get_user_meta( $u->ID, '_guru_subscription_activated', true );
							$expiry     = (string) get_user_meta( $u->ID, '_guru_subscription_expiry', true );
							$points     = (int) get_user_meta( $u->ID, '_guru_points_balance', true );
							$verify_url = $card_code ? home_url( '/verify/?card=' . rawurlencode( $card_code ) ) : '';
							?>
							<tr>
								<td><strong><?php echo esc_html( $u->display_name ); ?></strong></td>
								<td><?php echo esc_html( $full_name ); ?></td>
								<td>
									<a href="<?php echo esc_url( get_edit_user_link( $u->ID ) ); ?>"><?php echo esc_html( $u->user_login ); ?></a><br>
									<small><?php echo esc_html( $u->user_email ); ?></small>
								</td>
								<td><?php echo esc_html( ucfirst( $status ) ); ?></td>
								<td><code><?php echo esc_html( $card_code ?: '—' ); ?></code></td>
								<td>
									<?php if ( $verify_url ) : ?>
										<a href="<?php echo esc_url( $verify_url ); ?>" target="_blank">Verify QR</a>
									<?php else : ?>
										—
									<?php endif; ?>
								</td>
								<td>
									<?php echo $activated ? esc_html( $activated ) : '—'; ?><br>
									<small>Exp: <?php echo $expiry ? esc_html( $expiry ) : '—'; ?></small>
								</td>
								<td><strong><?php echo number_format( $points ); ?></strong></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Note 6.10: Central administration view of approved Guru Partner accounts & their listings/Keys.
	 */
	public static function render_partners_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$partners = get_users(
			array(
				'role'   => 'guru_partner',
				'number' => 200,
			)
		);
		?>
		<div class="wrap">
			<h1>Guru Partners &amp; Listings</h1>
			<table class="widefat striped" style="margin-top:12px;">
				<thead>
					<tr>
						<th>Partner Account</th>
						<th>Listing</th>
						<th>Annual Fee</th>
						<th>Keys Pool</th>
						<th>Configured Keys</th>
						<th>Pool Remaining</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $partners ) ) : ?>
						<tr><td colspan="6">No approved Guru Partner accounts found yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $partners as $partner ) : ?>
							<?php
							$listings = get_posts(
								array(
									'post_type'      => 'job_listing',
									'post_status'    => array( 'publish', 'pending', 'draft' ),
									'author'         => $partner->ID,
									'posts_per_page' => 50,
								)
							);
							if ( empty( $listings ) ) :
							?>
								<tr>
									<td><strong><?php echo esc_html( $partner->display_name ); ?></strong> (<?php echo esc_html( $partner->user_email ); ?>)</td>
									<td colspan="5">No listings assigned yet.</td>
								</tr>
							<?php else : ?>
								<?php foreach ( $listings as $l ) : ?>
									<?php
									$fee      = (float) get_post_meta( $l->ID, '_guru_annual_fee_usd', true );
									$pool     = (float) get_post_meta( $l->ID, '_guru_voucher_pool_total', true );
									$rem      = (float) get_post_meta( $l->ID, '_guru_voucher_pool_remaining', true );
									$tiers    = get_post_meta( $l->ID, '_guru_keys_tiers', true );
									$tier_str = '—';
									if ( is_array( $tiers ) && ! empty( $tiers ) ) {
										$parts = array();
										foreach ( $tiers as $t ) {
											$parts[] = 'US$' . number_format( (float) $t['value_usd'], 2 ) . ' × ' . (int) $t['qty'];
										}
										$tier_str = implode( ', ', $parts );
									}
									?>
									<tr>
										<td><strong><?php echo esc_html( $partner->display_name ); ?></strong></td>
										<td><a href="<?php echo esc_url( get_edit_post_link( $l->ID ) ); ?>"><?php echo esc_html( $l->post_title ); ?></a></td>
										<td>US$<?php echo esc_html( number_format( $fee, 2 ) ); ?></td>
										<td>US$<?php echo esc_html( number_format( $pool, 2 ) ); ?></td>
										<td><?php echo esc_html( $tier_str ); ?></td>
										<td>US$<?php echo esc_html( number_format( $rem, 2 ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders WP Admin > Guru Engine > Auth Page Image setting page.
	 */
	public static function render_auth_image_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_media();
		$img_url = (string) get_option( 'guru_auth_side_image_url', '' );
		?>
		<div class="wrap">
			<h1>Login &amp; Register Page — Side Image</h1>
			<?php if ( ! empty( $_GET['saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Auth page image updated.</p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:680px; background:#fff; border:1px solid #ccd0d4; padding:20px; margin-top:14px;">
				<input type="hidden" name="action" value="guru_save_auth_image" />
				<?php wp_nonce_field( 'guru_save_auth_image' ); ?>
				<p><label for="guru_auth_side_image_url"><strong>Right-Side Image URL</strong></label></p>
				<div style="display:flex; gap:8px; margin-bottom:14px;">
					<input type="url" id="guru_auth_side_image_url" name="guru_auth_side_image_url" value="<?php echo esc_attr( $img_url ); ?>" class="regular-text" style="flex:1;" placeholder="https://..." />
					<button type="button" class="button" id="guru-pick-auth-image">Choose Image</button>
				</div>
				<?php if ( $img_url ) : ?>
					<div style="margin-bottom:14px;">
						<img id="guru-auth-preview" src="<?php echo esc_url( $img_url ); ?>" style="max-width:100%; max-height:260px; object-fit:cover; display:block;" />
					</div>
				<?php else : ?>
					<img id="guru-auth-preview" src="" style="max-width:100%; max-height:260px; object-fit:cover; display:none; margin-bottom:14px;" />
				<?php endif; ?>
				<button type="submit" class="button button-primary">Save Image</button>
			</form>
			<script>
			jQuery(function($) {
				$('#guru-pick-auth-image').on('click', function(e) {
					e.preventDefault();
					var frame = wp.media({ title: 'Select Login / Register Side Image', multiple: false, library: { type: 'image' } });
					frame.on('select', function() {
						var att = frame.state().get('selection').first().toJSON();
						$('#guru_auth_side_image_url').val(att.url);
						$('#guru-auth-preview').attr('src', att.url).show();
					});
					frame.open();
				});
			});
			</script>
		</div>
		<?php
	}

	/**
	 * Saves the Login & Register side image URL.
	 */
	public static function handle_save_auth_image() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'guru_save_auth_image' );
		$url = isset( $_POST['guru_auth_side_image_url'] ) ? esc_url_raw( wp_unslash( $_POST['guru_auth_side_image_url'] ) ) : '';
		update_option( 'guru_auth_side_image_url', $url );
		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=guru-engine-auth-image' ) ) );
		exit;
	}
}
