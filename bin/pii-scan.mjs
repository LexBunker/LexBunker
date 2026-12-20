#!/usr/bin/env node
/**
 * Read every tracked file for anything that could be a real person, a real
 * matter, or a secret, and say where it is without printing what it found.
 *
 *   node bin/pii-scan.mjs            # the tracked tree
 *   node bin/pii-scan.mjs --quiet    # counts only, for a hook
 *   node bin/pii-scan.mjs build      # every file under a folder, tracked or not
 *
 * Exits non-zero when something is flagged, so the pre-commit hook and CI
 * refuse it. A case number, address or figure that belongs to a fixture is
 * invented on purpose: the invented shapes below are what the fixtures use,
 * and anything outside them is what this is for. Nothing from a real matter
 * belongs in this repository, so nothing real is listed here either.
 */
import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

const quiet = process.argv.includes( '--quiet' );
const folder = process.argv.slice( 2 ).find( ( a ) => ! a.startsWith( '--' ) );

// What is read. Lock files list a library's authors, and an image holds no
// text worth reading this way.
const SKIP = [ 'build/', 'composer.lock', 'package-lock.json' ];
/** Lock files by name, left out wherever they are. */
const LOCK_FILES = [ 'composer.lock', 'package-lock.json' ];
const SKIP_EXT = [ '.png', '.jpg', '.jpeg', '.webp', '.mp4', '.ico', '.woff', '.woff2', '.ttf', '.pdf' ];

// The shapes the fixtures invent, which are never a real matter: a reserved
// documentation domain, a placeholder path, the 555 exchange, the SSN every
// redaction test uses.
const INVENTED = [
	/@[\w.-]*\.(?:example|test|invalid|localhost)$/i,
	/@example\.(?:com|org|net|gov|edu|us)$/i,
	// The invented firm the fixtures brief, and the shape a Gmail thread id
	// takes in the produce-emails help.
	/@roepoe\.com$/i,
	/@mail\.gmail\.com$/i,
	// The court's number in the docket fixtures.
	/\b100 200 3000\b/,
	/\/Users\/you\//,
	// A package at its version, as npm writes one (name@1.2.3), which reads like an address.
	/^[\w.+-]+@\d+\.\d+\.\d+[\w.-]*$/,
	// The word itself standing in for one: the sign-in WordPress Playground gives its throwaway site.
	/^password\s*[:=]\s*['"]password['"]$/i,
	// The CourtListener token the tests sign in with: forty hex digits in order.
	/'abcdef0123456789abcdef0123456789abcdef01'/,
	/\b555[)\s.\-]*\d{3}[\s.\-]*\d{4}\b/,
	/\b123-45-6789\b/,
	/\bExample (?:Lane|Street|Road|Avenue|Court)\b/,
	/\bMain (?:Street|St)\b/,
	/\bSample Road\b/,
];

// Every case number the fixtures, the docs and the demo use. A number that is
// not on this list is one nobody invented on purpose, which is the whole point
// of the list: add a new invented number here deliberately, and a real one
// never reaches it.
const INVENTED_NUMBERS = new Set( [
	'1:24-cv-00001', '1:24-cv-00123', '1:31-cv-01234', '1:32-cv-09876', '2-24-40125', '3-24-40125', '3-25-40311', '3-31-40125',
	'3:24-cv-06917', '3:31-cr-01234', '3:31-cv-01234', '3:32-cv-01234', '4:31-cv-01234', '4:31-cv-01235',
	'E2031004417', 'E2099000321', 'I2025703022', 'I2033099999', 'I2033111000',
	'I2099000100', 'I2099000123', 'I2099000222', 'I2099000333', 'I2099000444', 'I2099000456', 'I2099000789',
	'I2099077777', 'I2099088888', 'I2099099001', 'I2099099002',
] );

const PATTERNS = [
	[ 'index number', /\b[IE]\d{9,12}\b/g ],
	[ 'bankruptcy case number', /\b\d-\d{2}-\d{5}\b/g ],
	[ 'district case number', /\b\d:\d{2}-[a-z]{2,4}-\d{4,6}\b/g ],
	[ 'social security number', /\b\d{3}-\d{2}-\d{4}\b/g ],
	[ 'telephone number', /\b\(?\d{3}\)?[ .-]\d{3}[ .-]\d{4}\b/g ],
	[ 'street address', /\b\d{1,5}\s+[A-Z][a-z]+\s+(?:Street|St|Avenue|Ave|Road|Rd|Drive|Dr|Lane|Ln|Boulevard|Blvd)\b/g ],
	[ 'email address', /\b[\w.+-]+@[\w-]+\.[\w.]{2,}\b/g ],
	[ 'api key or token', /\b(?:sk-|ghp_|gho_|github_pat_|AKIA|xox[baprs]-)[A-Za-z0-9_-]{10,}/g ],
	[ 'private key', /-----BEGIN [A-Z ]*PRIVATE KEY-----/g ],
	[ 'password in code', /(?:password|passwd|secret|api_key|apikey|token)\s*[:=]\s*['"][^'"\s]{8,}['"]/gi ],
	[ "someone's home directory", /\/Users\/(?!you\/)[a-z][\w.-]*\//g ],
];

// An address the project itself answers at, and the courts and libraries it
// names in its own documentation.
const KNOWN = /@(?:lexbunker\.(?:com|org)|anthropic\.com|wordpress\.org|free\.law|noreply)/;

/**
 * The names of everything one line trips, minus what an invented fixture is
 * allowed to look like. Exported so a test can check the patterns and the
 * allow-list without running the scan itself over the whole tree.
 */
export function scanLine( line ) {
	const names = [];
	for ( const [ name, pattern ] of PATTERNS ) {
		pattern.lastIndex = 0;
		for ( const match of line.matchAll( pattern ) ) {
			const hit = match[ 0 ];
			if ( INVENTED.some( ( ok ) => ok.test( hit ) ) || KNOWN.test( hit ) || INVENTED_NUMBERS.has( hit ) ) {
				continue;
			}
			names.push( name );
		}
	}
	return names;
}

// The plugin never reports on its reader, so web analytics belongs nowhere in
// it. The names are joined so this file does not trip its own check.
const ANALYTICS = new RegExp( [ 'cloudflare', 'insights' ].join( '' ) + '|' + [ 'data-cf', 'beacon' ].join( '-' ), 'i' );

/**
 * Whether a file carries web analytics.
 */
export function carriesAnalytics( text ) {
	return ANALYTICS.test( text );
}

/**
 * Every tracked file worth reading, in the order `git ls-files` gives them.
 */
export function trackedFiles() {
	return execFileSync( 'git', [ 'ls-files' ], { encoding: 'utf8' } )
		.split( '\n' )
		.filter( Boolean )
		.filter( ( f ) => ! SKIP.some( ( s ) => f.includes( s ) ) && ! SKIP_EXT.some( ( e ) => f.endsWith( e ) ) );
}

/**
 * Every file under a folder worth reading, tracked or not: a generated tree
 * is read before it is committed. Only the binary kinds and the lock files
 * (which list a library's authors, as in the tracked tree) are left out; a
 * library or a build inside it is read like anything else.
 */
export function folderFiles( dir ) {
	return readdirSync( dir ).flatMap( ( name ) => {
		const path = join( dir, name );
		if ( statSync( path ).isDirectory() ) {
			return folderFiles( path );
		}
		return SKIP_EXT.some( ( e ) => path.endsWith( e ) ) || LOCK_FILES.includes( name ) ? [] : [ path ];
	} );
}

function main() {
	const files = folder ? folderFiles( folder ) : trackedFiles();
	const found = [];
	for ( const file of files ) {
		let text;
		try {
			text = readFileSync( file, 'utf8' );
		} catch {
			continue;
		}
		if ( carriesAnalytics( text ) ) {
			found.push( { name: 'web analytics', file, line: 1 } );
		}
		text.split( '\n' ).forEach( ( line, i ) => {
			for ( const name of scanLine( line ) ) {
				found.push( { name, file, line: i + 1 } );
			}
		} );
	}

	const counts = found.reduce( ( all, f ) => ( { ...all, [ f.name ]: ( all[ f.name ] || 0 ) + 1 } ), {} );
	console.log( `${ files.length } files read` );
	Object.entries( counts )
		.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
		.forEach( ( [ name, n ] ) => console.log( `${ String( n ).padStart( 5 ) }  ${ name }` ) );
	if ( ! found.length ) {
		console.log( 'nothing to answer for' );
		return 0;
	}
	if ( ! quiet ) {
		console.log( '\nwhere (the text itself is not printed):' );
		found.forEach( ( f ) => console.log( `  ${ f.name }: ${ f.file }:${ f.line }` ) );
	}
	return 1;
}

// Only runs the scan when invoked directly, so a test can import scanLine
// without walking the whole tracked tree.
if ( import.meta.url === `file://${ process.argv[ 1 ] }` ) {
	process.exit( main() );
}
