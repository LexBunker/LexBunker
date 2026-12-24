<?php
/**
 * The scorecard's checks of what a case knows of a paper it does not hold
 * (includes/missing.php) and of the attachments a message lists but does not
 * keep, required by bin/scorecard.php after the mail tools' checks:
 * `$check`, `$mail_pdfs` and `$mail_tools_raw` are theirs. The case is its
 * own, made here from invented papers and messages.
 *
 * @package LexBunker
 */

$missing_term = wp_insert_term( 'Missing case', LEXBUNKER_CASE );
$missing_case = is_wp_error( $missing_term ) ? 0 : (int) $missing_term['term_id'];
$missing_ask  = array( 'case' => 'Missing case' );
$missing_run  = static fn ( string $tool, array $input = array() ) => wp_get_ability( "lexbunker/{$tool}" )->execute( $input + $missing_ask );
$missing_pdf  = (string) file_get_contents( $mail_pdfs[1] );

if ( $missing_case ) {
	// The folder holds papers 1, 5 and 7; the court's Document List names 3; a notice in the mail names 4; a PDF attached to a message names 6 under this case's number, and another case's PDF for 2 does not count; nothing names 2.
	foreach ( array( 1, 5, 7 ) as $number ) {
		$id = wp_insert_post(
			array(
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => "Paper {$number}",
			)
		);
		wp_set_object_terms( $id, $missing_case, LEXBUNKER_CASE );
		update_post_meta( $id, '_lexbunker_number', $number );
	}
	update_term_meta( $missing_case, 'number', 'I2099000123' );
	$list_id = wp_insert_post(
		array(
			'post_type'   => LEXBUNKER_PAPER,
			'post_status' => 'publish',
			'post_title'  => 'Document List',
		)
	);
	wp_set_object_terms( $list_id, $missing_case, LEXBUNKER_CASE );
	update_post_meta(
		$list_id,
		'_lexbunker_list',
		array(
			3 => array(
				'title'  => 'AFFIDAVIT IN SUPPORT',
				'filed'  => '2031-02-11',
				'motion' => 1,
				'filer'  => 'Roe, Jane',
				'status' => 'Processed',
				'note'   => '',
			),
		)
	);
	$people = array(
		'from' => 'Court E-Filing <efile@court.example>',
		'to'   => array( 'jane@example.test' ),
	);
	$sent   = array(
		$people + array(
			'id'      => 'notice',
			'at'      => '2031-02-12',
			'subject' => 'Notice of Electronic Filing',
			'body'    => "A document was filed in Roe v. Roe.\n\nDocument Number: 4\nDocument: NOTICE OF MOTION\nMotion Sequence: 1\nRelief Sought: an order granting temporary custody\nReturn Date: 04/15/2031\n",
		),
		// Talk of a document that does not give its number as the court's notice does names nothing.
		$people + array(
			'id'      => 'decoy',
			'at'      => '2031-02-13',
			'subject' => 'Where is document 2?',
			'body'    => "I cannot find document number 2 in the folder.\nDocument 2 may be the exhibit.\n",
		),
		$people + array(
			'id'      => 'files',
			'at'      => '2031-02-14',
			'subject' => 'Papers for the hearing',
			'body'    => 'The papers are attached.',
			'files'   => array(
				'order.pdf'      => $missing_pdf,
				'notes.docx'     => 'not a pdf',
				'ORDER COPY.PDF' => $missing_pdf,
			),
		),
		$people + array(
			'id'      => 'copies',
			'at'      => '2031-02-15',
			'subject' => 'Court papers',
			'body'    => 'Two of the court\'s downloads are attached.',
			'files'   => array(
				'I2099000123_JANE_Q_ROE_v_JOHN_Q_PUBLIC_POST_TRIAL_MEMORAND_6.pdf' => $missing_pdf,
				'I2099000999_JANE_Q_ROE_v_JOHN_Q_PUBLIC_POST_TRIAL_MEMORAND_2.pdf' => $missing_pdf,
			),
		),
	);
	foreach ( $sent as $one ) {
		lexbunker_keep_message(
			$missing_case,
			array(
				'raw'     => $mail_tools_raw( $one ),
				'sent'    => ( new DateTimeImmutable( $one['at'] . ' 10:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp(),
				'key'     => $one['id'] . '@example.test',
				'partial' => false,
				// Mail's index also names a photo the message never carried and Mail never downloaded.
				'names'   => 'files' === $one['id'] ? array( 'photo.jpg' ) : array(),
				'beside'  => array(),
			)
		);
	}
}

$check(
	'missing-paper-known',
	'Tools',
	'Asking for a number the folder lacks says what the case knows of it with the source of each fact (the court\'s Document List, a message that gives that number as "Document Number", or a PDF attached to a message under the court\'s file name for this case), and for an attachment the file name to read the copy by, that the paper must be downloaded and added, and says plainly when nothing is known; case-status counts the missing numbers it knows something of',
	static function () use ( $missing_case, $missing_run ) {
		if ( ! $missing_case ) {
			return 'The case could not be made.';
		}
		$notice = $missing_run( 'document', array( 'number' => 4 ) );
		$say    = is_wp_error( $notice ) ? $notice->get_error_message() : 'no error: ' . wp_json_encode( $notice );
		foreach ( array( 'No paper numbered 4 is in this case\'s folder', 'NOTICE OF MOTION', 'motion 1', 'an order granting temporary custody', 'return date 04/15/2031', 'Notice of Electronic Filing', '2031-02-12', 'download it from the court and add it to the folder' ) as $part ) {
			if ( ! str_contains( $say, $part ) ) {
				return "The answer for a number a notice names lacks \"{$part}\": {$say}";
			}
		}
		$data = is_wp_error( $notice ) ? $notice->get_error_data() : array();
		if ( 'email' !== ( $data['not_in_folder']['notices'][0]['source'] ?? '' ) || false !== $data['not_in_folder']['in_folder'] ) {
			return 'The answer carries no marked source: ' . wp_json_encode( $data );
		}
		$listed = $missing_run( 'document', array( 'number' => 3 ) );
		$say    = is_wp_error( $listed ) ? $listed->get_error_message() : '';
		if ( ! str_contains( $say, 'Document List' ) || ! str_contains( $say, 'AFFIDAVIT IN SUPPORT' ) || ! str_contains( $say, '2031-02-11' ) || str_contains( $say, 'message in the case' ) ) {
			return "The answer for a number the court's list names is: {$say}";
		}
		$none = $missing_run( 'document', array( 'number' => 2 ) );
		$say  = is_wp_error( $none ) ? $none->get_error_message() : '';
		if ( ! str_contains( $say, 'nothing on file about it' ) || str_contains( $say, 'Where is document 2' ) || str_contains( $say, 'Document List names' ) ) {
			return "The answer for a number nothing names, though a message talks of one, is: {$say}";
		}
		$cites = $missing_run( 'cite', array( 'numbers' => array( 1, 4, 2 ) ) )['cites'];
		if ( 'Paper 1' !== $cites[0]['title'] || '' !== $cites[1]['cite'] || ! str_contains( $cites[1]['error'], 'NOTICE OF MOTION' ) || true !== $cites[1]['not_in_folder']['known'] || ! str_contains( $cites[2]['error'], 'nothing on file' ) ) {
			return 'cite answers ' . substr( (string) wp_json_encode( $cites ), 0, 300 );
		}
		$copy = $missing_run( 'document', array( 'number' => 6 ) );
		$say  = is_wp_error( $copy ) ? $copy->get_error_message() : 'no error: ' . wp_json_encode( $copy );
		$held = is_wp_error( $copy ) ? ( $copy->get_error_data()['not_in_folder']['notices'][0] ?? array() ) : array();
		foreach ( array( 'No paper numbered 6 is in this case\'s folder', 'a PDF attached to a message', 'Court papers', '2031-02-15', 'not the court\'s download', 'download it from the court and add it to the folder' ) as $part ) {
			if ( ! str_contains( $say, $part ) ) {
				return "The answer for a number only an attachment holds lacks \"{$part}\": {$say}";
			}
		}
		if ( str_contains( $say, 'nothing on file' ) || 'attachment' !== ( $held['source'] ?? '' ) || '' === ( $held['copy'] ?? '' ) ) {
			return "The answer for a number an attachment holds is: {$say}";
		}
		$read = $missing_run( 'document', array( 'file' => $held['copy'] ) );
		if ( is_wp_error( $read ) || str_contains( (string) wp_json_encode( $read ), 'NYSCEF Doc. No. 6' ) ) {
			return 'Reading the copy by its file name gives ' . ( is_wp_error( $read ) ? $read->get_error_message() : substr( (string) wp_json_encode( $read ), 0, 200 ) );
		}
		$cite = $missing_run( 'cite', array( 'numbers' => array( 6 ) ) )['cites'][0];
		if ( '' !== $cite['cite'] || ! str_contains( $cite['error'], $held['copy'] ) ) {
			return 'cite answers ' . substr( (string) wp_json_encode( $cite ), 0, 300 );
		}
		$status = $missing_run( 'case-status' );
		$on     = $status['missing_on_file'] ?? array();
		return array( 2, 3, 4, 6 ) === $status['missing_numbers'] && 1 === $on['with_list_entry'] && 1 === $on['with_email_notice'] && 1 === $on['with_attachment'] && array( 3, 4, 6 ) === $on['known']
			? true
			: 'case-status says ' . wp_json_encode( array_intersect_key( $status, array_flip( array( 'missing_numbers', 'missing_on_file' ) ) ) ) . '.';
	}
);

$check(
	'mail-attachment-not-stored',
	'Mail',
	'A message\'s attachments that are listed but not kept are flagged with the reason wherever messages are returned (emails, email-thread, email-coverage): a .docx is not a PDF, a photo Mail never downloaded is not downloaded, and a PDF named in upper case is kept like any other',
	static function () use ( $missing_case, $missing_run ) {
		$emails = $missing_run( 'emails', array( 'text' => '' ) );
		$row    = array_column( $emails['rows'] ?? array(), null, 'subject' )['Papers for the hearing'] ?? null;
		if ( ! $row ) {
			return 'The message with attachments is not among the rows.';
		}
		$by  = array_column( $row['attachments'], null, 'name' );
		$say = static fn ( array $one ): string => ( $one['stored'] ? 'stored' : 'not stored' ) . ' (' . $one['not_stored'] . ')';
		if ( ! ( $by['order.pdf']['stored'] ?? false ) || ! ( $by['ORDER COPY.PDF']['stored'] ?? false ) || '' !== $by['ORDER COPY.PDF']['not_stored'] ) {
			return 'The PDFs are ' . wp_json_encode( array( $by['order.pdf'] ?? null, $by['ORDER COPY.PDF'] ?? null ) );
		}
		if ( ( $by['notes.docx']['stored'] ?? true ) || ! str_contains( $by['notes.docx']['not_stored'] ?? '', 'not a PDF' ) ) {
			return 'The .docx is ' . ( isset( $by['notes.docx'] ) ? $say( $by['notes.docx'] ) : 'missing' ) . '.';
		}
		if ( ( $by['photo.jpg']['stored'] ?? true ) || ! str_contains( $by['photo.jpg']['not_stored'] ?? '', 'not downloaded in Mail' ) ) {
			return 'The photo is ' . ( isset( $by['photo.jpg'] ) ? $say( $by['photo.jpg'] ) : 'missing' ) . '.';
		}
		$thread = $missing_run( 'email-thread', array( 'file' => $row['file'] ) );
		$again  = array_column( $thread['rows'][0]['attachments'] ?? array(), 'stored', 'name' );
		if ( array( 'order.pdf' => true, 'notes.docx' => false, 'ORDER COPY.PDF' => true, 'photo.jpg' => false ) !== $again ) {
			return 'email-thread flags its attachments as ' . wp_json_encode( $again ) . '.';
		}
		$coverage = lexbunker_mail_coverage_row( lexbunker_mail_case_index( $missing_case ), 'efile@court.example', null );
		return 2 === $coverage['attachments_not_stored'] ? true : "email-coverage counts {$coverage['attachments_not_stored']} attachments not stored, not 2.";
	}
);

/** How many more messages the case is given before its status is asked for again. */
const MISSING_MORE_MESSAGES = 25;

$check(
	'case-status-mail-queries',
	'Mail',
	'Where a case stands costs the same number of queries however many messages its mail holds: the messages that may name a missing paper are read together, not one query for each',
	static function () use ( $missing_case, $missing_run, $mail_tools_raw ) {
		global $wpdb;
		$asked = static function () use ( $missing_run, $wpdb ): int {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$status = $missing_run( 'case-status' );
			// A status that is an error, or that names no missing paper, never reads the mail, and would count nothing.
			return is_wp_error( $status ) || empty( $status['missing_numbers'] ) ? -1 : $wpdb->num_queries - $before;
		};
		$few   = $asked();
		if ( $few < 0 ) {
			return 'The case gave no status with a missing paper, so its mail was not read.';
		}
		for ( $i = 0; $i < MISSING_MORE_MESSAGES; $i++ ) {
			lexbunker_keep_message(
				$missing_case,
				array(
					'raw'     => $mail_tools_raw(
						array(
							'from'    => 'Court E-Filing <efile@court.example>',
							'to'      => array( 'jane@example.test' ),
							'id'      => "more-{$i}",
							'at'      => '2031-03-01',
							'subject' => "A later message {$i}",
							'body'    => 'Nothing here names a document.',
						)
					),
					'sent'    => ( new DateTimeImmutable( '2031-03-01 10:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp() + $i,
					'key'     => "more-{$i}@example.test",
					'partial' => false,
					'names'   => array(),
					'beside'  => array(),
				)
			);
		}
		$many = $asked();
		if ( count( lexbunker_mail_case_index( $missing_case ) ) < MISSING_MORE_MESSAGES ) {
			return 'The messages added were not kept.';
		}
		return $many >= 0 && $many <= $few ? true : sprintf( 'With %d more messages the status took %d queries, not the %d it took before.', MISSING_MORE_MESSAGES, $many, $few );
	}
);

if ( $missing_case ) {
	lexbunker_forget_case( $missing_case );
}
