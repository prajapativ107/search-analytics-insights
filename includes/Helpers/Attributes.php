<?php
/**
 * Shortcode and block attribute helpers.
 *
 * @package VPLens
 */

namespace VPLens\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Parses attribute values written by site owners.
 */
final class Attributes {
	/**
	 * Read a yes/no attribute.
	 *
	 * Shortcode attributes are strings, so `show_button="false"` must not be
	 * read as true. Accepts true/false, 1/0, yes/no and on/off.
	 *
	 * @param mixed $value   Attribute value; null when not given.
	 * @param bool  $fallback Value when the attribute is missing or not a yes/no value.
	 *
	 * @return bool
	 */
	public static function to_bool( $value, bool $fallback ): bool {
		if ( null === $value || '' === $value ) {
			return $fallback;
		}

		if ( is_bool( $value ) ) {
			return $value;
		}

		$parsed = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );

		return null === $parsed ? $fallback : $parsed;
	}
}
