<?php
/**
 * Note 7: Exclusive Listings — Invitation Request & Admin Approval Workflow.
 *
 * @package TheCaribbeanAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Guru_Engine_Invitations {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'ensure_invitation_page' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'gate_public_add_listing' ) );
		add_action( 'wp_footer', array( __CLASS__, 'replace_public_add_listing_cta' ), 99 );
		add_shortcode( 'guru_invitation_form', array( __CLASS__, 'render_invitation_form' ) );

		add_action( 'admin_post_guru_submit_invitation', array( __CLASS__, 'handle_form_submit' ) );
		add_filter( 'woocommerce_login_redirect', array( __CLASS__, 'honor_redirect_to' ), 99, 2 );
		add_filter( 'woocommerce_registration_redirect', array( __CLASS__, 'honor_redirect_to_url' ), 99 );

		add_action( 'admin_menu', array( __CLASS__, 'register_admin_submenu' ), 20 );
		add_action( 'admin_post_guru_review_invitation', array( __CLASS__, 'handle_admin_review' ) );
	}

	/**
	 * Registers internal CPT to store invitation requests.
	 */
	public static function register_post_type() {
		register_post_type(
			'guru_invitation',
			array(
				'label'        => 'Invitation Requests',
				'public'       => false,
				'show_ui'      => false,
				'supports'     => array( 'title' ),
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * Ensures the public /request-invitation/ page exists.
	 */
	public static function ensure_invitation_page() {
		if ( get_option( 'guru_invitation_page_id' ) ) {
			$pid = (int) get_option( 'guru_invitation_page_id' );
			if ( $pid > 0 && 'page' === get_post_type( $pid ) && 'publish' === get_post_status( $pid ) ) {
				return;
			}
		}

		$existing = get_page_by_path( 'request-invitation' );
		if ( $existing ) {
			update_option( 'guru_invitation_page_id', (int) $existing->ID );
			return;
		}

		$pid = wp_insert_post(
			array(
				'post_title'   => 'Request an Invitation to List',
				'post_name'    => 'request-invitation',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => '[guru_invitation_form]',
			)
		);
		if ( $pid && ! is_wp_error( $pid ) ) {
			update_option( 'guru_invitation_page_id', (int) $pid );
		}
	}

	/**
	 * Returns the invitation request page URL.
	 *
	 * @return string
	 */
	public static function get_invitation_url() {
		$pid = (int) get_option( 'guru_invitation_page_id', 0 );
		if ( $pid > 0 ) {
			$url = get_permalink( $pid );
			if ( $url ) {
				return $url;
			}
		}
		return home_url( '/request-invitation/' );
	}

	/**
	 * Returns login URL with redirect back to the invitation request page.
	 *
	 * @return string
	 */
	public static function get_login_redirect_url() {
		$target    = self::get_invitation_url();
		$login_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
		if ( ! $login_url ) {
			return wp_login_url( $target );
		}
		return add_query_arg( 'redirect_to', $target, $login_url );
	}

	/**
	 * Honors ?redirect_to= after WooCommerce/MyListing login or registration.
	 *
	 * @param string $redirect Default redirect URL.
	 * @return string
	 */
	public static function honor_redirect_to_url( $redirect ) {
		if ( ! empty( $_REQUEST['redirect_to'] ) ) {
			return wp_validate_redirect( wp_unslash( $_REQUEST['redirect_to'] ), $redirect );
		}
		return $redirect;
	}

	/**
	 * Honors ?redirect_to= on woocommerce_login_redirect.
	 *
	 * @param string  $redirect Default redirect URL.
	 * @param WP_User $user     Logged in user.
	 * @return string
	 */
	public static function honor_redirect_to( $redirect, $user ) {
		return self::honor_redirect_to_url( $redirect );
	}

	/**
	 * Requires login for /request-invitation/ and gates /add-listing/ for non-partners.
	 */
	public static function gate_public_add_listing() {
		if ( is_admin() ) {
			return;
		}

		if ( is_page( 'request-invitation' ) && ! is_user_logged_in() ) {
			wp_safe_redirect( self::get_login_redirect_url() );
			exit;
		}

		if ( ! is_page( 'add-listing' ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( self::get_login_redirect_url() );
			exit;
		}

		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		if ( in_array( 'administrator', $roles, true ) || in_array( 'guru_partner', $roles, true ) ) {
			return;
		}

		wp_safe_redirect( self::get_invitation_url() );
		exit;
	}

	/**
	 * Replaces public "Add a Listing" links/buttons with "Request an Invitation to List".
	 */
	public static function replace_public_add_listing_cta() {
		if ( is_user_logged_in() ) {
			$roles = (array) wp_get_current_user()->roles;
			if ( in_array( 'administrator', $roles, true ) || in_array( 'guru_partner', $roles, true ) ) {
				return;
			}
		}

		$inv_url = self::get_invitation_url();
		?>
		<script>
		(function() {
			var invUrl = <?php echo wp_json_encode( esc_url_raw( $inv_url ) ); ?>;
			var links = document.querySelectorAll('a[href*="add-listing"], .header-button a');
			links.forEach(function(a) {
				var txt = (a.textContent || '').trim().toLowerCase();
				if (txt.indexOf('add a listing') !== -1 || (a.getAttribute('href') || '').indexOf('add-listing') !== -1) {
					a.setAttribute('href', invUrl);
					var icon = a.querySelector('i');
					a.textContent = '';
					if (icon) {
						a.appendChild(icon);
						a.appendChild(document.createTextNode(' '));
					}
					a.appendChild(document.createTextNode('Request an Invitation to List'));
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Renders the [guru_invitation_form] shortcode.
	 *
	 * @return string
	 */
	public static function render_invitation_form() {
		$submitted = ! empty( $_GET['invitation_sent'] );
		ob_start();
		?>
		<div class="guru-invitation-wrap" style="max-width:760px; margin:30px auto; padding:28px; background:#ffffff; border:1px solid #e2e8f0;">
			<h2 style="color:#13266E; margin-top:0;">Request an Invitation to List</h2>
			<p style="color:#475569; line-height:1.6;">
				The Caribbean Guru is a curated collection, not an unrestricted directory. Each application is reviewed based on product, service, or experience quality, customer service, existing reviews, reputation, and suitability for our platform. The Caribbean Guru reserves sole discretion to approve or decline any request.
			</p>

			<?php if ( $submitted ) : ?>
				<div style="background:#ecfdf5; border:1px solid #10b981; color:#065f46; padding:14px 18px; margin-bottom:18px;">
					<strong>Thank you.</strong> Your invitation request has been submitted for review. Approved businesses will receive Guru Partner access directly from our team.
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:grid; gap:14px;">
				<input type="hidden" name="action" value="guru_submit_invitation" />
				<?php wp_nonce_field( 'guru_submit_invitation' ); ?>

				<div>
					<label style="display:block; font-weight:600; margin-bottom:4px;">Business / Venue Name *</label>
					<input type="text" name="business_name" required style="width:100%; padding:10px; border:1px solid #cbd5e1;" />
				</div>

				<div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Contact Full Name *</label>
						<input type="text" name="contact_name" required style="width:100%; padding:10px; border:1px solid #cbd5e1;" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Business Email *</label>
						<input type="email" name="contact_email" required style="width:100%; padding:10px; border:1px solid #cbd5e1;" />
					</div>
				</div>

				<div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Island / Location *</label>
						<input type="text" name="location" required placeholder="e.g. Barbados, St. Lucia, Antigua" style="width:100%; padding:10px; border:1px solid #cbd5e1;" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Category *</label>
						<select name="category" required style="width:100%; padding:10px; border:1px solid #cbd5e1;">
							<option value="Restaurants">Restaurants</option>
							<option value="Hotels & Accommodation">Hotels &amp; Accommodation</option>
							<option value="Experiences & Excursions">Experiences &amp; Excursions</option>
							<option value="Events & Festivals">Events &amp; Festivals</option>
							<option value="Real Estate">Real Estate</option>
							<option value="Private Air Charters">Private Air Charters</option>
							<option value="Other">Other</option>
						</select>
					</div>
				</div>

				<div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Phone / WhatsApp</label>
						<input type="text" name="phone" style="width:100%; padding:10px; border:1px solid #cbd5e1;" />
					</div>
					<div>
						<label style="display:block; font-weight:600; margin-bottom:4px;">Website / Reviews Link</label>
						<input type="url" name="website" placeholder="https://..." style="width:100%; padding:10px; border:1px solid #cbd5e1;" />
					</div>
				</div>

				<div>
					<label style="display:block; font-weight:600; margin-bottom:4px;">About Your Offering, Service Quality &amp; Reputation *</label>
					<textarea name="notes" rows="4" required placeholder="Tell us about your business, customer service standards, reviews, and why it fits The Caribbean Guru..." style="width:100%; padding:10px; border:1px solid #cbd5e1;"></textarea>
				</div>

				<div>
					<button type="submit" class="button" style="background:#13266E; color:#ffffff; border:none; padding:12px 26px; font-weight:600; cursor:pointer;">
						Submit Invitation Request
					</button>
				</div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handles public invitation form submission (never auto-publishes listings or grants partner access).
	 */
	public static function handle_form_submit() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( self::get_login_redirect_url() );
			exit;
		}
		check_admin_referer( 'guru_submit_invitation' );

		$business = isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '';
		$contact  = isset( $_POST['contact_name'] ) ? sanitize_text_field( wp_unslash( $_POST['contact_name'] ) ) : '';
		$email    = isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( $_POST['contact_email'] ) ) : '';
		$location = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		$category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		$phone    = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$website  = isset( $_POST['website'] ) ? esc_url_raw( wp_unslash( $_POST['website'] ) ) : '';
		$notes    = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

		if ( $business && $contact && is_email( $email ) ) {
			$post_id = wp_insert_post(
				array(
					'post_type'   => 'guru_invitation',
					'post_status' => 'publish',
					'post_title'  => $business,
				)
			);
			if ( $post_id && ! is_wp_error( $post_id ) ) {
				update_post_meta( $post_id, '_guru_inv_status', 'pending' );
				update_post_meta( $post_id, '_guru_inv_contact', $contact );
				update_post_meta( $post_id, '_guru_inv_email', $email );
				update_post_meta( $post_id, '_guru_inv_location', $location );
				update_post_meta( $post_id, '_guru_inv_category', $category );
				update_post_meta( $post_id, '_guru_inv_phone', $phone );
				update_post_meta( $post_id, '_guru_inv_website', $website );
				update_post_meta( $post_id, '_guru_inv_notes', $notes );
			}
		}

		wp_safe_redirect( add_query_arg( 'invitation_sent', '1', self::get_invitation_url() ) );
		exit;
	}

	/**
	 * Registers WP Admin > Guru Engine > Invitations submenu.
	 */
	public static function register_admin_submenu() {
		add_submenu_page(
			'guru-engine-payouts',
			'Invitations',
			'Invitations',
			'manage_options',
			'guru-engine-invitations',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Renders WP Admin > Guru Engine > Invitations review table.
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$requests = get_posts(
			array(
				'post_type'      => 'guru_invitation',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		?>
		<div class="wrap">
			<h1>Guru Partner Invitation Requests</h1>
			<?php if ( ! empty( $_GET['reviewed'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Invitation request updated (<?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['reviewed'] ) ) ); ?>).</p></div>
			<?php endif; ?>

			<table class="widefat striped" style="margin-top:12px;">
				<thead>
					<tr>
						<th>Business</th>
						<th>Contact &amp; Email</th>
						<th>Location / Category</th>
						<th>Notes &amp; Links</th>
						<th>Status</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $requests ) ) : ?>
						<tr><td colspan="6">No invitation requests submitted yet.</td></tr>
					<?php else : ?>
						<?php foreach ( $requests as $req ) : ?>
							<?php
							$status   = get_post_meta( $req->ID, '_guru_inv_status', true ) ?: 'pending';
							$contact  = get_post_meta( $req->ID, '_guru_inv_contact', true );
							$email    = get_post_meta( $req->ID, '_guru_inv_email', true );
							$location = get_post_meta( $req->ID, '_guru_inv_location', true );
							$category = get_post_meta( $req->ID, '_guru_inv_category', true );
							$phone    = get_post_meta( $req->ID, '_guru_inv_phone', true );
							$website  = get_post_meta( $req->ID, '_guru_inv_website', true );
							$notes    = get_post_meta( $req->ID, '_guru_inv_notes', true );
							?>
							<tr>
								<td><strong><?php echo esc_html( $req->post_title ); ?></strong><br><small><?php echo esc_html( $req->post_date ); ?></small></td>
								<td><?php echo esc_html( $contact ); ?><br><small><?php echo esc_html( $email ); ?></small><?php echo $phone ? '<br><small>' . esc_html( $phone ) . '</small>' : ''; ?></td>
								<td><?php echo esc_html( $location ); ?><br><small><?php echo esc_html( $category ); ?></small></td>
								<td>
									<?php echo esc_html( wp_trim_words( (string) $notes, 24 ) ); ?>
									<?php if ( $website ) : ?>
										<br><a href="<?php echo esc_url( $website ); ?>" target="_blank"><?php echo esc_html( $website ); ?></a>
									<?php endif; ?>
								</td>
								<td><strong><?php echo esc_html( ucfirst( $status ) ); ?></strong></td>
								<td>
									<?php if ( 'pending' === $status ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex; gap:6px;">
											<input type="hidden" name="action" value="guru_review_invitation" />
											<input type="hidden" name="invitation_id" value="<?php echo (int) $req->ID; ?>" />
											<?php wp_nonce_field( 'guru_review_invitation_' . $req->ID ); ?>
											<button type="submit" name="decision" value="approve" class="button button-primary">Approve</button>
											<button type="submit" name="decision" value="decline" class="button">Decline</button>
										</form>
									<?php else : ?>
										—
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
	 * Handles admin Approve / Decline decision and grants guru_partner role on approval.
	 */
	public static function handle_admin_review() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}

		$inv_id   = isset( $_POST['invitation_id'] ) ? absint( $_POST['invitation_id'] ) : 0;
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		check_admin_referer( 'guru_review_invitation_' . $inv_id );

		if ( ! $inv_id || ! in_array( $decision, array( 'approve', 'decline' ), true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=guru-engine-invitations' ) );
			exit;
		}

		if ( 'approve' === $decision ) {
			$email   = (string) get_post_meta( $inv_id, '_guru_inv_email', true );
			$contact = (string) get_post_meta( $inv_id, '_guru_inv_contact', true );
			$user    = is_email( $email ) ? get_user_by( 'email', $email ) : false;

			if ( $user ) {
				$user->set_role( 'guru_partner' );
			} elseif ( is_email( $email ) ) {
				$username = sanitize_user( current( explode( '@', $email ) ), true );
				if ( username_exists( $username ) ) {
					$username .= wp_rand( 100, 999 );
				}
				$uid = wp_create_user( $username, wp_generate_password( 16, true ), $email );
				if ( ! is_wp_error( $uid ) ) {
					$new_user = new WP_User( $uid );
					$new_user->set_role( 'guru_partner' );
					wp_update_user(
						array(
							'ID'           => $uid,
							'display_name' => $contact ?: $username,
						)
					);
				}
			}

			update_post_meta( $inv_id, '_guru_inv_status', 'approved' );
		} else {
			update_post_meta( $inv_id, '_guru_inv_status', 'declined' );
		}

		wp_safe_redirect( add_query_arg( 'reviewed', $decision, admin_url( 'admin.php?page=guru-engine-invitations' ) ) );
		exit;
	}
}
