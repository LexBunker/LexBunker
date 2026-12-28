<?php
/**
 * The addresses a case never takes mail from.
 *
 * A person may not want some correspondents' mail in a case at all, for
 * example privileged or confidential mail. Each case keeps a list of
 * addresses, and of whole domains written `@example.com`, as the term meta
 * `never`. A message is refused when any of its own From, To, Cc or Bcc
 * headers names one of them. The refusal is made where a message becomes a
 * paper (lexbunker_keep_message()), so every way in obeys it: the Mail
 * dialog, the REST routes, `wp lexbunker mail`, Update and an exported
 * mailbox.
 *
 * The lists of what Mail or an export holds (lexbunker_mail_find() and
 * lexbunker_mailbox_find()) mark a refused message with `refused` and keep
 * it in the list, so a person sees why it cannot be added. They know only
 * the From, To and Cc of a message, so a message refused for its Bcc alone
 * is marked only when it is added, by the tally's `refused`.
 *
 * A message the case already holds is never removed because an address was
 * listed later: lexbunker_mail_held_naming() counts those, and
 * `wp lexbunker mail --remove` takes one out. The list leaves with the case
 * (the term and its meta are deleted with it).
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_mail_never_routes' );

/** Registers the routes behind the dialog's list of addresses a case never takes mail from. */
function lexbunker_register_mail_never_routes(): void {
	$case = array(
		'type'        => 'integer',
		'required'    => true,
		'description' => 'The case, by id.',
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/mail/never',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => 'lexbunker_can_mail',
				'callback'            => 'lexbunker_route_mail_never',
				'args'                => array( 'case' => $case ),
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => 'lexbunker_can_mail',
				'callback'            => 'lexbunker_route_mail_never',
				'args'                => array(
					'case'   => $case,
					'add'    => array(
						'type'        => 'string',
						'default'     => '',
						'description' => 'Addresses to refuse mail naming, with commas between them; a whole domain as `@example.com`.',
					),
					'remove' => array(
						'type'        => 'string',
						'default'     => '',
						'description' => 'Addresses to take off the list, as typed when they were added.',
					),
				),
			),
		)
	);
}

/**
 * The addresses and domains a case never takes mail from.
 *
 * @param int $case_id The case.
 * @return list<string> In small letters, a domain with its "@" in front; none until some are given.
 */
function lexbunker_mail_never( int $case_id ): array {
	return array_values( array_filter( array_map( 'strval', (array) get_term_meta( $case_id, 'never', true ) ) ) );
}

/**
 * Adds addresses to the list a case never takes mail from, and takes others
 * off it. Nothing already in the case is changed.
 *
 * @param int    $case_id The case.
 * @param string $add     Addresses and domains to add, as typed; '' for none.
 * @param string $remove  Addresses and domains to take off, as typed; '' for none.
 * @return list<string>|WP_Error The list now kept.
 */
function lexbunker_change_mail_never( int $case_id, string $add = '', string $remove = '' ) {
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$adding   = '' === trim( $add ) ? array() : lexbunker_mail_who( $add );
	$removing = '' === trim( $remove ) ? array() : lexbunker_mail_who( $remove );
	foreach ( array( $adding, $removing ) as $checked ) {
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
	}
	$list = array_values( array_diff( array_unique( array_merge( lexbunker_mail_never( $case_id ), $adding ) ), $removing ) );
	if ( $list ) {
		update_term_meta( $case_id, 'never', $list );
	} else {
		delete_term_meta( $case_id, 'never' );
	}
	return $list;
}

/**
 * Every address a message names in its own From, To, Cc and Bcc headers,
 * each header counted as often as the message repeats it.
 *
 * @param string $raw The message as it was sent.
 * @return list<string> In small letters.
 */
function lexbunker_mail_named( string $raw ): array {
	$head  = (string) preg_replace( '/\r?\n[ \t]+/', ' ', lexbunker_mime_split( $raw )[0] );
	$named = array();
	preg_match_all( '/^(from|to|cc|bcc):[ \t]*(.*)$/mi', $head, $lines, PREG_SET_ORDER );
	foreach ( $lines as $line ) {
		foreach ( lexbunker_mime_people( trim( $line[2] ) ) as $person ) {
			$named[] = $person['address'];
		}
	}
	return $named;
}

/**
 * Whether any of the addresses is on a list.
 *
 * @param string[] $addresses The addresses, in small letters.
 * @param string[] $refuse     The list, as lexbunker_mail_who() gives it.
 *
 * @return bool
 */
function lexbunker_mail_refused( array $addresses, array $refuse ): bool {
	if ( ! $refuse ) {
		return false;
	}
	foreach ( $addresses as $address ) {
		if ( lexbunker_mail_is( $address, $refuse ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Marks the messages of a list that name an address on the list a case
 * never takes mail from, with `refused`.
 *
 * @param array    $messages The messages found; changed in place. Each has `people`, everyone it is from, to or copied to.
 * @param string[] $refuse    The list.
 */
function lexbunker_mail_mark_refused( array &$messages, array $refuse ): void {
	foreach ( $messages as &$message ) {
		$message['refused'] = lexbunker_mail_refused( (array) ( $message['people'] ?? array() ), $refuse );
	}
}

/**
 * How many messages the case holds that name an address on a list.
 *
 * @param int      $case_id The case.
 * @param string[] $refuse   The list, as lexbunker_mail_who() gives it.
 * @return list<string> The file name of each such message, which `wp lexbunker mail --remove` takes.
 */
function lexbunker_mail_held_naming( int $case_id, array $refuse ): array {
	$held = array();
	foreach ( lexbunker_mail_case_index( $case_id ) as $row ) {
		if ( lexbunker_mail_row_has( $row, $refuse, array( 'from', 'to', 'cc', 'bcc' ) ) ) {
			$held[] = $row['file'];
		}
	}
	return $held;
}

/**
 * The list a case never takes mail from, as a GET; changed first, as a POST.
 * Answers with `never`, the list now kept, and `held`, how many messages the
 * case already holds that name any address on it. Those are not removed.
 *
 * @param WP_REST_Request $request The request, with the `case` and, to change it, `add` and `remove`.
 */
function lexbunker_route_mail_never( WP_REST_Request $request ) {
	$case_id = (int) $request['case'];
	$list    = 'POST' === $request->get_method() ? lexbunker_change_mail_never( $case_id, (string) $request['add'], (string) $request['remove'] ) : lexbunker_mail_never( $case_id );
	if ( is_wp_error( $list ) ) {
		return $list;
	}
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	return array(
		'never' => $list,
		'held'  => count( lexbunker_mail_held_naming( $case_id, $list ) ),
	);
}
