<?php
/**
 * Section Hiệu quả liệu trình (results) của trang chủ điện ảnh: tiêu đề của section, ĐÚNG 2 cặp ảnh trước/sau hiện cùng lúc
 * (mỗi cặp có tiêu đề, câu dẫn, ảnh trước, ảnh sau và ghi chú miễn trừ riêng).
 *
 * Nền tối (tông noir). Mỗi cặp là một "diptych": hai ảnh dọc 4:5 liền nhau, ngăn bằng một vạch vàng kim, trong khung viền vàng có vệt ánh kim
 * chạy quanh; ảnh trước hơi trầm, ảnh sau sáng. Nhãn "Trước" và "Sau" nằm dưới từng ảnh (không đè lên ảnh). Hai cặp xếp hai cột ở màn hình
 * rộng, một cột ở chế độ gọn. Không băng chuyền.
 *
 * Lớp trang trí `.isha-results__liner` (aria-hidden): các đường liner vàng kim trôi chậm và vài đường cong có vệt sáng chạy; chỉ động khi
 * home.js (khối results) thêm `.is-live` cho section đang trong khung nhìn; tĩnh khi không có JS hoặc giảm chuyển động.
 *
 * Dữ liệu: `$args` là isha_home_data( 'results' ): title, pairs (title, before, after, before_alt, after_alt, note).
 * Giá trị thô, template tự escape. Alt lấy từ Thư viện phương tiện, trống thì "Ảnh trước/sau điều trị n".
 *
 * @package ISHA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Lấy một giá trị chuỗi (đã cắt khoảng trắng) từ một mảng; không phải chuỗi/số thì trả ''.
$isha_text = static function ( $source, $key ) {
	return ( is_array( $source ) && isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ) ? trim( (string) $source[ $key ] ) : '';
};

$isha_data  = ( isset( $args ) && is_array( $args ) && $args ) ? $args : isha_home_data( 'results' );
$isha_title = $isha_text( $isha_data, 'title' );

// Đường cong của lớp liner (viewBox 1440×600, giãn theo section); mỗi đường vẽ hai lần: nét nền mờ và vệt sáng chạy.
$isha_curves = array(
	'M-40 470C260 330 520 560 820 400S1260 240 1500 340',
	'M-40 250C220 120 560 330 860 190S1240 60 1500 160',
	'M-40 560C300 500 600 600 900 520S1300 430 1500 500',
);

// Dựng sẵn thẻ ảnh của từng cặp; cặp có ảnh không dùng được thì bỏ.
$isha_slides = array();
if ( isset( $isha_data['pairs'] ) && is_array( $isha_data['pairs'] ) ) {
	foreach ( $isha_data['pairs'] as $isha_row ) {
		if ( count( $isha_slides ) >= 2 ) {
			break;
		}
		$isha_no = count( $isha_slides ) + 1;
		$isha_b  = ( is_array( $isha_row ) && isset( $isha_row['before'] ) && is_numeric( $isha_row['before'] ) ) ? (int) $isha_row['before'] : 0;
		$isha_a  = ( is_array( $isha_row ) && isset( $isha_row['after'] ) && is_numeric( $isha_row['after'] ) ) ? (int) $isha_row['after'] : 0;
		$isha_ba = $isha_text( $isha_row, 'before_alt' );
		$isha_aa = $isha_text( $isha_row, 'after_alt' );
		if ( '' === $isha_ba ) {
			/* translators: %d: số thứ tự cặp ảnh */
			$isha_ba = sprintf( __( 'Ảnh trước điều trị %d', 'isha' ), $isha_no );
		}
		if ( '' === $isha_aa ) {
			/* translators: %d: số thứ tự cặp ảnh */
			$isha_aa = sprintf( __( 'Ảnh sau điều trị %d', 'isha' ), $isha_no );
		}
		$isha_args  = array(
			'size'  => 'isha-frame',
			'sizes' => '(max-width: 900px) 46vw, 480px',
			'class' => 'isha-results__img',
		);
		$isha_img_b = isha_home_image( $isha_b, $isha_args + array( 'alt' => $isha_ba ) );
		$isha_img_a = isha_home_image( $isha_a, $isha_args + array( 'alt' => $isha_aa ) );
		if ( '' === $isha_img_b || '' === $isha_img_a ) {
			continue;
		}
		$isha_slides[] = array(
			'before'  => $isha_img_b,
			'after'   => $isha_img_a,
			'title'   => $isha_text( $isha_row, 'title' ),
			'note'    => $isha_text( $isha_row, 'note' ),
		);
	}
}

// Ghi chú chung của section (góc dưới trái): lấy ghi chú đầu tiên có chữ.
$isha_note = '';
foreach ( $isha_slides as $isha_s ) {
	if ( '' !== $isha_s['note'] ) {
		$isha_note = $isha_s['note'];
		break;
	}
}

if ( ! $isha_slides ) {
	return;
}
if ( '' === $isha_title ) {
	$isha_title = __( 'Hiệu quả liệu trình', 'isha' );
}

isha_home_section_open( 'results' );
?>
	<div class="isha-results__liner" aria-hidden="true">
		<span class="isha-results__lines"></span>
		<svg class="isha-results__flow" viewBox="0 0 1440 600" preserveAspectRatio="none" focusable="false">
			<?php foreach ( $isha_curves as $isha_k => $isha_d ) : ?>
				<path class="isha-results__flow-base" d="<?php echo esc_attr( $isha_d ); ?>"/>
				<path class="isha-results__flow-run isha-results__flow-run--<?php echo (int) $isha_k + 1; ?>" d="<?php echo esc_attr( $isha_d ); ?>" pathLength="1000"/>
			<?php endforeach; ?>
		</svg>
	</div>
	<div class="isha-wrap">
		<header class="isha-sec__head">
			<h2 id="<?php echo esc_attr( isha_home_title_id( 'results' ) ); ?>" class="isha-sec__title" data-isha-motion="heading"><?php echo esc_html( $isha_title ); ?></h2>
		</header>

		<ul class="isha-results__list" role="list" data-isha-motion="image" data-isha-inner="none">
			<?php foreach ( $isha_slides as $isha_slide ) : ?>
				<li class="isha-results__item">
					<div class="isha-results__figure">
						<div class="isha-results__frame">
							<?php if ( '' !== $isha_slide['title'] ) : ?>
								<h3 class="isha-results__title" data-isha-motion="text"><?php echo esc_html( $isha_slide['title'] ); ?></h3>
							<?php endif; ?>
							<div class="isha-results__pair">
								<div class="isha-results__half isha-results__half--before">
									<span class="isha-label isha-results__tag" data-isha-motion="text"><?php esc_html_e( 'Trước', 'isha' ); ?></span>
									<div class="isha-results__view">
										<?php echo $isha_slide['before']; // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape. ?>
									</div>
								</div>
								<span class="isha-results__divider" aria-hidden="true"></span>
								<div class="isha-results__half isha-results__half--after">
									<span class="isha-label isha-results__tag" data-isha-motion="text"><?php esc_html_e( 'Sau', 'isha' ); ?></span>
									<div class="isha-results__view">
										<?php echo $isha_slide['after']; // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape. ?>
									</div>
								</div>
							</div>
						</div>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php if ( '' !== $isha_note ) : ?>
	<p class="isha-results__note" data-isha-motion="text">* <?php echo esc_html( $isha_note ); ?></p>
<?php endif; ?>
<?php
isha_home_section_close();
