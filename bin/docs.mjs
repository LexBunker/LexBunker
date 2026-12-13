#!/usr/bin/env node
/**
 * Makes the documentation in docs/ from the code.
 *
 *   node bin/docs.mjs
 *
 * The pages are written by bin/docs.php, which has to ask a running
 * WordPress what the plugin registers. So this boots a throwaway WordPress
 * with the plugin active, runs that file in it under WP-CLI, prints what it
 * said, and stops the server. It exits with 1 when the pages could not be
 * made or when the code leaves something undescribed.
 */
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { startWordPress } from './lib/wordpress.mjs';

const here = dirname( fileURLToPath( import.meta.url ) );
const plugin = resolve( here, '..' );
/** Not the scorecard's port, so the two can run at once. */
const port = process.env.DOCS_PORT || '9475';
/** How long WordPress may take to boot and write the pages. */
const BOOT_MS = 5 * 60 * 1000;
/** Where WordPress sees this run's scratch folder, and the file in it that bin/docs.php's words are kept in. */
const OUT_AT = '/docs-out';
const SAID = 'said.txt';

const out = mkdtempSync( resolve( tmpdir(), 'lexbunker-docs-' ) );
const wordpress = startWordPress( {
	plugin,
	port,
	out,
	outAt: OUT_AT,
	steps: [ { step: 'wp-cli', command: `wp eval-file wp-content/plugins/lexbunker/bin/docs.php ${ OUT_AT }/${ SAID }` } ],
} );
process.on( 'exit', () => {
	wordpress.stop();
	rmSync( out, { recursive: true, force: true } );
} );
process.on( 'SIGINT', () => process.exit( 130 ) );

const made = await wordpress.booted( BOOT_MS );
let said = '';
try {
	said = readFileSync( resolve( out, SAID ), 'utf8' ).trim();
} catch ( e ) {}
if ( ! made || ! said ) {
	console.error( 'The pages were not made: ' + wordpress.log().trim().split( '\n' ).slice( -6 ).join( ' ' ) );
	process.exit( 1 );
}
console.log( said );
process.exit( said.includes( 'Nothing is undescribed.' ) ? 0 : 1 );
