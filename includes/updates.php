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

add_filter( 'pre_set_site_transient_update_plugins', 'lexbunker_offer_update' );
add_filter( 'plugins_api', 'lexbunker_describe_update', 10, 3 );

/** Whether the update check is on: the repository is named and the site has not turned it off. */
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
		'homepage'      => 'https://lexbunker.com/',
		'download_link' => $release['package'],
		'sections'      => array(
			'description' => esc_html__( 'A court case\'s papers in one place: browse the files, search every page, and let an agent read them over MCP.', 'lexbunker' ),
			'changelog'   => wpautop( esc_html( $release['notes'] ) ),
		),
	);
}
