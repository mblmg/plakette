<?php
/**
 * Module "img_alts": alt attributes for images that are delivered without one.
 *
 * Value: [ image key => alt text ]  ('' = decorative image → alt="").
 * The image key is the path of the file without host, query and WordPress size suffix
 * (/wp-content/uploads/bild-1024x576.png → /wp-content/uploads/bild.png), so every size of an image matches.
 *
 * The HTML pipeline adds the stored alt only to <img> tags that have NO alt attribute at all – an alt written in the
 * editor (also alt="") always wins. Typical sources: page builder templates (Breakdance header logo, loop/post
 * templates with dynamic images whose media library alt is empty), theme files, widgets.
 * Fixed by the checks a11y_img_alt (delivered pages) and content_alt (decorative images in post content).
 */

defined( 'ABSPATH' ) || exit;

class Plakette_Img_Alt {

	const MODULE = 'img_alts';

	/** "/wp-content/uploads/bild-1024x576.png?ver=2" (any host) → "/wp-content/uploads/bild.png"; '' for data: URLs. */
	public static function key( $src ) {
		$src = html_entity_decode( trim( (string) $src ), ENT_QUOTES, 'UTF-8' );
		if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
			return '';
		}
		$path = (string) wp_parse_url( 0 === strpos( $src, '//' ) ? 'https:' . $src : $src, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		$path = rawurldecode( $path );
		return (string) preg_replace( '/-(\d+x\d+|scaled)(?=\.[a-z0-9]+$)/i', '', $path );
	}

	/** @return array key => alt */
	public static function map() {
		$m = Plakette_Modules::get( self::MODULE );
		return is_array( $m ) ? $m : array();
	}

	/** Stored alt for an image address: string ('' = decorative) or null. */
	public static function lookup( $src ) {
		$key = self::key( $src );
		$map = self::map();
		return '' !== $key && array_key_exists( $key, $map ) ? (string) $map[ $key ] : null;
	}

	/**
	 * Stores alt texts (key => text|'' ) on top of the existing ones (undoable).
	 */
	public static function store( array $alts, array &$undo ) {
		if ( ! $alts ) {
			return;
		}
		$map = self::map();
		foreach ( $alts as $key => $alt ) {
			$map[ (string) $key ] = (string) $alt;
		}
		Plakette_Log::set_module( self::MODULE, $map, $undo );
	}

	/** Media library entry of a local image address (also of a generated size), 0 if none. */
	public static function attachment( $src ) {
		$src = html_entity_decode( (string) $src, ENT_QUOTES, 'UTF-8' );
		if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
			return 0;
		}
		if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
			$src = home_url( $src );
		}
		$id = attachment_url_to_postid( $src );
		if ( ! $id ) {
			$id = attachment_url_to_postid( preg_replace( '/-(\d+x\d+)(?=\.[a-z0-9]+$)/i', '', $src ) );
		}
		if ( ! $id ) {
			$id = attachment_url_to_postid( preg_replace( '/(?=\.[a-z0-9]+$)/i', '-scaled', preg_replace( '/-(\d+x\d+)(?=\.[a-z0-9]+$)/i', '', $src ), 1 ) );
		}
		return (int) $id;
	}

	/**
	 * <img> tags of an HTML page that have no alt attribute (what Lighthouse reports as "image-alt").
	 * Images hidden from screen readers (aria-hidden="true", role="presentation|none") and data: URLs are skipped.
	 *
	 * @return array[] [ src, key ]
	 */
	public static function missing( $html ) {
		$out = array();
		$p   = new WP_HTML_Tag_Processor( (string) $html );
		while ( $p->next_tag( 'img' ) ) {
			if ( null !== $p->get_attribute( 'alt' ) ) {
				continue;
			}
			if ( 'true' === strtolower( (string) $p->get_attribute( 'aria-hidden' ) ) || in_array( strtolower( (string) $p->get_attribute( 'role' ) ), array( 'presentation', 'none' ), true ) ) {
				continue;
			}
			$src = (string) $p->get_attribute( 'src' );
			if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
				$src = (string) $p->get_attribute( 'data-src' );
			}
			$key = self::key( $src );
			if ( '' !== $key ) {
				$out[] = array( 'src' => $src, 'key' => $key );
			}
		}
		return $out;
	}

	/* ================================================================== delivery */

	public static function boot() {
		if ( self::map() ) {
			Plakette_Html::add( self::MODULE, array( __CLASS__, 'apply' ), 7 );
		}
	}

	public static function apply( $html ) {
		$map = self::map();
		if ( ! $map ) {
			return $html;
		}
		return Plakette_Html::outside_code(
			$html,
			function ( $part ) use ( $map ) {
				if ( false === stripos( $part, '<img' ) ) {
					return $part;
				}
				$out = preg_replace_callback(
					'#<img\b[^>]*>#i',
					function ( $m ) use ( $map ) {
						$tag = $m[0];
						if ( Plakette_Html::has_attr( $tag, 'alt' ) ) {
							return $tag;
						}
						$src = Plakette_Html::attr( $tag, 'src' );
						if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
							$src = Plakette_Html::attr( $tag, 'data-src' );
						}
						$key = self::key( $src );
						if ( '' === $key || ! array_key_exists( $key, $map ) ) {
							return $tag;
						}
						return Plakette_Html::set_attr( $tag, 'alt', (string) $map[ $key ] );
					},
					$part
				);
				return null === $out ? $part : $out;
			}
		);
	}
}

add_action( 'plakette_boot', array( 'Plakette_Img_Alt', 'boot' ) );
