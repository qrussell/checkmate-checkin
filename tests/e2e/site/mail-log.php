<?php
/**
 * Must-use plugin for the e2e site: mail and texts are written to files in
 * E2E_DIR instead of being sent, so tests can read them.
 */
add_filter(
	'pre_wp_mail',
	function ( $result, $atts ) {
		$to = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : $atts['to'];
		file_put_contents( ( getenv( 'E2E_DIR' ) ?: '/tmp/chkm-e2e' ) . '/mail.log', "TO: {$to}\nSUBJECT: {$atts['subject']}\n{$atts['message']}\n-----\n", FILE_APPEND );
		return true;
	},
	10,
	2
);
add_filter(
	'chkm_send_text',
	function ( $sent, $to, $body ) {
		file_put_contents( ( getenv( 'E2E_DIR' ) ?: '/tmp/chkm-e2e' ) . '/text.log', "TO: {$to}\n{$body}\n-----\n", FILE_APPEND );
		return true;
	},
	10,
	3
);
