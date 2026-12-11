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
	 * Firewall rule id for the BLOCK rule, stored in the log as '55' . id.
	 */
	const BLOCK_RULE_ID = 99999;

	/**
	 * Log entry id for the BLOCK rule.
	 */
	const BLOCK_FID = 5599999;

	/**
	 * Firewall rule id for the LOG rule.
	 */
	const LOG_RULE_ID = 99998;

	/**
	 * Log entry id for the LOG rule.
	 */
	const LOG_FID = 5599998;

	/**
	 * Options the tests change, mapped to their original values, or null if the option did not exist.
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

		$options_table = $I->grabPrefixedTableNameFor( 'options' );
		$this->original_options = [];
		foreach ( $this->get_option_names() as $name ) {
			// Raw value, as grabOptionFromDatabase() turns '0' into ''.
			$value = $I->grabFromDatabase( $options_table, 'option_value', [ 'option_name' => $name ] );
			$this->original_options[ $name ] = $value === false ? null : $value;
		}

		$this->remove_log_rows( $I );
	}

	/**
	 * Restore the Patchstack options and remove the log rows added by the test.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function _after( AcceptanceTester $I ) {
		foreach ( $this->original_options as $name => $value ) {
			$I->dontHaveOptionInDatabase( $name );
			if ( $value !== null ) {
				$I->haveOptionInDatabase( $name, $value );
			}
		}
		$this->remove_log_rows( $I );
		$this->flush_cache( $I );
	}

	/**
	 * A request matching a firewall rule is blocked and logged.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testBlockedRequestIsLogged( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a Patchstack firewall rule is blocked and recorded in the firewall log.' );

		$this->enable_firewall( $I );

		$I->amOnPage( '/?pstest=block' );
		$I->see( 'Access Denied' );
		$I->see( 'This request has been blocked by Patchstack.' );

		$I->seeInDatabase( $I->grabPrefixedTableNameFor( 'patchstack_firewall_log' ), [
			'fid' => self::BLOCK_FID,
			'request_uri' => '/?pstest=block',
			'block_type' => 'BLOCK',
		] );
	}

	/**
	 * A request not matching any firewall rule is allowed.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testNonMatchingRequestIsAllowed( AcceptanceTester $I ) {
		$I->wantToTest( 'A request not matching a Patchstack firewall rule is not blocked.' );

		$this->enable_firewall( $I );

		$this->see_not_blocked( $I, '/?pstest=ok' );
	}

	/**
	 * The firewall runs once per request, not once early and again on plugins_loaded.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testFirewallRunsOnce( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a Patchstack LOG rule is recorded once.' );

		$this->enable_firewall( $I );

		$I->amOnPage( '/?pstest=log' );
		$I->dontSee( 'Access Denied' );

		$I->seeNumRecords( 1, $I->grabPrefixedTableNameFor( 'patchstack_firewall_log' ), [ 'fid' => self::LOG_FID ] );
	}

	/**
	 * The early run does not check user roles, so it blocks administrators.
	 *
	 * The later run on plugins_loaded lets administrators through, so this only passes when the early run happens.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testEarlyRunBlocksAdministrators( AcceptanceTester $I ) {
		$I->wantToTest( 'The early Patchstack firewall run blocks a matching request from a logged in administrator.' );

		$this->enable_firewall( $I );

		$I->loginAsAdmin();
		$I->amOnPage( '/?pstest=block' );
		$I->see( 'Access Denied' );
	}

	/**
	 * Without an active licence the firewall does not block.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testInactiveLicenceDoesNotBlock( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a rule is not blocked when the licence is not activated.' );

		$this->enable_firewall( $I, [ 'patchstack_license_activated' => '0' ] );

		$this->see_not_blocked( $I, '/?pstest=block' );
	}

	/**
	 * On the free plan the firewall does not block.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testFreePlanDoesNotBlock( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a rule is not blocked on the free plan.' );

		$this->enable_firewall( $I, [
			'patchstack_license_activated' => '1',
			'patchstack_license_free' => '1',
		] );

		$this->see_not_blocked( $I, '/?pstest=block' );
	}

	/**
	 * With the basic firewall setting off the firewall does not block.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	public function testBasicFirewallOffDoesNotBlock( AcceptanceTester $I ) {
		$I->wantToTest( 'A request matching a rule is not blocked when the basic firewall setting is off.' );

		$this->enable_firewall( $I, [ 'patchstack_basic_firewall' => '0' ] );

		$this->see_not_blocked( $I, '/?pstest=block' );
	}

	/**
	 * Names of the options set or changed by the tests.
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
			'patchstack_hits_all_time',
			'patchstack_hits_last_30',
		];
	}

	/**
	 * Set the options for the test rules, with a valid licence unless overridden.
	 *
	 * @param AcceptanceTester $I Tester
	 * @param array $overrides Option values to use instead of the licensed defaults.
	 */
	protected function enable_firewall( AcceptanceTester $I, array $overrides = [] ) {
		$rules = [
			[
				'id' => self::BLOCK_RULE_ID,
				'title' => 'Altis test block rule',
				'type' => 'BLOCK',
				// Without this, the later run on plugins_loaded skips the rule for administrators.
				'bypass_whitelist' => false,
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
			[
				'id' => self::LOG_RULE_ID,
				'title' => 'Altis test log rule',
				'type' => 'LOG',
				'rules' => [
					[
						'parameter' => 'get.pstest',
						'match' => [
							'type' => 'equals',
							'value' => 'log',
						],
					],
				],
			],
		];

		$options = array_merge( [
			'patchstack_license_activated' => '1',
			'patchstack_license_free' => '0',
			// A far-future expiry stops the plugin calling the Patchstack API.
			'patchstack_license_expiry' => '2099-01-01 00:00:00',
			'patchstack_basic_firewall' => '1',
			'patchstack_firewall_rules_v3' => json_encode( $rules ),
		], $overrides );

		foreach ( $options as $name => $value ) {
			$I->dontHaveOptionInDatabase( $name );
			$I->haveOptionInDatabase( $name, $value );
		}

		$this->flush_cache( $I );
	}

	/**
	 * Check a request is not blocked and nothing is logged for the test rules.
	 *
	 * @param AcceptanceTester $I Tester
	 * @param string $url Request path and query.
	 */
	protected function see_not_blocked( AcceptanceTester $I, string $url ) {
		$I->amOnPage( $url );
		$I->dontSee( 'Access Denied' );
		$I->dontSee( 'This request has been blocked by Patchstack.' );

		$log_table = $I->grabPrefixedTableNameFor( 'patchstack_firewall_log' );
		$I->dontSeeInDatabase( $log_table, [ 'fid' => self::BLOCK_FID ] );
		$I->dontSeeInDatabase( $log_table, [ 'fid' => self::LOG_FID ] );
	}

	/**
	 * Remove the log rows for the test rules.
	 *
	 * @param AcceptanceTester $I Tester
	 */
	protected function remove_log_rows( AcceptanceTester $I ) {
		$log_table = $I->grabPrefixedTableNameFor( 'patchstack_firewall_log' );
		$I->dontHaveInDatabase( $log_table, [ 'fid' => self::BLOCK_FID ] );
		$I->dontHaveInDatabase( $log_table, [ 'fid' => self::LOG_FID ] );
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
