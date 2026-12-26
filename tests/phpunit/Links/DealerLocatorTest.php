<?php
/**
 * Links\DealerLocator and the dealer choice (SPEC §12 F6).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Links;

use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Form\Renderer;
use Performant\WarrantyRegistration\Links\DealerLocator;
use Performant\WarrantyRegistration\Registration\Validator;
use WP_UnitTestCase;

/**
 * Covers DealerLocator, and what the form and validator do with it.
 */
class DealerLocatorTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		Renderer::reset();
		DealerLocator::reset();
	}

	public function tear_down(): void {
		unregister_post_type( DealerLocator::POST_TYPE );
		DealerLocator::reset();
		parent::tear_down();
	}

	/**
	 * Load the stand-in and seed dealers.
	 *
	 * @param int $count Dealers.
	 * @return int[]
	 */
	private function with_dealers( int $count = 3 ): array {
		require_once dirname( __DIR__, 2 ) . '/fixtures/warranty-lab/dealer-locator-stub.php';
		wrlab_dealer_register();
		return wrlab_dealer_seed( $count );
	}

	/**
	 * Validate a post as Submit does.
	 *
	 * @param array<string,string> $over Overrides.
	 * @return array<string,mixed>
	 */
	private function clean( array $over ): array {
		$input = array_merge(
			array(
				'model'         => 'M',
				'serial'        => 'S1',
				'purchase_date' => '2020-01-01',
				'name'          => 'Ann',
				'email'         => 'a@example.com',
				'ack'           => '1',
			),
			$over
		);
		$r     = Validator::validate( $input, array(), '2026-06-15', DealerLocator::choices() ?? array() );
		$this->assertSame( array(), $r['errors'] );
		return $r['clean'];
	}

	/**
	 * Dealer Locator's SPEC F1: "A dealer is a post of type `perfdealer`". Its DealerType::POST_TYPE says the same.
	 */
	public function test_post_type_is_dealer_locators_perfdealer(): void {
		$this->assertSame( 'perfdealer', DealerLocator::POST_TYPE );
	}

	public function test_absent_is_null_and_form_has_text_box(): void {
		$this->assertNull( DealerLocator::choices() );
		$html = Renderer::render();
		$this->assertStringContainsString( 'name="dealer"', $html );
		$this->assertStringNotContainsString( '<select', $html );
	}

	public function test_three_dealers_sorted_with_other(): void {
		$this->with_dealers();
		$this->assertSame( array( 'Alpha Cycles', 'Mid Town', 'Zeta Motors' ), array_values( (array) DealerLocator::choices() ) );
		$html = Renderer::render();
		$this->assertSame( 4, substr_count( $html, '<option' ) );
		$this->assertLessThan( strpos( $html, 'Mid Town' ), strpos( $html, 'Alpha Cycles' ) );
		$this->assertStringContainsString( '>Other</option>', $html );
		$this->assertStringContainsString( 'name="dealer"', $html );
	}

	public function test_more_than_500_is_null(): void {
		$this->with_dealers( 501 );
		$this->assertNull( DealerLocator::choices() );
		$this->assertStringNotContainsString( '<select', Renderer::render() );
	}

	public function test_drafts_are_not_offered(): void {
		$this->with_dealers( 1 );
		self::factory()->post->create(
			array(
				'post_type'   => DealerLocator::POST_TYPE,
				'post_status' => 'draft',
			)
		);
		$this->assertCount( 1, (array) DealerLocator::choices() );
	}

	public function test_chosen_id_stores_its_current_name(): void {
		$ids   = $this->with_dealers();
		$clean = $this->clean(
			array(
				'dealer_id' => (string) $ids[1],
				'dealer'    => 'Something else',
			)
		);
		$this->assertSame( $ids[1], $clean['dealer_id'] );
		$this->assertSame( 'Alpha Cycles', $clean['dealer_name'] );
	}

	public function test_other_stores_null_and_typed_name(): void {
		$this->with_dealers();
		$clean = $this->clean(
			array(
				'dealer_id' => '',
				'dealer'    => 'Corner Shop',
			)
		);
		$this->assertNull( $clean['dealer_id'] );
		$this->assertSame( 'Corner Shop', $clean['dealer_name'] );
	}

	public function test_unknown_id_stores_null_and_typed_name(): void {
		$this->with_dealers();
		$clean = $this->clean(
			array(
				'dealer_id' => '999999',
				'dealer'    => 'Corner Shop',
			)
		);
		$this->assertNull( $clean['dealer_id'] );
		$this->assertSame( 'Corner Shop', $clean['dealer_name'] );
	}

	public function test_id_is_dropped_when_absent(): void {
		$clean = $this->clean(
			array(
				'dealer_id' => '7',
				'dealer'    => 'Corner Shop',
			)
		);
		$this->assertNull( $clean['dealer_id'] );
	}

	public function test_hidden_dealer_stores_neither(): void {
		$ids = $this->with_dealers();
		$r   = Validator::validate(
			array(
				'model'         => 'M',
				'serial'        => 'S1',
				'purchase_date' => '2020-01-01',
				'name'          => 'Ann',
				'email'         => 'a@example.com',
				'ack'           => '1',
				'dealer_id'     => (string) $ids[0],
			),
			array( 'dealer' ),
			'2026-06-15',
			DealerLocator::choices()
		);
		$this->assertNull( $r['clean']['dealer_id'] );
		$this->assertSame( '', $r['clean']['dealer_name'] );
	}

	public function test_form_render_query_budget(): void {
		global $wpdb;
		Settings::all();
		Renderer::render();
		Renderer::reset();
		$before = $wpdb->num_queries;
		Renderer::render();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before, 'without Dealer Locator' );

		$this->with_dealers();
		DealerLocator::reset();
		Renderer::reset();
		$before = $wpdb->num_queries;
		Renderer::render();
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before, 'with Dealer Locator' );
	}

	public function test_two_renders_are_identical(): void {
		$this->with_dealers();
		Renderer::reset();
		$first = Renderer::render();
		Renderer::reset();
		DealerLocator::reset();
		$this->assertSame( $first, Renderer::render() );
	}
}
