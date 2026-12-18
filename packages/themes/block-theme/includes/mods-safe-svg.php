<?php
/**
 * Safe SVG modifications.
 * Limit SVG uploads to administrators and editors by default.
 *
 * @package BlockTheme
 */

declare( strict_types = 1 );

namespace ProjectBase\Theme\ModsSafeSVG;

defined( 'ABSPATH' ) || exit;

// Hooks.
\add_filter( 'safe_svg_current_user_can_upload', __NAMESPACE__ . '\\restrict_upload_roles' );

/**
 * Only let editors and above (capability: edit_others_posts) upload SVGs.
 * Respects the Settings > Media role setting once it has been saved.
 *
 * @param bool $can_upload Whether the current user can upload SVGs.
 * @return bool
 */
function restrict_upload_roles( bool $can_upload ): bool {
	// A saved Safe SVG role setting takes over.
	if ( ! empty( \get_option( 'safe_svg_upload_roles', [] ) ) ) {
		return $can_upload;
	}

	if ( ! $can_upload ) {
		return false;
	}

	// Editor level and up (administrators and editors, plus super admins on multisite).
	return \current_user_can( 'edit_others_posts' );
}
