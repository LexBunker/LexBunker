<?php
/**
 * "Update" in the Mail dialog: the mail already available for the addresses
 * a case has been searched for, added in one click. Each address is searched
 * as the dialog searches (all days, the From, To and Cc the address was
 * counted with), and the messages the case does not hold are added by the
 * same routine as ticking them. A message the case holds without some of
 * its attachments is given those Mail has downloaded since. A request does
 * one batch of one address, so a mailbox of thousands is added over many
 * short requests.
 *
 * An address kept from a first day adds only its mail sent on or after that
 * day; the messages the case already holds from before it are still given
 * attachments Mail has downloaded since, since that adds no message.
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
 * answers with `added`, `completed` (messages the case held that were given
 * attachments they lacked, from Mail or the export), `kept`, `left_out`, `refused` and
 * `failed` counts, `held` (the messages of the address the case already
 * held, told on the first batch only), `next` (where the following request
 * starts), `more`, and `papers`: the rows of the messages added, then of
 * those completed, so the first `added` rows are the new messages. When the last batch is done the address's record is written
 * again.
 *
 * @param WP_REST_Request $request The request, with the `case`, `address`, `mailbox`, `skip_automated` and `offset`.
 */
function lexbunker_route_mail_update( WP_REST_Request $request ) {
	return lexbunker_mail_update_batch( (int) $request['case'], (string) $request['address'], (string) $request['mailbox'], (bool) $request['skip_automated'], (int) $request['offset'] );
}

/**
 * Adds one batch of the messages a case lacks for one saved address; the
 * route and `wp lexbunker mail --update` both do it here, and the answer is
 * the route's (see lexbunker_route_mail_update()). The messages to
 * complete (lexbunker_mail_to_complete(), or for an export
 * lexbunker_mailbox_to_complete()) come first, and share the batch with
 * the messages to add. For an address kept from a first day,
 * only the messages sent on or after it are added or counted as `held`;
 * the case's older ones are found only to be completed.
 *
 * @param int    $case_id The case.
 * @param string $address One of the addresses kept for the case.
 * @param string $mailbox The exported mailbox to look in, or '' for Apple Mail.
 * @param bool   $skip    Whether to leave out messages a machine sent.
 * @param int    $offset  How many of the messages to complete and to add were left out or failed in earlier batches.
 * @return array|WP_Error
 */
function lexbunker_mail_update_batch( int $case_id, string $address, string $mailbox, bool $skip, int $offset ) {
	$address = strtolower( trim( $address ) );
	$record  = lexbunker_mail_coverage_records( $case_id )[ $address ] ?? null;
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( null === $record ) {
		return new WP_Error( 'lexbunker_mail_unsaved', __( 'That address is not kept for this case, so Update does not look for it. Add it under Kept addresses first.', 'lexbunker' ), array( 'status' => 400 ) );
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
	$held     = lexbunker_mail_keys( $case_id );
	$complete = '' === $mailbox ? lexbunker_mail_to_complete( $case_id, $held, $found['messages'] ) : lexbunker_mailbox_to_complete( $held, $found['messages'] );
	$new      = array();
	$have     = 0;
	$refused  = 0;
	foreach ( lexbunker_mail_sent_since( $found['messages'], $record['since'] ) as $message ) {
		if ( ( '' !== $message['key'] && isset( $held[ $message['key'] ] ) ) ) {
			$have += in_array( $message['id'], $complete, true ) ? 0 : 1;
		} elseif ( ! empty( $message['refused'] ) ) {
			++$refused;
		} elseif ( 'absent' !== $message['on_disk'] ) {
			$new[] = $message['id'];
		}
	}
	$todo   = array_merge( $complete, $new );
	$batch  = array_slice( $todo, $offset, LEXBUNKER_MAIL_BATCH );
	$adding = array_values( array_diff( $batch, $complete ) );
	$tally  = array(
		'added'    => array(),
		'kept'     => 0,
		'left_out' => 0,
		'refused'  => 0,
		'failed'   => array(),
	);
	// The case's paper for each message to complete in this batch, so one that fails is marked on it.
	$mending = array();
	foreach ( $found['messages'] as $message ) {
		if ( in_array( $message['id'], $batch, true ) && in_array( $message['id'], $complete, true ) ) {
			$mending[ $message['id'] ] = $held[ $message['key'] ];
		}
	}
	$mended = '' === $mailbox ? lexbunker_mail_complete( $case_id, $mending, $held ) : lexbunker_mailbox_complete( $case_id, $mailbox, $mending );
	if ( $adding && ! is_wp_error( $mended ) ) {
		$tally = '' === $mailbox ? lexbunker_add_mail( $case_id, $adding, $skip ) : lexbunker_add_mailbox( $case_id, $mailbox, array_map( 'strval', $adding ), $skip );
	}
	if ( is_wp_error( $mended ) || is_wp_error( $tally ) ) {
		return is_wp_error( $mended ) ? $mended : $tally;
	}
	// A message completed, read and found no further along, or that failed to be completed leaves the list (lexbunker_mail_complete()); a new one that failed to be added stays in it, and is passed over.
	$next            = $offset + $tally['left_out'] + $tally['refused'] + count( $tally['failed'] );
	$tally['kept']  += $mended['kept'];
	$tally['failed'] = array_merge( $mended['failed'], $tally['failed'] );
	$more            = $offset + count( $batch ) < count( $todo );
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
	foreach ( array_merge( $tally['added'], $mended['completed'] ) as $id ) {
		$papers[] = lexbunker_paper_row( $id, $court );
	}
	return array(
		'added'     => count( $tally['added'] ),
		'completed' => count( $mended['completed'] ),
		'kept'      => $tally['kept'],
		'left_out'  => $tally['left_out'],
		'refused'   => $tally['refused'] + ( 0 === $offset ? $refused : 0 ),
		'failed'    => $tally['failed'],
		'held'      => 0 === $offset ? $have : 0,
		'next'      => $next,
		'more'      => $more,
		'papers'    => $papers,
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
 * @return list<array{address: string, added: int, completed: int, held: int, left_out: int, refused: int, failed: list<array{id: string, why: string}>, stalled: bool}>|WP_Error
 */
function lexbunker_mail_update_case( int $case_id, string $only = '', string $mailbox = '', ?bool $skip = null ) {
	$skip ??= lexbunker_mail_keep_settings( $case_id )['skip_automated'];
	$only   = strtolower( trim( $only ) );
	$kept   = array_column( lexbunker_mail_kept_addresses( $case_id ), 'address' );
	$wanted = '' === $only ? $kept : array_values( array_intersect( $kept, array( $only ) ) );
	if ( ! $wanted ) {
		return new WP_Error( 'lexbunker_mail_unsaved', '' === $only ? __( 'No address is kept for this case, so there is nothing to update. Add one under Kept addresses first.', 'lexbunker' ) : __( 'That address is not kept for this case, so Update does not look for it. Add it under Kept addresses first.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$out = array();
	foreach ( $wanted as $address ) {
		$row    = array(
			'address'   => $address,
			'added'     => 0,
			'completed' => 0,
			'held'      => 0,
			'left_out'  => 0,
			'refused'   => 0,
			'failed'    => array(),
			'stalled'   => false,
		);
		$offset = 0;
		do {
			$batch = lexbunker_mail_update_batch( $case_id, $address, $mailbox, $skip, $offset );
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			$row['added']     += $batch['added'];
			$row['completed'] += $batch['completed'];
			$row['held']      += $batch['held'] + $batch['kept'];
			$row['left_out']  += $batch['left_out'];
			$row['refused']   += $batch['refused'];
			$row['failed']     = array_merge( $row['failed'], $batch['failed'] );
			$row['stalled']    = $batch['more'] && 0 === $batch['added'] && 0 === $batch['completed'] && 0 === $batch['kept'] && ! $batch['failed'] && $batch['next'] === $offset;
			$offset            = $batch['next'];
		} while ( $batch['more'] && ! $row['stalled'] );
		$out[] = $row;
	}
	return $out;
}

/**
 * The messages found that the case holds without some of their attachments
 * and that Mail has more of since they were last read: whole now, or with
 * other files beside them (lexbunker_mail_seen()). A message whose
 * attachments Mail never downloads, or that could not be completed, is read
 * once, and then not again until Mail has something new of it. One that
 * names an address the case never takes mail from is not completed.
 *
 * @param int                $case_id  The case.
 * @param array<string, int> $held     The messages the case holds, as lexbunker_mail_keys() gives them.
 * @param array              $messages The messages found, as lexbunker_mail_find() gives them.
 * @return list<int> The messages to complete, by Mail's own number for each.
 */
function lexbunker_mail_to_complete( int $case_id, array $held, array $messages ): array {
	$lacking = lexbunker_mail_lacking( $held );
	$wanted  = array();
	foreach ( $messages as $message ) {
		$paper = '' !== $message['key'] ? ( $held[ $message['key'] ] ?? 0 ) : 0;
		if ( isset( $lacking[ $paper ] ) && empty( $message['refused'] ) && 'absent' !== $message['on_disk'] ) {
			$wanted[ (int) $message['id'] ] = (string) $lacking[ $paper ];
		}
	}
	$now = lexbunker_mail_seen_now( array_keys( $wanted ) );
	return array_values( array_filter( array_keys( $wanted ), static fn ( int $id ): bool => isset( $now[ $id ] ) && $now[ $id ] !== $wanted[ $id ] ) );
}

/**
 * Reads again from Mail messages the case holds without some of their
 * attachments, and gives each those Mail has downloaded since
 * (lexbunker_mail_repair()). A message that names an address the case
 * never takes mail from is left as it is, and noted as read. Only a PDF
 * kept makes a message completed: one given only the name of another kind
 * of file is counted as read. One that could not be read, that Mail gives
 * another Message-ID, or with a PDF whose copy the site could not write,
 * is counted as failed and noted with what Mail has of it now, so the
 * failure is told once and the message is tried again only when Mail has
 * something new of it. A message given one PDF and failing to write
 * another is counted both as completed and as failed.
 *
 * @param int                $case_id The case.
 * @param array<int, int>    $papers  The messages, by Mail's own number for each (lexbunker_mail_to_complete()), each with the case's paper for it.
 * @param array<string, int> $held    The messages the case holds, as lexbunker_mail_keys() gives them.
 * @return array{completed: list<int>, kept: int, failed: list<array{id: int, why: string}>}|WP_Error
 *         `completed` is the papers of the messages given a PDF, `kept` how many were read and given none, and `failed` the messages that could not be read or completed, each with why.
 */
function lexbunker_mail_complete( int $case_id, array $papers, array $held ) {
	$done  = array(
		'completed' => array(),
		'kept'      => 0,
		'failed'    => array(),
	);
	$never = $papers ? lexbunker_mail_never( $case_id ) : array();
	foreach ( $papers as $id => $was ) {
		$got   = lexbunker_mail_message( (int) $id );
		$key   = is_wp_error( $got ) ? '' : lexbunker_mime_key( $got['raw'], $got['key'] );
		$paper = $held[ $key ] ?? 0;
		if ( is_wp_error( $got ) && in_array( $got->get_error_code(), array( 'lexbunker_mail_shut', 'lexbunker_mail_none', 'lexbunker_mail_not_mac' ), true ) ) {
			return $got;
		}
		if ( is_wp_error( $got ) || ! $paper ) {
			$mark = is_wp_error( $got ) ? ( lexbunker_mail_seen_now( array( (int) $id ) )[ (int) $id ] ?? '' ) : lexbunker_mail_seen( $got );
			if ( '' !== $mark ) {
				update_post_meta( $was, '_lexbunker_mail_seen', $mark );
			}
			$done['failed'][] = array(
				'id'  => (int) $id,
				'why' => is_wp_error( $got ) ? $got->get_error_message() : __( 'Mail gives the message another Message-ID than the one in this case.', 'lexbunker' ),
			);
			continue;
		}
		if ( lexbunker_mail_refused( lexbunker_mail_named( $got['raw'] ), $never ) ) {
			update_post_meta( $paper, '_lexbunker_mail_seen', lexbunker_mail_seen( $got ) );
			++$done['kept'];
			continue;
		}
		lexbunker_mail_completed( $done, (int) $id, $paper, lexbunker_mail_repair( $paper, $case_id, $key, lexbunker_mime_read( $got['raw'] ), $got ) );
	}
	return $done;
}

/**
 * Counts one message an update read again (lexbunker_mail_repair()):
 * completed when it was given a PDF, failed when a PDF's copy could not be
 * written, and kept when it was given neither.
 *
 * @param array      $done  The tally, as lexbunker_mail_complete() answers it.
 * @param int|string $id    The message, by the number or name its source gives it.
 * @param int        $paper The case's paper for it.
 * @param array      $given What lexbunker_mail_repair() answered.
 */
function lexbunker_mail_completed( array &$done, $id, int $paper, array $given ): void {
	if ( $given['given'] ) {
		$done['completed'][] = $paper;
	}
	if ( $given['unwritten'] ) {
		$done['failed'][] = array(
			'id'  => $id,
			'why' => lexbunker_mail_unwritten( $given['unwritten'] )->get_error_message(),
		);
	} elseif ( ! $given['given'] ) {
		++$done['kept'];
	}
}

/**
 * The messages a case holds that lack an attachment, each with the mark of
 * its source when it was last read (`_lexbunker_mail_seen`), in one
 * question.
 *
 * @param array<string, int> $held The messages the case holds, as lexbunker_mail_keys() gives them.
 * @return array<int, string> The mark of each, by its paper; '' for one never marked.
 */
function lexbunker_mail_lacking( array $held ): array {
	global $wpdb;
	if ( ! $held ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asked once a batch, of the messages a case holds that lack an attachment, which only the meta table says.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.post_id AS id, COALESCE( s.meta_value, %s ) AS seen FROM %i p LEFT JOIN %i s ON s.post_id = p.post_id AND s.meta_key = %s WHERE p.meta_key = %s AND CAST( p.meta_value AS UNSIGNED ) > 0', '', $wpdb->postmeta, $wpdb->postmeta, '_lexbunker_mail_seen', '_lexbunker_partial' ), ARRAY_A );
	return array_intersect_key( array_column( (array) $rows, 'seen', 'id' ), array_flip( $held ) );
}

/**
 * The messages found in an export that the case holds without some of
 * their attachments and that the export carries more of than when they
 * were last read: its mark for the message is another
 * (lexbunker_mailbox_mark()). A message added from an export that had not
 * downloaded an attachment is completed this way from a later export that
 * has; one the export still carries no more of is passed over. One that
 * names an address the case never takes mail from is not completed.
 *
 * @param array<string, int> $held     The messages the case holds, as lexbunker_mail_keys() gives them.
 * @param array              $messages The messages found, as lexbunker_mailbox_find() gives them.
 * @return list<string> The messages to complete, by the short name of each.
 */
function lexbunker_mailbox_to_complete( array $held, array $messages ): array {
	$lacking = lexbunker_mail_lacking( $held );
	$wanted  = array();
	foreach ( $messages as $message ) {
		$paper = '' !== $message['key'] ? ( $held[ $message['key'] ] ?? 0 ) : 0;
		if ( isset( $lacking[ $paper ] ) && empty( $message['refused'] ) && $message['mark'] !== $lacking[ $paper ] ) {
			$wanted[] = (string) $message['id'];
		}
	}
	return $wanted;
}

/**
 * Reads again from an export messages the case holds without some of their
 * attachments (lexbunker_mailbox_to_complete()), and gives each those the
 * export now carries (lexbunker_mail_repair()), counted as
 * lexbunker_mail_complete() counts them. Each is noted with the export's
 * mark for it, so it is read again only once an export carries more of it.
 * A message no longer in the export is counted as failed.
 *
 * @param int                $case_id The case.
 * @param string             $path    The export: a file, or a folder.
 * @param array<string, int> $papers  The messages, by the short name of each, each with the case's paper for it.
 * @return array{completed: list<int>, kept: int, failed: list<array{id: string, why: string}>}|WP_Error As lexbunker_mail_complete() answers.
 */
function lexbunker_mailbox_complete( int $case_id, string $path, array $papers ) {
	$done   = array(
		'completed' => array(),
		'kept'      => 0,
		'failed'    => array(),
	);
	$wanted = array();
	foreach ( $papers as $id => $paper ) {
		$wanted[ (string) $id ] = (int) $paper;
	}
	$files = $wanted ? lexbunker_mailbox_files( $path ) : array();
	if ( is_wp_error( $files ) ) {
		return $files;
	}
	foreach ( lexbunker_mailbox_each( $files ) as $one ) {
		if ( ! $wanted ) {
			break;
		}
		$said = lexbunker_mailbox_envelope( $one['raw'], $one['stamp'] );
		$id   = $said ? lexbunker_mailbox_id( $said['key'] ) : '';
		if ( ! isset( $wanted[ $id ] ) ) {
			continue;
		}
		$paper = $wanted[ $id ];
		unset( $wanted[ $id ] );
		$read = lexbunker_mime_read( $one['raw'] );
		$got  = array(
			'raw'     => $one['raw'],
			'sent'    => $said['sent'],
			'key'     => $said['key'],
			'partial' => false,
			'names'   => array(),
			'beside'  => array(),
			'mark'    => lexbunker_mailbox_mark( $read ),
		);
		lexbunker_mail_completed( $done, $id, $paper, lexbunker_mail_repair( $paper, $case_id, lexbunker_mime_key( $one['raw'], $said['key'] ), $read, $got ) );
	}
	foreach ( array_keys( $wanted ) as $id ) {
		$done['failed'][] = array(
			'id'  => (string) $id,
			'why' => __( 'That message is not in the mailbox file or folder given. Check that it is the one the message came from.', 'lexbunker' ),
		);
	}
	return $done;
}
