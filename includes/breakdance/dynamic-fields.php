<?php
/**
 * Breakdance dynamic data fields for events (category "Creating Space events").
 *
 * Loaded only after \Breakdance\DynamicData\StringField exists. Rules from the
 * playbook: every defaultAttributes() value is a string; no control is named
 * `field`; proOnly() is false. A URL field is a StringField whose returnTypes()
 * include 'url' (as Breakdance's own PostPermalink does).
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Breakdance;

use Breakdance\DynamicData\StringData;
use Breakdance\DynamicData\StringField;
use CreatingSpace\Core\Events\Format;
use CreatingSpace\Core\Events\Shortcodes;

defined( 'ABSPATH' ) || exit;

/**
 * @return string[] Field class names to register.
 */
function event_field_classes(): array {
	return array(
		Event_Date_Field::class,
		Event_Time_Field::class,
		Event_Location_Field::class,
		Event_Price_Field::class,
		Event_Organizer_Field::class,
		Event_Status_Field::class,
		Event_Booking_Url_Field::class,
	);
}

abstract class Event_Field extends StringField {

	abstract protected function value( array $event ): string;

	public function category() {
		return 'Creating Space events';
	}

	public function defaultAttributes() {
		return array();
	}

	public function proOnly() {
		return false;
	}

	public function handler( $attributes ): StringData {
		$id = Shortcodes::post_id();
		return StringData::fromString( $id ? $this->value( Format::from_post( $id ) ) : '' );
	}
}

final class Event_Date_Field extends Event_Field {
	public function label() {
		return 'Event date';
	}
	public function slug() {
		return 'cre_event_date';
	}
	protected function value( array $event ): string {
		return Format::date( $event );
	}
}

final class Event_Time_Field extends Event_Field {
	public function label() {
		return 'Event time';
	}
	public function slug() {
		return 'cre_event_time';
	}
	protected function value( array $event ): string {
		return Format::time( $event );
	}
}

final class Event_Location_Field extends Event_Field {
	public function label() {
		return 'Event location';
	}
	public function slug() {
		return 'cre_event_location';
	}
	protected function value( array $event ): string {
		return Format::location( $event );
	}
}

final class Event_Price_Field extends Event_Field {
	public function label() {
		return 'Event price';
	}
	public function slug() {
		return 'cre_event_price';
	}
	protected function value( array $event ): string {
		return Format::price( $event );
	}
}

final class Event_Organizer_Field extends Event_Field {
	public function label() {
		return 'Event host';
	}
	public function slug() {
		return 'cre_event_organizer';
	}
	protected function value( array $event ): string {
		return Format::organizer( $event );
	}
}

final class Event_Status_Field extends Event_Field {
	public function label() {
		return 'Event status (upcoming / ended)';
	}
	public function slug() {
		return 'cre_event_status';
	}
	protected function value( array $event ): string {
		return Format::state( $event );
	}
}

final class Event_Booking_Url_Field extends Event_Field {
	public function label() {
		return 'Event booking link (TheraSaaS)';
	}
	public function slug() {
		return 'cre_event_booking_url';
	}
	public function returnTypes() {
		return array( 'string', 'url' );
	}
	protected function value( array $event ): string {
		return (string) $event['url'];
	}
}
