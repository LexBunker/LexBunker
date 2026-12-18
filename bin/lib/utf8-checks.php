<?php
/**
 * The scorecard's check of OCR's reading being compared with a text layer
 * (lexbunker_ocr_beyond() in includes/read.php), required by
 * bin/scorecard.php: `$check` is that file's.
 *
 * @package LexBunker
 */

$check(
	'ocr-beyond-utf8',
	'Reading a case',
	'A text layer or OCR reading with bytes that are not UTF-8 is compared word for word like any other, raises no warning, and what is kept is valid UTF-8',
	static function () {
		$warned  = array();
		$handler = set_error_handler(
			static function ( int $no, string $text ) use ( &$warned ): bool {
				$warned[] = $text;
				return true;
			}
		);
		try {
			$layer  = "FILED: EXAMPLE COUNTY CLERK\nINDEX NO. I2099000123 caf\xC3 \xFF";
			$words  = "FILED: EXAMPLE COUNTY CLERK\nINDEX NO. I2099000123\nORDERED that the matter is adjourned\xFE\xFF to the next term.";
			$beyond = lexbunker_ocr_beyond( $layer, $words );
			$over   = lexbunker_ocr_over( $layer, $words );
		} finally {
			set_error_handler( $handler );
		}
		if ( $warned ) {
			return 'The comparison warned: ' . $warned[0];
		}
		if ( 1 !== preg_match( '/^ORDERED that the matter is adjourned\S* to the next term\.$/u', $beyond ) ) {
			return 'What OCR read beyond the layer is ' . wp_json_encode( $beyond ) . '.';
		}
		return 1 === preg_match( '//u', $over[0] ) && $over[1] ? true : 'The page kept is ' . ( 1 === preg_match( '//u', $over[0] ) ? 'valid' : 'not valid UTF-8' ) . ' and says OCR gave more: ' . wp_json_encode( $over[1] ) . '.';
	}
);
