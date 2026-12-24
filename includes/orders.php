<?php
/**
 * The orders tool: each order of the court, oldest first, with the notices
 * of entry the court's own list ties to it and the papers of service listed
 * after each notice.
 *
 * It reads only what the court gave: a paper's title, document number, day
 * and motion as the import kept them, and the court's Document List
 * (includes/list.php). No paper's words are read. A notice is tied to an
 * order only when the list puts both under one motion number and that
 * motion has exactly one order filed on or before the notice; anything less
 * certain is listed untied. It says no deadline and judges no paper: the
 * days filed are the only days it gives.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Orders the tool answers with at most; untied notices, the notices of one order and the papers of service after one notice are each cut at as many. */
const LEXBUNKER_ORDERS_LIMIT = 200;

/** NYSCEF's document type for a notice of entry, matched as the first whole words of a paper's type. */
const LEXBUNKER_NOTICE_OF_ENTRY_TYPES = array( 'NOTICE OF ENTRY' );

/** NYSCEF's document types for proof of service, matched as the first whole words of a type on the court's list. */
const LEXBUNKER_SERVICE_TYPES = array( 'AFFIDAVIT OF SERVICE', 'AFFIRMATION OF SERVICE', 'AFFIRMATION/AFFIDAVIT OF SERVICE' );

/** The status the court's list gives a filing it sent back, which the tool leaves out as a notice or as service. */
const LEXBUNKER_ORDERS_RETURNED = 'Returned For Correction';

/** Runs of space in a type, read as one space. */
const LEXBUNKER_ORDERS_SPACES = '/\s+/';

/** Where a paper the folder lacks is known from. */
const LEXBUNKER_ORDERS_FROM_LIST = 'the court\'s Document List';

/**
 * The tool, by ability name, for lexbunker_tools() to offer with the rest.
 *
 * @param array $case The `case` property every tool takes.
 * @return array<string, array>
 */
function lexbunker_order_tools( array $case ): array {
	return array(
		'lexbunker/orders' => array(
			'label'            => __( 'Orders', 'lexbunker' ),
			'description'      => 'Each decision, order and judgment of the court, oldest first, with the notices of entry tied to it and, for each notice, the affidavits and affirmations of service the court\'s Document List puts under the same motion number and received on or after the notice. A notice is tied to an order (`tied_by`: `motion`) only when the court\'s Document List puts the notice under a motion number and exactly one order under that motion was filed on or before the notice; every other notice of entry is in `untied`. The tool does not know what a paper of service served: `service_after` is only what the list puts under the motion after the notice. No paper\'s words are read: what a paper is comes from the type the court\'s list gives it, or, for a paper the list does not name, from the name of the court\'s download. A paper the list names that the folder lacks is listed from the list and marked not in the folder. `looked_in` says what an order with no notice rests on: the court\'s list and how far it runs, or only the folder and how many numbers it lacks. It gives the days filed and nothing else: no deadline, and no judgment of whether a notice or its service was proper. For a federal case it lists the orders alone, since notices of entry are not read from a federal docket.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'case' => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_orders',
		),
	);
}

/**
 * The court's orders with their notices of entry, from what the case holds.
 *
 * The answer holds `orders`, at most LEXBUNKER_ORDERS_LIMIT, oldest first
 * (an order with no day last), each with `order`, the paper, and `notices`,
 * the notices of entry tied to it, each a paper with `tied_by` (`motion`)
 * and `service_after`, the affidavits and affirmations of service the
 * court's list puts under the notice's motion number and received on or
 * after its day, which says nothing of what each one served; `untied`, the
 * notices of entry that could not be tied to exactly one order, each with
 * its `motion` when it has one and its `service_after`; `looked_in`, what an
 * order with no notice rests on: `source` `list` with `runs_to`, the highest
 * number on the court's list, and `received`, the latest day it gives, or
 * `folder` with `missing`, how many document numbers below the folder's
 * highest it lacks, and `highest`, each with `say`, a sentence saying the
 * same; and `more`, true when there were more orders, untied notices, notices
 * of one order or papers of service after one notice than were returned,
 * each list being cut at the same limit. A paper in the folder is as lexbunker_tool_row() gives it,
 * with `filer` and `in_folder` true; one the list names that the folder
 * lacks has an empty `cite`, `received` in place of `filed`, `in_folder`
 * false, `source`, and `say`. In a federal case `notices` and `untied` are
 * null and `looked_in` has `source` `federal`.
 *
 * @param mixed $input The tool's input: `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_orders( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$listed  = lexbunker_court_list( $case['id'] );
	$entries = lexbunker_order_entries( lexbunker_papers( $case['id'] ), $listed );
	$orders  = array_values( array_filter( $entries, static fn ( array $entry ): bool => lexbunker_is_order( $entry['title'] ) ) );
	$federal = 'pacer' === $case['court'];
	$notices = array();
	$untied  = array();
	if ( ! $federal ) {
		$kept     = static fn ( array $entry ): bool => LEXBUNKER_ORDERS_RETURNED !== $entry['status'];
		$service  = array_filter( $entries, static fn ( array $entry ): bool => $kept( $entry ) && null !== $entry['motion'] && lexbunker_type_begins( $entry['title'], LEXBUNKER_SERVICE_TYPES ) );
		$entered  = array_filter( $entries, static fn ( array $entry ): bool => $kept( $entry ) && lexbunker_type_begins( $entry['title'], LEXBUNKER_NOTICE_OF_ENTRY_TYPES ) );
		$by_order = array();
		// Rows are made only for what is returned, and each list inside one is cut at the same limit, so a case of any size answers in bounded room.
		$shown = array_fill_keys( array_map( 'strval', array_column( array_slice( $orders, 0, LEXBUNKER_ORDERS_LIMIT ), 'number' ) ), true );
		$cut   = false;
		$row   = static function ( array $notice ) use ( $case, $service, &$cut ): array {
			$after = lexbunker_service_after( $case, $notice, $service );
			$cut   = $cut || count( $after ) > LEXBUNKER_ORDERS_LIMIT;
			return lexbunker_order_row( $case, $notice ) + array( 'service_after' => array_slice( $after, 0, LEXBUNKER_ORDERS_LIMIT ) );
		};
		foreach ( $entered as $notice ) {
			$order = lexbunker_notice_order( $notice, $orders );
			if ( null === $order ) {
				// Past the limit a notice is only counted, for `more`.
				$untied[] = count( $untied ) < LEXBUNKER_ORDERS_LIMIT ? $row( $notice ) : array();
				continue;
			}
			$tied = count( $by_order[ (string) $order ] ?? array() );
			if ( ! isset( $shown[ (string) $order ] ) ) {
				continue;
			}
			if ( $tied >= LEXBUNKER_ORDERS_LIMIT ) {
				$cut = true;
				continue;
			}
			$by_order[ (string) $order ][] = array( 'tied_by' => 'motion' ) + $row( $notice );
		}
	}
	$answer              = array(
		'orders' => array_map(
			static fn ( array $order ): array => array(
				'order'   => lexbunker_order_row( $case, $order ),
				'notices' => $federal ? null : ( $by_order[ (string) $order['number'] ] ?? array() ),
			),
			array_slice( $orders, 0, LEXBUNKER_ORDERS_LIMIT )
		),
		'untied' => $federal ? null : array_slice( $untied, 0, LEXBUNKER_ORDERS_LIMIT ),
	);
	$answer['looked_in'] = lexbunker_orders_looked_in( $case, $entries, $listed );
	$answer['more']      = count( $orders ) > LEXBUNKER_ORDERS_LIMIT || count( $untied ) > LEXBUNKER_ORDERS_LIMIT || ( $cut ?? false );
	return $answer;
}

/**
 * Each document number of a case, once, oldest first: what the court called
 * it, the day it was filed and the motion it is under, from the paper in
 * the folder and the court's list.
 *
 * Where the list names a number, its type is the title, even an empty one
 * (a placeholder row names no paper), and its motion is the motion; the
 * title of the download's name is taken only for a number the list does not
 * name. The day is the paper's own (its stamp, or the day the list gives),
 * or for a number the folder lacks the day the list gives. A number the
 * folder holds twice is one number, the first copy standing for it.
 *
 * @param array $papers The case's papers, as lexbunker_papers() gives them.
 * @param array $listed   The court's list, as lexbunker_court_list() gives it.
 * @return list<array{number: int|string, title: string, day: string, motion: int|null, status: string, filer: string, paper: array|null, list: array|null}>
 */
function lexbunker_order_entries( array $papers, array $listed ): array {
	$motion  = static fn ( mixed $said ): ?int => (int) $said > 0 ? (int) $said : null;
	$entries = array();
	foreach ( $papers as $paper ) {
		if ( null === $paper['number'] || $paper['mail'] || isset( $entries[ (string) $paper['number'] ] ) ) {
			continue;
		}
		$row = is_int( $paper['number'] ) ? ( $listed[ $paper['number'] ] ?? null ) : null;

		$entries[ (string) $paper['number'] ] = array(
			'number' => $paper['number'],
			'title'  => (string) ( $row ? ( $row['title'] ?? '' ) : $paper['title'] ),
			'day'    => (string) $paper['filed'],
			// The motion is the current list's alone: one a paper kept from a list since removed ties nothing.
			'motion' => $motion( $row['motion'] ?? 0 ),
			'status' => (string) ( $row['status'] ?? '' ),
			'filer'  => (string) ( $row ? ( $row['filer'] ?? '' ) : $paper['filer'] ),
			'paper'  => $paper,
			'list'   => $row,
		);
	}
	foreach ( $listed as $number => $row ) {
		if ( isset( $entries[ (string) $number ] ) || '' === (string) ( $row['title'] ?? '' ) ) {
			continue;
		}
		$entries[ (string) $number ] = array(
			'number' => (int) $number,
			'title'  => (string) $row['title'],
			'day'    => (string) ( $row['filed'] ?? '' ),
			'motion' => $motion( $row['motion'] ?? 0 ),
			'status' => (string) ( $row['status'] ?? '' ),
			'filer'  => (string) ( $row['filer'] ?? '' ),
			'paper'  => null,
			'list'   => $row,
		);
	}
	$entries = array_values( $entries );
	$place   = static fn ( array $entry ): array => array( '' === $entry['day'] ? 1 : 0, $entry['day'], lexbunker_number_parts( $entry['number'] ) );
	usort( $entries, static fn ( array $a, array $b ): int => $place( $a ) <=> $place( $b ) );
	return $entries;
}

/**
 * Whether a court's type begins with one of the given types, as whole words:
 * "NOTICE OF ENTRY" begins "NOTICE OF ENTRY (AMENDED)" and not "NOTICE OF
 * ENTRYWAY".
 *
 * @param string   $title The type, as the court's list or the download's name gives it.
 * @param string[] $types The types, in capitals.
 */
function lexbunker_type_begins( string $title, array $types ): bool {
	$title = strtoupper( trim( (string) preg_replace( LEXBUNKER_ORDERS_SPACES, ' ', $title ) ) );
	foreach ( $types as $type ) {
		$rest = substr( $title, strlen( $type ) );
		if ( str_starts_with( $title, $type ) && ( '' === $rest || ! ctype_alnum( $rest[0] ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The document number of the one order a notice of entry is tied to, or
 * null: the notice must have a day and a motion number, and of the orders
 * under that motion exactly one was filed on or before the notice. An
 * order under the motion with no day leaves it unknown which came first, so
 * the notice is not tied.
 *
 * @param array $notice The notice, as lexbunker_order_entries() gives it.
 * @param array $orders The orders, as lexbunker_order_entries() gives them.
 * @return int|string|null
 */
function lexbunker_notice_order( array $notice, array $orders ): int|string|null {
	if ( null === $notice['motion'] || '' === $notice['day'] ) {
		return null;
	}
	$under = array_filter( $orders, static fn ( array $order ): bool => $order['motion'] === $notice['motion'] );
	if ( in_array( '', array_column( $under, 'day' ), true ) ) {
		return null;
	}
	$before = array_values( array_filter( $under, static fn ( array $order ): bool => $order['day'] <= $notice['day'] ) );
	return 1 === count( $before ) ? $before[0]['number'] : null;
}

/**
 * The papers of service the court's list puts under a notice's motion
 * number and received on or after the notice's day, as rows. A notice with
 * no motion or no day has none.
 *
 * @param array $case    The case, as lexbunker_case_row() gives it.
 * @param array $notice  The notice, as lexbunker_order_entries() gives it.
 * @param array $service The papers of service, each as lexbunker_order_entries() gives it.
 * @return list<array>
 */
function lexbunker_service_after( array $case, array $notice, array $service ): array {
	if ( null === $notice['motion'] || '' === $notice['day'] ) {
		return array();
	}
	$after = array_filter( $service, static fn ( array $paper ): bool => $paper['motion'] === $notice['motion'] && '' !== $paper['day'] && $paper['day'] >= $notice['day'] );
	// One past the limit is kept, so the caller can tell that some were left out.
	return array_map( static fn ( array $paper ): array => lexbunker_order_row( $case, $paper ), array_slice( array_values( $after ), 0, LEXBUNKER_ORDERS_LIMIT + 1 ) );
}

/**
 * A number as the answer lists it: a paper in the folder as
 * lexbunker_tool_row() gives it, with its `filer` and `in_folder` true; a
 * number the folder lacks as what the court's list says of it, never as
 * the paper itself.
 *
 * @param array $case  The case, as lexbunker_case_row() gives it.
 * @param array $entry The number, as lexbunker_order_entries() gives it.
 */
function lexbunker_order_row( array $case, array $entry ): array {
	if ( $entry['paper'] ) {
		// The motion is the entry's, the current list's alone, not one the paper kept from a list since removed.
		return array_merge(
			lexbunker_tool_row( $case, $entry['paper'] ),
			array(
				'motion'    => $entry['motion'],
				'filer'     => $entry['filer'],
				'in_folder' => true,
			)
		);
	}
	return array(
		'cite'      => '',
		'number'    => $entry['number'],
		'title'     => $entry['title'],
		'received'  => $entry['day'],
		'motion'    => $entry['motion'],
		'filer'     => $entry['filer'],
		'in_folder' => false,
		'source'    => LEXBUNKER_ORDERS_FROM_LIST,
		'say'       => sprintf( 'No paper numbered %s is in this case\'s folder; %s names it. %s', $entry['number'], LEXBUNKER_ORDERS_FROM_LIST, LEXBUNKER_MISSING_HOW ),
	);
}

/**
 * What an order with no notice of entry rests on: the court's list and how
 * far it runs, or the folder alone and the numbers it lacks.
 *
 * @param array $case    The case, as lexbunker_case_row() gives it.
 * @param array $entries Its numbers, as lexbunker_order_entries() gives them.
 * @param array $listed    The court's list, as lexbunker_court_list() gives it.
 * @return array{source: string, say: string, runs_to?: int, received?: string, missing?: int, highest?: int}
 */
function lexbunker_orders_looked_in( array $case, array $entries, array $listed ): array {
	if ( 'pacer' === $case['court'] ) {
		return array(
			'source' => 'federal',
			'say'    => 'Notices of entry are not read from a federal docket, so no order here has any listed.',
		);
	}
	if ( $listed ) {
		$runs_to = (int) max( array_keys( $listed ) );
		$days    = array_filter( array_map( 'strval', array_column( $listed, 'filed' ) ) );
		$latest  = $days ? max( $days ) : '';
		return array(
			'source'   => 'list',
			'runs_to'  => $runs_to,
			'received' => $latest,
			'say'      => sprintf( 'The court\'s Document List runs to %s%s and knows nothing filed after it. An order shown with no notice has none that the list ties to it and to no other order; a notice listed as untied may still be for it.', lexbunker_cite( $case['court'], $runs_to ), '' === $latest ? '' : ", the latest received {$latest}," ),
		);
	}
	$held    = array_filter( $entries, static fn ( array $entry ): bool => null !== $entry['paper'] );
	$numbers = array_map( static fn ( array $entry ): int => lexbunker_number_parts( $entry['number'] )[0], $held );
	$highest = $numbers ? max( $numbers ) : 0;
	$missing = $highest ? count( array_diff( range( 1, $highest ), array_filter( array_column( $held, 'number' ), 'is_int' ) ) ) : 0;
	$lacks   = 0 === $highest
		? 'The folder was all there was to look in, and it holds no numbered paper'
		: sprintf( 'The folder was all there was to look in, and it lacks %s below its highest, %s, and knows nothing past it', 1 === $missing ? 'one document number' : ( $missing ? "{$missing} document numbers" : 'no document number' ), lexbunker_cite( $case['court'], $highest ) );
	return array(
		'source'  => 'folder',
		'missing' => $missing,
		'highest' => $highest,
		'say'     => $lacks . '; only the court\'s Document List gives the motion numbers that tie a notice of entry to its order, so save it from NYSCEF as a PDF into the case\'s folder and read the folder again.',
	);
}
