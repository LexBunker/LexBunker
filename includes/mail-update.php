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
			'args'                => array(
				'case'     => $case,
				'coverage' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Whether to say, for each kept address, what the case holds of its mail beside what Mail held.',
				),
			),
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
 * The addresses kept for a case, which Update looks through again, and its
 * two choices. Asked for `coverage`, each kept address also carries what
 * lexbunker_mail_coverage_row() says of it: how many of its messages the
 * case holds, the day of the newest, and what Mail held when it was last
 * counted. That reads every message of the case, so it is done only when
 * asked for.
 *
 * @param WP_REST_Request $request The request, with the `case` and `coverage`.
 * @return array{addresses: list<string>, kept: list<array<string, mixed>>, auto: bool, skip_automated: bool}
 */
function lexbunker_route_mail_saved( WP_REST_Request $request ): array {
	$case_id  = (int) $request['case'];
	$settings = lexbunker_mail_keep_settings( $case_id );
	$records  = lexbunker_mail_coverage_records( $case_id );
	$kept     = lexbunker_mail_kept_addresses( $case_id );
	if ( $request['coverage'] && $kept ) {
		$index = lexbunker_mail_case_index( $case_id );
		$kept  = array_map(
			static fn ( array $one ): array => lexbunker_mail_coverage_row( $index, $one['address'], $records[ $one['address'] ] ?? null ) + $one,
			$kept
		);
	}
	return array(
		'addresses'      => array_keys( $records ),
		'kept'           => $kept,
		'auto'           => $settings['auto'],
		'skip_automated' => $settings['skip_automated'],
	);
}

/**
 * Adds one batch of the messages a case lacks for one saved address, and
 * answers with `added`, `kept`, `left_out`, `refused` and `failed` counts, `held` (the
 * messages of the address the case already held, told on the first batch
 * only), `next` (where the following request starts) and `more`. When the
 * last batch is done the address's record is written again.
 *
 * @param WP_REST_Request $request The request, with the `case`, `address`, `mailbox`, `skip_automated` and `offset`.
 */
function lexbunker_route_mail_update( WP_REST_Request $request ) {
	return lexbunker_mail_update_batch( (int) $request['case'], (string) $request['address'], (string) $request['mailbox'], (bool) $request['skip_automated'], (int) $request['offset'] );
}

/**
 * Adds one batch of the messages a case lacks for one saved address; the
 * route and `wp lexbunker mail --update` both do it here, and the answer is
 * the route's (see lexbunker_route_mail_update()).
 *
 * @param int    $case_id The case.
 * @param string $address One of the addresses kept for the case.
 * @param string $mailbox The exported mailbox to look in, or '' for Apple Mail.
 * @param bool   $skip    Whether to leave out messages a machine sent.
 * @param int    $offset  How many of the messages the case lacks were left out or failed in earlier batches.
 * @return array|WP_Error
 */
function lexbunker_mail_update_batch( int $case_id, string $address, string $mailbox, bool $skip, int $offset ) {
	$address = strtolower( trim( $address ) );
	$record  = lexbunker_mail_coverage_records( $case_id )[ $address ] ?? null;
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is not on this site.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( null === $record ) {
		return new WP_Error( 'lexbunker_mail_unsaved', __( 'That address is not kept for this case, so Update does not look for it.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$roles   = $record['roles'] ? $record['roles'] : LEXBUNKER_MAIL_ROLES;
	$mailbox = trim( $mailbox );
	$who     = lexbunker_mail_who( $address );
	$found   = is_wp_error( $who ) ? $who : ( '' === $mailbox
		? lexbunker_mail_find( $address, $roles, '', '', '', lexbunker_mail_never( $case_id ) )
		: lexbunker_mailbox_find( $mailbox, $who, $roles, '', '', '', lexbunker_mail_mine( $case_id ), lexbunker_mail_never( $case_id ) ) );
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	$held    = lexbunker_mail_keys( $case_id );
	$new     = array();
	$have    = 0;
	$refused = 0;
	foreach ( $found['messages'] as $message ) {
		if ( ( '' !== $message['key'] && isset( $held[ $message['key'] ] ) ) ) {
			++$have;
		} elseif ( ! empty( $message['refused'] ) ) {
			++$refused;
		} elseif ( 'absent' !== $message['on_disk'] ) {
			$new[] = $message['id'];
		}
	}
	$batch = array_slice( $new, $offset, LEXBUNKER_MAIL_BATCH );
	$tally = array(
		'added'    => array(),
		'kept'     => 0,
		'left_out' => 0,
		'refused'  => 0,
		'failed'   => array(),
	);
	if ( $batch ) {
		$tally = '' === $mailbox ? lexbunker_add_mail( $case_id, $batch, $skip ) : lexbunker_add_mailbox( $case_id, $mailbox, array_map( 'strval', $batch ), $skip );
	}
	if ( is_wp_error( $tally ) ) {
		return $tally;
	}
	$next = $offset + $tally['left_out'] + $tally['refused'] + count( $tally['failed'] );
	$more = $offset + count( $batch ) < count( $new );
	// An address let go while it was updated stays let go: its count is not written back.
	if ( ! $more && isset( lexbunker_mail_coverage_stored( $case_id )[ $address ] ) ) {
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
		'refused'  => $tally['refused'] + ( 0 === $offset ? $refused : 0 ),
		'failed'   => $tally['failed'],
		'held'     => 0 === $offset ? $have : 0,
		'next'     => $next,
		'more'     => $more,
		'papers'   => $papers,
	);
}

/**
 * Updates a case from the addresses kept for it, as Update does for each in
 * turn: batch after batch until the address has nothing more to add. An
 * address whose batch adds nothing and moves the offset not at all is
 * stopped (`stalled`), so a message that can be neither added nor passed
 * over cannot hold the loop.
 *
 * @param int       $case_id The case.
 * @param string    $only    One kept address to update, or '' for all of them.
 * @param string    $mailbox The exported mailbox to look in, or '' for Apple Mail.
 * @param bool|null $skip    Whether to leave out messages a machine sent; null for the case's saved choice.
 * @return list<array{address: string, added: int, held: int, left_out: int, refused: int, failed: list<array{id: string, why: string}>, stalled: bool}>|WP_Error
 */
function lexbunker_mail_update_case( int $case_id, string $only = '', string $mailbox = '', ?bool $skip = null ) {
	$skip ??= lexbunker_mail_keep_settings( $case_id )['skip_automated'];
	$only   = strtolower( trim( $only ) );
	$kept   = array_column( lexbunker_mail_kept_addresses( $case_id ), 'address' );
	$wanted = '' === $only ? $kept : array_values( array_intersect( $kept, array( $only ) ) );
	if ( ! $wanted ) {
		return new WP_Error( 'lexbunker_mail_unsaved', '' === $only ? __( 'No address is kept for this case, so there is nothing to update.', 'lexbunker' ) : __( 'That address is not kept for this case, so Update does not look for it.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$out = array();
	foreach ( $wanted as $address ) {
		$row    = array(
			'address'  => $address,
			'added'    => 0,
			'held'     => 0,
			'left_out' => 0,
			'refused'  => 0,
			'failed'   => array(),
			'stalled'  => false,
		);
		$offset = 0;
		do {
			$batch = lexbunker_mail_update_batch( $case_id, $address, $mailbox, $skip, $offset );
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			$row['added']    += $batch['added'];
			$row['held']     += $batch['held'] + $batch['kept'];
			$row['left_out'] += $batch['left_out'];
			$row['refused']  += $batch['refused'];
			$row['failed']    = array_merge( $row['failed'], $batch['failed'] );
			$row['stalled']   = $batch['more'] && 0 === $batch['added'] && 0 === $batch['kept'] && $batch['next'] === $offset;
			$offset           = $batch['next'];
		} while ( $batch['more'] && ! $row['stalled'] );
		$out[] = $row;
	}
	return $out;
}
