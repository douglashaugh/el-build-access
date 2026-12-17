<?php
/**
 * Workbook downloads.
 *
 * /build-workbook/<module-slug>/ serves the PDF attached to that module page.
 * Gated modules need an account; guests are sent to the module's sign-up card.
 * The PDFs of gated modules are moved into a private uploads folder with an
 * unguessable name and a deny-all .htaccess, so their old public URLs stop working.
 */

defined( 'ABSPATH' ) || exit;

function elb_register_rewrites() {
	add_rewrite_rule( '^build-workbook/([a-z0-9-]+)/?$', 'index.php?elb_workbook=$matches[1]', 'top' );
}
add_action( 'init', 'elb_register_rewrites' );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'elb_workbook';
	return $vars;
} );

/** Public download URL for a module's workbook. */
function elb_workbook_url( $slug ) {
	return home_url( '/build-workbook/' . sanitize_title( $slug ) . '/' );
}

/** The module page for a slug, or null. */
function elb_module_by_slug( $slug ) {
	if ( ! elb_parent_id() ) {
		return null;
	}
	$pages = get_posts(
		array(
			'post_type'      => 'page',
			'post_parent'    => elb_parent_id(),
			'name'           => sanitize_title( $slug ),
			'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page' => 1,
		)
	);
	return $pages ? $pages[0] : null;
}

/** The PDF attachment of a module page, or null. */
function elb_workbook_attachment( $page_id ) {
	$atts = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_parent'    => $page_id,
			'post_mime_type' => 'application/pdf',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	return $atts ? $atts[0] : null;
}

add_action( 'template_redirect', function () {
	$slug = get_query_var( 'elb_workbook' );
	if ( ! $slug ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );

	$page = elb_module_by_slug( $slug );
	$att  = $page ? elb_workbook_attachment( $page->ID ) : null;
	$file = $att ? get_attached_file( $att->ID ) : '';

	// Unpublished modules: only people who can edit them.
	if ( ! $page || ( 'publish' !== $page->post_status && ! current_user_can( 'edit_post', $page->ID ) ) || ! $file || ! is_readable( $file ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		return;
	}

	if ( elb_is_gated( $page ) && ! elb_has_access() ) {
		wp_safe_redirect( get_permalink( $page ) . '#elb-join', 302 );
		exit;
	}

	while ( ob_get_level() ) {
		ob_end_clean();
	}
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: inline; filename="' . basename( $file ) . '"' );
	header( 'Content-Length: ' . filesize( $file ) );
	header( 'Cache-Control: private, no-store, max-age=0' );
	header( 'X-Content-Type-Options: nosniff' );
	readfile( $file );
	exit;
} );

/** The private folder, created on first use with deny-all rules. Returns its absolute path. */
function elb_private_dir() {
	$name = get_option( 'elb_private_dir' );
	if ( ! $name ) {
		$name = 'elb-private-' . wp_generate_password( 20, false, false );
		update_option( 'elb_private_dir', strtolower( $name ), false );
		$name = strtolower( $name );
	}
	$dir = trailingslashit( wp_get_upload_dir()['basedir'] ) . $name;
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
	}
	if ( ! file_exists( $dir . '/index.php' ) ) {
		file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
	}
	return $dir;
}

/**
 * Move the PDFs of gated modules into the private folder (or back again).
 * Returns a list of lines describing what happened.
 */
function elb_protect_workbooks( $protect = true ) {
	$log     = array();
	$uploads = trailingslashit( wp_get_upload_dir()['basedir'] );
	$private = $protect ? elb_private_dir() : '';
	$pages   = get_pages(
		array(
			'parent'      => elb_parent_id(),
			'post_status' => 'publish,draft,private,pending,future',
		)
	);
	foreach ( $pages as $page ) {
		$att = elb_workbook_attachment( $page->ID );
		if ( ! $att ) {
			$log[] = "{$page->post_name}: no PDF attached";
			continue;
		}
		$rel  = get_post_meta( $att->ID, '_wp_attached_file', true );
		$orig = get_post_meta( $att->ID, '_elb_original_file', true );
		$name = $page->post_name;

		if ( $protect ) {
			if ( ! elb_is_gated( $page ) ) {
				$log[] = "{$name}: open module, left public";
				continue;
			}
			if ( $orig ) {
				$log[] = "{$name}: already protected";
				continue;
			}
			$from = $uploads . $rel;
			$to   = trailingslashit( $private ) . basename( $rel );
			if ( ! file_exists( $from ) ) {
				$log[] = "{$name}: file missing ({$rel})";
				continue;
			}
			if ( ! @rename( $from, $to ) ) {
				$log[] = "{$name}: could not move the file";
				continue;
			}
			update_post_meta( $att->ID, '_elb_original_file', $rel );
			update_post_meta( $att->ID, '_wp_attached_file', basename( $private ) . '/' . basename( $rel ) );
			$log[] = "{$name}: protected";
		} else {
			if ( ! $orig ) {
				continue;
			}
			$from = $uploads . $rel;
			$to   = $uploads . $orig;
			wp_mkdir_p( dirname( $to ) );
			if ( ! file_exists( $from ) || ! @rename( $from, $to ) ) {
				$log[] = "{$name}: could not move the file back";
				continue;
			}
			update_post_meta( $att->ID, '_wp_attached_file', $orig );
			delete_post_meta( $att->ID, '_elb_original_file' );
			$log[] = "{$name}: public again";
		}
	}
	return $log;
}
