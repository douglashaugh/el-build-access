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
		wp_safe_redirect( get_permalink( $page ) . '#elba-join', 302 );
		exit;
	}
	// After the first week, locked workbooks wait for a confirmed email.
	if ( elb_is_gated( $page ) && is_user_logged_in() && elb_verify_overdue( get_current_user_id() ) && ! current_user_can( 'edit_posts' ) ) {
		wp_safe_redirect( add_query_arg( 'verified', 'needed', elb_build_url() ) . '#elba-dash', 302 );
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

/**
 * Where protected PDFs live. Outside the web root when the host allows it,
 * so no URL reaches them; otherwise a randomly named uploads folder with
 * deny-all rules (Apache honours them, nginx does not, so the name is kept
 * out of every public URL by the attachment URL filter below).
 * Returns array( absolute path, 'outside' | 'uploads' ).
 */
function elb_private_dir() {
	$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? wp_normalize_path( (string) realpath( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : '';
	$abs     = wp_normalize_path( untrailingslashit( ABSPATH ) );
	$outside = wp_normalize_path( dirname( $abs ) ) . '/elb-private';
	$inroot  = function ( $path ) use ( $docroot, $abs ) {
		$path = trailingslashit( $path );
		return ( $docroot && 0 === strpos( $path, trailingslashit( $docroot ) ) ) || 0 === strpos( $path, trailingslashit( $abs ) );
	};
	if ( ! $inroot( $outside ) && ( is_dir( $outside ) || @wp_mkdir_p( $outside ) ) && is_writable( $outside ) ) {
		return array( $outside, 'outside' );
	}

	$name = get_option( 'elb_private_dir' );
	if ( ! $name ) {
		$name = strtolower( 'elb-private-' . wp_generate_password( 20, false, false ) );
		update_option( 'elb_private_dir', $name, false );
	}
	$dir = wp_normalize_path( trailingslashit( wp_get_upload_dir()['basedir'] ) . $name );
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
	}
	if ( ! file_exists( $dir . '/index.php' ) ) {
		file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
	}
	return array( $dir, 'uploads' );
}

/** Store a file location the way WordPress expects: relative inside uploads, absolute outside. */
function elb_attached_file_value( $abs_path ) {
	$base = trailingslashit( wp_normalize_path( wp_get_upload_dir()['basedir'] ) );
	$abs  = wp_normalize_path( $abs_path );
	return 0 === strpos( $abs, $base ) ? substr( $abs, strlen( $base ) ) : $abs;
}

/** Protected workbooks never reveal where the file sits: their URL is the download link. */
add_filter( 'wp_get_attachment_url', function ( $url, $att_id ) {
	if ( get_post_meta( $att_id, '_elb_original_file', true ) ) {
		$parent = get_post( wp_get_post_parent_id( $att_id ) );
		if ( $parent ) {
			return elb_workbook_url( $parent->post_name );
		}
	}
	return $url;
}, 10, 2 );

/** Attachment pages of protected workbooks go to the download link too. */
add_action( 'template_redirect', function () {
	if ( is_attachment() && get_post_meta( get_queried_object_id(), '_elb_original_file', true ) ) {
		wp_safe_redirect( wp_get_attachment_url( get_queried_object_id() ), 301 );
		exit;
	}
} );

/**
 * Move the PDFs of gated modules into private storage (or back again).
 * Re-running it also moves files already protected if the storage place changed.
 * Returns a list of lines describing what happened.
 */
function elb_protect_workbooks( $protect = true ) {
	$log     = array();
	$uploads = trailingslashit( wp_get_upload_dir()['basedir'] );
	$private = '';
	if ( $protect ) {
		list( $private, $kind ) = elb_private_dir();
		$log[] = 'Storage: ' . ( 'outside' === $kind ? 'outside the web root (no URL reaches it)' : 'hidden uploads folder' );
	}
	$pages = get_pages(
		array(
			'parent'      => elb_parent_id(),
			'post_status' => 'publish,draft,private,pending,future',
		)
	);
	foreach ( $pages as $page ) {
		$att = elb_workbook_attachment( $page->ID );
		$name = $page->post_name;
		if ( ! $att ) {
			$log[] = "{$name}: no PDF attached";
			continue;
		}
		$orig    = get_post_meta( $att->ID, '_elb_original_file', true );
		$current = wp_normalize_path( (string) get_attached_file( $att->ID, true ) );

		if ( $protect ) {
			if ( ! elb_is_gated( $page ) ) {
				$log[] = "{$name}: open module, left public";
				continue;
			}
			$to = wp_normalize_path( trailingslashit( $private ) . basename( $current ) );
			if ( $orig && $current === $to ) {
				$log[] = "{$name}: already protected";
				continue;
			}
			if ( ! file_exists( $current ) ) {
				$log[] = "{$name}: file missing";
				continue;
			}
			if ( ! @rename( $current, $to ) ) {
				$log[] = "{$name}: could not move the file";
				continue;
			}
			if ( ! $orig ) {
				update_post_meta( $att->ID, '_elb_original_file', elb_attached_file_value( $current ) );
			}
			update_post_meta( $att->ID, '_wp_attached_file', elb_attached_file_value( $to ) );
			$log[] = "{$name}: protected";
		} else {
			if ( ! $orig ) {
				continue;
			}
			$to = $uploads . $orig;
			wp_mkdir_p( dirname( $to ) );
			if ( ! file_exists( $current ) || ! @rename( $current, $to ) ) {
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
