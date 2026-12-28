<?php
/**
 * Warranty\Terms (SPEC §8 F9).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Warranty;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Warranty\Terms;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Warranty\Terms.
 */
class TermsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( 'perfwarranty_settings' );
		Terms::reset();
	}

	public function tear_down(): void {
		delete_option( 'timezone_string' );
		Terms::reset();
		parent::tear_down();
	}

	private function save( array $rules, int $fallback = 0 ): void {
		$this->assertTrue(
			Settings::save(
				array(
					'warranty_terms' => array(
						'default' => $fallback,
						'rules'   => $rules,
					),
				)
			)
		);
		Terms::reset();
	}

	private function row(): array {
		return array(
			'model'         => 'A',
			'purchase_date' => '2025-01-01',
		);
	}

	private function rule( string $model, $months ): array {
		return array(
			'model'  => $model,
			'months' => $months,
		);
	}

	public function test_expiry_clamps_to_month_end() {
		$this->assertSame( '2024-02-29', Terms::expiry( '2024-01-31', 1 ) );
		$this->assertSame( '2025-02-28', Terms::expiry( '2025-01-31', 1 ) );
		$this->assertSame( '2025-02-28', Terms::expiry( '2024-02-29', 12 ) );
		$this->assertSame( '2027-03-31', Terms::expiry( '2025-03-31', 24 ) );
		$this->assertNull( Terms::expiry( '2025-02-30', 1 ) );
		$this->assertNull( Terms::expiry( 'nope', 1 ) );
	}

	public function test_matching_is_trimmed_case_insensitive_and_exact() {
		$this->save( array( $this->rule( 'X100', 24 ) ), 6 );
		$this->assertSame( 24, Terms::months_for( 'x100 ' ) );
		$this->assertSame( 6, Terms::months_for( 'X1000' ) );
	}

	public function test_default_and_none() {
		$this->assertNull( Terms::for_row( $this->row() ) );
		$this->assertFalse( Terms::any() );
		$this->save( array(), 12 );
		$this->assertTrue( Terms::any() );
		$row = Terms::for_row( $this->row() );
		$this->assertSame( '2026-01-01', $row['expiry'] );
	}

	public function test_bounds() {
		foreach ( array( 0, 121, '1.5', 'abc', '' ) as $bad ) {
			$this->assertInstanceOf( WP_Error::class, Terms::clean( array( 'rules' => array( $this->rule( 'A', $bad ) ) ) ), (string) $bad );
		}
		foreach ( array( 1, 120, '12' ) as $good ) {
			$this->assertIsArray( Terms::clean( array( 'rules' => array( $this->rule( 'A', $good ) ) ) ) );
		}
		$this->assertInstanceOf( WP_Error::class, Terms::clean( array( 'default' => 121 ) ) );
	}

	public function test_rule_count_and_other_errors() {
		$rules = array();
		for ( $i = 1; $i <= 200; $i++ ) {
			$rules[] = $this->rule( "M$i", 12 );
		}
		$this->assertIsArray( Terms::clean( array( 'rules' => $rules ) ) );
		$rules[] = $this->rule( 'M201', 12 );
		$error   = Terms::clean( array( 'rules' => $rules ) );
		$this->assertSame( 'At most 200 warranty lengths can be set.', $error->get_error_message() );

		$this->assertInstanceOf( WP_Error::class, Terms::clean( array( 'rules' => array( $this->rule( 'A', 1 ), $this->rule( ' a', 2 ) ) ) ) );
		$this->assertInstanceOf( WP_Error::class, Terms::clean( array( 'rules' => array( $this->rule( '', 1 ) ) ) ) );
		$this->assertInstanceOf( WP_Error::class, Terms::clean( array( 'rules' => array( $this->rule( str_repeat( 'a', 121 ), 1 ) ) ) ) );
		$this->assertSame( array(), Terms::clean( array( 'rules' => array( $this->rule( '', '' ) ) ) )['rules'] );
	}

	public function test_rtl_and_emoji_models_match() {
		$this->save( array( $this->rule( 'مكيف', 12 ), $this->rule( '🔥 Heater', 36 ) ) );
		$this->assertSame( 12, Terms::months_for( ' مكيف' ) );
		$this->assertSame( 36, Terms::months_for( '🔥 heater' ) );
	}

	/**
	 * Pins wp_date() to one instant, so the test never reads the real clock.
	 *
	 * @param int $timestamp The instant wp_date() should report.
	 * @return callable The filter, so the caller can remove it.
	 */
	private function pin_wp_date( int $timestamp ): callable {
		$pin = static function ( $formatted, $format, $when, $timezone ) use ( $timestamp ) {
			unset( $formatted, $when );
			$timezone = $timezone ?? wp_timezone();
			return ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $timezone )->format( $format );
		};
		add_filter( 'wp_date', $pin, 10, 4 );
		return $pin;
	}

	public function test_state_uses_the_site_timezone_at_the_date_boundary() {
		$this->assertSame( 'active', Terms::state( '2025-06-10', '2025-06-10' ) );
		$this->assertSame( 'expired', Terms::state( '2025-06-10', '2025-06-11' ) );
		// Each case is a pinned instant where the UTC date and the site date differ.
		$cases = array(
			// Kiritimati is UTC+14: 12:00 UTC on 06-10 is already 06-11 there.
			array( 'Pacific/Kiritimati', gmmktime( 12, 0, 0, 6, 10, 2025 ), '2025-06-11', '2025-06-10', '2025-06-11' ),
			// Toronto is UTC-4 in June: 02:00 UTC on 06-11 is still 06-10 there.
			array( 'America/Toronto', gmmktime( 2, 0, 0, 6, 11, 2025 ), '2025-06-10', '2025-06-09', '2025-06-10' ),
		);
		foreach ( $cases as list( $zone, $instant, $site_today, $expired_on, $active_on ) ) {
			update_option( 'timezone_string', $zone );
			$pin = $this->pin_wp_date( $instant );
			try {
				$this->assertSame( $site_today, wp_date( 'Y-m-d' ), $zone );
				$this->assertSame( 'expired', Terms::state( $expired_on ), $zone );
				$this->assertSame( 'active', Terms::state( $active_on ), $zone );
			} finally {
				remove_filter( 'wp_date', $pin, 10 );
				delete_option( 'timezone_string' );
			}
		}
	}

	public function test_a_changed_rule_changes_existing_rows() {
		$row = $this->row();
		$this->save( array( $this->rule( 'A', 12 ) ) );
		$this->assertSame( '2026-01-01', Terms::for_row( $row )['expiry'] );
		$this->save( array( $this->rule( 'A', 24 ) ) );
		$this->assertSame( '2027-01-01', Terms::for_row( $row )['expiry'] );
	}

	public function test_no_migration_and_no_cron() {
		$before = get_option( 'perfwarranty_db_version' );
		$this->save( array( $this->rule( 'A', 12 ) ) );
		$this->assertSame( $before, get_option( 'perfwarranty_db_version' ) );
		$this->assertFalse( wp_next_scheduled( 'perfwarranty_terms' ) );
	}
}
