<?php
/**
 * The command line: `wp lexbunker`, a command for every question the tools
 * answer and for the work a screen does by itself (reading a folder,
 * reading scanned pages, choosing mail), plus removing a case and saying
 * what this host can do.
 *
 * Each command is a thin wrapper. What it answers with comes from the same
 * function the MCP tool or the REST route of that name calls, so the three
 * never disagree. Loaded only when WP-CLI is running.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * Reads court papers into WordPress and answers questions about them.
 *
 * A case is a folder of PDFs downloaded from NYSCEF or PACER. `import` reads
 * the folder; the other commands answer from what was read. Where a command
 * takes a case, name it by its name, case number, slug or id; on a site
 * that holds one case it can be left out.
 *
 * ## EXAMPLES
 *
 *     # Read a folder, then see where the case stands.
 *     $ wp lexbunker import ~/Cases/Roe
 *     Success: Jane Q Roe v. John Q Public: 11 added, 0 changed, 0 kept, 1 page unread.
 *     $ wp lexbunker status
 *
 *     # Find every page that uses two words.
 *     $ wp lexbunker search temporary custody
 */
class Lexbunker_CLI {

	/**
	 * Reads a folder of PDFs into its case.
	 *
	 * The folder is linked, not copied. The first time, the case is made and
	 * named from the files; after that only files that are new or changed
	 * are read, so it is safe to run after every download. A file that cannot
	 * be opened is named in a warning and tried again the next time.
	 *
	 * A folder that holds the papers of more than one case, or of one case
	 * among more than a few other PDFs, as the Downloads folder does, is not
	 * read until you say which: name the case's index number with --number,
	 * and only the PDFs in the folder and the folders directly inside it
	 * whose NYSCEF names carry that number are read, with the case's Document
	 * List, which is found by its first page. Every other PDF stays where it
	 * is, unread, and is counted. The same folder may be read again for
	 * another number as a case of its own.
	 *
	 * ## OPTIONS
	 *
	 * <folder>
	 * : The folder the case's PDFs are in.
	 *
	 * [--number=<index-number>]
	 * : Read only the PDFs for this NYSCEF index number, as it is written in the names of the downloads, such as I2099000123.
	 *
	 * [--all]
	 * : Read every PDF under the folder as one case, whatever else is in it, as a folder of one case is read.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker import ~/Cases/Roe
	 *     Success: Jane Q Roe v. John Q Public: 11 added, 0 changed, 0 kept, 1 page unread.
	 *
	 *     # A folder that holds more than one case asks which.
	 *     $ wp lexbunker import ~/Downloads
	 *     Error: That folder holds the papers of 2 cases: I2099000123 (Jane Q Roe v. John Q Public, 9 papers); I2099000222 (Acme Widgets v. Sam Sample, 4 papers). Say which case to read. ...
	 *     $ wp lexbunker import ~/Downloads --number=I2099000123
	 *     Not here yet: the Document List names 4 papers that are not in the folder: 4, 6, 7, 8. Download them from NYSCEF into /Users/you/Downloads, then run this command again.
	 *     Success: Jane Q Roe v. John Q Public (I2099000123): 5 added, 0 changed, 0 kept, 1 page unread. 231 other PDFs were passed over: only the folder and the folders directly inside it are looked at.
	 *
	 * @param array $args       The folder.
	 * @param array $assoc_args The index number, or all.
	 */
	public function import( array $args, array $assoc_args ): void {
		$listed = lexbunker_list_folder( $args[0], (string) ( $assoc_args['number'] ?? '' ), ! empty( $assoc_args['all'] ) );
		if ( is_wp_error( $listed ) && 'lexbunker_which_case' === $listed->get_error_code() ) {
			// The whole folder is not offered where a case limited to a number already keeps it.
			$whole = (bool) ( ( (array) $listed->get_error_data() )['whole'] ?? true );
			WP_CLI::error( $listed->get_error_message() . ' Run the command again with --number=<index number> for one of them' . ( $whole ? ', or with --all to read every PDF under the folder as one case.' : '.' ) );
		}
		$tally = self::answer( lexbunker_read_folder( self::answer( $listed )['case'] ) );
		if ( $tally['failed'] ) {
			$names = array_map( static fn ( int $id ): string => basename( (string) get_post_meta( $id, '_lexbunker_path', true ) ), $tally['failed'] );
			WP_CLI::warning( sprintf( '%d %s could not be opened and will be tried again the next time the folder is read: %s', count( $names ), 1 === count( $names ) ? 'file' : 'files', implode( ', ', $names ) ) );
		}
		$missing = lexbunker_missing_listed( $tally['case'] );
		if ( $missing ) {
			WP_CLI::log( sprintf( 'Not here yet: the Document List names %d %s that %s not in the folder: %s. Download %s from NYSCEF into %s, then run this command again.', count( $missing ), 1 === count( $missing ) ? 'paper' : 'papers', 1 === count( $missing ) ? 'is' : 'are', implode( ', ', array_column( $missing, 'number' ) ), 1 === count( $missing ) ? 'it' : 'them', (string) get_term_meta( $tally['case'], 'folder', true ) ) );
		}
		$only = (string) get_term_meta( $tally['case'], 'only', true );
		WP_CLI::success(
			sprintf( '%s%s: %d added, %d changed, %d kept, %d %s unread.', $tally['name'], '' === $only ? '' : " ({$only})", $tally['added'], $tally['changed'], $tally['kept'], $tally['unread'], 1 === $tally['unread'] ? 'page' : 'pages' )
			. ( '' === $only ? '' : sprintf( ' %d other %s %s passed over: only the folder and the folders directly inside it are looked at.', $listed['passed'], 1 === $listed['passed'] ? 'PDF' : 'PDFs', 1 === $listed['passed'] ? 'was' : 'were' ) )
		);
	}

	/**
	 * Lists the papers NYSCEF's Document List names that the case's folder lacks.
	 *
	 * Each is a document number the list names and the folder holds no paper
	 * for, with its type and the day NYSCEF received it, as the list gives
	 * them. Download each from NYSCEF, signed in as you are there, into the
	 * case's folder, then read the folder again with `import`. Only a NYSCEF
	 * case with its Document List in the folder has such a list; nothing is
	 * guessed from the numbers the folder does hold.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : How to print the papers.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker missing I2099000123
	 *     +--------+----------------------------+------------+--------+
	 *     | number | title                      | received   | motion |
	 *     +--------+----------------------------+------------+--------+
	 *     | 4      | AFFIRMATION IN OPPOSITION  | 2024-02-20 | 1      |
	 *     | 6      | NOTICE OF MOTION           | 2024-06-03 | 2      |
	 *     +--------+----------------------------+------------+--------+
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The format.
	 */
	public function missing( array $args, array $assoc_args ): void {
		$case = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ?? '' ) ) );
		if ( 'nyscef' !== $case['court'] ) {
			WP_CLI::error( sprintf( '%s is not known to be a NYSCEF case, so there is no NYSCEF Document List to name what is missing.', $case['name'] ) );
		}
		if ( ! $case['listed'] ) {
			WP_CLI::error( sprintf( 'The folder of %s holds no Document List from NYSCEF, so what is missing is not known. Download the Document List from NYSCEF as a PDF into %s, then run `wp lexbunker import` on it again.', $case['name'], $case['folder'] ) );
		}
		$rows = array_map(
			static fn ( array $paper ): array => array(
				'number'   => $paper['number'],
				'title'    => $paper['title'],
				'received' => $paper['filed'],
				'motion'   => $paper['motion'] ? $paper['motion'] : '',
				'status'   => 'Processed' === $paper['status'] ? '' : $paper['status'],
			),
			lexbunker_missing_listed( $case['id'] )
		);
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'number', 'title', 'received', 'motion', 'status' ) );
	}

	/**
	 * Reads again the papers that an older version of the reader read.
	 *
	 * After the plugin is updated, a paper read the old way (court papers and
	 * the PDFs that came with mail) is read again by the new one, keeping its
	 * title, its link to its message and any correction made to a page.
	 * Opening a case on the screen does the same; this does it with no one
	 * there, so it can be run on a schedule. A paper read is not read twice:
	 * with --box, each run does what its time allows and the next takes up
	 * the rest.
	 *
	 * ## OPTIONS
	 *
	 * [--box=<seconds>]
	 * : Stop starting new papers after this many seconds, and read no scanned page by OCR after them. Default 0, which reads everything waiting.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker reread --box=50
	 *     Success: 31 papers read again, 502 still waiting.
	 *
	 * @param array $args       Unused.
	 * @param array $assoc_args The time box.
	 */
	public function reread( array $args, array $assoc_args ): void {
		$tally = lexbunker_reread_cases( max( 0.0, (float) ( $assoc_args['box'] ?? 0 ) ) );
		if ( $tally['failed'] ) {
			WP_CLI::warning( sprintf( '%d %s could not be opened and will be tried again the next time its folder is read.', $tally['failed'], 1 === $tally['failed'] ? 'file' : 'files' ) );
		}
		WP_CLI::success( sprintf( '%d %s read again, %d still waiting.', $tally['read'], 1 === $tally['read'] ? 'paper' : 'papers', $tally['left'] ) );
	}

	/**
	 * Lists every case on the site.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : How to print the cases.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker cases
	 *     +-----------------------------+--------+-------------+--------+---------------------+
	 *     | name                        | court  | number      | papers | folder              |
	 *     +-----------------------------+--------+-------------+--------+---------------------+
	 *     | Jane Q Roe v. John Q Public | nyscef | I2099000123 | 11     | /Users/you/Cases/Roe |
	 *     +-----------------------------+--------+-------------+--------+---------------------+
	 *
	 * @param array $args       Unused.
	 * @param array $assoc_args The format.
	 */
	public function cases( array $args, array $assoc_args ): void {
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', lexbunker_cases(), array( 'name', 'court', 'number', 'papers', 'folder' ) );
	}

	/**
	 * Says where a case stands.
	 *
	 * How many papers are on file, the first and last filing, the last order,
	 * document numbers missing from the folder, and papers with pages nothing
	 * has read. It is the answer of the case-status tool. With no case named
	 * on a site that holds several, that answer is the cases themselves, and
	 * they are listed to choose from.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case; left out on a site that holds several, the cases are listed.
	 *
	 * [--format=<format>]
	 * : A short card to read, or the whole answer as the tool gives it.
	 * ---
	 * default: card
	 * options:
	 *   - card
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker status I2099000123
	 *     Jane Q Roe v. John Q Public (I2099000123)
	 *     9 papers, 11 pages, 2 other files. Filed 2024-01-06 to 2024-07-01.
	 *     Last order: NYSCEF Doc. No. 9, ORDER, 2024-07-01.
	 *     Missing numbers: none. Not read: none. Files not found: 0.
	 *
	 *     # On a site that holds several cases, which they are.
	 *     $ wp lexbunker status
	 *     This site holds 2 cases. Say which:
	 *       In re Jane Q. Roe, 8 papers.
	 *       Jane Q Roe v. John Q Public, 11 papers.
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The format.
	 */
	public function status( array $args, array $assoc_args ): void {
		$status = self::answer( lexbunker_tool_case_status( array( 'case' => $args[0] ?? '' ) ) );
		$format = $assoc_args['format'] ?? 'card';
		if ( 'card' !== $format ) {
			WP_CLI::print_value( $status, array( 'format' => $format ) );
			return;
		}
		foreach ( isset( $status['cases'] ) ? self::cases_card( $status['cases'] ) : self::status_card( $status ) as $line ) {
			WP_CLI::line( $line );
		}
	}

	/**
	 * Lists the court's orders, oldest first, with the notices of entry tied to each.
	 *
	 * A notice of entry is tied to an order only when the court's Document
	 * List puts it under a motion number with exactly one order filed on or
	 * before it. Under each notice are the affidavits and affirmations of
	 * service the list puts under that motion on or after the notice's day;
	 * what each served is not known. Notices that could not be tied are listed
	 * after the orders, and the last line says what an order with none rests
	 * on. It is the answer of the orders tool, and it gives no deadline.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : The orders as lines to read, or the whole answer as the tool gives it.
	 * ---
	 * default: card
	 * options:
	 *   - card
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker orders I2099000123
	 *     NYSCEF Doc. No. 5, DECISION + ORDER ON MOTION, filed 2099-05-20
	 *       Notice of entry: NYSCEF Doc. No. 7, NOTICE OF ENTRY, filed 2099-05-27 by Public, John Q (tied by motion 1)
	 *         Service under motion 1 after it: NYSCEF Doc. No. 8, AFFIDAVIT OF SERVICE, filed 2099-05-28
	 *     NYSCEF Doc. No. 9, ORDER, filed 2099-07-01
	 *       Notice of entry: none tied to it.
	 *     The court's Document List runs to NYSCEF Doc. No. 14, the latest received 2099-08-02, and knows nothing filed after it. An order shown with no notice has none that the list ties to it and to no other order; a notice listed as untied may still be for it.
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The format.
	 */
	public function orders( array $args, array $assoc_args ): void {
		$orders = self::answer( lexbunker_tool_orders( array( 'case' => $args[0] ?? '' ) ) );
		$format = $assoc_args['format'] ?? 'card';
		if ( 'card' !== $format ) {
			WP_CLI::print_value( $orders, array( 'format' => $format ) );
			return;
		}
		foreach ( self::orders_card( $orders ) as $line ) {
			WP_CLI::line( $line );
		}
		if ( $orders['more'] ) {
			WP_CLI::warning( sprintf( 'Something was left out: the orders, the untied notices, one order\'s notices and the service after one notice are each cut at %d.', LEXBUNKER_ORDERS_LIMIT ) );
		}
	}

	/**
	 * Lists the Trial set: the papers a trial commonly rests on, and why each is in.
	 *
	 * Every order and every order to show cause not marked proposed, every
	 * statement of net worth, by the party it is for (the filer only when the
	 * court's list does not say), with each party's latest by filing day and
	 * the older ones superseded, each trial exhibit list with the exhibits it
	 * names and the paper each is tied to, if any, and the papers of the kinds a trial or a
	 * hearing gives, then the papers a person added at the screen and those a
	 * person took out, which stay out. What a paper is comes from the court's
	 * Document List, the name of the court's download, a transcript's pages or
	 * a person; no paper's words are read but an exhibit list's lines. The last
	 * lines say how far the court's list runs, and what the set is not. It is the answer of the
	 * trial tool. A federal case has no Trial set yet.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : The set as lines to read, or the whole answer as the tool gives it.
	 * ---
	 * default: card
	 * options:
	 *   - card
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker trial I2099000123
	 *     Orders and orders to show cause (1):
	 *       NYSCEF Doc. No. 5, DECISION + ORDER ON MOTION, filed 2099-05-20. Its kind is order, from the court's Document List.
	 *     Statements of net worth (2):
	 *       NYSCEF Doc. No. 12, STATEMENT OF NET WORTH, filed 2099-03-01 by Roe, Jane: superseded by NYSCEF Doc. No. 31.
	 *       NYSCEF Doc. No. 31, STATEMENT OF NET WORTH, filed 2099-08-01 by Roe, Jane: latest.
	 *     Trial papers (1):
	 *       NYSCEF Doc. No. 48, TRIAL/HEARING MINUTES, filed 2099-09-20. Its kind is trial-minutes, from the court's Document List.
	 *     Added by a person (none).
	 *     Taken out by a person (none).
	 *     The court's Document List runs to NYSCEF Doc. No. 48, its newest entry dated 2099-09-20, and knows nothing filed after it. Trial papers may lie past it: …
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The format.
	 */
	public function trial( array $args, array $assoc_args ): void {
		$trial  = self::answer( lexbunker_tool_trial( array( 'case' => $args[0] ?? '' ) ) );
		$format = $assoc_args['format'] ?? 'card';
		if ( 'card' !== $format ) {
			WP_CLI::print_value( $trial, array( 'format' => $format ) );
			return;
		}
		if ( $trial['federal'] ) {
			WP_CLI::line( $trial['say'] );
			return;
		}
		$parts = array(
			'orders'       => 'Orders and orders to show cause',
			'net_worth'    => 'Statements of net worth',
			'trial_papers' => 'Trial papers',
			'added'        => 'Added by a person',
			'taken_out'    => 'Taken out by a person',
		);
		foreach ( $parts as $part => $heading ) {
			WP_CLI::line( $trial[ $part ] ? sprintf( '%s (%d):', $heading, count( $trial[ $part ] ) ) : "{$heading} (none)." );
			foreach ( $trial[ $part ] as $row ) {
				$standing = isset( $row['status'] ) ? ': ' . str_replace( '_', ' ', $row['status'] ) . ( empty( $row['superseded_by'] ) ? '' : ' by ' . implode( ', ', $row['superseded_by'] ) ) . '.' : '. ' . $row['why'];
				WP_CLI::line( '  ' . self::paper_line( $row ) . ( 'net_worth' === $part && '' !== ( $row['party'] ?? '' ) ? " for {$row['party']}" . ( 'filer' === $row['party_from'] ? ' (the filer; the list does not say the party)' : '' ) : '' ) . $standing );
			}
		}
		foreach ( $trial['exhibit_lists'] as $list ) {
			WP_CLI::line( sprintf( 'Exhibit list, %s (%s): %s', self::paper_line( $list ), str_replace( '_', ' ', $list['status'] ), $list['party'] ) );
			foreach ( $list['exhibits'] as $exhibit ) {
				WP_CLI::line( sprintf( '  Ex. %s, "%s" (%s): %s', $exhibit['label'], $exhibit['description'], $exhibit['cite'], 'none' === $exhibit['tie'] ? 'no paper tied' : ( 'suggested' === $exhibit['tie'] ? "one paper fits, {$exhibit['tied_to']}; not confirmed" : "{$exhibit['tie']}: {$exhibit['tied_to']}" ) ) );
			}
			foreach ( $list['unread'] as $line ) {
				WP_CLI::line( "  A line that mentions an exhibit was not read, page {$line['page']}." );
			}
			if ( '' !== $list['say'] ) {
				WP_CLI::line( '  ' . $list['say'] );
			}
		}
		WP_CLI::line( $trial['looked_in']['say'] );
		WP_CLI::line( $trial['say'] );
		if ( $trial['more'] ) {
			WP_CLI::warning( sprintf( 'Something was left out: each part of the set is cut at %d papers.', LEXBUNKER_TRIAL_LIMIT ) );
		}
	}

	/**
	 * Lists a case's papers in the court's order.
	 *
	 * Numbered papers by document number, then the folder's other files by
	 * name. `read` says how a paper's pages were read: `text` is the court's
	 * own text, `ocr` a scan read by OCR, `edited` a scan a person corrected,
	 * `none` a paper with a page nothing has read. A paper whose file has left
	 * the folder is not listed; `status` counts those as files not found.
	 * `kind` is what the paper is, where the court's type for it is one of a
	 * fixed list, and `kind_source` where that came from: `list` (the court's
	 * Document List), `name` (the name of the court's download), `pages` (a
	 * transcript, told by its pages) or `person` (set with `wp lexbunker kind`
	 * or at the screen). A paper with neither has a type that is none of the
	 * kinds.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--kind=<kind>]
	 * : Only papers of this kind, or of these with commas between them: order, proposed-order, order-to-show-cause, proposed-order-to-show-cause, notice-of-entry, service, net-worth, trial-exhibit-list, trial-witness-list, trial-stipulated-facts, trial-minutes, transcript.
	 *
	 * [--format=<format>]
	 * : How to print the papers.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker papers "Jane Q Roe v. John Q Public"
	 *     +--------+------------+------------------+-------+------+-------+-------------+
	 *     | number | filed      | title            | pages | read | kind  | kind_source |
	 *     +--------+------------+------------------+-------+------+-------+-------------+
	 *     | 1      | 2024-01-06 | SUMMONS          | 1     | text |       |             |
	 *     | 2      | 2024-02-01 | NOTICE OF MOTION | 1     | text |       |             |
	 *     | 5      | 2024-05-20 | ORDER            | 2     | text | order | name        |
	 *     +--------+------------+------------------+-------+------+-------+-------------+
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The kinds and the format.
	 */
	public function papers( array $args, array $assoc_args ): void {
		$case  = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ?? '' ) ) );
		$kinds = self::answer( lexbunker_kinds_asked( $assoc_args['kind'] ?? '', '--kind' ) );
		$rows  = array_map(
			// A row's own `kind` is what the reader made of the file; the column is what the paper is.
			static fn ( array $paper ): array => array( 'kind' => $paper['paper_kind'] ) + $paper + array( 'read' => lexbunker_read_by( $paper ) ),
			array_values( lexbunker_of_kinds( lexbunker_papers( $case['id'] ), $kinds ) )
		);
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'number', 'filed', 'title', 'pages', 'read', 'kind', 'kind_source' ) );
	}

	/**
	 * Shows what a paper is, sets it, or goes back to what the court gives.
	 *
	 * A paper's kind is read from the document type the court's Document List
	 * gives it, or, for a number the list has no entry for, from the name of
	 * the court's download. A type that is none of the kinds leaves a paper
	 * with none. What is set here is kept as a person's word, outranks both,
	 * and stands when the folder is read again or the list changes.
	 *
	 * ## OPTIONS
	 *
	 * <paper>
	 * : The paper: its document number, or its file's name for a paper with none.
	 *
	 * [<kind>]
	 * : What the paper is: order, proposed-order, order-to-show-cause, proposed-order-to-show-cause, notice-of-entry, service, net-worth, trial-exhibit-list, trial-witness-list, trial-stipulated-facts, trial-minutes or transcript; or none, for a paper that is none of them. Left out, the kind is only shown.
	 *
	 * [--court]
	 * : Drop what was set and go back to what the court's list or the download's name gives.
	 *
	 * [--case=<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker kind 5
	 *     NYSCEF Doc. No. 5 is order, from the court's Document List.
	 *
	 *     $ wp lexbunker kind 12 trial-exhibit-list
	 *     Success: NYSCEF Doc. No. 12 is trial-exhibit-list, set by a person.
	 *
	 *     $ wp lexbunker kind 12 --court
	 *     Success: NYSCEF Doc. No. 12 has no kind.
	 *
	 * @param array $args       The paper and, to set it, the kind.
	 * @param array $assoc_args The case, and whether to go back to the court's.
	 */
	public function kind( array $args, array $assoc_args ): void {
		$case  = self::answer( lexbunker_tool_case( array( 'case' => $assoc_args['case'] ?? '' ) ) );
		$named = null === lexbunker_number_from( $args[0] ) ? 'file' : 'number';
		$paper = self::answer( lexbunker_tool_paper( $case, array( $named => $args[0] ) ) );
		$set   = ! empty( $assoc_args['court'] ) ? LEXBUNKER_KIND_COURT : ( $args[1] ?? '' );
		if ( '' !== $set ) {
			$paper = self::answer( lexbunker_set_paper_kind( $paper['id'], $set ) );
		}
		$cite = lexbunker_tool_cite_of( $case, $paper );
		$said = '' === $paper['paper_kind']
			? ( 'person' === $paper['kind_source'] ? "{$cite} has no kind, set by a person." : "{$cite} has no kind." )
			: "{$cite} is {$paper['paper_kind']}, " . LEXBUNKER_KIND_SOURCE_SAYS[ $paper['kind_source'] ] . '.';
		if ( '' !== $set ) {
			WP_CLI::success( $said );
		} else {
			WP_CLI::line( $said );
		}
	}

	/**
	 * Searches a case: titles first, then every page that uses all the words.
	 *
	 * A row whose `page` is empty is a paper whose title uses the words. Every
	 * other row is a page, with the passage as written. It is the answer of
	 * the search tool.
	 *
	 * ## OPTIONS
	 *
	 * <words>...
	 * : Words to find. A page must contain all of them.
	 *
	 * [--case=<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : How to print what was found.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker search temporary custody --format=csv
	 *     cite,page,filed,title,passage
	 *     "NYSCEF Doc. No. 5 at 1",1,2024-05-20,"DECISION + ORDER ON MOTION","ORDERED that the motion for temporary custody is granted to the extent set forth herein."
	 *
	 * @param array $args       The words.
	 * @param array $assoc_args The case and the format.
	 */
	public function search( array $args, array $assoc_args ): void {
		$found = self::answer(
			lexbunker_tool_search(
				array(
					'query' => implode( ' ', $args ),
					'case'  => $assoc_args['case'] ?? '',
				)
			)
		);
		$rows  = array();
		foreach ( $found['titles'] as $paper ) {
			$rows[] = $paper + array(
				'page'    => '',
				'passage' => '',
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', array_merge( $rows, $found['passages'] ), array( 'cite', 'page', 'filed', 'title', 'passage' ) );
		if ( ! empty( $found['more'] ) ) {
			WP_CLI::warning( sprintf( 'More pages use these words than the %d shown. Add a word to narrow it.', LEXBUNKER_SEARCH_LIMIT ) );
		}
	}

	/**
	 * Prints one page of one paper, word for word.
	 *
	 * The first line says which page it is and whose words they are: `text`
	 * is the court's own, `ocr` is OCR's reading of a scan, `edited` is a
	 * person's correction of that reading, `none` means the page was not
	 * read. It is the answer of the document tool.
	 *
	 * ## OPTIONS
	 *
	 * <paper>
	 * : The document number the court gave the paper (5, or 5-1 for an attachment to a federal docket entry), or the file's name for a paper that has none.
	 *
	 * [--page=<n>]
	 * : The page to read.
	 * ---
	 * default: 1
	 * ---
	 *
	 * [--case=<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : The page to read, or the whole answer as the tool gives it.
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker document 5 --page=1
	 *     NYSCEF Doc. No. 5 at 1. DECISION + ORDER ON MOTION, filed 2024-05-20. Page 1 of 1, read by text.
	 *
	 *     FILED: EXAMPLE COUNTY CLERK 05/20/2024 10:00 AM
	 *     INDEX NO. I2099000123
	 *     NYSCEF DOC. NO. 5
	 *     RECEIVED NYSCEF: 05/20/2024
	 *     ORDERED that the motion for temporary custody is granted to the extent set forth herein.
	 *
	 *     $ wp lexbunker document "Hearing 2031-03-10.pdf" --page=4
	 *
	 * @param array $args       The document number, or the file's name.
	 * @param array $assoc_args The page, the case and the format.
	 */
	public function document( array $args, array $assoc_args ): void {
		$page   = self::answer(
			lexbunker_tool_document(
				array(
					( null === lexbunker_number_from( $args[0] ) ? 'file' : 'number' ) => $args[0],
					'page' => (int) ( $assoc_args['page'] ?? 1 ),
					'case' => $assoc_args['case'] ?? '',
				)
			)
		);
		$format = $assoc_args['format'] ?? 'text';
		if ( 'text' !== $format ) {
			WP_CLI::print_value( $page, array( 'format' => $format ) );
			return;
		}
		// A mail message is cited by who it is from and to, its day and its subject, which is all there is to say of it.
		WP_CLI::line( isset( $page['file'] ) ? $page['cite'] . '.' : sprintf( '%s. %s, filed %s. Page %d of %d, read by %s.', $page['cite'], $page['title'], '' === $page['filed'] ? 'on no stamped day' : $page['filed'], $page['page'], $page['pages'], $page['read_by'] ) );
		WP_CLI::line( '' );
		WP_CLI::line( $page['text'] );
	}

	/**
	 * Lists what was filed and what was heard between two days, oldest first.
	 *
	 * A `filing` is a numbered paper on the day it was filed; a `hearing` is
	 * a transcript on the day its cover says the hearing was held, so the
	 * transcript of a hearing is found by asking for its day. Leave both
	 * days out for the whole case. It is the answer of the timeline tool.
	 *
	 * ## OPTIONS
	 *
	 * [--from=<day>]
	 * : The first day, as yyyy-mm-dd.
	 *
	 * [--to=<day>]
	 * : The last day, as yyyy-mm-dd.
	 *
	 * [--case=<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : How to print the rows.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker timeline --from=2024-06-01 --to=2024-06-30
	 *     +------------+--------+-------------------+----------------------+--------+-------+
	 *     | date       | event  | cite              | title                | motion | pages |
	 *     +------------+--------+-------------------+----------------------+--------+-------+
	 *     | 2024-06-03 | filing | NYSCEF Doc. No. 6 | NOTICE OF MOTION     | 2      | 1     |
	 *     | 2024-06-03 | filing | NYSCEF Doc. No. 7 | AFFIDAVIT IN SUPPORT | 2      | 1     |
	 *     | 2024-06-03 | filing | NYSCEF Doc. No. 8 | EXHIBIT              | 2      | 1     |
	 *     +------------+--------+-------------------+----------------------+--------+-------+
	 *
	 *     # The transcript of a hearing, by the day it was held, and then its first page.
	 *     $ wp lexbunker timeline --from=2031-03-10 --to=2031-03-10
	 *     +------------+---------+------------------------+--------------------+--------+-------+
	 *     | date       | event   | cite                   | title              | motion | pages |
	 *     +------------+---------+------------------------+--------------------+--------+-------+
	 *     | 2031-03-10 | hearing | Hearing 2031-03-10.pdf | Hearing 2031-03-10 |        | 42    |
	 *     +------------+---------+------------------------+--------------------+--------+-------+
	 *     $ wp lexbunker document "Hearing 2031-03-10.pdf"
	 *
	 * @param array $args       Unused.
	 * @param array $assoc_args The days, the case and the format.
	 */
	public function timeline( array $args, array $assoc_args ): void {
		$found = self::answer(
			lexbunker_tool_timeline(
				array(
					'from' => $assoc_args['from'] ?? '',
					'to'   => $assoc_args['to'] ?? '',
					'case' => $assoc_args['case'] ?? '',
				)
			)
		);
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $found['rows'], array( 'date', 'event', 'cite', 'title', 'motion', 'pages' ) );
		if ( $found['more'] ) {
			WP_CLI::warning( sprintf( 'More happened in that span than the %d rows shown. Ask for fewer days.', LEXBUNKER_TIMELINE_LIMIT ) );
		}
	}

	/**
	 * Writes the citation for papers the way the court writes it.
	 *
	 * "NYSCEF Doc. No. 5" in a New York case, "ECF No. 5" in a federal one,
	 * with "at 2" for a page. It is the answer of the cite tool. A number the
	 * folder does not hold is named and the command fails.
	 *
	 * ## OPTIONS
	 *
	 * <number>...
	 * : Document numbers to cite: 5, or 5-1 for an attachment to a federal docket entry.
	 *
	 * [--page=<n>]
	 * : A page to pin the citation to.
	 *
	 * [--case=<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--format=<format>]
	 * : How to print the citations.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker cite 5 --page=2
	 *     +------------------------+----------------------------+------------+
	 *     | cite                   | title                      | filed      |
	 *     +------------------------+----------------------------+------------+
	 *     | NYSCEF Doc. No. 5 at 2 | DECISION + ORDER ON MOTION | 2024-05-20 |
	 *     +------------------------+----------------------------+------------+
	 *
	 * @param array $args       The document numbers.
	 * @param array $assoc_args The page, the case and the format.
	 */
	public function cite( array $args, array $assoc_args ): void {
		$found = self::answer(
			lexbunker_tool_cite(
				array(
					'numbers' => $args,
					'page'    => (int) ( $assoc_args['page'] ?? 0 ),
					'case'    => $assoc_args['case'] ?? '',
				)
			)
		);
		$cited = array_values( array_filter( $found['cites'], static fn ( array $cite ): bool => ! isset( $cite['error'] ) ) );
		if ( $cited ) {
			WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $cited, array( 'cite', 'title', 'filed' ) );
		}
		$errors = array_column( $found['cites'], 'error' );
		if ( $errors ) {
			WP_CLI::error( implode( ' ', array_unique( $errors ) ) );
		}
	}

	/**
	 * Reads, on this computer, the scanned pages nothing has read yet.
	 *
	 * Needs tesseract and poppler installed here. Without them the pages are
	 * read in the browser while the case is open. Only scanned pages are
	 * read, a scan the court stamped among them, whose only text is the
	 * stamp: a page with the court's own text, and a page a person
	 * corrected, are never touched.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker ocr
	 *     Reading scanned pages  100% [==========================] 0:02 / 0:02
	 *     Success: Jane Q Roe v. John Q Public: 1 of 1 scanned pages read.
	 *
	 * @param array $args The case, when given.
	 */
	public function ocr( array $args ): void {
		$case = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ?? '' ) ) );
		$bar  = null;
		$read = self::answer(
			lexbunker_ocr_case(
				$case['id'],
				static function ( int $pages ) use ( &$bar ): void {
					$bar ??= WP_CLI\Utils\make_progress_bar( 'Reading scanned pages', $pages );
					$bar->tick();
				}
			)
		);
		if ( $bar ) {
			$bar->finish();
		}
		if ( 0 === $read['pages'] ) {
			WP_CLI::success( sprintf( '%s: no page is waiting to be read.', $case['name'] ) );
			return;
		}
		WP_CLI::success( sprintf( '%s: %d of %d scanned pages read.', $case['name'], $read['read'], $read['pages'] ) );
	}

	/**
	 * Finds mail in Apple Mail to or from an address, and adds the messages chosen to a case.
	 *
	 * Without `--add` or `--remove` it only looks: the messages on this Mac
	 * from, to or copied to the address are listed, the newest first, and
	 * nothing is kept. `--add` copies the messages named into the case: each
	 * as it was sent, its words as a page that search and the tools read, and
	 * every PDF attached to it as a paper of its own. Mail itself is never
	 * changed, and nothing is asked of the network.
	 *
	 * The address is matched whole. With none of `--from`, `--to` and `--cc`
	 * all three count; with any of them, only those. `on_disk` says whether
	 * Mail has the message on this Mac `whole`, without its attachments
	 * (`partial`) or not at all (`absent`); `in_case` is the message's file
	 * name in the case when it is already there.
	 *
	 * macOS lets a program read Mail's folder only with Full Disk Access
	 * (System Settings, Privacy & Security): give it to the terminal this
	 * runs in.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case: its name, case number, slug or id. Not needed when the site holds one case.
	 *
	 * [--address=<address>]
	 * : The addresses to look for, with commas between them; a whole domain as `@example.com`. Needed to look and to add; not to remove.
	 *
	 * [--from]
	 * : Count the messages from the address.
	 *
	 * [--to]
	 * : Count the messages to the address.
	 *
	 * [--cc]
	 * : Count the messages copied to the address.
	 *
	 * [--since=<day>]
	 * : The first day to look in, yyyy-mm-dd. With `--keep`, the first day of the address's mail to keep: Update adds only messages sent on or after it, and counts only those. `--since=all` keeps all of its mail again; left out, the day already kept stays. With `--update` it is refused unless `--keep` is given too.
	 *
	 * [--until=<day>]
	 * : The last day to look in, yyyy-mm-dd.
	 *
	 * [--mailbox=<path>]
	 * : Look in a mailbox exported from any mail program instead of in Apple Mail: a `.mbox` file, a `.eml` file, or a folder of them.
	 *
	 * [--keyword=<words>]
	 * : Only the messages whose subject or own words hold these words, in any case of letter.
	 *
	 * [--mine=<addresses>]
	 * : Your own addresses in this case, with commas between them. They are kept for the case, and with them a list from --mailbox says of each message of yours whether it was answered.
	 *
	 * [--never=<addresses>]
	 * : Never add mail naming these addresses to this case, with commas between them; a whole domain as `@example.com`. They are kept for the case and added to what was kept. A message is refused when any of its own From, To, Cc or Bcc names one, whichever way it comes in: `--add`, `--update`, the Mail dialog, the automatic update. A message the case already holds is not removed; the messages that name the address are counted and listed so each can be taken out with `--remove`. In a list, a message that names one is marked in `refused` and stays listed.
	 *
	 * [--allow=<addresses>]
	 * : Take these addresses off the case's never-add list.
	 *
	 * [--never-list]
	 * : Print the case's never-add list, and how many messages the case holds that name an address on it.
	 *
	 * [--except=<addresses>]
	 * : For this command only: leave out of the list, and out of an `--add`, every message that names one of these addresses (From, To, Cc or Bcc for an add; From, To or Cc for a list). Nothing is kept.
	 *
	 * [--unanswered]
	 * : With --mailbox: only your own messages that no later message in the same conversation, from an address asked for, answers.
	 *
	 * [--by-address]
	 * : Instead of the messages, one line for each address found: how many messages it is on, how many of them the case holds, how many Mail has not downloaded, and its first and last day. With a domain, every address at it that the mail names. Leave out --add.
	 *
	 * [--oldest-first]
	 * : List the oldest message first, as an exhibit runs, and not the newest.
	 *
	 * [--add=<ids>]
	 * : Add these messages to the case: the ids the list gives, with commas between them.
	 *
	 * [--keep=<address>]
	 * : Keep one address, or `@example.com` for everyone at a domain, up to date for the case, as "Kept addresses" in the Mail dialog does: `--update` and the automatic update then add its mail. `--from`, `--to` and `--cc` say where it counts, all three when none is given (an address already kept keeps its own), and `--since` the first day of its mail to keep. Nothing is added unless `--update` is given too, which then adds this address's mail alone.
	 *
	 * [--unkeep=<address>]
	 * : Stop keeping one address, or `@example.com`, up to date for the case, as "Stop keeping" in the Mail dialog does: `--update` and the automatic update no longer add its mail, and what was counted for it is forgotten. The messages already added stay in the case.
	 *
	 * [--kept]
	 * : List the addresses kept for the case: where each counts, its first day, how many of its messages the case holds from that day on, and what Mail held when it was last counted.
	 *
	 * [--update]
	 * : Go through every address kept for the case and add the messages it lacks, as Update in the Mail dialog does, in batches, then write each address's coverage record again. A message the case holds without some of its attachments is given those Apple Mail has downloaded since, or that the export given with `--mailbox` now carries, and counted as completed. Prints a line for each address. Name the case when the site holds several; `--address` narrows it to one kept address, and `--mailbox` reads an exported mailbox instead of Apple Mail.
	 *
	 * [--skip-automated]
	 * : With `--update`: leave out messages a machine sent. Without it the case's own choice applies; `--no-skip-automated` adds them.
	 *
	 * [--remove=<file>]
	 * : Take a message out of the case, by the file name `papers` and the list give it. Mail is not touched.
	 *
	 * [--format=<format>]
	 * : How to print the messages found.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # What is in Mail from one address, this year.
	 *     $ wp lexbunker mail I2099000123 --address=counsel@example.com --from --since=2031-01-01 --format=csv
	 *     id,sent,from,to,subject,attachments,on_disk,in_case
	 *     4127,"2031-03-10 14:32",counsel@example.com,jane@example.com,"Hearing on the motion",1,whole,
	 *
	 *     # Add two of them.
	 *     $ wp lexbunker mail I2099000123 --address=counsel@example.com --add=4127,4093
	 *     Success: Jane Q Roe v. John Q Public: 2 messages added, 0 already in the case, 0 refused for naming an address never added.
	 *
	 *     # Bring the case up to date from every address kept for it, as a scheduled job could.
	 *     $ wp lexbunker mail I2099000123 --update
	 *     counsel@example.com: 3 added, 1 completed with missing attachments, 5 already in the case, 1 left out, 0 refused, 0 failed.
	 *     clerk@example.com: 0 added, 0 completed with missing attachments, 2 already in the case, 0 left out, 1 refused, 0 failed.
	 *     Success: Jane Q Roe v. John Q Public: 3 messages added, 1 completed with missing attachments, 1 left out, 1 refused, 0 failed, from 2 addresses.
	 *
	 *     # Keep one address from a day on, leaving its older mail out, and add what it has sent since.
	 *     $ wp lexbunker mail I2099000123 --keep=counsel@example.com --since=2031-03-01 --update
	 *     Success: Jane Q Roe v. John Q Public: counsel@example.com is kept, its mail from 2031-03-01 on.
	 *     counsel@example.com: 2 added, 0 completed with missing attachments, 1 already in the case, 0 left out, 0 refused, 0 failed.
	 *     Success: Jane Q Roe v. John Q Public: 2 messages added, 0 completed with missing attachments, 0 left out, 0 refused, 0 failed, from 1 address.
	 *
	 *     # The addresses kept, and how much of each the case holds.
	 *     $ wp lexbunker mail I2099000123 --kept
	 *     +---------------------+------------+------------+---------+-----------+------------+
	 *     | address             | roles      | since      | in_case | mail_held | counted    |
	 *     +---------------------+------------+------------+---------+-----------+------------+
	 *     | counsel@example.com | from,to,cc | 2031-03-01 | 3       | 3         | 2031-03-20 |
	 *     | clerk@example.com   | from       |            | 2       |           |            |
	 *     +---------------------+------------+------------+---------+-----------+------------+
	 *
	 *     # Stop keeping one address; the messages already added stay.
	 *     $ wp lexbunker mail I2099000123 --unkeep=clerk@example.com
	 *     Success: Jane Q Roe v. John Q Public: clerk@example.com is no longer kept. The messages already added stay in the case.
	 *
	 *     # Never take mail naming one address or a whole domain; what the case holds already stays.
	 *     $ wp lexbunker mail I2099000123 --never=privileged@example.com,@example-firm.com
	 *     Success: Jane Q Roe v. John Q Public: never adding mail naming privileged@example.com, @example-firm.com.
	 *     Warning: 2 messages already in the case name them and stay. Take one out with --remove=<file>: Email 2031-03-10 1432 3f2a9c1b.eml, Email 2031-03-12 0905 77d0e1aa.eml
	 *
	 *     # Add some messages but not any that name one address, this once.
	 *     $ wp lexbunker mail I2099000123 --address=counsel@example.com --except=cocounsel@example.com --add=4127,4093
	 *
	 *     # Everything in an exported mailbox to or from one firm that speaks of the hearing.
	 *     $ wp lexbunker mail I2099000123 --mailbox=~/Desktop/Export --address=@example-firm.com --keyword=hearing
	 *
	 *     # Who at one firm the mail names, and how much of each the case holds.
	 *     $ wp lexbunker mail I2099000123 --address=@poe-law.example --by-address
	 *     +----------------------+----------+---------+--------+------------+------------+
	 *     | address              | messages | in_case | absent | first      | last       |
	 *     +----------------------+----------+---------+--------+------------+------------+
	 *     | sam@poe-law.example  | 6        | 2       | 1      | 2030-11-02 | 2031-03-17 |
	 *     | isam@poe-law.example | 1        | 0       | 0      | 2031-03-16 | 2031-03-16 |
	 *     +----------------------+----------+---------+--------+------------+------------+
	 *
	 *     # What you wrote to one address that was never answered.
	 *     $ wp lexbunker mail I2099000123 --mailbox=~/Desktop/Export --address=counsel@example.com --mine=jane@example.com --unanswered
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The address, which of From, To and Cc count, the days, the exported mailbox and keyword, your own addresses, what to add or remove, the order and the format.
	 */
	public function mail( array $args, array $assoc_args ): void {
		$case = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ?? '' ) ) );
		if ( isset( $assoc_args['remove'] ) ) {
			$named = array_values( array_filter( lexbunker_papers_by_file( $case['id'], (string) $assoc_args['remove'] ), static fn ( array $paper ): bool => (bool) $paper['mail'] ) );
			if ( 1 !== count( $named ) ) {
				WP_CLI::error( sprintf( 'No message in this case goes by the file name "%s".', $assoc_args['remove'] ) );
			}
			$gone = self::answer( lexbunker_remove_mail( $named[0]['id'] ) );
			WP_CLI::success( sprintf( '%s: the message and %d of its attachments removed from the case. Mail is untouched.', $case['name'], count( $gone['removed'] ) - 1 ) );
			return;
		}
		if ( isset( $assoc_args['unkeep'] ) ) {
			$this->mail_unkeep( $case, (string) $assoc_args['unkeep'] );
			return;
		}
		$mailbox = (string) ( $assoc_args['mailbox'] ?? '' );
		if ( isset( $assoc_args['keep'] ) ) {
			$assoc_args['address'] = $this->mail_keep( $case, $assoc_args );
			if ( empty( $assoc_args['update'] ) ) {
				return;
			}
		}
		// A day for --update alone would be taken for none, and add the address's mail of all time.
		if ( ! empty( $assoc_args['update'] ) && isset( $assoc_args['since'] ) && ! isset( $assoc_args['keep'] ) ) {
			WP_CLI::error( 'Update looks from the day each address is kept from. To change it, give --keep=<address> with --since.' );
		}
		if ( ! empty( $assoc_args['kept'] ) ) {
			$this->mail_kept( $case, $assoc_args );
			return;
		}
		if ( ! empty( $assoc_args['update'] ) ) {
			$this->mail_update( $case, $assoc_args );
			return;
		}
		if ( isset( $assoc_args['never'] ) || isset( $assoc_args['allow'] ) || ! empty( $assoc_args['never-list'] ) ) {
			$this->mail_never( $case, $assoc_args );
			return;
		}
		$except = isset( $assoc_args['except'] ) ? self::answer( lexbunker_mail_who( (string) $assoc_args['except'] ) ) : array();
		if ( isset( $assoc_args['mine'] ) ) {
			$mine = self::answer( lexbunker_set_mail_mine( $case['id'], (string) $assoc_args['mine'] ) );
			if ( ! isset( $assoc_args['address'] ) ) {
				WP_CLI::success( sprintf( '%s: your addresses are %s.', $case['name'], implode( ', ', $mine ) ) );
				return;
			}
		}
		if ( isset( $assoc_args['add'] ) ) {
			$ids   = array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['add'] ) ) );
			$tally = self::answer( '' !== $mailbox ? lexbunker_add_mailbox( $case['id'], $mailbox, $ids, false, $except ) : lexbunker_add_mail( $case['id'], array_filter( array_map( 'intval', $ids ) ), false, $except ) );
			foreach ( $tally['failed'] as $failed ) {
				WP_CLI::warning( sprintf( 'Message %s was not added: %s', $failed['id'], $failed['why'] ) );
			}
			foreach ( $tally['added'] as $paper_id ) {
				$absent = lexbunker_mail_envelope( $paper_id )['absent'];
				if ( $absent ) {
					WP_CLI::warning( sprintf( '"%s" came without %d of its attachments, which Mail has not downloaded. Open it in Mail so it downloads them, then add it again.', get_post( $paper_id )->post_title, $absent ) );
				}
			}
			WP_CLI::success( sprintf( '%s: %d %s added, %d already in the case, %d refused for naming an address never added.', $case['name'], count( $tally['added'] ), 1 === count( $tally['added'] ) ? 'message' : 'messages', $tally['kept'], $tally['refused'] ) );
			return;
		}
		$roles  = array_keys( array_filter( array_intersect_key( $assoc_args, array_flip( array( 'from', 'to', 'cc' ) ) ) ) );
		$roles  = $roles ? $roles : array( 'from', 'to', 'cc' );
		$since  = (string) ( $assoc_args['since'] ?? '' );
		$until  = (string) ( $assoc_args['until'] ?? '' );
		$refuse = array_merge( lexbunker_mail_never( $case['id'] ), $except );
		$found  = '' !== $mailbox
			? self::answer( lexbunker_mailbox_find( $mailbox, self::answer( lexbunker_mail_who( (string) ( $assoc_args['address'] ?? '' ) ) ), $roles, $since, $until, (string) ( $assoc_args['keyword'] ?? '' ), lexbunker_mail_mine( $case['id'] ), $refuse ) )
			: self::answer( lexbunker_mail_find( (string) ( $assoc_args['address'] ?? '' ), $roles, $since, $until, (string) ( $assoc_args['keyword'] ?? '' ), $refuse ) );
		$held   = lexbunker_mail_keys( $case['id'] );
		// A message that names an address the case never adds stays listed and marked; with --except, it is left out.
		if ( $except ) {
			$found['messages'] = array_values( array_filter( $found['messages'], static fn ( array $message ): bool => empty( $message['refused'] ) ) );
		}
		if ( ! empty( $assoc_args['unanswered'] ) ) {
			if ( '' === $mailbox || ! lexbunker_mail_mine( $case['id'] ) ) {
				WP_CLI::error( 'To list what was never answered, name an exported mailbox with --mailbox and your own addresses with --mine.' );
			}
			$found['messages'] = array_values( array_filter( $found['messages'], static fn ( array $message ): bool => false === $message['answered'] ) );
		}
		if ( ! empty( $assoc_args['by-address'] ) ) {
			WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', lexbunker_mail_by_address( $found['messages'], self::answer( lexbunker_mail_who( (string) ( $assoc_args['address'] ?? '' ) ) ), $held ), array( 'address', 'messages', 'in_case', 'absent', 'first', 'last' ) );
			if ( $found['more'] ) {
				WP_CLI::warning( sprintf( 'Mail holds more than the %d newest counted. Narrow the days with --since and --until to count the rest.', LEXBUNKER_MAIL_LIMIT ) );
			}
			return;
		}
		if ( ! empty( $assoc_args['oldest-first'] ) ) {
			$found['messages'] = array_reverse( $found['messages'] );
		}
		$more = '' !== $mailbox ? array( 'thread', 'answered' ) : array();
		$rows = array_map(
			static fn ( array $message ): array => array(
				'id'          => $message['id'],
				'sent'        => $message['sent'],
				'from'        => $message['from']['address'],
				'to'          => ( $message['to']['address'] ?? '' ) . ( $message['others'] ? " +{$message['others']}" : '' ),
				'subject'     => $message['subject'],
				'attachments' => $message['attachments'],
				'on_disk'     => $message['on_disk'],
				'in_case'     => isset( $held[ $message['key'] ] ) ? basename( (string) get_post_meta( $held[ $message['key'] ], '_lexbunker_path', true ) ) : '',
				'refused'     => $message['refused'] ? 'never added' : '',
				'thread'      => $message['thread'],
				'answered'    => array_key_exists( 'answered', $message ) && null !== $message['answered'] ? ( $message['answered'] ? 'yes' : 'no' ) : '',
			),
			$found['messages']
		);
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array_merge( array( 'id', 'sent', 'from', 'to', 'subject', 'attachments', 'on_disk', 'in_case', 'refused' ), $more ) );
		if ( $found['more'] ) {
			WP_CLI::warning( sprintf( 'Mail holds more than the %d newest shown. Narrow the days with --since and --until to see the rest.', LEXBUNKER_MAIL_LIMIT ) );
		}
		foreach ( $found['unread'] ?? array() as $where ) {
			WP_CLI::warning( sprintf( 'Something in the mailbox is not a message and was passed over: %s.', $where ) );
		}
	}

	/**
	 * Removes a case from the record.
	 *
	 * Its papers, the words on their pages and the case itself leave
	 * WordPress. The PDFs and the folder are never touched, so `import` of
	 * the same folder brings the case back, without any corrections made to
	 * its scanned pages. Mail added to the case leaves with it, the site's
	 * copies too; Mail itself is never touched.
	 *
	 * ## OPTIONS
	 *
	 * <case>
	 * : The case: its name, case number, slug or id.
	 *
	 * [--yes]
	 * : Remove it without asking first.
	 *
	 * [--force]
	 * : Remove it although its folder is being read. The reading stops at the next paper.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker forget I2099000123
	 *     Remove "Jane Q Roe v. John Q Public" and its 11 papers from the record? The PDFs and the folder /Users/you/Cases/Roe are not touched. [y/n] y
	 *     Success: Jane Q Roe v. John Q Public: 11 papers (0 of them mail), 11 pages and 0 lines of what an agent read removed from the record. The PDFs and the folder are untouched.
	 *
	 * @param array $args       The case.
	 * @param array $assoc_args Whether to ask first, and whether to remove a case that is being read.
	 */
	public function forget( array $args, array $assoc_args ): void {
		$case  = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ) ) );
		$force = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );
		if ( ! $force && lexbunker_case_reading( $case['id'] ) ) {
			WP_CLI::error( 'This case is being read right now. Try again when the reading finishes, or add --force to remove it anyway.' );
		}
		WP_CLI::confirm( sprintf( 'Remove "%s", its %d papers with their words and corrections, any mail added to it and the list of what an agent has read of it from the record? The PDFs and the folder %s are not touched.', $case['name'], $case['papers'], $case['folder'] ), $assoc_args );
		$gone = self::answer( lexbunker_forget_case( $case['id'], $force ) );
		WP_CLI::success( sprintf( '%s: %d papers (%d of them mail), %d pages and %d lines of what an agent read removed from the record. The PDFs and the folder are untouched.', $gone['name'], $gone['papers'], $gone['mail'], $gone['pages'], $gone['reads'] ) );
	}

	/**
	 * Lists what an agent has read over MCP, newest first.
	 *
	 * Each line is one answer a tool gave: when, which case, and what was
	 * asked for. The answers themselves are not kept. Nothing asked on the
	 * screen or at this command line is listed.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : Only the lines about this case: its name, case number or slug.
	 *
	 * [--clear]
	 * : Remove the lines, all of them or the case's, and list nothing.
	 *
	 * [--format=<format>]
	 * : How to print the lines.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker reads
	 *     +---------------------+-----------------------------+------------------------------+
	 *     | when                | case                        | agent                    |
	 *     +---------------------+-----------------------------+------------------------------+
	 *     | 2031-03-10 14:02:11 | Jane Q Roe v. John Q Public | read NYSCEF Doc. No. 5 at 1  |
	 *     | 2031-03-10 14:02:07 | Jane Q Roe v. John Q Public | searched “temporary custody” |
	 *     +---------------------+-----------------------------+------------------------------+
	 *
	 *     $ wp lexbunker reads --clear
	 *     Success: 2 lines removed.
	 *
	 * @param array $args       The case, when one is named.
	 * @param array $assoc_args Whether to clear, and the format.
	 */
	public function reads( array $args, array $assoc_args ): void {
		$case = isset( $args[0] ) ? self::answer( lexbunker_tool_case( array( 'case' => $args[0] ) ) ) : null;
		if ( ! empty( $assoc_args['clear'] ) ) {
			$gone = lexbunker_clear_reads( $case ? $case['id'] : 0 );
			WP_CLI::success( sprintf( 1 === $gone ? '%d line removed.' : '%d lines removed.', $gone ) );
			return;
		}
		$rows = array_map(
			static fn ( array $read ): array => array(
				'when'  => wp_date( 'Y-m-d H:i:s', $read['at'] ),
				'case'  => $read['case'],
				'agent' => $read['said'],
			),
			lexbunker_reads( LEXBUNKER_READS_KEPT, $case ? $case['id'] : 0 )
		);
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'when', 'case', 'agent' ) );
	}

	/**
	 * Says what this computer and this site can do, one line each.
	 *
	 * The PHP and WordPress versions; whether poppler (pdftotext, pdftoppm)
	 * and tesseract are installed; whether WordPress will make the
	 * application password an agent signs in with; the MCP endpoint's address;
	 * the pages table and its schema version; and how many cases, papers and
	 * unread pages the record holds.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : How to print the answers.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker doctor --format=csv
	 *     check,answer
	 *     PHP,8.4.0
	 *     WordPress,7.2
	 *
	 * @param array $args       Unused.
	 * @param array $assoc_args The format.
	 */
	public function doctor( array $args, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';
		WP_CLI\Utils\format_items( $format, lexbunker_doctor(), 'table' === $format || 'csv' === $format ? array( 'check', 'answer' ) : array( 'key', 'check', 'answer' ) );
	}

	/**
	 * Changes or prints the case's never-add list, and says how many messages already in the case name an address on it.
	 *
	 * @param array $case       The case.
	 * @param array $assoc_args The `never`, `allow` and `never-list` given.
	 */
	private function mail_never( array $case, array $assoc_args ): void {
		$list = self::answer( lexbunker_change_mail_never( $case['id'], (string) ( $assoc_args['never'] ?? '' ), (string) ( $assoc_args['allow'] ?? '' ) ) );
		$held = $list ? lexbunker_mail_held_naming( $case['id'], $list ) : array();
		if ( ! $list ) {
			WP_CLI::success( sprintf( '%s: no address is on the never-add list.', $case['name'] ) );
			return;
		}
		WP_CLI::success( sprintf( '%s: never adding mail naming %s.', $case['name'], implode( ', ', $list ) ) );
		if ( $held ) {
			WP_CLI::warning( sprintf( '%s already in the case %s an address on the list and %s. Take one out with --remove=<file>: %s', 1 === count( $held ) ? '1 message' : count( $held ) . ' messages', 1 === count( $held ) ? 'names' : 'name', 1 === count( $held ) ? 'stays' : 'stay', implode( ', ', $held ) ) );
		}
	}

	/**
	 * Keeps the address given by `--keep`, with its roles and first day, and says so.
	 *
	 * @param array $case       The case.
	 * @param array $assoc_args The `keep`, `from`, `to`, `cc` and `since` given; `since` is `all` for all of its mail.
	 * @return string The address as kept.
	 */
	private function mail_keep( array $case, array $assoc_args ): string {
		$roles = array_keys( array_filter( array_intersect_key( $assoc_args, array_flip( LEXBUNKER_MAIL_ROLES ) ) ) );
		if ( ! $roles ) {
			$typed = lexbunker_mail_single_address( (string) $assoc_args['keep'] );
			$roles = lexbunker_mail_coverage_records( $case['id'] )[ $typed ]['roles'] ?? LEXBUNKER_MAIL_ROLES;
		}
		$asked   = isset( $assoc_args['since'] ) ? (string) $assoc_args['since'] : null;
		$address = self::answer( lexbunker_mail_keep_address( $case['id'], (string) $assoc_args['keep'], $roles, 'all' === $asked ? '' : $asked ) );
		$since   = lexbunker_mail_coverage_records( $case['id'] )[ $address ]['since'] ?? '';
		WP_CLI::success( sprintf( '' === $since ? '%s: %s is kept, all of its mail.' : '%s: %s is kept, its mail from %s on.', $case['name'], $address, $since ) );
		return $address;
	}

	/**
	 * Stops keeping the address given by `--unkeep`, and says so; an address not kept is refused.
	 *
	 * @param array  $case  The case.
	 * @param string $typed The address, as typed.
	 */
	private function mail_unkeep( array $case, string $typed ): void {
		$address = lexbunker_mail_single_address( $typed );
		if ( ! isset( lexbunker_mail_coverage_stored( $case['id'] )[ $address ] ) ) {
			WP_CLI::error( sprintf( '%s: "%s" is not kept for this case. `--kept` lists those that are.', $case['name'], $typed ) );
		}
		lexbunker_mail_unkeep_address( $case['id'], $address );
		WP_CLI::success( sprintf( '%s: %s is no longer kept. The messages already added stay in the case.', $case['name'], $address ) );
	}

	/**
	 * Lists the addresses kept for the case, with what it holds of each.
	 *
	 * @param array $case       The case.
	 * @param array $assoc_args The `format` given.
	 */
	private function mail_kept( array $case, array $assoc_args ): void {
		$records = lexbunker_mail_coverage_records( $case['id'] );
		$index   = $records ? lexbunker_mail_case_index( $case['id'] ) : array();
		$rows    = array();
		foreach ( lexbunker_mail_kept_addresses( $case['id'] ) as $one ) {
			$row    = lexbunker_mail_coverage_row( $index, $one['address'], $records[ $one['address'] ] );
			$rows[] = array(
				'address'   => $one['address'],
				'roles'     => implode( ',', $one['roles'] ),
				'since'     => $one['since'],
				'in_case'   => $row['messages_added'],
				'mail_held' => null === $row['mailbox_matches'] ? '' : ( $row['mailbox_matches_exact'] ? '' : 'at least ' ) . $row['mailbox_matches'],
				'counted'   => null === $row['counted_at'] ? '' : substr( $row['counted_at'], 0, 10 ),
			);
		}
		if ( ! $rows ) {
			WP_CLI::success( sprintf( '%s: no address is kept up to date.', $case['name'] ) );
			return;
		}
		WP_CLI\Utils\format_items( 'count' === ( $assoc_args['format'] ?? 'table' ) ? 'table' : $assoc_args['format'] ?? 'table', $rows, array( 'address', 'roles', 'since', 'in_case', 'mail_held', 'counted' ) );
	}

	/**
	 * Prints what `mail --update` did for each address kept for the case, and the totals.
	 *
	 * @param array $case       The case.
	 * @param array $assoc_args The `address`, `mailbox` and `skip-automated` given.
	 */
	private function mail_update( array $case, array $assoc_args ): void {
		$skip = \WP_CLI\Utils\get_flag_value( $assoc_args, 'skip-automated', null );
		$rows = self::answer( lexbunker_mail_update_case( $case['id'], (string) ( $assoc_args['address'] ?? '' ), (string) ( $assoc_args['mailbox'] ?? '' ), null === $skip ? null : (bool) $skip ) );
		$sum  = array(
			'added'     => 0,
			'completed' => 0,
			'left_out'  => 0,
			'refused'   => 0,
			'failed'    => 0,
		);
		foreach ( $rows as $row ) {
			foreach ( $row['failed'] as $failed ) {
				WP_CLI::warning( sprintf( 'Message %s was not added: %s', $failed['id'], $failed['why'] ) );
			}
			WP_CLI::line( sprintf( '%s: %d added, %d completed with missing attachments, %d already in the case, %d left out, %d refused, %d failed.', $row['address'], $row['added'], $row['completed'], $row['held'], $row['left_out'], $row['refused'], count( $row['failed'] ) ) );
			if ( $row['stalled'] ) {
				WP_CLI::warning( sprintf( '%s was stopped: a batch added nothing and moved no further, so some of its messages are still missing.', $row['address'] ) );
			}
			$sum['added']     += $row['added'];
			$sum['completed'] += $row['completed'];
			$sum['left_out']  += $row['left_out'];
			$sum['refused']   += $row['refused'];
			$sum['failed']    += count( $row['failed'] );
		}
		WP_CLI::success( sprintf( '%s: %d %s added, %d completed with missing attachments, %d left out, %d refused, %d failed, from %d %s.', $case['name'], $sum['added'], 1 === $sum['added'] ? 'message' : 'messages', $sum['completed'], $sum['left_out'], $sum['refused'], $sum['failed'], count( $rows ), 1 === count( $rows ) ? 'address' : 'addresses' ) );
	}

	/**
	 * Writes every file attached to a case's mail into one folder, with a list of them.
	 *
	 * Only the messages added to the case are written out. Each file keeps the name its sender gave it, after when its message was sent and a mark that is the message's own, so no two share a name. Beside them `manifest.csv` and `manifest.json` list each file with its message, when it was sent, who sent it, its size and its SHA-256. Run twice, the folder is the same.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case, by its number, a few words of its name, or its id. Left out, the one case the site holds.
	 *
	 * [--to=<folder>]
	 * : The folder to write into; made when it is not there. Left out, `Correspondence` in the case's own folder, under the address asked for. What is written there is not read back as the court's papers.
	 *
	 * [--address=<addresses>]
	 * : Only the messages from, to or copied to these addresses, with commas between them; a whole domain as `@example.com`. Left out, every message in the case.
	 *
	 * [--with-pictures]
	 * : Also write the pictures set among a message's words, such as the one in a signature.
	 *
	 * ## EXAMPLES
	 *
	 *     # Everything one firm sent or was sent, for an exhibit.
	 *     $ wp lexbunker attachments I2099000123 --to=/Users/you/Desktop/Exhibit --address=@example-firm.com
	 *     Success: Jane Q Roe v. John Q Public: 14 files from 9 messages written to /Users/you/Desktop/Exhibit, with manifest.csv and manifest.json.
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The folder, the addresses, and whether pictures among the words are written.
	 */
	public function attachments( array $args, array $assoc_args ): void {
		$case = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ?? '' ) ) );
		$who  = isset( $assoc_args['address'] ) ? self::answer( lexbunker_mail_who( (string) $assoc_args['address'] ) ) : array();
		$to   = isset( $assoc_args['to'] ) ? (string) $assoc_args['to'] : self::answer( lexbunker_export_folder( $case['id'], $who ) );
		$done = self::answer( lexbunker_mail_extract( $case['id'], $to, $who, ! empty( $assoc_args['with-pictures'] ) ) );
		foreach ( $done['rows'] as $row ) {
			if ( '' !== $row['error'] ) {
				WP_CLI::warning( sprintf( '"%s" of "%s" was not written: %s', $row['name'], $row['subject'], $row['error'] ) );
			}
		}
		WP_CLI::success( sprintf( '%s: %d %s from %d %s written to %s, with %s and %s.', $case['name'], $done['written'], 1 === $done['written'] ? 'file' : 'files', $done['messages'], 1 === $done['messages'] ? 'message' : 'messages', $done['folder'], LEXBUNKER_MANIFEST_CSV, LEXBUNKER_MANIFEST_JSON ) );
	}

	/**
	 * Writes a case's mail out for an exhibit: each message as a PDF, the message itself, and what was attached.
	 *
	 * Only the messages added to the case are written, the oldest first. Each becomes a PDF that shows who it is from and to, when it was sent, its subject, what was attached and its words, with the message as it was sent beside it (`.eml`) and its attachments after it. `manifest.csv` and `manifest.json` list every file with its message, its size and its SHA-256. Run twice, the folder is the same.
	 *
	 * ## OPTIONS
	 *
	 * [<case>]
	 * : The case, by its number, a few words of its name, or its id. Left out, the one case the site holds.
	 *
	 * [--address=<addresses>]
	 * : Only the messages from, to or copied to these addresses, with commas between them; a whole domain as `@example.com`. Left out, every message in the case.
	 *
	 * [--combined]
	 * : Also write `All messages.pdf`: every message in one PDF, in the order they were sent, with a bookmark for each.
	 *
	 * [--with-pictures]
	 * : Also write the pictures set among a message's words, such as the one in a signature.
	 *
	 * [--to=<folder>]
	 * : The folder to write into; made when it is not there. Left out, `Correspondence` in the case's own folder, under the address asked for. What is written there is not read back as the court's papers.
	 *
	 * ## EXAMPLES
	 *
	 *     # Everything to, from or copied to one lawyer, as one PDF and apart.
	 *     $ wp lexbunker correspondence I2099000123 --address=counsel@example.com --combined
	 *     Success: Jane Q Roe v. John Q Public: 9 messages written as 33 files to /Users/you/Cases/Roe/Correspondence/counsel@example.com, with manifest.csv and manifest.json.
	 *
	 * @param array $args       The case, when given.
	 * @param array $assoc_args The addresses, the folder, and whether one PDF of everything and the pictures among the words are written.
	 */
	public function correspondence( array $args, array $assoc_args ): void {
		$case = self::answer( lexbunker_tool_case( array( 'case' => $args[0] ?? '' ) ) );
		$who  = isset( $assoc_args['address'] ) ? self::answer( lexbunker_mail_who( (string) $assoc_args['address'] ) ) : array();
		$done = self::answer( lexbunker_mail_export( $case['id'], (string) ( $assoc_args['to'] ?? '' ), $who, ! empty( $assoc_args['combined'] ), ! empty( $assoc_args['with-pictures'] ) ) );
		foreach ( $done['rows'] as $row ) {
			if ( '' !== $row['error'] ) {
				WP_CLI::warning( sprintf( '"%s" of "%s" was not written: %s', $row['name'], $row['subject'], $row['error'] ) );
			} elseif ( '' !== $row['note'] ) {
				WP_CLI::warning( sprintf( '%s: %s', $row['file'], $row['note'] ) );
			}
		}
		WP_CLI::success( sprintf( '%s: %d %s written as %d files to %s, with %s and %s.', $case['name'], $done['messages'], 1 === $done['messages'] ? 'message' : 'messages', $done['written'], $done['folder'], LEXBUNKER_MANIFEST_CSV, LEXBUNKER_MANIFEST_JSON ) );
	}

	/**
	 * Says whether this site starts when the Mac starts, or stops it from
	 * starting then.
	 *
	 * The login item is written from the More menu on the site, and only
	 * there: it runs the same PHP, address and router as the server that is
	 * running now, and only that server knows them. The command line is not
	 * that server, so it cannot write one; it finds the items that serve this
	 * site's folder in ~/Library/LaunchAgents, and can say what each runs or
	 * take it away.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : What to do.
	 * ---
	 * default: status
	 * options:
	 *   - status
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp lexbunker login-item
	 *     /Users/you/Library/LaunchAgents/org.lexbunker.site.8080.plist runs /opt/homebrew/bin/php -S localhost:8080 -t /Users/you/Sites/roe /Users/you/Sites/roe/router.php
	 *     macOS has it loaded.
	 *
	 *     $ wp lexbunker login-item off
	 *     Success: Removed /Users/you/Library/LaunchAgents/org.lexbunker.site.8080.plist. This site no longer starts when the Mac starts.
	 *
	 * @subcommand login-item
	 *
	 * @param array $args The action.
	 */
	public function login_item( array $args ): void {
		$action = $args[0] ?? 'status';
		if ( 'on' === $action ) {
			WP_CLI::error( 'Turn it on from the More menu on the site, "Start when this Mac starts". Only the running server knows the PHP, address and router it was started with, and the login item runs those.' );
		}
		$places = lexbunker_login_item_places();
		if ( '' === $places['agents'] ) {
			WP_CLI::error( 'A login item is something macOS keeps, and this site does not run on a Mac.' );
		}
		$files = lexbunker_login_item_files( $places['agents'], ABSPATH );
		if ( ! $files ) {
			WP_CLI::success( 'No login item starts this site when the Mac starts.' );
			return;
		}
		foreach ( $files as $path ) {
			$label = basename( $path, '.plist' );
			if ( 'off' === $action ) {
				self::answer( lexbunker_login_item_remove( $path, $label, $places['uid'] ) );
				WP_CLI::success( sprintf( 'Removed %s. This site no longer starts when the Mac starts.', $path ) );
				continue;
			}
			$runs  = lexbunker_login_item_file_runs( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small file on this Mac.
			$print = lexbunker_login_item_print( $places['uid'], $label );
			WP_CLI::log( sprintf( '%s runs %s', $path, lexbunker_login_item_command( $runs ) ) );
			if ( $runs && ! is_executable( $runs[0] ) ) {
				WP_CLI::warning( sprintf( 'The PHP it starts, %s, is no longer there. Choose "Start when this Mac starts" in the More menu on the site to write it again.', $runs[0] ) );
			}
			$booted = lexbunker_login_item_booted( lexbunker_login_item_run( array( '/usr/sbin/sysctl', '-n', 'kern.boottime' ) )['out'] );
			if ( 0 === $print['code'] ) {
				WP_CLI::log( 'macOS has it loaded.' );
			} elseif ( (int) filemtime( $path ) >= $booted ) {
				WP_CLI::log( 'macOS loads it at the next login.' );
			} else {
				WP_CLI::warning( 'macOS did not load it when this Mac last started. It may be turned off in System Settings, General, Login Items.' );
			}
		}
	}

	/**
	 * What a shared function answered, or the command's end: a failure stops
	 * the command with the function's own sentence and a non-zero exit.
	 *
	 * @param mixed $answer What the function returned.
	 * @return mixed The answer, when it is not an error.
	 */
	private static function answer( $answer ) {
		if ( is_wp_error( $answer ) ) {
			WP_CLI::error( self::said( $answer ) );
		}
		return $answer;
	}

	/**
	 * An error's words for the person at the command line. The tools tell
	 * cases that share a name or number apart by id and index number, as an
	 * agent is told, and an error that names such cases carries their ids:
	 * the person running the command may also be told where each is kept.
	 *
	 * @param WP_Error $error The error.
	 * @return string
	 */
	private static function said( WP_Error $error ): string {
		$data  = $error->get_error_data();
		$named = is_array( $data ) ? array_map( 'intval', (array) ( $data['cases'] ?? array() ) ) : array();
		$where = array();
		foreach ( lexbunker_cases() as $case ) {
			if ( in_array( $case['id'], $named, true ) ) {
				$where[] = sprintf( 'id %d is in %s', $case['id'], $case['folder'] );
			}
		}
		return $error->get_error_message() . ( $where ? ' Where they are kept: ' . implode( '; ', $where ) . '.' : '' );
	}

	/**
	 * The case-status tool's answer when no case was named and the site does
	 * not hold exactly one: the cases to choose from, a line each.
	 *
	 * @param array $cases The `cases` lexbunker_tool_case_status() answered with.
	 * @return list<string>
	 */
	private static function cases_card( array $cases ): array {
		if ( ! $cases ) {
			return array( 'No case has been added to this site yet.' );
		}
		$lines = array( sprintf( 'This site holds %s cases. Say which:', number_format_i18n( count( $cases ) ) ) );
		foreach ( $cases as $case ) {
			$lines[] = sprintf( '  %s, %s %s.', $case['name'], number_format_i18n( $case['papers'] ), 1 === $case['papers'] ? 'paper' : 'papers' );
		}
		return $lines;
	}

	/**
	 * The orders tool's answer as lines to read: each order, its notices
	 * indented under it and their service under them, then the notices that
	 * could not be tied, then what an order with none rests on.
	 *
	 * @param array $orders What lexbunker_tool_orders() answered.
	 * @return list<string>
	 */
	private static function orders_card( array $orders ): array {
		$paper  = array( self::class, 'paper_line' );
		$notice = static function ( array $row, string $lead ) use ( $paper ): array {
			$lines = array( '  ' . $lead . $paper( $row ) . ( '' === $row['filer'] ? '' : " by {$row['filer']}" ) . ( null === $row['motion'] ? '' : ( isset( $row['tied_by'] ) ? " (tied by motion {$row['motion']})" : ", under motion {$row['motion']}" ) ) );
			foreach ( $row['service_after'] as $service ) {
				$lines[] = "    Service under motion {$row['motion']} after it: " . $paper( $service );
			}
			return $lines;
		};
		$lines  = array();
		foreach ( $orders['orders'] as $order ) {
			$lines[] = $paper( $order['order'] );
			if ( null === $order['notices'] ) {
				continue;
			}
			if ( ! $order['notices'] ) {
				$lines[] = '  Notice of entry: none tied to it.';
			}
			foreach ( $order['notices'] as $row ) {
				array_push( $lines, ...$notice( $row, 'Notice of entry: ' ) );
			}
		}
		if ( ! $orders['orders'] ) {
			$lines[] = 'No order of the court is in this case.';
		}
		if ( $orders['untied'] ) {
			$lines[] = 'Notices of entry not tied to one order:';
			foreach ( $orders['untied'] as $row ) {
				array_push( $lines, ...$notice( $row, '' ) );
			}
		}
		$lines[] = $orders['looked_in']['say'];
		return $lines;
	}

	/**
	 * A paper of the orders or trial tool's answer as a line: its citation,
	 * title and day. A paper the folder lacks is named as the list names it,
	 * never cited as if it were held.
	 *
	 * @param array $row The paper, as lexbunker_order_row() gives it.
	 * @return string
	 */
	private static function paper_line( array $row ): string {
		if ( ! $row['in_folder'] ) {
			return "Doc. No. {$row['number']} (not in the folder; on {$row['source']}), {$row['title']}" . ( '' === $row['received'] ? '' : ", received {$row['received']}" );
		}
		return "{$row['cite']}, {$row['title']}" . ( '' === $row['filed'] ? '' : ", filed {$row['filed']}" );
	}

	/**
	 * The case-status tool's answer as a few lines to read, numbers first.
	 *
	 * @param array $status What lexbunker_tool_case_status() answered.
	 * @return list<string>
	 */
	private static function status_card( array $status ): array {
		$count   = static fn ( int $n, string $one, string $many ): string => number_format_i18n( $n ) . ' ' . ( 1 === $n ? $one : $many );
		$lines   = array(
			$status['case'] . ( '' === $status['case_number'] ? '' : " ({$status['case_number']})" ),
			sprintf(
				'%s, %s, %s%s.%s',
				$count( $status['papers'], 'paper', 'papers' ),
				$count( $status['pages'], 'page', 'pages' ),
				$count( $status['other_files'], 'other file', 'other files' ),
				// Mail is said only where there is some: most cases hold none.
				$status['messages'] ? ', ' . $count( $status['messages'], 'mail message', 'mail messages' ) : '',
				'' === $status['first_filed'] ? '' : " Filed {$status['first_filed']} to {$status['last_filed']}."
			),
		);
		$order   = $status['last_order'];
		$lines[] = $order ? "Last order: {$order['cite']}, {$order['title']}, {$order['filed']}." : 'Last order: none.';
		$lines[] = sprintf(
			'Missing numbers: %s. Not read: %s. Files not found: %d.',
			$status['missing_numbers'] ? implode( ', ', $status['missing_numbers'] ) : 'none',
			$status['unread'] ? implode( ', ', $status['unread'] ) : 'none',
			$status['files_not_found']
		);
		return $lines;
	}
}

WP_CLI::add_command( 'lexbunker', 'Lexbunker_CLI' );
