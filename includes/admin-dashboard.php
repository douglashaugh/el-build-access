<?php
/**
 * Build → Dashboard (0.9.0): how members are moving through the curriculum, and the
 * state of the content behind it. Read-only; numbers are cached for five minutes.
 *
 * Menu: Build (dashboard) · Test questions · Settings.
 */

defined( 'ABSPATH' ) || exit;

const ELB_ADMIN_MENU = 'el-build';

add_action( 'admin_menu', function () {
	add_menu_page( 'Build dashboard', 'Build', 'manage_options', ELB_ADMIN_MENU, 'elb_admin_dashboard_page', 'dashicons-welcome-learn-more', 27 );
	add_submenu_page( ELB_ADMIN_MENU, 'Build dashboard', 'Dashboard', 'manage_options', ELB_ADMIN_MENU, 'elb_admin_dashboard_page' );
}, 9 ); // before the test questions list is added under it (priority 10)

/** Members and their progress, every number on the dashboard. */
function elb_admin_stats() {
	$mods  = elb_modules();
	$total = count( $mods );
	$now   = time();
	$uids  = get_users(
		array(
			'fields'     => 'ID',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array( 'key' => 'elb_member_since', 'compare' => 'EXISTS' ),
				array( 'key' => 'elb_progress', 'compare' => 'EXISTS' ),
			),
		)
	);
	$s = array(
		'members' => 0, 'new7' => 0, 'new30' => 0, 'active7' => 0, 'active30' => 0,
		'taking' => 0, 'anyCommitted' => 0, 'anyEarned' => 0, 'anyTested' => 0, 'capstone' => 0,
		'badges' => 0, 'tested' => 0, 'attempts' => 0, 'passes' => 0, 'stars' => 0,
		'q' => 0, 'ex' => 0, 'wk' => 0, 'verified' => 0, 'remind' => 0, 'sharing' => 0, 'bytes' => 0,
		'mods' => array(), 'people' => array(),
	);
	foreach ( $mods as $slug => $m ) {
		$s['mods'][ $slug ] = array( 'started' => 0, 'working' => 0, 'committed' => 0, 'earned' => 0, 'tested' => 0, 'attempts' => 0, 'takers' => 0, 'bestSum' => 0, 'bestN' => 0 );
	}
	foreach ( $uids as $uid ) {
		$uid  = (int) $uid;
		$u    = get_userdata( $uid );
		if ( ! $u ) {
			continue;
		}
		$p     = elb_progress_get( $uid );
		$j     = elb_journey( $uid );
		$since = (int) get_user_meta( $uid, 'elb_member_since', true );
		$since = $since ? $since : strtotime( $u->user_registered );
		$last  = 0;
		$wk    = 0;
		$stars = 0;
		$att   = 0;
		$cur   = '';
		foreach ( $mods as $slug => $m ) {
			$rec = isset( $p[ $slug ] ) && is_array( $p[ $slug ] ) ? $p[ $slug ] : array();
			$st  = $j['mods'][ $slug ];
			$ms  = &$s['mods'][ $slug ];
			foreach ( array( 'u', 'v', 'committed', 'done', 'tested', 'testFail' ) as $k ) {
				$last = max( $last, isset( $rec[ $k ] ) ? (int) $rec[ $k ] : 0 );
			}
			$a      = isset( $rec['test']['attempts'] ) ? (int) $rec['test']['attempts'] : ( $st['tested'] ? 1 : 0 );
			$att   += $a;
			$wk    += $st['wk'];
			$stars += $st['level'];
			$ms['started']   += $st['started'] ? 1 : 0;
			$ms['working']   += $st['started'] && ! $st['committed'] ? 1 : 0;
			$ms['committed'] += $st['committed'] && ! $st['done'] ? 1 : 0;
			$ms['earned']    += $st['done'] ? 1 : 0;
			$ms['tested']    += $st['tested'] ? 1 : 0;
			$ms['attempts']  += $a;
			$ms['takers']    += $a ? 1 : 0;
			if ( isset( $rec['test']['best'] ) ) {
				$ms['bestSum'] += (int) $rec['test']['best'];
				$ms['bestN']++;
			}
			if ( $st['started'] && ! $st['done'] && ! $cur ) {
				$cur = $slug;
			}
			unset( $ms );
		}
		$s['members']++;
		$s['new7']     += $since >= $now - 7 * DAY_IN_SECONDS ? 1 : 0;
		$s['new30']    += $since >= $now - 30 * DAY_IN_SECONDS ? 1 : 0;
		$s['active7']  += $last >= $now - 7 * DAY_IN_SECONDS ? 1 : 0;
		$s['active30'] += $last >= $now - 30 * DAY_IN_SECONDS ? 1 : 0;
		$s['taking']       += $j['started'] ? 1 : 0;
		$s['anyCommitted'] += ( $j['committed'] || $j['badges'] ) ? 1 : 0;
		$s['anyEarned']    += $j['badges'] ? 1 : 0;
		$s['anyTested']    += $j['tested'] ? 1 : 0;
		$s['capstone']     += $j['badges'] >= $total ? 1 : 0;
		$s['badges']   += $j['badges'];
		$s['tested']   += $j['tested'];
		$s['attempts'] += $att;
		$s['stars']    += $stars;
		$s['q']        += $j['q'];
		$s['ex']       += $j['ex'];
		$s['wk']       += $wk;
		$verified       = elb_email_verified( $uid );
		$s['verified'] += $verified ? 1 : 0;
		$s['remind']   += elb_remind_on( $uid ) ? 1 : 0;
		$s['sharing']  += '' !== elb_share_key( $uid ) ? 1 : 0;
		$s['bytes']    += strlen( maybe_serialize( $p ) );
		$s['people'][]  = array(
			'id'        => $uid,
			'name'      => elb_print_name( $uid ),
			'email'     => $u->user_email,
			'since'     => $since,
			'last'      => $last,
			'verified'  => $verified,
			'started'   => $j['started'],
			'committed' => $j['committed'],
			'badges'    => $j['badges'],
			'tested'    => $j['tested'],
			'attempts'  => $att,
			'stars'     => $stars,
			'q'         => $j['q'],
			'ex'        => $j['ex'],
			'current'   => $cur,
			'remind'    => elb_remind_on( $uid ),
			'sharing'   => '' !== elb_share_key( $uid ),
		);
	}
	usort( $s['people'], function ( $a, $b ) {
		return array( $b['last'], $b['since'] ) <=> array( $a['last'], $a['since'] );
	} );
	return $s;
}

/** The content behind the curriculum: pages, workbooks, questions, shared images, routes. */
function elb_admin_content() {
	$out = array( 'mods' => array(), 'pages' => 0, 'workbooks' => 0, 'protected' => 0, 'approved' => 0, 'drafts' => 0, 'ready' => 0 );
	$ask = elb_test_rules()['ask'];
	foreach ( elb_modules() as $slug => $m ) {
		$page  = elb_module_by_slug( $slug );
		$att   = $page ? elb_workbook_attachment( $page->ID ) : null;
		$ok    = count( elb_test_question_ids( $slug ) );
		$draft = count( elb_test_question_ids( $slug, 'draft' ) );
		$row   = array(
			'page'     => $page ? $page->ID : 0,
			'status'   => $page ? $page->post_status : 'missing',
			'open'     => $page ? ! elb_is_gated( $page ) : false,
			'workbook' => $att ? ( get_post_meta( $att->ID, '_elb_original_file', true ) ? 'protected' : 'public' ) : 'missing',
			'approved' => $ok,
			'drafts'   => $draft,
		);
		$out['mods'][ $slug ] = $row;
		$out['pages']        += 'publish' === $row['status'] ? 1 : 0;
		$out['workbooks']    += $att ? 1 : 0;
		$out['protected']    += 'protected' === $row['workbook'] ? 1 : 0;
		$out['approved']     += $ok;
		$out['drafts']       += $draft;
		$out['ready']        += $ok >= $ask ? 1 : 0;
	}
	$files = (array) glob( elb_share_dir() . '*.png' );
	$out['shareFiles'] = count( array_filter( $files ) );
	$out['shareBytes'] = array_sum( array_map( 'filesize', array_filter( $files ) ) );
	$rules             = get_option( 'rewrite_rules' );
	$out['routes']     = array();
	foreach ( array( 'Workbook downloads' => 0, 'Printable reports' => 1, 'Shared badge pages' => 2 ) as $label => $i ) {
		$out['routes'][ $label ] = is_array( $rules ) && isset( $rules[ elb_rewrite_patterns()[ $i ] ] );
	}
	$wn                = wp_count_posts( 'elb_whatsnew' );
	$out['whatsnew']   = isset( $wn->publish ) ? (int) $wn->publish : 0;
	return $out;
}

/* ── CSV export of the members table ───────────────────────────────────────── */

add_action( 'admin_post_elb_members_csv', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'elb_members_csv' );
	$s    = elb_admin_stats();
	$mods = elb_modules();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="build-members-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'Name', 'Email', 'Joined', 'Last active', 'Email confirmed', 'Modules started', 'Committed (badge on the way)', 'Badges earned', 'Tests passed', 'Test attempts', 'Stars', 'Reflections', 'Actions chosen', 'Working on', 'Weekly reminders', 'Sharing badges' ) );
	foreach ( $s['people'] as $r ) {
		fputcsv( $out, array(
			elb_csv_safe( $r['name'] ), elb_csv_safe( $r['email'] ),
			wp_date( 'Y-m-d', $r['since'] ), $r['last'] ? wp_date( 'Y-m-d H:i', $r['last'] ) : '',
			$r['verified'] ? 'yes' : 'no', $r['started'], $r['committed'], $r['badges'], $r['tested'], $r['attempts'], $r['stars'], $r['q'], $r['ex'],
			$r['current'] ? $mods[ $r['current'] ]['name'] : '', $r['remind'] ? 'yes' : 'no', $r['sharing'] ? 'yes' : 'no',
		) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
} );

/** Spreadsheet apps run cells that start with = + - @ as formulas. */
function elb_csv_safe( $v ) {
	$v = (string) $v;
	return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
}

/* ── The page ──────────────────────────────────────────────────────────────── */

function elb_admin_dashboard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! empty( $_GET['refresh'] ) && check_admin_referer( 'elb_dash_refresh' ) ) {
		delete_transient( 'elb_admin_stats' );
	}
	$cached = get_transient( 'elb_admin_stats' );
	if ( ! is_array( $cached ) ) {
		$cached = array( 't' => time(), 's' => elb_admin_stats(), 'c' => elb_admin_content() );
		set_transient( 'elb_admin_stats', $cached, 5 * MINUTE_IN_SECONDS );
	}
	$s     = $cached['s'];
	$c     = $cached['c'];
	$mods  = elb_modules();
	$total = count( $mods );
	$ask   = elb_test_rules()['ask'];
	$pct   = function ( $n, $d ) {
		return $d ? round( 100 * $n / $d ) . '%' : '—';
	};
	$ago   = function ( $t ) {
		return $t ? human_time_diff( $t ) . ' ago' : '—';
	};
	$people = array_slice( $s['people'], 0, 200 );
	?>
	<div class="wrap elb-ad">
		<style>
			.elb-ad .elb-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 12px; margin: 14px 0 20px; }
			.elb-ad .elb-kpi { background: #fff; border: 1px solid #dcdcde; border-top: 3px solid #ff6600; padding: 12px 14px; }
			.elb-ad .elb-kpi b { display: block; font-size: 26px; line-height: 1.2; }
			.elb-ad .elb-kpi span { color: #50575e; }
			.elb-ad .elb-kpi small { display: block; color: #787c82; margin-top: 2px; }
			.elb-ad h2 { margin-top: 28px; }
			.elb-ad .elb-funnel td:nth-child(3) { width: 45%; }
			.elb-ad .elb-bar { background: #f0f0f1; height: 14px; border-radius: 2px; }
			.elb-ad .elb-bar i { display: block; height: 14px; background: #ff6600; border-radius: 2px; }
			.elb-ad table.widefat td, .elb-ad table.widefat th { vertical-align: middle; }
			.elb-ad .num { text-align: right; }
			.elb-ad .ok { color: #008a20; } .elb-ad .warn { color: #b32d2e; } .elb-ad .mute { color: #787c82; }
			.elb-ad .elb-two { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 20px; }
		</style>
		<h1>Build dashboard</h1>
		<p class="mute">Updated <?php echo esc_html( $ago( $cached['t'] ) ); ?> ·
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . ELB_ADMIN_MENU . '&refresh=1' ), 'elb_dash_refresh' ) ); ?>">Refresh now</a> ·
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=el-build-access' ) ); ?>">Settings</a> ·
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ELB_QTYPE ) ); ?>">Test questions</a> ·
			<a href="<?php echo esc_url( elb_build_url() ); ?>">View the Build page</a></p>

		<div class="elb-kpis">
			<div class="elb-kpi"><b><?php echo (int) $s['members']; ?></b><span>members</span><small>+<?php echo (int) $s['new7']; ?> this week · +<?php echo (int) $s['new30']; ?> in 30 days</small></div>
			<div class="elb-kpi"><b><?php echo (int) $s['taking']; ?></b><span>taking the curriculum</span><small><?php echo esc_html( $pct( $s['taking'], $s['members'] ) ); ?> of members have started a module</small></div>
			<div class="elb-kpi"><b><?php echo (int) $s['active7']; ?></b><span>active this week</span><small><?php echo (int) $s['active30']; ?> in the last 30 days</small></div>
			<div class="elb-kpi"><b><?php echo (int) $s['badges']; ?></b><span>badges earned</span><small>by <?php echo (int) $s['anyEarned']; ?> members · <?php echo (int) $s['capstone']; ?> completed all <?php echo (int) $total; ?></small></div>
			<div class="elb-kpi"><b><?php echo (int) $s['tested']; ?></b><span>tests passed</span><small><?php echo (int) $s['attempts']; ?> attempts · <?php echo esc_html( $pct( $s['tested'], $s['attempts'] ) ); ?> pass rate</small></div>
			<div class="elb-kpi"><b><?php echo (int) $s['stars']; ?></b><span>stars collected</span><small><?php echo $s['members'] ? esc_html( number_format_i18n( $s['stars'] / $s['members'], 1 ) ) : '0'; ?> per member</small></div>
		</div>

		<div class="elb-two">
			<div>
				<h2>Funnel</h2>
				<table class="widefat striped elb-funnel">
					<?php
					$steps = array(
						'Members'                       => $s['members'],
						'Started a module'              => $s['taking'],
						'Committed to a module'         => $s['anyCommitted'],
						'Earned a badge'                => $s['anyEarned'],
						'Passed a test'                 => $s['anyTested'],
						'Earned all ' . $total . ' badges' => $s['capstone'],
					);
					foreach ( $steps as $label => $n ) :
						$w = $s['members'] ? round( 100 * $n / $s['members'] ) : 0;
						?>
						<tr><td><?php echo esc_html( $label ); ?></td><td class="num"><strong><?php echo (int) $n; ?></strong></td><td><div class="elb-bar"><i style="width:<?php echo (int) $w; ?>%"></i></div></td><td class="num mute"><?php echo (int) $w; ?>%</td></tr>
					<?php endforeach; ?>
				</table>
			</div>
			<div>
				<h2>Engagement and saved results</h2>
				<table class="widefat striped">
					<tr><td>Reflections written</td><td class="num"><?php echo (int) $s['q']; ?></td></tr>
					<tr><td>Actions chosen</td><td class="num"><?php echo (int) $s['ex']; ?></td></tr>
					<tr><td>Weekly check-ins ticked</td><td class="num"><?php echo (int) $s['wk']; ?></td></tr>
					<tr><td>Email confirmed</td><td class="num"><?php echo (int) $s['verified']; ?> <span class="mute">(<?php echo esc_html( $pct( $s['verified'], $s['members'] ) ); ?>)</span></td></tr>
					<tr><td>Weekly reminders on</td><td class="num"><?php echo (int) $s['remind']; ?></td></tr>
					<tr><td>Sharing their badges</td><td class="num"><?php echo (int) $s['sharing']; ?></td></tr>
					<tr><td>Saved progress (all members)</td><td class="num"><?php echo esc_html( size_format( $s['bytes'] ) ? size_format( $s['bytes'] ) : '0 B' ); ?></td></tr>
				</table>
			</div>
		</div>

		<h2>The 17 Constants</h2>
		<table class="widefat striped">
			<thead><tr>
				<th>#</th><th>Constant</th><th>Access</th><th class="num">Started</th><th class="num">Working on it</th><th class="num">Committed</th><th class="num">Earned</th><th class="num">Tested</th><th class="num">Test attempts</th><th class="num">Pass rate</th><th class="num">Avg best</th><th>Questions</th><th>Workbook</th>
			</tr></thead>
			<tbody>
			<?php foreach ( $mods as $slug => $m ) :
				$r  = $s['mods'][ $slug ];
				$k  = $c['mods'][ $slug ];
				?>
				<tr>
					<td><?php echo (int) $m['n']; ?></td>
					<td><?php echo $k['page'] ? '<a href="' . esc_url( get_permalink( $k['page'] ) ) . '">' . esc_html( $m['name'] ) . '</a>' : esc_html( $m['name'] ); ?><?php echo 'publish' !== $k['status'] ? ' <span class="warn">(' . esc_html( $k['status'] ) . ')</span>' : ''; ?></td>
					<td><?php echo $k['open'] ? 'Open' : '<span class="mute">Members</span>'; ?></td>
					<td class="num"><?php echo (int) $r['started']; ?></td>
					<td class="num"><?php echo (int) $r['working']; ?></td>
					<td class="num"><?php echo (int) $r['committed']; ?></td>
					<td class="num"><strong><?php echo (int) $r['earned']; ?></strong></td>
					<td class="num"><?php echo (int) $r['tested']; ?></td>
					<td class="num"><?php echo (int) $r['attempts']; ?></td>
					<td class="num"><?php echo esc_html( $pct( $r['tested'], $r['attempts'] ) ); ?></td>
					<td class="num"><?php echo $r['bestN'] ? esc_html( number_format_i18n( $r['bestSum'] / $r['bestN'], 1 ) . '/' . $ask ) : '—'; ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ELB_QTYPE . '&elbq_module=' . $slug ) ); ?>"><?php echo (int) $k['approved']; ?> approved</a><?php echo $k['drafts'] ? ', ' . (int) $k['drafts'] . ' to proof' : ''; ?><?php echo $k['approved'] >= $ask ? ' <span class="ok">✓</span>' : ''; ?></td>
					<td><?php echo 'missing' === $k['workbook'] ? '<span class="warn">missing</span>' : esc_html( $k['workbook'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">Started: opened the module or saved an answer. Working on it: started, not yet committed. Committed: committed, badge not yet earned. Avg best: average best test score of members who have one.</p>

		<h2>Content and files</h2>
		<table class="widefat striped" style="max-width:820px">
			<tr><td>Module pages published</td><td><?php echo (int) $c['pages']; ?> of <?php echo (int) $total; ?></td></tr>
			<tr><td>Workbook PDFs</td><td><?php echo (int) $c['workbooks']; ?> of <?php echo (int) $total; ?> attached · <?php echo (int) $c['protected']; ?> protected</td></tr>
			<tr><td>Test questions</td><td><?php echo (int) $c['approved']; ?> approved · <?php echo (int) $c['drafts']; ?> to proof · <?php echo (int) $c['ready']; ?> of <?php echo (int) $total; ?> modules have a test ready (<?php echo (int) $ask; ?>+ approved)</td></tr>
			<tr><td>Tests shown to members</td><td><?php echo elb_tests_on() ? '<span class="ok">On</span>' : '<span class="warn">Off</span> (admins can still try them)'; ?> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=el-build-access' ) ); ?>">change</a></td></tr>
			<tr><td>What's New notes published</td><td><?php echo (int) $c['whatsnew']; ?></td></tr>
			<tr><td>Shared badge images</td><td><?php echo (int) $c['shareFiles']; ?> files · <?php echo esc_html( size_format( $c['shareBytes'] ) ? size_format( $c['shareBytes'] ) : '0 B' ); ?></td></tr>
			<tr><td>Site routes</td><td><?php
				$bits = array();
				foreach ( $c['routes'] as $label => $ok ) {
					$bits[] = esc_html( $label ) . ' ' . ( $ok ? '<span class="ok">✓</span>' : '<span class="warn">missing (fixes itself on the next page load)</span>' );
				}
				echo implode( ' · ', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput
			?></td></tr>
		</table>

		<h2>Members</h2>
		<p>
			<?php echo count( $s['people'] ) > 200 ? 'The 200 most recently active of ' . (int) count( $s['people'] ) . ' members.' : 'Most recently active first.'; ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=elb_members_csv' ), 'elb_members_csv' ) ); ?>">Download all as CSV</a>
		</p>
		<table class="widefat striped">
			<thead><tr><th>Member</th><th>Joined</th><th>Last active</th><th class="num">Started</th><th class="num">Committed</th><th class="num">Badges</th><th class="num">Tests passed</th><th class="num">Stars</th><th>Working on</th><th>Email</th></tr></thead>
			<tbody>
			<?php if ( ! $people ) : ?>
				<tr><td colspan="10">No members yet.</td></tr>
			<?php endif; ?>
			<?php foreach ( $people as $r ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( get_edit_user_link( $r['id'] ) ); ?>"><?php echo esc_html( $r['name'] ); ?></a><br><span class="mute"><?php echo esc_html( $r['email'] ); ?></span></td>
					<td><?php echo esc_html( wp_date( 'M j, Y', $r['since'] ) ); ?></td>
					<td><?php echo esc_html( $ago( $r['last'] ) ); ?></td>
					<td class="num"><?php echo (int) $r['started']; ?></td>
					<td class="num"><?php echo (int) $r['committed']; ?></td>
					<td class="num"><strong><?php echo (int) $r['badges']; ?></strong></td>
					<td class="num"><?php echo (int) $r['tested']; ?><?php echo $r['attempts'] > $r['tested'] ? ' <span class="mute">(' . (int) $r['attempts'] . ' tries)</span>' : ''; ?></td>
					<td class="num"><?php echo (int) $r['stars']; ?></td>
					<td><?php echo $r['current'] ? esc_html( $mods[ $r['current'] ]['name'] ) : '<span class="mute">—</span>'; ?></td>
					<td><?php echo $r['verified'] ? '<span class="ok">confirmed</span>' : '<span class="warn">not confirmed</span>'; ?><?php echo $r['remind'] ? '<br><span class="mute">reminders on</span>' : ''; ?><?php echo $r['sharing'] ? '<br><span class="mute">sharing</span>' : ''; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
