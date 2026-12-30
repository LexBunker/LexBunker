<?php
/**
 * Whether an agent is reading right now, kept in the Presence API plugin,
 * which LexBunker requires (the `Requires Plugins` line of lexbunker.php).
 *
 * Each answer the MCP server gives writes a row in one room,
 * LEXBUNKER_PRESENCE_ROOM, for the person the agent signs in as
 * (lexbunker_agent_here(), from includes/reads.php). The row lasts
 * LEXBUNKER_AGENT_HERE seconds and holds nothing of a case: no case, paper,
 * page, tool or words searched for. The screen asks whether such a row is
 * there each time it asks for the newest line (lexbunker_route_reads()), and
 * lights the mark while one is.
 *
 * LexBunker writes the row on the server because the agent's password reaches
 * only the MCP route (includes/connect.php). It reads only functions the
 * Presence API calls stable, and finds the version it needs by one of them,
 * since lexbunker/ loads before presence-api/ and a check made as this file
 * loads would always fail.
 *
 * WordPress will not activate LexBunker without the Presence API, but an
 * update, a deactivation or a setting can leave it missing, older, recording
 * nothing or waiting for its table. Then the front page says what to do
 * (lexbunker_render_not_ready()) and the agent's tools answer only that
 * (lexbunker_agent_refusal()), so an agent never reads where the person could
 * not see it reading.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The Presence API room an agent's rows are written in. */
const LEXBUNKER_PRESENCE_ROOM = 'lexbunker/explorer';

/** What each agent row's client ID starts with; the ID of the person the agent signs in as follows it. */
const LEXBUNKER_AGENT_CLIENT = 'lexbunker-agent-';

/** Seconds an agent counts as reading after an answer: longer than the screen's slowest ask, so no answer goes unseen. */
const LEXBUNKER_AGENT_HERE = 20;

/** The oldest Presence API that LexBunker can use, the first with wp_presence_admin_state(). */
const LEXBUNKER_PRESENCE_LEAST = '0.20.0';

add_filter( 'mcp_adapter_pre_tool_call', 'lexbunker_agent_refusal', 10, 4 );

/**
 * What keeps the Presence API from serving LexBunker, asked when a request is
 * answered: '' when it is ready; 'missing' when it is not active; 'old' when it
 * is older than LEXBUNKER_PRESENCE_LEAST; 'off' when it records nothing; or
 * 'pending' when its table is missing or from an older version of it, until
 * someone opens the site's admin.
 *
 * @return string
 */
function lexbunker_presence_missing(): string {
	if ( ! function_exists( 'wp_presence_is_available' ) ) {
		return 'missing';
	}
	if ( ! function_exists( 'wp_presence_admin_state' ) ) {
		return 'old';
	}
	if ( ! wp_presence_recording_enabled() ) {
		return 'off';
	}
	return wp_presence_is_available() ? '' : 'pending';
}

/**
 * Says that the agent of a person has just answered: writes or renews that
 * person's row in LEXBUNKER_PRESENCE_ROOM for LEXBUNKER_AGENT_HERE seconds,
 * with nothing in it.
 *
 * @param int $user_id The person the agent signs in as.
 * @return bool Whether the row was written.
 */
function lexbunker_agent_here( int $user_id ): bool {
	if ( $user_id < 1 || '' !== lexbunker_presence_missing() ) {
		return false;
	}
	return true === wp_set_presence(
		LEXBUNKER_PRESENCE_ROOM,
		LEXBUNKER_AGENT_CLIENT . $user_id,
		array(),
		array(
			'user_id'    => $user_id,
			'expires_in' => LEXBUNKER_AGENT_HERE,
		)
	);
}

/**
 * Whether any agent answered in the last LEXBUNKER_AGENT_HERE seconds. A row
 * counts only when its client ID names the person it was written for, as
 * lexbunker_agent_here() writes them.
 *
 * @return bool
 */
function lexbunker_agent_is_here(): bool {
	if ( '' !== lexbunker_presence_missing() ) {
		return false;
	}
	$rows = wp_get_presence(
		LEXBUNKER_PRESENCE_ROOM,
		array(
			'timeout'       => LEXBUNKER_AGENT_HERE,
			'client_prefix' => LEXBUNKER_AGENT_CLIENT,
		)
	);
	foreach ( $rows as $row ) {
		$row  = (object) $row;
		$user = (int) ( $row->user_id ?? 0 );
		$id   = (string) ( $row->client_id ?? '' );
		$own  = LEXBUNKER_AGENT_CLIENT . $user;
		if ( $user > 0 && $own === $id ) {
			return true;
		}
	}
	return false;
}

/**
 * Refuses a call to one of LexBunker's tools while the Presence API is not
 * ready, before the tool runs, so nothing is read and no line is kept. Hangs
 * on the MCP Adapter's `mcp_adapter_pre_tool_call`; another plugin's server
 * is let through.
 *
 * @param mixed  $args      What the tool was asked, or an error already.
 * @param string $tool_name The tool, as MCP names it. Not used.
 * @param mixed  $mcp_tool  The adapter's tool. Not used.
 * @param mixed  $server    The adapter's server.
 * @return mixed What the tool was asked, unchanged, or the refusal.
 */
function lexbunker_agent_refusal( $args, $tool_name = '', $mcp_tool = null, $server = null ) {
	unset( $tool_name, $mcp_tool );
	if ( is_wp_error( $args ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || 'lexbunker' !== $server->get_server_id() || '' === lexbunker_presence_missing() ) {
		return $args;
	}
	return new WP_Error( 'lexbunker_presence_missing', __( 'LexBunker’s tools are off until the Presence API plugin is ready on this site. Ask the person to open LexBunker in a browser, which says what to do.', 'lexbunker' ) );
}

/**
 * What is wrong, said to a person, for a reason lexbunker_presence_missing()
 * gave.
 *
 * @param string $why The reason.
 * @return string
 */
function lexbunker_presence_reason( string $why ): string {
	switch ( $why ) {
		case 'old':
			/* translators: %s: the oldest Presence API version LexBunker can use. */
			return sprintf( __( 'This site’s Presence API is older than %s, the first version LexBunker can use.', 'lexbunker' ), LEXBUNKER_PRESENCE_LEAST );
		case 'off':
			return __( 'The Presence API is recording nothing on this site, so turn on “Record who is working where in the admin” under Settings, General.', 'lexbunker' );
		case 'pending':
			return __( 'The Presence API’s table is not ready yet, and it is made or brought up to date the next time anyone opens the site’s admin.', 'lexbunker' );
		default:
			return __( 'The Presence API plugin is not active on this site, and LexBunker uses it to show you when your agent is reading.', 'lexbunker' );
	}
}

/**
 * The one way on from the page that says the Presence API is not ready: a
 * screen of the admin the person may open, as `url` and `label`, or, for
 * someone who may not, only a `label` that says whom to ask.
 *
 * @param string $why The reason lexbunker_presence_missing() gave.
 * @return array{url: string, label: string}
 */
function lexbunker_presence_action( string $why ): array {
	switch ( $why ) {
		case 'old':
			return current_user_can( 'update_plugins' )
				? array(
					'url'   => admin_url( 'plugins.php' ),
					'label' => __( 'Open the Plugins screen', 'lexbunker' ),
				)
				: array(
					'url'   => '',
					'label' => __( 'Ask an administrator of this site to update it.', 'lexbunker' ),
				);
		case 'off':
			return current_user_can( 'manage_options' )
				? array(
					'url'   => admin_url( 'options-general.php' ),
					'label' => __( 'Open Settings, General', 'lexbunker' ),
				)
				: array(
					'url'   => '',
					'label' => __( 'Ask an administrator of this site to turn it on.', 'lexbunker' ),
				);
		case 'pending':
			return array(
				'url'   => admin_url(),
				'label' => __( 'Open the site’s admin', 'lexbunker' ),
			);
		default:
			return current_user_can( 'activate_plugins' )
				? array(
					'url'   => admin_url( 'plugins.php' ),
					'label' => __( 'Open the Plugins screen', 'lexbunker' ),
				)
				: array(
					'url'   => '',
					'label' => __( 'Ask an administrator of this site to install and activate it.', 'lexbunker' ),
				);
	}
}

/**
 * The doctor's answer for the Presence API: `ready`, or what keeps it from
 * serving LexBunker.
 *
 * @return string
 */
function lexbunker_presence_doctor(): string {
	switch ( lexbunker_presence_missing() ) {
		case '':
			return __( 'ready', 'lexbunker' );
		case 'old':
			/* translators: %s: the oldest Presence API version LexBunker can use. */
			return sprintf( __( 'older than %s; update it on the Plugins screen', 'lexbunker' ), LEXBUNKER_PRESENCE_LEAST );
		case 'off':
			return __( 'recording nothing; turn it on under Settings, General', 'lexbunker' );
		case 'pending':
			return __( 'its table is made the next time someone opens the site’s admin', 'lexbunker' );
		default:
			return __( 'not active; the front page and the agent’s tools wait for it', 'lexbunker' );
	}
}

/**
 * Prints, in place of the papers, a page that says the Presence API is not
 * ready and the one thing to do about it, drawn as the first visit is
 * (assets/explorer.css). The caller sends the status and ends the request.
 *
 * @param string $why The reason lexbunker_presence_missing() gave.
 */
function lexbunker_render_not_ready( string $why ): void {
	$title  = __( 'LexBunker needs the Presence API plugin', 'lexbunker' );
	$action = lexbunker_presence_action( $why );
	// phpcs:disable WordPress.WP.EnqueuedResources -- like the explorer, this document has no wp_head().
	?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( plugins_url( 'assets/favicon.svg', LEXBUNKER_FILE ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( lexbunker_asset_url( 'explorer.css' ) ); ?>">
</head>
<body>
<div class="lexbunker">
<main class="lexbunker-first lexbunker-not-ready">
<h1><?php echo esc_html( $title ); ?></h1>
<p><?php echo esc_html( lexbunker_presence_reason( $why ) ); ?></p>
	<?php if ( '' !== $action['url'] ) : ?>
<a class="lexbunker-button is-primary is-large" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a>
	<?php else : ?>
<p><?php echo esc_html( $action['label'] ); ?></p>
	<?php endif; ?>
</main>
</div>
</body>
</html>
	<?php
	// phpcs:enable WordPress.WP.EnqueuedResources
}
