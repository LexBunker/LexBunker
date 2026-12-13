<?php
/**
 * "Update" in the Mail dialog: the mail already available for the addresses
 * a case has been searched for, added in one click. Each address is searched
 * as the dialog searches (all days, the From, To and Cc the address was
 * counted with), and the messages the case does not hold are added by the
 * same routine as ticking them. A request does one batch of one address, so
 * a mailbox of thousands is added over many short requests.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_mail_update_routes' );

/** Registers the routes behind the dialog's Update button. */
function lexbunker_register_mail_update_routes(): void {
	$case = array(
		'type'        => 'integer',
		'required'    => true,
		'description' => 'The case, by id.',
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/mail/saved',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_mail',
			'callback'            => 'lexbunker_route_mail_saved',
			'args'                => array( 'case' => $case ),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/mail/update',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_mail',
			'callback'            => 'lexbunker_route_mail_update',
			'args'                => array(
				'case'           => $case,
				'address'        => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'One of the addresses the case was searched for.',
				),
				'mailbox'        => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The exported mailbox to look in, when it is not Apple Mail.',
				),
				'skip_automated' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Whether to leave out messages a machine sent.',
				),
				'offset'         => array(
					'type'        => 'integer',
					'default'     => 0,
					'minimum'     => 0,
					'description' => 'How many of the messages the case lacks were left out or failed in earlier requests.',
				),
			),
		)
	);
}

/**
 * The addresses kept for a case, which Update looks through again, and its two choices.
 *
 * @param WP_REST_Request $request The request, with the `case`.
 * @return array{addresses: list<string>, kept: list<array{address: string, roles: list<string>}>, auto: bool, skip_automated: bool}
 */
function lexbunker_route_mail_saved( WP_REST_Request $request ): array {
	$case_id  = (int) $request['case'];
	$settings = lexbunker_mail_keep_settings( $case_id );
	return array(
		'addresses'      => array_keys( lexbunker_mail_coverage_records( $case_id ) ),
		'kept'           => lexbunker_mail_kept_addresses( $case_id ),
		'auto'           => $settings['auto'],
		'skip_automated' => $settings['skip_automated'],
	);
}

/**
 * Adds one batch of the messages a case lacks for one saved address, and
 * answers with `added`, `kept`, `left_out` and `failed` counts, `held` (the
 * messages of the address the case already held, told on the first batch
 * only), `next` (where the following request starts) and `more`. When the
 * last batch is done the address's record is written again.
 *
 * @param WP_REST_Request $request The request, with the `case`, `address`, `mailbox`, `skip_automated` and `offset`.
 */
function lexbunker_route_mail_update( WP_REST_Request $request ) {
	$case_id = (int) $request['case'];
	$address = strtolower( trim( (string) $request['address'] ) );
	$record  = lexbunker_mail_coverage_records( $case_id )[ $address ] ?? null;
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is not on this site.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( null === $record ) {
		return new WP_Error( 'lexbunker_mail_unsaved', __( 'That address is not kept for this case, so Update does not look for it.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$roles   = $record['roles'] ? $record['roles'] : LEXBUNKER_MAIL_ROLES;
	$mailbox = trim( (string) $request['mailbox'] );
	$who     = lexbunker_mail_who( $address );
	$found   = is_wp_error( $who ) ? $who : ( '' === $mailbox
		? lexbunker_mail_find( $address, $roles )
		: lexbunker_mailbox_find( $mailbox, $who, $roles, '', '', '', lexbunker_mail_mine( $case_id ) ) );
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	$held = lexbunker_mail_keys( $case_id );
	$new  = array();
	$have = 0;
	foreach ( $found['messages'] as $message ) {
		if ( ( '' !== $message['key'] && isset( $held[ $message['key'] ] ) ) ) {
			++$have;
		} elseif ( 'absent' !== $message['on_disk'] ) {
			$new[] = $message['id'];
		}
	}
	$offset = (int) $request['offset'];
	$batch  = array_slice( $new, $offset, LEXBUNKER_MAIL_BATCH );
	$skip   = (bool) $request['skip_automated'];
	$tally  = array(
		'added'    => array(),
		'kept'     => 0,
		'left_out' => 0,
		'failed'   => array(),
	);
	if ( $batch ) {
		$tally = '' === $mailbox ? lexbunker_add_mail( $case_id, $batch, $skip ) : lexbunker_add_mailbox( $case_id, $mailbox, array_map( 'strval', $batch ), $skip );
	}
	if ( is_wp_error( $tally ) ) {
		return $tally;
	}
	$next = $offset + $tally['left_out'] + count( $tally['failed'] );
	$more = $offset + count( $batch ) < count( $new );
	if ( ! $more ) {
		lexbunker_mail_note_search(
			$case_id,
			array(
				'address' => $address,
				'roles'   => $roles,
				'since'   => '',
				'until'   => '',
				'keyword' => '',
			),
			$found
		);
	}
	$court  = (string) get_term_meta( $case_id, 'court', true );
	$papers = array();
	foreach ( $tally['added'] as $id ) {
		$papers[] = lexbunker_paper_row( $id, $court );
	}
	return array(
		'added'    => count( $tally['added'] ),
		'kept'     => $tally['kept'],
		'left_out' => $tally['left_out'],
		'failed'   => $tally['failed'],
		'held'     => 0 === $offset ? $have : 0,
		'next'     => $next,
		'more'     => $more,
		'papers'   => $papers,
	);
}
