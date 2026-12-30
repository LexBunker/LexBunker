<?php
/**
 * The file explorer: the site's front page. It lists a case's papers in the
 * court's order, searches every page, and shows the PDF beside the list.
 * The screen is assets/explorer.js, an ES module, over the REST routes below
 * and those in ocr.php, words.php and mail.php.
 *
 * It is the front of the site, not a screen inside wp-admin, because a
 * reader has no reason to see WordPress. Nobody sees it without signing in:
 * a visitor is sent to the sign-in page, and the routes answer only to
 * someone who can edit; the ones that change a page's words, only to someone
 * who can edit what others wrote (lexbunker_can_write() in tools.php).
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's REST routes, which the file explorer is built on, all live under this namespace.
 * The application password "Connect an agent…" makes is refused on every one of them (includes/connect.php).
 */
const LEXBUNKER_REST = 'lexbunker/v1';

/** Where the link back to the papers sits in wp-admin's menu: just under the Dashboard. */
const LEXBUNKER_MENU_POS = 3;

/** Seconds a browser may show its own copy of a PDF without asking for it again. */
const LEXBUNKER_FILE_KEPT = DAY_IN_SECONDS;

/** Bytes of a PDF sent at a time, so a long file is never held in memory whole. */
const LEXBUNKER_FILE_CHUNK = 262144;

add_action( 'template_redirect', 'lexbunker_render_front' );
add_action( 'admin_menu', 'lexbunker_add_menu_link' );
add_action( 'rest_api_init', 'lexbunker_register_routes' );

/** A way back to the papers from wp-admin: a menu entry that is a link to the front page. */
function lexbunker_add_menu_link(): void {
	add_menu_page( 'LexBunker', 'LexBunker', 'edit_posts', home_url( '/' ), '', 'dashicons-portfolio', LEXBUNKER_MENU_POS );
}

/**
 * Serves the explorer as the front page, as a document of its own: no theme,
 * no admin bar, nothing of WordPress on screen.
 */
function lexbunker_render_front(): void {
	/**
	 * Filters whether LexBunker is the site's front page.
	 *
	 * @param bool $is_front True on the front page.
	 */
	if ( ! apply_filters( 'lexbunker_is_front', is_front_page() || is_home() ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		auth_redirect();
		wp_die( esc_html__( 'Your account on this site may not read the cases.', 'lexbunker' ), '', array( 'response' => 403 ) );
	}
	// Without the Presence API the screen could not show an agent reading, so it says what to do instead (includes/presence.php).
	$missing = lexbunker_presence_missing();
	if ( '' !== $missing ) {
		status_header( 503 );
		nocache_headers();
		lexbunker_render_not_ready( $missing );
		exit;
	}
	$boot = array(
		'rest'      => esc_url_raw( rest_url( LEXBUNKER_REST ) ),
		'nonce'     => wp_create_nonce( 'wp_rest' ),
		'canImport' => current_user_can( 'manage_options' ),
		'canWrite'  => lexbunker_can_write(),
		// Who is offered Mail: the routes behind it ask again, and for more (lexbunker_can_mail() in includes/mail.php).
		'canMail'   => current_user_can( 'manage_options' ),
		// Whose browser storage holds what is new in a case (assets/mail-new.js).
		'user'      => get_current_user_id(),
		'admin'     => current_user_can( 'manage_options' ) ? admin_url() : '',
		'signOut'   => wp_logout_url(),
		'ocr'       => lexbunker_ocr_vendor_url(),
		'connect'   => lexbunker_connect(),
		// The kinds a paper can be, by name, as the screen writes them.
		'kinds'     => lexbunker_kind_labels(),
		// Which LexBunker this is, for the foot of the More menu and of Help.
		'version'   => lexbunker_version_line(),
		// Whether this site starts with the Mac, for an administrator of a site where it can (includes/login-item.php); null where the More menu does not offer it.
		'loginItem' => lexbunker_login_item_offered() ? lexbunker_login_item_status( lexbunker_login_item_facts() ) : null,
	);
	nocache_headers();
	// phpcs:disable WordPress.WP.EnqueuedResources -- this document has no wp_head(): a theme's and other plugins' assets stay out of it.
	?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>LexBunker</title>
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( plugins_url( 'assets/favicon.svg', LEXBUNKER_FILE ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( lexbunker_asset_url( 'explorer.css' ) ); ?>">
<script type="importmap"><?php echo wp_json_encode( array( 'imports' => lexbunker_module_map() ) ); ?></script>
</head>
<body>
<div id="lexbunker" class="lexbunker"></div>
<script>window.lexbunker = <?php echo wp_json_encode( $boot ); ?>;</script>
<script type="module" src="<?php echo esc_url( lexbunker_asset_url( 'explorer.js' ) ); ?>"></script>
</body>
</html>
	<?php
	// phpcs:enable WordPress.WP.EnqueuedResources
	exit;
}

/**
 * The address of one of the plugin's own assets, marked with the moment the
 * file last changed, so a browser never shows its old copy of a changed file.
 *
 * @param string $file The file's name inside assets/.
 *
 * @return string
 */
function lexbunker_asset_url( string $file ): string {
	return plugins_url( 'assets/' . $file, LEXBUNKER_FILE ) . '?ver=' . filemtime( dirname( LEXBUNKER_FILE ) . '/assets/' . $file );
}

/**
 * Every script module of the screen, from its plain address to its marked
 * one. A module names the others by their plain addresses; the browser
 * looks each up here, so a changed module is fetched anew like any asset.
 *
 * @return array<string, string>
 */
function lexbunker_module_map(): array {
	$map = array();
	foreach ( glob( dirname( LEXBUNKER_FILE ) . '/assets/*.js' ) as $path ) {
		$map[ plugins_url( 'assets/' . basename( $path ), LEXBUNKER_FILE ) ] = lexbunker_asset_url( basename( $path ) );
	}
	return $map;
}

/**
 * Who may add a case or have a folder read: an administrator, since it names a folder on the server's own disk.
 *
 * @return bool
 */
function lexbunker_can_import(): bool {
	return current_user_can( 'manage_options' );
}

/**
 * Who may remove a case from the screen: an administrator, signed in to
 * this site in a browser. The request must carry the mark the screen signs
 * its own requests with, so an application password, which an agent signs
 * in with, may not remove one. The command line (`wp lexbunker forget`)
 * does not come through here.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_forget( $request = null ) {
	if ( ! lexbunker_can_import() ) {
		return false;
	}
	return lexbunker_in_person( $request, new WP_Error( 'lexbunker_forget_in_person', __( 'A case is removed only by an administrator signed in to this site in a browser. An application password may not remove one.', 'lexbunker' ), array( 'status' => 403 ) ) );
}

/** Registers the routes the file explorer lists, searches, shows a PDF, adds a case and removes one with. */
function lexbunker_register_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/cases',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_read',
			'callback'            => 'lexbunker_route_cases',
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/cases/(?P<id>\d+)',
		array(
			'methods'             => 'DELETE',
			'permission_callback' => 'lexbunker_can_forget',
			'callback'            => 'lexbunker_route_forget',
			'args'                => array(
				'id' => array(
					'type'        => 'integer',
					'description' => 'The case, by id.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/papers',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_read',
			'callback'            => 'lexbunker_route_papers',
			'args'                => array(
				'case'       => array(
					'type'        => 'integer',
					'required'    => true,
					'description' => 'The case, by id.',
				),
				'q'          => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'Words to find. With none, the answer is the case\'s papers.',
				),
				'paper_kind' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'Only papers of this kind, or of these with commas between them (`LEXBUNKER_KINDS`); a kind there is none of is refused. With none, papers of every kind and of no kind.',
				),
				'trial'      => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'With `q`, only the papers of the Trial set (includes/trial.php) are searched. The list of papers is always whole: each paper says whether it is in the set.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/file/(?P<id>\d+)',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_read',
			'callback'            => 'lexbunker_route_file',
			'args'                => array(
				'id' => array(
					'type'        => 'integer',
					'description' => 'The paper, by id.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/folders',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_import',
			'callback'            => 'lexbunker_route_folders',
			'args'                => array(
				'in' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The full path of the folder to look in. The home folder when left out.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/import',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_import',
			'callback'            => 'lexbunker_route_import',
			'args'                => array(
				'folder' => array(
					'type'        => 'string',
					'required'    => true,
					'description' => 'The full path of the folder the case\'s PDFs are in.',
				),
				'number' => array(
					'type'        => 'string',
					'default'     => '',
					'description' => 'The NYSCEF index number to limit the case to, as the downloads\' names write it (I2099000123): only the PDFs in the folder and the folders directly inside it that carry it, with the court\'s Document List for it, are the case. Left out, a folder of one case is every PDF under it, and a folder that holds several cases is asked about (`choose`).',
				),
				'whole'  => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Make every PDF under the folder one case, whatever else is in it, without asking which case.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/import/read',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_import',
			'callback'            => 'lexbunker_route_read',
			'args'                => array(
				'case' => array(
					'type'        => 'integer',
					'required'    => true,
					'description' => 'The case, by id.',
				),
			),
		)
	);
	register_rest_route(
		LEXBUNKER_REST,
		'/missing',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'lexbunker_can_read',
			'callback'            => 'lexbunker_route_missing',
			'args'                => array(
				'case' => array(
					'type'        => 'integer',
					'required'    => true,
					'description' => 'The case, by id.',
				),
			),
		)
	);
}

/** Every case on the site, by name, each with its court, case number, folder and how many papers it has. */
function lexbunker_route_cases() {
	return lexbunker_cases();
}

/**
 * Removes a case from the site's record, as "Remove this case…" asks
 * (lexbunker_forget_case()): its papers, their words, corrections and the
 * mail added to it. The PDFs, their folder and Apple Mail are not touched.
 * Answers with what was removed.
 *
 * @param WP_REST_Request $request The request, with the case's `id`.
 */
function lexbunker_route_forget( WP_REST_Request $request ) {
	return lexbunker_forget_case( (int) $request['id'] );
}

/**
 * Lists a folder as its case, making the case the first time, and answers
 * with the case, how many PDFs the folder holds and how many are still to
 * read. The reading itself is asked for after, a few papers at a time. A
 * folder that is already a case under another path is refused (409).
 *
 * A folder that holds the papers of several cases, or of one among many
 * other PDFs, makes no case: it answers `choose`, the question the screen
 * asks (the folder, each case's index number, caption and papers, how many
 * other PDFs there are, whether the folder was more than is looked at, and
 * whether the whole folder may be chosen as the case, which it may not while
 * a case limited to an index number keeps the folder), and is asked again
 * with the `number` chosen, or with `whole`.
 *
 * @param WP_REST_Request $request The request, with the `folder`, and the `number` or `whole` when the case is a part of it.
 */
function lexbunker_route_import( WP_REST_Request $request ) {
	$listed = lexbunker_list_folder( (string) $request['folder'], (string) $request['number'], (bool) $request['whole'] );
	// Not a failure: nothing is wrong, and it is what the screen asks next.
	if ( is_wp_error( $listed ) && 'lexbunker_which_case' === $listed->get_error_code() ) {
		$asked = (array) $listed->get_error_data();
		unset( $asked['status'] );
		return array( 'choose' => array( 'message' => $listed->get_error_message() ) + $asked );
	}
	return $listed;
}

/**
 * What a case's Document List names that its folder does not hold yet, for
 * the line under the list: the papers (lexbunker_missing_listed()), each
 * with its number, type, the day NYSCEF received it, its motion and its
 * status, and what the person is to do about them: the folder to download
 * into. With them the folder, the index number the case is limited to (`only`,
 * empty for a whole folder), and how many PDFs it passed over.
 *
 * @param WP_REST_Request $request The request, with the `case`.
 */
function lexbunker_route_missing( WP_REST_Request $request ) {
	$term = get_term( (int) $request['case'], LEXBUNKER_CASE );
	if ( ! $term instanceof WP_Term ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$case = lexbunker_case_row( $term );
	return array(
		'case'   => $case['id'],
		'folder' => $case['folder'],
		'only'   => $case['only'],
		'passed' => $case['passed'],
		'listed' => $case['listed'],
		'papers' => lexbunker_missing_listed( $case['id'] ),
	);
}

/**
 * Reads a case's folder for as long as one request may, and answers with
 * how far the reading has got and the papers just gone through as the list
 * shows them, one whose file could not be opened among them (`failed`).
 * `listed` says the court's list was among them, so every row may have
 * changed. `court` and `number` are the case's own as they now stand: the
 * header on a paper just read may have told the case either.
 *
 * @param WP_REST_Request $request The request, with the `case`.
 */
function lexbunker_route_read( WP_REST_Request $request ) {
	/**
	 * Filters how long one request from the file explorer reads a folder's papers before it answers.
	 *
	 * @param float $seconds Seconds; a paper begun is kept, so at least one is gone through, and scanned pages are read by OCR only while the seconds last.
	 */
	$box   = (float) apply_filters( 'lexbunker_import_box', LEXBUNKER_IMPORT_BOX );
	$tally = lexbunker_read_folder( (int) $request['case'], max( $box, PHP_FLOAT_EPSILON ) );
	if ( is_wp_error( $tally ) ) {
		return $tally;
	}
	$court = (string) get_term_meta( $tally['case'], 'court', true );
	$given = lexbunker_kind_given( $tally['case'] );
	return array(
		'total'  => $tally['total'],
		'left'   => $tally['left'],
		'listed' => $tally['listed'],
		'court'  => $court,
		'number' => (string) get_term_meta( $tally['case'], 'number', true ),
		'papers' => array_map( static fn ( int $id ): array => lexbunker_paper_row( $id, $court, $given ), $tally['read'] ),
	);
}

/**
 * A case's papers, or with words to find, the titles and pages that use
 * them. The list holds every paper of the record, one whose file has left
 * the folder among them, marked `missing`; a search looks only in the papers
 * the folder holds. Asked for the list by someone who may read the folder, it
 * also queues the papers an older reader read to be read again
 * (lexbunker_queue_old_readers()), so they show as waiting.
 *
 * @param WP_REST_Request $request The request, with the `case`; to search it, `q`; and to keep a search to papers of some kinds, `paper_kind`, or to the Trial set, `trial`.
 */
function lexbunker_route_papers( WP_REST_Request $request ) {
	$case = lexbunker_find_case( (string) $request['case'] );
	if ( ! $case ) {
		return new WP_Error( 'lexbunker_no_case', __( 'That case is no longer on this site. Reload the page to see the cases it has.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$words = trim( (string) $request['q'] );
	$kinds = lexbunker_kinds_asked( (string) $request['paper_kind'] );
	if ( is_wp_error( $kinds ) ) {
		return $kinds;
	}
	if ( '' === $words ) {
		// The case is open on a screen that reads what waits: papers an older reader read wait to be read again, so the screen starts it without anyone asking.
		if ( lexbunker_can_import() ) {
			lexbunker_queue_old_readers( $case['id'] );
		}
		return array( 'papers' => array_values( lexbunker_of_kinds( lexbunker_papers( $case['id'], true ), $kinds ) ) );
	}
	return lexbunker_tool_search(
		array(
			'case'       => (string) $case['id'],
			'query'      => $words,
			'paper_kind' => implode( ',', $kinds ),
			// The list shows the best pages and asks for no more, so they are the best of the whole case, however many are of one paper.
			'per_paper'  => 0,
		),
		(bool) $request['trial']
	);
}

/**
 * The PDF a paper stands for, sent as it is on disk: the whole file, or the
 * one run of bytes a viewer asks for, so a long file starts to show before
 * all of it has arrived.
 *
 * @param WP_REST_Request $request The request, with the paper's `id` and the headers a viewer asks for a run of bytes with.
 */
function lexbunker_route_file( WP_REST_Request $request ) {
	$id   = (int) $request['id'];
	$path = LEXBUNKER_PAPER === get_post_type( $id ) ? (string) get_post_meta( $id, '_lexbunker_path', true ) : '';
	if ( '' === $path || 'pdf' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) || ! is_readable( $path ) ) {
		return new WP_Error( 'lexbunker_no_file', __( 'This PDF is no longer where it was when the case was read. Put it back in the case’s folder to read it here.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$size = (int) filesize( $path );
	// The browser keeps its copy and asks again only whether the file changed, so a paper opened twice is sent once.
	$etag = '"' . md5( $path . $size . filemtime( $path ) ) . '"';
	header( 'Cache-Control: private, max-age=' . LEXBUNKER_FILE_KEPT );
	header( 'ETag: ' . $etag );
	header( 'Accept-Ranges: bytes' );
	header_remove( 'Expires' );
	header_remove( 'Pragma' );
	if ( trim( (string) $request->get_header( 'if_none_match' ) ) === $etag ) {
		status_header( 304 );
		exit;
	}
	// A range asked of an older copy of the file is answered with the whole of this one.
	$kept  = trim( (string) $request->get_header( 'if_range' ) );
	$range = '' === $kept || $kept === $etag ? lexbunker_byte_range( (string) $request->get_header( 'range' ), $size ) : null;
	if ( false === $range ) {
		status_header( 416 );
		header( 'Content-Range: bytes */' . $size );
		exit;
	}
	list( $first, $last ) = $range ?? array( 0, $size - 1 );
	if ( $range ) {
		status_header( 206 );
		header( "Content-Range: bytes {$first}-{$last}/{$size}" );
	}
	header( 'Content-Type: application/pdf' );
	header( 'Content-Length: ' . ( $last - $first + 1 ) );
	header( 'Content-Disposition: inline; filename="' . rawurlencode( basename( $path ) ) . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	lexbunker_send_bytes( $path, $first, $last );
	exit;
}

/**
 * The run of bytes a Range header asks for in a file of a given size.
 *
 * @param string $header The Range header as it was sent; '' when there was none.
 * @param int    $size   The file's size in bytes.
 * @return array{int, int}|false|null The first and last byte; false for a run the file does not hold;
 *         null for no header, or one that is not a single run of bytes, which is answered with the whole file.
 */
function lexbunker_byte_range( string $header, int $size ) {
	if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', trim( $header ), $m ) || ( '' === $m[1] && '' === $m[2] ) ) {
		return null;
	}
	// "-500": the last 500 bytes.
	if ( '' === $m[1] ) {
		return (int) $m[2] > 0 && $size > 0 ? array( max( 0, $size - (int) $m[2] ), $size - 1 ) : false;
	}
	$first = (int) $m[1];
	// "500-": from there to the end.
	$last = '' === $m[2] ? $size - 1 : (int) $m[2];
	if ( '' !== $m[2] && $last < $first ) {
		return null;
	}
	return $first < $size ? array( $first, min( $last, $size - 1 ) ) : false;
}

/**
 * Sends a file's bytes, first to last, a chunk at a time.
 *
 * @param string $path  The file's path.
 * @param int    $first The first byte to send, counted from 0.
 * @param int    $last  The last byte to send.
 */
function lexbunker_send_bytes( string $path, int $first, int $last ): void {
	// A buffer WordPress or the host has open would hold the whole file before sending any of it.
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem reads a file whole; this must not.
	$file = fopen( $path, 'rb' );
	if ( ! $file ) {
		return;
	}
	fseek( $file, $first );
	$left = $last - $first + 1;
	while ( $left > 0 && ! feof( $file ) && ! connection_aborted() ) {
		$bytes = fread( $file, min( LEXBUNKER_FILE_CHUNK, $left ) );
		if ( false === $bytes || '' === $bytes ) {
			break;
		}
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the PDF's own bytes.
		flush();
		$left -= strlen( $bytes );
	}
	fclose( $file );
	// phpcs:enable WordPress.WP.AlternativeFunctions
}

/**
 * One folder on this computer for the folder chooser: the folders inside it
 * and how many PDFs each holds, so the case's folder is recognisable before
 * it is opened. With no folder named, the home folder.
 *
 * @param WP_REST_Request $request The request, with `in`, the folder to look in.
 */
function lexbunker_route_folders( WP_REST_Request $request ) {
	$in = (string) $request['in'];
	if ( '' === $in ) {
		$home = (string) getenv( 'HOME' );
		$in   = '' !== $home && is_dir( $home ) && is_readable( $home ) ? $home : '/';
	}
	$path = realpath( $in );
	if ( ! $path || ! is_dir( $path ) || ! is_readable( $path ) ) {
		return new WP_Error( 'lexbunker_no_folder', __( 'That folder cannot be opened: it is gone, or WordPress may not read it. Choose another one.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	$folders = array();
	foreach ( lexbunker_folder_names( $path ) as $name ) {
		$child = rtrim( $path, '/' ) . '/' . $name;
		if ( is_dir( $child ) && is_readable( $child ) ) {
			$folders[] = array(
				'name' => $name,
				'path' => $child,
				'pdfs' => lexbunker_count_pdfs( $child ),
			);
		}
	}
	return array(
		'path'    => $path,
		'pdfs'    => lexbunker_count_pdfs( $path ),
		'folders' => $folders,
	);
}

/**
 * What a folder holds, by name, without hidden entries.
 *
 * @param string $folder The folder's path.
 * @return list<string>
 */
function lexbunker_folder_names( string $folder ): array {
	$names = @scandir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder the system refuses is an empty one here.
	$names = array_filter( $names ? $names : array(), static fn ( string $name ): bool => '.' !== $name[0] );
	natcasesort( $names );
	return array_values( $names );
}

/**
 * PDFs directly inside a folder.
 *
 * @param string $folder The folder's path.
 *
 * @return int
 */
function lexbunker_count_pdfs( string $folder ): int {
	return count( array_filter( lexbunker_folder_names( $folder ), static fn ( string $name ): bool => (bool) preg_match( '/\.pdf$/i', $name ) ) );
}
