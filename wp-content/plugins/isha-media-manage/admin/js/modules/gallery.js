/**
 * Gallery xem trước: trình chiếu toàn màn hình các ảnh trong danh sách đang mở (thư mục, kết quả lọc).
 * Chỉ để xem trong wp-admin, không xuất gì ra frontend.
 *
 * Mở: nút "Xem trình chiếu" hoặc phím Space trên một thẻ. Phím: ← → chuyển ảnh, Home/End, Esc đóng.
 */

export class Gallery {
	/**
	 * @param {Object} opts { u, fmt, i18n, getItems() => mảng file đã tải, onClose(id) }.
	 */
	constructor(opts) {
		this.opts = opts;
		this.dialog = null;
		this.images = [];
		this.index = 0;
	}

	/**
	 * Mở trình chiếu.
	 *
	 * @param {number} [startId] File bắt đầu (không phải ảnh thì bắt đầu từ ảnh đầu tiên).
	 * @returns {boolean} false nếu danh sách không có ảnh nào.
	 */
	open(startId) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		this.images = this.opts.getItems().filter((item) => item.group === 'image' && !item.icon);
		if (!this.images.length) {
			return false;
		}
		this.index = Math.max(0, this.images.findIndex((item) => item.id === startId));

		this.img = h('img.isha-imm-gallery__img', { alt: '' });
		this.caption = h('p.isha-imm-gallery__caption');
		this.counter = h('p.isha-imm-gallery__counter', { 'aria-live': 'polite' });
		this.strip = h('ul.isha-imm-gallery__strip', { role: 'list' });
		this.images.forEach((item, i) => {
			this.strip.append(
				h('li', null, h('button.isha-imm-gallery__thumb', { type: 'button', 'aria-label': item.title || item.filename, onClick: () => this.show(i) }, h('img', { src: item.thumb, alt: '', loading: 'lazy' })))
			);
		});

		const prev = h('button.isha-imm-gallery__nav.is-prev', { type: 'button', 'aria-label': i18n.prevImage, onClick: () => this.show(this.index - 1) }, h('span', { 'aria-hidden': 'true', text: '‹' }));
		const next = h('button.isha-imm-gallery__nav.is-next', { type: 'button', 'aria-label': i18n.nextImage, onClick: () => this.show(this.index + 1) }, h('span', { 'aria-hidden': 'true', text: '›' }));
		const close = h('button.isha-imm-gallery__close', { type: 'button', 'aria-label': i18n.close, onClick: () => this.dialog.close() }, h('span', { 'aria-hidden': 'true', text: '×' }));

		this.dialog = h('dialog.isha-imm-gallery', { 'aria-label': i18n.slideshow }, [
			h('div.isha-imm-gallery__top', null, [this.counter, close]),
			h('div.isha-imm-gallery__stage', null, [prev, h('figure.isha-imm-gallery__figure', null, [this.img]), next]),
			this.caption,
			this.strip,
		]);
		this.dialog.addEventListener('keydown', (e) => {
			const map = { ArrowLeft: -1, ArrowRight: 1 };
			if (e.key in map) {
				e.preventDefault();
				this.show(this.index + map[e.key]);
			} else if (e.key === 'Home') {
				e.preventDefault();
				this.show(0);
			} else if (e.key === 'End') {
				e.preventDefault();
				this.show(this.images.length - 1);
			}
		});
		this.dialog.addEventListener('close', () => {
			const id = this.images[this.index] ? this.images[this.index].id : 0;
			this.dialog.remove();
			this.dialog = null;
			this.opts.onClose(id);
		});

		document.body.append(this.dialog);
		this.dialog.showModal();
		this.show(this.index);
		close.focus();
		return true;
	}

	/**
	 * Hiện ảnh thứ i (vòng quanh ở hai đầu) và tải trước ảnh kế tiếp.
	 *
	 * @param {number} i Vị trí.
	 */
	show(i) {
		const { fmt, i18n, u } = this.opts;
		const count = this.images.length;
		this.index = ((i % count) + count) % count;
		const item = this.images[this.index];
		this.img.src = item.large || item.thumb;
		this.img.alt = item.title || item.filename;
		const meta = [item.ext ? item.ext.toUpperCase() : '', fmt.dims(item.width, item.height), fmt.bytes(item.size)].filter(Boolean).join(' · ');
		this.caption.textContent = `${item.title || item.filename}${meta ? ' — ' + meta : ''}`;
		this.counter.textContent = u.sprintf(i18n.slideCounter, this.index + 1, count);

		this.strip.querySelectorAll('.isha-imm-gallery__thumb').forEach((btn, n) => {
			btn.classList.toggle('is-current', n === this.index);
			if (n === this.index) {
				btn.setAttribute('aria-current', 'true');
				btn.scrollIntoView({ block: 'nearest', inline: 'center' });
			} else {
				btn.removeAttribute('aria-current');
			}
		});

		const next = this.images[(this.index + 1) % count];
		if (next && next.large) {
			const preload = new Image();
			preload.src = next.large;
		}
	}
}
