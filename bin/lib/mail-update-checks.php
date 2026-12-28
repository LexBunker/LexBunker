<?php
/**
 * The scorecard's checks of "Update" in the Mail dialog
 * (includes/mail-update.php), required by bin/scorecard.php after the mail
 * tools' checks: `$check`, `$mail_ask` and the made-up Apple Mail store are
 * that file's. The cases are their own, made here and forgotten after.
 *
 * @package LexBunker
 */

const MAIL_UPDATE_BATCHES = 20;
/** Of the address's six messages, the five whose file is on disk: Update adds none that Mail has not downloaded. */
const MAIL_UPDATE_ON_DISK = 5;

$mail_update_term = wp_insert_term( 'Mail update case', LEXBUNKER_CASE );
$mail_update_case = is_wp_error( $mail_update_term ) ? 0 : (int) $mail_update_term['term_id'];

/**
 * Presses Update for one address as the dialog does: a batch at a time until the route says there is no more.
 *
 * @param array $more What to add to the request: `mailbox` and `skip_automated`.
 * @return array{status: int, added: int, completed: int, held: int, left_out: int}
 */
$mail_update_press = static function ( int $case_id, string $address, array $more = array() ) use ( $mail_ask ): array {
	$sum    = array(
		'status'    => 200,
		'added'     => 0,
		'completed' => 0,
		'held'      => 0,
		'left_out' => 0,
		'failed'   => 0,
	);
	$offset = 0;
	for ( $i = 0; $i < MAIL_UPDATE_BATCHES; $i++ ) {
		$answer = $mail_ask( 'POST', '/mail/update', array( 'case' => $case_id, 'address' => $address, 'offset' => $offset ) + $more );
		if ( 200 !== $answer->get_status() ) {
			$sum['status'] = $answer->get_status();
			return $sum;
		}
		$data              = $answer->get_data();
		$sum['added']     += $data['added'];
		$sum['completed'] += $data['completed'];
		$sum['held']      += $data['held'] + $data['kept'];
		$sum['left_out']  += $data['left_out'];
		$sum['failed']    += count( $data['failed'] );
		$offset            = $data['next'];
		if ( ! $data['more'] ) {
			break;
		}
	}
	return $sum;
};

$check(
	'mail-update-saved-addresses',
	'Mail',
	'Update adds only the messages the case lacks, for an address the case was searched for: nothing for an address never searched, the same again adds nothing, and the address\'s record is written again',
	static function () use ( $mail_update_case, $mail_update_press, $mail_ask ) {
		$held = static fn (): int => count( lexbunker_mail_keys( $mail_update_case ) );
		if ( 400 !== $mail_update_press( $mail_update_case, GENERATED_MAIL_COUNSEL )['status'] || 0 !== $held() ) {
			return 'Update looked for an address the case was never searched for.';
		}
		$saved = $mail_ask( 'GET', '/mail/saved', array( 'case' => $mail_update_case ) )->get_data();
		if ( array() !== $saved['addresses'] ) {
			return 'Addresses were saved before any search: ' . wp_json_encode( $saved );
		}
		$mail_ask( 'GET', '/mail/find', array( 'case' => $mail_update_case, 'address' => GENERATED_MAIL_COUNSEL ) );
		$first = $mail_update_press( $mail_update_case, GENERATED_MAIL_COUNSEL );
		if ( 200 !== $first['status'] || $first['added'] < 1 || $first['added'] + $first['failed'] !== MAIL_UPDATE_ON_DISK || $held() !== $first['added'] ) {
			return 'Update the first time: ' . wp_json_encode( $first ) . ', the case holds ' . $held() . '.';
		}
		$second = $mail_update_press( $mail_update_case, GENERATED_MAIL_COUNSEL );
		if ( 0 !== $second['added'] || $second['held'] < $first['added'] || $held() !== $first['added'] ) {
			return 'Update the second time: ' . wp_json_encode( $second ) . '.';
		}
		$other = $mail_update_press( $mail_update_case, GENERATED_MAIL_CLERK );
		if ( 400 !== $other['status'] || $held() !== $first['added'] ) {
			return 'Update for an address never searched: ' . wp_json_encode( $other ) . '.';
		}
		$record = lexbunker_mail_coverage_records( $mail_update_case )[ GENERATED_MAIL_COUNSEL ] ?? array();
		return 6 === ( $record['matches'] ?? 0 ) && ! empty( $record['reviewed_at'] ) ? true : 'The record after Update: ' . wp_json_encode( $record ) . '.';
	}
);

$check(
	'mail-update-automated',
	'Mail',
	'Update with "Leave out automated notices" adds a message a person sent and leaves one a machine sent; without it both are added, and a mailbox given is the one searched',
	static function () use ( $mail_update_press, $mail_ask ) {
		$box = sys_get_temp_dir() . '/lbmail-update-' . wp_generate_password( 8, false );
		mkdir( $box );
		$write = static function ( string $id, string $extra ) use ( $box ): void {
			$head = "From: jane@example.test\r\nTo: sam@lawfirm.example\r\nSubject: Note {$id}\r\nDate: Mon, 3 Mar 2031 10:00:00 -0500\r\nMessage-ID: <{$id}@example.test>\r\n{$extra}Content-Type: text/plain\r\n\r\nHello.\r\n";
			file_put_contents( "{$box}/{$id}.eml", $head ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		$write( 'by-hand', '' );
		$write( 'by-machine', "Auto-Submitted: auto-replied\r\n" );
		$out = true;
		foreach ( array( true => array( 1, 1 ), false => array( 2, 0 ) ) as $skip => $want ) {
			$term = wp_insert_term( 'Mail update box ' . (int) $skip, LEXBUNKER_CASE );
			$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
			$mail_ask( 'GET', '/mail/find', array( 'case' => $id, 'address' => 'jane@example.test', 'mailbox' => $box ) );
			$sum = $mail_update_press( $id, 'jane@example.test', array( 'mailbox' => $box, 'skip_automated' => (bool) $skip ) );
			if ( array( $want[0], $want[1] ) !== array( $sum['added'], $sum['left_out'] ) ) {
				$out = 'With automated notices ' . ( $skip ? 'left out' : 'kept' ) . ': ' . wp_json_encode( $sum ) . '.';
			}
			if ( $id ) {
				lexbunker_forget_case( $id );
			}
		}
		array_map( 'unlink', glob( "{$box}/*.eml" ) ?: array() );
		rmdir( $box );
		return $out;
	}
);

$check(
	'mail-keep-addresses',
	'Mail',
	'An address kept without being searched is listed with its roles, adds no message by itself, and Update then adds its mail; a domain is kept; two addresses at once are refused; removing one forgets it. Asked for, the list says what the case holds of each: nothing counted until Mail is looked through, the count and the newest day after Update, none for an address in nobody\'s mail, and a count is forgotten when the roles it was made for change',
	static function () use ( $mail_update_press, $mail_ask ) {
		$term = wp_insert_term( 'Mail keep case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$keep = static fn ( string $address, array $roles = array() ) => $mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => $address, 'roles' => $roles ?: array( 'from', 'to', 'cc' ) ) );
		$out  = true;
		if ( 200 !== $keep( strtoupper( GENERATED_MAIL_COUNSEL ), array( 'from' ) )->get_status() || 200 !== $keep( '@court.example' )->get_status() ) {
			$out = 'An address was not kept.';
		} elseif ( 400 !== $keep( GENERATED_MAIL_COUNSEL . ',' . GENERATED_MAIL_CLERK )->get_status() ) {
			$out = 'Two addresses were kept as one.';
		} else {
			$saved = $mail_ask( 'GET', '/mail/saved', array( 'case' => $id ) )->get_data();
			if ( array( GENERATED_MAIL_COUNSEL, '@court.example' ) !== $saved['addresses'] || array( 'from' ) !== $saved['kept'][0]['roles'] || ! $saved['auto'] || 0 !== count( lexbunker_mail_keys( $id ) ) ) {
				$out = 'The kept list: ' . wp_json_encode( $saved ) . '.';
			} else {
				$keep( GENERATED_MAIL_COUNSEL );
				$sum = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
				if ( 200 !== $sum['status'] || $sum['added'] < 1 || count( lexbunker_mail_keys( $id ) ) !== $sum['added'] ) {
					$out = 'Update after keeping: ' . wp_json_encode( $sum ) . '.';
				}
				// What the dialog's list of kept addresses says of each, which is asked for apart: the plain list carries none of it.
				$rows   = static fn (): array => array_column( $mail_ask( 'GET', '/mail/saved', array( 'case' => $id, 'coverage' => true ) )->get_data()['kept'], null, 'address' );
				$before = $rows();
				$first  = $before[ GENERATED_MAIL_COUNSEL ];
				$domain = $before['@court.example'];
				$keep( 'nobody@poe-law.example' );
				$mail_update_press( $id, 'nobody@poe-law.example' );
				$none = $rows()['nobody@poe-law.example'];
				$keep( GENERATED_MAIL_COUNSEL );
				$same = $rows()[ GENERATED_MAIL_COUNSEL ]['mailbox_matches'];
				$keep( GENERATED_MAIL_COUNSEL, array( 'to' ) );
				$changed = $rows()[ GENERATED_MAIL_COUNSEL ];
				$keep( GENERATED_MAIL_COUNSEL );
				$mail_ask( 'POST', '/mail/unkeep', array( 'case' => $id, 'address' => 'nobody@poe-law.example' ) );
				$said = '';
				if ( isset( $saved['kept'][0]['coverage'] ) ) {
					$said = 'Not asked for, the kept list says what the case holds: ' . wp_json_encode( $saved['kept'][0] ) . '.';
				} elseif ( $first['messages_added'] !== $sum['added'] || $first['mailbox_matches'] < $sum['added'] || null === $first['counted_at'] || ! preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $first['last_message_date'] ) || array( 'from', 'to', 'cc' ) !== $first['roles'] ) {
					$said = 'After Update the address is listed as: ' . wp_json_encode( $first ) . '.';
				} elseif ( null !== $domain['mailbox_matches'] || 'unknown' !== $domain['coverage'] || null !== $domain['counted_at'] ) {
					$said = 'A domain kept and never looked for is listed as: ' . wp_json_encode( $domain ) . '.';
				} elseif ( 0 !== $none['mailbox_matches'] || 0 !== $none['messages_added'] || null === $none['counted_at'] ) {
					$said = 'An address in nobody\'s mail is listed, after Update, as: ' . wp_json_encode( $none ) . '.';
				} elseif ( $same !== $first['mailbox_matches'] || null !== $changed['mailbox_matches'] || null !== $changed['counted_at'] || 'unknown' !== $changed['coverage'] ) {
					$said = 'Kept again with the same roles the count is ' . wp_json_encode( $same ) . '; with other roles the address is listed as: ' . wp_json_encode( $changed ) . '.';
				}
				$out = true === $out && '' !== $said ? $said : $out;
				$mail_ask( 'POST', '/mail/unkeep', array( 'case' => $id, 'address' => '@court.example' ) );
				$after = $mail_ask( 'GET', '/mail/saved', array( 'case' => $id ) )->get_data();
				if ( true === $out && array( GENERATED_MAIL_COUNSEL ) !== $after['addresses'] ) {
					$out = 'After removing: ' . wp_json_encode( $after ) . '.';
				}
			}
		}
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-auto-update',
	'Mail',
	'The automatic update is due once an interval: it adds the kept addresses\' mail once, a second call inside the interval is not due, the switch off stops it, and an unreadable store is not due and raises no error',
	static function () use ( $mail_update_press, $mail_ask ) {
		$term = wp_insert_term( 'Mail auto case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$turn = static function () use ( $id, $mail_update_press ): array {
			$claim = lexbunker_mail_auto_claim( $id );
			$added = 0;
			foreach ( $claim['addresses'] as $address ) {
				$added += $mail_update_press( $id, $address, array( 'skip_automated' => $claim['skip_automated'] ) )['added'];
			}
			return array( $claim['due'], $added );
		};
		$wait = static function () use ( $id ): void {
			global $wpdb;
			$then = time() - ( LEXBUNKER_MAIL_AUTO_MINUTES + 1 ) * MINUTE_IN_SECONDS;
			lexbunker_mail_keep_save( $id, array( 'auto_at' => $then ) );
			$wpdb->update( $wpdb->options, array( 'option_value' => (string) $then ), array( 'option_name' => LEXBUNKER_MAIL_AUTO_TURN . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the turn's row, as lexbunker_mail_auto_turn() writes it.
		};
		$out  = true;
		if ( array( false, 0 ) !== $turn() ) {
			$out = 'An update was due with no address kept.';
		}
		lexbunker_mail_keep_address( $id, GENERATED_MAIL_COUNSEL, array() );
		$first = $turn();
		if ( true !== $first[0] || $first[1] < 1 || count( lexbunker_mail_keys( $id ) ) !== $first[1] ) {
			$out = 'The first automatic update: ' . wp_json_encode( $first ) . '.';
		} elseif ( array( false, 0 ) !== $turn() ) {
			$out = 'A second update inside the interval was due.';
		} else {
			$wait();
			if ( array( true, 0 ) !== $turn() ) {
				$out = 'The update after the interval added again.';
			}
			$wait();
			$mail_ask( 'POST', '/mail/settings', array( 'case' => $id, 'auto' => false ) );
			if ( array( false, 0 ) !== $turn() ) {
				$out = 'The update ran with the switch off.';
			}
			$mail_ask( 'POST', '/mail/settings', array( 'case' => $id, 'auto' => true ) );
			$gone   = static fn () => '/no/such/mail/store';
			$before = lexbunker_mail_keep_settings( $id )['auto_at'];
			add_filter( 'lexbunker_mail_store', $gone );
			$unreadable = lexbunker_mail_auto_claim( $id );
			remove_filter( 'lexbunker_mail_store', $gone );
			if ( $unreadable['due'] || lexbunker_mail_keep_settings( $id )['auto_at'] !== $before ) {
				$out = 'An unreadable store was due.';
			}
		}
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-auto-one-turn',
	'Mail',
	'Two that ask for a case\'s automatic update at the same moment get one turn between them, the first time and after the interval, and forgetting the case takes its turn away',
	static function () {
		global $wpdb;
		$term = wp_insert_term( 'Mail one turn', LEXBUNKER_CASE );
		if ( is_wp_error( $term ) ) {
			return 'The case could not be made: ' . $term->get_error_message();
		}
		$id    = (int) $term['term_id'];
		$now   = time();
		$first = array( lexbunker_mail_auto_turn( $id, $now ), lexbunker_mail_auto_turn( $id, $now ) );
		$then  = $now - ( LEXBUNKER_MAIL_AUTO_MINUTES + 1 ) * MINUTE_IN_SECONDS;
		$wpdb->update( $wpdb->options, array( 'option_value' => (string) $then ), array( 'option_name' => LEXBUNKER_MAIL_AUTO_TURN . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the turn's row, as lexbunker_mail_auto_turn() writes it.
		$later = array( lexbunker_mail_auto_turn( $id, $now ), lexbunker_mail_auto_turn( $id, $now ) );
		lexbunker_forget_case( $id );
		$left = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", LEXBUNKER_MAIL_AUTO_TURN . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above.
		if ( array( true, false ) !== $first || array( true, false ) !== $later ) {
			return 'Asked twice at once, the turns given were ' . wp_json_encode( $first ) . ' and, after the interval, ' . wp_json_encode( $later ) . '.';
		}
		return '0' === (string) $left ? true : 'The forgotten case still has its turn.';
	}
);

$check(
	'mail-update-command',
	'Mail',
	'The command\'s update goes through every kept address and adds what the case lacks, as the button does: one row per address, a second run adds nothing, one address can be named, a name not kept is refused, the case\'s choice about automated notices is used unless overridden, and the record is written again',
	static function () use ( $mail_ask ) {
		$term = wp_insert_term( 'Mail update command case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$out  = true;
		foreach ( array( GENERATED_MAIL_COUNSEL, GENERATED_MAIL_CLERK ) as $address ) {
			$mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => $address, 'roles' => array( 'from', 'to', 'cc' ) ) );
		}
		$first = lexbunker_mail_update_case( $id, GENERATED_MAIL_COUNSEL );
		$all   = lexbunker_mail_update_case( $id );
		$again = lexbunker_mail_update_case( $id );
		$other = lexbunker_mail_update_case( $id, 'nobody@example.test' );
		if ( is_wp_error( $first ) || is_wp_error( $all ) || is_wp_error( $again ) || ! is_wp_error( $other ) ) {
			$out = 'An update did not answer as it should.';
		} elseif ( 1 !== count( $first ) || 2 !== count( $all ) || $first[0]['added'] + count( $first[0]['failed'] ) !== MAIL_UPDATE_ON_DISK ) {
			$out = 'Rows or counts: ' . wp_json_encode( array( $first, $all ) ) . '.';
		} elseif ( array_sum( array_column( $again, 'added' ) ) || $first[0]['stalled'] || $all[0]['stalled'] ) {
			$out = 'The second run added or stalled: ' . wp_json_encode( $again ) . '.';
		} elseif ( count( lexbunker_mail_keys( $id ) ) < $first[0]['added'] || empty( lexbunker_mail_coverage_records( $id )[ GENERATED_MAIL_COUNSEL ]['reviewed_at'] ) ) {
			$out = 'The case or its record after the update.';
		}
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-update-late-attachments',
	'Mail',
	'A message added before Mail downloaded its attachments is given them by the next update once Mail has them: its PDF as one more paper and counted as completed, a file that is not a PDF by name and not counted, and it is not read again while Mail has nothing new of it',
	static function () use ( $mail_update_press, $mail_ask ) {
		$beside = glob( (string) lexbunker_mail_store() . '/*/*/*/Data/1/Attachments/1004' )[0] ?? '';
		$away   = $beside . '-away';
		$photo  = "{$beside}/3/photo.jpg";
		if ( '' === $beside || ! rename( $beside, $away ) ) {
			return 'The made-up store has no attachments beside message 1004 to take away.';
		}
		$term = wp_insert_term( 'Mail late attachments case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$out  = ( static function () use ( $id, $beside, $away, $photo, $mail_update_press, $mail_ask ) {
			$mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL, 'roles' => array( 'from', 'to', 'cc' ) ) );
			// What an update would read again, as it stands: Mail's numbers of the messages it would complete.
			$wants   = static fn (): array => lexbunker_mail_to_complete( $id, lexbunker_mail_keys( $id ), lexbunker_mail_find( GENERATED_MAIL_COUNSEL, LEXBUNKER_MAIL_ROLES )['messages'] );
			$papers  = static fn (): array => lexbunker_paper_ids( $id );
			$states  = static function () use ( $id ): string {
				$paper = lexbunker_mail_keys( $id )['m1004@poe-law.example'] ?? 0;
				$mail  = lexbunker_mail_envelope( $paper );
				$page  = (string) ( lexbunker_page( $paper, 1 )['body'] ?? '' );
				return implode( ', ', array_map( static fn ( array $file ): string => "{$file['name']} {$file['state']}", $mail['attachments'] ) ) . "; {$mail['absent']} absent; " . ( preg_match( '/^Attachments: .*$/m', $page, $line ) ? $line[0] : 'no line of attachments' );
			};
			$first = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			$was   = $states();
			if ( 200 !== $first['status'] || 'Exhibit A.pdf absent, photo.jpg absent; 2 absent; Attachments: Exhibit A.pdf (not downloaded in Mail), photo.jpg (not downloaded in Mail)' !== $was ) {
				return 'Added before Mail had its attachments, 1004 reads: ' . $was . ' (' . wp_json_encode( $first ) . ').';
			}
			$count = count( $papers() );
			$same  = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			if ( array() !== $wants() || 0 !== $same['completed'] || 0 !== $same['added'] ) {
				return 'With nothing new in Mail, an update would read again ' . wp_json_encode( $wants() ) . ' and said ' . wp_json_encode( $same ) . '.';
			}
			rename( $away, $beside );
			if ( array( 1004 ) !== $wants() ) {
				return 'Once Mail had Exhibit A, an update would read again ' . wp_json_encode( $wants() ) . '.';
			}
			$given = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			$now   = $states();
			if ( 1 !== $given['completed'] || 0 !== $given['added'] || $count + 1 !== count( $papers() ) || 'Exhibit A.pdf kept, photo.jpg absent; 1 absent; Attachments: Exhibit A.pdf, photo.jpg (not downloaded in Mail)' !== $now ) {
				return 'Once Mail had Exhibit A, the update said ' . wp_json_encode( $given ) . ', the case went from ' . $count . ' papers to ' . count( $papers() ) . ', and 1004 reads: ' . $now . '.';
			}
			$held  = $papers();
			$again = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			if ( array() !== $wants() || 0 !== $again['completed'] || $held !== $papers() ) {
				return 'Updated again with nothing new, it would read again ' . wp_json_encode( $wants() ) . ' and said ' . wp_json_encode( $again ) . '.';
			}
			// A file that is not a PDF arrives: named as Mail has it, with no paper, and not said to be added.
			mkdir( dirname( $photo ) );
			file_put_contents( $photo, 'JFIF made-up photograph' );
			$photo_in = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			$last     = $states();
			if ( 0 !== $photo_in['completed'] || $held !== $papers() || 'Exhibit A.pdf kept, photo.jpg listed; 0 absent; Attachments: Exhibit A.pdf, photo.jpg' !== $last ) {
				return 'Once Mail had the photograph, the update said ' . wp_json_encode( $photo_in ) . ' and 1004 reads: ' . $last . '.';
			}
			$after = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			return array() === $wants() && 0 === $after['completed'] && $held === $papers() ? true : 'With every attachment in, an update would read again ' . wp_json_encode( $wants() ) . ' and said ' . wp_json_encode( $after ) . '.';
		} )();
		// The store is put back as it was for the checks after this one.
		is_dir( $away ) && rename( $away, $beside );
		is_file( $photo ) && unlink( $photo );
		is_dir( dirname( $photo ) ) && rmdir( dirname( $photo ) );
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-update-late-failed',
	'Mail',
	'A message whose attachments Mail downloaded since but which cannot be read is counted as failed by the update that tries it, is not tried or told again while Mail has nothing new of it, and is completed once Mail has',
	static function () use ( $mail_update_press, $mail_ask ) {
		$beside = glob( (string) lexbunker_mail_store() . '/*/*/*/Data/1/Attachments/1004' )[0] ?? '';
		$file   = glob( (string) lexbunker_mail_store() . '/*/*/*/Data/1/Messages/1004.partial.emlx' )[0] ?? '';
		$away   = $beside . '-away';
		$whole  = '' === $file ? '' : (string) file_get_contents( $file );
		$photo  = "{$beside}/3/photo.jpg";
		if ( '' === $beside || '' === $whole || ! rename( $beside, $away ) ) {
			return 'The made-up store has no message 1004 with attachments beside it to take away.';
		}
		$term = wp_insert_term( 'Mail late failed case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$out  = ( static function () use ( $id, $beside, $away, $file, $whole, $photo, $mail_update_press, $mail_ask ) {
			$mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL, 'roles' => array( 'from', 'to', 'cc' ) ) );
			$wants = static fn (): array => lexbunker_mail_to_complete( $id, lexbunker_mail_keys( $id ), lexbunker_mail_find( GENERATED_MAIL_COUNSEL, LEXBUNKER_MAIL_ROLES )['messages'] );
			$first = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			// Mail downloads the attachments, but the message's own file can no longer be read.
			rename( $away, $beside );
			file_put_contents( $file, 'not a message Mail wrote' );
			if ( 200 !== $first['status'] || array( 1004 ) !== $wants() ) {
				return 'Once Mail had Exhibit A, an update would read again ' . wp_json_encode( $wants() ) . ' (' . wp_json_encode( $first ) . ').';
			}
			$broken = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			if ( 1 !== $broken['failed'] || 0 !== $broken['completed'] ) {
				return 'With its file unreadable, the update said ' . wp_json_encode( $broken ) . '.';
			}
			$again = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			file_put_contents( $file, $whole );
			if ( 0 !== $again['failed'] || 0 !== $again['completed'] || array() !== $wants() ) {
				return 'Updated again with nothing new in Mail, the update said ' . wp_json_encode( $again ) . ' and would read again ' . wp_json_encode( $wants() ) . '.';
			}
			// Something new of the message in Mail: it is tried again, and its file reads now.
			mkdir( dirname( $photo ) );
			file_put_contents( $photo, 'JFIF made-up photograph' );
			$given = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			return 1 === $given['completed'] && 0 === $given['failed'] && array() === $wants() ? true : 'Once Mail had the photograph as well, the update said ' . wp_json_encode( $given ) . ' and would read again ' . wp_json_encode( $wants() ) . '.';
		} )();
		// The store is put back as it was for the checks after this one.
		file_put_contents( $file, $whole );
		is_dir( $away ) && rename( $away, $beside );
		is_file( $photo ) && unlink( $photo );
		is_dir( dirname( $photo ) ) && rmdir( dirname( $photo ) );
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-update-late-unwritten',
	'Mail',
	'A message whose PDF Mail downloaded since but whose copy the site cannot write is counted as failed by the update that tries it, is not tried or told again while Mail has nothing new of it, and is completed once Mail has',
	static function () use ( $mail_update_press, $mail_ask ) {
		$beside = glob( (string) lexbunker_mail_store() . '/*/*/*/Data/1/Attachments/1004' )[0] ?? '';
		$away   = $beside . '-away';
		$photo  = "{$beside}/3/photo.jpg";
		if ( '' === $beside || ! rename( $beside, $away ) ) {
			return 'The made-up store has no attachments beside message 1004 to take away.';
		}
		$term = wp_insert_term( 'Mail late unwritten case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$copy = '';
		$out  = ( static function () use ( $id, $beside, $away, $photo, &$copy, $mail_update_press, $mail_ask ) {
			$mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL, 'roles' => array( 'from', 'to', 'cc' ) ) );
			$wants = static fn (): array => lexbunker_mail_to_complete( $id, lexbunker_mail_keys( $id ), lexbunker_mail_find( GENERATED_MAIL_COUNSEL, LEXBUNKER_MAIL_ROLES )['messages'] );
			$first = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			$paper = lexbunker_mail_keys( $id )['m1004@poe-law.example'] ?? 0;
			$absent = static fn (): int => (int) get_post_meta( $paper, '_lexbunker_partial', true );
			// Mail downloads Exhibit A, but a folder stands where the site would write its copy (lexbunker_mail_keep_pdf()).
			rename( $away, $beside );
			$copy = dirname( (string) get_post_meta( $paper, '_lexbunker_path', true ) ) . '/' . sanitize_file_name( 'Exhibit A' ) . ' ' . substr( sha1( 'm1004@poe-law.example' ), 0, 8 ) . '-1.pdf';
			if ( 200 !== $first['status'] || ! $paper || ! mkdir( $copy ) || array( 1004 ) !== $wants() ) {
				return 'Once Mail had Exhibit A, an update would read again ' . wp_json_encode( $wants() ) . ' (' . wp_json_encode( $first ) . ').';
			}
			$broken = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			if ( 1 !== $broken['failed'] || 0 !== $broken['completed'] || 2 !== $absent() ) {
				return 'With its copy unwritable, the update said ' . wp_json_encode( $broken ) . ' and the message lacks ' . $absent() . ' attachments.';
			}
			$again = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			rmdir( $copy );
			if ( 0 !== $again['failed'] || 0 !== $again['completed'] || array() !== $wants() ) {
				return 'Updated again with nothing new in Mail, the update said ' . wp_json_encode( $again ) . ' and would read again ' . wp_json_encode( $wants() ) . '.';
			}
			// Something new of the message in Mail: it is tried again, and its copy is written now.
			mkdir( dirname( $photo ) );
			file_put_contents( $photo, 'JFIF made-up photograph' );
			$given = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			return 1 === $given['completed'] && 0 === $given['failed'] && 0 === $absent() && array() === $wants() ? true : 'Once Mail had the photograph as well, the update said ' . wp_json_encode( $given ) . ', the message lacks ' . $absent() . ' attachments, and an update would read again ' . wp_json_encode( $wants() ) . '.';
		} )();
		// The store is put back as it was for the checks after this one.
		'' !== $copy && is_dir( $copy ) && rmdir( $copy );
		is_dir( $away ) && rename( $away, $beside );
		is_file( $photo ) && unlink( $photo );
		is_dir( dirname( $photo ) ) && rmdir( dirname( $photo ) );
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-update-export-late',
	'Mail',
	'A message added from an exported mailbox whose program had not downloaded an attachment, so the export holds its part named and empty, is given the PDF by an update from a later export that carries it, counted as completed, and not read again while the export carries nothing more of it',
	static function () use ( $mail_update_press, $mail_ask ) {
		$pdf  = glob( (string) lexbunker_mail_store() . '/*/*/*/Data/1/Attachments/1004/*/Exhibit A.pdf' )[0] ?? '';
		$box  = sys_get_temp_dir() . '/lbmail-export-' . wp_generate_password( 8, false ) . '.mbox';
		$term = wp_insert_term( 'Mail export late case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		// The export as the program writes it, with Exhibit B's part empty or carrying the PDF.
		$write = static function ( string $bytes ) use ( $box ): void {
			$part = '' === $bytes ? '' : chunk_split( base64_encode( $bytes ), 76, "\r\n" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a made-up attachment, packed as mail packs one.
			file_put_contents( $box, "From jane@example.test Mon Mar  3 10:00:00 2031\r\nFrom: jane@example.test\r\nTo: sam@lawfirm.example\r\nSubject: Exhibit B\r\nDate: Mon, 3 Mar 2031 10:00:00 -0500\r\nMessage-ID: <late-export@example.test>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"p\"\r\n\r\n--p\r\nContent-Type: text/plain; charset=us-ascii\r\n\r\nExhibit B is attached.\r\n--p\r\nContent-Type: application/pdf; name=\"Exhibit B.pdf\"\r\nContent-Disposition: attachment; filename=\"Exhibit B.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n{$part}\r\n--p--\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		$out = ( static function () use ( $id, $box, $pdf, $write, $mail_update_press, $mail_ask ) {
			if ( '' === $pdf ) {
				return 'The made-up store has no Exhibit A to send.';
			}
			$write( '' );
			$mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => 'jane@example.test', 'roles' => array( 'from', 'to', 'cc' ) ) );
			$wants  = static fn (): array => lexbunker_mailbox_to_complete( lexbunker_mail_keys( $id ), lexbunker_mailbox_find( $box, lexbunker_mail_who( 'jane@example.test' ), LEXBUNKER_MAIL_ROLES )['messages'] );
			$papers = static fn (): array => lexbunker_paper_ids( $id );
			$states = static function () use ( $id ): string {
				$mail = lexbunker_mail_envelope( lexbunker_mail_keys( $id )['late-export@example.test'] ?? 0 );
				return implode( ', ', array_map( static fn ( array $file ): string => "{$file['name']} {$file['state']}", $mail['attachments'] ) ) . "; {$mail['absent']} absent";
			};
			$first = $mail_update_press( $id, 'jane@example.test', array( 'mailbox' => $box ) );
			if ( 1 !== $first['added'] || 'Exhibit B.pdf absent; 1 absent' !== $states() ) {
				return 'Added from an export without its attachment, the update said ' . wp_json_encode( $first ) . ' and the message reads: ' . $states() . '.';
			}
			$count = count( $papers() );
			$same  = $mail_update_press( $id, 'jane@example.test', array( 'mailbox' => $box ) );
			if ( array() !== $wants() || 0 !== $same['completed'] || 0 !== $same['added'] || 0 !== $same['failed'] ) {
				return 'With nothing more in the export, an update would read again ' . wp_json_encode( $wants() ) . ' and said ' . wp_json_encode( $same ) . '.';
			}
			$write( (string) file_get_contents( $pdf ) );
			if ( array( lexbunker_mailbox_id( 'late-export@example.test' ) ) !== $wants() ) {
				return 'Once the export carried Exhibit B, an update would read again ' . wp_json_encode( $wants() ) . '.';
			}
			$given = $mail_update_press( $id, 'jane@example.test', array( 'mailbox' => $box ) );
			if ( 1 !== $given['completed'] || 0 !== $given['added'] || $count + 1 !== count( $papers() ) || 'Exhibit B.pdf kept; 0 absent' !== $states() ) {
				return 'Once the export carried Exhibit B, the update said ' . wp_json_encode( $given ) . ', the case went from ' . $count . ' papers to ' . count( $papers() ) . ', and the message reads: ' . $states() . '.';
			}
			$after = $mail_update_press( $id, 'jane@example.test', array( 'mailbox' => $box ) );
			return array() === $wants() && 0 === $after['completed'] && $count + 1 === count( $papers() ) ? true : 'With every attachment in, an update would read again ' . wp_json_encode( $wants() ) . ' and said ' . wp_json_encode( $after ) . '.';
		} )();
		is_file( $box ) && unlink( $box );
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'mail-update-since',
	'Mail',
	'An address kept from a first day: Update adds only its mail sent on or after that day, a message added by hand from before it stays and is not counted, an older message the case holds is still given attachments Mail downloaded since, the day outlasts an update and a plain search, and a day that is not on the calendar is refused',
	static function () use ( $mail_update_press, $mail_ask ) {
		$beside = glob( (string) lexbunker_mail_store() . '/*/*/*/Data/1/Attachments/1004' )[0] ?? '';
		$away   = $beside . '-away';
		if ( '' === $beside || ! rename( $beside, $away ) ) {
			return 'The made-up store has no attachments beside message 1004 to take away.';
		}
		$term = wp_insert_term( 'Mail since case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$out  = ( static function () use ( $id, $beside, $away, $mail_update_press, $mail_ask ) {
			$keep   = static fn ( string $since ): WP_REST_Response => $mail_ask( 'POST', '/mail/keep', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL, 'since' => $since ) );
			$record = static fn (): array => lexbunker_mail_coverage_records( $id )[ GENERATED_MAIL_COUNSEL ] ?? array();
			$days   = static fn (): string => implode( ',', array_column( lexbunker_mail_case_index( $id ), 'date' ) );
			$counts = static fn (): array => array_intersect_key( lexbunker_mail_coverage_row( lexbunker_mail_case_index( $id ), GENERATED_MAIL_COUNSEL, $record() ), array_flip( array( 'since', 'mailbox_matches', 'messages_added', 'gap' ) ) );
			$bad    = $keep( '2031-02-30' );
			if ( 400 !== $bad->get_status() || array() !== $record() ) {
				return 'A day not on the calendar was answered ' . $bad->get_status() . ' and kept: ' . wp_json_encode( $record() ) . '.';
			}
			$kept = $keep( '2031-03-12' )->get_data();
			if ( '2031-03-12' !== ( $kept['since'] ?? '' ) ) {
				return 'Kept from 2031-03-12, the site answered ' . wp_json_encode( $kept ) . '.';
			}
			// 1003 on the day itself and 1004 after it; 1001, 1002 and 12345 are older, and 1006 is not on this Mac.
			$first = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			if ( 2 !== $first['added'] || 0 !== $first['held'] || '2031-03-12,2031-03-15' !== $days() ) {
				return 'Updated from 2031-03-12: ' . wp_json_encode( $first ) . ', and the case holds messages of ' . $days() . '.';
			}
			lexbunker_add_mail( $id, array( 1001 ), false );
			$want = array(
				'since'           => '2031-03-12',
				'mailbox_matches' => 3,
				'messages_added'  => 2,
				'gap'             => 1,
			);
			if ( $want !== $counts() ) {
				return 'With 1001 added by hand, the counts from 2031-03-12 are ' . wp_json_encode( $counts() ) . '.';
			}
			// From a later day 1004 is older, and it lacks its attachments: once Mail has them, the update completes it and adds nothing.
			$keep( '2031-03-16' );
			rename( $away, $beside );
			$second = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			if ( 0 !== $second['added'] || 1 !== $second['completed'] || '2031-03-10,2031-03-12,2031-03-15' !== $days() ) {
				return 'Updated from 2031-03-16 once Mail had 1004\'s attachments: ' . wp_json_encode( $second ) . ', and the case holds messages of ' . $days() . '.';
			}
			$mail_ask( 'GET', '/mail/find', array( 'case' => $id, 'address' => GENERATED_MAIL_COUNSEL ) );
			$saved = $mail_ask( 'GET', '/mail/saved', array( 'case' => $id, 'coverage' => true ) )->get_data()['kept'][0] ?? array();
			if ( '2031-03-16' !== $record()['since'] || 1 !== $record()['matches'] || '2031-03-16' !== ( $saved['since'] ?? '' ) || 0 !== ( $saved['messages_added'] ?? -1 ) ) {
				return 'After a plain search the record is ' . wp_json_encode( $record() ) . ' and the kept address reads ' . wp_json_encode( $saved ) . '.';
			}
			$keep( '' );
			if ( '' !== $record()['since'] || null !== $record()['matches'] ) {
				return 'With the day cleared the record is ' . wp_json_encode( $record() ) . '.';
			}
			$third = $mail_update_press( $id, GENERATED_MAIL_COUNSEL );
			return 2 === $third['added'] && '2030-11-02,2031-03-10,2031-03-10,2031-03-12,2031-03-15' === $days() ? true : 'With the day cleared, the update said ' . wp_json_encode( $third ) . ' and the case holds messages of ' . $days() . '.';
		} )();
		is_dir( $away ) && rename( $away, $beside );
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

$check(
	'cli-mail-keep',
	'Mail',
	'`wp lexbunker mail --keep` keeps an address from a day with the roles given, `--update` beside it adds only that mail, `--kept` lists the address with its roles, day and counts, `--since=all` keeps all of its mail again with the roles it had, `--unkeep` stops keeping it and leaves its messages in the case, and a day not on the calendar, a day given to `--update` alone, or `--unkeep` of an address not kept, is refused',
	static function () use ( $wp, $rows ) {
		$term = wp_insert_term( 'Mail keep command case', LEXBUNKER_CASE );
		$id   = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		$out  = ( static function () use ( $id, $wp, $rows ) {
			$counsel = GENERATED_MAIL_COUNSEL;
			$bad     = $wp( "mail {$id} --keep={$counsel} --since=2031-13-01" );
			if ( 0 === $bad->return_code || lexbunker_mail_kept_addresses( $id ) ) {
				return 'A day not on the calendar printed "' . trim( $bad->stdout . $bad->stderr ) . '" and kept ' . wp_json_encode( lexbunker_mail_kept_addresses( $id ) ) . '.';
			}
			// From counsel on or after 2031-03-12: 1004, and 1006, which is not on this Mac.
			$ran = $wp( "mail {$id} --keep={$counsel} --from --since=2031-03-12 --update" );
			if ( 0 !== $ran->return_code || ! str_contains( $ran->stdout, "{$counsel} is kept, its mail from 2031-03-12 on." ) || ! str_contains( $ran->stdout, "{$counsel}: 1 added," ) ) {
				return 'Kept from a day and updated, the command printed "' . trim( $ran->stdout . $ran->stderr ) . '".';
			}
			$kept = $rows( "mail {$id} --kept --format=json" );
			if ( ! is_array( $kept ) || array( 'address', 'roles', 'since', 'in_case', 'mail_held', 'counted' ) !== array_keys( $kept[0] ?? array() ) || array( $counsel, 'from', '2031-03-12', 1, '2' ) !== array_slice( array_values( $kept[0] ), 0, 5 ) ) {
				return is_array( $kept ) ? '`--kept` listed ' . wp_json_encode( $kept ) . '.' : $kept;
			}
			$alone = $wp( "mail {$id} --update --since=2030-01-01" );
			if ( 0 === $alone->return_code || 1 !== count( lexbunker_mail_case_index( $id ) ) ) {
				return 'A day given to --update alone printed "' . trim( $alone->stdout . $alone->stderr ) . '" and the case holds ' . count( lexbunker_mail_case_index( $id ) ) . ' messages.';
			}
			$whole = $wp( "mail {$id} --keep={$counsel} --since=all" );
			$again = $rows( "mail {$id} --kept --format=json" );
			if ( 0 !== $whole->return_code || ! str_contains( $whole->stdout, "{$counsel} is kept, all of its mail." ) || ! is_array( $again ) || 'from' !== ( $again[0]['roles'] ?? '' ) || '' !== ( $again[0]['since'] ?? null ) ) {
				return 'With the day cleared, the command printed "' . trim( $whole->stdout . $whole->stderr ) . '" and `--kept` listed ' . wp_json_encode( $again ) . '.';
			}
			// Typed in capitals, as an address may be: it is the same address.
			$held = count( lexbunker_mail_case_index( $id ) );
			$gone = $wp( 'mail ' . $id . ' --unkeep=' . strtoupper( $counsel ) );
			if ( 0 !== $gone->return_code || ! str_contains( $gone->stdout, "{$counsel} is no longer kept. The messages already added stay in the case." ) || lexbunker_mail_kept_addresses( $id ) || count( lexbunker_mail_case_index( $id ) ) !== $held ) {
				return 'Let go, the command printed "' . trim( $gone->stdout . $gone->stderr ) . '", the case keeps ' . wp_json_encode( lexbunker_mail_kept_addresses( $id ) ) . ' and holds ' . count( lexbunker_mail_case_index( $id ) ) . " messages of {$held}.";
			}
			$twice = $wp( "mail {$id} --unkeep={$counsel}" );
			return 0 !== $twice->return_code && str_contains( $twice->stderr, 'is not kept for this case' ) ? true : 'Let go a second time, the command printed "' . trim( $twice->stdout . $twice->stderr ) . '".';
		} )();
		if ( $id ) {
			lexbunker_forget_case( $id );
		}
		return $out;
	}
);

if ( $mail_update_case ) {
	lexbunker_forget_case( $mail_update_case );
}
