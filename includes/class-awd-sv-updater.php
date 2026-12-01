<?php
/**
 * Updates from the AWD Digital GitHub repository.
 *
 * New versions appear on the WordPress Plugins screen like any other plugin
 * update. Each GitHub release has an "awd-scheduled-visibility.zip" asset
 * built by the release workflow, and that zip is what gets installed.
 *
 * Optional wp-config.php constants:
 *   AWD_SV_GITHUB_TOKEN     Read-only token, needed only while the repository is private.
 *   AWD_SV_DISABLE_UPDATES  Set to true to turn update checks off on a site.
 *
 * Uses Plugin Update Checker by Janis Elsts (MIT licence), bundled in lib/.
 *
 * @package AWD_Scheduled_Visibility
 */

defined( 'ABSPATH' ) || exit;

class AWD_SV_Updater {

	const REPO = 'https://github.com/AwesomeWebDesigns/awd-scheduled-visibility/';

	/** @var object|null The Plugin Update Checker instance. */
	public static $checker = null;

	public static function init() {
		if ( defined( 'AWD_SV_DISABLE_UPDATES' ) && AWD_SV_DISABLE_UPDATES ) {
			return;
		}

		$library = AWD_SV_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
		if ( ! file_exists( $library ) ) {
			return;
		}
		require_once $library;

		if ( ! class_exists( '\YahnisElsts\PluginUpdateChecker\v6\PucFactory' ) ) {
			return;
		}

		$checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
			apply_filters( 'awd_sv_update_repository', self::REPO ),
			AWD_SV_FILE,
			'awd-scheduled-visibility'
		);

		$checker->setBranch( 'main' );

		if ( defined( 'AWD_SV_GITHUB_TOKEN' ) && AWD_SV_GITHUB_TOKEN ) {
			$checker->setAuthentication( AWD_SV_GITHUB_TOKEN );
		}

		// Install the zip built by the release workflow, not GitHub's source archive.
		$checker->getVcsApi()->enableReleaseAssets( '/awd-scheduled-visibility\.zip($|[?&#])/i' );

		self::$checker = $checker;
	}
}
