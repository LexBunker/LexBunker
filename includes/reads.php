<?php
/**
 * What an agent has read: a line for each answer one of the tools
 * gave over MCP, kept on this site so the person whose case it is can see
 * what was asked for and when.
 *
 * A line says when, which tool, which case and what was asked: the words
 * searched for, the paper and page read, the span of a timeline, the
 * citation made. It never holds the answer. Only an answer given through
 * the MCP server is written down (lexbunker_record_read() hangs on the MCP
 * Adapter's own hook), so what a person reads on the screen or asks at the
 * command line leaves no line, and neither does a call that was refused or
 * found nothing to read.
 *
 * The lines are in a table of their own, the newest LEXBUNKER_READS_KEPT of
 * them, and go nowhere. The screen asks for them as the person signed in
 * (assets/reads.js); an application password is refused, so an agent
 * can neither read nor clear its own trail.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** The shape of the reads table. Raise it when the columns change. */
const LEXBUNKER_READS_SCHEMA = '1';

/** How many lines are kept: the newest, the oldest dropped as new ones come. */
const LEXBUNKER_READS_KEPT = 500;

/** Characters of a search or a citation a line keeps at most. */
const LEXBUNKER_READS_SAID = 200;

/** The MCP server whose answers are written down: this plugin's own (lexbunker_register_mcp_server()). */
const LEXBUNKER_READS_SERVER = 'lexbunker';

add_action( 'init', 'lexbunker_reads_maybe_install' );
add_action( 'rest_api_init', 'lexbunker_register_reads_routes' );
add_filter( 'mcp_adapter_tool_call_result', 'lexbunker_record_read', 10, 5 );

/**
 * The name of the reads table on this site.
 *
 * @return string
 */
function lexbunker_reads_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'lexbunker_reads';
}

/** Makes the reads table when this site has none, or has an older shape of it. */
function lexbunker_reads_maybe_install(): void {
	global $wpdb;
	if ( LEXBUNKER_READS_SCHEMA === get_option( 'lexbunker_reads_schema' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = lexbunker_reads_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
at bigint(20) unsigned NOT NULL DEFAULT 0,
tool varchar(20) NOT NULL DEFAULT '',
case_id bigint(20) unsigned NOT NULL DEFAULT 0,
case_name varchar(255) NOT NULL DEFAULT '',
paper_id bigint(20) unsigned NOT NULL DEFAULT 0,
page int(10) unsigned NOT NULL DEFAULT 0,
said text NOT NULL,
PRIMARY KEY  (id)
) {$charset};"
	);
	// The version is recorded only once the table is there, so a site where it could not be made tries again on its next load.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks the database itself whether the plugin's own table exists; asked once, when the table changes shape.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
		update_option( 'lexbunker_reads_schema', LEXBUNKER_READS_SCHEMA );
	}
}

/**
 * Who may see what an agent has read: someone who may read the cases,
 * signed in to this site in a browser. An application password is refused,
 * whoever's it is, since that is what an agent holds
 * (includes/connect.php), and the request must carry the mark the screen
 * signs its own requests with.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_see_reads( $request = null ) {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return false;
	}
	$mark = $request instanceof WP_REST_Request ? (string) $request->get_header( 'x_wp_nonce' ) : '';
	if ( null !== rest_get_authenticated_app_password() || ! wp_verify_nonce( $mark, 'wp_rest' ) ) {
		return new WP_Error( 'lexbunker_reads_in_person', __( 'What an agent has read is shown only to a person signed in to this site in a browser. An application password may not see it or clear it.', 'lexbunker' ), array( 'status' => 403 ) );
	}
	return true;
}

/**
 * Who may clear what an agent has read: someone who may change the
 * record (lexbunker_can_write()), in person as lexbunker_can_see_reads()
 * means it.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_clear_reads( $request = null ) {
	$seen = lexbunker_can_see_reads( $request );
	return true === $seen ? lexbunker_can_write() : $seen;
}

/** Registers the two routes the screen asks: the lines, and clearing them. */
function lexbunker_register_reads_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/reads',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => 'lexbunker_can_see_reads',
				'callback'            => 'lexbunker_route_reads',
				'args'                => array(
					'rows' => array(
						'type'        => 'integer',
						'default'     => 0,
						'minimum'     => 0,
						'maximum'     => LEXBUNKER_READS_KEPT,
						'description' => 'How many of the newest lines to give. With none, the answer is only the last line and how long ago it was.',
					),
				),
			),
			array(
				'methods'             => 'DELETE',
				'permission_callback' => 'lexbunker_can_clear_reads',
				'callback'            => 'lexbunker_route_clear_reads',
			),
		)
	);
}

/**
 * Answers the screen: `last`, the newest line or null; `ago`, the seconds
 * since it by this site's own clock, or null; `reading`, whether an agent
 * answered in the last LEXBUNKER_AGENT_HERE seconds, as the Presence API
 * keeps it (lexbunker_agent_is_here()); `kept`, how many lines there are;
 * and `rows`, the newest of them, as many as were asked for.
 *
 * @param WP_REST_Request $request The request.
 *
 * @return array
 */
function lexbunker_route_reads( WP_REST_Request $request ): array {
	$rows = (int) $request['rows'];
	$last = lexbunker_reads( 1 );
	return array(
		'last'    => $last ? $last[0] : null,
		'ago'     => $last ? max( 0, time() - $last[0]['at'] ) : null,
		'reading' => lexbunker_agent_is_here(),
		'kept'    => lexbunker_reads_count(),
		'rows'    => $rows ? lexbunker_reads( $rows ) : array(),
	);
}

/**
 * Clears the lines, and says how many there were.
 *
 * @return array
 */
function lexbunker_route_clear_reads(): array {
	return array( 'cleared' => lexbunker_clear_reads() );
}

/**
 * The newest lines, newest first.
 *
 * @param int $limit   How many at most.
 * @param int $case_id Only the lines about this case, when given.
 * @return list<array{id: int, at: int, tool: string, case_id: int, case: string, paper: int, page: int, said: string}>
 */
function lexbunker_reads( int $limit = LEXBUNKER_READS_KEPT, int $case_id = 0 ): array {
	global $wpdb;
	$limit = max( 1, min( LEXBUNKER_READS_KEPT, $limit ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the reads table is the plugin's own, and only $wpdb reaches it; it changes with every answer an agent is given, so nothing is cached.
	$rows = $case_id
		? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE case_id = %d ORDER BY id DESC LIMIT %d', lexbunker_reads_table(), $case_id, $limit ), ARRAY_A )
		: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', lexbunker_reads_table(), $limit ), ARRAY_A );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
	return array_map(
		static fn ( array $row ): array => array(
			'id'      => (int) $row['id'],
			'at'      => (int) $row['at'],
			'tool'    => (string) $row['tool'],
			'case_id' => (int) $row['case_id'],
			'case'    => (string) $row['case_name'],
			'paper'   => (int) $row['paper_id'],
			'page'    => (int) $row['page'],
			'said'    => (string) $row['said'],
		),
		(array) $rows
	);
}

/**
 * How many lines are kept.
 *
 * @return int
 */
function lexbunker_reads_count(): int {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the reads table is the plugin's own, and its count changes with every answer an agent is given.
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', lexbunker_reads_table() ) );
}

/**
 * Removes the lines: all of them, or those about one case.
 *
 * @param int $case_id The case whose lines go; 0 for every line.
 * @return int How many were removed.
 */
function lexbunker_clear_reads( int $case_id = 0 ): int {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the reads table is the plugin's own, and only $wpdb reaches it.
	$gone = $case_id
		? $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE case_id = %d', lexbunker_reads_table(), $case_id ) )
		: $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', lexbunker_reads_table() ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
	return (int) $gone;
}

/**
 * Writes one line, and drops the lines older than the newest
 * LEXBUNKER_READS_KEPT. Each line is a row of its own, so two answers
 * given at the same moment are both written.
 *
 * @param array{tool: string, case_id: int, case: string, paper: int, page: int, said: string} $read The line.
 * @param int|null                                                                             $at   When, as time() counts; now when left out.
 * @return int The line's id, or 0 when it could not be written.
 */
function lexbunker_keep_read( array $read, ?int $at = null ): int {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the reads table is the plugin's own, and only $wpdb reaches it.
	$kept = $wpdb->insert(
		lexbunker_reads_table(),
		array(
			'at'        => $at ?? time(),
			'tool'      => substr( $read['tool'], 0, 20 ),
			'case_id'   => $read['case_id'],
			'case_name' => mb_substr( $read['case'], 0, 255 ),
			'paper_id'  => $read['paper'],
			'page'      => $read['page'],
			'said'      => $read['said'],
		),
		array( '%d', '%s', '%d', '%s', '%d', '%d', '%s' )
	);
	if ( ! $kept ) {
		return 0;
	}
	$id = (int) $wpdb->insert_id;
	if ( $id > LEXBUNKER_READS_KEPT ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', lexbunker_reads_table(), $id - LEXBUNKER_READS_KEPT ) );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
	return $id;
}

/**
 * A search or a citation cut to what a line keeps, with its spaces evened.
 *
 * @param string $text The words.
 *
 * @return string
 */
function lexbunker_read_words( string $text ): string {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	return mb_strlen( $text ) > LEXBUNKER_READS_SAID ? mb_substr( $text, 0, LEXBUNKER_READS_SAID - 1 ) . '…' : $text;
}

/**
 * The line for one answer a tool gave: which case, which paper and page
 * when it was one page of one paper, and `said`, what was done in a few
 * words that follow "Your agent": "read NYSCEF Doc. No. 12 at 3", "searched
 * “temporary custody”". Null when the tool is not one of them.
 *
 * @param string $tool   The tool, as the plugin names it after "lexbunker/": `document`.
 * @param array  $input  What the tool was asked.
 * @param array  $answer What it answered.
 * @return array{tool: string, case_id: int, case: string, paper: int, page: int, said: string}|null
 */
function lexbunker_read_line( string $tool, array $input, array $answer ): ?array {
	$case = lexbunker_find_case( (string) ( $input['case'] ?? '' ) );
	$line = array(
		'tool'    => $tool,
		'case_id' => $case ? $case['id'] : 0,
		'case'    => $case ? $case['name'] : '',
		'paper'   => 0,
		'page'    => 0,
		'said'    => '',
	);
	switch ( $tool ) {
		case 'case-status':
			$line['said'] = isset( $answer['cases'] ) ? 'asked which cases are here' : 'asked where the case stands';
			break;
		case 'search':
			$line['said'] = 'searched “' . lexbunker_read_words( (string) ( $input['query'] ?? '' ) ) . '”';
			break;
		case 'document':
			$number = lexbunker_number_from( $input['number'] ?? null );
			$named  = $case && null === $number ? lexbunker_papers_by_file( $case['id'], trim( (string) ( $input['file'] ?? '' ) ) ) : array();
			$paper  = $case && null !== $number ? lexbunker_paper_by_number( $case['id'], $number ) : ( $named[0] ?? null );
			if ( $paper ) {
				$line['paper'] = (int) $paper['id'];
				$line['page']  = (int) ( $answer['page'] ?? 1 );
			}
			$line['said'] = 'read ' . lexbunker_read_words( (string) ( $answer['cite'] ?? '' ) );
			break;
		case 'timeline':
			$from         = trim( (string) ( $input['from'] ?? '' ) );
			$to           = trim( (string) ( $input['to'] ?? '' ) );
			$span         = '' !== $from && '' !== $to ? ", {$from} to {$to}" : ( '' !== $from ? ", from {$from}" : ( '' !== $to ? ", to {$to}" : '' ) );
			$line['said'] = 'looked at the timeline' . lexbunker_read_words( $span );
			break;
		case 'cite':
			$cites        = array_filter( array_map( 'strval', array_column( (array) ( $answer['cites'] ?? array() ), 'cite' ) ) );
			$line['said'] = 'cited ' . lexbunker_read_words( implode( '; ', $cites ) );
			break;
		case 'emails':
			$line['said'] = 'listed mail' . lexbunker_read_words( ' (' . (int) ( $answer['total'] ?? 0 ) . ' found)' );
			break;
		case 'email-thread':
			$line['said'] = 'read a mail thread of ' . (int) ( $answer['messages'] ?? 0 );
			break;
		case 'orders':
			$line['said'] = 'listed the orders and their notices of entry';
			break;
		case 'email-coverage':
			$line['said'] = 'asked how much mail the case holds';
			break;
		case 'trial':
			$line['said'] = 'listed the Trial set';
			break;
		default:
			return null;
	}
	return $line;
}

/**
 * Writes down an answer the MCP server gave, and passes the answer on as
 * it was. Hangs on the MCP Adapter's `mcp_adapter_tool_call_result`, which
 * runs for a tool called over MCP and for nothing else.
 *
 * Nothing is written for another plugin's server, for a tool that is not
 * one of them, or for a call that ended in an error: the agent was
 * told only what was wrong, and read nothing. An answer that is kept also
 * says, in the Presence API, that the person's agent is reading
 * (lexbunker_agent_here()).
 *
 * @param mixed  $result    What the tool answered.
 * @param mixed  $args      What it was asked.
 * @param string $tool_name The tool, as MCP names it: `lexbunker-document`.
 * @param mixed  $mcp_tool  The adapter's tool. Not used.
 * @param mixed  $server    The adapter's server.
 * @return mixed The answer, unchanged.
 */
function lexbunker_record_read( $result, $args = array(), $tool_name = '', $mcp_tool = null, $server = null ) {
	unset( $mcp_tool );
	if ( ! is_array( $result ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || LEXBUNKER_READS_SERVER !== $server->get_server_id() ) {
		return $result;
	}
	$tool = (string) preg_replace( '/^lexbunker[-\/]/', '', (string) $tool_name );
	$line = lexbunker_read_line( $tool, is_array( $args ) ? $args : array(), $result );
	if ( $line && lexbunker_keep_read( $line ) ) {
		lexbunker_agent_here( get_current_user_id() );
	}
	return $result;
}
