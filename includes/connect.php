<?php
/**
 * What "Connect an agent…" in the explorer needs to know of this site: where
 * the MCP server answers, who is signed in, where WordPress makes an
 * application password for them, and, when it will not make one, why; and
 * how far that password reaches, which is the MCP server and nothing else.
 *
 * The dialog itself is assets/connect.js. It asks WordPress's own REST
 * routes for the password, with this plugin's mark in the password's
 * `app_id`, so nothing here makes or keeps one. WordPress lets an
 * application password reach every REST route its user can, and its user is
 * usually an administrator, so a password with the mark, or under one of the
 * names the dialog gives, is refused everywhere but the MCP server: when it
 * signs in (lexbunker_agent_password_errors(), which also covers XML-RPC,
 * and lexbunker_agent_password_said(), which answers with the refusal) and
 * again before any route answers (lexbunker_agent_password_dispatch()).
 * Every other application password is left as WordPress has it.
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
 * The mark on the application password "Connect an agent…" makes: a UUID of
 * this plugin's own, kept by WordPress in the password's `app_id`, which
 * WordPress sets only when the password is made and lets no one change.
 */
const LEXBUNKER_AGENT_APP_ID = '3e4c1a8d-7996-4252-8b7e-78f189d7ac0b';

/**
 * The name that password goes by, under Users, Profile, Application
 * Passwords, then the names earlier releases gave it. A password made before
 * the mark existed has a name and no mark, so it is known by its name.
 */
const LEXBUNKER_AGENT_PASSWORD_NAMES = array( 'Agent (LexBunker)', 'Assistant (LexBunker)', 'Claude (LexBunker)' );

/**
 * Ends every application password the plugin knows as the agent's, for every
 * user that has one. The limit that keeps the password to the MCP tools lives
 * in this plugin's hooks, so once the plugin is off the password would be an
 * ordinary one with its user's full powers.
 *
 * @return int How many were removed.
 */
function lexbunker_end_agent_passwords(): int {
	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		return 0;
	}
	$ended = 0;
	foreach ( get_users(
		array(
			'meta_key' => '_application_passwords',
			'fields'   => 'ID',
		)
	) as $user_id ) {
		foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user_id ) as $item ) {
			if ( lexbunker_is_agent_password( $item ) && WP_Application_Passwords::delete_application_password( (int) $user_id, $item['uuid'] ) === true ) {
				++$ended;
			}
		}
	}
	return $ended;
}

add_action( 'wp_authenticate_application_password_errors', 'lexbunker_agent_password_errors', 10, 3 );
add_filter( 'rest_authentication_errors', 'lexbunker_agent_password_said', 91 );
add_filter( 'rest_pre_dispatch', 'lexbunker_agent_password_dispatch', PHP_INT_MAX, 3 );

/**
 * The facts the dialog starts with. Both addresses come from rest_url(), so
 * they are right on a site with pretty links and on one without.
 *
 * @return array{address: string, user: string, server: string, passwords: string, app: string, names: string[], blocked: string}
 */
function lexbunker_connect(): array {
	$user = wp_get_current_user();
	return array(
		'address'   => esc_url_raw( rest_url( LEXBUNKER_MCP_ROUTE ) ),
		'user'      => (string) $user->user_login,
		'server'    => lexbunker_connect_server_name(),
		'passwords' => esc_url_raw( rest_url( LEXBUNKER_PASSWORDS_ROUTE ) ),
		'app'       => LEXBUNKER_AGENT_APP_ID,
		'names'     => LEXBUNKER_AGENT_PASSWORD_NAMES,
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

/**
 * Whether an application password is the one "Connect an agent…" makes:
 * it carries the plugin's mark, or goes by one of the names the dialog
 * gives, as one made before the mark does.
 *
 * @param array $item The password's details, as WordPress keeps them.
 *
 * @return bool
 */
function lexbunker_is_agent_password( array $item ): bool {
	return LEXBUNKER_AGENT_APP_ID === ( $item['app_id'] ?? '' ) || in_array( $item['name'] ?? '', LEXBUNKER_AGENT_PASSWORD_NAMES, true );
}

/**
 * Whether the agent's password may ask a REST route: the MCP server's
 * alone. WordPress matches a route without its case and without a slash at
 * the end, so this does too; any other spelling is refused.
 *
 * @param string $route The route asked for, as `/lexbunker/mcp`.
 *
 * @return bool
 */
function lexbunker_agent_may_ask( string $route ): bool {
	return 0 === strcasecmp( '/' . LEXBUNKER_MCP_ROUTE, untrailingslashit( $route ) );
}

/**
 * What the agent's password is told where it may not go.
 *
 * @return WP_Error
 */
function lexbunker_agent_password_refusal(): WP_Error {
	return new WP_Error( 'lexbunker_agent_only', __( 'This password is for your agent\'s tools only.', 'lexbunker' ), array( 'status' => 403 ) );
}

/**
 * Refuses the agent's password as it signs in, unless the request is a REST
 * request for the MCP server. WordPress takes application passwords on REST
 * and XML-RPC requests, and on any other a plugin names an API request, so
 * this refuses it on XML-RPC and on those too. A refused password signs no
 * one in, and a REST request is answered with the refusal and a 403.
 *
 * @param WP_Error $error The reasons the password is refused, which this adds to.
 * @param WP_User  $user  Who the password belongs to.
 * @param array    $item  The password's details.
 */
function lexbunker_agent_password_errors( WP_Error $error, $user, array $item ): void {
	if ( ! lexbunker_is_agent_password( $item ) ) {
		return;
	}
	// rest_api_loaded() reads the route from this query var before it marks the request as REST.
	$route = defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $GLOBALS['wp'] ) ? ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ) : '';
	if ( is_string( $route ) && '' !== $route && lexbunker_agent_may_ask( $route ) ) {
		return;
	}
	$refusal = lexbunker_agent_password_refusal();
	$error->add( $refusal->get_error_code(), $refusal->get_error_message(), $refusal->get_error_data() );
}

/**
 * Answers a REST request with the refusal when the agent's password was
 * refused as it signed in, instead of going on as if no one had signed in.
 *
 * WordPress tries an application password only once something asks who is
 * signed in, and on a REST request that can come after it has looked for the
 * password's errors (rest_application_password_check_errors(), at priority
 * 90), so this asks first and then looks. Any other password's errors are
 * left to WordPress.
 *
 * @param mixed $result What the request is answered with so far: empty to go on.
 *
 * @return mixed
 */
function lexbunker_agent_password_said( $result ) {
	global $wp_rest_application_password_status;
	if ( ! empty( $result ) ) {
		return $result;
	}
	wp_get_current_user();
	return is_wp_error( $wp_rest_application_password_status ) && 'lexbunker_agent_only' === $wp_rest_application_password_status->get_error_code() ? $wp_rest_application_password_status : $result;
}

/**
 * Refuses a REST request signed in with the agent's password before any
 * route but the MCP server's answers it. This is the second of two locks:
 * it holds for the route the request was matched to, for each request in a
 * batch, and for a request another plugin answers early, since it runs last.
 *
 * @param mixed           $result  What answers the request so far: null to go on to the route.
 * @param WP_REST_Server  $server  The REST server.
 * @param WP_REST_Request $request The request.
 *
 * @return mixed
 */
function lexbunker_agent_password_dispatch( $result, $server, $request ) {
	$uuid = rest_get_authenticated_app_password();
	if ( null === $uuid || ! $request instanceof WP_REST_Request || lexbunker_agent_may_ask( $request->get_route() ) ) {
		return $result;
	}
	$item = WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid );
	return $item && lexbunker_is_agent_password( $item ) ? lexbunker_agent_password_refusal() : $result;
}
