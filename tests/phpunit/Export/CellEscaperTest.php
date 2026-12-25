<?php
/**
 * Export\CellEscaper (SPEC §12 F5, P4).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Export;

use Performant\WarrantyRegistration\Export\CellEscaper;
use PHPUnit\Framework\TestCase;

/**
 * Covers CellEscaper.
 */
class CellEscaperTest extends TestCase {

	/**
	 * Values that start like a formula.
	 *
	 * @return array<string,array{string}>
	 */
	public static function formulas(): array {
		return array(
			'equals' => array( '=1+1' ),
			'plus'   => array( '+1 555' ),
			'minus'  => array( '-2' ),
			'at'     => array( '@SUM(A1)' ),
			'tab'    => array( "\tx" ),
			'cr'     => array( "\rx" ),
		);
	}

	/**
	 * A formula start gets a quote.
	 *
	 * @dataProvider formulas
	 * @param string $value Raw value.
	 */
	public function test_formula_starts_get_a_quote( string $value ): void {
		$this->assertSame( "'" . $value, CellEscaper::escape( $value ) );
	}

	public function test_other_values_are_unchanged(): void {
		$this->assertSame( 'abc', CellEscaper::escape( 'abc' ) );
		$this->assertSame( '1-2', CellEscaper::escape( '1-2' ) );
		$this->assertSame( '', CellEscaper::escape( '' ) );
	}
}
