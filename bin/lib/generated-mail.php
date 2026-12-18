<?php
/**
 * A made-up Apple Mail store for the scorecard: an Envelope Index with the
 * tables and columns the plugin reads, and the `.emlx` files under the
 * mailboxes it names, laid out as Mail lays them out. Every person, address
 * and word in it is invented; no real mail is its model beyond the shape.
 *
 * The store is written by the WordPress that runs the checks, into a folder
 * of its own, so the browser's half finds it there too.
 *
 * What is in it, by the number Mail would give each message:
 *
 *   1001  counsel to client, plain text sent as quoted-printable, with a
 *         PDF and a Word file attached. In a conversation with 1002.
 *   1002  client to counsel, copied to the clerk; an encoded subject and
 *         HTML only. Mail also keeps it in All Mail (2002) and the trash
 *         (3002): three copies, one message.
 *   1003  the clerk to the client, copied to counsel under another spelling
 *         of counsel's address; its words base64 in windows-1252, inside
 *         parts inside parts.
 *   1004  counsel to client, kept without its attachments (`.partial.emlx`): Exhibit A's part is left in the message, named and empty, and the file is beside it;
 *         one of the two was downloaded since and sits beside it.
 *   1005  someone whose address ends as counsel's does. Never counsel.
 *   1006  counsel to client, in the index and not on this Mac.
 *   1007  counsel to client, deleted.
 *   12345 client to counsel, the year before: its folder is two deep.
 *
 * @package LexBunker
 */

/** The made-up people, and the address the checks look for. */
const GENERATED_MAIL_COUNSEL = 'sam@poe-law.example';
const GENERATED_MAIL_CLIENT  = 'jane@roe.example';
const GENERATED_MAIL_CLERK   = 'clerk@court.example';
const GENERATED_MAIL_OTHER   = 'isam@poe-law.example';

/**
 * Writes the store.
 *
 * @param string   $store The folder to write it in; made when it is not there, emptied of an older store when it is.
 * @param string[] $pdfs  Two PDFs to send as attachments: the first with 1001, the second beside 1004.
 * @return array{store: string, address: string, zone: string} Where it is, the address to look for, and the clock its days are told on.
 */
function lexbunker_generated_mail_store( string $store, array $pdfs ): array {
	$wipe = static function ( string $folder ) use ( &$wipe ): void {
		foreach ( is_dir( $folder ) ? array_diff( scandir( $folder ), array( '.', '..' ) ) : array() as $name ) {
			is_dir( "{$folder}/{$name}" ) ? $wipe( "{$folder}/{$name}" ) : unlink( "{$folder}/{$name}" );
		}
		is_dir( $folder ) && rmdir( $folder );
	};
	$wipe( $store );
	mkdir( "{$store}/MailData", 0777, true );

	$index = new PDO( 'sqlite:' . "{$store}/MailData/Envelope Index" );
	$index->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	$index->exec(
		'CREATE TABLE addresses (ROWID INTEGER PRIMARY KEY AUTOINCREMENT, address TEXT COLLATE NOCASE NOT NULL, comment TEXT COLLATE BINARY NOT NULL, UNIQUE(address, comment));
		CREATE TABLE subjects (ROWID INTEGER PRIMARY KEY AUTOINCREMENT, subject TEXT COLLATE RTRIM NOT NULL, UNIQUE(subject));
		CREATE TABLE mailboxes (ROWID INTEGER PRIMARY KEY AUTOINCREMENT, url TEXT COLLATE BINARY NOT NULL, UNIQUE(url));
		CREATE TABLE message_global_data (ROWID INTEGER PRIMARY KEY AUTOINCREMENT, message_id INTEGER, message_id_header TEXT, UNIQUE(message_id));
		CREATE TABLE messages (ROWID INTEGER PRIMARY KEY AUTOINCREMENT, message_id INTEGER NOT NULL DEFAULT 0, global_message_id INTEGER NOT NULL, sender INTEGER, subject_prefix TEXT COLLATE BINARY, subject INTEGER NOT NULL, date_sent INTEGER, date_received INTEGER, mailbox INTEGER NOT NULL, deleted INTEGER NOT NULL DEFAULT 0, conversation_id INTEGER NOT NULL DEFAULT 0);
		CREATE TABLE recipients (ROWID INTEGER PRIMARY KEY, message INTEGER NOT NULL, address INTEGER NOT NULL, type INTEGER, position INTEGER, UNIQUE(message, type, position));
		CREATE INDEX recipients_address_index ON recipients(address);
		CREATE TABLE attachments (ROWID INTEGER PRIMARY KEY AUTOINCREMENT, message INTEGER NOT NULL, attachment_id TEXT COLLATE BINARY, name TEXT COLLATE BINARY, UNIQUE(message, attachment_id));'
	);

	// Counsel is in the index twice, as Mail keeps an address once for each way its name was written, one of them in other letters.
	$people = array(
		'counsel'  => array( GENERATED_MAIL_COUNSEL, 'Sam Poe' ),
		'counsel2' => array( 'Sam@Poe-Law.example', 'Poe, Sam (Poe Law)' ),
		'client'   => array( GENERATED_MAIL_CLIENT, 'Jane Q Roe' ),
		'clerk'    => array( GENERATED_MAIL_CLERK, '' ),
		'other'    => array( GENERATED_MAIL_OTHER, 'Isam Poe' ),
	);
	$person = array();
	foreach ( $people as $who => $one ) {
		$index->prepare( 'INSERT INTO addresses (address, comment) VALUES (?, ?)' )->execute( $one );
		$person[ $who ] = (int) $index->lastInsertId();
	}
	$boxes = array(
		'inbox' => array( 'imap://ACCOUNT-1/INBOX', 'INBOX.mbox' ),
		'sent'  => array( 'imap://ACCOUNT-1/Sent%20Messages', 'Sent Messages.mbox' ),
		'all'   => array( 'imap://ACCOUNT-1/%5BMail%5D/All%20Mail', '[Mail].mbox/All Mail.mbox' ),
		'trash' => array( 'imap://ACCOUNT-1/Trash', 'Trash.mbox' ),
	);
	$box   = array();
	foreach ( $boxes as $which => $one ) {
		$index->prepare( 'INSERT INTO mailboxes (url) VALUES (?)' )->execute( array( $one[0] ) );
		$box[ $which ] = (int) $index->lastInsertId();
	}

	$zone   = new DateTimeZone( 'America/New_York' );
	$at     = static fn ( string $when ): int => ( new DateTimeImmutable( $when, $zone ) )->getTimestamp();
	$header = static fn ( string $when ): string => ( new DateTimeImmutable( $when, $zone ) )->format( 'D, j M Y H:i:s O' );
	$pdf    = static fn ( string $path ): string => chunk_split( base64_encode( (string) file_get_contents( $path ) ) );
	$said   = static fn ( string $who ): string => ( '' === $people[ $who ][1] ? '' : '"' . $people[ $who ][1] . '" ' ) . '<' . $people[ $who ][0] . '>';

	// Each message: where it is, who it is from and to, when, its subject, its conversation, the names the index counts on it, the message itself, and how Mail has it.
	$messages = array(
		1001  => array(
			'box'     => 'inbox',
			'from'    => 'counsel',
			'to'      => array( 'client' ),
			'when'    => '2031-03-10 14:32:05',
			'subject' => 'Hearing on the motion',
			'thread'  => 10,
			'names'   => array( 'Proposed order.pdf', 'notes.docx' ),
			'raw'     => "From: {$said( 'counsel' )}\r\nTo: {$said( 'client' )}\r\nSubject: Hearing on the motion\r\nDate: {$header( '2031-03-10 14:32:05' )}\r\nMessage-ID: <m1001@poe-law.example>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"outer\"\r\n\r\n--outer\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nJane, the hearing on the motion is set for March 20. The proposed =\r\norder is attached; the caf=C3=A9 across from the courthouse at nine.\r\n--outer\r\nContent-Type: application/pdf; name=\"Proposed order.pdf\"\r\nContent-Disposition: attachment; filename=\"Proposed order.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n{$pdf( $pdfs[0] )}--outer\r\nContent-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document; name=\"notes.docx\"\r\nContent-Disposition: attachment; filename=\"notes.docx\"\r\nContent-Transfer-Encoding: base64\r\n\r\nUEsDBAoAAAAAAA==\r\n--outer--\r\n",
		),
		1002  => array(
			'box'     => 'sent',
			'from'    => 'client',
			'to'      => array( 'counsel' ),
			'cc'      => array( 'clerk' ),
			'when'    => '2031-03-10 16:05:00',
			'prefix'  => 'Re: ',
			'subject' => 'Hearing on the motion',
			'thread'  => 10,
			'copies'  => array(
				2002 => 'all',
				3002 => 'trash',
			),
			'raw'     => "From: {$said( 'client' )}\r\nTo: {$said( 'counsel' )}\r\nCc: {$said( 'clerk' )}\r\nSubject: =?UTF-8?B?" . base64_encode( 'Re: Hearing on the motion — café' ) . "?=\r\nDate: {$header( '2031-03-10 16:05:00' )}\r\nMessage-ID: <m1002@roe.example>\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<html><head><style>p{margin:0}</style></head><body><p>Thank you. I will be there &amp; will bring the lease.</p><p>Jane</p></body></html>\r\n",
		),
		1003  => array(
			'box'     => 'inbox',
			'from'    => 'clerk',
			'to'      => array( 'client' ),
			'cc'      => array( 'counsel2' ),
			'when'    => '2031-03-12 09:15:00',
			'subject' => 'Adjournment',
			'thread'  => 11,
			'raw'     => "From: {$said( 'clerk' )}\r\nTo: {$said( 'client' )}\r\nCc: {$said( 'counsel2' )}\r\nSubject: Adjournment\r\nDate: {$header( '2031-03-12 09:15:00' )}\r\nMessage-ID: <m1003@court.example>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"a\"\r\n\r\n--a\r\nContent-Type: multipart/alternative; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: text/plain; charset=windows-1252\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode( "The matter is adjourned to April 3 at the parties\x92 request." ) . "\r\n--b\r\nContent-Type: text/html; charset=windows-1252\r\n\r\n<p>The matter is adjourned.</p>\r\n--b--\r\n--a--\r\n",
		),
		1004  => array(
			'box'     => 'inbox',
			'from'    => 'counsel',
			'to'      => array( 'client' ),
			'when'    => '2031-03-15 11:00:00',
			'subject' => 'Exhibits for the hearing',
			'thread'  => 12,
			'names'   => array( 'Exhibit A.pdf', 'photo.jpg' ),
			'partial' => true,
			'beside'  => array( 'Exhibit A.pdf' => $pdfs[1] ),
			'raw'     => "From: {$said( 'counsel' )}\r\nTo: {$said( 'client' )}\r\nSubject: Exhibits for the hearing\r\nDate: {$header( '2031-03-15 11:00:00' )}\r\nMessage-ID: <m1004@poe-law.example>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"p\"\r\n\r\n--p\r\nContent-Type: text/plain; charset=us-ascii\r\n\r\nExhibit A and a photograph of the fence are attached.\r\n--p\r\nContent-Type: application/pdf; name=\"Exhibit A.pdf\"\r\nContent-Disposition: attachment; filename=\"Exhibit A.pdf\"\r\nContent-Transfer-Encoding: base64\r\nX-Apple-Content-Length: 1843\r\n\r\n\r\n--p--\r\n",
		),
		1005  => array(
			'box'     => 'inbox',
			'from'    => 'other',
			'to'      => array( 'client' ),
			'when'    => '2031-03-16 08:00:00',
			'subject' => 'Lunch on Friday',
			'thread'  => 13,
			'raw'     => "From: {$said( 'other' )}\r\nTo: {$said( 'client' )}\r\nSubject: Lunch on Friday\r\nDate: {$header( '2031-03-16 08:00:00' )}\r\nMessage-ID: <m1005@poe-law.example>\r\n\r\nAre you free on Friday?\r\n",
		),
		1006  => array(
			'box'     => 'inbox',
			'from'    => 'counsel',
			'to'      => array( 'client' ),
			'when'    => '2031-03-17 10:00:00',
			'subject' => 'Call me',
			'thread'  => 14,
			'absent'  => true,
			'raw'     => '',
		),
		1007  => array(
			'box'     => 'inbox',
			'from'    => 'counsel',
			'to'      => array( 'client' ),
			'when'    => '2031-03-18 10:00:00',
			'subject' => 'Sent by mistake',
			'thread'  => 15,
			'deleted' => true,
			'raw'     => "From: {$said( 'counsel' )}\r\nTo: {$said( 'client' )}\r\nSubject: Sent by mistake\r\nDate: {$header( '2031-03-18 10:00:00' )}\r\nMessage-ID: <m1007@poe-law.example>\r\n\r\nPlease disregard.\r\n",
		),
		12345 => array(
			'box'     => 'sent',
			'from'    => 'client',
			'to'      => array( 'counsel' ),
			'when'    => '2030-11-02 09:00:00',
			'subject' => 'Retainer',
			'thread'  => 16,
			'raw'     => "From: {$said( 'client' )}\r\nTo: {$said( 'counsel' )}\r\nSubject: Retainer\r\nDate: {$header( '2030-11-02 09:00:00' )}\r\nMessage-ID: <m12345@roe.example>\r\n\r\nThe signed retainer is in the post.\r\n",
		),
	);

	$global = 0;
	foreach ( $messages as $id => $message ) {
		$index->prepare( 'INSERT OR IGNORE INTO subjects (subject) VALUES (?)' )->execute( array( $message['subject'] ) );
		$subject = (int) $index->query( 'SELECT ROWID FROM subjects WHERE subject = ' . $index->quote( $message['subject'] ) )->fetchColumn();
		$mid     = preg_match( '/^Message-ID: (<[^>]+>)/mi', $message['raw'], $found ) ? $found[1] : '';
		$index->prepare( 'INSERT INTO message_global_data (message_id, message_id_header) VALUES (?, ?)' )->execute( array( ++$global, $mid ) );
		$shared = (int) $index->lastInsertId();
		foreach ( array( $id => $message['box'] ) + ( $message['copies'] ?? array() ) as $copy => $where ) {
			$index->prepare( 'INSERT INTO messages (ROWID, global_message_id, sender, subject_prefix, subject, date_sent, date_received, mailbox, deleted, conversation_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)' )
				->execute( array( $copy, $shared, $person[ $message['from'] ], $message['prefix'] ?? '', $subject, $at( $message['when'] ), $at( $message['when'] ), $box[ $where ], empty( $message['deleted'] ) ? 0 : 1, $message['thread'] ) );
			foreach ( array( 0 => $message['to'], 1 => $message['cc'] ?? array() ) as $type => $list ) {
				foreach ( $list as $position => $who ) {
					$index->prepare( 'INSERT INTO recipients (message, address, type, position) VALUES (?, ?, ?, ?)' )->execute( array( $copy, $person[ $who ], $type, $position ) );
				}
			}
			foreach ( $message['names'] ?? array() as $n => $name ) {
				$index->prepare( 'INSERT INTO attachments (message, attachment_id, name) VALUES (?, ?, ?)' )->execute( array( $copy, (string) ( $n + 2 ), $name ) );
			}
			if ( ! empty( $message['absent'] ) ) {
				continue;
			}
			// A message's folder is told by its number, a thousand to a folder: 12345 is under 2/1.
			$thousands = intdiv( $copy, 1000 );
			$data      = "{$store}/ACCOUNT-1/{$boxes[ $where ][1]}/MAILBOX-1/Data/" . ( $thousands ? implode( '/', str_split( strrev( (string) $thousands ) ) ) . '/' : '' );
			is_dir( "{$data}Messages" ) || mkdir( "{$data}Messages", 0777, true );
			file_put_contents( "{$data}Messages/{$copy}" . ( empty( $message['partial'] ) ? '' : '.partial' ) . '.emlx', strlen( $message['raw'] ) . "\n" . $message['raw'] . "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<plist version=\"1.0\"><dict><key>flags</key><integer>1</integer></dict></plist>\n" );
			foreach ( $message['beside'] ?? array() as $name => $from ) {
				mkdir( "{$data}Attachments/{$copy}/2", 0777, true );
				copy( $from, "{$data}Attachments/{$copy}/2/{$name}" );
			}
		}
	}
	$index = null;
	return array(
		'store'   => $store,
		'address' => GENERATED_MAIL_COUNSEL,
		'zone'    => 'America/New_York',
	);
}
