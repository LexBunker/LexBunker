<?php
/**
 * Checks the readers that run programs on the host: poppler's pdftotext for
 * a page's words, and pdftoppm with tesseract for a scanned page.
 *
 *   php bin/check-native.php <folder made by bin/lib/generated-case.mjs>
 *
 * WordPress is not loaded. includes/read.php, includes/nyscef.php and
 * includes/transcript.php are required as they are, with the two WordPress
 * functions read.php calls standing in below, and the bundled PHP parser
 * left out, so an answer can only have come from the programs.
 *
 * Prints one line per check, tab separated (status, id, name, detail), and
 * exits 1 when any check fails. bin/scorecard.mjs puts the lines on the card.
 */

declare( strict_types = 1 );

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

/** Stands in for WordPress's get_temp_dir(), which is loaded on every request. wp_tempnam() is not stood in for: it lives in wp-admin, which a REST request does not load, so reading a scan must not call it. */
function get_temp_dir(): string {
	return trailingslashit( sys_get_temp_dir() );
}

/** Stands in for WordPress's trailingslashit(). */
function trailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ) . '/';
}

/** Stands in for WordPress's wp_delete_file(). */
function wp_delete_file( string $file ): void {
	if ( is_file( $file ) ) {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}
}

require dirname( __DIR__ ) . '/includes/read.php';
require dirname( __DIR__ ) . '/includes/nyscef.php';
require dirname( __DIR__ ) . '/includes/transcript.php';

$folder = rtrim( (string) ( $argv[1] ?? '' ), '/' );
$saved  = $folder . '/saved';
$failed = false;
$check  = static function ( string $id, string $name, callable $test ) use ( &$failed ): void {
	try {
		$found = $test();
	} catch ( Throwable $e ) {
		$found = $e->getMessage();
	}
	$failed = $failed || true !== $found;
	echo implode( "\t", array( true === $found ? 'pass' : 'fail', $id, $name, true === $found ? '' : preg_replace( '/\s+/', ' ', (string) $found ) ) ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
};
$file   = static function ( string $pattern ) use ( $folder ): string {
	$found = glob( $folder . '/' . $pattern );
	if ( ! $found ) {
		throw new RuntimeException( "No {$pattern} in {$folder}." );
	}
	return $found[0];
};

$check(
	'native-text',
	'With poppler on the host, a page\'s words and its stamp are read by pdftotext',
	static function () use ( $file ) {
		if ( '' === lexbunker_program( 'pdftotext' ) ) {
			return 'pdftotext was not found.';
		}
		$pages = lexbunker_pdf_pages( $file( 'nyscef/5_*.pdf' ) );
		if ( 1 !== count( $pages ) || false === strpos( $pages[0], 'ORDERED that the motion for temporary custody is granted' ) ) {
			return 'Paper 5 read as ' . scorecard_json( $pages ) . '.';
		}
		$stamp  = lexbunker_read_stamp( $pages[0] );
		$expect = array(
			'court'  => 'nyscef',
			'number' => 5,
			'filed'  => '2024-05-20',
		);
		return $expect === $stamp ? true : 'The stamp read as ' . scorecard_json( $stamp ) . '.';
	}
);

$check(
	'native-federal',
	'With poppler on the host, a federal header in two lines is read at the foot of a page, with a line of the page\'s own between them',
	static function () use ( $saved ) {
		$pages = lexbunker_pdf_pages( $saved . '/Doc 1.pdf' );
		// The made-up page must still read as the court's does: the header's first line, a line of the form's own, then its second.
		if ( 2 !== count( $pages ) || ! preg_match( '/Entered [\d\/]+ [\d:]+,\n[^\n]*Official Form 101[^\n]*\nDescription: /', $pages[0] ) ) {
			return 'The petition\'s first page read as ' . scorecard_json( $pages[0] ?? null ) . '.';
		}
		$stamp  = lexbunker_read_stamp( $pages[0] );
		$expect = array(
			'court'       => 'pacer',
			'number'      => 1,
			'filed'       => '2031-03-03',
			'case_number' => '3-31-40125-abc',
		);
		if ( $expect !== $stamp ) {
			return 'The header read as ' . scorecard_json( $stamp ) . '.';
		}
		// A scan the court stamped has the header for all its text, and a paper kept from before it was filed has none.
		$only = lexbunker_read_stamp( lexbunker_pdf_pages( $saved . '/Doc 12.pdf' )[0] ?? '' );
		$none = lexbunker_read_stamp( lexbunker_pdf_pages( $saved . '/Doc 9.pdf' )[0] ?? '' );
		return array( 12, '2031-03-10' ) === array( $only['number'] ?? null, $only['filed'] ?? null ) && array() === $none ? true : 'A page that is only its header read as ' . scorecard_json( $only ) . ', and a page with none as ' . scorecard_json( $none ) . '.';
	}
);

$check(
	'native-list',
	'With poppler on the host, the Document List is read by its columns',
	static function () use ( $file ) {
		$path = $file( 'nyscef/Document List.pdf' );
		if ( ! lexbunker_is_nyscef_list( lexbunker_pdf_pages( $path )[0] ?? '' ) ) {
			return 'Read plainly, the first page is not recognised as the Document List.';
		}
		$pages = lexbunker_pdf_pages( $path, true );
		if ( ! preg_match( '/ {3,}Filed By/', $pages[0] ?? '' ) ) {
			return 'Read with columns, the header is not laid out in columns.';
		}
		$rows = lexbunker_read_nyscef_list( implode( "\n", $pages ) );
		$said = array( array_keys( $rows ), $rows[2]['motion'] ?? null, $rows[2]['filer'] ?? null, $rows[9]['filed'] ?? null, $rows[9]['filer'] ?? null );
		return array( range( 1, 9 ), 1, 'Roe, J.', '2024-07-01', 'Court User' ) === $said ? true : 'The list read as ' . scorecard_json( $said ) . '.';
	}
);

$check(
	'native-ocr',
	'With tesseract on the host, the import reads a scanned page',
	static function () use ( $file ) {
		$path  = $file( 'nyscef/9_*.pdf' );
		$pages = lexbunker_pdf_pages( $path );
		if ( array( '' ) !== $pages ) {
			return 'The scan should be one page with no text; pdftotext gave ' . scorecard_json( $pages ) . '.';
		}
		$words = lexbunker_ocr_page( $path, 1 );
		return false !== strpos( $words, 'ORDER OF THE COURT' ) ? true : 'The scanned page read as ' . scorecard_json( $words ) . '.';
	}
);

$check(
	'native-stamped',
	'With poppler and tesseract on the host, a scan the court stamped is told from print by its picture and read by OCR, the stamp kept as the court set it; an empty sheet and a cover of print stay their text',
	static function () use ( $folder, $saved ) {
		if ( '' === lexbunker_program( 'pdfimages' ) ) {
			return 'pdfimages was not found.';
		}
		// What each page turns out to be: whether its text layer is next to nothing but the stamp, whether it has a picture, and what OCR's reading leaves it as.
		$read = static function ( string $path, int $page ): array {
			$layer = lexbunker_pdf_pages( $path )[ $page - 1 ] ?? '';
			$words = lexbunker_ocr_page( $path, $page );
			return array( lexbunker_is_thin( $layer ), lexbunker_page_has_picture( $path, $page ), $layer ) + array( 3 => lexbunker_ocr_over( $layer, $words ) );
		};
		$order = $read( $folder . '/stamped/Stamped order.pdf', 1 );
		$stamp = lexbunker_read_stamp( $order[3][0] );
		if ( array( true, true ) !== array( $order[0], $order[1] ) || true !== $order[3][1] || ! str_starts_with( $order[3][0], $order[2] . "\n\n" ) || ! str_contains( $order[3][0], 'ORDER OF THE COURT' )
			|| 1 !== substr_count( $order[3][0], 'RECEIVED NYSCEF' ) || array( 12, '2031-07-01' ) !== array( $stamp['number'] ?? null, $stamp['filed'] ?? null ) ) {
			return 'The stamped scan read as ' . scorecard_json( $order ) . '.';
		}
		$blank = $read( $folder . '/stamped/Stamped blank.pdf', 1 );
		if ( array( true, true, false ) !== array( $blank[0], $blank[1], $blank[3][1] ) || $blank[2] !== $blank[3][0] ) {
			return 'The stamped empty sheet read as ' . scorecard_json( $blank ) . '.';
		}
		$cover = $folder . '/stamped/Exhibit cover.pdf';
		$note  = lexbunker_pdf_pages( $folder . '/stamped/A note.pdf' )[0] ?? '';
		if ( ! lexbunker_is_thin( lexbunker_pdf_pages( $cover )[0] ?? '' ) || false !== lexbunker_page_has_picture( $cover, 1 ) || lexbunker_is_thin( $note ) ) {
			return 'The cover of print has ' . scorecard_json( lexbunker_page_has_picture( $cover, 1 ) ) . ' for a picture, and the note nobody stamped reads as ' . scorecard_json( $note ) . '.';
		}
		// The federal scan: its first page's picture has words, its second's has none.
		$first  = $read( $saved . '/Doc 12.pdf', 1 );
		$second = $read( $saved . '/Doc 12.pdf', 2 );
		return true === $first[3][1] && str_contains( $first[3][0], 'ORDER OF THE COURT' ) && 12 === ( lexbunker_read_stamp( $first[3][0] )['number'] ?? null ) && false === $second[3][1]
			? true
			: 'The federal scan\'s pages read as ' . scorecard_json( array( $first[3], $second[3] ) ) . '.';
	}
);

$check(
	'native-header-scan',
	'With poppler on the host, a scan with a header of another program\'s over it is a scan to read, whatever its layer holds; print with a small picture on it and a plain note are not',
	static function () use ( $folder ) {
		if ( '' === lexbunker_program( 'pdfimages' ) || '' === lexbunker_program( 'pdfinfo' ) ) {
			return 'pdfimages and pdfinfo were not found.';
		}
		$is = static function ( string $file ) use ( $folder ): array {
			$path  = $folder . '/stamped/' . $file;
			$layer = lexbunker_pdf_pages( $path )[0] ?? '';
			return array( lexbunker_is_thin( $layer ), lexbunker_page_is_scan( $path, 1, $layer ), round( (float) lexbunker_page_picture_cover( $path, 1 ), 2 ) );
		};
		$header = $is( 'Header scan.pdf' );
		$mark   = $is( 'Letterhead print.pdf' );
		$note   = $is( 'A note.pdf' );
		if ( array( false, true ) !== array_slice( $header, 0, 2 ) || $header[2] < LEXBUNKER_SCAN_COVER ) {
			return 'The scan under another program\'s header read as ' . scorecard_json( $header ) . ' (thin, a scan, picture covers).';
		}
		if ( array( false, false ) !== array_slice( $mark, 0, 2 ) || $mark[2] >= LEXBUNKER_SCAN_COVER || false !== $note[1] ) {
			return 'Print read as ' . scorecard_json( array( $mark, $note ) ) . '.';
		}
		return true;
	}
);

$check(
	'native-transcript',
	'With poppler on the host, a transcript is known from its pages as they are first read, and laid out each of its lines keeps its number',
	static function () use ( $file ) {
		foreach ( array( 'hearings/3_*.pdf', 'hearings/Trial volume 2.pdf' ) as $pattern ) {
			$path  = $file( $pattern );
			$plain = lexbunker_pdf_pages( $path );
			$laid  = lexbunker_pdf_pages( $path, true );
			if ( ! lexbunker_is_transcript( $plain ) || ! lexbunker_is_transcript( $laid ) ) {
				return basename( $path ) . ' is not known for a transcript ' . ( lexbunker_is_transcript( $plain ) ? 'laid out.' : 'as it is first read.' );
			}
			if ( count( $laid ) !== count( $plain ) || lexbunker_transcript_hearing( $laid[0] ) !== lexbunker_transcript_hearing( $plain[0] ) ) {
				return basename( $path ) . ' laid out has ' . count( $laid ) . ' pages of ' . count( $plain ) . ', heard "' . lexbunker_transcript_hearing( $laid[0] ) . '" where first read it says "' . lexbunker_transcript_hearing( $plain[0] ) . '".';
			}
		}
		$argued = lexbunker_pdf_pages( $file( 'hearings/3_*.pdf' ) );
		$stamp  = lexbunker_read_stamp( $argued[0] );
		$expect = array(
			'court'  => 'nyscef',
			'number' => 3,
			'filed'  => '2031-04-01',
		);
		if ( $expect !== $stamp || '2031-03-10' !== lexbunker_transcript_hearing( $argued[0] ) ) {
			return 'The filed transcript is stamped ' . scorecard_json( $stamp ) . ' and heard "' . lexbunker_transcript_hearing( $argued[0] ) . '".';
		}
		// The seventh line of the trial's first page of testimony: with its number when laid out, apart from it when not.
		$line  = '/^[ \t]*7[ \t]+Q\.[ \t]+Did you sign the delivery receipt\?[ \t]*$/m';
		$trial = $file( 'hearings/Trial volume 2.pdf' );
		if ( ! preg_match( $line, lexbunker_pdf_pages( $trial, true )[1] ) ) {
			return 'Laid out, the page reads ' . scorecard_json( lexbunker_pdf_pages( $trial, true )[1] ) . '.';
		}
		return preg_match( $line, lexbunker_pdf_pages( $trial )[1] ) ? 'Read without its layout the page kept its lines too, so this check no longer shows why a transcript is laid out.' : true;
	}
);

$check(
	'native-transcript-lines',
	'With poppler on the host, a page of a transcript is read by line under the number the reporter printed on it, and a cover, a word index and a page read without its layout are not',
	static function () use ( $file ) {
		$trial = $file( 'hearings/Trial volume 2.pdf' );
		$laid  = array_map( 'lexbunker_transcript_page', lexbunker_pdf_pages( $trial, true ) );
		$got   = array_map( static fn ( ?array $page ) => $page ? array( $page['page'], count( $page['lines'] ) ) : null, $laid );
		if ( array( null, array( 101, 25 ), array( 102, 25 ), array( 103, 25 ), null ) !== $got ) {
			return 'Laid out, the pages read by line as ' . scorecard_json( $got ) . '.';
		}
		if ( ! preg_match( '/^Q\.\s+Did you sign the delivery receipt\?$/', $laid[1]['lines'][7] ) || '' !== $laid[1]['lines'][9] ) {
			return 'Lines 7 and 9 of page 101 read ' . scorecard_json( array( $laid[1]['lines'][7], $laid[1]['lines'][9] ) ) . '.';
		}
		// The filed transcript carries the court's stamp above the page's own number, which is still the one number read.
		$argued = array_map( 'lexbunker_transcript_page', lexbunker_pdf_pages( $file( 'hearings/3_*.pdf' ), true ) );
		if ( 2 !== ( $argued[1]['page'] ?? null ) || 'Tr. 2:7-8' !== lexbunker_transcript_cite( 2, 7, 8 ) || 'Tr. 2:7' !== lexbunker_transcript_cite( 2, 7, 7 ) ) {
			return 'The second page of the filed transcript reads as page ' . scorecard_json( $argued[1]['page'] ?? null ) . '.';
		}
		return null === lexbunker_transcript_page( lexbunker_pdf_pages( $trial )[1] ) ? true : 'Read without its layout the page was still read by line.';
	}
);

$check(
	'native-lookalike',
	'With poppler on the host, an affirmation typed on numbered paper and a reporter\'s order form are not taken for transcripts',
	static function () use ( $file ) {
		foreach ( array( 'hearings/4_*.pdf', 'hearings/Transcript request.pdf' ) as $pattern ) {
			$path = $file( $pattern );
			if ( lexbunker_is_transcript( lexbunker_pdf_pages( $path ) ) || lexbunker_is_transcript( lexbunker_pdf_pages( $path, true ) ) ) {
				return basename( $path ) . ' was taken for a transcript.';
			}
		}
		return true;
	}
);

/** A value written out for a check's sentence. */
function scorecard_json( $value ): string {
	return (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}

exit( $failed ? 1 : 0 );
