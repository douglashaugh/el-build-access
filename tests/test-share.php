<?php
/** Share your badges, and the admin dashboard numbers. */
class Test_ELB_Share extends ELB_TestCase {

	private function earned( $uid, $slug = 'trust' ) {
		$rec         = $this->committed_record( 3, 4 );
		$rec['done'] = time();
		$p           = elb_progress_get( $uid );
		$p[ $slug ]  = $rec;
		elb_progress_put( $uid, $p );
	}

	private function png( $w = 1200, $h = 630 ) {
		$im = imagecreatetruecolor( $w, $h );
		ob_start();
		imagepng( $im );
		imagedestroy( $im );
		return 'data:image/png;base64,' . base64_encode( ob_get_clean() );
	}

	public function test_nothing_to_share_until_a_badge_is_earned() {
		$uid = self::factory()->user->create( array( 'first_name' => 'Pat', 'last_name' => 'Example' ) );
		$this->assertNull( elb_share_card( 'trust', $uid ) );
		$this->assertNull( elb_share_card( 'curriculum', $uid ) );
		$this->earned( $uid );
		$card = elb_share_card( 'trust', $uid );
		$this->assertSame( 'Pat Example', $card['name'] );
		$this->assertSame( 'earned the Trust badge', $card['headline'] );
		$this->assertStringContainsString( '<svg', $card['svg'] );
		$this->assertSame( 'Trust', $card['title'] );
		$this->assertSame( 'Badge earned', $card['kicker'] );
		$this->assertStringContainsString( 'Module 2 of 17', $card['line2'] );
		$cur = elb_share_card( 'curriculum', $uid );
		$this->assertSame( '1 of 17 badges', $cur['title'] );
		$this->assertCount( 17, $cur['got'] );
		$this->assertTrue( $cur['got'][1] ); // Trust is module 2
		$this->assertFalse( $cur['got'][0] );
		$this->assertStringContainsString( 'has earned 1 of 17 badges', elb_share_card( 'curriculum', $uid )['headline'] );
		$this->assertNull( elb_share_card( 'courage', $uid ) );
		$this->assertNull( elb_share_card( 'no-such-module', $uid ) );
	}

	public function test_the_public_page_never_shows_answers() {
		$uid = self::factory()->user->create( array( 'first_name' => 'Pat' ) );
		$this->earned( $uid );
		$p                        = elb_progress_get( $uid );
		$p['trust']['f']['q1']    = 'A very private reflection';
		elb_progress_put( $uid, $p );
		$html = elb_share_page_html( elb_share_card( 'trust', $uid ), $uid, 'trust' );
		$this->assertStringContainsString( 'earned the Trust badge', $html );
		$this->assertStringNotContainsString( 'very private', $html );
		$this->assertStringContainsString( 'noindex', $html );
		$this->assertStringContainsString( 'live it at your own pace', $html ); // no fixed wait since 0.5.0
		$this->assertStringNotContainsString( 'four weeks', $html );
		$this->assertStringContainsString( 'isn\'t shared', elb_share_page_html( null, 0, 'trust' ) );
	}

	public function test_opting_in_and_stopping() {
		$uid = self::factory()->user->create();
		$this->earned( $uid );
		$this->assertSame( '', elb_share_key( $uid ) );
		$this->assertSame( '', elb_share_url( $uid, 'trust' ) );
		$this->assertInstanceOf( 'WP_Error', elb_share_save_image( $uid, 'trust', $this->png() ) ); // sharing is off
		$key = elb_share_key( $uid, true );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{12}$/', $key );
		$this->assertSame( $key, elb_share_key( $uid, true ) ); // stable
		$this->assertSame( $uid, elb_share_user( $key ) );
		$this->assertStringContainsString( '/build-badge/' . $key . '/trust/', elb_share_url( $uid, 'trust' ) );

		$this->assertTrue( elb_share_save_image( $uid, 'trust', $this->png() ) );
		$file = elb_share_image_file( $uid, 'trust' );
		$this->assertFileExists( $file );
		$this->assertStringContainsString( 'og:image', elb_share_page_html( elb_share_card( 'trust', $uid ), $uid, 'trust' ) );

		elb_share_stop( $uid );
		$this->assertFileDoesNotExist( $file );
		$this->assertSame( 0, elb_share_user( $key ) );
		$this->assertSame( '', elb_share_key( $uid ) );
	}

	public function test_only_a_1200_by_630_png_is_stored() {
		$uid = self::factory()->user->create();
		$this->earned( $uid );
		elb_share_key( $uid, true );
		$this->assertInstanceOf( 'WP_Error', elb_share_save_image( $uid, 'trust', $this->png( 100, 100 ) ) );
		$this->assertInstanceOf( 'WP_Error', elb_share_save_image( $uid, 'trust', 'data:image/png;base64,' . base64_encode( '<?php echo 1;' ) ) );
		$this->assertInstanceOf( 'WP_Error', elb_share_save_image( $uid, 'trust', 'not a data url' ) );
		elb_share_stop( $uid );
	}

	public function test_rest_share_needs_an_earned_badge() {
		$uid = self::factory()->user->create();
		wp_set_current_user( $uid );
		$req = new WP_REST_Request( 'POST', '/elb/v1/share/trust' );
		$this->assertSame( 400, rest_do_request( $req )->get_status() );
		$this->earned( $uid );
		$res = rest_do_request( $req );
		$this->assertSame( 200, $res->get_status() );
		$this->assertStringContainsString( '/build-badge/', $res->get_data()['url'] );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'DELETE', '/elb/v1/share' ) )->get_status() );
		$this->assertSame( '', elb_share_key( $uid ) );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $req )->get_status() );
	}

	public function test_admin_stats_count_the_funnel() {
		$a = self::factory()->user->create();
		$b = self::factory()->user->create();
		update_user_meta( $a, 'elb_member_since', time() );
		update_user_meta( $b, 'elb_member_since', time() - 60 * DAY_IN_SECONDS );
		$this->earned( $a );
		$s = elb_admin_stats();
		$this->assertSame( 2, $s['members'] );
		$this->assertSame( 1, $s['new7'] );
		$this->assertSame( 1, $s['taking'] );
		$this->assertSame( 1, $s['anyEarned'] );
		$this->assertSame( 1, $s['mods']['trust']['earned'] );
		$this->assertSame( 0, $s['mods']['courage']['started'] );
		$this->assertSame( $a, $s['people'][0]['id'] ); // most recently active first
		$c = elb_admin_content();
		$this->assertArrayHasKey( 'trust', $c['mods'] );
		$this->assertSame( "'=SUM(A1)", elb_csv_safe( '=SUM(A1)' ) );
	}
}
