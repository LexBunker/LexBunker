<?php
/**
 * What every test of the screen finds in its throwaway WordPress before it
 * begins: the made-up Apple Mail store (bin/lib/generated-mail.php). Run once
 * as the site boots, by tests/screen/site.mjs. A test's own case is added by
 * the test.
 */

require_once dirname( __DIR__, 2 ) . '/bin/lib/generated-mail.php';

$pdfs = array( (string) ( glob( '/cases/nyscef/*_5.pdf' )[0] ?? '' ), '/cases/nyscef/notes.pdf' );
foreach ( $pdfs as $pdf ) {
	is_file( $pdf ) || WP_CLI::error( "The mail store needs a PDF that is not there: {$pdf}" );
}
lexbunker_generated_mail_store( WP_CONTENT_DIR . '/screen-mail', $pdfs );
