<?php
/**
 * The scorecard's checks of the copy of a page's words a search looks
 * through (lexbunker_fold(), lexbunker_write_page() and the shortlist in
 * lexbunker_search_pages()), required by bin/scorecard.php: `$check` is that
 * file's. The case is its own, of invented pages, and forgotten after the
 * last check here.
 *
 * @package LexBunker
 */

/** The pages of the case: words broken at a line's end every way a page breaks them, a figure after a break, and letters whose other case is not the plain one. */
const FOLD_CHECKS_PAGES = array(
	"The stipulation was adjourned.\nNothing else is here.",
	"The matter is ad-\njourned to March.",
	"> The matter is ad-\n> journed again.",
	">> quoted twice: ad-\n>> journed once more.",
	"An indented page: ad- \n    journed in the margin.",
	" 1  Q. Was it ad-\n 2  journed that day?\n 3  A. It was.",
	"Room 31 was used.\nThe hearing ended.",
	"The room was num-\n31 of the annex, and no other.",
	'CUSTODY in capitals, and Custody in a title.',
	'The ſtipulation in an old hand, 300 K on the gauge, and λόγος at the end.',
	"A co-\nop board, and a co-op elsewhere.",
	"Mother's affidavit, and the mother’s reply.",
	'Nothing that any search here asks for.',
	" 1  It was marked Ex-\n 2  hibit-\n 12 that day.",
	" 1  The index was 20-\n 3  24-\n 56 and no other.",
	"A year broken: 20-\n31 was the year.",
);

/** What is searched for: each must find the pages the pattern finds, no fewer and no more. */
const FOLD_CHECKS_QUERIES = array( 'adjourned', 'ADJOURNED', 'journed', '31', 'num31', 'custody', 'stipulation', 'Stipulation', '300 k', 'ΛΌΓΟΣ', 'λόγοσ', 'co-op', 'coop', "mother's", '"adjourned to March"', 'adjourned march', 'margin adjourned', 'zzqqxx', 'filing', 'exhibit12', 'exhibit', '202456', '2024', '2031', 'ex2' );

$fold_checks_term = wp_insert_term( 'Folded pages case', LEXBUNKER_CASE );
$fold_checks_case = is_wp_error( $fold_checks_term ) ? 0 : (int) $fold_checks_term['term_id'];
if ( $fold_checks_case ) {
	update_term_meta( $fold_checks_case, 'court', 'nyscef' );
	foreach ( FOLD_CHECKS_PAGES as $n => $body ) {
		$paper = wp_insert_post(
			array(
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => 'AFFIRMATION',
				'post_name'   => "folded-{$n}",
			)
		);
		wp_set_object_terms( $paper, $fold_checks_case, LEXBUNKER_CASE );
		foreach ( array( 'path' => "/cases/folded/{$n}.pdf", 'number' => $n + 1, 'filed' => '2031-01-02', 'pages' => 1, 'unread' => 0, 'kind' => in_array( $n, array( 5, 13, 14 ), true ) ? LEXBUNKER_KIND_TRANSCRIPT : '' ) as $key => $value ) {
			update_post_meta( $paper, "_lexbunker_{$key}", $value );
		}
		lexbunker_write_page(
			$paper,
			1,
			array(
				'source' => LEXBUNKER_READ_TEXT,
				'body'   => $body,
			),
			true
		);
	}
	wp_cache_flush();
}

// The pages a search finds through its shortlist, and the pages the pattern finds when every page is handed to it.
$fold_checks_both = static function ( string $query ) use ( $fold_checks_case ): array {
	$papers = array_column( lexbunker_papers( $fold_checks_case ), null, 'id' );
	$terms  = lexbunker_search_terms( $query );
	$found  = lexbunker_search_pages( $papers, $terms, 1000 );
	$listed = array_map( static fn ( array $page ): int => (int) $papers[ $page['paper_id'] ]['number'], $found['pages'] );
	$all    = array();
	foreach ( $papers as $paper ) {
		$body  = (string) ( lexbunker_page( (int) $paper['id'], 1 )['body'] ?? '' );
		$lines = LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'];
		$held  = lexbunker_search_page_as( $body, $terms, $lines, array() );
		if ( null === $held && $terms['forms'] ) {
			$held = lexbunker_search_page( lexbunker_without_stamps( $body ), $terms, $lines );
		}
		if ( null !== $held ) {
			$all[] = (int) $paper['number'];
		}
	}
	sort( $listed );
	sort( $all );
	return array( $listed, $all );
};

$check(
	'search-shortlist-whole',
	'Search',
	'The pages the database hands a search are never fewer than the pages that hold the words: a word broken at a line\'s end, after a quoted reply\'s ">", an indent or a transcript\'s line number, a figure that follows a break, and a letter in its other case are all found, as they are when every page is read',
	static function () use ( $fold_checks_case, $fold_checks_both ) {
		if ( ! $fold_checks_case ) {
			return 'The case could not be made.';
		}
		$none = 0;
		foreach ( FOLD_CHECKS_QUERIES as $query ) {
			list( $listed, $all ) = $fold_checks_both( $query );
			if ( $listed !== $all ) {
				return "“{$query}” is found on papers " . wp_json_encode( $listed ) . ' through the shortlist and on ' . wp_json_encode( $all ) . ' when every page is read.';
			}
			$none += $all ? 0 : 1;
		}
		// The figures broken at a transcript's line numbers are found by the pattern at all, or the searches for them check nothing.
		foreach ( array( 'exhibit12' => 14, '202456' => 15, '2031' => 16 ) as $query => $paper ) {
			if ( array( $paper ) !== $fold_checks_both( (string) $query )[1] ) {
				return "Read whole, “{$query}” is on papers " . wp_json_encode( $fold_checks_both( (string) $query )[1] ) . ", not on {$paper} alone.";
			}
		}
		list( , $broken ) = $fold_checks_both( 'adjourned' );
		// The check is of nothing unless the pattern itself finds the broken words, and most searches find a page.
		return array( 1, 2, 3, 4, 5, 6 ) === $broken && $none <= 4 ? true : 'Read whole, “adjourned” is on papers ' . wp_json_encode( $broken ) . ", and {$none} searches found nothing.";
	}
);

$check(
	'search-fold-kept',
	'Search',
	'A page written before a search had its own copy of the words is still searched, is given its copy a few pages at a time, and then answers as a page written today; and nowhere but in lexbunker_write_page() is a page\'s row written',
	static function () use ( $fold_checks_case, $fold_checks_both ) {
		global $wpdb;
		$table = lexbunker_pages_table();
		$ids   = array_map( 'intval', array_column( lexbunker_papers( $fold_checks_case ), 'id' ) );
		$in    = implode( ',', $ids );
		// phpcs:ignore -- the check's own pages, made as an older version left them.
		$wpdb->query( "UPDATE {$table} SET folded = NULL WHERE paper_id IN ({$in})" );
		list( $listed ) = $fold_checks_both( 'adjourned' );
		// As it was before the copy: the plain break and the quoted one are joined, the others were never found.
		if ( array_diff( array( 1, 2, 3 ), $listed ) ) {
			return 'With no copy, “adjourned” is found on papers ' . wp_json_encode( $listed ) . '.';
		}
		$left = lexbunker_fold_waiting( 5.0 );
		foreach ( $ids as $id ) {
			// phpcs:ignore -- the check reads the column the plugin wrote.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT body, folded FROM %i WHERE paper_id = %d AND page = 1', $table, $id ), ARRAY_A );
			if ( null === $row['folded'] || lexbunker_fold( (string) $row['body'] ) !== (string) $row['folded'] ) {
				return "Paper {$id} was not given its copy; {$left} pages wait.";
			}
		}
		list( $listed, $all ) = $fold_checks_both( 'adjourned' );
		if ( $listed !== $all ) {
			return 'Folded again, “adjourned” is found on papers ' . wp_json_encode( $listed ) . ', not ' . wp_json_encode( $all ) . '.';
		}
		// A correction is searched at once, and what it replaced is not.
		lexbunker_write_page( $ids[12], 1, array( 'body' => 'Now the quokka is here.' ) );
		list( $now )  = $fold_checks_both( 'quokka' );
		list( $then ) = $fold_checks_both( 'nothing' );
		if ( array( 13 ) !== $now || in_array( 13, $then, true ) ) {
			return 'After its words changed, paper 13 answers “quokka” as ' . wp_json_encode( $now ) . ' and “nothing” as ' . wp_json_encode( $then ) . '.';
		}
		foreach ( glob( dirname( __DIR__, 2 ) . '/includes/*.php' ) as $file ) {
			$code = (string) file_get_contents( $file ); // phpcs:ignore -- the plugin's own source, read to check it.
			$code = 'record.php' === basename( $file ) ? preg_replace( '/^function lexbunker_(write_page|fold_waiting)\(.*?^}/ms', '', $code ) : $code;
			if ( preg_match( '/\$wpdb->(?:update|replace|insert)\(\s*(?:lexbunker_pages_table\(\)|\$table\b)|(?:UPDATE|INSERT INTO|REPLACE INTO) %i/', $code, $wrote ) && ! str_contains( basename( $file ), 'reads' ) ) {
				return basename( $file ) . ' writes a page\'s row itself: ' . $wrote[0];
			}
		}
		return true;
	}
);

if ( $fold_checks_case ) {
	lexbunker_forget_case( $fold_checks_case );
}
