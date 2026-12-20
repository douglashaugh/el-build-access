<?php
/** Gating: guests never receive a locked module's kit. */
class Test_ELB_Gate extends ELB_TestCase {

	public function test_guest_gets_teaser_not_kit_on_locked_module() {
		wp_set_current_user( 0 );
		$out = $this->decoded( elb_filter_content_for( self::$mods['trust'] ) );
		$this->assertStringNotContainsString( 'SECRET-REFLECTION-trust', $out );
		$this->assertStringContainsString( 'TAKEAWAY-trust', $out );
		$this->assertStringContainsString( 'elba-join', $out );
	}

	public function test_open_module_is_not_gated() {
		wp_set_current_user( 0 );
		$this->assertFalse( elb_is_gated( self::$mods['optimism'] ) );
		$this->assertTrue( elb_is_gated( self::$mods['trust'] ) );
	}

	public function test_member_gets_full_kit() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$out = $this->decoded( elb_filter_content_for( self::$mods['trust'] ) );
		$this->assertStringContainsString( 'SECRET-REFLECTION-trust', $out );
	}

	public function test_gate_fails_closed_when_no_kit_found() {
		wp_set_current_user( 0 );
		$post = get_post( self::$mods['trust'] );
		$out  = elb_teaser_content( '<p>UNEXPECTED-LAYOUT body text</p>', $post );
		$this->assertStringNotContainsString( 'UNEXPECTED-LAYOUT', $out );
		$this->assertStringContainsString( 'elba-join', $out );
	}

	public function test_kit_like_block_without_elt_is_left_alone_but_kit_stripped() {
		wp_set_current_user( 0 );
		$post    = get_post( self::$mods['trust'] );
		$other   = '[fusion_code]' . base64_encode( '<p>OTHER-BLOCK</p>' ) . '[/fusion_code]';
		$content = $other . $post->post_content;
		$out     = $this->decoded( elb_teaser_content( $content, $post ) );
		$this->assertStringContainsString( 'OTHER-BLOCK', $out );
		$this->assertStringNotContainsString( 'SECRET-REFLECTION-trust', $out );
	}
}

/** Run the content filter as it runs for $post_id in the loop. */
function elb_filter_content_for( $post_id ) {
	$GLOBALS['post'] = get_post( $post_id );
	setup_postdata( $GLOBALS['post'] );
	return elb_filter_content( $GLOBALS['post']->post_content );
}
