<?php
/**
 * WordPress cleanup: remove default output and behaviour the theme does not need.
 * Blocking the XML-RPC endpoint itself is handled at server level.
 *
 * @package BlockTheme
 */

declare( strict_types = 1 );

namespace ProjectBase\Theme\WordPressCleanup;

defined( 'ABSPATH' ) || exit;

// Hooks.
\add_action( 'init', __NAMESPACE__ . '\\remove_head_links' );
\add_filter( 'wp_headers', __NAMESPACE__ . '\\remove_pingback_header' );

// Disable the WordPress 7.2 /random/ redirect. Flush permalinks after changing this (wp rewrite flush).
\add_filter( 'wp_enable_random_content_redirect', '__return_false' );

/**
 * Remove the RSD (Really Simple Discovery) and Windows Live Writer manifest links from the head.
 *
 * @return void
 */
function remove_head_links(): void {
	\remove_action( 'wp_head', 'rsd_link' );
	\remove_action( 'wp_head', 'wlwmanifest_link' );
}

/**
 * Remove the X-Pingback HTTP header.
 *
 * @param array $headers Current list of headers.
 * @return array
 */
function remove_pingback_header( array $headers ): array {
	unset( $headers['X-Pingback'] );

	return $headers;
}
