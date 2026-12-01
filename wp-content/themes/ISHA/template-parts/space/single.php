<?php
/**
 * Markup trang chi tiết bài Không gian ISHA (single-isha_space.php), phong cách trang Giới thiệu:
 *
 * - Hero dùng chung (template-parts/about/hero.php): nhãn là liên kết về trang Không gian ISHA, tên bài, tiêu đề nhỏ, ảnh nền là ảnh ngang
 *   đầu tiên của bộ ảnh (không có thì nền tối với mặt trời vàng kim). Có ảnh nền thì hero cuộn mở như trang danh sách (cuộn xuống: mặt trời
 *   nở ra, lớp phủ tan, chữ trôi xuống góc trái dưới).
 * - Giới thiệu (template-parts/about/section.php): ảnh đại diện 4:5 trong khung vàng kim lệch, mô tả ngắn in nghiêng, nội dung bài.
 * - Hình ảnh không gian (2/12/2026): đầu mục (nhãn, tiêu đề, số khung ảnh) trên nền sáng, rồi gallery toàn màn hình kiểu rèm ghim
 *   (mỗi ảnh một tấm cao đúng một màn hình, tấm sau trượt lên phủ tấm trước, ảnh đứng yên theo khung nhìn như nền cố định; viên mô tả
 *   kính nổi và thanh chỉ báo do assets/js/space-gallery.js và assets/css/space-gallery.css). Chú thích lấy từ chú thích của ảnh trong
 *   thư viện Media.
 * - Không gian khác: tối đa 3 thẻ (ảnh 4:5, tên, tiêu đề nhỏ) và liên kết về trang danh sách.
 * Khối nào thiếu dữ liệu thì bỏ hẳn.
 *
 * Dữ liệu: `$args` = isha_space_single_data( WP_Post ).
 *
 * @package ISHA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$isha_d        = ( isset( $args ) && is_array( $args ) ) ? $args : array();
$isha_hero     = ( isset( $isha_d['hero'] ) && is_array( $isha_d['hero'] ) ) ? $isha_d['hero'] : array();
$isha_intro    = ( isset( $isha_d['intro'] ) && is_array( $isha_d['intro'] ) ) ? $isha_d['intro'] : array();
$isha_gallery  = ( isset( $isha_d['gallery'] ) && is_array( $isha_d['gallery'] ) ) ? $isha_d['gallery'] : array();
$isha_others   = ( isset( $isha_d['others'] ) && is_array( $isha_d['others'] ) ) ? $isha_d['others'] : array();
$isha_list_url = ( isset( $isha_d['list_url'] ) && is_string( $isha_d['list_url'] ) ) ? $isha_d['list_url'] : '';

$isha_hero['title_id'] = 'isha-space-title';
$isha_hero['scrub']    = true; // Hero cuộn mở như trang danh sách (1/12/2026); bài không có ảnh nền ngang thì hero.php giữ hero tĩnh.
$isha_has_intro       = ( ! empty( $isha_intro['content'] ) || ! empty( $isha_intro['subtitle'] ) || ! empty( $isha_intro['image'] ) );
?>
<div class="isha-home isha-about isha-space-page isha-space-page--single">
	<?php
	get_template_part( 'template-parts/about/hero', null, $isha_hero );

	if ( $isha_has_intro ) {
		get_template_part(
			'template-parts/about/section',
			null,
			array(
				'section'  => $isha_intro,
				'position' => 0,
				'filtered' => true,
				'label'    => __( 'Giới thiệu không gian', 'isha' ),
			)
		);
	}
	?>

	<?php
	// Hình ảnh không gian: dựng trước từng tấm để đếm đúng (ảnh hỏng bị bỏ) và đánh số "01 / 05".
	$isha_slides = array();
	foreach ( $isha_gallery as $isha_photo ) {
		$isha_img = isha_home_image(
			(int) $isha_photo['id'],
			array(
				'size'       => 'full',
				'sizes'      => '100vw',
				'class'      => 'isha-space-stage__img',
				'alt'        => (string) $isha_photo['alt'],
				'decorative' => '' === (string) $isha_photo['alt'],
				'loading'    => empty( $isha_slides ) ? 'eager' : 'lazy',
			)
		);
		if ( '' === $isha_img ) {
			continue;
		}
		$isha_slides[] = array(
			'img'      => $isha_img,
			'caption'  => (string) $isha_photo['caption'],
			'portrait' => ! empty( $isha_photo['portrait'] ),
		);
	}
	$isha_total = count( $isha_slides );
	?>
	<?php if ( $isha_total > 0 ) : ?>
		<section class="isha-sec isha-space-gallery" data-tone="day-warm" aria-labelledby="isha-space-gallery-title">
			<div class="isha-wrap">
				<header class="isha-sec__head isha-space-gallery__head">
					<p class="isha-label"><?php esc_html_e( 'Không gian chi tiết', 'isha' ); ?></p>
					<span class="isha-about-hero__rule isha-space-gallery__rule" aria-hidden="true"></span>
					<h2 id="isha-space-gallery-title" class="isha-sec__title"><?php esc_html_e( 'Hình ảnh không gian', 'isha' ); ?></h2>
				</header>
			</div>
			<div class="isha-space-stage" data-isha-space-stage>
				<ol class="isha-space-stage__list" role="list">
					<?php foreach ( $isha_slides as $isha_k => $isha_slide ) : ?>
						<?php
						$isha_no    = $isha_k + 1;
						$isha_count = sprintf( '%02d / %02d', $isha_no, $isha_total );
						?>
						<li id="isha-space-slide-<?php echo (int) $isha_no; ?>" class="isha-space-stage__slide<?php echo $isha_slide['portrait'] ? ' is-portrait' : ''; ?>" style="--slide-index: <?php echo (int) $isha_no; ?>;" data-isha-slide>
							<figure class="isha-space-stage__figure">
								<div class="isha-space-stage__media">
									<?php echo $isha_slide['img']; // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape. ?>
								</div>
								<span class="isha-space-stage__dim" aria-hidden="true"></span>
								<figcaption class="isha-space-caption<?php echo '' === $isha_slide['caption'] ? ' isha-space-caption--bare' : ''; ?>">
									<span class="isha-space-caption__num"><?php echo esc_html( $isha_count ); ?></span>
									<?php if ( '' !== $isha_slide['caption'] ) : ?>
										<span class="isha-space-caption__text"><?php echo esc_html( $isha_slide['caption'] ); ?></span>
									<?php endif; ?>
								</figcaption>
							</figure>
						</li>
					<?php endforeach; ?>
				</ol>
				<?php if ( $isha_total > 1 ) : ?>
					<nav class="isha-space-index" aria-label="<?php esc_attr_e( 'Các góc không gian', 'isha' ); ?>">
						<ol class="isha-space-index__list" role="list">
							<?php for ( $isha_n = 1; $isha_n <= $isha_total; $isha_n++ ) : ?>
								<li>
									<?php /* translators: 1: số thứ tự ảnh, 2: tổng số ảnh. */ ?>
									<a class="isha-space-index__link" href="#isha-space-slide-<?php echo (int) $isha_n; ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Ảnh %1$d / %2$d', 'isha' ), $isha_n, $isha_total ) ); ?>"><span class="isha-space-index__bar" aria-hidden="true"></span></a>
								</li>
							<?php endfor; ?>
						</ol>
					</nav>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $isha_others ) : ?>
		<section class="isha-sec isha-space-more" data-tone="afternoon" aria-labelledby="isha-space-more-title">
			<div class="isha-wrap">
				<header class="isha-sec__head">
					<h2 id="isha-space-more-title" class="isha-sec__title"><?php esc_html_e( 'Không gian khác', 'isha' ); ?></h2>
				</header>
				<ul class="isha-space-more__list" role="list">
					<?php foreach ( $isha_others as $isha_other ) : ?>
						<?php
						$isha_other_img = isha_home_image(
							(int) $isha_other['image'],
							array(
								'size'       => 'isha-frame',
								'sizes'      => '(max-width: 700px) 80vw, 30vw',
								'class'      => 'isha-space-more__img',
								'decorative' => true,
							)
						);
						?>
						<li class="isha-space-more__item">
							<a class="isha-space-more__card" href="<?php echo esc_url( (string) $isha_other['url'] ); ?>">
								<span class="isha-space-more__frame isha-r-45">
									<?php
									if ( '' !== $isha_other_img ) {
										echo $isha_other_img; // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape.
									}
									?>
								</span>
								<span class="isha-space-more__name"><?php echo esc_html( (string) $isha_other['title'] ); ?></span>
								<?php if ( '' !== (string) $isha_other['subtitle'] ) : ?>
									<span class="isha-space-more__sub"><?php echo esc_html( (string) $isha_other['subtitle'] ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( '' !== $isha_list_url ) : ?>
					<p class="isha-space-more__all"><a class="isha-link" href="<?php echo esc_url( $isha_list_url ); ?>"><?php esc_html_e( 'Xem tất cả không gian', 'isha' ); ?></a></p>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
