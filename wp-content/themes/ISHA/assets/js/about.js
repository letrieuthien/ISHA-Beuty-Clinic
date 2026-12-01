/**
 * Trang Giới thiệu ISHA: about.js (docs/home-architecture.md mục 16). IIFE ES5; ISHA.motion là phụ thuộc mềm.
 * Việc: video nền hero (khi có; không phát khi giảm chuyển động hoặc tiết kiệm dữ liệu), hero cuộn mở của trang Không gian ISHA (cảnh ghim: mặt trời
 * nở ra, lớp phủ ảnh tan, chữ trôi xuống góc trái dưới), section hiện dần khi vào khung nhìn, ảnh phóng nhẹ theo cuộn.
 */
( function () {
	'use strict';

	var win = window, doc = document;
	var ISHA = win.ISHA = win.ISHA || {};

	// NodeList thành mảng.
	function all( root, sel ) {
		return Array.prototype.slice.call( root.querySelectorAll( sel ) );
	}

	// Báo lỗi của một khối lên console.
	function report( name, err ) {
		if ( win.console && win.console.error ) {
			win.console.error( '[ISHA.about] ' + name, err );
		}
	}

	// Giảm chuyển động đang bật?
	function reduced() {
		return !! ( win.matchMedia && win.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}

	// Gọi fn một lần khi el vào khung nhìn (lõi chuyển động nếu có, không thì IntersectionObserver; không có cả hai thì gọi ngay).
	function once( el, fn, motion ) {
		var io;

		if ( motion ) {
			motion.inView( el, fn, { once: true, threshold: 0.18 } );
			return;
		}
		if ( ! win.IntersectionObserver ) {
			fn();
			return;
		}
		io = new win.IntersectionObserver( function ( entries ) {
			entries.forEach( function ( en ) {
				if ( en.isIntersecting ) {
					io.disconnect();
					fn();
				}
			} );
		}, { threshold: 0.18 } );
		io.observe( el );
	}

	// Video nền hero: bản dọc cho điện thoại dọc, mờ dần vào khi phát; tab ẩn thì dừng. Giảm chuyển động hoặc tiết kiệm dữ liệu: giữ ảnh.
	function heroVideo( root ) {
		var video = root.querySelector( '.isha-about-hero__video' ), conn = win.navigator.connection, portrait, src;

		// Phát video, bỏ qua lỗi khi trình duyệt chặn tự phát (ảnh vẫn hiện).
		function play() {
			var pr;
			try {
				pr = video.play();
			} catch ( err ) {
				pr = null;
			}
			if ( pr && pr.catch ) {
				pr.catch( function () {} );
			}
		}

		if ( ! video || reduced() || ( conn && conn.saveData ) ) {
			return;
		}
		portrait = !! ( win.matchMedia && win.matchMedia( '(max-width: 900px) and (orientation: portrait)' ).matches );
		src = video.getAttribute( portrait ? 'data-src-mobile' : 'data-src' ) || video.getAttribute( 'data-src' );
		if ( ! src ) {
			return;
		}
		video.muted = true;
		video.hidden = false;
		video.addEventListener( 'playing', function () {
			video.classList.add( 'is-playing' );
		} );
		video.setAttribute( 'src', src );
		play();
		doc.addEventListener( 'visibilitychange', function () {
			if ( doc.hidden ) {
				video.pause();
			} else {
				play();
			}
		} );
	}

	// Section chưa vào khung nhìn lúc tải thì ẩn (.is-pre) rồi hiện dần một lần khi vào; section đã thấy sẵn giữ nguyên.
	function reveal( root, motion ) {
		var vh = win.innerHeight || doc.documentElement.clientHeight || 0;

		if ( reduced() ) {
			return;
		}
		all( root, '.isha-about-sec' ).forEach( function ( sec ) {
			if ( sec.getBoundingClientRect().top < vh * 0.85 ) {
				return;
			}
			sec.classList.add( 'is-pre' );
			once( sec, function () {
				sec.classList.remove( 'is-pre' );
			}, motion );
		} );
	}

	// Ảnh của section phóng 1,08 về 1 theo cuộn (như ảnh chân dung của section Founder); chế độ gọn hoặc giảm chuyển động thì đứng yên.
	function dolly( root, motion ) {
		var inOut = motion.ease && 'function' === typeof motion.ease.inOut ? motion.ease.inOut : function ( t ) {
			return t;
		};

		all( root, '.isha-about-sec' ).forEach( function ( sec ) {
			var img = sec.querySelector( '.isha-about-sec__frame .isha-img' );

			if ( ! img ) {
				return;
			}
			motion.scene( sec, {
				update: function ( p, state ) {
					var s = state.compact || state.reduced ? 1 : 1 + 0.08 * ( 1 - inOut( motion.seg( p, 0.05, 0.55 ) ) );

					img.style.transform = s > 1.0005 ? 'scale(' + s.toFixed( 4 ) + ')' : '';
				}
			} );
		} );
	}

	// Hero cuộn mở (trang Không gian ISHA, 1/12/2026; about.css khối "Hero cuộn mở"). Cảnh ghim: hero là track, stage dính đỉnh, p chạy 0..1 theo
	// cuộn. Một tiến độ e (cùng một đường easing) điều khiển cả ba việc nên tốc độ luôn bằng nhau: (1) vòng tròn mặt trời nở tới khi tràn khỏi
	// màn hình; (2) lớp phủ ảnh tan từ 0,90 về 0 (lớp tối chân hero hiện dần bù lại); (3) nhãn, tiêu đề, vạch, mô tả trôi xuống góc trái dưới
	// và nhỏ lại. Chỉ ghi translate, scale (thuộc tính riêng, không đè @keyframes nhập cảnh) và opacity. Chế độ gọn hoặc giảm chuyển động: không
	// ghim, xoá mọi style đã ghi (hero tĩnh).
	var SCRUB_HOLD = 0.9;                   // p tới mức này thì e = 1; phần track còn lại là đoạn dừng ở khung cuối trước khi hero cuộn đi
	var SCRUB_TITLE_K = 0.5, SCRUB_LEAD_K = 0.8;   // tỉ lệ cỡ chữ ở khung cuối (nhãn và vạch giữ nguyên)
	var SCRUB_SUN_PEAK = 0.55;              // độ đậm tối đa của vòng tròn lúc đang nở (lớp phủ tan nên vòng cần rõ hơn mức tĩnh)

	function heroScrub( root, motion ) {
		var hero = root.querySelector( '.isha-about-hero--scrub' ), stage, inner, sun, veil, scrim, title, lead, items, geo = null, scn = null;
		var veilOp = 0.9, sunOp = 0.3;
		var inOut = motion.ease && 'function' === typeof motion.ease.inOut ? motion.ease.inOut : function ( t ) {
			return t;
		};

		if ( ! hero || ! win.CSS || ! win.CSS.supports || ! win.CSS.supports( 'translate', '0px 0px' ) || ! win.CSS.supports( 'overflow', 'clip' ) ) {
			return;
		}
		stage = hero.querySelector( '.isha-about-hero__stage' );
		inner = hero.querySelector( '.isha-about-hero__inner' );
		sun = hero.querySelector( '.isha-about-hero__sun' );
		if ( ! stage || ! inner || ! sun ) {
			return;
		}
		veil = hero.querySelector( '.isha-about-hero__veil' );
		scrim = hero.querySelector( '.isha-about-hero__scrim' );
		title = inner.querySelector( '.isha-about-hero__title' );
		lead = inner.querySelector( '.isha-about-hero__lead' );
		items = [
			{ el: inner.querySelector( '.isha-about-hero__eyebrow' ), k: 1 },
			{ el: title, k: SCRUB_TITLE_K },
			{ el: inner.querySelector( '.isha-about-hero__rule' ), k: 1 },
			{ el: lead, k: SCRUB_LEAD_K }
		].filter( function ( it ) {
			return !! it.el;
		} );
		// Giá trị tĩnh trong CSS (đọc một lần, trước khi ghi style nào): lớp phủ 0,90, vòng tròn 0,3 (có ảnh) hoặc 0,4.
		veilOp = veil ? parseFloat( win.getComputedStyle( veil ).opacity ) || veilOp : veilOp;
		sunOp = parseFloat( win.getComputedStyle( hero ).getPropertyValue( '--sun-op' ) ) || sunOp;

		// Tiêu đề và mô tả canh trái nên hộp phải vừa khít dòng dài nhất (không thì chữ lệch trái so với tâm lúc còn ở giữa, và xuống góc trái
		// thì không thẳng mép với nhãn): đo từng dòng bằng Range trên nút chữ `text` (mặc định chính el).
		function fit( el, text ) {
			var range, rects, w = 0, i, keep;

			if ( ! el ) {
				return;
			}
			keep = el.style.scale;
			el.style.width = '';
			el.style.scale = '';
			range = doc.createRange();
			range.selectNodeContents( text || el );
			rects = range.getClientRects();
			for ( i = 0; i < rects.length; i++ ) {
				w = Math.max( w, rects[ i ].width );
			}
			if ( w > 0 && w < el.offsetWidth ) {
				el.style.width = ( Math.ceil( w ) + 2 ) + 'px';
			}
			el.style.scale = keep;
		}

		// Đo bố cục ở khung đầu (offset* không tính transform nên đo được cả khi đang giữa chừng): vị trí và cỡ từng khối chữ, vị trí đích ở
		// góc trái dưới (mép trái theo khung nội dung, mép dưới theo đệm dưới của stage), cỡ nở cuối của vòng tròn (phủ tới góc xa nhất).
		function measure() {
			var cs, st, w, h, left, bottom, gap, y, i, it, d, cx, cy, r;

			if ( ! stage.offsetHeight || 'sticky' !== win.getComputedStyle( stage ).position ) {
				geo = null;
				return false;
			}
			fit( title, title && title.querySelector( '.isha-about-hero__name' ) );
			fit( lead );
			cs = win.getComputedStyle( inner );
			st = win.getComputedStyle( stage );
			w = stage.clientWidth;
			h = stage.clientHeight;
			left = inner.offsetLeft + ( parseFloat( cs.paddingLeft ) || 0 );
			bottom = h - ( parseFloat( st.paddingBottom ) || 56 );
			gap = Math.round( ( parseFloat( cs.rowGap ) || 24 ) * 0.55 );
			y = bottom;
			for ( i = items.length - 1; i >= 0; i-- ) {
				it = items[ i ];
				it.x = inner.offsetLeft + it.el.offsetLeft;
				it.y = inner.offsetTop + it.el.offsetTop;
				it.w = it.el.offsetWidth;
				it.h = it.el.offsetHeight;
				y -= it.h * it.k;
				it.tx = ( left + it.w * it.k / 2 ) - ( it.x + it.w / 2 );
				it.ty = ( y + it.h * it.k / 2 ) - ( it.y + it.h / 2 );
				y -= gap;
			}
			d = sun.offsetWidth;
			cx = sun.offsetLeft + d / 2;
			cy = sun.offsetTop + sun.offsetHeight / 2;
			r = Math.sqrt( Math.pow( Math.max( cx, w - cx ), 2 ) + Math.pow( Math.max( cy, h - cy ), 2 ) );
			geo = { sun: d > 0 ? Math.max( 1, 2 * r * 1.04 / d ) : 1 };
			return true;
		}

		// Xoá mọi style đã ghi: hero về trạng thái tĩnh của CSS.
		function reset() {
			items.forEach( function ( it ) {
				it.el.style.translate = '';
				it.el.style.scale = '';
			} );
			if ( title ) {
				title.style.width = '';
			}
			if ( lead ) {
				lead.style.width = '';
			}
			sun.style.scale = '';
			sun.style.opacity = '';
			if ( veil ) {
				veil.style.opacity = '';
			}
			if ( scrim ) {
				scrim.style.opacity = '';
			}
		}

		// Vẽ tiến độ e (0..1).
		function draw( e ) {
			var grow = motion.seg( e, 0, 0.3 ), fade = motion.seg( e, 0.7, 1 );

			items.forEach( function ( it ) {
				it.el.style.translate = ( it.tx * e ).toFixed( 2 ) + 'px ' + ( it.ty * e ).toFixed( 2 ) + 'px';
				it.el.style.scale = ( 1 + ( it.k - 1 ) * e ).toFixed( 4 );
			} );
			sun.style.scale = ( 1 + ( geo.sun - 1 ) * e ).toFixed( 4 );
			sun.style.opacity = ( ( sunOp + ( SCRUB_SUN_PEAK - sunOp ) * grow ) * ( 1 - fade ) ).toFixed( 3 );
			if ( veil ) {
				veil.style.opacity = ( veilOp * ( 1 - e ) ).toFixed( 3 );
			}
			if ( scrim ) {
				scrim.style.opacity = ( 0.88 * e ).toFixed( 3 );
			}
		}

		// Đo lại (đổi cỡ khung, font tải xong, đổi chế độ) rồi vẽ lại theo p hiện tại.
		function remeasure() {
			if ( measure() && scn ) {
				scn.refresh();
			}
		}

		hero.classList.add( 'is-scrub' );
		scn = motion.scene( hero, {
			pin: true,
			compact: function () {},
			update: function ( p, state ) {
				if ( state.compact || state.reduced || ( ! geo && ! measure() ) ) {
					reset();
					return;
				}
				draw( inOut( motion.seg( p, 0, SCRUB_HOLD ) ) );
			}
		} );
		motion.on( 'compact', function ( compact ) {
			if ( compact ) {
				geo = null;
				reset();
			} else {
				remeasure();
			}
		} );
		motion.on( 'reduced', function ( reduced ) {
			if ( reduced ) {
				geo = null;
				reset();
			} else {
				remeasure();
			}
		} );
		motion.on( 'resize', remeasure );
		if ( win.ResizeObserver ) {
			new win.ResizeObserver( remeasure ).observe( inner );
		}
		if ( doc.fonts && doc.fonts.ready ) {
			doc.fonts.ready.then( remeasure );
		}
	}

	// Khởi chạy khi DOM sẵn sàng; lõi chuyển động không có thì vẫn có video và hiện dần (IntersectionObserver).
	function boot() {
		var root = doc.querySelector( '.isha-about' ), motion = ISHA.motion && ISHA.motion.started ? ISHA.motion : null;

		if ( ! root ) {
			return;
		}
		try {
			heroVideo( root );
		} catch ( err ) {
			report( 'video', err );
		}
		if ( motion ) {
			try {
				heroScrub( root, motion );
			} catch ( err3 ) {
				report( 'hero', err3 );
			}
		}
		try {
			reveal( root, motion );
			if ( motion ) {
				dolly( root, motion );
			}
		} catch ( err2 ) {
			report( 'motion', err2 );
		}
	}

	if ( 'loading' === doc.readyState ) {
		doc.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
