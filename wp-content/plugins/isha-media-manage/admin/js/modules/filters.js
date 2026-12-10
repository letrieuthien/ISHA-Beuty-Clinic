/**
 * Bộ lọc nâng cao: panel lọc nhanh 4 nhóm + query builder (AND/OR, Loại trừ, nhóm lồng nhau), mô tả cây thành chữ cho
 * hàng chip đang áp dụng.
 *
 * Cây giống hệt phía server (ISHA_IMM_Filter_Tree):
 *   nhóm      { op: 'and' | 'or', not: bool, items: [...] }
 *   điều kiện { field, cmp, value }
 * Danh sách trường, toán tử và lựa chọn lấy từ cấu hình server (cfg.filterSchema) nên hai phía luôn khớp.
 * Panel sửa một bản nháp; chỉ khi bấm "Áp dụng" (hoặc bấm một nút lọc nhanh) cây mới được gửi đi.
 */

const KB = 1024;
const MB = 1024 * 1024;

/**
 * Bản sao sâu của một cây.
 *
 * @param {Object|null} tree Cây.
 * @returns {Object|null}
 */
export function cloneTree(tree) {
	return tree ? JSON.parse(JSON.stringify(tree)) : null;
}

/**
 * Nhóm gốc rỗng.
 *
 * @returns {Object}
 */
export function emptyTree() {
	return { op: 'and', not: false, items: [] };
}

/**
 * Số điều kiện trong cây.
 *
 * @param {Object|null} node Nút.
 * @returns {number}
 */
export function countConditions(node) {
	if (!node) {
		return 0;
	}
	if (node.items) {
		return node.items.reduce((sum, child) => sum + countConditions(child), 0);
	}
	return 1;
}

/**
 * Hai nút giống nhau.
 *
 * @param {Object} a Nút.
 * @param {Object} b Nút.
 * @returns {boolean}
 */
export function sameNode(a, b) {
	return JSON.stringify(a) === JSON.stringify(b);
}

/**
 * Cây gọn để gửi lên server / ghi lên URL: bỏ nhóm rỗng, trả null nếu không còn điều kiện.
 *
 * @param {Object|null} node Nút.
 * @returns {Object|null}
 */
export function pruneTree(node) {
	if (!node) {
		return null;
	}
	if (!node.items) {
		return node;
	}
	const items = node.items.map(pruneTree).filter(Boolean);
	if (!items.length) {
		return null;
	}
	return { op: node.op === 'or' ? 'or' : 'and', not: !!node.not, items };
}

/**
 * Mã hoá cây cho tham số URL (base64url của JSON).
 *
 * @param {Object} tree Cây.
 * @returns {string}
 */
export function encodeTree(tree) {
	const bytes = new TextEncoder().encode(JSON.stringify(tree));
	let bin = '';
	for (const b of bytes) {
		bin += String.fromCharCode(b);
	}
	return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/**
 * Giải mã tham số URL thành cây (null nếu hỏng).
 *
 * @param {string} text Chuỗi.
 * @returns {Object|null}
 */
export function decodeTree(text) {
	try {
		const bin = atob(String(text).replace(/-/g, '+').replace(/_/g, '/'));
		const bytes = Uint8Array.from(bin, (c) => c.charCodeAt(0));
		const tree = JSON.parse(new TextDecoder().decode(bytes));
		return tree && Array.isArray(tree.items) ? tree : null;
	} catch (e) {
		return null;
	}
}

export class FilterPanel {
	/**
	 * @param {HTMLElement} root Phần tử chứa panel.
	 * @param {Object} opts { u, fmt, i18n, schema, onApply(tree), onSave(tree), onUpdate(tree), onClose() }.
	 */
	constructor(root, opts) {
		this.root = root;
		this.opts = opts;
		this.schema = opts.schema;
		this.fields = this.schema.fields;
		this.draft = emptyTree();
		this.applied = null;
		this.editable = null; // Bộ lọc đã lưu đang mở mà người dùng sửa được ({ id, name }).
		this.units = new WeakMap(); // Đơn vị đang chọn (KB/MB) của từng điều kiện dung lượng.
		this.error = null;
		this.idSeq = 0;
	}

	/* --- Mô tả bằng chữ ---------------------------------------------------------------- */

	/**
	 * Nhãn của một lựa chọn enum.
	 *
	 * @param {Object} def Định nghĩa trường.
	 * @param {string} value Giá trị.
	 * @returns {string}
	 */
	optionLabel(def, value) {
		const found = (def.options || []).find(([key]) => String(key) === String(value));
		return found ? found[1] : String(value);
	}

	/**
	 * Một giá trị theo kiểu trường, dạng đọc được.
	 *
	 * @param {Object} def Trường.
	 * @param {string} cmp Toán tử.
	 * @param {*} value Giá trị.
	 * @returns {string}
	 */
	valueText(def, cmp, value) {
		const { fmt, i18n } = this.opts;
		const one = (v) => {
			if (def.type === 'size') {
				return fmt.bytes(Number(v));
			}
			if (def.type === 'number') {
				return `${fmt.number(Number(v))}${def.unit ? ' ' + def.unit : ''}`;
			}
			if (def.type === 'date') {
				return fmt.day(v);
			}
			return String(v);
		};
		if (cmp === 'between' && Array.isArray(value)) {
			return this.opts.u.sprintf(i18n.fRange, one(value[0]), one(value[1]));
		}
		return one(value);
	}

	/**
	 * Mô tả ngắn của một nút (dùng cho chip và tên gợi ý khi lưu).
	 *
	 * @param {Object} node Nút.
	 * @returns {string}
	 */
	describe(node) {
		const { i18n, u } = this.opts;
		if (node.items) {
			const joiner = node.op === 'or' ? i18n.fOrJoin : i18n.fAndJoin;
			const inner = node.items.map((child) => this.describe(child)).join(joiner);
			const text = node.items.length > 1 ? `(${inner})` : inner;
			return node.not ? u.sprintf(i18n.fExcluded, text) : text;
		}
		const def = this.fields[node.field];
		if (!def) {
			return i18n.fUnknown;
		}
		if (def.type === 'bool') {
			return `${def.label}: ${node.value ? def.yes : def.no}`;
		}
		if (def.type === 'enum') {
			const label = this.optionLabel(def, node.value);
			return node.cmp === 'is_not' ? `${def.label}: ${u.sprintf(i18n.fNot, label)}` : `${def.label}: ${label}`;
		}
		if (def.type === 'list') {
			const list = String(node.value).split(',').join(', ');
			return node.cmp === 'is_not' ? `${def.label}: ${u.sprintf(i18n.fNot, list)}` : `${def.label}: ${list}`;
		}
		if (def.type === 'text') {
			return u.sprintf(node.cmp === 'not_contains' ? i18n.fTextNot : i18n.fText, def.label, node.value);
		}
		if (def.type === 'date' && node.cmp === 'within') {
			return u.sprintf(i18n.fWithinDays, def.label, this.opts.fmt.number(node.value));
		}
		const symbol = this.cmpLabel(node.cmp, def);
		return `${def.label} ${symbol} ${this.valueText(def, node.cmp, node.value)}`;
	}

	/**
	 * Nhãn toán tử.
	 *
	 * @param {string} cmp Toán tử.
	 * @param {Object} def Trường.
	 * @returns {string}
	 */
	cmpLabel(cmp, def) {
		const { i18n } = this.opts;
		const map = {
			is: def && def.type === 'bool' ? i18n.cmpIsBool : i18n.cmpIs,
			is_not: i18n.cmpIsNot,
			gte: '≥',
			lte: '≤',
			gt: '>',
			lt: '<',
			between: i18n.cmpBetween,
			contains: i18n.cmpContains,
			not_contains: i18n.cmpNotContains,
			within: i18n.cmpWithin,
			after: i18n.cmpAfter,
			before: i18n.cmpBefore,
		};
		return map[cmp] || cmp;
	}

	/* --- Lọc nhanh ------------------------------------------------------------------- */

	/**
	 * Các nút lọc nhanh theo nhóm. Mỗi nút là một điều kiện thêm vào gốc (AND); bấm lần nữa để bỏ.
	 *
	 * @returns {Object<string, Array<{label:string,node:Object}>>}
	 */
	quickFilters() {
		const { i18n } = this.opts;
		const has = (field) => !!this.fields[field];
		const q = {
			file: [
				{ label: i18n.qImages, node: { field: 'type', cmp: 'is', value: 'image' } },
				{ label: i18n.qDocuments, node: { field: 'type', cmp: 'is', value: 'document' } },
				{ label: i18n.qSmall, node: { field: 'size', cmp: 'lt', value: 100 * KB } },
				{ label: i18n.qMedium, node: { field: 'size', cmp: 'between', value: [100 * KB, 500 * KB] } },
				{ label: i18n.qLarge, node: { field: 'size', cmp: 'between', value: [500 * KB, 2 * MB] } },
				{ label: i18n.qHuge, node: { field: 'size', cmp: 'gt', value: 2 * MB } },
				{ label: i18n.q7days, node: { field: 'date', cmp: 'within', value: 7 } },
				{ label: i18n.q30days, node: { field: 'date', cmp: 'within', value: 30 } },
			],
			image: [
				{ label: i18n.qLandscape, node: { field: 'orientation', cmp: 'is', value: 'landscape' } },
				{ label: i18n.qPortrait, node: { field: 'orientation', cmp: 'is', value: 'portrait' } },
				{ label: i18n.qSquare, node: { field: 'orientation', cmp: 'is', value: 'square' } },
				{ label: i18n.qFullHd, node: { field: 'resolution', cmp: 'is', value: 'high' } },
				{ label: i18n.qLowRes, node: { field: 'resolution', cmp: 'is', value: 'low' } },
				{ label: i18n.qTransparent, node: { field: 'alpha', cmp: 'is', value: 'transparent' } },
				{ label: '16:9', node: { field: 'ratio', cmp: 'is', value: '16:9' } },
			],
			describe: [
				{ label: i18n.qNoAlt, node: { field: 'has_alt', cmp: 'is', value: false } },
				has('has_alt_en') ? { label: i18n.qNoAltEn, node: { field: 'has_alt_en', cmp: 'is', value: false } } : null,
				{ label: i18n.qNoCaption, node: { field: 'has_caption', cmp: 'is', value: false } },
				{ label: i18n.qUnattached, node: { field: 'attached', cmp: 'is', value: false } },
			],
			usage: [
				{ label: i18n.qUsed, node: { field: 'used', cmp: 'is', value: true } },
				{ label: i18n.qUnused, node: { field: 'used', cmp: 'is', value: false } },
			],
		};
		for (const key of Object.keys(q)) {
			q[key] = q[key].filter((item) => item && this.fields[item.node.field]);
		}
		return q;
	}

	/**
	 * Bật/tắt một điều kiện lọc nhanh trên cây đang áp dụng và áp dụng ngay.
	 *
	 * @param {Object} node Điều kiện.
	 */
	toggleQuick(node) {
		let tree = cloneTree(this.applied) || emptyTree();
		if (tree.op !== 'and' || tree.not) {
			// Gốc đang là OR hoặc Loại trừ: bọc lại để điều kiện mới luôn cộng thêm (AND).
			tree = { op: 'and', not: false, items: [tree] };
		}
		const index = tree.items.findIndex((item) => sameNode(item, node));
		if (index >= 0) {
			tree.items.splice(index, 1);
		} else {
			// Cùng trường kiểu "chọn một" (loại, hướng, dung lượng…): thay điều kiện cũ thay vì cộng dồn ra kết quả rỗng.
			const sameField = tree.items.findIndex((item) => !item.items && item.field === node.field && item.cmp !== 'is_not');
			if (sameField >= 0 && this.fields[node.field].type !== 'text') {
				tree.items.splice(sameField, 1, cloneTree(node));
			} else {
				tree.items.push(cloneTree(node));
			}
		}
		this.opts.onApply(pruneTree(tree));
	}

	/* --- Mở / đóng ---------------------------------------------------------------- */

	/**
	 * Cây đang áp dụng đổi (từ URL, chip, lọc nhanh…): làm mới panel nếu đang mở.
	 *
	 * @param {Object|null} tree Cây.
	 * @param {Object|null} editable Bộ lọc đã lưu đang mở mà người dùng được sửa.
	 */
	setApplied(tree, editable) {
		this.applied = cloneTree(tree);
		this.editable = editable || null;
		this.draft = cloneTree(tree) || emptyTree();
		if (!this.draft.items) {
			this.draft = { op: 'and', not: false, items: [this.draft] };
		}
		this.error = null;
		if (!this.root.hidden) {
			this.render();
		}
	}

	get isOpen() {
		return !this.root.hidden;
	}

	open(focusAdd) {
		this.draft = cloneTree(this.applied) || emptyTree();
		this.error = null;
		this.root.hidden = false;
		this.render();
		if (focusAdd && !this.draft.items.length) {
			this.addCondition(this.draft);
		}
		const first = this.root.querySelector('.isha-imm-qb select, .isha-imm-filter__quick button');
		if (first) {
			first.focus();
		}
	}

	close() {
		this.root.hidden = true;
		this.root.replaceChildren();
		this.opts.onClose();
	}

	/**
	 * Báo lỗi từ server (vd giá trị không hợp lệ).
	 *
	 * @param {string} message Thông báo.
	 */
	showError(message) {
		this.error = message;
		if (this.isOpen) {
			this.render();
		}
	}

	/* --- Vẽ panel -------------------------------------------------------------------- */

	render() {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		const groups = this.schema.groups;
		const quick = this.quickFilters();

		const quickEl = h('div.isha-imm-filter__quick');
		for (const [key, label] of Object.entries(groups)) {
			const items = quick[key] || [];
			if (!items.length) {
				continue;
			}
			const list = h('div.isha-imm-filter__chips', { role: 'group', 'aria-labelledby': `isha-imm-fq-${key}` });
			for (const item of items) {
				const pressed = !!(this.applied && this.applied.op === 'and' && !this.applied.not && this.applied.items.some((n) => sameNode(n, item.node)));
				list.append(h('button.isha-imm-seg__btn', { type: 'button', 'aria-pressed': pressed ? 'true' : 'false', text: item.label, onClick: () => this.toggleQuick(item.node) }));
			}
			quickEl.append(h('div.isha-imm-filter__group', null, [h('h4.isha-imm-filter__label', { id: `isha-imm-fq-${key}`, text: label }), list]));
		}

		const builder = h('div.isha-imm-qb');
		builder.append(this.groupEl(this.draft, 1, null));

		const error = h('p.isha-imm-filter__error', { role: 'alert', text: this.error || '' });
		const count = countConditions(pruneTree(this.draft));
		const actions = h('div.isha-imm-filter__actions', null, [
			h('button.button-link', { type: 'button', text: i18n.fClearAll, onClick: () => this.clearAll() }),
			h('span.isha-imm-filter__spacer'),
			this.editable ? h('button.button', { type: 'button', text: this.opts.u.sprintf(i18n.fUpdateSaved, this.editable.name), disabled: !count, onClick: () => this.submit('update') }) : null,
			h('button.button', { type: 'button', text: i18n.fSave, disabled: !count, onClick: () => this.submit('save') }),
			h('button.button.button-primary', { type: 'button', text: i18n.fApply, onClick: () => this.submit('apply') }),
		]);

		this.root.replaceChildren(
			h('div.isha-imm-filter__head', null, [
				h('h3.isha-imm-filter__title', { id: 'isha-imm-filter-title', text: i18n.fTitle }),
				h('button.isha-imm-filter__close', { type: 'button', 'aria-label': i18n.close, title: i18n.close, onClick: () => this.close() }, h('span', { 'aria-hidden': 'true', text: '×' })),
			]),
			h('h4.isha-imm-filter__section', { text: i18n.fQuick }),
			quickEl,
			h('h4.isha-imm-filter__section', { text: i18n.fBuilder }),
			h('p.isha-imm-filter__help', { text: i18n.fBuilderHelp }),
			builder,
			error,
			actions
		);
	}

	/**
	 * Một nhóm của query builder.
	 *
	 * @param {Object} node Nhóm.
	 * @param {number} depth Độ sâu (gốc = 1).
	 * @param {Object|null} parent Nhóm cha.
	 * @returns {HTMLElement}
	 */
	groupEl(node, depth, parent) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		const id = `isha-imm-qb-${++this.idSeq}`;

		const opBtn = (op, label) =>
			h('button.isha-imm-seg__btn', {
				type: 'button',
				'aria-pressed': node.op === op ? 'true' : 'false',
				text: label,
				onClick: () => {
					node.op = op;
					this.render();
				},
			});
		const notBox = h('input', { type: 'checkbox', id: `${id}-not`, checked: !!node.not });
		notBox.addEventListener('change', () => {
			node.not = notBox.checked;
			this.render();
		});

		const head = h('div.isha-imm-qb__head', null, [
			h('div.isha-imm-seg', { role: 'group', 'aria-label': i18n.fMatch }, [opBtn('and', i18n.fMatchAll), opBtn('or', i18n.fMatchAny)]),
			h('label.isha-imm-qb__not', { for: `${id}-not` }, [notBox, h('span', { text: depth === 1 ? i18n.fExcludeAll : i18n.fExcludeGroup })]),
			parent
				? h('button.isha-imm-qb__remove', {
					type: 'button',
					'aria-label': i18n.fRemoveGroup,
					title: i18n.fRemoveGroup,
					onClick: () => {
						parent.items.splice(parent.items.indexOf(node), 1);
						this.render();
					},
				}, h('span', { 'aria-hidden': 'true', text: '×' }))
				: null,
		]);

		const list = h('ul.isha-imm-qb__list', { role: 'list' });
		for (const child of node.items) {
			list.append(h('li.isha-imm-qb__item', null, child.items ? this.groupEl(child, depth + 1, node) : this.rowEl(child, node)));
		}
		if (!node.items.length) {
			list.append(h('li.isha-imm-qb__empty', { text: i18n.fNoConditions }));
		}

		const total = countConditions(this.draft);
		const full = total >= this.schema.maxConditions;
		const tools = h('div.isha-imm-qb__tools', null, [
			h('button.button-link', { type: 'button', text: i18n.fAddCondition, disabled: full, onClick: () => this.addCondition(node) }),
			depth < this.schema.maxDepth
				? h('button.button-link', {
					type: 'button',
					text: i18n.fAddGroup,
					disabled: full,
					onClick: () => {
						const group = { op: 'or', not: false, items: [] };
						node.items.push(group);
						this.addCondition(group, true);
					},
				})
				: null,
		]);

		return h(`div.isha-imm-qb__group.is-depth-${Math.min(depth, 4)}`, { role: 'group', 'aria-label': depth === 1 ? i18n.fBuilder : i18n.fGroup }, [head, list, tools]);
	}

	/**
	 * Thêm một điều kiện mặc định vào nhóm.
	 *
	 * @param {Object} group Nhóm.
	 * @param {boolean} [silent] Không vẽ lại (gọi tiếp sẽ vẽ).
	 */
	addCondition(group, silent) {
		group.items.push(this.defaultLeaf(Object.keys(this.fields)[0]));
		this.render();
		if (!silent) {
			const rows = this.root.querySelectorAll('.isha-imm-qb__row');
			const last = rows[rows.length - 1];
			const select = last && last.querySelector('select');
			if (select) {
				select.focus();
			}
		}
	}

	/**
	 * Điều kiện mặc định cho một trường.
	 *
	 * @param {string} field Trường.
	 * @returns {Object}
	 */
	defaultLeaf(field) {
		const def = this.fields[field];
		const cmp = def.cmps[0];
		return { field, cmp, value: this.defaultValue(def, cmp) };
	}

	/**
	 * Giá trị mặc định theo kiểu trường và toán tử.
	 *
	 * @param {Object} def Trường.
	 * @param {string} cmp Toán tử.
	 * @returns {*}
	 */
	defaultValue(def, cmp) {
		const today = new Date().toISOString().slice(0, 10);
		switch (def.type) {
			case 'enum':
				return def.options.length ? String(def.options[0][0]) : '';
			case 'bool':
				return false;
			case 'size':
				return cmp === 'between' ? [100 * KB, 500 * KB] : 500 * KB;
			case 'number':
				return cmp === 'between' ? [800, 1920] : 1920;
			case 'date':
				if (cmp === 'within') {
					return 30;
				}
				return cmp === 'between' ? [today, today] : today;
			default:
				return '';
		}
	}

	/**
	 * Một dòng điều kiện: [Trường] [Toán tử] [Giá trị] [×].
	 *
	 * @param {Object} leaf Điều kiện.
	 * @param {Object} parent Nhóm chứa.
	 * @returns {HTMLElement}
	 */
	rowEl(leaf, parent) {
		const { h } = this.opts.u;
		const { i18n } = this.opts;
		const id = `isha-imm-qb-${++this.idSeq}`;
		const def = this.fields[leaf.field];

		const fieldSelect = h('select.isha-imm-qb__field', { id: `${id}-field`, 'aria-label': i18n.fField });
		for (const [groupKey, groupLabel] of Object.entries(this.schema.groups)) {
			const optgroup = h('optgroup', { label: groupLabel });
			for (const [key, f] of Object.entries(this.fields)) {
				if (f.group === groupKey) {
					optgroup.append(h('option', { value: key, text: f.label, selected: key === leaf.field }));
				}
			}
			if (optgroup.children.length) {
				fieldSelect.append(optgroup);
			}
		}
		fieldSelect.addEventListener('change', () => {
			const next = this.defaultLeaf(fieldSelect.value);
			Object.assign(leaf, next);
			this.render();
			this.refocus(`${id}-field`, fieldSelect.value, 'field');
		});

		const cmpSelect = h('select.isha-imm-qb__cmp', { 'aria-label': i18n.fCmp });
		for (const cmp of def.cmps) {
			cmpSelect.append(h('option', { value: cmp, text: this.cmpLabel(cmp, def), selected: cmp === leaf.cmp }));
		}
		cmpSelect.hidden = def.cmps.length < 2;
		cmpSelect.addEventListener('change', () => {
			const was = leaf.cmp;
			leaf.cmp = cmpSelect.value;
			if ((was === 'between') !== (leaf.cmp === 'between') || def.type === 'date') {
				leaf.value = this.defaultValue(def, leaf.cmp);
			}
			this.render();
			this.refocus(null, leaf.field, 'cmp', leaf);
		});

		const remove = h('button.isha-imm-qb__remove', {
			type: 'button',
			'aria-label': i18n.fRemoveCondition,
			title: i18n.fRemoveCondition,
			onClick: () => {
				parent.items.splice(parent.items.indexOf(leaf), 1);
				this.render();
			},
		}, h('span', { 'aria-hidden': 'true', text: '×' }));

		const row = h('div.isha-imm-qb__row', null, [fieldSelect, cmpSelect, this.valueEl(leaf, def), remove]);
		row.leaf = leaf;
		return row;
	}

	/**
	 * Đưa focus về ô vừa đổi sau khi vẽ lại.
	 *
	 * @param {string|null} id ID không dùng (giữ chữ ký đơn giản).
	 * @param {string} field Trường.
	 * @param {string} part field | cmp.
	 * @param {Object} [leaf] Điều kiện.
	 */
	refocus(id, field, part, leaf) {
		const rows = Array.from(this.root.querySelectorAll('.isha-imm-qb__row'));
		const row = rows.find((r) => (leaf ? r.leaf === leaf : r.leaf && r.leaf.field === field)) || rows[rows.length - 1];
		const target = row && row.querySelector(part === 'cmp' ? '.isha-imm-qb__cmp' : '.isha-imm-qb__field');
		if (target) {
			target.focus();
		}
	}

	/**
	 * Ô nhập giá trị theo kiểu trường.
	 *
	 * @param {Object} leaf Điều kiện.
	 * @param {Object} def Trường.
	 * @returns {HTMLElement}
	 */
	valueEl(leaf, def) {
		const { h, sprintf } = this.opts.u;
		const { i18n } = this.opts;
		const wrap = h('div.isha-imm-qb__value');

		if (def.type === 'enum' || def.type === 'bool') {
			const select = h('select', { 'aria-label': i18n.fValue });
			const options = def.type === 'bool' ? [['1', def.yes], ['0', def.no]] : def.options;
			const current = def.type === 'bool' ? (leaf.value ? '1' : '0') : String(leaf.value);
			for (const [key, label] of options) {
				select.append(h('option', { value: String(key), text: label, selected: String(key) === current }));
			}
			select.addEventListener('change', () => {
				leaf.value = def.type === 'bool' ? select.value === '1' : select.value;
			});
			wrap.append(select);
			return wrap;
		}

		if (def.type === 'text' || def.type === 'list') {
			const input = h('input', { type: 'text', 'aria-label': i18n.fValue, maxlength: '100', placeholder: def.hint || '', value: String(leaf.value || '') });
			input.addEventListener('input', () => {
				leaf.value = input.value;
			});
			wrap.append(input);
			return wrap;
		}

		if (def.type === 'date') {
			if (leaf.cmp === 'within') {
				const select = h('select', { 'aria-label': i18n.fValue });
				for (const days of [7, 30, 90, 180, 365]) {
					select.append(h('option', { value: String(days), text: sprintf(i18n.fDays, days), selected: Number(leaf.value) === days }));
				}
				select.addEventListener('change', () => {
					leaf.value = Number(select.value);
				});
				wrap.append(select);
				return wrap;
			}
			const dateInput = (index) => {
				const value = Array.isArray(leaf.value) ? leaf.value[index] : leaf.value;
				const input = h('input', { type: 'date', 'aria-label': index ? i18n.fTo : i18n.fValue, value: String(value || '') });
				input.addEventListener('change', () => {
					if (Array.isArray(leaf.value)) {
						leaf.value[index] = input.value;
					} else {
						leaf.value = input.value;
					}
				});
				return input;
			};
			wrap.append(dateInput(0));
			if (leaf.cmp === 'between') {
				wrap.append(h('span.isha-imm-qb__and', { text: i18n.fAnd }), dateInput(1));
			}
			return wrap;
		}

		// Số (px) và dung lượng (KB/MB).
		const isSize = def.type === 'size';
		const values = Array.isArray(leaf.value) ? leaf.value : [leaf.value];
		let unit = this.units.get(leaf);
		if (!unit) {
			unit = isSize && values.every((v) => Number(v) >= MB && Number(v) % (MB / 10) === 0) ? MB : KB;
			this.units.set(leaf, unit);
		}
		const scale = isSize ? unit : 1;
		const numInput = (index) => {
			const shown = Number(values[index] || 0) / scale;
			const input = h('input.isha-imm-qb__num', { type: 'number', min: '0', step: isSize ? 'any' : '1', inputmode: 'decimal', 'aria-label': index ? i18n.fTo : i18n.fValue, value: String(Math.round(shown * 100) / 100) });
			input.addEventListener('input', () => {
				const n = Math.max(0, Math.round(Number(input.value || 0) * (isSize ? this.units.get(leaf) : 1)));
				if (Array.isArray(leaf.value)) {
					leaf.value[index] = n;
				} else {
					leaf.value = n;
				}
			});
			return input;
		};
		wrap.append(numInput(0));
		if (leaf.cmp === 'between') {
			wrap.append(h('span.isha-imm-qb__and', { text: i18n.fAnd }), numInput(1));
		}
		if (isSize) {
			const unitSelect = h('select.isha-imm-qb__unit', { 'aria-label': i18n.fUnit }, [
				h('option', { value: String(KB), text: 'KB', selected: unit === KB }),
				h('option', { value: String(MB), text: 'MB', selected: unit === MB }),
			]);
			unitSelect.addEventListener('change', () => {
				const next = Number(unitSelect.value);
				const prev = this.units.get(leaf);
				this.units.set(leaf, next);
				// Giữ con số đang thấy, đổi đơn vị.
				const convert = (v) => Math.round((Number(v) / prev) * next);
				leaf.value = Array.isArray(leaf.value) ? leaf.value.map(convert) : convert(leaf.value);
			});
			wrap.append(unitSelect);
		} else if (def.unit) {
			wrap.append(h('span.isha-imm-qb__unit-text', { text: def.unit }));
		}
		return wrap;
	}

	/* --- Hành động ---------------------------------------------------------------- */

	clearAll() {
		this.draft = emptyTree();
		this.error = null;
		this.render();
	}

	/**
	 * Áp dụng / lưu / cập nhật bản nháp.
	 *
	 * @param {string} mode apply | save | update.
	 */
	submit(mode) {
		const tree = pruneTree(this.draft);
		const problem = this.validate(tree);
		if (problem) {
			this.showError(problem);
			return;
		}
		this.error = null;
		if (mode === 'save') {
			this.opts.onSave(tree);
		} else if (mode === 'update') {
			this.opts.onUpdate(tree);
		} else {
			this.opts.onApply(tree);
		}
	}

	/**
	 * Kiểm tra nhanh phía trình duyệt (server kiểm tra lại đầy đủ).
	 *
	 * @param {Object|null} node Nút.
	 * @returns {string} Thông báo lỗi hoặc ''.
	 */
	validate(node) {
		const { i18n, u } = this.opts;
		if (!node) {
			return '';
		}
		if (node.items) {
			for (const child of node.items) {
				const problem = this.validate(child);
				if (problem) {
					return problem;
				}
			}
			return '';
		}
		const def = this.fields[node.field];
		const values = Array.isArray(node.value) ? node.value : [node.value];
		const blank = values.some((v) => v === '' || v === null || v === undefined || (typeof v === 'number' && Number.isNaN(v)));
		if (blank && def.type !== 'bool') {
			return u.sprintf(i18n.fNeedValue, def.label);
		}
		return '';
	}
}
