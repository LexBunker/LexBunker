<?php
/**
 * What this computer and this site can do for the plugin, asked in one
 * place: which programs read PDFs here, whether an agent can be given a
 * password, where the MCP server answers, and how much the record holds.
 * `wp lexbunker doctor` prints it.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * Every fact about this host and site that decides what the plugin can do,
 * in the order they are shown. Each is told by a `key` that does not
 * change, a `check` that names it to a person, and its `answer`.
 *
 * The keys: `php` and `wordpress`, the versions running; `pdftotext`,
 * `pdftoppm` and `tesseract`, where each program is or that it is absent;
 * `passwords`, whether WordPress will make the application password an
 * agent signs in with; `presence`, whether the Presence API can show an
 * agent reading (lexbunker_presence_doctor()); `mcp`, the address of the
 * MCP endpoint; `table` and `schema`, whether the pages table is there
 * and the version of the record; `cases`, `papers` and `unread_pages`, how
 * much the record holds and how many pages nothing has read.
 *
 * @return list<array{key: string, check: string, answer: string}>
 */
function lexbunker_doctor(): array {
	global $wpdb;
	$table = lexbunker_pages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- whether the plugin's own table is there is a question for the database, asked when someone runs the doctor.
	$present = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the pages table is the plugin's own, and only $wpdb reaches it; counted when someone runs the doctor, who wants the count as it is now.
	$unread = $present ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s', $table, LEXBUNKER_READ_NONE ) ) : 0;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
	$unfolded = $present && lexbunker_folds() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE folded IS NULL', $table ) ) : 0;
	$blocked  = lexbunker_connect_blocked();
	$schema   = (string) get_option( 'lexbunker_schema' );
	$facts    = array(
		'php'          => array( 'PHP', PHP_VERSION ),
		'wordpress'    => array( 'WordPress', get_bloginfo( 'version' ) ),
		'pdftotext'    => array( 'pdftotext (poppler), reads a PDF\'s text', lexbunker_doctor_program( 'pdftotext', __( 'not found; the reader that comes with the plugin is used instead', 'lexbunker' ) ) ),
		'pdftoppm'     => array( 'pdftoppm (poppler), makes a picture of a scanned page', lexbunker_doctor_program( 'pdftoppm', __( 'not found; scanned pages are read in the browser instead', 'lexbunker' ) ) ),
		'tesseract'    => array( 'tesseract, reads a scanned page', lexbunker_doctor_program( 'tesseract', __( 'not found; scanned pages are read in the browser instead', 'lexbunker' ) ) ),
		'passwords'    => array( 'Application passwords, which an agent signs in with', '' === $blocked ? __( 'available', 'lexbunker' ) : __( 'not available.', 'lexbunker' ) . ' ' . $blocked ),
		'presence'     => array( 'Presence API, which shows when an agent is reading', lexbunker_presence_doctor() ),
		'mcp'          => array( 'MCP endpoint', esc_url_raw( rest_url( LEXBUNKER_MCP_ROUTE ) ) ),
		'table'        => array( 'Pages table', $present ? $table : __( 'missing', 'lexbunker' ) ),
		'schema'       => array( 'Schema version', LEXBUNKER_SCHEMA === $schema ? $schema : sprintf( '%s (the plugin is at %s)', '' === $schema ? __( 'none', 'lexbunker' ) : $schema, LEXBUNKER_SCHEMA ) ),
		'cases'        => array( 'Cases', (string) count( lexbunker_cases() ) ),
		'papers'       => array( 'Papers', (string) (int) ( wp_count_posts( LEXBUNKER_PAPER )->publish ?? 0 ) ),
		'unread_pages' => array( 'Pages nothing has read', (string) $unread ),
		'unfolded'     => array( 'Pages a search still looks through the slower way', (string) $unfolded ),
	);
	$rows     = array();
	foreach ( $facts as $key => $fact ) {
		$rows[] = array(
			'key'    => $key,
			'check'  => $fact[0],
			'answer' => $fact[1],
		);
	}
	return $rows;
}

/**
 * Where a program is on this computer, or the words to say in its place when it is absent.
 *
 * @param string $name   The program's name.
 * @param string $absent What to say when this computer does not have it.
 *
 * @return string
 */
function lexbunker_doctor_program( string $name, string $absent ): string {
	$path = lexbunker_program( $name );
	return '' === $path ? $absent : $path;
}
