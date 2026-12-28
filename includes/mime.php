<?php
/**
 * Reading a mail message as it was sent: its headers, the people it names,
 * its words and what was attached.
 *
 * A message is headers, a blank line and a body; the body is text, or parts
 * in parts (MIME), each with headers of its own that say how its bytes were
 * packed and in what alphabet. Everything here takes the message's bytes and
 * gives plain UTF-8 back. Nothing is summarised: the words are the sender's,
 * the plain-text part when there is one and the HTML part with its tags
 * taken off when that is all there is.
 *
 * It is small on purpose and asks nothing of WordPress, so each rule can be
 * tried on its own (bin/scorecard.php).
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** How deep parts may sit inside parts before the rest is left unread: a message nested deeper than this is not one a person wrote. */
const LEXBUNKER_MIME_DEPTH = 12;

/**
 * The message inside one of Apple Mail's `.emlx` files: the file begins with
 * a line that counts the message's bytes, and ends with a property list of
 * Mail's own flags, which is left behind.
 *
 * @param string $contents The file's bytes.
 * @return string The message, or '' when the file does not begin with a count.
 */
function lexbunker_emlx_message( string $contents ): string {
	$end = strpos( $contents, "\n" );
	if ( false === $end || ! preg_match( '/^\s*\d+\s*$/', substr( $contents, 0, $end ) ) ) {
		return '';
	}
	return substr( $contents, $end + 1, (int) trim( substr( $contents, 0, $end ) ) );
}

/**
 * A message read: its headers by name, in small letters, each unfolded, the
 * subject with its encoded words made plain; its words as text; whether those words
 * came from an HTML part; what was attached, each with its name, its
 * type and its bytes; and, apart from those, the pictures set among its
 * words (`inline`), which are how the message looked and not files sent
 * with it.
 *
 * @param string $raw The message as it was sent.
 * @return array{headers: array<string, string>, text: string, from_html: bool, attachments: list<array{name: string, type: string, bytes: string}>, inline: list<array{name: string, type: string, bytes: string}>}
 */
function lexbunker_mime_read( string $raw ): array {
	list( $head, $body ) = lexbunker_mime_split( $raw );
	$headers             = lexbunker_mime_headers( $head );
	$found               = array(
		'plain'       => array(),
		'html'        => array(),
		'attachments' => array(),
		'inline'      => array(),
	);
	lexbunker_mime_part( $headers, $body, $found, 0 );
	$text = lexbunker_mime_tidy( implode( "\n\n", $found['plain'] ) );
	$html = '' === $text ? lexbunker_html_text( implode( "\n", $found['html'] ) ) : '';
	// The people are named by headers read as written (lexbunker_mime_people()): an encoded name can hold a comma, which made plain too soon would part one person into two.
	if ( isset( $headers['subject'] ) ) {
		$headers['subject'] = lexbunker_mime_words( $headers['subject'] );
	}
	return array(
		'headers'     => $headers,
		'text'        => '' === $text ? $html : $text,
		'from_html'   => '' === $text && '' !== $html,
		'attachments' => $found['attachments'],
		'inline'      => $found['inline'],
	);
}

/**
 * The one name a message goes by in a case, wherever it came from: the
 * Message-ID a mail program already read from it, else the one in its own
 * headers, else, for a message that carries none, a name made from its bytes.
 * Finding mail, adding it and telling whether a case holds it all ask this,
 * so a message without a Message-ID is known to be held as surely as one with.
 *
 * @param string $raw   The message as it was sent.
 * @param string $known The Message-ID a mail program's index gave it, when it gave one.
 *
 * @return string
 */
function lexbunker_mime_key( string $raw, string $known = '' ): string {
	$key = trim( $known, " \t<>" );
	$key = '' !== $key ? $key : trim( (string) ( lexbunker_mime_headers( lexbunker_mime_split( $raw )[0] )['message-id'] ?? '' ), " \t<>" );
	return '' !== $key ? $key : 'lexbunker-' . sha1( $raw );
}

/**
 * A message, or a part of one, as its headers and its body: they are parted
 * by the first empty line.
 *
 * @param string $raw The message or part.
 * @return array{0: string, 1: string}
 */
function lexbunker_mime_split( string $raw ): array {
	if ( preg_match( '/\r?\n\r?\n/', $raw, $found, PREG_OFFSET_CAPTURE ) ) {
		return array( substr( $raw, 0, $found[0][1] ), substr( $raw, $found[0][1] + strlen( $found[0][0] ) ) );
	}
	// Headers and nothing after them, or a body with no headers at all.
	return preg_match( '/^[A-Za-z][A-Za-z0-9-]*:/', $raw ) ? array( $raw, '' ) : array( '', $raw );
}

/**
 * The headers of a message or part, by name in small letters. A header
 * folded over several lines is one line again. Of a header given twice the
 * first is kept, which is the one a reader's mail program shows.
 *
 * @param string $head The header lines.
 * @return array<string, string>
 */
function lexbunker_mime_headers( string $head ): array {
	$headers = array();
	$head    = (string) preg_replace( '/\r?\n[ \t]+/', ' ', $head );
	foreach ( preg_split( '/\r?\n/', $head ) as $line ) {
		if ( preg_match( '/^([A-Za-z][A-Za-z0-9-]*):\s*(.*)$/', $line, $found ) ) {
			$headers += array( strtolower( $found[1] ) => trim( $found[2] ) );
		}
	}
	return $headers;
}

/**
 * Reads one part into what has been found so far: its words to the plain or
 * the HTML pile, anything else to the attachments, and the parts of a part
 * each in turn. Of the alternatives a sender gives for the same words
 * (`multipart/alternative`), each is read; the plain pile is used when it
 * holds anything, so the HTML twin is never counted twice.
 *
 * A picture set inside the words of an HTML message is not an attachment: it
 * is part of how the message looked.
 *
 * @param array<string, string> $headers The part's headers.
 * @param string                $body    The part's body, still packed.
 * @param array                 $found   The piles: `plain`, `html`, `attachments` and `inline`.
 * @param int                   $depth   How many parts this one sits inside.
 */
function lexbunker_mime_part( array $headers, string $body, array &$found, int $depth ): void {
	list( $type, $params ) = lexbunker_mime_value( $headers['content-type'] ?? 'text/plain' );
	list( $place, $named ) = lexbunker_mime_value( $headers['content-disposition'] ?? '' );
	$name                  = lexbunker_mime_words( (string) ( $named['filename'] ?? $params['name'] ?? '' ) );
	if ( str_starts_with( $type, 'multipart/' ) ) {
		$boundary = (string) ( $params['boundary'] ?? '' );
		if ( '' === $boundary || $depth >= LEXBUNKER_MIME_DEPTH ) {
			return;
		}
		foreach ( lexbunker_mime_parts( $body, $boundary ) as $part ) {
			list( $head, $inside ) = lexbunker_mime_split( $part );
			lexbunker_mime_part( lexbunker_mime_headers( $head ), $inside, $found, $depth + 1 );
		}
		return;
	}
	$bytes = lexbunker_mime_unpack( $body, strtolower( trim( $headers['content-transfer-encoding'] ?? '' ) ) );
	$words = 'attachment' !== $place && '' === $name && in_array( $type, array( 'text/plain', 'text/html' ), true );
	if ( $words ) {
		$found[ 'text/plain' === $type ? 'plain' : 'html' ][] = lexbunker_mime_utf8( $bytes, (string) ( $params['charset'] ?? '' ) );
		return;
	}
	// A picture the message shows among its words, not a file sent with it.
	if ( str_starts_with( $type, 'image/' ) && 'attachment' !== $place && isset( $headers['content-id'] ) ) {
		$found['inline'][] = array(
			'name'  => '' !== $name ? $name : 'picture ' . ( count( $found['inline'] ) + 1 ) . '.' . ( preg_match( '#^image/([a-z0-9]+)#', $type, $kind ) ? $kind[1] : 'img' ),
			'type'  => $type,
			'bytes' => $bytes,
		);
		return;
	}
	if ( '' === $name ) {
		$name = 'message/rfc822' === $type ? 'forwarded message.eml' : 'attachment ' . ( count( $found['attachments'] ) + 1 );
	}
	$found['attachments'][] = array(
		'name'  => $name,
		'type'  => $type,
		'bytes' => $bytes,
	);
}

/**
 * The parts of a multipart body: what lies between the lines that are its
 * boundary, up to the line that closes it.
 *
 * @param string $body     The body.
 * @param string $boundary The boundary its Content-Type names.
 * @return list<string>
 */
function lexbunker_mime_parts( string $body, string $boundary ): array {
	$pieces = preg_split( '/(?:^|\r?\n)--' . preg_quote( $boundary, '/' ) . '(--|)[ \t]*(?:\r?\n|$)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE );
	$parts  = array();
	$count  = count( $pieces );
	// What comes before the first boundary is a note to mail programs that know no MIME; after each boundary comes a part, until the one marked as the last.
	for ( $i = 2; $i < $count; $i += 2 ) {
		if ( '--' === $pieces[ $i - 1 ] ) {
			break;
		}
		$parts[] = $pieces[ $i ];
	}
	return $parts;
}

/**
 * A header's value and what it adds after semicolons: "text/plain;
 * charset=utf-8" is `text/plain` and a `charset`. A name spread over numbered
 * pieces, or given with its alphabet (RFC 2231), is put back together.
 *
 * @param string $header The header as written.
 * @return array{0: string, 1: array<string, string>} The value in small letters, and its parameters by name in small letters.
 */
function lexbunker_mime_value( string $header ): array {
	preg_match_all( '/;\s*([A-Za-z0-9*_-]+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;\s]*))/', $header, $found, PREG_SET_ORDER );
	$params = array();
	$pieces = array();
	foreach ( $found as $one ) {
		$key   = strtolower( $one[1] );
		$value = isset( $one[3] ) && '' !== $one[3] ? $one[3] : stripcslashes( $one[2] );
		if ( preg_match( '/^([^*]+)\*(\d+)?(\*)?$/', $key, $said ) ) {
			// "name*0*", "name*1": pieces in order; a trailing star says the piece is written in percent signs.
			$pieces[ $said[1] ][ (int) ( $said[2] ?? 0 ) ] = array( $value, isset( $said[3] ) || ! isset( $said[2] ) || '' === $said[2] );
			continue;
		}
		$params += array( $key => $value );
	}
	foreach ( $pieces as $key => $numbered ) {
		ksort( $numbered );
		$charset = '';
		$whole   = '';
		foreach ( $numbered as $at => $piece ) {
			list( $value, $packed ) = $piece;
			if ( $packed && 0 === $at && preg_match( "/^([^']*)'[^']*'(.*)$/s", $value, $said ) ) {
				$charset = $said[1];
				$value   = $said[2];
			}
			$whole .= $packed ? rawurldecode( $value ) : $value;
		}
		$params[ $key ] = lexbunker_mime_utf8( $whole, $charset );
	}
	return array( strtolower( trim( (string) strtok( $header, ';' ) ) ), $params );
}

/**
 * A body's bytes as they were before they were packed for the post: base64
 * or quoted-printable undone, anything else as it is.
 *
 * @param string $body     The body as sent.
 * @param string $encoding What its Content-Transfer-Encoding says, in small letters.
 *
 * @return string
 */
function lexbunker_mime_unpack( string $body, string $encoding ): string {
	if ( 'base64' === $encoding ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- how mail packs a file; nothing is hidden by it.
		return (string) base64_decode( (string) preg_replace( '/[^A-Za-z0-9+\/=]/', '', $body ) );
	}
	return 'quoted-printable' === $encoding ? quoted_printable_decode( $body ) : $body;
}

/**
 * Bytes written in some alphabet, as UTF-8. An alphabet this computer does
 * not know, or none named, is taken for UTF-8 when the bytes are that and
 * for Latin-1 otherwise, which is what such mail nearly always is; no byte
 * is left that is not UTF-8.
 *
 * @param string $bytes   The bytes.
 * @param string $charset The alphabet they are said to be in.
 *
 * @return string
 */
function lexbunker_mime_utf8( string $bytes, string $charset ): string {
	$charset = strtolower( trim( $charset, " \t\"'" ) );
	if ( in_array( $charset, array( '', 'utf-8', 'utf8', 'us-ascii', 'ascii' ), true ) ) {
		return mb_check_encoding( $bytes, 'UTF-8' ) ? $bytes : mb_convert_encoding( $bytes, 'UTF-8', 'ISO-8859-1' );
	}
	// mbstring also answers to names that are packings, not alphabets; mail may name anything, and those are not tried.
	if ( ! in_array( $charset, array( 'base64', 'uuencode', 'html-entities', 'html', 'qprint', 'quoted-printable', '7bit', '8bit', 'auto', 'pass' ), true ) ) {
		try {
			return (string) mb_convert_encoding( $bytes, 'UTF-8', $charset );
		} catch ( ValueError $e ) {
			// An alphabet mbstring does not know: iconv is asked next.
			unset( $e );
		}
	}
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an alphabet iconv does not know either falls through to the reading below.
	$turned = function_exists( 'iconv' ) ? @iconv( $charset, 'UTF-8//IGNORE', $bytes ) : false;
	if ( is_string( $turned ) && '' !== $turned ) {
		return $turned;
	}
	return mb_check_encoding( $bytes, 'UTF-8' ) ? $bytes : mb_convert_encoding( $bytes, 'UTF-8', 'ISO-8859-1' );
}

/**
 * A header with its encoded words made plain: "=?UTF-8?B?...?=" and
 * "=?ISO-8859-1?Q?...?=" (RFC 2047) become the words they stand for. The
 * space between two encoded words that follow each other is only how a long
 * word was cut, and goes.
 *
 * @param string $value The header's value as written.
 *
 * @return string
 */
function lexbunker_mime_words( string $value ): string {
	$word  = '=\?([^?\s]+)\?([BbQq])\?([^?\s]*)\?=';
	$value = (string) preg_replace( "/({$word})\s+(?={$word})/", '$1', $value );
	$value = (string) preg_replace_callback(
		"/{$word}/",
		static function ( array $found ): string {
			$bytes = 'b' === strtolower( $found[2] )
				? lexbunker_mime_unpack( $found[3], 'base64' )
				: quoted_printable_decode( str_replace( '_', ' ', $found[3] ) );
			return lexbunker_mime_utf8( $bytes, $found[1] );
		},
		$value
	);
	return trim( (string) preg_replace( '/\s+/', ' ', lexbunker_mime_utf8( $value, '' ) ) );
}

/**
 * The people a header names, in the order it names them: each with the
 * address, in small letters, and the name written beside it, when one is.
 * "Jane Roe <jane@example.com>, john@example.com" is two people. A comma
 * inside a quoted name does not part two people.
 *
 * @param string $header A From, To or Cc header as written; an encoded name is made plain here.
 * @return list<array{name: string, address: string}>
 */
function lexbunker_mime_people( string $header ): array {
	$people = array();
	// Cut at the commas that are outside quotes and angle brackets.
	preg_match_all( '/(?:"(?:[^"\\\\]|\\\\.)*"|<[^>]*>|[^,"<])+/', $header, $found );
	foreach ( $found[0] as $one ) {
		// A group, "Team: a@example.com, b@example.com;", is its members.
		$one = trim( (string) preg_replace( '/^[^:<"@]*:|;\s*$/', '', $one ) );
		if ( preg_match( '/^(.*)<\s*([^<>\s]+@[^<>\s]+)\s*>/s', $one, $said ) ) {
			$name    = lexbunker_mime_words( trim( stripcslashes( trim( trim( $said[1] ), '"' ) ) ) );
			$address = $said[2];
		} elseif ( preg_match( '/([^\s<>()"]+@[^\s<>()"]+)/', $one, $said ) ) {
			// "jane@example.com (Jane Roe)": the name is the note in brackets.
			$name    = preg_match( '/\(([^)]*)\)/', $one, $note ) ? lexbunker_mime_words( trim( $note[1] ) ) : '';
			$address = $said[1];
		} else {
			continue;
		}
		$people[] = array(
			'name'    => $name === $address ? '' : $name,
			'address' => strtolower( $address ),
		);
	}
	return $people;
}

/**
 * The moment a Date header gives, or null when it gives none that can be read.
 *
 * @param string $header The header as written: "Mon, 10 Mar 2031 14:32:05 -0400 (EDT)".
 *
 * @return ?DateTimeImmutable
 */
function lexbunker_mime_moment( string $header ): ?DateTimeImmutable {
	$header = trim( (string) preg_replace( '/\([^)]*\)/', '', $header ) );
	if ( '' === $header ) {
		return null;
	}
	try {
		return new DateTimeImmutable( $header );
	} catch ( Exception $e ) {
		return null;
	}
}

/**
 * The words of an HTML message: its blocks become lines, its tags go, and
 * what it writes as entities becomes the characters. Nothing is summarised
 * or put in another order.
 *
 * @param string $html The HTML.
 *
 * @return string
 */
function lexbunker_html_text( string $html ): string {
	if ( '' === trim( $html ) ) {
		return '';
	}
	$html = (string) preg_replace( '#<(script|style|head|title)\b[^>]*>.*?</\1>#is', ' ', $html );
	$html = (string) preg_replace( '#<!--.*?-->#s', ' ', $html );
	$html = (string) preg_replace( '#<br\s*/?>#i', "\n", $html );
	$html = (string) preg_replace( '#</?(p|div|tr|h[1-6]|blockquote|pre|table|ul|ol|section|article|header|footer)\b[^>]*>#i', "\n", $html );
	$html = (string) preg_replace( '#<li\b[^>]*>#i', "\n- ", $html );
	$html = (string) preg_replace( '#<t[dh]\b[^>]*>#i', ' ', $html );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the blocks were made lines above, which wp_strip_all_tags() would join; this file asks nothing of WordPress.
	$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return lexbunker_mime_tidy( str_replace( "\u{00A0}", ' ', $text ) );
}

/**
 * A message's words kept tidy: one kind of line ending, no spaces left at
 * the ends of lines, and never more than one empty line together. The words
 * and their order stay the sender's.
 *
 * @param string $text The words.
 *
 * @return string
 */
function lexbunker_mime_tidy( string $text ): string {
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$text = (string) preg_replace( '/[ \t]+\n/', "\n", $text );
	return trim( (string) preg_replace( '/\n{3,}/', "\n\n", $text ) );
}
