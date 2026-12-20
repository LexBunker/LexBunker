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
 * @return array<string, array{matches: int|null, exact: bool, roles: list<string>, counted_at: string, reviewed_at: string}> By address or domain (`@example.test`), in small letters.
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
			'counted_at'  => (string) ( $one['counted_at'] ?? '' ),
			'reviewed_at' => (string) ( $one['reviewed_at'] ?? '' ),
		);
	}
	return $out;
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
 * Writes down what a search of Mail found. Only a search with no days and
 * no word, for one address or domain, counts messages: anything narrower
 * counts only part of what Mail holds.
 *
 * @param int        $case_id The case.
 * @param array      $asked   What was asked: `address`, `roles`, `since`, `until` and `keyword`.
 * @param array|null $found   What the search found, with `messages` and `more`; null when the search failed. A message marked `refused` is not counted: the case will never hold it.
 */
function lexbunker_mail_note_search( int $case_id, array $asked, ?array $found ): void {
	$address = lexbunker_mail_single_address( (string) $asked['address'] );
	$narrow  = '' !== trim( (string) $asked['since'] . (string) $asked['until'] . (string) $asked['keyword'] );
	if ( '' === $address || $narrow || null === $found ) {
		return;
	}
	$now                 = ( new DateTimeImmutable( 'now', lexbunker_mail_zone() ) )->format( 'Y-m-d\TH:i:sP' );
	$records             = lexbunker_mail_coverage_stored( $case_id );
	$records[ $address ] = array(
		'matches'     => count( array_filter( $found['messages'], static fn ( array $message ): bool => empty( $message['refused'] ) ) ),
		'exact'       => ! $found['more'],
		'roles'       => array_values( array_intersect( LEXBUNKER_MAIL_ROLES, (array) $asked['roles'] ) ),
		'counted_at'  => $now,
		'reviewed_at' => $now,
	);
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
 * @param list<array>                                                                                              $index  The case's messages, as lexbunker_mail_case_index() gives them.
 * @param string                                                                                                   $address The address or domain.
 * @param array{matches: int|null, exact: bool, roles: list<string>, counted_at: string, reviewed_at: string}|null $record What was recorded of it.
 * @return array<string, mixed>
 */
function lexbunker_mail_coverage_row( array $index, string $address, ?array $record ): array {
	$roles = $record['roles'] ?? LEXBUNKER_MAIL_ROLES;
	$who   = array( $address );
	$added = 0;
	$last  = null;
	$bare  = 0;
	foreach ( $index as $row ) {
		if ( lexbunker_mail_row_has( $row, $who, $roles ) ) {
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
