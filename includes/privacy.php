<?php
/**
 * Shared-computer privacy for answers kept in the browser.
 *
 * The module kit keeps answers in localStorage (`elt:<slug>:<key>`), and the
 * progress script copies a member's saved answers there. Without care, the next
 * person on the same browser would see them. So:
 *
 *  - Logging out sets a cookie; the next Build page clears every `elt:` key and the cookie.
 *  - The browser remembers whose answers it holds (`elt:owner`: a user ID, or 0 for a guest).
 *    A different member, or a guest after a member, starts clean.
 *  - Answers typed as a guest are never sent to an account without asking
 *    (see assets/elba-progress.js, which reads `window.ELB_GUARD.prev`).
 *
 * The guard runs in <head>, before the kit's own script reads localStorage.
 * Guest pages are cached, which is fine: every guest gets uid 0.
 */

defined( 'ABSPATH' ) || exit;

const ELB_CLEAR_COOKIE = 'elb_clear';

add_action( 'wp_logout', function () {
	if ( headers_sent() ) {
		return;
	}
	// Readable by script on purpose (not HttpOnly); it carries no secret.
	setcookie( ELB_CLEAR_COOKIE, '1', array(
		'expires'  => time() + YEAR_IN_SECONDS,
		'path'     => COOKIEPATH ? COOKIEPATH : '/',
		'secure'   => is_ssl(),
		'httponly' => false,
		'samesite' => 'Lax',
	) );
} );

/** The guard script, for a given user ID (0 = guest). */
function elb_guard_js( $uid ) {
	$cookie = ELB_CLEAR_COOKIE;
	$path   = COOKIEPATH ? COOKIEPATH : '/';
	return '(function(){var u="' . (int) $uid . '",ls,prev="",i,k,wipe=false;'
		. 'try{ls=window.localStorage;prev=ls.getItem("elt:owner")||"";}catch(x){return;}'
		. 'if(document.cookie.indexOf("' . $cookie . '=1")>-1){wipe=true;'
		. 'document.cookie="' . $cookie . '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=' . esc_js( $path ) . '";}'
		// Answers belonging to a member are never shown to anyone else, guest or member.
		. 'if(prev&&prev!=="0"&&prev!==u){wipe=true;}'
		. 'if(wipe){for(i=ls.length-1;i>=0;i--){k=ls.key(i);if(k&&k.indexOf("elt:")===0){ls.removeItem(k);}}prev="";}'
		. 'window.ELB_GUARD={uid:u,prev:prev,wiped:wipe};'
		. 'try{ls.setItem("elt:owner",u==="0"?(prev||"0"):u);}catch(x){}})();';
}

add_action( 'wp_head', function () {
	if ( ! is_singular( 'page' ) || ! elb_is_build_page() ) {
		return;
	}
	wp_print_inline_script_tag( elb_guard_js( is_user_logged_in() ? get_current_user_id() : 0 ), array( 'id' => 'elb-guard' ) );
}, 1 );
