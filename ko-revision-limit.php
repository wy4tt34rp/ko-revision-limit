<?php
/**
 * Plugin Name: KO: Divi Revisions Limiter
 * Description: Set saved revision limits for Divi 4 and Divi 5 sites. Defaults to 25, with optional limits by content type.
 * Version: 1.2.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Ocular Acumen
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ko-revision-limit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// KO Revision Limit: Cap WordPress revision retention.
/** Return validated settings without creating an option on activation. */
function ko_revision_limit_settings() {
	$saved = get_option( 'ko_revision_limit_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	$default = ko_revision_limit_valid_number( $saved['default_limit'] ?? null );
	$settings = array( 'default_limit' => null === $default ? 25 : $default, 'post_type_limits' => array() );
	if ( isset( $saved['post_type_limits'] ) && is_array( $saved['post_type_limits'] ) ) {
		foreach ( $saved['post_type_limits'] as $type => $value ) {
			$limit = ko_revision_limit_valid_number( $value );
			if ( null !== $limit ) {
				$settings['post_type_limits'][ $type ] = $limit;
			}
		}
	}
	return $settings;
}

/** Accept whole numbers from 0 to 1000; return null for invalid input. */
function ko_revision_limit_valid_number( $value ) {
	if ( ! is_int( $value ) && ! is_string( $value ) ) {
		return null;
	}
	if ( ! preg_match( '/^(0|[1-9][0-9]{0,3})$/D', (string) $value ) || (int) $value > 1000 ) {
		return null;
	}
	return (int) $value;
}

/**
 * Limit retention without enabling disabled revisions or raising smaller limits.
 *
 * @param int     $number Existing revision retention limit; negative means unlimited.
 * @param WP_Post $post   Item whose retention limit is being calculated.
 * @return int
 */
function ko_revision_limit_cap( $number, $post ) {
	if ( ! post_type_supports( $post->post_type, 'revisions' ) ) {
		return 0;
	}

	$number = (int) $number;
	$settings = ko_revision_limit_settings();
	$limit = $settings['post_type_limits'][ $post->post_type ] ?? $settings['default_limit'];

	return $number < 0 ? $limit : min( $limit, $number );
}

add_filter( 'wp_revisions_to_keep', 'ko_revision_limit_cap', PHP_INT_MAX, 2 );

/**
 * Also cap the post-type filter, which WordPress applies after the general filter.
 *
 * @param string $post_type Registered post-type name.
 * @return void
 */
function ko_revision_limit_register_post_type( $post_type ) {
	add_filter( 'wp_' . $post_type . '_revisions_to_keep', 'ko_revision_limit_cap', PHP_INT_MAX, 2 );
}

add_action( 'registered_post_type', 'ko_revision_limit_register_post_type' );

foreach ( get_post_types() as $ko_revision_limit_post_type ) {
	ko_revision_limit_register_post_type( $ko_revision_limit_post_type );
}
unset( $ko_revision_limit_post_type );
// END KO Revision Limit: Cap WordPress revision retention.

require_once __DIR__ . '/includes/admin-settings.php';
require_once __DIR__ . '/includes/cleanup.php';
