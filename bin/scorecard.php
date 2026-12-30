<?php
/**
 * The scorecard's checks that run inside WordPress: `wp eval-file` this from
 * bin/scorecard.mjs, which mounts the made-up cases at /cases and collects
 * the answers from /scorecard/wordpress.json.
 *
 * A check returns true, or a sentence saying what it found instead. The
 * sentence is what the next round of work reads, so it names the gap.
 */

/**
 * Papers in the made-up large case, and the most queries listing it,
 * searching it and listing its orders may make. The host is a slow one on a busy machine, so the
 * measure is the queries, which a per-paper query would multiply by the
 * papers; the time is only a ceiling against something pathological.
 */
const SCORECARD_LARGE_PAPERS   = 5000;
const SCORECARD_LIST_QUERIES   = 12;
const SCORECARD_SEARCH_QUERIES = 16;
const SCORECARD_ORDERS_QUERIES = 16;
const SCORECARD_CEILING_MS     = 20000;
/** Rows written by one statement when the large case is made. */
const SCORECARD_SEED_ROWS = 500;
/**
 * Pages in the made-up long scan (bin/scorecard.mjs writes it), the
 * milliseconds the stand-in for OCR takes over each, and the seconds a
 * request is given to read them in: enough for the first few pages and not
 * for half of them.
 */
const SCORECARD_SCAN_PAGES = 12;
const SCORECARD_OCR_MS     = 100;
const SCORECARD_OCR_BOX    = 0.45;
/** The tools, by ability name, sorted: every one only reads. */
const SCORECARD_TOOLS = array(
	'lexbunker/case-status',
	'lexbunker/cite',
	'lexbunker/document',
	'lexbunker/email-coverage',
	'lexbunker/email-thread',
	'lexbunker/emails',
	'lexbunker/orders',
	'lexbunker/search',
	'lexbunker/timeline',
	'lexbunker/trial',
);

$checks = array();
$check  = static function ( string $id, string $group, string $name, callable $test ) use ( &$checks ): void {
	try {
		$found = $test();
	} catch ( Throwable $e ) {
		$found = $e->getMessage();
	}
	$checks[] = array(
		'id'     => $id,
		'group'  => $group,
		'name'   => $name,
		'status' => true === $found ? 'pass' : 'fail',
		'detail' => true === $found ? '' : (string) $found,
	);
	// Written after every check, so a check that hangs leaves the ones before it on the card.
	file_put_contents( '/scorecard/wordpress.json', wp_json_encode( $checks ) ); // phpcs:ignore
};
$run    = static function ( string $tool, array $input ) {
	$ability = wp_get_ability( $tool );
	if ( ! $ability ) {
		throw new RuntimeException( "{$tool} is not registered." );
	}
	$answer = $ability->execute( $input );
	if ( is_wp_error( $answer ) ) {
		throw new RuntimeException( $answer->get_error_message() );
	}
	return $answer;
};
wp_set_current_user( 1 );

/* ---- Install ---- */

$check(
	'install',
	'Install',
	'Activates on a stock WordPress and makes its table',
	static function () {
		global $wpdb;
		if ( ! is_plugin_active( 'lexbunker/lexbunker.php' ) ) {
			return 'The plugin is not active.';
		}
		$table = lexbunker_pages_table();
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? true : 'The pages table was not made.'; // phpcs:ignore
	}
);

$check(
	'readme',
	'Install',
	'Has the readme.txt WordPress.org reads',
	static function () {
		$readme = dirname( __DIR__ ) . '/readme.txt';
		if ( ! is_readable( $readme ) ) {
			return 'There is no readme.txt.';
		}
		$text = (string) file_get_contents( $readme ); // phpcs:ignore
		foreach ( array( 'Stable tag:', 'Tested up to:', 'License:', '== Description ==', '== Installation ==' ) as $part ) {
			if ( false === strpos( $text, $part ) ) {
				return "readme.txt has no \"{$part}\".";
			}
		}
		return true;
	}
);

$check(
	'version-commit',
	'Install',
	'Names the commit a git checkout is at, from a plain .git, a worktree, packed refs or a detached HEAD, and nothing for a release or a .git it cannot read',
	static function () {
		$base = get_temp_dir() . 'lexbunker-git-' . wp_generate_password( 8, false );
		$one  = str_repeat( 'a1', 20 );
		$two  = str_repeat( 'b2', 20 );
		$put  = static function ( string $path, string $text ): void {
			wp_mkdir_p( dirname( $path ) );
			file_put_contents( $path, $text ); // phpcs:ignore
		};
		// Each plugin folder, the files under it, and the commit it should be named by.
		$cases = array(
			'a plain .git with the branch in a file of its own' => array(
				array(
					'.git/HEAD'            => "ref: refs/heads/main\n",
					'.git/refs/heads/main' => "$one\n",
				),
				substr( $one, 0, 7 ),
			),
			'a branch only in packed-refs'                      => array(
				array(
					'.git/HEAD'        => "ref: refs/heads/main\n",
					'.git/packed-refs' => "# pack-refs with: peeled fully-peeled sorted\n$two refs/heads/other\n$one refs/heads/main\n^$two\n",
				),
				substr( $one, 0, 7 ),
			),
			'a detached HEAD'                                   => array( array( '.git/HEAD' => "$two\n" ), substr( $two, 0, 7 ) ),
			'a worktree, its branch in the main checkout'       => array(
				array(
					'.git'                                => "gitdir: ../main/.git/worktrees/w\n",
					'../main/.git/worktrees/w/HEAD'       => "ref: refs/heads/feat\n",
					'../main/.git/worktrees/w/commondir'  => "../..\n",
					'../main/.git/refs/heads/feat'        => "$two\n",
					'../main/.git/packed-refs'            => "$one refs/heads/feat\n",
				),
				substr( $two, 0, 7 ),
			),
			'no .git, as in a release'                          => array( array( 'lexbunker.php' => '' ), '' ),
			'a HEAD that is neither a commit nor a ref'         => array( array( '.git/HEAD' => "nonsense\n" ), '' ),
			'a branch that is nowhere'                          => array( array( '.git/HEAD' => "ref: refs/heads/gone\n" ), '' ),
			'a branch that holds no commit'                     => array(
				array(
					'.git/HEAD'            => "ref: refs/heads/main\n",
					'.git/refs/heads/main' => "not a commit\n",
				),
				'',
			),
			'a ref that climbs out of .git'                     => array(
				array(
					'.git/HEAD' => "ref: refs/../../outside\n",
					'outside'   => "$one\n",
				),
				'',
			),
			'a .git file that names no folder'                  => array( array( '.git' => "garbage\n" ), '' ),
			'a .git file naming a folder that is not there'     => array( array( '.git' => "gitdir: /nowhere/at/all\n" ), '' ),
		);
		$wrong = array();
		foreach ( array_values( $cases ) as $at => list( $files, $want ) ) {
			$root = "$base/$at/plugin";
			wp_mkdir_p( $root );
			foreach ( $files as $path => $text ) {
				// wp_mkdir_p() refuses a path with "..", so a file beside the plugin's folder is named without it.
				$put( str_replace( '/plugin/../', '/', "$root/$path" ), $text );
			}
			$got = lexbunker_commit( $root );
			if ( $got !== $want ) {
				$wrong[] = array_keys( $cases )[ $at ] . " gave \"$got\", not \"$want\"";
			}
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		( new WP_Filesystem_Direct( null ) )->rmdir( $base, true );
		if ( ! preg_match( '/^LexBunker ' . preg_quote( LEXBUNKER_VERSION, '/' ) . '(?: \([0-9a-f]{7}\))?$/', lexbunker_version_line() ) ) {
			$wrong[] = 'the line on screen is "' . lexbunker_version_line() . '"';
		}
		return $wrong ? implode( '; ', $wrong ) . '.' : true;
	}
);

/* ---- Reading a New York case ---- */

// What case-status answers with no case named, asked while the site holds no case and again while it holds one; the check is among the tools'.
$status_none = lexbunker_tool_case_status( array() );
$nyscef      = lexbunker_import_folder( '/cases/nyscef' );
$status_one  = lexbunker_tool_case_status( array() );
$ny          = is_wp_error( $nyscef ) ? array() : lexbunker_papers( $nyscef['case'] );
$ny_no       = array_values( array_filter( $ny, static fn ( $p ) => null !== $p['number'] ) );

$check(
	'nyscef-import',
	'Reading a case',
	'NYSCEF folder: every paper listed with its number, title and filed date',
	static function () use ( $nyscef, $ny, $ny_no ) {
		if ( is_wp_error( $nyscef ) ) {
			return $nyscef->get_error_message();
		}
		if ( array_column( $ny_no, 'number' ) !== range( 1, 9 ) ) {
			return 'Expected papers 1 to 9, found ' . implode( ', ', array_column( $ny_no, 'number' ) ) . '.';
		}
		$undated = array_filter( $ny_no, static fn ( $p ) => '' === $p['filed'] );
		if ( $undated ) {
			return 'No filed date on paper ' . implode( ', ', array_column( $undated, 'number' ) ) . '.';
		}
		if ( 'DECISION + ORDER ON MOTION' !== $ny_no[4]['title'] ) {
			return "Paper 5 is titled \"{$ny_no[4]['title']}\".";
		}
		return 11 === count( $ny ) ? true : 'Expected 11 files in the folder, listed ' . count( $ny ) . '.';
	}
);

$check(
	'reimport',
	'Reading a case',
	'Reading the folder again adds nothing twice',
	static function () {
		$again = lexbunker_import_folder( '/cases/nyscef' );
		if ( is_wp_error( $again ) ) {
			return $again->get_error_message();
		}
		return 0 === $again['added'] && 0 === $again['changed'] ? true : "A second read added {$again['added']} and changed {$again['changed']}.";
	}
);

$check(
	'nyscef-list',
	'Reading a case',
	'NYSCEF Document List read: each paper knows its motion and who filed it',
	static function () use ( $ny_no ) {
		$paper = $ny_no[1] ?? null;
		if ( ! $paper ) {
			return 'Paper 2 was not imported.';
		}
		if ( '' === (string) get_post_meta( $paper['id'], '_lexbunker_motion', true ) ) {
			return 'Paper 2 (a notice of motion) does not know it is Motion #1. The Document List is listed as a file but not read.';
		}
		$said = array( $paper['motion'], $paper['filer'], $ny_no[0]['motion'], $ny_no[8]['filer'] );
		return array( 1, 'Roe, J.', null, 'Court User' ) === $said ? true : 'Paper 2 should be Motion #1 by Roe, J., paper 1 under no motion and paper 9 by Court User; got ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'nyscef-list-later',
	'Reading a case',
	'A Document List that arrives later fills in the papers already read',
	static function () use ( $ny_no ) {
		$list = get_posts(
			array(
				'post_type' => LEXBUNKER_PAPER,
				'fields'    => 'ids',
				'meta_key'  => '_lexbunker_list', // phpcs:ignore
			)
		);
		if ( 1 !== count( $list ) ) {
			return 'Expected one file kept as the court\'s list, found ' . count( $list ) . '.';
		}
		// The folder as it was when the list in it was an older download: that list not kept, the papers knowing nothing from it.
		update_post_meta( $list[0], '_lexbunker_mark', 'older' );
		update_post_meta( $list[0], '_lexbunker_hash', 'older' );
		delete_post_meta( $list[0], '_lexbunker_list' );
		foreach ( $ny_no as $paper ) {
			delete_post_meta( $paper['id'], '_lexbunker_motion' );
			delete_post_meta( $paper['id'], '_lexbunker_received' );
		}
		$again = lexbunker_import_folder( '/cases/nyscef' );
		if ( is_wp_error( $again ) ) {
			return $again->get_error_message();
		}
		$two  = lexbunker_paper_row( $ny_no[1]['id'] );
		$nine = lexbunker_paper_row( $ny_no[8]['id'] );
		if ( 0 !== $again['added'] || 1 !== $again['changed'] ) {
			return "Reading the list alone added {$again['added']} and changed {$again['changed']}.";
		}
		return 1 === $two['motion'] && '2024-07-01' === $nine['filed'] ? true : 'After the list was read, paper 2 has motion ' . wp_json_encode( $two['motion'] ) . " and paper 9 is filed \"{$nine['filed']}\".";
	}
);

/* ---- Reading a federal case ---- */

$pacer = lexbunker_import_folder( '/cases/pacer' );
$fed   = is_wp_error( $pacer ) ? array() : array_values( array_filter( lexbunker_papers( $pacer['case'] ), static fn ( $p ) => null !== $p['number'] ) );

$check(
	'pacer-import',
	'Reading a case',
	'PACER folder: every paper listed with its ECF number and filed date',
	static function () use ( $pacer, $fed ) {
		if ( is_wp_error( $pacer ) ) {
			return $pacer->get_error_message();
		}
		if ( array_column( $fed, 'number' ) !== array( 1, 5, 6, 7, 10, 14, 15 ) ) {
			return 'Expected ECF 1, 5, 6, 7, 10, 14, 15; found ' . implode( ', ', array_column( $fed, 'number' ) ) . '.';
		}
		$undated = array_filter( $fed, static fn ( $p ) => '' === $p['filed'] );
		return $undated ? 'No filed date on ECF ' . implode( ', ', array_column( $undated, 'number' ) ) . '.' : true;
	}
);

$check(
	'pacer-docket',
	'Reading a case',
	'PACER docket sheet read: each paper has the title the docket gives it',
	static function () use ( $fed ) {
		$untitled = array_filter( $fed, static fn ( $p ) => preg_match( '/^ECF \d+$/', $p['title'] ) );
		return $untitled ? count( $untitled ) . ' of ' . count( $fed ) . ' federal papers are titled only "ECF n". The Docket Report is listed as a file but not read.' : true;
	}
);

/* ---- Reading a federal case a person saved a paper at a time ---- */

/** The header a bankruptcy court prints on a page of the made-up saved case: two lines, with commas between its parts. */
const SCORECARD_SAVED_HEADER = "Case 3-31-40125-abc, Doc 34, Filed 03/24/31, Entered 03/24/31 12:00:00,\nDescription: Main Document , Page 1 of 2";

$check(
	'stamp-federal',
	'Reading a case',
	'A federal header is read in each shape a court prints it: on one line, or on two with commas between its parts, at the head of the page or with the page\'s own words before it and between its lines; a mention of a filing is not one',
	static function () {
		$whole = array(
			'court'       => 'pacer',
			'number'      => 34,
			'filed'       => '2031-03-24',
			'case_number' => '3-31-40125-abc',
		);
		$foot  = "Official Form 101\nCase number (if known)\n\nCase 3-31-40125-abc, Doc 34, Filed 03/24/31, Entered 03/24/31 12:00:00,\nOfficial Form 101 Voluntary Petition\nDescription: Main Document , Page 1 of 2\n\npage 1";
		$reads = array(
			'A district court\'s one line'                         => array(
				'Case 1:31-cv-01234 Document 5 Filed 03/10/31 Page 1 of 3',
				array(
					'court'       => 'pacer',
					'number'      => 5,
					'filed'       => '2031-03-10',
					'case_number' => '1:31-cv-01234',
				),
			),
			'A bankruptcy court\'s two lines'                      => array( SCORECARD_SAVED_HEADER . "\nNOTICE OF HEARING", $whole ),
			'The two lines at the foot, a line of the page between' => array( $foot, $whole ),
			// Some filings' fonts garble the case number in the text layer: the header is still the header, and states no case.
			'A header whose case number is garbled'                => array( str_replace( '3-31-40125-abc', "\u{FFFD}\u{FFFD}\u{FFFD}", SCORECARD_SAVED_HEADER ), array_diff_key( $whole, array( 'case_number' => '' ) ) ),
			'A header garbled from its first word'                 => array( str_replace( 'Case 3-31-40125-abc', "\u{FFFD}\u{FFFD} 3 31", SCORECARD_SAVED_HEADER ), array_diff_key( $whole, array( 'case_number' => '' ) ) ),
			// Not handled: a sentence that names a filing, and the header a court of appeals prints.
			'A mention of a filing'                                => array( 'The trustee relies on Doc 34, filed 03/24/31, in Case 3-31-40125-abc.', array() ),
			'An appellate header'                                  => array( 'Case: 31-1234 Document: 00100000001 Page: 1 Date Filed: 03/24/2031', array() ),
		);
		foreach ( $reads as $what => list( $text, $expect ) ) {
			$read = lexbunker_read_stamp( $text );
			if ( $expect !== $read ) {
				return "{$what} read as " . wp_json_encode( $read ) . '.';
			}
		}
		// A passage is quoted without the header, whichever way its lines fall.
		$plain = lexbunker_without_stamps( SCORECARD_SAVED_HEADER . "\nNOTICE OF HEARING" );
		$apart = lexbunker_without_stamps( $foot );
		if ( 'NOTICE OF HEARING' !== $plain || preg_match( '/Doc 34|Entered|Description|Page 1 of/', $apart ) || ! str_contains( $apart, 'Case number (if known)' ) || ! str_contains( $apart, 'Official Form 101 Voluntary Petition' ) ) {
			return 'Without its header the page reads ' . wp_json_encode( $plain ) . ', and with a line between the header\'s two, ' . wp_json_encode( $apart ) . '.';
		}
		return true;
	}
);

$check(
	'name-doc',
	'Reading a case',
	'A file saved as "Doc 34.pdf" states its number, after the court\'s own name for a download and the header on the page; a name that says more than the number, or runs it into the word, or is longer than a docket\'s, states none',
	static function () {
		$names = array(
			'Doc 34.pdf'        => 34,
			'doc_34.PDF'        => 34,
			'Doc. 7.pdf'        => 7,
			'Doc 12345.pdf'     => 12345,
			// Not handled: a name with more in it than the number, a number alone, and the docket sheet.
			'Doc 34 order.pdf'  => null,
			'Doc 34 (1).pdf'    => null,
			'34.pdf'            => null,
			'Docket Report.pdf' => null,
			// Nor a name a program gives by itself, or a number no docket holds: a scanner's count run into the word, a date, an attachment numbered in the thousands, and the word spelled out.
			'DOC001.pdf'        => null,
			'Doc34.pdf'         => null,
			'Doc 20310310.pdf'  => null,
			'Doc 5-1234.pdf'    => null,
			'Document 1.pdf'    => null,
		);
		foreach ( $names as $name => $expect ) {
			if ( lexbunker_named_number( $name ) !== $expect ) {
				return "\"{$name}\" states " . wp_json_encode( lexbunker_named_number( $name ) ) . '.';
			}
		}
		$marks = array(
			'the court\'s own name over the header' => array( '/cases/3-24-40125 ECF 5.pdf', SCORECARD_SAVED_HEADER, 5, '2031-03-24' ),
			'the header over a name with a number'  => array( '/cases/Doc 9.pdf', SCORECARD_SAVED_HEADER, 34, '2031-03-24' ),
			'the name where the page has no header' => array( '/cases/Doc 9.pdf', 'CHAPTER 13 PLAN', 9, '' ),
			'nothing where neither says'            => array( '/cases/Hearing notes.pdf', 'Notes for the hearing.', '', '' ),
		);
		foreach ( $marks as $what => list( $path, $page, $number, $filed ) ) {
			$read = lexbunker_paper_marks( $path, $page );
			if ( array( $number, $filed ) !== array( $read['_lexbunker_number'], $read['_lexbunker_filed'] ) ) {
				return "Expected {$what}; read " . wp_json_encode( $read ) . '.';
			}
		}
		return true;
	}
);

$check(
	'case-from-stamp',
	'Reading a case',
	'A case whose files\' names say nothing learns its court from a federal header on one of its papers and its number from one that states it, and what a case already knows is left as it is',
	static function () {
		$term = wp_insert_term( 'Told by a header', LEXBUNKER_CASE );
		if ( is_wp_error( $term ) ) {
			return $term->get_error_message();
		}
		$case  = (int) $term['term_id'];
		$knows = static fn (): array => array( (string) get_term_meta( $case, 'court', true ), (string) get_term_meta( $case, 'number', true ) );
		try {
			// A New York stamp tells a case nothing: a paper carries one into a federal case as an exhibit.
			lexbunker_case_from_stamp( $case, "NYSCEF DOC. NO. 5\nRECEIVED NYSCEF: 05/20/2031" );
			if ( array( '', '' ) !== $knows() ) {
				return 'A New York stamp told the case ' . wp_json_encode( $knows() ) . '.';
			}
			// A header whose case number is garbled says the court and not the case; the next paper's says the case.
			lexbunker_case_from_stamp( $case, str_replace( '3-31-40125-abc', "\u{FFFD}\u{FFFD}\u{FFFD}", SCORECARD_SAVED_HEADER ) );
			if ( array( 'pacer', '' ) !== $knows() ) {
				return 'A federal header with no case number to read told the case ' . wp_json_encode( $knows() ) . '.';
			}
			lexbunker_case_from_stamp( $case, SCORECARD_SAVED_HEADER );
			lexbunker_case_from_stamp( $case, str_replace( '3-31-40125-abc', '3-24-40125', SCORECARD_SAVED_HEADER ) );
			if ( array( 'pacer', '3-31-40125-abc' ) !== $knows() ) {
				return 'A federal header, then one of another case, told the case ' . wp_json_encode( $knows() ) . '.';
			}
			// A case that knows its court keeps it, and its number, whatever a paper in its folder carries.
			update_term_meta( $case, 'court', 'nyscef' );
			update_term_meta( $case, 'number', 'I2099000123' );
			lexbunker_case_from_stamp( $case, SCORECARD_SAVED_HEADER );
			return array( 'nyscef', 'I2099000123' ) === $knows() ? true : 'A New York case with a federal paper in its folder became ' . wp_json_encode( $knows() ) . '.';
		} finally {
			wp_delete_term( $case, LEXBUNKER_CASE );
		}
	}
);

$check(
	'import-saved',
	'Reading a case',
	'A federal folder saved as "Doc 34.pdf": each paper takes its number and filed date from the header on its first page, or else its number from its name, an attachment under its entry, and the case its court and number from the header',
	static function () use ( $run ) {
		$listed = lexbunker_list_folder( '/cases/saved' );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		try {
			// Before a file is opened: what the names alone say, and the files whose names state no number first in line, where the court's list would be.
			$named = array_column( lexbunker_papers( $case ), 'number', 'file' );
			$first = array_map( 'basename', array_column( lexbunker_files_to_read( $case, lexbunker_folder_pdfs( '/cases/saved' ) ), 'path' ) );
			if ( array(
				'Doc 1.pdf'         => 1,
				'Doc 5.pdf'         => 5,
				'Doc 5-1.pdf'       => '5-1',
				'Doc 8-1.pdf'       => '8-1',
				'Doc 9.pdf'         => 9,
				'Doc 12.pdf'        => 12,
				'Doc 12-2.pdf'      => '12-2',
				'Doc 12-10.pdf'     => '12-10',
				'Doc 34.pdf'        => 34,
				'Hearing notes.pdf' => null,
				'Order on fees.pdf' => null,
				'Schedules.pdf'     => null,
			) !== $named || array( 'Hearing notes.pdf', 'Order on fees.pdf', 'Schedules.pdf' ) !== array_slice( $first, 0, 3 ) ) {
				return 'Listed from its names the folder is ' . wp_json_encode( $named ) . ', to be read in the order ' . wp_json_encode( $first ) . '.';
			}
			$read = lexbunker_read_folder( $case );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			$papers = lexbunker_papers( $case );
			$said   = array_map( static fn ( array $paper ): array => array( $paper['number'], $paper['filed'], $paper['cite'], $paper['file'], $paper['pages'] ), $papers );
			$expect = array(
				array( 1, '2031-03-03', 'ECF No. 1', 'Doc 1.pdf', 2 ),
				// An attachment saved under a name of the person's own: numbered by the header alone, after the entry it is attached to.
				array( '1-1', '2031-03-03', 'ECF No. 1-1', 'Schedules.pdf', 1 ),
				array( 5, '2031-03-04', 'ECF No. 5', 'Doc 5.pdf', 1 ),
				array( '5-1', '2031-03-04', 'ECF No. 5-1', 'Doc 5-1.pdf', 1 ),
				// An attachment kept from before it was filed, its entry not in the folder: numbered by its name, and no header to date it.
				array( '8-1', '', 'ECF No. 8-1', 'Doc 8-1.pdf', 1 ),
				// The copy kept from before it was filed: numbered by its name, and no header to date it.
				array( 9, '', 'ECF No. 9', 'Doc 9.pdf', 1 ),
				// A scan the court stamped: the header is all the text its pages have.
				array( 12, '2031-03-10', 'ECF No. 12', 'Doc 12.pdf', 2 ),
				// The tenth attachment comes after the second.
				array( '12-2', '2031-03-10', 'ECF No. 12-2', 'Doc 12-2.pdf', 1 ),
				array( '12-10', '2031-03-10', 'ECF No. 12-10', 'Doc 12-10.pdf', 1 ),
				// Saved under a name of the person's own: numbered by the header alone.
				array( 20, '2031-03-17', 'ECF No. 20', 'Order on fees.pdf', 1 ),
				array( 34, '2031-03-24', 'ECF No. 34', 'Doc 34.pdf', 1 ),
				array( null, '', '', 'Hearing notes.pdf', 1 ),
			);
			if ( $expect !== $said ) {
				return 'Read, the folder is ' . wp_json_encode( $said ) . '.';
			}
			$found = lexbunker_find_case( '3-31-40125-abc' );
			if ( ! $found || $case !== $found['id'] || 'pacer' !== $found['court'] ) {
				return 'By the case number on its headers the case found is ' . wp_json_encode( $found ) . '.';
			}
			$status = $run( 'lexbunker/case-status', array( 'case' => '3-31-40125-abc' ) );
			$page   = $run(
				'lexbunker/document',
				array(
					'case'   => '3-31-40125-abc',
					'number' => 34,
				)
			);
			$quoted = $run(
				'lexbunker/search',
				array(
					'case'  => '3-31-40125-abc',
					'query' => 'confirmation plan',
				)
			);
			if ( array( 11, 1, '2031-03-03', '2031-03-24', 'ECF No. 20' ) !== array( $status['papers'], $status['other_files'], $status['first_filed'], $status['last_filed'], $status['last_order']['cite'] ?? '' ) ) {
				return 'case-status says ' . wp_json_encode( array_diff_key( $status, array( 'missing_numbers' => 0 ) ) ) . '.';
			}
			if ( 'ECF No. 34 at 1' !== $page['cite'] || '2031-03-24' !== $page['filed'] || ! str_contains( $page['text'], 'NOTICE OF HEARING' ) ) {
				return 'The document tool gave paper 34 as ' . wp_json_encode( $page ) . '.';
			}
			if ( array( 'ECF No. 34 at 1' ) !== array_column( $quoted['passages'], 'cite' ) || preg_match( '/Doc 34|Description/', $quoted['passages'][0]['passage'] ) ) {
				return 'A search for words on paper 34 found ' . wp_json_encode( $quoted['passages'] ) . '.';
			}
			// As when OCR gives a scanned first page its words: the paper's marks are read again, and its case is told again.
			update_term_meta( $case, 'court', '' );
			update_term_meta( $case, 'number', '' );
			lexbunker_refresh_paper( array_column( $papers, 'id', 'file' )['Doc 12.pdf'], 1 );
			$again = lexbunker_find_case( '3-31-40125-abc' );
			return $again && 'pacer' === $again['court'] ? true : 'When a first page got its words again, the case learned ' . wp_json_encode( array( get_term_meta( $case, 'court', true ), get_term_meta( $case, 'number', true ) ) ) . '.';
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'number-attachment',
	'Reading a case',
	'An attachment to a federal docket entry keeps the entry\'s number and its own, 5-1, whether a name or a header states it, and is put in order after its entry and before the next',
	static function () {
		$reads = array(
			'the name PACER gives a download' => lexbunker_read_name( '3-24-40125 ECF 5-1.pdf' )['number'] ?? null,
			'a name that is only the number'  => lexbunker_named_number( 'Doc 5-1.pdf' ),
			'a district court\'s header'      => lexbunker_read_stamp( 'Case 1:31-cv-01234 Document 5-1 Filed 03/10/31 Page 1 of 3' )['number'] ?? null,
			'a bankruptcy court\'s header'    => lexbunker_read_stamp( str_replace( 'Doc 34,', 'Doc 5-1,', SCORECARD_SAVED_HEADER ) )['number'] ?? null,
		);
		foreach ( $reads as $what => $number ) {
			if ( '5-1' !== $number ) {
				return "From {$what} the attachment is numbered " . wp_json_encode( $number ) . '.';
			}
		}
		// An entry's own document is a whole number still, as every New York paper is.
		$whole = array( lexbunker_read_name( '3-24-40125 ECF 5.pdf' )['number'], lexbunker_named_number( 'Doc 5.pdf' ), lexbunker_read_stamp( SCORECARD_SAVED_HEADER )['number'], lexbunker_read_name( '3-24-40125 ECF 5-1.pdf' )['title'] );
		if ( array( 5, 5, 34, 'ECF 5-1' ) !== $whole ) {
			return 'An entry\'s own document is numbered, and its attachment titled, ' . wp_json_encode( $whole ) . '.';
		}
		// What a person may write for a number, as the record keeps it, and what is not a number.
		$written = array(
			array( 5, 5 ),
			array( '5', 5 ),
			array( ' 5-1 ', '5-1' ),
			array( '05-01', '5-1' ),
			array( '5-0', 5 ),
			array( 0, null ),
			array( '', null ),
			array( '5-', null ),
			array( 'Doc 5', null ),
			array( '5-1-2', null ),
			array( 5.5, null ),
			array( null, null ),
		);
		foreach ( $written as list( $said, $expect ) ) {
			if ( lexbunker_number_from( $said ) !== $expect ) {
				return wp_json_encode( $said ) . ' was taken as ' . wp_json_encode( lexbunker_number_from( $said ) ) . '.';
			}
		}
		$order = array( 6, '5-10', 5, '5-2', '5-1' );
		usort( $order, static fn ( $a, $b ): int => lexbunker_number_parts( $a ) <=> lexbunker_number_parts( $b ) );
		if ( array( 5, '5-1', '5-2', '5-10', 6 ) !== $order ) {
			return 'Put in order the numbers are ' . wp_json_encode( $order ) . '.';
		}
		$cites = array( lexbunker_cite( 'pacer', '5-1', 2 ), lexbunker_cite( 'pacer', 5 ) );
		return array( 'ECF No. 5-1 at 2', 'ECF No. 5' ) === $cites ? true : 'Cited as ' . implode( ' and ', $cites ) . '.';
	}
);

$check(
	'attachment-list',
	'Reading a case',
	'An attachment is under its entry on the court\'s list: it takes the entry\'s motion and day and keeps its own title, and it does not stand for the entry itself',
	static function () use ( $run ) {
		$read = lexbunker_import_folder( '/cases/attached' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			$papers = lexbunker_papers( $case );
			if ( array( 1, 5, 6, 7, 10, 14, 15, '15-1', null ) !== array_column( $papers, 'number' ) ) {
				return 'The folder with an attachment in it is numbered ' . wp_json_encode( array_column( $papers, 'number' ) ) . '.';
			}
			$entry = lexbunker_paper_by_number( $case, 15 );
			$part  = lexbunker_paper_by_number( $case, '15-1' );
			// The docket sheet titles entry 15 and puts it under its own motion, on the day it gives; the stamp on each paper is still its filed date.
			$said = array( $part['title'], $part['motion'], $part['filed'], get_post_meta( $part['id'], '_lexbunker_received', true ), $part['cite'] );
			if ( array( 'ECF 15-1', $entry['motion'], '2024-09-02', get_post_meta( $entry['id'], '_lexbunker_received', true ), 'ECF No. 15-1' ) !== $said || 15 !== $entry['motion'] || 'ECF 15' === $entry['title'] ) {
				return 'Under the docket sheet the attachment is ' . wp_json_encode( $said ) . " and its entry is \"{$entry['title']}\" under motion " . wp_json_encode( $entry['motion'] ) . '.';
			}
			$status = $run( 'lexbunker/case-status', array( 'case' => (string) $case ) );
			if ( array( 2, 3, 4, 8, 9, 11, 12, 13 ) !== $status['missing_numbers'] || 8 !== $status['papers'] ) {
				return 'With an attachment in the folder case-status counts ' . $status['papers'] . ' papers and says ' . wp_json_encode( $status['missing_numbers'] ) . ' are missing.';
			}
			// The attachment alone, its entry gone from the folder, does not stand for the entry.
			wp_delete_post( $entry['id'], true );
			$alone = $run( 'lexbunker/case-status', array( 'case' => (string) $case ) );
			return array( 2, 3, 4, 8, 9, 11, 12, 13, 15 ) === $alone['missing_numbers'] ? true : 'With entry 15 gone and its attachment still there, the missing numbers are ' . wp_json_encode( $alone['missing_numbers'] ) . '.';
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'import-capitals',
	'Reading a case',
	'A defendant NYSCEF wrote in capitals is read from what every name in the folder shares, and a case read before that is named again without its files being opened',
	static function () {
		$names = array(
			'1_I2099000123_JANE_Q_ROE_v_JOHN_Q_PUBLIC_SUMMONS___COMPLAINT_1.pdf',
			'2_I2099000123_JANE_Q_ROE_v_JOHN_Q_PUBLIC_EXHIBIT_S__2.pdf',
			'3_I2099000123_JANE_Q_ROE_v_JOHN_Q_PUBLIC_ORDER___PROPOSED___3.pdf',
		);
		$shared = lexbunker_shared_defendant( $names );
		if ( 'JOHN_Q_PUBLIC' !== $shared ) {
			return "Three names in capitals share \"{$shared}\" as their defendant.";
		}
		$third = lexbunker_read_name( $names[2], $shared );
		if ( 'JANE Q ROE v. JOHN Q PUBLIC' !== $third['caption'] || 'ORDER PROPOSED' !== $third['title'] ) {
			return "The third name reads as \"{$third['caption']}\", \"{$third['title']}\".";
		}
		if ( '' !== lexbunker_shared_defendant( array_slice( $names, 0, 2 ) ) ) {
			return 'Two names were enough to name a defendant.';
		}
		$mixed = array_map( static fn ( string $name ): string => str_replace( 'JOHN_Q_PUBLIC', 'John_Q_Public', $name ), $names );
		if ( '' !== lexbunker_shared_defendant( $mixed ) || 'ORDER PROPOSED' !== lexbunker_read_name( $mixed[2] )['title'] ) {
			return 'A defendant in mixed case, which each name ends by itself, was read from the folder instead.';
		}

		$read = lexbunker_import_folder( '/cases/capitals' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			if ( 'JANE Q ROE v. JOHN Q PUBLIC' !== $read['name'] ) {
				return "The case is named \"{$read['name']}\".";
			}
			$first = lexbunker_paper_by_number( $case, 1 );
			$title = $first['title'];
			// The case as it stood when each name was read alone: the defendant cut short, and the rest of it on the paper.
			update_term_meta( $case, 'defendant', '' );
			wp_update_term( $case, LEXBUNKER_CASE, array( 'name' => 'JANE Q ROE v. JOHN' ) );
			$alone = lexbunker_read_name( basename( (string) get_post_meta( $first['id'], '_lexbunker_path', true ) ) )['title'];
			wp_update_post(
				array(
					'ID'         => $first['id'],
					'post_title' => $alone,
				)
			);
			$again = lexbunker_import_folder( '/cases/capitals' );
			if ( is_wp_error( $again ) ) {
				return $again->get_error_message();
			}
			$now = lexbunker_paper_by_number( $case, 1 )['title'];
			if ( 0 !== $again['added'] + $again['changed'] ) {
				return "Naming the case again read {$again['added']} new and {$again['changed']} changed files.";
			}
			if ( 'JANE Q ROE v. JOHN Q PUBLIC' !== $again['name'] || str_starts_with( $now, 'Q PUBLIC' ) ) {
				return "Read again, the case is \"{$again['name']}\" and paper 1 is \"{$now}\" (it was \"{$alone}\", and \"{$title}\" at first).";
			}
			return true;
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'import-touched',
	'Reading a case',
	'A file that was only touched is not read again, so a page a person corrected keeps its words; a file that holds something new is',
	static function () {
		$read = lexbunker_import_folder( '/cases/touched' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			$scan = lexbunker_paper_by_number( $case, 9 );
			$path = (string) get_post_meta( $scan['id'], '_lexbunker_path', true );
			$ocr  = lexbunker_fill_page( $scan['id'], 1, 'ORDERED that the matter is adjoumed.' );
			$fix  = is_wp_error( $ocr ) ? $ocr : lexbunker_save_words( $scan['id'], 1, 'ORDERED that the matter is adjourned.' );
			if ( is_wp_error( $fix ) ) {
				return $fix->get_error_message();
			}
			if ( ! touch( $path, time() + HOUR_IN_SECONDS ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
				return 'The made-up scan could not be touched.';
			}
			clearstatcache();
			$again = lexbunker_import_folder( '/cases/touched' );
			if ( is_wp_error( $again ) ) {
				return $again->get_error_message();
			}
			$page = lexbunker_page( $scan['id'], 1 );
			if ( 0 !== $again['added'] + $again['changed'] || LEXBUNKER_READ_EDITED !== $page['source'] || 'ORDERED that the matter is adjourned.' !== $page['body'] ) {
				return "After a touch, {$again['changed']} files were read again and the corrected page is \"{$page['source']}\": \"{$page['body']}\".";
			}
			// The same file with a byte more: no longer what was read.
			file_put_contents( $path, "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			clearstatcache();
			$changed = lexbunker_import_folder( '/cases/touched' );
			if ( is_wp_error( $changed ) ) {
				return $changed->get_error_message();
			}
			return 1 === $changed['changed'] ? true : "A file that holds something new was read again {$changed['changed']} times.";
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'import-cut-short',
	'Reading a case',
	'A paper read again whose pages stop being written half way keeps the page a person corrected, and the next reading finishes it',
	static function () {
		global $wpdb;
		$read = lexbunker_import_folder( '/cases/touched' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		// The request dies at the first page written: the database is asked nothing more.
		$dies = static function ( $query ) {
			if ( preg_match( '/^\s*(INSERT|REPLACE)\b/i', (string) $query ) && str_contains( (string) $query, lexbunker_pages_table() ) ) {
				throw new RuntimeException( 'The request died.' );
			}
			return $query;
		};
		try {
			$scan = lexbunker_paper_by_number( $case, 9 );
			$ocr  = lexbunker_fill_page( $scan['id'], 1, 'ORDERED that the matter is adjoumed.' );
			$fix  = is_wp_error( $ocr ) ? $ocr : lexbunker_save_words( $scan['id'], 1, 'ORDERED that the matter is adjourned.' );
			if ( is_wp_error( $fix ) ) {
				return $fix->get_error_message();
			}
			// Read by an older reader, as an update leaves it, so the same file is read again.
			update_post_meta( $scan['id'], '_lexbunker_reader', 'older' );
			add_filter( 'query', $dies );
			$died = false;
			try {
				lexbunker_import_folder( '/cases/touched' );
			} catch ( RuntimeException $e ) {
				$died = true;
			}
			remove_filter( 'query', $dies );
			if ( ! $died ) {
				return 'The reading was not cut short, so nothing was checked.';
			}
			$page = lexbunker_page( $scan['id'], 1 );
			if ( ! $page || LEXBUNKER_READ_EDITED !== $page['source'] || 'ORDERED that the matter is adjourned.' !== $page['body'] ) {
				return 'Cut short, the corrected page is ' . ( $page ? "\"{$page['source']}\": \"{$page['body']}\"" : 'gone' ) . '.';
			}
			$again = lexbunker_import_folder( '/cases/touched' );
			if ( is_wp_error( $again ) ) {
				return $again->get_error_message();
			}
			$page = lexbunker_page( $scan['id'], 1 );
			$rows = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE paper_id = %d', lexbunker_pages_table(), $scan['id'] ) ); // phpcs:ignore
			return LEXBUNKER_READ_EDITED === ( $page['source'] ?? '' ) && 'ORDERED that the matter is adjourned.' === $page['body'] && LEXBUNKER_READER === get_post_meta( $scan['id'], '_lexbunker_reader', true ) && 1 === $rows
				? true
				: 'Read again afterwards, the page is ' . wp_json_encode( $page ) . ", of {$rows}, and the reader " . get_post_meta( $scan['id'], '_lexbunker_reader', true ) . '.';
		} finally {
			remove_filter( 'query', $dies );
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'write-permission',
	'Correcting OCR',
	'The routes that change a page\'s words refuse an account that may read a case but not edit what others wrote, and change nothing for it',
	static function () {
		$writes = array();
		foreach ( rest_get_server()->get_routes( LEXBUNKER_REST ) as $route => $handlers ) {
			foreach ( $handlers as $handler ) {
				if ( array_diff_key( $handler['methods'], array( 'GET' => true ) ) ) {
					$writes[ $route ] = $handler['permission_callback'];
				}
			}
		}
		// Adding mail to a case and taking it out again are guarded by something tighter still (the `mail-in-person` check), and so are saying what a paper is (the `kind-in-person` check), and changing a page's words (the `words-in-person` check), and tying an exhibit to a paper (the `trial-exhibit-route` check), and whether the site starts with the Mac (the `login-item-route` check), and so is removing a case, which tests/screen/add.spec.mjs asks with an application password.
		$loose = array_keys( array_filter( $writes, static fn ( $may ): bool => ! in_array( $may, array( 'lexbunker_can_write', 'lexbunker_can_import', 'lexbunker_can_mail', 'lexbunker_can_clear_reads', 'lexbunker_can_set_kind', 'lexbunker_can_change_words', 'lexbunker_can_set_trial', 'lexbunker_can_tie_exhibit', 'lexbunker_can_set_login_item', 'lexbunker_can_forget' ), true ) ) );
		if ( $loose || count( $writes ) < 5 ) {
			return $loose ? 'Guarded by something else: ' . implode( ', ', $loose ) . '.' : 'Only ' . count( $writes ) . ' writing routes were found.';
		}
		$read = lexbunker_import_folder( '/cases/hardened' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$author = 0;
		$post   = static function ( string $path, array $body ): int {
			$request = new WP_REST_Request( 'POST', '/' . LEXBUNKER_REST . $path );
			$request->set_body_params( $body );
			// As the screen signs what it sends.
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			return rest_do_request( $request )->get_status();
		};
		try {
			$scan   = lexbunker_paper_by_number( $read['case'], 9 );
			$author = wp_insert_user(
				array(
					'user_login' => 'scorecard-author',
					'user_pass'  => wp_generate_password(),
					'role'       => 'author',
				)
			);
			if ( is_wp_error( $author ) ) {
				return $author->get_error_message();
			}
			wp_set_current_user( $author );
			$said = array(
				'ocr'      => $post( "/papers/{$scan['id']}/pages/1", array( 'words' => 'ORDERED' ) ),
				'words'    => $post( "/papers/{$scan['id']}/words/1", array( 'words' => 'ORDERED' ) ),
				'put-back' => $post( "/papers/{$scan['id']}/words/1/put-back", array() ),
			);
			$get  = rest_do_request( new WP_REST_Request( 'GET', '/' . LEXBUNKER_REST . "/papers/{$scan['id']}/words" ) )->get_status();
			$kept = lexbunker_page( $scan['id'], 1 );
			wp_set_current_user( 1 );
			$admin = $post( "/papers/{$scan['id']}/pages/1", array( 'words' => 'ORDERED' ) );
		} finally {
			wp_set_current_user( 1 );
			if ( $author && ! is_wp_error( $author ) ) {
				wp_delete_user( $author );
			}
			lexbunker_forget_case( $read['case'] );
		}
		if ( array( 403 ) !== array_values( array_unique( $said ) ) || LEXBUNKER_READ_NONE !== $kept['source'] ) {
			return 'An author was answered ' . wp_json_encode( $said ) . ", and the page is then read by \"{$kept['source']}\".";
		}
		return 200 === $get && 200 === $admin ? true : "An author reading the words got {$get}, and an administrator writing them {$admin}.";
	}
);

$check(
	'words-in-person',
	'Correcting OCR',
	'A page\'s words are changed by a person at the screen: an application password gets a 403 on every route that writes them, so does a request the screen did not sign, and the page is left as it was; the screen\'s own signed request is answered',
	static function () {
		global $wp_rest_application_password_uuid;
		$read = lexbunker_import_folder( '/cases/hardened' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$ask = static function ( string $path, array $body, bool $signed ): int {
			$request = new WP_REST_Request( 'POST', '/' . LEXBUNKER_REST . $path );
			$request->set_body_params( $body );
			if ( $signed ) {
				$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			}
			return rest_do_request( $request )->get_status();
		};
		try {
			$id     = lexbunker_paper_by_number( $read['case'], 9 )['id'];
			$routes = array(
				"/papers/{$id}/pages/1"            => array( 'words' => 'ORDERED' ),
				"/papers/{$id}/words/1"            => array( 'words' => 'ORDERED' ),
				"/papers/{$id}/words/1/restore"    => array(),
				"/papers/{$id}/words/1/put-back"   => array(),
			);
			$said   = array();
			try {
				$wp_rest_application_password_uuid = 'scorecard';
				foreach ( $routes as $path => $body ) {
					$said[ 'password ' . $path ] = $ask( $path, $body, true );
				}
			} finally {
				$wp_rest_application_password_uuid = null;
			}
			foreach ( $routes as $path => $body ) {
				$said[ 'unsigned ' . $path ] = $ask( $path, $body, false );
			}
			$kept   = lexbunker_page( $id, 1 );
			$person = $ask( "/papers/{$id}/pages/1", array( 'words' => 'ORDERED' ), true );
		} finally {
			lexbunker_forget_case( $read['case'] );
		}
		if ( array( 403 ) !== array_values( array_unique( $said ) ) || LEXBUNKER_READ_NONE !== $kept['source'] ) {
			return 'The routes answered ' . wp_json_encode( $said ) . ", and the page is then read by \"{$kept['source']}\".";
		}
		return 200 === $person ? true : "The screen's own request was answered {$person}.";
	}
);

$check(
	'agent-password-ended',
	'MCP tools',
	'Turning the plugin off ends every application password it knows as the agent\'s, for every user, and leaves one made for something else',
	static function () {
		$user = wp_insert_user(
			array(
				'user_login' => 'scorecard-agent-owner',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		if ( is_wp_error( $user ) ) {
			return $user->get_error_message();
		}
		try {
			WP_Application_Passwords::create_new_application_password(
				$user,
				array(
					'name'   => 'Anything',
					'app_id' => LEXBUNKER_AGENT_APP_ID,
				)
			);
			WP_Application_Passwords::create_new_application_password( $user, array( 'name' => LEXBUNKER_AGENT_PASSWORD_NAMES[2] ) );
			WP_Application_Passwords::create_new_application_password( $user, array( 'name' => 'Example backup' ) );
			do_action( 'deactivate_' . plugin_basename( LEXBUNKER_FILE ) );
			$left = array_column( WP_Application_Passwords::get_user_application_passwords( $user ), 'name' );
		} finally {
			wp_delete_user( $user );
		}
		return array( 'Example backup' ) === $left ? true : 'After deactivation the user holds ' . wp_json_encode( $left ) . '.';
	}
);

$check(
	'correction-only',
	'Correcting OCR',
	'A correction changes its page\'s words and nothing else: the paper keeps the number and the filed date its stamp gave it, when the page is corrected, when the paper is read again and when OCR\'s words are put back',
	static function () {
		$read = lexbunker_import_folder( '/cases/hardened' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			// A scan whose name gives no number: what the paper knows of itself can only have come from its first page.
			$named = lexbunker_papers_by_file( $case, 'Scanned order.pdf' );
			if ( 1 !== count( $named ) ) {
				return 'The made-up scan with no number in its name was listed ' . count( $named ) . ' times.';
			}
			$scan  = $named[0]['id'];
			$marks = static fn (): array => array( (string) get_post_meta( $scan, '_lexbunker_number', true ), (string) get_post_meta( $scan, '_lexbunker_filed', true ) );
			// What OCR reads there: the court's stamp, then the order with a word misread.
			$ocr = lexbunker_fill_page( $scan, 1, "FILED: EXAMPLE COUNTY CLERK 07/01/2031 10:00 AM\nINDEX NO. I2099000123\nNYSCEF DOC. NO. 12\nRECEIVED NYSCEF: 07/01/2031\nORDERED that the matter is adjoumed to the next term of this court." );
			if ( is_wp_error( $ocr ) ) {
				return $ocr->get_error_message();
			}
			$given = $marks();
			if ( array( '12', '2031-07-01' ) !== $given ) {
				return 'From the stamp OCR read, the paper\'s number and filed date are ' . wp_json_encode( $given ) . '.';
			}
			// The person types the order without the stamp's lines, then with a stamp of another number and another day.
			foreach ( array( 'ORDERED that the matter is adjourned.', "FILED: EXAMPLE COUNTY CLERK 08/02/2032 10:00 AM\nNYSCEF DOC. NO. 13\nORDERED that the matter is adjourned." ) as $typed ) {
				$fix = lexbunker_save_words( $scan, 1, $typed );
				if ( is_wp_error( $fix ) ) {
					return $fix->get_error_message();
				}
				if ( $marks() !== $given ) {
					return 'After a correction the paper\'s number and filed date are ' . wp_json_encode( $marks() ) . ', not ' . wp_json_encode( $given ) . '.';
				}
			}
			// Read again, as every paper is when the reader is newer: the correction stands, and so does what the stamp gave.
			update_post_meta( $scan, '_lexbunker_reader', 'older' );
			$again = lexbunker_import_folder( '/cases/hardened' );
			if ( is_wp_error( $again ) ) {
				return $again->get_error_message();
			}
			$page = lexbunker_page( $scan, 1 );
			if ( 1 !== $again['changed'] || LEXBUNKER_READ_EDITED !== $page['source'] || $typed !== $page['body'] ) {
				return "Read again, {$again['changed']} files changed and the corrected page is \"{$page['source']}\": \"{$page['body']}\".";
			}
			if ( $marks() !== $given ) {
				return 'After the corrected paper was read again its number and filed date are ' . wp_json_encode( $marks() ) . ', not ' . wp_json_encode( $given ) . '.';
			}
			$back = lexbunker_put_back_words( $scan, 1 );
			if ( is_wp_error( $back ) ) {
				return $back->get_error_message();
			}
			return LEXBUNKER_READ_OCR === $back['page']['source'] && $marks() === $given ? true : "Put back, the page is \"{$back['page']['source']}\" and the paper's number and filed date are " . wp_json_encode( $marks() ) . '.';
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'title-as-written',
	'Reading a case',
	'A title is given as the court wrote it: a hyphen and a quotation mark stay the characters they are',
	static function () use ( $nyscef ) {
		if ( is_wp_error( $nyscef ) ) {
			return $nyscef->get_error_message();
		}
		$paper = lexbunker_paper_by_number( $nyscef['case'], 8 );
		$said  = 'EXHIBIT(S) - A "Statement" -- it\'s here';
		wp_update_post(
			wp_slash(
				array(
					'ID'         => $paper['id'],
					'post_title' => $said,
				)
			)
		);
		$read = lexbunker_paper_row( $paper['id'] )['title'];
		wp_update_post(
			wp_slash(
				array(
					'ID'         => $paper['id'],
					'post_title' => $paper['title'],
				)
			)
		);
		return $said === $read ? true : "The title came back as \"{$read}\".";
	}
);

$check(
	'nyscef-list-heading',
	'Reading a case',
	'NYSCEF\'s Document List is known by its heading whether the first page reads it as one line or as lines apart, and a paper that mentions the list is not taken for it',
	static function () {
		$columns = "       NYSCEF                                      Document List\n       Example County Supreme Court      Index # I2099000123       Created on:07/01/2031 10:00 AM\n\nCase Caption:   Jane Q Roe v. John Q Public\nJudge Name:     Pat Example\nDoc#     Document Type/Information        Status      Date Received      Filed By\n1        SUMMONS       Processed   01/06/2031      Roe, J.";
		$apart   = "NYSCEF\nExample County Supreme Court\nCase Caption:\nJudge Name:\nDocument List\nIndex # I2099000123\nCreated on:07/01/2031 10:00 AM\nJane Q Roe v. John Q Public\nPat Example\nDoc#\nDocument Type/Information\nStatus\nDate Received\nFiled By\n1\nSUMMONS";
		$mention = "AFFIRMATION\n\nThe NYSCEF\nDocument List\nshows that no opposition was filed, as Doc# 14 confirms.\n\nCounsel affirms the following.";
		if ( ! lexbunker_is_nyscef_list( $columns ) || ! lexbunker_is_nyscef_list( $apart ) ) {
			return 'The heading was not known ' . ( lexbunker_is_nyscef_list( $columns ) ? 'as lines apart.' : 'as one line.' );
		}
		return lexbunker_is_nyscef_list( $mention ) ? 'A paper that mentions the list was taken for it.' : true;
	}
);

$check(
	'nyscef-list-motion',
	'Reading a case',
	'NYSCEF\'s Document List gives a paper its motion where the number wraps onto the next line and where a clerk wrote it in the note, with each entry\'s note and status kept; a note that names two motions gives none',
	static function () {
		// The list as poppler lays it out. A type too long for its column breaks inside "(Motion #2)", and "Returned For Correction" breaks inside the Status column.
		$list = <<<'TEXT'
		Doc#     Document Type/Information                             Status        Date Received      Filed By
		1        ORDER TO SHOW CAUSE ( PROPOSED ) (Motion              Processed     03/03/2031         Roe, J.
		         #2)
		         Seeks temporary custody
		2        AFFIDAVIT OR AFFIRMATION IN SUPPORT (Motion           Returned For 03/03/2031          Roe, J. (Pro Hac /
		         #2) *Corrected*                                       Correction                       Pro Se)
		         Facts in support
		3        ORDER - OTHER                                         Processed     04/01/2031         Court User
		         Decision and Order Motion #2
		4        ORDER - OTHER                                         Processed     04/02/2031         Court User
		         Signed (Motion #3)
		5        LETTER / CORRESPONDENCE TO JUDGE                      Processed     04/03/2031         Public, J.
		         About Motion #2 and Motion #3
		6        ORDER - OTHER                                         Returned For 04/04/2031          Court User
		         Order on Motion                                       Correction
		TEXT;
		$said = array();
		foreach ( lexbunker_read_nyscef_list( $list ) as $number => $row ) {
			$said[ $number ] = array( $row['title'], $row['motion'], $row['status'] ?? null, $row['note'] ?? null, $row['filer'] );
		}
		$expect = array(
			1 => array( 'ORDER TO SHOW CAUSE ( PROPOSED )', 2, 'Processed', 'Seeks temporary custody', 'Roe, J.' ),
			2 => array( 'AFFIDAVIT OR AFFIRMATION IN SUPPORT', 2, 'Returned For Correction', 'Facts in support', 'Roe, J. (Pro Hac / Pro Se)' ),
			3 => array( 'ORDER - OTHER', 2, 'Processed', 'Decision and Order Motion #2', 'Court User' ),
			4 => array( 'ORDER - OTHER', 3, 'Processed', 'Signed', 'Court User' ),
			5 => array( 'LETTER / CORRESPONDENCE TO JUDGE', 0, 'Processed', 'About Motion #2 and Motion #3', 'Public, J.' ),
			6 => array( 'ORDER - OTHER', 0, 'Returned For Correction', 'Order on Motion', 'Court User' ),
		);
		foreach ( $expect as $number => $row ) {
			if ( ( $said[ $number ] ?? null ) !== $row ) {
				return "Entry {$number} read as " . wp_json_encode( $said[ $number ] ?? null ) . ', not ' . wp_json_encode( $row ) . '.';
			}
		}
		return count( $expect ) === count( $said ) ? true : 'The list read as ' . count( $said ) . ' entries, not ' . count( $expect ) . '.';
	}
);

$check(
	'import-reader',
	'Reading a case',
	'A paper read with an older reader is read again once, and where its file is the same the words OCR gave a scanned page stand',
	static function () {
		$read = lexbunker_import_folder( '/cases/touched' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			$scan = lexbunker_paper_by_number( $case, 9 );
			$ocr  = lexbunker_fill_page( $scan['id'], 1, 'ORDERED that the matter is adjourned.' );
			if ( is_wp_error( $ocr ) ) {
				return $ocr->get_error_message();
			}
			$settled = lexbunker_import_folder( '/cases/touched' );
			update_post_meta( $scan['id'], '_lexbunker_reader', '1' );
			$again = lexbunker_import_folder( '/cases/touched' );
			$after = lexbunker_import_folder( '/cases/touched' );
			if ( is_wp_error( $settled ) || is_wp_error( $again ) || is_wp_error( $after ) ) {
				return 'The folder could not be read again.';
			}
			$page = lexbunker_page( $scan['id'], 1 );
			if ( 0 !== $settled['changed'] || 1 !== $again['changed'] || 0 !== $after['changed'] ) {
				return "Read again, {$settled['changed']} files changed with nothing new, {$again['changed']} under an older reader, and {$after['changed']} after that.";
			}
			return LEXBUNKER_READ_OCR === $page['source'] && 'ORDERED that the matter is adjourned.' === $page['body'] ? true : "The scanned page is \"{$page['source']}\": \"{$page['body']}\".";
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'folder-once',
	'Reading a case',
	'A folder is one case: read again under the path the record has, it is that case; given under another path that leads to it, it is refused; and a copy of it elsewhere is a case of its own',
	static function () {
		$read = lexbunker_import_folder( '/cases/hardened' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$made = array( $read['case'] );
		try {
			$case   = $read['case'];
			$others = count( lexbunker_cases() );
			$papers = count( lexbunker_paper_ids( $case ) );
			// What the record holds after a folder was given: how many cases, and how many papers in this one.
			$holds = static fn (): array => array( count( lexbunker_cases() ), count( lexbunker_paper_ids( $case ) ) );
			// A refusal that names the case and the path it is kept under, or a sentence saying what came back instead.
			$refused = static function ( $answer, string $kept ) use ( &$made, $case, $read ) {
				if ( ! is_wp_error( $answer ) ) {
					$made[] = $answer['case'];
					return $answer['case'] === $case ? 'it was read into the same case again' : 'it was made a second case';
				}
				if ( 'lexbunker_folder_taken' !== $answer->get_error_code() || ! str_contains( $answer->get_error_message(), $read['name'] ) || ! str_contains( $answer->get_error_message(), $kept ) ) {
					return 'it was answered "' . $answer->get_error_message() . '"';
				}
				return true;
			};

			$again = lexbunker_list_folder( '/cases/hardened/' );
			if ( is_wp_error( $again ) || $again['case'] !== $case || 0 !== $again['left'] ) {
				return 'Listed again under its own path, the folder ' . ( is_wp_error( $again ) ? 'was answered "' . $again->get_error_message() . '".' : "is case {$again['case']} with {$again['left']} files to read, not case {$case} with none." );
			}
			// Where the disk ignores the case of letters, the folder opens under another spelling of its name.
			if ( is_dir( '/cases/HARDENED' ) ) {
				$spelled = $refused( lexbunker_import_folder( '/cases/HARDENED' ), '/cases/hardened' );
				if ( true !== $spelled || array( $others, $papers ) !== $holds() ) {
					return 'Given under another spelling of its path, ' . ( true === $spelled ? 'the folder was refused' : $spelled ) . '; the site then held ' . wp_json_encode( $holds() ) . ' cases and papers of this one, where ' . wp_json_encode( array( $others, $papers ) ) . ' were expected.';
				}
			}
			// The same folder reached by a second path, as a disk mounted twice gives: the record keeps the one, the other is given.
			update_term_meta( $case, 'folder', '/cases/./hardened' );
			$second = $refused( lexbunker_import_folder( '/cases/hardened' ), '/cases/./hardened' );
			update_term_meta( $case, 'folder', '/cases/hardened' );
			if ( true !== $second || array( $others, $papers ) !== $holds() ) {
				return 'Given under a second path to it, ' . ( true === $second ? 'the folder was refused' : $second ) . '; the site then held ' . wp_json_encode( $holds() ) . ' cases and papers of this one, where ' . wp_json_encode( array( $others, $papers ) ) . ' were expected.';
			}
			// The same downloads copied to another folder are another folder.
			$copy = lexbunker_import_folder( '/cases/touched' );
			if ( is_wp_error( $copy ) ) {
				return 'A copy of the folder elsewhere was answered "' . $copy->get_error_message() . '".';
			}
			$made[] = $copy['case'];
			return $copy['case'] !== $case && $others + 1 === count( lexbunker_cases() ) ? true : 'A copy of the folder elsewhere was read into case ' . $copy['case'] . ', and the site then held ' . count( lexbunker_cases() ) . ' cases.';
		} finally {
			foreach ( array_unique( $made ) as $id ) {
				lexbunker_forget_case( $id );
			}
		}
	}
);

$check(
	'import-gone',
	'Reading a case',
	'A paper whose file has left the folder is kept and left out of what the tools and search answer, and is back with its correction when its file is; a folder that cannot be read, or a folder inside it that cannot, marks nothing',
	static function () use ( $run ) {
		$folder = '/cases/gone';
		$away   = '/cases/gone-away';
		$off    = '/cases/gone-off';
		$read   = lexbunker_import_folder( $folder );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case  = $read['case'];
		$ask   = array( 'case' => (string) $case );
		$moved = array();
		// The papers of the case the record marks as gone, by document number or file name.
		$gone = static fn (): array => array_map( static fn ( int $id ): string => basename( (string) get_post_meta( $id, '_lexbunker_path', true ) ), lexbunker_paper_ids( $case, '_lexbunker_gone' ) );
		try {
			$five = lexbunker_paper_by_number( $case, 5 );
			$nine = lexbunker_paper_by_number( $case, 9 );
			if ( 12 !== count( lexbunker_papers( $case ) ) || ! $five || ! $nine ) {
				return 'The made-up folder was read as ' . count( lexbunker_papers( $case ) ) . ' papers.';
			}
			// The scan is read by OCR and a word of it corrected, so there is a correction to lose.
			$ocr = lexbunker_fill_page( $nine['id'], 1, 'ORDERED that the matter is adjoumed.' );
			$fix = is_wp_error( $ocr ) ? $ocr : lexbunker_save_words( $nine['id'], 1, 'ORDERED that the matter is adjourned.' );
			if ( is_wp_error( $fix ) ) {
				return $fix->get_error_message();
			}

			// Two files leave the folder: the decision search finds, and the corrected scan.
			mkdir( $away ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			foreach ( array( $five, $nine ) as $paper ) {
				$from = (string) get_post_meta( $paper['id'], '_lexbunker_path', true );
				if ( ! rename( $from, $away . '/' . basename( $from ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
					return 'A made-up file could not be moved out of its folder.';
				}
				$moved[ $from ] = $away . '/' . basename( $from );
			}
			clearstatcache();
			$after = lexbunker_import_folder( $folder );
			if ( is_wp_error( $after ) ) {
				return $after->get_error_message();
			}
			$listed = array_column( lexbunker_papers( $case ), 'number' );
			$status = $run( 'lexbunker/case-status', $ask );
			$found  = array_column( $run( 'lexbunker/search', $ask + array( 'query' => 'temporary custody granted' ) )['passages'], 'cite' );
			$typed  = array_column( $run( 'lexbunker/search', $ask + array( 'query' => 'adjourned' ) )['passages'], 'cite' );
			$days   = array_column( $run( 'lexbunker/timeline', $ask )['rows'], 'number' );
			$cited  = $run( 'lexbunker/cite', $ask + array( 'numbers' => array( 5 ) ) )['cites'][0];
			$opened = wp_get_ability( 'lexbunker/document' )->execute( $ask + array( 'number' => 5 ) );
			if ( array( 1, 2, 3, 4, 6, 7, 8, null, null, null ) !== $listed || 12 !== count( lexbunker_papers( $case, true ) ) || 2 !== count( $gone() ) ) {
				return 'With two files gone the tools are given papers ' . wp_json_encode( $listed ) . ', the record holds ' . count( lexbunker_papers( $case, true ) ) . ' and marks as gone ' . wp_json_encode( $gone() ) . '.';
			}
			if ( $found || $typed || array( 1, 2, 3, 4, 6, 7, 8 ) !== $days || ! is_wp_error( $opened ) || '' !== $cited['cite'] ) {
				return 'With its file gone, search still found ' . wp_json_encode( array_merge( $found, $typed ) ) . ', the timeline listed ' . wp_json_encode( $days ) . ', the document tool ' . ( is_wp_error( $opened ) ? 'refused' : 'opened' ) . ' paper 5 and it was cited as "' . $cited['cite'] . '".';
			}
			if ( 7 !== $status['papers'] || 2 !== $status['files_not_found'] || array( 5 ) !== $status['missing_numbers'] ) {
				return 'With two files gone, case-status counts ' . wp_json_encode( array_intersect_key( $status, array_flip( array( 'papers', 'files_not_found', 'missing_numbers' ) ) ) ) . '.';
			}
			$page = lexbunker_page( $nine['id'], 1 );
			if ( LEXBUNKER_READ_EDITED !== $page['source'] || 'ORDERED that the matter is adjourned.' !== $page['body'] ) {
				return "The gone scan's corrected page is now \"{$page['source']}\": \"{$page['body']}\".";
			}

			// A folder that cannot be read says nothing: closed to this site, then not there at all. A paper waiting to be read still waits.
			update_post_meta( $five['id'], '_lexbunker_waiting', 1 );
			$said = array();
			chmod( $folder, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache();
			$said['closed, listed'] = lexbunker_list_folder( $folder );
			$said['closed, read']   = lexbunker_read_folder( $case );
			chmod( $folder, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			rename( $folder, $off ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			clearstatcache();
			$said['away, listed'] = lexbunker_list_folder( $folder );
			$said['away, read']   = lexbunker_read_folder( $case );
			rename( $off, $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			clearstatcache();
			$answered = array_keys( array_filter( $said, static fn ( $answer ): bool => ! is_wp_error( $answer ) ) );
			if ( $answered || 2 !== count( $gone() ) || ! get_post_meta( $five['id'], '_lexbunker_waiting', true ) ) {
				return 'A folder that could not be read was answered as if it had been (' . implode( '; ', $answered ) . '), or changed the record: ' . count( $gone() ) . ' papers are marked gone and paper 5 is ' . ( get_post_meta( $five['id'], '_lexbunker_waiting', true ) ? 'still' : 'no longer' ) . ' waiting.';
			}

			// A folder inside it that cannot be opened is passed over, and says nothing of the files in it.
			chmod( $folder . '/Exhibits', 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache();
			$shut = lexbunker_import_folder( $folder );
			chmod( $folder . '/Exhibits', 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache();
			if ( is_wp_error( $shut ) || 2 !== count( $gone() ) || in_array( 'Exhibit A.pdf', $gone(), true ) ) {
				return 'With the folder inside it closed, ' . ( is_wp_error( $shut ) ? 'the case\'s folder was answered "' . $shut->get_error_message() . '"' : 'the record marks as gone ' . wp_json_encode( $gone() ) ) . '.';
			}

			// The files come back as they were: nothing is read again, and everything is found again.
			foreach ( $moved as $from => $to ) {
				rename( $to, $from ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				unset( $moved[ $from ] );
			}
			clearstatcache();
			$back  = lexbunker_import_folder( $folder );
			$found = is_wp_error( $back ) ? array() : array_column( $run( 'lexbunker/search', $ask + array( 'query' => 'temporary custody granted' ) )['passages'], 'cite' );
			$typed = is_wp_error( $back ) ? array() : array_column( $run( 'lexbunker/search', $ask + array( 'query' => 'adjourned' ) )['passages'], 'cite' );
			$page  = lexbunker_page( $nine['id'], 1 );
			if ( is_wp_error( $back ) || $back['added'] + $back['changed'] || $gone() || 12 !== count( lexbunker_papers( $case ) ) ) {
				return is_wp_error( $back ) ? $back->get_error_message() : "With the files back, {$back['added']} were added and {$back['changed']} read again, " . count( $gone() ) . ' papers are still marked gone and the tools are given ' . count( lexbunker_papers( $case ) ) . ' papers.';
			}
			return array( 'NYSCEF Doc. No. 5 at 1' ) === $found && array( 'NYSCEF Doc. No. 9 at 1' ) === $typed && LEXBUNKER_READ_EDITED === $page['source'] ? true : 'With the files back, search found ' . wp_json_encode( array_merge( $found, $typed ) ) . " and the scan's page is \"{$page['source']}\".";
		} finally {
			// The folder as it was, whatever the check found.
			if ( is_dir( $off ) && ! is_dir( $folder ) ) {
				rename( $off, $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
			chmod( $folder, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			chmod( $folder . '/Exhibits', 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			foreach ( $moved as $from => $to ) {
				rename( $to, $from ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
			if ( is_dir( $away ) ) {
				rmdir( $away ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'import-gone-list',
	'Reading a case',
	'The court\'s list is a file like the rest: once it has left the folder the case has no list and no motion is read off it, and both are back when it is',
	static function () {
		$folder = '/cases/gone';
		$away   = '/cases/gone-away';
		$read   = lexbunker_import_folder( $folder );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		$from = $folder . '/Document List.pdf';
		// Whether the case has the court's list, and the motion numbers the list gives.
		$said = static function () use ( $case ): array {
			$motions = array_values( array_unique( array_filter( array_column( lexbunker_court_list( $case ), 'motion' ) ) ) );
			sort( $motions );
			return array( lexbunker_find_case( (string) $case )['listed'], $motions );
		};
		try {
			$with = $said();
			mkdir( $away ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			rename( $from, $away . '/Document List.pdf' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			clearstatcache();
			$gone    = lexbunker_import_folder( $folder );
			$without = $said();
			// A paper that arrived while the list was away knows nothing from it.
			$two = lexbunker_paper_by_number( $case, 2 );
			delete_post_meta( $two['id'], '_lexbunker_motion' );
			rename( $away . '/Document List.pdf', $from ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			clearstatcache();
			$back  = lexbunker_import_folder( $folder );
			$again = $said();
			if ( is_wp_error( $gone ) || is_wp_error( $back ) ) {
				return 'The folder could not be read again.';
			}
			if ( true !== $with[0] || ! $with[1] || array( false, array() ) !== $without || $with !== $again ) {
				return 'With the list in the folder the case said ' . wp_json_encode( $with ) . ', with it gone ' . wp_json_encode( $without ) . ', and with it back ' . wp_json_encode( $again ) . '.';
			}
			return 0 === $back['added'] + $back['changed'] && 1 === lexbunker_paper_row( $two['id'] )['motion'] ? true : "With the list back, {$back['changed']} files were read again and paper 2 is under motion " . wp_json_encode( lexbunker_paper_row( $two['id'] )['motion'] ) . '.';
		} finally {
			if ( is_file( $away . '/Document List.pdf' ) ) {
				rename( $away . '/Document List.pdf', $from ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
			if ( is_dir( $away ) ) {
				rmdir( $away ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'import-unopened',
	'Reading a case',
	'A file that cannot be opened is recorded as that and not as read: the reading moves on to the rest, the file is tried again each time the folder is read, and a paper read before keeps its pages while its file cannot be opened',
	static function () use ( $run ) {
		$folder = '/cases/unopened';
		$broken = $folder . '/A download cut short.pdf';
		$letter = $folder . '/Letter.pdf';
		// phpcs:disable WordPress.WP.AlternativeFunctions -- the made-up files are swapped about and put back as they were.
		$bytes  = array(
			$broken => file_get_contents( $broken ),
			$letter => file_get_contents( $letter ),
		);
		$listed = lexbunker_list_folder( $folder );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		// A paper of the case by its file's name, as the list shows it, and whether the record marks its file as read.
		$paper  = static fn ( string $file ): array => lexbunker_papers_by_file( $case, $file )[0];
		$marked = static fn ( array $row ): bool => '' !== (string) get_post_meta( $row['id'], '_lexbunker_mark', true );
		try {
			// As the file explorer reads a folder, a paper to a request. The file cut short is first in line.
			$steps  = 0;
			$failed = array();
			do {
				$step = lexbunker_read_folder( $case, PHP_FLOAT_EPSILON );
				if ( is_wp_error( $step ) ) {
					return $step->get_error_message();
				}
				++$steps;
				$failed = array_merge( $failed, $step['failed'] ?? array() );
			} while ( $step['left'] && $steps < 10 );
			$cut  = $paper( 'A download cut short.pdf' );
			$read = count( array_filter( array_column( lexbunker_papers( $case ), 'pages' ) ) );
			if ( 3 !== $steps || array( $cut['id'] ) !== $failed || 2 !== $read ) {
				return "The folder's 3 files were gone through in {$steps} requests, " . count( $failed ) . " of them answered as not opened, and {$read} were read.";
			}
			if ( empty( $cut['failed'] ) || $cut['waiting'] || $marked( $cut ) ) {
				return 'The file cut short is ' . ( empty( $cut['failed'] ) ? 'not ' : '' ) . 'recorded as not opened, is ' . ( $cut['waiting'] ? 'still' : 'not' ) . ' waiting, and is ' . ( $marked( $cut ) ? '' : 'not ' ) . 'marked as read.';
			}
			$unread = $run( 'lexbunker/case-status', array( 'case' => (string) $case ) )['unread'];
			if ( array( 'A download cut short.pdf' ) !== $unread ) {
				return 'case-status names as not read ' . wp_json_encode( $unread ) . '.';
			}

			// Read again with nothing changed: the file is tried once more, and nothing else is opened.
			$again = lexbunker_import_folder( $folder );
			if ( is_wp_error( $again ) || array( $cut['id'] ) !== ( $again['failed'] ?? null ) || $again['added'] + $again['changed'] || 2 !== $again['kept'] ) {
				return is_wp_error( $again ) ? $again->get_error_message() : 'Read again with nothing changed, the folder gave ' . wp_json_encode( array_intersect_key( $again, array_flip( array( 'added', 'changed', 'kept', 'failed' ) ) ) ) . '.';
			}

			// The download arrives whole: it is read like any new file, and no longer recorded as not opened.
			file_put_contents( $broken, $bytes[ $letter ] );
			clearstatcache();
			$whole = lexbunker_import_folder( $folder );
			$cut   = $paper( 'A download cut short.pdf' );
			if ( is_wp_error( $whole ) || 1 !== $whole['added'] || $whole['failed'] || $cut['failed'] || 1 !== $cut['pages'] || ! $marked( $cut ) ) {
				return is_wp_error( $whole ) ? $whole->get_error_message() : "Once the download was whole, {$whole['added']} files were added and " . count( $whole['failed'] ) . " not opened; its paper has {$cut['pages']} pages.";
			}

			// A paper already read whose file is then cut short keeps its pages, and says its file cannot be opened.
			file_put_contents( $letter, $bytes[ $broken ] );
			clearstatcache();
			$spoiled = lexbunker_import_folder( $folder );
			$kept    = $paper( 'Letter.pdf' );
			$found   = is_wp_error( $spoiled ) ? array() : array_column( $run( 'lexbunker/search', array( 'case' => (string) $case, 'query' => 'arrived whole' ) )['passages'], 'cite' );
			if ( is_wp_error( $spoiled ) || array( $kept['id'] ) !== $spoiled['failed'] || ! $kept['failed'] || 1 !== $kept['pages'] || ! in_array( 'Letter.pdf at 1', $found, true ) ) {
				return is_wp_error( $spoiled ) ? $spoiled->get_error_message() : 'With a read paper\'s file cut short, ' . count( $spoiled['failed'] ) . ' files were answered as not opened; the paper is ' . ( $kept['failed'] ? '' : 'not ' ) . "recorded as not opened, has {$kept['pages']} pages, and search found " . wp_json_encode( $found ) . '.';
			}
			file_put_contents( $letter, $bytes[ $letter ] );
			clearstatcache();
			$mended = lexbunker_import_folder( $folder );
			return ! is_wp_error( $mended ) && ! $mended['failed'] && ! $paper( 'Letter.pdf' )['failed'] ? true : 'With its file whole again, the paper is still recorded as not opened.';
		} finally {
			foreach ( $bytes as $path => $held ) {
				file_put_contents( $path, $held );
			}
			lexbunker_forget_case( $case );
			// phpcs:enable WordPress.WP.AlternativeFunctions
		}
	}
);


$check(
	'import-ends-request',
	'Reading a case',
	'A file that ends the request reading it is tried once more; one that ends two is set aside as not opened, so the rest of the folder is read, and is tried again when the folder is next listed',
	static function () {
		$folder = '/cases/unopened';
		$case   = 0;
		// The request dies as the second letter's page is written.
		$dies = static function ( $query ) {
			if ( preg_match( '/^\s*(INSERT|REPLACE)\b/i', (string) $query ) && str_contains( (string) $query, lexbunker_pages_table() ) && str_contains( (string) $query, 'A second letter' ) ) {
				throw new RuntimeException( 'The request died.' );
			}
			return $query;
		};
		// One request's reading of the folder: what it answered, or null when the file ended it.
		$read   = static function () use ( &$case ) {
			try {
				return lexbunker_read_folder( $case );
			} catch ( RuntimeException $e ) {
				wp_defer_term_counting( false );
				return null;
			}
		};
		$second = static function () use ( &$case ): array {
			return lexbunker_papers_by_file( $case, 'Second letter.pdf' )[0];
		};
		try {
			$case = lexbunker_list_folder( $folder )['case'];
			add_filter( 'query', $dies );
			if ( null !== $read() ) {
				return 'The reading was not cut short, so nothing was checked.';
			}
			remove_filter( 'query', $dies );
			$once = $read();
			if ( ! $once || $once['left'] || ! $second()['pages'] || ! empty( $second()['failed'] ) ) {
				return 'After one request ended, the next read the folder as ' . wp_json_encode( $once ) . ' and the file has ' . (int) $second()['pages'] . ' pages.';
			}
			lexbunker_forget_case( $case );
			$case = lexbunker_list_folder( $folder )['case'];
			add_filter( 'query', $dies );
			if ( null !== $read() || null !== $read() ) {
				return 'The file did not end two requests, so nothing was checked.';
			}
			$third = $read();
			if ( ! $third ) {
				return 'The file ended a third request: the folder would never be read.';
			}
			$letter = lexbunker_papers_by_file( $case, 'Letter.pdf' )[0];
			if ( $third['left'] || ! in_array( $second()['id'], $third['failed'], true ) || empty( $second()['failed'] ) || ! $letter['pages'] || get_term_meta( $case, 'begun', true ) ) {
				return 'Set aside, the reading answered ' . wp_json_encode( $third ) . ', the file is ' . ( empty( $second()['failed'] ) ? 'not ' : '' ) . 'recorded as not opened and the letter beside it has ' . (int) $letter['pages'] . ' pages.';
			}
			remove_filter( 'query', $dies );
			$again = lexbunker_import_folder( $folder );
			return ! is_wp_error( $again ) && $second()['pages'] && empty( $second()['failed'] ) ? true : 'Listed again, the file was not read: ' . wp_json_encode( $again );
		} finally {
			remove_filter( 'query', $dies );
			if ( $case ) {
				lexbunker_forget_case( $case );
			}
		}
	}
);

$check(
	'import-long-scan',
	'Reading a case',
	sprintf( 'A request with a time box reads a scan of %d pages only while the box lasts, keeps the paper, and leaves the other pages for OCR to reach afterwards; a page a person corrected is read again however little time there is', SCORECARD_SCAN_PAGES ),
	static function () {
		$folder = '/cases/scanned';
		$scan   = $folder . '/Long scan.pdf';
		// phpcs:disable WordPress.WP.AlternativeFunctions -- the made-up scan is changed and put back as it was.
		$bytes  = file_get_contents( $scan );
		$listed = lexbunker_list_folder( $folder );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		// Stands in for tesseract, which this WordPress does not have: it takes its time over a page, and keeps the pages it was given.
		$asked = array();
		$words = static fn ( int $page ): string => "Page {$page} of the scan, as OCR reads it.";
		$ocr   = static function ( string $path, int $page ) use ( &$asked, $words ): string {
			$asked[] = $page;
			usleep( SCORECARD_OCR_MS * 1000 );
			return $words( $page );
		};
		try {
			// The letter goes in a request of its own, so the scan is the paper the next request begins with.
			$first = lexbunker_read_folder( $case, PHP_FLOAT_EPSILON, $ocr );
			if ( is_wp_error( $first ) || 1 !== $first['left'] || $asked ) {
				return is_wp_error( $first ) ? $first->get_error_message() : "The first request left {$first['left']} files and gave OCR " . count( $asked ) . ' pages.';
			}
			$second = lexbunker_read_folder( $case, SCORECARD_OCR_BOX, $ocr );
			if ( is_wp_error( $second ) ) {
				return $second->get_error_message();
			}
			$paper = lexbunker_papers_by_file( $case, 'Long scan.pdf' )[0];
			$read  = count( $asked );
			if ( 0 !== $second['left'] || $paper['waiting'] || SCORECARD_SCAN_PAGES !== $paper['pages'] ) {
				return "After the request the folder has {$second['left']} files left, and the scan is " . ( $paper['waiting'] ? 'still' : 'not' ) . " waiting with {$paper['pages']} pages.";
			}
			if ( $read < 1 || $read > SCORECARD_SCAN_PAGES / 2 || range( 1, $read ) !== $asked || $read !== $paper['ocr'] || SCORECARD_SCAN_PAGES - $read !== $paper['unread'] ) {
				return sprintf( 'In a box of %s s, with %d ms to a page, OCR was given pages %s; the paper counts %d read by OCR and %d unread.', SCORECARD_OCR_BOX, SCORECARD_OCR_MS, wp_json_encode( $asked ), $paper['ocr'], $paper['unread'] );
			}
			// What the box left is what the browser, or `wp lexbunker ocr`, is given to read afterwards.
			$left = lexbunker_unread_pages( $case );
			if ( range( $read + 1, SCORECARD_SCAN_PAGES ) !== array_column( $left, 'page' ) ) {
				return 'The pages left for OCR to reach afterwards are ' . wp_json_encode( array_column( $left, 'page' ) ) . '.';
			}
			foreach ( $left as $page ) {
				lexbunker_fill_page( $page['paper'], $page['page'], $words( $page['page'] ) );
			}

			// A person corrects the last page, and then the file changes. With no time at all, that page alone is read again, since only that says whether the correction still stands.
			$typed = 'The last page of the scan, as a person corrected it.';
			$fix   = lexbunker_save_words( $paper['id'], SCORECARD_SCAN_PAGES, $typed );
			if ( is_wp_error( $fix ) ) {
				return $fix->get_error_message();
			}
			file_put_contents( $scan, "\n", FILE_APPEND );
			clearstatcache();
			$asked = array();
			$again = lexbunker_list_folder( $folder );
			$third = is_wp_error( $again ) ? $again : lexbunker_read_folder( $case, PHP_FLOAT_EPSILON, $ocr );
			if ( is_wp_error( $third ) ) {
				return $third->get_error_message();
			}
			$last = lexbunker_page( $paper['id'], SCORECARD_SCAN_PAGES );
			$now  = lexbunker_paper_row( $paper['id'] );
			return array( SCORECARD_SCAN_PAGES ) === $asked && LEXBUNKER_READ_EDITED === $last['source'] && $typed === $last['body'] && SCORECARD_SCAN_PAGES - 1 === $now['unread']
				? true
				: 'With the file changed and no time to read it in, OCR was given pages ' . wp_json_encode( $asked ) . "; the corrected page is \"{$last['source']}\" and {$now['unread']} pages are unread.";
		} finally {
			file_put_contents( $scan, $bytes );
			lexbunker_forget_case( $case );
			// phpcs:enable WordPress.WP.AlternativeFunctions
		}
	}
);

$check(
	'import-set-aside',
	'Reading a case',
	'A file read again that OCR now reads differently on a page a person corrected keeps the new reading there and sets the correction aside, counted on the paper and offered in the words pane, and putting it back makes it the page\'s correction again, over what OCR now reads',
	static function () {
		$folder = '/cases/scanned';
		$scan   = $folder . '/Long scan.pdf';
		// phpcs:disable WordPress.WP.AlternativeFunctions -- the made-up scan is changed and put back as it was.
		$bytes  = file_get_contents( $scan );
		$listed = lexbunker_list_folder( $folder );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		// Stands in for tesseract: a page reads as $said says until the file changes.
		$said = 'as OCR reads it';
		$ocr  = static function ( string $path, int $page ) use ( &$said ): string {
			return "Page {$page} of the scan, {$said}.";
		};
		$read = static function () use ( $case, $ocr ) {
			do {
				$batch = lexbunker_read_folder( $case, SCORECARD_OCR_BOX * SCORECARD_SCAN_PAGES * 10, $ocr );
			} while ( ! is_wp_error( $batch ) && $batch['left'] );
			return $batch;
		};
		try {
			$first = $read();
			if ( is_wp_error( $first ) ) {
				return $first->get_error_message();
			}
			$paper = lexbunker_papers_by_file( $case, 'Long scan.pdf' )[0];
			$typed = 'Page 1 of the scan, as a person corrected it.';
			$fix   = lexbunker_save_words( $paper['id'], 1, $typed );
			if ( is_wp_error( $fix ) ) {
				return $fix->get_error_message();
			}
			// The file changes, and OCR now reads the corrected page otherwise.
			file_put_contents( $scan, "\n", FILE_APPEND );
			clearstatcache();
			$said  = 'as OCR reads the new file';
			$again = lexbunker_list_folder( $folder );
			$again = is_wp_error( $again ) ? $again : $read();
			if ( is_wp_error( $again ) ) {
				return $again->get_error_message();
			}
			$page  = lexbunker_page( $paper['id'], 1 );
			$row   = lexbunker_paper_row( $paper['id'] );
			$pane  = lexbunker_words( $paper['id'] );
			$asked = is_wp_error( $pane ) ? null : ( array_column( $pane['words'], 'aside', 'page' )[1] ?? null );
			if ( LEXBUNKER_READ_OCR !== $page['source'] || 'Page 1 of the scan, as OCR reads the new file.' !== $page['body'] || array( 1 => $typed ) !== lexbunker_set_aside( $paper['id'] ) || 1 !== $row['aside'] || $typed !== $asked ) {
				return "Read again, the corrected page is \"{$page['source']}\": \"{$page['body']}\"; set aside: " . wp_json_encode( lexbunker_set_aside( $paper['id'] ) ) . "; the paper counts {$row['aside']}; the pane offers " . wp_json_encode( $asked ) . '.';
			}
			$back = lexbunker_restore_words( $paper['id'], 1 );
			if ( is_wp_error( $back ) ) {
				return $back->get_error_message();
			}
			$page = lexbunker_page( $paper['id'], 1 );
			// What OCR now reads is kept under the correction, so it can be put back in its turn.
			$page['original'] = lexbunker_given_pages( $paper['id'] )[1]['original'] ?? null;
			return LEXBUNKER_READ_EDITED === $page['source'] && $typed === $page['body'] && 'Page 1 of the scan, as OCR reads the new file.' === $page['original'] && ! lexbunker_set_aside( $paper['id'] ) && 0 === $back['paper']['aside'] && null === $back['page']['aside']
				? true
				: "Put back, the page is \"{$page['source']}\": \"{$page['body']}\" over \"{$page['original']}\", with " . wp_json_encode( lexbunker_set_aside( $paper['id'] ) ) . ' still set aside.';
		} finally {
			file_put_contents( $scan, $bytes );
			lexbunker_forget_case( $case );
			// phpcs:enable WordPress.WP.AlternativeFunctions
		}
	}
);

/**
 * What the stand-in for OCR reads on each made-up stamped scan
 * (bin/lib/generated-case.mjs writes them): the stamp a letter or two off,
 * as OCR reads small print, and then what the picture says. The empty sheet
 * and the cover of print have nothing on them but what their text says.
 */
const SCORECARD_STAMPED_WORDS = array(
	'Stamped order.pdf' => "F1LED: EXAMPLE C0UNTY CLERK 07/01/2031 10:00 AM INDEX NO. 12099000222\nNYSCEF DOC. NO. 12 RECEIVED NYSCEF: 07/01/2031\n\nORDERED that the wombat be returned to the petitioner.",
	'Stamped blank.pdf' => '',
	'Exhibit cover.pdf' => "FILED: EXAMPLE COUNTY CLERK 07/03/2031 10:00 AM\nNYSCEF DOC. NO. 14\nEXHIBIT A",
);

$check(
	'scan-stamped',
	'Reading a case',
	'A scan the court stamped, whose only text is the stamp, is read by OCR: its words are found by search under the stamp as the court set it, which still numbers and dates the paper; where OCR finds nothing more the page is its text and is not read again, and a short page nobody stamped is never shown to OCR',
	static function () use ( $run ) {
		$listed = lexbunker_list_folder( '/cases/stamped' );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case  = $listed['case'];
		$asked = array();
		$ocr   = static function ( string $path, int $page ) use ( &$asked ): string {
			$asked[] = basename( $path );
			return SCORECARD_STAMPED_WORDS[ basename( $path ) ] ?? 'What OCR was not to be asked.';
		};
		$stamp = "FILED: EXAMPLE COUNTY CLERK 07/01/2031 10:00 AM\nINDEX NO. I2099000222\nNYSCEF DOC. NO. 12\nRECEIVED NYSCEF: 07/01/2031";
		try {
			$read = lexbunker_read_folder( $case, 0.0, $ocr );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			sort( $asked );
			// The note has no stamp, so nothing says it is a scan. The cover is shown to OCR only where no program can say it has no picture, as here.
			if ( array( 'Exhibit cover.pdf', 'Stamped blank.pdf', 'Stamped order.pdf' ) !== $asked ) {
				return 'OCR was given ' . wp_json_encode( $asked ) . '.';
			}
			$papers = array_column( lexbunker_papers( $case ), null, 'file' );
			$said   = array();
			foreach ( $papers as $file => $paper ) {
				$page          = lexbunker_page( $paper['id'], 1 );
				$said[ $file ] = array( $paper['number'], $paper['filed'], $page['source'], $paper['unread'], $paper['ocr'], lexbunker_settled_pages( $paper['id'] ) );
			}
			$expect = array(
				'Stamped order.pdf' => array( 12, '2031-07-01', LEXBUNKER_READ_OCR, 0, 1, array() ),
				'Stamped blank.pdf' => array( 13, '2031-07-02', LEXBUNKER_READ_TEXT, 0, 0, array( 1 ) ),
				'Exhibit cover.pdf' => array( 14, '2031-07-03', LEXBUNKER_READ_TEXT, 0, 0, array( 1 ) ),
				'A note.pdf'        => array( null, '', LEXBUNKER_READ_TEXT, 0, 0, array() ),
				// Another program's line over a scan, and print with a small picture: with no program here to say how much of the page a picture covers, neither is shown to OCR (bin/check-native.php tells them apart).
				'Header scan.pdf'      => array( null, '', LEXBUNKER_READ_TEXT, 0, 0, array() ),
				'Letterhead print.pdf' => array( null, '', LEXBUNKER_READ_TEXT, 0, 0, array() ),
			);
			ksort( $said );
			ksort( $expect );
			if ( $expect !== $said ) {
				return 'Read, the folder is ' . wp_json_encode( $said ) . '.';
			}
			// The stamp first, exactly as the court set it, and under it what OCR read beyond it: OCR's own reading of the stamp is not kept.
			$order = lexbunker_page( $papers['Stamped order.pdf']['id'], 1 )['body'];
			if ( ! str_starts_with( $order, 'FILED: EXAMPLE COUNTY CLERK 07/01/2031' ) || ! str_ends_with( $order, "\n\nORDERED that the wombat be returned to the petitioner." ) || str_contains( $order, 'F1LED' ) || 1 !== substr_count( $order, 'RECEIVED NYSCEF' ) ) {
				return 'The stamped scan is kept as ' . wp_json_encode( $order ) . '.';
			}
			$blank = lexbunker_page( $papers['Stamped blank.pdf']['id'], 1 )['body'];
			if ( ! str_starts_with( $blank, 'FILED: EXAMPLE COUNTY CLERK 07/02/2031' ) || str_contains( $blank, 'wombat' ) ) {
				return 'The stamped empty sheet is kept as ' . wp_json_encode( $blank ) . '.';
			}
			$found = $run(
				'lexbunker/search',
				array(
					'case'  => (string) $case,
					'query' => 'wombat',
				)
			);
			if ( array( 'NYSCEF Doc. No. 12 at 1' ) !== array_column( $found['passages'], 'cite' ) ) {
				return 'A search for a word only the picture has found ' . wp_json_encode( array_column( $found['passages'], 'cite' ) ) . '.';
			}

			// Read again by a newer reader, the files the same: what each page was settled as stands, and OCR is asked for nothing.
			$asked = array();
			foreach ( $papers as $paper ) {
				update_post_meta( $paper['id'], '_lexbunker_reader', 'older' );
			}
			$again = lexbunker_list_folder( '/cases/stamped' );
			$again = is_wp_error( $again ) ? $again : lexbunker_read_folder( $case, 0.0, $ocr );
			if ( is_wp_error( $again ) ) {
				return $again->get_error_message();
			}
			$now = lexbunker_page( $papers['Stamped order.pdf']['id'], 1 );
			if ( $asked || count( $papers ) !== $again['changed'] || $order !== $now['body'] || LEXBUNKER_READ_OCR !== $now['source'] || array( 1 ) !== lexbunker_settled_pages( $papers['Stamped blank.pdf']['id'] ) ) {
				return 'Read again with the files the same, ' . $again['changed'] . ' papers were read, OCR was given ' . wp_json_encode( $asked ) . " and the stamped scan is \"{$now['source']}\".";
			}

			// A correction is a person's, and the paper's number and date are still the stamp's.
			$fix = lexbunker_save_words( $papers['Stamped order.pdf']['id'], 1, $stamp . "\n\nORDERED that the wombat be returned to the respondent." );
			$row = is_wp_error( $fix ) ? null : lexbunker_paper_row( $papers['Stamped order.pdf']['id'] );
			return $row && 12 === $row['number'] && '2031-07-01' === $row['filed'] && 1 === $row['edited']
				? true
				: ( is_wp_error( $fix ) ? $fix->get_error_message() : 'Corrected, the stamped scan is ' . wp_json_encode( array( $row['number'], $row['filed'], $row['edited'] ) ) . '.' );
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'scan-stamped-later',
	'Reading a case',
	'A stamped scan there was no time or no reader for waits unread with its stamp, which already numbers and dates it, and is read afterwards the same way by the browser or by wp lexbunker ocr; a page that waited is not turned to text by a second reading',
	static function () use ( $run ) {
		$listed = lexbunker_list_folder( '/cases/stamped' );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		try {
			// This WordPress has no tesseract, so the import has no reader to ask: every stamped page waits.
			$read = lexbunker_read_folder( $case );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			$papers  = array_column( lexbunker_papers( $case ), null, 'file' );
			$waiting = array();
			foreach ( lexbunker_unread_pages( $case ) as $page ) {
				$waiting[] = basename( (string) get_post_meta( $page['paper'], '_lexbunker_path', true ) );
			}
			sort( $waiting );
			$order = $papers['Stamped order.pdf'];
			$first = lexbunker_page( $order['id'], 1 );
			if ( array( 'Exhibit cover.pdf', 'Stamped blank.pdf', 'Stamped order.pdf' ) !== $waiting || 3 !== $read['unread'] ) {
				return 'With no reader, the pages waiting are ' . wp_json_encode( $waiting ) . " and the import counts {$read['unread']} unread.";
			}
			if ( 12 !== $order['number'] || '2031-07-01' !== $order['filed'] || LEXBUNKER_READ_NONE !== $first['source'] || ! str_contains( $first['body'], 'NYSCEF DOC. NO. 12' ) ) {
				return 'Waiting, the stamped scan is ' . wp_json_encode( array( $order['number'], $order['filed'], $first['source'], $first['body'] ) ) . '.';
			}

			// The browser's way: the words it read are sent for the page. The empty sheet's are none, and it is its text from then on.
			$sent  = lexbunker_fill_page( $order['id'], 1, SCORECARD_STAMPED_WORDS['Stamped order.pdf'] );
			$empty = lexbunker_fill_page( $papers['Stamped blank.pdf']['id'], 1, '' );
			if ( is_wp_error( $sent ) || is_wp_error( $empty ) ) {
				return ( is_wp_error( $sent ) ? $sent : $empty )->get_error_message();
			}
			$now   = lexbunker_page( $order['id'], 1 );
			$blank = lexbunker_page( $papers['Stamped blank.pdf']['id'], 1 );
			if ( LEXBUNKER_READ_OCR !== $now['source'] || ! str_starts_with( $now['body'], 'FILED: EXAMPLE COUNTY CLERK 07/01/2031' ) || ! str_ends_with( $now['body'], 'returned to the petitioner.' ) || str_contains( $now['body'], 'F1LED' )
				|| 12 !== $sent['number'] || '2031-07-01' !== $sent['filed'] || 1 !== $sent['ocr'] || 0 !== $sent['unread'] ) {
				return 'Sent its words, the stamped scan is "' . $now['source'] . '": ' . wp_json_encode( $now['body'] ) . ', numbered ' . wp_json_encode( $sent['number'] ) . " and filed {$sent['filed']}.";
			}
			if ( LEXBUNKER_READ_TEXT !== $blank['source'] || 0 !== $empty['unread'] || 0 !== $empty['ocr'] || array( 1 ) !== lexbunker_settled_pages( $papers['Stamped blank.pdf']['id'] ) ) {
				return 'Sent no words, the empty sheet is "' . $blank['source'] . "\" with {$empty['unread']} unread.";
			}
			// A page with the court's own text takes no words from OCR, the sheet now among them.
			$over = lexbunker_fill_page( $papers['Stamped blank.pdf']['id'], 1, 'quokka' );
			if ( ! is_wp_error( $over ) || 'lexbunker_page_has_text' !== $over->get_error_code() ) {
				return 'Words sent for the settled sheet were not refused.';
			}
			// A page OCR read is OCR's however little a second reading finds: only the stamp's lines are carried over.
			$twice = lexbunker_fill_page( $order['id'], 1, 'ORDERED.' );
			$again = lexbunker_page( $order['id'], 1 );
			if ( is_wp_error( $twice ) || LEXBUNKER_READ_OCR !== $again['source'] || ! str_contains( $again['body'], 'NYSCEF DOC. NO. 12' ) || ! str_ends_with( $again['body'], 'ORDERED.' ) || 12 !== $twice['number'] ) {
				return 'Read a second time, the stamped scan is "' . $again['source'] . '": ' . wp_json_encode( $again['body'] ) . '.';
			}

			// The command's way, for the one page still waiting: the cover, which is print. Its reader finds the cover's own words and no more.
			$asked = array();
			$told  = lexbunker_ocr_case(
				$case,
				null,
				static function ( string $path, int $page ) use ( &$asked ): string {
					$asked[] = basename( $path );
					return SCORECARD_STAMPED_WORDS[ basename( $path ) ] ?? '';
				}
			);
			$cover = lexbunker_page( $papers['Exhibit cover.pdf']['id'], 1 );
			if ( is_wp_error( $told ) || array( 'Exhibit cover.pdf' ) !== $asked || array( 1, 1 ) !== array( $told['pages'], $told['read'] ) || LEXBUNKER_READ_TEXT !== $cover['source'] || ! str_ends_with( $cover['body'], 'EXHIBIT A' ) ) {
				return is_wp_error( $told ) ? $told->get_error_message() : 'The command was given ' . wp_json_encode( $asked ) . ', says ' . wp_json_encode( $told ) . ", and the cover is \"{$cover['source']}\".";
			}
			$status = $run( 'lexbunker/case-status', array( 'case' => (string) $case ) );
			return ! lexbunker_unread_pages( $case ) && empty( $status['unread'] ) ? true : 'With every page read, the case still counts ' . wp_json_encode( $status['unread'] ?? null ) . ' unread.';
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'scan-thin',
	'Reading a case',
	'A page is taken for a stamped scan only when the court\'s stamp is next to all the text it has, in either court\'s form and in a county clerk\'s; a line of print beside the stamp, or a short page with no stamp, is the page',
	static function () {
		$ny      = "FILED: EXAMPLE COUNTY CLERK 07/01/2031 10:00 AM\nINDEX NO. I2099000222\nNYSCEF DOC. NO. 12\nRECEIVED NYSCEF: 07/01/2031";
		$federal = "Case 3-31-40125-abc, Doc 12, Filed 03/10/31, Entered 03/10/31 12:00:00,\nDescription: Main Document , Page 1 of 2";
		$thin    = array(
			'no text at all'                           => '',
			'New York\'s stamp alone'                  => $ny,
			'a federal header alone'                   => $federal,
			'a district court\'s header alone'         => 'Case 1:31-cv-01234 Document 5 Filed 03/10/31 Page 1 of 3',
			'the stamp and a cover\'s two words'       => $ny . "\nEXHIBIT A",
			'a county clerk\'s own index line'         => "203107010042 Index #: I2099000222\nNYSCEFDOC. NO. 12\nRECEIVED NYSCEF: 07/01/2031\n1 of 4",
			'the stamp over a ruled page\'s numbers'   => $ny . "\n" . implode( "\n", range( 1, 25 ) ),
		);
		$whole   = array(
			'the stamp and a sentence of the paper' => $ny . "\nORDERED that the motion for temporary custody is granted to the extent set forth herein.",
			'a short page nobody stamped'            => 'Call the clerk.',
			'a line of print with no stamp'          => 'A letter sent with the scan.',
		);
		$wrong   = array_merge( array_keys( array_filter( $thin, static fn ( string $text ): bool => ! lexbunker_is_thin( $text ) ) ), array_keys( array_filter( $whole, 'lexbunker_is_thin' ) ) );
		if ( $wrong ) {
			return 'Told wrongly: ' . implode( '; ', $wrong ) . '.';
		}
		// What OCR adds: its own reading of the stamp is the stamp's, a letter off or not; a speck is nothing; a line of the paper is kept under the stamp.
		$speck = lexbunker_ocr_over( $ny, "F1LED: EXAMPLE C0UNTY CLERK 07/01/2031 10:00 AM INDEX NO. 12099000222\nNYSCEF DOC. NO. 12 RECEIVED NYSCEF: 07/01/2031\n. i\n1 2 3 4 5" );
		$line  = lexbunker_ocr_over( $ny, "NYSCEF DOC. NO. 12 RECEIVED NYSCEF: 07/01/2031\nSO ORDERED.\nJ.S.C." );
		if ( array( $ny, false ) !== $speck || array( $ny . "\n\nSO ORDERED.\nJ.S.C.", true ) !== $line ) {
			return 'Over the stamp, a speck gives ' . wp_json_encode( $speck ) . ' and a line of the paper ' . wp_json_encode( $line ) . '.';
		}
		// The clerk's own form of the stamp still numbers the paper.
		$said = lexbunker_read_stamp( $thin['a county clerk\'s own index line'] );
		return 12 === ( $said['number'] ?? null ) && '2031-07-01' === ( $said['filed'] ?? '' ) ? true : 'The county clerk\'s form of the stamp says ' . wp_json_encode( $said ) . '.';
	}
);

/* ---- Reading a folder a paper at a time, as the file explorer does ---- */

$check(
	'import-steps',
	'Reading a case',
	'A folder is listed whole at once, read a paper at a time with the court\'s list first, and ends as the same folder read in one go',
	static function () use ( $pacer ) {
		if ( is_wp_error( $pacer ) ) {
			return $pacer->get_error_message();
		}
		// What a paper's row says, without what differs between two copies of one folder.
		$said   = static fn ( array $papers ): array => array_map( static fn ( array $paper ): array => array_diff_key( $paper, array( 'id' => 0 ) ), $papers );
		$listed = lexbunker_list_folder( '/cases/steps' );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$first = lexbunker_papers( $listed['case'] );
		if ( 8 !== $listed['total'] || 8 !== $listed['left'] || 8 !== count( $first ) || 8 !== count( array_filter( array_column( $first, 'waiting' ) ) ) ) {
			return "Listing the folder gave {$listed['total']} files with {$listed['left']} to read, and " . count( $first ) . ' papers, ' . count( array_filter( array_column( $first, 'waiting' ) ) ) . ' of them waiting.';
		}
		if ( array( 1, 5, 6, 7, 10, 14, 15, null ) !== array_column( $first, 'number' ) ) {
			return 'Before any file was read the papers were numbered ' . wp_json_encode( array_column( $first, 'number' ) ) . '.';
		}
		// The smallest time box there is: a paper begun is finished, so each step reads one.
		$steps = 0;
		do {
			$step = lexbunker_read_folder( $listed['case'], PHP_FLOAT_EPSILON );
			if ( is_wp_error( $step ) ) {
				return $step->get_error_message();
			}
			++$steps;
			if ( 1 !== count( $step['read'] ) || 8 - $steps !== $step['left'] ) {
				return "Step {$steps} read " . count( $step['read'] ) . " papers and left {$step['left']}.";
			}
			if ( 1 === $steps ) {
				$titled = lexbunker_papers( $listed['case'] );
				if ( ! $step['listed'] || preg_grep( '/^ECF \d+$/', array_column( $titled, 'title' ) ) || 7 !== count( array_filter( array_column( $titled, 'waiting' ) ) ) ) {
					return 'The first file read was ' . ( $step['listed'] ? '' : 'not ' ) . 'the docket sheet; after it the papers were titled ' . wp_json_encode( array_column( $titled, 'title' ) ) . '.';
				}
			}
		} while ( $step['left'] && $steps < 20 );
		if ( 8 !== $steps ) {
			return "The folder took {$steps} steps to read, not 8.";
		}
		$again = lexbunker_import_folder( '/cases/steps' );
		if ( is_wp_error( $again ) || $again['added'] || $again['changed'] ) {
			return is_wp_error( $again ) ? $again->get_error_message() : "Read in one go afterwards, the folder added {$again['added']} and changed {$again['changed']}.";
		}
		$stepped = $said( lexbunker_papers( $listed['case'] ) );
		$whole   = $said( lexbunker_papers( $pacer['case'] ) );
		return $stepped === $whole ? true : 'Read a paper at a time the case is ' . wp_json_encode( $stepped ) . '; read in one go it is ' . wp_json_encode( $whole ) . '.';
	}
);

/* ---- The five tools ---- */

$case = array( 'case' => is_wp_error( $nyscef ) ? '' : (string) $nyscef['case'] );

$check(
	'tool-status',
	'MCP tools',
	'case-status says where the case stands',
	static function () use ( $run, $case ) {
		$status = $run( 'lexbunker/case-status', $case );
		if ( 9 !== $status['papers'] || '2024-07-01' !== $status['last_filed'] ) {
			return 'Got ' . wp_json_encode( array_intersect_key( $status, array_flip( array( 'papers', 'last_filed' ) ) ) ) . '.';
		}
		return 'NYSCEF Doc. No. 9' === ( $status['last_order']['cite'] ?? '' ) ? true : 'The last order came back as ' . wp_json_encode( $status['last_order'] ) . '.';
	}
);

$check(
	'tool-status-cases',
	'MCP tools',
	'case-status with no case named answers with the cases, each with its name and how many papers it has, where the site does not hold exactly one, and fails only for a name no case has',
	static function () use ( $run, $status_none, $status_one ) {
		if ( array( 'cases' => array() ) !== $status_none ) {
			return 'On a site with no case yet it answered ' . wp_json_encode( $status_none ) . '.';
		}
		if ( is_wp_error( $status_one ) || 'Jane Q Roe v. John Q Public' !== ( $status_one['case'] ?? '' ) || isset( $status_one['cases'] ) ) {
			return 'On a site with one case it answered ' . ( is_wp_error( $status_one ) ? $status_one->get_error_message() : substr( wp_json_encode( $status_one ), 0, 200 ) ) . '.';
		}
		$said = $run( 'lexbunker/case-status', array() );
		$held = array_map(
			static fn ( array $held ): array => array(
				'name'   => $held['name'],
				'papers' => $held['papers'],
			),
			lexbunker_cases()
		);
		if ( count( $held ) < 2 || array( 'cases' => $held ) !== $said ) {
			return 'On a site with ' . count( $held ) . ' cases it answered ' . substr( wp_json_encode( $said ), 0, 200 ) . '.';
		}
		$ny = array(
			'name'   => 'Jane Q Roe v. John Q Public',
			'papers' => 11,
		);
		if ( ! in_array( $ny, $said['cases'], true ) ) {
			return 'The New York case is not among ' . wp_json_encode( $said['cases'] ) . '.';
		}
		$wrong = wp_get_ability( 'lexbunker/case-status' )->execute( array( 'case' => 'No Such v. Case' ) );
		return is_wp_error( $wrong ) && 'lexbunker_which_case' === $wrong->get_error_code() ? true : 'A name no case has was answered ' . ( is_wp_error( $wrong ) ? $wrong->get_error_message() : wp_json_encode( $wrong ) ) . '.';
	}
);

$check(
	'tool-status-order',
	'MCP tools',
	'The last order is the court\'s order, never a proposed one or an order to show cause',
	static function () {
		$wrong = array_filter(
			array(
				'DECISION + ORDER ON MOTION' => true,
				'ORDER'                      => true,
				'JUDGMENT OF DIVORCE'        => true,
				'ORDER TO SHOW CAUSE'        => false,
				'ORDER ( PROPOSED )'         => false,
				'PROPOSED ORDER'             => false,
				'AFFIRMATION IN SUPPORT'     => false,
			),
			static fn ( bool $is, string $title ): bool => lexbunker_is_order( $title ) !== $is,
			ARRAY_FILTER_USE_BOTH
		);
		return $wrong ? 'Read wrongly: ' . implode( ', ', array_keys( $wrong ) ) . '.' : true;
	}
);

$check(
	'tool-search',
	'MCP tools',
	'search finds the page and quotes it as written',
	static function () use ( $run, $case ) {
		$found = $run( 'lexbunker/search', $case + array( 'query' => 'temporary custody granted' ) );
		$cites = array_column( $found['passages'], 'cite' );
		if ( ! in_array( 'NYSCEF Doc. No. 5 at 1', $cites, true ) ) {
			return 'Expected NYSCEF Doc. No. 5 at 1; found ' . ( $cites ? implode( ', ', $cites ) : 'nothing' ) . '.';
		}
		return false !== strpos( $found['passages'][ array_search( 'NYSCEF Doc. No. 5 at 1', $cites, true ) ]['passage'], 'ORDERED that the motion for temporary custody is granted' ) ? true : 'The passage is not the words on the page.';
	}
);

$check(
	'tool-document',
	'MCP tools',
	'document returns one page word for word',
	static function () use ( $run, $case ) {
		$page = $run( 'lexbunker/document', $case + array( 'number' => 5 ) );
		return false !== strpos( $page['text'], 'ORDERED that the motion' ) && 'NYSCEF Doc. No. 5 at 1' === $page['cite'] ? true : 'Got ' . wp_json_encode( $page ) . '.';
	}
);

$check(
	'tool-document-file',
	'MCP tools',
	'document reads a paper the court gave no number by its file\'s name, as search cites it, and says so when the name is not there or no paper is named',
	static function () use ( $run, $case ) {
		$page = $run( 'lexbunker/document', $case + array( 'file' => 'notes.pdf' ) );
		$bare = $run( 'lexbunker/document', $case + array( 'file' => 'Notes' ) );
		if ( 'notes.pdf at 1' !== $page['cite'] || '' === $page['text'] || $bare['text'] !== $page['text'] ) {
			return 'Got ' . wp_json_encode( array( $page['cite'], $bare['cite'], strlen( $page['text'] ) ) ) . '.';
		}
		$ability = wp_get_ability( 'lexbunker/document' );
		$absent  = $ability->execute( $case + array( 'file' => 'not-in-the-folder.pdf' ) );
		$unnamed = $ability->execute( $case );
		if ( ! is_wp_error( $absent ) || ! is_wp_error( $unnamed ) ) {
			return 'A file that is not there, or no paper named at all, was answered.';
		}
		return 'lexbunker_which_paper' === $unnamed->get_error_code() ? true : 'With no paper named it said: ' . $unnamed->get_error_message();
	}
);

$check(
	'tool-attachment',
	'MCP tools',
	'The tools find an attachment by its number as the court writes it, 5-1, and quote, cite and date it as a paper of its own; a whole number still finds the entry',
	static function () use ( $run ) {
		$read = lexbunker_import_folder( '/cases/saved' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$saved = array( 'case' => (string) $read['case'] );
		try {
			$part  = $run( 'lexbunker/document', $saved + array( 'number' => '5-1' ) );
			$entry = $run( 'lexbunker/document', $saved + array( 'number' => 5 ) );
			$typed = $run( 'lexbunker/document', $saved + array( 'number' => '5' ) );
			if ( 'ECF No. 5-1 at 1' !== $part['cite'] || ! str_contains( $part['text'], 'EXHIBIT A' ) || 'ECF No. 5 at 1' !== $entry['cite'] || ! str_contains( $entry['text'], 'MOTION TO EXTEND THE AUTOMATIC STAY' ) || $typed !== $entry ) {
				return 'Asked for 5-1, 5 and "5", the document tool gave ' . wp_json_encode( array( $part['cite'], $entry['cite'], $typed['cite'] ) ) . '.';
			}
			$none = wp_get_ability( 'lexbunker/document' )->execute( $saved + array( 'number' => '5-3' ) );
			if ( ! is_wp_error( $none ) || ! str_contains( $none->get_error_message(), 'No paper numbered 5-3' ) ) {
				return 'An attachment the folder does not hold was answered: ' . wp_json_encode( is_wp_error( $none ) ? $none->get_error_message() : $none ) . '.';
			}
			// Its number is on its page, in the header, and in its title until a docket sheet gives it another: a search for the number finds both.
			$found = $run( 'lexbunker/search', $saved + array( 'query' => '5-1' ) );
			if ( array( 'ECF No. 5-1 at 1' ) !== array_column( $found['passages'], 'cite' ) || array( 'ECF No. 5-1' ) !== array_column( $found['titles'], 'cite' ) ) {
				return 'A search for 5-1 found the pages ' . wp_json_encode( array_column( $found['passages'], 'cite' ) ) . ' and the titles ' . wp_json_encode( array_column( $found['titles'], 'cite' ) ) . '.';
			}
			$cited = $run(
				'lexbunker/cite',
				$saved + array(
					'numbers' => array( '5-1', 5, '12-10', '5-3' ),
					'page'    => 1,
				)
			);
			if ( array( 'ECF No. 5-1 at 1', 'ECF No. 5 at 1', 'ECF No. 12-10 at 1', '' ) !== array_column( $cited['cites'], 'cite' ) || ! str_contains( $cited['cites'][3]['error'] ?? '', 'No paper numbered 5-3' ) ) {
				return 'The cite tool gave ' . wp_json_encode( $cited['cites'] ) . '.';
			}
			// Oldest first, and within a day an attachment after its entry, the tenth after the second.
			$days = array_column( $run( 'lexbunker/timeline', $saved )['rows'], 'number' );
			if ( array( 1, '1-1', 5, '5-1', 12, '12-2', '12-10', 20, 34 ) !== $days ) {
				return 'The timeline lists ' . wp_json_encode( $days ) . '.';
			}
			// Only an entry's own document stands for the entry: 8-1 is in the folder and 8 is missing.
			$missing = $run( 'lexbunker/case-status', $saved )['missing_numbers'];
			return array_values( array_diff( range( 1, 34 ), array( 1, 5, 9, 12, 20, 34 ) ) ) === $missing ? true : 'The missing numbers are ' . wp_json_encode( $missing ) . '.';
		} finally {
			lexbunker_forget_case( $read['case'] );
		}
	}
);

$check(
	'tool-timeline',
	'MCP tools',
	'timeline lists a span of days, oldest first',
	static function () use ( $run, $case ) {
		$all  = $run( 'lexbunker/timeline', $case );
		$span = $run(
			'lexbunker/timeline',
			$case + array(
				'from' => '2024-06-01',
				'to'   => '2024-06-30',
			)
		);
		if ( array_column( $all['rows'], 'number' ) !== range( 1, 9 ) ) {
			return 'The whole case came back as ' . implode( ', ', array_column( $all['rows'], 'number' ) ) . '.';
		}
		return array_column( $span['rows'], 'number' ) === array( 6, 7, 8 ) ? true : 'June 2024 came back as ' . implode( ', ', array_column( $span['rows'], 'number' ) ) . '.';
	}
);

$check(
	'tool-cite',
	'MCP tools',
	'cite writes the citation the way each court does',
	static function () use ( $run, $case, $pacer ) {
		$ny  = $run(
			'lexbunker/cite',
			$case + array(
				'numbers' => array( 5 ),
				'page'    => 2,
			)
		);
		$fed = $run(
			'lexbunker/cite',
			array(
				'case'    => (string) $pacer['case'],
				'numbers' => array( 5 ),
			)
		);
		$got = array( $ny['cites'][0]['cite'], $fed['cites'][0]['cite'] );
		return array( 'NYSCEF Doc. No. 5 at 2', 'ECF No. 5' ) === $got ? true : 'Got ' . implode( ' and ', $got ) . '.';
	}
);

/* ---- A case that was heard: a court reporter's transcripts ---- */

// The made-up case with two transcripts in it, read here and removed from the record again once its checks have run, so that the screen never lists it.
$heard = lexbunker_import_folder( '/cases/hearings' );
/** The transcript the reporter sent of the day of trial, which the court gave no number. */
const SCORECARD_TRIAL = 'Trial volume 2.pdf';

$check(
	'transcript-import',
	'Reading a case',
	'A court reporter\'s transcript is known when its folder is read, and keeps the day of the hearing its cover gives; an affirmation typed on numbered paper and a reporter\'s order form are not taken for one',
	static function () use ( $heard ) {
		if ( is_wp_error( $heard ) ) {
			return $heard->get_error_message();
		}
		$said = array();
		foreach ( lexbunker_papers( $heard['case'] ) as $paper ) {
			$said[ $paper['number'] ?? $paper['file'] ] = array( $paper['kind'], $paper['hearing'] );
		}
		$expect = array(
			1                        => array( '', '' ),
			2                        => array( '', '' ),
			// Filed on NYSCEF weeks after the argument: the day kept is the cover's, not the stamp's.
			3                        => array( LEXBUNKER_KIND_TRANSCRIPT, '2031-03-10' ),
			// An affirmation on numbered paper that speaks of the transcript, the reporter and the day.
			4                        => array( '', '' ),
			// The reporter's order form: a cover's words and no numbered line.
			'Transcript request.pdf' => array( '', '' ),
			SCORECARD_TRIAL          => array( LEXBUNKER_KIND_TRANSCRIPT, '2031-05-12' ),
		);
		if ( $expect !== $said ) {
			return 'Each paper\'s kind and hearing came back as ' . wp_json_encode( $said ) . '.';
		}
		$filed = lexbunker_paper_by_number( $heard['case'], 3 );
		$plain = lexbunker_paper_by_number( $heard['case'], 4 );
		if ( '2031-04-01' !== $filed['filed'] || 4 !== $filed['pages'] ) {
			return "The filed transcript has {$filed['pages']} pages and is filed \"{$filed['filed']}\".";
		}
		if ( metadata_exists( 'post', $plain['id'], '_lexbunker_kind' ) || metadata_exists( 'post', $plain['id'], '_lexbunker_hearing' ) ) {
			return 'A paper that is not a transcript keeps a kind or a hearing.';
		}
		$registered = get_registered_meta_keys( 'post', LEXBUNKER_PAPER );
		return isset( $registered['_lexbunker_kind'], $registered['_lexbunker_hearing'] ) ? true : 'The kind and the hearing are not registered as a paper\'s meta.';
	}
);

$check(
	'transcript-told',
	'Reading a case',
	'A transcript is told by its numbered lines together with a reporter\'s cover or certificate, never by one alone; its hearing is the one day a cover naming the judge gives, and a deposition has none',
	static function () {
		$numbered = static fn ( array $said ): string => implode( "\n", array_map( static fn ( int $n ): string => rtrim( sprintf( '%2d   %s', $n, $said[ $n ] ?? '' ) ), range( 1, LEXBUNKER_TRANSCRIPT_LINES ) ) );
		$cover    = "FILED: EXAMPLE COUNTY CLERK 04/01/2031 10:00 AM          INDEX NO. I2099000123\nNYSCEF DOC. NO. 12          RECEIVED NYSCEF: 04/01/2031\nSUPREME COURT OF THE STATE OF NEW YORK\nJANE Q. ROE v. JOHN Q. PUBLIC\nExample County Courthouse\nMarch 10, 2031\nB E F O R E :\nHON. PAT EXAMPLE\nSupreme Court Justice\nR E P O R T E D   B Y :\nROBIN Q. SCRIBE, CSR";
		$colloquy = $numbered(
			array(
				1 => 'THE COURT:   Good morning.',
				2 => 'MR. DOE:   Good morning, Your Honor.',
			)
		);
		$closing  = $numbered(
			array(
				1 => 'THE COURT:   We are adjourned.',
				4 => 'C E R T I F I C A T E',
				6 => 'I, Robin Q. Scribe, do hereby certify that the foregoing is a true',
				7 => 'and accurate transcript of my stenographic notes.',
			)
		);
		$served   = $numbered(
			array(
				1 => 'CERTIFICATE OF SERVICE',
				2 => 'I certify that a true and correct copy of the transcript of the',
				3 => 'hearing was served on counsel of record.',
			)
		);
		$taken    = "JANE Q. ROE v. JOHN Q. PUBLIC\nDEPOSITION OF JOHN Q. PUBLIC\ntaken at the offices of Doe Law PLLC on March 10, 2031,\nbefore Robin Q. Scribe, a Notary Public.";
		$told     = array(
			'a cover and numbered pages'                   => array( true, array( $cover, $colloquy, $colloquy ) ),
			'no cover, and the certificate at the end'     => array( true, array( 'EXCERPT', $colloquy, $closing ) ),
			'a certificate with a word index after it'     => array( true, array( 'EXCERPT', $colloquy, $closing, "WORD INDEX\nadjourned 3:1" ) ),
			'a deposition, by its certificate'             => array( true, array( $taken, $colloquy, $closing ) ),
			'numbered pages and nothing a reporter says'   => array( false, array( 'AFFIRMATION', $colloquy, $colloquy ) ),
			'a cover over pages that are not numbered'     => array( false, array( $cover, 'Payment is due on delivery.', 'Thank you.' ) ),
			'numbered pages that end in a certificate of service' => array( false, array( 'NOTICE OF MOTION', $colloquy, $served ) ),
			'a cover and one numbered page among several'  => array( false, array( $cover, $colloquy, 'EXHIBIT A', 'EXHIBIT B', 'EXHIBIT C' ) ),
			'one page'                                     => array( false, array( $cover . "\n" . $colloquy ) ),
		);
		foreach ( $told as $what => list( $is, $pages ) ) {
			if ( lexbunker_is_transcript( $pages ) !== $is ) {
				return ucfirst( $what ) . ( $is ? ' was not taken for a transcript.' : ' was taken for a transcript.' );
			}
		}
		$days = array(
			'2031-03-10' => $cover,
			// Two days on a cover: neither is taken.
			''           => $cover . "\nMarch 11, 2031",
		);
		foreach ( $days as $day => $text ) {
			if ( lexbunker_transcript_hearing( $text ) !== $day ) {
				return 'A cover that should give "' . $day . '" gave "' . lexbunker_transcript_hearing( $text ) . '".';
			}
		}
		if ( '' !== lexbunker_transcript_hearing( $taken ) ) {
			return 'A deposition, which no judge sat for, was given a hearing on ' . lexbunker_transcript_hearing( $taken ) . '.';
		}
		$written = lexbunker_written_days( 'Mar. 10th, 2031; the 11th day of March, 2031; 3/12/2031; February 30, 2031; Index No. 12345/2031' );
		return array( '2031-03-10', '2031-03-11', '2031-03-12' ) === $written ? true : 'The days written came back as ' . wp_json_encode( $written ) . '.';
	}
);

$check(
	'transcript-reader',
	'Reading a case',
	'A transcript read before the reader knew one is read again once, and is then known',
	static function () use ( $heard ) {
		if ( is_wp_error( $heard ) ) {
			return $heard->get_error_message();
		}
		$trial = lexbunker_papers_by_file( $heard['case'], SCORECARD_TRIAL )[0] ?? null;
		if ( ! $trial ) {
			return 'The reporter\'s copy of the trial is not in the case.';
		}
		// The paper as the reader before this one left it: an ordinary paper, with nothing kept of what it is.
		update_post_meta( $trial['id'], '_lexbunker_reader', '2' );
		delete_post_meta( $trial['id'], '_lexbunker_kind' );
		delete_post_meta( $trial['id'], '_lexbunker_hearing' );
		$again = lexbunker_import_folder( '/cases/hearings' );
		$after = lexbunker_import_folder( '/cases/hearings' );
		if ( is_wp_error( $again ) || is_wp_error( $after ) ) {
			return 'The folder could not be read again.';
		}
		$now = lexbunker_paper_row( $trial['id'] );
		if ( 1 !== $again['changed'] || 0 !== $again['added'] || 0 !== $after['changed'] ) {
			return "Read again, {$again['changed']} files changed and {$again['added']} were added, and {$after['changed']} changed after that.";
		}
		return array( LEXBUNKER_KIND_TRANSCRIPT, '2031-05-12' ) === array( $now['kind'], $now['hearing'] ) ? true : "Read again it is \"{$now['kind']}\", heard \"{$now['hearing']}\".";
	}
);

$check(
	'tool-timeline-hearing',
	'MCP tools',
	'timeline lists a hearing on the day its transcript\'s cover gives, apart from the day the transcript was filed, and names each row a filing or a hearing',
	static function () use ( $run, $heard ) {
		if ( is_wp_error( $heard ) ) {
			return $heard->get_error_message();
		}
		$case = array( 'case' => (string) $heard['case'] );
		$said = static fn ( array $found ): array => array_map( static fn ( array $row ): array => array( $row['date'], $row['event'], $row['cite'] ), $found['rows'] );
		$all  = $said( $run( 'lexbunker/timeline', $case ) );
		// Paper 3 is the transcript of the argument, heard on 10 March and filed on 1 April; the reporter's copy of the trial was never filed. Paper 4 and the order form speak of both days and are not transcripts.
		$expect = array(
			array( '2031-02-03', 'filing', 'NYSCEF Doc. No. 1' ),
			array( '2031-03-03', 'filing', 'NYSCEF Doc. No. 2' ),
			array( '2031-03-10', 'hearing', 'NYSCEF Doc. No. 3' ),
			array( '2031-04-01', 'filing', 'NYSCEF Doc. No. 3' ),
			array( '2031-04-15', 'filing', 'NYSCEF Doc. No. 4' ),
			array( '2031-05-12', 'hearing', SCORECARD_TRIAL ),
		);
		if ( $expect !== $all ) {
			return 'The whole case came back as ' . wp_json_encode( $all ) . '.';
		}
		$march = $said(
			$run(
				'lexbunker/timeline',
				$case + array(
					'from' => '2031-03-04',
					'to'   => '2031-03-31',
				)
			)
		);
		if ( array( $expect[2] ) !== $march ) {
			return 'March after the motion was filed came back as ' . wp_json_encode( $march ) . '.';
		}
		$row = $run( 'lexbunker/timeline', $case )['rows'][5];
		return array( 'date', 'event', 'dated', 'cite', 'number', 'title', 'filed', 'motion', 'pages', 'paper_kind', 'kind_source' ) === array_keys( $row ) && null === $row['number'] && '' === $row['filed'] && 5 === $row['pages'] ? true : 'The trial\'s row is ' . wp_json_encode( $row ) . '.';
	}
);

$check(
	'transcript-bound',
	'Reading a case',
	'Several transcripts bound as one PDF are given no day of hearing, since the first cover\'s day is not the day of the rest; one transcript whose later page repeats its own cover keeps its day',
	static function () {
		$cover = static fn ( string $day ): string => "SUPREME COURT OF THE STATE OF NEW YORK\nCOUNTY OF EXAMPLE\n\nROE v. DOE\n\n{$day}\n\nB E F O R E :   HON. A. B. EXAMPLE, Justice\n\nREPORTED BY:   C. D. SAMPLE, Official Court Reporter\n";
		$page  = implode( "\n", array_map( static fn ( int $n ): string => sprintf( '%2d   The witness answered question %d.', $n, $n ), range( 1, LEXBUNKER_TRANSCRIPT_LINES ) ) );
		$one   = array( $cover( 'March 10, 2031' ), $page, $page );
		$bound = array_merge( $one, array( $cover( 'May 12, 2031' ), $page, $page ) );
		$twice = array_merge( $one, array( $cover( 'March 10, 2031' ), $page ) );
		$said  = array( lexbunker_transcript_hearing_of( $one ), lexbunker_transcript_hearing_of( $bound ), lexbunker_transcript_hearing_of( $twice ), lexbunker_is_transcript( $bound ) );
		return array( '2031-03-10', '', '2031-03-10', true ) === $said ? true : 'One transcript, two bound as one, one with its cover twice, and whether the bound one is a transcript came back as ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'transcript-running-head',
	'Reading a case',
	'A transcript page whose own number ends its running head, set apart from the caption, is cited by that number; a head whose last word is a number among its words gives none',
	static function () {
		$lines = implode( "\n", array_map( static fn ( int $n ): string => sprintf( ' %2d   The witness answered question %d.', $n, $n ), range( 1, LEXBUNKER_TRANSCRIPT_LINES ) ) );
		$apart = lexbunker_transcript_page( "                  ROE v. DOE                         47\n" . $lines );
		$bare  = lexbunker_transcript_page( "                              47\n" . $lines );
		$among = lexbunker_transcript_page( "                  ROE v. DOE - Part 47\n" . $lines );
		$said  = array( $apart['page'] ?? 'unread', $bare['page'] ?? 'unread', null === $among ? 'unread' : $among['page'] );
		return array( 47, 47, null ) === $said ? true : 'A number set apart from its head, a number alone, and a number among the head\'s words came back as ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'timeline-hearing-once',
	'MCP tools',
	'A hearing whose transcript is in the folder more than once, as the reporter\'s copy, the filed one and an excerpt put in as an exhibit, is one hearing: the fullest paper first, the others after it',
	static function () {
		$paper = static fn ( string $file, ?int $number, int $pages, string $hearing ): array => compact( 'file', 'number', 'pages', 'hearing' );
		$held  = lexbunker_hearings(
			array(
				$paper( 'exhibit.pdf', 9, 3, '2031-03-10' ),
				$paper( 'reporter-copy.pdf', null, 40, '2031-03-10' ),
				$paper( 'filed.pdf', 12, 40, '2031-03-10' ),
				$paper( 'trial.pdf', null, 88, '2031-05-12' ),
				$paper( 'bound.pdf', null, 200, '' ),
				$paper( 'earlier.pdf', 2, 10, '2031-01-05' ),
			)
		);
		$said  = array_map( static fn ( array $papers ): array => array_column( $papers, 'file' ), $held );
		$want  = array(
			'2031-01-05' => array( 'earlier.pdf' ),
			'2031-03-10' => array( 'filed.pdf', 'reporter-copy.pdf', 'exhibit.pdf' ),
			'2031-05-12' => array( 'trial.pdf' ),
		);
		return $want === $said ? true : 'The hearings came back as ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'tool-hearing-by-day',
	'MCP tools',
	'A transcript is found by the day of its hearing: the timeline for that day gives the paper, document opens it by the number or the file\'s name the row cites, and each of the two tools says so of itself',
	static function () use ( $run, $heard ) {
		if ( is_wp_error( $heard ) ) {
			return $heard->get_error_message();
		}
		$case = array( 'case' => (string) $heard['case'] );
		$on   = static fn ( string $day ): array => $run(
			'lexbunker/timeline',
			$case + array(
				'from' => $day,
				'to'   => $day,
			)
		)['rows'];
		// The day of trial. The reporter's copy has no number and its name gives no day: the row cites the file.
		$trial = $on( '2031-05-12' );
		if ( 1 !== count( $trial ) || 'hearing' !== $trial[0]['event'] || null !== $trial[0]['number'] || SCORECARD_TRIAL !== $trial[0]['cite'] ) {
			return 'The day of the trial came back as ' . wp_json_encode( $trial ) . '.';
		}
		$cover = $run( 'lexbunker/document', $case + array( 'file' => $trial[0]['cite'] ) );
		if ( 5 !== $cover['pages'] || false === strpos( $cover['text'], 'TRIAL - VOLUME 2' ) || false === strpos( $cover['text'], 'May 12, 2031' ) ) {
			return 'Opened by the file its row cites, the trial\'s transcript read: ' . substr( wp_json_encode( $cover ), 0, 200 );
		}
		// The day the motion was argued. That transcript was filed: the row cites its number.
		$argued = $on( '2031-03-10' );
		if ( 1 !== count( $argued ) || 'hearing' !== $argued[0]['event'] || 3 !== $argued[0]['number'] ) {
			return 'The day of the argument came back as ' . wp_json_encode( $argued ) . '.';
		}
		$first = $run( 'lexbunker/document', $case + array( 'number' => $argued[0]['number'] ) );
		if ( false === strpos( $first['text'], 'March 10, 2031' ) || false === strpos( $first['text'], 'HON. PAT EXAMPLE' ) ) {
			return 'Opened by the number its row cites, the argument\'s transcript read: ' . substr( wp_json_encode( $first ), 0, 200 );
		}
		if ( array() !== $on( '2031-03-11' ) ) {
			return 'A day nothing was heard or filed on came back as ' . wp_json_encode( $on( '2031-03-11' ) ) . '.';
		}
		// What an agent is told is all it knows: the way from a day to a transcript is in the two tools' own words.
		$told = array(
			'timeline' => 'To find the transcript of a hearing, ask for its day',
			'document' => 'The transcript of a hearing is found by its day with the timeline tool',
		);
		foreach ( $told as $tool => $says ) {
			if ( false === strpos( wp_get_ability( "lexbunker/{$tool}" )->get_description(), $says ) ) {
				return "The {$tool} tool does not say how a transcript is found by its day.";
			}
		}
		return true;
	}
);

$check(
	'tool-transcript-lines',
	'MCP tools',
	'A passage of a transcript is cited by the page the reporter printed and its lines, by document, search and cite, where the page\'s words keep each line with its number; where they do not, or the line asked for is not on the page, the citation stays the one to the PDF\'s page and no line is guessed',
	static function () use ( $run, $heard ) {
		global $wpdb;
		if ( is_wp_error( $heard ) ) {
			return $heard->get_error_message();
		}
		$case  = array( 'case' => (string) $heard['case'] );
		$trial = lexbunker_papers_by_file( $heard['case'], SCORECARD_TRIAL )[0] ?? null;
		if ( ! $trial ) {
			return 'The reporter\'s copy of the trial is not in the case.';
		}
		$open = static fn ( int $page ): array => $run(
			'lexbunker/document',
			$case + array(
				'file' => SCORECARD_TRIAL,
				'page' => $page,
			)
		);
		$cite = static fn ( array $more ): array => $run( 'lexbunker/cite', $case + array( 'file' => SCORECARD_TRIAL ) + $more )['cites'][0];
		// The second page of the PDF is the reporter's page 101.
		$as_read = lexbunker_page( $trial['id'], 2 );
		// The page as it is laid out: its number, its heading, then each line behind its number.
		$said = array(
			1  => 'Q.     Mr. Sample, when did the first shipment arrive?',
			2  => 'A.     In the first week of June.',
			3  => 'Q.     Did you inspect the widgets that day?',
			4  => 'A.     I opened two crates. Both held widgets with cracked housings.',
			7  => 'Q.     Did you sign the delivery receipt?',
			8  => 'A.     I did, before the crates were opened.',
			11 => 'THE COURT:     Overruled. The answer stands.',
		);
		$laid = str_repeat( ' ', 60 ) . "101\n     S. SAMPLE - DIRECT - MS. POE\n";
		for ( $n = 1; $n <= LEXBUNKER_TRANSCRIPT_LINES; $n++ ) {
			$laid .= "\n" . str_pad( (string) $n, 3, ' ', STR_PAD_LEFT ) . ( isset( $said[ $n ] ) ? '   ' . $said[ $n ] : '' ) . "\n";
		}
		$put = static fn ( string $body ) => $wpdb->update( // phpcs:ignore
			lexbunker_pages_table(),
			array( 'body' => $body ),
			array(
				'paper_id' => $trial['id'],
				'page'     => 2,
			)
		);
		// The page as a reader that loses the layout gives it: the words first and the numbers after, apart from their lines. Nothing says which words are on which line.
		$put( "101\nS. SAMPLE - DIRECT - MS. POE\n" . implode( "\n", $said ) . "\n" . implode( "\n", range( 1, LEXBUNKER_TRANSCRIPT_LINES ) ) );
		$plain  = $open( 2 );
		$pinned = $cite(
			array(
				'page' => 2,
				'line' => 7,
			)
		);
		if ( isset( $plain['transcript'] ) || isset( $pinned['transcript'] ) || SCORECARD_TRIAL . ' at 2' !== $plain['cite'] || SCORECARD_TRIAL . ' at 2' !== $pinned['cite'] ) {
			$put( (string) $as_read['body'] );
			return 'Read without its layout, the page was cited as ' . wp_json_encode( array( $plain['cite'], $plain['transcript'] ?? null, $pinned ) ) . '.';
		}
		$put( $laid );
		$page  = $open( 2 );
		$found = $run( 'lexbunker/search', $case + array( 'query' => 'cracked' ) )['passages'];
		$found = array_values( array_filter( $found, static fn ( array $hit ): bool => $hit['paper'] === $trial['id'] && 2 === $hit['page'] ) );
		$lines = $cite(
			array(
				'page'      => 2,
				'line'      => 7,
				'last_line' => 8,
			)
		);
		$one   = $cite(
			array(
				'page' => 2,
				'line' => 4,
			)
		);
		$past  = $cite(
			array(
				'page' => 2,
				'line' => 26,
			)
		);
		$cover = $open( 1 );
		$put( (string) $as_read['body'] );
		$whole = array(
			'page'  => 101,
			'lines' => 25,
			'cite'  => 'Tr. 101:1-25',
		);
		if ( $whole !== ( $page['transcript'] ?? null ) || SCORECARD_TRIAL . ' at 2' !== $page['cite'] ) {
			return 'document gave the page as ' . wp_json_encode( array( $page['cite'], $page['transcript'] ?? null ) ) . '.';
		}
		if ( 1 !== count( $found ) || 'Tr. 101:4' !== ( $found[0]['transcript']['cite'] ?? '' ) || SCORECARD_TRIAL . ' at 2' !== $found[0]['cite'] ) {
			return 'search cited the line as ' . wp_json_encode( $found ) . '.';
		}
		if ( 'Tr. 101:7-8' !== ( $lines['transcript']['cite'] ?? '' ) || 'Tr. 101:4' !== ( $one['transcript']['cite'] ?? '' ) || SCORECARD_TRIAL . ' at 2' !== $lines['cite'] ) {
			return 'cite gave ' . wp_json_encode( array( $lines, $one ) ) . '.';
		}
		if ( isset( $past['transcript'] ) || isset( $cover['transcript'] ) ) {
			return 'A line the page does not have, or a cover with no numbered lines, was cited by line: ' . wp_json_encode( array( $past, $cover['transcript'] ?? null ) ) . '.';
		}
		// A paper that is not a transcript is cited as before, whatever line is asked for.
		$paper = $run(
			'lexbunker/cite',
			$case + array(
				'numbers' => array( 2 ),
				'page'    => 1,
				'line'    => 3,
			)
		)['cites'][0];
		return array( 'cite', 'title', 'filed' ) === array_keys( $paper ) && 'NYSCEF Doc. No. 2 at 1' === $paper['cite'] ? true : 'A notice of motion was cited as ' . wp_json_encode( $paper ) . '.';
	}
);

$check(
	'transcript-scan',
	'Reading a case',
	'A scanned transcript is known once OCR has read enough of its pages, and dated once its cover is read',
	static function () use ( $heard ) {
		global $wpdb;
		if ( is_wp_error( $heard ) ) {
			return $heard->get_error_message();
		}
		$trial = lexbunker_papers_by_file( $heard['case'], SCORECARD_TRIAL )[0] ?? null;
		if ( ! $trial ) {
			return 'The reporter\'s copy of the trial is not in the case.';
		}
		// The paper as it would stand were it a scan nothing had read: every page without words, and nothing kept of what it is.
		$words = lexbunker_page_bodies( $trial['id'] );
		$wpdb->update( // phpcs:ignore
			lexbunker_pages_table(),
			array(
				'source' => LEXBUNKER_READ_NONE,
				'body'   => '',
			),
			array( 'paper_id' => $trial['id'] )
		);
		lexbunker_keep_transcript( $trial['id'], lexbunker_page_bodies( $trial['id'] ) );
		$seen = array( lexbunker_paper_row( $trial['id'] )['kind'] );
		// OCR reads the pages from the back, as it might, the cover last.
		foreach ( array_reverse( array_keys( $words ), true ) as $at ) {
			$filled = lexbunker_fill_page( $trial['id'], $at + 1, $words[ $at ] );
			if ( is_wp_error( $filled ) ) {
				return $filled->get_error_message();
			}
			$seen[] = $filled['kind'] . ( '' === $filled['hearing'] ? '' : ' ' . $filled['hearing'] );
		}
		// Before any page is read, then after each of five: the word index, the three set in numbered lines (the certificate is on the first of them read), and the cover. Two numbered pages are half of the four after the cover, and the day arrives with the cover.
		$expect = array( '', '', '', LEXBUNKER_KIND_TRANSCRIPT, LEXBUNKER_KIND_TRANSCRIPT, LEXBUNKER_KIND_TRANSCRIPT . ' 2031-05-12' );
		return $expect === $seen ? true : 'As its pages were read it was known as ' . wp_json_encode( $seen ) . '.';
	}
);

if ( ! is_wp_error( $heard ) ) {
	lexbunker_forget_case( $heard['case'] );
}

/* ---- Transcripts saved loose, named by the day ---- */

// The made-up case whose reporter's transcripts sit in a subfolder, one of them with its text laid down twice; removed from the record again once its checks have run.
$loose = lexbunker_import_folder( '/cases/loose' );
/** The reporter's copy of the hearing of 9 June, in the subfolder, its text laid down twice. The court filed the same hearing as document 2. */
const SCORECARD_DOUBLED = '2031-06-09.pdf';
/** The conference of 2 June, in the subfolder, whose cover writes no day. */
const SCORECARD_NAMED = '06-02-2031 conference.pdf';

$check(
	'transcript-loose',
	'Reading a case',
	'A reporter\'s transcript saved loose in a subfolder is known, its doubled text layer is read once and by line, and a cover that writes no day leaves the day its file is named for, marked as the name\'s',
	static function () use ( $loose ) {
		if ( is_wp_error( $loose ) ) {
			return $loose->get_error_message();
		}
		$said = array();
		foreach ( lexbunker_papers( $loose['case'] ) as $paper ) {
			$said[ $paper['number'] ?? $paper['file'] ] = array( $paper['kind'], $paper['hearing'], $paper['dated'] );
		}
		$expect = array(
			1                 => array( '', '', '' ),
			2                 => array( LEXBUNKER_KIND_TRANSCRIPT, '2031-06-09', 'cover' ),
			SCORECARD_NAMED   => array( LEXBUNKER_KIND_TRANSCRIPT, '2031-06-02', 'name' ),
			SCORECARD_DOUBLED => array( LEXBUNKER_KIND_TRANSCRIPT, '2031-06-09', 'cover' ),
		);
		ksort( $said );
		ksort( $expect );
		if ( $expect !== $said ) {
			return 'Each paper\'s kind, hearing and where its day was read came back as ' . wp_json_encode( $said ) . '.';
		}
		$doubled = lexbunker_papers_by_file( $loose['case'], SCORECARD_DOUBLED )[0];
		$page    = (string) lexbunker_page( $doubled['id'], 2 )['body'];
		$lines   = lexbunker_transcript_page( $page );
		if ( ! str_contains( $page, 'The legal bills were paid in full' ) || str_contains( $page, 'legal legal' ) || 2 !== ( $lines['page'] ?? null ) ) {
			return 'The doubled page was kept as ' . wp_json_encode( array( substr( $page, 0, 160 ), $lines['page'] ?? null ) ) . '.';
		}
		return true;
	}
);

$check(
	'transcript-doubled',
	'Reading a case',
	'A text layer laid down twice, word by word, run by run or line by line, is found and kept once; ordinary repetition is not taken for it, and a page only partly doubled goes to OCR',
	static function () {
		$clean = array(
			'2',
			'EXAMPLE v. EXAMPLE',
			'1 THE COURT: We are here on the motion for fees.',
			'2 MR. DOE: The legal bills were paid in full',
			'3 from the joint account in April, Your Honor.',
			'4 THE COURT: Then the accounting will show it.',
		);
		$words  = static fn ( string $text ): array => preg_split( '/\s+/', trim( $text ) );
		$twice  = static fn ( string $line ): string => implode( ' ', array_merge( ...array_map( static fn ( string $word ): array => array( $word, $word ), $words( $line ) ) ) );
		$shapes = array(
			// Each word beside its copy, the lines broken where a reader lost them.
			'word by word' => implode( "\n", array_map( $twice, $clean ) ),
			// Each line run into its copy, as the bundled parser reads a page drawn twice.
			'run by run'   => implode( "\n", array_map( static fn ( string $line ): string => $line . $line, $clean ) ),
			'line by line' => implode( "\n", array_merge( ...array_map( static fn ( string $line ): array => array( $line, $line ), $clean ) ) ),
		);
		foreach ( $shapes as $shape => $text ) {
			$once = lexbunker_page_once( $text );
			if ( $once['share'] < LEXBUNKER_UNDOUBLED_SHARE || $words( $once['text'] ) !== $words( implode( "\n", $clean ) ) ) {
				return 'Doubled ' . $shape . ', the page was kept as ' . wp_json_encode( $once ) . '.';
			}
		}
		$ordinary = array(
			'a word said twice' => 'It was very very late, and the bills that had had no answer were paid that that same afternoon from the account.',
			'a speaker again'   => "THE COURT: THE COURT: is how the reporter wrote it once.\n1 THE COURT: Good morning to all parties present here today.",
			'a word index'      => "WORD INDEX\naccount 2:3, 2:3\nbills 2:2, 2:2\nfees 2:1\npaid 2:2\njoint 2:3",
			'a ruled cover'     => "1 SUPREME COURT OF THE STATE OF NEW YORK\n2 COUNTY OF EXAMPLE\n3 ----------------------------------------X\n4 LEE EXAMPLE, Plaintiff,\n5 ----------------------------------------X",
		);
		foreach ( $ordinary as $what => $text ) {
			if ( lexbunker_page_once( $text )['share'] >= LEXBUNKER_DOUBLED_SHARE || array( $text ) !== lexbunker_pages_once( array( $text ) ) ) {
				return ucfirst( $what ) . ' was taken for a doubled text layer.';
			}
		}
		// Three lines in four doubled: plainly doubled, and not surely undone.
		$part = implode( "\n", array_map( static fn ( string $line, int $at ): string => 3 === $at % 4 ? $line : $twice( $line ), $clean, array_keys( $clean ) ) );
		$read = lexbunker_pages_once( array( $part ) );
		return array( '' ) === $read && lexbunker_is_thin( $read[0] ) ? true : 'A page partly doubled was kept as ' . wp_json_encode( $read ) . ', not left for OCR.';
	}
);

$check(
	'tool-timeline-loose',
	'MCP tools',
	'timeline lists a loose transcript as a hearing on its day, says when the day is the file name\'s, and lists the hearing found both loose and filed once, dated by the cover; cite gives the doubled copy by page and line',
	static function () use ( $run, $loose ) {
		if ( is_wp_error( $loose ) ) {
			return $loose->get_error_message();
		}
		$case = array( 'case' => (string) $loose['case'] );
		$rows = array_map( static fn ( array $row ): array => array( $row['date'], $row['event'], $row['dated'] ?? '', $row['cite'], $row['also'] ?? array() ), $run( 'lexbunker/timeline', $case )['rows'] );
		$want = array(
			array( '2031-05-01', 'filing', '', 'NYSCEF Doc. No. 1', array() ),
			array( '2031-06-02', 'hearing', 'name', SCORECARD_NAMED, array() ),
			array( '2031-06-09', 'hearing', 'cover', 'NYSCEF Doc. No. 2', array( SCORECARD_DOUBLED ) ),
			array( '2031-06-30', 'filing', '', 'NYSCEF Doc. No. 2', array() ),
		);
		if ( $want !== $rows ) {
			return 'The case came back as ' . wp_json_encode( $rows ) . '.';
		}
		$line = $run(
			'lexbunker/cite',
			$case + array(
				'file' => SCORECARD_DOUBLED,
				'page' => 2,
				'line' => 2,
			)
		)['cites'][0];
		return 'Tr. 2:2' === ( $line['transcript']['cite'] ?? '' ) ? true : 'cite gave the doubled copy\'s line as ' . wp_json_encode( $line ) . '.';
	}
);

if ( ! is_wp_error( $loose ) ) {
	lexbunker_forget_case( $loose['case'] );
}

/* ---- The command line ---- */

/** The keys lexbunker_doctor() answers with, in its order. */
const SCORECARD_DOCTOR_KEYS = array( 'php', 'wordpress', 'pdftotext', 'pdftoppm', 'tesseract', 'passwords', 'presence', 'mcp', 'table', 'schema', 'cases', 'papers', 'unread_pages', 'unfolded' );

// One command, run in this WordPress as WP-CLI runs it, and what it printed: `stdout`, `stderr` and `return_code`.
$wp = static function ( string $command ): object {
	return WP_CLI::runcommand(
		'lexbunker ' . $command,
		array(
			'launch'     => false,
			'return'     => 'all',
			'exit_error' => false,
		)
	);
};
// What a command printed as JSON, or a sentence saying it failed.
$rows = static function ( string $command ) use ( $wp ) {
	$ran  = $wp( $command );
	$rows = json_decode( (string) $ran->stdout, true );
	return 0 === $ran->return_code && is_array( $rows ) ? $rows : "`wp lexbunker {$command}` ended with {$ran->return_code} and printed: " . substr( $ran->stdout . $ran->stderr, 0, 200 );
};
// How many rows of the pages table belong to some papers.
$pages_of = static function ( array $paper_ids ): int {
	global $wpdb;
	return $paper_ids ? (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . lexbunker_pages_table() . ' WHERE paper_id IN (' . implode( ',', array_map( 'intval', $paper_ids ) ) . ')' ) : 0; // phpcs:ignore
};
$ny_number = 'I2099000123';

$check(
	'forget',
	'Command line',
	'Forgetting a case removes its papers, their pages and the case, and nothing on disk',
	static function () use ( $pages_of ) {
		$read = lexbunker_import_folder( '/cases/forgotten' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$ids    = lexbunker_paper_ids( $read['case'] );
		$pages  = $pages_of( $ids );
		$before = lexbunker_folder_pdfs( '/cases/forgotten' );
		$others = count( lexbunker_cases() ) - 1;
		$gone   = lexbunker_forget_case( $read['case'] );
		if ( is_wp_error( $gone ) ) {
			return $gone->get_error_message();
		}
		if ( 8 !== $gone['papers'] || $pages !== $gone['pages'] || 0 === $pages ) {
			return "It said {$gone['papers']} papers and {$gone['pages']} pages were removed; the case had " . count( $ids ) . " papers and {$pages} pages.";
		}
		$left = count( array_filter( $ids, static fn ( int $id ): bool => null !== get_post( $id ) ) );
		if ( $left || $pages_of( $ids ) || get_term( $read['case'], LEXBUNKER_CASE ) || count( lexbunker_cases() ) !== $others ) {
			return "Afterwards {$left} of its papers and " . $pages_of( $ids ) . ' of its pages were still in the record, and the site held ' . count( lexbunker_cases() ) . " cases where {$others} were expected.";
		}
		if ( lexbunker_folder_pdfs( '/cases/forgotten' ) !== $before ) {
			return 'The folder no longer holds the same PDFs.';
		}
		return is_wp_error( lexbunker_forget_case( $read['case'] ) ) ? true : 'Forgetting a case that is not there did not fail.';
	}
);

$check(
	'doctor',
	'Command line',
	'The doctor answers every question about the host, each with words to show',
	static function () {
		$facts = lexbunker_doctor();
		if ( array_column( $facts, 'key' ) !== SCORECARD_DOCTOR_KEYS ) {
			return 'Its keys are ' . implode( ', ', array_column( $facts, 'key' ) ) . '.';
		}
		$blank = array_filter( $facts, static fn ( array $fact ): bool => '' === $fact['check'] || '' === $fact['answer'] );
		if ( $blank ) {
			return 'Nothing is said for ' . implode( ', ', array_column( $blank, 'key' ) ) . '.';
		}
		$said = array_column( $facts, 'answer', 'key' );
		return PHP_VERSION === $said['php'] && lexbunker_pages_table() === $said['table'] && LEXBUNKER_SCHEMA === $said['schema'] && (string) count( lexbunker_cases() ) === $said['cases']
			? true
			: 'It says ' . wp_json_encode( array_intersect_key( $said, array_flip( array( 'php', 'table', 'schema', 'cases' ) ) ) ) . '.';
	}
);

$check(
	'cli-import',
	'Command line',
	'wp lexbunker import reads a folder, and fails with the reason for a folder that is not there',
	static function () use ( $wp ) {
		$ran = $wp( 'import /cases/commands' );
		if ( 0 !== $ran->return_code || false === strpos( $ran->stdout, 'commands: 8 added, 0 changed, 0 kept' ) ) {
			return "It ended with {$ran->return_code} and printed: " . substr( $ran->stdout . $ran->stderr, 0, 200 );
		}
		$none = $wp( 'import /cases/none' );
		return 1 === $none->return_code && false !== strpos( $none->stderr, 'That folder is not on this computer' ) ? true : "A folder that is not there ended with {$none->return_code} and printed: " . substr( $none->stdout . $none->stderr, 0, 200 );
	}
);

$check(
	'cli-import-unopened',
	'Command line',
	'wp lexbunker import names a file it could not open in a warning, and reads the rest',
	static function () use ( $wp ) {
		$ran  = $wp( 'import /cases/unopened' );
		$case = lexbunker_find_case( 'unopened' );
		if ( $case ) {
			lexbunker_forget_case( $case['id'] );
		}
		return 0 === $ran->return_code && false !== strpos( $ran->stdout, 'unopened: 2 added, 0 changed, 0 kept' ) && preg_match( '/Warning: 1 file could not be opened[^\n]*: A download cut short\.pdf/', $ran->stderr )
			? true
			: "It ended with {$ran->return_code} and printed: " . substr( $ran->stdout . $ran->stderr, 0, 300 );
	}
);

$check(
	'cli-cases',
	'Command line',
	'wp lexbunker cases lists every case with its court, number, papers and folder',
	static function () use ( $rows, $ny_number ) {
		$cases = $rows( 'cases --format=json' );
		if ( ! is_array( $cases ) ) {
			return $cases;
		}
		$ny = array_values( array_filter( $cases, static fn ( array $c ): bool => $ny_number === $c['number'] ) );
		return count( $cases ) === count( lexbunker_cases() ) && array(
			array(
				'name'   => 'Jane Q Roe v. John Q Public',
				'court'  => 'nyscef',
				'number' => $ny_number,
				'papers' => 11,
				'folder' => '/cases/nyscef',
			),
		) === $ny ? true : 'It listed ' . wp_json_encode( $cases ) . '.';
	}
);

$check(
	'cli-status',
	'Command line',
	'wp lexbunker status prints a short card, the tool\'s own answer as JSON, and lists the cases to choose from when several are held and none is named',
	static function () use ( $wp, $rows, $run, $ny_number ) {
		$card = explode( "\n", trim( $wp( "status {$ny_number}" )->stdout ) );
		if ( "Jane Q Roe v. John Q Public ({$ny_number})" !== $card[0] || ! preg_match( '/^9 papers, \d+ pages, 2 other files\. Filed 2024-01-06 to 2024-07-01\.$/', $card[1] ?? '' ) || count( $card ) > 8 ) {
			return 'The card reads: ' . implode( ' / ', $card );
		}
		if ( ! in_array( 'Last order: NYSCEF Doc. No. 9, ORDER, 2024-07-01.', $card, true ) || preg_grep( '/pending|decided|waiting/i', $card ) ) {
			return 'The card reads: ' . implode( ' / ', $card );
		}
		$raw = $rows( "status {$ny_number} --format=json" );
		if ( $raw !== $run( 'lexbunker/case-status', array( 'case' => $ny_number ) ) ) {
			return 'As JSON it is not the answer of the case-status tool: ' . substr( wp_json_encode( $raw ), 0, 200 );
		}
		$which = $wp( 'status' );
		$lines = explode( "\n", trim( $which->stdout ) );
		if ( 0 !== $which->return_code || sprintf( 'This site holds %d cases. Say which:', count( lexbunker_cases() ) ) !== $lines[0] || ! in_array( '  Jane Q Roe v. John Q Public, 11 papers.', $lines, true ) || count( $lines ) !== count( lexbunker_cases() ) + 1 ) {
			return "With no case named it ended with {$which->return_code} and printed: " . substr( $which->stdout . $which->stderr, 0, 200 );
		}
		$listed = $rows( 'status --format=json' );
		return $listed === $run( 'lexbunker/case-status', array() ) ? true : 'With no case named, as JSON it is not the answer of the case-status tool: ' . substr( wp_json_encode( $listed ), 0, 200 );
	}
);

$check(
	'cli-papers',
	'Command line',
	'wp lexbunker papers lists the papers in the court\'s order with how each was read',
	static function () use ( $rows, $ny_number ) {
		$papers = $rows( "papers {$ny_number} --format=json" );
		if ( ! is_array( $papers ) ) {
			return $papers;
		}
		if ( array_merge( range( 1, 9 ), array( null, null ) ) !== array_column( $papers, 'number' ) || array( 'number', 'filed', 'title', 'pages', 'read', 'kind', 'kind_source' ) !== array_keys( $papers[0] ) ) {
			return 'It listed ' . substr( wp_json_encode( $papers ), 0, 200 );
		}
		// Paper 9 is a scan, which nothing in this WordPress can read.
		$read = array_column( $papers, 'read', 'number' );
		return LEXBUNKER_READ_TEXT === $read[5] && LEXBUNKER_READ_NONE === $read[9] ? true : "Paper 5 is read by {$read[5]} and paper 9 by {$read[9]}.";
	}
);

$check(
	'cli-search',
	'Command line',
	'wp lexbunker search finds the page and quotes it as written',
	static function () use ( $rows, $ny_number ) {
		$found = $rows( "search temporary custody granted --case={$ny_number} --format=json" );
		if ( ! is_array( $found ) ) {
			return $found;
		}
		$hit = array_values( array_filter( $found, static fn ( array $row ): bool => 'NYSCEF Doc. No. 5 at 1' === $row['cite'] ) );
		return $hit && 1 === $hit[0]['page'] && false !== strpos( $hit[0]['passage'], 'ORDERED that the motion for temporary custody is granted' ) ? true : 'It found ' . substr( wp_json_encode( $found ), 0, 200 );
	}
);

$check(
	'cli-document',
	'Command line',
	'wp lexbunker document prints one page word for word, and fails for a number the folder does not hold',
	static function () use ( $wp, $ny_number ) {
		$page = $wp( "document 5 --page=1 --case={$ny_number}" );
		if ( 0 !== strpos( $page->stdout, 'NYSCEF Doc. No. 5 at 1. DECISION + ORDER ON MOTION, filed 2024-05-20. Page 1 of 1, read by text.' ) || false === strpos( $page->stdout, 'ORDERED that the motion' ) ) {
			return 'It printed: ' . substr( $page->stdout . $page->stderr, 0, 200 );
		}
		$none = $wp( "document 99 --case={$ny_number}" );
		return 1 === $none->return_code && false !== strpos( $none->stderr, 'No paper numbered 99' ) ? true : "Paper 99 ended with {$none->return_code} and printed: " . substr( $none->stdout . $none->stderr, 0, 200 );
	}
);

$check(
	'cli-attachment',
	'Command line',
	'wp lexbunker lists an attachment under its number, prints its page and cites it when asked for 5-1, and still reads a file by its name',
	static function () use ( $wp, $rows ) {
		$read = lexbunker_import_folder( '/cases/saved' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			$papers = $rows( "papers {$case} --format=json" );
			if ( ! is_array( $papers ) ) {
				return $papers;
			}
			if ( array( 1, '1-1', 5, '5-1', '8-1', 9, 12, '12-2', '12-10', 20, 34, null ) !== array_column( $papers, 'number' ) ) {
				return 'It listed the papers as ' . wp_json_encode( array_column( $papers, 'number' ) ) . '.';
			}
			$page = $wp( "document 5-1 --case={$case}" );
			if ( 0 !== strpos( $page->stdout, 'ECF No. 5-1 at 1. Doc 5-1, filed 2031-03-04. Page 1 of 1, read by text.' ) || false === strpos( $page->stdout, 'EXHIBIT A' ) ) {
				return '`document 5-1` printed: ' . substr( $page->stdout . $page->stderr, 0, 200 );
			}
			// A whole number is the entry, and a name that is not a number is a file's: here the attachment only its header numbers.
			$entry = $wp( "document 5 --case={$case}" );
			$named = $wp( "document Schedules.pdf --case={$case}" );
			if ( 0 !== strpos( $entry->stdout, 'ECF No. 5 at 1. Doc 5, filed 2031-03-04.' ) || 0 !== strpos( $named->stdout, 'ECF No. 1-1 at 1. Schedules, filed 2031-03-03.' ) ) {
				return '`document 5` printed "' . substr( $entry->stdout . $entry->stderr, 0, 80 ) . '" and a file by its name "' . substr( $named->stdout . $named->stderr, 0, 80 ) . '".';
			}
			$cited = $rows( "cite 5-1 5 --page=1 --case={$case} --format=json" );
			if ( ! is_array( $cited ) ) {
				return $cited;
			}
			if ( array( 'ECF No. 5-1 at 1', 'ECF No. 5 at 1' ) !== array_column( $cited, 'cite' ) ) {
				return '`cite 5-1 5` gave ' . wp_json_encode( array_column( $cited, 'cite' ) ) . '.';
			}
			$none = $wp( "document 5-3 --case={$case}" );
			return 1 === $none->return_code && false !== strpos( $none->stderr, 'No paper numbered 5-3' ) ? true : "An attachment the folder does not hold ended with {$none->return_code} and printed: " . substr( $none->stdout . $none->stderr, 0, 200 );
		} finally {
			lexbunker_forget_case( $case );
		}
	}
);

$check(
	'cli-timeline',
	'Command line',
	'wp lexbunker timeline lists a span of days, oldest first',
	static function () use ( $rows, $ny_number ) {
		$span = $rows( "timeline --from=2024-06-01 --to=2024-06-30 --case={$ny_number} --format=json" );
		if ( ! is_array( $span ) ) {
			return $span;
		}
		if ( array( 'date', 'event', 'cite', 'title', 'motion', 'pages' ) !== array_keys( $span[0] ?? array() ) || array( 'filing' ) !== array_unique( array_column( $span, 'event' ) ) ) {
			return 'It listed ' . substr( wp_json_encode( $span ), 0, 200 );
		}
		return array( 'NYSCEF Doc. No. 6', 'NYSCEF Doc. No. 7', 'NYSCEF Doc. No. 8' ) === array_column( $span, 'cite' ) ? true : 'June 2024 came back as ' . implode( ', ', array_column( $span, 'cite' ) ) . '.';
	}
);

$check(
	'cli-cite',
	'Command line',
	'wp lexbunker cite writes the citation the way each court does, and fails for a number the folder does not hold',
	static function () use ( $wp, $rows, $ny_number, $pacer ) {
		$ny  = $rows( "cite 5 --page=2 --case={$ny_number} --format=json" );
		$fed = $rows( "cite 5 --case={$pacer['case']} --format=json" );
		if ( ! is_array( $ny ) || ! is_array( $fed ) ) {
			return is_array( $ny ) ? $fed : $ny;
		}
		if ( array( 'NYSCEF Doc. No. 5 at 2', 'ECF No. 5' ) !== array( $ny[0]['cite'], $fed[0]['cite'] ) ) {
			return "Got {$ny[0]['cite']} and {$fed[0]['cite']}.";
		}
		$none = $wp( "cite 5 99 --case={$ny_number}" );
		return 1 === $none->return_code && false !== strpos( $none->stdout, 'NYSCEF Doc. No. 5' ) && false !== strpos( $none->stderr, 'No paper numbered 99' ) ? true : "Papers 5 and 99 ended with {$none->return_code} and printed: " . substr( $none->stdout . $none->stderr, 0, 200 );
	}
);

$check(
	'cli-ocr',
	'Command line',
	'wp lexbunker ocr reads the unread pages, or on a host without tesseract and poppler says that it needs them',
	static function () use ( $wp, $ny_number ) {
		$ran = $wp( "ocr {$ny_number}" );
		if ( lexbunker_ocr_lacks() ) {
			return 1 === $ran->return_code && false !== strpos( $ran->stderr, 'needs tesseract and poppler on this computer' ) ? true : "It ended with {$ran->return_code} and printed: " . substr( $ran->stdout . $ran->stderr, 0, 200 );
		}
		return 0 === $ran->return_code && false !== strpos( $ran->stdout, 'scanned pages read.' ) ? true : "It ended with {$ran->return_code} and printed: " . substr( $ran->stdout . $ran->stderr, 0, 200 );
	}
);

$check(
	'cli-doctor',
	'Command line',
	'wp lexbunker doctor prints what the host can do, one line each',
	static function () use ( $wp, $rows ) {
		$facts = $rows( 'doctor --format=json' );
		if ( ! is_array( $facts ) ) {
			return $facts;
		}
		if ( array_column( $facts, 'key' ) !== SCORECARD_DOCTOR_KEYS ) {
			return 'Its keys are ' . implode( ', ', array_column( $facts, 'key' ) ) . '.';
		}
		// The table as it is printed, without its rules: a heading, then at least a line for each answer (a long answer wraps onto more).
		$lines = array_values( array_filter( explode( "\n", $wp( 'doctor' )->stdout ), static fn ( string $line ): bool => '' !== $line && '+' !== $line[0] ) );
		return count( SCORECARD_DOCTOR_KEYS ) + 1 <= count( $lines ) && preg_match( '/^[|\s]*PHP[|\s]+' . preg_quote( PHP_VERSION, '/' ) . '[|\s]*$/', $lines[1] ?? '' ) ? true : 'As a list it printed ' . count( $lines ) . ' lines, the second "' . ( $lines[1] ?? '' ) . '".';
	}
);

$check(
	'cli-forget',
	'Command line',
	'wp lexbunker forget removes a case from the record, says the PDFs are untouched, and leaves them so',
	static function () use ( $wp, $pages_of ) {
		$case = lexbunker_find_case( 'commands' );
		if ( ! $case ) {
			return 'The case the import command made is not on the site.';
		}
		$ids = lexbunker_paper_ids( $case['id'] );
		$ran = $wp( 'forget commands --yes' );
		if ( 0 !== $ran->return_code || ! preg_match( '/commands: 8 papers \(0 of them mail\), \d+ pages and \d+ lines of what an agent read removed from the record\. The PDFs and the folder are untouched\./', $ran->stdout ) ) {
			return "It ended with {$ran->return_code} and printed: " . substr( $ran->stdout . $ran->stderr, 0, 200 );
		}
		if ( lexbunker_find_case( 'commands' ) || $pages_of( $ids ) || 8 !== count( lexbunker_folder_pdfs( '/cases/commands' ) ) ) {
			return 'Afterwards the case was ' . ( lexbunker_find_case( 'commands' ) ? 'still' : 'not' ) . ' on the site, ' . $pages_of( $ids ) . ' of its pages were in the record and its folder held ' . count( lexbunker_folder_pdfs( '/cases/commands' ) ) . ' PDFs.';
		}
		$none = $wp( 'forget commands --yes' );
		return 1 === $none->return_code && false !== strpos( $none->stderr, 'No case is called "commands"' ) ? true : "Forgetting it again ended with {$none->return_code} and printed: " . substr( $none->stdout . $none->stderr, 0, 200 );
	}
);

/* ---- Mail ---- */

// A made-up Apple Mail store (bin/lib/generated-mail.php), written where the browser's half finds it too, and the New York folder once more to add mail to.
require_once __DIR__ . '/lib/generated-mail.php';
$mail_pdfs  = array( (string) ( glob( '/cases/mailed/*_5.pdf' )[0] ?? '' ), '/cases/mailed/notes.pdf' );
$mail_made  = lexbunker_generated_mail_store( WP_CONTENT_DIR . '/scorecard-mail', $mail_pdfs );
$mail_store = static fn (): string => $mail_made['store'];
add_filter( 'lexbunker_mail_store', $mail_store );
add_filter( 'lexbunker_mail_zone', static fn () => new DateTimeZone( $mail_made['zone'] ) );
$mailed     = lexbunker_import_folder( '/cases/mailed' );
$mail_case  = is_wp_error( $mailed ) ? 0 : $mailed['case'];
// The ids a search of the store gives, in its order, or the sentence it failed with.
$mail_ids   = static function ( array $roles, string $address = GENERATED_MAIL_COUNSEL, string $since = '', string $until = '' ) {
	$found = lexbunker_mail_find( $address, $roles, $since, $until );
	return is_wp_error( $found ) ? $found->get_error_message() : implode( ',', array_column( $found['messages'], 'id' ) );
};
// One of the mail routes, asked as the browser asks it (signed with the screen's mark) unless told otherwise.
$mail_ask   = static function ( string $method, string $path, array $params = array(), bool $signed = true ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/' . LEXBUNKER_REST . $path );
	'GET' === $method ? $request->set_query_params( $params ) : $request->set_body_params( $params );
	if ( $signed ) {
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	}
	return rest_do_request( $request );
};
// The messages of the made-up case, by subject.
$mail_held  = static function () use ( $mail_case ): array {
	return array_column( array_filter( lexbunker_papers( $mail_case ), static fn ( array $paper ): bool => (bool) $paper['mail'] ), null, 'title' );
};

$check(
	'mime-read',
	'Mail',
	'A message is read as sent: an encoded subject, quoted-printable and base64 words in another alphabet, HTML where that is all there is, parts inside parts, and a name cut in pieces',
	static function () {
		$pdf  = "%PDF-1.4\nmade up";
		$raw  = "From: =?UTF-8?Q?Roe=2C_Jane?= <Jane@Roe.example>\r\nTo: \"Public, John Q\" <john@public.example>, sam@poe-law.example (Sam Poe)\r\n"
			. "Subject: =?UTF-8?B?" . base64_encode( 'Schedule — café' ) . "?=\r\n =?ISO-8859-1?Q?_pr=E9vu?=\r\nDate: Mon, 10 Mar 2031 14:32:05 -0400 (EDT)\r\n"
			. "Content-Type: multipart/mixed; boundary=\"outer\"\r\n\r\nNot shown.\r\n--outer\r\nContent-Type: multipart/alternative; boundary=inner\r\n\r\n"
			. "--inner\r\nContent-Type: text/plain; charset=iso-8859-1\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nCaf=E9 at noon=\r\n, as agreed.\r\n"
			. "--inner\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>Caf&eacute; at noon</p>\r\n--inner--\r\n"
			. "--outer\r\nContent-Type: application/pdf; name*0*=UTF-8''Order%20to; name*1*=%20show%20cause.pdf\r\nContent-Disposition: attachment\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split( base64_encode( $pdf ) )
			. "--outer\r\nContent-Type: image/png\r\nContent-ID: <logo>\r\nContent-Transfer-Encoding: base64\r\n\r\nAAAA\r\n--outer--\r\n";
		$read = lexbunker_mime_read( $raw );
		$from = lexbunker_mime_people( $read['headers']['from'] );
		$to   = lexbunker_mime_people( $read['headers']['to'] );
		$when = lexbunker_mime_moment( $read['headers']['date'] );
		$html = lexbunker_mime_read( "Subject: x\nContent-Type: text/html; charset=windows-1252\nContent-Transfer-Encoding: base64\n\n" . base64_encode( "<html><head><style>p{}</style></head><body><div>One \x93two\x94</div><ul><li>a<li>b</ul></body></html>" ) );
		$got  = array(
			'subject'    => $read['headers']['subject'],
			'text'       => $read['text'],
			'from html'  => $read['from_html'],
			'attached'   => array_map( static fn ( array $one ): string => "{$one['name']} ({$one['type']}, " . ( $one['bytes'] === $pdf ? 'whole' : 'changed' ) . ')', $read['attachments'] ),
			'from'       => $from,
			'to'         => $to,
			'when'       => $when ? $when->format( 'c' ) : '',
			'html only'  => array( $html['text'], $html['from_html'] ),
			'emlx'       => lexbunker_emlx_message( "12\nSubject: hi\n<?xml plist" ),
			'not emlx'   => lexbunker_emlx_message( "Subject: hi\n\nBody" ),
			'no date'    => lexbunker_mime_moment( 'whenever' ),
		);
		$want = array(
			'subject'    => 'Schedule — café prévu',
			'text'       => 'Café at noon, as agreed.',
			'from html'  => false,
			'attached'   => array( 'Order to show cause.pdf (application/pdf, whole)' ),
			'from'       => array(
				array(
					'name'    => 'Roe, Jane',
					'address' => 'jane@roe.example',
				),
			),
			'to'         => array(
				array(
					'name'    => 'Public, John Q',
					'address' => 'john@public.example',
				),
				array(
					'name'    => 'Sam Poe',
					'address' => 'sam@poe-law.example',
				),
			),
			'when'       => '2031-03-10T14:32:05-04:00',
			'html only'  => array( "One “two”\n\n- a\n- b", true ),
			'emlx'       => "Subject: hi\n",
			'not emlx'   => '',
			'no date'    => null,
		);
		foreach ( $want as $what => $value ) {
			if ( $got[ $what ] !== $value ) {
				return "The {$what} was read as " . wp_json_encode( $got[ $what ], JSON_UNESCAPED_UNICODE ) . ', not ' . wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) . '.';
			}
		}
		return true;
	}
);

$check(
	'mail-find',
	'Mail',
	'Mail is found by an address as From, To or Cc, each alone and together, whole and in any case of letter, by several addresses and by a whole domain; a message in three mailboxes is one, a deleted one is none, and days and a word narrow it',
	static function () use ( $mail_ids ) {
		$found = array(
			'from'            => $mail_ids( array( 'from' ) ),
			'to'              => $mail_ids( array( 'to' ) ),
			'cc'              => $mail_ids( array( 'cc' ) ),
			'all three'       => $mail_ids( array( 'from', 'to', 'cc' ) ),
			'capitals'        => $mail_ids( array( 'from', 'to', 'cc' ), strtoupper( GENERATED_MAIL_COUNSEL ) ),
			'a longer address' => $mail_ids( array( 'from' ), GENERATED_MAIL_OTHER ),
			'part of one'     => $mail_ids( array( 'from', 'to', 'cc' ), 'am@poe-law.example' ),
			'days'            => $mail_ids( array( 'from', 'to', 'cc' ), GENERATED_MAIL_COUNSEL, '2031-03-11', '2031-03-16' ),
			'none chosen'     => $mail_ids( array() ),
			'no address'      => $mail_ids( array( 'from' ), 'poe-law.example' ),
			'two addresses'   => $mail_ids( array( 'from' ), GENERATED_MAIL_OTHER . ', ' . GENERATED_MAIL_CLERK ),
			'a domain'        => $mail_ids( array( 'from' ), '@POE-LAW.example' ),
			'half a domain'   => $mail_ids( array( 'from' ), '@law.example' ),
			'a word'          => implode( ',', array_column( lexbunker_mail_find( GENERATED_MAIL_COUNSEL, array( 'from', 'to', 'cc' ), '', '', 'COURTHOUSE' )['messages'], 'id' ) ),
			'a word of the subject' => implode( ',', array_column( lexbunker_mail_find( GENERATED_MAIL_COUNSEL, array( 'from', 'to', 'cc' ), '', '', 'adjournment' )['messages'], 'id' ) ),
		);
		// 1002 is also in All Mail and the trash; whichever copy stands for it, it is one row, and not the one in the trash.
		$want  = array(
			'from'            => '1006,1004,1001',
			'to'              => '/^(1002|2002),12345$/',
			'cc'              => '1003',
			'all three'       => '/^1006,1004,1003,(1002|2002),1001,12345$/',
			'capitals'        => '/^1006,1004,1003,(1002|2002),1001,12345$/',
			'a longer address' => '1005',
			'part of one'     => '',
			'days'            => '1004,1003',
			'none chosen'     => 'Choose at least one of From, To and Cc.',
			'no address'      => 'Give whole email addresses, such as name@example.com, or a whole domain, such as @example.com.',
			'two addresses'   => '/^(1005,1003|1003,1005)$/',
			// Counsel's three and the one from the longer address at the same firm, in whatever order their days give.
			'a domain'        => '/^(?=.*1001)(?=.*1004)(?=.*1005)(?=.*1006)[\d,]{19}$/',
			'half a domain'   => '',
			'a word'          => '1001',
			'a word of the subject' => '1003',
		);
		foreach ( $want as $what => $value ) {
			if ( '/' === ( $value[0] ?? '' ) ? ! preg_match( $value, (string) $found[ $what ] ) : $found[ $what ] !== $value ) {
				return "Asked for {$what}, the store gave \"{$found[ $what ]}\"; expected {$value}.";
			}
		}
		$rows = array_column( lexbunker_mail_find( GENERATED_MAIL_COUNSEL, array( 'from', 'to', 'cc' ) )['messages'], null, 'id' );
		$said = "{$rows[1001]['sent']} | {$rows[1001]['from']['name']} | {$rows[1001]['to']['address']} | {$rows[1001]['subject']} | {$rows[1001]['attachments']} | {$rows[1001]['on_disk']} | " . implode( '+', $rows[1003]['as'] ) . " | {$rows[1006]['on_disk']} | {$rows[1004]['on_disk']} | {$rows[12345]['on_disk']}";
		return '2031-03-10 14:32 | Sam Poe | jane@roe.example | Hearing on the motion | 2 | whole | cc | absent | partial | whole' === $said ? true : "A row of what was found says: {$said}.";
	}
);

$check(
	'mail-find-keeps-nothing',
	'Mail',
	'Looking through Mail keeps no message: no paper, no setting, no folder, and the store itself is as it was; all it writes down is how many messages it found for one address and when',
	static function () use ( $mail_case, $mail_ask, $mail_made ) {
		global $wpdb;
		$count = static function () use ( $wpdb, $mail_made ): string {
			wp_cache_flush();
			$files = 0;
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $mail_made['store'], FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				$files += $file->getSize();
			}
			// phpcs:ignore
			return implode( ' ', array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key <> 'mail_coverage'" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name NOT LIKE '%cron%'" ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . lexbunker_pages_table() ), $files ) );
		};
		$before = $count();
		$answer = $mail_ask(
			'GET',
			'/mail/find',
			array(
				'case'    => $mail_case,
				'address' => GENERATED_MAIL_COUNSEL,
			)
		);
		if ( 200 !== $answer->get_status() || 6 !== count( $answer->get_data()['messages'] ) ) {
			return 'The route answered ' . $answer->get_status() . ': ' . substr( (string) wp_json_encode( $answer->get_data() ), 0, 160 );
		}
		if ( isset( $answer->get_data()['messages'][0]['key'] ) || array_filter( array_column( $answer->get_data()['messages'], 'paper' ) ) ) {
			return 'The answer gives a Message-ID, or says a message is in the case when none is.';
		}
		if ( '' !== lexbunker_mail_folder() ) {
			return 'A folder for kept mail was made before anything was added.';
		}
		return $count() === $before ? true : "Posts, post meta, term meta, options, pages and the store's bytes were {$before} and are now " . $count() . '.';
	}
);

$check(
	'mail-kept-meanwhile',
	'Mail',
	'An address kept by another request while an update of the case runs stays kept when the update writes down what it found, and one let go meanwhile is not kept again when its update ends',
	static function () use ( $mail_case ) {
		global $wpdb;
		$kept   = 'meanwhile@kept.example';
		$let_go = 'meanwhile@let-go.example';
		$stored = static function () use ( $mail_case ): array {
			wp_cache_delete( $mail_case, 'term_meta' );
			return (array) get_term_meta( $mail_case, 'mail_coverage', true );
		};
		// Another request's write goes straight to the table, so this request's copy of the term's meta still says what it read before.
		$elsewhere = static function ( array $records ) use ( $wpdb, $mail_case ): void {
			$wpdb->update( $wpdb->termmeta, array( 'meta_value' => maybe_serialize( $records ) ), array( 'term_id' => $mail_case, 'meta_key' => 'mail_coverage' ) ); // phpcs:ignore
		};
		$before = $stored();
		$begun  = $before + array( $let_go => array( 'roles' => LEXBUNKER_MAIL_ROLES ) );

		// A search writes down what it found after another request kept an address.
		update_term_meta( $mail_case, 'mail_coverage', wp_slash( $begun ) );
		get_term_meta( $mail_case, 'mail_coverage', true );
		$elsewhere( $before + array( $kept => array( 'roles' => LEXBUNKER_MAIL_ROLES ) ) );
		lexbunker_mail_note_search(
			$mail_case,
			array(
				'address' => GENERATED_MAIL_COUNSEL,
				'roles'   => LEXBUNKER_MAIL_ROLES,
				'since'   => '',
				'until'   => '',
				'keyword' => '',
			),
			array(
				'messages' => array(),
				'more'     => false,
			)
		);
		$searched = $stored();

		// An update begun while the address was kept ends after another request let it go.
		update_term_meta( $mail_case, 'mail_coverage', wp_slash( $begun ) );
		get_term_meta( $mail_case, 'mail_coverage', true );
		$elsewhere( $before );
		$updated = lexbunker_mail_update_batch( $mail_case, $let_go, '', false, 0 );
		$ended   = $stored();

		update_term_meta( $mail_case, 'mail_coverage', wp_slash( $before ) );
		if ( ! isset( $searched[ $kept ] ) ) {
			return 'An address kept while a search ran was gone once the search wrote down what it found.';
		}
		if ( '' === (string) ( $searched[ strtolower( GENERATED_MAIL_COUNSEL ) ]['counted_at'] ?? '' ) ) {
			return 'The search did not write down what it found.';
		}
		if ( is_wp_error( $updated ) ) {
			return 'The update of the address let go answered: ' . $updated->get_error_message();
		}
		return isset( $ended[ $let_go ] ) ? 'An address let go while it was updated was kept again when its update ended.' : true;
	}
);

$check(
	'mail-in-person',
	'Mail',
	'The mailbox is for a person at the screen: an application password is refused on every route that looks through or changes mail, and so is a request the screen did not sign; no tool reaches the store',
	static function () use ( $mail_case, $mail_ask ) {
		global $wp_rest_application_password_uuid;
		$guards = array();
		foreach ( rest_get_server()->get_routes( LEXBUNKER_REST ) as $route => $handlers ) {
			foreach ( str_contains( $route, '/mail/' ) ? $handlers : array() as $handler ) {
				$guards[] = $route . ' ' . implode( '+', array_keys( $handler['methods'] ) ) . ' ' . $handler['permission_callback'];
			}
		}
		sort( $guards );
		$want = array(
			'/lexbunker/v1/mail/(?P<id>\d+) DELETE lexbunker_can_mail',
			'/lexbunker/v1/mail/(?P<id>\d+) GET lexbunker_can_read',
			'/lexbunker/v1/mail/add POST lexbunker_can_mail',
			'/lexbunker/v1/mail/auto POST lexbunker_can_mail',
			'/lexbunker/v1/mail/find GET lexbunker_can_mail',
			'/lexbunker/v1/mail/keep POST lexbunker_can_mail',
			'/lexbunker/v1/mail/never GET lexbunker_can_mail',
			'/lexbunker/v1/mail/never POST lexbunker_can_mail',
			'/lexbunker/v1/mail/saved GET lexbunker_can_mail',
			'/lexbunker/v1/mail/settings POST lexbunker_can_mail',
			'/lexbunker/v1/mail/unkeep POST lexbunker_can_mail',
			'/lexbunker/v1/mail/update POST lexbunker_can_mail',
		);
		if ( $guards !== $want ) {
			return 'The mail routes and their guards are: ' . implode( '; ', $guards ) . '.';
		}
		$find = array(
			'case'    => $mail_case,
			'address' => GENERATED_MAIL_COUNSEL,
		);
		$add  = array(
			'case' => $mail_case,
			'ids'  => array( 1001 ),
		);
		$said = array( 'signed in the browser' => $mail_ask( 'GET', '/mail/find', $find )->get_status() );
		try {
			// As WordPress marks a request that signed in with an application password, which is what an agent has.
			$wp_rest_application_password_uuid = 'scorecard';
			$said['application password, find']   = $mail_ask( 'GET', '/mail/find', $find )->get_status();
			$said['application password, add']    = $mail_ask( 'POST', '/mail/add', $add )->get_status();
			$said['application password, remove'] = $mail_ask( 'DELETE', '/mail/1' )->get_status();
		} finally {
			$wp_rest_application_password_uuid = null;
		}
		$said['not signed, find'] = $mail_ask( 'GET', '/mail/find', $find, false )->get_status();
		$said['not signed, add']  = $mail_ask( 'POST', '/mail/add', $add, false )->get_status();
		$author                   = wp_insert_user(
			array(
				'user_login' => 'scorecard-mail-author',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		wp_set_current_user( (int) $author );
		$said['an editor'] = $mail_ask( 'GET', '/mail/find', $find )->get_status();
		wp_set_current_user( 1 );
		wp_delete_user( (int) $author );
		if ( array( 200, 403, 403, 403, 403, 403, 403 ) !== array_values( $said ) ) {
			return 'The routes answered: ' . implode( ', ', array_map( static fn ( string $who, int $status ): string => "{$who} {$status}", array_keys( $said ), $said ) ) . '.';
		}
		if ( array_filter( lexbunker_papers( $mail_case ), static fn ( array $paper ): bool => (bool) $paper['mail'] ) ) {
			return 'A refused request added a message.';
		}
		// The tools are the ten there are, which only read: none takes the ids of messages to add or names the store.
		$tools = lexbunker_tools();
		$takes = array_merge( ...array_values( array_map( static fn ( array $tool ): array => array_keys( $tool['input_schema']['properties'] ?? array() ), $tools ) ) );
		$named = array_keys( $tools );
		sort( $named );
		if ( SCORECARD_TOOLS !== $named || array_intersect( $takes, array( 'ids', 'mailbox' ) ) ) {
			return 'The tools are ' . implode( ', ', array_keys( $tools ) ) . ' and take ' . implode( ', ', array_unique( $takes ) ) . '.';
		}
		$mine = array_filter( array_keys( wp_get_abilities() ), static fn ( string $name ): bool => str_starts_with( $name, 'lexbunker/' ) );
		if ( array_values( $mine ) !== array_keys( $tools ) ) {
			return 'The abilities registered are ' . implode( ', ', $mine ) . '.';
		}
		$writes = array_filter( $mine, static fn ( string $name ): bool => true !== ( wp_get_ability( $name )->get_meta()['annotations']['readonly'] ?? false ) );
		return $writes ? 'These tools are not marked read-only: ' . implode( ', ', $writes ) . '.' : true;
	}
);

$check(
	'mail-add',
	'Mail',
	'Only the messages ticked are added, each with who it is from and to, when it was sent and its words; one added twice is added once',
	static function () use ( $mail_case, $mail_ask, $mail_held ) {
		$added = $mail_ask(
			'POST',
			'/mail/add',
			array(
				'case'    => $mail_case,
				'ids'     => array( 1001, 1003 ),
				'address' => GENERATED_MAIL_COUNSEL,
				'roles'   => array( 'from', 'cc' ),
			)
		);
		$did   = $added->get_data();
		if ( 200 !== $added->get_status() || 2 !== count( $did['added'] ) || $did['kept'] || $did['failed'] ) {
			return 'Adding two answered ' . $added->get_status() . ': ' . substr( (string) wp_json_encode( $did ), 0, 200 );
		}
		// The papers the list is given: the two messages and the PDF that came with the first.
		$listed = implode( ' | ', array_map( static fn ( array $paper ): string => $paper['kind'] . ':' . $paper['title'], $did['papers'] ) );
		if ( 'mail:Hearing on the motion | :Proposed order | mail:Adjournment' !== $listed ) {
			return "The screen was given: {$listed}.";
		}
		$held = $mail_held();
		if ( array( 'Hearing on the motion', 'Adjournment' ) !== array_keys( $held ) ) {
			return 'The case holds the messages: ' . implode( ', ', array_keys( $held ) ) . '.';
		}
		$one  = $held['Hearing on the motion'];
		$said = "{$one['filed']} | {$one['mail']['sent']} | {$one['mail']['from']['name']} <{$one['mail']['from']['address']}> | {$one['mail']['to'][0]['address']} | " . var_export( $one['number'], true ) . " | {$one['pages']} | {$one['unread']}";
		if ( '2031-03-10 | 2031-03-10T14:32:05-04:00 | Sam Poe <sam@poe-law.example> | jane@roe.example | NULL | 1 | 0' !== $said ) {
			return "The first message is kept as: {$said}.";
		}
		$page = (string) lexbunker_page( $one['id'], 1 )['body'];
		$want = "From: Sam Poe <sam@poe-law.example>\nTo: Jane Q Roe <jane@roe.example>\nDate: Mon, 10 Mar 2031 14:32:05 -0400\nSubject: Hearing on the motion\nAttachments: Proposed order.pdf, notes.docx\n\nJane, the hearing on the motion is set for March 20. The proposed order is attached; the café across from the courthouse at nine.";
		if ( $page !== $want ) {
			return 'Its page reads: ' . wp_json_encode( $page, JSON_UNESCAPED_UNICODE );
		}
		// The clerk's message was copied to counsel under another spelling of the address, in windows-1252 and base64.
		$clerk = (string) lexbunker_page( $held['Adjournment']['id'], 1 )['body'];
		if ( ! str_contains( $clerk, 'Cc: "Poe, Sam (Poe Law)" <sam@poe-law.example>' ) || ! str_ends_with( $clerk, 'The matter is adjourned to April 3 at the parties’ request.' ) ) {
			return 'The clerk\'s message reads: ' . wp_json_encode( $clerk, JSON_UNESCAPED_UNICODE );
		}
		$again = lexbunker_add_mail( $mail_case, array( 1001, 1003 ) );
		if ( $again['added'] || 2 !== $again['kept'] || 2 !== count( $mail_held() ) ) {
			return 'Added again, the two messages gave ' . wp_json_encode( $again ) . ' and the case holds ' . count( $mail_held() ) . '.';
		}
		$asked = lexbunker_mail_asked( $mail_case );
		$found = $mail_ask(
			'GET',
			'/mail/find',
			array(
				'case'    => $mail_case,
				'address' => GENERATED_MAIL_COUNSEL,
			)
		)->get_data();
		$in    = implode( ',', array_column( array_filter( $found['messages'], static fn ( array $message ): bool => $message['paper'] > 0 ), 'id' ) );
		return GENERATED_MAIL_COUNSEL === $asked['address'] && array( 'from', 'cc' ) === $asked['roles'] && '1003,1001' === $in && $found['asked'] === $asked
			? true
			: 'The case remembers ' . wp_json_encode( $asked ) . ", and a second search marks as in the case: {$in}.";
	}
);

$check(
	'mail-attachment',
	'Mail',
	'A PDF sent with a message is read and searched as a paper tied to its message, kept in the site\'s own folder and not the case\'s, and never takes the number stamped on it; another kind of file is named and not kept',
	static function () use ( $mail_case, $mail_held, $run ) {
		$message = $mail_held()['Hearing on the motion'];
		$states  = implode( ', ', array_map( static fn ( array $one ): string => "{$one['name']} {$one['state']}", $message['mail']['attachments'] ) );
		if ( 'Proposed order.pdf kept, notes.docx listed' !== $states ) {
			return "Its attachments are kept as: {$states}.";
		}
		$pdf    = lexbunker_paper_row( (int) $message['mail']['attachments'][0]['paper'] );
		$path   = (string) get_post_meta( $pdf['id'], '_lexbunker_path', true );
		$folder = lexbunker_mail_folder();
		// The PDF is the New York case's paper 5, stamp and all: a copy someone sent is not the court's.
		if ( null !== $pdf['number'] || '' !== $pdf['filed'] || $message['id'] !== $pdf['mail_of'] || 'Proposed order' !== $pdf['title'] || 1 !== $pdf['pages'] ) {
			return 'The PDF is kept as number ' . var_export( $pdf['number'], true ) . ", filed \"{$pdf['filed']}\", titled \"{$pdf['title']}\", {$pdf['pages']} pages, of message {$pdf['mail_of']}.";
		}
		if ( ! str_starts_with( $path, $folder . '/' ) || str_starts_with( $path, '/cases/' ) || ! lexbunker_is_pdf( $path ) || ! is_readable( $folder . '/.htaccess' ) || ! preg_match( '#/uploads/lexbunker-mail-[a-z0-9]{32}$#', $folder ) ) {
			return "The PDF is kept at {$path}, under {$folder}.";
		}
		if ( glob( $folder . '/*/*/*.docx' ) || 1 !== count( glob( dirname( $path ) . '/*.eml' ) ) ) {
			return 'Beside it the site keeps: ' . implode( ', ', array_map( 'basename', glob( dirname( $path ) . '/*' ) ) ) . '.';
		}
		$found = $run(
			'lexbunker/search',
			array(
				'query' => 'temporary custody granted',
				'case'  => (string) $mail_case,
			)
		);
		$hits  = array_column( $found['passages'], null, 'paper' );
		$hit   = $hits[ $pdf['id'] ] ?? null;
		if ( ! $hit || "{$pdf['file']} at 1" !== $hit['cite'] || 'Email from Sam Poe to Jane Q Roe, March 10, 2031, re: Hearing on the motion' !== ( $hit['attached_to'] ?? '' ) ) {
			return 'Search for its words found: ' . substr( (string) wp_json_encode( $hit ? $hit : array_column( $found['passages'], 'cite' ) ), 0, 220 );
		}
		// The court's own paper 5 is still the case's paper 5.
		$five = lexbunker_paper_by_number( $mail_case, 5 );
		return $five && str_starts_with( (string) get_post_meta( $five['id'], '_lexbunker_path', true ), '/cases/mailed/' ) ? true : 'Paper 5 of the case is no longer the file in its folder.';
	}
);

$check(
	'mail-partial',
	'Mail',
	'A message Mail keeps without its attachments says so before and after it is added: the one downloaded since is kept, the one that was not is named as not downloaded',
	static function () use ( $mail_case, $mail_held ) {
		$found = array_column( lexbunker_mail_find( GENERATED_MAIL_COUNSEL, array( 'from' ) )['messages'], null, 'id' );
		if ( 'partial' !== $found[1004]['on_disk'] || 2 !== $found[1004]['attachments'] || 'absent' !== $found[1006]['on_disk'] ) {
			return "Before it is added the list says 1004 is {$found[1004]['on_disk']} with {$found[1004]['attachments']} attachments, and 1006 {$found[1006]['on_disk']}.";
		}
		$did = lexbunker_add_mail( $mail_case, array( 1004, 1006 ) );
		if ( 1 !== count( $did['added'] ) || 1006 !== ( $did['failed'][0]['id'] ?? 0 ) || ! str_contains( $did['failed'][0]['why'], 'Mail has not downloaded that message' ) ) {
			return 'Adding the two gave ' . substr( (string) wp_json_encode( $did ), 0, 220 );
		}
		$one    = $mail_held()['Exhibits for the hearing'];
		$states = implode( ', ', array_map( static fn ( array $file ): string => "{$file['name']} {$file['state']}", $one['mail']['attachments'] ) );
		$page   = (string) lexbunker_page( $one['id'], 1 )['body'];
		if ( 'Exhibit A.pdf kept, photo.jpg absent' !== $states || 1 !== $one['mail']['absent'] || ! str_contains( $page, 'Attachments: Exhibit A.pdf, photo.jpg (not downloaded in Mail)' ) ) {
			return "Added, it says {$one['mail']['absent']} not downloaded, its attachments are \"{$states}\", and its page reads: " . wp_json_encode( $page );
		}
		$kept = lexbunker_paper_row( (int) $one['mail']['attachments'][0]['paper'] );
		if ( $one['id'] !== $kept['mail_of'] || $kept['pages'] <= 0 ) {
			return "The attachment downloaded since is kept as a paper of {$kept['pages']} pages, of message {$kept['mail_of']}.";
		}
		// A message added while its emptied part was read as the attachment is mended when it is added again.
		$was                              = lexbunker_mail_envelope( $one['id'] )['attachments'];
		wp_delete_post( (int) $was[0]['paper'], true );
		$was[0]['state']                  = 'listed';
		$was[0]['paper']                  = 0;
		update_post_meta( $one['id'], '_lexbunker_attachments', wp_slash( $was ) );
		lexbunker_add_mail( $mail_case, array( 1004 ) );
		$now = lexbunker_mail_envelope( $one['id'] )['attachments'];
		return 'kept' === $now[0]['state'] && $now[0]['paper'] > 0 && 'absent' === $now[1]['state'] ? true : 'Added again, Exhibit A is ' . wp_json_encode( $now[0] );
	}
);

$check(
	'mail-tools',
	'Mail',
	'The tools read mail added to a case: the timeline lists it by the moment sent, search and the document tool give its words, it is cited by who it is from and to, and case status counts it apart from the papers',
	static function () use ( $mail_case, $mail_held, $run, $mail_ask ) {
		$case   = array( 'case' => (string) $mail_case );
		lexbunker_add_mail( $mail_case, array( 1002 ) );
		$rows   = array_values( array_filter( $run( 'lexbunker/timeline', $case + array( 'from' => '2031-01-01' ) )['rows'], static fn ( array $row ): bool => 'mail' === $row['event'] ) );
		$listed = implode( ' | ', array_map( static fn ( array $row ): string => "{$row['date']} {$row['title']}", $rows ) );
		if ( '2031-03-10 Hearing on the motion | 2031-03-10 Re: Hearing on the motion — café | 2031-03-12 Adjournment | 2031-03-15 Exhibits for the hearing' !== $listed ) {
			return "The timeline lists the mail as: {$listed}.";
		}
		$reply = $rows[1];
		if ( 'Email from Jane Q Roe to Sam Poe, March 10, 2031, re: Hearing on the motion — café' !== $reply['cite'] || null !== $reply['number'] || ! str_ends_with( $reply['file'], '.eml' ) ) {
			return 'The reply\'s row is ' . wp_json_encode( $reply, JSON_UNESCAPED_UNICODE );
		}
		$read = $run( 'lexbunker/document', $case + array( 'file' => $reply['file'] ) );
		if ( $read['cite'] !== $reply['cite'] || ! str_ends_with( $read['text'], "Thank you. I will be there & will bring the lease.\n\nJane" ) || ! str_contains( $read['text'], 'Cc: clerk@court.example' ) || 1 !== $read['pages'] ) {
			return 'The document tool read: ' . substr( (string) wp_json_encode( $read, JSON_UNESCAPED_UNICODE ), 0, 260 );
		}
		$cited = $run( 'lexbunker/cite', $case + array( 'file' => $reply['file'] ) )['cites'][0];
		$found = $run( 'lexbunker/search', $case + array( 'query' => 'bring lease' ) )['passages'];
		if ( $cited['cite'] !== $reply['cite'] || 1 !== count( $found ) || $found[0]['cite'] !== $reply['cite'] || $found[0]['file'] !== $reply['file'] ) {
			return 'Cited as "' . $cited['cite'] . '"; a search for its words found ' . substr( (string) wp_json_encode( $found, JSON_UNESCAPED_UNICODE ), 0, 200 );
		}
		$status = $run( 'lexbunker/case-status', $case );
		$said   = "{$status['papers']} papers, {$status['other_files']} other files, {$status['messages']} messages, {$status['first_filed']} to {$status['last_filed']}";
		if ( '9 papers, 4 other files, 4 messages, 2024-01-06 to 2024-07-01' !== $said ) {
			return "Case status says: {$said}.";
		}
		$view = $mail_ask( 'GET', '/mail/' . $mail_held()['Hearing on the motion']['id'] )->get_data();
		return 'Hearing on the motion' === ( $view['subject'] ?? '' ) && str_starts_with( (string) $view['text'], 'From: Sam Poe' ) && 2 === count( $view['attachments'] ) && $view['attachments'][0]['paper'] > 0
			? true
			: 'The reader is given: ' . substr( (string) wp_json_encode( $view ), 0, 220 );
	}
);

$check(
	'mail-folder-reread',
	'Mail',
	'Reading the case\'s folder again leaves the mail where it is: nothing is marked as gone, read again or added twice, and no attachment becomes a paper of the folder',
	static function () use ( $mail_case, $mail_held ) {
		$before = wp_json_encode( $mail_held() );
		$papers = count( lexbunker_papers( $mail_case, true ) );
		$again  = lexbunker_import_folder( '/cases/mailed' );
		if ( is_wp_error( $again ) ) {
			return $again->get_error_message();
		}
		if ( $again['added'] || $again['changed'] || 11 !== $again['total'] ) {
			return "A second read added {$again['added']}, changed {$again['changed']} and found {$again['total']} files in the folder.";
		}
		// The reader's version is what sends every paper of the folder to be read again, and the PDFs that came with mail with them; a message is kept as it was written, not read.
		foreach ( lexbunker_paper_ids( $mail_case ) as $id ) {
			update_post_meta( $id, '_lexbunker_reader', '0' );
		}
		$with  = count( lexbunker_paper_ids( $mail_case, '_lexbunker_mail_of' ) );
		$older = lexbunker_import_folder( '/cases/mailed' );
		$gone  = lexbunker_paper_ids( $mail_case, '_lexbunker_gone' );
		$wait  = lexbunker_paper_ids( $mail_case, '_lexbunker_waiting' );
		if ( is_wp_error( $older ) || 11 + $with !== $older['changed'] || $gone || $wait || count( lexbunker_papers( $mail_case, true ) ) !== $papers ) {
			return 'Read with a newer reader, the folder changed ' . ( is_wp_error( $older ) ? $older->get_error_message() : $older['changed'] ) . ' papers, marked ' . count( $gone ) . ' as gone and left ' . count( $wait ) . ' waiting; the case holds ' . count( lexbunker_papers( $mail_case, true ) ) . " papers where it held {$papers}.";
		}
		return wp_json_encode( $mail_held() ) === $before ? true : 'The messages are not as they were before the folder was read again.';
	}
);

$check(
	'mail-survives',
	'Mail',
	'A message added is the site\'s own copy: with Mail\'s store gone it is still read, searched and opened, and a search of the store then says plainly that there is no mail to read',
	static function () use ( $mail_case, $mail_held, $run, $mail_made, $mail_pdfs, $mail_store ) {
		$case = array( 'case' => (string) $mail_case );
		$file = $mail_held()['Adjournment']['file'];
		rename( $mail_made['store'], $mail_made['store'] . '-away' );
		try {
			$read  = $run( 'lexbunker/document', $case + array( 'file' => $file ) );
			$found = $run( 'lexbunker/search', $case + array( 'query' => 'adjourned April' ) )['passages'];
			$kept  = (string) get_post_meta( $mail_held()['Adjournment']['id'], '_lexbunker_path', true );
			if ( ! str_contains( $read['text'], 'adjourned to April 3' ) || 1 !== count( $found ) || ! str_contains( (string) file_get_contents( $kept ), 'Message-ID: <m1003@court.example>' ) ) { // phpcs:ignore
				return 'With the store gone the message read: ' . substr( (string) wp_json_encode( $read ), 0, 200 );
			}
			$none = lexbunker_mail_find( GENERATED_MAIL_COUNSEL, array( 'from' ) );
			$add  = lexbunker_add_mail( $mail_case, array( 12345 ) );
			if ( ! is_wp_error( $none ) || 'lexbunker_mail_none' !== $none->get_error_code() || ! str_contains( $none->get_error_message(), 'Apple Mail keeps no mail on this Mac yet' ) || ! is_wp_error( $add ) ) {
				return 'Asked of a store that is not there, a search said: ' . ( is_wp_error( $none ) ? $none->get_error_message() : 'nothing wrong' ) . '; adding said: ' . ( is_wp_error( $add ) ? $add->get_error_message() : wp_json_encode( $add ) );
			}
			// An index that is there and cannot be read as one.
			mkdir( $mail_made['store'] . '/MailData', 0777, true );
			file_put_contents( $mail_made['store'] . '/' . LEXBUNKER_MAIL_INDEX, 'not an index' ); // phpcs:ignore
			$bad = lexbunker_mail_find( GENERATED_MAIL_COUNSEL, array( 'from' ) );
			if ( ! is_wp_error( $bad ) || 'lexbunker_mail_unread' !== $bad->get_error_code() ) {
				return 'Asked of an index that is not one, a search said: ' . ( is_wp_error( $bad ) ? $bad->get_error_message() : 'nothing wrong' );
			}
			$shut = lexbunker_mail_shut()->get_error_message();
			return str_contains( $shut, 'Full Disk Access' ) && str_contains( $shut, 'System Settings' ) ? true : "What is said when macOS keeps the folder shut: \"{$shut}\"";
		} finally {
			unlink( $mail_made['store'] . '/' . LEXBUNKER_MAIL_INDEX );
			rmdir( $mail_made['store'] . '/MailData' );
			rmdir( $mail_made['store'] );
			rename( $mail_made['store'] . '-away', $mail_made['store'] );
		}
	}
);

$check(
	'mail-cut-short',
	'Mail',
	'A message whose adding ended early, while its PDF was read or before its words were written, is not held: it is left to the request that began it for a few minutes, then added again it is finished, with one paper for it and one for its PDF',
	static function () use ( $mail_case, $mail_held, $pages_of ) {
		global $wpdb;
		$count = static fn (): int => count( lexbunker_papers( $mail_case, true ) );
		$whole = $count();
		$first = $mail_held()['Hearing on the motion'];
		$key   = (string) get_post_meta( $first['id'], '_lexbunker_message_id', true );
		// The request dies as a page is written: the first is a page of the PDF, the second the message's own.
		$at   = '';
		$dies = static function ( $query ) use ( &$at ) {
			if ( preg_match( '/^\s*(INSERT|REPLACE)\b/i', (string) $query ) && str_contains( (string) $query, lexbunker_pages_table() ) && ( 'pdf' === $at || str_contains( (string) $query, 'Subject: Hearing on the motion' ) ) ) {
				throw new RuntimeException( 'The request died.' );
			}
			return $query;
		};
		try {
			foreach ( array( 'pdf', 'words' ) as $at ) {
				$gone = lexbunker_remove_mail( $mail_held()['Hearing on the motion']['id'] );
				if ( is_wp_error( $gone ) || 2 !== count( $gone['removed'] ) ) {
					return 'Removed to begin with: ' . wp_json_encode( $gone );
				}
				add_filter( 'query', $dies );
				$died = false;
				try {
					lexbunker_add_mail( $mail_case, array( 1001 ) );
				} catch ( RuntimeException $e ) {
					$died = true;
				}
				remove_filter( 'query', $dies );
				wp_defer_term_counting( false );
				$half = lexbunker_mail_paper( $mail_case, $key );
				if ( ! $died || ! $half ) {
					return "Cut short at the {$at}, the adding " . ( $died ? 'left no paper.' : 'did not stop.' );
				}
				if ( isset( lexbunker_mail_keys( $mail_case )[ $key ] ) ) {
					return "Cut short at the {$at}, the message counts as held, so a search would not offer it.";
				}
				$soon = lexbunker_add_mail( $mail_case, array( 1001 ) );
				if ( $soon['added'] || $soon['kept'] || 1 !== count( $soon['failed'] ) || ! str_contains( $soon['failed'][0]['why'], 'in a few minutes' ) ) {
					return "Added again at once after the {$at}: " . wp_json_encode( $soon );
				}
				// As it is once the request that began it has had its time.
				$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() - LEXBUNKER_MAIL_BEGUN - 1 ) ), array( 'ID' => $half ) ); // phpcs:ignore
				clean_post_cache( $half );
				$later = lexbunker_add_mail( $mail_case, array( 1001 ) );
				$one   = $mail_held()['Hearing on the motion'] ?? null;
				$pdf   = (int) ( $one['mail']['attachments'][0]['paper'] ?? 0 );
				if ( array( $half ) !== $later['added'] || ! $one || $half !== $one['id'] || ! $pdf || (int) get_post_meta( $pdf, '_lexbunker_mail_of', true ) !== $half || 1 !== $pages_of( array( $half ) ) || ! $pages_of( array( $pdf ) ) || $count() !== $whole ) {
					return "Added again later after the {$at}: " . wp_json_encode( $later ) . ', the case has ' . $count() . " papers where it had {$whole}, and the message is " . substr( (string) wp_json_encode( $one ), 0, 300 );
				}
				$once = lexbunker_add_mail( $mail_case, array( 1001 ) );
				if ( $once['added'] || 1 !== $once['kept'] ) {
					return 'Whole again and added once more: ' . wp_json_encode( $once );
				}
			}
			return true;
		} finally {
			remove_filter( 'query', $dies );
			wp_defer_term_counting( false );
		}
	}
);

$check(
	'mail-remove',
	'Mail',
	'Removing a message takes its paper, its page, the PDFs that came with it and the site\'s copies, and nothing else; forgetting the case takes the rest and leaves the site\'s folder empty',
	static function () use ( $mail_case, $mail_held, $mail_ask, $pages_of ) {
		$one   = $mail_held()['Hearing on the motion'];
		$pdf   = (int) $one['mail']['attachments'][0]['paper'];
		$kept  = dirname( (string) get_post_meta( $one['id'], '_lexbunker_path', true ) );
		$other = count( lexbunker_papers( $mail_case, true ) );
		$gone  = $mail_ask( 'DELETE', '/mail/' . $one['id'] );
		if ( 200 !== $gone->get_status() || array( $pdf, $one['id'] ) !== $gone->get_data()['removed'] ) {
			return 'Removing it answered ' . $gone->get_status() . ': ' . wp_json_encode( $gone->get_data() );
		}
		if ( get_post( $one['id'] ) || get_post( $pdf ) || $pages_of( array( $one['id'], $pdf ) ) || is_dir( $kept ) || count( lexbunker_papers( $mail_case, true ) ) !== $other - 2 ) {
			return 'Afterwards the message, its PDF, their pages or the folder ' . basename( $kept ) . ' were still there, or the case lost more than the two.';
		}
		if ( 404 !== $mail_ask( 'DELETE', '/mail/' . lexbunker_paper_by_number( $mail_case, 5 )['id'] )->get_status() || ! lexbunker_paper_by_number( $mail_case, 5 ) ) {
			return 'A paper of the folder could be removed as if it were mail.';
		}
		// Found again, it can be added again.
		$back = lexbunker_add_mail( $mail_case, array( 1001 ) );
		if ( 1 !== count( $back['added'] ) ) {
			return 'Added again after it was removed: ' . wp_json_encode( $back );
		}
		$folder = lexbunker_mail_folder();
		lexbunker_forget_case( $mail_case );
		$left = array_diff( scandir( $folder ), array( '.', '..', '.htaccess', 'index.php' ) );
		return $left ? 'With the case forgotten, the site still keeps: ' . implode( ', ', $left ) . '.' : true;
	}
);

// The tools that read the mail a case holds.
require __DIR__ . '/lib/mail-tools-checks.php';
require __DIR__ . '/lib/mail-update-checks.php';
// A message Mail's index names no Message-ID for.
require __DIR__ . '/lib/mail-key-checks.php';
// The addresses a case never takes mail from.
require __DIR__ . '/lib/mail-never-checks.php';
// Papers an older reader read, read again: court papers by opening the case or a command, and the PDFs that came with mail.
require __DIR__ . '/lib/reread-checks.php';
// A case is not removed while its folder is being read.
require __DIR__ . '/lib/forget-checks.php';
require __DIR__ . '/lib/utf8-checks.php';
require __DIR__ . '/lib/missing-checks.php';
require __DIR__ . '/lib/downloads-checks.php';
// The court's orders and the notices of entry its list ties to them.
require __DIR__ . '/lib/orders-checks.php';
require __DIR__ . '/lib/kind-checks.php';
// The Trial set, by kind and by a person's word.
require __DIR__ . '/lib/trial-checks.php';
// Starting the site with the Mac, on made-up facts and folders of the checks' own.
require __DIR__ . '/lib/login-item-checks.php';

// How search finds, ranks and quotes, on mail of its own.
require __DIR__ . '/lib/search-checks.php';
// The copy of a page's words a search looks through, and the one place a page is written.
require __DIR__ . '/lib/fold-checks.php';

// The browser's half adds mail to the case it opens on, from the same store, made afresh.
remove_filter( 'lexbunker_mail_store', $mail_store );
lexbunker_generated_mail_store( $mail_made['store'], array( (string) ( glob( '/cases/nyscef/*_5.pdf' )[0] ?? '' ), '/cases/nyscef/notes.pdf' ) );

// An exported mailbox, the other way mail comes in.
require __DIR__ . '/lib/mailbox-checks.php';

/* ---- The documentation ---- */

// bin/docs.php as a library: it builds the pages and writes nothing.
define( 'LEXBUNKER_DOCS_LIBRARY', true );
require_once __DIR__ . '/docs.php';
$docs = lexbunker_docs_build( dirname( __DIR__ ) );

$check(
	'docs-current',
	'Documentation',
	'The pages in docs/ are the ones the code gives now',
	static function () use ( $docs ) {
		$folder = dirname( __DIR__ ) . '/docs';
		foreach ( $docs['pages'] as $path => $page ) {
			if ( ! is_readable( "{$folder}/{$path}" ) ) {
				return "docs/{$path} is missing. Run node bin/docs.mjs.";
			}
			$kept = explode( "\n", (string) file_get_contents( "{$folder}/{$path}" ) ); // phpcs:ignore
			foreach ( explode( "\n", $page ) as $at => $line ) {
				if ( ( $kept[ $at ] ?? null ) !== $line ) {
					return "docs/{$path} differs from the code at line " . ( $at + 1 ) . ", which is now: \"" . substr( $line, 0, 120 ) . '". Run node bin/docs.mjs.';
				}
			}
			if ( count( $kept ) !== substr_count( $page, "\n" ) + 1 ) {
				return "docs/{$path} goes on past what the code gives. Run node bin/docs.mjs.";
			}
		}
		$stale = array_diff( lexbunker_docs_written( $folder ), array_keys( $docs['pages'] ) );
		return $stale ? 'docs/' . reset( $stale ) . ' is a page the code no longer gives. Run node bin/docs.mjs.' : true;
	}
);

$check(
	'docs-whole',
	'Documentation',
	'Every function, constant, command, tool, route, meta key and hook says what it is',
	static function () use ( $docs ) {
		return $docs['holes'] ? $docs['holes'][0] . ( count( $docs['holes'] ) > 1 ? ' And ' . ( count( $docs['holes'] ) - 1 ) . ' more.' : '' ) : true;
	}
);

/* ---- A large case ---- */

$check(
	'large-case',
	'Large cases',
	sprintf( 'A case of %s papers lists in at most %d queries, searches in at most %d and lists its orders in at most %d, however many papers it has', number_format( SCORECARD_LARGE_PAPERS ), SCORECARD_LIST_QUERIES, SCORECARD_SEARCH_QUERIES, SCORECARD_ORDERS_QUERIES ),
	static function () use ( $run ) {
		global $wpdb;
		$term = wp_insert_term( 'Large v. Case', LEXBUNKER_CASE );
		$id   = (int) $term['term_id'];
		update_term_meta( $id, 'court', 'nyscef' );
		// Plain rows, many to a statement, not wp_insert_post(): the check is of reading a large case, not of making one.
		$tt_id = (int) $term['term_taxonomy_id'];
		$write = static function ( string $table, string $columns, array $rows ) use ( $wpdb ): void {
			foreach ( array_chunk( $rows, SCORECARD_SEED_ROWS ) as $chunk ) {
				$wpdb->query( "INSERT INTO {$table} ({$columns}) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore
			}
		};
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore
		$posts = array();
		for ( $n = 1; $n <= SCORECARD_LARGE_PAPERS; $n++ ) {
			$posts[] = sprintf( "('%s', 'publish', 'AFFIRMATION', 'large-%d')", LEXBUNKER_PAPER, $n );
		}
		$write( $wpdb->posts, 'post_type, post_status, post_title, post_name', $posts );
		// A paragraph to a page: with this many papers the case holds as many words as a thousand long ones.
		$body  = str_repeat( 'The undersigned affirms the following under penalty of perjury. ', 8 );
		$meta  = array();
		$terms = array();
		$pages = array();
		// phpcs:ignore
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_name LIKE %s", LEXBUNKER_PAPER, 'large-%' ) ) as $post ) {
			$paper = (int) $post->ID;
			$n     = (int) substr( $post->post_name, strlen( 'large-' ) );
			foreach ( array( 'path' => "/cases/large/{$n}.pdf", 'number' => $n, 'filed' => '2024-01-01', 'pages' => 2, 'unread' => 0 ) as $key => $value ) {
				$meta[] = sprintf( "(%d, '_lexbunker_%s', '%s')", $paper, $key, $value );
			}
			$terms[] = sprintf( '(%d, %d)', $paper, $tt_id );
			foreach ( array( 1, 2 ) as $page ) {
				$pages[] = sprintf( "(%d, %d, 'text', '%s')", $paper, $page, $body . ( 777 === $n ? 'quokka' : '' ) );
			}
		}
		$write( $wpdb->postmeta, 'post_id, meta_key, meta_value', $meta );
		$write( $wpdb->term_relationships, 'object_id, term_taxonomy_id', $terms );
		$write( lexbunker_pages_table(), 'paper_id, page, source, body', $pages );
		$wpdb->update( $wpdb->term_taxonomy, array( 'count' => SCORECARD_LARGE_PAPERS ), array( 'term_taxonomy_id' => $tt_id ) ); // phpcs:ignore
		$wpdb->query( 'COMMIT' ); // phpcs:ignore
		wp_cache_flush();

		$asked = $wpdb->num_queries;
		$start = microtime( true );
		$rows  = lexbunker_papers( $id );
		$list  = $wpdb->num_queries - $asked;
		wp_cache_flush();
		$asked = $wpdb->num_queries;
		$found = $run(
			'lexbunker/search',
			array(
				'case'  => (string) $id,
				'query' => 'quokka',
			)
		);
		$search = $wpdb->num_queries - $asked;
		// A word on every page is read in several batches: every page is found, and none twice.
		$every = $run(
			'lexbunker/search',
			array(
				'case'  => (string) $id,
				'query' => 'affirms',
			)
		);
		if ( is_wp_error( $every ) || 2 * SCORECARD_LARGE_PAPERS !== (int) ( $every['total'] ?? 0 ) || SCORECARD_LARGE_PAPERS !== (int) ( $every['total_papers'] ?? 0 ) ) {
			return 'A word on every page of the large case was found on ' . ( is_wp_error( $every ) ? $every->get_error_message() : "{$every['total']} pages of {$every['total_papers']} papers" ) . ', not on all ' . ( 2 * SCORECARD_LARGE_PAPERS ) . ' of ' . SCORECARD_LARGE_PAPERS . '.';
		}
		wp_cache_flush();
		$asked  = $wpdb->num_queries;
		$orders = $run( 'lexbunker/orders', array( 'case' => (string) $id ) );
		$listed = $wpdb->num_queries - $asked;
		$took   = (int) round( 1000 * ( microtime( true ) - $start ) );
		if ( SCORECARD_LARGE_PAPERS !== count( $rows ) || 2 !== count( $found['passages'] ) ) {
			return 'Listed ' . count( $rows ) . ' papers and found ' . count( $found['passages'] ) . ' pages.';
		}
		if ( SCORECARD_LARGE_PAPERS !== $rows[ SCORECARD_LARGE_PAPERS - 1 ]['number'] || 'NYSCEF Doc. No. 777 at 1' !== $found['passages'][0]['cite'] ) {
			return "The last paper listed is number {$rows[ SCORECARD_LARGE_PAPERS - 1 ]['number']} and the first page found is {$found['passages'][0]['cite']}.";
		}
		if ( $list > SCORECARD_LIST_QUERIES || $search > SCORECARD_SEARCH_QUERIES || $listed > SCORECARD_ORDERS_QUERIES || ! is_array( $orders ) || array() !== $orders['orders'] ) {
			return "The list made {$list} queries, the search {$search} and the orders {$listed}.";
		}
		return $took <= SCORECARD_CEILING_MS ? true : "The list and the search made {$list} and {$search} queries, and together took {$took} ms.";
	}
);

$check(
	'search-same',
	'Large cases',
	'A case\'s papers are listed, and searched, exactly as WordPress\'s own way of fetching them and their meta would list and search them: every paper and its fields, every page found, its order, its passage and what the search tool answers',
	static function () use ( $run ) {
		$queries = array( 'temporary custody granted', '"temporary custody"', 'adjourned', 'custody', 'filing', 'quokka', 'zebra' );
		// Both ways, each from an empty cache: as the plugin fetches papers, and with a filter on how meta is fetched and read, under which it leaves that to WordPress.
		$answers = static function ( bool $core ) use ( $run, $queries ): array {
			$out = array();
			if ( $core ) {
				add_filter( 'update_post_metadata_cache', '__return_null' );
				add_filter( 'get_post_metadata', '__return_null' );
			}
			foreach ( lexbunker_cases() as $case ) {
				wp_cache_flush();
				$out[ "{$case['id']} papers" ] = wp_json_encode( lexbunker_papers( $case['id'], true ) );
				foreach ( $queries as $query ) {
					wp_cache_flush();
					$out[ "{$case['id']} {$query}" ] = wp_json_encode( $run( 'lexbunker/search', array( 'case' => (string) $case['id'], 'query' => $query ) ) );
				}
			}
			remove_filter( 'update_post_metadata_cache', '__return_null' );
			remove_filter( 'get_post_metadata', '__return_null' );
			return $out;
		};
		$plugin = $answers( false );
		$wrong  = array_keys( array_diff_assoc( $answers( true ), $plugin ) );
		if ( $wrong ) {
			return 'Fetched as WordPress fetches them, these answered otherwise: ' . implode( ', ', $wrong ) . '.';
		}
		// Every other paper of the large case: asked by the case's term, the pages of the papers left out are passed over, and what is found is what naming each paper finds.
		$large  = get_term_by( 'name', 'Large v. Case', LEXBUNKER_CASE );
		$papers = $large ? array_column( lexbunker_papers( $large->term_id ), null, 'id' ) : array();
		$half   = array_filter( $papers, static fn ( array $paper ): bool => 0 === $paper['number'] % 2 );
		foreach ( array( 'affirms', 'quokka', '"penalty of perjury"', 'zebra' ) as $query ) {
			$terms = lexbunker_search_terms( $query );
			$named = lexbunker_search_pages( $half, $terms, LEXBUNKER_SEARCH_LIMIT );
			if ( count( $half ) <= LEXBUNKER_SEARCH_NAMED || lexbunker_search_pages( $half, $terms, LEXBUNKER_SEARCH_LIMIT, 0, 0, $large->term_id ) !== $named ) {
				return 'Searching ' . count( $half ) . ' papers of the large case for ' . $query . ' by the case\'s term found what naming each paper did not.';
			}
			// A word on every page is found on every page of the half searched, and on none of the other half.
			if ( 'affirms' === $query && 2 * count( $half ) !== $named['total'] ) {
				return 'A word on every page was found on ' . $named['total'] . ' pages of the ' . count( $half ) . ' papers searched.';
			}
		}
		return true;
	}
);

/* ---- What an agent has read ---- */

// An answer as the MCP Adapter hands it on once a tool has given it: to this plugin's server, or to another's.
$reads_server = static function ( string $id ): object {
	return new class( $id ) {
		/** The server's id. @var string */
		private string $id;

		/**
		 * Keeps the id.
		 *
		 * @param string $id The server's id.
		 */
		public function __construct( string $id ) {
			$this->id = $id;
		}

		/** The server's id, as the adapter's own server gives it. */
		public function get_server_id(): string {
			return $this->id;
		}
	};
};
$reads_over   = static function ( string $tool, array $input, string $server = 'lexbunker' ) use ( $reads_server ) {
	$answer = wp_get_ability( 'lexbunker/' . $tool )->execute( $input );
	return apply_filters( 'mcp_adapter_tool_call_result', $answer, $input, 'lexbunker-' . $tool, null, $reads_server( $server ) );
};
$reads_ask    = static function ( string $method, array $params = array(), bool $signed = true ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/' . LEXBUNKER_REST . '/reads' );
	$request->set_query_params( $params );
	if ( $signed ) {
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	}
	return rest_do_request( $request );
};

$check(
	'reads-kept',
	'What an agent has read',
	'Each answer a tool gives over MCP is written down as what was asked, with the paper and page of a page read; an answer on the screen or the command line, an error and another plugin\'s server write nothing',
	static function () use ( $run, $case, $nyscef, $reads_over ) {
		global $wpdb;
		$table = lexbunker_reads_table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore
			return 'The reads table was not made.';
		}
		lexbunker_clear_reads();
		// As the screen and the command line ask: the tool's own function, not through MCP.
		$run( 'lexbunker/document', $case + array( 'number' => 5 ) );
		$run( 'lexbunker/search', $case + array( 'query' => 'temporary custody' ) );
		// Refused, and asked of a server that is not this plugin's.
		$reads_over( 'document', $case + array( 'number' => 9999 ) );
		$reads_over( 'document', $case + array( 'number' => 5 ), 'another-plugin' );
		if ( lexbunker_reads_count() ) {
			return 'Lines were written for what was not an answer over MCP: ' . wp_json_encode( array_column( lexbunker_reads(), 'said' ) ) . '.';
		}
		$before = wp_json_encode( $run( 'lexbunker/document', $case + array( 'number' => 5 ) ) );
		$answer = $reads_over( 'document', $case + array( 'number' => 5 ) );
		if ( wp_json_encode( $answer ) !== $before ) {
			return 'Writing the line changed the answer.';
		}
		$reads_over( 'document', $case + array( 'file' => 'notes.pdf' ) );
		$reads_over( 'search', $case + array( 'query' => "temporary \n custody" ) );
		$reads_over(
			'timeline',
			$case + array(
				'from' => '2024-01-01',
				'to'   => '2024-06-30',
			)
		);
		$reads_over( 'cite', $case + array( 'numbers' => array( 5, 6 ) ) );
		$reads_over( 'case-status', $case );
		$said = array_reverse( array_column( lexbunker_reads(), 'said' ) );
		$want = array(
			'read NYSCEF Doc. No. 5 at 1',
			'read notes.pdf at 1',
			'searched “temporary custody”',
			'looked at the timeline, 2024-01-01 to 2024-06-30',
			'cited NYSCEF Doc. No. 5; NYSCEF Doc. No. 6',
			'asked where the case stands',
		);
		if ( $said !== $want ) {
			return 'The lines say ' . wp_json_encode( $said, JSON_UNESCAPED_UNICODE ) . '.';
		}
		$rows  = array_reverse( lexbunker_reads() );
		$five  = lexbunker_paper_by_number( $nyscef['case'], 5 );
		$named = lexbunker_find_case( (string) $nyscef['case'] )['name'];
		if ( $rows[0]['paper'] !== $five['id'] || 1 !== $rows[0]['page'] || 0 !== $rows[2]['paper'] || $rows[0]['case'] !== $named || $rows[0]['case_id'] !== $nyscef['case'] || abs( time() - $rows[0]['at'] ) > 60 ) {
			return 'The page read is kept as ' . wp_json_encode( $rows[0] ) . ' and the search as ' . wp_json_encode( $rows[2] ) . '.';
		}
		// Nothing of an answer is kept: the words of the page read are nowhere in the table.
		$held = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE said LIKE %s', $table, '%ORDERED that%' ) ); // phpcs:ignore
		return '0' === (string) $held ? true : 'The words of a page read are kept in the reads table.';
	}
);

$check(
	'presence-agent-row',
	'What an agent has read',
	'Each answer kept over MCP writes one row in the Presence API room ' . LEXBUNKER_PRESENCE_ROOM . ' for the person the agent signs in as, with nothing in it; an error and another plugin\'s server write none, and the screen is told an agent is reading only while a row from the last ' . LEXBUNKER_AGENT_HERE . ' seconds names its own person',
	static function () use ( $case, $reads_over, $reads_ask ) {
		if ( '' !== lexbunker_presence_missing() ) {
			return 'The Presence API is not ready here: ' . lexbunker_presence_missing() . '.';
		}
		$user  = get_current_user_id();
		$mine  = LEXBUNKER_AGENT_CLIENT . $user;
		$other = LEXBUNKER_AGENT_CLIENT . ( $user + 1000 );
		$rows  = static fn (): array => array_map( static fn ( $row ): array => (array) $row, wp_get_presence( LEXBUNKER_PRESENCE_ROOM, array( 'client_prefix' => LEXBUNKER_AGENT_CLIENT ) ) );
		$clear = static function () use ( $rows ): void {
			foreach ( $rows() as $row ) {
				wp_remove_presence( LEXBUNKER_PRESENCE_ROOM, $row['client_id'] );
			}
		};
		$clear();
		lexbunker_clear_reads();
		$said = array( 'before' => $reads_ask( 'GET' )->get_data()['reading'] ?? 'missing' );
		// Refused, and asked of a server that is not this plugin's.
		$reads_over( 'document', $case + array( 'number' => 9999 ) );
		$reads_over( 'document', $case + array( 'number' => 5 ), 'another-plugin' );
		$said['rows after an error and another server'] = count( $rows() );
		$reads_over( 'document', $case + array( 'number' => 5 ) );
		$written = $rows();
		$said['rows after an answer'] = array_map( static fn ( array $row ): array => array( $row['client_id'], (int) $row['user_id'], $row['data'] ), $written );
		$told = $reads_ask( 'GET' )->get_data();
		$said['told']    = $told['reading'] ?? 'missing';
		$said['answers'] = implode( ',', array_keys( $told ) );
		// A row from longer ago than the window, whatever its own expiry, does not count.
		$clear();
		wp_set_presence(
			LEXBUNKER_PRESENCE_ROOM,
			$mine,
			array(),
			array(
				'user_id'    => $user,
				'date_gmt'   => gmdate( 'Y-m-d H:i:s', time() - LEXBUNKER_AGENT_HERE - 1 ),
				'expires_in' => 3 * LEXBUNKER_AGENT_HERE,
			)
		);
		$said['told of a row from before the window'] = $reads_ask( 'GET' )->get_data()['reading'] ?? 'missing';
		// Nor does a row whose client ID names someone other than the person it was written for.
		$clear();
		wp_set_presence( LEXBUNKER_PRESENCE_ROOM, $other, array(), array( 'user_id' => $user ) );
		$said['told of a row that names another person'] = $reads_ask( 'GET' )->get_data()['reading'] ?? 'missing';
		$clear();
		lexbunker_clear_reads();
		$want = array(
			'before'                                  => false,
			'rows after an error and another server'  => 0,
			'rows after an answer'                    => array( array( $mine, $user, array() ) ),
			'told'                                    => true,
			'answers'                                 => 'last,ago,reading,kept,rows',
			'told of a row from before the window'    => false,
			'told of a row that names another person' => false,
		);
		return $want === $said ? true : 'Found ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'presence-not-ready',
	'What an agent has read',
	'While the Presence API records nothing, LexBunker\'s tools refuse before anything is read and no line is kept, another plugin\'s server is let through, the front page says what to do, and the doctor says why',
	static function () use ( $case, $reads_over, $reads_server ) {
		$off = static fn (): bool => false;
		add_filter( 'wp_presence_recording_enabled', $off );
		try {
			lexbunker_clear_reads();
			$asked = $case + array( 'number' => 5 );
			$said  = array( 'missing' => lexbunker_presence_missing() );
			$ours  = apply_filters( 'mcp_adapter_pre_tool_call', $asked, 'lexbunker-document', null, $reads_server( 'lexbunker' ) );
			$said['ours']    = is_wp_error( $ours ) ? $ours->get_error_code() : 'let through';
			$said['another'] = apply_filters( 'mcp_adapter_pre_tool_call', $asked, 'another-document', null, $reads_server( 'another-plugin' ) ) === $asked ? 'let through' : 'refused';
			$said['lines']   = lexbunker_reads_count();
			ob_start();
			lexbunker_render_not_ready( lexbunker_presence_missing() );
			$page = (string) ob_get_clean();
			$said['page'] = array(
				str_contains( $page, '<h1>LexBunker needs the Presence API plugin</h1>' ),
				str_contains( $page, 'Record who is working where in the admin' ),
				str_contains( $page, esc_url( admin_url( 'options-general.php' ) ) ),
				1 === substr_count( $page, '<main' ),
			);
			$doctor = array_column( lexbunker_doctor(), 'answer', 'key' );
			$said['doctor'] = str_starts_with( $doctor['presence'] ?? '', 'recording nothing' );
		} finally {
			remove_filter( 'wp_presence_recording_enabled', $off );
		}
		$said['after'] = lexbunker_presence_missing();
		$want = array(
			'missing' => 'off',
			'ours'    => 'lexbunker_presence_missing',
			'another' => 'let through',
			'lines'   => 0,
			'page'    => array( true, true, true, true ),
			'doctor'  => true,
			'after'   => '',
		);
		return $want === $said ? true : 'Found ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'reads-cap',
	'What an agent has read',
	'Only the newest ' . LEXBUNKER_READS_KEPT . ' lines are kept, and two written at the same moment are both there',
	static function () {
		lexbunker_clear_reads();
		$line = array(
			'tool'    => 'search',
			'case_id' => 0,
			'case'    => '',
			'paper'   => 0,
			'page'    => 0,
			'said'    => '',
		);
		$ids  = array();
		for ( $i = 1; $i <= LEXBUNKER_READS_KEPT + 10; $i++ ) {
			$ids[] = lexbunker_keep_read( array( 'said' => "searched “{$i}”" ) + $line, 1000 );
		}
		$kept = lexbunker_reads();
		lexbunker_clear_reads();
		if ( LEXBUNKER_READS_KEPT !== count( $kept ) || end( $ids ) !== $kept[0]['id'] || 'searched “11”' !== end( $kept )['said'] ) {
			return count( $kept ) . ' lines are kept, from "' . end( $kept )['said'] . '" to "' . $kept[0]['said'] . '".';
		}
		return count( array_unique( $ids ) ) === count( $ids ) && ! in_array( 0, $ids, true ) ? true : 'Some lines written at one moment were not kept apart.';
	}
);

$check(
	'reads-in-person',
	'What an agent has read',
	'The lines are shown to a person at the screen and cleared by one: an application password is refused both, so is a request the screen did not sign, and no tool reaches them',
	static function () use ( $case, $reads_over, $reads_ask ) {
		global $wp_rest_application_password_uuid;
		$guards = array();
		foreach ( rest_get_server()->get_routes( LEXBUNKER_REST ) as $route => $handlers ) {
			foreach ( str_contains( $route, '/reads' ) ? $handlers : array() as $handler ) {
				$guards[] = $route . ' ' . implode( '+', array_keys( $handler['methods'] ) ) . ' ' . $handler['permission_callback'];
			}
		}
		sort( $guards );
		if ( array( '/lexbunker/v1/reads DELETE lexbunker_can_clear_reads', '/lexbunker/v1/reads GET lexbunker_can_see_reads' ) !== $guards ) {
			return 'The reads routes and their guards are: ' . implode( '; ', $guards ) . '.';
		}
		lexbunker_clear_reads();
		$none = $reads_ask( 'GET' )->get_data();
		$reads_over( 'search', $case + array( 'query' => 'custody' ) );
		$reads_over( 'document', $case + array( 'number' => 5 ) );
		$poll = $reads_ask( 'GET' )->get_data();
		$list = $reads_ask( 'GET', array( 'rows' => 50 ) )->get_data();
		if ( null !== $none['last'] || null !== $none['ago'] || 0 !== $none['kept'] || 'read NYSCEF Doc. No. 5 at 1' !== ( $poll['last']['said'] ?? '' ) || $poll['ago'] > 60 || array() !== $poll['rows'] || 2 !== $poll['kept'] || array( 'read NYSCEF Doc. No. 5 at 1', 'searched “custody”' ) !== array_column( $list['rows'], 'said' ) ) {
			return 'With nothing read the screen was told ' . wp_json_encode( $none ) . ', then ' . wp_json_encode( $poll ) . ', and listed ' . wp_json_encode( array_column( $list['rows'], 'said' ) ) . '.';
		}
		$said = array();
		try {
			// As WordPress marks a request that signed in with an application password, which is what an agent has.
			$wp_rest_application_password_uuid = 'scorecard';
			$said['application password, see']   = $reads_ask( 'GET' )->get_status();
			$said['application password, clear'] = $reads_ask( 'DELETE' )->get_status();
		} finally {
			$wp_rest_application_password_uuid = null;
		}
		$said['not signed, see']   = $reads_ask( 'GET', array(), false )->get_status();
		$said['not signed, clear'] = $reads_ask( 'DELETE', array(), false )->get_status();
		$said['kept after those']  = lexbunker_reads_count();
		$said['signed, clear']     = $reads_ask( 'DELETE' )->get_data();
		$said['kept after that']   = lexbunker_reads_count();
		$want                      = array(
			'application password, see'   => 403,
			'application password, clear' => 403,
			'not signed, see'             => 403,
			'not signed, clear'           => 403,
			'kept after those'            => 2,
			'signed, clear'               => array( 'cleared' => 2 ),
			'kept after that'             => 0,
		);
		if ( $said !== $want ) {
			return 'The routes answered ' . wp_json_encode( $said ) . '.';
		}
		$tools = wp_json_encode( lexbunker_tools() );
		return count( lexbunker_tools() ) === count( SCORECARD_TOOLS ) && ! str_contains( $tools, 'lexbunker_reads' ) && ! preg_match( '/has read|reads table/i', $tools ) ? true : 'A tool names what an agent has read.';
	}
);

$check(
	'cli-reads',
	'What an agent has read',
	'`wp lexbunker reads` lists the lines newest first, a case\'s alone when one is named, and --clear removes them; nothing the command line asks is itself written down',
	static function () use ( $case, $reads_over, $wp, $rows ) {
		lexbunker_clear_reads();
		$reads_over( 'search', $case + array( 'query' => 'custody' ) );
		$reads_over( 'case-status', array( 'case' => 'no such case' ) );
		$reads_over( 'document', $case + array( 'number' => 5 ) );
		$wp( 'document 5 --case=' . $case['case'] );
		$all = $rows( 'reads --format=json' );
		$one = $rows( 'reads ' . $case['case'] . ' --format=json' );
		if ( ! is_array( $all ) || ! is_array( $one ) ) {
			return is_array( $all ) ? $one : $all;
		}
		if ( array( 'read NYSCEF Doc. No. 5 at 1', 'searched “custody”' ) !== array_column( $all, 'agent' ) || $one !== $all || array( 'when', 'case', 'agent' ) !== array_keys( $all[0] ) || ! preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $all[0]['when'] ) ) {
			return 'The command listed ' . wp_json_encode( $all, JSON_UNESCAPED_UNICODE ) . '.';
		}
		$cleared = $wp( 'reads ' . $case['case'] . ' --clear' );
		return 0 === $cleared->return_code && str_contains( $cleared->stdout, '2 lines removed.' ) && 0 === lexbunker_reads_count() ? true : 'Clearing printed "' . trim( $cleared->stdout . $cleared->stderr ) . '" and left ' . lexbunker_reads_count() . ' lines.';
	}
);

/* ---- Connecting an agent ---- */

$check(
	'connect-http',
	'MCP tools',
	'On plain http, a site not marked local is told what to add to wp-config.php in place of the button',
	static function () {
		// This runs before the blueprint marks the site local, so it is as a plain http://localhost WordPress is.
		if ( is_ssl() || 'local' === wp_get_environment_type() ) {
			return 'This WordPress is on https or already marked local, so the sentence could not be seen.';
		}
		$connect = lexbunker_connect();
		if ( rest_url( 'lexbunker/mcp' ) !== $connect['address'] || ! preg_match( '/^lexbunker-[a-z0-9-]+$/', $connect['server'] ) ) {
			return "The settings would name the server {$connect['server']} at {$connect['address']}.";
		}
		return str_contains( $connect['blocked'], "define( 'WP_ENVIRONMENT_TYPE', 'local' );" ) && str_contains( $connect['blocked'], 'wp-config.php' ) ? true : "It says: \"{$connect['blocked']}\"";
	}
);

$check(
	'agent-password-locks',
	'MCP tools',
	'The password "Connect an agent…" makes, known by its mark or, made before the mark, by its name, is refused as it signs in to XML-RPC and before any REST route but the MCP server answers it; a password the person made for something else is not limited',
	static function () {
		global $wp_rest_application_password_uuid, $wp_rest_application_password_status;
		$user = get_userdata( 1 );
		$made = array(
			'agent'  => WP_Application_Passwords::create_new_application_password(
				$user->ID,
				array(
					'name'   => LEXBUNKER_AGENT_PASSWORD_NAMES[0],
					'app_id' => LEXBUNKER_AGENT_APP_ID,
				)
			),
			'before' => WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => LEXBUNKER_AGENT_PASSWORD_NAMES[1] ) ),
			'own'    => WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => 'Example backup' ) ),
		);
		foreach ( $made as $one ) {
			if ( is_wp_error( $one ) ) {
				return $one->get_error_message();
			}
		}
		// For the checks bin/scorecard.mjs makes over HTTP once the blueprint has marked the site local, where WordPress takes application passwords.
		file_put_contents( '/scorecard/agent-passwords.json', wp_json_encode( array( 'user' => $user->user_login ) + array_map( static fn ( $one ) => $one[0], $made ) ) ); // phpcs:ignore
		$said = array();
		$yes  = static fn () => true;
		$was  = get_current_user_id();
		try {
			// As XML-RPC signs a password in: an API request that is not a REST one, on a site that takes application passwords.
			add_filter( 'application_password_is_api_request', $yes );
			add_filter( 'wp_is_application_passwords_available', $yes );
			add_filter( 'wp_is_application_passwords_available_for_user', $yes );
			foreach ( $made as $key => $one ) {
				$signed                    = wp_authenticate_application_password( null, $user->user_login, $one[0] );
				$said[ "{$key}, XML-RPC" ] = is_wp_error( $signed ) ? $signed->get_error_code() : 'signed in';
			}
			// As a REST request signed in with each, asked for who it is.
			wp_set_current_user( $user->ID );
			foreach ( $made as $key => $one ) {
				$wp_rest_application_password_uuid = $one[1]['uuid'];
				$said[ "{$key}, users/me" ]        = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/me' ) )->get_status();
				$presence                          = new WP_REST_Request( 'GET', '/wp-presence/v1/presence' );
				$presence->set_query_params( array( 'room' => LEXBUNKER_PRESENCE_ROOM ) );
				$said[ "{$key}, presence" ] = rest_do_request( $presence )->get_status();
			}
		} finally {
			remove_filter( 'application_password_is_api_request', $yes );
			remove_filter( 'wp_is_application_passwords_available', $yes );
			remove_filter( 'wp_is_application_passwords_available_for_user', $yes );
			$wp_rest_application_password_uuid   = null;
			$wp_rest_application_password_status = null;
			wp_set_current_user( $was );
		}
		$want = array(
			'agent, XML-RPC'   => 'lexbunker_agent_only',
			'before, XML-RPC'  => 'lexbunker_agent_only',
			'own, XML-RPC'     => 'signed in',
			'agent, users/me'  => 403,
			'agent, presence'  => 403,
			'before, users/me' => 403,
			'before, presence' => 403,
			'own, users/me'    => 200,
			'own, presence'    => 200,
		);
		return $want === $said ? true : 'Found ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'mailed-list-not-the-courts',
	'Reading a case',
	'A PDF that came with a message is never taken for the court\'s Document List, whether it is read now or was kept as one before',
	static function () {
		$read = lexbunker_import_folder( '/cases/gone' );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		$dir  = lexbunker_mail_folder( true ) . '/scorecard-list';
		wp_mkdir_p( $dir );
		$copy = $dir . '/Document List.pdf';
		copy( '/cases/gone/Document List.pdf', $copy );
		try {
			$before = lexbunker_court_list( $case );
			$id     = lexbunker_import_paper( $copy, $case, 0, '' );
			update_post_meta( $id, '_lexbunker_mail_of', 1 );
			$kept = metadata_exists( 'post', $id, '_lexbunker_list' );
			// A list kept from a mail file by an earlier release.
			update_post_meta( $id, '_lexbunker_list', array( 99 => array( 'title' => 'Mailed' ) ) );
			$after = lexbunker_court_list( $case, null );
		} finally {
			lexbunker_forget_case( $case );
			wp_delete_file( $copy );
		}
		if ( $kept ) {
			return 'A mailed Document List was kept as the court\'s list.';
		}
		return $before === $after && ! isset( $after[99] ) ? true : 'A list kept on a mailed paper was taken as the court\'s.';
	}
);

$check(
	'search-fold-true',
	'Search',
	'After every check above, no page left in the record has a copy of its words that differs from its words folded now',
	static function () {
		global $wpdb;
		$wrong = 0;
		$seen  = 0;
		// phpcs:ignore -- the check reads the columns the plugin wrote.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT paper_id, page, body, folded FROM %i WHERE folded IS NOT NULL', lexbunker_pages_table() ), ARRAY_A ) as $row ) {
			++$seen;
			$wrong += lexbunker_fold( (string) $row['body'] ) === (string) $row['folded'] ? 0 : 1;
		}
		return $seen && ! $wrong ? true : "{$wrong} of {$seen} pages have a copy that is not their words folded.";
	}
);

WP_CLI::success( count( $checks ) . ' checks written.' );
