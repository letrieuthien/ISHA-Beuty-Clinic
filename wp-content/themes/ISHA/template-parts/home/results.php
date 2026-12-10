<?php
/**
 * Section Hiệu quả liệu trình (results) của trang chủ: tiêu đề của section, ĐÚNG 2 ảnh. Mỗi ảnh là MỘT ảnh ghép sẵn do khách cung cấp
 * (ảnh trước bên trái, ảnh sau bên phải), không có tiêu đề riêng. Không băng chuyền; ghi chú miễn trừ dùng chung cho section.
 *
 * Dữ liệu: $args là isha_home_data( 'results' ): title, note, pairs (image, image_alt). Giá trị thô, template tự escape.
 * Alt lấy từ Thư viện phương tiện, trống thì "Hiệu quả liệu trình n: ảnh trước và sau điều trị".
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

// Dựng sẵn khung của từng case; case không có ảnh dùng được thì bỏ.
$isha_slides = array();
if ( isset( $isha_data['pairs'] ) && is_array( $isha_data['pairs'] ) ) {
	foreach ( $isha_data['pairs'] as $isha_row ) {
		if ( count( $isha_slides ) >= 2 ) {
			break;
		}
		$isha_no  = count( $isha_slides ) + 1;
		$isha_id  = ( is_array( $isha_row ) && isset( $isha_row['image'] ) && is_numeric( $isha_row['image'] ) ) ? (int) $isha_row['image'] : 0;
		$isha_alt = $isha_text( $isha_row, 'image_alt' );
		if ( '' === $isha_alt ) {
			/* translators: %d: số thứ tự ảnh */
			$isha_alt = sprintf( __( 'Hiệu quả liệu trình %d: ảnh trước và sau điều trị', 'isha' ), $isha_no );
		}
		$isha_img = isha_home_image(
			$isha_id,
			array(
				'size'  => 'full',
				'sizes' => '(max-width: 900px) 92vw, 46vw',
				'class' => 'isha-results__img',
				'alt'   => $isha_alt,
			)
		);
		if ( '' === $isha_img ) {
			continue;
		}
		// Ảnh đầu bên trái trượt vào từ trái, ảnh sau bên phải trượt từ phải (loại hiệu ứng của isha-reveal).
		$isha_slides[] = array(
			'image'  => $isha_img,
			'motion' => empty( $isha_slides ) ? 'slide-left' : 'slide-right',
		);
	}
}

// Ghi chú chung của section (góc dưới trái), nhập một lần ở ô Ghi chú của section.
$isha_note = $isha_text( $isha_data, 'note' );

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
	<span class="isha-results__sun" aria-hidden="true" data-isha-motion="bloom"><span class="isha-results__sun-ray"></span></span>
	<div class="isha-wrap">
		<header class="isha-sec__head">
			<h2 id="<?php echo esc_attr( isha_home_title_id( 'results' ) ); ?>" class="isha-sec__title" data-isha-motion="heading"><?php echo esc_html( $isha_title ); ?></h2>
		</header>

		<ul class="isha-results__list" role="list">
			<?php foreach ( $isha_slides as $isha_slide ) : ?>
				<li class="isha-results__item" data-isha-motion="<?php echo esc_attr( $isha_slide['motion'] ); ?>">
					<div class="isha-results__figure">
						<div class="isha-results__frame">
							<div class="isha-results__view">
								<?php echo $isha_slide['image']; // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape. ?>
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
