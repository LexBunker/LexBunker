<?php
/**
 * A mailbox a person exported, read where it is: one `.mbox` file, one
 * `.eml` file, or a folder that holds either, however deep.
 *
 * Every mail program can write one of these, so this is the way in for mail
 * that is not in Apple Mail on this Mac (includes/mail-store.php). It is
 * looked through the same way and under the same rules: nothing is written
 * to the export, nothing asks the network for anything, and what a search
 * finds is handed to whoever asked and forgotten. Only a message a person
 * chooses is kept (lexbunker_keep_message()).
 *
 * An export has no index, so each search reads it from its first message to
 * its last, one message in memory at a time.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** How many letters of a message's mark (lexbunker_mailbox_id()) name it in a list: enough that no two messages of a large mailbox share one. */
const LEXBUNKER_MAILBOX_ID_LENGTH = 12;

/** The line that begins each message of an `.mbox` file: "From ", who sent it, and a date that ends in a year. */
const LEXBUNKER_MBOX_FROM = '/^From \S+.*\b\d{4}\b/';

/** A line of a message that began with "From " and was marked so it would not be read as the start of the next: one mark is taken off. */
const LEXBUNKER_MBOX_QUOTED = '/^>(>*From )/';

/**
 * The addresses a person asked for, from what they typed: whole addresses
 * and whole domains, with commas or spaces between them, in small letters.
 * "sam@example.com, @example.org" is one address and everyone at one domain.
 *
 * @param string $said What was typed.
 * @return list<string>|WP_Error The addresses, and the domains each with its "@" in front.
 */
function lexbunker_mail_who( string $said ) {
	$who = array();
	foreach ( preg_split( '/[\s,;]+/', strtolower( trim( $said ) ), -1, PREG_SPLIT_NO_EMPTY ) as $one ) {
		// "*@example.org" is how a domain is often written; it is the domain "@example.org".
		$one = str_starts_with( $one, '*@' ) ? substr( $one, 1 ) : $one;
		if ( ! preg_match( '/^[^\s@<>,;"]*@[^\s@<>,;"]+\.[^\s@<>,;"]+$/', $one ) ) {
			return new WP_Error( 'lexbunker_mail_address', __( 'Give whole email addresses, such as name@example.com, or a whole domain, such as @example.com.', 'lexbunker' ), array( 'status' => 400 ) );
		}
		$who[] = $one;
	}
	if ( ! $who ) {
		return new WP_Error( 'lexbunker_mail_address', __( 'Give whole email addresses, such as name@example.com, or a whole domain, such as @example.com.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	return array_values( array_unique( $who ) );
}

/**
 * Whether an address is one of those asked for: the same address, whatever
 * the case of its letters, or an address at a domain that was asked for
 * whole. "roe@example.com" is not "monroe@example.com", and "@example.com"
 * is not "@mail.example.com".
 *
 * @param string   $address The address, in small letters.
 * @param string[] $who     What was asked for, as lexbunker_mail_who() gives it.
 *
 * @return bool
 */
function lexbunker_mail_is( string $address, array $who ): bool {
	foreach ( $who as $one ) {
		if ( '@' === $one[0] ? str_ends_with( $address, $one ) : $address === $one ) {
			return true;
		}
	}
	return false;
}

/**
 * Messages found, counted by each address asked for that is on them: how
 * many there are, how many the case already holds, how many Mail has not
 * downloaded to this Mac, and the first and last day among them. A message
 * on which two of the addresses appear counts once for each; for one address
 * the count is what a search of that address alone finds. The busiest
 * address comes first.
 *
 * @param array    $messages The messages, as lexbunker_mail_find() or lexbunker_mailbox_find() gives them.
 * @param string[] $who      What was asked for, as lexbunker_mail_who() gives it.
 * @param array    $held     The messages the case holds, as lexbunker_mail_keys() gives them.
 * @return list<array{address: string, messages: int, in_case: int, absent: int, first: string, last: string}>
 */
function lexbunker_mail_by_address( array $messages, array $who, array $held ): array {
	$rows = array();
	foreach ( $messages as $message ) {
		foreach ( $message['people'] ?? array() as $address ) {
			if ( ! lexbunker_mail_is( $address, $who ) ) {
				continue;
			}
			$day              = substr( (string) $message['sent'], 0, 10 );
			$row              = $rows[ $address ] ?? array(
				'address'  => $address,
				'messages' => 0,
				'in_case'  => 0,
				'absent'   => 0,
				'first'    => $day,
				'last'     => $day,
			);
			$row['messages'] += 1;
			$row['in_case']  += '' !== $message['key'] && isset( $held[ $message['key'] ] ) ? 1 : 0;
			$row['absent']   += 'absent' === $message['on_disk'] ? 1 : 0;
			$row['first']     = min( $row['first'], $day );
			$row['last']      = max( $row['last'], $day );
			$rows[ $address ] = $row;
		}
	}
	usort( $rows, static fn ( array $a, array $b ): int => array( $b['messages'], $a['address'] ) <=> array( $a['messages'], $b['address'] ) );
	return $rows;
}

/**
 * The files of an export that hold mail, in an order that is the same each
 * time: a `.eml` file is one message; a `.mbox` file, or a file named
 * `mbox` (which is how Apple Mail exports a mailbox, inside a folder named
 * for it), is many.
 *
 * @param string $path The export: a file, or a folder.
 * @return list<string>|WP_Error The files' paths; or why there is nothing to read.
 */
function lexbunker_mailbox_files( string $path ) {
	// A path typed as "~/Desktop/Export" means the folder of whoever runs this site, as it does at a command line.
	$home = (string) getenv( 'HOME' );
	$path = rtrim( '' !== $home && str_starts_with( $path, '~/' ) ? $home . substr( $path, 1 ) : $path, '/' );
	if ( '' === $path || ! is_readable( $path ) ) {
		return new WP_Error( 'lexbunker_mailbox_none', __( 'There is no mailbox file or folder at that path that this site can read. Check the path, then try again.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( is_file( $path ) ) {
		return array( $path );
	}
	$files = array();
	$walk  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
	foreach ( $walk as $file ) {
		$name = strtolower( $file->getFilename() );
		if ( $file->isFile() && '.' !== $name[0] && ( 'mbox' === $name || str_ends_with( $name, '.mbox' ) || str_ends_with( $name, '.eml' ) ) ) {
			$files[] = $file->getPathname();
		}
	}
	sort( $files, SORT_STRING );
	return $files;
}

/**
 * Each message of an export in turn, as it was sent.
 *
 * In an `.mbox` file a message begins at a line that starts "From " after an
 * empty line; a line of a message that itself began "From " was marked with
 * ">" when the file was written, and one mark is taken off again.
 *
 * @param string[] $files The export's files, as lexbunker_mailbox_files() gives them.
 * @return Generator<int, array{raw: string, where: string, stamp: int}> For each message: the message, the file it is in with the byte it begins at, and the moment the file says it arrived (0 when the file says none).
 */
function lexbunker_mailbox_each( array $files ): Generator {
	foreach ( $files as $file ) {
		if ( str_ends_with( strtolower( $file ), '.eml' ) ) {
			yield array(
				'raw'   => (string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file on this computer, read whole because a message is parsed whole.
				'where' => basename( $file ),
				'stamp' => (int) filemtime( $file ),
			);
			continue;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- a mailbox can be larger than memory: it is read a line at a time, and only read.
		$open = fopen( $file, 'rb' );
		if ( ! $open ) {
			continue;
		}
		$name  = 'mbox' === strtolower( basename( $file ) ) ? basename( dirname( $file ) ) : basename( $file );
		$raw   = null;
		$at    = 0;
		$stamp = 0;
		$blank = true;
		while ( true ) {
			$offset = ftell( $open );
			$line   = fgets( $open );
			$starts = false !== $line && $blank && str_starts_with( $line, 'From ' ) && preg_match( LEXBUNKER_MBOX_FROM, $line );
			if ( ( false === $line || $starts ) && null !== $raw && '' !== trim( $raw ) ) {
				yield array(
					'raw'   => (string) preg_replace( '/\r?\n$/', '', $raw ),
					'where' => "{$name} at byte {$at}",
					'stamp' => $stamp,
				);
			}
			if ( false === $line ) {
				break;
			}
			if ( $starts ) {
				$raw   = '';
				$at    = (int) $offset;
				$said  = date_create_immutable( (string) preg_replace( '/^From \S+\s+/', '', trim( $line ) ) );
				$stamp = $said ? $said->getTimestamp() : 0;
			} elseif ( null !== $raw ) {
				$raw .= '>' === $line[0] ? preg_replace( LEXBUNKER_MBOX_QUOTED, '$1', $line ) : $line;
			}
			$blank = '' === rtrim( $line, "\r\n" );
		}
		fclose( $open );
		// phpcs:enable WordPress.WP.AlternativeFunctions
	}
}

/**
 * What a message says of itself in its headers, without its body being
 * read: its Message-ID, when it was sent, who it is from, to and copied to,
 * its subject, and the earlier messages it says it answers.
 *
 * @param string $raw   The message as it was sent.
 * @param int    $stamp The moment the export says it arrived, used when the message carries no date of its own.
 * @return array{key: string, sent: int, from: array{name: string, address: string}, to: list<array>, cc: list<array>, subject: string, refs: list<string>}|null Null for bytes that are not a message: nothing in them says who it is from or to, or when.
 */
function lexbunker_mailbox_envelope( string $raw, int $stamp ): ?array {
	$headers = lexbunker_mime_headers( lexbunker_mime_split( $raw )[0] );
	if ( ! isset( $headers['from'] ) && ! isset( $headers['to'] ) && ! isset( $headers['date'] ) ) {
		return null;
	}
	$from = lexbunker_mime_people( $headers['from'] ?? '' );
	$sent = lexbunker_mime_moment( $headers['date'] ?? '' );
	$key  = lexbunker_mime_key( $raw );
	preg_match_all( '/<([^<>\s]+)>/', ( $headers['references'] ?? '' ) . ' ' . ( $headers['in-reply-to'] ?? '' ), $refs );
	return array(
		'key'     => $key,
		'sent'    => $sent ? $sent->getTimestamp() : $stamp,
		'from'    => $from[0] ?? array(
			'name'    => '',
			'address' => '',
		),
		'to'      => lexbunker_mime_people( $headers['to'] ?? '' ),
		'cc'      => lexbunker_mime_people( $headers['cc'] ?? '' ),
		'subject' => lexbunker_mime_words( $headers['subject'] ?? '' ),
		'refs'    => array_values( array_unique( $refs[1] ) ),
	);
}

/**
 * The short name a list gives a message of an export, made from its
 * Message-ID: the same message has the same name each time the export is
 * read, and in every file of it that holds a copy.
 *
 * @param string $key The Message-ID, without its angle brackets.
 *
 * @return string
 */
function lexbunker_mailbox_id( string $key ): string {
	return substr( sha1( $key ), 0, LEXBUNKER_MAILBOX_ID_LENGTH );
}

/**
 * What an export carries of a message's attachments, as one short mark: the
 * name and size of each part. A part the exporting program had not
 * downloaded is there, named and empty; a later export that carries it
 * gives the message another mark (lexbunker_mailbox_to_complete()).
 *
 * @param array $read The message, as lexbunker_mime_read() gives it.
 *
 * @return string
 */
function lexbunker_mailbox_mark( array $read ): string {
	return sha1( (string) wp_json_encode( array_map( static fn ( array $part ): array => array( $part['name'], strlen( $part['bytes'] ) ), $read['attachments'] ) ) );
}

/**
 * The messages in an export from, to or copied to the addresses asked for,
 * the newest first, for a person to choose among. A message the export
 * holds twice (received in one mailbox, sent from another) is one message
 * here. What an answer quotes of an earlier message is part of the answer,
 * never a message of its own.
 *
 * Each message comes as lexbunker_mail_find() gives one, with these
 * differences: its `id` is the short name lexbunker_mailbox_id() makes, its
 * `box` is the file it was read from, `cc` counts who it is copied to,
 * `on_disk` is always `whole`, and its `mark` is what the export carries of
 * what was attached (lexbunker_mailbox_mark()). A message whose export
 * holds an attachment's part named and empty is added without it, and an
 * update from a later export that carries it gives it the file
 * (lexbunker_mailbox_complete()). Of a message the export holds twice, the
 * first copy is the one read, here and there.
 *
 * Its `thread` is the short name of the earliest message of its
 * conversation. A conversation is every message joined to another by what
 * each says it answers (Message-ID, In-Reply-To and References), whether or
 * not the others are among the messages found: an answer to an answer is in
 * the conversation of the first message even when it names only the second.
 *
 * When the person's own addresses are given, a message from one of them
 * also says whether it was `answered`: whether the export holds a later
 * message in the same conversation from one of the addresses asked for. It
 * is told from the whole export, so an answer is seen whether or not it is
 * among the messages found. On any other message `answered` is null.
 *
 * @param string   $path    The export: a file, or a folder.
 * @param string[] $who     The addresses and domains, as lexbunker_mail_who() gives them.
 * @param string[] $roles   Which of `from`, `to` and `cc` count.
 * @param string   $since   The first day to look in, yyyy-mm-dd; '' for no first day.
 * @param string   $until   The last day, yyyy-mm-dd; '' for none.
 * @param string   $keyword Words the subject or the message's own words must hold, in any case of letter; '' for any message.
 * @param string[] $mine    The person's own addresses, in small letters; none, and no message says whether it was answered.
 * @param string[] $refuse   The addresses a case never takes mail from (lexbunker_mail_never()); a message that names one of them in its From, To or Cc is marked `refused`, and is still listed.
 * @return array{messages: list<array>, more: bool, unread: list<string>}|WP_Error
 *         `unread` names where in the export something stood that is not a message; the rest is read all the same.
 */
function lexbunker_mailbox_find( string $path, array $who, array $roles, string $since = '', string $until = '', string $keyword = '', array $mine = array(), array $refuse = array() ) {
	$roles = array_values( array_intersect( array( 'from', 'to', 'cc' ), $roles ) );
	if ( ! $roles ) {
		return new WP_Error( 'lexbunker_mail_roles', __( 'Choose at least one of From, To and Cc.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$files = lexbunker_mailbox_files( $path );
	if ( is_wp_error( $files ) ) {
		return $files;
	}
	$zone    = lexbunker_mail_zone();
	$day     = static function ( string $said, string $time ) use ( $zone ): ?int {
		$at = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $said ) ? date_create_immutable( "{$said} {$time}", $zone ) : false;
		return $at ? $at->getTimestamp() : null;
	};
	$first   = $day( $since, '00:00:00' );
	$last    = $day( $until, '23:59:59' );
	$keyword = mb_strtolower( trim( $keyword ) );
	$found   = array();
	$unread  = array();
	// Every message of the export, by Message-ID: when it was sent and whether one of the addresses asked for sent it. With `$joined`, this is what conversations and answers are told from; it is forgotten when the search is answered.
	$seen   = array();
	$joined = array();
	$top    = static function ( string $key ) use ( &$joined ): string {
		while ( isset( $joined[ $key ] ) && $joined[ $key ] !== $key ) {
			$joined[ $key ] = $joined[ $joined[ $key ] ] ?? $joined[ $key ];
			$key            = $joined[ $key ];
		}
		return $key;
	};
	foreach ( lexbunker_mailbox_each( $files ) as $one ) {
		$said = lexbunker_mailbox_envelope( $one['raw'], $one['stamp'] );
		if ( ! $said ) {
			$unread[] = $one['where'];
			continue;
		}
		if ( ! isset( $seen[ $said['key'] ] ) ) {
			$seen[ $said['key'] ] = array( $said['sent'], lexbunker_mail_is( $said['from']['address'], $who ) );
			foreach ( $said['refs'] as $ref ) {
				$joined[ $top( $ref ) ] = $top( $said['key'] );
			}
		}
		if ( isset( $found[ $said['key'] ] ) || ( null !== $first && $said['sent'] < $first ) || ( null !== $last && $said['sent'] > $last ) ) {
			continue;
		}
		$as = array_keys(
			array_filter(
				array(
					'from' => in_array( 'from', $roles, true ) && lexbunker_mail_is( $said['from']['address'], $who ),
					'to'   => in_array( 'to', $roles, true ) && array_filter( $said['to'], static fn ( array $p ): bool => lexbunker_mail_is( $p['address'], $who ) ),
					'cc'   => in_array( 'cc', $roles, true ) && array_filter( $said['cc'], static fn ( array $p ): bool => lexbunker_mail_is( $p['address'], $who ) ),
				)
			)
		);
		if ( ! $as ) {
			continue;
		}
		// Only now is the body read: its words for the keyword, and what was attached to be counted.
		$read = lexbunker_mime_read( $one['raw'] );
		if ( '' !== $keyword && false === mb_strpos( mb_strtolower( $said['subject'] . "\n" . $read['text'] ), $keyword ) ) {
			continue;
		}
		$found[ $said['key'] ] = array(
			'id'          => lexbunker_mailbox_id( $said['key'] ),
			'at'          => $said['sent'],
			'sent'        => ( new DateTimeImmutable( '@' . $said['sent'] ) )->setTimezone( $zone )->format( 'Y-m-d H:i' ),
			'from'        => $said['from'],
			'to'          => $said['to'][0] ?? null,
			'others'      => max( 0, count( $said['to'] ) - 1 ),
			'cc'          => count( $said['cc'] ),
			'subject'     => $said['subject'],
			'box'         => (string) preg_replace( '/ at byte \d+$/', '', $one['where'] ),
			'thread'      => '',
			'mine'        => in_array( $said['from']['address'], $mine, true ),
			'attachments' => count( $read['attachments'] ),
			'as'          => $as,
			'key'         => $said['key'],
			'on_disk'     => 'whole',
			'mark'        => lexbunker_mailbox_mark( $read ),
			'people'      => array_values( array_unique( array_filter( array_column( array_merge( array( $said['from'] ), $said['to'], $said['cc'] ), 'address' ) ) ) ),
		);
	}
	// Each conversation: its earliest message, which names it, and the last moment one of the addresses asked for wrote in it.
	$threads = array();
	foreach ( $seen as $key => list( $sent, $theirs ) ) {
		$thread = $top( (string) $key );
		$known  = $threads[ $thread ] ?? array( PHP_INT_MAX, '', null );
		if ( array( $sent, (string) $key ) < array( $known[0], $known[1] ) ) {
			$known[0] = $sent;
			$known[1] = (string) $key;
		}
		if ( $theirs ) {
			$known[2] = max( (int) $known[2], $sent );
		}
		$threads[ $thread ] = $known;
	}
	foreach ( $found as $key => &$one ) {
		$thread          = $threads[ $top( (string) $key ) ];
		$one['thread']   = lexbunker_mailbox_id( $thread[1] );
		$one['answered'] = $one['mine'] ? null !== $thread[2] && $thread[2] > $one['at'] : null;
		unset( $one['mine'] );
	}
	unset( $one );
	$messages = array_values( $found );
	usort( $messages, static fn ( array $a, array $b ): int => array( $b['at'], $a['key'] ) <=> array( $a['at'], $b['key'] ) );
	$more     = count( $messages ) > LEXBUNKER_MAIL_LIMIT;
	$messages = array_slice( $messages, 0, LEXBUNKER_MAIL_LIMIT );
	foreach ( $messages as &$message ) {
		unset( $message['at'] );
	}
	unset( $message );
	lexbunker_mail_mark_refused( $messages, $refuse );
	return array(
		'messages' => $messages,
		'more'     => $more,
		'unread'   => $unread,
	);
}

/**
 * Adds messages from an export to a case, by the short names a search of it
 * gave them. Each is copied as a message from Mail is; one the case already
 * holds is left as it is. The export is not changed.
 *
 * @param int      $case_id The case.
 * @param string   $path    The export: a file, or a folder.
 * @param string[] $ids     The messages, by the short name of each.
 * @param bool     $skip_automated Whether to leave out a message a machine sent.
 * @param array    $except         Addresses and domains to refuse for this call besides the case's own list.
 * @return array{added: list<int>, kept: int, left_out: int, refused: int, failed: list<array{id: string, why: string}>}|WP_Error As lexbunker_add_mail() answers.
 */
function lexbunker_add_mailbox( int $case_id, string $path, array $ids, bool $skip_automated = false, array $except = array() ) {
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$files = lexbunker_mailbox_files( $path );
	if ( is_wp_error( $files ) ) {
		return $files;
	}
	$tally  = array(
		'added'    => array(),
		'kept'     => 0,
		'left_out' => 0,
		'refused'  => 0,
		'failed'   => array(),
	);
	$wanted = array_fill_keys( array_map( 'strtolower', array_map( 'strval', $ids ) ), true );
	wp_defer_term_counting( true );
	foreach ( lexbunker_mailbox_each( $files ) as $one ) {
		if ( ! $wanted ) {
			break;
		}
		$said = lexbunker_mailbox_envelope( $one['raw'], $one['stamp'] );
		$id   = $said ? lexbunker_mailbox_id( $said['key'] ) : '';
		if ( ! isset( $wanted[ $id ] ) ) {
			continue;
		}
		unset( $wanted[ $id ] );
		if ( $skip_automated && lexbunker_mail_raw_is_automated( $one['raw'] ) ) {
			++$tally['left_out'];
			continue;
		}
		$paper = lexbunker_keep_message(
			$case_id,
			array(
				'raw'     => $one['raw'],
				'sent'    => $said['sent'],
				'key'     => $said['key'],
				'partial' => false,
				'names'   => array(),
				'beside'  => array(),
				'mark'    => lexbunker_mailbox_mark( lexbunker_mime_read( $one['raw'] ) ),
			),
			$except
		);
		if ( is_wp_error( $paper ) && 'lexbunker_mail_refused' === $paper->get_error_code() ) {
			++$tally['refused'];
		} elseif ( is_wp_error( $paper ) ) {
			$tally['failed'][] = array(
				'id'  => $id,
				'why' => $paper->get_error_message(),
			);
		} elseif ( $paper ) {
			$tally['added'][] = $paper;
		} else {
			++$tally['kept'];
		}
	}
	wp_defer_term_counting( false );
	foreach ( array_keys( $wanted ) as $id ) {
		$tally['failed'][] = array(
			'id'  => (string) $id,
			'why' => __( 'That message is not in the mailbox file or folder given. Check that it is the one the message came from.', 'lexbunker' ),
		);
	}
	return $tally;
}

/**
 * The person's own addresses in a case, as they gave them
 * (lexbunker_set_mail_mine()): what tells their messages from everyone
 * else's.
 *
 * @param int $case_id The case.
 * @return list<string> The addresses, in small letters; none until some are given.
 */
function lexbunker_mail_mine( int $case_id ): array {
	return array_values( array_filter( array_map( 'strval', (array) get_term_meta( $case_id, 'mine', true ) ) ) );
}

/**
 * Keeps the person's own addresses for a case, in place of any kept before.
 * Each is one whole address: a domain is not a person.
 *
 * @param int    $case_id The case.
 * @param string $said    The addresses as typed, with commas or spaces between them.
 * @return list<string>|WP_Error The addresses kept.
 */
function lexbunker_set_mail_mine( int $case_id, string $said ) {
	$mine = lexbunker_mail_who( $said );
	if ( ! is_wp_error( $mine ) && array_filter( $mine, static fn ( string $one ): bool => '@' === $one[0] ) ) {
		$mine = new WP_Error( 'lexbunker_mail_address', __( 'Give your own addresses whole, such as name@example.com.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	if ( ! is_wp_error( $mine ) ) {
		update_term_meta( $case_id, 'mine', $mine );
	}
	return $mine;
}
