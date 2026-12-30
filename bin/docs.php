<?php
/**
 * The documentation, made from the code: `wp eval-file` this inside any
 * WordPress that has the plugin active, and it writes docs/ again.
 *
 *   wp eval-file wp-content/plugins/lexbunker/bin/docs.php
 *   node bin/docs.mjs        # the same, in a throwaway WordPress it boots and stops
 *
 * Nothing in the pages is written here. The words come from the docblocks
 * and comments of lexbunker.php, includes/ and assets/, read with
 * token_get_all(), and from what WordPress and WP-CLI say is registered:
 * the commands, the abilities, the REST routes, the post type, the taxonomy
 * and the meta keys. Where a page has a hole, the code lacks a comment, and
 * the build names it. The pages are the same wherever they are made: no
 * dates, no paths of this computer, and the site's address is always
 * LEXBUNKER_DOCS_SITE.
 *
 * bin/scorecard.php loads this file as a library (LEXBUNKER_DOCS_LIBRARY)
 * to check that the committed pages are the ones the code now gives.
 */

/** The address a site has in the pages, whatever site made them. */
const LEXBUNKER_DOCS_SITE = 'https://example.test';

/** The command that makes the pages, as each page's first line names it. */
const LEXBUNKER_DOCS_COMMAND = 'node bin/docs.mjs';

/** The pages in docs/ a person writes: the build leaves them as they are, and never counts them stale. */
const LEXBUNKER_DOCS_WRITTEN_BY_HAND = array( 'accessibility.md' );

/**
 * Every page, by its path inside docs/, and every hole: a thing the code
 * registers or declares without saying what it is.
 *
 * @param string $plugin The plugin's folder.
 * @return array{pages: array<string, string>, holes: list<string>}
 */
function lexbunker_docs_build( string $plugin ): array {
	$holes = array();
	$php   = array();
	foreach ( array_merge( array( $plugin . '/lexbunker.php' ), (array) glob( $plugin . '/includes/*.php' ) ) as $path ) {
		$php[ substr( $path, strlen( $plugin ) + 1 ) ] = lexbunker_docs_read_php( $path );
	}
	// The main file's header begins with the fields WordPress reads (Plugin Name and the rest); what the plugin says of itself follows them.
	$php['lexbunker.php']['header'] = trim( (string) substr( $php['lexbunker.php']['header'], (int) strpos( $php['lexbunker.php']['header'], "\n\n" ) ) );
	$js                             = array();
	foreach ( (array) glob( $plugin . '/assets/*.js' ) as $path ) {
		$js[ substr( $path, strlen( $plugin ) + 1 ) ] = lexbunker_docs_read_js( $path );
	}
	ksort( $js );

	// Every declared thing by name, so a page about what is registered can quote the docblock of the function behind it.
	$said = array();
	foreach ( $php as $file => $source ) {
		if ( '' === $source['header'] ) {
			$holes[] = "{$file} has no header comment.";
		}
		foreach ( $source['items'] as $item ) {
			$said[ $item['name'] ] = $item['doc'];
			if ( '' === $item['doc']['text'] ) {
				$holes[] = "The {$item['kind']} {$item['name']} in {$file} has no description.";
			}
			foreach ( lexbunker_docs_return_holes( $item ) as $hole ) {
				$holes[] = "{$hole} ({$file})";
			}
		}
	}
	foreach ( $js as $file => $source ) {
		if ( '' === $source['header'] ) {
			$holes[] = "{$file} has no header comment.";
		}
		foreach ( $source['exports'] as $export ) {
			if ( '' === $export['doc'] ) {
				$holes[] = "The export {$export['name']} of {$file} has no comment.";
			}
		}
	}

	$pages = array(
		'cli.md'       => lexbunker_docs_cli_page( $holes ),
		'mcp-tools.md' => lexbunker_docs_tools_page( $said, $holes ),
		'rest.md'      => lexbunker_docs_rest_page( $said, $holes ),
		'data.md'      => lexbunker_docs_data_page( $said, $php['includes/record.php']['header'] ?? '', $holes ),
		'hooks.md'     => lexbunker_docs_hooks_page( $php, $holes ),
	);
	$files = array();
	foreach ( $php as $file => $source ) {
		$page           = 'reference/php/' . basename( $file, '.php' ) . '.md';
		$pages[ $page ] = lexbunker_docs_php_page( $file, $source );
		$files[ $page ] = array( $file, $source['header'] );
	}
	foreach ( $js as $file => $source ) {
		$page           = 'reference/js/' . basename( $file, '.js' ) . '.md';
		$pages[ $page ] = lexbunker_docs_js_page( $file, $source );
		$files[ $page ] = array( $file, $source['header'] );
	}
	$pages = array( 'reference/README.md' => lexbunker_docs_reference_page( $php, $js, $pages ) ) + $pages;
	$pages = array( 'README.md' => lexbunker_docs_index_page( $plugin, $php['lexbunker.php']['header'], $pages, $files ) ) + $pages;
	return array(
		'pages' => $pages,
		'holes' => $holes,
	);
}

/**
 * Writes the pages into a folder, and takes out of it any page of an
 * earlier build that this one did not make (the pages written by hand stay).
 *
 * @param string                $folder The docs folder.
 * @param array<string, string> $pages  Each page by its path inside the folder.
 */
function lexbunker_docs_write( string $folder, array $pages ): void {
	// phpcs:disable WordPress.WP.AlternativeFunctions -- a build tool, run from the command line.
	foreach ( $pages as $path => $page ) {
		if ( ! is_dir( dirname( "{$folder}/{$path}" ) ) ) {
			mkdir( dirname( "{$folder}/{$path}" ), 0755, true );
		}
		file_put_contents( "{$folder}/{$path}", $page );
	}
	foreach ( lexbunker_docs_written( $folder ) as $path ) {
		if ( ! isset( $pages[ $path ] ) ) {
			unlink( "{$folder}/{$path}" );
		}
	}
	// phpcs:enable
}

/**
 * The pages a docs folder holds now, by their paths inside it.
 *
 * @return list<string>
 */
function lexbunker_docs_written( string $folder ): array {
	if ( ! is_dir( $folder ) ) {
		return array();
	}
	$paths = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$path = substr( $file->getPathname(), strlen( $folder ) + 1 );
		if ( 'md' === $file->getExtension() && ! in_array( $path, LEXBUNKER_DOCS_WRITTEN_BY_HAND, true ) ) {
			$paths[] = $path;
		}
	}
	sort( $paths );
	return $paths;
}

/* ---- Reading the code ---- */

/**
 * What a PHP file declares, in the file's order: its header comment, then
 * each constant, function, class, method and hook with its docblock.
 *
 * A docblock belongs to the next thing declared in the same statement, so a
 * filter's docblock may stand before the `if` that applies it.
 *
 * @return array{header: array{text: string, tags: list<array>}|string, items: list<array{kind: string, name: string, code: string, doc: array, return?: string}>}
 */
function lexbunker_docs_read_php( string $path ): array {
	$tokens = token_get_all( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$count  = count( $tokens );
	$header = null;
	$doc    = '';
	$depth  = 0;
	$class  = '';
	$inside = -1;
	$items  = array();
	$text   = static fn ( $token ): string => is_array( $token ) ? $token[1] : $token;
	// The source from one token up to, not including, the first of the given characters.
	$until = static function ( int $from, array $ends ) use ( $tokens, $count, $text ): string {
		$code = '';
		for ( $i = $from; $i < $count && ! in_array( $tokens[ $i ], $ends, true ); $i++ ) {
			$code .= $text( $tokens[ $i ] );
		}
		return trim( (string) preg_replace( '/\s+/', ' ', $code ) );
	};
	// The source of a call, from its name to the bracket that closes it.
	$call = static function ( int $from ) use ( $tokens, $count, $text ): string {
		$code = '';
		$open = 0;
		for ( $i = $from; $i < $count; $i++ ) {
			$code .= $text( $tokens[ $i ] );
			$open += '(' === $tokens[ $i ] ? 1 : ( ')' === $tokens[ $i ] ? -1 : 0 );
			if ( ')' === $tokens[ $i ] && 0 === $open ) {
				break;
			}
		}
		return trim( (string) preg_replace( '/\s+/', ' ', $code ) );
	};
	// The next token that is not white space, from a place on.
	$next = static function ( int $from ) use ( $tokens, $count ): int {
		for ( $i = $from; $i < $count; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) || T_WHITESPACE !== $tokens[ $i ][0] ) {
				return $i;
			}
		}
		return $count - 1;
	};
	foreach ( $tokens as $i => $token ) {
		$id = is_array( $token ) ? $token[0] : $token;
		if ( T_DOC_COMMENT === $id ) {
			$doc = $token[1];
			if ( null === $header ) {
				$header = $doc;
			}
			continue;
		}
		if ( T_WHITESPACE === $id || T_OPEN_TAG === $id ) {
			continue;
		}
		// Whatever comes first that is not a comment: a file whose first docblock is further down has no header.
		$header ??= '';
		if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
			++$depth;
			$doc = '';
		} elseif ( '}' === $id ) {
			--$depth;
			$doc = '';
			if ( $depth === $inside ) {
				$class  = '';
				$inside = -1;
			}
		} elseif ( ';' === $id ) {
			$doc = '';
		} elseif ( T_CLASS === $id && T_STRING === $tokens[ $next( $i + 1 ) ][0] ) {
			$class   = $tokens[ $next( $i + 1 ) ][1];
			$inside  = $depth;
			$items[] = array(
				'kind' => 'class',
				'name' => $class,
				'code' => 'class ' . $class,
				'doc'  => lexbunker_docs_docblock( $doc ),
			);
		} elseif ( T_CONST === $id && 0 === $depth ) {
			$items[] = array(
				'kind' => 'constant',
				'name' => $tokens[ $next( $i + 1 ) ][1],
				'code' => $until( $i, array( ';' ) ) . ';',
				'doc'  => lexbunker_docs_docblock( $doc ),
			);
		} elseif ( T_FUNCTION === $id && T_STRING === $tokens[ $next( $i + 1 ) ][0] && ( 0 === $depth || '' !== $class ) ) {
			$name = $tokens[ $next( $i + 1 ) ][1];
			// A method's signature begins at its visibility.
			$from = $i;
			while ( $from > 0 && in_array( $tokens[ $from - 1 ][0], array( T_WHITESPACE, T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC ), true ) ) {
				--$from;
			}
			// The declared return type: what follows the colon after the parameter list's closing bracket.
			$at   = $next( $i + 2 );
			$open = 0;
			for ( ; $at < $count; $at++ ) {
				$open += '(' === $tokens[ $at ] ? 1 : ( ')' === $tokens[ $at ] ? -1 : 0 );
				if ( 0 === $open && ')' === $tokens[ $at ] ) {
					break;
				}
			}
			$colon   = $next( $at + 1 );
			$items[] = array(
				'kind'   => '' === $class ? 'function' : 'method',
				'name'   => '' === $class ? $name : "{$class}::{$name}",
				'code'   => $until( $from, array( '{' ) ),
				'doc'    => lexbunker_docs_docblock( $doc ),
				'return' => ':' === $tokens[ $colon ] ? str_replace( ' ', '', $until( $colon + 1, array( '{', ';' ) ) ) : '',
			);
		} elseif ( T_STRING === $id && in_array( $token[1], array( 'apply_filters', 'do_action' ), true ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $next( $next( $i + 1 ) + 1 ) ][0] ) {
			$items[] = array(
				'kind' => 'apply_filters' === $token[1] ? 'filter' : 'action',
				'name' => trim( $tokens[ $next( $next( $i + 1 ) + 1 ) ][1], '\'"' ),
				'code' => $call( $i ),
				'doc'  => lexbunker_docs_docblock( $doc ),
			);
		}
	}
	return array(
		'header' => lexbunker_docs_docblock( (string) $header )['text'],
		'items'  => $items,
	);
}

/**
 * A docblock as its words and its tags. The words are what stands before
 * the first tag, without the comment's stars; a tag is its name, the type
 * and the variable it gives, and what it says, with the lines that continue
 * it.
 *
 * @return array{text: string, tags: list<array{tag: string, type: string, name: string, text: string}>}
 */
function lexbunker_docs_docblock( string $comment ): array {
	$lines = array();
	foreach ( explode( "\n", trim( (string) preg_replace( '/^\/\*\*|\*\/$/', '', trim( $comment ) ) ) ) as $line ) {
		$lines[] = rtrim( (string) preg_replace( '/^\s*\*( |$)/', '', $line ) );
	}
	$text = array();
	$tags = array();
	foreach ( $lines as $line ) {
		if ( preg_match( '/^@(\w+)\s*(.*)$/', $line, $m ) ) {
			$tags[] = array(
				'tag'  => $m[1],
				'rest' => $m[2],
			);
		} elseif ( $tags ) {
			$tags[ count( $tags ) - 1 ]['rest'] .= ' ' . trim( $line );
		} else {
			$text[] = $line;
		}
	}
	foreach ( $tags as $at => $tag ) {
		list( $type, $rest ) = lexbunker_docs_type( $tag['rest'] );
		$name                = '';
		if ( 'param' === $tag['tag'] && preg_match( '/^(\.\.\.)?\$?[\w.]+/', $rest, $m ) ) {
			$name = $m[0];
			$rest = trim( substr( $rest, strlen( $name ) ) );
		}
		$tags[ $at ] = array(
			'tag'  => $tag['tag'],
			'type' => $type,
			'name' => $name,
			'text' => $rest,
		);
	}
	return array(
		'text' => trim( implode( "\n", $text ) ),
		'tags' => $tags,
	);
}

/**
 * The type a tag begins with and what follows it. A type may hold spaces
 * inside its brackets (`array{id: int, name: string}`), so it ends at the
 * first space outside them.
 *
 * @return array{string, string}
 */
function lexbunker_docs_type( string $rest ): array {
	$open   = 0;
	$length = strlen( $rest );
	for ( $i = 0; $i < $length; $i++ ) {
		$char = $rest[ $i ];
		if ( false !== strpos( '{<(', $char ) ) {
			++$open;
		} elseif ( false !== strpos( '}>)', $char ) ) {
			--$open;
		} elseif ( ' ' === $char && 0 === $open ) {
			break;
		}
	}
	return array( substr( $rest, 0, $i ), trim( substr( $rest, $i ) ) );
}

/**
 * What a script module says of itself: the comment at its head, and each
 * thing it exports with the comment above it.
 *
 * @return array{header: string, exports: list<array{name: string, code: string, doc: string}>}
 */
function lexbunker_docs_read_js( string $path ): array {
	$source  = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$header  = preg_match( '/^\s*(\/\*\*.*?\*\/)/s', $source, $m ) ? lexbunker_docs_docblock( $m[1] )['text'] : '';
	$exports = array();
	preg_match_all( '/(\/\*\*(?:(?!\*\/).)*\*\/\n)?^export\s+(async\s+)?(function|const|let)\s+(\w+)\s*(?:=\s*(async\s+)?(\([^\n]*\))\s*=>|(\([^\n]*\))\s*\{)?/ms', $source, $found, PREG_SET_ORDER );
	foreach ( $found as $m ) {
		$args      = $m[6] ?? '';
		$args      = '' !== $args ? $args : ( $m[7] ?? '' );
		$async     = '' !== ( $m[2] ?? '' ) || '' !== ( $m[5] ?? '' );
		$exports[] = array(
			'name' => $m[4],
			'code' => ( $async ? 'async ' : '' ) . $m[4] . $args,
			'doc'  => '' === $m[1] ? '' : lexbunker_docs_docblock( $m[1] )['text'],
			'tags' => '' === $m[1] ? array() : lexbunker_docs_docblock( $m[1] )['tags'],
		);
	}
	return array(
		'header'  => $header,
		'exports' => $exports,
	);
}

/* ---- Writing Markdown ---- */

/** The line every page begins with, and its title. */
function lexbunker_docs_head( string $title ): string {
	return '_Generated from the code by `' . LEXBUNKER_DOCS_COMMAND . "`. To change this page, change the comment in the code and run it again._\n\n# {$title}\n\n";
}

/**
 * A comment's words as Markdown: as written, except that what Markdown
 * would take for markup outside a code span is escaped.
 */
function lexbunker_docs_prose( string $text ): string {
	$pieces = preg_split( '/(`[^`]*`)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	foreach ( $pieces as $at => $piece ) {
		if ( '' === $piece || '`' !== $piece[0] ) {
			$pieces[ $at ] = str_replace( array( '<', '*' ), array( '&lt;', '\\*' ), $piece );
		}
	}
	return implode( '', $pieces );
}

/** The first sentence of a comment, on one line. */
function lexbunker_docs_summary( string $text ): string {
	$flat = trim( (string) preg_replace( '/\s+/', ' ', (string) strtok( str_replace( "\n\n", "\0", $text ), "\0" ) ) );
	return preg_match( '/^.*?\.(?=\s+[A-Z"`]|$)/', $flat, $m ) ? $m[0] : $flat;
}

/** Words as one cell of a table: on one line, its bars escaped. */
function lexbunker_docs_cell( string $text ): string {
	return str_replace( '|', '\\|', trim( (string) preg_replace( '/\s+/', ' ', $text ) ) );
}

/**
 * A table.
 *
 * @param list<string>       $heads The column headings.
 * @param list<list<string>> $rows  The rows, a cell per column.
 */
function lexbunker_docs_table( array $heads, array $rows ): string {
	$line = static fn ( array $cells ): string => '| ' . implode( ' | ', array_map( 'lexbunker_docs_cell', $cells ) ) . " |\n";
	return $line( $heads ) . $line( array_fill( 0, count( $heads ), '---' ) ) . implode( '', array_map( $line, $rows ) ) . "\n";
}

/** A value as code in a sentence or a cell; nothing for no value. */
function lexbunker_docs_code( $value ): string {
	if ( null === $value || '' === $value ) {
		return '';
	}
	return '`' . ( is_string( $value ) ? $value : wp_json_encode( $value, JSON_UNESCAPED_SLASHES ) ) . '`';
}

/**
 * A docblock's tags as a list: each parameter with its type and what it is,
 * then what is returned.
 *
 * @param list<array{tag: string, type: string, name: string, text: string}> $tags The tags.
 */
function lexbunker_docs_tags( array $tags ): string {
	$out = '';
	foreach ( $tags as $tag ) {
		if ( 'param' === $tag['tag'] ) {
			$out .= '- `' . trim( "{$tag['type']} {$tag['name']}" ) . '`' . ( '' === $tag['text'] ? '' : ': ' . lexbunker_docs_prose( $tag['text'] ) ) . "\n";
		} elseif ( 'return' === $tag['tag'] ) {
			$out .= '- Returns `' . $tag['type'] . '`' . ( '' === $tag['text'] ? '' : ': ' . lexbunker_docs_prose( $tag['text'] ) ) . "\n";
		}
	}
	return '' === $out ? '' : $out . "\n";
}

/** The heading a PHP item has on its file's page. */
function lexbunker_docs_php_heading( array $item ): string {
	return ( 'class' === $item['kind'] ? 'class ' : '' ) . $item['name'] . ( in_array( $item['kind'], array( 'function', 'method' ), true ) ? '()' : '' );
}

/**
 * The anchor each heading of a page gets, as GitHub makes them: the heading
 * in lower case with everything but letters, digits, hyphens and
 * underscores taken out and each space made a hyphen, and a number added to
 * the second heading with the same anchor and each after it.
 *
 * @param string $page The page's Markdown.
 * @return array<string, list<string>> Each heading's words, with an anchor for each time it occurs.
 */
function lexbunker_docs_anchors( string $page ): array {
	$anchors = array();
	$taken   = array();
	$fenced  = false;
	foreach ( explode( "\n", $page ) as $line ) {
		if ( str_starts_with( $line, '```' ) ) {
			$fenced = ! $fenced;
		} elseif ( ! $fenced && preg_match( '/^#{1,6} (.+)$/', $line, $m ) ) {
			$slug            = str_replace( ' ', '-', (string) preg_replace( '/[^a-z0-9 _-]/', '', strtolower( trim( $m[1] ) ) ) );
			$count           = $taken[ $slug ] ?? 0;
			$taken[ $slug ]  = $count + 1;
			$anchors[ $m[1] ][] = 0 === $count ? $slug : "{$slug}-{$count}";
		}
	}
	return $anchors;
}

/**
 * The function index: every function, method, constant and class of the PHP
 * files and every export of the script modules, by name, each with the first
 * sentence of its comment and a link to its entry on the page of its file.
 *
 * @param array<string, array> $php   What lexbunker_docs_read_php() read from each PHP file.
 * @param array<string, array> $js    What lexbunker_docs_read_js() read from each module.
 * @param array<string, string> $pages The pages made so far, by path.
 */
function lexbunker_docs_reference_page( array $php, array $js, array $pages ): string {
	$entries = array();
	foreach ( $php as $file => $source ) {
		$page    = 'reference/php/' . basename( $file, '.php' ) . '.md';
		$anchors = lexbunker_docs_anchors( $pages[ $page ] ?? lexbunker_docs_php_page( $file, $source ) );
		foreach ( $source['items'] as $item ) {
			if ( ! in_array( $item['kind'], array( 'function', 'method', 'constant', 'class' ), true ) ) {
				continue;
			}
			$heading   = lexbunker_docs_php_heading( $item );
			$entries[] = array( $item['name'], $heading, $file, substr( $page, strlen( 'reference/' ) ), array_shift( $anchors[ $heading ] ), $item['doc']['text'] );
		}
	}
	foreach ( $js as $file => $source ) {
		$page    = 'reference/js/' . basename( $file, '.js' ) . '.md';
		$anchors = lexbunker_docs_anchors( $pages[ $page ] ?? lexbunker_docs_js_page( $file, $source ) );
		foreach ( $source['exports'] as $export ) {
			$entries[] = array( $export['name'], $export['name'], $file, substr( $page, strlen( 'reference/' ) ), array_shift( $anchors[ $export['name'] ] ), $export['doc'] );
		}
	}
	usort( $entries, static fn ( array $a, array $b ): int => strcasecmp( $a[0], $b[0] ) ?: strcmp( $a[2], $b[2] ) );
	$out  = lexbunker_docs_head( 'Index' );
	$out .= "Every function, method, constant and class of the PHP files and every export of the script modules, by name. A name links to its entry on the page of its file.\n\n";
	$rows = array();
	foreach ( $entries as list( $name, $heading, $file, $page, $anchor, $doc ) ) {
		$rows[] = array( "[`{$heading}`]({$page}#{$anchor})", $file, lexbunker_docs_prose( lexbunker_docs_summary( $doc ) ) );
	}
	return $out . lexbunker_docs_table( array( 'Name', 'File', 'What it is' ), $rows );
}

/**
 * What is wrong with the return of a function's docblock: a declared return
 * type (other than void) with no `@return` tag, or a tag whose type cannot
 * be the declared one.
 *
 * @param array $item A function or method as lexbunker_docs_read_php() read it.
 * @return list<string> Each fault, as a sentence.
 */
function lexbunker_docs_return_holes( array $item ): array {
	$declared = (string) ( $item['return'] ?? '' );
	if ( ! in_array( $item['kind'], array( 'function', 'method' ), true ) || '' === $declared || in_array( strtolower( $declared ), array( 'void', 'never' ), true ) ) {
		return array();
	}
	$tag = null;
	foreach ( $item['doc']['tags'] as $candidate ) {
		if ( 'return' === $candidate['tag'] ) {
			$tag = $candidate;
			break;
		}
	}
	if ( null === $tag ) {
		return array( "The {$item['kind']} {$item['name']} is declared to return {$declared} but its docblock has no @return tag." );
	}
	if ( ! lexbunker_docs_return_agrees( $declared, $tag['type'] ) ) {
		return array( "The @return of the {$item['kind']} {$item['name']} says {$tag['type']}, but it is declared to return {$declared}." );
	}
	return array();
}

/**
 * Whether a `@return` type can be what a function is declared to return. It
 * is lenient on purpose: a type it does not know is taken as a class, an
 * integer as a float, and a docblock that is narrower than the declaration
 * as right. It says no only when a type of the tag cannot be any type of
 * the declaration.
 *
 * @param string $declared The return type in the signature.
 * @param string $tagged   The type in the `@return` tag.
 */
function lexbunker_docs_return_agrees( string $declared, string $tagged ): bool {
	$tagged = trim( $tagged );
	if ( '' === $tagged || str_contains( $tagged, '(' ) || str_contains( $tagged, ' ' ) && ! preg_match( '/[<{]/', $tagged ) ) {
		return true;
	}
	$allowed = array();
	foreach ( lexbunker_docs_type_members( $declared ) as $member ) {
		$allowed = array_merge( $allowed, lexbunker_docs_type_kinds( $member ) );
	}
	if ( in_array( 'mixed', $allowed, true ) ) {
		return true;
	}
	foreach ( lexbunker_docs_type_members( $tagged ) as $member ) {
		if ( ! array_intersect( lexbunker_docs_type_kinds( $member ), $allowed ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The members of a type, split at its `|` outside brackets, with `?T` as T
 * and null.
 *
 * @return list<string>
 */
function lexbunker_docs_type_members( string $type ): array {
	$members = array();
	$open    = 0;
	$member  = '';
	foreach ( str_split( $type ) as $char ) {
		$open += false !== strpos( '<{([', $char ) ? 1 : ( false !== strpos( '>})]', $char ) ? -1 : 0 );
		if ( '|' === $char && 0 === $open ) {
			$members[] = $member;
			$member    = '';
		} else {
			$member .= $char;
		}
	}
	$members[] = $member;
	$out       = array();
	foreach ( $members as $member ) {
		$member = trim( $member );
		if ( str_starts_with( $member, '?' ) ) {
			$out[]  = 'null';
			$member = substr( $member, 1 );
		}
		$out[] = $member;
	}
	return $out;
}

/**
 * What a single type can be, in the few kinds the check tells apart: array,
 * string, int, float, bool, null, object, mixed and the few others PHP
 * has. A class, `self` and `static` are objects.
 *
 * @return list<string>
 */
function lexbunker_docs_type_kinds( string $member ): array {
	$name = strtolower( ltrim( (string) preg_replace( '/[<{\[].*$/s', '', $member ), '\\' ) );
	if ( str_ends_with( $member, '[]' ) ) {
		return array( 'array' );
	}
	if ( preg_match( '/^[\'"]/', $name ) || str_ends_with( $name, '-string' ) ) {
		return array( 'string' );
	}
	if ( preg_match( '/^-?\d+$/', $name ) || str_ends_with( $name, '-int' ) ) {
		return array( 'int', 'float' );
	}
	$kinds = array(
		'array'     => array( 'array' ),
		'list'      => array( 'array' ),
		'non-empty-array' => array( 'array' ),
		'non-empty-list'  => array( 'array' ),
		'iterable'  => array( 'array', 'object' ),
		'callable'  => array( 'string', 'array', 'object' ),
		'string'    => array( 'string' ),
		'int'       => array( 'int', 'float' ),
		'integer'   => array( 'int', 'float' ),
		'float'     => array( 'int', 'float' ),
		'double'    => array( 'int', 'float' ),
		'numeric'   => array( 'int', 'float', 'string' ),
		'array-key' => array( 'int', 'string' ),
		'scalar'    => array( 'int', 'float', 'string', 'bool' ),
		'bool'      => array( 'bool' ),
		'boolean'   => array( 'bool' ),
		'true'      => array( 'bool' ),
		'false'     => array( 'bool' ),
		'null'      => array( 'null' ),
		'void'      => array( 'void' ),
		'never'     => array( 'void' ),
		'resource'  => array( 'resource' ),
		'mixed'     => array( 'mixed' ),
	);
	return $kinds[ $name ] ?? array( 'object' );
}

/* ---- The pages ---- */

/**
 * The index: what the plugin is, from the header of lexbunker.php, and a
 * table of the other pages.
 *
 * @param string                               $plugin The plugin's folder.
 * @param string                               $header The words of lexbunker.php's header comment.
 * @param array<string, string>                $pages  The other pages, by path.
 * @param array<string, array{string, string}> $files  For a reference page, the file it is about and that file's header.
 */
function lexbunker_docs_index_page( string $plugin, string $header, array $pages, array $files ): string {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$data = get_plugin_data( $plugin . '/lexbunker.php', false, false );
	$out   = lexbunker_docs_head( $data['Name'] );
	$out  .= lexbunker_docs_prose( $data['Description'] ) . "\n\n" . lexbunker_docs_prose( $header ) . "\n\n";
	$out  .= lexbunker_docs_table(
		array( '', '' ),
		array(
			array( 'Version', $data['Version'] ),
			array( 'Requires WordPress', $data['RequiresWP'] ),
			array( 'Requires PHP', $data['RequiresPHP'] ),
			array( 'Requires plugins', 'Presence API ' . LEXBUNKER_PRESENCE_LEAST . ' or later (' . $data['RequiresPlugins'] . ')' ),
			array( 'License', get_file_data( $plugin . '/lexbunker.php', array( 'License' => 'License' ) )['License'] ),
		)
	);
	$out  .= "## Pages\n\n";
	$rows  = array();
	foreach ( $pages as $path => $page ) {
		if ( ! isset( $files[ $path ] ) && 'reference/README.md' !== $path ) {
			// A page's own title and first sentence say what it holds.
			preg_match( '/\n# ([^\n]*)\n\n(.*)$/s', $page, $m );
			$rows[] = array( "[{$m[1]}]({$path})", lexbunker_docs_summary( $m[2] ) );
		}
	}
	$out .= lexbunker_docs_table( array( 'Page', 'What it holds' ), $rows );
	$out .= "## Reference\n\n[Every function, constant and class](reference/README.md), by name, with a link to its entry.\n\n";
	$rows = array();
	foreach ( $files as $path => $file ) {
		$rows[] = array( "[{$file[0]}]({$path})", lexbunker_docs_prose( lexbunker_docs_summary( $file[1] ) ) );
	}
	return $out . lexbunker_docs_table( array( 'File', 'What it is' ), $rows );
}

/**
 * Every `wp lexbunker` command as WP-CLI itself holds it: its description,
 * synopsis, options and examples, from the command's docblock.
 *
 * @param list<string> $holes Filled with each command or option that has no description.
 */
function lexbunker_docs_cli_page( array &$holes ): string {
	$found = class_exists( 'WP_CLI' ) ? WP_CLI::get_runner()->find_command_to_run( array( 'lexbunker' ) ) : null;
	if ( ! is_array( $found ) ) {
		$holes[] = 'WP-CLI has no lexbunker command; the docs are made under WP-CLI.';
		return lexbunker_docs_head( 'Commands' );
	}
	$root = $found[0];
	$out  = lexbunker_docs_head( 'Commands' );
	$out .= lexbunker_docs_prose( $root->get_shortdesc() ) . "\n\n```\nwp lexbunker <command>\n```\n\n";
	list( $about, , $examples ) = lexbunker_docs_longdesc( $root->get_longdesc() );
	$out                       .= '' === $about ? '' : lexbunker_docs_prose( $about ) . "\n\n";
	$rows                       = array();
	foreach ( $root->get_subcommands() as $command ) {
		$rows[] = array( "[`{$command->get_name()}`](#wp-lexbunker-{$command->get_name()})", lexbunker_docs_prose( $command->get_shortdesc() ) );
	}
	$out .= lexbunker_docs_table( array( 'Command', 'What it does' ), $rows );
	$out .= '' === $examples ? '' : "```\n{$examples}\n```\n\n";
	foreach ( $root->get_subcommands() as $command ) {
		$name = $command->get_name();
		if ( '' === trim( $command->get_shortdesc() ) ) {
			$holes[] = "The command wp lexbunker {$name} has no description.";
		}
		list( $about, $options, $examples ) = lexbunker_docs_longdesc( $command->get_longdesc() );
		$out                               .= "## wp lexbunker {$name}\n\n" . lexbunker_docs_prose( $command->get_shortdesc() ) . "\n\n";
		$out                               .= '' === $about ? '' : lexbunker_docs_prose( $about ) . "\n\n";
		$out                               .= "```\n" . trim( "wp lexbunker {$name} " . $command->get_synopsis() ) . "\n```\n\n";
		if ( $options ) {
			$rows = array();
			foreach ( $options as $option ) {
				if ( '' === $option['text'] ) {
					$holes[] = "The option {$option['name']} of wp lexbunker {$name} has no description.";
				}
				$rows[] = array( "`{$option['name']}`", lexbunker_docs_prose( $option['text'] ), lexbunker_docs_code( $option['default'] ), implode( ', ', array_map( 'lexbunker_docs_code', $option['options'] ) ) );
			}
			$out .= lexbunker_docs_table( array( 'Option', 'What it is', 'Default', 'One of' ), $rows );
		}
		$out .= '' === $examples ? '' : "```\n{$examples}\n```\n\n";
	}
	return $out;
}

/**
 * A command's long description, as WP-CLI keeps it, in its three parts:
 * the words before the options, each option with its description, default
 * and choices, and the examples without their indent.
 *
 * @return array{string, list<array{name: string, text: string, default: string, options: list<string>}>, string}
 */
function lexbunker_docs_longdesc( string $longdesc ): array {
	// WP-CLI adds the parameters every command of its own takes; they are not this plugin's.
	$parts = preg_split( '/^## (OPTIONS|EXAMPLES|GLOBAL PARAMETERS)\s*$/m', $longdesc, -1, PREG_SPLIT_DELIM_CAPTURE );
	$about = trim( (string) array_shift( $parts ) );
	$named = array();
	while ( $parts ) {
		$named[ array_shift( $parts ) ] = (string) array_shift( $parts );
	}
	$options = array();
	foreach ( preg_split( '/\n\s*\n(?=\S)/', trim( $named['OPTIONS'] ?? '' ) ) as $block ) {
		$lines = explode( "\n", trim( $block ) );
		if ( '' === $lines[0] ) {
			continue;
		}
		$option = array(
			'name'    => array_shift( $lines ),
			'text'    => '',
			'default' => '',
			'options' => array(),
		);
		$yaml   = false;
		foreach ( $lines as $line ) {
			if ( '---' === trim( $line ) ) {
				$yaml = ! $yaml;
			} elseif ( ! $yaml ) {
				$option['text'] = trim( $option['text'] . ' ' . ltrim( trim( $line ), ': ' ) );
			} elseif ( preg_match( '/^default:\s*(.+)$/', trim( $line ), $m ) ) {
				$option['default'] = $m[1];
			} elseif ( preg_match( '/^-\s*(.+)$/', trim( $line ), $m ) ) {
				$option['options'][] = $m[1];
			}
		}
		$options[] = $option;
	}
	$examples = trim( (string) preg_replace( '/^ {4}/m', '', rtrim( $named['EXAMPLES'] ?? '' ) ), "\n" );
	return array( $about, $options, $examples );
}

/**
 * The MCP server and its tools as an MCP client meets them: each tool's
 * name, what it is for, what it takes, what it answers with, and its
 * annotations. The abilities are asked of WordPress and the names and
 * annotations of the MCP Adapter; what a tool answers with is the docblock
 * of the function that answers it.
 *
 * @param array<string, array> $said  Every docblock, by the name of what it describes.
 * @param list<string>         $holes Filled with each tool, or input of one, that has no description.
 */
function lexbunker_docs_tools_page( array $said, array &$holes ): string {
	$out    = lexbunker_docs_head( 'MCP tools' );
	$server = class_exists( 'WP\\MCP\\Core\\McpAdapter' ) ? WP\MCP\Core\McpAdapter::instance()->get_server( 'lexbunker' ) : null;
	if ( ! $server ) {
		$holes[] = 'The MCP Adapter has no lexbunker server.';
		return $out;
	}
	$out .= lexbunker_docs_prose( $server->get_server_description() ) . "\n\n";
	$out .= lexbunker_docs_table(
		array( '', '' ),
		array(
			array( 'Server', $server->get_server_name() . ' ' . $server->get_server_version() ),
			array( 'Endpoint', '`' . LEXBUNKER_DOCS_SITE . '/wp-json/' . $server->get_server_route_namespace() . '/' . $server->get_server_route() . '`' ),
			array( 'Permission', '`lexbunker_can_read()`. ' . lexbunker_docs_prose( $said['lexbunker_can_read']['text'] ?? '' ) ),
			array( 'The agent\'s password', '`lexbunker_is_agent_password()`. ' . lexbunker_docs_prose( lexbunker_docs_summary( $said['lexbunker_is_agent_password']['text'] ?? '' ) ) . ' ' . lexbunker_docs_prose( lexbunker_docs_summary( $said['lexbunker_agent_password_errors']['text'] ?? '' ) ) . ' ' . lexbunker_docs_prose( lexbunker_docs_summary( $said['lexbunker_agent_password_dispatch']['text'] ?? '' ) ) ),
		)
	);
	$tools = lexbunker_tools();
	foreach ( lexbunker_tool_names() as $name ) {
		$ability = wp_get_ability( $name );
		$seen    = WP\MCP\Domain\Utils\McpNameSanitizer::sanitize_name( $name );
		if ( ! $ability || ! is_string( $seen ) || ! $server->get_mcp_tool( $seen ) ) {
			$holes[] = "The tool {$name} is not on the MCP server.";
			continue;
		}
		if ( '' === trim( $ability->get_description() ) ) {
			$holes[] = "The tool {$name} has no description.";
		}
		$out   .= "## {$seen}\n\n" . lexbunker_docs_prose( $ability->get_description() ) . "\n\n";
		$out   .= "Known to WordPress as the ability `{$name}` (\"" . $ability->get_label() . "\").\n\n";
		$schema = (array) $ability->get_input_schema();
		$rows   = array();
		foreach ( (array) ( $schema['properties'] ?? array() ) as $key => $property ) {
			if ( '' === trim( (string) ( $property['description'] ?? '' ) ) ) {
				$holes[] = "The input {$key} of the tool {$name} has no description.";
			}
			// An input may take more than one type: a document number is 5 or "5-1".
			$types  = static fn ( $type ): string => implode( ' or ', (array) $type );
			$type   = 'array' === $property['type'] ? 'array of ' . $types( $property['items']['type'] ?? 'anything' ) : $types( $property['type'] );
			$rows[] = array( "`{$key}`", $type, in_array( $key, (array) ( $schema['required'] ?? array() ), true ) ? 'yes' : '', lexbunker_docs_code( $property['default'] ?? null ), lexbunker_docs_prose( (string) ( $property['description'] ?? '' ) ) );
		}
		$out     .= "### Takes\n\n" . lexbunker_docs_table( array( 'Input', 'Type', 'Required', 'Default', 'What it is' ), $rows );
		$callback = (string) ( $tools[ $name ]['execute_callback'] ?? '' );
		// The function's docblock says in a sentence what it does, which the tool's own description has said already, and then what the answer holds.
		$answer = trim( (string) substr( $said[ $callback ]['text'] ?? '', (int) strpos( $said[ $callback ]['text'] ?? '', "\n\n" ) ) );
		if ( '' === $answer ) {
			$holes[] = "What the tool {$name} answers with is not described: the docblock of {$callback}() has no second paragraph that says what the answer holds.";
		}
		$out .= "### Answers with\n\n" . lexbunker_docs_prose( $answer ) . "\n\nAnswered by `{$callback}()`.\n\n";
		$rows = array();
		foreach ( WP\MCP\Domain\Utils\McpAnnotationMapper::map( (array) ( $ability->get_meta()['annotations'] ?? array() ), 'tool' ) as $hint => $value ) {
			$rows[] = array( "`{$hint}`", lexbunker_docs_code( $value ) );
		}
		$out .= "### Annotations\n\n" . lexbunker_docs_table( array( 'Annotation', 'Value' ), $rows );
	}
	return $out;
}

/**
 * The plugin's REST routes as WordPress has them registered: each route's
 * methods, who may ask, what it answers, and its arguments. What a route
 * answers and who may ask it are the docblocks of its two callbacks.
 *
 * @param array<string, array> $said  Every docblock, by the name of what it describes.
 * @param list<string>         $holes Filled with each route, or argument of one, that the code does not describe.
 */
function lexbunker_docs_rest_page( array $said, array &$holes ): string {
	$out    = lexbunker_docs_head( 'REST routes' );
	$out   .= lexbunker_docs_prose( $said['LEXBUNKER_REST']['text'] ?? '' ) . ' Each route below is under `' . LEXBUNKER_DOCS_SITE . '/wp-json/' . LEXBUNKER_REST . '`.' . "\n\n";
	$routes = rest_get_server()->get_routes( LEXBUNKER_REST );
	unset( $routes[ '/' . LEXBUNKER_REST ] );
	ksort( $routes );
	foreach ( $routes as $route => $handlers ) {
		// A named piece of the address, `(?P<id>\d+)`, shown by its name.
		$path = (string) preg_replace( '/\(\?P<(\w+)>[^)]*\)/', '<$1>', $route );
		foreach ( $handlers as $handler ) {
			$method = implode( ', ', array_keys( $handler['methods'] ) );
			$does   = is_string( $handler['callback'] ) ? ( $said[ $handler['callback'] ]['text'] ?? '' ) : '';
			$may    = is_string( $handler['permission_callback'] ) ? ( $said[ $handler['permission_callback'] ]['text'] ?? '' ) : '';
			if ( '' === $does ) {
				$holes[] = "The route {$method} {$path} is not described: its callback is not a function with a docblock.";
			}
			if ( '' === $may ) {
				$holes[] = "Who may ask the route {$method} {$path} is not described: its permission callback is not a function with a docblock.";
			}
			$out .= "## {$method} `{$path}`\n\n" . lexbunker_docs_prose( $does ) . "\n\n";
			$out .= 'Permission: ' . ( is_string( $handler['permission_callback'] ) ? "`{$handler['permission_callback']}()`. " : '' ) . lexbunker_docs_prose( lexbunker_docs_summary( $may ) ) . "\n\n";
			$rows = array();
			foreach ( $handler['args'] as $key => $arg ) {
				if ( '' === trim( (string) ( $arg['description'] ?? '' ) ) ) {
					$holes[] = "The argument {$key} of the route {$method} {$path} has no description.";
				}
				$in     = false !== strpos( $route, "<{$key}>" ) ? 'address' : 'request';
				$rows[] = array( "`{$key}`", (string) ( $arg['type'] ?? '' ), $in, empty( $arg['required'] ) ? '' : 'yes', lexbunker_docs_code( $arg['default'] ?? null ), lexbunker_docs_prose( (string) ( $arg['description'] ?? '' ) ) );
			}
			$out .= $rows ? lexbunker_docs_table( array( 'Argument', 'Type', 'In the', 'Required', 'Default', 'What it is' ), $rows ) : "Takes no arguments.\n\n";
			$out .= 'Answered by `' . ( is_string( $handler['callback'] ) ? $handler['callback'] : 'a closure' ) . "()`.\n\n";
		}
	}
	return $out;
}

/**
 * What the record is made of, as WordPress has it registered: the case
 * taxonomy and its meta, the paper post type and its meta, and the pages
 * table with its columns and schema version.
 *
 * @param array<string, array> $said   Every docblock, by the name of what it describes.
 * @param string               $record The words of includes/record.php's header comment.
 * @param list<string>         $holes  Filled with each meta key, column or type that has no description.
 */
function lexbunker_docs_data_page( array $said, string $record, array &$holes ): string {
	global $wpdb;
	$case  = get_taxonomy( LEXBUNKER_CASE );
	$paper = get_post_type_object( LEXBUNKER_PAPER );
	$out   = lexbunker_docs_head( 'The record' );
	$out  .= lexbunker_docs_prose( $record ) . "\n\n";
	$meta  = static function ( string $kind, string $subtype ) use ( &$holes ): string {
		$rows = array();
		foreach ( get_registered_meta_keys( $kind, $subtype ) as $key => $args ) {
			if ( '' === trim( (string) $args['description'] ) ) {
				$holes[] = "The {$kind} meta key {$key} has no description.";
			}
			$rows[] = array( "`{$key}`", (string) $args['type'], lexbunker_docs_prose( (string) $args['description'] ) );
		}
		return lexbunker_docs_table( array( 'Meta key', 'Type', 'What it holds' ), $rows );
	};
	foreach ( array( array( 'A case', 'taxonomy', LEXBUNKER_CASE, $case, 'term', 'LEXBUNKER_CASE' ), array( 'A paper', 'post type', LEXBUNKER_PAPER, $paper, 'post', 'LEXBUNKER_PAPER' ) ) as list( $title, $kind, $name, $object, $meta_kind, $constant ) ) {
		if ( ! $object || '' === trim( (string) $object->description ) ) {
			$holes[] = "The {$kind} {$name} has no description.";
			continue;
		}
		$out .= "## {$title}\n\n" . lexbunker_docs_prose( $object->description ) . "\n\n";
		$out .= "Kept as the {$kind} `{$name}` (`{$constant}`), labelled \"{$object->label}\". It is " . ( $object->public ? 'public' : 'not public' ) . ' and ' . ( $object->show_in_rest ? 'in' : 'not in' ) . " WordPress's own REST routes.\n\n";
		$out .= $meta( $meta_kind, $name );
	}
	$out .= "## A page\n\n" . lexbunker_docs_prose( $said['lexbunker_pages_columns']['text'] ?? '' ) . "\n\n";
	$out .= 'Kept in the table `' . str_replace( $wpdb->prefix, '{prefix}', lexbunker_pages_table() ) . "`, where `{prefix}` is the site's table prefix.\n\n";
	$rows = array();
	foreach ( lexbunker_pages_columns() as $name => $column ) {
		if ( '' === trim( $column['description'] ) ) {
			$holes[] = "The column {$name} of the pages table has no description.";
		}
		$rows[] = array( "`{$name}`", "`{$column['sql']}`", lexbunker_docs_prose( $column['description'] ) );
	}
	$out .= lexbunker_docs_table( array( 'Column', 'Declared as', 'What it holds' ), $rows );
	$out .= "## Schema version\n\n`LEXBUNKER_SCHEMA` is `" . LEXBUNKER_SCHEMA . '`. ' . lexbunker_docs_prose( $said['LEXBUNKER_SCHEMA']['text'] ?? '' ) . "\n";
	return $out;
}

/**
 * The actions and filters the plugin fires, each with the docblock that
 * stands before it in the code.
 *
 * @param array<string, array> $php   What each PHP file declares, by file.
 * @param list<string>         $holes Filled with nothing here: a hook with no docblock is already named with its file.
 */
function lexbunker_docs_hooks_page( array $php, array &$holes ): string {
	$out   = lexbunker_docs_head( 'Hooks' );
	$out  .= "The filters and actions the plugin fires.\n\n";
	$fired = 0;
	foreach ( $php as $file => $source ) {
		foreach ( $source['items'] as $item ) {
			if ( 'filter' !== $item['kind'] && 'action' !== $item['kind'] ) {
				continue;
			}
			++$fired;
			$out .= "## {$item['name']}\n\n" . ucfirst( $item['kind'] ) . ". " . lexbunker_docs_prose( $item['doc']['text'] ) . "\n\n" . lexbunker_docs_tags( $item['doc']['tags'] );
			$out .= "Fired in `{$file}`:\n\n```php\n{$item['code']}\n```\n\n";
		}
	}
	if ( ! $fired ) {
		$holes[] = 'No hook was found in the code.';
	}
	return $out;
}

/**
 * One PHP file's page: its header comment, then what it declares, in the
 * file's order, each with its code and its docblock.
 *
 * @param string $file   The file, by its path inside the plugin.
 * @param array  $source What lexbunker_docs_read_php() read from it.
 */
function lexbunker_docs_php_page( string $file, array $source ): string {
	$out = lexbunker_docs_head( $file ) . lexbunker_docs_prose( $source['header'] ) . "\n\n";
	foreach ( array(
		'Constants' => array( 'constant' ),
		'Hooks'     => array( 'filter', 'action' ),
		'Functions' => array( 'function', 'class', 'method' ),
	) as $title => $kinds ) {
		$items = array_filter( $source['items'], static fn ( array $item ): bool => in_array( $item['kind'], $kinds, true ) );
		if ( ! $items ) {
			continue;
		}
		$out .= "## {$title}\n\n";
		foreach ( $items as $item ) {
			$out .= '### ' . lexbunker_docs_php_heading( $item ) . "\n\n";
			$out .= "```php\n{$item['code']}\n```\n\n";
			// A command's docblock goes on, below its description, in WP-CLI's own markup; that part is the commands page.
			$text = trim( (string) preg_split( '/^## /m', $item['doc']['text'] )[0] );
			$out .= '' === $text ? '' : lexbunker_docs_prose( $text ) . "\n\n";
			$out .= lexbunker_docs_tags( $item['doc']['tags'] );
		}
	}
	return $out;
}

/**
 * One script module's page: its header comment, then what it exports, each
 * with the comment above it.
 *
 * @param string $file   The module, by its path inside the plugin.
 * @param array  $source What lexbunker_docs_read_js() read from it.
 */
function lexbunker_docs_js_page( string $file, array $source ): string {
	$out = lexbunker_docs_head( $file ) . lexbunker_docs_prose( $source['header'] ) . "\n\n";
	if ( ! $source['exports'] ) {
		return $out . "Exports nothing.\n";
	}
	$out .= "## Exports\n\n";
	foreach ( $source['exports'] as $export ) {
		$out .= "### {$export['name']}\n\n```js\n{$export['code']}\n```\n\n" . lexbunker_docs_prose( $export['doc'] ) . "\n\n" . lexbunker_docs_tags( $export['tags'] );
	}
	return $out;
}

if ( ! defined( 'LEXBUNKER_DOCS_LIBRARY' ) ) {
	$lexbunker_docs = lexbunker_docs_build( dirname( __DIR__ ) );
	lexbunker_docs_write( dirname( __DIR__ ) . '/docs', $lexbunker_docs['pages'] );
	$lexbunker_docs_said = sprintf( '%d pages written to docs/. ', count( $lexbunker_docs['pages'] ) ) . ( $lexbunker_docs['holes'] ? count( $lexbunker_docs['holes'] ) . " things are undescribed:\n" . implode( "\n", $lexbunker_docs['holes'] ) : 'Nothing is undescribed.' );
	// Given a file to say it in (bin/docs.mjs gives one, since it cannot hear this WordPress), the result is written there too.
	if ( ! empty( $args[0] ) ) {
		file_put_contents( $args[0], $lexbunker_docs_said ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	WP_CLI::log( $lexbunker_docs_said );
}
