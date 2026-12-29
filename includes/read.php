<?php
/**
 * Reading a PDF: the words on each page, and what the court put on the file.
 *
 * Nothing here guesses. A document number comes from the name the court's
 * system gave the download, from the stamp on the page, or from a name that
 * states the number and nothing else ("Doc 34.pdf"); a filed date comes from
 * the stamp only. A file that says none of these is still listed, by its name.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Dots per inch a scanned page is rendered at before OCR. */
const LEXBUNKER_OCR_DPI = 300;

/**
 * The words on each page of a PDF, first page first. A page with no text
 * layer comes back as an empty string.
 *
 * It is read by poppler's pdftotext when the host has it (it is faster and
 * reads more files), by the bundled PHP parser otherwise, so a host with no
 * shell still reads text.
 *
 * With `$columns`, poppler keeps each line of the page as one line, its
 * columns padded apart with spaces, which is how a table is read, and a
 * transcript, whose lines then keep their numbers. The bundled parser has
 * one way of reading and separates a line's cells with tabs.
 *
 * @param string $path    The PDF's path.
 * @param bool   $columns Whether to keep the columns of each line apart, for a page that is a table or is set in numbered lines.
 * @return list<string>
 */
function lexbunker_pdf_pages( string $path, bool $columns = false ): array {
	$pdftotext = lexbunker_program( 'pdftotext' );
	if ( $pdftotext ) {
		$out = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- poppler is a program; lexbunker_program() found it only where PHP may run one, and every argument is escaped.
		exec( escapeshellarg( $pdftotext ) . ( $columns ? ' -layout' : '' ) . ' -enc UTF-8 ' . escapeshellarg( $path ) . ' - 2>/dev/null', $out, $failed );
		if ( ! $failed ) {
			// A page whose text layer was laid down twice is read again in the order it was written, where each line keeps its copy beside it.
			return lexbunker_pages_once( lexbunker_form_feed_pages( $out ), static fn (): array => lexbunker_pdftotext_raw( $pdftotext, $path ) );
		}
	}
	if ( class_exists( 'Smalot\\PdfParser\\Parser' ) ) {
		try {
			$pdf = ( new Smalot\PdfParser\Parser() )->parseFile( $path );
			// The bundled parser reads in the order the page was written already.
			return lexbunker_pages_once( array_map( static fn ( $page ): string => trim( (string) $page->getText() ), $pdf->getPages() ) );
		} catch ( Throwable $e ) {
			return array();
		}
	}
	return array();
}

/**
 * The words on a PDF's first page, as lexbunker_pdf_pages() reads them, for
 * a question only that page answers (whether a file is a court's list)
 * without reading the rest. poppler is asked for the one page; the bundled
 * parser has no such way and reads the whole file, so it is only for a PDF
 * small enough that this is quick.
 *
 * @param string $path The PDF's path.
 *
 * @return string '' when the file cannot be read or the page has no text layer.
 */
function lexbunker_pdf_first_page( string $path ): string {
	$pdftotext = lexbunker_program( 'pdftotext' );
	if ( $pdftotext ) {
		$out = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- as in lexbunker_pdf_pages().
		exec( escapeshellarg( $pdftotext ) . ' -f 1 -l 1 -enc UTF-8 ' . escapeshellarg( $path ) . ' - 2>/dev/null', $out, $failed );
		if ( ! $failed ) {
			return lexbunker_form_feed_pages( $out )[0] ?? '';
		}
	}
	return lexbunker_pdf_pages( $path )[0] ?? '';
}

/**
 * The pages pdftotext printed, split at the form feed that ends each one.
 *
 * @param string[] $out The lines it printed.
 * @return list<string>
 */
function lexbunker_form_feed_pages( array $out ): array {
	$pages = explode( "\f", implode( "\n", $out ) );
	// pdftotext ends every page with a form feed, so the last piece is empty.
	if ( count( $pages ) > 1 && '' === trim( (string) end( $pages ) ) ) {
		array_pop( $pages );
	}
	return array_map( 'trim', $pages );
}

/**
 * The words on each page of a PDF in the order the page writes them
 * (pdftotext's -raw), each line as it was written; empty when it fails.
 *
 * @param string $pdftotext The program's path.
 * @param string $path      The PDF's path.
 * @return list<string>
 */
function lexbunker_pdftotext_raw( string $pdftotext, string $path ): array {
	$out = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- as in lexbunker_pdf_pages().
	exec( escapeshellarg( $pdftotext ) . ' -raw -enc UTF-8 ' . escapeshellarg( $path ) . ' - 2>/dev/null', $out, $failed );
	return $failed ? array() : lexbunker_form_feed_pages( $out );
}

/**
 * The share of a page's letters and figures that stand in a stretch
 * written twice in a row, at or above which its text layer was laid down
 * twice: a program that drew the page's words twice, a little apart, or an
 * OCR layer laid over print, gives every word or line twice ("legal legal
 * bills. bills."). Ordinary text repeats a word now and then and a
 * double letter often, and stays far below it.
 */
const LEXBUNKER_DOUBLED_SHARE = 0.5;

/**
 * The share of a doubled page's letters and figures that must stand in a
 * pair for the page to be taken once: below it, what is left would still
 * be twice in places, and the page is read by OCR instead.
 */
const LEXBUNKER_UNDOUBLED_SHARE = 0.95;

/** The fewest letters and figures a page must hold to be found doubled: a page that says less is taken as it is. */
const LEXBUNKER_DOUBLED_LEAST = 40;

/** The longest stretch looked for twice in a row, in bytes: longer than a page's widest line. */
const LEXBUNKER_DOUBLED_REACH = 240;

/**
 * Each page's words once. A page whose text is doubled
 * (lexbunker_page_once()) is taken from the text read in the order the page
 * was written, where each stretch is next to its copy, and kept once; or,
 * when that cannot be done surely, given as no text, so that OCR reads it
 * as it reads a page with no text layer.
 *
 * @param string[]      $pages   The words on each page, as read.
 * @param callable|null $written What gives each page's words in the order the page wrote them; the pages as read when left out.
 * @return list<string>
 */
function lexbunker_pages_once( array $pages, ?callable $written = null ): array {
	$plain = null;
	foreach ( $pages as $at => $page ) {
		if ( lexbunker_page_once( $page )['share'] < LEXBUNKER_DOUBLED_SHARE ) {
			continue;
		}
		$plain        = $plain ?? ( $written ? $written() : $pages );
		$once         = lexbunker_page_once( (string) ( $plain[ $at ] ?? '' ) );
		$pages[ $at ] = $once['share'] >= LEXBUNKER_UNDOUBLED_SHARE ? $once['text'] : '';
	}
	return $pages;
}

/**
 * A page's text with every stretch written twice in a row kept once, and
 * the share of its letters and figures that stood in such a pair
 * (`share`, 0 for a page of fewer than LEXBUNKER_DOUBLED_LEAST).
 *
 * At each word it finds the longest stretch, up to LEXBUNKER_DOUBLED_REACH,
 * that the text gives again straight after it, with only space or a line's
 * end between: "THE COURT: THE COURT:" and "THE COURT:THE COURT:" are both
 * "THE COURT:", and a figure run into its copy, "11", is "1". Only on a
 * page that is doubled throughout does every stretch begin at a copy's
 * start; on any other the share stays low, and its text is not used.
 *
 * @param string $text The words on the page.
 * @return array{text: string, share: float}
 */
function lexbunker_page_once( string $text ): array {
	$all = (int) preg_match_all( '/[\p{L}\p{N}]/u', $text );
	if ( $all < LEXBUNKER_DOUBLED_LEAST ) {
		return array(
			'text'  => $text,
			'share' => 0.0,
		);
	}
	$n     = strlen( $text );
	$once  = '';
	$twice = 0;
	$at    = 0;
	while ( $at < $n ) {
		$char = $text[ $at ];
		if ( ctype_space( $char ) ) {
			$once .= $char;
			++$at;
			continue;
		}
		$found = '';
		// Its copy begins with the same byte: each place it does, farthest first, is tried.
		$ends = array();
		$from = strpos( $text, $char, $at + 1 );
		while ( false !== $from && $from - $at <= LEXBUNKER_DOUBLED_REACH ) {
			$ends[] = $from;
			$from   = strpos( $text, $char, $from + 1 );
		}
		foreach ( array_reverse( $ends ) as $copy ) {
			// Only space or a line's end may stand between the stretch and its copy.
			$stretch = rtrim( substr( $text, $at, $copy - $at ) );
			if ( 0 === substr_compare( $text, $stretch, $copy, strlen( $stretch ) ) ) {
				$found = $stretch;
				$at    = $copy + strlen( $stretch );
				break;
			}
		}
		if ( '' === $found ) {
			$once .= $char;
			++$at;
			continue;
		}
		$once  .= $found;
		$twice += 2 * (int) preg_match_all( '/[\p{L}\p{N}]/u', $found );
	}
	return array(
		'text'  => $once,
		'share' => min( 1.0, $twice / $all ),
	);
}

/**
 * The programs reading a scanned page on this computer needs and it does not
 * have: poppler's pdftoppm, which makes a picture of the page, and
 * tesseract, which reads the picture. Empty when it has both.
 *
 * @return list<string>
 */
function lexbunker_ocr_lacks(): array {
	return array_values( array_filter( array( 'pdftoppm', 'tesseract' ), static fn ( string $program ): bool => '' === lexbunker_program( $program ) ) );
}

/**
 * One scanned page read by tesseract, or '' when it found no words there. A
 * host that lacks the programs (lexbunker_ocr_lacks()) reads nothing, and
 * is not asked.
 *
 * @param string $path The PDF's path.
 * @param int    $page The page's number, the first being 1.
 *
 * @return string
 */
function lexbunker_ocr_page( string $path, int $page ): string {
	$pdftoppm  = lexbunker_program( 'pdftoppm' );
	$tesseract = lexbunker_program( 'tesseract' );
	if ( ! $pdftoppm || ! $tesseract ) {
		return '';
	}
	$stem = tempnam( get_temp_dir(), 'lexbunker-ocr' );
	if ( false === $stem ) {
		return '';
	}
	$png = $stem . '.png';
	$out = array();
	// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- pdftoppm and tesseract are programs; lexbunker_program() found them only where PHP may run one, and every argument is escaped.
	exec( sprintf( '%s -png -gray -r %d -f %d -l %d -singlefile %s %s 2>/dev/null', escapeshellarg( $pdftoppm ), LEXBUNKER_OCR_DPI, $page, $page, escapeshellarg( $path ), escapeshellarg( $stem ) ) );
	if ( is_readable( $png ) ) {
		exec( escapeshellarg( $tesseract ) . ' ' . escapeshellarg( $png ) . ' stdout 2>/dev/null', $out );
	}
	// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
	wp_delete_file( $png );
	wp_delete_file( $stem );
	return trim( implode( "\n", $out ) );
}

/**
 * How few letters a page's text layer may hold beside the court's stamp and
 * still be taken for a scan the court stamped: under a short line of print,
 * which is an exhibit's cover or a page number and never the page itself.
 */
const LEXBUNKER_SCAN_LETTERS = 40;

/**
 * How many letters a page's text layer may hold, stamps aside, and still be
 * a short block of print laid over a scan (a header, a page number, a
 * scanner's line) when a picture covers the page (LEXBUNKER_SCAN_COVER).
 */
const LEXBUNKER_SCAN_BLOCK = 300;

/** What part of a page its pictures must cover for the page to be a scan: most of it. */
const LEXBUNKER_SCAN_COVER = 0.5;

/** Points to the inch: a picture's size on the page is its pixels over its resolution, times this. */
const LEXBUNKER_POINTS_PER_INCH = 72;

/**
 * How many letters OCR must find on a stamped page beyond its text layer for
 * its reading to be kept: a word or two. Fewer is a speck, or the stamp read
 * a second time.
 */
const LEXBUNKER_OCR_GAIN = 8;

/** How much of a line OCR read must already be in the page's text layer, word for word, for the line to be the layer's own. */
const LEXBUNKER_OCR_SAME_LINE = 0.7;

/**
 * How many letters a text holds. Digits are not counted: a stamp leaves its
 * control numbers behind, and a ruled page its line numbers, and neither is
 * a word of the page.
 *
 * @param string $text The text.
 *
 * @return int
 */
function lexbunker_letters( string $text ): int {
	return (int) preg_match_all( '/\p{L}/u', $text );
}

/**
 * Whether a page's text layer is not the page: it is empty, or it is the
 * stamp the court's system printed on a scan and next to nothing else
 * (LEXBUNKER_SCAN_LETTERS). A short page that carries no stamp is taken at
 * its word here; lexbunker_page_is_scan() adds the picture to the question.
 *
 * @param string $layer The words of the page's text layer.
 *
 * @return bool
 */
function lexbunker_is_thin( string $layer ): bool {
	$layer = trim( $layer );
	if ( '' === $layer ) {
		return true;
	}
	$beside = lexbunker_without_stamps( $layer );
	return $beside !== $layer && lexbunker_letters( $beside ) < LEXBUNKER_SCAN_LETTERS;
}

/**
 * Whether a page is a scan, to be read by OCR whatever its text layer says:
 * its layer is thin (lexbunker_is_thin()), or a picture covers most of the
 * page (LEXBUNKER_SCAN_COVER) and the layer is a short block beside the
 * stamps (LEXBUNKER_SCAN_BLOCK), as when another program has printed a
 * header or a page number over a scan. A page with a small picture on print
 * is print. Where this host cannot tell how much of a page a picture covers,
 * only the thin layer says.
 *
 * @param string $path  The PDF's path.
 * @param int    $page  The page's number, the first being 1.
 * @param string $layer The words of the page's text layer.
 *
 * @return bool
 */
function lexbunker_page_is_scan( string $path, int $page, string $layer ): bool {
	if ( lexbunker_is_thin( $layer ) ) {
		return true;
	}
	// The picture is asked about only for a page short enough to be one.
	if ( lexbunker_letters( lexbunker_without_stamps( $layer ) ) >= LEXBUNKER_SCAN_BLOCK ) {
		return false;
	}
	return ( lexbunker_page_picture_cover( $path, $page ) ?? 0.0 ) >= LEXBUNKER_SCAN_COVER;
}

/**
 * What OCR read on a page beyond its text layer: the lines of its reading
 * whose words are not, for the most part, the layer's own
 * (LEXBUNKER_OCR_SAME_LINE). OCR reads the court's stamp too, a letter off
 * here and there, and those lines are the layer's, which has them exactly.
 *
 * @param string $layer The words of the page's text layer.
 * @param string $words The words OCR read on the page.
 *
 * @return string
 */
function lexbunker_ocr_beyond( string $layer, string $words ): string {
	// A byte that is not UTF-8 makes the split fail, and the page would be compared on no words at all: it is replaced by a mark that is not a word, so what is kept is valid too.
	$layer  = mb_scrub( $layer, 'UTF-8' );
	$words  = mb_scrub( $words, 'UTF-8' );
	$tokens = static fn ( string $text ): array => (array) preg_split( '/[^\p{L}\p{N}]+/u', strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
	$own    = array_flip( $tokens( $layer ) );
	$beyond = array();
	foreach ( explode( "\n", $words ) as $line ) {
		$said = $tokens( $line );
		if ( ! $said ) {
			continue;
		}
		$shared = count( array_filter( $said, static fn ( string $word ): bool => isset( $own[ $word ] ) ) );
		if ( $shared / count( $said ) < LEXBUNKER_OCR_SAME_LINE ) {
			$beyond[] = trim( $line );
		}
	}
	return implode( "\n", $beyond );
}

/**
 * What a stamped scan is kept as once OCR has read it: its words, and whether
 * they are OCR's. When OCR found more than the text layer holds
 * (LEXBUNKER_OCR_GAIN), the page keeps the layer first, which is the court's
 * stamp exactly as the court set it, and under it what OCR read beyond it.
 * Otherwise the page is its text layer and nothing else, as any page with
 * the court's own text is.
 *
 * @param string $layer The words of the page's text layer; not empty.
 * @param string $words The words OCR read on the page; '' when it found none.
 * @return array{0: string, 1: bool} The page's words, and whether OCR's reading is among them.
 */
function lexbunker_ocr_over( string $layer, string $words ): array {
	// The page keeps the layer as it is, so the layer is made valid before it is kept.
	$layer  = mb_scrub( $layer, 'UTF-8' );
	$beyond = lexbunker_ocr_beyond( $layer, $words );
	if ( lexbunker_letters( $beyond ) < LEXBUNKER_OCR_GAIN ) {
		return array( $layer, false );
	}
	return array( $layer . "\n\n" . $beyond, true );
}

/**
 * Whether a page of a PDF has a picture on it, as every scan does: true or
 * false as poppler's pdfimages says, null when this host has no pdfimages
 * or it could not open the file. A stamped page with no picture is print,
 * however short, and OCR has nothing to find on it.
 *
 * @param string $path The PDF's path.
 * @param int    $page The page's number, the first being 1.
 *
 * @return ?bool
 */
function lexbunker_page_has_picture( string $path, int $page ): ?bool {
	$pdfimages = lexbunker_program( 'pdfimages' );
	if ( ! $pdfimages ) {
		return null;
	}
	$out = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- pdfimages is a program; lexbunker_program() found it only where PHP may run one, and every argument is escaped.
	exec( sprintf( '%s -list -f %d -l %d %s 2>/dev/null', escapeshellarg( $pdfimages ), $page, $page, escapeshellarg( $path ) ), $out, $failed );
	// The list opens with two lines of headings; each line after them is a picture.
	return $failed || count( $out ) < 2 ? null : count( $out ) > 2;
}

/**
 * What part of a page its pictures cover, from 0 to 1: the area each picture
 * has on the page, from its pixels and resolution as pdfimages lists them,
 * over the page's area as pdfinfo gives it. Null when this host lacks either
 * program or they could not read the file or the page.
 *
 * @param string $path The PDF's path.
 * @param int    $page The page's number, the first being 1.
 *
 * @return ?float
 */
function lexbunker_page_picture_cover( string $path, int $page ): ?float {
	$pdfimages = lexbunker_program( 'pdfimages' );
	$pdfinfo   = lexbunker_program( 'pdfinfo' );
	if ( ! $pdfimages || ! $pdfinfo ) {
		return null;
	}
	$info = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- pdfinfo is a program; lexbunker_program() found it only where PHP may run one, and every argument is escaped.
	exec( sprintf( '%s -f %d -l %d %s 2>/dev/null', escapeshellarg( $pdfinfo ), $page, $page, escapeshellarg( $path ) ), $info, $failed );
	if ( $failed || ! preg_match( '/^Page\s+\d+\s+size:\s*([\d.]+) x ([\d.]+) pts/m', implode( "\n", $info ), $size ) || (float) $size[1] * (float) $size[2] <= 0 ) {
		return null;
	}
	$list = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- as above, for pdfimages.
	exec( sprintf( '%s -list -f %d -l %d %s 2>/dev/null', escapeshellarg( $pdfimages ), $page, $page, escapeshellarg( $path ) ), $list, $failed );
	if ( $failed || count( $list ) < 2 ) {
		return null;
	}
	$area = 0.0;
	foreach ( array_slice( $list, 2 ) as $line ) {
		// page num type width height color comp bpc enc interp object ID x-ppi y-ppi ...; a mask is not a picture of its own.
		$cols = preg_split( '/\s+/', trim( $line ) );
		if ( ! is_array( $cols ) || count( $cols ) < 14 || 'image' !== $cols[2] || (float) $cols[12] <= 0 || (float) $cols[13] <= 0 ) {
			continue;
		}
		$area += ( (float) $cols[3] / (float) $cols[12] ) * ( (float) $cols[4] / (float) $cols[13] ) * LEXBUNKER_POINTS_PER_INCH ** 2;
	}
	return min( 1.0, $area / ( (float) $size[1] * (float) $size[2] ) );
}

/**
 * The full path of a program on this host, or '' when it is absent or PHP may not run programs.
 *
 * @param string $name The program's name, such as `pdftotext`.
 *
 * @return string
 */
function lexbunker_program( string $name ): string {
	static $found = array();
	if ( ! isset( $found[ $name ] ) ) {
		$found[ $name ] = '';
		if ( function_exists( 'exec' ) && ! in_array( 'exec', array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) ), true ) ) {
			foreach ( array( '', '/opt/homebrew/bin/', '/usr/local/bin/', '/usr/bin/' ) as $dir ) {
				$out = array();
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec, WordPress.PHP.NoSilencedErrors.Discouraged -- asking the shell is the only way to learn where a program is, and only after checking that exec() is allowed; a host that still refuses it has no such program.
				@exec( 'command -v ' . escapeshellarg( $dir . $name ) . ' 2>/dev/null', $out, $failed );
				if ( ! $failed && ! empty( $out[0] ) ) {
					$found[ $name ] = $out[0];
					break;
				}
			}
		}
	}
	return $found[ $name ];
}

/**
 * The version of how a file is read: what its name, its stamp and a court's
 * list are taken to say, and whether its pages are a transcript's, which
 * are then read as they are laid out. Raised when a change to that should
 * reach the papers already read; each is then read again once, and where
 * its file is still the one that was read, the words OCR or a person gave
 * its scanned pages are kept as they are.
 */
const LEXBUNKER_READER = '9';

/** How far into a file its "%PDF-" header may sit: the format allows other bytes before it within this many. */
const LEXBUNKER_PDF_HEADER_REACH = 1024;

/**
 * Whether a file is a PDF by what it holds, not by its name: a download that
 * failed is often a web page saved under the PDF's name.
 *
 * @param string $path The file's path.
 *
 * @return bool
 */
function lexbunker_is_pdf( string $path ): bool {
	$start = is_readable( $path ) ? file_get_contents( $path, false, null, 0, LEXBUNKER_PDF_HEADER_REACH ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file's first bytes; nothing is fetched.
	return false !== $start && str_contains( $start, '%PDF-' );
}

/** How many of NYSCEF's names a folder needs before what they share can be read as the defendant. */
const LEXBUNKER_SHARED_NAMES_MIN = 3;

/** A NYSCEF download's name: its document number, the case number, the plaintiff, then the defendant and the type run together, and the number again. */
const LEXBUNKER_NYSCEF_NAME = '/^\d+_([A-Z]?\d{6,})_(.+?)_v_(.+)_(\d+)\.pdf$/';

/**
 * What a download's name says, when a court's system named it.
 *
 * NYSCEF: 5_I2099000123_Jane_Q_Roe_v_John_Q_Public_DECISION_+_ORDER_ON_MOTION_5.pdf
 * PACER:  3-24-40125 ECF 5.pdf, and 3-24-40125 ECF 5-1.pdf for the first attachment to entry 5
 *
 * NYSCEF runs the defendant and the type together. Told the folder's
 * defendant (lexbunker_shared_defendant()), the type is what follows it;
 * otherwise the type is the capitals the name ends in, which is wrong for a
 * party NYSCEF itself wrote in capitals.
 *
 * @param string $basename  The file's name, without its folder.
 * @param string $defendant The defendant as the folder's names spell it, underscores kept; '' when not known.
 * @return array{court: string, number: int|string, title: string, type_length: int, case_number: string, caption: string}|null `type_length` is how many characters the type has in a NYSCEF name, where a long one is cut short; 0 for a federal name, which holds no type.
 */
function lexbunker_read_name( string $basename, string $defendant = '' ): ?array {
	if ( preg_match( LEXBUNKER_NYSCEF_NAME, $basename, $m ) ) {
		$words = static fn ( string $slug ): string => trim( (string) preg_replace( '/[_\s]+/', ' ', $slug ) );
		$party = '';
		$type  = '';
		if ( '' !== $defendant && str_starts_with( $m[3], $defendant . '_' ) && '' !== $words( substr( $m[3], strlen( $defendant ) ) ) ) {
			$party = $defendant;
			$type  = substr( $m[3], strlen( $defendant ) + 1 );
		} elseif ( preg_match( '/^(.+?)_([A-Z][A-Z0-9_+]*)$/', $m[3], $split ) ) {
			$party = $split[1];
			$type  = $split[2];
		}
		if ( '' !== $party ) {
			return array(
				'court'       => 'nyscef',
				'number'      => (int) $m[4],
				'title'       => $words( $type ),
				'type_length' => strlen( $type ),
				'case_number' => $m[1],
				'caption'     => $words( $m[2] ) . ' v. ' . $words( $party ),
			);
		}
	}
	if ( preg_match( '/^(.+?)\s+ECF\s+(\d+)(?:-(\d+))?\.pdf$/i', $basename, $m ) ) {
		$number = lexbunker_number( $m[2], $m[3] ?? '' );
		return array(
			'court'       => 'pacer',
			'number'      => $number,
			'title'       => 'ECF ' . $number,
			'type_length' => 0,
			'case_number' => $m[1],
			'caption'     => '',
		);
	}
	return null;
}

/**
 * The name a person gives a paper saved from PACER, which is its document
 * number and nothing else: "Doc 34.pdf", and "Doc 5-1.pdf" for an
 * attachment. The number stands apart from the word and is no longer than a
 * docket's, five digits and three for an attachment: "DOC001.pdf" is a
 * scanner's count and "Doc 20310310.pdf" a date. The word spelled out is
 * not read, since "Document 1.pdf" is a name programs give by themselves.
 */
const LEXBUNKER_NUMBER_NAME = '/^Doc\.?[ _]+(\d{1,5})(?:-(\d{1,3}))?\.pdf$/i';

/**
 * The document number a file's name states when the name is that and nothing
 * else (LEXBUNKER_NUMBER_NAME); null for any other name, one that says more
 * ("Doc 34 order.pdf") included. Such a name says the number and not whose
 * it is, so it is asked only after the names the courts' systems give and
 * the stamp on the page.
 *
 * @param string $basename The file's name, without its folder.
 *
 * @return int|string|null
 */
function lexbunker_named_number( string $basename ): int|string|null {
	return preg_match( LEXBUNKER_NUMBER_NAME, $basename, $m ) ? lexbunker_number( $m[1], $m[2] ?? '' ) : null;
}

/**
 * A document number as the record keeps it: a whole number, or for an
 * attachment to a federal docket entry the entry's number and its own, as
 * the court writes them: "5-1".
 *
 * @param int|string $entry      The entry's number.
 * @param int|string $attachment The attachment's number within its entry; '' or 0 for the entry's own document.
 *
 * @return int|string
 */
function lexbunker_number( int|string $entry, int|string $attachment = '' ): int|string {
	return (int) $attachment > 0 ? (int) $entry . '-' . (int) $attachment : (int) $entry;
}

/**
 * A document number as a person asks for it or the record holds it, in the
 * form the record keeps (lexbunker_number()); null for anything that is not
 * a document number.
 *
 * @param mixed $written The number: 5, "5" or "5-1".
 *
 * @return int|string|null
 */
function lexbunker_number_from( mixed $written ): int|string|null {
	if ( ( ! is_int( $written ) && ! is_string( $written ) ) || ! preg_match( '/^\s*(\d+)(?:-(\d+))?\s*$/', (string) $written, $m ) || (int) $m[1] < 1 ) {
		return null;
	}
	return lexbunker_number( $m[1], $m[2] ?? '' );
}

/**
 * The entry and the attachment a document number names, the attachment 0
 * for the entry's own document. Numbers are put in order by these, so 5-1
 * follows 5, 5-10 follows 5-2, and 6 follows them all.
 *
 * @param int|string $number The number, as lexbunker_number() gives it.
 * @return array{int, int}
 */
function lexbunker_number_parts( int|string $number ): array {
	$parts = explode( '-', (string) $number ) + array( 1 => 0 );
	return array( (int) $parts[0], (int) $parts[1] );
}

/**
 * The defendant as a folder's NYSCEF names spell it, underscores kept: the
 * words every name shares after "_v_", since the party is on every file and
 * the type differs. A word is always left for the type. '' when the folder
 * has fewer than LEXBUNKER_SHARED_NAMES_MIN such names or they share nothing.
 *
 * Only for a party NYSCEF wrote in capitals. A party in mixed case already
 * ends where the capitals of the type begin, which each name says by itself,
 * so a folder with any such name answers ''.
 *
 * @param string[] $basenames The folder's file names, without their folders.
 *
 * @return string
 */
function lexbunker_shared_defendant( array $basenames ): string {
	$slugs = array();
	foreach ( $basenames as $basename ) {
		if ( preg_match( LEXBUNKER_NYSCEF_NAME, $basename, $m ) ) {
			if ( preg_match( '/[a-z]/', $m[3] ) ) {
				return '';
			}
			$slugs[] = explode( '_', $m[3] );
		}
	}
	if ( count( $slugs ) < LEXBUNKER_SHARED_NAMES_MIN ) {
		return '';
	}
	$shortest = min( array_map( 'count', $slugs ) );
	$shared   = 0;
	$same     = static fn ( int $at ): bool => array_unique( array_column( $slugs, $at ) ) === array( $slugs[0][ $at ] );
	while ( $shared < $shortest - 1 && $same( $shared ) ) {
		++$shared;
	}
	return implode( '_', array_slice( $slugs[0], 0, $shared ) );
}

/**
 * A federal case number as CM/ECF prints it on a header: "1:31-cv-01234",
 * "3-31-40125-abc", "31-40125". What a header gives in its place when its
 * font garbles the text layer is none of these.
 */
const LEXBUNKER_CASE_NUMBER = '/^(?:\d{1,2}[:-])?\d{2}-(?:[a-z]{2,4}-)?\d{3,6}(?:-[a-z0-9]{1,6})*$/i';

/**
 * What the stamp on a page says: the court, the document number and the day
 * it was filed (yyyy-mm-dd), and on a federal header the case number. Keys
 * are present only for what the stamp states.
 *
 * A district court's CM/ECF header is one line: "Case 1:31-cv-01234 Document
 * 5 Filed 03/10/31 Page 1 of 3". A bankruptcy court's can set commas between
 * its parts and run onto a second line, "Case 3-31-40125-abc, Doc 5, Filed
 * 03/10/31, Entered 03/10/31 12:00:00," then "Description: Main Document ,
 * Page 1 of 3", and where the page's own words reach that far down, one of
 * their lines reads between the two. Either writes an attachment to entry 5
 * as "5-1". Some filings' fonts garble the case number in the text layer:
 * the rest of the header, through its page count, is still the header, and
 * states no case number.
 *
 * @param string $text The words on the page.
 * @return array{court?: string, number?: int|string, filed?: string, case_number?: string}
 */
function lexbunker_read_stamp( string $text ): array {
	$said  = array();
	$entry = 'Doc(?:ument)?\s+(?<entry>\d+)(?:-(?<attachment>\d+))?,?\s+Filed\s+(?<day>\d{1,2}\/\d{1,2}\/\d{2,4})';
	if ( preg_match( '/\bCase\s+(?<case>\S+?),?\s+' . $entry . '/', $text, $m )
		|| preg_match( '/\b' . $entry . ',?\s+(?:Entered\s+\S+(?:\s+[\d:]+)?,?\s+)?(?:Description:[^\n]*?,\s*)?Page\s+\d+\s+of\s+\d+/', $text, $m ) ) {
		$said = array(
			'court'  => 'pacer',
			'number' => lexbunker_number( $m['entry'], $m['attachment'] ?? '' ),
		);
		$day  = lexbunker_iso_date( $m['day'] );
		if ( $day ) {
			$said['filed'] = $day;
		}
		if ( preg_match( LEXBUNKER_CASE_NUMBER, $m['case'] ?? '' ) ) {
			$said['case_number'] = $m['case'];
		}
		return $said;
	}
	if ( preg_match( '/\bNYSCEF\s*DOC\.\s*NO\.\s*(\d+)/i', $text, $m ) ) {
		$said = array(
			'court'  => 'nyscef',
			'number' => (int) $m[1],
		);
	}
	// The clerk's stamp is the date of record; a paper the court entered itself carries only NYSCEF's receipt line.
	foreach ( array( '/FILED:.{0,40}?(\d{1,2}\/\d{1,2}\/\d{4})/s', '/RECEIVED\s+NYSCEF\s*:\s*(\d{1,2}\/\d{1,2}\/\d{4})/i' ) as $stamp ) {
		if ( preg_match( $stamp, $text, $m ) ) {
			$day = lexbunker_iso_date( $m[1] );
			if ( $day ) {
				$said['court'] ??= 'nyscef';
				$said['filed']   = $day;
				break;
			}
		}
	}
	return $said;
}

/**
 * A date as a court stamp writes it (mm/dd/yyyy, or mm/dd/yy on a federal header) as yyyy-mm-dd; '' when it is not a real day.
 *
 * @param string $written The date as the stamp writes it.
 *
 * @return string
 */
function lexbunker_iso_date( string $written ): string {
	if ( ! preg_match( '/^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/', trim( $written ), $m ) ) {
		return '';
	}
	$year = 2 === strlen( $m[3] ) ? 2000 + (int) $m[3] : (int) $m[3];
	return checkdate( (int) $m[1], (int) $m[2], $year ) ? sprintf( '%04d-%02d-%02d', $year, $m[1], $m[2] ) : '';
}

/**
 * A page's text without what the court's system printed on it: NYSCEF's
 * filing stamp and document line, or the CM/ECF header, in either of the
 * shapes lexbunker_read_stamp() reads, and its page count.
 *
 * @param string $text The page's words.
 *
 * @return string
 */
function lexbunker_without_stamps( string $text ): string {
	$stamps = array(
		'/\bFILED:\s*[A-Z ]*COUNTY CLERK\s+\d{1,2}\/\d{1,2}\/\d{4}(?:\s+\d{1,2}:\d{2}\s*[AP]M)?\s*:?/i',
		'/\bNYSCEF\s*DOC\.\s*NO\.(?:\s*\d+)?/i',
		'/\bRECEIVED NYSCEF:\s*\d{1,2}\/\d{1,2}\/\d{4}/i',
		// The index number as NYSCEF prints it, and as a county clerk's own stamp does: "INDEX NO. I2099000123", "Index #: I2099000123", "IndexNO. #: I2099000123", the words and the number on one line or two.
		'/\bINDEX\s*(?:NO\.?)?\s*#?\s*:?\s*[A-Z]?\d{6,}/i',
		'/\bCase\s+\S+\s+Doc(?:ument)?\s+\d+(?:-\d+)?,?\s+Filed\s+\S+(?:\s+Entered\s+\S+(?:\s+[\d:]+)?,?)?/',
		'/\bDescription:[^\n]*?,\s*Page\s+\d+\s+of\s+\d+/',
		'/^\s*(?:Page\s+)?\d{1,4}\s+of\s+\d{1,4}\s*$/mi',
	);
	return trim( (string) preg_replace( $stamps, ' ', $text ) );
}

/**
 * The lines of a page's words that the court's system printed there
 * (lexbunker_without_stamps()), as they stand: what a page OCR read keeps of
 * its text layer when it is read again.
 *
 * @param string $text The page's words.
 *
 * @return string
 */
function lexbunker_stamp_lines( string $text ): string {
	$lines = array_filter(
		array_map( 'trim', explode( "\n", $text ) ),
		static fn ( string $line ): bool => '' !== $line && lexbunker_without_stamps( $line ) !== $line
	);
	return implode( "\n", $lines );
}

/**
 * Whether a paper, by its title, is the court's own order: a decision, an
 * order or a judgment, which is the kind `order` (lexbunker_type_kind() in
 * includes/kind.php). An order to show cause is a party's motion, and a
 * proposed order is a party's draft, so neither counts.
 *
 * @param string $title The paper's title.
 *
 * @return bool
 */
function lexbunker_is_order( string $title ): bool {
	return 'order' === lexbunker_type_kind( $title );
}
