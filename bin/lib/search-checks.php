<?php
/**
 * The scorecard's checks of how search finds and ranks words and where it
 * cuts the passage it shows (includes/search.php), required by
 * bin/scorecard.php: `$check` and `$run` are that file's. The case is its
 * own, made here from invented mail in an exported mailbox, and forgotten
 * after the last check.
 *
 * Its messages use the words "not going to be filed" three ways: scattered
 * across a message, sent first, so the order the case lists them in would
 * put it first; as one sentence in a message of their own; and quoted deep
 * in replies, the sentence broken across the quoted lines, a word of it
 * hyphenated at a line's end, with words of the query in the headers above.
 *
 * @package LexBunker
 */

/** The messages that hold the words as one sentence, in the order sort() puts their subjects. */
const SEARCH_CHECKS_VERBATIM = array( 'Re: Re: not filed', 'Re: not filed yet', 'The plain answer' );

/** The sentence the messages quote, and the words a person searches for. */
const SEARCH_CHECKS_SENTENCE = 'the stipulation is not going to be filed before the conference';
const SEARCH_CHECKS_WORDS    = 'not going to be filed';

$search_checks_folder = WP_CONTENT_DIR . '/scorecard-search';
$search_checks_term   = wp_insert_term( 'Search ranking case', LEXBUNKER_CASE );
$search_checks_case   = is_wp_error( $search_checks_term ) ? 0 : (int) $search_checks_term['term_id'];
$search_checks_ask    = array( 'case' => 'Search ranking case' );

// Words that fill a message out, none of them a word searched for.
$search_checks_filler = str_repeat( 'The parties met and talked through the schedule for discovery, the exhibits, and the witnesses each side may call. ', 6 );
$search_checks_quoted = static fn ( string $words ): string => '> ' . str_replace( "\n", "\n> ", wordwrap( $words, 60, "\n", false ) );
$search_checks_inbox  = array(
	'Scattered words'   => "Is it true? I am not sure. {$search_checks_filler}We are going over it again on Monday. I want to be ready. Nothing has been filed yet.",
	'Scattered again'   => "Not now. {$search_checks_filler}Going forward, write to me first. {$search_checks_filler}Be sure the copies are filed by hand.",
	'The plain answer'  => 'To be clear, ' . SEARCH_CHECKS_SENTENCE . '. I will call you after.',
	'Re: not filed yet' => "Thanks, noted.\n\nOn Monday, Sam Poe wrote:\n" . $search_checks_quoted( $search_checks_filler . 'As we agreed, ' . str_replace( 'conference', "con-\nference", SEARCH_CHECKS_SENTENCE ) . ', so there is nothing to answer yet.' ),
	'Re: Re: not filed' => "Understood.\n\nOn Tuesday, Jane Roe wrote:\n> Thanks, noted.\n>\n" . $search_checks_quoted( $search_checks_filler . $search_checks_filler . 'As we agreed, ' . strtoupper( SEARCH_CHECKS_SENTENCE ) . '.' ),
);

$search_checks_made = ( static function () use ( $search_checks_folder, $search_checks_inbox, $search_checks_case ) {
	if ( ! $search_checks_case ) {
		return new WP_Error( 'lexbunker_search_checks', 'The case could not be made.' );
	}
	is_dir( $search_checks_folder ) || mkdir( $search_checks_folder, 0777, true );
	$file = '';
	$day  = 10;
	foreach ( $search_checks_inbox as $subject => $words ) {
		$id    = sanitize_title( $subject ) . '@roe.example';
		$file .= "From sam@roe.example Mon Mar {$day} 14:32:09 2031\n"
			. "From: Sam Poe <sam@roe.example>\nTo: Jane Roe <jane@roe.example>\nDate: Mon, {$day} Mar 2031 14:32:09 -0400\nMessage-ID: <{$id}>\nSubject: {$subject}\n\n{$words}\n\n";
		++$day;
	}
	file_put_contents( "{$search_checks_folder}/Inbox.mbox", $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$found = lexbunker_mailbox_find( $search_checks_folder, array( '@roe.example' ), array( 'from' ) );
	return is_wp_error( $found ) ? $found : lexbunker_add_mailbox( $search_checks_case, $search_checks_folder, array_column( $found['messages'], 'id' ) );
} )();

/**
 * The titles of the pages a search answers with, in its order.
 *
 * @param string $query What is searched for.
 */
$search_checks_titles = static fn ( string $query ): array => array_column( $run( 'lexbunker/search', $search_checks_ask + array( 'query' => $query ) )['passages'], 'title' );

$check(
	'search-ranks-phrase',
	'MCP tools',
	'Search ranks a page that holds the words as one phrase above a page where they are scattered, though the scattered page comes first in the case',
	static function () use ( $search_checks_made, $search_checks_titles ) {
		if ( is_wp_error( $search_checks_made ) ) {
			return $search_checks_made->get_error_message();
		}
		$found = $search_checks_titles( SEARCH_CHECKS_WORDS );
		$whole = array_slice( $found, 0, 3 );
		sort( $whole );
		return SEARCH_CHECKS_VERBATIM === $whole && 5 === count( $found ) ? true : 'A search for ' . SEARCH_CHECKS_WORDS . ' answered, in order: ' . wp_json_encode( $found ) . '.';
	}
);

$check(
	'search-quoted-phrase',
	'MCP tools',
	'Words in double quotes find only the pages that hold them as that phrase, across a line a reply quotes and a word hyphenated at a line\'s end, whatever their case',
	static function () use ( $search_checks_made, $search_checks_titles ) {
		if ( is_wp_error( $search_checks_made ) ) {
			return $search_checks_made->get_error_message();
		}
		$found = array(
			'straight' => $search_checks_titles( '"' . SEARCH_CHECKS_WORDS . '"' ),
			'curly'    => $search_checks_titles( '“' . SEARCH_CHECKS_SENTENCE . '”' ),
		);
		foreach ( $found as $said => $titles ) {
			sort( $titles );
			if ( SEARCH_CHECKS_VERBATIM !== $titles ) {
				return "A {$said} quoted search answered " . wp_json_encode( $titles ) . '.';
			}
		}
		return true;
	}
);

$check(
	'search-reply-passage',
	'MCP tools',
	'The passage of a found reply is the sentence it quotes, deep below the headers, with the sentence marked, not the message\'s headers',
	static function () use ( $search_checks_made, $run, $search_checks_ask ) {
		if ( is_wp_error( $search_checks_made ) ) {
			return $search_checks_made->get_error_message();
		}
		$hits    = $run( 'lexbunker/search', $search_checks_ask + array( 'query' => SEARCH_CHECKS_SENTENCE ) )['passages'];
		$replies = array_values( array_filter( $hits, static fn ( array $hit ): bool => str_starts_with( $hit['title'], 'Re:' ) ) );
		// The words marked, read as a person reads them: the reply's ">" and the broken word set right.
		$read = static fn ( string $mark ): string => strtolower( trim( (string) preg_replace( array( '/-\s*>\s*/', '/[\s>]+/' ), array( '', ' ' ), $mark ) ) );
		foreach ( $replies as $hit ) {
			if ( str_contains( $hit['passage'], 'Subject:' ) || array( SEARCH_CHECKS_SENTENCE ) !== array_map( $read, $hit['marks'] ) || ! str_contains( $hit['passage'], $hit['marks'][0] ) ) {
				return "The passage of \"{$hit['title']}\" is \"{$hit['passage']}\", marking " . wp_json_encode( $hit['marks'] ) . '.';
			}
		}
		return 2 === count( $replies ) ? true : 'The search found ' . wp_json_encode( array_column( $hits, 'title' ) ) . '.';
	}
);

if ( $search_checks_case ) {
	lexbunker_forget_case( $search_checks_case );
}

/*
 * A second case, for how much of a search an agent can reach: a folder of
 * invented papers written here as PDFs, each page under the court's stamp,
 * and one message with a PDF attached.
 *
 * The words "protective order" are on all thirty pages of one long paper, on
 * the one page of five short ones filed on the five days after it, in a file
 * with no stamp and so no day, in the message and in the PDF that came with
 * it. Three more papers hold a verb, each in another form (adjourned,
 * adjournment, adjourns), beside words that only look like forms of others.
 */

/** How many pages the long paper has, and how many short papers hold the words once. */
const SEARCH_CHECKS_LONG  = 30;
const SEARCH_CHECKS_SHORT = 5;

/** The words every one of those pages holds. */
const SEARCH_CHECKS_SHARED = 'protective order';

/** How many pages hold the shared words, and in how many papers: the long paper, the short ones, the file with no day, the message and its PDF. */
const SEARCH_CHECKS_PAGES  = SEARCH_CHECKS_LONG + SEARCH_CHECKS_SHORT + 3;
const SEARCH_CHECKS_PAPERS = SEARCH_CHECKS_SHORT + 4;

$search_shape_folder = WP_CONTENT_DIR . '/scorecard-search-shape';
$search_shape_font   = dirname( LEXBUNKER_FILE ) . LEXBUNKER_EXPORT_FONT;

/**
 * A paper as a PDF, a page for each run of words, each page stamped with the
 * paper's number and the day it was filed in March 2031; with no number, no
 * page is stamped.
 *
 * @param int      $number The document number; 0 for a file the court never stamped.
 * @param int      $day    The day of March it was filed.
 * @param string[] $pages  The words of each page.
 */
$search_shape_pdf = static function ( int $number, int $day, array $pages ) use ( $search_shape_font ): string {
	$filed = sprintf( '03/%02d/2031', $day );
	$head  = $number ? array( "FILED: EXAMPLE COUNTY CLERK {$filed} 09:00 AM", "NYSCEF DOC. NO. {$number}", "RECEIVED NYSCEF: {$filed}" ) : array();
	$made  = lexbunker_pdf_write(
		array_map(
			static fn ( string $words ): array => array(
				'title' => '',
				'head'  => $head,
				'body'  => $words,
			),
			$pages
		),
		$search_shape_font
	);
	return (string) ( $made['bytes'] ?? '' );
};

$search_shape_made = ( static function () use ( $search_shape_folder, $search_shape_pdf ) {
	is_dir( $search_shape_folder ) || mkdir( $search_shape_folder, 0777, true );
	$files = array(
		'ledger-motion.pdf' => $search_shape_pdf( 1, 3, array_map( static fn ( int $page ): string => "Part {$page} of the motion. The plaintiff asks for a " . SEARCH_CHECKS_SHARED . ' over the ledger of the shop.', range( 1, SEARCH_CHECKS_LONG ) ) ),
		'hearing-note.pdf'  => $search_shape_pdf( 7, 10, array( 'The hearing was adjourned to April. Each party agreed. The judge did not sign.' ) ),
		'letter.pdf'        => $search_shape_pdf( 8, 11, array( 'Counsel asked for an adjournment of the conference, and both parties filed letters.' ) ),
		'minutes.pdf'       => $search_shape_pdf( 9, 12, array( 'The court adjourns the matter. The judgment was entered by the department. The judge stated that the witness departed.' ) ),
		'notes.pdf'         => $search_shape_pdf( 0, 0, array( 'A note on the ' . SEARCH_CHECKS_SHARED . ', kept apart.' ) ),
	);
	foreach ( range( 1, SEARCH_CHECKS_SHORT ) as $nth ) {
		$files[ "answer-{$nth}.pdf" ] = $search_shape_pdf( 1 + $nth, 3 + $nth, array( 'The defendant opposes the ' . SEARCH_CHECKS_SHARED . " for reason {$nth}." ) );
	}
	foreach ( $files as $name => $bytes ) {
		file_put_contents( "{$search_shape_folder}/{$name}", $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	$read = lexbunker_import_folder( $search_shape_folder );
	if ( is_wp_error( $read ) ) {
		return $read;
	}
	$case = (int) ( lexbunker_list_folder( $search_shape_folder )['case'] ?? 0 );
	$raw  = "From: Robin Vale <robin@vale.example>\r\nTo: Jane Roe <jane@roe.example>\r\nSubject: Ledger pages\r\nDate: Wed, 5 Mar 2031 10:00:00 -0500\r\nMessage-ID: <ledger-pages@vale.example>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n"
		. "--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nA " . SEARCH_CHECKS_SHARED . " would cover these pages.\r\n"
		. "--b\r\nContent-Type: application/pdf; name=\"rider.pdf\"\r\nContent-Disposition: attachment; filename=\"rider.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split( base64_encode( $search_shape_pdf( 0, 0, array( 'A rider to the ' . SEARCH_CHECKS_SHARED . '.' ) ) ) ) . "\r\n--b--\r\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- how mail carries a file.
	$kept = lexbunker_keep_message(
		$case,
		array(
			'raw'     => $raw,
			'sent'    => ( new DateTimeImmutable( '2031-03-05 10:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp(),
			'key'     => 'ledger-pages@vale.example',
			'partial' => false,
			'names'   => array(),
			'beside'  => array(),
		)
	);
	return is_wp_error( $kept ) ? $kept : $case;
} )();

/**
 * What a search of the second case answers.
 *
 * @param array $input The search, without the case.
 */
$search_shape = static fn ( array $input ) => wp_get_ability( 'lexbunker/search' )->execute( $input + array( 'case' => (string) $search_shape_made ) );

$check(
	'search-pages-through',
	'MCP tools',
	'A search says how many pages hold the words and in how many papers, and `offset` reaches every one of them once, whatever the `limit`',
	static function () use ( $search_shape_made, $search_shape ) {
		if ( is_wp_error( $search_shape_made ) ) {
			return $search_shape_made->get_error_message();
		}
		$first = $search_shape( array( 'query' => SEARCH_CHECKS_SHARED ) );
		if ( SEARCH_CHECKS_PAGES !== ( $first['total'] ?? null ) || SEARCH_CHECKS_PAPERS !== ( $first['total_papers'] ?? null ) || LEXBUNKER_SEARCH_LIMIT !== count( $first['passages'] ) || true !== $first['more'] ) {
			return 'The first answer counted ' . wp_json_encode( array_diff_key( $first, array_flip( array( 'titles', 'papers', 'passages' ) ) ) ) . ' and held ' . count( $first['passages'] ) . ' passages.';
		}
		foreach ( array( 7, LEXBUNKER_SEARCH_LIMIT, LEXBUNKER_SEARCH_MAX + 50 ) as $limit ) {
			$seen = array();
			$from = 0;
			do {
				$part = $search_shape(
					array(
						'query'  => SEARCH_CHECKS_SHARED,
						'limit'  => $limit,
						'offset' => $from,
					)
				);
				foreach ( $part['passages'] as $hit ) {
					$seen[] = "{$hit['paper']}:{$hit['page']}";
				}
				$from += count( $part['passages'] );
			} while ( $part['more'] && $part['passages'] );
			if ( SEARCH_CHECKS_PAGES !== count( $seen ) || SEARCH_CHECKS_PAGES !== count( array_unique( $seen ) ) || $part['limit'] > LEXBUNKER_SEARCH_MAX ) {
				return "Read {$limit} at a time, the search gave " . count( $seen ) . ' passages, ' . count( array_unique( $seen ) ) . ' of them different, of ' . SEARCH_CHECKS_PAGES . '.';
			}
		}
		return true;
	}
);

$check(
	'search-papers-listed',
	'MCP tools',
	'A search lists every paper that holds the words with how many of its pages do, and a long paper has no more than its share of the passages until every other paper has had its own',
	static function () use ( $search_shape_made, $search_shape ) {
		if ( is_wp_error( $search_shape_made ) ) {
			return $search_shape_made->get_error_message();
		}
		$found = $search_shape( array( 'query' => SEARCH_CHECKS_SHARED ) );
		$rows  = array_column( $found['papers'] ?? array(), null, 'cite' );
		$long  = $rows['NYSCEF Doc. No. 1'] ?? array();
		if ( SEARCH_CHECKS_PAPERS !== count( $rows ) || SEARCH_CHECKS_LONG !== ( $long['matches'] ?? 0 ) || 'papers' !== $long['kind'] || '2031-03-03' !== $long['filed'] || SEARCH_CHECKS_LONG !== $long['pages'] ) {
			return 'The papers listed were ' . wp_json_encode( array_map( static fn ( array $row ): array => array_intersect_key( $row, array_flip( array( 'cite', 'kind', 'filed', 'matches', 'pages' ) ) ), $found['papers'] ?? array() ) ) . '.';
		}
		$kinds = array_count_values( array_column( $found['papers'], 'kind' ) );
		$want  = array(
			'papers'      => array(
				'pages'  => SEARCH_CHECKS_PAGES - 2,
				'papers' => SEARCH_CHECKS_PAPERS - 2,
			),
			'mail'        => array(
				'pages'  => 1,
				'papers' => 1,
			),
			'attachments' => array(
				'pages'  => 1,
				'papers' => 1,
			),
		);
		if ( $want !== $found['by_kind'] || 1 !== ( $kinds['mail'] ?? 0 ) || 1 !== ( $kinds['attachments'] ?? 0 ) ) {
			return 'By kind the search counted ' . wp_json_encode( $found['by_kind'] ) . '.';
		}
		// Each paper's best pages first: the long paper's share and one page of each of the others, and only then the rest of the long paper.
		$share = LEXBUNKER_SEARCH_PER_PAPER + SEARCH_CHECKS_PAPERS - 1;
		$early = array_count_values( array_column( array_slice( $found['passages'], 0, $share ), 'paper' ) );
		$late  = array_unique( array_column( array_slice( $found['passages'], $share ), 'cite' ) );
		if ( SEARCH_CHECKS_PAPERS !== count( $early ) || LEXBUNKER_SEARCH_PER_PAPER !== max( $early ) || array_filter( $late, static fn ( string $cite ): bool => ! str_starts_with( $cite, 'NYSCEF Doc. No. 1 at ' ) ) ) {
			return 'The first ' . $share . ' passages were of ' . count( $early ) . ' papers, at most ' . max( $early ) . ' of one, and those after them cited ' . wp_json_encode( array_values( $late ) ) . '.';
		}
		$each = $search_shape(
			array(
				'query'        => SEARCH_CHECKS_SHARED,
				'per_paper'    => 1,
				'limit'        => SEARCH_CHECKS_PAPERS,
				'papers_limit' => 2,
			)
		);
		if ( SEARCH_CHECKS_PAPERS !== count( array_unique( array_column( $each['passages'], 'paper' ) ) ) || 2 !== count( $each['papers'] ) || SEARCH_CHECKS_PAPERS !== $each['total_papers'] ) {
			return 'With one passage a paper, the search gave passages of ' . count( array_unique( array_column( $each['passages'], 'paper' ) ) ) . ' papers and listed ' . count( $each['papers'] ) . '.';
		}
		$rest = $search_shape(
			array(
				'query'         => SEARCH_CHECKS_SHARED,
				'papers_limit'  => 100,
				'papers_offset' => 2,
			)
		);
		return SEARCH_CHECKS_PAPERS - 2 === count( $rest['papers'] ) && ! array_intersect( array_column( $each['papers'], 'cite' ), array_column( $rest['papers'], 'cite' ) ) ? true : 'The rest of the papers listed were ' . wp_json_encode( array_column( $rest['papers'], 'cite' ) ) . '.';
	}
);

$check(
	'search-kept-to',
	'MCP tools',
	'A search is kept to a kind of paper, to a span of days, or to one paper, of which it then gives every page that holds the words; a kind it does not know, a day it cannot read and a paper the case lacks are refused',
	static function () use ( $search_shape_made, $search_shape ) {
		if ( is_wp_error( $search_shape_made ) ) {
			return $search_shape_made->get_error_message();
		}
		$ask  = static fn ( array $input ) => $search_shape( $input + array( 'query' => SEARCH_CHECKS_SHARED ) );
		$told = static fn ( array $found ): array => array( $found['total'], $found['total_papers'], array_keys( $found['by_kind'] ), array_values( array_unique( array_column( $found['passages'], 'kind' ) ) ), $found['undated'] ?? null );
		$got  = array(
			'mail'        => $told( $ask( array( 'kind' => 'mail' ) ) ),
			'attachments' => $told( $ask( array( 'kind' => 'attachments' ) ) ),
			'papers'      => $told( $ask( array( 'kind' => 'papers' ) ) ),
			'two kinds'   => $told( $ask( array( 'kind' => 'mail, attachments' ) ) ),
			'days'        => $told(
				$ask(
					array(
						'from' => '2031-03-04',
						'to'   => '2031-03-05',
					)
				)
			),
			'since'       => $told(
				$ask(
					array(
						'from' => '2031-03-08',
						'kind' => 'papers',
					)
				)
			),
		);
		$want = array(
			'mail'        => array( 1, 1, array( 'mail' ), array( 'mail' ), null ),
			'attachments' => array( 1, 1, array( 'attachments' ), array( 'attachments' ), null ),
			'papers'      => array( SEARCH_CHECKS_PAGES - 2, SEARCH_CHECKS_PAPERS - 2, array( 'papers' ), array( 'papers' ), null ),
			'two kinds'   => array( 2, 2, array( 'mail', 'attachments' ), array( 'mail', 'attachments' ), null ),
			// Two short papers, the message and the PDF that came with it, which has the message's day; the file with no day is left out and counted.
			'days'        => array( 4, 4, LEXBUNKER_SEARCH_KINDS, array( 'papers', 'mail', 'attachments' ), 1 ),
			'since'       => array( 1, 1, array( 'papers' ), array( 'papers' ), 1 ),
		);
		foreach ( $want as $what => $value ) {
			sort( $got[ $what ][3] );
			sort( $value[3] );
			if ( $got[ $what ] !== $value ) {
				return "Kept to {$what}, the search told " . wp_json_encode( $got[ $what ] ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		$one = $ask(
			array(
				'number' => 1,
				'limit'  => LEXBUNKER_SEARCH_MAX,
			)
		);
		if ( range( 1, SEARCH_CHECKS_LONG ) !== array_column( $one['passages'], 'page' ) || 1 !== $one['total_papers'] || $one['more'] ) {
			return 'Inside the long paper the search gave the pages ' . wp_json_encode( array_column( $one['passages'], 'page' ) ) . '.';
		}
		$named = $ask( array( 'file' => 'notes.pdf' ) );
		if ( array( 'notes.pdf at 1' ) !== array_column( $named['passages'], 'cite' ) ) {
			return 'Inside the file with no number the search cited ' . wp_json_encode( array_column( $named['passages'], 'cite' ) ) . '.';
		}
		foreach ( array(
			'a kind it does not know' => array( 'kind' => 'filings' ),
			'a day it cannot read'    => array( 'from' => 'March 4' ),
			'a number the case lacks' => array( 'number' => 99 ),
			'a file the case lacks'   => array( 'file' => 'nowhere.pdf' ),
		) as $what => $input ) {
			if ( ! is_wp_error( $ask( $input ) ) ) {
				return "Asked for {$what}, the search answered all the same.";
			}
		}
		return true;
	}
);

$check(
	'search-word-forms',
	'MCP tools',
	'A word outside quotes is found in its other regular forms too, after the pages that hold it as typed and marked as the page has it; a word in quotes or typed with a capital is found only as written, and a word that only looks like a form of another does not find it',
	static function () use ( $search_shape_made, $search_shape ) {
		if ( is_wp_error( $search_shape_made ) ) {
			return $search_shape_made->get_error_message();
		}
		// What a search finds, in its order: the number of each paper and the words marked on its page.
		$found = static function ( string $query ) use ( $search_shape ): array {
			$answer = $search_shape( array( 'query' => $query ) );
			return array( array_map( static fn ( array $hit ): string => preg_replace( '/\D+(\d+) at 1$/', '$1', $hit['cite'] ) . ' ' . implode( '+', $hit['marks'] ), $answer['passages'] ), $answer['total_as_typed'] ?? null );
		};
		$want = array(
			'adjourned'           => array( array( '7 adjourned', '8 adjournment', '9 adjourns' ), 1 ),
			'"adjourned"'         => array( array( '7 adjourned' ), null ),
			'adjournment'         => array( array( '8 adjournment', '7 adjourned', '9 adjourns' ), 1 ),
			'hearing adjournment' => array( array( '7 hearing+adjourned' ), 0 ),
			'parties'             => array( array( '8 parties', '7 party' ), 1 ),
			'Parties'             => array( array( '8 parties' ), null ),
			// Every page of the folder's papers is stamped "FILED", which is not what was asked for.
			'filing'              => array( array( '8 filed' ), 0 ),
			// The judge is not the judgment, what was stated is no statement, and to have departed is no department; "noted" finds the note and not the paper that says "not".
			'judgment'            => array( array( '9 judgment' ), null ),
			'statement'           => array( array(), null ),
			'departments'         => array( array( '9 department' ), 0 ),
			'noted'               => array( array( 'notes.pdf at 1 note' ), 0 ),
		);
		foreach ( $want as $query => $value ) {
			if ( $found( $query ) !== $value ) {
				return "A search for {$query} found " . wp_json_encode( $found( $query ) ) . ', not ' . wp_json_encode( $value ) . '.';
			}
		}
		foreach ( array( 'judgment', 'statement', 'department', 'apartment', 'proceeding', 'during', 'hearing', 'need', 'used', 'this', 'Wells' ) as $word ) {
			if ( lexbunker_search_forms( $word ) ) {
				return "Other forms were looked for of \"{$word}\": " . implode( ', ', lexbunker_search_forms( $word ) ) . '.';
			}
		}
		$filed = lexbunker_search_forms( 'filed' );
		sort( $filed );
		return array( 'file', 'files', 'filing' ) === $filed ? true : 'The other forms of "filed" were ' . implode( ', ', $filed ) . '.';
	}
);

if ( ! is_wp_error( $search_shape_made ) && $search_shape_made ) {
	lexbunker_forget_case( $search_shape_made );
}
array_map( 'unlink', (array) glob( "{$search_shape_folder}/*.pdf" ) );
is_dir( $search_shape_folder ) && rmdir( $search_shape_folder );
