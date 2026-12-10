/**
 * ISHA Menu: tiêu đề nhóm thu gọn/mở trên sidebar admin.
 *
 * Mỗi nhóm là li#isha-menu-group-<id>.isha-menu-group (mục phân cách do PHP in); thành viên mang class isha-menu-g-<id>.
 * Trạng thái thu gọn lưu trong localStorage của trình duyệt (mỗi người một máy). Nhóm chứa trang đang mở luôn mở.
 * ES5, không jQuery.
 */
(function () {
	'use strict';

	var data = window.ishaMenuGroups;
	var menu = document.getElementById( 'adminmenu' );
	if ( ! data || ! menu ) {
		return;
	}

	// "Chỉ ẩn trên menu" cho menu con: tìm liên kết theo slug rồi đánh dấu li để CSS ẩn đi.
	function hrefMatches( href, slug ) {
		if ( ! href || ! slug ) {
			return false;
		}
		if ( -1 !== slug.indexOf( '.php' ) ) {
			return href === slug || href.slice( -( slug.length + 1 ) ) === '/' + slug;
		}
		var q = href.indexOf( '?' );
		return -1 !== q && ( '&' + href.slice( q + 1 ) + '&' ).indexOf( '&page=' + slug + '&' ) > -1;
	}

	if ( data.soft && data.soft.length ) {
		var links = menu.querySelectorAll( '.wp-submenu li:not(.wp-submenu-head) > a' );
		for ( var s = 0; s < data.soft.length; s++ ) {
			for ( var l = 0; l < links.length; l++ ) {
				if ( hrefMatches( links[ l ].getAttribute( 'href' ), data.soft[ s ].slug ) ) {
					links[ l ].parentNode.className += ' isha-menu-soft-sub';
				}
			}
		}
	}

	if ( ! data.groups || ! data.groups.length ) {
		return;
	}

	var KEY = data.storageKey || 'isha_menu_collapsed';

	function load() {
		try {
			var raw = window.localStorage.getItem( KEY );
			var obj = raw ? JSON.parse( raw ) : {};
			return obj && 'object' === typeof obj ? obj : {};
		} catch ( e ) {
			return {};
		}
	}

	function save( state ) {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( state ) );
		} catch ( e ) {
			// Trình duyệt chặn bộ nhớ: vẫn thu gọn được, chỉ không nhớ.
		}
	}

	var state = load();

	function each( list, fn ) {
		for ( var i = 0; i < list.length; i++ ) {
			fn( list[ i ], i );
		}
	}

	function setup( group ) {
		var li = document.getElementById( 'isha-menu-group-' + group.id );
		if ( ! li ) {
			return;
		}
		var members = menu.querySelectorAll( 'li.isha-menu-g-' + group.id );
		if ( ! members.length ) {
			return;
		}

		var active = false;
		each( members, function ( m ) {
			if ( /(^|\s)(wp-has-current-submenu|current)(\s|$)/.test( m.className ) ) {
				active = true;
			}
		} );

		var listId = 'isha-menu-group-items-' + group.id;
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'isha-menu-group__toggle';
		btn.setAttribute( 'aria-controls', listId );

		var label = document.createElement( 'span' );
		label.className = 'isha-menu-group__label';
		label.textContent = group.label;

		var chev = document.createElement( 'span' );
		chev.className = 'isha-menu-group__chev';
		chev.setAttribute( 'aria-hidden', 'true' );

		btn.appendChild( label );
		btn.appendChild( chev );

		li.removeAttribute( 'aria-hidden' );
		li.innerHTML = '';
		li.appendChild( btn );
		li.className += ' is-ready';

		// aria-controls cần một id: gắn vào thành viên đầu (danh sách là các li anh em, không có phần tử bọc chung).
		if ( ! members[ 0 ].id ) {
			members[ 0 ].id = listId;
		} else {
			btn.setAttribute( 'aria-controls', members[ 0 ].id );
		}

		function apply( collapsed ) {
			btn.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' );
			btn.setAttribute( 'title', collapsed ? data.expandLabel : data.foldLabel );
			if ( collapsed ) {
				li.className += ' is-collapsed';
			} else {
				li.className = li.className.replace( /\s*is-collapsed/g, '' );
			}
			each( members, function ( m ) {
				if ( collapsed ) {
					if ( -1 === m.className.indexOf( 'isha-menu-member-hidden' ) ) {
						m.className += ' isha-menu-member-hidden';
					}
				} else {
					m.className = m.className.replace( /\s*isha-menu-member-hidden/g, '' );
				}
			} );
		}

		apply( ! active && true === state[ group.id ] );

		btn.addEventListener( 'click', function () {
			var collapsed = 'true' === btn.getAttribute( 'aria-expanded' );
			apply( collapsed );
			if ( collapsed ) {
				state[ group.id ] = true;
			} else {
				delete state[ group.id ];
			}
			save( state );
		} );
	}

	each( data.groups, setup );
}() );
