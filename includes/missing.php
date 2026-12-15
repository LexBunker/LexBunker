<?php
/**
 * What a case knows of a paper it does not hold.
 *
 * A document number can be missing from the folder and still be named by the
 * court's Document List (includes/list.php) or by a message in the case's
 * mail that gives it as "Document Number: N". Both are reported as what they
 * are, with their source, and never as the paper itself. A message counts
 * only when it names the number on a line of its own with that label; its
 * other facts are taken only from lines with their own labels.
 *
 * @package LexBunker
 */

defined( 'ABSPATH' ) || exit;

/** What a person is told about how to get a paper the folder lacks. */
const LEXBUNKER_MISSING_HOW = 'The paper itself is not here: download it from the court and add it to the folder.';

/**
 * The messages of a case that name document numbers, by number.
 *
 * @param int $case_id The case.
 * @return array<int|string, list<array{source: string, file: string, date: string, subject: string, from: string, title: string, motion: string, relief: string, return_date: string}>>
 */
function lexbunker_missing_notices( int $case_id ): array {
	$found = array();
	foreach ( lexbunker_mail_case_index( $case_id ) as $row ) {
		$text = (string) ( lexbunker_page( $row['id'], 1 )['body'] ?? '' );
		if ( ! preg_match_all( '/^[ \t>]*Document[ \t]+(?:Number|No\.?|#)[ \t]*[:#][ \t]*(\d+(?:-\d+)?)[ \t]*$/mi', $text, $named ) ) {
			continue;
		}
		$numbers = array_unique( array_filter( array_map( 'lexbunker_number_from', $named[1] ), static fn ( $n ): bool => null !== $n ) );
		$field   = static function ( string $label ) use ( $text ): string {
			return preg_match( '/^[ \t>]*(?:' . $label . ')[ \t]*:[ \t]*(.+?)[ \t]*$/mi', $text, $m ) ? $m[1] : '';
		};
		$from    = (array) ( $row['from'] ?? array() );
		foreach ( $numbers as $number ) {
			// Its own facts are given only when the message names one document: with several, a line cannot be told to belong to one.
			$one                = 1 === count( $numbers );
			$found[ $number ][] = array(
				'source'      => 'email',
				'file'        => $row['file'],
				'date'        => $row['date'],
				'subject'     => $row['subject'],
				'from'        => trim( ( $from['name'] ?? '' ) . ' <' . ( $from['address'] ?? '' ) . '>' ),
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
 * @return array{with_list_entry: int, with_email_notice: int, known: array<int|string>}
 */
function lexbunker_missing_known( int $case_id, array $missing ): array {
	$notices = $missing ? lexbunker_missing_notices( $case_id ) : array();
	$list    = $missing ? lexbunker_court_list( $case_id ) : array();
	$known   = array();
	$by_list = 0;
	$by_mail = 0;
	foreach ( $missing as $number ) {
		$by_list += isset( $list[ $number ] ) ? 1 : 0;
		$by_mail += isset( $notices[ $number ] ) ? 1 : 0;
		if ( isset( $list[ $number ] ) || isset( $notices[ $number ] ) ) {
			$known[] = $number;
		}
	}
	return array(
		'with_list_entry'   => $by_list,
		'with_email_notice' => $by_mail,
		'known'             => $known,
	);
}
