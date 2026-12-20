<?php
/**
 * The scorecard's checks of how found mail is named and counted: a message
 * Mail's index gives no Message-ID, and mail counted by address. Required
 * by bin/scorecard.php after the Update checks: `$check`, `$mail_ask` and the
 * made-up Apple Mail store are that file's. The case is its own, made here and
 * forgotten after, and the index is put back as it was.
 *
 * @package LexBunker
 */

$check(
	'mail-held-without-id',
	'Mail',
	'A message Mail\'s index gives no Message-ID is named from its own file: once added, the list, the dialog and Update all know the case holds it, and adding it again adds nothing',
	static function () use ( $mail_ask, $mail_made ) {
		$term = wp_insert_term( 'Mail without an id', LEXBUNKER_CASE );
		if ( is_wp_error( $term ) ) {
			return 'The case could not be made: ' . $term->get_error_message();
		}
		$case  = (int) $term['term_id'];
		$index = new PDO( 'sqlite:' . $mail_made['store'] . '/' . LEXBUNKER_MAIL_INDEX ); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- the made-up store's index, written as Mail writes it.
		$was   = (string) $index->query( 'SELECT g.message_id_header FROM messages m JOIN message_global_data g ON g.ROWID = m.global_message_id WHERE m.ROWID = 1005' )->fetchColumn();
		$index->exec( 'UPDATE message_global_data SET message_id_header = NULL WHERE ROWID = ( SELECT global_message_id FROM messages WHERE ROWID = 1005 )' );
		$said = static function () use ( $case, $mail_ask ): string {
			$one  = array_column( lexbunker_mail_find( GENERATED_MAIL_OTHER, array( 'from' ) )['messages'], null, 'id' )[1005] ?? array();
			$held = lexbunker_mail_keys( $case );
			$row  = array_column( (array) ( $mail_ask( 'GET', '/mail/find', array( 'case' => $case, 'address' => GENERATED_MAIL_OTHER, 'from' => 1 ) )->get_data()['messages'] ?? array() ), null, 'id' )[1005] ?? array();
			return ( $one['key'] ?? '?' ) . ' / ' . ( isset( $held[ $one['key'] ?? '' ] ) ? 'held' : 'not held' ) . ' / dialog paper ' . ( $row['paper'] ?? '?' );
		};
		try {
			$before = $said();
			if ( 'm1005@poe-law.example / not held / dialog paper 0' !== $before ) {
				return "Before it is added, the message is named and held as: {$before}.";
			}
			$first = lexbunker_add_mail( $case, array( 1005 ) );
			$again = lexbunker_add_mail( $case, array( 1005 ) );
			if ( 1 !== count( $first['added'] ) || array() !== $again['added'] || 1 !== $again['kept'] ) {
				return 'Added twice, it gave ' . wp_json_encode( $first ) . ' and then ' . wp_json_encode( $again );
			}
			$after = $said();
			$paper = (int) $first['added'][0];
			if ( "m1005@poe-law.example / held / dialog paper {$paper}" !== $after ) {
				return "Once added, the message is named and held as: {$after}.";
			}
			lexbunker_mail_keep_address( $case, GENERATED_MAIL_OTHER, array( 'from' ) );
			$update = $mail_ask( 'POST', '/mail/update', array( 'case' => $case, 'address' => GENERATED_MAIL_OTHER, 'offset' => 0 ) )->get_data();
			if ( 0 !== ( $update['added'] ?? -1 ) || 1 !== ( $update['held'] ?? 0 ) + ( $update['kept'] ?? 0 ) ) {
				return 'Update for its address answered ' . wp_json_encode( $update );
			}
			return 1 === count( lexbunker_mail_keys( $case ) ) ? true : 'The case holds ' . count( lexbunker_mail_keys( $case ) ) . ' messages, not 1.';
		} finally {
			$index->prepare( 'UPDATE message_global_data SET message_id_header = ? WHERE ROWID = ( SELECT global_message_id FROM messages WHERE ROWID = 1005 )' )->execute( array( $was ) );
			$index = null;
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'mail-by-address',
	'Mail',
	'Mail found for a domain is counted by each address at it the mail names, the same count a search of that address alone gives, with how many the case holds and how many Mail has not downloaded',
	static function () {
		$term = wp_insert_term( 'Mail by address', LEXBUNKER_CASE );
		if ( is_wp_error( $term ) ) {
			return 'The case could not be made: ' . $term->get_error_message();
		}
		$case = (int) $term['term_id'];
		try {
			lexbunker_add_mail( $case, array( 1001 ) );
			$all  = array( 'from', 'to', 'cc' );
			$rows = lexbunker_mail_by_address( lexbunker_mail_find( '@poe-law.example', $all )['messages'], lexbunker_mail_who( '@poe-law.example' ), lexbunker_mail_keys( $case ) );
			$said = implode( ' | ', array_map( static fn ( array $row ): string => implode( ' ', $row ), $rows ) );
			if ( GENERATED_MAIL_COUNSEL . ' 6 1 1 2030-11-02 2031-03-17 | ' . GENERATED_MAIL_OTHER . ' 1 0 0 2031-03-16 2031-03-16' !== $said ) {
				return "Counted by address: {$said}.";
			}
			$alone = count( lexbunker_mail_find( GENERATED_MAIL_COUNSEL, $all )['messages'] );
			return 6 === $alone ? true : "A search of counsel's address alone finds {$alone} messages, not the 6 counted.";
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);
