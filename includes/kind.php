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

add_action( 'rest_api_init', 'lexbunker_register_kind_routes' );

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

/** What is said, in place of a kind, to drop a person's choice and go back to what the court's list or the download's name gives. */
const LEXBUNKER_KIND_COURT = 'court';

/** Where a kind came from: a person's choice, the court's Document List, the name of the court's download, or the paper's pages (a transcript's alone). */
const LEXBUNKER_KIND_SOURCES = array( 'person', 'list', 'name', 'pages' );

/** Each source of a kind as it is said after the kind, in a tool's answer or at the command line. */
const LEXBUNKER_KIND_SOURCE_SAYS = array(
	'person' => 'set by a person',
	'list'   => 'from the court\'s Document List',
	'name'   => 'from the name of the court\'s download',
	'pages'  => 'told by its pages',
);

/** The meta key a person's choice of kind is kept under. */
const LEXBUNKER_KIND_SET_KEY = '_lexbunker_kind_set';

/** How long NYSCEF lets the type in a download's name run before it cuts it, as confirmed on real download names: "TRANSCRIPT_OF_PROCE", "TRIAL___HEARING_MIN", "POST_TRIAL_MEMORAND". A type exactly this long in a name may be the beginning of a longer one. */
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
 *
 * @return string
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
 *
 * @return bool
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
 * The kind a court's type begins as, before its marks are looked for, and
 * the type of the table that says so: the longest type in LEXBUNKER_KINDS
 * that begins it as whole words.
 *
 * @param string $type The type, as the court's list or the download's name gives it.
 * @return array{0: string, 1: string} The kind and the table's type, read plainly; two empty strings for a type the table does not hold.
 */
function lexbunker_type_begun( string $type ): array {
	$plain = lexbunker_type_plain( $type );
	$found = array( '', '' );
	foreach ( LEXBUNKER_KINDS as $kind => $says ) {
		foreach ( $says['types'] as $begins ) {
			$begins = lexbunker_type_plain( $begins );
			if ( strlen( $begins ) > strlen( $found[1] ) && lexbunker_type_begins( $plain, array( $begins ) ) ) {
				$found = array( $kind, $begins );
			}
		}
	}
	return $found;
}

/**
 * The kind a court's type gives, or '' for a type the table does not hold:
 * the kind of the longest type in LEXBUNKER_KINDS that begins it, unless
 * one of that kind's marks is in it. The answer rests on the type and the
 * fixed table alone, so each type is worked out once a request: a case's
 * papers come under far fewer types than there are papers.
 *
 * @param string $type The type, as the court's list or the download's name gives it.
 *
 * @return string
 */
function lexbunker_type_kind( string $type ): string {
	static $known = array();
	if ( isset( $known[ $type ] ) ) {
		return $known[ $type ];
	}
	$plain          = lexbunker_type_plain( $type );
	list( $found, ) = lexbunker_type_begun( $plain );
	foreach ( LEXBUNKER_KINDS[ $found ]['marks'] ?? array() as $mark => $kind ) {
		if ( str_contains( $plain, $mark ) ) {
			$found = $kind;
			break;
		}
	}
	$known[ $type ] = $found;
	return $found;
}

/**
 * Whether words after a type of the table could make it another kind, or no
 * kind, as the table itself has it: the type's kind has marks, or a longer
 * type of another kind begins with it as whole words. "ORDER" could go on
 * as "ORDER ( PROPOSED )" or "ORDER TO SHOW CAUSE", and "ORDER TO SHOW
 * CAUSE" as "ORDER TO SHOW CAUSE ( PROPOSED )"; "NOTICE OF ENTRY" could go
 * on as nothing else.
 *
 * @param string $kind  The kind the type begins as.
 * @param string $begun The table's type, as lexbunker_type_begun() gives it.
 *
 * @return bool
 */
function lexbunker_type_could_go_on( string $kind, string $begun ): bool {
	if ( ! empty( LEXBUNKER_KINDS[ $kind ]['marks'] ) ) {
		return true;
	}
	foreach ( LEXBUNKER_KINDS as $other => $says ) {
		foreach ( $other === $kind ? array() : $says['types'] as $type ) {
			if ( lexbunker_type_plain( $type ) !== $begun && lexbunker_type_begins( $type, array( $begun ) ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The kind the type in a download's name gives, or '' when the name cannot
 * say. NYSCEF cuts a long type short in a name, so a name says less than
 * the list does:
 *
 * A type the table holds in full is that kind, unless the name's type is
 * exactly as long as NYSCEF lets one run and what it begins as could go on
 * as another kind (lexbunker_type_could_go_on()): "ORDER_TO_SHOW_CAUSE" is
 * the name of the signed order and of the proposed one alike, and
 * "ORDER___PRELIMINARY" may have lost a "( PROPOSED )", so each is no kind.
 * A shorter name is whole and is read as the list's type would be.
 *
 * A type cut off inside a type of the table is that type's kind only when
 * it is at least LEXBUNKER_NAME_TYPE_MIN characters, has reached the type's
 * last word, and is the beginning of types of one kind alone.
 *
 * This is stricter than lexbunker_type_kind(), which lexbunker_is_order(),
 * the last order in case-status and the orders tool ask of a paper's title:
 * for a name that fills the cut they can say "order" where this says
 * nothing.
 *
 * @param string $title  The type as the name gives it, underscores read as spaces.
 * @param int    $length How many characters the type has in the name itself.
 *
 * @return string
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
	list( $kind, $begun ) = lexbunker_type_begun( $plain );
	if ( '' !== $kind ) {
		return LEXBUNKER_NAME_TYPE_CUT === $length && lexbunker_type_could_go_on( $kind, $begun ) ? '' : $whole;
	}
	if ( strlen( $plain ) < LEXBUNKER_NAME_TYPE_MIN || 1 !== count( $longer ) ) {
		return '';
	}
	return current( $longer ) ? (string) key( $longer ) : '';
}

/**
 * What a case gives its papers' kinds, fetched once for all of them: its
 * `court`, the court's Document List as `listed`, and the `defendant` its
 * downloads' names are read with. A federal case has no list of NYSCEF
 * types, so none is fetched for it.
 *
 * @param int            $case_id The case.
 * @param list<int>|null $ids     Every paper of the case, when the caller holds them with their meta already fetched (lexbunker_court_list()).
 * @return array{court: string, listed: array, defendant: string}
 */
function lexbunker_kind_given( int $case_id, ?array $ids = null ): array {
	$court = (string) get_term_meta( $case_id, 'court', true );
	return array(
		'court'     => $court,
		'listed'    => 'nyscef' === $court ? lexbunker_court_list( $case_id, $ids ) : array(),
		'defendant' => lexbunker_case_defendant( $case_id ),
	);
}

/**
 * A paper's kind and where it came from, the first of these that says:
 *
 * `person`, what a person set at the screen or the command line, which may
 * be no kind at all; `list`, the type the court's Document List gives the
 * paper's number, when the list has an entry for it, even one that names no
 * kind; `name`, the type in the name of the court's download, only for a
 * number the list has no entry for (lexbunker_name_kind()); and `pages`, a
 * transcript told by its pages. The list and the name are read only in a
 * New York case, and for a whole document number. A mail message, and a PDF
 * that came with one, has no kind.
 *
 * Nothing here is kept but the person's choice, so a list replaced or
 * removed changes the answer the next time it is asked.
 *
 * lexbunker_is_order(), the last order in case-status and the orders tool
 * do not ask this: they ask a paper's type (lexbunker_type_kind()), so they
 * can call a paper an order whose cut-off name gives it no kind here, and a
 * person's choice does not move them.
 *
 * @param int   $id     The paper.
 * @param array $paper  What lexbunker_paper_row() has of it: `number`, `file`, `kind`, `mail` and `mail_of`.
 * @param array $given  What its case gives, as lexbunker_kind_given() does.
 * @return array{0: string, 1: string} The kind, '' for none, and its source, '' when nothing said.
 */
function lexbunker_paper_kind( int $id, array $paper, array $given ): array {
	if ( $paper['mail'] || $paper['mail_of'] ) {
		return array( '', '' );
	}
	$set = (string) get_post_meta( $id, LEXBUNKER_KIND_SET_KEY, true );
	if ( LEXBUNKER_KIND_NONE === $set || isset( LEXBUNKER_KINDS[ $set ] ) ) {
		return array( LEXBUNKER_KIND_NONE === $set ? '' : $set, 'person' );
	}
	if ( 'nyscef' === $given['court'] && is_int( $paper['number'] ) ) {
		$row = $given['listed'][ $paper['number'] ] ?? null;
		if ( $row ) {
			$kind = lexbunker_type_kind( (string) ( $row['title'] ?? '' ) );
		} else {
			$said = lexbunker_read_name( $paper['file'], $given['defendant'] );
			$kind = $said && 'nyscef' === $said['court'] ? lexbunker_name_kind( $said['title'], $said['type_length'] ) : '';
		}
		if ( '' !== $kind ) {
			return array( $kind, $row ? 'list' : 'name' );
		}
	}
	return LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'] ? array( LEXBUNKER_KIND_TRANSCRIPT, 'pages' ) : array( '', '' );
}

/**
 * The kinds a filter names, or an error that lists the kinds there are: a
 * kind nothing has would otherwise be an empty answer that means nothing.
 *
 * @param mixed  $said  One kind, several with commas between them, or a list of them; '' for no filter.
 * @param string $named What the filter is called where it was given, for the error to name.
 * @return list<string>|WP_Error The kinds, none when no filter was given.
 */
function lexbunker_kinds_asked( $said, string $named = 'paper_kind' ) {
	$kinds = array_values( array_unique( array_filter( array_map( 'trim', is_array( $said ) ? array_map( 'strval', $said ) : explode( ',', (string) $said ) ), 'strlen' ) ) );
	$wrong = array_diff( $kinds, array_keys( LEXBUNKER_KINDS ) );
	if ( $wrong ) {
		return new WP_Error( 'lexbunker_no_such_kind', sprintf( '%s is one or more of %s, with commas between them. "%s" is not a kind, so an empty answer would mean nothing.', $named, implode( ', ', array_keys( LEXBUNKER_KINDS ) ), implode( ', ', $wrong ) ), array( 'status' => 400 ) );
	}
	return $kinds;
}

/**
 * Those of a case's papers that are of the kinds asked for; all of them
 * when none was asked for.
 *
 * @param array[]  $papers The papers, each as lexbunker_paper_row() gives it.
 * @param string[] $kinds  The kinds, as lexbunker_kinds_asked() gives them.
 * @return array[] The papers, keys kept.
 */
function lexbunker_of_kinds( array $papers, array $kinds ): array {
	return $kinds ? array_filter( $papers, static fn ( array $paper ): bool => in_array( $paper['paper_kind'], $kinds, true ) ) : $papers;
}

/**
 * What a tool's `paper_kind` filter says of itself, the kinds listed.
 *
 * @return string
 */
function lexbunker_kind_filter_says(): string {
	return 'Only papers of this kind: one or more of `' . implode( '`, `', array_keys( LEXBUNKER_KINDS ) ) . '`, with commas between them. A kind is read from the document type the court\'s Document List gives the paper, or, for a number the list has no entry for, from the name of the court\'s download; a `transcript` is also told by its pages; and a person at the screen can say what a paper is, which outranks the rest. No paper\'s words are read to decide one except a transcript\'s. A paper whose type is none of these has no kind, which is not a mistake, and is left out, as is every mail message. In a federal case only a transcript, or a paper a person set, has a kind. A paper that has a kind says so in `paper_kind`, with `kind_source`: `person`, `list`, `name` or `pages`.';
}

/**
 * Keeps what a person says a paper is, or drops what they said. Their word
 * is kept under LEXBUNKER_KIND_SET_KEY and nothing else writes that key, so
 * reading the folder again or a new Document List leaves it as it is.
 *
 * @param int    $paper_id The paper.
 * @param string $kind     One of LEXBUNKER_KINDS; LEXBUNKER_KIND_NONE for a paper that is none of them; or LEXBUNKER_KIND_COURT to drop the choice.
 * @return array|WP_Error The paper, as lexbunker_paper_row() gives it.
 */
function lexbunker_set_paper_kind( int $paper_id, string $kind ) {
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) ) {
		return new WP_Error( 'lexbunker_no_paper', __( 'That paper is no longer in the record. Reload the page to see the case as it is now.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( LEXBUNKER_KIND_MAIL === (string) get_post_meta( $paper_id, '_lexbunker_kind', true ) || (int) get_post_meta( $paper_id, '_lexbunker_mail_of', true ) ) {
		return new WP_Error( 'lexbunker_kind_not_for_mail', __( 'A mail message, or a PDF that came with one, has no kind.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	if ( LEXBUNKER_KIND_COURT === $kind ) {
		delete_post_meta( $paper_id, LEXBUNKER_KIND_SET_KEY );
	} elseif ( LEXBUNKER_KIND_NONE === $kind || isset( LEXBUNKER_KINDS[ $kind ] ) ) {
		update_post_meta( $paper_id, LEXBUNKER_KIND_SET_KEY, $kind );
	} else {
		/* translators: 1: the kinds there are, with commas between them. 2: what was given. */
		return new WP_Error( 'lexbunker_no_such_kind', sprintf( __( 'A kind is one of %1$s, or "none", or "court" to go back to what the court gives. "%2$s" is none of them.', 'lexbunker' ), implode( ', ', array_keys( LEXBUNKER_KINDS ) ), $kind ), array( 'status' => 400 ) );
	}
	return lexbunker_paper_row( $paper_id );
}

/**
 * Who may say what a paper is: someone who may change the record
 * (lexbunker_can_write()), in person, which is signed in to this site in a
 * browser on a request the screen signed. An application password is what
 * an agent has, and an agent's tools only read.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_set_kind( $request = null ) {
	return lexbunker_in_person( $request, new WP_Error( 'lexbunker_kind_in_person', __( 'What a paper is can be set only by a person signed in to this site in a browser. An application password may not set it.', 'lexbunker' ), array( 'status' => 403 ) ) );
}

/**
 * Whether a request that writes to a paper's record comes from a person:
 * someone who may change the record (lexbunker_can_write()), signed in to
 * this site in a browser, on a request the screen signed. An application
 * password is what an agent has, and an agent's tools only read.
 *
 * @param WP_REST_Request|null $request The request.
 * @param WP_Error             $refusal What to answer a request that may write but did not come from a person.
 * @return bool|WP_Error
 */
function lexbunker_in_person( $request, WP_Error $refusal ) {
	if ( ! lexbunker_can_write() ) {
		return false;
	}
	$mark = $request instanceof WP_REST_Request ? (string) $request->get_header( 'x_wp_nonce' ) : '';
	return null !== rest_get_authenticated_app_password() || ! wp_verify_nonce( $mark, 'wp_rest' ) ? $refusal : true;
}

/** Registers the route the screen sets a paper's kind by. */
function lexbunker_register_kind_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/kind',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_set_kind',
			'callback'            => 'lexbunker_route_set_kind',
			'args'                => array(
				'id'   => array(
					'type'        => 'integer',
					'description' => 'The paper, by id.',
				),
				'kind' => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'What the paper is: one of `LEXBUNKER_KINDS`, `none` for a paper that is none of them, or `court` to drop the choice and go back to what the court\'s list or the download\'s name gives.',
				),
			),
		)
	);
}

/**
 * Keeps what a person at the screen says a paper is
 * (lexbunker_set_paper_kind()), and answers with the paper as it now is.
 *
 * @param WP_REST_Request $request The request, with the paper's `id` and the `kind`.
 * @return array{paper: array}|WP_Error
 */
function lexbunker_route_set_kind( WP_REST_Request $request ) {
	$paper = lexbunker_set_paper_kind( (int) $request['id'], (string) $request['kind'] );
	return is_wp_error( $paper ) ? $paper : array( 'paper' => $paper );
}
