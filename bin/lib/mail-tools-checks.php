<?php
/**
 * The scorecard's checks of the tools that read the mail a case holds
 * (includes/mail-tools.php), required by bin/scorecard.php after its checks
 * of mail: `$check`, `$mail_pdfs` and `$mail_ask` are that file's, and the
 * mail clock and made-up Apple Mail store are the ones it set. The case is
 * its own, made here from invented messages and forgotten after the last
 * check.
 *
 * @package LexBunker
 */

/** The made-up people. */
const MAIL_TOOLS_CLIENT = 'jane@example.test';
const MAIL_TOOLS_LAWYER = 'sam@lawfirm.example';
const MAIL_TOOLS_CLERK  = 'clerk@court.example';
const MAIL_TOOLS_ARCHIVE = 'archive@lawfirm.example';
const MAIL_TOOLS_SYSTEM = 'noreply@system.example';

$mail_tools_term = wp_insert_term( 'Mail tools case', LEXBUNKER_CASE );
$mail_tools_case = is_wp_error( $mail_tools_term ) ? 0 : (int) $mail_tools_term['term_id'];
$mail_tools_ask  = array( 'case' => 'Mail tools case' );
$mail_tools_pdf  = (string) file_get_contents( $mail_pdfs[1] );

/**
 * A message as it would be sent.
 *
 * @param array $m Its `id`, `at` (a day), `from`, `to`, `cc`, `bcc`, `subject`, `body`, `parent`, `refs` and `extra` headers, and `files`, each a name and its bytes.
 */
$mail_tools_raw = static function ( array $m ) use ( $mail_tools_pdf ): string {
	$head = array(
		'From: ' . $m['from'],
		'To: ' . implode( ', ', (array) $m['to'] ),
		'Subject: ' . $m['subject'],
		'Date: ' . ( new DateTimeImmutable( $m['at'] . ' 10:00:00', new DateTimeZone( 'America/New_York' ) ) )->format( 'D, j M Y H:i:s O' ),
		'Message-ID: <' . $m['id'] . '@example.test>',
		'MIME-Version: 1.0',
	);
	foreach ( array(
		'Cc'          => $m['cc'] ?? array(),
		'Bcc'         => $m['bcc'] ?? array(),
	) as $name => $people ) {
		$head = $people ? array_merge( $head, array( "{$name}: " . implode( ', ', $people ) ) ) : $head;
	}
	if ( isset( $m['parent'] ) ) {
		$head[] = 'In-Reply-To: <' . $m['parent'] . '@example.test>';
		$head[] = 'References: <' . implode( '@example.test> <', (array) ( $m['refs'] ?? array( $m['parent'] ) ) ) . '@example.test>';
	}
	$head = array_merge( $head, $m['extra'] ?? array() );
	if ( empty( $m['files'] ) ) {
		return implode( "\r\n", $head ) . "\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n" . $m['body'] . "\r\n";
	}
	$parts = "--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n" . $m['body'] . "\r\n";
	foreach ( $m['files'] as $name => $bytes ) {
		$type   = str_ends_with( $name, '.pdf' ) ? 'application/pdf' : 'application/octet-stream';
		$parts .= "--b\r\nContent-Type: {$type}; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split( base64_encode( $bytes ) ) . "\r\n";
	}
	return implode( "\r\n", $head ) . "\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n" . $parts . "--b--\r\n";
};

$mail_tools_made = array();
$check(
	'mail-headers-read-without-attachments',
	'Mail',
	'A message added before headers were kept is read for its headers alone: a large attachment is never held, and the headers end at the first blank line',
	static function () {
		$path = tempnam( sys_get_temp_dir(), 'lbmail' );
		// Far more attachment than the memory a tool call has: reading it whole would stop the tool.
		$fh = fopen( $path, 'wb' );
		fwrite( $fh, "From: a@example.test\r\nBcc: hidden@example.test\r\nIn-Reply-To: <p1@example.test>\r\nReferences: <p0@example.test>\r\n <p1@example.test>\r\n\r\n" );
		$line = str_repeat( 'QUJD', 19 ) . "\r\n";
		for ( $i = 0; $i < 400000; $i++ ) {
			fwrite( $fh, $line );
		}
		fclose( $fh );
		$before = memory_get_peak_usage();
		$head   = lexbunker_mail_head_of_file( $path );
		$grown  = memory_get_peak_usage() - $before;
		unlink( $path );
		$facts = lexbunker_mail_header_facts( lexbunker_mime_headers( $head ), '' );
		if ( str_contains( $head, 'QUJD' ) || $grown > 1048576 ) {
			return 'The headers read took ' . $grown . ' bytes or ran into the body.';
		}
		return 'hidden@example.test' === ( $facts['bcc'][0]['address'] ?? '' ) && 'p1@example.test' === $facts['in_reply_to'] && 2 === count( $facts['references'] ) ? true : 'The headers read were ' . wp_json_encode( $facts ) . '.';
	}
);

if ( $mail_tools_case ) {
	$people = static fn ( string $address, string $name = '' ): string => '' === $name ? $address : "{$name} <{$address}>";
	$sent   = array(
		array(
			'id'      => 'first',
			'at'      => '2031-03-10',
			'from'    => $people( MAIL_TOOLS_CLIENT, 'Jane Roe' ),
			'to'      => array( $people( MAIL_TOOLS_LAWYER, 'Sam Poe' ), $people( MAIL_TOOLS_CLERK, 'Court Clerk' ), 'third@example.test' ),
			'cc'      => array( 'fourth@example.test' ),
			'bcc'     => array( MAIL_TOOLS_ARCHIVE ),
			'subject' => 'Schedule for the hearing',
			'body'    => 'Please ask for an adjournment of the hearing.',
			'files'   => array(
				'notes.pdf' => $mail_tools_pdf,
				'draft.docx' => 'not a pdf',
			),
		),
		array(
			'id'      => 'answer',
			'at'      => '2031-03-11',
			'from'    => $people( MAIL_TOOLS_LAWYER, 'Sam Poe' ),
			'to'      => array( MAIL_TOOLS_CLIENT ),
			'subject' => 'Re: Schedule for the hearing',
			'body'    => 'I will write to the court.',
			'parent'  => 'first',
		),
		array(
			'id'      => 'robot',
			'at'      => '2031-03-12',
			'from'    => MAIL_TOOLS_SYSTEM,
			'to'      => array( MAIL_TOOLS_CLIENT ),
			'subject' => 'Delivery Status Notification',
			'body'    => 'One recipient did not get it.',
			'parent'  => 'answer',
			'refs'    => array( 'first', 'answer' ),
			'extra'   => array( 'Auto-Submitted: auto-replied' ),
		),
		array(
			'id'      => 'orphan',
			'at'      => '2031-03-15',
			'from'    => MAIL_TOOLS_LAWYER,
			'to'      => array( MAIL_TOOLS_CLIENT ),
			'subject' => 'Re: Exhibit list',
			'body'    => 'The list is attached to the motion.',
		),
		array(
			'id'      => 'named',
			'at'      => '2031-03-16',
			'from'    => MAIL_TOOLS_CLIENT,
			'to'      => array( MAIL_TOOLS_LAWYER ),
			'subject' => 'Question about the order',
			'body'    => 'Does the order cover the weekend?',
			'parent'  => 'gone',
		),
		array(
			'id'      => 'last',
			'at'      => '2031-03-20',
			'from'    => MAIL_TOOLS_CLIENT,
			'to'      => array( MAIL_TOOLS_LAWYER ),
			'subject' => 'A note nobody answered',
			'body'    => 'Thank you for the call.',
		),
	);
	foreach ( $sent as $one ) {
		$raw  = $mail_tools_raw( $one );
		$got  = lexbunker_mime_read( $raw );
		$when = ( new DateTimeImmutable( $one['at'] . ' 10:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp();
		$made = lexbunker_keep_message(
			$mail_tools_case,
			array(
				'raw'     => $raw,
				'sent'    => $when,
				'key'     => $one['id'] . '@example.test',
				'partial' => false,
				'names'   => array(),
				'beside'  => array(),
			)
		);
		$mail_tools_made[ $one['id'] ] = is_wp_error( $made ) ? 0 : $made;
	}
}
$mail_tools_run = static function ( string $tool, array $input = array() ) use ( $mail_tools_ask ) {
	return wp_get_ability( "lexbunker/{$tool}" )->execute( $input + $mail_tools_ask );
};
$mail_tools_by  = static function ( array $answer ): array {
	return array_column( $answer['rows'] ?? array(), null, 'subject' );
};

$check(
	'mail-tools-listed',
	'Mail',
	'The agent is offered the mail tools beside the five it had, each as a read-only ability, and its answers to them are written down like the others',
	static function () {
		$want = array( 'lexbunker/emails', 'lexbunker/email-thread', 'lexbunker/email-coverage' );
		$have = array_intersect( $want, lexbunker_tool_names() );
		if ( count( $have ) !== count( $want ) || count( SCORECARD_TOOLS ) !== count( lexbunker_tool_names() ) ) {
			return 'The tools are ' . implode( ', ', lexbunker_tool_names() ) . '.';
		}
		$line = lexbunker_read_line( 'emails', array(), array( 'total' => 3 ) );
		return $line && lexbunker_read_line( 'email-thread', array(), array() ) && lexbunker_read_line( 'email-coverage', array(), array() ) ? true : 'A mail tool leaves no line in what was read.';
	}
);

$check(
	'mail-tools-people',
	'Mail',
	'Every message names everyone on it, as a name and an address in from, to, cc and bcc, with no "and others"; and what it has attached, each file with its pages and whether its words are in the record',
	static function () use ( $mail_tools_run, $mail_tools_by, $mail_tools_made ) {
		$found = $mail_tools_by( $mail_tools_run( 'emails' ) );
		$first = $found['Schedule for the hearing'] ?? null;
		if ( 6 !== count( $found ) || ! $first ) {
			return 'The list holds ' . count( $found ) . ' messages.';
		}
		$to = array_column( $first['to'], 'address' );
		if ( array( MAIL_TOOLS_LAWYER, MAIL_TOOLS_CLERK, 'third@example.test' ) !== $to || 'Sam Poe' !== $first['to'][0]['name'] ) {
			return 'Its to was ' . wp_json_encode( $first['to'] ) . '.';
		}
		if ( array( 'fourth@example.test' ) !== array_column( $first['cc'], 'address' ) || array( MAIL_TOOLS_ARCHIVE ) !== array_column( $first['bcc'], 'address' ) || MAIL_TOOLS_CLIENT !== $first['from']['address'] ) {
			return 'Its from, cc and bcc were ' . wp_json_encode( array( $first['from'], $first['cc'], $first['bcc'] ) ) . '.';
		}
		$files = array_column( $first['attachments'], null, 'name' );
		$pdf   = $files['notes.pdf'] ?? array();
		$word  = $files['draft.docx'] ?? array();
		if ( 2 !== count( $files ) || ! ( $pdf['text_readable'] ?? false ) || ( $pdf['pages'] ?? 0 ) < 1 || ! ( $pdf['paper'] ?? 0 ) || ! str_ends_with( (string) ( $pdf['file'] ?? '' ), '.pdf' ) ) {
			return 'The PDF was listed as ' . wp_json_encode( $pdf ) . '.';
		}
		if ( ( $word['text_readable'] ?? true ) || 0 !== ( $word['pages'] ?? 1 ) || 'listed' !== ( $word['state'] ?? '' ) ) {
			return 'The Word file was listed as ' . wp_json_encode( $word ) . '.';
		}
		// A PDF whose pages nothing has read is not text the record holds.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own.
		$wpdb->update( lexbunker_pages_table(), array( 'source' => LEXBUNKER_READ_NONE, 'body' => '' ), array( 'paper_id' => $pdf['paper'] ) );
		lexbunker_tally_paper( (int) $pdf['paper'] );
		$after = array_column( $mail_tools_by( $mail_tools_run( 'emails' ) )['Schedule for the hearing']['attachments'], null, 'name' );
		return false === $after['notes.pdf']['text_readable'] ? true : 'A PDF with an unread page was said to have readable text.';
	}
);

$check(
	'mail-tools-filters',
	'Mail',
	'The list is narrowed by address and role (a whole domain as *@domain, bcc found by any), by day, by kind and without what a machine sent, and says how many there are before it pages',
	static function () use ( $mail_tools_run ) {
		$subjects = static fn ( array $answer ): array => array_column( $answer['rows'] ?? array(), 'subject' );
		$got      = array(
			'from'        => $subjects( $mail_tools_run( 'emails', array( 'address' => MAIL_TOOLS_CLIENT, 'role' => 'from' ) ) ),
			'to'          => count( $subjects( $mail_tools_run( 'emails', array( 'address' => MAIL_TOOLS_CLIENT, 'role' => 'to' ) ) ) ),
			'cc'          => $subjects( $mail_tools_run( 'emails', array( 'address' => 'FOURTH@example.test', 'role' => 'cc' ) ) ),
			'bcc as to'   => count( $subjects( $mail_tools_run( 'emails', array( 'address' => MAIL_TOOLS_ARCHIVE, 'role' => 'to' ) ) ) ),
			'bcc as any'  => $subjects( $mail_tools_run( 'emails', array( 'address' => MAIL_TOOLS_ARCHIVE ) ) ),
			'a domain'    => count( $subjects( $mail_tools_run( 'emails', array( 'address' => '*@lawfirm.example', 'role' => 'from' ) ) ) ),
			'days'        => $subjects( $mail_tools_run( 'emails', array( 'since' => '2031-03-11', 'until' => '2031-03-12' ) ) ),
			'attachments' => $subjects( $mail_tools_run( 'emails', array( 'kind' => 'attachments' ) ) ),
			'by hand'     => count( $subjects( $mail_tools_run( 'emails', array( 'exclude_automated' => true ) ) ) ),
			'page'        => $subjects( $mail_tools_run( 'emails', array( 'limit' => 2, 'offset' => 4 ) ) ),
		);
		$want     = array(
			'from'        => array( 'Question about the order', 'A note nobody answered', 'Schedule for the hearing' ),
			'to'          => 3,
			'cc'          => array( 'Schedule for the hearing' ),
			'bcc as to'   => 0,
			'bcc as any'  => array( 'Schedule for the hearing' ),
			'a domain'    => 2,
			'days'        => array( 'Re: Schedule for the hearing', 'Delivery Status Notification' ),
			'attachments' => array( 'Schedule for the hearing' ),
			'by hand'     => 5,
			'page'        => array( 'Question about the order', 'A note nobody answered' ),
		);
		sort( $got['from'] );
		sort( $want['from'] );
		foreach ( $want as $what => $value ) {
			if ( $got[ $what ] !== $value ) {
				return "Asked by {$what}, the list gave " . wp_json_encode( $got[ $what ] ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		$all   = $mail_tools_run( 'emails', array( 'limit' => 2 ) );
		$paged = $mail_tools_run( 'emails', array( 'limit' => 2, 'offset' => 4 ) );
		if ( 6 !== $all['total'] || 2 !== count( $all['rows'] ) || 4 !== $paged['offset'] || array_key_first( $all ) !== 'total' ) {
			return 'The count was ' . $all['total'] . ' with ' . count( $all['rows'] ) . ' rows, and the answer began with ' . array_key_first( $all ) . '.';
		}
		$bad = $mail_tools_run( 'emails', array( 'kind' => 'filings' ) );
		return is_wp_error( $bad ) ? true : 'A kind the tool does not list was answered with ' . wp_json_encode( $bad ) . '.';
	}
);

$check(
	'mail-tools-text',
	'Mail',
	'A phrase is looked for in the subject, the body (not the headers) and the words of the attachments, each row says where it was found, and the attachments with no words are counted as not searched',
	static function () use ( $mail_tools_run, $mail_tools_by, $mail_tools_made ) {
		$where = static fn ( string $phrase ): array => array_map( static fn ( array $row ): array => $row['matched_in'], $mail_tools_by( $mail_tools_run( 'emails', array( 'text' => $phrase ) ) ) );
		$got   = array(
			'subject'    => $where( 'schedule for the' ),
			'body'       => $where( 'ADJOURNMENT   of the hearing' ),
			'header'     => $where( MAIL_TOOLS_CLERK ),
			'attachment' => $where( 'draft.docx' ),
		);
		if ( $got['subject']['Schedule for the hearing'] !== array( 'subject' ) || array( 'body' ) !== $got['body']['Schedule for the hearing'] ) {
			return 'Subject and body were found as ' . wp_json_encode( array( $got['subject'], $got['body'] ) ) . '.';
		}
		if ( $got['header'] || $got['attachment'] ) {
			return 'An address in the headers, or the name of an attachment, was found as words: ' . wp_json_encode( array( $got['header'], $got['attachment'] ) ) . '.';
		}
		$answer = $mail_tools_run( 'emails', array( 'text' => 'zzzz' ) );
		// The PDF's words were cleared by the people check, so both attachments are now unread.
		if ( 0 !== $answer['total'] || 2 !== $answer['unread_attachments'] || isset( $mail_tools_run( 'emails' )['unread_attachments'] ) ) {
			return 'A phrase found nowhere answered ' . $answer['total'] . ' with ' . ( $answer['unread_attachments'] ?? 'no count of' ) . ' attachments not searched.';
		}
		// With the PDF's words back, a phrase in them is found by file.
		global $wpdb;
		$pdf = array_column( $mail_tools_run( 'emails' )['rows'], null, 'subject' )['Schedule for the hearing']['attachments'][0]['paper'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own.
		$wpdb->update( lexbunker_pages_table(), array( 'source' => LEXBUNKER_READ_TEXT, 'body' => 'The invoice for the transcript is due.' ), array( 'paper_id' => $pdf, 'page' => 1 ) );
		lexbunker_tally_paper( $pdf );
		$found = $where( 'invoice for the transcript' );
		return array( 'attachment: notes.pdf' ) === ( $found['Schedule for the hearing'] ?? null ) && 1 === $mail_tools_run( 'emails', array( 'text' => 'invoice' ) )['unread_attachments'] ? true : 'A phrase in an attachment was found as ' . wp_json_encode( $found ) . '.';
	}
);

$check(
	'mail-tools-threads',
	'Mail',
	'A message knows its thread, and the thread tool gives the whole of it oldest first; a message that answers one the case lacks, and a "Re:" that names none, are flagged',
	static function () use ( $mail_tools_run, $mail_tools_by ) {
		$rows  = $mail_tools_by( $mail_tools_run( 'emails' ) );
		$first = $rows['Schedule for the hearing'];
		$same  = array( $first['thread_id'], $rows['Re: Schedule for the hearing']['thread_id'], $rows['Delivery Status Notification']['thread_id'] );
		if ( 1 !== count( array_unique( $same ) ) || 4 !== count( array_unique( array_column( $rows, 'thread_id' ) ) ) ) {
			return 'Threads were ' . wp_json_encode( array_column( $rows, 'thread_id', 'subject' ) ) . '.';
		}
		$thread = $mail_tools_run( 'email-thread', array( 'thread_id' => $first['thread_id'] ) );
		$by_file = $mail_tools_run( 'email-thread', array( 'file' => $rows['Delivery Status Notification']['file'] ) );
		if ( 3 !== $thread['messages'] || array( 'Schedule for the hearing', 'Re: Schedule for the hearing', 'Delivery Status Notification' ) !== array_column( $thread['rows'], 'subject' ) || $by_file['thread_id'] !== $first['thread_id'] || $thread['missing_parent'] ) {
			return 'The thread was ' . wp_json_encode( array_column( $thread['rows'] ?? array(), 'subject' ) ) . '.';
		}
		$flags = array(
			'whole'    => $first['missing_parent'] || $rows['Re: Schedule for the hearing']['missing_parent'],
			'named'    => $rows['Question about the order']['missing_parent_reason'] ?? '',
			'ids'      => $rows['Question about the order']['missing_parent_ids'] ?? array(),
			'orphan'   => $rows['Re: Exhibit list']['missing_parent_reason'] ?? '',
			'plain'    => $rows['A note nobody answered']['missing_parent'],
		);
		$want  = array(
			'whole'  => false,
			'named'  => 'referenced',
			'ids'    => array( 'gone@example.test' ),
			'orphan' => 'reply_subject',
			'plain'  => false,
		);
		if ( $flags !== $want ) {
			return 'The flags were ' . wp_json_encode( $flags ) . '.';
		}
		return is_wp_error( $mail_tools_run( 'email-thread', array( 'thread_id' => 'nothing' ) ) ) && is_wp_error( $mail_tools_run( 'email-thread' ) ) ? true : 'A thread nobody has was answered.';
	}
);

$check(
	'mail-tools-replies',
	'Mail',
	'A message says whether it was answered: replied (by whom, when), no reply on file when its thread is whole, and unknown, with why, when the answer may be in mail the case lacks; a machine never answers',
	static function () use ( $mail_tools_run, $mail_tools_by ) {
		$rows = $mail_tools_by( $mail_tools_run( 'emails' ) );
		$got  = array();
		foreach ( $rows as $subject => $row ) {
			$got[ $subject ] = $row['reply_status'] . ( isset( $row['reply_unknown_reason'] ) ? ':' . $row['reply_unknown_reason'] : '' );
		}
		$want = array(
			'Schedule for the hearing'     => 'replied',
			'Re: Schedule for the hearing' => 'no_reply_on_file',
			'Delivery Status Notification' => 'no_reply_on_file',
			'Re: Exhibit list'             => 'unknown:thread_has_missing_parents',
			'Question about the order'     => 'unknown:thread_has_missing_parents',
			'A note nobody answered'       => 'no_reply_on_file',
		);
		if ( $got !== $want ) {
			return 'Reply status was ' . wp_json_encode( $got ) . '.';
		}
		$first = $rows['Schedule for the hearing'];
		return MAIL_TOOLS_LAWYER === $first['replied_by']['address'] && str_starts_with( (string) $first['replied_at'], '2031-03-11' ) && null === $rows['A note nobody answered']['replied_by'] ? true : 'It was answered by ' . wp_json_encode( $first['replied_by'] ) . ' at ' . wp_json_encode( $first['replied_at'] ) . '.';
	}
);

$check(
	'mail-tools-document',
	'Mail',
	'Reading one message with the document tool gives who is on it, its attachments, its thread and whether it was answered, and a message added before these were kept is read from the copy the site holds',
	static function () use ( $mail_tools_run, $mail_tools_by, $mail_tools_made ) {
		$file = $mail_tools_by( $mail_tools_run( 'emails' ) )['Schedule for the hearing']['file'];
		// A message kept before the headers were: only the copy on disk has them.
		delete_post_meta( $mail_tools_made['first'], '_lexbunker_headers' );
		$read = $mail_tools_run( 'document', array( 'file' => $file ) );
		if ( is_wp_error( $read ) || array( MAIL_TOOLS_ARCHIVE ) !== array_column( $read['bcc'] ?? array(), 'address' ) || 3 !== count( $read['to'] ?? array() ) || 2 !== count( $read['attachments'] ?? array() ) || 'replied' !== ( $read['reply_status'] ?? '' ) || empty( $read['thread_id'] ) ) {
			return 'The document tool gave ' . substr( (string) wp_json_encode( is_wp_error( $read ) ? $read->get_error_message() : array_diff_key( $read, array( 'text' => 1 ) ) ), 0, 200 ) . '.';
		}
		return metadata_exists( 'post', $mail_tools_made['first'], '_lexbunker_headers' ) ? 'Reading a message wrote to the record.' : true;
	}
);

$check(
	'mail-tools-coverage',
	'Mail',
	'For each address Mail was searched for, the agent is told how many messages Mail held, how many the case holds and the gap, and is told complete only once the address was counted whole, the case holds as many and it was looked through; an address never counted is unknown, not zero, and a narrow search counts nothing',
	static function () use ( $mail_tools_run, $mail_tools_case, $mail_ask, $mail_made ) {
		$row = static fn ( string $address = '' ): array => ( $mail_tools_run( 'email-coverage', '' === $address ? array() : array( 'address' => $address ) )['rows'] ?? array() )[0] ?? array();
		$say = static fn ( array $one ): string => (string) wp_json_encode( $one );
		if ( array() !== $mail_tools_run( 'email-coverage' )['rows'] ) {
			return 'Before Mail was searched, the tool already reported: ' . $say( $mail_tools_run( 'email-coverage' ) );
		}
		$unknown = $row( GENERATED_MAIL_COUNSEL );
		if ( null !== $unknown['mailbox_matches'] || null !== $unknown['gap'] || 'unknown' !== $unknown['coverage'] || $unknown['complete'] || null !== $unknown['reviewed_at'] ) {
			return 'An address never counted was reported as ' . $say( $unknown ) . '.';
		}
		$ask  = static fn ( array $more ): int => $mail_ask( 'GET', '/mail/find', array( 'case' => $mail_tools_case, 'address' => GENERATED_MAIL_COUNSEL ) + $more )->get_status();
		$ask( array( 'since' => '2031-03-11' ) );
		$ask( array( 'keyword' => 'courthouse' ) );
		if ( $mail_tools_run( 'email-coverage' )['rows'] ) {
			return 'A search narrowed by days or a word was counted as all of Mail.';
		}
		if ( 200 !== $ask( array() ) ) {
			return 'The search failed.';
		}
		$counted = $row();
		if ( GENERATED_MAIL_COUNSEL !== ( $counted['address'] ?? '' ) || 6 !== $counted['mailbox_matches'] || 0 !== $counted['messages_added'] || 6 !== $counted['gap'] || 'gap' !== $counted['coverage'] || $counted['complete'] || empty( $counted['reviewed_at'] ) || ! $counted['mailbox_matches_exact'] ) {
			return 'After the search the address was ' . $say( $counted ) . '.';
		}
		// Adding what was found brings the case up to what Mail held, except what Mail could not give: that stays a gap, and the case is not complete.
		$add_all = static function ( string $address ) use ( $mail_ask, $mail_tools_case ): WP_REST_Response {
			$ids = array_column( lexbunker_mail_find( $address, array( 'from', 'to', 'cc' ) )['messages'], 'id' );
			return $mail_ask( 'POST', '/mail/add', array( 'case' => $mail_tools_case, 'ids' => $ids, 'address' => $address, 'roles' => array( 'from', 'to', 'cc' ) ) );
		};
		$add    = $add_all( GENERATED_MAIL_COUNSEL );
		$short  = count( $add->get_data()['failed'] ?? array() );
		$all    = $row();
		if ( 200 !== $add->get_status() || 1 !== $short || 6 - $short !== $all['messages_added'] || $short !== $all['gap'] || 'gap' !== $all['coverage'] || $all['complete'] || empty( $all['last_message_date'] ) ) {
			return 'With what could be read added, the address was ' . $say( $all ) . '.';
		}
		$ask( array() );
		$mail_tools_clerk = array( 'address' => GENERATED_MAIL_CLERK );
		$mail_ask( 'GET', '/mail/find', array( 'case' => $mail_tools_case ) + $mail_tools_clerk );
		// The case holds more of the clerk's mail than Mail was counted to (it came in with the other messages): not a gap, and the negative number is said as it is.
		$whole = $row( GENERATED_MAIL_CLERK );
		if ( -1 !== $whole['gap'] || 'covered' !== $whole['coverage'] || true !== $whole['complete'] || empty( $whole['reviewed_at'] ) ) {
			return 'An address the case holds in full was ' . $say( $whole ) . '.';
		}
		$total = $mail_tools_run( 'email-coverage' );
		return 2 === $total['addresses'] && 1 === $total['complete'] && 1 === $total['gap'] ? true : 'The count of addresses was ' . $say( array_diff_key( $total, array( 'rows' => 1 ) ) ) . '.';
	}
);

/*
 * A case of its own for finding mail by a person's name and by its subject:
 * Robin Vale sends one message and is copied on another, under a shorter
 * name, and is only written about in two more. The ledger is in one subject
 * and in two bodies.
 */
$mail_names_term = wp_insert_term( 'Mail names case', LEXBUNKER_CASE );
$mail_names_case = is_wp_error( $mail_names_term ) ? 0 : (int) $mail_names_term['term_id'];
foreach ( $mail_names_case ? array(
	array(
		'id'      => 'names-pages',
		'at'      => '2031-04-01',
		'from'    => 'Robin Vale <robin@vale.example>',
		'to'      => array( 'Jane Roe <' . MAIL_TOOLS_CLIENT . '>' ),
		'subject' => 'Ledger pages',
		'body'    => 'The pages you asked for are below.',
	),
	array(
		'id'      => 'names-call',
		'at'      => '2031-04-02',
		'from'    => 'Jane Roe <' . MAIL_TOOLS_CLIENT . '>',
		'to'      => array( 'Sam Poe <' . MAIL_TOOLS_LAWYER . '>' ),
		'subject' => 'Call tomorrow',
		'body'    => 'I spoke with Robin Vale about the ledger.',
	),
	array(
		'id'      => 'names-answer',
		'at'      => '2031-04-03',
		'from'    => 'Sam Poe <' . MAIL_TOOLS_LAWYER . '>',
		'to'      => array( MAIL_TOOLS_CLIENT ),
		'cc'      => array( 'R. Vale <robin@vale.example>' ),
		'subject' => 'Re: Call tomorrow',
		'body'    => "Noted.\n\n-- \nSam Poe",
		'parent'  => 'names-call',
	),
	array(
		'id'      => 'names-notice',
		'at'      => '2031-04-04',
		'from'    => MAIL_TOOLS_CLERK,
		'to'      => array( MAIL_TOOLS_CLIENT ),
		'subject' => 'Notice of conference',
		'body'    => 'A copy goes to Robin Vale and to Sam Poe. The ledger is due that day.',
	),
) : array() as $one ) {
	lexbunker_keep_message(
		$mail_names_case,
		array(
			'raw'     => $mail_tools_raw( $one ),
			'sent'    => ( new DateTimeImmutable( $one['at'] . ' 10:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp(),
			'key'     => $one['id'] . '@example.test',
			'partial' => false,
			'names'   => array(),
			'beside'  => array(),
		)
	);
}

/**
 * The subjects of the messages the emails tool finds in that case, in its order.
 *
 * @param array $input The filters.
 */
$mail_names_found = static function ( array $input ) {
	$answer = wp_get_ability( 'lexbunker/emails' )->execute( $input + array( 'case' => 'Mail names case' ) );
	return is_wp_error( $answer ) ? $answer->get_error_message() : array_column( $answer['rows'], 'subject' );
};

$check(
	'mail-tools-name',
	'Mail',
	'Mail is found by a person\'s name or part of it, among the names and addresses it is from and to and not its words: in any role or in one, every word of the name being one person\'s',
	static function () use ( $mail_names_found ) {
		$got  = array(
			'the words'        => $mail_names_found( array( 'text' => 'Robin Vale' ) ),
			'the name'         => $mail_names_found( array( 'name' => 'Robin Vale' ) ),
			'part of the name' => $mail_names_found( array( 'name' => 'VALE' ) ),
			'the name, from'   => $mail_names_found(
				array(
					'name' => 'vale',
					'role' => 'from',
				)
			),
			'the name, cc'     => $mail_names_found(
				array(
					'name' => 'vale',
					'role' => 'cc',
				)
			),
			'another name'     => $mail_names_found( array( 'name' => 'Poe, Sam' ) ),
			'two people'       => $mail_names_found( array( 'name' => 'Robin Poe' ) ),
			'with an address'  => $mail_names_found(
				array(
					'name'    => 'vale',
					'address' => MAIL_TOOLS_LAWYER,
				)
			),
		);
		$want = array(
			// The name is in the body of two messages Robin Vale is not on.
			'the words'        => array( 'Call tomorrow', 'Notice of conference' ),
			'the name'         => array( 'Ledger pages', 'Re: Call tomorrow' ),
			'part of the name' => array( 'Ledger pages', 'Re: Call tomorrow' ),
			'the name, from'   => array( 'Ledger pages' ),
			'the name, cc'     => array( 'Re: Call tomorrow' ),
			'another name'     => array( 'Call tomorrow', 'Re: Call tomorrow' ),
			'two people'       => array(),
			'with an address'  => array( 'Re: Call tomorrow' ),
		);
		foreach ( $want as $what => $value ) {
			if ( $got[ $what ] !== $value ) {
				return "Asked by {$what}, the list gave " . wp_json_encode( $got[ $what ] ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		return true;
	}
);

$check(
	'mail-tools-subject',
	'Mail',
	'Mail is found by words of its subject alone, in any order and any case of letter, or as a phrase in double quotes, and not by the same words in its body',
	static function () use ( $mail_names_found ) {
		$got  = array(
			'a word'             => $mail_names_found( array( 'subject' => 'LEDGER' ) ),
			'the word anywhere'  => $mail_names_found( array( 'text' => 'ledger' ) ),
			'two words'          => $mail_names_found( array( 'subject' => 'tomorrow call' ) ),
			'a phrase'           => $mail_names_found( array( 'subject' => '"tomorrow call"' ) ),
			'a phrase as it is'  => $mail_names_found( array( 'subject' => '"call tomorrow"' ) ),
			'a word and a name'  => $mail_names_found(
				array(
					'subject' => 'call',
					'name'    => 'vale',
				)
			),
			'a word of the body' => $mail_names_found( array( 'subject' => 'noted' ) ),
		);
		$want = array(
			'a word'             => array( 'Ledger pages' ),
			'the word anywhere'  => array( 'Ledger pages', 'Call tomorrow', 'Notice of conference' ),
			'two words'          => array( 'Call tomorrow', 'Re: Call tomorrow' ),
			'a phrase'           => array(),
			'a phrase as it is'  => array( 'Call tomorrow', 'Re: Call tomorrow' ),
			'a word and a name'  => array( 'Re: Call tomorrow' ),
			'a word of the body' => array(),
		);
		foreach ( $want as $what => $value ) {
			if ( $got[ $what ] !== $value ) {
				return "Asked by {$what} of the subject, the list gave " . wp_json_encode( $got[ $what ] ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		return true;
	}
);

if ( $mail_names_case ) {
	lexbunker_forget_case( $mail_names_case );
}
if ( $mail_tools_case ) {
	lexbunker_forget_case( $mail_tools_case );
}
