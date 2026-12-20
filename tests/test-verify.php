<?php
/** Email confirmation. */
class Test_ELB_Verify extends ELB_TestCase {

	public function test_members_from_before_count_as_confirmed() {
		$uid = self::factory()->user->create();
		$this->assertTrue( elb_email_verified( $uid ) );
		$this->assertFalse( elb_verify_overdue( $uid ) );
	}

	public function test_new_member_is_unconfirmed_with_a_grace_period() {
		$uid = self::factory()->user->create();
		update_user_meta( $uid, 'elb_member_since', time() - DAY_IN_SECONDS );
		elb_verify_start( $uid );
		$this->assertFalse( elb_email_verified( $uid ) );
		$this->assertFalse( elb_verify_overdue( $uid ), 'Within 7 days nothing waits.' );
		update_user_meta( $uid, 'elb_member_since', time() - 8 * DAY_IN_SECONDS );
		$this->assertTrue( elb_verify_overdue( $uid ) );
	}

	public function test_token_is_stored_only_as_a_hash() {
		$uid  = self::factory()->user->create();
		$link = elb_verify_link( $uid );
		parse_str( wp_parse_url( $link, PHP_URL_QUERY ), $q );
		$this->assertSame( 32, strlen( $q['elb_verify'] ) );
		$stored = get_user_meta( $uid, 'elb_verify_hash', true );
		$this->assertNotSame( $q['elb_verify'], $stored );
		$this->assertSame( elb_verify_hash( $q['elb_verify'] ), $stored );
	}

	public function test_valid_link_confirms_and_is_single_use() {
		$uid = self::factory()->user->create();
		elb_verify_start( $uid );
		$token = $this->token( elb_verify_link( $uid ) );
		$this->visit( $uid, $token );
		$this->assertTrue( elb_email_verified( $uid ) );
		$this->assertSame( '', get_user_meta( $uid, 'elb_verify_hash', true ) );
	}

	public function test_wrong_or_expired_link_does_not_confirm() {
		$uid = self::factory()->user->create();
		elb_verify_start( $uid );
		$token = $this->token( elb_verify_link( $uid ) );
		$this->visit( $uid, str_repeat( 'x', 32 ) );
		$this->assertFalse( elb_email_verified( $uid ) );

		update_user_meta( $uid, 'elb_verify_sent', time() - 8 * DAY_IN_SECONDS );
		$this->visit( $uid, $token );
		$this->assertFalse( elb_email_verified( $uid ) );
	}

	public function test_emails_are_capped_per_address() {
		$this->assertTrue( elb_mail_allowed( 'cap@example.com' ) );
		$this->assertTrue( elb_mail_allowed( 'CAP@example.com' ) );
		$this->assertTrue( elb_mail_allowed( 'cap@example.com' ) );
		$this->assertFalse( elb_mail_allowed( 'cap@example.com' ) );
		$this->assertTrue( elb_mail_allowed( 'other@example.com' ) );
	}

	private function token( $link ) {
		parse_str( wp_parse_url( $link, PHP_URL_QUERY ), $q );
		return $q['elb_verify'];
	}

	/** Run the link handler; it redirects and exits, which wp_redirect's filter turns into an exception. */
	private function visit( $uid, $token ) {
		$_GET = array( 'elb_verify' => $token, 'u' => (string) $uid );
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
