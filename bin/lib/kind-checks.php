<?php
/**
 * The scorecard's checks of a paper's kind (includes/kind.php), required by
 * bin/scorecard.php after the orders tool's checks: `$check` is its. The
 * cases are their own, made here from invented papers and invented rows of
 * the court's Document List, and gone when the checks end.
 *
 * @package LexBunker
 */

$check(
	'kind-types',
	'Kinds',
	'Each of the court\'s document types reads as its kind in every spelling, a type the table does not hold has none, and an order is exactly what it was before kinds',
	static function () {
		$want  = array(
			'ORDER - OTHER'                                    => 'order',
			'ORDER - INTERIM'                                  => 'order',
			'ORDER - AMENDED'                                  => 'order',
			'ORDER - PRELIMINARY CONFERENCE'                   => 'order',
			'ORDER - PROTECTION (TEMPORARY)'                   => 'order',
			'DECISION + ORDER ON MOTION'                       => 'order',
			'JUDGMENT OF DIVORCE'                              => 'order',
			'order'                                            => 'order',
			'ORDER ( PROPOSED )'                               => 'proposed-order',
			'ORDER (PROPOSED)'                                 => 'proposed-order',
			'ORDER PROPOSED'                                   => 'proposed-order',
			'ORDER (PROPOSED) (AMENDED)'                       => 'proposed-order',
			'ORDER - AMENDED ( PROPOSED )'                     => 'proposed-order',
			'JUDGMENT ( PROPOSED )'                            => 'proposed-order',
			'ORDER TO SHOW CAUSE'                              => 'order-to-show-cause',
			'ORDER TO SHOW CAUSE (AMENDED)'                    => 'order-to-show-cause',
			'ORDER TO SHOW CAUSE ( PROPOSED )'                 => 'proposed-order-to-show-cause',
			'ORDER TO SHOW CAUSE (PROPOSED)'                   => 'proposed-order-to-show-cause',
			'ORDER TO SHOW CAUSE PROPOSED'                     => 'proposed-order-to-show-cause',
			'ORDER TO SHOW CAUSE - AMENDED ( PROPOSED )'       => 'proposed-order-to-show-cause',
			'NOTICE OF ENTRY'                                  => 'notice-of-entry',
			'NOTICE OF ENTRY (AMENDED)'                        => 'notice-of-entry',
			'AFFIDAVIT OF SERVICE'                             => 'service',
			'AFFIRMATION OF SERVICE'                           => 'service',
			'AFFIRMATION/AFFIDAVIT OF SERVICE'                 => 'service',
			'STATEMENT OF NET WORTH'                           => 'net-worth',
			'TRIAL - EXHIBIT LIST'                             => 'trial-exhibit-list',
			'TRIAL - WITNESS LIST'                             => 'trial-witness-list',
			'TRIAL - STIPULATED FACTS'                         => 'trial-stipulated-facts',
			'TRIAL/HEARING MINUTES'                            => 'trial-minutes',
			'TRANSCRIPT OF PROCEEDINGS'                        => 'transcript',
			// The type must begin with the order's words.
			'AFFIRMATION IN OPPOSITION TO ORDER TO SHOW CAUSE' => '',
			'AFFIDAVIT IN SUPPORT OF ORDER TO SHOW CAUSE'      => '',
			'PROPOSED ORDER'                                   => '',
			'NOTICE OF ENTRYWAY'                               => '',
			'ORDERS'                                           => '',
			'EXHIBIT(S)'                                       => '',
			'NOTICE OF MOTION'                                 => '',
			'TRIAL - MEMORANDUM'                               => '',
			'POST TRIAL MEMORANDUM'                            => '',
			'STATEMENT OF NET WORTHINESS'                      => '',
			''                                                 => '',
		);
		$wrong = array();
		foreach ( $want as $type => $kind ) {
			if ( lexbunker_type_kind( (string) $type ) !== $kind ) {
				$wrong[] = "\"{$type}\" read as \"" . lexbunker_type_kind( (string) $type ) . '"';
			}
		}
		if ( $wrong ) {
			return implode( '; ', $wrong ) . '.';
		}
		$unmapped = array_diff( array_keys( LEXBUNKER_KINDS ), $want );
		if ( $unmapped || array_keys( LEXBUNKER_KINDS ) !== array_keys( lexbunker_kind_labels() ) ) {
			return 'Kinds no type here reads as, or with no name for a person: ' . implode( ', ', $unmapped ) . '.';
		}
		// The rule an order was told by before the table: one must be the other, for every title.
		$before = static fn ( string $title ): bool => (bool) preg_match( '/^(DECISION|ORDER|JUDGMENT)\b/i', trim( $title ) ) && ! preg_match( '/ORDER\s+TO\s+SHOW\s+CAUSE|PROPOSED|REQUEST/i', $title );
		$titles = array_merge( array_map( 'strval', array_keys( $want ) ), array( 'DECISION ON ORDER TO SHOW CAUSE', 'ORDER - REQUEST FOR JUDICIAL INTERVENTION', 'Decision and Order', ' ORDER ', 'JUDGMENT', 'DECISION', 'COUNTER ORDER', 'ORDER TO SHOW CAUSEWAY' ) );
		$moved  = array_filter( $titles, static fn ( string $title ): bool => $before( $title ) !== lexbunker_is_order( $title ) || lexbunker_is_order( $title ) !== ( 'order' === lexbunker_type_kind( $title ) ) );
		return $moved ? 'An order is told differently than before for: ' . implode( ', ', $moved ) . '.' : true;
	}
);

$check(
	'kind-names',
	'Kinds',
	'A download\'s name gives a kind only when it can: a whole type that is shorter than the cut or could go on as no other kind, or a cut-off one that has reached the last word of one kind\'s type and no other\'s',
	static function () {
		$want  = array(
			// The type in the name, underscores kept, and the kind.
			'ORDER'                    => 'order',
			'DECISION_+_ORDER_ON_MOTION' => 'order',
			'ORDER___OTHER'            => 'order',
			'JUDGMENT'                 => 'order',
			// As long as a name's type runs, so a "( PROPOSED )" may have been cut off it: the table has a longer form of another kind.
			'ORDER___PRELIMINARY'      => '',
			'JUDGMENT_OF_DIVORCE'      => '',
			'DECISION_+_ORDER_ON'      => '',
			'ORDER___PROPOSED__'       => 'proposed-order',
			'NOTICE_OF_ENTRY'          => 'notice-of-entry',
			'TRANSCRIPT_OF_PROCE'      => 'transcript',
			'TRIAL___HEARING_MIN'      => 'trial-minutes',
			'STATEMENT_OF_NET_WO'      => 'net-worth',
			'TRIAL___EXHIBIT_LIS'      => 'trial-exhibit-list',
			'TRIAL___WITNESS_LIS'      => 'trial-witness-list',
			'AFFIDAVIT_OF_SERVIC'      => 'service',
			// As long as a name's type runs, and the beginning of the proposed one's type too: it fits two.
			'ORDER_TO_SHOW_CAUSE'      => '',
			// The type's last word is cut off whole, so what it would have said is not known.
			'TRIAL___STIPULATED_'      => '',
			'AFFIRMATION_AFFIDAV'      => '',
			// Too short to be taken for the beginning of anything, and the beginning of two kinds' types.
			'TRIAL'                    => '',
			'TRIAL___'                 => '',
			'STATEMENT_OF'             => '',
			'POST_TRIAL_MEMORAND'      => '',
			'EXHIBIT_S_'               => '',
		);
		$wrong = array();
		foreach ( $want as $type => $kind ) {
			$said = lexbunker_read_name( "7_I2099000123_Jane_Q_Roe_v_John_Q_Roe_{$type}_7.pdf", 'John_Q_Roe' );
			$read = $said ? lexbunker_name_kind( $said['title'], $said['type_length'] ) : 'no name';
			if ( $read !== $kind ) {
				$wrong[] = "\"{$type}\" read as \"{$read}\"";
			}
		}
		return $wrong ? implode( '; ', $wrong ) . '.' : true;
	}
);

// A case whose papers have the names the court's system gives its downloads, so a kind can be read from a name.
$kind_name   = 'Roe v. Roe (kinds)';
$kind_papers = array(
	1  => 'SUMMONS___COMPLAINT',
	3  => 'ORDER_TO_SHOW_CAUSE',
	5  => 'DECISION_+_ORDER_ON',
	8  => 'TRANSCRIPT_OF_PROCE',
	9  => 'ORDER',
	10 => 'TRIAL___HEARING_MIN',
	11 => 'STATEMENT_OF_NET_WO',
	12 => 'EXHIBIT_S_',
);
$kind_case   = scorecard_orders_case(
	$kind_name,
	'nyscef',
	array_map(
		static fn ( int $number, string $type ): array => array( $number, (string) preg_replace( '/_+/', ' ', $type ), sprintf( '2099-03-%02d', $number ) ),
		array_keys( $kind_papers ),
		$kind_papers
	)
);
update_term_meta( $kind_case, 'defendant', 'John_Q_Roe' );
foreach ( lexbunker_papers( $kind_case ) as $kind_paper ) {
	update_post_meta( $kind_paper['id'], '_lexbunker_path', "/cases/kinds/{$kind_paper['number']}_I2099000123_Jane_Q_Roe_v_John_Q_Roe_{$kind_papers[ $kind_paper['number'] ]}_{$kind_paper['number']}.pdf" );
}
// A file the court gave no number, which its pages said is a transcript.
$kind_loose = wp_insert_post(
	array(
		'post_type'   => LEXBUNKER_PAPER,
		'post_status' => 'publish',
		'post_title'  => 'Trial volume',
		'meta_input'  => array(
			'_lexbunker_path' => '/cases/kinds/Trial volume.pdf',
			'_lexbunker_kind' => LEXBUNKER_KIND_TRANSCRIPT,
		),
	)
);
wp_set_object_terms( $kind_loose, $kind_case, LEXBUNKER_CASE );

// Puts a Document List in the case in place of any it has, or with no rows takes the list away.
$kind_list = static function ( array $types ) use ( $kind_case, $orders_row ): void {
	foreach ( lexbunker_paper_ids( $kind_case, '_lexbunker_list' ) as $old ) {
		wp_delete_post( $old, true );
	}
	if ( $types ) {
		$list = wp_insert_post(
			array(
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => 'Document List',
			)
		);
		wp_set_object_terms( $list, $kind_case, LEXBUNKER_CASE );
		update_post_meta( $list, '_lexbunker_list', array_map( static fn ( string $type ): array => $orders_row( $type, '2099-03-01', 0 ) + array( 'note' => '' ), $types ) );
		lexbunker_apply_court_list( $kind_case );
	}
};
// Each paper's kind and source, by its number, or by its file's name for a paper with none.
$kind_said = static function () use ( $kind_case ): array {
	$said = array();
	foreach ( lexbunker_papers( $kind_case ) as $paper ) {
		// The list's own file is among the case's papers, and is not one of the court's.
		if ( '' === $paper['file'] ) {
			continue;
		}
		$said[ $paper['number'] ?? $paper['file'] ] = trim( "{$paper['paper_kind']} {$paper['kind_source']}" );
	}
	return $said;
};
// What the names alone give: a cut-off name that fits one type, one that fits two (3), and types the table does not hold.
$kind_by_name = array(
	1                  => '',
	3                  => '',
	5                  => '',
	8                  => 'transcript name',
	9                  => 'order name',
	10                 => 'trial-minutes name',
	11                 => 'net-worth name',
	12                 => '',
	'Trial volume.pdf' => 'transcript pages',
);
$kind_first   = array(
	3  => 'ORDER TO SHOW CAUSE ( PROPOSED )',
	5  => 'DECISION + ORDER ON MOTION',
	9  => 'EXHIBIT(S)',
	11 => 'STATEMENT OF NET WORTH',
	12 => 'ORDER TO SHOW CAUSE',
	14 => 'ORDER',
);

$check(
	'kind-sources',
	'Kinds',
	'A paper\'s kind is the court\'s list\'s where the list has an entry for its number, even one that names no kind, and its download name\'s only where the list has none; a list replaced changes it and a list removed leaves no kind that came from it',
	static function () use ( $kind_case, $kind_list, $kind_said, $kind_by_name, $kind_first ) {
		if ( ! $kind_case ) {
			return 'The case could not be made.';
		}
		$steps           = array();
		$steps['names']  = array( $kind_by_name, $kind_said() );
		$kind_list( $kind_first );
		$steps['listed'] = array(
			array(
				3  => 'proposed-order-to-show-cause list',
				5  => 'order list',
				9  => '',
				11 => 'net-worth list',
				12 => 'order-to-show-cause list',
			) + $kind_by_name,
			$kind_said(),
		);
		$kind_list(
			array(
				3 => 'ORDER TO SHOW CAUSE',
				9 => 'ORDER - OTHER',
			)
		);
		$steps['a new list'] = array(
			array(
				3 => 'order-to-show-cause list',
				9 => 'order list',
			) + $kind_by_name,
			$kind_said(),
		);
		$kind_list( array() );
		$steps['no list'] = array( $kind_by_name, $kind_said() );
		$kind_list( $kind_first );
		foreach ( $steps as $step => list( $want, $said ) ) {
			ksort( $want );
			ksort( $said );
			if ( $want !== $said ) {
				return "With {$step} the kinds were " . wp_json_encode( $said ) . '.';
			}
		}
		$federal = scorecard_orders_case( 'Roe v. Roe (kinds, federal)', 'pacer', array( array( 5, 'ORDER', '2099-02-10' ), array( 6, 'TRANSCRIPT of Proceedings', '2099-02-12' ) ) );
		$papers  = lexbunker_papers( $federal );
		update_post_meta( $papers[1]['id'], '_lexbunker_kind', LEXBUNKER_KIND_TRANSCRIPT );
		$said = array_map( static fn ( array $paper ): string => trim( "{$paper['paper_kind']} {$paper['kind_source']}" ), lexbunker_papers( $federal ) );
		lexbunker_forget_case( $federal );
		return array( '', 'transcript pages' ) === $said ? true : 'In a federal case the kinds were ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'kind-filters',
	'Kinds',
	'Search, the timeline, `wp lexbunker papers` and the screen\'s own route each keep to the kinds asked for, a row says its kind and where it came from, and a kind there is none of is refused with the list of those there are',
	static function () use ( $kind_case, $kind_name, $wp, $rows ) {
		$numbers  = static fn ( $answer, string $key ): array => is_array( $answer ) ? array_column( $answer[ $key ] ?? array(), 'number' ) : array( is_wp_error( $answer ) ? $answer->get_error_message() : 'no answer' );
		$search   = static fn ( string $kinds ) => wp_get_ability( 'lexbunker/search' )->execute(
			array(
				'case'       => $kind_name,
				'query'      => 'ORDER',
				'paper_kind' => $kinds,
			)
		);
		$timeline = static fn ( string $kinds ) => wp_get_ability( 'lexbunker/timeline' )->execute(
			array(
				'case'       => $kind_name,
				'paper_kind' => $kinds,
			)
		);
		$route    = static function ( array $params ) use ( $kind_case ) {
			$request = new WP_REST_Request( 'GET', '/' . LEXBUNKER_REST . '/papers' );
			$request->set_query_params( array( 'case' => $kind_case ) + $params );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$answer = rest_do_request( $request );
			return 200 === $answer->get_status() ? $answer->get_data() : $answer->get_status();
		};
		$listed   = $rows( 'papers "' . $kind_name . '" --kind=order,net-worth --format=json' );
		$all      = wp_get_ability( 'lexbunker/timeline' )->execute( array( 'case' => $kind_name ) );
		$said     = array(
			'search, orders'             => $numbers( $search( 'order' ), 'titles' ),
			'search, both to show cause' => $numbers( $search( 'order-to-show-cause, proposed-order-to-show-cause' ), 'titles' ),
			'search, every kind'         => $numbers( $search( '' ), 'titles' ),
			'timeline, transcripts'      => $numbers( $timeline( 'transcript' ), 'rows' ),
			'timeline, net worth'        => array_map( static fn ( array $row ): array => array_intersect_key( $row, array_flip( array( 'number', 'paper_kind', 'kind_source' ) ) ), is_array( $timeline( 'net-worth' ) ) ? $timeline( 'net-worth' )['rows'] : array() ),
			'timeline, a paper of none'  => array_intersect_key( $all['rows'][0] ?? array(), array_flip( array( 'number', 'paper_kind', 'kind_source' ) ) ),
			'papers'                     => $listed,
			'route'                      => $numbers( $route( array( 'paper_kind' => 'order-to-show-cause' ) ), 'papers' ),
			'route, searching'           => $numbers( $route( array( 'q' => 'ORDER', 'paper_kind' => 'order' ) ), 'titles' ),
			'route, every kind'          => count( $route( array() )['papers'] ?? array() ),
		);
		$want     = array(
			'search, orders'             => array( 5 ),
			'search, both to show cause' => array( 3, 12 ),
			'search, every kind'         => array( 3, 5, 12 ),
			'timeline, transcripts'      => array( 8 ),
			'timeline, net worth'        => array(
				array(
					'number'      => 11,
					'paper_kind'  => 'net-worth',
					'kind_source' => 'list',
				),
			),
			'timeline, a paper of none'  => array( 'number' => 1 ),
			'papers'                     => array(
				array(
					'number'      => 5,
					'filed'       => '2099-03-05',
					'title'       => 'DECISION + ORDER ON MOTION',
					'pages'       => 0,
					'read'        => 'text',
					'kind'        => 'order',
					'kind_source' => 'list',
				),
				array(
					'number'      => 11,
					'filed'       => '2099-03-11',
					'title'       => 'STATEMENT OF NET WORTH',
					'pages'       => 0,
					'read'        => 'text',
					'kind'        => 'net-worth',
					'kind_source' => 'list',
				),
			),
			'route'                      => array( 12 ),
			'route, searching'           => array( 5 ),
			'route, every kind'          => 10,
		);
		if ( $want !== $said ) {
			return 'The filters gave ' . wp_json_encode( array_udiff_assoc( $said, $want, static fn ( $a, $b ): int => $a === $b ? 0 : 1 ) ) . '.';
		}
		$kinds   = implode( ', ', array_keys( LEXBUNKER_KINDS ) );
		$refused = array(
			'search'   => $search( 'filings' ),
			'timeline' => $timeline( 'order, filings' ),
		);
		foreach ( $refused as $tool => $answer ) {
			if ( ! is_wp_error( $answer ) || 'lexbunker_no_such_kind' !== $answer->get_error_code() || ! str_contains( $answer->get_error_message(), $kinds ) ) {
				return "A kind there is none of was answered by {$tool} with " . ( is_wp_error( $answer ) ? $answer->get_error_message() : wp_json_encode( $answer ) ) . '.';
			}
		}
		$ran = $wp( 'papers "' . $kind_name . '" --kind=filings' );
		if ( 0 === $ran->return_code || ! str_contains( $ran->stderr, $kinds ) || 400 !== $route( array( 'paper_kind' => 'filings' ) ) ) {
			return 'A kind there is none of was answered by the command line with ' . $ran->return_code . ' and "' . $ran->stderr . '", and by the route with ' . wp_json_encode( $route( array( 'paper_kind' => 'filings' ) ) ) . '.';
		}
		return true;
	}
);

// Asks the screen's route to set a paper's kind, signed as the screen signs its requests or not.
$kind_ask = static function ( int $paper, string $kind, bool $signed = true ): WP_REST_Response {
	$request = new WP_REST_Request( 'POST', '/' . LEXBUNKER_REST . "/papers/{$paper}/kind" );
	$request->set_body_params( array( 'kind' => $kind ) );
	if ( $signed ) {
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	}
	return rest_do_request( $request );
};

$check(
	'kind-person',
	'Kinds',
	'What a person says a paper is outranks the court\'s list and the name, may be no kind at all, stands when the list is replaced or removed and when the folder is read again, and once dropped gives way to the court\'s',
	static function () use ( $kind_case, $kind_list, $kind_said, $kind_first ) {
		$nine  = lexbunker_paper_by_number( $kind_case, 9 )['id'];
		$five  = lexbunker_paper_by_number( $kind_case, 5 )['id'];
		$set   = array( lexbunker_set_paper_kind( $nine, 'trial-exhibit-list' ), lexbunker_set_paper_kind( $five, LEXBUNKER_KIND_NONE ) );
		$pick  = static fn (): array => array_intersect_key( $kind_said(), array_flip( array( 5, 9 ) ) );
		$steps = array( 'set' => $pick() );
		$kind_list(
			array(
				5 => 'ORDER',
				9 => 'ORDER - OTHER',
			)
		);
		$steps['a new list'] = $pick();
		$kind_list( array() );
		$steps['no list'] = $pick();
		$kind_list( $kind_first );
		$steps['the list back'] = $pick();
		$kept                   = array(
			5 => 'person',
			9 => 'trial-exhibit-list person',
		);
		foreach ( $steps as $step => $said ) {
			if ( $kept !== $said ) {
				return "With {$step} the two papers a person set were " . wp_json_encode( $said ) . '.';
			}
		}
		if ( is_wp_error( $set[0] ) || 'trial-exhibit-list' !== $set[0]['paper_kind'] || 'person' !== $set[1]['kind_source'] ) {
			return 'Setting a kind answered ' . wp_json_encode( $set ) . '.';
		}
		$wrong = lexbunker_set_paper_kind( $nine, 'filing' );
		if ( ! is_wp_error( $wrong ) || 'lexbunker_no_such_kind' !== $wrong->get_error_code() || $kept !== $pick() ) {
			return 'A kind there is none of was kept, or changed what was: ' . wp_json_encode( $pick() ) . '.';
		}
		lexbunker_set_paper_kind( $nine, LEXBUNKER_KIND_COURT );
		lexbunker_set_paper_kind( $five, LEXBUNKER_KIND_COURT );
		$court = array(
			5 => 'order list',
			9 => '',
		);
		if ( $court !== $pick() || metadata_exists( 'post', $nine, LEXBUNKER_KIND_SET_KEY ) ) {
			return 'With the choice dropped the two papers were ' . wp_json_encode( $pick() ) . '.';
		}

		// A real folder, read again: the paper's file is made to look unread, so its pages are read afresh.
		$read = lexbunker_import_folder( '/cases/touched' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$paper = lexbunker_paper_by_number( $read['case'], 5 );
		$was   = array( $paper['paper_kind'], $paper['kind_source'] );
		lexbunker_set_paper_kind( $paper['id'], 'net-worth' );
		delete_post_meta( $paper['id'], '_lexbunker_mark' );
		delete_post_meta( $paper['id'], '_lexbunker_hash' );
		$again = lexbunker_import_folder( '/cases/touched' );
		$now   = lexbunker_paper_by_number( $read['case'], 5 );
		$back  = lexbunker_set_paper_kind( $paper['id'], LEXBUNKER_KIND_COURT );
		lexbunker_forget_case( $read['case'] );
		if ( is_wp_error( $again ) || ! in_array( $paper['id'], $again['read'], true ) || array( 'net-worth', 'person' ) !== array( $now['paper_kind'], $now['kind_source'] ) ) {
			return 'Read again, the paper a person set is ' . wp_json_encode( array( $now['paper_kind'], $now['kind_source'] ) ) . ', and the papers read were ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again['read'] ) . '.';
		}
		return array( 'order', 'order' ) === array( $was[0], $back['paper_kind'] ) ? true : 'The order was ' . wp_json_encode( $was ) . ' before a person set it and ' . wp_json_encode( array( $back['paper_kind'], $back['kind_source'] ) ) . ' after they dropped it.';
	}
);

$check(
	'kind-in-person',
	'Kinds',
	'A kind is set by a person at the screen: an application password is refused, so is a request the screen did not sign, and no tool sets one',
	static function () use ( $kind_case, $kind_ask, $kind_said ) {
		global $wp_rest_application_password_uuid;
		$guards = array();
		foreach ( rest_get_server()->get_routes( LEXBUNKER_REST ) as $route => $handlers ) {
			foreach ( str_ends_with( $route, '/kind' ) ? $handlers : array() as $handler ) {
				$guards[] = $route . ' ' . implode( '+', array_keys( $handler['methods'] ) ) . ' ' . $handler['permission_callback'];
			}
		}
		if ( array( '/' . LEXBUNKER_REST . '/papers/(?P<id>\d+)/kind POST lexbunker_can_set_kind' ) !== $guards ) {
			return 'The kind route and its guard are: ' . implode( '; ', $guards ) . '.';
		}
		$tools = array_filter( lexbunker_tool_names(), static fn ( string $name ): bool => str_contains( $name, 'kind' ) );
		if ( $tools || SCORECARD_TOOLS !== array_values( array_intersect( SCORECARD_TOOLS, lexbunker_tool_names() ) ) || count( SCORECARD_TOOLS ) !== count( lexbunker_tool_names() ) ) {
			return 'The tools are ' . implode( ', ', lexbunker_tool_names() ) . '.';
		}
		$nine = lexbunker_paper_by_number( $kind_case, 9 )['id'];
		$said = array();
		try {
			// As WordPress marks a request that signed in with an application password, which is what an agent has.
			$wp_rest_application_password_uuid = 'scorecard';
			$said['application password']      = $kind_ask( $nine, 'order' )->get_status();
		} finally {
			$wp_rest_application_password_uuid = null;
		}
		$said['not signed']       = $kind_ask( $nine, 'order', false )->get_status();
		$said['kept after those'] = $kind_said()[9];
		$said['signed']           = array_intersect_key( (array) ( $kind_ask( $nine, 'trial-minutes' )->get_data()['paper'] ?? array() ), array_flip( array( 'number', 'paper_kind', 'kind_source' ) ) );
		$said['signed, none']     = (string) ( $kind_ask( $nine, LEXBUNKER_KIND_NONE )->get_data()['paper']['kind_source'] ?? '' );
		$said['signed, wrong']    = $kind_ask( $nine, 'filing' )->get_status();
		$said['signed, court']    = (string) ( $kind_ask( $nine, LEXBUNKER_KIND_COURT )->get_data()['paper']['kind_source'] ?? 'no answer' );
		$want                     = array(
			'application password' => 403,
			'not signed'           => 403,
			'kept after those'     => '',
			'signed'               => array(
				'number'      => 9,
				'paper_kind'  => 'trial-minutes',
				'kind_source' => 'person',
			),
			'signed, none'         => 'person',
			'signed, wrong'        => 400,
			'signed, court'        => '',
		);
		return $want === $said ? true : 'The route answered ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'cli-kind',
	'Command line',
	'wp lexbunker kind shows what a paper is and where that came from, sets it, sets none, and with --court goes back to what the court gives',
	static function () use ( $wp, $kind_name ) {
		$case = ' --case="' . $kind_name . '"';
		$said = array_map(
			static fn ( string $command ): string => trim( $wp( $command . $case )->stdout ),
			array(
				'shown'  => 'kind 5',
				'none'   => 'kind 1',
				'pages'  => 'kind "Trial volume.pdf"',
				'name'   => 'kind 8',
				'set'    => 'kind 1 trial-witness-list',
				'after'  => 'kind 1',
				'unset'  => 'kind 1 none',
				'court'  => 'kind 1 --court',
			)
		);
		$want = array(
			'shown' => 'NYSCEF Doc. No. 5 is order, from the court\'s Document List.',
			'none'  => 'NYSCEF Doc. No. 1 has no kind.',
			'pages' => 'Trial volume.pdf is transcript, told by its pages.',
			'name'  => 'NYSCEF Doc. No. 8 is transcript, from the name of the court\'s download.',
			'set'   => 'Success: NYSCEF Doc. No. 1 is trial-witness-list, set by a person.',
			'after' => 'NYSCEF Doc. No. 1 is trial-witness-list, set by a person.',
			'unset' => 'Success: NYSCEF Doc. No. 1 has no kind, set by a person.',
			'court' => 'Success: NYSCEF Doc. No. 1 has no kind.',
		);
		if ( $want !== $said ) {
			return 'It said ' . wp_json_encode( array_diff_assoc( $said, $want ) ) . '.';
		}
		$wrong = $wp( 'kind 1 filing' . $case );
		return 0 !== $wrong->return_code && str_contains( $wrong->stderr, 'trial-minutes' ) ? true : "A kind there is none of ended with {$wrong->return_code}: {$wrong->stderr}";
	}
);

if ( $kind_case ) {
	lexbunker_forget_case( $kind_case );
}
