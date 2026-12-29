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

/** The most passages a search answers with at once. */
const LEXBUNKER_SEARCH_MAX = 100;

/** How many passages of one paper a search lists before the rest of that paper's wait behind the other papers', when the search does not say. */
const LEXBUNKER_SEARCH_PER_PAPER = 3;

/** How many of the papers that hold the words a search lists when it does not say. */
const LEXBUNKER_SEARCH_PAPERS_LIMIT = 20;

/** The most of the papers that hold the words a search lists at once. */
const LEXBUNKER_SEARCH_PAPERS_MAX = 100;

/** What a search may be kept to: the PDFs of the case's folder, the mail messages added to the case, and the PDFs that came attached to those messages. */
const LEXBUNKER_SEARCH_KINDS = array( 'papers', 'mail', 'attachments' );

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

/**
 * Who may read a case: someone signed in who can edit posts, or the command line.
 *
 * @return bool
 */
function lexbunker_can_read(): bool {
	return ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'edit_posts' );
}

/**
 * Who may change the words the record keeps for a page, by keeping what OCR
 * read in their browser, correcting it or putting it back: someone signed in
 * who can edit what others wrote, since a paper belongs to the site and not
 * to whoever is reading it. The command line does not come through here; it
 * calls the functions the routes call.
 *
 * @return bool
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
			'description'      => 'Where a case stands: how many papers are on file, the first and last filing, the last order, document numbers missing from the folder (`missing_on_file` says how many of them the case still knows something of, from the court\'s Document List, a message in its mail, or a PDF attached to one: ask the document or cite tool for those), pages nothing could read, and how many mail messages have been added to the case. Start here. On a site that holds several cases, leave `case` out and the answer is the cases themselves, each with its name and how many papers it has.',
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
			'description'      => 'Every page that holds the words, best first, each with its citation, page number and the passage as written around the match. Use it to find a phrase or a subject; for everything from or to a person, use the emails tool with `name` or `address`. Read the counts first: `total` pages in `total_papers` papers, and `papers`, the papers that hold the words, each with how many of its pages do (`matches`). `passages` is `limit` of the pages from `offset`; while `more` is true, ask again with a higher `offset`. One long paper has only a few passages before every other paper has had its own, so to read every page of one paper that holds the words, give its `number` or `file`. `titles` lists the papers whose title uses the words. Mail added to the case is searched too, by its subject, who it is from and to, and its words; a message comes with `file`, the name to open it by.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'query'         => array(
						'type'        => 'string',
						'description' => 'Words to find. A page must contain all of them. Words in double quotes are found only as that exact phrase, across line breaks and hyphenated line ends. Without quotes, a page holding the words as one phrase ranks first, then one holding them close together, then one holding them anywhere; and a word typed in small letters is also found in its other regular forms ("adjourned" finds adjourn, adjourns, adjourning and adjournment), after every page that has it as typed. `total_as_typed` counts the pages that have the words as typed, and `marks` shows them as the page has them. A word in double quotes, or typed with a capital, is found only as written.',
					),
					'limit'         => array(
						'type'        => 'integer',
						'description' => 'How many passages to answer with, at most ' . LEXBUNKER_SEARCH_MAX . '. ' . LEXBUNKER_SEARCH_LIMIT . ' when left out.',
					),
					'offset'        => array(
						'type'        => 'integer',
						'description' => 'How many passages to skip, for the next part of the result.',
					),
					'per_paper'     => array(
						'type'        => 'integer',
						'description' => 'How many passages one paper may have before the rest of its passages wait behind every other paper\'s. ' . LEXBUNKER_SEARCH_PER_PAPER . ' when left out; 0 for every passage in order of how well it holds the words, however many are of one paper.',
					),
					'kind'          => array(
						'type'        => 'string',
						'description' => 'Where to look: `papers` (the PDFs of the case\'s folder), `mail` (the messages added to the case) or `attachments` (the PDFs that came with those messages). Several may be given with commas between them. All three when left out. `by_kind` in the answer gives the counts for each.',
					),
					'paper_kind'    => array(
						'type'        => 'string',
						'description' => lexbunker_kind_filter_says(),
					),
					'from'          => array(
						'type'        => 'string',
						'description' => 'First day, yyyy-mm-dd: the day a paper was filed or a message was sent. With `from` or `to`, a paper that has no day is left out, and `undated` says how many were.',
					),
					'to'            => array(
						'type'        => 'string',
						'description' => 'Last day, yyyy-mm-dd.',
					),
					'number'        => array(
						'type'        => array( 'integer', 'string' ),
						'description' => 'To search inside one paper: the document number the court gave it, as the document tool takes it.',
					),
					'file'          => array(
						'type'        => 'string',
						'description' => 'To search inside one paper that has no document number, or one mail message: its `file`, as the document tool takes it.',
					),
					'papers_limit'  => array(
						'type'        => 'integer',
						'description' => 'How many rows of `papers` to answer with, at most ' . LEXBUNKER_SEARCH_PAPERS_MAX . '. ' . LEXBUNKER_SEARCH_PAPERS_LIMIT . ' when left out.',
					),
					'papers_offset' => array(
						'type'        => 'integer',
						'description' => 'How many rows of `papers` to skip, when `total_papers` is more than were listed.',
					),
					'case'          => $case,
				),
				'required'   => array( 'query' ),
			),
			'execute_callback' => 'lexbunker_tool_search',
		),
		'lexbunker/document'    => array(
			'label'            => __( 'Document', 'lexbunker' ),
			'description'      => 'One page of one paper, word for word, with how many pages the paper has. read_by says whose words are quoted: text is the court\'s own, ocr is OCR\'s reading of a scan, edited is a person\'s correction of that reading, none means the page was not read. The transcript of a hearing is found by its day with the timeline tool; on a page of one that reads by line, `transcript` gives the page\'s own number and how to cite it by page and line. For a number the folder does not hold, the answer is an error that says what the case still knows of it (the court\'s Document List, a message in the mail that names it, or a PDF attached to one, each with its source) and that the paper must be downloaded from the court and added to the folder.',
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
					'from'       => array(
						'type'        => 'string',
						'description' => 'First day, yyyy-mm-dd.',
					),
					'to'         => array(
						'type'        => 'string',
						'description' => 'Last day, yyyy-mm-dd.',
					),
					'paper_kind' => array(
						'type'        => 'string',
						'description' => lexbunker_kind_filter_says() . ' With it the timeline holds no mail, and a hearing only from a paper of the kind.',
					),
					'case'       => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_timeline',
		),
		'lexbunker/cite'        => array(
			'label'            => __( 'Cite', 'lexbunker' ),
			'description'      => 'The citation for papers, written the way the court writes it; a mail message, named by its `file`, is cited by who it is from and to, its day and its subject. A passage of a transcript is cited by page and line: give the PDF `page` and the `line` (and `last_line`), and `transcript` is "Tr. 12:7-15", to the number the reporter printed on the page. For a number the folder does not hold, the entry has an empty `cite` and an `error` (and `not_in_folder`) saying what the case still knows of it, from the court\'s Document List, a message in the mail, or a PDF attached to one (a copy to read by its file name, never the paper itself), each marked with its source.',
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
	return $tools + lexbunker_order_tools( $case ) + lexbunker_trial_tools( $case ) + lexbunker_mail_tools( $case );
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
		'The papers of a court case kept on this site, and the mail a person chose to add to it: where the case stands, full-text search by page, any page word for word, the filings, hearings and mail in order, the court\'s orders with the notices of entry its list ties to them, the Trial set, and citations. It reads and never writes, and it does not reach the mailbox: only messages already added to a case.',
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
 * The case a tool call is about, or an error that names the choices. The
 * words of the error are what an agent is told: they tell cases apart by id
 * and index number and name no folder. When more than one case answers to
 * what was said, the error's data holds their ids as `cases`.
 *
 * @param mixed $input The tool's input.
 * @return array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}|WP_Error
 */
function lexbunker_tool_case( $input ) {
	$said = is_array( $input ) ? trim( (string) ( $input['case'] ?? '' ) ) : '';
	$case = lexbunker_find_case( $said );
	if ( $case ) {
		return $case;
	}
	$cases = lexbunker_cases();
	if ( ! $cases ) {
		return new WP_Error( 'lexbunker_no_case', 'No case has been added to this site yet.' );
	}
	$named = '' === $said ? array() : lexbunker_cases_named( $said );
	if ( count( $named ) > 1 ) {
		// The words are the agent's, and name no folder; the ids let the command line add where each case is kept (Lexbunker_CLI::answer()).
		return new WP_Error( 'lexbunker_case_ambiguous', "More than one case answers to \"{$said}\". Say which, by its id: " . lexbunker_case_choices( $named ) . '.', array( 'cases' => array_column( $named, 'id' ) ) );
	}
	return new WP_Error( 'lexbunker_which_case', ( '' === $said ? 'This site holds several cases. ' : "No case is called \"{$said}\". " ) . 'Say which: ' . lexbunker_case_choices( $cases ) . '.' );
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
 * The one paper a tool's input names, by the `number` the court gave it or,
 * for a paper with none, by its `file`'s name: null when the input names
 * none, and an error when the case's folder does not hold what it names,
 * which for a number says what the case still knows of it
 * (lexbunker_missing_facts()).
 *
 * @param array $case  The case, as lexbunker_case_row() gives it.
 * @param mixed $input The tool's input.
 * @return array|WP_Error|null The paper, as lexbunker_paper_row() gives it.
 */
function lexbunker_tool_paper( array $case, $input ) {
	$input  = (array) $input;
	$number = lexbunker_number_from( $input['number'] ?? null );
	$file   = trim( (string) ( $input['file'] ?? '' ) );
	if ( null !== $number ) {
		$paper = lexbunker_paper_by_number( $case['id'], $number );
		if ( ! $paper ) {
			$facts = lexbunker_missing_facts( $case['id'], $number );
			return new WP_Error( 'lexbunker_no_paper', $facts['say'], array( 'not_in_folder' => $facts ) );
		}
		return $paper;
	}
	if ( '' === $file ) {
		return null;
	}
	$named = lexbunker_papers_by_file( $case['id'], $file );
	if ( 1 !== count( $named ) ) {
		return new WP_Error( 'lexbunker_no_paper', $named ? sprintf( '%d files in this case\'s folder are called "%s", so the name does not say which.', count( $named ), $file ) : "No file called \"{$file}\" is in this case's folder." );
	}
	return $named[0];
}

/**
 * Which of LEXBUNKER_SEARCH_KINDS a paper is: `mail` for a message,
 * `attachments` for a PDF that came with one, `papers` for a PDF of the
 * case's folder.
 *
 * @param array $paper The paper, as lexbunker_paper_row() gives it.
 *
 * @return string
 */
function lexbunker_tool_kind( array $paper ): string {
	if ( $paper['mail'] ) {
		return 'mail';
	}
	return $paper['mail_of'] ? 'attachments' : 'papers';
}

/**
 * The papers a search looks in, of all a case holds: those of the kinds
 * asked for (`kind` is where to look, `paper_kind` what a paper is, as
 * includes/kind.php reads it), dated within the days asked for, or the one
 * paper named. A
 * paper is dated by the day it was filed, a message by the day it was sent,
 * and a PDF that came with a message by that message's day. A paper with no
 * day is outside any span of days, and is counted in `undated`.
 *
 * @param array             $case   The case, as lexbunker_case_row() gives it.
 * @param array<int, array> $papers The case's papers, by id.
 * @param array             $input  The tool's input: `kind`, `paper_kind`, `from`, `to`, and `number` or `file`.
 * @return array{papers: array<int, array>, kinds: list<string>, undated: int|null, one: bool}|WP_Error `kinds` is the kinds looked in; `undated` is null when no days were asked for; `one` is whether one paper was named.
 */
function lexbunker_search_scope( array $case, array $papers, array $input ) {
	$kinds = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $input['kind'] ?? '' ) ) ), 'strlen' ) );
	$wrong = array_diff( $kinds, LEXBUNKER_SEARCH_KINDS );
	if ( $wrong ) {
		return new WP_Error( 'lexbunker_kind_not_searched', sprintf( 'kind is one or more of %s, with commas between them. "%s" was not searched, so an empty answer would mean nothing.', implode( ', ', LEXBUNKER_SEARCH_KINDS ), implode( ', ', $wrong ) ) );
	}
	$of = lexbunker_kinds_asked( $input['paper_kind'] ?? '' );
	if ( is_wp_error( $of ) ) {
		return $of;
	}
	$from = trim( (string) ( $input['from'] ?? '' ) );
	$to   = trim( (string) ( $input['to'] ?? '' ) );
	foreach ( array(
		'from' => $from,
		'to'   => $to,
	) as $name => $day ) {
		if ( '' !== $day && 1 !== preg_match( LEXBUNKER_EMAIL_DAY, $day ) ) {
			return new WP_Error( 'lexbunker_bad_date', "{$name} is a day written yyyy-mm-dd." );
		}
	}
	$one = lexbunker_tool_paper( $case, $input );
	if ( is_wp_error( $one ) ) {
		return $one;
	}
	$kinds   = $kinds ? array_values( array_intersect( LEXBUNKER_SEARCH_KINDS, $kinds ) ) : LEXBUNKER_SEARCH_KINDS;
	$days    = '' !== $from || '' !== $to;
	$undated = 0;
	$kept    = array();
	foreach ( $papers as $id => $paper ) {
		if ( ( $one && $one['id'] !== $id ) || ! in_array( lexbunker_tool_kind( $paper ), $kinds, true ) || ( $of && ! in_array( $paper['paper_kind'], $of, true ) ) ) {
			continue;
		}
		$day = $paper['mail_of'] && isset( $papers[ $paper['mail_of'] ] ) ? $papers[ $paper['mail_of'] ]['filed'] : $paper['filed'];
		if ( $days && '' === $day ) {
			++$undated;
			continue;
		}
		if ( ( '' !== $from && $day < $from ) || ( '' !== $to && $day > $to ) ) {
			continue;
		}
		$kept[ $id ] = $paper;
	}
	return array(
		'papers'  => $kept,
		'kinds'   => $kinds,
		'undated' => $days ? $undated : null,
		'one'     => (bool) $one,
	);
}

/**
 * The papers and pages of a case that hold what was asked for, best first
 * (includes/search.php): words in double quotes are an exact phrase, and
 * words outside them are each found anywhere on the page, a page that holds
 * them as one phrase ranked first, then one that holds them close together,
 * then one that holds them anywhere.
 *
 * The search looks in every paper of the case, or only in those its filters
 * leave (lexbunker_search_scope()): `kind`, `paper_kind`, `from` and `to`, and `number` or
 * `file` for one paper.
 *
 * The answer holds `titles`, the papers looked in whose title holds the
 * words, each as lexbunker_tool_row() gives it; `total`, how many pages hold
 * them, and `total_papers`, how many papers those pages are in;
 * `total_as_typed`, when a word of the query has other forms that were
 * looked for too (lexbunker_search_forms()), how many of the pages hold the
 * words as typed; `by_kind`,
 * the same two counts for each kind looked in; `papers`, the papers that
 * hold them, the paper with the best page first, `papers_limit` of them from
 * `papers_offset`, each as lexbunker_tool_row() gives it with its `kind`,
 * `matches`, how many of its pages hold the words, and `best_page`;
 * `passages`, `limit` of the pages from `offset`, each with its `cite`
 * pinned to the page, the paper's `title`, `filed`, `motion` and `kind`,
 * the `page`, the `passage` as written around the place the page holds them
 * best, `marks`, the words found there as the passage has them, and `paper`,
 * the paper's id; and `more`, true when more pages hold them than the answer
 * has reached. `undated` is there when days were asked for: how many papers
 * of the kinds looked in have no day and so were left out.
 *
 * No paper has more than `per_paper` passages before every other paper has
 * had its own (lexbunker_search_pages()); one paper named is searched with
 * no such number, so its pages come in order of how well they hold the
 * words.
 *
 * A passage on a page of a transcript that reads by line also has
 * `transcript` (lexbunker_tool_lines()), citing the first line of what was
 * found. A passage of a mail message is cited as the message is, with
 * `file`, the name the document tool opens it by; one of a PDF that came
 * with a message has `attached_to`, how that message is cited
 * (lexbunker_tool_mail()).
 *
 * @param mixed $input The tool's input: `query`; `limit`, `offset` and `per_paper`; `papers_limit` and `papers_offset`; `kind`, `paper_kind`, `from`, `to`, and `number` or `file`; and `case` when the site holds more than one.
 * @param bool  $trial Whether to look only in the papers of the Trial set (includes/trial.php), as the screen does with its list kept to it. The tool is not asked this: an ability is called with its input alone.
 * @return array|WP_Error
 */
function lexbunker_tool_search( $input, bool $trial = false ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$input = (array) $input;
	$terms = lexbunker_search_terms( (string) ( $input['query'] ?? '' ) );
	if ( ! $terms['phrases'] && ! $terms['words'] ) {
		return new WP_Error( 'lexbunker_no_query', 'Say what to search for.' );
	}
	$held  = lexbunker_papers( $case['id'] );
	$held  = $trial ? array_filter( $held, static fn ( array $paper ): bool => true === $paper['trial'] ) : $held;
	$scope = lexbunker_search_scope( $case, array_column( $held, null, 'id' ), $input );
	if ( is_wp_error( $scope ) ) {
		return $scope;
	}
	$papers    = $scope['papers'];
	$offset    = max( 0, (int) ( $input['offset'] ?? 0 ) );
	$limit     = min( LEXBUNKER_SEARCH_MAX, max( 1, (int) ( $input['limit'] ?? LEXBUNKER_SEARCH_LIMIT ) ) );
	$per_paper = $scope['one'] ? 0 : max( 0, (int) ( $input['per_paper'] ?? LEXBUNKER_SEARCH_PER_PAPER ) );
	$skip      = max( 0, (int) ( $input['papers_offset'] ?? 0 ) );
	$list      = min( LEXBUNKER_SEARCH_PAPERS_MAX, max( 1, (int) ( $input['papers_limit'] ?? LEXBUNKER_SEARCH_PAPERS_LIMIT ) ) );

	$titles = array();
	foreach ( $papers as $paper ) {
		if ( lexbunker_search_title( $paper['title'], $terms ) ) {
			$titles[] = lexbunker_tool_row( $case, $paper );
		}
	}

	$found   = lexbunker_search_pages( $papers, $terms, $limit, $offset, $per_paper, $case['id'] );
	$by_kind = array_fill_keys(
		$scope['kinds'],
		array(
			'pages'  => 0,
			'papers' => 0,
		)
	);
	foreach ( $found['papers'] as $id => $held ) {
		$kind                       = lexbunker_tool_kind( $papers[ $id ] );
		$by_kind[ $kind ]['pages'] += $held['matches'];
		++$by_kind[ $kind ]['papers'];
	}
	$holding = array();
	foreach ( array_slice( $found['papers'], $skip, $list, true ) as $id => $held ) {
		$holding[] = lexbunker_tool_row( $case, $papers[ $id ] ) + array( 'kind' => lexbunker_tool_kind( $papers[ $id ] ) ) + $held;
	}
	$passages = array();
	foreach ( $found['pages'] as $hit ) {
		$paper      = $papers[ $hit['paper_id'] ];
		$shown      = lexbunker_search_passage( $hit['body'], $terms, LEXBUNKER_KIND_TRANSCRIPT === $paper['kind'] );
		$passages[] = array(
			'cite'    => lexbunker_tool_cite_of( $case, $paper, $hit['page'] ),
			'title'   => $paper['title'],
			'filed'   => $paper['filed'],
			'motion'  => $paper['motion'],
			'kind'    => lexbunker_tool_kind( $paper ),
			'page'    => $hit['page'],
			'passage' => $shown['passage'],
			'marks'   => $shown['marks'],
			'paper'   => $paper['id'],
		) + lexbunker_tool_mail( $paper ) + lexbunker_tool_lines( $paper, $hit['body'], $shown['line'] );
	}
	return array(
		'titles' => $titles,
		'total'  => $found['total'],
	) + ( $terms['forms'] ? array( 'total_as_typed' => $found['typed'] ) : array() ) + array(
		'total_papers' => count( $found['papers'] ),
		'by_kind'      => $by_kind,
	) + ( null === $scope['undated'] ? array() : array( 'undated' => $scope['undated'] ) ) + array(
		'papers_offset' => $skip,
		'papers_limit'  => $list,
		'papers'        => $holding,
		'offset'        => $offset,
		'limit'         => $limit,
		'per_paper'     => $per_paper,
		'passages'      => $passages,
		'more'          => $found['total'] > $offset + count( $passages ),
	);
}

/**
 * The words either side of the first place a page uses a word, as written,
 * with the lines the court stamps on every page left out: they are the same
 * on each page and say nothing about what was found.
 *
 * @param string $body The page's words.
 * @param string $word The word to show the page around.
 *
 * @return string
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
	$paper = lexbunker_tool_paper( $case, $input ) ?? new WP_Error( 'lexbunker_which_paper', 'Say which paper: its document number, or its file\'s name when it has no number.' );
	if ( is_wp_error( $paper ) ) {
		return $paper;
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
 * With `paper_kind` the rows are only of papers of those kinds
 * (includes/kind.php), so there is no mail among them.
 *
 * @param mixed $input The tool's input: `from` and `to`, each a day or left out, `paper_kind`, and `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_timeline( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	$from  = (string) ( $input['from'] ?? '' );
	$to    = (string) ( $input['to'] ?? '' );
	$rows  = array();
	$kinds = lexbunker_kinds_asked( ( (array) $input )['paper_kind'] ?? '' );
	if ( is_wp_error( $kinds ) ) {
		return $kinds;
	}
	$papers = lexbunker_of_kinds( lexbunker_papers( $case['id'] ), $kinds );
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
 * or null, and how many `pages` it has. A paper that has a kind has
 * `paper_kind` and `kind_source` (lexbunker_paper_kind()); one a person said
 * is no kind has `kind_source` alone. A mail message is cited by who it
 * is from and to, titled by its subject and dated by the day it was sent,
 * and has `file` besides; a PDF that came with one has `attached_to`
 * (lexbunker_tool_mail()).
 *
 * @param array $case  The case, as lexbunker_case_row() gives it.
 * @param array $paper The paper, as lexbunker_paper_row() gives it.
 * @return array{cite: string, number: int|string|null, title: string, filed: string, motion: int|null, pages: int, paper_kind?: string, kind_source?: string, file?: string, attached_to?: string}
 */
function lexbunker_tool_row( array $case, array $paper ): array {
	return array(
		'cite'   => lexbunker_tool_cite_of( $case, $paper ),
		'number' => $paper['number'],
		'title'  => $paper['title'],
		'filed'  => $paper['filed'],
		'motion' => $paper['motion'],
		'pages'  => $paper['pages'],
	) + array_filter(
		array(
			'paper_kind'  => $paper['paper_kind'],
			'kind_source' => $paper['kind_source'],
		),
		'strlen'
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
 *
 * @return string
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
