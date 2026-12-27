<?php
/**
 * What the large made-up case (bin/lib/stress-case.mjs) has beyond its
 * papers, for `node bin/try.mjs --stress`: a made-up Apple Mail store of a
 * few hundred messages with long subjects, most of them added to the case;
 * a few kept addresses; and a list of what an agent has read, with long
 * searches among the pages. Every person, address and word is invented.
 *
 * Run inside the throwaway WordPress once the case is imported:
 *
 *   wp eval-file wp-content/plugins/lexbunker/bin/lib/stress-seed.php
 *
 * The functions are also loaded, without running, by the few lines try.mjs
 * writes into mu-plugins, so the list of what was read can be written again
 * with the same ages before a picture is taken.
 *
 * @package LexBunker
 */

/** The large case's index number (STRESS.case_id in bin/lib/stress-case.mjs). */
const LEXBUNKER_STRESS_CASE = 'I2099000789';

/** How many messages the made-up store holds, and how many of them are added to the case. */
const LEXBUNKER_STRESS_MESSAGES = 320;
const LEXBUNKER_STRESS_ADDED    = 260;

/** The day the appraiser's mail is kept from, part way through the made-up store, so one kept address counts only its later mail. */
const LEXBUNKER_STRESS_KEPT_SINCE = '2030-09-01';

/** The made-up people who write to one another, by address: who they are, as Mail keeps a name. */
const LEXBUNKER_STRESS_PEOPLE = array(
	'counsel'   => array( 'morgan.poe@poe-doe-and-example-llp.example', 'Morgan T. Poe, Esq.' ),
	'paralegal' => array( 'sam.scribe@poe-doe-and-example-llp.example', 'Sam Scribe (Poe Doe & Example LLP)' ),
	'client'    => array( 'alexander@montgomery-roe-family.example', 'Alexander J Montgomery-Roe III' ),
	'opposing'  => array( 'jordan.doe@doe-family-law.example', 'Jordan Q. Doe' ),
	'clerk'     => array( 'part51-clerk@example-county-supreme-court.example', '' ),
	'court'     => array( 'efile-notices@example-courts.example', 'Example Courts E-Filing' ),
	'appraiser' => array( 'robin@example-valley-appraisals.example', 'Robin Example' ),
);

/** Two addresses kept by a slip of the hand, each one letter from a real one above: Mail holds nothing for either. */
const LEXBUNKER_STRESS_MISTYPED = array( 'morgan.poe@poe-doe-and-exmaple-llp.example', 'jordon.doe@doe-family-law.example' );

/** What the messages are about; each is a conversation of a few messages. */
const LEXBUNKER_STRESS_SUBJECTS = array(
	'Montgomery-Roe v. Montgomery-Roe, Index No. I2099000789 - proposed stipulation adjourning the motion for pendente lite relief (Mot. Seq. 004)',
	'Preliminary conference order and the dates for exchanging statements of net worth',
	'Your statement of net worth: the questions still open on the retirement accounts and the joint account',
	'Parenting schedule for the winter recess',
	'NYSCEF Notification: Example County Supreme Court - <DECISION + ORDER ON MOTION> I2099000789 (ALEXANDER J MONTGOMERY-ROE III v. CATHERINE R MONTGOMERY-ROE)',
	'Appraisal of the marital residence',
	'Draft affidavit in opposition to the cross-motion for interim counsel fees - please read before Thursday',
	'Call tomorrow?',
	'Subpoena to Example Savings for the statements of the joint account, January 2028 to date',
	'Compliance conference adjourned',
);

/**
 * Writes the made-up Mail store: an Envelope Index with the tables the
 * plugin reads, and each message as an `.emlx` file where Mail keeps one.
 *
 * @param string $store The folder to write it in; emptied of an older store first.
 * @param string $pdf   A PDF to send with a few of the messages.
 * @return int[] The numbers Mail would give the messages.
 */
function lexbunker_stress_mail_store( string $store, string $pdf ): array {
	$wipe = static function ( string $folder ) use ( &$wipe ): void {
		foreach ( is_dir( $folder ) ? array_diff( scandir( $folder ), array( '.', '..' ) ) : array() as $name ) {
			is_dir( "{$folder}/{$name}" ) ? $wipe( "{$folder}/{$name}" ) : unlink( "{$folder}/{$name}" );
		}
		is_dir( $folder ) && rmdir( $folder );
	};
	$wipe( $store );
	$data = "{$store}/ACCOUNT-1/INBOX.mbox/MAILBOX-1/Data/Messages";
	mkdir( "{$store}/MailData", 0777, true );
	mkdir( $data, 0777, true );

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
	$index->beginTransaction();
	$person = array();
	foreach ( LEXBUNKER_STRESS_PEOPLE as $who => $one ) {
		$index->prepare( 'INSERT INTO addresses (address, comment) VALUES (?, ?)' )->execute( $one );
		$person[ $who ] = (int) $index->lastInsertId();
	}
	$index->prepare( 'INSERT INTO mailboxes (url) VALUES (?)' )->execute( array( 'imap://ACCOUNT-1/INBOX' ) );
	$box = (int) $index->lastInsertId();

	$zone   = new DateTimeZone( 'America/New_York' );
	$said   = static fn ( string $who ): string => ( '' === LEXBUNKER_STRESS_PEOPLE[ $who ][1] ? '' : '"' . LEXBUNKER_STRESS_PEOPLE[ $who ][1] . '" ' ) . '<' . LEXBUNKER_STRESS_PEOPLE[ $who ][0] . '>';
	$packed = chunk_split( base64_encode( (string) file_get_contents( $pdf ) ) );
	$others = array( 'client', 'opposing', 'paralegal', 'clerk', 'appraiser' );
	$when   = ( new DateTimeImmutable( '2030-01-08 09:12:00', $zone ) )->getTimestamp();
	$ids    = array();
	$thread = 0;
	$left   = 0;
	$topic  = '';
	$with   = 'client';
	for ( $id = 1; $id <= LEXBUNKER_STRESS_MESSAGES; $id++ ) {
		// A conversation is one to seven messages on one subject between counsel and one other; then another begins.
		if ( 0 === $left ) {
			++$thread;
			$left  = 1 + ( $thread * 5 ) % 7;
			$topic = LEXBUNKER_STRESS_SUBJECTS[ $thread % count( LEXBUNKER_STRESS_SUBJECTS ) ];
			$with  = str_starts_with( $topic, 'NYSCEF Notification' ) ? 'court' : $others[ $thread % count( $others ) ];
			$first = true;
		}
		--$left;
		$when   += 3600 * ( 2 + ( $id * 7 ) % 53 );
		$from    = 'court' === $with ? 'court' : ( 0 === $id % 2 ? 'counsel' : $with );
		$to      = 'counsel' === $from ? $with : 'counsel';
		$prefix  = $first ? '' : 'Re: ';
		$first   = false;
		$sends   = 0 === $id % 27 && 'court' !== $with;
		$date    = ( new DateTimeImmutable( '@' . $when ) )->setTimezone( $zone )->format( 'D, j M Y H:i:s O' );
		$words   = "This is message {$id} of the made-up mail.\r\n\r\nThe statement of the joint account and the proposed schedule are as we discussed. Please tell me by Thursday whether the dates work.\r\n";
		$head    = "From: {$said( $from )}\r\nTo: {$said( $to )}\r\nCc: {$said( 'paralegal' )}\r\nSubject: {$prefix}{$topic}\r\nDate: {$date}\r\nMessage-ID: <stress-{$id}@example>\r\nMIME-Version: 1.0\r\n" . ( 'court' === $with ? "Auto-Submitted: auto-generated\r\n" : '' );
		$raw     = $sends
			? "{$head}Content-Type: multipart/mixed; boundary=\"edge\"\r\n\r\n--edge\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$words}--edge\r\nContent-Type: application/pdf; name=\"Proposed stipulation of adjournment.pdf\"\r\nContent-Disposition: attachment; filename=\"Proposed stipulation of adjournment.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n{$packed}--edge--\r\n"
			: "{$head}Content-Type: text/plain; charset=utf-8\r\n\r\n{$words}";
		$index->prepare( 'INSERT OR IGNORE INTO subjects (subject) VALUES (?)' )->execute( array( $topic ) );
		$subject = (int) $index->query( 'SELECT ROWID FROM subjects WHERE subject = ' . $index->quote( $topic ) )->fetchColumn();
		$index->prepare( 'INSERT INTO message_global_data (message_id, message_id_header) VALUES (?, ?)' )->execute( array( $id, "<stress-{$id}@example>" ) );
		$index->prepare( 'INSERT INTO messages (ROWID, global_message_id, sender, subject_prefix, subject, date_sent, date_received, mailbox, deleted, conversation_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)' )
			->execute( array( $id, (int) $index->lastInsertId(), $person[ $from ], $prefix, $subject, $when, $when, $box, $thread ) );
		$index->prepare( 'INSERT INTO recipients (message, address, type, position) VALUES (?, ?, 0, 0)' )->execute( array( $id, $person[ $to ] ) );
		$index->prepare( 'INSERT INTO recipients (message, address, type, position) VALUES (?, ?, 1, 0)' )->execute( array( $id, $person['paralegal'] ) );
		if ( $sends ) {
			$index->prepare( 'INSERT INTO attachments (message, attachment_id, name) VALUES (?, ?, ?)' )->execute( array( $id, '2', 'Proposed stipulation of adjournment.pdf' ) );
		}
		file_put_contents( "{$data}/{$id}.emlx", strlen( $raw ) . "\n" . $raw . "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<plist version=\"1.0\"><dict><key>flags</key><integer>1</integer></dict></plist>\n" );
		$ids[] = $id;
	}
	$index->commit();
	$index = null;
	return $ids;
}

/** What an agent searched for, as long as an agent's searches are. */
const LEXBUNKER_STRESS_SEARCHES = array(
	'pendente lite maintenance arrears and interim counsel fees awarded after the preliminary conference',
	'statement of net worth retirement accounts joint account Example Savings transfers before commencement',
	'temporary custody school week alternate weekends Wednesday evening parenting schedule winter recess',
	'appraisal of the marital residence exchanged under the preliminary conference order',
	'order to show cause exclusive occupancy',
	'subpoena duces tecum Example Savings statements of the joint account January 2028 to date so ordered',
	'net worth',
	'cross-motion for interim counsel fees opposition affirmation reply further support compliance conference adjourned',
);

/**
 * Writes the list of what an agent has read anew: bursts of searches and
 * pages in the large case, the newest a little over two hours old, and a
 * few lines in another case, so the list is as it looks after days of work.
 *
 * @return int How many lines were written.
 */
function lexbunker_stress_reads(): int {
	$case = lexbunker_find_case( LEXBUNKER_STRESS_CASE );
	if ( ! $case ) {
		return 0;
	}
	lexbunker_clear_reads();
	$papers = array_values( array_filter( lexbunker_papers( $case['id'] ), static fn ( array $paper ): bool => null !== $paper['number'] && $paper['pages'] > 0 && empty( $paper['mail'] ) ) );
	$other  = null;
	foreach ( lexbunker_cases() as $held ) {
		if ( $held['id'] !== $case['id'] && 'nyscef' === $held['court'] ) {
			$other = $held;
			break;
		}
	}
	$line  = static fn ( array $in, string $tool, string $said, int $paper = 0, int $page = 0 ): array => array(
		'tool'    => $tool,
		'case_id' => $in['id'],
		'case'    => $in['name'],
		'paper'   => $paper,
		'page'    => $page,
		'said'    => $said,
	);
	$lines = array();
	for ( $n = 0; $n < 140; $n++ ) {
		$paper = $papers[ ( $n * 37 ) % count( $papers ) ];
		$page  = 1 + ( $n * 5 ) % max( 1, (int) $paper['pages'] );
		$cite  = lexbunker_cite( 'nyscef', $paper['number'], $page );
		$kind  = $n % 9;
		if ( 0 === $kind || 4 === $kind ) {
			$lines[] = $line( $case, 'search', 'searched “' . LEXBUNKER_STRESS_SEARCHES[ ( $n * 3 ) % count( LEXBUNKER_STRESS_SEARCHES ) ] . '”' );
		} elseif ( 7 === $kind && 0 === $n % 2 ) {
			$lines[] = $line( $case, 'timeline', 'looked at the timeline, 2030-0' . ( 1 + $n % 9 ) . '-01 to 2031-0' . ( 1 + $n % 9 ) . '-28' );
		} elseif ( 7 === $kind ) {
			$lines[] = $line( $case, 'cite', "cited {$cite}; " . lexbunker_cite( 'nyscef', $papers[ ( $n * 11 ) % count( $papers ) ]['number'], 2 ) );
		} elseif ( 8 === $kind && 0 === $n % 2 ) {
			$lines[] = $line( $case, 'emails', 'listed mail (' . ( 12 + $n ) . ' found)' );
		} elseif ( 8 === $kind ) {
			$lines[] = $line( $case, 0 === $n % 3 ? 'case-status' : 'email-thread', 0 === $n % 3 ? 'asked where the case stands' : 'read a mail thread of ' . ( 2 + $n % 7 ) );
		} else {
			$lines[] = $line( $case, 'document', "read {$cite}", (int) $paper['id'], $page );
		}
		if ( $other && 0 === $n % 40 ) {
			$lines[] = $line( $other, 'search', 'searched “temporary custody”' );
		}
	}
	// The first line is the newest. The agent works in bursts: a line every few seconds, then hours of nothing.
	$at   = time() - 2 * HOUR_IN_SECONDS - 5 * MINUTE_IN_SECONDS;
	$ages = array();
	foreach ( array_keys( $lines ) as $back ) {
		$ages[] = $at;
		$at    -= 0 === ( $back + 1 ) % 17 ? 9 * HOUR_IN_SECONDS + 40 * MINUTE_IN_SECONDS : 20 + ( $back * 13 ) % 70;
	}
	// Written oldest first, as they would have come.
	for ( $back = count( $lines ) - 1; $back >= 0; $back-- ) {
		lexbunker_keep_read( $lines[ $back ], $ages[ $back ] );
	}
	return count( $lines );
}

/** Writes the store, adds most of its mail to the large case, keeps ten addresses up to date, and writes what an agent has read. */
function lexbunker_stress_seed(): void {
	$case = lexbunker_find_case( LEXBUNKER_STRESS_CASE );
	if ( ! $case ) {
		echo "The large case is not on this site.\n";
		return;
	}
	$pdfs = glob( $case['folder'] . '/1_*.pdf' );
	$ids  = lexbunker_stress_mail_store( WP_CONTENT_DIR . '/stress-mail', (string) $pdfs[0] );
	$told = lexbunker_add_mail( $case['id'], array_slice( $ids, 0, LEXBUNKER_STRESS_ADDED ) );
	// Ten kept addresses, in the states the Mail dialog tells apart: most counted in Mail, as a search or an Update leaves them; one kept only from a day; two that are a slip of the hand for another and so match nothing; one kept and never looked for.
	$kept = array(
		LEXBUNKER_STRESS_PEOPLE['counsel'][0]   => array(),
		LEXBUNKER_STRESS_PEOPLE['paralegal'][0] => array(),
		LEXBUNKER_STRESS_PEOPLE['opposing'][0]  => array(),
		LEXBUNKER_STRESS_PEOPLE['clerk'][0]     => array( 'from' ),
		'@example-valley-appraisals.example'    => array( 'from', 'to' ),
		LEXBUNKER_STRESS_MISTYPED[0]            => array(),
		LEXBUNKER_STRESS_PEOPLE['court'][0]     => array( 'from' ),
		LEXBUNKER_STRESS_PEOPLE['appraiser'][0] => array(),
		LEXBUNKER_STRESS_MISTYPED[1]            => array( 'from', 'to' ),
	);
	foreach ( $kept as $address => $roles ) {
		lexbunker_mail_keep_address( $case['id'], $address, $roles, LEXBUNKER_STRESS_PEOPLE['appraiser'][0] === $address ? LEXBUNKER_STRESS_KEPT_SINCE : null );
		$roles = $roles ? $roles : LEXBUNKER_MAIL_ROLES;
		$found = lexbunker_mail_find( $address, $roles );
		lexbunker_mail_note_search(
			$case['id'],
			array(
				'address' => $address,
				'roles'   => $roles,
				'since'   => '',
				'until'   => '',
				'keyword' => '',
			),
			is_wp_error( $found ) ? null : $found
		);
	}
	lexbunker_mail_keep_address( $case['id'], LEXBUNKER_STRESS_PEOPLE['client'][0], array() );
	// Not by itself: the mail left unadded stays so, and the Mail dialog shows messages the case holds beside ones it does not.
	lexbunker_mail_keep_save( $case['id'], array( 'auto' => false ) );
	echo is_wp_error( $told ) ? $told->get_error_message() . "\n" : count( $told['added'] ) . ' messages added, ' . count( $told['failed'] ) . " failed.\n";
	echo lexbunker_stress_reads() . " lines of what an agent read.\n";
}

// Run by `wp eval-file`; only loaded, for its functions, by the lines try.mjs writes into mu-plugins, which a page asks for.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	lexbunker_stress_seed();
}
