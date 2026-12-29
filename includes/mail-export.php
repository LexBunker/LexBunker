<?php
/**
 * What a case's mail is written out as, for an exhibit: each message as a
 * PDF with the message itself beside it, all of them as one PDF in the order
 * they were sent, every file that was attached to them, and a list that
 * says where each file came from.
 *
 * Only messages a person added to the case are written out. Each is read
 * again from the copy the site kept of it as it was sent, so a file here is
 * the sender's own bytes, and the list gives the SHA-256 of each to show it.
 *
 * Written twice, the folder is the same: a file's name is made from its
 * message and its own name, nothing in a file or the list is the time of
 * writing, and a file already there with the same bytes is left as it is.
 *
 * The folder is, unless another is named, `Correspondence` in the case's own
 * folder, under the address asked for, and for a case limited to an index
 * number, under that number first, so that two cases of one folder do not
 * write into each other's folder or list. Everything in that folder is the
 * court's papers but this: the import passes over each file an export's
 * list names (lexbunker_folder_pdfs()), so nothing written here comes back
 * as a paper, and a PDF a person put in `Correspondence` by hand is read as
 * it always was.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The list written beside the files for a spreadsheet. */
const LEXBUNKER_MANIFEST_CSV = 'manifest.csv';

/** The same list for a program: the same rows, each with every column by name. */
const LEXBUNKER_MANIFEST_JSON = 'manifest.json';

/** What a row of the list holds, in the order the spreadsheet's columns run. */
const LEXBUNKER_MANIFEST_COLUMNS = array( 'file', 'kind', 'name', 'sent', 'from', 'subject', 'message_id', 'message_file', 'bytes', 'sha256', 'inline', 'note', 'error' );

/** A row's `kind` for a file that was attached to a message. */
const LEXBUNKER_EXPORT_ATTACHMENT = 'attachment';

/** A row's `kind` for a message written as a PDF. */
const LEXBUNKER_EXPORT_PDF = 'message';

/** A row's `kind` for the message itself, as it was sent (`.eml`). */
const LEXBUNKER_EXPORT_EML = 'original';

/** A row's `kind` for the one PDF of all the messages. */
const LEXBUNKER_EXPORT_COMBINED = 'combined';

/** The folder in a case's own folder that exports are written under. */
const LEXBUNKER_EXPORT_FOLDER = 'Correspondence';

/** The name of the folder for every message, when no address was asked for. */
const LEXBUNKER_EXPORT_ALL = 'All mail';

/** The name of the one PDF that holds every message written out. */
const LEXBUNKER_EXPORT_COMBINED_NAME = 'All messages.pdf';

/** The most letters of a subject a file's name takes. */
const LEXBUNKER_EXPORT_SUBJECT = 80;

/** The font PDFs are set in, inside the plugin's folder (bin/vendor-assets.mjs puts it there). */
const LEXBUNKER_EXPORT_FONT = '/assets/vendor/fonts/LiberationSans-Regular.ttf';

/** Letters a file's name may not hold on one system or another, and the marks that would make a name a path; each is written as "_". */
const LEXBUNKER_UNSAFE_NAME = '/[\x00-\x1F\x7F\/\\\\:*?"<>|]/';

/**
 * A name a sender gave a file, made safe to write: no folder before it, no
 * letter a file system refuses, no dot at its start. It is otherwise the
 * sender's, in whatever alphabet.
 *
 * @param string $name The name as the message gives it.
 * @return string The name; '' when nothing of it is left.
 */
function lexbunker_safe_name( string $name ): string {
	$name = (string) preg_replace( LEXBUNKER_UNSAFE_NAME, '_', basename( str_replace( '\\', '/', trim( $name ) ) ) );
	return ltrim( trim( $name ), '.' );
}

/**
 * The messages a case holds, the oldest first, and of them only those from,
 * to or copied to the addresses asked for when any are.
 *
 * @param int      $case_id The case.
 * @param string[] $who     Addresses and domains, as lexbunker_mail_who() gives them; none for every message.
 * @return list<array> Each as lexbunker_paper_row() gives a paper, with its file's `path`.
 */
function lexbunker_case_mail( int $case_id, array $who = array() ): array {
	$mail = array();
	foreach ( lexbunker_papers( $case_id ) as $paper ) {
		if ( ! $paper['mail'] ) {
			continue;
		}
		$people = array_merge( array( $paper['mail']['from'] ), $paper['mail']['to'], $paper['mail']['cc'] );
		if ( $who && ! array_filter( $people, static fn ( array $one ): bool => lexbunker_mail_is( $one['address'], $who ) ) ) {
			continue;
		}
		$mail[] = $paper + array(
			'path' => (string) get_post_meta( $paper['id'], '_lexbunker_path', true ),
			'key'  => (string) get_post_meta( $paper['id'], '_lexbunker_message_id', true ),
		);
	}
	usort( $mail, static fn ( array $a, array $b ): int => array( strtotime( $a['mail']['sent'] ), $a['key'] ) <=> array( strtotime( $b['mail']['sent'] ), $b['key'] ) );
	return $mail;
}

/**
 * Writes every file attached to a case's messages into one folder, and the
 * list of them beside (`manifest.csv` and `manifest.json`).
 *
 * A file is named for when its message was sent, a mark that is the
 * message's own, and the name the sender gave it: "2031-03-10 1432 1a2b3c4d
 * Order to show cause.pdf". Two files of one name in one message are told
 * apart by a number. The picture in a signature, and any other picture set
 * among a message's words, is left out unless asked for.
 *
 * The list has a row for each file: the name it was written under, the name
 * the sender gave it, when its message was sent, who sent it, the subject,
 * the Message-ID, the name of the site's copy of the message, the file's
 * size, its SHA-256, and whether it was a picture among the words. What
 * could not be written has a row too, with `error` saying why, and the rest
 * is written all the same: a message whose copy can no longer be read, and
 * an attachment Mail had not downloaded when the message was added.
 *
 * @param int      $case_id The case.
 * @param string   $folder  The folder to write into; made when it is not there.
 * @param string[] $who     Only the messages from, to or copied to these addresses and domains; none for every message.
 * @param bool     $inline  Whether the pictures set among a message's words are written too.
 * @param bool     $listed  Whether the list is written here. It is not when this is one part of a fuller export, which writes the list of everything itself.
 * @return array{folder: string, messages: int, written: int, errors: int, rows: list<array<string, string|int>>}|WP_Error
 */
function lexbunker_mail_extract( int $case_id, string $folder, array $who = array(), bool $inline = false, bool $listed = true ) {
	$folder = rtrim( $folder, '/' );
	if ( '' === $folder || ! wp_mkdir_p( $folder ) || ! wp_is_writable( $folder ) ) {
		return new WP_Error( 'lexbunker_export_no_room', __( 'The site could not write to that folder. Give the full path of a folder this computer lets WordPress write in.', 'lexbunker' ), array( 'status' => 400 ) );
	}
	$mail = lexbunker_case_mail( $case_id, $who );
	$rows = array();
	foreach ( $mail as $paper ) {
		$sent = date_create_immutable( $paper['mail']['sent'] );
		$base = array(
			'file'         => '',
			'kind'         => LEXBUNKER_EXPORT_ATTACHMENT,
			'name'         => '',
			'sent'         => $paper['mail']['sent'],
			'from'         => $paper['mail']['from']['address'],
			'subject'      => $paper['title'],
			'message_id'   => $paper['key'],
			'message_file' => $paper['file'],
			'bytes'        => 0,
			'sha256'       => '',
			'inline'       => 'no',
			'note'         => '',
			'error'        => '',
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the site's own copy of the message, read whole because a message is parsed whole.
		$raw = is_readable( $paper['path'] ) ? (string) file_get_contents( $paper['path'] ) : '';
		if ( '' === $raw ) {
			$rows[] = array( 'error' => __( 'The copy of this message the site kept can no longer be read.', 'lexbunker' ) ) + $base;
			continue;
		}
		$read = lexbunker_mime_read( $raw );
		// A part Mail emptied is no file: the attachment is a paper of the case, or listed below as not downloaded.
		$parts = array_map( static fn ( array $part ): array => $part + array( 'inline' => 'no' ), array_values( array_filter( $read['attachments'], static fn ( array $part ): bool => '' !== $part['bytes'] ) ) );
		foreach ( $inline ? $read['inline'] : array() as $part ) {
			$parts[] = $part + array( 'inline' => 'yes' );
		}
		$stem  = ( $sent ? $sent->format( 'Y-m-d Hi' ) : '0000-00-00 0000' ) . ' ' . substr( sha1( $paper['key'] ), 0, 8 ) . ' ';
		$taken = array();
		foreach ( $parts as $at => $part ) {
			$safe = lexbunker_safe_name( $part['name'] );
			$safe = '' !== $safe ? $safe : 'attachment ' . ( $at + 1 );
			$name = $safe;
			$n    = 1;
			while ( isset( $taken[ strtolower( $name ) ] ) ) {
				++$n;
				$dot  = strrpos( $safe, '.' );
				$name = $dot ? substr( $safe, 0, $dot ) . " ({$n})" . substr( $safe, $dot ) : "{$safe} ({$n})";
			}
			$taken[ strtolower( $name ) ] = true;
			$row                          = array(
				'file'   => $stem . $name,
				'name'   => $part['name'],
				'bytes'  => strlen( $part['bytes'] ),
				'sha256' => hash( 'sha256', $part['bytes'] ),
				'inline' => $part['inline'],
			) + $base;
			$path                         = "{$folder}/{$row['file']}";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the attachment's own bytes, to the folder the person named.
			if ( ! ( is_file( $path ) && hash_file( 'sha256', $path ) === $row['sha256'] ) && false === file_put_contents( $path, $part['bytes'] ) ) {
				$row['error'] = __( 'The file could not be written to the folder.', 'lexbunker' );
			}
			$rows[] = $row;
		}
		// What the message was added without: named by Mail's index, never downloaded, and so in no copy the site has.
		foreach ( $paper['mail']['attachments'] as $one ) {
			if ( LEXBUNKER_ATTACHED_ABSENT === $one['state'] ) {
				$rows[] = array(
					'name'  => $one['name'],
					'error' => __( 'Mail had not downloaded this attachment when the message was added. Open the message in Mail so it downloads, then add the message again.', 'lexbunker' ),
				) + $base;
			}
		}
	}

	foreach ( $rows as &$row ) {
		$row = array_merge( array_fill_keys( LEXBUNKER_MANIFEST_COLUMNS, '' ), $row );
	}
	unset( $row );
	// Written alone, the attachments leave the messages an earlier export wrote where they are, and still listed.
	if ( $listed && ! lexbunker_manifest_write( $folder, $rows, array( LEXBUNKER_EXPORT_PDF, LEXBUNKER_EXPORT_EML, LEXBUNKER_EXPORT_COMBINED ) ) ) {
		return new WP_Error( 'lexbunker_export_no_room', __( 'The list of what was written could not be written to the folder. Check that WordPress may write in it, then write again.', 'lexbunker' ), array( 'status' => 500 ) );
	}
	$errors = count( array_filter( $rows, static fn ( array $row ): bool => '' !== $row['error'] ) );
	return array(
		'folder'   => $folder,
		'messages' => count( $mail ),
		'written'  => count( $rows ) - $errors,
		'errors'   => $errors,
		'rows'     => $rows,
	);
}

/**
 * The rows of the list an export left in a folder, each with every column.
 *
 * @param string $folder The folder.
 * @return list<array<string, string|int>> The rows; none for a folder no export wrote in, or a list that is not of this making.
 */
function lexbunker_manifest_rows( string $folder ): array {
	$list = "{$folder}/" . LEXBUNKER_MANIFEST_JSON;
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small file on this computer.
	$read = is_readable( $list ) ? json_decode( (string) file_get_contents( $list ), true ) : null;
	$rows = array();
	foreach ( is_array( $read ) ? $read : array() as $row ) {
		// Only a list of this making is believed: each of its rows says what kind of file it names and which message it came from.
		if ( is_array( $row ) && isset( $row['file'], $row['kind'], $row['message_id'] ) && '' !== $row['file'] && basename( (string) $row['file'] ) === $row['file'] ) {
			$rows[] = array_merge( array_fill_keys( LEXBUNKER_MANIFEST_COLUMNS, '' ), array_intersect_key( $row, array_flip( LEXBUNKER_MANIFEST_COLUMNS ) ) );
		}
	}
	return $rows;
}

/**
 * Writes the two lists of what an export wrote, beside the files:
 * `manifest.csv` for a spreadsheet and `manifest.json` for a program, the
 * same rows in each.
 *
 * The folder is left holding what the list names and nothing else of an
 * export's. A file an earlier export wrote that this one did not (a message
 * since taken out of the case, the one PDF of everything when it is not
 * asked for again) is deleted, when it still holds what that export wrote;
 * a file changed since is someone's own and is left. A file of a kind this
 * writing does not make is kept and stays on the list.
 *
 * @param string                          $folder The export's folder.
 * @param list<array<string, string|int>> $rows   The rows, each with every column of LEXBUNKER_MANIFEST_COLUMNS in that order; the rows kept from the list before are added to them.
 * @param string[]                        $keep   The kinds of file this writing does not make, whose rows and files stay.
 * @return bool Whether both were written.
 */
function lexbunker_manifest_write( string $folder, array &$rows, array $keep = array() ): bool {
	$named = array_fill_keys( array_map( 'strtolower', array_map( 'strval', array_column( $rows, 'file' ) ) ), true );
	foreach ( lexbunker_manifest_rows( $folder ) as $old ) {
		$path = "{$folder}/{$old['file']}";
		if ( isset( $named[ strtolower( (string) $old['file'] ) ] ) || ! is_file( $path ) ) {
			continue;
		}
		if ( in_array( $old['kind'], $keep, true ) ) {
			$rows[] = $old;
		} elseif ( '' !== $old['sha256'] && hash_file( 'sha256', $path ) === $old['sha256'] ) {
			wp_delete_file( $path );
		}
	}
	// phpcs:disable WordPress.WP.AlternativeFunctions -- the two lists, written whole to the folder the person named.
	$csv = fopen( 'php://temp', 'r+' );
	fputcsv( $csv, LEXBUNKER_MANIFEST_COLUMNS, ',', '"', '' );
	foreach ( $rows as $row ) {
		fputcsv( $csv, array_map( 'strval', array_values( $row ) ), ',', '"', '' );
	}
	$sheet = (string) stream_get_contents( $csv, -1, 0 );
	fclose( $csv );
	// A list that already says this is left as it is, so writing the same export twice touches nothing.
	$put = static fn ( string $path, string $bytes ): bool => ( is_file( $path ) && file_get_contents( $path ) === $bytes ) || false !== file_put_contents( $path, $bytes );
	return $put( "{$folder}/" . LEXBUNKER_MANIFEST_CSV, $sheet )
		&& $put( "{$folder}/" . LEXBUNKER_MANIFEST_JSON, wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
	// phpcs:enable WordPress.WP.AlternativeFunctions
}

/**
 * The names of the files in a folder that an export wrote there, by its
 * list: what the import passes over when the folder is inside a case's.
 *
 * @param string $folder The folder.
 * @return array<string, true> The names, in small letters; none for a folder no export wrote in.
 */
function lexbunker_manifest_names( string $folder ): array {
	return array_fill_keys( array_map( 'strtolower', array_map( 'strval', array_column( lexbunker_manifest_rows( $folder ), 'file' ) ) ), true );
}

/**
 * Where a case's mail is written out when no folder is named:
 * `Correspondence` in the case's own folder, under the address asked for
 * ("sam@example.com", "example.com" for a whole domain, several joined with
 * " + "), or "All mail" when none was. A case limited to an index number
 * (lexbunker_import_folder()) has a folder of its own in `Correspondence`,
 * named for the number, as the folder may be the case of another number too.
 *
 * @param int      $case_id The case.
 * @param string[] $who     The addresses and domains asked for.
 * @return string|WP_Error The folder's path.
 */
function lexbunker_export_folder( int $case_id, array $who ) {
	$home = rtrim( (string) get_term_meta( $case_id, 'folder', true ), '/' );
	if ( '' === $home || ! is_dir( $home ) ) {
		return new WP_Error( 'lexbunker_export_no_room', __( 'The case\'s folder is not where it was, so there is nowhere of its own to write to. Name a folder to write into.', 'lexbunker' ), array( 'status' => 409 ) );
	}
	$name = lexbunker_safe_name( implode( ' + ', array_map( static fn ( string $one ): string => ltrim( $one, '@' ), $who ) ) );
	$only = lexbunker_safe_name( (string) get_term_meta( $case_id, 'only', true ) );
	return "{$home}/" . LEXBUNKER_EXPORT_FOLDER . ( '' !== $only ? "/{$only}" : '' ) . '/' . ( '' !== $name ? $name : LEXBUNKER_EXPORT_ALL );
}

/**
 * A message as a section of a PDF (lexbunker_pdf_write()): who it is from
 * and to, when it was sent on the mail clock, its subject, the names of what
 * was attached, and then its words as the sender wrote them.
 *
 * @param array  $paper The message, as lexbunker_case_mail() gives it.
 * @param string $raw   The message as it was sent.
 * @return array{title: string, head: list<string>, body: string}
 */
function lexbunker_mail_section( array $paper, string $raw ): array {
	$mail = $paper['mail'];
	$sent = date_create_immutable( $mail['sent'] );
	$head = array(
		'From: ' . ( '' === $mail['from']['address'] ? '' : lexbunker_mail_person( $mail['from'] ) ),
		'To: ' . implode( ', ', array_map( 'lexbunker_mail_person', $mail['to'] ) ),
	);
	if ( $mail['cc'] ) {
		$head[] = 'Cc: ' . implode( ', ', array_map( 'lexbunker_mail_person', $mail['cc'] ) );
	}
	$head[] = 'Date: ' . ( $sent ? $sent->format( 'D, j M Y H:i:s O' ) : '' );
	$head[] = 'Subject: ' . $paper['title'];
	if ( $mail['attachments'] ) {
		$head[] = 'Attachments: ' . implode( ', ', array_map( static fn ( array $one ): string => $one['name'] . ( LEXBUNKER_ATTACHED_ABSENT === $one['state'] ? ' (not downloaded in Mail)' : '' ), $mail['attachments'] ) );
	}
	return array(
		'title' => ( $sent ? $sent->format( 'Y-m-d H:i' ) . ' ' : '' ) . $paper['title'],
		'head'  => $head,
		'body'  => lexbunker_mime_read( $raw )['text'],
	);
}

/**
 * Writes a case's mail out for an exhibit, the oldest message first: each
 * message as a PDF (who it is from and to, when, its subject, what was
 * attached, its words) with the message itself beside it as `.eml`; every
 * file attached to them (lexbunker_mail_extract()); when asked, one PDF of
 * all the messages with a bookmark for each; and the list of all of it.
 *
 * A message's two files are named as its attachments are, with its subject:
 * "2031-03-10 1432 1a2b3c4d Hearing on the motion.pdf". The list has a row
 * for each file written, of a `kind`: `message`, `original`, `attachment`
 * or `combined`. A PDF that could not draw some of a message's characters
 * says how many in its row's `note`; the `.eml` beside it has them all.
 *
 * @param int      $case_id  The case.
 * @param string   $folder   The folder to write into; '' for the case's own (lexbunker_export_folder()).
 * @param string[] $who      Only the messages from, to or copied to these addresses and domains; none for every message.
 * @param bool     $combined Whether one PDF of all the messages is written too.
 * @param bool     $inline   Whether the pictures set among a message's words are written too.
 * @return array{folder: string, messages: int, written: int, errors: int, rows: list<array<string, string|int>>}|WP_Error
 */
function lexbunker_mail_export( int $case_id, string $folder = '', array $who = array(), bool $combined = false, bool $inline = false ) {
	// Asked before anything is written, so a plugin without its font leaves the folder as it was.
	$font = dirname( LEXBUNKER_FILE ) . LEXBUNKER_EXPORT_FONT;
	if ( ! lexbunker_font_read( $font ) ) {
		return new WP_Error( 'lexbunker_export_no_font', __( 'The font the PDFs are set in is not in the plugin\'s folder. Install the plugin again from its release.', 'lexbunker' ), array( 'status' => 500 ) );
	}
	$folder = '' !== $folder ? $folder : lexbunker_export_folder( $case_id, $who );
	$files  = is_wp_error( $folder ) ? $folder : lexbunker_mail_extract( $case_id, $folder, $who, $inline, false );
	if ( is_wp_error( $files ) ) {
		return $files;
	}
	$folder = $files['folder'];
	// Writes a file unless it is there already with the same bytes, and gives its row what it then holds.
	$put      = static function ( array $row, string $bytes ) use ( $folder ): array {
		$path          = "{$folder}/{$row['file']}";
		$row['bytes']  = strlen( $bytes );
		$row['sha256'] = hash( 'sha256', $bytes );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- to the folder the person named, or the case's own.
		if ( ! ( is_file( $path ) && hash_file( 'sha256', $path ) === $row['sha256'] ) && false === file_put_contents( $path, $bytes ) ) {
			$row['error'] = __( 'The file could not be written to the folder.', 'lexbunker' );
		}
		return $row;
	};
	$note     = static fn ( int $missing ): string => $missing
		/* translators: %d: how many characters. */
		? sprintf( _n( '%d character of the message could not be drawn in the PDF; the .eml beside it has it.', '%d characters of the message could not be drawn in the PDF; the .eml beside it has them.', $missing, 'lexbunker' ), $missing )
		: '';
	$rows     = array();
	$sections = array();
	$attached = array();
	foreach ( $files['rows'] as $row ) {
		$attached[ $row['message_id'] ][] = $row;
	}
	foreach ( lexbunker_case_mail( $case_id, $who ) as $paper ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the site's own copy of the message.
		$raw = is_readable( $paper['path'] ) ? (string) file_get_contents( $paper['path'] ) : '';
		if ( '' !== $raw ) {
			$sent       = date_create_immutable( $paper['mail']['sent'] );
			$subject    = lexbunker_safe_name( mb_substr( $paper['title'], 0, LEXBUNKER_EXPORT_SUBJECT ) );
			$stem       = ( $sent ? $sent->format( 'Y-m-d Hi' ) : '0000-00-00 0000' ) . ' ' . substr( sha1( $paper['key'] ), 0, 8 ) . ' ' . ( '' !== $subject ? $subject : 'message' );
			$base       = array_merge(
				array_fill_keys( LEXBUNKER_MANIFEST_COLUMNS, '' ),
				array(
					'sent'         => $paper['mail']['sent'],
					'from'         => $paper['mail']['from']['address'],
					'subject'      => $paper['title'],
					'message_id'   => $paper['key'],
					'message_file' => $paper['file'],
					'bytes'        => 0,
					'inline'       => 'no',
				)
			);
			$section    = lexbunker_mail_section( $paper, $raw );
			$sections[] = $section;
			$pdf        = lexbunker_pdf_write( array( $section ), $font );
			$rows[]     = $put(
				array(
					'file' => "{$stem}.pdf",
					'kind' => LEXBUNKER_EXPORT_PDF,
					'name' => "{$stem}.pdf",
					'note' => $note( $pdf['missing'] ),
				) + $base,
				$pdf['bytes']
			);
			$rows[]     = $put(
				array(
					'file' => "{$stem}.eml",
					'kind' => LEXBUNKER_EXPORT_EML,
					'name' => $paper['file'],
				) + $base,
				$raw
			);
		}
		// The message's attachments follow it; a message that could not be read has its one row here, saying so.
		array_push( $rows, ...( $attached[ $paper['key'] ] ?? array() ) );
	}
	if ( $combined && $sections ) {
		$pdf    = lexbunker_pdf_write( $sections, $font );
		$rows[] = $put(
			array_merge(
				array_fill_keys( LEXBUNKER_MANIFEST_COLUMNS, '' ),
				array(
					'file'   => LEXBUNKER_EXPORT_COMBINED_NAME,
					'kind'   => LEXBUNKER_EXPORT_COMBINED,
					'name'   => LEXBUNKER_EXPORT_COMBINED_NAME,
					'bytes'  => 0,
					'inline' => 'no',
					'note'   => $note( $pdf['missing'] ),
				)
			),
			$pdf['bytes']
		);
	}
	foreach ( $rows as &$row ) {
		$row = array_merge( array_fill_keys( LEXBUNKER_MANIFEST_COLUMNS, '' ), $row );
	}
	unset( $row );
	if ( ! lexbunker_manifest_write( $folder, $rows ) ) {
		return new WP_Error( 'lexbunker_export_no_room', __( 'The list of what was written could not be written to the folder. Check that WordPress may write in it, then write again.', 'lexbunker' ), array( 'status' => 500 ) );
	}
	$errors = count( array_filter( $rows, static fn ( array $row ): bool => '' !== $row['error'] ) );
	return array(
		'folder'   => $folder,
		'messages' => $files['messages'],
		'written'  => count( $rows ) - $errors,
		'errors'   => $errors,
		'rows'     => $rows,
	);
}
