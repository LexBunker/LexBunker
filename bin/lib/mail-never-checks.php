<?php
/**
 * The scorecard's checks of the addresses a case never takes mail from
 * (includes/mail-never.php) on the made-up Apple Mail store, required by
 * bin/scorecard.php after the checks of Update: `$check`, `$mail_ask`,
 * `$mail_update_press` and `$wp` are that file's. The cases are their own,
 * made here and forgotten after.
 *
 * @package LexBunker
 */

/** The made-up case for a check, made and forgotten with it. */
$mail_never_case = static function ( string $name ): int {
	$term = wp_insert_term( $name, LEXBUNKER_CASE );
	return is_wp_error( $term ) ? 0 : (int) $term['term_id'];
};

$check(
	'mail-never-store',
	'Mail',
	'A case that never takes mail naming an address refuses it from Apple Mail: the list marks each message that names it and leaves it listed, adding refuses it and counts it, Update refuses it and counts it, the same address in capitals or as a whole domain does the same, and a message already held stays when the address is listed later',
	static function () use ( $mail_never_case, $mail_ask, $mail_update_press ) {
		$id    = $mail_never_case( 'Mail never store case' );
		$out   = true;
		$list  = static fn (): array => $mail_ask( 'GET', '/mail/find', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL ) )->get_data()['messages'];
		$names = static function () use ( $list ): array {
			$out = array();
			foreach ( $list() as $message ) {
				$out[ $message['id'] ] = ! empty( $message['refused'] );
			}
			return $out;
		};
		if ( array_filter( $names() ) ) {
			$out = 'A message was marked refused before any address was listed.';
		}
		$ids = array_keys( $names() );
		// One message first, so the case holds a message that names the address before it is listed: one the address is on and Mail has downloaded.
		$probe = array_values( array_filter( lexbunker_mail_find( GENERATED_MAIL_COUNSEL, LEXBUNKER_MAIL_ROLES, '', '', '', array( GENERATED_MAIL_CLERK ) )['messages'], static fn ( array $message ): bool => $message['refused'] && 'absent' !== $message['on_disk'] ) );
		$first = $probe ? lexbunker_add_mail( $id, array( $probe[0]['id'] ) ) : array( 'added' => array() );
		$kept  = lexbunker_mail_keys( $id );
		$said  = $mail_ask( 'POST', '/mail/never', array( 'case' => $id, 'add' => strtoupper( GENERATED_MAIL_CLERK ) . ', @nobody.example' ) );
		$data  = $said->get_data();
		if ( true === $out && ( 200 !== $said->get_status() || array( GENERATED_MAIL_CLERK, '@nobody.example' ) !== $data['never'] ) ) {
			$out = 'The list kept: ' . wp_json_encode( $data ) . '.';
		}
		$marked = array_keys( array_filter( $names() ) );
		if ( true === $out && ( ! $marked || count( $marked ) === count( $ids ) ) ) {
			$out = 'The list marked ' . count( $marked ) . ' of ' . count( $ids ) . ' messages.';
		}
		if ( true === $out && ( lexbunker_mail_keys( $id ) !== $kept || $first['added'] !== array_values( $kept ) ) ) {
			$out = 'A message held before the address was listed was removed.';
		}
		$add   = $mail_ask( 'POST', '/mail/add', array( 'case' => $id, 'ids' => $ids ) )->get_data();
				$held  = count( lexbunker_mail_keys( $id ) );
		// The one already held was never offered again; the marked ones are refused, the rest added or failed, none lost.
		if ( true === $out && ( $add['refused'] < 1 || $add['added'] === array() || $add['refused'] + count( $add['added'] ) + $add['kept'] + count( $add['failed'] ) !== count( $ids ) || $held !== 1 + count( $add['added'] ) ) ) {
			$out = 'Adding every message listed: ' . wp_json_encode( array_diff_key( $add, array( 'papers' => 1 ) ) ) . ", the case holds {$held}.";
		}
		// Update, for an address kept for the case.
		$mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL ) );
		$sum = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
		if ( true === $out && ( 200 !== $sum['status'] || 0 !== $sum['added'] || count( lexbunker_mail_keys( $id ) ) !== $held ) ) {
			$out = 'Update after the address was listed: ' . wp_json_encode( $sum ) . '.';
		}
		// The count of what Mail held leaves out what the case will never hold, so the address is not reported as missing mail.
		$record = lexbunker_mail_coverage_records( $id )[ GENERATED_MAIL_COUNSEL ] ?? array();
		if ( true === $out && ( $record['matches'] ?? 0 ) !== count( $ids ) - count( $marked ) ) {
			$out = 'The count of what Mail held: ' . wp_json_encode( $record ) . ', and ' . count( $marked ) . ' of ' . count( $ids ) . ' are refused.';
		}
		// A new case, a fresh Update: the refused are counted, not added.
		$other = $mail_never_case( 'Mail never update case' );
		$mail_ask( 'POST', '/mail/never', array( 'case' => $other, 'add' => '@court.example' ) );
		$mail_ask( 'POST', '/mail/keep', array( 'case' => $other, 'address' => GENERATED_MAIL_COUNSEL ) );
		$again = $mail_update_press( $other, GENERATED_MAIL_COUNSEL );
		$rows  = lexbunker_mail_update_case( $other, GENERATED_MAIL_COUNSEL );
		if ( true === $out && ( 200 !== $again['status'] || $again['added'] < 1 || is_wp_error( $rows ) || count( lexbunker_mail_keys( $other ) ) !== $again['added'] ) ) {
			$out = 'Update with a domain listed: ' . wp_json_encode( $again ) . '.';
		}
		// Taken off, a message is added.
		$mail_ask( 'POST', '/mail/never', array( 'case' => $other, 'remove' => '@COURT.example' ) );
		$back = $mail_ask( 'GET', '/mail/never', array( 'case' => $other ) )->get_data();
		if ( true === $out && array() !== $back['never'] ) {
			$out = 'The list after taking off the domain: ' . wp_json_encode( $back ) . '.';
		}
		if ( true === $out && $mail_ask( 'POST', '/mail/never', array( 'case' => $other, 'add' => 'not an address' ) )->get_status() !== 400 ) {
			$out = 'An address that is not one was listed.';
		}
		lexbunker_forget_case( $id );
		lexbunker_forget_case( $other );
		return $out;
	}
);

$check(
	'mail-never-bcc-except-cli',
	'Mail',
	'A message that names a listed address only in its Bcc is refused when added, and an address given with --except for one command leaves its messages out of the list and out of an add without being kept; the command line lists, adds and takes off the list and says how many held messages name it',
	static function () use ( $mail_never_case, $mail_ask, $wp ) {
		$box = sys_get_temp_dir() . '/lbmail-never-' . wp_generate_password( 8, false );
		mkdir( $box );
		$write = static function ( string $id, string $extra ) use ( $box ): void {
			$head = "From: jane@example.test\r\nTo: sam@lawfirm.example\r\n{$extra}Subject: Note {$id}\r\nDate: Mon, 3 Mar 2031 10:00:00 -0500\r\nMessage-ID: <{$id}@example.test>\r\nContent-Type: text/plain\r\n\r\nHello.\r\n";
			file_put_contents( "{$box}/{$id}.eml", $head ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		$write( 'plain', '' );
		$write( 'blind', "Bcc: Privileged <lawyer@example.test>\r\n" );
		$write( 'copied', "Cc: lawyer@example.test\r\n" );
		$id  = $mail_never_case( 'Mail never cli case' );
		$out = true;
		$ran = $wp( "mail {$id} --never=LAWYER@example.test" );
		if ( 0 !== $ran->return_code || ! str_contains( $ran->stdout, 'never adding mail naming lawyer@example.test' ) ) {
			$out = 'Listing an address: ' . substr( $ran->stdout . $ran->stderr, 0, 200 );
		}
		$ran = $wp( "mail {$id} --never-list" );
		if ( true === $out && ! str_contains( $ran->stdout, 'lawyer@example.test' ) ) {
			$out = 'Printing the list: ' . substr( $ran->stdout, 0, 200 );
		}
		$ids   = array();
		$marks = array();
		$found = lexbunker_mailbox_find( $box, array( 'jane@example.test' ), array( 'from' ), '', '', '', array(), lexbunker_mail_never( $id ) );
		foreach ( $found['messages'] as $message ) {
			$ids[ $message['subject'] ] = $message['id'];
			$marks[ $message['subject'] ] = $message['refused'];
		}
		ksort( $marks );
		// The Cc is known to the list; the Bcc is known only to the add.
		if ( true === $out && array( 'Note blind' => false, 'Note copied' => true, 'Note plain' => false ) !== $marks ) {
			$out = 'The list marked: ' . wp_json_encode( $marks ) . '.';
		}
		$tally = lexbunker_add_mailbox( $id, $box, array_values( $ids ) );
		if ( true === $out && ( 2 !== $tally['refused'] || 1 !== count( $tally['added'] ) ) ) {
			$out = 'Adding by an export: ' . wp_json_encode( $tally ) . '.';
		}
		// Update from the export: the Cc is passed over by the list, the Bcc by the add, and both are counted.
		$third = $mail_never_case( 'Mail never update box case' );
		$mail_ask( 'POST', '/mail/never', array( 'case' => $third, 'add' => 'lawyer@example.test' ) );
		$mail_ask( 'POST', '/mail/keep', array( 'case' => $third, 'address' => 'jane@example.test', 'roles' => array( 'from' ) ) );
		$rows = lexbunker_mail_update_case( $third, 'jane@example.test', $box );
		if ( true === $out && ( is_wp_error( $rows ) || 1 !== $rows[0]['added'] || 2 !== $rows[0]['refused'] || 1 !== count( lexbunker_mail_keys( $third ) ) ) ) {
			$out = 'Update from an export: ' . wp_json_encode( $rows ) . '.';
		}
		lexbunker_forget_case( $third );
		// --except, once: the list leaves it out and an add refuses it, and nothing is kept.
		$other = $mail_never_case( 'Mail never except case' );
		$ran   = $wp( "mail {$other} --mailbox={$box} --address=jane@example.test --format=csv --except=sam@lawfirm.example" );
		if ( true === $out && ( 0 !== $ran->return_code || str_contains( $ran->stdout, 'Note' ) || array() !== lexbunker_mail_never( $other ) ) ) {
			$out = 'The list with --except: ' . substr( $ran->stdout . $ran->stderr, 0, 200 );
		}
		$tally = lexbunker_add_mailbox( $other, $box, array_values( $ids ), false, array( 'sam@lawfirm.example' ) );
		if ( true === $out && ( 3 !== $tally['refused'] || $tally['added'] ) ) {
			$out = 'Adding with an address to leave out: ' . wp_json_encode( $tally ) . '.';
		}
		// A message held that names an address listed later stays, and the command says so and how to remove it.
		lexbunker_add_mailbox( $other, $box, array( $ids['Note plain'] ) );
		$ran = $wp( "mail {$other} --never=jane@example.test" );
		if ( true === $out && ( 1 !== count( lexbunker_mail_keys( $other ) ) || ! str_contains( $ran->stderr . $ran->stdout, '1 message already in the case names an address on the list and stays' ) || ! str_contains( $ran->stderr, '--remove=' ) ) ) {
			$out = 'Listing an address a held message names: ' . substr( $ran->stdout . $ran->stderr, 0, 300 );
		}
		$ran = $wp( "mail {$other} --allow=jane@example.test" );
		if ( true === $out && array() !== lexbunker_mail_never( $other ) ) {
			$out = 'The address was not taken off: ' . substr( $ran->stdout . $ran->stderr, 0, 200 );
		}
		array_map( 'unlink', glob( "{$box}/*.eml" ) ?: array() );
		rmdir( $box );
		lexbunker_forget_case( $id );
		lexbunker_forget_case( $other );
		return $out;
	}
);
