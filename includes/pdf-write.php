<?php
/**
 * Writing a PDF of plain words: headed sections, each beginning a page, with
 * a bookmark for each and the page's number at its foot.
 *
 * It is small on purpose. One font is set into every file (only the letters
 * the file uses), so the words can be searched and copied and the file reads
 * the same on any computer. Nothing in a file is the time it was written:
 * the same words give the same bytes, every time.
 *
 * The font holds Latin, Greek and Cyrillic letters. A character it does not
 * hold is drawn as the font's empty box and counted, so whoever asked can be
 * told the PDF does not show everything its source does.
 *
 * It asks nothing of WordPress, so it can be tried on its own.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** How wide the page is, in points: US Letter. */
const LEXBUNKER_PDF_WIDTH = 612;

/** How tall the page is, in points. */
const LEXBUNKER_PDF_HEIGHT = 792;

/** The margin on every side of the words, in points: an inch. */
const LEXBUNKER_PDF_MARGIN = 72;

/** How far above the page's bottom edge the foot line sits, in points: inside the bottom margin. */
const LEXBUNKER_PDF_FOOT = 40;

/** The size of the words, in points. */
const LEXBUNKER_PDF_SIZE = 10.5;

/** The distance from one line to the next, in points. */
const LEXBUNKER_PDF_LEADING = 14;

/** The size of the foot line, which says which page this is, in points. */
const LEXBUNKER_PDF_FOOT_SIZE = 8;

/** How thick the rule under a section's heading lines is, in points. */
const LEXBUNKER_PDF_RULE = 0.5;

/** The name the font goes by inside a file: six letters that mark it as a part of the whole font, then the font's own name. */
const LEXBUNKER_PDF_FONT_NAME = 'LXBNKR+LiberationSans';

/** The parts of a TrueType font a PDF needs to draw its letters; the rest is left behind. */
const LEXBUNKER_PDF_FONT_TABLES = array( 'cvt ', 'fpgm', 'glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp', 'prep' );

/** Characters that take no room and draw nothing: left out, and not counted as missing. */
const LEXBUNKER_PDF_UNSEEN = '/[\x{00AD}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2064}\x{FE00}-\x{FE0F}\x{FEFF}]/u';

/** How many spaces a tab is written as. */
const LEXBUNKER_PDF_TAB = 4;

/**
 * A TrueType font, read: which glyph draws each character, how wide each
 * glyph is, and the font's own tables as bytes.
 *
 * @param string $path The font file.
 * @return array{tables: array<string, string>, glyphs: int, em: int, box: list<int>, ascent: int, descent: int, widths: list<int>, map: array<int, int>, long: bool}|null Null when the file is not a TrueType font this reads.
 */
function lexbunker_font_read( string $path ): ?array {
	static $read = array();
	if ( array_key_exists( $path, $read ) ) {
		return $read[ $path ];
	}
	$read[ $path ] = null;
	$file          = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a font in the plugin's own folder.
	if ( strlen( $file ) < 12 || "\x00\x01\x00\x00" !== substr( $file, 0, 4 ) ) {
		return null;
	}
	$u16    = static fn ( string $bytes, int $at ): int => unpack( 'n', $bytes, $at )[1];
	$s16    = static fn ( string $bytes, int $at ): int => ( $u16( $bytes, $at ) ^ 0x8000 ) - 0x8000;
	$u32    = static fn ( string $bytes, int $at ): int => unpack( 'N', $bytes, $at )[1];
	$tables = array();
	for ( $i = 0, $count = $u16( $file, 4 ); $i < $count; $i++ ) {
		$at                                = 12 + 16 * $i;
		$tables[ substr( $file, $at, 4 ) ] = substr( $file, $u32( $file, $at + 8 ), $u32( $file, $at + 12 ) );
	}
	foreach ( array( 'head', 'hhea', 'maxp', 'hmtx', 'cmap', 'loca', 'glyf' ) as $needed ) {
		if ( ! isset( $tables[ $needed ] ) ) {
			return null;
		}
	}
	$glyphs = $u16( $tables['maxp'], 4 );
	$widths = array();
	for ( $i = 0, $told = $u16( $tables['hhea'], 34 ); $i < $glyphs; $i++ ) {
		// A font gives a width to its first glyphs only; every glyph after them is as wide as the last of those.
		$widths[] = $u16( $tables['hmtx'], 4 * min( $i, $told - 1 ) );
	}

	// The table that says which glyph draws each character: the one for all of Unicode when there is one, or else the one for its first 65,536 characters.
	$cmap  = $tables['cmap'];
	$found = array();
	for ( $i = 0, $count = $u16( $cmap, 2 ); $i < $count; $i++ ) {
		$at     = $u32( $cmap, 4 + 8 * $i + 4 );
		$format = $u16( $cmap, $at );
		if ( in_array( $u16( $cmap, 4 + 8 * $i ), array( 0, 3 ), true ) && in_array( $format, array( 4, 12 ), true ) ) {
			$found[ $format ] = $at;
		}
	}
	$map = array();
	if ( isset( $found[12] ) ) {
		$at = $found[12];
		for ( $i = 0, $count = $u32( $cmap, $at + 12 ); $i < $count; $i++ ) {
			$group = $at + 16 + 12 * $i;
			for ( $char = $u32( $cmap, $group ), $last = $u32( $cmap, $group + 4 ), $glyph = $u32( $cmap, $group + 8 ); $char <= $last; $char++, $glyph++ ) {
				$map[ $char ] = $glyph;
			}
		}
	} elseif ( isset( $found[4] ) ) {
		$at    = $found[4];
		$count = intdiv( $u16( $cmap, $at + 6 ), 2 );
		$ends  = $at + 14;
		for ( $i = 0; $i < $count; $i++ ) {
			$end    = $u16( $cmap, $ends + 2 * $i );
			$start  = $u16( $cmap, $ends + 2 + 2 * $count + 2 * $i );
			$delta  = $u16( $cmap, $ends + 2 + 4 * $count + 2 * $i );
			$ranges = $ends + 2 + 6 * $count + 2 * $i;
			$range  = $u16( $cmap, $ranges );
			for ( $char = $start; $char <= $end && 0xFFFF !== $char; $char++ ) {
				$glyph = 0 === $range ? $char : $u16( $cmap, $ranges + $range + 2 * ( $char - $start ) );
				$glyph = 0 === $glyph ? 0 : ( $glyph + $delta ) & 0xFFFF;
				if ( $glyph > 0 && $glyph < $glyphs ) {
					$map[ $char ] = $glyph;
				}
			}
		}
	} else {
		return null;
	}
	$read[ $path ] = array(
		'tables'  => array_intersect_key( $tables, array_flip( LEXBUNKER_PDF_FONT_TABLES ) ),
		'glyphs'  => $glyphs,
		'em'      => $u16( $tables['head'], 18 ),
		'box'     => array( $s16( $tables['head'], 36 ), $s16( $tables['head'], 38 ), $s16( $tables['head'], 40 ), $s16( $tables['head'], 42 ) ),
		'ascent'  => $s16( $tables['hhea'], 4 ),
		'descent' => $s16( $tables['hhea'], 6 ),
		'widths'  => $widths,
		'map'     => $map,
		'long'    => 0 !== $s16( $tables['head'], 50 ),
	);
	return $read[ $path ];
}

/**
 * A font file that holds only the glyphs asked for, each under the number
 * it has in the whole font: every other glyph is there and empty. A glyph
 * made of other glyphs (an accented letter) brings those with it.
 *
 * @param array $font The font, as lexbunker_font_read() gives it.
 * @param int[] $used The glyphs' numbers.
 * @return string The file's bytes.
 */
function lexbunker_font_subset( array $font, array $used ): string {
	$u16  = static fn ( string $bytes, int $at ): int => unpack( 'n', $bytes, $at )[1];
	$u32  = static fn ( string $bytes, int $at ): int => unpack( 'N', $bytes, $at )[1];
	$loca = $font['tables']['loca'];
	$glyf = $font['tables']['glyf'];
	$data = static function ( int $glyph ) use ( $font, $loca, $glyf, $u16, $u32 ): string {
		if ( $glyph < 0 || $glyph >= $font['glyphs'] ) {
			return '';
		}
		$from = $font['long'] ? $u32( $loca, 4 * $glyph ) : 2 * $u16( $loca, 2 * $glyph );
		$to   = $font['long'] ? $u32( $loca, 4 * $glyph + 4 ) : 2 * $u16( $loca, 2 * $glyph + 2 );
		return substr( $glyf, $from, $to - $from );
	};
	$keep = array( 0 => true );
	$todo = array_map( 'intval', $used );
	while ( $todo ) {
		$glyph = array_pop( $todo );
		if ( isset( $keep[ $glyph ] ) && 0 !== $glyph ) {
			continue;
		}
		$keep[ $glyph ] = true;
		$bytes          = $data( $glyph );
		// Fewer than no outlines means the glyph is made of other glyphs, each named in a record whose length its own flags give.
		if ( strlen( $bytes ) >= 10 && $u16( $bytes, 0 ) >= 0x8000 ) {
			$at     = 10;
			$length = strlen( $bytes );
			do {
				$flags  = $u16( $bytes, $at );
				$todo[] = $u16( $bytes, $at + 2 );
				$at    += 4 + ( $flags & 0x1 ? 4 : 2 ) + ( $flags & 0x8 ? 2 : ( $flags & 0x40 ? 4 : ( $flags & 0x80 ? 8 : 0 ) ) );
			} while ( $flags & 0x20 && $at + 4 <= $length );
		}
	}
	$glyphs = '';
	$starts = '';
	for ( $glyph = 0; $glyph < $font['glyphs']; $glyph++ ) {
		$starts .= pack( 'N', strlen( $glyphs ) );
		if ( isset( $keep[ $glyph ] ) ) {
			$bytes   = $data( $glyph );
			$glyphs .= $bytes . str_repeat( "\0", ( 4 - strlen( $bytes ) % 4 ) % 4 );
		}
	}
	$starts .= pack( 'N', strlen( $glyphs ) );
	$tables  = $font['tables'];
	// The glyphs' places are written four bytes each, and the head says so; its own checksum of the file is filled in last.
	$tables['head'] = substr_replace( substr_replace( $tables['head'], pack( 'N', 0 ), 8, 4 ), pack( 'n', 1 ), 50, 2 );
	$tables['loca'] = $starts;
	$tables['glyf'] = $glyphs;
	ksort( $tables, SORT_STRING );
	$sum    = static function ( string $bytes ): int {
		$total = 0;
		foreach ( unpack( 'N*', $bytes . str_repeat( "\0", ( 4 - strlen( $bytes ) % 4 ) % 4 ) ) as $word ) {
			$total = ( $total + $word ) & 0xFFFFFFFF;
		}
		return $total;
	};
	$count  = count( $tables );
	$power  = 2 ** (int) floor( log( $count, 2 ) );
	$header = pack( 'Nnnnn', 0x00010000, $count, 16 * $power, (int) log( $power, 2 ), 16 * ( $count - $power ) );
	$at     = 12 + 16 * $count;
	$body   = '';
	foreach ( $tables as $tag => $bytes ) {
		$header .= $tag . pack( 'NNN', $sum( $bytes ), $at, strlen( $bytes ) );
		$padded  = $bytes . str_repeat( "\0", ( 4 - strlen( $bytes ) % 4 ) % 4 );
		$body   .= $padded;
		$at     += strlen( $padded );
	}
	$file = $header . $body;
	$head = 12 + 16 * $count;
	foreach ( $tables as $tag => $bytes ) {
		if ( 'head' === $tag ) {
			break;
		}
		$head += strlen( $bytes ) + ( 4 - strlen( $bytes ) % 4 ) % 4;
	}
	return substr_replace( $file, pack( 'N', ( 0xB1B0AFBA - $sum( $file ) ) & 0xFFFFFFFF ), $head + 8, 4 );
}

/**
 * Writes a PDF.
 *
 * Each section begins a page: its heading lines, a rule, then its words,
 * running on to as many pages as they need. A line too long for the page is
 * turned at a space; the spaces a line begins with are kept, so quoted and
 * indented lines stay as they were written. Every page says which page it
 * is of how many.
 *
 * @param array<int, array{title: string, head: string[], body: string}> $sections The sections: `title` is the bookmark's name, `head` the heading lines, `body` the words.
 * @param string                                                         $font_file A TrueType font to set the words in.
 * @return array{bytes: string, pages: int, starts: list<int>, missing: int}|null The file; how many pages it has; the page each section begins on, counting from 1; and how many characters the font could not draw. Null when the font cannot be read.
 */
function lexbunker_pdf_write( array $sections, string $font_file ): ?array {
	$font = lexbunker_font_read( $font_file );
	if ( ! $font ) {
		return null;
	}
	$used    = array( 0 => 0 );
	$missing = 0;
	$scale   = 1000 / $font['em'];
	// A run of words as the glyphs that draw it, with how wide it is at one point of size.
	$set     = static function ( string $text ) use ( $font, &$used, &$missing ): array {
		$glyphs = array();
		$width  = 0;
		foreach ( mb_str_split( $text, 1, 'UTF-8' ) as $char ) {
			$code = mb_ord( $char, 'UTF-8' );
			$code = 0xA0 === $code ? 0x20 : $code;
			if ( $code < 0x20 ) {
				continue;
			}
			$glyph = $font['map'][ $code ] ?? 0;
			if ( 0 === $glyph ) {
				++$missing;
			}
			$used[ $glyph ] = $code;
			$glyphs[]       = $glyph;
			$width         += $font['widths'][ $glyph ];
		}
		return array( $glyphs, $width / $font['em'] );
	};
	$measure = static function ( string $text ) use ( $font ): float {
		$width = 0;
		foreach ( mb_str_split( $text, 1, 'UTF-8' ) as $char ) {
			$code   = mb_ord( $char, 'UTF-8' );
			$width += $code < 0x20 ? 0 : $font['widths'][ $font['map'][ 0xA0 === $code ? 0x20 : $code ] ?? 0 ];
		}
		return $width / $font['em'];
	};
	$room    = LEXBUNKER_PDF_WIDTH - 2 * LEXBUNKER_PDF_MARGIN;
	// One written line as the lines it takes on the page.
	$wrap = static function ( string $line ) use ( $measure, $room ): array {
		$line = rtrim( str_replace( "\t", str_repeat( ' ', LEXBUNKER_PDF_TAB ), (string) preg_replace( LEXBUNKER_PDF_UNSEEN, '', $line ) ) );
		if ( $measure( $line ) * LEXBUNKER_PDF_SIZE <= $room ) {
			return array( $line );
		}
		$out  = array();
		$now  = '';
		$fits = static fn ( string $text ): bool => $measure( $text ) * LEXBUNKER_PDF_SIZE <= $room;
		foreach ( preg_split( '/(?<= )(?=\S)/u', $line ) as $word ) {
			if ( $fits( $now . rtrim( $word ) ) ) {
				$now .= $word;
				continue;
			}
			if ( '' !== trim( $now ) ) {
				$out[] = rtrim( $now );
				$now   = '';
			}
			// A word wider than the page by itself is cut where the page ends.
			while ( ! $fits( rtrim( $word ) ) ) {
				$cut = 1;
				while ( $cut < mb_strlen( $word ) && $fits( mb_substr( $word, 0, $cut + 1 ) ) ) {
					++$cut;
				}
				$out[] = mb_substr( $word, 0, $cut );
				$word  = mb_substr( $word, $cut );
			}
			$now = $word;
		}
		if ( '' !== trim( $now ) ) {
			$out[] = rtrim( $now );
		}
		return $out;
	};

	// The pages: each a list of lines (a string) and rules (null), from the top.
	$pages  = array();
	$starts = array();
	$fit    = (int) floor( ( LEXBUNKER_PDF_HEIGHT - 2 * LEXBUNKER_PDF_MARGIN ) / LEXBUNKER_PDF_LEADING );
	foreach ( $sections as $section ) {
		$lines = array();
		foreach ( $section['head'] as $line ) {
			array_push( $lines, ...$wrap( $line ) );
		}
		$lines[] = null;
		foreach ( preg_split( '/\r\n|\r|\n/', $section['body'] ) as $line ) {
			array_push( $lines, ...$wrap( $line ) );
		}
		$starts[] = count( $pages ) + 1;
		foreach ( array_chunk( $lines, $fit ) as $page ) {
			$pages[] = $page;
		}
	}
	if ( ! $pages ) {
		$pages[] = array();
	}

	$hex     = static fn ( array $glyphs ): string => '<' . implode( '', array_map( static fn ( int $glyph ): string => sprintf( '%04X', $glyph ), $glyphs ) ) . '>';
	$number  = static fn ( float $n ): string => rtrim( rtrim( sprintf( '%.3F', $n ), '0' ), '.' );
	$streams = array();
	foreach ( $pages as $at => $page ) {
		$draw = '';
		$y    = LEXBUNKER_PDF_HEIGHT - LEXBUNKER_PDF_MARGIN - LEXBUNKER_PDF_SIZE;
		foreach ( $page as $line ) {
			if ( null === $line ) {
				$rule  = $number( $y + LEXBUNKER_PDF_SIZE / 2 );
				$draw .= $number( LEXBUNKER_PDF_RULE ) . ' w ' . LEXBUNKER_PDF_MARGIN . " {$rule} m " . ( LEXBUNKER_PDF_WIDTH - LEXBUNKER_PDF_MARGIN ) . " {$rule} l S\n";
			} elseif ( '' !== $line ) {
				$draw .= 'BT /F1 ' . $number( LEXBUNKER_PDF_SIZE ) . ' Tf 1 0 0 1 ' . LEXBUNKER_PDF_MARGIN . ' ' . $number( $y ) . ' Tm ' . $hex( $set( $line )[0] ) . " Tj ET\n";
			}
			$y -= LEXBUNKER_PDF_LEADING;
		}
		list( $glyphs, $width ) = $set( 'Page ' . ( $at + 1 ) . ' of ' . count( $pages ) );
		$draw                  .= 'BT /F1 ' . LEXBUNKER_PDF_FOOT_SIZE . ' Tf 1 0 0 1 ' . $number( ( LEXBUNKER_PDF_WIDTH - $width * LEXBUNKER_PDF_FOOT_SIZE ) / 2 ) . ' ' . LEXBUNKER_PDF_FOOT . ' Tm ' . $hex( $glyphs ) . " Tj ET\n";
		$streams[]              = $draw;
	}

	// The objects, numbered from 1: the catalogue, the pages' tree, the font's five, then each page with its drawing, then the bookmarks.
	ksort( $used );
	$objects = array();
	$stream  = static fn ( string $bytes, string $more = '' ): string => '<< /Length ' . strlen( gzcompress( $bytes, 9 ) ) . " /Filter /FlateDecode{$more} >>\nstream\n" . gzcompress( $bytes, 9 ) . "\nendstream";
	$widths  = '';
	$unicode = array();
	foreach ( $used as $glyph => $code ) {
		$widths   .= "{$glyph} [" . (int) round( $font['widths'][ $glyph ] * $scale ) . '] ';
		$unicode[] = sprintf( '<%04X> <%s>', $glyph, strtoupper( bin2hex( mb_convert_encoding( 0 === $glyph ? "\u{FFFD}" : mb_chr( $code, 'UTF-8' ), 'UTF-16BE', 'UTF-8' ) ) ) );
	}
	$cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
	foreach ( array_chunk( $unicode, 100 ) as $chunk ) {
		$cmap .= count( $chunk ) . " beginbfchar\n" . implode( "\n", $chunk ) . "\nendbfchar\n";
	}
	$cmap  .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
	$subset = lexbunker_font_subset( $font, array_keys( $used ) );
	$first  = 8;
	$count  = count( $pages );
	$marks  = $first + 2 * $count;
	$box    = implode( ' ', array_map( static fn ( int $n ): int => (int) round( $n * $scale ), $font['box'] ) );

	$objects[1] = '<< /Type /Catalog /Pages 2 0 R' . ( $sections ? " /Outlines {$marks} 0 R /PageMode /UseOutlines" : '' ) . ' >>';
	$objects[2] = '<< /Type /Pages /Count ' . $count . ' /Kids [' . implode( ' ', array_map( static fn ( int $at ): string => ( $first + 2 * $at ) . ' 0 R', array_keys( $pages ) ) ) . '] >>';
	$objects[3] = '<< /Type /Font /Subtype /Type0 /BaseFont /' . LEXBUNKER_PDF_FONT_NAME . ' /Encoding /Identity-H /DescendantFonts [4 0 R] /ToUnicode 6 0 R >>';
	$objects[4] = '<< /Type /Font /Subtype /CIDFontType2 /BaseFont /' . LEXBUNKER_PDF_FONT_NAME . ' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor 5 0 R /DW ' . (int) round( $font['widths'][0] * $scale ) . ' /W [ ' . $widths . '] /CIDToGIDMap /Identity >>';
	$objects[5] = '<< /Type /FontDescriptor /FontName /' . LEXBUNKER_PDF_FONT_NAME . " /Flags 4 /FontBBox [{$box}] /ItalicAngle 0 /Ascent " . (int) round( $font['ascent'] * $scale ) . ' /Descent ' . (int) round( $font['descent'] * $scale ) . ' /CapHeight ' . (int) round( $font['ascent'] * $scale ) . ' /StemV 80 /FontFile2 7 0 R >>';
	$objects[6] = $stream( $cmap );
	$objects[7] = $stream( $subset, ' /Length1 ' . strlen( $subset ) );
	foreach ( $streams as $at => $draw ) {
		$objects[ $first + 2 * $at ]     = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . LEXBUNKER_PDF_WIDTH . ' ' . LEXBUNKER_PDF_HEIGHT . '] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . ( $first + 2 * $at + 1 ) . ' 0 R >>';
		$objects[ $first + 2 * $at + 1 ] = $stream( $draw );
	}
	if ( $sections ) {
		$last              = count( $sections ) - 1;
		$objects[ $marks ] = '<< /Type /Outlines /First ' . ( $marks + 1 ) . ' 0 R /Last ' . ( $marks + 1 + $last ) . ' 0 R /Count ' . count( $sections ) . ' >>';
		foreach ( array_values( $sections ) as $at => $section ) {
			$title                       = strtoupper( bin2hex( "\xFE\xFF" . mb_convert_encoding( (string) preg_replace( LEXBUNKER_PDF_UNSEEN, '', $section['title'] ), 'UTF-16BE', 'UTF-8' ) ) );
			$objects[ $marks + 1 + $at ] = "<< /Title <{$title}> /Parent {$marks} 0 R" . ( $at > 0 ? ' /Prev ' . ( $marks + $at ) . ' 0 R' : '' ) . ( $at < $last ? ' /Next ' . ( $marks + 2 + $at ) . ' 0 R' : '' ) . ' /Dest [' . ( $first + 2 * ( $starts[ $at ] - 1 ) ) . ' 0 R /XYZ 0 ' . LEXBUNKER_PDF_HEIGHT . ' null] >>';
		}
	}

	ksort( $objects );
	$file = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
	$at   = array();
	foreach ( $objects as $id => $object ) {
		$at[ $id ] = strlen( $file );
		$file     .= "{$id} 0 obj\n{$object}\nendobj\n";
	}
	$table = strlen( $file );
	$mark  = md5( $file );
	$file .= 'xref' . "\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
	foreach ( $at as $offset ) {
		$file .= sprintf( "%010d 00000 n \n", $offset );
	}
	$file .= 'trailer' . "\n<< /Size " . ( count( $objects ) + 1 ) . " /Root 1 0 R /ID [<{$mark}> <{$mark}>] >>\nstartxref\n{$table}\n%%EOF\n";
	return array(
		'bytes'   => $file,
		'pages'   => $count,
		'starts'  => $starts,
		'missing' => $missing,
	);
}
