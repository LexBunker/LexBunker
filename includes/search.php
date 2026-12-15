<?php
/**
 * How the words a person or an agent searches for are found on a page and
 * ranked, for the search tool and the explorer's search box alike
 * (lexbunker_tool_search()).
 *
 * Words in double quotes, straight or curly, are a phrase, found only where
 * the page has them in that order. The page's text is matched as it was read,
 * so a phrase still matches across a line break, a run of spaces, a word
 * hyphenated at the end of a line, a curly apostrophe for a straight one, the
 * ">" that marks the lines a reply quotes, and, on a page of a transcript, the
 * number at the start of each line. Words outside quotes are each found
 * anywhere on the page, as part of a longer word too; a page that holds them
 * all as one phrase ranks first, then one that holds them close together,
 * then one that holds them anywhere.
 *
 * @package LexBunker
 */

defined( 'ABSPATH' ) || exit;

/** How many words beyond those searched for may lie between them on a page that holds them close together. */
const LEXBUNKER_SEARCH_NEAR = 8;

/** How many pages a search reads from the database at a time. */
const LEXBUNKER_SEARCH_BATCH = 2000;

/** A page that holds the whole query, without quotes, as one phrase. */
const LEXBUNKER_SEARCH_PHRASE = 0;

/** A page that holds every word close together: within LEXBUNKER_SEARCH_NEAR words of each other. */
const LEXBUNKER_SEARCH_CLOSE = 1;

/** A page that holds every word, but far apart. */
const LEXBUNKER_SEARCH_SCATTERED = 2;

/**
 * What a query asks for: its phrases, each in double quotes, and its loose
 * words. A quote that is not closed is not a phrase and is left out.
 *
 * @param string $query What was typed.
 * @return array{phrases: list<string>, words: list<string>}
 */
function lexbunker_search_terms( string $query ): array {
	$query = str_replace( array( '“', '”', '„', '‟', '″' ), '"', $query );
	preg_match_all( '/"([^"]*)"/u', $query, $found );
	$phrases = array_values( array_filter( array_map( static fn ( string $one ): string => trim( (string) preg_replace( '/\s+/u', ' ', $one ) ), $found[1] ) ) );
	$rest    = str_replace( '"', ' ', (string) preg_replace( '/"[^"]*"/u', ' ', $query ) );
	return array(
		'phrases' => $phrases,
		'words'   => array_values( array_filter( preg_split( '/\s+/u', trim( $rest ) ) ) ),
	);
}

/**
 * A pattern that finds words as a page may have them: across a break of
 * line, with ">" before the lines a reply quotes, a word broken by a hyphen
 * at a line's end, and any apostrophe for any other; and, with `$numbered`,
 * a transcript's number at the start of a line.
 *
 * @param string $words    The words, in order, apart by spaces.
 * @param bool   $numbered Whether a number may start a line between them.
 */
function lexbunker_search_pattern( string $words, bool $numbered ): string {
	// What starts a line besides its words: the marks of a quoted reply, and a transcript's line number.
	static $made = array();
	$key         = ( $numbered ? '1' : '0' ) . $words;
	if ( isset( $made[ $key ] ) ) {
		return $made[ $key ];
	}
	$line = '\n[\h>]*' . ( $numbered ? '(?:\d{1,2}(?=\s))?' : '' );
	// Atomic, so a long run of spaces and breaks is never tried more than one way.
	$gap          = '(?>(?:\h|' . $line . ')+)';
	$split        = '(?:-\h*' . $line . '\h*)?';
	$token        = static function ( string $token ) use ( $split, $line ): string {
		$out = array();
		foreach ( mb_str_split( $token ) as $char ) {
			if ( in_array( $char, array( "'", '’', '‘', 'ʼ', '`' ), true ) ) {
				$out[] = "['’‘ʼ`]";
			} elseif ( '-' === $char ) {
				$out[] = '-(?:\h*' . $line . '\h*)?';
			} else {
				$out[] = preg_quote( $char, '/' );
			}
		}
		return implode( $split, $out );
	};
	$made[ $key ] = '/' . implode( $gap, array_map( $token, preg_split( '/\s+/u', trim( $words ) ) ) ) . '/iu';
	return $made[ $key ];
}

/**
 * Where on a page the query is held best, or null when the page does not
 * hold all of it. Every phrase and every loose word must be on the page.
 * Without quotes the whole query as a phrase is best; otherwise the
 * narrowest stretch of the page that holds one of each.
 *
 * @param string $body     The page's words.
 * @param array  $terms    The query, as lexbunker_search_terms() gives it.
 * @param bool   $numbered Whether the page is a transcript's, numbered by line.
 * @return array{rank: int, span: int, at: int, end: int, marks: list<array{0: int, 1: int}>}|null `rank` is LEXBUNKER_SEARCH_PHRASE, _CLOSE or _SCATTERED; `span` how many words the stretch holds; `at` and `end` its bytes; `marks` the bytes of each part found in it.
 */
function lexbunker_search_page( string $body, array $terms, bool $numbered ): ?array {
	$asked = array_merge( $terms['phrases'], $terms['words'] );
	if ( ! $asked ) {
		return null;
	}
	$span = static fn ( int $at, int $end ): int => 1 + (int) preg_match_all( '/\s+/u', trim( substr( $body, $at, $end - $at ) ) );

	// The whole query as one phrase: what a person most often means.
	if ( ! $terms['phrases'] && count( $terms['words'] ) > 1 && preg_match( lexbunker_search_pattern( implode( ' ', $terms['words'] ), $numbered ), $body, $whole, PREG_OFFSET_CAPTURE ) ) {
		$end = $whole[0][1] + strlen( $whole[0][0] );
		return array(
			'rank'  => LEXBUNKER_SEARCH_PHRASE,
			'span'  => $span( $whole[0][1], $end ),
			'at'    => $whole[0][1],
			'end'   => $end,
			'marks' => array( array( $whole[0][1], $end ) ),
		);
	}

	// Each part's places on the page, every part found once at least.
	$places = array();
	foreach ( $asked as $term => $words ) {
		if ( ! preg_match_all( lexbunker_search_pattern( $words, $numbered ), $body, $found, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		foreach ( $found[0] as $one ) {
			$places[] = array( $one[1], $one[1] + strlen( $one[0] ), $term );
		}
	}
	usort( $places, static fn ( array $a, array $b ): int => $a[0] <=> $b[0] );

	// The narrowest run of places that holds every part.
	$need  = count( $asked );
	$held  = array();
	$best  = null;
	$first = 0;
	$have  = 0;
	foreach ( $places as $last => $place ) {
		$held[ $place[2] ] = ( $held[ $place[2] ] ?? 0 ) + 1;
		$have             += 1 === $held[ $place[2] ] ? 1 : 0;
		while ( $have === $need ) {
			if ( null === $best || $place[1] - $places[ $first ][0] < $best[1] - $best[0] ) {
				$end  = max( array_column( array_slice( $places, $first, $last - $first + 1 ), 1 ) );
				$best = array( $places[ $first ][0], $end, $first, $last );
			}
			$term = $places[ $first ][2];
			if ( 0 === --$held[ $term ] ) {
				--$have;
			}
			++$first;
		}
	}
	$marks = array();
	foreach ( array_slice( $places, $best[2], $best[3] - $best[2] + 1 ) as $place ) {
		$marks[ $place[2] ] = $marks[ $place[2] ] ?? array( $place[0], $place[1] );
	}
	$marks = array_values( $marks );
	usort( $marks, static fn ( array $a, array $b ): int => $a[0] <=> $b[0] );

	$words = $span( $best[0], $best[1] );
	$least = array_sum( array_map( static fn ( string $one ): int => count( preg_split( '/\s+/u', $one ) ), $asked ) );
	return array(
		'rank'  => $words <= $least + LEXBUNKER_SEARCH_NEAR ? LEXBUNKER_SEARCH_CLOSE : LEXBUNKER_SEARCH_SCATTERED,
		'span'  => $words,
		'at'    => $best[0],
		'end'   => $best[1],
		'marks' => $marks,
	);
}

/**
 * Whether a title holds every phrase and every word of a query.
 *
 * @param string $title The paper's title.
 * @param array  $terms The query, as lexbunker_search_terms() gives it.
 */
function lexbunker_search_title( string $title, array $terms ): bool {
	foreach ( array_merge( $terms['phrases'], $terms['words'] ) as $words ) {
		if ( ! preg_match( lexbunker_search_pattern( $words, false ), $title ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The pages of some papers that hold a query, best first: the whole query as
 * a phrase, then the words close together, then the words anywhere; pages
 * that hold it alike in the papers' order and the order of their pages. Each
 * is read from the database a batch at a time, so a case of thousands of
 * pages is never all held at once.
 *
 * @param array<int, array> $papers The papers to look in, by id, as lexbunker_papers() gives them.
 * @param array             $terms  The query, as lexbunker_search_terms() gives it.
 * @param int               $limit  How many pages to answer with.
 * @return array{pages: list<array{paper_id: int, page: int, body: string, found: array}>, total: int}
 */
function lexbunker_search_pages( array $papers, array $terms, int $limit ): array {
	global $wpdb;
	$ids   = array_map( 'intval', array_keys( $papers ) );
	$kept  = array();
	$total = 0;
	$from  = 0;
	// Only the pages that hold every run of letters asked for are read: a word broken at a line's end, or at the end of a line a reply quotes, is joined first, so it is not missed.
	$likes = array();
	foreach ( array_merge( $terms['phrases'], $terms['words'] ) as $words ) {
		preg_match_all( '/[\p{L}\p{N}]{2,}/u', $words, $runs );
		foreach ( $runs[0] as $run ) {
			$likes[] = '%' . $wpdb->esc_like( $run ) . '%';
		}
	}
	$likes = array_values( array_unique( $likes ) );
	$asks  = array();
	foreach ( $likes as $like ) {
		array_push( $asks, "-\n> ", '', "-\n", '', $like );
	}
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; a search is asked once, in words no earlier search need have used.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT paper_id, page, body FROM %i WHERE paper_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')' . implode( '', array_fill( 0, count( $likes ), ' AND REPLACE(REPLACE(body, %s, %s), %s, %s) LIKE %s' ) ) . ' ORDER BY paper_id, page LIMIT %d OFFSET %d',
				array_merge( array( lexbunker_pages_table() ), $ids, $asks, array( LEXBUNKER_SEARCH_BATCH, $from ) )
			),
			ARRAY_A
		);
		$from += LEXBUNKER_SEARCH_BATCH;
		$read  = count( $rows );
		foreach ( $rows as $row ) {
			$paper = $papers[ (int) $row['paper_id'] ];
			$found = lexbunker_search_page( (string) $row['body'], $terms, LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'] );
			if ( null === $found ) {
				continue;
			}
			++$total;
			$kept[] = array(
				'paper_id' => (int) $row['paper_id'],
				'page'     => (int) $row['page'],
				'body'     => (string) $row['body'],
				'found'    => $found,
			);
			// Only the best are kept, so a common word costs no more to hold than a rare one.
			if ( $total % ( 2 * $limit ) === 0 ) {
				$kept = array_slice( lexbunker_search_sorted( $kept ), 0, $limit );
			}
		}
	} while ( LEXBUNKER_SEARCH_BATCH === $read );
	return array(
		'pages' => array_slice( lexbunker_search_sorted( $kept ), 0, $limit ),
		'total' => $total,
	);
}

/**
 * Found pages, best first (lexbunker_search_pages()).
 *
 * @param list<array> $pages The pages, each with `paper_id`, `page` and `found`.
 * @return list<array>
 */
function lexbunker_search_sorted( array $pages ): array {
	usort(
		$pages,
		static fn ( array $a, array $b ): int => array( $a['found']['rank'], $a['found']['span'], $a['paper_id'], $a['page'] ) <=> array( $b['found']['rank'], $b['found']['span'], $b['paper_id'], $b['page'] )
	);
	return $pages;
}

/**
 * The words either side of where a page holds a query best, with the lines
 * the court stamps on every page left out where the query is found without
 * them, and the parts found, each as the passage shows it.
 *
 * @param string $body     The page's words.
 * @param array  $terms    The query, as lexbunker_search_terms() gives it.
 * @param bool   $numbered Whether the page is a transcript's, numbered by line.
 * @return array{passage: string, marks: list<string>, line: string} `line` is the words found on the first line they are on, to cite that line by.
 */
function lexbunker_search_passage( string $body, array $terms, bool $numbered ): array {
	$plain = lexbunker_without_stamps( $body );
	$found = lexbunker_search_page( $plain, $terms, $numbered );
	if ( null === $found ) {
		$plain = $body;
		$found = lexbunker_search_page( $plain, $terms, $numbered );
	}
	if ( null === $found ) {
		return array(
			'passage' => lexbunker_passage( $body, '' ),
			'marks'   => array(),
			'line'    => '',
		);
	}
	$chars = static fn ( int $bytes ): int => mb_strlen( substr( $plain, 0, $bytes ) );
	$at    = $chars( $found['at'] );
	$end   = $chars( $found['end'] );
	$start = max( 0, $at - LEXBUNKER_PASSAGE_REACH );
	// Begin on a whole word.
	if ( $start > 0 ) {
		$space = mb_strpos( $plain, ' ', $start );
		$start = false !== $space && $space < $at ? $space + 1 : $start;
	}
	$text   = mb_substr( $plain, $start, $end - $start + LEXBUNKER_PASSAGE_REACH );
	$more   = $start + mb_strlen( $text ) < mb_strlen( $plain );
	$squash = static fn ( string $words ): string => trim( (string) preg_replace( '/\s+/u', ' ', $words ) );
	$first  = substr( $plain, $found['marks'][0][0], $found['marks'][0][1] - $found['marks'][0][0] );
	return array(
		'passage' => ( $start > 0 ? '… ' : '' ) . $squash( $text ) . ( $more ? ' …' : '' ),
		'marks'   => array_map( static fn ( array $mark ): string => $squash( substr( $plain, $mark[0], $mark[1] - $mark[0] ) ), $found['marks'] ),
		'line'    => trim( (string) strtok( $first, "\n" ) ),
	);
}
