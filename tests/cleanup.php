<?php
/** Run only in a disposable site: wp --skip-plugins=ko-revision-limit eval-file /path/to/tests/cleanup.php */
// KO Divi Revisions Limiter: Cleanup integration checks.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( "Run with WP-CLI in a disposable WordPress installation.\n" );
}
require dirname( __DIR__ ) . '/ko-revision-limit.php';
wp_set_current_user( 1 );

function ko_cleanup_assert( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}
function ko_cleanup_scan() {
	$plan = ko_revision_limit_cleanup_request( 'start' );
	while ( ! is_wp_error( $plan ) && 'scanning' === $plan['phase'] ) {
		$plan = ko_revision_limit_cleanup_request( 'scan', $plan['token'] );
	}
	if ( is_wp_error( $plan ) ) { throw new RuntimeException( $plan->get_error_message() ); }
	return $plan;
}
function ko_cleanup_finish( $plan ) {
	do {
		$plan = ko_revision_limit_cleanup_request( 'delete', $plan['token'], true );
		if ( is_wp_error( $plan ) ) { throw new RuntimeException( $plan->get_error_message() ); }
	} while ( 'deleting' === $plan['phase'] );
	return $plan;
}

register_post_type( 'ko_cleanup_qa', array( 'supports' => array( 'title', 'editor', 'revisions' ) ) );
register_post_type( 'ko_cleanup_zero_qa', array( 'supports' => array( 'title', 'editor', 'revisions' ) ) );
register_post_type( 'ko_cleanup_no_qa', array( 'supports' => array( 'title', 'editor' ) ) );
update_option( 'ko_revision_limit_settings', array( 'default_limit' => 1000, 'post_type_limits' => array() ) );
$parents = array();
// More than 10 parents and 100 candidates exercise both scan and deletion pagination.
for ( $p = 0; $p < 12; $p++ ) {
	$type = $p ? 'ko_cleanup_qa' : 'ko_cleanup_zero_qa';
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Cleanup fixture', 'post_content' => 'Revision 0' ) );
	for ( $i = 1; $i <= 14; $i++ ) {
		wp_update_post( array( 'ID' => $id, 'post_content' => 'Revision ' . $i ) );
	}
	$parents[ $id ] = ko_revision_limit_cleanup_revision_ids( $id );
}
$first = array_key_first( $parents );
$regular_parent = array_key_last( $parents );
$autosave = _wp_put_post_revision( $first, true );
$no_support = wp_insert_post( array( 'post_type' => 'ko_cleanup_no_qa', 'post_status' => 'publish' ) );
$unsupported_revision = _wp_put_post_revision( $no_support );
$orphan = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => 999999999, 'post_name' => '999999999-revision-v1' ) );
$settings = array( 'default_limit' => 1000, 'post_type_limits' => array( 'ko_cleanup_qa' => 3, 'ko_cleanup_zero_qa' => 0 ) );
update_option( 'ko_revision_limit_settings', $settings );
$expected = 0;
foreach ( $parents as $id => $ids ) { $expected += count( $ids ) - ( $id === $first ? 0 : 3 ); }

$plan = ko_cleanup_scan();
ko_cleanup_assert( 'ready' === $plan['phase'] && $expected === $plan['total'], 'Preview reports the exact deletion count across scan batches.' );
ko_cleanup_assert( 12 === $plan['items'] && 1 === $plan['zero_items'], 'Preview counts affected items and highlights a zero limit.' );
ko_cleanup_assert( count( ko_revision_limit_cleanup_revision_ids( $first ) ) === count( $parents[ $first ] ), 'Preview does not delete revisions.' );
$unconfirmed = ko_revision_limit_cleanup_request( 'delete', $plan['token'], false );
ko_cleanup_assert( is_wp_error( $unconfirmed ) && 'confirmation_required' === $unconfirmed->get_error_code(), 'Deletion requires explicit confirmation.' );

wp_set_current_user( 0 );
ko_cleanup_assert( is_wp_error( ko_revision_limit_cleanup_request( 'delete', $plan['token'], true ) ), 'Unauthorized users cannot delete previewed revisions.' );
wp_set_current_user( 1 );
$other = username_exists( 'ko_cleanup_other_admin' );
if ( ! $other ) { $other = wp_insert_user( array( 'user_login' => 'ko_cleanup_other_admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) ); }
wp_set_current_user( $other );
ko_cleanup_assert( is_wp_error( ko_revision_limit_cleanup_request( 'delete', $plan['token'], true ) ), 'A preview cannot be used by a different administrator.' );
wp_set_current_user( 1 );
$key = ko_revision_limit_cleanup_key( $plan['token'] );
add_option( $key . '_lock', time(), '', false );
$locked = ko_revision_limit_cleanup_request( 'delete', $plan['token'], true );
ko_cleanup_assert( is_wp_error( $locked ) && 'busy' === $locked->get_error_code(), 'Overlapping requests are blocked by an atomic lock.' );
delete_option( $key . '_lock' );

$changed = $settings;
$changed['default_limit'] = 999;
update_option( 'ko_revision_limit_settings', $changed );
$stale = ko_revision_limit_cleanup_request( 'delete', $plan['token'], true );
ko_cleanup_assert( is_wp_error( $stale ) && 'changed_settings' === $stale->get_error_code(), 'Changing saved limits invalidates the preview before deletion.' );
update_option( 'ko_revision_limit_settings', $settings );
$result = ko_revision_limit_cleanup_request( 'cancel', $plan['token'] );
ko_cleanup_assert( 'cancelled' === $result['phase'] && count( ko_revision_limit_cleanup_revision_ids( $first ) ) === count( $parents[ $first ] ), 'Cancelling a preview deletes no revisions.' );
ko_cleanup_assert( is_wp_error( ko_revision_limit_cleanup_request( 'delete', $plan['token'], true ) ), 'Cancelled previews cannot be reused.' );

$incomplete = ko_revision_limit_cleanup_request( 'start' );
ko_cleanup_assert( is_wp_error( ko_revision_limit_cleanup_request( 'delete', $incomplete['token'], true ) ), 'Incomplete scans cannot be confirmed for deletion.' );
ko_revision_limit_cleanup_request( 'cancel', $incomplete['token'] );

$plan = ko_cleanup_scan();
// A missing stored chunk must stop deletion rather than guess a replacement plan.
$missing_key = ko_revision_limit_cleanup_key( $plan['token'] ) . '_c0';
$chunk = get_transient( $missing_key );
delete_transient( $missing_key );
$missing = ko_revision_limit_cleanup_request( 'delete', $plan['token'], true );
ko_cleanup_assert( is_wp_error( $missing ) && count( ko_revision_limit_cleanup_revision_ids( $first ) ) === count( $parents[ $first ] ), 'Missing preview data stops cleanup before deletion.' );
set_transient( $missing_key, $chunk, 30 * MINUTE_IN_SECONDS );
// Simulate a save after preview: core pruning removes some reviewed candidates.
wp_update_post( array( 'ID' => $regular_parent, 'post_content' => 'New content after preview' ) );
$newest = ko_revision_limit_cleanup_revision_ids( $regular_parent );
$done = ko_cleanup_finish( $plan );
ko_cleanup_assert( 'done' === $done['phase'] && $expected === $done['deleted'] + $done['skipped'] && 0 === $done['failed'], 'Confirmed cleanup runs in batches and accounts for every previewed ID.' );
ko_cleanup_assert( $done['skipped'] > 0, 'Revisions removed after preview are safely skipped.' );
ko_cleanup_assert( 'New content after preview' === get_post( $regular_parent )->post_content, 'Cleanup does not alter current content or new revisions created after preview.' );
foreach ( $parents as $id => $ids ) {
	$expected_ids = $id === $first ? array() : ( $id === $regular_parent ? $newest : array_slice( $ids, 0, 3 ) );
	ko_cleanup_assert( $expected_ids === ko_revision_limit_cleanup_revision_ids( $id ), 'Cleanup keeps exactly the newest revisions within the effective limit.' );
}
ko_cleanup_assert( false !== wp_is_post_autosave( $autosave ), 'Cleanup preserves autosaves even when the saved limit is zero.' );
ko_cleanup_assert( get_post( $unsupported_revision ) && get_post( $orphan ), 'Unsupported types and orphan revisions are untouched.' );
$replay = ko_revision_limit_cleanup_request( 'delete', $plan['token'], true );
ko_cleanup_assert( $replay['deleted'] === $done['deleted'], 'Replaying a completed request does not delete anything else.' );
ko_revision_limit_cleanup_request( 'cancel', $plan['token'] );
$expired = ko_revision_limit_cleanup_request( 'start' );
$key = ko_revision_limit_cleanup_key( $expired['token'] );
$expired_state = get_transient( $key );
$expired_state['expires'] = time() - 1;
set_transient( $key, $expired_state, MINUTE_IN_SECONDS );
$expired_result = ko_revision_limit_cleanup_request( 'scan', $expired['token'] );
ko_cleanup_assert( is_wp_error( $expired_result ) && 'expired' === $expired_result->get_error_code(), 'Expired previews cannot scan or delete.' );
delete_transient( $key );
delete_option( 'ko_revision_limit_settings' );
WP_CLI::success( 'All cleanup integration checks passed.' );
// END KO Divi Revisions Limiter: Cleanup integration checks.
