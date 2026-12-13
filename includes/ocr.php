<?php
/**
 * Scanned pages read in the reader's browser.
 *
 * A host with tesseract reads a scanned page during the import
 * (lexbunker_ocr_page() in read.php), for as long as the request reading
 * the folder may run (LEXBUNKER_IMPORT_BOX in import.php). A host without
 * it, or with no time left, leaves the page unread, and the file
 * explorer reads it instead: assets/ocr.js asks here
 * which pages of the open case nothing has read, reads each one with the
 * engine in assets/vendor, and sends the words back to be kept. A host that
 * has tesseract now and did not when the case was read does the same for
 * itself: lexbunker_ocr_case(), which `wp lexbunker ocr` runs.
 *
 * A scan is a page with no text layer, or one whose text layer is the
 * court's stamp and next to nothing else (lexbunker_page_is_scan() in read.php):
 * the court's system prints its stamp as text over a scan too. Such a page
 * waits unread with its stamp for its words, and what OCR reads is put
 * under the stamp, which stays as the court set it (lexbunker_ocr_over()).
 *
 * A page with the court's own text is never touched, and neither is one a
 * person corrected (includes/words.php): only a page no reader got words
 * from, or one OCR read before, can be filled.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The most words, in bytes, one page may be given. A dense page of print is a few thousand. */
const LEXBUNKER_OCR_PAGE_BYTES = 200000;

/** The engine's files inside the plugin, put there by bin/vendor-assets.mjs. */
const LEXBUNKER_OCR_VENDOR = 'assets/vendor/';

add_action( 'rest_api_init', 'lexbunker_register_ocr_routes' );

/** Where the browser loads the OCR engine from: this plugin's own folder. '' when the engine was not shipped with it. */
function lexbunker_ocr_vendor_url(): string {
	return is_readable( dirname( LEXBUNKER_FILE ) . '/' . LEXBUNKER_OCR_VENDOR . 'tesseract/worker.min.js' )
		? plugins_url( LEXBUNKER_OCR_VENDOR, LEXBUNKER_FILE )
		: '';
}

/** Registers the routes the browser's OCR uses: which pages of a case are unread, which pages of one paper need reading, and the words read from one. */
function lexbunker_register_ocr_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/unread',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_read',
			'callback'            => 'lexbunker_route_unread',
			'args'                => array(
				'case' => array(
					'type'        => 'integer',
					'required'    => true,
					'description' => 'The case, by id.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/unread',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_write',
			'callback'            => 'lexbunker_route_paper_unread',
			'args'                => array(
				'id' => array(
					'type'        => 'integer',
					'description' => 'The paper, by id.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/pages/(?P<page>\d+)',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_write',
			'callback'            => 'lexbunker_route_fill_page',
			'args'                => array(
				'id'    => array(
					'type'        => 'integer',
					'description' => 'The paper, by id.',
				),
				'page'  => array(
					'type'        => 'integer',
					'description' => 'The page\'s number within the paper.',
				),
				'words' => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'The words OCR read on the page; empty for a page it found blank.',
				),
			),
		)
	);
}

/**
 * The pages of a case nothing has read yet, for the browser to read with
 * OCR: `pages`, each with its `paper` and `page`.
 *
 * @param WP_REST_Request $request The request, with the `case`.
 */
function lexbunker_route_unread( WP_REST_Request $request ) {
	return array( 'pages' => lexbunker_unread_pages( (int) $request['case'] ) );
}

/**
 * Keeps the words the browser's OCR read from one page, and answers with
 * the paper as the list now shows it. Refused for a page that has the
 * court's own text or a person's correction.
 *
 * @param WP_REST_Request $request The request, with the paper's `id`, the `page` and the `words`.
 */
function lexbunker_route_fill_page( WP_REST_Request $request ) {
	return lexbunker_fill_page( (int) $request['id'], (int) $request['page'], (string) $request['words'] );
}

/**
 * The pages of a case no reader has got words from, in page order within
 * each paper. A paper whose file is gone is left out: there is nothing to
 * read it from.
 *
 * @param int $case_id The case.
 * @return list<array{paper: int, page: int}>
 */
function lexbunker_unread_pages( int $case_id ): array {
	global $wpdb;
	$papers = get_posts(
		array(
			'post_type'              => LEXBUNKER_PAPER,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a case's papers are found by the case's term, which is what a taxonomy is for; the term-relationship index answers it.
				array(
					'taxonomy' => LEXBUNKER_CASE,
					'terms'    => $case_id,
				),
			),
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the count of unread pages is kept on the paper so this never opens the pages table; it is asked within one case's papers.
				array(
					'key'     => '_lexbunker_unread',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	$papers = array_values( array_filter( $papers, static fn ( int $id ): bool => is_readable( (string) get_post_meta( $id, '_lexbunker_path', true ) ) ) );
	if ( ! $papers ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked once a request, for the pages still unread at that moment.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT paper_id, page FROM %i WHERE source = %s AND paper_id IN (' . implode( ',', array_fill( 0, count( $papers ), '%d' ) ) . ') ORDER BY paper_id, page',
			array_merge( array( lexbunker_pages_table(), LEXBUNKER_READ_NONE ), $papers )
		)
	);
	return array_map(
		static fn ( object $row ): array => array(
			'paper' => (int) $row->paper_id,
			'page'  => (int) $row->page,
		),
		$rows
	);
}

/**
 * The pages of one paper that need reading, for the browser to read on
 * request: `pages`, their numbers.
 *
 * @param WP_REST_Request $request The request, with the paper's `id`.
 */
function lexbunker_route_paper_unread( WP_REST_Request $request ) {
	$paper_id = (int) $request['id'];
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) ) {
		return new WP_Error( 'lexbunker_no_paper', __( 'That paper is not in the record.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	return array( 'pages' => lexbunker_paper_pages_to_read( $paper_id ) );
}

/**
 * Whether a page of a paper waits for OCR's words: nothing has read it, or
 * it is a scan (lexbunker_page_is_scan()) kept as its text layer, a header
 * over a picture, that OCR has not yet been shown. A page OCR read, a person
 * corrected, or was shown and found no more on (settled) is not one.
 *
 * @param int    $paper_id The paper.
 * @param int    $page     The page's number, the first being 1.
 * @param string $source   How the page is kept (LEXBUNKER_READ_*).
 * @param string $body     The page's words.
 */
function lexbunker_page_waits( int $paper_id, int $page, string $source, string $body ): bool {
	if ( LEXBUNKER_READ_NONE === $source ) {
		return true;
	}
	return LEXBUNKER_READ_TEXT === $source
		&& ! in_array( $page, lexbunker_settled_pages( $paper_id ), true )
		&& lexbunker_page_is_scan( (string) get_post_meta( $paper_id, '_lexbunker_path', true ), $page, $body );
}

/**
 * The numbers of a paper's pages that wait for OCR's words, first page
 * first (lexbunker_page_waits()). Empty when the paper's file is gone.
 *
 * @param int $paper_id The paper.
 * @return list<int>
 */
function lexbunker_paper_pages_to_read( int $paper_id ): array {
	global $wpdb;
	if ( ! is_readable( (string) get_post_meta( $paper_id, '_lexbunker_path', true ) ) ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked once for the paper in hand.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT page, source, body FROM %i WHERE paper_id = %d AND source IN ( %s, %s ) ORDER BY page', lexbunker_pages_table(), $paper_id, LEXBUNKER_READ_NONE, LEXBUNKER_READ_TEXT ) );
	$wait = array();
	foreach ( $rows as $row ) {
		if ( lexbunker_page_waits( $paper_id, (int) $row->page, (string) $row->source, (string) $row->body ) ) {
			$wait[] = (int) $row->page;
		}
	}
	return $wait;
}

/**
 * Keeps the words OCR read from one page, and brings the paper up to date
 * with them, so a scan gets the number and filed date its stamp could not
 * give before. A page with no text layer that came back blank is kept as
 * read, with no words.
 *
 * A page that waited with the court's stamp keeps the stamp, with what OCR
 * read beyond it underneath. When OCR read nothing beyond it, the page is
 * its text layer and no more: the court's own text, which is not read again
 * while the file is the same (lexbunker_ocr_over() in read.php).
 *
 * @param int    $paper_id The paper.
 * @param int    $page     The page's number within the paper, the first being 1.
 * @param string $words    The words OCR read; '' for a page it found blank.
 * @return array|WP_Error The paper, as lexbunker_paper_row() gives it.
 */
function lexbunker_fill_page( int $paper_id, int $page, string $words ) {
	global $wpdb;
	$had = LEXBUNKER_PAPER === get_post_type( $paper_id ) ? lexbunker_page( $paper_id, $page ) : null;
	if ( ! $had ) {
		return new WP_Error( 'lexbunker_no_page', __( 'That page is not in the record.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( LEXBUNKER_READ_OCR !== $had['source'] && ! lexbunker_page_waits( $paper_id, $page, (string) $had['source'], (string) $had['body'] ) ) {
		return new WP_Error( 'lexbunker_page_has_text', __( 'That page has its own text or a correction, so OCR does not replace it.', 'lexbunker' ), array( 'status' => 409 ) );
	}
	if ( strlen( $words ) > LEXBUNKER_OCR_PAGE_BYTES ) {
		return new WP_Error( 'lexbunker_page_too_long', __( 'That is more text than one page holds.', 'lexbunker' ), array( 'status' => 413 ) );
	}
	$words = lexbunker_plain_text( $words );
	// A page still waiting holds its text layer, the court's stamp or a header; one OCR read before holds the stamp's lines among its words.
	$layer = LEXBUNKER_READ_OCR !== $had['source'] ? trim( (string) $had['body'] ) : lexbunker_stamp_lines( (string) $had['body'] );
	$now   = array(
		'source' => LEXBUNKER_READ_OCR,
		'body'   => $words,
	);
	if ( '' !== $layer ) {
		// A page OCR read before stays OCR's, however little it reads now: only one that waited can turn out to be its text layer and no more.
		list( $body, $read ) = LEXBUNKER_READ_OCR === $had['source'] ? array( rtrim( $layer . "\n\n" . lexbunker_ocr_beyond( $layer, $words ) ), true ) : lexbunker_ocr_over( $layer, $words );
		$now                 = array(
			'source' => $read ? LEXBUNKER_READ_OCR : LEXBUNKER_READ_TEXT,
			'body'   => $body,
		);
		if ( ! $read ) {
			lexbunker_keep_settled( $paper_id, array( $page ) );
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; nothing of it is kept in the cache, so there is nothing to clear.
	$wpdb->update(
		lexbunker_pages_table(),
		$now,
		array(
			'paper_id' => $paper_id,
			'page'     => $page,
		),
		array( '%s', '%s' ),
		array( '%d', '%d' )
	);
	lexbunker_refresh_paper( $paper_id, $page );
	return lexbunker_paper_row( $paper_id );
}

/**
 * Reads, on this computer, the pages of a case nothing has read yet, and
 * keeps the words of each as it is read. It reads only pages no reader got
 * words from, so the court's own text and a person's correction are never
 * touched. A page with no text layer that tesseract finds no words on stays
 * unread. A page that waited with the court's stamp does not: with nothing
 * found beyond the stamp, or no picture on it to read, it is its text layer.
 *
 * @param int           $case_id The case.
 * @param callable|null $on_page Called after each page is tried, with how many pages there are in all.
 * @param callable|null $ocr     What reads a scanned page, given the PDF's path and the page's number; tesseract on this computer (lexbunker_ocr_page()) when left out.
 * @return array{pages: int, read: int}|WP_Error How many pages were waiting and how many no longer are;
 *         an error when this computer lacks the programs that read a scan and no other reader is given.
 */
function lexbunker_ocr_case( int $case_id, ?callable $on_page = null, ?callable $ocr = null ) {
	$lacks = $ocr ? array() : lexbunker_ocr_lacks();
	$ocr ??= 'lexbunker_ocr_page';
	if ( $lacks ) {
		return new WP_Error(
			'lexbunker_no_ocr',
			sprintf(
				/* translators: %s: the names of the programs this computer does not have. */
				__( 'Reading scanned pages here needs tesseract and poppler on this computer, and it has no %s. Without them, open the case in a browser and the pages are read there.', 'lexbunker' ),
				implode( ', ', $lacks )
			)
		);
	}
	$pages = lexbunker_unread_pages( $case_id );
	$read  = 0;
	foreach ( $pages as $page ) {
		$path    = (string) get_post_meta( $page['paper'], '_lexbunker_path', true );
		$stamped = '' !== trim( (string) ( lexbunker_page( $page['paper'], $page['page'] )['body'] ?? '' ) );
		// Print under a stamp has no picture for tesseract to read, and is not shown to it.
		$words = $stamped && false === lexbunker_page_has_picture( $path, $page['page'] ) ? '' : (string) $ocr( $path, $page['page'] );
		if ( ( '' !== $words || $stamped ) && ! is_wp_error( lexbunker_fill_page( $page['paper'], $page['page'], $words ) ) ) {
			++$read;
		}
		if ( $on_page ) {
			$on_page( count( $pages ) );
		}
	}
	return array(
		'pages' => count( $pages ),
		'read'  => $read,
	);
}

/**
 * Brings a paper up to date after OCR's words reached one of its pages or
 * were put back there: how its pages were read, whether they are now seen
 * to be a transcript's, and, when the page is its first, the number and
 * filed date on the stamp, and what a federal header there tells the
 * paper's case (lexbunker_case_from_stamp()). A person's correction does
 * not come through here: it changes the page's words and nothing the paper
 * has from its stamp (lexbunker_save_words() in words.php).
 *
 * @param int $paper_id The paper.
 * @param int $page     The number of the page whose words are OCR's again.
 */
function lexbunker_refresh_paper( int $paper_id, int $page ): void {
	lexbunker_tally_paper( $paper_id );
	lexbunker_keep_transcript( $paper_id, lexbunker_page_bodies( $paper_id ) );
	if ( 1 !== $page ) {
		return;
	}
	$numbered = '' !== (string) get_post_meta( $paper_id, '_lexbunker_number', true );
	$first    = lexbunker_page( $paper_id, 1 );
	foreach ( lexbunker_paper_marks( (string) get_post_meta( $paper_id, '_lexbunker_path', true ), $first['body'] ?? '' ) as $key => $value ) {
		update_post_meta( $paper_id, $key, $value );
	}
	$cases = wp_get_object_terms( $paper_id, LEXBUNKER_CASE, array( 'fields' => 'ids' ) );
	// A PDF that came with a mail message says nothing of the case, and takes no number to look up on the court's list.
	$of_mail = lexbunker_is_mail_file( (string) get_post_meta( $paper_id, '_lexbunker_path', true ) );
	foreach ( is_wp_error( $cases ) || $of_mail ? array() : $cases as $case_id ) {
		lexbunker_case_from_stamp( (int) $case_id, $first['body'] ?? '' );
		// A paper that has just learned its number takes what the court's list says of that number.
		if ( ! $numbered && '' !== (string) get_post_meta( $paper_id, '_lexbunker_number', true ) ) {
			lexbunker_apply_court_list( (int) $case_id );
		}
	}
}

/**
 * Text as a page's words are kept: valid UTF-8, lines ending in a newline, no control characters.
 *
 * @param string $text The text as it arrived.
 */
function lexbunker_plain_text( string $text ): string {
	$text = wp_check_invalid_utf8( $text, true );
	$text = (string) preg_replace( '/\r\n?/', "\n", $text );
	return trim( (string) preg_replace( '/[^\P{C}\n\t]/u', '', $text ) );
}
