<?php
/**
 * Run only in a disposable WordPress installation:
 * wp --skip-plugins=ko-revision-limit eval-file /path/to/tests/integration.php
 * Creates test content and exercises real WordPress revision storage and pruning.
 */

// KO Revision Limit: WordPress integration checks.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( "Run with WP-CLI in a disposable WordPress installation.\n" );
}

function ko_revision_limit_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	WP_CLI::log( 'PASS: ' . $message );
}

function ko_revision_limit_test_save( $id, $number ) {
	$result = wp_update_post( array( 'ID' => $id, 'post_content' => 'Revision ' . $number ), true );
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}
}

wp_set_current_user( 1 );
delete_option( 'ko_revision_limit_settings' );
$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Retention fixture', 'post_content' => 'Revision 0' ), true );
ko_revision_limit_test_assert( ! is_wp_error( $id ), 'Create a real WordPress page.' );
for ( $i = 1; $i <= 35; $i++ ) {
	ko_revision_limit_test_save( $id, $i );
}
$before = count( wp_get_post_revisions( $id ) );
ko_revision_limit_test_assert( $before > 25, 'Fixture starts with more than 25 saved revisions.' );

require dirname( __DIR__ ) . '/ko-revision-limit.php';
ko_revision_limit_test_assert( count( wp_get_post_revisions( $id ) ) === $before, 'Loading the plugin does not bulk-delete existing history.' );
ko_revision_limit_test_save( $id, 36 );
$revisions = array_values( wp_get_post_revisions( $id, array( 'order' => 'ASC', 'orderby' => 'ID' ) ) );
ko_revision_limit_test_assert( count( $revisions ) === 25, 'Next changed save prunes existing history to 25 revisions.' );
ko_revision_limit_test_assert( 'Revision 12' === $revisions[0]->post_content && 'Revision 36' === $revisions[24]->post_content, 'The newest 25 revisions are retained in order.' );

$count = count( $revisions );
ko_revision_limit_test_save( $id, 36 );
ko_revision_limit_test_assert( count( wp_get_post_revisions( $id ) ) === $count, 'An unchanged save does not create an extra revision.' );

require_once ABSPATH . 'wp-admin/includes/post.php';
$autosave = wp_create_post_autosave( array( 'post_ID' => $id, 'post_type' => 'page', 'post_title' => 'Retention fixture', 'post_content' => 'Unsaved work', 'post_excerpt' => '' ) );
ko_revision_limit_test_assert( is_int( $autosave ) && $autosave > 0, 'WordPress can still create an autosave.' );
for ( $i = 37; $i <= 67; $i++ ) {
	ko_revision_limit_test_save( $id, $i );
}
ko_revision_limit_test_assert( false !== wp_is_post_autosave( $autosave ), 'Old autosave survives repeated revision pruning.' );
$regular = array_filter( wp_get_post_revisions( $id ), function ( $revision ) { return ! wp_is_post_autosave( $revision ); } );
ko_revision_limit_test_assert( count( $regular ) <= 25 && count( $regular ) > 0, 'Saved revisions remain capped when an autosave exists.' );
$restore = end( $regular );
wp_restore_post_revision( $restore->ID );
ko_revision_limit_test_assert( get_post( $id )->post_content === $restore->post_content, 'Retained revisions can still be restored.' );

register_post_type( 'ko_revision_qa', array( 'public' => false, 'supports' => array( 'title', 'editor', 'revisions' ) ) );
add_filter( 'wp_ko_revision_qa_revisions_to_keep', function () { return 100; }, 10 );
$custom = wp_insert_post( array( 'post_type' => 'ko_revision_qa', 'post_status' => 'publish', 'post_content' => 'Revision 0' ) );
ko_revision_limit_test_assert( 25 === wp_revisions_to_keep( get_post( $custom ) ), 'Late-registered custom types and larger per-type policies are capped.' );
for ( $i = 1; $i <= 30; $i++ ) {
	ko_revision_limit_test_save( $custom, $i );
}
ko_revision_limit_test_assert( 25 === count( wp_get_post_revisions( $custom ) ), 'Custom content also retains only 25 revisions.' );

add_filter( 'wp_page_revisions_to_keep', function () { return 4; }, 10 );
ko_revision_limit_test_assert( 4 === wp_revisions_to_keep( get_post( $id ) ), 'A stricter per-type limit is preserved.' );
ko_revision_limit_test_save( $id, 68 );
$regular = array_filter( wp_get_post_revisions( $id ), function ( $revision ) { return ! wp_is_post_autosave( $revision ); } );
ko_revision_limit_test_assert( count( $regular ) <= 4, 'WordPress prunes according to the stricter limit.' );
add_filter( 'wp_page_revisions_to_keep', '__return_zero', 20 );
ko_revision_limit_test_assert( 0 === wp_revisions_to_keep( get_post( $id ) ), 'Disabled revisions remain disabled.' );

register_post_type( 'ko_no_revision_qa', array( 'public' => false, 'supports' => array( 'title', 'editor' ) ) );
add_filter( 'wp_ko_no_revision_qa_revisions_to_keep', function () { return 100; }, 10 );
$unsupported = wp_insert_post( array( 'post_type' => 'ko_no_revision_qa', 'post_status' => 'publish' ) );
ko_revision_limit_test_assert( 0 === wp_revisions_to_keep( get_post( $unsupported ) ), 'Unsupported content types are not given revision support.' );

// Exercise settings validation and actual retention with administrator overrides.
ko_revision_limit_register_settings();
update_option( 'ko_revision_limit_settings', array( 'default_limit' => '12', 'post_type_limits' => array( 'page' => '3', 'ko_revision_qa' => '30' ) ) );
$settings = ko_revision_limit_settings();
ko_revision_limit_test_assert( 12 === $settings['default_limit'] && 30 === $settings['post_type_limits']['ko_revision_qa'], 'Administrator limits are validated and saved as integers.' );
remove_filter( 'wp_page_revisions_to_keep', '__return_zero', 20 );
ko_revision_limit_test_assert( 3 === wp_revisions_to_keep( get_post( $id ) ), 'A content type override replaces the default limit.' );
ko_revision_limit_test_assert( 30 === wp_revisions_to_keep( get_post( $custom ) ), 'A content type override may exceed the default limit.' );
for ( $i = 31; $i <= 65; $i++ ) {
	ko_revision_limit_test_save( $custom, $i );
}
ko_revision_limit_test_assert( 30 === count( wp_get_post_revisions( $custom ) ), 'WordPress retains the administrator-configured number of revisions.' );

$old = get_option( 'ko_revision_limit_settings' );
foreach ( array( -1, '2.5', '1001', array( 25 ), '<script>alert(1)</script>', '' ) as $bad ) {
	update_option( 'ko_revision_limit_settings', array( 'default_limit' => $bad ) );
	ko_revision_limit_test_assert( $old === get_option( 'ko_revision_limit_settings' ), 'Invalid default input leaves the previous settings intact.' );
}
update_option( 'ko_revision_limit_settings', array( 'default_limit' => 15, 'post_type_limits' => array( 'page' => array( 3 ) ) ) );
ko_revision_limit_test_assert( $old === get_option( 'ko_revision_limit_settings' ), 'A malformed content type value rejects the entire submission.' );

update_option( 'ko_revision_limit_settings', array( 'default_limit' => 12, 'post_type_limits' => array( 'page' => '', 'ko_revision_qa' => 0 ) ) );
ko_revision_limit_test_assert( ! isset( ko_revision_limit_settings()['post_type_limits']['page'] ), 'Blank override fields inherit the default.' );
ko_revision_limit_test_assert( 4 === wp_revisions_to_keep( get_post( $id ) ), 'A stricter external policy still applies after settings change.' );
$before = count( wp_get_post_revisions( $custom ) );
ko_revision_limit_test_save( $custom, 66 );
ko_revision_limit_test_assert( 0 === wp_revisions_to_keep( get_post( $custom ) ) && $before === count( wp_get_post_revisions( $custom ) ), 'Setting zero stops new revisions without deleting existing history.' );
delete_option( 'ko_revision_limit_settings' );

ob_start();
ko_revision_limit_settings_page();
$html = ob_get_clean();
ko_revision_limit_test_assert( false !== strpos( $html, 'KO: Divi Revisions Limiter' ) && false !== strpos( $html, '_wpnonce' ) && false !== strpos( $html, 'action="options.php"' ), 'Administrator screen includes the requested title and a nonce-protected WordPress settings form.' );
$deny_handler = function () {
	return function () { throw new RuntimeException( 'Access denied by settings screen.' ); };
};
add_filter( 'wp_die_handler', $deny_handler );
wp_set_current_user( 0 );
$denied = false;
try {
	ko_revision_limit_settings_page();
} catch ( RuntimeException $error ) {
	$denied = 'Access denied by settings screen.' === $error->getMessage();
}
remove_filter( 'wp_die_handler', $deny_handler );
wp_set_current_user( 1 );
ko_revision_limit_test_assert( $denied, 'Users without manage_options cannot open the settings screen.' );
WP_CLI::success( 'All revision retention and settings integration checks passed.' );
// END KO Revision Limit: WordPress integration checks.
