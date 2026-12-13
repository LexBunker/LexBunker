<?php
/**
 * The scorecard's checks of an exported mailbox (includes/mailbox.php),
 * required by bin/scorecard.php after its checks of mail: `$check` and
 * `$mail_pdfs` are that file's, and the mail clock is the one it set. Its
 * own case is forgotten by then, so the folder is read again as a case for
 * these checks, and forgotten after the last of them.
 *
 * @package LexBunker
 */

require_once __DIR__ . '/generated-mailbox.php';
$mailed       = lexbunker_import_folder( '/cases/mailed' );
$mail_case    = is_wp_error( $mailed ) ? 0 : $mailed['case'];
$mail_held    = static function () use ( $mail_case ): array {
	return array_column( array_filter( lexbunker_papers( $mail_case ), static fn ( array $paper ): bool => (bool) $paper['mail'] ), null, 'title' );
};
$mailbox      = lexbunker_generated_mailbox( WP_CONTENT_DIR . '/scorecard-mailbox', $mail_pdfs[0] );
$mailbox_find = static function ( string $who, array $roles = array( 'from', 'to', 'cc' ), string $since = '', string $until = '', string $keyword = '' ) use ( $mailbox ) {
	$asked = lexbunker_mail_who( $who );
	$found = is_wp_error( $asked ) ? $asked : lexbunker_mailbox_find( $mailbox, $asked, $roles, $since, $until, $keyword );
	return is_wp_error( $found ) ? $found->get_error_message() : array_column( $found['messages'], 'subject' );
};

$check(
	'mailbox-find',
	'Mail',
	'An exported mailbox is searched by address as From, To or Cc, by several addresses and by a whole domain, between days and by a word; a message in two of its files is one, and what an answer quotes is no message',
	static function () use ( $mailbox_find ) {
		$counsel = array( 'Second half past one', 'First half past one', 'Re: Re: Hearing on the motion', 'Hearing on the motion', 'After the clocks change', 'Before the clocks change' );
		$got     = array(
			'from'          => $mailbox_find( GENERATED_MAIL_COUNSEL, array( 'from' ) ),
			'to'            => $mailbox_find( GENERATED_MAIL_COUNSEL, array( 'to' ) ),
			'cc'            => $mailbox_find( GENERATED_MAIL_COUNSEL, array( 'cc' ) ),
			'all three'     => count( (array) $mailbox_find( strtoupper( GENERATED_MAIL_COUNSEL ) ) ),
			'two addresses' => $mailbox_find( GENERATED_MAIL_OTHER . ', ' . GENERATED_MAIL_CLERK, array( 'from' ) ),
			'a domain'      => count( (array) $mailbox_find( '@poe-law.example', array( 'from' ) ) ),
			'part of one'   => $mailbox_find( 'am@poe-law.example' ),
			'days'          => $mailbox_find( GENERATED_MAIL_COUNSEL, array( 'from', 'to', 'cc' ), '2031-03-11', '2031-03-12' ),
			'a word'        => $mailbox_find( GENERATED_MAIL_COUNSEL, array( 'from', 'to', 'cc' ), '', '', 'NINTH' ),
			'no domain'     => $mailbox_find( 'poe-law.example' ),
		);
		$want    = array(
			'from'          => $counsel,
			'to'            => array( 'Notes for Thursday', 'Re: Hearing on the motion' ),
			'cc'            => array( 'Decision entered' ),
			'all three'     => 9,
			'two addresses' => array( 'Lunch', 'Decision entered' ),
			'a domain'      => 7,
			'part of one'   => array(),
			'days'          => array( 'Decision entered', 'Re: Re: Hearing on the motion', 'Re: Hearing on the motion' ),
			// The answer quotes the word, and so holds it; the quoted lines are not a third message.
			'a word'        => array( 'Re: Hearing on the motion', 'Hearing on the motion' ),
			'no domain'     => 'Give whole email addresses, such as name@example.com, or a whole domain, such as @example.com.',
		);
		foreach ( $want as $what => $value ) {
			if ( $got[ $what ] !== $value ) {
				return "Asked by {$what}, the export gave " . wp_json_encode( $got[ $what ] ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		return true;
	}
);

$check(
	'mailbox-reads',
	'Mail',
	'Each message of an export says when it was sent on the mail clock, across both changes of the clocks, what was attached without the picture in a signature, and what in the file is not a message',
	static function () use ( $mailbox ) {
		$found = lexbunker_mailbox_find( $mailbox, array( '@poe-law.example', GENERATED_MAIL_CLIENT ), array( 'from', 'to', 'cc' ) );
		$rows  = array_column( $found['messages'], null, 'subject' );
		// Asked for counsel alone, as the client: the answer to the hearing was answered in turn, the notes never were, and the first message's conversation is told though it is not the client's.
		$mine  = array_column( lexbunker_mailbox_find( $mailbox, array( GENERATED_MAIL_COUNSEL ), array( 'from', 'to', 'cc' ), '', '', '', array( GENERATED_MAIL_CLIENT ) )['messages'], 'answered', 'subject' );
		$got   = array(
			'sent'        => array_map( static fn ( string $subject ): string => $rows[ $subject ]['sent'] ?? '', array( 'Before the clocks change', 'After the clocks change', 'First half past one', 'Second half past one' ) ),
			'order'       => array_slice( array_keys( $rows ), 0, 2 ),
			'attachments' => array( $rows['Hearing on the motion']['attachments'] ?? null, $rows['Decision entered']['attachments'] ?? null, $rows['Lunch']['attachments'] ?? null ),
			'thread'      => array_map( static fn ( string $subject ): bool => ( $rows[ $subject ]['thread'] ?? '' ) === lexbunker_mailbox_id( 'hearing@poe-law.example' ), array( 'Re: Hearing on the motion', 'Re: Re: Hearing on the motion', 'Lunch' ) ),
			'answered'    => array( $mine['Re: Hearing on the motion'], $mine['Notes for Thursday'], $mine['Hearing on the motion'], $rows['Notes for Thursday']['answered'] ),
			'box'         => array( $rows['Re: Hearing on the motion']['box'] ?? '', $rows['Notes for Thursday']['box'] ?? '' ),
			'unread'      => count( $found['unread'] ),
		);
		$want  = array(
			'sent'        => array( '2031-03-09 01:30', '2031-03-09 03:30', '2031-11-02 01:30', '2031-11-02 01:30' ),
			// The same minute on the wall, an hour apart: the later one is the newer.
			'order'       => array( 'Second half past one', 'First half past one' ),
			'attachments' => array( 2, 1, 0 ),
			'thread'      => array( true, true, false ),
			'answered'    => array( true, false, null, null ),
			'box'         => array( 'Inbox.mbox', 'Notes for Thursday.eml' ),
			'unread'      => 1,
		);
		foreach ( $want as $what => $value ) {
			if ( $got[ $what ] !== $value ) {
				return "The {$what} came as " . wp_json_encode( $got[ $what ] ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		$line = '';
		foreach ( lexbunker_mailbox_each( lexbunker_mailbox_files( $mailbox ) ) as $one ) {
			$line = preg_match( '/^>*From here on.*$/m', $one['raw'], $said ) ? $said[0] : $line;
		}
		return 'From here on, write to me and not the clerk.' === $line ? true : "The line that begins \"From \" was read as \"{$line}\".";
	}
);

$check(
	'mailbox-add',
	'Mail',
	'Only the messages chosen from an export are added, as a message from Mail is: its PDF read as a paper under its own name in any alphabet, added twice it is added once, and the export is as it was',
	static function () use ( $mailbox, $mail_case, $mail_held ) {
		$mark  = static function () use ( $mailbox ): string {
			$said = array();
			foreach ( lexbunker_mailbox_files( $mailbox ) as $file ) {
				$said[] = $file . ':' . hash_file( 'sha256', $file ) . ':' . filemtime( $file );
			}
			return implode( "\n", $said );
		};
		$was   = $mark();
		$held  = count( $mail_held() );
		$found = lexbunker_mailbox_find( $mailbox, array( GENERATED_MAIL_COUNSEL ), array( 'cc' ) );
		$id    = $found['messages'][0]['id'] ?? '';
		$first = lexbunker_add_mailbox( $mail_case, $mailbox, array( $id, 'no-such-one' ) );
		$again = lexbunker_add_mailbox( $mail_case, $mailbox, array( $id ) );
		if ( is_wp_error( $first ) || is_wp_error( $again ) ) {
			return 'Adding answered: ' . ( is_wp_error( $first ) ? $first : $again )->get_error_message();
		}
		if ( 1 !== count( $first['added'] ) || 1 !== count( $first['failed'] ) || 'no-such-one' !== $first['failed'][0]['id'] || array() !== $again['added'] || 1 !== $again['kept'] ) {
			return 'The first adding answered ' . wp_json_encode( $first ) . ' and the second ' . wp_json_encode( $again ) . '.';
		}
		$now  = $mail_held();
		$mail = lexbunker_mail_envelope( $first['added'][0] );
		if ( count( $now ) !== $held + 1 || ! isset( $now['Decision entered'] ) ) {
			return 'The case now holds the messages ' . implode( ', ', array_keys( $now ) ) . '.';
		}
		if ( GENERATED_MAIL_CLERK !== $mail['from']['address'] || '2031-03-12T16:00:00-04:00' !== $mail['sent'] || GENERATED_MAIL_COUNSEL !== ( $mail['cc'][0]['address'] ?? '' ) ) {
			return 'The message was kept as ' . wp_json_encode( $mail ) . '.';
		}
		$pdf = $mail['attachments'][0] ?? array();
		if ( GENERATED_MAILBOX_FOREIGN !== ( $pdf['name'] ?? '' ) || 'kept' !== $pdf['state'] || preg_replace( '/\.pdf$/', '', GENERATED_MAILBOX_FOREIGN ) !== get_the_title( (int) $pdf['paper'] ) ) {
			return 'Its attachment was kept as ' . wp_json_encode( $pdf, JSON_UNESCAPED_UNICODE ) . '.';
		}
		$gone = lexbunker_remove_mail( $first['added'][0] );
		if ( is_wp_error( $gone ) || count( $mail_held() ) !== $held ) {
			return 'The message could not be taken out of the case again.';
		}
		return $was === $mark() ? true : 'A file of the export changed while it was read.';
	}
);

$check(
	'mail-extract',
	'Mail',
	'The files attached to a case\'s mail are written to one folder under the names their senders gave them, in any alphabet, each listed with its message and its SHA-256; a signature\'s picture only when asked for; and written twice the folder is the same',
	static function () use ( $mailbox, $mail_case, $mail_pdfs ) {
		$folder = WP_CONTENT_DIR . '/scorecard-extract';
		$found  = lexbunker_mailbox_find( $mailbox, array( GENERATED_MAIL_COUNSEL ), array( 'from', 'cc' ), '2031-03-10', '2031-03-12' );
		$added  = lexbunker_add_mailbox( $mail_case, $mailbox, array_column( $found['messages'], 'id' ) );
		if ( is_wp_error( $added ) || 3 !== count( $added['added'] ) ) {
			return 'The three messages could not be added: ' . wp_json_encode( is_wp_error( $added ) ? $added->get_error_message() : $added ) . '.';
		}
		$mark = static function () use ( $folder ): string {
			$said = array();
			foreach ( array_diff( scandir( $folder ), array( '.', '..' ) ) as $name ) {
				$said[] = $name . ':' . hash_file( 'sha256', "{$folder}/{$name}" );
			}
			return implode( "\n", $said );
		};
		try {
			$who   = array( GENERATED_MAIL_CLERK );
			$first = lexbunker_mail_extract( $mail_case, $folder, $who );
			if ( is_wp_error( $first ) ) {
				return 'Writing answered: ' . $first->get_error_message();
			}
			$was    = $mark();
			$stamps = array_map( 'filemtime', glob( "{$folder}/2031*" ) );
			$again  = lexbunker_mail_extract( $mail_case, $folder, $who );
			$pdf    = hash_file( 'sha256', $mail_pdfs[0] );
			$names  = array_column( $first['rows'], 'file' );
			$want   = array(
				'2031-03-10 1432 ' . substr( sha1( 'hearing@poe-law.example' ), 0, 8 ) . ' Order to show cause.pdf',
				'2031-03-10 1432 ' . substr( sha1( 'hearing@poe-law.example' ), 0, 8 ) . ' Draft affidavit.docx',
				'2031-03-12 1600 ' . substr( sha1( 'decision@court.example' ), 0, 8 ) . ' ' . GENERATED_MAILBOX_FOREIGN,
			);
			if ( $names !== $want || 2 !== $first['messages'] || 3 !== $first['written'] || 0 !== $first['errors'] ) {
				return 'For the clerk\'s two messages the folder was given ' . wp_json_encode( $names, JSON_UNESCAPED_UNICODE ) . " from {$first['messages']} messages.";
			}
			foreach ( $want as $name ) {
				if ( ! is_file( "{$folder}/{$name}" ) ) {
					return "{$name} is listed and not in the folder.";
				}
			}
			$row = $first['rows'][2];
			if ( $pdf !== $row['sha256'] || $pdf !== hash_file( 'sha256', "{$folder}/{$want[2]}" ) || GENERATED_MAIL_CLERK !== $row['from'] || 'decision@court.example' !== $row['message_id'] || '2031-03-12T16:00:00-04:00' !== $row['sent'] || filesize( $mail_pdfs[0] ) !== $row['bytes'] ) {
				return 'The PDF sent with the decision is listed as ' . wp_json_encode( $row, JSON_UNESCAPED_UNICODE ) . '.';
			}
			$listed = json_decode( (string) file_get_contents( "{$folder}/" . LEXBUNKER_MANIFEST_JSON ), true );
			$sheet  = array_map( 'str_getcsv', array_filter( explode( "\n", (string) file_get_contents( "{$folder}/" . LEXBUNKER_MANIFEST_CSV ) ) ) );
			if ( $listed !== $first['rows'] || LEXBUNKER_MANIFEST_COLUMNS !== $sheet[0] || 4 !== count( $sheet ) || $want[2] !== $sheet[3][0] ) {
				return 'The two lists do not say what was written: ' . count( (array) $listed ) . ' rows for a program, ' . ( count( $sheet ) - 1 ) . ' for a spreadsheet.';
			}
			if ( $was !== $mark() || array_map( 'filemtime', glob( "{$folder}/2031*" ) ) !== $stamps || $again['rows'] !== $first['rows'] ) {
				return 'Written a second time, the folder was not the same.';
			}
			$all = lexbunker_mail_extract( $mail_case, $folder, array( '@poe-law.example' ), true );
			$pic = array_values( array_filter( $all['rows'], static fn ( array $one ): bool => 'yes' === $one['inline'] ) );
			return 1 === count( $pic ) && str_ends_with( $pic[0]['file'], ' logo.png' ) && 'not really a picture' === file_get_contents( "{$folder}/{$pic[0]['file']}" ) ? true : 'Asked for the pictures too, the folder was given ' . wp_json_encode( array_column( $all['rows'], 'file' ), JSON_UNESCAPED_UNICODE ) . '.';
		} finally {
			foreach ( $added['added'] as $paper ) {
				lexbunker_remove_mail( $paper );
			}
			foreach ( is_dir( $folder ) ? array_diff( scandir( $folder ), array( '.', '..' ) ) : array() as $name ) {
				unlink( "{$folder}/{$name}" );
			}
			is_dir( $folder ) && rmdir( $folder );
		}
	}
);

$check(
	'mail-export',
	'Mail',
	'A case\'s mail is written out oldest first: each message a PDF that reads back as who, when, the subject and its words, with the message itself beside it; one PDF of them all with a bookmark each; the same bytes a second time; and nothing written into the case\'s folder is read back as a paper',
	static function () use ( $mailbox, $mail_case ) {
		$home  = (string) get_term_meta( $mail_case, 'folder', true );
		$found = lexbunker_mailbox_find( $mailbox, array( GENERATED_MAIL_COUNSEL ), array( 'from', 'to', 'cc' ), '2031-03-10', '2031-03-12' );
		$added = lexbunker_add_mailbox( $mail_case, $mailbox, array_column( $found['messages'], 'id' ) );
		if ( is_wp_error( $added ) || 4 !== count( $added['added'] ) ) {
			return 'The four messages could not be added: ' . wp_json_encode( is_wp_error( $added ) ? $added->get_error_message() : $added ) . '.';
		}
		$folder = "{$home}/" . LEXBUNKER_EXPORT_FOLDER . '/' . GENERATED_MAIL_COUNSEL;
		$byhand = "{$home}/" . LEXBUNKER_EXPORT_FOLDER . '/Printed by hand.pdf';
		$wipe   = static function ( string $dir ) use ( &$wipe ): void {
			foreach ( is_dir( $dir ) ? array_diff( scandir( $dir ), array( '.', '..' ) ) : array() as $name ) {
				is_dir( "{$dir}/{$name}" ) ? $wipe( "{$dir}/{$name}" ) : unlink( "{$dir}/{$name}" );
			}
			is_dir( $dir ) && rmdir( $dir );
		};
		$mark   = static function () use ( $folder ): string {
			$said = array();
			foreach ( array_diff( scandir( $folder ), array( '.', '..' ) ) as $name ) {
				$said[] = $name . ':' . hash_file( 'sha256', "{$folder}/{$name}" ) . ':' . filemtime( "{$folder}/{$name}" );
			}
			return implode( "\n", $said );
		};
		try {
			$papers = count( lexbunker_papers( $mail_case ) );
			$first  = lexbunker_mail_export( $mail_case, '', array( GENERATED_MAIL_COUNSEL ), true );
			if ( is_wp_error( $first ) ) {
				return 'Writing answered: ' . $first->get_error_message();
			}
			if ( $folder !== $first['folder'] || 4 !== $first['messages'] || 0 !== $first['errors'] ) {
				return "Four messages were to be written to {$folder}; {$first['messages']} were, to {$first['folder']}, with {$first['errors']} not written.";
			}
			$kinds = implode( ' ', array_map( static fn ( array $row ): string => $row['kind'], $first['rows'] ) );
			if ( 'message original attachment attachment message original message original message original attachment combined' !== $kinds ) {
				return "The files written were, in order: {$kinds}.";
			}
			$was   = $mark();
			$again = lexbunker_mail_export( $mail_case, '', array( GENERATED_MAIL_COUNSEL ), true );
			if ( $was !== $mark() || $again['rows'] !== $first['rows'] ) {
				return 'Written a second time, the folder was not the same.';
			}
			$stem = '2031-03-10 1432 ' . substr( sha1( 'hearing@poe-law.example' ), 0, 8 ) . ' Hearing on the motion';
			$one  = $first['rows'][0];
			$kept = (string) get_post_meta( $added['added'][ array_search( 'Hearing on the motion', array_map( 'get_the_title', $added['added'] ), true ) ], '_lexbunker_path', true );
			if ( "{$stem}.pdf" !== $one['file'] || "{$stem}.eml" !== $first['rows'][1]['file'] || ! hash_equals( hash_file( 'sha256', $kept ), hash_file( 'sha256', "{$folder}/{$stem}.eml" ) ) || hash_file( 'sha256', "{$folder}/{$stem}.pdf" ) !== $one['sha256'] ) {
				return 'The first message was written as ' . wp_json_encode( array( $one['file'], $first['rows'][1]['file'] ) ) . ', or the message beside it is not the one the site kept.';
			}
			// Read back by the reader every paper is read with.
			$words = (string) ( lexbunker_pdf_pages( "{$folder}/{$stem}.pdf" )[0] ?? '' );
			foreach ( array( 'From: Sam Poe <' . GENERATED_MAIL_COUNSEL . '>', 'To: Jane Q Roe <' . GENERATED_MAIL_CLIENT . '>', 'Cc: ' . GENERATED_MAIL_CLERK, 'Date: Mon, 10 Mar 2031 14:32:05 -0400', 'Subject: Hearing on the motion', 'Attachments: Order to show cause.pdf, Draft affidavit.docx', 'The hearing is set for the ninth.', 'From here on, write to me and not the clerk.', 'Page 1 of 1' ) as $line ) {
				if ( ! str_contains( $words, $line ) ) {
					return "The message's PDF does not read back \"{$line}\"; it reads: " . substr( $words, 0, 400 );
				}
			}
			$all   = (string) file_get_contents( "{$folder}/" . LEXBUNKER_EXPORT_COMBINED_NAME );
			$order = array_map( static fn ( string $page ): string => preg_match( '/^Subject: (.*)$/m', $page, $said ) ? trim( $said[1] ) : '', lexbunker_pdf_pages( "{$folder}/" . LEXBUNKER_EXPORT_COMBINED_NAME ) );
			if ( array( 'Hearing on the motion', 'Re: Hearing on the motion', 'Re: Re: Hearing on the motion', 'Decision entered' ) !== $order || 4 !== substr_count( $all, '/Title <FEFF' ) || ! str_contains( $all, '/Outlines' ) ) {
				return 'The one PDF of them all holds, in order, ' . wp_json_encode( $order ) . ' with ' . substr_count( $all, '/Title <FEFF' ) . ' bookmarks.';
			}
			// Whatever is written next, the folder holds what its list names: nothing an export wrote is ever read back as a paper.
			$reads = static function () use ( $home, $mail_case ): int {
				lexbunker_import_folder( $home );
				return count( lexbunker_papers( $mail_case ) );
			};
			lexbunker_mail_extract( $mail_case, $folder, array( GENERATED_MAIL_COUNSEL ) );
			if ( $reads() !== $papers || ! is_file( "{$folder}/{$stem}.pdf" ) || ! is_file( "{$folder}/" . LEXBUNKER_EXPORT_COMBINED_NAME ) ) {
				return 'With the attachments written again alone, the messages written before were lost, or read back as papers.';
			}
			lexbunker_mail_export( $mail_case, '', array( GENERATED_MAIL_COUNSEL ) );
			if ( $reads() !== $papers || is_file( "{$folder}/" . LEXBUNKER_EXPORT_COMBINED_NAME ) ) {
				return 'Written again without the one PDF of them all, that PDF was left, or read back as a paper.';
			}
			$decision = array_search( 'Decision entered', array_map( 'get_the_title', $added['added'] ), true );
			$with     = count( lexbunker_remove_mail( $added['added'][ $decision ] )['removed'] );
			$papers  -= $with;
			$left     = lexbunker_mail_export( $mail_case, '', array( GENERATED_MAIL_COUNSEL ) );
			if ( $reads() !== $papers || 3 !== $left['messages'] || glob( "{$folder}/2031-03-12*" ) ) {
				return 'With a message taken out of the case and the rest written again, its files were left: ' . wp_json_encode( array_map( 'basename', (array) glob( "{$folder}/2031-03-12*" ) ), JSON_UNESCAPED_UNICODE ) . '.';
			}
			// A PDF a person put there by hand is the court's, or theirs: it is read. What the export wrote is not.
			copy( "{$folder}/{$stem}.pdf", $byhand );
			$reread = lexbunker_import_folder( $home );
			$now    = array_column( lexbunker_papers( $mail_case ), 'file' );
			if ( is_wp_error( $reread ) || count( $now ) !== $papers + 1 || ! in_array( 'Printed by hand.pdf', $now, true ) ) {
				return 'Read again, the folder gave ' . ( count( $now ) - $papers ) . ' new papers where the one put there by hand was looked for.';
			}
			return true;
		} finally {
			$wipe( "{$home}/" . LEXBUNKER_EXPORT_FOLDER );
			lexbunker_import_folder( $home );
			foreach ( $added['added'] as $paper ) {
				get_post( $paper ) && lexbunker_remove_mail( $paper );
			}
		}
	}
);

$check(
	'mailbox-screen',
	'Mail',
	'The screen looks in an exported mailbox as it looks in Mail, by the same routes: found by a domain and a word, added by the short name the search gave, and refused to an application password',
	static function () use ( $mailbox, $mail_case, $mail_ask, $mail_held ) {
		global $wp_rest_application_password_uuid;
		$find  = array(
			'case'    => $mail_case,
			'address' => '@poe-law.example',
			'keyword' => 'ninth',
			'mailbox' => $mailbox,
		);
		$found = $mail_ask( 'GET', '/mail/find', $find );
		$rows  = 200 === $found->get_status() ? $found->get_data()['messages'] : array();
		if ( array( 'Re: Hearing on the motion', 'Hearing on the motion' ) !== array_column( $rows, 'subject' ) || isset( $rows[0]['key'] ) || 0 !== $rows[0]['paper'] ) {
			return 'The route answered ' . $found->get_status() . ' with ' . wp_json_encode( array_column( $rows, 'subject' ) ) . '.';
		}
		$add = array(
			'case'    => $mail_case,
			'ids'     => array( $rows[1]['id'] ),
			'mailbox' => $mailbox,
		);
		try {
			$wp_rest_application_password_uuid = 'scorecard';
			$refused                           = array( $mail_ask( 'GET', '/mail/find', $find )->get_status(), $mail_ask( 'POST', '/mail/add', $add )->get_status() );
		} finally {
			$wp_rest_application_password_uuid = null;
		}
		if ( array( 403, 403 ) !== $refused || $mail_held() ) {
			return 'With an application password the routes answered ' . implode( ' and ', $refused ) . '.';
		}
		$added = $mail_ask( 'POST', '/mail/add', $add );
		$said  = $added->get_data();
		$again = $mail_ask( 'GET', '/mail/find', $find )->get_data()['messages'];
		try {
			if ( 200 !== $added->get_status() || 1 !== count( $said['added'] ) || ! isset( $mail_held()['Hearing on the motion'] ) || $said['added'][0] !== $again[1]['paper'] ) {
				return 'Adding by the route answered ' . $added->get_status() . ': ' . wp_json_encode( $said ) . '.';
			}
			return 404 === $mail_ask( 'GET', '/mail/find', array( 'mailbox' => '/no/such/place' ) + $find )->get_status() ? true : 'A path that is not there was not refused as one.';
		} finally {
			foreach ( $said['added'] ?? array() as $paper ) {
				lexbunker_remove_mail( (int) $paper );
			}
		}
	}
);

lexbunker_forget_case( $mail_case );
