<?php
/**
 * The scorecard's checks of the papers an older reader read being read again
 * (includes/import.php), required by bin/scorecard.php after the mail checks:
 * `$check` and `$mail_ask` are that file's. The cases are their own, made
 * here and forgotten after.
 *
 * @package LexBunker
 */

/** The papers of a case as the explorer lists them, asked as the browser asks. */
$reread_rows = static function ( int $case ) use ( $mail_ask ): array {
	return (array) ( $mail_ask( 'GET', '/papers', array( 'case' => (string) $case ) )->get_data()['papers'] ?? array() );
};

$check(
	'reread-court-papers',
	'Reading a case',
	'Court papers an older reader read are read again when the case is opened and by the command a schedule runs, a few at a time, with no one listing the folder; while they wait they say they are being read again, keep their words, and are not counted as unread',
	static function () use ( $reread_rows ) {
		// Listed and not yet read: a paper nothing has read waits, and is not one being read again.
		$listed = lexbunker_list_folder( '/cases/touched' );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		try {
			$never = $reread_rows( $case );
			if ( ! $never || array_filter( $never, static fn ( array $row ): bool => ! $row['waiting'] || $row['again'] ) ) {
				return 'Listed and not yet read, ' . count( array_filter( array_column( $never, 'again' ) ) ) . ' of ' . count( $never ) . ' papers say they are being read again.';
			}
			$read = lexbunker_read_folder( $case );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			$ids   = lexbunker_paper_ids( $case );
			$older = static function () use ( $ids ): void {
				foreach ( $ids as $id ) {
					update_post_meta( $id, '_lexbunker_reader', 'older' );
				}
			};
			$stale = static fn (): int => count( array_filter( $ids, static fn ( int $id ): bool => LEXBUNKER_READER !== (string) get_post_meta( $id, '_lexbunker_reader', true ) ) );
			// What nothing had read before any paper waited: a scan no OCR has reached is unread whoever reads the rest.
			$unread = array_map( static fn ( array $row ): int => $row['unread'], $reread_rows( $case ) );
			$before = lexbunker_tool_case_status( array( 'case' => get_term( $case )->name ) );
			if ( is_wp_error( $before ) ) {
				return $before->get_error_message();
			}
			// Opening the case: the list says what waits, and the screen's own reading, a request at a time, ends it.
			$older();
			$waiting = count( array_filter( $reread_rows( $case ), static fn ( array $row ): bool => $row['waiting'] ) );
			if ( count( $ids ) !== $waiting ) {
				return "Opening the case, {$waiting} of " . count( $ids ) . ' papers read by an older reader are waiting.';
			}
			// While they wait they are papers read before, not unread ones: each says so, every page that had words keeps them, and the status tool calls unread only what it did before they waited.
			$rows  = $reread_rows( $case );
			$again = count( array_filter( $rows, static fn ( array $row ): bool => $row['again'] ) );
			$kept  = array_map( static fn ( array $row ): int => $row['unread'], $rows ) === $unread;
			$said  = lexbunker_tool_case_status( array( 'case' => get_term( $case )->name ) );
			if ( count( $ids ) !== $again || ! $kept || is_wp_error( $said ) || $said['unread'] !== $before['unread'] ) {
				return "While they wait, {$again} of " . count( $ids ) . ' papers say they are being read again, ' . ( $kept ? 'each with the pages it had' : 'some with fewer pages read than they had' ) . ', and the status tool calls ' . ( is_wp_error( $said ) ? $said->get_error_message() : count( $said['unread'] ) . ' unread where it called ' . count( $before['unread'] ) ) . '.';
			}
			$requests = 0;
			do {
				$request = new WP_REST_Request( 'POST', '/' . LEXBUNKER_REST . '/import/read' );
				$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
				$request->set_body_params( array( 'case' => $case ) );
				$batch = rest_do_request( $request )->get_data();
				++$requests;
			} while ( ! empty( $batch['left'] ) && $requests < 50 );
			if ( $stale() || count( $reread_rows( $case ) ) !== count( $ids ) || array_filter( $reread_rows( $case ), static fn ( array $row ): bool => $row['waiting'] || $row['again'] ) ) {
				return "After the screen read, {$requests} requests, {$stale()} papers are still on the older reader.";
			}
			// The command: a time box that is spent after the first paper reads one, and the next run takes up the rest.
			$older();
			$first = lexbunker_reread_cases( PHP_FLOAT_EPSILON );
			if ( 1 !== $first['read'] || count( $ids ) - 1 !== $stale() ) {
				return 'With a box spent at once the command read ' . $first['read'] . ' papers and left ' . $stale() . ' on the older reader.';
			}
			$rest = lexbunker_reread_cases();
			if ( $stale() || count( $ids ) - 1 !== $rest['read'] || $rest['left'] ) {
				return 'The next run read ' . $rest['read'] . ' papers and left ' . $stale() . ' on the older reader.';
			}
			return true;
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'reread-mail-pdf',
	'Mail',
	'A PDF that came with mail, read by an older reader, is read again with the name its sender gave it, its link to the message and the corrections made to its pages',
	static function () {
		$term = wp_insert_term( 'Reread mail case', LEXBUNKER_CASE );
		if ( is_wp_error( $term ) ) {
			return $term->get_error_message();
		}
		$case = (int) $term['term_id'];
		try {
			$folder = lexbunker_mail_folder( true ) . '/reread-check';
			wp_mkdir_p( $folder );
			$path = $folder . '/Scanned.pdf';
			copy( __DIR__ . '/fixtures/scan.pdf', $path );
			$message = wp_insert_post(
				array(
					'post_type'   => LEXBUNKER_PAPER,
					'post_status' => 'publish',
					'post_title'  => 'A message',
					'meta_input'  => array( '_lexbunker_kind' => LEXBUNKER_KIND_MAIL ),
				)
			);
			wp_set_object_terms( $message, $case, LEXBUNKER_CASE );
			// As lexbunker_keep_message() keeps one: read as any PDF is, then given the message and the name the sender wrote.
			$pdf = lexbunker_import_paper( $path, $case, 0, filesize( $path ) . ':' . filemtime( $path ) );
			update_post_meta( $pdf, '_lexbunker_mail_of', $message );
			wp_update_post(
				array(
					'ID'         => $pdf,
					'post_title' => 'Signed order from counsel',
				)
			);
			$ocr = lexbunker_fill_page( $pdf, 1, 'ORDERED that the matter is adjoumed.' );
			$fix = lexbunker_save_words( $pdf, 1, 'ORDERED that the matter is adjourned.' );
			if ( is_wp_error( $ocr ) || is_wp_error( $fix ) ) {
				return is_wp_error( $ocr ) ? $ocr->get_error_message() : $fix->get_error_message();
			}
			update_post_meta( $pdf, '_lexbunker_reader', 'older' );
			$tally = lexbunker_reread_cases();
			$page  = lexbunker_page( $pdf, 1 );
			if ( 1 !== $tally['read'] || LEXBUNKER_READER !== (string) get_post_meta( $pdf, '_lexbunker_reader', true ) ) {
				return 'The command read ' . $tally['read'] . ' papers and the PDF is on reader ' . get_post_meta( $pdf, '_lexbunker_reader', true ) . '.';
			}
			if ( 'Signed order from counsel' !== get_the_title( $pdf ) || $message !== (int) get_post_meta( $pdf, '_lexbunker_mail_of', true ) ) {
				return 'Read again, the PDF is titled "' . get_the_title( $pdf ) . '" and belongs to message ' . get_post_meta( $pdf, '_lexbunker_mail_of', true ) . '.';
			}
			if ( LEXBUNKER_READ_EDITED !== $page['source'] || 'ORDERED that the matter is adjourned.' !== $page['body'] ) {
				return 'Read again, the corrected page is "' . $page['source'] . '": "' . $page['body'] . '".';
			}
			// Read again once, and a folder listing leaves it be.
			return 0 === lexbunker_reread_cases()['read'] ? true : 'A second run read the PDF again.';
		} finally {
			lexbunker_forget_case( $case );
			wp_delete_post( $message ?? 0, true );
		}
	}
);
