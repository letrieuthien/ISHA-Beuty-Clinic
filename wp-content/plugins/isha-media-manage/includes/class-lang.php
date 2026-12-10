<?php
/**
 * Ảnh riêng theo ngôn ngữ (bảng isha_imm_lang): ghép một ảnh gốc (bản VI) với một ảnh khác làm bản EN.
 *
 * - Công tắc "Ảnh riêng cho từng ngôn ngữ" ở màn hình Kiểm tra môi trường, mặc định tắt, chỉ Administrator đổi.
 *   Tắt không xoá các cặp đã ghép; bật lại là dùng tiếp.
 * - Khi bật và khách đang xem bản EN (ngôn ngữ hiện tại của TranslatePress khác ngôn ngữ gốc và bắt đầu bằng "en"),
 *   plugin đổi ảnh qua các filter wp_get_attachment_image_src, wp_get_attachment_url,
 *   wp_get_attachment_image_attributes (srcset, sizes) và wp_content_img_tag (ảnh trong nội dung bài).
 *   Ảnh chưa có bản EN thì vẫn hiện ảnh VI, không để trống.
 * - Ảnh bản EN được ghi vào bảng sử dụng (object_type "lang") nên được tính là đang dùng, không rơi vào đề xuất dọn rác.
 * - Chỉ áp dụng cho ảnh in ra qua hàm WordPress; URL ảnh viết thẳng trong theme không đổi được.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Lang {

	const LANG = 'en';

	/**
	 * Cặp ảnh nạp một lần mỗi request: gốc => bản EN.
	 *
	 * @var array<int,int>|null
	 */
	private static $map = null;

	/**
	 * Đang gọi hàm WordPress cho ảnh EN (chặn đệ quy).
	 *
	 * @var bool
	 */
	private static $swapping = false;

	public static function init() {
		add_action( 'delete_attachment', array( __CLASS__, 'forget' ) );
		if ( self::enabled() && ! is_admin() ) {
			add_filter( 'wp_get_attachment_image_src', array( __CLASS__, 'swap_src' ), 10, 4 );
			add_filter( 'wp_get_attachment_url', array( __CLASS__, 'swap_url' ), 10, 2 );
			add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'swap_attributes' ), 10, 3 );
			add_filter( 'wp_content_img_tag', array( __CLASS__, 'swap_content_img' ), 10, 3 );
		}
	}

	/**
	 * Công tắc đang bật không.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) ISHA_IMM_Settings::get( 'lang_images' );
	}

	/**
	 * Khách đang xem bản tiếng Anh (theo TranslatePress).
	 *
	 * @return bool
	 */
	public static function viewing_en() {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- biến toàn cục của TranslatePress.
		$current  = is_string( $TRP_LANGUAGE ) ? $TRP_LANGUAGE : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$settings = get_option( 'trp_settings', array() );
		$default  = is_array( $settings ) && ! empty( $settings['default-language'] ) ? (string) $settings['default-language'] : '';
		$active   = '' !== $current && $current !== $default && 0 === stripos( $current, 'en' );
		/**
		 * Có đổi sang ảnh bản EN ở request này không.
		 *
		 * @param bool   $active  Mặc định theo TranslatePress.
		 * @param string $current Ngôn ngữ hiện tại.
		 */
		return (bool) apply_filters( 'isha_imm_lang_active', $active, $current );
	}

	/* --- Dữ liệu ----------------------------------------------------------------- */

	/**
	 * Mọi cặp (gốc => bản EN).
	 *
	 * @return array<int,int>
	 */
	public static function map() {
		if ( null === self::$map ) {
			global $wpdb;
			$table     = ISHA_IMM_Installer::table( 'lang' );
			self::$map = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, variant_id FROM {$table} WHERE lang = %s", self::LANG ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::$map[ (int) $row->attachment_id ] = (int) $row->variant_id;
			}
		}
		return self::$map;
	}

	/**
	 * Bản EN của một ảnh (0 nếu chưa ghép).
	 *
	 * @param int $id ID.
	 * @return int
	 */
	public static function variant( $id ) {
		$map = self::map();
		return isset( $map[ (int) $id ] ) ? $map[ (int) $id ] : 0;
	}

	/**
	 * Các ảnh gốc dùng ảnh này làm bản EN.
	 *
	 * @param int $id ID.
	 * @return int[]
	 */
	public static function bases_of( $id ) {
		return array_map( 'intval', array_keys( self::map(), (int) $id, true ) );
	}

	/**
	 * Thông tin ghép cặp cho inspector.
	 *
	 * @param int $id ID.
	 * @return array
	 */
	public static function info( $id ) {
		$brief = static function ( $aid ) {
			if ( ! $aid || 'attachment' !== get_post_type( $aid ) ) {
				return null;
			}
			$src = wp_get_attachment_image_src( $aid, 'medium' );
			return array(
				'id'    => (int) $aid,
				'title' => get_the_title( $aid ),
				'thumb' => $src ? (string) $src[0] : '',
			);
		};
		$bases = array();
		foreach ( self::bases_of( $id ) as $base ) {
			$item = $brief( $base );
			if ( $item ) {
				$bases[] = $item;
			}
		}
		return array(
			'enabled' => self::enabled(),
			'variant' => $brief( self::variant( $id ) ),
			'bases'   => $bases,
		);
	}

	/**
	 * Ghép bản EN cho một ảnh.
	 *
	 * @param int $base    Ảnh gốc.
	 * @param int $variant Ảnh EN.
	 * @return true|WP_Error
	 */
	public static function pair( $base, $variant ) {
		global $wpdb;
		$base    = (int) $base;
		$variant = (int) $variant;
		if ( $base === $variant ) {
			return self::error( __( 'Không ghép một ảnh với chính nó.', 'isha-media-manage' ) );
		}
		foreach ( array( $base, $variant ) as $aid ) {
			if ( ! wp_attachment_is_image( $aid ) ) {
				return self::error( __( 'Chỉ ghép được hai file ảnh.', 'isha-media-manage' ) );
			}
		}
		if ( self::bases_of( $base ) ) {
			return self::error( __( 'Ảnh này đang là bản EN của ảnh khác nên không có bản EN riêng.', 'isha-media-manage' ) );
		}
		if ( self::variant( $variant ) ) {
			return self::error( __( 'Ảnh được chọn đã có bản EN riêng nên không làm bản EN cho ảnh khác được.', 'isha-media-manage' ) );
		}
		$old = self::variant( $base );
		$wpdb->replace(
			ISHA_IMM_Installer::table( 'lang' ),
			array(
				'attachment_id' => $base,
				'lang'          => self::LANG,
				'variant_id'    => $variant,
				'created_by'    => get_current_user_id(),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%d', '%s' )
		);
		self::$map = null;
		self::sync_usage( $base, array( $old, $variant ) );
		return true;
	}

	/**
	 * Bỏ ghép.
	 *
	 * @param int $base Ảnh gốc.
	 */
	public static function unpair( $base ) {
		global $wpdb;
		$old = self::variant( $base );
		$wpdb->delete(
			ISHA_IMM_Installer::table( 'lang' ),
			array(
				'attachment_id' => (int) $base,
				'lang'          => self::LANG,
			),
			array( '%d', '%s' )
		);
		self::$map = null;
		self::sync_usage( (int) $base, array( $old ) );
	}

	/**
	 * Attachment bị xoá vĩnh viễn: bỏ mọi cặp liên quan.
	 *
	 * @param int $id ID.
	 */
	public static function forget( $id ) {
		global $wpdb;
		$id      = (int) $id;
		$table   = ISHA_IMM_Installer::table( 'lang' );
		$bases   = self::bases_of( $id );
		$variant = self::variant( $id );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE attachment_id = %d OR variant_id = %d", $id, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::$map = null;
		foreach ( $bases as $base ) {
			self::sync_usage( $base, array( $id ) );
		}
		if ( $variant ) {
			self::sync_usage( $id, array( $variant ) );
		}
	}

	/**
	 * Ghi lại dòng sử dụng "là bản EN của …" cho một ảnh gốc rồi đếm lại.
	 *
	 * @param int   $base     Ảnh gốc.
	 * @param int[] $affected Ảnh cần đếm lại.
	 */
	private static function sync_usage( $base, array $affected ) {
		global $wpdb;
		$usage = ISHA_IMM_Installer::table( 'usage' );
		$wpdb->delete(
			$usage,
			array(
				'object_type' => 'lang',
				'object_id'   => $base,
			),
			array( '%s', '%d' )
		);
		$variant = self::variant( $base );
		if ( $variant ) {
			$wpdb->insert(
				$usage,
				array(
					'attachment_id' => $variant,
					'object_type'   => 'lang',
					'object_id'     => $base,
					'object_sub'    => self::LANG,
					'object_key'    => '',
					'context'       => 'lang:' . self::LANG,
					'found_at'      => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
			);
			$affected[] = $variant;
		}
		ISHA_IMM_Usage::recount( array_merge( $affected, array( $base ) ) );
	}

	/**
	 * Tiến độ ghép: số ảnh đang dùng (không tính ảnh là bản EN) và số đã có bản EN.
	 *
	 * @return array{used:int,paired:int}
	 */
	public static function stats() {
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$lang  = ISHA_IMM_Installer::table( 'lang' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$used   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index} WHERE mime_group = 'image' AND trashed_at IS NULL AND usage_count > 0 AND attachment_id NOT IN (SELECT variant_id FROM {$lang})" );
		$paired = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index} i JOIN {$lang} l ON l.attachment_id = i.attachment_id WHERE i.mime_group = 'image' AND i.trashed_at IS NULL AND i.usage_count > 0" );
		// phpcs:enable
		return array(
			'used'   => $used,
			'paired' => $paired,
		);
	}

	/* --- Đổi ảnh ở frontend ---------------------------------------------------------- */

	/**
	 * Bản EN cần dùng cho request này (0 nếu không đổi).
	 *
	 * @param int $id ID.
	 * @return int
	 */
	private static function target( $id ) {
		if ( self::$swapping || ! $id ) {
			return 0;
		}
		$variant = self::variant( (int) $id );
		return ( $variant && self::viewing_en() ) ? $variant : 0;
	}

	public static function swap_src( $image, $id, $size, $icon ) {
		$variant = self::target( $id );
		if ( ! $variant ) {
			return $image;
		}
		self::$swapping = true;
		$swapped        = wp_get_attachment_image_src( $variant, $size, $icon );
		self::$swapping = false;
		return $swapped ? $swapped : $image;
	}

	public static function swap_url( $url, $id ) {
		$variant = self::target( $id );
		if ( ! $variant ) {
			return $url;
		}
		self::$swapping = true;
		$swapped        = wp_get_attachment_url( $variant );
		self::$swapping = false;
		return $swapped ? $swapped : $url;
	}

	/**
	 * wp_get_attachment_image(): src đã đổi qua swap_src; tính lại srcset/sizes theo ảnh EN.
	 *
	 * @param array        $attr       Thuộc tính.
	 * @param WP_Post      $attachment Attachment.
	 * @param string|int[] $size       Size.
	 * @return array
	 */
	public static function swap_attributes( $attr, $attachment, $size ) {
		$variant = self::target( $attachment ? (int) $attachment->ID : 0 );
		if ( ! $variant ) {
			return $attr;
		}
		self::$swapping = true;
		$srcset         = wp_get_attachment_image_srcset( $variant, $size );
		$sizes          = wp_get_attachment_image_sizes( $variant, $size );
		self::$swapping = false;
		if ( $srcset ) {
			$attr['srcset'] = $srcset;
			if ( $sizes && empty( $attr['sizes'] ) ) {
				$attr['sizes'] = $sizes;
			}
		} else {
			unset( $attr['srcset'], $attr['sizes'] );
		}
		return $attr;
	}

	/**
	 * Ảnh chèn trong nội dung bài (class wp-image-ID): đổi src, srcset, width/height sang ảnh EN cùng size.
	 *
	 * @param string $html    Thẻ img.
	 * @param string $context Ngữ cảnh.
	 * @param int    $id      ID attachment.
	 * @return string
	 */
	public static function swap_content_img( $html, $context, $id ) {
		$variant = self::target( (int) $id );
		if ( ! $variant ) {
			return $html;
		}
		$size = preg_match( '/\bsize-([a-z0-9_-]+)/i', $html, $m ) ? $m[1] : 'full';
		self::$swapping = true;
		$src            = wp_get_attachment_image_src( $variant, $size );
		$srcset         = $src ? wp_get_attachment_image_srcset( $variant, $size ) : '';
		self::$swapping = false;
		if ( ! $src ) {
			return $html;
		}
		$html = preg_replace( '/\ssrc="[^"]*"/', ' src="' . esc_url( $src[0] ) . '"', $html, 1 );
		$html = preg_replace( '/\ssrcset="[^"]*"/', $srcset ? ' srcset="' . esc_attr( $srcset ) . '"' : '', $html, 1 );
		if ( ! $srcset ) {
			$html = preg_replace( '/\ssizes="[^"]*"/', '', $html, 1 );
		}
		if ( $src[1] && $src[2] ) {
			$html = preg_replace( '/\swidth="\d+"/', ' width="' . (int) $src[1] . '"', $html, 1 );
			$html = preg_replace( '/\sheight="\d+"/', ' height="' . (int) $src[2] . '"', $html, 1 );
		}
		return $html;
	}

	/**
	 * @param string $message Thông báo.
	 * @return WP_Error
	 */
	private static function error( $message ) {
		return new WP_Error( 'isha_imm_lang', $message, array( 'status' => 400 ) );
	}
}
