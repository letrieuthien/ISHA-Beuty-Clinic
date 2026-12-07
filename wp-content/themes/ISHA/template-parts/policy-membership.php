<?php
/**
 * Trang Chính sách khách hàng thân thiết: tiêu đề, phần giới thiệu ISHA Elite Club (kèm chùm thẻ trang trí) và thang hạng thẻ.
 *
 * - Chùm thẻ: [isha_lp_card_circle]; thang hạng thẻ cuộn: [isha_lp_cards_member] (cả hai ở plugin ISHA Core, dữ liệu từ các bài isha_policy).
 * - Chuỗi gốc tiếng Việt bọc __(); bản Anh do TranslatePress dịch trên HTML đầu ra như các trang khác.
 * - CSS: assets/css/policy-membership.css (nạp ở inc/enqueue.php khi is_page( 'chinh-sach-khach-hang' )).
 *
 * @package ISHA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$isha_pm_inline = array(
	'strong' => array(),
	'br'     => array(),
);
?>
<section class="section isha-pm">
	<div class="container">

		<header class="isha-pm__head">
			<h2 class="isha-pm__title" data-isha-motion="heading"><?php echo esc_html( get_the_title() ); ?></h2>
		</header>

		<div class="isha-pm__intro">
			<div class="isha-pm__copy">
				<p class="isha-lp-eyebrow" data-isha-motion="eyebrow"><?php echo wp_kses( __( 'ISHA Elite Club&nbsp;', 'isha' ), array() ); ?></p>
				<h2 class="isha-lp-title isha-lp-title--left" data-isha-motion="heading"><?php echo wp_kses( __( '<strong>Tận hưởng hệ sinh thái chăm sóc </strong><br><strong>sắc đẹp – sức khỏe</strong>', 'isha' ), $isha_pm_inline ); ?></h2>
				<p class="isha-lp-text" data-isha-motion="text"><?php echo wp_kses( __( 'Tại ISHA, mỗi khách hàng không chỉ là người lựa chọn dịch vụ mà còn là đối tác đồng hành trên hành trình kiến tạo vẻ đẹp và sức khỏe bền vững. Với sự trân trọng dành cho niềm tin và sự gắn bó ấy, <strong>ISHA Elite Club</strong> được xây dựng như một chương trình đặc quyền nhằm ghi nhận và tôn vinh những khách hàng đã đồng hành cùng hệ sinh thái ISHA trong suốt thời gian qua.', 'isha' ), $isha_pm_inline ); ?></p>
				<p class="isha-lp-text" data-isha-motion="text"><?php echo wp_kses( __( 'Chương trình gồm <strong>6 hạng thành viên</strong>, từ <strong>Normal đến President Elite</strong>, được phân cấp dựa trên giá trị sử dụng dịch vụ và mức độ gắn kết với thương hiệu. Mỗi hạng thành viên đều sở hữu hệ quyền lợi riêng biệt, bao gồm quà tặng sinh nhật, quà thăng hạng, ưu đãi dịch vụ, quà tặng các dịp lễ Tết cùng nhiều đặc quyền cao cấp được thiết kế dành riêng cho khách hàng thân thiết.', 'isha' ), $isha_pm_inline ); ?></p>
				<p class="isha-lp-text" data-isha-motion="text"><?php echo wp_kses( __( 'Không đơn thuần là một chương trình khách hàng thân thiết, <strong>ISHA Elite Club</strong> còn thể hiện cam kết của ISHA Group trong việc mang đến những trải nghiệm chăm sóc sức khỏe và sắc đẹp chuẩn mực, cá nhân hóa và khác biệt, để mỗi khách hàng luôn cảm nhận được sự trân trọng trong từng hành trình đồng hành cùng thương hiệu.', 'isha' ), $isha_pm_inline ); ?></p>
			</div>

			<div class="isha-pm__art">
				<?php echo isha_do_shortcode( 'isha_lp_card_circle' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
		</div>

		<header class="isha-pm__head isha-pm__head--ladder">
			<h2 class="isha-lp-title" data-isha-motion="heading"><?php echo esc_html__( 'QUYỀN LỢI GIỮA CÁC HẠNG MỨC THẺ', 'isha' ); ?></h2>
		</header>

		<div class="isha-pm__ladder">
			<?php echo isha_do_shortcode( 'isha_lp_cards_member' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>

	</div>
</section>
