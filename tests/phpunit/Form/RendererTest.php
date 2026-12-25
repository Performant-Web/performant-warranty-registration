<?php
/**
 * The form markup (SPEC F1, F2, §10, §15 question 2).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Tests\Form;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Performant\WarrantyRegistration\Core\Settings;
use Performant\WarrantyRegistration\Form\Renderer;
use Performant\WarrantyRegistration\Links\Orders;
use WP_UnitTestCase;

/**
 * Covers Form\Renderer.
 */
class RendererTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		Renderer::reset();
		wp_dequeue_style( 'perfwarranty-form' );
		wp_set_current_user( 0 );
	}

	/**
	 * Parse markup.
	 *
	 * @param string $html Markup.
	 */
	private function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	/**
	 * The one element a query finds.
	 *
	 * @param DOMXPath $xp    Document.
	 * @param string   $query XPath.
	 */
	private function one( DOMXPath $xp, string $query ): DOMElement {
		$nodes = $xp->query( $query );
		$this->assertSame( 1, $nodes->length, $query );
		$node = $nodes->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $node );
		return $node;
	}

	/**
	 * An element's text, trimmed.
	 *
	 * @param DOMElement $node Element.
	 */
	private function text( DOMElement $node ): string {
		return trim( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property.
	}

	public function test_suffix() {
		$this->assertSame( '', Renderer::suffix( 1 ) );
		$this->assertSame( '-2', Renderer::suffix( 2 ) );
		$this->assertSame( '-3', Renderer::suffix( 3 ) );
	}

	public function test_form_posts_to_admin_post_with_hidden_fields() {
		$xp   = $this->xpath( Renderer::render() );
		$form = $this->one( $xp, '//form' );
		$this->assertSame( 'post', $form->getAttribute( 'method' ) );
		$this->assertSame( admin_url( 'admin-post.php' ), $form->getAttribute( 'action' ) );
		$this->assertSame( rest_url( 'performant-warranty/v1/registrations' ), $form->getAttribute( 'data-perfwarranty-rest' ) );
		$this->assertSame( 'perfwarranty_submit', $this->one( $xp, '//input[@type="hidden"][@name="action"]' )->getAttribute( 'value' ) );
		$this->assertSame( '1', $this->one( $xp, '//input[@type="hidden"][@name="perfwarranty_instance"]' )->getAttribute( 'value' ) );
		$this->one( $xp, '//input[@type="hidden"][@name="perfwarranty_return"]' );
		$this->one( $xp, '//form//button[@type="submit"]' );
	}

	public function test_every_field_has_label_required_and_maxlength() {
		$xp       = $this->xpath( Renderer::render() );
		$required = array( 'model', 'serial', 'purchase_date', 'dealer', 'name', 'email' );
		$types    = array(
			'purchase_date' => 'date',
			'email'         => 'email',
			'phone'         => 'tel',
		);
		foreach ( array( 'model', 'serial', 'purchase_date', 'dealer', 'name', 'email', 'phone' ) as $field ) {
			$input = $this->one( $xp, '//input[@name="' . $field . '"]' );
			$id    = 'perfwarranty-' . $field;
			$this->assertSame( $id, $input->getAttribute( 'id' ) );
			$this->one( $xp, '//label[@for="' . $id . '"]' );
			$this->assertSame( $types[ $field ] ?? 'text', $input->getAttribute( 'type' ), $field );
			$this->assertSame( in_array( $field, $required, true ), $input->hasAttribute( 'required' ), $field );
			if ( 'purchase_date' !== $field ) {
				$this->assertSame( (string) \Performant\WarrantyRegistration\Registration\Validator::LIMITS[ $field ], $input->getAttribute( 'maxlength' ), $field );
			}
			$this->one( $xp, '//*[@id="perfwarranty-error-' . $field . '"][@hidden]' );
		}
		$date = $this->one( $xp, '//input[@name="purchase_date"]' );
		$this->assertSame( '1990-01-01', $date->getAttribute( 'min' ) );
		$this->assertFalse( $date->hasAttribute( 'max' ) );
		$this->assertSame( Orders::available() ? 1 : 0, $xp->query( '//input[@name="order_ref"]' )->length );
	}

	public function test_order_number_input_follows_woocommerce_and_the_hidden_setting() {
		$xp = $this->xpath( Renderer::render() );
		if ( ! Orders::available() ) {
			$this->assertSame( 0, $xp->query( '//input[@name="order_ref"]' )->length );
			return;
		}
		$input = $this->one( $xp, '//input[@name="order_ref"]' );
		$this->assertFalse( $input->hasAttribute( 'required' ) );
		$this->assertSame( '40', $input->getAttribute( 'maxlength' ) );
		update_option( Settings::OPTION, array( 'hidden_fields' => array( 'order_ref' ) ) );
		$this->assertSame( 0, $this->xpath( Renderer::render() )->query( '//input[@name="order_ref"]' )->length );
	}

	public function test_honeypot_attributes() {
		$xp = $this->xpath( Renderer::render() );
		$hp = $this->one( $xp, '//input[@name="' . Renderer::HONEYPOT . '"]' );
		$this->assertSame( 'perfwarranty_extra', Renderer::HONEYPOT );
		$this->assertSame( 'text', $hp->getAttribute( 'type' ) );
		$this->assertSame( '', $hp->getAttribute( 'value' ) );
		$this->assertSame( '-1', $hp->getAttribute( 'tabindex' ) );
		$this->assertSame( 'off', $hp->getAttribute( 'autocomplete' ) );
		$this->assertTrue( $hp->hasAttribute( 'data-1p-ignore' ) );
		$this->assertSame( 'true', $hp->getAttribute( 'data-lpignore' ) );
		$this->assertTrue( $hp->hasAttribute( 'data-bwignore' ) );
		$this->assertSame( 'other', $hp->getAttribute( 'data-form-type' ) );
		$this->one( $xp, '//div[@class="perfwarranty-hp"][@aria-hidden="true"]//input[@name="perfwarranty_extra"]' );
	}

	public function test_checkbox_label_is_privacy_text_and_messages_hidden() {
		$xp  = $this->xpath( Renderer::render() );
		$ack = $this->one( $xp, '//input[@name="ack"]' );
		$this->assertSame( 'checkbox', $ack->getAttribute( 'type' ) );
		$this->assertSame( '1', $ack->getAttribute( 'value' ) );
		$this->assertTrue( $ack->hasAttribute( 'required' ) );
		$label = $this->one( $xp, '//label[@for="' . $ack->getAttribute( 'id' ) . '"]' );
		$this->assertSame( Settings::defaults()['privacy_text'], $this->text( $label ) );

		$done = $this->one( $xp, '//*[@id="perfwarranty-done"]' );
		$this->assertSame( 'status', $done->getAttribute( 'role' ) );
		$this->assertSame( Settings::defaults()['success_message'], $this->text( $done ) );
		$this->assertSame( 'alert', $this->one( $xp, '//*[@id="perfwarranty-error"]' )->getAttribute( 'role' ) );
		$this->assertSame( 'alert', $this->one( $xp, '//*[@id="perfwarranty-later"]' )->getAttribute( 'role' ) );
		$messages = $xp->query( '//*[contains(concat(" ", @class, " "), " perfwarranty-message ")]' );
		$this->assertGreaterThanOrEqual( 11, $messages->length );
		foreach ( $messages as $message ) {
			$this->assertTrue( $message->hasAttribute( 'hidden' ), $message->getAttribute( 'id' ) );
		}
	}

	public function test_no_nonce_and_same_for_every_visitor() {
		$anon = Renderer::render();
		$this->assertStringNotContainsString( 'nonce', $anon );
		$this->assertStringNotContainsString( '_wpnonce', $anon );

		foreach ( array( 'subscriber', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			Renderer::reset();
			$this->assertSame( $anon, Renderer::render(), $role );
		}
	}

	public function test_hidden_fields_and_escaped_privacy_text() {
		Settings::save(
			array(
				'hidden_fields' => array( 'dealer', 'phone' ),
				'privacy_text'  => 'Terms & conditions',
			)
		);
		$html = Renderer::render();
		$xp   = $this->xpath( $html );
		foreach ( array( 'dealer', 'phone' ) as $field ) {
			$this->assertSame( 0, $xp->query( '//input[@name="' . $field . '"]' )->length, $field );
			$this->assertSame( 0, $xp->query( '//*[@id="perfwarranty-error-' . $field . '"]' )->length, $field );
		}
		$this->one( $xp, '//input[@name="model"]' );
		$this->assertStringContainsString( 'Terms &amp; conditions', $html );
	}

	public function test_two_forms_have_unique_ids() {
		$first  = Renderer::render();
		$second = Renderer::render();
		$xp1    = $this->xpath( $first );
		$xp2    = $this->xpath( $second );
		$ids1   = array();
		$ids2   = array();
		foreach ( $xp1->query( '//*[@id]' ) as $node ) {
			$ids1[] = $node->getAttribute( 'id' );
		}
		foreach ( $xp2->query( '//*[@id]' ) as $node ) {
			$ids2[] = $node->getAttribute( 'id' );
		}
		$all = array_merge( $ids1, $ids2 );
		$this->assertSame( count( $all ), count( array_unique( $all ) ) );
		$this->assertContains( 'perfwarranty-done', $ids1 );
		foreach ( $ids2 as $id ) {
			$this->assertStringEndsWith( '-2', $id );
		}
		$this->assertContains( 'perfwarranty-done-2', $ids2 );
		foreach ( $xp2->query( '//label[@for]' ) as $label ) {
			$this->assertContains( $label->getAttribute( 'for' ), $ids2 );
		}
		$this->assertSame( '2', $this->one( $xp2, '//input[@name="perfwarranty_instance"]' )->getAttribute( 'value' ) );
	}

	public function test_style_enqueued_only_by_render() {
		$this->assertTrue( wp_style_is( 'perfwarranty-form', 'registered' ) );
		$this->assertFalse( wp_style_is( 'perfwarranty-form', 'enqueued' ) );
		Renderer::render();
		$this->assertTrue( wp_style_is( 'perfwarranty-form', 'enqueued' ) );
	}

	public function test_at_most_one_query_and_no_http() {
		global $wpdb;
		$calls = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$calls ) {
				$calls[] = $url;
				return $pre;
			},
			10,
			3
		);
		// Warm WordPress's own options, then make ours cold: only our read is counted.
		Renderer::render();
		Renderer::reset();
		Settings::save( array( 'privacy_text' => 'Stored text' ) );
		wp_cache_delete( Settings::OPTION, 'options' );
		$before = $wpdb->num_queries;
		Renderer::render();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
		$this->assertSame( array(), $calls );
	}
}
