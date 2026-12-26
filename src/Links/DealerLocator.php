<?php
/**
 * The optional read of Dealer Locator's dealers (SPEC §9 component 15, F6).
 *
 * @package Performant\WarrantyRegistration
 */

namespace Performant\WarrantyRegistration\Links;

/**
 * Reads dealers as id and name only, through Dealer Locator's public post type, and does nothing when
 * that plugin is missing or a different version (Must never 8). Nothing is ever written to it.
 */
final class DealerLocator {

	/** Dealer Locator's dealer post type (its SPEC F1: "A dealer is a post of type `perfdealer`"). */
	public const POST_TYPE = 'perfdealer';

	/** More dealers than this and the form keeps a text box. */
	public const MAX = 500;

	/**
	 * The answer for this request.
	 *
	 * @var array<int,string>|null|false False until read.
	 */
	private static $cache = false;

	/**
	 * Forget the answer (tests).
	 */
	public static function reset(): void {
		self::$cache = false;
	}

	/**
	 * The published dealers sorted by name as id => name; null when Dealer Locator is absent, has no
	 * dealers, or has more than MAX. One query that asks for MAX + 1.
	 *
	 * @return array<int,string>|null
	 */
	public static function choices(): ?array {
		if ( false !== self::$cache ) {
			return self::$cache;
		}
		self::$cache = self::read();
		return self::$cache;
	}

	/**
	 * Read the dealers once.
	 *
	 * @return array<int,string>|null
	 */
	private static function read(): ?array {
		if ( ! post_type_exists( self::POST_TYPE ) ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => self::MAX + 1,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		if ( ! $posts || count( $posts ) > self::MAX ) {
			return null;
		}
		$choices = array();
		foreach ( $posts as $post ) {
			$choices[ (int) $post->ID ] = (string) $post->post_title;
		}
		return $choices;
	}
}
