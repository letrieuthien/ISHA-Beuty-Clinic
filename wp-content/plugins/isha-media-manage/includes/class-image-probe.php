<?php
/**
 * Đọc đặc điểm hình ảnh cho bộ lọc: độ trong suốt và nhóm màu chủ đạo.
 *
 * - Độ trong suốt (cột alpha): 0 = không có kênh alpha, 1 = có kênh alpha nhưng mọi điểm ảnh đều đặc,
 *   2 = thật sự có vùng trong suốt. Kênh alpha đọc từ phần đầu file gốc (PNG color type 4/6 hoặc chunk tRNS,
 *   WebP cờ alpha trong VP8X/VP8L, GIF màu trong suốt); vùng trong suốt xác định bằng cách lấy mẫu điểm ảnh qua GD.
 * - Màu (cột colors): tối đa 3 nhóm màu chiếm từ 20% điểm ảnh, dạng ",be,trang,". Lấy mẫu trên bản thumbnail
 *   (150 px) cho nhẹ, thu về 32×32 rồi đếm theo HSL.
 *
 * Máy chủ không có GD thì hai cột để NULL (bộ lọc coi như "không rõ"). Chỉ đọc file nhỏ hơn MAX_BYTES.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Image_Probe {

	const ALPHA_NONE        = 0;
	const ALPHA_CHANNEL     = 1;
	const ALPHA_TRANSPARENT = 2;

	/**
	 * Không nạp file lớn hơn mức này vào GD (byte).
	 */
	const MAX_BYTES = 8388608;

	/**
	 * Cạnh của lưới lấy mẫu.
	 */
	const SAMPLE = 32;

	/**
	 * Tỉ lệ tối thiểu để một nhóm màu được ghi nhận.
	 */
	const MIN_SHARE = 0.2;

	/**
	 * Các nhóm màu (khoá lưu trong DB, không dấu, cố định).
	 *
	 * @return string[]
	 */
	public static function color_keys() {
		return array( 'den', 'trang', 'xam', 'be', 'nau', 'do', 'cam', 'vang', 'xanh-la', 'xanh-duong', 'tim', 'hong' );
	}

	/**
	 * Phân tích một ảnh.
	 *
	 * @param int    $id   ID attachment.
	 * @param string $file Đường dẫn file gốc đang phục vụ.
	 * @param string $ext  Đuôi file (chữ thường).
	 * @param array  $meta Metadata attachment.
	 * @return array{alpha:int|null,colors:string|null}
	 */
	public static function analyze( $id, $file, $ext, array $meta ) {
		$out = array(
			'alpha'  => null,
			'colors' => null,
		);
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp' ), true ) || '' === $file || ! is_readable( $file ) ) {
			return $out;
		}

		$channel = self::has_alpha_channel( $file, $ext );
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			$out['alpha'] = $channel ? null : self::ALPHA_NONE;
			return $out;
		}

		$sample_file = self::sample_file( $file, $meta );
		$image       = self::load( $sample_file );
		if ( ! $image && $sample_file !== $file ) {
			$image = self::load( $file );
		}
		if ( ! $image ) {
			$out['alpha'] = $channel ? null : self::ALPHA_NONE;
			return $out;
		}

		$stats = self::sample( $image, $channel );
		imagedestroy( $image );

		if ( ! $channel ) {
			$out['alpha'] = self::ALPHA_NONE;
		} else {
			$out['alpha'] = $stats['transparent'] ? self::ALPHA_TRANSPARENT : self::ALPHA_CHANNEL;
		}
		$out['colors'] = $stats['colors'];

		/**
		 * Cho phép chỉnh kết quả phân tích ảnh.
		 *
		 * @param array  $out  alpha, colors.
		 * @param int    $id   ID attachment.
		 * @param string $file Đường dẫn file.
		 */
		return (array) apply_filters( 'isha_imm_image_probe', $out, $id, $file );
	}

	/**
	 * File dùng để lấy mẫu: bản thumbnail cùng thư mục nếu có (nhỏ, nạp nhanh), không thì file gốc.
	 *
	 * @param string $file File gốc.
	 * @param array  $meta Metadata.
	 * @return string
	 */
	private static function sample_file( $file, array $meta ) {
		foreach ( array( 'thumbnail', 'medium' ) as $size ) {
			if ( ! empty( $meta['sizes'][ $size ]['file'] ) && is_string( $meta['sizes'][ $size ]['file'] ) ) {
				$candidate = trailingslashit( dirname( $file ) ) . wp_basename( $meta['sizes'][ $size ]['file'] );
				if ( is_readable( $candidate ) ) {
					return $candidate;
				}
			}
		}
		return $file;
	}

	/**
	 * Nạp ảnh vào GD (bỏ qua file quá lớn).
	 *
	 * @param string $file Đường dẫn.
	 * @return resource|GdImage|false
	 */
	private static function load( $file ) {
		$size = (int) @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $size <= 0 || $size > self::MAX_BYTES ) {
			return false;
		}
		$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $data ) || '' === $data ) {
			return false;
		}
		return @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * File có kênh alpha không (đọc phần đầu file, không giải mã ảnh).
	 *
	 * @param string $file Đường dẫn.
	 * @param string $ext  Đuôi.
	 * @return bool
	 */
	public static function has_alpha_channel( $file, $ext ) {
		$head = (string) file_get_contents( $file, false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( 'png' === $ext ) {
			if ( strlen( $head ) < 26 || "\x89PNG" !== substr( $head, 0, 4 ) ) {
				return false;
			}
			$color_type = ord( $head[25] );
			if ( 4 === $color_type || 6 === $color_type ) {
				return true;
			}
			// Bảng màu hoặc ảnh xám/RGB có chunk tRNS (một màu trong suốt) nằm trước IDAT.
			$idat = strpos( $head, 'IDAT' );
			$trns = strpos( $head, 'tRNS' );
			return false !== $trns && ( false === $idat || $trns < $idat );
		}
		if ( 'webp' === $ext ) {
			if ( strlen( $head ) < 30 || 'RIFF' !== substr( $head, 0, 4 ) || 'WEBP' !== substr( $head, 8, 4 ) ) {
				return false;
			}
			$chunk = substr( $head, 12, 4 );
			if ( 'VP8X' === $chunk ) {
				return (bool) ( ord( $head[20] ) & 0x10 );
			}
			if ( 'VP8L' === $chunk && strlen( $head ) >= 25 ) {
				// Bit thứ 28 của trường 32 bit sau chữ ký 0x2f: alpha_is_used.
				$bits = unpack( 'V', substr( $head, 21, 4 ) );
				return is_array( $bits ) && (bool) ( ( $bits[1] >> 28 ) & 1 );
			}
			return false;
		}
		if ( 'gif' === $ext ) {
			// Graphic Control Extension (21 F9 04) với cờ "transparent color" (bit 0).
			$pos = strpos( $head, "\x21\xF9\x04" );
			return false !== $pos && strlen( $head ) > $pos + 3 && (bool) ( ord( $head[ $pos + 3 ] ) & 1 );
		}
		return false;
	}

	/**
	 * Thu ảnh về lưới SAMPLE×SAMPLE, đếm điểm trong suốt và nhóm màu.
	 *
	 * @param resource|GdImage $image   Ảnh GD.
	 * @param bool             $channel Ảnh có kênh alpha.
	 * @return array{transparent:bool,colors:string|null}
	 */
	private static function sample( $image, $channel ) {
		$w = imagesx( $image );
		$h = imagesy( $image );
		if ( $w <= 0 || $h <= 0 ) {
			return array(
				'transparent' => false,
				'colors'      => null,
			);
		}

		if ( ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
		}
		$n     = self::SAMPLE;
		$small = imagecreatetruecolor( $n, $n );
		imagealphablending( $small, false );
		imagesavealpha( $small, true );
		$clear = imagecolorallocatealpha( $small, 0, 0, 0, 127 );
		imagefill( $small, 0, 0, $clear );
		imagecopyresampled( $small, $image, 0, 0, 0, 0, $n, $n, $w, $h );

		$counts      = array();
		$solid       = 0;
		$transparent = 0;
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				$rgba  = imagecolorat( $small, $x, $y );
				$alpha = ( $rgba >> 24 ) & 0x7F; // 0 = đặc, 127 = trong suốt hẳn.
				if ( $channel && $alpha > 8 ) {
					++$transparent;
				}
				if ( $alpha > 96 ) {
					continue; // Gần như trong suốt: không tính màu.
				}
				$bucket = self::bucket( ( $rgba >> 16 ) & 0xFF, ( $rgba >> 8 ) & 0xFF, $rgba & 0xFF );
				$counts[ $bucket ] = isset( $counts[ $bucket ] ) ? $counts[ $bucket ] + 1 : 1;
				++$solid;
			}
		}
		imagedestroy( $small );

		$colors = null;
		if ( $solid > 0 ) {
			arsort( $counts );
			$keep = array();
			foreach ( $counts as $bucket => $count ) {
				if ( $count / $solid < self::MIN_SHARE || count( $keep ) >= 3 ) {
					break;
				}
				$keep[] = $bucket;
			}
			if ( ! $keep ) {
				$keep[] = (string) key( $counts );
			}
			$colors = ',' . implode( ',', $keep ) . ',';
		}

		return array(
			// Trên 1% điểm mẫu có độ trong suốt: coi là ảnh có vùng trong suốt (loại bỏ viền khử răng cưa lẻ tẻ).
			'transparent' => $transparent > ( $n * $n ) * 0.01,
			'colors'      => $colors,
		);
	}

	/**
	 * Nhóm màu của một điểm ảnh theo HSL.
	 *
	 * @param int $r Đỏ.
	 * @param int $g Lục.
	 * @param int $b Lam.
	 * @return string
	 */
	public static function bucket( $r, $g, $b ) {
		$r   /= 255;
		$g   /= 255;
		$b   /= 255;
		$max  = max( $r, $g, $b );
		$min  = min( $r, $g, $b );
		$l    = ( $max + $min ) / 2;
		$d    = $max - $min;
		$s    = 0.0;
		$hue  = 0.0;
		if ( $d > 0 ) {
			$s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );
			if ( $max === $r ) {
				$hue = fmod( ( $g - $b ) / $d + 6, 6 );
			} elseif ( $max === $g ) {
				$hue = ( $b - $r ) / $d + 2;
			} else {
				$hue = ( $r - $g ) / $d + 4;
			}
			$hue *= 60;
		}

		if ( $l < 0.12 ) {
			return 'den';
		}
		if ( $l > 0.93 ) {
			return 'trang';
		}
		if ( $s < 0.12 || ( $s < 0.2 && ( $l < 0.25 || $l > 0.85 ) ) ) {
			return $l > 0.85 ? 'trang' : 'xam';
		}
		if ( $hue >= 15 && $hue < 50 ) {
			if ( $l < 0.42 ) {
				return 'nau';
			}
			// Cam rất nhạt hoặc ngả xám: be, kem (tông chủ đạo của ISHA).
			if ( $l >= 0.75 || ( $s < 0.55 && $l > 0.6 ) ) {
				return 'be';
			}
			return 'cam';
		}
		if ( $hue >= 50 && $hue < 70 ) {
			if ( $l < 0.35 ) {
				return 'nau';
			}
			return ( $l >= 0.78 || ( $s < 0.5 && $l > 0.6 ) ) ? 'be' : 'vang';
		}
		if ( $hue < 15 || $hue >= 345 ) {
			return $l < 0.3 ? 'nau' : ( $l > 0.75 ? 'hong' : 'do' );
		}
		if ( $hue < 165 ) {
			return 'xanh-la';
		}
		if ( $hue < 255 ) {
			return 'xanh-duong';
		}
		if ( $hue < 290 ) {
			return 'tim';
		}
		return 'hong';
	}
	/* --- pHash (giai đoạn 6) ------------------------------------------------------- */

	/**
	 * Số ô mỗi chiều của chữ ký màu (8×8 ô, mỗi ô 4×4 điểm của ảnh 32×32).
	 */
	const CSIG_GRID = 8;

	/**
	 * Chênh lệch tối đa (0–255) của một kênh màu trong một ô để hai ảnh vẫn được coi là cùng màu.
	 * Đo trên ảnh thật 10/12/2026: cùng ảnh nén lại JPEG 60, thu nhỏ 1/3, cắt viền 40 px lệch tối đa 4;
	 * hai mặt sau thẻ chỉ khác màu chữ (vàng/đen) lệch 19; logo trắng/đen lệch hơn 170.
	 */
	const CSIG_MAX_DIFF = 10;

	/**
	 * pHash 64 bit của một ảnh: thu về 32×32 xám, DCT 2 chiều, lấy khối 8×8 tần số thấp, so từng hệ số với trung vị.
	 * Tính trên bản medium_large (768 px) hoặc size gần nhất WordPress đã tạo sẵn để không phải giải nén ảnh gốc lớn.
	 * Hai ảnh là "giống về hình" khi khoảng cách Hamming giữa hai hash ≤ 7 bit.
	 *
	 * @param string $file File gốc đang phục vụ.
	 * @param string $ext  Đuôi file.
	 * @param array  $meta Metadata.
	 * @return int|null Hash (số nguyên có dấu 64 bit của PHP), null nếu không tính được.
	 */
	public static function phash( $file, $ext, array $meta ) {
		$print = self::fingerprint( $file, $ext, $meta );
		return $print['phash'];
	}

	/**
	 * Dấu vân tay của ảnh: pHash (hình dạng trên ảnh xám) và chữ ký màu.
	 * pHash bỏ qua màu và độ sáng trung bình, nên hai thiết kế chỉ khác màu chữ, màu nền hay bản đảo màu (logo trắng/đen)
	 * vẫn ra hash gần nhau. Chữ ký màu là trung bình RGB của 8×8 ô (192 byte, lưu dạng hex) để loại các cặp đó.
	 *
	 * @param string $file File gốc đang phục vụ.
	 * @param string $ext  Đuôi file.
	 * @param array  $meta Metadata.
	 * @return array{phash:int|null,csig:string}
	 */
	public static function fingerprint( $file, $ext, array $meta ) {
		$none = array(
			'phash' => null,
			'csig'  => '',
		);
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp' ), true ) || ! function_exists( 'imagecreatefromstring' ) || '' === $file ) {
			return $none;
		}
		$source = $file;
		foreach ( array( 'medium_large', 'large', 'medium' ) as $size ) {
			if ( ! empty( $meta['sizes'][ $size ]['file'] ) && is_string( $meta['sizes'][ $size ]['file'] ) ) {
				$candidate = trailingslashit( dirname( $file ) ) . wp_basename( $meta['sizes'][ $size ]['file'] );
				if ( is_readable( $candidate ) ) {
					$source = $candidate;
					break;
				}
			}
		}
		$image = self::load( $source );
		if ( ! $image && $source !== $file ) {
			$image = self::load( $file );
		}
		if ( ! $image ) {
			return $none;
		}
		$n     = 32;
		$small = imagecreatetruecolor( $n, $n );
		// Nền trắng cho ảnh trong suốt để vùng trong suốt không thành đen.
		imagefill( $small, 0, 0, imagecolorallocate( $small, 255, 255, 255 ) );
		imagecopyresampled( $small, $image, 0, 0, 0, 0, $n, $n, imagesx( $image ), imagesy( $image ) );
		imagedestroy( $image );

		$gray  = array();
		$grid  = self::CSIG_GRID;
		$cell  = intdiv( $n, $grid );
		$sums  = array_fill( 0, $grid * $grid * 3, 0 );
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				$rgb              = imagecolorat( $small, $x, $y );
				$r                = ( $rgb >> 16 ) & 0xFF;
				$g                = ( $rgb >> 8 ) & 0xFF;
				$b                = $rgb & 0xFF;
				$gray[ $y ][ $x ] = 0.299 * $r + 0.587 * $g + 0.114 * $b;
				$k                = ( intdiv( $y, $cell ) * $grid + intdiv( $x, $cell ) ) * 3;
				$sums[ $k ]      += $r;
				$sums[ $k + 1 ]  += $g;
				$sums[ $k + 2 ]  += $b;
			}
		}
		imagedestroy( $small );
		$csig = '';
		foreach ( $sums as $sum ) {
			$csig .= sprintf( '%02x', (int) round( $sum / ( $cell * $cell ) ) );
		}

		// DCT tách chiều, chỉ tính 8 tần số thấp mỗi chiều.
		static $cos = null;
		if ( null === $cos ) {
			$cos = array();
			for ( $u = 0; $u < 8; $u++ ) {
				for ( $x = 0; $x < $n; $x++ ) {
					$cos[ $u ][ $x ] = cos( ( 2 * $x + 1 ) * $u * M_PI / ( 2 * $n ) );
				}
			}
		}
		$rows = array();
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $u = 0; $u < 8; $u++ ) {
				$sum = 0.0;
				for ( $x = 0; $x < $n; $x++ ) {
					$sum += $gray[ $y ][ $x ] * $cos[ $u ][ $x ];
				}
				$rows[ $y ][ $u ] = $sum;
			}
		}
		$coeffs = array();
		for ( $v = 0; $v < 8; $v++ ) {
			for ( $u = 0; $u < 8; $u++ ) {
				$sum = 0.0;
				for ( $y = 0; $y < $n; $y++ ) {
					$sum += $rows[ $y ][ $u ] * $cos[ $v ][ $y ];
				}
				$coeffs[] = $sum;
			}
		}
		$ac = array_slice( $coeffs, 1 ); // Bỏ hệ số DC (độ sáng trung bình) khi tính trung vị.
		// Ảnh gần như một màu (nền trơn, ô màu): mọi hệ số ≈ 0 nên hash vô nghĩa và trùng nhau hàng loạt. Bỏ qua.
		if ( max( array_map( 'abs', $ac ) ) < 40 ) {
			return $none;
		}
		sort( $ac );
		$median = ( $ac[31] + $ac[30] ) / 2;
		$hash   = 0;
		foreach ( $coeffs as $i => $value ) {
			if ( $i > 0 && $value > $median ) {
				$hash |= ( 1 << $i );
			}
		}
		return array(
			'phash' => $hash,
			'csig'  => $csig,
		);
	}

	/**
	 * Hai chữ ký màu có coi là cùng màu không (mọi ô, mọi kênh lệch ≤ CSIG_MAX_DIFF).
	 * Thiếu chữ ký (file lập chỉ mục từ bản cũ) thì trả false để không gộp nhầm.
	 *
	 * @param string $a Chữ ký hex.
	 * @param string $b Chữ ký hex.
	 * @return bool
	 */
	public static function same_colors( $a, $b ) {
		$a = (string) $a;
		$b = (string) $b;
		if ( '' === $a || strlen( $a ) !== strlen( $b ) || ! preg_match( '/^[0-9a-f]+$/', $a . $b ) ) {
			return false;
		}
		$va = unpack( 'C*', (string) hex2bin( $a ) );
		$vb = unpack( 'C*', (string) hex2bin( $b ) );
		foreach ( $va as $k => $value ) {
			if ( abs( $value - $vb[ $k ] ) > self::CSIG_MAX_DIFF ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tách hash thành 8 băng 8 bit (b0 là byte thấp nhất).
	 *
	 * @param int $hash Hash.
	 * @return int[]
	 */
	public static function bands( $hash ) {
		$out = array();
		for ( $k = 0; $k < 8; $k++ ) {
			$out[] = ( $hash >> ( 8 * $k ) ) & 0xFF;
		}
		return $out;
	}
}
