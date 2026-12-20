<?php
/**
 * Printable reports (0.8.0).
 *
 * /build-print/<module>/   Progress Tracker: the module's workbook filled in with the
 *                          member's answers, chosen actions, weekly check-ins and test
 *                          record. Once the module is complete (badge earned, and its
 *                          test passed when the module has one) it becomes the Badge
 *                          Report: a certificate page, then the full record of the work.
 * /build-print/curriculum/ Curriculum Report: every module's stars, dates and test, then
 *                          the member's work module by module. A certificate once all
 *                          badges are earned; printable at any point along the way.
 *
 * Pages are standalone (no theme), private to the signed-in member, never cached.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	add_rewrite_rule( '^build-print/([a-z0-9-]+)/?$', 'index.php?elb_print=$matches[1]', 'top' );
} );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'elb_print';
	return $vars;
} );

function elb_print_url( $what ) {
	return home_url( '/build-print/' . sanitize_title( $what ) . '/' );
}

/**
 * A module kit's text, read from its page: takeaways, behaviors, reflection
 * questions, actions and weekly habits, keyed by the field names the progress uses.
 */
function elb_module_kit( $slug ) {
	$page = elb_module_by_slug( $slug );
	if ( ! $page ) {
		return null;
	}
	$key = 'elb_kit_' . $page->ID . '_' . md5( $page->post_modified_gmt . ELB_VERSION );
	$kit = get_transient( $key );
	if ( is_array( $kit ) ) {
		return $kit;
	}
	$html = '';
	if ( preg_match_all( '/\[fusion_code[^\]]*\]([A-Za-z0-9+\/=\s]+)\[\/fusion_code\]/', $page->post_content, $m ) ) {
		foreach ( $m[1] as $b64 ) {
			$html .= (string) base64_decode( preg_replace( '/\s+/', '', $b64 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
	}
	if ( '' === $html ) {
		$html = $page->post_content;
	}
	$kit = array( 'take' => array(), 'beh' => array(), 'q' => array(), 'ex' => array(), 'wk' => array() );
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
	libxml_clear_errors();
	$xp   = new DOMXPath( $dom );
	$text = function ( $node ) {
		return trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );
	};
	$cls  = function ( $c ) {
		return "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
	};
	foreach ( $xp->query( '//*[' . $cls( 'elt-take' ) . ']//li' ) as $li ) {
		$kit['take'][] = $text( $li );
	}
	foreach ( $xp->query( '//ol[' . $cls( 'elt-beh' ) . ']/li' ) as $li ) {
		$b = $xp->query( './b', $li )->item( 0 );
		$s = $xp->query( './span', $li )->item( 0 );
		$kit['beh'][] = array( $b ? $text( $b ) : $text( $li ), $s ? $text( $s ) : '' );
	}
	foreach ( $xp->query( '//textarea[@data-k]' ) as $ta ) {
		$li = $ta->parentNode;
		$q  = '';
		foreach ( $li->childNodes as $c ) {
			if ( XML_ELEMENT_NODE !== $c->nodeType || 'textarea' !== strtolower( $c->nodeName ) ) {
				$q .= $c->textContent;
			}
		}
		$kit['q'][ $ta->getAttribute( 'data-k' ) ] = trim( preg_replace( '/\s+/u', ' ', $q ) );
	}
	foreach ( $xp->query( '//input[@type="checkbox"][@data-k]' ) as $in ) {
		$k    = $in->getAttribute( 'data-k' );
		$span = $xp->query( './following-sibling::span', $in )->item( 0 );
		$b    = $span ? $xp->query( './b', $span )->item( 0 ) : null;
		$full = $span ? $text( $span ) : $text( $in->parentNode );
		$head = $b ? $text( $b ) : '';
		$item = array( $head, trim( '' !== $head ? substr( $full, strlen( $head ) ) : $full ) );
		if ( preg_match( '/^ex\d+$/', $k ) ) {
			$kit['ex'][ $k ] = $item;
		} elseif ( preg_match( '/^wk\d+$/', $k ) ) {
			$kit['wk'][ $k ] = $item;
		}
	}
	set_transient( $key, $kit, WEEK_IN_SECONDS );
	return $kit;
}

/** The member's name as it should appear on a report. */
function elb_print_name( $uid ) {
	$u = get_userdata( $uid );
	if ( ! $u ) {
		return '';
	}
	$full = trim( $u->first_name . ' ' . $u->last_name );
	return '' !== $full ? $full : $u->display_name;
}

/** Everything a report says about one module for one member. */
function elb_print_module_data( $slug, $uid ) {
	$p    = elb_progress_get( $uid );
	$rec  = isset( $p[ $slug ] ) ? $p[ $slug ] : array();
	$st   = elb_module_status( $rec );
	$ts   = elb_test_state( $rec, $slug, $uid );
	$t    = isset( $rec['test'] ) && is_array( $rec['test'] ) ? $rec['test'] : array();
	$meta = elb_modules()[ $slug ];
	return array(
		'slug'     => $slug,
		'n'        => $meta['n'],
		'name'     => $meta['name'],
		'f'        => isset( $rec['f'] ) && is_array( $rec['f'] ) ? $rec['f'] : array(),
		'st'       => $st,
		'test'     => $ts,
		'attempts' => isset( $t['attempts'] ) ? (int) $t['attempts'] : ( $st['tested'] ? 1 : 0 ),
		'hasTest'  => $ts['available'] || $st['tested'],
		// Complete: the badge is earned, and the test passed when the module has one.
		'complete' => $st['done'] && ( $st['tested'] || ! $ts['available'] ),
	);
}

add_action( 'template_redirect', function () {
	$what = get_query_var( 'elb_print' );
	if ( ! $what ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Cache-Control: private, no-store, max-age=0' );

	$curriculum = 'curriculum' === $what;
	if ( ! $curriculum && ! isset( elb_modules()[ $what ] ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		return;
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( $curriculum ? elb_build_url() . '#elba-join' : elb_module_url( $what ) . '#elba-join', 302 );
		exit;
	}
	$uid = get_current_user_id();
	elb_refresh_badges( $uid );
	$html = $curriculum ? elb_print_curriculum_html( $uid ) : elb_print_module_html( $what, $uid );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	exit;
} );

/* ── Shared page shell ─────────────────────────────────────────────────────── */

function elb_print_shell( $title, $body, $back_url, $back_label, $extra_links = '' ) {
	ob_start();
	?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?> · Engineering Leadership</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;700&family=Raleway:ital,wght@0,400;0,600;0,700;1,400&display=swap">
<style><?php echo elb_print_css(); // phpcs:ignore ?></style>
</head>
<body>
<div class="pr-bar">
	<a class="pr-back" href="<?php echo esc_url( $back_url ); ?>">&larr; <?php echo esc_html( $back_label ); ?></a>
	<?php echo $extra_links; // phpcs:ignore ?>
	<button type="button" onclick="window.print()">Print or save as PDF</button>
</div>
<main class="pr"><?php echo $body; // phpcs:ignore ?></main>
</body>
</html>
	<?php
	return ob_get_clean();
}

function elb_print_css() {
	return '
@page { size: letter; margin: .55in .6in; }
* { box-sizing: border-box; }
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { margin: 0; background: #eceef0; color: #2b2b2b; font: 14px/1.55 Raleway, "Segoe UI", Arial, sans-serif; }
h1, h2, h3, .pr-eyebrow, .pr-brand { font-family: Oswald, "Arial Narrow", sans-serif; }
.pr-bar { position: sticky; top: 0; z-index: 2; display: flex; gap: 14px; align-items: center; justify-content: flex-end; padding: 10px 18px; background: #2c3036; }
.pr-bar a { color: #fff; text-decoration: none; font-size: 14px; }
.pr-bar .pr-back { margin-right: auto; }
.pr-bar button { padding: 8px 16px; border: 0; border-radius: 6px; background: #ff6600; color: #fff; font: 600 14px Raleway, Arial, sans-serif; cursor: pointer; }
.pr { max-width: 8.5in; margin: 24px auto; padding: .55in .6in; background: #fff; box-shadow: 0 2px 14px rgba(0,0,0,.12); }
.pr-brand { display: flex; justify-content: space-between; align-items: baseline; padding-bottom: 8px; border-bottom: 3px solid #ff6600; font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: #2c3036; }
.pr-brand span { color: #b84a00; }
.pr-eyebrow { margin: 22px 0 2px; font-size: 13px; letter-spacing: .1em; text-transform: uppercase; color: #b84a00; }
h1 { margin: 0 0 6px; font-size: 30px; line-height: 1.15; font-weight: 700; color: #2c3036; }
h2 { margin: 26px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #e3e5e8; font-size: 19px; font-weight: 500; color: #2c3036; break-after: avoid; }
h3 { margin: 18px 0 6px; font-size: 15px; font-weight: 500; color: #2c3036; break-after: avoid; }
p { margin: 0 0 8px; }
.pr-who { margin: 0 0 4px; font-size: 15px; }
.pr-muted { color: #6b7075; font-size: 12.5px; }
.pr-head { display: flex; gap: 22px; align-items: center; margin-top: 18px; }
.pr-head svg { flex: 0 0 auto; }
.pr-stars { width: 100%; margin: 14px 0 4px; border-collapse: collapse; }
.pr-stars td { padding: 7px 10px; border-top: 1px solid #eceef0; vertical-align: top; }
.pr-stars td:first-child { width: 34px; font-size: 18px; line-height: 1.1; color: #ff6600; }
.pr-stars td.off { color: #c9cdd1; }
.pr-stars b { font-family: Oswald, "Arial Narrow", sans-serif; font-weight: 500; }
.pr-q { margin: 0 0 14px; break-inside: avoid; }
.pr-q-t { font-weight: 600; }
.pr-a { margin-top: 4px; padding: 8px 12px; border-left: 3px solid #ff6600; background: #fff8f3; white-space: pre-wrap; }
.pr-lines { height: 78px; margin-top: 4px; background: repeating-linear-gradient(to bottom, transparent 0, transparent 25px, #cfd3d7 25px, #cfd3d7 26px); }
.pr-check { margin: 0; padding: 0; list-style: none; }
.pr-check li { display: flex; gap: 10px; margin: 0 0 7px; break-inside: avoid; }
.pr-box { flex: 0 0 16px; width: 16px; height: 16px; margin-top: 2px; border: 1.6px solid #8a9096; border-radius: 3px; font: 700 12px/13px Arial, sans-serif; text-align: center; color: #fff; }
.pr-box.on { border-color: #ff6600; background: #ff6600; }
.pr-check .dim { color: #6b7075; }
.pr-take { margin: 0 0 6px 18px; padding: 0; }
.pr-take li { margin: 0 0 4px; }
.pr-beh { margin: 0 0 6px 20px; padding: 0; }
.pr-beh li { margin: 0 0 6px; }
.pr-note { margin: 18px 0 0; padding: 10px 14px; border: 1px dashed #c9cdd1; border-radius: 8px; font-size: 13px; color: #5b5f63; }
.pr-break { break-before: page; height: 0; margin: 34px -.6in 30px; border-top: 10px solid #eceef0; }
.pr-cert { position: relative; padding: 36px 34px 30px; border: 3px solid #2c3036; outline: 1.5px solid #ff6600; outline-offset: -11px; text-align: center; }
.pr-cert .pr-eyebrow { margin-top: 0; }
.pr-cert h1 { font-size: 38px; margin-bottom: 14px; }
.pr-cert .pr-name { margin: 10px 0 4px; font: 500 30px/1.2 Oswald, "Arial Narrow", sans-serif; color: #b84a00; }
.pr-cert p { font-size: 15px; }
.pr-cert svg { display: block; margin: 16px auto 10px; }
.pr-cert-dates { display: flex; justify-content: center; gap: 28px; margin: 14px 0 6px; font-size: 13px; }
.pr-cert-dates b { display: block; font: 500 12px Oswald, "Arial Narrow", sans-serif; letter-spacing: .08em; text-transform: uppercase; color: #6b7075; }
.pr-cert-beh { max-width: 5.6in; margin: 14px auto 0; text-align: left; font-size: 13px; }
.pr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 10px 8px; margin: 6px 0 4px; }
.pr-grid div { text-align: center; font-size: 11.5px; line-height: 1.35; break-inside: avoid; }
.pr-grid strong { display: block; font: 500 13px Oswald, "Arial Narrow", sans-serif; }
.pr-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.pr-table th { padding: 6px 8px; text-align: left; border-bottom: 2px solid #2c3036; font: 500 12px Oswald, "Arial Narrow", sans-serif; letter-spacing: .05em; text-transform: uppercase; }
.pr-table td { padding: 6px 8px; border-bottom: 1px solid #eceef0; vertical-align: top; }
.pr-table tr { break-inside: avoid; }
.pr-mod { break-inside: avoid-page; }
.pr-foot { margin-top: 26px; padding-top: 8px; border-top: 1px solid #e3e5e8; font-size: 11.5px; color: #8a9096; }
@media print {
	body { background: #fff; }
	.pr-bar { display: none; }
	.pr { max-width: none; margin: 0; padding: 0; box-shadow: none; }
	.pr-break { margin: 0; border: 0; }
	a { color: inherit; text-decoration: none; }
}
@media (max-width: 700px) { .pr { margin: 0; padding: 22px 18px; } .pr-head { flex-direction: column; align-items: flex-start; } .pr-cert-dates { flex-direction: column; gap: 8px; } }
';
}

/* ── Pieces ────────────────────────────────────────────────────────────────── */

function elb_print_date( $ts ) {
	return $ts ? wp_date( 'F j, Y', $ts ) : '';
}

function elb_print_badge( $d, $size ) {
	$st = $d['st'];
	return elb_badge_svg( $d['n'], $d['name'], $st['state'], 'committed' === $st['state'] ? $st['wk'] : $st['steps'], $size, $st['level'], $st['tested'] );
}

/** The three-star table: what each star is for and where the member stands. */
function elb_print_stars( $d ) {
	$st  = $d['st'];
	$req = elb_requirements();
	$rows = array();

	$rows[] = array(
		$st['committed'],
		'Committed',
		$st['committed']
			? 'Committed on ' . elb_print_date( $st['committedAt'] ) . '.'
			: sprintf( '%d of %d reflections answered, %d of at least %d actions chosen. Mark the module complete once both are done.', min( $st['q'], $req['need_q'] ), $req['need_q'], $st['ex'], $req['need_ex'] ),
	);
	$rows[] = array(
		$st['done'],
		'Earned',
		$st['done']
			? 'Badge earned on ' . elb_print_date( $st['doneAt'] ) . ', with all ' . $req['need_wk'] . ' weekly check-ins ticked.'
			: sprintf( '%d of %d weekly check-ins ticked.', min( $st['wk'], $req['need_wk'] ), $req['need_wk'] ),
	);
	if ( $d['hasTest'] ) {
		$t = $d['test'];
		if ( $st['tested'] ) {
			$line = 'Passed on ' . $t['tested'] . ( null !== $t['best'] ? ', scoring ' . $t['best'] . ' of ' . $t['ask'] : '' ) . '.';
		} elseif ( $d['attempts'] ) {
			$line = 'In progress: ' . $d['attempts'] . ( 1 === $d['attempts'] ? ' attempt' : ' attempts' ) . ( null !== $t['lastScore'] ? ', last score ' . $t['lastScore'] . ' of ' . $t['ask'] . ' (' . $t['pass'] . ' to pass)' : '' ) . '.' . ( $t['retry'] ? ' Next try from ' . $t['retry'] . '.' : ' Ready to try again.' );
		} else {
			$line = 'Not taken yet: ' . $t['ask'] . ' questions on the module and its episode, ' . $t['pass'] . ' right to pass.';
		}
		$rows[] = array( $st['tested'], 'Tested', $line );
	}
	$out = '<table class="pr-stars">';
	foreach ( $rows as $r ) {
		$out .= '<tr><td class="' . ( $r[0] ? 'on' : 'off' ) . '">' . ( $r[0] ? '&#9733;' : '&#9734;' ) . '</td><td><b>' . esc_html( $r[1] ) . '</b> &middot; ' . esc_html( $r[2] ) . '</td></tr>';
	}
	return $out . '</table>';
}

function elb_print_box( $on ) {
	return '<span class="pr-box' . ( $on ? ' on' : '' ) . '" aria-label="' . ( $on ? 'ticked' : 'not ticked' ) . '">' . ( $on ? '&#10003;' : '' ) . '</span>';
}

/**
 * The work itself: reflections, actions, weekly check-ins.
 * $blank_lines: leave ruled space under unanswered questions (the tracker), or say "Not answered".
 * $chosen_only: list only the actions the member picked (the curriculum report).
 */
function elb_print_work( $d, $kit, $blank_lines = true, $chosen_only = false, $hl = 'h2' ) {
	$f   = $d['f'];
	$out = '';
	if ( $kit && $kit['q'] ) {
		$out .= "<$hl>Reflect: review questions</$hl>";
		$i = 0;
		foreach ( $kit['q'] as $k => $q ) {
			$i++;
			$a    = isset( $f[ $k ] ) ? trim( (string) $f[ $k ] ) : '';
			$out .= '<div class="pr-q"><div class="pr-q-t">' . $i . '. ' . esc_html( $q ) . '</div>'
				. ( '' !== $a ? '<div class="pr-a">' . esc_html( $a ) . '</div>' : ( $blank_lines ? '<div class="pr-lines"></div>' : '<div class="pr-muted">Not answered yet.</div>' ) )
				. '</div>';
		}
	}
	if ( $kit && $kit['ex'] ) {
		$out .= "<$hl>Act: your 30-day punchlist</$hl>";
		$items = '';
		foreach ( $kit['ex'] as $k => $e ) {
			$on = isset( $f[ $k ] ) && '1' === (string) $f[ $k ];
			if ( $chosen_only && ! $on ) {
				continue;
			}
			$items .= '<li>' . elb_print_box( $on ) . '<span' . ( $on || $chosen_only ? '' : ' class="dim"' ) . '>' . ( '' !== $e[0] ? '<strong>' . esc_html( $e[0] ) . '</strong> ' : '' ) . ( $chosen_only ? '' : esc_html( $e[1] ) ) . '</span></li>';
		}
		$out .= $items ? '<ul class="pr-check">' . $items . '</ul>' : '<p class="pr-muted">No actions chosen yet.</p>';
	}
	if ( $kit && $kit['wk'] ) {
		$out .= "<$hl>Every week: did I&hellip;</$hl><ul class=\"pr-check\">";
		foreach ( $kit['wk'] as $k => $w ) {
			$on   = isset( $f[ $k ] ) && '1' === (string) $f[ $k ];
			$out .= '<li>' . elb_print_box( $on ) . '<span>' . esc_html( trim( $w[0] . ' ' . $w[1] ) ) . '</span></li>';
		}
		$out .= '</ul>';
	}
	return $out;
}

function elb_print_brand( $right ) {
	return '<div class="pr-brand">Engineering Leadership <span>' . esc_html( $right ) . '</span></div>';
}

function elb_print_foot( $uid ) {
	return '<p class="pr-foot">Printed ' . esc_html( wp_date( 'F j, Y' ) ) . ' for ' . esc_html( elb_print_name( $uid ) ) . ' from ' . esc_html( preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ) ) . '/build. Your answers are private to your account.</p>';
}

/* ── One module: Progress Tracker or Badge Report ──────────────────────────── */

function elb_print_module_html( $slug, $uid ) {
	$d    = elb_print_module_data( $slug, $uid );
	$kit  = elb_module_kit( $slug );
	$name = elb_print_name( $uid );
	$st   = $d['st'];
	$body = '';

	if ( $d['complete'] ) {
		$title = 'Badge Report: ' . $d['name'];
		$dates = '<div class="pr-cert-dates"><div><b>Committed</b>' . esc_html( elb_print_date( $st['committedAt'] ) ) . '</div><div><b>Earned</b>' . esc_html( elb_print_date( $st['doneAt'] ) ) . '</div>'
			. ( $st['tested'] ? '<div><b>Tested</b>' . esc_html( $d['test']['tested'] ) . ( null !== $d['test']['best'] ? ' &middot; ' . (int) $d['test']['best'] . ' of ' . (int) $d['test']['ask'] : '' ) . '</div>' : '' ) . '</div>';
		$beh = '';
		if ( $kit && $kit['beh'] ) {
			$beh = '<div class="pr-cert-beh"><h3>The four behaviors practiced</h3><ol class="pr-beh">';
			foreach ( $kit['beh'] as $b ) {
				$beh .= '<li>' . esc_html( $b[0] ) . '</li>';
			}
			$beh .= '</ol></div>';
		}
		$body .= elb_print_brand( 'Build · Badge Report' )
			. '<div class="pr-cert" style="margin-top:22px">'
			. '<p class="pr-eyebrow">Badge Report</p>'
			. '<h1>Module ' . (int) $d['n'] . ': ' . esc_html( $d['name'] ) . '</h1>'
			. '<p>This records that</p><p class="pr-name">' . esc_html( $name ) . '</p>'
			. '<p>reflected on, committed to and put into practice the ' . esc_html( $d['name'] ) . ' module of the Engineering Leadership Build curriculum' . ( $st['tested'] ? ', and passed its test' : '' ) . '.</p>'
			. elb_print_badge( $d, 150 )
			. $dates . $beh
			. '</div>'
			. '<div class="pr-break"></div>'
			. elb_print_brand( 'Module ' . $d['n'] . ' · ' . $d['name'] )
			. '<p class="pr-eyebrow">The work behind the badge</p><h1>' . esc_html( $d['name'] ) . '</h1>'
			. elb_print_stars( $d )
			. elb_print_work( $d, $kit, false );
	} else {
		$title = 'Progress Tracker: ' . $d['name'];
		$take  = '';
		if ( $kit && $kit['take'] ) {
			$take = '<h2>Key takeaways</h2><ul class="pr-take">';
			foreach ( $kit['take'] as $t ) {
				$take .= '<li>' . esc_html( $t ) . '</li>';
			}
			$take .= '</ul>';
		}
		$body .= elb_print_brand( 'Build · Progress Tracker' )
			. '<div class="pr-head">' . elb_print_badge( $d, 104 ) . '<div>'
			. '<p class="pr-eyebrow" style="margin-top:0">Module ' . (int) $d['n'] . ' &middot; Progress Tracker</p>'
			. '<h1>' . esc_html( $d['name'] ) . '</h1>'
			. '<p class="pr-who">' . esc_html( $name ) . '</p>'
			. '<p class="pr-muted">' . (int) $st['level'] . ' of ' . ( $d['hasTest'] ? 3 : 2 ) . ' stars so far. The stars can be earned in any order.</p>'
			. '</div></div>'
			. elb_print_stars( $d )
			. $take
			. elb_print_work( $d, $kit, true )
			. '<p class="pr-note">Write in the blank lines, tick off check-ins as you go, then add them to the module online to keep your progress and earn the badge.</p>';
	}
	$body .= elb_print_foot( $uid );
	return elb_print_shell( $title, $body, elb_module_url( $slug ), 'Back to ' . $d['name'], '<a href="' . esc_url( elb_print_url( 'curriculum' ) ) . '">Curriculum report</a>' );
}

/* ── The whole curriculum ──────────────────────────────────────────────────── */

function elb_print_curriculum_html( $uid ) {
	$name  = elb_print_name( $uid );
	$mods  = elb_modules();
	$total = count( $mods );
	$data  = array();
	$stars = 0;
	$max   = 0;
	$earn  = 0;
	$test  = 0;
	$all   = true;
	foreach ( $mods as $slug => $m ) {
		$d             = elb_print_module_data( $slug, $uid );
		$data[ $slug ] = $d;
		$stars        += $d['st']['level'];
		$max          += $d['hasTest'] ? 3 : 2;
		$earn         += $d['st']['done'] ? 1 : 0;
		$test         += $d['st']['tested'] ? 1 : 0;
		$all           = $all && $d['complete'];
	}
	$summary_only = ! empty( $_GET['summary'] ); // phpcs:ignore WordPress.Security.NonceVerification
	$capstone     = $earn >= $total;

	$grid = '';
	foreach ( elb_gears() as $g ) {
		$grid .= '<h3>' . esc_html( $g[0] ) . '</h3><div class="pr-grid">';
		foreach ( $g[1] as $slug => $label ) {
			$d  = $data[ $slug ];
			$st = $d['st'];
			$line = $st['done'] ? 'Earned ' . wp_date( 'M j, Y', $st['doneAt'] ) : ( $st['committed'] ? 'Committed, ' . min( $st['wk'], 4 ) . ' of 4 check-ins' : ( $st['started'] ? 'In progress' : 'Not started' ) );
			if ( $st['tested'] ) {
				$line .= ' · tested';
			}
			$grid .= '<div>' . elb_print_badge( $d, 64 ) . '<strong>' . esc_html( $label ) . '</strong>' . esc_html( $line ) . '</div>';
		}
		$grid .= '</div>';
	}

	$rows = '';
	foreach ( $data as $d ) {
		$st    = $d['st'];
		$t     = $d['test'];
		$tcell = ! $d['hasTest'] ? '&mdash;' : ( $st['tested'] ? 'Passed ' . esc_html( wp_date( 'M j, Y', $st['testedAt'] ) ) . ( null !== $t['best'] ? ' (' . (int) $t['best'] . '/' . (int) $t['ask'] . ')' : '' ) : ( $d['attempts'] ? 'In progress (' . (int) $d['attempts'] . ( 1 === $d['attempts'] ? ' try' : ' tries' ) . ( null !== $t['lastScore'] ? ', last ' . (int) $t['lastScore'] . '/' . (int) $t['ask'] : '' ) . ')' : 'Not taken' ) );
		$rows .= '<tr><td>' . (int) $d['n'] . '</td><td>' . esc_html( $d['name'] ) . '</td><td>' . str_repeat( '&#9733;', $st['level'] ) . '<span style="color:#c9cdd1">' . str_repeat( '&#9734;', max( 0, ( $d['hasTest'] ? 3 : 2 ) - $st['level'] ) ) . '</span></td>'
			. '<td>' . esc_html( $st['committed'] ? wp_date( 'M j, Y', $st['committedAt'] ) : '—' ) . '</td>'
			. '<td>' . esc_html( $st['done'] ? wp_date( 'M j, Y', $st['doneAt'] ) : ( $st['committed'] ? min( $st['wk'], 4 ) . ' of 4 check-ins' : '—' ) ) . '</td>'
			. '<td>' . $tcell . '</td></tr>';
	}

	$body = elb_print_brand( 'Build · Curriculum Report' );
	if ( $capstone ) {
		$body .= '<div class="pr-cert" style="margin-top:22px"><p class="pr-eyebrow">Curriculum Report</p><h1>Built, not born</h1><p>This records that</p><p class="pr-name">' . esc_html( $name ) . '</p>'
			. '<p>earned all ' . (int) $total . ' badges of the Engineering Leadership Build curriculum, across the five gears of the 17 Constants' . ( $test ? ', and passed ' . (int) $test . ' of the module tests' : '' ) . '.</p>'
			. elb_capstone_svg( true, 150 )
			. '<p class="pr-muted">' . (int) $stars . ' of ' . (int) $max . ' stars &middot; ' . ( $all ? 'every module complete' : (int) $test . ' modules tested' ) . '</p></div><div class="pr-break"></div>'
			. elb_print_brand( 'Your badges' );
	} else {
		$body .= '<div class="pr-head">' . elb_capstone_svg( false, 96 ) . '<div><p class="pr-eyebrow" style="margin-top:0">Curriculum Report &middot; in progress</p><h1>' . esc_html( $name ) . '</h1>'
			. '<p class="pr-who"><strong>' . (int) $earn . ' of ' . (int) $total . '</strong> badges earned &middot; ' . (int) $test . ' tested &middot; ' . (int) $stars . ' of ' . (int) $max . ' stars</p>'
			. '<p class="pr-muted">Earn all ' . (int) $total . ' badges for the capstone, Built, not born. This report fills in as you go.</p></div></div>';
	}
	$body .= $grid
		. '<h2>Module by module</h2><table class="pr-table"><thead><tr><th>#</th><th>Module</th><th>Stars</th><th>Committed</th><th>Earned</th><th>Test</th></tr></thead><tbody>' . $rows . '</tbody></table>';

	if ( ! $summary_only ) {
		foreach ( $data as $slug => $d ) {
			if ( ! $d['st']['started'] && ! $d['st']['tested'] ) {
				continue;
			}
			$body .= '<div class="pr-break"></div>' . elb_print_brand( 'Module ' . $d['n'] . ' · ' . $d['name'] )
				. '<div class="pr-head">' . elb_print_badge( $d, 72 ) . '<div><p class="pr-eyebrow" style="margin-top:0">Module ' . (int) $d['n'] . '</p><h1>' . esc_html( $d['name'] ) . '</h1></div></div>'
				. elb_print_stars( $d )
				. elb_print_work( $d, elb_module_kit( $slug ), false, true, 'h3' );
		}
	}
	$body .= elb_print_foot( $uid );
	$toggle = $summary_only
		? '<a href="' . esc_url( elb_print_url( 'curriculum' ) ) . '">Include my answers</a>'
		: '<a href="' . esc_url( add_query_arg( 'summary', 1, elb_print_url( 'curriculum' ) ) ) . '">Summary only</a>';
	return elb_print_shell( $capstone ? 'Curriculum Report: Built, not born' : 'Curriculum Report', $body, elb_dashboard_url(), 'Back to your dashboard', $toggle );
}
