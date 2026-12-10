<?php
/**
 * Theo dõi media đang được dùng ở đâu (bảng isha_imm_usage, cột usage_count của bảng chỉ mục).
 *
 * Sáu nguồn, đọc chung một cách cho mọi kiểu nội dung nên không phụ thuộc plugin cụ thể:
 *  1. Ảnh đại diện (_thumbnail_id).
 *  2. Nội dung bài: class wp-image-{id}, thuộc tính id/ids/mediaId của block Gutenberg, [gallery ids], và mọi URL trong
 *     thư mục uploads (tra ngược qua bảng isha_imm_files, gồm cả URL các size thu nhỏ).
 *  3. ACF: field kiểu image/file/gallery (kể cả trong repeater, flexible content).
 *  4. isha-core và meta khác: post meta, term meta dạng số, mảng lồng nhau, chuỗi ID "12,34", JSON. Chỉ nhận số nằm dưới khoá
 *     mang nghĩa media (image, video, gallery, before, after, poster, logo, ảnh…) và phải là ID của một attachment thật.
 *  5. Cài đặt site: logo, site icon, theme mods, widget, cài đặt ISHA Clinic.
 *  6. TranslatePress: URL ảnh đã được "dịch" sang ảnh khác trong bảng từ điển.
 *
 * Cập nhật: quét toàn bộ qua hàng đợi (lần đầu và mỗi đêm), quét tăng dần khi lưu bài, term, option (chạy lúc kết thúc request).
 * Không bộ quét nào thấy được ảnh viết cứng trong file theme, email, mạng xã hội: vì vậy "chưa dùng" chỉ là "không tìm thấy
 * tham chiếu", và xoá luôn đi qua thùng rác 30 ngày.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Usage {

	const SCANNED_OPTION = 'isha_imm_usage_scanned_at';
	const BATCH          = 40;

	/**
	 * Từ khoá trong tên khoá meta/option cho thấy giá trị là media.
	 */
	const MEDIA_TOKENS = array( 'image', 'images', 'img', 'photo', 'photos', 'picture', 'pictures', 'video', 'videos', 'audio', 'gallery', 'galleries', 'poster', 'before', 'after', 'portrait', 'banner', 'logo', 'icon', 'thumb', 'thumbnail', 'background', 'bg', 'cover', 'media', 'mediaid', 'file', 'files', 'avatar', 'attachment', 'slide', 'slides', 'still', 'anh', 'hinh' );

	/**
	 * Khoá meta không bao giờ chứa media (bỏ qua cho nhanh).
	 */
	const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_page_template', '_wp_trash_meta_status', '_wp_trash_meta_time', '_encloseme', '_pingme', '_elementor_css', '_elementor_version', '_elementor_pro_version', '_elementor_edit_mode', '_elementor_template_type' );

	/**
	 * Đối tượng cần quét lại khi kết thúc request.
	 *
	 * @var array
	 */
	private static $dirty = array(
		'post' => array(),
		'term' => array(),
		'site' => false,
	);

	/**
	 * Tên field media của ACF (nạp một lần mỗi request).
	 *
	 * @var string[]|null
	 */
	private static $acf_fields = null;

	public static function init() {
		add_filter( 'isha_imm_job_handlers', array( __CLASS__, 'register_job' ) );
		add_action( ISHA_IMM_Jobs::DAILY_HOOK, array( __CLASS__, 'daily' ) );

		add_action( 'save_post', array( __CLASS__, 'mark_post' ), 999 );
		add_action( 'deleted_post', array( __CLASS__, 'forget_post' ) );
		add_action( 'added_post_meta', array( __CLASS__, 'on_post_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_post_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_post_meta' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );

		add_action( 'created_term', array( __CLASS__, 'mark_term' ) );
		add_action( 'edited_term', array( __CLASS__, 'mark_term' ) );
		add_action( 'delete_term', array( __CLASS__, 'forget_term' ) );
		add_action( 'added_term_meta', array( __CLASS__, 'on_term_meta' ), 10, 2 );
		add_action( 'updated_term_meta', array( __CLASS__, 'on_term_meta' ), 10, 2 );
		add_action( 'deleted_term_meta', array( __CLASS__, 'on_term_meta' ), 10, 2 );

		add_action( 'updated_option', array( __CLASS__, 'on_option' ) );
		add_action( 'added_option', array( __CLASS__, 'on_option' ) );

		add_action( 'delete_attachment', array( __CLASS__, 'forget_attachment' ) );
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Đã quét toàn bộ lần nào chưa (Unix time, 0 = chưa).
	 *
	 * @return int
	 */
	public static function scanned_at() {
		return (int) get_option( self::SCANNED_OPTION, 0 );
	}

	/* --- Hook: đánh dấu cần quét lại --------------------------------------- */

	public static function mark_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 && 'attachment' !== get_post_type( $post_id ) && ! wp_is_post_revision( $post_id ) ) {
			self::$dirty['post'][ $post_id ] = true;
		}
	}

	public static function on_post_meta( $meta_ids, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::SKIP_META, true ) ) {
			return;
		}
		self::mark_post( $object_id );
	}

	public static function on_status( $new, $old, $post ) {
		if ( $new !== $old && $post instanceof WP_Post ) {
			self::mark_post( $post->ID );
		}
	}

	public static function mark_term( $term_id ) {
		if ( (int) $term_id > 0 ) {
			self::$dirty['term'][ (int) $term_id ] = true;
		}
	}

	public static function on_term_meta( $meta_ids, $object_id ) {
		self::mark_term( $object_id );
	}

	public static function on_option( $option ) {
		if ( self::is_site_option( (string) $option ) ) {
			self::$dirty['site'] = true;
		}
	}

	/**
	 * Quét lại các đối tượng đã đánh dấu (cuối request).
	 */
	public static function flush() {
		$dirty       = self::$dirty;
		self::$dirty = array(
			'post' => array(),
			'term' => array(),
			'site' => false,
		);
		if ( ! $dirty['post'] && ! $dirty['term'] && ! $dirty['site'] ) {
			return;
		}
		$affected = array();
		foreach ( array_keys( $dirty['post'] ) as $post_id ) {
			$affected = array_merge( $affected, self::scan_post( (int) $post_id ) );
		}
		foreach ( array_keys( $dirty['term'] ) as $term_id ) {
			$term = get_term( (int) $term_id );
			if ( $term && ! is_wp_error( $term ) ) {
				$affected = array_merge( $affected, self::scan_term( (int) $term->term_id, (string) $term->taxonomy, (string) $term->description ) );
			}
		}
		if ( $dirty['site'] ) {
			$affected = array_merge( $affected, self::scan_site() );
		}
		self::recount( $affected );
	}

	public static function forget_post( $post_id ) {
		self::recount( self::replace( 'post', (int) $post_id, '', '', array() ) );
	}

	public static function forget_term( $term_id ) {
		self::recount( self::replace( 'term', (int) $term_id, '', '', array() ) );
	}

	public static function forget_attachment( $attachment_id ) {
		global $wpdb;
		$wpdb->delete( ISHA_IMM_Installer::table( 'usage' ), array( 'attachment_id' => (int) $attachment_id ), array( '%d' ) );
	}

	/* --- Việc nền ------------------------------------------------------------- */

	public static function register_job( $handlers ) {
		$handlers['usage_scan'] = array( __CLASS__, 'job_scan' );
		return $handlers;
	}

	/**
	 * Hằng đêm: đối soát toàn bộ (bắt cả thay đổi ghi thẳng vào DB, không qua hook).
	 */
	public static function daily() {
		ISHA_IMM_Jobs::enqueue( 'usage_scan' );
	}

	/**
	 * Một bước của việc quét toàn bộ. Các giai đoạn: posts → terms → site → final.
	 *
	 * @param object $job Dòng job.
	 * @return array
	 */
	public static function job_scan( $job ) {
		global $wpdb;
		$payload = ISHA_IMM_Jobs::payload( $job );
		$stage   = isset( $payload['stage'] ) ? (string) $payload['stage'] : 'posts';
		$cursor  = (int) $job->cursor_id;

		if ( 'posts' === $stage ) {
			$ids = array_map(
				'intval',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment','revision') AND post_status NOT IN ('auto-draft','trash','inherit') AND ID > %d ORDER BY ID ASC LIMIT %d",
						$cursor,
						self::BATCH
					)
				)
			);
			if ( ! $ids ) {
				return self::next_stage( 'terms' );
			}
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				self::scan_post( $id );
			}
			return array(
				'done'    => false,
				'cursor'  => (int) end( $ids ),
				'payload' => array( 'stage' => 'posts' ),
			);
		}

		if ( 'terms' === $stage ) {
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT t.term_id, tt.taxonomy, tt.description FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id > %d ORDER BY t.term_id ASC LIMIT %d",
					$cursor,
					self::BATCH
				)
			);
			if ( ! $rows ) {
				return self::next_stage( 'site' );
			}
			foreach ( $rows as $row ) {
				self::scan_term( (int) $row->term_id, (string) $row->taxonomy, (string) $row->description );
			}
			$last = end( $rows );
			return array(
				'done'    => false,
				'cursor'  => (int) $last->term_id,
				'payload' => array( 'stage' => 'terms' ),
			);
		}

		if ( 'site' === $stage ) {
			self::scan_site();
			return self::next_stage( 'final' );
		}

		// final: dọn dòng của đối tượng không còn, tính lại mọi usage_count, ghi thời điểm quét.
		self::cleanup();
		self::recount_all();
		update_option( self::SCANNED_OPTION, time(), false );
		return array(
			'done'   => true,
			'cursor' => 0,
		);
	}

	private static function next_stage( $stage ) {
		return array(
			'done'    => false,
			'cursor'  => 0,
			'payload' => array( 'stage' => $stage ),
		);
	}

	/* --- Quét từng đối tượng ---------------------------------------------- */

	/**
	 * Quét một bài (mọi post type trừ attachment). Bài đã xoá, nháp tự động, thùng rác: xoá dòng.
	 *
	 * @param int $post_id ID.
	 * @return int[] Attachment bị ảnh hưởng (cũ + mới).
	 */
	public static function scan_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || in_array( $post->post_type, array( 'attachment', 'revision' ), true ) || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return self::replace( 'post', $post_id, '', '', array() );
		}

		$found = array();
		self::scan_html( (string) $post->post_content, 'content', $found );
		self::scan_html( (string) $post->post_excerpt, 'content', $found );

		$meta = get_post_meta( $post_id );
		if ( is_array( $meta ) ) {
			foreach ( $meta as $key => $values ) {
				if ( in_array( $key, self::SKIP_META, true ) ) {
					continue;
				}
				$context = self::meta_context( (string) $key );
				foreach ( (array) $values as $value ) {
					self::walk( maybe_unserialize( $value ), (string) $key, $context, $found );
				}
			}
		}

		return self::replace( 'post', $post_id, (string) $post->post_type, '', self::resolve( $found ) );
	}

	/**
	 * Quét một term (term meta + mô tả).
	 *
	 * @param int    $term_id     ID.
	 * @param string $taxonomy    Taxonomy.
	 * @param string $description Mô tả.
	 * @return int[]
	 */
	public static function scan_term( $term_id, $taxonomy, $description ) {
		$found = array();
		self::scan_html( $description, 'term-description', $found );
		$meta = get_term_meta( $term_id );
		if ( is_array( $meta ) ) {
			foreach ( $meta as $key => $values ) {
				$context = self::meta_context( (string) $key );
				foreach ( (array) $values as $value ) {
					self::walk( maybe_unserialize( $value ), (string) $key, $context, $found );
				}
			}
		}
		return self::replace( 'term', $term_id, $taxonomy, '', self::resolve( $found ) );
	}

	/**
	 * Quét cài đặt site và TranslatePress (thay toàn bộ dòng option, trp).
	 *
	 * @return int[]
	 */
	public static function scan_site() {
		global $wpdb;
		$table    = ISHA_IMM_Installer::table( 'usage' );
		$affected = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT attachment_id FROM {$table} WHERE object_type IN ('option','trp')" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table} WHERE object_type IN ('option','trp')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Option.
		foreach ( self::site_options() as $option ) {
			$found = array();
			self::walk( get_option( $option ), $option, self::option_context( $option ), $found );
			$affected = array_merge( $affected, self::insert( 'option', 0, '', $option, self::resolve( $found ) ) );
		}

		// TranslatePress: URL ảnh trong cột bản dịch.
		$like   = $wpdb->esc_like( $wpdb->prefix . 'trp_dictionary_' ) . '%';
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		$needle = '%' . $wpdb->esc_like( self::uploads_marker() ) . '%';
		foreach ( $tables as $trp_table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', (string) $trp_table ) ) {
				continue;
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, translated FROM `{$trp_table}` WHERE translated LIKE %s LIMIT 5000", $needle ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$found = array();
				self::scan_html( (string) $row->translated, 'translatepress', $found );
				$affected = array_merge( $affected, self::insert( 'trp', (int) $row->id, (string) $trp_table, '', self::resolve( $found ) ) );
			}
		}
		return $affected;
	}

	/* --- Trích xuất ------------------------------------------------------------ */

	/**
	 * Tìm tham chiếu trong HTML/văn bản: wp-image-{id}, block Gutenberg, [gallery ids], URL uploads.
	 *
	 * @param string $html    Nội dung.
	 * @param string $context Ngữ cảnh ghi nhận.
	 * @param array  $found   Kết quả (tham chiếu): ['ids' => [id => ctx], 'paths' => [path => ctx]].
	 */
	private static function scan_html( $html, $context, array &$found ) {
		if ( '' === $html ) {
			return;
		}
		if ( preg_match_all( '/wp-image-(\d+)/', $html, $m ) ) {
			foreach ( $m[1] as $id ) {
				self::add_id( $found, (int) $id, $context );
			}
		}
		if ( preg_match_all( '/<!--\s+wp:([a-z0-9\/-]+)\s+(\{.*?\})\s+\/?-->/s', $html, $blocks, PREG_SET_ORDER ) ) {
			foreach ( $blocks as $block ) {
				$attrs = json_decode( $block[2], true );
				if ( is_array( $attrs ) ) {
					self::walk( $attrs, $block[1], $context, $found );
				}
			}
		}
		if ( preg_match_all( '/\[gallery[^\]]*\bids\s*=\s*["\']?([\d,\s]+)/i', $html, $m ) ) {
			foreach ( $m[1] as $list ) {
				foreach ( preg_split( '/[\s,]+/', $list ) as $id ) {
					self::add_id( $found, (int) $id, $context );
				}
			}
		}
		self::scan_paths( $html, $context, $found );
	}

	/**
	 * Tìm đường dẫn file trong thư mục uploads (kể cả JSON có "\/").
	 */
	private static function scan_paths( $text, $context, array &$found ) {
		$marker = self::uploads_marker();
		if ( false === stripos( $text, $marker ) && false === stripos( $text, str_replace( '/', '\\/', $marker ) ) ) {
			return;
		}
		$text    = str_replace( '\\/', '/', $text );
		$pattern = '#' . preg_quote( $marker, '#' ) . '/([^\s"\'<>()?\#]+?\.(?:jpe?g|png|gif|webp|avif|svg|bmp|ico|heic|tiff?|mp4|m4v|webm|ogv|mov|mp3|m4a|wav|ogg|pdf|docx?|xlsx?|pptx?|zip|rar|7z|csv|txt))#i';
		if ( preg_match_all( $pattern, $text, $m ) ) {
			foreach ( $m[1] as $path ) {
				$found['paths'][ rawurldecode( $path ) ] = $context;
			}
		}
	}

	/**
	 * Duyệt một giá trị (số, chuỗi, mảng, object, JSON, chuỗi serialize) tìm ID và URL media.
	 *
	 * @param mixed  $value   Giá trị.
	 * @param string $path    Đường khoá tới giá trị (vd "_isha_home_results/pairs/0/before").
	 * @param string $context Ngữ cảnh ghi nhận.
	 * @param array  $found   Kết quả.
	 * @param int    $depth   Độ sâu (chặn vòng lặp).
	 */
	private static function walk( $value, $path, $context, array &$found, $depth = 0 ) {
		if ( $depth > 12 ) {
			return;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $key => $child ) {
				self::walk( $child, $path . '/' . $key, $context, $found, $depth + 1 );
			}
			return;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			if ( self::is_media_path( $path ) ) {
				self::add_id( $found, (int) $value, $context );
			}
			return;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return;
		}

		$trim = trim( $value );
		if ( self::is_media_path( $path ) ) {
			if ( ctype_digit( $trim ) ) {
				self::add_id( $found, (int) $trim, $context );
				return;
			}
			if ( preg_match( '/^\d+(\s*,\s*\d+)+$/', $trim ) ) {
				foreach ( preg_split( '/\s*,\s*/', $trim ) as $id ) {
					self::add_id( $found, (int) $id, $context );
				}
				return;
			}
		}
		// Chuỗi serialize hoặc JSON lồng bên trong (Elementor, plugin khác).
		if ( is_serialized( $trim ) ) {
			$inner = maybe_unserialize( $trim );
			if ( ! is_string( $inner ) ) {
				self::walk( $inner, $path, $context, $found, $depth + 1 );
				return;
			}
		}
		if ( strlen( $trim ) > 1 && ( '{' === $trim[0] || '[' === $trim[0] ) ) {
			$json = json_decode( $trim, true );
			if ( is_array( $json ) ) {
				self::walk( $json, $path, $context, $found, $depth + 1 );
				return;
			}
		}
		self::scan_html( $value, $context, $found );
	}

	/**
	 * Khoá có mang nghĩa media không (theo từ trong tên khoá hoặc là field media của ACF).
	 *
	 * @param string $path Đường khoá.
	 * @return bool
	 */
	public static function is_media_path( $path ) {
		$tokens = preg_split( '/[^a-z0-9]+/', strtolower( (string) $path ), -1, PREG_SPLIT_NO_EMPTY );
		if ( array_intersect( $tokens, self::MEDIA_TOKENS ) ) {
			return true;
		}
		$acf = self::acf_fields();
		if ( $acf ) {
			foreach ( explode( '/', (string) $path ) as $segment ) {
				$segment = ltrim( $segment, '_' );
				foreach ( $acf as $name ) {
					if ( $segment === $name || preg_match( '/(^|_\d+_)' . preg_quote( $name, '/' ) . '$/', $segment ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Tên các field ACF kiểu image/file/gallery.
	 *
	 * @return string[]
	 */
	private static function acf_fields() {
		global $wpdb;
		if ( null !== self::$acf_fields ) {
			return self::$acf_fields;
		}
		self::$acf_fields = array();
		$rows             = (array) $wpdb->get_results( "SELECT post_excerpt, post_content FROM {$wpdb->posts} WHERE post_type = 'acf-field' AND post_status = 'publish'" );
		foreach ( $rows as $row ) {
			$def = maybe_unserialize( $row->post_content );
			if ( is_array( $def ) && isset( $def['type'] ) && in_array( $def['type'], array( 'image', 'file', 'gallery' ), true ) && '' !== $row->post_excerpt ) {
				self::$acf_fields[] = (string) $row->post_excerpt;
			}
		}
		// Field khai báo bằng code (acf_add_local_field_group, vd ảnh thẻ mặt trước/mặt sau của Chính sách trong isha-core)
		// không có dòng acf-field trong DB. Lấy thêm từ bộ nhớ của ACF, kể cả field con trong repeater/group/flexible.
		if ( function_exists( 'acf_get_local_fields' ) ) {
			$stack = (array) acf_get_local_fields();
			while ( $stack ) {
				$field = array_pop( $stack );
				if ( ! is_array( $field ) ) {
					continue;
				}
				if ( isset( $field['type'], $field['name'] ) && '' !== $field['name'] && in_array( $field['type'], array( 'image', 'file', 'gallery' ), true ) ) {
					self::$acf_fields[] = (string) $field['name'];
				}
				if ( ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
					$stack = array_merge( $stack, $field['sub_fields'] );
				}
				if ( ! empty( $field['layouts'] ) && is_array( $field['layouts'] ) ) {
					foreach ( $field['layouts'] as $layout ) {
						if ( ! empty( $layout['sub_fields'] ) && is_array( $layout['sub_fields'] ) ) {
							$stack = array_merge( $stack, $layout['sub_fields'] );
						}
					}
				}
			}
		}
		self::$acf_fields = array_values( array_unique( self::$acf_fields ) );
		return self::$acf_fields;
	}

	/**
	 * Ngữ cảnh hiển thị theo khoá meta.
	 *
	 * @param string $key Khoá meta.
	 * @return string
	 */
	private static function meta_context( $key ) {
		if ( '_thumbnail_id' === $key ) {
			return 'featured';
		}
		if ( 0 === strpos( $key, '_elementor' ) ) {
			return 'elementor';
		}
		if ( in_array( ltrim( $key, '_' ), self::acf_fields(), true ) ) {
			return 'acf:' . ltrim( $key, '_' );
		}
		if ( 0 === strpos( $key, '_isha_' ) || 0 === strpos( $key, 'isha_' ) ) {
			return 'isha:' . $key;
		}
		return 'meta:' . $key;
	}

	/**
	 * Ngữ cảnh theo tên option.
	 */
	private static function option_context( $option ) {
		if ( 'site_icon' === $option ) {
			return 'site_icon';
		}
		if ( 0 === strpos( $option, 'theme_mods_' ) ) {
			return 'theme_mods';
		}
		if ( 0 === strpos( $option, 'widget_' ) ) {
			return 'widget';
		}
		return 'option:' . $option;
	}

	/**
	 * Option có thể chứa media.
	 *
	 * @return string[]
	 */
	private static function site_options() {
		global $wpdb;
		$options = array( 'site_icon', 'isha_core_settings', 'theme_mods_' . get_option( 'stylesheet' ), 'theme_mods_' . get_option( 'template' ) );
		$widgets = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'widget_' ) . '%' ) );
		$options = array_merge( $options, $widgets, (array) apply_filters( 'isha_imm_usage_options', array() ) );
		return array_values( array_unique( array_filter( $options ) ) );
	}

	private static function is_site_option( $option ) {
		if ( in_array( $option, array( 'site_icon', 'isha_core_settings', 'sidebars_widgets' ), true ) ) {
			return true;
		}
		return 0 === strpos( $option, 'theme_mods_' ) || 0 === strpos( $option, 'widget_' ) || in_array( $option, (array) apply_filters( 'isha_imm_usage_options', array() ), true );
	}

	/**
	 * Đoạn đường dẫn đánh dấu file trong uploads, vd "wp-content/uploads".
	 *
	 * @return string
	 */
	private static function uploads_marker() {
		static $marker = null;
		if ( null === $marker ) {
			$uploads = wp_get_upload_dir();
			$path    = trim( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ), '/' );
			$parts   = explode( '/', $path );
			$marker  = implode( '/', array_slice( $parts, -2 ) );
			if ( '' === $marker ) {
				$marker = 'wp-content/uploads';
			}
		}
		return $marker;
	}

	private static function add_id( array &$found, $id, $context ) {
		if ( $id > 0 && ! isset( $found['ids'][ $id ] ) ) {
			$found['ids'][ $id ] = $context;
		}
	}

	/**
	 * Đổi kết quả thô thành [attachment_id => context], chỉ giữ attachment có thật.
	 *
	 * @param array $found Kết quả thô.
	 * @return array<int,string>
	 */
	private static function resolve( array $found ) {
		global $wpdb;
		$out = array();

		if ( ! empty( $found['paths'] ) ) {
			$by_hash = array();
			foreach ( $found['paths'] as $path => $context ) {
				$by_hash[ ISHA_IMM_Indexer::path_hash( $path ) ] = $context;
			}
			$files        = ISHA_IMM_Installer::table( 'files' );
			$hashes       = array_keys( $by_hash );
			$placeholders = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
			$rows         = (array) $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, path_hash FROM {$files} WHERE path_hash IN ({$placeholders})", $hashes ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$id = (int) $row->attachment_id;
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = $by_hash[ $row->path_hash ];
				}
			}
		}

		if ( ! empty( $found['ids'] ) ) {
			$ids          = array_keys( $found['ids'] );
			$index        = ISHA_IMM_Installer::table( 'index' );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$valid        = (array) $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$index} WHERE attachment_id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $valid as $id ) {
				$id = (int) $id;
				if ( ! isset( $out[ $id ] ) ) {
					$out[ $id ] = $found['ids'][ $id ];
				}
			}
		}

		return $out;
	}

	/* --- Ghi ----------------------------------------------------------------- */

	/**
	 * Thay toàn bộ dòng của một đối tượng.
	 *
	 * @param string $type   post | term.
	 * @param int    $id     ID đối tượng.
	 * @param string $sub    Post type / taxonomy.
	 * @param string $key    Khoá (option).
	 * @param array  $refs   [attachment_id => context].
	 * @return int[] Attachment bị ảnh hưởng (cũ + mới).
	 */
	private static function replace( $type, $id, $sub, $key, array $refs ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'usage' );
		$old   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$table} WHERE object_type = %s AND object_id = %d", $type, $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->delete(
			$table,
			array(
				'object_type' => $type,
				'object_id'   => $id,
			),
			array( '%s', '%d' )
		);
		return array_merge( $old, self::insert( $type, $id, $sub, $key, $refs ) );
	}

	/**
	 * Thêm dòng.
	 *
	 * @return int[] Attachment vừa ghi.
	 */
	private static function insert( $type, $id, $sub, $key, array $refs ) {
		global $wpdb;
		if ( ! $refs ) {
			return array();
		}
		$table  = ISHA_IMM_Installer::table( 'usage' );
		$now    = current_time( 'mysql' );
		$values = array();
		foreach ( $refs as $attachment_id => $context ) {
			$values[] = $wpdb->prepare( '(%d, %s, %d, %s, %s, %s, %s)', (int) $attachment_id, $type, (int) $id, mb_substr( (string) $sub, 0, 64 ), mb_substr( (string) $key, 0, 191 ), mb_substr( (string) $context, 0, 191 ), $now );
		}
		$wpdb->query( "INSERT INTO {$table} (attachment_id, object_type, object_id, object_sub, object_key, context, found_at) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		return array_map( 'intval', array_keys( $refs ) );
	}

	/**
	 * Dọn dòng của bài/term không còn hoặc đã vào thùng rác (thay đổi ngoài hook).
	 */
	private static function cleanup() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'usage' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE u FROM {$table} u LEFT JOIN {$wpdb->posts} p ON p.ID = u.object_id WHERE u.object_type = 'post' AND ( p.ID IS NULL OR p.post_status IN ('trash','auto-draft','inherit') )" );
		$wpdb->query( "DELETE u FROM {$table} u LEFT JOIN {$wpdb->terms} t ON t.term_id = u.object_id WHERE u.object_type = 'term' AND t.term_id IS NULL" );
		$lang = ISHA_IMM_Installer::table( 'lang' );
		$wpdb->query( "DELETE u FROM {$table} u LEFT JOIN {$lang} l ON l.attachment_id = u.object_id AND l.variant_id = u.attachment_id WHERE u.object_type = 'lang' AND l.attachment_id IS NULL" );
		// phpcs:enable
	}

	/**
	 * Tính lại usage_count cho một số attachment (sau quét tăng dần). Chỉ chạy khi đã quét toàn bộ ít nhất một lần.
	 *
	 * @param int[] $ids Attachment.
	 */
	public static function recount( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids || ! self::scanned_at() ) {
			return;
		}
		$index        = ISHA_IMM_Installer::table( 'index' );
		$table        = ISHA_IMM_Installer::table( 'usage' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$index} i SET i.usage_count = (SELECT COUNT(*) FROM {$table} u WHERE u.attachment_id = i.attachment_id) WHERE i.attachment_id IN ({$placeholders})", $ids ) );
	}

	/**
	 * Tính lại usage_count của mọi attachment.
	 */
	public static function recount_all() {
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$table = ISHA_IMM_Installer::table( 'usage' );
		$wpdb->query( "UPDATE {$index} i LEFT JOIN (SELECT attachment_id, COUNT(*) AS n FROM {$table} GROUP BY attachment_id) c ON c.attachment_id = i.attachment_id SET i.usage_count = COALESCE(c.n, 0)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* --- Đọc ----------------------------------------------------------------- */

	/**
	 * Nơi đang dùng một file, kèm nhãn và link để hiển thị.
	 *
	 * @param int $attachment_id ID.
	 * @return array<int,array{type:string,title:string,kind:string,context:string,edit:string,view:string}>
	 */
	public static function of_attachment( $attachment_id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'usage' );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_type, object_id, object_sub, object_key, context FROM {$table} WHERE attachment_id = %d ORDER BY object_type, object_id LIMIT 200", $attachment_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$item = array(
				'type'    => (string) $row->object_type,
				'title'   => '',
				'kind'    => '',
				'context' => self::context_label( (string) $row->context ),
				'edit'    => '',
				'view'    => '',
			);
			if ( 'post' === $row->object_type ) {
				$post = get_post( (int) $row->object_id );
				if ( ! $post ) {
					continue;
				}
				$type          = get_post_type_object( $post->post_type );
				$item['title'] = get_the_title( $post ) ? get_the_title( $post ) : __( '(không tiêu đề)', 'isha-media-manage' );
				$item['kind']  = $type ? $type->labels->singular_name : $post->post_type;
				$item['edit']  = current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '';
				$item['view']  = ( 'publish' === $post->post_status && $type && $type->public ) ? (string) get_permalink( $post ) : '';
				if ( 'publish' !== $post->post_status ) {
					$status        = get_post_status_object( $post->post_status );
					$item['kind'] .= ' · ' . ( $status ? $status->label : $post->post_status );
				}
			} elseif ( 'term' === $row->object_type ) {
				$term = get_term( (int) $row->object_id );
				if ( ! $term || is_wp_error( $term ) ) {
					continue;
				}
				$tax           = get_taxonomy( $term->taxonomy );
				$item['title'] = $term->name;
				$item['kind']  = $tax ? $tax->labels->singular_name : $term->taxonomy;
				$item['edit']  = current_user_can( 'edit_term', $term->term_id ) ? (string) get_edit_term_link( $term->term_id, $term->taxonomy ) : '';
				$item['view']  = $tax && $tax->public ? (string) get_term_link( $term ) : '';
			} elseif ( 'option' === $row->object_type ) {
				$item['title'] = self::option_label( (string) $row->object_key );
				$item['kind']  = __( 'Cài đặt site', 'isha-media-manage' );
				$item['edit']  = self::option_link( (string) $row->object_key );
			} elseif ( 'lang' === $row->object_type ) {
				// Là bản EN của một ảnh khác (ISHA_IMM_Lang).
				$base = (int) $row->object_id;
				if ( 'attachment' !== get_post_type( $base ) ) {
					continue;
				}
				$item['title'] = get_the_title( $base ) ? get_the_title( $base ) : sprintf( '#%d', $base );
				$item['kind']  = __( 'Ảnh theo ngôn ngữ', 'isha-media-manage' );
				$item['edit']  = ISHA_IMM_Admin::url( array( 'item' => $base ) );
			} else {
				$item['title'] = __( 'Bản dịch tiếng Anh', 'isha-media-manage' );
				$item['kind']  = 'TranslatePress';
			}
			$out[] = $item;
		}
		return $out;
	}

	private static function context_label( $context ) {
		$parts = explode( ':', $context, 2 );
		$name  = isset( $parts[1] ) ? $parts[1] : '';
		switch ( $parts[0] ) {
			case 'featured':
				return __( 'Ảnh đại diện', 'isha-media-manage' );
			case 'content':
				return __( 'Trong nội dung', 'isha-media-manage' );
			case 'term-description':
				return __( 'Trong mô tả', 'isha-media-manage' );
			case 'elementor':
				return 'Elementor';
			case 'acf':
				/* translators: %s: tên field */
				return sprintf( __( 'Field ACF "%s"', 'isha-media-manage' ), $name );
			case 'isha':
				/* translators: %s: khoá dữ liệu */
				return sprintf( __( 'Trường ISHA (%s)', 'isha-media-manage' ), $name );
			case 'translatepress':
				return __( 'Ảnh thay thế cho bản EN', 'isha-media-manage' );
			case 'lang':
				return __( 'Là bản EN của ảnh này', 'isha-media-manage' );
			case 'site_icon':
			case 'theme_mods':
			case 'widget':
				return '';
			default:
				return $name ? $name : $context;
		}
	}

	private static function option_label( $option ) {
		if ( 'site_icon' === $option ) {
			return __( 'Biểu tượng site (favicon)', 'isha-media-manage' );
		}
		if ( 0 === strpos( $option, 'theme_mods_' ) ) {
			return __( 'Tuỳ biến giao diện (logo, ảnh nền…)', 'isha-media-manage' );
		}
		if ( 0 === strpos( $option, 'widget_' ) ) {
			return __( 'Widget', 'isha-media-manage' );
		}
		if ( 'isha_core_settings' === $option ) {
			return __( 'Cài đặt ISHA Clinic', 'isha-media-manage' );
		}
		return $option;
	}

	private static function option_link( $option ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		if ( 'site_icon' === $option || 0 === strpos( $option, 'theme_mods_' ) ) {
			return admin_url( 'customize.php' );
		}
		if ( 0 === strpos( $option, 'widget_' ) ) {
			return admin_url( 'widgets.php' );
		}
		if ( 'isha_core_settings' === $option ) {
			return admin_url( 'admin.php?page=isha-core' );
		}
		return '';
	}

	/**
	 * Nhóm "Theo nội dung" cho sidebar: post type, taxonomy (term), cài đặt site.
	 *
	 * @return array
	 */
	public static function groups() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'usage' );
		$index = ISHA_IMM_Installer::table( 'index' );
		$live  = "JOIN {$index} ix ON ix.attachment_id = u.attachment_id AND ix.trashed_at IS NULL";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$types = array();
		foreach ( (array) $wpdb->get_results( "SELECT u.object_sub AS sub, COUNT(DISTINCT u.object_id) AS objects, COUNT(DISTINCT u.attachment_id) AS media FROM {$table} u {$live} WHERE u.object_type = 'post' GROUP BY u.object_sub" ) as $row ) {
			$obj     = get_post_type_object( $row->sub );
			$types[] = array(
				'key'     => 'pt:' . $row->sub,
				'label'   => $obj ? $obj->labels->name : $row->sub,
				'objects' => (int) $row->objects,
				'count'   => (int) $row->media,
			);
		}
		usort(
			$types,
			static function ( $a, $b ) {
				return strcmp( $a['label'], $b['label'] );
			}
		);

		$term_rows = (array) $wpdb->get_results(
			"SELECT x.term_id, x.taxonomy, COUNT(DISTINCT x.aid) AS media FROM (
				SELECT tt.term_id, tt.taxonomy, u.attachment_id AS aid FROM {$wpdb->term_taxonomy} tt
					JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
					JOIN {$table} u ON u.object_type = 'post' AND u.object_id = tr.object_id {$live}
				UNION ALL
				SELECT u.object_id, u.object_sub, u.attachment_id FROM {$table} u {$live} WHERE u.object_type = 'term'
			) x GROUP BY x.term_id, x.taxonomy"
		);
		$site = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT u.attachment_id) FROM {$table} u {$live} WHERE u.object_type IN ('option','trp')" );
		// phpcs:enable

		$taxonomies = array();
		foreach ( $term_rows as $row ) {
			$tax = get_taxonomy( $row->taxonomy );
			if ( ! $tax || ! $tax->show_ui || 'nav_menu' === $row->taxonomy ) {
				continue;
			}
			$term = get_term( (int) $row->term_id, $row->taxonomy );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}
			if ( ! isset( $taxonomies[ $row->taxonomy ] ) ) {
				$taxonomies[ $row->taxonomy ] = array(
					'key'   => $row->taxonomy,
					'label' => $tax->labels->name,
					'terms' => array(),
				);
			}
			$taxonomies[ $row->taxonomy ]['terms'][] = array(
				'key'   => 'term:' . (int) $row->term_id,
				'label' => $term->name,
				'count' => (int) $row->media,
			);
		}
		foreach ( $taxonomies as &$tax ) {
			usort(
				$tax['terms'],
				static function ( $a, $b ) {
					return strcmp( $a['label'], $b['label'] );
				}
			);
		}
		unset( $tax );

		return array(
			'types'      => $types,
			'taxonomies' => array_values( $taxonomies ),
			'site'       => $site,
			'scanned_at' => self::scanned_at(),
		);
	}

	/**
	 * Các bài của một post type đang dùng media (cho hộp chọn bài).
	 *
	 * @param string $post_type Post type.
	 * @return array<int,array{key:string,label:string,count:int}>
	 */
	public static function posts_of_type( $post_type ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'usage' );
		$index = ISHA_IMM_Installer::table( 'index' );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT u.object_id, COUNT(DISTINCT u.attachment_id) AS media FROM {$table} u JOIN {$index} ix ON ix.attachment_id = u.attachment_id AND ix.trashed_at IS NULL WHERE u.object_type = 'post' AND u.object_sub = %s GROUP BY u.object_id ORDER BY media DESC LIMIT 500", $post_type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$post = get_post( (int) $row->object_id );
			if ( $post ) {
				$out[] = array(
					'key'   => 'post:' . (int) $post->ID,
					'label' => get_the_title( $post ) ? get_the_title( $post ) : __( '(không tiêu đề)', 'isha-media-manage' ),
					'count' => (int) $row->media,
				);
			}
		}
		return $out;
	}

	/**
	 * Điều kiện SQL "attachment được dùng trong …" cho bộ lọc used_in.
	 *
	 * @param string $key pt:{type} | post:{id} | term:{id} | site.
	 * @return string Điều kiện đã prepare (rỗng nếu khoá không hợp lệ).
	 */
	public static function used_in_sql( $key ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'usage' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 'site' === $key ) {
			return " AND attachment_id IN (SELECT attachment_id FROM {$table} WHERE object_type IN ('option','trp'))";
		}
		if ( preg_match( '/^pt:([a-z0-9_-]{1,40})$/', $key, $m ) ) {
			return $wpdb->prepare( " AND attachment_id IN (SELECT attachment_id FROM {$table} WHERE object_type = 'post' AND object_sub = %s)", $m[1] );
		}
		if ( preg_match( '/^post:(\d+)$/', $key, $m ) ) {
			return $wpdb->prepare( " AND attachment_id IN (SELECT attachment_id FROM {$table} WHERE object_type = 'post' AND object_id = %d)", (int) $m[1] );
		}
		if ( preg_match( '/^term:(\d+)$/', $key, $m ) ) {
			$term_id = (int) $m[1];
			return $wpdb->prepare(
				" AND attachment_id IN (SELECT u.attachment_id FROM {$table} u WHERE ( u.object_type = 'term' AND u.object_id = %d ) OR ( u.object_type = 'post' AND u.object_id IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d) ))",
				$term_id,
				$term_id
			);
		}
		// phpcs:enable
		return '';
	}
}
