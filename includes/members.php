<?php
/**
 * Keeping member accounts in the front end: no admin bar, no dashboard,
 * a welcome note after sign-up.
 */

defined( 'ABSPATH' ) || exit;

/** Members (anyone who can't edit posts) don't get the admin bar. */
add_filter( 'show_admin_bar', function ( $show ) {
	return current_user_can( 'edit_posts' ) ? $show : false;
} );

/** Members who reach wp-admin go to the Build page instead. */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || current_user_can( 'edit_posts' ) ) {
		return;
	}
	global $pagenow;
	if ( 'admin-post.php' === $pagenow ) {
		return;
	}
	wp_safe_redirect( elb_build_url() );
	exit;
} );

/** After the standard WordPress login, members land on Build too. */
add_filter( 'login_redirect', function ( $redirect, $requested, $user ) {
	if ( $user instanceof WP_User && ! $user->has_cap( 'edit_posts' ) ) {
		$admin = admin_url();
		if ( ! $requested || 0 === strpos( $redirect, $admin ) ) {
			return elb_dashboard_url();
		}
	}
	return $redirect;
}, 10, 3 );

/** A one-line welcome above the module after sign-up. */
add_filter( 'the_content', function ( $content ) {
	if ( empty( $_GET['welcome'] ) || ! is_user_logged_in() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	// On the Build page itself the welcome sits inside the dashboard.
	if ( ! is_singular( 'page' ) || ! elb_is_module( get_the_ID() ) ) {
		return $content;
	}
	$user = wp_get_current_user();
	$name = $user->first_name ? $user->first_name : $user->display_name;
	return '<div class="elba-hello" role="status">Welcome, ' . esc_html( $name ) . '. Your account is ready and all 17 modules are open. We sent you a welcome email: please click the link in it to confirm your address.</div>' . $content;
}, 20 );

/** "Member since" on the Users screen. */
add_filter( 'manage_users_columns', function ( $cols ) {
	$cols['elb_since'] = 'Build member since';
	return $cols;
} );
add_filter( 'manage_users_custom_column', function ( $val, $col, $user_id ) {
	if ( 'elb_since' !== $col ) {
		return $val;
	}
	$t = (int) get_user_meta( $user_id, 'elb_member_since', true );
	return $t ? esc_html( wp_date( get_option( 'date_format' ), $t ) ) : '';
}, 10, 3 );
