<?php
/**
 * Plain-PHP tests (no WordPress, no Composer). Run: php tests/run.php
 *
 * @package CreatingSpace\Core
 */

namespace Breakdance\DynamicData {
	// Minimal stand-ins for the Breakdance base classes the fields extend.
	if ( ! class_exists( StringField::class ) ) {
		abstract class StringField {
			public function returnTypes() {
				return array( 'string' );
			}
		}
		final class StringData {
			public string $value = '';
			public static function fromString( $s ): self {
				$d        = new self();
				$d->value = (string) $s;
				return $d;
			}
		}
	}
}

namespace {

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'CRE_CORE_VERSION', 'test' );

	$root = dirname( __DIR__ );
	require $root . '/includes/events/class-therasaas-client.php';
	require $root . '/includes/events/class-event-mapper.php';
	require $root . '/includes/events/class-format.php';
	require $root . '/includes/breakdance/dynamic-fields.php';
	require $root . '/includes/events/class-post-type.php';
	require $root . '/includes/events/class-term-box.php';
	require $root . '/includes/events/class-sync.php';

	use CreatingSpace\Core\Events\Event_Mapper;
	use CreatingSpace\Core\Events\Format;
	use CreatingSpace\Core\Events\TheraSaaS_Client as Client;

	$failures = 0;
	$count    = 0;

	function check( string $label, bool $ok, $got = null ): void {
		global $failures, $count;
		++$count;
		if ( $ok ) {
			echo "  ok   $label\n";
			return;
		}
		++$failures;
		echo "  FAIL $label" . ( null === $got ? '' : ' (got: ' . var_export( $got, true ) . ')' ) . "\n";
	}

	function eq( string $label, $expected, $got ): void {
		check( $label, $expected === $got, $got );
	}

	$id   = '6b1b367022dfecda5fba1f3d';
	$url  = 'https://link.therasaas.com/events/event-details/' . $id;
	$html = file_get_contents( __DIR__ . '/fixtures/midday-reset.html' );

	echo "URL validation\n";
	eq( 'valid link gives the id', $id, Client::event_id_from_url( $url ) );
	eq( 'trailing slash and spaces ok', $id, Client::event_id_from_url( "  $url/ " ) );
	eq( 'upper-case id normalised', $id, Client::event_id_from_url( 'https://link.therasaas.com/events/event-details/' . strtoupper( $id ) ) );
	eq( 'http rejected', null, Client::event_id_from_url( str_replace( 'https:', 'http:', $url ) ) );
	eq( 'other host rejected', null, Client::event_id_from_url( 'https://evil.example.com/events/event-details/' . $id ) );
	eq( 'look-alike host rejected', null, Client::event_id_from_url( 'https://link.therasaas.com.evil.com/events/event-details/' . $id ) );
	eq( 'wrong path rejected', null, Client::event_id_from_url( 'https://link.therasaas.com/widget/booking/' . $id ) );
	eq( 'short id rejected', null, Client::event_id_from_url( 'https://link.therasaas.com/events/event-details/abc123' ) );
	eq( 'query string dropped in canonical', $url, Client::canonical_url( $url . '?utm_source=x' ) );

	echo "Payload parsing (fixture)\n";
	$e = Client::parse_html( $html, $id );
	check( 'event found', is_array( $e ) );
	eq( 'id', $id, $e['id'] );
	eq( 'name', 'Midday Reset', $e['name'] );
	eq( 'summary', 'Chair-Based Trauma-Informed Yoga', $e['summary'] );
	eq( 'start (UTC)', strtotime( '2027-01-05T19:00:00Z' ), $e['start_utc'] );
	eq( 'end (UTC)', strtotime( '2027-02-09T19:45:00Z' ), $e['end_utc'] );
	eq( 'timezone', 'US/Central', $e['timezone'] );
	eq( 'one date block', 1, count( $e['dates'] ) );
	eq( 'location online', 'online', $e['location']['type'] );
	eq( 'organizer', 'Joslyn Barajas, LCSW', $e['organizer']['name'] );
	check( 'cover image URL', str_ends_with( $e['cover'], 'abc3cc37-3b0b-4374-afc6-93ebe1702bfc.png' ), $e['cover'] );
	eq( 'status', 'published', $e['status'] );
	eq( 'not partial', false, $e['partial'] );
	check( 'description present', strlen( $e['description'] ) > 1000 );

	echo "Description cleaning\n";
	$clean = Event_Mapper::clean_description( $e['description'] );
	check( 'no style attributes', ! str_contains( $clean, 'style=' ) );
	check( 'no dir/role/aria attributes', ! preg_match( '/\s(dir|role|aria-level)=/', $clean ) );
	check( 'no spans', ! str_contains( $clean, '<span' ) );
	check( 'h2 kept', str_contains( $clean, '<h2><strong>Midday Reset: Chair-Based Trauma-Informed Yoga</strong></h2>' ), substr( $clean, 0, 120 ) );
	check( 'list kept, <p> inside <li> flattened', str_contains( $clean, '<li>Participate or rest.</li>' ) );
	check( 'em kept', str_contains( $clean, '<em>An opportunity to pause, move, and reconnect with your body.</em>' ) );
	check( 'text survives', str_contains( $clean, 'No previous yoga experience' ) );
	$dirty = '<h1 class="x">Title</h1><p style="color:red" onclick="x()">Hi <b>there</b> <span>you</span></p><script>alert(1)</script>'
		. '<p><a href="javascript:alert(1)">bad</a> <a href="https://ok.example" target="_blank">good</a></p><p>&nbsp;</p><img src=x onerror=y><iframe src="x"></iframe>';
	$c = Event_Mapper::clean_description( $dirty );
	eq( 'hostile input cleaned', '<h2>Title</h2>' . "\n" . '<p>Hi <strong>there</strong> you</p>' . "\n" . '<p>bad <a href="https://ok.example" rel="noopener">good</a></p>', $c );
	eq( 'empty input', '', Event_Mapper::clean_description( '  ' ) );

	echo "OG fallback\n";
	$no_payload = preg_replace( '#<script[^>]*id="__NUXT_DATA__".*?</script>#s', '', $html );
	$f          = Client::parse_html( $no_payload, $id );
	eq( 'fallback name', 'Midday Reset', $f['name'] );
	eq( 'fallback summary', 'Chair-Based Trauma-Informed Yoga', $f['summary'] );
	eq( 'fallback is partial', true, $f['partial'] );
	check( 'fallback cover', str_contains( $f['cover'], 'abc3cc37' ) );
	$broken = preg_replace( '#(<script[^>]*id="__NUXT_DATA__"[^>]*>)#', '$1{broken', $html );
	eq( 'malformed payload falls back', true, Client::parse_html( $broken, $id )['partial'] );
	eq( 'wrong id falls back', true, Client::parse_html( $html, str_repeat( 'a', 24 ) )['partial'] );
	eq( 'nothing at all gives null', null, Client::parse_html( '<html><body>Not found</body></html>', $id ) );

	echo "Tickets\n";
	$t = json_decode( file_get_contents( __DIR__ . '/fixtures/midday-reset-tickets.json' ), true );
	$s = Client::summarise_tickets( $t['tickets'] );
	eq( 'price', 210.0, $s['price'] );
	eq( 'currency', 'USD', $s['currency'] );
	eq( 'on sale', true, $s['on_sale'] );
	$s2 = Client::summarise_tickets(
		array(
			array( 'price' => 50, 'currency' => 'usd', 'status' => 'sold-out', 'visibility' => 'visible' ),
			array( 'price' => 10, 'currency' => 'usd', 'status' => 'on-sale', 'visibility' => 'hidden' ),
			array( 'price' => 35.5, 'currency' => 'usd', 'status' => 'on-sale', 'visibility' => 'visible' ),
		)
	);
	eq( 'lowest visible price', 35.5, $s2['price'] );
	eq( 'hidden ticket ignored in count', 2, $s2['count'] );
	eq( 'no tickets', null, Client::summarise_tickets( array() )['price'] );

	echo "Formatting\n";
	$ev = array(
		'start'          => $e['start_utc'],
		'end'            => $e['end_utc'],
		'timezone'       => $e['timezone'],
		'location'       => $e['location'],
		'organizer'      => $e['organizer'],
		'price'          => '210',
		'currency'       => 'USD',
		'price_override' => '',
		'schedule_note'  => '',
		'url'            => $url,
		'status'         => 'published',
	);
	eq( 'date range', 'Jan 5 – Feb 9, 2027', Format::date( $ev ) );
	eq( 'date range + note', 'Jan 5 – Feb 9, 2027 · Tuesdays, 6 weeks', Format::date( array_merge( $ev, array( 'schedule_note' => 'Tuesdays, 6 weeks' ) ) ) );
	eq( 'time range CST', '1:00 – 1:45 PM CST', Format::time( $ev ) );
	eq( 'start time', '1:00 PM CST', Format::start_time( $ev ) );
	eq( 'end time', '1:45 PM CST', Format::end_time( $ev ) );
	eq( 'location', 'Online', Format::location( $ev ) );
	eq( 'price', '$210', Format::price( $ev ) );
	eq( 'price cents', '$12.50', Format::price( array_merge( $ev, array( 'price' => '12.5' ) ) ) );
	eq( 'price free', 'Free', Format::price( array_merge( $ev, array( 'price' => '0' ) ) ) );
	eq( 'price override wins', '$210 for 6 weeks', Format::price( array_merge( $ev, array( 'price_override' => '$210 for 6 weeks' ) ) ) );
	eq( 'no price', '', Format::price( array_merge( $ev, array( 'price' => '' ) ) ) );
	eq( 'organizer', 'Joslyn Barajas, LCSW', Format::organizer( $ev ) );

	$june = array_merge(
		$ev,
		array(
			'start' => strtotime( '2027-06-12T15:00:00Z' ),
			'end'   => strtotime( '2027-06-12T18:30:00Z' ),
		)
	);
	eq( 'single day', 'Sat, Jun 12, 2027', Format::date( $june ) );
	eq( 'DST gives CDT, AM to PM', '10:00 AM – 1:30 PM CDT', Format::time( $june ) );
	$newyear = array_merge(
		$ev,
		array(
			'start' => strtotime( '2026-12-29T18:00:00Z' ),
			'end'   => strtotime( '2027-01-05T19:00:00Z' ),
		)
	);
	eq( 'across years', 'Dec 29, 2026 – Jan 5, 2027', Format::date( $newyear ) );
	eq( 'bad timezone falls back to Chicago', '1:00 – 1:45 PM CST', Format::time( array_merge( $ev, array( 'timezone' => 'Nowhere/Land' ) ) ) );
	eq( 'venue + city', 'Creating Space, Geneva', Format::location( array_merge( $ev, array( 'location' => array( 'type' => 'in-person', 'venue' => 'Creating Space', 'city' => 'Geneva' ) ) ) ) );
	eq( 'no dates', '', Format::date( array_merge( $ev, array( 'start' => null ) ) ) );

	eq( 'upcoming before end', 'upcoming', Format::state( $ev, strtotime( '2027-02-09T19:00:00Z' ) ) );
	eq( 'ended after end', 'ended', Format::state( $ev, strtotime( '2027-02-09T20:00:00Z' ) ) );

	echo "Mapper\n";
	$e['tickets'] = $s;
	$meta         = Event_Mapper::to_meta( $e, $url );
	eq( 'meta price', '210', $meta['_cre_ts_price'] );
	eq( 'meta start', (string) $e['start_utc'], $meta['_cre_ts_start_utc'] );
	check( 'every meta value is a string', array_reduce( $meta, static fn( $ok, $v ) => $ok && is_string( $v ), true ) );
	eq( 'fingerprint stable', Event_Mapper::fingerprint( $e, $url ), Event_Mapper::fingerprint( $e, $url ) );
	$e2         = $e;
	$e2['name'] = 'Midday Reset (new)';
	check( 'fingerprint changes with data', Event_Mapper::fingerprint( $e, $url ) !== Event_Mapper::fingerprint( $e2, $url ) );

	echo "Breakdance fields\n";
	$slugs = array();
	foreach ( \CreatingSpace\Core\Breakdance\event_field_classes() as $class ) {
		$field = new $class();
		$slugs[] = $field->slug();
		check( $class . ' defaults are strings', array_reduce( (array) $field->defaultAttributes(), static fn( $ok, $v ) => $ok && is_string( $v ), true ) );
		check( $class . ' is not pro-only', false === $field->proOnly() );
	}
	eq( 'unique slugs', count( $slugs ), count( array_unique( $slugs ) ) );
	check( 'booking link returns url', in_array( 'url', ( new \CreatingSpace\Core\Breakdance\Event_Booking_Url_Field() )->returnTypes(), true ) );

	echo "\nEvent type radios\n";
	$tb = \CreatingSpace\Core\Events\Term_Box::class;
	$a  = $tb::filter_args( array( 'hierarchical' => false ), 'event-type' );
	eq( 'radio callback set', array( $tb, 'render' ), $a['meta_box_cb'] );
	eq( 'ids sanitised as checkboxes', 'taxonomy_meta_box_sanitize_cb_checkboxes', $a['meta_box_sanitize_cb'] );
	eq( 'no quick-edit tag field', false, $a['show_in_quick_edit'] );
	eq( 'other args kept', false, $a['hierarchical'] );
	eq( 'other taxonomies untouched', array( 'x' => 1 ), $tb::filter_args( array( 'x' => 1 ), 'category' ) );
	eq( 'no term selects None', 0, $tb::selected_id( array() ) );
	eq( 'first term selected', 81, $tb::selected_id( array( 81, 36 ) ) );
	eq( 'numeric string id', 36, $tb::selected_id( array( '36' ) ) );

	echo "\nWebsite fields seeded from the summary\n";
	$sy = \CreatingSpace\Core\Events\Sync::class;
	eq( 'both empty: both filled', array( 'excerpt' => 'Sub', 'seo_desc' => 'Sub' ), $sy::fields_to_seed( '', '', ' Sub ' ) );
	eq( 'written excerpt kept', array( 'seo_desc' => 'Sub' ), $sy::fields_to_seed( 'Mine', '', 'Sub' ) );
	eq( 'written SEO kept', array( 'excerpt' => 'Sub' ), $sy::fields_to_seed( '  ', 'Mine', 'Sub' ) );
	eq( 'nothing to fill', array(), $sy::fields_to_seed( 'A', 'B', 'Sub' ) );
	eq( 'no summary: nothing', array(), $sy::fields_to_seed( '', '', '' ) );

	echo "\n$count checks, $failures failed\n";
	exit( $failures ? 1 : 0 );
}
