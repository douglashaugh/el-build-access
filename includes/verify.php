<?php
/**
 * Email confirmation for new members.
 *
 * Sign-up still logs the person in at once. The welcome email carries a
 * confirmation link; until it is used, user meta `elb_email_verified` is '0'.
 *
 *  - Members who joined before 0.4.0 have no such meta and count as confirmed.
 *  - Unconfirmed members can read every module and keep saving their answers.
 *  - After a grace period (7 days) workbook downloads wait for confirmation,
 *    and the full module badge always does.
 *
 * The token is random; only its hash is stored (`elb_verify_hash`), with the
 * time it was sent (`elb_verify_sent`). Links expire after 7 days; a new one
 * can be sent from the dashboard, a few times a day per address and per connection.
 */

defined( 'ABSPATH' ) || exit;

const ELB_VERIFY_TTL   = 7 * DAY_IN_SECONDS;
const ELB_VERIFY_GRACE = 7 * DAY_IN_SECONDS;

/** Has this member confirmed their email? Accounts from before 0.4.0 count as confirmed. */
function elb_email_verified( $uid ) {
	return '0' !== (string) get_user_meta( (int) $uid, 'elb_email_verified', true );
}

/** Is the grace period over for an unconfirmed member? */
function elb_verify_overdue( $uid ) {
	if ( elb_email_verified( $uid ) ) {
		return false;
	}
	$since = (int) get_user_meta( (int) $uid, 'elb_member_since', true );
	return ! $since || ( time() - $since ) > (int) apply_filters( 'elb_verify_grace', ELB_VERIFY_GRACE );
}

function elb_verify_hash( $token ) {
	return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
}

/** A fresh link for this member. Replaces any earlier one. */
function elb_verify_link( $uid ) {
	$token = wp_generate_password( 32, false, false );
	update_user_meta( $uid, 'elb_verify_hash', elb_verify_hash( $token ) );
	update_user_meta( $uid, 'elb_verify_sent', time() );
	return add_query_arg( array( 'elb_verify' => $token, 'u' => (int) $uid ), home_url( '/' ) );
}

/**
 * May another email go to this address now? At most 3 a day per address, and
 * 10 an hour per connection. Counts the send when allowed.
 */
function elb_mail_allowed( $email ) {
	$key = 'elb_mail_' . md5( strtolower( $email ) );
	$n   = (int) get_transient( $key );
	if ( $n >= (int) apply_filters( 'elb_mail_per_address', 3 ) ) {
		return false;
	}
	if ( elb_rate_limited( 'mail', 10, HOUR_IN_SECONDS ) ) {
		return false;
	}
	set_transient( $key, $n + 1, DAY_IN_SECONDS );
	return true;
}

/** Mark a new account as unconfirmed. Called by the sign-up handler. */
function elb_verify_start( $uid ) {
	update_user_meta( $uid, 'elb_email_verified', '0' );
}

/** The resend link (for the dashboard). */
function elb_verify_resend_url() {
	return wp_nonce_url( add_query_arg( 'elb_resend', '1', elb_build_url() ), 'elb_resend' );
}

/** Send the confirmation email on its own (resends). */
function elb_send_confirmation( $uid ) {
	$user = get_userdata( $uid );
	if ( ! $user || elb_email_verified( $uid ) || ! elb_mail_allowed( $user->user_email ) ) {
		return false;
	}
	$link = elb_verify_link( $uid );
	$body = "Hi {$user->first_name},\n\n"
		. "Please confirm this is your email address for Build:\n{$link}\n\n"
		. "The link works for 7 days. If you didn't create a Build account, you can ignore this email.\n\n"
		. "Engineering Leadership\n";
	return wp_mail( $user->user_email, 'Confirm your email for Build', $body );
}

add_action( 'template_redirect', function () {
	// The link in the email. Works signed in or not, on any device.
	if ( isset( $_GET['elb_verify'], $_GET['u'] ) ) {
		nocache_headers();
		$uid   = (int) $_GET['u'];
		$token = sanitize_text_field( wp_unslash( $_GET['elb_verify'] ) );
		$hash  = (string) get_user_meta( $uid, 'elb_verify_hash', true );
		$sent  = (int) get_user_meta( $uid, 'elb_verify_sent', true );
		$state = 'bad';
		if ( $uid && elb_email_verified( $uid ) && get_userdata( $uid ) ) {
			$state = 'ok';
		} elseif ( $uid && $hash && hash_equals( $hash, elb_verify_hash( $token ) ) ) {
			if ( ( time() - $sent ) > ELB_VERIFY_TTL ) {
				$state = 'expired';
			} else {
				update_user_meta( $uid, 'elb_email_verified', '1' );
				update_user_meta( $uid, 'elb_email_verified_at', time() );
				delete_user_meta( $uid, 'elb_verify_hash' );
				delete_user_meta( $uid, 'elb_verify_sent' );
				do_action( 'elb_email_verified', $uid );
				$state = 'ok';
			}
		}
		wp_safe_redirect( add_query_arg( 'verified', $state, elb_build_url() ) . '#elba-dash', 303 );
		exit;
	}

	// "Resend the confirmation email" on the dashboard.
	if ( isset( $_GET['elb_resend'] ) && is_user_logged_in() ) {
		nocache_headers();
		$ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'elb_resend' )
			&& elb_send_confirmation( get_current_user_id() );
		wp_safe_redirect( add_query_arg( 'resent', $ok ? '1' : 'no', elb_build_url() ) . '#elba-dash', 303 );
		exit;
	}
}, 5 );

/** The confirmation notice for the dashboard, or ''. */
function elb_verify_notice_html( $uid ) {
	// phpcs:disable WordPress.Security.NonceVerification
	$v      = isset( $_GET['verified'] ) ? sanitize_key( $_GET['verified'] ) : '';
	$resent = isset( $_GET['resent'] ) ? sanitize_key( $_GET['resent'] ) : '';
	// phpcs:enable
	if ( 'ok' === $v && $uid && elb_email_verified( $uid ) ) {
		return '<p class="elba-verify ok" role="status">Thanks, your email is confirmed.</p>';
	}
	if ( ! $uid ) {
		return 'ok' === $v ? '<p class="elba-verify ok" role="status">Thanks, your email is confirmed. Log in to pick up where you left off.</p>' : '';
	}
	if ( elb_email_verified( $uid ) ) {
		return '';
	}
	$user  = get_userdata( $uid );
	$lead  = 'expired' === $v ? 'That confirmation link has expired.' : ( 'bad' === $v ? 'That confirmation link didn\'t work.' : 'Please confirm your email.' );
	$what  = elb_verify_overdue( $uid )
		? 'Workbook downloads are paused, and full badges wait, until you do. Your answers keep saving.'
		: 'Click the link we sent to <strong>' . esc_html( $user->user_email ) . '</strong>. You\'ll need it for workbook downloads after your first week, and for full badges.';
	$after = '1' === $resent ? ' <span class="elba-verify-sent">Sent. Check your inbox (and spam folder).</span>'
		: ( 'no' === $resent ? ' <span class="elba-verify-sent">We couldn\'t send another just now. Please try again tomorrow.</span>' : '' );
	return '<p class="elba-verify" role="status"><strong>' . esc_html( $lead ) . '</strong> ' . $what
		. ' <a href="' . esc_url( elb_verify_resend_url() ) . '">Resend the confirmation email</a>.' . $after . '</p>';
}
