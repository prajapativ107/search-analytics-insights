<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite, then the plugin.
 *
 * Install the suite first with bin/install-wp-tests.sh.
 *
 * @package VPLens
 */

$vplens_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $vplens_tests_dir ) {
	$vplens_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

$vplens_polyfills = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', false !== $vplens_polyfills ? $vplens_polyfills : dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

if ( ! file_exists( "{$vplens_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$vplens_tests_dir}/includes/functions.php. Run bin/install-wp-tests.sh first." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

require_once "{$vplens_tests_dir}/includes/functions.php";

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/searchlens-search-analytics.php';
	}
);

require "{$vplens_tests_dir}/includes/bootstrap.php";
require __DIR__ . '/includes/class-vplens-test-case.php';
