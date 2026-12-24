<?php
/**
 * The scorecard's checks of the orders tool (includes/orders.php), required
 * by bin/scorecard.php after the command line's checks: `$check` and `$rows`
 * are its. The cases are their own, made here from invented papers and
 * invented rows of the court's Document List, and gone when the checks end.
 *
 * @package LexBunker
 */

/**
 * Makes a case of invented papers and, when given, a Document List, and
 * lays the list over the papers as the import does.
 *
 * @param string $name   The case's name.
 * @param string $court  `nyscef` or `pacer`.
 * @param array  $papers Each a list of number, title and day filed ('' for none).
 * @param array  $rows   The Document List's rows by number, each title, filed, motion, filer and status; none for a case without one.
 * @return int The case.
 */
function scorecard_orders_case( string $name, string $court, array $papers, array $rows = array() ): int {
	$term = wp_insert_term( $name, LEXBUNKER_CASE );
	$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
	if ( ! $id ) {
		return 0;
	}
	update_term_meta( $id, 'court', $court );
	update_term_meta( $id, 'number', 'I2099000123' );
	foreach ( $papers as [ $number, $title, $filed ] ) {
		$paper = wp_insert_post(
			array(
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		wp_set_object_terms( $paper, $id, LEXBUNKER_CASE );
		update_post_meta( $paper, '_lexbunker_number', $number );
		update_post_meta( $paper, '_lexbunker_filed', $filed );
	}
	if ( $rows ) {
		$list = wp_insert_post(
			array(
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => 'Document List',
			)
		);
		wp_set_object_terms( $list, $id, LEXBUNKER_CASE );
		$full = array_map( static fn ( array $row ): array => $row + array( 'note' => '' ), $rows );
		update_post_meta( $list, '_lexbunker_list', $full );
		lexbunker_apply_court_list( $id );
	}
	return $id;
}

// A row of the Document List: its type, the day it was received, its motion (0 for none), the filer and the status.
$orders_row = static fn ( string $title, string $filed, int|string $motion, string $status = 'Processed', string $filer = 'Roe, Jane' ): array => array(
	'title'  => $title,
	'filed'  => $filed,
	'motion' => $motion,
	'filer'  => $filer,
	'status' => $status,
);

// Held papers carry the download's title; where the list names the number, the import gives them the list's type instead.
$orders_list_case = scorecard_orders_case(
	'Roe v. Roe (orders)',
	'nyscef',
	array(
		array( 1, 'NOTICE OF MOTION', '2099-04-01' ),
		array( 5, 'DECISION + ORDER ON MOTION', '2099-05-20' ),
		// The same order downloaded twice is one order.
		array( 5, 'DECISION + ORDER ON MOTION', '2099-05-20' ),
		array( 7, 'NOTICE OF ENTRY', '2099-05-27' ),
		array( 9, 'AFFIDAVIT OF SERVICE', '2099-05-26' ),
		array( 10, 'AFFIDAVIT OF SERVICE', '2099-05-29' ),
		array( 11, 'ORDER', '2099-06-01' ),
		array( 12, 'ORDER', '2099-06-10' ),
		array( 13, 'NOTICE OF ENTRY', '2099-06-15' ),
		array( 14, 'NOTICE OF ENTRY', '2099-06-20' ),
		array( 15, 'ORDER', '2099-06-25' ),
		array( 16, 'ORDER TO SHOW CAUSE', '2099-07-01' ),
		array( 17, 'PROPOSED ORDER', '2099-07-02' ),
		array( 18, 'NOTICE OF ENTRY', '2099-07-03' ),
		array( 20, 'NOTICE OF ENTRY', '2099-07-12' ),
		array( 21, 'NOTICE OF ENTRY', '' ),
		array( 22, 'ORDER', '2099-07-20' ),
		array( 23, 'ORDER', '' ),
		array( 24, 'NOTICE OF ENTRY', '2099-08-01' ),
		array( 25, 'NOTICE OF ENTRY', '2099-08-01' ),
		array( 26, 'NOTICE OF ENTRY', '2099-08-02' ),
		array( 27, 'NOTICE OF ENTRY', '2099-08-01' ),
		array( 28, 'ORDER', '2099-08-02' ),
		array( 29, 'NOTICE OF ENTRY', '2099-08-01' ),
		// Past the list's reach the download's name is all there is, and it gives no motion.
		array( 30, 'NOTICE OF ENTRY', '2099-08-03' ),
	),
	array(
		1  => $orders_row( 'NOTICE OF MOTION', '2099-04-01', 1 ),
		5  => $orders_row( 'DECISION + ORDER ON MOTION', '2099-05-20', 1, 'Processed', 'court user' ),
		7  => $orders_row( 'NOTICE OF ENTRY', '2099-05-27', 1, 'Processed', 'Public, John Q' ),
		// The folder lacks 8, so it is known from the list alone.
		8  => $orders_row( 'AFFIRMATION/AFFIDAVIT OF SERVICE', '2099-05-28', 1 ),
		// Service received before the notice is not after it.
		9  => $orders_row( 'AFFIDAVIT OF SERVICE', '2099-05-26', 1 ),
		// Service under no motion is not in the answer.
		10 => $orders_row( 'AFFIDAVIT OF SERVICE', '2099-05-29', 0 ),
		// Two orders under motion 2 before its notice: the notice is untied.
		11 => $orders_row( 'ORDER', '2099-06-01', 2 ),
		12 => $orders_row( 'ORDER', '2099-06-10', 2 ),
		13 => $orders_row( 'NOTICE OF ENTRY', '2099-06-15', 2 ),
		// The notice is filed before the motion's only order: untied.
		14 => $orders_row( 'NOTICE OF ENTRY', '2099-06-20', 3 ),
		15 => $orders_row( 'ORDER', '2099-06-25', 3 ),
		// An order to show cause and a proposed order are not orders, so motion 4's notice has none to be tied to.
		16 => $orders_row( 'ORDER TO SHOW CAUSE', '2099-07-01', 4 ),
		17 => $orders_row( 'PROPOSED ORDER', '2099-07-02', 4 ),
		18 => $orders_row( 'NOTICE OF ENTRY', '2099-07-03', 4 ),
		// An order the folder lacks, tied to a notice it holds.
		19 => $orders_row( 'ORDER', '2099-07-10', 5 ),
		20 => $orders_row( 'NOTICE OF ENTRY', '2099-07-12', 5 ),
		// A notice with no day cannot be put after an order.
		21 => $orders_row( 'NOTICE OF ENTRY', '', 6 ),
		22 => $orders_row( 'ORDER', '2099-07-20', 6 ),
		// An order with no day under the notice's motion leaves unknown which came first.
		23 => $orders_row( 'ORDER', '', 7 ),
		24 => $orders_row( 'NOTICE OF ENTRY', '2099-08-01', 7 ),
		// A row with an empty type names no paper, whatever the download's name says.
		25 => $orders_row( '', '2099-08-01', 1 ),
		// A filing the court sent back is left out.
		26 => $orders_row( 'NOTICE OF ENTRY', '2099-08-02', 1, 'Returned For Correction' ),
		// None written, like 0 below, is no motion.
		27 => $orders_row( 'NOTICE OF ENTRY', '2099-08-01', '' ),
		// An order no notice names.
		28 => $orders_row( 'ORDER', '2099-08-02', 8 ),
		29 => $orders_row( 'NOTICE OF ENTRY', '2099-08-01', 0 ),
	)
);
$orders_folder_case  = scorecard_orders_case(
	'Roe v. Roe (orders, no list)',
	'nyscef',
	array(
		array( 1, 'SUMMONS WITH NOTICE', '2099-02-01' ),
		array( 3, 'ORDER', '2099-03-01' ),
		// The title the import takes from the court's download name.
		array( 4, lexbunker_read_name( '4_I2099000123_Jane_Q_Roe_v_Richard_Roe_NOTICE_OF_ENTRY_4.pdf' )['title'] ?? '', '2099-03-05' ),
		array( 6, 'DECISION + ORDER ON MOTION', '2099-04-01' ),
	)
);
$orders_federal_case = scorecard_orders_case(
	'Roe v. Roe (orders, federal)',
	'pacer',
	array(
		array( 1, 'COMPLAINT', '2099-01-10' ),
		array( 5, 'ORDER granting 3 Motion to Extend Time', '2099-02-10' ),
		array( 6, 'NOTICE OF ENTRY', '2099-02-12' ),
	)
);
$orders_empty_case   = scorecard_orders_case( 'Roe v. Roe (orders, empty)', 'nyscef', array() );
$orders_quiet_case   = scorecard_orders_case(
	'Roe v. Roe (orders, no notices)',
	'nyscef',
	array(
		array( 2, 'ORDER', '2099-03-01' ),
		array( 3, 'AFFIDAVIT OF SERVICE', '2099-03-02' ),
	),
	array(
		2 => $orders_row( 'ORDER', '2099-03-01', 1 ),
		3 => $orders_row( 'AFFIDAVIT OF SERVICE', '2099-03-02', 1 ),
	)
);
$orders_run          = static fn ( string $name ) => wp_get_ability( 'lexbunker/orders' )->execute( array( 'case' => $name ) );
$orders_numbers      = static fn ( array $rows ): array => array_column( $rows, 'number' );

$check(
	'orders-tied',
	'Tools',
	'The orders tool lists each order oldest first and ties a notice of entry to an order only by the court\'s list: under one motion number with exactly one order filed on or before it, a list-only order or service paper shown as not in the folder; the service listed after a notice is only what the list puts under its motion on or after its day',
	static function () use ( $orders_list_case, $orders_run, $orders_numbers ) {
		if ( ! $orders_list_case ) {
			return 'The case could not be made.';
		}
		$answer = $orders_run( 'Roe v. Roe (orders)' );
		if ( is_wp_error( $answer ) ) {
			return $answer->get_error_message();
		}
		$orders = array_column( $answer['orders'], 'order' );
		// 16 and 17 are an order to show cause and a proposed order; 23 has no day and comes last.
		if ( array( 5, 11, 12, 15, 19, 22, 28, 23 ) !== $orders_numbers( $orders ) ) {
			return 'The orders are numbers ' . implode( ', ', $orders_numbers( $orders ) ) . '.';
		}
		$first = $answer['orders'][0];
		$tied  = $first['notices'][0] ?? array();
		if ( 1 !== count( $first['notices'] ) || 7 !== ( $tied['number'] ?? null ) || 'motion' !== ( $tied['tied_by'] ?? '' ) || 'Public, John Q' !== $tied['filer'] || true !== $tied['in_folder'] || 'NYSCEF Doc. No. 7' !== $tied['cite'] ) {
			return 'Order 5 has ' . wp_json_encode( $first['notices'] );
		}
		$service = $tied['service_after'];
		if ( array( 8 ) !== $orders_numbers( $service ) || false !== $service[0]['in_folder'] || '' !== $service[0]['cite'] || '2099-05-28' !== $service[0]['received'] || ! str_contains( $service[0]['say'], 'Document List' ) ) {
			return 'Service after notice 7 is ' . wp_json_encode( $service );
		}
		$listed = $answer['orders'][4];
		if ( false !== $listed['order']['in_folder'] || array( 20 ) !== $orders_numbers( $listed['notices'] ) || 'motion' !== $listed['notices'][0]['tied_by'] ) {
			return 'The order the folder lacks is listed as ' . wp_json_encode( $listed );
		}
		foreach ( array( 1, 2, 3, 5, 6, 7 ) as $at ) {
			if ( array() !== $answer['orders'][ $at ]['notices'] ) {
				return 'Order ' . $answer['orders'][ $at ]['order']['number'] . ' has notices: ' . wp_json_encode( $answer['orders'][ $at ]['notices'] );
			}
		}
		$said = (string) wp_json_encode( $answer );
		foreach ( array( 'deadline', 'timely', 'valid', 'defective', 'time has started', '"served"' ) as $word ) {
			if ( false !== stripos( $said, $word ) ) {
				return "The answer says \"{$word}\".";
			}
		}
		return true;
	}
);

$check(
	'orders-untied',
	'Tools',
	'A notice of entry the court\'s list cannot tie to exactly one order is listed untied with its motion: under a motion with two orders, filed before the motion\'s only order, under a motion with only an order to show cause and a proposed order, with no day, beside an order with no day, under motion 0 or none, or past the list\'s reach; a row with an empty type, a filing sent back for correction and service under no motion are not in the answer',
	static function () use ( $orders_list_case, $orders_run, $orders_numbers ) {
		$answer = $orders_list_case ? $orders_run( 'Roe v. Roe (orders)' ) : null;
		if ( ! is_array( $answer ) ) {
			return 'The case could not be made.';
		}
		$untied = $answer['untied'];
		if ( array( 13, 14, 18, 24, 27, 29, 30, 21 ) !== $orders_numbers( $untied ) ) {
			return 'The untied notices are numbers ' . implode( ', ', $orders_numbers( $untied ) ) . '.';
		}
		if ( array( 2, 3, 4, 7, null, null, null, 6 ) !== array_column( $untied, 'motion' ) || array_filter( array_column( $untied, 'tied_by' ) ) ) {
			return 'The untied notices are ' . wp_json_encode( $untied );
		}
		$every = array();
		array_walk_recursive(
			$answer,
			static function ( $value, $key ) use ( &$every ): void {
				if ( 'number' === $key ) {
					$every[] = $value;
				}
			}
		);
		$out = array_intersect( array( 9, 10, 16, 17, 25, 26 ), $every );
		return $out ? 'The answer holds numbers ' . implode( ', ', $out ) . '.' : true;
	}
);

$check(
	'orders-looked-in',
	'Tools',
	'The orders tool says what an order with no notice of entry rests on: how far the court\'s list runs and the latest day it gives, or, without the list, how many numbers the folder lacks below its highest and that the Document List added to the folder is what ties notices; without the list every notice is untied; a case with orders and no notice, and an empty case, answer with no notices and say what was looked in; a federal case lists its orders with notices null',
	static function () use ( $orders_list_case, $orders_folder_case, $orders_federal_case, $orders_empty_case, $orders_quiet_case, $orders_run, $orders_numbers ) {
		if ( ! $orders_list_case || ! $orders_folder_case || ! $orders_federal_case || ! $orders_empty_case || ! $orders_quiet_case ) {
			return 'The cases could not be made.';
		}
		$list = $orders_run( 'Roe v. Roe (orders)' )['looked_in'];
		if ( 'list' !== $list['source'] || 29 !== $list['runs_to'] || '2099-08-02' !== $list['received'] || ! str_starts_with( $list['say'], 'The court\'s Document List runs to NYSCEF Doc. No. 29, the latest received 2099-08-02, and knows nothing filed after it' ) || ! str_contains( $list['say'], 'untied may still be for it' ) ) {
			return 'With the list it says ' . wp_json_encode( $list );
		}
		$folder = $orders_run( 'Roe v. Roe (orders, no list)' );
		$seen   = $folder['looked_in'];
		if ( array( 3, 6 ) !== $orders_numbers( array_column( $folder['orders'], 'order' ) ) || array( array(), array() ) !== array_column( $folder['orders'], 'notices' ) || array( 4 ) !== $orders_numbers( $folder['untied'] ) ) {
			return 'Without the list it answers ' . substr( (string) wp_json_encode( $folder ), 0, 300 );
		}
		if ( 'folder' !== $seen['source'] || 2 !== $seen['missing'] || 6 !== $seen['highest'] || ! str_contains( $seen['say'], 'lacks 2 document numbers below its highest, NYSCEF Doc. No. 6' ) || ! str_contains( $seen['say'], 'Document List' ) || ! str_contains( $seen['say'], 'read the folder again' ) ) {
			return 'Without the list it says ' . wp_json_encode( $seen );
		}
		$quiet = $orders_run( 'Roe v. Roe (orders, no notices)' );
		if ( array( 2 ) !== $orders_numbers( array_column( $quiet['orders'], 'order' ) ) || array() !== $quiet['orders'][0]['notices'] || array() !== $quiet['untied'] || 'list' !== $quiet['looked_in']['source'] ) {
			return 'A case with an order and no notice answers ' . wp_json_encode( $quiet );
		}
		$empty = $orders_run( 'Roe v. Roe (orders, empty)' );
		if ( array() !== $empty['orders'] || array() !== $empty['untied'] || 0 !== $empty['looked_in']['highest'] || ! str_contains( $empty['looked_in']['say'], 'holds no numbered paper' ) || false !== $empty['more'] ) {
			return 'An empty case answers ' . wp_json_encode( $empty );
		}
		$federal = $orders_run( 'Roe v. Roe (orders, federal)' );
		if ( array( 5 ) !== $orders_numbers( array_column( $federal['orders'], 'order' ) ) || null !== $federal['orders'][0]['notices'] || null !== $federal['untied'] || 'federal' !== $federal['looked_in']['source'] || ! str_contains( $federal['looked_in']['say'], 'federal docket' ) ) {
			return 'A federal case answers ' . wp_json_encode( $federal );
		}
		return true;
	}
);

$check(
	'cli-orders',
	'Command line',
	'wp lexbunker orders prints each order with its notices of entry, the service after them and the untied notices, says what an order with none rests on, and as JSON is the tool\'s own answer; the reads log gets its line',
	static function () use ( $wp, $rows, $orders_list_case, $orders_run ) {
		if ( ! $orders_list_case ) {
			return 'The case could not be made.';
		}
		$card = explode( "\n", trim( $wp( 'orders "Roe v. Roe (orders)"' )->stdout ) );
		foreach ( array(
			'NYSCEF Doc. No. 5, DECISION + ORDER ON MOTION, filed 2099-05-20',
			'  Notice of entry: NYSCEF Doc. No. 7, NOTICE OF ENTRY, filed 2099-05-27 by Public, John Q (tied by motion 1)',
			'    Service under motion 1 after it: Doc. No. 8 (not in the folder; on the court\'s Document List), AFFIRMATION/AFFIDAVIT OF SERVICE, received 2099-05-28',
			'NYSCEF Doc. No. 11, ORDER, filed 2099-06-01',
			'  Notice of entry: none tied to it.',
			'Doc. No. 19 (not in the folder; on the court\'s Document List), ORDER, received 2099-07-10',
			'Notices of entry not tied to one order:',
			'  NYSCEF Doc. No. 13, NOTICE OF ENTRY, filed 2099-06-15 by Roe, Jane, under motion 2',
			'NYSCEF Doc. No. 23, ORDER',
		) as $line ) {
			if ( ! in_array( $line, $card, true ) ) {
				return "The card lacks \"{$line}\": " . implode( ' / ', array_slice( $card, 0, 8 ) );
			}
		}
		if ( ! str_starts_with( (string) end( $card ), 'The court\'s Document List runs to NYSCEF Doc. No. 29' ) ) {
			return 'The card ends: ' . end( $card );
		}
		$answer = $orders_run( 'Roe v. Roe (orders)' );
		$raw    = $rows( 'orders "Roe v. Roe (orders)" --format=json' );
		if ( $raw !== $answer ) {
			return 'As JSON it is not the answer of the orders tool: ' . substr( (string) wp_json_encode( $raw ), 0, 200 );
		}
		$line = lexbunker_read_line( 'orders', array( 'case' => 'Roe v. Roe (orders)' ), $answer );
		return 'listed the orders and their notices of entry' === ( $line['said'] ?? '' ) && $orders_list_case === $line['case_id'] ? true : 'The reads log line is ' . wp_json_encode( $line );
	}
);

foreach ( array( $orders_list_case, $orders_folder_case, $orders_federal_case, $orders_empty_case, $orders_quiet_case ) as $orders_made ) {
	if ( $orders_made ) {
		lexbunker_forget_case( $orders_made );
	}
}
