/**
 * Tải file lên qua REST wp/v2/media (từng file một, có thanh tiến độ). File mới tự vào chỉ mục nhờ hook add_attachment,
 * và vào thẳng thư mục được chỉ định (tham số isha_imm_folder, xử lý ở ISHA_IMM_Upload::after_rest_insert).
 * Trước khi gửi, opts.precheck(file) (nếu có) kiểm tra trùng: trả null để tải lên bình thường, hoặc
 * { skip: true, label } (dùng file cũ, không tải), hoặc { done: true, label } (đã xử lý xong, vd ghi đè lên file cũ).
 */

export class Uploader {
	/**
	 * @param {HTMLElement} tray Khay hiển thị tiến độ.
	 * @param {Object} opts { u, fmt, i18n, cfg, onDone(count), precheck(file) }.
	 */
	constructor(tray, opts) {
		this.tray = tray;
		this.opts = opts;
		this.queue = [];
		this.running = false;
		this.done = 0;
		this.total = 0;
		this.succeeded = 0;
	}

	/**
	 * Thêm file vào hàng chờ.
	 *
	 * @param {FileList|File[]} files Danh sách file.
	 * @param {number} [folder] ID thư mục đích (0 = Chưa phân loại).
	 */
	add(files, folder = 0) {
		const { h } = this.opts.u;
		const { i18n, cfg, fmt, u } = this.opts;
		if (!this.running && this.done === this.total) {
			this.reset();
		}
		for (const file of Array.from(files)) {
			const bar = h('progress', { max: '100', value: '0' });
			const state = h('span.isha-imm-upload__state');
			const row = h('li.isha-imm-upload__row', null, [h('span.isha-imm-upload__name', { text: file.name }), bar, state]);
			this.list.append(row);
			this.total++;
			if (cfg.maxUpload && file.size > cfg.maxUpload) {
				this.fail(row, state, bar, u.sprintf(i18n.uploadTooBig, fmt.bytes(cfg.maxUpload)));
				continue;
			}
			this.queue.push({ file, row, bar, state, folder });
		}
		this.tray.hidden = false;
		this.updateSummary();
		this.next();
	}

	reset() {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		this.done = 0;
		this.total = 0;
		this.succeeded = 0;
		this.summary = h('p.isha-imm-upload__summary', { role: 'status', 'aria-live': 'polite' });
		this.list = h('ul.isha-imm-upload__list', { role: 'list' });
		this.dismiss = h('button.button-link.isha-imm-upload__dismiss', {
			type: 'button',
			text: i18n.dismiss,
			hidden: true,
			onClick: () => {
				this.tray.hidden = true;
			},
		});
		this.tray.replaceChildren(h('div.isha-imm-upload__head', null, [h('h2', { text: i18n.uploadsTitle }), this.dismiss]), this.summary, this.list);
	}

	next() {
		if (this.running) {
			return;
		}
		const job = this.queue.shift();
		if (!job) {
			this.dismiss.hidden = false;
			if (this.succeeded) {
				this.opts.onDone(this.succeeded);
			}
			return;
		}
		this.running = true;
		this.check(job)
			.then((handled) => (handled ? null : this.send(job)))
			.finally(() => {
				this.running = false;
				this.next();
			});
	}

	/**
	 * Kiểm tra trùng trước khi gửi. Trả true nếu file đã được xử lý (không cần tải lên).
	 *
	 * @param {Object} job Việc.
	 * @returns {Promise<boolean>}
	 */
	async check(job) {
		if (!this.opts.precheck) {
			return false;
		}
		job.state.textContent = this.opts.i18n.uploadChecking;
		let decision = null;
		try {
			decision = await this.opts.precheck(job.file, job.folder);
		} catch (err) {
			decision = null;
		}
		job.state.textContent = '';
		if (!decision) {
			return false;
		}
		job.bar.hidden = true;
		job.state.textContent = decision.label || '';
		job.row.classList.add(decision.skip ? 'is-skipped' : 'is-done');
		if (decision.done) {
			this.succeeded++;
		}
		this.done++;
		this.updateSummary();
		return true;
	}

	/**
	 * Gửi một file. Dùng XMLHttpRequest vì fetch chưa báo được tiến độ upload.
	 *
	 * @param {Object} job { file, row, bar, state }.
	 * @returns {Promise<void>}
	 */
	send(job) {
		const { cfg, i18n } = this.opts;
		return new Promise((resolve) => {
			const xhr = new XMLHttpRequest();
			const data = new FormData();
			data.append('file', job.file, job.file.name);
			if (job.folder) {
				data.append('isha_imm_folder', String(job.folder));
			}

			xhr.open('POST', cfg.mediaRest);
			xhr.setRequestHeader('X-WP-Nonce', cfg.nonce);
			xhr.upload.addEventListener('progress', (e) => {
				if (e.lengthComputable) {
					job.bar.value = Math.round((e.loaded / e.total) * 100);
				}
			});
			xhr.addEventListener('load', () => {
				if (xhr.status >= 200 && xhr.status < 300) {
					job.bar.value = 100;
					job.state.textContent = i18n.uploadDone;
					job.row.classList.add('is-done');
					this.succeeded++;
					this.done++;
					this.updateSummary();
				} else {
					let message = i18n.uploadError;
					try {
						const body = JSON.parse(xhr.responseText);
						if (body && body.message) {
							message = body.message;
						}
					} catch (e) {
						// Giữ thông báo mặc định.
					}
					this.fail(job.row, job.state, job.bar, message);
				}
				resolve();
			});
			xhr.addEventListener('error', () => {
				this.fail(job.row, job.state, job.bar, i18n.uploadError);
				resolve();
			});
			xhr.send(data);
		});
	}

	fail(row, state, bar, message) {
		row.classList.add('is-error');
		bar.hidden = true;
		state.textContent = `${this.opts.i18n.uploadFailed}: ${message}`;
		this.done++;
		this.updateSummary();
	}

	updateSummary() {
		if (this.summary) {
			this.summary.textContent = this.opts.u.sprintf(this.opts.i18n.uploadSummary, this.succeeded, this.total);
		}
	}
}
