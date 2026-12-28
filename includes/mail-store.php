<?php
/**
 * Apple Mail's own store on this Mac, read where it is.
 *
 * Mail keeps an index of every message (`MailData/Envelope Index`, a SQLite
 * file) and each message in a file of its own (`.emlx`) under the mailbox it
 * is in. The index is opened read-only and answers who a message is from and
 * to in a moment, whatever the size of the mailbox; a message's words are
 * read from its file only once it is chosen.
 *
 * Nothing here signs in to anything or asks the network for anything, and
 * nothing here writes: not to Mail's store, and not to the record. What is
 * found is handed to whoever asked and forgotten (includes/mail.php keeps
 * only the messages a person ticks).
 *
 * macOS guards this folder. The program that runs WordPress needs Full Disk
 * Access before any of it can be read, and lexbunker_mail_store() says so
 * in plain words when it has not been given.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Messages a search of the store answers with at most, the newest first; a narrower span of days finds the rest. */
const LEXBUNKER_MAIL_LIMIT = 5000;

/** How the index marks a recipient a message was addressed to. */
const LEXBUNKER_MAIL_TO = 0;

/** How the index marks a recipient a message was copied to. */
const LEXBUNKER_MAIL_CC = 1;

/** The index, inside the store. */
const LEXBUNKER_MAIL_INDEX = 'MailData/Envelope Index';

/** Words in a mailbox's address that say it holds what was thrown away or never wanted: a copy of a message anywhere else is preferred to one there. */
const LEXBUNKER_MAIL_BINS = '/trash|junk|spam|deleted/i';

/**
 * The folder Apple Mail keeps its mail in on this computer, the newest
 * version of it: the one that holds `MailData/Envelope Index`.
 *
 * @return string|WP_Error The folder's path; or, in plain words, why there is none to read: this is not a Mac, Mail has never been set up, or macOS has not let this program in.
 */
function lexbunker_mail_store() {
	/**
	 * Filters where Apple Mail's store is. A test points it at a made-up store; a person whose mail lives on another disk points it there.
	 *
	 * @param string $folder The folder that holds `MailData/Envelope Index`; '' to look in the usual place.
	 */
	$folder = (string) apply_filters( 'lexbunker_mail_store', defined( 'LEXBUNKER_MAIL_STORE' ) ? (string) LEXBUNKER_MAIL_STORE : '' );
	if ( '' === $folder ) {
		if ( 'Darwin' !== PHP_OS_FAMILY ) {
			return new WP_Error( 'lexbunker_mail_not_mac', __( 'Mail is read from Apple Mail, and this site does not run on a Mac. Run LexBunker on the Mac that has the mail.', 'lexbunker' ), array( 'status' => 501 ) );
		}
		$mail = rtrim( (string) getenv( 'HOME' ), '/' ) . '/Library/Mail';
		if ( ! is_dir( $mail ) ) {
			return new WP_Error( 'lexbunker_mail_none', __( 'Apple Mail keeps no mail on this Mac yet. Open Mail, add the account, let it finish downloading, then try again.', 'lexbunker' ), array( 'status' => 404 ) );
		}
		$versions = @scandir( $mail ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- macOS refuses the listing until Full Disk Access is given, which is answered just below.
		if ( ! $versions ) {
			return lexbunker_mail_shut();
		}
		$versions = array_values( array_filter( $versions, static fn ( string $name ): bool => (bool) preg_match( '/^V\d+$/', $name ) ) );
		natsort( $versions );
		$folder = $versions ? $mail . '/' . end( $versions ) : '';
	}
	if ( '' === $folder || ! is_dir( $folder ) || ! file_exists( $folder . '/' . LEXBUNKER_MAIL_INDEX ) ) {
		return new WP_Error( 'lexbunker_mail_none', __( 'Apple Mail keeps no mail on this Mac yet. Open Mail, add the account, let it finish downloading, then try again.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	return is_readable( $folder . '/' . LEXBUNKER_MAIL_INDEX ) ? rtrim( $folder, '/' ) : lexbunker_mail_shut();
}

/**
 * What is said when macOS will not let this program read Mail's folder, with what to do about it.
 *
 * @return WP_Error
 */
function lexbunker_mail_shut(): WP_Error {
	return new WP_Error(
		'lexbunker_mail_shut',
		__( 'macOS will not let WordPress read Apple Mail’s folder. Open System Settings, Privacy & Security, Full Disk Access, and turn it on for the program that runs this site (Terminal, or your local server app). Then start that program again.', 'lexbunker' ),
		array( 'status' => 403 )
	);
}

/**
 * Mail's index, opened so that it can only be read. Mail may be running and
 * writing to it; a reader does not get in its way.
 *
 * @return PDO|WP_Error
 */
function lexbunker_mail_index() {
	$store = lexbunker_mail_store();
	if ( is_wp_error( $store ) ) {
		return $store;
	}
	try {
		// phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- not this site's database: Apple Mail's own index, a SQLite file $wpdb cannot open, read and never written.
		$index = new PDO(
			'sqlite:' . $store . '/' . LEXBUNKER_MAIL_INDEX,
			null,
			null,
			array(
				PDO::SQLITE_ATTR_OPEN_FLAGS  => PDO::SQLITE_OPEN_READONLY, // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- as above.
				PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- as above.
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- as above.
			)
		);
		$index->query( 'SELECT 1 FROM messages LIMIT 1' );
		return $index;
	} catch ( Exception $e ) {
		return new WP_Error(
			'lexbunker_mail_unread',
			/* translators: %s: what the computer said when the index would not open. */
			sprintf( __( 'Apple Mail’s index could not be read (%s). Open Mail once so it can put its index in order, then try again.', 'lexbunker' ), $e->getMessage() ),
			array( 'status' => 500 )
		);
	}
}

/**
 * The clock mail is dated by: this site's own when a timezone has been set
 * for it, and otherwise this computer's, which is the one Mail shows a
 * message's day by.
 *
 * @return DateTimeZone
 */
function lexbunker_mail_zone(): DateTimeZone {
	$zone = (string) get_option( 'timezone_string' );
	if ( '' === $zone && is_link( '/etc/localtime' ) && preg_match( '#zoneinfo/(.+)$#', (string) readlink( '/etc/localtime' ), $found ) ) {
		$zone = $found[1];
	}
	try {
		$zone = '' === $zone ? wp_timezone() : new DateTimeZone( $zone );
	} catch ( Exception $e ) {
		$zone = wp_timezone();
	}
	/**
	 * Filters the clock mail is dated by.
	 *
	 * @param DateTimeZone $zone The timezone a message's day is told in.
	 */
	return apply_filters( 'lexbunker_mail_zone', $zone );
}

/**
 * The messages in Mail from, to or copied to the addresses asked for, the
 * newest first, for a person to choose among. Several addresses may be
 * asked for at once, and a whole domain as "@example.com"
 * (lexbunker_mail_who()). An address is matched whole, whatever the case of
 * its letters: "roe@example.com" does not find "monroe@example.com". A
 * message Mail keeps in several mailboxes is one message here, and the copy
 * in the trash is the last one taken.
 *
 * With a keyword, only the messages whose subject or own words hold it, in
 * any case of letter, among the newest the index gives: a message Mail has
 * not downloaded to this Mac has only its subject to be found by.
 *
 * Each message comes with its `id` (Mail's own number for the copy), `sent`
 * as yyyy-mm-dd hh:mm on the mail clock, `from` and the first person it is
 * `to` (each a `name` and `address`), how many `others` it is to besides,
 * its `subject`, the mailbox it is in (`box`), its `thread`, how many
 * `attachments` Mail's index counts on it, as which of `from`, `to` and
 * `cc` the address is on it (`as`), its Message-ID (`key`), whether Mail
 * has it on this Mac whole (`whole`), without its attachments (`partial`) or
 * not at all (`absent`), and the address of everyone it is from, to or
 * copied to (`people`), in small letters.
 *
 * @param string   $address The addresses and domains, as typed: with commas or spaces between them.
 * @param string[] $roles   Which of `from`, `to` and `cc` count.
 * @param string   $since   The first day to look in, yyyy-mm-dd; '' for no first day.
 * @param string   $until   The last day, yyyy-mm-dd; '' for none.
 * @param string   $keyword Words the subject or the message's own words must hold; '' for any message.
 * @param string[] $refuse   The addresses a case never takes mail from (lexbunker_mail_never()); a message that names one of them in its From, To or Cc is marked `refused`, and is still listed.
 * @return array{messages: list<array>, more: bool}|WP_Error
 */
function lexbunker_mail_find( string $address, array $roles, string $since = '', string $until = '', string $keyword = '', array $refuse = array() ) {
	$who   = lexbunker_mail_who( $address );
	$roles = array_values( array_intersect( array( 'from', 'to', 'cc' ), $roles ) );
	if ( is_wp_error( $who ) ) {
		return $who;
	}
	if ( ! $roles ) {
		return new WP_Error( 'lexbunker_mail_roles', __( 'Choose at least one of From, To and Cc.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$index = lexbunker_mail_index();
	if ( is_wp_error( $index ) ) {
		return $index;
	}
	$store = (string) lexbunker_mail_store();
	// An address is looked for whole; a domain as every address that ends with it, its own "%" and "_" taken as the letters they are.
	$asked = array_map( static fn ( string $one ): string => '@' === $one[0] ? "address LIKE ? ESCAPE '\\'" : 'address = ? COLLATE NOCASE', $who );
	$known = $index->prepare( 'SELECT ROWID FROM addresses WHERE ' . implode( ' OR ', $asked ) );
	$known->execute( array_map( static fn ( string $one ): string => '@' === $one[0] ? '%' . addcslashes( $one, '%_\\' ) : $one, $who ) );
	// Mail keeps an address once for each name it has been written with; every one of them is this address. The numbers are Mail's own row numbers, so they go into the question as they are.
	$ids = implode( ',', array_map( 'intval', $known->fetchAll( PDO::FETCH_COLUMN ) ) ); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- Mail's index, as in lexbunker_mail_index().
	if ( '' === $ids ) {
		return array(
			'messages' => array(),
			'more'     => false,
		);
	}
	$to     = "EXISTS ( SELECT 1 FROM recipients r WHERE r.message = m.ROWID AND r.address IN ( {$ids} ) AND r.type = " . LEXBUNKER_MAIL_TO . ' )';
	$cc     = "EXISTS ( SELECT 1 FROM recipients r WHERE r.message = m.ROWID AND r.address IN ( {$ids} ) AND r.type = " . LEXBUNKER_MAIL_CC . ' )';
	$which  = array(
		'from' => "m.sender IN ( {$ids} )",
		'to'   => 'm.ROWID IN ( SELECT message FROM recipients WHERE address IN ( ' . $ids . ' ) AND type = ' . LEXBUNKER_MAIL_TO . ' )',
		'cc'   => 'm.ROWID IN ( SELECT message FROM recipients WHERE address IN ( ' . $ids . ' ) AND type = ' . LEXBUNKER_MAIL_CC . ' )',
	);
	$where  = '( ' . implode( ' OR ', array_intersect_key( $which, array_flip( $roles ) ) ) . ' ) AND m.deleted = 0';
	$zone   = lexbunker_mail_zone();
	$day    = static function ( string $said, string $time ) use ( $zone ): ?int {
		$at = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $said ) ? date_create_immutable( "{$said} {$time}", $zone ) : false;
		return $at ? $at->getTimestamp() : null;
	};
	$first  = $day( $since, '00:00:00' );
	$last   = $day( $until, '23:59:59' );
	$where .= null === $first ? '' : " AND m.date_sent >= {$first}";
	$where .= null === $last ? '' : " AND m.date_sent <= {$last}";
	// A mailbox can hold a hundred thousand messages to one address, so the index itself picks the newest few: one row a message, however many mailboxes hold a copy of it. Every piece put into the question is a number this function made or Mail's own row numbers; the address itself was asked for above, as a parameter.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as said above.
	$newest = $index->query( "SELECT m.global_message_id AS global FROM messages m WHERE {$where} GROUP BY m.global_message_id ORDER BY MAX( m.date_sent ) DESC, m.global_message_id DESC LIMIT " . ( LEXBUNKER_MAIL_LIMIT + 1 ) )->fetchAll( PDO::FETCH_COLUMN ); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- Mail's index, as in lexbunker_mail_index().
	$more   = count( $newest ) > LEXBUNKER_MAIL_LIMIT;
	$shown  = implode( ',', array_map( 'intval', array_slice( $newest, 0, LEXBUNKER_MAIL_LIMIT ) ) );
	if ( '' === $shown ) {
		return array(
			'messages' => array(),
			'more'     => false,
		);
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as said above.
	$rows = $index->query(
		"SELECT m.ROWID AS id, m.global_message_id AS global, m.date_sent AS sent, m.conversation_id AS thread,
			COALESCE( m.subject_prefix, '' ) AS prefix, s.subject AS subject, a.address AS from_address, a.comment AS from_name,
			b.url AS url, g.message_id_header AS mid,
			( SELECT COUNT(*) FROM attachments t WHERE t.message = m.ROWID ) AS attachments,
			m.sender IN ( {$ids} ) AS is_from, {$to} AS is_to, {$cc} AS is_cc
		FROM messages m
		JOIN mailboxes b ON b.ROWID = m.mailbox
		LEFT JOIN subjects s ON s.ROWID = m.subject
		LEFT JOIN addresses a ON a.ROWID = m.sender
		LEFT JOIN message_global_data g ON g.ROWID = m.global_message_id
		WHERE m.global_message_id IN ( {$shown} ) AND m.deleted = 0
		ORDER BY m.date_sent DESC, m.ROWID DESC"
	)->fetchAll();

	// The copies of one message are put together, a copy out of the trash before one in it.
	$copies = array();
	foreach ( $rows as $row ) {
		$copies[ 'g' . $row['global'] ][] = $row;
	}
	$messages = array();
	foreach ( $copies as $held ) {
		usort( $held, static fn ( array $a, array $b ): int => preg_match( LEXBUNKER_MAIL_BINS, $a['url'] ) <=> preg_match( LEXBUNKER_MAIL_BINS, $b['url'] ) );
		$best = null;
		$file = null;
		// The copy Mail has whole on this Mac is the one to read; then one it has without its attachments.
		foreach ( $held as $copy ) {
			$found = lexbunker_mail_file( $store, (string) $copy['url'], (int) $copy['id'] );
			if ( $found && ( ! $file || ( $file['partial'] && ! $found['partial'] ) ) ) {
				$best = $copy;
				$file = $found;
			}
			if ( $file && ! $file['partial'] ) {
				break;
			}
		}
		$best       = $best ?? $held[0];
		$sent       = ( new DateTimeImmutable( '@' . (int) $best['sent'] ) )->setTimezone( $zone );
		$messages[] = array(
			'id'          => (int) $best['id'],
			'sent'        => $sent->format( 'Y-m-d H:i' ),
			'from'        => array(
				'name'    => (string) $best['from_name'],
				'address' => strtolower( (string) $best['from_address'] ),
			),
			'to'          => null,
			'others'      => 0,
			'subject'     => trim( $best['prefix'] . (string) $best['subject'] ),
			'box'         => rawurldecode( basename( (string) $best['url'] ) ),
			'thread'      => (int) $best['thread'],
			'attachments' => (int) $best['attachments'],
			'as'          => array_keys( array_filter( array_intersect_key( array_combine( array( 'from', 'to', 'cc' ), array( $best['is_from'], $best['is_to'], $best['is_cc'] ) ), array_flip( $roles ) ) ) ),
			'key'         => trim( (string) $best['mid'], " \t<>" ),
			'on_disk'     => ! $file ? 'absent' : ( $file['partial'] ? 'partial' : 'whole' ),
		);
	}
	// Mail's index gives no Message-ID for some messages. Such a message is named as adding it names it, from its own file, so whether a case holds it is told the same way.
	foreach ( $messages as &$message ) {
		if ( '' === $message['key'] && 'absent' !== $message['on_disk'] ) {
			$got            = lexbunker_mail_message( $message['id'] );
			$message['key'] = is_wp_error( $got ) ? '' : $got['key'];
		}
	}
	unset( $message );
	$keyword = mb_strtolower( trim( $keyword ) );
	if ( '' !== $keyword ) {
		$messages = array_values(
			array_filter(
				$messages,
				static function ( array $message ) use ( $keyword ): bool {
					if ( false !== mb_strpos( mb_strtolower( $message['subject'] ), $keyword ) ) {
						return true;
					}
					$got = 'absent' === $message['on_disk'] ? null : lexbunker_mail_message( $message['id'] );
					return is_array( $got ) && false !== mb_strpos( mb_strtolower( lexbunker_mime_read( $got['raw'] )['text'] ), $keyword );
				}
			)
		);
	}
	lexbunker_mail_recipients( $index, $messages );
	lexbunker_mail_mark_refused( $messages, $refuse );
	return array(
		'messages' => $messages,
		'more'     => $more,
	);
}

/**
 * Fills in, on messages found, the first person each is to, how many
 * others it is to besides, and everyone it is from, to or copied to, in one
 * question of the index.
 *
 * @param PDO   $index    Mail's index.
 * @param array $messages The messages, as lexbunker_mail_find() makes them; changed in place.
 */
function lexbunker_mail_recipients( PDO $index, array &$messages ): void { // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- Mail's index, as in lexbunker_mail_index().
	$ids = implode( ',', array_map( 'intval', array_column( $messages, 'id' ) ) );
	if ( '' === $ids ) {
		return;
	}
	$to = array();
	$cc = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the numbers are Mail's own row numbers, each made a number above.
	foreach ( $index->query( "SELECT r.message AS message, r.type AS type, a.address AS address, a.comment AS name FROM recipients r JOIN addresses a ON a.ROWID = r.address WHERE r.message IN ( {$ids} ) AND r.type IN ( " . LEXBUNKER_MAIL_TO . ', ' . LEXBUNKER_MAIL_CC . ' ) ORDER BY r.message, r.position' ) as $row ) {
		$one = array(
			'name'    => (string) $row['name'],
			'address' => strtolower( (string) $row['address'] ),
		);
		if ( LEXBUNKER_MAIL_TO === (int) $row['type'] ) {
			$to[ (int) $row['message'] ][] = $one;
		} else {
			$cc[ (int) $row['message'] ][] = $one['address'];
		}
	}
	foreach ( $messages as &$message ) {
		$people            = $to[ $message['id'] ] ?? array();
		$message['to']     = $people[0] ?? null;
		$message['others'] = max( 0, count( $people ) - 1 );
		$message['people'] = array_values( array_unique( array_filter( array_merge( array( $message['from']['address'] ), array_column( $people, 'address' ), $cc[ $message['id'] ] ?? array() ) ) ) );
	}
}

/**
 * Where Mail keeps one copy of a message on this Mac. A mailbox is a folder
 * named for it under its account; inside is one folder Mail names itself,
 * and under that the messages sit a thousand to a folder, by their number:
 * message 388042 is `Data/8/8/3/Messages/388042.emlx`. A message whose
 * attachments Mail has not downloaded is `388042.partial.emlx`, and the
 * attachments it has downloaded since are beside it, under `Attachments`.
 *
 * @param string $store The store's folder.
 * @param string $url   The mailbox's address in the index: `imap://ACCOUNT/INBOX`.
 * @param int    $id    The message's number in the index.
 * @return array{path: string, partial: bool, attachments: string}|null The file, whether it lacks its attachments, and the folder its downloaded attachments would be in; null when Mail does not have the message on this Mac.
 */
function lexbunker_mail_file( string $store, string $url, int $id ): ?array {
	if ( ! preg_match( '#^[a-z0-9+.-]+://([^/]+)/(.*)$#i', $url, $found ) ) {
		return null;
	}
	$box = $store . '/' . $found[1];
	foreach ( explode( '/', trim( $found[2], '/' ) ) as $part ) {
		$box .= '/' . rawurldecode( $part ) . '.mbox';
	}
	$thousands = intdiv( $id, 1000 );
	$under     = $thousands > 0 ? implode( '/', str_split( strrev( (string) $thousands ) ) ) . '/' : '';
	$names     = is_dir( $box ) ? @scandir( $box ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a mailbox that cannot be listed holds nothing this site can read.
	foreach ( $names ? $names : array() as $name ) {
		$data = "{$box}/{$name}/Data/{$under}";
		if ( '.' === $name[0] || ! is_dir( $data . 'Messages' ) ) {
			continue;
		}
		foreach ( array( false, true ) as $partial ) {
			$path = $data . 'Messages/' . $id . ( $partial ? '.partial' : '' ) . '.emlx';
			if ( is_readable( $path ) ) {
				return array(
					'path'        => $path,
					'partial'     => $partial,
					'attachments' => $data . 'Attachments/' . $id,
				);
			}
		}
	}
	return null;
}

/**
 * One message, read from Mail to be kept: the message as it was sent, the
 * moment the index says it was sent, its Message-ID, the names of what the
 * index says is attached, and the attachments Mail keeps beside a message
 * it has without them, each by name with its file's path.
 *
 * @param int $id The message's number in Mail's index, as lexbunker_mail_find() gives it.
 * @return array{id: int, raw: string, sent: int, key: string, partial: bool, names: list<string>, beside: array<string, string>}|WP_Error
 */
function lexbunker_mail_message( int $id ) {
	$index = lexbunker_mail_index();
	if ( is_wp_error( $index ) ) {
		return $index;
	}
	$asked = $index->prepare( 'SELECT m.ROWID AS id, m.date_sent AS sent, b.url AS url, g.message_id_header AS mid FROM messages m JOIN mailboxes b ON b.ROWID = m.mailbox LEFT JOIN message_global_data g ON g.ROWID = m.global_message_id WHERE m.ROWID = ?' );
	$asked->execute( array( $id ) );
	$row  = $asked->fetch();
	$file = $row ? lexbunker_mail_file( (string) lexbunker_mail_store(), (string) $row['url'], $id ) : null;
	if ( ! $row ) {
		return new WP_Error( 'lexbunker_mail_gone', __( 'That message is no longer in Mail. Find the messages again to see what Mail holds now.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( ! $file ) {
		return new WP_Error( 'lexbunker_mail_absent', __( 'Mail has not downloaded that message to this Mac. Open it in Mail, then find it again.', 'lexbunker' ), array( 'status' => 409 ) );
	}
	$raw = lexbunker_emlx_message( (string) file_get_contents( $file['path'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file on this computer, read whole because a message is parsed whole.
	if ( '' === $raw ) {
		return new WP_Error( 'lexbunker_mail_unread', __( 'That message’s file in Mail could not be read. Open the message in Mail, then find it again.', 'lexbunker' ), array( 'status' => 500 ) );
	}
	$named = $index->prepare( 'SELECT name FROM attachments WHERE message = ? ORDER BY ROWID' );
	$named->execute( array( $id ) );
	return array(
		'id'      => $id,
		'raw'     => $raw,
		'sent'    => (int) $row['sent'],
		'key'     => lexbunker_mime_key( $raw, (string) $row['mid'] ),
		'partial' => $file['partial'],
		'names'   => array_values( array_filter( array_map( 'strval', $named->fetchAll( PDO::FETCH_COLUMN ) ) ) ), // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- Mail's index, as in lexbunker_mail_index().
		'beside'  => lexbunker_mail_beside( $file['attachments'] ),
	);
}

/**
 * The attachments Mail keeps beside a message, each by name with its
 * file's path: the folder lexbunker_mail_file() names, walked to its files.
 *
 * @param string $folder The folder.
 * @return array<string, string>
 */
function lexbunker_mail_beside( string $folder ): array {
	$beside = array();
	if ( is_dir( $folder ) ) {
		$walk = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
		foreach ( $walk as $kept ) {
			if ( $kept->isFile() && '.' !== $kept->getFilename()[0] ) {
				$beside += array( $kept->getFilename() => $kept->getPathname() );
			}
		}
	}
	return $beside;
}

/**
 * What Mail had of a message when it was read: whether the message was
 * whole, and the name and size of each attachment beside it, as one short
 * mark. A message kept without some of its attachments keeps the mark
 * (`_lexbunker_mail_seen`), and an update reads it again only once Mail's
 * mark for it is another.
 *
 * A message from an exported mailbox carries its own `mark` instead
 * (lexbunker_mailbox_mark()), so an update from the export reads it again
 * only once the export carries more of it.
 *
 * @param array $got The message, as lexbunker_mail_message() gives it; `partial` and `beside` are enough.
 * @return string The export's `mark` for a message from an exported mailbox; '' for one that came from neither.
 */
function lexbunker_mail_seen( array $got ): string {
	if ( isset( $got['mark'] ) ) {
		return (string) $got['mark'];
	}
	if ( ! isset( $got['id'] ) ) {
		return '';
	}
	$sizes = array();
	foreach ( $got['beside'] as $name => $path ) {
		$sizes[ strtolower( (string) $name ) ] = (int) filesize( $path );
	}
	ksort( $sizes );
	return sha1( (string) wp_json_encode( array( (bool) $got['partial'], $sizes ) ) );
}

/**
 * Mail's mark for each of some messages as it stands, read from where each
 * is kept on this Mac and never from the message itself (lexbunker_mail_seen()).
 *
 * @param int[] $ids The messages, by Mail's own number for each.
 * @return array<int, string> The mark of each Mail has on this Mac, by its number.
 */
function lexbunker_mail_seen_now( array $ids ): array {
	$ids   = implode( ',', array_map( 'intval', $ids ) );
	$index = '' === $ids ? null : lexbunker_mail_index();
	if ( ! $index instanceof PDO ) { // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- Mail's index, as in lexbunker_mail_index().
		return array();
	}
	$store = (string) lexbunker_mail_store();
	$marks = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the numbers are Mail's own row numbers, each made a number above.
	foreach ( $index->query( "SELECT m.ROWID AS id, b.url AS url FROM messages m JOIN mailboxes b ON b.ROWID = m.mailbox WHERE m.ROWID IN ( {$ids} )" ) as $row ) {
		$file = lexbunker_mail_file( $store, (string) $row['url'], (int) $row['id'] );
		if ( $file ) {
			$marks[ (int) $row['id'] ] = lexbunker_mail_seen(
				array(
					'id'      => (int) $row['id'],
					'partial' => $file['partial'],
					'beside'  => lexbunker_mail_beside( $file['attachments'] ),
				)
			);
		}
	}
	return $marks;
}
