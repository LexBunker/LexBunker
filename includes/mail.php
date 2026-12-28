<?php
/**
 * Mail in a case: the messages a person chose, kept as papers.
 *
 * A person names an address and which of From, To and Cc count; the site
 * looks through Apple Mail on this Mac (includes/mail-store.php) and shows
 * what it finds, and only the messages that person ticks are added. A
 * message added is copied: the message as it was sent, its words as a page
 * that search and the tools read, and each PDF attached to it as a paper of
 * its own. It then stands in the case whatever happens to it in Mail.
 *
 * Three rules hold this together.
 *
 * Nothing is kept of a message that was not ticked: what a search of the
 * store finds is answered and forgotten.
 *
 * Looking through the store is for the person at the screen. The routes
 * that find and add answer only to an administrator signed in through the
 * browser (lexbunker_can_mail()); an application password, which is what an
 * agent holds, is refused, and no tool reaches the store. An agent
 * reads a message once it is in the case, as it reads any paper.
 *
 * What is kept is kept apart from the case's folder (lexbunker_mail_folder()):
 * the folder is the court's papers as they were downloaded, and a file put
 * there would be read as one of them. A paper kept here is left alone when
 * the folder is read again.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The option that holds the hard-to-guess part of the name of the folder kept mail is in. */
const LEXBUNKER_MAIL_KEY = 'lexbunker_mail_folder_key';

/** Messages one request may add: each is read, written and its PDFs opened, which takes a moment. */
const LEXBUNKER_MAIL_BATCH = 25;

/** A file attached to a message that was kept as a paper of its own, being a PDF: one of the states a message's paper keeps for each attachment (`state` in `_lexbunker_attachments`). Not to be taken for `on_disk`, which says how much of a message Mail itself holds. */
const LEXBUNKER_ATTACHED_KEPT = 'kept';

/** An attached file that is only named, being something other than a PDF. */
const LEXBUNKER_ATTACHED_LISTED = 'listed';

/** An attached file that was not there to keep, Mail not having downloaded it; kept when the message is added again once Mail has it (lexbunker_mail_repair()). */
const LEXBUNKER_ATTACHED_ABSENT = 'absent';

/** An attached PDF the site could not write its copy of; kept when the message is added again and it can (lexbunker_mail_repair()). */
const LEXBUNKER_ATTACHED_FAILED = 'failed';

/** What a message with no subject is called. */
const LEXBUNKER_MAIL_NO_SUBJECT = '(no subject)';

/** Seconds a message begun and not finished is left to the request that began it, before another may finish it: longer than a host lets a request run. */
const LEXBUNKER_MAIL_BEGUN = 5 * MINUTE_IN_SECONDS;

add_action( 'rest_api_init', 'lexbunker_register_mail_routes' );
add_action( 'before_delete_post', 'lexbunker_forget_mail_files' );

/**
 * Who may look through Mail and choose from it: an administrator, signed in
 * to this site in a browser, and nobody else.
 *
 * The site reads the mail of whoever runs it, all of it, so this is held
 * tighter than reading a case. An application password is refused outright,
 * whoever's it is: that is what the settings made for an agent hold
 * (includes/connect.php), and an agent is to see the messages put in a
 * case, never the mailbox. The request must also carry the mark the screen
 * signs its own requests with, which no other way of signing in can make.
 * The command line does not come through here; it is the person at the
 * computer, and calls the functions the routes call.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_mail( $request = null ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$mark = $request instanceof WP_REST_Request ? (string) $request->get_header( 'x_wp_nonce' ) : '';
	if ( null !== rest_get_authenticated_app_password() || ! wp_verify_nonce( $mark, 'wp_rest' ) ) {
		return new WP_Error( 'lexbunker_mail_in_person', __( 'Mail is looked through only by a person signed in to this site in a browser. An application password may not, so an agent sees the messages added to a case and never the mailbox.', 'lexbunker' ), array( 'status' => 403 ) );
	}
	return true;
}

/**
 * The folder the site keeps chosen mail in: each message as it was sent,
 * and the PDFs attached to it. It is under uploads, with a name that cannot
 * be guessed and a rule that tells a web server to send nothing from it;
 * what is in it is shown only through the routes, to someone signed in.
 *
 * @param bool $make Whether to make the folder when it is not there yet.
 * @return string The folder's path, without a slash at its end; '' when none has been made and none was asked for.
 */
function lexbunker_mail_folder( bool $make = false ): string {
	$key = (string) get_option( LEXBUNKER_MAIL_KEY );
	if ( '' === $key ) {
		if ( ! $make ) {
			return '';
		}
		$key = strtolower( wp_generate_password( 32, false ) );
		add_option( LEXBUNKER_MAIL_KEY, $key, '', false );
	}
	/**
	 * Filters where chosen mail is kept. A site whose uploads a web server sends without asking WordPress can put it outside the web's reach.
	 *
	 * @param string $folder The folder's full path.
	 */
	$folder = rtrim( (string) apply_filters( 'lexbunker_mail_folder', wp_upload_dir( null, false )['basedir'] . '/lexbunker-mail-' . $key ), '/' );
	if ( $make && ! is_dir( $folder ) && wp_mkdir_p( $folder ) ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- two small files beside the mail, written once.
		file_put_contents( $folder . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		file_put_contents( $folder . '/index.php', "<?php\n// Nothing is listed here.\n" );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	return $folder;
}

/**
 * Whether a file is one the site keeps for a message: the message itself
 * or a PDF that was attached to it. Such a file is not the court's copy of
 * anything, so nothing on it numbers or dates a paper (lexbunker_paper_marks()
 * in import.php) or tells the case its court.
 *
 * @param string $path The file's path.
 *
 * @return bool
 */
function lexbunker_is_mail_file( string $path ): bool {
	$folder = lexbunker_mail_folder();
	return '' !== $folder && str_starts_with( $path, $folder . '/' );
}

/**
 * What a message kept in a case says of itself, from what was kept with it.
 *
 * @param int $paper_id The message's paper.
 * @return array{from: array{name: string, address: string}, to: list<array{name: string, address: string}>, cc: list<array{name: string, address: string}>, sent: string, attachments: list<array{name: string, paper: int, state: string}>, absent: int}
 *         `sent` is the moment it was sent, as yyyy-mm-ddThh:mm:ss with its distance from UTC, on the mail clock; an
 *         attachment's `state` is `kept` (a PDF, read as a paper of its own, `paper`), `listed` (some other file, named
 *         and not kept), `absent` (Mail had not downloaded it) or `failed` (a PDF the site could not write its copy
 *         of); `absent` counts the absent ones.
 */
function lexbunker_mail_envelope( int $paper_id ): array {
	$meta = lexbunker_meta_of( $paper_id );
	$list = static fn ( string $key ): array => array_values( array_filter( (array) $meta( $key ), 'is_array' ) );
	$from = (array) $meta( '_lexbunker_from' );
	return array(
		'from'        => array(
			'name'    => (string) ( $from['name'] ?? '' ),
			'address' => (string) ( $from['address'] ?? '' ),
		),
		'to'          => $list( '_lexbunker_to' ),
		'cc'          => $list( '_lexbunker_cc' ),
		'sent'        => (string) $meta( '_lexbunker_sent' ),
		'attachments' => $list( '_lexbunker_attachments' ),
		'absent'      => (int) $meta( '_lexbunker_partial' ),
	);
}

/**
 * How a message is cited: "Email from Jane Roe to John Public, March 10,
 * 2031, re: Schedule". A person is named as the message names them, or by
 * their address when it gives no name; of several it is to, the first, "and
 * others". A subject that begins "Re:" or "Fwd:" is cited without it, so the
 * citation does not say "re: Re:".
 *
 * @param array  $mail    The message, as lexbunker_mail_envelope() gives it.
 * @param string $subject Its subject.
 *
 * @return string
 */
function lexbunker_mail_cite( array $mail, string $subject ): string {
	$who  = static fn ( ?array $one ): string => $one ? ( '' !== $one['name'] ? $one['name'] : $one['address'] ) : '';
	$to   = $who( $mail['to'][0] ?? null );
	$day  = date_create_immutable( $mail['sent'] );
	$cite = 'Email from ' . ( '' !== $who( $mail['from'] ) ? $who( $mail['from'] ) : 'an unnamed sender' );
	if ( '' !== $to ) {
		$cite .= ' to ' . $to . ( count( $mail['to'] ) > 1 ? ' and others' : '' );
	}
	$about = trim( (string) preg_replace( '/^(?:\s*(?:re|fwd?)\s*:)+\s*/i', '', $subject ) );
	return $cite . ( $day ? ', ' . $day->format( 'F j, Y' ) : '' ) . ', re: ' . ( '' !== $about ? $about : $subject );
}

/**
 * A person as a header writes them: "Jane Roe <jane@example.com>", or the
 * address alone. A name with a comma in it is put in quotes, as mail does,
 * so a line of several people still reads as that many.
 *
 * @param array{name: string, address: string} $one The person.
 *
 * @return string
 */
function lexbunker_mail_person( array $one ): string {
	if ( '' === $one['name'] ) {
		return $one['address'];
	}
	return ( preg_match( '/[,<>"]/', $one['name'] ) ? '"' . str_replace( '"', '', $one['name'] ) . '"' : $one['name'] ) . " <{$one['address']}>";
}

/**
 * The message in a case that carries a Message-ID, or 0.
 *
 * @param int    $case_id The case.
 * @param string $key     The Message-ID, without its angle brackets.
 *
 * @return int
 */
function lexbunker_mail_paper( int $case_id, string $key ): int {
	$ids = get_posts(
		array(
			'post_type'              => LEXBUNKER_PAPER,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_key'               => '_lexbunker_message_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one message is looked for by the id mail gives it, within one case's papers.
			'meta_value'             => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a case's papers are found by the case's term, which is what a taxonomy is for.
				array(
					'taxonomy' => LEXBUNKER_CASE,
					'terms'    => $case_id,
				),
			),
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * The Message-IDs of the messages a case already holds, for a search of the
 * store to mark what is in the case.
 *
 * @param int $case_id The case.
 * @return array<string, int> The paper of each, by Message-ID.
 */
function lexbunker_mail_keys( int $case_id ): array {
	$keys = array();
	foreach ( lexbunker_mail_whole( lexbunker_paper_ids( $case_id, '_lexbunker_message_id' ) ) as $id ) {
		$keys[ (string) get_post_meta( $id, '_lexbunker_message_id', true ) ] = $id;
	}
	return $keys;
}

/**
 * Which of some messages' papers are whole. A message's page of words is
 * the last thing written when it is added (lexbunker_keep_message()), so a
 * message that has its page has everything; one without it was begun by a
 * request that ended before it was done. Such a message is not held: a
 * search offers it, an update takes it for new, and adding it again
 * finishes it.
 *
 * @param int[] $paper_ids The papers.
 * @return list<int> Those that have their page, in the order given.
 */
function lexbunker_mail_whole( array $paper_ids ): array {
	global $wpdb;
	if ( ! $paper_ids ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; asked once for all the messages, of what is being written as they are added.
	$paged = $wpdb->get_col( $wpdb->prepare( 'SELECT g.paper_id FROM %i g INNER JOIN %i m ON m.post_id = g.paper_id AND m.meta_key = %s WHERE g.page = 1', lexbunker_pages_table(), $wpdb->postmeta, '_lexbunker_message_id' ) );
	return array_values( array_intersect( array_map( 'intval', $paper_ids ), array_map( 'intval', $paged ) ) );
}

/**
 * The paper a case has for a file of the site's own, by the file's path:
 * the message or the PDF a request that ended early made for it, so that
 * adding the message again finishes those papers and makes no second ones.
 *
 * @param int    $case_id The case.
 * @param string $path    The file's path.
 * @return int The paper; 0 when the case has none for it.
 */
function lexbunker_mail_paper_at( int $case_id, string $path ): int {
	$ids = get_posts(
		array(
			'post_type'              => LEXBUNKER_PAPER,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_key'               => '_lexbunker_path', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one paper is looked for by its file, within one case's papers.
			'meta_value'             => $path, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a case's papers are found by the case's term, which is what a taxonomy is for.
				array(
					'taxonomy' => LEXBUNKER_CASE,
					'terms'    => $case_id,
				),
			),
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * The papers whose files are in one message's folder of the site's own:
 * the message and the PDFs that came with it.
 *
 * @param string $folder The folder, as dirname() gives it for the message's file.
 * @return list<int>
 */
function lexbunker_mail_papers_in( string $folder ): array {
	global $wpdb;
	if ( ! lexbunker_is_mail_file( $folder . '/' ) ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asked once, when a message is removed, of the papers kept in its own folder, which is named for the message alone.
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s ORDER BY post_id', $wpdb->postmeta, '_lexbunker_path', $wpdb->esc_like( $folder . '/' ) . '%' ) ) );
}

/**
 * Reads a PDF the site kept with a message as a paper that knows the
 * message and is titled as its sender named it. A paper the file already
 * has, from a request that ended early, is the one read: what its pages
 * were given stands, and no second paper is made.
 *
 * @param string $copy     The site's copy of the PDF.
 * @param int    $case_id  The case.
 * @param int    $paper_id The message's paper.
 * @param string $name     The attachment's name.
 * @return int The PDF's paper.
 */
function lexbunker_mail_pdf_paper( string $copy, int $case_id, int $paper_id, string $name ): int {
	$had    = lexbunker_mail_paper_at( $case_id, $copy );
	$pdf_id = lexbunker_import_paper_begun( $copy, $case_id, $had, filesize( $copy ) . ':' . filemtime( $copy ), (bool) $had );
	update_post_meta( $pdf_id, '_lexbunker_mail_of', $paper_id );
	wp_update_post(
		wp_slash(
			array(
				'ID'         => $pdf_id,
				'post_title' => (string) preg_replace( '/\.pdf$/i', '', $name ),
			)
		)
	);
	return $pdf_id;
}

/**
 * Adds messages from Mail to a case, by the numbers a search of the store
 * gave them. Each is read from Mail and copied; one the case already holds
 * is left as it is.
 *
 * @param int   $case_id         The case.
 * @param int[] $ids             The messages, by Mail's own number for each.
 * @param bool  $skip_automated  Whether to leave out a message a machine sent (lexbunker_mail_is_automated()).
 * @param array $except          Addresses and domains, as lexbunker_mail_who() gives them, to refuse for this call besides the case's own list (lexbunker_mail_never()).
 * @return array{added: list<int>, kept: int, left_out: int, refused: int, failed: list<array{id: int, why: string}>}|WP_Error
 *         `added` is the papers made for the messages, `kept` how many the case already held, `left_out` how many were not added for being automated, `refused` how many were not added for naming an address the case never takes mail from, and `failed` the messages that could not be read, each with why.
 */
function lexbunker_add_mail( int $case_id, array $ids, bool $skip_automated = false, array $except = array() ) {
	if ( ! get_term( $case_id, LEXBUNKER_CASE ) instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$tally = array(
		'added'    => array(),
		'kept'     => 0,
		'left_out' => 0,
		'refused'  => 0,
		'failed'   => array(),
	);
	wp_defer_term_counting( true );
	foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
		$got = lexbunker_mail_message( $id );
		if ( $skip_automated && ! is_wp_error( $got ) && lexbunker_mail_raw_is_automated( $got['raw'] ) ) {
			++$tally['left_out'];
			continue;
		}
		$paper = is_wp_error( $got ) ? $got : lexbunker_keep_message( $case_id, $got, $except );
		if ( is_wp_error( $paper ) && 'lexbunker_mail_refused' === $paper->get_error_code() ) {
			++$tally['refused'];
		} elseif ( is_wp_error( $paper ) ) {
			// A store that cannot be read at all fails every message the same way: said once, as the error it is.
			if ( in_array( $paper->get_error_code(), array( 'lexbunker_mail_shut', 'lexbunker_mail_none', 'lexbunker_mail_not_mac' ), true ) ) {
				wp_defer_term_counting( false );
				return $paper;
			}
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
	return $tally;
}

/**
 * Keeps, for a message the case already holds, the attachments it was added
 * without that Mail has since shown to be there: a PDF for an attachment
 * listed as not a PDF, or not downloaded, of the same name; and, for one
 * not downloaded that Mail now has as some other kind of file, its name
 * without "not downloaded". Messages added before a partial message's
 * attachments were read from the file beside it are mended this way when
 * they are added again. A PDF whose copy the site could not write stays
 * among those the message lacks, and is named in the answer. For a message
 * that lacks some, what Mail had of it is noted on its paper last
 * (lexbunker_mail_seen()), so an update does not read it again until that
 * changes, and one that ended early tries again.
 *
 * @param int    $paper_id The message's paper.
 * @param int    $case_id  The case.
 * @param string $key      The message's key.
 * @param array  $read     The message, as lexbunker_mime_read() gives it.
 * @param array  $got      The message, as lexbunker_mail_message() gives it.
 * @return array{given: int, unwritten: list<string>} How many PDFs the message was given, and the names of those whose copy could not be written.
 */
function lexbunker_mail_repair( int $paper_id, int $case_id, string $key, array $read, array $got ): array {
	$mail   = lexbunker_mail_envelope( $paper_id );
	$stored = $mail['attachments'];
	$path   = (string) get_post_meta( $paper_id, '_lexbunker_path', true );
	$done   = array(
		'given'     => 0,
		'unwritten' => array(),
	);
	if ( ! $stored || '' === $path ) {
		return $done;
	}
	$kept   = dirname( $path );
	$short  = substr( sha1( $key ), 0, 8 );
	$mended = array();
	foreach ( lexbunker_mail_files( $read, $got ) as $at => $file ) {
		$had   = $stored[ $at ] ?? null;
		$state = lexbunker_mail_file_state( $file );
		if ( ! $had || LEXBUNKER_ATTACHED_KEPT === $had['state'] || $had['name'] !== $file['name'] ) {
			continue;
		}
		if ( LEXBUNKER_ATTACHED_ABSENT === $had['state'] && LEXBUNKER_ATTACHED_LISTED === $state ) {
			$stored[ $at ]['state'] = LEXBUNKER_ATTACHED_LISTED;
			$mended[]               = $file['name'];
			continue;
		}
		$copy = LEXBUNKER_ATTACHED_KEPT === $state ? lexbunker_mail_keep_pdf( $file, $kept, $short, $at ) : '';
		if ( '' === $copy ) {
			if ( LEXBUNKER_ATTACHED_KEPT === $state ) {
				$done['unwritten'][] = $file['name'];
			}
			continue;
		}
		$stored[ $at ]['paper'] = lexbunker_mail_pdf_paper( $copy, $case_id, $paper_id, $file['name'] );
		$stored[ $at ]['state'] = LEXBUNKER_ATTACHED_KEPT;
		$mended[]               = $file['name'];
		++$done['given'];
	}
	if ( $mended ) {
		lexbunker_mail_mended( $paper_id, $stored, $mended );
	}
	if ( $mail['absent'] ) {
		update_post_meta( $paper_id, '_lexbunker_mail_seen', lexbunker_mail_seen( $got ) );
	}
	return $done;
}

/**
 * Writes what a message was given by lexbunker_mail_repair(): its list of
 * attachments, how many it still lacks, and its page without "not
 * downloaded" beside the names of those it was given.
 *
 * @param int      $paper_id The message's paper.
 * @param array    $stored   Its attachments, as they now stand.
 * @param string[] $mended   The names of those it was given.
 */
function lexbunker_mail_mended( int $paper_id, array $stored, array $mended ): void {
	global $wpdb;
	$absent = count( array_filter( $stored, static fn ( array $one ): bool => LEXBUNKER_ATTACHED_ABSENT === $one['state'] ) );
	update_post_meta( $paper_id, '_lexbunker_attachments', wp_slash( array_values( $stored ) ) );
	update_post_meta( $paper_id, '_lexbunker_partial', $absent );
	// The page no longer says the attachments were not downloaded.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it.
	$body = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE paper_id = %d AND page = 1', lexbunker_pages_table(), $paper_id ) );
	$body = str_replace( array_map( static fn ( string $name ): string => $name . ' (not downloaded in Mail)', $mended ), $mended, $body );
	lexbunker_write_page( $paper_id, 1, array( 'body' => $body ) );
	lexbunker_tally_paper( $paper_id );
}

/**
 * What was attached to a message: what the message itself carries, then what
 * Mail's index names and the message lacks. Mail keeps a message it has not
 * fully downloaded as a partial file, with each attachment's part left in
 * place, named and empty, and the file itself beside the message; a part with
 * no bytes is taken as the file beside the message, if Mail kept one.
 *
 * @param array $read The message, as lexbunker_mime_read() gives it.
 * @param array $got  The message, as lexbunker_mail_message() gives it.
 * @return list<array{name: string, bytes?: string, file?: string}> Each attachment with its `bytes` when the message carries them, else the `file` beside the message ('' when Mail has none).
 */
function lexbunker_mail_files( array $read, array $got ): array {
	$beside = array_change_key_case( $got['beside'] ?? array() );
	$files  = array();
	foreach ( $read['attachments'] as $part ) {
		$mine = strtolower( $part['name'] );
		if ( '' !== $part['bytes'] ) {
			$files[] = array(
				'name'  => $part['name'],
				'bytes' => $part['bytes'],
			);
			continue;
		}
		// Each file beside the message stands for one emptied part, so two parts of one name are not given the same file.
		$files[] = array(
			'name' => $part['name'],
			'file' => $beside[ $mine ] ?? '',
		);
		unset( $beside[ $mine ] );
	}
	$carried = array_map( 'strtolower', array_column( $files, 'name' ) );
	foreach ( $got['names'] ?? array() as $name ) {
		if ( ! in_array( strtolower( $name ), $carried, true ) ) {
			$files[] = array(
				'name' => $name,
				'file' => $beside[ strtolower( $name ) ] ?? '',
			);
		}
	}
	return $files;
}

/**
 * Whether an attachment from lexbunker_mail_files() is to be kept as a paper.
 *
 * @param array $file The attachment.
 * @return string One of the LEXBUNKER_ATTACHED_ states: `kept` for a PDF to keep, `absent` when Mail has no file, else `listed`.
 */
function lexbunker_mail_file_state( array $file ): string {
	if ( ! isset( $file['bytes'] ) && '' === $file['file'] ) {
		return LEXBUNKER_ATTACHED_ABSENT;
	}
	$is_pdf = isset( $file['bytes'] ) ? false !== strpos( substr( $file['bytes'], 0, LEXBUNKER_PDF_HEADER_REACH ), '%PDF-' ) : lexbunker_is_pdf( $file['file'] );
	return $is_pdf ? LEXBUNKER_ATTACHED_KEPT : LEXBUNKER_ATTACHED_LISTED;
}

/**
 * Writes a PDF attachment to the message's folder in the site.
 *
 * @param array  $file  The attachment.
 * @param string $kept  The message's folder.
 * @param string $short The mark of the message.
 * @param int    $at    The attachment's place among the message's.
 * @return string The copy's path; '' when it could not be written.
 */
function lexbunker_mail_keep_pdf( array $file, string $kept, string $short, int $at ): string {
	// Named for the file it was, with a mark that tells it from any other attachment of that name in the case.
	$stem = sanitize_file_name( (string) preg_replace( '/\.pdf$/i', '', $file['name'] ) );
	$copy = "{$kept}/" . ( '' !== $stem ? $stem : 'attachment' ) . " {$short}-" . ( $at + 1 ) . '.pdf';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the attachment's own bytes, written once to the site's own folder.
	return ( isset( $file['bytes'] ) ? false !== file_put_contents( $copy, $file['bytes'] ) : copy( $file['file'], $copy ) ) ? $copy : '';
}

/**
 * The error for a message some of whose PDFs the site could not write its
 * copy of (lexbunker_mail_repair()).
 *
 * @param string[] $names The names of those PDFs.
 *
 * @return WP_Error
 */
function lexbunker_mail_unwritten( array $names ): WP_Error {
	/* translators: %s: the names of the attached PDFs, separated by commas. */
	return new WP_Error( 'lexbunker_mail_no_room', sprintf( __( 'The site could not write its copy of %s to its uploads folder.', 'lexbunker' ), implode( ', ', $names ) ), array( 'status' => 500 ) );
}

/**
 * Keeps one message in a case: the message as it was sent, in the site's
 * own folder; a paper that stands for it, with who it is from and to, when
 * it was sent and what was attached; one page of words, the headers a
 * reader sees and then the message's text; and each PDF attached to it,
 * read as a paper of its own that knows the message it came with.
 *
 * An attachment that is not a PDF is named and not kept. One Mail had not
 * downloaded is named and counted, so the message says what it lacks.
 *
 * @param int   $case_id The case.
 * @param array $got     The message, as lexbunker_mail_message() gives it.
 * @param array $except  Addresses and domains to refuse for this call besides the case's own list (lexbunker_mail_never()).
 * @return int|WP_Error The paper made; 0 when the case already holds the message; the error `lexbunker_mail_no_room` when it holds it and could not write the copy of a PDF Mail has since downloaded; the error `lexbunker_mail_refused` when the message names an address the case never takes mail from, and nothing is kept.
 */
function lexbunker_keep_message( int $case_id, array $got, array $except = array() ) {
	global $wpdb;
	$read = lexbunker_mime_read( $got['raw'] );
	$said = lexbunker_mime_people( $read['headers']['from'] ?? '' );
	$from = $said[0] ?? array(
		'name'    => '',
		'address' => '',
	);
	$key  = lexbunker_mime_key( $got['raw'], $got['key'] );
	$held = lexbunker_mail_paper( $case_id, $key );
	if ( $held && lexbunker_mail_whole( array( $held ) ) ) {
		$unwritten = lexbunker_mail_repair( $held, $case_id, $key, $read, $got )['unwritten'];
		return $unwritten ? lexbunker_mail_unwritten( $unwritten ) : 0;
	}
	// Begun and not finished. A request may be at it still, and two must not write one message; one that changed nothing for this long has ended.
	if ( $held && time() - (int) get_post_modified_time( 'U', true, $held ) < LEXBUNKER_MAIL_BEGUN ) {
		return new WP_Error( 'lexbunker_mail_begun', __( 'The message is being added by another request, or one that ended early began it a moment ago. Add it again in a few minutes.', 'lexbunker' ), array( 'status' => 409 ) );
	}
	if ( lexbunker_mail_refused( lexbunker_mail_named( $got['raw'] ), array_merge( lexbunker_mail_never( $case_id ), $except ) ) ) {
		return new WP_Error( 'lexbunker_mail_refused', __( 'The message names an address this case never takes mail from, so it was not added. To add it, take that address off Addresses to leave out.', 'lexbunker' ), array( 'status' => 403 ) );
	}
	$folder = lexbunker_mail_folder( true );
	$short  = substr( sha1( $key ), 0, 8 );
	$kept   = "{$folder}/{$case_id}/" . substr( sha1( $key ), 0, 16 );
	if ( ! wp_mkdir_p( $kept ) ) {
		return new WP_Error( 'lexbunker_mail_no_room', __( 'The site could not make a folder to keep the message in. Check that WordPress may write to its uploads folder.', 'lexbunker' ), array( 'status' => 500 ) );
	}
	$sent    = ( new DateTimeImmutable( '@' . $got['sent'] ) )->setTimezone( lexbunker_mail_zone() );
	$subject = '' !== trim( (string) ( $read['headers']['subject'] ?? '' ) ) ? trim( $read['headers']['subject'] ) : LEXBUNKER_MAIL_NO_SUBJECT;
	$path    = "{$kept}/Email " . $sent->format( 'Y-m-d Hi' ) . " {$short}.eml";
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the message as it was sent, written once to the site's own folder.
	if ( false === file_put_contents( $path, $got['raw'] ) ) {
		return new WP_Error( 'lexbunker_mail_no_room', __( 'The site could not write the message to its uploads folder. Check that WordPress may write there, then add it again.', 'lexbunker' ), array( 'status' => 500 ) );
	}

	$files       = lexbunker_mail_files( $read, $got );
	$attachments = array();
	$pdfs        = array();
	foreach ( $files as $at => $file ) {
		$state = lexbunker_mail_file_state( $file );
		if ( LEXBUNKER_ATTACHED_KEPT === $state ) {
			$copy = lexbunker_mail_keep_pdf( $file, $kept, $short, $at );
			if ( '' !== $copy ) {
				$pdfs[ $at ] = $copy;
			} else {
				$state = LEXBUNKER_ATTACHED_FAILED;
			}
		}
		$attachments[ $at ] = array(
			'name'  => $file['name'],
			'paper' => 0,
			'state' => $state,
		);
	}
	$absent = count( array_filter( $attachments, static fn ( array $one ): bool => LEXBUNKER_ATTACHED_ABSENT === $one['state'] ) );
	$to     = lexbunker_mime_people( $read['headers']['to'] ?? '' );
	$cc     = lexbunker_mime_people( $read['headers']['cc'] ?? '' );

	// A message begun before keeps its paper, and is written over from here as if it were new: its change is noted first, so no other request takes it up meanwhile.
	$paper_id = ( $held ? 'wp_update_post' : 'wp_insert_post' )(
		wp_slash(
			array(
				'ID'          => $held,
				'post_type'   => LEXBUNKER_PAPER,
				'post_status' => 'publish',
				'post_title'  => $subject,
				'meta_input'  => array(
					'_lexbunker_kind'       => LEXBUNKER_KIND_MAIL,
					'_lexbunker_path'       => $path,
					'_lexbunker_pages'      => 1,
					'_lexbunker_from'       => $from,
					'_lexbunker_to'         => $to,
					'_lexbunker_cc'         => $cc,
					'_lexbunker_sent'       => $sent->format( 'Y-m-d\TH:i:sP' ),
					'_lexbunker_message_id' => $key,
					'_lexbunker_headers'    => lexbunker_mail_header_facts( $read['headers'], $subject ),
					'_lexbunker_partial'    => $absent,
				) + ( $absent ? array( '_lexbunker_mail_seen' => lexbunker_mail_seen( $got ) ) : array() ),
			)
		),
		true
	);
	if ( is_wp_error( $paper_id ) ) {
		return $paper_id;
	}
	wp_set_object_terms( $paper_id, $case_id, LEXBUNKER_CASE );

	// Each PDF is read as any PDF is, and knows the message it came with. Nothing on it numbers or dates it (lexbunker_is_mail_file()).
	foreach ( $pdfs as $at => $copy ) {
		$attachments[ $at ]['paper'] = lexbunker_mail_pdf_paper( $copy, $case_id, $paper_id, $attachments[ $at ]['name'] );
	}
	update_post_meta( $paper_id, '_lexbunker_attachments', wp_slash( array_values( $attachments ) ) );

	// The page: the headers a reader sees, as the message wrote them, then its words.
	$lines = array(
		'From: ' . ( '' === $from['address'] ? '' : lexbunker_mail_person( $from ) ),
		'To: ' . implode( ', ', array_map( 'lexbunker_mail_person', $to ) ),
	);
	if ( $cc ) {
		$lines[] = 'Cc: ' . implode( ', ', array_map( 'lexbunker_mail_person', $cc ) );
	}
	$lines[] = 'Date: ' . ( '' !== trim( (string) ( $read['headers']['date'] ?? '' ) ) ? trim( $read['headers']['date'] ) : $sent->format( 'D, j M Y H:i:s O' ) );
	$lines[] = 'Subject: ' . $subject;
	if ( $attachments ) {
		$lines[] = 'Attachments: ' . implode( ', ', array_map( static fn ( array $one ): string => $one['name'] . ( LEXBUNKER_ATTACHED_ABSENT === $one['state'] ? ' (not downloaded in Mail)' : '' ), $attachments ) );
	}
	// Written last: a message with its page is whole (lexbunker_mail_whole()).
	lexbunker_write_page(
		$paper_id,
		1,
		array(
			'source' => LEXBUNKER_READ_TEXT,
			'body'   => lexbunker_plain_text( implode( "\n", $lines ) . "\n\n" . $read['text'] ),
		),
		true
	);
	lexbunker_tally_paper( $paper_id );
	return (int) $paper_id;
}

/**
 * Takes a message out of a case: its paper, its page, the papers of the
 * PDFs that came with it, and the copies the site kept. Mail itself is not
 * touched, so the message can be found and added again.
 *
 * @param int $paper_id The message's paper.
 * @return array{removed: list<int>}|WP_Error The papers removed: the message's and its attachments'.
 */
function lexbunker_remove_mail( int $paper_id ) {
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) || LEXBUNKER_KIND_MAIL !== (string) get_post_meta( $paper_id, '_lexbunker_kind', true ) ) {
		return new WP_Error( 'lexbunker_no_mail', __( 'That message is no longer in a case. Reload the page to see the case as it is now.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$removed = array();
	$with    = array_filter( array_map( 'intval', array_column( lexbunker_mail_envelope( $paper_id )['attachments'], 'paper' ) ) );
	// And any PDF a request that ended early read into the message's folder before the message knew of it.
	$with = array_values( array_unique( array_merge( $with, array_diff( lexbunker_mail_papers_in( dirname( (string) get_post_meta( $paper_id, '_lexbunker_path', true ) ) ), array( $paper_id ) ) ) ) );
	wp_defer_term_counting( true );
	foreach ( array_merge( $with, array( $paper_id ) ) as $id ) {
		// Deleted outright; lexbunker_forget_pages() takes its page and lexbunker_forget_mail_files() the copy kept.
		if ( LEXBUNKER_PAPER === get_post_type( $id ) && wp_delete_post( $id, true ) ) {
			$removed[] = $id;
		}
	}
	wp_defer_term_counting( false );
	return array( 'removed' => $removed );
}

/**
 * A deleted paper that stood for a message, or for a PDF that came with
 * one, takes the site's copy with it, and the folder it was in once that is
 * empty. A paper of the case's own folder has no such copy: its PDF is the
 * person's file and is never touched.
 *
 * @param int $post_id The post being deleted.
 */
function lexbunker_forget_mail_files( int $post_id ): void {
	$path = LEXBUNKER_PAPER === get_post_type( $post_id ) ? (string) get_post_meta( $post_id, '_lexbunker_path', true ) : '';
	if ( '' === $path || ! lexbunker_is_mail_file( $path ) ) {
		return;
	}
	// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- the site's own copy, in its own folder; one already gone, or a folder not yet empty, is no trouble.
	@unlink( $path );
	@rmdir( dirname( $path ) );
	@rmdir( dirname( $path, 2 ) );
	// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
}

/**
 * The address and the choice of From, To and Cc a case was last searched
 * with, for the screen to offer again: `address`, and `roles`, a list of
 * `from`, `to` and `cc`. Kept when messages are added, since that is when
 * the address has been of use; empty until then.
 *
 * @param int $case_id The case.
 * @return array{address: string, roles: list<string>}
 */
function lexbunker_mail_asked( int $case_id ): array {
	$asked = (array) get_term_meta( $case_id, 'mail', true );
	return array(
		'address' => (string) ( $asked['address'] ?? '' ),
		'roles'   => array_values( array_intersect( array( 'from', 'to', 'cc' ), (array) ( $asked['roles'] ?? array( 'from', 'to', 'cc' ) ) ) ),
	);
}

/** Registers the routes the Mail dialog and the message reader use. */
function lexbunker_register_mail_routes(): void {
	$case = array(
		'type'        => 'integer',
		'required'    => true,
		'description' => 'The case, by id.',
	);
	$role = static fn ( string $which ): array => array(
		'type'        => 'boolean',
		'default'     => true,
		'description' => "Whether messages {$which} the address count.",
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/mail/find',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_mail',
			'callback'            => 'lexbunker_route_mail_find',
			'args'                => array(
				'case'    => $case,
				'address' => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'The addresses to look for, with commas between them; a whole domain as `@example.com`.',
				),
				'keyword' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'Words the subject or the message\'s own words must hold.',
				),
				'mailbox' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The path, on this computer, of a mailbox exported from any mail program (a `.mbox` file, a `.eml` file, or a folder of them) to look in instead of Apple Mail.',
				),
				'from'    => $role( 'from' ),
				'to'      => $role( 'to' ),
				'cc'      => $role( 'copied to' ),
				'since'   => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The first day to look in, yyyy-mm-dd.',
				),
				'until'   => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The last day to look in, yyyy-mm-dd.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/mail/add',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_mail',
			'callback'            => 'lexbunker_route_mail_add',
			'args'                => array(
				'case'    => $case,
				'ids'     => array(
					'type'        => 'array',
					'items'       => array( 'type' => array( 'integer', 'string' ) ),
					'required'    => true,
					'maxItems'    => LEXBUNKER_MAIL_BATCH,
					'description' => 'The messages ticked, by the id the search gave each: Mail\'s number, or the short name a search of an exported mailbox gives.',
				),
				'mailbox' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The exported mailbox the messages were found in, when it was not Apple Mail.',
				),
				'address' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The address they were found by, kept with the case to be offered again.',
				),
				'roles'   => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
						'enum' => array( 'from', 'to', 'cc' ),
					),
					'default'     => array(),
					'description' => 'Which of From, To and Cc counted.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/mail/(?P<id>\d+)',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => 'lexbunker_can_read',
				'callback'            => 'lexbunker_route_mail_message',
			),
			array(
				'methods'             => 'DELETE',
				'permission_callback' => 'lexbunker_can_mail',
				'callback'            => 'lexbunker_route_mail_remove',
			),
			'args' => array(
				'id' => array(
					'type'        => 'integer',
					'description' => 'The message\'s paper, by id.',
				),
			),
		)
	);
}

/**
 * The messages in Mail from, to or copied to an address, the newest first,
 * for a person to tick: `messages`, each as lexbunker_mail_find() gives it
 * with `paper`, its paper when the case already holds it and 0 otherwise,
 * and `refused`, true when it names an address the case never takes mail
 * from (it stays in the list, marked, so a person sees why it cannot be
 * added);
 * `more`, true when Mail holds more than were shown; and `asked`, what the
 * case was last searched with. Nothing of what is found is kept.
 *
 * @param WP_REST_Request $request The request, with the `case`, the `address`, `from`, `to`, `cc`, `since` and `until`.
 */
function lexbunker_route_mail_find( WP_REST_Request $request ) {
	$case = lexbunker_find_case( (string) $request['case'] );
	if ( ! $case ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$roles   = array_keys(
		array_filter(
			array(
				'from' => $request['from'],
				'to'   => $request['to'],
				'cc'   => $request['cc'],
			)
		)
	);
	$mailbox = trim( (string) $request['mailbox'] );
	$who     = '' === $mailbox ? array() : lexbunker_mail_who( (string) $request['address'] );
	$found   = is_wp_error( $who ) ? $who : ( '' === $mailbox
		? lexbunker_mail_find( (string) $request['address'], $roles, (string) $request['since'], (string) $request['until'], (string) $request['keyword'], lexbunker_mail_never( $case['id'] ) )
		: lexbunker_mailbox_find( $mailbox, $who, $roles, (string) $request['since'], (string) $request['until'], (string) $request['keyword'], lexbunker_mail_mine( $case['id'] ), lexbunker_mail_never( $case['id'] ) ) );
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	lexbunker_mail_note_search(
		$case['id'],
		array(
			'address' => (string) $request['address'],
			'roles'   => $roles,
			'since'   => (string) $request['since'],
			'until'   => (string) $request['until'],
			'keyword' => (string) $request['keyword'],
		),
		$found
	);
	$held = lexbunker_mail_keys( $case['id'] );
	foreach ( $found['messages'] as &$message ) {
		$message['paper'] = '' === $message['key'] ? 0 : ( $held[ $message['key'] ] ?? 0 );
		unset( $message['key'] );
	}
	return $found + array( 'asked' => lexbunker_mail_asked( $case['id'] ) );
}

/**
 * Adds the messages ticked to a case, and answers with what
 * lexbunker_add_mail() did and the papers made, each as the list shows it:
 * the messages and the PDFs that came with them.
 *
 * @param WP_REST_Request $request The request, with the `case`, the `ids`, and the `address` and `roles` they were found by.
 */
function lexbunker_route_mail_add( WP_REST_Request $request ) {
	$case_id = (int) $request['case'];
	$mailbox = trim( (string) $request['mailbox'] );
	$tally   = '' === $mailbox ? lexbunker_add_mail( $case_id, (array) $request['ids'] ) : lexbunker_add_mailbox( $case_id, $mailbox, array_map( 'strval', (array) $request['ids'] ) );
	if ( is_wp_error( $tally ) ) {
		return $tally;
	}
	lexbunker_mail_note_review( $case_id, (string) $request['address'] );
	if ( $tally['added'] && '' !== trim( (string) $request['address'] ) ) {
		update_term_meta(
			$case_id,
			'mail',
			wp_slash(
				array(
					'address' => strtolower( trim( (string) $request['address'] ) ),
					'roles'   => array_values( (array) $request['roles'] ),
				)
			)
		);
	}
	$court  = (string) get_term_meta( $case_id, 'court', true );
	$papers = array();
	foreach ( $tally['added'] as $id ) {
		$papers[] = lexbunker_paper_row( $id, $court );
		foreach ( array_filter( array_column( lexbunker_mail_envelope( $id )['attachments'], 'paper' ) ) as $pdf_id ) {
			$papers[] = lexbunker_paper_row( (int) $pdf_id, $court );
		}
	}
	return $tally + array( 'papers' => $papers );
}

/**
 * One message of a case, for the reader: its `subject`, who it is `from`,
 * `to` and `cc`, when it was `sent`, how it is cited (`cite`), its `text`,
 * the page of words kept for it, and its `attachments`, each with its name,
 * its paper when it is a PDF the site kept, and its state.
 *
 * @param WP_REST_Request $request The request, with the message's paper `id`.
 */
function lexbunker_route_mail_message( WP_REST_Request $request ) {
	$id = (int) $request['id'];
	if ( LEXBUNKER_PAPER !== get_post_type( $id ) || LEXBUNKER_KIND_MAIL !== (string) get_post_meta( $id, '_lexbunker_kind', true ) ) {
		return new WP_Error( 'lexbunker_no_mail', __( 'That message is no longer in a case. Reload the page to see the case as it is now.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$mail    = lexbunker_mail_envelope( $id );
	$subject = (string) get_post( $id )->post_title;
	$page    = lexbunker_page( $id, 1 );
	return array(
		'id'      => $id,
		'subject' => $subject,
		'cite'    => lexbunker_mail_cite( $mail, $subject ),
		'text'    => (string) ( $page['body'] ?? '' ),
	) + $mail;
}

/**
 * Takes a message out of its case, and answers with the papers removed.
 *
 * @param WP_REST_Request $request The request, with the message's paper `id`.
 */
function lexbunker_route_mail_remove( WP_REST_Request $request ) {
	return lexbunker_remove_mail( (int) $request['id'] );
}
