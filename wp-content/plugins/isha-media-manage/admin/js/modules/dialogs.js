/**
 * Hộp thoại và menu nhỏ dùng chung: xác nhận, nhập tên, chọn đích (thư mục), menu thao tác.
 * Dùng phần tử <dialog> gốc (showModal): trình duyệt tự giữ focus trong hộp thoại, Esc để đóng.
 */

export class Dialogs {
	/**
	 * @param {Object} opts { u, i18n }.
	 */
	constructor(opts) {
		this.opts = opts;
		this.menuEl = null;
	}

	/**
	 * Mở một <dialog> và trả Promise với giá trị khi đóng.
	 *
	 * @param {Function} build (dialog, done) => nội dung. Gọi done(value) để đóng với kết quả.
	 * @param {string} label Tiêu đề cho trình đọc màn hình.
	 * @returns {Promise<any>}
	 */
	open(build, label) {
		const { h } = this.opts.u;
		return new Promise((resolve) => {
			const dialog = h('dialog.isha-imm-dialog', { 'aria-label': label });
			let result = null;
			const done = (value) => {
				result = value;
				dialog.close();
			};
			dialog.addEventListener('close', () => {
				dialog.remove();
				resolve(result);
			});
			dialog.addEventListener('click', (e) => {
				if (e.target === dialog) {
					dialog.close(); // Bấm ra ngoài khung: huỷ.
				}
			});
			dialog.append(build(dialog, done));
			document.body.append(dialog);
			dialog.showModal();
		});
	}

	/**
	 * Hộp xác nhận.
	 *
	 * @param {Object} o { title, message, ok, danger }.
	 * @returns {Promise<boolean>}
	 */
	confirm(o) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		return this.open(
			(dialog, done) =>
				h('form.isha-imm-dialog__body', { method: 'dialog', onSubmit: (e) => { e.preventDefault(); done(true); } }, [
					h('h2.isha-imm-dialog__title', { text: o.title }),
					o.message ? h('p.isha-imm-dialog__text', { text: o.message }) : null,
					h('div.isha-imm-dialog__actions', null, [
						h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(false) }),
						h(`button.button.button-primary${o.danger ? '.is-danger' : ''}`, { type: 'submit', text: o.ok, autofocus: true }),
					]),
				]),
			o.title
		).then((value) => value === true);
	}

	/**
	 * Hộp nhập một dòng (tên thư mục).
	 *
	 * @param {Object} o { title, label, value, ok, validate(value) => thông báo lỗi | '' }.
	 * @returns {Promise<string|null>}
	 */
	prompt(o) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		return this.open((dialog, done) => {
			const input = h('input.isha-imm-dialog__input', { type: 'text', id: 'isha-imm-dialog-input', maxlength: '100', autocomplete: 'off' });
			input.value = o.value || '';
			const error = h('p.isha-imm-dialog__error', { role: 'alert' });
			const form = h('form.isha-imm-dialog__body', {
				onSubmit: async (e) => {
					e.preventDefault();
					const value = input.value.trim();
					if (!value) {
						error.textContent = i18n.nameRequired;
						input.focus();
						return;
					}
					if (o.submit) {
						const message = await o.submit(value);
						if (message) {
							error.textContent = message;
							input.focus();
							return;
						}
					}
					done(value);
				},
			}, [
				h('h2.isha-imm-dialog__title', { text: o.title }),
				h('label', { for: 'isha-imm-dialog-input', text: o.label }),
				input,
				error,
				h('div.isha-imm-dialog__actions', null, [
					h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(null) }),
					h('button.button.button-primary', { type: 'submit', text: o.ok }),
				]),
			]);
			requestAnimationFrame(() => {
				input.focus();
				input.select();
			});
			return form;
		}, o.title);
	}

	/**
	 * Chọn một đích trong danh sách (có ô lọc). Trả value của mục được chọn, hoặc null nếu huỷ.
	 *
	 * @param {Object} o { title, options: [{ value, label, depth, count, current }], createLabel, onCreate() }.
	 * @returns {Promise<any>}
	 */
	pick(o) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		return this.open((dialog, done) => {
			const filter = h('input.isha-imm-dialog__input', { type: 'search', placeholder: i18n.filterPlaceholder, 'aria-label': i18n.filterPlaceholder, autocomplete: 'off' });
			const list = h('ul.isha-imm-pick', { role: 'list' });
			const buttons = [];
			for (const opt of o.options) {
				const btn = h('button.isha-imm-pick__item', {
					type: 'button',
					class: opt.current ? 'is-current' : null,
					style: `--depth:${opt.depth || 0}`,
					disabled: !!opt.disabled,
					onClick: () => done({ value: opt.value }),
				}, [h('span.isha-imm-pick__label', { text: opt.label }), opt.count !== undefined ? h('span.isha-imm-pick__count', { text: String(opt.count) }) : null]);
				btn.dataset.search = (opt.search || opt.label).toLowerCase();
				buttons.push(btn);
				list.append(h('li', null, btn));
			}
			const empty = h('p.isha-imm-dialog__text', { hidden: true, text: i18n.noMatch });
			filter.addEventListener('input', () => {
				const q = this.opts.u.fold(filter.value);
				let shown = 0;
				for (const btn of buttons) {
					const show = !q || this.opts.u.fold(btn.dataset.search).includes(q);
					btn.parentElement.hidden = !show;
					shown += show ? 1 : 0;
				}
				empty.hidden = shown > 0;
			});
			filter.addEventListener('keydown', (e) => {
				if (e.key === 'ArrowDown') {
					e.preventDefault();
					const first = buttons.find((b) => !b.parentElement.hidden && !b.disabled);
					if (first) {
						first.focus();
					}
				}
			});
			list.addEventListener('keydown', (e) => {
				if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') {
					return;
				}
				e.preventDefault();
				const visible = buttons.filter((b) => !b.parentElement.hidden && !b.disabled);
				const i = visible.indexOf(document.activeElement);
				const next = visible[e.key === 'ArrowDown' ? Math.min(visible.length - 1, i + 1) : Math.max(0, i - 1)];
				if (next) {
					next.focus();
				}
			});
			requestAnimationFrame(() => filter.focus());
			return h('div.isha-imm-dialog__body', null, [
				h('h2.isha-imm-dialog__title', { text: o.title }),
				filter,
				list,
				empty,
				h('div.isha-imm-dialog__actions', null, [
					o.createLabel ? h('button.button', { type: 'button', text: o.createLabel, onClick: () => done({ create: true }) }) : null,
					h('button.button', { type: 'button', text: i18n.cancel, onClick: () => done(null) }),
				]),
			]);
		}, o.title);
	}

	/**
	 * Menu thao tác nhỏ cạnh một nút.
	 *
	 * @param {HTMLElement} anchor Nút mở menu.
	 * @param {Array<{label:string,danger?:boolean,run:Function}>} items Mục.
	 */
	menu(anchor, items) {
		const { h } = this.opts.u;
		this.closeMenu();
		const menu = h('div.isha-imm-menu', { role: 'menu' });
		const buttons = items.map((item) =>
			h('button.isha-imm-menu__item', {
				type: 'button',
				role: 'menuitem',
				class: item.danger ? 'is-danger' : null,
				text: item.label,
				onClick: () => {
					this.closeMenu();
					item.run();
				},
			})
		);
		menu.append(...buttons);
		document.body.append(menu);
		const rect = anchor.getBoundingClientRect();
		const top = Math.min(rect.bottom + 4, window.innerHeight - menu.offsetHeight - 8);
		const left = Math.min(rect.left, window.innerWidth - menu.offsetWidth - 8);
		menu.style.top = `${top + window.scrollY}px`;
		menu.style.left = `${left + window.scrollX}px`;
		anchor.setAttribute('aria-expanded', 'true');

		const onKey = (e) => {
			const i = buttons.indexOf(document.activeElement);
			if (e.key === 'Escape') {
				e.preventDefault();
				this.closeMenu();
				anchor.focus();
			} else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				const next = buttons[(i + (e.key === 'ArrowDown' ? 1 : buttons.length - 1)) % buttons.length];
				next.focus();
			} else if (e.key === 'Tab') {
				this.closeMenu();
			}
		};
		const onDown = (e) => {
			if (!menu.contains(e.target) && e.target !== anchor) {
				this.closeMenu();
			}
		};
		menu.addEventListener('keydown', onKey);
		setTimeout(() => document.addEventListener('pointerdown', onDown), 0);
		this.menuEl = { menu, anchor, onDown };
		buttons[0].focus();
	}

	closeMenu() {
		if (!this.menuEl) {
			return;
		}
		const { menu, anchor, onDown } = this.menuEl;
		document.removeEventListener('pointerdown', onDown);
		anchor.setAttribute('aria-expanded', 'false');
		menu.remove();
		this.menuEl = null;
	}
}
