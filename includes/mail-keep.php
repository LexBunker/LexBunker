<?php
/**
 * The addresses a case's mail is kept up to date for, and the two choices
 * that go with them. An address is kept by being written into the case's
 * `mail_coverage` record (mail-coverage.php), the list Update reads; it need
 * not have been searched, and keeping it adds no message by itself. The
 * choices (`mail_keep` term meta) are whether the explorer runs Update on
 * its own when it opens the case, and whether Update leaves out automated
 * notices.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_mail_keep_routes' );

/** Minutes between one automatic update of a case and the next. */
const LEXBUNKER_MAIL_AUTO_MINUTES = 10;

/** The option, ended by a case's id, that holds when its last automatic update was given out, so only one asker gets each turn. */
const LEXBUNKER_MAIL_AUTO_TURN = 'lexbunker_mail_auto_';

/** Registers the routes behind the dialog's list of kept addresses. */
function lexbunker_register_mail_keep_routes(): void {
	$case    = array(
		'type'        => 'integer',
		'required'    => true,
		'description' => 'The case, by id.',
	);
	$address = array(
		'type'        => 'string',
		'required'    => true,
		'description' => 'One address, or @example.test for everyone at a domain.',
	);
	$routes  = array(
		'/mail/keep'     => array(
			'lexbunker_route_mail_keep',
			array(
				'case'    => $case,
				'address' => $address,
				'roles'   => array(
					'type'        => 'array',
					'default'     => LEXBUNKER_MAIL_ROLES,
					'items'       => array( 'type' => 'string' ),
					'description' => 'Which of from, to and cc the address counts in.',
				),
				'since'   => array(
					'type'        => 'string',
					'description' => 'The first day of its mail to keep, yyyy-mm-dd; empty for all of it. Left out, the day kept stays as it was.',
				),
			),
		),
		'/mail/unkeep'   => array(
			'lexbunker_route_mail_unkeep',
			array(
				'case'    => $case,
				'address' => $address,
			),
		),
		'/mail/settings' => array(
			'lexbunker_route_mail_settings',
			array(
				'case'           => $case,
				'auto'           => array(
					'type'        => 'boolean',
					'description' => 'Whether the explorer updates the kept addresses by itself.',
				),
				'skip_automated' => array(
					'type'        => 'boolean',
					'description' => 'Whether Update leaves out messages a machine sent.',
				),
			),
		),
		'/mail/auto'     => array( 'lexbunker_route_mail_auto', array( 'case' => $case ) ),
	);
	foreach ( $routes as $path => list( $callback, $args ) ) {
		register_rest_route(
			LEXBUNKER_REST,
			$path,
			array(
				'methods'             => 'POST',
				'permission_callback' => 'lexbunker_can_mail',
				'callback'            => $callback,
				'args'                => $args,
			)
		);
	}
}

/**
 * The case's two choices. Automatic updating is on unless it was turned off.
 *
 * @param int $case_id The case.
 * @return array{auto: bool, skip_automated: bool, auto_at: int} `auto_at` is when the last automatic update began, as a Unix time; 0 for none.
 */
function lexbunker_mail_keep_settings( int $case_id ): array {
	$kept = (array) get_term_meta( $case_id, 'mail_keep', true );
	return array(
		'auto'           => (bool) ( $kept['auto'] ?? true ),
		'skip_automated' => (bool) ( $kept['skip_automated'] ?? false ),
		'auto_at'        => max( 0, (int) ( $kept['auto_at'] ?? 0 ) ),
	);
}

/**
 * Writes the case's choices; those not given stay as they were.
 *
 * @param int                  $case_id The case.
 * @param array<string, mixed> $change  Any of `auto`, `skip_automated` and `auto_at`.
 */
function lexbunker_mail_keep_save( int $case_id, array $change ): void {
	wp_cache_delete( $case_id, 'term_meta' );
	update_term_meta( $case_id, 'mail_keep', array_merge( lexbunker_mail_keep_settings( $case_id ), $change ) );
}

/**
 * The addresses kept for a case, with the roles each counts in.
 *
 * @param int $case_id The case.
 * @return list<array{address: string, roles: list<string>, since: string}> `since` is the first day of its mail kept, or '' for all of it.
 */
function lexbunker_mail_kept_addresses( int $case_id ): array {
	$out = array();
	foreach ( lexbunker_mail_coverage_records( $case_id ) as $address => $record ) {
		$out[] = array(
			'address' => $address,
			'roles'   => $record['roles'] ? $record['roles'] : LEXBUNKER_MAIL_ROLES,
			'since'   => $record['since'],
		);
	}
	return $out;
}

/**
 * Keeps one address, or changes the roles or first day of one already kept.
 * What was counted for it stays while the roles and the day do; a count
 * made for other roles or from another day says nothing of these, so with
 * either it is forgotten, and the address is not counted until Mail is next
 * looked through for it.
 *
 * @param int         $case_id The case.
 * @param string      $typed   What was typed: one address, or `@example.test`.
 * @param array       $roles   Which of from, to and cc it counts in; all three when none.
 * @param string|null $since   The first day of its mail to keep, yyyy-mm-dd; '' for all of it; null to leave the day as it was.
 * @return string|WP_Error The address as kept, in small letters; or why it is not one address, or the day is not one.
 */
function lexbunker_mail_keep_address( int $case_id, string $typed, array $roles, ?string $since = null ) {
	$address = lexbunker_mail_single_address( $typed );
	if ( '' === $address ) {
		return new WP_Error( 'lexbunker_mail_keep_one', __( 'Give one address, or @ and a domain for everyone there.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$day = null === $since ? null : lexbunker_mail_day( $since );
	if ( null !== $since && '' !== trim( $since ) && '' === $day ) {
		return new WP_Error( 'lexbunker_mail_keep_day', __( 'Give the first day as a date, such as 2031-03-12, or leave it empty for all of the mail.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$roles   = array_values( array_intersect( LEXBUNKER_MAIL_ROLES, $roles ) );
	$roles   = $roles ? $roles : LEXBUNKER_MAIL_ROLES;
	$records = lexbunker_mail_coverage_stored( $case_id );
	$record  = (array) ( $records[ $address ] ?? array() );
	$counted = array_values( array_intersect( LEXBUNKER_MAIL_ROLES, (array) ( $record['roles'] ?? LEXBUNKER_MAIL_ROLES ) ) );
	$was     = lexbunker_mail_day( (string) ( $record['since'] ?? '' ) );
	$day     = $day ?? $was;
	if ( $counted !== $roles || $day !== $was ) {
		unset( $record['matches'], $record['exact'], $record['counted_at'] );
	}
	unset( $record['since'] );
	$records[ $address ] = array_merge( $record, array( 'roles' => $roles ), '' === $day ? array() : array( 'since' => $day ) );
	update_term_meta( $case_id, 'mail_coverage', wp_slash( $records ) );
	return $address;
}

/**
 * Stops keeping one address. Its record goes, so what was counted for it is
 * forgotten too, and the messages already added stay in the case.
 *
 * @param int    $case_id The case.
 * @param string $typed   The address.
 */
function lexbunker_mail_unkeep_address( int $case_id, string $typed ): void {
	$address = strtolower( trim( $typed ) );
	$records = lexbunker_mail_coverage_stored( $case_id );
	unset( $records[ $address ] );
	update_term_meta( $case_id, 'mail_coverage', wp_slash( $records ) );
}

/**
 * Whether the explorer should update a case now, and if so, takes the turn:
 * the time is written before the answer, so a second call inside the
 * interval, from another tab or a reload, is told not yet. Two calls that
 * arrive together get one turn between them (lexbunker_mail_auto_turn()),
 * or both would add the same messages. Nothing is due
 * when the switch is off, no address is kept, or Apple Mail cannot be read
 * (which is not worth saying, so nothing is written either).
 *
 * @param int $case_id The case.
 * @return array{due: bool, addresses: list<string>, skip_automated: bool, wait: int} `wait` is the seconds after which asking again can find it due: the page keeps no clock of its own.
 */
function lexbunker_mail_auto_claim( int $case_id ): array {
	$settings  = lexbunker_mail_keep_settings( $case_id );
	$addresses = array_column( lexbunker_mail_kept_addresses( $case_id ), 'address' );
	$none      = array(
		'due'            => false,
		'addresses'      => array(),
		'skip_automated' => $settings['skip_automated'],
		'wait'           => LEXBUNKER_MAIL_AUTO_MINUTES * MINUTE_IN_SECONDS,
	);
	$now       = time();
	// Not yet: the rest of the interval since the last turn, when that is what holds it back.
	if ( $now - $settings['auto_at'] < $none['wait'] ) {
		$none['wait'] = max( 1, $settings['auto_at'] + $none['wait'] - $now );
	}
	if ( ! $settings['auto'] || ! $addresses || $now - $settings['auto_at'] < LEXBUNKER_MAIL_AUTO_MINUTES * MINUTE_IN_SECONDS || is_wp_error( lexbunker_mail_store() ) || ! lexbunker_mail_auto_turn( $case_id, $now ) ) {
		return $none;
	}
	lexbunker_mail_keep_save( $case_id, array( 'auto_at' => $now ) );
	return array(
		'due'            => true,
		'addresses'      => $addresses,
		'skip_automated' => $settings['skip_automated'],
		'wait'           => LEXBUNKER_MAIL_AUTO_MINUTES * MINUTE_IN_SECONDS,
	);
}

/**
 * Keeps an address for a case.
 *
 * @param WP_REST_Request $request The request, with the `case`, `address`, `roles` and, when it changes, `since`.
 * @return array{address: string, since: string}|WP_Error The address as kept and its first day, '' for none.
 */
function lexbunker_route_mail_keep( WP_REST_Request $request ) {
	$case_id = (int) $request['case'];
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$address = lexbunker_mail_keep_address( $case_id, (string) $request['address'], array_map( 'strval', (array) $request['roles'] ), null === $request['since'] ? null : (string) $request['since'] );
	if ( is_wp_error( $address ) ) {
		return $address;
	}
	return array(
		'address' => $address,
		'since'   => lexbunker_mail_coverage_records( $case_id )[ $address ]['since'] ?? '',
	);
}

/**
 * Stops keeping an address for a case.
 *
 * @param WP_REST_Request $request The request, with the `case` and `address`.
 * @return array{address: string}
 */
function lexbunker_route_mail_unkeep( WP_REST_Request $request ): array {
	lexbunker_mail_unkeep_address( (int) $request['case'], (string) $request['address'] );
	return array( 'address' => strtolower( trim( (string) $request['address'] ) ) );
}

/**
 * Sets the case's choices.
 *
 * @param WP_REST_Request $request The request, with the `case` and either choice.
 * @return array{auto: bool, skip_automated: bool}
 */
function lexbunker_route_mail_settings( WP_REST_Request $request ): array {
	$case_id = (int) $request['case'];
	$change  = array();
	foreach ( array( 'auto', 'skip_automated' ) as $name ) {
		if ( null !== $request[ $name ] ) {
			$change[ $name ] = (bool) $request[ $name ];
		}
	}
	lexbunker_mail_keep_save( $case_id, $change );
	$now = lexbunker_mail_keep_settings( $case_id );
	return array(
		'auto'           => $now['auto'],
		'skip_automated' => $now['skip_automated'],
	);
}

/**
 * Whether to update the case now, as lexbunker_mail_auto_claim() says.
 *
 * @param WP_REST_Request $request The request, with the `case`.
 * @return array{due: bool, addresses: list<string>, skip_automated: bool}
 */
function lexbunker_route_mail_auto( WP_REST_Request $request ): array {
	return lexbunker_mail_auto_claim( (int) $request['case'] );
}

/**
 * Takes a case's turn to update by itself, for one asker only. The turn is a
 * row of its own in the options table, whose name the database keeps unique:
 * the first asker inserts it, and after that an asker takes it only by
 * changing the time it holds from the one it read, so of two that read the
 * same time one changes it and the other changes nothing. Reading and then
 * writing, as lexbunker_mail_keep_save() does, cannot promise that.
 *
 * @param int $case_id The case.
 * @param int $now     The time of asking, as a Unix time.
 * @return bool Whether this asker has the turn.
 */
function lexbunker_mail_auto_turn( int $case_id, int $now ): bool {
	global $wpdb;
	$name = LEXBUNKER_MAIL_AUTO_TURN . $case_id;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the options API reads, then writes; the turn needs one statement that either changes the row or does not.
	if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", $name, (string) $now ) ) ) {
		return true;
	}
	$was = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	if ( null === $was || $now - (int) $was < LEXBUNKER_MAIL_AUTO_MINUTES * MINUTE_IN_SECONDS ) {
		return false;
	}
	$took = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, $was ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
	return 1 === (int) $took;
}
