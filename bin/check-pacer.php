<?php
/**
 * Checks the reader of PACER's Docket Report against the made-up federal
 * case, in each shape its text can arrive in.
 *
 *   php bin/check-pacer.php <path to "Docket Report.pdf" made by bin/lib/generated-case.mjs>
 *
 * WordPress is not loaded. includes/read.php and includes/pacer.php are
 * required as they are; neither calls WordPress to read a docket.
 *
 * The three shapes are poppler's columns (`pdftotext -layout`), poppler's
 * plain text (`pdftotext`), and the bundled PHP parser. The two poppler
 * shapes are skipped, with a line saying so, on a host with no pdftotext.
 * The made-up docket has no entry that crosses a page, so that is checked on
 * a short sheet written out below.
 *
 * Prints one line per assertion ("ok …" or "FAIL … expected X got Y") and
 * exits 1 when any fails.
 */

declare( strict_types = 1 );

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__ ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/includes/read.php';
require dirname( __DIR__ ) . '/includes/pacer.php';

$pdf = (string) ( $argv[1] ?? '' );
if ( ! is_readable( $pdf ) ) {
	fwrite( STDERR, "usage: php bin/check-pacer.php <path to Docket Report.pdf>\n" );
	exit( 1 );
}

$failed = 0;

/** Prints one assertion's line and counts a failure. */
function check( string $name, $expected, $got ): void {
	global $failed;
	if ( $expected === $got ) {
		echo "ok {$name}\n";
		return;
	}
	++$failed;
	echo "FAIL {$name} expected " . json_encode( $expected ) . ' got ' . json_encode( $got ) . "\n";
}

/** The docket's text as pdftotext gives it, or null on a host without it. */
function poppler_text( string $pdf, bool $columns ): ?string {
	$pdftotext = lexbunker_program( 'pdftotext' );
	if ( ! $pdftotext ) {
		return null;
	}
	$out = array();
	exec( escapeshellarg( $pdftotext ) . ( $columns ? ' -layout' : '' ) . ' -enc UTF-8 ' . escapeshellarg( $pdf ) . ' - 2>/dev/null', $out, $status );
	return $status ? null : implode( "\n", $out );
}

/** The docket's text as the bundled PHP parser gives it, a form feed after each page. */
function parser_text( string $pdf ): string {
	$text = '';
	foreach ( ( new Smalot\PdfParser\Parser() )->parseFile( $pdf )->getPages() as $page ) {
		$text .= $page->getText() . "\f";
	}
	return $text;
}

const NUMBERS = array( 1, 2, 3, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20 );

/** Title and filed date by entry: one on two lines, text events on three, the last before a page ends and the first after, a date on the number line, an order on four lines. */
const ENTRIES = array(
	1  => array( 'Chapter 7 Voluntary Petition(Individual). Filing Fee Due: $338.00. Filed by Jane Q. Roe (Flag set: CounDue) (Doe, Alex)', '2024-05-01' ),
	2  => array( 'Prior Case Filings. CASE NO: 11-20001 filed by Debtor Jane Q. Roe, Chapter 7, filed in this district on 01/02/2011; Disposition: Discharged. (TEXT ONLY EVENT) (Clerk, R.)', '2024-05-02' ),
	7  => array( 'Motion to Avoid Judicial Lien on Residence Under 11 U.S.C. Section 522(f). Filed on behalf of Debtor Jane Q. Roe (Clerk, R.)', '2024-07-15' ),
	8  => array( 'Amended Motion. (related doc(s): 7 Generic Motion) Filed on behalf of Debtor Jane Q. Roe (Clerk, R.)', '2024-07-16' ),
	9  => array( 'Deficiency Notice. (re: related document(s)8 Amended Motion filed by Debtor Jane Q. Roe). (JQP)', '2024-07-17' ),
	10 => array( 'Objection to motion to avoid lien and request for costs (related document 7 Generic Motion, 8 Amended Motion). Filed on behalf of Notice of Appearance Creditor Riverside Savings Bank, N.A. f/k/a Riverside Bank N.A. (Okafor, Lena)', '2024-08-01' ),
	12 => array( 'Order Denying Motion to Avoid Judicial Lien on Residence Under 11 U.S.C. Section 522(f). (RE: related doc(s) 7 Generic Motion, 8 Amended Motion). Signed on 8/6/2024. NOTICE OF ENTRY. (Clerk, R.)', '2024-08-06' ),
	16 => array( "Trustee's Notice of Continued Meeting of Creditors. (TEXT ONLY EVENT) 341(a) meeting to be held on 9/24/2024 at 11:30 AM via Zoom. Meeting ID 100 200 3000, Passcode 12, Phone 1 (555) 555-0100. Debtor absent. (Brennan, Marcus)", '2024-09-04' ),
	20 => array( 'Consent to substitute attorney. Filed on behalf of Debtor Jane Q. Roe. Filed by Attorney (Doe, Alex)', '2024-10-15' ),
);

const RELATED = array(
	6  => array( 5 ),
	10 => array( 7, 8 ),
	12 => array( 7, 8 ),
);

$shapes = array(
	'columns' => poppler_text( $pdf, true ),
	'plain'   => poppler_text( $pdf, false ),
	'parser'  => parser_text( $pdf ),
);
$read   = array();
foreach ( $shapes as $shape => $text ) {
	if ( null === $text ) {
		echo "skip {$shape}: no pdftotext on this host\n";
		continue;
	}
	$entries        = lexbunker_read_pacer_docket( $text );
	$read[ $shape ] = $entries;
	check( "{$shape}: is a docket sheet", true, lexbunker_is_pacer_docket( $text ) );
	check( "{$shape}: entry numbers", NUMBERS, array_keys( $entries ) );
	foreach ( ENTRIES as $number => $said ) {
		check( "{$shape}: ECF {$number} title", $said[0], $entries[ $number ]['title'] ?? null );
		check( "{$shape}: ECF {$number} filed", $said[1], $entries[ $number ]['filed'] ?? null );
	}
	check( "{$shape}: ECF 13 entered the day after it was filed", array( '2024-08-08', '2024-08-09' ), array( $entries[13]['filed'] ?? null, $entries[13]['entered'] ?? null ) );
	foreach ( RELATED as $number => $related ) {
		check( "{$shape}: ECF {$number} related", $related, $entries[ $number ]['related'] ?? null );
	}
}
foreach ( array_slice( array_keys( $read ), 1 ) as $shape ) {
	$first = (string) array_key_first( $read );
	check( "{$shape} agrees with {$first} on every field", $read[ $first ], $read[ $shape ] );
}

// An entry whose text runs from one page onto the next, in columns and a cell to a line.
$crossing = array(
	'columns' => <<<'TEXT'
	2/1/24, 9:00 AM                                   EXNB-ECF Example Database
	                 Bankruptcy Petition #: 3-24-40125-XYZ
	    Filing Date          #                         Docket Text
	                         1                         Motion to Extend Time. Filed by
	    01/05/2024           (2 pgs)                   Trustee (Brennan, Marcus) (Entered: 01/05/2024)
	                         2                         Order Granting Motion to Extend Time (RE:
	https://ecf.exnb.uscourts.example/cgi-bin/DktRpt.pl?1                              1/2
	2/1/24, 9:00 AM                                   EXNB-ECF Example Database
	    Filing Date          #                         Docket Text
	                         (1 pg)                    related doc(s) 1 Motion to Extend Time). Signed
	    01/09/2024                                     on 1/9/2024. (Clerk, R.) (Entered: 01/09/2024)
	TEXT,
	'plain'   => <<<'TEXT'
	2/1/24, 9:00 AM
	EXNB-ECF Example Database
	Bankruptcy Petition #: 3-24-40125-XYZ
	Filing Date
	#
	Docket Text
	1
	Motion to Extend Time. Filed by
	(2 pgs)
	Trustee (Brennan, Marcus) (Entered: 01/05/2024)
	01/05/2024
	2
	Order Granting Motion to Extend Time (RE:
	https://ecf.exnb.uscourts.example/cgi-bin/DktRpt.pl?1
	1/2
	2/1/24, 9:00 AM
	EXNB-ECF Example Database
	Filing Date
	#
	Docket Text
	(1 pg)
	related doc(s) 1 Motion to Extend Time). Signed
	01/09/2024
	on 1/9/2024. (Clerk, R.) (Entered: 01/09/2024)
	TEXT,
);
foreach ( $crossing as $shape => $text ) {
	$entries = lexbunker_read_pacer_docket( $text );
	check( "across a page, {$shape}: ECF 2 title", 'Order Granting Motion to Extend Time (RE: related doc(s) 1 Motion to Extend Time). Signed on 1/9/2024. (Clerk, R.)', $entries[2]['title'] ?? null );
	check( "across a page, {$shape}: ECF 2 filed", '2024-01-09', $entries[2]['filed'] ?? null );
	check( "across a page, {$shape}: ECF 2 is under the motion at ECF 1", 1, $entries[2]['motion'] ?? null );
}

exit( $failed ? 1 : 0 );
