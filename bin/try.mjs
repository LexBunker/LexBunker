#!/usr/bin/env node
/**
 * Opens the plugin to try by hand: a throwaway WordPress with the three
 * made-up cases already read, signed in, on the explorer. The site is
 * marked local, so "Connect an agent…" can make a password on plain http.
 *
 *   node bin/try.mjs                 # the made-up cases
 *   node bin/try.mjs ~/Cases/Roe     # a folder of your own as well, read in as a case under its own name
 *   node bin/try.mjs ~/Cases/Roe ~/Cases/Poe     # or several
 *
 * Nothing is kept: closing it (Ctrl+C) forgets the site. A folder of your
 * own is only read, never written.
 */
import { spawn, execFileSync } from 'node:child_process';
import { existsSync, mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { PLAYGROUND_CLI, PLAYGROUND_PHP, requirePlaygroundNode } from './lib/wordpress.mjs';

requirePlaygroundNode();

const here = dirname( fileURLToPath( import.meta.url ) );
const plugin = resolve( here, '..' );
const port = process.env.TRY_PORT || '9472';
const owns = process.argv.slice( 2 ).map( ( folder ) => resolve( folder ) );
for ( const own of owns ) {
	if ( ! existsSync( own ) ) {
		console.error( `${ own } is not there.` );
		process.exit( 1 );
	}
}

// A folder of one's own keeps its name inside the site, because the case is named after it.
const inside = ( own ) => `/own/${ basename( own ) }`;

/**
 * Playground signs a visitor in by answering any request that has no cookie
 * of its own with a redirect. A browser follows it; the program an agent runs
 * does not, and it brings a password instead. These lines, for this
 * throwaway site only, let a request that carries one through as it is.
 */
const PASSWORD_SIGN_IN = `<?php
if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) || isset( $_SERVER['PHP_AUTH_USER'] ) ) {
	$_COOKIE['playground_auto_login_already_happened'] = '1';
}
`;

/** The made-up federal case is mounted under its caption, because a case with no court list is named after its folder. */
const FEDERAL = '/federal/In re Jane Q Roe';

const scratch = mkdtempSync( resolve( tmpdir(), 'lexbunker-try-' ) );
execFileSync( 'node', [ resolve( here, 'lib/generated-case.mjs' ), scratch ], { stdio: 'ignore' } );
if ( existsSync( resolve( plugin, 'node_modules/tesseract.js' ) ) ) {
	execFileSync( 'node', [ resolve( here, 'vendor-assets.mjs' ) ], { stdio: 'ignore' } );
}

const blueprint = resolve( scratch, 'blueprint.json' );
writeFileSync(
	blueprint,
	JSON.stringify( {
		preferredVersions: { php: PLAYGROUND_PHP, wp: 'latest' },
		login: true,
		landingPage: '/',
		steps: [
			{ step: 'wp-cli', command: 'wp plugin activate lexbunker' },
			{ step: 'wp-cli', command: 'wp lexbunker import /cases/nyscef' },
			{ step: 'wp-cli', command: `wp lexbunker import '${ FEDERAL }'` },
			{ step: 'wp-cli', command: 'wp lexbunker import /cases/saved' },
			{ step: 'defineWpConfigConsts', consts: { WP_ENVIRONMENT_TYPE: 'local' } },
			{ step: 'mkdir', path: '/wordpress/wp-content/mu-plugins' },
			{ step: 'writeFile', path: '/wordpress/wp-content/mu-plugins/try-password-sign-in.php', data: PASSWORD_SIGN_IN },
			...owns.map( ( own ) => ( { step: 'wp-cli', command: `wp lexbunker import '${ inside( own ).replace( /'/g, "'\\''" ) }'` } ) ),
		],
	} )
);

const args = [
	'--yes', PLAYGROUND_CLI, 'server',
	'--blueprint', blueprint,
	'--mount', `${ plugin }:/wordpress/wp-content/plugins/lexbunker`,
	'--mount', `${ scratch }:/cases`,
	'--mount', `${ resolve( scratch, 'pacer' ) }:${ FEDERAL }`,
	'--php', PLAYGROUND_PHP,
	'--login',
	'--follow-symlinks',
	'--port', port,
];
for ( const own of owns ) {
	args.push( '--mount', `${ own }:${ inside( own ) }` );
}
const server = spawn( 'npx', args, { cwd: plugin, stdio: 'inherit' } );
const stop = () => {
	// npx starts the server as a grandchild that outlives a signal to npx alone, so it is found by the blueprint only this run names.
	try {
		execFileSync( 'pkill', [ '-f', blueprint ] );
	} catch ( e ) {}
	rmSync( scratch, { recursive: true, force: true } );
};
process.on( 'exit', stop );
process.on( 'SIGINT', () => process.exit( 130 ) );
process.on( 'SIGTERM', () => process.exit( 143 ) );
server.on( 'close', ( code ) => process.exit( code ?? 0 ) );
console.log( `\nLexBunker to try: http://127.0.0.1:${ port }/${ owns.length ? `  (with ${ owns.map( ( own ) => basename( own ) ).join( ', ' ) })` : '' }\n` );
