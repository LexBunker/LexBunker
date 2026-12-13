<?php
/**
 * Which messages of a case belong to one conversation, which of them name an
 * earlier message the case does not hold, and which were answered.
 *
 * A conversation is every message joined to another by what each says it
 * answers (its In-Reply-To and References), whether or not the message
 * named is in the case. Nothing is guessed from a subject, except that a
 * message whose subject says "Re:" and which names nothing is flagged as
 * answering something the case lacks.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Why a message has no known parent: it names one the case lacks. */
const LEXBUNKER_MAIL_PARENT_NAMED = 'referenced';

/** Why a message has no known parent: its subject says "Re:" and it names none. */
const LEXBUNKER_MAIL_PARENT_SUBJECT = 'reply_subject';

/** A message's reply status: a later message of its conversation, from another address, answers it. */
const LEXBUNKER_MAIL_REPLIED = 'replied';

/** A message's reply status: its conversation is whole and nobody answered. */
const LEXBUNKER_MAIL_NO_REPLY = 'no_reply_on_file';

/** A message's reply status: the record cannot say. */
const LEXBUNKER_MAIL_REPLY_UNKNOWN = 'unknown';

/**
 * The conversations of a set of messages: for each message, the name of its
 * conversation, which is the short name of the Message-ID of the earliest
 * message of it the case holds.
 *
 * @param list<array> $rows The messages, oldest first, each with `key`, `in_reply_to` and `references`.
 * @return array<int, string> The name of each message's conversation, by the message's index in `$rows`.
 */
function lexbunker_mail_conversations( array $rows ): array {
	$parent = array();
	$top    = static function ( string $id ) use ( &$parent, &$top ): string {
		$parent[ $id ] ??= $id;
		if ( $parent[ $id ] !== $id ) {
			$parent[ $id ] = $top( $parent[ $id ] );
		}
		return $parent[ $id ];
	};
	foreach ( $rows as $row ) {
		foreach ( array_filter( array_merge( array( $row['in_reply_to'] ), $row['references'] ) ) as $named ) {
			$parent[ $top( $named ) ] = $top( $row['key'] );
		}
		$top( $row['key'] );
	}
	// Rows are oldest first, so the first message of a conversation to be seen is its earliest.
	$names = array();
	$out   = array();
	foreach ( $rows as $at => $row ) {
		$root             = $top( $row['key'] );
		$names[ $root ] ??= lexbunker_mailbox_id( $row['key'] );
		$out[ $at ]       = $names[ $root ];
	}
	return $out;
}

/**
 * The messages with each one's conversation (`thread_id`), whether it
 * answers a message the case lacks (`missing_parent`, with `missing_parent_ids`
 * and `missing_parent_reason`), and whether it was answered: `reply_status`
 * is `replied` when a later message of the conversation is from another
 * address and was not sent by a machine (`replied_by`, `replied_at`),
 * `no_reply_on_file` when the conversation is whole and nobody answered, and
 * `unknown` (`reply_unknown_reason`) when the record cannot say: the sender
 * is not known, or the conversation has a message whose parent is missing,
 * so the answer may be in what the case lacks.
 *
 * @param list<array> $rows The messages, oldest first, as lexbunker_mail_case_index() builds them before this.
 * @return list<array> The same messages with those keys added.
 */
function lexbunker_mail_threaded( array $rows ): array {
	$threads = lexbunker_mail_conversations( $rows );
	$held    = array_flip( array_column( $rows, 'key' ) );
	$first   = array();
	foreach ( $threads as $at => $thread ) {
		$first[ $thread ] ??= $at;
	}
	$gapped = array();
	foreach ( $rows as $at => $row ) {
		$named   = array_values( array_filter( array_unique( array_merge( array( $row['in_reply_to'] ), $row['references'] ) ) ) );
		$missing = array_values( array_filter( $named, static fn ( string $id ): bool => ! isset( $held[ $id ] ) ) );
		$reason  = '';
		if ( $missing ) {
			$reason = LEXBUNKER_MAIL_PARENT_NAMED;
		} elseif ( ! $named && 1 === preg_match( LEXBUNKER_MAIL_REPLY_SUBJECT, $row['subject'] ) && $first[ $threads[ $at ] ] === $at ) {
			$reason = LEXBUNKER_MAIL_PARENT_SUBJECT;
		}
		$rows[ $at ]              += array(
			'thread_id'             => $threads[ $at ],
			'missing_parent'        => '' !== $reason,
			'missing_parent_ids'    => $missing,
			'missing_parent_reason' => $reason,
		);
		$gapped[ $threads[ $at ] ] = ( $gapped[ $threads[ $at ] ] ?? false ) || '' !== $reason;
	}
	$total = count( $rows );
	foreach ( $rows as $at => $row ) {
		$sender  = strtolower( $row['from']['address'] );
		$replier = null;
		for ( $later = $at + 1; '' !== $sender && $later < $total; $later++ ) {
			$then = $rows[ $later ];
			if ( $then['thread_id'] === $row['thread_id'] && ! $then['automated'] && '' !== $then['from']['address'] && strtolower( $then['from']['address'] ) !== $sender ) {
				$replier = $then;
				break;
			}
		}
		$why = '';
		if ( $replier ) {
			$status = LEXBUNKER_MAIL_REPLIED;
		} elseif ( '' === $sender ) {
			$status = LEXBUNKER_MAIL_REPLY_UNKNOWN;
			$why    = 'sender_unknown';
		} elseif ( $gapped[ $row['thread_id'] ] ) {
			$status = LEXBUNKER_MAIL_REPLY_UNKNOWN;
			$why    = 'thread_has_missing_parents';
		} else {
			$status = LEXBUNKER_MAIL_NO_REPLY;
		}
		$rows[ $at ]['reply_status']         = $status;
		$rows[ $at ]['replied_by']           = $replier ? $replier['from'] : null;
		$rows[ $at ]['replied_at']           = $replier ? $replier['sent'] : null;
		$rows[ $at ]['reply_unknown_reason'] = $why;
	}
	return $rows;
}
