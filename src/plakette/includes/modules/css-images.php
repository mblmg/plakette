<?php
/**
 * Background images from stylesheets for the check „Bilder sind nicht unnötig groß“ (speed_images).
 *
 * Finding addresses in CSS is easy; whether a browser loads them on this page and screen width is not (selectors without
 * a match, media queries, overridden rules, hidden elements). So the browser is asked: admin.js › measure() opens the
 * sample pages in a phone-wide frame and reports every image its own log lists as loaded by CSS. The stylesheets are
 * only read to notice when a measurement is out of date and, without a measurement, to give a hint – never a defect.
 */

defined( 'ABSPATH' ) || exit;

class Plakette_Css_Images {

	/** [ time, pages => permalink => [ images => [ url => found in the stylesheets then ], set => fingerprint ] ] */
	const OPTION = 'plakette_css_images';
	const RASTER = 'jpe?g|png|webp|avif';
	const MAX    = 60;

	/** Pages of the measurement: home page and the pages the audit samples. */
	public static function pages() {
		return array_values( array_unique( array_filter( array_merge( array( home_url( '/' ) ), array_map( 'get_permalink', Plakette_Context::sample_ids() ) ) ) ) );
	}

	/** Stores what the browser reported. Only pages of pages() and image addresses are taken. */
	public static function save( array $list ) {
		$known = self::pages();
		$pages = array();
		foreach ( array_slice( $list, 0, 10 ) as $p ) {
			$page = is_array( $p ) && is_string( $p['page'] ?? null ) ? $p['page'] : '';
			if ( ! in_array( $page, $known, true ) || ! is_array( $p['images'] ?? null ) ) {
				continue;
			}
			$res  = Plakette_Crawler::fetch( $page );
			$css  = self::stylesheet_images( $res['ok'] ? $res['body'] : '', $page );
			$imgs = array();
			foreach ( array_slice( $p['images'], 0, self::MAX ) as $url ) {
				$url = is_string( $url ) && strlen( $url ) < 1000 ? esc_url_raw( strtok( $url, '#' ), array( 'http', 'https' ) ) : '';
				// Plakette requests these addresses later: no internal ones (the own host is always allowed).
				if ( '' !== $url && ! preg_match( '/\.(svg|gif|woff2?|ttf|otf|eot|css|cur|ico)$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) && wp_http_validate_url( $url ) ) {
					$imgs[ $url ] = isset( $css[ self::key( $url ) ] );
				}
			}
			$pages[ $page ] = array(
				'images' => $imgs,
				'set'    => self::fingerprint( $css ),
			);
		}
		if ( $pages ) {
			update_option( self::OPTION, array( 'time' => time(), 'pages' => $pages ), false );
		}
	}

	/**
	 * Measured CSS images of the sampled pages, as rows like Plakette_Image_Delivery::images() – plus big images in
	 * stylesheets nobody has measured yet.
	 *
	 * @return array [ rows (analysed, with page), unmeasured file names ]
	 */
	public static function for_context( Plakette_Context $ctx, $max_bytes ) {
		$data = get_option( self::OPTION, array() );
		$rows = array();
		$todo = array();
		foreach ( $ctx->all_html() as $id => $html ) {
			$page   = $id ? (string) get_permalink( $id ) : home_url( '/' );
			$css    = self::stylesheet_images( $html, $page );
			$known  = $data['pages'][ $page ] ?? null;
			$loaded = array();
			foreach ( $known ? (array) $known['images'] : array() as $url => $was_in_css ) {
				// Gone from the stylesheets since: replaced. (Never found there – set by a script – stays until the next measurement.)
				if ( ! $was_in_css || isset( $css[ self::key( $url ) ] ) ) {
					$loaded[] = Plakette_Image_Delivery::css_row( $url );
				}
			}
			foreach ( Plakette_Image_Delivery::analyse_rows( $loaded ) as $row ) {
				$row['page'] = $page;
				$rows[]      = $row;
			}
			if ( $known && self::fingerprint( $css ) === $known['set'] ) {
				continue; // Measured in this state: what is not in the list is not loaded on a phone.
			}
			$seen = array_flip( array_map( array( __CLASS__, 'key' ), array_keys( (array) ( $known['images'] ?? array() ) ) ) );
			foreach ( $css as $key => $url ) {
				$path = Plakette_Performance::local_path( $url );
				if ( $path && ! isset( $seen[ $key ] ) && is_file( $path ) && filesize( $path ) > $max_bytes ) {
					$todo[ $key ] = rawurldecode( wp_basename( $path ) );
				}
			}
		}
		return array( $rows, array_values( array_unique( $todo ) ) );
	}

	/** Same file whatever the scheme, query or encoding. */
	private static function key( $url ) {
		return strtolower( rawurldecode( preg_replace( '#^https?:#i', '', (string) strtok( $url, '?#' ) ) ) );
	}

	private static function fingerprint( array $css ) {
		$keys = array_keys( $css );
		sort( $keys );
		return md5( implode( '|', $keys ) );
	}

	/** Raster images named in the <style> blocks and own stylesheets of a page (@import followed). @return array key => url */
	public static function stylesheet_images( $html, $page ) {
		$out  = array();
		$html = preg_replace( '#<!--.*?-->|<(script|noscript|template)\b.*?</\1>#is', '', (string) $html );
		if ( preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', (string) $html, $m ) ) {
			foreach ( $m[1] as $css ) {
				self::read( $css, $page, $out, 0 );
			}
		}
		if ( preg_match_all( '#<link\b[^>]*>#i', (string) $html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				$rel = strtolower( Plakette_Html::attr( $tag, 'rel' ) );
				if ( str_contains( $rel, 'stylesheet' ) || 'style' === strtolower( Plakette_Html::attr( $tag, 'as' ) ) ) {
					self::file( Plakette_Image_Delivery::absolute( Plakette_Html::attr( $tag, 'href' ), $page ), $out, 0 );
				}
			}
		}
		return $out;
	}

	private static function file( $url, array &$out, $depth ) {
		$path = '' !== $url ? Plakette_Performance::local_path( $url ) : null;
		if ( $path && $depth < 4 && preg_match( '/\.css$/i', $path ) && is_readable( $path ) && filesize( $path ) < 5 * MB_IN_BYTES ) {
			self::read( (string) file_get_contents( $path ), $url, $out, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	private static function read( $css, $base, array &$out, $depth ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		if ( preg_match_all( '#@import\s+(?:url\(\s*)?["\']?([^"\')\s;]+)#i', $css, $m ) ) {
			foreach ( $m[1] as $url ) {
				self::file( Plakette_Image_Delivery::absolute( $url, $base ), $out, $depth + 1 );
			}
		}
		if ( preg_match_all( '#url\(\s*(?:"([^"]+)"|\'([^\']+)\'|([^)"\'\s]+))#i', $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$url = Plakette_Image_Delivery::absolute( end( $x ), $base );
				if ( '' !== $url && preg_match( '/\.(' . self::RASTER . ')$/i', (string) strtok( $url, '?#' ) ) ) {
					$out[ self::key( $url ) ] = $url;
				}
			}
		}
	}
}
