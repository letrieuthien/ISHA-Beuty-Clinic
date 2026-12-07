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
 *   kính nổi và thanh chỉ mục do assets/js/space-gallery.js và assets/css/space-gallery.css). Chú thích lấy từ chú thích của ảnh trong
 *   thư viện Media. Thanh chỉ mục: thanh thumbnail dọc bên phải, bấm mở popup kính (cửa sổ mini + danh sách số và tên ảnh; tên ảnh là chú
 *   thích, thiếu thì lấy mô tả thay thế nếu là câu thật, không thì nhãn chung).
 * - Không gian khác (3/12/2026): đúng một khu vực kế tiếp (nhãn, tên, mô tả ngắn, nút "Xem chi tiết không gian"), ảnh tràn ra mép phải.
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
$isha_other    = ( isset( $isha_d['other'] ) && is_array( $isha_d['other'] ) ) ? $isha_d['other'] : array();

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

		// Tên ảnh cho thanh chỉ mục: chú thích; thiếu thì lấy mô tả thay thế nếu đó là câu thật (có khoảng trắng, không phải tên tệp).
		$isha_label = (string) $isha_photo['caption'];
		if ( '' === $isha_label && false !== strpos( trim( (string) $isha_photo['alt'] ), ' ' ) ) {
			$isha_label = trim( (string) $isha_photo['alt'] );
		}

		$isha_slides[] = array(
			'img'      => $isha_img,
			'id'       => (int) $isha_photo['id'],
			'caption'  => (string) $isha_photo['caption'],
			'label'    => $isha_label,
			'portrait' => ! empty( $isha_photo['portrait'] ),
		);
	}
	$isha_total = count( $isha_slides );
	?>
	<?php if ( $isha_total > 0 ) : ?>
		<section class="isha-sec isha-space-gallery" data-tone="day-warm" aria-labelledby="isha-space-gallery-title">
			<div class="isha-wrap">
				<header class="isha-sec__head isha-space-gallery__head">
					<p class="isha-label" data-isha-motion="eyebrow"><?php esc_html_e( 'Không gian chi tiết', 'isha' ); ?></p>
					<span class="isha-about-hero__rule isha-space-gallery__rule" aria-hidden="true"></span>
					<h2 id="isha-space-gallery-title" class="isha-sec__title" data-isha-motion="heading"><?php esc_html_e( 'Hình ảnh không gian', 'isha' ); ?></h2>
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
					<?php
					// Thanh chỉ mục (2/12/2026): thanh dọc rộng ~80px bên phải, mỗi ảnh một thumbnail; bấm thanh mở popup kính bên trái
					// (cửa sổ mini của ảnh đang chọn, danh sách số + tên ảnh). Thumbnail dùng cỡ 'thumbnail', cửa sổ mini dùng 'medium_large'.
					// JS chưa sẵn sàng thì cả khối ẩn (xem space-gallery.css); danh sách trong popup vẫn là liên kết neo thường.
					$isha_fallback = __( 'Góc không gian', 'isha' );
					?>
					<nav class="isha-space-index" aria-label="<?php esc_attr_e( 'Các góc không gian', 'isha' ); ?>" style="--n: <?php echo (int) $isha_total; ?>;">
						<div class="isha-space-index__rail">
							<svg class="isha-space-index__ring" viewBox="0 0 32 32" width="30" height="30" aria-hidden="true" focusable="false">
								<circle class="isha-space-index__ring-track" cx="16" cy="16" r="13"></circle>
								<circle class="isha-space-index__ring-arc" cx="16" cy="16" r="13" pathLength="1"></circle>
							</svg>
							<ol class="isha-space-index__list" role="list" aria-hidden="true">
								<?php foreach ( $isha_slides as $isha_k => $isha_slide ) : ?>
									<li class="isha-space-index__item" style="--i: <?php echo (int) $isha_k; ?>;">
										<span class="isha-space-index__thumb">
											<?php
											echo isha_home_image( // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape.
												$isha_slide['id'],
												array(
													'size'       => 'thumbnail',
													'sizes'      => '48px',
													'class'      => 'isha-space-index__img',
													'decorative' => true,
												)
											);
											?>
										</span>
									</li>
								<?php endforeach; ?>
							</ol>
							<span class="isha-space-index__count" aria-hidden="true">01</span>
							<button type="button" class="isha-space-index__toggle" aria-expanded="false" aria-controls="isha-space-index-panel" aria-label="<?php esc_attr_e( 'Mở danh sách ảnh không gian', 'isha' ); ?>"></button>
						</div>
						<div class="isha-space-index__panel" id="isha-space-index-panel" role="group" aria-label="<?php esc_attr_e( 'Danh sách ảnh không gian', 'isha' ); ?>">
							<div class="isha-space-index__window" style="--k: 0;" aria-hidden="true">
								<div class="isha-space-index__strip">
									<?php foreach ( $isha_slides as $isha_slide ) : ?>
										<figure class="isha-space-index__shot">
											<?php
											echo isha_home_image( // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape.
												$isha_slide['id'],
												array(
													'size'       => 'medium_large',
													'sizes'      => '360px',
													'class'      => 'isha-space-index__shot-img',
													'decorative' => true,
												)
											);
											?>
											<?php if ( '' !== $isha_slide['label'] ) : ?>
												<figcaption class="isha-space-index__shot-title"><?php echo esc_html( $isha_slide['label'] ); ?></figcaption>
											<?php endif; ?>
										</figure>
									<?php endforeach; ?>
								</div>
								<span class="isha-space-index__wcount"><?php echo esc_html( sprintf( '%02d / %02d', 1, $isha_total ) ); ?></span>
							</div>
							<ol class="isha-space-index__rows" role="list">
								<?php foreach ( $isha_slides as $isha_k => $isha_slide ) : ?>
									<?php
									$isha_no    = $isha_k + 1;
									$isha_named = '' !== $isha_slide['label'];
									$isha_name  = $isha_named ? $isha_slide['label'] : $isha_fallback;
									?>
									<li class="isha-space-index__row-item" style="--i: <?php echo (int) $isha_k; ?>;">
										<?php /* translators: 1: số thứ tự ảnh, 2: tổng số ảnh, 3: tên ảnh. */ ?>
										<a class="isha-space-index__row" href="#isha-space-slide-<?php echo (int) $isha_no; ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Ảnh %1$d / %2$d: %3$s', 'isha' ), $isha_no, $isha_total, $isha_name ) ); ?>"<?php echo $isha_named ? ' title="' . esc_attr( $isha_name ) . '"' : ''; ?>>
											<span class="isha-space-index__dot" aria-hidden="true"></span>
											<span class="isha-space-index__num" aria-hidden="true"><?php echo esc_html( sprintf( '%02d', $isha_no ) ); ?></span>
											<span class="isha-space-index__name" aria-hidden="true"><?php echo esc_html( $isha_name ); ?></span>
											<span class="isha-space-index__prog" aria-hidden="true"><i></i></span>
										</a>
									</li>
								<?php endforeach; ?>
							</ol>
						</div>
					</nav>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php
	// Không gian khác (3/12/2026): đúng một khu vực kế tiếp. Ảnh tràn ra mép phải màn hình. Ảnh là liên kết phụ, không vào thứ tự Tab
	// (nút "Xem chi tiết không gian" là liên kết chính). Thiếu ảnh thì khối chỉ còn chữ.
	$isha_other_img  = '';
	$isha_other_url  = '';
	$isha_other_desc = '';
	if ( ! empty( $isha_other ) ) {
		$isha_other_img  = isha_home_image(
			(int) $isha_other['image'],
			array(
				'size'       => 'isha-hero',
				'sizes'      => '(max-width: 900px) 100vw, 60vw',
				'class'      => 'isha-space-more__img',
				'decorative' => true,
			)
		);
		$isha_other_url  = (string) $isha_other['url'];
		$isha_other_desc = '' !== (string) $isha_other['summary'] ? (string) $isha_other['summary'] : (string) $isha_other['subtitle'];
	}
	?>
	<?php if ( ! empty( $isha_other ) ) : ?>
		<section class="isha-sec isha-space-more<?php echo '' === $isha_other_img ? ' isha-space-more--text' : ''; ?>" data-tone="afternoon" aria-labelledby="isha-space-more-eyebrow isha-space-more-title">
			<div class="isha-space-more__grid">
				<div class="isha-space-more__body">
					<p id="isha-space-more-eyebrow" class="isha-label isha-space-more__eyebrow" data-isha-motion="eyebrow"><?php esc_html_e( 'Khám phá không gian khác', 'isha' ); ?></p>
					<h2 id="isha-space-more-title" class="isha-space-more__title" data-isha-motion="heading"><?php echo esc_html( (string) $isha_other['title'] ); ?></h2>
					<?php if ( '' !== $isha_other_desc ) : ?>
						<p class="isha-space-more__desc" data-isha-motion="text"><?php echo esc_html( $isha_other_desc ); ?></p>
					<?php endif; ?>
					<p class="isha-space-more__action" data-isha-motion="cta"><a class="isha-btn isha-btn--ghost" href="<?php echo esc_url( $isha_other_url ); ?>"><?php esc_html_e( 'Xem chi tiết không gian', 'isha' ); ?></a></p>
				</div>
				<?php if ( '' !== $isha_other_img ) : ?>
					<a class="isha-space-more__media" href="<?php echo esc_url( $isha_other_url ); ?>" tabindex="-1" aria-hidden="true" data-isha-motion="image" data-isha-inner="none">
						<?php echo $isha_other_img; // phpcs:ignore WordPress.Security.EscapeOutput -- isha_home_image() trả thẻ <img> đã escape. ?>
					</a>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
