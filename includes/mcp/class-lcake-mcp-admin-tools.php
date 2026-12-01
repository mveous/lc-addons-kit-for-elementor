<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Other-WordPress-sites manager. It has no screen of its own: the MCP admin
 * page embeds render() in a dashboard tab, and this class handles the
 * form posts (nonce + manage_options on every action).
 *
 * @since 0.10.0
 */
class LCAKE_Mcp_Admin_Tools {

	/**
	 * @param bool $register_hooks False when only render() is needed.
	 */
	public function __construct( $register_hooks = true ) {
		if ( $register_hooks ) {
			foreach ( array( 'add_site', 'remove_site', 'test_site' ) as $action ) {
				add_action( 'admin_post_lcake_tools_' . $action, array( $this, 'handle_' . $action ) );
			}
		}
	}

	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'lc-addons-kit-for-elementor' ), 403 );
		}
		check_admin_referer( 'lcake_tools_' . $action );
	}

	private function back( $notice, $type = 'success' ) {
		set_transient( 'lcake_tools_notice_' . get_current_user_id(), array( $type, $notice ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . LCAKE_Mcp_Admin_Page::PAGE_SLUG . '&view=other-sites' ) );
		exit;
	}

	public function handle_add_site() {
		$this->guard( 'add_site' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by guard() (check_admin_referer).
		$scopes = isset( $_POST['scopes'] ) && is_array( $_POST['scopes'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['scopes'] ) ) : array( 'read' );
		$id     = LCAKE_Mcp_Remote_Sites::add(
			isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			isset( $_POST['url'] ) ? wp_unslash( $_POST['url'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Remote_Sites::add() with esc_url_raw( ..., array( 'https' ) ).
			isset( $_POST['user'] ) ? sanitize_user( wp_unslash( $_POST['user'] ) ) : '',
			isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- application password must be stored exactly as entered; it is encrypted, never output.
			$scopes
		);
		if ( is_wp_error( $id ) ) {
			$this->back( $id->get_error_message(), 'error' );
		}
		$this->back( __( 'Site added. Use Test to check the connection.', 'lc-addons-kit-for-elementor' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public function handle_remove_site() {
		$this->guard( 'remove_site' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by guard() (check_admin_referer).
		LCAKE_Mcp_Remote_Sites::remove( isset( $_POST['site_id'] ) ? sanitize_key( wp_unslash( $_POST['site_id'] ) ) : '' );
		$this->back( __( 'Site removed and its credential deleted.', 'lc-addons-kit-for-elementor' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public function handle_test_site() {
		$this->guard( 'test_site' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by guard() (check_admin_referer).
		$res = LCAKE_Mcp_Remote_Sites::test( isset( $_POST['site_id'] ) ? sanitize_key( wp_unslash( $_POST['site_id'] ) ) : '' );
		if ( is_wp_error( $res ) ) {
			$this->back( $res->get_error_message(), 'error' );
		}
		$this->back( __( 'Connected. The remote site accepted the credential.', 'lc-addons-kit-for-elementor' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	private function button( $action, $label, $extra = '', $class = 'lcake-btn lcake-btn-secondary lcake-btn-sm' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lcake-site-action">';
		echo '<input type="hidden" name="action" value="lcake_tools_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'lcake_tools_' . $action );
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts by the caller.
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	/**
	 * The list of connected sites and the add form.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$sites = LCAKE_Mcp_Remote_Sites::list_sites();
		?>
		<p class="lcake-site-description"><?php esc_html_e( 'Other sites you want AI to help with. Use an Application Password created on THAT site (not this one). It is encrypted here, never shown to the AI, and can be removed any time. HTTPS only.', 'lc-addons-kit-for-elementor' ); ?></p>

		<?php foreach ( $sites as $s ) : ?>
			<div class="lcake-conn-item">
				<div>
					<div class="lcake-conn-item-title"><span><?php echo esc_html( $s['name'] ); ?></span></div>
					<div class="lcake-conn-item-meta"><?php echo esc_html( $s['url'] . ' · ' . implode( ', ', $s['scopes'] ) . ' · ' . $s['status'] ); ?></div>
				</div>
				<div>
					<?php
					$hidden = '<input type="hidden" name="site_id" value="' . esc_attr( $s['site_id'] ) . '">';
					$this->button( 'test_site', __( 'Test', 'lc-addons-kit-for-elementor' ), $hidden );
					$this->button( 'remove_site', __( 'Remove', 'lc-addons-kit-for-elementor' ), $hidden );
					?>
				</div>
			</div>
		<?php endforeach; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off" class="lcake-site-form">
			<input type="hidden" name="action" value="lcake_tools_add_site">
			<?php wp_nonce_field( 'lcake_tools_add_site' ); ?>
			<p><input name="name" type="text" placeholder="<?php esc_attr_e( 'Name', 'lc-addons-kit-for-elementor' ); ?>"></p>
			<p><input name="url" type="url" placeholder="https://example.com" required></p>
			<p><input name="user" type="text" placeholder="<?php esc_attr_e( 'Username on that site', 'lc-addons-kit-for-elementor' ); ?>" required></p>
			<p><input name="password" type="password" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Application Password from that site', 'lc-addons-kit-for-elementor' ); ?>" required></p>
			<p class="lcake-site-permissions">
				<label><input type="checkbox" name="scopes[]" value="read" checked> <?php esc_html_e( 'Read pages and posts', 'lc-addons-kit-for-elementor' ); ?></label>
				<label><input type="checkbox" name="scopes[]" value="draft"> <?php esc_html_e( 'Create drafts (never publishes)', 'lc-addons-kit-for-elementor' ); ?></label>
			</p>
			<button type="submit" class="lcake-btn lcake-btn-secondary lcake-btn-sm"><?php esc_html_e( 'Add site', 'lc-addons-kit-for-elementor' ); ?></button>
		</form>
		<?php
	}
}
