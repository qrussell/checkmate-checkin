<?php
/**
 * Health or screening questions at check-in: yes or no questions an activity
 * asks at every check-in ("Has anyone had a fever in the last 24 hours?").
 *
 * - An answer that stops the check-in (Yes, or No for a question marked
 *   "| no") turns a family or a self check-in kiosk away to a staff member.
 *   Staff (people and stations that run check-in) can let them in, which is
 *   recorded as "override" with the questions that were flagged.
 * - Only that result is kept with each check-in, never the answers, and it is
 *   wiped after the days set under CheckMate → Settings (14 by default). Staff
 *   who may see medical notes see it on Who's here.
 *
 * The functions down to chkm_screening_result() hold no WordPress state.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read an activity's screening questions from typed text: one per line; a
 * line ending in "| no" is flagged by a No answer, any other by a Yes.
 *
 * @param string $text Typed questions.
 * @return array<int, array{key: string, label: string, stop: string}> At most 10.
 */
function chkm_parse_screening_questions( $text ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line ) );
		$label = mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $parts[0] ) ) ), 0, 200 );
		if ( '' === $label || '#' === $label[0] ) {
			continue;
		}
		$out[] = array(
			'key'   => 'q' . ( count( $out ) + 1 ),
			'label' => $label,
			'stop'  => isset( $parts[1] ) && 'no' === strtolower( $parts[1] ) ? 'no' : 'yes',
		);
		if ( count( $out ) >= 10 ) {
			break;
		}
	}
	return $out;
}

/**
 * Questions as the text chkm_parse_screening_questions() reads, for editing.
 *
 * @param array $questions Parsed questions.
 * @return string
 */
function chkm_screening_questions_to_text( array $questions ) {
	$lines = array();
	foreach ( $questions as $q ) {
		$lines[] = $q['label'] . ( 'no' === $q['stop'] ? ' | no' : '' );
	}
	return implode( "\n", $lines );
}

/**
 * The result of answers to screening questions.
 *
 * @param array $questions Parsed questions.
 * @param array $answers   Answers by question key: 'yes' or 'no'.
 * @return array{status: string, flagged: string[]} status: none (no questions), missing (some unanswered),
 *               flagged (an answer stops the check-in) or passed.
 */
function chkm_screening_result( array $questions, array $answers ) {
	if ( ! $questions ) {
		return array(
			'status'  => 'none',
			'flagged' => array(),
		);
	}
	$flagged = array();
	foreach ( $questions as $q ) {
		$answer = isset( $answers[ $q['key'] ] ) && is_scalar( $answers[ $q['key'] ] ) ? strtolower( (string) $answers[ $q['key'] ] ) : '';
		if ( ! in_array( $answer, array( 'yes', 'no' ), true ) ) {
			return array(
				'status'  => 'missing',
				'flagged' => array(),
			);
		}
		if ( $answer === $q['stop'] ) {
			$flagged[] = $q['label'];
		}
	}
	return array(
		'status'  => $flagged ? 'flagged' : 'passed',
		'flagged' => $flagged,
	);
}

/**
 * Sample screening questions an organizer can start from, in the text
 * chkm_parse_screening_questions() reads.
 *
 * @return string
 */
function chkm_sample_screening_questions() {
	return implode(
		"\n",
		array(
			__( 'Has anyone had a fever in the last 24 hours?', 'checkmate-checkin' ),
			/* translators: Keep "| no" in English at the end: it marks a question where a No answer stops the check-in. */
			__( 'Has everyone been free of vomiting since yesterday? | no', 'checkmate-checkin' ),
		)
	);
}

/**
 * An activity's screening questions.
 *
 * @param object $event Event row.
 * @return array
 */
function chkm_event_screening_questions( $event ) {
	$questions = json_decode( (string) ( $event->screening_questions ?? '' ), true );
	return is_array( $questions ) ? $questions : array();
}

/**
 * Check the screening answers posted with a check-in. Stops the request with
 * a message when an answer is missing, or flagged and the person may not let
 * them in.
 *
 * @param object $event Event row.
 * @param array  $post  Posted values (unslashed).
 * @param array  $args  Query args for the page shown on failure.
 * @return array{screening: string, screening_note: string} For chkm_check_in()'s ctx.
 */
function chkm_checkin_screening( $event, array $post, array $args = array() ) {
	$questions = chkm_event_screening_questions( $event );
	$result    = chkm_screening_result( $questions, isset( $post['screening'] ) && is_array( $post['screening'] ) ? $post['screening'] : array() );
	if ( 'none' === $result['status'] ) {
		return array(
			'screening'      => '',
			'screening_note' => '',
		);
	}
	if ( 'missing' === $result['status'] ) {
		chkm_checkin_fail( $event, __( 'Please answer every question before checking in.', 'checkmate-checkin' ), $post, $args );
	}
	if ( 'flagged' === $result['status'] ) {
		if ( ! chkm_screening_staff( $event ) ) {
			chkm_checkin_fail( $event, __( 'Please see a staff member before checking in. Thank you for letting us know.', 'checkmate-checkin' ), array(), $args );
		}
		if ( empty( $post['screening_override'] ) ) {
			chkm_checkin_fail( $event, __( 'A screening answer needs a staff decision. Tick that you have spoken with them and they may come in, or do not check them in.', 'checkmate-checkin' ), $post, $args );
		}
		return array(
			'screening'      => 'override',
			'screening_note' => implode( '; ', $result['flagged'] ),
		);
	}
	return array(
		'screening'      => 'passed',
		'screening_note' => '',
	);
}

/**
 * Whether the person (or station) checking in may let someone in after a
 * flagged answer: they run check-in, and are not a self check-in kiosk.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_screening_staff( $event ) {
	return ! chkm_checkin_only_kiosk() && chkm_can_in_event( 'run_station', $event );
}

/**
 * The questions on a check-in form.
 *
 * @param object $event Event row.
 * @param array  $old   Values typed before an error.
 */
function chkm_render_screening_questions( $event, array $old = array() ) {
	$questions = chkm_event_screening_questions( $event );
	if ( ! $questions ) {
		return;
	}
	$given = isset( $old['screening'] ) && is_array( $old['screening'] ) ? $old['screening'] : array();
	?>
	<fieldset class="chkm-fieldset chkm-screening">
		<legend><?php esc_html_e( 'Before checking in', 'checkmate-checkin' ); ?></legend>
		<p class="chkm-note"><?php esc_html_e( 'For everyone checking in now. Your answers are not stored.', 'checkmate-checkin' ); ?></p>
		<?php foreach ( $questions as $q ) : ?>
			<div class="chkm-screening-q" role="radiogroup" aria-label="<?php echo esc_attr( $q['label'] ); ?>">
				<p><?php echo esc_html( $q['label'] ); ?></p>
				<?php
				foreach ( array(
					'yes' => __( 'Yes', 'checkmate-checkin' ),
					'no'  => __( 'No', 'checkmate-checkin' ),
				) as $value => $label ) :
					?>
					<label class="chkm-check"><input type="radio" name="screening[<?php echo esc_attr( $q['key'] ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php checked( (string) ( $given[ $q['key'] ] ?? '' ), $value ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
		<?php if ( chkm_screening_staff( $event ) ) : ?>
			<label class="chkm-check chkm-screening-override"><input type="checkbox" name="screening_override" value="1"> <?php esc_html_e( 'Staff: I have spoken with them and they may come in despite an answer', 'checkmate-checkin' ); ?></label>
		<?php endif; ?>
	</fieldset>
	<?php
}

/**
 * The screening result of a check-in, for Who's here.
 *
 * @param object $row Attendance row.
 * @return string Plain text; '' when there is none.
 */
function chkm_screening_label( $row ) {
	if ( 'override' === ( $row->screening ?? '' ) ) {
		/* translators: %s: the questions that were flagged */
		return sprintf( __( 'Let in by staff after: %s', 'checkmate-checkin' ), (string) $row->screening_note );
	}
	return 'passed' === ( $row->screening ?? '' ) ? __( 'Screening passed', 'checkmate-checkin' ) : '';
}

add_action( 'init', 'chkm_schedule_screening_cleanup' );
/** Make sure the daily clean-up of screening results is scheduled. */
function chkm_schedule_screening_cleanup() {
	if ( ! wp_next_scheduled( 'chkm_screening_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'chkm_screening_cleanup' );
	}
}

add_action( 'chkm_screening_cleanup', 'chkm_clear_old_screening' );
/**
 * Wipe screening results older than the days kept.
 *
 * @param int|null $now Unix time; now when null.
 * @return int Rows cleared.
 */
function chkm_clear_old_screening( $now = null ) {
	global $wpdb;
	$days   = (int) chkm_get_settings()['screening_days'];
	$before = gmdate( 'Y-m-d H:i:s', ( null === $now ? time() : (int) $now ) - $days * DAY_IN_SECONDS );
	$table  = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET screening = '', screening_note = '' WHERE screening <> '' AND created_at < %s", $before ) );
}
