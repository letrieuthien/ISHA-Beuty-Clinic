/**
 * ISHA Menu: trình chỉnh sửa kéo thả (Cài đặt › ISHA Menu).
 *
 * Mô hình: mỗi dòng của cây là một <li data-key> trỏ tới một nút trong `nodes`. Thứ tự và cấp lấy từ DOM khi lưu:
 * li trong danh sách gốc hoặc trong nhóm là menu cấp 1, li trong danh sách con (.isha-menu-tree--subs) là menu con.
 * Nên kéo một menu vào trong menu khác là hạ cấp, kéo menu con ra ngoài là nâng cấp, không cần dựng lại DOM.
 * Mục mới (chưa có trong cấu hình) được đặt đúng chỗ sidebar đang hiện (giống ISHA_Menu_Applier) và gắn nhãn "Mới".
 *
 * ES5, không jQuery. Kéo thả: SortableJS 1.15 (assets/vendor/sortable). Mọi chữ dựng bằng textContent.
 */
(function () {
	'use strict';

	var D = window.ishaMenuEditor;
	if ( ! D || ! window.Sortable ) {
		return;
	}
	var T = D.i18n || {};

	var $ = function ( id ) {
		return document.getElementById( id );
	};
	var el = {
		app: $( 'isha-menu-app' ),
		bar: $( 'isha-menu-bar' ),
		tree: $( 'isha-menu-tree' ),
		props: $( 'isha-menu-props-body' ),
		search: $( 'isha-menu-search' ),
		addGroup: $( 'isha-menu-add-group' ),
		addSep: $( 'isha-menu-add-sep' ),
		save: $( 'isha-menu-save' ),
		discard: $( 'isha-menu-discard' ),
		reset: $( 'isha-menu-reset' ),
		status: $( 'isha-menu-status' ),
		noResults: $( 'isha-menu-no-results' ),
		backup: $( 'isha-menu-backup' ),
		exportBtn: $( 'isha-menu-export' ),
		importFile: $( 'isha-menu-import-file' ),
		importPreview: $( 'isha-menu-import-preview' ),
		revisions: $( 'isha-menu-revisions' ),
		backupStatus: $( 'isha-menu-backup-status' ),
		abPanel: $( 'isha-menu-adminbar' ),
		abList: $( 'isha-menu-ab-list' )
	};
	if ( ! el.app || ! el.tree ) {
		return;
	}

	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	/* --- Dữ liệu gốc ------------------------------------------------------- */

	var items = {}; // id => { id, label, icon, slug, kind, parentId }
	var topOrder = [];
	( D.items || [] ).forEach( function ( top ) {
		items[ top.id ] = { id: top.id, label: top.label, icon: top.icon, slug: top.slug, kind: 'top', parentId: '' };
		topOrder.push( top.id );
		( top.children || [] ).forEach( function ( sub ) {
			items[ sub.id ] = { id: sub.id, label: sub.label, icon: '', slug: sub.slug, kind: 'sub', parentId: top.id };
		} );
	} );

	// Cấu hình thanh admin: id mục => vai trò bị ẩn ("*" = tất cả).
	var abState = {};
	if ( D.adminbar && 'object' === typeof D.adminbar && ! Array.isArray( D.adminbar ) ) {
		Object.keys( D.adminbar ).forEach( function ( k ) {
			if ( Array.isArray( D.adminbar[ k ] ) && D.adminbar[ k ].length ) {
				abState[ k ] = D.adminbar[ k ].slice();
			}
		} );
	}

	function abClean() {
		var out = {};
		Object.keys( abState ).sort().forEach( function ( k ) {
			if ( abState[ k ] && abState[ k ].length ) {
				out[ k ] = abState[ k ].slice();
			}
		} );
		return out;
	}

	var nodes = {}; // key => nút
	var seq = 0;
	var sortables = [];
	var selectedKey = '';
	var baseline = '';
	var busy = false;

	function newNode( props ) {
		var key = 'n' + ( ++seq );
		var node = {
			key: key,
			type: props.type,
			id: props.id,
			label: props.label || '',
			icon: props.icon || '',
			hidden: props.hidden ? props.hidden.slice() : [],
			soft: !! props.soft,
			isNew: !! props.isNew,
			orphan: 'group' !== props.type && 'sep' !== props.type && ! items[ props.id ]
		};
		nodes[ key ] = node;
		return node;
	}

	/* --- Dựng mô hình ban đầu ----------------------------------------------- */

	// Trả về mảng { node, children: [ { node, children } ] } theo cấp hiển thị.
	function buildModel() {
		var tree = D.tree || [];
		var model = [];
		var used = {};

		if ( ! tree.length ) {
			topOrder.forEach( function ( id ) {
				var entry = { node: newNode( { type: 'menu', id: id } ), children: [] };
				used[ id ] = true;
				Object.keys( items ).forEach( function ( sid ) {
					if ( items[ sid ].parentId === id ) {
						entry.children.push( { node: newNode( { type: 'sub', id: sid } ), children: [] } );
					}
				} );
				model.push( entry );
			} );
			return model;
		}

		function menuEntry( cfg ) {
			if ( used[ cfg.id ] ) {
				return null;
			}
			used[ cfg.id ] = true;
			var entry = { node: newNode( { type: 'menu', id: cfg.id, label: cfg.label, icon: cfg.icon, hidden: cfg.hidden, soft: cfg.soft } ), children: [] };
			( cfg.children || [] ).forEach( function ( sub ) {
				if ( used[ sub.id ] ) {
					return;
				}
				used[ sub.id ] = true;
				entry.children.push( { node: newNode( { type: 'sub', id: sub.id, label: sub.label, hidden: sub.hidden, soft: sub.soft } ), children: [] } );
			} );
			return entry;
		}

		tree.forEach( function ( cfg ) {
			if ( 'group' === cfg.type ) {
				var g = { node: newNode( { type: 'group', id: cfg.id, label: cfg.label, hidden: cfg.hidden, soft: cfg.soft } ), children: [] };
				( cfg.children || [] ).forEach( function ( m ) {
					var e = menuEntry( m );
					if ( e ) {
						g.children.push( e );
					}
				} );
				model.push( g );
			} else if ( 'menu' === cfg.type ) {
				var e = menuEntry( cfg );
				if ( e ) {
					model.push( e );
				}
			} else if ( 'sep' === cfg.type ) {
				model.push( { node: newNode( { type: 'sep', id: cfg.id } ), children: [] } );
			}
		} );

		// Menu cấp 1 mới: cuối danh sách.
		topOrder.forEach( function ( id ) {
			if ( ! used[ id ] ) {
				used[ id ] = true;
				model.push( { node: newNode( { type: 'menu', id: id, isNew: true } ), children: [] } );
			}
		} );

		// Menu con mới: về cha gốc nếu cha gốc đang là menu cấp 1, nếu không thì thành cấp 1 ở cuối.
		function findTop( id ) {
			for ( var i = 0; i < model.length; i++ ) {
				var b = model[ i ];
				if ( 'group' === b.node.type ) {
					for ( var j = 0; j < b.children.length; j++ ) {
						if ( b.children[ j ].node.id === id ) {
							return b.children[ j ];
						}
					}
				} else if ( b.node.id === id ) {
					return b;
				}
			}
			return null;
		}
		Object.keys( items ).forEach( function ( sid ) {
			var it = items[ sid ];
			if ( 'sub' !== it.kind || used[ sid ] ) {
				return;
			}
			used[ sid ] = true;
			var host = findTop( it.parentId );
			if ( host ) {
				host.children.push( { node: newNode( { type: 'sub', id: sid, isNew: true } ), children: [] } );
			} else {
				model.push( { node: newNode( { type: 'menu', id: sid, isNew: true } ), children: [] } );
			}
		} );

		return model;
	}

	/* --- Hiển thị ----------------------------------------------------------- */

	function make( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( undefined !== text && null !== text ) {
			n.textContent = text;
		}
		return n;
	}

	function originalLabel( node ) {
		var it = items[ node.id ];
		return it && it.label ? it.label : node.id;
	}

	function displayLabel( node ) {
		if ( 'group' === node.type ) {
			return node.label || T.group;
		}
		if ( 'sep' === node.type ) {
			return T.separator;
		}
		return node.label || originalLabel( node );
	}

	function iconValue( node ) {
		if ( node.icon ) {
			return node.icon;
		}
		var it = items[ node.id ];
		if ( it && 'top' === it.kind ) {
			return it.icon || 'dashicons-admin-generic';
		}
		return 'dashicons-admin-generic';
	}

	function iconEl( value ) {
		var wrap = make( 'span', 'isha-menu-icon' );
		wrap.setAttribute( 'aria-hidden', 'true' );
		if ( /^dashicons-/.test( value ) ) {
			wrap.appendChild( make( 'span', 'dashicons ' + value ) );
		} else if ( /^(data:image\/svg\+xml;base64,|https?:\/\/)/.test( value ) ) {
			var img = make( 'img' );
			img.src = value;
			img.alt = '';
			wrap.appendChild( img );
		}
		return wrap;
	}

	var roleMap = {};
	( D.roles || [] ).forEach( function ( r ) {
		roleMap[ r.slug ] = r.name;
	} );

	function roleNames( list ) {
		return list.map( function ( slug ) {
			return '*' === slug ? T.allRoles : roleMap[ slug ] || slug;
		} ).join( ', ' );
	}

	// Có mục cha (menu hoặc nhóm) đang chọn ẩn với ít nhất một vai trò không.
	function ancestorHidden( li ) {
		var p = li.parentNode ? li.parentNode.closest( 'li.isha-menu-node' ) : null;
		while ( p ) {
			var n = nodes[ p.getAttribute( 'data-key' ) ];
			if ( n && n.hidden && n.hidden.length ) {
				return true;
			}
			p = p.parentNode ? p.parentNode.closest( 'li.isha-menu-node' ) : null;
		}
		return false;
	}

	function containsSelf( li ) {
		var lis = li.querySelectorAll( 'li.isha-menu-node' );
		for ( var i = 0; i < lis.length; i++ ) {
			var n = nodes[ lis[ i ].getAttribute( 'data-key' ) ];
			if ( n && n.id === D.selfId ) {
				return true;
			}
		}
		return false;
	}

	function renderRoles( node, li, help ) {
		var box = make( 'fieldset', 'isha-menu-field isha-menu-roles' );
		box.appendChild( make( 'legend', 'isha-menu-field__label', T.hideLabel ) );
		if ( node.id === D.selfId ) {
			box.appendChild( make( 'p', 'isha-menu-field__help', T.selfNote ) );
			el.props.appendChild( box );
			return;
		}
		var all = node.hidden.indexOf( '*' ) > -1;
		var roleBoxes = [];
		var softCb = null;

		// Bật/tắt ô "Chỉ ẩn trên menu" theo việc đã có vai trò bị ẩn hay chưa.
		function syncSoft() {
			if ( ! softCb ) {
				return;
			}
			if ( ! node.hidden.length ) {
				node.soft = false;
				softCb.checked = false;
			}
			softCb.disabled = ! node.hidden.length;
		}

		// "Tất cả": ẩn với mọi người; khi chọn thì các vai trò riêng bị khoá.
		var allLabel = make( 'label', 'isha-menu-roles__item isha-menu-roles__item--all' );
		var allCb = make( 'input' );
		allCb.type = 'checkbox';
		allCb.value = '*';
		allCb.checked = all;
		allCb.addEventListener( 'change', function () {
			node.hidden = allCb.checked ? [ '*' ] : [];
			roleBoxes.forEach( function ( b ) {
				b.checked = false;
				b.disabled = allCb.checked;
			} );
			syncSoft();
			changed();
		} );
		allLabel.appendChild( allCb );
		allLabel.appendChild( document.createTextNode( ' ' + T.allRoles ) );
		allLabel.appendChild( make( 'span', 'isha-menu-roles__hint', T.allRolesHelp ) );
		box.appendChild( allLabel );

		( D.roles || [] ).forEach( function ( role ) {
			var label = make( 'label', 'isha-menu-roles__item' );
			var cb = make( 'input' );
			cb.type = 'checkbox';
			cb.value = role.slug;
			cb.checked = ! all && node.hidden.indexOf( role.slug ) > -1;
			cb.disabled = all;
			roleBoxes.push( cb );
			cb.addEventListener( 'change', function () {
				var set = node.hidden.filter( function ( r ) {
					return r !== role.slug;
				} );
				if ( cb.checked ) {
					set.push( role.slug );
				}
				node.hidden = set;
				syncSoft();
				changed();
			} );
			label.appendChild( cb );
			label.appendChild( document.createTextNode( ' ' + role.name ) );
			box.appendChild( label );
		} );
		var softLabel = make( 'label', 'isha-menu-roles__item isha-menu-roles__item--soft' );
		softCb = make( 'input' );
		softCb.type = 'checkbox';
		softCb.checked = !! node.soft;
		softCb.addEventListener( 'change', function () {
			node.soft = softCb.checked;
			changed();
		} );
		softLabel.appendChild( softCb );
		softLabel.appendChild( document.createTextNode( ' ' + T.softLabel ) );
		softLabel.appendChild( make( 'span', 'isha-menu-roles__hint', T.softHelp ) );
		box.appendChild( softLabel );
		syncSoft();
		box.appendChild( make( 'p', 'isha-menu-field__help', T.hideHelp + ( help ? ' ' + help : '' ) ) );
		if ( containsSelf( li ) ) {
			box.appendChild( make( 'p', 'isha-menu-props__note', T.containsSelf ) );
		}
		var it = items[ node.id ];
		if ( it && 'index.php' === it.slug && 'top' === it.kind ) {
			box.appendChild( make( 'p', 'isha-menu-props__note', T.dashboardNote ) );
		}
		el.props.appendChild( box );
	}

	function renderRow( li ) {
		var node = nodes[ li.getAttribute( 'data-key' ) ];
		var main = li.querySelector( ':scope > .isha-menu-node__row > .isha-menu-node__main' );
		if ( ! node || ! main ) {
			return;
		}
		main.innerHTML = '';
		if ( 'group' !== node.type && 'sep' !== node.type ) {
			main.appendChild( iconEl( iconValue( node ) ) );
		}
		main.appendChild( make( 'span', 'isha-menu-node__label', displayLabel( node ) ) );
		if ( 'group' !== node.type && 'sep' !== node.type && node.label && node.label !== originalLabel( node ) ) {
			main.appendChild( make( 'span', 'isha-menu-node__orig', originalLabel( node ) ) );
		}
		if ( 'group' === node.type ) {
			var count = li.querySelectorAll( ':scope > .isha-menu-tree--members > li' ).length;
			main.appendChild( make( 'span', 'isha-menu-node__count', count + ' ' + T.items ) );
		}
		if ( node.hidden && node.hidden.length ) {
			var hb = make( 'span', 'isha-status isha-status--done', T.badgeHidden + ' · ' + roleNames( node.hidden ) + ( node.soft ? ' · ' + T.badgeSoft : '' ) );
			main.appendChild( hb );
		}
		var under = ancestorHidden( li );
		li.classList.toggle( 'is-under-hidden', under );
		if ( under ) {
			main.setAttribute( 'title', T.underHidden );
		} else {
			main.removeAttribute( 'title' );
		}
		if ( node.orphan ) {
			main.appendChild( make( 'span', 'isha-status isha-status--cancelled', T.badgeOrphan ) );
		} else if ( node.isNew ) {
			main.appendChild( make( 'span', 'isha-status isha-status--new', T.badgeNew ) );
		}
		main.setAttribute( 'aria-pressed', node.key === selectedKey ? 'true' : 'false' );
	}

	function buildLi( entry ) {
		var node = entry.node;
		var isGroup = 'group' === node.type;
		var li = make( 'li', 'isha-menu-node ' + ( isGroup ? 'isha-menu-node--group' : 'isha-menu-node--item' ) );
		li.setAttribute( 'data-key', node.key );

		var row = make( 'div', 'isha-menu-node__row' );
		var handle = make( 'span', 'isha-menu-node__handle' );
		handle.setAttribute( 'title', T.dragHandle );
		handle.setAttribute( 'aria-hidden', 'true' );
		var main = make( 'button', 'isha-menu-node__main' );
		main.type = 'button';
		row.appendChild( handle );
		row.appendChild( main );
		li.appendChild( row );

		if ( 'sep' === node.type ) {
			// Đường kẻ không có danh sách con: không tạo ul để không nhận thả menu vào.
			li.classList.add( 'isha-menu-node--sep' );
			return li;
		}

		var list = make( 'ul', 'isha-menu-tree ' + ( isGroup ? 'isha-menu-tree--members' : 'isha-menu-tree--subs' ) );
		list.setAttribute( 'data-level', isGroup ? 'members' : 'subs' );
		if ( isGroup ) {
			list.setAttribute( 'data-empty', T.emptyGroup );
		}
		entry.children.forEach( function ( child ) {
			list.appendChild( buildLi( child ) );
		} );
		li.appendChild( list );
		return li;
	}

	function renderAllRows() {
		var lis = el.tree.querySelectorAll( 'li.isha-menu-node' );
		for ( var i = 0; i < lis.length; i++ ) {
			renderRow( lis[ i ] );
		}
	}

	/* --- Kéo thả ------------------------------------------------------------ */

	function levelOf( list ) {
		return list ? list.getAttribute( 'data-level' ) : '';
	}

	function ownerLevel( list ) {
		var owner = list.parentNode; // li chứa danh sách.
		return owner && owner.parentNode ? levelOf( owner.parentNode ) : '';
	}

	function hasChildren( li ) {
		return !! li.querySelector( ':scope > .isha-menu-tree--subs > li' );
	}

	var nestWarned = false;
	function canDrop( evt ) {
		var dragged = evt.dragged;
		var to = evt.to;
		var level = levelOf( to );
		var isGroup = dragged.classList.contains( 'isha-menu-node--group' );
		if ( isGroup || dragged.classList.contains( 'isha-menu-node--sep' ) ) {
			return 'root' === level;
		}
		if ( 'subs' === level ) {
			if ( 'subs' === ownerLevel( to ) || to === dragged.querySelector( '.isha-menu-tree--subs' ) ) {
				return false;
			}
			if ( hasChildren( dragged ) ) {
				if ( ! nestWarned ) {
					nestWarned = true;
					setStatus( T.cantNest );
				}
				return false;
			}
		}
		return true;
	}

	function makeSortable( list ) {
		sortables.push(
			window.Sortable.create( list, {
				group: 'isha-menu',
				handle: '.isha-menu-node__handle',
				draggable: '>li',
				animation: reduceMotion ? 0 : 160,
				fallbackOnBody: true,
				swapThreshold: 0.6,
				emptyInsertThreshold: 10,
				ghostClass: 'is-ghost',
				chosenClass: 'is-chosen',
				dragClass: 'is-drag',
				onMove: canDrop,
				onStart: function () {
					nestWarned = false;
					el.app.classList.add( 'is-dragging' );
				},
				onEnd: function () {
					el.app.classList.remove( 'is-dragging' );
					changed();
				}
			} )
		);
	}

	function initSortables( root ) {
		if ( root.matches && root.matches( 'ul.isha-menu-tree' ) ) {
			makeSortable( root );
		}
		var lists = root.querySelectorAll( 'ul.isha-menu-tree' );
		for ( var i = 0; i < lists.length; i++ ) {
			makeSortable( lists[ i ] );
		}
	}

	function setDragEnabled( on ) {
		sortables.forEach( function ( s ) {
			s.option( 'disabled', ! on );
		} );
	}

	/* --- Lưu: đọc cây từ DOM ------------------------------------------------ */

	function childrenOf( li, cls ) {
		return li.querySelectorAll( ':scope > .' + cls + ' > li' );
	}

	// Chỉ ghi cờ soft khi bật và mục có vai trò bị ẩn.
	function withSoft( out, node ) {
		if ( node.soft && node.hidden && node.hidden.length ) {
			out.soft = true;
		}
		return out;
	}

	function serializeMenu( li ) {
		var node = nodes[ li.getAttribute( 'data-key' ) ];
		var out = { type: 'menu', id: node.id, label: node.label, icon: node.icon, hidden: node.hidden, children: [] };
		withSoft( out, node );
		var subs = childrenOf( li, 'isha-menu-tree--subs' );
		for ( var i = 0; i < subs.length; i++ ) {
			var s = nodes[ subs[ i ].getAttribute( 'data-key' ) ];
			out.children.push( withSoft( { type: 'sub', id: s.id, label: s.label, hidden: s.hidden }, s ) );
		}
		return out;
	}

	function serialize() {
		var tree = [];
		var lis = el.tree.querySelectorAll( ':scope > li' );
		for ( var i = 0; i < lis.length; i++ ) {
			var li = lis[ i ];
			var node = nodes[ li.getAttribute( 'data-key' ) ];
			if ( 'sep' === node.type ) {
				tree.push( { type: 'sep', id: node.id } );
			} else if ( 'group' === node.type ) {
				var g = withSoft( { type: 'group', id: node.id, label: node.label || T.group, hidden: node.hidden, children: [] }, node );
				var members = childrenOf( li, 'isha-menu-tree--members' );
				for ( var j = 0; j < members.length; j++ ) {
					g.children.push( serializeMenu( members[ j ] ) );
				}
				tree.push( g );
			} else {
				tree.push( serializeMenu( li ) );
			}
		}
		return { version: 1, tree: tree, adminbar: abClean() };
	}

	/* --- Trạng thái --------------------------------------------------------- */

	function setStatus( text, tone ) {
		el.status.textContent = text || '';
		el.status.className = 'isha-menu-editor__status' + ( tone ? ' is-' + tone : '' );
	}

	function isDirty() {
		return JSON.stringify( serialize() ) !== baseline;
	}

	function changed() {
		renderAllRows();
		var dirty = isDirty();
		el.save.disabled = ! dirty || busy;
		el.discard.disabled = ! dirty || busy;
		setStatus( dirty ? T.unsaved : '', dirty ? 'warn' : '' );
		if ( selectedKey && ! nodes[ selectedKey ] ) {
			select( '' );
		}
	}

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! busy && isDirty() ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* --- Chọn và bảng thuộc tính --------------------------------------------- */

	function liOf( key ) {
		return el.tree.querySelector( 'li[data-key="' + key + '"]' );
	}

	function isTopLevel( li ) {
		var level = levelOf( li.parentNode );
		return 'root' === level || 'members' === level;
	}

	function select( key ) {
		var prev = selectedKey ? liOf( selectedKey ) : null;
		selectedKey = key;
		if ( prev ) {
			prev.classList.remove( 'is-selected' );
			renderRow( prev );
		}
		var li = key ? liOf( key ) : null;
		if ( li ) {
			li.classList.add( 'is-selected' );
			renderRow( li );
		}
		renderProps();
	}

	function field( labelText, input, help ) {
		var wrap = make( 'div', 'isha-menu-field' );
		var id = 'isha-menu-f-' + ( ++seq );
		var label = make( 'label', 'isha-menu-field__label', labelText );
		label.setAttribute( 'for', id );
		input.id = id;
		wrap.appendChild( label );
		wrap.appendChild( input );
		if ( help ) {
			wrap.appendChild( help );
		}
		return wrap;
	}

	function renderProps() {
		el.props.innerHTML = '';
		var node = selectedKey ? nodes[ selectedKey ] : null;
		var li = selectedKey ? liOf( selectedKey ) : null;
		if ( ! node || ! li ) {
			el.props.appendChild( make( 'p', 'isha-menu-editor__hint', T.selectHint ) );
			return;
		}

		if ( 'group' === node.type ) {
			renderGroupProps( node, li );
			return;
		}
		if ( 'sep' === node.type ) {
			renderSepProps( node, li );
			return;
		}

		var top = isTopLevel( li );
		var head = make( 'div', 'isha-menu-props__head' );
		head.appendChild( make( 'span', 'isha-menu-props__type', top ? T.menu : T.sub ) );
		var it = items[ node.id ];
		head.appendChild( make( 'code', 'isha-menu-props__slug', it ? it.slug : node.id ) );
		el.props.appendChild( head );

		if ( node.orphan ) {
			el.props.appendChild( make( 'p', 'isha-menu-props__note is-error', T.orphanHelp ) );
			var rm = make( 'button', 'button button-link-delete', T.removeOrphan );
			rm.type = 'button';
			rm.addEventListener( 'click', function () {
				li.parentNode.removeChild( li );
				delete nodes[ node.key ];
				select( '' );
				changed();
			} );
			el.props.appendChild( rm );
			return;
		}
		if ( node.isNew ) {
			el.props.appendChild( make( 'p', 'isha-menu-props__note', T.newHelp ) );
		}

		// Tên.
		var name = make( 'input', 'regular-text' );
		name.type = 'text';
		name.maxLength = 80;
		name.value = node.label;
		name.placeholder = originalLabel( node );
		var help = make( 'p', 'isha-menu-field__help' );
		help.appendChild( document.createTextNode( T.original + ': ' + originalLabel( node ) + ' ' ) );
		var restore = make( 'button', 'button-link', T.restoreName );
		restore.type = 'button';
		restore.addEventListener( 'click', function () {
			name.value = '';
			node.label = '';
			changed();
			name.focus();
		} );
		help.appendChild( restore );
		name.addEventListener( 'input', function () {
			node.label = name.value.trim();
			changed();
		} );
		el.props.appendChild( field( T.nameLabel, name, help ) );

		if ( top ) {
			renderIconPicker( node );
		}
		renderRoles( node, li, top ? T.hideMenuHelp : '' );
	}

	function renderSepProps( node, li ) {
		var head = make( 'div', 'isha-menu-props__head' );
		head.appendChild( make( 'span', 'isha-menu-props__type', T.separator ) );
		el.props.appendChild( head );
		el.props.appendChild( make( 'p', 'isha-menu-props__note', T.sepHelp ) );

		var del = make( 'button', 'button button-link-delete', T.deleteSeparator );
		del.type = 'button';
		del.addEventListener( 'click', function () {
			li.parentNode.removeChild( li );
			delete nodes[ node.key ];
			select( '' );
			changed();
		} );
		el.props.appendChild( del );
	}

	function renderGroupProps( node, li ) {
		var head = make( 'div', 'isha-menu-props__head' );
		head.appendChild( make( 'span', 'isha-menu-props__type', T.group ) );
		el.props.appendChild( head );

		var name = make( 'input', 'regular-text' );
		name.type = 'text';
		name.maxLength = 80;
		name.value = node.label;
		name.placeholder = T.group;
		name.addEventListener( 'input', function () {
			node.label = name.value.trim();
			changed();
		} );
		el.props.appendChild( field( T.groupName, name ) );
		renderRoles( node, li, T.hideGroupHelp );

		var del = make( 'button', 'button button-link-delete', T.deleteGroup );
		del.type = 'button';
		del.addEventListener( 'click', function () {
			var members = childrenOf( li, 'isha-menu-tree--members' );
			for ( var i = 0; i < members.length; i++ ) {
				li.parentNode.insertBefore( members[ i ], li );
			}
			li.parentNode.removeChild( li );
			delete nodes[ node.key ];
			select( '' );
			changed();
		} );
		el.props.appendChild( del );
		return name;
	}

	function svgSafe( svg ) {
		if ( ! /^\s*(<\?xml[^>]*>\s*)?<svg[\s>]/i.test( svg ) || svg.length > 40000 ) {
			return false;
		}
		return ! /<\s*(script|foreignobject|iframe|object|embed|use|image)\b|\son[a-z]+\s*=|javascript:|data:text|<!entity|<!doctype/i.test( svg );
	}

	function renderIconPicker( node ) {
		var box = make( 'fieldset', 'isha-menu-field isha-menu-icons' );
		box.appendChild( make( 'legend', 'isha-menu-field__label', T.iconLabel ) );

		var grid = make( 'div', 'isha-menu-icons__grid' );
		function choice( value, title ) {
			var b = make( 'button', 'isha-menu-icons__choice' );
			b.type = 'button';
			b.title = title;
			b.setAttribute( 'aria-label', title );
			b.setAttribute( 'aria-pressed', node.icon === value ? 'true' : 'false' );
			b.appendChild( iconEl( value || iconValue( { id: node.id, icon: '' } ) ) );
			b.addEventListener( 'click', function () {
				node.icon = value;
				changed();
				renderProps();
				var again = el.props.querySelector( '.isha-menu-icons__choice[aria-pressed="true"]' );
				if ( again ) {
					again.focus();
				}
			} );
			grid.appendChild( b );
		}
		choice( '', T.iconKeep );
		( D.icons || [] ).forEach( function ( icon ) {
			choice( icon, icon.replace( 'dashicons-', '' ) );
		} );
		box.appendChild( grid );

		var custom = make( 'div', 'isha-menu-icons__custom' );
		var input = make( 'textarea', 'large-text code' );
		input.rows = 2;
		input.placeholder = 'dashicons-heart  |  <svg …>…</svg>';
		input.setAttribute( 'aria-label', T.iconCustom );
		if ( node.icon && ( D.icons || [] ).indexOf( node.icon ) < 0 && /^dashicons-/.test( node.icon ) ) {
			input.value = node.icon;
		}
		var msg = make( 'p', 'isha-menu-field__help' );
		var apply = make( 'button', 'button', T.apply );
		apply.type = 'button';
		apply.addEventListener( 'click', function () {
			var v = input.value.trim();
			msg.textContent = '';
			msg.classList.remove( 'is-error' );
			if ( /^dashicons-[a-z0-9-]{1,60}$/.test( v ) ) {
				node.icon = v;
			} else if ( /^<|^\s*<\?xml/.test( v ) && svgSafe( v ) ) {
				node.icon = 'data:image/svg+xml;base64,' + window.btoa( unescape( encodeURIComponent( v ) ) );
			} else {
				msg.textContent = T.iconSvgBad;
				msg.classList.add( 'is-error' );
				return;
			}
			changed();
			renderProps();
		} );
		custom.appendChild( input );
		custom.appendChild( apply );
		box.appendChild( custom );
		box.appendChild( msg );
		el.props.appendChild( box );
	}

	/* --- Sự kiện trên cây --------------------------------------------------- */

	el.tree.addEventListener( 'click', function ( e ) {
		var main = e.target.closest ? e.target.closest( '.isha-menu-node__main' ) : null;
		if ( ! main ) {
			return;
		}
		var li = main.closest( 'li.isha-menu-node' );
		select( li.getAttribute( 'data-key' ) );
	} );

	// Alt + ↑/↓: đổi chỗ với mục liền trước/sau trong cùng danh sách.
	el.tree.addEventListener( 'keydown', function ( e ) {
		if ( ! e.altKey || ( 'ArrowUp' !== e.key && 'ArrowDown' !== e.key ) ) {
			return;
		}
		var main = e.target.closest ? e.target.closest( '.isha-menu-node__main' ) : null;
		if ( ! main || el.search.value ) {
			return;
		}
		var li = main.closest( 'li.isha-menu-node' );
		var sib = 'ArrowUp' === e.key ? li.previousElementSibling : li.nextElementSibling;
		if ( ! sib ) {
			return;
		}
		e.preventDefault();
		if ( 'ArrowUp' === e.key ) {
			li.parentNode.insertBefore( li, sib );
		} else {
			li.parentNode.insertBefore( sib, li );
		}
		main.focus();
		changed();
	} );

	/* --- Tìm kiếm ----------------------------------------------------------- */

	function fold( s ) {
		s = String( s || '' ).toLowerCase();
		if ( s.normalize ) {
			s = s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
		}
		return s.replace( /đ/g, 'd' );
	}

	function applySearch() {
		var q = fold( el.search.value.trim() );
		var lis = el.tree.querySelectorAll( 'li.isha-menu-node' );
		var i;
		setDragEnabled( ! q );
		el.app.classList.toggle( 'is-searching', !! q );
		for ( i = 0; i < lis.length; i++ ) {
			lis[ i ].classList.remove( 'is-match', 'is-filtered' );
		}
		if ( ! q ) {
			el.noResults.hidden = true;
			return;
		}
		var any = false;
		for ( i = 0; i < lis.length; i++ ) {
			var node = nodes[ lis[ i ].getAttribute( 'data-key' ) ];
			if ( 'sep' === node.type ) {
				continue; // Đường kẻ không có chữ để tìm; lúc tìm kiếm thì ẩn đi.
			}
			var it = items[ node.id ];
			var hay = fold( displayLabel( node ) + ' ' + ( 'group' === node.type ? '' : originalLabel( node ) + ' ' + ( it ? it.slug : node.id ) ) );
			if ( -1 !== hay.indexOf( q ) ) {
				lis[ i ].classList.add( 'is-match' );
				any = true;
			}
		}
		for ( i = 0; i < lis.length; i++ ) {
			var li = lis[ i ];
			if ( li.classList.contains( 'is-match' ) || li.querySelector( 'li.is-match' ) ) {
				continue;
			}
			// Con của một mục khớp vẫn hiện để thấy ngữ cảnh.
			var parentLi = li.parentNode.closest( 'li.isha-menu-node' );
			if ( parentLi && parentLi.classList.contains( 'is-match' ) ) {
				continue;
			}
			li.classList.add( 'is-filtered' );
		}
		el.noResults.textContent = T.noResults;
		el.noResults.hidden = any;
	}

	el.search.addEventListener( 'input', applySearch );

	/* --- Thanh công cụ ------------------------------------------------------ */

	el.addGroup.addEventListener( 'click', function () {
		if ( el.search.value ) {
			el.search.value = '';
			applySearch();
		}
		var node = newNode( {
			type: 'group',
			id: 'g_' + Date.now().toString( 36 ) + Math.floor( Math.random() * 1296 ).toString( 36 ),
			label: T.newGroup
		} );
		var li = buildLi( { node: node, children: [] } );
		el.tree.insertBefore( li, el.tree.firstChild );
		makeSortable( li.querySelector( 'ul.isha-menu-tree' ) );
		changed();
		select( node.key );
		var input = el.props.querySelector( 'input' );
		if ( input ) {
			input.focus();
			input.select();
		}
	} );

	el.addSep.addEventListener( 'click', function () {
		if ( el.search.value ) {
			el.search.value = '';
			applySearch();
		}
		var node = newNode( {
			type: 'sep',
			id: 'sep_' + Date.now().toString( 36 ) + Math.floor( Math.random() * 1296 ).toString( 36 )
		} );
		var li = buildLi( { node: node, children: [] } );
		// Đặt sau menu cấp gốc đang chọn; nếu không có thì thêm vào cuối.
		var sel = selectedKey ? liOf( selectedKey ) : null;
		if ( sel && 'root' === levelOf( sel.parentNode ) ) {
			el.tree.insertBefore( li, sel.nextSibling );
		} else {
			el.tree.appendChild( li );
		}
		changed();
		select( node.key );
	} );

	function post( action, extra, done ) {
		var fd = new window.FormData();
		fd.append( 'action', action );
		fd.append( 'nonce', D.nonce );
		Object.keys( extra || {} ).forEach( function ( k ) {
			fd.append( k, extra[ k ] );
		} );
		var xhr = new window.XMLHttpRequest();
		xhr.open( 'POST', D.ajaxUrl );
		xhr.onload = function () {
			var res = null;
			try {
				res = JSON.parse( xhr.responseText );
			} catch ( e ) {
				res = null;
			}
			done( !! ( res && res.success ), res );
		};
		xhr.onerror = function () {
			done( false, null );
		};
		xhr.send( fd );
	}

	function lock( on ) {
		busy = on;
		el.save.disabled = on || ! isDirty();
		el.discard.disabled = on || ! isDirty();
		el.addGroup.disabled = on;
		el.addSep.disabled = on;
		el.reset.disabled = on;
	}

	el.save.addEventListener( 'click', function () {
		lock( true );
		setStatus( T.saving );
		post( 'isha_menu_save', { config: JSON.stringify( serialize() ) }, function ( ok, res ) {
			if ( ! ok ) {
				lock( false );
				setStatus( res && res.data && res.data.message ? res.data.message : T.saveError, 'error' );
				return;
			}
			setStatus( T.saved, 'ok' );
			window.location.reload();
		} );
	} );

	el.discard.addEventListener( 'click', function () {
		if ( window.confirm( T.confirmDiscard ) ) {
			busy = true;
			window.location.reload();
		}
	} );

	if ( el.reset ) {
		el.reset.addEventListener( 'click', function () {
			if ( ! window.confirm( T.confirmReset ) ) {
				return;
			}
			lock( true );
			post( 'isha_menu_reset', {}, function ( ok, res ) {
				if ( ! ok ) {
					lock( false );
					setStatus( res && res.data && res.data.message ? res.data.message : T.saveError, 'error' );
					return;
				}
				setStatus( T.resetDone, 'ok' );
				window.location.reload();
			} );
		} );
	}

	/* --- Sao lưu: xuất, nhập, phiên bản ------------------------------------- */

	function format( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( str || '' ).replace( /%(\d+)\$[sd]/g, function ( m, n ) {
			var v = args[ parseInt( n, 10 ) - 1 ];
			return undefined === v ? m : String( v );
		} ).replace( /%[sd]/, function () {
			return undefined === args[ 0 ] ? '' : String( args[ 0 ] );
		} );
	}

	function setBackupStatus( text, tone ) {
		if ( ! el.backupStatus ) {
			return;
		}
		el.backupStatus.textContent = text || '';
		el.backupStatus.className = 'isha-menu-editor__status' + ( tone ? ' is-' + tone : '' );
	}

	function configStats( tree ) {
		var out = { groups: 0, items: 0, matched: 0, missing: 0 };
		function count( id ) {
			out.items++;
			if ( items[ id ] ) {
				out.matched++;
			} else {
				out.missing++;
			}
		}
		function menu( m ) {
			if ( ! m || ! m.id ) {
				return;
			}
			count( m.id );
			( m.children || [] ).forEach( function ( c ) {
				if ( c && c.id ) {
					count( c.id );
				}
			} );
		}
		( tree || [] ).forEach( function ( n ) {
			if ( n && 'sep' === n.type ) {
				return; // Đường kẻ không phải là mục menu.
			}
			if ( n && 'group' === n.type ) {
				out.groups++;
				( n.children || [] ).forEach( menu );
			} else {
				menu( n );
			}
		} );
		return out;
	}

	function doExport() {
		if ( isDirty() ) {
			setBackupStatus( T.exportDirty, 'warn' );
			return;
		}
		var savedAb = D.adminbar && ! Array.isArray( D.adminbar ) ? D.adminbar : {};
		if ( ( ! D.tree || ! D.tree.length ) && ! Object.keys( savedAb ).length ) {
			setBackupStatus( T.exportEmpty, 'warn' );
			return;
		}
		var ex = D.export || {};
		var payload = {
			plugin: ex.plugin || 'isha-menu-manage',
			version: ex.version || '',
			site: ex.site || '',
			exported_at: new Date().toISOString(),
			config: { version: 1, tree: D.tree || [], adminbar: savedAb }
		};
		var blob = new window.Blob( [ JSON.stringify( payload, null, '\t' ) ], { type: 'application/json' } );
		var url = window.URL.createObjectURL( blob );
		var a = make( 'a' );
		a.href = url;
		a.download = ex.filename || 'isha-menu.json';
		document.body.appendChild( a );
		a.click();
		document.body.removeChild( a );
		window.setTimeout( function () {
			window.URL.revokeObjectURL( url );
		}, 1000 );
		setBackupStatus( '' );
	}

	function showImportPreview( data, cfg ) {
		var st = configStats( cfg.tree );
		var box = el.importPreview;
		box.innerHTML = '';
		box.appendChild( make( 'p', '', format( T.importSummary, st.groups, st.items, st.matched, st.missing ) ) );
		var abCount = cfg.adminbar && 'object' === typeof cfg.adminbar ? Object.keys( cfg.adminbar ).length : 0;
		if ( abCount ) {
			box.appendChild( make( 'p', '', format( T.importAdminbar, abCount ) ) );
		}
		if ( data.site ) {
			box.appendChild( make( 'p', 'isha-menu-field__help', format( T.importFrom, data.site + ( data.exported_at ? ' · ' + data.exported_at.slice( 0, 10 ) : '' ) ) ) );
		}
		var actions = make( 'p', 'isha-menu-editor__actions' );
		var apply = make( 'button', 'button button-primary', T.importApply );
		apply.type = 'button';
		var cancel = make( 'button', 'button-link', T.importCancel );
		cancel.type = 'button';
		cancel.addEventListener( 'click', function () {
			box.hidden = true;
			box.innerHTML = '';
			el.importFile.value = '';
		} );
		apply.addEventListener( 'click', function () {
			if ( isDirty() && ! window.confirm( T.importDirty ) ) {
				return;
			}
			lock( true );
			apply.disabled = true;
			post( 'isha_menu_import', { config: JSON.stringify( { version: 1, tree: cfg.tree || [], adminbar: cfg.adminbar || {} } ) }, function ( ok, res ) {
				if ( ! ok ) {
					lock( false );
					apply.disabled = false;
					setBackupStatus( res && res.data && res.data.message ? res.data.message : T.saveError, 'error' );
					return;
				}
				setBackupStatus( T.importDone, 'ok' );
				window.location.reload();
			} );
		} );
		actions.appendChild( apply );
		actions.appendChild( cancel );
		box.appendChild( actions );
		box.hidden = false;
	}

	function onImportFile() {
		var file = el.importFile.files && el.importFile.files[ 0 ];
		setBackupStatus( '' );
		if ( ! file ) {
			return;
		}
		var reader = new window.FileReader();
		reader.onload = function () {
			var data = null;
			try {
				data = JSON.parse( String( reader.result ) );
			} catch ( e ) {
				data = null;
			}
			var cfg = data && data.config ? data.config : data;
			var hasTree = cfg && Array.isArray( cfg.tree ) && cfg.tree.length;
			var hasAb = cfg && cfg.adminbar && 'object' === typeof cfg.adminbar && Object.keys( cfg.adminbar ).length;
			if ( ! hasTree && ! hasAb ) {
				el.importPreview.hidden = true;
				el.importFile.value = '';
				setBackupStatus( T.importBad, 'error' );
				return;
			}
			showImportPreview( data, cfg );
		};
		reader.onerror = function () {
			setBackupStatus( T.importBad, 'error' );
		};
		reader.readAsText( file );
	}

	function renderRevisions() {
		if ( ! el.revisions ) {
			return;
		}
		el.revisions.innerHTML = '';
		var list = D.revisions || [];
		if ( ! list.length ) {
			var empty = make( 'li', 'isha-menu-revisions__empty', T.noRevisions );
			el.revisions.appendChild( empty );
			return;
		}
		list.forEach( function ( rev ) {
			var li = make( 'li', 'isha-menu-revisions__item' );
			var info = make( 'div', 'isha-menu-revisions__info' );
			info.appendChild( make( 'span', 'isha-menu-revisions__when', rev.when + ( rev.who ? ' · ' + rev.who : '' ) ) );
			info.appendChild( make( 'span', 'isha-menu-revisions__meta', rev.kind + ' · ' + rev.groups + ' ' + T.group.toLowerCase() + ', ' + rev.items + ' ' + T.items + ( rev.adminbar ? ', ' + format( T.abRevision, rev.adminbar ) : '' ) ) );
			var btn = make( 'button', 'button', T.restore );
			btn.type = 'button';
			btn.addEventListener( 'click', function () {
				if ( isDirty() && ! window.confirm( T.restoreDirty ) ) {
					return;
				}
				lock( true );
				btn.disabled = true;
				post( 'isha_menu_restore', { index: String( rev.index ) }, function ( ok, res ) {
					if ( ! ok ) {
						lock( false );
						btn.disabled = false;
						setBackupStatus( res && res.data && res.data.message ? res.data.message : T.saveError, 'error' );
						return;
					}
					setBackupStatus( T.restoreDone, 'ok' );
					window.location.reload();
				} );
			} );
			li.appendChild( info );
			li.appendChild( btn );
			el.revisions.appendChild( li );
		} );
	}

	if ( el.exportBtn ) {
		el.exportBtn.addEventListener( 'click', doExport );
	}
	if ( el.importFile ) {
		el.importFile.addEventListener( 'change', onImportFile );
	}

	/* --- Thanh admin ------------------------------------------------------- */

	function abSummary( id ) {
		var list = abState[ id ] || [];
		return list.length ? format( T.abHiddenFor, roleNames( list ) ) : T.abVisible;
	}

	function abRoleBox( id, onChange ) {
		var box = make( 'fieldset', 'isha-menu-roles isha-menu-ab__roles' );
		box.appendChild( make( 'legend', 'screen-reader-text', T.hideLabel ) );
		var cur = abState[ id ] || [];
		var all = cur.indexOf( '*' ) > -1;
		var boxes = [];
		function set( list ) {
			if ( list.length ) {
				abState[ id ] = list;
			} else {
				delete abState[ id ];
			}
			onChange();
		}
		var allLabel = make( 'label', 'isha-menu-roles__item isha-menu-roles__item--all' );
		var allCb = make( 'input' );
		allCb.type = 'checkbox';
		allCb.checked = all;
		allCb.addEventListener( 'change', function () {
			boxes.forEach( function ( b ) {
				b.checked = false;
				b.disabled = allCb.checked;
			} );
			set( allCb.checked ? [ '*' ] : [] );
		} );
		allLabel.appendChild( allCb );
		allLabel.appendChild( document.createTextNode( ' ' + T.allRoles ) );
		box.appendChild( allLabel );
		( D.roles || [] ).forEach( function ( role ) {
			var label = make( 'label', 'isha-menu-roles__item' );
			var cb = make( 'input' );
			cb.type = 'checkbox';
			cb.value = role.slug;
			cb.checked = ! all && cur.indexOf( role.slug ) > -1;
			cb.disabled = all;
			boxes.push( cb );
			cb.addEventListener( 'change', function () {
				var list = ( abState[ id ] || [] ).filter( function ( r ) {
					return r !== role.slug && '*' !== r;
				} );
				if ( cb.checked ) {
					list.push( role.slug );
				}
				set( list );
			} );
			label.appendChild( cb );
			label.appendChild( document.createTextNode( ' ' + role.name ) );
			box.appendChild( label );
		} );
		return box;
	}

	function renderAdminbar() {
		if ( ! el.abList ) {
			return;
		}
		el.abList.innerHTML = '';
		var list = D.adminbarNodes || [];
		if ( ! list.length ) {
			el.abList.appendChild( make( 'li', 'isha-menu-revisions__empty', T.abEmpty ) );
			return;
		}
		list.forEach( function ( n, i ) {
			var li = make( 'li', 'isha-menu-ab__item' );
			var row = make( 'div', 'isha-menu-ab__row' );
			var info = make( 'div', 'isha-menu-ab__info' );
			info.appendChild( make( 'span', 'isha-menu-ab__label', n.label ) );
			var meta = make( 'span', 'isha-menu-ab__meta' );
			meta.appendChild( make( 'code', 'isha-menu-props__slug', n.id ) );
			var where = n.where || [];
			if ( where.indexOf( 'admin' ) > -1 ) {
				meta.appendChild( make( 'span', 'isha-menu-ab__tag', T.abAdmin ) );
			}
			if ( where.indexOf( 'front' ) > -1 ) {
				meta.appendChild( make( 'span', 'isha-menu-ab__tag', T.abFront ) );
			}
			if ( ! where.length ) {
				meta.appendChild( make( 'span', 'isha-menu-ab__tag is-missing', T.abMissing ) );
			}
			info.appendChild( meta );
			var summary = make( 'span', 'isha-menu-ab__summary', abSummary( n.id ) );
			var btn = make( 'button', 'button', T.abChoose );
			btn.type = 'button';
			var panelId = 'isha-menu-ab-roles-' + i;
			btn.setAttribute( 'aria-expanded', 'false' );
			btn.setAttribute( 'aria-controls', panelId );
			var holder = make( 'div', 'isha-menu-ab__panel' );
			holder.id = panelId;
			holder.hidden = true;
			btn.addEventListener( 'click', function () {
				var open = holder.hidden;
				holder.hidden = ! open;
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				btn.textContent = open ? T.abDone : T.abChoose;
				if ( open && ! holder.firstChild ) {
					holder.appendChild( abRoleBox( n.id, function () {
						summary.textContent = abSummary( n.id );
						li.classList.toggle( 'is-hidden', !! ( abState[ n.id ] && abState[ n.id ].length ) );
						changed();
					} ) );
				}
			} );
			li.classList.toggle( 'is-hidden', !! ( abState[ n.id ] && abState[ n.id ].length ) );
			row.appendChild( info );
			row.appendChild( summary );
			row.appendChild( btn );
			li.appendChild( row );
			li.appendChild( holder );
			el.abList.appendChild( li );
		} );
	}

	/* --- Khởi động ---------------------------------------------------------- */

	buildModel().forEach( function ( entry ) {
		el.tree.appendChild( buildLi( entry ) );
	} );
	initSortables( el.tree );
	renderAllRows();
	renderProps();
	baseline = JSON.stringify( serialize() );
	el.save.disabled = true;
	el.discard.disabled = true;

	if ( D.filtered ) {
		var note = make( 'div', 'notice notice-warning inline' );
		note.appendChild( make( 'p', '', T.filtered ) );
		el.bar.parentNode.insertBefore( note, el.bar );
	}

	renderRevisions();
	renderAdminbar();

	// ?focus=<id> (nút "Sửa menu" trên thanh admin): chọn sẵn mục của trang người dùng vừa xem.
	( function () {
		var m = /[?&]focus=([^&]+)/.exec( window.location.search );
		if ( ! m ) {
			return;
		}
		var id = decodeURIComponent( m[ 1 ].replace( /\+/g, ' ' ) );
		var key = '';
		Object.keys( nodes ).some( function ( k ) {
			if ( nodes[ k ].id === id ) {
				key = k;
				return true;
			}
			return false;
		} );
		if ( ! key ) {
			return;
		}
		el.bar.hidden = false;
		el.app.hidden = false;
		select( key );
		var li = liOf( key );
		var main = li ? li.querySelector( '.isha-menu-node__main' ) : null;
		if ( main ) {
			if ( li.scrollIntoView ) {
				li.scrollIntoView( { block: 'center' } );
			}
			main.focus();
		}
	}() );

	el.bar.hidden = false;
	el.app.hidden = false;
	if ( el.backup ) {
		el.backup.hidden = false;
	}
	if ( el.abPanel ) {
		el.abPanel.hidden = false;
	}
}() );
