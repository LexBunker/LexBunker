<?php
/**
 * The scorecard's checks of a case made from part of a folder, the way a
 * person's Downloads folder holds one (includes/downloads.php), required by
 * bin/scorecard.php after the missing-paper checks: `$check`, `$wp` and `$rows`
 * are theirs. The folders are made here, in the site's temporary folder,
 * from copies of the PDFs of the made-up cases at /cases: Roe v. Roe's papers
 * (some of them), Acme's, Lee's, a refiled action with Roe's caption, the
 * Document List under a name that says nothing of the case, another case's
 * list, and PDFs that are no court's.
 *
 * @package LexBunker
 */

$dl_base = get_temp_dir() . 'lexbunker-downloads-' . wp_generate_password( 8, false );
$dl_roe  = 'I2099000123';
$dl_acme = 'I2099000222';
$dl_lee  = 'I2099000444';
$dl_own  = 'I2099000789';

/** The made-up case's paper of a number, by path: the one `/cases/<folder>/<number>_*.pdf` names. */
$dl_of = static fn ( string $folder, int $number ): string => (string) ( glob( "/cases/{$folder}/{$number}_*.pdf" )[0] ?? '' );

/** Copies a file to a path under a folder, making the folders between. */
$dl_put = static function ( string $from, string $home, string $to ): void {
	wp_mkdir_p( dirname( "{$home}/{$to}" ) );
	copy( $from, "{$home}/{$to}" );
};

/**
 * A folder as a Downloads folder holds the papers of four cases:
 * Roe v. Roe's papers 1, 2, 3, 5 and 9 at the top, 4 in a folder inside it, and 6 two folders down;
 * her Document List as "NYSCEF Document List (1).pdf"; Acme's four papers and its list, a PDF named
 * "print.pdf"; one paper of Lee's, and one of a second action with Roe's caption; and six PDFs that are no
 * court's. Twenty PDFs lie within what is looked at, and paper 6 beyond it.
 */
$dl_make = static function ( string $name ) use ( $dl_base, $dl_of, $dl_put ): string {
	$home = "{$dl_base}/{$name}";
	foreach ( array( 1, 2, 3, 5, 9 ) as $number ) {
		$dl_put( $dl_of( 'nyscef', $number ), $home, basename( $dl_of( 'nyscef', $number ) ) );
	}
	$dl_put( $dl_of( 'nyscef', 4 ), $home, 'Case papers/' . basename( $dl_of( 'nyscef', 4 ) ) );
	$dl_put( $dl_of( 'nyscef', 6 ), $home, 'Case papers/Older/' . basename( $dl_of( 'nyscef', 6 ) ) );
	$dl_put( '/cases/nyscef/Document List.pdf', $home, 'NYSCEF Document List (1).pdf' );
	foreach ( array( 1, 2, 3, 4 ) as $number ) {
		$dl_put( $dl_of( 'hearings', $number ), $home, basename( $dl_of( 'hearings', $number ) ) );
	}
	// The same list with Acme's index number: the same length, so the file is still a PDF.
	file_put_contents( "{$home}/print.pdf", str_replace( 'I2099000123', 'I2099000222', (string) file_get_contents( '/cases/nyscef/Document List.pdf' ) ) ); // phpcs:ignore
	$dl_put( $dl_of( 'loose', 1 ), $home, basename( $dl_of( 'loose', 1 ) ) );
	$dl_put( $dl_of( 'nyscef', 1 ), $home, str_replace( 'I2099000123', 'I2099000789', basename( $dl_of( 'nyscef', 1 ) ) ) );
	foreach ( array(
		'notes.pdf'              => '/cases/nyscef/notes.pdf',
		'Transcript request.pdf' => '/cases/hearings/Transcript request.pdf',
		'Trial volume 2.pdf'     => '/cases/hearings/Trial volume 2.pdf',
		'Bank statement 1.pdf'   => '/cases/nyscef/notes.pdf',
		'Bank statement 2.pdf'   => '/cases/nyscef/notes.pdf',
		'Bank statement 3.pdf'   => '/cases/nyscef/notes.pdf',
	) as $to => $from ) {
		$dl_put( $from, $home, $to );
	}
	return $home;
};

/** The names of a case's papers, in the court's order. */
$dl_files = static fn ( int $case ): array => array_map( 'basename', array_column( lexbunker_papers( $case ), 'file' ) );

/** Takes the cases a check made off the site. */
$dl_forget = static function ( array $cases ): void {
	foreach ( $cases as $case ) {
		if ( get_term( (int) $case, LEXBUNKER_CASE ) ) {
			lexbunker_forget_case( (int) $case );
		}
	}
};

$check(
	'downloads-ask',
	'Reading a case',
	'A folder that holds the papers of several cases, or of one among more than a few other PDFs, makes no case and asks which, naming each index number with its caption and papers and how many other PDFs there are; a folder of one case, with or without a few other PDFs, one with no NYSCEF names, and one that is already a case of everything in it are never asked',
	static function () use ( $dl_make, $dl_put, $dl_of, $dl_base, $dl_roe, $dl_acme, $dl_lee, $dl_own, $dl_forget ) {
		$home  = $dl_make( 'ask' );
		$cases = count( lexbunker_cases() );
		$asked = lexbunker_list_folder( $home );
		if ( ! is_wp_error( $asked ) || 'lexbunker_which_case' !== $asked->get_error_code() ) {
			$dl_forget( array( is_wp_error( $asked ) ? 0 : $asked['case'] ) );
			return 'A folder of four cases was answered ' . wp_json_encode( is_wp_error( $asked ) ? $asked->get_error_code() : $asked ) . '.';
		}
		$data   = (array) $asked->get_error_data();
		$expect = array(
			array(
				'number'  => $dl_roe,
				'caption' => 'Jane Q Roe v. John Q Public',
				'papers'  => 6,
			),
			array(
				'number'  => $dl_acme,
				'caption' => 'Acme Widgets v. Sam Sample',
				'papers'  => 4,
			),
			array(
				'number'  => $dl_lee,
				'caption' => 'Lee Example v. Kim Example',
				'papers'  => 1,
			),
			array(
				'number'  => $dl_own,
				'caption' => 'Jane Q Roe v. John Q Public',
				'papers'  => 1,
			),
		);
		if ( ( $data['cases'] ?? null ) !== $expect || 8 !== ( $data['others'] ?? 0 ) || 20 !== ( $data['files'] ?? 0 ) || ! empty( $data['cut'] ) ) {
			return 'The question named ' . wp_json_encode( $data ) . ' where four cases of 6, 4, 1 and 1 papers, 8 other PDFs and 20 in all were expected.';
		}
		$say = $asked->get_error_message();
		foreach ( array( $dl_roe, $dl_acme, $dl_lee, $dl_own, 'Acme Widgets v. Sam Sample, 4 papers', 'Lee Example v. Kim Example, 1 paper)', '10,000', 'directly inside it' ) as $part ) {
			if ( ! str_contains( $say, $part ) ) {
				return "The question does not say \"{$part}\": {$say}";
			}
		}
		if ( count( lexbunker_cases() ) !== $cases ) {
			return 'Asking made a case.';
		}
		// One case among more than a few other PDFs: Roe's three papers and six PDFs that are no court's, then five.
		$one = "{$dl_base}/ask-one";
		foreach ( array( 1, 2, 3 ) as $number ) {
			$dl_put( $dl_of( 'nyscef', $number ), $one, basename( $dl_of( 'nyscef', $number ) ) );
		}
		foreach ( range( 1, LEXBUNKER_OTHERS_MAX ) as $at ) {
			$dl_put( '/cases/nyscef/notes.pdf', $one, "Other {$at}.pdf" );
		}
		if ( lexbunker_folder_asks( lexbunker_folder_survey( $one ) ) ) {
			return 'A case of three papers beside ' . LEXBUNKER_OTHERS_MAX . ' other PDFs was asked about.';
		}
		$dl_put( '/cases/nyscef/notes.pdf', $one, 'Other more.pdf' );
		$survey = lexbunker_folder_survey( $one );
		if ( ! lexbunker_folder_asks( $survey ) || 1 !== count( $survey['numbers'] ) || LEXBUNKER_OTHERS_MAX + 1 !== $survey['others'] ) {
			return 'A case of three papers beside ' . ( LEXBUNKER_OTHERS_MAX + 1 ) . ' other PDFs was not asked about: ' . wp_json_encode( $survey );
		}
		$not = array();
		foreach ( array( 'nyscef', 'pacer', 'saved', 'stamped', 'hearings', 'loose' ) as $folder ) {
			if ( lexbunker_folder_asks( lexbunker_folder_survey( "/cases/{$folder}" ) ) ) {
				$not[] = $folder;
			}
		}
		if ( $not ) {
			return 'These made-up folders of one case, or of none, were asked about: ' . implode( ', ', $not ) . '.';
		}
		// A folder that is already a case of everything in it is read again as it was, whatever it holds: by its own path, and by another way to it.
		$whole = lexbunker_list_folder( $home, '', true );
		if ( is_wp_error( $whole ) ) {
			return 'The whole folder, asked for as the case, was answered "' . $whole->get_error_message() . '".';
		}
		try {
			$again = lexbunker_list_folder( $home );
			if ( is_wp_error( $again ) || $again['case'] !== $whole['case'] ) {
				return 'A folder that is a case of everything in it, listed again, was answered ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again ) . '.';
			}
			return lexbunker_whole_case_on( "{$home}/." ) ? true : 'Another way to that folder was not known for its case.';
		} finally {
			$dl_forget( array( $whole['case'] ) );
		}
	}
);

$check(
	'downloads-subset',
	'Reading a case',
	'A case limited to an index number is those PDFs of the folder and the folders directly inside it whose NYSCEF names carry the number, and the Document List told by its first page when its name says nothing of the case; every other PDF is passed over and counted, and is never read, and what lies two folders down is not looked at',
	static function () use ( $dl_make, $dl_files, $dl_roe, $dl_forget ) {
		$home   = $dl_make( 'subset' );
		$listed = lexbunker_list_folder( $home, $dl_roe );
		if ( is_wp_error( $listed ) ) {
			return $listed->get_error_message();
		}
		$case = $listed['case'];
		try {
			$papers = array(
				'1_I2099000123_Jane_Q_Roe_v_John_Q_Public_SUMMONS_1.pdf',
				'2_I2099000123_Jane_Q_Roe_v_John_Q_Public_NOTICE_OF_MOTION_2.pdf',
				'3_I2099000123_Jane_Q_Roe_v_John_Q_Public_AFFIRMATION_IN_SUPPORT_3.pdf',
				'4_I2099000123_Jane_Q_Roe_v_John_Q_Public_AFFIRMATION_IN_OPPOSITION_4.pdf',
				'5_I2099000123_Jane_Q_Roe_v_John_Q_Public_DECISION_+_ORDER_ON_MOTION_5.pdf',
				'9_I2099000123_Jane_Q_Roe_v_John_Q_Public_ORDER_9.pdf',
			);
			$held   = array_map( 'basename', lexbunker_case_files( $case )['files'] );
			$expect = array_merge( $papers, array( 'NYSCEF Document List (1).pdf' ) );
			sort( $expect, SORT_NATURAL | SORT_FLAG_CASE );
			sort( $held, SORT_NATURAL | SORT_FLAG_CASE );
			if ( $expect !== $held ) {
				return 'The case holds ' . wp_json_encode( $held ) . ' where ' . wp_json_encode( $expect ) . ' were expected.';
			}
			if ( 'Jane Q Roe v. John Q Public' !== $listed['name'] || $dl_roe !== $listed['only'] || 13 !== $listed['passed'] || 7 !== $listed['total'] || 7 !== $listed['left'] ) {
				return 'Listed, the case is ' . wp_json_encode( $listed ) . '.';
			}
			$term = array(
				'only'   => get_term_meta( $case, 'only', true ),
				'folder' => get_term_meta( $case, 'folder', true ),
				'court'  => get_term_meta( $case, 'court', true ),
				'number' => get_term_meta( $case, 'number', true ),
				'passed' => get_term_meta( $case, 'passed', true ),
			);
			if ( array( $dl_roe, $home, 'nyscef', $dl_roe, '13' ) !== array_values( $term ) ) {
				return 'The case keeps ' . wp_json_encode( $term ) . '.';
			}
			$read = lexbunker_read_folder( $case );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			$names = $dl_files( $case );
			sort( $names, SORT_NATURAL | SORT_FLAG_CASE );
			if ( 0 !== $read['left'] || 7 !== count( $read['read'] ) || $expect !== $names || ! $read['listed'] ) {
				return 'Read, the case holds ' . wp_json_encode( $names ) . ", with {$read['left']} left and " . count( $read['read'] ) . ' papers gone through.';
			}
			// What the court's list gave the papers is the case's own.
			$titled = array_column( lexbunker_papers( $case ), 'title', 'number' );
			if ( 'NOTICE OF MOTION' !== ( $titled[2] ?? '' ) || 'ORDER' !== ( $titled[9] ?? '' ) ) {
				return 'The court\'s list titled the papers ' . wp_json_encode( $titled ) . '.';
			}
			// The folder as it was listed is what is read again: nothing is new, nothing is gone.
			$again = lexbunker_list_folder( $home, $dl_roe );
			if ( is_wp_error( $again ) || $again['case'] !== $case || 0 !== $again['left'] || 13 !== $again['passed'] ) {
				return 'Listed again, the case was answered ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again ) . '.';
			}
			foreach ( lexbunker_paper_ids( $case ) as $id ) {
				if ( metadata_exists( 'post', $id, '_lexbunker_gone' ) ) {
					return 'A paper of the case was marked as gone when the folder was listed again.';
				}
			}
			// A PDF that came into the folder after it was listed is the case's when it is read, if it carries the number; a stranger is not.
			copy( '/cases/nyscef/notes.pdf', "{$home}/7_I2099000333_Jane_Q_Roe_v_John_Q_Public_AFFIDAVIT_7.pdf" );
			copy( '/cases/nyscef/8_I2099000123_Jane_Q_Roe_v_John_Q_Public_EXHIBIT_8.pdf', "{$home}/8_I2099000123_Jane_Q_Roe_v_John_Q_Public_EXHIBIT_8.pdf" );
			$more = lexbunker_read_folder( $case );
			if ( is_wp_error( $more ) || 1 !== $more['added'] || 8 !== count( lexbunker_paper_ids( $case ) ) ) {
				return 'A paper that came into the folder was not the only one read: ' . wp_json_encode( is_wp_error( $more ) ? $more->get_error_message() : array( $more['added'], count( lexbunker_paper_ids( $case ) ) ) ) . '.';
			}
			return true;
		} finally {
			$dl_forget( array( $case ) );
		}
	}
);

$check(
	'downloads-several',
	'Reading a case',
	'The same folder holds several cases, each limited to its own index number: asked for again with its number, in any case of letters, a case is the one the folder already has, never a second; two numbers that carry one caption are two cases with names alike and slugs apart; and the Document List of another number is never a case\'s own',
	static function () use ( $dl_make, $dl_files, $dl_roe, $dl_acme, $dl_own, $dl_forget ) {
		$home  = $dl_make( 'several' );
		$count = count( lexbunker_cases() );
		$made  = array();
		try {
			$roe  = lexbunker_list_folder( $home, $dl_roe );
			$own  = lexbunker_list_folder( $home, $dl_own );
			$acme = lexbunker_list_folder( $home, $dl_acme );
			foreach ( array( $roe, $own, $acme ) as $listed ) {
				if ( is_wp_error( $listed ) ) {
					return $listed->get_error_message();
				}
				$made[] = $listed['case'];
			}
			if ( count( array_unique( $made ) ) !== 3 || count( lexbunker_cases() ) !== $count + 3 ) {
				return 'Three numbers in a folder made ' . ( count( lexbunker_cases() ) - $count ) . ' cases, ' . count( array_unique( $made ) ) . ' of them different.';
			}
			$names = array_map( static fn ( int $case ): string => get_term( $case, LEXBUNKER_CASE )->name, $made );
			$slugs = array_map( static fn ( int $case ): string => get_term( $case, LEXBUNKER_CASE )->slug, $made );
			if ( $names[0] !== $names[1] || 'Jane Q Roe v. John Q Public' !== $names[0] || count( array_unique( $slugs ) ) !== 3 ) {
				return 'Two numbers of one caption were named ' . wp_json_encode( $names ) . ' and slugged ' . wp_json_encode( $slugs ) . '.';
			}
			// Each case keeps the same folder, and its own number.
			foreach ( array( $dl_roe, $dl_own, $dl_acme ) as $at => $number ) {
				if ( get_term_meta( $made[ $at ], 'folder', true ) !== $home || get_term_meta( $made[ $at ], 'only', true ) !== $number ) {
					return "Case {$made[$at]} keeps the folder \"" . get_term_meta( $made[ $at ], 'folder', true ) . '" and the number "' . get_term_meta( $made[ $at ], 'only', true ) . "\", not {$number}.";
				}
			}
			// Asked for again, with the number as it may be typed, it is the case the folder has.
			$again = lexbunker_list_folder( $home, strtolower( $dl_roe ) );
			if ( is_wp_error( $again ) || $again['case'] !== $roe['case'] || count( lexbunker_cases() ) !== $count + 3 ) {
				return 'The number typed in small letters was answered ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again ) . '.';
			}
			foreach ( $made as $case ) {
				lexbunker_read_folder( $case );
			}
			$expect = array(
				$roe['case']  => array( '1_I2099000123_Jane_Q_Roe_v_John_Q_Public_SUMMONS_1.pdf', '2_I2099000123_Jane_Q_Roe_v_John_Q_Public_NOTICE_OF_MOTION_2.pdf', '3_I2099000123_Jane_Q_Roe_v_John_Q_Public_AFFIRMATION_IN_SUPPORT_3.pdf', '4_I2099000123_Jane_Q_Roe_v_John_Q_Public_AFFIRMATION_IN_OPPOSITION_4.pdf', '5_I2099000123_Jane_Q_Roe_v_John_Q_Public_DECISION_+_ORDER_ON_MOTION_5.pdf', '9_I2099000123_Jane_Q_Roe_v_John_Q_Public_ORDER_9.pdf', 'NYSCEF Document List (1).pdf' ),
				$own['case']  => array( '1_I2099000789_Jane_Q_Roe_v_John_Q_Public_SUMMONS_1.pdf' ),
				$acme['case'] => array( '1_I2099000222_Acme_Widgets_v_Sam_Sample_SUMMONS_+_COMPLAINT_1.pdf', '2_I2099000222_Acme_Widgets_v_Sam_Sample_NOTICE_OF_MOTION_2.pdf', '3_I2099000222_Acme_Widgets_v_Sam_Sample_TRANSCRIPT_OF_PROCEEDINGS_3.pdf', '4_I2099000222_Acme_Widgets_v_Sam_Sample_AFFIRMATION_4.pdf', 'print.pdf' ),
			);
			foreach ( $expect as $case => $want ) {
				$held = $dl_files( $case );
				sort( $held, SORT_NATURAL | SORT_FLAG_CASE );
				sort( $want, SORT_NATURAL | SORT_FLAG_CASE );
				if ( $want !== $held ) {
					return "Case {$case} holds " . wp_json_encode( $held ) . ' where ' . wp_json_encode( $want ) . ' were expected.';
				}
			}
			// Acme's list has a name that says nothing, and was found by what its first page says.
			return array_keys( lexbunker_case_lists( $acme['case'] ) ) === array( "{$home}/print.pdf" ) ? true : 'The lists Acme\'s case found are ' . wp_json_encode( lexbunker_case_lists( $acme['case'] ) ) . '.';
		} finally {
			$dl_forget( $made );
		}
	}
);

$check(
	'downloads-taken',
	'Reading a case',
	'A folder is never two cases that would read the same PDF: a folder that is a case of everything in it is refused as a case for an index number, and the other way about, each in plain words naming the case; another way to a case\'s folder is refused for its number and allowed for another',
	static function () use ( $dl_make, $dl_put, $dl_of, $dl_base, $dl_roe, $dl_acme, $dl_forget ) {
		$made = array();
		try {
			$home = $dl_make( 'taken' );
			$roe  = lexbunker_list_folder( $home, $dl_roe );
			if ( is_wp_error( $roe ) ) {
				return $roe->get_error_message();
			}
			$made[] = $roe['case'];
			$whole  = lexbunker_list_folder( $home, '', true );
			if ( ! is_wp_error( $whole ) || 'lexbunker_folder_taken' !== $whole->get_error_code() || ! str_contains( $whole->get_error_message(), 'Jane Q Roe v. John Q Public' ) || ! str_contains( $whole->get_error_message(), "index number {$dl_roe}" ) ) {
				$made[] = is_wp_error( $whole ) ? 0 : $whole['case'];
				return 'Every PDF of a folder that has a case for a number was answered ' . wp_json_encode( is_wp_error( $whole ) ? $whole->get_error_message() : $whole ) . '.';
			}
			// The folder reached by another path: the same number is refused as it always was, and another number is not the same papers.
			$files = array( $dl_of( 'nyscef', 1 ) );
			$alias = lexbunker_case_for_folder( "{$home}/.", $files, $dl_roe );
			if ( ! is_wp_error( $alias ) || 'lexbunker_folder_taken' !== $alias->get_error_code() || ! str_contains( $alias->get_error_message(), "kept under the path {$home}" ) ) {
				$made[] = is_wp_error( $alias ) ? 0 : $alias;
				return 'The same number by another path to the folder was answered ' . wp_json_encode( is_wp_error( $alias ) ? $alias->get_error_message() : $alias ) . '.';
			}
			$other = lexbunker_case_for_folder( "{$home}/.", $files, 'I2099000333' );
			if ( is_wp_error( $other ) ) {
				return 'Another number by another path to the folder was refused: ' . $other->get_error_message();
			}
			$made[] = $other;
			// A folder that is a case of everything in it, asked for by number.
			$copy = "{$dl_base}/taken-whole";
			foreach ( glob( '/cases/nyscef/*.pdf' ) as $path ) {
				$dl_put( $path, $copy, basename( $path ) );
			}
			$all = lexbunker_list_folder( $copy );
			if ( is_wp_error( $all ) ) {
				return $all->get_error_message();
			}
			$made[] = $all['case'];
			$by     = lexbunker_list_folder( $copy, $dl_roe );
			$count  = count( lexbunker_cases() );
			if ( ! is_wp_error( $by ) || 'lexbunker_folder_taken' !== $by->get_error_code() || ! str_contains( $by->get_error_message(), 'reads every PDF in it' ) || ! str_contains( $by->get_error_message(), 'Jane Q Roe v. John Q Public' ) ) {
				$made[] = is_wp_error( $by ) ? 0 : $by['case'];
				return 'A number asked for of a folder that is a case of everything in it was answered ' . wp_json_encode( is_wp_error( $by ) ? $by->get_error_message() : $by ) . '.';
			}
			$again = lexbunker_list_folder( $copy );
			if ( is_wp_error( $again ) || $again['case'] !== $all['case'] || count( lexbunker_cases() ) !== $count ) {
				return 'The folder that is a case of everything in it, listed again, was answered ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again ) . '.';
			}
			return true;
		} finally {
			$dl_forget( $made );
		}
	}
);

$check(
	'downloads-limited-kept',
	'Reading a case',
	'A folder that already has a case limited to an index number, added again with none, asks which case and does not offer the whole folder, which the folder cannot be as well; a folder with no case of its own still offers it.',
	static function () use ( $dl_put, $dl_of, $dl_base, $dl_roe, $dl_forget ) {
		$home = "{$dl_base}/kept";
		$one  = static function ( string $home ) use ( $dl_put, $dl_of ): void {
			foreach ( array( 1, 2, 3 ) as $number ) {
				$dl_put( $dl_of( 'nyscef', $number ), $home, basename( $dl_of( 'nyscef', $number ) ) );
			}
			$dl_put( '/cases/nyscef/notes.pdf', $home, 'notes.pdf' );
		};
		$one( $home );
		$roe = lexbunker_list_folder( $home, $dl_roe );
		if ( is_wp_error( $roe ) ) {
			return $roe->get_error_message();
		}
		try {
			$asked = lexbunker_list_folder( $home );
			if ( ! is_wp_error( $asked ) || 'lexbunker_which_case' !== $asked->get_error_code() ) {
				return 'A folder with a case limited to a number, added with none, was answered ' . wp_json_encode( is_wp_error( $asked ) ? array( $asked->get_error_code(), $asked->get_error_message() ) : $asked ) . '.';
			}
			$data = (array) $asked->get_error_data();
			if ( false !== ( $data['whole'] ?? null ) || array( $dl_roe ) !== array_column( (array) ( $data['cases'] ?? array() ), 'number' ) ) {
				return 'The question named ' . wp_json_encode( $data ) . ' where Roe\'s number alone, and no whole folder, was expected.';
			}
			// The number chosen reads that case again, the one case on the site.
			$count = count( lexbunker_cases() );
			$again = lexbunker_list_folder( $home, $dl_roe );
			if ( is_wp_error( $again ) || $again['case'] !== $roe['case'] || count( lexbunker_cases() ) !== $count ) {
				return 'The number chosen was answered ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again ) . '.';
			}
			// The whole folder is refused with words that name the case, as it was.
			$refused = lexbunker_list_folder( $home, '', true );
			if ( ! is_wp_error( $refused ) || 'lexbunker_folder_taken' !== $refused->get_error_code() ) {
				return 'The whole folder, asked for where a case for a number keeps it, was not refused.';
			}
			// A folder with no case of its own offers the whole folder beside the number.
			$fresh = "{$dl_base}/kept-fresh";
			$one( $fresh );
			foreach ( range( 1, LEXBUNKER_OTHERS_MAX ) as $at ) {
				$dl_put( '/cases/nyscef/notes.pdf', $fresh, "Other {$at}.pdf" );
			}
			$offered = lexbunker_folder_scope( $fresh );
			if ( ! is_wp_error( $offered ) || true !== ( (array) $offered->get_error_data() )['whole'] ) {
				return 'A folder with no case of its own was not offered as a whole.';
			}
			return true;
		} finally {
			$dl_forget( array( $roe['case'] ) );
		}
	}
);

$check(
	'downloads-bound',
	'Reading a case',
	'A folder is looked at only as far as its bound: the folder and the folders directly inside it, never deeper, and no more files and folders than the limit, past which the walk says it stopped, so a folder that is too big to look through is asked about even for one case',
	static function () use ( $dl_make, $dl_put, $dl_of, $dl_base, $dl_roe ) {
		$home = $dl_make( 'bound' );
		$sees = static fn ( array $walk ): array => array_map( 'basename', $walk['files'] );
		$four = '4_I2099000123_Jane_Q_Roe_v_John_Q_Public_AFFIRMATION_IN_OPPOSITION_4.pdf';
		$six  = '6_I2099000123_Jane_Q_Roe_v_John_Q_Public_NOTICE_OF_MOTION_6.pdf';
		if ( 1 !== LEXBUNKER_ONLY_DEPTH ) {
			return 'The bound is not one folder down.';
		}
		$all = $sees( lexbunker_walk_pdfs( $home ) );
		$one = $sees( lexbunker_walk_pdfs( $home, LEXBUNKER_ONLY_DEPTH ) );
		$top = $sees( lexbunker_walk_pdfs( $home, 0 ) );
		if ( ! in_array( $four, $all, true ) || ! in_array( $six, $all, true ) || 21 !== count( $all ) ) {
			return 'Walked to the bottom, the folder gives ' . count( $all ) . ' PDFs: ' . wp_json_encode( $all );
		}
		if ( ! in_array( $four, $one, true ) || in_array( $six, $one, true ) || 20 !== count( $one ) ) {
			return 'Walked one folder down, the folder gives ' . count( $one ) . ' PDFs, with 4 in it and 6 not: ' . wp_json_encode( array( in_array( $four, $one, true ), in_array( $six, $one, true ) ) );
		}
		if ( in_array( $four, $top, true ) || in_array( $six, $top, true ) || 19 !== count( $top ) ) {
			return 'Walked in the folder alone, it gives ' . count( $top ) . ' PDFs, and not the ones inside the folders.';
		}
		$cut = lexbunker_walk_pdfs( $home, -1, 5 );
		if ( ! $cut['cut'] || count( $cut['files'] ) > 5 || lexbunker_walk_pdfs( $home, -1, 1000 )['cut'] ) {
			return 'A walk limited to five files and folders gave ' . count( $cut['files'] ) . ' PDFs and said ' . ( $cut['cut'] ? 'it stopped' : 'it did not stop' ) . '.';
		}
		// The case looks only as far as the bound, and says what was beyond it by saying nothing of it.
		$found = lexbunker_only_files( $home, $dl_roe, array(), false );
		if ( in_array( $six, array_map( 'basename', $found['files'] ), true ) || $found['cut'] ) {
			return 'A case limited to a number holds the paper two folders down, or said the folder was cut short.';
		}
		$small = lexbunker_only_files( $home, $dl_roe, array(), false, 0, 5 );
		if ( ! $small['cut'] || in_array( $four, array_map( 'basename', $small['files'] ), true ) ) {
			return 'A case limited to a number, looking at five entries in the folder alone, held ' . wp_json_encode( array_map( 'basename', $small['files'] ) ) . '.';
		}
		// A folder too big to look through is asked about, though it holds one case.
		$one_case = "{$dl_base}/bound-one";
		foreach ( array( 1, 2, 3 ) as $number ) {
			$dl_put( $dl_of( 'nyscef', $number ), $one_case, basename( $dl_of( 'nyscef', $number ) ) );
		}
		$whole = lexbunker_folder_survey( $one_case );
		$big   = lexbunker_folder_survey( $one_case, LEXBUNKER_ONLY_DEPTH, 2 );
		if ( lexbunker_folder_asks( $whole ) || ! $big['cut'] || ! lexbunker_folder_asks( $big ) ) {
			return 'A folder of one case was asked about: ' . wp_json_encode( array( lexbunker_folder_asks( $whole ), $big['cut'], lexbunker_folder_asks( $big ) ) ) . '; cut short it should be.';
		}
		// How many PDFs are opened to find a list, and which: those no larger than the limit, the names that suggest a list first, then the newest.
		$crowd = "{$dl_base}/bound-crowd";
		wp_mkdir_p( $crowd );
		$paths = array();
		foreach ( range( 1, LEXBUNKER_LIST_LOOKS + 5 ) as $at ) {
			$paths[ $at ] = "{$crowd}/Statement {$at}.pdf";
			copy( '/cases/nyscef/notes.pdf', $paths[ $at ] );
			touch( $paths[ $at ], 1900000000 + $at );
		}
		$paths['hint'] = "{$crowd}/the list.pdf";
		copy( '/cases/nyscef/notes.pdf', $paths['hint'] );
		touch( $paths['hint'], 1000000000 );
		$paths['big'] = "{$crowd}/Scan.pdf";
		file_put_contents( $paths['big'], str_repeat( '0', LEXBUNKER_LIST_BYTES + 1 ) ); // phpcs:ignore
		$chosen = lexbunker_list_candidates( array_values( $paths ), lexbunker_index_key( $dl_roe ) );
		if ( LEXBUNKER_LIST_LOOKS !== count( $chosen ) || $paths['hint'] !== $chosen[0] || in_array( $paths['big'], $chosen, true ) || $paths[ LEXBUNKER_LIST_LOOKS + 5 ] !== $chosen[1] ) {
			return 'Of ' . count( $paths ) . ' PDFs, ' . count( $chosen ) . ' were to be opened to look for a list, the first ' . basename( $chosen[0] ?? '' ) . ' and the second ' . basename( $chosen[1] ?? '' ) . ( in_array( $paths['big'], $chosen, true ) ? ', and one over the size limit was among them' : '' ) . '.';
		}
		return true;
	}
);

$check(
	'downloads-deep',
	'Reading a case',
	'A folder is asked about by every PDF that reading all of it would read, however deep: one case with a few other PDFs at the top and more in the folders below is asked about, with the PDFs below counted among the others, and a folder that is already one case of all it holds is not.',
	static function () use ( $dl_put, $dl_of, $dl_base, $dl_roe, $dl_forget ) {
		$home = "{$dl_base}/deep";
		foreach ( array( 1, 2, 3 ) as $number ) {
			$dl_put( $dl_of( 'nyscef', $number ), $home, basename( $dl_of( 'nyscef', $number ) ) );
		}
		foreach ( array( 'notes.pdf', 'Bank statement.pdf' ) as $name ) {
			$dl_put( '/cases/nyscef/notes.pdf', $home, $name );
		}
		$few = lexbunker_folder_scope( $home );
		if ( '' !== $few ) {
			return 'A case of three papers beside two other PDFs was answered ' . wp_json_encode( is_wp_error( $few ) ? $few->get_error_message() : $few ) . '.';
		}
		// More than the few allowed, two folders down: the survey of the bound does not reach them, and reading all of the folder does.
		foreach ( range( 1, LEXBUNKER_OTHERS_MAX + 1 ) as $at ) {
			$dl_put( '/cases/nyscef/notes.pdf', $home, "Old/Archive/Statement {$at}.pdf" );
		}
		if ( lexbunker_folder_asks( lexbunker_folder_survey( $home ) ) ) {
			return 'The folder was asked about by what lies within the bound, where the PDFs it is asked about for lie beyond it.';
		}
		$asked = lexbunker_folder_scope( $home );
		if ( ! is_wp_error( $asked ) || 'lexbunker_which_case' !== $asked->get_error_code() ) {
			return 'A case of three papers beside ' . ( 2 + LEXBUNKER_OTHERS_MAX + 1 ) . ' other PDFs, most of them two folders down, was answered ' . wp_json_encode( is_wp_error( $asked ) ? $asked->get_error_message() : $asked ) . ', and reading all of it would read them.';
		}
		$data   = (array) $asked->get_error_data();
		$expect = array(
			array(
				'number'  => $dl_roe,
				'caption' => 'Jane Q Roe v. John Q Public',
				'papers'  => 3,
			),
		);
		$others = 2 + LEXBUNKER_OTHERS_MAX + 1;
		if ( ( $data['cases'] ?? null ) !== $expect || $others !== ( $data['others'] ?? 0 ) || 3 + $others !== ( $data['files'] ?? 0 ) || ! empty( $data['cut'] ) || true !== ( $data['whole'] ?? null ) ) {
			return 'The question named ' . wp_json_encode( $data ) . ' where one case of 3 papers, ' . $others . ' other PDFs, ' . ( 3 + $others ) . ' in all, and the whole folder as a choice were expected.';
		}
		if ( ! lexbunker_folder_asks( lexbunker_folder_survey_whole( $home, lexbunker_folder_survey( $home ), 4 ) ) ) {
			return 'A walk of all the folder that stopped at its limit was not asked about.';
		}
		// A folder that is already a case of everything in it is read again as it was, never asked about.
		$whole = lexbunker_list_folder( $home, '', true );
		if ( is_wp_error( $whole ) ) {
			return $whole->get_error_message();
		}
		try {
			$again = lexbunker_folder_scope( $home );
			return '' === $again ? true : 'A folder that is a case of everything in it was asked about again.';
		} finally {
			$dl_forget( array( $whole['case'] ) );
		}
	}
);

$check(
	'downloads-lists',
	'Reading a case',
	'A Document List is told by its first page and the number its heading names, only when the folder is listed and never while it is read: one found stays while its file is as it was, without being opened again; one that has changed is asked of again; and one that came into the folder after it was listed is the case\'s when the folder is next listed',
	static function () use ( $dl_make, $dl_roe, $dl_acme, $dl_forget ) {
		$home  = $dl_make( 'lists' );
		$acme  = lexbunker_list_folder( $home, $dl_acme );
		$later = lexbunker_list_folder( $home, $dl_roe );
		if ( is_wp_error( $acme ) || is_wp_error( $later ) ) {
			return is_wp_error( $acme ) ? $acme->get_error_message() : $later->get_error_message();
		}
		$cases = array( $acme['case'], $later['case'] );
		try {
			$known = lexbunker_case_lists( $acme['case'] );
			if ( array( "{$home}/print.pdf" ) !== array_keys( $known ) ) {
				return 'A list named "print.pdf" was not found by its first page: ' . wp_json_encode( $known ) . '.';
			}
			// Another list, which came in after: reading does not look for it, listing does.
			$copy = (string) file_get_contents( "{$home}/print.pdf" ); // phpcs:ignore
			file_put_contents( "{$home}/Later list.pdf", $copy ); // phpcs:ignore
			lexbunker_read_folder( $acme['case'] );
			if ( in_array( 'Later list.pdf', array_map( 'basename', lexbunker_case_files( $acme['case'] )['files'] ), true ) ) {
				return 'Reading the folder opened a PDF to look for a list.';
			}
			lexbunker_list_folder( $home, $dl_acme );
			if ( ! in_array( 'Later list.pdf', array_map( 'basename', lexbunker_case_files( $acme['case'] )['files'] ), true ) ) {
				return 'A list that came into the folder was not found when the folder was listed again.';
			}
			// A file that is as it was is not asked again: overwritten with the same size and moment, it still stands.
			$mark = lexbunker_file_mark( "{$home}/print.pdf" );
			$time = (int) explode( ':', $mark )[1];
			file_put_contents( "{$home}/print.pdf", str_repeat( 'x', strlen( $copy ) ) ); // phpcs:ignore
			touch( "{$home}/print.pdf", $time );
			clearstatcache();
			lexbunker_list_folder( $home, $dl_acme );
			if ( ! in_array( 'print.pdf', array_map( 'basename', lexbunker_case_files( $acme['case'] )['files'] ), true ) ) {
				return 'A list whose file is as it was, in size and moment, was asked of again.';
			}
			// One that has changed is asked of again, and is a list no longer.
			file_put_contents( "{$home}/print.pdf", 'not a PDF' ); // phpcs:ignore
			lexbunker_list_folder( $home, $dl_acme );
			if ( in_array( 'print.pdf', array_map( 'basename', lexbunker_case_files( $acme['case'] )['files'] ), true ) ) {
				return 'A list that changed into something else stayed the case\'s.';
			}
			// A list is never the case's of another number, whatever its name says.
			$roe_list = array_map( 'basename', lexbunker_case_files( $later['case'] )['files'] );
			return in_array( 'Later list.pdf', $roe_list, true ) || in_array( 'print.pdf', $roe_list, true ) ? 'Acme\'s list was taken for Roe\'s.' : true;
		} finally {
			$dl_forget( $cases );
		}
	}
);

$check(
	'downloads-list-alone',
	'Reading a case',
	'A case limited to an index number whose folder holds only its Document List is a NYSCEF case of that number, named by it, so the list names every paper as not yet in the folder.',
	static function () use ( $dl_put, $dl_base, $dl_roe, $dl_forget ) {
		$home = "{$dl_base}/list-alone";
		$dl_put( '/cases/nyscef/Document List.pdf', $home, 'NYSCEF Document List (1).pdf' );
		$made = lexbunker_list_folder( $home, $dl_roe );
		if ( is_wp_error( $made ) ) {
			return $made->get_error_message();
		}
		try {
			$read = lexbunker_read_folder( $made['case'] );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			$had = array(
				'name'   => get_term( $made['case'], LEXBUNKER_CASE )->name,
				'court'  => (string) get_term_meta( $made['case'], 'court', true ),
				'number' => (string) get_term_meta( $made['case'], 'number', true ),
			);
			if ( array(
				'name'   => $dl_roe,
				'court'  => 'nyscef',
				'number' => $dl_roe,
			) !== $had ) {
				return 'A case made from its Document List alone was ' . wp_json_encode( $had ) . ', where a NYSCEF case named by its number was expected.';
			}
			return lexbunker_missing_listed( $made['case'] ) ? true : 'The list of a case made from it alone names no paper as not yet in the folder.';
		} finally {
			$dl_forget( array( $made['case'] ) );
		}
	}
);

$check(
	'downloads-list-swapped',
	'Reading a case',
	'A Document List a limited case has found is trusted only while its file is as it was, when the case is read as when its folder is listed: a file that comes to hold another case\'s list is not read into the case, and at the next listing it leaves the case though it is still there, with the list of what is not here yet; put back, it returns',
	static function () use ( $dl_make, $dl_roe, $dl_acme, $dl_forget ) {
		global $wpdb;
		$home = $dl_make( 'swapped' );
		$roe  = lexbunker_list_folder( $home, $dl_roe );
		if ( is_wp_error( $roe ) ) {
			return $roe->get_error_message();
		}
		$case = $roe['case'];
		$list = "{$home}/NYSCEF Document List (1).pdf";
		/** How many pages of the case's papers say a number. */
		$says = static function ( string $number ) use ( $case, $wpdb ): int {
			$found = 0;
			foreach ( lexbunker_paper_ids( $case ) as $id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the check reads the words the plugin kept.
				$found += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE paper_id = %d AND body LIKE %s', lexbunker_pages_table(), $id, '%' . $wpdb->esc_like( $number ) . '%' ) );
			}
			return $found;
		};
		/** The paper the case keeps for the list's file. */
		$paper = static function () use ( $case, $list ): int {
			foreach ( lexbunker_paper_ids( $case ) as $id ) {
				if ( $list === (string) get_post_meta( $id, '_lexbunker_path', true ) ) {
					return $id;
				}
			}
			return 0;
		};
		try {
			$read = lexbunker_read_folder( $case );
			if ( is_wp_error( $read ) ) {
				return $read->get_error_message();
			}
			$before = lexbunker_missing_listed( $case );
			if ( ! $paper() || ! $before || ! $says( $dl_roe ) || $says( $dl_acme ) ) {
				return 'The case did not begin as the check needs it: ' . wp_json_encode( array( 'list paper' => $paper(), 'not here yet' => count( $before ), 'pages naming its number' => $says( $dl_roe ), 'pages naming the other' => $says( $dl_acme ) ) ) . '.';
			}
			// The list's file comes to hold Acme's list: the same length, a later moment.
			$own = (string) file_get_contents( $list ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			copy( "{$home}/print.pdf", $list );
			touch( $list, time() + 600 );
			clearstatcache();
			// The case is read with no listing before it, as it is when its page is opened after the reader changed, or a command reads again.
			lexbunker_read_folder( $case );
			if ( $says( $dl_acme ) ) {
				return 'A read with no listing before it took a file that holds another case\'s list for the case\'s own: ' . $says( $dl_acme ) . ' of the case\'s pages now name the other number.';
			}
			if ( lexbunker_missing_listed( $case ) !== $before ) {
				return 'What is not here yet changed when a file came to hold another case\'s list, before the folder was listed.';
			}
			// The folder is listed: the file is no longer the case's, and it is there.
			lexbunker_list_folder( $home, $dl_roe );
			$id = $paper();
			if ( ! file_exists( $list ) || ! $id || ! metadata_exists( 'post', $id, '_lexbunker_gone' ) ) {
				return 'A file that holds another case\'s list stayed among the case\'s papers at the next listing, though it is no longer one of the case\'s PDFs.';
			}
			if ( in_array( $list, lexbunker_case_files( $case )['files'], true ) || lexbunker_court_list( $case ) || lexbunker_missing_listed( $case ) ) {
				return 'The case kept a list of what is not here yet from a file that is not its list now.';
			}
			if ( $says( $dl_acme ) ) {
				return 'The case holds pages that name the other number after the listing.';
			}
			// The case's own list, put back, is the case's again.
			file_put_contents( $list, $own ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			touch( $list, time() + 1200 );
			clearstatcache();
			lexbunker_list_folder( $home, $dl_roe );
			lexbunker_read_folder( $case );
			if ( metadata_exists( 'post', $paper(), '_lexbunker_gone' ) || lexbunker_missing_listed( $case ) !== $before ) {
				return 'The case\'s own list, put back, did not come back to the case with what it says is not here yet.';
			}
			return true;
		} finally {
			$dl_forget( array( $case ) );
		}
	}
);

$check(
	'downloads-list-lock',
	'Reading a case',
	'A case limited to an index number keeps a Document List only when its heading names that number, from whichever file it is read; a case of a whole folder keeps any list, as it always did',
	static function () use ( $dl_make, $dl_roe, $dl_forget ) {
		$home  = $dl_make( 'lock' );
		$whole = $dl_make( 'lock-whole' );
		$roe   = lexbunker_list_folder( $home, $dl_roe );
		$all   = lexbunker_list_folder( $whole, '', true );
		if ( is_wp_error( $roe ) || is_wp_error( $all ) ) {
			return is_wp_error( $roe ) ? $roe->get_error_message() : $all->get_error_message();
		}
		try {
			/** Whether the paper made of a file in a case keeps the file's list. */
			$keeps = static fn ( string $path, int $case ): bool => metadata_exists( 'post', lexbunker_import_paper( $path, $case, 0, lexbunker_file_mark( $path ) ), '_lexbunker_list' );
			if ( $keeps( "{$home}/print.pdf", $roe['case'] ) ) {
				return 'A case limited to one index number kept the Document List of another as its own.';
			}
			if ( ! $keeps( "{$home}/NYSCEF Document List (1).pdf", $roe['case'] ) ) {
				return 'A case limited to an index number did not keep the Document List that names it.';
			}
			return $keeps( "{$whole}/print.pdf", $all['case'] ) ? true : 'A case of a whole folder did not keep a Document List.';
		} finally {
			$dl_forget( array( $roe['case'], $all['case'] ) );
		}
	}
);

$check(
	'downloads-old-case',
	'Reading a case',
	'A case of a whole folder, as every case was before a case could be limited to a number, lists exactly as before: it keeps no number it is limited to, holds every PDF under its folder, those that carry no NYSCEF name and the Document List among them, and marks nothing as gone when the folder is listed again',
	static function () use ( $dl_put, $dl_base, $dl_roe, $dl_forget ) {
		$copy = "{$dl_base}/old";
		foreach ( glob( '/cases/nyscef/*.pdf' ) as $path ) {
			$dl_put( $path, $copy, basename( $path ) );
		}
		$read = lexbunker_import_folder( $copy );
		if ( is_wp_error( $read ) ) {
			return $read->get_error_message();
		}
		$case = $read['case'];
		try {
			foreach ( array( 'only', 'lists', 'passed' ) as $key ) {
				if ( metadata_exists( 'term', $case, $key ) ) {
					return "A case of a whole folder keeps \"{$key}\".";
				}
			}
			$files = lexbunker_folder_pdfs( $copy );
			if ( lexbunker_case_files( $case )['files'] !== $files || 11 !== count( $files ) ) {
				return 'The case\'s files are ' . count( lexbunker_case_files( $case )['files'] ) . ' where the folder holds ' . count( $files ) . '.';
			}
			$names = array_map( 'basename', array_column( lexbunker_papers( $case ), 'file' ) );
			if ( ! in_array( 'notes.pdf', $names, true ) || ! in_array( 'Document List.pdf', $names, true ) || 11 !== count( $names ) || $dl_roe !== get_term_meta( $case, 'number', true ) ) {
				return 'The case holds ' . wp_json_encode( $names ) . '.';
			}
			$again = lexbunker_list_folder( $copy );
			if ( is_wp_error( $again ) || $again['case'] !== $case || 0 !== $again['left'] || '' !== $again['only'] || 0 !== $again['passed'] ) {
				return 'Listed again, it was answered ' . wp_json_encode( is_wp_error( $again ) ? $again->get_error_message() : $again ) . '.';
			}
			foreach ( lexbunker_paper_ids( $case ) as $id ) {
				if ( metadata_exists( 'post', $id, '_lexbunker_gone' ) ) {
					return 'A paper of the case was marked as gone when its folder was listed again.';
				}
			}
			return metadata_exists( 'term', $case, 'only' ) ? 'Listing a case of a whole folder gave it a number to be limited to.' : true;
		} finally {
			$dl_forget( array( $case ) );
		}
	}
);

$check(
	'downloads-missing',
	'Reading a case',
	'What is not here yet is each paper NYSCEF\'s Document List names that the case holds no paper for, with its type, the day NYSCEF received it, its motion and its status, in the court\'s order; a paper added to the folder leaves it when the folder is read again, a "Deleted" or "Error" row names nothing, and a case with no list, or not from NYSCEF, has none',
	static function () use ( $dl_make, $dl_roe, $dl_forget ) {
		$home = $dl_make( 'missing' );
		$roe  = lexbunker_import_folder( $home, $dl_roe );
		if ( is_wp_error( $roe ) ) {
			return $roe->get_error_message();
		}
		$case = $roe['case'];
		$made = array( $case );
		try {
			$missing = lexbunker_missing_listed( $case );
			$says    = array_map( static fn ( array $paper ): array => array( $paper['number'], $paper['title'], $paper['filed'], $paper['motion'], $paper['status'] ), $missing );
			$expect  = array(
				array( 6, 'NOTICE OF MOTION', '2024-06-03', 2, 'Processed' ),
				array( 7, 'AFFIDAVIT IN SUPPORT', '2024-06-03', 2, 'Processed' ),
				array( 8, 'EXHIBIT', '2024-06-03', 2, 'Processed' ),
			);
			if ( $expect !== $says ) {
				return 'The papers not here yet are ' . wp_json_encode( $says ) . ' where papers 6, 7 and 8 were expected: 6 lies two folders down, beyond what is looked at.';
			}
			// The paper two folders down is the one asked for: brought up to the folder, it is no longer missing.
			copy( "{$home}/Case papers/Older/6_I2099000123_Jane_Q_Roe_v_John_Q_Public_NOTICE_OF_MOTION_6.pdf", "{$home}/6_I2099000123_Jane_Q_Roe_v_John_Q_Public_NOTICE_OF_MOTION_6.pdf" );
			$listed = lexbunker_list_folder( $home, $dl_roe );
			lexbunker_read_folder( $case );
			if ( is_wp_error( $listed ) || array( 7, 8 ) !== array_column( lexbunker_missing_listed( $case ), 'number' ) ) {
				return 'With paper 6 in the folder, what is not here yet is ' . wp_json_encode( array_column( lexbunker_missing_listed( $case ), 'number' ) ) . '.';
			}
			// A list whose rows are of every status NYSCEF prints.
			$term = wp_insert_term( 'Missing statuses', LEXBUNKER_CASE );
			if ( is_wp_error( $term ) ) {
				return $term->get_error_message();
			}
			$crafted = (int) $term['term_id'];
			$made[]  = $crafted;
			update_term_meta( $crafted, 'court', 'nyscef' );
			$list_id = wp_insert_post(
				array(
					'post_type'   => LEXBUNKER_PAPER,
					'post_status' => 'publish',
					'post_title'  => 'Document List',
				)
			);
			wp_set_object_terms( $list_id, $crafted, LEXBUNKER_CASE );
			$row = static fn ( string $title, string $status ): array => array(
				'title'  => $title,
				'filed'  => '2024-01-02',
				'motion' => 0,
				'filer'  => 'Roe, J.',
				'status' => $status,
				'note'   => '',
			);
			update_post_meta(
				$list_id,
				'_lexbunker_list',
				array(
					1 => $row( 'SUMMONS', 'Processed' ),
					2 => $row( '', 'Deleted' ),
					3 => $row( '', 'Error' ),
					4 => $row( 'NOTICE OF MOTION', 'Returned For Correction' ),
				)
			);
			$held = wp_insert_post(
				array(
					'post_type'   => LEXBUNKER_PAPER,
					'post_status' => 'publish',
					'post_title'  => 'Paper 1',
				)
			);
			wp_set_object_terms( $held, $crafted, LEXBUNKER_CASE );
			update_post_meta( $held, '_lexbunker_number', 1 );
			$statuses = array_map( static fn ( array $paper ): array => array( $paper['number'], $paper['status'] ), lexbunker_missing_listed( $crafted ) );
			if ( array( array( 4, 'Returned For Correction' ) ) !== $statuses ) {
				return 'Of a list with a paper held, a deleted entry, an error and one returned for correction, what is not here yet is ' . wp_json_encode( $statuses ) . '.';
			}
			update_term_meta( $crafted, 'court', 'pacer' );
			if ( lexbunker_missing_listed( $crafted ) ) {
				return 'A case that is not from NYSCEF has a list of what is not here yet.';
			}
			update_term_meta( $crafted, 'court', 'nyscef' );
			delete_post_meta( $list_id, '_lexbunker_list' );
			return lexbunker_missing_listed( $crafted ) ? 'A case with no Document List has a list of what is not here yet.' : true;
		} finally {
			$dl_forget( $made );
		}
	}
);

$check(
	'downloads-routes',
	'Reading a case',
	'The screen is asked which case by the import route, which answers the question as `choose` and no error, makes the case when it is given the number, reads it a few papers at a time, and tells what is not here yet from a route of its own',
	static function () use ( $dl_make, $dl_roe, $dl_acme, $dl_forget ) {
		$home = $dl_make( 'routes' );
		$made = array();
		$ask  = static function ( string $method, string $route, array $params ): WP_REST_Response {
			$request = new WP_REST_Request( $method, "/lexbunker/v1/{$route}" );
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
			return rest_do_request( $request );
		};
		try {
			$asked = $ask( 'POST', 'import', array( 'folder' => $home ) );
			$data  = $asked->get_data();
			if ( 200 !== $asked->get_status() || ! isset( $data['choose']['cases'] ) || 4 !== count( $data['choose']['cases'] ) || 8 !== ( $data['choose']['others'] ?? 0 ) || isset( $data['choose']['status'] ) || ! str_contains( (string) ( $data['choose']['message'] ?? '' ), $dl_roe ) ) {
				return 'The import route asked which case with ' . $asked->get_status() . ' ' . wp_json_encode( $data ) . '.';
			}
			$made_one = $ask(
				'POST',
				'import',
				array(
					'folder' => $home,
					'number' => $dl_roe,
				)
			);
			$one      = $made_one->get_data();
			if ( 200 !== $made_one->get_status() || empty( $one['case'] ) || $dl_roe !== $one['only'] || 7 !== $one['total'] ) {
				return 'The import route, given the number, answered ' . $made_one->get_status() . ' ' . wp_json_encode( $one ) . '.';
			}
			$made[] = $one['case'];
			$step   = $ask( 'POST', 'import/read', array( 'case' => $one['case'] ) )->get_data();
			if ( 0 !== $step['left'] || 7 !== $step['total'] || ! $step['listed'] || $dl_roe !== $step['number'] ) {
				return 'Reading the case answered ' . wp_json_encode( array_diff_key( $step, array( 'papers' => 1 ) ) ) . '.';
			}
			$missing = $ask( 'GET', 'missing', array( 'case' => $one['case'] ) );
			$said    = $missing->get_data();
			if ( 200 !== $missing->get_status() || array( 6, 7, 8 ) !== array_column( $said['papers'] ?? array(), 'number' ) || $home !== $said['folder'] || $dl_roe !== $said['only'] || 13 !== $said['passed'] || ! $said['listed'] ) {
				return 'The route for what is not here yet answered ' . $missing->get_status() . ' ' . wp_json_encode( $said ) . '.';
			}
			$whole = $ask(
				'POST',
				'import',
				array(
					'folder' => $home,
					'whole'  => true,
				)
			);
			if ( 409 !== $whole->get_status() ) {
				$made[] = $whole->get_data()['case'] ?? 0;
				return 'Every PDF of a folder that has a case for a number answered ' . $whole->get_status() . '.';
			}
			$both = $ask(
				'POST',
				'import',
				array(
					'folder' => $home,
					'number' => $dl_acme,
					'whole'  => true,
				)
			);
			if ( 400 !== $both->get_status() ) {
				return 'A number and the whole folder together answered ' . $both->get_status() . '.';
			}
			$gone = $ask( 'GET', 'missing', array( 'case' => 99999999 ) );
			return 404 === $gone->get_status() ? true : 'What is not here yet of a case that is not there answered ' . $gone->get_status() . '.';
		} finally {
			$dl_forget( $made );
		}
	}
);

$check(
	'downloads-cli',
	'Command line',
	'`wp lexbunker import` of a folder that holds several cases stops and says which, with each number, caption and papers and how to say which; with --number it reads only that case and says how many PDFs it passed over and which papers are not here yet; --all reads the whole folder; and `wp lexbunker missing` lists the papers the Document List names that the folder lacks, in plain words when it cannot',
	static function () use ( $dl_make, $dl_roe, $dl_acme, $dl_lee, $wp, $rows, $dl_forget ) {
		$home = $dl_make( 'cli' );
		$made = array();
		try {
			$asked = $wp( "import {$home}" );
			foreach ( array( $dl_roe, $dl_acme, $dl_lee, 'Jane Q Roe v. John Q Public, 6 papers', '--number=<index number>', '--all', 'directly inside it' ) as $part ) {
				if ( 0 === $asked->return_code || ! str_contains( $asked->stderr, $part ) ) {
					return "`wp lexbunker import` of a folder of four cases ended with {$asked->return_code} and said " . substr( $asked->stderr, 0, 300 ) . " without \"{$part}\".";
				}
			}
			$ran = $wp( "import {$home} --number={$dl_roe}" );
			if ( 0 !== $ran->return_code || ! str_contains( $ran->stdout, 'Success: Jane Q Roe v. John Q Public (I2099000123): 7 added' ) || ! str_contains( $ran->stdout, '13 other PDFs were passed over' ) || ! str_contains( $ran->stdout, 'directly inside it' ) || ! str_contains( $ran->stdout, 'Not here yet: the Document List names 3 papers that are not in the folder: 6, 7, 8. Download them from NYSCEF into ' . $home ) ) {
				return '`wp lexbunker import --number` ended with ' . $ran->return_code . ' and printed: ' . substr( $ran->stdout . $ran->stderr, 0, 500 );
			}
			// The case is named by its id: the site may hold other cases with this number.
			$case   = lexbunker_case_at( $home, $dl_roe );
			$made[] = $case;
			$both   = $wp( "import {$home} --number={$dl_roe} --all" );
			$typed  = $wp( "import {$home} --number=banana" );
			if ( 0 === $both->return_code || ! str_contains( $both->stderr, 'not both' ) || 0 === $typed->return_code || ! str_contains( $typed->stderr, 'is not an index number' ) ) {
				return 'A number and --all together, or a number that is not one, was answered ' . wp_json_encode( array( $both->stderr, $typed->stderr ) ) . '.';
			}
			$missing = $rows( "missing {$case} --format=json" );
			if ( ! is_array( $missing ) || array( 6, 7, 8 ) !== array_column( $missing, 'number' ) || 'NOTICE OF MOTION' !== $missing[0]['title'] || '2024-06-03' !== $missing[0]['received'] ) {
				return is_array( $missing ) ? '`wp lexbunker missing` listed ' . wp_json_encode( $missing ) . '.' : $missing;
			}
			// A case whose folder holds no Document List cannot say what is missing, and says so.
			$lee    = $wp( "import {$home} --number={$dl_lee}" );
			$made[] = lexbunker_case_at( $home, $dl_lee );
			$no     = $wp( "missing {$made[1]}" );
			if ( 0 !== $lee->return_code || 0 === $no->return_code || ! str_contains( $no->stderr, 'holds no Document List from NYSCEF' ) ) {
				return '`wp lexbunker missing` of a case with no list ended with ' . $no->return_code . ' and said ' . substr( $no->stderr, 0, 300 ) . '.';
			}
			// Every PDF of the folder, asked for: it holds the numbers' cases already, so it is refused in plain words.
			$all = $wp( "import {$home} --all" );
			if ( 0 === $all->return_code || ! str_contains( $all->stderr, 'already has a case for index number' ) ) {
				return '`wp lexbunker import --all` of a folder that has cases for numbers ended with ' . $all->return_code . ' and said ' . substr( $all->stderr, 0, 300 ) . '.';
			}
			return true;
		} finally {
			$dl_forget( $made );
		}
	}
);

$check(
	'downloads-list-heading',
	'Reading a case',
	'A Document List is told for an index number by the heading the reader of the list knows, whether the first page lays it on one line or on lines apart, with the number on the label\'s line or under it, or followed by a year, which the number is known with and without; a list of another number, a list that names none, and a paper that only mentions the list and the number are not taken for it',
	static function () use ( $dl_roe, $dl_acme ) {
		$key     = lexbunker_index_key( $dl_roe );
		$for     = static fn ( string $first ): bool => lexbunker_is_nyscef_list( $first ) && in_array( $key, lexbunker_list_index_keys( $first ), true );
		$columns = "       NYSCEF                                      Document List\n       Example County Supreme Court      Index # I2099000123       Created on:07/01/2031 10:00 AM\n\nCase Caption:   Jane Q Roe v. John Q Public\nJudge Name:     Pat Example\nDoc#     Document Type/Information        Status      Date Received      Filed By\n1        SUMMONS       Processed   01/06/2031      Roe, J.";
		$apart   = "NYSCEF\nExample County Supreme Court\nCase Caption:\nJudge Name:\nDocument List\nIndex # I2099000123\nCreated on:07/01/2031 10:00 AM\nJane Q Roe v. John Q Public\nPat Example\nDoc#\nDocument Type/Information\nStatus\nDate Received\nFiled By\n1\nSUMMONS";
		$shapes  = array(
			'one line'             => $columns,
			'lines apart'          => $apart,
			'the number under it'  => str_replace( "Index # I2099000123\n", "Index #\nI2099000123\n", $apart ),
			'a year after it'      => str_replace( 'I2099000123       Created', 'I2099000123/2024       Created', $columns ),
			'small letters'        => str_replace( 'I2099000123', 'i2099-000123', $columns ),
			'a colon after Index #' => str_replace( 'Index #', 'Index #:', $columns ),
		);
		$wrong = array_keys( array_filter( $shapes, static fn ( string $first ): bool => ! $for( $first ) ) );
		if ( $wrong ) {
			return 'The list was not told for its number where the heading was laid: ' . implode( '; ', $wrong ) . '.';
		}
		// A number printed with a year is known by the number alone and by the number with the year, as a download's name may carry either.
		$year = lexbunker_list_index_keys( $shapes['a year after it'] );
		foreach ( array( $key, lexbunker_index_key( $dl_roe . '2024' ) ) as $known ) {
			if ( ! in_array( $known, $year, true ) ) {
				return "A list that prints a year after its number was not known by {$known}, only by " . wp_json_encode( $year ) . '.';
			}
		}
		$not = array(
			'a list of another number'    => str_replace( 'I2099000123', $dl_acme, $columns ),
			'a longer number'             => str_replace( 'I2099000123', $dl_roe . '4', $columns ),
			'a heading with no number'    => str_replace( 'Index # I2099000123       Created', 'Index #       Created', $columns ),
			'a paper that mentions both'  => "AFFIRMATION\n\nThe NYSCEF\nDocument List\nshows that no opposition was filed in Index # I2099000123, as Doc# 14 confirms.\n\nCounsel affirms the following.",
		);
		$taken = array_keys( array_filter( $not, $for ) );
		return $taken ? 'These were taken for the list: ' . implode( '; ', $taken ) . '.' : true;
	}
);

$check(
	'downloads-mailed-list',
	'Reading a case',
	'A copy of the Document List that came with a message is not found as the list of a case limited to its number, though the same file is where the folder holds it',
	static function () use ( $dl_roe ) {
		$key  = lexbunker_index_key( $dl_roe );
		$dir  = lexbunker_mail_folder( true ) . '/downloads-list';
		$copy = $dir . '/Document List.pdf';
		wp_mkdir_p( $dir );
		copy( '/cases/nyscef/Document List.pdf', $copy );
		try {
			$kept   = lexbunker_is_list_for( '/cases/nyscef/Document List.pdf', $key );
			$mailed = lexbunker_is_list_for( $copy, $key );
		} finally {
			wp_delete_file( $copy );
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the folder this check made, now empty.
		}
		if ( ! $kept ) {
			return 'The Document List was not found as the list of its own number where it is kept.';
		}
		return $mailed ? 'A copy kept under the mail folder was found as the list.' : true;
	}
);

$check(
	'downloads-ambiguous',
	'Reading a case',
	'Words that name more than one case mean none of them: a caption that two index numbers of one folder share, or a case number read from a folder of downloads and from a folder of its own, is refused in plain words that list the cases with the id to say instead; the id, the slug, and a name or number only one case has still find their case',
	static function () use ( $dl_make, $dl_put, $dl_base, $dl_roe, $dl_own, $wp, $dl_forget ) {
		$home = $dl_make( 'ambiguous' );
		$made = array();
		try {
			$roe = lexbunker_list_folder( $home, $dl_roe );
			$own = lexbunker_list_folder( $home, $dl_own );
			if ( is_wp_error( $roe ) || is_wp_error( $own ) ) {
				return is_wp_error( $roe ) ? $roe->get_error_message() : $own->get_error_message();
			}
			$made = array( $roe['case'], $own['case'] );
			$name = 'Jane Q Roe v. John Q Public';
			if ( lexbunker_find_case( $name ) || lexbunker_find_case( strtolower( $name ) ) ) {
				return 'A caption that two cases carry found one of them.';
			}
			$said = lexbunker_tool_case( array( 'case' => $name ) );
			if ( ! is_wp_error( $said ) || 'lexbunker_case_ambiguous' !== $said->get_error_code() ) {
				return 'A caption that two cases carry was answered ' . wp_json_encode( is_wp_error( $said ) ? $said->get_error_code() : $said['id'] ) . '.';
			}
			$words = $said->get_error_message();
			foreach ( array( "More than one case answers to \"{$name}\"", 'Say which, by its id', "(id {$roe['case']}, index number {$dl_roe})", "(id {$own['case']}, index number {$dl_own})" ) as $part ) {
				if ( ! str_contains( $words, $part ) ) {
					return "The refusal does not say \"{$part}\": {$words}";
				}
			}
			foreach ( array( $roe, $own ) as $listed ) {
				$slug = get_term( $listed['case'], LEXBUNKER_CASE )->slug;
				if ( ( lexbunker_find_case( (string) $listed['case'] )['id'] ?? 0 ) !== $listed['case'] || ( lexbunker_find_case( $slug )['id'] ?? 0 ) !== $listed['case'] ) {
					return "The case {$listed['case']} was not found by its id and its slug.";
				}
			}
			if ( ( lexbunker_find_case( strtolower( $dl_own ) )['id'] ?? 0 ) !== $own['case'] ) {
				return 'A case number only one case has did not find it.';
			}
			// The same case number read from a folder of its own: two cases, or more, carry it.
			$copy = "{$dl_base}/ambiguous-whole";
			foreach ( glob( '/cases/nyscef/*.pdf' ) as $path ) {
				$dl_put( $path, $copy, basename( $path ) );
			}
			$whole = lexbunker_import_folder( $copy );
			if ( is_wp_error( $whole ) ) {
				return $whole->get_error_message();
			}
			$made[] = $whole['case'];
			$by     = lexbunker_tool_case( array( 'case' => $dl_roe ) );
			if ( lexbunker_find_case( $dl_roe ) || ! is_wp_error( $by ) || 'lexbunker_case_ambiguous' !== $by->get_error_code() || ! str_contains( $by->get_error_message(), "(id {$whole['case']}, case number {$dl_roe})" ) || ! str_contains( $by->get_error_message(), "(id {$roe['case']}, index number {$dl_roe})" ) ) {
				return 'A case number that more than one case carries was answered ' . wp_json_encode( is_wp_error( $by ) ? $by->get_error_message() : $by['id'] ) . '.';
			}
			// What an agent is told of cases that share a name or a number names no folder on this computer: they are told apart by id and number.
			$told = array();
			foreach ( array(
				'a name two cases carry'   => array( 'case' => $name ),
				'a number two cases carry' => array( 'case' => $dl_roe ),
				'a name no case has'       => array( 'case' => 'No such caption' ),
				'no case at all'           => array(),
			) as $how => $input ) {
				$answer = lexbunker_tool_case( $input );
				if ( ! is_wp_error( $answer ) ) {
					return "Asked with {$how}, the tools answered with a case.";
				}
				$told[ $how ] = $answer->get_error_message();
			}
			$kept = array_merge( array( $dl_base ), array_filter( array_column( lexbunker_cases(), 'folder' ), 'strlen' ) );
			foreach ( $told as $how => $words ) {
				foreach ( $kept as $folder ) {
					if ( str_contains( $words, $folder ) ) {
						return "What an agent is told when asked with {$how} names the folder {$folder}: {$words}";
					}
				}
			}
			// The command line says it in the same words, adds where each case is kept for the person running it, and does nothing.
			$ran = $wp( "status {$dl_roe}" );
			if ( 0 === $ran->return_code || ! str_contains( $ran->stderr, 'More than one case answers to' ) || ! str_contains( $ran->stderr, "(id {$whole['case']}, case number {$dl_roe})" ) || ! str_contains( $ran->stderr, "id {$whole['case']} is in {$copy}" ) || ! str_contains( $ran->stderr, "id {$roe['case']} is in {$home}" ) ) {
				return '`wp lexbunker status` of a case number that more than one case carries ended with ' . $ran->return_code . ' and said ' . substr( $ran->stderr, 0, 300 ) . '.';
			}
			return true;
		} finally {
			$dl_forget( $made );
		}
	}
);

$check(
	'downloads-export',
	'Reading a case',
	'Two cases of one folder write their mail to folders of their own, each under its index number in `Correspondence`, and a case of a whole folder keeps writing where it always did',
	static function () use ( $dl_make, $dl_put, $dl_base, $dl_roe, $dl_own, $dl_forget ) {
		$home = $dl_make( 'export' );
		$made = array();
		try {
			$roe = lexbunker_list_folder( $home, $dl_roe );
			$own = lexbunker_list_folder( $home, $dl_own );
			if ( is_wp_error( $roe ) || is_wp_error( $own ) ) {
				return is_wp_error( $roe ) ? $roe->get_error_message() : $own->get_error_message();
			}
			$made = array( $roe['case'], $own['case'] );
			$in   = "{$home}/" . LEXBUNKER_EXPORT_FOLDER;
			$said = array(
				'one'     => lexbunker_export_folder( $roe['case'], array() ),
				'another' => lexbunker_export_folder( $own['case'], array() ),
				'who'     => lexbunker_export_folder( $roe['case'], array( 'counsel@example.com', '@example.org' ) ),
			);
			$want = array(
				'one'     => "{$in}/{$dl_roe}/" . LEXBUNKER_EXPORT_ALL,
				'another' => "{$in}/{$dl_own}/" . LEXBUNKER_EXPORT_ALL,
				'who'     => "{$in}/{$dl_roe}/counsel@example.com + example.org",
			);
			if ( $want !== $said ) {
				return 'Mail is written to ' . wp_json_encode( $said ) . ' where ' . wp_json_encode( $want ) . ' were expected.';
			}
			$copy = "{$dl_base}/export-whole";
			foreach ( glob( '/cases/nyscef/*.pdf' ) as $path ) {
				$dl_put( $path, $copy, basename( $path ) );
			}
			$whole = lexbunker_import_folder( $copy );
			if ( is_wp_error( $whole ) ) {
				return $whole->get_error_message();
			}
			$made[] = $whole['case'];
			$was    = lexbunker_export_folder( $whole['case'], array() );
			return "{$copy}/" . LEXBUNKER_EXPORT_FOLDER . '/' . LEXBUNKER_EXPORT_ALL === $was ? true : "A case of a whole folder writes its mail to {$was}.";
		} finally {
			$dl_forget( $made );
		}
	}
);
