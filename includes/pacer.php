<?php
/**
 * PACER's Docket Report: a federal court's own list of a case's entries.
 *
 * A federal case folder holds the docket sheet as a PDF beside the papers.
 * Its table has three columns: Filing Date, # and Docket Text. The sheet
 * says what a paper's stamp does not: what each entry is, the earlier
 * entries it relates to, and the motion each is under.
 *
 * Three shapes of text are read: the columns poppler lays out (padded with
 * spaces), the cells the bundled parser separates with tabs, and poppler's
 * plain text, which puts every cell on a line of its own.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The dashes a PDF's text layer uses where CM/ECF printed a hyphen. */
const LEXBUNKER_PACER_DASHES = array( "\u{2212}", "\u{2013}", "\u{2014}", "\u{2010}", "\u{2011}" );

/** The curly apostrophes a PDF's standard font gives back for a typed one ("Trustee's"). */
const LEXBUNKER_PACER_QUOTES = array( "\u{2018}", "\u{2019}" );

/** A day as the docket writes it. */
const LEXBUNKER_PACER_DAY = '\d{1,2}\/\d{1,2}\/\d{4}';

/** The page count CM/ECF prints under an entry's number when the entry has a paper: "(48 pgs)", "(3 pgs; 2 docs)". */
const LEXBUNKER_PACER_PAGES_RE = '\(\d+\s+pgs?(?:;\s*\d+\s+docs?)?\)';

/** How far from the "#" column a number may sit and still be an entry's. */
const LEXBUNKER_PACER_COLUMN_SLACK = 6;

/** How far past the "#" column a page count may start and still be the entry's own, not words in its text. */
const LEXBUNKER_PACER_PAGES_SLACK = 12;

/** Leading spaces a filing date may have and still be in the date column. */
const LEXBUNKER_PACER_DATE_INDENT = 8;

/** A type longer than this that names itself before a colon is what precedes the colon. */
const LEXBUNKER_PACER_LONG_TYPE = 80;

/** The characters trimmed off the ends of a type. */
const LEXBUNKER_PACER_EDGES = " .,;:-\t";

/** The roles a docket names a filer by. */
const LEXBUNKER_PACER_ROLES_RE = 'Counter[\s-]?Claimant|Counter[\s-]?Defendant|Joint Debtor|Debtor In Possession|Debtor|Assistant U\.?\s?S\.? Trustee|U\.?\s?S\.? Trustee|Chapter \d+ Trustee|Trustee|Creditor|Plaintiff|Defendant|Petitioner|Respondent|Interested Party|Intervenor';

/** The CM/ECF login of a lawyer or trustee who entered a paper, as the docket prints it in parentheses: "Roe, Richard". A clerk's is initials. */
const LEXBUNKER_PACER_LOGIN_RE = '[A-Z][A-Za-z\'\-]+,\s*[A-Z][a-z][A-Za-z\'\-]*';

/** The ECF numbers a district entry cites, one or a run ("17", "22 23", "45, 46", "45 and 46"), up to the capitalised name of what they are. */
const LEXBUNKER_PACER_CITED_RE = '(?:\d{1,6}(?:,|\s+and)?\s+)+(?=(?-i:[A-Z]))';

/** The verbs a district order uses on the papers it names. */
const LEXBUNKER_PACER_DECIDING_VERBS = 'granting|denying|terminating|striking|vacating|withdrawing|mooting|approving|sustaining|overruling|finding\s+as\s+moot';

/** The words a district order rules with, just before the papers it rules on; adopting or referring cites without deciding. */
const LEXBUNKER_PACER_RULING_RE = '\b(?:' . LEXBUNKER_PACER_DECIDING_VERBS . '|adopting|referring)(?:\s+(?:in\s+part|as\s+(?:modified|moot|unopposed)|with(?:out)?\s+prejudice))*';

/** A run of ECF numbers in an order's own sentence ("21, 22, 23", "45 and 46"), and not a date, a time or a figure. */
const LEXBUNKER_PACER_NUMBERS_RE = '\d{1,6}(?:\s*(?:,|&|\band\b)\s*(?:and\s+)?\d{1,6})*(?![\d\/:]|\.\d)';

/** The words that say the numbers after a ruling are motions. */
const LEXBUNKER_PACER_MOTIONS_NAMED_RE = '(?:(?:all|the|any)\s+)?(?:(?:remaining|pending|other|outstanding)\s+)*motions?\s+(?:(?:at|ECF|Dkt\.?|Docket|Nos?\.?)\s*)*';

/** How a text order says a numbered motion came out, after its number. */
const LEXBUNKER_PACER_RULED_RE = '(?:hereby\s+)?(?:deemed\s+|administratively\s+)?(?:granted|denied|terminated|stricken|struck|vacated|withdrawn|mooted|moot|sustained|overruled|approved)\b';

/** Numbers, then how they came out: "9 is GRANTED". The numbers are its one group. */
const LEXBUNKER_PACER_RULED_NUMBERS_RE = '(?<![\d\/:.$])\b(' . LEXBUNKER_PACER_NUMBERS_RE . ')\s+(?:is|are)\s+' . LEXBUNKER_PACER_RULED_RE;

/** The words that qualify a motion without changing what it is. */
const LEXBUNKER_PACER_MOTION_QUALIFIERS_RE = 'FIRST|SECOND|THIRD|FOURTH|FIFTH|SIXTH|EMERGENCY|EXPEDITED|EX PARTE|RENEWED|JOINT|CONSENT|AMENDED|SUPPLEMENTAL|CORRECTED|GENERIC';

/** The count a docket puts before an amended motion. */
const LEXBUNKER_PACER_ORDINALS_RE = 'FIRST|SECOND|THIRD|FOURTH|FIFTH|SIXTH';

/** The words a hearing's docket entry reports its outcome with. */
const LEXBUNKER_PACER_OUTCOMES_RE = 'GRANTED|DENIED|DISMISSED|WITHDRAWN|MOOT|SUSTAINED|OVERRULED|APPROVED';

/**
 * Whether a PDF's text is a CM/ECF docket sheet, by the case PACER heads one with.
 *
 * @param string $text The words on the PDF's first page.
 *
 * @return bool
 */
function lexbunker_is_pacer_docket( string $text ): bool {
	return 1 === preg_match( '/Bankruptcy Petition\s*#|DOCKET FOR CASE\s*#|Adversary Proceeding\s*#/i', $text );
}

/**
 * The docket sheet's text as entries keyed by ECF number: the docket text on
 * one line without its closing "(Entered: …)", the day the entry was filed
 * and the day it was entered (yyyy-mm-dd, '' when the sheet does not say),
 * the earlier entries it relates to, and the motion it is under (its own
 * number when it brings one, 0 when it is under none).
 *
 * An entry with no paper (a text event) has a number like any other.
 *
 * @param string $text The sheet's text, every page of it.
 * @return array<int, array{title: string, filed: string, entered: string, related: list<int>, motion: int}>
 */
function lexbunker_read_pacer_docket( string $text ): array {
	$sheet   = lexbunker_pacer_sheet( $text );
	$filed   = lexbunker_pacer_filed( $sheet['rows'], $sheet['loose'] );
	$entries = array();
	$types   = array();
	foreach ( $sheet['rows'] as $i => $row ) {
		$number = $row['number'];
		$body   = lexbunker_pacer_flat( implode( ' ', $row['text'] ) );
		$type   = lexbunker_pacer_entry_type( $body, $sheet['parties'] );

		$types[ $number ]   = $type;
		$entries[ $number ] = array(
			'title'   => trim( (string) preg_replace( '/\s*\(Entered:[^)]*\)\s*$/', '', $body ) ),
			'filed'   => $filed[ $i ],
			'entered' => preg_match( '/\(Entered:\s*(' . LEXBUNKER_PACER_DAY . ')\s*\)\s*$/', $body, $m ) ? lexbunker_iso_date( $m[1] ) : '',
			'related' => lexbunker_pacer_related( $body, $number ),
			'motion'  => 0,
		);
	}
	foreach ( $entries as $number => $entry ) {
		$entries[ $number ]['motion'] = lexbunker_pacer_motion( $number, $types[ $number ], $entry['related'], $entries );
	}
	return $entries;
}

/**
 * The sheet's parties and the rows of its table, as printed.
 *
 * The head above the table names each party, the role on one line and the
 * name on the next. A row opens at a number in the "#" column higher than
 * the last one; every line up to the next number is the row's. `loose` holds
 * the filing dates printed before the first row.
 *
 * What the browser printed on every page is passed over: the line with the
 * time of printing and the page's title, the address, and the page count.
 * The sheet ends at PACER's receipt.
 *
 * @param string $text The sheet's text, every page of it.
 * @return array{parties: list<array{role: string, name: string}>, rows: list<array{number: int, dates: list<string>, pages: bool, text: list<string>}>, loose: list<string>}
 */
function lexbunker_pacer_sheet( string $text ): array {
	$text    = str_replace( LEXBUNKER_PACER_QUOTES, "'", str_replace( LEXBUNKER_PACER_DASHES, '-', $text ) );
	$parties = array();
	$rows    = array();
	$loose   = array();
	$current = null;
	$banner  = '';    // The page's title, which the browser prints beside the time.
	$titled  = true;  // Whether the title is known, or is the next line.
	$begun   = false; // Whether the table has begun.
	$heading = false; // Whether the cells of the table's heading are still arriving, one a line.
	$hash    = 0;     // Where the "#" column is; 0 when the text has no columns.
	foreach ( preg_split( '/\r\n|\r|\n|\f/', $text ) as $line ) {
		$line = rtrim( $line );
		if ( preg_match( '/PACER Service Center/i', $line ) ) {
			break;
		}
		if ( preg_match( '/^\s*\d{1,2}\/\d{1,2}\/\d{2},\s+\d{1,2}:\d{2}\s+[AP]M\b(.*)$/', $line, $m ) ) {
			$banner = '' === trim( $m[1] ) ? $banner : trim( $m[1] );
			$titled = '' !== $banner;
			continue;
		}
		if ( '' === trim( $line ) ) {
			continue;
		}
		if ( ! $titled ) {
			$banner = trim( $line );
			$titled = true;
			continue;
		}
		if ( trim( $line ) === $banner || preg_match( '/^\s*https?:\/\/|^\s*\d+\/\d+$/', $line ) ) {
			continue;
		}
		if ( preg_match( '/^\s*(?:Filing Date|Date Filed)(?:\s+#\s+Docket Text)?$/i', $line ) ) {
			$begun   = true;
			$hash    = preg_match( '/^(\s*(?:Filing Date|Date Filed) {2,})# {2,}/i', $line, $m ) ? strlen( $m[1] ) : 0;
			$heading = ! preg_match( '/Docket Text$/i', $line );
			continue;
		}
		if ( ! $begun ) {
			$parties = lexbunker_pacer_party( $parties, $line );
			continue;
		}
		if ( $heading && preg_match( '/^\s*(?:#|Docket Text)$/i', $line ) ) {
			$heading = '#' === trim( $line );
			continue;
		}

		$cells = lexbunker_pacer_cells( $line, $hash, null === $current ? 0 : $current['number'] );
		if ( $cells['number'] ) {
			if ( null !== $current ) {
				$rows[] = $current;
			}
			$current = array(
				'number' => $cells['number'],
				'dates'  => array(),
				'pages'  => false,
				'text'   => array(),
			);
		}
		if ( null === $current ) {
			if ( '' !== $cells['date'] ) {
				$loose[] = $cells['date'];
			}
			continue;
		}
		if ( '' !== $cells['date'] ) {
			$current['dates'][] = $cells['date'];
		}
		if ( '' !== $cells['text'] ) {
			$current['text'][] = $cells['text'];
		}
		$current['pages'] = $current['pages'] || $cells['pages'];
	}
	if ( null !== $current ) {
		$rows[] = $current;
	}
	return array(
		'parties' => $parties,
		'rows'    => $rows,
		'loose'   => $loose,
	);
}

/**
 * The parties so far, with what a line of the sheet's head adds: a role on
 * a line of its own opens a party, and the next line names them. A party's
 * lawyer is printed beside them ("represented by …") and is not their name.
 *
 * @param list<array{role: string, name: string}> $parties The parties found so far.
 * @param string                                  $line    One line of the sheet's head.
 * @return list<array{role: string, name: string}>
 */
function lexbunker_pacer_party( array $parties, string $line ): array {
	$first = trim( (string) ( preg_split( '/\t+|\s{3,}/', trim( $line ) )[0] ?? '' ) );
	$last  = count( $parties ) - 1;
	if ( preg_match( '/^(?:' . LEXBUNKER_PACER_ROLES_RE . ')$/i', $first ) ) {
		$parties[] = array(
			'role' => $first,
			'name' => '',
		);
	} elseif ( $last >= 0 && '' === $parties[ $last ]['name'] && '' !== $first && ! preg_match( '/^represented by\b/i', $first ) ) {
		$parties[ $last ]['name'] = $first;
	}
	return $parties;
}

/**
 * What one line of the table holds: a filing date (yyyy-mm-dd), whether it
 * has the page count of a paper, the number of an entry it opens (0 when it
 * opens none), and the docket text left.
 *
 * A number opens an entry only when it is higher than the last entry's, so a
 * number in an entry's own text opens nothing.
 *
 * @param string $line  One line of the table.
 * @param int    $hash  Where the "#" column starts, in characters; 0 when the text has no columns.
 * @param int    $after The number of the last entry opened; 0 before the first.
 * @return array{date: string, pages: bool, number: int, text: string}
 */
function lexbunker_pacer_cells( string $line, int $hash, int $after ): array {
	return $hash > 0 ? lexbunker_pacer_column_cells( $line, $hash, $after ) : lexbunker_pacer_loose_cells( $line, $after );
}

/**
 * A line laid out in columns. The date is at the left margin, the number
 * sits under the "#" with the page count under it, and a wrapped line of
 * text is indented past both. The date and the page count land on whichever
 * line of the entry the print put them.
 *
 * @param string $line  One line of the table.
 * @param int    $hash  Where the "#" column starts, in characters.
 * @param int    $after The number of the last entry opened; 0 before the first.
 * @return array{date: string, pages: bool, number: int, text: string}
 */
function lexbunker_pacer_column_cells( string $line, int $hash, int $after ): array {
	$date   = '';
	$pages  = false;
	$number = 0;
	if ( preg_match( '/^\s{0,' . LEXBUNKER_PACER_DATE_INDENT . '}(' . LEXBUNKER_PACER_DAY . ')(?=\s|$)/', $line, $m ) ) {
		$date = lexbunker_iso_date( $m[1] );
		$line = str_repeat( ' ', strlen( $m[0] ) ) . substr( $line, strlen( $m[0] ) );
	}
	if ( preg_match( '/' . LEXBUNKER_PACER_PAGES_RE . '/', $line, $m, PREG_OFFSET_CAPTURE ) && $m[0][1] < $hash + LEXBUNKER_PACER_PAGES_SLACK ) {
		$pages = true;
		$line  = substr( $line, 0, $m[0][1] ) . str_repeat( ' ', strlen( $m[0][0] ) ) . substr( $line, $m[0][1] + strlen( $m[0][0] ) );
	}
	if ( preg_match( '/^(\s*)(\d{1,6})(?=\s{2,}|\s*$)/', $line, $m ) && abs( strlen( $m[1] ) - $hash ) <= LEXBUNKER_PACER_COLUMN_SLACK && (int) $m[2] > $after ) {
		$number = (int) $m[2];
		$line   = substr( $line, strlen( $m[0] ) );
	}
	return array(
		'date'   => $date,
		'pages'  => $pages,
		'number' => $number,
		'text'   => trim( $line ),
	);
}

/**
 * A line with no columns: its cells are separated by tabs, or it is one cell
 * alone. The date, the number and the page count are each a whole cell, in
 * that order, ahead of the text; a date or a number inside a line of text is
 * the text's own.
 *
 * @param string $line  One line of the table.
 * @param int    $after The number of the last entry opened; 0 before the first.
 * @return array{date: string, pages: bool, number: int, text: string}
 */
function lexbunker_pacer_loose_cells( string $line, int $after ): array {
	$cells  = array_values( array_filter( array_map( 'trim', explode( "\t", $line ) ), 'strlen' ) );
	$date   = '';
	$pages  = false;
	$number = 0;
	if ( $cells && preg_match( '/^' . LEXBUNKER_PACER_DAY . '$/', $cells[0] ) ) {
		$date = lexbunker_iso_date( (string) array_shift( $cells ) );
	}
	if ( $cells && preg_match( '/^\d{1,6}$/', $cells[0] ) && (int) $cells[0] > $after ) {
		$number = (int) array_shift( $cells );
	}
	if ( $cells && preg_match( '/^' . LEXBUNKER_PACER_PAGES_RE . '$/', $cells[0] ) ) {
		$pages = true;
		array_shift( $cells );
	}
	return array(
		'date'   => $date,
		'pages'  => $pages,
		'number' => $number,
		'text'   => implode( ' ', $cells ),
	);
}

/**
 * The day each row was filed, in the rows' order.
 *
 * Where the text keeps a row together, a row's date is on one of its lines.
 * Plain text does not: it prints the Filing Date cells apart from their
 * rows, still in the rows' order. So when a date came before the first row
 * or a row holds two, the dates are dealt out in order, and only when the
 * sheet printed exactly one for every row. Otherwise no row is dated.
 *
 * @param list<array{dates: list<string>}> $rows  The rows of the table, each with the dates printed on its lines.
 * @param string[]                         $loose The dates printed before the first row.
 * @return list<string>
 */
function lexbunker_pacer_filed( array $rows, array $loose ): array {
	$dates   = array_column( $rows, 'dates' );
	$printed = array_merge( $loose, ...$dates );
	if ( ! $loose && ( ! $dates || max( array_map( 'count', $dates ) ) <= 1 ) ) {
		return array_map( static fn ( array $own ): string => $own[0] ?? '', $dates );
	}
	return count( $printed ) === count( $rows ) ? $printed : array_fill( 0, count( $rows ), '' );
}

/**
 * One space for any run of whitespace, trimmed.
 *
 * @param string $text The text.
 *
 * @return string
 */
function lexbunker_pacer_flat( string $text ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
}

/**
 * What a docket entry is, from its text: the words before the docket starts
 * saying who filed it, what it relates to, or when it was signed. A hearing
 * entry keeps its outcome ("Hearing Held - Denied"). A ruling keeps its verb
 * and loses the numbers: "ORDER by Judge Jane Q. Doe DENYING". A plain "by"
 * ends a type only before the name of one of the docket's parties.
 *
 * @param string                                  $text    The entry's docket text.
 * @param list<array{role: string, name: string}> $parties From the sheet's head.
 *
 * @return string
 */
function lexbunker_pacer_entry_type( string $text, array $parties = array() ): string {
	$text = lexbunker_pacer_flat( $text );
	if ( preg_match( '/^Hearing Held\b/i', $text ) ) {
		return preg_match( '/\b(' . LEXBUNKER_PACER_OUTCOMES_RE . ')\b/i', $text, $m ) ? 'Hearing Held - ' . ucfirst( strtolower( $m[1] ) ) : 'Hearing Held';
	}
	$names = array_filter( array_map( static fn ( array $party ): string => preg_quote( rtrim( $party['name'], ' .' ), '/' ), $parties ) );
	$by    = $names ? '|\bby\s+(?:' . implode( '|', $names ) . ')' : '';
	// The name ends where the entry turns to what it relates to, who filed or
	// signed it, CM/ECF's own parentheses and logins, or the end of a
	// sentence: a period that closes neither an initial ("M.", "U.S.C.") nor
	// an abbreviation ("No. 15"). A ruling keeps its verb (\K).
	$type = (string) preg_replace(
		'/\s*(?:\((?:re|related)\b|\bre:?\s+' . LEXBUNKER_PACER_CITED_RE . '|' . LEXBUNKER_PACER_RULING_RE . '\K\s+' . LEXBUNKER_PACER_CITED_RE
		. '|\bFiled\s+(?:on behalf of\b|by)' . $by . '|\bSigned\s+(?:on|by)\b'
		. '|\((?:TEXT ONLY|Attachments:|Entered:|Filed on\b|\s*Filing fee\b)|\([^()]*\bCOURT\s*STAFF\)|(?-i:\(' . LEXBUNKER_PACER_LOGIN_RE . '\))'
		. '|(?-i:(?<![A-Z])(?<!\bNo|\bNos|\bDoc|\bInc|\bCo|\bCorp|\bLtd|\bJr|\bSr|\bSt|\bAve|\bal|\bv|\bvs))\.\s).*$/is',
		'',
		$text
	);
	// CM/ECF's event codes, "[misc,volp7]".
	$type = (string) preg_replace( '/\s*\[[^\]]*\]/', '', $type );
	// A long entry that names itself before a colon ("Case Management Order: CALL-IN …") is what precedes it.
	if ( strlen( $type ) > LEXBUNKER_PACER_LONG_TYPE && false !== strpos( $type, ': ' ) ) {
		$type = substr( $type, 0, (int) strpos( $type, ': ' ) );
	}
	return trim( $type, LEXBUNKER_PACER_EDGES );
}

/**
 * The earlier entries an entry relates to: "(RE: related doc(s) 27 Generic
 * Motion, 64 Response …)", "(related documents 12 …)", "Related document(s)
 * 15 …", "(re: Doc# 1 …)". A district court cites by "re" and by the ruling:
 * "(re 68 MOTION to Dismiss )", "DENYING 70 Motion", "TERMINATING Remaining
 * Motions 21, 22, 23", "9 is GRANTED". Only numbers lower than the entry's
 * own; a docket only ever looks back.
 *
 * @param string $text   The entry's docket text.
 * @param int    $number The entry's own ECF number.
 * @return list<int>
 */
function lexbunker_pacer_related( string $text, int $number ): array {
	$text = (string) preg_replace( '/\s+/', ' ', $text );
	if ( ! preg_match_all( '/(?|(?:related\s+doc(?:ument)?(?:\(s\)|s)?|\bDoc#)\s*:?\s*(\d{1,6})|(?:\bre:?|' . LEXBUNKER_PACER_RULING_RE . ')\s+(' . LEXBUNKER_PACER_CITED_RE . ')|' . LEXBUNKER_PACER_RULING_RE . '\s+' . LEXBUNKER_PACER_MOTIONS_NAMED_RE . '(' . LEXBUNKER_PACER_NUMBERS_RE . ')|' . LEXBUNKER_PACER_RULED_NUMBERS_RE . ')/i', $text, $starts, PREG_OFFSET_CAPTURE ) ) {
		return array();
	}
	preg_match_all( '/\d+/', implode( ' ', array_column( $starts[1], 0 ) ), $cited );
	$found = array_map( 'intval', $cited[0] );
	// The list runs to the parenthesis that closes it; "document(s)" and "(Other)" inside it are its own.
	$tail  = substr( $text, $starts[1][0][1] );
	$depth = 0;
	for ( $i = 0, $len = strlen( $tail ); $i < $len; $i++ ) {
		if ( '(' === $tail[ $i ] ) {
			++$depth;
		} elseif ( ')' === $tail[ $i ] && 0 === $depth-- ) {
			$tail = substr( $tail, 0, $i );
			break;
		}
	}
	preg_match_all( '/,\s*(\d{1,6})\s+(?=[A-Z])/', $tail, $more );
	$found = array_merge( $found, array_map( 'intval', $more[1] ) );
	return array_values( array_unique( array_filter( $found, static fn ( int $n ): bool => $n > 0 && $n < $number ) ) );
}

/**
 * The motion an entry is under. A motion or application is its own, by its
 * ECF number, and so is an amended motion that asks for something by name.
 * Anything else is under the motion of the first entry it relates to that
 * has one (a response, the order, the certificate of mailing for the
 * order), or under none: 0. An amended motion with nothing to amend on this
 * docket stands on its own.
 *
 * @param int                            $number  The entry's ECF number.
 * @param string                         $type    What the entry is, as lexbunker_pacer_entry_type() gives it.
 * @param int[]                          $related The entries it relates to.
 * @param array<int, array{motion: int}> $entries The entries before it, their motions set.
 *
 * @return int
 */
function lexbunker_pacer_motion( int $number, string $type, array $related, array $entries ): int {
	if ( preg_match( '/^(?:(?:EMERGENCY|EXPEDITED|EX PARTE|RENEWED|JOINT|CONSENT)\s+)*(?:MOTION|APPLICATION)\b/i', $type ) || lexbunker_pacer_amends_motion( $type ) ) {
		return $number;
	}
	foreach ( $related as $r ) {
		if ( ( $entries[ $r ]['motion'] ?? 0 ) > 0 ) {
			return $entries[ $r ]['motion'];
		}
	}
	return preg_match( '/^(?:AMENDED|SUPPLEMENTAL|CORRECTED)\s+MOTION\b/i', $type ) ? $number : 0;
}

/**
 * The relief a motion's type asks for, with the words that only qualify it
 * stripped and the rest folded flat: "AMENDED MOTION to Dismiss" and "MOTION
 * to Dismiss" both come to "to dismiss". Empty when the type brings no
 * motion, or brings one without saying what for ("Amended Motion").
 *
 * @param string $type What the entry is, as lexbunker_pacer_entry_type() gives it.
 *
 * @return string
 */
function lexbunker_pacer_motion_relief( string $type ): string {
	$rest = (string) preg_replace( '/^(?:(?:' . LEXBUNKER_PACER_MOTION_QUALIFIERS_RE . ')\s+)*(?:MOTION|APPLICATION)\b/i', '', trim( $type ), 1, $opens );
	return $opens > 0 ? strtolower( trim( (string) preg_replace( '/\s+/', ' ', $rest ), LEXBUNKER_PACER_EDGES ) ) : '';
}

/**
 * Whether a docket type brings a motion asked again: "AMENDED MOTION to
 * Dismiss", "Second Amended Motion for Summary Judgment". An amended motion
 * that names no relief of its own ("Amended Motion") says only that a paper
 * was filed again, and stays in the thread of the motion it amends.
 *
 * @param string $type What the entry is, as lexbunker_pacer_entry_type() gives it.
 *
 * @return bool
 */
function lexbunker_pacer_amends_motion( string $type ): bool {
	return (bool) preg_match( '/^(?:(?:' . LEXBUNKER_PACER_ORDINALS_RE . ')\s+)?AMENDED\s+(?:MOTION|APPLICATION)\b/i', trim( $type ) )
		&& '' !== lexbunker_pacer_motion_relief( $type );
}
