<?php
/** Module tests: the Tested star (any order since 0.7.0). */
class Test_ELB_Tests extends ELB_TestCase {

	protected $server;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$this->server = $wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
		update_option( 'elb_settings', array( 'tests_on' => true ) );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		delete_option( 'elb_settings' );
		parent::tear_down();
	}

	private function req( $method, $route, $body = null ) {
		$r = new WP_REST_Request( $method, $route );
		if ( null !== $body ) {
			$r->set_header( 'Content-Type', 'application/json' );
			$r->set_body( wp_json_encode( $body ) );
		}
		return $this->server->dispatch( $r );
	}

	/** $n questions for $slug; the correct answer is always option C (2). */
	private function bank( $slug = 'trust', $n = 20, $approve = true ) {
		$ids = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$id = elb_test_add_question( array( 'module' => $slug, 'q' => "Question $i about $slug?", 'options' => array( 'a', 'b', 'right', 'd' ), 'correct' => 2 ) );
			if ( $approve ) {
				wp_publish_post( $id );
			}
			$ids[] = $id;
		}
		return $ids;
	}

	/** A member who has earned the trust badge. */
	private function earned_member() {
		$uid  = self::factory()->user->create();
		$rec  = $this->committed_record( 2, 4 );
		$rec['done'] = time();
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		wp_set_current_user( $uid );
		return $uid;
	}

	private function answer_all( $questions, $right ) {
		$a = array();
		foreach ( $questions as $i => $q ) {
			$a[ $q['id'] ] = $i < $right ? 2 : 0;
		}
		return $a;
	}

	public function test_needs_enough_approved_questions_and_drafts_do_not_count() {
		$uid = $this->earned_member();
		$this->bank( 'trust', 9 );
		$this->bank( 'trust', 5, false );
		$this->assertFalse( elb_test_available( 'trust', $uid ) );
		$this->bank( 'trust', 1 );
		$this->assertTrue( elb_test_available( 'trust', $uid ) );
	}

	public function test_hidden_from_members_until_switched_on_but_admins_can_try() {
		$this->bank();
		$uid   = $this->earned_member();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		update_option( 'elb_settings', array( 'tests_on' => false ) );
		$this->assertFalse( elb_test_available( 'trust', $uid ) );
		$this->assertTrue( elb_test_available( 'trust', $admin ) );
	}

	public function test_logged_out_cannot_start() {
		$this->bank();
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->req( 'POST', '/elb/v1/test/trust/start' )->get_status() );
	}

	public function test_can_take_it_before_committing_or_earning() {
		$this->bank();
		$uid = self::factory()->user->create();
		wp_set_current_user( $uid );
		$qs = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$this->assertCount( 10, $qs );
		$this->assertTrue( $this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 9 ) ) )->get_data()['passed'] );
		$st = elb_module_status( elb_progress_get( $uid )['trust'] );
		$this->assertTrue( $st['tested'] );
		$this->assertFalse( $st['committed'] );
		$this->assertSame( 1, $st['level'] );
		$this->assertSame( 'progress', $st['state'] ); // the gear still shows the module as under way
		$this->assertTrue( $st['started'] );
	}

	public function test_stars_add_up_in_any_order() {
		$this->bank();
		$uid = self::factory()->user->create();
		elb_progress_put( $uid, array( 'trust' => $this->committed_record( 1, 2 ) ) ); // committed, 2 of 4 check-ins
		wp_set_current_user( $uid );
		$qs = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 10 ) ) );
		$st = elb_module_status( elb_progress_get( $uid )['trust'] );
		$this->assertSame( 2, $st['level'] );
		$this->assertSame( 'committed', $st['state'] );
		$this->assertFalse( $st['done'] );
		$this->assertSame( 0, elb_journey( $uid )['badges'] ); // the badge itself still needs the check-ins
	}

	public function test_ready_nudge() {
		$this->bank();
		$uid = self::factory()->user->create();
		$rec = $this->committed_record( 1, 0 );
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		$this->assertTrue( elb_test_ready( $rec, 'trust', $uid ) );
		$this->assertFalse( elb_test_ready( $rec, 'courage', $uid ) ); // no questions for courage
		$this->assertSame( array( 'trust' ), array_keys( elb_remind_tests( $uid ) ) );
		$this->assertStringContainsString( '#elba-test', elb_remind_tests( $uid )['trust']['url'] );
		$this->assertStringContainsString( 'Test ready', elb_dashboard_html( $uid ) );
		$this->assertFalse( elb_test_ready( $rec + array( 'testFail' => time() ), 'trust', $uid ) );
		$this->assertFalse( elb_test_ready( $rec + array( 'tested' => time() ), 'trust', $uid ) );
		update_option( 'elb_settings', array( 'tests_on' => false ) );
		$this->assertFalse( elb_test_ready( $rec, 'trust', $uid ) );
	}

	public function test_start_sends_ten_questions_without_answers() {
		$this->bank();
		$this->earned_member();
		$d = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data();
		$this->assertCount( 10, $d['questions'] );
		$this->assertCount( 10, array_unique( wp_list_pluck( $d['questions'], 'id' ) ) );
		foreach ( $d['questions'] as $q ) {
			$this->assertSame( array( 'id', 'q', 'options' ), array_keys( $q ) );
		}
	}

	public function test_passing_gives_the_third_star() {
		$this->bank();
		$uid = $this->earned_member();
		$qs  = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$d   = $this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 8 ) ) )->get_data();
		$this->assertTrue( $d['passed'] );
		$this->assertSame( 8, $d['score'] );
		$st = elb_module_status( elb_progress_get( $uid )['trust'] );
		$this->assertSame( 'tested', $st['state'] );
		$this->assertSame( 3, $st['level'] );
		$this->assertSame( 1, elb_journey( $uid )['tested'] );
	}

	public function test_failing_shows_missed_questions_not_answers_and_waits_a_day() {
		$this->bank();
		$uid = $this->earned_member();
		$qs  = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$d   = $this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 7 ) ) )->get_data();
		$this->assertFalse( $d['passed'] );
		$this->assertCount( 3, $d['missed'] );
		$this->assertStringNotContainsString( 'right', wp_json_encode( $d ) );
		$this->assertSame( 2, elb_module_status( elb_progress_get( $uid )['trust'] )['level'] );
		$this->assertSame( 429, $this->req( 'POST', '/elb/v1/test/trust/start' )->get_status() );

		$p = elb_progress_get( $uid );
		$p['trust']['testFail'] = time() - DAY_IN_SECONDS - 1;
		elb_progress_put( $uid, $p );
		$this->assertSame( 200, $this->req( 'POST', '/elb/v1/test/trust/start' )->get_status() );
	}

	public function test_one_submission_per_attempt_and_none_without_starting() {
		$this->bank();
		$this->earned_member();
		$this->assertSame( 'elb_test_expired', $this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => array() ) )->get_data()['code'] );
		$qs = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 3 ) ) );
		$again = $this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 10 ) ) );
		$this->assertSame( 'elb_test_expired', $again->get_data()['code'] );
	}

	public function test_only_questions_from_the_attempt_count() {
		$ids = $this->bank();
		$this->earned_member();
		$this->req( 'POST', '/elb/v1/test/trust/start' );
		$all = array_fill_keys( $ids, 2 ); // answers for every question in the bank
		$d   = $this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $all ) )->get_data();
		$this->assertSame( 10, $d['total'] );
		$this->assertSame( 10, $d['score'] );
	}

	public function test_undo_keeps_a_passed_test() {
		$this->bank();
		$uid = $this->earned_member();
		$qs  = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 10 ) ) );
		$this->req( 'POST', '/elb/v1/progress/trust/complete', array( 'undo' => 1 ) );
		$st = elb_module_status( elb_progress_get( $uid )['trust'] );
		$this->assertTrue( $st['tested'] );
		$this->assertFalse( $st['committed'] );
		$this->assertSame( 1, $st['level'] );
	}

	public function test_import_is_admin_only_and_skips_duplicates() {
		$q = array( 'module' => 'trust', 'q' => 'Imported?', 'options' => array( 'a', 'b', 'c', 'd' ), 'correct' => 1 );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 403, $this->req( 'POST', '/elb/v1/questions/import', array( 'questions' => array( $q ) ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$d = $this->req( 'POST', '/elb/v1/questions/import', array( 'questions' => array( $q, $q, array( 'module' => 'nope' ) ) ) )->get_data();
		$this->assertSame( 1, $d['created'] );
		$this->assertSame( 1, $d['skipped'] );
		$this->assertSame( 'draft', get_post_status( elb_test_question_ids( 'trust', 'draft' )[0] ) );
	}

	public function test_stars_on_the_badge() {
		$this->assertStringContainsString( '3 of 3 stars', elb_badge_svg( 2, 'Trust', 'tested' ) );
		$this->assertStringContainsString( '2 of 3 stars', elb_badge_svg( 2, 'Trust', 'done' ) );
		$this->assertStringContainsString( '1 of 3 stars', elb_badge_svg( 2, 'Trust', 'committed', 1 ) );
		$this->assertStringNotContainsString( 'stars', elb_badge_svg( 2, 'Trust', 'progress', 2 ) );
		// Tested before earning: the ring and the right count.
		$svg = elb_badge_svg( 2, 'Trust', 'committed', 1, 96, 2, true );
		$this->assertStringContainsString( '2 of 3 stars', $svg );
		$this->assertStringContainsString( 'test passed', $svg );
		$this->assertStringContainsString( '1 of 3 stars', elb_badge_svg( 2, 'Trust', 'progress', 1, 96, 1, true ) );
		$this->assertStringContainsString( 'earned and tested', elb_badge_svg( 2, 'Trust', 'done', 4, 96, 3, true ) );
	}
}
