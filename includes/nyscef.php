<?php
/**
 * NYSCEF's Document List: the court's own list of a case's papers.
 *
 * A New York case folder holds the list as a PDF beside the papers. It says
 * what a download's name and stamp do not: each paper's type in full, who
 * filed it, the motion it is under, and the day NYSCEF received it.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The statuses NYSCEF prints, as it prints them. */
const LEXBUNKER_NYSCEF_STATUSES = 'Processed|Returned For Correction|Deleted|Error';

/** A day as the list writes it. */
const LEXBUNKER_NYSCEF_DAY = '\d{1,2}\/\d{1,2}\/\d{4}';

/**
 * NYSCEF credits a filing with no attorney login to "Court User": an order
 * the court entered itself, or a bounced paper the clerk sent back.
 */
const LEXBUNKER_NYSCEF_COURT_USER = 'court user';

/** How far left of the "Filed By" column, in characters, a received date may sit and still be the Date Received column. */
const LEXBUNKER_NYSCEF_DAY_REACH = 32;

/** How far left of the "Filed By" column, in characters, a filer's name that wraps onto a second line may start. */
const LEXBUNKER_NYSCEF_FILER_SLACK = 6;

/** How many of a first page's lines, blank ones not counted, the list's heading and the head of its table sit within. */
const LEXBUNKER_NYSCEF_HEADING_LINES = 14;

/** What stands before the index number in a Document List's heading, "Index # I2099000123", with or without the colon; a pattern, to be put in another. */
const LEXBUNKER_NYSCEF_INDEX_LABEL = 'Index\s*#\s*:?';

/**
 * Whether a PDF's first page is NYSCEF's Document List, by its heading.
 *
 * Laid out in columns the heading is one line, "NYSCEF" and "Document List"
 * at either side of it. Read as plain text, as a first page is, the two
 * come on lines of their own with the court's name, the caption and the
 * judge between them. Either way the table's head, "Doc#", follows close
 * behind, which a paper that only mentions the list does not have.
 *
 * @param string $text The words on the PDF's first page.
 *
 * @return bool
 */
function lexbunker_is_nyscef_list( string $text ): bool {
	if ( 1 === preg_match( '/^\s*NYSCEF\s+Document List\s*$/mi', $text ) ) {
		return true;
	}
	$lines = array_slice( array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ), 'strlen' ) ), 0, LEXBUNKER_NYSCEF_HEADING_LINES );
	return in_array( 'NYSCEF', $lines, true ) && in_array( 'Document List', $lines, true ) && (bool) preg_grep( '/^Doc#/', $lines );
}

/**
 * The index number a Document List's heading gives, as it is printed there.
 *
 * The heading's line is "Index # I2099000123    Created on: 10/01/2024",
 * the line lexbunker_read_nyscef_list() leaves out of the table, and it is
 * found as that does, by its label and the "Created on:" after the number.
 * A first page read as plain text can put the number on a line of its own
 * under the label and the date elsewhere; then it is what follows the label.
 *
 * @param string $first The words on the list's first page.
 *
 * @return string The number as printed, or '' when the heading gives none.
 */
function lexbunker_nyscef_list_index( string $first ): string {
	$label = LEXBUNKER_NYSCEF_INDEX_LABEL;
	if ( 1 === preg_match( "/{$label}[ \t]*(\S[^\r\n]*?)\s*Created on:/i", $first, $m ) || 1 === preg_match( "/{$label}\s*(?!Created on:)(\S+)/i", $first, $m ) ) {
		return trim( $m[1] );
	}
	return '';
}

/**
 * The Document List's text as rows keyed by document number: the type alone,
 * the day NYSCEF received the paper (yyyy-mm-dd), its motion number (0 when
 * it is under none), its filer, its status as NYSCEF prints it ('' when the
 * text gives none), and the note printed under its type.
 *
 * Entries are found by their numbers. The list runs in document order, and
 * "Deleted" and "Error" placeholder rows keep their numbers; the loop says
 * how a number inside a paper's own text (a year, a statute citation) is kept
 * from opening an entry. Three shapes of text are read: the columns poppler
 * lays out (padded with spaces), the cells the bundled parser separates with
 * tabs, and the page's text pasted (single spaces).
 *
 * @param string $text The list's text, every page of it.
 * @return array<int, array{title: string, filed: string, motion: int, filer: string, status: string, note: string}>
 */
function lexbunker_read_nyscef_list( string $text ): array {
	$raw      = array();
	$current  = null;
	$expected = 1;
	$col      = 0;
	foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
		$line = rtrim( $line );
		if ( '' === trim( $line ) || preg_match( '/^\s*NYSCEF\s+Document List$|' . LEXBUNKER_NYSCEF_INDEX_LABEL . '.*Created on:|^\s*Case Caption:|^\s*Judge Name:|^\s*Page \d+ of \d+$/i', $line ) ) {
			continue;
		}
		if ( preg_match( '/^\s*Doc#\s*Document Type/i', $line ) ) {
			// Column offsets drift a few characters from page to page, so they
			// are re-read from every header. Columns only when the header is
			// laid out in them (runs of spaces).
			$col = preg_match( '/ {3,}/', $line ) ? (int) mb_strpos( $line, 'Filed By' ) : 0;
			continue;
		}
		$filer = lexbunker_nyscef_filer_piece( $line, $col );
		$at    = '' === $filer ? false : strrpos( $line, $filer );
		$body  = false === $at ? $line : substr( $line, 0, $at );
		// The list opens at document 1, and every entry after it is the next
		// number at or after the last. An export skips the numbers it has
		// nothing to show for, so its numbering has gaps. Two things keep a
		// number inside a paper's own text from opening an entry of its own:
		// the list must open at 1, and in a columned export the number has to
		// sit in the Doc# column, which is the left margin. A line that wraps
		// is indented past it.
		$at_doc_column = $col <= 0 || ! preg_match( '/^\s/', $line );
		if ( $at_doc_column && preg_match( '/^\s*(\d+)\s+(.*)$/', $body, $m ) && ( null === $current ? 1 === (int) $m[1] : (int) $m[1] >= $expected ) ) {
			if ( null !== $current ) {
				$raw[] = $current;
			}
			$current  = array(
				'number' => (int) $m[1],
				'lines'  => array( $m[2] ),
				'filer'  => array( $filer ),
			);
			$expected = (int) $m[1] + 1;
		} elseif ( null !== $current ) {
			$current['lines'][] = trim( $body );
			$current['filer'][] = $filer;
		}
	}
	if ( null !== $current ) {
		$raw[] = $current;
	}

	$squeeze = static fn ( string $said ): string => trim( (string) preg_replace( '/\s+/', ' ', $said ) );
	$rows    = array();
	foreach ( $raw as $entry ) {
		$joined = $squeeze( implode( ' ', lexbunker_nyscef_whole_status( $entry['lines'] ) ) );
		$filer  = $squeeze( implode( ' ', array_filter( $entry['filer'] ) ) );

		// The page's text pasted: the first line is the type, the lines before
		// the status are the note, and what follows the date is the filer.
		// Reshaped to the columned form.
		if ( '' === $filer && preg_match( '/^(.*?)\s*\b(' . LEXBUNKER_NYSCEF_STATUSES . ')\b\s*(' . LEXBUNKER_NYSCEF_DAY . ')?\s*(.*)$/s', $joined, $m ) && '' !== trim( $m[4] ) ) {
			$filer  = trim( $m[4] );
			$type   = $squeeze( (string) preg_replace( '/\s*\b(' . LEXBUNKER_NYSCEF_STATUSES . ')\b.*$/s', '', $entry['lines'][0] ) );
			$note   = trim( (string) preg_replace( '/^' . preg_quote( $type, '/' ) . '\s*/', '', trim( $m[1] ) ) );
			$joined = $squeeze( "{$type} {$m[2]} {$m[3]} {$note}" );
		}

		// A type long enough to wrap can break inside its motion number,
		// "(Motion" ending one line and "#5)" opening the next. Joined, the
		// Status and Date Received columns of the first line stand between
		// the two halves, so the number is put back ahead of them.
		$joined = (string) preg_replace( '/\(\s*Motion\s+((?:' . LEXBUNKER_NYSCEF_STATUSES . ')\s+(?:' . LEXBUNKER_NYSCEF_DAY . '\s+)?)(#\s*\d+\s*\))/', '(Motion $2 $1', $joined );

		$status = preg_match( '/\b(' . LEXBUNKER_NYSCEF_STATUSES . ')\b/', $joined, $m ) ? $m[1] : '';
		// The list prints the filer's own description under the type. A paper
		// is named by its type, so the description comes off first.
		$parts = lexbunker_nyscef_parts( $joined );
		$note  = $parts['note'];
		$title = lexbunker_nyscef_type( $parts['type'] );
		if ( '' === $title ) {
			$title = lexbunker_nyscef_type( $joined );
		}
		// A placeholder row keeps a number and names no paper.
		if ( preg_match( '/^(?:Deleted|Error)$/', $joined ) ) {
			$title = '';
		}
		// The motion is the one the type ends with; a paper filed under none
		// can still be given one in the note, as a clerk does for an order.
		$motion = preg_match( '/\(\s*Motion\s*#\s*(\d+)\s*\)/i', $parts['type'], $m ) ? (int) $m[1] : lexbunker_nyscef_noted_motion( $note );

		$rows[ $entry['number'] ] = array(
			'title'  => $title,
			'filed'  => preg_match( '/' . LEXBUNKER_NYSCEF_DAY . '/', $joined, $m ) ? lexbunker_iso_date( $m[0] ) : '',
			'motion' => $motion,
			'filer'  => lexbunker_nyscef_filer( $filer, $status, $joined ),
			'status' => $status,
			'note'   => $note,
		);
	}
	return $rows;
}

/**
 * An entry's lines with its status written whole. "Returned For Correction"
 * wraps inside the Status column: "Returned For" stays beside the received
 * date and "Correction" lands on the entry's next line, after whatever that
 * line holds of the type or the note. It is taken from there and put back
 * where the status is.
 *
 * @param string[] $lines An entry's lines, each without its filer, its cells still apart.
 * @return string[]
 */
function lexbunker_nyscef_whole_status( array $lines ): array {
	foreach ( $lines as $i => $line ) {
		if ( ! preg_match( '/\bReturned For\b(?!\s+Correction\b)/', $line ) ) {
			continue;
		}
		$lines[ $i ] = (string) preg_replace( '/\bReturned For\b/', 'Returned For Correction', $line, 1 );
		if ( isset( $lines[ $i + 1 ] ) ) {
			// A cell of its own, or else the line's last word when the note ran up against the column.
			$cells = preg_split( '/\t+| {2,}/', trim( $lines[ $i + 1 ] ) );
			$own   = array_search( 'Correction', $cells, true );
			if ( false !== $own ) {
				unset( $cells[ $own ] );
				$lines[ $i + 1 ] = implode( '  ', $cells );
			} else {
				$lines[ $i + 1 ] = (string) preg_replace( '/\s*\bCorrection\s*$/', '', $lines[ $i + 1 ] );
			}
		}
		break;
	}
	return $lines;
}

/**
 * An entry told apart: its type, with the status, the date and the motion
 * number still in it, and the note printed under the type.
 *
 * The note is what follows the received date. A type long enough to wrap
 * lands its tail there too, and the motion number ends the type, so the note
 * is what follows the number. The tail of a type is in capitals, as every
 * type is: words in small letters ahead of a number are a note the number was
 * written into ("Signed (Motion #5)"), and the type ended on its first line.
 *
 * @param string $entry An entry's lines joined into one.
 * @return array{type: string, note: string}
 */
function lexbunker_nyscef_parts( string $entry ): array {
	if ( ! preg_match( '/^(.*?' . LEXBUNKER_NYSCEF_DAY . ')\s*(.*)$/s', $entry, $m ) ) {
		return array(
			'type' => $entry,
			'note' => '',
		);
	}
	$type = $m[1];
	$note = (string) preg_replace( '/\*\s*Corrected\s*\*/i', ' ', $m[2] );
	if ( preg_match( '/^(.*?)(\(\s*Motion\s*#?\s*\d+\s*\))\s*(.*)$/is', $note, $p ) ) {
		$noted = (bool) preg_match( '/[a-z]/', $p[1] );
		$type .= $noted ? ' ' . $p[2] : ' ' . $p[1] . $p[2];
		$note  = $noted ? $p[1] . ' ' . $p[3] : $p[3];
	}
	return array(
		'type' => $type,
		'note' => trim( (string) preg_replace( '/\s+/', ' ', $note ) ),
	);
}

/**
 * The motion a note names when the entry's type names none: "Decision and
 * Order Motion #3", as a clerk describes an order filed under no motion. 0
 * when the note names no motion, or more than one.
 *
 * @param string $note The note printed under an entry's type.
 *
 * @return int
 */
function lexbunker_nyscef_noted_motion( string $note ): int {
	preg_match_all( '/\bMotion\s*#\s*(\d+)\b/i', $note, $m );
	$named = array_unique( array_map( 'intval', $m[1] ) );
	return 1 === count( $named ) ? (int) reset( $named ) : 0;
}

/**
 * The part of a line that sits in the "Filed By" column, or '' when the text
 * has no columns.
 *
 * Laid out in columns: the text after the received date when the date is
 * where the Date Received column is, else whatever extends past the column's
 * start (a wrapped "Pro Se)"). Cells separated by tabs: the text after the
 * status and its date, else the last cell of a line that wraps a row, unless
 * that cell is the second half of a wrapped status.
 *
 * @param string $line One line of the list.
 * @param int    $col  Where the "Filed By" column starts, in characters; 0 when the text has no columns.
 *
 * @return string
 */
function lexbunker_nyscef_filer_piece( string $line, int $col ): string {
	if ( $col > 0 ) {
		if ( preg_match( '/' . LEXBUNKER_NYSCEF_DAY . '/', $line, $m, PREG_OFFSET_CAPTURE ) && mb_strlen( substr( $line, 0, $m[0][1] ) ) > $col - LEXBUNKER_NYSCEF_DAY_REACH ) {
			return trim( substr( $line, $m[0][1] + strlen( $m[0][0] ) ) );
		}
		return mb_strlen( $line ) > $col - LEXBUNKER_NYSCEF_FILER_SLACK ? trim( mb_substr( $line, $col - LEXBUNKER_NYSCEF_FILER_SLACK ) ) : '';
	}
	if ( false === strpos( $line, "\t" ) ) {
		return '';
	}
	if ( preg_match( '/\b(?:Processed|Returned For)\s+' . LEXBUNKER_NYSCEF_DAY . '(.*)$/', $line, $m ) ) {
		return trim( $m[1] );
	}
	$cells = explode( "\t", $line );
	$last  = trim( (string) end( $cells ) );
	return preg_match( '/^(?:' . LEXBUNKER_NYSCEF_STATUSES . '|Correction)$/i', $last ) ? '' : $last;
}

/**
 * The document type alone, out of an entry's joined lines: the parenthetical
 * motion number, the status and date printed on the same line, and
 * correction marks come off.
 *
 * @param string $title An entry's lines joined into one.
 *
 * @return string
 */
function lexbunker_nyscef_type( string $title ): string {
	$type = (string) preg_replace( array( '/\s*\(Motion\s*#\s*\d+\)\s*/i', '/\*\s*Corrected\s*\*/i' ), ' ', $title );
	// Status and Date Received are columns of their own, printed inline; a
	// type long enough to wrap continues after them. The two columns are cut
	// out of the line, since ending the type at them would lose the rest.
	$type = (string) preg_replace( '/\b(?:Processed|Returned For Correction)\b/i', ' ', $type, -1, $columns );
	if ( $columns ) {
		$type = (string) preg_replace( '/\s*' . LEXBUNKER_NYSCEF_DAY . '\s*/', ' ', $type );
	}
	// An unclosed "(Motion" or a bare trailing "(" is a parenthetical the
	// text was cut off inside, so the fragment is dropped.
	$type = (string) preg_replace( '/\(\s*(Motion)?\s*$/i', '', $type );
	return trim( (string) preg_replace( '/\s+/', ' ', $type ) );
}

/**
 * The filer of an entry as NYSCEF printed it. NYSCEF credits a bounced paper
 * to the clerk who bounced it, which says nothing about who filed it, unless
 * it is the court's own paper (an order sent back for a corrected caption).
 *
 * @param string $filer  The filer as the list printed it.
 * @param string $status The entry's status when it is "Returned For Correction"; '' otherwise.
 * @param string $title  An entry's lines joined into one.
 *
 * @return string
 */
function lexbunker_nyscef_filer( string $filer, string $status, string $title ): string {
	if ( LEXBUNKER_NYSCEF_COURT_USER === strtolower( $filer ) && 'Returned For Correction' === $status ) {
		return preg_match( '/^(ORDER|DECISION|JUDGMENT|TRANSCRIPT)\b/i', lexbunker_nyscef_type( $title ) ) ? $filer : '';
	}
	return $filer;
}
