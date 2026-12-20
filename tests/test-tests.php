<?php
/** Module tests: the third star. */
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

	public function test_must_earn_the_badge_first() {
		$this->bank();
		$uid = self::factory()->user->create();
		elb_progress_put( $uid, array( 'trust' => $this->committed_record( 1, 2 ) ) );
		wp_set_current_user( $uid );
		$this->assertSame( 'elb_test_not_earned', $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['code'] );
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

	public function test_undo_clears_the_test_too() {
		$this->bank();
		$uid = $this->earned_member();
		$qs  = $this->req( 'POST', '/elb/v1/test/trust/start' )->get_data()['questions'];
		$this->req( 'POST', '/elb/v1/test/trust/submit', array( 'answers' => $this->answer_all( $qs, 10 ) ) );
		$this->req( 'POST', '/elb/v1/progress/trust/complete', array( 'undo' => 1 ) );
		$st = elb_module_status( elb_progress_get( $uid )['trust'] );
		$this->assertFalse( $st['tested'] );
		$this->assertSame( 0, $st['level'] );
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
	}
}
