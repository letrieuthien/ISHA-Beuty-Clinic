<?php
/**
 * Hệ chuyển động "hiện khi cuộn" dùng chung toàn site (GSAP): nạp thư viện tự host, CSS/JS của hệ và cổng trong <head>.
 *
 * Hợp đồng: phần tử gắn `data-isha-motion="<loại>"` (heading, eyebrow, text, image, card, line, cta, list, stat, block, header, orbit, slide-left, slide-right, bloom) sẽ
 * hiện một lần khi cuộn tới (assets/js/isha-reveal.js). `data-isha-cue="<tên>"` thì chờ trang phát cue đó (xem isha-reveal.js). Trạng thái ẩn ban đầu nằm ở assets/css/isha-reveal.css và CHỈ có khi:
 *   - cổng ở <head> đã thêm `isha-reveal-on` (có JS, không bật giảm chuyển động), và
 *   - chưa có `isha-reveal-fail` (JS lỗi hay thư viện không tải được thì cổng thêm lớp này để hiện toàn bộ nội dung).
 * Không có JS hoặc giảm chuyển động thì không có gì bị ẩn.
 *
 * Tên "isha-reveal" vì `isha-motion.js` đã là lõi cảnh của trang chủ (window.ISHA.motion, inc/home/assets.php).
 *
 * @package ISHA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Phiên bản GSAP đang tự host ở assets/vendor/gsap/ (gsap, ScrollTrigger, SplitText, CustomEase đều miễn phí từ GSAP 3.13).
 *
 * @return string
 */
function isha_reveal_gsap_version() {
	return '3.15.1';
}

/**
 * Danh sách thư viện GSAP: handle => array( tên tệp, phụ thuộc ).
 *
 * @return array
 */
function isha_reveal_libs() {
	return array(
		'isha-gsap'              => array( 'gsap.min.js', array() ),
		'isha-gsap-scrolltrigger' => array( 'ScrollTrigger.min.js', array( 'isha-gsap' ) ),
		'isha-gsap-splittext'    => array( 'SplitText.min.js', array( 'isha-gsap' ) ),
		'isha-gsap-customease'   => array( 'CustomEase.min.js', array( 'isha-gsap' ) ),
	);
}

/**
 * Hệ có chạy ở trang này không: đủ tệp (4 thư viện + JS + CSS) và không phải chế độ chỉnh sửa (Customizer, Elementor).
 * Bộ lọc `isha_reveal_enabled` cho phép tắt theo trang.
 *
 * @return bool
 */
function isha_reveal_ready() {
	static $ready = null;

	if ( null === $ready ) {
		$ready = ! is_customize_preview() && ! isset( $_GET['elementor-preview'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc cờ chế độ xem, không ghi gì.
			&& is_file( ISHA_DIR . '/assets/js/isha-reveal.js' )
			&& is_file( ISHA_DIR . '/assets/css/isha-reveal.css' );
		if ( $ready ) {
			foreach ( isha_reveal_libs() as $lib ) {
				if ( ! is_file( ISHA_DIR . '/assets/vendor/gsap/' . $lib[0] ) ) {
					$ready = false;
					break;
				}
			}
		}
		$ready = (bool) apply_filters( 'isha_reveal_enabled', $ready );
	}

	return $ready;
}

/**
 * Nạp CSS (trong <head>, nhỏ) và JS (chân trang, defer, đúng thứ tự phụ thuộc). Phiên bản: GSAP theo số bản; tệp của theme theo filemtime().
 */
function isha_reveal_assets() {
	if ( ! isha_reveal_ready() ) {
		return;
	}

	$uri   = ISHA_URI . '/assets/vendor/gsap/';
	$args  = array(
		'in_footer' => true,
		'strategy'  => 'defer',
	);
	$deps  = array();
	foreach ( isha_reveal_libs() as $handle => $lib ) {
		wp_register_script( $handle, $uri . $lib[0], $lib[1], isha_reveal_gsap_version(), $args );
		$deps[] = $handle;
	}

	$css = ISHA_DIR . '/assets/css/isha-reveal.css';
	$js  = ISHA_DIR . '/assets/js/isha-reveal.js';
	wp_enqueue_style( 'isha-reveal', ISHA_URI . '/assets/css/isha-reveal.css', array( 'isha-main' ), (string) filemtime( $css ) );
	wp_enqueue_script( 'isha-reveal', ISHA_URI . '/assets/js/isha-reveal.js', $deps, (string) filemtime( $js ), $args );
}
add_action( 'wp_enqueue_scripts', 'isha_reveal_assets', 20 );

/**
 * Cổng trong <head>: thêm `isha-reveal-on` lên <html> để CSS giấu sẵn trạng thái ban đầu (không nháy nội dung rồi mới ẩn). Không thêm khi
 * người dùng bật giảm chuyển động. Chốt an toàn: sau window.load (400 ms) hoặc 6 giây, nếu isha-reveal.js chưa báo `ISHA.reveal.ready`
 * thì thêm `isha-reveal-fail` để hiện toàn bộ nội dung.
 */
function isha_reveal_head_gate() {
	if ( ! isha_reveal_ready() ) {
		return;
	}

	$js  = "(function(d,w){var h=d.documentElement;try{if(w.matchMedia('(prefers-reduced-motion: reduce)').matches){return;}}catch(e){}";
	$js .= "h.classList.add('isha-reveal-on');";
	$js .= "function f(){var i=w.ISHA;if(!(i&&i.reveal&&i.reveal.ready)){h.classList.add('isha-reveal-fail');}}";
	$js .= "w.addEventListener('load',function(){setTimeout(f,400);});setTimeout(f,6000);}(document,window));";

	wp_print_inline_script_tag( $js );
}
add_action( 'wp_head', 'isha_reveal_head_gate', 1 );
