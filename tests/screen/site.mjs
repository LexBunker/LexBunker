/**
 * A throwaway WordPress for each worker, and a case of its own for each
 * test.
 *
 * The site is WordPress Playground with this plugin and the made-up mail
 * store (seed.php). A test asks for `roe`: the made-up New York case, read
 * from a copy of its folder that no other test has, on a page that is signed
 * in and showing it. Nothing a test does to its case is seen by another.
 */
import { execFileSync } from 'node:child_process';
import { cpSync, mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test as base, expect } from '@playwright/test';
import { startWordPress } from '../../bin/lib/wordpress.mjs';

const here = dirname( fileURLToPath( import.meta.url ) );
const plugin = resolve( here, '../..' );

/** The first port: each worker's site takes the next one. */
const PORT = Number( process.env.SCREEN_PORT ) || 9660;
/** How long WordPress may take to boot and be seeded. */
const BOOT_MS = 6 * 60 * 1000;
/** How long one step on the screen may take. */
export const STEP_MS = 60 * 1000;
/** How long the page must have nothing asked and unanswered to count as quiet, and how long to wait for that. */
const QUIET_MS = 750;
const QUIET_WAIT_MS = 30 * 1000;
const SIGN_IN = { user: 'admin', password: 'password' };
/** A page asked for with this in its address, set to a case's id, has every paper of that case marked as read by an older reader, as an update leaves them. */
export const OLDER_READER = 'screen-older-reader';
/** A query that sets aside, as a changed file read again does, a correction of one page: `<paper id>:<page>`. The words set aside are SET_ASIDE_WORDS. */
export const SET_ASIDE = 'screen-set-aside';
export const SET_ASIDE_WORDS = 'An earlier correction of this page, set aside.';
/** A page asked for with this in its address is on a site where application passwords are turned off. */
export const PASSWORDS_OFF = 'screen-passwords=off';
/** A page asked for with this in its address is on a site whose Presence API records nothing (Settings, General). */
export const PRESENCE_OFF = 'screen-presence=off';
/** While the browser holds a cookie of this name, one request reads one file of a folder, so a test can stand between two of them. */
export const ONE_FILE_A_READ = 'screen_one_file_a_read';
/** The made-up large case tests/screen/seed.php writes: its name and how many papers it holds. */
export const LARGE = { name: 'Large v. Case', papers: 5000 };
/** The key the page keeps the last case shown under (LAST_CASE_KEY in assets/explorer.js). */
const LAST_CASE_KEY = 'lexbunker-case';

/**
 * Keeps a picture of the page for the scorecard's card (.scorecard/index.html), which shows it under the name given.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string}                          name The picture's name, without `.png`.
 */
export const picture = async ( page, name ) => {
	mkdirSync( resolve( plugin, '.scorecard' ), { recursive: true } );
	await page.screenshot( { path: resolve( plugin, '.scorecard', `${ name }.png` ) } );
};

export { expect };

/** The name the screen takes its turn to read scans under (assets/ocr.js). */
const OCR_TURN = 'lexbunker-ocr';

/**
 * Waits until the browser has read every scanned page of the case shown and
 * no reading of scans is under way or waiting its turn. A case added by a
 * test has its scan read by the page that first shows it, after whatever
 * case the page opened on; until that is over a row can say "not read" and
 * the page can still ask the site what is left to read.
 *
 * @param {import('@playwright/test').Page} page    The page.
 * @param {number}                          timeout How long the reading may take.
 */
export const scansRead = async ( page, timeout ) => {
	const idle = () => page.evaluate( async ( turn ) => {
		if ( document.querySelector( '.lexbunker-row .is-unread' ) || document.querySelector( '.lexbunker-reading' ).textContent ) {
			return false;
		}
		const { held, pending } = await navigator.locks.query();
		return ! [ ...held, ...pending ].some( ( lock ) => lock.name === turn );
	}, OCR_TURN );
	// One reading gives up its turn a moment before the next asks for one: idle is idle twice running.
	for ( let calm = 0, until = Date.now() + timeout; calm < 2; ) {
		if ( Date.now() > until ) {
			throw new Error( `The case's scans were not read within ${ timeout } ms.` );
		}
		calm = ( await idle() ) ? calm + 1 : 0;
		await page.waitForTimeout( 300 );
	}
};

export const test = base.extend( {
	/** The worker's WordPress: its address, and the folder on this machine it sees as /cases. */
	site: [
		async ( {}, use, workerInfo ) => {
			const out = mkdtempSync( resolve( tmpdir(), 'lexbunker-screen-out-' ) );
			const cases = mkdtempSync( resolve( tmpdir(), 'lexbunker-screen-cases-' ) );
			execFileSync( 'node', [ resolve( plugin, 'bin/lib/generated-case.mjs' ), cases ], { stdio: 'ignore' } );
			const wordpress = startWordPress( {
				plugin,
				port: String( PORT + workerInfo.parallelIndex ),
				out,
				outAt: '/screen-out',
				mounts: [ `${ cases }:/cases` ],
				steps: [
					{ step: 'wp-cli', command: 'wp eval-file wp-content/plugins/lexbunker/tests/screen/seed.php' },
					// On plain http a site is given application passwords only when it is marked local.
					{ step: 'defineWpConfigConsts', consts: { WP_ENVIRONMENT_TYPE: 'local' } },
					{ step: 'mkdir', path: '/wordpress/wp-content/mu-plugins' },
					// Mail is looked for in the made-up store, never on this machine, and its days are told on one clock wherever the tests run.
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-mail-store.php',
						data: `<?php add_filter( 'lexbunker_mail_store', static fn () => WP_CONTENT_DIR . '/screen-mail' ); add_filter( 'lexbunker_mail_zone', static fn () => new DateTimeZone( 'America/New_York' ) );`,
					},
					// Mail that arrives while a page is open (tests/screen/arrive.php).
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-mail-arrives.php',
						data: `<?php require WP_PLUGIN_DIR . '/lexbunker/tests/screen/arrive.php';`,
					},
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-older-reader.php',
						data: `<?php add_action( 'wp_loaded', static function () { foreach ( isset( $_GET['${ OLDER_READER }'] ) ? lexbunker_paper_ids( (int) $_GET['${ OLDER_READER }'] ) : array() as $id ) { update_post_meta( $id, '_lexbunker_reader', 'older' ); } } );`,
					},
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-set-aside.php',
						data: `<?php add_action( 'wp_loaded', static function () { if ( isset( $_GET['${ SET_ASIDE }'] ) ) { list( $id, $page ) = array_map( 'intval', explode( ':', (string) $_GET['${ SET_ASIDE }'] ) ); update_post_meta( $id, '_lexbunker_set_aside', array( $page => ${ JSON.stringify( SET_ASIDE_WORDS ) } ) ); } } );`,
					},
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-passwords-off.php',
						data: `<?php add_filter( 'wp_is_application_passwords_available', static fn ( $available ) => isset( $_GET['${ PASSWORDS_OFF.split( '=' )[ 0 ] }'] ) ? false : $available );`,
					},
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-presence-off.php',
						data: `<?php add_filter( 'wp_presence_recording_enabled', static fn ( $on ) => isset( $_GET['${ PRESENCE_OFF.split( '=' )[ 0 ] }'] ) ? false : $on );`,
					},
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-one-file-a-read.php',
						data: `<?php add_filter( 'lexbunker_import_box', static fn ( $box ) => isset( $_COOKIE['${ ONE_FILE_A_READ }'] ) ? 0 : $box );`,
					},
					// A made-up Mac for the login item's test (tests/screen/login-item.php).
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-login-item.php',
						data: `<?php require WP_PLUGIN_DIR . '/lexbunker/tests/screen/login-item.php';`,
					},
					// The site's copies of a message stay on disk when it is removed here: this WordPress answers with several PHP workers, and one does not see that another deleted a file (bin/scorecard.mjs says more). That the copies go is checked in bin/scorecard.php.
					{
						step: 'writeFile',
						path: '/wordpress/wp-content/mu-plugins/screen-mail-copies-stay.php',
						data: `<?php add_action( 'plugins_loaded', static function () { remove_action( 'before_delete_post', 'lexbunker_forget_mail_files' ); } );`,
					},
				],
			} );
			try {
				if ( ! ( await wordpress.booted( BOOT_MS ) ) ) {
					throw new Error( `WordPress did not boot: ${ wordpress.log().trim().split( '\n' ).slice( -6 ).join( ' ' ) }` );
				}
				await use( { url: wordpress.site, cases } );
			} finally {
				wordpress.stop();
				rmSync( out, { recursive: true, force: true } );
				rmSync( cases, { recursive: true, force: true } );
			}
		},
		{ scope: 'worker', timeout: BOOT_MS + 60 * 1000 },
	],

	/** Counts what the page has asked and not been answered, so a test can wait for it to be quiet. */
	quiet: async ( { page }, use ) => {
		let unanswered = 0;
		page.on( 'request', () => ++unanswered );
		page.on( 'requestfinished', () => --unanswered );
		page.on( 'requestfailed', () => --unanswered );
		await use( async () => {
			const until = Date.now() + QUIET_WAIT_MS;
			let since = Date.now();
			while ( Date.now() - since < QUIET_MS && Date.now() < until ) {
				if ( unanswered > 0 ) {
					since = Date.now();
				}
				await page.waitForTimeout( 50 );
			}
		} );
	},

	/** Copies a made-up folder beside the others, under a name no other test has, and answers with that name: a folder of this test's own for the site to be shown. */
	copyFolder: async ( { site }, use, testInfo ) => {
		let made = 0;
		await use( ( folder ) => {
			const name = `${ folder }-${ testInfo.workerIndex }-${ testInfo.testId.replace( /\W/g, '' ) }-${ testInfo.retry }-${ ++made }`;
			cpSync( resolve( site.cases, folder ), resolve( site.cases, name ), { recursive: true } );
			return name;
		} );
	},

	/** Adds a made-up folder to the site as a case of this test's own and reads it: given the folder's name in bin/lib/generated-case.mjs, answers with the case's id. The page must be signed in. */
	addCase: async ( { page, copyFolder }, use ) => {
		await use( async ( folder ) => {
			const name = copyFolder( folder );
			return page.evaluate( async ( at ) => {
				const { rest, nonce } = window.lexbunker;
				const ask = async ( path, body ) => {
					const answer = await fetch( rest + path, { method: 'POST', headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( body ) } );
					if ( ! answer.ok ) {
						throw new Error( `${ path } answered ${ answer.status }: ${ await answer.text() }` );
					}
					return answer.json();
				};
				const listed = await ask( '/import', { folder: at } );
				// As the screen reads a case (assets/folder.js): until nothing is left, or what is left has stopped getting shorter.
				for ( let left = Infinity; ; ) {
					const batch = await ask( '/import/read', { case: listed.case } );
					if ( ! batch.left ) {
						return listed.case;
					}
					if ( batch.left >= left ) {
						throw new Error( `The folder was not read: ${ batch.left } of its files are left.` );
					}
					left = batch.left;
				}
			}, `/cases/${ name }` );
		} );
	},

	/** The page signed in and on the site, showing whichever case the site chooses. */
	signedIn: async ( { page, site }, use ) => {
		// Signed in by the form's own request, whose cookies the page then has: the sign-in page is WordPress's, and not what is tested here.
		const answer = await page.request.post( `${ site.url }/wp-login.php`, { form: { log: SIGN_IN.user, pwd: SIGN_IN.password }, maxRedirects: 0 } );
		if ( answer.status() !== 302 ) {
			throw new Error( `Signing in answered ${ answer.status() }.` );
		}
		await page.goto( `${ site.url }/`, { waitUntil: 'domcontentloaded' } );
		await page.waitForFunction( () => window.lexbunker );
		await use( true );
	},

	/** Opens the site afresh on the case of the id given, as a person who had it open last finds it, and waits for its list. */
	visitCase: async ( { page, site, signedIn }, use ) => {
		await use( async ( id ) => {
			await page.evaluate( ( [ key, value ] ) => localStorage.setItem( key, value ), [ LAST_CASE_KEY, String( id ) ] );
			await page.goto( `${ site.url }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-row' ) && document.querySelector( '.lexbunker-case' ).value === wanted, String( id ), { timeout: STEP_MS } );
		} );
	},

	/** Chooses the case whose name begins with the words given and waits for its list, and for it to count that many files when a number is given. */
	choose: async ( { page }, use ) => {
		await use( async ( label, files ) => {
			// The page lists its cases a moment after it opens.
			await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-case option' ) ].some( ( o ) => o.textContent.startsWith( wanted ) ) && document.querySelector( '.lexbunker-row' ), label, { timeout: STEP_MS } );
			await page.evaluate( ( wanted ) => {
				const select = document.querySelector( '.lexbunker-case' );
				document.querySelector( '.lexbunker-list' ).replaceChildren();
				select.value = [ ...select.options ].find( ( o ) => o.textContent.startsWith( wanted ) ).value;
				select.dispatchEvent( new Event( 'change' ) );
			}, label );
			await page.waitForFunction( ( n ) => document.querySelector( '.lexbunker-row' ) && ( ! n || document.querySelector( '.lexbunker-count' ).textContent.replace( /\D/g, '' ) === String( n ) ), files, { timeout: STEP_MS } );
		} );
	},

	/** The made-up New York case, this test's own, on a page signed in and showing it: its `id`; `pick( files )`, which chooses it again and waits for its list, and for it to count that many files when a number is given; `visit()`, which opens the site afresh; and `open( files )`, which does both and waits for the page to be quiet. */
	roe: async ( { page, site, signedIn, addCase, quiet }, use ) => {
		const id = await addCase( 'nyscef' );
		const pick = async ( files ) => {
			await page.evaluate( ( wanted ) => {
				const select = document.querySelector( '.lexbunker-case' );
				document.querySelector( '.lexbunker-list' ).replaceChildren();
				select.value = String( wanted );
				select.dispatchEvent( new Event( 'change' ) );
			}, id );
			await page.waitForFunction( ( n ) => document.querySelector( '.lexbunker-row' ) && ( ! n || document.querySelector( '.lexbunker-count' ).textContent.replace( /\D/g, '' ) === String( n ) ), files, { timeout: STEP_MS } );
		};
		/** Opens the site afresh, on whichever case the page itself chooses. */
		const visit = async () => {
			await page.goto( `${ site.url }/`, { waitUntil: 'domcontentloaded' } );
			await page.waitForSelector( '.lexbunker-row', { timeout: STEP_MS } );
		};
		/** Opens the site afresh and chooses the case. */
		const open = async ( files ) => {
			// The page opens on a case of its own choosing; this test's is chosen once that one is shown and nothing is still asked.
			await visit();
			await quiet();
			await pick( files );
			// A case chosen asks the site whether its kept mail is due (assets/mail.js). The test begins once that is answered, or an answer that came late would add mail the test did not ask for.
			await quiet();
		};
		await open( 11 );
		await use( { id, pick, visit, open } );
	},
} );
