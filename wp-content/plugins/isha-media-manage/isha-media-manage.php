<?php
/**
 * Plugin Name:       ISHA Media Manage
 * Description:       Thư viện media cho website ISHA: lưới ảnh nhanh, lọc theo loại và thời gian, sửa Alt/chú thích tại chỗ, chỉ mục riêng để tìm kiếm và lọc nâng cao. Thay màn hình Thư viện mặc định của WordPress.
 * Version:           0.6.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            ISHA Beauty Clinic
 * Text Domain:       isha-media-manage
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 *
 * Giai đoạn 1: chỉ mục media (bảng isha_imm_*), hàng đợi nền, REST API isha-imm/v1, màn hình ba cột và màn hình
 * Kiểm tra môi trường. Giai đoạn 2: thư mục, gallery xem trước, chọn nhiều, kéo thả, chuẩn hoá tên file, SVG.
 * Giai đoạn 3: theo dõi sử dụng (6 nguồn), nhóm theo nội dung, dọn rác an toàn qua thùng rác 30 ngày, Giữ lại.
 * Giai đoạn 4: bộ lọc nâng cao (4 nhóm, cây AND/OR/NOT), bộ lọc đã lưu và ghim, gợi ý, lịch sử, tìm chịu lỗi gõ.
 * Giai đoạn 5: đổi tiêu đề hàng loạt theo mẫu, thay file giữ URL (khôi phục trong 30 ngày), ảnh riêng theo ngôn ngữ,
 * xuất ZIP.
 * Giai đoạn 6: file trùng (SHA-256 + pHash), kiểm tra trùng lúc upload, gộp file trùng có hoàn tác, thư mục và tìm kiếm
 * trong hộp chọn media của WordPress. Kế hoạch đầy đủ: tài liệu "ISHA Media Manage – Phân tích & kế hoạch triển khai".
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ISHA_IMM_VERSION', '0.6.1' );
define( 'ISHA_IMM_FILE', __FILE__ );
define( 'ISHA_IMM_DIR', plugin_dir_path( __FILE__ ) );
define( 'ISHA_IMM_URL', plugin_dir_url( __FILE__ ) );

require_once ISHA_IMM_DIR . 'includes/class-installer.php';
require_once ISHA_IMM_DIR . 'includes/class-settings.php';
require_once ISHA_IMM_DIR . 'includes/class-indexer.php';
require_once ISHA_IMM_DIR . 'includes/class-jobs.php';
require_once ISHA_IMM_DIR . 'includes/class-query.php';
require_once ISHA_IMM_DIR . 'includes/class-image-probe.php';
require_once ISHA_IMM_DIR . 'includes/class-translate.php';
require_once ISHA_IMM_DIR . 'includes/class-vocab.php';
require_once ISHA_IMM_DIR . 'includes/class-filter-tree.php';
require_once ISHA_IMM_DIR . 'includes/class-saved-filters.php';
require_once ISHA_IMM_DIR . 'includes/class-replace.php';
require_once ISHA_IMM_DIR . 'includes/class-rename.php';
require_once ISHA_IMM_DIR . 'includes/class-export.php';
require_once ISHA_IMM_DIR . 'includes/class-lang.php';
require_once ISHA_IMM_DIR . 'includes/class-dupes.php';
require_once ISHA_IMM_DIR . 'includes/class-merge.php';
require_once ISHA_IMM_DIR . 'includes/class-media-modal.php';
require_once ISHA_IMM_DIR . 'includes/class-folders.php';
require_once ISHA_IMM_DIR . 'includes/class-upload.php';
require_once ISHA_IMM_DIR . 'includes/class-usage.php';
require_once ISHA_IMM_DIR . 'includes/class-trash.php';
require_once ISHA_IMM_DIR . 'includes/class-rest.php';
require_once ISHA_IMM_DIR . 'includes/class-admin.php';
require_once ISHA_IMM_DIR . 'includes/class-env-check.php';

/**
 * Khởi tạo các module.
 */
function isha_imm_init() {
	load_plugin_textdomain( 'isha-media-manage', false, dirname( plugin_basename( ISHA_IMM_FILE ) ) . '/languages' );

	// Upload file mới lên production mà không kích hoạt lại plugin: tự tạo/nâng cấp bảng khi phiên bản DB đổi.
	ISHA_IMM_Installer::maybe_upgrade();

	ISHA_IMM_Indexer::init();   // Giữ bảng chỉ mục khớp với thư viện (upload, sửa, xoá).
	ISHA_IMM_Jobs::init();      // Hàng đợi nền: WP-Cron mỗi 5 phút + màn hình admin tự đẩy khi đang mở.
	ISHA_IMM_Folders::init();     // Cây thư mục ảo.
	ISHA_IMM_Upload::init();      // Chuẩn hoá tên file, SVG đã làm sạch, upload vào thư mục.
	ISHA_IMM_Usage::init();       // Media đang được dùng ở đâu (quét toàn bộ + tăng dần).
	ISHA_IMM_Trash::init();       // Thùng rác 30 ngày, Giữ lại.
	ISHA_IMM_Translate::init();   // Alt bản EN (từ điển TranslatePress).
	ISHA_IMM_Vocab::init();       // Từ vựng cho gợi ý và tìm chịu lỗi gõ.
	ISHA_IMM_Replace::init();     // Thay file giữ URL, bản cũ 30 ngày, chống cache ảnh cũ.
	ISHA_IMM_Export::init();      // Xuất ZIP.
	ISHA_IMM_Lang::init();        // Ảnh riêng theo ngôn ngữ.
	ISHA_IMM_Media_Modal::init(); // Thư mục + tìm kiếm trong hộp chọn media của WordPress.
	ISHA_IMM_REST::init();      // REST API isha-imm/v1.
	ISHA_IMM_Admin::init();     // Màn hình ISHA Media, thay màn hình Thư viện mặc định.
	ISHA_IMM_Env_Check::init(); // Màn hình Kiểm tra môi trường.
}
add_action( 'plugins_loaded', 'isha_imm_init' );

register_activation_hook( __FILE__, array( 'ISHA_IMM_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ISHA_IMM_Installer', 'deactivate' ) );
