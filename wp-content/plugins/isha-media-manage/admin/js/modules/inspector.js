/**
 * Panel phải (inspector): xem trước, sửa Tiêu đề / Alt / Chú thích / Mô tả, thông tin file, sao chép đường dẫn.
 * Chỉ trường đã đổi mới được gửi lên khi lưu. Người không có quyền sửa file thấy các ô ở chế độ chỉ đọc.
 */

export class Inspector {
	/**
	 * @param {HTMLElement} root Phần tử aside.
	 * @param {Object} opts { u, fmt, i18n, api, onSaved(item), onClose(), onChangeFolder(id), onTrash(id), onRestore(id), onPurge(id), onKeep(id, keep),
	 *   onReplace(id, file), onRestoreVersion(id, version), onPickLang(id), onPairLang(id, variantId), onUnpairLang(id), onOpenItem(id),
	 *   picker }. picker = true khi nằm trong hộp chọn media: chỉ xem và sửa chữ (tiêu đề, Alt…), không thay file, ghép ảnh EN,
	 *   thùng rác hay mở trang sửa đầy đủ (rời trang sẽ mất bài đang soạn).
	 */
	constructor(root, opts) {
		this.root = root;
		this.opts = opts;
		this.id = 0;
		this.data = null;
		this.fields = {};
		this.controller = null;
		root.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && !e.defaultPrevented) {
				e.preventDefault();
				this.requestClose();
			}
		});
	}

	get isOpen() {
		return this.id > 0;
	}

	/**
	 * Có thay đổi chưa lưu không.
	 *
	 * @returns {boolean}
	 */
	isDirty() {
		return Object.keys(this.changes()).length > 0;
	}

	/**
	 * Mở một file. Trả false nếu người dùng không muốn bỏ thay đổi chưa lưu của file đang mở.
	 *
	 * @param {number} id ID file.
	 * @param {Object} [preview] Dữ liệu gọn từ lưới để hiện ngay trong lúc chờ.
	 * @returns {boolean}
	 */
	open(id, preview) {
		if (id === this.id) {
			return true;
		}
		if (this.isDirty() && !window.confirm(this.opts.i18n.discardConfirm)) {
			return false;
		}
		this.id = id;
		this.data = null;
		this.fields = {};
		this.root.hidden = false;
		this.renderLoading(preview);
		this.load(id);
		return true;
	}

	/**
	 * Đóng panel (có hỏi nếu còn thay đổi chưa lưu).
	 *
	 * @returns {boolean} Đã đóng hay chưa.
	 */
	requestClose() {
		if (this.isDirty() && !window.confirm(this.opts.i18n.discardConfirm)) {
			return false;
		}
		this.close();
		this.opts.onClose();
		return true;
	}

	close() {
		if (this.controller) {
			this.controller.abort();
		}
		this.id = 0;
		this.data = null;
		this.fields = {};
		this.root.hidden = true;
		this.root.replaceChildren();
	}

	/**
	 * Tải lại file đang mở (sau khi đổi thư mục). Giữ nguyên nội dung đang gõ nếu có.
	 */
	refresh() {
		if (this.id && !this.isDirty()) {
			this.load(this.id);
		}
	}

	async load(id) {
		if (this.controller) {
			this.controller.abort();
		}
		this.controller = new AbortController();
		try {
			const data = await this.opts.api.item(id, this.controller.signal);
			if (this.id !== id) {
				return;
			}
			this.data = data;
			this.render();
		} catch (err) {
			if (err.name === 'AbortError' || this.id !== id) {
				return;
			}
			this.renderError(err.message);
		}
	}

	/* --- Dựng ------------------------------------------------------------------ */

	header() {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		return h('div.isha-imm-insp__head', null, [
			h('h2.isha-imm-insp__title', { id: 'isha-imm-insp-title', tabindex: '-1', text: i18n.details }),
			h('button.isha-imm-insp__close', { type: 'button', 'aria-label': i18n.close, title: i18n.close, onClick: () => this.requestClose() }, h('span', { 'aria-hidden': 'true', text: '×' })),
		]);
	}

	renderLoading(preview) {
		const { h } = this.opts.u;
		const media = preview && preview.thumb ? h('img', { src: preview.thumb, alt: '' }) : null;
		this.root.replaceChildren(
			this.header(),
			h('div.isha-imm-insp__preview', { class: preview && preview.icon ? 'is-icon' : null }, media),
			h('p.isha-imm-insp__status', { role: 'status', text: this.opts.i18n.loading })
		);
	}

	renderError(message) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		const id = this.id;
		this.root.replaceChildren(
			this.header(),
			h('div.isha-imm-insp__body', null, [
				h('p.isha-imm-notice.is-error', { role: 'alert', text: `${i18n.loadItemError} ${message || ''}`.trim() }),
				h('button.button', { type: 'button', text: i18n.retry, onClick: () => this.load(id) }),
			])
		);
	}

	render() {
		const { h } = this.opts.u;
		const { i18n, fmt } = this.opts;
		const d = this.data;
		const isImage = d.type === 'image';
		const canEdit = !!d.can_edit;

		let media;
		if (isImage) {
			media = h('img', { src: d.preview || d.url, alt: '', decoding: 'async' });
		} else if (d.type === 'video') {
			media = h('video', { src: d.url, controls: true, preload: 'metadata' });
		} else if (d.type === 'audio') {
			media = h('audio', { src: d.url, controls: true, preload: 'none' });
		} else {
			media = h('img', { src: d.icon, alt: '' });
		}

		const form = h('form.isha-imm-insp__form', {
			onSubmit: (e) => {
				e.preventDefault();
				this.save();
			},
		});

		this.fields = {};
		form.append(this.field('title', i18n.fieldTitle, d.title, 'input', canEdit));
		if (isImage) {
			let hint = i18n.fieldAltHelp;
			let warn = false;
			if (d.alt_state === 0) {
				hint = i18n.altEmpty + ' ' + i18n.fieldAltHelp;
				warn = true;
			} else if (d.alt_state === 1) {
				hint = i18n.altDefault;
				warn = true;
			}
			form.append(this.field('alt', i18n.fieldAlt, d.alt, 'textarea', canEdit, hint, warn));
		}
		form.append(this.field('caption', i18n.fieldCaption, d.caption, 'textarea', canEdit));
		form.append(this.field('description', i18n.fieldDesc, d.description, 'textarea', canEdit));

		this.status = h('p.isha-imm-insp__status', { role: 'status', 'aria-live': 'polite' });
		if (canEdit) {
			this.saveBtn = h('button.button.button-primary', { type: 'submit', text: i18n.save, disabled: true });
			form.append(h('div.isha-imm-insp__actions', null, [this.saveBtn, this.status]));
			form.append(h('p.isha-imm-insp__note', { text: i18n.translateNote }));
		} else {
			form.append(h('p.isha-imm-notice', { text: i18n.readOnly }));
		}

		const info = h('dl.isha-imm-insp__info');
		const addInfo = (label, value) => {
			if (value) {
				info.append(h('dt', { text: label }), h('dd', null, value));
			}
		};
		addInfo(i18n.infoFile, d.filename);
		addInfo(i18n.infoType, (d.ext || '').toUpperCase() || d.mime);
		addInfo(i18n.infoSize, fmt.bytes(d.size));
		addInfo(i18n.infoDims, fmt.dims(d.width, d.height));
		addInfo(i18n.infoDate, fmt.date(d.date));
		addInfo(i18n.infoAuthor, d.author);
		if (d.parent) {
			addInfo(i18n.infoParent, d.parent.edit ? h('a', { href: d.parent.edit, text: d.parent.title }) : d.parent.title);
		}

		const urlInput = h('input.isha-imm-insp__url', { type: 'text', readonly: true, value: d.url, id: 'isha-imm-insp-url', 'aria-label': i18n.infoUrl });
		const copyStatus = h('span.screen-reader-text', { role: 'status', 'aria-live': 'polite' });
		const copyBtn = h('button.button', {
			type: 'button',
			text: i18n.copy,
			onClick: async () => {
				try {
					await navigator.clipboard.writeText(d.url);
				} catch (e) {
					urlInput.select();
					document.execCommand('copy');
				}
				copyStatus.textContent = i18n.copied;
				copyBtn.textContent = i18n.copied;
				setTimeout(() => {
					copyBtn.textContent = i18n.copy;
					copyStatus.textContent = '';
				}, 2000);
			},
		});

		// Thư mục.
		const org = h('div.isha-imm-insp__org');
		const trail = (d.folder_trail || []).map((f) => f.name).join(' / ') || i18n.uncategorized;
		org.append(
			h('div.isha-imm-insp__orgrow', null, [
				h('span.isha-imm-insp__orglabel', { text: i18n.folder }),
				h('span.isha-imm-insp__orgvalue', { text: trail }),
				h('button.button-link', { type: 'button', text: i18n.changeFolder, onClick: () => this.opts.onChangeFolder(d.id) }),
			])
		);

		// Đang dùng ở đâu.
		const usage = h('section.isha-imm-insp__usage', { 'aria-labelledby': 'isha-imm-insp-usage' });
		usage.append(h('h3.isha-imm-insp__subtitle', { id: 'isha-imm-insp-usage', text: i18n.usedIn }));
		if (!d.scanned_at) {
			usage.append(h('p.isha-imm-insp__help', { text: i18n.scanPending }));
		} else if (!(d.usage || []).length) {
			usage.append(h('p.isha-imm-insp__help.is-warn', { text: i18n.noReference }));
		} else {
			const list = h('ul.isha-imm-insp__uses', { role: 'list' });
			for (const use of d.usage) {
				const title = use.edit ? h('a', { href: use.edit, text: use.title }) : h('span', { text: use.title });
				list.append(
					h('li', null, [
						h('span.isha-imm-insp__usetitle', null, title),
						h('span.isha-imm-insp__usemeta', { text: [use.kind, use.context].filter(Boolean).join(' · ') }),
						use.view ? h('a.isha-imm-insp__useview', { href: use.view, target: '_blank', rel: 'noopener', text: i18n.view }) : null,
					])
				);
			}
			usage.append(list);
		}
		if (d.scanned_at) {
			usage.append(h('p.isha-imm-insp__note', { text: this.opts.u.sprintf(i18n.scannedAt, fmt.date(new Date(d.scanned_at * 1000).toISOString())) }));
		}

		// Thay file (giữ ID và URL) và các bản cũ có thể khôi phục.
		const picker = !!this.opts.picker;
		const replace = picker ? null : this.replaceSection(d);
		// Ảnh riêng theo ngôn ngữ.
		const lang = picker ? null : this.langSection(d);

		// Giữ lại, thùng rác.
		const care = h('div.isha-imm-insp__care');
		if (d.trashed_at) {
			care.append(h('p.isha-imm-notice.is-error', { text: this.opts.u.sprintf(i18n.inTrashSince, fmt.date(d.trashed_at)) }));
			if (d.can_delete) {
				care.append(h('button.button', { type: 'button', text: i18n.restore, onClick: () => this.opts.onRestore(d.id) }));
			}
			if (d.can_purge) {
				care.append(h('button.button.is-danger-link', { type: 'button', text: i18n.purge, onClick: () => this.opts.onPurge(d.id) }));
			}
		} else {
			if (d.can_edit) {
				const keepId = 'isha-imm-keep';
				const keepBox = h('input', { type: 'checkbox', id: keepId, checked: !!d.keep });
				keepBox.addEventListener('change', () => this.opts.onKeep(d.id, keepBox.checked));
				care.append(h('p.isha-imm-insp__check', null, [keepBox, h('label', { for: keepId, text: i18n.keepLabel })]));
			}
			if (d.can_delete) {
				const used = (d.usage_count || 0) > 0;
				care.append(h('button.button', { type: 'button', text: i18n.moveToTrash, disabled: used, 'aria-describedby': used ? 'isha-imm-trash-why' : null, onClick: () => this.opts.onTrash(d.id) }));
				if (used) {
					care.append(h('p.isha-imm-insp__help', { id: 'isha-imm-trash-why', text: i18n.cannotTrashUsed }));
				}
			}
		}

		const links = h('p.isha-imm-insp__links', null, [
			h('a.button', { href: d.url, target: '_blank', rel: 'noopener', text: i18n.openFile }),
			d.edit_link && !picker ? h('a.button', { href: d.edit_link, text: i18n.openEdit }) : null,
		]);

		this.root.replaceChildren(
			this.header(),
			h('div.isha-imm-insp__preview', { class: !isImage && d.type !== 'video' && d.type !== 'audio' ? 'is-icon' : null }, media),
			h('div.isha-imm-insp__body', null, [
				h('p.isha-imm-insp__name', { text: d.title || d.filename }),
				org,
				lang,
				usage,
				form,
				info,
				h('label.isha-imm-insp__label', { for: 'isha-imm-insp-url', text: i18n.infoUrl }),
				h('div.isha-imm-insp__copy', null, [urlInput, copyBtn]),
				copyStatus,
				links,
				replace,
				picker ? null : care,
			])
		);
	}

	/**
	 * Mục "Thay file": nút chọn file cùng định dạng + danh sách bản cũ (30 ngày).
	 *
	 * @param {Object} d Dữ liệu file.
	 * @returns {HTMLElement|null}
	 */
	replaceSection(d) {
		const { h, sprintf } = this.opts.u;
		const { i18n, fmt } = this.opts;
		if (!d.can_edit || d.trashed_at) {
			return null;
		}
		const ext = (d.ext || '').toLowerCase();
		const accept = ['jpg', 'jpeg', 'jpe'].includes(ext) ? '.jpg,.jpeg,.jpe' : ext ? `.${ext}` : '';
		const input = h('input', { type: 'file', accept, hidden: true, tabindex: '-1' });
		input.addEventListener('change', () => {
			if (input.files && input.files[0]) {
				this.opts.onReplace(d.id, input.files[0]);
			}
			input.value = '';
		});
		const section = h('section.isha-imm-insp__replace', { 'aria-labelledby': 'isha-imm-insp-replace' }, [
			h('h3.isha-imm-insp__subtitle', { id: 'isha-imm-insp-replace', text: i18n.replaceTitle }),
			h('p.isha-imm-insp__help', { text: sprintf(i18n.replaceHelp, (ext || '').toUpperCase()) }),
			h('button.button', { type: 'button', text: i18n.replaceFile, onClick: () => input.click() }),
			input,
		]);
		if ((d.versions || []).length) {
			const list = h('ul.isha-imm-insp__versions', { role: 'list' });
			for (const v of d.versions) {
				const facts = [fmt.date(v.date), fmt.dims(v.width, v.height), v.size ? fmt.bytes(v.size) : '', v.user].filter(Boolean).join(' · ');
				list.append(
					h('li', null, [
						h('span', { text: facts }),
						h('button.button-link', { type: 'button', text: i18n.restoreVersion, onClick: () => this.opts.onRestoreVersion(d.id, v.id) }),
					])
				);
			}
			section.append(h('p.isha-imm-insp__label', { text: i18n.oldVersions }), list, h('p.isha-imm-insp__note', { text: i18n.versionsNote }));
		}
		return section;
	}

	/**
	 * Mục "Ảnh theo ngôn ngữ": ô VI (ảnh này) và ô EN (kéo ảnh vào hoặc chọn).
	 *
	 * @param {Object} d Dữ liệu file.
	 * @returns {HTMLElement|null}
	 */
	langSection(d) {
		const { h, sprintf } = this.opts.u;
		const { i18n } = this.opts;
		const lang = d.lang;
		if (!lang || (!lang.enabled && !lang.variant && !(lang.bases || []).length)) {
			return null;
		}
		const section = h('section.isha-imm-insp__lang', { 'aria-labelledby': 'isha-imm-insp-lang' }, [h('h3.isha-imm-insp__subtitle', { id: 'isha-imm-insp-lang', text: i18n.langTitle })]);
		if (!lang.enabled) {
			section.append(h('p.isha-imm-insp__help', { text: i18n.langDisabled }));
		}

		// Ảnh này là bản EN của ảnh khác.
		if ((lang.bases || []).length) {
			for (const base of lang.bases) {
				section.append(
					h('p.isha-imm-insp__help', null, [
						i18n.langIsVariantOf + ' ',
						h('button.button-link', { type: 'button', text: base.title || `#${base.id}`, onClick: () => this.opts.onOpenItem(base.id) }),
					])
				);
			}
			return section;
		}

		const slot = (label, item, isEn) => {
			const box = h('div.isha-imm-lang__slot', { class: isEn ? 'is-en' : null }, [
				h('span.isha-imm-lang__tag', { text: label }),
				item && item.thumb ? h('img', { src: item.thumb, alt: '', decoding: 'async' }) : h('span.isha-imm-lang__empty', { text: isEn ? i18n.langEmpty : '' }),
				item && isEn ? h('button.button-link.isha-imm-lang__name', { type: 'button', text: item.title || `#${item.id}`, onClick: () => this.opts.onOpenItem(item.id) }) : null,
			]);
			return box;
		};
		const enSlot = slot('EN', lang.variant, true);
		const row = h('div.isha-imm-lang', null, [slot('VI', { thumb: d.preview || d.url }, false), enSlot]);
		section.append(row);

		if (d.can_edit) {
			// Kéo một thẻ ảnh từ lưới vào ô EN để ghép.
			const accepts = (e) => Array.from(e.dataTransfer.types || []).includes('application/x-isha-imm-items');
			enSlot.addEventListener('dragover', (e) => {
				if (accepts(e)) {
					e.preventDefault();
					e.dataTransfer.dropEffect = 'copy';
					enSlot.classList.add('is-drop-into');
				}
			});
			enSlot.addEventListener('dragleave', () => enSlot.classList.remove('is-drop-into'));
			enSlot.addEventListener('drop', (e) => {
				enSlot.classList.remove('is-drop-into');
				if (!accepts(e)) {
					return;
				}
				e.preventDefault();
				let ids = [];
				try {
					ids = JSON.parse(e.dataTransfer.getData('application/x-isha-imm-items') || '[]');
				} catch (err) {
					ids = [];
				}
				if (ids.length) {
					this.opts.onPairLang(d.id, Number(ids[0]));
				}
			});
			section.append(
				h('div.isha-imm-lang__actions', null, [
					h('button.button', { type: 'button', text: lang.variant ? i18n.langChange : i18n.langPick, onClick: () => this.opts.onPickLang(d.id) }),
					lang.variant ? h('button.button-link.is-danger-link', { type: 'button', text: i18n.langUnpair, onClick: () => this.opts.onUnpairLang(d.id) }) : null,
				]),
				h('p.isha-imm-insp__note', { text: lang.variant ? sprintf(i18n.langPairedNote, lang.variant.title || '') : i18n.langHelp })
			);
		}
		return section;
	}

	/**
	 * Một ô nhập có nhãn và chú thích.
	 *
	 * @returns {HTMLElement}
	 */
	field(key, label, value, kind, canEdit, help, warn) {
		const { h } = this.opts.u;
		const id = `isha-imm-f-${key}`;
		const helpId = help ? `${id}-help` : null;
		const control =
			kind === 'textarea'
				? h('textarea', { id, rows: key === 'description' ? 3 : 2, readonly: !canEdit, 'aria-describedby': helpId })
				: h('input', { id, type: 'text', readonly: !canEdit, 'aria-describedby': helpId });
		control.value = value || '';
		control.addEventListener('input', () => this.updateDirty());
		control.addEventListener('keydown', (e) => {
			if (e.key === 's' && (e.ctrlKey || e.metaKey)) {
				e.preventDefault();
				this.save();
			}
		});
		this.fields[key] = { control, initial: value || '' };

		return h('div.isha-imm-insp__field', null, [
			h('label', { for: id, text: label }),
			control,
			help ? h('p.isha-imm-insp__help', { id: helpId, class: warn ? 'is-warn' : null, text: help }) : null,
		]);
	}

	/**
	 * Các trường đã đổi.
	 *
	 * @returns {Object}
	 */
	changes() {
		const out = {};
		for (const [key, field] of Object.entries(this.fields)) {
			if (field.control.value !== field.initial) {
				out[key] = field.control.value;
			}
		}
		return out;
	}

	updateDirty() {
		if (this.saveBtn) {
			this.saveBtn.disabled = !this.isDirty();
		}
		if (this.status) {
			this.status.textContent = '';
		}
	}

	async save() {
		const body = this.changes();
		if (!Object.keys(body).length || !this.saveBtn || this.saving) {
			return;
		}
		const { i18n } = this.opts;
		const id = this.id;
		this.saving = true;
		this.saveBtn.disabled = true;
		this.status.textContent = i18n.saving;
		try {
			const data = await this.opts.api.save(id, body);
			if (this.id !== id) {
				return;
			}
			for (const [key, field] of Object.entries(this.fields)) {
				const fresh = data[key] !== undefined ? data[key] : field.control.value;
				field.control.value = fresh;
				field.initial = fresh;
			}
			this.data = data;
			this.status.textContent = i18n.saved;
			this.opts.onSaved(data);
			this.render();
			this.status.textContent = i18n.saved;
			const title = this.root.querySelector('.isha-imm-insp__title');
			if (title) {
				title.focus();
			}
		} catch (err) {
			this.status.textContent = `${i18n.saveError} ${err.message || ''}`.trim();
			this.saveBtn.disabled = !this.isDirty();
		} finally {
			this.saving = false;
		}
	}
}
