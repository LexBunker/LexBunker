<?php
/**
 * How much of a mailbox a case holds, address by address.
 *
 * Whenever the Mail screen searches for one address or domain with nothing
 * to narrow the search, it writes down how many messages Mail held and when
 * the person looked through them. The agent's tools never reach Mail
 * (lexbunker_can_mail()); they read only this record, so an address Mail
 * was never asked about is unknown, which is not the same as none.
 *
 * A kept address may carry a first day (`since`): Update then adds only its
 * mail sent on or after that day, and both what Mail held and what the case
 * holds are counted from that day on, so mail left out of the case on
 * purpose is not counted as missing.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The roles an address counts in when none was recorded. */
const LEXBUNKER_MAIL_ROLES = array( 'from', 'to', 'cc' );

/**
 * What the Mail screen has recorded of each address of a case.
 *
 * @param int $case_id The case.
 * @return array<string, array{matches: int|null, exact: bool, roles: list<string>, since: string, counted_at: string, reviewed_at: string}> By address or domain (`@example.test`), in small letters. `since` is the first day kept, yyyy-mm-dd, or '' for all of its mail.
 */
function lexbunker_mail_coverage_records( int $case_id ): array {
	$out = array();
	foreach ( (array) get_term_meta( $case_id, 'mail_coverage', true ) as $address => $one ) {
		if ( ! is_array( $one ) ) {
			continue;
		}
		$out[ (string) $address ] = array(
			'matches'     => isset( $one['matches'] ) ? max( 0, (int) $one['matches'] ) : null,
			'exact'       => (bool) ( $one['exact'] ?? false ),
			'roles'       => array_values( array_intersect( LEXBUNKER_MAIL_ROLES, (array) ( $one['roles'] ?? LEXBUNKER_MAIL_ROLES ) ) ),
			'since'       => lexbunker_mail_day( (string) ( $one['since'] ?? '' ) ),
			'counted_at'  => (string) ( $one['counted_at'] ?? '' ),
			'reviewed_at' => (string) ( $one['reviewed_at'] ?? '' ),
		);
	}
	return $out;
}

/**
 * A day as yyyy-mm-dd, when it is one that is on the calendar.
 *
 * @param string $said The day as given.
 * @return string The day, or '' when it is none.
 */
function lexbunker_mail_day( string $said ): string {
	$said = trim( $said );
	return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $said, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $said : '';
}

/**
 * The messages found that were sent on or after a day.
 *
 * @param list<array> $messages The messages, each with `sent` as yyyy-mm-dd hh:mm on Mail's clock.
 * @param string      $since    The first day, yyyy-mm-dd; '' for every message.
 * @return list<array>
 */
function lexbunker_mail_sent_since( array $messages, string $since ): array {
	return '' === $since ? $messages : array_values( array_filter( $messages, static fn ( array $message ): bool => substr( (string) $message['sent'], 0, 10 ) >= $since ) );
}

/**
 * The one address or domain a search was for, when it was for exactly one:
 * what is counted is a single address, so a search for several says nothing
 * of any of them.
 *
 * @param string $address What was typed in the Mail screen.
 * @return string The address in small letters, or '' when it was none or several.
 */
function lexbunker_mail_single_address( string $address ): string {
	$who = lexbunker_mail_who( $address );
	return is_array( $who ) && 1 === count( $who ) ? $who[0] : '';
}

/**
 * The case's coverage as the database holds it now, for a change to it.
 * WordPress keeps a term's meta for the rest of a request once read, and an
 * update spends seconds in Mail between its first read and its write: a
 * change written from that copy would undo an address kept or let go
 * meanwhile by another request.
 *
 * @param int $case_id The case.
 * @return array<string, mixed> The records as stored, by address.
 */
function lexbunker_mail_coverage_stored( int $case_id ): array {
	wp_cache_delete( $case_id, 'term_meta' );
	return (array) get_term_meta( $case_id, 'mail_coverage', true );
}

/**
 * Writes down what a search of Mail found. Only a search with no last day
 * and no word, for one address or domain, counts messages: anything
 * narrower counts only part of what Mail holds. For an address kept from a
 * first day, only the messages found from that day on are counted, and a
 * search that began after that day counts nothing; the day itself stays.
 * When Mail held more than a search lists, the count is still whole if the
 * oldest message listed is from before the first day.
 *
 * @param int        $case_id The case.
 * @param array      $asked   What was asked: `address`, `roles`, `since`, `until` and `keyword`.
 * @param array|null $found   What the search found, with `messages` and `more`; null when the search failed. A message marked `refused` is not counted: the case will never hold it.
 */
function lexbunker_mail_note_search( int $case_id, array $asked, ?array $found ): void {
	$address = lexbunker_mail_single_address( (string) $asked['address'] );
	$records = lexbunker_mail_coverage_stored( $case_id );
	$first   = lexbunker_mail_day( (string) ( $records[ $address ]['since'] ?? '' ) );
	$began   = trim( (string) $asked['since'] );
	$narrow  = '' !== trim( (string) $asked['until'] . (string) $asked['keyword'] ) || ( '' !== $began && ( '' === $first || $began > $first ) );
	if ( '' === $address || $narrow || null === $found ) {
		return;
	}
	$counted             = lexbunker_mail_sent_since( $found['messages'], $first );
	$oldest              = $found['messages'] ? substr( (string) end( $found['messages'] )['sent'], 0, 10 ) : '';
	$now                 = ( new DateTimeImmutable( 'now', lexbunker_mail_zone() ) )->format( 'Y-m-d\TH:i:sP' );
	$records[ $address ] = array(
		'matches'     => count( array_filter( $counted, static fn ( array $message ): bool => empty( $message['refused'] ) ) ),
		'exact'       => ! $found['more'] || ( '' !== $first && '' !== $oldest && $oldest < $first ),
		'roles'       => array_values( array_intersect( LEXBUNKER_MAIL_ROLES, (array) $asked['roles'] ) ),
		'counted_at'  => $now,
		'reviewed_at' => $now,
	) + ( '' === $first ? array() : array( 'since' => $first ) );
	update_term_meta( $case_id, 'mail_coverage', wp_slash( $records ) );
}

/**
 * Writes down that the person added messages found by an address: it was
 * looked through now. Nothing is counted; an address never counted stays
 * unknown.
 *
 * @param int    $case_id The case.
 * @param string $address What was typed in the Mail screen.
 */
function lexbunker_mail_note_review( int $case_id, string $address ): void {
	$address = lexbunker_mail_single_address( $address );
	if ( '' === $address ) {
		return;
	}
	$records                            = lexbunker_mail_coverage_stored( $case_id );
	$records[ $address ]                = (array) ( $records[ $address ] ?? array() );
	$records[ $address ]['reviewed_at'] = ( new DateTimeImmutable( 'now', lexbunker_mail_zone() ) )->format( 'Y-m-d\TH:i:sP' );
	update_term_meta( $case_id, 'mail_coverage', wp_slash( $records ) );
}

/**
 * What the case holds of one address's mail beside what Mail held when it
 * was counted. `mailbox_matches` is null until counted, and `gap` with it;
 * zero is a count. `gap` is Mail's count less the case's and is not
 * clamped: a negative number says the case holds more than was counted.
 * When Mail held more than a search shows (`mailbox_matches_exact` false)
 * the count is a floor: a shortfall against it is real, and no more is
 * known than that.
 *
 * `complete` is the one claim an agent may lean on to say nothing is
 * missing: the address was counted in full, the case holds that many, and a
 * person looked through what was found.
 *
 * For an address kept from a first day (`since`), the messages the case
 * holds are counted from that day on, as Mail's count is; messages from
 * before it stay in the case and are not counted here.
 *
 * @param list<array>                                                                                                             $index  The case's messages, as lexbunker_mail_case_index() gives them.
 * @param string                                                                                                                  $address The address or domain.
 * @param array{matches: int|null, exact: bool, roles: list<string>, since: string, counted_at: string, reviewed_at: string}|null $record What was recorded of it.
 * @return array<string, mixed>
 */
function lexbunker_mail_coverage_row( array $index, string $address, ?array $record ): array {
	$roles = $record['roles'] ?? LEXBUNKER_MAIL_ROLES;
	$since = (string) ( $record['since'] ?? '' );
	$who   = array( $address );
	$added = 0;
	$last  = null;
	$bare  = 0;
	foreach ( $index as $row ) {
		if ( ( '' === $since || $row['date'] >= $since ) && lexbunker_mail_row_has( $row, $who, $roles ) ) {
			++$added;
			$bare += count( array_filter( array_column( $row['attachments'], 'stored' ), static fn ( bool $stored ): bool => ! $stored ) );
			$last  = null === $last || $row['date'] > $last ? $row['date'] : $last;
		}
	}
	$matches = $record['matches'] ?? null;
	$exact   = (bool) ( $record['exact'] ?? false );
	$gap     = null === $matches ? null : $matches - $added;
	$state   = 'unknown';
	if ( null !== $gap && $gap > 0 ) {
		$state = 'gap';
	} elseif ( null !== $gap && $exact ) {
		$state = 'covered';
	}
	$reviewed = '' !== ( $record['reviewed_at'] ?? '' ) ? $record['reviewed_at'] : null;
	return array(
		'address'                => $address,
		'since'                  => '' === $since ? null : $since,
		'coverage'               => $state,
		'mailbox_matches'        => $matches,
		'mailbox_matches_exact'  => null === $matches ? null : $exact,
		'messages_added'         => $added,
		'gap'                    => $gap,
		'last_message_date'      => $last,
		'attachments_not_stored' => $bare,
		'counted_at'             => '' !== ( $record['counted_at'] ?? '' ) ? $record['counted_at'] : null,
		'reviewed_at'            => $reviewed,
		'complete'               => 'covered' === $state && null !== $reviewed,
	);
}
