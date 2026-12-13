<?php
/**
 * A made-up exported mailbox for the scorecard: two `.mbox` files, one of
 * them laid out as Apple Mail exports a mailbox, and a loose `.eml` file.
 * It uses the made-up people of bin/lib/generated-mail.php; every address
 * and word in it is invented.
 *
 * What is in it, by subject:
 *
 *   "Hearing on the motion"      counsel to client, copied to the clerk,
 *                                with a PDF, a Word file and the picture in
 *                                counsel's signature. One of its lines
 *                                begins "From ".
 *   "Re: Hearing on the motion"  client to counsel, answering the first and
 *                                quoting it. In the inbox file and the sent
 *                                file: two copies, one message.
 *   "Decision entered"           the clerk to the client, copied to counsel
 *                                in capital letters, with a PDF whose name
 *                                is in French and Japanese.
 *   "Lunch"                      someone whose address ends as counsel's
 *                                does. Never counsel.
 *   "Before the clocks change"   counsel to client at 01:30 on the night the
 *   "After the clocks change"    clocks go forward, dated in UTC, and an
 *                                hour later: 01:30 and 03:30 on the wall.
 *   "First half past one"        counsel to client at 01:30 on the night the
 *   "Second half past one"       clocks go back, and an hour later: 01:30
 *                                both times.
 *   "Re: Re: Hearing on the motion"  counsel to client, answering the
 *                                answer and naming only it: the third of
 *                                the conversation.
 *   "Notes for Thursday"         client to counsel and the clerk, a loose
 *                                `.eml` with Windows line ends.
 *
 * Between two of them the inbox file holds lines that are not a message.
 *
 * @package LexBunker
 */

/** The name of the PDF sent with "Decision entered". */
const GENERATED_MAILBOX_FOREIGN = 'Décision – 判決.pdf';

/**
 * Writes the export.
 *
 * @param string $folder The folder to write it in; made when it is not there, emptied of an older export when it is.
 * @param string $pdf    A PDF to send as the attachments.
 * @return string The folder.
 */
function lexbunker_generated_mailbox( string $folder, string $pdf ): string {
	$wipe = static function ( string $dir ) use ( &$wipe ): void {
		foreach ( is_dir( $dir ) ? array_diff( scandir( $dir ), array( '.', '..' ) ) : array() as $name ) {
			is_dir( "{$dir}/{$name}" ) ? $wipe( "{$dir}/{$name}" ) : unlink( "{$dir}/{$name}" );
		}
		is_dir( $dir ) && rmdir( $dir );
	};
	$wipe( $folder );
	mkdir( "{$folder}/Sent.mbox", 0777, true );
	mkdir( "{$folder}/loose", 0777, true );

	$counsel = 'Sam Poe <' . GENERATED_MAIL_COUNSEL . '>';
	$client  = 'Jane Q Roe <' . GENERATED_MAIL_CLIENT . '>';
	$packed  = chunk_split( base64_encode( (string) file_get_contents( $pdf ) ), 76, "\n" );
	$plain   = static fn ( string $from, string $to, string $date, string $id, string $subject, string $words, string $more = '' ): string
		=> "From: {$from}\nTo: {$to}\nDate: {$date}\nMessage-ID: <{$id}>\nSubject: {$subject}\n{$more}\n{$words}\n";

	$hearing = "From: {$counsel}\nTo: {$client}\nCc: " . GENERATED_MAIL_CLERK . "\nDate: Mon, 10 Mar 2031 14:32:05 -0400\nMessage-ID: <hearing@poe-law.example>\n"
		. "Subject: Hearing on the motion\nMIME-Version: 1.0\nContent-Type: multipart/mixed; boundary=\"edge\"\n\n"
		. "--edge\nContent-Type: text/plain; charset=utf-8\n\nThe hearing is set for the ninth.\n\nFrom here on, write to me and not the clerk.\n"
		. "--edge\nContent-Type: application/pdf; name=\"Order to show cause.pdf\"\nContent-Disposition: attachment; filename=\"Order to show cause.pdf\"\nContent-Transfer-Encoding: base64\n\n{$packed}"
		. "--edge\nContent-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document\nContent-Disposition: attachment; filename=\"Draft affidavit.docx\"\nContent-Transfer-Encoding: base64\n\n" . base64_encode( 'made-up words of a draft' ) . "\n"
		. "--edge\nContent-Type: image/png\nContent-ID: <signature@poe-law.example>\nContent-Disposition: inline; filename=\"logo.png\"\nContent-Transfer-Encoding: base64\n\n" . base64_encode( 'not really a picture' ) . "\n--edge--\n";

	$answer = $plain(
		$client,
		$counsel,
		'Tue, 11 Mar 2031 09:05:00 -0400',
		'answer@roe.example',
		'Re: Hearing on the motion',
		"Thank you. I will be there.\n\nOn Mar 10, 2031, Sam Poe wrote:\n> From: Sam Poe\n> The hearing is set for the ninth.",
		"In-Reply-To: <hearing@poe-law.example>\nReferences: <hearing@poe-law.example>\n"
	);

	$decision = 'From: ' . GENERATED_MAIL_CLERK . "\nTo: {$client}\nCc: \"Poe, Sam\" <SAM@POE-LAW.EXAMPLE>\nDate: Wed, 12 Mar 2031 16:00:00 -0400\nMessage-ID: <decision@court.example>\n"
		. "Subject: Decision entered\nMIME-Version: 1.0\nContent-Type: multipart/mixed; boundary=edge\n\n--edge\nContent-Type: text/plain\n\nThe decision is attached.\n"
		. "--edge\nContent-Type: application/pdf\nContent-Disposition: attachment; filename*=UTF-8''" . rawurlencode( GENERATED_MAILBOX_FOREIGN ) . "\nContent-Transfer-Encoding: base64\n\n{$packed}--edge--\n";

	$inbox = array(
		'From sam@poe-law.example Mon Mar 10 14:32:09 2031' => $hearing,
		'From jane@roe.example Tue Mar 11 09:05:02 2031'    => $answer,
		'From MAILER-DAEMON Tue Mar 11 10:00:00 2031'       => "these lines are in the file\nand are not a message\n",
		'From sam@poe-law.example Tue Mar 11 11:00:00 2031' => $plain( $counsel, $client, 'Tue, 11 Mar 2031 11:00:00 -0400', 'third@poe-law.example', 'Re: Re: Hearing on the motion', 'See you then.', "In-Reply-To: <answer@roe.example>\n" ),
		'From clerk@court.example Wed Mar 12 16:00:03 2031' => $decision,
		'From isam@poe-law.example Thu Mar 13 12:00:00 2031' => $plain( 'Isam Poe <' . GENERATED_MAIL_OTHER . '>', $client, 'Thu, 13 Mar 2031 12:00:00 -0400', 'lunch@poe-law.example', 'Lunch', 'Are you free at noon?' ),
		'From sam@poe-law.example Sun Mar  9 01:30:00 2031' => $plain( $counsel, $client, 'Sun, 9 Mar 2031 06:30:00 +0000', 'before@poe-law.example', 'Before the clocks change', 'Sent at half past one.' ),
		'From sam@poe-law.example Sun Mar  9 03:30:00 2031' => $plain( $counsel, $client, 'Sun, 9 Mar 2031 07:30:00 +0000', 'after@poe-law.example', 'After the clocks change', 'Sent an hour later.' ),
		'From sam@poe-law.example Sun Nov  2 01:30:00 2031' => $plain( $counsel, $client, 'Sun, 2 Nov 2031 01:30:00 -0400', 'first@poe-law.example', 'First half past one', 'Sent before the clocks went back.' ),
		'From sam@poe-law.example Sun Nov  2 01:30:01 2031' => $plain( $counsel, $client, 'Sun, 2 Nov 2031 01:30:00 -0500', 'second@poe-law.example', 'Second half past one', 'Sent after the clocks went back.' ),
	);
	// As an `.mbox` file is written: a "From " line before each message, an empty line after it, and a line of the message that begins "From " marked with ">".
	$mbox = static function ( array $messages ): string {
		$file = '';
		foreach ( $messages as $line => $message ) {
			$file .= $line . "\n" . preg_replace( '/^(>*From )/m', '>$1', $message ) . "\n";
		}
		return $file;
	};
	file_put_contents( "{$folder}/Inbox.mbox", $mbox( $inbox ) );
	file_put_contents( "{$folder}/Sent.mbox/mbox", $mbox( array( 'From jane@roe.example Tue Mar 11 09:05:00 2031' => $answer ) ) );
	file_put_contents(
		"{$folder}/loose/Notes for Thursday.eml",
		str_replace( "\n", "\r\n", $plain( $client, "{$counsel}, " . GENERATED_MAIL_CLERK, 'Thu, 13 Mar 2031 08:15:00 -0400', 'notes@roe.example', 'Notes for Thursday', 'My notes for the hearing are below.' ) )
	);
	return $folder;
}
