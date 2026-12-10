/**
 * ISHA Menu: tìm nhanh menu admin (Ctrl+K / Cmd+K, hoặc nút "Tìm menu" trên thanh admin).
 *
 * Danh sách đọc từ sidebar đang hiển thị (#adminmenu) lúc mở hộp, nên khớp đúng quyền, mục bị ẩn, tên đã đổi, nhóm.
 * Không cướp Ctrl+K khi đang gõ trong ô nhập, vùng soạn thảo hoặc trình soạn khối (Ctrl+K ở đó là chèn liên kết).
 * Hộp dùng <dialog> (giữ focus trong hộp, Esc đóng). ES5, không jQuery.
 */
(function () {
	'use strict';

	var T = window.ishaMenuSearch || {};
	var menu = document.getElementById( 'adminmenu' );
	if ( ! menu ) {
		return;
	}

	var dialog = null;
	var input = null;
	var list = null;
	var count = null;
	var entries = [];
	var shown = [];
	var active = -1;
	var opener = null;

	function make( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( undefined !== text ) {
			n.textContent = text;
		}
		return n;
	}

	function fold( s ) {
		s = String( s || '' ).toLowerCase();
		if ( s.normalize ) {
			s = s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
		}
		return s.replace( /đ/g, 'd' ).replace( /\s+/g, ' ' ).trim();
	}

	// Chữ của một nút, bỏ số đếm / bong bóng thông báo.
	function cleanText( node ) {
		if ( ! node ) {
			return '';
		}
		var copy = node.cloneNode( true );
		var junk = copy.querySelectorAll( '.awaiting-mod, .update-plugins, .count, .screen-reader-text, .menu-counter, .plugin-count, .pending-count' );
		for ( var i = 0; i < junk.length; i++ ) {
			junk[ i ].parentNode.removeChild( junk[ i ] );
		}
		return copy.textContent.replace( /\s+/g, ' ' ).trim();
	}

	function iconOf( li ) {
		var img = li.querySelector( '.wp-menu-image' );
		if ( ! img ) {
			return null;
		}
		var m = /(dashicons-[a-z0-9-]+)/.exec( img.className );
		if ( m && 'dashicons-before' !== m[ 1 ] ) {
			return { type: 'dashicon', value: m[ 1 ] };
		}
		var bg = img.style && img.style.backgroundImage;
		if ( bg ) {
			return { type: 'bg', value: bg };
		}
		var pic = img.querySelector( 'img' );
		return pic ? { type: 'img', value: pic.getAttribute( 'src' ) } : null;
	}

	// Đọc sidebar thành danh sách { label, context, href, icon, key }.
	function collect() {
		var out = [];
		var group = '';
		var lis = menu.children;
		for ( var i = 0; i < lis.length; i++ ) {
			var li = lis[ i ];
			if ( /(^|\s)isha-menu-group(\s|$)/.test( li.className ) ) {
				var g = li.querySelector( '.isha-menu-group__label' );
				group = g ? g.textContent.trim() : '';
				continue;
			}
			if ( /(^|\s)wp-menu-separator(\s|$)/.test( li.className ) ) {
				group = '';
				continue;
			}
			if ( /(^|\s)isha-menu-soft(\s|$)/.test( li.className ) ) {
				continue; // "Chỉ ẩn trên menu": không gợi ý trong tìm nhanh.
			}
			var top = li.querySelector( 'a.menu-top' );
			if ( ! top ) {
				continue;
			}
			var inGroup = /(^|\s)isha-menu-in-group(\s|$)/.test( li.className ) ? group : '';
			var topLabel = cleanText( li.querySelector( '.wp-menu-name' ) ) || cleanText( top );
			var icon = iconOf( li );
			var subs = li.querySelectorAll( '.wp-submenu li:not(.wp-submenu-head):not(.isha-menu-soft-sub) > a' );
			var topHref = top.getAttribute( 'href' );
			var subHrefs = {};
			for ( var j = 0; j < subs.length; j++ ) {
				subHrefs[ subs[ j ].getAttribute( 'href' ) ] = true;
			}
			// Menu cấp 1 trùng link với menu con đầu thì chỉ giữ menu con (đỡ lặp), trừ khi không có menu con.
			if ( ! subHrefs[ topHref ] ) {
				out.push( { label: topLabel, context: inGroup, href: topHref, icon: icon } );
			}
			for ( j = 0; j < subs.length; j++ ) {
				var subLabel = cleanText( subs[ j ] );
				if ( ! subLabel ) {
					continue;
				}
				out.push( {
					label: subLabel,
					context: ( inGroup ? inGroup + ' › ' : '' ) + topLabel,
					href: subs[ j ].getAttribute( 'href' ),
					icon: icon
				} );
			}
		}
		out.forEach( function ( e ) {
			e.key = fold( e.label );
			e.ctx = fold( e.context );
		} );
		return out;
	}

	// Điểm khớp: đầu tên > đầu một từ của tên > chứa trong tên > chứa trong ngữ cảnh. Mọi từ gõ vào đều phải có.
	function score( e, words ) {
		var total = 0;
		for ( var i = 0; i < words.length; i++ ) {
			var w = words[ i ];
			var at = e.key.indexOf( w );
			if ( 0 === at ) {
				total += 100;
			} else if ( at > 0 && ' ' === e.key.charAt( at - 1 ) ) {
				total += 60;
			} else if ( at > 0 ) {
				total += 30;
			} else if ( e.ctx.indexOf( w ) > -1 ) {
				total += 10;
			} else {
				return 0;
			}
		}
		return total - e.label.length * 0.1;
	}

	function render() {
		var q = fold( input.value );
		var words = q ? q.split( ' ' ) : [];
		if ( ! words.length ) {
			shown = entries.slice();
		} else {
			shown = entries.map( function ( e ) {
				return { e: e, s: score( e, words ) };
			} ).filter( function ( r ) {
				return r.s > 0;
			} ).sort( function ( a, b ) {
				return b.s - a.s;
			} ).map( function ( r ) {
				return r.e;
			} );
		}

		list.innerHTML = '';
		shown.forEach( function ( e, i ) {
			var li = make( 'li', 'isha-qs__item' );
			li.id = 'isha-qs-opt-' + i;
			li.setAttribute( 'role', 'option' );
			var a = make( 'a', 'isha-qs__link' );
			a.href = e.href;
			a.tabIndex = -1;
			var ic = make( 'span', 'isha-qs__icon' );
			ic.setAttribute( 'aria-hidden', 'true' );
			if ( e.icon && 'dashicon' === e.icon.type ) {
				ic.appendChild( make( 'span', 'dashicons ' + e.icon.value ) );
			} else if ( e.icon && 'bg' === e.icon.type ) {
				ic.style.backgroundImage = e.icon.value;
				ic.className += ' has-bg';
			} else if ( e.icon && 'img' === e.icon.type ) {
				var im = make( 'img' );
				im.src = e.icon.value;
				im.alt = '';
				ic.appendChild( im );
			}
			var text = make( 'span', 'isha-qs__text' );
			text.appendChild( make( 'span', 'isha-qs__label', e.label ) );
			if ( e.context ) {
				text.appendChild( make( 'span', 'isha-qs__context', e.context ) );
			}
			a.appendChild( ic );
			a.appendChild( text );
			li.appendChild( a );
			li.addEventListener( 'mousemove', function () {
				if ( active !== i ) {
					setActive( i, false );
				}
			} );
			list.appendChild( li );
		} );

		if ( ! shown.length ) {
			list.appendChild( make( 'li', 'isha-qs__empty', T.empty ) );
		}
		count.textContent = String( T.results || '%d' ).replace( '%d', shown.length );
		setActive( shown.length ? 0 : -1, false );
	}

	function setActive( i, scroll ) {
		var prev = active > -1 ? document.getElementById( 'isha-qs-opt-' + active ) : null;
		if ( prev ) {
			prev.classList.remove( 'is-active' );
			prev.setAttribute( 'aria-selected', 'false' );
		}
		active = i;
		var cur = i > -1 ? document.getElementById( 'isha-qs-opt-' + i ) : null;
		if ( cur ) {
			cur.classList.add( 'is-active' );
			cur.setAttribute( 'aria-selected', 'true' );
			input.setAttribute( 'aria-activedescendant', cur.id );
			if ( scroll && cur.scrollIntoView ) {
				cur.scrollIntoView( { block: 'nearest' } );
			}
		} else {
			input.removeAttribute( 'aria-activedescendant' );
		}
	}

	function go( i, newTab ) {
		var e = shown[ i ];
		if ( ! e ) {
			return;
		}
		if ( newTab ) {
			window.open( e.href, '_blank' );
			return;
		}
		window.location.href = e.href;
	}

	function build() {
		dialog = make( 'dialog', 'isha-qs' );
		dialog.setAttribute( 'aria-label', T.title );

		var head = make( 'div', 'isha-qs__head' );
		var icon = make( 'span', 'isha-qs__search dashicons dashicons-search' );
		icon.setAttribute( 'aria-hidden', 'true' );
		input = make( 'input', 'isha-qs__input' );
		input.type = 'text';
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-expanded', 'true' );
		input.setAttribute( 'aria-controls', 'isha-qs-list' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-label', T.title );
		input.setAttribute( 'autocomplete', 'off' );
		input.setAttribute( 'spellcheck', 'false' );
		input.placeholder = T.placeholder || '';
		var close = make( 'button', 'isha-qs__close' );
		close.type = 'button';
		close.setAttribute( 'aria-label', T.close );
		close.appendChild( make( 'kbd', '', 'Esc' ) );
		close.addEventListener( 'click', hide );
		head.appendChild( icon );
		head.appendChild( input );
		head.appendChild( close );

		list = make( 'ul', 'isha-qs__list' );
		list.id = 'isha-qs-list';
		list.setAttribute( 'role', 'listbox' );
		list.setAttribute( 'aria-label', T.title );

		var foot = make( 'div', 'isha-qs__foot' );
		foot.appendChild( make( 'span', '', T.hint ) );
		count = make( 'span', 'isha-qs__count' );
		count.setAttribute( 'aria-live', 'polite' );
		foot.appendChild( count );

		dialog.appendChild( head );
		dialog.appendChild( list );
		dialog.appendChild( foot );
		document.body.appendChild( dialog );

		input.addEventListener( 'input', render );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( ! shown.length ) {
					return;
				}
				var n = 'ArrowDown' === e.key ? active + 1 : active - 1;
				setActive( ( n + shown.length ) % shown.length, true );
			} else if ( 'Enter' === e.key ) {
				e.preventDefault();
				go( active, e.ctrlKey || e.metaKey );
			}
		} );
		list.addEventListener( 'click', function ( e ) {
			var a = e.target.closest ? e.target.closest( 'a.isha-qs__link' ) : null;
			if ( a && ! e.ctrlKey && ! e.metaKey && ! e.shiftKey ) {
				e.preventDefault();
				window.location.href = a.href;
			}
		} );
		// Bấm ra ngoài hộp (vùng nền) thì đóng.
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target === dialog ) {
				hide();
			}
		} );
		dialog.addEventListener( 'close', function () {
			document.documentElement.classList.remove( 'isha-qs-open' );
			if ( opener && opener.focus ) {
				opener.focus();
			}
		} );
	}

	function show() {
		if ( ! dialog ) {
			build();
		}
		if ( dialog.open ) {
			input.focus();
			input.select();
			return;
		}
		opener = document.activeElement;
		entries = collect();
		input.value = '';
		render();
		document.documentElement.classList.add( 'isha-qs-open' );
		if ( dialog.showModal ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		input.focus();
	}

	function hide() {
		if ( ! dialog ) {
			return;
		}
		if ( dialog.close ) {
			dialog.close();
		} else {
			dialog.removeAttribute( 'open' );
			document.documentElement.classList.remove( 'isha-qs-open' );
		}
	}

	function isEditable( el ) {
		if ( ! el || el === document.body ) {
			return false;
		}
		if ( el.isContentEditable ) {
			return true;
		}
		var tag = el.tagName;
		if ( 'TEXTAREA' === tag || 'SELECT' === tag ) {
			return true;
		}
		if ( 'INPUT' === tag ) {
			return ! /^(button|submit|reset|checkbox|radio|file|image|range|color)$/i.test( el.type );
		}
		return false;
	}

	document.addEventListener( 'keydown', function ( e ) {
		if ( ! ( e.ctrlKey || e.metaKey ) || e.altKey || e.shiftKey || 'k' !== String( e.key ).toLowerCase() ) {
			return;
		}
		if ( dialog && dialog.open ) {
			e.preventDefault();
			input.focus();
			input.select();
			return;
		}
		// Trình soạn khối và ô nhập giữ Ctrl+K của riêng chúng (chèn liên kết).
		if ( isEditable( e.target ) || ( document.body && document.body.classList.contains( 'block-editor-page' ) ) ) {
			return;
		}
		e.preventDefault();
		show();
	} );

	document.addEventListener( 'click', function ( e ) {
		var trigger = e.target.closest ? e.target.closest( '#wp-admin-bar-isha-menu-search a, a[href="#isha-menu-search"]' ) : null;
		if ( trigger ) {
			e.preventDefault();
			show();
		}
	} );

	window.ishaMenuQuickSearch = { open: show, close: hide };
}() );
