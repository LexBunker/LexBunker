<?php
/**
 * What a case knows of a paper it does not hold.
 *
 * A document number can be missing from the folder and still be named by the
 * court's Document List (includes/list.php), by a message in the case's
 * mail that gives it as "Document Number: N", or by a PDF attached to such a
 * message that keeps the name the court's system gave the download. All are
 * reported as what they are, with their source, and never as the paper
 * itself. A message counts only when it names the number on a line of its
 * own with that label; its other facts are taken only from lines with their
 * own labels. An attachment counts only when its name gives the number and
 * this case's number, and is offered as a copy to read by its file name: it
 * is not the court's download and is never cited as the paper.
 *
 * What the person is shown of what is not here yet is only what NYSCEF's own
 * Document List names (lexbunker_missing_listed()): it is the court's
 * record, and reading it takes no message. The facts of one number, from
 * every source, are lexbunker_missing_facts().
 *
 * @package LexBunker
 */

defined( 'ABSPATH' ) || exit;

/** What a person is told about how to get a paper the folder lacks. */
const LEXBUNKER_MISSING_HOW = 'The paper itself is not here: download it from the court and add it to the folder.';

/**
 * The messages of a case that name document numbers, by number: those that
 * give "Document Number: N" (source `email`) and those with a PDF attached
 * under a court-given name for this case (source `attachment`, with the
 * attachment's `name` and the `copy` to pass as `file` to read it).
 *
 * @param int $case_id The case.
 * @return array<int|string, list<array{source: string, file: string, date: string, subject: string, from: string, title: string, motion: string, relief: string, return_date: string, name?: string, copy?: string}>>
 */
function lexbunker_missing_notices( int $case_id ): array {
	$found  = array();
	$squash = static fn ( string $number ): string => strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $number ) );
	$mine   = $squash( (string) get_term_meta( $case_id, 'number', true ) );
	$index  = lexbunker_mail_case_index( $case_id );
	// Every message's words are read at once, not in one query for each message.
	$words = lexbunker_first_pages( array_column( $index, 'id' ) );
	foreach ( $index as $row ) {
		$from = (array) ( $row['from'] ?? array() );
		$who  = trim( ( $from['name'] ?? '' ) . ' <' . ( $from['address'] ?? '' ) . '>' );
		foreach ( $row['attachments'] as $one ) {
			if ( ! $one['stored'] ) {
				continue;
			}
			// The attachment keeps the name the court gave it, which may lack the leading document number the reader expects, and a copy named by the site adds a short code after the number.
			// The name is read as it is first, since a federal name ends as that short code does (" 5-1.pdf").
			$name = '' !== $one['name'] ? $one['name'] : basename( $one['file'] );
			$bare = (string) preg_replace( '/ [0-9a-f]+-\d+(\.pdf)$/i', '$1', $name );
			$said = lexbunker_read_name( $name ) ?? lexbunker_read_name( '0_' . $name ) ?? lexbunker_read_name( $bare ) ?? lexbunker_read_name( '0_' . $bare );
			if ( ! $said || '' === $mine || $squash( $said['case_number'] ) !== $mine ) {
				continue;
			}
			$found[ $said['number'] ][] = array(
				'source'      => 'attachment',
				'file'        => $row['file'],
				'date'        => $row['date'],
				'subject'     => $row['subject'],
				'from'        => $who,
				'title'       => '',
				'motion'      => '',
				'relief'      => '',
				'return_date' => '',
				'name'        => $one['name'],
				'copy'        => $one['file'],
			);
		}
		$text = $words[ (int) $row['id'] ] ?? '';
		if ( ! preg_match_all( '/^[ \t>]*Document[ \t]+(?:Number|No\.?|#)[ \t]*[:#][ \t]*(\d+(?:-\d+)?)[ \t]*$/mi', $text, $named ) ) {
			continue;
		}
		$numbers = array_unique( array_filter( array_map( 'lexbunker_number_from', $named[1] ), static fn ( $n ): bool => null !== $n ) );
		$field   = static function ( string $label ) use ( $text ): string {
			return preg_match( '/^[ \t>]*(?:' . $label . ')[ \t]*:[ \t]*(.+?)[ \t]*$/mi', $text, $m ) ? $m[1] : '';
		};
		foreach ( $numbers as $number ) {
			// Its own facts are given only when the message names one document: with several, a line cannot be told to belong to one.
			$one                = 1 === count( $numbers );
			$found[ $number ][] = array(
				'source'      => 'email',
				'file'        => $row['file'],
				'date'        => $row['date'],
				'subject'     => $row['subject'],
				'from'        => $who,
				'title'       => $one ? $field( 'Document(?: Type| Title)?' ) : '',
				'motion'      => $one ? $field( 'Motion(?: Sequence| Seq\.?| Number| No\.?)' ) : '',
				'relief'      => $one ? $field( 'Relief(?: Sought| Requested)' ) : '',
				'return_date' => $one ? $field( 'Return Date' ) : '',
			);
		}
	}
	return $found;
}

/**
 * The papers NYSCEF's Document List names that the case holds no paper for,
 * by document number, each with what the list says of it: its type, the day
 * NYSCEF received it, its motion and its status as NYSCEF prints it. The
 * person is to download each from NYSCEF into the case's folder.
 *
 * Only a NYSCEF case has such a list. A number is held when any paper of the
 * case has it, even one whose file has since left the folder, which the list
 * of papers already shows as not found. A "Deleted" or "Error" row names no
 * paper and is left out; one NYSCEF returned for correction is kept, and
 * says so in its status. Nothing is guessed: a number the list does not name
 * is not here, however far below the highest it falls.
 *
 * @param int $case_id The case.
 * @return list<array{number: int, title: string, filed: string, motion: int, status: string}> In the court's order; none when the case has no Document List or is not a NYSCEF case.
 */
function lexbunker_missing_listed( int $case_id ): array {
	if ( 'nyscef' !== (string) get_term_meta( $case_id, 'court', true ) ) {
		return array();
	}
	$list = lexbunker_court_list( $case_id );
	if ( ! $list ) {
		return array();
	}
	$ids = lexbunker_paper_ids( $case_id );
	update_meta_cache( 'post', $ids );
	$held = array();
	foreach ( $ids as $id ) {
		$number = (string) get_post_meta( $id, '_lexbunker_number', true );
		if ( ctype_digit( $number ) ) {
			$held[ (int) $number ] = true;
		}
	}
	$missing = array();
	foreach ( $list as $number => $row ) {
		if ( isset( $held[ $number ] ) || in_array( $row['status'], array( 'Deleted', 'Error' ), true ) ) {
			continue;
		}
		$missing[] = array(
			'number' => $number,
			'title'  => $row['title'],
			'filed'  => $row['filed'],
			'motion' => $row['motion'],
			'status' => $row['status'],
		);
	}
	return $missing;
}

/**
 * What the case knows of one number it does not hold.
 *
 * @param int                           $case_id The case.
 * @param int|string                    $number  The document number.
 * @param array<int|string, array>|null $notices lexbunker_missing_notices(), when already read.
 * @return array{in_folder: bool, number: int|string, list: array|null, notices: list<array>, known: bool, say: string}
 */
function lexbunker_missing_facts( int $case_id, int|string $number, ?array $notices = null ): array {
	$notices = $notices ?? lexbunker_missing_notices( $case_id );
	$entry   = is_int( $number ) ? ( lexbunker_court_list( $case_id )[ $number ] ?? null ) : null;
	$list    = $entry ? array(
		'source'   => 'the court\'s Document List',
		'title'    => $entry['title'],
		'received' => $entry['filed'],
		'motion'   => $entry['motion'] ? (int) $entry['motion'] : null,
	) : null;
	$mail    = $notices[ $number ] ?? array();
	$say     = array( "No paper numbered {$number} is in this case's folder." );
	if ( ! $list && ! $mail ) {
		$say[] = 'The case has nothing on file about it.';
	}
	if ( $list ) {
		$say[] = sprintf( 'The court\'s Document List names it%s%s%s.', '' !== $list['title'] ? ": \"{$list['title']}\"" : '', '' !== $list['received'] ? ", received {$list['received']}" : '', $list['motion'] ? ", under motion {$list['motion']}" : '' );
	}
	foreach ( $mail as $one ) {
		if ( 'attachment' === $one['source'] ) {
			$say[] = sprintf( 'A copy of it is held as a PDF attached to a message in the case\'s mail (%s, "%s", from %s, file %s), named "%s": it is the copy that came with the message, not the court\'s download. To read the copy, ask the document tool for file "%s".', $one['date'], $one['subject'], $one['from'], $one['file'], $one['name'], $one['copy'] );
			continue;
		}
		$facts = array_filter(
			array(
				$one['title'] ? "title \"{$one['title']}\"" : '',
				$one['motion'] ? "motion {$one['motion']}" : '',
				$one['relief'] ? "relief sought: {$one['relief']}" : '',
				$one['return_date'] ? "return date {$one['return_date']}" : '',
			)
		);
		$say[] = sprintf( 'A message in the case\'s mail (%s, "%s", from %s, file %s) names it%s.', $one['date'], $one['subject'], $one['from'], $one['file'], $facts ? ', giving ' . implode( '; ', $facts ) : '' );
	}
	$say[] = LEXBUNKER_MISSING_HOW;
	return array(
		'in_folder' => false,
		'number'    => $number,
		'list'      => $list,
		'notices'   => $mail,
		'known'     => (bool) ( $list || $mail ),
		'say'       => implode( ' ', $say ),
	);
}

/**
 * Of the numbers missing from the folder, how many the case knows something of.
 *
 * @param int               $case_id The case.
 * @param array<int|string> $missing The missing numbers.
 * @return array{with_list_entry: int, with_email_notice: int, with_attachment: int, known: array<int|string>}
 */
function lexbunker_missing_known( int $case_id, array $missing ): array {
	$notices = $missing ? lexbunker_missing_notices( $case_id ) : array();
	$list    = $missing ? lexbunker_court_list( $case_id ) : array();
	$known   = array();
	$by_list = 0;
	$by_mail = 0;
	$by_copy = 0;
	foreach ( $missing as $number ) {
		$by_list += isset( $list[ $number ] ) ? 1 : 0;
		$sources  = array_column( $notices[ $number ] ?? array(), 'source' );
		$by_mail += in_array( 'email', $sources, true ) ? 1 : 0;
		$by_copy += in_array( 'attachment', $sources, true ) ? 1 : 0;
		if ( isset( $list[ $number ] ) || isset( $notices[ $number ] ) ) {
			$known[] = $number;
		}
	}
	return array(
		'with_list_entry'   => $by_list,
		'with_email_notice' => $by_mail,
		'with_attachment'   => $by_copy,
		'known'             => $known,
	);
}
