<?php
/**
 * Module gating: logged-out visitors get a public teaser and the sign-up card
 * in place of the module's four steps.
 *
 * Each module page keeps its interactive kit as base64 HTML inside an Avada
 * [fusion_code] element. The filter runs before shortcodes are expanded, finds
 * that kit and swaps it for a teaser built from the kit's own "Where this fits"
 * and "Key takeaways" blocks. The full kit never leaves the server for guests,
 * whether the page is read in a browser, the REST API or an excerpt.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'the_content', 'elb_filter_content', -999 );

function elb_filter_content( $content ) {
	$post = get_post();
	if ( ! $post || ! elb_is_gated( $post ) || elb_has_access() ) {
		return $content;
	}
	return elb_teaser_content( $content, $post );
}

/** Replace the kit with the teaser. Fails closed: no kit found means no kit shown. */
function elb_teaser_content( $content, $post ) {
	$found   = false;
	$content = preg_replace_callback(
		'/\[fusion_code\]([A-Za-z0-9+\/=\s]+)\[\/fusion_code\]/',
		function ( $m ) use ( $post, &$found ) {
			$html = base64_decode( preg_replace( '/\s+/', '', $m[1] ), true );
			if ( false === $html || false === strpos( $html, 'id="elt"' ) ) {
				return $m[0];
			}
			$found = true;
			return '[fusion_code]' . base64_encode( elb_teaser_html( $html, $post ) ) . '[/fusion_code]';
		},
		$content
	);

	if ( ! $found ) {
		// Layout we don't recognise: show nothing of the module but the card.
		return elb_gate_card( $post );
	}
	return $content;
}

/** Build the teaser from the kit: its styles, the placement note, the key takeaways, then the card. */
function elb_teaser_html( $html, $post ) {
	$prev = libxml_use_internal_errors( true );
	$doc  = new DOMDocument();
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="elba-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );

	$xp   = new DOMXPath( $doc );
	$root = $xp->query( '//*[@id="elt"]' )->item( 0 );
	if ( ! $root ) {
		return elb_gate_card( $post );
	}

	$cls  = function ( $c ) {
		return ".//*[contains(concat(' ', normalize-space(@class), ' '), ' $c ')]";
	};
	$out  = '';
	foreach ( $xp->query( './/style', $root ) as $style ) {
		$out .= $doc->saveHTML( $style );
	}
	$place = $xp->query( $cls( 'elt-place' ), $root )->item( 0 );
	if ( $place ) {
		$out .= $doc->saveHTML( $place );
	}
	$take = $xp->query( $cls( 'elt-take' ), $root )->item( 0 );
	if ( $take ) {
		$out .= '<section class="elt-step elba-preview"><p class="elt-eyebrow">Preview</p>' . $doc->saveHTML( $take ) . '</section>';
	}
	$out .= elb_gate_card( $post );

	$class = $root->getAttribute( 'class' );
	return '<div id="elt" class="' . esc_attr( $class ? $class : 'elt' ) . ' elba-teaser">' . $out . '</div>';
}

/**
 * The sign-up / log-in card.
 *
 * @param WP_Post|null $post    Page the visitor is on (they return here after signing up).
 * @param string       $context 'module' on a locked module, 'landing' on the Build page.
 */
function elb_gate_card( $post = null, $context = 'module' ) {
	$post     = get_post( $post );
	$return   = $post ? get_permalink( $post ) : elb_build_url();
	$state    = elb_form_state();
	$tab      = $state['tab'] ? $state['tab'] : 'join';
	$uid      = 'elb' . wp_rand( 1000, 9999 );
	$lost_url = wp_lostpassword_url( $return );

	if ( 'landing' === $context ) {
		$eyebrow = 'Free account';
		$title   = 'Start building';
		$lede    = 'Module 1, Optimism, is open to everyone. Create a free account to open all 17 modules, each with the summary, the episode, reflection questions, a 30-day punchlist and a printable workbook.';
	} else {
		$eyebrow = 'Free with an account';
		$title   = 'Unlock the full module';
		$lede    = 'This module is part of the free Build curriculum. Create an account to open all 17 modules: the full summary, the episode, the reflection questions, your 30-day punchlist and the printable workbook.';
	}

	ob_start();
	?>
	<div class="elba-gate" id="elba-join">
		<div class="elba-gate-intro">
			<p class="elba-eyebrow"><svg class="elba-lock" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 10V7a5 5 0 0 1 10 0v3h1.5A1.5 1.5 0 0 1 20 11.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 20.5v-9A1.5 1.5 0 0 1 5.5 10H7zm2 0h6V7a3 3 0 0 0-6 0v3z"/></svg><?php echo esc_html( $eyebrow ); ?></p>
			<h2 class="elba-title"><?php echo esc_html( $title ); ?></h2>
			<p class="elba-lede"><?php echo esc_html( $lede ); ?></p>
			<ul class="elba-gets">
				<li>All 17 constants, from Optimism to Mission</li>
				<li>Printable workbooks for your desk</li>
				<li>Free, no card, takes 30 seconds</li>
			</ul>
		</div>

		<div class="elba-forms">
			<input class="elba-tab-radio elba-r-join" type="radio" name="<?php echo esc_attr( $uid ); ?>" id="<?php echo esc_attr( $uid ); ?>-join" <?php checked( 'join', $tab ); ?>>
			<input class="elba-tab-radio elba-r-login" type="radio" name="<?php echo esc_attr( $uid ); ?>" id="<?php echo esc_attr( $uid ); ?>-login" <?php checked( 'login', $tab ); ?>>
			<div class="elba-tabs" role="presentation">
				<label for="<?php echo esc_attr( $uid ); ?>-join" class="elba-tab elba-tab-join">Create account</label>
				<label for="<?php echo esc_attr( $uid ); ?>-login" class="elba-tab elba-tab-login">Log in</label>
			</div>

			<?php if ( $state['error'] ) : ?>
				<p class="elba-msg" role="alert"><?php echo esc_html( $state['error'] ); ?></p>
			<?php endif; ?>

			<form class="elba-form elba-form-join" method="post" action="<?php echo esc_url( $return ); ?>#elba-join" novalidate>
				<input type="hidden" name="elb_action" value="signup">
				<input type="hidden" name="elb_return" value="<?php echo esc_url( $return ); ?>">
				<input type="hidden" name="elb_t" value="<?php echo esc_attr( time() ); ?>">
				<div class="elba-hp" aria-hidden="true">
					<label>Leave this empty <input type="text" name="elb_website" tabindex="-1" autocomplete="off"></label>
				</div>
				<label class="elba-field"><span>First name</span>
					<input type="text" name="elb_name" required maxlength="60" autocomplete="given-name" value="<?php echo esc_attr( 'join' === $tab ? $state['name'] : '' ); ?>">
				</label>
				<label class="elba-field"><span>Email</span>
					<input type="email" name="elb_email" required maxlength="100" autocomplete="email" value="<?php echo esc_attr( 'join' === $tab ? $state['email'] : '' ); ?>">
				</label>
				<label class="elba-field"><span>Password <em>8 characters or more</em></span>
					<input type="password" name="elb_pass" required minlength="8" maxlength="200" autocomplete="new-password">
				</label>
				<button type="submit" class="elba-btn">Create free account</button>
				<p class="elba-fine">Your email is used only for your account and sign-in.</p>
			</form>

			<form class="elba-form elba-form-login" method="post" action="<?php echo esc_url( $return ); ?>#elba-join" novalidate>
				<input type="hidden" name="elb_action" value="login">
				<input type="hidden" name="elb_return" value="<?php echo esc_url( $return ); ?>">
				<label class="elba-field"><span>Email</span>
					<input type="email" name="elb_email" required maxlength="100" autocomplete="username" value="<?php echo esc_attr( 'login' === $tab ? $state['email'] : '' ); ?>">
				</label>
				<label class="elba-field"><span>Password</span>
					<input type="password" name="elb_pass" required maxlength="200" autocomplete="current-password">
				</label>
				<label class="elba-check"><input type="checkbox" name="elb_remember" value="1" checked> Keep me logged in</label>
				<button type="submit" class="elba-btn">Log in</button>
				<p class="elba-fine"><a href="<?php echo esc_url( $lost_url ); ?>">Forgot your password?</a></p>
			</form>
		</div>
	</div>
	<?php
	return trim( preg_replace( '/>\s+</', '><', ob_get_clean() ) );
}

/**
 * [el_build_account] for the landing page: the sign-up card for guests,
 * a short welcome with a log-out link for members.
 */
add_shortcode( 'el_build_account', function () {
	if ( ! elb_has_access() ) {
		return elb_gate_card( get_post(), 'landing' );
	}
	$user = wp_get_current_user();
	$name = $user->first_name ? $user->first_name : $user->display_name;
	ob_start();
	?>
	<div class="elba-welcome">
		<p class="elba-eyebrow">Your account</p>
		<p class="elba-welcome-line">Welcome back, <?php echo esc_html( $name ); ?>. All 17 modules are open to you.</p>
		<p class="elba-fine"><a href="<?php echo esc_url( wp_logout_url( elb_build_url() ) ); ?>">Log out</a></p>
	</div>
	<?php
	return trim( preg_replace( '/>\s+</', '><', ob_get_clean() ) );
} );
