<?php
/**
 * Contact Form 7 — extra spam rules on top of the honeypot.
 *
 * A submission is marked as spam (not emailed, kept in CF7's spam log) when:
 * - the message holds 2+ links or classic bulk-mail phrases (opt out,
 *   unsubscribe, "replies aren't monitored"), or
 * - the requested ceremony date is today or in the past.
 * Real couples rarely paste links and never ask for a date that has passed.
 *
 * @package WebOk\BrannenLakeEstates
 */

namespace WebOk\BrannenLakeEstates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

\add_filter( 'wpcf7_spam', function ( $spam, $submission = null ) {
	if ( $spam || ! $submission instanceof \WPCF7_Submission ) {
		return $spam;
	}
	$data    = (array) $submission->get_posted_data();
	$details = \is_string( $data['details'] ?? null ) ? $data['details'] : '';

	$links = \preg_match_all( '~https?://|www\.~i', $details );
	if ( $links >= 2 || \preg_match( '~\b(opt[ -]?out|unsubscribe|replies (are not|aren.t) monitored)\b~i', $details ) ) {
		$submission->add_spam_log( [ 'agent' => 'ble', 'reason' => 'Message looks like bulk marketing (links or opt-out wording).' ] );
		return true;
	}

	$date = \is_string( $data['ceremony-date'] ?? null ) ? $data['ceremony-date'] : '';
	if ( $date && ( $ts = \strtotime( $date ) ) && $ts <= \strtotime( \wp_date( 'Y-m-d' ) ) ) {
		$submission->add_spam_log( [ 'agent' => 'ble', 'reason' => 'Requested ceremony date is today or in the past.' ] );
		return true;
	}

	return false;
}, 20, 2 );
