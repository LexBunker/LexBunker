/**
 * A throwaway WordPress with this plugin active, for the tools in bin/ that
 * must ask a running WordPress something: the scorecard and the docs. The
 * Presence API, which the plugin requires, is activated first.
 *
 * It is WordPress Playground, started from a blueprint the caller's steps
 * are written into. Nothing of it is kept: stopping it forgets the site.
 */
import { spawn, execFileSync } from 'node:child_process';
import { existsSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

/** The file the blueprint's last step leaves in the caller's folder, so it means every step before it has run. */
const DONE = 'done';

/**
 * The Presence API every throwaway WordPress activates before the plugin,
 * which requires it (Requires Plugins in lexbunker.php): the release that
 * composer.json pins as a dev package, so `composer install` puts it here and
 * a release, built with --no-dev, never carries it.
 */
export const PRESENCE_API = resolve( dirname( fileURLToPath( import.meta.url ) ), '../../vendor/wordpress/presence-api' );

/**
 * Stops the caller, with what to do, when the Presence API is not where
 * PRESENCE_API says, rather than letting WordPress refuse to activate the
 * plugin.
 */
export function requirePresenceApi() {
	if ( ! existsSync( resolve( PRESENCE_API, 'presence-api.php' ) ) ) {
		console.error( `The Presence API is not in ${ PRESENCE_API }. Run composer install, then run this again.` );
		process.exit( 1 );
	}
}

/** The PHP every throwaway WordPress runs: the oldest the plugin supports (Requires PHP in lexbunker.php). */
export const PLAYGROUND_PHP = '8.4';

/**
 * The WordPress Playground command every throwaway WordPress runs, pinned so
 * that a new release cannot change what the scorecard measures. Raised by
 * hand, together with PLAYGROUND_NODE, after a full scorecard passes on it.
 */
export const PLAYGROUND_CLI = '@wp-playground/cli@3.1.68';

/**
 * The oldest Node that PLAYGROUND_CLI runs on (the `engines` of its PHP
 * builds). On an older one it does not refuse: every blueprint step that
 * runs WP-CLI hangs, and WordPress never comes up.
 */
export const PLAYGROUND_NODE = '24.18.0';

/**
 * Stops the caller, with what to do, when this Node is older than
 * PLAYGROUND_NODE, rather than letting it wait on a WordPress that will
 * never come up.
 */
export function requirePlaygroundNode() {
	const have = process.versions.node.split( '.' ).map( Number );
	const need = PLAYGROUND_NODE.split( '.' ).map( Number );
	// The first part that differs decides; none differing is the same version.
	const at = need.findIndex( ( part, i ) => have[ i ] !== part );
	if ( at >= 0 && have[ at ] < need[ at ] ) {
		console.error( `${ PLAYGROUND_CLI } needs Node ${ PLAYGROUND_NODE } or newer; this is Node ${ process.versions.node } (${ process.execPath }). Put a newer Node first on PATH and run this again.` );
		process.exit( 1 );
	}
}

/**
 * Starts WordPress, with the plugin mounted and activated, and runs the
 * caller's blueprint steps in it.
 *
 * @param {Object}   options
 * @param {string}   options.plugin The plugin's folder.
 * @param {string}   options.port   The port WordPress answers on.
 * @param {string}   options.out    A folder of the caller's, where the blueprint is written and which WordPress sees at `options.outAt`.
 * @param {string}   options.outAt  Where WordPress sees that folder.
 * @param {Object[]} options.steps  Blueprint steps to run once the plugin is active.
 * @param {string[]} options.mounts Further folders, each as `host:inside`.
 * @return {{ site: string, log: Function, booted: Function, stop: Function }} The site's address; what the server has printed so far; a promise of whether WordPress came up and ran every step within a number of milliseconds; and the way to stop it.
 */
export function startWordPress( { plugin, port, out, outAt, steps = [], mounts = [] } ) {
	requirePlaygroundNode();
	requirePresenceApi();
	const site = `http://127.0.0.1:${ port }`;
	const blueprint = resolve( out, 'blueprint.json' );
	rmSync( resolve( out, DONE ), { force: true } );
	writeFileSync(
		blueprint,
		JSON.stringify( {
			preferredVersions: { php: PLAYGROUND_PHP, wp: 'latest' },
			steps: [
				{ step: 'wp-cli', command: 'wp plugin activate presence-api' },
				{ step: 'wp-cli', command: 'wp plugin activate lexbunker' },
				...steps,
				{ step: 'writeFile', path: `${ outAt }/${ DONE }`, data: DONE },
			],
		} )
	);
	const server = spawn(
		'npx',
		[
			'--yes', PLAYGROUND_CLI, 'server',
			'--blueprint', blueprint,
			'--mount', `${ plugin }:/wordpress/wp-content/plugins/lexbunker`,
			'--mount', `${ PRESENCE_API }:/wordpress/wp-content/plugins/presence-api`,
			'--mount', `${ out }:${ outAt }`,
			...mounts.flatMap( ( mount ) => [ '--mount', mount ] ),
			'--php', PLAYGROUND_PHP,
			'--follow-symlinks',
			'--port', port,
		],
		{ cwd: plugin, stdio: [ 'ignore', 'pipe', 'pipe' ], detached: true }
	);
	let log = '';
	server.stdout.on( 'data', ( chunk ) => ( log += chunk ) );
	server.stderr.on( 'data', ( chunk ) => ( log += chunk ) );

	const stop = () => {
		// npx starts the server as a grandchild that outlives a signal to npx alone, so it is found by the blueprint only this run names.
		try {
			execFileSync( 'pkill', [ '-f', blueprint ] );
		} catch ( e ) {}
	};

	const booted = async ( within ) => {
		const until = Date.now() + within;
		while ( Date.now() < until ) {
			if ( server.exitCode !== null ) {
				return false;
			}
			try {
				const response = await fetch( site + '/wp-login.php', { redirect: 'manual' } );
				if ( response.status < 500 && existsSync( resolve( out, DONE ) ) ) {
					return true;
				}
			} catch ( e ) {}
			await new Promise( ( done ) => setTimeout( done, 1000 ) );
		}
		return false;
	};

	return { site, log: () => log, booted, stop };
}
