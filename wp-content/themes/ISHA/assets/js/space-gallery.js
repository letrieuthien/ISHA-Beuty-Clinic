/**
 * Gallery toàn màn hình của bài Không gian ISHA (2/12/2026): space-gallery.js. IIFE ES5, không thư viện, không phụ thuộc isha-motion.
 *
 * Markup: template-parts/space/single.php, `[data-isha-space-stage]` > ol.isha-space-stage__list > li[data-isha-slide] (sticky bằng CSS) và
 * nav.isha-space-index. Ảnh là position: fixed trong khung cắt của tấm (parallax "nền cố định" do trình duyệt xử lý, xem space-gallery.css);
 * CSS tự đứng được khi không có JS. JS chỉ thêm các chuyển động chậm, có thời lượng (làm mượt theo hằng số thời gian, không giật theo từng nấc cuộn):
 * - Tấm bị đè phía sau lùi sâu (thu nhỏ, dịch lên nhẹ, tối nhẹ); ảnh trôi nhẹ khi đã ghim; ảnh dọc trên desktop quét từ trần xuống sàn.
 * - Tấm lần đầu hiện ra (is-seen): ảnh thu từ 1.1 về 1 (CSS transition).
 * - Viên mô tả nổi (.isha-space-float, dựng ở đây): một viên duy nhất ngoài khung ảnh, đứng yên ở góc dưới trái; khi tấm đang xem (is-active) đổi thì
 *   nội dung (số, mô tả) trượt ra và trượt vào. Cuộn tới tấm cuối thì viên đi theo tấm cuối lên (sticky trong CSS, không cần JS).
 * - Thanh chỉ báo cạnh phải (hiện khi đang ở trong section, bấm để cuộn tới ảnh).
 * Chỉ ghi transform/opacity, một lần đọc layout mỗi khung hình. Giảm chuyển động: không chạy gì ngoài thanh chỉ báo.
 */
( function () {
	'use strict';

	var win = window, doc = document, html = doc.documentElement;

	var DRIFT = 0.25;          // ảnh trôi nhẹ khi đã ghim: tỉ lệ của phần ảnh dư (slack) ở desktop; gọn dùng DRIFT_COMPACT
	var DRIFT_COMPACT = 0.25;
	var SLACK = 0.09;          // phần ảnh dư mỗi phía, theo chiều cao khung nhìn (khớp top: -9vh / height: 118vh của CSS)
	var SLACK_COMPACT = 0.07;  // và ở chế độ gọn (top: -7vh / height: 114vh)
	var DEPTH_SCALE = 0.06;    // tấm bị đè thu từ 1 xuống 0.94
	var DEPTH_LIFT = 0.03;     // và dịch lên 3% chiều cao khung nhìn
	var DEPTH_DIM = 0.28;      // lớp tối mỏng tối đa
	var TAU_DEPTH = 0.16;      // hằng số thời gian làm mượt (giây): lùi sâu
	var TAU_DRIFT = 0.22;      // trôi nhẹ và quét ảnh dọc
	var EPS = 0.002;

	// NodeList thành mảng.
	function all( root, sel ) {
		return Array.prototype.slice.call( root.querySelectorAll( sel ) );
	}

	// Kẹp v vào [a, b].
	function clamp( v, a, b ) {
		return v < a ? a : ( v > b ? b : v );
	}

	// Số có hai chữ số: 1 thành "01".
	function pad( v ) {
		return v < 10 ? '0' + v : String( v );
	}

	// Thêm hoặc bỏ một class.
	function flag( el, name, on ) {
		if ( on ) {
			el.classList.add( name );
		} else {
			el.classList.remove( name );
		}
	}

	// Nghe thay đổi của media query (Safari cũ chỉ có addListener).
	function listen( mq, fn ) {
		if ( mq.addEventListener ) {
			mq.addEventListener( 'change', fn );
		} else if ( mq.addListener ) {
			mq.addListener( fn );
		}
	}

	// Báo lỗi của một khối lên console.
	function report( name, err ) {
		if ( win.console && win.console.error ) {
			win.console.error( '[ISHA.space] ' + name, err );
		}
	}

	function init( root ) {
		var list = root.querySelector( '.isha-space-stage__list' );
		var slides = all( root, '[data-isha-slide]' );
		var navEl = root.querySelector( '.isha-space-index' );
		var links = navEl ? all( navEl, '.isha-space-index__link' ) : [];
		var mqCompact = win.matchMedia( '(max-width: 900px), (max-height: 560px)' );
		var mqReduced = win.matchMedia( '(prefers-reduced-motion: reduce)' );
		var n = slides.length, items, vh = 0, slideH = 0, pitch = 0, active = -1, navOn = false, live = false, queued = false, lastT = 0, io, resizeTimer = 0;

		if ( ! list || ! n ) {
			return;
		}

		items = slides.map( function ( el ) {
			return {
				el: el,
				img: el.querySelector( '.isha-space-stage__img' ),
				dim: el.querySelector( '.isha-space-stage__dim' ),
				portrait: el.classList.contains( 'is-portrait' ),
				sweep: false,
				travel: 0,
				seen: false,
				dr: 0,    // độ lùi sâu đang hiển thị (đuổi theo mục tiêu)
				yr: 0,    // độ dịch dọc (px) của ảnh đang hiển thị
				w: '',    // transform đã ghi
				o: -1,    // opacity lớp tối đã ghi
				near: false
			};
		} );

		// Viên mô tả nổi: một viên duy nhất ngoài khung ảnh (vị trí và việc đi theo tấm cuối do CSS: .isha-space-float là lớp phủ sticky). Ở đây chỉ
		// dựng viên và đổi nội dung theo tấm đang xem: nội dung cũ trượt ra, đổi chữ lúc đã mờ, nội dung mới trượt vào theo chiều cuộn.
		var floater = doc.createElement( 'div' ), pill, pNum, pText, shown = -1, want = 0, swapTimer = 0;

		floater.className = 'isha-space-float';
		floater.setAttribute( 'aria-hidden', 'true' );
		floater.innerHTML = '<div class="isha-space-caption isha-space-caption--float"><span class="isha-space-caption__num"></span><span class="isha-space-caption__text"></span></div>';
		root.insertBefore( floater, root.firstChild );
		pill = floater.firstChild;
		pNum = pill.firstChild;
		pText = pill.lastChild;

		// Mô tả của tấm k (lấy từ figcaption của tấm, '' nếu ảnh không có chú thích).
		function captionOf( k ) {
			var t = slides[ k ].querySelector( '.isha-space-caption__text' );

			return t ? t.textContent.replace( /\s+/g, ' ' ).trim() : '';
		}

		// Điền nội dung của tấm k vào viên nổi.
		function render( k ) {
			var txt = captionOf( k );

			pNum.textContent = pad( k + 1 ) + ' / ' + pad( n );
			pText.textContent = txt;
			pText.hidden = ! txt;
			flag( pill, 'isha-space-caption--bare', ! txt );
		}

		// Đổi sang tấm k có hiệu ứng (gộp các lần đổi liên tiếp: lần đổi cuối thắng).
		function swap( k ) {
			want = k;
			if ( shown < 0 ) {
				render( k );
				shown = k;
				return;
			}
			if ( k === shown || swapTimer ) {
				return;
			}
			pill.style.setProperty( '--dir', k > shown ? '1' : '-1' );
			pill.classList.add( 'is-out' );
			swapTimer = win.setTimeout( function () {
				swapTimer = 0;
				shown = want;
				render( want );
				pill.classList.add( 'is-pre' );
				pill.classList.remove( 'is-out' );
				void pill.offsetWidth; // chốt vị trí "chuẩn bị vào" trước khi thả transition
				pill.classList.remove( 'is-pre' );
			}, 240 );
		}

		// Ảnh dọc trên desktop (đang chạy hiệu ứng): quét từ trần xuống sàn bằng dịch chuyển.
		function sweepOn( it ) {
			return live && it.portrait && ! mqCompact.matches && !! it.img;
		}

		// Đo lại kích thước (khi đổi cỡ, đổi chế độ, ảnh tải xong).
		function measure() {
			var mb = 0;

			vh = win.innerHeight || html.clientHeight;
			slideH = slides[ 0 ].offsetHeight || vh;
			if ( win.getComputedStyle ) {
				mb = parseFloat( win.getComputedStyle( slides[ 0 ] ).marginBottom ) || 0;
			}
			pitch = slideH + mb;
			items.forEach( function ( it ) {
				it.travel = it.sweep && it.img ? Math.max( 0, it.img.offsetHeight - vh ) : 0;
			} );
		}

		// Xoá mọi giá trị JS đã ghi (giảm chuyển động, hoặc ra khỏi chế độ chạy).
		function reset() {
			items.forEach( function ( it ) {
				if ( it.img ) {
					it.img.style.transform = '';
				}
				if ( it.dim ) {
					it.dim.style.opacity = '';
				}
				it.dr = 0;
				it.yr = 0;
				it.w = '';
				it.o = -1;
			} );
		}

		// Áp chế độ theo media query: chạy hiệu ứng hay tĩnh; ảnh dọc quét hay phủ kín.
		function applyMode() {
			live = ! mqReduced.matches;
			flag( root, 'is-live', live );
			items.forEach( function ( it ) {
				it.sweep = sweepOn( it );
				flag( it.el, 'is-sweep', it.sweep );
			} );
			reset();
			measure();
			schedule();
		}

		// Cập nhật tấm đang xem và thanh chỉ báo.
		function setActive( idx ) {
			if ( idx === active ) {
				return;
			}
			active = idx;
			items.forEach( function ( it, k ) {
				flag( it.el, 'is-active', k === idx );
			} );
			links.forEach( function ( a, k ) {
				flag( a, 'is-current', k === idx );
				if ( k === idx ) {
					a.setAttribute( 'aria-current', 'true' );
				} else {
					a.removeAttribute( 'aria-current' );
				}
			} );
			swap( idx );
		}

		// Một khung hình: đọc layout một lần (getBoundingClientRect của danh sách), phần còn lại là số học và ghi transform/opacity.
		function frame( now ) {
			var base, rect, on, idx, k, it, top, depth, target, dt, kd, ky, slack, drift, busy = false, s, y, w, o;

			queued = false;
			dt = lastT ? clamp( ( now - lastT ) / 1000, 0.001, 0.1 ) : 0.016;
			lastT = now;
			kd = 1 - Math.exp( -dt / TAU_DEPTH );
			ky = 1 - Math.exp( -dt / TAU_DRIFT );

			base = list.getBoundingClientRect().top;
			idx = clamp( Math.floor( ( vh * 0.5 - base ) / pitch ), 0, n - 1 );
			setActive( idx );

			if ( navEl ) {
				rect = root.getBoundingClientRect();
				on = rect.top < vh * 0.5 && rect.bottom > vh * 0.5;
				if ( on !== navOn ) {
					navOn = on;
					flag( navEl, 'is-on', on );
				}
			}

			if ( ! live ) {
				lastT = 0;
				return;
			}
			slack = ( mqCompact.matches ? SLACK_COMPACT : SLACK ) * vh;
			drift = ( mqCompact.matches ? DRIFT_COMPACT : DRIFT ) * slack;

			for ( k = 0; k < n; k++ ) {
				it = items[ k ];
				top = base + k * pitch; // vị trí tự nhiên (trước khi bị ghim) của tấm k so với khung nhìn

				// Lần đầu hiện ra: CSS chạy chuyển cảnh vào (ảnh thu về 1).
				if ( ! it.seen && top < vh * 0.92 ) {
					it.seen = true;
					it.el.classList.add( 'is-seen' );
				}

				if ( Math.abs( k - idx ) <= 1 ) {
					if ( ! it.near ) {
						it.near = true;
						it.el.classList.add( 'is-near' );
					}
				} else if ( it.near ) {
					it.near = false;
					it.el.classList.remove( 'is-near' );
				}

				// Lùi sâu: tấm k + 1 trượt từ đáy lên che tấm k; giá trị hiển thị đuổi theo mục tiêu nên có thời lượng.
				depth = k < n - 1 ? clamp( 1 - ( top + pitch ) / vh, 0, 1 ) : 0;
				it.dr += ( depth - it.dr ) * kd;
				if ( Math.abs( depth - it.dr ) < EPS ) {
					it.dr = depth;
				} else {
					busy = true;
				}

				// Dịch dọc của ảnh (ảnh đã đứng yên theo khung nhìn nhờ position: fixed): ảnh ngang trôi nhẹ xuống khi đã ghim và bị tấm sau phủ dần;
				// ảnh dọc desktop quét từ trần xuống sàn.
				if ( it.sweep ) {
					target = -it.travel * clamp( ( 0.5 * vh - top ) / ( 0.5 * vh + pitch ), 0, 1 );
				} else {
					target = drift * clamp( -top / pitch, 0, 1 );
				}
				it.yr += ( target - it.yr ) * ky;
				if ( Math.abs( target - it.yr ) < 0.15 ) {
					it.yr = target;
				} else {
					busy = true;
				}

				if ( it.img ) {
					y = it.yr - DEPTH_LIFT * vh * it.dr;
					s = it.sweep ? 1 : 1 - DEPTH_SCALE * it.dr;
					w = 'translate3d(0,' + y.toFixed( 2 ) + 'px,0)' + ( s < 1 ? ' scale(' + s.toFixed( 4 ) + ')' : '' );
					if ( w !== it.w ) {
						it.w = w;
						it.img.style.transform = w;
					}
				}
				if ( it.dim ) {
					o = Math.round( DEPTH_DIM * it.dr * 1000 ) / 1000;
					if ( o !== it.o ) {
						it.o = o;
						it.dim.style.opacity = o > 0 ? String( o ) : '';
					}
				}
			}

			if ( busy ) {
				schedule();
			} else {
				lastT = 0;
			}
		}

		// Xếp một khung hình vào rAF (gộp nhiều sự kiện cuộn).
		function schedule() {
			if ( queued ) {
				return;
			}
			queued = true;
			win.requestAnimationFrame( frame );
		}

		// Nhận dạng ảnh dọc theo kích thước thật (PHP đã đặt sẵn theo metadata để không nhảy bố cục).
		items.forEach( function ( it ) {
			var img = it.img;

			function check() {
				if ( ! img.naturalWidth ) {
					return;
				}
				it.portrait = img.naturalHeight > img.naturalWidth;
				flag( it.el, 'is-portrait', it.portrait );
				it.sweep = sweepOn( it );
				flag( it.el, 'is-sweep', it.sweep );
				measure();
				schedule();
			}

			if ( ! img ) {
				return;
			}
			if ( img.complete ) {
				check();
			}
			img.addEventListener( 'load', check );
		} );

		// Thanh chỉ báo: bấm một vạch cuộn tới đúng ảnh (vị trí tự nhiên của tấm k là lúc nó vừa được ghim).
		links.forEach( function ( a, k ) {
			a.addEventListener( 'click', function ( e ) {
				var y = ( win.pageYOffset || html.scrollTop ) + list.getBoundingClientRect().top + k * pitch;

				e.preventDefault();
				try {
					win.scrollTo( { top: y, behavior: live ? 'smooth' : 'auto' } );
				} catch ( err ) {
					win.scrollTo( 0, y );
				}
			} );
		} );

		if ( win.IntersectionObserver ) {
			io = new win.IntersectionObserver( function () {
				schedule();
			}, { rootMargin: '100% 0px 100% 0px' } );
			io.observe( root );
		}
		win.addEventListener( 'scroll', schedule, { passive: true } );
		win.addEventListener( 'resize', function () {
			win.clearTimeout( resizeTimer );
			resizeTimer = win.setTimeout( function () {
				applyMode();
			}, 120 );
		} );
		listen( mqCompact, applyMode );
		listen( mqReduced, applyMode );

		applyMode();
		root.classList.add( 'is-ready' );
	}

	function boot() {
		all( doc, '[data-isha-space-stage]' ).forEach( function ( root ) {
			try {
				init( root );
			} catch ( err ) {
				report( 'init', err );
			}
		} );
	}

	if ( ! win.requestAnimationFrame || ! win.matchMedia ) {
		return;
	}
	if ( 'loading' === doc.readyState ) {
		doc.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
