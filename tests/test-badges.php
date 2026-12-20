<?php
/** Two-tier badges: committed, then the full badge after check-ins and the wait. */
class Test_ELB_Badges extends ELB_TestCase {

	public function test_states_progress_from_new_to_committed() {
		$this->assertSame( 'new', elb_module_status( array() )['state'] );
		$this->assertSame( 'progress', elb_module_status( array( 'f' => array( 'q1' => 'x' ) ) )['state'] );
		$rec = $this->committed_record( 1, 0 );
		$st  = elb_module_status( $rec );
		$this->assertSame( 'committed', $st['state'] );
		$this->assertSame( 4, $st['steps'] );
	}

	public function test_no_badge_before_the_wait_even_with_all_checkins() {
		$uid = self::factory()->user->create();
		$rec = $this->committed_record( 10, 4 );
		$this->assertFalse( elb_award_if_due( $rec, $uid, 'trust' ) );
		$this->assertEmpty( $rec['done'] ?? 0 );
	}

	public function test_no_badge_without_all_checkins_even_after_the_wait() {
		$uid = self::factory()->user->create();
		$rec = $this->committed_record( 40, 3 );
		$this->assertFalse( elb_award_if_due( $rec, $uid, 'trust' ) );
	}

	public function test_badge_when_checkins_done_and_wait_over() {
		$uid = self::factory()->user->create();
		$rec = $this->committed_record( 28, 4 );
		$this->assertTrue( elb_award_if_due( $rec, $uid, 'trust' ) );
		$st = elb_module_status( $rec );
		$this->assertSame( 'done', $st['state'] );
		$this->assertGreaterThan( 0, $st['doneAt'] );
		$this->assertGreaterThan( 0, $st['committedAt'] );
		$this->assertNotSame( $st['committedAt'], $st['doneAt'], 'Committed and done keep separate timestamps.' );
	}

	public function test_unconfirmed_email_holds_the_badge() {
		$uid = self::factory()->user->create();
		elb_verify_start( $uid );
		$rec = $this->committed_record( 30, 4 );
		$this->assertFalse( elb_award_if_due( $rec, $uid, 'trust' ) );
		update_user_meta( $uid, 'elb_email_verified', '1' );
		$this->assertTrue( elb_award_if_due( $rec, $uid, 'trust' ) );
	}

	public function test_badges_from_before_two_tiers_are_kept() {
		$legacy = array( 'f' => array( 'q1' => 'a' ), 'v' => time() - 9 * DAY_IN_SECONDS, 'done' => time() - 5 * DAY_IN_SECONDS );
		$st     = elb_module_status( $legacy );
		$this->assertSame( 'done', $st['state'] );
		$this->assertTrue( $st['committed'] );
	}

	public function test_refresh_awards_due_badges_between_visits() {
		$uid = self::factory()->user->create();
		elb_progress_put( $uid, array( 'trust' => $this->committed_record( 29, 4 ), 'humility' => $this->committed_record( 3, 4 ) ) );
		elb_refresh_badges( $uid );
		$j = elb_journey( $uid );
		$this->assertTrue( $j['mods']['trust']['done'] );
		$this->assertFalse( $j['mods']['humility']['done'] );
		$this->assertSame( 1, $j['badges'] );
		$this->assertSame( 1, $j['committed'] );
	}

	public function test_thresholds_come_from_the_filter() {
		add_filter( 'elb_requirements', function ( $r ) {
			$r['wait_days'] = 0;
			$r['need_wk']   = 1;
			return $r;
		} );
		$uid = self::factory()->user->create();
		$rec = $this->committed_record( 0, 1 );
		$this->assertTrue( elb_award_if_due( $rec, $uid, 'trust' ) );
	}

	public function test_committed_badge_art_differs_from_earned() {
		$this->assertStringContainsString( 'committed, 2 of 4 weekly check-ins', elb_badge_svg( 3, 'Courage', 'committed', 2 ) );
		$this->assertStringContainsString( 'badge earned', elb_badge_svg( 3, 'Courage', 'done', 4 ) );
	}
}
