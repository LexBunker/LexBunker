<?php
/**
 * The exhibit lists of the Trial set: what each party's trial exhibit list
 * names, line by line, with the page it is on, and which paper of the case a
 * line may be.
 *
 * A list's words are read only for lines that begin as an exhibit does
 * ("Exhibit A - ...", "Defendant's Exhibit 2: ...", "Ex. C. ..."), or, in a
 * list that has none of those, "A. ..." and "1. ..." as a list is numbered.
 * A line that mentions an exhibit and begins no other way is counted and
 * cited as not read; it is never fitted to the nearest pattern. A scan is
 * read as the OCR gave it, with the page, so a letter or a date may be
 * misread. A wrapped description is read to the end of its line only.
 *
 * A line is tied to a paper in only three ways, in this order: a person said
 * which (`person`, kept, and outranking the rest); the line names a document
 * number (`named`); the line gives a day and says "order", and exactly one
 * order of the case was filed that day (`suggested`, not a tie until a
 * person confirms it). Otherwise it is tied to none, a normal answer: many
 * trial exhibits are handed up in court and never filed. A listed exhibit is
 * not a received one; nothing here reads what the court did with it.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_exhibit_routes' );

/** The meta key, on an exhibit list, of the ties a person made: exhibit label => document number. */
const LEXBUNKER_EXHIBIT_TIES_KEY = '_lexbunker_exhibit_ties';

/** Lines of an exhibit list the tool lists at most for each list. */
const LEXBUNKER_EXHIBIT_LIMIT = 200;

/** Lines of an exhibit list that could not be read the tool lists at most for each list. */
const LEXBUNKER_EXHIBIT_UNREAD_LIMIT = 20;

/** Characters of a line that could not be read the tool gives. */
const LEXBUNKER_EXHIBIT_UNREAD_CHARS = 80;

/**
 * The exhibits an exhibit list's pages name.
 *
 * @param array $pages The words of each page, first page first.
 * @return array{read: list<array{label: string, description: string, page: int}>, unread: list<array{page: int, text: string}>}
 */
function lexbunker_exhibit_lines( array $pages ): array {
	$labelled = array();
	$numbered = array();
	$unread   = array();
	foreach ( $pages as $at => $body ) {
		foreach ( (array) preg_split( '/\R/', $body ) as $line ) {
			$line = trim( (string) preg_replace( '/\s+/', ' ', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(?:[A-Z][A-Za-z\'’-]*\s+){0,2}?(?i:Exhibit|Ex\.?)\s+([A-Z]{1,2}|\d{1,3}[A-Z]?)\s*[-:–.)]\s*(\S.*)$/u', $line, $m ) ) {
				$labelled[] = array(
					'label'       => $m[1],
					'description' => $m[2],
					'page'        => $at + 1,
				);
			} elseif ( preg_match( '/^([A-Z]|\d{1,3})[.)]\s+(\S.{3,})$/u', $line, $m ) ) {
				$numbered[] = array(
					'label'       => $m[1],
					'description' => $m[2],
					'page'        => $at + 1,
				);
			} elseif ( preg_match( '/\bex(?:hibit|\.)/i', $line ) && ! preg_match( '/\bexhibit\s+list\b/i', $line ) ) {
				$unread[] = array(
					'page' => $at + 1,
					'text' => mb_substr( $line, 0, LEXBUNKER_EXHIBIT_UNREAD_CHARS ),
				);
			}
		}
	}
	return array(
		'read'   => array() !== $labelled ? $labelled : $numbered,
		'unread' => $unread,
	);
}

/**
 * What a person's tie of an exhibit is kept under: the line's page, label and a digest of its words, so a tie
 * is of that line and not of every line with its label, and a list read again with other words on that line
 * does not carry the tie to them.
 *
 * @param array $line The line: `label`, `description` and `page`.
 * @return string
 */
function lexbunker_exhibit_id( array $line ): string {
	return $line['page'] . ':' . $line['label'] . ':' . substr( md5( $line['description'] ), 0, 8 );
}

/**
 * The one day a description gives, as yyyy-mm-dd, or '' when it gives none or more than one.
 *
 * @param string $text The description.
 * @return string
 */
function lexbunker_exhibit_day( string $text ): string {
	$days   = array();
	$months = 'January|February|March|April|May|June|July|August|September|October|November|December';
	if ( preg_match_all( '/\b(' . $months . ')\s+(\d{1,2}),?\s+(\d{4})\b/i', $text, $found, PREG_SET_ORDER ) ) {
		foreach ( $found as $m ) {
			$day = date_create_immutable( "{$m[1]} {$m[2]} {$m[3]}", new DateTimeZone( 'UTC' ) );
			if ( $day ) {
				$days[] = $day->format( 'Y-m-d' );
			}
		}
	}
	if ( preg_match_all( '/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $found, PREG_SET_ORDER ) ) {
		foreach ( $found as $m ) {
			$days[] = $m[0];
		}
	}
	if ( preg_match_all( '/\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/', $text, $found, PREG_SET_ORDER ) ) {
		foreach ( $found as $m ) {
			$days[] = sprintf( '%04d-%02d-%02d', $m[3], $m[1], $m[2] );
		}
	}
	$days = array_unique( $days );
	return 1 === count( $days ) ? (string) reset( $days ) : '';
}

/**
 * Which paper an exhibit line is tied to, if any.
 *
 * @param array<string, int|string> $said    What a person tied, by lexbunker_exhibit_id().
 * @param array                     $line    The line: `label` and `description`.
 * @param array<string, array>      $numbers The case's numbered papers, as lexbunker_trial_entries() gives them, by number.
 * @return array{status: string, number: int|string|null}
 */
function lexbunker_exhibit_tie( array $said, array $line, array $numbers ): array {
	$id = lexbunker_exhibit_id( $line );
	if ( isset( $said[ $id ] ) && isset( $numbers[ (string) $said[ $id ] ] ) ) {
		return array(
			'status' => 'person',
			'number' => $said[ $id ],
		);
	}
	if ( preg_match( '/\b(?:NYSCEF\s+)?Doc(?:ument|\.)?\s*(?:No\.?|#)\s*(\d+)\b/i', $line['description'], $m ) && isset( $numbers[ $m[1] ] ) ) {
		return array(
			'status' => 'named',
			'number' => (int) $m[1],
		);
	}
	$day = lexbunker_exhibit_day( $line['description'] );
	if ( '' !== $day && preg_match( '/\b(?:order|decision|judgment)\b/i', $line['description'] ) ) {
		$fits = array_values( array_filter( $numbers, static fn ( array $entry ): bool => 'order' === $entry['kind'] && $entry['day'] === $day ) );
		if ( 1 === count( $fits ) ) {
			return array(
				'status' => 'suggested',
				'number' => $fits[0]['number'],
			);
		}
	}
	return array(
		'status' => 'none',
		'number' => null,
	);
}

/**
 * The exhibit lists of a case's Trial set: each party's newest told from the older ones, each with its lines.
 *
 * @param array $case    The case, as lexbunker_case_row() gives it.
 * @param array $entries Its papers, as lexbunker_trial_entries() gives them.
 * @return list<array>
 */
function lexbunker_exhibit_lists( array $case, array $entries ): array {
	$numbers = array();
	foreach ( $entries as $entry ) {
		if ( null !== $entry['number'] ) {
			$numbers[ (string) $entry['number'] ] = $entry;
		}
	}
	$lists = array_values( array_filter( $entries, static fn ( array $entry ): bool => 'trial-exhibit-list' === $entry['kind'] && true === $entry['trial'][0] ) );
	// Each party's newest list by filing day: a list with no day is not compared, nor is one on the same day as another.
	$days = array();
	foreach ( $lists as $at => $list ) {
		$party = lexbunker_trial_party( $list );
		// A list whose party is not known is nobody's: it never supersedes another, nor is superseded.
		if ( 'filer' === $party['from'] && '' === $party['label'] ) {
			continue;
		}
		$days[ $party['key'] ][ $list['day'] ][] = $at;
	}
	$standing = array();
	foreach ( $days as $by_day ) {
		unset( $by_day[''] );
		krsort( $by_day );
		$newest = (array) array_shift( $by_day );
		foreach ( $newest as $at ) {
			$standing[ $at ] = 1 === count( $newest ) ? 'latest' : 'same_day';
		}
		foreach ( $by_day as $older ) {
			foreach ( $older as $at ) {
				$standing[ $at ] = 'superseded';
			}
		}
	}
	$out = array();
	foreach ( $lists as $at => $list ) {
		$party = lexbunker_trial_party( $list );
		$row   = lexbunker_order_row( $case, $list ) + array(
			'party'      => $party['label'],
			'party_from' => $party['from'],
			'status'     => $standing[ $at ] ?? 'not_compared',
		);
		$said  = $list['paper'] ? array_filter( (array) get_post_meta( $list['paper']['id'], LEXBUNKER_EXHIBIT_TIES_KEY, true ) ) : array();
		$pages = $list['paper'] ? array_filter( lexbunker_page_bodies( $list['paper']['id'] ), static fn ( string $body ): bool => '' !== trim( $body ) ) : array();
		if ( ! $pages ) {
			$out[] = $row + array(
				'exhibits'     => array(),
				'unread'       => array(),
				'unread_total' => 0,
				'say'          => $list['paper'] ? 'No words have been read from its pages yet, so its exhibits are not listed. A scan is read by OCR from the screen.' : 'The list is not in the case\'s folder, so its exhibits are not listed.',
			);
			continue;
		}
		$found    = lexbunker_exhibit_lines( $pages );
		$exhibits = array();
		foreach ( $found['read'] as $line ) {
			$tie        = lexbunker_exhibit_tie( $said, $line, $numbers );
			$exhibits[] = array(
				'label'       => $line['label'],
				'description' => $line['description'],
				'page'        => $line['page'],
				'tie_id'      => lexbunker_exhibit_id( $line ),
				'cite'        => lexbunker_tool_cite_of( $case, $list['paper'], $line['page'] ),
				'tie'         => $tie['status'],
				'tied_to'     => null === $tie['number'] ? null : lexbunker_cite( $case['court'], $tie['number'] ),
			);
		}
		$out[] = $row + array(
			'exhibits'     => array_slice( $exhibits, 0, LEXBUNKER_EXHIBIT_LIMIT ),
			'unread'       => array_slice( $found['unread'], 0, LEXBUNKER_EXHIBIT_UNREAD_LIMIT ),
			'unread_total' => count( $found['unread'] ),
			'say'          => count( $exhibits ) > LEXBUNKER_EXHIBIT_LIMIT ? 'It names more exhibits than are listed here.' : ( $exhibits ? '' : 'No line of its pages begins as an exhibit does, so none is listed. Read its pages to see what it names.' ),
		);
	}
	return $out;
}

/**
 * Keeps which paper a person says an exhibit line is, or clears it.
 *
 * @param int        $paper_id The exhibit list.
 * @param string     $exhibit  The line's `tie_id`, as lexbunker_exhibit_lists() gives it. A tie whose line has since changed can still be cleared by it.
 * @param int|string $number   The paper's document number, or 0 to clear the tie.
 * @return array<string, int|string>|WP_Error The ties kept for the list.
 */
function lexbunker_set_exhibit_tie( int $paper_id, string $exhibit, int|string $number ) {
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) ) {
		return new WP_Error( 'lexbunker_no_paper', __( 'That paper is not in this case\'s folder.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$paper = lexbunker_paper_row( $paper_id );
	if ( 'trial-exhibit-list' !== $paper['paper_kind'] ) {
		return new WP_Error( 'lexbunker_not_exhibit_list', __( 'Only a trial exhibit list has exhibits to tie to papers.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$ties = array_filter( (array) get_post_meta( $paper_id, LEXBUNKER_EXHIBIT_TIES_KEY, true ) );
	if ( in_array( (string) $number, array( '0', '' ), true ) ) {
		unset( $ties[ $exhibit ] );
	} else {
		$ids = array_map( 'lexbunker_exhibit_id', lexbunker_exhibit_lines( lexbunker_page_bodies( $paper_id ) )['read'] );
		if ( ! in_array( $exhibit, $ids, true ) ) {
			return new WP_Error( 'lexbunker_no_exhibit', __( 'That exhibit is not on this list.', 'lexbunker' ), array( 'status' => 404 ) );
		}
		$case = wp_get_object_terms( $paper_id, LEXBUNKER_CASE, array( 'fields' => 'ids' ) );
		$held = $case ? lexbunker_papers( (int) $case[0] ) : array();
		if ( ! in_array( (string) $number, array_map( 'strval', array_column( $held, 'number' ) ), true ) ) {
			return new WP_Error( 'lexbunker_no_such_paper', __( 'No paper with that number is in this case\'s folder.', 'lexbunker' ), array( 'status' => 404 ) );
		}
		$ties[ $exhibit ] = $number;
	}
	$ties ? update_post_meta( $paper_id, LEXBUNKER_EXHIBIT_TIES_KEY, $ties ) : delete_post_meta( $paper_id, LEXBUNKER_EXHIBIT_TIES_KEY );
	return $ties;
}

/**
 * Who may tie an exhibit to a paper: a person, as for setting a paper's kind (lexbunker_in_person()).
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_tie_exhibit( $request = null ) {
	return lexbunker_in_person( $request, new WP_Error( 'lexbunker_exhibit_in_person', __( 'Only a person signed in to this site in a browser can tie an exhibit to a paper. An application password may not.', 'lexbunker' ), array( 'status' => 403 ) ) );
}

/**
 * Keeps which paper a person says an exhibit is (lexbunker_set_exhibit_tie()).
 *
 * @param WP_REST_Request $request The request, with the list's `id`, the exhibit's `exhibit` and the paper's `number`.
 * @return array{ties: array}|WP_Error
 */
function lexbunker_route_tie_exhibit( WP_REST_Request $request ) {
	$ties = lexbunker_set_exhibit_tie( (int) $request['id'], (string) $request['exhibit'], $request['number'] );
	return is_wp_error( $ties ) ? $ties : array( 'ties' => $ties );
}

/** Registers the route the screen ties an exhibit to a paper by. */
function lexbunker_register_exhibit_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/exhibit-tie',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_tie_exhibit',
			'callback'            => 'lexbunker_route_tie_exhibit',
			'args'                => array(
				'id'      => array(
					'type'        => 'integer',
					'description' => 'The exhibit list, by paper id.',
				),
				'exhibit' => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'The exhibit line, by the `tie_id` the Trial set gives it.',
				),
				'number'  => array(
					'required'    => true,
					'description' => 'The document number of the paper the exhibit is, or 0 to clear the tie. A person\'s word outranks a number the line names.',
				),
			),
		)
	);
}
