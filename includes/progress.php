<?php
/**
 * Member progress: answers saved to the account, a badge per completed module,
 * and the "Your Build journey" dashboard at the top of the Build page.
 *
 * Storage: user meta `elb_progress`, keyed by module slug:
 *   array( 'f' => array( 'q1' => '…', 'ex2' => '1', … ),  // the kit's own field keys
 *          'v' => first visit (unix), 'u' => last change (unix), 'done' => completion (unix) or 0 )
 */

defined( 'ABSPATH' ) || exit;

/** The five gears and their modules, in curriculum order. */
function elb_gears() {
	return apply_filters( 'elb_gears', array(
		array( 'Heart of Leadership', array( 'optimism' => 'Optimism', 'trust' => 'Trust', 'courage' => 'Courage', 'humility' => 'Humility', 'love' => 'Love' ) ),
		array( 'Team First', array( 'inspire' => 'Inspire', 'teach-and-learn' => 'Teach & Learn', 'elevate' => 'Elevate' ) ),
		array( 'Evangelize', array( 'values' => 'Values', 'goals' => 'Goals', 'mission' => 'Mission' ) ),
		array( 'Decisive Execution', array( 'resolute' => 'Resolute', 'drive-results' => 'Drive Results', 'agile' => 'Agile' ) ),
		array( 'See Over the Horizon', array( 'engage' => 'Engage', 'challenge' => 'Challenge', 'anticipate' => 'Anticipate' ) ),
	) );
}

/** slug => array( n, name, gear index ), in order. */
function elb_modules() {
	static $m = null;
	if ( null === $m ) {
		$m = array();
		$n = 0;
		foreach ( elb_gears() as $gi => $g ) {
			foreach ( $g[1] as $slug => $name ) {
				$m[ $slug ] = array( 'n' => ++$n, 'name' => $name, 'gear' => $gi );
			}
		}
	}
	return $m;
}

/** What a module asks for, and what earns its badge. */
function elb_requirements() {
	return apply_filters( 'elb_requirements', array(
		'q'       => 5, // reflection questions in each kit
		'ex'      => 7, // punchlist actions
		'wk'      => 4, // weekly check-ins
		'need_q'  => 5, // answers needed for the badge
		'need_ex' => 2, // actions picked for the badge
	) );
}

function elb_module_url( $slug ) {
	return trailingslashit( elb_build_url() ) . $slug . '/';
}

/** A member's saved progress. */
function elb_progress_get( $user_id ) {
	$p = get_user_meta( $user_id, 'elb_progress', true );
	return is_array( $p ) ? $p : array();
}

function elb_progress_put( $user_id, $p ) {
	update_user_meta( $user_id, 'elb_progress', $p );
}

/** Counts and state for one module record. */
function elb_module_status( $rec ) {
	$req = elb_requirements();
	$f   = isset( $rec['f'] ) && is_array( $rec['f'] ) ? $rec['f'] : array();
	$c   = array( 'q' => 0, 'ex' => 0, 'wk' => 0 );
	foreach ( $f as $k => $v ) {
		if ( ! preg_match( '/^(q|ex|wk)\d+$/', $k, $m ) ) {
			continue;
		}
		if ( 'q' === $m[1] ? '' !== trim( (string) $v ) : '1' === (string) $v ) {
			$c[ $m[1] ]++;
		}
	}
	$started = ! empty( $rec['v'] ) || array_sum( $c ) > 0;
	$ready   = $c['q'] >= $req['need_q'] && $c['ex'] >= $req['need_ex'];
	$done    = ! empty( $rec['done'] );
	// Four checkpoints: opened, reflected, chose actions, badge.
	$steps = ( $started ? 1 : 0 ) + ( $c['q'] >= $req['need_q'] ? 1 : 0 ) + ( $c['ex'] >= $req['need_ex'] ? 1 : 0 ) + ( $done ? 1 : 0 );
	return array(
		'q'       => $c['q'],
		'ex'      => $c['ex'],
		'wk'      => $c['wk'],
		'started' => $started,
		'ready'   => $ready,
		'done'    => $done,
		'doneAt'  => $done ? (int) $rec['done'] : 0,
		'steps'   => $steps,
		'state'   => $done ? 'done' : ( $started ? 'progress' : 'new' ),
	);
}

/** Totals across the journey. */
function elb_journey( $user_id ) {
	$p   = elb_progress_get( $user_id );
	$out = array( 'mods' => array(), 'badges' => 0, 'started' => 0, 'q' => 0, 'ex' => 0, 'last' => '', 'lastAt' => 0 );
	foreach ( elb_modules() as $slug => $meta ) {
		$rec = isset( $p[ $slug ] ) ? $p[ $slug ] : array();
		$st  = elb_module_status( $rec );
		$out['mods'][ $slug ] = $st;
		$out['badges']       += $st['done'] ? 1 : 0;
		$out['started']      += $st['started'] ? 1 : 0;
		$out['q']            += $st['q'];
		$out['ex']           += $st['ex'];
		$u = isset( $rec['u'] ) ? (int) $rec['u'] : ( isset( $rec['v'] ) ? (int) $rec['v'] : 0 );
		if ( ! $st['done'] && $u > $out['lastAt'] ) {
			$out['lastAt'] = $u;
			$out['last']   = $slug;
		}
	}
	return $out;
}

/** The module to suggest next: the last one touched and not finished, else the first not finished. */
function elb_next_module( $j ) {
	if ( $j['last'] ) {
		return $j['last'];
	}
	foreach ( $j['mods'] as $slug => $st ) {
		if ( ! $st['done'] ) {
			return $slug;
		}
	}
	return '';
}

/* ── Badge artwork ─────────────────────────────────────────────────────────── */

/** A gear outline (10 teeth) as an SVG path, centred on 50,50. */
function elb_gear_path() {
	static $d = null;
	if ( null !== $d ) {
		return $d;
	}
	$teeth = 10;
	$ro    = 48;
	$ri    = 40;
	$pts   = array();
	for ( $i = 0; $i < $teeth; $i++ ) {
		$a = 2 * M_PI * $i / $teeth - M_PI / 2;
		$w = M_PI / $teeth; // half a tooth pitch
		foreach ( array( array( $ri, -0.55 ), array( $ro, -0.32 ), array( $ro, 0.32 ), array( $ri, 0.55 ) ) as $pt ) {
			$t     = $a + $pt[1] * $w;
			$pts[] = round( 50 + $pt[0] * cos( $t ), 1 ) . ' ' . round( 50 + $pt[0] * sin( $t ), 1 );
		}
	}
	$d = 'M' . implode( 'L', $pts ) . 'Z';
	return $d;
}

/**
 * One badge. $state: done | progress | new. $steps: 0–4 checkpoints.
 */
function elb_badge_svg( $n, $name, $state, $steps = 0, $size = 96 ) {
	$label = $name . ': ' . ( 'done' === $state ? 'badge earned' : ( 'progress' === $state ? 'in progress, ' . $steps . ' of 4 steps' : 'not started' ) );
	$gear  = elb_gear_path();
	$circ  = 2 * M_PI * 31;
	$arc   = '';
	if ( 'progress' === $state && $steps > 0 ) {
		$len = round( $circ * min( 4, $steps ) / 4, 2 );
		$arc = '<circle cx="50" cy="50" r="31" fill="none" stroke="#ff6600" stroke-width="4" stroke-linecap="round" stroke-dasharray="' . $len . ' ' . round( $circ, 2 ) . '" transform="rotate(-90 50 50)"/>';
	}
	$num = '<text x="50" y="' . ( 'done' === $state ? '50' : '57' ) . '" text-anchor="middle" font-family="Oswald, Arial Narrow, sans-serif" font-weight="700" font-size="' . ( 'done' === $state ? '22' : '24' ) . '" fill="' . ( 'done' === $state ? '#fff' : ( 'progress' === $state ? '#2b2b2b' : '#a3a8ad' ) ) . '">' . (int) $n . '</text>';
	if ( 'done' === $state ) {
		$num .= '<path d="M40 60l7 7 14-15" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>';
		$body = '<path d="' . $gear . '" fill="#ff6600"/><circle cx="50" cy="50" r="31" fill="none" stroke="#fff" stroke-opacity=".55" stroke-width="2"/>';
	} elseif ( 'progress' === $state ) {
		$body = '<path d="' . $gear . '" fill="#fff3ec" stroke="#ff6600" stroke-width="2.5"/><circle cx="50" cy="50" r="31" fill="#fff" stroke="#f5d2bd" stroke-width="4"/>' . $arc;
	} else {
		$body = '<path d="' . $gear . '" fill="#f3f4f5" stroke="#c9cdd1" stroke-width="2" stroke-dasharray="4 3"/><circle cx="50" cy="50" r="31" fill="#fff" stroke="#dfe2e5" stroke-width="2"/>';
	}
	return '<svg class="elba-badge-art" viewBox="0 0 100 100" width="' . (int) $size . '" height="' . (int) $size . '" role="img" aria-label="' . esc_attr( $label ) . '">' . $body . $num . '</svg>';
}

/** The capstone badge: all 17 modules. */
function elb_capstone_svg( $earned, $size = 120 ) {
	$gear = elb_gear_path();
	$fill = $earned ? '#2c3036' : '#f3f4f5';
	$ring = $earned ? '#ff6600' : '#c9cdd1';
	$txt  = $earned ? '#fff' : '#a3a8ad';
	return '<svg class="elba-badge-art" viewBox="0 0 100 100" width="' . (int) $size . '" height="' . (int) $size . '" role="img" aria-label="' . esc_attr( $earned ? 'Built, not born: all 17 badges earned' : 'Built, not born: earn all 17 badges to unlock' ) . '">'
		. '<path d="' . $gear . '" fill="' . $fill . '" stroke="' . $ring . '" stroke-width="3"/>'
		. '<circle cx="50" cy="50" r="31" fill="none" stroke="' . $ring . '" stroke-width="2"/>'
		. '<text x="50" y="47" text-anchor="middle" font-family="Oswald, Arial Narrow, sans-serif" font-weight="700" font-size="20" fill="' . $txt . '">17</text>'
		. '<text x="50" y="62" text-anchor="middle" font-family="Oswald, Arial Narrow, sans-serif" font-size="9" letter-spacing="1" fill="' . $txt . '">BUILT</text></svg>';
}

/* ── REST: save answers, mark complete ─────────────────────────────────────── */

add_action( 'rest_api_init', function () {
	$slug_arg = array(
		'slug' => array(
			'required'          => true,
			'validate_callback' => function ( $v ) {
				return is_string( $v ) && isset( elb_modules()[ $v ] );
			},
		),
	);
	register_rest_route( 'elb/v1', '/progress', array(
		'methods'             => 'GET',
		'permission_callback' => 'is_user_logged_in',
		'callback'            => function () {
			return rest_ensure_response( elb_journey( get_current_user_id() ) );
		},
	) );
	register_rest_route( 'elb/v1', '/progress/(?P<slug>[a-z0-9-]+)', array(
		'methods'             => 'POST',
		'permission_callback' => 'is_user_logged_in',
		'args'                => $slug_arg,
		'callback'            => 'elb_rest_save',
	) );
	register_rest_route( 'elb/v1', '/progress/(?P<slug>[a-z0-9-]+)/complete', array(
		'methods'             => 'POST',
		'permission_callback' => 'is_user_logged_in',
		'args'                => $slug_arg,
		'callback'            => 'elb_rest_complete',
	) );
} );

/** Save the fields sent (a partial or full set) and note the visit. */
function elb_rest_save( WP_REST_Request $req ) {
	$uid  = get_current_user_id();
	$slug = $req['slug'];
	$p    = elb_progress_get( $uid );
	$rec  = isset( $p[ $slug ] ) && is_array( $p[ $slug ] ) ? $p[ $slug ] : array( 'f' => array() );
	$now  = time();
	if ( empty( $rec['v'] ) ) {
		$rec['v'] = $now;
	}
	$fields  = $req->get_param( 'f' );
	$changed = false;
	if ( is_array( $fields ) ) {
		foreach ( array_slice( $fields, 0, 40, true ) as $k => $v ) {
			if ( ! is_string( $k ) || ! preg_match( '/^(q|ex|wk)([1-9]|1[0-9])$/', $k, $m ) || ! is_scalar( $v ) ) {
				continue;
			}
			$v = 'q' === $m[1] ? mb_substr( sanitize_textarea_field( (string) $v ), 0, 5000 ) : ( '1' === (string) $v ? '1' : '0' );
			if ( ! isset( $rec['f'][ $k ] ) || $rec['f'][ $k ] !== $v ) {
				$rec['f'][ $k ] = $v;
				$changed        = true;
			}
		}
	}
	if ( $changed ) {
		$rec['u'] = $now;
	}
	$p[ $slug ] = $rec;
	elb_progress_put( $uid, $p );
	return rest_ensure_response( array( 'ok' => true, 'status' => elb_module_status( $rec ), 'badges' => elb_journey( $uid )['badges'] ) );
}

/** Award (or, with undo, take back) the module's badge. */
function elb_rest_complete( WP_REST_Request $req ) {
	$uid  = get_current_user_id();
	$slug = $req['slug'];
	$p    = elb_progress_get( $uid );
	$rec  = isset( $p[ $slug ] ) && is_array( $p[ $slug ] ) ? $p[ $slug ] : array( 'f' => array(), 'v' => time() );
	if ( $req->get_param( 'undo' ) ) {
		$rec['done'] = 0;
	} else {
		$st = elb_module_status( $rec );
		if ( ! $st['ready'] ) {
			return new WP_Error( 'elb_not_ready', 'Answer the reflection questions and pick your actions first.', array( 'status' => 400, 'statusDetail' => $st ) );
		}
		if ( empty( $rec['done'] ) ) {
			$rec['done'] = time();
			do_action( 'elb_badge_earned', $uid, $slug );
		}
	}
	$rec['u']   = time();
	$p[ $slug ] = $rec;
	elb_progress_put( $uid, $p );
	$j = elb_journey( $uid );
	return rest_ensure_response( array( 'ok' => true, 'status' => elb_module_status( $rec ), 'badges' => $j['badges'] ) );
}

/* ── Module pages: sync script and completion card ─────────────────────────── */

add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'page' ) || ! is_user_logged_in() || ! elb_has_access() ) {
		return;
	}
	$post = get_queried_object();
	if ( ! $post || ! elb_is_module( $post ) || ! isset( elb_modules()[ $post->post_name ] ) ) {
		return;
	}
	$slug = $post->post_name;
	$uid  = get_current_user_id();
	$p    = elb_progress_get( $uid );
	$rec  = isset( $p[ $slug ] ) ? $p[ $slug ] : array();
	$meta = elb_modules()[ $slug ];
	$j    = elb_journey( $uid );
	$keys = array_keys( elb_modules() );
	$at   = array_search( $slug, $keys, true );
	$next = false !== $at && isset( $keys[ $at + 1 ] ) ? $keys[ $at + 1 ] : '';
	$req  = elb_requirements();

	wp_enqueue_script( 'elba-progress', ELB_URL . 'assets/elba-progress.js', array(), ELB_VERSION, true );
	wp_add_inline_script( 'elba-progress', 'window.ELBA=' . wp_json_encode( array(
		'rest'     => esc_url_raw( rest_url( 'elb/v1/progress/' . $slug ) ),
		'nonce'    => wp_create_nonce( 'wp_rest' ),
		'slug'     => $slug,
		'uid'      => (string) $uid,
		'name'     => $meta['name'],
		'n'        => $meta['n'],
		'total'    => count( $keys ),
		'saved'    => isset( $rec['f'] ) && is_array( $rec['f'] ) ? (object) $rec['f'] : new stdClass(),
		'visited'  => ! empty( $rec['v'] ),
		'done'     => ! empty( $rec['done'] ) ? wp_date( 'F j, Y', (int) $rec['done'] ) : '',
		'badges'   => $j['badges'],
		'needQ'    => $req['need_q'],
		'needEx'   => $req['need_ex'],
		'q'        => $req['q'],
		'dash'     => elb_dashboard_url(),
		'next'     => $next ? array( 'url' => elb_module_url( $next ), 'name' => elb_modules()[ $next ]['name'] ) : null,
		'badgeOn'  => elb_badge_svg( $meta['n'], $meta['name'], 'done', 4, 88 ),
		'badgeOff' => elb_badge_svg( $meta['n'], $meta['name'], 'new', 0, 88 ),
	) ) . ';', 'before' );
} );

/* ── The dashboard ─────────────────────────────────────────────────────────── */

/**
 * The Build page's "The curriculum" section (#elb-curriculum in the page's code
 * block) becomes the dashboard: the member's own progress, or for guests the same
 * layout at zero, inviting them to start (guest pages are cached, so it is the
 * same for every guest).
 * Runs before shortcodes, while the code block is still base64.
 */
add_filter( 'the_content', function ( $content ) {
	if ( ! in_the_loop() || ! is_main_query() || ! is_singular( 'page' ) ) {
		return $content;
	}
	if ( (int) get_the_ID() !== elb_parent_id() ) {
		return $content;
	}
	$dash  = elb_dashboard_html( is_user_logged_in() && elb_has_access() ? get_current_user_id() : 0 );
	$found = false;
	$out   = preg_replace_callback(
		'/\[fusion_code\]([A-Za-z0-9+\/=\s]+)\[\/fusion_code\]/',
		function ( $m ) use ( $dash, &$found ) {
			$html = base64_decode( preg_replace( '/\s+/', '', $m[1] ), true );
			if ( $found || false === $html || false === strpos( $html, 'id="elb-curriculum"' ) ) {
				return $m[0];
			}
			$html = preg_replace_callback(
				'/(<section\b[^>]*\bid="elb-curriculum"[^>]*>)(.*?)(<\/section>)/s',
				function ( $s ) use ( $dash, &$found ) {
					$found = true;
					// Keep an empty #elb-gears: the page's own script still fills it (and builds its calendar list from it).
					return $s[1] . '<div id="elb-gears" hidden></div>' . $dash . $s[3];
				},
				$html,
				1
			);
			return '[fusion_code]' . base64_encode( $html ) . '[/fusion_code]';
		},
		$content
	);
	// Layout we don't recognise: put the dashboard first instead.
	return $found ? $out : $dash . $content;
}, -998 );

/** Members land on their dashboard after logging in or signing up on the Build page. */
function elb_dashboard_url() {
	return trailingslashit( elb_build_url() ) . '#elb-curriculum';
}

/** The dashboard. $uid 0 = the guest version: same layout, no progress, sign-up prompts. */
function elb_dashboard_html( $uid ) {
	$guest = ! $uid;
	$user  = $guest ? null : get_userdata( $uid );
	$name  = $guest ? '' : ( $user->first_name ? $user->first_name : $user->display_name );
	$join  = '#elba-join';
	$j     = elb_journey( $uid );
	$mods  = elb_modules();
	$total = count( $mods );
	$req   = elb_requirements();
	$pct   = $total ? round( 100 * $j['badges'] / $total ) : 0;
	$next  = elb_next_module( $j );

	ob_start();
	?>
	<section id="elba-dash" class="elba-dash" aria-label="Your Build journey">
		<div class="elba-dash-top">
			<div class="elba-dash-hi">
				<?php if ( ! $guest && ! empty( $_GET['welcome'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
					<p class="elba-dash-hello" role="status">Your account is ready and all <?php echo (int) $total; ?> modules are open. We sent you a welcome email: please click the link in it to confirm your address.</p>
				<?php endif; ?>
				<?php echo elb_verify_notice_html( $uid ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<p class="elba-eyebrow">Your Build journey</p>
				<h2 class="elba-dash-title"><?php echo $guest ? 'Track every step, earn every badge.' : ( $j['badges'] ? esc_html( 'Keep building, ' . $name . '.' ) : esc_html( 'Welcome, ' . $name . '.' ) ); ?></h2>
				<div class="elba-meter" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $total; ?>" aria-valuenow="<?php echo (int) $j['badges']; ?>" aria-label="Badges earned">
					<span style="width:<?php echo (int) $pct; ?>%"></span>
				</div>
				<p class="elba-dash-sub"><strong><?php echo (int) $j['badges']; ?> of <?php echo (int) $total; ?></strong> badges earned<?php if ( $guest ) : ?> · <a href="<?php echo esc_url( $join ); ?>">Create a free account</a> to save your answers and track your progress here<?php endif; ?></p>
			</div>
			<ul class="elba-stats">
				<li><b><?php echo (int) $j['started']; ?></b><span>modules started</span></li>
				<li><b><?php echo (int) $j['q']; ?></b><span>reflections written</span></li>
				<li><b><?php echo (int) $j['ex']; ?></b><span>actions chosen</span></li>
			</ul>
		</div>

		<?php if ( $next ) :
			$st = $j['mods'][ $next ];
			$m  = $mods[ $next ];
			?>
			<div class="elba-next">
				<div class="elba-next-art"><?php echo elb_badge_svg( $m['n'], $m['name'], $st['state'], $st['steps'], 72 ); // phpcs:ignore ?></div>
				<div class="elba-next-body">
					<p class="elba-eyebrow"><?php echo $st['started'] ? 'Pick up where you left off' : 'Up next'; ?></p>
					<p class="elba-next-title">Module <?php echo (int) $m['n']; ?>: <?php echo esc_html( $m['name'] ); ?></p>
					<p class="elba-next-line">
						<?php if ( $guest ) : ?>
							Open to everyone: read the summary, watch or listen, reflect, then pick your 30-day actions. With a free account your answers are saved and the badge lands here.
						<?php elseif ( $st['started'] ) : ?>
							<?php echo (int) $st['q']; ?> of <?php echo (int) $req['q']; ?> reflections answered · <?php echo (int) $st['ex']; ?> of <?php echo (int) $req['need_ex']; ?> actions picked<?php echo $st['ready'] ? ' · ready for your badge' : ''; ?>
						<?php else : ?>
							Read the summary, watch or listen, reflect, then pick your 30-day actions.
						<?php endif; ?>
					</p>
				</div>
				<div class="elba-next-act">
					<a class="elba-btn" href="<?php echo esc_url( elb_module_url( $next ) ); ?>"><?php echo $st['started'] ? 'Continue' : 'Start'; ?> <?php echo esc_html( $m['name'] ); ?> →</a>
					<?php if ( $guest ) : ?>
						<a class="elba-btn elba-btn-ghost" href="<?php echo esc_url( $join ); ?>">Create a free account</a>
					<?php endif; ?>
				</div>
			</div>
		<?php else : ?>
			<div class="elba-next elba-next-all">
				<div class="elba-next-art"><?php echo elb_capstone_svg( true, 72 ); // phpcs:ignore ?></div>
				<div class="elba-next-body">
					<p class="elba-eyebrow">Journey complete</p>
					<p class="elba-next-title">All <?php echo (int) $total; ?> badges. Built, not born.</p>
					<p class="elba-next-line">Leadership is a practice, not a finish line. Revisit any module: your answers are still there.</p>
				</div>
			</div>
		<?php endif; ?>

		<div class="elba-wall">
			<?php foreach ( elb_gears() as $gi => $g ) : ?>
				<div class="elba-gear">
					<p class="elba-gear-name"><span><?php echo esc_html( ( array( '1st', '2nd', '3rd', '4th', '5th' ) )[ $gi ] ?? '' ); ?> gear</span> <?php echo esc_html( $g[0] ); ?></p>
					<ul class="elba-badges">
						<?php foreach ( $g[1] as $slug => $label ) :
							$st = $j['mods'][ $slug ];
							$m  = $mods[ $slug ];
							?>
							<li class="elba-b elba-b-<?php echo esc_attr( $st['state'] ); ?>">
								<a href="<?php echo esc_url( elb_module_url( $slug ) ); ?>">
									<?php echo elb_badge_svg( $m['n'], $m['name'], $st['state'], $st['steps'], 84 ); // phpcs:ignore ?>
									<span class="elba-b-name"><?php echo esc_html( $label ); ?></span>
									<span class="elba-b-st">
										<?php
										if ( $st['done'] ) {
											echo esc_html( 'Earned ' . wp_date( 'M j', $st['doneAt'] ) );
										} elseif ( $st['started'] ) {
											echo esc_html( $st['steps'] . ' of 4 steps' );
										} elseif ( $guest && $slug === $next ) {
											echo 'Start here';
										} else {
											echo 'Not started';
										}
										?>
									</span>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
			<div class="elba-gear elba-cap">
				<p class="elba-gear-name"><span>Capstone</span> Built, not born</p>
				<div class="elba-cap-in">
					<?php echo elb_capstone_svg( $j['badges'] >= $total, 96 ); // phpcs:ignore ?>
					<p><?php echo $j['badges'] >= $total ? 'You earned all ' . (int) $total . ' badges.' : 'Earn all ' . (int) $total . ' badges to unlock. ' . (int) ( $total - $j['badges'] ) . ' to go.'; ?></p>
				</div>
			</div>
		</div>

		<div class="elba-dash-foot">
			<ul class="elba-legend" aria-label="Badge states">
				<li><?php echo elb_badge_svg( 1, 'Example', 'done', 4, 26 ); // phpcs:ignore ?> Earned</li>
				<li><?php echo elb_badge_svg( 1, 'Example', 'progress', 2, 26 ); // phpcs:ignore ?> In progress</li>
				<li><?php echo elb_badge_svg( 1, 'Example', 'new', 0, 26 ); // phpcs:ignore ?> Not started</li>
			</ul>
			<p>
				A badge unlocks when you've answered all <?php echo (int) $req['need_q']; ?> reflection questions and picked at least <?php echo (int) $req['need_ex']; ?> actions, then marked the module complete.
				<?php if ( $guest ) : ?>
					Progress is saved with a free account, and your answers aren't shown to anyone else on the site. <a href="<?php echo esc_url( $join ); ?>">Create your account</a>
				<?php else : ?>
					Your answers are saved to your account and aren't shown to anyone else on the site. <a href="<?php echo esc_url( wp_logout_url( elb_build_url() ) ); ?>">Log out</a>
				<?php endif; ?>
			</p>
		</div>
	</section>
	<?php
	return trim( preg_replace( '/>\s+</', '><', ob_get_clean() ) );
}

/* ── Admin and privacy ─────────────────────────────────────────────────────── */

add_filter( 'manage_users_columns', function ( $cols ) {
	$cols['elb_badges'] = 'Build badges';
	return $cols;
} );
add_filter( 'manage_users_custom_column', function ( $val, $col, $user_id ) {
	if ( 'elb_badges' !== $col ) {
		return $val;
	}
	$j = elb_journey( $user_id );
	return $j['started'] ? esc_html( $j['badges'] . ' of ' . count( elb_modules() ) . ' (' . $j['started'] . ' started)' ) : '';
}, 10, 3 );

/** Tools → Export / Erase Personal Data include Build answers. */
add_filter( 'wp_privacy_personal_data_exporters', function ( $ex ) {
	$ex['el-build-access'] = array(
		'exporter_friendly_name' => 'Build answers and badges',
		'callback'               => function ( $email ) {
			$user = get_user_by( 'email', $email );
			$data = array();
			if ( $user ) {
				foreach ( elb_progress_get( $user->ID ) as $slug => $rec ) {
					$items = array();
					foreach ( (array) ( $rec['f'] ?? array() ) as $k => $v ) {
						$items[] = array( 'name' => $k, 'value' => $v );
					}
					if ( ! empty( $rec['done'] ) ) {
						$items[] = array( 'name' => 'Badge earned', 'value' => wp_date( 'Y-m-d', (int) $rec['done'] ) );
					}
					$data[] = array( 'group_id' => 'elb-build', 'group_label' => 'Build modules', 'item_id' => 'elb-' . $slug, 'data' => $items );
				}
			}
			return array( 'data' => $data, 'done' => true );
		},
	);
	return $ex;
} );
add_filter( 'wp_privacy_personal_data_erasers', function ( $er ) {
	$er['el-build-access'] = array(
		'eraser_friendly_name' => 'Build answers and badges',
		'callback'             => function ( $email ) {
			$user = get_user_by( 'email', $email );
			$had  = $user && elb_progress_get( $user->ID );
			if ( $had ) {
				delete_user_meta( $user->ID, 'elb_progress' );
			}
			return array( 'items_removed' => (bool) $had, 'items_retained' => false, 'messages' => array(), 'done' => true );
		},
	);
	return $er;
} );
