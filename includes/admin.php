<?php
/**
 * Build → Settings: open modules, admin email on sign-up, tests, reminders, workbook protection.
 * (Under Settings → Build Access before 0.9.0; the old address redirects here.)
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_submenu_page( ELB_ADMIN_MENU, 'Build settings', 'Settings', 'manage_options', 'el-build-access', 'elb_admin_page' );
}, 11 ); // after Dashboard and Test questions

/** Bookmarks to the old Settings → Build Access page. */
add_action( 'admin_init', function () {
	global $pagenow;
	if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && 'el-build-access' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
		wp_safe_redirect( elb_settings_url() );
		exit;
	}
} );

function elb_settings_url( $args = '' ) {
	return admin_url( 'admin.php?page=el-build-access' . ( $args ? '&' . $args : '' ) );
}

add_action( 'admin_post_elb_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'elb_save' );
	$open = isset( $_POST['open_slugs'] ) ? array_map( 'sanitize_title', (array) wp_unslash( $_POST['open_slugs'] ) ) : array();
	$s    = get_option( 'elb_settings', array() );
	$s    = is_array( $s ) ? $s : array();
	$s['open_slugs']   = array_values( array_filter( $open ) );
	$s['notify_admin'] = ! empty( $_POST['notify_admin'] );
	$s['tests_on']     = ! empty( $_POST['tests_on'] );
	update_option( 'elb_settings', $s );
	wp_safe_redirect( elb_settings_url( 'saved=1' ) );
	exit;
} );

add_action( 'admin_post_elb_remind_test', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'elb_remind_test' );
	$sent = elb_remind_send( get_current_user_id() );
	wp_safe_redirect( elb_settings_url( 'remind_test=' . ( $sent ? 'sent' : 'none' ) ) . '#elb-remind' );
	exit;
} );

add_action( 'admin_post_elb_workbooks', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'elb_workbooks' );
	$log = elb_protect_workbooks( ! empty( $_POST['protect'] ) );
	set_transient( 'elb_wb_log', $log, 300 );
	wp_safe_redirect( elb_settings_url( 'wb=1' ) );
	exit;
} );

function elb_admin_page() {
	$s       = elb_settings();
	$parent  = elb_parent_id();
	$modules = $parent ? get_pages(
		array(
			'parent'      => $parent,
			'sort_column' => 'menu_order,post_title',
			'post_status' => 'publish,draft,private,pending,future',
		)
	) : array();
	$members = new WP_User_Query(
		array(
			'meta_key'    => 'elb_member_since',
			'count_total' => true,
			'number'      => 1,
			'fields'      => 'ID',
		)
	);
	$log = get_transient( 'elb_wb_log' );
	delete_transient( 'elb_wb_log' );
	?>
	<div class="wrap">
		<h1>Build settings</h1>
		<?php if ( ! empty( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success"><p>Saved.</p></div>
		<?php endif; ?>
		<?php if ( $log ) : ?>
			<div class="notice notice-info"><p><?php echo implode( '<br>', array_map( 'esc_html', $log ) ); ?></p></div>
		<?php endif; ?>

		<p>
			Build page: <?php echo $parent ? '<a href="' . esc_url( get_permalink( $parent ) ) . '">' . esc_html( get_the_title( $parent ) ) . '</a>' : '<strong>not found</strong> (no page at /' . esc_html( $s['parent_slug'] ) . '/)'; ?>
			&nbsp;·&nbsp; Members who signed up through Build: <strong><?php echo (int) $members->get_total(); ?></strong>
			(<a href="<?php echo esc_url( admin_url( 'users.php?role=subscriber' ) ); ?>">see subscribers</a>)
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="elb_save">
			<?php wp_nonce_field( 'elb_save' ); ?>
			<h2>Open modules</h2>
			<p>Ticked modules are open to everyone. The rest show a preview and the sign-up card to visitors who are not logged in.</p>
			<?php foreach ( $modules as $m ) : ?>
				<label style="display:block;margin:2px 0">
					<input type="checkbox" name="open_slugs[]" value="<?php echo esc_attr( $m->post_name ); ?>" <?php checked( in_array( $m->post_name, (array) $s['open_slugs'], true ) ); ?>>
					<?php echo esc_html( get_the_title( $m ) ); ?> <code>/<?php echo esc_html( $m->post_name ); ?>/</code>
					<?php echo 'publish' !== $m->post_status ? ' <em>(' . esc_html( $m->post_status ) . ')</em>' : ''; ?>
				</label>
			<?php endforeach; ?>
			<h2>Emails</h2>
			<label><input type="checkbox" name="notify_admin" value="1" <?php checked( $s['notify_admin'] ); ?>> Email the site admin when someone creates an account</label>
			<h2>Tests</h2>
			<label><input type="checkbox" name="tests_on" value="1" <?php checked( ! empty( $s['tests_on'] ) ); ?>> Show tests to members</label>
			<p class="description">A module's test opens for members who have earned its badge, once the module has <?php echo (int) elb_test_rules()['ask']; ?> approved questions in <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ELB_QTYPE ) ); ?>">Test questions</a>. While this is off, only admins can take tests, to try them.</p>
			<?php submit_button( 'Save' ); ?>
		</form>

		<h2 id="elb-remind">Weekly reminders</h2>
		<?php
		$remind_n = new WP_User_Query( array( 'meta_key' => 'elb_remind', 'meta_value' => '1', 'count_total' => true, 'number' => 1, 'fields' => 'ID' ) );
		$test     = isset( $_GET['remind_test'] ) ? sanitize_key( $_GET['remind_test'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$next_run = wp_next_scheduled( 'elb_reminders_tick' );
		?>
		<p>Members can opt in to a weekly email from their dashboard (<em>Help me stay on track</em>). <strong><?php echo (int) $remind_n->get_total(); ?></strong> member(s) have it on.
			Next check: <?php echo $next_run ? esc_html( wp_date( 'M j, H:i', $next_run ) ) : 'not scheduled'; ?>.</p>
		<?php if ( 'sent' === $test ) : ?>
			<p class="notice notice-success" style="padding:8px 12px">A reminder was sent to your own email address.</p>
		<?php elseif ( 'none' === $test ) : ?>
			<p class="notice notice-warning" style="padding:8px 12px">Nothing sent: your account has no module that is committed but not yet earned. Commit to a module first.</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="elb_remind_test">
			<?php wp_nonce_field( 'elb_remind_test' ); ?>
			<?php submit_button( 'Send me a reminder now', 'secondary', 'submit', false ); ?>
		</form>

		<h2>Visitor addresses</h2>
		<?php
		$ra  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$cfh = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
		$ok  = $ra && elb_ip_in_ranges( $ra, elb_trusted_proxies() );
		?>
		<p>Sign-up, log-in and email limits count attempts per visitor address. For your own request just now:</p>
		<table class="widefat striped" style="max-width:720px">
			<tr><td>Connection from (REMOTE_ADDR)</td><td><code><?php echo esc_html( $ra ? $ra : 'none' ); ?></code> <?php echo $ok ? '— a Cloudflare address' : '— not a Cloudflare address'; ?></td></tr>
			<tr><td>Cloudflare's visitor header</td><td><code><?php echo esc_html( $cfh ? $cfh : 'none' ); ?></code></td></tr>
			<tr><td>Address the limits use</td><td><code><?php echo esc_html( elb_client_ip() ); ?></code></td></tr>
		</table>
		<?php if ( $cfh && ! $ok && $cfh === $ra ) : ?>
			<p class="notice notice-success" style="padding:8px 12px">The host already puts the real visitor address in REMOTE_ADDR (it matches Cloudflare's header), so limits count each visitor separately. Nothing to do.</p>
		<?php elseif ( $cfh && ! $ok ) : ?>
			<p class="notice notice-warning" style="padding:8px 12px">Cloudflare's header is present but the connection doesn't come from a Cloudflare address, so the header is ignored and every visitor may share the address above (another proxy, such as the host's, sits in between). Limits could then block real people. Add that proxy's range with the <code>elb_trusted_proxies</code> filter.</p>
		<?php endif; ?>

		<h2>Workbook files</h2>
		<p>Workbooks download through <code><?php echo esc_html( home_url( '/build-workbook/&lt;module&gt;/' ) ); ?></code>, which asks for an account on locked modules.
			Protecting moves the PDFs of locked modules out of their public upload URLs into a private folder. Open modules stay public.
			After protecting, clear the site cache (GoDaddy and Cloudflare) so cached copies of the old URLs stop being served.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<input type="hidden" name="action" value="elb_workbooks">
			<input type="hidden" name="protect" value="1">
			<?php wp_nonce_field( 'elb_workbooks' ); ?>
			<?php submit_button( 'Protect locked workbooks', 'primary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
			<input type="hidden" name="action" value="elb_workbooks">
			<?php wp_nonce_field( 'elb_workbooks' ); ?>
			<?php submit_button( 'Undo: make them public again', 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}
