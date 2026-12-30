#!/usr/bin/env node
/**
 * Builds the zip a person downloads, and checks it before saying so.
 *
 *   node bin/build-zip.mjs
 *
 * Writes build/lexbunker-<version>.zip and build/lexbunker.zip, the same
 * file under a name that does not change, so a link to
 * releases/latest/download/lexbunker.zip always finds the newest. Each holds
 * one top-level folder, lexbunker/, with only what runs (bin/release.mjs
 * decides what that is). The version is read from the plugin's header and
 * must be the same in the version constant, readme.txt's Stable tag and
 * package.json; the build stops when they differ.
 *
 * The zip is then unpacked into a scratch folder and read as a site would:
 * the plugin header, readme.txt, and `php -l` on every PHP file the plugin
 * itself holds. Exits 1, naming each fault, when anything is wrong.
 */
import { execFileSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { BUILD, SLUG, buildRelease, filesIn } from './release.mjs';

const plugin = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );

/** The release's folders PHP is linted in: the plugin's own code, not Composer's packages. */
const OWN_PHP = [ 'lexbunker.php', 'uninstall.php', 'includes' ];

/** A sentence per place the version is written that does not agree with the plugin header. */
export function versionFaults( folder = plugin ) {
	const read = ( name ) => readFileSync( join( folder, name ), 'utf8' );
	const header = read( 'lexbunker.php' ).match( /^\s*\*\s*Version:\s*(\S+)/m )?.[ 1 ];
	const found = {
		'the version constant': read( 'lexbunker.php' ).match( /const LEXBUNKER_VERSION = '([^']+)'/ )?.[ 1 ],
		'readme.txt Stable tag': read( 'readme.txt' ).match( /^Stable tag:\s*(\S+)/m )?.[ 1 ],
	};
	if ( existsSync( join( folder, 'package.json' ) ) ) {
		found[ 'package.json' ] = JSON.parse( read( 'package.json' ) ).version;
	}
	const faults = header ? [] : [ 'lexbunker.php has no Version in its header.' ];
	for ( const [ where, version ] of Object.entries( found ) ) {
		if ( version !== header ) {
			faults.push( `${ where } says ${ version ?? 'nothing' }, the plugin header says ${ header }.` );
		}
	}
	return faults;
}

/** The plugin's version, from its header. */
export const versionOf = ( folder = plugin ) => readFileSync( join( folder, 'lexbunker.php' ), 'utf8' ).match( /^\s*\*\s*Version:\s*(\S+)/m )?.[ 1 ];

/**
 * Unpacks a zip into a scratch folder and reads it as a site would.
 *
 * @param {string} zip     The zip.
 * @param {string} version The version it should hold.
 * @return {string[]} A sentence for each fault; none when it is sound.
 */
export function zipFaults( zip, version ) {
	const scratch = mkdtempSync( join( tmpdir(), 'lexbunker-zip-' ) );
	const faults = [];
	try {
		execFileSync( 'unzip', [ '-q', zip, '-d', scratch ] );
		const top = execFileSync( 'ls', [ scratch ], { encoding: 'utf8' } ).trim().split( '\n' );
		if ( top.length !== 1 || top[ 0 ] !== SLUG ) {
			return [ `The zip's top level is ${ top.join( ', ' ) }, not ${ SLUG }/ alone.` ];
		}
		const folder = join( scratch, SLUG );
		const main = readFileSync( join( folder, 'lexbunker.php' ), 'utf8' );
		// Requires Plugins must name the Presence API's slug and nothing else, or WordPress drops it without a word.
		for ( const field of [ 'Plugin Name:       LexBunker', `Version:           ${ version }`, 'Requires Plugins:  presence-api\n', 'Text Domain:       lexbunker' ] ) {
			if ( ! main.includes( field ) ) {
				faults.push( `The plugin header lacks "${ field.replace( /\s+/g, ' ' ).trim() }".` );
			}
		}
		const readme = readFileSync( join( folder, 'readme.txt' ), 'utf8' );
		if ( ! /^=== LexBunker ===/.test( readme ) || ! readme.includes( `Stable tag: ${ version }` ) ) {
			faults.push( `readme.txt is not a LexBunker readme at ${ version }.` );
		}
		const own = filesIn( folder ).filter( ( f ) => f.endsWith( '.php' ) && OWN_PHP.some( ( p ) => f === p || f.startsWith( p + '/' ) ) );
		for ( const file of own ) {
			try {
				execFileSync( 'php', [ '-l', join( folder, file ) ], { stdio: 'pipe' } );
			} catch ( error ) {
				faults.push( `php -l fails on ${ file }: ${ String( error.stdout ).trim() }` );
			}
		}
		console.log( `unpacked ${ filesIn( folder ).length } files; php -l read ${ own.length } PHP files` );
	} finally {
		rmSync( scratch, { recursive: true, force: true } );
	}
	return faults;
}

if ( process.argv[ 1 ] && resolve( process.argv[ 1 ] ) === fileURLToPath( import.meta.url ) ) {
	const faults = versionFaults();
	if ( faults.length ) {
		faults.forEach( ( f ) => console.error( f ) );
		process.exit( 1 );
	}
	const version = versionOf();
	const built = buildRelease();
	const versioned = resolve( BUILD, `${ SLUG }-${ version }.zip` );
	copyFileSync( built.zip, versioned );
	faults.push( ...built.faults, ...zipFaults( versioned, version ) );
	console.log( `${ relative( plugin, versioned ) } and ${ relative( plugin, built.zip ) }: ${ ( built.bytes / 1024 / 1024 ).toFixed( 1 ) } MB` );
	faults.forEach( ( f ) => console.error( f ) );
	process.exit( faults.length ? 1 : 0 );
}
