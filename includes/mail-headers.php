<?php
/**
 * What a message's headers say that the envelope does not: who it was
 * blind-copied to, which messages it answers, and whether a machine sent
 * it. Kept with the message when it is added; for a message added before
 * they were kept, read again from the copy the site holds.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Values of Precedence that mark mail a list or a system sent. */
const LEXBUNKER_MAIL_BULK = array( 'bulk', 'junk', 'list', 'auto_reply' );

/** The subjects a mail system gives a message it could not deliver. */
const LEXBUNKER_MAIL_BOUNCE_SUBJECT = '/^(?:undeliverable|undelivered mail|delivery status notification|mail delivery (?:failed|failure)|returned mail|failure notice|delivery failure)\b/i';

/** The subjects of a reply to a calendar invitation. */
const LEXBUNKER_MAIL_CALENDAR_SUBJECT = '/^(?:accepted|declined|tentative|tentatively accepted)\s*:/i';

/** A subject that says it answers an earlier message. */
const LEXBUNKER_MAIL_REPLY_SUBJECT = '/^\s*(?:re|aw|sv)\s*(?:\[\d+\])?\s*:/i';

/**
 * Message-IDs in a header, without their angle brackets, in the order the
 * header gives them.
 *
 * @param string $header The In-Reply-To or References header.
 * @return list<string>
 */
function lexbunker_mail_ids_in( string $header ): array {
	preg_match_all( '/<([^<>\s]+)>/', $header, $found );
	return array_values( array_unique( $found[1] ) );
}

/**
 * Whether a machine sent a message: an Auto-Submitted other than "no", an
 * auto-reply flag, a Precedence of bulk, junk, list or auto_reply, a
 * delivery failure, or a reply to a calendar invitation.
 *
 * @param array<string, string> $headers The message's headers, as lexbunker_mime_read() gives them.
 * @param string                $from    The sender's address.
 * @param string                $subject The subject.
 *
 * @return bool
 */
function lexbunker_mail_is_automated( array $headers, string $from, string $subject ): bool {
	$auto = strtolower( trim( explode( ';', $headers['auto-submitted'] ?? '' )[0] ) );
	if ( '' !== $auto && 'no' !== $auto ) {
		return true;
	}
	foreach ( array( 'x-autoreply', 'x-autorespond' ) as $flag ) {
		if ( isset( $headers[ $flag ] ) && 'no' !== strtolower( $headers[ $flag ] ) ) {
			return true;
		}
	}
	$type = strtolower( $headers['content-type'] ?? '' );
	return in_array( strtolower( $headers['precedence'] ?? '' ), LEXBUNKER_MAIL_BULK, true )
		|| 1 === preg_match( '/^(?:mailer-daemon|postmaster)@/i', $from )
		|| str_contains( $type, 'report-type=delivery-status' )
		|| isset( $headers['x-failed-recipients'] )
		|| 1 === preg_match( LEXBUNKER_MAIL_BOUNCE_SUBJECT, trim( $subject ) )
		|| ( str_contains( $type, 'text/calendar' ) && str_contains( $type, 'method=reply' ) )
		|| 1 === preg_match( LEXBUNKER_MAIL_CALENDAR_SUBJECT, trim( $subject ) );
}

/**
 * Whether a machine sent a message, from the message as it was sent.
 *
 * @param string $raw The message.
 *
 * @return bool
 */
function lexbunker_mail_raw_is_automated( string $raw ): bool {
	$headers = lexbunker_mime_read( $raw )['headers'];
	$from    = lexbunker_mime_people( $headers['from'] ?? '' )[0]['address'] ?? '';
	return lexbunker_mail_is_automated( $headers, $from, (string) ( $headers['subject'] ?? '' ) );
}

/**
 * What lexbunker_mail_stored_headers() keeps of a message, from its parsed headers.
 *
 * @param array<string, string> $headers The message's headers, as lexbunker_mime_read() gives them.
 * @param string                $subject The subject.
 * @return array{bcc: list<array{name: string, address: string}>, in_reply_to: string, references: list<string>, automated: bool}
 */
function lexbunker_mail_header_facts( array $headers, string $subject ): array {
	$from = lexbunker_mime_people( $headers['from'] ?? '' )[0]['address'] ?? '';
	return array(
		'bcc'         => lexbunker_mime_people( $headers['bcc'] ?? '' ),
		'in_reply_to' => lexbunker_mail_ids_in( $headers['in-reply-to'] ?? '' )[0] ?? '',
		'references'  => lexbunker_mail_ids_in( $headers['references'] ?? '' ),
		'automated'   => lexbunker_mail_is_automated( $headers, $from, $subject ),
	);
}

/** The most bytes of headers read from one message file; a header block is never near this. */
const LEXBUNKER_MAIL_HEAD_LIMIT = 262144;

/**
 * The header lines of a message file, read up to its first blank line and no
 * further, so a message carrying large attachments is never held whole.
 *
 * @param string $path The site's copy of the message.
 * @return string The header lines, or an empty string when the file cannot be read.
 */
function lexbunker_mail_head_of_file( string $path ): string {
	$handle = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the site's own copy of the message.
	if ( false === $handle ) {
		return '';
	}
	$head   = '';
	$length = 0;
	$line   = fgets( $handle );
	while ( false !== $line && '' !== trim( $line ) && $length < LEXBUNKER_MAIL_HEAD_LIMIT ) {
		$head   .= $line;
		$length += strlen( $line );
		$line    = fgets( $handle );
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the site's own copy of the message.
	return $head;
}

/**
 * What a message kept in a case says of who it was blind-copied to and
 * which messages it answers: as kept with it, or, for a message added
 * before these were kept, read from the copy the site holds. Nothing is
 * written.
 *
 * @param int $paper_id The message's paper.
 * @return array{bcc: list<array{name: string, address: string}>, in_reply_to: string, references: list<string>, automated: bool}
 */
function lexbunker_mail_stored_headers( int $paper_id ): array {
	$kept = get_post_meta( $paper_id, '_lexbunker_headers', true );
	if ( is_array( $kept ) ) {
		return $kept;
	}
	$path = (string) get_post_meta( $paper_id, '_lexbunker_path', true );
	$head = lexbunker_mail_head_of_file( $path );
	if ( '' === $head ) {
		return lexbunker_mail_header_facts( array(), '' );
	}
	return lexbunker_mail_header_facts( lexbunker_mime_headers( $head ), (string) get_post( $paper_id )->post_title );
}
