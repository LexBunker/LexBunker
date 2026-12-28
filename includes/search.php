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
 * A word outside quotes, typed in small letters, is also found in the other
 * forms a regular English word takes (lexbunker_search_forms()): "adjourned"
 * finds "adjourn", "adjourns", "adjourning" and "adjournment". A page that
 * holds the words only in another form ranks after every page that holds
 * them as typed, and the lines the court stamps on every page are not looked
 * at for another form.
 *
 * @package LexBunker
 */

defined( 'ABSPATH' ) || exit;

/** How many words beyond those searched for may lie between them on a page that holds them close together. */
const LEXBUNKER_SEARCH_NEAR = 8;

/** What a page holds, to LIKE, when a line of it ends in a hyphen: only such a page can have a word broken in two. */
const LEXBUNKER_SEARCH_BROKEN = "%-\n%";

/** How many pages a search reads from the database at a time. */
const LEXBUNKER_SEARCH_BATCH = 2000;

/** How many papers a search names one by one in what it asks the database. A search of more is asked by the case's term, and the pages of its other papers are passed over as they are read: on the SQLite database WordPress runs on in Playground, a list of hundreds of ids took longer to read than the pages did. */
const LEXBUNKER_SEARCH_NAMED = 100;

/** How many found pages a search keeps the words of while it reads. Where more are found it keeps none, and asks again at the end for the words of the pages it answers with. */
const LEXBUNKER_SEARCH_HELD = 200;

/** A page that holds the whole query, without quotes, as one phrase. */
const LEXBUNKER_SEARCH_PHRASE = 0;

/** A page that holds every word close together: within LEXBUNKER_SEARCH_NEAR words of each other. */
const LEXBUNKER_SEARCH_CLOSE = 1;

/** A page that holds every word, but far apart. */
const LEXBUNKER_SEARCH_SCATTERED = 2;

/** What is added to the rank of a page that holds a word only in another form than the one typed, so it comes after every page that holds the words as typed. */
const LEXBUNKER_SEARCH_OTHER_FORM = 3;

/** The fewest letters a word must have, and its plain form too, before its other forms are looked for: a shorter one is too often another word. */
const LEXBUNKER_SEARCH_FORMS_LEAST = 4;

/**
 * Words that end as a form of a verb does and are words of their own, so no
 * other form is looked for: "hearing" does not find "hear", nor "united"
 * "unit".
 */
const LEXBUNKER_SEARCH_OWN_WORDS = array( 'building', 'during', 'evening', 'hearing', 'holding', 'housing', 'lasting', 'meaning', 'meeting', 'morning', 'proceeding', 'standing', 'understanding', 'undertaking', 'united', 'wedding', 'willing' );

/**
 * The verbs whose noun in -ment names the same act, so one finds the other:
 * "adjourned" finds "adjournment". A word is never taken for such a noun by
 * its ending alone, since "judgment" is not "judge", "statement" not "state"
 * and "department" not "depart".
 */
const LEXBUNKER_SEARCH_MENT = array( 'abandon', 'abate', 'acknowledge', 'adjourn', 'adjust', 'agree', 'amend', 'appoint', 'apportion', 'argue', 'arraign', 'arrange', 'assess', 'assign', 'attach', 'commence', 'commit', 'confine', 'curtail', 'defer', 'detach', 'disburse', 'employ', 'enact', 'endorse', 'endow', 'enforce', 'engage', 'enlarge', 'enroll', 'entitle', 'establish', 'harass', 'impair', 'impeach', 'imprison', 'improve', 'indict', 'induce', 'infringe', 'invest', 'manage', 'postpone', 'punish', 'reimburse', 'reinstate', 'replace', 'require', 'retire', 'settle', 'treat' );

/** How a verb of more than one beat ends when its last letter is doubled before -ed and -ing: "submitted", "referred", "controlled". */
const LEXBUNKER_SEARCH_DOUBLED = '/(?:mit|fer|cur|pel|trol|quip|gret|lot)$/';

/**
 * What a query asks for: its phrases, each in double quotes, and its loose
 * words. A quote that is not closed is not a phrase and is left out.
 *
 * `forms` holds, for each loose word that has any, the other forms of it
 * that are looked for as well (lexbunker_search_forms()).
 *
 * @param string $query What was typed.
 * @return array{phrases: list<string>, words: list<string>, forms: array<string, list<string>>}
 */
function lexbunker_search_terms( string $query ): array {
	$query = str_replace( array( '“', '”', '„', '‟', '″' ), '"', $query );
	preg_match_all( '/"([^"]*)"/u', $query, $found );
	$phrases = array_values( array_filter( array_map( static fn ( string $one ): string => trim( (string) preg_replace( '/\s+/u', ' ', $one ) ), $found[1] ) ) );
	$rest    = str_replace( '"', ' ', (string) preg_replace( '/"[^"]*"/u', ' ', $query ) );
	$words   = array_values( array_filter( preg_split( '/\s+/u', trim( $rest ) ) ) );
	$forms   = array();
	foreach ( $words as $word ) {
		$forms[ $word ] = lexbunker_search_forms( $word );
	}
	return array(
		'phrases' => $phrases,
		'words'   => $words,
		'forms'   => array_filter( $forms ),
	);
}

/**
 * The forms a regular English word takes from its plain form: the plural or
 * -s, -ed, -ing, and -ment for a verb of LEXBUNKER_SEARCH_MENT. The last
 * letter is doubled where spelling doubles it ("stop", "stopped"), an "e"
 * dropped ("file", "filing") and a "y" turned ("party", "parties").
 *
 * @param string $plain The plain form, in small letters.
 * @return list<string> The plain form first.
 */
function lexbunker_search_family( string $plain ): array {
	$last    = substr( $plain, -1 );
	$turns   = 1 === preg_match( '/[^aeiou]y$/', $plain );
	$stem    = $turns ? substr( $plain, 0, -1 ) : $plain;
	$one     = 1 === preg_match_all( '/[aeiouy]+/', $plain );
	$doubles = ( $one && 1 === preg_match( '/[^aeiou][aeiou][^aeiouwxy]$/', $plain ) ) || 1 === preg_match( LEXBUNKER_SEARCH_DOUBLED, $plain );
	$family  = array( $plain );
	if ( $turns ) {
		array_push( $family, "{$stem}ies", "{$stem}ied", "{$plain}ing" );
	} else {
		$family[] = $plain . ( 1 === preg_match( '/(?:s|x|z|ch|sh)$/', $plain ) ? 'es' : 's' );
		if ( 'e' === $last ) {
			$family[] = "{$plain}d";
			$family[] = ( 1 === preg_match( '/(?:ee|oe|ye|ie)$/', $plain ) ? $plain : substr( $plain, 0, -1 ) ) . 'ing';
		} else {
			if ( $doubles ) {
				array_push( $family, "{$plain}{$last}ed", "{$plain}{$last}ing" );
			}
			// A word of one beat that doubles its last letter has no other -ed: "hoped" is of "hope", not "hop".
			if ( ! $doubles || ! $one ) {
				array_push( $family, "{$plain}ed", "{$plain}ing" );
			}
		}
	}
	if ( in_array( $plain, LEXBUNKER_SEARCH_MENT, true ) ) {
		$ments = 1 === preg_match( '/(?:dge|ue)$/', $plain ) ? array( substr( $plain, 0, -1 ) . 'ment', "{$plain}ment" ) : array( "{$plain}ment" );
		foreach ( 'argue' === $plain ? array( 'argument' ) : $ments as $ment ) {
			array_push( $family, $ment, "{$ment}s" );
		}
	}
	return $family;
}

/**
 * The other forms of a word that a search looks for as well as the word
 * itself, each as a whole word: for "adjourned", "adjourn", "adjourns",
 * "adjourning", "adjournment" and "adjournments".
 *
 * The rule is kept narrow, because a form that is another word is a wrong
 * answer. Only a word of LEXBUNKER_SEARCH_FORMS_LEAST letters or more, all
 * of them small letters of the alphabet, has other forms: a word typed with
 * a capital is most often a name. Its ending is taken off only where the
 * plain form left, of that many letters too, makes the word again by
 * spelling's own rules (lexbunker_search_family()), so "filed" is of "file"
 * and never of "fil", and "noted" never of "not". -ment is known only for
 * the verbs of LEXBUNKER_SEARCH_MENT, and the words of
 * LEXBUNKER_SEARCH_OWN_WORDS have no other form. A form that holds the word
 * itself is left out, since the word is found inside a longer word already.
 *
 * It follows spelling alone and knows no dictionary: "found" does not find
 * "find", and now and then a form it looks for is no word at all, which
 * finds nothing.
 *
 * @param string $word A word of a query, as typed.
 * @return list<string> In small letters; empty when the word has no other form to look for.
 */
function lexbunker_search_forms( string $word ): array {
	if ( 1 !== preg_match( '/^[a-z]{' . LEXBUNKER_SEARCH_FORMS_LEAST . ',}$/', $word ) || in_array( $word, LEXBUNKER_SEARCH_OWN_WORDS, true ) ) {
		return array();
	}
	// What the word may be a form of: itself, and what is left without its ending.
	$plain = array( $word );
	$cut   = static fn ( int $letters ): string => substr( $word, 0, -$letters );
	foreach ( LEXBUNKER_SEARCH_MENT as $verb ) {
		if ( in_array( $word, lexbunker_search_family( $verb ), true ) ) {
			$plain[] = $verb;
		}
	}
	if ( str_ends_with( $word, 'ies' ) || str_ends_with( $word, 'ied' ) ) {
		$plain[] = $cut( 3 ) . 'y';
	} elseif ( str_ends_with( $word, 's' ) && 1 !== preg_match( '/(?:ss|us|is)$/', $word ) ) {
		$plain[] = $cut( 1 );
		$plain[] = str_ends_with( $word, 'es' ) ? $cut( 2 ) : $word;
	} elseif ( 1 === preg_match( '/^(.*[aeiouy].*)(?<!e)(?:ed|ing)$/', $word, $cut_to ) || 1 === preg_match( '/^(.*[aeiouy].*)ing$/', $word, $cut_to ) ) {
		$left = $cut_to[1];
		if ( 1 === preg_match( '/([^aeiou])\1$/', $left ) ) {
			// A doubled letter is spelling's ("stopped" is of "stop") unless the shorter word would not double it ("called" is of "call").
			$short   = substr( $left, 0, -1 );
			$plain[] = strlen( $short ) >= LEXBUNKER_SEARCH_FORMS_LEAST && in_array( $word, lexbunker_search_family( $short ), true ) ? $short : $left;
		} else {
			// No verb ends in these letters without an "e" after them, and seldom in one "s": "served" is of "serve", "pleased" of "please".
			$plain[] = 1 === preg_match( '/(?:[cvuz]|dg|[^s]s)$/', $left ) ? $word : $left;
			$plain[] = "{$left}e";
		}
	}
	$forms = array();
	foreach ( array_unique( $plain ) as $one ) {
		$family = strlen( $one ) >= LEXBUNKER_SEARCH_FORMS_LEAST ? lexbunker_search_family( $one ) : array();
		if ( in_array( $word, $family, true ) ) {
			$forms = array_merge( $forms, $family );
		}
	}
	return array_values( array_unique( array_filter( $forms, static fn ( string $form ): bool => ! str_contains( $form, $word ) ) ) );
}

/**
 * A pattern that finds words as a page may have them: across a break of
 * line, with ">" before the lines a reply quotes, a word broken by a hyphen
 * at a line's end, and any apostrophe for any other; and, with `$numbered`,
 * a transcript's number at the start of a line.
 *
 * With `$forms`, a word that has other forms is found as any of them too,
 * each only as a whole word.
 *
 * @param string                      $words    The words, in order, apart by spaces.
 * @param bool                        $numbered Whether a number may start a line between them.
 * @param array<string, list<string>> $forms    The other forms to find of each word that has any (lexbunker_search_forms()).
 *
 * @return string
 */
function lexbunker_search_pattern( string $words, bool $numbered, array $forms = array() ): string {
	// What starts a line besides its words: the marks of a quoted reply, and a transcript's line number.
	static $made = array();
	$key         = ( $numbered ? '1' : '0' ) . ( $forms ? '1' : '0' ) . $words;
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
	$either       = static fn ( string $word ): string => isset( $forms[ $word ] ) ? '(?:' . $token( $word ) . '|(?<![\p{L}\p{N}])(?:' . implode( '|', array_map( $token, $forms[ $word ] ) ) . ')(?![\p{L}\p{N}]))' : $token( $word );
	$made[ $key ] = '/' . implode( $gap, array_map( $either, preg_split( '/\s+/u', trim( $words ) ) ) ) . '/iu';
	return $made[ $key ];
}

/**
 * Where on a page the query is held best, or null when the page does not
 * hold all of it. Every phrase and every loose word must be on the page.
 * Without quotes the whole query as a phrase is best; otherwise the
 * narrowest stretch of the page that holds one of each.
 *
 * The page is looked at for the words as typed first. Only a page that does
 * not hold them so is looked at again for their other forms, and its rank is
 * then LEXBUNKER_SEARCH_OTHER_FORM more.
 *
 * @param string $body     The page's words.
 * @param array  $terms    The query, as lexbunker_search_terms() gives it.
 * @param bool   $numbered Whether the page is a transcript's, numbered by line.
 * @return array{rank: int, span: int, at: int, end: int, marks: list<array{0: int, 1: int}>}|null `rank` is LEXBUNKER_SEARCH_PHRASE, _CLOSE or _SCATTERED, with LEXBUNKER_SEARCH_OTHER_FORM added where a word is held only in another form; `span` how many words the stretch holds; `at` and `end` its bytes; `marks` the bytes of each part found in it.
 */
function lexbunker_search_page( string $body, array $terms, bool $numbered ): ?array {
	$found = lexbunker_search_page_as( $body, $terms, $numbered, array() );
	if ( null === $found && ! empty( $terms['forms'] ) ) {
		$found = lexbunker_search_page_as( $body, $terms, $numbered, $terms['forms'] );
		if ( null !== $found ) {
			$found['rank'] += LEXBUNKER_SEARCH_OTHER_FORM;
		}
	}
	return $found;
}

/**
 * Where on a page the query is held best, its words as typed or, with
 * `$forms`, in their other forms too (lexbunker_search_page()).
 *
 * @param string                      $body     The page's words.
 * @param array                       $terms    The query, as lexbunker_search_terms() gives it.
 * @param bool                        $numbered Whether the page is a transcript's, numbered by line.
 * @param array<string, list<string>> $forms    The other forms to find of each loose word that has any; none for the words as typed.
 * @return array{rank: int, span: int, at: int, end: int, marks: list<array{0: int, 1: int}>}|null
 */
function lexbunker_search_page_as( string $body, array $terms, bool $numbered, array $forms ): ?array {
	$asked = array_merge( $terms['phrases'], $terms['words'] );
	if ( ! $asked ) {
		return null;
	}
	$span = static fn ( int $at, int $end ): int => 1 + (int) preg_match_all( '/\s+/u', trim( substr( $body, $at, $end - $at ) ) );

	// The whole query as one phrase: what a person most often means.
	if ( ! $terms['phrases'] && count( $terms['words'] ) > 1 && preg_match( lexbunker_search_pattern( implode( ' ', $terms['words'] ), $numbered, $forms ), $body, $whole, PREG_OFFSET_CAPTURE ) ) {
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
		// Only a loose word has other forms: a phrase in quotes is found as written.
		if ( ! preg_match_all( lexbunker_search_pattern( $words, $numbered, $term >= count( $terms['phrases'] ) ? $forms : array() ), $body, $found, PREG_OFFSET_CAPTURE ) ) {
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
 *
 * @return bool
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
 * is read from the database a batch at a time and, past the first
 * LEXBUNKER_SEARCH_HELD found, only where it was found is kept, so a case of
 * thousands of pages is never all held at once.
 *
 * With `$per_paper`, a paper's pages after its best `$per_paper` come after
 * every other paper's, in the same order among themselves: one long paper
 * does not fill the first pages of the answer, and every page found is still
 * reached by `$offset`.
 *
 * @param array<int, array> $papers    The papers to look in, by id, as lexbunker_papers() gives them.
 * @param array             $terms     The query, as lexbunker_search_terms() gives it.
 * @param int               $limit     How many pages to answer with.
 * @param int               $offset    How many of the pages found to skip.
 * @param int               $per_paper How many pages one paper may have before the rest of its pages wait behind the other papers'; 0 for no such number.
 * @param int               $case_id   The case the papers are of, so more than LEXBUNKER_SEARCH_NAMED of them are asked for by its term; 0 to name each paper.
 * @return array{pages: list<array{paper_id: int, page: int, body: string}>, total: int, typed: int, papers: array<int, array{matches: int, best_page: int}>} `typed` is how many of the pages hold the words as typed and not only in another form; `papers` is every paper that holds the query, by id, the paper with the best page first: how many of its pages hold it, and its best page.
 */
function lexbunker_search_pages( array $papers, array $terms, int $limit, int $offset = 0, int $per_paper = 0, int $case_id = 0 ): array {
	global $wpdb;
	$ids    = array_map( 'intval', array_keys( $papers ) );
	$term   = $case_id && count( $ids ) > LEXBUNKER_SEARCH_NAMED ? get_term( $case_id, LEXBUNKER_CASE ) : null;
	$within = $term instanceof WP_Term
		? array( 'paper_id IN (SELECT object_id FROM %i WHERE term_taxonomy_id = %d)', array( $wpdb->term_relationships, $term->term_taxonomy_id ) )
		: array( 'paper_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
	$found  = array();
	$bodies = array();
	// The last page read, so the next batch begins after it and no page is gone over twice.
	$after = array( 0, 0 );
	// Only the pages that hold every run of letters asked for are read: a word broken at a line's end, or at the end of a line a reply quotes, is joined first, so it is not missed.
	$likes = array();
	foreach ( array_merge( $terms['phrases'], $terms['words'] ) as $term => $words ) {
		// A loose word with other forms is on a page in any of them, so only the letters they all begin with are asked for.
		$forms = $term >= count( $terms['phrases'] ) ? ( $terms['forms'][ $words ] ?? array() ) : array();
		foreach ( $forms as $form ) {
			$words = substr( $words, 0, strspn( $words ^ $form, "\0" ) );
		}
		preg_match_all( '/[\p{L}\p{N}]{2,}/u', $words, $runs );
		foreach ( $runs[0] as $run ) {
			$likes[ $run ] = '%' . $wpdb->esc_like( $run ) . '%';
		}
	}
	$asks  = array();
	$where = '';
	$folds = lexbunker_folds();
	// A page as it is, joined first where a line of it ends in a hyphen: joining every page of a large case cost more than the looking.
	$as_is = '(body LIKE %s OR (body LIKE %s AND REPLACE(REPLACE(body, %s, %s), %s, %s) LIKE %s))';
	foreach ( $likes as $run => $like ) {
		$whole = array( $like, LEXBUNKER_SEARCH_BROKEN, "-\n> ", '', "-\n", '', $like );
		if ( ! $folds ) {
			$where .= ' AND ' . $as_is;
			array_push( $asks, ...$whole );
			continue;
		}
		// The run is looked for in the page's folded copy (lexbunker_fold()), a stretch of letters or of figures at a time (lexbunker_fold_asks()); a page written before it had a copy is looked in as it is.
		$where .= ' AND ((folded IS NOT NULL';
		foreach ( lexbunker_fold_asks( (string) $run ) as list( $stretch, $figures ) ) {
			$where .= $figures ? ' AND (folded LIKE %s OR folded LIKE %s)' : ' AND folded LIKE %s';
			array_push( $asks, ...array_merge( array( '%' . $wpdb->esc_like( $stretch ) . '%' ), $figures ? array( '%' . LEXBUNKER_FOLD_MANY ) : array() ) );
		}
		$where .= ') OR (folded IS NULL AND ' . $as_is . '))';
		array_push( $asks, ...$whole );
	}
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; a search is asked once, in words no earlier search need have used.
		$rows = $ids ? $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the values of $within's and $where's placeholders are passed with the rest.
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $within and $where are written above, of column names and placeholders alone.
				'SELECT paper_id, page, body FROM %i WHERE ' . $within[0] . $where . ' AND (paper_id > %d OR (paper_id = %d AND page > %d)) ORDER BY paper_id, page LIMIT %d',
				array_merge( array( lexbunker_pages_table() ), $within[1], $asks, array( $after[0], $after[0], $after[1], LEXBUNKER_SEARCH_BATCH ) )
			),
			ARRAY_A
		) : array();
		$read  = count( $rows );
		$after = $read ? array( (int) $rows[ $read - 1 ]['paper_id'], (int) $rows[ $read - 1 ]['page'] ) : $after;
		foreach ( $rows as $row ) {
			// Asked by the case's term, a page of a paper outside the search is read and passed over.
			$paper = $papers[ (int) $row['paper_id'] ] ?? null;
			if ( null === $paper ) {
				continue;
			}
			$lines = LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'];
			$held  = lexbunker_search_page_as( (string) $row['body'], $terms, $lines, array() );
			// Another form of a word is not looked for in the lines the court stamps on every page: "FILED" there would answer "filing" with every page of the case.
			if ( null === $held && $terms['forms'] ) {
				$held = lexbunker_search_page( lexbunker_without_stamps( (string) $row['body'] ), $terms, $lines );
			}
			if ( null !== $held ) {
				// Where the page stands among the rest, and no more: its words are read again only if it is answered with.
				$found[] = array( $held['rank'], $held['span'], (int) $row['paper_id'], (int) $row['page'] );
				if ( count( $found ) <= LEXBUNKER_SEARCH_HELD ) {
					$bodies[ "{$row['paper_id']}:{$row['page']}" ] = (string) $row['body'];
				} else {
					$bodies = array();
				}
			}
		}
	} while ( LEXBUNKER_SEARCH_BATCH === $read );
	sort( $found );

	$held  = array();
	$first = array();
	$later = array();
	foreach ( $found as $one ) {
		list( , , $paper_id, $page ) = $one;
		$held[ $paper_id ]         ??= array(
			'matches'   => 0,
			'best_page' => $page,
		);
		++$held[ $paper_id ]['matches'];
		if ( $per_paper > 0 && $held[ $paper_id ]['matches'] > $per_paper ) {
			$later[] = $one;
		} else {
			$first[] = $one;
		}
	}
	// The words of the pages answered with: those kept while reading, or where too many were found to keep, asked for at once.
	$pages = array();
	$which = array();
	foreach ( array_slice( array_merge( $first, $later ), $offset, $limit ) as $one ) {
		$pages[ "{$one[2]}:{$one[3]}" ] = array(
			'paper_id' => $one[2],
			'page'     => $one[3],
			'body'     => $bodies[ "{$one[2]}:{$one[3]}" ] ?? '',
		);
		array_push( $which, $one[2], $one[3] );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the pages table is the plugin's own, and only $wpdb reaches it; these are the pages this search found, a pair of placeholders for each.
	$rows = $pages && ! $bodies ? $wpdb->get_results( $wpdb->prepare( 'SELECT paper_id, page, body FROM %i WHERE ' . implode( ' OR ', array_fill( 0, count( $pages ), '(paper_id = %d AND page = %d)' ) ), array_merge( array( lexbunker_pages_table() ), $which ) ), ARRAY_A ) : array();
	foreach ( $rows as $row ) {
		$pages[ "{$row['paper_id']}:{$row['page']}" ]['body'] = (string) $row['body'];
	}
	return array(
		'pages'  => array_values( $pages ),
		'total'  => count( $found ),
		'typed'  => count( array_filter( $found, static fn ( array $one ): bool => $one[0] < LEXBUNKER_SEARCH_OTHER_FORM ) ),
		'papers' => $held,
	);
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
