<?php
/**
 * Correcting what OCR read.
 *
 * OCR misreads, and search and the tools then quote the mistake. A reader
 * fixes a page's words beside the page (assets/words.js) and they are kept
 * here. The first correction of a page puts what OCR read in the row's
 * `original`, so it can be put back; the page's source becomes `edited`,
 * which OCR never fills again (lexbunker_fill_page() in ocr.php).
 *
 * A correction changes that page's words and nothing else about the paper.
 * Its number and its filed date stay what a reader found on the court's
 * stamp, whatever is typed over the first page, now and when the paper is
 * read again (lexbunker_paper_marks() in import.php).
 *
 * Only a scanned page can be corrected: one with no text layer, or with the
 * court's stamp for all the text it has. The court's own text is not a
 * reading, so there is nothing in it to fix.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_words_routes' );

/** Registers the three routes the words pane uses: a paper's correctable pages, a correction, and its putting back. */
function lexbunker_register_words_routes(): void {
	$paper = array(
		'type'        => 'integer',
		'description' => 'The paper, by id.',
	);
	$page  = array(
		'type'        => 'integer',
		'description' => 'The page\'s number within the paper.',
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/words',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_read',
			'callback'            => 'lexbunker_route_words',
			'args'                => array( 'id' => $paper ),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/words/(?P<page>\d+)',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_write',
			'callback'            => 'lexbunker_route_save_words',
			'args'                => array(
				'id'    => $paper,
				'page'  => $page,
				'words' => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'The page\'s words as the person corrected them.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/words/(?P<page>\d+)/put-back',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_write',
			'callback'            => 'lexbunker_route_put_back_words',
			'args'                => array(
				'id'   => $paper,
				'page' => $page,
			),
		)
	);
}

/**
 * The pages of a paper that can be corrected, each with its words and how
 * they were read: its scanned pages.
 *
 * @param WP_REST_Request $request The request, with the paper's `id`.
 */
function lexbunker_route_words( WP_REST_Request $request ) {
	return lexbunker_words( (int) $request['id'] );
}

/**
 * Keeps a person's correction of one page, and answers with the page as it
 * now is and its paper as the list shows it. Refused for a page that has
 * the court's own text.
 *
 * @param WP_REST_Request $request The request, with the paper's `id`, the `page` and the `words`.
 */
function lexbunker_route_save_words( WP_REST_Request $request ) {
	return lexbunker_save_words( (int) $request['id'], (int) $request['page'], (string) $request['words'] );
}

/**
 * Puts back what OCR read on a corrected page, and answers with the page as
 * it now is and its paper as the list shows it.
 *
 * @param WP_REST_Request $request The request, with the paper's `id` and the `page`.
 */
function lexbunker_route_put_back_words( WP_REST_Request $request ) {
	return lexbunker_put_back_words( (int) $request['id'], (int) $request['page'] );
}

/**
 * The pages of a paper that can be corrected, in page order: its scans,
 * which no text layer gave their words. Asked for when the reader presses "Check the words".
 *
 * @param int $paper_id The paper.
 * @return array{words: list<array{page: int, source: string, body: string}>}|WP_Error
 */
function lexbunker_words( int $paper_id ) {
	global $wpdb;
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) ) {
		return new WP_Error( 'lexbunker_no_paper', __( 'That paper is not in the record.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked once, when the words pane opens.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT page, source, body FROM %i WHERE paper_id = %d AND source <> %s ORDER BY page', lexbunker_pages_table(), $paper_id, LEXBUNKER_READ_TEXT ), ARRAY_A );
	return array( 'words' => array_map( 'lexbunker_words_page', $rows ) );
}

/**
 * A page's row as the words pane is given it.
 *
 * @param array $row The row's page, source and body.
 * @return array{page: int, source: string, body: string}
 */
function lexbunker_words_page( array $row ): array {
	return array(
		'page'   => (int) $row['page'],
		'source' => (string) $row['source'],
		'body'   => (string) $row['body'],
	);
}

/**
 * The row of a page that can be corrected, or why it cannot be.
 *
 * @param int $paper_id The paper.
 * @param int $page     The page's number within the paper, the first being 1.
 * @return array{page: string, source: string, body: string, original: string|null}|WP_Error
 */
function lexbunker_correctable_page( int $paper_id, int $page ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; read once, just before the page is changed.
	$row = LEXBUNKER_PAPER === get_post_type( $paper_id ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT page, source, body, original FROM %i WHERE paper_id = %d AND page = %d', lexbunker_pages_table(), $paper_id, $page ), ARRAY_A ) : null;
	if ( ! $row ) {
		return new WP_Error( 'lexbunker_no_page', __( 'That page is not in the record.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( LEXBUNKER_READ_TEXT === $row['source'] ) {
		return new WP_Error( 'lexbunker_page_has_text', __( 'That page has the court’s own text, which is not corrected here.', 'lexbunker' ), array( 'status' => 409 ) );
	}
	return $row;
}

/**
 * Keeps a person's correction of one page. The first correction sets aside
 * what OCR read; words typed back to exactly that are a page put back.
 * Nothing changes but the page's row and the paper's counts of how its
 * pages were read.
 *
 * @param int    $paper_id The paper.
 * @param int    $page     The page's number within the paper, the first being 1.
 * @param string $words    The page's words as the person corrected them.
 * @return array{page: array, paper: array}|WP_Error
 */
function lexbunker_save_words( int $paper_id, int $page, string $words ) {
	global $wpdb;
	$had = lexbunker_correctable_page( $paper_id, $page );
	if ( is_wp_error( $had ) ) {
		return $had;
	}
	if ( strlen( $words ) > LEXBUNKER_OCR_PAGE_BYTES ) {
		return new WP_Error( 'lexbunker_page_too_long', __( 'That is more text than one page holds.', 'lexbunker' ), array( 'status' => 413 ) );
	}
	$words  = lexbunker_plain_text( $words );
	$edited = LEXBUNKER_READ_EDITED === $had['source'];
	if ( $edited && $words === $had['original'] ) {
		return lexbunker_put_back_words( $paper_id, $page );
	}
	if ( $words !== $had['body'] ) {
		$now = array(
			'source' => LEXBUNKER_READ_EDITED,
			'body'   => $words,
		);
		if ( ! $edited ) {
			$now['original'] = $had['body'];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; nothing of it is kept in the cache, so there is nothing to clear.
		$wpdb->update(
			lexbunker_pages_table(),
			$now,
			array(
				'paper_id' => $paper_id,
				'page'     => $page,
			)
		);
		// Only how the paper's pages were read is counted again: what a person typed is not the court's stamp, so it neither numbers nor dates the paper.
		lexbunker_tally_paper( $paper_id );
	}
	return lexbunker_words_answer( $paper_id, $page );
}

/**
 * Puts back what OCR read on a corrected page, and forgets the correction.
 * A page OCR got nothing from, or had not reached, is unread again.
 *
 * @param int $paper_id The paper.
 * @param int $page     The page's number within the paper, the first being 1.
 * @return array{page: array, paper: array}|WP_Error
 */
function lexbunker_put_back_words( int $paper_id, int $page ) {
	global $wpdb;
	$had = lexbunker_correctable_page( $paper_id, $page );
	if ( is_wp_error( $had ) ) {
		return $had;
	}
	if ( LEXBUNKER_READ_EDITED === $had['source'] ) {
		$original = (string) $had['original'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; nothing of it is kept in the cache, so there is nothing to clear.
		$wpdb->update(
			lexbunker_pages_table(),
			array(
				// A page corrected while it waited for OCR, with no words or with the court's stamp alone, waits again.
				'source'   => lexbunker_page_is_scan( (string) get_post_meta( $paper_id, '_lexbunker_path', true ), $page, $original ) ? LEXBUNKER_READ_NONE : LEXBUNKER_READ_OCR,
				'body'     => $original,
				'original' => null,
			),
			array(
				'paper_id' => $paper_id,
				'page'     => $page,
			)
		);
		lexbunker_refresh_paper( $paper_id, $page );
	}
	return lexbunker_words_answer( $paper_id, $page );
}

/**
 * What a save or a put-back answers with: the page as it now is, and its
 * paper as the list shows it.
 *
 * @param int $paper_id The paper.
 * @param int $page     The page's number within the paper, the first being 1.
 * @return array{page: array{page: int, source: string, body: string}, paper: array}
 */
function lexbunker_words_answer( int $paper_id, int $page ): array {
	return array(
		'page'  => lexbunker_words_page( array( 'page' => $page ) + (array) lexbunker_page( $paper_id, $page ) ),
		'paper' => lexbunker_paper_row( $paper_id ),
	);
}
