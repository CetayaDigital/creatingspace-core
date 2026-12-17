<?php
/**
 * Turns a normalised TheraSaaS event into post fields and meta.
 *
 * clean_description() and to_meta() are pure so tests can run them.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Event_Mapper {

	/** Tags kept in the description. Others are unwrapped (their text stays). */
	const KEEP = array( 'h2', 'h3', 'h4', 'p', 'ul', 'ol', 'li', 'strong', 'em', 'a', 'br', 'blockquote' );

	/** Tags renamed before filtering. */
	const RENAME = array(
		'b'  => 'strong',
		'i'  => 'em',
		'h1' => 'h2',
		'h5' => 'h4',
		'h6' => 'h4',
	);

	/** Tags removed with their content. */
	const DROP = array( 'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'img', 'video', 'audio', 'noscript', 'template' );

	/**
	 * Meta written by sync (everything TheraSaaS owns).
	 *
	 * @return array<string,mixed>
	 */
	public static function to_meta( array $event, string $url ): array {
		$tickets = $event['tickets'] ?? null;
		$price   = '';
		$curr    = '';
		$on_sale = '';
		if ( is_array( $tickets ) ) {
			$price   = null === $tickets['price'] ? '' : (string) $tickets['price'];
			$curr    = (string) $tickets['currency'];
			$on_sale = $tickets['on_sale'] ? '1' : '0';
		}

		return array(
			'_cre_ts_url'       => $url,
			'_cre_ts_id'        => (string) $event['id'],
			'_cre_ts_start_utc' => null === $event['start_utc'] ? '' : (string) $event['start_utc'],
			'_cre_ts_end_utc'   => null === $event['end_utc'] ? '' : (string) $event['end_utc'],
			'_cre_ts_timezone'  => (string) $event['timezone'],
			'_cre_ts_dates'     => wp_json( $event['dates'] ),
			'_cre_ts_location'  => wp_json( $event['location'] ),
			'_cre_ts_organizer' => wp_json( $event['organizer'] ),
			'_cre_ts_summary'   => (string) $event['summary'],
			'_cre_ts_price'     => $price,
			'_cre_ts_currency'  => $curr,
			'_cre_ts_on_sale'   => $on_sale,
			'_cre_ts_status'    => (string) $event['status'],
			'_cre_ts_state'     => (string) $event['state'],
			'_cre_ts_partial'   => $event['partial'] ? '1' : '0',
		);
	}

	/**
	 * A stable fingerprint of everything sync writes, to tell whether anything changed.
	 */
	public static function fingerprint( array $event, string $url ): string {
		$meta                     = self::to_meta( $event, $url );
		$meta['title']            = $event['name'];
		$meta['content']          = self::clean_description( (string) $event['description'] );
		$meta['cover']            = (string) $event['cover'];
		return md5( (string) json_encode( $meta ) );
	}

	/**
	 * Clean TheraSaaS description HTML: no inline styles or attributes, spans
	 * unwrapped, <p> inside <li> flattened, h1 demoted, only safe tags kept.
	 */
	public static function clean_description( string $html ): string {
		$html = trim( $html );
		if ( '' === $html ) {
			return '';
		}

		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"?><div id="cre-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$root = $doc->getElementById( 'cre-root' );
		if ( ! $root ) {
			foreach ( $doc->getElementsByTagName( 'div' ) as $div ) {
				$root = $div;
				break;
			}
		}
		if ( ! $root ) {
			return '';
		}

		self::clean_children( $doc, $root );

		$out = '';
		foreach ( $root->childNodes as $child ) {
			$out .= $doc->saveHTML( $child );
		}

		// <li><p>text</p></li> → <li>text</li>.
		$out = preg_replace( '#<li>\s*<p>(.*?)</p>\s*</li>#s', '<li>$1</li>', $out );
		// Empty paragraphs and headings left by unwrapped spacers.
		$out = preg_replace( '#<(p|h2|h3|h4)>(?:\s|&nbsp;|\xC2\xA0|<br>)*</\1>#', '', $out );
		// One newline before each opening block tag.
		$out = preg_replace( '#>\s*<(p|h2|h3|h4|ul|ol|li|blockquote)\b#', ">\n<$1", $out );

		$out = trim( (string) $out );
		if ( function_exists( 'wp_kses_post' ) ) {
			$out = wp_kses_post( $out );
		}
		return $out;
	}

	private static function clean_children( \DOMDocument $doc, \DOMNode $parent ): void {
		$children = array();
		foreach ( $parent->childNodes as $child ) {
			$children[] = $child;
		}

		foreach ( $children as $node ) {
			if ( XML_COMMENT_NODE === $node->nodeType || XML_PI_NODE === $node->nodeType ) {
				$parent->removeChild( $node );
				continue;
			}
			if ( XML_ELEMENT_NODE !== $node->nodeType ) {
				continue;
			}

			$tag = strtolower( $node->nodeName );
			if ( in_array( $tag, self::DROP, true ) ) {
				$parent->removeChild( $node );
				continue;
			}

			self::clean_children( $doc, $node );

			if ( isset( self::RENAME[ $tag ] ) ) {
				$node = self::rename( $doc, $node, self::RENAME[ $tag ] );
				$tag  = self::RENAME[ $tag ];
			}

			if ( ! in_array( $tag, self::KEEP, true ) ) {
				while ( $node->firstChild ) {
					$parent->insertBefore( $node->firstChild, $node );
				}
				$parent->removeChild( $node );
				continue;
			}

			$href = 'a' === $tag ? trim( (string) $node->getAttribute( 'href' ) ) : '';
			while ( $node->attributes->length ) {
				$node->removeAttribute( $node->attributes->item( 0 )->nodeName );
			}
			if ( 'a' === $tag ) {
				if ( preg_match( '#^(https?:|mailto:|tel:)#i', $href ) ) {
					$node->setAttribute( 'href', $href );
					$node->setAttribute( 'rel', 'noopener' );
				} else {
					while ( $node->firstChild ) {
						$parent->insertBefore( $node->firstChild, $node );
					}
					$parent->removeChild( $node );
				}
			}
		}
	}

	private static function rename( \DOMDocument $doc, \DOMElement $node, string $to ): \DOMElement {
		$new = $doc->createElement( $to );
		foreach ( $node->attributes as $attr ) {
			$new->setAttribute( $attr->nodeName, $attr->nodeValue );
		}
		while ( $node->firstChild ) {
			$new->appendChild( $node->firstChild );
		}
		$node->parentNode->replaceChild( $new, $node );
		return $new;
	}
}

/**
 * JSON for meta storage, using wp_json_encode when WordPress is loaded.
 */
function wp_json( $value ): string {
	return function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $value ) : (string) json_encode( $value );
}
