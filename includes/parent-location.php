<?php
/**
 * Where the parent will be: an optional note at check-in.
 *
 * An activity can ask the adult checking children in where they will be
 * during it ("Sanctuary, left side", "Bible study, room 3"), in a short
 * optional box (events.ask_location). The answer is kept on each child's
 * check-in (attendance.parent_location) and shown to staff on Who's here,
 * so they can find a parent whose phone is off or whose notifications are
 * not on. Staff checking a family in can type it too.
 *
 * It is kept with the attendance record and goes with it under Keep old
 * records and a family's erasure.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/** Longest note about where the parent will be. */
define( 'CHKM_PARENT_LOCATION_MAX', 100 );

/**
 * A typed note about where the parent will be, cleaned: one line, short.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function chkm_clean_parent_location( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
	return mb_substr( $text, 0, CHKM_PARENT_LOCATION_MAX );
}

/**
 * Whether an activity asks where the parent will be.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_event_asks_location( $event ) {
	return ! empty( $event->ask_location );
}

/**
 * The note posted with a check-in, for chkm_check_in()'s ctx.
 *
 * @param object $event Event row.
 * @param array  $post  Posted values (unslashed).
 * @return array{parent_location?: string}
 */
function chkm_checkin_parent_location( $event, array $post ) {
	if ( ! chkm_event_asks_location( $event ) ) {
		return array();
	}
	return array( 'parent_location' => chkm_clean_parent_location( $post['parent_location'] ?? '' ) );
}

/**
 * The optional box on a check-in form.
 *
 * @param object $event Event row.
 * @param array  $old   Values typed before an error.
 * @param bool   $staff Staff are checking the family in.
 */
function chkm_render_parent_location_field( $event, array $old = array(), $staff = false ) {
	if ( ! chkm_event_asks_location( $event ) ) {
		return;
	}
	$id = 'chkm-parent-location-' . (int) $event->id;
	?>
	<p class="chkm-parent-location">
		<label for="<?php echo esc_attr( $id ); ?>"><span><?php echo $staff ? esc_html__( 'Where will the parent be? (optional)', 'checkmate-checkin' ) : esc_html__( 'Where will you be? (optional)', 'checkmate-checkin' ); ?></span></label>
		<input type="text" id="<?php echo esc_attr( $id ); ?>" name="parent_location" maxlength="<?php echo (int) CHKM_PARENT_LOCATION_MAX; ?>" autocomplete="off" placeholder="<?php esc_attr_e( 'For example: Sanctuary, left side', 'checkmate-checkin' ); ?>" value="<?php echo esc_attr( chkm_clean_parent_location( $old['parent_location'] ?? '' ) ); ?>">
		<?php if ( ! $staff ) : ?>
			<span class="chkm-note"><?php esc_html_e( 'Helps staff find you if they need you while the children are here.', 'checkmate-checkin' ); ?></span>
		<?php endif; ?>
	</p>
	<?php
}
