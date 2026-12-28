<?php
/**
 * A court reporter's transcript: the record of a hearing or a trial, set in
 * numbered lines so that any passage of it is cited by page and line.
 *
 * A transcript is told from the other papers in a folder by what a reporter
 * puts on one: the numbers 1 to 25 down the margin of its pages, a cover
 * that says what it is, who it was held before and who took it down, and
 * the reporter's certificate at its end. The day of the hearing is the one
 * day its cover names. A page of one is read by line where its text keeps
 * each line with its number, and not at all where it does not.
 *
 * Nothing here calls WordPress. Each function is given a page's words and
 * says what they hold, so the import (includes/import.php), the tools
 * (includes/tools.php) and the checks in bin/ ask one question of one text.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The lines a reporter numbers down a page: 1 to this many. */
const LEXBUNKER_TRANSCRIPT_LINES = 25;

/** How many of those numbers must begin a line of a page's text for the page to count as set in numbered lines: a text layer loses or doubles a few. */
const LEXBUNKER_TRANSCRIPT_MARGIN = 20;

/** How many lines of words may follow a page's last numbered line and the page still be read by line: a reporter's footer, never the page's own words. */
const LEXBUNKER_TRANSCRIPT_FOOT = 4;

/** How many spaces at least set a page's own number apart from the running head it ends: fewer are the spaces between a head's own words. */
const LEXBUNKER_TRANSCRIPT_HEAD_GAP = 3;

/** How many of the three things a reporter's cover says (lexbunker_transcript_cover()) a first page must say to be taken for one. */
const LEXBUNKER_TRANSCRIPT_COVER_SAYS = 2;

/** The months as a cover writes a day, by their first three letters. */
const LEXBUNKER_MONTHS = array(
	'jan' => 1,
	'feb' => 2,
	'mar' => 3,
	'apr' => 4,
	'may' => 5,
	'jun' => 6,
	'jul' => 7,
	'aug' => 8,
	'sep' => 9,
	'oct' => 10,
	'nov' => 11,
	'dec' => 12,
);

/**
 * Whether a PDF is a court reporter's transcript, from the words on its
 * pages.
 *
 * Two things must both hold. At least half of its pages after the first
 * are set in numbered lines (lexbunker_transcript_margin()). The first is
 * left out because a cover is often not numbered, and because a court's
 * list or a form can number the rows of its first page and of no other;
 * half is enough because an order or a letter is often filed behind a
 * short transcript. And a reporter says so: the first page says at least
 * LEXBUNKER_TRANSCRIPT_COVER_SAYS of the three things a cover says
 * (lexbunker_transcript_cover()), or the reporter's certificate closes the
 * numbered pages, on the last of them or on a page after it, where a word
 * index may follow.
 *
 * Neither is enough alone. An affirmation typed on numbered paper has the
 * margin, and a reporter's order form or a clerk's minutes have the cover's
 * words; a paper that speaks of "the court reporter's transcript" in its
 * own sentences has neither. A deposition is a transcript too, and is known
 * by its certificate. A transcript filed behind a slip sheet, whose cover
 * is then its second page, is known by its certificate or not at all.
 *
 * @param string[] $pages The words on each page, first page first; '' for a page nothing has read.
 *
 * @return bool
 */
function lexbunker_is_transcript( array $pages ): bool {
	$pages    = array_values( $pages );
	$numbered = array();
	foreach ( $pages as $at => $page ) {
		if ( $at > 0 && lexbunker_transcript_margin( $page ) >= LEXBUNKER_TRANSCRIPT_MARGIN ) {
			$numbered[] = $at;
		}
	}
	if ( ! $numbered || 2 * count( $numbered ) < count( $pages ) - 1 ) {
		return false;
	}
	if ( count( array_filter( lexbunker_transcript_cover( $pages[0] ) ) ) >= LEXBUNKER_TRANSCRIPT_COVER_SAYS ) {
		return true;
	}
	// The certificate closes the transcript: it is on the last page set in numbered lines, or on a page of its own after that one.
	foreach ( array_slice( $pages, (int) end( $numbered ) ) as $page ) {
		if ( lexbunker_is_reporters_certificate( $page ) ) {
			return true;
		}
	}
	return false;
}

/**
 * How many of the numbers 1 to LEXBUNKER_TRANSCRIPT_LINES begin a line of a
 * page's text, alone or before the line's words. They are counted wherever
 * they fall, since text read without its layout gives the numbers apart
 * from their lines and out of their order.
 *
 * @param string $text The words on the page.
 *
 * @return int
 */
function lexbunker_transcript_margin( string $text ): int {
	$found = array();
	foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
		if ( preg_match( '/^\s*(\d{1,2})(?=\s|$)/', $line, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= LEXBUNKER_TRANSCRIPT_LINES ) {
			$found[ (int) $m[1] ] = true;
		}
	}
	return count( $found );
}

/**
 * A page's text with its letter-spaced headings closed up: a reporter sets
 * "B E F O R E :" and "C E R T I F I C A T E", which are read as the words
 * they spell.
 *
 * @param string $text The words on the page.
 *
 * @return string
 */
function lexbunker_unspaced( string $text ): string {
	return (string) preg_replace_callback( '/(?<![A-Za-z])(?:[A-Za-z] )+[A-Za-z](?![A-Za-z])/', static fn ( array $m ): string => str_replace( ' ', '', $m[0] ), $text );
}

/**
 * The three things a reporter's cover says, and which of them a first page
 * says, each as a reporter sets it and not as a sentence might mention it:
 *
 * - `transcript`: a heading in capitals that calls it one, "TRANSCRIPT OF
 *   PROCEEDINGS".
 * - `bench`: who it was held before. "BEFORE:" or "PRESIDING:" as a label,
 *   or "Hon. … Presiding", with a judge's title somewhere on the page (the
 *   name can be read lines away from its label), or the heading "BEFORE THE
 *   HONORABLE …".
 * - `reporter`: who took it down. "REPORTED BY:" or "TRANSCRIBED BY:" as a
 *   label, a reporter's title ("Official Court Reporter"), or the
 *   certification after a name ("…, CSR").
 *
 * @param string $text The words on the first page.
 * @return array{transcript: bool, bench: bool, reporter: bool}
 */
function lexbunker_transcript_cover( string $text ): array {
	$text  = lexbunker_unspaced( $text );
	$judge = (bool) preg_match( '/\bHON(?:ORABLE\b|\.)|\b(?:JUSTICE|JUDGE|MAGISTRATE|REFEREE)\b/i', $text );
	return array(
		'transcript' => (bool) preg_match( '/^[^A-Za-z\n]*(?:[A-Z\']+\s+){0,2}TRANSCRIPT\s+OF\s/m', $text ),
		'bench'      => (bool) preg_match( '/^[^A-Za-z\n]*(?:HELD\s+)?BEFORE\s+(?:THE\s+)?HON(?:ORABLE\b|\.)/m', $text )
			|| ( $judge && preg_match( '/\b(?:BEFORE|PRESIDING)\s*:|\bHON(?:ORABLE\b|\.)[^\n]{0,60}\bPRESIDING\b/i', $text ) ),
		'reporter'   => (bool) preg_match( '/\b(?:REPORTED|TRANSCRIBED)\s+BY\s*:|\bTRANSCRIBER\s*:|\b(?:OFFICIAL|SENIOR|CERTIFIED|SUPERVISING|PRINCIPAL)\s+COURT\s+REPORTER\b|,\s*(?:CSR|RPR|RMR|CRR)\b/i', $text ),
	);
}

/**
 * Whether a page carries a reporter's certificate: that what comes before
 * it is a true, accurate or correct transcript, or record of the
 * proceedings, of the reporter's notes. Certifying a "true and correct
 * copy", of a transcript or of anything else, is a lawyer's sentence or a
 * certificate of service, and is not one.
 *
 * @param string $text The words on the page.
 *
 * @return bool
 */
function lexbunker_is_reporters_certificate( string $text ): bool {
	return (bool) preg_match( '/\bcertif(?:y|ies|ied|icate|ication)\b.{0,300}?\b(?:true|accurate|correct)\b(?:(?!\bcopy\b).){0,120}?\b(?:transcript(?:ion)?|record\s+of\s+(?:the\s+)?proceedings|stenographic|minutes)\b/is', lexbunker_unspaced( $text ) );
}

/**
 * The day a transcript's proceeding was held, as its cover gives it
 * (yyyy-mm-dd), or '' when the cover does not say.
 *
 * The cover says when it names the judge it was held before and names one
 * day. A deposition's cover names no judge, and its day is not a hearing's.
 * A cover that names two days does not say which was heard, and none is
 * taken. The court's stamp is left out first: it gives the day the
 * transcript was filed. The certificate's day, on the last page, is the day
 * the reporter signed, and is never read.
 *
 * @param string $cover The words on the transcript's first page.
 *
 * @return string
 */
function lexbunker_transcript_hearing( string $cover ): string {
	if ( ! lexbunker_transcript_cover( $cover )['bench'] ) {
		return '';
	}
	$days = array_values( array_unique( lexbunker_written_days( lexbunker_without_stamps( $cover ) ) ) );
	return 1 === count( $days ) ? $days[0] : '';
}

/**
 * The day the proceeding in a transcript's PDF was held (yyyy-mm-dd), or ''
 * when its pages do not say one day.
 *
 * It is the day the first page gives (lexbunker_transcript_hearing()),
 * unless a later page is a cover of its own that gives another day: the PDF
 * is then several transcripts bound as one, and the first one's day is not
 * the day of what the rest of its pages record. No day is given rather than
 * one that is wrong for most of them.
 *
 * @param string[] $pages The words on each page, first page first.
 *
 * @return string
 */
function lexbunker_transcript_hearing_of( array $pages ): string {
	$pages = array_values( $pages );
	$day   = lexbunker_transcript_hearing( $pages[0] ?? '' );
	if ( '' === $day ) {
		return '';
	}
	foreach ( array_slice( $pages, 1 ) as $page ) {
		if ( count( array_filter( lexbunker_transcript_cover( $page ) ) ) < LEXBUNKER_TRANSCRIPT_COVER_SAYS ) {
			continue;
		}
		$other = lexbunker_transcript_hearing( $page );
		if ( '' !== $other && $other !== $day ) {
			return '';
		}
	}
	return $day;
}

/**
 * The day a file's name gives (yyyy-mm-dd), or '' when it gives none or more
 * than one: "2031-03-10.pdf", "2031_03_10 hearing.pdf", "3-10-2031.pdf",
 * "03.10.2031.pdf" or "March 10, 2031.pdf". The year is written in full and
 * stands apart from any other figure, so "Doc 20310310.pdf" and "3-10-31.pdf"
 * give none, and a date that is no real day is none. A name the court's
 * system gave a download (lexbunker_read_name()) is read for its number, and
 * gives no day.
 *
 * @param string $basename The file's name, without its folder.
 *
 * @return string
 */
function lexbunker_named_day( string $basename ): string {
	if ( null !== lexbunker_read_name( $basename ) ) {
		return '';
	}
	$name = (string) preg_replace( '/\.pdf$/i', '', $basename );
	$days = lexbunker_written_days( str_replace( '_', ' ', $name ) );
	preg_match_all( '/(?<![\d.\-_])(\d{4})([\-_.])(\d{2})\2(\d{2})(?![\d.\-_]*\d)|(?<![\d.\-_])(\d{1,2})([\-_.])(\d{1,2})\6(\d{4})(?![\d.\-_]*\d)/', $name, $found, PREG_SET_ORDER );
	foreach ( $found as $m ) {
		list( $year, $month, $day ) = '' !== $m[1] ? array( $m[1], $m[3], $m[4] ) : array( $m[8], $m[5], $m[7] );
		if ( checkdate( (int) $month, (int) $day, (int) $year ) ) {
			$days[] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
	}
	$days = array_values( array_unique( $days ) );
	return 1 === count( $days ) ? $days[0] : '';
}

/**
 * The day a transcript's file is named for (lexbunker_named_day()), taken
 * as the day of its hearing only where its pages cannot say: its first page
 * writes no day at all, no later page is a cover of its own (several
 * transcripts bound as one), and it is not a deposition, which is no
 * hearing. A cover that writes a day and names no judge, or writes two,
 * has said what it can, and the name is not asked over it. '' otherwise.
 *
 * @param string[] $pages    The words on each page, first page first.
 * @param string   $basename The file's name, without its folder.
 *
 * @return string
 */
function lexbunker_transcript_named_hearing( array $pages, string $basename ): string {
	$pages = array_values( $pages );
	$cover = lexbunker_without_stamps( $pages[0] ?? '' );
	if ( lexbunker_written_days( $cover ) || preg_match( '/\bDEPOSITION\b|\bEXAMINATION\s+BEFORE\s+TRIAL\b/i', lexbunker_unspaced( $cover ) ) ) {
		return '';
	}
	foreach ( array_slice( $pages, 1 ) as $page ) {
		if ( count( array_filter( lexbunker_transcript_cover( $page ) ) ) >= LEXBUNKER_TRANSCRIPT_COVER_SAYS ) {
			return '';
		}
	}
	return lexbunker_named_day( $basename );
}

/**
 * Every day written on a page, in the order written, each as yyyy-mm-dd:
 * "March 10, 2031", "Mar. 10th, 2031", "the 10th day of March, 2031" and
 * "3/10/2031". A date that is no real day is left out.
 *
 * @param string $text The words on the page.
 * @return list<string>
 */
function lexbunker_written_days( string $text ): array {
	$month = '(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|June?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\b\.?';
	$nth   = '(\d{1,2})(?:st|nd|rd|th)?';
	if ( ! preg_match_all( "/\\b{$month}\\s+{$nth},?\\s+(\\d{4})\\b|\\b{$nth}\\s+day\\s+of\\s+{$month},?\\s+(\\d{4})\\b|(?<![\\d\\/])(\\d{1,2}\\/\\d{1,2}\\/(?:\\d{4}|\\d{2}))(?![\\d\\/])/i", $text, $found, PREG_SET_ORDER ) ) {
		return array();
	}
	$days = array();
	foreach ( $found as $m ) {
		if ( '' !== ( $m[7] ?? '' ) ) {
			$day = lexbunker_iso_date( $m[7] );
		} else {
			// The month, the day and the year, whichever of the two orders the page wrote them in.
			list( $named, $nth_day, $year ) = '' !== $m[1] ? array( $m[1], $m[2], $m[3] ) : array( $m[5], $m[4], $m[6] );
			$at                             = LEXBUNKER_MONTHS[ strtolower( substr( $named, 0, 3 ) ) ];
			$day                            = checkdate( $at, (int) $nth_day, (int) $year ) ? sprintf( '%04d-%02d-%02d', $year, $at, $nth_day ) : '';
		}
		if ( '' !== $day ) {
			$days[] = $day;
		}
	}
	return $days;
}

/**
 * A transcript's page read by line: the number the reporter printed on the
 * page, and the words of each numbered line; or null when the page's text
 * does not keep its lines in order.
 *
 * It keeps them when the numbers 1 to at least LEXBUNKER_TRANSCRIPT_LINES
 * each begin a line of the text, one after the other, with nothing between
 * them that belongs to no line, and no more after the last than a footer
 * (LEXBUNKER_TRANSCRIPT_FOOT). That is a page as it is laid out, which is
 * how the import reads a transcript where the host has poppler; the
 * bundled parser and OCR often give it too. Read without its layout, a
 * page's numbers come apart from its lines and its lines out of order;
 * nothing then says which words are on which line, so no line is given
 * rather than a wrong one. Nor is a page read in part: its lines are
 * trusted together or not at all.
 *
 * The page's own number is the one line above the first numbered line that
 * is a number and nothing else ("12", "- 12 -", "Page 12"), or that ends in
 * one set apart from a running head ("SMITH v. JONES        12", a gap of
 * LEXBUNKER_TRANSCRIPT_HEAD_GAP spaces or more, as a page laid out keeps
 * it), the court's stamps left out; `page` is null when there is none or
 * more than one. A cover and a word index have no numbered lines and are
 * not read this way.
 *
 * @param string $text The words on the page.
 * @return array{page: int|null, lines: array<int, string>}|null
 */
function lexbunker_transcript_page( string $text ): ?array {
	$rows = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', lexbunker_without_stamps( $text ) ) ), 'strlen' ) );
	// The run begins at a row numbered 1. The page's own number may be a 1 as well, above it, so each is tried in turn.
	foreach ( array_keys( preg_grep( '/^1(?:\s|$)/', $rows ) ) as $start ) {
		$lines = array();
		$foot  = array();
		foreach ( array_slice( $rows, $start ) as $row ) {
			$next = count( $lines ) + 1;
			if ( ! $foot && preg_match( '/^(\d{1,2})(?:\s+(.*))?$/', $row, $m ) && (int) $m[1] === $next ) {
				$lines[ $next ] = trim( $m[2] ?? '' );
			} elseif ( $next > LEXBUNKER_TRANSCRIPT_LINES ) {
				$foot[] = $row;
			} else {
				// Words between two numbered lines belong to neither: the text is not in the order of the page.
				continue 2;
			}
		}
		// Numbers with no words beside any of them are the numbers read apart from their lines, or a page whose words are a picture: there is nothing to cite a line of.
		if ( count( $lines ) < LEXBUNKER_TRANSCRIPT_LINES || count( $foot ) > LEXBUNKER_TRANSCRIPT_FOOT || ! array_filter( $lines, 'strlen' ) ) {
			continue;
		}
		$printed = array();
		foreach ( array_slice( $rows, 0, $start ) as $row ) {
			if ( preg_match( '/^(?:Page\s+|-\s*)?(\d{1,5})(?:\s*-)?$/i', $row, $m ) || preg_match( '/^\D.*?\s{' . LEXBUNKER_TRANSCRIPT_HEAD_GAP . ',}(\d{1,5})$/', $row, $m ) ) {
				$printed[] = (int) $m[1];
			}
		}
		return array(
			'page'  => 1 === count( $printed ) ? $printed[0] : null,
			'lines' => $lines,
		);
	}
	return null;
}

/**
 * How a transcript is cited to its own page and lines: "Tr. 12:7-15", or
 * "Tr. 12:7" for one line. The page is the number the reporter printed on
 * it, which is seldom the page's place in the PDF.
 *
 * @param int $page  The page's own number.
 * @param int $first The first line cited.
 * @param int $last  The last line cited.
 *
 * @return string
 */
function lexbunker_transcript_cite( int $page, int $first, int $last ): string {
	return "Tr. {$page}:{$first}" . ( $last > $first ? "-{$last}" : '' );
}
