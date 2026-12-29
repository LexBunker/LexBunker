#!/usr/bin/env node
/**
 * Builds the folder a person installs, and its zip.
 *
 *   node bin/release.mjs
 *
 * The plugin's own folder is a development tree: it holds the scripts in
 * bin/, the generated docs, the dotfiles and the packages Composer and npm
 * fetched to build with. A release holds only what runs: lexbunker.php,
 * includes/, assets/ with the OCR engine in assets/vendor, vendor/ as
 * `composer install --no-dev` makes it, readme.txt and LICENSE. composer.json
 * goes too: WordPress.org's Plugin Check asks for it beside a vendor/ folder
 * Composer made, so a reader can see what the folder was made from.
 *
 * It writes build/lexbunker/ and build/lexbunker.zip, prints how many files
 * the release holds and the zip's size, and exits with 1 when a file that
 * must ship is missing or one that must not is there. Composer's packages
 * are fetched into a scratch folder, so this tree's own vendor/ and
 * assets/vendor/, which a running site may be using, are not touched.
 */
import { execFileSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readdirSync, rmSync, statSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const plugin = resolve( here, '..' );

/** The folder the release is built in, beside its zip. Both are ignored by git. */
export const BUILD = resolve( plugin, 'build' );
/** The plugin's folder name on a site, which is also its slug. */
export const SLUG = 'lexbunker';

/** What is copied from this tree as it stands. assets/vendor and vendor/ are built, not copied. */
const COPIED = [ 'lexbunker.php', 'uninstall.php', 'includes', 'assets', 'readme.txt', 'LICENSE', 'composer.json' ];

/** Files a release cannot work without, one from each part of it. */
export const MUST_SHIP = [
	'lexbunker.php',
	'uninstall.php',
	'readme.txt',
	'LICENSE',
	'composer.json',
	'includes/record.php',
	'includes/tools.php',
	'includes/explorer.php',
	'includes/updates.php',
	'includes/class-lexbunker-cli.php',
	'assets/explorer.js',
	'assets/explorer.css',
	'assets/vendor/pdfjs/pdf.min.js',
	'assets/vendor/tesseract/worker.min.js',
	'assets/vendor/tesseract/lang/eng.traineddata.gz',
	'vendor/autoload.php',
	'vendor/smalot/pdfparser/src/Smalot/PdfParser/Parser.php',
	'vendor/wordpress/mcp-adapter/includes/Core/McpAdapter.php',
];

/** What a release never holds, at its top: the development tree's own things. A dotfile is refused wherever it is. */
export const MUST_NOT_SHIP = [ 'bin', 'docs', 'build', 'node_modules', 'package.json', 'package-lock.json', 'composer.lock', 'phpcs.xml.dist' ];

/**
 * Every file under a folder, by its path inside the folder.
 *
 * @param {string} folder The folder.
 * @return {string[]} The paths, sorted.
 */
export function filesIn( folder ) {
	const files = [];
	const walk = ( dir ) => {
		for ( const entry of readdirSync( dir, { withFileTypes: true } ) ) {
			const path = join( dir, entry.name );
			if ( entry.isDirectory() ) {
				walk( path );
			} else {
				files.push( relative( folder, path ) );
			}
		}
	};
	walk( folder );
	return files.sort();
}

/**
 * What is wrong with a built release: each file that must ship and is
 * missing, and each thing that must not ship and is there.
 *
 * @param {string} folder The release's folder.
 * @return {string[]} A sentence for each fault; none when the release is whole.
 */
export function releaseFaults( folder ) {
	if ( ! existsSync( folder ) ) {
		return [ `${ folder } is not there.` ];
	}
	const faults = MUST_SHIP.filter( ( file ) => ! existsSync( resolve( folder, file ) ) ).map( ( file ) => `${ file } is missing.` );
	for ( const name of MUST_NOT_SHIP ) {
		if ( existsSync( resolve( folder, name ) ) ) {
			faults.push( `${ name } must not ship.` );
		}
	}
	for ( const file of filesIn( folder ) ) {
		if ( file.split( '/' ).some( ( part ) => part.startsWith( '.' ) ) ) {
			faults.push( `${ file } is a hidden file.` );
		}
	}
	return faults;
}

/** Removes every dotfile and dot-folder under a folder: Composer's packages bring their own .gitignore and the like. */
function dropHidden( folder ) {
	for ( const entry of readdirSync( folder, { withFileTypes: true } ) ) {
		const path = join( folder, entry.name );
		if ( entry.name.startsWith( '.' ) ) {
			rmSync( path, { recursive: true, force: true } );
		} else if ( entry.isDirectory() ) {
			dropHidden( path );
		}
	}
}

/**
 * Builds build/lexbunker/ and build/lexbunker.zip.
 *
 * @return {{ folder: string, zip: string, files: number, bytes: number, faults: string[] }} Where the release and its zip are, how many files it holds, the zip's size, and what is wrong with it.
 */
export function buildRelease() {
	const folder = resolve( BUILD, SLUG );
	const zip = resolve( BUILD, SLUG + '.zip' );
	rmSync( BUILD, { recursive: true, force: true } );
	mkdirSync( folder, { recursive: true } );

	for ( const name of COPIED ) {
		cpSync( resolve( plugin, name ), resolve( folder, name ), {
			recursive: true,
			// This tree's own copy of the OCR engine may be stale or absent; the release gets a fresh one below.
			filter: ( from ) => relative( plugin, from ) !== join( 'assets', 'vendor' ),
		} );
	}
	execFileSync( 'node', [ resolve( here, 'vendor-assets.mjs' ), resolve( folder, 'assets/vendor' ) ], { stdio: 'ignore' } );

	// Composer installs into the folder its composer.json is in, so it is given a scratch one.
	const scratch = mkdtempSync( resolve( tmpdir(), 'lexbunker-release-' ) );
	try {
		for ( const name of [ 'composer.json', 'composer.lock' ] ) {
			cpSync( resolve( plugin, name ), resolve( scratch, name ) );
		}
		execFileSync( 'composer', [ 'install', '--no-dev', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader', '--working-dir', scratch ], { stdio: 'ignore' } );
		cpSync( resolve( scratch, 'vendor' ), resolve( folder, 'vendor' ), { recursive: true } );
	} finally {
		rmSync( scratch, { recursive: true, force: true } );
	}
	dropHidden( folder );

	const faults = releaseFaults( folder );
	// -X leaves out the extra file attributes of the machine that built it.
	execFileSync( 'zip', [ '-rqX', zip, SLUG ], { cwd: BUILD } );
	return { folder, zip, files: filesIn( folder ).length, bytes: statSync( zip ).size, faults };
}

if ( process.argv[ 1 ] && resolve( process.argv[ 1 ] ) === fileURLToPath( import.meta.url ) ) {
	const built = buildRelease();
	console.log( `${ built.files } files, ${ ( built.bytes / 1024 / 1024 ).toFixed( 1 ) } MB zipped, in ${ relative( plugin, built.zip ) }` );
	for ( const fault of built.faults ) {
		console.error( fault );
	}
	process.exit( built.faults.length ? 1 : 0 );
}
