<?php
/**
 * Updates from the plugin's GitHub releases, for a site that did not get the
 * plugin from WordPress.org. Twice a day at most, the Plugins screen asks
 * GitHub's public API which release is newest and, when it is newer than
 * this one, offers it like any other update. The one request carries no
 * site address, no account and no list of what is installed; its answer is
 * kept for twelve hours, and when it fails the plugin says nothing and tries
 * again later.
 *
 * `define( 'LEXBUNKER_NO_UPDATE_CHECK', true );` in wp-config.php, or the
 * `lexbunker_check_for_updates` filter returning false, turns it off.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

// The GitHub repository the releases are in, as owner/name. A fork names its own in wp-config.php,
// and an empty name turns the check off.
if ( ! defined( 'LEXBUNKER_UPDATE_REPO' ) ) {
	define( 'LEXBUNKER_UPDATE_REPO', 'LexBunker/LexBunker' );
}

/** The name of the release asset every release carries, so the newest release's zip is found by name. */
const LEXBUNKER_UPDATE_ASSET = 'lexbunker.zip';

/** The plugin's folder name on a site, which is the slug an update is looked for under. */
const LEXBUNKER_UPDATE_SLUG = 'lexbunker';

/** The name the answer is kept under. */
const LEXBUNKER_UPDATE_KEY = 'lexbunker_latest_release';

/** How long an answer is kept before GitHub is asked again. */
const LEXBUNKER_UPDATE_KEPT = 12 * HOUR_IN_SECONDS;

/** How long a failed ask is remembered, so a site GitHub cannot be reached from does not try on every screen. */
const LEXBUNKER_UPDATE_RETRY = HOUR_IN_SECONDS;

/** How long the ask may take, in seconds. */
const LEXBUNKER_UPDATE_TIMEOUT = 5;

/** How many characters of a commit name it on screen, as `git rev-parse --short` does. */
const LEXBUNKER_COMMIT_SHORT = 7;

/** The most bytes read of one file git keeps: HEAD, a ref and a worktree's .git are one line; packed-refs is a line for each branch and tag. */
const LEXBUNKER_GIT_FILE_MAX = 1048576;

add_filter( 'pre_set_site_transient_update_plugins', 'lexbunker_offer_update' );
add_filter( 'plugins_api', 'lexbunker_describe_update', 10, 3 );

/**
 * Whether the update check is on: the repository is named and the site has not turned it off.
 *
 * @return bool
 */
function lexbunker_update_check_enabled(): bool {
	if ( ( defined( 'LEXBUNKER_NO_UPDATE_CHECK' ) && LEXBUNKER_NO_UPDATE_CHECK ) || '' === LEXBUNKER_UPDATE_REPO ) {
		return false;
	}
	/**
	 * Whether the Plugins screen may ask GitHub for the newest release.
	 *
	 * @param bool $on True unless the site turned the check off.
	 */
	return (bool) apply_filters( 'lexbunker_check_for_updates', true );
}

/**
 * The newest release, from the kept answer or from GitHub.
 *
 * @return array{version: string, url: string, package: string, notes: string}|null Null when there is none to offer.
 */
function lexbunker_latest_release(): ?array {
	if ( ! lexbunker_update_check_enabled() ) {
		return null;
	}
	$kept = get_transient( LEXBUNKER_UPDATE_KEY );
	if ( is_array( $kept ) ) {
		return array() === $kept ? null : $kept;
	}

	$answer  = wp_remote_get(
		'https://api.github.com/repos/' . LEXBUNKER_UPDATE_REPO . '/releases/latest',
		array(
			'timeout'    => LEXBUNKER_UPDATE_TIMEOUT,
			// WordPress's own user agent names the site's address; this one names only the plugin.
			'user-agent' => 'LexBunker-update-check',
			'headers'    => array( 'Accept' => 'application/vnd.github+json' ),
		)
	);
	$release = null;
	if ( ! is_wp_error( $answer ) && 200 === wp_remote_retrieve_response_code( $answer ) ) {
		$release = lexbunker_parse_release( json_decode( (string) wp_remote_retrieve_body( $answer ), true ) );
	}
	set_transient( LEXBUNKER_UPDATE_KEY, $release ?? array(), null === $release ? LEXBUNKER_UPDATE_RETRY : LEXBUNKER_UPDATE_KEPT );
	return $release;
}

/**
 * What a release is, from GitHub's answer: its version, its page, the zip to
 * install and the notes. A release with no zip of the expected name, or whose
 * zip is not on GitHub under this repository, is not offered.
 *
 * @param mixed $body GitHub's answer, decoded.
 * @return array{version: string, url: string, package: string, notes: string}|null
 */
function lexbunker_parse_release( $body ): ?array {
	if ( ! is_array( $body ) || ! is_string( $body['tag_name'] ?? null ) || ! empty( $body['draft'] ) || ! empty( $body['prerelease'] ) ) {
		return null;
	}
	$version = ltrim( $body['tag_name'], 'vV' );
	if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
		return null;
	}
	$home = 'https://github.com/' . LEXBUNKER_UPDATE_REPO . '/';
	foreach ( is_array( $body['assets'] ?? null ) ? $body['assets'] : array() as $asset ) {
		$link = is_array( $asset ) && ( $asset['name'] ?? '' ) === LEXBUNKER_UPDATE_ASSET ? (string) ( $asset['browser_download_url'] ?? '' ) : '';
		if ( str_starts_with( $link, $home . 'releases/download/' ) ) {
			return array(
				'version' => $version,
				'url'     => $home . 'releases/tag/' . $body['tag_name'],
				'package' => $link,
				'notes'   => is_string( $body['body'] ?? null ) ? $body['body'] : '',
			);
		}
	}
	return null;
}

/**
 * Adds the newest release to what the Plugins screen is told, when it is
 * newer than this one.
 *
 * @param mixed $transient What WordPress knows of plugin updates.
 * @return mixed The same, with this plugin's entry added.
 */
function lexbunker_offer_update( $transient ) {
	if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
		return $transient;
	}
	$release = lexbunker_latest_release();
	if ( null === $release || ! version_compare( $release['version'], LEXBUNKER_VERSION, '>' ) ) {
		return $transient;
	}
	$file                         = plugin_basename( LEXBUNKER_FILE );
	$transient->response[ $file ] = (object) array(
		'id'          => 'github.com/' . LEXBUNKER_UPDATE_REPO,
		'slug'        => LEXBUNKER_UPDATE_SLUG,
		'plugin'      => $file,
		'new_version' => $release['version'],
		'url'         => $release['url'],
		'package'     => $release['package'],
	);
	return $transient;
}

/**
 * Answers "View details" for this plugin with the release's notes.
 *
 * @param mixed  $result The answer so far; false when nothing has answered.
 * @param string $action What is asked; only `plugin_information` is answered.
 * @param mixed  $args   The request; its `slug` says which plugin.
 * @return mixed The plugin's details, or $result untouched for any other plugin.
 */
function lexbunker_describe_update( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || ! is_object( $args ) || LEXBUNKER_UPDATE_SLUG !== ( $args->slug ?? '' ) ) {
		return $result;
	}
	$release = lexbunker_latest_release();
	if ( null === $release ) {
		return $result;
	}
	return (object) array(
		'name'          => 'LexBunker',
		'slug'          => LEXBUNKER_UPDATE_SLUG,
		'version'       => $release['version'],
		'homepage'      => 'https://lexbunker.org/',
		'download_link' => $release['package'],
		'sections'      => array(
			'description' => esc_html__( 'A court case\'s papers in one place: browse the files, search every page, scans included, and let an agent read them over MCP.', 'lexbunker' ),
			'changelog'   => wpautop( esc_html( $release['notes'] ) ),
		),
	);
}

/**
 * The line that says which LexBunker this is, as the foot of the More menu
 * and of Help show it: the version, and the short commit when the plugin
 * runs from a git checkout, so someone running it from source can tell
 * which code is live.
 *
 * @return string
 */
function lexbunker_version_line(): string {
	$commit = lexbunker_commit( dirname( LEXBUNKER_FILE ) );
	return 'LexBunker ' . LEXBUNKER_VERSION . ( '' === $commit ? '' : " ($commit)" );
}

/**
 * The short commit a git checkout of the plugin is at, read from the files
 * git keeps in the plugin's own .git: no git command is run, and no folder
 * above the plugin is looked at, so a release kept inside a site's own
 * repository does not take that repository's commit. A .git is a folder, or
 * in a worktree a file naming the folder that holds its HEAD; the branch
 * HEAD names is a file of its own or a line of packed-refs.
 *
 * @param string $root The plugin's folder.
 * @return string Seven hex characters, or empty when there is no .git, as in a release, or anything in it is missing or not as git writes it.
 */
function lexbunker_commit( string $root ): string {
	$git = $root . '/.git';
	if ( is_file( $git ) ) {
		if ( ! preg_match( '/^gitdir: (.+?)\s*$/', lexbunker_git_file( $git ), $named ) ) {
			return '';
		}
		$git = path_is_absolute( $named[1] ) ? $named[1] : $root . '/' . $named[1];
	}
	if ( ! is_dir( $git ) ) {
		return '';
	}
	// A worktree's folder holds its HEAD; the branches are in the main checkout's, which its commondir names.
	$common = trim( lexbunker_git_file( $git . '/commondir' ) );
	$common = '' === $common ? $git : ( path_is_absolute( $common ) ? $common : $git . '/' . $common );
	$head   = trim( lexbunker_git_file( $git . '/HEAD' ) );
	if ( ! preg_match( '#^ref: (refs/[A-Za-z0-9._/-]+)$#', $head, $ref ) ) {
		// A detached HEAD is the commit itself.
		return lexbunker_short_commit( $head );
	}
	if ( str_contains( $ref[1], '..' ) ) {
		return '';
	}
	foreach ( array( $git, $common ) as $folder ) {
		$loose = trim( lexbunker_git_file( $folder . '/' . $ref[1] ) );
		if ( '' !== $loose ) {
			return lexbunker_short_commit( $loose );
		}
	}
	foreach ( explode( "\n", lexbunker_git_file( $common . '/packed-refs' ) ) as $line ) {
		$parts = explode( ' ', trim( $line ) );
		if ( 2 === count( $parts ) && $parts[1] === $ref[1] ) {
			return lexbunker_short_commit( $parts[0] );
		}
	}
	return '';
}

/**
 * The first characters of a commit's name, when it is one.
 *
 * @param string $name What a ref or HEAD holds.
 * @return string The short commit, or empty when the name is not 40 or 64 hex characters.
 */
function lexbunker_short_commit( string $name ): string {
	return preg_match( '/^(?:[0-9a-f]{40}|[0-9a-f]{64})$/', $name ) ? substr( $name, 0, LEXBUNKER_COMMIT_SHORT ) : '';
}

/**
 * One of the small files git keeps, as text.
 *
 * @param string $path The file.
 * @return string What it holds, or empty when it is not a readable file or is larger than one of git's would be.
 */
function lexbunker_git_file( string $path ): string {
	if ( ! is_file( $path ) || ! is_readable( $path ) || filesize( $path ) > LEXBUNKER_GIT_FILE_MAX ) {
		return '';
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small file on this computer.
	$text = file_get_contents( $path );
	return false === $text ? '' : $text;
}
