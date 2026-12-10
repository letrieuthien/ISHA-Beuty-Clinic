/**
 * Tiện ích dùng chung của màn hình ISHA Media: dựng DOM, định dạng số/ngày, chèn tham số vào chuỗi dịch.
 *
 * Các module con KHÔNG import lẫn nhau: app.js nạp từng module (kèm ?ver=) rồi truyền tiện ích vào, để mỗi module chỉ
 * có một bản trong trình duyệt và luôn đúng phiên bản sau khi cập nhật.
 */

/**
 * Tạo phần tử DOM.
 *
 * @param {string} tag Tên thẻ, có thể kèm class: "div.a.b".
 * @param {Object} [attrs] Thuộc tính. `text` = textContent, `on<Sự kiện>` = listener, `dataset`, giá trị false/null bị bỏ.
 * @param {Array|Node|string} [children] Con.
 * @returns {HTMLElement}
 */
export function h(tag, attrs, children) {
	const [name, ...classes] = tag.split('.');
	const el = document.createElement(name || 'div');
	if (classes.length) {
		el.className = classes.join(' ');
	}
	if (attrs) {
		for (const [key, value] of Object.entries(attrs)) {
			if (value === false || value === null || value === undefined) {
				continue;
			}
			if (key === 'text') {
				el.textContent = value;
			} else if (key === 'class') {
				el.className = (el.className ? el.className + ' ' : '') + value;
			} else if (key === 'dataset') {
				Object.assign(el.dataset, value);
			} else if (key.startsWith('on') && typeof value === 'function') {
				el.addEventListener(key.slice(2).toLowerCase(), value);
			} else if (value === true) {
				el.setAttribute(key, '');
			} else {
				el.setAttribute(key, String(value));
			}
		}
	}
	append(el, children);
	return el;
}

/**
 * Thêm con vào phần tử (bỏ qua null/false).
 *
 * @param {HTMLElement} el Cha.
 * @param {Array|Node|string} children Con.
 */
export function append(el, children) {
	if (children === undefined || children === null || children === false) {
		return;
	}
	for (const child of Array.isArray(children) ? children : [children]) {
		if (child === null || child === undefined || child === false) {
			continue;
		}
		el.append(child instanceof Node ? child : document.createTextNode(String(child)));
	}
}

/**
 * Chèn tham số kiểu sprintf của WordPress: %s, %d, %1$s, %2$s… và %% thành %.
 *
 * @param {string} str Chuỗi mẫu.
 * @param {...*} args Tham số.
 * @returns {string}
 */
export function sprintf(str, ...args) {
	let i = 0;
	return String(str).replace(/%(?:(\d+)\$)?([sd%])/g, (match, pos, type) => {
		if (type === '%') {
			return '%';
		}
		const value = pos ? args[Number(pos) - 1] : args[i++];
		return value === undefined ? '' : String(value);
	});
}

/**
 * Bộ định dạng theo ngôn ngữ của người dùng.
 *
 * @param {string} locale Mã ngôn ngữ (vd "vi").
 */
export function formatters(locale) {
	let numberFmt;
	let decimalFmt;
	let dateFmt;
	try {
		numberFmt = new Intl.NumberFormat(locale);
		decimalFmt = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 });
		dateFmt = new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', year: 'numeric' });
	} catch (e) {
		numberFmt = new Intl.NumberFormat();
		decimalFmt = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 });
		dateFmt = new Intl.DateTimeFormat();
	}

	return {
		number: (n) => numberFmt.format(n || 0),

		bytes(n) {
			if (n === null || n === undefined) {
				return '';
			}
			const units = ['B', 'KB', 'MB', 'GB'];
			let value = n;
			let unit = 0;
			while (value >= 1024 && unit < units.length - 1) {
				value /= 1024;
				unit++;
			}
			return (unit === 0 ? numberFmt.format(value) : decimalFmt.format(value)) + ' ' + units[unit];
		},

		date(iso) {
			if (!iso) {
				return '';
			}
			const d = new Date(iso);
			return isNaN(d.getTime()) ? '' : dateFmt.format(d);
		},

		// Ngày "YYYY-MM-DD" (không có giờ): dựng theo giờ địa phương để không lệch một ngày.
		day(ymd) {
			const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
			return m ? dateFmt.format(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))) : String(ymd || '');
		},

		dims: (w, h) => (w && h ? `${w}×${h}` : ''),
	};
}

/**
 * Trì hoãn gọi hàm cho tới khi ngừng gọi `wait` ms.
 *
 * @param {Function} fn Hàm.
 * @param {number} wait Mili giây.
 * @returns {Function}
 */
export function debounce(fn, wait) {
	let timer = 0;
	const wrapped = (...args) => {
		clearTimeout(timer);
		timer = setTimeout(() => fn(...args), wait);
	};
	wrapped.cancel = () => clearTimeout(timer);
	return wrapped;
}

/**
 * Người dùng có muốn giảm chuyển động không.
 *
 * @returns {boolean}
 */
export function reducedMotion() {
	return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Bỏ dấu tiếng Việt và về chữ thường, để so khớp "Dịch vụ" với "dich vu".
 *
 * @param {string} str Chuỗi.
 * @returns {string}
 */
export function fold(str) {
	return String(str || '')
		.normalize('NFD')
		.replace(/[\u0300-\u036f]/g, '')
		.replace(/đ/g, 'd')
		.replace(/Đ/g, 'D')
		.toLowerCase()
		.trim();
}
