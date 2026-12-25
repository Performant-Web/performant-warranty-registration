<?php
/**
 * Makes a CSV cell safe for a spreadsheet (SPEC §9 component 13, §12 F5, P4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Export;

/**
 * A cell that starts like a formula is prefixed with a single quote, so a spreadsheet reads it as text.
 */
final class CellEscaper {

	/**
	 * Escape one cell.
	 *
	 * @param string $value The raw value.
	 */
	public static function escape( string $value ): string {
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
