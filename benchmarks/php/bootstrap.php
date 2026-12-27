<?php
/**
 * PHPBench bootstrap: loads WordPress, so benchmarks run against the real site in wp-env.
 *
 * @package ProjectBase
 */

declare( strict_types = 1 );

namespace ProjectBase\Benchmarks;

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// The wp-env container mounts WordPress in html/, next to the benchmarks/ and vendor/ mappings.
$wp_load = dirname( __DIR__, 2 ) . '/html/wp-load.php';

if ( ! is_readable( $wp_load ) ) {
	throw new \RuntimeException( 'WordPress was not found. Benchmarks run inside wp-env: npm run bench:php' );
}

$_SERVER['HTTP_HOST']   ??= 'localhost';
$_SERVER['REQUEST_URI'] ??= '/';

// Without this, WordPress turns an exception thrown by a benchmark into its generic "critical error" page.
define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );

require_once $wp_load;
