<?php
/** "Help me stay on track": opt-in weekly reminders. */
class Test_ELB_Reminders extends ELB_TestCase {

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
	}

	private function member_with_open_module( $wk = 2 ) {
		$uid = self::factory()->user->create( array( 'first_name' => 'Ada' ) );
		elb_progress_put( $uid, array( 'trust' => $this->committed_record( 3, $wk ) ) );
		return $uid;
	}

	private function sent() {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}

	public function test_off_by_default_and_never_sent_without_opting_in() {
		$uid = $this->member_with_open_module();
		$this->assertFalse( elb_remind_on( $uid ) );
		$this->assertSame( 0, elb_reminders_tick( time() + 30 * DAY_IN_SECONDS ) );
		$this->assertCount( 0, $this->sent() );
	}

	public function test_first_email_comes_a_week_after_opting_in() {
		$uid = $this->member_with_open_module();
		elb_remind_set( $uid, true );
		$this->assertSame( 0, elb_reminders_tick( time() + 3 * DAY_IN_SECONDS ), 'Not before the week is up.' );
		$this->assertSame( 1, elb_reminders_tick( time() + 7 * DAY_IN_SECONDS ) );
		$mail = $this->sent()[0];
		$this->assertStringContainsString( 'Trust: 2 of 4 ticked', $mail['body'] );
		$this->assertStringContainsString( '/trust/#elba-wk', $mail['body'] );
		$this->assertStringContainsString( 'elb_remind_stop=' . $uid, $mail['body'] );
	}

	public function test_one_email_per_week() {
		$uid = $this->member_with_open_module();
		elb_remind_set( $uid, true );
		$t = time() + 7 * DAY_IN_SECONDS;
		$this->assertSame( 1, elb_reminders_tick( $t ) );
		$this->assertSame( 0, elb_reminders_tick( $t + HOUR_IN_SECONDS ) );
		$this->assertSame( 1, elb_reminders_tick( $t + 7 * DAY_IN_SECONDS ) );
	}

	public function test_nothing_sent_when_no_module_is_waiting_on_checkins() {
		$uid = self::factory()->user->create();
		elb_progress_put( $uid, array( 'trust' => array( 'f' => array( 'q1' => 'a' ), 'v' => time() ) ) );
		elb_remind_set( $uid, true );
		$this->assertSame( 0, elb_reminders_tick( time() + 7 * DAY_IN_SECONDS ) );
		$this->assertCount( 0, $this->sent() );
	}

	public function test_earned_badges_are_left_out() {
		$uid = self::factory()->user->create();
		$done = $this->committed_record( 3, 4 );
		$done['done'] = time();
		elb_progress_put( $uid, array( 'trust' => $done, 'humility' => $this->committed_record( 2, 1 ) ) );
		$mods = elb_remind_modules( $uid );
		$this->assertSame( array( 'humility' ), array_keys( $mods ) );
	}

	public function test_unconfirmed_email_gets_no_reminders() {
		$uid = $this->member_with_open_module();
		elb_verify_start( $uid );
		elb_remind_set( $uid, true );
		$this->assertSame( 0, elb_reminders_tick( time() + 7 * DAY_IN_SECONDS ) );
	}

	public function test_stop_link_turns_reminders_off_and_a_forged_one_does_not() {
		$uid = $this->member_with_open_module();
		elb_remind_set( $uid, true );
		$this->visit( array( 'elb_remind_stop' => (string) $uid, 'k' => 'forged' ) );
		$this->assertTrue( elb_remind_on( $uid ) );
		parse_str( wp_parse_url( elb_remind_stop_url( $uid ), PHP_URL_QUERY ), $q );
		$this->visit( $q );
		$this->assertFalse( elb_remind_on( $uid ) );
	}

	public function test_stop_key_is_per_account() {
		$a = self::factory()->user->create();
		$b = self::factory()->user->create();
		$this->assertNotSame( elb_remind_stop_key( $a ), elb_remind_stop_key( $b ) );
	}

	private function visit( $get ) {
		$_GET = $get;
		add_filter( 'wp_redirect', function () {
			throw new RuntimeException( 'redirected' );
		} );
		try {
			do_action( 'template_redirect' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}
		remove_all_filters( 'wp_redirect' );
		$_GET = array();
	}
}
