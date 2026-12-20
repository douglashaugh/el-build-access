<?php
/** The progress REST routes. */
class Test_ELB_Rest extends ELB_TestCase {

	protected $server;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$this->server = $wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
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

	public function test_routes_reject_logged_out_users() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->req( 'GET', '/elb/v1/progress' )->get_status() );
		$this->assertSame( 401, $this->req( 'POST', '/elb/v1/progress/trust', array( 'f' => array( 'q1' => 'x' ) ) )->get_status() );
		$this->assertSame( 401, $this->req( 'POST', '/elb/v1/progress/trust/complete' )->get_status() );
	}

	public function test_member_saves_only_known_fields() {
		$uid = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $uid );
		$res = $this->req( 'POST', '/elb/v1/progress/trust', array( 'f' => array( 'q1' => 'My answer', 'ex2' => '1', 'evil' => 'x', 'q99' => 'y' ) ) );
		$this->assertSame( 200, $res->get_status() );
		$p = elb_progress_get( $uid );
		$this->assertSame( 'My answer', $p['trust']['f']['q1'] );
		$this->assertSame( '1', $p['trust']['f']['ex2'] );
		$this->assertArrayNotHasKey( 'evil', $p['trust']['f'] );
		$this->assertArrayNotHasKey( 'q99', $p['trust']['f'] );
	}

	public function test_unknown_module_is_rejected() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 400, $this->req( 'POST', '/elb/v1/progress/not-a-module', array( 'f' => array() ) )->get_status() );
	}

	public function test_complete_needs_answers_then_commits() {
		$uid = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $uid );
		$this->assertSame( 400, $this->req( 'POST', '/elb/v1/progress/trust/complete' )->get_status() );

		$f = array( 'q1' => 'a', 'q2' => 'b', 'q3' => 'c', 'q4' => 'd', 'q5' => 'e', 'ex1' => '1', 'ex3' => '1' );
		$this->req( 'POST', '/elb/v1/progress/trust', array( 'f' => $f ) );
		$res = $this->req( 'POST', '/elb/v1/progress/trust/complete' );
		$this->assertSame( 200, $res->get_status() );
		$st = $res->get_data()['status'];
		$this->assertTrue( $st['committed'] );
		$this->assertFalse( $st['done'], 'Committing does not award the full badge.' );
		$this->assertSame( 'committed', $st['state'] );
	}
}
