#!/usr/bin/env node
/**
 * The scorecard: is the plugin usable, check by check.
 *
 *   node bin/scorecard.mjs            # prints one line per check, writes .scorecard/scorecard.json
 *
 * It boots a throwaway WordPress (Playground) with this plugin and the
 * made-up cases, runs bin/scorecard.php inside it, then runs the two
 * accessibility scripts against it in a browser. Every other check of the
 * screen is a test in tests/screen/ (npm run screen), which also takes the
 * pictures the card shows. The readers that run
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
 * One or more of its four parts can be run alone:
 *
 *   node bin/scorecard.mjs --only=host,release
 *
 *   host        the host's own readers, the coding standard and the colours'
 *               contrast; no WordPress
 *   release     the release built, activated and given to Plugin Check
 *   wordpress   bin/scorecard.php inside the throwaway WordPress
 *   screen      the two accessibility scripts and feel.json; it runs
 *               wordpress first, which leaves what the browser is shown
 *
 * A run of parts prints its checks and leaves .scorecard/scorecard.json and
 * the card as the last whole run wrote them.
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

/** The tools an agent is given, by name, sorted; each only reads (the annotation is checked by the release's own asks). */
const TOOL_NAMES = [ 'case-status', 'cite', 'document', 'email-coverage', 'email-thread', 'emails', 'orders', 'search', 'timeline', 'trial' ].map( ( name ) => `lexbunker-${ name }` );
/** The MCP protocol version the checks speak over HTTP, which the screen tests speak too (tests/screen/agent.mjs). */
const MCP_PROTOCOL = '2025-11-25';
/** The routes the agent's password is asked for and must be refused: the site's posts, the plugin's own import, who it is, and a batch that would carry any of them. */
const AGENT_REFUSED = [ [ 'GET', '/wp/v2/posts' ], [ 'POST', '/lexbunker/v1/import' ], [ 'GET', '/wp/v2/users/me' ], [ 'POST', '/batch/v1' ] ];
/** The user's window, which the accessibility scripts' sign-in page is given too. */
const WINDOW = { width: 1000, height: 560 };
/** How long WordPress may take to boot and run its checks. */
const BOOT_MS = 6 * 60 * 1000;
/** Pages in the made-up long scan, which bin/scorecard.php reads with less time than they all take. */
const LONG_SCAN_PAGES = 12;
/** The longest one of the accessibility scripts may run. */
const SCRIPT_MS = 5 * 60 * 1000;
/** How long the browser may take to read the scanned paper: OCR in a headless browser on a busy machine is slow. */
const OCR_WAIT_MS = 4 * 60 * 1000;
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
// More copies of the federal folder: one that bin/scorecard.php reads a paper at a time, to be compared with the first read in one go; and two that it reads and then removes from the record, one by the function and one by the commands.
for ( const copy of [ 'steps', 'forgotten', 'commands' ] ) {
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
 * nothing of the working tree but the Presence API, which the plugin requires:
 * it must come up active with its table, its tools and its MCP server, which
 * only the release's own vendor/ gives.
 */
async function releaseActivates( folder ) {
	const row = { id: 'release-active', group: 'Install', name: 'The plugin in the release activates on a stock WordPress with the Presence API, with its table and its ten tools' };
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
/** The colours of the screen, judged from the stylesheet alone (bin/contrast.mjs). */
const contrast = runs( 'host' ) ? ( () => {
	const { under } = contrastCheck();
	return { id: 'contrast', group: 'Keyboard and screen reader', name: `Every colour token meets WCAG AAA in the light theme, the dark and each of a reader's colours: text ${ TEXT_CONTRAST }:1, controls and focus ${ PART_CONTRAST }:1`, status: under.length ? 'fail' : 'pass', detail: under.length ? `Under the minimum: ${ under.join( ', ' ) }.` : '' };
} )() : null;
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
		// The checks inside WordPress see the site as it boots: on plain http and not marked local, so without application passwords. The accessibility scripts look at the dialog that makes one.
		{ step: 'defineWpConfigConsts', consts: { WP_ENVIRONMENT_TYPE: 'local' } },
		{ step: 'mkdir', path: '/wordpress/wp-content/mu-plugins' },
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

const checks = [];
/** How long the browser took to read the scanned paper, when it did. */
let readMs = null;
const add = ( id, group, name, found ) =>
	checks.push( { id, group, name, status: found === true ? 'pass' : 'fail', detail: found === true ? '' : String( found ) } );

/** On screen: one browser signs in and reads the case's scan, as a person's first visit does, and then the two accessibility scripts run against the site it leaves. Every other check of the screen is a test in tests/screen/ (npm run screen), which also takes the card's pictures. */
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
		browser.on( 'disconnected', () => console.error( '[scorecard] the browser went away' ) );
		await page.setViewport( { ...WINDOW, deviceScaleFactor: 1 } );
		// The first visit, as on any WordPress: the front page sends a stranger to the sign-in page and back.
		await page.goto( `${ site }/`, { waitUntil: 'domcontentloaded' } );
		await page.type( '#user_login', SIGN_IN.user );
		await page.type( '#user_pass', SIGN_IN.password );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'domcontentloaded' } ), page.click( '#wp-submit' ) ] );
		// The explorer opens on the New York case, whose paper 9 is a scan the import here could not read. The page reads it, which the accessibility scripts need: they open the words of a paper OCR read.
		await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
		const start = Date.now();
		try {
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent && ! document.querySelector( '.lexbunker-row .is-unread' ), { timeout: OCR_WAIT_MS } );
			readMs = Date.now() - start;
		} catch ( e ) {
			console.error( `[scorecard] the scan was not read within ${ OCR_WAIT_MS / 1000 } s` );
		}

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
			script( 'a11y-check', 'axe finds nothing at WCAG 2.x levels A to AAA in each state of the screen (the list, a paper open, the list kept to one kind, the More menu, each dialog, the words pane); a walk by keyboard reaches every control with focus showing, no trap, and focus back on the opener after each dialog; and the scripted tests of 1.3.2, 1.3.3, 1.4.1, 2.1.3, 2.4.3, 2.4.4, 2.4.9, 2.5.2, 2.5.3, 2.5.7, 3.1.1, 3.2.2 and 3.2.5 hold', 'a11y-check.mjs' ),
			script( 'reflow-check', 'At 1000, 1280 and 320 wide, as it is, with the text spacing of WCAG 1.4.12 and with the text at 200%, the list, the Mail dialog and an open paper do not scroll sideways and cut no text off', 'reflow-check.mjs' ),
		] );
	} finally {
		await browser.close();
	}
};

/**
 * What the password "Connect an agent…" makes reaches, asked over HTTP as an
 * agent's app asks. bin/scorecard.php made three passwords and wrote them
 * down: the agent's, with the plugin's mark; one made before the mark, known
 * by an earlier release's name; and one the person made for something else.
 */
const agentPasswords = async () => {
	const group = 'MCP tools';
	const rows = [
		[ 'agent-password-refused', 'The agent\'s password, with the mark or made before it, is refused with a 403 on wp/v2/posts, /lexbunker/v1/import, wp/v2/users/me and a batch, and on XML-RPC' ],
		[ 'agent-password-mcp', 'The agent\'s password, with the mark or made before it, lists the tools over MCP and calls one' ],
		[ 'own-password-free', 'An application password the person made for something else still reaches wp/v2/users/me, wp/v2/posts and XML-RPC' ],
	];
	let made;
	try {
		made = JSON.parse( readFileSync( resolve( out, 'agent-passwords.json' ), 'utf8' ) );
	} catch ( e ) {
		rows.forEach( ( [ id, name ] ) => add( id, group, name, 'bin/scorecard.php wrote no passwords to ask with.' ) );
		return;
	}
	const signIn = ( password ) => `Basic ${ Buffer.from( `${ made.user }:${ password }` ).toString( 'base64' ) }`;
	const rest = async ( password, method, route, body, headers = {} ) => {
		const response = await fetch( `${ site }/?rest_route=${ encodeURIComponent( route ) }`, { method, headers: { Authorization: signIn( password ), 'Content-Type': 'application/json', ...headers }, body: body && JSON.stringify( body ) } );
		return { status: response.status, session: response.headers.get( 'Mcp-Session-Id' ), body: await response.json().catch( () => ( {} ) ) };
	};
	const xmlrpc = async ( password ) => {
		const text = ( value ) => `<param><value><string>${ value }</string></value></param>`;
		const response = await fetch( `${ site }/xmlrpc.php`, { method: 'POST', headers: { 'Content-Type': 'text/xml' }, body: `<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params>${ text( made.user ) }${ text( password ) }</params></methodCall>` } );
		const said = await response.text();
		return /<name>faultCode<\/name>\s*<value><int>(\d+)/.exec( said )?.[ 1 ] || ( /<methodResponse>/.test( said ) ? 'signed in' : said.slice( 0, 80 ) );
	};
	const mcp = async ( password ) => {
		let session = '';
		const ask = async ( method, params ) => {
			const answer = await rest( password, 'POST', '/lexbunker/mcp', { jsonrpc: '2.0', id: 1, method, params }, session ? { 'Mcp-Session-Id': session, 'MCP-Protocol-Version': MCP_PROTOCOL } : {} );
			session = answer.session || session;
			return answer;
		};
		const hello = await ask( 'initialize', { protocolVersion: MCP_PROTOCOL, capabilities: {}, clientInfo: { name: 'scorecard', version: '1' } } );
		const listed = await ask( 'tools/list', {} );
		const called = await ask( 'tools/call', { name: 'lexbunker-case-status', arguments: {} } );
		const tools = ( listed.body.result?.tools || [] ).map( ( tool ) => tool.name ).sort().join( ', ' );
		return { hello: hello.status, tools: tools === TOOL_NAMES.join( ', ' ) ? 'all' : tools || JSON.stringify( listed.body ).slice( 0, 120 ), called: called.status === 200 && called.body.result && ! called.body.result.isError ? 'answered' : JSON.stringify( called.body ).slice( 0, 120 ) };
	};
	const found = { refused: {}, mcp: {}, own: {} };
	try {
		for ( const key of [ 'agent', 'before' ] ) {
			for ( const [ method, route ] of AGENT_REFUSED ) {
				const { status, body } = await rest( made[ key ], method, route, 'POST' === method ? {} : undefined );
				found.refused[ `${ key } ${ method } ${ route }` ] = `${ status } ${ body.code }`;
			}
			found.refused[ `${ key } XML-RPC` ] = await xmlrpc( made[ key ] );
			found.mcp[ key ] = await mcp( made[ key ] );
		}
		found.own = { me: ( await rest( made.own, 'GET', '/wp/v2/users/me' ) ).status, posts: ( await rest( made.own, 'GET', '/wp/v2/posts' ) ).status, xmlrpc: await xmlrpc( made.own ) };
	} catch ( e ) {
		rows.forEach( ( [ id, name ] ) => add( id, group, name, `The site could not be asked: ${ e.message }` ) );
		return;
	}
	const wrong = ( seen, want ) => Object.entries( seen ).filter( ( [ , value ] ) => JSON.stringify( value ) !== JSON.stringify( want ) );
	const say = ( list ) => ! list.length || list.map( ( [ key, value ] ) => `${ key }: ${ JSON.stringify( value ) }` ).join( '; ' );
	// WordPress's XML-RPC server answers a sign-in it refuses with fault 403, whatever refused it.
	const refusedWrong = wrong( found.refused, '403 lexbunker_agent_only' ).filter( ( [ key, value ] ) => ! ( key.endsWith( 'XML-RPC' ) && '403' === value ) );
	const own = { me: 200, posts: 200, xmlrpc: 'signed in' };
	[ refusedWrong, wrong( found.mcp, { hello: 200, tools: 'all', called: 'answered' } ), Object.entries( found.own ).filter( ( [ key, value ] ) => own[ key ] !== value ) ].forEach( ( list, at ) => add( rows[ at ][ 0 ], group, rows[ at ][ 1 ], say( list ) ) );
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
	await agentPasswords();
	if ( runs( 'screen' ) ) {
		await onScreen();
	}
}

// What only an eye can judge. Rewritten by hand after looking at the screenshot each round.
for ( const feel of runs( 'screen' ) ? JSON.parse( readFileSync( resolve( here, 'feel.json' ), 'utf8' ) ) : [] ) {
	checks.push( { group: 'Feel, judged from the screen', ...feel } );
}

if ( standard ) {
	checks.push( standard, contrast );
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
