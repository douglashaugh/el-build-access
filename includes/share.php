<?php
/**
 * Share your badges (0.9.0).
 *
 * LinkedIn, Facebook and X show a link preview, so a shared badge needs a public page.
 * Members opt in: the first share creates a random key, and
 *
 * /build-badge/<key>/<module>/     shows one earned badge: name, stars, dates, the four behaviors;
 * /build-badge/<key>/curriculum/   shows every badge earned so far (or the capstone).
 *
 * Never the member's answers. The preview image is drawn in the member's browser
 * (canvas, 1200×630 PNG) and stored in uploads/elb-share/. "Stop sharing" deletes the
 * key and the images, so every old link stops working.
 */

defined( 'ABSPATH' ) || exit;

const ELB_SHARE_META = 'elb_share_key';

add_action( 'init', function () {
	add_rewrite_rule( '^build-badge/([a-f0-9]{12})/([a-z0-9-]+)/?$', 'index.php?elb_share_key=$matches[1]&elb_share_what=$matches[2]', 'top' );
} );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'elb_share_key';
	$vars[] = 'elb_share_what';
	return $vars;
} );

/* ── Keys ──────────────────────────────────────────────────────────────────── */

/** The member's share key; with $create, make one if sharing is off. */
function elb_share_key( $uid, $create = false ) {
	$key = (string) get_user_meta( $uid, ELB_SHARE_META, true );
	if ( '' === $key && $create && $uid ) {
		$key = bin2hex( random_bytes( 6 ) );
		update_user_meta( $uid, ELB_SHARE_META, $key );
	}
	return preg_match( '/^[a-f0-9]{12}$/', $key ) ? $key : '';
}

function elb_share_user( $key ) {
	if ( ! preg_match( '/^[a-f0-9]{12}$/', (string) $key ) ) {
		return 0;
	}
	$ids = get_users( array( 'meta_key' => ELB_SHARE_META, 'meta_value' => $key, 'number' => 1, 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	return $ids ? (int) $ids[0] : 0;
}

function elb_share_url( $uid, $what ) {
	$key = elb_share_key( $uid );
	return $key ? home_url( '/build-badge/' . $key . '/' . sanitize_title( $what ) . '/' ) : '';
}

/** Stop sharing: the key and every preview image go, so old links 404. */
function elb_share_stop( $uid ) {
	$key = elb_share_key( $uid );
	if ( $key ) {
		foreach ( (array) glob( elb_share_dir() . $key . '-*.png' ) as $f ) {
			wp_delete_file( $f );
		}
	}
	delete_user_meta( $uid, ELB_SHARE_META );
}

/* ── What a share says ─────────────────────────────────────────────────────── */

/**
 * The public facts for one share, or null if there is nothing to share yet
 * (a module whose badge isn't earned, a curriculum with no badges).
 */
function elb_share_card( $what, $uid ) {
	$name = elb_print_name( $uid );
	$site = preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( home_url() ) );
	if ( 'curriculum' === $what ) {
		$j     = elb_journey( $uid );
		$total = count( elb_modules() );
		if ( $j['badges'] < 1 ) {
			return null;
		}
		$svgs = array();
		$got  = array();
		foreach ( elb_modules() as $slug => $m ) {
			$st     = $j['mods'][ $slug ];
			$got[]  = (bool) $st['done'];
			$svgs[] = $st['done']
				? elb_badge_svg( $m['n'], $m['name'], 'done', 4, 96, $st['level'], $st['tested'] )
				: elb_badge_svg( $m['n'], $m['name'], 'new', 0, 96, 0, false ); // only earned badges are shown as such
		}
		$all = $j['badges'] >= $total;
		return array(
			'kind'     => 'curriculum',
			'name'     => $name,
			'title'    => $all ? 'Built, not born' : $j['badges'] . ' of ' . $total . ' badges',
			'kicker'   => $all ? 'Curriculum complete' : 'Badges earned',
			'line2'    => 'The Engineering Leadership Build curriculum',
			'headline' => $all ? 'earned all ' . $total . ' badges' : 'has earned ' . $j['badges'] . ' of ' . $total . ' badges',
			'sub'      => $all ? 'Built, not born: the Engineering Leadership Build curriculum, complete.' : 'In the Engineering Leadership Build curriculum: one badge for each of the 17 Constants.',
			'stars'    => '',
			'date'     => $j['tested'] ? $j['tested'] . ' module ' . ( 1 === $j['tested'] ? 'test' : 'tests' ) . ' passed' : '',
			'text'     => $all ? 'I earned all ' . $total . ' badges of the Engineering Leadership Build curriculum. Built, not born.' : 'I\'ve earned ' . $j['badges'] . ' of ' . $total . ' badges in the Engineering Leadership Build curriculum.',
			'cert'     => $all ? 'Engineering Leadership Build: Built, not born' : '',
			'issued'   => $all ? max( array_map( function ( $s ) { return (int) $s['doneAt']; }, $j['mods'] ) ) : 0,
			'svg'      => $all ? elb_capstone_svg( true, 300 ) : '',
			'svgs'     => $svgs,
			'got'      => $got,
			'beh'      => array(),
			'site'     => $site,
		);
	}
	if ( ! isset( elb_modules()[ $what ] ) ) {
		return null;
	}
	$d  = elb_print_module_data( $what, $uid );
	$st = $d['st'];
	if ( ! $st['done'] ) {
		return null;
	}
	$names = array( 'Committed', 'Earned' );
	if ( $st['tested'] ) {
		$names[] = 'Tested';
	}
	$max = $d['hasTest'] ? 3 : 2;
	$kit = elb_module_kit( $what );
	return array(
		'kind'     => 'module',
		'name'     => $name,
		'title'    => $d['name'],
		'kicker'   => $st['tested'] ? 'Badge earned · test passed' : 'Badge earned',
		'line2'    => 'Module ' . $d['n'] . ' of ' . count( elb_modules() ) . ' · ' . elb_gears()[ elb_modules()[ $what ]['gear'] ][0],
		'headline' => 'earned the ' . $d['name'] . ' badge',
		'sub'      => 'Module ' . $d['n'] . ' of the Engineering Leadership Build curriculum.',
		'stars'    => $st['level'] . ' of ' . $max . ' stars: ' . implode( ', ', $names ),
		'level'    => $st['level'],
		'max'      => $max,
		'date'     => 'Earned ' . elb_print_date( $st['doneAt'] ) . ( $st['tested'] ? ' · test passed ' . $d['test']['tested'] : '' ),
		'text'     => 'I earned the ' . $d['name'] . ' badge in the Engineering Leadership Build curriculum.',
		'cert'     => 'Engineering Leadership Build: ' . $d['name'] . ' badge',
		'issued'   => (int) $st['doneAt'],
		'svg'      => elb_print_badge( $d, 300 ),
		'svgs'     => array(),
		'beh'      => $kit && $kit['beh'] ? array_map( function ( $b ) { return $b[0]; }, $kit['beh'] ) : array(),
		'site'     => $site,
	);
}

/* ── Preview images ────────────────────────────────────────────────────────── */

function elb_share_dir() {
	return trailingslashit( wp_upload_dir()['basedir'] ) . 'elb-share/';
}

function elb_share_image_file( $uid, $what ) {
	$key = elb_share_key( $uid );
	return $key ? elb_share_dir() . $key . '-' . sanitize_title( $what ) . '.png' : '';
}

function elb_share_image_url( $uid, $what ) {
	$f = elb_share_image_file( $uid, $what );
	if ( ! $f || ! file_exists( $f ) ) {
		return '';
	}
	return trailingslashit( wp_upload_dir()['baseurl'] ) . 'elb-share/' . basename( $f ) . '?v=' . filemtime( $f );
}

/** Store the browser-drawn preview: a 1200×630 PNG as a data URL. */
function elb_share_save_image( $uid, $what, $data ) {
	$f = elb_share_image_file( $uid, $what );
	if ( ! $f ) {
		return new WP_Error( 'elb_share_off', 'Sharing is off.', array( 'status' => 400 ) );
	}
	$prefix = 'data:image/png;base64,';
	$bin    = is_string( $data ) && 0 === strpos( $data, $prefix ) ? base64_decode( substr( $data, strlen( $prefix ) ), true ) : false;
	if ( false === $bin || strlen( $bin ) > 2 * MB_IN_BYTES || "\x89PNG" !== substr( $bin, 0, 4 ) ) {
		return new WP_Error( 'elb_share_image', 'That image can\'t be used.', array( 'status' => 400 ) );
	}
	$size = getimagesizefromstring( $bin );
	if ( ! $size || 1200 !== (int) $size[0] || 630 !== (int) $size[1] ) {
		return new WP_Error( 'elb_share_image', 'That image can\'t be used.', array( 'status' => 400 ) );
	}
	$dir = elb_share_dir();
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		file_put_contents( $dir . 'index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	if ( false === file_put_contents( $f, $bin ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return new WP_Error( 'elb_share_image', 'The image couldn\'t be saved.', array( 'status' => 500 ) );
	}
	return true;
}

/* ── REST ──────────────────────────────────────────────────────────────────── */

/** What the share panel needs: the link, the words and the badge art to draw. */
function elb_share_payload( $what, $uid ) {
	$card = elb_share_card( $what, $uid );
	if ( ! $card ) {
		return null;
	}
	$card['url'] = elb_share_url( $uid, $what );
	return $card;
}

add_action( 'rest_api_init', function () {
	$what = array(
		'what' => array(
			'validate_callback' => function ( $v ) {
				return 'curriculum' === $v || isset( elb_modules()[ $v ] );
			},
		),
	);
	$member = function () {
		return is_user_logged_in();
	};
	register_rest_route( 'elb/v1', '/share/(?P<what>[a-z0-9-]+)', array(
		'methods'             => 'POST',
		'args'                => $what,
		'permission_callback' => $member,
		'callback'            => function ( WP_REST_Request $req ) {
			$uid = get_current_user_id();
			if ( ! elb_share_card( $req['what'], $uid ) ) {
				return new WP_Error( 'elb_share_nothing', 'There\'s no badge to share here yet.', array( 'status' => 400 ) );
			}
			elb_share_key( $uid, true );
			return rest_ensure_response( elb_share_payload( $req['what'], $uid ) );
		},
	) );
	register_rest_route( 'elb/v1', '/share/(?P<what>[a-z0-9-]+)/image', array(
		'methods'             => 'POST',
		'args'                => $what,
		'permission_callback' => $member,
		'callback'            => function ( WP_REST_Request $req ) {
			$uid = get_current_user_id();
			if ( ! elb_share_card( $req['what'], $uid ) ) {
				return new WP_Error( 'elb_share_nothing', 'There\'s no badge to share here yet.', array( 'status' => 400 ) );
			}
			$ok = elb_share_save_image( $uid, $req['what'], $req->get_param( 'png' ) );
			return is_wp_error( $ok ) ? $ok : rest_ensure_response( array( 'image' => elb_share_image_url( $uid, $req['what'] ) ) );
		},
	) );
	register_rest_route( 'elb/v1', '/share', array(
		'methods'             => 'DELETE',
		'permission_callback' => $member,
		'callback'            => function () {
			elb_share_stop( get_current_user_id() );
			return rest_ensure_response( array( 'on' => false ) );
		},
	) );
} );

/** The share script and its settings, for a page that has share links. */
function elb_share_enqueue() {
	if ( ! is_user_logged_in() ) {
		return;
	}
	wp_enqueue_script( 'elba-share', ELB_URL . 'assets/elba-share.js', array(), ELB_VERSION, true );
	wp_add_inline_script( 'elba-share', 'window.ELBA_SHARE=' . wp_json_encode( array(
		'rest'  => esc_url_raw( rest_url( 'elb/v1/share' ) ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
		'on'    => '' !== elb_share_key( get_current_user_id() ),
	) ) . ';', 'before' );
}

/** The dashboard (the Build page) has a "Share your badges" link for members. */
add_action( 'wp_enqueue_scripts', function () {
	if ( is_singular( 'page' ) && (int) get_queried_object_id() === elb_parent_id() && elb_has_access() ) {
		elb_share_enqueue();
	}
} );

/* ── The public badge page ─────────────────────────────────────────────────── */

add_action( 'template_redirect', function () {
	$key = get_query_var( 'elb_share_key' );
	if ( ! $key ) {
		return;
	}
	$what = (string) get_query_var( 'elb_share_what' );
	$uid  = elb_share_user( $key );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Cache-Control: no-cache, max-age=0' );
	header( 'Content-Type: text/html; charset=utf-8' );
	if ( $uid ) {
		elb_refresh_badges( $uid );
	}
	$card = $uid ? elb_share_card( $what, $uid ) : null;
	if ( ! $card ) {
		status_header( 404 );
		echo elb_share_page_html( null, 0, $what ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
	status_header( 200 );
	echo elb_share_page_html( $card, $uid, $what ); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
} );

function elb_share_page_html( $card, $uid, $what ) {
	$build = elb_build_url();
	if ( ! $card ) {
		$title = 'Badge not shared';
		$main  = '<div class="sh-card sh-gone"><h1>This badge page isn\'t shared</h1><p>The link may be old, or its owner stopped sharing.</p></div>';
		$og    = '';
	} else {
		$title = $card['name'] . ' ' . $card['headline'];
		$url   = elb_share_url( $uid, $what );
		$img   = elb_share_image_url( $uid, $what );
		$og    = '<meta property="og:type" content="website">'
			. '<meta property="og:site_name" content="Engineering Leadership">'
			. '<meta property="og:title" content="' . esc_attr( $title ) . '">'
			. '<meta property="og:description" content="' . esc_attr( $card['sub'] ) . '">'
			. '<meta property="og:url" content="' . esc_url( $url ) . '">'
			. ( $img ? '<meta property="og:image" content="' . esc_url( $img ) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:image:alt" content="' . esc_attr( $title ) . '">' : '' )
			. '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . '">'
			. '<meta name="twitter:title" content="' . esc_attr( $title ) . '">'
			. '<meta name="twitter:description" content="' . esc_attr( $card['sub'] ) . '">'
			. ( $img ? '<meta name="twitter:image" content="' . esc_url( $img ) . '">' : '' )
			. '<meta name="description" content="' . esc_attr( $card['sub'] ) . '">';
		if ( 'curriculum' === $card['kind'] ) {
			$art = $card['svg'] ? '<div class="sh-art">' . $card['svg'] . '</div>' : '';
			$art .= '<div class="sh-grid">' . implode( '', $card['svgs'] ) . '</div>';
		} else {
			$art = '<div class="sh-art">' . $card['svg'] . '</div>';
		}
		$beh = '';
		if ( $card['beh'] ) {
			$beh = '<div class="sh-beh"><h2>The four behaviors practiced</h2><ol>';
			foreach ( $card['beh'] as $b ) {
				$beh .= '<li>' . esc_html( $b ) . '</li>';
			}
			$beh .= '</ol></div>';
		}
		$main = '<div class="sh-card">' . $art
			. '<p class="sh-eyebrow">Engineering Leadership &middot; Build</p>'
			. '<h1><span>' . esc_html( $card['name'] ) . '</span> ' . esc_html( $card['headline'] ) . '</h1>'
			. '<p class="sh-sub">' . esc_html( $card['sub'] ) . '</p>'
			. ( $card['stars'] ? '<p class="sh-stars"><b aria-hidden="true">' . str_repeat( '&#9733;', (int) $card['level'] ) . '<i>' . str_repeat( '&#9734;', max( 0, (int) $card['max'] - (int) $card['level'] ) ) . '</i></b> ' . esc_html( $card['stars'] ) . '</p>' : '' )
			. ( $card['date'] ? '<p class="sh-date">' . esc_html( $card['date'] ) . '</p>' : '' )
			. $beh . '</div>';
	}
	$main .= '<div class="sh-cta"><p><b>The Build curriculum</b> turns the 17 Constants of engineering leadership into practice: reflect, commit, live it at your own pace, and earn a badge for each. Free to join.</p><a href="' . esc_url( $build ) . '">Start building &rarr;</a></div>';

	ob_start();
	?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?> · Engineering Leadership</title>
<?php echo $og; // phpcs:ignore ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;700&family=Raleway:wght@400;600;700&display=swap">
<style>
* { box-sizing: border-box; }
body { margin: 0; background: #eceef0; color: #2b2b2b; font: 16px/1.6 Raleway, "Segoe UI", Arial, sans-serif; }
h1, h2, .sh-eyebrow, .sh-top { font-family: Oswald, "Arial Narrow", sans-serif; }
.sh-top { background: #2c3036; color: #fff; padding: 12px 20px; font-size: 18px; letter-spacing: .5px; }
.sh-top a { color: #fff; text-decoration: none; }
.sh-top span { color: #ff6600; }
main { max-width: 760px; margin: 28px auto; padding: 0 16px; }
.sh-card { background: #fff; border-top: 6px solid #ff6600; border-radius: 6px; padding: 32px 28px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
.sh-art svg { width: 220px; height: auto; }
.sh-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(72px, 1fr)); gap: 8px; margin: 18px 0 6px; }
.sh-grid svg { width: 100%; height: auto; }
.sh-eyebrow { color: #b84a00; text-transform: uppercase; letter-spacing: 1.5px; font-size: 14px; margin: 18px 0 4px; }
h1 { font-size: 34px; line-height: 1.2; margin: 0 0 8px; font-weight: 500; }
h1 span { font-weight: 700; display: block; }
.sh-sub { margin: 0 0 10px; color: #4a4f54; }
.sh-stars b { color: #ff6600; font-size: 22px; letter-spacing: 2px; }
.sh-stars i { color: #c9cdd1; font-style: normal; }
.sh-stars, .sh-date { margin: 4px 0; color: #5b5f63; }
.sh-beh { text-align: left; max-width: 520px; margin: 22px auto 0; }
.sh-beh h2 { font-size: 18px; font-weight: 500; margin: 0 0 6px; }
.sh-beh ol { margin: 0; padding-left: 22px; }
.sh-cta { margin: 20px 0 40px; background: #fff3ec; border-radius: 6px; padding: 20px 24px; display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
.sh-cta p { margin: 0; flex: 1 1 320px; }
.sh-cta a { background: #ff6600; color: #fff; text-decoration: none; font-weight: 700; padding: 10px 18px; border-radius: 4px; white-space: nowrap; }
</style>
</head>
<body>
<div class="sh-top"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Engineering Leadership <span>&middot; Build</span></a></div>
<main><?php echo $main; // phpcs:ignore ?></main>
</body>
</html>
	<?php
	return ob_get_clean();
}

/** A deleted account takes its badge pages and images with it. */
add_action( 'delete_user', 'elb_share_stop' );
