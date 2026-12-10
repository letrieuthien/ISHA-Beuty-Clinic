/**
 * Gợi ý dưới ô tìm kiếm (combobox ARIA): lịch sử khi ô trống; khi gõ thì từ khoá (theo từ vựng thư viện),
 * thư mục khớp tên và bài viết khớp tiêu đề (để xem media bài đó dùng).
 *
 * Bàn phím: ↑/↓ chọn, Enter mở mục đang chọn, Delete xoá mục lịch sử đang chọn, Esc đóng.
 */

export class SearchSuggest {
	/**
	 * @param {HTMLInputElement} input Ô tìm kiếm.
	 * @param {HTMLElement} host Phần tử bọc ô (position: relative).
	 * @param {Object} opts { u, i18n, api, onPick(item) }.
	 */
	constructor(input, host, opts) {
		this.input = input;
		this.opts = opts;
		this.items = [];
		this.active = -1;
		this.history = null;
		this.requestId = 0;

		const { h, debounce } = opts.u;
		this.list = h('div.isha-imm-suggest', { id: 'isha-imm-suggest', role: 'listbox', 'aria-label': opts.i18n.suggestLabel, hidden: true });
		host.append(this.list);

		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', 'isha-imm-suggest');

		this.fetchSoon = debounce(() => this.fetch(), 200);
		input.addEventListener('focus', () => this.refresh());
		input.addEventListener('input', () => this.refresh());
		input.addEventListener('blur', () => {
			// Trễ một nhịp để cú bấm chuột vào gợi ý kịp chạy.
			setTimeout(() => {
				if (document.activeElement !== this.input && !this.list.contains(document.activeElement)) {
					this.close();
				}
			}, 150);
		});
		// Giữ focus ở ô nhập khi bấm chuột vào danh sách.
		this.list.addEventListener('mousedown', (e) => e.preventDefault());
	}

	refresh() {
		const value = this.input.value.trim();
		if (!value) {
			this.fetchSoon.cancel();
			this.showHistory();
			return;
		}
		if (value.length < 2) {
			this.close();
			return;
		}
		this.fetchSoon();
	}

	async showHistory() {
		if (this.history === null) {
			try {
				this.history = (await this.opts.api.history()).history || [];
			} catch (e) {
				this.history = [];
			}
		}
		if (this.input.value.trim() || document.activeElement !== this.input) {
			return;
		}
		this.render([{ title: this.opts.i18n.recentSearches, kind: 'history', items: this.history.map((q) => ({ kind: 'history', value: q, label: q })) }], true);
	}

	async fetch() {
		const q = this.input.value.trim();
		const id = ++this.requestId;
		let res;
		try {
			res = await this.opts.api.suggest(q);
		} catch (e) {
			return;
		}
		if (id !== this.requestId || q !== this.input.value.trim() || document.activeElement !== this.input) {
			return;
		}
		const { i18n } = this.opts;
		this.render([
			{ title: i18n.suggestTerms, items: (res.terms || []).map((t) => ({ kind: 'term', value: t, label: t })) },
			{ title: i18n.suggestFolders, items: (res.folders || []).map((f) => ({ kind: 'folder', value: f.id, label: f.name, detail: (f.trail || []).slice(0, -1).join(' / ') })) },
			{ title: i18n.suggestPosts, items: (res.posts || []).map((p) => ({ kind: 'post', value: p.key, label: p.title, detail: `${p.type} · ${this.opts.u.sprintf(i18n.fileCount, p.count)}` })) },
		]);
	}

	/**
	 * Vẽ danh sách.
	 *
	 * @param {Array} sections [{ title, items }].
	 * @param {boolean} [isHistory] Đang hiện lịch sử.
	 */
	render(sections, isHistory) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		this.items = [];
		this.active = -1;
		this.input.removeAttribute('aria-activedescendant');
		const nodes = [];
		for (const section of sections) {
			if (!section.items.length) {
				continue;
			}
			const groupId = `isha-imm-sg-${nodes.length}`;
			const group = h('div.isha-imm-suggest__group', { role: 'group', 'aria-labelledby': groupId }, [h('div.isha-imm-suggest__title', { id: groupId, role: 'presentation', text: section.title })]);
			for (const item of section.items) {
				const index = this.items.length;
				const option = h('div.isha-imm-suggest__option', {
					id: `isha-imm-so-${index}`,
					role: 'option',
					'aria-selected': 'false',
					onClick: () => this.pick(index),
				}, [
					h('span.isha-imm-suggest__label', { text: item.label }),
					item.detail ? h('span.isha-imm-suggest__detail', { text: item.detail }) : null,
					item.kind === 'history'
						? h('button.isha-imm-suggest__remove', {
							type: 'button',
							tabindex: '-1',
							'aria-label': this.opts.u.sprintf(i18n.removeHistory, item.label),
							title: this.opts.u.sprintf(i18n.removeHistory, item.label),
							onClick: (e) => {
								e.stopPropagation();
								this.forget(item.value);
							},
						}, h('span', { 'aria-hidden': 'true', text: '×' }))
						: null,
				]);
				item.el = option;
				this.items.push(item);
				group.append(option);
			}
			nodes.push(group);
		}
		if (!nodes.length) {
			this.close();
			return;
		}
		if (isHistory) {
			nodes.push(h('div.isha-imm-suggest__foot', null, h('button.button-link', { type: 'button', tabindex: '-1', text: i18n.clearHistory, onClick: () => this.forget('') })));
		}
		this.list.replaceChildren(...nodes);
		this.list.hidden = false;
		this.input.setAttribute('aria-expanded', 'true');
	}

	close() {
		this.list.hidden = true;
		this.list.replaceChildren();
		this.items = [];
		this.active = -1;
		this.input.setAttribute('aria-expanded', 'false');
		this.input.removeAttribute('aria-activedescendant');
	}

	get isOpen() {
		return !this.list.hidden;
	}

	/**
	 * Xử lý phím từ ô tìm kiếm. Trả true nếu đã dùng phím đó.
	 *
	 * @param {KeyboardEvent} e Sự kiện.
	 * @returns {boolean}
	 */
	handleKey(e) {
		if (!this.isOpen) {
			if (e.key === 'ArrowDown') {
				this.refresh();
				return true;
			}
			return false;
		}
		if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
			const n = this.items.length;
			if (!n) {
				return true;
			}
			const step = e.key === 'ArrowDown' ? 1 : -1;
			this.setActive(this.active < 0 ? (step > 0 ? 0 : n - 1) : (this.active + step + n) % n);
			return true;
		}
		if (e.key === 'Enter' && this.active >= 0) {
			this.pick(this.active);
			return true;
		}
		if (e.key === 'Delete' && this.active >= 0 && this.items[this.active].kind === 'history') {
			this.forget(this.items[this.active].value);
			return true;
		}
		if (e.key === 'Escape') {
			this.close();
			return true;
		}
		if (e.key === 'Enter') {
			this.close();
		}
		return false;
	}

	setActive(index) {
		this.items.forEach((item, i) => item.el.setAttribute('aria-selected', i === index ? 'true' : 'false'));
		this.active = index;
		const el = this.items[index].el;
		this.input.setAttribute('aria-activedescendant', el.id);
		el.scrollIntoView({ block: 'nearest' });
	}

	pick(index) {
		const item = this.items[index];
		this.close();
		if (item) {
			this.opts.onPick(item);
		}
	}

	/**
	 * Ghi từ khoá vào lịch sử (gọi sau khi tìm xong).
	 *
	 * @param {string} q Từ khoá.
	 */
	async remember(q) {
		try {
			this.history = (await this.opts.api.addHistory(q)).history || [];
		} catch (e) {
			// Lịch sử không quan trọng bằng kết quả tìm.
		}
	}

	async forget(q) {
		try {
			this.history = (await this.opts.api.deleteHistory(q)).history || [];
		} catch (e) {
			return;
		}
		this.showHistory();
	}
}
