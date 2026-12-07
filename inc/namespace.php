<?php
/**
 * Altis Advanced Security Module.
 *
 * @package altis/advanced-security
 */

namespace Altis\Advanced_Security;

use Altis;

/**
 * Set up action hooks.
 *
 * @return void
 */
function bootstrap() {
	// No need for the mu-plugin file to be written.
	define( 'PS_DISABLE_MU', true );
	add_action( 'plugins_loaded', __NAMESPACE__ . '\\on_plugins_loaded', 1 );
	add_action( 'muplugins_loaded', __NAMESPACE__ . '\\on_muplugins_loaded', 1 );
	add_action( 'admin_menu', __NAMESPACE__ . '\\remove_options_page', 99 );
	add_action( 'network_admin_menu', __NAMESPACE__ . '\\remove_network_page', 99 );
}

/**
 * Load plugins.
 *
 * @return void
 */
function on_plugins_loaded() {
	$config = Altis\get_config()['modules']['advanced-security'];

	if ( $config['enabled'] ) {
		if ( file_exists( Altis\ROOT_DIR . '/content/plugins/patchstack/patchstack.php' ) ) {
			require_once Altis\ROOT_DIR . '/content/plugins/patchstack/patchstack.php';

			// Grab the Patchstack object and call activate().
			$activated = get_option( 'patchstack_first_activated' );
			if ( ! $activated ) {
				if ( function_exists( 'patchstack' ) ) {
					patchstack()->activate();
				}
			}
		}

		// check whether we have the client id and secret key variables/secrets set
		$client_id = Altis\get_variable( 'PATCHSTACK_CLIENTID' );
		$secret_key = Altis\get_variable( 'PATCHSTACK_SECRETKEY' );
		if ( $client_id && $secret_key ) {
			// check if the plugin is already connected
			if ( get_option( 'patchstack_clientid', false ) === false || get_option( 'patchstack_secretkey', false ) == false ) {
				// set the client id and secret key
				update_option( 'patchstack_clientid', $client_id );
				update_option( 'patchstack_secretkey', $secret_key );
				// The plugin will self activate from here
			}
		}

		// Always redact logs.
		add_filter( 'pre_option_patchstack_log_redaction', '__return_true' );
	}
}

/**
 * Load mu-plugins.
 *
 * @return void
 */
function on_muplugins_loaded() {
	$config = Altis\get_config()['modules']['advanced-security'];

	if ( $config['enabled'] ) {
		// Same checks as Patchstack's own mu-plugin loader: only run when licensed and the firewall is on.
		if ( (int) get_option( 'patchstack_license_activated', 0 ) === 0 || (int) get_option( 'patchstack_basic_firewall', 0 ) !== 1 || (int) get_option( 'patchstack_license_free', 0 ) === 1 ) {
			return;
		}

		if ( file_exists( Altis\ROOT_DIR . '/content/plugins/patchstack/patchstack.php' ) ) {
			require_once Altis\ROOT_DIR . '/content/plugins/patchstack/patchstack.php';

			if ( ! class_exists( 'P_Firewall' ) || ! class_exists( 'P_Core' ) ) {
				// Require the core and firewall files.
				require_once Altis\ROOT_DIR . '/content/plugins/patchstack/includes/core.php';
				require_once Altis\ROOT_DIR . '/content/plugins/patchstack/includes/firewall.php';

				// For rare situations where it did not load properly.
				if ( ! class_exists( 'P_Firewall' ) || ! class_exists( 'P_Core' ) ) {
					return;
				}
			}

			// Initialize and launch.
			try {
				$core = new \P_Core( null );
				new \P_Firewall( true, $core, false, true );
			} catch ( \Exception $e ) {
				//
			}
			define( 'PS_FW_MU_RAN', true );
		}
	}
}

/**
 * Remove the options page from the Settings menu.
 *
 * @return void
 */
function remove_options_page() {
	remove_submenu_page( 'options-general.php', 'patchstack' );
}

/**
 * Remove the network admin menu.
 *
 * @return void
 */
function remove_network_page() {
	remove_menu_page( 'patchstack-multisite' );
}
