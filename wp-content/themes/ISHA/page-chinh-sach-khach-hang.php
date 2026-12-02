<?php
/**
 * Trang Chính sách khách hàng thân thiết (slug chinh-sach-khach-hang).
 *
 * WordPress tự chọn tệp này theo slug (page-{slug}.php), không cần gán mẫu trong wp-admin và không dùng Elementor.
 * Phần nội dung nằm ở template-parts/policy-membership.php; thang hạng thẻ và chùm thẻ lấy từ shortcode của plugin ISHA Core.
 *
 * @package ISHA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();
	isha_page_banner();
	get_template_part( 'template-parts/policy-membership' );
endwhile;

get_footer();
