<?php
/**
 * Tests for the term list parser and matcher.
 *
 * @package VPLens
 */

use VPLens\Tracking\TermFilter;

/**
 * TermFilter tests.
 */
class Test_Term_Filter extends WP_UnitTestCase {
	/**
	 * Lines are trimmed, lowercased, de-duplicated; runs of * collapse.
	 *
	 * @return void
	 */
	public function test_parse_list_normalizes_lines() {
		$parsed = TermFilter::parse_list( "  Free  Shipping \nfree shipping\n\n***casino**\nVIAGRA" );

		$this->assertSame( array( 'free shipping', '*casino*', 'viagra' ), $parsed );
	}

	/**
	 * Arrays are accepted as well as text.
	 *
	 * @return void
	 */
	public function test_parse_list_accepts_arrays() {
		$this->assertSame( array( 'a', 'b' ), TermFilter::parse_list( array( 'A', ' b ', '', 'a' ) ) );
	}

	/**
	 * A lone * would match everything and is dropped.
	 *
	 * @return void
	 */
	public function test_parse_list_drops_match_all_lines() {
		$this->assertSame( array( 'ok' ), TermFilter::parse_list( "*\n**\nok" ) );
	}

	/**
	 * Exact lines match whole terms only, case-insensitively.
	 *
	 * @return void
	 */
	public function test_exact_match() {
		$list = array( 'casino' );

		$this->assertTrue( TermFilter::matches_any( 'Casino', $list ) );
		$this->assertTrue( TermFilter::matches_any( '  casino ', $list ) );
		$this->assertFalse( TermFilter::matches_any( 'casino bonus', $list ) );
	}

	/**
	 * Wildcards match any run of characters, and regex characters are literal.
	 *
	 * @return void
	 */
	public function test_wildcards() {
		$list = array( '*casino*', 'c++ *' );

		$this->assertTrue( TermFilter::matches_any( 'best casino bonus', $list ) );
		$this->assertTrue( TermFilter::matches_any( 'C++ tutorial', $list ) );
		$this->assertFalse( TermFilter::matches_any( 'cxx tutorial', $list ) );
		$this->assertFalse( TermFilter::matches_any( 'cassino', $list ) );
	}

	/**
	 * An empty list matches nothing.
	 *
	 * @return void
	 */
	public function test_empty_list() {
		$this->assertFalse( TermFilter::matches_any( 'anything', array() ) );
	}

	/**
	 * URLs and email addresses are recognised; ordinary terms with dots are not.
	 *
	 * @dataProvider data_url_or_email
	 *
	 * @param string $term     Term.
	 * @param bool   $expected Expected result.
	 *
	 * @return void
	 */
	public function test_looks_like_url_or_email( string $term, bool $expected ) {
		$this->assertSame( $expected, TermFilter::looks_like_url_or_email( $term ) );
	}

	/**
	 * Terms for test_looks_like_url_or_email().
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function data_url_or_email() {
		return array(
			'email'           => array( 'jane.doe@example.com', true ),
			'https url'       => array( 'https://example.com/page', true ),
			'www'             => array( 'www.example.com', true ),
			'domain and path' => array( 'example.com/checkout?x=1', true ),
			'library name'    => array( 'node.js', false ),
			'version number'  => array( 'version 2.5', false ),
			'plain words'     => array( 'red shoes', false ),
			'price'           => array( '$9.99', false ),
		);
	}
}
