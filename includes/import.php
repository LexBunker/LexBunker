<?php
/**
 * Import: a folder of PDFs becomes a case.
 *
 * The folder is linked, not copied. Reading it has two steps. Listing it
 * (lexbunker_list_folder()) makes the case and a paper for every PDF from
 * what the file's name says, which takes no time to speak of. Reading it
 * (lexbunker_read_folder()) opens each PDF that is new or changed and leaves
 * the rest, so it is safe to run after every download. A paper whose file
 * has left the folder is marked as gone and kept (lexbunker_mark_gone()); a
 * folder that cannot be read changes nothing. A file that cannot be opened
 * is recorded as that, not as read, and is tried again the next time the
 * folder is listed (lexbunker_unopened_paper()). The command line
 * (`wp lexbunker import`, in includes/class-lexbunker-cli.php) does both in
 * one go; the file explorer lists, then reads a few papers at a time
 * (assets/folder.js), so its screen never waits on a long request and a
 * reading cut short is taken up where it stopped.
 *
 * A folder is one case of every PDF under it, or else, for a folder that
 * holds the papers of several cases or one case among other PDFs such as
 * the Downloads folder, a case limited to an index number: only the PDFs
 * whose NYSCEF names carry the number, with the court's list for it, are
 * its files (includes/downloads.php). Listing, reading and marking papers
 * as gone all work from lexbunker_case_files(), the files a case is made
 * of, so a case limited to a number never reads, or gives up, anything else.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * Seconds one request from the file explorer spends reading papers before
 * it answers. A paper begun is kept, but its scanned pages are read by OCR
 * only while the box lasts: the ones it leaves no time for wait for OCR to
 * reach them afterwards (includes/ocr.php), so a scan of any length takes
 * one request no longer than a short one.
 */
const LEXBUNKER_IMPORT_BOX = 2.0;

/** How many requests a file may end, by outlasting what the host allows a request, before it is set aside as not opened (lexbunker_import_paper_begun()). */
const LEXBUNKER_READ_TRIES = 2;

/** Seconds a case counts as being read after the last sign of it: a reading that ends clears the sign, one that is cut short leaves it to run out (lexbunker_case_reading()). */
const LEXBUNKER_READING_FOR = 60;

/**
 * Whether a case is being read right now: a reading of its folder
 * (lexbunker_read_folder()) has begun or finished a paper within
 * LEXBUNKER_READING_FOR seconds and has not ended. A case whose papers only
 * wait to be read is not being read; nothing is under way for them.
 *
 * @param int $case_id The case.
 * @return bool
 */
function lexbunker_case_reading( int $case_id ): bool {
	$since = (int) get_term_meta( $case_id, 'reading', true );
	return $since > 0 && time() - $since < LEXBUNKER_READING_FOR;
}

/**
 * Whether the case is still in the database, asked of the database itself:
 * a reading that began before the case was removed in another request
 * would otherwise be told by a cache it filled before.
 *
 * @param int $case_id The case.
 * @return bool
 */
function lexbunker_case_stands( int $case_id ): bool {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", $case_id, LEXBUNKER_CASE ) );
}

/**
 * Reads a folder into its case in one go, making the case the first time.
 *
 * @param string $folder The folder's path.
 * @param string $number The index number to limit the case to; '' to let the folder say (lexbunker_folder_scope()).
 * @param bool   $whole  Whether to read every PDF under the folder as one case, whatever else is in it.
 * @return array{case: int, name: string, added: int, changed: int, kept: int, unread: int, total: int, left: int, read: list<int>, failed: list<int>, listed: bool}|WP_Error
 */
function lexbunker_import_folder( string $folder, string $number = '', bool $whole = false ) {
	$listed = lexbunker_list_folder( $folder, $number, $whole );
	return is_wp_error( $listed ) ? $listed : lexbunker_read_folder( $listed['case'] );
}

/**
 * Lists a folder as its case, making the case the first time: every PDF in
 * it gets a paper, told by its file's name alone, and each one that is new
 * or has changed is marked as waiting to be read. A paper whose file is no
 * longer there is marked as gone, and one whose file is back is not. A
 * file that could not be opened the last time is put back in line, so each
 * listing of the folder tries it once more. A folder that is not there, or
 * gives up no PDF, is refused before anything is marked.
 *
 * A folder that holds the papers of more than one case, or of one among
 * many other PDFs, is not made a case until it is said which: it answers
 * with the question (lexbunker_which_case()), and is listed again with the
 * `$number` chosen. With `$number` the case is limited to that index
 * number's PDFs (lexbunker_only_files()); `$whole` says the whole folder is
 * the case anyway.
 *
 * @param string $folder The folder's path.
 * @param string $number The index number to limit the case to; '' to let the folder say (lexbunker_folder_scope()).
 * @param bool   $whole  Whether to read every PDF under the folder as one case, whatever else is in it.
 * @return array{case: int, name: string, only: string, passed: int, total: int, left: int}|WP_Error
 *         `only` is the index number the case is limited to, '' for the whole folder, and `passed` how many PDFs in the folder are not the case's.
 */
function lexbunker_list_folder( string $folder, string $number = '', bool $whole = false ) {
	$folder = realpath( $folder );
	if ( ! $folder || ! is_dir( $folder ) ) {
		return new WP_Error( 'lexbunker_no_folder', __( 'That folder is not on this computer, or WordPress may not read it. If it was moved or renamed, put it back as it was, then try again.', 'lexbunker' ) );
	}
	$only = lexbunker_folder_scope( $folder, $number, $whole );
	if ( is_wp_error( $only ) ) {
		return $only;
	}
	if ( '' === $only ) {
		$found = array(
			'files'  => lexbunker_folder_pdfs( $folder ),
			'lists'  => array(),
			'passed' => 0,
			'seen'   => array(),
		);
	} else {
		// The lists a case of this number has found before are kept while their files are as they were; others are looked for only here, never while reading.
		$found = lexbunker_only_files( $folder, $only, lexbunker_case_lists( lexbunker_case_at( $folder, $only ) ), true );
	}
	$files = $found['files'];
	if ( ! $files ) {
		return lexbunker_no_papers( $only );
	}
	$case_id = lexbunker_case_for_folder( $folder, $files, $only );
	if ( is_wp_error( $case_id ) ) {
		return $case_id;
	}
	if ( '' !== $only ) {
		lexbunker_keep_scope( $case_id, $found );
	}

	$back = lexbunker_mark_gone( $case_id, $files, array_diff( $found['seen'], $files ) );
	// A file that could not be opened is in line again: each listing of the folder tries it once more.
	foreach ( lexbunker_paper_ids( $case_id, '_lexbunker_failed' ) as $paper_id ) {
		delete_post_meta( $paper_id, '_lexbunker_failed' );
	}
	$waiting   = lexbunker_files_to_read( $case_id, $files );
	$defendant = lexbunker_case_defendant( $case_id, $files );
	$new       = 0;
	wp_defer_term_counting( true );
	foreach ( $waiting as $file ) {
		$paper_id = $file['paper'];
		if ( ! $paper_id ) {
			$paper_id = lexbunker_list_paper( $file['path'], $case_id, $defendant );
			++$new;
		}
		update_post_meta( $paper_id, '_lexbunker_waiting', 1 );
	}
	wp_defer_term_counting( false );
	// A list read on an earlier visit titles and dates the papers that have just arrived; a list that is back in the folder, those that arrived while it was away.
	if ( $new || $back ) {
		lexbunker_apply_court_list( $case_id );
	}
	return array(
		'case'   => $case_id,
		'name'   => get_term( $case_id )->name,
		'only'   => $only,
		'passed' => $found['passed'],
		'total'  => count( $files ) + count( array_filter( array_column( $waiting, 'mail' ) ) ),
		'left'   => count( $waiting ),
	);
}

/**
 * Reads the PDFs of a case's folder that are new or changed, the court's
 * own list among the first, and stops when none is left or, given a time
 * box, when the box is spent. A folder that is not there, or gives up no
 * PDF, is an error and changes nothing: it is not taken for a folder with
 * nothing left to read.
 *
 * With a time box no paper is begun once the box is spent, and no scanned
 * page is read by OCR either, so one long scan cannot hold a request: the
 * paper is kept with those pages unread (lexbunker_page_rows()). A file
 * that cannot be opened is gone through like the rest and counted apart.
 *
 * @param int           $case_id The case.
 * @param float         $box     Seconds to read for; 0 reads everything.
 * @param callable|null $ocr     What reads a scanned page, given the PDF's path and the page's number; tesseract on this computer (lexbunker_ocr_page()) when left out.
 * @return array{case: int, name: string, added: int, changed: int, kept: int, unread: int, total: int, left: int, read: list<int>, failed: list<int>, listed: bool}|WP_Error
 *         `read` is the papers gone through this time, `failed` those of them whose files could not be opened, which
 *         `added`, `changed` and `unread` leave out, and `listed` whether the court's list was read.
 */
function lexbunker_read_folder( int $case_id, float $box = 0.0, ?callable $ocr = null ) {
	$case = get_term( $case_id, LEXBUNKER_CASE );
	if ( ! $case instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$folder  = (string) get_term_meta( $case_id, 'folder', true );
	$found   = lexbunker_case_files( $case_id );
	$files   = $found['files'];
	$waiting = lexbunker_files_to_read( $case_id, $files );
	// The PDFs that came with mail are kept by the site, not in the folder: they are read, and counted, even when the folder is not there.
	$total = count( $files ) + count( array_filter( array_column( $waiting, 'mail' ) ) );
	if ( ! $files && ! $waiting ) {
		// A folder that gives up no PDF, emptied or closed to this site, does not say that its papers have been read.
		return '' === $folder || ! is_dir( $folder )
			? new WP_Error( 'lexbunker_no_folder', __( 'That folder is not on this computer, or WordPress may not read it. If it was moved or renamed, put it back as it was, then try again.', 'lexbunker' ) )
			: lexbunker_no_papers( (string) get_term_meta( $case_id, 'only', true ) );
	}
	if ( '' !== (string) get_term_meta( $case_id, 'only', true ) ) {
		lexbunker_keep_scope( $case_id, $found );
	}
	$tally = array(
		'case'    => $case_id,
		'name'    => $case->name,
		'added'   => 0,
		'changed' => 0,
		'kept'    => $total - count( $waiting ),
		'unread'  => 0,
		'total'   => $total,
		'left'    => count( $waiting ),
		'read'    => array(),
		'failed'  => array(),
		'listed'  => false,
	);
	// When the reading began and, with a time box, the moment the box is spent.
	$began = microtime( true );
	$until = $box > 0 ? $began + $box : 0.0;
	// Where the party ends in each name is read from the folder as it now is, before any paper is titled; it can name the case again.
	if ( $files ) {
		lexbunker_case_defendant( $case_id, $files );
	}
	$tally['name'] = get_term( $case_id, LEXBUNKER_CASE )->name;
	// The case is being read until this ends; a case removed meanwhile (lexbunker_forget_case()) is not written to again.
	update_term_meta( $case_id, 'reading', time() );
	$removed = false;
	wp_defer_term_counting( true );
	foreach ( $waiting as $file ) {
		if ( $until && $tally['read'] && microtime( true ) >= $until ) {
			break;
		}
		if ( ! lexbunker_case_stands( $case_id ) ) {
			$removed = true;
			break;
		}
		update_term_meta( $case_id, 'reading', time() );
		$paper_id = lexbunker_import_paper_begun( $file['path'], $case_id, $file['paper'], $file['mark'], $file['same'], $until, $ocr );
		if ( ! lexbunker_case_stands( $case_id ) ) {
			// Removed while this paper was read: it is not left behind as a paper of no case.
			wp_delete_post( $paper_id, true );
			$removed = true;
			break;
		}
		--$tally['left'];
		$tally['read'][] = $paper_id;
		if ( metadata_exists( 'post', $paper_id, '_lexbunker_failed' ) ) {
			$tally['failed'][] = $paper_id;
			continue;
		}
		++$tally[ $file['added'] ? 'added' : 'changed' ];
		$tally['unread'] += (int) get_post_meta( $paper_id, '_lexbunker_unread', true );
		$tally['listed']  = $tally['listed'] || metadata_exists( 'post', $paper_id, '_lexbunker_list' );
	}
	wp_defer_term_counting( false );
	if ( $removed ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	delete_term_meta( $case_id, 'reading' );
	// A list just read fills in every paper, those read before it too; otherwise the list read earlier fills in the papers just read.
	if ( $tally['read'] ) {
		lexbunker_apply_court_list( $case_id, $tally['listed'] ? null : $tally['read'] );
	}
	// With nothing left, no paper waits: not even one whose file has since left the folder.
	if ( 0 === $tally['left'] ) {
		foreach ( lexbunker_paper_ids( $case_id, '_lexbunker_waiting' ) as $paper_id ) {
			delete_post_meta( $paper_id, '_lexbunker_waiting' );
		}
	}
	return $tally;
}

/**
 * Reads one PDF as lexbunker_import_paper() does, noting on the case that
 * the file is begun and, once it is read, that it is done. A request that a
 * file ends, by taking longer or more memory than the host allows, leaves
 * the note behind. One ending is not held against the file, since a site
 * stopped while it read leaves the same note; a file that has ended
 * LEXBUNKER_READ_TRIES requests is not opened again: it is recorded as not
 * opened (lexbunker_unopened_paper()), so the rest are read, and like any
 * such file it is tried once more when the folder is next listed.
 *
 * @param string        $path     The PDF's path.
 * @param int           $case_id  The case the paper is in.
 * @param int           $paper_id The paper the file already has; 0 for a file with none.
 * @param string        $mark     The file's size and the moment it last changed, as they are now.
 * @param bool          $same     Whether the file still holds what the paper was read from.
 * @param float         $until    The moment after which no more of its scanned pages are read by OCR; 0 for no such moment.
 * @param callable|null $ocr      What reads a scanned page; lexbunker_ocr_page() when left out.
 * @return int The paper.
 */
function lexbunker_import_paper_begun( string $path, int $case_id, int $paper_id, string $mark, bool $same = false, float $until = 0.0, ?callable $ocr = null ): int {
	// The file as it is told from another begun: by where it is and how large. A PDF that came with a message is written again each time the message is added, so the moment it changed says nothing.
	$file  = $path . ':' . (int) strtok( $mark, ':' );
	$begun = (array) get_term_meta( $case_id, 'begun', true );
	$tries = ( $begun['file'] ?? '' ) === $file ? (int) ( $begun['tries'] ?? 0 ) : 0;
	if ( $tries >= LEXBUNKER_READ_TRIES ) {
		delete_term_meta( $case_id, 'begun' );
		return lexbunker_unopened_paper( $path, $case_id, $paper_id, $mark );
	}
	update_term_meta(
		$case_id,
		'begun',
		array(
			'file'  => $file,
			'tries' => $tries + 1,
		)
	);
	$paper_id = lexbunker_import_paper( $path, $case_id, $paper_id, $mark, $same, $until, $ocr );
	delete_term_meta( $case_id, 'begun' );
	return $paper_id;
}

/**
 * The PDFs of a case's folder that have not been read as they now are, in
 * the order they are read: first the files whose names state no document
 * number, since the court's own list is one of those and titles and dates
 * the rest, then the others in the folder's order. A file that could not be
 * opened as it now is (`_lexbunker_failed`) is not among them until the
 * folder is listed again: asked for at every request, it would hold up the
 * rest.
 *
 * @param int      $case_id The case.
 * @param string[] $files   The folder's PDFs.
 * @return list<array{path: string, paper: int, mark: string, added: bool}>
 *         `paper` is 0 for a file with no paper yet; `added` tells a file never read from one that changed; `mail` is a PDF kept with a message, which is not in the folder; `same` is a file that still holds what was read, read again because the reader is newer.
 */
function lexbunker_files_to_read( int $case_id, array $files ): array {
	$ids = lexbunker_paper_ids( $case_id );
	update_meta_cache( 'post', $ids );
	$known = array();
	foreach ( $ids as $id ) {
		$known[ (string) get_post_meta( $id, '_lexbunker_path', true ) ] = $id;
	}
	$waiting = array();
	foreach ( $files as $path ) {
		$mark     = filesize( $path ) . ':' . filemtime( $path );
		$paper_id = $known[ $path ] ?? 0;
		if ( $paper_id && (string) get_post_meta( $paper_id, '_lexbunker_failed', true ) === $mark ) {
			continue;
		}
		$was  = $paper_id ? (string) get_post_meta( $paper_id, '_lexbunker_mark', true ) : '';
		$same = '' !== $was && lexbunker_same_file( $paper_id, $path, $was === $mark );
		if ( $same && $was !== $mark ) {
			// Touched, synced or restored, and still the file that was read: its pages, corrections among them, stand.
			update_post_meta( $paper_id, '_lexbunker_mark', $mark );
		}
		// The same file is read again only when how a file is read has changed since.
		if ( $same && LEXBUNKER_READER === (string) get_post_meta( $paper_id, '_lexbunker_reader', true ) ) {
			continue;
		}
		if ( $same || $was !== $mark ) {
			$waiting[] = array(
				'path'  => $path,
				'paper' => $paper_id,
				'mark'  => $mark,
				'added' => '' === $was,
				'same'  => $same,
			);
		}
	}
	$numbered = static fn ( array $file ): int => (int) ( null !== lexbunker_read_name( basename( $file['path'] ) ) || null !== lexbunker_named_number( basename( $file['path'] ) ) );
	// A stable sort: within each half the folder's order stands.
	usort( $waiting, static fn ( array $a, array $b ): int => $numbered( $a ) <=> $numbered( $b ) );
	// The PDFs that came with mail are kept by the site, not in the folder, so no listing of the folder reaches them: they are read again here, after the folder's own files.
	foreach ( $known as $path => $paper_id ) {
		if ( ! (int) get_post_meta( $paper_id, '_lexbunker_mail_of', true ) || ! lexbunker_is_mail_file( $path ) || ! is_readable( $path ) || LEXBUNKER_READER === (string) get_post_meta( $paper_id, '_lexbunker_reader', true ) ) {
			continue;
		}
		$mark = filesize( $path ) . ':' . filemtime( $path );
		if ( (string) get_post_meta( $paper_id, '_lexbunker_failed', true ) === $mark ) {
			continue;
		}
		$was       = (string) get_post_meta( $paper_id, '_lexbunker_mark', true );
		$waiting[] = array(
			'path'  => $path,
			'paper' => $paper_id,
			'mark'  => $mark,
			'added' => false,
			'same'  => '' !== $was && lexbunker_same_file( $paper_id, $path, $was === $mark ),
			'mail'  => true,
		);
	}
	return $waiting;
}

/**
 * Puts the papers of a case that an older reader read in line to be read
 * again, so that a person opening the case, or a command run on a schedule
 * (lexbunker_reread_cases()), needs no one to list the folder first. Only a
 * paper whose file is still there is queued; one that could not be opened,
 * one already waiting, and a message itself (kept as the site wrote it, not
 * read) are left as they are.
 *
 * @param int $case_id The case.
 * @return int How many papers are now waiting for the newer reader.
 */
function lexbunker_queue_old_readers( int $case_id ): int {
	$ids = lexbunker_paper_ids( $case_id );
	update_meta_cache( 'post', $ids );
	$queued = 0;
	foreach ( $ids as $id ) {
		if ( LEXBUNKER_KIND_MAIL === (string) get_post_meta( $id, '_lexbunker_kind', true ) || metadata_exists( 'post', $id, '_lexbunker_gone' ) || '' !== (string) get_post_meta( $id, '_lexbunker_failed', true ) ) {
			continue;
		}
		if ( LEXBUNKER_READER === (string) get_post_meta( $id, '_lexbunker_reader', true ) || ! is_readable( (string) get_post_meta( $id, '_lexbunker_path', true ) ) ) {
			continue;
		}
		update_post_meta( $id, '_lexbunker_waiting', 1 );
		++$queued;
	}
	return $queued;
}

/**
 * Reads again every paper on the site that an older reader read, case by
 * case, for as long as the time box lasts. Run again, it takes up what is
 * left: a paper read is not read twice, so a scheduled job can call it with
 * a box and finish a large site over several runs.
 *
 * @param float $box Seconds to read for; 0 reads everything.
 * @return array{read: int, left: int, failed: int} Papers gone through, papers still waiting, and files that could not be opened.
 */
function lexbunker_reread_cases( float $box = 0.0 ): array {
	$began = microtime( true );
	$tally = array(
		'read'   => 0,
		'left'   => 0,
		'failed' => 0,
	);
	foreach ( lexbunker_cases() as $case ) {
		lexbunker_queue_old_readers( $case['id'] );
		if ( ! lexbunker_paper_ids( $case['id'], '_lexbunker_waiting' ) ) {
			continue;
		}
		$spent = microtime( true ) - $began;
		if ( $box > 0 && $spent >= $box && $tally['read'] ) {
			$tally['left'] += count( lexbunker_paper_ids( $case['id'], '_lexbunker_waiting' ) );
			continue;
		}
		$done = lexbunker_read_folder( $case['id'], $box > 0 ? max( $box - $spent, PHP_FLOAT_EPSILON ) : 0.0 );
		if ( is_wp_error( $done ) ) {
			continue;
		}
		$tally['read']   += count( $done['read'] );
		$tally['left']   += $done['left'];
		$tally['failed'] += count( $done['failed'] );
	}
	return $tally;
}

/**
 * Marks the papers of a case whose files have left its folder, and unmarks
 * those whose files are back. A marked paper is kept as it is, its pages and
 * any correction of them with it, so a file that returns is the paper it
 * was; until then the tools and search leave it out (lexbunker_papers() in
 * record.php). Only a file known to have left is marked
 * (lexbunker_file_left()), and only a paper of the folder: mail added to the
 * case is kept by the site, not in the folder, and is passed over.
 *
 * A case limited to an index number may also pass a file it was looked at
 * and found not to be the case's, though it is there: a list that came to
 * hold another case's, in the place the case's own was. Its paper leaves
 * the case as one whose file has gone, and comes back with the file. Of a
 * file the walk did not see, as one in a folder that cannot be opened, or
 * past the bound, nothing is known, and nothing is marked.
 *
 * @param int      $case_id The case.
 * @param string[] $files   The folder's PDFs as they now are.
 * @param string[] $passed  The PDFs the walk saw and did not take for the case; none for a case of the whole folder.
 * @return list<int> The papers whose files are back.
 */
function lexbunker_mark_gone( int $case_id, array $files, array $passed = array() ): array {
	$here   = array_flip( $files );
	$passed = array_flip( $passed );
	$ids    = lexbunker_paper_ids( $case_id );
	$back   = array();
	update_meta_cache( 'post', $ids );
	foreach ( $ids as $id ) {
		$path = (string) get_post_meta( $id, '_lexbunker_path', true );
		// Mail added to the case, and a PDF that came with it, were never in the folder and cannot leave it.
		if ( lexbunker_is_mail_file( $path ) ) {
			continue;
		}
		$was = metadata_exists( 'post', $id, '_lexbunker_gone' );
		if ( isset( $here[ $path ] ) ) {
			if ( $was ) {
				delete_post_meta( $id, '_lexbunker_gone' );
				$back[] = $id;
			}
		} elseif ( ! $was && ( isset( $passed[ $path ] ) || lexbunker_file_left( $path ) ) ) {
			update_post_meta( $id, '_lexbunker_gone', 1 );
			// Nothing of it is left to read.
			delete_post_meta( $id, '_lexbunker_waiting' );
		}
	}
	return $back;
}

/**
 * Whether a file is known to have left the folder it was in: the nearest
 * folder above it that is still there can be opened, and the file is not
 * under it. A folder that cannot be opened says nothing of the files in it,
 * so a file under one is not known to have left.
 *
 * @param string $path The file's path, as it was when the file was read.
 *
 * @return bool
 */
function lexbunker_file_left( string $path ): bool {
	if ( file_exists( $path ) ) {
		return false;
	}
	$above = dirname( $path );
	while ( ! is_dir( $above ) && dirname( $above ) !== $above ) {
		$above = dirname( $above );
	}
	return is_readable( $above );
}

/**
 * Whether a file is, byte for byte, the one a paper was read from. The mark
 * (size and time) changes when a file is only touched, so a file whose mark
 * moved is asked by what it holds. A paper read before the record kept that
 * is told by its mark alone, and what its file holds is kept from then on.
 *
 * @param int    $paper_id  The paper.
 * @param string $path      Its PDF's path.
 * @param bool   $same_mark Whether the file's size and time are as they were when it was read.
 *
 * @return bool
 */
function lexbunker_same_file( int $paper_id, string $path, bool $same_mark ): bool {
	$kept = (string) get_post_meta( $paper_id, '_lexbunker_hash', true );
	if ( $same_mark && '' !== $kept ) {
		return true;
	}
	$holds = lexbunker_file_hash( $path );
	if ( '' === $kept ) {
		if ( $same_mark && '' !== $holds ) {
			update_post_meta( $paper_id, '_lexbunker_hash', $holds );
		}
		return $same_mark;
	}
	return '' !== $holds && $holds === $kept;
}

/**
 * What a file holds, as one short string that changes when any byte does;
 * '' for a file that cannot be read.
 *
 * @param string $path The file's path.
 *
 * @return string
 */
function lexbunker_file_hash( string $path ): string {
	return is_readable( $path ) ? (string) hash_file( 'sha256', $path ) : '';
}

/**
 * What a paper is called before the court's list names it: the type in its download's name, or else its file's name.
 *
 * @param string $path      The PDF's path.
 * @param string $defendant The defendant as the folder's names spell it (lexbunker_case_defendant()); '' when not known.
 *
 * @return string
 */
function lexbunker_file_title( string $path, string $defendant = '' ): string {
	return lexbunker_read_name( basename( $path ), $defendant )['title'] ?? (string) preg_replace( '/\.pdf$/i', '', basename( $path ) );
}

/**
 * The defendant as a case's NYSCEF names spell it, which says where the
 * party ends and the type begins in each name. Given the folder's PDFs it is
 * read from them and kept with the case; without them it is what was kept.
 *
 * @param int           $case_id The case.
 * @param string[]|null $files   The folder's PDFs as they now are, when the caller has them.
 *
 * @return string
 */
function lexbunker_case_defendant( int $case_id, ?array $files = null ): string {
	$was = (string) get_term_meta( $case_id, 'defendant', true );
	if ( null === $files ) {
		return $was;
	}
	$defendant = lexbunker_shared_defendant( array_map( 'basename', $files ) );
	if ( $defendant !== $was ) {
		update_term_meta( $case_id, 'defendant', $defendant );
		lexbunker_retitle_from_names( $case_id, $was, $defendant );
	}
	return $defendant;
}

/**
 * Gives a case and its papers the names their downloads give them now that
 * the folder says where the defendant ends: a folder that has grown past
 * LEXBUNKER_SHARED_NAMES_MIN names, or a case read before the folder was
 * asked. No PDF is opened. Only a title that is still what the name gave
 * before is changed, so one the court's list gave stands, and so does a
 * case's name once anything else has named it.
 *
 * @param int    $case_id The case.
 * @param string $was     The defendant the names were read with before; '' when none was known.
 * @param string $now     The defendant the folder's names share now.
 */
function lexbunker_retitle_from_names( int $case_id, string $was, string $now ): void {
	$case = get_term( $case_id, LEXBUNKER_CASE );
	$ids  = lexbunker_paper_ids( $case_id );
	update_meta_cache( 'post', $ids );
	$captioned = false;
	foreach ( $ids as $id ) {
		$basename = basename( (string) get_post_meta( $id, '_lexbunker_path', true ) );
		$before   = lexbunker_read_name( $basename, $was );
		$after    = lexbunker_read_name( $basename, $now );
		if ( ! $before || ! $after ) {
			continue;
		}
		if ( $before['title'] !== $after['title'] && get_post_field( 'post_title', $id ) === $before['title'] ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'         => $id,
						'post_title' => $after['title'],
					)
				)
			);
		}
		if ( ! $captioned && $case instanceof WP_Term && $case->name === $before['caption'] && $before['caption'] !== $after['caption'] ) {
			wp_update_term( $case_id, LEXBUNKER_CASE, array( 'name' => wp_slash( $after['caption'] ) ) );
			$captioned = true;
		}
	}
}

/**
 * Every PDF under a folder, by path, however deep. A folder inside it that
 * may not be opened is passed over, and what can be read is still listed.
 *
 * @param string $folder The folder's path.
 * @return list<string>
 */
function lexbunker_folder_pdfs( string $folder ): array {
	return lexbunker_walk_pdfs( $folder )['files'];
}

/**
 * The PDFs under a folder, by path, as far down and as many as is asked. A
 * folder inside it that may not be opened is passed over, and what can be
 * read is still listed.
 *
 * @param string $folder  The folder's path.
 * @param int    $depth   How many folders down to look: 0 is the folder alone, 1 adds the folders directly inside it; -1 is no limit.
 * @param int    $entries The most files and folders to look at in all; 0 is no limit. A walk that reaches it stops there.
 * @return array{files: list<string>, cut: bool} `cut` says the walk stopped at the limit of `$entries`, so there may be PDFs it did not reach.
 */
function lexbunker_walk_pdfs( string $folder, int $depth = -1, int $entries = 0 ): array {
	$files = array();
	$cut   = false;
	try {
		$walk = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
		$walk->setMaxDepth( $depth );
		// What an export of the case's mail wrote into the folder is not the court's: each folder's own list says which files those are (lexbunker_manifest_names()).
		$written = array();
		$seen    = 0;
		foreach ( $walk as $file ) {
			if ( $entries && ++$seen > $entries ) {
				$cut = true;
				break;
			}
			if ( $file->isFile() && 'pdf' === strtolower( $file->getExtension() ) && '.' !== $file->getFilename()[0] ) {
				$in             = $file->getPath();
				$written[ $in ] = $written[ $in ] ?? lexbunker_manifest_names( $in );
				if ( ! isset( $written[ $in ][ strtolower( $file->getFilename() ) ] ) ) {
					$files[] = $file->getPathname();
				}
			}
		}
	} catch ( UnexpectedValueException $e ) {
		// The folder itself may not be opened: it holds nothing this site can read.
		return array(
			'files' => array(),
			'cut'   => false,
		);
	}
	natcasesort( $files );
	return array(
		'files' => array_values( $files ),
		'cut'   => $cut,
	);
}

/**
 * The case a folder belongs to, made when the folder is new. Named by the
 * caption in a NYSCEF download's name, or else by the folder.
 *
 * A folder is one case, known by the path the case keeps, letter for
 * letter, and the index number it is limited to (`only`). A path no case
 * keeps is not always a new folder: it can be another way to a folder a
 * case already has (lexbunker_same_folder()), and is then refused, since
 * read as a second case, or into the first under its other path, it would
 * give every paper twice. So is a folder that has a case of its whole and is
 * asked for by index number, or the other way about: the one case would read
 * what the other does. Two cases limited to different numbers read nothing
 * in common, so one folder may keep several.
 *
 * @param string   $folder The folder's full path.
 * @param string[] $files  The PDFs the case is made of.
 * @param string   $only   The index number the case is limited to; '' for a case of the whole folder. A case limited to a number is a NYSCEF case of that number, named by it when no download's name gives a caption.
 * @return int|WP_Error Term id; an error for a folder that is already a case under another path, or already read by a case that would read the same PDFs.
 */
function lexbunker_case_for_folder( string $folder, array $files, string $only = '' ) {
	$key   = lexbunker_index_key( $only );
	$taken = 0;
	foreach ( lexbunker_case_folders() as $case_id => $kept ) {
		$kept_key = lexbunker_index_key( (string) get_term_meta( $case_id, 'only', true ) );
		if ( $kept === $folder && $kept_key === $key ) {
			return $case_id;
		}
		// Whether the two would read a PDF in common: any pair but two limited to different numbers.
		if ( ! $taken && ( '' === $kept_key || '' === $key || $kept_key === $key ) && lexbunker_same_folder( $kept, $folder ) ) {
			$taken = $case_id;
		}
	}
	if ( $taken ) {
		$kept_only = (string) get_term_meta( $taken, 'only', true );
		$name      = get_term( $taken, LEXBUNKER_CASE )->name;
		if ( lexbunker_index_key( $kept_only ) === $key ) {
			$say = sprintf(
				/* translators: 1: the name of a case; 2: the path of that case's folder. */
				__( 'That folder is already a case on this site: “%1$s”, kept under the path %2$s. Read it again under that path.', 'lexbunker' ),
				$name,
				lexbunker_case_folders()[ $taken ]
			);
		} elseif ( '' === $kept_only ) {
			$say = sprintf(
				/* translators: 1: the name of a case; 2: an index number. */
				__( 'That folder is already one case on this site, “%1$s”, which reads every PDF in it, so a case for index number %2$s would read the same papers twice. To add the folder by index number, remove “%1$s” first.', 'lexbunker' ),
				$name,
				$only
			);
		} else {
			$say = sprintf(
				/* translators: 1: the name of a case; 2: an index number. */
				__( 'That folder already has a case for index number %2$s on this site, “%1$s”, which reads only the PDFs that carry it, so reading every PDF in the folder as one case would read those papers twice. Add the folder by index number, or remove “%1$s” first.', 'lexbunker' ),
				$name,
				$kept_only
			);
		}
		return new WP_Error( 'lexbunker_folder_taken', $say, array( 'status' => 409 ) );
	}

	$said      = null;
	$defendant = lexbunker_shared_defendant( array_map( 'basename', $files ) );
	foreach ( $files as $path ) {
		$said = lexbunker_read_name( basename( $path ), $defendant );
		if ( $said ) {
			break;
		}
	}
	// A case limited to a number is a NYSCEF case of it, though no download's name says so: its Document List may be the only file that carries the number.
	$court  = $said['court'] ?? ( '' !== $only ? 'nyscef' : '' );
	$number = $said['case_number'] ?? $only;
	$name   = $said && '' !== $said['caption'] ? $said['caption'] : ( '' !== $only ? $only : basename( $folder ) );
	// The slug is told apart by the folder, and by the number for a case limited to one: two numbers in a folder may carry one caption.
	$term = wp_insert_term( $name, LEXBUNKER_CASE, array( 'slug' => sanitize_title( $name . '-' . substr( md5( '' === $only ? $folder : $folder . "\0" . $key ), 0, 6 ) ) ) );
	if ( is_wp_error( $term ) ) {
		return $term;
	}
	$case_id = (int) $term['term_id'];
	update_term_meta( $case_id, 'folder', $folder );
	if ( '' !== $only ) {
		update_term_meta( $case_id, 'only', $only );
	}
	update_term_meta( $case_id, 'defendant', $defendant );
	update_term_meta( $case_id, 'court', $court );
	update_term_meta( $case_id, 'number', $number );
	return $case_id;
}

/**
 * The folder every case on the site keeps, by the case's term id, the
 * oldest case first.
 *
 * @return array<int, string>
 */
function lexbunker_case_folders(): array {
	$ids     = get_terms(
		array(
			'taxonomy'   => LEXBUNKER_CASE,
			'hide_empty' => false,
			'fields'     => 'ids',
			'orderby'    => 'term_id',
		)
	);
	$folders = array();
	foreach ( is_wp_error( $ids ) ? array() : $ids as $id ) {
		$folders[ (int) $id ] = (string) get_term_meta( (int) $id, 'folder', true );
	}
	return $folders;
}

/**
 * Whether two paths lead to one folder on disk. A folder can have more than
 * one path: a disk that ignores the case of letters opens it however its
 * name is typed, and a disk can be mounted in two places. The disk's own
 * number for the folder settles it where the host gives one. Where it does
 * not, as under WordPress Playground, two paths that differ only in the
 * case of their letters are one folder when the disk lists them under one
 * spelling.
 *
 * @param string $one   A folder's path.
 * @param string $other Another path, or the same.
 *
 * @return bool
 */
function lexbunker_same_folder( string $one, string $other ): bool {
	if ( $one === $other ) {
		return true;
	}
	if ( ! is_dir( $one ) || ! is_dir( $other ) ) {
		return false;
	}
	$first  = stat( $one );
	$second = stat( $other );
	if ( $first && $second && $first['ino'] && $first['ino'] === $second['ino'] && $first['dev'] === $second['dev'] ) {
		return true;
	}
	return 0 === strcasecmp( $one, $other ) && lexbunker_spelled_path( $one ) === lexbunker_spelled_path( $other );
}

/**
 * A folder's path as the disk spells it: each part of it as the folder
 * above lists it. A disk that ignores the case of letters opens a name
 * however it is typed and lists it one way; a part that is listed as typed,
 * or not listed at all, stays as typed.
 *
 * @param string $path A folder's full path.
 *
 * @return string
 */
function lexbunker_spelled_path( string $path ): string {
	$spelled = '';
	foreach ( array_filter( explode( '/', $path ), 'strlen' ) as $part ) {
		$names = @scandir( '' === $spelled ? '/' : $spelled ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder the system will not list leaves the part as it was typed.
		if ( $names && ! in_array( $part, $names, true ) ) {
			$alike = array_values( array_filter( $names, static fn ( string $name ): bool => 0 === strcasecmp( $name, $part ) ) );
			$part  = 1 === count( $alike ) ? $alike[0] : $part;
		}
		$spelled .= '/' . $part;
	}
	return $spelled;
}

/**
 * Reads one PDF into the record, new or again. A file no reader can open
 * gives no pages, and is recorded as not opened instead
 * (lexbunker_unopened_paper()): nothing the paper already has is touched.
 * A NYSCEF Document List is kept as the case's list, except in a case
 * limited to an index number when its heading names another: that is read
 * as any paper is.
 *
 * @param string        $path     The PDF's path.
 * @param int           $case_id  The case the paper is in.
 * @param int           $paper_id The paper the file already has; 0 for a file with none.
 * @param string        $mark     The file's size and the moment it last changed (`size:mtime`), as they are now.
 * @param bool          $same     Whether the file still holds what the paper was read from, so the words its scanned pages were given stand.
 * @param float         $until    The moment after which no more of its scanned pages are read by OCR, as microtime() counts; 0 for no such moment.
 * @param callable|null $ocr      What reads a scanned page, given the PDF's path and the page's number; lexbunker_ocr_page() when left out.
 * @return int The paper.
 */
function lexbunker_import_paper( string $path, int $case_id, int $paper_id, string $mark, bool $same = false, float $until = 0.0, ?callable $ocr = null ): int {
	global $wpdb;
	$pages      = lexbunker_pdf_pages( $path );
	$list       = null;
	$transcript = false;
	$stamped    = '';
	// A PDF that came with a message is never the court's list, whatever it looks like: anyone can send one.
	$mailed = lexbunker_is_mail_file( $path );
	// A case limited to an index number takes the list that names it and no other: another case's list kept here would title its papers and say what is not here yet.
	$only   = (string) get_term_meta( $case_id, 'only', true );
	$theirs = '' !== $only && ! in_array( lexbunker_index_key( $only ), lexbunker_list_index_keys( $pages[0] ?? '' ), true );
	if ( ! $mailed && ! $theirs && lexbunker_is_nyscef_list( $pages[0] ?? '' ) ) {
		// The court's list is a table, read by where its columns sit.
		$pages = lexbunker_pdf_pages( $path, true );
		$list  = lexbunker_read_nyscef_list( implode( "\n", $pages ) );
	} elseif ( ! $mailed && lexbunker_is_pacer_docket( $pages[0] ?? '' ) ) {
		$pages = lexbunker_pdf_pages( $path, true );
		$list  = lexbunker_read_pacer_docket( implode( "\n", $pages ) );
	} elseif ( lexbunker_is_transcript( $pages ) ) {
		// A transcript is set in numbered lines, so it is read as it is laid out: each line then keeps its number, and a passage can be cited by it. The stamp is still read from the first page as it was first read, where laying it out has moved nothing.
		$transcript = true;
		$stamped    = $pages[0];
		$laid       = lexbunker_program( 'pdftotext' ) ? lexbunker_pdf_pages( $path, true ) : array();
		$pages      = count( $laid ) === count( $pages ) ? $laid : $pages;
	}
	if ( ! $pages ) {
		return lexbunker_unopened_paper( $path, $case_id, $paper_id, $mark );
	}
	// A host with no tesseract has no reader to ask: its scanned pages wait for the browser.
	$had  = $paper_id ? lexbunker_given_pages( $paper_id ) : array();
	$rows = lexbunker_page_rows( $path, $pages, $had, $same, $until, $ocr ?? ( lexbunker_ocr_lacks() ? null : 'lexbunker_ocr_page' ) );
	// The stamp is read from the first page as a reader left it: under a person's correction, from what OCR read there.
	$first = $rows[0] ?? array( '', LEXBUNKER_READ_NONE, null );
	$stamp = LEXBUNKER_READ_EDITED === $first[1] ? (string) $first[2] : $first[0];
	// A transcript's pages are kept as they are laid out, which can pull a stamp apart: its stamp is read from the first page as it was first read.
	$stamp = '' !== $stamped ? $stamped : $stamp;
	$post  = array(
		'ID'          => $paper_id,
		'post_type'   => LEXBUNKER_PAPER,
		'post_status' => 'publish',
		'post_title'  => lexbunker_file_title( $path, lexbunker_case_defendant( $case_id ) ),
		'meta_input'  => array(
			'_lexbunker_path'  => $path,
			'_lexbunker_pages' => count( $rows ),
		) + lexbunker_paper_marks( $path, $stamp ),
	);
	// A PDF that came with a message is titled by the name its sender gave it (lexbunker_keep_message()), which its file's name does not say: read again, it keeps that title.
	if ( $paper_id && (int) get_post_meta( $paper_id, '_lexbunker_mail_of', true ) ) {
		unset( $post['post_title'] );
	}
	$paper_id = $paper_id ? wp_update_post( wp_slash( $post ) ) : wp_insert_post( wp_slash( $post ) );
	wp_set_object_terms( $paper_id, $case_id, LEXBUNKER_CASE );
	// A PDF that came with a message says nothing of the case: it may be another court's paper altogether.
	if ( ! lexbunker_is_mail_file( $path ) ) {
		lexbunker_case_from_stamp( $case_id, $stamp );
	}
	if ( $list ) {
		update_post_meta( $paper_id, '_lexbunker_list', wp_slash( $list ) );
	} else {
		delete_post_meta( $paper_id, '_lexbunker_list' );
	}
	// A scanned transcript is known only now that OCR has given its pages words; one with a text layer was known above. The court's list is neither.
	lexbunker_keep_transcript( $paper_id, $list ? array() : array_column( $rows, 0 ), $transcript );

	$table = lexbunker_pages_table();
	// Each page is written over the one it replaces, and the pages past the last are removed afterwards. A reading cut short here leaves every page whole, as it was or as it now is, so a person's correction is never lost with the page it was on; and it needs nothing of the database that some hosts' tables lack.
	foreach ( $rows as $i => $row ) {
		lexbunker_write_page(
			$paper_id,
			$i + 1,
			array(
				'source'   => $row[1],
				'body'     => $row[0],
				'original' => $row[2],
			),
			true
		);
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; nothing of it is kept in the cache, so there is nothing to clear.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE paper_id = %d AND page > %d', $table, $paper_id, count( $rows ) ) );
	lexbunker_keep_settled( $paper_id, array_keys( array_filter( array_column( $rows, 3 ) ) ), true );
	// A correction the file was read again without is kept, to be put back from the words pane.
	lexbunker_set_aside_corrections( $paper_id, $had, $rows );
	lexbunker_tally_paper( $paper_id );
	// The file counts as read only now that its pages are kept: a reading cut short before this line is begun again the next time.
	update_post_meta( $paper_id, '_lexbunker_hash', lexbunker_file_hash( $path ) );
	update_post_meta( $paper_id, '_lexbunker_reader', LEXBUNKER_READER );
	update_post_meta( $paper_id, '_lexbunker_mark', $mark );
	delete_post_meta( $paper_id, '_lexbunker_waiting' );
	delete_post_meta( $paper_id, '_lexbunker_failed' );
	return $paper_id;
}

/**
 * What each page of a file is kept as: its words, how they were read and,
 * under a correction, what OCR had read. A page with a text layer keeps the
 * court's own words. A scan does not: a page with no text layer, or one
 * whose text layer is the court's stamp and next to nothing else
 * (lexbunker_page_is_scan() in read.php), since the court's system prints its
 * stamp as text over a scan as over any page. A scan keeps the words it was
 * given before when the file is the same, and is read by OCR otherwise.
 *
 * What OCR reads on a stamped scan is kept only when it is more than the
 * stamp (lexbunker_ocr_over()); when it is not, the page is its text layer
 * like any other, and is not read again while the file is the same. A
 * stamped page with no picture on it is print, and is not read at all.
 *
 * OCR takes seconds a page, so a request with a time box reads scanned
 * pages only until the box is spent. A page left over is kept unread, with
 * the stamp it has, and the browser or `wp lexbunker ocr` reads it
 * afterwards (includes/ocr.php); so is every scan on a host with no reader.
 * A page a person corrected is the exception to the box: it is read again
 * whatever time is left, since only that says whether the correction still
 * stands.
 *
 * @param string        $path  The PDF's path.
 * @param string[]      $pages The words of each page's text layer, first page first; '' for a page that has none.
 * @param array         $had   What the paper's scanned pages were kept as before, by page number (lexbunker_given_pages()).
 * @param bool          $same  Whether the file still holds what the paper was read from.
 * @param float         $until The moment after which no more scanned pages are read, as microtime() counts; 0 for no such moment.
 * @param callable|null $ocr   What reads a scanned page, given the PDF's path and the page's number: its words, or '' when it finds none. Null when nothing here can read one.
 * @return list<array{0: string, 1: string, 2: string|null, 3: bool}> For each page its words, its source, what OCR read under a correction,
 *         and whether it is a stamped page OCR could add nothing to.
 */
function lexbunker_page_rows( string $path, array $pages, array $had, bool $same, float $until, ?callable $ocr ): array {
	$rows = array();
	foreach ( $pages as $i => $layer ) {
		$was = $had[ $i + 1 ] ?? null;
		if ( ! lexbunker_page_is_scan( $path, $i + 1, $layer ) ) {
			$rows[] = array( $layer, LEXBUNKER_READ_TEXT, null, false );
		} elseif ( $same && $was ) {
			// The same file: the page is as OCR read it, as a person corrected it, or the stamp OCR could add nothing to, and stands without being read again.
			$rows[] = LEXBUNKER_READ_TEXT === $was['source'] ? array( $layer, LEXBUNKER_READ_TEXT, null, true ) : array( $was['body'], $was['source'], $was['original'], false );
		} else {
			$rows[] = lexbunker_scan_row( $path, $i + 1, $layer, $was, $until, $ocr );
		}
	}
	return $rows;
}

/**
 * What one scanned page is kept as, read now: see lexbunker_page_rows().
 *
 * @param string        $path  The PDF's path.
 * @param int           $page  The page's number, the first being 1.
 * @param string        $layer The words of the page's text layer: none, or the court's stamp and next to nothing else.
 * @param array|null    $was   What the page was kept as before, when OCR or a person gave it words.
 * @param float         $until The moment after which the page is not read, as microtime() counts; 0 for no such moment.
 * @param callable|null $ocr   What reads a scanned page; null when nothing here can.
 * @return array{0: string, 1: string, 2: string|null, 3: bool}
 */
function lexbunker_scan_row( string $path, int $page, string $layer, ?array $was, float $until, ?callable $ocr ): array {
	// Print under a stamp, however little of it: there is no picture for OCR to read.
	if ( '' !== $layer && false === lexbunker_page_has_picture( $path, $page ) ) {
		return array( $layer, LEXBUNKER_READ_TEXT, null, true );
	}
	$corrected = $was && LEXBUNKER_READ_EDITED === $was['source'];
	if ( ! $ocr || ( ! $corrected && $until && microtime( true ) >= $until ) ) {
		return array( $layer, LEXBUNKER_READ_NONE, null, false );
	}
	// What OCR read is kept as valid UTF-8, as a page given by the browser is (lexbunker_fill_page()).
	$words = mb_scrub( (string) $ocr( $path, $page ), 'UTF-8' );
	if ( '' === $layer ) {
		$row = array( $words, '' === $words ? LEXBUNKER_READ_NONE : LEXBUNKER_READ_OCR, null, false );
	} else {
		list( $body, $read ) = lexbunker_ocr_over( $layer, $words );
		$row                 = array( $body, $read ? LEXBUNKER_READ_OCR : LEXBUNKER_READ_TEXT, null, ! $read );
	}
	// A scan OCR reads as it did before is the page a person corrected, so the correction stands over the file read again.
	if ( $corrected && LEXBUNKER_READ_OCR === $row[1] && $was['original'] === $row[0] ) {
		return array( $was['body'], LEXBUNKER_READ_EDITED, $was['original'], false );
	}
	return $row;
}

/**
 * Makes the paper of a file from the file's name alone, before the file is
 * opened: titled by its name, with no pages yet and unread as a whole.
 *
 * @param string $path      The PDF's path.
 * @param int    $case_id   The case the paper is in.
 * @param string $defendant The defendant as the folder's names spell it (lexbunker_case_defendant()); '' when not known.
 * @return int The paper.
 */
function lexbunker_list_paper( string $path, int $case_id, string $defendant ): int {
	$paper_id = wp_insert_post(
		wp_slash(
			array(
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => lexbunker_file_title( $path, $defendant ),
				'meta_input'  => array(
					'_lexbunker_path'   => $path,
					'_lexbunker_pages'  => 0,
					// A file not opened yet is unread as a whole.
					'_lexbunker_unread' => 1,
				) + lexbunker_paper_marks( $path, '' ),
			)
		)
	);
	wp_set_object_terms( $paper_id, $case_id, LEXBUNKER_CASE );
	return $paper_id;
}

/**
 * Records that a file could not be opened: no reader got a page from it,
 * because it is not a PDF, was cut short on its way, or is damaged. The
 * paper is not marked as read. It keeps whatever it had: a file never read
 * stays listed by its name, and a paper read before keeps its pages, which
 * a failure that passes would otherwise have cost. The file is left out of
 * the reading until the folder is listed again or the file changes, so it
 * is tried once each time and never holds up the rest.
 *
 * @param string $path     The PDF's path.
 * @param int    $case_id  The case the paper is in.
 * @param int    $paper_id The paper the file already has; 0 for a file with none.
 * @param string $mark     The file's size and the moment it last changed (`size:mtime`), as they are now.
 * @return int The paper.
 */
function lexbunker_unopened_paper( string $path, int $case_id, int $paper_id, string $mark ): int {
	if ( ! $paper_id ) {
		$paper_id = lexbunker_list_paper( $path, $case_id, lexbunker_case_defendant( $case_id ) );
	}
	update_post_meta( $paper_id, '_lexbunker_failed', $mark );
	delete_post_meta( $paper_id, '_lexbunker_waiting' );
	return $paper_id;
}

/**
 * Keeps on a paper what its pages say it is: on a court reporter's
 * transcript its kind and the day of the hearing its cover gives
 * (lexbunker_transcript_hearing_of(): none for several transcripts bound as
 * one), or where its pages cannot say, the day its file's name gives, kept
 * with `_lexbunker_heard_by` set to `name` so that it is never shown as the
 * cover's (lexbunker_transcript_named_hearing()); and on any other paper
 * none of these. Asked when a paper is read, and again whenever
 * one of its scanned pages gets words (lexbunker_refresh_paper() in
 * includes/ocr.php), since a scan says nothing until it is read.
 *
 * @param int      $paper_id The paper.
 * @param string[] $pages    The words on each of its pages, first page first.
 * @param bool     $known    Whether its pages were already found to be a transcript's, as they read before they were laid out.
 */
function lexbunker_keep_transcript( int $paper_id, array $pages, bool $known = false ): void {
	$is    = $known || lexbunker_is_transcript( $pages );
	$cover = $is ? lexbunker_transcript_hearing_of( $pages ) : '';
	$named = $is && '' === $cover ? lexbunker_transcript_named_hearing( $pages, basename( (string) get_post_meta( $paper_id, '_lexbunker_path', true ) ) ) : '';
	$says  = array(
		'_lexbunker_kind'     => $is ? LEXBUNKER_KIND_TRANSCRIPT : '',
		'_lexbunker_hearing'  => '' !== $cover ? $cover : $named,
		'_lexbunker_heard_by' => '' !== $named ? 'name' : '',
	);
	foreach ( $says as $key => $value ) {
		if ( '' === $value ) {
			delete_post_meta( $paper_id, $key );
		} else {
			update_post_meta( $paper_id, $key, $value );
		}
	}
}

/**
 * What a paper's scanned pages were kept as, by page number: for one OCR
 * read or a person corrected, the words, who gave them (`ocr` or `edited`)
 * and, under a correction, what OCR had read; for a stamped page OCR could
 * add nothing to (`_lexbunker_settled`), that it is the court's own `text`.
 *
 * @param int $paper_id The paper.
 * @return array<int, array{body: string, source: string, original: string|null}>
 */
function lexbunker_given_pages( int $paper_id ): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; read once, just before the paper's pages are written again.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT page, source, body, original FROM %i WHERE paper_id = %d AND source IN ( %s, %s )', lexbunker_pages_table(), $paper_id, LEXBUNKER_READ_OCR, LEXBUNKER_READ_EDITED ), ARRAY_A );
	$had  = array();
	foreach ( lexbunker_settled_pages( $paper_id ) as $page ) {
		$had[ $page ] = array(
			'body'     => '',
			'source'   => LEXBUNKER_READ_TEXT,
			'original' => null,
		);
	}
	foreach ( $rows as $row ) {
		$had[ (int) $row['page'] ] = array(
			'body'     => (string) $row['body'],
			'source'   => (string) $row['source'],
			'original' => null === $row['original'] ? null : (string) $row['original'],
		);
	}
	return $had;
}

/**
 * The stamped pages of a paper OCR was shown and could add nothing to, by
 * number: each is kept as its text layer, and is not read again while the
 * file is the same.
 *
 * @param int $paper_id The paper.
 * @return list<int>
 */
function lexbunker_settled_pages( int $paper_id ): array {
	$pages = get_post_meta( $paper_id, '_lexbunker_settled', true );
	return is_array( $pages ) ? array_values( array_map( 'intval', $pages ) ) : array();
}

/**
 * Keeps which stamped pages of a paper OCR could add nothing to.
 *
 * @param int   $paper_id The paper.
 * @param int[] $pages    The pages' numbers, the first being 1, or with `$rows` their places in the file, the first being 0.
 * @param bool  $rows     Whether the pages are given by their places in the file, and are all there are; otherwise they are added to those kept.
 */
function lexbunker_keep_settled( int $paper_id, array $pages, bool $rows = false ): void {
	$pages = $rows ? array_map( static fn ( int $at ): int => $at + 1, $pages ) : array_merge( lexbunker_settled_pages( $paper_id ), $pages );
	$pages = array_values( array_unique( array_map( 'intval', $pages ) ) );
	sort( $pages );
	if ( $pages ) {
		update_post_meta( $paper_id, '_lexbunker_settled', $pages );
	} else {
		delete_post_meta( $paper_id, '_lexbunker_settled' );
	}
}

/**
 * What the court's system put on a paper, as the record keeps it: its
 * document number, from the name the court's system gave the download, or
 * else the stamp on its first page, or else a name that states the number
 * and nothing else ("Doc 34.pdf"), and the day it was filed, from the stamp
 * only. Read when the paper is imported, and again when OCR gives a scanned
 * first page its words. The stamp is what a reader found on the page, the
 * PDF's own text or OCR's reading: words a person typed there in a
 * correction (includes/words.php) neither number nor date the paper. Nor
 * does anything on a PDF that came attached to a mail message
 * (lexbunker_is_mail_file() in includes/mail.php): a copy someone sent is
 * not the court's, and numbered as one it would stand in the folder's place.
 *
 * @param string $path       The PDF's path.
 * @param string $first_page The words a reader found on its first page; '' when nothing has read it.
 * @return array{_lexbunker_number: int|string, _lexbunker_filed: string}
 */
function lexbunker_paper_marks( string $path, string $first_page ): array {
	if ( lexbunker_is_mail_file( $path ) ) {
		return array(
			'_lexbunker_number' => '',
			'_lexbunker_filed'  => '',
		);
	}
	$name  = lexbunker_read_name( basename( $path ) );
	$stamp = lexbunker_read_stamp( $first_page );
	return array(
		'_lexbunker_number' => $name['number'] ?? $stamp['number'] ?? lexbunker_named_number( basename( $path ) ) ?? '',
		'_lexbunker_filed'  => $stamp['filed'] ?? '',
	);
}

/**
 * Tells a case what the federal header on one of its papers says of it,
 * where the names of its files did not: that it is a federal case, and its
 * case number. A folder of papers saved as "Doc 34.pdf" is a federal case
 * all the same, and its papers are cited as that court's. What the case
 * already knows is left as it is. A New York stamp says nothing here: a
 * paper carries one into a federal case as an exhibit, and a case with no
 * court is cited as New York's already.
 *
 * @param int    $case_id    The case.
 * @param string $first_page The words on the first page of one of its papers.
 */
function lexbunker_case_from_stamp( int $case_id, string $first_page ): void {
	$court  = (string) get_term_meta( $case_id, 'court', true );
	$number = (string) get_term_meta( $case_id, 'number', true );
	// A New York case, and a federal one that knows its number, have nothing to learn from a header.
	if ( '' !== $court && ( 'pacer' !== $court || '' !== $number ) ) {
		return;
	}
	$stamp = lexbunker_read_stamp( $first_page );
	if ( 'pacer' !== ( $stamp['court'] ?? '' ) ) {
		return;
	}
	if ( '' === $court ) {
		update_term_meta( $case_id, 'court', 'pacer' );
	}
	// A header whose case number is garbled names the court and not the case: a later paper's names it.
	if ( '' === $number && isset( $stamp['case_number'] ) ) {
		update_term_meta( $case_id, 'number', $stamp['case_number'] );
	}
}
