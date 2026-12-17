<?php
/**
 * Display strings for an event, always in the event's own timezone.
 *
 * Every method except from_post() is pure: it takes the event array that
 * from_post() builds, so tests can call it without WordPress.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Format {

	const FALLBACK_TZ = 'America/Chicago';
	const DASH        = ' – ';

	/**
	 * Build the event array from post meta.
	 *
	 * @return array{start: ?int, end: ?int, timezone: string, location: array, organizer: array,
	 *   price: string, currency: string, price_override: string, schedule_note: string,
	 *   url: string, status: string}
	 */
	public static function from_post( int $post_id ): array {
		$start = get_post_meta( $post_id, '_cre_ts_start_utc', true );
		$end   = get_post_meta( $post_id, '_cre_ts_end_utc', true );
		$loc   = json_decode( (string) get_post_meta( $post_id, '_cre_ts_location', true ), true );
		$org   = json_decode( (string) get_post_meta( $post_id, '_cre_ts_organizer', true ), true );

		return array(
			'start'          => '' === $start ? null : (int) $start,
			'end'            => '' === $end ? null : (int) $end,
			'timezone'       => (string) get_post_meta( $post_id, '_cre_ts_timezone', true ),
			'location'       => is_array( $loc ) ? $loc : array(),
			'organizer'      => is_array( $org ) ? $org : array(),
			'price'          => (string) get_post_meta( $post_id, '_cre_ts_price', true ),
			'currency'       => (string) get_post_meta( $post_id, '_cre_ts_currency', true ),
			'price_override' => (string) get_post_meta( $post_id, '_cre_price_override', true ),
			'schedule_note'  => (string) get_post_meta( $post_id, '_cre_schedule_note', true ),
			'url'            => (string) get_post_meta( $post_id, '_cre_ts_url', true ),
			'status'         => (string) get_post_meta( $post_id, '_cre_ts_status', true ),
		);
	}

	public static function zone( string $tz ): \DateTimeZone {
		try {
			return new \DateTimeZone( '' !== $tz ? $tz : self::FALLBACK_TZ );
		} catch ( \Exception $e ) {
			return new \DateTimeZone( self::FALLBACK_TZ );
		}
	}

	private static function local( int $ts, string $tz ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( self::zone( $tz ) );
	}

	/**
	 * "Tue, Jan 5, 2027" for one day; "Jan 5 – Feb 9, 2027" across days;
	 * "Dec 29, 2026 – Jan 5, 2027" across years. The schedule note follows after " · ".
	 */
	public static function date( array $e ): string {
		if ( null === $e['start'] ) {
			return '';
		}
		$s = self::local( $e['start'], $e['timezone'] );
		$f = self::local( $e['end'] ?? $e['start'], $e['timezone'] );

		if ( $s->format( 'Y-m-d' ) === $f->format( 'Y-m-d' ) ) {
			$out = $s->format( 'D, M j, Y' );
		} elseif ( $s->format( 'Y' ) === $f->format( 'Y' ) ) {
			$out = $s->format( 'M j' ) . self::DASH . $f->format( 'M j, Y' );
		} else {
			$out = $s->format( 'M j, Y' ) . self::DASH . $f->format( 'M j, Y' );
		}

		$note = trim( (string) ( $e['schedule_note'] ?? '' ) );
		return '' === $note ? $out : $out . ' · ' . $note;
	}

	/**
	 * "1:00 – 1:45 PM CST", or "11:00 AM – 12:30 PM CST" when the half of the day changes.
	 * Uses the clock times of the start and the end.
	 */
	public static function time( array $e ): string {
		if ( null === $e['start'] ) {
			return '';
		}
		$s = self::local( $e['start'], $e['timezone'] );
		$f = self::local( $e['end'] ?? $e['start'], $e['timezone'] );

		$abbr = $s->format( 'T' );
		$abbr = preg_match( '/^[A-Z]{2,5}$/', $abbr ) ? ' ' . $abbr : '';

		if ( $s->format( 'H:i' ) === $f->format( 'H:i' ) ) {
			return $s->format( 'g:i A' ) . $abbr;
		}
		if ( $s->format( 'A' ) === $f->format( 'A' ) ) {
			return $s->format( 'g:i' ) . self::DASH . $f->format( 'g:i A' ) . $abbr;
		}
		return $s->format( 'g:i A' ) . self::DASH . $f->format( 'g:i A' ) . $abbr;
	}

	/** Start time alone, e.g. "1:00 PM CST". */
	public static function start_time( array $e ): string {
		if ( null === $e['start'] ) {
			return '';
		}
		$s    = self::local( $e['start'], $e['timezone'] );
		$abbr = $s->format( 'T' );
		return $s->format( 'g:i A' ) . ( preg_match( '/^[A-Z]{2,5}$/', $abbr ) ? ' ' . $abbr : '' );
	}

	/** End time alone, e.g. "1:45 PM CST". */
	public static function end_time( array $e ): string {
		if ( null === $e['end'] ) {
			return '';
		}
		$f    = self::local( $e['end'], $e['timezone'] );
		$abbr = $f->format( 'T' );
		return $f->format( 'g:i A' ) . ( preg_match( '/^[A-Z]{2,5}$/', $abbr ) ? ' ' . $abbr : '' );
	}

	/** "Online", or "Venue, City" / the address parts that exist. */
	public static function location( array $e ): string {
		$l = $e['location'];
		if ( ! $l ) {
			return '';
		}
		if ( 'online' === ( $l['type'] ?? '' ) ) {
			$label = 'Online';
			if ( function_exists( 'apply_filters' ) ) {
				$label = (string) apply_filters( 'cre_event_online_label', $label );
			}
			return $label;
		}
		$parts = array_filter(
			array( $l['venue'] ?? '', $l['city'] ?? '' ),
			static fn( $p ) => '' !== trim( (string) $p )
		);
		if ( ! $parts ) {
			$parts = array_filter( array( $l['address'] ?? '', $l['state'] ?? '' ), static fn( $p ) => '' !== trim( (string) $p ) );
		}
		return implode( ', ', array_map( 'trim', $parts ) );
	}

	/** Manual override, else the fetched price ("$210", "$12.50", "Free"), else ''. */
	public static function price( array $e ): string {
		$override = trim( (string) ( $e['price_override'] ?? '' ) );
		if ( '' !== $override ) {
			return $override;
		}
		if ( '' === (string) $e['price'] || ! is_numeric( $e['price'] ) ) {
			return '';
		}
		$amount = (float) $e['price'];
		if ( $amount <= 0 ) {
			return 'Free';
		}
		$symbols = array(
			'USD' => '$',
			'CAD' => '$',
			'EUR' => '€',
			'GBP' => '£',
		);
		$cur    = strtoupper( (string) $e['currency'] );
		$symbol = $symbols[ $cur ] ?? ( '' === $cur ? '$' : $cur . ' ' );
		$number = floor( $amount ) === $amount ? number_format( $amount, 0 ) : number_format( $amount, 2 );
		return $symbol . $number;
	}

	public static function organizer( array $e ): string {
		return trim( (string) ( $e['organizer']['name'] ?? '' ) );
	}

	/** 'upcoming' or 'ended' (ended once the end time has passed). */
	public static function state( array $e, ?int $now = null ): string {
		$now = $now ?? time();
		$end = $e['end'] ?? $e['start'];
		if ( null === $end ) {
			return 'upcoming';
		}
		return $end < $now ? 'ended' : 'upcoming';
	}
}
