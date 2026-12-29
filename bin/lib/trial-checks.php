<?php
/**
 * The scorecard's checks of the Trial set (includes/trial.php), required by
 * bin/scorecard.php after the kinds' checks: `$check`, `$wp` and `$rows` are
 * its, and scorecard_orders_case() and `$orders_row` are the orders checks'.
 * The cases are their own, made here from invented papers and invented rows
 * of the court's Document List, and gone when the checks end.
 *
 * @package LexBunker
 */

$trial_name = 'Roe v. Roe (trial)';
$trial_rows = array(
	3  => $orders_row( 'ORDER TO SHOW CAUSE', '2099-03-01', 1, 'Processed', 'Court User' ),
	4  => $orders_row( 'ORDER TO SHOW CAUSE ( PROPOSED )', '2099-03-02', 1 ),
	5  => $orders_row( 'DECISION + ORDER ON MOTION', '2099-05-20', 1, 'Processed', 'Court User' ),
	12 => $orders_row( 'STATEMENT OF NET WORTH', '2099-03-10', 0 ),
	20 => $orders_row( 'STATEMENT OF NET WORTH', '2099-04-01', 0, 'Processed', 'Public, John Q' ),
	31 => $orders_row( 'STATEMENT OF NET WORTH', '2099-08-01', 0 ),
	33 => $orders_row( 'STATEMENT OF NET WORTH', '2099-08-03', 0, 'Returned For Correction', 'Public, John Q' ),
	40 => $orders_row( 'TRIAL - EXHIBIT LIST', '2099-09-01', 0, 'Processed', 'Public, John Q' ),
	41 => $orders_row( 'NOTICE OF MOTION', '2099-09-02', 2 ),
	44 => $orders_row( 'ORDER', '2099-09-10', 2, 'Processed', 'Court User' ),
	48 => $orders_row( 'TRIAL/HEARING MINUTES', '2099-09-20', 0, 'Processed', 'Court User' ),
);
// The folder holds every number the list names but the minutes (48), and one order filed after the list was saved (50).
$trial_case = scorecard_orders_case(
	$trial_name,
	'nyscef',
	array_merge(
		array_map( static fn ( int $number, array $row ): array => array( $number, $row['title'], $row['filed'] ), array_diff( array_keys( $trial_rows ), array( 48 ) ), array_diff_key( $trial_rows, array( 48 => true ) ) ),
		array( array( 50, 'ORDER', '2099-10-01' ) )
	),
	$trial_rows
);
// A file the court gave no number, which its pages said is a transcript, and a PDF that came with a message.
$trial_loose = array();
foreach ( array(
	'Trial volume' => array( '_lexbunker_kind' => LEXBUNKER_KIND_TRANSCRIPT ),
	'Attachment'   => array( '_lexbunker_mail_of' => 1 ),
) as $trial_title => $trial_meta ) {
	$trial_loose[ $trial_title ] = wp_insert_post(
		array(
			'post_type'   => LEXBUNKER_PAPER,
			'post_status' => 'publish',
			'post_title'  => $trial_title,
			'meta_input'  => array( '_lexbunker_path' => "/cases/trial/{$trial_title}.pdf" ) + $trial_meta,
		)
	);
	wp_set_object_terms( $trial_loose[ $trial_title ], $trial_case, LEXBUNKER_CASE );
}
$trial_id  = static fn ( int $number ): int => (int) lexbunker_paper_by_number( $trial_case, $number )['id'];
$trial_run = static fn ( string $name ) => wp_get_ability( 'lexbunker/trial' )->execute( array( 'case' => $name ) );
// Each part of the set as the papers in it: by number, by file for a paper with none, and marked when the folder lacks it.
$trial_parts = static function ( $answer ): array {
	if ( ! is_array( $answer ) ) {
		return array( is_wp_error( $answer ) ? $answer->get_error_message() : 'no answer' );
	}
	$parts = array();
	foreach ( array( 'orders', 'net_worth', 'trial_papers', 'added', 'taken_out' ) as $part ) {
		$parts[ $part ] = array_map( static fn ( array $row ): string => ( $row['number'] ?? $row['cite'] ) . ( $row['in_folder'] ? '' : ' not in the folder' ) . ' ' . $row['from'], $answer[ $part ] ?? array() );
	}
	return $parts;
};

$check(
	'trial-tool',
	'Trial set',
	'The trial tool lists every order and order to show cause not marked proposed, every statement of net worth, the trial\'s own papers by kind (one the folder lacks from the court\'s list, a transcript told by its pages), each with why and where from; it says how far the list runs and that trial papers may lie past it, and never that anything is in the record or in evidence',
	static function () use ( $trial_case, $trial_name, $trial_run, $trial_parts ) {
		if ( ! $trial_case ) {
			return 'The case could not be made.';
		}
		$answer = $trial_run( $trial_name );
		$want   = array(
			'orders'       => array( '3 list', '5 list', '44 list' ),
			'net_worth'    => array( '20 list', '33 list', '12 list', '31 list' ),
			'trial_papers' => array( '40 list', '48 not in the folder list', 'Trial volume.pdf pages' ),
			'added'        => array(),
			'taken_out'    => array(),
		);
		if ( $want !== $trial_parts( $answer ) ) {
			return 'The set was ' . wp_json_encode( $trial_parts( $answer ) ) . '.';
		}
		$first = $answer['orders'][0];
		if ( 'NYSCEF Doc. No. 3' !== $first['cite'] || 'Its kind is order-to-show-cause, from the court\'s Document List.' !== $first['why'] || 'Its kind is transcript, told by its pages.' !== $answer['trial_papers'][2]['why'] ) {
			return 'An order to show cause and the transcript were listed as ' . wp_json_encode( array( $first, $answer['trial_papers'][2] ) ) . '.';
		}
		$looked = $answer['looked_in'];
		if ( array( 'list', 48, '2099-09-20', 1 ) !== array( $looked['source'], $looked['runs_to'], $looked['latest'], $looked['past'] ) || ! str_contains( $looked['say'], 'NYSCEF Doc. No. 48' ) || ! str_contains( $looked['say'], 'Trial papers may lie past it' ) || ! str_contains( $looked['say'], 'one paper numbered past it' ) ) {
			return 'How far the list runs was said as ' . wp_json_encode( $looked ) . '.';
		}
		// What the set will not say, in the tool's words to an agent and in its answer.
		$said = strtolower( wp_get_ability( 'lexbunker/trial' )->get_description() . wp_json_encode( $answer ) );
		foreach ( array( 'in the record', 'in evidence', 'into evidence' ) as $overstated ) {
			if ( str_contains( $said, $overstated ) ) {
				return "The tool says \"{$overstated}\".";
			}
		}
		// A list whose file has left the folder is no longer the folder's: the set then rests on the downloads' names alone.
		$lists = lexbunker_paper_ids( $trial_case, '_lexbunker_list' );
		array_map( static fn ( int $list ): bool => (bool) update_post_meta( $list, '_lexbunker_gone', true ), $lists );
		$bare = $trial_run( $trial_name );
		array_map( static fn ( int $list ): bool => delete_post_meta( $list, '_lexbunker_gone' ), $lists );
		return is_array( $bare ) && 'folder' === $bare['looked_in']['source'] && str_contains( $bare['looked_in']['say'], 'may be missing here' ) ? true : 'With no list the set rested on ' . wp_json_encode( is_array( $bare ) ? $bare['looked_in'] : $bare ) . '.';
	}
);

$check(
	'trial-net-worth',
	'Trial set',
	'Of each filer\'s statements of net worth the latest by filing day is told, the older are listed as superseded by it and not dropped, one the court sent back supersedes nothing, and two on one day leave which came later unknown',
	static function () use ( $trial_name, $trial_run, $trial_id ) {
		$standing = static function () use ( $trial_name, $trial_run ): array {
			$said = array();
			foreach ( $trial_run( $trial_name )['net_worth'] ?? array() as $row ) {
				$said[ $row['number'] ] = trim( $row['party'] . ' ' . $row['status'] . ' ' . implode( ', ', $row['superseded_by'] ?? array() ) );
			}
			return $said;
		};
		$said = $standing();
		$want = array(
			20 => 'Public, John Q latest',
			33 => 'Public, John Q returned',
			12 => 'Roe, Jane superseded NYSCEF Doc. No. 31',
			31 => 'Roe, Jane latest',
		);
		if ( $want !== $said ) {
			return 'The statements stood as ' . wp_json_encode( $said ) . '.';
		}
		// The latest taken out is still the latest filing: the older is not made the latest by it.
		lexbunker_set_paper_trial( $trial_id( 31 ), LEXBUNKER_TRIAL_OUT );
		$out = $trial_run( $trial_name );
		lexbunker_set_paper_trial( $trial_id( 31 ), LEXBUNKER_TRIAL_IN );
		$out_said = array(
			array_column( $out['net_worth'], 'status', 'number' ),
			array_column( $out['taken_out'], 'status', 'number' ),
		);
		if ( array( array( 20 => 'latest', 33 => 'returned', 12 => 'superseded' ), array( 31 => 'latest' ) ) !== $out_said ) {
			return 'With the latest taken out the statements stood as ' . wp_json_encode( $out_said ) . '.';
		}
		// Two on one day, by the stamps on their first pages: neither is said to be the later.
		update_post_meta( $trial_id( 12 ), '_lexbunker_filed', '2099-08-01' );
		$same = $standing();
		update_post_meta( $trial_id( 12 ), '_lexbunker_filed', '2099-03-10' );
		return array( 'Roe, Jane same_day', 'Roe, Jane same_day' ) === array( $same[12] ?? '', $same[31] ?? '' ) ? true : 'Two filed on one day stood as ' . wp_json_encode( $same ) . '.';
	}
);

$check(
	'trial-person',
	'Trial set',
	'A person can add any paper of the folder and take out any, an automatic member taken out stays out and is listed as taken out by a person when the list is read again, and a word that matches the paper\'s kind is not kept',
	static function () use ( $trial_case, $trial_name, $trial_run, $trial_parts, $trial_id ) {
		$added = lexbunker_set_paper_trial( $trial_id( 41 ), LEXBUNKER_TRIAL_IN );
		$out   = lexbunker_set_paper_trial( $trial_id( 44 ), LEXBUNKER_TRIAL_OUT );
		if ( is_wp_error( $added ) || is_wp_error( $out ) || array( true, 'person', false, 'person' ) !== array( $added['trial'], $added['trial_source'], $out['trial'], $out['trial_source'] ) ) {
			return 'Adding and taking out answered ' . wp_json_encode( array( $added, $out ) ) . '.';
		}
		lexbunker_apply_court_list( $trial_case );
		$answer = $trial_run( $trial_name );
		$parts  = $trial_parts( $answer );
		if ( array( '3 list', '5 list' ) !== $parts['orders'] || array( '41 person' ) !== $parts['added'] || array( '44 person' ) !== $parts['taken_out'] ) {
			return 'With one added and one taken out the set was ' . wp_json_encode( $parts ) . '.';
		}
		if ( 'Taken out by a person at the screen, which keeps it out, though its kind, order, would put it in.' !== $answer['taken_out'][0]['why'] || 'Added by a person at the screen.' !== $answer['added'][0]['why'] ) {
			return 'Why they were added and taken out was said as ' . wp_json_encode( array( $answer['added'][0]['why'], $answer['taken_out'][0]['why'] ) ) . '.';
		}
		// The screen's own list says the same of each paper.
		$rows = array_column( lexbunker_papers( $trial_case ), null, 'number' );
		$row  = static fn ( int $number ): string => wp_json_encode( array( $rows[ $number ]['trial'], $rows[ $number ]['trial_source'] ) );
		if ( array( '[true,"person"]', '[false,"person"]', '[true,"kind"]', '[false,""]' ) !== array( $row( 41 ), $row( 44 ), $row( 5 ), $row( 4 ) ) ) {
			return 'The papers\' rows said ' . implode( ', ', array( $row( 41 ), $row( 44 ), $row( 5 ), $row( 4 ) ) ) . '.';
		}
		// A paper added that its kind comes to put in is in by its kind, and added again once the kind no longer does.
		lexbunker_set_paper_kind( $trial_id( 41 ), 'order' );
		$agreed = $trial_parts( $trial_run( $trial_name ) );
		lexbunker_set_paper_kind( $trial_id( 41 ), LEXBUNKER_KIND_COURT );
		$again = $trial_parts( $trial_run( $trial_name ) );
		if ( array( '3 list', '5 list', '41 person' ) !== $agreed['orders'] || array() !== $agreed['added'] || array( '41 person' ) !== $again['added'] ) {
			return 'With its kind made an order the paper added was listed as ' . wp_json_encode( $agreed ) . ', and with the kind dropped as ' . wp_json_encode( $again ) . '.';
		}
		// The screen's search, kept to the Trial set, looks only in its papers.
		$found = static function ( bool $trial ) use ( $trial_case ): array {
			$request = new WP_REST_Request( 'GET', '/' . LEXBUNKER_REST . '/papers' );
			$request->set_query_params( array( 'case' => $trial_case, 'q' => 'ORDER' ) + ( $trial ? array( 'trial' => true ) : array() ) );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$numbers = array_column( rest_do_request( $request )->get_data()['titles'] ?? array(), 'number' );
			sort( $numbers );
			return $numbers;
		};
		if ( array( 3, 5 ) !== $found( true ) || array( 3, 4, 5, 44, 50 ) !== $found( false ) ) {
			return 'Searched for ORDER, the screen found ' . wp_json_encode( $found( true ) ) . ' kept to the Trial set and ' . wp_json_encode( $found( false ) ) . ' in every paper.';
		}
		// Back as they were: a word that matches the kind is dropped, not kept.
		lexbunker_set_paper_trial( $trial_id( 41 ), LEXBUNKER_TRIAL_OUT );
		$back = lexbunker_set_paper_trial( $trial_id( 44 ), LEXBUNKER_TRIAL_IN );
		$kept = array_filter( array( 41, 44 ), static fn ( int $number ): bool => metadata_exists( 'post', $trial_id( $number ), LEXBUNKER_TRIAL_SET_KEY ) );
		if ( $kept || array( true, 'kind' ) !== array( $back['trial'], $back['trial_source'] ) ) {
			return 'Put back, the papers kept a word: ' . wp_json_encode( $kept ) . ', and the order is ' . wp_json_encode( array( $back['trial'], $back['trial_source'] ) ) . '.';
		}
		$wrong = lexbunker_set_paper_trial( $trial_id( 41 ), 'maybe' );
		return is_wp_error( $wrong ) && 'lexbunker_trial_said' === $wrong->get_error_code() ? true : 'A word that is neither in nor out answered ' . wp_json_encode( $wrong ) . '.';
	}
);

// Asks the screen's route to add a paper to the Trial set or take it out, signed as the screen signs its requests or not.
$trial_ask = static function ( int $paper, string $said, bool $signed = true ): WP_REST_Response {
	$request = new WP_REST_Request( 'POST', '/' . LEXBUNKER_REST . "/papers/{$paper}/trial" );
	$request->set_body_params( array( 'trial' => $said ) );
	if ( $signed ) {
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	}
	return rest_do_request( $request );
};

$check(
	'trial-in-person',
	'Trial set',
	'A paper is added to the Trial set or taken out by a person at the screen: the route has its guard, an application password, an account that may not change the record and a request the screen did not sign are refused, and the trial tool only reads',
	static function () use ( $trial_id, $trial_ask, $trial_loose ) {
		global $wp_rest_application_password_uuid;
		$guards = array();
		foreach ( rest_get_server()->get_routes( LEXBUNKER_REST ) as $route => $handlers ) {
			foreach ( str_ends_with( $route, '/trial' ) ? $handlers : array() as $handler ) {
				$guards[] = $route . ' ' . implode( '+', array_keys( $handler['methods'] ) ) . ' ' . $handler['permission_callback'];
			}
		}
		if ( array( '/' . LEXBUNKER_REST . '/papers/(?P<id>\d+)/trial POST lexbunker_can_set_trial' ) !== $guards ) {
			return 'The trial route and its guard are: ' . implode( '; ', $guards ) . '.';
		}
		$tool = wp_get_ability( 'lexbunker/trial' );
		if ( ! $tool || true !== ( $tool->get_meta()['annotations']['readonly'] ?? false ) || array( 'case' ) !== array_keys( $tool->get_input_schema()['properties'] ?? array() ) ) {
			return 'The trial tool is not one that only reads and takes only the case.';
		}
		$paper = $trial_id( 41 );
		$said  = array();
		try {
			// As WordPress marks a request that signed in with an application password, which is what an agent has.
			$wp_rest_application_password_uuid = 'scorecard';
			$said['application password']      = $trial_ask( $paper, 'in' )->get_status();
		} finally {
			$wp_rest_application_password_uuid = null;
		}
		$said['not signed'] = $trial_ask( $paper, 'in', false )->get_status();
		$author             = wp_insert_user(
			array(
				'user_login' => 'trial-author',
				'user_pass'  => wp_generate_password(),
				'role'       => 'author',
			)
		);
		wp_set_current_user( (int) $author );
		$said['an author'] = $trial_ask( $paper, 'in' )->get_status();
		wp_set_current_user( 1 );
		wp_delete_user( (int) $author );
		$said['kept after those'] = metadata_exists( 'post', $paper, LEXBUNKER_TRIAL_SET_KEY );
		$said['signed']           = array_intersect_key( (array) ( $trial_ask( $paper, 'in' )->get_data()['paper'] ?? array() ), array_flip( array( 'number', 'trial', 'trial_source' ) ) );
		$said['signed, out']      = $trial_ask( $paper, 'out' )->get_data()['paper']['trial'] ?? 'no answer';
		$said['signed, wrong']    = $trial_ask( $paper, 'maybe' )->get_status();
		$said['a mail PDF']       = $trial_ask( $trial_loose['Attachment'], 'in' )->get_status();
		$want                     = array(
			'application password' => 403,
			'not signed'           => 403,
			'an author'            => 403,
			'kept after those'     => false,
			'signed'               => array(
				'number'       => 41,
				'trial'        => true,
				'trial_source' => 'person',
			),
			'signed, out'          => false,
			'signed, wrong'        => 400,
			'a mail PDF'           => 400,
		);
		return $want === $said ? true : 'The route answered ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'trial-federal',
	'Trial set',
	'A federal case is answered plainly that it has no Trial set yet, by the tool and the command line, and none of its papers can be added',
	static function () use ( $wp, $trial_ask ) {
		$federal = scorecard_orders_case( 'Roe v. Roe (trial, federal)', 'pacer', array( array( 5, 'ORDER', '2099-02-10' ) ) );
		$answer  = wp_get_ability( 'lexbunker/trial' )->execute( array( 'case' => 'Roe v. Roe (trial, federal)' ) );
		$paper   = lexbunker_papers( $federal )[0];
		$route   = $trial_ask( $paper['id'], 'in' );
		$ran     = $wp( 'trial "Roe v. Roe (trial, federal)"' );
		lexbunker_forget_case( $federal );
		$said = array(
			'federal' => is_array( $answer ) ? $answer['federal'] : $answer,
			'say'     => is_array( $answer ) ? $answer['say'] : '',
			'orders'  => is_array( $answer ) ? $answer['orders'] : 'no answer',
			'row'     => $paper['trial'],
			'route'   => $route->get_status() . ' ' . ( $route->get_data()['message'] ?? '' ),
			'command' => $ran->return_code . ' ' . trim( $ran->stdout ),
		);
		$want = array(
			'federal' => true,
			'say'     => LEXBUNKER_TRIAL_FEDERAL,
			'orders'  => null,
			'row'     => null,
			'route'   => '400 A federal case has no Trial set yet.',
			'command' => '0 ' . LEXBUNKER_TRIAL_FEDERAL,
		);
		return $want === $said ? true : 'A federal case was answered with ' . wp_json_encode( array_diff_assoc( array_map( 'wp_json_encode', $said ), array_map( 'wp_json_encode', $want ) ) ) . '.';
	}
);

// A case whose filers are counsel as often as the parties: the court's list says which party a paper is for in its filer or its note, or does not say.
$party_row = static fn ( string $title, string $filed, string $filer, string $note = '' ): array => array(
	'title'  => $title,
	'filed'  => $filed,
	'motion' => 0,
	'filer'  => $filer,
	'status' => 'Processed',
	'note'   => $note,
);
$party_rows = array(
	5  => $party_row( 'ORDER', '2099-05-20', 'Court User' ),
	10 => $party_row( 'STATEMENT OF NET WORTH', '2099-03-01', 'Doe, Alex (Attorney for Plaintiff)' ),
	11 => $party_row( 'STATEMENT OF NET WORTH', '2099-06-01', 'Smith, Pat (Attorney for the Plaintiff)' ),
	12 => $party_row( 'STATEMENT OF NET WORTH', '2099-05-01', 'Poe, Morgan (Attorney for Defendant)' ),
	13 => $party_row( 'STATEMENT OF NET WORTH', '2099-02-01', 'Roe, Jane (Pro Se)' ),
	14 => $party_row( 'STATEMENT OF NET WORTH', '2099-07-01', 'Doe, Alex', 'Statement of Net Worth of Defendant' ),
	15 => $party_row( 'STATEMENT OF NET WORTH', '2099-07-02', 'Smith, Pat', 'Plaintiff and Defendant' ),
	16 => $party_row( 'TRIAL - EXHIBIT LIST', '2099-09-01', 'Doe, Alex (Attorney for Plaintiff)' ),
	17 => $party_row( 'TRIAL - EXHIBIT LIST', '2099-09-05', 'Smith, Pat (Attorney for Plaintiff)' ),
	18 => $party_row( 'TRIAL - EXHIBIT LIST', '2099-09-01', '' ),
	19 => $party_row( 'TRIAL - EXHIBIT LIST', '2099-09-05', '' ),
);
$party_name = 'Roe v. Roe (parties)';
$party_case = scorecard_orders_case(
	$party_name,
	'nyscef',
	array_map( static fn ( int $number, array $row ): array => array( $number, $row['title'], $row['filed'] ), array_keys( $party_rows ), $party_rows ),
	$party_rows
);
if ( $party_case ) {
	$exhibit_list = (int) lexbunker_paper_by_number( $party_case, 17 )['id'];
	lexbunker_write_page(
		$exhibit_list,
		1,
		array(
			'source' => 'text',
			'body'   => "EXHIBIT LIST\nPlaintiff's Exhibit A - Order dated May 20, 2099\nExhibit B: Bank statements for 2098\nEx. C. See NYSCEF Doc. No. 14\nThis list also mentions exhibit stickers to be supplied",
		),
		true
	);
	lexbunker_write_page(
		$exhibit_list,
		2,
		array(
			'source' => 'text',
			'body'   => "EXHIBIT D - Transcript of June 10, 2099\nExhibit A - A second letter",
		),
		true
	);
	// An exhibit list the court gave no number, whose pages say more lines mention an exhibit than could be read.
	$bare_list = wp_insert_post(
		array(
			'post_type'   => LEXBUNKER_PAPER,
			'post_status' => 'publish',
			'post_title'  => 'Defendant exhibits',
			'meta_input'  => array(
				'_lexbunker_path' => '/cases/parties/Defendant exhibits.pdf',
			),
		)
	);
	wp_set_object_terms( $bare_list, $party_case, LEXBUNKER_CASE );
	lexbunker_set_paper_kind( $bare_list, 'trial-exhibit-list' );
	lexbunker_write_page(
		$bare_list,
		1,
		array(
			'source' => 'text',
			'body'   => "Exhibit A - Lease\n" . implode( "\n", array_map( static fn ( int $n ): string => "See exhibit sticker {$n} to come", range( 1, 25 ) ) ),
		),
		true
	);
}
$party_run = static fn () => wp_get_ability( 'lexbunker/trial' )->execute( array( 'case' => $party_name ) );

$check(
	'trial-party',
	'Trial set',
	'A statement of net worth is grouped by the party the court\'s Document List says it is for (a filer written as counsel for a side, a filer appearing for themselves, or a note naming one side), so two counsel for one party are one party and one counsel for two parties are two, and only where the list says nothing is it grouped by its filer, and says so',
	static function () use ( $party_case, $party_run ) {
		if ( ! $party_case ) {
			return 'The case could not be made.';
		}
		$rows = array();
		foreach ( $party_run()['net_worth'] ?? array() as $row ) {
			$rows[ $row['number'] ] = "{$row['party']} {$row['party_from']} {$row['status']}";
		}
		$want = array(
			14 => 'Defendant note latest',
			12 => 'Defendant counsel superseded',
			13 => 'Roe, Jane pro-se latest',
			10 => 'Plaintiff counsel superseded',
			11 => 'Plaintiff counsel latest',
			15 => 'Smith, Pat filer latest',
		);
		ksort( $rows );
		ksort( $want );
		if ( $want !== $rows ) {
			return 'The statements stood as ' . wp_json_encode( $rows ) . '.';
		}
		$why = array_column( $party_run()['net_worth'], 'why', 'number' );
		return str_contains( $why[11], 'the plaintiff filed' ) && str_contains( $why[12], 'the defendant filed' ) ? true : 'Why they were told apart was said as ' . wp_json_encode( $why ) . '.';
	}
);

$check(
	'trial-exhibits',
	'Trial set',
	'Each trial exhibit list is read line by line with its page: the newest of a party\'s lists is told from the older, a line that names a document number is tied, one order filed on the day a line gives is only suggested, a person\'s tie outranks both and is kept, a line that mentions an exhibit and begins as none is counted as not read, and nothing says an exhibit was received',
	static function () use ( $party_case, $party_run ) {
		if ( ! $party_case ) {
			return 'The case could not be made.';
		}
		$lists = $party_run()['exhibit_lists'] ?? array();
		$held  = array_values( array_filter( $lists, static fn ( array $list ): bool => null !== $list['number'] ) );
		$stand = array_column( $held, 'status', 'number' );
		ksort( $stand );
		if ( array(
			16 => 'superseded',
			17 => 'latest',
			18 => 'not_compared',
			19 => 'not_compared',
		) !== $stand ) {
			return 'The lists stood as ' . wp_json_encode( $stand ) . '.';
		}
		$by = array_column( $held, null, 'number' );
		$ex = static fn ( array $list ): array => array_map( static fn ( array $line ): string => "{$line['label']} p{$line['page']} {$line['tie']}" . ( $line['tied_to'] ? " {$line['tied_to']}" : '' ), $list['exhibits'] );
		$id = (int) lexbunker_paper_by_number( $party_case, 17 )['id'];
		if ( array( 'A p1 suggested NYSCEF Doc. No. 5', 'B p1 none', 'C p1 named NYSCEF Doc. No. 14', 'D p2 none', 'A p2 none' ) !== $ex( $by[17] ) || array( 1 ) !== array_column( $by[17]['unread'], 'page' ) ) {
			return 'The lines were read as ' . wp_json_encode( array( $ex( $by[17] ), $by[17]['unread'] ) ) . '.';
		}
		if ( 'NYSCEF Doc. No. 17 at 2' !== $by[17]['exhibits'][3]['cite'] ) {
			return 'A line was cited as ' . $by[17]['exhibits'][3]['cite'] . '.';
		}
		$bare = array_values( array_filter( $lists, static fn ( array $list ): bool => null === $list['number'] ) )[0] ?? array( 'unread' => array(), 'unread_total' => 0 );
		if ( 'Defendant exhibits.pdf at 1' !== ( $bare['exhibits'][0]['cite'] ?? '' ) || 20 !== count( $bare['unread'] ) || 25 !== $bare['unread_total'] || strlen( $bare['unread'][0]['text'] ) > LEXBUNKER_EXHIBIT_UNREAD_CHARS ) {
			return 'An exhibit list with no number was cited and capped as ' . wp_json_encode( array( $bare['exhibits'][0]['cite'] ?? null, count( $bare['unread'] ), $bare['unread_total'] ) ) . '.';
		}
		// A tie is of one line: the second exhibit A, with the same label, is not marked.
		$a1 = $by[17]['exhibits'][0]['tie_id'];
		$b1 = $by[17]['exhibits'][1]['tie_id'];
		lexbunker_set_exhibit_tie( $id, $a1, 12 );
		lexbunker_set_exhibit_tie( $id, $b1, 12 );
		$tied = $ex( array_column( $party_run()['exhibit_lists'], null, 'number' )[17] );
		$bad  = array( lexbunker_set_exhibit_tie( $id, '1:Z:00000000', 12 ), lexbunker_set_exhibit_tie( $id, $b1, 999 ) );
		// The line's words change on a second reading: the old tie does not move to them, and can still be cleared.
		lexbunker_write_page( $id, 1, array( 'body' => "Exhibit A - Order dated May 20, 2099\nExhibit B: Tax returns for 2098\nEx. C. See NYSCEF Doc. No. 14" ) );
		$moved = $ex( array_column( $party_run()['exhibit_lists'], null, 'number' )[17] );
		$clear = lexbunker_set_exhibit_tie( $id, $b1, 0 );
		lexbunker_set_exhibit_tie( $id, $a1, 0 );
		lexbunker_write_page( $id, 1, array( 'body' => "EXHIBIT LIST\nPlaintiff's Exhibit A - Order dated May 20, 2099\nExhibit B: Bank statements for 2098\nEx. C. See NYSCEF Doc. No. 14\nThis list also mentions exhibit stickers to be supplied" ) );
		if ( 'A p1 person NYSCEF Doc. No. 12' !== $tied[0] || 'A p2 none' !== $tied[4] || 'B p1 person NYSCEF Doc. No. 12' !== $tied[1] || 'B p1 none' !== $moved[1] || is_wp_error( $clear ) || metadata_exists( 'post', $id, LEXBUNKER_EXHIBIT_TIES_KEY ) ) {
			return 'With ties made the lines were ' . wp_json_encode( $tied ) . ', with a line\'s words changed ' . wp_json_encode( $moved ) . '.';
		}
		return array( true, true ) === array( is_wp_error( $bad[0] ), is_wp_error( $bad[1] ) ) ? true : 'A tie to no such exhibit or paper was kept.';
	}
);

$check(
	'trial-exhibit-route',
	'Trial set',
	'An exhibit is tied to a paper by a person at the screen: the route has its guard, an application password and a request the screen did not sign are refused, and a signed request ties and clears',
	static function () use ( $party_case ) {
		global $wp_rest_application_password_uuid;
		if ( ! $party_case ) {
			return 'The case could not be made.';
		}
		$id   = (int) lexbunker_paper_by_number( $party_case, 17 )['id'];
		$line = lexbunker_exhibit_id(
			array(
				'page'        => 1,
				'label'       => 'B',
				'description' => 'Bank statements for 2098',
			)
		);
		$ask  = static function ( int|string $number, bool $signed = true ) use ( $id, $line ): WP_REST_Response {
			$request = new WP_REST_Request( 'POST', '/' . LEXBUNKER_REST . "/papers/{$id}/exhibit-tie" );
			$request->set_body_params(
				array(
					'exhibit' => $line,
					'number'  => $number,
				)
			);
			if ( $signed ) {
				$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			}
			return rest_do_request( $request );
		};
		$said = array();
		try {
			$wp_rest_application_password_uuid = 'scorecard';
			$said['application password']      = $ask( 12 )->get_status();
		} finally {
			$wp_rest_application_password_uuid = null;
		}
		$said['not signed'] = $ask( 12, false )->get_status();
		$tied               = $ask( '12' );
		$said['signed']     = array( $tied->get_status(), $tied->get_data()['ties'][ $line ] ?? null );
		$said['cleared']    = array( $ask( 0 )->get_status(), metadata_exists( 'post', $id, LEXBUNKER_EXHIBIT_TIES_KEY ) );
		$want               = array(
			'application password' => 403,
			'not signed'           => 403,
			'signed'               => array( 200, '12' ),
			'cleared'              => array( 200, false ),
		);
		return $want === $said ? true : 'The route answered ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'cli-trial',
	'Command line',
	'wp lexbunker trial lists the Trial set part by part, each paper with why it is in, and ends with how far the court\'s list runs; with --format=json it is the tool\'s answer',
	static function () use ( $wp, $rows, $trial_name, $trial_run, $trial_id ) {
		lexbunker_set_paper_trial( $trial_id( 44 ), LEXBUNKER_TRIAL_OUT );
		$ran  = $wp( 'trial "' . $trial_name . '"' );
		$json = $rows( 'trial "' . $trial_name . '" --format=json' );
		$tool = $trial_run( $trial_name );
		lexbunker_set_paper_trial( $trial_id( 44 ), LEXBUNKER_TRIAL_IN );
		$lines = explode( "\n", trim( (string) $ran->stdout ) );
		$want  = array(
			'Orders and orders to show cause (2):',
			'  NYSCEF Doc. No. 3, ORDER TO SHOW CAUSE, filed 2099-03-01. Its kind is order-to-show-cause, from the court\'s Document List.',
			'  NYSCEF Doc. No. 12, STATEMENT OF NET WORTH, filed 2099-03-10 for Roe, Jane (the filer; the list does not say the party): superseded by NYSCEF Doc. No. 31.',
			'  Doc. No. 48 (not in the folder; on the court\'s Document List), TRIAL/HEARING MINUTES, received 2099-09-20. Its kind is trial-minutes, from the court\'s Document List.',
			'Added by a person (none).',
			'Taken out by a person (1):',
			'  NYSCEF Doc. No. 44, ORDER, filed 2099-09-10. Taken out by a person at the screen, which keeps it out, though its kind, order, would put it in.',
		);
		$missing = array_diff( $want, $lines );
		if ( 0 !== $ran->return_code || $missing || ! str_starts_with( (string) end( $lines ), 'These are papers of the kinds' ) ) {
			return 'It printed ' . wp_json_encode( $lines ) . ( $missing ? ', without ' . wp_json_encode( array_values( $missing ) ) : '' ) . '.';
		}
		return $json === $tool ? true : 'Its JSON was not the tool\'s answer: ' . substr( wp_json_encode( $json ), 0, 200 );
	}
);

if ( $party_case ) {
	lexbunker_forget_case( $party_case );
}
if ( $trial_case ) {
	lexbunker_forget_case( $trial_case );
}
