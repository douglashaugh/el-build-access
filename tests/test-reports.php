<?php
/** Printable Progress Tracker, Badge Report and Curriculum Report. */
class Test_ELB_Reports extends ELB_TestCase {

	public function tear_down() {
		delete_option( 'elb_settings' );
		parent::tear_down();
	}

	public function test_tracker_until_complete_then_badge_report() {
		$uid = self::factory()->user->create( array( 'first_name' => 'Pat', 'last_name' => 'Example' ) );
		$rec = $this->committed_record( 2, 2 );
		$rec['f']['q1'] = 'My <b>own</b> answer';
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		$d = elb_print_module_data( 'trust', $uid );
		$this->assertFalse( $d['complete'] );
		$html = elb_print_module_html( 'trust', $uid );
		$this->assertStringContainsString( 'Progress Tracker', $html );
		$this->assertStringContainsString( 'Pat Example', $html );
		$this->assertStringContainsString( '2 of 4 weekly check-ins', $html );
		$this->assertStringNotContainsString( '<b>own</b>', $html ); // answers are escaped

		$rec['done'] = time();
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		$this->assertTrue( elb_print_module_data( 'trust', $uid )['complete'] ); // no test for this module: earned is complete
		$this->assertStringContainsString( 'Badge Report', elb_print_module_html( 'trust', $uid ) );
	}

	public function test_a_module_with_a_test_needs_it_passed_for_the_badge_report() {
		update_option( 'elb_settings', array( 'tests_on' => true ) );
		for ( $i = 1; $i <= 10; $i++ ) {
			wp_publish_post( elb_test_add_question( array( 'module' => 'trust', 'q' => "Q$i?", 'options' => array( 'a', 'b', 'c', 'd' ), 'correct' => 0 ) ) );
		}
		$uid = self::factory()->user->create();
		$rec = $this->committed_record( 2, 4 );
		$rec['done'] = time();
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		$d = elb_print_module_data( 'trust', $uid );
		$this->assertTrue( $d['hasTest'] );
		$this->assertFalse( $d['complete'] );
		$this->assertStringContainsString( 'Not taken yet', elb_print_stars( $d ) );

		$rec['testFail'] = time();
		$rec['test']     = array( 'attempts' => 1, 'lastScore' => 6 );
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		$this->assertStringContainsString( 'In progress: 1 attempt, last score 6 of 10', elb_print_stars( elb_print_module_data( 'trust', $uid ) ) );

		$rec['tested'] = time();
		$rec['test']   = array( 'attempts' => 2, 'best' => 9 );
		elb_progress_put( $uid, array( 'trust' => $rec ) );
		$this->assertTrue( elb_print_module_data( 'trust', $uid )['complete'] );
	}

	public function test_curriculum_report_in_progress_and_capstone() {
		$uid = self::factory()->user->create();
		$this->assertStringContainsString( 'in progress', elb_print_curriculum_html( $uid ) );
		$p = array();
		foreach ( elb_modules() as $slug => $m ) {
			$rec         = $this->committed_record( 3, 4 );
			$rec['done'] = time();
			$p[ $slug ]  = $rec;
		}
		elb_progress_put( $uid, $p );
		$html = elb_print_curriculum_html( $uid );
		$this->assertStringContainsString( 'Built, not born', $html );
		$this->assertStringContainsString( 'earned all 17 badges', $html );
	}

	public function test_print_url() {
		$this->assertStringEndsWith( '/build-print/trust/', elb_print_url( 'trust' ) );
	}
}
