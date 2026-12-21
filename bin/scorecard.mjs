#!/usr/bin/env node
/**
 * The scorecard: is the plugin usable, check by check.
 *
 *   node bin/scorecard.mjs            # prints one line per check, writes .scorecard/scorecard.json
 *
 * It boots a throwaway WordPress (Playground) with this plugin and the
 * made-up cases, runs bin/scorecard.php inside it, then drives the file
 * explorer in a browser at a laptop's window size. That WordPress is slow
 * and answers one request at a time, so a check of speed counts what does
 * not depend on the host, requests made and rows in the page, not
 * milliseconds. The readers that run
 * programs on the host are checked apart, by bin/check-native.php, on a
 * machine that has them. The coding standard is measured by the phpcs
 * `composer install` puts in vendor/, when it is there. The release is
 * built by bin/release.mjs and activated in a second throwaway WordPress.
 * Nothing outside this folder and the system's temp folder is read or
 * written, with one exception that has to be asked for: the WordPress.org
 * Plugin Check runs in a WordPress of this machine's own, when
 * LEXBUNKER_NATIVE_WP names its folder and it has the Plugin Check plugin.
 *
 *   LEXBUNKER_NATIVE_WP=~/Sites/scratch node bin/scorecard.mjs
 *
 * The check is given the release's folder by its path, so nothing is copied
 * into that site; Plugin Check is switched on for the check and off again
 * if it was off.
 *
 * A run takes about a quarter of an hour, most of it on screen. One or more
 * of its four parts can be run alone:
 *
 *   node bin/scorecard.mjs --only=host,release
 *
 *   host        the host's own readers and the coding standard; no WordPress
 *   release     the release built, activated and given to Plugin Check
 *   wordpress   bin/scorecard.php inside the throwaway WordPress
 *   screen      the browser, the two accessibility scripts and feel.json;
 *               it runs wordpress first, which leaves what the browser drives
 *
 * The checks on screen follow one another in one page, each from where the
 * last left it, so no one of them runs alone. A run of parts prints its
 * checks and leaves .scorecard/scorecard.json and the card as the last whole
 * run wrote them.
 *
 * A failing check's sentence says what is missing; the next round of work
 * takes the first one.
 */
import { spawn, execFileSync, spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';
import { PACER_ATTACHMENT, writePacerPaper } from './lib/generated-case.mjs';
import { check as contrastCheck, PART_CONTRAST, TEXT_CONTRAST } from './contrast.mjs';
import { blankPdf, cutShortPdf, textPdf } from './lib/pdf.mjs';
import { chromePath } from './lib/playground-browser.mjs';
import { requirePlaygroundNode, startWordPress } from './lib/wordpress.mjs';
import { buildRelease, SLUG } from './release.mjs';

// Before the checks that come ahead of WordPress, so an old Node is told at once and not after they have run.
requirePlaygroundNode();

/** The parts a run can be narrowed to with --only. */
const PARTS = [ 'host', 'release', 'wordpress', 'screen' ];
/** The parts asked for, or null for all of them. Anything else on the command line stops the run, so a misspelt part is never a run of nothing. */
const only = ( () => {
	const asked = process.argv.slice( 2 );
	if ( ! asked.length ) {
		return null;
	}
	const named = 1 === asked.length && asked[ 0 ].startsWith( '--only=' ) ? asked[ 0 ].slice( '--only='.length ).split( ',' ) : [];
	if ( ! named.length || named.some( ( part ) => ! PARTS.includes( part ) ) ) {
		console.error( `Usage: node bin/scorecard.mjs [--only=<part>[,<part>]], where a part is one of ${ PARTS.join( ', ' ) }.` );
		process.exit( 2 );
	}
	// The browser drives what the checks inside WordPress leave.
	return PARTS.filter( ( part ) => named.includes( part ) || ( 'wordpress' === part && named.includes( 'screen' ) ) );
} )();
/** Whether this run has a part in it. */
const runs = ( part ) => ! only || only.includes( part );

const here = dirname( fileURLToPath( import.meta.url ) );
const plugin = resolve( here, '..' );
const out = resolve( plugin, '.scorecard' );
const port = process.env.SCORECARD_PORT || '9471';
const site = `http://127.0.0.1:${ port }`;

/** The name the application password goes by, and the names earlier releases gave it (PASSWORD_NAME and PASSWORD_NAMES_BEFORE in assets/connect.js). */
const PASSWORD_NAME = 'Agent (LexBunker)';
const PASSWORD_NAMES_BEFORE = [ 'Assistant (LexBunker)', 'Claude (LexBunker)' ];
/** The tools an agent is given, by name, sorted; each only reads (the annotation is checked by the release's own asks). */
const TOOL_NAMES = [ 'case-status', 'cite', 'document', 'email-coverage', 'email-thread', 'emails', 'search', 'timeline' ].map( ( name ) => `lexbunker-${ name }` );
/** The user's window: the explorer must fit it without the page scrolling. */
const WINDOW = { width: 1000, height: 560 };
/** How long WordPress may take to boot and run its checks. */
const BOOT_MS = 6 * 60 * 1000;
/** Papers in the made-up large case (bin/scorecard.php makes it), and the most rows of it the list may keep in the page at once. */
const LARGE_PAPERS = 5000;
const MAX_ROW_NODES = 60;
/** How long the large case's list may take to arrive and draw. The host is slow and the machine busy, so this is only a ceiling against something pathological; what is measured is the rows in the page. */
const LARGE_CEILING_MS = 60 * 1000;
/** Arrow presses that walk the list past the rows it had in the page when the walk began. */
const KEY_WALK = 40;
/** Pages in the made-up long scan, which bin/scorecard.php reads with less time than they all take. */
const LONG_SCAN_PAGES = 12;
/** How long the page must have nothing asked and unanswered before a check counts what it asked, and how long a check waits for that. */
const QUIET_MS = 750;
const QUIET_WAIT_MS = 30 * 1000;
/** How many presses of Tab may pass through the browser's own PDF viewer, which lies between the list and the reader's line: its toolbar is 4 stops while the PDF is loading and 13 once it has loaded, in Chrome 158. */
const VIEWER_PRESSES = 24;
/** How long a check waits for the screen to reach a state it has been sent towards. */
const STEP_MS = 60 * 1000;
/** Milliseconds between two of the screen's asks for what an agent has read (ASK_MS in assets/reads.js), and the longest the mark may stay lit after an answer: the reading's own seconds, one ask and the end of a pass. */
const READS_ASK_MS = 3000;
const READS_DARK_MS = 20 * 1000;
/** The longest one of the accessibility scripts may run. */
const SCRIPT_MS = 5 * 60 * 1000;
/** How long the browser may take to start reading the scanned paper, and then to finish: OCR in a headless browser on a busy machine is slow. */
const OCR_START_MS = 60 * 1000;
const OCR_WAIT_MS = 4 * 60 * 1000;
/** The MCP protocol version an agent's app asks for today; a bridge that answers an older one is refused on its second request. */
const MCP_PROTOCOL = '2025-11-25';
/** How long the bridge an agent's app runs may take to answer everything asked of it: the first run downloads it. */
const BRIDGE_MS = 3 * 60 * 1000;
/** How long the npm registry may take to answer when asked whether this machine is online. */
const ONLINE_MS = 5000;
/** A query that turns application passwords off for one page load, in the throwaway WordPress only: the blueprint writes the few lines that listen for it. */
const PASSWORDS_OFF = 'scorecard-passwords=off';
/** Milliseconds between two lines of progress said aloud of one kind of work, as assets/speak.js keeps them apart. */
const PROGRESS_PAUSE_MS = 10000;
/** In a page's address, with a case's id: that case's papers are marked as read by an older reader before the page is made. */
const OLDER_READER = 'scorecard-older-reader';
/** The throwaway WordPress's administrator, as Playground makes one. */
const SIGN_IN = { user: 'admin', password: 'password' };
/** The programs bin/check-native.php needs on this machine. */
const NATIVE_PROGRAMS = [ 'php', 'pdftotext', 'pdftoppm', 'tesseract' ];

/** The phpcs Composer installs for development, with the WordPress standards beside it. */
const PHPCS = resolve( plugin, 'vendor/bin/phpcs' );
/** The port the second WordPress answers on, the one that has only the release in it. */
const RELEASE_PORT = process.env.SCORECARD_RELEASE_PORT || '9472';
/** Where that WordPress sees the folder its answer is written in, and the two files in it: the questions and the answer. */
const RELEASE_AT = '/release-out';
const RELEASE_ASKS = 'asks.php';
const RELEASE_SAID = 'said.json';
/** The folder of a WordPress on this machine that has the Plugin Check plugin, when the caller names one. */
const NATIVE_WP = process.env.LEXBUNKER_NATIVE_WP || '';
/** WP-CLI without PHP's own notices about WP-CLI's code, which would stand among the findings. */
const WP_ENV = { ...process.env, WP_CLI_PHP_ARGS: '-d error_reporting=0' };
/** Characters of a finding shown on the card. */
const FINDING_LENGTH = 220;

mkdirSync( out, { recursive: true } );
rmSync( resolve( out, 'wordpress.json' ), { force: true } );
const cases = mkdtempSync( resolve( tmpdir(), 'lexbunker-cases-' ) );
execFileSync( 'node', [ resolve( here, 'lib/generated-case.mjs' ), cases ], { stdio: 'ignore' } );
// More copies of the federal folder: two each read a paper at a time, one inside WordPress and one on screen, to be compared with the first read in one go; and two that bin/scorecard.php reads and then removes from the record, one by the function and one by the commands.
for ( const copy of [ 'steps', 'batched', 'forgotten', 'commands' ] ) {
	cpSync( resolve( cases, 'pacer' ), resolve( cases, copy ), { recursive: true } );
}
// The federal folder with the first attachment to its entry 15 beside the entry, for bin/scorecard.php to read under the docket sheet.
cpSync( resolve( cases, 'pacer' ), resolve( cases, 'attached' ), { recursive: true } );
writePacerPaper( resolve( cases, 'attached' ), PACER_ATTACHMENT );
// The New York folder once more, for bin/scorecard.php to touch a file of after a page of it is corrected.
cpSync( resolve( cases, 'nyscef' ), resolve( cases, 'touched' ), { recursive: true } );
// And again, for bin/scorecard.php to ask who may change the words on a page of it, what a correction changes, and whether the folder can be made a case twice. It gets a scan whose name gives no number, so that only the stamp OCR reads on it can number the paper.
cpSync( resolve( cases, 'nyscef' ), resolve( cases, 'hardened' ), { recursive: true } );
cpSync( resolve( here, 'lib/fixtures/scan.pdf' ), resolve( cases, 'hardened', 'Scanned order.pdf' ) );
// And once more, for bin/scorecard.php to add mail to, from the made-up Apple Mail store it writes (bin/lib/generated-mail.php).
cpSync( resolve( cases, 'nyscef' ), resolve( cases, 'mailed' ), { recursive: true } );
// And once more, for bin/scorecard.php to take files out of and put them back, and to close: it has a folder inside it, as a case's exhibits often are.
cpSync( resolve( cases, 'nyscef' ), resolve( cases, 'gone' ), { recursive: true } );
mkdirSync( resolve( cases, 'gone', 'Exhibits' ) );
writeFileSync( resolve( cases, 'gone', 'Exhibits', 'Exhibit A.pdf' ), textPdf( [ 'A letter between the parties, as Exhibit A.' ] ) );
// Two small folders of files that give trouble, each a case of its own since no court named its files: a download that was cut short, first in line before two letters, and a scan of many pages after a letter.
mkdirSync( resolve( cases, 'unopened' ) );
writeFileSync( resolve( cases, 'unopened', 'A download cut short.pdf' ), cutShortPdf() );
writeFileSync( resolve( cases, 'unopened', 'Letter.pdf' ), textPdf( [ 'A letter that arrived whole.' ] ) );
writeFileSync( resolve( cases, 'unopened', 'Second letter.pdf' ), textPdf( [ 'A second letter, which arrived whole too.' ] ) );
mkdirSync( resolve( cases, 'scanned' ) );
writeFileSync( resolve( cases, 'scanned', 'Letter.pdf' ), textPdf( [ 'A letter sent with the scan.' ] ) );
writeFileSync( resolve( cases, 'scanned', 'Long scan.pdf' ), blankPdf( LONG_SCAN_PAGES ) );
// The New York folder as NYSCEF names it when it writes the parties in capitals, where no name says by itself where the defendant ends.
mkdirSync( resolve( cases, 'capitals' ) );
for ( const name of readdirSync( resolve( cases, 'nyscef' ) ) ) {
	cpSync( resolve( cases, 'nyscef', name ), resolve( cases, 'capitals', name.replace( /^(\d+_[A-Z]?\d+_)(.+_v_[A-Za-z_]*[a-z])(_.+)$/, ( all, start, parties, rest ) => start + parties.toUpperCase().replace( '_V_', '_v_' ) + rest ) ) );
}

// What the browser reads a scanned page with, copied out of node_modules so the plugin serves it.
const vendor = resolve( plugin, 'assets/vendor' );
if ( existsSync( resolve( plugin, 'node_modules/tesseract.js' ) ) ) {
	execFileSync( 'node', [ resolve( here, 'vendor-assets.mjs' ) ], { stdio: 'ignore' } );
}

/** The host's own readers, checked outside WordPress: one row per line bin/check-native.php prints. */
function nativeChecks() {
	const group = 'Reading a case';
	const missing = NATIVE_PROGRAMS.filter( ( program ) => {
		try {
			execFileSync( 'which', [ program ], { stdio: 'ignore' } );
			return false;
		} catch ( e ) {
			return true;
		}
	} );
	if ( missing.length ) {
		return [ { id: 'native', group, name: 'With poppler and tesseract on the host, the import reads text, the Document List and a scan', status: 'todo', detail: `This machine has no ${ missing.join( ', ' ) }.` } ];
	}
	let printed;
	try {
		printed = execFileSync( 'php', [ resolve( here, 'check-native.php' ), cases ], { encoding: 'utf8' } );
	} catch ( e ) {
		// A failed check exits 1 and still prints its lines.
		printed = String( e.stdout || '' );
	}
	const rows = printed.split( '\n' ).filter( Boolean ).map( ( row ) => row.split( '\t' ) ).filter( ( row ) => row.length === 4 );
	return rows.length
		? rows.map( ( [ status, id, name, detail ] ) => ( { id, group, name, status, detail } ) )
		: [ { id: 'native', group, name: 'bin/check-native.php ran', status: 'fail', detail: 'It printed no checks.' } ];
}
/** The federal docket sheet's reader, on all three shapes a PDF's text arrives in: bin/check-pacer.php prints one line per assertion. */
function docketCheck() {
	const row = { id: 'native-docket', group: 'Reading a case', name: 'The federal docket sheet reads the same from every shape of its text' };
	try {
		execFileSync( 'php', [ resolve( here, 'check-pacer.php' ), resolve( cases, 'pacer/Docket Report.pdf' ) ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } );
		return { ...row, status: 'pass', detail: '' };
	} catch ( e ) {
		const failed = String( e.stdout || '' ).split( '\n' ).filter( ( line ) => line.startsWith( 'FAIL' ) );
		return { ...row, status: failed.length ? 'fail' : 'todo', detail: failed.length ? failed[ 0 ].slice( 0, 200 ) : 'This machine has no php to run it.' };
	}
}
const native = runs( 'host' ) ? [ ...nativeChecks(), docketCheck() ] : [];

/** Whether a program is on this machine's path. */
function has( program ) {
	try {
		execFileSync( 'which', [ program ], { stdio: 'ignore' } );
		return true;
	} catch ( e ) {
		return false;
	}
}

/** The WordPress coding standard, as phpcs.xml.dist sets it: no errors and no warnings. */
function phpcsCheck() {
	const row = { id: 'phpcs', group: 'Install', name: 'Passes the WordPress coding standard: no errors and no warnings under phpcs.xml.dist' };
	if ( ! has( 'php' ) || ! existsSync( PHPCS ) ) {
		return { ...row, status: 'todo', detail: has( 'php' ) ? 'phpcs is not installed: run composer install in this folder.' : 'This machine has no php to run phpcs.' };
	}
	const ran = spawnSync( 'php', [ PHPCS, '--standard=' + resolve( plugin, 'phpcs.xml.dist' ), '--report=json', '-q' ], { cwd: plugin, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 } );
	let report;
	try {
		report = JSON.parse( ran.stdout.slice( ran.stdout.indexOf( '{' ) ) );
	} catch ( e ) {
		return { ...row, status: 'fail', detail: 'phpcs gave no report: ' + ( ran.stderr || ran.stdout || '' ).trim().slice( 0, FINDING_LENGTH ) };
	}
	const { errors, warnings } = report.totals;
	if ( ! errors && ! warnings ) {
		return { ...row, status: 'pass', detail: '' };
	}
	const [ file, found ] = Object.entries( report.files ).find( ( [ , f ] ) => f.messages.length );
	const first = found.messages[ 0 ];
	return { ...row, status: 'fail', detail: `${ errors } errors and ${ warnings } warnings. The first: ${ file }:${ first.line } ${ first.message } (${ first.source })`.slice( 0, FINDING_LENGTH ) };
}

/** The release as bin/release.mjs builds it: whether it built, and whether it holds what it must and nothing it must not. */
function releaseCheck() {
	const row = { id: 'release', group: 'Install', name: 'The release builds, with every file that must ship and none that must not' };
	if ( ! has( 'composer' ) || ! existsSync( resolve( plugin, 'node_modules/tesseract.js' ) ) ) {
		return { row: { ...row, status: 'todo', detail: has( 'composer' ) ? 'The OCR engine is not in node_modules: run npm install.' : 'This machine has no composer to fetch what the release ships.' }, folder: '' };
	}
	try {
		const built = buildRelease();
		return built.faults.length
			? { row: { ...row, status: 'fail', detail: built.faults.join( ' ' ).slice( 0, FINDING_LENGTH ) }, folder: '' }
			: { row: { ...row, status: 'pass', detail: '' }, folder: built.folder };
	} catch ( e ) {
		return { row: { ...row, status: 'fail', detail: 'bin/release.mjs stopped: ' + String( e.message ).slice( 0, FINDING_LENGTH ) }, folder: '' };
	}
}

/**
 * The plugin in the release, activated in a WordPress of its own that has
 * nothing of the working tree: it must come up active with its table, its
 * five tools and its MCP server, which only the release's own vendor/ gives.
 */
async function releaseActivates( folder ) {
	const row = { id: 'release-active', group: 'Install', name: 'The plugin in the release activates on a stock WordPress, with its table and its eight tools' };
	if ( ! folder ) {
		return { ...row, status: 'todo', detail: 'There is no release to activate.' };
	}
	const scratch = mkdtempSync( resolve( tmpdir(), 'lexbunker-release-out-' ) );
	writeFileSync(
		resolve( scratch, RELEASE_ASKS ),
		`<?php
global $wpdb;
file_put_contents(
	'${ RELEASE_AT }/${ RELEASE_SAID }',
	wp_json_encode(
		array(
			'active' => is_plugin_active( '${ SLUG }/${ SLUG }.php' ),
			'bin'    => file_exists( WP_PLUGIN_DIR . '/${ SLUG }/bin' ),
			'table'  => $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', lexbunker_pages_table() ) ) === lexbunker_pages_table(),
			'tools'  => array_values( array_filter( lexbunker_tool_names(), 'wp_has_ability' ) ),
			'reads'  => array_values( array_filter( lexbunker_tool_names(), static fn ( $name ) => true === ( wp_get_ability( $name )?->get_meta()['annotations']['readonly'] ?? false ) ) ),
			'mcp'    => class_exists( 'WP\\MCP\\Core\\McpAdapter' ),
			'pdf'    => class_exists( 'Smalot\\PdfParser\\Parser' ),
			'ocr'    => '' !== lexbunker_ocr_vendor_url(),
		)
	)
);
`
	);
	const server = startWordPress( {
		plugin: folder,
		port: RELEASE_PORT,
		out: scratch,
		outAt: RELEASE_AT,
		steps: [ { step: 'wp-cli', command: `wp eval-file ${ RELEASE_AT }/${ RELEASE_ASKS }` } ],
	} );
	process.on( 'exit', server.stop );
	try {
		if ( ! ( await server.booted( BOOT_MS ) ) ) {
			return { ...row, status: 'fail', detail: 'WordPress did not come up with the release active: ' + server.log().trim().split( '\n' ).slice( -4 ).join( ' ' ).slice( 0, FINDING_LENGTH ) };
		}
		const said = JSON.parse( readFileSync( resolve( scratch, RELEASE_SAID ), 'utf8' ) );
		const wrong = [
			said.active || 'the plugin is not active',
			! said.bin || 'the working tree was mounted, not the release',
			said.table || 'the pages table was not made',
			said.tools.map( ( name ) => name.replace( '/', '-' ) ).sort().join( ', ' ) === TOOL_NAMES.join( ', ' ) || `The tools registered are ${ said.tools.join( ', ' ) }`,
			said.reads.length === said.tools.length || `Only ${ said.reads.join( ', ' ) } are marked read-only`,
			said.mcp || 'the MCP Adapter is not in vendor/',
			said.pdf || 'the PDF parser is not in vendor/',
			said.ocr || 'the OCR engine is not in assets/vendor/',
		].filter( ( fault ) => fault !== true );
		return { ...row, status: wrong.length ? 'fail' : 'pass', detail: wrong.join( '; ' ) };
	} catch ( e ) {
		return { ...row, status: 'fail', detail: 'The release answered nothing: ' + String( e.message ).slice( 0, FINDING_LENGTH ) };
	} finally {
		server.stop();
		rmSync( scratch, { recursive: true, force: true } );
	}
}

/**
 * The WordPress.org Plugin Check, run on the release in the WordPress the
 * caller named: no errors and no warnings. Plugin Check is given the
 * release's folder by its path, so that site's own plugins are not touched,
 * and is deactivated again when it was not active before.
 */
function pluginCheck( folder ) {
	const row = { id: 'plugin-check', group: 'Install', name: 'The release passes the WordPress.org Plugin Check: no errors and no warnings' };
	const wp = ( args ) => spawnSync( 'wp', args, { cwd: NATIVE_WP, env: WP_ENV, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 } );
	if ( ! folder ) {
		return { ...row, status: 'todo', detail: 'There is no release to check.' };
	}
	if ( ! NATIVE_WP ) {
		return { ...row, status: 'todo', detail: 'Plugin Check does not run in the throwaway WordPress. Name a WordPress on this machine that has the Plugin Check plugin: LEXBUNKER_NATIVE_WP=<its folder>.' };
	}
	if ( ! has( 'wp' ) || ! existsSync( resolve( NATIVE_WP, 'wp-load.php' ) ) || wp( [ 'plugin', 'is-installed', 'plugin-check' ] ).status !== 0 ) {
		return { ...row, status: 'todo', detail: `${ NATIVE_WP } is not a WordPress that WP-CLI can run with the Plugin Check plugin installed.` };
	}
	const wasActive = wp( [ 'plugin', 'is-active', 'plugin-check' ] ).status === 0;
	if ( ! wasActive ) {
		wp( [ 'plugin', 'activate', 'plugin-check' ] );
	}
	const ran = wp( [ 'plugin', 'check', folder, '--format=json' ] );
	if ( ! wasActive ) {
		wp( [ 'plugin', 'deactivate', 'plugin-check' ] );
	}
	// Plugin Check prints a line naming a file, then that file's findings as JSON; with none it says so in a sentence.
	const findings = [];
	let file = '';
	for ( const line of ran.stdout.split( '\n' ) ) {
		if ( line.startsWith( 'FILE: ' ) ) {
			file = line.slice( 'FILE: '.length ).trim().replace( folder + '/', '' );
		} else if ( line.startsWith( '[' ) ) {
			try {
				findings.push( ...JSON.parse( line ).map( ( finding ) => ( { file, ...finding } ) ) );
			} catch ( e ) {}
		}
	}
	if ( ! findings.length ) {
		return ran.status === 0 && /Checks complete/.test( ran.stdout )
			? { ...row, status: 'pass', detail: '' }
			: { ...row, status: 'fail', detail: 'Plugin Check did not finish: ' + ( ran.stderr || ran.stdout ).trim().split( '\n' ).slice( -2 ).join( ' ' ).slice( 0, FINDING_LENGTH ) };
	}
	const errors = findings.filter( ( finding ) => finding.type === 'ERROR' ).length;
	const first = findings.find( ( finding ) => finding.type === 'ERROR' ) || findings[ 0 ];
	return { ...row, status: 'fail', detail: `${ errors } errors and ${ findings.length - errors } warnings. The first: ${ first.file }:${ first.line } ${ first.code }, ${ first.message }`.slice( 0, FINDING_LENGTH ) };
}

const standard = runs( 'host' ) ? phpcsCheck() : null;
const release = runs( 'release' ) ? releaseCheck() : null;
const pluginChecked = release && pluginCheck( release.folder );
// The release's WordPress boots beside the main one and is asked for at the end.
const releaseActive = release && releaseActivates( release.folder );

// No WordPress boots for a run of parts that ask nothing of one.
const wordpress = runs( 'wordpress' ) && startWordPress( {
	plugin,
	port,
	out,
	outAt: '/scorecard',
	mounts: [ `${ cases }:/cases` ],
	steps: [
		{ step: 'wp-cli', command: 'wp eval-file wp-content/plugins/lexbunker/bin/scorecard.php' },
		// The checks inside WordPress see the site as it boots: on plain http and not marked local, so without application passwords. The browser's checks need them.
		{ step: 'defineWpConfigConsts', consts: { WP_ENVIRONMENT_TYPE: 'local' } },
		{ step: 'mkdir', path: '/wordpress/wp-content/mu-plugins' },
		{
			step: 'writeFile',
			path: '/wordpress/wp-content/mu-plugins/scorecard-passwords-off.php',
			data: `<?php add_filter( 'wp_is_application_passwords_available', static fn ( $available ) => isset( $_GET['${ PASSWORDS_OFF.split( '=' )[ 0 ] }'] ) ? false : $available );`,
		},
		// One request reads one paper of a folder here, so a check can stand between two of them.
		{
			step: 'writeFile',
			path: '/wordpress/wp-content/mu-plugins/scorecard-import-box.php',
			data: `<?php add_filter( 'lexbunker_import_box', static fn () => 0 );`,
		},
		// A page asked for with this in its address has every paper of the case it names marked as read by an older reader, as an update leaves them: once the plugin has registered what a paper is, which it does after these lines are read.
		{
			step: 'writeFile',
			path: '/wordpress/wp-content/mu-plugins/scorecard-older-reader.php',
			data: `<?php add_action( 'wp_loaded', static function () { foreach ( isset( $_GET['${ OLDER_READER }'] ) ? lexbunker_paper_ids( (int) $_GET['${ OLDER_READER }'] ) : array() as $id ) { update_post_meta( $id, '_lexbunker_reader', 'older' ); } } );`,
		},
		// Mail is looked for in the made-up store bin/scorecard.php wrote, never on this machine, and its days are told on one clock wherever the checks run.
		{
			step: 'writeFile',
			path: '/wordpress/wp-content/mu-plugins/scorecard-mail-store.php',
			data: `<?php add_filter( 'lexbunker_mail_store', static fn () => WP_CONTENT_DIR . '/scorecard-mail' ); add_filter( 'lexbunker_mail_zone', static fn () => new DateTimeZone( 'America/New_York' ) );`,
		},
		// The site's copies of a message stay on disk when the message is removed here. This WordPress answers with several PHP workers, and each remembers the files and folders it has seen: one deleted by another worker still looks present to it and can be neither made nor written again, so a message removed and added again failed whenever its two requests met different workers. A server's workers share one disk and do not do this. That the copies go with the message is checked in bin/scorecard.php, which one worker runs before these lines exist.
		{
			step: 'writeFile',
			path: '/wordpress/wp-content/mu-plugins/scorecard-mail-copies-stay.php',
			data: `<?php add_action( 'plugins_loaded', static function () { remove_action( 'before_delete_post', 'lexbunker_forget_mail_files' ); } );`,
		},
	],
} );
const log = () => wordpress.log();
const stop = () => {
	if ( wordpress ) {
		wordpress.stop();
	}
	rmSync( cases, { recursive: true, force: true } );
	if ( wordpress ) {
		writeFileSync( resolve( out, 'server.log' ), log() );
	}
};
process.on( 'exit', stop );
process.on( 'SIGINT', () => process.exit( 130 ) );

const booted = () => wordpress.booted( BOOT_MS );

/** The card as a page to keep open: it reloads itself, so a new round shows without a click. */
function cardPage( { when, commit, passed, checks } ) {
	const safe = ( text ) => String( text ).replace( /[&<>"]/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' } )[ c ] );
	const mark = { pass: '✓', fail: '✕', todo: '·' };
	const next = checks.find( ( c ) => c.status === 'fail' );
	const groups = [ ...new Set( checks.map( ( c ) => c.group ) ) ];
	const group = ( title ) => {
		const rows = checks.filter( ( c ) => c.group === title );
		return `<section><h2>${ safe( title ) } <span>${ rows.filter( ( c ) => c.status === 'pass' ).length } of ${ rows.length }</span></h2>${ rows
			.map( ( c ) => `<div class="row ${ c.status }"><b>${ mark[ c.status ] }</b><div><p>${ safe( c.name ) }</p>${ c.detail ? `<small>${ safe( c.detail ) }</small>` : '' }</div></div>` )
			.join( '' ) }</section>`;
	};
	return `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="refresh" content="20">
<title>LexBunker scorecard</title>
<style>
:root { --ink: #1d2327; --quiet: #646970; --line: #dcdcde; --page: #f6f7f7; --card: #fff; --pass: #1a7f37; --fail: #b32d2e; --gap: 16px; }
@media (prefers-color-scheme: dark) { :root { --ink: #e6e6e6; --quiet: #a7aaad; --line: #3c434a; --page: #101517; --card: #1d2327; --pass: #57c26c; --fail: #f0787a; } }
body { margin: 0; padding: var(--gap); background: var(--page); color: var(--ink); font: 15px/1.45 -apple-system, "Segoe UI", sans-serif; }
main { max-width: 1100px; margin: auto; display: grid; gap: var(--gap); }
header { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--gap); }
h1 { margin: 0; font-size: 22px; } h1 span { font-variant-numeric: tabular-nums; }
h2 { margin: 0 0 8px; font-size: 15px; display: flex; justify-content: space-between; } h2 span, header small { color: var(--quiet); font-weight: 400; }
.next, section, img { background: var(--card); border: 1px solid var(--line); border-radius: 6px; }
.next, section { padding: var(--gap); } .next b { display: block; color: var(--quiet); font-weight: 400; }
.cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: var(--gap); align-items: start; }
.row { display: grid; grid-template-columns: 1.2em minmax(0, 1fr); gap: 8px; padding: 6px 0; border-top: 1px solid var(--line); }
.row p { margin: 0; } .row small { color: var(--quiet); overflow-wrap: anywhere; }
.pass b { color: var(--pass); } .fail b { color: var(--fail); } .todo b, .todo p { color: var(--quiet); }
img { display: block; width: 100%; height: auto; } figure { margin: 0; } figcaption { color: var(--quiet); padding-top: 4px; }
</style>
<main>
<header><h1>LexBunker <span>${ passed } of ${ checks.length }</span></h1><small>${ safe( when.toLocaleString() ) } · ${ safe( commit ) }</small></header>
${ next ? `<div class="next"><b>Next</b>${ safe( next.name ) }. ${ safe( next.detail ) }</div>` : '' }
<div class="cols">${ [ [ 'explorer', 'After a search' ], [ 'ocr', 'While scanned pages are read' ], [ 'words', 'Correcting what OCR read' ], [ 'add', 'Adding a case' ], [ 'connect', 'Connecting an agent' ], [ 'first-run', 'A first visit' ] ]
	.map( ( [ file, title ] ) => `<figure><img src="${ file }.png?${ when.getTime() }" alt="${ title }"><figcaption>${ title }</figcaption></figure>` )
	.join( '' ) }</div>
<div class="cols">${ groups.map( group ).join( '' ) }</div>
</main>`;
}

/**
 * Runs a server as an agent's app runs one from its configuration, as a
 * child process with the entry's command, arguments and environment, and
 * speaks MCP to it over stdio: `initialize`, then each `[ method, params ]`.
 * Answers with what each got, and with why it stopped early when it did.
 */
const overStdio = ( { command, args, env }, asks ) => new Promise( ( done ) => {
	const child = spawn( command, args, { env: { ...process.env, ...env }, stdio: [ 'pipe', 'pipe', 'pipe' ], detached: true } );
	const answers = [];
	const queue = [ ...asks ];
	let unread = '';
	let said = '';
	let id = 0;
	const finish = ( failed = '' ) => {
		clearTimeout( timer );
		// npx runs the bridge as its own child, so the whole group is stopped.
		try {
			process.kill( -child.pid );
		} catch ( e ) {}
		done( { answers, failed, said } );
	};
	const timer = setTimeout( () => finish( `It gave no answer within ${ BRIDGE_MS / 1000 } s.` ), BRIDGE_MS );
	const send = ( message ) => child.stdin.write( JSON.stringify( { jsonrpc: '2.0', ...message } ) + '\n' );
	child.stdout.on( 'data', ( chunk ) => {
		const lines = ( unread + chunk ).split( '\n' );
		unread = lines.pop();
		for ( const line of lines.filter( Boolean ) ) {
			let message;
			try {
				message = JSON.parse( line );
			} catch ( e ) {
				continue;
			}
			if ( message.id !== id ) {
				continue;
			}
			answers.push( message );
			if ( answers.length === 1 ) {
				send( { method: 'notifications/initialized' } );
			}
			const next = queue.shift();
			if ( ! next ) {
				return finish();
			}
			send( { id: ++id, method: next[ 0 ], params: next[ 1 ] } );
		}
	} );
	child.stderr.on( 'data', ( chunk ) => ( said += chunk ) );
	child.stdin.on( 'error', () => {} );
	child.on( 'error', ( e ) => finish( `It did not start: ${ e.message }` ) );
	child.on( 'exit', ( code ) => finish( `It stopped with ${ code } after ${ answers.length } answers.` ) );
	send( { id: ++id, method: 'initialize', params: { protocolVersion: MCP_PROTOCOL, capabilities: {}, clientInfo: { name: 'scorecard', version: '1' } } } );
} );

/** Whether npx can reach the registry it downloads the bridge from. */
const online = async () => {
	try {
		await fetch( 'https://registry.npmjs.org/', { method: 'HEAD', signal: AbortSignal.timeout( ONLINE_MS ) } );
		return true;
	} catch ( e ) {
		return false;
	}
};

const checks = [];
/** How long the browser took to read the scanned paper, when it did. */
let readMs = null;
const add = ( id, group, name, found ) =>
	checks.push( { id, group, name, status: found === true ? 'pass' : 'fail', detail: found === true ? '' : String( found ) } );

/** The checks on screen: one browser on one page, each check from where the last left it, then the two accessibility scripts. */
const onScreen = async () => {
	const browser = await puppeteer.launch( { executablePath: chromePath(), headless: 'new' } );
	let page;
	const explorer = async ( id, name, test, group = 'File explorer' ) => {
		try {
			add( id, group, name, await test() );
		} catch ( e ) {
			add( id, group, name, String( e.message || e ).slice( 0, 200 ) );
			// What the screen looked like when the check gave up.
			await page.screenshot( { path: resolve( out, `failed-${ id }.png` ) } ).catch( () => {} );
		}
	};
	try {
		page = await browser.newPage();
		// Why a run lost its page, said where the run's own output is read: the tab's process died, or the page went somewhere else.
		page.on( 'error', ( e ) => console.error( `[scorecard] the page's process died: ${ e.message }` ) );
		page.on( 'framenavigated', ( frame ) => frame === page.mainFrame() && console.error( `[scorecard] the page is at ${ frame.url() }` ) );
		browser.on( 'disconnected', () => console.error( '[scorecard] the browser went away' ) );
		await page.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
		const errors = [];
		page.on( 'pageerror', ( e ) => errors.push( String( e ).slice( 0, 120 ) ) );
		// Every address the page and its workers ask for, to show that reading a scan asks nothing of another site.
		const asked = [];
		// What came back, and whether the browser had it already, for the checks that count what a click costs.
		const answered = [];
		let unanswered = 0;
		page.on( 'request', ( request ) => {
			asked.push( request.url() );
			++unanswered;
		} );
		page.on( 'requestfinished', () => --unanswered );
		page.on( 'requestfailed', () => --unanswered );
		// Chrome's PDF viewer shows a file in a frame of its own, which is reported as a second request for the file, answered with no headers. It is the first one handed on, not something asked of the site, so it is not counted.
		// The screen also asks, every few seconds and of its own accord, what an agent has read (assets/reads.js). That is not asked by anything a check does, so it is not counted either.
		const ownAsk = ( url ) => /[/=]lexbunker\/v1\/reads(?:[?&]|$)/.test( decodeURIComponent( url ) );
		page.on( 'response', ( response ) => Object.keys( response.headers() ).length && ! ownAsk( response.url() ) && answered.push( { url: response.url().split( '#' )[ 0 ], status: response.status(), kept: response.fromCache() } ) );
		const pause = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
		/** Waits until the page has had nothing asked and unanswered for a while. */
		const quiet = async () => {
			const until = Date.now() + QUIET_WAIT_MS;
			let since = Date.now();
			while ( Date.now() - since < QUIET_MS && Date.now() < until ) {
				if ( unanswered > 0 ) {
					since = Date.now();
				}
				await pause( 50 );
			}
		};
		/** What the site, or the browser's kept copy of it, has answered since a place in `answered`, without the site's address. */
		const since = ( from ) => answered.slice( from ).filter( ( answer ) => answer.url.startsWith( site ) ).map( ( answer ) => decodeURIComponent( answer.url.slice( site.length ) ) );
		// The first visit, as on any WordPress: the front page sends a stranger to the sign-in page and back. Playground's automatic sign-in is left off: it answers a request that carries no cookie with a redirect, which a browser follows and the bridge an agent runs cannot.
		await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
		await page.type( '#user_login', SIGN_IN.user );
		await page.type( '#user_pass', SIGN_IN.password );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'domcontentloaded' } ), page.click( '#wp-submit' ) ] );
		const rows = () => page.$$eval( '.lexbunker-row', ( nodes ) => nodes.map( ( n ) => n.innerText.replace( /\s+/g, ' ' ) ) );
		// Chooses a case and waits for its list: the line under it counts `files`, and rows are drawn.
		const pick = async ( label, files ) => {
			await page.evaluate( ( wanted ) => {
				const select = document.querySelector( '.lexbunker-case' );
				document.querySelector( '.lexbunker-list' ).replaceChildren();
				select.value = [ ...select.options ].find( ( o ) => o.textContent.startsWith( wanted ) ).value;
				select.dispatchEvent( new Event( 'change' ) );
			}, label );
			await page.waitForFunction( ( n ) => document.querySelector( '.lexbunker-row' ) && document.querySelector( '.lexbunker-count' ).textContent.replace( /\D/g, '' ) === String( n ), {}, files );
		};

		/**
		 * Asks the MCP endpoint the way a client does: over HTTP, signed in, in one session.
		 * Answers with what `initialize` got, then what each `[ method, params ]` got.
		 */
		const mcp = ( asks ) => page.evaluate( async ( wanted, protocol ) => {
			const url = window.lexbunker.rest.replace( 'lexbunker/v1', 'lexbunker/mcp' );
			let session = '';
			const ask = async ( method, params ) => {
				const headers = { 'Content-Type': 'application/json', 'X-WP-Nonce': window.lexbunker.nonce };
				if ( session ) {
					headers[ 'Mcp-Session-Id' ] = session;
					headers[ 'MCP-Protocol-Version' ] = protocol;
				}
				const response = await fetch( url, { method: 'POST', headers, body: JSON.stringify( { jsonrpc: '2.0', id: 1, method, params } ) } );
				session = response.headers.get( 'Mcp-Session-Id' ) || session;
				return { status: response.status, body: await response.json() };
			};
			const answers = [ await ask( 'initialize', { protocolVersion: protocol, capabilities: {}, clientInfo: { name: 'scorecard', version: '1' } } ) ];
			for ( const [ method, params ] of wanted ) {
				answers.push( await ask( method, params ) );
			}
			return answers;
		}, asks, MCP_PROTOCOL );

		// The explorer opens on the New York case, whose paper 9 is a scan the import here could not read.
		try {
			add( 'scan', 'Reading a case', 'A scanned paper is read in the browser (OCR) with nothing asked of another site, and search finds its words', await ( async () => {
				if ( ! existsSync( resolve( vendor, 'tesseract/worker.min.js' ) ) ) {
					return 'The OCR engine is not in assets/vendor/. Run npm install, then node bin/vendor-assets.mjs.';
				}
				const unread = () => page.$$eval( '.lexbunker-row', ( nodes ) => nodes.filter( ( n ) => n.querySelector( '.is-unread' ) ).map( ( n ) => n.querySelector( '.lexbunker-no' ).textContent ) );
				const line = () => page.$eval( '.lexbunker-reading', ( n ) => n.textContent );
				try {
					await page.waitForFunction( () => document.querySelector( '.lexbunker-reading' ).textContent, { timeout: OCR_START_MS } );
				} catch ( e ) {
					return `The explorer never said it was reading. The list shows paper ${ ( await unread() ).join( ', ' ) || 'none' } as not read.`;
				}
				const start = Date.now();
				const said = await line();
				const flag = await page.$eval( '.lexbunker-flag.is-unread', ( n ) => n.textContent ).catch( () => '' );
				await page.screenshot( { path: resolve( out, 'ocr.png' ) } );
				try {
					await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent && ! document.querySelector( '.lexbunker-flag.is-unread' ), { timeout: OCR_WAIT_MS } );
				} catch ( e ) {
					return `After ${ OCR_WAIT_MS / 1000 } s the line reads "${ await line() }" and paper ${ ( await unread() ).join( ', ' ) || 'none' } is still not read.`;
				}
				readMs = Date.now() - start;
				if ( ! /^Reading scanned pages, 1 of 1$/.test( said ) || flag !== 'reading' ) {
					return `While reading, the line read "${ said }" and the paper's flag "${ flag }".`;
				}
				const record = await page.evaluate( async () => {
					const { rest, nonce } = window.lexbunker;
					const ask = async ( query ) => ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }${ query }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
					const papers = ( await ask( '' ) ).papers;
					const nine = papers.find( ( paper ) => paper.number === 9 );
					const found = await ask( '&q=' + encodeURIComponent( 'order of the court' ) );
					// Paper 5 has a text layer: the site must refuse to put OCR's words over it.
					const five = papers.find( ( paper ) => paper.number === 5 );
					const over = await fetch( `${ rest }/papers/${ five.id }/pages/1`, { method: 'POST', headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { words: 'quokka' } ) } );
					const kept = await ask( '&q=quokka' );
					return { unread: nine.unread, filed: nine.filed, cites: found.passages.map( ( hit ) => hit.cite ), over: over.status, kept: kept.passages.length };
				} );
				if ( record.over !== 409 || record.kept !== 0 ) {
					return `Words sent for a page that has its own text were answered ${ record.over } and are now on ${ record.kept } pages; they should be refused.`;
				}
				if ( record.unread !== 0 || record.filed !== '2024-07-01' ) {
					return `After reading, the record has paper 9 with ${ record.unread } unread and filed "${ record.filed }".`;
				}
				if ( ! record.cites.includes( 'NYSCEF Doc. No. 9 at 1' ) ) {
					return `A search for the scan's words found ${ record.cites.join( ', ' ) || 'nothing' }, not NYSCEF Doc. No. 9 at 1.`;
				}
				// The language data is asked for by the worker, so seeing it shows the workers' requests are in the list.
				if ( ! asked.some( ( url ) => url.includes( 'eng.traineddata' ) ) ) {
					return 'The page was read, but the worker\'s requests could not be watched, so where they went is not known.';
				}
				const outside = asked.filter( ( url ) => /^https?:/.test( url ) && new URL( url ).origin !== site );
				return outside.length ? `Asked of another site: ${ outside.slice( 0, 3 ).join( ', ' ) }` : true;
			} )() );
		} catch ( e ) {
			add( 'scan', 'Reading a case', 'A scanned paper is read in the browser (OCR) with nothing asked of another site, and search finds its words', String( e.message || e ).slice( 0, 200 ) );
			await page.screenshot( { path: resolve( out, 'failed-scan.png' ) } ).catch( () => {} );
		}
		await pick( 'Jane Q Roe', 11 );

		// The MCP endpoint, asked the way a client asks: over HTTP, signed in.
		try {
			add( 'mcp-server', 'MCP tools', 'The MCP endpoint lists the eight read-only tools and answers a call', await ( async () => {
				const [ hello, listed, called ] = await mcp( [
					[ 'tools/list', {} ],
					[ 'tools/call', { name: 'lexbunker-case-status', arguments: { case: 'Jane Q Roe v. John Q Public' } } ],
				] );
				if ( hello.status !== 200 ) {
					return `initialize answered ${ hello.status }: ${ JSON.stringify( hello.body ).slice( 0, 160 ) }`;
				}
				const names = ( listed.body.result?.tools || [] ).map( ( tool ) => tool.name ).sort().join( ', ' );
				if ( names !== TOOL_NAMES.join( ', ' ) ) {
					return `tools/list gave ${ names || JSON.stringify( listed.body ).slice( 0, 160 ) }.`;
				}
				const writes = ( listed.body.result.tools ).filter( ( tool ) => tool.annotations?.readOnlyHint !== true ).map( ( tool ) => tool.name );
				if ( writes.length ) {
					return `tools/list does not mark ${ writes.join( ', ' ) } read-only: ${ JSON.stringify( listed.body.result.tools[ 0 ].annotations ) }.`;
				}
				const said = JSON.stringify( called.body.result?.content || '' );
				return ! called.body.result?.isError && said.includes( 'Jane Q Roe' ) ? true : `tools/call gave ${ JSON.stringify( called.body ).slice( 0, 200 ) }`;
			} )() );
		} catch ( e ) {
			add( 'mcp-server', 'MCP tools', 'The MCP endpoint lists the eight read-only tools and answers a call', String( e.message || e ).slice( 0, 200 ) );
		}

		/* ---- Connecting an agent: the dialog, then what it made, used as the agent's app would use it ---- */

		const connecting = ( id, name, test ) => explorer( id, name, test, 'MCP tools' );
		const dialog = '.lexbunker-connect';
		// Where everything behind and inside the dialog sits, to show that nothing moved.
		const places = ( selectors ) => page.evaluate( ( wanted ) => wanted.map( ( selector ) => {
			const { x, y, width, height } = document.querySelector( selector ).getBoundingClientRect();
			return [ selector, x, y, width, height ].join( ' ' );
		} ).join( '; ' ), selectors );
		const behind = [ '.lexbunker-bar', '.lexbunker-browse', '.lexbunker-read' ];
		const inside = [ dialog, `${ dialog } h2`, `${ dialog } .lexbunker-settings`, `${ dialog } .lexbunker-dialog-row .lexbunker-button` ];
		const openConnect = async ( on ) => {
			await on.click( '.lexbunker-more' );
			await on.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent === 'Connect an agent…' ).click() );
			await on.waitForSelector( `${ dialog }[open]` );
		};
		const passwords = () => page.evaluate( async () => ( await ( await fetch( window.lexbunker.connect.passwords, { headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) ).json() ).map( ( one ) => one.name ) );
		/** The block the dialog showed, and the one server in it. */
		let block = '';
		let entry = null;

		await connecting( 'connect-opens', `"Connect an agent…" makes the settings on one press, fits a ${ WINDOW.width }×${ WINDOW.height } window and moves nothing`, async () => {
			const before = await places( behind );
			await openConnect( page );
			const opened = await places( inside );
			const buttons = await page.$$eval( `${ dialog } button`, ( nodes ) => nodes.filter( ( b ) => b.offsetParent && getComputedStyle( b ).visibility === 'visible' ).map( ( b ) => b.textContent ) );
			if ( buttons.join( ', ' ) !== 'Make the settings for your agent, Close' ) {
				return `Before anything is pressed the dialog offers: ${ buttons.join( ', ' ) }.`;
			}
			await page.click( `${ dialog } .lexbunker-settings .is-primary` );
			try {
				await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-settings-box` ).value, { timeout: 15000 }, dialog );
			} catch ( e ) {
				return `Pressing the button showed no settings. The dialog says "${ await page.$eval( `${ dialog } .lexbunker-said`, ( n ) => n.textContent ) }". ${ errors[ 0 ] || '' }`;
			}
			await page.screenshot( { path: resolve( out, 'connect.png' ) } );
			block = await page.$eval( `${ dialog } .lexbunker-settings-box`, ( box ) => box.value );
			const now = await page.evaluate( ( selector ) => {
				const doc = document.scrollingElement;
				const box = document.querySelector( `${ selector } .lexbunker-settings-box` );
				const frame = document.querySelector( selector ).getBoundingClientRect();
				return {
					over: Math.max( doc.scrollWidth - window.innerWidth, doc.scrollHeight - window.innerHeight ),
					within: frame.left >= 0 && frame.top >= 0 && frame.right <= window.innerWidth && frame.bottom <= window.innerHeight,
					cut: Math.max( box.scrollWidth - box.clientWidth, box.scrollHeight - box.clientHeight ),
					words: document.querySelector( selector ).innerText,
				};
			}, dialog );
			if ( now.over > 0 || ! now.within ) {
				return `With the settings showing, the page overflows ${ Math.max( 0, now.over ) }px and the dialog ${ now.within ? 'is' : 'is not' } wholly in the window.`;
			}
			if ( now.cut > 0 ) {
				return `The settings do not fit their box: ${ now.cut }px of them must be scrolled to.`;
			}
			if ( ( await places( behind ) ) !== before || ( await places( inside ) ) !== opened ) {
				return `Something moved. Behind the dialog: ${ before } became ${ await places( behind ) }. Inside it: ${ opened } became ${ await places( inside ) }.`;
			}
			return /MCP settings file \(the mcpServers section\)/.test( now.words ) && /restart the agent/.test( now.words ) && /only this once/.test( now.words ) ? true : `The dialog does not say where the settings go, to restart, and that the password is shown once: "${ now.words.replace( /\s+/g, ' ' ).slice( -200 ) }"`;
		} );

		await connecting( 'connect-copies', '"Copy" puts the settings on the clipboard and says so in room kept for it', async () => {
			await browser.defaultBrowserContext().overridePermissions( site, [ 'clipboard-read', 'clipboard-write' ] );
			await page.bringToFront();
			const row = await places( [ `${ dialog } .lexbunker-dialog-row .lexbunker-button`, `${ dialog } .lexbunker-dialog-row .is-primary` ] );
			await page.click( `${ dialog } .lexbunker-dialog-row .is-primary` );
			await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-said` ).textContent === 'Copied', { timeout: 5000 }, dialog );
			const copied = await page.evaluate( () => navigator.clipboard.readText() );
			if ( ! block || copied !== block ) {
				return `The clipboard holds "${ copied.slice( 0, 80 ) }", not the settings shown.`;
			}
			return ( await places( [ `${ dialog } .lexbunker-dialog-row .lexbunker-button`, `${ dialog } .lexbunker-dialog-row .is-primary` ] ) ) === row ? true : '"Copied" moved the buttons beside it.';
		} );

		// The row that says an agent connects: the block's own command, with its own environment, asked what the agent's app asks.
		{
			const name = 'An agent connects with the settings the dialog makes: the bridge it names lists the eight read-only tools and answers for the case';
			let found;
			try {
				found = await ( async () => {
					const servers = Object.entries( JSON.parse( block ).mcpServers );
					if ( servers.length !== 1 || ! /^lexbunker-[a-z0-9-]+$/.test( servers[ 0 ][ 0 ] ) ) {
						return `The settings name ${ servers.map( ( [ key ] ) => key ).join( ', ' ) || 'no server' }.`;
					}
					entry = servers[ 0 ][ 1 ];
					const { answers, failed, said } = await overStdio( entry, [
						[ 'tools/list', {} ],
						[ 'tools/call', { name: 'lexbunker-case-status', arguments: { case: 'Jane Q Roe v. John Q Public' } } ],
					] );
					if ( failed ) {
						return `${ entry.command } ${ entry.args.join( ' ' ) }: ${ failed } ${ said.trim().split( '\n' ).slice( -3 ).join( ' ' ).slice( 0, 200 ) }`;
					}
					const [ hello, listed, called ] = answers;
					if ( ! hello.result ) {
						return `initialize gave ${ JSON.stringify( hello ).slice( 0, 200 ) }`;
					}
					// The server's own mark comes through the bridge, for a client that shows one.
					const icon = hello.result.serverInfo?.icons?.[ 0 ] || {};
					if ( ! String( icon.src ).startsWith( 'data:image/svg+xml;base64,' ) || icon.mimeType !== 'image/svg+xml' ) {
						return `initialize names the server ${ JSON.stringify( hello.result.serverInfo ).slice( 0, 200 ) }, with no icon of its own.`;
					}
					const names = ( listed.result?.tools || [] ).map( ( tool ) => tool.name ).sort().join( ', ' );
					if ( names !== TOOL_NAMES.join( ', ' ) ) {
						return `tools/list gave ${ names || JSON.stringify( listed ).slice( 0, 200 ) }.`;
					}
					const writes = listed.result.tools.filter( ( tool ) => tool.annotations?.readOnlyHint !== true ).map( ( tool ) => tool.name );
					if ( writes.length ) {
						return `tools/list does not mark ${ writes.join( ', ' ) } read-only.`;
					}
					const answer = JSON.stringify( called.result?.content || '' );
					return ! called.result?.isError && answer.includes( 'Jane Q Roe' ) ? true : `tools/call gave ${ JSON.stringify( called ).slice( 0, 200 ) }`;
				} )();
			} catch ( e ) {
				found = block ? String( e.message || e ).slice( 0, 200 ) : 'The dialog showed no settings to try.';
			}
			// Offline, npx cannot fetch the bridge: that is this machine's gap, not the plugin's.
			if ( found !== true && block && ! ( await online() ) ) {
				checks.push( { id: 'agent-connects', group: 'MCP tools', name, status: 'todo', detail: 'This machine is offline, so npx could not fetch the bridge.' } );
			} else {
				add( 'agent-connects', 'MCP tools', name, found );
			}
		}

		await connecting( 'connect-again', 'Closing forgets the settings, and making them again replaces the password, and any made under its earlier names, instead of adding one', async () => {
			await page.evaluate( ( selector ) => [ ...document.querySelectorAll( `${ selector } button` ) ].find( ( b ) => b.textContent === 'Close' ).click(), dialog );
			await openConnect( page );
			const kept = await page.$eval( `${ dialog } .lexbunker-settings-box`, ( box ) => box.value + ( box.offsetParent ? ' (showing)' : '' ) );
			if ( kept ) {
				return `Opened again, the dialog still holds "${ kept.slice( 0, 60 ) }".`;
			}
			// Passwords made by earlier releases, under the names they used, are replaced too: an upgrade leaves one password, not three.
			// One at a time: WordPress keeps a user's passwords in one field that each request reads and writes whole, so passwords made together undo one another.
			await page.evaluate( async ( names ) => {
				for ( const name of names ) {
					await fetch( window.lexbunker.connect.passwords, { method: 'POST', headers: { 'X-WP-Nonce': window.lexbunker.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { name } ) } );
				}
			}, PASSWORD_NAMES_BEFORE );
			const before = ( await passwords() ).sort().join( ', ' );
			if ( before !== [ PASSWORD_NAME, ...PASSWORD_NAMES_BEFORE ].sort().join( ', ' ) ) {
				// The dialog is closed before giving up, or it would cover every check after this one.
				await page.keyboard.press( 'Escape' );
				return `Before making the settings again, the user's application passwords are: ${ before || 'none' }.`;
			}
			await page.click( `${ dialog } .lexbunker-settings .is-primary` );
			await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-settings-box` ).value, { timeout: 15000 }, dialog );
			const second = await page.$eval( `${ dialog } .lexbunker-settings-box`, ( box ) => box.value );
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, dialog );
			const names = await passwords();
			return second !== block && names.join( ', ' ) === PASSWORD_NAME ? true : `The second settings ${ second === block ? 'repeat the first' : 'are new' }, and the user's application passwords are: ${ names.join( ', ' ) || 'none' }.`;
		} );

		await connecting( 'connect-blocked', 'Where application passwords are turned off, the dialog says so in place of the button', async () => {
			const off = await browser.newPage();
			try {
				await off.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
				await off.goto( `${ site }/?${ PASSWORDS_OFF }`, { waitUntil: 'domcontentloaded' } );
				await off.waitForSelector( '.lexbunker-row' );
				await openConnect( off );
				const seen = await off.evaluate( ( selector ) => {
					const frame = document.querySelector( selector );
					const { top, bottom } = frame.getBoundingClientRect();
					return {
						buttons: [ ...frame.querySelectorAll( 'button' ) ].filter( ( b ) => b.offsetParent && getComputedStyle( b ).visibility === 'visible' ).map( ( b ) => b.textContent ).join( ', ' ),
						words: frame.querySelector( '.lexbunker-settings' ).innerText,
						within: top >= 0 && bottom <= window.innerHeight,
					};
				}, dialog );
				return seen.buttons === 'Close' && seen.within && /application password/.test( seen.words ) && /turned off/.test( seen.words ) ? true : `The dialog offers "${ seen.buttons }" and says "${ seen.words.slice( 0, 160 ) }".`;
			} finally {
				await off.close();
			}
		} );

		await explorer( 'explorer-lists', "Lists a case's files in the court's order", async () => {
			const listed = await rows();
			if ( errors.length ) {
				return 'Script error: ' + errors[ 0 ];
			}
			if ( listed.length !== 11 ) {
				return `Expected 11 files, the screen lists ${ listed.length }.`;
			}
			return /^5 2024-05-20 DECISION \+ ORDER ON MOTION/.test( listed[ 4 ] ) ? true : `The fifth row reads "${ listed[ 4 ] }".`;
		} );

		await explorer( 'explorer-keys', 'The arrow keys walk the list without a click first', async () => {
			// As on a page just opened: the keyboard on nothing. The dialog that closed above left it on the More button, where the down arrow opens the menu.
			await page.evaluate( () => document.activeElement.blur() );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowUp' );
			const chosen = await page.$eval( '.lexbunker-row.is-chosen .lexbunker-no', ( n ) => n.textContent ).catch( () => 'none' );
			return chosen === '2' ? true : `Down three times and up once chose paper ${ chosen }, not 2.`;
		} );

		await explorer( 'explorer-fits', `Fits a ${ WINDOW.width }×${ WINDOW.height } window with no page scroll`, async () => {
			const over = await page.evaluate( () => {
				const doc = document.scrollingElement;
				// The element reaching furthest right, to name what to fix.
				let widest = null;
				for ( const node of document.querySelectorAll( '#lexbunker *' ) ) {
					if ( ! widest || node.getBoundingClientRect().right > widest.getBoundingClientRect().right ) {
						widest = node;
					}
				}
				return { x: doc.scrollWidth - window.innerWidth, y: doc.scrollHeight - window.innerHeight, widest: `${ widest.tagName.toLowerCase() }.${ widest.className }` };
			} );
			return over.x <= 0 && over.y <= 0 ? true : `The page overflows ${ Math.max( 0, over.x ) }px sideways (furthest right: ${ over.widest }) and ${ Math.max( 0, over.y ) }px down.`;
		} );

		await explorer( 'explorer-opens', 'Opens the PDF beside the list on one click', async () => {
			await page.click( '.lexbunker-row:nth-child(5)' );
			const src = await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src );
			if ( ! src.includes( '/file/' ) ) {
				return 'Choosing a row set no file in the reader.';
			}
			const type = await page.evaluate( async ( url ) => ( await fetch( url ) ).headers.get( 'content-type' ), src );
			return type === 'application/pdf' ? true : `The file came back as ${ type }.`;
		} );

		await explorer( 'explorer-searches', 'Search shows the passage and opens the PDF at its page', async () => {
			await page.type( '.lexbunker-search', 'temporary custody granted' );
			await page.waitForSelector( '.lexbunker-hit' );
			const hits = await rows();
			if ( ! hits.some( ( hit ) => hit.includes( 'NYSCEF Doc. No. 5 at 1' ) && hit.includes( 'ORDERED that the motion' ) ) ) {
				return `The hits read: ${ hits.join( ' | ' ).slice( 0, 160 ) }`;
			}
			await page.click( '.lexbunker-hit' );
			const src = await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src );
			return /#page=\d+/.test( src ) ? true : 'The reader was not sent to the page.';
		} );
		await page.screenshot( { path: resolve( out, 'explorer.png' ) } );

		await explorer( 'explorer-add', 'A case is added by opening its folder, with nothing typed', async () => {
			await page.click( '.lexbunker-more' );
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent.startsWith( 'Add a case' ) ).click() );
			const open = async ( name ) => {
				await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( n ) => n.textContent === wanted ), {}, name );
				await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( n ) => n.firstChild.textContent === wanted ).click(), name );
			};
			await page.waitForSelector( '.lexbunker-crumbs button' );
			await page.click( '.lexbunker-crumbs button' );
			await open( 'cases' );
			await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].some( ( n ) => n.textContent.includes( 'nyscef' ) && n.textContent.includes( '11 PDFs' ) ) );
			await page.screenshot( { path: resolve( out, 'add.png' ) } );
			await open( 'pacer' );
			await page.waitForFunction( () => /Add this folder · 8 PDFs/.test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ) );
			await page.click( '.lexbunker-dialog .is-primary' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelectorAll( '.lexbunker-row' ).length === 8 );
			return true;
		} );

		await explorer( 'explorer-saved', 'A federal folder saved as "Doc 34.pdf", added on screen and read, is named with the case number on its headers, lists each paper by its number and filed date, and cites it as a federal case; its scan the court stamped is read in the browser, and search finds what its picture says', async () => {
			await page.click( '.lexbunker-more' );
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent.startsWith( 'Add a case' ) ).click() );
			const open = async ( name ) => {
				await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( n ) => n.textContent === wanted ), {}, name );
				await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( n ) => n.firstChild.textContent === wanted ).click(), name );
			};
			await page.waitForSelector( '.lexbunker-crumbs button' );
			await page.click( '.lexbunker-crumbs button' );
			await open( 'cases' );
			await open( 'saved' );
			await page.waitForFunction( () => /Add this folder · 12 PDFs/.test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ) );
			await page.click( '.lexbunker-dialog .is-primary' );
			// The dialog closes on the list with the reading begun, so a list with nothing left to read is the folder read to its end: its papers, and then the two pages of the scan the court stamped, which wait for OCR.
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelectorAll( '.lexbunker-row' ).length === 12 && ! document.querySelector( '.lexbunker-reading' ).textContent && ! document.querySelector( '.lexbunker-row .lexbunker-flag' ), { timeout: OCR_WAIT_MS } );
			// Paper 12 is a scan whose only text is the court's header. Its first page's picture has words, which OCR read under the header; its second's has none, and is its header and no more.
			const scan = await page.evaluate( async () => {
				const { rest, nonce } = window.lexbunker;
				const ask = async ( query ) => ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }${ query }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
				const twelve = ( await ask( '' ) ).papers.find( ( paper ) => paper.number === 12 );
				const found = await ask( '&q=' + encodeURIComponent( 'order of the court' ) );
				return { unread: twelve.unread, ocr: twelve.ocr, filed: twelve.filed, cites: found.passages.map( ( hit ) => hit.cite ) };
			} );
			if ( scan.unread !== 0 || scan.ocr !== 1 || scan.filed !== '2031-03-10' || ! scan.cites.includes( 'ECF No. 12 at 1' ) ) {
				return `Read, the stamped scan has ${ scan.unread } pages unread and ${ scan.ocr } read by OCR, is filed "${ scan.filed }", and a search for its picture's words found ${ scan.cites.join( ', ' ) || 'nothing' }.`;
			}
			const read = await page.evaluate( () => ( {
				label: document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ]?.textContent,
				heading: document.querySelector( 'h1.lexbunker-hidden' ).textContent,
				numbers: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].map( ( n ) => n.textContent || '-' ).join( ' ' ),
				filed: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-filed' ) ].map( ( n ) => n.textContent || '-' ).join( ' ' ),
				tip: document.querySelector( '.lexbunker-tip' ).textContent,
			} ) );
			// No name in the folder states the case: its number is the one on its papers' headers.
			if ( read.label !== 'saved (3-31-40125-abc)' || read.heading !== read.label ) {
				return `Read, the case is named "${ read.label }" and the page's heading says "${ read.heading }".`;
			}
			if ( read.numbers !== '1 1-1 5 5-1 8-1 9 12 12-2 12-10 20 34 -' || read.filed !== '2031-03-03 2031-03-03 2031-03-04 2031-03-04 - - 2031-03-10 2031-03-10 2031-03-10 2031-03-17 2031-03-24 -' ) {
				return `Read, the papers are numbered ${ read.numbers } and filed ${ read.filed }.`;
			}
			// Only a federal case is told what its docket sheet would add.
			if ( ! read.tip.includes( 'docket sheet' ) ) {
				return `The line under the list says "${ read.tip }", not what a federal case's docket sheet would add.`;
			}
			// The paper saved under a name of the person's own, which only its header numbers.
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '20' ).click() );
			const opened = await page.$eval( '.lexbunker-opened', ( n ) => n.textContent );
			return opened === 'ECF No. 20 · Order on fees · 1 page' ? true : `With paper 20 chosen the reader's line reads "${ opened }".`;
		} );

		await explorer( 'explorer-attachment', 'An attachment is listed under its own number after the entry it is attached to, in a column wide enough for the number, opens as a paper of its own, and is found and cited by its number in the search box', async () => {
			// The saved federal case is open, read to its end by the check before this one.
			const seen = await page.evaluate( () => {
				const cells = [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ];
				const words = document.createRange();
				// A number wider than its column is drawn over the date beside it.
				const over = cells.filter( ( cell ) => {
					words.selectNodeContents( cell );
					return words.getBoundingClientRect().width > cell.getBoundingClientRect().width;
				} );
				return {
					numbers: cells.map( ( cell ) => cell.textContent || '-' ).join( ' ' ),
					over: over.map( ( cell ) => cell.textContent ).join( ', ' ),
					said: cells.find( ( cell ) => cell.textContent === '5-1' )?.parentNode.ariaLabel,
				};
			} );
			if ( seen.numbers !== '1 1-1 5 5-1 8-1 9 12 12-2 12-10 20 34 -' ) {
				return `The papers are listed as ${ seen.numbers }.`;
			}
			if ( seen.over ) {
				return `The column of numbers is too narrow for ${ seen.over }.`;
			}
			if ( ! /^Document 5-1, /.test( seen.said || '' ) ) {
				return `The row of 5-1 is said as "${ seen.said }".`;
			}
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '5-1' ).click() );
			const shown = await page.evaluate( async () => {
				const { rest, nonce } = window.lexbunker;
				const { papers } = await ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
				const file = decodeURIComponent( document.querySelector( '.lexbunker-viewer' ).src );
				// The paper whose file the reader holds, by the number the record gives it.
				return { opened: document.querySelector( '.lexbunker-opened' ).textContent, holds: papers.filter( ( paper ) => new RegExp( `/file/${ paper.id }(\\D|$)` ).test( file ) ).map( ( paper ) => paper.number ).join( ', ' ) };
			} );
			if ( shown.opened !== 'ECF No. 5-1 · Doc 5-1 · 1 page' || shown.holds !== '5-1' ) {
				return `With 5-1 chosen the reader's line reads "${ shown.opened }" and the reader holds the file of paper ${ shown.holds || 'none' }.`;
			}
			// Its number is on its page, in the court's header, so the search box finds it by the number.
			await page.$eval( '.lexbunker-search', ( input ) => {
				input.value = '5-1';
				input.dispatchEvent( new Event( 'input' ) );
			} );
			await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
			const found = await page.$$eval( '.lexbunker-hit .lexbunker-cite', ( nodes ) => nodes.map( ( n ) => n.textContent ).join( ', ' ) );
			await page.$eval( '.lexbunker-search', ( input ) => {
				input.value = '';
				input.dispatchEvent( new Event( 'input' ) );
			} );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) && document.querySelectorAll( '.lexbunker-row' ).length === 12, { timeout: STEP_MS } );
			return found === 'ECF No. 5-1 at 1' ? true : `A search for 5-1 cites ${ found || 'nothing' }.`;
		} );

		await explorer( 'explorer-first-run', 'A site with no case shows one line and one button', async () => {
			const fresh = await browser.newPage();
			await fresh.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
			await fresh.setRequestInterception( true );
			fresh.on( 'request', ( request ) =>
				/lexbunker\/v1\/cases/.test( decodeURIComponent( request.url() ) )
					? request.respond( { contentType: 'application/json', body: '[]' } )
					: request.continue()
			);
			await fresh.goto( `${ site }/`, { waitUntil: 'networkidle0' } );
			await fresh.screenshot( { path: resolve( out, 'first-run.png' ) } );
			const seen = await fresh.evaluate( () => ( {
				buttons: [ ...document.querySelectorAll( '#lexbunker button' ) ].filter( ( b ) => b.offsetParent ).length,
				bar: !! document.querySelector( '.lexbunker-bar' ).offsetParent,
			} ) );
			await fresh.close();
			return seen.buttons === 1 && ! seen.bar ? true : `It shows ${ seen.buttons } buttons${ seen.bar ? ' and the search bar' : '' }.`;
		} );

		/* ---- What a click costs, counted in requests and rows ---- */

		await page.$eval( '.lexbunker-search', ( input ) => {
			input.value = '';
			input.dispatchEvent( new Event( 'input' ) );
		} );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) );

		/** Where the reader's PDF comes from, without the page it is opened at. */
		const readerFile = () => page.$eval( '.lexbunker-viewer', ( frame ) => frame.src.split( '#' )[ 0 ] );
		const openedIs = ( number ) => page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-opened' ).textContent.includes( `NYSCEF Doc. No. ${ wanted } ·` ), { timeout: STEP_MS }, number );
		/** Paper 3's PDF, once it has been opened. */
		let third = '';

		await pick( 'Jane Q Roe', 11 );
		await quiet();

		await explorer( 'click-one-request', 'Choosing a paper asks the site for its PDF and nothing else', async () => {
			const from = answered.length;
			await page.click( '.lexbunker-row:nth-child(3)' );
			await openedIs( 3 );
			await quiet();
			third = ( await readerFile() ).slice( site.length );
			const made = since( from );
			return made.length === 1 && made[ 0 ] === decodeURIComponent( third ) ? true : `Choosing paper 3 made ${ made.length } requests: ${ made.join( ', ' ).slice( 0, 240 ) }`;
		} );

		await explorer( 'click-kept', 'Choosing the same paper a second time transfers nothing: the browser shows the copy it kept', async () => {
			await page.click( '.lexbunker-row:nth-child(4)' );
			await openedIs( 4 );
			await quiet();
			const from = answered.length;
			await page.click( '.lexbunker-row:nth-child(3)' );
			await openedIs( 3 );
			await quiet();
			if ( ! third || ( await readerFile() ).slice( site.length ) !== third ) {
				return 'The second choosing did not put paper 3 back in the reader.';
			}
			const others = since( from ).filter( ( url ) => url !== decodeURIComponent( third ) );
			const sent = answered.slice( from ).filter( ( answer ) => answer.url.startsWith( site ) && ! answer.kept && answer.status !== 304 );
			return ! others.length && ! sent.length ? true : `The second choosing was sent ${ sent.map( ( answer ) => `${ answer.status } ${ decodeURIComponent( answer.url.slice( site.length ) ) }` ).join( ', ' ) || 'nothing' } and also asked for ${ others.join( ', ' ) || 'nothing' }.`.slice( 0, 300 );
		} );

		await explorer( 'search-one-request', 'A search is one request, and clearing it asks for nothing', async () => {
			const from = answered.length;
			await page.$eval( '.lexbunker-search', ( input ) => {
				input.value = 'temporary custody';
				input.dispatchEvent( new Event( 'input' ) );
			} );
			await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
			await quiet();
			const made = since( from );
			if ( made.length !== 1 || ! /[?&]q=temporary custody/.test( made[ 0 ] ) ) {
				return `The search made ${ made.length } requests: ${ made.join( ', ' ).slice( 0, 240 ) }`;
			}
			const cleared = answered.length;
			await page.$eval( '.lexbunker-search', ( input ) => {
				input.value = '';
				input.dispatchEvent( new Event( 'input' ) );
			} );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) && document.querySelectorAll( '.lexbunker-row' ).length === 11, { timeout: STEP_MS } );
			await quiet();
			return since( cleared ).length ? `Clearing the search asked for ${ since( cleared ).join( ', ' ).slice( 0, 240 ) }` : true;
		} );

		await explorer( 'file-range', 'A PDF is served in the byte ranges a viewer asks for: 206 with those bytes, and 416 for bytes the file does not hold', async () => {
			const got = await page.evaluate( async ( url ) => {
				const ask = async ( range ) => {
					const response = await fetch( url, { cache: 'no-store', headers: range ? { Range: range } : {} } );
					return { status: response.status, range: response.headers.get( 'content-range' ), accepts: response.headers.get( 'accept-ranges' ), kept: response.headers.get( 'cache-control' ), tag: response.headers.get( 'etag' ), bytes: [ ...new Uint8Array( await response.arrayBuffer() ) ].join( ' ' ) };
				};
				const whole = await ask( '' );
				const all = whole.bytes.split( ' ' );
				const size = all.length;
				const unchanged = await fetch( url, { cache: 'no-store', headers: { 'If-None-Match': whole.tag } } );
				return { whole, size, all, middle: await ask( 'bytes=10-29' ), tail: await ask( 'bytes=-7' ), rest: await ask( `bytes=${ size - 5 }-` ), past: await ask( `bytes=${ size }-` ), unchanged: unchanged.status };
			}, site + third );
			const { whole, size, all } = got;
			if ( whole.status !== 200 || whole.accepts !== 'bytes' || ! /private/.test( whole.kept || '' ) || ! whole.tag || got.unchanged !== 304 ) {
				return `The whole file came back ${ whole.status } with Accept-Ranges "${ whole.accepts }", Cache-Control "${ whole.kept }" and ETag ${ whole.tag }; asked again with that ETag it came back ${ got.unchanged }.`;
			}
			const wrong = [
				[ 'bytes=10-29', got.middle, 10, 29 ],
				[ 'bytes=-7', got.tail, size - 7, size - 1 ],
				[ `bytes=${ size - 5 }-`, got.rest, size - 5, size - 1 ],
			].filter( ( [ , part, first, last ] ) => part.status !== 206 || part.range !== `bytes ${ first }-${ last }/${ size }` || part.bytes !== all.slice( first, last + 1 ).join( ' ' ) );
			if ( wrong.length ) {
				const [ asked1, part ] = wrong[ 0 ];
				return `"${ asked1 }" of a ${ size }-byte file came back ${ part.status } with Content-Range "${ part.range }" and ${ part.bytes ? part.bytes.split( ' ' ).length : 0 } bytes${ part.status === 206 ? ', not the bytes asked for' : '' }.`;
			}
			return got.past.status === 416 && got.past.range === `bytes */${ size }` ? true : `Bytes past the end came back ${ got.past.status } with Content-Range "${ got.past.range }".`;
		} );

		await explorer( 'explorer-large', `A case of ${ LARGE_PAPERS.toLocaleString( 'en-US' ) } papers keeps at most ${ MAX_ROW_NODES } rows in the page, and its last paper is reached by scrolling and by the arrow keys`, async () => {
			const start = Date.now();
			await pick( 'Large v. Case', LARGE_PAPERS );
			const took = Date.now() - start;
			// The rows in the page, the papers they are, the chosen one, and whether it is wholly in view.
			const look = () => page.evaluate( () => {
				const list = document.querySelector( '.lexbunker-list' ).getBoundingClientRect();
				const numbers = [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].map( ( n ) => Number( n.textContent ) );
				const chosen = document.querySelector( '.lexbunker-row.is-chosen' );
				const box = chosen?.getBoundingClientRect();
				return {
					rows: numbers.length,
					from: numbers[ 0 ],
					to: numbers[ numbers.length - 1 ],
					chosen: chosen ? Number( chosen.querySelector( '.lexbunker-no' ).textContent ) : 0,
					inView: !! box && box.top >= list.top - 1 && box.bottom <= list.bottom + 1,
				};
			} );
			const has = ( number ) => page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].some( ( n ) => n.textContent === String( wanted ) ), { timeout: STEP_MS }, number );
			const most = [];
			const seen = async () => {
				const now = await look();
				most.push( now.rows );
				return now;
			};

			const top = await seen();
			if ( top.from !== 1 || top.to >= LARGE_PAPERS ) {
				return `At the top the page holds papers ${ top.from } to ${ top.to }.`;
			}
			// By the arrow keys, from the first paper past every row that was in the page.
			await page.click( '.lexbunker-row' );
			for ( let press = 0; press < KEY_WALK; press++ ) {
				await page.keyboard.press( 'ArrowDown' );
			}
			const walked = await seen();
			if ( walked.chosen !== KEY_WALK + 1 || ! walked.inView ) {
				return `${ KEY_WALK } presses of the down arrow from paper 1 chose paper ${ walked.chosen }, ${ walked.inView ? 'in view' : 'out of view' }.`;
			}
			// By scrolling, to the end.
			await page.$eval( '.lexbunker-list', ( list ) => {
				list.scrollTop = list.scrollHeight;
			} );
			await has( LARGE_PAPERS );
			const end = await seen();
			const last = ( await page.$$( '.lexbunker-row' ) ).pop();
			await last.click();
			await page.keyboard.press( 'ArrowUp' );
			const up = await seen();
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowDown' );
			const down = await seen();
			if ( end.to !== LARGE_PAPERS || up.chosen !== LARGE_PAPERS - 1 || down.chosen !== LARGE_PAPERS || ! down.inView ) {
				return `Scrolled to the end the page holds papers ${ end.from } to ${ end.to }; the last row clicked, then up, chose paper ${ up.chosen }, and down twice chose ${ down.chosen }, ${ down.inView ? 'in view' : 'out of view' }.`;
			}
			if ( Math.max( ...most ) > MAX_ROW_NODES ) {
				return `The page held as many as ${ Math.max( ...most ) } rows at once.`;
			}
			return took <= LARGE_CEILING_MS ? true : `The list took ${ took } ms to arrive and draw.`;
		} );

		await explorer( 'import-batched', 'A folder added on screen is listed whole at once, answers a search while it is still being read, and ends as the same folder read in one go', async () => {
			const fresh = await browser.newPage();
			try {
				await fresh.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
				// Each request to read more of the folder; the one numbered `hold` is kept from the site until it is let go, so the screen can be looked at with the reading under way.
				const reads = [];
				let hold = 1;
				let held = null;
				await fresh.setRequestInterception( true );
				fresh.on( 'request', ( request ) => {
					if ( request.method() === 'POST' && decodeURIComponent( request.url() ).includes( '/lexbunker/v1/import/read' ) ) {
						reads.push( request );
						if ( reads.length === hold ) {
							held = request;
							return;
						}
					}
					request.continue();
				} );
				const heldAt = async ( number ) => {
					const until = Date.now() + STEP_MS;
					while ( ! ( held && reads.length === number ) ) {
						if ( Date.now() > until ) {
							throw new Error( `Read ${ number } of the folder was never asked for; ${ reads.length } were. The line reads "${ await fresh.$eval( '.lexbunker-reading', ( n ) => n.textContent ) }".` );
						}
						await pause( 50 );
					}
				};
				const letGo = async ( next ) => {
					const request = held;
					held = null;
					hold = next;
					await request.continue();
				};
				const look = () => fresh.evaluate( () => ( {
					dialog: document.querySelector( '.lexbunker-dialog' ).open,
					count: document.querySelector( '.lexbunker-count' ).textContent,
					line: document.querySelector( '.lexbunker-reading' ).textContent,
					numbers: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].map( ( n ) => n.textContent ).join( ' ' ),
					titles: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-title-text' ) ].map( ( n ) => n.textContent ),
					waiting: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-flag' ) ].filter( ( n ) => n.textContent === 'not read' ).length,
					chosen: document.querySelector( '.lexbunker-row.is-chosen .lexbunker-no' )?.textContent,
					top: document.querySelector( '.lexbunker-list' ).scrollTop,
				} ) );

				await fresh.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
				await fresh.waitForSelector( '.lexbunker-row' );
				await fresh.click( '.lexbunker-more' );
				await fresh.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent.startsWith( 'Add a case' ) ).click() );
				const open = async ( name ) => {
					await fresh.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( n ) => n.textContent === wanted ), {}, name );
					await fresh.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( n ) => n.firstChild.textContent === wanted ).click(), name );
				};
				await fresh.waitForSelector( '.lexbunker-crumbs button' );
				await fresh.click( '.lexbunker-crumbs button' );
				await open( 'cases' );
				await open( 'batched' );
				await fresh.waitForFunction( () => /Add this folder · 8 PDFs/.test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ) );
				await fresh.click( '.lexbunker-dialog .is-primary' );

				// Before a single file has been opened.
				await heldAt( 1 );
				const listed = await look();
				if ( listed.dialog || listed.count !== '8 files' || listed.numbers !== '1 5 6 7 10 14 15 ' || listed.waiting !== 8 || listed.line !== 'Reading the folder…' ) {
					return `With no file read yet the dialog is ${ listed.dialog ? 'open' : 'closed' }, the list says "${ listed.count }" and holds papers ${ listed.numbers }, ${ listed.waiting } of them "not read", and the line reads "${ listed.line }".`;
				}
				await fresh.click( '.lexbunker-row:nth-child(2)' );

				// Three files in: the docket sheet and two papers.
				await letGo( 4 );
				await heldAt( 4 );
				await fresh.waitForFunction( () => document.querySelector( '.lexbunker-reading' ).textContent === 'Reading the folder, 3 of 8', { timeout: STEP_MS } );
				const midway = await look();
				const untitled = midway.titles.filter( ( title ) => /^ECF \d+$/.test( title ) );
				if ( untitled.length || midway.waiting !== 5 || midway.chosen !== '5' || midway.top !== listed.top ) {
					return `With three files read, ${ untitled.length } papers are still titled only "ECF n", ${ midway.waiting } are "not read", paper ${ midway.chosen } is chosen (paper 5 was) and the list is at ${ midway.top } (was ${ listed.top }).`;
				}
				await fresh.$eval( '.lexbunker-search', ( input ) => {
					input.value = 'voluntary petition';
					input.dispatchEvent( new Event( 'input' ) );
				} );
				await fresh.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
				const found = await fresh.$$eval( '.lexbunker-hit .lexbunker-cite', ( nodes ) => nodes.map( ( n ) => n.textContent ) );
				const during = await look();
				if ( ! found.includes( 'ECF No. 1 at 1' ) || during.line !== 'Reading the folder, 3 of 8' ) {
					return `A search during the reading found ${ found.join( ', ' ) || 'nothing' } while the line read "${ during.line }".`;
				}
				await fresh.$eval( '.lexbunker-search', ( input ) => {
					input.value = '';
					input.dispatchEvent( new Event( 'input' ) );
				} );
				await fresh.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) && document.querySelectorAll( '.lexbunker-row' ).length === 8, { timeout: STEP_MS } );

				// To the end.
				await letGo( 0 );
				await fresh.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent.startsWith( 'Reading the folder' ) && ! document.querySelector( '.lexbunker-row .lexbunker-flag' ), { timeout: STEP_MS } );
				if ( reads.length !== 8 ) {
					return `The folder's 8 files were read in ${ reads.length } requests.`;
				}
				const [ batched, whole ] = await fresh.evaluate( async () => {
					const { rest, nonce } = window.lexbunker;
					const ask = async ( path ) => ( await fetch( rest + path.replace( '?', rest.includes( '?' ) ? '&' : '?' ), { headers: { 'X-WP-Nonce': nonce } } ) ).json();
					const cases = await ask( '/cases' );
					// What each paper's row says, without the id that differs between two copies of one folder.
					const said = async ( name ) => JSON.stringify( ( await ask( `/papers?case=${ cases.find( ( c ) => c.name === name ).id }` ) ).papers.map( ( paper ) => ( { ...paper, id: 0 } ) ) );
					return [ await said( 'batched' ), await said( 'pacer' ) ];
				} );
				return batched === whole ? true : `Read on screen the case is ${ batched.slice( 0, 140 ) }…; read in one go it is ${ whole.slice( 0, 140 ) }…`;
			} finally {
				await fresh.close();
			}
		} );

		/* ---- Correcting what OCR read, on the New York case's scan ---- */

		const correcting = ( id, name, test ) => explorer( id, name, test, 'Correcting OCR' );
		const text = ( selector ) => page.$eval( selector, ( n ) => n.textContent );
		const seen = ( selector ) => page.$eval( selector, ( n ) => !! n.offsetParent && getComputedStyle( n ).visibility === 'visible' ).catch( () => false );
		// Chooses a paper by its number and waits for the reader's line to name it.
		const openPaper = async ( number ) => {
			await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' )?.textContent === wanted ).click(), String( number ) );
			try {
				await page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-opened' ).textContent.includes( `NYSCEF Doc. No. ${ wanted } ·` ), { timeout: 10000 }, number );
			} catch ( e ) {
				throw new Error( `With paper ${ number } chosen, the reader's line reads "${ await text( '.lexbunker-opened' ) }". ${ errors[ 0 ] || '' }` );
			}
		};
		// The button under the page that opens the words: the line beside it also holds "Read again", which is another button.
		const checkButton = () => page.evaluateHandle( () => [ ...document.querySelectorAll( '.lexbunker-read .lexbunker-link' ) ].find( ( b ) => b.textContent === 'Check the words' ) );
		const offersCheck = () => page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-read .lexbunker-link' ) ].some( ( b ) => b.textContent === 'Check the words' && !! b.offsetParent && getComputedStyle( b ).visibility === 'visible' ) );
		// How the reader's line says the paper was read, then whether "Check the words" is offered beside it.
		const readSaid = async () => `${ ( await text( '.lexbunker-opened' ) ).split( ' · ' )[ 0 ] }${ ( await offersCheck() ) ? ' + Check the words' : '' }`;
		const checkWords = async () => {
			await ( await checkButton() ).click();
			await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent );
		};
		// Whether the words pane offers to put back what OCR read: it also holds the Text control and Done, which are links too.
		const offersPutBack = () => page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-words .lexbunker-link' ) ].some( ( b ) => b.textContent === 'Put back what OCR read' && !! b.offsetParent && getComputedStyle( b ).visibility === 'visible' ) );
		const doneWithWords = async () => {
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-words .lexbunker-link' ) ].find( ( b ) => b.textContent === 'Done' ).click() );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent );
		};
		// Types into the search box and waits for the list to answer: passages, or the line that says there are none.
		const searchFor = async ( query ) => {
			await page.$eval( '.lexbunker-search', ( input ) => {
				input.value = '';
			} );
			await page.evaluate( () => document.querySelector( '.lexbunker-list' ).replaceChildren() );
			if ( query ) {
				await page.type( '.lexbunker-search', query );
			} else {
				await page.$eval( '.lexbunker-search', ( input ) => input.dispatchEvent( new Event( 'input' ) ) );
			}
			await page.waitForFunction( () => document.querySelector( '.lexbunker-list' ).children.length );
			return rows();
		};
		const boxes = () => page.evaluate( () => [ '.lexbunker-bar', '.lexbunker-read', '.lexbunker-viewer' ].map( ( selector ) => {
			const { x, y, width, height } = document.querySelector( selector ).getBoundingClientRect();
			return [ selector, x, y, width, height ].join( ' ' );
		} ).join( '; ' ) );
		/** A word no paper uses, and what the scan's page read before it was touched. */
		const MADE_UP = 'zyxquorvex';
		let original = '';
		let before = '';

		await pick( 'Jane Q Roe', 11 );

		await correcting( 'words-offered', 'A paper OCR read offers "Check the words" under the page; a paper with the court\'s own text does not', async () => {
			await openPaper( 5 );
			const line = await text( '.lexbunker-opened' );
			if ( await offersCheck() ) {
				return 'Paper 5 has a text layer, and its line still offers to check the words.';
			}
			if ( ! /^NYSCEF Doc\. No\. 5 · DECISION \+ ORDER ON MOTION · \d+ pages?$/.test( line ) ) {
				return `Under paper 5 the line reads "${ line }".`;
			}
			await openPaper( 9 );
			const said = await readSaid();
			return said === 'Read by OCR + Check the words' ? true : `Under paper 9 the line reads "${ said }".`;
		} );

		await correcting( 'words-opens', `The words open in the list's place beside the page, moving nothing, and fit a ${ WINDOW.width }×${ WINDOW.height } window`, async () => {
			before = await boxes();
			await checkWords();
			original = await page.$eval( '.lexbunker-words-box', ( box ) => box.value );
			const open = await page.evaluate( () => {
				const doc = document.scrollingElement;
				const box = ( selector ) => JSON.stringify( document.querySelector( selector ).getBoundingClientRect() );
				return {
					over: Math.max( doc.scrollWidth - window.innerWidth, doc.scrollHeight - window.innerHeight ),
					same: box( '.lexbunker-words' ) === box( '.lexbunker-browse' ),
					head: document.querySelector( '.lexbunker-words-head' ).textContent,
					src: document.querySelector( '.lexbunker-viewer' ).src,
					focused: document.activeElement === document.querySelector( '.lexbunker-words-box' ),
				};
			} );
			// The PDF takes a moment to draw in its frame.
			await new Promise( ( done ) => setTimeout( done, 1500 ) );
			await page.screenshot( { path: resolve( out, 'words.png' ) } );
			if ( ! /order/i.test( original ) || ! /court/i.test( original ) ) {
				return `The box holds "${ original.slice( 0, 120 ) }", not the words OCR read.`;
			}
			if ( open.over > 0 || ! open.same ) {
				return `With the words open the page overflows ${ Math.max( 0, open.over ) }px, and the words pane ${ open.same ? 'is' : 'is not' } where the list was.`;
			}
			if ( ( await boxes() ) !== before ) {
				return `Opening the words moved the bar or the reader: ${ before } became ${ await boxes() }.`;
			}
			if ( ! open.head.startsWith( 'Words on page 1 of 1NYSCEF Doc. No. 9' ) || ! /#page=1\b/.test( open.src ) || ! open.focused ) {
				return `The head reads "${ open.head }", the reader is at ${ open.src.split( '#' )[ 1 ] } and the box ${ open.focused ? 'has' : 'does not have' } the caret.`;
			}
			return true;
		} );

		await correcting( 'words-keys', 'In the words, the arrow keys and "/" type; they do not walk the list or go to search', async () => {
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.type( '/' );
			const now = await page.evaluate( () => ( {
				typed: document.querySelector( '.lexbunker-words-box' ).value.includes( '/' ),
				focused: document.activeElement.className,
				chosen: document.querySelector( '.lexbunker-row.is-chosen .lexbunker-no' )?.textContent,
			} ) );
			return now.typed && now.focused === 'lexbunker-words-box' && now.chosen === '9' ? true : `After two arrows down and "/", the box ${ now.typed ? 'has' : 'lacks' } the "/", the caret is in ${ now.focused } and paper ${ now.chosen } is chosen.`;
		} );

		await correcting( 'words-saves', 'A corrected word is saved as it is typed, with no click, and search finds it on the scan\'s page', async () => {
			// A word of the page is typed over: the box is given the new words and told it was typed in, as a keystroke does.
			await page.$eval( '.lexbunker-words-box', ( box, [ was, word ] ) => {
				box.value = was.replace( /[A-Za-z]{4,}/, word );
				box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}, [ original, MADE_UP ] );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-saved' ).textContent === 'Saved', { timeout: 10000 } );
			if ( ! ( await offersPutBack() ) ) {
				return 'The page was saved, and nothing offers to put back what OCR read.';
			}
			const scroll = await page.$eval( '.lexbunker-list', ( n ) => n.scrollTop );
			await doneWithWords();
			const back = await page.evaluate( () => ( {
				chosen: document.querySelector( '.lexbunker-row.is-chosen .lexbunker-no' )?.textContent,
				scroll: document.querySelector( '.lexbunker-list' ).scrollTop,
				search: document.querySelector( '.lexbunker-search' ).value,
				rows: document.querySelectorAll( '.lexbunker-row' ).length,
			} ) );
			if ( back.chosen !== '9' || back.scroll !== scroll || back.search !== '' || back.rows !== 11 || ( await boxes() ) !== before ) {
				return `Done came back to paper ${ back.chosen } chosen, ${ back.rows } rows, the list at ${ back.scroll } (was ${ scroll }), search "${ back.search }"; the bar and reader ${ ( await boxes() ) === before ? 'stayed' : 'moved' }.`;
			}
			const corrected = await readSaid();
			if ( corrected !== 'Corrected + Check the words' ) {
				return `After the correction the reader's line reads "${ corrected }".`;
			}
			const hits = await searchFor( MADE_UP );
			return hits.length === 1 && hits[ 0 ].includes( 'NYSCEF Doc. No. 9 at 1' ) ? true : `A search for the corrected word found: ${ hits.join( ' | ' ).slice( 0, 160 ) }`;
		} );

		await correcting( 'words-mcp', 'The document tool quotes the correction and says a person made it', async () => {
			const [ , called ] = await mcp( [ [ 'tools/call', { name: 'lexbunker-document', arguments: { case: 'Jane Q Roe v. John Q Public', number: 9 } } ] ] );
			const said = JSON.stringify( called.body.result || called.body ).replace( /\\/g, '' );
			return said.includes( '"read_by":"edited"' ) && said.includes( MADE_UP ) ? true : `tools/call gave ${ said.slice( 0, 200 ) }`;
		} );

		await correcting( 'words-put-back', '"Put back what OCR read" asks first, keeps the correction on Escape, then restores the page, and search no longer finds the correction', async () => {
			await searchFor( '' );
			await openPaper( 9 );
			await checkWords();
			const pressPutBack = () => page.evaluate( () => {
				const button = [ ...document.querySelectorAll( '.lexbunker-words .lexbunker-link' ) ].find( ( b ) => b.textContent === 'Put back what OCR read' );
				button.focus();
				button.click();
			} );
			const question = () => page.evaluate( () => {
				const dialog = document.querySelector( '.lexbunker-ask' );
				return dialog.matches( ':modal' ) ? `${ dialog.querySelector( 'h2' ).textContent } | ${ dialog.querySelector( 'p' ).textContent } | ${ document.activeElement.textContent }` : 'no question';
			} );
			// The question first, with the keyboard on "Keep it": Escape leaves the correction as it was.
			await pressPutBack();
			const asked = await question();
			await page.keyboard.press( 'Escape' );
			const kept = `${ await question() } | ${ ( await page.$eval( '.lexbunker-words-box', ( box, word ) => box.value.includes( word ), MADE_UP ) ) ? 'kept' : 'gone' } | ${ await page.evaluate( () => document.activeElement.textContent ) }`;
			if ( ! /^Put back what OCR read on this page\? \| The words you typed for page \d+ will be lost and cannot be brought back\. The page goes back to the words OCR read\. \| Keep it$/.test( asked ) || kept !== 'no question | kept | Put back what OCR read' ) {
				return `Pressing "Put back what OCR read" asked "${ asked }", and after Escape: ${ kept }.`;
			}
			await pressPutBack();
			await page.keyboard.press( 'Tab' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( ( word ) => ! document.querySelector( '.lexbunker-words-box' ).value.includes( word ), { timeout: 10000 }, MADE_UP );
			const now = await page.$eval( '.lexbunker-words-box', ( box ) => box.value );
			if ( now !== original || ( await offersPutBack() ) ) {
				return `After putting back, the box holds "${ now.slice( 0, 80 ) }" and the button is ${ ( await offersPutBack() ) ? 'still there' : 'gone' }.`;
			}
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent );
			const said = await readSaid();
			const hits = await searchFor( MADE_UP );
			await searchFor( '' );
			return said === 'Read by OCR + Check the words' && hits.length === 0 ? true : `The reader's line reads "${ said }" and a search for the correction found ${ hits.length } pages.`;
		} );

		/* ---- Keyboard and screen reader: the screen driven by keys alone, and what the accessibility tree says of it ---- */

		const reaching = ( id, name, test ) => explorer( id, name, test, 'Keyboard and screen reader' );
		// A page just opened, on the New York case, with everything said aloud from here on written down: each line added to a place a screen reader listens to.
		await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
		await page.waitForFunction( () => document.querySelectorAll( '.lexbunker-row' ).length === 11, { timeout: STEP_MS } );
		await quiet();
		await page.evaluate( () => {
			window.spoken = [];
			new MutationObserver( ( changes ) => {
				for ( const change of changes ) {
					for ( const node of change.addedNodes ) {
						const region = ( node.nodeType === 1 ? node : node.parentElement )?.closest( '[role="log"], [role="alert"], [role="status"], [aria-live]' );
						if ( region && node.textContent ) {
							window.spoken.push( { urgent: region.matches( '[role="alert"], [aria-live="assertive"]' ), text: node.textContent } );
						}
					}
				}
			} ).observe( document.body, { childList: true, subtree: true } );
		} );
		const spokenSo = () => page.evaluate( () => window.spoken.length );
		/** What has been said, not as a failure, since a place in the list of it. */
		const spoken = ( from = 0 ) => page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => ! one.urgent ).map( ( one ) => one.text ), from );
		const hears = ( from, pattern ) => page.waitForFunction( ( at, source ) => window.spoken.slice( at ).some( ( one ) => new RegExp( source ).test( one.text ) ), { timeout: STEP_MS }, from, pattern.source );
		/** Every node of an accessibility tree, in order. */
		const flat = ( node, into = [] ) => {
			if ( node ) {
				into.push( node );
				( node.children || [] ).forEach( ( child ) => flat( child, into ) );
			}
			return into;
		};
		/** The accessibility tree under an element, or of the whole page. */
		const tree = async ( selector ) => {
			const root = selector ? await page.$( selector ) : undefined;
			return flat( await page.accessibility.snapshot( { interestingOnly: false, root } ) );
		};
		const isOption = ( node ) => /^(option|listboxoption|row)$/i.test( node.role );
		/** What has the keyboard: its role and name in the accessibility tree, and whether it shows a ring (a text box shows its caret). */
		const focus = async () => {
			const handle = await page.evaluateHandle( () => document.activeElement );
			const seen = await page.evaluate( ( node ) => {
				const style = getComputedStyle( node );
				return {
					body: node === document.body || node === document.documentElement,
					what: `${ node.tagName.toLowerCase() }.${ node.className }`,
					text: node.textContent.trim(),
					ring: ( style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 ) || style.boxShadow !== 'none' || node.matches( 'textarea' ),
				};
			}, handle );
			const node = seen.body ? null : await page.accessibility.snapshot( { interestingOnly: false, root: handle } );
			await handle.dispose();
			return { ...seen, role: node?.role || '', name: node?.name || '' };
		};
		/** After a step, where the keyboard must be: on something named `name`, with a ring. Throws the sentence that says otherwise. */
		const on = async ( step, name ) => {
			const at = await focus();
			if ( at.body ) {
				throw new Error( `${ step }, the keyboard is on nothing (the page's body).` );
			}
			if ( ! at.name || ! at.ring ) {
				throw new Error( `${ step }, the keyboard is on ${ at.what }, which ${ at.name ? `is named "${ at.name }" but shows no focus ring` : 'has no accessible name' }.` );
			}
			if ( name && ! ( name instanceof RegExp ? name.test( at.name ) : at.name === name ) ) {
				throw new Error( `${ step }, the keyboard is on "${ at.name }" (${ at.role }), not ${ name }.` );
			}
			return at;
		};
		/** Presses a key until the keyboard is on what a test in the page accepts. */
		const pressTo = async ( key, accepts, wanted = '', presses = 12 ) => {
			for ( let press = 0; press < presses; press++ ) {
				if ( await page.evaluate( accepts, wanted ) ) {
					return;
				}
				if ( key === 'Shift+Tab' ) {
					await page.keyboard.down( 'Shift' );
					await page.keyboard.press( 'Tab' );
					await page.keyboard.up( 'Shift' );
				} else {
					await page.keyboard.press( key );
				}
			}
			throw new Error( `${ presses } presses of ${ key } did not reach ${ wanted || 'what was wanted' }; the keyboard is on ${ ( await focus() ).what }.` );
		};
		const onSelector = ( selector ) => document.activeElement.matches( selector );
		const onText = ( text ) => document.activeElement.textContent === text;
		/** The list as it stands: which paper is chosen and what is in the reader. */
		const listNow = () => page.evaluate( () => `${ document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' ) } ${ document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) }` );
		/** The row the list names as the one the keyboard is at: its spoken name, or why there is none. */
		const activeRow = () => page.evaluate( () => {
			const id = document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' );
			const row = id && document.getElementById( id );
			return row ? { name: row.ariaLabel || '', at: row.ariaRowIndex, of: document.querySelector( '.lexbunker-list' ).ariaRowCount } : { name: '', missing: id || 'no row' };
		} );
		const frameTitle = () => page.$eval( '.lexbunker-viewer', ( frame ) => frame.title );
		const dialogName = async ( selector ) => ( await tree( selector ) )[ 0 ];
		const MORE = '.lexbunker-more';
		const chooserDialog = '.lexbunker-dialog:not(.lexbunker-connect)';
		/** A word Help explains, the start of what it says of it, and the most presses of the down arrow that may be needed to reach it. */
		const HELP_WORD = 'OCR';
		const HELP_MEANS = /^Optical character recognition/;
		const HELP_SCROLLS = 200;
		const still = await places( behind );

		await reaching( 'keys-structure', 'A screen reader finds a main landmark headed by the case, the search, the papers and the document as named parts, and every paper as an option that names its parts', async () => {
			const nodes = await tree();
			const has = ( role, name ) => nodes.some( ( node ) => node.role === role && ( name === undefined || ( name instanceof RegExp ? name.test( node.name || '' ) : node.name === name ) ) );
			const lacks = [ [ 'main' ], [ 'search' ], [ 'region', 'Papers' ], [ 'region', 'Document' ], [ 'heading', /^Jane Q Roe/ ], [ 'grid', 'Papers' ] ].filter( ( [ role, name ] ) => ! has( role, name ) );
			if ( lacks.length ) {
				return `The accessibility tree has no ${ lacks.map( ( [ role, name ] ) => `${ role }${ name ? ` named ${ name }` : '' }` ).join( ', ' ) }.`;
			}
			if ( nodes.filter( ( node ) => node.role === 'heading' && node.level === 1 ).length !== 1 ) {
				return 'The page does not have exactly one level-1 heading.';
			}
			const options = flat( nodes.find( ( node ) => node.role === 'grid' && node.name === 'Papers' ) ).filter( isOption ).map( ( node ) => node.name );
			const drawn = await page.$$eval( '.lexbunker-row', ( rows ) => rows.map( ( row ) => ( {
				name: row.ariaLabel || '',
				number: row.querySelector( '.lexbunker-no' ).textContent,
				filed: row.querySelector( '.lexbunker-filed' ).textContent,
				title: row.querySelector( '.lexbunker-title-text' ).textContent,
				pages: parseInt( row.querySelector( '.lexbunker-pages' ).textContent, 10 ) || 0,
				place: `${ row.ariaRowIndex } of ${ document.querySelector( '.lexbunker-list' ).ariaRowCount }`,
			} ) ) );
			if ( options.length !== 11 || options.join( '|' ) !== drawn.map( ( row ) => row.name ).join( '|' ) ) {
				return `The list's 11 papers are ${ options.length } options in the accessibility tree: ${ options.join( ' | ' ).slice( 0, 160 ) }`;
			}
			const unlabelled = drawn.filter( ( row, index ) =>
				row.place !== `${ index + 1 } of 11` ||
				! row.name.includes( row.title ) ||
				( row.number && ! row.name.startsWith( `Document ${ row.number }, ` ) ) ||
				( row.filed && ( row.name.includes( row.filed ) || ! /, filed [A-Z][a-z]+ \d{1,2}, \d{4}/.test( row.name ) ) ) ||
				( row.pages && ! new RegExp( `, ${ row.pages } pages?(,|$)` ).test( row.name ) )
			);
			if ( unlabelled.length ) {
				return `A row is said as "${ unlabelled[ 0 ].name }", ${ unlabelled[ 0 ].place }.`;
			}
			if ( ! drawn[ 4 ].name.startsWith( 'Document 5, DECISION + ORDER ON MOTION, filed May 20, 2024, ' ) ) {
				return `Paper 5 is said as "${ drawn[ 4 ].name }".`;
			}
			return ( await frameTitle() ) === 'No paper is open' ? true : `With nothing open the frame is titled "${ await frameTitle() }".`;
		} );

		await reaching( 'keys-search', 'By keys alone: "/" goes to search, the settled count is said once, the down arrow opens a found page, and the frame is titled with it', async () => {
			const from = await spokenSo();
			await page.keyboard.press( '/' );
			await on( 'After "/"', 'Search every page of this case' );
			await page.keyboard.type( 'temporary custody granted' );
			await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
			await quiet();
			const counts = ( await spoken( from ) ).filter( ( said ) => /^\d+ pages?$/.test( said ) );
			const shown = await page.$eval( '.lexbunker-count', ( n ) => n.textContent );
			if ( counts.length !== 1 || counts[ 0 ] !== shown ) {
				return `The list says "${ shown }"; said aloud while it was typed for: ${ ( await spoken( from ) ).join( ' | ' ) || 'nothing' }.`;
			}
			await page.keyboard.press( 'ArrowDown' );
			await page.waitForFunction( () => /#page=\d+/.test( document.querySelector( '.lexbunker-viewer' ).src ), { timeout: STEP_MS } );
			await on( 'With a found page opened by the down arrow', 'Search every page of this case' );
			const row = await activeRow();
			const title = await frameTitle();
			if ( ! /^NYSCEF Doc\. No\. \d+, page \d+, .+: .*(temporary|custody|granted)/i.test( row.name ) ) {
				return `The found page is said as "${ row.name }"${ row.missing ? ` (the list names ${ row.missing }, which is not in the page)` : '' }.`;
			}
			if ( ! /^NYSCEF Doc\. No\. \d+, page \d+$/.test( title ) || ! row.name.startsWith( `${ title }, ` ) ) {
				return `With "${ row.name.slice( 0, 60 ) }" open, the frame is titled "${ title }".`;
			}
			const found = ( await tree( '.lexbunker-list' ) ).filter( isOption );
			if ( ! found.length || found.some( ( node ) => ! / page \d+.*: /.test( node.name ) ) ) {
				return `The found pages are ${ found.length } options, said as: ${ found.map( ( node ) => node.name ).join( ' | ' ).slice( 0, 160 ) }`;
			}
			const cleared = await spokenSo();
			for ( let press = 0; press < 'temporary custody granted'.length; press++ ) {
				await page.keyboard.press( 'Backspace' );
			}
			await hears( cleared, /^11 files$/ );
			await on( 'With the search cleared', 'Search every page of this case' );
			return true;
		} );

		await reaching( 'keys-chosen', `In a case of ${ LARGE_PAPERS.toLocaleString( 'en-US' ) } papers, the row the list names to a screen reader stays in the page, in its place, however far the list is scrolled from it`, async () => {
			await pick( 'Large v. Case', LARGE_PAPERS );
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowDown' );
			await page.$eval( '.lexbunker-list', ( list ) => {
				list.scrollTop = list.scrollHeight;
			} );
			await page.waitForFunction( ( last ) => [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].some( ( n ) => n.textContent === String( last ) ), { timeout: STEP_MS }, LARGE_PAPERS );
			const row = await activeRow();
			const rowsNow = await page.$$eval( '.lexbunker-row', ( nodes ) => nodes.length );
			const options = ( await tree( '.lexbunker-list' ) ).filter( isOption ).map( ( node ) => node.name );
			await pick( 'Jane Q Roe', 11 );
			if ( row.missing || ! row.name.startsWith( 'Document 2, ' ) || `${ row.at } of ${ row.of }` !== `2 of ${ LARGE_PAPERS }` ) {
				return `Scrolled to the end with paper 2 chosen, the list names ${ row.missing ? `${ row.missing }, which is not in the page` : `"${ row.name }", ${ row.at } of ${ row.of }` }.`;
			}
			if ( rowsNow > MAX_ROW_NODES || options.length !== rowsNow || ! options[ 0 ].startsWith( 'Document 2, ' ) ) {
				return `The page holds ${ rowsNow } rows and the accessibility tree ${ options.length } options, the first "${ options[ 0 ] }".`;
			}
			return true;
		} );

		await reaching( 'keys-menu', 'The More menu is a menu button: Enter opens it on its first item, the arrows, Home and End move among its items and not the list, Escape goes back to the button, and Tab closes it', async () => {
			await page.keyboard.press( 'ArrowDown' );
			await page.keyboard.press( 'ArrowDown' );
			const list = await listNow();
			await pressTo( 'Tab', onSelector, MORE );
			await on( 'Tabbed to the menu button', 'More' );
			const wired = await page.$eval( MORE, ( button ) => `${ button.getAttribute( 'aria-haspopup' ) } ${ button.getAttribute( 'aria-expanded' ) } ${ document.getElementById( button.getAttribute( 'aria-controls' ) )?.getAttribute( 'role' ) }` );
			if ( wired !== 'menu false menu' ) {
				return `The button's aria-haspopup, aria-expanded and what aria-controls names are "${ wired }".`;
			}
			await page.keyboard.press( 'Enter' );
			const walked = [ ( await on( 'With the menu opened by Enter' ) ).name ];
			for ( const key of [ 'ArrowDown', 'End', 'ArrowDown', 'ArrowUp', 'Home' ] ) {
				await page.keyboard.press( key );
				walked.push( ( await on( `After ${ key } in the menu` ) ).name );
			}
			if ( walked.join( ' > ' ) !== 'Read this folder again > Add a case… > Sign out > Read this folder again > Sign out > Read this folder again' ) {
				return `Enter, then down, End, down, up, Home went: ${ walked.join( ' > ' ) }.`;
			}
			const parts = ( await tree( '.lexbunker-menu' ) ).map( ( node ) => node.role );
			const open = await page.$eval( MORE, ( button ) => button.getAttribute( 'aria-expanded' ) );
			if ( open !== 'true' || parts[ 0 ] !== 'menu' || parts.filter( ( role ) => role === 'menuitem' ).length !== 7 || parts.filter( ( role ) => /separator|splitter/i.test( role ) ).length !== 2 ) {
				return `Open, the button says aria-expanded="${ open }" and the accessibility tree has: ${ parts.join( ', ' ) }.`;
			}
			if ( ( await listNow() ) !== list || ( await places( behind ) ) !== still ) {
				return `The menu's keys moved the list (${ list } became ${ await listNow() }) or the screen (${ still } became ${ await places( behind ) }).`;
			}
			await page.keyboard.press( 'Escape' );
			await on( 'After Escape', 'More' );
			if ( ! ( await page.$eval( '.lexbunker-menu', ( menu ) => menu.hidden ) ) ) {
				return 'Escape left the menu open.';
			}
			await page.keyboard.press( 'ArrowDown' );
			await on( 'With the menu opened by the down arrow', 'Read this folder again' );
			await page.keyboard.press( 'Tab' );
			const after = await on( 'After Tab in the menu' );
			const shut = await page.$eval( '.lexbunker-menu', ( menu ) => menu.hidden );
			return shut && after.name === 'Papers' && ( await listNow() ) === list ? true : `Tab left the menu ${ shut ? 'closed' : 'open' } with the keyboard on "${ after.name }", and the list at ${ await listNow() } (was ${ list }).`;
		} );

		await reaching( 'keys-words', 'By keys alone: a scanned paper is opened, "Check the words" puts the keyboard in the words, "Saved" is said, and Done or Escape returns to "Check the words"', async () => {
			// The reader's frame says when a PDF has loaded in it, so that Tab is pressed through a viewer that has all of its toolbar.
			await page.$eval( '.lexbunker-viewer', ( frame ) => frame.addEventListener( 'load', () => ( frame.dataset.loaded = frame.getAttribute( 'src' ) ) ) );
			// From paper 2, where the menu's check left the list.
			for ( let press = 0; press < 7; press++ ) {
				await page.keyboard.press( 'ArrowDown' );
			}
			await openedIs( 9 );
			await page.waitForFunction( () => {
				const frame = document.querySelector( '.lexbunker-viewer' );
				return frame.dataset.loaded === frame.getAttribute( 'src' );
			}, { timeout: STEP_MS } );
			await quiet();
			const row = await activeRow();
			if ( ( await frameTitle() ) !== 'NYSCEF Doc. No. 9, page 1' || ! /^Document 9, .*, read by OCR$/.test( row.name ) ) {
				return `With paper 9 open the frame is titled "${ await frameTitle() }" and its row is said as "${ row.name }".`;
			}
			await on( 'With paper 9 chosen by the arrows', 'Papers' );
			await pressTo( 'Tab', onText, 'Check the words', VIEWER_PRESSES );
			await on( 'Tabbed to the reader\'s line', 'Check the words' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, { timeout: STEP_MS } );
			await on( 'With the words open', 'The words on this page' );
			const nodes = await tree();
			if ( ! nodes.some( ( node ) => node.role === 'region' && node.name === 'Words' ) || ! nodes.some( ( node ) => node.role === 'heading' && /^Words on page 1 of 1$/.test( node.name ) ) ) {
				return 'The words pane is not a region named Words with a heading that says which page it holds.';
			}
			const from = await spokenSo();
			await page.keyboard.type( 'zz ' );
			await hears( from, /^Saved$/ );
			await pressTo( 'Tab', onText, 'Done' );
			await on( 'Tabbed to Done', 'Done' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, { timeout: STEP_MS } );
			await on( 'After Done', 'Check the words' );
			const corrected = await activeRow();
			if ( ! /, corrected$/.test( corrected.name ) ) {
				return `After a correction paper 9 is said as "${ corrected.name }".`;
			}
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, { timeout: STEP_MS } );
			await on( 'With the words open again', 'The words on this page' );
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, { timeout: STEP_MS } );
			await on( 'After Escape', 'Check the words' );
			return true;
		} );

		await reaching( 'keys-said', 'By keys alone, what the screen shows is also said, once it has settled and never as a failure: a page put back as OCR read it and saved again, how many pages a search found, that no page uses the words, and how many files the case holds when the search is cleared', async () => {
			const from = await spokenSo();
			/** How many times a line was said since a place in the list of what was. */
			const times = async ( since, line ) => ( await spoken( since ) ).filter( ( said ) => said === line ).length;
			// From "Check the words", where the words' check left the keyboard, on the corrected paper 9.
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, { timeout: STEP_MS } );
			await pressTo( 'Tab', onText, 'Put back what OCR read' );
			await page.keyboard.press( 'Enter' );
			// Putting back asks first, with the keyboard on "Keep it": the answer that puts it back is the next button.
			await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ), { timeout: STEP_MS } );
			await page.keyboard.press( 'Tab' );
			await on( 'With the question asked', 'Put it back' );
			await page.keyboard.press( 'Enter' );
			await hears( from, /^Put back as OCR read it$/ );
			await on( 'With the page put back', 'The words on this page' );
			// The correction is made again, so the paper is left as it was found.
			const again = await spokenSo();
			await page.keyboard.type( 'zz ' );
			await hears( again, /^Saved$/ );
			await quiet();
			if ( ( await times( from, 'Put back as OCR read it' ) ) !== 1 || ( await times( again, 'Saved' ) ) !== 1 ) {
				return `In the words pane this was said: ${ ( await spoken( from ) ).join( ' | ' ) }.`;
			}
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, { timeout: STEP_MS } );

			const finding = await spokenSo();
			await page.keyboard.press( '/' );
			await on( 'After "/"', 'Search every page of this case' );
			await page.keyboard.type( 'temporary custody' );
			await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
			await quiet();
			const found = await page.$eval( '.lexbunker-count', ( n ) => n.textContent );
			const counts = ( await spoken( finding ) ).filter( ( said ) => /^[\d,]+ pages?$/.test( said ) );
			if ( counts.length !== 1 || counts[ 0 ] !== found ) {
				return `The list says "${ found }"; said while it was searched: ${ ( await spoken( finding ) ).join( ' | ' ) || 'nothing' }.`;
			}

			/** Empties the search box a key at a time, as a reader would. */
			const empty = async ( typed ) => {
				for ( let press = 0; press < typed.length; press++ ) {
					await page.keyboard.press( 'Backspace' );
				}
			};
			await empty( 'temporary custody' );
			const none = await spokenSo();
			await page.keyboard.type( 'zzqxv' );
			await page.waitForSelector( '.lexbunker-list .lexbunker-empty', { timeout: STEP_MS } );
			await quiet();
			if ( ( await times( none, 'No page uses those words.' ) ) !== 1 ) {
				return `With no page found this was said: ${ ( await spoken( none ) ).join( ' | ' ) || 'nothing' }.`;
			}

			const cleared = await spokenSo();
			await empty( 'zzqxv' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-search' ).value === '' && document.querySelector( '.lexbunker-row' ), { timeout: STEP_MS } );
			await quiet();
			const files = await page.$eval( '.lexbunker-count', ( n ) => n.textContent );
			if ( ! /^[\d,]+ files?/.test( files ) || ( await times( cleared, files ) ) !== 1 ) {
				return `With the search cleared the list says "${ files }"; said: ${ ( await spoken( cleared ) ).join( ' | ' ) || 'nothing' }.`;
			}
			const urgent = await page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => one.urgent ).map( ( one ) => one.text ), from );
			if ( urgent.length ) {
				return `Said as a failure, which interrupts: ${ urgent.join( ' | ' ) }.`;
			}
			// Back to the reader's line, where the next check starts from.
			await pressTo( 'Tab', onText, 'Check the words', VIEWER_PRESSES );
			await on( 'Tabbed back to the reader\'s line', 'Check the words' );
			return true;
		} );

		await reaching( 'keys-connect', 'By keys alone: "Connect an agent…" opens a dialog named by its heading with the keyboard on its one button, moves nothing, and Escape returns to the menu button', async () => {
			// Forward, round the end of the page to its start: back from the reader's line lies the PDF viewer's own toolbar.
			await pressTo( 'Tab', onSelector, MORE );
			await page.keyboard.press( 'Enter' );
			await pressTo( 'ArrowDown', onText, 'Connect an agent…' );
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( `${ dialog }[open]` );
			const named = await dialogName( dialog );
			if ( named.role !== 'dialog' || named.name !== 'Connect an agent' ) {
				return `The dialog is a ${ named.role } named "${ named.name }".`;
			}
			await on( 'With the dialog open', 'Make the settings for your agent' );
			if ( ( await places( behind ) ) !== still ) {
				return `The dialog moved the screen: ${ still } became ${ await places( behind ) }.`;
			}
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, dialog );
			await on( 'After Escape', 'More' );
			return true;
		} );

		await reaching( 'keys-help', 'By keys alone: "Help…" opens a dialog named by its heading with the keyboard on its text, the keys that scroll bring a word and what it means into view, and Escape returns to the menu button', async () => {
			const helpDialog = '.lexbunker-help';
			await pressTo( 'Tab', onSelector, MORE );
			await page.keyboard.press( 'Enter' );
			await pressTo( 'ArrowDown', onText, 'Help…' );
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( `${ helpDialog }[open]` );
			const named = await dialogName( helpDialog );
			if ( named.role !== 'dialog' || named.name !== 'Help' ) {
				return `The dialog is a ${ named.role } named "${ named.name }".`;
			}
			await on( 'With help open', 'Help' );
			if ( ( await places( behind ) ) !== still ) {
				return `The dialog moved the screen: ${ still } became ${ await places( behind ) }.`;
			}
			// The word and the whole of what it means, inside the part of the text that shows.
			const shown = () => page.evaluate( ( word ) => {
				const box = document.querySelector( '.lexbunker-help-box' ).getBoundingClientRect();
				const term = [ ...document.querySelectorAll( '.lexbunker-help-terms dt' ) ].find( ( dt ) => dt.textContent === word );
				const meaning = term?.nextElementSibling;
				const within = ( node ) => node.getBoundingClientRect().top >= box.top && node.getBoundingClientRect().bottom <= box.bottom;
				return term && meaning && within( term ) && within( meaning ) ? meaning.textContent : '';
			}, HELP_WORD );
			if ( await shown() ) {
				return `"${ HELP_WORD }" shows before any key is pressed, so the keys were not tried.`;
			}
			let meaning = '';
			for ( let press = 0; press < HELP_SCROLLS && ! meaning; press++ ) {
				await page.keyboard.press( 'ArrowDown' );
				await page.evaluate( () => new Promise( requestAnimationFrame ) );
				meaning = await shown();
			}
			if ( ! HELP_MEANS.test( meaning ) ) {
				return `After ${ HELP_SCROLLS } presses of the down arrow, "${ HELP_WORD }" and what it means ${ meaning ? `read "${ meaning }"` : 'are not in view' }.`;
			}
			await page.keyboard.press( 'Tab' );
			await on( 'After Tab from the text', 'Close' );
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, helpDialog );
			await on( 'After Escape', 'More' );
			return true;
		} );

		await reaching( 'keys-add', 'By keys alone: "Add a case…" opens a named dialog on the folder list, the path and each folder say what they are, opening a folder says what it holds, and the added case takes the keyboard to its papers', async () => {
			await page.keyboard.press( 'Enter' );
			await pressTo( 'ArrowDown', onText, 'Add a case…' );
			const opening = await spokenSo();
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( `${ chooserDialog }[open]` );
			const named = await dialogName( chooserDialog );
			if ( named.role !== 'dialog' || named.name !== 'Add a case' ) {
				return `The dialog is a ${ named.role } named "${ named.name }".`;
			}
			await hears( opening, / folders?, [\d,]+ PDFs? here$/ );
			await on( 'With the chooser open', /^Folders in |, folder$/ );
			// Up the path to the folder the made-up cases are in.
			const up = await spokenSo();
			await pressTo( 'Shift+Tab', onText, 'cases' );
			await on( 'Shift+Tabbed to the path', 'cases' );
			await page.keyboard.press( 'Enter' );
			await hears( up, /^cases: \d+ folders, 0 PDFs here$/ );
			const first = await on( 'With "cases" opened from the path', /, folder$/ );
			const path = await page.$eval( '.lexbunker-crumbs', ( crumbs ) => crumbs.ariaLabel );
			const listed = ( await tree( '.lexbunker-folders' ) );
			if ( path !== 'You are in: Computer, cases' || first.role !== 'button' || listed[ 0 ].role !== 'list' || listed[ 0 ].name !== 'Folders in cases' || ! listed.some( ( node ) => node.role === 'button' && node.name === 'nyscef, 11 PDFs, folder' ) ) {
				return `The path says "${ path }"; the keyboard is on a ${ first.role }; the folders are a ${ listed[ 0 ].role } named "${ listed[ 0 ].name }" holding: ${ listed.filter( ( node ) => node.role === 'button' ).map( ( node ) => node.name ).join( ' | ' ) }.`;
			}
			if ( ( await places( behind ) ) !== still ) {
				return `The dialog moved the screen: ${ still } became ${ await places( behind ) }.`;
			}
			const into = await spokenSo();
			await pressTo( 'ArrowDown', ( name ) => document.activeElement.ariaLabel?.startsWith( name ), 'forgotten' );
			await on( 'Arrowed down the folders', 'forgotten, 8 PDFs, folder' );
			await page.keyboard.press( 'Enter' );
			await hears( into, /^forgotten: 0 folders, 8 PDFs here$/ );
			await on( 'With a folder that holds no folders open', 'Folders in forgotten' );
			await pressTo( 'Tab', onSelector, `${ chooserDialog } .is-primary` );
			await on( 'Tabbed to the button', 'Add this folder · 8 PDFs' );
			const adding = await spokenSo();
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open && document.querySelectorAll( '.lexbunker-row' ).length === 8, { timeout: STEP_MS }, chooserDialog );
			await on( 'With the case added', 'Papers' );
			await hears( adding, /^The folder has been read\.$/ );
			const said = await spoken( adding );
			const heading = await page.evaluate( () => [ document.querySelector( 'h1.lexbunker-hidden' ).textContent, document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ].textContent ] );
			if ( ! said.includes( '8 files' ) || ! said.some( ( line ) => line.startsWith( 'Reading the folder' ) ) || said.filter( ( line ) => line.startsWith( 'Reading the folder' ) ).length > 2 ) {
				return `While the case was added and read, this was said: ${ said.join( ' | ' ) }.`;
			}
			if ( ! heading[ 0 ] || heading[ 0 ] !== heading[ 1 ] ) {
				return `The page's heading is "${ heading[ 0 ] }" and the open case is "${ heading[ 1 ] }".`;
			}
			return ( await places( behind ) ) === still ? true : `Adding the case moved the screen: ${ still } became ${ await places( behind ) }.`;
		} );

		await reaching( 'keys-failure', 'A failure is said at once: a folder that cannot be opened interrupts with the reason', async () => {
			const from = await spokenSo();
			// The site refuses the next folder asked for, as it does a folder that has gone.
			await page.setRequestInterception( true );
			const refuse = ( request ) => ( /lexbunker\/v1\/folders/.test( decodeURIComponent( request.url() ) )
				? request.respond( { status: 404, contentType: 'application/json', body: JSON.stringify( { message: 'That folder cannot be opened.' } ) } )
				: request.continue() );
			page.on( 'request', refuse );
			try {
				await pressTo( 'Shift+Tab', onSelector, MORE );
				await page.keyboard.press( 'Enter' );
				await pressTo( 'ArrowDown', onText, 'Add a case…' );
				await page.keyboard.press( 'Enter' );
				await page.waitForFunction( ( at ) => window.spoken.slice( at ).some( ( one ) => one.urgent ), { timeout: STEP_MS }, from );
			} finally {
				page.off( 'request', refuse );
				await page.setRequestInterception( false );
			}
			const urgent = await page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => one.urgent ).map( ( one ) => one.text ), from );
			await on( 'With the refusal showing' );
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, chooserDialog );
			await on( 'After Escape', 'More' );
			return urgent.join( ' | ' ) === 'That folder cannot be opened.' ? true : `Said at once: ${ urgent.join( ' | ' ) || 'nothing' }.`;
		} );

		await explorer( 'reread-waiting', 'A paper read before that waits for an updated reader says it is being read again and that its words can be searched, in its row, its name and the line under the list; none says "not read", and the end is said as papers read again', async () => {
			const fresh = await browser.newPage();
			try {
				await fresh.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
				// What the page says aloud, written down from before anything is drawn.
				await fresh.evaluateOnNewDocument( () => {
					window.spoken = [];
					new MutationObserver( ( changes ) => {
						for ( const change of changes ) {
							for ( const node of change.addedNodes ) {
								if ( ( node.nodeType === 1 ? node : node.parentElement )?.closest( '[role="alert"], [role="status"]' ) && node.textContent ) {
									window.spoken.push( node.textContent );
								}
							}
						}
					} ).observe( document, { childList: true, subtree: true } );
				} );
				await fresh.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
				await fresh.waitForSelector( '.lexbunker-row' );
				// The New York case, whichever case the page opened on.
				const caseId = String( await fresh.evaluate( async () => ( await ( await fetch( `${ window.lexbunker.rest }/cases`, { headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) ).json() ).find( ( one ) => /\/nyscef$/.test( one.folder ) ).id ) );
				// Every request to read a paper again is kept from the site until the screen has been looked at with every paper still waiting.
				const held = [];
				let holding = true;
				await fresh.setRequestInterception( true );
				fresh.on( 'request', ( request ) => {
					if ( holding && request.method() === 'POST' && decodeURIComponent( request.url() ).includes( '/lexbunker/v1/import/read' ) ) {
						held.push( request );
						return;
					}
					request.continue();
				} );
				const began = Date.now();
				await fresh.goto( `${ site }/?${ OLDER_READER }=${ caseId }`, { waitUntil: 'domcontentloaded' } );
				await fresh.waitForSelector( '.lexbunker-row' );
				await fresh.select( '.lexbunker-case', caseId );
				await fresh.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-flag' ) ].some( ( flag ) => flag.textContent === 'rereading' ), { timeout: STEP_MS } );
				const until = Date.now() + STEP_MS;
				while ( ! held.length && Date.now() < until ) {
					await pause( 50 );
				}
				const waiting = await fresh.evaluate( () => {
					const rows = [ ...document.querySelectorAll( '.lexbunker-row:not(.is-mail)' ) ];
					const flags = rows.map( ( row ) => row.querySelector( '.lexbunker-flag' )?.textContent || '' );
					return {
						rows: rows.length,
						again: flags.filter( ( flag ) => flag === 'rereading' ).length,
						unread: flags.filter( ( flag ) => flag === 'not read' ).length,
						name: rows.find( ( row ) => row.querySelector( '.lexbunker-flag' )?.textContent === 'rereading' )?.ariaLabel || '',
						line: document.querySelector( '.lexbunker-reading' ).textContent,
					};
				} );
				const hit = await fresh.evaluate( async ( id ) => ( await ( await fetch( `${ window.lexbunker.rest }/papers${ window.lexbunker.rest.includes( '?' ) ? '&' : '?' }case=${ id }&q=custody`, { headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) ).json() ).passages.length, caseId );
				holding = false;
				await Promise.all( held.map( ( request ) => request.continue() ) );
				if ( ! waiting.again || waiting.unread || ! /, read, and being read again after an update; its words can be searched meanwhile$/.test( waiting.name ) || ! /^Rereading after an update/.test( waiting.line ) || ! hit ) {
					return `While they wait, ${ waiting.again } of ${ waiting.rows } rows are flagged "rereading" and ${ waiting.unread } "not read"; one is said as "${ waiting.name }"; the line reads "${ waiting.line }"; a search finds ${ hit } pages.`;
				}
				await fresh.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent && ! [ ...document.querySelectorAll( '.lexbunker-flag' ) ].some( ( flag ) => flag.textContent === 'rereading' ), { timeout: OCR_WAIT_MS } );
				const said = await fresh.evaluate( () => window.spoken );
				// Progress is said as it starts and then only every so often, not once a paper: the first line, and one more for each pause the reading outlasted.
				const progress = said.filter( ( one ) => /^Rereading after an update/.test( one ) ).length;
				return said.filter( ( one ) => one === 'The papers have been read again.' ).length === 1 && ! said.includes( 'The folder has been read.' ) && progress >= 1 && progress <= 1 + Math.ceil( ( Date.now() - began ) / PROGRESS_PAUSE_MS ) ? true : `Said while the papers were read again: ${ said.join( ' | ' ) || 'nothing' }.`;
			} finally {
				await fresh.close();
			}
		}, 'Reading a case' );

		await reaching( 'contrast', `Every colour token meets WCAG AAA in the light theme and the dark: text ${ TEXT_CONTRAST }:1, controls and focus ${ PART_CONTRAST }:1`, async () => {
			const { under } = contrastCheck();
			return under.length ? `Under the minimum: ${ under.join( ', ' ) }.` : true;
		} );

		/* ---- Mail: found, ticked, read and removed on screen, from the made-up store ---- */

		const mailDialog = '.lexbunker-mail';
		const mailNote = () => page.$eval( `${ mailDialog } .lexbunker-mail-note`, ( note ) => note.textContent );
		const countNow = () => page.$eval( '.lexbunker-count', ( count ) => count.textContent );
		await explorer( 'mail-screen', 'By keys alone: the bar\'s Mail button opens a named dialog on the address, finds the messages, one button ticks all that can be added and unticks them, the arrows walk them and Space ticks one, and only that one is added, with the PDF sent with it; it is read in the PDF\'s place and removed again, after a question that Escape answers by keeping it', async () => {
			await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForSelector( '.lexbunker-row' );
			await pick( 'Jane Q Roe v. John Q Public', 11 );
			// A key first, as by keys alone: a ring follows the keyboard, and focus moved by a script alone is not always the keyboard's.
			await page.keyboard.press( 'Shift' );
			await page.focus( '.lexbunker-mail-open' );
			await on( 'On the Mail button of the bar', 'Mail' );
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( `${ mailDialog }[open]` );
			const named = await dialogName( mailDialog );
			if ( named.role !== 'dialog' || named.name !== 'Mail for Jane Q Roe v. John Q Public' ) {
				return `The dialog is a ${ named.role } named "${ named.name }".`;
			}
			await on( 'With the dialog open', 'Address' );
			await page.keyboard.type( 'Sam@Poe-Law.example' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), { timeout: STEP_MS }, mailDialog );
			const rows = await page.$$eval( `${ mailDialog } .lexbunker-found-row`, ( nodes ) => nodes.map( ( row ) => `${ row.querySelector( 'input' ).disabled ? 'cannot' : 'can' } ${ row.querySelector( '.lexbunker-found-subject' ).textContent } [${ row.querySelector( '.lexbunker-found-flag' ).textContent }]` ) );
			const want = [
				'cannot Call me [not downloaded in Mail]',
				'can Exhibits for the hearing [2 attachments, not downloaded in Mail]',
				'can Adjournment []',
				'can Re: Hearing on the motion []',
				'can Hearing on the motion [2 attachments]',
				'can Retainer []',
			];
			if ( rows.join( ' | ' ) !== want.join( ' | ' ) ) {
				return `The messages found are listed as: ${ rows.join( ' | ' ) }.`;
			}
			if ( await page.$eval( `${ mailDialog } .is-primary`, ( button ) => `${ button.textContent } ${ button.disabled }` ) !== 'Add messages true' ) {
				return 'With nothing ticked, the dialog offers to add.';
			}
			// Beside the button that adds, and read out with it: who else can read a message once it is in the case.
			const reads = await page.$eval( `${ mailDialog } .is-primary`, ( button ) => {
				const said = document.getElementById( button.getAttribute( 'aria-describedby' ) );
				return said && said.getBoundingClientRect().height > 0 && said.compareDocumentPosition( button ) & Node.DOCUMENT_POSITION_FOLLOWING ? said.textContent : '';
			} );
			if ( ! /an agent/.test( reads ) || ! /hosted agent reads goes to the company that runs it/.test( reads ) || ! /your own lawyer/.test( reads ) ) {
				return `Above "Add messages" the dialog says of who can read them: "${ reads }".`;
			}
			// Before the list, one button ticks every message that can be added and then unticks them; the one not downloaded is left alone.
			const tickedNow = () => page.evaluate( ( selector ) => {
				const dialog = document.querySelector( selector );
				const boxes = [ ...dialog.querySelectorAll( '.lexbunker-found-row input' ) ];
				return `${ document.activeElement.textContent } | ${ dialog.querySelector( '.is-primary' ).textContent } ${ dialog.querySelector( '.is-primary' ).disabled } | ${ boxes.filter( ( box ) => box.checked ).length } ticked, the first ${ boxes[ 0 ].checked || ! boxes[ 0 ].disabled ? 'changed' : 'left' }`;
			}, mailDialog );
			await pressTo( 'Tab', onText, 'Tick all 5 messages listed that can be added', VIEWER_PRESSES );
			const tickAll = [ await tickedNow() ];
			for ( let press = 0; press < 2; press++ ) {
				await page.keyboard.press( 'Enter' );
				tickAll.push( await tickedNow() );
			}
			const wantAll = [
				'Tick all 5 messages listed that can be added | Add messages true | 0 ticked, the first left',
				'Untick all 5 messages | Add 5 messages false | 5 ticked, the first left',
				'Tick all 5 messages listed that can be added | Add messages true | 0 ticked, the first left',
			];
			if ( tickAll.join( ' / ' ) !== wantAll.join( ' / ' ) ) {
				return `The button above the list, before it is pressed, after once and after twice: ${ tickAll.join( ' / ' ) }.`;
			}
			// One stop for Tab in the list, on the first message that can be ticked; the arrows go on from there.
			await pressTo( 'Tab', onSelector, `${ mailDialog } .lexbunker-found input`, VIEWER_PRESSES );
			await on( 'Tabbed into the messages', /Exhibits for the hearing/ );
			for ( let down = 0; down < 3; down++ ) {
				await page.keyboard.press( 'ArrowDown' );
			}
			await on( 'Three messages down', /14:32\s*Sam Poe to Jane Q Roe\s*Hearing on the motion/ );
			await page.keyboard.press( 'Space' );
			// The dialog as it stands with one message ticked, in a wide window and a narrow one, kept to look at; in neither may it run off its own side.
			for ( const [ name, width, height ] of [ [ 'mail-dialog.png', 1280, 800 ], [ 'mail-dialog-narrow.png', 375, 700 ] ] ) {
				await page.setViewport( { width, height, deviceScaleFactor: 1 } );
				await page.screenshot( { path: resolve( out, name ) } );
				const over = await page.$eval( mailDialog, ( dialog ) => [ dialog, ...dialog.querySelectorAll( '.lexbunker-found, .lexbunker-found-row' ) ].filter( ( node ) => node.scrollWidth > node.clientWidth + 1 ).length );
				if ( over ) {
					await page.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
					return `In a window ${ width } wide, ${ over } of the dialog's parts run off their side.`;
				}
			}
			await page.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
			await pressTo( 'Tab', onText, 'Add 1 message' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( ( selector ) => /1 message added to this case/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), { timeout: STEP_MS }, mailDialog );
			const after = await page.$$eval( `${ mailDialog } .lexbunker-found-row`, ( nodes ) => nodes.filter( ( row ) => /in this case/.test( row.textContent ) ).map( ( row ) => row.querySelector( '.lexbunker-found-subject' ).textContent ).join( ', ' ) );
			if ( after !== 'Hearing on the motion' ) {
				return `After adding one, the dialog marks as in the case: ${ after || 'none' }; it says "${ await mailNote() }".`;
			}
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, mailDialog );
			await on( 'After Escape', 'Mail' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-row.is-mail' ), { timeout: STEP_MS } );
			if ( ( await countNow() ) !== '12 files, 1 message' ) {
				return `With one message and its PDF added, the list counts "${ await countNow() }".`;
			}
			// The message is read where a PDF is, and its PDF opens from it.
			await page.click( '.lexbunker-row.is-mail' );
			await page.waitForFunction( () => /courthouse at nine/.test( document.querySelector( '.lexbunker-message-text' ).textContent ), { timeout: STEP_MS } );
			const read = await page.evaluate( () => {
				const message = document.querySelector( '.lexbunker-message' );
				const frame = document.querySelector( '.lexbunker-viewer' );
				return {
					row: document.querySelector( '.lexbunker-row.is-mail' ).ariaLabel,
					name: message.ariaLabel,
					subject: message.querySelector( 'h2' ).textContent,
					starts: message.querySelector( '.lexbunker-message-text' ).textContent.split( '\n' )[ 0 ],
					attached: [ ...message.querySelectorAll( '.lexbunker-message-attached li' ) ].map( ( item ) => item.textContent.trim() ).join( ' | ' ),
					frame: frame.offsetParent ? 'showing' : 'away',
					under: document.querySelector( '.lexbunker-opened' ).textContent,
				};
			} );
			const wanted = {
				row: 'Email from Sam Poe, Hearing on the motion, sent March 10, 2031',
				name: 'Email from Sam Poe to Jane Q Roe, March 10, 2031, re: Hearing on the motion',
				subject: 'Hearing on the motion',
				starts: 'From: Sam Poe <sam@poe-law.example>',
				attached: 'Proposed order.pdf | notes.docx not a PDF, so not kept',
				frame: 'away',
				under: 'Email from Sam Poe · 2031-03-10 · Hearing on the motion',
			};
			for ( const [ what, value ] of Object.entries( wanted ) ) {
				if ( read[ what ] !== value ) {
					return `Opened, the message's ${ what } is "${ read[ what ] }", not "${ value }".`;
				}
			}
			await page.click( '.lexbunker-message-attached button' );
			await page.waitForFunction( () => /\/file\/\d+/.test( document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) || '' ) && document.querySelector( '.lexbunker-message' ).hidden, { timeout: STEP_MS } );
			const pdf = await page.evaluate( () => document.getElementById( document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' ) )?.ariaLabel || '' );
			if ( pdf !== 'Proposed order, attached to an email, 1 page' ) {
				return `Pressing the PDF's name chose the row "${ pdf }".`;
			}
			// What an agent holds is an application password: it reads the message added, and is refused the mailbox.
			const asked = await page.evaluate( async () => {
				const { rest, nonce, connect } = window.lexbunker;
				const signed = { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' };
				const made = await ( await fetch( connect.passwords, { method: 'POST', headers: signed, body: JSON.stringify( { name: 'scorecard mail' } ) } ) ).json();
				const basic = { Authorization: 'Basic ' + btoa( `${ connect.user }:${ made.password }` ), 'Content-Type': 'application/json' };
				const mark = rest.includes( '?' ) ? '&' : '?';
				const caseId = document.querySelector( '.lexbunker-case' ).value;
				const find = `${ rest }/mail/find${ mark }case=${ caseId }&address=sam@poe-law.example`;
				const as = async ( headers, url, options = {} ) => ( await fetch( url, { credentials: 'omit', headers, ...options } ) ).status;
				const said = {
					find: await as( basic, find ),
					add: await as( basic, `${ rest }/mail/add`, { method: 'POST', body: JSON.stringify( { case: Number( caseId ), ids: [ 1003 ] } ) } ),
					papers: await as( basic, `${ rest }/papers${ mark }case=${ caseId }` ),
					person: ( await fetch( find, { headers: signed } ) ).status,
				};
				await fetch( `${ connect.passwords }/${ made.uuid }`, { method: 'DELETE', headers: signed } );
				return said;
			} );
			if ( JSON.stringify( asked ) !== JSON.stringify( { find: 403, add: 403, papers: 200, person: 200 } ) ) {
				return `With an application password the mailbox answered ${ JSON.stringify( asked ) }.`;
			}
			await page.click( '.lexbunker-row.is-mail' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-message' ).hidden && /courthouse at nine/.test( document.querySelector( '.lexbunker-message-text' ).textContent ), { timeout: STEP_MS } );
			await page.screenshot( { path: resolve( out, 'mail.png' ) } );
			// Removed by keys alone. The question is asked in a dialog of the page's own, never the browser's: Escape keeps the message, and the second time "Remove it" takes it.
			let browserAsked = '';
			const browserAsks = ( box ) => {
				browserAsked = box.message();
				box.dismiss();
			};
			page.on( 'dialog', browserAsks );
			const question = () => page.evaluate( () => {
				const dialog = document.querySelector( '.lexbunker-ask' );
				const text = ( attribute ) => document.getElementById( dialog.getAttribute( attribute ) )?.textContent;
				return dialog.matches( ':modal' ) ? `${ text( 'aria-labelledby' ) } | ${ text( 'aria-describedby' ) } | ${ [ ...dialog.querySelectorAll( 'button' ) ].map( ( button ) => button.textContent ).join( ', ' ) }` : 'no question';
			} );
			const files = () => page.$eval( '.lexbunker-count', ( node ) => node.textContent );
			const held = await files();
			await pressTo( 'Tab', onText, 'Remove from this case', VIEWER_PRESSES );
			await page.keyboard.press( 'Enter' );
			const removal = await question();
			if ( removal !== 'Remove this message from the case? | The message and the PDF that came with it leave this case, and this site deletes its copies of them. Nothing in Apple Mail changes, so the message can be added again while it is still there. | Keep it, Remove it' ) {
				return `Enter on "Remove from this case" asked: ${ removal }.`;
			}
			await on( 'With the question asked', 'Keep it' );
			await page.screenshot( { path: resolve( out, 'mail-remove.png' ) } );
			await page.keyboard.press( 'Escape' );
			await on( 'After Escape on the question', 'Remove from this case' );
			const kept = `${ await question() }, ${ await files() }, ${ await page.$$eval( '.lexbunker-row.is-mail', ( rows ) => rows.length ) } message`;
			if ( kept !== `no question, ${ held }, 1 message` ) {
				return `After Escape on the question the screen shows: ${ kept }.`;
			}
			await page.keyboard.press( 'Enter' );
			await on( 'With the question asked again', 'Keep it' );
			await page.keyboard.press( 'Tab' );
			await on( 'One Tab past "Keep it"', 'Remove it' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-count' ).textContent === '11 files', { timeout: STEP_MS } );
			page.off( 'dialog', browserAsks );
			const left = await page.evaluate( () => ( {
				messages: document.querySelectorAll( '.lexbunker-row.is-mail' ).length,
				view: document.querySelector( '.lexbunker-message' ).hidden ? 'away' : 'still showing',
				on: document.activeElement.className,
				question: document.querySelector( '.lexbunker-ask' ).open ? 'open' : 'closed',
				said: [ ...document.querySelectorAll( '[role="status"]' ) ].some( ( place ) => ! place.closest( 'dialog' ) && place.textContent.includes( 'The message was removed from this case.' ) ),
			} ) );
			return left.messages === 0 && left.view === 'away' && left.on === 'lexbunker-list' && left.question === 'closed' && left.said && ! browserAsked
				? true
				: `Removed, the list holds ${ left.messages } messages, the message view is ${ left.view }, the keyboard is on ${ left.on }, the question is ${ left.question }, the removal was ${ left.said ? 'said' : 'not said' }${ browserAsked ? `, and the browser asked "${ browserAsked }"` : '' }.`;
		}, 'Mail' );

		await explorer( 'mail-kept-view', 'By keys alone: "Kept addresses" shows a view of its own in the Mail dialog, headed and with nothing that finds messages; each address is an item of a list that says what the case holds of it; two addresses at once are refused at the field; a mistyped one is kept, looked for at once and said to match nothing; "Update all" says what each row came to; a role box is named with its address; "Stop keeping" says the messages added stay; and the way back puts the keyboard on the button that led there', async () => {
			const MISTYPED = 'smm@poe-law.example';
			await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForSelector( '.lexbunker-row' );
			await pick( 'Jane Q Roe v. John Q Public', 11 );
			// The address the search before this one was for is kept, and chosen, the case is updated by the page itself: what it added is what the view then says.
			// Null when the status bar said it; otherwise what it says, which may be nothing at all, and that is a failure too.
			const auto = await page.waitForFunction( () => /^Mail: 5 added$/.test( document.querySelector( '.lexbunker-mailed' )?.textContent || '' ), { timeout: STEP_MS } ).then( () => null, async () => page.$eval( '.lexbunker-mailed', ( line ) => line.textContent ) );
			if ( null !== auto ) {
				return `Chosen, the case was not updated by itself: the status bar says "${ auto }", not "Mail: 5 added".`;
			}
			const noteIs = ( pattern ) => page.waitForFunction( ( selector, source ) => new RegExp( source ).test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), { timeout: STEP_MS }, mailDialog, pattern.source ).catch( async () => {
				throw new Error( `The note under the dialog says "${ await page.$eval( `${ mailDialog } .lexbunker-mail-note`, ( note ) => note.textContent ) }", not ${ pattern }.` );
			} );
			/** What the dialog shows, by the parts that tell the two views apart, and the rows of the list. */
			const viewNow = () => page.evaluate( ( selector ) => {
				const dialog = document.querySelector( selector );
				const seen = ( part ) => !! dialog.querySelector( part )?.getClientRects().length;
				return {
					finding: [ '#lexbunker-mail-address', '.lexbunker-found', '.lexbunker-mail-reads', '.is-primary', '.lexbunker-mail-update' ].filter( seen ).length,
					kept: [ '.lexbunker-kept-title', '.lexbunker-kept-add', '.lexbunker-kept-list', '.lexbunker-kept-choices' ].filter( seen ).length,
					described: document.getElementById( dialog.getAttribute( 'aria-describedby' ) ).textContent,
					count: dialog.querySelector( '.lexbunker-kept-count' ).textContent,
					rows: [ ...dialog.querySelectorAll( '.lexbunker-kept-row' ) ].map( ( row ) => [ ...row.querySelector( '.lexbunker-kept-who' ).children ].map( ( line ) => line.textContent.trim() ).join( ' | ' ) ),
				};
			}, mailDialog );
			await page.keyboard.press( 'Shift' );
			await page.focus( '.lexbunker-mail-open' );
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( `${ mailDialog }[open]` );
			await pressTo( 'Tab', onText, 'Kept addresses', VIEWER_PRESSES );
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( `${ mailDialog } .lexbunker-kept-row` );
			const entered = await on( 'With the kept addresses shown', 'Kept addresses' );
			if ( entered.role !== 'heading' ) {
				return `Shown, the keyboard is on a ${ entered.role }, not the view's heading.`;
			}
			const first = await viewNow();
			if ( first.finding || first.kept !== 4 || ! /stop keeping an address, the messages already added stay in this case/.test( first.described ) || ! /an agent, it can read every message added/.test( first.described ) ) {
				return `The view shows ${ first.finding } of the parts that find messages and ${ first.kept } of its own four, and the dialog is described as: "${ first.described }".`;
			}
			// Six in Mail and one of them not downloaded, so five were added and the row says one more is held there: it does not say the case is up to date.
			if ( first.rows.length !== 1 || ! /^sam@poe-law\.example \| 5 messages in this case, the newest from March \d+, 2031\. \| Mail held 6 on \w+ \d+, \d{4}, 1 more than this case holds\.$/.test( first.rows[ 0 ] ) || first.count !== '1 address.' ) {
				return `The list says "${ first.count }" and holds: ${ first.rows.join( ' / ' ) }.`;
			}
			const listed = ( await tree( `${ mailDialog } .lexbunker-kept-list` ) ).filter( ( node ) => [ 'list', 'listitem', 'checkbox', 'button', 'group' ].includes( node.role ) ).map( ( node ) => `${ node.role } ${ node.name || '' }`.trim() );
			const wantListed = [ 'list Kept addresses', 'listitem', 'group Mail where it is sam@poe-law.example', 'checkbox From sam@poe-law.example', 'checkbox To sam@poe-law.example', 'checkbox Cc sam@poe-law.example', 'button Update sam@poe-law.example', 'button Stop keeping sam@poe-law.example' ];
			if ( listed.join( ' | ' ) !== wantListed.join( ' | ' ) ) {
				return `A screen reader finds in the list: ${ listed.join( ' | ' ) }.`;
			}
			// Two addresses at once: the site refuses, and the field says why and keeps the keyboard.
			await page.keyboard.press( 'Tab' );
			await on( 'One Tab on from the heading', 'Address to keep up to date' );
			const both = 'a@roe.example, b@roe.example';
			await page.keyboard.type( both );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-kept-refused` ).textContent, { timeout: STEP_MS }, mailDialog );
			const refused = await page.evaluate( () => {
				const field = document.activeElement;
				return `${ field.id } ${ field.ariaInvalid } ${ document.getElementById( field.getAttribute( 'aria-describedby' ) )?.textContent }`;
			} );
			if ( refused !== 'lexbunker-kept-field true Give one address, or @ and a domain for everyone there.' ) {
				return `Two addresses typed, the field is: ${ refused }.`;
			}
			for ( let back = 0; back < both.length; back++ ) {
				await page.keyboard.press( 'Backspace' );
			}
			// One that is in nobody's mail, with "Add its mail now" ticked as it begins: kept, looked for, and said to match nothing.
			await page.keyboard.type( MISTYPED );
			await page.keyboard.press( 'Enter' );
			await noteIs( /^smm@poe-law\.example is kept\. Nothing new to add\.$/ );
			await page.waitForFunction( ( selector ) => /Check the spelling/.test( document.querySelector( `${ selector } .lexbunker-kept-list` ).textContent ), { timeout: STEP_MS }, mailDialog );
			const second = await viewNow();
			if ( second.count !== '2 addresses. Mail held nothing for 1 of them when it was last looked through.' || ! /^smm@poe-law\.example \| No message in this case\. \| Mail held nothing for it on \w+ \d+, \d{4}\. Check the spelling\. Nothing new to add\.$/.test( second.rows[ 1 ] || '' ) ) {
				return `With a mistyped address kept, the list says "${ second.count }" and holds: ${ second.rows.join( ' / ' ) }.`;
			}
			await on( 'With the address kept', 'Address to keep up to date' );
			// Every address at once: each row says what it came to, and the line under the list what they came to together.
			await pressTo( 'Tab', onText, 'Update all', 2 * VIEWER_PRESSES );
			await page.keyboard.press( 'Enter' );
			await noteIs( /^Added 0 new from 2 addresses\. Already in the case: 5\.$/ );
			await page.waitForFunction( ( selector ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-kept-did` ) ].every( ( did ) => / Nothing new to add\.$|^Nothing new to add\.$/.test( did.textContent ) ), { timeout: STEP_MS }, mailDialog );
			const third = await viewNow();
			if ( ! /^sam@poe-law\.example \| 5 messages in this case, the newest from March \d+, 2031\. \| Mail held 6 on \w+ \d+, \d{4}, 1 more than this case holds\. Nothing new to add\.$/.test( third.rows[ 0 ] ) || ! / Nothing new to add\.$/.test( third.rows[ 1 ] ) ) {
				return `After "Update all" the rows say: ${ third.rows.join( ' / ' ) }.`;
			}
			await on( 'After "Update all"', 'Update all' );
			// A role is a property of its row: the box is named with the address, and unticking it leaves the keyboard on it.
			await pressTo( 'Shift+Tab', () => document.activeElement.value === 'cc' && document.activeElement.closest( '.lexbunker-kept-row' )?.textContent.startsWith( 'smm@' ), '', 2 * VIEWER_PRESSES );
			await on( 'Back on the mistyped address\'s roles', 'Cc smm@poe-law.example' );
			await page.keyboard.press( 'Space' );
			await noteIs( /^smm@poe-law\.example: mail where it is From or To is now kept up to date\.$/ );
			const unticked = await on( 'With Cc unticked', 'Cc smm@poe-law.example' );
			if ( await page.evaluate( () => document.activeElement.checked ) ) {
				return `Space left "${ unticked.name }" ticked.`;
			}
			await page.keyboard.press( 'Tab' );
			await on( 'One Tab on from the roles', 'Update smm@poe-law.example' );
			await page.keyboard.press( 'Tab' );
			await on( 'Two Tabs on from the roles', 'Stop keeping smm@poe-law.example' );
			const stays = await page.evaluate( () => document.getElementById( document.activeElement.getAttribute( 'aria-describedby' ) )?.textContent || '' );
			if ( ! /the messages already added stay in this case/.test( stays ) ) {
				return `"Stop keeping" is described as: "${ stays }".`;
			}
			// It asks first, with the keyboard on "Keep it": Escape leaves the address kept and the keyboard on the button.
			const asking = () => page.evaluate( () => {
				const dialog = document.querySelector( '.lexbunker-ask' );
				const text = ( attribute ) => document.getElementById( dialog.getAttribute( attribute ) )?.textContent;
				return dialog.matches( ':modal' ) ? `${ text( 'aria-labelledby' ) } | ${ text( 'aria-describedby' ) } | ${ [ ...dialog.querySelectorAll( 'button' ) ].map( ( button ) => button.textContent ).join( ', ' ) }` : 'no question';
			} );
			const keptCount = () => page.$$eval( '.lexbunker-kept-row', ( rows ) => rows.length );
			const keptBefore = await keptCount();
			await page.keyboard.press( 'Enter' );
			const stopAsked = await asking();
			if ( stopAsked !== 'Stop keeping smm@poe-law.example up to date? | Nothing is deleted. The messages already added stay in this case. Later updates stop fetching mail for this address. | Keep it, Stop keeping it' ) {
				return `Enter on "Stop keeping" asked: ${ stopAsked }.`;
			}
			await on( 'With the question asked', 'Keep it' );
			await page.keyboard.press( 'Escape' );
			await on( 'After Escape on the question', 'Stop keeping smm@poe-law.example' );
			if ( await asking() !== 'no question' || await keptCount() !== keptBefore ) {
				return `After Escape on the question, ${ await keptCount() } of ${ keptBefore } addresses are kept.`;
			}
			await page.keyboard.press( 'Enter' );
			await on( 'With the question asked again', 'Keep it' );
			await page.keyboard.press( 'Tab' );
			await on( 'One Tab past "Keep it"', 'Stop keeping it' );
			await page.keyboard.press( 'Enter' );
			await noteIs( /^smm@poe-law\.example is no longer kept up to date\. Its messages already added stay in this case\.$/ );
			await on( 'With the address no longer kept', 'Stop keeping sam@poe-law.example' );
			if ( ( await viewNow() ).count !== '1 address.' ) {
				return `With one of two addresses no longer kept, the list says "${ ( await viewNow() ).count }".`;
			}
			// The way back: what finds messages is shown again, and the keyboard is on the button that led here.
			await pressTo( 'Tab', onText, 'Back to finding messages', VIEWER_PRESSES );
			await page.keyboard.press( 'Enter' );
			await on( 'Back where messages are found', 'Kept addresses' );
			const back = await viewNow();
			if ( back.finding !== 5 || back.kept || ! /^Find mail to or from an address/.test( back.described ) ) {
				return `Back, the dialog shows ${ back.finding } of the five parts that find messages and ${ back.kept } of the kept addresses', and is described as: "${ back.described }".`;
			}
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, mailDialog );
			await on( 'After Escape', 'Mail' );
			// The case is left as it was found: the messages "Update all" added are taken out again.
			await page.evaluate( async () => {
				const { rest, nonce } = window.lexbunker;
				const mark = rest.includes( '?' ) ? '&' : '?';
				const signed = { 'X-WP-Nonce': nonce };
				const { papers } = await ( await fetch( `${ rest }/papers${ mark }case=${ document.querySelector( '.lexbunker-case' ).value }`, { headers: signed } ) ).json();
				for ( const paper of papers.filter( ( one ) => one.mail ) ) {
					await fetch( `${ rest }/mail/${ paper.id }`, { method: 'DELETE', headers: signed } );
				}
			} );
			await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForSelector( '.lexbunker-row' );
			await pick( 'Jane Q Roe v. John Q Public', 11 );
			return ( await countNow() ) === '11 files' ? true : `With the added messages taken out again, the list counts "${ await countNow() }".`;
		}, 'Mail' );

		await explorer( 'mail-busy', 'While messages are being added no button of the Mail dialog begins other work, ticking another message does not offer to add again, and the messages go to the site once; closed meanwhile and opened for another case, the dialog is left as that case\'s when the answer comes', async () => {
			await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForSelector( '.lexbunker-row' );
			await pick( 'Jane Q Roe v. John Q Public', 11 );
			const first = await page.$eval( '.lexbunker-case', ( select ) => select.value );
			// The site's answer to an adding is kept back until it is let go, so the page can be looked at while it waits; what was sent is written down.
			await page.evaluate( () => {
				const ask = window.fetch;
				window.adding = { sent: [], letGo: null };
				window.fetch = async ( url, options ) => {
					const answer = await ask( url, options );
					if ( /\/mail\/add/.test( decodeURIComponent( String( url ) ) ) ) {
						window.adding.sent.push( JSON.parse( options.body ).case );
						await new Promise( ( letGo ) => ( window.adding.letGo = letGo ) );
					}
					return answer;
				};
			} );
			const buttons = () => page.evaluate( ( selector ) => {
				const dialog = document.querySelector( selector );
				const off = ( text ) => ( [ ...dialog.querySelectorAll( 'button' ) ].find( ( button ) => button.textContent.startsWith( text ) ).disabled ? 'waits' : 'can be pressed' );
				return `Find ${ off( 'Find messages' ) }, Add ${ off( 'Add' ) }, Update ${ off( 'Update' ) }, Kept addresses ${ off( 'Kept addresses' ) }`;
			}, mailDialog );
			try {
				await page.click( '.lexbunker-mail-open' );
				await page.waitForSelector( `${ mailDialog }[open]` );
				await page.keyboard.type( 'Sam@Poe-Law.example' );
				await page.keyboard.press( 'Enter' );
				await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), { timeout: STEP_MS }, mailDialog );
				const tick = ( at ) => page.evaluate( ( selector, which ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-found-row input:not(:disabled)` ) ][ which ].click(), mailDialog, at );
				await tick( 4 );
				await page.click( `${ mailDialog } .is-primary` );
				await page.waitForFunction( () => window.adding.sent.length === 1 && window.adding.letGo, { timeout: STEP_MS } );
				// Another message ticked while the first is added.
				await tick( 3 );
				const waiting = await buttons();
				if ( waiting !== 'Find waits, Add waits, Update waits, Kept addresses waits' ) {
					return `While a message is being added: ${ waiting }.`;
				}
				// Closed while it adds, and opened for another case.
				await page.keyboard.press( 'Escape' );
				await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, {}, mailDialog );
				await page.evaluate( ( was ) => {
					const select = document.querySelector( '.lexbunker-case' );
					select.value = [ ...select.options ].find( ( option ) => option.value !== was ).value;
					select.dispatchEvent( new Event( 'change' ) );
				}, first );
				await page.waitForFunction( ( was ) => document.querySelector( '.lexbunker-case' ).value !== was && document.querySelector( '.lexbunker-row' ), { timeout: STEP_MS }, first );
				await quiet();
				await page.click( '.lexbunker-mail-open' );
				await page.waitForSelector( `${ mailDialog }[open]` );
				await quiet();
				const before = await page.evaluate( ( selector ) => document.querySelector( selector ).innerText, mailDialog );
				await page.evaluate( () => window.adding.letGo() );
				await quiet();
				await pause( QUIET_MS );
				const after = await page.evaluate( ( selector ) => document.querySelector( selector ).innerText, mailDialog );
				const sent = await page.evaluate( () => window.adding.sent.join( ',' ) );
				if ( sent !== first ) {
					return `The adding was sent for the cases ${ sent }, where one sending for case ${ first } was wanted.`;
				}
				if ( after !== before || ( await buttons() ) !== 'Find can be pressed, Add waits, Update can be pressed, Kept addresses can be pressed' ) {
					return `Opened for another case, the dialog changed when the first case's answer came, or its buttons wait (${ await buttons() }). It read: ${ after.replace( /\s+/g, ' ' ).slice( 0, 300 ) }`;
				}
				await page.keyboard.press( 'Escape' );
				return true;
			} finally {
				// The case is left as it was found: the message added is taken out again.
				await page.evaluate( async ( was ) => {
					window.adding?.letGo?.();
					const { rest, nonce } = window.lexbunker;
					const mark = rest.includes( '?' ) ? '&' : '?';
					const signed = { 'X-WP-Nonce': nonce };
					const { papers } = await ( await fetch( `${ rest }/papers${ mark }case=${ was }`, { headers: signed } ) ).json();
					for ( const paper of papers.filter( ( one ) => one.mail ) ) {
						await fetch( `${ rest }/mail/${ paper.id }`, { method: 'DELETE', headers: signed } );
					}
				}, first ).catch( () => {} );
				await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
				await page.waitForSelector( '.lexbunker-row' );
				await pick( 'Jane Q Roe v. John Q Public', 11 );
			}
		}, 'Mail' );

		/* ---- What an agent has read: the mark lit, the line beside it, and the list ---- */

		await explorer( 'reads-screen', 'An answer given over MCP lights the mark\'s slots within one ask and writes what was read beside it; the slots are lit and still for someone who asked for less movement, go dark when the reading stops, and the line opens a named list whose page opens the paper at that page and which is cleared from inside it; what the screen itself reads lights nothing', async () => {
			const signed = ( method, query = '' ) => page.evaluate( async ( how, asked ) => {
				const { rest, nonce } = window.lexbunker;
				const response = await fetch( `${ rest }/reads${ asked ? ( rest.includes( '?' ) ? '&' : '?' ) + asked : '' }`, { method: how, headers: { 'X-WP-Nonce': nonce } } );
				return { status: response.status, body: await response.json() };
			}, method, query );
			// The slots are the mark's red, which is a lighter red on the dark screen: red is the most of the colour by a clear margin either way.
			const isRed = ( colour ) => {
				const [ r, g, b ] = ( colour.match( /\d+/g ) || [] ).map( Number );
				return r > 150 && r - g > 60 && r - b > 60;
			};
			const bar = () => page.evaluate( () => {
				const holder = document.querySelector( '.lexbunker-agent' );
				const line = holder.querySelector( '.lexbunker-agent-line' );
				const slots = [ ...holder.querySelectorAll( '.lexbunker-slot' ) ].map( ( slot ) => getComputedStyle( slot ) );
				return {
					reading: holder.classList.contains( 'is-reading' ),
					line: line.hidden ? null : line.textContent,
					sweeps: slots.map( ( style ) => style.animationName ).join( ' ' ),
					lit: slots.map( ( style ) => style.opacity ).join( ' ' ),
					red: slots[ 0 ].fill,
				};
			} );
			await signed( 'DELETE' );
			await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForSelector( '.lexbunker-row' );
			await pick( 'Jane Q Roe v. John Q Public', 11 );
			// What the screen itself reads is not an agent's reading: a paper opened and a search made here leave the bar as it was.
			await page.click( '.lexbunker-row' );
			await page.evaluate( async () => {
				const { rest, nonce } = window.lexbunker;
				await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }&q=custody`, { headers: { 'X-WP-Nonce': nonce } } );
			} );
			await pause( READS_ASK_MS + 500 );
			const idle = await bar();
			if ( idle.reading || idle.line !== null || idle.lit !== '0 0 0' || ( await signed( 'GET' ) ).body.kept !== 0 ) {
				return `With nothing read by an agent the bar is ${ JSON.stringify( idle ) }.`;
			}
			await page.screenshot( { path: resolve( out, 'reads-idle.png' ) } );
			// A paper of more than one page, in whichever case holds one, so that opening it at its page can be told from opening it.
			const long = await page.evaluate( async () => {
				const { rest, nonce } = window.lexbunker;
				const ask = async ( path ) => ( await fetch( rest + path, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
				const mark = rest.includes( '?' ) ? '&' : '?';
				for ( const held of await ask( '/cases' ) ) {
					const paper = ( await ask( `/papers${ mark }case=${ held.id }` ) ).papers.find( ( one ) => one.pages > 1 && ! one.mail && ! one.missing );
					if ( paper ) {
						return { case: held.id, name: held.name, here: String( held.id ) === document.querySelector( '.lexbunker-case' ).value, id: paper.id, number: paper.number, file: paper.file, cite: paper.cite };
					}
				}
				return null;
			} );
			if ( ! long ) {
				return 'No made-up case holds a paper of more than one page to read.';
			}
			const call = ( name, args ) => [ 'tools/call', { name, arguments: args } ];
			const answers = await mcp( [
				call( 'lexbunker-search', { case: String( long.case ), query: 'the' } ),
				call( 'lexbunker-document', { case: String( long.case ), page: 2, ...( long.number === null ? { file: long.file } : { number: long.number } ) } ),
			] );
			const page2 = JSON.parse( answers[ 2 ]?.body?.result?.content?.[ 0 ]?.text || '{}' );
			if ( ! page2.cite ) {
				return `The document tool answered ${ JSON.stringify( answers[ 2 ]?.body ).slice( 0, 160 ) }.`;
			}
			try {
				await page.waitForFunction( () => document.querySelector( '.lexbunker-agent.is-reading' ), { timeout: READS_ASK_MS + 2000 } );
			} catch ( e ) {
				return `${ ( READS_ASK_MS + 2000 ) / 1000 } s after an answer over MCP the bar is ${ JSON.stringify( await bar() ) }.`;
			}
			const lit = await bar();
			if ( lit.line !== `Your agent is reading ${ page2.cite }` || lit.sweeps !== 'lexbunker-slot-1 lexbunker-slot-2 lexbunker-slot-3' || ! isRed( lit.red ) ) {
				return `While the agent reads the bar is ${ JSON.stringify( lit ) }.`;
			}
			// Mid-pass, with every slot lit.
			await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-slot' ) ].every( ( slot ) => Number( getComputedStyle( slot ).opacity ) > 0.9 ), { timeout: STEP_MS } );
			await page.screenshot( { path: resolve( out, 'reads-active.png' ) } );
			await page.emulateMediaFeatures( [ { name: 'prefers-reduced-motion', value: 'reduce' } ] );
			const still = await bar();
			await page.emulateMediaFeatures( [] );
			if ( ! still.reading || still.sweeps !== 'none none none' || still.lit !== '1 1 1' ) {
				return `Asked for less movement, the bar is ${ JSON.stringify( still ) }.`;
			}
			try {
				await page.waitForFunction( () => ! document.querySelector( '.lexbunker-agent.is-reading' ), { timeout: READS_DARK_MS } );
			} catch ( e ) {
				return `${ READS_DARK_MS / 1000 } s after the answer the mark is still lit.`;
			}
			const dark = await bar();
			if ( dark.line !== 'Your agent last read less than a minute ago' || dark.lit !== '0 0 0' ) {
				return `After the reading stopped the bar is ${ JSON.stringify( dark ) }.`;
			}
			// The line is a button: Enter on it opens the list, named by its heading, with the keyboard on Close.
			await page.focus( '.lexbunker-agent-line' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-reads[open] .lexbunker-reads-row' ), { timeout: STEP_MS } );
			const listed = await page.evaluate( () => {
				const dialog = document.querySelector( '.lexbunker-reads' );
				return {
					name: document.getElementById( dialog.getAttribute( 'aria-labelledby' ) )?.textContent,
					on: document.activeElement.textContent,
					rows: [ ...dialog.querySelectorAll( '.lexbunker-reads-row' ) ].map( ( row ) => `${ row.children[ 1 ].tagName } ${ row.children[ 1 ].textContent } | ${ row.children[ 2 ].textContent }` ),
					wide: dialog.scrollWidth > dialog.clientWidth || document.documentElement.scrollWidth > window.innerWidth,
				};
			} );
			// A line says what was done, under a heading that says whose doing it is, and names its case only when that is not the open one.
			const elsewhere = long.here ? '' : long.name;
			const rowsWanted = [ `BUTTON Read ${ page2.cite } | ${ elsewhere }`, `SPAN Searched “the” | ${ elsewhere }` ];
			if ( listed.name !== 'What your agent has read' || listed.on !== 'Close' || listed.wide || JSON.stringify( listed.rows ) !== JSON.stringify( rowsWanted ) ) {
				return `The list is ${ JSON.stringify( listed ) }.`;
			}
			await page.screenshot( { path: resolve( out, 'reads-panel.png' ) } );
			await page.setViewport( { width: 375, height: 667, deviceScaleFactor: 1 } );
			const narrow = await page.evaluate( () => {
				const dialog = document.querySelector( '.lexbunker-reads' );
				const box = dialog.getBoundingClientRect();
				// The list itself, as the Mail dialog is judged: the screen under it was never made for a window this narrow.
				return dialog.scrollWidth > dialog.clientWidth || box.left < 0 || box.right > window.innerWidth;
			} );
			await page.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
			if ( narrow ) {
				return 'At 375 wide the list runs off its side.';
			}
			// The page the agent read opens at that page, in its own case.
			await page.click( '.lexbunker-read-link' );
			try {
				await page.waitForFunction( ( id ) => ! document.querySelector( '.lexbunker-reads' ).open && ( document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) || '' ).includes( `/file/${ id }` ) && /#page=2\b/.test( document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) ), { timeout: STEP_MS }, long.id );
			} catch ( e ) {
				return `Pressing the page the agent read left the reader on "${ await page.$eval( '.lexbunker-viewer', ( frame ) => frame.getAttribute( 'src' ) ) }" with the list ${ ( await page.$eval( '.lexbunker-reads', ( d ) => d.open ) ) ? 'open' : 'closed' }.`;
			}
			const shown = await page.evaluate( () => `${ document.querySelector( '.lexbunker-case' ).value } ${ document.activeElement.className }` );
			if ( shown !== `${ long.case } lexbunker-list` ) {
				return `The page opened with the case and the keyboard at "${ shown }".`;
			}
			// Cleared from inside the list, with the question asked in the buttons' place and no dialog of the browser's.
			let asked = '';
			page.once( 'dialog', ( box ) => {
				asked = box.message();
				box.dismiss();
			} );
			await page.click( '.lexbunker-agent-line' );
			await page.waitForFunction( () => document.querySelector( '.lexbunker-reads[open] .lexbunker-reads-row' ), { timeout: STEP_MS } );
			const buttons = () => page.$$eval( '.lexbunker-reads .lexbunker-dialog-row button', ( nodes ) => nodes.filter( ( node ) => ! node.hidden ).map( ( node ) => node.textContent ).join( ', ' ) );
			const before = await buttons();
			await page.click( '.lexbunker-reads .lexbunker-dialog-row button' );
			const question = `${ await buttons() } | ${ await page.$eval( '.lexbunker-reads .lexbunker-said', ( node ) => node.textContent ) } | ${ await page.evaluate( () => document.activeElement.textContent ) }`;
			if ( before !== 'Clear the list, Close' || question !== 'Keep it, Clear it, Close | Clear all 2 lines? This cannot be undone. | Keep it' || asked ) {
				return `Clearing offered "${ before }", then "${ question }"${ asked ? `, and the browser asked "${ asked }"` : '' }.`;
			}
			await page.keyboard.press( 'Tab' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reads .lexbunker-reads-row' ), { timeout: STEP_MS } );
			// The rows go first; what is said and where the keyboard is put follow, and are looked at once they have settled or the wait runs out.
			await page.waitForFunction( () => document.querySelector( '.lexbunker-reads .lexbunker-said' ).textContent === 'The list is cleared.' && document.activeElement.textContent === 'Close', { timeout: QUIET_WAIT_MS } ).catch( () => {} );
			const cleared = await page.evaluate( () => ( {
				none: ! document.querySelector( '.lexbunker-reads-none' ).hidden,
				said: document.querySelector( '.lexbunker-reads .lexbunker-said' ).textContent,
				on: document.activeElement.textContent,
				line: document.querySelector( '.lexbunker-agent-line' ).hidden,
			} ) );
			const kept = ( await signed( 'GET' ) ).body.kept;
			await page.keyboard.press( 'Escape' );
			return cleared.none && cleared.said === 'The list is cleared.' && cleared.on === 'Close' && cleared.line && kept === 0 ? true : `Cleared, the list is ${ JSON.stringify( cleared ) } and the site keeps ${ kept } lines.`;
		}, 'What an agent has read' );

		/* ---- The two accessibility scripts, run by their own browsers against this same site ---- */

		/** Runs one of bin/'s checks of the screen against the site and passes when no line it prints says FAIL; the lines that do are the answer otherwise. */
		const script = ( id, name, file ) =>
			explorer( id, name, async () => {
				const cookies = JSON.stringify( await browser.cookies() );
				const printed = await new Promise( ( done ) => {
					const child = spawn( 'node', [ resolve( here, file ), `${ site }/` ], { env: { ...process.env, CHROME: chromePath(), LEXBUNKER_COOKIES: cookies }, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
					let text = '';
					child.stdout.on( 'data', ( chunk ) => ( text += chunk ) );
					child.stderr.on( 'data', ( chunk ) => ( text += chunk ) );
					const late = setTimeout( () => child.kill(), SCRIPT_MS );
					child.on( 'close', ( code ) => {
						clearTimeout( late );
						done( { code, text } );
					} );
				} );
				const failing = printed.text.split( '\n' ).filter( ( line ) => line.startsWith( 'FAIL' ) );
				const summary = printed.text.trim().split( '\n' ).slice( -1 )[ 0 ];
				return printed.code === 0 && ! failing.length ? true : `${ summary }. ${ failing.slice( 0, 4 ).join( ' | ' ) || 'It did not finish: ' + printed.text.trim().slice( -200 ) }`.slice( 0, 600 );
			}, 'Keyboard and screen reader' );
		// The two run side by side, each in a browser of its own.
		await Promise.all( [
			script( 'a11y-check', 'axe finds nothing at WCAG 2.x levels A to AAA in each state of the screen (the list, a paper open, the More menu, each dialog, the words pane); a walk by keyboard reaches every control with focus showing, no trap, and focus back on the opener after each dialog; and the scripted tests of 1.3.2, 1.3.3, 1.4.1, 2.1.3, 2.4.3, 2.4.4, 2.4.9, 2.5.2, 2.5.3, 2.5.7, 3.1.1, 3.2.2 and 3.2.5 hold', 'a11y-check.mjs' ),
			script( 'reflow-check', 'At 1000, 1280 and 320 wide, as it is, with the text spacing of WCAG 1.4.12 and with the text at 200%, the list, the Mail dialog and an open paper do not scroll sideways and cut no text off', 'reflow-check.mjs' ),
		] );
	} finally {
		await browser.close();
	}
};

if ( ! wordpress ) {
	checks.push( ...native );
} else if ( ! ( await booted() ) ) {
	add( 'boot', 'Install', 'A throwaway WordPress boots with the plugin', log().trim().split( '\n' ).slice( -6 ).join( ' ' ) );
} else {
	try {
		checks.push( ...JSON.parse( readFileSync( resolve( out, 'wordpress.json' ), 'utf8' ) ) );
	} catch ( e ) {
		add( 'wordpress', 'Install', 'The checks inside WordPress ran', 'bin/scorecard.php wrote no answers: ' + log().trim().split( '\n' ).slice( -4 ).join( ' ' ) );
	}
	checks.push( ...native );
	if ( runs( 'screen' ) ) {
		await onScreen();
	}
}

// What only an eye can judge. Rewritten by hand after looking at the screenshot each round.
for ( const feel of runs( 'screen' ) ? JSON.parse( readFileSync( resolve( here, 'feel.json' ), 'utf8' ) ) : [] ) {
	checks.push( { group: 'Feel, judged from the screen', ...feel } );
}

if ( standard ) {
	checks.push( standard );
}
if ( release ) {
	checks.push( release.row, await releaseActive, pluginChecked );
}

const passed = checks.filter( ( c ) => c.status === 'pass' ).length;
let commit = '';
try {
	commit = execFileSync( 'git', [ 'rev-parse', '--short', 'HEAD' ], { cwd: plugin, encoding: 'utf8' } ).trim();
} catch ( e ) {}
// The card is the whole scorecard, so a run of parts leaves the last one standing.
if ( ! only ) {
	writeFileSync( resolve( out, 'scorecard.json' ), JSON.stringify( { when: new Date().toISOString(), commit, passed, total: checks.length, readMs, checks }, null, '\t' ) );

	writeFileSync( resolve( out, 'index.html' ), cardPage( { when: new Date(), commit, passed, checks } ) );
}

for ( const c of checks ) {
	console.log( `${ c.status.padEnd( 4 ) }  ${ c.id.padEnd( 20 ) } ${ c.name }${ c.detail ? ' — ' + c.detail : '' }` );
}
console.log( `\n${ passed } of ${ checks.length } pass${ only ? ` in ${ only.join( ', ' ) }, a part of the scorecard` : '' }.${ readMs === null ? '' : ` The scanned page was read in ${ ( readMs / 1000 ).toFixed( 1 ) } s.` }` );
process.exit( 0 );
