<?php
/**
 * The mail tools an agent reads a case's messages with: a filtered list,
 * one conversation, and how much of a mailbox the case holds. They read the
 * messages a person added to the case and what the Mail screen wrote down
 * (includes/mail-coverage.php); none reaches Mail itself.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Messages the list answers with when no limit is given. */
const LEXBUNKER_EMAILS_LIMIT = 25;

/** The most messages the list answers with at once. */
const LEXBUNKER_EMAILS_MAX = 100;

/** Who on a message an address is looked for. */
const LEXBUNKER_EMAIL_ROLES = array( 'from', 'to', 'cc', 'any' );

/** The kinds of record the list holds: every message, or those with a file attached. */
const LEXBUNKER_EMAIL_KINDS = array( 'mail', 'attachments' );

/** A day as the date filters take it. */
const LEXBUNKER_EMAIL_DAY = '/^\d{4}-\d{2}-\d{2}$/';

/**
 * The tools, by ability name, for lexbunker_tools() to offer with the rest.
 *
 * @param array $case The `case` property every tool takes.
 * @return array<string, array>
 */
function lexbunker_mail_tools( array $case ): array {
	return array(
		'lexbunker/emails'         => array(
			'label'            => __( 'Mail messages', 'lexbunker' ),
			'description'      => 'The mail messages a person added to the case, oldest first, found by who is on them (`address`, or `name` when only the name is known, each with `role`), the days, the words of the subject, whether they have a file attached, and the words in them. This is the tool for everything from or to a person; to find where a phrase is used, in mail and court papers alike, use the search tool. The answer starts with `total`, and `limit` and `offset` reach the rest. Each row has who it is from, to, cc and bcc (every person, a name and an address), its thread_id, whether its parent is missing from the case, whether it was answered (reply_status: replied, no_reply_on_file or unknown, with the reason), and its attachments (name, file, pages, text_readable; `stored` is false for one that is only listed, and `not_stored` says why: not a PDF, or not downloaded in Mail). With `text`, a message is found by its subject, its body and the words of its attachments, and each row says where (`matched_in`); `unread_attachments` counts the attachments among the messages searched that have no words in the record, which were not searched, so a phrase missing from them is not known to be missing. This is only mail added to the case: to know whether the case holds all of an address\'s mail, use the email-coverage tool.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'address'           => array(
						'type'        => 'string',
						'description' => 'An email address, or `*@domain` for everyone at a domain. Several may be given with commas between them.',
					),
					'role'              => array(
						'type'        => 'string',
						'enum'        => LEXBUNKER_EMAIL_ROLES,
						'description' => 'Where the address or the name is on the message: from, to, cc, or any (the default, which includes bcc).',
					),
					'name'              => array(
						'type'        => 'string',
						'description' => 'A person\'s name or part of it, in any case of letter: the messages that have, in `role`, a person whose name and address together hold every word given. It is not looked for in the subject or the body.',
					),
					'subject'           => array(
						'type'        => 'string',
						'description' => 'Words to find in the subject alone: every word, in any order, or as an exact phrase when in double quotes.',
					),
					'since'             => array(
						'type'        => 'string',
						'description' => 'First day sent, yyyy-mm-dd.',
					),
					'until'             => array(
						'type'        => 'string',
						'description' => 'Last day sent, yyyy-mm-dd.',
					),
					'kind'              => array(
						'type'        => 'string',
						'enum'        => LEXBUNKER_EMAIL_KINDS,
						'description' => 'mail for every message (the default), or attachments for the messages that have a file attached.',
					),
					'exclude_automated' => array(
						'type'        => 'boolean',
						'description' => 'Leave out what a machine sent: auto-replies, bulk and list mail, delivery failures and replies to calendar invitations.',
					),
					'text'              => array(
						'type'        => 'string',
						'description' => 'A phrase to find in the subject, the body or the words of the attachments, in any case of letter. A person\'s name given here finds every message that mentions them, in a signature or a quoted reply too; for the messages they sent or were sent, use `name`.',
					),
					'limit'             => array(
						'type'        => 'integer',
						'description' => 'How many rows to answer with, at most ' . LEXBUNKER_EMAILS_MAX . '. ' . LEXBUNKER_EMAILS_LIMIT . ' when left out.',
					),
					'offset'            => array(
						'type'        => 'integer',
						'description' => 'How many matching messages to skip, for the next page.',
					),
					'case'              => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_emails',
		),
		'lexbunker/email-thread'   => array(
			'label'            => __( 'Mail thread', 'lexbunker' ),
			'description'      => 'Every message of one conversation in the case, oldest first, in full: who is on each, what was attached, whether it was answered; an attachment that is listed but not kept has `stored` false and `not_stored` says why. `missing_parent` is true when the conversation has a message that answers one the case does not hold, so the case may lack earlier mail. Name the conversation by its `thread_id`, or by the `file` of any message in it.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'thread_id' => array(
						'type'        => 'string',
						'description' => 'The thread_id a row of the emails tool gives.',
					),
					'file'      => array(
						'type'        => 'string',
						'description' => 'The file of a message, in place of the thread_id.',
					),
					'case'      => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_email_thread',
		),
		'lexbunker/email-coverage' => array(
			'label'            => __( 'Mail coverage', 'lexbunker' ),
			'description'      => 'For each address the person has searched Mail for: how many messages Mail held (mailbox_matches, null when never counted: unknown is not zero), how many the case holds (messages_added), the gap between them, the day of the last message in the case, `attachments_not_stored` (attachments of those messages that are only listed, so their contents are not in the case), and when the person last looked through what Mail found (reviewed_at). When `since` is a day, the person keeps only the mail of that address from that day on, and both counts and `complete` speak only of messages sent on or after it: older mail may be missing on purpose. Say there is nothing after a date only for an address with complete: true; any other row means the case may be missing mail. This tool does not read Mail; it reads what the person\'s own searches wrote down.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'address' => array(
						'type'        => 'string',
						'description' => 'One address or `*@domain`. Leave out for every address the person has searched for.',
					),
					'case'    => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_email_coverage',
		),
	);
}

/**
 * The addresses a filter names, in the form lexbunker_mail_is() takes:
 * `*@example.test` is the domain `@example.test`.
 *
 * @param string $said What was asked.
 * @return list<string>|WP_Error
 */
function lexbunker_mail_filter_who( string $said ) {
	return lexbunker_mail_who( (string) preg_replace( '/(^|[\s,;])\*@/', '$1@', $said ) );
}

/**
 * The people on a message in some roles, each a name and an address.
 *
 * @param array    $row   The message, as lexbunker_mail_case_index() gives it.
 * @param string[] $roles `from`, `to`, `cc`, and `bcc`.
 * @return list<array{name: string, address: string}>
 */
function lexbunker_mail_row_people( array $row, array $roles ): array {
	$people = in_array( 'from', $roles, true ) ? array( $row['from'] ) : array();
	foreach ( array( 'to', 'cc', 'bcc' ) as $role ) {
		$people = in_array( $role, $roles, true ) ? array_merge( $people, $row[ $role ] ) : $people;
	}
	return $people;
}

/**
 * Whether one of the addresses is on a message in one of the roles.
 *
 * @param array    $row   The message, as lexbunker_mail_case_index() gives it.
 * @param string[] $who   The addresses and domains, as lexbunker_mail_who() gives them.
 * @param string[] $roles `from`, `to`, `cc`, and `bcc`.
 *
 * @return bool
 */
function lexbunker_mail_row_has( array $row, array $who, array $roles ): bool {
	foreach ( lexbunker_mail_row_people( $row, $roles ) as $person ) {
		if ( '' !== $person['address'] && lexbunker_mail_is( strtolower( $person['address'] ), $who ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a message has, in one of the roles, a person whose name and
 * address together hold every word of a name, in any order and any case of
 * letter: "Sam Poe" is found in "Samuel R. Poe, Esq." and in
 * "sam.poe@example.test". The words must all be one person's.
 *
 * @param array    $row   The message, as lexbunker_mail_case_index() gives it.
 * @param string[] $words The words of the name, in small letters.
 * @param string[] $roles `from`, `to`, `cc`, and `bcc`.
 *
 * @return bool
 */
function lexbunker_mail_row_names( array $row, array $words, array $roles ): bool {
	foreach ( lexbunker_mail_row_people( $row, $roles ) as $person ) {
		$said = mb_strtolower( $person['name'] . ' ' . $person['address'] );
		if ( ! array_filter( $words, static fn ( string $word ): bool => ! str_contains( $said, $word ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A message as the tools give it: everyone on it, what was attached,
 * its conversation and whether it was answered.
 *
 * @param array $row The message, as lexbunker_mail_case_index() gives it.
 * @return array<string, mixed>
 */
function lexbunker_mail_tool_row( array $row ): array {
	$out = array(
		'file'           => $row['file'],
		'date'           => $row['date'],
		'sent'           => $row['sent'],
		'subject'        => $row['subject'],
		'from'           => $row['from'],
		'to'             => $row['to'],
		'cc'             => $row['cc'],
		'bcc'            => $row['bcc'],
		'automated'      => $row['automated'],
		'attachments'    => $row['attachments'],
		'thread_id'      => $row['thread_id'],
		'missing_parent' => $row['missing_parent'],
	);
	if ( $row['missing_parent'] ) {
		$out['missing_parent_reason'] = $row['missing_parent_reason'];
		$out['missing_parent_ids']    = $row['missing_parent_ids'];
	}
	$out += array(
		'reply_status' => $row['reply_status'],
		'replied_by'   => $row['replied_by'],
		'replied_at'   => $row['replied_at'],
	);
	return '' === $row['reply_unknown_reason'] ? $out : $out + array( 'reply_unknown_reason' => $row['reply_unknown_reason'] );
}

/**
 * Of the messages given, those whose subject, body or attachment words hold
 * a phrase, as one run of words in any case of letter. Each comes with
 * `matched_in`: `subject`, `body` and `attachment: <name>`. The body is what
 * follows the headers on the message's page.
 *
 * @param list<array> $rows The messages.
 * @param string      $phrase The phrase.
 * @return list<array> The messages that hold it, each with `matched_in`.
 */
function lexbunker_mail_text_found( array $rows, string $phrase ): array {
	$squash = static fn ( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	$needle = $squash( $phrase );
	$has    = static fn ( string $text ): bool => '' !== $needle && false !== mb_stripos( $squash( $text ), $needle );
	$out    = array();
	foreach ( $rows as $row ) {
		$matched = $has( $row['subject'] ) ? array( 'subject' ) : array();
		$page    = (string) ( lexbunker_page( $row['id'], 1 )['body'] ?? '' );
		$parts   = preg_split( '/\r?\n\r?\n/', $page, 2 );
		if ( $has( (string) ( $parts[1] ?? '' ) ) ) {
			$matched[] = 'body';
		}
		foreach ( $row['attachments'] as $file ) {
			if ( $file['paper'] && $has( implode( "\n", lexbunker_page_bodies( $file['paper'] ) ) ) ) {
				$matched[] = 'attachment: ' . $file['name'];
			}
		}
		if ( $matched ) {
			$out[] = $row + array( 'matched_in' => $matched );
		}
	}
	return $out;
}

/**
 * The messages of a case that pass the filters the emails tool takes:
 * `address` and `name`, each in `role`; `since` and `until`; `subject`;
 * `kind`; and `exclude_automated`.
 *
 * @param list<array> $index  The messages.
 * @param mixed       $input  The tool's input.
 * @return list<array>|WP_Error
 */
function lexbunker_mail_filtered( array $index, $input ) {
	$input = (array) $input;
	$role  = (string) ( $input['role'] ?? 'any' );
	$kind  = (string) ( $input['kind'] ?? 'mail' );
	$since = (string) ( $input['since'] ?? '' );
	$until = (string) ( $input['until'] ?? '' );
	if ( ! in_array( $role, LEXBUNKER_EMAIL_ROLES, true ) ) {
		return new WP_Error( 'lexbunker_bad_role', 'role is one of ' . implode( ', ', LEXBUNKER_EMAIL_ROLES ) . '.' );
	}
	if ( ! in_array( $kind, LEXBUNKER_EMAIL_KINDS, true ) ) {
		return new WP_Error( 'lexbunker_kind_not_searched', sprintf( 'This tool lists %s. "%s" was not searched, so an empty answer would mean nothing.', implode( ' and ', LEXBUNKER_EMAIL_KINDS ), $kind ) );
	}
	foreach ( array(
		'since' => $since,
		'until' => $until,
	) as $name => $day ) { // phpcs:ignore WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		if ( '' !== $day && 1 !== preg_match( LEXBUNKER_EMAIL_DAY, $day ) ) {
			return new WP_Error( 'lexbunker_bad_date', "{$name} is a day written yyyy-mm-dd." );
		}
	}
	$said = trim( (string) ( $input['address'] ?? '' ) );
	$who  = '' === $said ? array() : lexbunker_mail_filter_who( $said );
	if ( is_wp_error( $who ) ) {
		return $who;
	}
	$roles = 'any' === $role ? array( 'from', 'to', 'cc', 'bcc' ) : array( $role );
	$names = array_values( array_filter( preg_split( '/[\s,]+/u', mb_strtolower( (string) ( $input['name'] ?? '' ) ) ), 'strlen' ) );
	// The subject is searched as a paper's title is: every word, and words in double quotes as a phrase.
	$about = lexbunker_search_terms( (string) ( $input['subject'] ?? '' ) );
	return array_values(
		array_filter(
			$index,
			static fn ( array $row ): bool => ( ! $who || lexbunker_mail_row_has( $row, $who, $roles ) )
				&& ( ! $names || lexbunker_mail_row_names( $row, $names, $roles ) )
				&& lexbunker_search_title( $row['subject'], $about )
				&& ( '' === $since || $row['date'] >= $since )
				&& ( '' === $until || $row['date'] <= $until )
				&& ( 'attachments' !== $kind || $row['attachments'] )
				&& ( empty( $input['exclude_automated'] ) || ! $row['automated'] )
		)
	);
}

/**
 * The mail of a case, filtered: `total` messages pass; `offset` and `limit`
 * say which are in `rows`; with `text`, `unread_attachments` counts the
 * attachments of the messages that passed the other filters that have no
 * words in the record, which the phrase was not looked for in.
 *
 * @param mixed $input The tool's input.
 * @return array|WP_Error
 */
function lexbunker_tool_emails( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$found = lexbunker_mail_filtered( lexbunker_mail_case_index( $case['id'] ), $input );
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	$text  = trim( (string) ( $input['text'] ?? '' ) );
	$extra = array();
	if ( '' !== $text ) {
		$unread = 0;
		foreach ( $found as $row ) {
			$unread += count( array_filter( array_column( $row['attachments'], 'text_readable' ), static fn ( bool $readable ): bool => ! $readable ) );
		}
		$extra = array( 'unread_attachments' => $unread );
		$found = lexbunker_mail_text_found( $found, $text );
	}
	$offset = max( 0, (int) ( $input['offset'] ?? 0 ) );
	$limit  = min( LEXBUNKER_EMAILS_MAX, max( 1, (int) ( $input['limit'] ?? LEXBUNKER_EMAILS_LIMIT ) ) );
	return array(
		'total'  => count( $found ),
		'offset' => $offset,
		'limit'  => $limit,
	) + $extra + array(
		'rows' => array_map(
			static fn ( array $row ): array => lexbunker_mail_tool_row( $row ) + ( isset( $row['matched_in'] ) ? array( 'matched_in' => $row['matched_in'] ) : array() ),
			array_slice( $found, $offset, $limit )
		),
	);
}

/**
 * One conversation of a case, oldest first.
 *
 * @param mixed $input The tool's input: `thread_id`, or the `file` of a message in it.
 * @return array|WP_Error
 */
function lexbunker_tool_email_thread( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$thread = trim( (string) ( $input['thread_id'] ?? '' ) );
	$file   = trim( (string) ( $input['file'] ?? '' ) );
	if ( '' === $thread && '' === $file ) {
		return new WP_Error( 'lexbunker_which_thread', 'Say which conversation: its thread_id, or the file of a message in it.' );
	}
	$index = lexbunker_mail_case_index( $case['id'] );
	foreach ( '' === $thread ? $index : array() as $row ) {
		$thread = strtolower( $row['file'] ) === strtolower( $file ) ? $row['thread_id'] : $thread;
	}
	$rows = array_values( array_filter( $index, static fn ( array $row ): bool => $row['thread_id'] === $thread ) );
	if ( ! $rows ) {
		return new WP_Error( 'lexbunker_no_thread', '' !== $file && '' === (string) ( $input['thread_id'] ?? '' ) ? "No message in this case's mail is called \"{$file}\"." : 'No conversation in this case has that thread_id.' );
	}
	return array(
		'thread_id'      => $thread,
		'messages'       => count( $rows ),
		'missing_parent' => (bool) array_filter( array_column( $rows, 'missing_parent' ) ),
		'rows'           => array_map( 'lexbunker_mail_tool_row', $rows ),
	);
}

/**
 * How much of Mail the case holds, for each address the Mail screen has
 * counted or the person has added messages by.
 *
 * @param mixed $input The tool's input: `address`, or none for every one.
 * @return array|WP_Error
 */
function lexbunker_tool_email_coverage( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$records = lexbunker_mail_coverage_records( $case['id'] );
	$said    = trim( (string) ( is_array( $input ) ? ( $input['address'] ?? '' ) : '' ) );
	$list    = array_keys( $records );
	if ( '' !== $said ) {
		$who = lexbunker_mail_filter_who( $said );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$list = $who;
	}
	sort( $list );
	$index = lexbunker_mail_case_index( $case['id'] );
	$rows  = array_map( static fn ( string $address ): array => lexbunker_mail_coverage_row( $index, $address, $records[ $address ] ?? null ), $list );
	return array(
		'addresses' => count( $rows ),
		'complete'  => count( array_filter( array_column( $rows, 'complete' ) ) ),
		'gap'       => count( array_filter( array_column( $rows, 'coverage' ), static fn ( string $state ): bool => 'gap' === $state ) ),
		'unknown'   => count( array_filter( array_column( $rows, 'coverage' ), static fn ( string $state ): bool => 'unknown' === $state ) ),
		'rows'      => $rows,
	);
}

/**
 * What the document tool adds when the paper is a mail message: who is on
 * it, what was attached, its conversation and whether it was answered.
 *
 * @param int   $case_id The case.
 * @param array $paper   The paper, as lexbunker_paper_row() gives it.
 * @return array<string, mixed> Nothing for a paper that is not a message.
 */
function lexbunker_mail_read_facts( int $case_id, array $paper ): array {
	if ( ! $paper['mail'] ) {
		return array();
	}
	foreach ( lexbunker_mail_case_index( $case_id ) as $row ) {
		if ( $row['id'] === $paper['id'] ) {
			return array_diff_key( lexbunker_mail_tool_row( $row ), array_flip( array( 'file', 'sent', 'subject', 'date' ) ) );
		}
	}
	return array();
}
