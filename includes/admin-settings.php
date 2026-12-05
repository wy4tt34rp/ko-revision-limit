<?php
/** Settings screen for KO: Divi Revisions Limiter. */
defined( 'ABSPATH' ) || exit;

// KO Divi Revisions Limiter: Register and render administrator settings.
function ko_revision_limit_content_types() {
	return array_filter( get_post_types( array(), 'objects' ), function ( $type ) {
		return post_type_supports( $type->name, 'revisions' );
	} );
}

function ko_revision_limit_sanitize_settings( $input ) {
	$old = ko_revision_limit_settings();
	$default = is_array( $input ) ? ko_revision_limit_valid_number( $input['default_limit'] ?? null ) : null;
	$overrides = is_array( $input ) ? ( $input['post_type_limits'] ?? array() ) : null;
	if ( null === $default || ! is_array( $overrides ) ) {
		add_settings_error( 'ko_revision_limit_settings', 'invalid_limit', 'Settings were not saved. Enter whole numbers from 0 to 1000.' );
		return $old;
	}

	// Retain overrides for temporarily unregistered content types.
	$clean = array( 'default_limit' => $default, 'post_type_limits' => $old['post_type_limits'] );
	foreach ( ko_revision_limit_content_types() as $type => $object ) {
		$value = $overrides[ $type ] ?? '';
		if ( '' === $value ) {
			unset( $clean['post_type_limits'][ $type ] );
			continue;
		}
		$limit = ko_revision_limit_valid_number( $value );
		if ( null === $limit ) {
			add_settings_error( 'ko_revision_limit_settings', 'invalid_override', 'Settings were not saved. Each content type limit must be blank or a whole number from 0 to 1000.' );
			return $old;
		}
		$clean['post_type_limits'][ $type ] = $limit;
	}
	return $clean;
}

function ko_revision_limit_register_settings() {
	register_setting( 'ko_revision_limit', 'ko_revision_limit_settings', array(
		'type' => 'array',
		'sanitize_callback' => 'ko_revision_limit_sanitize_settings',
		'default' => array( 'default_limit' => 25, 'post_type_limits' => array() ),
	) );
}
add_action( 'admin_init', 'ko_revision_limit_register_settings' );

function ko_revision_limit_admin_menu() {
	add_options_page( 'KO: Divi Revisions Limiter', 'KO: Divi Revisions Limiter', 'manage_options', 'ko-revision-limit', 'ko_revision_limit_settings_page' );
}
add_action( 'admin_menu', 'ko_revision_limit_admin_menu' );

function ko_revision_limit_admin_assets( $hook ) {
	if ( 'settings_page_ko-revision-limit' === $hook ) {
		$main_file = dirname( __DIR__ ) . '/ko-revision-limit.php';
		wp_enqueue_style( 'ko-revision-limit-admin', plugins_url( 'assets/admin.css', $main_file ), array(), '1.2.1' );
		wp_enqueue_script( 'ko-revision-limit-admin', plugins_url( 'assets/admin.js', $main_file ), array(), '1.2.1', true );
		wp_localize_script( 'ko-revision-limit-admin', 'koRevisionCleanup', array(
			'url' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'ko_revision_limit_cleanup' ),
		) );
	}
}
add_action( 'admin_enqueue_scripts', 'ko_revision_limit_admin_assets' );

function ko_revision_limit_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=ko-revision-limit' ) ) . '">Settings</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/ko-revision-limit.php' ), 'ko_revision_limit_action_links' );

function ko_revision_limit_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage these settings.', 'ko-revision-limit' ) );
	}
	$settings = ko_revision_limit_settings();
	?>
	<div class="wrap ko-revisions">
		<h1>KO: Divi Revisions Limiter</h1>
		<?php settings_errors( 'ko_revision_limit_settings' ); ?>
		<div class="ko-revisions-shell">
			<header class="ko-revisions-header">
				<div><p class="ko-revisions-brand">Ocular Acumen</p><h2>Keep the history you need.</h2><p>Choose how many saved revisions WordPress retains for each item.</p></div>
				<span class="ko-revisions-badge">Divi 4 &amp; 5</span>
			</header>
			<form method="post" action="options.php" id="ko-revision-limit-settings-form">
				<?php settings_fields( 'ko_revision_limit' ); ?>
				<section class="ko-revisions-card" aria-labelledby="ko-revisions-default-heading">
					<h3 id="ko-revisions-default-heading">Default revision limit</h3>
					<p>Applies to every content type below unless you enter a separate limit.</p>
					<label for="ko-revisions-default">Saved revisions per item</label>
					<input type="number" id="ko-revisions-default" name="ko_revision_limit_settings[default_limit]" min="0" max="1000" step="1" required value="<?php echo esc_attr( $settings['default_limit'] ); ?>" aria-describedby="ko-revisions-default-help">
					<p id="ko-revisions-default-help" class="description">Default: 25. Enter a whole number from 0 to 1000. Set 0 to stop saving new revisions.</p>
				</section>
				<section class="ko-revisions-card" aria-labelledby="ko-revisions-types-heading">
					<h3 id="ko-revisions-types-heading">Limits by content type</h3>
					<p>Leave a field blank to use the default limit. Limits apply to each individual item.</p>
					<div class="ko-revisions-types">
					<?php foreach ( ko_revision_limit_content_types() as $type => $object ) : ?>
						<div class="ko-revisions-type">
							<label for="ko-revisions-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $object->labels->name ); ?><span><?php echo esc_html( $type ); ?></span></label>
							<input type="number" id="ko-revisions-<?php echo esc_attr( $type ); ?>" name="ko_revision_limit_settings[post_type_limits][<?php echo esc_attr( $type ); ?>]" min="0" max="1000" step="1" placeholder="<?php echo esc_attr( $settings['default_limit'] ); ?>" value="<?php echo esc_attr( $settings['post_type_limits'][ $type ] ?? '' ); ?>">
						</div>
					<?php endforeach; ?>
					</div>
				</section>
				<aside class="ko-revisions-note" aria-label="How revision limits work">
					<strong>When the limit takes effect</strong>
					<p>WordPress removes older excess revisions when it creates a new revision for that item. Saving these settings does not run a bulk cleanup. Setting 0 stops new revisions; use the cleanup preview below to remove existing history.</p>
					<p>Autosaves and Divi’s editing-session History remain separate. Stricter limits already set by your host or another plugin still apply.</p>
				</aside>
				<?php submit_button( 'Save revision limits' ); ?>
			</form>
			<section class="ko-revisions-card ko-revisions-cleanup" aria-labelledby="ko-revisions-cleanup-heading">
				<h3 id="ko-revisions-cleanup-heading">Clean up existing revisions</h3>
				<p>Preview how many older revisions exceed your saved limits. The newest revisions within each limit and all autosaves are preserved.</p>
				<p class="description">Save limit changes first. A limit of 0 removes all saved revisions during cleanup, including when a stricter site policy sets that limit. Cleanup permanently deletes revisions and cannot be undone.</p>
				<p class="ko-revisions-cleanup-start"><button type="button" class="button" id="ko-revisions-preview">Preview revision cleanup</button></p>
				<p id="ko-revisions-cleanup-status" role="status" aria-live="polite" aria-atomic="true">No revisions will be deleted until you preview and confirm.</p>
				<div id="ko-revisions-cleanup-preview" hidden>
					<p id="ko-revisions-cleanup-summary"></p>
					<p id="ko-revisions-cleanup-zero" hidden></p>
					<p class="ko-revisions-cleanup-actions"><button type="button" class="button ko-revisions-delete" id="ko-revisions-confirm">Confirm cleanup</button><button type="button" class="button" id="ko-revisions-cancel">Cancel</button></p>
				</div>
				<noscript><p>Enable JavaScript to preview and confirm revision cleanup.</p></noscript>
			</section>
			<footer class="ko-revisions-footer"><span>KO: Divi Revisions Limiter</span><span>Version 1.2.1 · Ocular Acumen</span></footer>
		</div>
	</div>
	<?php
}
// END KO Divi Revisions Limiter: Register and render administrator settings.
