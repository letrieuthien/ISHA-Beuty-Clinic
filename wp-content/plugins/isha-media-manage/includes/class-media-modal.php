<?php
/**
 * Tích hợp hộp chọn media của WordPress (wp.media: Sửa bài, field ACF, khung chọn ảnh của isha-core…).
 *
 * - Thêm ô chọn "Thư mục" (cây thư mục ảo, gồm thư mục con) vào thanh lọc của hộp chọn, qua điểm mở rộng chính thức
 *   wp.media.view.AttachmentFilters / AttachmentsBrowser.
 * - Ô tìm kiếm của hộp chọn dùng chỉ mục của plugin: không phân biệt dấu ("cham soc" ra "chăm sóc"), chịu lỗi gõ,
 *   tìm cả Alt và chú thích.
 * - Tab "ISHA Media" (mở mặc định): nhúng giao diện ISHA Media (admin/js/app.js, chế độ picker) vào hộp chọn; file chọn
 *   ở đó đi vào phần chọn của WordPress nên Gutenberg, ACF… nhận như chọn ở tab gốc. Tab gốc giữ làm dự phòng.
 * Có công tắc tắt riêng ở màn hình Kiểm tra môi trường (media_modal) phòng khi WordPress cập nhật làm vỡ hộp chọn.
 * Chỉ nạp khi trang có gọi wp_enqueue_media(); các trang admin khác không nặng thêm.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Media_Modal {

	/**
	 * Số file tối đa lấy từ chỉ mục cho một lần lọc trong hộp chọn.
	 */
	const MAX_IDS = 2000;

	public static function init() {
		if ( ! ISHA_IMM_Settings::get( 'media_modal' ) ) {
			return;
		}
		add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'query_args' ), 20 );
	}

	/**
	 * Nạp script mở rộng hộp chọn.
	 */
	public static function enqueue() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$rel  = 'admin/js/classic/media-modal.js';
		$path = ISHA_IMM_DIR . $rel;
		if ( ! is_file( $path ) ) {
			return;
		}
		wp_enqueue_script( 'isha-imm-media-modal', ISHA_IMM_URL . $rel, array( 'media-views', 'jquery' ), (string) filemtime( $path ), true );
		$css = 'admin/css/media-manage.css';
		wp_enqueue_style( 'isha-imm', ISHA_IMM_URL . $css, array(), ISHA_IMM_Admin::version( $css ) );
		$folders = array();
		foreach ( self::flat_tree() as $folder ) {
			$folders[] = array(
				'id'    => $folder['id'],
				'name'  => $folder['name'],
				'depth' => $folder['depth'],
			);
		}
		wp_add_inline_script(
			'isha-imm-media-modal',
			'window.ishaImmModal = ' . wp_json_encode(
				array(
					'folders' => $folders,
					// Giao diện ISHA Media (ES module) nạp động khi mở tab; ?ver= để luôn lấy bản mới sau khi cập nhật.
					'app'     => add_query_arg( 'ver', rawurlencode( ISHA_IMM_Admin::js_version() ), ISHA_IMM_URL . 'admin/js/app.js' ),
					'config'  => ISHA_IMM_Admin::config(),
					'i18n'    => array(
						'label'         => __( 'Lọc theo thư mục', 'isha-media-manage' ),
						'all'           => __( 'Mọi thư mục', 'isha-media-manage' ),
						'uncategorized' => __( 'Chưa phân loại', 'isha-media-manage' ),
						'tab'           => __( 'ISHA Media', 'isha-media-manage' ),
						'loading'       => __( 'Đang mở thư viện…', 'isha-media-manage' ),
						'failed'        => __( 'Không mở được ISHA Media. Dùng tab "Thư viện media" để chọn file.', 'isha-media-manage' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
			) . ';',
			'before'
		);
	}

	/**
	 * Cây thư mục phẳng theo thứ tự hiển thị.
	 *
	 * @return array
	 */
	private static function flat_tree() {
		$all      = ISHA_IMM_Folders::all();
		$children = array();
		foreach ( $all as $folder ) {
			$children[ (int) $folder['parent'] ][] = $folder;
		}
		$out  = array();
		$walk = static function ( $parent, $depth ) use ( &$walk, &$out, $children ) {
			if ( empty( $children[ $parent ] ) ) {
				return;
			}
			$list = $children[ $parent ];
			usort(
				$list,
				static function ( $a, $b ) {
					return $a['sort'] - $b['sort'] ?: strcmp( $a['name'], $b['name'] );
				}
			);
			foreach ( $list as $folder ) {
				$folder['depth'] = $depth;
				$out[]           = $folder;
				$walk( (int) $folder['id'], $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/**
	 * Truy vấn của hộp chọn: áp thư mục và thay ô tìm kiếm bằng tìm trên chỉ mục.
	 *
	 * @param array $args Tham số WP_Query.
	 * @return array
	 */
	public static function query_args( $args ) {
		// WordPress bỏ khoá lạ khỏi $query trước bộ lọc này nên đọc trực tiếp từ request (chỉ đọc, đã làm sạch).
		$raw    = isset( $_REQUEST['query'] ) && is_array( $_REQUEST['query'] ) ? wp_unslash( $_REQUEST['query'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- admin-ajax query-attachments đã kiểm tra quyền; giá trị được làm sạch ngay dưới.
		$folder = isset( $raw['isha_imm_folder'] ) ? sanitize_key( (string) $raw['isha_imm_folder'] ) : '';
		$search = isset( $args['s'] ) ? trim( (string) $args['s'] ) : '';
		if ( '' === $folder && '' === $search ) {
			return $args;
		}

		$q = array(
			'folder'   => 'none' === $folder ? 'none' : (string) absint( $folder ),
			'scope'    => 'deep',
			'q'        => $search,
			'per_page' => 1,
		);
		$parsed = ISHA_IMM_Query::parse_args( $q );
		if ( is_wp_error( $parsed ) ) {
			return $args;
		}
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( "SELECT attachment_id FROM {$index} WHERE " . ISHA_IMM_Query::where( $parsed ) . ' ORDER BY uploaded_at DESC LIMIT ' . self::MAX_IDS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		if ( '' !== $search ) {
			unset( $args['s'] );
		}
		if ( ! empty( $args['post__in'] ) ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', (array) $args['post__in'] ) ) );
		}
		$args['post__in'] = $ids ? $ids : array( 0 );
		return $args;
	}
}
