/**
 * Shared plumbing for scripts that drive WordPress Playground in headless
 * Chrome: finding Chrome, booting `bin/playground.mjs serve` in its own
 * process group, waiting for the seeded case to answer, and tearing both
 * down. Used by bin/canvas-smoke.mjs and bin/style-diff.mjs so neither
 * duplicates process-group handling.
 */
import { spawn, execSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';

export const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

export function chromePath() {
	if ( process.env.CHROME_PATH ) {
		return process.env.CHROME_PATH;
	}
	const mac = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
	if ( existsSync( mac ) ) {
		return mac;
	}
	for ( const name of [ 'google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser' ] ) {
		try {
			return execSync( `command -v ${ name }` ).toString().trim();
		} catch {}
	}
	throw new Error( 'No Chrome found; set CHROME_PATH.' );
}

/**
 * Playground answers before its blueprint has finished seeding, so the site
 * is up only once `probe` is satisfied against the response body. It signs a
 * visitor in with a redirect that sets a cookie, so the cookie is carried by
 * hand across polls.
 *
 * @param {string}                url    URL to poll.
 * @param {number}                seconds Seconds to keep trying.
 * @param {(body: string) => boolean} probe  Returns true once the body shows the site is ready.
 */
export async function waitForSeeded( url, seconds, probe ) {
	let cookie = '';
	for ( let i = 0; i < seconds; i++ ) {
		try {
			const res = await fetch( url, { redirect: 'manual', headers: cookie ? { cookie } : {} } );
			const set = res.headers.getSetCookie();
			if ( set.length ) {
				cookie = set.map( ( c ) => c.split( ';' )[ 0 ] ).join( '; ' );
			}
			if ( res.ok && probe( await res.text() ) ) {
				return;
			}
			if ( res.status >= 300 && res.status < 400 ) {
				continue;
			}
		} catch {}
		await wait( 1000 );
	}
	throw new Error( `${ url } did not come up in ${ seconds }s.` );
}

/**
 * Whether a page's HTML is a case's page: the shell's boot data names the case.
 *
 * @param {string} body The page's HTML.
 * @return {boolean} True once a case id is in it.
 */
export const namesCase = ( body ) => /"caseId":"[^"]+"/.test( body );

/**
 * Boots `bin/playground.mjs serve` in its own process group: Playground runs
 * under npx, and stopping only the script that started it left the server up
 * and the port taken.
 *
 * @param {string}  repo   The plugin folder (the one holding bin/playground.mjs).
 * @param {string}  port   Port to serve on.
 * @param {boolean} single One plain site as the one case, instead of the network.
 */
export function bootPlayground( repo, port, single = false ) {
	return spawn( 'node', [ resolve( repo, 'bin/playground.mjs' ), 'serve', ...( single ? [ '--single' ] : [] ) ], {
		cwd: repo,
		env: { ...process.env, PLAYGROUND_PORT: port },
		stdio: 'ignore',
		detached: true,
	} );
}

/**
 * How long a boot may take to seed every case. The large case alone is about
 * 500 papers; seeding runs in WebAssembly and takes about nine minutes on a
 * quiet machine, longer when other Playgrounds are running.
 */
export const SEED_WAIT_SECONDS = 1800;

/** The marker .wp-playground/seed-sites.php writes once every case is seeded. */
export function seededFile( repo ) {
	return resolve( repo, '.wp-playground', '.seeded' );
}

/**
 * Waits for a booted Playground's seed to finish: the site answers pages
 * while its blueprint is still seeding cases, so a case can look present
 * with half its papers and none of its court dates.
 *
 * @param {string} repo    The plugin folder.
 * @param {number} seconds How long to wait before giving up.
 */
export async function waitForSeedDone( repo, seconds ) {
	for ( let i = 0; i < seconds; i++ ) {
		if ( existsSync( seededFile( repo ) ) ) {
			return;
		}
		await wait( 1000 );
	}
	throw new Error( `the Playground seed did not finish in ${ seconds }s.` );
}

export function stopPlayground( server ) {
	if ( ! server ) {
		return;
	}
	try {
		process.kill( -server.pid, 'SIGTERM' );
	} catch {}
}
