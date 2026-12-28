<?php
/**
 * "Start when this Mac starts", in the explorer's More menu: a login item
 * that starts this site again with the Mac, for a person who runs it on
 * their own Mac with PHP's built-in server (`php -S`). Without one, the
 * site, and the agent's connection to it, are gone after every restart
 * until the person starts the server again.
 *
 * The item is a LaunchAgent: a property list in ~/Library/LaunchAgents that
 * macOS reads when the person logs in. It is built only from what the
 * running server shows of itself (lexbunker_login_item_found()), never from
 * what a request says. It starts the server at login and does nothing more:
 * `KeepAlive` is off, so a script that stops and starts the server never
 * fights macOS over it.
 *
 * It is offered only where it can work: on a Mac, on a site marked local,
 * served by PHP's built-in server, to an administrator signed in to this
 * site in a browser. An application password, which is what an agent has,
 * may neither read nor change it.
 *
 * @package LexBunker
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/** What a login item's label begins with; the server's port ends it, so each site on the Mac has its own. */
const LEXBUNKER_LOGIN_LABEL = 'org.lexbunker.site.';

/** The program that loads, lists and unloads what macOS starts at login. */
const LEXBUNKER_LAUNCHCTL = '/bin/launchctl';

/** The program that says whether a property list is well formed. */
const LEXBUNKER_PLUTIL = '/usr/bin/plutil';

/** What launchctl exits with when it knows no service of the label asked about. */
const LEXBUNKER_LAUNCHCTL_UNKNOWN = 113;

/** The values WordPress takes for WP_ENVIRONMENT_TYPE (wp_get_environment_type()). */
const LEXBUNKER_ENVIRONMENTS = array( 'local', 'development', 'staging', 'production' );

/** The highest port number there is. */
const LEXBUNKER_PORT_MOST = 65535;

/** How large the login item's log may grow before it is cut (lexbunker_login_item_trim_log()). */
const LEXBUNKER_LOGIN_LOG_MOST = 256 * KB_IN_BYTES;

/** How much of the end of the login item's log is kept when it is cut. */
const LEXBUNKER_LOGIN_LOG_KEPT = 64 * KB_IN_BYTES;

add_action( 'rest_api_init', 'lexbunker_register_login_item_routes' );

/**
 * What the running server shows of itself, as lexbunker_login_item_found()
 * reads it. In PHP's built-in server `SERVER_NAME` and `SERVER_PORT` are
 * the address it was started on, whatever a request's Host header says, and
 * the first file included is the router script it was started with, when
 * there is one: a router runs before every request, so the first file is
 * the router even when a request names a PHP file that exists.
 *
 * @return array<string, mixed>
 */
function lexbunker_login_item_seen(): array {
	$uid  = function_exists( 'posix_getuid' ) ? posix_getuid() : -1;
	$user = $uid >= 0 && function_exists( 'posix_getpwuid' ) ? posix_getpwuid( $uid ) : false;
	return array(
		'os'          => PHP_OS_FAMILY,
		'sapi'        => PHP_SAPI,
		'environment' => wp_get_environment_type(),
		'php'         => lexbunker_login_item_stable_php( PHP_BINARY, 'realpath' ),
		'ini'         => (string) php_ini_loaded_file(),
		'host'        => (string) ( $_SERVER['SERVER_NAME'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the address the server was started on, checked in lexbunker_login_item_found().
		'port'        => (string) ( $_SERVER['SERVER_PORT'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the server's own port, checked in lexbunker_login_item_found().
		'root'        => (string) ( $_SERVER['DOCUMENT_ROOT'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the folder the server was started on with -t.
		'script'      => (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with the first file included, never used as a path.
		'included'    => (string) ( get_included_files()[0] ?? '' ),
		'workers'     => (string) getenv( 'PHP_CLI_SERVER_WORKERS' ),
		'wp_env'      => (string) getenv( 'WP_ENVIRONMENT_TYPE' ),
		'uid'         => $uid,
		'home'        => is_array( $user ) ? (string) $user['dir'] : '',
	);
}

/** Where Homebrew links the PHP it installs, outside the Cellar; `%s` is a version, as in `php@8.4`. */
const LEXBUNKER_BREW_PHP = array( '/opt/homebrew/bin/php', '/opt/homebrew/opt/php/bin/php', '/opt/homebrew/opt/php@%s/bin/php', '/usr/local/bin/php', '/usr/local/opt/php/bin/php', '/usr/local/opt/php@%s/bin/php' );

/**
 * The path to start PHP by that lasts through `brew upgrade`. PHP_BINARY is
 * the real file, which for Homebrew's PHP is in its Cellar under the exact
 * version (…/Cellar/php/8.5.10/bin/php), and an upgrade deletes it. When it
 * is there, the path is the first of Homebrew's links that leads to the same
 * file now; otherwise it is PHP_BINARY as it is. Homebrew's php.ini is in
 * its etc folder, outside the Cellar, and needs nothing of the kind.
 *
 * @param string   $php  PHP_BINARY.
 * @param callable $real What gives a path's real path, or false: realpath(), or a test's own.
 *
 * @return string
 */
function lexbunker_login_item_stable_php( string $php, callable $real ): string {
	$file = $real( $php );
	if ( ! is_string( $file ) || ! preg_match( '#/Cellar/php(?:@[\d.]+)?/(\d+\.\d+)[^/]*/bin/php$#', $file, $version ) ) {
		return $php;
	}
	foreach ( LEXBUNKER_BREW_PHP as $link ) {
		$link = sprintf( $link, $version[1] );
		if ( $real( $link ) === $file ) {
			return $link;
		}
	}
	return $php;
}

/**
 * The facts a login item is built from, or null where none is offered: not
 * a Mac, not a site marked local, not PHP's built-in server, or an address
 * or user that cannot be told for certain.
 *
 * The router is the first file included when it is not the script the
 * request ran (lexbunker_login_item_seen()); without one, `php -S` serves
 * the folder's index.php itself. The site's WP_ENVIRONMENT_TYPE goes with
 * it when it was set in the server's environment, so the site started at
 * login is marked local as this one is.
 *
 * @param array<string, mixed> $seen What the server shows, as lexbunker_login_item_seen() gives it.
 * @return array{php: string, ini: string, host: string, port: int, root: string, router: string, env: array<string, string>, uid: int, agents: string, logs: string}|null
 */
function lexbunker_login_item_found( array $seen ): ?array {
	$port = (string) ( $seen['port'] ?? '' );
	$host = trim( (string) ( $seen['host'] ?? '' ), '[]' );
	$home = rtrim( (string) ( $seen['home'] ?? '' ), '/' );
	$root = rtrim( (string) ( $seen['root'] ?? '' ), '/' );
	if (
		'Darwin' !== ( $seen['os'] ?? '' ) || 'cli-server' !== ( $seen['sapi'] ?? '' ) || 'local' !== ( $seen['environment'] ?? '' )
		|| ! preg_match( '/^[1-9]\d{0,4}$/', $port ) || (int) $port > LEXBUNKER_PORT_MOST
		|| ! preg_match( '/^(?:[A-Za-z0-9.-]+|[0-9A-Fa-f:]+)$/', $host )
		|| ( (int) ( $seen['uid'] ?? -1 ) ) < 0 || ! str_starts_with( $home, '/' ) || ! str_starts_with( $root, '/' )
		|| ! str_starts_with( (string) ( $seen['php'] ?? '' ), '/' )
	) {
		return null;
	}
	$included = (string) ( $seen['included'] ?? '' );
	$env      = array();
	if ( preg_match( '/^\d+$/', (string) ( $seen['workers'] ?? '' ) ) ) {
		$env['PHP_CLI_SERVER_WORKERS'] = (string) $seen['workers'];
	}
	if ( in_array( $seen['wp_env'] ?? '', LEXBUNKER_ENVIRONMENTS, true ) ) {
		$env['WP_ENVIRONMENT_TYPE'] = (string) $seen['wp_env'];
	}
	return array(
		'php'    => (string) $seen['php'],
		'ini'    => (string) ( $seen['ini'] ?? '' ),
		'host'   => str_contains( $host, ':' ) ? '[' . $host . ']' : $host,
		'port'   => (int) $port,
		'root'   => $root,
		'router' => str_starts_with( $included, '/' ) && ( $seen['script'] ?? '' ) !== $included ? $included : '',
		'env'    => $env,
		'uid'    => (int) $seen['uid'],
		'agents' => $home . '/Library/LaunchAgents',
		'logs'   => $home . '/Library/Logs/LexBunker',
	);
}

/**
 * The facts of this site's login item, or null where none is offered
 * (lexbunker_login_item_found()).
 *
 * @return array|null
 */
function lexbunker_login_item_facts(): ?array {
	/**
	 * Filters the facts a login item is built from. A test gives made-up
	 * facts, with folders of its own in place of ~/Library.
	 *
	 * @param array|null $facts As lexbunker_login_item_found() gives them; null where none is offered.
	 */
	$facts = apply_filters( 'lexbunker_login_item_facts', lexbunker_login_item_found( lexbunker_login_item_seen() ) );
	return is_array( $facts ) ? $facts : null;
}

/**
 * Whether the person signed in is offered the login item: an administrator, on a site where one can work.
 *
 * @return bool
 */
function lexbunker_login_item_offered(): bool {
	return current_user_can( 'manage_options' ) && null !== lexbunker_login_item_facts();
}

/**
 * The login item's label, which names it to macOS.
 *
 * @param int $port The server's port.
 *
 * @return string
 */
function lexbunker_login_item_label( int $port ): string {
	return LEXBUNKER_LOGIN_LABEL . $port;
}

/**
 * Where the login item's file is.
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 *
 * @return string
 */
function lexbunker_login_item_path( array $facts ): string {
	return $facts['agents'] . '/' . lexbunker_login_item_label( $facts['port'] ) . '.plist';
}

/**
 * Where what the server started at login writes goes.
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 *
 * @return string
 */
function lexbunker_login_item_log( array $facts ): string {
	return $facts['logs'] . '/site-' . $facts['port'] . '.log';
}

/**
 * Keeps the login item's log short. macOS adds to it whatever the server
 * prints and never cuts it, so once it is larger than
 * LEXBUNKER_LOGIN_LOG_MOST it is cut to its last LEXBUNKER_LOGIN_LOG_KEPT
 * bytes, from the start of a line, and the newest lines, a failed start
 * among them, stay. It is cut in place, never moved or written anew, since
 * the server started at login holds it open and adds at its end. A log
 * under the limit is left as it is.
 *
 * @param string $log The log (lexbunker_login_item_log()).
 */
function lexbunker_login_item_trim_log( string $log ): void {
	clearstatcache( true, $log );
	if ( ! is_file( $log ) || (int) filesize( $log ) <= LEXBUNKER_LOGIN_LOG_MOST ) {
		return;
	}
	// phpcs:disable WordPress.WP.AlternativeFunctions -- the login item's own log on this Mac, cut in place because a running server holds it open.
	$open = fopen( $log, 'r+b' );
	if ( ! $open ) {
		return;
	}
	fseek( $open, -LEXBUNKER_LOGIN_LOG_KEPT, SEEK_END );
	$tail  = (string) stream_get_contents( $open );
	$break = strpos( $tail, "\n" );
	$tail  = false === $break ? $tail : substr( $tail, $break + 1 );
	ftruncate( $open, 0 );
	rewind( $open );
	fwrite( $open, $tail );
	fclose( $open );
	// phpcs:enable WordPress.WP.AlternativeFunctions
}

/**
 * What the login item runs, one argument at a time: the same PHP with the
 * same php.ini, on the same address, folder and router.
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 * @return list<string>
 */
function lexbunker_login_item_runs( array $facts ): array {
	return array_merge(
		array( $facts['php'] ),
		'' !== $facts['ini'] ? array( '-c', $facts['ini'] ) : array(),
		array( '-S', $facts['host'] . ':' . $facts['port'], '-t', $facts['root'] ),
		'' !== $facts['router'] ? array( $facts['router'] ) : array()
	);
}

/**
 * What the login item runs, as one line a person can read, or paste into
 * Terminal: an argument with a space or a mark the shell reads is quoted.
 *
 * @param string[] $runs The arguments.
 *
 * @return string
 */
function lexbunker_login_item_command( array $runs ): string {
	return implode( ' ', array_map( static fn ( string $one ): string => preg_match( '#^[A-Za-z0-9_./:\[\]=@%+-]+$#', $one ) ? $one : "'" . str_replace( "'", "'\\''", $one ) . "'", $runs ) );
}

/**
 * The login item's file: a property list that `plutil -lint` passes. It is
 * the same bytes for the same facts, so the file on disk can be compared
 * with what would be written now.
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 *
 * @return string
 */
function lexbunker_login_item_plist( array $facts ): string {
	$text   = static fn ( string $value ): string => '<string>' . htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</string>';
	$key    = static fn ( string $name ): string => "\t<key>" . $name . "</key>\n";
	$log    = lexbunker_login_item_log( $facts );
	$lines  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$lines .= '<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">' . "\n";
	$lines .= "<plist version=\"1.0\">\n<dict>\n";
	$lines .= $key( 'Label' ) . "\t" . $text( lexbunker_login_item_label( $facts['port'] ) ) . "\n";
	$lines .= $key( 'ProgramArguments' ) . "\t<array>\n";
	foreach ( lexbunker_login_item_runs( $facts ) as $one ) {
		$lines .= "\t\t" . $text( $one ) . "\n";
	}
	$lines .= "\t</array>\n";
	$lines .= $key( 'WorkingDirectory' ) . "\t" . $text( $facts['root'] ) . "\n";
	if ( $facts['env'] ) {
		$lines .= $key( 'EnvironmentVariables' ) . "\t<dict>\n";
		foreach ( $facts['env'] as $name => $value ) {
			$lines .= "\t\t<key>" . $name . "</key>\n\t\t" . $text( $value ) . "\n";
		}
		$lines .= "\t</dict>\n";
	}
	$lines .= $key( 'RunAtLoad' ) . "\t<true/>\n";
	$lines .= $key( 'KeepAlive' ) . "\t<false/>\n";
	$lines .= $key( 'StandardOutPath' ) . "\t" . $text( $log ) . "\n";
	$lines .= $key( 'StandardErrorPath' ) . "\t" . $text( $log ) . "\n";
	return $lines . "</dict>\n</plist>\n";
}

/**
 * What a login item's file runs, one argument at a time; none when it is
 * not a property list that says.
 *
 * @param string $plist The file's bytes.
 * @return list<string>
 */
function lexbunker_login_item_file_runs( string $plist ): array {
	$xml = '' === $plist ? false : simplexml_load_string( $plist, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	if ( false === $xml ) {
		return array();
	}
	$after = $xml->xpath( '/plist/dict/key[.="ProgramArguments"]/following-sibling::array[1]/string' );
	return array_map( 'strval', is_array( $after ) ? $after : array() );
}

/**
 * Whether the login item is set up, from what is on disk and what launchctl
 * says. Nothing here runs a program, so a test can give it any answer.
 *
 * - `off`: there is no file.
 * - `stale`: there is a file, and it is not what would be written now (PHP
 *   moved after an upgrade, the router or the php.ini changed).
 * - `disabled`: the file is right, and macOS has it turned off.
 * - `on`: the file is right and macOS has it loaded.
 * - `next`: the file is right, written since this Mac last started, and
 *   macOS loads it at the next login. The item is written, never loaded,
 *   while the server it would start is running (lexbunker_login_item_on()).
 * - `skipped`: the file is right and older than this Mac's last start, and
 *   macOS did not load it.
 *
 * @param array{file: string|null, want: string, print: array{code: int, out: string}, disabled: string, label: string, written: int, booted: int} $told What there is.
 * @return array{state: string, running: bool}
 */
function lexbunker_login_item_state( array $told ): array {
	$known   = 0 === $told['print']['code'];
	$running = $known && (bool) preg_match( '/^\s*pid = \d+\s*$/m', $told['print']['out'] );
	if ( null === $told['file'] ) {
		$state = 'off';
	} elseif ( $told['file'] !== $told['want'] ) {
		$state = 'stale';
	} elseif ( preg_match( '/^\s*"' . preg_quote( $told['label'], '/' ) . '" => (?:disabled|true)\s*$/m', $told['disabled'] ) ) {
		$state = 'disabled';
	} elseif ( $known ) {
		$state = 'on';
	} else {
		$state = $told['written'] >= $told['booted'] ? 'next' : 'skipped';
	}
	return array(
		'state'   => $state,
		'running' => $running,
	);
}

/**
 * When this Mac last started, from `sysctl -n kern.boottime`, which prints
 * `{ sec = 1767000000, usec = 0 } Sat Jan 2 …`; 0 when it does not say.
 *
 * @param string $said What sysctl printed.
 *
 * @return int
 */
function lexbunker_login_item_booted( string $said ): int {
	return preg_match( '/\bsec = (\d+)/', $said, $found ) ? (int) $found[1] : 0;
}

/**
 * Runs a program, with no shell between: its arguments go to it as they are.
 *
 * @param string[] $argv The program and its arguments.
 * @return array{code: int, out: string} What it exited with, and what it printed.
 */
function lexbunker_login_item_run( array $argv ): array {
	/**
	 * Filters what runs launchctl, plutil and sysctl for the login item. A
	 * test answers in their place, so no check ever reaches this Mac's own.
	 *
	 * @param callable|null $runner Given the arguments, returns `code` and `out`; null to run them.
	 */
	$runner = apply_filters( 'lexbunker_login_item_runner', null );
	if ( is_callable( $runner ) ) {
		return $runner( $argv );
	}
	if ( ! function_exists( 'proc_open' ) || ! is_executable( $argv[0] ) ) {
		return array(
			'code' => -1,
			'out'  => '',
		);
	}
	$pipes = array();
	// A fixed program by its full path, its arguments as a list, no shell.
	$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
		$argv,
		array(
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes
	);
	if ( ! is_resource( $process ) ) {
		return array(
			'code' => -1,
			'out'  => '',
		);
	}
	$out = (string) stream_get_contents( $pipes[1] ) . (string) stream_get_contents( $pipes[2] );
	fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a pipe, not a file.
	fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a pipe, not a file.
	return array(
		'code' => proc_close( $process ),
		'out'  => $out,
	);
}

/**
 * What launchctl says of a login item: whether it is loaded, and running.
 *
 * @param int    $uid   The user whose login it is.
 * @param string $label The item's label.
 * @return array{code: int, out: string}
 */
function lexbunker_login_item_print( int $uid, string $label ): array {
	return lexbunker_login_item_run( array( LEXBUNKER_LAUNCHCTL, 'print', "gui/{$uid}/{$label}" ) );
}

/**
 * Whether this site's login item is set up, and everything the screen says
 * of it: where its file is, what it runs, where it writes, and, when the
 * file is out of date, what the file runs now. Its log is kept short first
 * (lexbunker_login_item_trim_log()), so each time the screen or the command
 * line reads the status, and each time the item is written.
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 * @return array{state: string, running: bool, path: string, command: string, log: string, was: string, moved: bool}
 */
function lexbunker_login_item_status( array $facts ): array {
	lexbunker_login_item_trim_log( lexbunker_login_item_log( $facts ) );
	$path  = lexbunker_login_item_path( $facts );
	$label = lexbunker_login_item_label( $facts['port'] );
	$file  = is_file( $path ) ? (string) file_get_contents( $path ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small file on this Mac.
	$was   = null === $file ? array() : lexbunker_login_item_file_runs( $file );
	$state = lexbunker_login_item_state(
		array(
			'file'     => $file,
			'want'     => lexbunker_login_item_plist( $facts ),
			'print'    => lexbunker_login_item_print( $facts['uid'], $label ),
			'disabled' => lexbunker_login_item_run( array( LEXBUNKER_LAUNCHCTL, 'print-disabled', "gui/{$facts['uid']}" ) )['out'],
			'label'    => $label,
			'written'  => null === $file ? 0 : (int) filemtime( $path ),
			'booted'   => lexbunker_login_item_booted( lexbunker_login_item_run( array( '/usr/sbin/sysctl', '-n', 'kern.boottime' ) )['out'] ),
		)
	);
	return $state + array(
		'path'    => $path,
		'command' => lexbunker_login_item_command( lexbunker_login_item_runs( $facts ) ),
		'log'     => lexbunker_login_item_log( $facts ),
		'was'     => $was ? lexbunker_login_item_command( $was ) : '',
		// The PHP the file starts is no longer there, as after an upgrade.
		'moved'   => $was && ! is_executable( $was[0] ),
	);
}

/**
 * Writes the login item and lets macOS start it at login.
 *
 * It is written and enabled, never loaded now: loading it would run it at
 * once, and the server it starts is the one running this request, so a
 * second would be started on its address. macOS loads it at the next login.
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 * @return array|WP_Error The status after (lexbunker_login_item_status()), or why it could not be written.
 */
function lexbunker_login_item_on( array $facts ) {
	$path  = lexbunker_login_item_path( $facts );
	$label = lexbunker_login_item_label( $facts['port'] );
	$cant  = static fn ( string $why ): WP_Error => new WP_Error( 'lexbunker_login_item_unwritten', $why, array( 'status' => 500 ) );
	if ( ! wp_mkdir_p( $facts['agents'] ) || ! wp_mkdir_p( $facts['logs'] ) ) {
		/* translators: %s: a folder. */
		return $cant( sprintf( __( 'LexBunker could not make the folder %s. Check that WordPress may write there, then try again.', 'lexbunker' ), is_dir( $facts['agents'] ) ? $facts['logs'] : $facts['agents'] ) );
	}
	$draft = $path . '.new';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the login item, written whole and then put in place, so macOS never reads half of it.
	if ( false === file_put_contents( $draft, lexbunker_login_item_plist( $facts ) ) ) {
		/* translators: %s: a file. */
		return $cant( sprintf( __( 'LexBunker could not write %s. Check that WordPress may write there, then try again.', 'lexbunker' ), $path ) );
	}
	if ( 0 !== lexbunker_login_item_run( array( LEXBUNKER_PLUTIL, '-lint', '-s', $draft ) )['code'] || ! rename( $draft, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- in one folder, in one step.
		wp_delete_file( $draft );
		/* translators: %s: a file. */
		return $cant( sprintf( __( 'LexBunker could not write %s. Check that WordPress may write there, then try again.', 'lexbunker' ), $path ) );
	}
	lexbunker_login_item_run( array( LEXBUNKER_LAUNCHCTL, 'enable', "gui/{$facts['uid']}/{$label}" ) );
	return lexbunker_login_item_status( $facts );
}

/**
 * Takes a login item away: macOS unloads it and the file goes.
 *
 * A login item that is running is the server answering this request, so it
 * is not unloaded, which would stop it: the file goes, the server keeps
 * running, and macOS forgets the item at the next login.
 *
 * @param string $path  The item's file.
 * @param string $label The item's label.
 * @param int    $uid   The user whose login it is.
 * @return true|WP_Error
 */
function lexbunker_login_item_remove( string $path, string $label, int $uid ) {
	$print = lexbunker_login_item_print( $uid, $label );
	if ( 0 === $print['code'] && ! preg_match( '/^\s*pid = \d+\s*$/m', $print['out'] ) ) {
		lexbunker_login_item_run( array( LEXBUNKER_LAUNCHCTL, 'bootout', "gui/{$uid}/{$label}" ) );
	}
	wp_delete_file( $path );
	if ( file_exists( $path ) ) {
		/* translators: %s: a file. */
		return new WP_Error( 'lexbunker_login_item_kept', sprintf( __( 'LexBunker could not remove %s.', 'lexbunker' ), $path ), array( 'status' => 500 ) );
	}
	return true;
}

/**
 * Turns this site's login item off (lexbunker_login_item_remove()).
 *
 * @param array $facts As lexbunker_login_item_found() gives them.
 * @return array|WP_Error The status after, or why the file stayed.
 */
function lexbunker_login_item_off( array $facts ) {
	$gone = lexbunker_login_item_remove( lexbunker_login_item_path( $facts ), lexbunker_login_item_label( $facts['port'] ), $facts['uid'] );
	return is_wp_error( $gone ) ? $gone : lexbunker_login_item_status( $facts );
}

/**
 * Where the command line looks for login items, and whose login they are
 * for: the user running it, as the server runs as the person who started it.
 *
 * @return array{uid: int, agents: string}
 */
function lexbunker_login_item_places(): array {
	$seen = lexbunker_login_item_seen();
	/**
	 * Filters where the command line looks for login items. A test gives a
	 * folder of its own in place of ~/Library/LaunchAgents.
	 *
	 * @param array{uid: int, agents: string} $places The user and the folder; the folder is '' where this is not a Mac.
	 */
	return apply_filters(
		'lexbunker_login_item_places',
		array(
			'uid'    => $seen['uid'],
			'agents' => 'Darwin' !== $seen['os'] || '' === $seen['home'] ? '' : rtrim( $seen['home'], '/' ) . '/Library/LaunchAgents',
		)
	);
}

/**
 * The login items in a folder that serve this site: their files' paths.
 * The command line is not the server, so it finds this site's item by the
 * folder the item serves (`-t`), not by a port it cannot know. The server
 * names that folder by its real path, and WordPress may be in a folder
 * inside it, so an item serves the site when WordPress's real folder is
 * that folder or inside it.
 *
 * @param string $agents The LaunchAgents folder.
 * @param string $site   WordPress's folder (ABSPATH).
 * @return list<string>
 */
function lexbunker_login_item_files( string $agents, string $site ): array {
	$real  = static fn ( string $path ): string => rtrim( (string) ( realpath( $path ) ? realpath( $path ) : $path ), '/' ) . '/';
	$site  = $real( $site );
	$found = array();
	$files = glob( $agents . '/' . LEXBUNKER_LOGIN_LABEL . '*.plist' );
	foreach ( $files ? $files : array() as $path ) {
		$runs = lexbunker_login_item_file_runs( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small file on this Mac.
		$at   = array_search( '-t', $runs, true );
		if ( false !== $at && isset( $runs[ $at + 1 ] ) && str_starts_with( $site, $real( $runs[ $at + 1 ] ) ) ) {
			$found[] = $path;
		}
	}
	return $found;
}

/**
 * Who may read or change the login item: an administrator, in person, which
 * is signed in to this site in a browser on a request the screen signed, on
 * a site where one can work. An application password is what an agent has,
 * and an agent never sets what runs on this Mac.
 *
 * @param WP_REST_Request|null $request The request.
 * @return bool|WP_Error
 */
function lexbunker_can_set_login_item( $request = null ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$mark = $request instanceof WP_REST_Request ? (string) $request->get_header( 'x_wp_nonce' ) : '';
	if ( null !== rest_get_authenticated_app_password() || ! wp_verify_nonce( $mark, 'wp_rest' ) ) {
		return new WP_Error( 'lexbunker_login_item_in_person', __( 'Whether this site starts with the Mac can be set only by an administrator signed in to this site in a browser. An application password may not set it.', 'lexbunker' ), array( 'status' => 403 ) );
	}
	if ( null === lexbunker_login_item_facts() ) {
		return new WP_Error( 'lexbunker_login_item_none', __( 'This site can be started with the Mac only when it runs on a Mac, is marked local, and is served by PHP’s built-in server.', 'lexbunker' ), array( 'status' => 404 ) );
	}
	return true;
}

/** Registers the route the screen reads and sets the login item by. */
function lexbunker_register_login_item_routes(): void {
	register_rest_route(
		LEXBUNKER_REST,
		'/login-item',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => 'lexbunker_can_set_login_item',
				'callback'            => 'lexbunker_route_login_item_status',
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => 'lexbunker_can_set_login_item',
				'callback'            => 'lexbunker_route_login_item',
				'args'                => array(
					'on' => array(
						'type'        => 'boolean',
						'required'    => true,
						'description' => 'True to write the login item, or write it again; false to take it away.',
					),
				),
			),
		)
	);
}

/**
 * Answers with the login item's status (lexbunker_login_item_status()).
 *
 * @return array
 */
function lexbunker_route_login_item_status(): array {
	return lexbunker_login_item_status( lexbunker_login_item_facts() );
}

/**
 * Turns the login item on or off, and answers with its status after.
 *
 * @param WP_REST_Request $request The request, with `on`.
 * @return array|WP_Error
 */
function lexbunker_route_login_item( WP_REST_Request $request ) {
	$facts = lexbunker_login_item_facts();
	return $request['on'] ? lexbunker_login_item_on( $facts ) : lexbunker_login_item_off( $facts );
}
