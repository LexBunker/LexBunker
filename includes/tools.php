<?php
/**
 * The tools an agent reads a case with, as WordPress abilities, and
 * the MCP server that offers them at /wp-json/lexbunker/mcp.
 *
 * Each tool answers one question whole and only reads. Every figure in an
 * answer comes from the record; a passage comes back as it is on the page.
 * The record is all a tool reaches: of a person's mail, only the messages
 * that person added to a case (includes/mail.php), and never the mailbox.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** Passages a search returns at most. */
const LEXBUNKER_SEARCH_LIMIT = 20;

/** Characters of the page shown either side of a found word. */
const LEXBUNKER_PASSAGE_REACH = 160;

/** Rows a timeline returns at most. */
const LEXBUNKER_TIMELINE_LIMIT = 200;

add_action( 'plugins_loaded', 'lexbunker_load_mcp_adapter', 1 );
add_action( 'wp_abilities_api_categories_init', 'lexbunker_register_tool_category' );
add_action( 'wp_abilities_api_init', 'lexbunker_register_tools' );
add_action( 'mcp_adapter_init', 'lexbunker_register_mcp_server' );
add_filter( 'mcp_adapter_initialize_response', 'lexbunker_name_server_icon', 10, 3 );

/**
 * Starts the MCP Adapter this plugin ships with. A site that also runs the
 * adapter as its own plugin shares the one instance.
 */
function lexbunker_load_mcp_adapter(): void {
	if ( class_exists( 'WP\\MCP\\Core\\McpAdapter' ) ) {
		WP\MCP\Core\McpAdapter::instance();
	}
}

/** Who may read a case: someone signed in who can edit posts, or the command line. */
function lexbunker_can_read(): bool {
	return ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'edit_posts' );
}

/**
 * Who may change the words the record keeps for a page, by keeping what OCR
 * read in their browser, correcting it or putting it back: someone signed in
 * who can edit what others wrote, since a paper belongs to the site and not
 * to whoever is reading it. The command line does not come through here; it
 * calls the functions the routes call.
 */
function lexbunker_can_write(): bool {
	return current_user_can( 'edit_others_posts' );
}

/**
 * The abilities the MCP server offers as tools, by the names WordPress knows
 * them by. An MCP client sees each with its slash as a dash:
 * `lexbunker-case-status`.
 *
 * @return list<string>
 */
function lexbunker_tool_names(): array {
	return array_keys( lexbunker_tools() );
}

/** Registers the category the abilities are filed under. */
function lexbunker_register_tool_category(): void {
	wp_register_ability_category(
		'lexbunker',
		array(
			'label'       => __( 'LexBunker', 'lexbunker' ),
			'description' => __( 'Reading the papers of a court case.', 'lexbunker' ),
		)
	);
}

/**
 * The tools, by ability name: what each is called and is for, what it
 * takes, and the function that answers it.
 *
 * @return array<string, array{label: string, description: string, input_schema: array, execute_callback: string}>
 */
function lexbunker_tools(): array {
	$case  = array(
		'type'        => 'string',
		'description' => 'Which case: its name, case number or slug. Leave out when the site holds one case.',
	);
	$tools = array(
		'lexbunker/case-status' => array(
			'label'            => __( 'Case status', 'lexbunker' ),
			'description'      => 'Where a case stands: how many papers are on file, the first and last filing, the last order, document numbers missing from the folder (`missing_on_file` says how many of them the case still knows something of, from the court\'s Document List or a message in its mail: ask the document or cite tool for those), pages nothing could read, and how many mail messages have been added to the case. Start here. On a site that holds several cases, leave `case` out and the answer is the cases themselves, each with its name and how many papers it has.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'case' => array(
						'type'        => 'string',
						'description' => 'Which case: its name, case number or slug. Leave out when the site holds one case, or to be told which cases it holds.',
					),
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_case_status',
		),
		'lexbunker/search'      => array(
			'label'            => __( 'Search', 'lexbunker' ),
			'description'      => 'Papers whose title uses the words, then every page that uses all of them, best first, each with its citation, page number and the passage as written around the match. Words in double quotes are an exact phrase, matched across line breaks and hyphenated line ends; without quotes, a page holding the words as one phrase ranks first, then one holding them close together, then one holding them anywhere. Mail added to the case is searched too: a message is found by its subject, by who it is from and to, and by its words, and comes with `file`, the name to open it by.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'query' => array(
						'type'        => 'string',
						'description' => 'Words to find. A page must contain all of them. Put words in double quotes to find them only as that exact phrase.',
					),
					'case'  => $case,
				),
				'required'   => array( 'query' ),
			),
			'execute_callback' => 'lexbunker_tool_search',
		),
		'lexbunker/document'    => array(
			'label'            => __( 'Document', 'lexbunker' ),
			'description'      => 'One page of one paper, word for word, with how many pages the paper has. read_by says whose words are quoted: text is the court\'s own, ocr is OCR\'s reading of a scan, edited is a person\'s correction of that reading, none means the page was not read. The transcript of a hearing is found by its day with the timeline tool; on a page of one that reads by line, `transcript` gives the page\'s own number and how to cite it by page and line. For a number the folder does not hold, the answer is an error that says what the case still knows of it (the court\'s Document List, or a message in the mail that names it, each with its source) and that the paper must be downloaded from the court and added to the folder.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'number' => array(
						'type'        => array( 'integer', 'string' ),
						'description' => 'The document number the court gave the paper: 5, or "5-1" for the first attachment to entry 5 of a federal docket. Left out for a paper that has none.',
					),
					'file'   => array(
						'type'        => 'string',
						'description' => 'For a paper with no document number (a transcript, a letter, an email saved as a PDF): its file\'s name, which is its `cite` on the timeline and what search gives in `cite` before " at ". For a mail message added to the case: the `file` its row gives on the timeline and in search.',
					),
					'page'   => array(
						'type'        => 'integer',
						'description' => 'Page to read. The first when left out.',
						'default'     => 1,
					),
					'case'   => $case,
				),
			),
			'execute_callback' => 'lexbunker_tool_document',
		),
		'lexbunker/timeline'    => array(
			'label'            => __( 'Timeline', 'lexbunker' ),
			'description'      => 'What was filed, heard and written between two days, oldest first. Each row is a `filing`, a numbered paper on the day it was filed; a `hearing`, a transcript on the day its cover says the hearing was held, or where its cover writes no day, the day its file is named for, with `dated` saying which (`cover` or `name`); or `mail`, a message a person added to the case, on the day it was sent, cited by who it is from and to, and read with the document tool by its `file`. A hearing is listed once; `also` names the other papers that hold a transcript of it. To find the transcript of a hearing, ask for its day and read the paper its row cites with the document tool. Leave both days out for the whole case.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'from' => array(
						'type'        => 'string',
						'description' => 'First day, yyyy-mm-dd.',
					),
					'to'   => array(
						'type'        => 'string',
						'description' => 'Last day, yyyy-mm-dd.',
					),
					'case' => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_timeline',
		),
		'lexbunker/cite'        => array(
			'label'            => __( 'Cite', 'lexbunker' ),
			'description'      => 'The citation for papers, written the way the court writes it; a mail message, named by its `file`, is cited by who it is from and to, its day and its subject. A passage of a transcript is cited by page and line: give the PDF `page` and the `line` (and `last_line`), and `transcript` is "Tr. 12:7-15", to the number the reporter printed on the page. For a number the folder does not hold, the entry has an empty `cite` and an `error` (and `not_in_folder`) saying what the case still knows of it, from the court\'s Document List or a message in the mail, each marked with its source.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'numbers'   => array(
						'type'        => 'array',
						'items'       => array( 'type' => array( 'integer', 'string' ) ),
						'description' => 'Document numbers to cite: 5, or "5-1" for an attachment to entry 5 of a federal docket.',
					),
					'file'      => array(
						'type'        => 'string',
						'description' => 'For a paper with no document number: its file\'s name, in place of `numbers`.',
					),
					'page'      => array(
						'type'        => 'integer',
						'description' => 'A page to pin the citation to, counted from the first page of the PDF.',
					),
					'line'      => array(
						'type'        => 'integer',
						'description' => 'On a transcript, the first numbered line of the passage on that page.',
					),
					'last_line' => array(
						'type'        => 'integer',
						'description' => 'On a transcript, the last numbered line of the passage. The same as `line` when left out.',
					),
					'case'      => $case,
				),
			),
			'execute_callback' => 'lexbunker_tool_cite',
		),
	);
	return $tools + lexbunker_mail_tools( $case );
}

/**
 * Registers the tools as WordPress abilities. All of them only read,
 * and answer whoever lexbunker_can_read() lets in.
 */
function lexbunker_register_tools(): void {
	foreach ( lexbunker_tools() as $name => $tool ) {
		wp_register_ability(
			$name,
			$tool + array(
				'category'            => 'lexbunker',
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => 'lexbunker_can_read',
				'meta'                => array(
					// Not on the Abilities REST routes: an agent reaches the tools through the MCP server alone, where each answer is listed (includes/reads.php).
					'show_in_rest' => false,
					'annotations'  => array(
						'readonly'   => true,
						'idempotent' => true,
					),
				),
			)
		);
	}
}

/**
 * Makes the MCP server that offers the tools, at the REST route
 * `lexbunker/mcp`, over HTTP.
 *
 * @param object $adapter The MCP Adapter.
 */
function lexbunker_register_mcp_server( $adapter ): void {
	$adapter->create_server(
		'lexbunker',
		'lexbunker',
		'mcp',
		'LexBunker',
		'The papers of a court case kept on this site, and the mail a person chose to add to it: where the case stands, full-text search by page, any page word for word, the filings, hearings and mail in order, and citations. It reads and never writes, and it does not reach the mailbox: only messages already added to a case.',
		LEXBUNKER_VERSION,
		array( 'WP\\MCP\\Transport\\HttpTransport' ),
		'WP\\MCP\\Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler',
		null,
		lexbunker_tool_names()
	);
}

/**
 * Gives the MCP server its picture: the plugin's own mark
 * (assets/favicon.svg), written into the answer to `initialize` so a client
 * that shows a server's icon has one to show and fetches nothing for it.
 *
 * MCP has let a server name its icons since 2025-11-25. A client that
 * speaks an older revision is answered as before: its revision has no
 * place for an icon, so the answer cannot be made with one and is left
 * alone. Another plugin's server is never touched.
 *
 * @param mixed $result The answer to `initialize`, as the MCP Adapter made it.
 * @param mixed $server The adapter's server.
 * @param mixed $schema The revision of MCP the client speaks.
 * @return mixed The answer, with the icon where the revision allows one.
 */
function lexbunker_name_server_icon( $result, $server = null, $schema = null ) {
	$mark = dirname( LEXBUNKER_FILE ) . '/assets/favicon.svg';
	if ( ! is_object( $result ) || ! is_object( $schema ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || 'lexbunker' !== $server->get_server_id() || ! is_readable( $mark ) ) {
		return $result;
	}
	try {
		$answer = json_decode( (string) wp_json_encode( $result ), true );
		if ( ! is_array( $answer ) || ! isset( $answer['serverInfo'] ) ) {
			return $result;
		}
		$answer['serverInfo']['icons'] = array(
			array(
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a picture of the plugin's own, written as the data: address MCP asks for.
				'src'      => 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $mark ) ),
				'mimeType' => 'image/svg+xml',
				'sizes'    => array( 'any' ),
			),
		);
		return $schema->fromArray( get_class( $result ), $answer );
	} catch ( Throwable $e ) {
		return $result;
	}
}

/**
 * The case a tool call is about, or an error that names the choices.
 *
 * @param mixed $input The tool's input.
 * @return array{id: int, slug: string, name: string, court: string, number: string, folder: string, papers: int, listed: bool}|WP_Error
 */
function lexbunker_tool_case( $input ) {
	$said = is_array( $input ) ? (string) ( $input['case'] ?? '' ) : '';
	$case = lexbunker_find_case( $said );
	if ( $case ) {
		return $case;
	}
	$names = wp_list_pluck( lexbunker_cases(), 'name' );
	if ( ! $names ) {
		return new WP_Error( 'lexbunker_no_case', 'No case has been added to this site yet.' );
	}
	return new WP_Error( 'lexbunker_which_case', ( '' === $said ? 'This site holds several cases. ' : "No case is called \"{$said}\". " ) . 'Say which: ' . implode( '; ', $names ) . '.' );
}

/**
 * Where a case stands, counted from the record.
 *
 * The answer holds `case` and `case_number`; `papers`, how many carry a
 * document number, and `other_files`, how many do not, a PDF that came with
 * a mail message among them; `messages`, how many mail messages a person
 * has added to the case, which none of the other figures count; `pages` in all;
 * `first_filed` and `last_filed`, as yyyy-mm-dd; `last_order`, the court's
 * latest decision, order or judgment, as lexbunker_tool_row() gives a paper,
 * or null; `missing_numbers`,
 * the document numbers below the highest that the folder does not hold, an
 * entry whose attachment alone is there among them;
 * `unread`, the citation or file name of each paper with a page nothing has
 * read or whose file could not be opened as it now is; and
 * `files_not_found`, how many papers' PDFs are no longer where
 * they were. A paper whose file has left the folder is counted there and
 * nowhere else in the answer.
 *
 * With no case named on a site that does not hold exactly one, there is no
 * case to report on and nothing wrong in the asking, so the answer holds
 * only `cases`: every case on the site, each with its `name` and how many
 * `papers` its folder holds, and none when nothing has been added yet.
 *
 * @param mixed $input The tool's input: `case`, when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_case_status( $input ) {
	$said  = is_array( $input ) ? trim( (string) ( $input['case'] ?? '' ) ) : '';
	$cases = lexbunker_cases();
	if ( '' === $said && 1 !== count( $cases ) ) {
		return array(
			'cases' => array_map(
				static fn ( array $held ): array => array(
					'name'   => $held['name'],
					'papers' => $held['papers'],
				),
				$cases
			),
		);
	}
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$record = lexbunker_papers( $case['id'], true );
	$held   = array_values( array_filter( $record, static fn ( array $p ): bool => ! $p['gone'] ) );
	// Mail is counted by itself: a message is not a file of the folder, and the day it was sent is not a filing.
	$papers   = array_values( array_filter( $held, static fn ( array $p ): bool => ! $p['mail'] ) );
	$numbered = array_values( array_filter( $papers, static fn ( array $p ): bool => null !== $p['number'] ) );
	$dated    = array_values( array_filter( array_column( $papers, 'filed' ) ) );
	sort( $dated );

	$last_order = null;
	foreach ( $numbered as $paper ) {
		if ( lexbunker_is_order( $paper['title'] ) && ( ! $last_order || $paper['filed'] >= $last_order['filed'] ) ) {
			$last_order = $paper;
		}
	}
	// An attachment is not its entry: 5-1 in the folder leaves 5 itself missing.
	$entries = array_map( static fn ( array $p ): int => lexbunker_number_parts( $p['number'] )[0], $numbered );
	$have    = array_filter( array_column( $numbered, 'number' ), 'is_int' );
	$missing = $entries ? array_values( array_diff( range( 1, max( $entries ) ), $have ) ) : array();
	$on_file = lexbunker_missing_known( $case['id'], $missing );
	$unread  = array();
	foreach ( $papers as $paper ) {
		if ( $paper['unread'] || $paper['failed'] ) {
			$unread[] = null === $paper['number'] ? $paper['file'] : lexbunker_cite( $case['court'], $paper['number'] );
		}
	}

	return array(
		'case'            => $case['name'],
		'case_number'     => $case['number'],
		'papers'          => count( $numbered ),
		'other_files'     => count( $papers ) - count( $numbered ),
		'messages'        => count( $held ) - count( $papers ),
		'pages'           => array_sum( array_column( $papers, 'pages' ) ),
		'first_filed'     => $dated[0] ?? '',
		'last_filed'      => $dated ? end( $dated ) : '',
		'last_order'      => $last_order ? lexbunker_tool_row( $case, $last_order ) : null,
		'missing_numbers' => $missing,
		'missing_on_file' => $on_file,
		'unread'          => $unread,
		'files_not_found' => count( array_filter( array_column( $record, 'missing' ) ) ),
	);
}

/**
 * The papers and pages of a case that hold what was asked for, best first
 * (includes/search.php): words in double quotes are an exact phrase, and
 * words outside them are each found anywhere on the page, a page that holds
 * them as one phrase ranked first, then one that holds them close together,
 * then one that holds them anywhere.
 *
 * The answer holds `titles`, the papers whose title holds the words, each as
 * lexbunker_tool_row() gives it; `passages`, the pages that hold them, at
 * most LEXBUNKER_SEARCH_LIMIT, each with its `cite` pinned to the page, the
 * paper's `title`, `filed` and `motion`, the `page`, the `passage` as
 * written around the place the page holds them best, `marks`, the words found
 * there as the passage has them, and `paper`, the paper's id; and `more`,
 * true when more pages hold them than were returned. A passage on a page of
 * a transcript that reads by line also has `transcript`
 * (lexbunker_tool_lines()), citing the first line of what was found.
 * A passage of a mail message is cited as the message is, with `file`, the
 * name the document tool opens it by; one of a PDF that came with a message
 * has `attached_to`, how that message is cited (lexbunker_tool_mail()).
 *
 * @param mixed $input The tool's input: `query`, and `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_search( $input ) {
	global $wpdb;
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$terms = lexbunker_search_terms( (string) ( $input['query'] ?? '' ) );
	if ( ! $terms['phrases'] && ! $terms['words'] ) {
		return new WP_Error( 'lexbunker_no_query', 'Say what to search for.' );
	}
	$papers = array_column( lexbunker_papers( $case['id'] ), null, 'id' );
	if ( ! $papers ) {
		return array(
			'titles'   => array(),
			'passages' => array(),
		);
	}

	$titles = array();
	foreach ( $papers as $paper ) {
		if ( lexbunker_search_title( $paper['title'], $terms ) ) {
			$titles[] = lexbunker_tool_row( $case, $paper );
		}
	}

	$found    = lexbunker_search_pages( $papers, $terms, LEXBUNKER_SEARCH_LIMIT );
	$passages = array();
	foreach ( $found['pages'] as $hit ) {
		$paper      = $papers[ $hit['paper_id'] ];
		$shown      = lexbunker_search_passage( $hit['body'], $terms, LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'] );
		$passages[] = array(
			'cite'    => lexbunker_tool_cite_of( $case, $paper, $hit['page'] ),
			'title'   => $paper['title'],
			'filed'   => $paper['filed'],
			'motion'  => $paper['motion'],
			'page'    => $hit['page'],
			'passage' => $shown['passage'],
			'marks'   => $shown['marks'],
			'paper'   => $paper['id'],
		) + lexbunker_tool_mail( $paper ) + lexbunker_tool_lines( $paper, $hit['body'], $shown['line'] );
	}
	return array(
		'titles'   => $titles,
		'passages' => $passages,
		'more'     => $found['total'] > LEXBUNKER_SEARCH_LIMIT,
	);
}

/**
 * The words either side of the first place a page uses a word, as written,
 * with the lines the court stamps on every page left out: they are the same
 * on each page and say nothing about what was found.
 *
 * @param string $body The page's words.
 * @param string $word The word to show the page around.
 */
function lexbunker_passage( string $body, string $word ): string {
	$body  = lexbunker_without_stamps( $body );
	$at    = max( 0, (int) mb_stripos( $body, $word ) );
	$start = max( 0, $at - LEXBUNKER_PASSAGE_REACH );
	// Begin on a whole word.
	if ( $start > 0 ) {
		$space = mb_strpos( $body, ' ', $start );
		$start = false !== $space && $space < $at ? $space + 1 : $start;
	}
	$text = mb_substr( $body, $start, $at - $start + mb_strlen( $word ) + LEXBUNKER_PASSAGE_REACH );
	$more = $start + mb_strlen( $text ) < mb_strlen( $body );
	$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	return ( $start > 0 ? '… ' : '' ) . $text . ( $more ? ' …' : '' );
}

/**
 * One page of one paper, word for word.
 *
 * The answer holds `cite`, pinned to the page; the paper's `title` and `filed`
 * date; `page`, the page read, and `pages`, how many the paper has;
 * `read_by`, whose words they are (`text`, `ocr`, `edited` or `none`); and
 * `text`, the page's words, empty for a page nothing has read. On a page of
 * a transcript that reads by line, `transcript` is added
 * (lexbunker_tool_lines()), citing the whole page by its own number. A mail
 * message is one page: the headers a reader sees, then its words; `filed`
 * is the day it was sent.
 *
 * @param mixed $input The tool's input: `number`, or `file` for a paper with none, `page` (the first when left out), and `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_document( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$number = lexbunker_number_from( $input['number'] ?? null );
	$file   = trim( (string) ( $input['file'] ?? '' ) );
	if ( null !== $number ) {
		$paper = lexbunker_paper_by_number( $case['id'], $number );
		if ( ! $paper ) {
			$facts = lexbunker_missing_facts( $case['id'], $number );
			return new WP_Error( 'lexbunker_no_paper', $facts['say'], array( 'not_in_folder' => $facts ) );
		}
	} elseif ( '' !== $file ) {
		$named = lexbunker_papers_by_file( $case['id'], $file );
		if ( 1 !== count( $named ) ) {
			return new WP_Error( 'lexbunker_no_paper', $named ? sprintf( '%d files in this case\'s folder are called "%s", so the name does not say which.', count( $named ), $file ) : "No file called \"{$file}\" is in this case's folder." );
		}
		$paper = $named[0];
	} else {
		return new WP_Error( 'lexbunker_which_paper', 'Say which paper: its document number, or its file\'s name when it has no number.' );
	}
	// A paper is cited by the number the court gave it, or else by its file's name, as search cites it; a mail message by who it is from and to.
	$cite = static fn ( int $at = 0 ): string => lexbunker_tool_cite_of( $case, $paper, $at );
	$page = max( 1, (int) ( $input['page'] ?? 1 ) );
	$read = lexbunker_page( $paper['id'], $page );
	if ( ! $read ) {
		return new WP_Error( 'lexbunker_no_page', sprintf( 1 === $paper['pages'] ? '%s has %d page.' : '%s has %d pages.', $cite(), $paper['pages'] ) );
	}
	return array(
		'cite'    => $cite( $page ),
		'title'   => $paper['title'],
		'filed'   => $paper['filed'],
		'page'    => $page,
		'pages'   => $paper['pages'],
		'read_by' => $read['source'],
		'text'    => LEXBUNKER_READ_NONE === $read['source'] ? '' : $read['body'],
	) + lexbunker_tool_mail( $paper ) + lexbunker_mail_read_facts( $case['id'], $paper ) + lexbunker_tool_lines( $paper, LEXBUNKER_READ_NONE === $read['source'] ? '' : (string) $read['body'] );
}

/**
 * How a page of a transcript is cited by page and line, for a tool's
 * answer: `transcript`, holding `page`, the number the reporter printed on
 * the page; `lines`, how many numbered lines it has; and `cite`, "Tr.
 * 12:7-15". The lines cited are the ones asked for; or the first line that
 * uses `$word`; or the whole page.
 *
 * Nothing is added, and the citation stays the one to the PDF's page, when
 * the paper is not a transcript, when the page's words do not keep each
 * line with its number or its own number cannot be told
 * (lexbunker_transcript_page()), or when a line asked for is not on it. A
 * line is never guessed.
 *
 * @param array  $paper The paper, as lexbunker_paper_row() gives it.
 * @param string $body  The words on the page.
 * @param string $word  A word to cite the line of, or '' for none.
 * @param int    $first The first line to cite, or 0 for none.
 * @param int    $last  The last line to cite; the first when 0.
 * @return array{transcript?: array{page: int, lines: int, cite: string}}
 */
function lexbunker_tool_lines( array $paper, string $body, string $word = '', int $first = 0, int $last = 0 ): array {
	if ( LEXBUNKER_KIND_TRANSCRIPT !== $paper['kind'] || '' === $body ) {
		return array();
	}
	$read = lexbunker_transcript_page( $body );
	if ( ! $read || null === $read['page'] ) {
		return array();
	}
	$count = count( $read['lines'] );
	if ( $first > 0 ) {
		$last = $last > 0 ? $last : $first;
		if ( $last < $first || $last > $count ) {
			return array();
		}
	} else {
		$first = 1;
		$last  = $count;
		foreach ( '' === $word ? array() : $read['lines'] as $at => $line ) {
			if ( false !== mb_stripos( $line, $word ) ) {
				$first = $at;
				$last  = $at;
				break;
			}
		}
	}
	return array(
		'transcript' => array(
			'page'  => $read['page'],
			'lines' => $count,
			'cite'  => lexbunker_transcript_cite( $read['page'], $first, $last ),
		),
	);
}

/**
 * What happened in a case between two days, oldest first: its filings, each
 * a numbered paper on the day it was filed; its hearings, each a
 * transcript on the day its cover says it was held; and its mail, each
 * message a person added on the day it was sent. A transcript that was
 * filed is listed for both days. A day's hearing is one row however many
 * papers hold a transcript of it (lexbunker_hearings()): the fullest, with
 * the others it was also found in under `also`. Within a day the rows run by
 * document number, an attachment after its entry, the papers the court gave
 * none last, and a day's mail in the order it was sent.
 *
 * The answer holds `rows`, at most LEXBUNKER_TIMELINE_LIMIT, each a paper as
 * lexbunker_tool_row() gives it with two things before: `date`, the day the
 * row is listed on, and `event`, which is `filing`, `hearing` or `mail`; a hearing
 * has `dated`, `cover` or `name` for where its day was read (a cover that
 * writes no day leaves the day its file is named for, lexbunker_keep_transcript()),
 * and one found in more than one paper `also`, how each of the others is cited;
 * and `more`, true when the span holds more than were returned.
 *
 * @param mixed $input The tool's input: `from` and `to`, each a day or left out, and `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_timeline( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$from   = (string) ( $input['from'] ?? '' );
	$to     = (string) ( $input['to'] ?? '' );
	$rows   = array();
	$papers = lexbunker_papers( $case['id'] );
	$within = static fn ( string $day ): bool => '' !== $day && ( '' === $from || $day >= $from ) && ( '' === $to || $day <= $to );
	foreach ( $papers as $paper ) {
		if ( null !== $paper['number'] && $within( $paper['filed'] ) ) {
			$rows[] = array(
				'date'  => $paper['filed'],
				'event' => 'filing',
			) + lexbunker_tool_row( $case, $paper );
		}
	}
	foreach ( $papers as $paper ) {
		if ( $paper['mail'] && $within( $paper['filed'] ) ) {
			$rows[] = array(
				'date'  => $paper['filed'],
				'event' => 'mail',
			) + lexbunker_tool_row( $case, $paper );
		}
	}
	foreach ( lexbunker_hearings( $papers ) as $day => $held ) {
		if ( ! $within( (string) $day ) ) {
			continue;
		}
		// The day is the cover's when any paper of the hearing has it on its cover.
		$row = array(
			'date'  => (string) $day,
			'event' => 'hearing',
			'dated' => in_array( 'cover', array_column( $held, 'dated' ), true ) ? 'cover' : 'name',
		) + lexbunker_tool_row( $case, $held[0] );
		if ( count( $held ) > 1 ) {
			$row['also'] = array_map( static fn ( array $paper ): string => lexbunker_tool_row( $case, $paper )['cite'], array_slice( $held, 1 ) );
		}
		$rows[] = $row;
	}
	// Mail of one day runs in the order it was sent.
	$place = static fn ( array $row ): array => array( $row['date'], null === $row['number'] ? array( PHP_INT_MAX, 0 ) : lexbunker_number_parts( $row['number'] ), $row['sent'] ?? '', $row['cite'], $row['event'] );
	usort( $rows, static fn ( array $a, array $b ): int => $place( $a ) <=> $place( $b ) );
	return array(
		'rows' => array_slice( $rows, 0, LEXBUNKER_TIMELINE_LIMIT ),
		'more' => count( $rows ) > LEXBUNKER_TIMELINE_LIMIT,
	);
}

/**
 * A case's hearings: for each day a transcript's cover gives, the papers
 * that hold a transcript of that day, the fullest first.
 *
 * A folder often holds one hearing more than once: the reporter's copy and
 * the one filed with the court, or a few pages of it put in as an exhibit.
 * They are one hearing, so a day is listed once, by the paper with the most
 * pages; between two as long, the one the court numbered, then the lower
 * number, then the file's name.
 *
 * @param array[] $papers The case's papers, each as lexbunker_paper_row() gives it.
 * @return array<string, array[]> The papers of each hearing, by its day (yyyy-mm-dd), days oldest first.
 */
function lexbunker_hearings( array $papers ): array {
	$days = array();
	foreach ( $papers as $paper ) {
		if ( '' !== ( $paper['hearing'] ?? '' ) ) {
			$days[ $paper['hearing'] ][] = $paper;
		}
	}
	ksort( $days );
	$place = static fn ( array $paper ): array => array( -1 * (int) $paper['pages'], null === $paper['number'] ? 1 : 0, null === $paper['number'] ? array( 0, 0 ) : lexbunker_number_parts( $paper['number'] ), (string) $paper['file'] );
	foreach ( $days as &$held ) {
		usort( $held, static fn ( array $a, array $b ): int => $place( $a ) <=> $place( $b ) );
	}
	return $days;
}

/**
 * How the court cites each of the papers asked for.
 *
 * The answer holds `cites`, one for each number in the order asked and then
 * one for the file named: its `cite`, pinned to the page when one was given,
 * with the paper's `title` and `filed` date; or, for a paper the folder does
 * not hold, an empty `cite` and an `error` that says so. A paper with no
 * number is cited by its file's name, as search and the timeline cite it,
 * and a mail message, named by its `file`, by who it is from and to, its
 * day and its subject.
 * On a page of a transcript that reads by line, `transcript` is added
 * (lexbunker_tool_lines()), citing the lines asked for or the whole page.
 *
 * @param mixed $input The tool's input: `numbers` or `file`; `page` when the citation is to a page; `line` and `last_line` for a passage of a transcript; and `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_cite( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$page   = (int) ( $input['page'] ?? 0 );
	$first  = (int) ( $input['line'] ?? 0 );
	$last   = (int) ( $input['last_line'] ?? 0 );
	$file   = trim( (string) ( $input['file'] ?? '' ) );
	$papers = array();
	foreach ( (array) ( $input['numbers'] ?? array() ) as $asked ) {
		$number   = lexbunker_number_from( $asked );
		$paper    = null === $number ? null : lexbunker_paper_by_number( $case['id'], $number );
		$papers[] = $paper ? $paper : ( null === $number ? sprintf( 'No paper numbered %s is in this case\'s folder.', is_scalar( $asked ) ? $asked : wp_json_encode( $asked ) ) : lexbunker_missing_facts( $case['id'], $number ) );
	}
	if ( '' !== $file ) {
		$named    = lexbunker_papers_by_file( $case['id'], $file );
		$papers[] = 1 === count( $named ) ? $named[0] : ( $named ? sprintf( '%d files in this case\'s folder are called "%s", so the name does not say which.', count( $named ), $file ) : "No file called \"{$file}\" is in this case's folder." );
	}
	if ( ! $papers ) {
		return new WP_Error( 'lexbunker_which_paper', 'Say which paper: its document number, or its file\'s name when it has no number.' );
	}
	$cites = array();
	foreach ( $papers as $paper ) {
		if ( is_string( $paper ) ) {
			$cites[] = array(
				'cite'  => '',
				'error' => $paper,
			);
			continue;
		}
		if ( isset( $paper['in_folder'] ) ) {
			$cites[] = array(
				'cite'          => '',
				'error'         => $paper['say'],
				'not_in_folder' => $paper,
			);
			continue;
		}
		$cite = array(
			'cite'  => lexbunker_tool_cite_of( $case, $paper, $page ),
			'title' => $paper['title'],
			'filed' => $paper['filed'],
		) + lexbunker_tool_mail( $paper );
		if ( $page > 0 && LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'] ) {
			$read  = lexbunker_page( $paper['id'], $page );
			$cite += lexbunker_tool_lines( $paper, $read && LEXBUNKER_READ_NONE !== $read['source'] ? (string) $read['body'] : '', '', $first, $last );
		}
		$cites[] = $cite;
	}
	return array( 'cites' => $cites );
}

/**
 * A paper as a tool answer lists it: its `cite` (the file's name for a paper
 * with no number), `number`, `title`, `filed` date, the `motion` it is under
 * or null, and how many `pages` it has. A mail message is cited by who it
 * is from and to, titled by its subject and dated by the day it was sent,
 * and has `file` besides; a PDF that came with one has `attached_to`
 * (lexbunker_tool_mail()).
 *
 * @param array $case  The case, as lexbunker_case_row() gives it.
 * @param array $paper The paper, as lexbunker_paper_row() gives it.
 * @return array{cite: string, number: int|string|null, title: string, filed: string, motion: int|null, pages: int, file?: string, attached_to?: string}
 */
function lexbunker_tool_row( array $case, array $paper ): array {
	return array(
		'cite'   => lexbunker_tool_cite_of( $case, $paper ),
		'number' => $paper['number'],
		'title'  => $paper['title'],
		'filed'  => $paper['filed'],
		'motion' => $paper['motion'],
		'pages'  => $paper['pages'],
	) + lexbunker_tool_mail( $paper );
}

/**
 * How a tool cites a paper: by the number the court gave it; or, for a
 * paper with none, by its file's name, with "at 2" for a page; or, for a
 * mail message, by who it is from and to, its day and its subject
 * (lexbunker_mail_cite() in includes/mail.php). A message is one page, so
 * its citation names none.
 *
 * @param array $case  The case, as lexbunker_case_row() gives it.
 * @param array $paper The paper, as lexbunker_paper_row() gives it.
 * @param int   $page  A page to pin the citation to; 0 for the paper as a whole.
 */
function lexbunker_tool_cite_of( array $case, array $paper, int $page = 0 ): string {
	if ( $paper['mail'] ) {
		return lexbunker_mail_cite( $paper['mail'], $paper['title'] );
	}
	return null === $paper['number'] ? $paper['file'] . ( $page ? ' at ' . $page : '' ) : lexbunker_cite( $case['court'], $paper['number'], $page );
}

/**
 * What a tool's answer adds about mail. On a message: `file`, the name the
 * document and cite tools know it by, since its citation is a sentence and
 * not a name, and `sent`, the moment it was sent, to the second. On a PDF that came attached to a message: `attached_to`, how
 * that message is cited. On any other paper, nothing.
 *
 * @param array $paper The paper, as lexbunker_paper_row() gives it.
 * @return array{file?: string, sent?: string, attached_to?: string}
 */
function lexbunker_tool_mail( array $paper ): array {
	if ( $paper['mail'] ) {
		return array(
			'file' => $paper['file'],
			'sent' => $paper['mail']['sent'],
		);
	}
	$with = $paper['mail_of'] ? get_post( $paper['mail_of'] ) : null;
	return $with ? array( 'attached_to' => lexbunker_mail_cite( lexbunker_mail_envelope( $with->ID ), (string) $with->post_title ) ) : array();
}
