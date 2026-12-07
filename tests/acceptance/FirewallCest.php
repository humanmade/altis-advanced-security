<?php
/**
 * Tests for the Patchstack firewall bundled with Altis Advanced Security.
 *
 * phpcs:disable WordPress.Files, WordPress.NamingConventions, PSR1.Classes.ClassDeclaration.MissingNamespace, HM.Functions.NamespacedFunctions
 */

/**
 * Test the firewall blocks and logs matching requests.
 */
class FirewallCest {

	/**
	 * Firewall log table.
	 */
	const LOG_TABLE = 'wp_patchstack_firewall_log';

	/**
	 * Firewall rule id, stored in the log as '55' . id.
	 */
	const RULE_ID = 99999;

	/**
	 * Log entry id for the test rule.
	 */
	const LOG_FID = 5599999;

	/**
	 * Options the tests change, mapped to their original values.
	 *
	 * @var array
	 */
	protected $original_options = [];

	/**
	 * Warm up the site and record the Patchstack options.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function _before( AcceptanceTester $I ) {
		// The first request runs Patchstack's activation, which would overwrite the licence options.
		$I->amOnPage( '/' );

		$this->original_options = [];
		foreach ( $this->get_option_names() as $name ) {
			$this->original_options[ $name ] = $I->grabFromDatabase( 'wp_options', 'option_value', [ 'option_name' => $name ] );
		}

		$I->dontHaveInDatabase( self::LOG_TABLE, [ 'fid' => self::LOG_FID ] );
	}

	/**
	 * Restore the Patchstack options and remove the log rows added by the test.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function _after( AcceptanceTester $I ) {
		foreach ( $this->original_options as $name => $value ) {
			$I->dontHaveOptionInDatabase( $name );
			if ( $value !== false ) {
				$I->haveOptionInDatabase( $name, $value );
			}
		}
		$I->dontHaveInDatabase( self::LOG_TABLE, [ 'fid' => self::LOG_FID ] );
		$this->flush_cache( $I );
	}

	/**
	 * A request matching a firewall rule is blocked.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testMatchingRequestIsBlocked( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a Patchstack firewall rule is blocked.' );

		$this->enable_firewall( $I, true );

		$I->amOnPage( '/?pstest=block' );
		$I->see( 'Access Denied' );
		$I->see( 'This request has been blocked by Patchstack.' );
	}

	/**
	 * A request not matching any firewall rule is allowed.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testNonMatchingRequestIsAllowed( AcceptanceTester $I ) {
		$I->wantToTest( 'A request not matching a Patchstack firewall rule is not blocked.' );

		$this->enable_firewall( $I, true );

		$I->amOnPage( '/?pstest=ok' );
		$I->dontSee( 'Access Denied' );
		$I->dontSee( 'This request has been blocked by Patchstack.' );
		$I->dontSeeInDatabase( self::LOG_TABLE, [ 'fid' => self::LOG_FID ] );
	}

	/**
	 * A blocked request is logged once.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testBlockedRequestIsLogged( AcceptanceTester $I ) {
		$I->wantToTest( 'A blocked request is recorded once in the Patchstack firewall log.' );

		$this->enable_firewall( $I, true );

		$I->amOnPage( '/?pstest=block' );
		$I->see( 'Access Denied' );

		$I->seeNumRecords( 1, self::LOG_TABLE, [ 'fid' => self::LOG_FID ] );
		$I->seeInDatabase( self::LOG_TABLE, [
			'fid' => self::LOG_FID,
			'request_uri' => '/?pstest=block',
			'block_type' => 'BLOCK',
		] );
	}

	/**
	 * Without an active licence the firewall does not block.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testUnlicensedFirewallDoesNotBlock( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a rule is not blocked when the firewall is unlicensed.' );

		$this->enable_firewall( $I, false );

		$I->amOnPage( '/?pstest=block' );
		$I->dontSee( 'Access Denied' );
		$I->dontSee( 'This request has been blocked by Patchstack.' );
		$I->dontSeeInDatabase( self::LOG_TABLE, [ 'fid' => self::LOG_FID ] );
	}

	/**
	 * Names of the options set by the tests.
	 *
	 * @return string[]
	 */
	protected function get_option_names() : array {
		return [
			'patchstack_license_activated',
			'patchstack_license_free',
			'patchstack_license_expiry',
			'patchstack_basic_firewall',
			'patchstack_firewall_rules_v3',
		];
	}

	/**
	 * Set the options for the test rule, with the licence active or not.
	 *
	 * @param AcceptanceTester $I Tester
	 * @param bool $licensed Whether the licence options enable the firewall.
	 */
	protected function enable_firewall( AcceptanceTester $I, bool $licensed ) {
		$rules = [
			[
				'id' => self::RULE_ID,
				'title' => 'Altis test rule',
				'type' => 'BLOCK',
				'rules' => [
					[
						'parameter' => 'get.pstest',
						'match' => [
							'type' => 'equals',
							'value' => 'block',
						],
					],
				],
			],
		];

		$options = [
			'patchstack_license_activated' => $licensed ? '1' : '0',
			'patchstack_license_free' => $licensed ? '0' : '1',
			// A far-future expiry stops the plugin calling the Patchstack API.
			'patchstack_license_expiry' => '2099-01-01 00:00:00',
			'patchstack_basic_firewall' => '1',
			'patchstack_firewall_rules_v3' => json_encode( $rules ),
		];

		foreach ( $options as $name => $value ) {
			$I->dontHaveOptionInDatabase( $name );
			$I->haveOptionInDatabase( $name, $value );
		}

		$this->flush_cache( $I );
	}

	/**
	 * Flush the object cache so the site sees options written directly to the database.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	protected function flush_cache( AcceptanceTester $I ) {
		$I->wpCli( 'cache flush' );
	}

}
