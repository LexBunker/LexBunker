<?php
/**
 * What a screen test uses to let mail arrive while the page is open: a
 * route, for a signed-in administrator only, that writes one more message
 * into the made-up Apple Mail store (bin/lib/generated-mail.php) and moves
 * a case's last automatic update back past the site's interval, so that the
 * next ask is due as it would be ten minutes on. Loaded as a must-use
 * plugin by tests/screen/site.mjs.
 *
 * @package LexBunker
 */

require_once dirname( __DIR__, 2 ) . '/bin/lib/generated-mail.php';

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'lexbunker-screen/v1',
			'/arrive',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn (): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): array {
					$n     = max( 1, (int) $request['n'] );
					$id    = 1100 + $n;
					$store = WP_CONTENT_DIR . '/screen-mail';
					$index = new PDO( 'sqlite:' . "{$store}/MailData/Envelope Index" );
					$index->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
					$find  = static fn ( string $sql, string $value ): int => (int) $index->query( 'SELECT ROWID FROM ' . $sql . $index->quote( $value ) )->fetchColumn();
					$from  = $find( 'addresses WHERE address = ', GENERATED_MAIL_COUNSEL );
					$to    = $find( 'addresses WHERE address = ', GENERATED_MAIL_CLIENT );
					$box   = $find( 'mailboxes WHERE url = ', 'imap://ACCOUNT-1/INBOX' );
					$title = "Arrived while open {$n}";
					$when  = 1_900_000_000 + $n * 3600;
					$raw   = 'From: "Sam Poe" <' . GENERATED_MAIL_COUNSEL . ">\r\nTo: <" . GENERATED_MAIL_CLIENT . ">\r\nSubject: {$title}\r\nDate: " . gmdate( 'D, j M Y H:i:s O', $when ) . "\r\nMessage-ID: <arrive{$n}@poe-law.example>\r\n\r\nThis message came after the page was opened.\r\n";
					$index->prepare( 'INSERT OR IGNORE INTO subjects (subject) VALUES (?)' )->execute( array( $title ) );
					$subject = $find( 'subjects WHERE subject = ', $title );
					$index->prepare( 'INSERT INTO message_global_data (message_id, message_id_header) VALUES (?, ?)' )->execute( array( 900 + $n, "<arrive{$n}@poe-law.example>" ) );
					$shared = (int) $index->lastInsertId();
					$index->prepare( 'INSERT INTO messages (ROWID, global_message_id, sender, subject_prefix, subject, date_sent, date_received, mailbox, deleted, conversation_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)' )
						->execute( array( $id, $shared, $from, '', $subject, $when, $when, $box, 900 + $n ) );
					$index->prepare( 'INSERT INTO recipients (message, address, type, position) VALUES (?, ?, 0, 0)' )->execute( array( $id, $to ) );
					$data = "{$store}/ACCOUNT-1/INBOX.mbox/MAILBOX-1/Data/1/Messages";
					is_dir( $data ) || mkdir( $data, 0777, true );
					file_put_contents( "{$data}/{$id}.emlx", strlen( $raw ) . "\n" . $raw . "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<plist version=\"1.0\"><dict><key>flags</key><integer>1</integer></dict></plist>\n" );
					// The interval has run out, as far as the site can tell.
					$case = (int) $request['case'];
					lexbunker_mail_keep_save( $case, array( 'auto_at' => 1 ) );
					delete_option( LEXBUNKER_MAIL_AUTO_TURN . $case );
					return array( 'id' => $id );
				},
			)
		);
	}
);
