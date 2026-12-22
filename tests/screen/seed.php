<?php
/**
 * What every test of the screen finds in its throwaway WordPress before it
 * begins: the made-up Apple Mail store (bin/lib/generated-mail.php). Run once
 * as the site boots, by tests/screen/site.mjs, and a made-up case of five
 * thousand papers, which no test changes. A test's own case is added by the
 * test.
 */

/** Papers in the made-up large case (LARGE in tests/screen/site.mjs), and rows written by one statement when it is made. */
const SCREEN_LARGE_PAPERS = 5000;
const SCREEN_SEED_ROWS    = 500;

require_once dirname( __DIR__, 2 ) . '/bin/lib/generated-mail.php';

$pdfs = array( (string) ( glob( '/cases/nyscef/*_5.pdf' )[0] ?? '' ), '/cases/nyscef/notes.pdf' );
foreach ( $pdfs as $pdf ) {
	is_file( $pdf ) || WP_CLI::error( "The mail store needs a PDF that is not there: {$pdf}" );
}
lexbunker_generated_mail_store( WP_CONTENT_DIR . '/screen-mail', $pdfs );

// The large case, as bin/scorecard.php makes its own: plain rows, many to a statement, since what is tested is the reading of a large case and not the making of one.
( static function (): void {
	global $wpdb;
	$large = wp_insert_term( 'Large v. Case', LEXBUNKER_CASE );
	is_wp_error( $large ) && WP_CLI::error( 'The large case could not be made: ' . $large->get_error_message() );
	update_term_meta( (int) $large['term_id'], 'court', 'nyscef' );
	$tt_id = (int) $large['term_taxonomy_id'];
	$write = static function ( string $table, string $columns, array $rows ) use ( $wpdb ): void {
		foreach ( array_chunk( $rows, SCREEN_SEED_ROWS ) as $chunk ) {
			$wpdb->query( "INSERT INTO {$table} ({$columns}) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore
		}
	};
	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore
	$posts = array();
	for ( $n = 1; $n <= SCREEN_LARGE_PAPERS; $n++ ) {
		$posts[] = sprintf( "('%s', 'publish', 'AFFIRMATION', 'large-%d')", LEXBUNKER_PAPER, $n );
	}
	$write( $wpdb->posts, 'post_type, post_status, post_title, post_name', $posts );
	$body  = str_repeat( 'The undersigned affirms the following under penalty of perjury. ', 8 );
	$meta  = array();
	$terms = array();
	$pages = array();
	// phpcs:ignore
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_name LIKE %s", LEXBUNKER_PAPER, 'large-%' ) ) as $post ) {
		$paper = (int) $post->ID;
		$n     = (int) substr( $post->post_name, strlen( 'large-' ) );
		foreach ( array( 'path' => "/cases/large/{$n}.pdf", 'number' => $n, 'filed' => '2024-01-01', 'pages' => 2, 'unread' => 0 ) as $key => $value ) {
			$meta[] = sprintf( "(%d, '_lexbunker_%s', '%s')", $paper, $key, $value );
		}
		$terms[] = sprintf( '(%d, %d)', $paper, $tt_id );
		foreach ( array( 1, 2 ) as $page ) {
			$pages[] = sprintf( "(%d, %d, 'text', '%s')", $paper, $page, $body );
		}
	}
	$write( $wpdb->postmeta, 'post_id, meta_key, meta_value', $meta );
	$write( $wpdb->term_relationships, 'object_id, term_taxonomy_id', $terms );
	$write( lexbunker_pages_table(), 'paper_id, page, source, body', $pages );
	$wpdb->update( $wpdb->term_taxonomy, array( 'count' => SCREEN_LARGE_PAPERS ), array( 'term_taxonomy_id' => $tt_id ) ); // phpcs:ignore
	$wpdb->query( 'COMMIT' ); // phpcs:ignore
	wp_cache_flush();
} )();
