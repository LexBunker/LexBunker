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
 * A file that changes is read again, and a correction stands over it only
 * when OCR reads the page as it did before. Otherwise the page takes the
 * new reading, since the correction was of other words, and the correction
 * is set aside with the paper (lexbunker_set_aside_corrections()), so the
 * person can put it back from the words pane (lexbunker_restore_words()).
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_words_routes' );

/** The paper's meta that holds the corrections its file was read again without, by page number. */
const LEXBUNKER_SET_ASIDE = '_lexbunker_set_aside';

/**
 * Who may change a page's words: someone who may change the record
 * (lexbunker_can_write()), in person, which is signed in to this site in a
 * browser on a request the screen signed. An application password may not.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_change_words( $request = null ) {
	return lexbunker_in_person( $request, new WP_Error( 'lexbunker_words_in_person', __( 'A page\'s words are changed only by a person signed in to this site in a browser. An application password may not change them.', 'lexbunker' ), array( 'status' => 403 ) ) );
}

/** Registers the four routes the words pane uses: a paper's correctable pages, a correction, its putting back, and a correction set aside put back. */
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
			'permission_callback' => 'lexbunker_can_change_words',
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
		'/papers/(?P<id>\d+)/words/(?P<page>\d+)/restore',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_change_words',
			'callback'            => 'lexbunker_route_restore_words',
			'args'                => array(
				'id'   => $paper,
				'page' => $page,
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/words/(?P<page>\d+)/put-back',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_change_words',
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
 * Puts back the correction a page's file was read again without, and
 * answers with the page as it now is and its paper as the list shows it.
 *
 * @param WP_REST_Request $request The request, with the paper's `id` and the `page`.
 */
function lexbunker_route_restore_words( WP_REST_Request $request ) {
	return lexbunker_restore_words( (int) $request['id'], (int) $request['page'] );
}

/**
 * The corrections a paper's file was read again without, by page number:
 * the words a person typed.
 *
 * @param int $paper_id The paper.
 * @return array<int, string>
 */
function lexbunker_set_aside( int $paper_id ): array {
	$aside = get_post_meta( $paper_id, LEXBUNKER_SET_ASIDE, true );
	return is_array( $aside ) ? $aside : array();
}

/**
 * Sets aside each correction a paper's file was just read again without:
 * a page a person corrected that is no longer kept as corrected, because
 * the file changed and OCR now reads the page otherwise, or nothing here
 * could read it. A correction set aside before stays, until it is put back.
 * One is kept only for a page that is still a scan: a page the new file
 * gives the court's own text has nothing to correct, and a page past its
 * last is not there.
 *
 * @param int   $paper_id The paper.
 * @param array $had      What its scanned pages were kept as before the reading, by page number (lexbunker_given_pages()).
 * @param array $rows     What each page is kept as now, first page first (lexbunker_page_rows()).
 */
function lexbunker_set_aside_corrections( int $paper_id, array $had, array $rows ): void {
	$aside = lexbunker_set_aside( $paper_id );
	foreach ( $had as $page => $was ) {
		if ( LEXBUNKER_READ_EDITED === $was['source'] && LEXBUNKER_READ_EDITED !== ( $rows[ $page - 1 ][1] ?? '' ) ) {
			$aside[ $page ] = $was['body'];
		}
	}
	$aside = array_filter( $aside, static fn ( int $page ): bool => isset( $rows[ $page - 1 ] ) && LEXBUNKER_READ_TEXT !== $rows[ $page - 1 ][1], ARRAY_FILTER_USE_KEY );
	if ( $aside ) {
		update_post_meta( $paper_id, LEXBUNKER_SET_ASIDE, wp_slash( $aside ) );
	} else {
		delete_post_meta( $paper_id, LEXBUNKER_SET_ASIDE );
	}
}

/**
 * Puts back a correction a page's file was read again without: its words
 * become the page's correction over what OCR now reads, which can itself
 * be put back (lexbunker_put_back_words()), and it leaves the corrections
 * set aside.
 *
 * @param int $paper_id The paper.
 * @param int $page     The page's number within the paper, the first being 1.
 * @return array{page: array, paper: array}|WP_Error
 */
function lexbunker_restore_words( int $paper_id, int $page ) {
	$aside = lexbunker_set_aside( $paper_id );
	if ( ! isset( $aside[ $page ] ) ) {
		return new WP_Error( 'lexbunker_nothing_set_aside', __( 'No correction of that page is set aside. Reload the page to see the case as it is now.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$done = lexbunker_save_words( $paper_id, $page, $aside[ $page ] );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	unset( $aside[ $page ] );
	if ( $aside ) {
		update_post_meta( $paper_id, LEXBUNKER_SET_ASIDE, wp_slash( $aside ) );
	} else {
		delete_post_meta( $paper_id, LEXBUNKER_SET_ASIDE );
	}
	return lexbunker_words_answer( $paper_id, $page );
}

/**
 * The pages of a paper that can be corrected, in page order: its scans,
 * which no text layer gave their words. Asked for when the reader presses "Check the words".
 * Each carries as `aside` the correction its file was read again without, or null.
 *
 * @param int $paper_id The paper.
 * @return array{words: list<array{page: int, source: string, body: string, aside: string|null}>}|WP_Error
 */
function lexbunker_words( int $paper_id ) {
	global $wpdb;
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) ) {
		return new WP_Error( 'lexbunker_no_paper', __( 'That paper is no longer in the record. Reload the page to see the case as it is now.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked once, when the words pane opens.
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT page, source, body FROM %i WHERE paper_id = %d AND source <> %s ORDER BY page', lexbunker_pages_table(), $paper_id, LEXBUNKER_READ_TEXT ), ARRAY_A );
	$aside = lexbunker_set_aside( $paper_id );
	return array( 'words' => array_map( static fn ( array $row ): array => lexbunker_words_page( $row ) + array( 'aside' => $aside[ (int) $row['page'] ] ?? null ), $rows ) );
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
		return new WP_Error( 'lexbunker_no_page', __( 'That page of the paper is no longer in the record. Reload LexBunker in your browser to see the case as it is now.', 'lexbunker' ), array( 'status' => 404 ) );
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
		return new WP_Error( 'lexbunker_page_too_long', __( 'That is more text than one page holds. Cut it down to this page’s words.', 'lexbunker' ), array( 'status' => 413 ) );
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
		lexbunker_write_page( $paper_id, $page, $now );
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
		lexbunker_write_page(
			$paper_id,
			$page,
			array(
				// A page corrected while it waited for OCR, with no words or with the court's stamp alone, waits again.
				'source'   => lexbunker_page_is_scan( (string) get_post_meta( $paper_id, '_lexbunker_path', true ), $page, $original ) ? LEXBUNKER_READ_NONE : LEXBUNKER_READ_OCR,
				'body'     => $original,
				'original' => null,
			)
		);
		lexbunker_refresh_paper( $paper_id, $page );
	}
	return lexbunker_words_answer( $paper_id, $page );
}

/**
 * What a save, a put-back or a restore answers with: the page as it now is,
 * with any correction of it still set aside, and its paper as the list
 * shows it.
 *
 * @param int $paper_id The paper.
 * @param int $page     The page's number within the paper, the first being 1.
 * @return array{page: array{page: int, source: string, body: string, aside: string|null}, paper: array}
 */
function lexbunker_words_answer( int $paper_id, int $page ): array {
	return array(
		'page'  => lexbunker_words_page( array( 'page' => $page ) + (array) lexbunker_page( $paper_id, $page ) ) + array( 'aside' => lexbunker_set_aside( $paper_id )[ $page ] ?? null ),
		'paper' => lexbunker_paper_row( $paper_id ),
	);
}
