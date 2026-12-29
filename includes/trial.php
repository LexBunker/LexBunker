<?php
/**
 * The Trial set: the papers of a case that a trial commonly rests on, each
 * with why it is in and where that came from.
 *
 * A paper is in by its kind (includes/kind.php): every order and order to
 * show cause the court's type does not mark proposed, every statement of net
 * worth, and the papers of the kinds a trial or a hearing gives (exhibit and
 * witness lists, stipulated facts, minutes and transcripts). A person at the
 * screen can add any other paper of the case's folder, or take one out, and
 * their word outranks the kind. Of each filer's statements of net worth the
 * latest by filing day is told from the older ones, which stay listed as
 * superseded.
 *
 * Of a statement of net worth the latest is told per party, the party the
 * court's Document List says it is for (lexbunker_trial_party()) and only
 * else its filer. Only an exhibit list's lines are read from a paper's words
 * (includes/exhibits.php); nothing here says what the court
 * received, admitted or may consider: the set is papers the case holds, or
 * that the court's Document List names, sorted by what they are. A federal
 * case has no Trial set yet.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'lexbunker_register_trial_routes' );

/** The kinds that put a paper in the Trial set, by the part of the set each is listed in. */
const LEXBUNKER_TRIAL_GROUPS = array(
	'orders'       => array( 'order', 'order-to-show-cause' ),
	'net_worth'    => array( 'net-worth' ),
	'trial_papers' => array( 'trial-exhibit-list', 'trial-witness-list', 'trial-stipulated-facts', 'trial-minutes', 'transcript' ),
);

/** The meta key a person's word on a paper's place in the Trial set is kept under: LEXBUNKER_TRIAL_IN or LEXBUNKER_TRIAL_OUT. */
const LEXBUNKER_TRIAL_SET_KEY = '_lexbunker_trial_set';

/** What a person says to add a paper to the Trial set. */
const LEXBUNKER_TRIAL_IN = 'in';

/** What a person says to take a paper out of the Trial set. */
const LEXBUNKER_TRIAL_OUT = 'out';

/** Papers each part of the tool's answer lists at most, as many as the orders tool's. */
const LEXBUNKER_TRIAL_LIMIT = LEXBUNKER_ORDERS_LIMIT;

/** What the tool and the command line say a federal case has. */
const LEXBUNKER_TRIAL_FEDERAL = 'This is a federal case, and LexBunker has no Trial set for a federal case yet. The orders tool lists its orders, and search finds the rest.';

/** What the Trial set is and is not, said with every answer. */
const LEXBUNKER_TRIAL_SAYS = 'These are papers of the kinds a trial commonly rests on, sorted by what each is, and the papers a person added; a person\'s word outranks a paper\'s kind. They are not a finding of what the court received, admitted or may consider, and an exhibit named on a list is not one the court received.';

/**
 * Whether a paper is in the Trial set, and why: null for a paper that has
 * no place in it (a mail message, a PDF that came with one, or any paper of
 * a federal case); otherwise in or not, with `person` when a person said so
 * and `kind` when its kind puts it in. A word a person kept that the
 * paper's kind has since come to agree with, as when a Document List saved
 * later names a paper they added an order, is the kind's: the word is still
 * kept, and speaks again if the kind changes back.
 *
 * @param string $court      The court of its case.
 * @param array  $paper      The paper: its `paper_kind`, `mail` and `mail_of`, as lexbunker_paper_row() gives them.
 * @param string $said       What a person said, as kept under LEXBUNKER_TRIAL_SET_KEY, or ''.
 * @return array{0: bool|null, 1: string}
 */
function lexbunker_trial_of( string $court, array $paper, string $said ): array {
	if ( $paper['mail'] || $paper['mail_of'] || 'pacer' === $court ) {
		return array( null, '' );
	}
	$by_kind = lexbunker_trial_kind( $paper['paper_kind'] );
	if ( ( LEXBUNKER_TRIAL_IN === $said && ! $by_kind ) || ( LEXBUNKER_TRIAL_OUT === $said && $by_kind ) ) {
		return array( LEXBUNKER_TRIAL_IN === $said, 'person' );
	}
	return $by_kind ? array( true, 'kind' ) : array( false, '' );
}

/**
 * Whether a kind puts a paper in the Trial set.
 *
 * @param string $kind The kind, '' for none.
 * @return bool
 */
function lexbunker_trial_kind( string $kind ): bool {
	return '' !== $kind && in_array( $kind, array_merge( ...array_values( LEXBUNKER_TRIAL_GROUPS ) ), true );
}

/**
 * Keeps what a person says of a paper's place in the Trial set. Only a word
 * that differs from what the paper's kind gives is kept, so adding back an
 * order a person took out leaves it in by its kind, and taking out a paper
 * a person added leaves it out with nothing kept. Nothing else writes
 * LEXBUNKER_TRIAL_SET_KEY, so reading the folder again or a new Document
 * List leaves a paper taken out out.
 *
 * @param int    $paper_id The paper.
 * @param string $said     LEXBUNKER_TRIAL_IN or LEXBUNKER_TRIAL_OUT.
 * @return array|WP_Error The paper, as lexbunker_paper_row() gives it.
 */
function lexbunker_set_paper_trial( int $paper_id, string $said ) {
	if ( LEXBUNKER_PAPER !== get_post_type( $paper_id ) ) {
		return new WP_Error( 'lexbunker_no_paper', __( 'That paper is not in this case\'s folder.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	if ( LEXBUNKER_TRIAL_IN !== $said && LEXBUNKER_TRIAL_OUT !== $said ) {
		/* translators: %s: what was given. */
		return new WP_Error( 'lexbunker_trial_said', sprintf( __( 'A paper is put in the Trial set with "in" and taken out with "out". "%s" is neither.', 'lexbunker' ), $said ), array( 'status' => 400 ) );
	}
	$paper = lexbunker_paper_row( $paper_id );
	if ( null === $paper['trial'] ) {
		$why = $paper['mail'] || $paper['mail_of']
			? __( 'A mail message, or a PDF that came with one, is not put in the Trial set.', 'lexbunker' )
			: __( 'A federal case has no Trial set yet.', 'lexbunker' );
		return new WP_Error( 'lexbunker_no_trial_set', $why, array( 'status' => 400 ) );
	}
	if ( ( LEXBUNKER_TRIAL_IN === $said ) === lexbunker_trial_kind( $paper['paper_kind'] ) ) {
		delete_post_meta( $paper_id, LEXBUNKER_TRIAL_SET_KEY );
	} else {
		update_post_meta( $paper_id, LEXBUNKER_TRIAL_SET_KEY, $said );
	}
	return lexbunker_paper_row( $paper_id );
}

/**
 * Who may add a paper to the Trial set or take one out: a person, as for
 * setting a paper's kind (lexbunker_in_person()).
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_set_trial( $request = null ) {
	return lexbunker_in_person( $request, new WP_Error( 'lexbunker_trial_in_person', __( 'Only a person signed in to this site in a browser can add a paper to the Trial set or take one out. An application password may not.', 'lexbunker' ), array( 'status' => 403 ) ) );
}

/** Registers the route the screen adds a paper to the Trial set by, or takes one out. */
function lexbunker_register_trial_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/papers/(?P<id>\d+)/trial',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'lexbunker_can_set_trial',
			'callback'            => 'lexbunker_route_set_trial',
			'args'                => array(
				'id'    => array(
					'type'        => 'integer',
					'description' => 'The paper, by id.',
				),
				'trial' => array(
					'type'        => 'string',
					'required'    => true,
					'enum'        => array( LEXBUNKER_TRIAL_IN, LEXBUNKER_TRIAL_OUT ),
					'description' => '`in` to add the paper to the Trial set, `out` to take it out. A person\'s word is kept only where it differs from what the paper\'s kind gives.',
				),
			),
		)
	);
}

/**
 * Keeps what a person at the screen says of a paper's place in the Trial
 * set (lexbunker_set_paper_trial()), and answers with the paper as it now is.
 *
 * @param WP_REST_Request $request The request, with the paper's `id` and `trial`.
 * @return array{paper: array}|WP_Error
 */
function lexbunker_route_set_trial( WP_REST_Request $request ) {
	$paper = lexbunker_set_paper_trial( (int) $request['id'], (string) $request['trial'] );
	return is_wp_error( $paper ) ? $paper : array( 'paper' => $paper );
}

/**
 * The tool, by ability name, for lexbunker_tools() to offer with the rest.
 *
 * @param array $case The `case` property every tool takes.
 * @return array<string, array>
 */
function lexbunker_trial_tools( array $case ): array {
	return array(
		'lexbunker/trial' => array(
			'label'            => __( 'Trial set', 'lexbunker' ),
			'description'      => 'The papers of a case that a trial commonly rests on, each with its citation, `why` it is in, and `from`, where that came from. `orders`: every decision, order and judgment, and every order to show cause the court\'s type does not mark proposed, oldest first. `net_worth`: every statement of net worth, by party, each with its `status`: `latest`, the party\'s newest by filing day; `superseded`, with `superseded_by`; `same_day`, when the party filed more than one on its latest day and which came later is not known; `not_compared`, when who filed it or its day is not known; or `returned`, when the court\'s Document List marks it returned for correction, which supersedes nothing. `party` is who the paper is for and `party_from` says how that is known: `counsel` (the list\'s filer is written as counsel for a side), `pro-se` (the filer appears for themselves), `note` (the list\'s note names one side) or `filer`, when nothing better is known and the paper is grouped by whoever filed it, often counsel and not the party. `filer` is whoever filed it, as the court\'s list names them. `trial_papers`: trial exhibit lists, witness lists, stipulated facts, minutes and transcripts, by their kind, which says nothing of which hearing they are of. `exhibit_lists`: each trial exhibit list in the set, with its `party` and `status` (`latest`, `superseded` by that party\'s newer one, `same_day` or `not_compared`), and its `exhibits`, each line that begins as an exhibit does, with `label`, `description` as read, `page`, `cite` to that page, and `tie`: `person` (a person said which paper, which outranks the rest), `named` (the line names a document number), `suggested` (one order was filed on the day it gives, not a tie until a person confirms it) or `none`, with `tied_to`; `unread` counts lines that mention an exhibit and were not read, with their pages. A listed exhibit is not a received one, and many exhibits are never filed. `added`: papers a person put in at the screen. `taken_out`: papers a person took out at the screen, which stay out whatever their kind. What a paper is comes from the court\'s Document List, the name of the court\'s download, a transcript\'s pages, or a person (`from`: `list`, `name`, `pages` or `person`); no paper\'s words are read except an exhibit list\'s lines. A paper the list names that the folder lacks is listed from the list, with `in_folder` false and `received`, the day the court\'s system took it, in place of `filed`. `looked_in` says how far the court\'s Document List runs and what may lie past it: read it before taking the set as whole. The set is not a finding of what the court received, admitted or may consider, and an exhibit on a list is not a received one. A federal case has no Trial set yet, and is answered with `federal` true.',
			'input_schema'     => array(
				'type'       => 'object',
				'properties' => array(
					'case' => $case,
				),
				'default'    => array(),
			),
			'execute_callback' => 'lexbunker_tool_trial',
		),
	);
}

/**
 * The Trial set of a case.
 *
 * The answer holds `orders`, `net_worth`, `trial_papers`, `added` and
 * `taken_out` (and `exhibit_lists`, as lexbunker_exhibit_lists() gives them), each at most LEXBUNKER_TRIAL_LIMIT papers, each paper as
 * lexbunker_order_row() gives it with `why`, a sentence, and `from`, the
 * source of its kind (`list`, `name`, `pages`, `person`) or `person` for a
 * paper a person added or took out; a statement of net worth also has its
 * `status`, and `superseded_by` when it is superseded. `looked_in` has
 * `source` (`list`, `folder` or `none`), with `runs_to`, `latest` and
 * `past` for a list, and `say`. `say` is what the set is and is not, and
 * `more` is true when a part had more papers than it lists. A federal case
 * is answered with `federal` true, `say`, and the parts null.
 *
 * @param mixed $input The tool's input: `case` when the site holds more than one.
 * @return array|WP_Error
 */
function lexbunker_tool_trial( $input ) {
	$case = lexbunker_tool_case( $input );
	if ( is_wp_error( $case ) ) {
		return $case;
	}
	if ( 'pacer' === $case['court'] ) {
		return array_fill_keys( array_merge( array_keys( LEXBUNKER_TRIAL_GROUPS ), array( 'added', 'taken_out', 'looked_in', 'exhibit_lists' ) ), null ) + array(
			'federal' => true,
			'say'     => LEXBUNKER_TRIAL_FEDERAL,
			'more'    => false,
		);
	}
	$papers  = lexbunker_papers( $case['id'] );
	$listed  = lexbunker_court_list( $case['id'] );
	$entries = lexbunker_trial_entries( $papers, $listed );
	$parts   = array_fill_keys( array_merge( array_keys( LEXBUNKER_TRIAL_GROUPS ), array( 'added', 'taken_out' ) ), array() );
	$status  = lexbunker_net_worth_status( $case, $entries );
	foreach ( $entries as $entry ) {
		list( $in, $by ) = $entry['trial'];
		$kind            = $entry['kind'];
		if ( 'person' === $by ) {
			$part = $in ? 'added' : 'taken_out';
			$why  = $in
				? 'Added by a person at the screen.'
				: 'Taken out by a person at the screen, which keeps it out' . ( lexbunker_trial_kind( $kind ) ? ", though its kind, {$kind}, would put it in." : '.' );
			$from = 'person';
		} elseif ( $in ) {
			$part = (string) key( array_filter( LEXBUNKER_TRIAL_GROUPS, static fn ( array $kinds ): bool => in_array( $kind, $kinds, true ) ) );
			$why  = "Its kind is {$kind}, " . LEXBUNKER_KIND_SOURCE_SAYS[ $entry['source'] ] . '.';
			$from = $entry['source'];
		} else {
			continue;
		}
		$row = lexbunker_order_row( $case, $entry ) + array(
			'why'  => $why,
			'from' => $from,
		);
		if ( 'net-worth' === $kind && isset( $status[ (string) $entry['number'] ] ) ) {
			$party                                   = lexbunker_trial_party( $entry );
			$row['party']                            = $party['label'];
			$row['party_from']                       = $party['from'];
			list( $row['status'], $said, $by_later ) = $status[ (string) $entry['number'] ];
			$row['why']                              = 'net_worth' === $part ? "{$said} {$row['why']}" : $row['why'];
			if ( $by_later ) {
				$row['superseded_by'] = $by_later;
			}
		}
		$parts[ $part ][] = $row;
	}
	// The statements of net worth are read party by party, each filer's oldest first.
	usort( $parts['net_worth'], static fn ( array $a, array $b ): int => array( $a['party'] ?? '', $a['filed'] ?? $a['received'] ) <=> array( $b['party'] ?? '', $b['filed'] ?? $b['received'] ) );
	$more = false;
	foreach ( $parts as $part => $rows ) {
		$more           = $more || count( $rows ) > LEXBUNKER_TRIAL_LIMIT;
		$parts[ $part ] = array_slice( $rows, 0, LEXBUNKER_TRIAL_LIMIT );
	}
	return $parts + array(
		'exhibit_lists' => lexbunker_exhibit_lists( $case, $entries ),
		'looked_in'     => lexbunker_trial_looked_in( $case, $entries, $listed ),
		'federal'       => false,
		'say'           => LEXBUNKER_TRIAL_SAYS,
		'more'          => $more,
	);
}

/**
 * Each paper that could be in the Trial set, oldest first: every document
 * number once, as the orders tool reads them (lexbunker_order_entries()),
 * then the folder's papers with no number. Each has its `kind` and its
 * `source`, and `trial`, as lexbunker_trial_of() gives it. A held paper's
 * kind is its own, a person's choice among it; a number only the court's
 * list names takes the list's type, and no person can have said anything
 * of it.
 *
 * @param array $papers The case's papers, as lexbunker_papers() gives them.
 * @param array $listed The court's list, as lexbunker_court_list() gives it.
 * @return list<array> Each as lexbunker_order_entries() gives it, with `kind`, `source` and `trial`.
 */
function lexbunker_trial_entries( array $papers, array $listed ): array {
	$loose = array_filter( $papers, static fn ( array $paper ): bool => null === $paper['number'] && null !== $paper['trial'] );
	$all   = lexbunker_order_entries( $papers, $listed );
	foreach ( $loose as $paper ) {
		$all[] = array(
			'number' => null,
			'title'  => $paper['title'],
			'day'    => $paper['filed'],
			'motion' => $paper['motion'],
			'status' => '',
			'filer'  => $paper['filer'],
			'paper'  => $paper,
			'list'   => null,
		);
	}
	$entries = array();
	foreach ( $all as $entry ) {
		$paper = $entry['paper'];
		if ( $paper ) {
			if ( null === $paper['trial'] ) {
				continue;
			}
			$entry += array(
				'kind'   => $paper['paper_kind'],
				'source' => $paper['kind_source'],
				'trial'  => array( $paper['trial'], $paper['trial_source'] ),
			);
		} else {
			$kind   = lexbunker_type_kind( $entry['title'] );
			$entry += array(
				'kind'   => $kind,
				'source' => 'list',
				'trial'  => lexbunker_trial_kind( $kind ) ? array( true, 'kind' ) : array( false, '' ),
			);
		}
		$entries[] = $entry;
	}
	return $entries;
}

/** The sides a party is told by, as the court's Document List words them, each by the word a filer or a note uses. */
const LEXBUNKER_TRIAL_SIDES = 'Plaintiff|Defendant|Petitioner|Respondent|Third-Party Plaintiff|Third-Party Defendant|Claimant|Appellant|Appellee';

/**
 * The party a paper is for, as far as the court's Document List says, and
 * where that was read. In order: a filer written as counsel for a side
 * ("Doe, Alex (Attorney for Plaintiff)"); a filer who appears for
 * themselves ("Roe, Jane (Pro Se)"), who is then the party; a note under the
 * type that names exactly one side. Nothing else is read: a paper's words
 * are not, and a name is not matched to the caption. When none of these
 * says, the party is the filer, and `from` says so, because the filer is
 * often the lawyer.
 *
 * @param array $entry The paper, as lexbunker_trial_entries() gives it.
 * @return array{key: string, label: string, from: string} `from` is `counsel`, `pro-se`, `note` or `filer`; `key` groups the party's papers.
 */
function lexbunker_trial_party( array $entry ): array {
	$filer = trim( (string) $entry['filer'] );
	if ( preg_match( '/\(\s*(?:Attorney|Counsel|Lawyer)\s+for\s+(?:the\s+)?(' . LEXBUNKER_TRIAL_SIDES . ')\s*\)/i', $filer, $m ) ) {
		return array(
			'key'   => strtolower( $m[1] ),
			'label' => ucfirst( strtolower( $m[1] ) ),
			'from'  => 'counsel',
		);
	}
	if ( preg_match( '/^(.*?)\s*\(\s*Pro Se\s*\)/i', $filer, $m ) && '' !== trim( $m[1] ) ) {
		return array(
			'key'   => 'pro-se:' . strtolower( trim( $m[1] ) ),
			'label' => trim( $m[1] ),
			'from'  => 'pro-se',
		);
	}
	$note = (string) ( $entry['list']['note'] ?? '' );
	if ( preg_match_all( '/\b(' . LEXBUNKER_TRIAL_SIDES . ')\b/i', $note, $m ) && 1 === count( array_unique( array_map( 'strtolower', $m[1] ) ) ) ) {
		return array(
			'key'   => strtolower( $m[1][0] ),
			'label' => ucfirst( strtolower( $m[1][0] ) ),
			'from'  => 'note',
		);
	}
	return array(
		'key'   => 'filer:' . strtolower( $filer ),
		'label' => $filer,
		'from'  => 'filer',
	);
}

/**
 * The standing of each statement of net worth, by document number, filer
 * by filer: the latest by filing day, the ones it supersedes, and those
 * that cannot be compared. A statement a person took out is still a filing,
 * so it still supersedes and is superseded: taking out the latest does not
 * make an older one the latest. One the court's list marks returned for
 * correction supersedes nothing, nor does one with no day or whose party and filer are both unknown.
 *
 * @param array $case    The case, as lexbunker_case_row() gives it.
 * @param array $entries Its papers, as lexbunker_trial_entries() gives them.
 * @return array<string, array{0: string, 1: string, 2: list<string>}> The status, a sentence, and the citations of what supersedes it.
 */
function lexbunker_net_worth_status( array $case, array $entries ): array {
	$status = array();
	$filers = array();
	foreach ( $entries as $entry ) {
		if ( 'net-worth' !== $entry['kind'] || null === $entry['number'] ) {
			continue;
		}
		$at    = (string) $entry['number'];
		$party = lexbunker_trial_party( $entry );
		if ( LEXBUNKER_ORDERS_RETURNED === $entry['status'] ) {
			$status[ $at ] = array( 'returned', 'The court\'s Document List marks it returned for correction, so it supersedes nothing.', array() );
		} elseif ( '' === $entry['filer'] && 'note' !== $party['from'] ) {
			$status[ $at ] = array( 'not_compared', 'Who filed it is not known, so it is not compared with any other; only the court\'s Document List names a filer.', array() );
		} elseif ( '' === $entry['day'] ) {
			$status[ $at ] = array( 'not_compared', 'It has no filing day, so it is not compared with any other.', array() );
		} else {
			$filers[ $party['key'] ]['label']                   = in_array( $party['from'], array( 'counsel', 'note' ), true ) ? 'the ' . strtolower( $party['label'] ) : $party['label'];
			$filers[ $party['key'] ]['days'][ $entry['day'] ][] = $at;
		}
	}
	$cite = static fn ( string $at ): string => lexbunker_cite( $case['court'], $at );
	foreach ( $filers as $one ) {
		$filer = $one['label'];
		$days  = $one['days'];
		krsort( $days );
		$latest = array_shift( $days );
		foreach ( $latest as $at ) {
			$others        = array_map( $cite, array_values( array_diff( $latest, array( $at ) ) ) );
			$status[ $at ] = $others
				? array( 'same_day', sprintf( '%s filed another statement of net worth the same day, %s, and which came later is not known.', ucfirst( $filer ), implode( ', ', $others ) ), array() )
				: array( 'latest', "The latest statement of net worth {$filer} filed, by filing day.", array() );
		}
		foreach ( $days ? array_merge( ...array_values( $days ) ) : array() as $at ) {
			$status[ $at ] = array( 'superseded', sprintf( 'Superseded: %s filed a later statement of net worth, %s.', $filer, implode( ', ', array_map( $cite, $latest ) ) ), array_map( $cite, $latest ) );
		}
	}
	return $status;
}

/**
 * What the Trial set rests on: how far the court's Document List runs and
 * what may lie past it, or that there is no list to rest on.
 *
 * @param array $case    The case, as lexbunker_case_row() gives it.
 * @param array $entries Its papers, as lexbunker_trial_entries() gives them.
 * @param array $listed  The court's list, as lexbunker_court_list() gives it.
 * @return array{source: string, say: string, runs_to?: int, latest?: string, past?: int}
 */
function lexbunker_trial_looked_in( array $case, array $entries, array $listed ): array {
	if ( 'nyscef' !== $case['court'] ) {
		return array(
			'source' => 'none',
			'say'    => 'This case\'s papers are not known to be from NYSCEF, so no court\'s type gives them a kind: only a transcript, told by its pages, and a paper a person said is of a kind can be in the set by its kind.',
		);
	}
	if ( ! $listed ) {
		return array(
			'source' => 'folder',
			'say'    => 'The folder holds no Document List from the court, so a paper\'s kind comes only from the name of the court\'s download, which cuts long types short and may give none: an order, a statement of net worth or a trial paper may be missing here. Save the Document List from NYSCEF as a PDF into the case\'s folder and read the folder again.',
		);
	}
	list( $runs_to, $latest ) = lexbunker_list_runs( $listed );
	$past                     = count( array_filter( $entries, static fn ( array $entry ): bool => null !== $entry['paper'] && null !== $entry['number'] && lexbunker_number_parts( $entry['number'] )[0] > $runs_to ) );
	return array(
		'source'  => 'list',
		'runs_to' => $runs_to,
		'latest'  => $latest,
		'past'    => $past,
		'say'     => sprintf(
			'The court\'s Document List runs to %s%s and knows nothing filed after it. %sTrial papers may lie past it: a paper filed since the list was saved is here only if its download is in the folder and its name gives its kind. Save the list from NYSCEF again to bring it up to date.',
			lexbunker_cite( $case['court'], $runs_to ),
			'' === $latest ? '' : ", its newest entry dated {$latest},",
			$past ? sprintf( 'The folder holds %s numbered past it, whose kinds come only from their downloads\' names, which cut long types short and may give none. ', 1 === $past ? 'one paper' : "{$past} papers" ) : ''
		),
	);
}
