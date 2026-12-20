<?php
/**
 * "Help me stay on track": opt-in weekly reminder emails (0.5.0).
 *
 * A member who turns this on gets one email a week listing the modules they have committed to
 * but not yet earned, with how many of each module's "Every week: did I…" check-ins are ticked
 * and a link straight to them. Off by default; members turn it on or off from the dashboard,
 * and every email has a one-click link to stop.
 *
 * User meta: elb_remind ('1' = on), elb_remind_last (unix time of the last weekly check).
 * WP-cron runs `elb_reminders_tick` hourly and handles a small batch of members whose week is up.
 */

defined( 'ABSPATH' ) || exit;

const ELB_REMIND_EVERY = WEEK_IN_SECONDS;
const ELB_REMIND_BATCH = 50;

function elb_remind_on( $uid ) {
	return $uid && '1' === get_user_meta( $uid, 'elb_remind', true );
}

/** Turn reminders on or off. Turning on starts the week now, so the first email comes in a week. */
function elb_remind_set( $uid, $on ) {
	if ( $on ) {
		update_user_meta( $uid, 'elb_remind', '1' );
		update_user_meta( $uid, 'elb_remind_last', time() );
	} else {
		delete_user_meta( $uid, 'elb_remind' );
		delete_user_meta( $uid, 'elb_remind_last' );
	}
}

/** Modules committed to but not yet earned: slug => [ name, url, wk ]. */
function elb_remind_modules( $uid ) {
	$req  = elb_requirements();
	$mods = elb_modules();
	$out  = array();
	foreach ( elb_progress_get( $uid ) as $slug => $rec ) {
		if ( ! is_array( $rec ) || ! isset( $mods[ $slug ] ) ) {
			continue;
		}
		$st = elb_module_status( $rec );
		if ( $st['committed'] && ! $st['done'] ) {
			$out[ $slug ] = array(
				'name' => $mods[ $slug ]['name'],
				'url'  => elb_module_url( $slug ) . '#elba-wk',
				'wk'   => min( $st['wk'], $req['need_wk'] ),
			);
		}
	}
	return $out;
}

function elb_remind_stop_key( $uid ) {
	return substr( hash_hmac( 'sha256', 'remind-stop|' . (int) $uid, wp_salt( 'auth' ) ), 0, 32 );
}

/** One-click link in each email that turns reminders off without logging in. */
function elb_remind_stop_url( $uid ) {
	return add_query_arg( array( 'elb_remind_stop' => (int) $uid, 'k' => elb_remind_stop_key( $uid ) ), home_url( '/' ) );
}

/** Send one member their reminder. Returns true when an email went out. */
/** Modules the member has started whose test is open and not yet passed (0.7.0). */
function elb_remind_tests( $uid ) {
	$mods = elb_modules();
	$out  = array();
	foreach ( elb_progress_get( $uid ) as $slug => $rec ) {
		if ( ! is_array( $rec ) || ! isset( $mods[ $slug ] ) || ! elb_module_status( $rec )['started'] ) {
			continue;
		}
		if ( elb_test_ready( $rec, $slug, $uid ) ) {
			$out[ $slug ] = array(
				'name' => $mods[ $slug ]['name'],
				'url'  => elb_module_url( $slug ) . '#elba-test',
			);
		}
	}
	return $out;
}

function elb_remind_send( $uid ) {
	$user  = get_userdata( $uid );
	$mods  = elb_remind_modules( $uid );
	$tests = elb_remind_tests( $uid );
	if ( ! $user || ( ! $mods && ! $tests ) ) {
		return false;
	}
	$req   = elb_requirements();
	$name  = $user->first_name ? $user->first_name : $user->display_name;
	$lines = array();
	foreach ( $mods as $m ) {
		$lines[] = sprintf( "- %s: %d of %d ticked\n  %s", $m['name'], $m['wk'], $req['need_wk'], $m['url'] );
	}
	$tlines = array();
	foreach ( $tests as $m ) {
		$tlines[] = sprintf( "- %s test\n  %s", $m['name'], $m['url'] );
	}
	$stop = elb_remind_stop_url( $uid );
	$body = "Hi {$name},\n\n" . "Here's your weekly check-in for Build.\n\n";
	if ( $mods ) {
		$body .= "These are the modules you've committed to, and how many of their \"Every week: did I...\" habits you've ticked:\n\n"
			. implode( "\n\n", $lines ) . "\n\n"
			. "Take a few minutes to look back on your week. Tick each habit when you've practised it, at your own pace. Each badge lands as soon as its last one is ticked.\n\n";
	}
	if ( $tests ) {
		$body .= ( 1 === count( $tests ) ? 'A test is' : 'These tests are' ) . " ready for you. Each is " . elb_test_rules()['ask'] . " questions on the module and its episode, and passing earns the module's Tested star:\n\n"
			. implode( "\n\n", $tlines ) . "\n\n";
	}
	$body .= "You're getting this because you turned on \"Help me stay on track\". To stop these emails: {$stop}\n"
		. "Or turn them off on your dashboard: " . elb_dashboard_url() . "\n\n"
		. "Engineering Leadership\n";
	$headers = array( 'List-Unsubscribe: <' . $stop . '>' );
	return wp_mail( $user->user_email, 'Your weekly Build check-in', $body, $headers );
}

/** Hourly: send to a batch of members whose week is up. */
function elb_reminders_tick( $now = null ) {
	$now  = null === $now ? time() : (int) $now;
	$uids = get_users( array(
		'fields'     => 'ID',
		'number'     => ELB_REMIND_BATCH,
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'AND',
			array( 'key' => 'elb_remind', 'value' => '1' ),
			array( 'key' => 'elb_remind_last', 'value' => $now - ELB_REMIND_EVERY, 'compare' => '<=', 'type' => 'NUMERIC' ),
		),
	) );
	$sent = 0;
	foreach ( $uids as $uid ) {
		// The week is checked either way, so a member with nothing to tick isn't emailed.
		update_user_meta( $uid, 'elb_remind_last', $now );
		if ( elb_email_verified( $uid ) && elb_remind_send( $uid ) ) {
			$sent++;
		}
	}
	return $sent;
}
add_action( 'elb_reminders_tick', 'elb_reminders_tick' );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'elb_reminders_tick' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'elb_reminders_tick' );
	}
} );

/* ── Turning reminders on and off ─────────────────────────────────────────── */

add_action( 'template_redirect', function () {
	// One-click stop from the email (no login needed; the key is tied to the account).
	if ( isset( $_GET['elb_remind_stop'], $_GET['k'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$uid = absint( $_GET['elb_remind_stop'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$k   = sanitize_text_field( wp_unslash( $_GET['k'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$ok  = $uid && hash_equals( elb_remind_stop_key( $uid ), $k );
		if ( $ok ) {
			elb_remind_set( $uid, false );
		}
		wp_safe_redirect( add_query_arg( 'remind', $ok ? 'off' : 'bad', elb_build_url() ) . '#elba-dash', 303 );
		exit;
	}
	// The dashboard switch.
	if ( isset( $_POST['elb_remind'] ) && is_user_logged_in() ) {
		check_admin_referer( 'elb_remind' );
		$on = '1' === $_POST['elb_remind'];
		elb_remind_set( get_current_user_id(), $on );
		wp_safe_redirect( add_query_arg( 'remind', $on ? 'on' : 'off', elb_build_url() ) . '#elba-remind', 303 );
		exit;
	}
}, 5 );

/** The "Help me stay on track" panel on the dashboard. */
function elb_remind_panel_html( $uid ) {
	if ( ! $uid ) {
		return '';
	}
	$on    = elb_remind_on( $uid );
	$state = isset( $_GET['remind'] ) ? sanitize_key( $_GET['remind'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$msg   = array(
		'on'  => 'Reminders are on. Your first one arrives in a week.',
		'off' => 'Reminders are off. You can turn them back on any time.',
		'bad' => 'That link didn\'t work. Use the switch below instead.',
	);
	ob_start();
	?>
	<div id="elba-remind" class="elba-remind<?php echo $on ? ' on' : ''; ?>">
		<div class="elba-remind-body">
			<p class="elba-eyebrow">Help me stay on track</p>
			<p class="elba-remind-line"><?php echo $on
				? 'Once a week we email you the modules you\'ve committed to, with how many of their weekly check-ins you\'ve ticked and a link straight to them.'
				: 'Want a nudge? Get one email a week listing the modules you\'ve committed to, with a link straight to their weekly check-ins. Optional, and you can stop any time.'; ?></p>
			<?php if ( isset( $msg[ $state ] ) ) : ?>
				<p class="elba-remind-msg" role="status"><?php echo esc_html( $msg[ $state ] ); ?></p>
			<?php endif; ?>
			<?php if ( $on && ! elb_email_verified( $uid ) ) : ?>
				<p class="elba-remind-msg">Reminders start once you've confirmed your email.</p>
			<?php endif; ?>
		</div>
		<form method="post" action="<?php echo esc_url( elb_build_url() ); ?>" class="elba-remind-form">
			<?php wp_nonce_field( 'elb_remind' ); ?>
			<input type="hidden" name="elb_remind" value="<?php echo $on ? '0' : '1'; ?>">
			<button type="submit" class="elba-btn<?php echo $on ? ' elba-btn-ghost' : ''; ?>"><?php echo $on ? 'Stop the reminders' : 'Email me weekly reminders'; ?></button>
		</form>
	</div>
	<?php
	return ob_get_clean();
}
