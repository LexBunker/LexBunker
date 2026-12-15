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
