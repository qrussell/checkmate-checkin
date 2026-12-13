<?php
/**
 * Staff messages to families go out after the page answers.
 *
 * "Send" on Message parent and in a conversation saves the message, answers
 * the staff member's phone at once and only then sends the app notification,
 * text and email, so a slow mail server or text provider never holds the
 * classroom screen. The message's delivery column says "pending" until then;
 * assets/delivery.js asks admin-ajax.php?action=chkm_delivery for the result
 * and fills in the badges.
 *
 * How it gets out of the request, fastest first:
 * 1. PHP-FPM (fastcgi_finish_request) or LiteSpeed (litespeed_finish_request):
 *    the response is finished on shutdown and the sending carries on in the
 *    same worker.
 * 2. Otherwise a non-blocking loopback request to admin-post.php
 *    (action chkm_send_jobs, signed with the site's salt) sends them in a
 *    request of its own.
 * 3. A WP-Cron event 20 seconds later is the safety net for a host that
 *    blocks loopbacks or a worker that stopped.
 * A job is claimed by deleting its option (one DELETE, so only one of them
 * gets it): a message is never sent twice. A claim is never taken back: one
 * that was claimed but never finished (the worker died) shows "Not
 * confirmed" after three minutes, so staff walk over or call, rather than
 * risking a second text. App notifications have an 8-second budget per
 * message (CHKM_PUSH_BUDGET) and texts an 8-second timeout, so a worker
 * stays well inside PHP's usual 30 seconds.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option name prefix for a waiting message (non-autoloaded). */
define( 'CHKM_SEND_JOB_PREFIX', 'chkm_send_job_' );

/**
 * The delivery of a message that is still going out.
 *
 * @param bool $urgent Sent as urgent.
 * @return array
 */
function chkm_message_pending_delivery( $urgent ) {
	return array(
		'pending' => true,
		'urgent'  => (bool) $urgent,
	);
}

/**
 * Keep a message's delivery on its conversation message.
 *
 * @param int   $message_id Conversation message id.
 * @param array $delivery   From chkm_message_delivery() or chkm_message_pending_delivery().
 */
function chkm_save_message_delivery( $message_id, array $delivery ) {
	global $wpdb;
	$wpdb->update( chkm_table( 'conversation_messages' ), array( 'delivery' => (string) wp_json_encode( $delivery ) ), array( 'id' => (int) $message_id ) );
}

/**
 * A conversation message's delivery.
 *
 * @param int $message_id Conversation message id.
 * @return array Empty when not known.
 */
function chkm_get_message_delivery( $message_id ) {
	global $wpdb;
	$table = chkm_table( 'conversation_messages' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$json = (string) $wpdb->get_var( $wpdb->prepare( "SELECT delivery FROM {$table} WHERE id = %d", (int) $message_id ) );
	$data = '' !== $json ? json_decode( $json, true ) : null;
	return is_array( $data ) ? $data : array();
}

/**
 * Send a saved message after the response.
 *
 * @param int   $message_id Conversation message id.
 * @param array $to         chkm_send_message() recipient.
 * @param array $msg        chkm_send_message() message.
 */
function chkm_queue_message( $message_id, array $to, array $msg ) {
	$message_id = (int) $message_id;
	chkm_save_message_delivery( $message_id, chkm_message_pending_delivery( ! empty( $msg['urgent'] ) ) );
	update_option(
		CHKM_SEND_JOB_PREFIX . $message_id,
		array(
			'to'  => $to,
			'msg' => $msg,
		),
		false
	);
	wp_schedule_single_event( time() + 20, 'chkm_send_job', array( $message_id ) );
	wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, 'chkm_send_job_check', array( $message_id ) );
	$GLOBALS['chkm_send_jobs'][] = $message_id;
	if ( ! has_action( 'shutdown', 'chkm_send_jobs_at_shutdown' ) ) {
		add_action( 'shutdown', 'chkm_send_jobs_at_shutdown', 1 );
	}
}

/**
 * How this request gets the sending out of the way: finish (answer the
 * browser, then send in this worker), loopback (a request of its own) or
 * inline (send before answering, as before).
 *
 * @return string
 */
function chkm_send_dispatch_mode() {
	$mode = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' ) ? 'finish' : 'loopback';
	/**
	 * Filters how CheckMate sends staff messages after answering the browser.
	 *
	 * @param string $mode finish, loopback or inline.
	 */
	$mode = (string) apply_filters( 'chkm_send_dispatch_mode', $mode );
	return in_array( $mode, array( 'finish', 'loopback', 'inline' ), true ) ? $mode : 'inline';
}

/** On shutdown: answer the browser if we can, then send what this request saved. */
function chkm_send_jobs_at_shutdown() {
	$jobs = isset( $GLOBALS['chkm_send_jobs'] ) ? array_unique( array_map( 'intval', (array) $GLOBALS['chkm_send_jobs'] ) ) : array();
	if ( ! $jobs ) {
		return;
	}
	$GLOBALS['chkm_send_jobs'] = array();
	$mode                      = chkm_send_dispatch_mode();
	if ( 'loopback' === $mode ) {
		chkm_send_jobs_by_loopback( $jobs );
		return;
	}
	if ( 'finish' === $mode ) {
		// Keep running after the browser has its answer, and free the session lock first.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- some hosts disable it.
		}
		if ( function_exists( 'session_write_close' ) ) {
			session_write_close();
		}
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
	}
	foreach ( $jobs as $message_id ) {
		chkm_run_send_job( $message_id );
	}
}

/**
 * The signature on a loopback request.
 *
 * @param string $ids Comma-separated message ids.
 * @return string
 */
function chkm_send_jobs_signature( $ids ) {
	return wp_hash( 'chkm_send_jobs|' . $ids, 'nonce' );
}

/**
 * Ask this site, without waiting for the answer, to send some messages.
 *
 * @param int[] $jobs Message ids.
 */
function chkm_send_jobs_by_loopback( array $jobs ) {
	$ids = implode( ',', array_map( 'intval', $jobs ) );
	wp_remote_post(
		admin_url( 'admin-post.php' ),
		array(
			'timeout'   => 0.01,
			'blocking'  => false,
			/** This filter is documented in wp-includes/class-wp-http-streams.php */
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			'body'      => array(
				'action' => 'chkm_send_jobs',
				'ids'    => $ids,
				'sig'    => chkm_send_jobs_signature( $ids ),
			),
		)
	);
}

add_action( 'admin_post_chkm_send_jobs', 'chkm_handle_send_jobs_loopback' );
add_action( 'admin_post_nopriv_chkm_send_jobs', 'chkm_handle_send_jobs_loopback' );
/** The loopback request: send the messages it names, if it is ours. */
function chkm_handle_send_jobs_loopback() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- signed with the site's salt instead (no user session in a loopback).
	$ids = preg_replace( '/[^0-9,]/', '', (string) wp_unslash( $_POST['ids'] ?? '' ) );
	$sig = (string) wp_unslash( $_POST['sig'] ?? '' );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( '' === $ids || ! hash_equals( chkm_send_jobs_signature( $ids ), $sig ) ) {
		status_header( 403 );
		exit;
	}
	ignore_user_abort( true );
	foreach ( array_slice( array_filter( array_map( 'absint', explode( ',', $ids ) ) ), 0, 50 ) as $message_id ) {
		chkm_run_send_job( $message_id );
	}
	exit;
}

add_action( 'chkm_send_job_check', 'chkm_check_send_job' );
/**
 * A few minutes on: a message whose sending was claimed but never finished
 * (the worker stopped) is marked "not confirmed", so staff are not left
 * looking at "Sending…".
 *
 * @param int $message_id Conversation message id.
 */
function chkm_check_send_job( $message_id ) {
	chkm_run_send_job( $message_id );
	$delivery = chkm_get_message_delivery( $message_id );
	if ( ! empty( $delivery['pending'] ) ) {
		chkm_save_message_delivery(
			$message_id,
			array(
				'stalled' => true,
				'urgent'  => ! empty( $delivery['urgent'] ),
			)
		);
	}
}

add_action( 'chkm_send_job', 'chkm_run_send_job' );
/**
 * Send one waiting message, once.
 *
 * @param int $message_id Conversation message id.
 * @return bool Whether this call sent it.
 */
function chkm_run_send_job( $message_id ) {
	$key = CHKM_SEND_JOB_PREFIX . (int) $message_id;
	$job = get_option( $key );
	// Deleting claims it: only one of shutdown and cron gets true.
	if ( ! is_array( $job ) || ! delete_option( $key ) ) {
		return false;
	}
	$result = chkm_send_message( (array) ( $job['to'] ?? array() ), (array) ( $job['msg'] ?? array() ) );
	chkm_save_message_delivery( (int) $message_id, chkm_message_delivery( $result ) );
	return true;
}

add_action( 'wp_ajax_chkm_delivery', 'chkm_handle_delivery_ajax' );
/** The badges of messages still showing "Sending…" (assets/delivery.js). */
function chkm_handle_delivery_ajax() {
	check_ajax_referer( 'chkm_delivery', 'nonce' );
	$ids = array_slice( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ?? '' ) ) ) ) ), 0, 50 );
	if ( ! $ids ) {
		wp_send_json_success( array() );
	}
	global $wpdb;
	$table = chkm_table( 'conversation_messages' );
	$in    = implode( ',', $ids );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table(); $in holds integers only.
	$rows = (array) $wpdb->get_results( "SELECT id, conversation_id, user_id, delivery FROM {$table} WHERE id IN ({$in}) AND sender = 'staff'" );
	$uid  = get_current_user_id();
	$out  = array();
	foreach ( $rows as $row ) {
		$conversation = chkm_get_conversation( (int) $row->conversation_id );
		if ( ! $conversation || ( (int) $row->user_id !== $uid && ! chkm_conversation_staff_may_see( $conversation ) ) ) {
			continue;
		}
		$delivery = json_decode( (string) $row->delivery, true );
		if ( ! is_array( $delivery ) || ! empty( $delivery['pending'] ) ) {
			continue;
		}
		ob_start();
		chkm_render_delivery_badges( $delivery, (int) $row->id );
		$out[ (int) $row->id ] = ob_get_clean();
	}
	wp_send_json_success( $out );
}

/** Print assets/delivery.js once, where pending badges are shown. */
function chkm_enqueue_delivery_script() {
	static $done = false;
	if ( $done || wp_doing_ajax() ) {
		return;
	}
	$done = true;
	$conf = array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'chkm_delivery' ),
	);
	echo '<script>window.chkmDelivery = ' . wp_json_encode( $conf, JSON_UNESCAPED_SLASHES ) . ';</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON.
	chkm_page_script( CHKM_URL . 'assets/delivery.js?ver=' . CHKM_VERSION );
}
