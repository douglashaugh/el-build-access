<?php
/**
 * PHPUnit bootstrap for wp-env's tests container (WP_TESTS_DIR is set there).
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/wordpress-phpunit';
if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "WordPress test library not found in {$_tests_dir}. Run the tests through wp-env (npm run test:php).\n";
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter( 'muplugins_loaded', function () {
	require dirname( __DIR__ ) . '/el-build-access.php';
} );

require $_tests_dir . '/includes/bootstrap.php';

/** Shared fixtures: the Build landing page and three modules. */
abstract class ELB_TestCase extends WP_UnitTestCase {
	protected static $build;
	protected static $mods = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $f ) {
		self::$build = $f->post->create( array( 'post_type' => 'page', 'post_name' => 'build', 'post_title' => 'Build', 'post_status' => 'publish' ) );
		foreach ( array( 'optimism', 'trust', 'humility' ) as $slug ) {
			self::$mods[ $slug ] = $f->post->create( array(
				'post_type'    => 'page',
				'post_name'    => $slug,
				'post_title'   => ucfirst( $slug ),
				'post_parent'  => self::$build,
				'post_status'  => 'publish',
				'post_content' => self::kit_content( $slug ),
			) );
		}
	}

	/** A module page as Avada stores it: the kit as base64 inside [fusion_code]. */
	public static function kit_content( $slug ) {
		$kit = '<div id="elt" class="elt"><section class="elt-place"><p>Where ' . $slug . ' fits</p></section>'
			. '<section class="elt-take"><h2>Key takeaways</h2><p>TAKEAWAY-' . $slug . '</p></section>'
			. '<section id="elt-reflect"><textarea data-k="q1"></textarea><p>SECRET-REFLECTION-' . $slug . '</p></section></div>';
		return '[fusion_builder_container][fusion_code]' . base64_encode( $kit ) . '[/fusion_code][/fusion_builder_container]';
	}

	/** Decode every [fusion_code] block in $content and join them. */
	protected function decoded( $content ) {
		preg_match_all( '/\[fusion_code\]([^\[]+)\[\/fusion_code\]/', $content, $m );
		return implode( "\n", array_map( 'base64_decode', $m[1] ) ) . "\n" . $content;
	}

	/** Mark a module record as committed $days ago with $wk check-ins ticked. */
	protected function committed_record( $days_ago, $wk ) {
		$f = array( 'q1' => 'a', 'q2' => 'b', 'q3' => 'c', 'q4' => 'd', 'q5' => 'e', 'ex1' => '1', 'ex2' => '1' );
		for ( $i = 1; $i <= $wk; $i++ ) {
			$f[ 'wk' . $i ] = '1';
		}
		return array( 'f' => $f, 'v' => time() - ( $days_ago + 1 ) * DAY_IN_SECONDS, 'committed' => time() - $days_ago * DAY_IN_SECONDS );
	}
}
