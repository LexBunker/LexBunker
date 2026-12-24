<?php
/**
 * What a paper is: its kind, from a short fixed list, and where the kind
 * came from.
 *
 * A kind is read only from what the court gave: the document type on the
 * court's Document List (includes/list.php), or, for a number the list has
 * no entry for, the type in the name the court's system gave the download.
 * No paper's words are read to decide one, with the one exception that was
 * here before kinds were: a court reporter's transcript is told by its
 * pages (lexbunker_is_transcript()). A type the table does not hold has no
 * kind, which is an answer and not a gap to fill by guessing. A person can
 * say what a paper is, and their word is kept and outranks the rest.
 *
 * The court's kind is worked out each time a paper is listed and is never
 * kept, so it cannot outlive the list or the name it was read from. Only a
 * person's choice is kept, under `_lexbunker_kind_set`.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * The kinds, and the NYSCEF document types each is read from. A type is
 * matched as the first whole words of a paper's type once both are read by
 * lexbunker_type_plain(), and the longest type that fits decides, so "ORDER
 * TO SHOW CAUSE" is not an "ORDER". `marks` are words that, found anywhere
 * in a type that began as this kind, make it another kind, or with '' none.
 *
 * An affidavit "IN OPPOSITION TO ORDER TO SHOW CAUSE" is none of these: it
 * does not begin with the order's words.
 */
const LEXBUNKER_KINDS = array(
	'order'                        => array(
		'types' => array( 'ORDER', 'DECISION', 'JUDGMENT' ),
		'marks' => array(
			'ORDER TO SHOW CAUSE' => '',
			'REQUEST'             => '',
			'PROPOSED'            => 'proposed-order',
		),
	),
	'proposed-order'               => array(
		'types' => array( 'ORDER ( PROPOSED )' ),
	),
	'order-to-show-cause'          => array(
		'types' => array( 'ORDER TO SHOW CAUSE' ),
		'marks' => array( 'PROPOSED' => 'proposed-order-to-show-cause' ),
	),
	'proposed-order-to-show-cause' => array(
		'types' => array( 'ORDER TO SHOW CAUSE ( PROPOSED )' ),
	),
	'notice-of-entry'              => array(
		'types' => array( 'NOTICE OF ENTRY' ),
	),
	'service'                      => array(
		'types' => array( 'AFFIDAVIT OF SERVICE', 'AFFIRMATION OF SERVICE', 'AFFIRMATION/AFFIDAVIT OF SERVICE' ),
	),
	'net-worth'                    => array(
		'types' => array( 'STATEMENT OF NET WORTH' ),
	),
	'trial-exhibit-list'           => array(
		'types' => array( 'TRIAL - EXHIBIT LIST' ),
	),
	'trial-witness-list'           => array(
		'types' => array( 'TRIAL - WITNESS LIST' ),
	),
	'trial-stipulated-facts'       => array(
		'types' => array( 'TRIAL - STIPULATED FACTS' ),
	),
	'trial-minutes'                => array(
		'types' => array( 'TRIAL/HEARING MINUTES' ),
	),
	'transcript'                   => array(
		'types' => array( 'TRANSCRIPT OF PROCEEDINGS' ),
	),
);

/** What a person's choice is kept as when they say a paper is none of the kinds. */
const LEXBUNKER_KIND_NONE = 'none';

/** Where a kind came from: a person's choice, the court's Document List, the name of the court's download, or the paper's pages (a transcript's alone). */
const LEXBUNKER_KIND_SOURCES = array( 'person', 'list', 'name', 'pages' );

/** The meta key a person's choice of kind is kept under. */
const LEXBUNKER_KIND_SET_KEY = '_lexbunker_kind_set';

/** How long NYSCEF lets the type in a download's name run before it cuts it: "TRANSCRIPT_OF_PROCE", "TRIAL___HEARING_MIN". A type this long in a name may be the beginning of a longer one. */
const LEXBUNKER_NAME_TYPE_CUT = 19;

/** The fewest characters a cut-off type in a name must have, read plainly, to be taken for the beginning of a type in the table. */
const LEXBUNKER_NAME_TYPE_MIN = 12;

/** Everything in a type that is not a letter or a digit. */
const LEXBUNKER_TYPE_NOT_WORDS = '/[^A-Z0-9]+/';

/**
 * The kinds' names as a person reads them, in the table's order.
 *
 * @return array<string, string>
 */
function lexbunker_kind_labels(): array {
	return array(
		'order'                        => __( 'Order', 'lexbunker' ),
		'proposed-order'               => __( 'Proposed order', 'lexbunker' ),
		'order-to-show-cause'          => __( 'Order to show cause', 'lexbunker' ),
		'proposed-order-to-show-cause' => __( 'Proposed order to show cause', 'lexbunker' ),
		'notice-of-entry'              => __( 'Notice of entry', 'lexbunker' ),
		'service'                      => __( 'Proof of service', 'lexbunker' ),
		'net-worth'                    => __( 'Statement of net worth', 'lexbunker' ),
		'trial-exhibit-list'           => __( 'Trial exhibit list', 'lexbunker' ),
		'trial-witness-list'           => __( 'Trial witness list', 'lexbunker' ),
		'trial-stipulated-facts'       => __( 'Trial stipulated facts', 'lexbunker' ),
		'trial-minutes'                => __( 'Trial minutes', 'lexbunker' ),
		'transcript'                   => __( 'Transcript', 'lexbunker' ),
	);
}

/**
 * A court's type read plainly, so that two spellings of one type are the
 * same words: in capitals, with every run of spaces and punctuation one
 * space. "ORDER ( PROPOSED )", "ORDER (PROPOSED)" and the download name's
 * "ORDER PROPOSED" all read "ORDER PROPOSED".
 *
 * @param string $type The type, as the court's list or the download's name gives it.
 */
function lexbunker_type_plain( string $type ): string {
	return trim( (string) preg_replace( LEXBUNKER_TYPE_NOT_WORDS, ' ', strtoupper( $type ) ) );
}

/**
 * Whether a court's type begins with one of the given types, as whole words
 * read plainly (lexbunker_type_plain()): "NOTICE OF ENTRY" begins "NOTICE OF
 * ENTRY (AMENDED)" and not "NOTICE OF ENTRYWAY".
 *
 * @param string   $title The type, as the court's list or the download's name gives it.
 * @param string[] $types The types.
 */
function lexbunker_type_begins( string $title, array $types ): bool {
	$title = lexbunker_type_plain( $title ) . ' ';
	foreach ( $types as $type ) {
		if ( str_starts_with( $title, lexbunker_type_plain( $type ) . ' ' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The kind a court's type gives, or '' for a type the table does not hold:
 * the kind of the longest type in LEXBUNKER_KINDS that begins it, unless
 * one of that kind's marks is in it.
 *
 * @param string $type The type, as the court's list or the download's name gives it.
 */
function lexbunker_type_kind( string $type ): string {
	$plain = lexbunker_type_plain( $type );
	$found = '';
	$most  = 0;
	foreach ( LEXBUNKER_KINDS as $kind => $says ) {
		foreach ( $says['types'] as $begins ) {
			$length = strlen( lexbunker_type_plain( $begins ) );
			if ( $length > $most && lexbunker_type_begins( $plain, array( $begins ) ) ) {
				$found = $kind;
				$most  = $length;
			}
		}
	}
	foreach ( LEXBUNKER_KINDS[ $found ]['marks'] ?? array() as $mark => $kind ) {
		if ( str_contains( $plain, $mark ) ) {
			return $kind;
		}
	}
	return $found;
}

/**
 * The kind the type in a download's name gives, or '' when the name cannot
 * say. NYSCEF cuts a long type short in a name, so a name says less than
 * the list does:
 *
 * A type the table holds in full is that kind, unless the name's type is as
 * long as NYSCEF lets one run and is also the beginning of a longer type of
 * another kind: "ORDER_TO_SHOW_CAUSE" may be the signed order or the cut
 * name of a proposed one, so it is neither.
 *
 * A type cut off inside a type of the table is that type's kind only when
 * it is at least LEXBUNKER_NAME_TYPE_MIN characters, has reached the type's
 * last word, and is the beginning of types of one kind alone.
 *
 * @param string $title  The type as the name gives it, underscores read as spaces.
 * @param int    $length How many characters the type has in the name itself.
 */
function lexbunker_name_kind( string $title, int $length ): string {
	$plain  = lexbunker_type_plain( $title );
	$whole  = lexbunker_type_kind( $plain );
	$longer = array();
	foreach ( LEXBUNKER_KINDS as $kind => $says ) {
		foreach ( $says['types'] as $type ) {
			$type = lexbunker_type_plain( $type );
			if ( $type !== $plain && str_starts_with( $type, $plain ) ) {
				// What the name has reached of the type: every word before its last, and into that one.
				$longer[ $kind ] = ( $longer[ $kind ] ?? false ) || strlen( $plain ) > (int) strrpos( $type, ' ' ) + 1;
			}
		}
	}
	unset( $longer[ $whole ] );
	if ( '' !== $whole ) {
		return $length >= LEXBUNKER_NAME_TYPE_CUT && $longer ? '' : $whole;
	}
	if ( strlen( $plain ) < LEXBUNKER_NAME_TYPE_MIN || 1 !== count( $longer ) ) {
		return '';
	}
	return current( $longer ) ? (string) key( $longer ) : '';
}
