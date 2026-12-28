<?php
/**
 * What "Connect an agent…" in the explorer needs to know of this site: where
 * the MCP server answers, who is signed in, where WordPress makes an
 * application password for them, and, when it will not make one, why.
 *
 * The dialog itself is assets/connect.js. It asks WordPress's own REST
 * routes for the password, so nothing here makes or keeps one.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The REST route the MCP server in includes/tools.php answers at. */
const LEXBUNKER_MCP_ROUTE = 'lexbunker/mcp';

/** WordPress's REST route for the signed-in user's application passwords. */
const LEXBUNKER_PASSWORDS_ROUTE = 'wp/v2/users/me/application-passwords';

/**
 * The facts the dialog starts with. Both addresses come from rest_url(), so
 * they are right on a site with pretty links and on one without.
 *
 * @return array{address: string, user: string, server: string, passwords: string, blocked: string}
 */
function lexbunker_connect(): array {
	$user = wp_get_current_user();
	return array(
		'address'   => esc_url_raw( rest_url( LEXBUNKER_MCP_ROUTE ) ),
		'user'      => (string) $user->user_login,
		'server'    => lexbunker_connect_server_name(),
		'passwords' => esc_url_raw( rest_url( LEXBUNKER_PASSWORDS_ROUTE ) ),
		'blocked'   => lexbunker_connect_blocked( $user ),
	);
}

/**
 * The name this site goes by in an agent's settings: "lexbunker" and the
 * site's address in letters, digits and dashes, so two sites' entries sit
 * side by side instead of one replacing the other.
 *
 * @return string
 */
function lexbunker_connect_server_name(): string {
	$home = wp_parse_url( home_url() );
	$site = ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? '-' . $home['port'] : '' ) . ( $home['path'] ?? '' );
	return trim( 'lexbunker-' . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $site ) ), '-' );
}

/**
 * What stands in the way of an application password, said to the person
 * with what to do about it; empty when nothing does.
 *
 * WordPress makes application passwords only on a site served over https
 * or one whose environment type is "local", and a site may turn them off
 * altogether or for one user.
 *
 * @param WP_User|null $user The person signed in. With nobody named, only the site is asked.
 *
 * @return string
 */
function lexbunker_connect_blocked( ?WP_User $user = null ): string {
	if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
		return __( 'WordPress makes the password an agent signs in with only on a site that uses https, or one marked as local. If this site is on your own computer, add define( \'WP_ENVIRONMENT_TYPE\', \'local\' ); to wp-config.php, then open this again.', 'lexbunker' );
	}
	if ( $user ? ! wp_is_application_passwords_available_for_user( $user ) : ! wp_is_application_passwords_available() ) {
		return __( 'An agent signs in with a WordPress application password, and they are turned off on this site. Whoever runs the site can turn them on again.', 'lexbunker' );
	}
	return '';
}
