<?php
/**
 * The scorecard's checks of "Start when this Mac starts"
 * (includes/login-item.php), required by bin/scorecard.php: `$check` and
 * `$wp` are its. The facts are made up, the LaunchAgents folder is one of
 * the checks' own under the temporary folder, and launchctl, plutil and
 * sysctl are answered here (the `lexbunker_login_item_runner` filter), so no
 * check reads or writes this computer's own login items.
 *
 * @package LexBunker
 */

// What a php -S server on a Mac shows of itself, made up.
$login_seen = array(
	'os'          => 'Darwin',
	'sapi'        => 'cli-server',
	'environment' => 'local',
	'php'         => '/opt/example/bin/php',
	'ini'         => '/opt/example/etc/php.ini',
	'host'        => 'localhost',
	'port'        => '8080',
	'root'        => '/Users/you/Sites/Roe & Roe/',
	'script'      => '/Users/you/Sites/Roe & Roe/index.php',
	'included'    => '/Users/you/Sites/router.php',
	'workers'     => '4',
	'wp_env'      => '',
	'uid'         => 501,
	'home'        => '/Users/you',
);

$check(
	'login-item-plist',
	'Start with the Mac',
	'The login item is built only from what the server shows of itself: the same PHP, by the Homebrew link that outlives an upgrade when there is one, php.ini, address, folder and router, workers when set, started at login and never kept alive; and none is offered off a Mac, off a local site or off PHP\'s built-in server',
	static function () use ( $login_seen ) {
		$facts = lexbunker_login_item_found( $login_seen );
		$want  = <<<'PLIST'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
	<key>Label</key>
	<string>org.lexbunker.site.8080</string>
	<key>ProgramArguments</key>
	<array>
		<string>/opt/example/bin/php</string>
		<string>-c</string>
		<string>/opt/example/etc/php.ini</string>
		<string>-S</string>
		<string>localhost:8080</string>
		<string>-t</string>
		<string>/Users/you/Sites/Roe &amp; Roe</string>
		<string>/Users/you/Sites/router.php</string>
	</array>
	<key>WorkingDirectory</key>
	<string>/Users/you/Sites/Roe &amp; Roe</string>
	<key>EnvironmentVariables</key>
	<dict>
		<key>PHP_CLI_SERVER_WORKERS</key>
		<string>4</string>
	</dict>
	<key>RunAtLoad</key>
	<true/>
	<key>KeepAlive</key>
	<false/>
	<key>StandardOutPath</key>
	<string>/Users/you/Library/Logs/LexBunker/site-8080.log</string>
	<key>StandardErrorPath</key>
	<string>/Users/you/Library/Logs/LexBunker/site-8080.log</string>
</dict>
</plist>

PLIST;
		if ( null === $facts || lexbunker_login_item_plist( $facts ) !== $want ) {
			return 'The login item came out as ' . ( null === $facts ? 'nothing' : lexbunker_login_item_plist( $facts ) ) . '.';
		}
		$plain = lexbunker_login_item_found(
			array(
				'included' => $login_seen['script'],
				'ini'      => '',
				'workers'  => 'all',
				'wp_env'   => 'local',
				'host'     => '::1',
			) + $login_seen
		);
		$said  = array(
			'read back'           => lexbunker_login_item_file_runs( $want ) === lexbunker_login_item_runs( $facts ),
			'command'             => lexbunker_login_item_command( lexbunker_login_item_runs( $facts ) ),
			'no router, no ini'   => lexbunker_login_item_runs( (array) $plain ),
			'environment'         => $plain['env'] ?? null,
			'not a Mac'           => lexbunker_login_item_found( array( 'os' => 'Linux' ) + $login_seen ),
			'not local'           => lexbunker_login_item_found( array( 'environment' => 'production' ) + $login_seen ),
			'not built-in server' => lexbunker_login_item_found( array( 'sapi' => 'fpm-fcgi' ) + $login_seen ),
			'a port that is none' => lexbunker_login_item_found( array( 'port' => '8080; rm' ) + $login_seen ),
			'a host that is none' => lexbunker_login_item_found( array( 'host' => 'localhost -t /' ) + $login_seen ),
			'no user'             => lexbunker_login_item_found( array( 'uid' => -1 ) + $login_seen ),
			'this site'           => lexbunker_login_item_facts(),
		);
		// Homebrew's PHP, by the links that outlive `brew upgrade`, read through a made-up file system: each path and the real file it leads to.
		$cellar = '/opt/homebrew/Cellar/php/8.5.10/bin/php';
		$older  = '/usr/local/Cellar/php@8.4/8.4.12_1/bin/php';
		$disk   = array(
			$cellar                             => $cellar,
			'/opt/homebrew/bin/php'             => $cellar,
			$older                              => $older,
			'/usr/local/opt/php@8.4/bin/php'    => $older,
			'/usr/local/bin/php'                => '/usr/local/Cellar/php/8.5.10/bin/php',
			'/opt/example/Cellar/php/bin/php'   => '/opt/example/Cellar/php/bin/php',
		);
		$real   = static fn ( string $path ) => $disk[ $path ] ?? false;
		$said  += array(
			'Homebrew, linked'        => lexbunker_login_item_stable_php( $cellar, $real ),
			'Homebrew, a version'     => lexbunker_login_item_stable_php( $older, $real ),
			'Homebrew, not linked'    => lexbunker_login_item_stable_php( '/opt/homebrew/Cellar/php/8.3.1/bin/php', static fn ( string $path ) => '/opt/homebrew/Cellar/php/8.3.1/bin/php' === $path ? $path : false ),
			'not Homebrew'            => lexbunker_login_item_stable_php( '/opt/example/bin/php', $real ),
			'a Cellar of another kind' => lexbunker_login_item_stable_php( '/opt/example/Cellar/php/bin/php', $real ),
			// After an upgrade the link leads to the new file, and the item written before is still the one that would be written now.
			'upgraded'                => lexbunker_login_item_plist( (array) lexbunker_login_item_found( array( 'php' => lexbunker_login_item_stable_php( $cellar, $real ) ) + $login_seen ) ) === lexbunker_login_item_plist(
				(array) lexbunker_login_item_found(
					array(
						'php' => lexbunker_login_item_stable_php(
							'/opt/homebrew/Cellar/php/8.5.11/bin/php',
							static fn ( string $path ) => in_array( $path, array( '/opt/homebrew/bin/php', '/opt/homebrew/Cellar/php/8.5.11/bin/php' ), true ) ? '/opt/homebrew/Cellar/php/8.5.11/bin/php' : false
						),
					) + $login_seen
				)
			),
		);
		$wants = array(
			'read back'           => true,
			'command'             => "/opt/example/bin/php -c /opt/example/etc/php.ini -S localhost:8080 -t '/Users/you/Sites/Roe & Roe' /Users/you/Sites/router.php",
			'no router, no ini'   => array( '/opt/example/bin/php', '-S', '[::1]:8080', '-t', '/Users/you/Sites/Roe & Roe' ),
			'environment'         => array( 'WP_ENVIRONMENT_TYPE' => 'local' ),
			'not a Mac'           => null,
			'not local'           => null,
			'not built-in server' => null,
			'a port that is none' => null,
			'a host that is none' => null,
			'no user'             => null,
			'this site'           => null,
			'Homebrew, linked'        => '/opt/homebrew/bin/php',
			'Homebrew, a version'     => '/usr/local/opt/php@8.4/bin/php',
			'Homebrew, not linked'    => '/opt/homebrew/Cellar/php/8.3.1/bin/php',
			'not Homebrew'            => '/opt/example/bin/php',
			'a Cellar of another kind' => '/opt/example/Cellar/php/bin/php',
			'upgraded'                => true,
		);
		return $wants === $said ? true : 'The facts gave ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'login-item-state',
	'Start with the Mac',
	'Whether the site starts with the Mac is read from the file and launchctl: off with no file, out of date when the file is not what would be written now, turned off when macOS says so, on when loaded, on from the next login when written since the Mac started, and not loaded by macOS when older',
	static function () {
		$unknown = array(
			'code' => LEXBUNKER_LAUNCHCTL_UNKNOWN,
			'out'  => "Bad request.\nCould not find service \"org.lexbunker.site.8080\" in domain for user gui: 501\n",
		);
		$loaded  = array(
			'code' => 0,
			'out'  => "gui/501/org.lexbunker.site.8080 = {\n\tactive count = 0\n\tstate = not running\n\tlast exit code = (never exited)\n}\n",
		);
		$running = array(
			'code' => 0,
			'out'  => "gui/501/org.lexbunker.site.8080 = {\n\tactive count = 1\n\tstate = running\n\tpid = 4242\n}\n",
		);
		$base    = array(
			'file'     => 'right',
			'want'     => 'right',
			'print'    => $unknown,
			'disabled' => "disabled services = {\n\t\t\"org.example.other\" => disabled\n\t\t\"org.lexbunker.site.8080\" => enabled\n\t}\n",
			'label'    => 'org.lexbunker.site.8080',
			'written'  => 200,
			'booted'   => 100,
		);
		$said    = array(
			'no file'      => lexbunker_login_item_state( array( 'file' => null ) + $base ),
			'another file' => lexbunker_login_item_state( array( 'file' => 'old' ) + $base ),
			'disabled'     => lexbunker_login_item_state( array( 'disabled' => "disabled services = {\n\t\t\"org.lexbunker.site.8080\" => disabled\n\t}\n" ) + $base ),
			'loaded'       => lexbunker_login_item_state( array( 'print' => $loaded ) + $base ),
			'running'      => lexbunker_login_item_state( array( 'print' => $running ) + $base ),
			'written now'  => lexbunker_login_item_state( $base ),
			'not loaded'   => lexbunker_login_item_state( array( 'written' => 50 ) + $base ),
			'booted'       => lexbunker_login_item_booted( '{ sec = 1767000000, usec = 123 } Sat Jan  2 09:00:00 2027' ),
			'booted, none' => lexbunker_login_item_booted( '' ),
		);
		$wants   = array(
			'no file'      => array(
				'state'   => 'off',
				'running' => false,
			),
			'another file' => array(
				'state'   => 'stale',
				'running' => false,
			),
			'disabled'     => array(
				'state'   => 'disabled',
				'running' => false,
			),
			'loaded'       => array(
				'state'   => 'on',
				'running' => false,
			),
			'running'      => array(
				'state'   => 'on',
				'running' => true,
			),
			'written now'  => array(
				'state'   => 'next',
				'running' => false,
			),
			'not loaded'   => array(
				'state'   => 'skipped',
				'running' => false,
			),
			'booted'       => 1767000000,
			'booted, none' => 0,
		);
		return $wants === $said ? true : 'The states came out as ' . wp_json_encode( $said ) . '.';
	}
);

/**
 * Runs $then with made-up facts whose folders are the checks' own, and
 * launchctl answered as $print says; gives what $then returns and every
 * command it ran. The folders go when it ends.
 *
 * @param array    $seen  What the server shows, made up.
 * @param array    $print What `launchctl print` answers.
 * @param callable $then  Given the facts.
 * @return array{0: mixed, 1: list<string>}
 */
$login_with = static function ( array $seen, array $print, callable $then ): array {
	$home  = sys_get_temp_dir() . '/lblogin-' . wp_generate_password( 8, false );
	$facts = lexbunker_login_item_found( array( 'home' => $home ) + $seen );
	$ran   = array();
	$run   = static function ( array $argv ) use ( &$ran, $print ): array {
		$ran[] = implode( ' ', array_map( 'basename', array_slice( $argv, 0, 2 ) ) ) . ( isset( $argv[2] ) ? ' ' . basename( $argv[2] ) : '' );
		$said  = array(
			'print'          => $print,
			'print-disabled' => array(
				'code' => 0,
				'out'  => '',
			),
			'kern.boottime'  => array(
				'code' => 0,
				'out'  => '{ sec = 0, usec = 0 }',
			),
		);
		return $said[ $argv[1] ] ?? $said[ $argv[2] ?? '' ] ?? array(
			'code' => 0,
			'out'  => '',
		);
	};
	$given = static fn () => $facts;
	$where = static fn (): array => array(
		'uid'    => 501,
		'agents' => $facts['agents'] ?? '',
	);
	add_filter( 'lexbunker_login_item_facts', $given );
	add_filter( 'lexbunker_login_item_places', $where );
	add_filter( 'lexbunker_login_item_runner', static fn () => $run );
	try {
		return array( $then( $facts ), $ran );
	} finally {
		remove_filter( 'lexbunker_login_item_facts', $given );
		remove_filter( 'lexbunker_login_item_places', $where );
		remove_all_filters( 'lexbunker_login_item_runner' );
		// Only ever the checks' own folders: none were made when no facts were found.
		foreach ( $facts ? array( $facts['agents'], $facts['logs'] ) : array() as $folder ) {
			array_map( 'wp_delete_file', glob( $folder . '/*' ) ? glob( $folder . '/*' ) : array() );
			is_dir( $folder ) && rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the checks' own folder.
		}
		foreach ( $facts ? array( '/Library/LaunchAgents', '/Library/Logs', '/Library', '' ) : array() as $folder ) {
			is_dir( $home . $folder ) && rmdir( $home . $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the checks' own folder.
		}
	}
};

// Asks the login item's route, signed as the screen signs its requests or not.
$login_ask = static function ( string $method, ?bool $on = null, bool $signed = true ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/' . LEXBUNKER_REST . '/login-item' );
	if ( null !== $on ) {
		$request->set_body_params( array( 'on' => $on ) );
	}
	if ( $signed ) {
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	}
	return rest_do_request( $request );
};

$check(
	'login-item-route',
	'Start with the Mac',
	'Only an administrator in a browser sets whether the site starts with the Mac, only where it can: an application password, a request the screen did not sign, an editor and a site that is not a local php -S site on a Mac are refused, and the screen offers it only there',
	static function () use ( $login_seen, $login_with, $login_ask ) {
		global $wp_rest_application_password_uuid;
		$guards = array();
		foreach ( rest_get_server()->get_routes( LEXBUNKER_REST ) as $route => $handlers ) {
			foreach ( str_ends_with( $route, '/login-item' ) ? $handlers : array() as $handler ) {
				$guards[] = implode( '+', array_keys( $handler['methods'] ) ) . ' ' . $handler['permission_callback'];
			}
		}
		if ( array( 'GET lexbunker_can_set_login_item', 'POST lexbunker_can_set_login_item' ) !== $guards ) {
			return 'The login item route and its guards are: ' . implode( '; ', $guards ) . '.';
		}
		$said = array(
			'this site, read'     => $login_ask( 'GET' )->get_status(),
			'this site, write'    => $login_ask( 'POST', true )->get_status(),
			'this site, offered'  => lexbunker_login_item_offered(),
			'not a Mac'           => $login_with( array( 'os' => 'Linux' ) + $login_seen, array(), static fn () => $login_ask( 'POST', true )->get_status() )[0],
			'not local'           => $login_with( array( 'environment' => 'staging' ) + $login_seen, array(), static fn () => $login_ask( 'POST', true )->get_status() )[0],
			'not built-in server' => $login_with( array( 'sapi' => 'apache2handler' ) + $login_seen, array(), static fn () => $login_ask( 'POST', true )->get_status() )[0],
		);
		[ $more, $ran ] = $login_with(
			$login_seen,
			array(
				'code' => LEXBUNKER_LAUNCHCTL_UNKNOWN,
				'out'  => '',
			),
			static function ( array $facts ) use ( $login_ask ) {
				global $wp_rest_application_password_uuid;
				$path = lexbunker_login_item_path( $facts );
				$said = array( 'offered' => lexbunker_login_item_offered() );
				try {
					// As WordPress marks a request that signed in with an application password, which is what an agent has.
					$wp_rest_application_password_uuid = 'scorecard';
					$said['application password']      = $login_ask( 'POST', true )->get_status();
					$said['application password, read'] = $login_ask( 'GET' )->get_status();
				} finally {
					$wp_rest_application_password_uuid = null;
				}
				$said['not signed'] = $login_ask( 'POST', true, false )->get_status();
				$editor             = wp_insert_user(
					array(
						'user_login' => 'scorecard-login-editor',
						'user_pass'  => wp_generate_password(),
						'role'       => 'editor',
					)
				);
				wp_set_current_user( (int) $editor );
				$said['an editor']          = $login_ask( 'POST', true )->get_status();
				$said['an editor, offered'] = lexbunker_login_item_offered();
				wp_set_current_user( 1 );
				wp_delete_user( (int) $editor );
				$said['written by those'] = file_exists( $path );
				$on                       = $login_ask( 'POST', true )->get_data();
				$said['on']               = $on['state'] ?? $on;
				$said['the file']         = is_file( $path ) && file_get_contents( $path ) === lexbunker_login_item_plist( $facts ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the checks' own file.
				$said['read']             = $login_ask( 'GET' )->get_data()['state'] ?? '';
				$off                      = $login_ask( 'POST', false )->get_data();
				$said['off']              = $off['state'] ?? $off;
				$said['gone']             = ! file_exists( $path );
				return $said;
			}
		);
		$said += $more;
		$said['commands'] = $ran;
		// Loaded and running is the server answering: it is not unloaded, and its file still goes.
		[ $running, $ran ] = $login_with(
			$login_seen,
			array(
				'code' => 0,
				'out'  => "state = running\n\tpid = 4242\n",
			),
			static function ( array $facts ) use ( $login_ask ) {
				$login_ask( 'POST', true );
				$login_ask( 'POST', false );
				return ! file_exists( lexbunker_login_item_path( $facts ) );
			}
		);
		$said['running, gone']     = $running;
		$said['running, unloaded'] = in_array( 'launchctl bootout org.lexbunker.site.8080', $ran, true );
		$wants                     = array(
			'this site, read'             => 404,
			'this site, write'            => 404,
			'this site, offered'          => false,
			'not a Mac'                   => 404,
			'not local'                   => 404,
			'not built-in server'         => 404,
			'offered'                     => true,
			'application password'        => 403,
			'application password, read'  => 403,
			'not signed'                  => 403,
			'an editor'                   => 403,
			'an editor, offered'          => false,
			'written by those'            => false,
			'on'                          => 'next',
			'the file'                    => true,
			'read'                        => 'next',
			'off'                         => 'off',
			'gone'                        => true,
			// Written, checked, enabled, never bootstrapped; known to launchctl only when loaded, so nothing is unloaded.
			'commands'                    => array(
				'plutil -lint -s',
				'launchctl enable org.lexbunker.site.8080',
				'launchctl print org.lexbunker.site.8080',
				'launchctl print-disabled 501',
				'sysctl -n kern.boottime',
				'launchctl print org.lexbunker.site.8080',
				'launchctl print-disabled 501',
				'sysctl -n kern.boottime',
				'launchctl print org.lexbunker.site.8080',
				'launchctl print org.lexbunker.site.8080',
				'launchctl print-disabled 501',
				'sysctl -n kern.boottime',
			),
			'running, gone'               => true,
			'running, unloaded'           => false,
		);
		return $wants === $said ? true : 'The route answered ' . wp_json_encode( $said ) . '.';
	}
);

$check(
	'cli-login-item',
	'Start with the Mac',
	'`wp lexbunker login-item` says what the login item serving this site\'s folder runs and takes it away with `off`; `on` is refused with where to turn it on, since only the running server knows its address and router',
	static function () use ( $login_seen, $login_with, $wp ) {
		return $login_with(
			array( 'root' => ABSPATH ) + $login_seen,
			array(
				'code' => 0,
				'out'  => "state = not running\n",
			),
			static function ( array $facts ) use ( $wp ) {
				$none = $wp( 'login-item' );
				lexbunker_login_item_on( $facts );
				// The server names its folder by its real path, and WordPress may be in a folder inside the one it serves.
				$found = array(
					'this folder'      => lexbunker_login_item_files( $facts['agents'], ABSPATH ),
					'by another name'  => lexbunker_login_item_files( $facts['agents'], ABSPATH . 'wp-content/..' ),
					'a folder inside'  => lexbunker_login_item_files( $facts['agents'], ABSPATH . 'wp-content/' ),
					'a folder outside' => lexbunker_login_item_files( $facts['agents'], dirname( ABSPATH ) ),
				);
				$status = $wp( 'login-item status' );
				$on     = $wp( 'login-item on' );
				$off    = $wp( 'login-item off' );
				$said   = array(
					'found'  => $found,
					'none'   => array( $none->return_code, $none->stdout ),
					'status' => array( $status->return_code, $status->stdout, $status->stderr ),
					'on'     => array( $on->return_code, str_contains( $on->stderr, 'More menu' ) ),
					'off'    => array( $off->return_code, $off->stdout, file_exists( lexbunker_login_item_path( $facts ) ) ),
				);
				$path   = lexbunker_login_item_path( $facts );
				$wants  = array(
					'found'  => array(
						'this folder'      => array( $path ),
						'by another name'  => array( $path ),
						'a folder inside'  => array( $path ),
						'a folder outside' => array(),
					),
					'none'   => array( 0, 'Success: No login item starts this site when the Mac starts.' ),
					'status' => array( 0, $path . ' runs ' . lexbunker_login_item_command( lexbunker_login_item_runs( $facts ) ) . "\nmacOS has it loaded.", 'Warning: The PHP it starts, /opt/example/bin/php, is no longer there. Choose "Start when this Mac starts" in the More menu on the site to write it again.' ),
					'on'     => array( 1, true ),
					'off'    => array( 0, 'Success: Removed ' . $path . '. This site no longer starts when the Mac starts.', false ),
				);
				return $wants === $said ? true : 'The command answered ' . wp_json_encode( $said ) . '.';
			}
		)[0];
	}
);

$check(
	'login-item-log',
	'Start with the Mac',
	'The login item\'s log is kept short: a small log is left byte for byte, and one grown past its limit is cut in place to its newest lines, from the start of a line, so the record of a failed start stays',
	static function () use ( $login_seen, $login_with ) {
		return $login_with(
			$login_seen,
			array(
				'code' => LEXBUNKER_LAUNCHCTL_UNKNOWN,
				'out'  => '',
			),
			static function ( array $facts ): string|bool {
				// phpcs:disable WordPress.WP.AlternativeFunctions -- the checks' own made-up log.
				$log = lexbunker_login_item_log( $facts );
				wp_mkdir_p( $facts['logs'] );
				$small = "[Mon Mar  3 10:00:00 2031] PHP Development Server (http://localhost:8080) started\n";
				file_put_contents( $log, $small );
				$inode = fileinode( $log );
				lexbunker_login_item_status( $facts );
				if ( file_get_contents( $log ) !== $small ) {
					return 'A small log was changed: ' . wp_json_encode( file_get_contents( $log ) ) . '.';
				}
				$failed = "[Tue Mar  4 09:00:00 2031] Failed to listen on localhost:8080 (reason: Address already in use)\n";
				$line   = "[Mon Mar  3 10:00:01 2031] [::1]:50000 Accepted\n";
				file_put_contents( $log, str_repeat( $line, (int) ceil( LEXBUNKER_LOGIN_LOG_MOST / strlen( $line ) ) + 1 ) . $failed );
				lexbunker_login_item_status( $facts );
				clearstatcache();
				$now = (string) file_get_contents( $log );
				// phpcs:enable WordPress.WP.AlternativeFunctions
				if ( strlen( $now ) > LEXBUNKER_LOGIN_LOG_KEPT || ! str_ends_with( $now, $failed ) || ! str_starts_with( $now, '[' ) || fileinode( $log ) !== $inode ) {
					return 'A long log was left at ' . strlen( $now ) . ' bytes, beginning ' . wp_json_encode( substr( $now, 0, 40 ) ) . ', ending ' . wp_json_encode( substr( $now, -100 ) ) . ( fileinode( $log ) !== $inode ? ', and was written anew' : '' ) . '.';
				}
				return true;
			}
		)[0];
	}
);
