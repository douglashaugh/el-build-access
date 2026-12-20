<?php
/**
 * Plugin Name:       EL Build Access
 * Description:       Free member access for the Build curriculum on engineering-leadership.com: sign-up and log-in forms, instant accounts, module gating with a public teaser, protected workbook downloads, saved progress with a badge for each completed module, and What's New release notes with a home-page badge.
 * Version:           0.9.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Engineering Leadership
 * License:           GPL-2.0-or-later
 * Text Domain:       el-build-access
 */

defined( 'ABSPATH' ) || exit;

define( 'ELB_VERSION', '0.9.0' ); // keep in sync with the header above
define( 'ELB_FILE', __FILE__ );
define( 'ELB_DIR', plugin_dir_path( __FILE__ ) );
define( 'ELB_URL', plugin_dir_url( __FILE__ ) );

require_once ELB_DIR . 'includes/core.php';
require_once ELB_DIR . 'includes/gate.php';
require_once ELB_DIR . 'includes/forms.php';
require_once ELB_DIR . 'includes/workbooks.php';
require_once ELB_DIR . 'includes/members.php';
require_once ELB_DIR . 'includes/progress.php';
require_once ELB_DIR . 'includes/privacy.php';
require_once ELB_DIR . 'includes/verify.php';
require_once ELB_DIR . 'includes/reminders.php';
require_once ELB_DIR . 'includes/tests.php';
require_once ELB_DIR . 'includes/reports.php';
require_once ELB_DIR . 'includes/share.php';
require_once ELB_DIR . 'includes/whatsnew.php';
require_once ELB_DIR . 'includes/admin-dashboard.php';
require_once ELB_DIR . 'includes/admin.php';

register_activation_hook( __FILE__, 'elb_activate' );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'elb_reminders_tick' );
	flush_rewrite_rules();
} );

// ── GitHub auto-updates via Plugin Update Checker ────────────────────────────
require_once ELB_DIR . 'plugin-update-checker/plugin-update-checker.php';

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$elb_update_checker = PucFactory::buildUpdateChecker(
	'https://github.com/douglashaugh/el-build-access/',
	__FILE__,
	'el-build-access'
);
// Only tagged releases reach a site. With 'main' set, PUC looks for the latest GitHub
// release, then the highest version tag; the filter below removes its last fallback
// (the branch itself), so a push to main alone never ships. See RELEASING.md.
$elb_update_checker->setBranch( 'main' );
add_filter(
	$elb_update_checker->getUniqueName( 'vcs_update_detection_strategies' ),
	function ( $strategies ) {
		unset( $strategies['branch'] );
		return $strategies;
	}
);
