/**
 * Màn hình "File trùng lặp": mỗi nhóm một thẻ ngang, ảnh đặt cạnh nhau kèm dung lượng, kích thước, định dạng, ngày,
 * số chỗ đang dùng; nhãn "Giống hệt" / "Giống về hình"; gợi ý file nên giữ (người dùng luôn là người chọn).
 * Thao tác: giữ file đã chọn và gộp các file còn lại (có hoàn tác), "Không phải trùng", so sánh hai ảnh.
 * Không có thao tác xoá tự động: file bỏ đi chỉ vào Thùng rác ISHA khi hết tham chiếu.
 */

export class DupesView {
	/**
	 * @param {HTMLElement} root Phần tử chứa.
	 * @param {Object} opts { u, fmt, i18n, api, dialogs, say(text), errorText(err), onOpenItem(id), onChanged(res) }.
	 */
	constructor(root, opts) {
		this.root = root;
		this.opts = opts;
		this.page = 1;
		this.total = 0;
		this.loading = false;
	}

	async load() {
		this.page = 1;
		this.root.replaceChildren(this.opts.u.h('p.isha-imm-dupes__status', { role: 'status', text: this.opts.i18n.loading }));
		await this.fetch(false);
	}

	async fetch(append) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		if (this.loading) {
			return;
		}
		this.loading = true;
		try {
			const res = await this.opts.api.dupes(this.page);
			this.total = res.total;
			if (!append) {
				this.root.replaceChildren(
					h('p.isha-imm-dupes__intro', { text: i18n.dupesIntro }),
					(this.list = h('div.isha-imm-dupes__list'))
				);
			}
			if (this.more) {
				this.more.remove();
			}
			if (!res.groups.length && !append) {
				this.list.append(h('p.isha-imm-dupes__empty', { text: i18n.dupesEmpty }));
			}
			res.groups.forEach((group) => this.list.append(this.card(group)));
			const shown = this.list.querySelectorAll('.isha-imm-dupe').length;
			if (shown < this.total) {
				this.more = h('button.button.isha-imm-dupes__more', {
					type: 'button',
					text: i18n.dupesMore,
					onClick: () => {
						this.page++;
						this.fetch(true);
					},
				});
				this.root.append(this.more);
			}
			this.opts.onChanged({ dupes: res.counts });
		} catch (err) {
			this.root.replaceChildren(h('p.isha-imm-notice.is-error', { role: 'alert', text: this.opts.errorText(err) }));
		} finally {
			this.loading = false;
		}
	}

	/**
	 * Một nhóm trùng.
	 *
	 * @param {Object} group { kind, distance, items }.
	 * @returns {HTMLElement}
	 */
	card(group) {
		const { h, sprintf } = this.opts.u;
		const { i18n, fmt } = this.opts;
		const name = `isha-imm-keep-${Math.random().toString(36).slice(2, 8)}`;
		const label = group.kind === 'exact' ? i18n.dupeExact : sprintf(i18n.dupeVisual, group.distance);
		const items = h('ul.isha-imm-dupe__items', { role: 'list' });

		for (const item of group.items) {
			const radioId = `${name}-${item.id}`;
			const facts = [(item.ext || '').toUpperCase(), fmt.bytes(item.size), fmt.dims(item.width, item.height), fmt.date(item.date)].filter(Boolean).join(' · ');
			const usage = item.usage === null ? i18n.dupeUsageUnknown : item.usage > 0 ? sprintf(i18n.dupeUsage, fmt.number(item.usage)) : i18n.dupeUnused;
			items.append(
				h('li.isha-imm-dupe__item', { class: item.suggested ? 'is-suggested' : null }, [
					h('button.isha-imm-dupe__thumb', { type: 'button', 'aria-label': sprintf(i18n.dupeOpen, item.title || item.filename), onClick: () => this.opts.onOpenItem(item.id) }, h('img', { src: item.thumb, alt: '', loading: 'lazy', decoding: 'async' })),
					h('label.isha-imm-dupe__keep', { for: radioId }, [
						h('input', { type: 'radio', name, id: radioId, value: String(item.id), checked: !!item.suggested, disabled: !item.can_edit }),
						h('span', { text: i18n.dupeKeepThis }),
					]),
					item.suggested ? h('span.isha-status.isha-status--confirmed', { text: i18n.dupeSuggested }) : null,
					h('p.isha-imm-dupe__title', { text: item.title || item.filename }),
					h('p.isha-imm-dupe__facts', { text: facts }),
					h('p.isha-imm-dupe__facts', { text: usage }),
					item.alt_state === 2 ? null : item.alt_state === null ? null : h('p.isha-imm-dupe__facts.is-warn', { text: i18n.dupeNoAlt }),
				])
			);
		}

		const result = h('div.isha-imm-dupe__result', { 'aria-live': 'polite' });
		const images = group.items.filter((x) => x.large);
		const card = h('section.isha-imm-dupe', { 'aria-label': `${label} · ${sprintf(i18n.dupeCount, group.items.length)}` }, [
			h('div.isha-imm-dupe__head', null, [
				h('span.isha-status', { class: group.kind === 'exact' ? 'isha-status--cancelled' : 'isha-status--new', text: label }),
				h('span.isha-imm-dupe__count', { text: sprintf(i18n.dupeCount, group.items.length) }),
			]),
			items,
			h('div.isha-imm-dupe__actions', null, [
				h('button.button.button-primary', { type: 'button', text: i18n.dupeMerge, onClick: () => this.merge(card, group, name, result) }),
				images.length >= 2 ? h('button.button', { type: 'button', text: i18n.dupeCompare, onClick: () => this.compare(images, card, name) }) : null,
				h('button.button-link', { type: 'button', text: i18n.dupeIgnore, onClick: () => this.ignore(card, group) }),
			]),
			result,
		]);
		return card;
	}

	selectedKeep(card, name) {
		const checked = card.querySelector(`input[name="${name}"]:checked`);
		return checked ? Number(checked.value) : 0;
	}

	async merge(card, group, name, result) {
		const { h, sprintf } = this.opts.u;
		const { i18n, fmt } = this.opts;
		const keep = this.selectedKeep(card, name);
		if (!keep) {
			this.opts.say(i18n.dupePickKeep);
			return;
		}
		const remove = group.items.map((x) => x.id).filter((id) => id !== keep);
		const kept = group.items.find((x) => x.id === keep);
		const ok = await this.opts.dialogs.confirm({
			title: sprintf(i18n.dupeMergeTitle, kept ? kept.title || kept.filename : ''),
			message: i18n.dupeMergeText,
			ok: i18n.dupeMerge,
		});
		if (!ok) {
			return;
		}
		try {
			const res = await this.opts.api.dupeMerge(keep, remove);
			this.opts.onChanged(res);
			card.classList.add('is-done');
			for (const button of card.querySelectorAll('.isha-imm-dupe__actions button, input')) {
				button.disabled = true;
			}
			const lines = [h('p', { text: sprintf(i18n.dupeMerged, fmt.number(res.changed), fmt.number(res.trashed.length)) })];
			for (const left of res.manual) {
				const places = h('ul.isha-imm-dupe__manual', { role: 'list' }, left.places.map((p) => h('li', null, p.edit ? h('a', { href: p.edit, text: `${p.title} (${p.kind})` }) : h('span', { text: `${p.title} (${p.kind})` }))));
				lines.push(h('p', { text: sprintf(i18n.dupeManual, left.title) }), places);
			}
			lines.push(
				h('button.button-link', {
					type: 'button',
					text: i18n.dupeUndo,
					onClick: async () => {
						try {
							const undone = await this.opts.api.dupeUndo(res.merge);
							this.opts.onChanged(undone);
							this.opts.say(i18n.dupeUndone);
							this.load();
						} catch (err) {
							this.opts.say(this.opts.errorText(err));
						}
					},
				})
			);
			result.replaceChildren(...lines);
			this.opts.say(i18n.dupeMergedShort);
		} catch (err) {
			this.opts.say(this.opts.errorText(err));
		}
	}

	async ignore(card, group) {
		try {
			const res = await this.opts.api.dupeIgnore(group.items.map((x) => x.id));
			this.opts.onChanged({ dupes: res.counts });
			card.remove();
			this.opts.say(this.opts.i18n.dupeIgnored);
		} catch (err) {
			this.opts.say(this.opts.errorText(err));
		}
	}

	/**
	 * So sánh hai ảnh: chồng lên nhau với thanh trượt, hoặc đổi qua lại để thấy khác biệt.
	 *
	 * @param {Array} images Ảnh trong nhóm.
	 * @param {HTMLElement} card Thẻ nhóm.
	 * @param {string} name Tên nhóm radio.
	 */
	compare(images, card, name) {
		const { h, sprintf } = this.opts.u;
		const { i18n, fmt } = this.opts;
		const keep = this.selectedKeep(card, name);
		const a = images.find((x) => x.id === keep) || images[0];
		const others = images.filter((x) => x !== a);
		this.opts.dialogs.open((dialog, done) => {
			const otherSelect = h('select', { 'aria-label': i18n.compareWith }, others.map((x) => h('option', { value: String(x.id), text: x.title || x.filename })));
			const base = h('img.isha-imm-compare__img', { src: a.large, alt: a.title || '' });
			const top = h('img.isha-imm-compare__img.is-top', { src: others[0].large, alt: others[0].title || '' });
			const stage = h('div.isha-imm-compare__stage', null, [base, top]);
			const slider = h('input', { type: 'range', min: '0', max: '100', value: '50', 'aria-label': i18n.compareSlider });
			const caption = h('p.isha-imm-dialog__text', { 'aria-live': 'polite' });
			const describe = () => {
				const b = others.find((x) => String(x.id) === otherSelect.value) || others[0];
				caption.textContent = sprintf(i18n.compareCaption, a.title || a.filename, fmt.dims(a.width, a.height), b.title || b.filename, fmt.dims(b.width, b.height));
			};
			const apply = () => {
				stage.style.setProperty('--isha-imm-split', `${slider.value}%`);
			};
			otherSelect.addEventListener('change', () => {
				const b = others.find((x) => String(x.id) === otherSelect.value);
				top.src = b.large;
				describe();
			});
			slider.addEventListener('input', apply);
			apply();
			describe();
			return h('div.isha-imm-dialog__body.is-wide', null, [
				h('h2.isha-imm-dialog__title', { text: i18n.dupeCompare }),
				others.length > 1 ? otherSelect : null,
				stage,
				slider,
				h('div.isha-imm-dialog__row', null, [
					h('button.button', { type: 'button', text: i18n.compareShowA, onClick: () => { slider.value = '100'; apply(); } }),
					h('button.button', { type: 'button', text: i18n.compareShowB, onClick: () => { slider.value = '0'; apply(); } }),
				]),
				caption,
				h('div.isha-imm-dialog__actions', null, [h('button.button', { type: 'button', text: i18n.close, onClick: () => done(null) })]),
			]);
		}, i18n.dupeCompare);
	}
}
