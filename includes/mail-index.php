<?php
/**
 * The mail a case holds, as one list the mail tools read: each message with
 * everyone on it, what was attached and whether the words of each
 * attachment can be searched.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * Why an attachment is listed and not kept, in plain words; empty for one
 * that was kept as a paper. A name ending in .pdf in any case of letter is
 * kept when its bytes are a PDF: it is the bytes that decide.
 *
 * @param string $state The attachment's state: `kept`, `listed`, `absent` or `failed` (the LEXBUNKER_ATTACHED_ constants in includes/mail.php).
 * @param string $name  Its file name.
 *
 * @return string
 */
function lexbunker_mail_not_stored_why( string $state, string $name ): string {
	if ( LEXBUNKER_ATTACHED_ABSENT === $state ) {
		return 'not downloaded in Mail when this message was added, so the file itself is not in the case';
	}
	if ( LEXBUNKER_ATTACHED_LISTED === $state ) {
		return preg_match( '/\.pdf$/i', $name ) ? 'named as a PDF but its bytes are not a PDF, so it was not kept' : 'not a PDF, so it was not kept; only its name is listed';
	}
	return LEXBUNKER_ATTACHED_KEPT === $state ? '' : 'could not be kept';
}

/**
 * What was attached to a message, each file with what the record knows of it.
 * A PDF the site kept is a paper of its own, so its pages and whether
 * they have words come from that paper: `text_readable` is true only when
 * every page has words, whether the PDF's own text, OCR's reading or a
 * person's correction. A file that is not a PDF, and one Mail had not
 * downloaded, has no words in the record.
 *
 * @param array             $mail   The message's envelope, as lexbunker_mail_envelope() gives it.
 * @param array<int, array> $papers The case's papers by id, as lexbunker_paper_row() gives them.
 * @return list<array{name: string, file: string, paper: int, state: string, stored: bool, not_stored: string, pages: int, text_readable: bool}>
 */
function lexbunker_mail_attachment_rows( array $mail, array $papers ): array {
	$rows = array();
	foreach ( $mail['attachments'] as $one ) {
		$paper  = $papers[ (int) ( $one['paper'] ?? 0 ) ] ?? null;
		$state  = (string) ( $one['state'] ?? '' );
		$name   = (string) ( $one['name'] ?? '' );
		$rows[] = array(
			'name'          => $name,
			'file'          => $paper ? $paper['file'] : '',
			'paper'         => $paper ? $paper['id'] : 0,
			'state'         => $state,
			'stored'        => (bool) $paper,
			'not_stored'    => lexbunker_mail_not_stored_why( $state, $name ),
			'pages'         => $paper ? $paper['pages'] : 0,
			'text_readable' => $paper && $paper['pages'] > 0 && 0 === $paper['unread'],
		);
	}
	return $rows;
}

/**
 * Every mail message in a case, oldest first, as the mail tools read them,
 * with each one's thread and whether it was answered
 * (lexbunker_mail_threaded()).
 *
 * @param int $case_id The case.
 * @return list<array{id: int, file: string, key: string, subject: string, sent: string, at: int, date: string, from: array, to: list<array>, cc: list<array>, bcc: list<array>, in_reply_to: string, references: list<string>, automated: bool, attachments: list<array>, thread_id: string, missing_parent: bool, missing_parent_reason: string, missing_parent_ids: list<string>, reply_status: string, replied_by: array|null, replied_at: string|null, reply_unknown_reason: string}>
 */
function lexbunker_mail_case_index( int $case_id ): array {
	$papers = array_column( lexbunker_papers( $case_id ), null, 'id' );
	$rows   = array();
	foreach ( $papers as $paper ) {
		if ( ! $paper['mail'] ) {
			continue;
		}
		$mail   = $paper['mail'];
		$kept   = lexbunker_mail_stored_headers( $paper['id'] );
		$rows[] = array(
			'id'          => $paper['id'],
			'file'        => $paper['file'],
			'key'         => (string) get_post_meta( $paper['id'], '_lexbunker_message_id', true ),
			'subject'     => $paper['title'],
			'sent'        => $mail['sent'],
			'at'          => (int) strtotime( $mail['sent'] ),
			'date'        => $paper['filed'],
			'from'        => $mail['from'],
			'to'          => $mail['to'],
			'cc'          => $mail['cc'],
			'bcc'         => $kept['bcc'],
			'in_reply_to' => $kept['in_reply_to'],
			'references'  => $kept['references'],
			'automated'   => $kept['automated'],
			'attachments' => lexbunker_mail_attachment_rows( $mail, $papers ),
		);
	}
	usort( $rows, static fn ( array $a, array $b ): int => array( $a['at'], $a['id'] ) <=> array( $b['at'], $b['id'] ) );
	return lexbunker_mail_threaded( $rows );
}
