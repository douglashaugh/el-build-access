<?php
/**
 * Module tests: the Tested star (0.6.0; since 0.7.0 open before the badge is earned).
 *
 * Three stars per badge, earned in any order: Committed, Earned (all weekly check-ins ticked)
 * and Tested. Each module has a bank of multiple-choice questions (CPT elb_question, admin only).
 * Any signed-in member can take a module's test (Step 5 on the module page): ELB test rules draw `ask` approved questions
 * at random and `pass` correct answers passes. A failed attempt can be retried after `cooldown`;
 * the member sees which questions they missed, never the right answers.
 *
 * Proofing: questions are drafted as Draft ("Needs proofing") and only Published ("Approved")
 * questions are used. Tests stay hidden from members until "Show tests to members" is on in
 * Settings → Build Access and the module has at least `ask` approved questions. Admins can take
 * a test on any module with enough approved questions, to try it before members see it.
 *
 * Question meta: _elbq_module (slug), _elbq_options (4 strings), _elbq_correct (0–3),
 * _elbq_source, _elbq_note. Progress record keys: 'tested' (unix), 'testFail' (unix of the last
 * failed attempt), 'test' => [ attempts, best, last, lastScore ].
 * The attempt in progress lives in user meta elb_test_attempt.
 */

defined( 'ABSPATH' ) || exit;

const ELB_QTYPE = 'elb_question';

function elb_test_rules() {
	return apply_filters( 'elb_test_rules', array(
		'ask'      => 10,                 // questions per attempt
		'pass'     => 8,                  // correct answers to pass
		'cooldown' => DAY_IN_SECONDS,     // wait after a failed attempt
		'expires'  => 3 * HOUR_IN_SECONDS, // an attempt left open longer than this must start again
	) );
}

/* ── The question bank ─────────────────────────────────────────────────────── */

add_action( 'init', function () {
	register_post_type( ELB_QTYPE, array(
		'labels'              => array(
			'name'          => 'Test questions',
			'singular_name' => 'Test question',
			'menu_name'     => 'Build tests',
			'add_new_item'  => 'Add test question',
			'edit_item'     => 'Edit test question',
			'all_items'     => 'All questions',
			'search_items'  => 'Search questions',
			'not_found'     => 'No questions yet.',
		),
		'public'              => false,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_position'       => 27,
		'menu_icon'           => 'dashicons-welcome-learn-more',
		'show_in_rest'        => false, // answers never leave the server through the REST API
		'exclude_from_search' => true,
		'publicly_queryable'  => false,
		'query_var'           => false,
		'rewrite'             => false,
		'supports'            => array( 'title' ),
		'capabilities'        => array(
			'edit_post'              => 'manage_options',
			'read_post'              => 'manage_options',
			'delete_post'            => 'manage_options',
			'edit_posts'             => 'manage_options',
			'edit_others_posts'      => 'manage_options',
			'delete_posts'           => 'manage_options',
			'publish_posts'          => 'manage_options',
			'read_private_posts'     => 'manage_options',
			'create_posts'           => 'manage_options',
			'delete_published_posts' => 'manage_options',
			'delete_others_posts'    => 'manage_options',
			'edit_published_posts'   => 'manage_options',
		),
		'map_meta_cap'        => false,
	) );
} );

/** Approved question ids for a module. */
function elb_test_question_ids( $slug, $status = 'publish' ) {
	// The dashboard asks for every module, so approved lists are cached for the request (cleared when any question changes).
	if ( 'publish' === $status && isset( $GLOBALS['elb_q_cache'][ $slug ] ) ) {
		return $GLOBALS['elb_q_cache'][ $slug ];
	}
	$ids = get_posts( array(
		'post_type'      => ELB_QTYPE,
		'post_status'    => $status,
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_key'       => '_elbq_module', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => $slug,          // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	if ( 'publish' === $status ) {
		$GLOBALS['elb_q_cache'][ $slug ] = $ids;
	}
	return $ids;
}

/** Any question created, approved, edited or deleted: forget the cached lists. */
function elb_test_forget_cache( $id = 0 ) {
	if ( ! $id || ELB_QTYPE === get_post_type( $id ) ) {
		$GLOBALS['elb_q_cache'] = array();
	}
}
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	elb_test_forget_cache( $post->ID );
}, 10, 3 );
add_action( 'deleted_post', 'elb_test_forget_cache' );
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $elb_h ) {
	add_action( $elb_h, function ( $mid, $id ) {
		elb_test_forget_cache( is_array( $id ) ? 0 : $id );
	}, 10, 2 );
}
unset( $elb_h );

function elb_test_question( $id ) {
	$p = get_post( $id );
	if ( ! $p || ELB_QTYPE !== $p->post_type ) {
		return null;
	}
	$opts = get_post_meta( $id, '_elbq_options', true );
	return array(
		'id'      => (int) $id,
		'module'  => (string) get_post_meta( $id, '_elbq_module', true ),
		'q'       => $p->post_title,
		'options' => is_array( $opts ) ? array_values( $opts ) : array(),
		'correct' => (int) get_post_meta( $id, '_elbq_correct', true ),
		'status'  => $p->post_status,
	);
}

/** Create one question as a draft. Returns the id or 0. */
function elb_test_add_question( $q ) {
	$slug = isset( $q['module'] ) ? sanitize_key( $q['module'] ) : '';
	$text = isset( $q['q'] ) ? sanitize_text_field( $q['q'] ) : '';
	$opts = isset( $q['options'] ) && is_array( $q['options'] ) ? array_map( 'sanitize_text_field', array_values( $q['options'] ) ) : array();
	$ok   = isset( $q['correct'] ) ? (int) $q['correct'] : -1;
	if ( ! isset( elb_modules()[ $slug ] ) || '' === $text || 4 !== count( $opts ) || $ok < 0 || $ok > 3 ) {
		return 0;
	}
	$id = wp_insert_post( array( 'post_type' => ELB_QTYPE, 'post_status' => 'draft', 'post_title' => $text ), true );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, '_elbq_module', $slug );
	update_post_meta( $id, '_elbq_options', $opts );
	update_post_meta( $id, '_elbq_correct', $ok );
	update_post_meta( $id, '_elbq_source', sanitize_text_field( $q['source'] ?? '' ) );
	update_post_meta( $id, '_elbq_note', sanitize_textarea_field( $q['note'] ?? '' ) );
	return (int) $id;
}

/* ── Who can take a test ───────────────────────────────────────────────────── */

function elb_tests_on() {
	return ! empty( elb_settings()['tests_on'] );
}

/** Enough approved questions, and either tests are on for members or this is an admin trying it. */
function elb_test_available( $slug, $uid ) {
	if ( ! $uid || count( elb_test_question_ids( $slug ) ) < elb_test_rules()['ask'] ) {
		return false;
	}
	return elb_tests_on() || user_can( $uid, 'manage_options' );
}

/** What the module page needs to show the test step. */
function elb_test_state( $rec, $slug, $uid ) {
	$r   = elb_test_rules();
	$st  = elb_module_status( $rec );
	$t   = isset( $rec['test'] ) && is_array( $rec['test'] ) ? $rec['test'] : array();
	$out = array(
		'available' => elb_test_available( $slug, $uid ),
		'ask'       => $r['ask'],
		'pass'      => $r['pass'],
		'tested'    => $st['tested'] ? wp_date( 'F j, Y', $st['testedAt'] ) : '',
		'best'      => isset( $t['best'] ) ? (int) $t['best'] : null,
		'lastScore' => isset( $t['lastScore'] ) ? (int) $t['lastScore'] : null,
		'retryAt'   => 0,
		'retry'     => '',
	);
	if ( ! $st['tested'] && ! empty( $rec['testFail'] ) && (int) $rec['testFail'] + $r['cooldown'] > time() ) {
		$out['retryAt'] = (int) $rec['testFail'] + $r['cooldown'];
		$out['retry']   = wp_date( 'l, F j \a\t g:i a', $out['retryAt'] );
	}
	return $out;
}

/** Open to this member, not passed and not waiting out a failed try: the "Test ready" nudge. Since 0.7.0 the test doesn't wait for the badge. */
function elb_test_ready( $rec, $slug, $uid ) {
	$ts = elb_test_state( is_array( $rec ) ? $rec : array(), $slug, $uid );
	return $ts['available'] && ! $ts['tested'] && ! $ts['retryAt'];
}

/* ── REST: start and submit an attempt ─────────────────────────────────────── */

add_action( 'rest_api_init', function () {
	$args = array(
		'slug' => array(
			'validate_callback' => function ( $v ) {
				return is_string( $v ) && isset( elb_modules()[ $v ] );
			},
		),
	);
	register_rest_route( 'elb/v1', '/test/(?P<slug>[a-z0-9-]+)/start', array(
		'methods'             => 'POST',
		'callback'            => 'elb_rest_test_start',
		'permission_callback' => 'is_user_logged_in',
		'args'                => $args,
	) );
	register_rest_route( 'elb/v1', '/test/(?P<slug>[a-z0-9-]+)/submit', array(
		'methods'             => 'POST',
		'callback'            => 'elb_rest_test_submit',
		'permission_callback' => 'is_user_logged_in',
		'args'                => $args,
	) );
	register_rest_route( 'elb/v1', '/questions/import', array(
		'methods'             => 'POST',
		'callback'            => function ( WP_REST_Request $req ) {
			$made = 0;
			$skip = 0;
			foreach ( (array) $req->get_param( 'questions' ) as $q ) {
				if ( ! is_array( $q ) ) {
					continue;
				}
				if ( elb_test_question_exists( $q ) ) {
					$skip++;
					continue;
				}
				$made += elb_test_add_question( $q ) ? 1 : 0;
			}
			return rest_ensure_response( array( 'created' => $made, 'skipped' => $skip ) );
		},
		'permission_callback' => function () {
			return current_user_can( 'manage_options' );
		},
	) );
} );

/** Same module and question text already in the bank (any status but trash)? */
function elb_test_question_exists( $q ) {
	$slug = sanitize_key( $q['module'] ?? '' );
	$text = sanitize_text_field( $q['q'] ?? '' );
	foreach ( elb_test_question_ids( $slug, array( 'publish', 'draft', 'pending', 'private' ) ) as $id ) {
		if ( get_the_title( $id ) === $text || get_post_field( 'post_title', $id ) === $text ) {
			return true;
		}
	}
	return false;
}

function elb_rest_test_start( WP_REST_Request $req ) {
	$uid  = get_current_user_id();
	$slug = $req['slug'];
	$rec  = elb_progress_get( $uid )[ $slug ] ?? array();
	$st   = elb_module_status( $rec );
	$ts   = elb_test_state( $rec, $slug, $uid );
	if ( ! $ts['available'] ) {
		return new WP_Error( 'elb_test_unavailable', 'The test for this module isn\'t open yet.', array( 'status' => 403 ) );
	}
	if ( $st['tested'] ) {
		return new WP_Error( 'elb_test_done', 'You\'ve already passed this test.', array( 'status' => 400 ) );
	}
	if ( $ts['retryAt'] ) {
		return new WP_Error( 'elb_test_wait', 'You can try again from ' . $ts['retry'] . '.', array( 'status' => 429, 'retryAt' => $ts['retryAt'] ) );
	}
	$ids = elb_test_question_ids( $slug );
	shuffle( $ids );
	$ids = array_slice( $ids, 0, elb_test_rules()['ask'] );
	update_user_meta( $uid, 'elb_test_attempt', array( 'slug' => $slug, 'ids' => $ids, 't' => time() ) );
	$qs = array();
	foreach ( $ids as $id ) {
		$q    = elb_test_question( $id );
		$qs[] = array( 'id' => $q['id'], 'q' => $q['q'], 'options' => $q['options'] ); // no answers
	}
	return rest_ensure_response( array( 'questions' => $qs, 'pass' => elb_test_rules()['pass'] ) );
}

function elb_rest_test_submit( WP_REST_Request $req ) {
	$uid  = get_current_user_id();
	$slug = $req['slug'];
	$att  = get_user_meta( $uid, 'elb_test_attempt', true );
	$r    = elb_test_rules();
	if ( ! is_array( $att ) || ( $att['slug'] ?? '' ) !== $slug || (int) $att['t'] + $r['expires'] < time() ) {
		delete_user_meta( $uid, 'elb_test_attempt' );
		return new WP_Error( 'elb_test_expired', 'This attempt has expired. Start the test again.', array( 'status' => 400 ) );
	}
	delete_user_meta( $uid, 'elb_test_attempt' ); // one submission per attempt
	$given  = (array) $req->get_param( 'answers' );
	$score  = 0;
	$missed = array();
	foreach ( $att['ids'] as $id ) {
		$q = elb_test_question( $id );
		if ( ! $q ) {
			continue;
		}
		$a = isset( $given[ $id ] ) ? (int) $given[ $id ] : -1;
		if ( $a === $q['correct'] ) {
			$score++;
		} else {
			$missed[] = $q['q'];
		}
	}
	$total  = count( $att['ids'] );
	$passed = $score >= min( $r['pass'], $total );
	$p      = elb_progress_get( $uid );
	$rec    = $p[ $slug ] ?? array();
	$t      = isset( $rec['test'] ) && is_array( $rec['test'] ) ? $rec['test'] : array();
	$t['attempts']  = (int) ( $t['attempts'] ?? 0 ) + 1;
	$t['best']      = max( (int) ( $t['best'] ?? 0 ), $score );
	$t['last']      = time();
	$t['lastScore'] = $score;
	$rec['test']    = $t;
	if ( $passed ) {
		$rec['tested'] = time();
		unset( $rec['testFail'] );
		do_action( 'elb_module_tested', $uid, $slug, $score );
	} else {
		$rec['testFail'] = time();
	}
	$p[ $slug ] = $rec;
	elb_progress_put( $uid, $p );
	return rest_ensure_response( array(
		'passed' => $passed,
		'score'  => $score,
		'total'  => $total,
		'missed' => $missed,
		'test'   => elb_test_state( $rec, $slug, $uid ),
	) );
}

/* ── Admin: proofing screen ────────────────────────────────────────────────── */

add_action( 'add_meta_boxes_' . ELB_QTYPE, function () {
	add_meta_box( 'elbq_answers', 'Answers', 'elb_test_answers_box', ELB_QTYPE, 'normal', 'high' );
} );

function elb_test_answers_box( $post ) {
	$q    = elb_test_question( $post->ID );
	$opts = $q && $q['options'] ? $q['options'] : array( '', '', '', '' );
	$mod  = $q ? $q['module'] : ( isset( $_GET['elbq_module'] ) ? sanitize_key( $_GET['elbq_module'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
	wp_nonce_field( 'elbq_save', 'elbq_nonce' );
	?>
	<p><label><strong>Module</strong><br>
		<select name="elbq_module">
			<?php foreach ( elb_modules() as $slug => $m ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $mod, $slug ); ?>><?php echo esc_html( $m['n'] . '. ' . $m['name'] ); ?></option>
			<?php endforeach; ?>
		</select></label></p>
	<p><strong>Options</strong> (choose the correct one)</p>
	<?php foreach ( array( 'A', 'B', 'C', 'D' ) as $i => $letter ) : ?>
		<p style="display:flex;gap:8px;align-items:center">
			<label style="white-space:nowrap"><input type="radio" name="elbq_correct" value="<?php echo (int) $i; ?>" <?php checked( $q ? $q['correct'] : 0, $i ); ?>> <?php echo esc_html( $letter ); ?></label>
			<input type="text" class="widefat" name="elbq_options[]" value="<?php echo esc_attr( $opts[ $i ] ?? '' ); ?>">
		</p>
	<?php endforeach; ?>
	<p><label><strong>Source</strong> (book page or site section, for proofing)<br>
		<input type="text" class="widefat" name="elbq_source" value="<?php echo esc_attr( get_post_meta( $post->ID, '_elbq_source', true ) ); ?>"></label></p>
	<p><label><strong>Reviewer note</strong> (not shown to members)<br>
		<textarea class="widefat" rows="2" name="elbq_note"><?php echo esc_textarea( get_post_meta( $post->ID, '_elbq_note', true ) ); ?></textarea></label></p>
	<p class="description">Members never see which option is correct, or these notes. <strong>Approve</strong> (Publish) a question to use it in tests; drafts are left out.</p>
	<?php
}

add_action( 'save_post_' . ELB_QTYPE, function ( $post_id ) {
	if ( ! isset( $_POST['elbq_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['elbq_nonce'] ), 'elbq_save' ) || ! current_user_can( 'manage_options' ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	$slug = sanitize_key( $_POST['elbq_module'] ?? '' );
	if ( isset( elb_modules()[ $slug ] ) ) {
		update_post_meta( $post_id, '_elbq_module', $slug );
	}
	$opts = array_map( 'sanitize_text_field', array_slice( (array) wp_unslash( $_POST['elbq_options'] ?? array() ), 0, 4 ) );
	update_post_meta( $post_id, '_elbq_options', array_pad( $opts, 4, '' ) );
	update_post_meta( $post_id, '_elbq_correct', max( 0, min( 3, (int) ( $_POST['elbq_correct'] ?? 0 ) ) ) );
	update_post_meta( $post_id, '_elbq_source', sanitize_text_field( wp_unslash( $_POST['elbq_source'] ?? '' ) ) );
	update_post_meta( $post_id, '_elbq_note', sanitize_textarea_field( wp_unslash( $_POST['elbq_note'] ?? '' ) ) );
} );

/* Wording: on this screen Publish means Approve, Draft means Needs proofing. */
add_filter( 'gettext', function ( $t, $text ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ELB_QTYPE !== $screen->post_type ) {
		return $t;
	}
	$map = array( 'Publish' => 'Approve', 'Update' => 'Save', 'Published' => 'Approved', 'Draft' => 'Needs proofing', 'Save Draft' => 'Save, still needs proofing', 'Drafts' => 'Needs proofing' );
	return $map[ $text ] ?? $t;
}, 10, 2 );

add_filter( 'enter_title_here', function ( $t, $post ) {
	return ELB_QTYPE === $post->post_type ? 'Question' : $t;
}, 10, 2 );

add_filter( 'manage_' . ELB_QTYPE . '_posts_columns', function ( $c ) {
	return array(
		'cb'          => $c['cb'],
		'title'       => 'Question',
		'elbq_module' => 'Module',
		'elbq_answer' => 'Correct answer',
		'elbq_source' => 'Source',
		'elbq_state'  => 'Status',
	);
} );

add_action( 'manage_' . ELB_QTYPE . '_posts_custom_column', function ( $col, $id ) {
	$q = elb_test_question( $id );
	if ( 'elbq_module' === $col ) {
		$m = elb_modules()[ $q['module'] ] ?? null;
		echo $m ? esc_html( $m['name'] ) : '—';
	} elseif ( 'elbq_answer' === $col ) {
		$letter = array( 'A', 'B', 'C', 'D' )[ $q['correct'] ] ?? '?';
		echo '<strong>' . esc_html( $letter ) . '.</strong> ' . esc_html( $q['options'][ $q['correct'] ] ?? '' );
	} elseif ( 'elbq_source' === $col ) {
		echo esc_html( get_post_meta( $id, '_elbq_source', true ) );
	} elseif ( 'elbq_state' === $col ) {
		echo 'publish' === $q['status'] ? '<span style="color:#008a20;font-weight:600">Approved</span>' : '<span style="color:#b84a00;font-weight:600">Needs proofing</span>';
	}
}, 10, 2 );

/* Filter the list by module. */
add_action( 'restrict_manage_posts', function ( $type ) {
	if ( ELB_QTYPE !== $type ) {
		return;
	}
	$cur = isset( $_GET['elbq_module'] ) ? sanitize_key( $_GET['elbq_module'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	echo '<select name="elbq_module"><option value="">All modules</option>';
	foreach ( elb_modules() as $slug => $m ) {
		echo '<option value="' . esc_attr( $slug ) . '"' . selected( $cur, $slug, false ) . '>' . esc_html( $m['n'] . '. ' . $m['name'] ) . '</option>';
	}
	echo '</select>';
} );

add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || ELB_QTYPE !== $q->get( 'post_type' ) || empty( $_GET['elbq_module'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$q->set( 'meta_key', '_elbq_module' );
	$q->set( 'meta_value', sanitize_key( $_GET['elbq_module'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
} );

/* A count per module above the list: how many approved, how many still to proof. */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-' . ELB_QTYPE !== $screen->id ) {
		return;
	}
	$ask  = elb_test_rules()['ask'];
	$rows = array();
	foreach ( elb_modules() as $slug => $m ) {
		$ok    = count( elb_test_question_ids( $slug ) );
		$draft = count( elb_test_question_ids( $slug, 'draft' ) );
		if ( $ok || $draft ) {
			$rows[] = '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ELB_QTYPE . '&elbq_module=' . $slug ) ) . '">' . esc_html( $m['name'] ) . '</a>: '
				. (int) $ok . ' approved, ' . (int) $draft . ' to proof' . ( $ok >= $ask ? ' <strong>(test ready)</strong>' : '' );
		}
	}
	echo '<div class="notice notice-info"><p>Tests draw ' . (int) $ask . ' approved questions at random; ' . (int) elb_test_rules()['pass'] . ' correct passes. Members see tests only when <a href="' . esc_url( admin_url( 'options-general.php?page=el-build-access' ) ) . '">Show tests to members</a> is on'
		. ( elb_tests_on() ? ' (it is on).' : ' (it is off; admins can still try them).' ) . '</p>'
		. ( $rows ? '<p>' . implode( ' · ', $rows ) . '</p>' : '' ) . '</div>';
} );
