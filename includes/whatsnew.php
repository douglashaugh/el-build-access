<?php
/**
 * What's New: release notes for the site's features, a What's New page, and a "New" badge.
 *
 * - Release notes are a post type (Release notes in the admin menu). Each one opens with a
 *   fill-in template: a one-line summary, then What's new / Improved / Fixed, then how to use it.
 * - [el_whats_new] lists them, newest first, on the What's New page, with the help guides they link to.
 * - [el_whats_new_badge] is the "New" badge for the home page. It shows only while the latest
 *   highlighted note is recent and this visitor hasn't opened What's New since it went out.
 * - Menu links to the What's New page get a small dot while there is something unseen.
 *
 * "Seen" lives in the visitor's browser (localStorage), so the badge works on cached pages.
 */

defined( 'ABSPATH' ) || exit;

const ELW_TYPE = 'elw_release';

function elw_kinds() {
	return array(
		'new'      => 'New',
		'improved' => 'Improved',
		'fixed'    => 'Fixed',
	);
}

/** Slug of the What's New page (filterable). */
function elw_page_slug() {
	return apply_filters( 'elw_page_slug', 'whats-new' );
}

function elw_page_id() {
	static $id = null;
	if ( null === $id ) {
		$p  = get_page_by_path( elw_page_slug(), OBJECT, 'page' );
		$id = $p ? (int) $p->ID : 0;
	}
	return $id;
}

function elw_page_url() {
	return elw_page_id() ? get_permalink( elw_page_id() ) : home_url( '/' . elw_page_slug() . '/' );
}

/** Anchor for a note on the What's New page. */
function elw_anchor( $post ) {
	$post = get_post( $post );
	return 'note-' . $post->post_name;
}

// ── Post type ────────────────────────────────────────────────────────────────

add_action( 'init', function () {
	register_post_type(
		ELW_TYPE,
		array(
			'labels'             => array(
				'name'          => 'Release notes',
				'singular_name' => 'Release note',
				'menu_name'     => "What's New",
				'add_new'       => 'Add release note',
				'add_new_item'  => 'Add release note',
				'edit_item'     => 'Edit release note',
				'all_items'     => 'All release notes',
			),
			'public'             => false, // Notes are read on the What's New page, not as pages of their own.
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_rest'       => true,
			'menu_icon'          => 'dashicons-megaphone',
			'menu_position'      => 21,
			'supports'           => array( 'title', 'editor', 'excerpt', 'revisions' ),
			'capability_type'    => 'post',
			'map_meta_cap'       => true,
		)
	);
	foreach ( array( '_elw_kinds', '_elw_version', '_elw_help_page', '_elw_help_url', '_elw_help_label', '_elw_highlight' ) as $k ) {
		register_post_meta( ELW_TYPE, $k, array( 'single' => true, 'show_in_rest' => false, 'auth_callback' => function () { return current_user_can( 'edit_posts' ); } ) );
	}
} );

/** The release-note template every new note starts from. */
add_filter( 'default_content', function ( $content, $post ) {
	if ( ELW_TYPE !== $post->post_type ) {
		return $content;
	}
	return implode(
		"\n\n",
		array(
			'<p>One or two sentences, in plain words: what changed and why it matters to the reader. Start with the benefit.</p>',
			"<h3>What's new</h3>\n<ul>\n<li>Something you can do now that you couldn't before.</li>\n</ul>",
			"<h3>Improved</h3>\n<ul>\n<li>Something that works better than it did. Delete this section if there's nothing.</li>\n</ul>",
			"<h3>Fixed</h3>\n<ul>\n<li>Something that was broken and isn't. Delete this section if there's nothing.</li>\n</ul>",
			"<h3>How to use it</h3>\n<ol>\n<li>Where to go.</li>\n<li>What to click.</li>\n<li>What you'll see.</li>\n</ol>",
		)
	);
}, 10, 2 );

add_filter( 'default_excerpt', function ( $excerpt, $post ) {
	return ELW_TYPE === $post->post_type ? '' : $excerpt;
}, 10, 2 );

add_filter( 'enter_title_here', function ( $text, $post ) {
	return ELW_TYPE === $post->post_type ? 'What changed, as a headline (for example: Save your progress and earn badges)' : $text;
}, 10, 2 );

// ── Edit screen: details box ────────────────────────────────────────────────

add_action( 'add_meta_boxes_' . ELW_TYPE, function () {
	add_meta_box( 'elw_details', 'Release details', 'elw_details_box', ELW_TYPE, 'side', 'high' );
	add_meta_box( 'elw_help', 'Writing a release note', 'elw_help_box', ELW_TYPE, 'side', 'default' );
} );

function elw_details_box( $post ) {
	wp_nonce_field( 'elw_save', 'elw_nonce' );
	$kinds = (array) get_post_meta( $post->ID, '_elw_kinds', true );
	$hp    = (int) get_post_meta( $post->ID, '_elw_help_page', true );
	?>
	<p><strong>Type</strong><br>
	<?php foreach ( elw_kinds() as $k => $label ) : ?>
		<label style="margin-right:10px"><input type="checkbox" name="elw_kinds[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $kinds, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
	<?php endforeach; ?>
	</p>
	<p><label><strong>Version</strong> (optional)<br>
	<input type="text" class="widefat" name="elw_version" value="<?php echo esc_attr( get_post_meta( $post->ID, '_elw_version', true ) ); ?>" placeholder="e.g. 0.3"></label></p>
	<p><strong>Help guide</strong><br>
	<?php
	wp_dropdown_pages(
		array(
			'name'              => 'elw_help_page',
			'selected'          => $hp,
			'show_option_none'  => '— none —',
			'option_none_value' => 0,
			'post_status'       => array( 'publish', 'draft', 'private' ),
			'class'             => 'widefat',
		)
	);
	?>
	<br><label>or a link<br><input type="url" class="widefat" name="elw_help_url" value="<?php echo esc_attr( get_post_meta( $post->ID, '_elw_help_url', true ) ); ?>" placeholder="https://"></label>
	<br><label>Button text<br><input type="text" class="widefat" name="elw_help_label" value="<?php echo esc_attr( get_post_meta( $post->ID, '_elw_help_label', true ) ); ?>" placeholder="Read the guide"></label></p>
	<p><label><input type="checkbox" name="elw_highlight" value="1" <?php checked( get_post_meta( $post->ID, '_elw_highlight', true ) ); ?>> <strong>Announce on the home page</strong></label><br>
	<span class="description">Shows the "New" badge on the home page and a dot on What's New menu links, until each visitor has seen it or 45 days pass. Use it for changes readers will notice, not small fixes.</span></p>
	<?php
}

function elw_help_box() {
	?>
	<ul style="margin:0 0 0 1em;list-style:disc">
		<li><strong>Title:</strong> the change as a headline, in the reader's words.</li>
		<li><strong>Excerpt:</strong> one sentence. It's the text on the home-page badge, so keep it under 90 characters.</li>
		<li><strong>Body:</strong> keep the template's headings you need and delete the rest.</li>
		<li>Write for a reader, not a developer: what they can do now, and where.</li>
		<li>Link a help guide when the change needs steps.</li>
	</ul>
	<?php
}

add_action( 'save_post_' . ELW_TYPE, function ( $post_id ) {
	if ( ! isset( $_POST['elw_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['elw_nonce'] ) ), 'elw_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$kinds = isset( $_POST['elw_kinds'] ) ? array_values( array_intersect( array_keys( elw_kinds() ), (array) wp_unslash( $_POST['elw_kinds'] ) ) ) : array();
	update_post_meta( $post_id, '_elw_kinds', $kinds );
	update_post_meta( $post_id, '_elw_version', sanitize_text_field( wp_unslash( $_POST['elw_version'] ?? '' ) ) );
	update_post_meta( $post_id, '_elw_help_page', absint( $_POST['elw_help_page'] ?? 0 ) );
	update_post_meta( $post_id, '_elw_help_url', esc_url_raw( wp_unslash( $_POST['elw_help_url'] ?? '' ) ) );
	update_post_meta( $post_id, '_elw_help_label', sanitize_text_field( wp_unslash( $_POST['elw_help_label'] ?? '' ) ) );
	update_post_meta( $post_id, '_elw_highlight', empty( $_POST['elw_highlight'] ) ? '' : '1' );
} );

/** Admin list: type and announce columns. */
add_filter( 'manage_' . ELW_TYPE . '_posts_columns', function ( $cols ) {
	$out = array();
	foreach ( $cols as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'title' === $k ) {
			$out['elw_kinds']     = 'Type';
			$out['elw_highlight'] = 'Home badge';
		}
	}
	return $out;
} );
add_action( 'manage_' . ELW_TYPE . '_posts_custom_column', function ( $col, $id ) {
	if ( 'elw_kinds' === $col ) {
		$k = (array) get_post_meta( $id, '_elw_kinds', true );
		echo esc_html( implode( ', ', array_intersect_key( elw_kinds(), array_flip( $k ) ) ) );
	} elseif ( 'elw_highlight' === $col ) {
		echo get_post_meta( $id, '_elw_highlight', true ) ? '✓' : '';
	}
}, 10, 2 );

// ── Data for the page and the badge ─────────────────────────────────────────

function elw_help_link( $post ) {
	$pid = (int) get_post_meta( $post->ID, '_elw_help_page', true );
	$url = '';
	if ( $pid && 'publish' === get_post_status( $pid ) ) {
		$url = get_permalink( $pid );
	} elseif ( get_post_meta( $post->ID, '_elw_help_url', true ) ) {
		$url = get_post_meta( $post->ID, '_elw_help_url', true );
	}
	if ( ! $url ) {
		return null;
	}
	$label = get_post_meta( $post->ID, '_elw_help_label', true );
	return array(
		'url'   => $url,
		'label' => $label ? $label : 'Read the guide',
		'title' => $pid && 'publish' === get_post_status( $pid ) ? get_the_title( $pid ) : $label,
	);
}

/** The latest published note that is announced on the home page, if it is still recent. */
function elw_announcement( $days = 45 ) {
	$q = get_posts(
		array(
			'post_type'      => ELW_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_key'       => '_elw_highlight',
			'meta_value'     => '1',
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	if ( ! $q ) {
		return null;
	}
	$p    = $q[0];
	$time = (int) get_post_time( 'U', true, $p );
	return array(
		'id'    => $p->ID,
		'time'  => $time,
		'until' => $time + (int) $days * DAY_IN_SECONDS,
		'title' => get_the_title( $p ),
		'text'  => has_excerpt( $p ) ? get_the_excerpt( $p ) : get_the_title( $p ),
		'url'   => elw_page_url() . '#' . elw_anchor( $p ),
	);
}

// ── [el_whats_new]: the What's New page ─────────────────────────────────────

add_shortcode( 'el_whats_new', function ( $atts ) {
	$a     = shortcode_atts( array( 'limit' => 30 ), $atts );
	$notes = get_posts(
		array(
			'post_type'      => ELW_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, (int) $a['limit'] ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	elw_enqueue();
	if ( ! $notes ) {
		return '<div class="elw"><p class="elw-empty">Nothing here yet. New features and fixes will be listed here as they ship.</p></div>';
	}

	// Help guides linked from any note, once each, newest first.
	$guides = array();
	foreach ( $notes as $n ) {
		$h = elw_help_link( $n );
		if ( $h && ! isset( $guides[ $h['url'] ] ) ) {
			$guides[ $h['url'] ] = $h['title'] ? $h['title'] : get_the_title( $n );
		}
	}

	$latest = (int) get_post_time( 'U', true, $notes[0] );
	ob_start();
	?>
	<div class="elw" data-elw-latest="<?php echo esc_attr( $latest ); ?>">
		<?php if ( $guides ) : ?>
			<aside class="elw-guides" aria-label="Help guides">
				<p class="elw-eyebrow">Help guides</p>
				<ul>
					<?php foreach ( $guides as $url => $title ) : ?>
						<li><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?> →</a></li>
					<?php endforeach; ?>
				</ul>
			</aside>
		<?php endif; ?>
		<ol class="elw-list">
			<?php
			foreach ( $notes as $n ) :
				$kinds = array_intersect_key( elw_kinds(), array_flip( (array) get_post_meta( $n->ID, '_elw_kinds', true ) ) );
				$ver   = get_post_meta( $n->ID, '_elw_version', true );
				$help  = elw_help_link( $n );
				$t     = (int) get_post_time( 'U', true, $n );
				?>
				<li class="elw-note" id="<?php echo esc_attr( elw_anchor( $n ) ); ?>" data-elw-time="<?php echo esc_attr( $t ); ?>">
					<div class="elw-when">
						<time datetime="<?php echo esc_attr( get_the_date( 'c', $n ) ); ?>"><?php echo esc_html( get_the_date( 'M j, Y', $n ) ); ?></time>
						<?php if ( $ver ) : ?><span class="elw-ver">v<?php echo esc_html( ltrim( $ver, 'vV' ) ); ?></span><?php endif; ?>
					</div>
					<div class="elw-body"><div class="elw-card">
						<p class="elw-tags">
							<span class="elw-unseen" hidden>New to you</span>
							<?php foreach ( $kinds as $k => $label ) : ?>
								<span class="elw-tag elw-tag-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></span>
							<?php endforeach; ?>
						</p>
						<h2 class="elw-title"><?php echo esc_html( get_the_title( $n ) ); ?></h2>
						<div class="elw-content"><?php echo apply_filters( 'elw_note_content', wpautop( do_shortcode( $n->post_content ) ), $n ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
						<?php if ( $help ) : ?>
							<p class="elw-help"><a class="elw-btn" href="<?php echo esc_url( $help['url'] ); ?>"><?php echo esc_html( $help['label'] ); ?> →</a></p>
						<?php endif; ?>
					</div></div>
				</li>
			<?php endforeach; ?>
		</ol>
	</div>
	<?php
	return ob_get_clean();
} );

/** Note bodies are written in the block or classic editor; strip block comments the same way the_content does. */
add_filter( 'elw_note_content', function ( $html ) {
	return function_exists( 'do_blocks' ) ? do_blocks( $html ) : $html;
}, 5 );

// ── [el_whats_new_badge]: the home-page badge ───────────────────────────────

add_shortcode( 'el_whats_new_badge', function ( $atts ) {
	$a = shortcode_atts( array( 'days' => 45, 'label' => 'New' ), $atts );
	$n = elw_announcement( (int) $a['days'] );
	if ( ! $n || time() > $n['until'] ) {
		return '';
	}
	elw_enqueue();
	// Hidden until the script confirms this visitor hasn't seen it (cached pages stay correct).
	return sprintf(
		'<a class="elw-badge" href="%1$s" data-elw-time="%2$d" data-elw-until="%3$d" hidden><span class="elw-badge-k">%4$s</span><span class="elw-badge-t">%5$s</span><span class="elw-badge-go" aria-hidden="true">→</span></a>',
		esc_url( $n['url'] ),
		$n['time'],
		$n['until'],
		esc_html( $a['label'] ),
		esc_html( $n['text'] )
	);
} );

// ── Assets ──────────────────────────────────────────────────────────────────

function elw_enqueue() {
	wp_enqueue_style( 'elw', ELB_URL . 'assets/elw.css', array(), ELB_VERSION );
	wp_enqueue_script( 'elw', ELB_URL . 'assets/elw.js', array(), ELB_VERSION, true );
}

/** Load early on pages that use the shortcodes (no flash), and the small script everywhere for menu dots. */
add_action( 'wp_enqueue_scripts', function () {
	$post = get_post();
	if ( is_singular() && $post && ( has_shortcode( $post->post_content, 'el_whats_new' ) || has_shortcode( $post->post_content, 'el_whats_new_badge' ) || false !== strpos( $post->post_content, 'el-guide' ) ) ) {
		elw_enqueue();
	} elseif ( is_front_page() ) {
		elw_enqueue();
	}
	$n = elw_announcement();
	if ( ! wp_script_is( 'elw', 'enqueued' ) ) {
		wp_enqueue_script( 'elw', ELB_URL . 'assets/elw.js', array(), ELB_VERSION, true );
	}
	wp_add_inline_script(
		'elw',
		'window.ELW=' . wp_json_encode(
			array(
				'page'  => untrailingslashit( wp_make_link_relative( elw_page_url() ) ),
				'time'  => $n ? $n['time'] : 0,
				'until' => $n ? $n['until'] : 0,
			)
		) . ';',
		'before'
	);
	if ( ! wp_style_is( 'elw', 'enqueued' ) ) {
		// Only the menu dot is needed off the shortcode pages.
		wp_register_style( 'elw-dot', false, array(), ELB_VERSION );
		wp_enqueue_style( 'elw-dot' );
		wp_add_inline_style( 'elw-dot', 'a.elw-has-new{position:relative}a.elw-has-new::after{content:"";display:inline-block;width:7px;height:7px;margin-left:5px;border-radius:50%;background:#ff6600;vertical-align:super}' );
	}
} );

// ── First run: draft the What's New page, a help guide and the first notes ──

add_action( 'admin_init', function () {
	if ( get_option( 'elw_seeded' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	update_option( 'elw_seeded', ELB_VERSION );
	require_once ELB_DIR . 'includes/whatsnew-seed.php';
	elw_seed();
} );
