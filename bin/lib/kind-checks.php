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
	'A download\'s name gives a kind only when it can: a whole type, or a cut-off one that has reached the last word of one kind\'s type and no other\'s',
	static function () {
		$want  = array(
			// The type in the name, underscores kept, and the kind.
			'ORDER'                    => 'order',
			'DECISION_+_ORDER_ON_MOTION' => 'order',
			'ORDER___PRELIMINARY'      => 'order',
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
