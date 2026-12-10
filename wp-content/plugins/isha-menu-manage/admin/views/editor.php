<?php
/**
 * Khung HTML của trình chỉnh sửa ISHA Menu. Nội dung cây và bảng thuộc tính do assets/js/editor.js dựng.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap isha-menu-editor">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'ISHA Menu', 'isha-menu-manage' ); ?></h1>
	<p class="isha-menu-editor__intro">
		<?php esc_html_e( 'Sắp xếp, gom nhóm và đổi tên menu admin. Thay đổi chỉ có hiệu lực sau khi bấm Lưu.', 'isha-menu-manage' ); ?>
	</p>

	<?php if ( ISHA_Menu_Safe_Mode::active() ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Sidebar đang hiển thị menu mặc định (chế độ an toàn), nhưng trình chỉnh sửa bên dưới vẫn sửa cấu hình đã lưu.', 'isha-menu-manage' ); ?></p></div>
	<?php endif; ?>

	<noscript>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'Trình chỉnh sửa cần JavaScript.', 'isha-menu-manage' ); ?></p></div>
	</noscript>

	<div class="isha-menu-editor__bar" id="isha-menu-bar" hidden>
		<label class="screen-reader-text" for="isha-menu-search"><?php esc_html_e( 'Tìm menu', 'isha-menu-manage' ); ?></label>
		<input type="search" id="isha-menu-search" class="isha-menu-editor__search" placeholder="<?php esc_attr_e( 'Tìm menu…', 'isha-menu-manage' ); ?>" autocomplete="off">
		<button type="button" class="button" id="isha-menu-add-group">
			<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Thêm nhóm', 'isha-menu-manage' ); ?>
		</button>
		<button type="button" class="button" id="isha-menu-add-sep">
			<span class="dashicons dashicons-minus" aria-hidden="true"></span><?php esc_html_e( 'Thêm đường kẻ', 'isha-menu-manage' ); ?>
		</button>
		<span class="isha-menu-editor__spacer"></span>
		<span class="isha-menu-editor__status" id="isha-menu-status" role="status" aria-live="polite"></span>
		<button type="button" class="button-link isha-menu-editor__discard" id="isha-menu-discard" disabled><?php esc_html_e( 'Bỏ thay đổi', 'isha-menu-manage' ); ?></button>
		<button type="button" class="button button-primary" id="isha-menu-save" disabled><?php esc_html_e( 'Lưu', 'isha-menu-manage' ); ?></button>
	</div>

	<div class="isha-menu-editor__layout" id="isha-menu-app" hidden>
		<section class="isha-menu-editor__panel isha-menu-editor__tree-panel" aria-labelledby="isha-menu-tree-title">
			<h2 id="isha-menu-tree-title" class="isha-menu-editor__panel-title"><?php esc_html_e( 'Cấu trúc menu', 'isha-menu-manage' ); ?></h2>
			<p class="isha-menu-editor__hint"><?php esc_html_e( 'Kéo biểu tượng ⋮⋮ để sắp xếp. Bàn phím: chọn một dòng rồi Alt + ↑/↓ để đổi chỗ.', 'isha-menu-manage' ); ?></p>
			<ul class="isha-menu-tree isha-menu-tree--root" id="isha-menu-tree" data-level="root"></ul>
			<p class="isha-menu-editor__empty" id="isha-menu-no-results" hidden></p>
		</section>

		<aside class="isha-menu-editor__panel isha-menu-editor__props" id="isha-menu-props" aria-labelledby="isha-menu-props-title">
			<h2 id="isha-menu-props-title" class="isha-menu-editor__panel-title"><?php esc_html_e( 'Thuộc tính', 'isha-menu-manage' ); ?></h2>
			<div id="isha-menu-props-body"></div>
		</aside>
	</div>

	<section class="isha-menu-editor__panel isha-menu-editor__adminbar" id="isha-menu-adminbar" aria-labelledby="isha-menu-adminbar-title" hidden>
		<h2 id="isha-menu-adminbar-title" class="isha-menu-editor__panel-title"><?php esc_html_e( 'Thanh admin', 'isha-menu-manage' ); ?></h2>
		<p class="isha-menu-editor__hint"><?php esc_html_e( 'Ẩn các mục của thanh đen trên cùng theo vai trò, cả trong admin lẫn khi xem site. Ẩn một mục là ẩn luôn các mục con của nó. Lưu cùng nút Lưu ở trên.', 'isha-menu-manage' ); ?></p>
		<ul class="isha-menu-ab" id="isha-menu-ab-list"></ul>
	</section>

	<section class="isha-menu-editor__panel isha-menu-editor__backup" id="isha-menu-backup" aria-labelledby="isha-menu-backup-title" hidden>
		<h2 id="isha-menu-backup-title" class="isha-menu-editor__panel-title"><?php esc_html_e( 'Sao lưu và phiên bản', 'isha-menu-manage' ); ?></h2>
		<p class="isha-menu-editor__hint"><?php esc_html_e( 'Xuất cấu hình ra tệp JSON để chuyển giữa máy dev và website thật. Mục "Trang chủ", "Giới thiệu" được khớp theo trang, không theo ID, nên vẫn đúng trên site khác.', 'isha-menu-manage' ); ?></p>
		<div class="isha-menu-editor__actions">
			<button type="button" class="button" id="isha-menu-export">
				<span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Xuất JSON', 'isha-menu-manage' ); ?>
			</button>
			<label class="button isha-menu-editor__file">
				<span class="dashicons dashicons-upload" aria-hidden="true"></span><?php esc_html_e( 'Nhập JSON', 'isha-menu-manage' ); ?>
				<input type="file" id="isha-menu-import-file" class="screen-reader-text" accept="application/json,.json">
			</label>
			<span class="isha-menu-editor__status" id="isha-menu-backup-status" role="status" aria-live="polite"></span>
		</div>
		<div class="isha-menu-import" id="isha-menu-import-preview" hidden></div>

		<h3 class="isha-menu-editor__subtitle"><?php esc_html_e( 'Phiên bản trước', 'isha-menu-manage' ); ?></h3>
		<ol class="isha-menu-revisions" id="isha-menu-revisions"></ol>

		<h3 class="isha-menu-editor__subtitle"><?php esc_html_e( 'Khôi phục khẩn cấp', 'isha-menu-manage' ); ?></h3>
		<p class="isha-menu-editor__hint">
			<?php esc_html_e( 'Menu bị lỗi? Mở trang admin bất kỳ với ?isha_menu_safe=1 để tạm xem menu mặc định, hoặc thêm define( \'ISHA_MENU_DISABLE\', true ); vào wp-config.php để tắt hẳn.', 'isha-menu-manage' ); ?>
		</p>
		<p>
			<button type="button" class="button button-link-delete" id="isha-menu-reset"><?php esc_html_e( 'Khôi phục menu mặc định', 'isha-menu-manage' ); ?></button>
		</p>
	</section>
</div>
