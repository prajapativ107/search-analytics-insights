<?php
/**
 * Search term matching helpers.
 *
 * @package VPLens
 */

namespace VPLens\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Parses term lists and matches search terms against them.
 *
 * A list line is either an exact term or a pattern with `*` wildcards:
 * `casino` matches only "casino", `*casino*` matches any term containing it,
 * and `free *` matches terms that start with "free ". Matching ignores case.
 */
final class TermFilter {
	public const MAX_TERMS       = 500;
	public const MAX_TERM_LENGTH = 100;

	/**
	 * Parse a textarea value or an existing list into a clean list of terms.
	 *
	 * @param mixed $value String with one term per line, or an array of terms.
	 *
	 * @return array<int, string> Lowercase, trimmed, unique terms.
	 */
	public static function parse_list( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\r\n|\r|\n/', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$terms = array();

		foreach ( $value as $line ) {
			if ( ! is_scalar( $line ) ) {
				continue;
			}

			$line = self::normalize( sanitize_text_field( (string) $line ) );
			$line = (string) preg_replace( '/\*+/', '*', $line );

			if ( '' === $line || '*' === $line ) {
				continue;
			}

			$terms[ $line ] = true;

			if ( count( $terms ) >= self::MAX_TERMS ) {
				break;
			}
		}

		return array_keys( $terms );
	}

	/**
	 * Normalize a term for comparison.
	 *
	 * @param string $term Term.
	 *
	 * @return string
	 */
	public static function normalize( string $term ): string {
		$term = trim( (string) preg_replace( '/\s+/u', ' ', $term ) );

		return mb_substr( mb_strtolower( $term ), 0, self::MAX_TERM_LENGTH );
	}

	/**
	 * Check whether a term matches any line of a list.
	 *
	 * @param string             $term     Search term.
	 * @param array<int, string> $patterns Parsed list.
	 *
	 * @return bool
	 */
	public static function matches_any( string $term, array $patterns ): bool {
		if ( empty( $patterns ) ) {
			return false;
		}

		$term = self::normalize( $term );

		if ( '' === $term ) {
			return false;
		}

		foreach ( $patterns as $pattern ) {
			$pattern = (string) $pattern;

			if ( false === strpos( $pattern, '*' ) ) {
				if ( $pattern === $term ) {
					return true;
				}

				continue;
			}

			$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/u';

			if ( 1 === preg_match( $regex, $term ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a term looks like a web address or an email address.
	 *
	 * Visitors sometimes paste links, tracking codes or their own email address
	 * into a search box. These are not useful search terms and may be personal
	 * data, so they can be excluded.
	 *
	 * @param string $term Search term.
	 *
	 * @return bool
	 */
	public static function looks_like_url_or_email( string $term ): bool {
		$term = trim( $term );

		if ( '' === $term ) {
			return false;
		}

		// Email address anywhere in the term.
		if ( 1 === preg_match( '/[^\s@]+@[^\s@]+\.[a-z]{2,}/iu', $term ) ) {
			return true;
		}

		// Scheme or www prefix.
		if ( 1 === preg_match( '#(^|\s)(https?://|ftp://|www\.)#i', $term ) ) {
			return true;
		}

		// A single token shaped like a domain with a path, e.g. "example.com/page".
		// A bare "node.js" or "asp.net" is a normal search and is not matched.
		return 1 === preg_match( '#^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}/\S*$#i', $term );
	}
}
