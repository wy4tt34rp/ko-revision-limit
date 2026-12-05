<?php
/** Preview and confirmed cleanup of existing revisions. */
defined( 'ABSPATH' ) || exit;

// KO Divi Revisions Limiter: Preview and confirmed revision cleanup.
/** Fetch regular revision IDs only; never load revision content during a scan. */
function ko_revision_limit_cleanup_revision_ids( $parent_id, $maximum_id = 0, $limit = null ) {
	global $wpdb;
	$sql = $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision' AND post_status = 'inherit' AND post_name NOT LIKE %s",
		$parent_id, '%' . $wpdb->esc_like( 'autosave' ) . '%'
	);
	if ( $maximum_id > 0 ) {
		$sql .= $wpdb->prepare( ' AND ID <= %d', $maximum_id );
	}
	$sql .= ' ORDER BY post_date DESC, ID DESC';
	if ( null !== $limit ) {
		if ( $limit <= 0 ) {
			return array();
		}
		$sql .= $wpdb->prepare( ' LIMIT %d', $limit );
	}
	$ids = $wpdb->get_col( $sql );
	if ( $wpdb->last_error ) {
		throw new RuntimeException( 'The revision query failed. No further cleanup was performed. Please try a new preview.' );
	}
	return array_map( 'intval', $ids );
}

function ko_revision_limit_cleanup_key( $token ) {
	return 'ko_rl_cleanup_' . get_current_user_id() . '_' . $token;
}

function ko_revision_limit_cleanup_hash() {
	return hash( 'sha256', wp_json_encode( ko_revision_limit_settings() ) );
}

function ko_revision_limit_cleanup_store( $key, $state ) {
	return set_transient( $key, $state, max( 1, $state['expires'] - time() ) );
}

/** Persist reviewed IDs in small chunks rather than one large option value. */
function ko_revision_limit_cleanup_store_chunk( $key, &$state, $entries ) {
	if ( ! $entries ) {
		return;
	}
	if ( ! set_transient( $key . '_c' . $state['chunks'], $entries, max( 1, $state['expires'] - time() ) ) ) {
		throw new RuntimeException( 'The cleanup preview could not be stored. Please try a new preview.' );
	}
	++$state['chunks'];
}

function ko_revision_limit_cleanup_scan( $key, &$state ) {
	global $wpdb;
	$types = array_keys( ko_revision_limit_content_types() );
	$parents = array();
	if ( $types ) {
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$params = array_merge( array( $state['cursor'], $state['maximum_id'] ), $types );
		$parents = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT r.post_parent FROM {$wpdb->posts} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND r.post_status = 'inherit' AND r.post_parent > %d AND r.ID <= %d AND p.post_type IN ($placeholders) ORDER BY r.post_parent ASC LIMIT 10",
			$params
		) );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'The revision scan failed. Please try a new preview.' );
		}
	}
	$chunk = array();
	foreach ( $parents as $parent_id ) {
		$state['cursor'] = (int) $parent_id;
		++$state['scanned'];
		$post = get_post( $parent_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( 'delete_post', $post->ID ) ) {
			continue;
		}
		$keep = wp_revisions_to_keep( $post );
		if ( $keep < 0 ) {
			continue;
		}
		$ids = ko_revision_limit_cleanup_revision_ids( $post->ID, $state['maximum_id'] );
		$delete = array_slice( $ids, $keep );
		if ( $delete ) {
			++$state['items'];
			$state['total'] += count( $delete );
			if ( 0 === $keep ) {
				++$state['zero_items'];
			}
		}
		foreach ( $delete as $id ) {
			$chunk[ $id ] = $post->ID;
			if ( count( $chunk ) === 100 ) {
				ko_revision_limit_cleanup_store_chunk( $key, $state, $chunk );
				$chunk = array();
			}
		}
	}
	ko_revision_limit_cleanup_store_chunk( $key, $state, $chunk );
	if ( count( $parents ) < 10 ) {
		$state['phase'] = $state['total'] ? 'ready' : 'empty';
	}
}

/** Recheck current retention and delete only IDs included in the preview. */
function ko_revision_limit_cleanup_delete( $key, &$state ) {
	$chunk_key = $key . '_c' . $state['next_chunk'];
	$entries = get_transient( $chunk_key );
	if ( ! is_array( $entries ) ) {
		throw new RuntimeException( 'This cleanup preview has expired or is incomplete. Please create a new preview.' );
	}
	$protected = array();
	foreach ( $entries as $id => $parent_id ) {
		if ( ! array_key_exists( $parent_id, $protected ) ) {
			$post = get_post( $parent_id );
			$keep = $post ? wp_revisions_to_keep( $post ) : -1;
			if ( ! $post || ! current_user_can( 'edit_post', $parent_id ) || ! current_user_can( 'delete_post', $parent_id ) || ! post_type_supports( $post->post_type, 'revisions' ) || $keep < 0 ) {
				$protected[ $parent_id ] = null;
			} else {
				$protected[ $parent_id ] = array_fill_keys( ko_revision_limit_cleanup_revision_ids( $parent_id, 0, $keep ), true );
			}
		}
		$revision = get_post( $id );
		if ( null === $protected[ $parent_id ] || isset( $protected[ $parent_id ][ $id ] ) || ! $revision || 'revision' !== $revision->post_type || (int) $revision->post_parent !== (int) $parent_id || wp_is_post_autosave( $revision ) ) {
			++$state['skipped'];
			continue;
		}
		if ( wp_delete_post_revision( $id ) ) {
			++$state['deleted'];
		} else {
			++$state['failed'];
		}
	}
	++$state['next_chunk'];
	$state['phase'] = $state['next_chunk'] >= $state['chunks'] ? 'done' : 'deleting';
	// Save progress before discarding the consumed chunk, so retries cannot advance twice.
	if ( ! ko_revision_limit_cleanup_store( $key, $state ) ) {
		throw new RuntimeException( 'Cleanup stopped because its progress could not be saved. Create a new preview to check what remains.' );
	}
	delete_transient( $chunk_key );
}

/** Service entry point, shared by the AJAX handler and disposable-site tests. */
function ko_revision_limit_cleanup_request( $operation, $token = '', $confirmed = false ) {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'forbidden', 'You do not have permission to clean up revisions.' );
	}
	if ( 'start' === $operation ) {
		$token = str_replace( '-', '', wp_generate_uuid4() );
		$state = array(
			'phase' => 'scanning', 'hash' => ko_revision_limit_cleanup_hash(),
			'cursor' => 0, 'maximum_id' => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type = 'revision'" ),
			'expires' => time() + 30 * MINUTE_IN_SECONDS, 'scanned' => 0,
			'total' => 0, 'items' => 0, 'zero_items' => 0, 'chunks' => 0,
			'next_chunk' => 0, 'deleted' => 0, 'skipped' => 0, 'failed' => 0,
		);
		if ( $wpdb->last_error ) {
			return new WP_Error( 'query', 'The revision scan could not be started. Please try again.' );
		}
		if ( ! ko_revision_limit_cleanup_store( ko_revision_limit_cleanup_key( $token ), $state ) ) {
			return new WP_Error( 'storage', 'The cleanup preview could not be started. Please try again.' );
		}
	} elseif ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
		return new WP_Error( 'invalid_preview', 'Please create a new cleanup preview first.' );
	}
	$key = ko_revision_limit_cleanup_key( $token );
	// Atomic per-preview lock prevents overlapping requests and double submissions.
	if ( ! add_option( $key . '_lock', time(), '', false ) ) {
		return new WP_Error( 'busy', 'This cleanup request is already running. Wait for it to finish before trying again.' );
	}
	try {
		$state = get_transient( $key );
		if ( ! is_array( $state ) || time() >= $state['expires'] ) {
			return new WP_Error( 'expired', 'This preview expired. Please create a new preview.' );
		}
		if ( ! hash_equals( $state['hash'], ko_revision_limit_cleanup_hash() ) ) {
			return new WP_Error( 'changed_settings', 'The saved limits changed. Create a new preview before deleting revisions.' );
		}
		if ( 'scan' === $operation && 'scanning' === $state['phase'] ) {
			ko_revision_limit_cleanup_scan( $key, $state );
		} elseif ( 'delete' === $operation ) {
			if ( true !== $confirmed ) {
				return new WP_Error( 'confirmation_required', 'Confirm the previewed deletion count before starting cleanup.' );
			}
			if ( ! in_array( $state['phase'], array( 'ready', 'deleting', 'done' ), true ) ) {
				return new WP_Error( 'not_ready', 'Complete a cleanup preview before confirming deletion.' );
			}
			if ( 'done' !== $state['phase'] ) {
				ko_revision_limit_cleanup_delete( $key, $state );
			}
		} elseif ( 'cancel' === $operation ) {
			for ( $i = $state['next_chunk']; $i < $state['chunks']; $i++ ) {
				delete_transient( $key . '_c' . $i );
			}
			delete_transient( $key );
			return array( 'phase' => 'cancelled' );
		} elseif ( ! in_array( $operation, array( 'start', 'scan' ), true ) ) {
			return new WP_Error( 'invalid_operation', 'Invalid cleanup request.' );
		}
		ko_revision_limit_cleanup_store( $key, $state );
		return array_merge( array_intersect_key( $state, array_flip( array( 'phase', 'scanned', 'total', 'items', 'zero_items', 'deleted', 'skipped', 'failed' ) ) ), array( 'token' => $token ) );
	} catch ( Exception $error ) {
		return new WP_Error( 'cleanup_error', $error->getMessage() );
	} finally {
		delete_option( $key . '_lock' );
	}
}

function ko_revision_limit_cleanup_ajax() {
	if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'ko_revision_limit_cleanup', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Your session expired or you do not have permission. Reload this screen and try again.' ), 403 );
	}
	$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
	$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
	$confirmed = isset( $_POST['confirmed'] ) && 'yes' === $_POST['confirmed'];
	$result = ko_revision_limit_cleanup_request( $operation, $token, $confirmed );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}
	wp_send_json_success( $result );
}
add_action( 'wp_ajax_ko_revision_limit_cleanup', 'ko_revision_limit_cleanup_ajax' );
// END KO Divi Revisions Limiter: Preview and confirmed revision cleanup.
