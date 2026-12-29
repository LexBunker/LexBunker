<?php
/**
 * The court's own list of a case's papers, whichever court kept it: NYSCEF's
 * Document List or a federal docket sheet. The import keeps what the list
 * says on the list's own file; here it is laid over the papers.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * The court's list for a case, as the import kept it on the list's own file:
 * rows by document number, or an empty array when the folder holds no list.
 * A numbered paper that reads like a list is a filing that quotes one, and
 * is not the court's; a list whose file has left the folder is no longer
 * the folder's. A paper that came with a message is never the list.
 *
 * @param int            $case_id The case.
 * @param list<int>|null $ids     Every paper of the case, when the caller holds them with their meta already fetched: the list's file is then found among them and the site is asked nothing.
 * @return array<int, array{title: string, filed: string, motion: int, filer: string, status: string, note: string}>
 */
function lexbunker_court_list( int $case_id, ?array $ids = null ): array {
	$rows = array();
	foreach ( $ids ?? lexbunker_paper_ids( $case_id, '_lexbunker_list' ) as $id ) {
		$list = '' === (string) get_post_meta( $id, '_lexbunker_number', true ) && ! get_post_meta( $id, '_lexbunker_gone', true ) && ! (int) get_post_meta( $id, '_lexbunker_mail_of', true ) ? get_post_meta( $id, '_lexbunker_list', true ) : '';
		if ( is_array( $list ) ) {
			$rows = $list + $rows;
		}
	}
	ksort( $rows );
	return $rows;
}

/**
 * Whether a case's folder holds the court's own list, read. Without it a
 * federal paper has no title and a New York paper no motion, and the screen
 * says what would supply them.
 *
 * @param int $case_id The case.
 *
 * @return bool
 */
function lexbunker_case_has_list( int $case_id ): bool {
	return (bool) get_posts(
		array(
			'post_type'              => LEXBUNKER_PAPER,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- asks only whether two keys are there, within one case's papers, for one row.
				array(
					'key'     => '_lexbunker_list',
					'compare' => 'EXISTS',
				),
				// A list whose file has left the folder is not in it.
				array(
					'key'     => '_lexbunker_gone',
					'compare' => 'NOT EXISTS',
				),
			),
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a case's papers are found by the case's term, which is what a taxonomy is for; the term-relationship index answers it.
				array(
					'taxonomy' => LEXBUNKER_CASE,
					'terms'    => $case_id,
				),
			),
		)
	);
}

/**
 * Fills in, on the numbered papers of a case, what the court's list says of
 * each: the type in full as its title (a download's name is cut short), its
 * motion, its filer, and the day the court's system received it, which dates a paper
 * whose pages carry no stamp. An attachment is under its entry on the list:
 * it takes the entry's motion, filer and day, and keeps its own title, since
 * the entry's is its main document's. Does nothing in a case with no list.
 * A paper whose file has left the folder is filled in like the rest, so it
 * is up to date if its file comes back.
 *
 * @param int            $case_id   The case.
 * @param list<int>|null $paper_ids Only these papers, when given; every paper of the case otherwise.
 */
function lexbunker_apply_court_list( int $case_id, ?array $paper_ids = null ): void {
	$rows = lexbunker_court_list( $case_id );
	if ( ! $rows ) {
		return;
	}
	$court  = (string) get_term_meta( $case_id, 'court', true );
	$given  = null === $paper_ids ? array() : lexbunker_kind_given( $case_id );
	$papers = null === $paper_ids
		? lexbunker_papers( $case_id, true )
		: array_map( static fn ( int $id ): array => lexbunker_paper_row( $id, $court, $given ), $paper_ids );
	foreach ( $papers as $paper ) {
		if ( null === $paper['number'] ) {
			continue;
		}
		$row = $rows[ lexbunker_number_parts( $paper['number'] )[0] ] ?? null;
		update_post_meta( $paper['id'], '_lexbunker_motion', $row && $row['motion'] ? (string) $row['motion'] : '' );
		update_post_meta( $paper['id'], '_lexbunker_filer', wp_slash( $row['filer'] ?? '' ) );
		update_post_meta( $paper['id'], '_lexbunker_received', $row['filed'] ?? '' );
		if ( is_int( $paper['number'] ) && $row && '' !== $row['title'] && $row['title'] !== $paper['title'] ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'         => $paper['id'],
						'post_title' => $row['title'],
					)
				)
			);
		}
	}
}
