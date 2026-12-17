<?php
/**
 * Reads a public TheraSaaS (GoHighLevel events) page and returns a normalised event.
 *
 * The event page is server-rendered Nuxt 3. Its full event record is in
 * <script id="__NUXT_DATA__">, a devalue-encoded flat array. Ticket prices are
 * not in that payload; they come from the public events-management API.
 *
 * Parsing methods are pure (no WordPress) so tests can run them on a fixture.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class TheraSaaS_Client {

	const DEFAULT_HOSTS = array( 'link.therasaas.com' );
	const TICKETS_API   = 'https://backend.leadconnectorhq.com/events-management/public/events/%s/tickets';

	/** Devalue special values (negative indices). */
	const DEVALUE_UNDEFINED = -1;

	/** Devalue / Nuxt wrapper tags whose payload is at index 1. */
	const WRAPPERS = array( 'Reactive', 'ShallowReactive', 'Ref', 'ShallowRef', 'EmptyRef', 'EmptyShallowRef', 'NuxtError' );

	/**
	 * Hosts an event link may point at.
	 *
	 * @return string[]
	 */
	public static function allowed_hosts(): array {
		$hosts = self::DEFAULT_HOSTS;
		if ( function_exists( 'apply_filters' ) ) {
			$hosts = (array) apply_filters( 'cre_ts_allowed_hosts', $hosts );
		}
		return array_map( 'strtolower', $hosts );
	}

	/**
	 * Return the 24-hex event id of a valid TheraSaaS event link, or null.
	 */
	public static function event_id_from_url( string $url ): ?string {
		$url   = trim( $url );
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' ) {
			return null;
		}
		if ( ! in_array( strtolower( $parts['host'] ?? '' ), self::allowed_hosts(), true ) ) {
			return null;
		}
		if ( ! preg_match( '#^/events/event-details/([a-f0-9]{24})/?$#i', $parts['path'] ?? '', $m ) ) {
			return null;
		}
		return strtolower( $m[1] );
	}

	/**
	 * Canonical link for an event id on the host the editor used.
	 */
	public static function canonical_url( string $url ): ?string {
		$id = self::event_id_from_url( $url );
		if ( null === $id ) {
			return null;
		}
		$host = strtolower( (string) parse_url( trim( $url ), PHP_URL_HOST ) );
		return 'https://' . $host . '/events/event-details/' . $id;
	}

	/**
	 * Fetch and parse an event (WordPress only).
	 *
	 * @return array|\WP_Error Normalised event (see parse_html) plus 'tickets'.
	 */
	public static function fetch( string $url ) {
		$canonical = self::canonical_url( $url );
		if ( null === $canonical ) {
			return new \WP_Error( 'cre_ts_bad_url', 'That is not a TheraSaaS event link (expected https://link.therasaas.com/events/event-details/…).' );
		}
		$id = (string) self::event_id_from_url( $canonical );

		$response = wp_remote_get(
			$canonical,
			array(
				'timeout'    => 15,
				'user-agent' => 'Mozilla/5.0 (compatible; CreatingSpaceCore/' . CRE_CORE_VERSION . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'cre_ts_http', 'TheraSaaS could not be reached: ' . $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return new \WP_Error( 'cre_ts_not_found', 'TheraSaaS says this event does not exist (unpublished or deleted?).' );
		}
		if ( 200 !== $code ) {
			return new \WP_Error( 'cre_ts_http', 'TheraSaaS answered HTTP ' . $code . '.' );
		}

		$event = self::parse_html( (string) wp_remote_retrieve_body( $response ), $id );
		if ( null === $event ) {
			return new \WP_Error( 'cre_ts_parse', 'The TheraSaaS page did not contain event data.' );
		}

		$event['tickets'] = self::fetch_tickets( $id );
		return $event;
	}

	/**
	 * Ticket summary for an event, or null when the API is unavailable (WordPress only).
	 */
	public static function fetch_tickets( string $id ): ?array {
		$endpoint = sprintf( self::TICKETS_API, rawurlencode( $id ) );
		if ( function_exists( 'apply_filters' ) ) {
			$endpoint = (string) apply_filters( 'cre_ts_tickets_endpoint', $endpoint, $id );
		}
		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout'    => 10,
				'headers'    => array( 'Accept' => 'application/json' ),
				'user-agent' => 'Mozilla/5.0 (compatible; CreatingSpaceCore/' . CRE_CORE_VERSION . ')',
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) || ! isset( $json['tickets'] ) || ! is_array( $json['tickets'] ) ) {
			return null;
		}
		return self::summarise_tickets( $json['tickets'] );
	}

	/**
	 * Lowest visible ticket price, its currency, and whether any ticket is on sale.
	 *
	 * @param array $tickets Raw `tickets` array from the API.
	 * @return array{price: ?float, currency: string, on_sale: bool, count: int}
	 */
	public static function summarise_tickets( array $tickets ): array {
		$price    = null;
		$currency = '';
		$on_sale  = false;
		$count    = 0;
		foreach ( $tickets as $t ) {
			if ( ! is_array( $t ) || ( isset( $t['visibility'] ) && 'visible' !== $t['visibility'] ) ) {
				continue;
			}
			++$count;
			if ( isset( $t['status'] ) && 'on-sale' === $t['status'] ) {
				$on_sale = true;
			}
			if ( isset( $t['price'] ) && is_numeric( $t['price'] ) ) {
				$p = (float) $t['price'];
				if ( null === $price || $p < $price ) {
					$price    = $p;
					$currency = isset( $t['currency'] ) ? strtoupper( (string) $t['currency'] ) : '';
				}
			}
		}
		return array(
			'price'    => $price,
			'currency' => $currency,
			'on_sale'  => $on_sale,
			'count'    => $count,
		);
	}

	/**
	 * Parse an event page. Returns null when neither the payload nor OG tags name an event.
	 *
	 * @return array{
	 *   id: string, name: string, summary: string, description: string,
	 *   start_utc: ?int, end_utc: ?int, timezone: string, dates: array,
	 *   location: array, organizer: array, cover: string, status: string,
	 *   state: string, partial: bool
	 * }|null
	 */
	public static function parse_html( string $html, string $id ): ?array {
		$raw = null;
		if ( preg_match( '#<script[^>]*\bid="__NUXT_DATA__"[^>]*>(.*?)</script>#s', $html, $m ) ) {
			$payload = json_decode( $m[1], true );
			if ( ! is_array( $payload ) ) {
				$payload = json_decode( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true );
			}
			if ( is_array( $payload ) ) {
				$root = self::devalue( $payload );
				$raw  = self::find_event( $root, $id );
			}
		}

		if ( is_array( $raw ) && ! empty( $raw['name'] ) ) {
			return self::normalise( $raw, $id );
		}

		$og = self::meta_tags( $html );
		$name = $og['og:title'] ?? ( $og['title'] ?? '' );
		if ( '' === $name ) {
			return null;
		}
		return array(
			'id'          => $id,
			'name'        => $name,
			'summary'     => $og['description'] ?? '',
			'description' => '',
			'start_utc'   => null,
			'end_utc'     => null,
			'timezone'    => '',
			'dates'       => array(),
			'location'    => array(),
			'organizer'   => array(),
			'cover'       => $og['og:image'] ?? '',
			'status'      => '',
			'state'       => '',
			'partial'     => true,
		);
	}

	/**
	 * Map the raw TheraSaaS event object to our shape.
	 */
	private static function normalise( array $raw, string $id ): array {
		$dates = array();
		foreach ( (array) ( $raw['dates'] ?? array() ) as $d ) {
			if ( ! is_array( $d ) ) {
				continue;
			}
			$s = self::to_ts( $d['startDateTime'] ?? null );
			$e = self::to_ts( $d['endDateTime'] ?? null );
			if ( null !== $s ) {
				$dates[] = array( $s, $e ?? $s );
			}
		}

		$start = self::to_ts( $raw['startDateTime'] ?? null );
		$end   = self::to_ts( $raw['endDateTime'] ?? null );
		if ( null === $start && $dates ) {
			$start = $dates[0][0];
		}
		if ( null === $end && $dates ) {
			$end = $dates[ count( $dates ) - 1 ][1];
		}

		$loc = is_array( $raw['location'] ?? null ) ? $raw['location'] : array();
		$org = is_array( $raw['organizer'] ?? null ) ? $raw['organizer'] : array();

		return array(
			'id'          => (string) ( $raw['id'] ?? $id ),
			'name'        => trim( (string) $raw['name'] ),
			'summary'     => trim( (string) ( $raw['summary'] ?? '' ) ),
			'description' => (string) ( $raw['description'] ?? '' ),
			'start_utc'   => $start,
			'end_utc'     => $end ?? $start,
			'timezone'    => (string) ( $raw['timezone'] ?? '' ),
			'dates'       => $dates,
			'location'    => array(
				'type'     => (string) ( $loc['type'] ?? '' ),
				'venue'    => (string) ( $loc['venue'] ?? '' ),
				'address'  => (string) ( $loc['address'] ?? '' ),
				'city'     => (string) ( $loc['city'] ?? '' ),
				'state'    => (string) ( $loc['state'] ?? '' ),
				'zip'      => (string) ( $loc['zip'] ?? '' ),
				'platform' => (string) ( $loc['platform'] ?? '' ),
			),
			'organizer'   => array(
				'name'  => (string) ( $org['name'] ?? '' ),
				'email' => (string) ( $org['email'] ?? '' ),
				'phone' => (string) ( $org['phone'] ?? '' ),
				'image' => (string) ( $org['imageUrl'] ?? '' ),
			),
			'cover'       => (string) ( $raw['coverImage'] ?? '' ),
			'status'      => (string) ( $raw['status'] ?? '' ),
			'state'       => (string) ( $raw['eventState'] ?? '' ),
			'partial'     => null === $start,
		);
	}

	private static function to_ts( $value ): ?int {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		try {
			return ( new \DateTimeImmutable( $value ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Find the event object: first under data["event-social-meta-<id>"], else any
	 * object with this id and a startDateTime.
	 */
	private static function find_event( $root, string $id ): ?array {
		if ( is_array( $root ) && isset( $root['data'] ) && is_array( $root['data'] ) ) {
			foreach ( $root['data'] as $key => $value ) {
				if ( is_string( $key ) && str_starts_with( $key, 'event-social-meta' ) && is_array( $value ) && ( $value['id'] ?? '' ) === $id ) {
					return $value;
				}
			}
		}
		return self::search( $root, $id, 0 );
	}

	private static function search( $node, string $id, int $depth ): ?array {
		if ( ! is_array( $node ) || $depth > 12 ) {
			return null;
		}
		if ( ( $node['id'] ?? null ) === $id && array_key_exists( 'startDateTime', $node ) ) {
			return $node;
		}
		foreach ( $node as $child ) {
			$found = self::search( $child, $id, $depth + 1 );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Resolve a devalue flat array (as used by Nuxt 3 payloads) into plain PHP values.
	 */
	public static function devalue( array $flat ) {
		$memo     = array();
		$resolve  = function ( $index, int $depth ) use ( &$resolve, &$memo, $flat ) {
			if ( ! is_int( $index ) || $index < 0 || ! array_key_exists( $index, $flat ) || $depth > 64 ) {
				return null;
			}
			if ( array_key_exists( $index, $memo ) ) {
				return $memo[ $index ];
			}
			$value = $flat[ $index ];
			if ( ! is_array( $value ) ) {
				return $memo[ $index ] = $value;
			}
			if ( array_is_list( $value ) && isset( $value[0] ) && is_string( $value[0] ) ) {
				$tag = $value[0];
				if ( in_array( $tag, self::WRAPPERS, true ) ) {
					$out = isset( $value[1] ) ? $resolve( $value[1], $depth + 1 ) : null;
				} elseif ( 'Date' === $tag ) {
					$out = $value[1] ?? null;
				} elseif ( 'Set' === $tag ) {
					$out = array();
					foreach ( array_slice( $value, 1 ) as $i ) {
						$out[] = $resolve( $i, $depth + 1 );
					}
				} elseif ( 'Map' === $tag || 'null' === $tag ) {
					$out = array();
					$rest = array_slice( $value, 1 );
					for ( $i = 0; $i + 1 < count( $rest ); $i += 2 ) {
						$k = $resolve( $rest[ $i ], $depth + 1 );
						if ( is_string( $k ) || is_int( $k ) ) {
							$out[ $k ] = $resolve( $rest[ $i + 1 ], $depth + 1 );
						}
					}
				} else {
					$out = null; // RegExp, BigInt, Island and other tags we don't need.
				}
				return $memo[ $index ] = $out;
			}
			$out = array();
			foreach ( $value as $k => $i ) {
				$out[ $k ] = $resolve( $i, $depth + 1 );
			}
			return $memo[ $index ] = $out;
		};
		return $resolve( 0, 0 );
	}

	/**
	 * Collect <meta> name/property → content from the page head.
	 *
	 * @return array<string,string>
	 */
	public static function meta_tags( string $html ): array {
		$out = array();
		if ( preg_match_all( '#<meta\s+[^>]*>#i', $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( '#\b(?:name|property)="([^"]+)"#i', $tag, $k ) && preg_match( '#\bcontent="([^"]*)"#i', $tag, $v ) ) {
					$key = strtolower( $k[1] );
					if ( ! isset( $out[ $key ] ) ) {
						$out[ $key ] = html_entity_decode( $v[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					}
				}
			}
		}
		return $out;
	}
}
