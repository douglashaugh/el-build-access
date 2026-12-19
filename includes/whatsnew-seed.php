<?php
/**
 * One-time starter content for What's New. Everything is created as a draft for the site owner
 * to review and publish; nothing already on the site is changed.
 */

defined( 'ABSPATH' ) || exit;

function elw_seed() {
	$author = get_current_user_id();

	// The What's New page.
	if ( ! get_page_by_path( elw_page_slug(), OBJECT, 'page' ) ) {
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => "What's New",
				'post_name'    => elw_page_slug(),
				'post_author'  => $author,
				'post_excerpt' => 'New features and fixes on Engineering Leadership, newest first, with guides for using them.',
				'post_content' => "<p>New features and fixes on Engineering Leadership, newest first. Where a change needs a few steps, there's a guide.</p>\n\n[el_whats_new]",
			)
		);
	}

	// A help guide for the Build tracker.
	$guide = get_page_by_path( 'build-progress-guide', OBJECT, 'page' );
	$guide = $guide ? $guide->ID : wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => 'Guide: Tracking your progress in Build',
			'post_name'    => 'build-progress-guide',
			'post_author'  => $author,
			'post_excerpt' => 'How your answers are saved, how to earn a badge for each module, and where to see your progress.',
			'post_content' => elw_seed_guide(),
		)
	);

	if ( get_posts( array( 'post_type' => ELW_TYPE, 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) ) ) {
		return;
	}

	$notes = array(
		array(
			'date'    => '2026-12-12 09:00:00',
			'title'   => 'Free accounts for the Build curriculum',
			'excerpt' => 'Create a free account to open all 17 Build modules and their printable workbooks.',
			'kinds'   => array( 'new' ),
			'version' => '0.1',
			'body'    => "<p>All 17 Build modules are now open with a free account. Optimism stays open to everyone, so you can try a full module before you sign up.</p>\n\n<h3>What's new</h3>\n<ul>\n<li>Create an account in a few seconds from any module or from the Build page. No email confirmation step: you're in straight away.</li>\n<li>Every module has a printable workbook (PDF) to download once you're signed in.</li>\n</ul>\n\n<h3>How to use it</h3>\n<ol>\n<li>Go to Build and choose a module.</li>\n<li>Choose Create a free account and enter your name and email.</li>\n<li>You land back on the module with everything open.</li>\n</ol>",
		),
		array(
			'date'      => '2026-12-17 09:00:00',
			'title'     => 'Save your progress and earn a badge for each module',
			'excerpt'   => 'Your Build answers now save to your account, and every module you finish earns a badge.',
			'kinds'     => array( 'new' ),
			'version'   => '0.2',
			'highlight' => true,
			'help'      => $guide,
			'body'      => "<p>Your answers in Build now save to your account, so they follow you to any device. Finish a module and you earn its badge; your dashboard shows where you are across all 17.</p>\n\n<h3>What's new</h3>\n<ul>\n<li>Reflection answers, chosen actions and your weekly checklist save as you type.</li>\n<li>A badge for each module you complete, and a final badge when you've built all 17.</li>\n<li>Your Build dashboard: badges earned, modules started, and the module to pick up next. It's the first thing you see when you log in.</li>\n</ul>\n\n<h3>How to use it</h3>\n<ol>\n<li>Log in and open any module.</li>\n<li>Answer the five reflection questions and pick at least two actions.</li>\n<li>Choose Mark complete at the bottom of the module to earn the badge.</li>\n</ol>",
		),
		array(
			'date'    => '2026-12-19 09:00:00',
			'title'   => 'Clearer saving on module pages',
			'excerpt' => 'You can now see your answers being saved wherever you are on a module page.',
			'kinds'   => array( 'improved', 'fixed' ),
			'version' => '0.2.1',
			'help'    => $guide,
			'body'    => "<p>It's now easier to tell that your work is saved, and what's left before you can earn a module's badge.</p>\n\n<h3>Improved</h3>\n<ul>\n<li>A small \"Saved to your account\" note appears at the bottom of the screen each time you change an answer.</li>\n<li>If you choose Mark complete before you're done, the page tells you what's missing and takes you there.</li>\n</ul>\n\n<h3>Fixed</h3>\n<ul>\n<li>A save that fails because of a dropped connection is retried, and if your login has expired the page says so.</li>\n</ul>",
		),
	);

	foreach ( $notes as $n ) {
		$id = wp_insert_post(
			array(
				'post_type'    => ELW_TYPE,
				'post_status'  => 'draft',
				'post_title'   => $n['title'],
				'post_excerpt' => $n['excerpt'],
				'post_content' => $n['body'],
				'post_author'  => $author,
				'post_date'    => $n['date'],
				'post_date_gmt' => get_gmt_from_date( $n['date'] ), // keep the date when it is published
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			continue;
		}
		update_post_meta( $id, '_elw_kinds', $n['kinds'] );
		update_post_meta( $id, '_elw_version', $n['version'] );
		update_post_meta( $id, '_elw_highlight', empty( $n['highlight'] ) ? '' : '1' );
		if ( ! empty( $n['help'] ) ) {
			update_post_meta( $id, '_elw_help_page', (int) $n['help'] );
			update_post_meta( $id, '_elw_help_label', 'Read the guide' );
		}
	}
}

function elw_seed_guide() {
	return <<<'HTML'
<p>Build saves your work to your account and gives you a badge for each module you finish. This guide shows how it works.</p>

<h2>Before you start</h2>
<p>You need a free account. Optimism is open to everyone, but your answers are only saved to an account once you're logged in. Anything you typed before signing up is kept in your browser and moves into your account the next time you open that module.</p>

<h2>Your answers save as you go</h2>
<p>There's no Save button. Each time you type an answer or tick a box, a "Saved to your account" note appears at the bottom of the screen and beside the Reflect heading. Your answers then follow you to any device where you log in.</p>
<p>If you see "Not saved: your session expired", reload the page. What you typed is kept in your browser and is saved once the page reloads.</p>

<h2>Earning a module's badge</h2>
<ol>
<li>Answer all five reflection questions in Step 3.</li>
<li>Pick at least two actions for the next 30 days in Step 4.</li>
<li>Choose <strong>Mark complete</strong> in the Earn your badge box at the bottom of the module.</li>
</ol>
<p>Until both are done, the button tells you what's still missing and takes you there. Changed your mind? Choose Undo in the same box.</p>

<h2>Your dashboard</h2>
<p>When you log in you land on your Build dashboard. It shows how many badges you've earned, how many modules you've started, and the module to pick up next. Each badge shows its state: earned (orange, with a check), in progress (with a ring showing how far along you are), or not started. Finish all 17 and you earn the final Built badge.</p>
<p>Every module page also has a strip across the top with your badge count and a link back to the dashboard.</p>

<h2>Your data</h2>
<p>Your answers are private to your account. You can ask for a copy or for them to be deleted through the site's privacy request; the request covers your Build answers and badges.</p>
HTML;
}
