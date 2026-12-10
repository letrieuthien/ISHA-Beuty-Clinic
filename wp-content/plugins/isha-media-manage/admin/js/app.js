/**
 * Màn hình ISHA Media: điểm vào (ES module, nạp bởi ISHA_IMM_Admin::enqueue).
 *
 * Bố cục ba cột: sidebar (Thư viện / Thư mục / Theo nội dung / Dọn dẹp / Theo thời gian) · thanh công cụ + lưới ảo
 * · inspector. Trạng thái nằm trên URL (folder, scope, used_in, view, type, ym, q, exact, f = cây bộ lọc, sf = bộ lọc
 * đã lưu, sort, item) nên tải lại trang hay gửi link vẫn mở đúng chỗ.
 * Không có bước build: các module con được nạp động kèm ?ver= để trình duyệt luôn lấy bản mới sau khi cập nhật.
 *
 * Cùng giao diện được nhúng vào hộp chọn media của WordPress (tab "ISHA Media", xem classic/media-modal.js) qua mount()
 * với opts.picker: khi đó trạng thái không ghi lên URL, phím tắt chỉ bắt trong vùng giao diện, không có upload riêng
 * (dùng tab "Tải lên tệp mới" của WordPress), không có thùng rác, gộp trùng, thay file.
 */

const pageRoot = document.getElementById('isha-imm-app');
const configEl = document.getElementById('isha-imm-config');

if (pageRoot && configEl) {
	mount(pageRoot, JSON.parse(configEl.textContent)).catch((err) => {
		pageRoot.dataset.state = 'error';
		pageRoot.textContent = (err && err.message) || 'ISHA Media: không khởi động được.';
	});
}

/**
 * Dựng giao diện ISHA Media trong một phần tử.
 *
 * @param {HTMLElement} root Phần tử chứa.
 * @param {Object} cfg Cấu hình (như #isha-imm-config).
 * @param {Object} [opts] { picker: { multiple, types: string[]|null, selected: number[], onChange(ids), onChoose() } }.
 * @returns {Promise<{destroy: Function}>}
 */
export async function mount(root, cfg, opts = {}) {
	const picker = opts.picker || null;
	const embedded = !!picker;
	const canUpload = !!cfg.canUpload && !embedded;
	let destroyed = false;
	// File đang chọn trong hộp chọn media: giữ qua các lần đổi bộ lọc như hộp chọn gốc của WordPress.
	let picked = picker ? (picker.selected || []).map(Number).filter(Boolean) : [];
	const v = encodeURIComponent(cfg.version || '');
	const load = (name) => import(`./modules/${name}.js?ver=${v}`);
	const [u, apiMod, gridMod, sideMod, inspMod, upMod, dlgMod, galMod, filtMod, sugMod, dupMod] = await Promise.all([
		load('util'),
		load('api'),
		load('grid'),
		load('sidebar'),
		load('inspector'),
		load('upload'),
		load('dialogs'),
		load('gallery'),
		load('filters'),
		load('suggest'),
		load('dupes'),
	]);

	const { h, sprintf, debounce } = u;
	const i18n = cfg.i18n;
	const fmt = u.formatters(cfg.locale);
	const api = apiMod.createApi(cfg);
	const dialogs = new dlgMod.Dialogs({ u, i18n });

	/* --- Trạng thái ---------------------------------------------------------------- */

	const ALL_TYPES = [
		['all', i18n.typeAll],
		['image', i18n.typeImage],
		['video', i18n.typeVideo],
		['audio', i18n.typeAudio],
		['document', i18n.typeDocument],
		['other', i18n.typeOther],
	];
	// Hộp chọn chỉ nhận một số loại (vd field ảnh): chỉ hiện các loại đó, bỏ "Tất cả".
	const allowedTypes = picker && picker.types && picker.types.length ? picker.types : null;
	const TYPES = allowedTypes ? ALL_TYPES.filter(([key]) => allowedTypes.includes(key)) : ALL_TYPES;
	const defaultType = TYPES[0][0];
	const SORTS = [
		['date_desc', i18n.sortDateDesc],
		['date_asc', i18n.sortDateAsc],
		['title_asc', i18n.sortTitle],
		['size_desc', i18n.sortSize],
	];
	const SCOPES = [
		['current', i18n.scopeCurrent],
		['deep', i18n.scopeDeep],
		['all', i18n.scopeAll],
	];

	const params = new URLSearchParams(embedded ? '' : window.location.search);
	const view = { kind: 'all', id: 0 };
	if (params.get('folder') === 'none') {
		view.kind = 'none';
	} else if (Number(params.get('folder')) > 0) {
		view.kind = 'folder';
		view.id = Number(params.get('folder'));
	} else if (/^(site|pt:[a-z0-9_-]+|post:\d+|term:\d+)$/.test(params.get('used_in') || '')) {
		view.kind = 'usedin';
		view.key = params.get('used_in');
	} else if (params.get('view') === 'unused' || params.get('view') === 'trash' || params.get('view') === 'dupes') {
		view.kind = params.get('view');
	}
	const state = {
		view,
		scope: SCOPES.some(([key]) => key === params.get('scope')) ? params.get('scope') : 'deep',
		type: TYPES.some(([key]) => key === params.get('type')) ? params.get('type') : defaultType,
		ym: /^\d{4}(-\d{2})?$/.test(params.get('ym') || '') ? params.get('ym') : '',
		q: (params.get('q') || '').slice(0, 200),
		sort: SORTS.some(([key]) => key === params.get('sort')) ? params.get('sort') : 'date_desc',
		item: Number(params.get('item')) || 0,
		filter: null,
		saved: '',
		exact: params.get('exact') === '1',
	};
	const data = {
		filters: cfg.filters || [],
		pins: cfg.pins || [],
		folders: cfg.folders || [],
		uncategorized: cfg.uncategorized || 0,
		facets: { types: {}, months: [] },
		groups: { types: [], taxonomies: [], site: 0, scanned_at: (cfg.status && cfg.status.scanned_at) || 0 },
		cleanup: { trash: 0, unused: 0 },
		dupes: cfg.dupes || { groups: 0, files: 0 },
	};
	// Bộ lọc từ URL: bộ đã lưu (sf) ưu tiên hơn cây rời (f).
	if (params.get('sf')) {
		const saved = data.filters.find((f) => f.id === params.get('sf'));
		if (saved && saved.tree) {
			state.filter = saved.tree;
			state.saved = saved.id;
		}
	} else if (params.get('f')) {
		state.filter = filtMod.pruneTree(filtMod.decodeTree(params.get('f')));
	}

	let cursor = '';
	let loadingMore = false;
	let listController = null;

	/* --- Khung giao diện ------------------------------------------------------------ */

	const side = h('nav.isha-imm__side.isha-glass', { 'aria-label': i18n.navLabel });
	const sideNav = h('div.isha-imm-side');
	const sideFoot = h('div.isha-imm-side__foot');
	side.append(sideNav, sideFoot);

	const searchInput = h('input.isha-imm-search__input', { type: 'search', id: 'isha-imm-search', placeholder: i18n.search, autocomplete: 'off', value: state.q });
	const search = h('div.isha-imm-search', { role: 'search' }, [
		h('label.screen-reader-text', { for: 'isha-imm-search', text: i18n.searchLabel }),
		searchInput,
		h('kbd.isha-imm-search__key', { 'aria-hidden': 'true', text: '/' }),
	]);

	const scopeSelect = h('select.isha-imm-sort__select', { id: 'isha-imm-scope' });
	for (const [key, label] of SCOPES) {
		scopeSelect.append(h('option', { value: key, text: label, selected: state.scope === key }));
	}
	scopeSelect.addEventListener('change', () => setState({ scope: scopeSelect.value }));
	const scope = h('div.isha-imm-sort', null, [h('label', { for: 'isha-imm-scope', text: i18n.scopeLabel }), scopeSelect]);

	const sortSelect = h('select.isha-imm-sort__select', { id: 'isha-imm-sort' });
	for (const [key, label] of SORTS) {
		sortSelect.append(h('option', { value: key, text: label, selected: state.sort === key }));
	}
	sortSelect.addEventListener('change', () => setState({ sort: sortSelect.value }));
	const sort = h('div.isha-imm-sort', null, [h('label', { for: 'isha-imm-sort', text: i18n.sortLabel }), sortSelect]);

	const segButtons = new Map();
	const segs = h('div.isha-imm-seg', { role: 'group', 'aria-label': i18n.typeLabel });
	for (const [key, label] of TYPES) {
		const count = h('span.isha-imm-seg__count');
		const btn = h('button.isha-imm-seg__btn', { type: 'button', 'aria-pressed': state.type === key ? 'true' : 'false', dataset: { type: key } }, [h('span', { text: label }), count]);
		btn.addEventListener('click', () => setState({ type: key }));
		segButtons.set(key, { btn, count });
		segs.append(btn);
	}

	const filterCount = h('span.isha-imm-seg__count');
	const filterBtn = h('button.isha-imm-seg__btn.isha-imm-filter-btn', { type: 'button', 'aria-expanded': 'false', 'aria-controls': 'isha-imm-filter', onClick: () => toggleFilterPanel() }, [h('span', { text: i18n.fButton }), filterCount]);
	const filterPanelEl = h('section.isha-imm-filter.isha-glass', { id: 'isha-imm-filter', hidden: true, 'aria-labelledby': 'isha-imm-filter-title' });

	const slideshowBtn = h('button.button.isha-imm-slideshow-btn', { type: 'button', text: i18n.slideshow, onClick: () => openGallery(state.item) });
	const fileInput = h('input', { type: 'file', multiple: true, hidden: true, tabindex: '-1' });
	const uploadBtn = canUpload ? h('button.button.button-primary.isha-imm-upload-btn', { type: 'button', text: i18n.upload, onClick: () => fileInput.click() }) : null;

	const toolbar = h('div.isha-imm__toolbar.isha-glass', null, [
		h('div.isha-imm__toolbar-row', null, [search, scope, sort, uploadBtn, fileInput]),
		h('div.isha-imm__toolbar-row', null, [segs, filterBtn, slideshowBtn]),
	]);

	const heading = h('div.isha-imm__heading');
	const summary = h('p.isha-imm__summary', { 'aria-live': 'polite' });
	const bulkCount = h('span.isha-imm-bulk__count');
	const bulkMove = h('button.button', { type: 'button', text: i18n.moveTo, onClick: () => chooseFolderFor(grid.getSelection()) });
	const bulkRename = h('button.button', { type: 'button', text: i18n.renameBulk, onClick: () => renameDialog(grid.getSelection()) });
	const bulkZip = cfg.canZip ? h('button.button', { type: 'button', text: i18n.exportZip, onClick: () => exportDialog(grid.getSelection()) }) : null;
	const bulkTrash = h('button.button', { type: 'button', text: i18n.moveToTrash, onClick: () => trashItems(grid.getSelection()) });
	const bulkRestore = h('button.button', { type: 'button', text: i18n.restore, onClick: () => restoreItems(grid.getSelection()) });
	const bulkPurge = cfg.canPurge ? h('button.button.is-danger-link', { type: 'button', text: i18n.purge, onClick: () => purgeItems(grid.getSelection()) }) : null;
	const bulk = h('div.isha-imm-bulk', { role: 'region', 'aria-label': i18n.selection, hidden: true }, [
		bulkCount,
		bulkMove,
		bulkRename,
		bulkZip,
		bulkTrash,
		bulkRestore,
		bulkPurge,
		h('button.button-link', { type: 'button', text: i18n.clearSelection, onClick: () => clearSelection() }),
	]);
	const viewNote = h('div.isha-imm__viewnote', { hidden: true });
	const activeFilters = h('div.isha-imm-active', { hidden: true, role: 'region', 'aria-label': i18n.fActive });
	const fuzzyNote = h('p.isha-imm__fuzzy', { hidden: true, 'aria-live': 'polite' });
	const banner = h('div.isha-imm__banner', { role: 'status', 'aria-live': 'polite', hidden: true });
	const notice = h('div.isha-imm__notice', { role: 'status', 'aria-live': 'polite' });
	const message = h('div.isha-imm__message', { hidden: true });
	const scroller = h('div.isha-imm__scroller', { tabindex: '-1' });
	const dupesEl = h('div.isha-imm-dupes', { hidden: true });
	const dropHint = h('div.isha-imm__drop', { 'aria-hidden': 'true' });
	const tray = h('section.isha-imm-upload.isha-glass', { hidden: true, 'aria-label': i18n.uploadsTitle });
	const main = h('section.isha-imm__main', { 'aria-labelledby': 'isha-imm-heading' }, [
		h('h2.screen-reader-text', { id: 'isha-imm-heading', text: i18n.title }),
		toolbar,
		filterPanelEl,
		banner,
		h('div.isha-imm__bar', null, [heading, summary]),
		activeFilters,
		fuzzyNote,
		viewNote,
		bulk,
		notice,
		message,
		dupesEl,
		scroller,
		dropHint,
		tray,
	]);
	const inspectorEl = h('aside.isha-imm__inspector.isha-glass', { hidden: true, 'aria-labelledby': 'isha-imm-insp-title' });

	root.replaceChildren(side, main, inspectorEl);
	root.dataset.state = 'ready';

	/* --- Module ---------------------------------------------------------------------- */

	const grid = new gridMod.VirtualGrid(scroller, {
		u,
		fmt,
		i18n,
		label: i18n.gridLabel,
		multiple: picker ? !!picker.multiple : true,
		// Hộp chọn kiểu "add" (vd thêm ảnh vào liệu trình): bấm từng ảnh để thêm/bỏ, như tab gốc của WordPress.
		toggle: !!(picker && picker.multiple === 'add'),
		onToggle: (item, on) => {
			if (on) {
				// Xem chi tiết file vừa thêm, không đổi phần chọn.
				if (inspector.open(item.id, item)) {
					state.item = item.id;
					root.classList.add('has-inspector');
				}
			} else if (state.item === item.id && inspector.isOpen && !inspector.isDirty()) {
				inspector.close();
				root.classList.remove('has-inspector');
				state.item = 0;
			}
		},
		onSelect: (item) => select(item),
		onSelectionChange: (ids) => selectionChanged(ids),
		// Nhấp đúp trong hộp chọn: chọn file đó và bấm luôn nút "Chọn".
		onActivate: picker
			? (item) => {
				grid.setSelected(item.id);
				selectionChanged([item.id]);
				picker.onChoose();
			}
			: null,
		onPreview: (index) => {
			const item = grid.itemAt(index);
			openGallery(item ? item.id : 0);
		},
		onNeedMore: () => loadMore(),
	});

	const sidebar = new sideMod.Sidebar(sideNav, {
		u,
		fmt,
		i18n,
		picker: embedded,
		onView: (next) => setState({ view: next, ym: '', item: state.item }),
		onDate: (ym) => setState({ ym }),
		onFolderAction: (action, folder, anchor) => folderAction(action, folder, anchor),
		onSavedAction: (action, f, anchor) => savedAction(action, f, anchor),
		onDropItems: (target, ids) => dropItems(target, ids),
		onDropFiles: (folder, files) => uploadFiles(files, folder),
		onMoveFolder: (id, parent, before) => moveFolder(id, parent, before),
		loadPosts: (type) => api.usagePosts(type).then((res) => res.posts),
		onFindPost: async (type, posts) => {
			const choice = await dialogs.pick({ title: i18n.findPostTitle, options: posts.map((p) => ({ value: p.key, label: p.label, count: p.count })) });
			if (choice && choice.value) {
				setState({ view: { kind: 'usedin', key: choice.value }, ym: '' });
			}
		},
	});

	const inspector = new inspMod.Inspector(inspectorEl, {
		u,
		fmt,
		i18n,
		api,
		picker: embedded,
		onSaved: (d) => grid.updateItem(d.id, { title: d.title, alt_state: d.alt_state }),
		onClose: () => {
			root.classList.remove('has-inspector');
			const last = state.item;
			state.item = 0;
			// Trong hộp chọn, đóng chi tiết không bỏ chọn file (file vẫn sẽ được chèn khi bấm "Chọn").
			if (!embedded) {
				grid.setSelected(0);
				selectionChanged([]);
			}
			syncUrl();
			grid.focusSelected(last);
		},
		onChangeFolder: (id) => chooseFolderFor([id]),
		onTrash: (id) => trashItems([id]),
		onRestore: (id) => restoreItems([id]),
		onPurge: (id) => purgeItems([id]),
		onReplace: (id, file) => replaceFile(id, file),
		onRestoreVersion: (id, version) => restoreVersion(id, version),
		onPickLang: async (id) => {
			const picked = await pickImage(i18n.langPickTitle, id);
			if (picked) {
				pairLang(id, picked);
			}
		},
		onPairLang: (id, variant) => pairLang(id, variant),
		onUnpairLang: async (id) => {
			try {
				await api.unpairLang(id);
				say(i18n.langUnpaired);
				inspector.refresh();
				refreshGroups();
			} catch (err) {
				say(errorText(err));
			}
		},
		onOpenItem: (id) => {
			const item = grid.items.find((x) => x.id === id);
			select(item || { id });
		},
		onKeep: async (id, keep) => {
			try {
				await api.keep(id, keep);
				say(keep ? i18n.keptOn : i18n.keptOff);
				inspector.refresh();
				refreshGroups();
				if (state.view.kind === 'unused') {
					reload();
				}
			} catch (err) {
				say(errorText(err));
			}
		},
	});

	// Quyết định "áp dụng cho các file trùng còn lại" trong một lượt upload.
	let uploadDecisions = {};
	const uploader = new upMod.Uploader(tray, {
		u,
		fmt,
		i18n,
		cfg,
		precheck: (file, folder) => precheckUpload(file, folder),
		onDone: () => {
			uploadDecisions = {};
			refreshFolders();
			refreshStatus();
			reload();
		},
	});

	const gallery = new galMod.Gallery({
		u,
		fmt,
		i18n,
		getItems: () => grid.items,
		onClose: (id) => grid.focusSelected(id),
	});

	const dupesView = new dupMod.DupesView(dupesEl, {
		u,
		fmt,
		i18n,
		api,
		dialogs,
		say: (text) => say(text),
		errorText: (err) => errorText(err),
		onOpenItem: (id) => select({ id }),
		onChanged: (res) => applyFolders(res),
	});

	const panel = new filtMod.FilterPanel(filterPanelEl, {
		u,
		fmt,
		i18n,
		schema: cfg.filterSchema,
		onApply: (tree) => applyFilter(tree, ''),
		onSave: (tree) => saveFilter(tree),
		onUpdate: (tree) => updateSavedFilter(tree),
		onClose: () => {
			filterBtn.setAttribute('aria-expanded', 'false');
			filterBtn.focus();
		},
	});

	const suggest = new sugMod.SearchSuggest(searchInput, search, {
		u,
		i18n,
		api,
		onPick: (item) => {
			if (item.kind === 'folder') {
				searchInput.value = '';
				setState({ view: { kind: 'folder', id: Number(item.value) }, q: '', ym: '' });
			} else if (item.kind === 'post') {
				searchInput.value = '';
				setState({ view: { kind: 'usedin', key: item.value }, q: '', ym: '' });
			} else {
				searchInput.value = item.value;
				runSearch.cancel();
				setState({ q: item.value });
			}
		},
	});

	fileInput.addEventListener('change', () => {
		if (fileInput.files && fileInput.files.length) {
			uploadFiles(fileInput.files, currentFolder());
		}
		fileInput.value = '';
	});

	if (!embedded) {
		const footLinks = h('p.isha-imm-side__links');
		if (cfg.envUrl) {
			footLinks.append(h('a', { href: cfg.envUrl, text: i18n.envCheck }));
		}
		footLinks.append(h('a', { href: cfg.classicUrl, text: i18n.classic }));
		sideFoot.append(footLinks);
	}

	/* --- Trạng thái và URL -------------------------------------------------------------- */

	function currentFolder() {
		return state.view.kind === 'folder' ? state.view.id : 0;
	}

	function queryParams() {
		const p = { type: state.type, ym: state.ym, q: state.q, sort: state.sort };
		if (state.filter) {
			p.filter = JSON.stringify(state.filter);
		}
		if (state.exact && state.q) {
			p.exact = 1;
		}
		if (state.view.kind === 'none') {
			p.folder = 'none';
		} else if (state.view.kind === 'folder') {
			p.folder = state.view.id;
			p.scope = state.scope;
		} else if (state.view.kind === 'usedin') {
			p.used_in = state.view.key;
		} else if (state.view.kind === 'unused') {
			p.usage = 'unused';
		} else if (state.view.kind === 'trash') {
			p.trash = 1;
		}
		return p;
	}

	function syncUrl() {
		if (embedded) {
			return;
		}
		const url = new URL(window.location.href);
		for (const key of ['folder', 'used_in', 'view', 'usage', 'trash', 'scope', 'type', 'ym', 'q', 'exact', 'f', 'sf', 'sort', 'item']) {
			url.searchParams.delete(key);
		}
		const p = queryParams();
		delete p.usage;
		delete p.trash;
		delete p.filter;
		if (state.saved) {
			url.searchParams.set('sf', state.saved);
		} else if (state.filter) {
			url.searchParams.set('f', filtMod.encodeTree(state.filter));
		}
		if (state.view.kind === 'unused' || state.view.kind === 'trash' || state.view.kind === 'dupes') {
			p.view = state.view.kind;
		}
		for (const [key, value] of Object.entries(p)) {
			const isDefault = (key === 'type' && value === defaultType) || (key === 'sort' && value === 'date_desc') || (key === 'scope' && value === 'deep') || value === '' || value === 0;
			if (!isDefault) {
				url.searchParams.set(key, String(value));
			}
		}
		if (state.item) {
			url.searchParams.set('item', String(state.item));
		}
		window.history.replaceState(null, '', url.toString());
	}

	function setState(patch) {
		if ('q' in patch && patch.q !== state.q && !('exact' in patch)) {
			patch.exact = false;
		}
		Object.assign(state, patch);
		for (const [key, { btn }] of segButtons) {
			btn.setAttribute('aria-pressed', key === state.type ? 'true' : 'false');
		}
		scope.hidden = state.view.kind !== 'folder';
		syncUrl();
		renderSidebar();
		renderActiveFilters();
		reload();
	}

	function hasFilters() {
		return state.type !== defaultType || state.ym !== '' || state.q !== '' || !!state.filter;
	}

	function viewTitle() {
		if (state.view.kind === 'none') {
			return i18n.uncategorized;
		}
		if (state.view.kind === 'folder') {
			const names = sidebar.trail(state.view.id);
			return names.length ? names.join(' / ') : i18n.folders;
		}
		if (state.view.kind === 'usedin') {
			return sprintf(i18n.usedInTitle, sidebar.usedInLabel(state.view.key) || i18n.byContent);
		}
		if (state.view.kind === 'unused') {
			return i18n.unusedView;
		}
		if (state.view.kind === 'trash') {
			return i18n.trashView;
		}
		if (state.view.kind === 'dupes') {
			return i18n.dupesView;
		}
		return i18n.allMedia;
	}

	function renderSidebar() {
		const total = data.folders.reduce((sum, f) => sum + f.count, 0) + data.uncategorized;
		sidebar.update({
			saved: data.filters,
			pins: data.pins,
			savedId: state.saved,
			folders: data.folders,
			uncategorized: data.uncategorized,
			total,
			months: data.facets.months || [],
			view: state.view,
			ym: state.ym,
			groups: data.groups,
			cleanup: data.cleanup,
			dupes: data.dupes,
		});
		heading.textContent = viewTitle();
		const inTrash = state.view.kind === 'trash';
		bulkMove.hidden = inTrash;
		bulkTrash.hidden = inTrash;
		bulkRename.hidden = inTrash;
		bulkRestore.hidden = !inTrash;
		if (bulkPurge) {
			bulkPurge.hidden = !inTrash;
		}
		if (embedded) {
			// Hộp chọn chỉ để chọn: thanh chọn nhiều chỉ còn số file và "Bỏ chọn".
			for (const btn of [bulkMove, bulkRename, bulkZip, bulkTrash, bulkRestore, bulkPurge]) {
				if (btn) {
					btn.hidden = true;
				}
			}
		}
		renderViewNote();
	}

	function renderViewNote() {
		viewNote.replaceChildren();
		viewNote.hidden = true;
		if (state.view.kind === 'unused') {
			const at = data.groups.scanned_at;
			viewNote.append(
				h('p', { text: at ? sprintf(i18n.unusedNote, fmt.date(new Date(at * 1000).toISOString())) : i18n.scanPending }),
				h('button.button-link', { type: 'button', text: i18n.rescan, onClick: () => rescan() })
			);
			viewNote.hidden = false;
		} else if (state.view.kind === 'trash') {
			viewNote.append(h('p', { text: i18n.trashNote }));
			viewNote.hidden = false;
		}
	}

	function say(text) {
		notice.textContent = text;
		notice.classList.add('is-visible');
		clearTimeout(say.timer);
		say.timer = setTimeout(() => notice.classList.remove('is-visible'), 4000);
	}

	function showMessage(text, action) {
		message.replaceChildren(...[h('p', { text }), action].filter(Boolean));
		message.hidden = false;
	}

	/* --- Tải dữ liệu ----------------------------------------------------------------- */

	async function reload() {
		if (listController) {
			listController.abort();
		}
		listController = new AbortController();
		const signal = listController.signal;
		const isDupes = state.view.kind === 'dupes';
		root.classList.toggle('is-dupes', isDupes);
		dupesEl.hidden = !isDupes;
		if (isDupes) {
			summary.textContent = sprintf(i18n.dupeSummary, fmt.number(data.dupes.groups), fmt.number(data.dupes.files));
			message.hidden = true;
			dupesView.load();
			// Cây thời gian ở cột trái vẫn cần số đếm.
			api.facets(queryParams(), signal).then((facetData) => {
				data.facets = facetData;
				renderSidebar();
			}).catch(() => null);
			return;
		}
		cursor = '';
		loadingMore = false;
		root.dataset.busy = 'true';
		summary.textContent = i18n.loading;
		message.hidden = true;

		try {
			const [page, facetData] = await Promise.all([api.items(queryParams(), signal), api.facets(queryParams(), signal)]);
			data.facets = facetData;
			cursor = page.next_cursor || '';
			grid.setData(page.items, page.total || 0, !!cursor);
			if (embedded) {
				grid.setSelection(picked);
			} else if (state.item) {
				grid.setSelected(state.item);
			}
			selectionChanged(grid.getSelection());
			renderFacets();
			renderSidebar();
			const total = page.total || 0;
			summary.textContent = sprintf(i18n.results, fmt.number(total));
			renderFuzzy(page.corrected || '');
			if (state.q) {
				rememberSearch(state.q);
			}

			if (!total) {
				if (hasFilters()) {
					showMessage(i18n.emptyFiltered, h('button.button', { type: 'button', text: i18n.clearFilters, onClick: clearFilters }));
				} else if (state.view.kind === 'folder') {
					showMessage(i18n.emptyFolder, null);
				} else if (state.view.kind === 'none') {
					showMessage(i18n.emptyUncategorized, null);
				} else if (state.view.kind === 'unused') {
					showMessage(data.groups.scanned_at ? i18n.emptyUnused : i18n.scanPending, null);
				} else if (state.view.kind === 'trash') {
					showMessage(i18n.emptyTrash, null);
				} else if (state.view.kind === 'usedin') {
					showMessage(i18n.emptyUsedIn, null);
				} else {
					showMessage(i18n.emptyLibrary, null);
				}
			}
		} catch (err) {
			if (apiMod.isAbort(err)) {
				return;
			}
			summary.textContent = '';
			if (err.code === 'isha_imm_bad_filter') {
				// Bộ lọc không hợp lệ (vd trường đã bỏ): báo trong panel, cho phép xoá bộ lọc.
				showMessage(err.message, h('button.button', { type: 'button', text: i18n.fClear, onClick: () => applyFilter(null, '') }));
				panel.showError(err.message);
				return;
			}
			showMessage(`${i18n.loadError} ${err.message || ''}`.trim(), h('button.button', { type: 'button', text: i18n.retry, onClick: reload }));
		} finally {
			if (!signal.aborted) {
				root.dataset.busy = 'false';
			}
		}
	}

	async function loadMore() {
		if (loadingMore || !cursor) {
			return;
		}
		loadingMore = true;
		const signal = listController ? listController.signal : undefined;
		try {
			// Trang sau lấy 120 file: kéo thanh cuộn xuống xa thì cần ít lượt tải hơn (keyset không nhảy cóc được).
			const page = await api.items({ ...queryParams(), cursor, per_page: 120 }, signal);
			cursor = page.next_cursor || '';
			loadingMore = false; // Nhả cờ trước khi vẽ: lưới có thể đòi trang kế tiếp ngay trong append().
			grid.append(page.items, !!cursor);
		} catch (err) {
			if (!apiMod.isAbort(err)) {
				showMessage(`${i18n.loadError} ${err.message || ''}`.trim(), h('button.button', { type: 'button', text: i18n.retry, onClick: () => loadMore() }));
			}
		} finally {
			loadingMore = false;
		}
	}

	async function refreshFolders() {
		try {
			const res = await api.folders();
			data.folders = res.folders;
			data.uncategorized = res.uncategorized;
			renderSidebar();
		} catch (err) {
			// Không chặn giao diện.
		}
	}

	function applyFolders(res) {
		if (res && res.folders) {
			data.folders = res.folders;
			data.uncategorized = res.uncategorized;
		}
		if (res && res.dupes) {
			data.dupes = res.dupes;
			if (state.view.kind === 'dupes') {
				summary.textContent = sprintf(i18n.dupeSummary, fmt.number(data.dupes.groups), fmt.number(data.dupes.files));
			}
		}
		if (res && res.cleanup) {
			data.cleanup = res.cleanup;
		}
		renderSidebar();
	}

	async function refreshGroups() {
		try {
			const res = await api.usageGroups();
			data.groups = res;
			data.cleanup = res.cleanup || data.cleanup;
			sidebar.postsCache.clear();
			renderSidebar();
		} catch (err) {
			// Không chặn giao diện.
		}
	}

	async function rescan() {
		try {
			const status = await api.usageScan();
			say(i18n.rescanQueued);
			if (renderStatus(status)) {
				tickLoop(status.indexed, true);
			}
		} catch (err) {
			say(errorText(err));
		}
	}

	/* --- Thùng rác ---------------------------------------------------------------------- */

	async function trashItems(ids) {
		if (!ids.length) {
			return;
		}
		try {
			const res = await api.trash(ids);
			applyFolders(res);
			let text = sprintf(i18n.trashed, fmt.number(res.done.length));
			if (res.used.length) {
				text += ' ' + sprintf(i18n.trashSkippedUsed, fmt.number(res.used.length));
			}
			if (res.denied.length) {
				text += ' ' + sprintf(i18n.skippedDenied, fmt.number(res.denied.length));
			}
			say(text);
			if (res.done.includes(state.item) && inspector.isOpen) {
				inspector.close();
				root.classList.remove('has-inspector');
				state.item = 0;
				syncUrl();
			}
			reload();
		} catch (err) {
			say(errorText(err));
		}
	}

	async function restoreItems(ids) {
		if (!ids.length) {
			return;
		}
		try {
			const res = await api.restore(ids);
			applyFolders(res);
			say(sprintf(i18n.restored, fmt.number(res.done.length)));
			reload();
			inspector.refresh();
		} catch (err) {
			say(errorText(err));
		}
	}

	async function purgeItems(ids) {
		if (!ids.length) {
			return;
		}
		const ok = await dialogs.confirm({
			title: sprintf(i18n.purgeTitle, fmt.number(ids.length)),
			message: i18n.purgeText,
			ok: i18n.purge,
			danger: true,
		});
		if (!ok) {
			return;
		}
		try {
			const res = await api.purge(ids);
			applyFolders(res);
			let text = sprintf(i18n.purged, fmt.number(res.done.length));
			if (res.denied.length) {
				text += ' ' + sprintf(i18n.skippedDenied, fmt.number(res.denied.length));
			}
			say(text);
			if (res.done.includes(state.item) && inspector.isOpen) {
				inspector.close();
				root.classList.remove('has-inspector');
				state.item = 0;
				syncUrl();
			}
			reload();
		} catch (err) {
			say(errorText(err));
		}
	}

	function renderFacets() {
		const types = data.facets.types || {};
		let images = 0;
		for (const [key, { btn, count }] of segButtons) {
			const n = types[key] || 0;
			count.textContent = fmt.number(n);
			btn.hidden = key !== defaultType && key !== state.type && n === 0;
			if (key === 'image') {
				images = n;
			}
		}
		slideshowBtn.disabled = images === 0;
	}

	function clearFilters() {
		searchInput.value = '';
		panel.setApplied(null, null);
		setState({ type: defaultType, ym: '', q: '', filter: null, saved: '' });
	}

	/* --- Bộ lọc nâng cao ------------------------------------------------------------- */

	function toggleFilterPanel() {
		if (panel.isOpen) {
			panel.close();
			return;
		}
		filterBtn.setAttribute('aria-expanded', 'true');
		panel.open(true);
	}

	/**
	 * Bộ lọc đã lưu đang mở mà người dùng được sửa.
	 *
	 * @returns {Object|null}
	 */
	function editableSaved() {
		const f = state.saved ? data.filters.find((x) => x.id === state.saved) : null;
		return f && f.can_edit ? { id: f.id, name: f.name } : null;
	}

	/**
	 * Áp dụng một cây (null = bỏ bộ lọc).
	 *
	 * @param {Object|null} tree Cây.
	 * @param {string} savedId Bộ lọc đã lưu tương ứng ('' nếu là cây rời).
	 */
	function applyFilter(tree, savedId) {
		const clean = filtMod.pruneTree(tree);
		let saved = savedId || '';
		// Cây vẫn giống hệt bộ đã lưu đang mở: giữ tên bộ đó.
		if (!saved && state.saved && clean) {
			const current = data.filters.find((x) => x.id === state.saved);
			if (current && current.tree && filtMod.sameNode(current.tree, clean)) {
				saved = current.id;
			}
		}
		const patch = { filter: clean, saved: clean ? saved : '' };
		if (saved) {
			const f = data.filters.find((x) => x.id === saved);
			if (f && f.scope && state.view.kind === 'folder') {
				patch.scope = f.scope;
				scopeSelect.value = f.scope;
			}
		}
		setState(patch);
		panel.setApplied(state.filter, editableSaved());
	}

	function renderActiveFilters() {
		const tree = state.filter;
		const count = filtMod.countConditions(tree);
		filterCount.textContent = count ? fmt.number(count) : '';
		filterBtn.setAttribute('aria-pressed', count ? 'true' : 'false');
		activeFilters.replaceChildren();
		activeFilters.hidden = !tree;
		if (!tree) {
			return;
		}
		const saved = state.saved ? data.filters.find((f) => f.id === state.saved) : null;
		const items = [];
		if (saved) {
			items.push(h('span.isha-imm-active__name', { text: sprintf(i18n.fSavedName, saved.name) }));
		}
		if (tree.not) {
			items.push(h('span.isha-imm-active__mode', { text: i18n.fExcludeAll }));
		} else if (tree.op === 'or' && tree.items.length > 1) {
			items.push(h('span.isha-imm-active__mode', { text: i18n.fMatchAny }));
		}
		const list = h('ul.isha-imm-active__list', { role: 'list' });
		tree.items.forEach((node, index) => {
			const text = panel.describe(node);
			list.append(
				h('li.isha-imm-active__chip', null, [
					h('span', { text }),
					h('button.isha-imm-active__remove', {
						type: 'button',
						'aria-label': sprintf(i18n.fRemoveChip, text),
						title: sprintf(i18n.fRemoveChip, text),
						onClick: () => {
							const next = filtMod.cloneTree(tree);
							next.items.splice(index, 1);
							applyFilter(next, '');
							const remaining = activeFilters.querySelector('.isha-imm-active__remove');
							(remaining || filterBtn).focus();
						},
					}, h('span', { 'aria-hidden': 'true', text: '×' })),
				])
			);
		});
		items.push(list);
		items.push(h('button.button-link', { type: 'button', text: i18n.fEdit, onClick: () => { if (!panel.isOpen) { toggleFilterPanel(); } } }));
		items.push(h('button.button-link', { type: 'button', text: i18n.fClear, onClick: () => applyFilter(null, '') }));
		if (tree && JSON.stringify(tree).includes('"has_alt_en"') && cfg.altEn && cfg.altEn.active) {
			items.push(h('span.isha-imm-active__note', { text: cfg.altEn.at ? sprintf(i18n.altEnAt, fmt.date(new Date(cfg.altEn.at * 1000).toISOString())) : i18n.altEnPending }));
			items.push(h('button.button-link', { type: 'button', text: i18n.altEnRefresh, onClick: () => refreshAltEn() }));
		}
		activeFilters.append(...items);
	}

	async function refreshAltEn() {
		try {
			const status = await api.refreshAltEn();
			say(i18n.altEnQueued);
			if (renderStatus(status)) {
				tickLoop(status.indexed, true);
			}
		} catch (err) {
			say(errorText(err));
		}
	}

	function renderFuzzy(corrected) {
		fuzzyNote.replaceChildren();
		fuzzyNote.hidden = !corrected;
		if (!corrected) {
			return;
		}
		fuzzyNote.append(
			h('span', { text: sprintf(i18n.fuzzyShowing, corrected) }),
			' ',
			h('button.button-link', { type: 'button', text: sprintf(i18n.fuzzyExact, state.q), onClick: () => setState({ exact: true }) })
		);
	}

	const rememberSearch = debounce((q) => {
		if (q && q === state.q) {
			suggest.remember(q);
		}
	}, 1500);

	function applyFilters(res) {
		if (res && res.filters) {
			data.filters = res.filters;
			data.pins = res.pins || [];
		}
		renderSidebar();
		renderActiveFilters();
	}

	/**
	 * Hộp thoại lưu bộ lọc: tên + chia sẻ.
	 *
	 * @param {Object} o { title, name, shared, ok, submit(name, shared) => Promise<string> (lỗi) }.
	 * @returns {Promise<boolean>}
	 */
	function filterDialog(o) {
		return dialogs.open((dialog, done) => {
			const input = h('input.isha-imm-dialog__input', { type: 'text', id: 'isha-imm-filter-name', maxlength: '190', autocomplete: 'off' });
			input.value = o.name || '';
			const share = h('input', { type: 'checkbox', id: 'isha-imm-filter-share', checked: !!o.shared });
			const error = h('p.isha-imm-dialog__error', { role: 'alert' });
			requestAnimationFrame(() => {
				input.focus();
				input.select();
			});
			return h('form.isha-imm-dialog__body', {
				onSubmit: async (e) => {
					e.preventDefault();
					const name = input.value.trim();
					if (!name) {
						error.textContent = i18n.nameRequired;
						input.focus();
						return;
					}
					const message = await o.submit(name, share.checked);
					if (message) {
						error.textContent = message;
						return;
					}
					done(true);
				},
			}, [
				h('h2.isha-imm-dialog__title', { text: o.title }),
				o.summary ? h('p.isha-imm-dialog__text', { text: o.summary }) : null,
				h('label', { for: 'isha-imm-filter-name', text: i18n.fName }),
				input,
				h('label.isha-imm-dialog__check', { for: 'isha-imm-filter-share' }, [share, h('span', { text: i18n.fShare })]),
				error,
				h('div.isha-imm-dialog__actions', null, [
					h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(false) }),
					h('button.button.button-primary', { type: 'submit', text: o.ok }),
				]),
			]);
		}, o.title).then((v) => v === true);
	}

	async function saveFilter(tree) {
		let createdId = '';
		const summaryText = tree.items.map((n) => panel.describe(n)).join(tree.op === 'or' ? i18n.fOrJoin : i18n.fAndJoin);
		const ok = await filterDialog({
			title: i18n.fSaveTitle,
			summary: summaryText,
			ok: i18n.fSaveOk,
			submit: async (name, shared) => {
				try {
					const res = await api.createFilter({ name, tree, shared, scope: state.view.kind === 'folder' ? state.scope : '' });
					createdId = res.id;
					data.filters = res.filters;
					data.pins = res.pins || [];
					return '';
				} catch (err) {
					return errorText(err);
				}
			},
		});
		if (ok && createdId) {
			say(i18n.fSaved);
			applyFilter(tree, createdId);
		}
	}

	async function updateSavedFilter(tree) {
		const target = editableSaved();
		if (!target) {
			return;
		}
		try {
			applyFilters(await api.updateFilter(target.id, { tree }));
			say(sprintf(i18n.fUpdated, target.name));
			applyFilter(tree, target.id);
		} catch (err) {
			panel.showError(errorText(err));
		}
	}

	async function savedAction(action, f, anchor) {
		if (action === 'open') {
			if (f.broken || !f.tree) {
				say(i18n.fBroken);
				return;
			}
			if (state.saved === f.id) {
				applyFilter(null, '');
				return;
			}
			applyFilter(f.tree, f.id);
			return;
		}
		if (action === 'browse') {
			const choice = await dialogs.pick({
				title: i18n.browseFilters,
				options: data.filters.map((x) => ({ value: x.id, label: x.preset ? `${x.name} · ${i18n.fPreset}` : x.shared && !x.mine ? `${x.name} · ${sprintf(i18n.fBy, x.owner)}` : x.name, current: x.id === state.saved })),
			});
			if (choice && choice.value) {
				const picked = data.filters.find((x) => x.id === choice.value);
				if (picked) {
					if (!data.pins.includes(picked.id)) {
						applyFilters(await api.pinFilter(picked.id, true).catch(() => null));
					}
					savedAction('open', picked);
				}
			}
			return;
		}
		if (action === 'menu') {
			const items = [
				{ label: state.saved === f.id ? i18n.fClose : i18n.fOpen, run: () => savedAction('open', f) },
				{ label: i18n.fUnpin, run: () => savedAction('unpin', f) },
			];
			if (f.can_edit) {
				items.push({ label: i18n.rename, run: () => savedAction('rename', f) });
				items.push({ label: f.shared ? i18n.fUnshare : i18n.fShareAction, run: () => savedAction('share', f) });
				items.push({ label: i18n.delete, danger: true, run: () => savedAction('delete', f) });
			}
			dialogs.menu(anchor, items);
			return;
		}
		try {
			if (action === 'unpin') {
				applyFilters(await api.pinFilter(f.id, false));
				say(sprintf(i18n.fUnpinned, f.name));
			} else if (action === 'share') {
				applyFilters(await api.updateFilter(f.id, { shared: !f.shared }));
				say(f.shared ? sprintf(i18n.fUnshared, f.name) : sprintf(i18n.fSharedDone, f.name));
			} else if (action === 'rename') {
				await filterDialog({
					title: i18n.fRenameTitle,
					name: f.name,
					shared: f.shared,
					ok: i18n.fSaveOk,
					submit: async (name, shared) => {
						try {
							applyFilters(await api.updateFilter(f.id, { name, shared }));
							return '';
						} catch (err) {
							return errorText(err);
						}
					},
				});
			} else if (action === 'delete') {
				const ok = await dialogs.confirm({ title: sprintf(i18n.fDeleteTitle, f.name), message: i18n.fDeleteText, ok: i18n.delete, danger: true });
				if (!ok) {
					return;
				}
				applyFilters(await api.deleteFilter(f.id));
				if (state.saved === f.id) {
					setState({ saved: '' });
				}
				say(i18n.fDeleted);
			}
			panel.setApplied(state.filter, editableSaved());
		} catch (err) {
			say(errorText(err));
		}
	}

	/* --- Chọn file ------------------------------------------------------------------- */

	function select(item) {
		if (!item || !inspector.open(item.id, item)) {
			return;
		}
		state.item = item.id;
		grid.setSelected(item.id);
		selectionChanged([item.id]);
		root.classList.add('has-inspector');
		syncUrl();
	}

	function selectionChanged(ids) {
		if (embedded) {
			picked = ids.slice();
			picker.onChange(picked);
		}
		bulk.hidden = ids.length === 0;
		bulkCount.textContent = sprintf(i18n.selectedCount, fmt.number(ids.length));
		if (ids.length > 1 && inspector.isOpen && !embedded) {
			// Chọn nhiều: đóng chi tiết một file (nếu không còn thay đổi chưa lưu).
			if (!inspector.isDirty()) {
				inspector.close();
				root.classList.remove('has-inspector');
				state.item = 0;
				syncUrl();
			}
		}
	}

	function clearSelection() {
		grid.setSelected(0);
		selectionChanged([]);
		if (inspector.isOpen) {
			inspector.requestClose();
		}
	}

	function openGallery(startId) {
		if (!gallery.open(startId)) {
			say(i18n.noImages);
		}
	}

	/* --- Thư mục ---------------------------------------------------------------------- */

	function errorText(err) {
		return (err && err.message) || i18n.actionError;
	}

	async function folderAction(action, folder, anchor) {
		if (action === 'menu') {
			dialogs.menu(anchor, [
				{ label: i18n.openFolder, run: () => setState({ view: { kind: 'folder', id: folder.id }, ym: '' }) },
				{ label: i18n.newSubfolder, run: () => folderAction('create', folder) },
				{ label: i18n.rename, run: () => folderAction('rename', folder) },
				{ label: i18n.moveFolder, run: () => folderAction('move', folder) },
				{ label: folder.keep ? i18n.folderUnkeep : i18n.folderKeep, run: () => folderAction('keep', folder) },
				{ label: i18n.delete, danger: true, run: () => folderAction('delete', folder) },
			]);
			return;
		}

		if (action === 'create') {
			let created = 0;
			await dialogs.prompt({
				title: folder ? sprintf(i18n.newSubfolderIn, folder.name) : i18n.newFolder,
				label: i18n.folderName,
				ok: i18n.create,
				submit: async (name) => {
					try {
						const res = await api.createFolder(name, folder ? folder.id : 0);
						created = res.id;
						applyFolders(res);
						return '';
					} catch (err) {
						return errorText(err);
					}
				},
			});
			if (created) {
				if (folder) {
					sidebar.expanded.add(folder.id);
					sidebar.saveExpanded();
					renderSidebar();
				}
				say(i18n.folderCreated);
			}
			return;
		}

		if (action === 'rename') {
			await dialogs.prompt({
				title: i18n.renameFolder,
				label: i18n.folderName,
				value: folder.name,
				ok: i18n.save,
				submit: async (name) => {
					try {
						applyFolders(await api.renameFolder(folder.id, name));
						return '';
					} catch (err) {
						return errorText(err);
					}
				},
			});
			return;
		}

		if (action === 'move') {
			const blocked = new Set([folder.id]);
			for (const f of data.folders) {
				if (sidebar.ancestors(f.id).includes(folder.id)) {
					blocked.add(f.id);
				}
			}
			const options = [{ value: 0, label: i18n.rootLevel, depth: 0, current: folder.parent === 0 }].concat(
				sidebar.flatTree().map((f) => ({ value: f.id, label: f.name, search: f.path, depth: f.depth + 1, disabled: blocked.has(f.id), current: folder.parent === f.id }))
			);
			const choice = await dialogs.pick({ title: sprintf(i18n.moveFolderTitle, folder.name), options });
			if (choice && choice.value !== undefined) {
				moveFolder(folder.id, choice.value, 0);
			}
			return;
		}

		if (action === 'keep') {
			try {
				applyFolders(await api.folderKeep(folder.id, !folder.keep));
				say(folder.keep ? i18n.keptOff : i18n.folderKeptOn);
				refreshGroups();
				if (state.view.kind === 'unused') {
					reload();
				}
			} catch (err) {
				say(errorText(err));
			}
			return;
		}

		if (action === 'delete') {
			const parent = data.folders.find((f) => f.id === folder.parent);
			const ok = await dialogs.confirm({
				title: sprintf(i18n.deleteFolderTitle, folder.name),
				message: sprintf(i18n.deleteFolderText, parent ? parent.name : i18n.uncategorized),
				ok: i18n.deleteFolder,
				danger: true,
			});
			if (!ok) {
				return;
			}
			try {
				applyFolders(await api.deleteFolder(folder.id));
				say(i18n.folderDeleted);
				if (state.view.kind === 'folder' && (state.view.id === folder.id || !data.folders.some((f) => f.id === state.view.id))) {
					setState({ view: parent ? { kind: 'folder', id: parent.id } : { kind: 'all', id: 0 } });
				} else {
					reload();
				}
			} catch (err) {
				say(errorText(err));
			}
		}
	}

	async function moveFolder(id, parent, before) {
		try {
			applyFolders(await api.moveFolder(id, parent, before));
			if (parent) {
				sidebar.expanded.add(parent);
				sidebar.saveExpanded();
				renderSidebar();
			}
			say(i18n.folderMoved);
			if (state.view.kind === 'folder' && state.scope === 'deep') {
				reload(); // Cây đổi: nội dung "gồm thư mục con" có thể đổi.
			}
		} catch (err) {
			say(errorText(err));
		}
	}

	async function moveItems(ids, folder) {
		try {
			const res = await api.moveItems(ids, folder);
			applyFolders(res);
			const target = folder ? data.folders.find((f) => f.id === folder) : null;
			say(sprintf(i18n.movedTo, fmt.number(ids.length), target ? target.name : i18n.uncategorized));
			reload();
			inspector.refresh();
		} catch (err) {
			say(errorText(err));
		}
	}

	async function chooseFolderFor(ids) {
		if (!ids.length) {
			return;
		}
		const options = [{ value: 0, label: i18n.uncategorized, depth: 0 }].concat(
			sidebar.flatTree().map((f) => ({ value: f.id, label: f.name, search: f.path, depth: f.depth, count: f.count }))
		);
		const choice = await dialogs.pick({ title: sprintf(i18n.moveItemsTitle, fmt.number(ids.length)), options, createLabel: i18n.newFolder });
		if (!choice) {
			return;
		}
		if (choice.create) {
			let created = 0;
			await dialogs.prompt({
				title: i18n.newFolder,
				label: i18n.folderName,
				ok: i18n.create,
				submit: async (name) => {
					try {
						const res = await api.createFolder(name, 0);
						created = res.id;
						applyFolders(res);
						return '';
					} catch (err) {
						return errorText(err);
					}
				},
			});
			if (created) {
				moveItems(ids, created);
			}
			return;
		}
		moveItems(ids, choice.value);
	}

	/* --- Đổi tiêu đề ------------------------------------------------------------------ */

	/**
	 * Đổi tiêu đề một file (phím F2).
	 *
	 * @param {number} id ID.
	 */
	async function renameOne(id) {
		const item = grid.items.find((x) => x.id === id);
		await dialogs.prompt({
			title: i18n.renameOneTitle,
			label: i18n.fieldTitle,
			value: item ? item.title : '',
			ok: i18n.fSaveOk,
			submit: async (title) => {
				try {
					const data = await api.save(id, { title });
					grid.updateItem(id, { title: data.title });
					if (inspector.isOpen && state.item === id) {
						inspector.refresh();
					}
					return '';
				} catch (err) {
					return errorText(err);
				}
			},
		});
	}

	/**
	 * Đổi tiêu đề hàng loạt theo mẫu, có xem trước.
	 *
	 * @param {number[]} ids ID theo thứ tự trên lưới.
	 */
	async function renameDialog(ids) {
		if (!ids.length) {
			return;
		}
		const order = new Map(grid.items.map((x, i) => [x.id, i]));
		const sorted = [...ids].sort((a, b) => (order.has(a) ? order.get(a) : 1e9) - (order.has(b) ? order.get(b) : 1e9));
		let result = null;
		await dialogs.open((dialog, done) => {
			const pattern = h('input.isha-imm-dialog__input', { type: 'text', id: 'isha-imm-rn-pattern', maxlength: '200', autocomplete: 'off' });
			pattern.value = i18n.renameDefault;
			const start = h('input', { type: 'number', id: 'isha-imm-rn-start', min: '0', step: '1', value: '1' });
			const pad = h('select', { id: 'isha-imm-rn-pad' }, [
				h('option', { value: '0', text: '1, 2, 3' }),
				h('option', { value: '2', text: '01, 02, 03', selected: true }),
				h('option', { value: '3', text: '001, 002, 003' }),
			]);
			const tokens = h('p.isha-imm-dialog__tokens', null, [
				i18n.renameTokens + ' ',
				...['{n}', '{thư mục}', '{tiêu đề}', '{tên file}', '{ngày}'].map((t) =>
					h('button.button-link', {
						type: 'button',
						text: t,
						onClick: () => {
							const at = pattern.selectionStart !== null ? pattern.selectionStart : pattern.value.length;
							pattern.value = pattern.value.slice(0, at) + t + pattern.value.slice(pattern.selectionEnd || at);
							pattern.focus();
							pattern.setSelectionRange(at + t.length, at + t.length);
							refreshPreview();
						},
					})
				),
			]);
			const preview = h('ol.isha-imm-rename__preview', { 'aria-live': 'polite' });
			const error = h('p.isha-imm-dialog__error', { role: 'alert' });
			const body = () => ({ ids: sorted, pattern: pattern.value.trim(), start: Number(start.value || 0), pad: Number(pad.value) });
			const refreshPreview = debounce(async () => {
				error.textContent = '';
				if (!pattern.value.trim()) {
					preview.replaceChildren();
					return;
				}
				try {
					const res = await api.renameItems({ ...body(), preview: true });
					preview.replaceChildren(
						...[
						...res.rows.slice(0, 8).map((row) =>
							h('li', { class: row.can_edit ? null : 'is-denied' }, [h('span.isha-imm-rename__old', { text: row.old || '—' }), h('span', { 'aria-hidden': 'true', text: ' → ' }), h('span.isha-imm-rename__new', { text: row.new })])
						),
						sorted.length > 8 ? h('li.isha-imm-rename__more', { text: sprintf(i18n.renameMore, fmt.number(sorted.length - 8)) }) : null,
						].filter(Boolean)
					);
				} catch (err) {
					error.textContent = errorText(err);
				}
			}, 250);
			for (const el of [pattern, start, pad]) {
				el.addEventListener('input', refreshPreview);
				el.addEventListener('change', refreshPreview);
			}
			refreshPreview();
			requestAnimationFrame(() => {
				pattern.focus();
				pattern.select();
			});
			return h('form.isha-imm-dialog__body', {
				onSubmit: async (e) => {
					e.preventDefault();
					if (!pattern.value.trim()) {
						error.textContent = i18n.renamePatternRequired;
						pattern.focus();
						return;
					}
					try {
						result = await api.renameItems(body());
						done(true);
					} catch (err) {
						error.textContent = errorText(err);
					}
				},
			}, [
				h('h2.isha-imm-dialog__title', { text: sprintf(i18n.renameTitle, fmt.number(sorted.length)) }),
				h('p.isha-imm-dialog__text', { text: i18n.renameHelp }),
				h('label', { for: 'isha-imm-rn-pattern', text: i18n.renamePattern }),
				pattern,
				tokens,
				h('div.isha-imm-dialog__row', null, [
					h('label', { for: 'isha-imm-rn-start', text: i18n.renameStart }),
					start,
					h('label', { for: 'isha-imm-rn-pad', text: i18n.renamePad }),
					pad,
				]),
				h('p.isha-imm-insp__label', { text: i18n.renamePreview }),
				preview,
				error,
				h('div.isha-imm-dialog__actions', null, [
					h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(false) }),
					h('button.button.button-primary', { type: 'submit', text: i18n.renameApply }),
				]),
			]);
		}, i18n.renameBulk);
		if (result) {
			let text = sprintf(i18n.renamed, fmt.number(result.done.length));
			if (result.denied.length) {
				text += ' ' + sprintf(i18n.renameDenied, fmt.number(result.denied.length));
			}
			say(text);
			reload();
			if (inspector.isOpen) {
				inspector.refresh();
			}
		}
	}

	/* --- Thay file ------------------------------------------------------------------ */

	/**
	 * Kích thước của một file ảnh trên máy người dùng (null nếu không đọc được).
	 *
	 * @param {File} file File.
	 * @returns {Promise<{w:number,h:number}|null>}
	 */
	function readImageSize(file) {
		return new Promise((resolve) => {
			if (!/^image\//.test(file.type) || file.type === 'image/svg+xml') {
				resolve(null);
				return;
			}
			const url = URL.createObjectURL(file);
			const img = new Image();
			img.onload = () => {
				resolve({ w: img.naturalWidth, h: img.naturalHeight });
				URL.revokeObjectURL(url);
			};
			img.onerror = () => {
				resolve(null);
				URL.revokeObjectURL(url);
			};
			img.src = url;
		});
	}

	async function replaceFile(id, file) {
		const current = inspector.data && inspector.data.id === id ? inspector.data : null;
		const ext = (file.name.split('.').pop() || '').toLowerCase();
		const family = (x) => (['jpg', 'jpeg', 'jpe'].includes(x) ? 'jpg' : x);
		if (current && current.ext && family(ext) !== family(current.ext.toLowerCase())) {
			say(sprintf(i18n.replaceWrongType, current.ext.toUpperCase()));
			return;
		}
		const size = await readImageSize(file);
		const lines = [i18n.replaceConfirmText];
		if (size && current && current.width && current.height) {
			const before = current.width / current.height;
			const after = size.w / size.h;
			if (Math.abs(after - before) / before > 0.05) {
				lines.push(sprintf(i18n.replaceRatioWarn, `${current.width}×${current.height}`, `${size.w}×${size.h}`));
			}
		}
		if (current && (current.usage_count || 0) > 0) {
			lines.push(sprintf(i18n.replaceUsedNote, fmt.number(current.usage_count)));
		}
		const ok = await dialogs.confirm({ title: sprintf(i18n.replaceConfirmTitle, file.name), message: lines.join(' '), ok: i18n.replaceFile });
		if (!ok) {
			return;
		}
		say(i18n.replacing);
		try {
			const data = await api.replaceFile(id, file);
			say(i18n.replaced);
			grid.updateItem(id, { width: data.width, height: data.height, size: data.size });
			inspector.refresh();
			reload();
		} catch (err) {
			say(errorText(err));
		}
	}

	async function restoreVersion(id, version) {
		const ok = await dialogs.confirm({ title: i18n.restoreVersionTitle, message: i18n.restoreVersionText, ok: i18n.restoreVersion });
		if (!ok) {
			return;
		}
		try {
			await api.restoreVersion(id, version);
			say(i18n.versionRestored);
			inspector.refresh();
			reload();
		} catch (err) {
			say(errorText(err));
		}
	}

	/* --- Ảnh theo ngôn ngữ ---------------------------------------------------------------- */

	async function pairLang(id, variant) {
		try {
			await api.pairLang(id, variant);
			say(i18n.langPaired);
			inspector.refresh();
			refreshGroups();
		} catch (err) {
			say(errorText(err));
		}
	}

	/**
	 * Hộp chọn một ảnh trong thư viện (có ô tìm).
	 *
	 * @param {string} title Tiêu đề hộp thoại.
	 * @param {number} exclude ID không cho chọn.
	 * @returns {Promise<number|null>}
	 */
	function pickImage(title, exclude) {
		return dialogs.open((dialog, done) => {
			const input = h('input.isha-imm-dialog__input', { type: 'search', placeholder: i18n.search, 'aria-label': i18n.search, autocomplete: 'off' });
			const list = h('ul.isha-imm-pickimg', { role: 'list' });
			const status = h('p.isha-imm-dialog__text', { role: 'status' });
			let seq = 0;
			const load = debounce(async () => {
				const id = ++seq;
				status.textContent = i18n.loading;
				try {
					const res = await api.items({ type: 'image', q: input.value.trim(), per_page: 48, sort: 'date_desc' });
					if (id !== seq) {
						return;
					}
					const items = res.items.filter((x) => x.id !== exclude);
					status.textContent = items.length ? '' : i18n.noMatch;
					list.replaceChildren(
						...items.map((x) =>
							h('li', null, h('button.isha-imm-pickimg__btn', { type: 'button', title: x.title, 'aria-label': x.title || x.filename, onClick: () => done(x.id) }, [h('img', { src: x.thumb, alt: '', loading: 'lazy', decoding: 'async' }), h('span', { text: x.title || x.filename })]))
						)
					);
				} catch (err) {
					status.textContent = errorText(err);
				}
			}, 200);
			input.addEventListener('input', load);
			load();
			requestAnimationFrame(() => input.focus());
			return h('div.isha-imm-dialog__body.is-wide', null, [
				h('h2.isha-imm-dialog__title', { text: title }),
				input,
				status,
				list,
				h('div.isha-imm-dialog__actions', null, [h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(null) })]),
			]);
		}, title);
	}

	/* --- Xuất ZIP --------------------------------------------------------------------- */

	async function exportDialog(ids) {
		if (!ids.length) {
			return;
		}
		const choice = await dialogs.open((dialog, done) => {
			const version = h('select', { id: 'isha-imm-zip-version' }, (cfg.exportVersions || []).map(([value, label]) => h('option', { value, text: label })));
			const structure = h('input', { type: 'checkbox', id: 'isha-imm-zip-structure', checked: true });
			return h('form.isha-imm-dialog__body', {
				onSubmit: (e) => {
					e.preventDefault();
					done({ version: version.value, structure: structure.checked });
				},
			}, [
				h('h2.isha-imm-dialog__title', { text: sprintf(i18n.zipTitle, fmt.number(ids.length)) }),
				h('label', { for: 'isha-imm-zip-version', text: i18n.zipVersion }),
				version,
				h('label.isha-imm-dialog__check', { for: 'isha-imm-zip-structure' }, [structure, h('span', { text: i18n.zipStructure })]),
				h('p.isha-imm-dialog__text', { text: i18n.zipNote }),
				h('div.isha-imm-dialog__actions', null, [
					h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(null) }),
					h('button.button.button-primary', { type: 'submit', text: i18n.zipCreate, autofocus: true }),
				]),
			]);
		}, i18n.exportZip);
		if (!choice) {
			return;
		}
		say(i18n.zipWorking);
		try {
			let res = await api.exportZip({ ids, version: choice.version, structure: choice.structure });
			// ZIP lớn: tạo nền, đẩy hàng đợi và hỏi tiến độ cho tới khi xong.
			while (res.status === 'queued' || res.status === 'running') {
				say(sprintf(i18n.zipProgress, fmt.number(res.done), fmt.number(res.count)));
				await api.tick().catch(() => null);
				await new Promise((resolve) => setTimeout(resolve, 1500));
				res = await api.exportStatus(res.token);
			}
			if (res.status !== 'done' || !res.url) {
				say(res.message || i18n.zipFailed);
				return;
			}
			say(sprintf(i18n.zipReady, fmt.number(res.count), fmt.bytes(res.total)));
			const link = h('a', { href: res.url, download: '' });
			document.body.append(link);
			link.click();
			link.remove();
		} catch (err) {
			say(errorText(err));
		}
	}

	/* --- Kiểm tra trùng khi upload ----------------------------------------------------- */

	/**
	 * SHA-256 của file (hex), '' nếu trình duyệt không hỗ trợ hoặc file quá lớn để đọc vào bộ nhớ.
	 *
	 * @param {File} file File.
	 * @returns {Promise<string>}
	 */
	async function sha256(file) {
		if (!window.crypto || !window.crypto.subtle || file.size > 64 * 1024 * 1024) {
			return '';
		}
		const digest = await window.crypto.subtle.digest('SHA-256', await file.arrayBuffer());
		return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('');
	}

	/**
	 * Trước khi tải một file: trùng nội dung thì hỏi "Dùng ảnh cũ" / "Vẫn tải lên"; trùng tên (nội dung khác) thì hỏi
	 * "Ghi đè lên ảnh cũ" / "Tải lên thành file mới" / "Bỏ qua".
	 *
	 * @param {File} file File.
	 * @param {number} folder Thư mục đích.
	 * @returns {Promise<Object|null>} Quyết định cho Uploader (null = tải lên).
	 */
	async function precheckUpload(file, folder) {
		const hash = await sha256(file).catch(() => '');
		const res = await api.dupeCheck([{ hash, name: file.name }]);
		const match = res.files && res.files[0];
		if (!match || (!match.exact && !match.name)) {
			return null;
		}
		const kind = match.exact ? 'exact' : 'name';
		const existing = match.exact || match.name;
		let choice = uploadDecisions[kind];
		if (!choice) {
			const result = await duplicateDialog(file, existing, kind);
			if (!result) {
				return { skip: true, label: i18n.uploadSkipped };
			}
			choice = result.choice;
			if (result.remember) {
				uploadDecisions[kind] = choice;
			}
		}
		if (choice === 'use') {
			if (folder && existing.can_edit) {
				await api.moveItems([existing.id], folder).catch(() => null);
			}
			return { skip: true, label: sprintf(i18n.uploadUsedOld, existing.title || existing.filename) };
		}
		if (choice === 'skip') {
			return { skip: true, label: i18n.uploadSkipped };
		}
		if (choice === 'replace') {
			try {
				await api.replaceFile(existing.id, file);
				return { done: true, label: sprintf(i18n.uploadReplaced, existing.title || existing.filename) };
			} catch (err) {
				return { skip: true, label: errorText(err) };
			}
		}
		return null;
	}

	/**
	 * Hộp thoại khi file sắp tải đã có trong thư viện.
	 *
	 * @param {File} file File đang tải.
	 * @param {Object} existing File đã có { id, title, filename, thumb, can_edit }.
	 * @param {string} kind exact | name.
	 * @returns {Promise<{choice:string,remember:boolean}|null>}
	 */
	function duplicateDialog(file, existing, kind) {
		return dialogs.open((dialog, done) => {
			const remember = h('input', { type: 'checkbox', id: 'isha-imm-dup-remember' });
			const pick = (choice) => done({ choice, remember: remember.checked });
			const buttons =
				kind === 'exact'
					? [
						h('button.button', { type: 'button', text: i18n.dupUploadAnyway, onClick: () => pick('upload') }),
						h('button.button.button-primary', { type: 'button', text: i18n.dupUseOld, autofocus: true, onClick: () => pick('use') }),
					]
					: [
						h('button.button-link', { type: 'button', text: i18n.dupSkip, onClick: () => pick('skip') }),
						h('button.button', { type: 'button', text: i18n.dupUploadNew, onClick: () => pick('upload') }),
						existing.can_edit ? h('button.button.button-primary', { type: 'button', text: i18n.dupReplaceOld, onClick: () => pick('replace') }) : null,
					];
			return h('div.isha-imm-dialog__body', null, [
				h('h2.isha-imm-dialog__title', { text: kind === 'exact' ? i18n.dupExactTitle : i18n.dupNameTitle }),
				h('p.isha-imm-dialog__text', { text: sprintf(kind === 'exact' ? i18n.dupExactText : i18n.dupNameText, file.name, existing.title || existing.filename) }),
				h('div.isha-imm-dupcheck', null, [h('img', { src: existing.thumb, alt: '' }), h('span', { text: existing.filename })]),
				h('label.isha-imm-dialog__check', { for: 'isha-imm-dup-remember' }, [remember, h('span', { text: i18n.dupRemember })]),
				h('div.isha-imm-dialog__actions', null, buttons),
			]);
		}, kind === 'exact' ? i18n.dupExactTitle : i18n.dupNameTitle);
	}

	/* --- Kéo thả --------------------------------------------------------------------- */

	function dropItems(target, ids) {
		moveItems(ids, target.kind === 'folder' ? target.id : 0);
	}

	function uploadFiles(files, folder) {
		if (!canUpload || !files || !files.length) {
			return;
		}
		uploader.add(files, folder || 0);
	}

	// Thả file từ máy tính vào vùng lưới: tải lên thư mục đang mở.
	let dragDepth = 0;
	const hasFiles = (e) => Array.from(e.dataTransfer.types || []).includes('Files');
	main.addEventListener('dragenter', (e) => {
		if (!hasFiles(e) || !canUpload) {
			return;
		}
		dragDepth++;
		const folderName = currentFolder() ? viewTitle() : i18n.uncategorized;
		dropHint.textContent = sprintf(i18n.dropToUpload, folderName);
		root.classList.add('is-dropping');
	});
	main.addEventListener('dragover', (e) => {
		if (hasFiles(e) && canUpload) {
			e.preventDefault();
			e.dataTransfer.dropEffect = 'copy';
		}
	});
	main.addEventListener('dragleave', (e) => {
		if (!hasFiles(e)) {
			return;
		}
		dragDepth = Math.max(0, dragDepth - 1);
		if (!dragDepth) {
			root.classList.remove('is-dropping');
		}
	});
	main.addEventListener('drop', (e) => {
		if (!hasFiles(e)) {
			return;
		}
		e.preventDefault();
		dragDepth = 0;
		root.classList.remove('is-dropping');
		uploadFiles(e.dataTransfer.files, currentFolder());
	});
	// Thả file ra ngoài vùng nhận thì trình duyệt không được mở file đó. Trong hộp chọn, WordPress tự lo việc thả file.
	if (!embedded) {
		window.addEventListener('dragover', (e) => {
			if (hasFiles(e)) {
				e.preventDefault();
			}
		});
		window.addEventListener('drop', (e) => {
			if (hasFiles(e)) {
				e.preventDefault();
				root.classList.remove('is-dropping');
				dragDepth = 0;
			}
		});
	}

	/* --- Tìm kiếm, phím tắt ---------------------------------------------------------- */

	const runSearch = debounce(() => setState({ q: searchInput.value.trim().slice(0, 200) }), 250);
	searchInput.addEventListener('input', runSearch);
	searchInput.addEventListener('keydown', (e) => {
		if (suggest.handleKey(e)) {
			e.preventDefault();
			return;
		}
		if (e.key === 'Enter') {
			runSearch.cancel();
			setState({ q: searchInput.value.trim().slice(0, 200) });
		} else if (e.key === 'Escape' && searchInput.value) {
			e.preventDefault();
			searchInput.value = '';
			runSearch.cancel();
			setState({ q: '' });
		}
	});

	// Trên trang riêng: phím tắt toàn trang. Trong hộp chọn: chỉ khi focus nằm trong giao diện, và Esc đã được dùng (đóng
	// gợi ý, panel lọc, chi tiết, bỏ chọn) thì không lan lên hộp chọn của WordPress (Esc ở đó đóng cả hộp chọn).
	const keyTarget = embedded ? root : document;
	const onKeydown = (e) => {
		const target = e.target;
		const typing = target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
		if (document.querySelector('dialog[open]')) {
			return;
		}
		if (embedded && e.key === 'Escape') {
			if (e.defaultPrevented) {
				e.stopPropagation();
				return;
			}
			if (inspector.isOpen && inspector.isDirty()) {
				// Đang sửa dở Alt/tiêu đề: hỏi trước, không để Esc đóng hộp chọn làm mất chữ.
				e.preventDefault();
				e.stopPropagation();
				inspector.requestClose();
				return;
			}
		}
		if (e.key === 'F2' && !typing) {
			const sel = grid.getSelection();
			const target = state.item || (sel.length === 1 ? sel[0] : 0);
			if (target) {
				e.preventDefault();
				renameOne(target);
			} else if (sel.length > 1) {
				e.preventDefault();
				renameDialog(sel);
			}
			return;
		}
		if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
			e.preventDefault();
			searchInput.focus();
			searchInput.select();
		} else if (e.key === 'Escape' && panel.isOpen && filterPanelEl.contains(target) && !e.defaultPrevented) {
			panel.close();
			if (embedded) {
				e.stopPropagation();
			}
		} else if (e.key === 'Escape' && !typing && !e.defaultPrevented) {
			if (panel.isOpen) {
				panel.close();
			} else if (inspector.isOpen) {
				inspector.requestClose();
			} else if (grid.getSelection().length && !embedded) {
				clearSelection();
			} else {
				return;
			}
			if (embedded) {
				e.stopPropagation();
			}
		}
	};
	keyTarget.addEventListener('keydown', onKeydown);

	if (embedded) {
		// Mọi link trong hộp chọn mở tab mới: rời trang sẽ mất bài đang soạn.
		root.addEventListener('click', (e) => {
			const link = e.target.closest('a[href]');
			if (link && root.contains(link) && !link.target) {
				link.target = '_blank';
				link.rel = 'noopener';
			}
		});
	} else {
		window.addEventListener('beforeunload', (e) => {
			if (inspector.isDirty()) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
	}

	/* --- Tiến độ chỉ mục --------------------------------------------------------------- */

	let ticking = false;

	function renderStatus(status) {
		const pending = status.pending > 0;
		if (status.failed > 0 && !pending) {
			banner.textContent = i18n.indexFailed;
			banner.hidden = false;
			banner.classList.add('is-warn');
			return false;
		}
		if (!pending) {
			banner.hidden = true;
			return false;
		}
		const pct = status.total ? Math.min(99, Math.floor((status.indexed / status.total) * 100)) : 0;
		banner.classList.remove('is-warn');
		banner.textContent = status.indexed >= status.total ? i18n.scanning : sprintf(i18n.indexing, pct, fmt.number(status.indexed), fmt.number(status.total));
		banner.hidden = false;
		return true;
	}

	/**
	 * Đẩy hàng đợi cho tới khi hết việc; nếu số file đã lập chỉ mục thay đổi thì tải lại danh sách.
	 *
	 * @param {number} startIndexed Số file đã lập chỉ mục lúc bắt đầu.
	 */
	async function tickLoop(startIndexed, force) {
		if (ticking) {
			return;
		}
		ticking = true;
		let indexed = startIndexed;
		const scannedBefore = data.groups.scanned_at;
		let scannedAfter = scannedBefore;
		try {
			for (;;) {
				const status = await api.tick();
				indexed = status.indexed;
				scannedAfter = status.scanned_at || scannedAfter;
				if (!renderStatus(status)) {
					break;
				}
				await new Promise((resolve) => setTimeout(resolve, 1500));
			}
		} catch (err) {
			// Mạng lỗi: bỏ qua, cron sẽ làm tiếp.
		} finally {
			ticking = false;
		}
		if (destroyed) {
			return;
		}
		if (scannedAfter !== scannedBefore || force) {
			refreshGroups();
		}
		if (indexed !== startIndexed || scannedAfter !== scannedBefore || force) {
			refreshFolders();
			reload();
		}
	}

	async function refreshStatus() {
		try {
			const status = await api.status();
			if (renderStatus(status)) {
				tickLoop(status.indexed);
			}
		} catch (err) {
			// Không chặn giao diện vì tiến độ chỉ mục.
		}
	}

	/* --- Khởi động ------------------------------------------------------------------- */

	scope.hidden = state.view.kind !== 'folder';
	panel.setApplied(state.filter, editableSaved());
	renderSidebar();
	renderActiveFilters();
	refreshGroups();
	await reload();
	if (state.item) {
		inspector.open(state.item, null);
		grid.setSelected(state.item);
		root.classList.add('has-inspector');
	}
	const initial = cfg.status || { total: 0, indexed: 0, pending: 0, failed: 0 };
	// Còn việc chờ, hoặc chỉ mục lệch tổng số file: đẩy hàng đợi (máy chủ tự xếp việc lập lại khi cần).
	if (renderStatus(initial) || initial.indexed < initial.total) {
		tickLoop(initial.indexed);
	}

	return {
		/**
		 * Gỡ giao diện (hộp chọn đóng lại): huỷ request đang chạy, ngừng theo dõi kích thước, xoá DOM.
		 */
		destroy() {
			destroyed = true;
			if (listController) {
				listController.abort();
			}
			keyTarget.removeEventListener('keydown', onKeydown);
			grid.destroy();
			root.replaceChildren();
			delete root.dataset.state;
		},
		/**
		 * Đồng bộ khi phần chọn của WordPress đổi từ nơi khác (vd bỏ chọn ở thanh dưới của hộp chọn).
		 *
		 * @param {number[]} ids ID.
		 */
		setPicked(ids) {
			picked = ids.map(Number).filter(Boolean);
			grid.setSelection(picked);
			bulk.hidden = picked.length === 0;
			bulkCount.textContent = sprintf(i18n.selectedCount, fmt.number(picked.length));
		},
	};
}
