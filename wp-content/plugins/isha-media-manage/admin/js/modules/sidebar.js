/**
 * Sidebar trái: Thư viện (Tất cả, Chưa phân loại) · Thư mục (cây không giới hạn cấp, lọc theo tên) ·
 * Theo nội dung (post type → bài, taxonomy → term, cài đặt site) · Dọn dẹp (không tìm thấy tham chiếu, thùng rác) · Theo thời gian.
 *
 * Kéo thả:
 * - Thẻ file từ lưới thả vào thư mục (chuyển) hoặc Chưa phân loại (bỏ thư mục).
 * - File từ máy tính thả vào thư mục: tải lên thẳng thư mục đó.
 * - Thư mục kéo sang thư mục khác: thả vào giữa hàng = thành thư mục con; mép trên/dưới = đứng trước/sau (cùng cấp).
 * Mọi thao tác kéo thả đều có đường bàn phím tương đương (menu "…" và nút "Di chuyển tới…" trên thanh chọn nhiều).
 */

const ITEMS_TYPE = 'application/x-isha-imm-items';
const FOLDER_TYPE = 'application/x-isha-imm-folder';
const EXPANDED_KEY = 'ishaImmExpanded';

export class Sidebar {
	/**
	 * @param {HTMLElement} root Phần tử chứa.
	 * @param {Object} opts { u, fmt, i18n, onView, onDate, onFolderAction, onSavedAction, onDropItems, onDropFiles, onMoveFolder, loadPosts(type), onFindPost(type) }.
	 */
	constructor(root, opts) {
		this.root = root;
		this.opts = opts;
		this.folders = [];
		this.saved = [];
		this.dupes = { groups: 0, files: 0 };
		this.pins = [];
		this.savedId = '';
		this.months = [];
		this.uncategorized = 0;
		this.total = 0;
		this.view = { kind: 'all', id: 0 };
		this.ym = '';
		this.filter = '';
		this.expandedYears = new Set();
		this.groups = { types: [], taxonomies: [], site: 0 };
		this.cleanup = { trash: 0, unused: 0 };
		this.expandedGroups = new Set();
		this.postsCache = new Map();
		this.expanded = new Set();
		this.dragFolder = 0;
		try {
			const saved = JSON.parse(window.localStorage.getItem(EXPANDED_KEY) || '[]');
			if (Array.isArray(saved)) {
				saved.forEach((id) => this.expanded.add(Number(id)));
			}
		} catch (e) {
			// localStorage không dùng được: chỉ không nhớ thư mục đang mở.
		}
	}

	/**
	 * Cập nhật dữ liệu rồi vẽ lại.
	 *
	 * @param {Object} data Một phần của { folders, saved, pins, savedId, months, uncategorized, total, view, ym }.
	 */
	update(data) {
		Object.assign(this, data);
		if (this.view.kind === 'folder') {
			// Mở sẵn các thư mục cha của thư mục đang chọn.
			for (const id of this.ancestors(this.view.id)) {
				this.expanded.add(id);
			}
		}
		if (this.ym) {
			this.expandedYears.add(Number(this.ym.slice(0, 4)));
		}
		this.render();
	}

	/**
	 * Các thư mục tổ tiên của một thư mục (không gồm nó).
	 *
	 * @param {number} id ID.
	 * @returns {number[]}
	 */
	ancestors(id) {
		const byId = new Map(this.folders.map((f) => [f.id, f]));
		const out = [];
		let current = byId.get(id);
		while (current && current.parent) {
			out.push(current.parent);
			current = byId.get(current.parent);
		}
		return out;
	}

	/**
	 * Đường dẫn tên từ gốc tới thư mục.
	 *
	 * @param {number} id ID.
	 * @returns {string[]}
	 */
	trail(id) {
		const byId = new Map(this.folders.map((f) => [f.id, f]));
		const names = [];
		let current = byId.get(id);
		while (current) {
			names.unshift(current.name);
			current = byId.get(current.parent);
		}
		return names;
	}

	/**
	 * Danh sách phẳng theo thứ tự cây (cho hộp chọn đích).
	 *
	 * @returns {Array<{id:number,name:string,depth:number,count:number,path:string}>}
	 */
	flatTree() {
		const out = [];
		const walk = (parent, depth, prefix) => {
			for (const f of this.children(parent)) {
				const path = prefix ? `${prefix} / ${f.name}` : f.name;
				out.push({ ...f, depth, path });
				walk(f.id, depth + 1, path);
			}
		};
		walk(0, 0, '');
		return out;
	}

	/**
	 * Thư mục con trực tiếp, theo thứ tự.
	 *
	 * @param {number} parent ID cha.
	 * @returns {Array}
	 */
	children(parent) {
		return this.folders.filter((f) => f.parent === parent).sort((a, b) => a.sort - b.sort || a.name.localeCompare(b.name));
	}

	saveExpanded() {
		try {
			window.localStorage.setItem(EXPANDED_KEY, JSON.stringify([...this.expanded]));
		} catch (e) {
			// Bỏ qua.
		}
	}

	/* --- Vẽ -------------------------------------------------------------------- */

	render() {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		const active = document.activeElement;
		const focusKey = active && this.root.contains(active) && active.dataset ? active.dataset.focusKey : '';

		const all = this.item(i18n.allMedia, this.total, this.view.kind === 'all', () => this.opts.onView({ kind: 'all', id: 0 }), 'all');
		const none = this.item(i18n.uncategorized, this.uncategorized, this.view.kind === 'none', () => this.opts.onView({ kind: 'none', id: 0 }), 'none');
		this.dropTarget(none, { kind: 'none', id: 0 });

		const folderHead = this.sectionHead(i18n.folders, i18n.newFolder, () => this.opts.onFolderAction('create', null), 'add-folder');
		const folderFilter = h('input.isha-imm-side__filter', {
			type: 'search',
			placeholder: i18n.filterFolders,
			'aria-label': i18n.filterFolders,
			value: this.filter,
			dataset: { focusKey: 'folder-filter' },
		});
		folderFilter.addEventListener('input', () => {
			this.filter = folderFilter.value;
			this.render();
		});

		this.root.replaceChildren(
			...[
			h('h2.isha-imm-side__title', { text: i18n.library }),
			all,
			none,
			folderHead,
			this.folders.length > 6 || this.filter ? folderFilter : null,
			this.folderTree(),
			this.sectionHead(i18n.savedFilters, i18n.browseFilters, () => this.opts.onSavedAction('browse', null), 'browse-filters'),
			this.savedList(),
			h('h2.isha-imm-side__title', { text: i18n.byContent }),
			this.contentTree(),
			h('h2.isha-imm-side__title', { text: i18n.cleanup }),
			this.item(i18n.unusedView, this.cleanup.unused, this.view.kind === 'unused', () => this.opts.onView({ kind: 'unused', id: 0 }), 'unused'),
			// Trong hộp chọn media (picker) không có Thùng rác và File trùng lặp: đó là màn hình dọn dẹp, không phải nơi chọn ảnh.
			this.opts.picker ? null : this.item(i18n.trashView, this.cleanup.trash, this.view.kind === 'trash', () => this.opts.onView({ kind: 'trash', id: 0 }), 'trash'),
			this.opts.picker ? null : this.item(i18n.dupesView, this.dupes ? this.dupes.groups : 0, this.view.kind === 'dupes', () => this.opts.onView({ kind: 'dupes', id: 0 }), 'dupes'),
			h('h2.isha-imm-side__title', { text: i18n.byDate }),
			this.dateTree(),
			].filter(Boolean)
		);

		if (focusKey) {
			const el = this.root.querySelector(`[data-focus-key="${CSS.escape(focusKey)}"]`);
			if (el) {
				el.focus();
				if (focusKey === 'folder-filter') {
					el.setSelectionRange(el.value.length, el.value.length);
				}
			}
		}
	}

	sectionHead(title, addLabel, onAdd, focusKey) {
		const { h } = this.opts.u;
		return h('div.isha-imm-side__head', null, [
			h('h2.isha-imm-side__title', { text: title }),
			h('button.isha-imm-side__add', { type: 'button', 'aria-label': addLabel, title: addLabel, onClick: onAdd, dataset: { focusKey } }, h('span', { 'aria-hidden': 'true', text: '+' })),
		]);
	}

	folderTree() {
		const { h, fold } = this.opts.u;
		const { i18n } = this.opts;
		if (!this.folders.length) {
			return h('p.isha-imm-side__empty', { text: i18n.noFolders });
		}

		// Khi lọc: giữ thư mục khớp tên và mọi tổ tiên của nó.
		let visible = null;
		const q = fold(this.filter);
		if (q) {
			visible = new Set();
			for (const f of this.folders) {
				if (fold(f.name).includes(q)) {
					visible.add(f.id);
					this.ancestors(f.id).forEach((a) => visible.add(a));
				}
			}
			if (!visible.size) {
				return h('p.isha-imm-side__empty', { text: i18n.noMatch });
			}
		}

		const build = (parent, depth) => {
			const list = h('ul.isha-imm-tree', { role: 'list' });
			for (const f of this.children(parent)) {
				if (visible && !visible.has(f.id)) {
					continue;
				}
				const kids = this.folders.some((c) => c.parent === f.id);
				const open = kids && (this.expanded.has(f.id) || !!visible);
				list.append(this.folderNode(f, depth, kids, open, open ? build(f.id, depth + 1) : null));
			}
			return list;
		};
		return build(0, 0);
	}

	folderNode(f, depth, hasKids, open, childList) {
		const { h, sprintf } = this.opts.u;
		const { i18n } = this.opts;
		const current = this.view.kind === 'folder' && this.view.id === f.id;

		const toggle = hasKids
			? h('button.isha-imm-side__toggle', {
					type: 'button',
					'aria-expanded': open ? 'true' : 'false',
					'aria-label': sprintf(i18n.toggleFolder, f.name),
					dataset: { focusKey: `toggle-${f.id}` },
					onClick: () => {
						if (this.expanded.has(f.id)) {
							this.expanded.delete(f.id);
						} else {
							this.expanded.add(f.id);
						}
						this.saveExpanded();
						this.render();
					},
			  })
			: h('span.isha-imm-side__spacer', { 'aria-hidden': 'true' });

		const select = this.item(f.name, f.count, current, () => this.opts.onView({ kind: 'folder', id: f.id }), `folder-${f.id}`);
		if (f.keep) {
			select.firstElementChild.append(h('span.isha-imm-side__keep', { text: ` · ${i18n.keptShort}` }));
		}
		const more = h('button.isha-imm-side__more', {
			type: 'button',
			'aria-haspopup': 'menu',
			'aria-expanded': 'false',
			'aria-label': sprintf(i18n.folderActions, f.name),
			title: sprintf(i18n.folderActions, f.name),
			dataset: { focusKey: `more-${f.id}` },
			onClick: (e) => this.opts.onFolderAction('menu', f, e.currentTarget),
		}, h('span', { 'aria-hidden': 'true', text: '…' }));

		const row = h('div.isha-imm-side__row.isha-imm-folder', { draggable: 'true', style: `--depth:${depth}` }, [toggle, select, more]);
		row.addEventListener('dragstart', (e) => {
			this.dragFolder = f.id;
			e.dataTransfer.setData(FOLDER_TYPE, String(f.id));
			e.dataTransfer.effectAllowed = 'move';
		});
		row.addEventListener('dragend', () => {
			this.dragFolder = 0;
			this.clearDropMarks();
		});
		this.dropTarget(row, { kind: 'folder', id: f.id, parent: f.parent });

		return h('li', null, [row, childList]);
	}

	/**
	 * Cây "Theo nội dung": post type (mở ra danh sách bài), taxonomy (mở ra term), cài đặt site.
	 */
	contentTree() {
		const { h, sprintf } = this.opts.u;
		const { i18n } = this.opts;
		const g = this.groups || {};
		if (!g.scanned_at) {
			return h('p.isha-imm-side__empty', { text: i18n.scanPending });
		}
		if (!(g.types || []).length && !(g.taxonomies || []).length && !g.site) {
			return h('p.isha-imm-side__empty', { text: i18n.noUsage });
		}
		const isCurrent = (key) => this.view.kind === 'usedin' && this.view.key === key;
		const list = h('ul.isha-imm-side__list', { role: 'list' });

		const group = (key, label, count, children, selectKey) => {
			const open = this.expandedGroups.has(key);
			const listId = `isha-imm-grp-${key.replace(/[^a-z0-9]/gi, '-')}`;
			const toggle = h('button.isha-imm-side__toggle', {
				type: 'button',
				'aria-expanded': open ? 'true' : 'false',
				'aria-controls': listId,
				'aria-label': sprintf(i18n.toggleFolder, label),
				dataset: { focusKey: `g-toggle-${key}` },
				onClick: () => {
					if (this.expandedGroups.has(key)) {
						this.expandedGroups.delete(key);
					} else {
						this.expandedGroups.add(key);
					}
					this.render();
				},
			});
			const head = selectKey
				? this.item(label, count, isCurrent(selectKey), () => this.opts.onView({ kind: 'usedin', key: selectKey }), `g-${key}`)
				: h('span.isha-imm-side__grouplabel', { text: label });
			const sub = h('ul.isha-imm-side__months', { id: listId, role: 'list', hidden: !open });
			if (open) {
				children(sub);
			}
			list.append(h('li', null, [h('div.isha-imm-side__row', null, [toggle, head]), sub]));
		};

		for (const t of g.types || []) {
			const type = t.key.slice(3);
			group(t.key, t.label, t.count, (sub) => {
				const cached = this.postsCache.get(type);
				if (!cached) {
					sub.append(h('li.isha-imm-side__empty', { text: i18n.loading }));
					this.postsCache.set(type, 'loading');
					this.opts.loadPosts(type).then((posts) => {
						this.postsCache.set(type, posts || []);
						this.render();
					}).catch(() => this.postsCache.delete(type));
					return;
				}
				if (cached === 'loading') {
					sub.append(h('li.isha-imm-side__empty', { text: i18n.loading }));
					return;
				}
				for (const p of cached.slice(0, 15)) {
					sub.append(h('li', null, this.item(p.label, p.count, isCurrent(p.key), () => this.opts.onView({ kind: 'usedin', key: p.key }), `p-${p.key}`)));
				}
				if (cached.length > 15) {
					sub.append(h('li', null, h('button.button-link.isha-imm-side__more-link', { type: 'button', text: sprintf(i18n.findPost, cached.length), onClick: () => this.opts.onFindPost(type, cached) })));
				}
			}, t.key);
		}
		for (const tax of g.taxonomies || []) {
			group(`tax:${tax.key}`, tax.label, 0, (sub) => {
				for (const term of tax.terms) {
					sub.append(h('li', null, this.item(term.label, term.count, isCurrent(term.key), () => this.opts.onView({ kind: 'usedin', key: term.key }), `t-${term.key}`)));
				}
			}, '');
		}
		if (g.site) {
			list.append(h('li', null, h('div.isha-imm-side__row', null, [h('span.isha-imm-side__spacer', { 'aria-hidden': 'true' }), this.item(i18n.siteSettings, g.site, isCurrent('site'), () => this.opts.onView({ kind: 'usedin', key: 'site' }), 'g-site')])));
		}
		return list;
	}

	/**
	 * Tên hiển thị của một khoá "Theo nội dung" (cho tiêu đề vùng giữa).
	 *
	 * @param {string} key Khoá.
	 * @returns {string}
	 */
	usedInLabel(key) {
		const g = this.groups || {};
		if (key === 'site') {
			return this.opts.i18n.siteSettings;
		}
		const type = (g.types || []).find((t) => t.key === key);
		if (type) {
			return type.label;
		}
		for (const tax of g.taxonomies || []) {
			const term = tax.terms.find((t) => t.key === key);
			if (term) {
				return `${tax.label}: ${term.label}`;
			}
		}
		for (const posts of this.postsCache.values()) {
			if (Array.isArray(posts)) {
				const post = posts.find((p) => p.key === key);
				if (post) {
					return post.label;
				}
			}
		}
		return '';
	}

	/**
	 * Bộ lọc đã ghim (gồm bộ có sẵn), theo thứ tự ghim.
	 *
	 * @returns {HTMLElement}
	 */
	savedList() {
		const { h, sprintf } = this.opts.u;
		const { i18n } = this.opts;
		const byId = new Map(this.saved.map((f) => [f.id, f]));
		const pinned = this.pins.map((id) => byId.get(id)).filter(Boolean);
		if (!pinned.length) {
			return h('p.isha-imm-side__empty', { text: i18n.noPinned });
		}
		const list = h('ul.isha-imm-side__list', { role: 'list' });
		for (const f of pinned) {
			const current = this.savedId === f.id;
			const select = this.item(f.name, null, current, () => this.opts.onSavedAction('open', f), `sf-${f.id}`);
			const more = h('button.isha-imm-side__more', {
				type: 'button',
				'aria-haspopup': 'menu',
				'aria-expanded': 'false',
				'aria-label': sprintf(i18n.savedActions, f.name),
				title: sprintf(i18n.savedActions, f.name),
				dataset: { focusKey: `sfmore-${f.id}` },
				onClick: (e) => this.opts.onSavedAction('menu', f, e.currentTarget),
			}, h('span', { 'aria-hidden': 'true', text: '…' }));
			list.append(h('li', null, h('div.isha-imm-side__row', null, [h('span.isha-imm-side__spacer', { 'aria-hidden': 'true' }), select, more])));
		}
		return list;
	}

	dateTree() {
		const { h, sprintf } = this.opts.u;
		const { i18n } = this.opts;
		const years = new Map();
		for (const row of this.months) {
			if (!years.has(row.y)) {
				years.set(row.y, { count: 0, months: [] });
			}
			const year = years.get(row.y);
			year.count += row.count;
			year.months.push(row);
		}
		if (!years.size) {
			return h('p.isha-imm-side__empty', { text: i18n.noDates });
		}

		const tree = h('ul.isha-imm-side__list', { role: 'list' });
		for (const [y, info] of years) {
			const open = this.expandedYears.has(y);
			const listId = `isha-imm-year-${y}`;
			const monthList = h('ul.isha-imm-side__months', { id: listId, role: 'list', hidden: !open });
			for (const row of info.months) {
				const key = `${row.y}-${String(row.m).padStart(2, '0')}`;
				monthList.append(h('li', null, this.item(sprintf(i18n.month, row.m), row.count, this.ym === key, () => this.opts.onDate(this.ym === key ? '' : key), `m-${key}`)));
			}
			const toggle = h('button.isha-imm-side__toggle', {
				type: 'button',
				'aria-expanded': open ? 'true' : 'false',
				'aria-controls': listId,
				'aria-label': String(y),
				dataset: { focusKey: `y-toggle-${y}` },
				onClick: () => {
					if (this.expandedYears.has(y)) {
						this.expandedYears.delete(y);
					} else {
						this.expandedYears.add(y);
					}
					this.render();
				},
			});
			tree.append(
				h('li', null, [
					h('div.isha-imm-side__row', null, [toggle, this.item(String(y), info.count, this.ym === String(y), () => this.opts.onDate(this.ym === String(y) ? '' : String(y)), `y-${y}`)]),
					monthList,
				])
			);
		}
		return tree;
	}

	/**
	 * Một mục bấm được kèm số đếm.
	 */
	item(label, count, current, onClick, focusKey) {
		const { h } = this.opts.u;
		return h('button.isha-imm-side__item', { type: 'button', class: current ? 'is-current' : null, 'aria-current': current ? 'true' : null, onClick, dataset: { focusKey } }, [
			h('span.isha-imm-side__label', { text: label }),
			count === null ? null : h('span.isha-imm-side__count', { text: this.opts.fmt.number(count) }),
		]);
	}

	/* --- Kéo thả --------------------------------------------------------------- */

	/**
	 * Biến một phần tử thành đích thả.
	 *
	 * @param {HTMLElement} el Phần tử.
	 * @param {Object} target { kind: folder|none, id, parent }.
	 */
	dropTarget(el, target) {
		const accepts = (e) => {
			const types = Array.from(e.dataTransfer.types || []);
			if (types.includes(ITEMS_TYPE)) {
				return 'items';
			}
			if (types.includes(FOLDER_TYPE)) {
				return target.kind === 'folder' ? 'folder' : '';
			}
			if (types.includes('Files')) {
				return 'files';
			}
			return '';
		};

		const zoneFor = (e) => {
			const kind = accepts(e);
			if (kind !== 'folder') {
				return kind ? 'into' : '';
			}
			const id = this.dragFolder;
			if (!id || id === target.id) {
				return '';
			}
			const edge = this.edgeZone(el, e);
			if (edge) {
				return this.canDropFolder(id, target.parent) ? edge : '';
			}
			return this.canDropFolder(id, target.id) ? 'into' : '';
		};

		el.addEventListener('dragover', (e) => {
			const zone = zoneFor(e);
			if (!zone) {
				return;
			}
			const kind = accepts(e);
			e.preventDefault();
			e.dataTransfer.dropEffect = kind === 'files' ? 'copy' : 'move';
			this.clearDropMarks(el);
			el.classList.remove('is-drop-into', 'is-drop-before', 'is-drop-after');
			el.classList.add(`is-drop-${zone}`);
		});
		el.addEventListener('dragleave', (e) => {
			if (!el.contains(e.relatedTarget)) {
				el.classList.remove('is-drop-into', 'is-drop-before', 'is-drop-after');
			}
		});
		el.addEventListener('drop', (e) => {
			const kind = accepts(e);
			const zone = zoneFor(e);
			this.clearDropMarks();
			if (!kind || !zone) {
				return;
			}
			e.preventDefault();
			if (kind === 'items') {
				let ids = [];
				try {
					ids = JSON.parse(e.dataTransfer.getData(ITEMS_TYPE) || '[]');
				} catch (err) {
					ids = [];
				}
				if (ids.length) {
					this.opts.onDropItems(target, ids);
				}
			} else if (kind === 'files') {
				this.opts.onDropFiles(target.kind === 'folder' ? target.id : 0, e.dataTransfer.files);
			} else {
				const id = this.dragFolder;
				if (zone === 'into') {
					this.opts.onMoveFolder(id, target.id, 0);
				} else {
					const siblings = this.children(target.parent).filter((f) => f.id !== id);
					const index = siblings.findIndex((f) => f.id === target.id);
					const next = siblings[index + 1];
					this.opts.onMoveFolder(id, target.parent, zone === 'before' ? target.id : next ? next.id : 0);
				}
			}
		});
	}

	/**
	 * Vùng mép trên/dưới (25%) của hàng.
	 */
	edgeZone(el, e) {
		const rect = el.getBoundingClientRect();
		const y = e.clientY - rect.top;
		if (y < rect.height * 0.25) {
			return 'before';
		}
		if (y > rect.height * 0.75) {
			return 'after';
		}
		return '';
	}

	/**
	 * Thả thư mục `id` vào trong `target` có hợp lệ không (không vào chính nó hoặc con cháu của nó). target 0 = gốc.
	 */
	canDropFolder(id, target) {
		if (!id) {
			return false;
		}
		if (!target) {
			return true;
		}
		if (id === target) {
			return false;
		}
		return !this.ancestors(target).includes(id);
	}

	clearDropMarks(except) {
		for (const el of this.root.querySelectorAll('.is-drop-into, .is-drop-before, .is-drop-after')) {
			if (el !== except) {
				el.classList.remove('is-drop-into', 'is-drop-before', 'is-drop-after');
			}
		}
	}
}
