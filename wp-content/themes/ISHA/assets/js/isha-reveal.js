/**
 * Hệ "hiện khi cuộn" ISHA (GSAP 3.15: ScrollTrigger, SplitText, CustomEase). ES5, không jQuery. Nạp ở mọi trang (inc/reveal.php).
 * Không phải isha-motion.js: tệp đó là lõi cảnh cuộn của trang chủ (window.ISHA.motion) và vẫn chạy song song, không xung đột
 * (hệ này không ghim, không đổi bố cục, không chạm vào phần tử mà cảnh của trang chủ đang điều khiển).
 *
 * Hợp đồng markup: gắn data-isha-motion="<loại>" lên phần tử. Mỗi phần tử hiện MỘT LẦN khi cuộn tới (once: true).
 *   heading  SplitText tách dòng, mỗi dòng trong mặt nạ, yPercent 105 -> 0 (1,1 giây, so le 0,09 giây).
 *   eyebrow  trượt ngang nhẹ và giãn chữ nhẹ (0,85 giây).
 *   text     hiện êm, nối nhịp sau tiêu đề (y 20 -> 0, 0,9 giây).
 *   image    rèm clip-path inset(10% 0 0 0) -> inset(0%), ảnh bên trong thu 1,12 -> 1 (1,15 và 1,3 giây). data-isha-inner="none": bỏ thu ảnh.
 *   card     theo lô (ScrollTrigger.batch), so le 0,12 giây (0,95 giây).
 *   list     các con trực tiếp hiện lần lượt (0,95 giây, so le 0,1 giây).
 *   line     đường kẻ vẽ ngang scaleX 0 -> 1 (1 giây); data-isha-origin="center" | "right" (mặc định left).
 *   cta      nút nổi êm cuối nhịp (scale 0,96 -> 1, 0,85 giây); đặt lên nút hoặc lên khối chứa nút.
 *   stat     số liệu: như text kèm thu nhẹ. block: khối bất kỳ (hiện êm).
 *   header   thanh header: logo, menu, cụm công cụ hiện lần lượt khi tải trang (không chờ cuộn).
 *   orbit    khung tròn logo (Đối tác): mờ vào và thu nhẹ 0,94 -> 1 (1,2 giây). Không chạm các lớp bên trong (vòng xoay do home.js).
 *   slide-left  khối trượt vào từ trái (x -64 -> 0 px, mờ vào, 2 giây); dùng cho ảnh bên trái của một cặp (Hiệu quả liệu trình).
 *   slide-right như slide-left nhưng từ phải.
 *   bloom       nở từ tâm (thu 0,2 -> 1, mờ vào, 2,2 giây). Đặt lên lớp trang trí; lớp bên trong xoay bằng CSS nên không ghi transform của lớp này.
 * Cue (data-isha-cue="<tên>"): phần tử chỉ diễn khi trang phát cue đó: document.dispatchEvent( new CustomEvent( 'isha:reveal-cue',
 * { detail: { name: '<tên>' } } ) ). Cue đã phát rồi thì phần tử đăng ký sau cũng diễn ngay. Dùng khi thời điểm vào khung nhìn không
 * đoán được từ vị trí cuộn (Không gian: chữ đầu section hiện khi rèm mở, home.js). Không có cue thì dùng ScrollTrigger như thường.
 * Thuộc tính tuỳ chọn: data-isha-delay (giây, cộng thêm), data-isha-start (vị trí ScrollTrigger), data-isha-parallax="<%>" (ảnh trôi nhẹ theo cuộn,
 * scrub: 1; không dùng chung với image).
 *
 * Mốc theo theme: chế độ gọn (max-width: 900px), (max-height: 560px) thu biên độ dịch chuyển còn 70%, KHÔNG tắt hiệu ứng. Giảm chuyển động
 * (prefers-reduced-motion: reduce): không dựng gì, nội dung hiện tĩnh. Mọi thứ nằm trong gsap.matchMedia() nên đổi chế độ thì dựng lại.
 * Màn chờ Cánh cửa, intro trang chủ và khoá mở đầu của trang Chính sách: mọi lần hiện chờ tới khi các lớp đó gỡ (html.isha-preloader-on,
 * isha-intro-on, isha-ps-lock). Lỗi bất kỳ thì thêm html.isha-reveal-fail để CSS hiện toàn bộ nội dung.
 */
( function ( win, doc ) {
	'use strict';

	var html = doc.documentElement;
	var gsap = win.gsap, ST = win.ScrollTrigger, Split = win.SplitText, CE = win.CustomEase;
	var EASE = 'expo.out';
	var CLEAR = 'opacity,transform,transformOrigin,clipPath,letterSpacing';
	var MQ = { ok: '(prefers-reduced-motion: no-preference)', compact: '(max-width: 900px), (max-height: 560px)' };

	// Biên độ và nhịp từng loại (giây). from và to là thuộc tính GSAP; x, y và scale co theo hệ số biên độ ở chế độ gọn.
	var FX = {
		eyebrow: { from: { opacity: 0, x: -18 }, to: { opacity: 1, x: 0 }, dur: 0.85, delay: 0, stagger: 0.1, track: true },
		text: { from: { opacity: 0, y: 20 }, to: { opacity: 1, y: 0 }, dur: 0.9, delay: 0.2, stagger: 0.09 },
		block: { from: { opacity: 0, y: 28 }, to: { opacity: 1, y: 0 }, dur: 1, delay: 0.1, stagger: 0.1 },
		stat: { from: { opacity: 0, y: 18, scale: 0.94 }, to: { opacity: 1, y: 0, scale: 1 }, dur: 1, delay: 0.1, stagger: 0.12 },
		line: { from: { scaleX: 0 }, to: { scaleX: 1 }, dur: 1, delay: 0.25, stagger: 0.1, origin: true },
		cta: { from: { opacity: 0, scale: 0.96, y: 10 }, to: { opacity: 1, scale: 1, y: 0 }, dur: 0.85, delay: 0.4, stagger: 0.12 },
		card: { from: { opacity: 0, y: 36 }, to: { opacity: 1, y: 0 }, dur: 0.95, delay: 0, stagger: 0.12 },
		orbit: { from: { opacity: 0, scale: 0.94 }, to: { opacity: 1, scale: 1 }, dur: 1.2, delay: 0, stagger: 0 },
		'slide-left': { from: { opacity: 0, x: -64 }, to: { opacity: 1, x: 0 }, dur: 2, delay: 0, stagger: 0 },
		'slide-right': { from: { opacity: 0, x: 64 }, to: { opacity: 1, x: 0 }, dur: 2, delay: 0, stagger: 0 },
		bloom: { from: { opacity: 0, scale: 0.2 }, to: { opacity: 1, scale: 1 }, dur: 2.2, delay: 0.1, stagger: 0 }
	};
	var BATCH = [ 'eyebrow', 'text', 'block', 'stat', 'line', 'cta', 'card', 'orbit', 'slide-left', 'slide-right', 'bloom' ];

	var mm = null, cur = null, kills = [], held = [];
	var gateQ = [], gateOpen = false, gateTimer = 0, gateObs = null;
	var refreshTimer = 0, started = false;
	var epoch = 0, cues = {}, cueWait = {};   // epoch: số lần dựng lại (việc chờ cue của lần cũ bị bỏ qua); cues: cue đã phát; cueWait: việc đang chờ cue.

	win.ISHA = win.ISHA || {};
	if ( win.ISHA.reveal && win.ISHA.reveal.ready ) {
		return;
	}
	if ( ! gsap || ! ST || ! Split || ! win.matchMedia ) {
		return;   // thiếu thư viện: cổng <head> thêm isha-reveal-fail sau khi trang tải xong.
	}

	gsap.registerPlugin( ST, Split );
	if ( CE ) {
		gsap.registerPlugin( CE );
		try {
			CE.create( 'ishaSilk', '0.22,1,0.36,1' );   // cùng đường cong --isha-ease-cine của theme.
			EASE = 'ishaSilk';
		} catch ( err ) {
			EASE = 'expo.out';
		}
	}
	if ( ST.config ) {
		ST.config( { ignoreMobileResize: true } );   // thanh địa chỉ điện thoại co giãn không làm tính lại vị trí.
	}

	// Cue từ trang (home.js, khối space): phát một lần; việc đang chờ cue đó được chạy ngay.
	doc.addEventListener( 'isha:reveal-cue', function ( e ) {
		var name = e && e.detail ? e.detail.name : '';

		if ( ! name || cues[ name ] ) {
			return;
		}
		cues[ name ] = true;
		( cueWait[ name ] || [] ).forEach( function ( go ) {
			go();
		} );
		cueWait[ name ] = [];
	} );

	function toArray( list ) {
		return Array.prototype.slice.call( list || [] );
	}

	// Sao chép nông một đối tượng.
	function copy( src ) {
		var out = {}, k;

		for ( k in src ) {
			if ( Object.prototype.hasOwnProperty.call( src, k ) ) {
				out[ k ] = src[ k ];
			}
		}
		return out;
	}

	// Co biên độ dịch chuyển (x, y, scale) theo hệ số s ở chế độ gọn.
	function ampl( from, s ) {
		var out = copy( from );

		if ( out.x ) {
			out.x *= s;
		}
		if ( out.y ) {
			out.y *= s;
		}
		if ( undefined !== out.scale ) {
			out.scale = 1 - ( 1 - out.scale ) * s;
		}
		return out;
	}

	// Số giây trễ thêm ghi trên phần tử (data-isha-delay).
	function extra( node ) {
		var host = node && node.closest ? node.closest( '[data-isha-delay]' ) : null, d = host ? parseFloat( host.getAttribute( 'data-isha-delay' ) ) : 0;

		return isNaN( d ) ? 0 : d;
	}

	// Loại hiệu ứng của phần tử; loại lạ coi là block.
	function typeOf( el ) {
		var v = ( el.getAttribute( 'data-isha-motion' ) || '' ).toLowerCase().replace( /\s+/g, '' );

		if ( 'heading' === v || 'image' === v || 'list' === v || 'header' === v || FX[ v ] ) {
			return v;
		}
		return 'block';
	}

	// Phần tử thật sự chuyển động: cta nằm trên khối chứa nút thì là các nút bên trong; list là các con trực tiếp.
	function targetsOf( el, type ) {
		var found;

		if ( 'list' === type ) {
			return toArray( el.children );
		}
		if ( 'cta' === type && ! el.matches( 'a, button, .isha-btn, .btn' ) ) {
			found = el.querySelectorAll( '.isha-btn, .btn, a, button' );
			return found.length ? toArray( found ) : [ el ];
		}
		return [ el ];
	}

	// Ảnh bên trong của khối image (để thu 1,12 -> 1 hoặc trôi parallax); null khi tắt hoặc khối chính là ảnh.
	function innerOf( el ) {
		if ( 'none' === el.getAttribute( 'data-isha-inner' ) || el.matches( 'img, video' ) ) {
			return null;
		}
		return el.querySelector( 'img, video' );
	}

	// Gốc biến đổi của đường kẻ.
	function originOf( el ) {
		var v = el.getAttribute( 'data-isha-origin' );

		return 'center' === v ? '50% 50%' : ( 'right' === v ? '100% 50%' : '0% 50%' );
	}

	// Vị trí ScrollTrigger: sớm hơn ở chế độ gọn để không cuộn trúng khoảng trắng. clamp() kẹp mốc trong tầm cuộn được: phần tử sát đáy trang
	// (bản quyền ở footer) không bao giờ lên tới 88% khung nhìn nên nếu không kẹp sẽ ẩn mãi.
	function startFor( el, compact ) {
		return el.getAttribute( 'data-isha-start' ) || ( compact ? 'clamp(top 92%)' : 'clamp(top 88%)' );
	}

	// Phần tử đã nằm hẳn phía trên khung nhìn (tải lại giữa trang, nhảy neo): hiện luôn, không diễn.
	function isAbove( el ) {
		return ( win.pageYOffset || html.scrollTop || 0 ) > 0 && el.getBoundingClientRect().bottom < -60;
	}

	// ---- Cổng chờ: màn chờ, intro, khoá mở đầu ---------------------------------------------------------------------------------

	function gateShut() {
		var c = html.classList;

		return c.contains( 'isha-preloader-on' ) || c.contains( 'isha-intro-on' ) || c.contains( 'isha-ps-lock' );
	}

	function openGate() {
		var q;

		if ( gateOpen ) {
			return;
		}
		gateOpen = true;
		win.clearTimeout( gateTimer );
		if ( gateObs ) {
			gateObs.disconnect();
		}
		q = gateQ;
		gateQ = [];
		q.forEach( function ( fn ) {
			fn();
		} );
	}

	// Chạy fn khi các lớp phủ mở đầu đã gỡ; trong ngữ cảnh GSAP (ctx) để đổi chế độ thì tự dọn.
	function laterIn( ctx, fn ) {
		function run() {
			if ( ctx && ctx.add ) {
				ctx.add( fn );
			} else {
				fn();
			}
		}
		if ( gateOpen ) {
			run();
		} else {
			gateQ.push( run );
		}
	}

	// Chạy fn khi các lớp phủ mở đầu đã gỡ, trong ngữ cảnh GSAP hiện tại.
	function later( fn ) {
		laterIn( cur, fn );
	}

	// Chạy fn khi cue `name` được phát (data-isha-cue). Cue đã phát thì chạy ngay; việc của lần dựng cũ (epoch khác) bị bỏ qua.
	function whenCue( name, fn ) {
		var ctx = cur, e = epoch;

		function go() {
			if ( e === epoch ) {
				laterIn( ctx, fn );
			}
		}
		if ( cues[ name ] ) {
			go();
		} else {
			( cueWait[ name ] = cueWait[ name ] || [] ).push( go );
		}
	}

	// Phần tử đã nằm trong vùng kích hoạt lúc dựng (đầu trang, mép trên đã qua mốc startFor): diễn ngay. ScrollTrigger chỉ báo khi cuộn VƯỢT
	// mốc, mà mốc kẹp clamp() về 0 thì cuộn tới 0 là dừng: không có gì vượt, nên phần tử này sẽ không bao giờ hiện nếu để ScrollTrigger lo.
	function inRange( el, compact ) {
		if ( el.getAttribute( 'data-isha-start' ) ) {
			return false;
		}
		return el.getBoundingClientRect().top < win.innerHeight * ( compact ? 0.92 : 0.88 );
	}

	// Đăng ký diễn cho một phần tử: theo cue nếu có data-isha-cue, đã trong vùng kích hoạt thì diễn ngay, không thì theo ScrollTrigger.
	function arm( el, compact, fn ) {
		var cue = el.getAttribute( 'data-isha-cue' );

		if ( cue ) {
			whenCue( cue, fn );
			return;
		}
		if ( inRange( el, compact ) ) {
			later( fn );
			return;
		}
		kills.push( ST.create( {
			trigger: el,
			start: startFor( el, compact ),
			once: true,
			onEnter: function () {
				later( fn );
			}
		} ) );
	}

	function initGate() {
		if ( ! gateShut() ) {
			gateOpen = true;
			return;
		}
		if ( win.MutationObserver ) {
			gateObs = new win.MutationObserver( function () {
				if ( ! gateShut() ) {
					openGate();
				}
			} );
			gateObs.observe( html, { attributes: true, attributeFilter: [ 'class' ] } );
		}
		gateTimer = win.setTimeout( openGate, 6000 );   // chốt chống kẹt, dài hơn 4 giây tối đa của màn chờ
	}

	// ---- Trạng thái đầu và cuối ------------------------------------------------------------------------------------------------

	// Đặt trạng thái đầu cho các phần tử chuyển động, tắt transition CSS của chúng (không thì CSS làm mượt đè lên GSAP).
	function hold( ts, vars ) {
		ts.forEach( function ( t ) {
			t.style.transition = 'none';
			held.push( t );
		} );
		gsap.set( ts, vars );
	}

	// Chốt trạng thái cuối: xoá style GSAP đã đặt (CSS của phần tử tự lo từ đây), gắn data-isha-done.
	function finish( el, type ) {
		var ts = targetsOf( el, type );

		gsap.set( ts, { clearProps: CLEAR } );
		ts.forEach( function ( t ) {
			t.style.removeProperty( 'transition' );
		} );
		el.setAttribute( 'data-isha-ready', '' );
		el.setAttribute( 'data-isha-done', '' );
	}

	// ---- Dựng từng loại --------------------------------------------------------------------------------------------------------

	// Các loại theo lô: eyebrow, text, block, stat, line, cta, card, orbit. Phần tử có data-isha-cue diễn riêng theo cue (arm), còn lại theo lô ScrollTrigger.
	function buildBatch( type, els, compact ) {
		var fx = FX[ type ], from = ampl( fx.from, compact ? 0.7 : 1 ), plain = [], cued = [];

		els.forEach( function ( el ) {
			var vars = copy( from );

			if ( fx.origin ) {
				vars.transformOrigin = originOf( el );
			}
			if ( fx.track ) {
				// Chữ nhãn giãn nhẹ: bắt đầu hẹp hơn 0,04em rồi về đúng khoảng cách của CSS.
				vars.letterSpacing = function ( i, t ) {
					var cs = win.getComputedStyle( t ), size = parseFloat( cs.fontSize ) || 16, ls = parseFloat( cs.letterSpacing );

					ls = isNaN( ls ) ? 0 : ls;
					t._ishaLS = ls;
					return ( ls - 0.04 * size ) + 'px';
				};
			}
			hold( targetsOf( el, type ), vars );
			el.setAttribute( 'data-isha-ready', '' );
			( el.getAttribute( 'data-isha-cue' ) ? cued : plain ).push( el );
		} );

		// Chạy một lô đã vào khung nhìn (hoặc đã có cue): các phần tử của lô hiện cùng nhịp so le.
		function play( batch ) {
			later( function () {
				var ts = [], vars = copy( fx.to );

				batch.forEach( function ( el ) {
					ts = ts.concat( targetsOf( el, type ) );
				} );
				vars.duration = fx.dur;
				vars.ease = EASE;
				vars.overwrite = 'auto';
				vars.delay = function ( i, t ) {
					return fx.delay + i * fx.stagger + extra( t );
				};
				if ( fx.track ) {
					vars.letterSpacing = function ( i, t ) {
						return ( t._ishaLS || 0 ) + 'px';
					};
				}
				vars.onComplete = function () {
					batch.forEach( function ( el ) {
						finish( el, type );
					} );
				};
				gsap.to( ts, vars );
			} );
		}

		var now = plain.filter( function ( el ) {
			return inRange( el, compact );
		} );
		var rest = plain.filter( function ( el ) {
			return ! inRange( el, compact );
		} );

		if ( now.length ) {
			play( now );   // đã trong vùng kích hoạt lúc dựng (đầu trang): diễn ngay, xem inRange
		}
		if ( rest.length ) {
			kills = kills.concat( ST.batch( rest, {
				start: function ( self ) {
					return startFor( self.trigger, compact );
				},
				once: true,
				interval: 0.12,
				batchMax: 8,
				onEnter: play
			} ) );
		}
		cued.forEach( function ( el ) {
			arm( el, compact, function () {
				play( [ el ] );
			} );
		} );
	}

	// Các dòng đang hiển thị của phần tử: mỗi dòng là chuỗi ký tự bỏ khoảng trắng, nhóm theo toạ độ từng ký tự (dùng được cả trước và sau
	// khi SplitText tách dòng, vì mỗi dòng sau khi tách là một khối nằm dưới dòng trước).
	function lineChars( el ) {
		var out = [], walker = doc.createTreeWalker( el, 4 ), rg = doc.createRange(), top = null, txt = '', node, i, r, ch;

		while ( ( node = walker.nextNode() ) ) {
			for ( i = 0; i < node.nodeValue.length; i++ ) {
				ch = node.nodeValue.charAt( i );
				if ( /\s/.test( ch ) ) {
					continue;
				}
				rg.setStart( node, i );
				rg.setEnd( node, i + 1 );
				r = rg.getClientRects()[ 0 ];
				if ( ! r ) {
					continue;
				}
				if ( null !== top && r.top > top + r.height * 0.5 ) {
					out.push( txt );
					txt = '';
				}
				if ( '' === txt ) {
					top = r.top;
				}
				txt += ch;
			}
		}
		if ( txt ) {
			out.push( txt );
		}
		return out;
	}

	// Tiêu đề: SplitText tách dòng trong mặt nạ, dòng trượt lên từ dưới mặt nạ. autoSplit tách lại khi đổi bề rộng hay khi font về.
	function buildHeading( el, compact ) {
		var played = false, tween = null, split = null, natural = lineChars( el );

		if ( ! el.textContent.replace( /\s+/g, '' ) ) {
			finish( el, 'heading' );
			return;
		}
		split = Split.create( el, {
			type: 'lines',
			mask: 'lines',
			linesClass: 'isha-line',
			autoSplit: true,
			aria: 'auto',
			onSplit: function ( self ) {
				if ( played ) {
					return;   // đã hiện: dòng mới tách ở trạng thái cuối.
				}
				gsap.set( self.lines, { yPercent: 105 } );
				tween = gsap.to( self.lines, {
					yPercent: 0,
					duration: 1.1,
					stagger: 0.09,
					ease: EASE,
					paused: true,
					onComplete: function () {
						split.revert();   // trả đúng markup gốc (dễ đọc cho trình đọc màn hình và TranslatePress)
						finish( el, 'heading' );
					}
				} );
				return tween;
			}
		} );
		// SplitText đo dòng bằng thuật toán ngắt thường, còn phần tử dùng text-wrap: pretty (đoạn trích dài) có thể ngắt khác khi revert: chữ
		// giật dòng ở cuối hiệu ứng. Dòng sau khi tách khác dòng tự nhiên thì bỏ tách dòng, cả khối hiện như loại text.
		if ( natural.join( '|' ) !== lineChars( el ).join( '|' ) ) {
			split.revert();
			buildBatch( 'text', [ el ], compact );
			return;
		}
		el.setAttribute( 'data-isha-ready', '' );
		arm( el, compact, function () {
			played = true;
			if ( tween ) {
				tween.delay( extra( el ) ).play();
			} else {
				finish( el, 'heading' );
			}
		} );
	}

	// Ảnh: rèm clip-path mở lên kèm mờ vào, ảnh bên trong thu về 1.
	function buildImage( el, compact ) {
		var inner = el.hasAttribute( 'data-isha-parallax' ) ? null : innerOf( el ), cut = compact ? '7%' : '10%';

		hold( [ el ], { opacity: 0, clipPath: 'inset(' + cut + ' 0% 0% 0%)' } );
		if ( inner ) {
			inner.style.transition = 'none';
			held.push( inner );
			gsap.set( inner, { scale: compact ? 1.08 : 1.12 } );
		}
		el.setAttribute( 'data-isha-ready', '' );

		// arm() thay cho ScrollTrigger trực tiếp: phần tử đã trong vùng kích hoạt lúc dựng (đầu trang) cũng diễn (xem inRange).
		arm( el, compact, function () {
			var tl = gsap.timeline( {
				delay: extra( el ),
				onComplete: function () {
					finish( el, 'image' );
					if ( inner ) {
						gsap.set( inner, { clearProps: 'transform' } );
						inner.style.removeProperty( 'transition' );
					}
				}
			} );

			tl.to( el, { opacity: 1, duration: 0.8, ease: 'power1.out' }, 0 );
			tl.to( el, { clipPath: 'inset(0% 0% 0% 0%)', duration: 1.15, ease: EASE }, 0 );
			if ( inner ) {
				tl.to( inner, { scale: 1, duration: 1.3, ease: EASE }, 0 );
			}
		} );
	}

	// Danh sách: các con trực tiếp hiện lần lượt.
	function buildList( el, compact ) {
		var kids = targetsOf( el, 'list' );

		if ( ! kids.length ) {
			finish( el, 'list' );
			return;
		}
		hold( kids, ampl( { opacity: 0, y: 26 }, compact ? 0.7 : 1 ) );
		el.setAttribute( 'data-isha-ready', '' );
		arm( el, compact, function () {
			gsap.to( kids, {
				opacity: 1,
				y: 0,
				duration: 0.95,
				ease: EASE,
				stagger: 0.1,
				delay: 0.05 + extra( el ),
				onComplete: function () {
					finish( el, 'list' );
				}
			} );
		} );
	}

	// Header: logo, các mục menu (chỉ khi menu nằm trên thanh), cụm công cụ hiện lần lượt khi tải trang. Chỉ chạm các cụm bên trong,
	// không chạm thanh kính (cố định, có blur) và không chạm nút Đặt lịch (có hiệu ứng nam châm riêng).
	function buildHeader( el, compact ) {
		var ts = [ el.querySelector( '.site-branding' ) ];

		if ( ! compact ) {
			ts = ts.concat( toArray( el.querySelectorAll( '.primary-menu > li' ) ) );
		}
		ts.push( el.querySelector( '.site-header__tools' ) );
		ts = ts.filter( Boolean );
		hold( ts, { opacity: 0, y: compact ? -8 : -14 } );
		el.setAttribute( 'data-isha-ready', '' );
		later( function () {
			gsap.to( ts, {
				opacity: 1,
				y: 0,
				duration: 0.9,
				ease: EASE,
				stagger: 0.07,
				delay: 0.1,
				onComplete: function () {
					gsap.set( ts, { clearProps: CLEAR } );
					ts.forEach( function ( t ) {
						t.style.removeProperty( 'transition' );
					} );
					el.setAttribute( 'data-isha-done', '' );
				}
			} );
		} );
	}

	// Ảnh trọng điểm trôi nhẹ theo cuộn (scrub: 1). Ảnh phóng sẵn đủ để biên độ không lộ mép.
	function buildParallax( compact ) {
		toArray( doc.querySelectorAll( '[data-isha-parallax]' ) ).forEach( function ( el ) {
			var inner = innerOf( el ), p = parseFloat( el.getAttribute( 'data-isha-parallax' ) ) || 5, scale, tween;

			if ( ! inner ) {
				return;
			}
			p = compact ? p * 0.6 : p;
			scale = 1 + p * 0.02 + 0.01;
			tween = gsap.fromTo( inner, { yPercent: -p, scale: scale }, {
				yPercent: p,
				scale: scale,
				ease: 'none',
				scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: 1 }
			} );
			if ( tween.scrollTrigger ) {
				kills.push( tween.scrollTrigger );
			}
		} );
	}

	// Phần tử đã hiện sẵn (nằm trên khung nhìn): đánh dấu xong, không diễn.
	function complete( el, type ) {
		if ( 'heading' === type || 'image' === type || 'header' === type ) {
			el.setAttribute( 'data-isha-ready', '' );
			el.setAttribute( 'data-isha-done', '' );
		} else {
			finish( el, type );
		}
	}

	// ---- Dựng toàn trang theo chế độ -------------------------------------------------------------------------------------------

	function build( context, compact ) {
		var groups = {};

		epoch++;   // lần dựng mới: việc chờ cue của lần trước không chạy nữa
		cur = context;
		toArray( doc.querySelectorAll( '[data-isha-motion]' ) ).forEach( function ( el ) {
			var type = typeOf( el );

			if ( el.hasAttribute( 'data-isha-done' ) ) {
				return;
			}
			if ( 'header' !== type && isAbove( el ) ) {
				complete( el, type );
				return;
			}
			( groups[ type ] = groups[ type ] || [] ).push( el );
		} );

		( groups.header || [] ).forEach( function ( el ) {
			buildHeader( el, compact );
		} );
		BATCH.forEach( function ( type ) {
			if ( groups[ type ] && groups[ type ].length ) {
				buildBatch( type, groups[ type ], compact );
			}
		} );
		( groups.list || [] ).forEach( function ( el ) {
			buildList( el, compact );
		} );
		( groups.image || [] ).forEach( function ( el ) {
			buildImage( el, compact );
		} );
		( groups.heading || [] ).forEach( function ( el ) {
			buildHeading( el, compact );
		} );
		buildParallax( compact );
	}

	// Dọn khi đổi chế độ: giết trigger, trả transition, bỏ dấu "đã chuẩn bị" của phần tử chưa hiện (dựng lại sẽ đặt lại).
	function cleanup() {
		kills.forEach( function ( k ) {
			try {
				k.kill();
			} catch ( err ) {}
		} );
		kills = [];
		held.forEach( function ( t ) {
			t.style.removeProperty( 'transition' );
		} );
		held = [];
		toArray( doc.querySelectorAll( '[data-isha-ready]:not([data-isha-done])' ) ).forEach( function ( el ) {
			el.removeAttribute( 'data-isha-ready' );
		} );
	}

	// Lỗi: hiện toàn bộ nội dung (CSS bỏ trạng thái ẩn khi có isha-reveal-fail), trả mọi style GSAP.
	function fail( err ) {
		html.classList.add( 'isha-reveal-fail' );
		try {
			if ( mm ) {
				mm.revert();
			}
		} catch ( e ) {}
		if ( win.console ) {
			win.console.error( '[ISHA.reveal]', err );
		}
	}

	// Tính lại vị trí trigger (gộp nhiều lần gọi): sau font, sau ảnh tải xong, sau window.load.
	function refreshSoon() {
		win.clearTimeout( refreshTimer );
		refreshTimer = win.setTimeout( function () {
			ST.refresh();
		}, 150 );
	}

	// Chờ font tiêu đề và đoạn văn về (tối đa 2,5 giây) để SplitText đo dòng đúng.
	function whenFonts( cb ) {
		var done = false;

		function go() {
			if ( ! done ) {
				done = true;
				cb();
			}
		}
		win.setTimeout( go, 2500 );
		if ( doc.fonts && doc.fonts.load && win.Promise ) {
			win.Promise.all( [ doc.fonts.load( '500 1em "Garamond Premier Pro"' ), doc.fonts.load( '400 1em Montserrat' ) ] )
				.then( function () {
					return doc.fonts.ready;
				} )
				.then( go, go );
		} else {
			go();
		}
	}

	function start() {
		if ( started ) {
			return;
		}
		started = true;
		initGate();
		whenFonts( function () {
			try {
				mm = gsap.matchMedia();
				mm.add( MQ, function ( context ) {
					var c = context.conditions;

					if ( ! c.ok ) {
						return undefined;   // giảm chuyển động: không dựng gì, nội dung hiện tĩnh
					}
					try {
						build( context, !! c.compact );
					} catch ( err ) {
						fail( err );
					}
					return cleanup;
				} );
				doc.addEventListener( 'load', function ( e ) {
					if ( e.target && 'IMG' === e.target.tagName ) {
						refreshSoon();
					}
				}, true );
				win.addEventListener( 'load', refreshSoon );
				refreshSoon();
			} catch ( err ) {
				fail( err );
			}
		} );
	}

	win.ISHA.reveal = {
		ready: true,
		refresh: refreshSoon
	};

	if ( 'complete' === doc.readyState ) {
		start();
	} else {
		doc.addEventListener( 'DOMContentLoaded', start );
		if ( 'interactive' === doc.readyState ) {
			win.setTimeout( start, 0 );
		}
	}
}( window, document ) );
