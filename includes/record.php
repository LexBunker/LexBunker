<?php
/**
 * The record: what WordPress keeps about a case.
 *
 * A case is a term (lexbunker_case) that remembers its folder. A paper is a
 * post (lexbunker_paper) that remembers the PDF it stands for; the PDF stays
 * where it is and is never copied. A mail message a person added to the
 * case is a paper too, and the one thing that is copied: the message, and
 * the PDFs sent with it, into a folder of the site's own (includes/mail.php). The words on each page live in one table,
 * a row per page, so a search answers with the page and a list never loads
 * text.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The post type of a paper: one PDF in a case's folder. */
const LEXBUNKER_PAPER = 'lexbunker_paper';

/** The taxonomy whose terms are the cases; a paper is in the case whose folder holds its PDF. */
const LEXBUNKER_CASE = 'lexbunker_case';

/**
 * The version of what the record keeps, held in the option `lexbunker_schema`.
 * Bumped when the pages table changes shape or a paper keeps something new
 * about its pages; lexbunker_install() runs again on the next load.
 */
const LEXBUNKER_SCHEMA = '4';

/** A page's source when its words are the PDF's own text layer: the court's text, never changed. */
const LEXBUNKER_READ_TEXT = 'text';

/** A page's source when it is a scan, with no text layer or with the court's stamp for one, and OCR read its words. */
const LEXBUNKER_READ_OCR = 'ocr';

/** A page's source when it is a scan and nothing has read it yet: its words are none, or the court's stamp alone. */
const LEXBUNKER_READ_NONE = 'none';

/** A page's source when OCR read it and a person then corrected the words (includes/words.php). */
const LEXBUNKER_READ_EDITED = 'edited';

/** A paper's kind when its pages are a court reporter's transcript (includes/transcript.php). */
const LEXBUNKER_KIND_TRANSCRIPT = 'transcript';

/** A paper's kind when it is a mail message a person added to the case (includes/mail.php). */
const LEXBUNKER_KIND_MAIL = 'mail';

add_action( 'init', 'lexbunker_register_record' );
add_action( 'plugins_loaded', 'lexbunker_maybe_install' );
add_action( 'before_delete_post', 'lexbunker_forget_pages' );

/**
 * The name of the table that holds the words on each page, with this site's prefix.
 *
 * @return string
 */
function lexbunker_pages_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'lexbunker_pages';
}

/**
 * The columns of the pages table, in order: how each is declared and what it
 * holds. A row is one page of one paper, and the two columns that name it,
 * `paper_id` and `page`, are the table's key.
 *
 * @return array<string, array{sql: string, description: string}>
 */
function lexbunker_pages_columns(): array {
	return array(
		'paper_id' => array(
			'sql'         => 'bigint(20) unsigned NOT NULL',
			'description' => 'The paper the page belongs to: the id of its post.',
		),
		'page'     => array(
			'sql'         => 'int(10) unsigned NOT NULL',
			'description' => 'The page\'s number within the PDF, the first being 1.',
		),
		'source'   => array(
			'sql'         => "varchar(8) NOT NULL DEFAULT 'text'",
			'description' => 'How the words were read: `text` (the PDF\'s own text layer), `ocr`, `edited` (a person corrected what OCR read) or `none` (not read yet).',
		),
		'body'     => array(
			'sql'         => 'longtext NOT NULL',
			'description' => 'The words on the page as search and the tools quote them; empty for a page not read.',
		),
		'original' => array(
			'sql'         => 'longtext',
			'description' => 'On a corrected page, what OCR read before the correction, so it can be put back; null on every other page.',
		),
		'folded'   => array(
			'sql'         => 'longblob',
			'description' => 'The page\'s words as a search looks through them (lexbunker_fold()): in one case of letter, and again with the words a line\'s end broke joined. Written whenever `body` is (lexbunker_write_page()); null on a page written before the column was, until it is folded.',
		),
	);
}

/**
 * Makes the pages table, or brings it to its present shape, and records the
 * schema version. Runs when the plugin is activated and whenever
 * LEXBUNKER_SCHEMA is newer than the version the site recorded.
 */
function lexbunker_install(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = lexbunker_pages_table();
	$charset = $wpdb->get_charset_collate();
	$columns = '';
	foreach ( lexbunker_pages_columns() as $name => $column ) {
		$columns .= "{$name} {$column['sql']},\n";
	}
	dbDelta( "CREATE TABLE {$table} (\n{$columns}PRIMARY KEY  (paper_id,page)\n) {$charset};" );
	// A paper read before its pages were counted by how they were read is counted now.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked once, when the record changes shape.
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT paper_id FROM %i WHERE source <> %s', $table, LEXBUNKER_READ_TEXT ) ) as $paper_id ) {
		lexbunker_tally_paper( (int) $paper_id );
	}
	// The pages written before a search had its own copy of them are given one, a few at a time.
	update_option( 'lexbunker_unfolded', '1', false );
	// The version is recorded only once the table is there, so a site where it could not be made tries again on its next load.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks the database itself whether the plugin's own table exists; asked once, when the record changes shape.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
		return;
	}
	// Nor is it recorded while the table lacks a column: a search and every writing of a page ask for the columns this version names.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks the database itself what the plugin's own table holds; asked once, when the record changes shape.
	if ( array_diff( array_keys( lexbunker_pages_columns() ), array_map( 'strtolower', (array) $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $table ), 0 ) ) ) ) {
		return;
	}
	update_option( 'lexbunker_schema', LEXBUNKER_SCHEMA );
}

/** Runs lexbunker_install() when the record's shape is newer than the one this site recorded. */
function lexbunker_maybe_install(): void {
	if ( LEXBUNKER_SCHEMA !== get_option( 'lexbunker_schema' ) ) {
		lexbunker_install();
	}
	if ( get_option( 'lexbunker_unfolded' ) && lexbunker_folds() && ! get_transient( 'lexbunker_folding' ) ) {
		// One load at a time folds, and another takes the turn if this one is cut short.
		set_transient( 'lexbunker_folding', '1', LEXBUNKER_FOLD_TURN );
		if ( 0 === lexbunker_fold_waiting( LEXBUNKER_FOLD_SECONDS ) ) {
			delete_option( 'lexbunker_unfolded' );
		}
		delete_transient( 'lexbunker_folding' );
	}
}

/**
 * Whether pages have a folded copy on this site: the record is in this
 * version's shape, so the column is there, and PHP can fold a letter's case
 * (the mbstring extension itself; a stand-in for it has no simple folding).
 * Where it is false a search looks through the pages as they are.
 *
 * @return bool
 */
function lexbunker_folds(): bool {
	return defined( 'MB_CASE_FOLD_SIMPLE' ) && LEXBUNKER_SCHEMA === get_option( 'lexbunker_schema' );
}

/** How long a load holds the turn to fold, in seconds, if it never gives it back. */
const LEXBUNKER_FOLD_TURN = 60;

/** What ends the folded copy of a page on which two or more broken lines are followed by what may be a transcript's line number: a figure broken across both can be read too many ways to keep each, so a search for figures reads such a page itself. */
const LEXBUNKER_FOLD_MANY = "\n\f\f\n";

/** How long one load of the site spends folding the pages written before a search had its own copy of them. */
const LEXBUNKER_FOLD_SECONDS = 2.0;

/** How many pages are read at a time to be folded. */
const LEXBUNKER_FOLD_BATCH = 50;

/** What a line's end is, with what may stand before a word that was broken there: spaces after the hyphen, and at the next line's start spaces and the ">" of a quoted reply. */
const LEXBUNKER_FOLD_BREAK = '-\h*\n[\h>]*';

/** What may be a transcript's line number after a broken line, as lexbunker_search_pattern() takes one. */
const LEXBUNKER_FOLD_NUMBER = '\d{1,2}(?=\s)';

/**
 * A page's words as a search looks through them: every letter in the one
 * case a search in any case finds (as the `i` of a pattern does), and, for a
 * page with a word broken by a hyphen at a line's end, the words again with
 * the broken ones joined, and once more with what may be a transcript's
 * line number taken from between the halves. The words as they are stay first, so
 * nothing on the page is lost to the joining: a search's run of letters or
 * figures that the page's pattern (lexbunker_search_pattern()) can find is
 * in what this gives.
 *
 * @param string $body The page's words.
 *
 * @return string
 */
function lexbunker_fold( string $body ): string {
	$plain = mb_convert_case( $body, MB_CASE_FOLD_SIMPLE, 'UTF-8' );
	$forms = array( $plain );
	if ( ! str_contains( $plain, '-' ) ) {
		return $plain;
	}
	foreach ( array( '', LEXBUNKER_FOLD_NUMBER . '\h*' ) as $number ) {
		$joined = preg_replace( '/' . LEXBUNKER_FOLD_BREAK . $number . '/u', '', $plain );
		if ( is_string( $joined ) && ! in_array( $joined, $forms, true ) ) {
			$forms[] = $joined;
		}
	}
	return implode( "\n\f\n", $forms ) . ( preg_match_all( '/' . LEXBUNKER_FOLD_BREAK . LEXBUNKER_FOLD_NUMBER . '/u', $plain ) > 1 ? LEXBUNKER_FOLD_MANY : '' );
}

/**
 * What a search asks the folded copy for, to find a run of letters and
 * figures: each stretch of two or more letters, and each of two or more
 * figures, on its own. A stretch of letters broken across lines is in one
 * of the copy's forms however it was broken; a stretch of figures is too,
 * unless it was broken at two line numbers, which LEXBUNKER_FOLD_MANY
 * marks.
 *
 * @param string $run The run, as the query has it.
 * @return list<array{0: string, 1: bool}> Each stretch, folded, and whether it is of figures.
 */
function lexbunker_fold_asks( string $run ): array {
	$asks = array();
	preg_match_all( '/\p{L}{2,}|\p{N}{2,}/u', mb_convert_case( $run, MB_CASE_FOLD_SIMPLE, 'UTF-8' ), $stretches );
	foreach ( $stretches[0] as $stretch ) {
		$asks[] = array( $stretch, (bool) preg_match( '/^\p{N}/u', $stretch ) );
	}
	return $asks;
}

/**
 * Writes a page, and with its words the copy of them a search looks through
 * (lexbunker_fold()). Every writing of a page's words goes through here, so
 * the two cannot differ.
 *
 * @param int                        $paper_id The paper.
 * @param int                        $page     The page, the first being 1.
 * @param array<string, string|null> $fields   The columns to write: `source`, `body`, `original`.
 * @param bool                       $whole    Whether the page is written over whatever row it had, with every column not given left at its default; otherwise only the columns given change, on a row that is there.
 */
function lexbunker_write_page( int $paper_id, int $page, array $fields, bool $whole = false ): void {
	global $wpdb;
	if ( isset( $fields['body'] ) && LEXBUNKER_SCHEMA === get_option( 'lexbunker_schema' ) ) {
		// Where the words cannot be folded the copy is emptied, never left as the words it was made from.
		$fields['folded'] = lexbunker_folds() ? lexbunker_fold( (string) $fields['body'] ) : null;
	}
	$key = array(
		'paper_id' => $paper_id,
		'page'     => $page,
	);
	if ( $whole ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; nothing of it is kept in the cache, so there is nothing to clear.
		$wpdb->replace( lexbunker_pages_table(), $key + $fields, array_merge( array( '%d', '%d' ), array_fill( 0, count( $fields ), '%s' ) ) );
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
	$wpdb->update( lexbunker_pages_table(), $fields, $key, array_fill( 0, count( $fields ), '%s' ), array( '%d', '%d' ) );
}

/**
 * Folds pages written before a search had its own copy of them, for as long
 * as `$seconds`, and says how many still wait. A page written meanwhile has
 * its copy already and is left alone.
 *
 * @param float $seconds How long to go on.
 * @return int How many pages still have no copy; -1 where the database could not say.
 */
function lexbunker_fold_waiting( float $seconds ): int {
	global $wpdb;
	$table = lexbunker_pages_table();
	$until = microtime( true ) + $seconds;
	$after = array( 0, 0 );
	do {
		// The keys alone, a few at a time and each batch after the last: a page's words are read only as it is folded, so no batch is too much to hold.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked while the record changes shape.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT paper_id, page FROM %i WHERE folded IS NULL AND (paper_id > %d OR (paper_id = %d AND page > %d)) ORDER BY paper_id, page LIMIT %d', $table, $after[0], $after[0], $after[1], LEXBUNKER_FOLD_BATCH ), ARRAY_A );
		foreach ( $rows as $row ) {
			if ( $until <= microtime( true ) ) {
				break 2;
			}
			$after = array( (int) $row['paper_id'], (int) $row['page'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
			$body = $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE paper_id = %d AND page = %d AND folded IS NULL', $table, $after[0], $after[1] ) );
			if ( null !== $body ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET folded = %s WHERE paper_id = %d AND page = %d AND folded IS NULL AND body = %s', $table, lexbunker_fold( (string) $body ), $after[0], $after[1], (string) $body ) );
			}
		}
		$read = count( $rows );
	} while ( LEXBUNKER_FOLD_BATCH === $read );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
	$left = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE folded IS NULL', $table ) );
	// A count the database could not give is not a count of none.
	return null === $left ? -1 : (int) $left;
}

/**
 * What a case keeps beside its name, by term meta key: the key's type and
 * what it holds. Every one is set when the case is made from its folder
 * (lexbunker_case_for_folder() in includes/import.php), except `only`,
 * `lists` and `passed`, which only a case limited to an index number keeps
 * (includes/downloads.php); `defendant` is read again each time the folder
 * is (lexbunker_case_defendant()), and `court` and `number`, where the
 * files' names gave neither, are told by the header on a paper when it is
 * read (lexbunker_case_from_stamp()).
 *
 * @return array<string, array{type: string, description: string}>
 */
function lexbunker_case_meta(): array {
	return array(
		'folder'        => array(
			'type'        => 'string',
			'description' => 'The full path of the folder the case\'s PDFs are in. The folder is linked, never copied, and it is how a folder read again finds its case. A folder is one case, or several limited to different index numbers (`only`), and never two cases that would read the same PDF: a second path to a folder that is already a case is refused.',
		),
		'only'          => array(
			'type'        => 'string',
			'description' => 'The index number the case is limited to, for a case made from a part of a folder such as the Downloads folder: only the PDFs in `folder`, and in the folders directly inside it, whose NYSCEF names carry this number belong to the case, with the court\'s Document List whose first page names it (`lists`). Not kept for a case of a whole folder, which reads every PDF under it. The same folder may keep several cases limited to different numbers, never two with the same number.',
		),
		'lists'         => array(
			'type'        => 'object',
			'description' => 'For a case limited to an index number: the Document Lists found for it, by the PDF\'s path, each with the file\'s size and the moment it last changed (`size:mtime`). A list\'s name need not carry the number, so a PDF is opened to tell (lexbunker_only_files() in includes/downloads.php), and only when the folder is listed, never when it is read; a list found is kept while its file is as it was.',
		),
		'passed'        => array(
			'type'        => 'integer',
			'description' => 'For a case limited to an index number: how many PDFs the folder held, within the limits of what is looked at, that are not the case\'s, as of the last time the folder was listed or read.',
		),
		'court'         => array(
			'type'        => 'string',
			'description' => 'Whose case it is: `nyscef` (New York state courts) or `pacer` (federal courts), as the names the court\'s system gave the downloads say, or else `pacer` once one of its papers carries a federal header; empty when neither says. It decides how a paper is cited.',
		),
		'number'        => array(
			'type'        => 'string',
			'description' => 'The case number as the downloads\' names give it (a NYSCEF index number such as I2099000123, or a federal number such as 3-24-40125), or else as the federal header on one of its papers states it (3-31-40125-abc); empty when neither gives one.',
		),
		'defendant'     => array(
			'type'        => 'string',
			'description' => 'The defendant as the NYSCEF downloads\' names spell it, underscores kept (JOHN_Q_PUBLIC): the words every name in the folder shares after "_v_". It says where the party ends and the type begins in a name written all in capitals. Empty for a party in mixed case, a folder of fewer than three such names, or any other court.',
		),
		'begun'         => array(
			'type'        => 'object',
			'description' => 'The file being read into the case, there only while it is read: `file`, its path and size, and `tries`, how many requests have begun it. A request the file ends leaves it behind, and that is how a file that has ended two is known and set aside as not opened (lexbunker_import_paper_begun() in includes/import.php).',
		),
		'mail'          => array(
			'type'        => 'object',
			'description' => 'What Mail was last searched with for this case, kept when messages are added so the screen can offer it again: `address`, one email address, and `roles`, which of `from`, `to` and `cc` counted. Not kept until a message has been added.',
		),
		'mail_coverage' => array(
			'type'        => 'object',
			'description' => 'What the Mail screen found when it searched for one address or domain with no days and no word to narrow it, by that address: `matches`, how many messages Mail held; `exact`, false when Mail held more than the search shows; `roles`, which of `from`, `to` and `cc` counted; `counted_at`, when it counted; and `reviewed_at`, when the person last looked through what it found or added from it. An address never searched has no entry, which says nothing was counted, not that none was found.',
		),
		'mail_keep'     => array(
			'type'        => 'object',
			'description' => 'The choices for keeping a case\'s mail up to date: `auto`, whether the explorer adds mail for the kept addresses by itself when it opens the case (on unless turned off); `skip_automated`, whether that and Update leave out messages a machine sent; and `auto_at`, when the last automatic update began, as a Unix time; the option `lexbunker_mail_auto_<case id>` holds the same time as the turn itself, so two askers at once get one turn, and goes with the case. The kept addresses are the entries of `mail_coverage`.',
		),
		'mine'          => array(
			'type'        => 'array',
			'description' => 'The person\'s own email addresses in this case, in small letters, as they gave them. They say which messages are the person\'s own, so a search of an exported mailbox can say which of those were never answered. Not kept until given.',
		),
		'never'         => array(
			'type'        => 'array',
			'description' => 'The email addresses, and whole domains written `@example.com`, this case never takes mail from, in small letters. A message is refused, whichever way it comes in, when any of its own From, To, Cc or Bcc headers names one. Messages the case already holds are not removed when an address is added. Not kept until given.',
		),
	);
}

/**
 * What a paper keeps beside its title, by post meta key: the key's type and
 * what it holds. Nothing here is a guess: each value comes from the file,
 * its name, the stamp on its first page, or the court's own list.
 *
 * @return array<string, array{type: string, description: string}>
 */
function lexbunker_paper_meta(): array {
	return array(
		'_lexbunker_path'        => array(
			'type'        => 'string',
			'description' => 'The full path of the PDF the paper stands for. The file stays where it is. On a mail message, and on a PDF that came with one, the path of the copy the site keeps in its own folder.',
		),
		'_lexbunker_mark'        => array(
			'type'        => 'string',
			'description' => 'The file\'s size and the moment it last changed, as they were when it was read (`size:mtime`). A file whose mark differs is asked what it holds (`_lexbunker_hash`) and read again only if that differs too; a paper with no mark has not been read.',
		),
		'_lexbunker_hash'        => array(
			'type'        => 'string',
			'description' => 'What the file held when it was read, as a SHA-256 of its bytes. A file whose mark has moved but which still holds this was only touched, and is not read again.',
		),
		'_lexbunker_reader'      => array(
			'type'        => 'string',
			'description' => 'The version of the reader the paper was read with (`LEXBUNKER_READER`). A paper read with an older one is read again once, keeping the words OCR or a person gave its scanned pages when its file is still the same.',
		),
		'_lexbunker_waiting'     => array(
			'type'        => 'boolean',
			'description' => 'Present while the paper is listed from its file\'s name and its file has not been read as it now is, or while a paper an older reader read waits for the newer one, its pages kept and searched meanwhile; removed when it is read.',
		),
		'_lexbunker_failed'      => array(
			'type'        => 'string',
			'description' => 'Present when the file could not be opened the last time it was tried: its size and time then (`size:mtime`). The paper is not marked as read and keeps what it had. The file is tried again when it changes or the folder is listed again, and the key is removed when it is read.',
		),
		'_lexbunker_gone'        => array(
			'type'        => 'boolean',
			'description' => 'Present when the paper\'s file was no longer in the folder the last time the folder was listed, or was there and no longer one of the case\'s PDFs: for a case limited to an index number, a list that came to hold another case\'s. The paper is kept, with its pages and any correction of them, and left out of what the tools and search answer; removed when the folder is listed with the file back as the case\'s.',
		),
		'_lexbunker_number'      => array(
			'type'        => 'string',
			'description' => 'The document number the court gave the paper: from the name the court\'s system gave the download, or else the stamp on its first page, or else a name that states the number and nothing else (`Doc 34.pdf`). An attachment to a federal docket entry keeps the entry\'s number and its own, as the court writes them: `5-1`. Empty for a file that carries none of them.',
		),
		'_lexbunker_filed'       => array(
			'type'        => 'string',
			'description' => 'The day the paper was filed, from the stamp on its first page, as yyyy-mm-dd; empty when the page has no stamp.',
		),
		'_lexbunker_received'    => array(
			'type'        => 'string',
			'description' => 'The day the court\'s list says the paper was received or filed, as yyyy-mm-dd. It dates a paper whose pages carry no stamp.',
		),
		'_lexbunker_motion'      => array(
			'type'        => 'string',
			'description' => 'The motion the court\'s list puts the paper under: its motion number on a NYSCEF list, the motion\'s own entry number on a federal docket. Empty when the list names none.',
		),
		'_lexbunker_filer'       => array(
			'type'        => 'string',
			'description' => 'Who filed the paper, as the court\'s list names them.',
		),
		'_lexbunker_kind'        => array(
			'type'        => 'string',
			'description' => 'What the paper is, where that is known: `transcript` for a court reporter\'s transcript, told by the numbered lines down most of its pages together with a reporter\'s cover or certificate (`lexbunker_is_transcript()`), and `mail` for a mail message a person added to the case. Not kept on any other paper.',
		),
		'_lexbunker_kind_set'    => array(
			'type'        => 'string',
			'description' => 'What a person said the paper is, at the screen or with `wp lexbunker kind`: one of the kinds in `LEXBUNKER_KINDS`, or `none` for a paper they said is none of them. Only on a paper a person has said this of, and nothing else writes it, so it stands when the folder is read again or the court\'s list changes. The kind the court\'s list or a download\'s name gives is not kept at all: it is worked out each time the paper is listed (`lexbunker_paper_kind()`).',
		),
		'_lexbunker_trial_set'   => array(
			'type'        => 'string',
			'description' => 'What a person said of the paper\'s place in the Trial set, at the screen: `in` for a paper they added that its kind does not put in, `out` for one they took out. Kept only where it differs from what the paper\'s kind gives (`lexbunker_set_paper_trial()`), and nothing else writes it, so a paper taken out stays out when the folder is read again or the court\'s list changes.',
		),
		'_lexbunker_hearing'     => array(
			'type'        => 'string',
			'description' => 'Only on a transcript: the day the proceeding was held, as yyyy-mm-dd, from its cover. Not kept when the cover names no judge it was held before (a deposition), or more than one day; nor for a file that holds several days\' transcripts. A cover that writes no day at all leaves the day the file\'s name gives, if any, marked by `_lexbunker_heard_by`.',
		),
		'_lexbunker_heard_by'    => array(
			'type'        => 'string',
			'description' => 'Only on a transcript whose hearing day is not its cover\'s: `name`, for the day its file\'s name gives (`lexbunker_transcript_named_hearing()`).',
		),
		'_lexbunker_pages'       => array(
			'type'        => 'integer',
			'description' => 'How many pages the PDF has; 0 until the file is read.',
		),
		'_lexbunker_unread'      => array(
			'type'        => 'integer',
			'description' => 'How many of its pages nothing has read: scanned pages, with no text layer or with the court\'s stamp for one, that OCR has not reached. 1 for a file not opened yet or one whose pages cannot be counted.',
		),
		'_lexbunker_settled'     => array(
			'type'        => 'array',
			'description' => 'The numbers of its pages that carry the court\'s stamp and next to no other text, and on which OCR found nothing more: each is kept as its text layer, and is not read again while the file is the same.',
		),
		'_lexbunker_ocr'         => array(
			'type'        => 'integer',
			'description' => 'How many of its pages OCR read.',
		),
		'_lexbunker_edited'      => array(
			'type'        => 'integer',
			'description' => 'How many of its pages a person corrected after OCR read them.',
		),
		LEXBUNKER_SET_ASIDE      => array(
			'type'        => 'object',
			'description' => 'Corrections the paper\'s file was read again without, by page number: the words a person typed, kept when a changed file left a corrected page to OCR again, so they can be put back (lexbunker_restore_words()). A page whose correction is put back leaves it.',
		),
		'_lexbunker_list'        => array(
			'type'        => 'array',
			'description' => 'Only on the court\'s own list of the case (a NYSCEF Document List or a federal docket sheet): what the list says of each paper, by document number.',
		),
		'_lexbunker_from'        => array(
			'type'        => 'object',
			'description' => 'Only on a mail message: who it is from, as its From header names them: `name` and `address`.',
		),
		'_lexbunker_to'          => array(
			'type'        => 'array',
			'description' => 'Only on a mail message: the people it is to, in the order its To header names them, each a `name` and an `address`.',
		),
		'_lexbunker_cc'          => array(
			'type'        => 'array',
			'description' => 'Only on a mail message: the people it was copied to, each a `name` and an `address`.',
		),
		'_lexbunker_sent'        => array(
			'type'        => 'string',
			'description' => 'Only on a mail message: the moment it was sent, as yyyy-mm-ddThh:mm:ss with its distance from UTC, on the mail clock (`lexbunker_mail_zone()`). Its day is the day the message is listed and cited on.',
		),
		'_lexbunker_message_id'  => array(
			'type'        => 'string',
			'description' => 'Only on a mail message: its Message-ID, without the angle brackets, which is how the same message found again is known to be in the case already.',
		),
		'_lexbunker_headers'     => array(
			'type'        => 'object',
			'description' => 'Only on a mail message added after these were kept: `bcc`, who it was blind-copied to, each a `name` and an `address`; `in_reply_to`, the Message-ID it answers; `references`, the Message-IDs of the conversation before it; and `automated`, whether a machine sent it.',
		),
		'_lexbunker_attachments' => array(
			'type'        => 'array',
			'description' => 'Only on a mail message: what was attached, each with its `name`, its `state` (`kept`, a PDF read as a paper of its own; `listed`, another kind of file, named and not kept; `absent`, one Mail had not downloaded; `failed`, a PDF the site could not write its copy of) and, when kept, the id of its `paper`.',
		),
		'_lexbunker_partial'     => array(
			'type'        => 'integer',
			'description' => 'Only on a mail message: how many of its attachments Mail had not downloaded when the message was added, less those an update or adding it again has given it since; 0 for a message that came whole.',
		),
		'_lexbunker_mail_seen'   => array(
			'type'        => 'string',
			'description' => 'Only on a mail message that lacks an attachment: a mark of what Apple Mail had of it when it was last read (whether the message was whole, and the name and size of each file beside it), so an update reads it again only once Mail has something new of it.',
		),
		'_lexbunker_mail_of'     => array(
			'type'        => 'integer',
			'description' => 'Only on a PDF that came attached to a mail message: the id of the message\'s paper.',
		),
	);
}

/**
 * Tells WordPress what the record is made of: the paper post type, the case
 * taxonomy, and the meta keys of each with what they hold. Neither is public
 * or in WordPress's own REST routes; the plugin's routes and tools are the
 * only way in.
 */
function lexbunker_register_record(): void {
	register_post_type(
		LEXBUNKER_PAPER,
		array(
			'label'        => __( 'Papers', 'lexbunker' ),
			'description'  => __( 'One PDF in a case\'s folder. Its title is what the court calls it: the type on the court\'s own list, or else the type in the download\'s name, or else the file\'s name.', 'lexbunker' ),
			'public'       => false,
			'show_in_rest' => false,
			'supports'     => array( 'title' ),
			'rewrite'      => false,
		)
	);
	register_taxonomy(
		LEXBUNKER_CASE,
		LEXBUNKER_PAPER,
		array(
			'label'        => __( 'Cases', 'lexbunker' ),
			'description'  => __( 'A court case: one folder of PDFs. Its name is the caption in a NYSCEF download\'s name, or else the folder\'s name.', 'lexbunker' ),
			'public'       => false,
			'hierarchical' => false,
			'rewrite'      => false,
		)
	);
	foreach ( lexbunker_case_meta() as $key => $meta ) {
		register_term_meta( LEXBUNKER_CASE, $key, $meta + array( 'single' => true ) );
	}
	foreach ( lexbunker_paper_meta() as $key => $meta ) {
		register_post_meta( LEXBUNKER_PAPER, $key, $meta + array( 'single' => true ) );
	}
}

/**
 * A deleted paper takes its pages with it: their rows leave the pages table. The PDF is not touched.
 *
 * @param int $post_id The post being deleted.
 */
function lexbunker_forget_pages( int $post_id ): void {
	global $wpdb;
	if ( LEXBUNKER_PAPER === get_post_type( $post_id ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; nothing of it is kept in the cache, so there is nothing to clear.
		$wpdb->delete( lexbunker_pages_table(), array( 'paper_id' => $post_id ), array( '%d' ) );
	}
}

/**
 * Every case, by name.
 *
 * @return list<array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}>
 */
function lexbunker_cases(): array {
	$terms = get_terms(
		array(
			'taxonomy'   => LEXBUNKER_CASE,
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	return array_map( 'lexbunker_case_row', $terms );
}

/**
 * A case as the record keeps it: its name, its court, its case number, its
 * folder, the index number it is limited to (`only`, '' for a case of the
 * whole folder) and how many PDFs it passed over, how many papers it has,
 * and whether its folder holds the court's own list (`listed`).
 *
 * @param WP_Term $term The case's term.
 * @return array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}
 */
function lexbunker_case_row( WP_Term $term ): array {
	return array(
		'id'     => $term->term_id,
		'slug'   => $term->slug,
		'name'   => $term->name,
		'court'  => (string) get_term_meta( $term->term_id, 'court', true ),
		'number' => (string) get_term_meta( $term->term_id, 'number', true ),
		'folder' => (string) get_term_meta( $term->term_id, 'folder', true ),
		'only'   => (string) get_term_meta( $term->term_id, 'only', true ),
		'passed' => (int) get_term_meta( $term->term_id, 'passed', true ),
		'papers' => (int) $term->count,
		'listed' => lexbunker_case_has_list( $term->term_id ),
	);
}

/**
 * The case a caller means: by id, slug, name or case number. With nothing
 * said and one case on the site, that case. Words that name more than one
 * case (lexbunker_cases_named()) mean none: one of them is never taken for
 * the others.
 *
 * @param string $said What the caller called the case: its id, slug, name or case number.
 * @return array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}|null
 */
function lexbunker_find_case( string $said = '' ): ?array {
	$said = trim( $said );
	if ( '' === $said ) {
		$cases = lexbunker_cases();
		return 1 === count( $cases ) ? $cases[0] : null;
	}
	$named = lexbunker_cases_named( $said );
	return 1 === count( $named ) ? $named[0] : null;
}

/**
 * The cases a caller's words name: the one whose id or slug they are, and
 * failing that every case with that name or case number. More than one
 * case may have either: a folder holds a case for each of several index
 * numbers that may be captioned alike, and a case number may be read from
 * a folder of downloads and again from a folder of its own.
 *
 * @param string $said What the caller called the case.
 * @return list<array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}>
 */
function lexbunker_cases_named( string $said ): array {
	$said  = trim( $said );
	$cases = lexbunker_cases();
	foreach ( $cases as $case ) {
		if ( (string) $case['id'] === $said || $case['slug'] === $said ) {
			return array( $case );
		}
	}
	return array_values(
		array_filter(
			$cases,
			static fn ( array $case ): bool => '' !== $said && ( 0 === strcasecmp( $case['name'], $said ) || 0 === strcasecmp( $case['number'], $said ) )
		)
	);
}

/**
 * Cases as a person chooses between them, in a sentence: each case's name, and
 * for a case that shares its name or case number with another the id and the
 * number that tell them apart (the index number a case is limited to, else
 * its case number); the id is what to say to mean it. The folder is left
 * out: this is what an agent is told, and where on this computer a case's
 * PDFs are kept is not for it to learn.
 *
 * @param array<int, array{id: int, slug: string, name: string, number: string, only: string}> $cases The cases to choose between.
 * @return string
 */
function lexbunker_case_choices( array $cases ): string {
	$names   = array_count_values( array_map( 'strtolower', array_column( $cases, 'name' ) ) );
	$numbers = array_count_values( array_map( 'strtolower', array_filter( array_column( $cases, 'number' ), 'strlen' ) ) );
	return implode(
		'; ',
		array_map(
			static function ( array $case ) use ( $names, $numbers ): string {
				if ( $names[ strtolower( $case['name'] ) ] <= 1 && ( '' === $case['number'] || $numbers[ strtolower( $case['number'] ) ] <= 1 ) ) {
					return $case['name'];
				}
				return $case['name'] . ( '' !== $case['only']
					? sprintf( ' (id %d, index number %s)', $case['id'], $case['only'] )
					: sprintf( ' (id %d, case number %s)', $case['id'], '' === $case['number'] ? 'none' : $case['number'] ) );
			},
			array_values( $cases )
		)
	);
}

/**
 * The ids of a case's papers, oldest in the record first, which is the
 * order their files have in the folder.
 *
 * @param int    $case_id  The case.
 * @param string $meta_key Only the papers that keep something under this key, when given.
 * @return list<int>
 */
function lexbunker_paper_ids( int $case_id, string $meta_key = '' ): array {
	return get_posts(
		array(
			'post_type'              => LEXBUNKER_PAPER,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a case's papers are found by the case's term, which is what a taxonomy is for; the term-relationship index answers it.
				array(
					'taxonomy' => LEXBUNKER_CASE,
					'terms'    => $case_id,
				),
			),
		) + ( '' === $meta_key ? array() : array( 'meta_key' => $meta_key ) ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- asks only whether the key is there, within one case's papers.
	);
}

/**
 * Fetches papers of a case and all their meta into WordPress's own caches,
 * as _prime_post_caches() does with its meta, so a list of the case's papers
 * asks the site nothing more. The rows are found by the case's term, not by
 * a list of the papers' ids: on the SQLite database WordPress runs on in
 * Playground, a list of hundreds of ids took longer to read than the rows
 * did. What is cached is what core would cache, in the same shape, so every
 * later get_post() and get_post_meta() answers as it would, and core clears
 * it on every write to a paper.
 *
 * @param int   $case_id The case.
 * @param int[] $ids     Its papers to fetch, as lexbunker_paper_ids() gives them.
 */
function lexbunker_prime_papers( int $case_id, array $ids ): void {
	global $wpdb;
	$term = get_term( $case_id, LEXBUNKER_CASE );
	// Something that changes how meta is cached gets core's own way of fetching it.
	if ( ! $term instanceof WP_Term || has_filter( 'update_post_metadata_cache' ) ) {
		_prime_post_caches( $ids, false, true );
		return;
	}
	$posts = array_flip( _get_non_cached_ids( $ids, 'posts' ) );
	if ( $posts ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- fills the posts cache itself, as _prime_post_caches() does, with the rows it would fetch.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT p.* FROM %i p INNER JOIN %i r ON r.object_id = p.ID WHERE r.term_taxonomy_id = %d', $wpdb->posts, $wpdb->term_relationships, $term->term_taxonomy_id ) );
		$fresh = array_values( array_filter( $rows, static fn ( object $row ): bool => isset( $posts[ (int) $row->ID ] ) ) );
		update_post_cache( $fresh );
	}
	$metas = array_flip( _get_non_cached_ids( $ids, 'post_meta' ) );
	if ( ! $metas ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- fills the meta cache itself, as update_meta_cache() does, with the rows it would fetch in the order it would fetch them.
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT m.post_id, m.meta_key, m.meta_value FROM %i m INNER JOIN %i r ON r.object_id = m.post_id WHERE r.term_taxonomy_id = %d ORDER BY m.meta_id ASC', $wpdb->postmeta, $wpdb->term_relationships, $term->term_taxonomy_id ), ARRAY_A );
	$cache = array_fill_keys( array_keys( $metas ), array() );
	foreach ( $rows as $row ) {
		if ( isset( $metas[ (int) $row['post_id'] ] ) ) {
			$cache[ (int) $row['post_id'] ][ $row['meta_key'] ][] = $row['meta_value'];
		}
	}
	wp_cache_add_multiple( $cache, 'post_meta' );
}

/**
 * A case's papers in the court's order: numbered papers by number, an
 * attachment after the entry it is attached to, then the folder's other
 * files by name, then the mail added to the case, oldest first. The papers are those the folder holds: one whose file had
 * left it when the folder was last read (`gone`) is kept in the record and
 * left out here, so the tools, search and the command line answer from the
 * folder as it is. The file explorer's list asks for them too, and shows
 * each as a file not found.
 *
 * @param int  $case_id The case.
 * @param bool $gone    Whether to list the papers whose files have left the folder as well.
 * @return list<array> Each as lexbunker_paper_row() gives it.
 */
function lexbunker_papers( int $case_id, bool $gone = false ): array {
	$ids = lexbunker_paper_ids( $case_id );
	lexbunker_prime_papers( $case_id, $ids );
	$court = (string) get_term_meta( $case_id, 'court', true );
	// What the kinds are read from is fetched once, not for each paper.
	$given = lexbunker_kind_given( $case_id, $ids );
	$rows  = array_map( static fn ( int $id ): array => lexbunker_paper_row( $id, $court, $given ), $ids );
	if ( ! $gone ) {
		$rows = array_values( array_filter( $rows, static fn ( array $row ): bool => ! $row['gone'] ) );
	}
	usort(
		$rows,
		static function ( array $a, array $b ): int {
			if ( null === $a['number'] || null === $b['number'] ) {
				if ( null !== $a['number'] || null !== $b['number'] ) {
					return null === $a['number'] ? 1 : -1;
				}
				// Mail comes after the folder's files, in the order it was sent.
				$mail = array( LEXBUNKER_KIND_MAIL === $a['kind'], LEXBUNKER_KIND_MAIL === $b['kind'] );
				if ( $mail[0] && $mail[1] ) {
					return array( $a['mail']['sent'], $a['id'] ) <=> array( $b['mail']['sent'], $b['id'] );
				}
				return $mail[0] !== $mail[1] ? (int) $mail[0] - (int) $mail[1] : strnatcasecmp( $a['title'], $b['title'] );
			}
			return lexbunker_number_parts( $a['number'] ) <=> lexbunker_number_parts( $b['number'] );
		}
	);
	return $rows;
}

/**
 * Reads a paper's meta as get_post_meta( $id, $key, true ) would, from one
 * fetch of all of it: a list of hundreds of papers reads each key of each
 * paper, and asking WordPress once a key took longer than the rest of the
 * list. A key the paper does not have reads as '', as it does there, since
 * no meta of a paper is registered with a default. Where something filters
 * how meta is read, each key is asked of WordPress.
 *
 * @param int $id The paper.
 * @return Closure(string): mixed
 */
function lexbunker_meta_of( int $id ): Closure {
	if ( has_filter( 'get_post_metadata' ) ) {
		return static fn ( string $key ): mixed => get_post_meta( $id, $key, true );
	}
	$meta = get_post_meta( $id );
	return static fn ( string $key ): mixed => isset( $meta[ $key ][0] ) ? maybe_unserialize( $meta[ $key ][0] ) : '';
}

/**
 * A paper as the record keeps it. Its filed date is the stamp's; a paper
 * with no stamp (a scan) takes the day the court's list says it was received.
 * `unread`, `ocr` and `edited` count its pages by how they were read
 * (lexbunker_tally_paper()); a page counted in none of them has the court's
 * own text. `aside` counts the corrections its file was read again without,
 * which can be put back (lexbunker_set_aside()). `waiting` is a paper listed from its file's name whose file has
 * not been read as it now is (includes/import.php). `again` is a waiting
 * paper that has been read before, by an older reader than this one
 * (`LEXBUNKER_READER`): the pages it was given stay in the record, and are
 * searched and quoted, until the newer reader has gone through it. `gone` is a paper whose
 * file had left the folder when the folder was last read
 * (lexbunker_mark_gone()); `missing` is that, or a file that cannot be read
 * at this moment. `failed` is a paper whose file could not be opened the
 * last time it was tried (lexbunker_unopened_paper()). `not_pdf` is a file
 * named as a PDF that holds something else, which no reader can open. `kind`
 * is `transcript` for a court reporter's transcript and empty for any other
 * paper, `hearing` the day a transcript's hearing was held, and `dated`
 * where that day was read: `cover`, or `name` for a cover that writes no day
 * and a file named for one. `paper_kind` is what the paper is, from the
 * fixed list in includes/kind.php, and `kind_source` where that came from
 * (lexbunker_paper_kind()); both are empty for a paper nothing gives a kind.
 * `kind` is not that: it is only what the reader made of the file.
 * `trial` is whether the paper is in the Trial set (includes/trial.php),
 * null for a paper that has no place in it, and `trial_source` why:
 * `kind`, or `person` for a paper a person added or took out.
 *
 * A mail message (`kind` is `mail`) has no document number and is dated by
 * the day it was sent; `mail` is what it says of itself
 * (lexbunker_mail_envelope() in includes/mail.php) and null on any other
 * paper. A PDF that came attached to one has no number either, whatever a
 * stamp on it says, since it is not the court's copy; `mail_of` is the
 * message's paper, and 0 on any other paper.
 *
 * @param int         $id    The paper.
 * @param string|null $court The court of its case, when the caller knows it; looked up otherwise.
 * @param array|null  $given What its case gives its papers' kinds (lexbunker_kind_given()), when the caller has it; looked up otherwise.
 * @return array{id: int, number: int|string|null, cite: string, title: string, filed: string, motion: int|null, filer: string, kind: string, paper_kind: string, kind_source: string, trial: bool|null, trial_source: string, hearing: string, dated: string, mail: array|null, mail_of: int, pages: int, unread: int, ocr: int, edited: int, aside: int, waiting: bool, again: bool, file: string, gone: bool, missing: bool, failed: bool, not_pdf: bool}
 */
function lexbunker_paper_row( int $id, ?string $court = null, ?array $given = null ): array {
	$meta   = lexbunker_meta_of( $id );
	$kind   = (string) $meta( '_lexbunker_kind' );
	$of     = (int) $meta( '_lexbunker_mail_of' );
	$mail   = LEXBUNKER_KIND_MAIL === $kind ? lexbunker_mail_envelope( $id ) : null;
	$number = $mail || $of ? null : lexbunker_number_from( $meta( '_lexbunker_number' ) );
	$filed  = $mail ? substr( $mail['sent'], 0, 10 ) : (string) $meta( '_lexbunker_filed' );
	$motion = (int) $meta( '_lexbunker_motion' );
	$path   = (string) $meta( '_lexbunker_path' );
	$pages  = (int) $meta( '_lexbunker_pages' );
	$wait   = (bool) $meta( '_lexbunker_waiting' );
	$gone   = (bool) $meta( '_lexbunker_gone' );
	$heard  = (string) $meta( '_lexbunker_hearing' );
	$named  = array(
		'number'  => $number,
		'file'    => basename( $path ),
		'kind'    => $kind,
		'mail'    => $mail,
		'mail_of' => $of,
	);
	if ( null === $given && ! $mail && ! $of ) {
		$cases = wp_get_object_terms( $id, LEXBUNKER_CASE, array( 'fields' => 'ids' ) );
		$given = $cases && ! is_wp_error( $cases ) ? lexbunker_kind_given( (int) $cases[0] ) : null;
	}
	list( $paper_kind, $kind_source ) = $given ? lexbunker_paper_kind( $id, $named, $given ) : array( '', '' );
	$court                            = $court ?? lexbunker_paper_court( $id );
	list( $trial, $trial_source )     = lexbunker_trial_of(
		$court,
		array(
			'paper_kind' => $paper_kind,
			'mail'       => $mail,
			'mail_of'    => $of,
		),
		(string) $meta( LEXBUNKER_TRIAL_SET_KEY )
	);
	return array(
		'id'           => $id,
		'number'       => $number,
		'cite'         => null === $number ? '' : lexbunker_cite( $court, $number ),
		// As the court wrote it: WordPress's own reading of a title sets its dashes and quotes as typography, which is not what the file or the list says.
		'title'        => (string) get_post( $id )->post_title,
		'filed'        => '' === $filed ? (string) $meta( '_lexbunker_received' ) : $filed,
		'motion'       => $motion > 0 ? $motion : null,
		'filer'        => (string) $meta( '_lexbunker_filer' ),
		'kind'         => $kind,
		'paper_kind'   => $paper_kind,
		'kind_source'  => $kind_source,
		'trial'        => $trial,
		'trial_source' => $trial_source,
		'hearing'      => $heard,
		'dated'        => '' === $heard ? '' : ( 'name' === $meta( '_lexbunker_heard_by' ) ? 'name' : 'cover' ),
		'mail'         => $mail,
		'mail_of'      => $of,
		'pages'        => $pages,
		'unread'       => (int) $meta( '_lexbunker_unread' ),
		'ocr'          => (int) $meta( '_lexbunker_ocr' ),
		'edited'       => (int) $meta( '_lexbunker_edited' ),
		'aside'        => is_array( $meta( LEXBUNKER_SET_ASIDE ) ) ? count( $meta( LEXBUNKER_SET_ASIDE ) ) : 0,
		'waiting'      => $wait,
		// A paper never read has no pages yet, so only one read before can be waiting with pages.
		'again'        => $wait && $pages > 0 && LEXBUNKER_READER !== (string) $meta( '_lexbunker_reader' ),
		'file'         => basename( $path ),
		'gone'         => $gone,
		'missing'      => $gone || ! is_readable( $path ),
		'failed'       => '' !== (string) $meta( '_lexbunker_failed' ),
		// Only a file that was read and gave no pages is opened to ask, so a list of whole papers opens none.
		'not_pdf'      => ! $mail && 0 === $pages && ! $wait && is_readable( $path ) && ! lexbunker_is_pdf( $path ),
	);
}

/**
 * The court of the case a paper is in: 'nyscef', 'pacer', or '' when neither its folder's names nor a header on its papers said.
 *
 * @param int $paper_id The paper.
 *
 * @return string
 */
function lexbunker_paper_court( int $paper_id ): string {
	$cases = wp_get_object_terms( $paper_id, LEXBUNKER_CASE, array( 'fields' => 'ids' ) );
	return $cases && ! is_wp_error( $cases ) ? (string) get_term_meta( (int) $cases[0], 'court', true ) : '';
}

/**
 * Counts a paper's pages by how they were read and keeps the counts on the
 * paper, so a list says how a paper was read without opening its pages.
 * Called wherever a paper's pages change: the import, OCR's words, a
 * correction and its putting back.
 *
 * @param int $paper_id The paper.
 * @return int Pages no reader got words from.
 */
function lexbunker_tally_paper( int $paper_id ): int {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; counted straight after a paper's pages change, so a count kept in the cache would be the old one.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT source, COUNT(*) AS pages FROM %i WHERE paper_id = %d GROUP BY source', lexbunker_pages_table(), $paper_id ), ARRAY_A );
	$read = array_map( 'intval', array_column( $rows, 'pages', 'source' ) );
	// A file whose pages cannot even be counted is unread as a whole.
	$unread = $read ? $read[ LEXBUNKER_READ_NONE ] ?? 0 : 1;
	update_post_meta( $paper_id, '_lexbunker_unread', $unread );
	update_post_meta( $paper_id, '_lexbunker_ocr', $read[ LEXBUNKER_READ_OCR ] ?? 0 );
	update_post_meta( $paper_id, '_lexbunker_edited', $read[ LEXBUNKER_READ_EDITED ] ?? 0 );
	return $unread;
}

/**
 * How a paper's pages were read, in one word, the least read first: `none`
 * when any page is unread, else `edited` when a person corrected one, else
 * `ocr` when OCR read one, else `text`, the court's own text throughout.
 *
 * @param array $paper The paper, as lexbunker_paper_row() gives it.
 *
 * @return string
 */
function lexbunker_read_by( array $paper ): string {
	if ( $paper['unread'] ) {
		return LEXBUNKER_READ_NONE;
	}
	if ( $paper['edited'] ) {
		return LEXBUNKER_READ_EDITED;
	}
	return $paper['ocr'] ? LEXBUNKER_READ_OCR : LEXBUNKER_READ_TEXT;
}

/**
 * The paper in a case that carries a document number, or null.
 *
 * @param int        $case_id The case.
 * @param int|string $number  The document number, as lexbunker_number() gives it.
 * @return array|null The paper, as lexbunker_paper_row() gives it.
 */
function lexbunker_paper_by_number( int $case_id, int|string $number ): ?array {
	foreach ( lexbunker_papers( $case_id ) as $paper ) {
		if ( $paper['number'] === $number ) {
			return $paper;
		}
	}
	return null;
}

/**
 * The papers of a case whose file goes by a name, with or without its
 * ".pdf" (or, for a mail message, its ".eml") and in any case of letter. A folder may hold the same name in two
 * of its folders, so there can be more than one.
 *
 * @param int    $case_id The case.
 * @param string $file    The file's name, as a search or the list of papers gives it.
 * @return list<array> Rows as lexbunker_paper_row() makes them.
 */
function lexbunker_papers_by_file( int $case_id, string $file ): array {
	$plain = static fn ( string $name ): string => strtolower( (string) preg_replace( '/\.(?:pdf|eml)$/i', '', trim( $name ) ) );
	$said  = $plain( $file );
	return array_values( array_filter( lexbunker_papers( $case_id ), static fn ( array $paper ): bool => '' !== $said && $plain( $paper['file'] ) === $said ) );
}

/**
 * One page of one paper.
 *
 * @param int $paper_id The paper.
 * @param int $page     The page's number within the paper, the first being 1.
 * @return array{body: string, source: string}|null
 */
function lexbunker_page( int $paper_id, int $page ): ?array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; a request reads a page once before it changes it and once after, so a kept copy would never be used.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT body, source FROM %i WHERE paper_id = %d AND page = %d', lexbunker_pages_table(), $paper_id, $page ), ARRAY_A );
	return $row ? $row : null;
}

/** How many papers' first pages are asked for in one query. */
const LEXBUNKER_FIRST_PAGES_BATCH = 2000;

/**
 * The words on the first page of each of many papers, by paper; a paper
 * with no first page is left out. Asked in batches, so a case's mail is
 * read in a query or two and not in one for each message.
 *
 * @param int[] $paper_ids The papers.
 * @return array<int, string>
 */
function lexbunker_first_pages( array $paper_ids ): array {
	global $wpdb;
	$bodies = array();
	foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $paper_ids ) ) ), LEXBUNKER_FIRST_PAGES_BATCH ) as $ids ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the pages table is the plugin's own, and only $wpdb reaches it; the placeholders are one %d for each id.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT paper_id, body FROM %i WHERE page = 1 AND paper_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', lexbunker_pages_table(), ...$ids ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$bodies[ (int) $row['paper_id'] ] = (string) $row['body'];
		}
	}
	return $bodies;
}

/**
 * The words on every page of a paper, first page first; '' for a page nothing has read.
 *
 * @param int $paper_id The paper.
 * @return list<string>
 */
function lexbunker_page_bodies( int $paper_id ): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked straight after one of the paper's pages changed, so a kept copy would be the old words.
	return array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT body FROM %i WHERE paper_id = %d ORDER BY page', lexbunker_pages_table(), $paper_id ) ) );
}

/**
 * How the court cites a paper: "NYSCEF Doc. No. 5" in New York, "ECF No. 5" in federal court and "ECF No. 5-1" for an attachment there, with "at 2" for a page.
 *
 * @param string     $court  The court of the paper's case: 'pacer' for a federal one, anything else for New York.
 * @param int|string $number The paper's document number, as lexbunker_number() gives it.
 * @param int        $page   A page to pin the citation to; 0 for the paper as a whole.
 *
 * @return string
 */
function lexbunker_cite( string $court, int|string $number, int $page = 0 ): string {
	$cite = ( 'pacer' === $court ? 'ECF No. ' : 'NYSCEF Doc. No. ' ) . $number;
	return $page > 0 ? "{$cite} at {$page}" : $cite;
}

/**
 * Removes a case from the record: its papers, the words on their pages, and
 * the case itself. Only the record goes. The PDFs and their folder are not
 * touched, so reading the folder again brings the case back, without any
 * corrections made to its scanned pages. Mail added to the case goes with
 * it, the site's copies too (lexbunker_forget_mail_files()); Mail itself is
 * not touched, so the messages can be found and added again. What an agent
 * has read of the case (lexbunker_clear_reads()) and the case's turn at
 * adding mail by itself go too; the case's other settings are term meta and
 * go with the case.
 *
 * A case whose folder is being read is refused, since the reading would put
 * back what was removed, unless `$force` says to remove it anyway; the
 * reading then stops at the next paper (lexbunker_read_folder()).
 *
 * @param int  $case_id The case.
 * @param bool $force   Whether to remove the case although it is being read.
 * @return array{name: string, folder: string, papers: int, pages: int, mail: int, reads: int}|WP_Error What was removed; `papers` counts the messages too, `mail` says how many of them.
 */
function lexbunker_forget_case( int $case_id, bool $force = false ) {
	$case = get_term( $case_id, LEXBUNKER_CASE );
	if ( ! $case instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( ! $force && lexbunker_case_reading( $case_id ) ) {
		return new WP_Error( 'lexbunker_case_reading', __( 'This case is being read right now. Try again when the reading finishes.', 'lexbunker' ), array( 'status' => 409 ) );
	}
	$gone = array(
		'name'   => $case->name,
		'folder' => (string) get_term_meta( $case_id, 'folder', true ),
		'papers' => 0,
		'pages'  => 0,
		'mail'   => 0,
		'reads'  => 0,
	);
	$ids  = lexbunker_paper_ids( $case_id );
	update_meta_cache( 'post', $ids );
	wp_defer_term_counting( true );
	foreach ( $ids as $id ) {
		$gone['pages'] += (int) get_post_meta( $id, '_lexbunker_pages', true );
		$gone['mail']  += (int) ( LEXBUNKER_KIND_MAIL === (string) get_post_meta( $id, '_lexbunker_kind', true ) );
		// Deleted outright, not sent to the trash; lexbunker_forget_pages() takes the paper's pages.
		if ( wp_delete_post( $id, true ) ) {
			++$gone['papers'];
		}
	}
	wp_defer_term_counting( false );
	wp_delete_term( $case_id, LEXBUNKER_CASE );
	delete_option( LEXBUNKER_MAIL_AUTO_TURN . $case_id );
	$gone['reads'] = lexbunker_clear_reads( $case_id );
	return $gone;
}
