<?php
/**
 * Does a converted or shrunk image still have the transparent parts of its source?
 *
 * Some servers write AVIF without transparency and report success (Imagick with an older ImageMagick/libheif): the
 * transparent background turns black or white. So every new file is judged by its own bytes, not by what the image
 * library says it supports.
 */

defined( 'ABSPATH' ) || exit;

class Plakette_Image_Alpha {

	/** Grid of the pixel comparison (GRID × GRID points). */
	const GRID = 48;

	/** Has the file an alpha channel (or a transparent palette colour)? Reads only the header. Unknown formats: false. */
	public static function has_channel( $file ) {
		$head = is_file( $file ) ? (string) file_get_contents( $file, false, null, 0, 65536 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( str_starts_with( $head, "\x89PNG" ) ) {
			// Colour type 4/6 = with alpha; otherwise the chunk tRNS (always before the image data).
			if ( strlen( $head ) > 25 && in_array( ord( $head[25] ), array( 4, 6 ), true ) ) {
				return true;
			}
			$data = strpos( $head, 'IDAT' );
			return str_contains( false === $data ? $head : substr( $head, 0, $data ), 'tRNS' );
		}
		if ( str_starts_with( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 ) && strlen( $head ) > 24 ) {
			return match ( substr( $head, 12, 4 ) ) {
				'VP8X'  => (bool) ( ord( $head[20] ) & 0x10 ),
				'VP8L'  => (bool) ( ord( $head[24] ) & 0x10 ),
				default => false,
			};
		}
		if ( 'ftyp' === substr( $head, 4, 4 ) ) {
			// AVIF/HEIF keep transparency in a second image, marked with this address (MPEG-B / HEVC).
			return str_contains( $head, 'auxiliary:alpha' ) || str_contains( $head, 'hevc:2015:auxid:1' );
		}
		return false;
	}

	/**
	 * Are the transparent parts of $source still there in $result?
	 *
	 * @param bool $pixels also compare the pixels (PNG and WebP) – for files that replace the original
	 */
	public static function kept( $source, $result, $pixels = false ) {
		if ( ! self::has_channel( $source ) ) {
			return true;
		}
		if ( self::has_channel( $result ) && ! $pixels ) {
			return true;
		}
		$before = self::grid( $source );
		if ( null === $before ) {
			return self::has_channel( $result ); // cannot look at the pixels: only trust a file with an alpha channel.
		}
		if ( min( $before ) > 0.999 ) {
			return true; // the channel exists, but nothing is transparent.
		}
		if ( ! self::has_channel( $result ) ) {
			return false;
		}
		$after = self::grid( $result );
		if ( null === $after ) {
			return true;
		}
		$diff = 0;
		foreach ( $before as $i => $a ) {
			$diff += abs( $a - $after[ $i ] );
		}
		return $diff / count( $before ) < 0.05;
	}

	/** Opacity (0 = transparent … 1 = opaque) averaged over GRID × GRID fields, or null when the file cannot be read. */
	private static function grid( $file ) {
		$grid = self::grid_imagick( $file );
		return null === $grid ? self::grid_gd( $file ) : $grid;
	}

	private static function grid_imagick( $file ) {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( 'Imagick', false ) ) {
			return null;
		}
		try {
			$im = new Imagick( $file );
			$im->setIteratorIndex( 0 );
			$im->scaleImage( self::GRID, self::GRID );
			$out = $im->exportImagePixels( 0, 0, self::GRID, self::GRID, 'A', Imagick::PIXEL_FLOAT );
			$im->clear();
			return count( $out ) === self::GRID * self::GRID ? $out : null;
		} catch ( Throwable $e ) {
			return null;
		}
	}

	private static function grid_gd( $file ) {
		$size = wp_getimagesize( $file );
		if ( ! $size || ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}
		wp_raise_memory_limit( 'image' );
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit > 0 && memory_get_usage( true ) + $size[0] * $size[1] * 5 + filesize( $file ) > $limit * 0.9 ) {
			return null;
		}
		$im = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore
		if ( ! $im ) {
			return null;
		}
		$w       = imagesx( $im );
		$h       = imagesy( $im );
		$palette = array();
		if ( ! imageistruecolor( $im ) ) {
			for ( $i = 0, $n = imagecolorstotal( $im ); $i < $n; $i++ ) {
				$palette[ $i ] = imagecolorsforindex( $im, $i )['alpha'];
			}
		}
		// Up to 8 × 8 points per field.
		$steps = 8;
		$out   = array();
		for ( $gy = 0; $gy < self::GRID; $gy++ ) {
			for ( $gx = 0; $gx < self::GRID; $gx++ ) {
				$sum = 0;
				for ( $sy = 0; $sy < $steps; $sy++ ) {
					$y = (int) ( ( $gy + ( $sy + 0.5 ) / $steps ) * $h / self::GRID );
					for ( $sx = 0; $sx < $steps; $sx++ ) {
						$c    = imagecolorat( $im, (int) ( ( $gx + ( $sx + 0.5 ) / $steps ) * $w / self::GRID ), $y );
						$sum += $palette ? ( $palette[ $c ] ?? 0 ) : ( $c >> 24 ) & 0x7F;
					}
				}
				$out[] = 1 - $sum / ( $steps * $steps * 127 );
			}
		}
		return $out;
	}
}
