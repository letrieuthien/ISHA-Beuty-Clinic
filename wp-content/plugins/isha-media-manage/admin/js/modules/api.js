/**
 * Gọi REST API isha-imm/v1 (và wp/v2/media khi upload) với nonce wp_rest.
 */

/**
 * Tạo client.
 *
 * @param {Object} cfg Cấu hình từ server (rest, nonce).
 */
export function createApi(cfg) {
	/**
	 * Một request JSON. Lỗi HTTP ném Error có `status`, `code` và message từ server (nếu có).
	 *
	 * @param {string} path Đường dẫn sau namespace, vd "items".
	 * @param {Object} [opts] method, params, body, signal.
	 * @returns {Promise<any>}
	 */
	async function request(path, opts = {}) {
		const { method = 'GET', params, body, signal } = opts;
		const url = new URL(cfg.rest + path, window.location.href);
		if (params) {
			for (const [key, value] of Object.entries(params)) {
				if (value !== '' && value !== null && value !== undefined) {
					url.searchParams.set(key, String(value));
				}
			}
		}

		const headers = { 'X-WP-Nonce': cfg.nonce, Accept: 'application/json' };
		if (body !== undefined) {
			headers['Content-Type'] = 'application/json';
		}

		const res = await fetch(url.toString(), {
			method,
			headers,
			body: body !== undefined ? JSON.stringify(body) : undefined,
			signal,
			credentials: 'same-origin',
		});

		let data = null;
		try {
			data = await res.json();
		} catch (e) {
			data = null;
		}

		if (!res.ok) {
			const err = new Error((data && data.message) || res.statusText || 'Request failed');
			err.status = res.status;
			err.code = data && data.code;
			throw err;
		}
		return data;
	}

	/**
	 * Gửi một file (multipart) tới route của plugin.
	 *
	 * @param {string} path Đường dẫn.
	 * @param {File} file File.
	 * @returns {Promise<any>}
	 */
	async function upload(path, file) {
		const form = new FormData();
		form.append('file', file, file.name);
		const res = await fetch(new URL(cfg.rest + path, window.location.href).toString(), {
			method: 'POST',
			headers: { 'X-WP-Nonce': cfg.nonce, Accept: 'application/json' },
			body: form,
			credentials: 'same-origin',
		});
		let data = null;
		try {
			data = await res.json();
		} catch (e) {
			data = null;
		}
		if (!res.ok) {
			const err = new Error((data && data.message) || res.statusText || 'Request failed');
			err.status = res.status;
			err.code = data && data.code;
			throw err;
		}
		return data;
	}

	return {
		request,
		items: (params, signal) => request('items', { params, signal }),
		facets: (params, signal) => request('facets', { params, signal }),
		item: (id, signal) => request(`items/${id}`, { signal }),
		save: (id, body) => request(`items/${id}`, { method: 'POST', body }),
		status: () => request('status'),
		tick: () => request('jobs/tick', { method: 'POST', body: {} }),

		folders: () => request('folders'),
		createFolder: (name, parent) => request('folders', { method: 'POST', body: { name, parent: parent || 0 } }),
		renameFolder: (id, name) => request(`folders/${id}`, { method: 'POST', body: { name } }),
		moveFolder: (id, parent, before) => request(`folders/${id}/move`, { method: 'POST', body: { parent: parent || 0, before: before || 0 } }),
		deleteFolder: (id) => request(`folders/${id}/delete`, { method: 'POST', body: {} }),
		moveItems: (ids, folder) => request('items/move', { method: 'POST', body: { ids, folder: folder || 0 } }),

		folderKeep: (id, keep) => request(`folders/${id}/keep`, { method: 'POST', body: { keep } }),
		usageGroups: () => request('usage/groups'),
		usagePosts: (type) => request('usage/posts', { params: { type } }),
		usageScan: () => request('usage/scan', { method: 'POST', body: {} }),
		trash: (ids) => request('items/trash', { method: 'POST', body: { ids } }),
		restore: (ids) => request('items/restore', { method: 'POST', body: { ids } }),
		purge: (ids) => request('items/purge', { method: 'POST', body: { ids } }),
		keep: (id, keep) => request(`items/${id}/keep`, { method: 'POST', body: { keep } }),

		filters: () => request('filters'),
		createFilter: (body) => request('filters', { method: 'POST', body }),
		updateFilter: (id, body) => request(`filters/${id}`, { method: 'POST', body }),
		deleteFilter: (id) => request(`filters/${id}/delete`, { method: 'POST', body: {} }),
		pinFilter: (id, pin) => request('filters/pin', { method: 'POST', body: { id: String(id), pin } }),
		refreshAltEn: () => request('alt-en/refresh', { method: 'POST', body: {} }),
		suggest: (q) => request('search/suggest', { params: { q } }),
		history: () => request('search/history'),
		addHistory: (q) => request('search/history', { method: 'POST', body: { q } }),
		deleteHistory: (q) => request('search/history/delete', { method: 'POST', body: { q } }),

		renameItems: (body) => request('items/rename', { method: 'POST', body }),
		replaceFile: (id, file) => upload(`items/${id}/replace`, file),
		restoreVersion: (id, version) => request(`items/${id}/versions/${version}/restore`, { method: 'POST', body: {} }),
		pairLang: (id, variant) => request(`items/${id}/lang`, { method: 'POST', body: { variant } }),
		unpairLang: (id) => request(`items/${id}/lang/delete`, { method: 'POST', body: {} }),
		langStats: () => request('lang/stats'),
		exportZip: (body) => request('export', { method: 'POST', body }),
		exportStatus: (token) => request(`export/${token}`),

		dupes: (page) => request('dupes', { params: { page } }),
		dupeCheck: (files) => request('dupes/check', { method: 'POST', body: { files } }),
		dupeIgnore: (ids) => request('dupes/ignore', { method: 'POST', body: { ids } }),
		dupeMerge: (keep, remove) => request('dupes/merge', { method: 'POST', body: { keep, remove } }),
		dupeUndo: (id) => request(`dupes/undo/${id}`, { method: 'POST', body: {} }),
	};
}

/**
 * Lỗi do request bị huỷ (đổi bộ lọc khi request cũ chưa xong) thì bỏ qua.
 *
 * @param {Error} err Lỗi.
 * @returns {boolean}
 */
export function isAbort(err) {
	return err && err.name === 'AbortError';
}
