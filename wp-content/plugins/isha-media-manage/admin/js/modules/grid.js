/**
 * Lưới media "ảo": chỉ dựng các hàng đang nằm trong khung nhìn (cộng vài hàng đệm), nên DOM luôn chỉ có vài chục thẻ
 * dù thư viện có hàng chục nghìn file. Thẻ chưa tải dữ liệu hiện dạng khung chờ và tự gọi onNeedMore().
 *
 * Chọn: bấm = chọn một (mở chi tiết); Ctrl/⌘ + bấm = thêm/bớt; Shift + bấm = chọn dải; Ctrl/⌘ + A = chọn mọi file đã tải.
 * Bàn phím: mũi tên di chuyển, Home/End về đầu/cuối, Enter chọn, Space xem trình chiếu, Esc bỏ chọn.
 * Kéo thẻ (hoặc cả nhóm đang chọn) sang thư mục ở sidebar.
 */

const ITEMS_TYPE = 'application/x-isha-imm-items';

const MIN_TILE = 168; // px, bề rộng tối thiểu của một thẻ.
const GAP = 16; // px, khoảng cách giữa các thẻ.
const CAPTION = 58; // px, phần chữ dưới ảnh.
const BUFFER_ROWS = 2;

export class VirtualGrid {
	/**
	 * @param {HTMLElement} scroller Phần tử cuộn (chứa danh sách).
	 * @param {Object} opts { u, fmt, i18n, label, onSelect(item, index), onSelectionChange(ids), onPreview(index), onNeedMore(),
	 *   multiple = true (false: Ctrl/Shift/Ctrl+A không chọn nhiều), onActivate(item) (nhấp đúp, tuỳ chọn),
	 *   toggle = false (true: bấm thường cũng thêm/bỏ file như Ctrl, kiểu chọn "add" của hộp chọn WordPress; báo qua
	 *   onToggle(item, selected) sau onSelectionChange) }.
	 */
	constructor(scroller, opts) {
		this.scroller = scroller;
		this.opts = opts;
		this.items = [];
		this.total = 0;
		this.hasMore = false;
		this.selectedId = 0;
		this.selected = new Set();
		this.anchor = -1;
		this.focusIndex = 0;
		this.nodes = new Map();
		this.cols = 1;
		this.tileW = MIN_TILE;
		this.rowH = MIN_TILE + CAPTION + GAP;
		this.frame = 0;

		this.list = opts.u.h('ul.isha-imm-grid', { role: 'list', 'aria-label': opts.label });
		scroller.append(this.list);

		this.onScroll = () => this.schedule();
		scroller.addEventListener('scroll', this.onScroll, { passive: true });
		this.list.addEventListener('click', (e) => this.handleClick(e));
		if (opts.onActivate) {
			this.list.addEventListener('dblclick', (e) => {
				const btn = e.target.closest('button[data-id]');
				const item = btn ? this.items[Number(btn.parentElement.dataset.index)] : null;
				if (item) {
					opts.onActivate(item);
				}
			});
		}
		this.list.addEventListener('keydown', (e) => this.handleKey(e));
		this.list.addEventListener('keyup', (e) => {
			if (e.key === ' ' && e.target.closest('button[data-id]')) {
				e.preventDefault(); // Space mở trình chiếu (ở keydown), không kích hoạt nút.
			}
		});
		this.list.addEventListener('dragstart', (e) => this.handleDragStart(e));
		this.list.addEventListener('focusin', (e) => {
			const li = e.target.closest('li[data-index]');
			if (li) {
				this.focusIndex = Number(li.dataset.index);
			}
		});

		this.resizeObserver = new ResizeObserver(() => {
			this.layout();
			this.render();
		});
		this.resizeObserver.observe(scroller);
	}

	/**
	 * Gỡ theo dõi kích thước và cuộn (khi hộp chọn media huỷ giao diện).
	 */
	destroy() {
		this.resizeObserver.disconnect();
		this.scroller.removeEventListener('scroll', this.onScroll);
		cancelAnimationFrame(this.frame);
	}

	/**
	 * Thay toàn bộ dữ liệu (đổi bộ lọc).
	 *
	 * @param {Array} items Trang đầu.
	 * @param {number} total Tổng số kết quả.
	 * @param {boolean} hasMore Còn trang sau không.
	 */
	setData(items, total, hasMore) {
		this.items = items.slice();
		this.total = Math.max(total || 0, this.items.length);
		this.hasMore = hasMore;
		this.focusIndex = 0;
		this.selected.clear();
		this.anchor = -1;
		for (const node of this.nodes.values()) {
			node.remove();
		}
		this.nodes.clear();
		this.scroller.scrollTop = 0;
		this.layout();
		this.render();
	}

	/**
	 * Nối thêm trang sau.
	 *
	 * @param {Array} items Các file mới.
	 * @param {boolean} hasMore Còn trang sau không.
	 */
	append(items, hasMore) {
		this.items.push(...items);
		this.hasMore = hasMore;
		if (!hasMore) {
			this.total = this.items.length;
		} else {
			this.total = Math.max(this.total, this.items.length);
		}
		this.layout();
		this.render(true);
	}

	/**
	 * Cập nhật một file đang hiển thị (sau khi lưu ở inspector).
	 *
	 * @param {number} id ID.
	 * @param {Object} patch Trường mới.
	 */
	updateItem(id, patch) {
		const index = this.items.findIndex((item) => item.id === id);
		if (index < 0) {
			return;
		}
		this.items[index] = { ...this.items[index], ...patch };
		const node = this.nodes.get(index);
		if (node) {
			node.remove();
			this.nodes.delete(index);
		}
		this.render();
	}

	/**
	 * Đánh dấu một file đang chọn (0 = bỏ chọn tất cả).
	 *
	 * @param {number} id ID.
	 */
	setSelected(id) {
		this.selectedId = id || 0;
		this.setSelection(id ? [id] : []);
	}

	/**
	 * Đặt tập file đang chọn.
	 *
	 * @param {number[]|Set<number>} ids ID.
	 */
	setSelection(ids) {
		this.selected = new Set(ids);
		for (const node of this.nodes.values()) {
			const btn = node.firstElementChild;
			if (btn && btn.dataset.id) {
				const on = this.selected.has(Number(btn.dataset.id));
				btn.setAttribute('aria-pressed', on ? 'true' : 'false');
				node.classList.toggle('is-selected', on);
			}
		}
	}

	/**
	 * Các file đang chọn.
	 *
	 * @returns {number[]}
	 */
	getSelection() {
		return [...this.selected];
	}

	/**
	 * File đã tải ở vị trí index.
	 *
	 * @param {number} index Vị trí.
	 * @returns {Object|undefined}
	 */
	itemAt(index) {
		return this.items[index];
	}

	/**
	 * Đưa focus về thẻ đang chọn (sau khi đóng inspector).
	 */
	focusSelected(id) {
		const target = id || this.selectedId;
		const index = this.items.findIndex((item) => item.id === target);
		if (index >= 0) {
			this.focusAt(index);
		}
	}

	/* --- Bố cục ---------------------------------------------------------------- */

	layout() {
		const style = getComputedStyle(this.scroller);
		const padX = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight);
		const width = Math.max(MIN_TILE, this.scroller.clientWidth - padX);
		this.cols = Math.max(1, Math.floor((width + GAP) / (MIN_TILE + GAP)));
		this.tileW = Math.floor((width - GAP * (this.cols - 1)) / this.cols);
		this.rowH = this.tileW + CAPTION + GAP;
		const rows = Math.ceil(this.total / this.cols);
		this.list.style.height = rows > 0 ? `${rows * this.rowH - GAP}px` : '0px';
	}

	schedule() {
		if (this.frame) {
			return;
		}
		this.frame = requestAnimationFrame(() => {
			this.frame = 0;
			this.render();
		});
	}

	/**
	 * Dựng các thẻ trong khung nhìn.
	 *
	 * @param {boolean} [refreshPlaceholders] Dựng lại các ô chờ đã có dữ liệu.
	 */
	render(refreshPlaceholders) {
		const top = Math.max(0, this.scroller.scrollTop - this.list.offsetTop);
		const height = this.scroller.clientHeight;
		const firstRow = Math.max(0, Math.floor(top / this.rowH) - BUFFER_ROWS);
		const lastRow = Math.ceil((top + height) / this.rowH) + BUFFER_ROWS;
		const start = firstRow * this.cols;
		const end = Math.min(this.total, (lastRow + 1) * this.cols);

		for (const [index, node] of this.nodes) {
			const stale = refreshPlaceholders && node.classList.contains('is-placeholder') && this.items[index];
			if (index < start || index >= end || stale) {
				if (node.contains(document.activeElement)) {
					continue; // Giữ thẻ đang có focus để không mất vị trí bàn phím.
				}
				node.remove();
				this.nodes.delete(index);
			}
		}

		for (let index = start; index < end; index++) {
			let node = this.nodes.get(index);
			if (!node) {
				node = this.tile(index);
				this.nodes.set(index, node);
				this.list.append(node);
			}
			const col = index % this.cols;
			const row = Math.floor(index / this.cols);
			node.style.width = `${this.tileW}px`;
			node.style.height = `${this.tileW + CAPTION}px`;
			node.style.transform = `translate(${col * (this.tileW + GAP)}px, ${row * this.rowH}px)`;
		}

		// Thẻ giữ tabindex 0 đã cuộn khỏi khung nhìn: chuyển cho thẻ đầu hàng đang thấy, để Tab vẫn vào được lưới.
		if (!this.nodes.has(this.focusIndex) && !this.list.contains(document.activeElement)) {
			const firstVisible = Math.min(this.items.length - 1, Math.floor(top / this.rowH) * this.cols);
			if (firstVisible >= 0) {
				this.setRoving(firstVisible);
			}
		}

		if (this.hasMore && end >= this.items.length - this.cols * 3) {
			this.opts.onNeedMore();
		}
	}

	/**
	 * Một thẻ (hoặc ô chờ nếu chưa có dữ liệu).
	 *
	 * @param {number} index Vị trí.
	 * @returns {HTMLElement}
	 */
	tile(index) {
		const { h } = this.opts.u;
		const item = this.items[index];
		if (!item) {
			return h('li.isha-imm-tile.is-placeholder', { 'aria-hidden': 'true', dataset: { index: String(index) } }, [
				h('span.isha-imm-tile__thumb'),
				h('span.isha-imm-tile__line'),
				h('span.isha-imm-tile__line.is-short'),
			]);
		}

		const fmt = this.opts.fmt;
		const meta = [item.ext ? item.ext.toUpperCase() : '', fmt.bytes(item.size), fmt.dims(item.width, item.height)]
			.filter(Boolean)
			.join(' · ');
		const selected = this.selected.has(item.id);

		const img = h('img', { src: item.thumb, alt: '', loading: 'lazy', decoding: 'async', draggable: 'false' });
		img.addEventListener('error', () => img.closest('.isha-imm-tile__thumb')?.classList.add('is-broken'), { once: true });

		return h('li.isha-imm-tile', { class: selected ? 'is-selected' : null, dataset: { index: String(index) } }, [
			h(
				'button.isha-imm-tile__btn',
				{
					type: 'button',
					'aria-pressed': selected ? 'true' : 'false',
					tabindex: index === this.focusIndex ? '0' : '-1',
					draggable: 'true',
					dataset: { id: String(item.id) },
				},
				[
					h('span.isha-imm-tile__thumb', { class: item.icon ? 'is-icon' : null }, img),
					h('span.isha-imm-tile__name', { text: item.title || item.filename }),
					h('span.isha-imm-tile__meta', { text: meta }),
				]
			),
		]);
	}

	/* --- Tương tác ------------------------------------------------------------ */

	handleClick(e) {
		const btn = e.target.closest('button[data-id]');
		if (!btn) {
			return;
		}
		const index = Number(btn.parentElement.dataset.index);
		const item = this.items[index];
		if (!item) {
			return;
		}
		this.setRoving(index);
		const multiple = this.opts.multiple !== false;

		if (multiple && e.shiftKey && this.anchor >= 0) {
			const from = Math.min(this.anchor, index);
			const to = Math.max(this.anchor, index);
			const ids = e.ctrlKey || e.metaKey ? new Set(this.selected) : new Set();
			for (let i = from; i <= to; i++) {
				if (this.items[i]) {
					ids.add(this.items[i].id);
				}
			}
			this.setSelection(ids);
			this.opts.onSelectionChange(this.getSelection());
			return;
		}

		if (multiple && (e.ctrlKey || e.metaKey || this.opts.toggle)) {
			const ids = new Set(this.selected);
			if (ids.has(item.id)) {
				ids.delete(item.id);
			} else {
				ids.add(item.id);
			}
			this.anchor = index;
			this.setSelection(ids);
			this.opts.onSelectionChange(this.getSelection());
			if (this.opts.toggle && this.opts.onToggle) {
				this.opts.onToggle(item, ids.has(item.id));
			}
			return;
		}

		this.anchor = index;
		this.opts.onSelect(item, index);
	}

	handleDragStart(e) {
		const btn = e.target.closest('button[data-id]');
		if (!btn) {
			return;
		}
		const id = Number(btn.dataset.id);
		const ids = this.selected.has(id) ? this.getSelection() : [id];
		e.dataTransfer.setData(ITEMS_TYPE, JSON.stringify(ids));
		e.dataTransfer.setData('text/plain', ids.join(','));
		e.dataTransfer.effectAllowed = 'copyMove';

		// Ảnh kéo: nhãn "N file" thay vì cả thẻ.
		const ghost = this.opts.u.h('div.isha-imm-drag-ghost', { text: this.opts.u.sprintf(this.opts.i18n.dragCount, ids.length) });
		document.body.append(ghost);
		e.dataTransfer.setDragImage(ghost, 12, 12);
		setTimeout(() => ghost.remove(), 0);
	}

	handleKey(e) {
		const li = e.target.closest('li[data-index]');
		if (!li) {
			return;
		}
		const index = Number(li.dataset.index);
		const last = this.items.length - 1;
		let next = -1;
		if (e.key === ' ') {
			e.preventDefault();
			this.opts.onPreview(index);
			return;
		}
		if (this.opts.multiple !== false && (e.key === 'a' || e.key === 'A') && (e.ctrlKey || e.metaKey)) {
			e.preventDefault();
			this.setSelection(this.items.map((item) => item.id));
			this.opts.onSelectionChange(this.getSelection());
			return;
		}
		switch (e.key) {
			case 'ArrowRight':
				next = Math.min(last, index + 1);
				break;
			case 'ArrowLeft':
				next = Math.max(0, index - 1);
				break;
			case 'ArrowDown':
				next = Math.min(last, index + this.cols);
				break;
			case 'ArrowUp':
				next = Math.max(0, index - this.cols);
				break;
			case 'Home':
				next = 0;
				break;
			case 'End':
				next = last;
				break;
			default:
				return;
		}
		e.preventDefault();
		if (next >= 0 && next !== index) {
			this.focusAt(next);
		}
	}

	/**
	 * Cuộn tới và focus vào thẻ ở vị trí index.
	 *
	 * @param {number} index Vị trí.
	 */
	focusAt(index) {
		const row = Math.floor(index / this.cols);
		const y = this.list.offsetTop + row * this.rowH;
		const view = this.scroller;
		if (y < view.scrollTop) {
			view.scrollTop = y;
		} else if (y + this.rowH > view.scrollTop + view.clientHeight) {
			view.scrollTop = y + this.rowH - view.clientHeight;
		}
		this.setRoving(index);
		this.render();
		const node = this.nodes.get(index);
		const btn = node && node.querySelector('button');
		if (btn) {
			btn.focus({ preventScroll: true });
		}
	}

	/**
	 * Roving tabindex: chỉ một thẻ nằm trong thứ tự Tab.
	 *
	 * @param {number} index Vị trí thẻ nhận tabindex 0.
	 */
	setRoving(index) {
		this.focusIndex = index;
		for (const [i, node] of this.nodes) {
			const btn = node.querySelector('button');
			if (btn) {
				btn.tabIndex = i === index ? 0 : -1;
			}
		}
	}
}
