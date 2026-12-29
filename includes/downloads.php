<?php
/**
 * A case made from part of a folder: the PDFs in it that carry one index number.
 *
 * Someone who downloads a case's papers from NYSCEF by hand keeps them with
 * everything else they download. Such a folder is not a case, and reading all
 * of it would put every unrelated PDF in it into the record, where an agent
 * could read it. So a case can be limited to an index number (the case's
 * `only`, includes/record.php): its files are the PDFs in the folder whose
 * NYSCEF names carry the number, and the court's Document List for it, which
 * is told by its first page, since the list's name need not carry the number.
 * The PDFs are read where they are, and never copied, moved or changed.
 *
 * What is looked at is bounded, so a Downloads folder is not walked from top
 * to bottom: the folder itself and the folders directly inside it, never
 * deeper (LEXBUNKER_ONLY_DEPTH), and no more than LEXBUNKER_ONLY_ENTRIES
 * files and folders in all. Only a file's name is looked at, but for the
 * Document List: when the folder is listed, the first page of at most
 * LEXBUNKER_LIST_LOOKS of its other PDFs, none larger than
 * LEXBUNKER_LIST_BYTES, is read to see whether it is the list. Reading the
 * folder opens none of them. What the person is told says all of this: the
 * question that asks which case (lexbunker_which_case()) and the line
 * after it.
 *
 * A folder that holds the papers of one case, or of one beside a handful of
 * other PDFs, is still one case of everything in it, as it always was; only a
 * folder that holds several cases, or one among many other PDFs, is asked
 * about (lexbunker_folder_asks()). The other PDFs are counted as far down as
 * the whole folder is read, which is every folder inside it
 * (lexbunker_folder_survey_whole()). A folder that already has a case limited
 * to an index number is asked about, and not offered as a case of everything
 * in it as well.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** How many folders down a case limited to an index number looks: the folder itself and the folders directly inside it, and no deeper. */
const LEXBUNKER_ONLY_DEPTH = 1;

/** The most files and folders looked at in all, in a folder that is asked about or read for a case limited to an index number. A walk that reaches it stops there, and says so. */
const LEXBUNKER_ONLY_ENTRIES = 10000;

/** How many PDFs with no NYSCEF name may lie beside the downloads of one case before the folder is asked about: the court's Document List and a few papers of a person's own, not a whole Downloads folder. */
const LEXBUNKER_OTHERS_MAX = 5;

/** The largest a PDF may be, in bytes (4 MiB), and still be opened to see whether it is the Document List: a list is the text of a few pages, and a larger file is a filing or a scan. */
const LEXBUNKER_LIST_BYTES = 4194304;

/** The most PDFs opened to find a case's Document List each time its folder is listed. */
const LEXBUNKER_LIST_LOOKS = 30;

/** An index number as a NYSCEF download's name carries it (LEXBUNKER_NYSCEF_NAME): a capital letter, perhaps, and six figures or more. */
const LEXBUNKER_INDEX_NUMBER = '/^[A-Z]?\d{6,}$/';

/**
 * An index number reduced to what tells it from another: its letters and
 * figures in capitals, so that "i2099000123" and "I2099-000123" are one.
 *
 * @param string $number The number as it is written.
 *
 * @return string
 */
function lexbunker_index_key( string $number ): string {
	return strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $number ) );
}

/**
 * The index number a case made of a folder is limited to, or that it is
 * limited to none, or the question that asks which.
 *
 * With a number it is that number, as the downloads' names write it. Told
 * the whole folder, or given a folder that is already a case of every PDF
 * in it, whether by this path or another way to it, there is no number:
 * such a folder is read again as it always was and never asked about. Any
 * other folder is looked at (lexbunker_folder_survey()), and asked about
 * only when it holds several cases or one among many other PDFs, counted as
 * deep as the whole folder would be read. A folder that already has a case
 * limited to a number is asked about whenever it holds one, since it cannot
 * be a case of every PDF as well, and the question does not offer that.
 *
 * @param string $folder The folder's full path.
 * @param string $number The index number chosen; '' when none was.
 * @param bool   $whole  Whether the whole folder was chosen as the case.
 * @return string|WP_Error The index number, '' for the whole folder, or the question (lexbunker_which_case()).
 */
function lexbunker_folder_scope( string $folder, string $number = '', bool $whole = false ) {
	$number = strtoupper( (string) preg_replace( '/\s+/', '', $number ) );
	if ( '' !== $number && $whole ) {
		return new WP_Error( 'lexbunker_scope_both', __( 'Say an index number or the whole folder, not both.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	if ( '' !== $number ) {
		return preg_match( LEXBUNKER_INDEX_NUMBER, $number )
			? $number
			: new WP_Error(
				'lexbunker_bad_number',
				sprintf(
					/* translators: %s: what was typed as an index number. */
					__( '“%s” is not an index number as NYSCEF writes it in the name of a download, such as I2099000123. Copy it from a file’s name.', 'lexbunker' ),
					$number
				),
				array( 'status' => 400 )
			);
	}
	if ( $whole || lexbunker_whole_case_on( $folder ) ) {
		return '';
	}
	// A folder that has a case limited to a number cannot also be a case of every PDF in it: the number is asked, and the whole folder is not offered.
	$kept   = lexbunker_limited_case_on( $folder );
	$survey = lexbunker_folder_survey( $folder );
	if ( ! $kept && 1 === count( $survey['numbers'] ) && ! lexbunker_folder_asks( $survey ) ) {
		// None chosen, every PDF under the folder is read as the case: the other PDFs are counted as deep as they go.
		$survey = lexbunker_folder_survey_whole( $folder, $survey );
	}
	return $survey['numbers'] && ( $kept || lexbunker_folder_asks( $survey ) ) ? lexbunker_which_case( $folder, $survey, ! $kept ) : '';
}

/**
 * Whether a case of every PDF under a folder is already on the site, kept
 * under this path or another way to the same folder.
 *
 * @param string $folder The folder's full path.
 *
 * @return bool
 */
function lexbunker_whole_case_on( string $folder ): bool {
	return lexbunker_case_kept_on( $folder, false );
}

/**
 * Whether a case limited to an index number is already on the site for a
 * folder, kept under this path or another way to the same folder.
 *
 * @param string $folder The folder's full path.
 *
 * @return bool
 */
function lexbunker_limited_case_on( string $folder ): bool {
	return lexbunker_case_kept_on( $folder, true );
}

/**
 * Whether a case of a kind keeps a folder: one limited to an index number, or
 * one of every PDF in it.
 *
 * @param string $folder  The folder's full path.
 * @param bool   $limited Whether to look for a case limited to an index number; false for a case of the whole folder.
 *
 * @return bool
 */
function lexbunker_case_kept_on( string $folder, bool $limited ): bool {
	foreach ( lexbunker_case_folders() as $case_id => $kept ) {
		$is_limited = '' !== (string) get_term_meta( $case_id, 'only', true );
		if ( $is_limited === $limited && lexbunker_same_folder( $kept, $folder ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The case a folder already has for a number, by the path it keeps.
 *
 * @param string $folder The folder's full path.
 * @param string $only   The index number; '' for the case of the whole folder.
 *
 * @return int The case's term id, or 0 when the folder has none.
 */
function lexbunker_case_at( string $folder, string $only ): int {
	$key = lexbunker_index_key( $only );
	foreach ( lexbunker_case_folders() as $case_id => $kept ) {
		if ( $kept === $folder && lexbunker_index_key( (string) get_term_meta( $case_id, 'only', true ) ) === $key ) {
			return $case_id;
		}
	}
	return 0;
}

/**
 * What a folder holds, told by the PDFs' names alone: each index number
 * with the caption its downloads carry and how many papers, and how many
 * PDFs have no NYSCEF name. Only what is within the bound is looked at
 * (LEXBUNKER_ONLY_DEPTH, LEXBUNKER_ONLY_ENTRIES), and no PDF is opened.
 *
 * Each number's caption is read from its own names: the part of a name that
 * the case's papers share tells where the defendant ends
 * (lexbunker_shared_defendant()), which differs from one case to the next.
 *
 * @param string $folder  The folder's full path.
 * @param int    $depth   How many folders down to look.
 * @param int    $entries The most files and folders to look at.
 * @return array{files: int, numbers: list<array{number: string, caption: string, papers: int}>, others: int, cut: bool}
 *         `files` is every PDF looked at, `numbers` the cases among them, the one with most papers first, `others` the PDFs that carry no NYSCEF name, and `cut` whether the bound stopped the walk before it had seen the whole folder.
 */
function lexbunker_folder_survey( string $folder, int $depth = LEXBUNKER_ONLY_DEPTH, int $entries = LEXBUNKER_ONLY_ENTRIES ): array {
	$walk   = lexbunker_walk_pdfs( $folder, $depth, $entries );
	$names  = array();
	$spelt  = array();
	$others = 0;
	foreach ( $walk['files'] as $path ) {
		$said = lexbunker_read_name( basename( $path ) );
		if ( ! $said || 'nyscef' !== $said['court'] ) {
			++$others;
			continue;
		}
		$key             = lexbunker_index_key( $said['case_number'] );
		$names[ $key ][] = basename( $path );
		$spelt[ $key ]   = $spelt[ $key ] ?? $said['case_number'];
	}
	$numbers = array();
	foreach ( $names as $key => $basenames ) {
		$numbers[] = array(
			'number'  => $spelt[ $key ],
			'caption' => lexbunker_read_name( $basenames[0], lexbunker_shared_defendant( $basenames ) )['caption'] ?? '',
			'papers'  => count( $basenames ),
		);
	}
	usort( $numbers, static fn ( array $a, array $b ): int => array( $b['papers'], $a['number'] ) <=> array( $a['papers'], $b['number'] ) );
	return array(
		'files'   => count( $walk['files'] ),
		'numbers' => $numbers,
		'others'  => $others,
		'cut'     => $walk['cut'],
	);
}

/**
 * The survey of a folder that holds one case within the bound, weighed by
 * every PDF that reading all of it would read. Reading the whole folder goes
 * into every folder inside it, however deep, so a folder whose top is tidy
 * can still hold hundreds of other PDFs. The case is as the bound found it,
 * with the papers choosing it would read; the other PDFs are all the rest,
 * at any depth, and the walk says whether it was cut short.
 *
 * @param string $folder  The folder's full path.
 * @param array  $survey  What lexbunker_folder_survey() found within the bound: one case.
 * @param int    $entries The most files and folders to look at.
 *
 * @return array The survey, with `files`, `others` and `cut` for the whole folder.
 */
function lexbunker_folder_survey_whole( string $folder, array $survey, int $entries = LEXBUNKER_ONLY_ENTRIES ): array {
	$deep = lexbunker_folder_survey( $folder, -1, $entries );
	$key  = lexbunker_index_key( $survey['numbers'][0]['number'] );
	$own  = 0;
	foreach ( $deep['numbers'] as $one ) {
		if ( lexbunker_index_key( $one['number'] ) === $key ) {
			$own = $one['papers'];
		}
	}
	return array(
		'files'   => $deep['files'],
		'numbers' => $survey['numbers'],
		'others'  => $deep['files'] - $own,
		'cut'     => $deep['cut'],
	);
}

/**
 * Whether a folder is too many things to be one case, so that a person must
 * say which: it holds the papers of more than one case, or of one among more
 * than LEXBUNKER_OTHERS_MAX other PDFs, or is more than the bound looks at
 * and holds a case's papers. A folder with no NYSCEF names is not asked
 * about: nothing in it says which case.
 *
 * @param array $survey What lexbunker_folder_survey() found.
 *
 * @return bool
 */
function lexbunker_folder_asks( array $survey ): bool {
	$cases = count( $survey['numbers'] );
	return $cases > 1 || ( 1 === $cases && ( $survey['others'] > LEXBUNKER_OTHERS_MAX || $survey['cut'] ) );
}

/**
 * The question a folder answers with when it must be said which case to
 * read. The answer's data gives what a screen needs to ask it: the cases,
 * each with its index number, caption and papers, and how many other PDFs
 * there are.
 *
 * @param string $folder The folder's full path.
 * @param array  $survey What lexbunker_folder_survey() found.
 * @param bool   $whole  Whether the whole folder is offered as a case too; not while a case limited to an index number keeps the folder.
 *
 * @return WP_Error
 */
function lexbunker_which_case( string $folder, array $survey, bool $whole = true ): WP_Error {
	$cases = array_map(
		static fn ( array $one ): string => sprintf(
			/* translators: 1: an index number; 2: a case's caption; 3: how many papers. */
			_n( '%1$s (%2$s, %3$d paper)', '%1$s (%2$s, %3$d papers)', $one['papers'], 'lexbunker' ),
			$one['number'],
			$one['caption'],
			$one['papers']
		),
		$survey['numbers']
	);
	$say   = count( $cases ) > 1
		? sprintf(
			/* translators: 1: how many cases; 2: the cases, each with its index number, caption and papers. */
			__( 'That folder holds the papers of %1$d cases: %2$s.', 'lexbunker' ),
			count( $cases ),
			implode( '; ', $cases )
		)
		: sprintf(
			/* translators: 1: the case, with its index number, caption and papers; 2: how many other PDFs. */
			_n( 'That folder holds the papers of one case, %1$s, beside %2$d other PDF.', 'That folder holds the papers of one case, %1$s, beside %2$d other PDFs.', $survey['others'], 'lexbunker' ),
			$cases[0],
			$survey['others']
		);
	if ( $survey['cut'] ) {
		$say .= ' ' . sprintf(
			/* translators: %s: how many files LexBunker looks at in a folder, at most. */
			__( 'It holds more files than the %s LexBunker looks at, so some of its PDFs may not be counted.', 'lexbunker' ),
			number_format_i18n( LEXBUNKER_ONLY_ENTRIES )
		);
	}
	$say .= ' ' . sprintf(
		/* translators: %s: how many files LexBunker looks at in a folder, at most. */
		__( 'Say which case to read. A case chosen by its index number is read from the PDFs that carry it in their names, with its Document List; every other PDF stays where it is and is passed over. LexBunker looks for it in the folder and the folders directly inside it, and at no more than %s files.', 'lexbunker' ),
		number_format_i18n( LEXBUNKER_ONLY_ENTRIES )
	);
	return new WP_Error(
		'lexbunker_which_case',
		$say,
		array(
			'status'  => 409,
			'folder'  => $folder,
			'cases'   => $survey['numbers'],
			'files'   => $survey['files'],
			'others'  => $survey['others'],
			'cut'     => $survey['cut'],
			'entries' => LEXBUNKER_ONLY_ENTRIES,
			'whole'   => $whole,
		)
	);
}

/**
 * The PDFs of a folder that belong to a case limited to an index number:
 * those whose NYSCEF names carry it, and the Document Lists for it.
 *
 * A list's name need not carry the number, so a PDF whose name says nothing
 * of any court is opened to see: its first page must be NYSCEF's Document
 * List, whose "Index #" is this number. That is done only when asked to
 * `$look`, which is when the folder is listed, never while it is read, and
 * only for a PDF no larger than LEXBUNKER_LIST_BYTES, at most
 * LEXBUNKER_LIST_LOOKS of them, those whose names suggest a list or carry
 * the number first and then the newest. A list found is remembered
 * (`$lists`) and kept while its file is as it was, as the folder is read
 * as well as when it is listed: a file that has changed is the case's again
 * only when the folder is next listed and its first page says so. A PDF
 * whose name is a court's for another case is never a list for this one.
 *
 * @param string               $folder  The folder's full path.
 * @param string               $only    The index number.
 * @param array<string,string> $lists   The lists found before, by path, each with its file's size and moment (`size:mtime`).
 * @param bool                 $look    Whether to open PDFs to find lists not found yet, and those whose files have changed.
 * @param int                  $depth   How many folders down to look.
 * @param int                  $entries The most files and folders to look at.
 * @return array{files: list<string>, lists: array<string,string>, passed: int, cut: bool, seen: list<string>}
 *         `files` are the case's PDFs, `lists` the Document Lists among them as they are now, `passed` how many PDFs the walk saw that are not the case's, `seen` every PDF it saw, and `cut` whether the bound stopped the walk before it had seen the whole folder.
 */
function lexbunker_only_files( string $folder, string $only, array $lists = array(), bool $look = false, int $depth = LEXBUNKER_ONLY_DEPTH, int $entries = LEXBUNKER_ONLY_ENTRIES ): array {
	$walk  = lexbunker_walk_pdfs( $folder, $depth, $entries );
	$key   = lexbunker_index_key( $only );
	$named = array();
	$kept  = array();
	$ask   = array();
	foreach ( $walk['files'] as $path ) {
		$said = lexbunker_read_name( basename( $path ) );
		if ( $said ) {
			if ( 'nyscef' === $said['court'] && lexbunker_index_key( $said['case_number'] ) === $key ) {
				$named[] = $path;
			}
		} elseif ( isset( $lists[ $path ] ) && lexbunker_file_mark( $path ) === $lists[ $path ] ) {
			// A list found before stays while its file is as it was. What a file now holds is not taken on trust: it waits to be opened when the folder is listed.
			$kept[ $path ] = $lists[ $path ];
		} elseif ( $look ) {
			$ask[] = $path;
		}
	}
	if ( $look ) {
		foreach ( lexbunker_list_candidates( $ask, $key ) as $path ) {
			if ( lexbunker_is_list_for( $path, $key ) ) {
				$kept[ $path ] = lexbunker_file_mark( $path );
			}
		}
	}
	$files = array_merge( $named, array_keys( $kept ) );
	natcasesort( $files );
	return array(
		'files'  => array_values( $files ),
		'lists'  => $kept,
		'passed' => count( $walk['files'] ) - count( $files ),
		'cut'    => $walk['cut'],
		'seen'   => $walk['files'],
	);
}

/**
 * The PDFs to open to find a Document List, in the order to open them: only
 * those no larger than LEXBUNKER_LIST_BYTES, those whose names suggest a list
 * or carry the number first, then the newest, and no more than
 * LEXBUNKER_LIST_LOOKS.
 *
 * @param string[] $paths The PDFs whose names say nothing of any court.
 * @param string   $key   The index number's key (lexbunker_index_key()).
 * @return list<string>
 */
function lexbunker_list_candidates( array $paths, string $key ): array {
	$small = array();
	foreach ( $paths as $path ) {
		$size = filesize( $path );
		if ( false !== $size && $size <= LEXBUNKER_LIST_BYTES ) {
			$name   = basename( $path );
			$hinted = str_contains( lexbunker_index_key( $name ), $key ) || preg_match( '/list|nyscef/i', $name );
			// Ranked by whether the name suggests it (0 does), then by how recently the file changed.
			$small[ $path ] = array( $hinted ? 0 : 1, 0 - (int) filemtime( $path ) );
		}
	}
	uasort( $small, static fn ( array $a, array $b ): int => $a <=> $b );
	return array_slice( array_keys( $small ), 0, LEXBUNKER_LIST_LOOKS );
}

/**
 * Whether a PDF is NYSCEF's Document List for an index number, by its first
 * page: the list's heading (lexbunker_is_nyscef_list(), which knows it in
 * the shapes a first page is read in), and the index number in it
 * (lexbunker_list_index_keys()) being this one.
 *
 * @param string $path The PDF's path.
 * @param string $key  The index number's key (lexbunker_index_key()).
 *
 * @return bool
 */
function lexbunker_is_list_for( string $path, string $key ): bool {
	// A copy that came with a message is not the court's list (lexbunker_is_mail_file() in includes/mail.php).
	if ( lexbunker_is_mail_file( $path ) ) {
		return false;
	}
	$first = lexbunker_pdf_first_page( $path );
	return '' !== $first && lexbunker_is_nyscef_list( $first ) && in_array( $key, lexbunker_list_index_keys( $first ), true );
}

/**
 * The keys an index number is known by that a Document List's heading gives
 * (lexbunker_nyscef_list_index()): the number as printed, and without what
 * follows a slash, such as a year, since a download's name does not always
 * carry it. None when the first page gives no number.
 *
 * @param string $first The words on the list's first page.
 *
 * @return string[]
 */
function lexbunker_list_index_keys( string $first ): array {
	$printed = lexbunker_nyscef_list_index( $first );
	$keys    = array( lexbunker_index_key( $printed ), lexbunker_index_key( (string) strtok( $printed, '/' ) ) );
	return array_values( array_unique( array_filter( $keys, 'strlen' ) ) );
}

/**
 * A file's size and the moment it last changed, as the record marks a file.
 *
 * @param string $path The file's path.
 *
 * @return string `size:mtime`.
 */
function lexbunker_file_mark( string $path ): string {
	return filesize( $path ) . ':' . filemtime( $path );
}

/**
 * The PDFs a case is made of, as its folder holds them now: every PDF under
 * the folder for a case of the whole folder, and for a case limited to an
 * index number those of lexbunker_only_files(), which opens none to find
 * a list. A folder that is not there gives none.
 *
 * @param int $case_id The case.
 * @return array{files: list<string>, lists: array<string,string>, passed: int, cut: bool, seen: list<string>}
 */
function lexbunker_case_files( int $case_id ): array {
	$folder = (string) get_term_meta( $case_id, 'folder', true );
	$only   = (string) get_term_meta( $case_id, 'only', true );
	if ( '' === $folder || ! is_dir( $folder ) ) {
		return array(
			'files'  => array(),
			'lists'  => array(),
			'passed' => 0,
			'cut'    => false,
			'seen'   => array(),
		);
	}
	if ( '' === $only ) {
		return array(
			'files'  => lexbunker_folder_pdfs( $folder ),
			'lists'  => array(),
			'passed' => 0,
			'cut'    => false,
			'seen'   => array(),
		);
	}
	return lexbunker_only_files( $folder, $only, lexbunker_case_lists( $case_id ) );
}

/**
 * The Document Lists a case limited to an index number has found, by path,
 * each with its file's size and moment.
 *
 * @param int $case_id The case; 0 for none.
 * @return array<string,string>
 */
function lexbunker_case_lists( int $case_id ): array {
	$kept = $case_id ? get_term_meta( $case_id, 'lists', true ) : array();
	return is_array( $kept ) ? array_filter( $kept, static fn ( $mark, $path ): bool => is_string( $path ) && is_string( $mark ), ARRAY_FILTER_USE_BOTH ) : array();
}

/**
 * Keeps on a case limited to an index number what its files were found to
 * be: the lists among them, and how many PDFs were passed over.
 *
 * @param int   $case_id The case.
 * @param array $found   What lexbunker_only_files() or lexbunker_case_files() gave.
 */
function lexbunker_keep_scope( int $case_id, array $found ): void {
	if ( (int) get_term_meta( $case_id, 'passed', true ) !== $found['passed'] || ! metadata_exists( 'term', $case_id, 'passed' ) ) {
		update_term_meta( $case_id, 'passed', $found['passed'] );
	}
	if ( lexbunker_case_lists( $case_id ) !== $found['lists'] ) {
		update_term_meta( $case_id, 'lists', $found['lists'] );
	}
}

/**
 * The error for a folder that gives up no PDF for a case: for a case of the
 * whole folder that it holds none, and for one limited to an index number
 * that it holds no download carrying the number.
 *
 * @param string $only The index number the case is limited to; '' for a case of the whole folder.
 *
 * @return WP_Error
 */
function lexbunker_no_papers( string $only ): WP_Error {
	if ( '' === $only ) {
		return new WP_Error( 'lexbunker_no_papers', __( 'That folder holds no PDFs. Choose the folder your case’s PDFs are in.', 'lexbunker' ) );
	}
	return new WP_Error(
		'lexbunker_no_papers',
		sprintf(
			/* translators: %s: an index number. */
			__( 'That folder holds no NYSCEF downloads for index number %s, in the folder itself or the folders directly inside it. Download the case’s papers from NYSCEF into the folder, then read it again.', 'lexbunker' ),
			$only
		)
	);
}
