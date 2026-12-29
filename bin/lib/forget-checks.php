<?php
/**
 * The scorecard's checks of removing a case while its folder is being read
 * (lexbunker_forget_case() in includes/record.php), required by
 * bin/scorecard.php after the mail checks: `$check` is that file's. The case
 * is its own, made here from the made-up folder and forgotten after.
 *
 * @package LexBunker
 */

$check(
	'forget-while-reading',
	'Reading a case',
	'A case whose folder is being read is not removed, with a plain sentence saying so, until the reading ends or it is forced; a reading that goes on after a case is removed makes no paper of it and answers that the case is gone',
	static function () {
		$listed = lexbunker_list_folder( '/cases/touched' );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case   = $listed['case'];
		$papers = static fn (): int => count( lexbunker_paper_ids( $case ) );
		$every  = static fn (): int => (int) ( new WP_Query(
			array(
				'post_type'      => LEXBUNKER_PAPER,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		) )->post_count;
		try {
			$held = $papers();
			if ( ! $held || lexbunker_case_reading( $case ) ) {
				return 'Listed and not yet read, the case holds ' . $held . ' papers and says it is being read.';
			}
			// A reading under way: the sign it leaves is fresh.
			update_term_meta( $case, 'reading', time() );
			$refused = lexbunker_forget_case( $case );
			if ( ! is_wp_error( $refused ) || 'lexbunker_case_reading' !== $refused->get_error_code() || 409 !== ( $refused->get_error_data()['status'] ?? 0 ) ) {
				return 'Removing a case being read was not refused with a 409.';
			}
			if ( 'This case is being read right now. Try again when the reading finishes.' !== $refused->get_error_message() || $held !== $papers() ) {
				return 'The refusal says "' . $refused->get_error_message() . '" and the case holds ' . $papers() . ' of ' . $held . ' papers.';
			}
			// A reading cut short leaves its sign to run out.
			update_term_meta( $case, 'reading', time() - LEXBUNKER_READING_FOR );
			if ( lexbunker_case_reading( $case ) ) {
				return 'A sign of a reading ' . LEXBUNKER_READING_FOR . ' seconds old still holds the case.';
			}
			// A reading that ends clears its sign.
			update_term_meta( $case, 'reading', time() );
			$done = lexbunker_read_folder( $case );
			if ( is_wp_error( $done ) || lexbunker_case_reading( $case ) ) {
				return 'A reading that ended still holds the case.';
			}
			// Forced, the case goes, and a reading that comes after finds nothing to write to.
			update_term_meta( $case, 'reading', time() );
			$before = $every();
			$gone   = lexbunker_forget_case( $case, true );
			if ( is_wp_error( $gone ) || $before - $every() !== $gone['papers'] ) {
				return 'Forced, the removal of a case being read did not remove its papers.';
			}
			$after = lexbunker_read_folder( $case );
			if ( ! is_wp_error( $after ) || 'lexbunker_no_case' !== $after->get_error_code() || $every() !== $before - $gone['papers'] || lexbunker_cases() && in_array( $case, array_column( lexbunker_cases(), 'id' ), true ) ) {
				return 'A reading after the case was removed answered ' . ( is_wp_error( $after ) ? $after->get_error_code() : 'with papers' ) . ' and left ' . $every() . ' papers.';
			}
			return true;
		} finally {
			lexbunker_forget_case( $case, true );
		}
	}
);
