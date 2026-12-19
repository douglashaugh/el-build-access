<?php
/**
 * Sign-up and log-in handling.
 *
 * The forms post back to the page they sit on. On success the visitor is
 * logged in and redirected to that page; on an error the page renders again
 * with the message and what they typed (POST responses are never cached).
 * No nonce: these forms are for logged-out visitors on pages the CDN caches,
 * where a nonce would go stale. A honeypot field, a minimum fill time and
 * per-IP rate limits keep bots out instead.
 */

defined( 'ABSPATH' ) || exit;

/** Form state for re-rendering after an error. */
function elb_form_state( $set = null ) {
	static $state = array(
		'tab'   => '',
		'error' => '',
		'name'  => '',
		'email' => '',
	);
	if ( is_array( $set ) ) {
		$state = array_merge( $state, $set );
	}
	return $state;
}

add_action( 'init', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['elb_action'] ) ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_POST['elb_action'] ) );
	if ( 'signup' === $action ) {
		elb_handle_signup();
	} elseif ( 'login' === $action ) {
		elb_handle_login();
	}
}, 20 );

/** Where to send the visitor afterwards: the posted page if it's on this site, else /build/. */
function elb_return_url() {
	$url = isset( $_POST['elb_return'] ) ? esc_url_raw( wp_unslash( $_POST['elb_return'] ) ) : '';
	return wp_validate_redirect( $url, elb_build_url() );
}

function elb_redirect( $url ) {
	// Back on the Build page itself: jump to the member's dashboard.
	$bare = strtok( $url, '?#' );
	if ( trailingslashit( $bare ) === trailingslashit( elb_build_url() ) && false === strpos( $url, '#' ) ) {
		$url .= '#elb-curriculum';
	}
	nocache_headers();
	wp_safe_redirect( $url, 303 );
	exit;
}

function elb_handle_signup() {
	$return = elb_return_url();
	if ( is_user_logged_in() ) {
		elb_redirect( $return );
	}

	$name  = isset( $_POST['elb_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['elb_name'] ) ) ) : '';
	$email = isset( $_POST['elb_email'] ) ? trim( sanitize_email( wp_unslash( $_POST['elb_email'] ) ) ) : '';
	$pass  = isset( $_POST['elb_pass'] ) ? (string) wp_unslash( $_POST['elb_pass'] ) : '';
	$fail  = function ( $msg, $tab = 'join' ) use ( $name, $email ) {
		elb_form_state( array( 'tab' => $tab, 'error' => $msg, 'name' => $name, 'email' => $email ) );
	};

	// Bots: the hidden field is filled, or the form came back too fast. Say nothing useful.
	if ( ! empty( $_POST['elb_website'] ) ) {
		elb_redirect( $return );
	}
	$t = isset( $_POST['elb_t'] ) ? (int) $_POST['elb_t'] : 0;
	if ( $t && ( time() - $t ) < 3 ) {
		$fail( 'That was quick. Please check your details and press Create free account again.' );
		return;
	}
	if ( elb_rate_limited( 'signup', 5, HOUR_IN_SECONDS ) ) {
		$fail( 'Too many new accounts from this connection. Please try again in an hour.' );
		return;
	}

	if ( '' === $name || mb_strlen( $name ) > 60 ) {
		$fail( 'Please enter your first name.' );
		return;
	}
	if ( ! is_email( $email ) || strlen( $email ) > 100 ) {
		$fail( 'Please enter a valid email address.' );
		return;
	}
	if ( strlen( $pass ) < 8 || strlen( $pass ) > 200 ) {
		$fail( 'Please choose a password of at least 8 characters.' );
		return;
	}
	if ( email_exists( $email ) ) {
		$fail( 'There is already an account for that email. Log in below, or use "Forgot your password?" to reset it.', 'login' );
		return;
	}

	$user_id = wp_insert_user(
		array(
			'user_login'   => elb_unique_login( $email ),
			'user_email'   => $email,
			'user_pass'    => $pass,
			'first_name'   => $name,
			'display_name' => $name,
			'nickname'     => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		$fail( 'Sorry, we could not create your account just now. Please try again.' );
		return;
	}

	$source = url_to_postid( $return );
	update_user_meta( $user_id, 'elb_member_since', time() );
	update_user_meta( $user_id, 'elb_signup_page', $source );
	elb_verify_start( $user_id );

	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id, true, is_ssl() );
	do_action( 'elb_member_registered', $user_id, $source );

	elb_send_welcome( $user_id, $return );
	if ( elb_settings()['notify_admin'] ) {
		elb_notify_admin( $user_id, $source );
	}

	elb_redirect( add_query_arg( 'welcome', '1', $return ) );
}

function elb_handle_login() {
	$return = elb_return_url();
	if ( is_user_logged_in() ) {
		elb_redirect( $return );
	}

	$email = isset( $_POST['elb_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['elb_email'] ) ) ) : '';
	$pass  = isset( $_POST['elb_pass'] ) ? (string) wp_unslash( $_POST['elb_pass'] ) : '';
	$fail  = function ( $msg ) use ( $email ) {
		elb_form_state( array( 'tab' => 'login', 'error' => $msg, 'email' => $email ) );
	};

	if ( elb_rate_limited( 'login', 10, 15 * MINUTE_IN_SECONDS, false ) ) {
		$fail( 'Too many attempts. Please wait 15 minutes, or reset your password.' );
		return;
	}
	if ( '' === $email || '' === $pass ) {
		$fail( 'Please enter your email and password.' );
		return;
	}

	$user = wp_signon(
		array(
			'user_login'    => $email,
			'user_password' => $pass,
			'remember'      => ! empty( $_POST['elb_remember'] ),
		),
		is_ssl()
	);
	if ( is_wp_error( $user ) ) {
		elb_rate_limited( 'login', 10, 15 * MINUTE_IN_SECONDS ); // count the failure
		$fail( 'That email and password don\'t match an account. Check them, or reset your password.' );
		return;
	}
	elb_rate_reset( 'login' );
	elb_redirect( $return );
}

/** A username from the email's local part, made unique. Members sign in with their email. */
function elb_unique_login( $email ) {
	$base = sanitize_user( strtolower( strstr( $email, '@', true ) ), true );
	$base = substr( preg_replace( '/[^a-z0-9._-]/', '', $base ), 0, 40 );
	if ( strlen( $base ) < 3 ) {
		$base = 'member';
	}
	$login = $base;
	$n     = 2;
	while ( username_exists( $login ) ) {
		$login = $base . $n++;
	}
	return $login;
}

function elb_send_welcome( $user_id, $return ) {
	$user  = get_userdata( $user_id );
	if ( ! elb_mail_allowed( $user->user_email ) ) {
		return;
	}
	$build = elb_build_url();
	$body  = "Hi {$user->first_name},\n\n"
		. "Welcome to Build. Your free account is ready and all 17 modules are open to you.\n\n"
		. "First, please confirm your email address (the link works for 7 days):\n" . elb_verify_link( $user_id ) . "\n\n"
		. "Pick up where you were:\n{$return}\n\n"
		. "The full curriculum:\n{$build}\n\n"
		. "Each module has four steps: read the summary, watch or listen to the episode, work through the reflection questions, then take on a 30-day punchlist. Every module also has a printable workbook.\n\n"
		. "You sign in with this email address. If you forget your password, you can reset it here:\n" . wp_lostpassword_url( $build ) . "\n\n"
		. "Leaders are built, not born.\n"
		. "Engineering Leadership\n";
	$body  = apply_filters( 'elb_welcome_email_body', $body, $user, $return );
	wp_mail( $user->user_email, apply_filters( 'elb_welcome_email_subject', 'Welcome to Build', $user ), $body );
}

function elb_notify_admin( $user_id, $source ) {
	$user  = get_userdata( $user_id );
	$where = $source ? get_the_title( $source ) : 'Build';
	wp_mail(
		get_option( 'admin_email' ),
		'New Build member: ' . $user->display_name,
		"{$user->display_name} created a Build account from \"{$where}\".\n\nMembers: " . admin_url( 'users.php?role=subscriber' ) . "\n"
	);
}
