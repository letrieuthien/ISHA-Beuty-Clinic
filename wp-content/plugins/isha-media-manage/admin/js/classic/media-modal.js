/**
 * ISHA Media Manage: tích hợp hộp chọn media của WordPress (wp.media: ảnh đại diện, block ảnh, field ACF, khung chọn
 * ảnh của isha-core…).
 *
 * 1. Tab "ISHA Media": nhúng nguyên giao diện ISHA Media (cột thư mục, Theo nội dung, bộ lọc đã lưu, tìm không dấu,
 *    chi tiết file) vào hộp chọn, mở mặc định ở lần mở đầu tiên của mỗi hộp chọn. File chọn ở tab này được đưa vào
 *    chính phần chọn (selection) của WordPress, nên nút "Chọn"/"Chèn" và mọi nơi gọi hộp chọn (Gutenberg, ACF…) chạy
 *    như với tab gốc. Tab "Thư viện media" gốc giữ nguyên làm đường dự phòng.
 * 2. Tab gốc "Thư viện media": thêm ô lọc "Thư mục" cạnh ô lọc theo ngày.
 *
 * Script cổ điển (không phải ES module) vì phải mở rộng các view Backbone của wp.media trước khi hộp chọn được dựng;
 * giao diện ISHA Media (ES module) chỉ được nạp khi tab được mở. Thư mục chọn ở tab gốc lọc ở máy chủ
 * (ISHA_IMM_Media_Modal::query_args).
 */
(function () {
	'use strict';

	var cfg = window.ishaImmModal;
	if (!cfg || !window.wp || !wp.media || !wp.media.view || !wp.media.view.AttachmentFilters || !wp.media.view.AttachmentsBrowser) {
		return;
	}

	/* --- Ô lọc thư mục trong tab gốc ------------------------------------------------ */

	var nbsp = '   ';

	var FolderFilter = wp.media.view.AttachmentFilters.extend({
		id: 'isha-imm-folder-filter',
		className: 'attachment-filters isha-imm-folder-filter',
		attributes: { 'aria-label': cfg.i18n.label },

		createFilters: function () {
			var filters = {
				all: { text: cfg.i18n.all, props: { isha_imm_folder: '' }, priority: 10 },
				none: { text: cfg.i18n.uncategorized, props: { isha_imm_folder: 'none' }, priority: 20 }
			};
			cfg.folders.forEach(function (folder, i) {
				filters['f' + folder.id] = {
					text: new Array(folder.depth + 1).join(nbsp) + folder.name,
					props: { isha_imm_folder: String(folder.id) },
					priority: 30 + i
				};
			});
			this.filters = filters;
		},

		select: function () {
			var value = this.model.get('isha_imm_folder') || '';
			var key = 'all';
			if (value === 'none') {
				key = 'none';
			} else if (value) {
				key = 'f' + value;
			}
			this.$el.val(key);
		}
	});

	var Browser = wp.media.view.AttachmentsBrowser;
	wp.media.view.AttachmentsBrowser = Browser.extend({
		createToolbar: function () {
			Browser.prototype.createToolbar.apply(this, arguments);
			if (!this.toolbar || !this.collection || !this.collection.props) {
				return;
			}
			this.toolbar.set(
				'ishaImmFolder',
				new FolderFilter({
					controller: this.controller,
					model: this.collection.props,
					priority: -74
				}).render()
			);
		}
	});

	/* --- Tab ISHA Media --------------------------------------------------------------- */

	var Select = wp.media.view.MediaFrame && wp.media.view.MediaFrame.Select;
	if (!Select || !cfg.app || !cfg.config) {
		return;
	}

	var TAB = 'isha-imm';

	/**
	 * Các nhóm loại file hộp chọn cho phép (theo props.type của thư viện), null = mọi loại.
	 * "image", ["image"], "image/jpeg,image/png" → ["image"]; "application/pdf" → ["document"].
	 *
	 * @param {*} type props.type.
	 * @returns {string[]|null}
	 */
	function allowedGroups(type) {
		if (!type) {
			return null;
		}
		var list = Array.isArray(type) ? type : String(type).split(',');
		var groups = [];
		list.forEach(function (raw) {
			var main = String(raw).trim().toLowerCase().split('/')[0];
			var group = '';
			if (main === 'image' || main === 'video' || main === 'audio') {
				group = main;
			} else if (main === 'application' || main === 'text') {
				group = 'document';
			}
			if (group && groups.indexOf(group) < 0) {
				groups.push(group);
			}
		});
		return groups.length ? groups : null;
	}

	/**
	 * State hiện tại có phải trạng thái chọn từ thư viện (có router browse, library và selection) không.
	 *
	 * @param {Object} frame Frame.
	 * @returns {boolean}
	 */
	function isLibraryState(frame) {
		var state = frame.state();
		return !!(state && state.get('router') === 'browse' && state.get('library') && state.get('selection'));
	}

	var Host = wp.media.View.extend({
		className: 'isha-imm-picker-host',

		initialize: function () {
			this.app = null;
			this.mounting = false;
			this.syncing = false;
			this.token = 0;
			this.state = this.controller.state();
			this.selection = this.state.get('selection');
			this.listenTo(this.selection, 'reset add remove', this.fromWordPress);
		},

		render: function () {
			if (!this.app && !this.mounting) {
				this.mount();
			}
			return this;
		},

		mount: function () {
			var self = this;
			var library = this.state.get('library');
			var holder = document.createElement('div');
			holder.className = 'isha-imm isha-imm--picker';
			holder.dataset.state = 'loading';
			var boot = document.createElement('p');
			boot.className = 'isha-imm__boot';
			boot.setAttribute('role', 'status');
			boot.textContent = cfg.i18n.loading;
			holder.appendChild(boot);
			this.el.replaceChildren(holder);
			this.mounting = true;

			import(cfg.app).then(function (mod) {
				if (!self.mounting) {
					return null; // Đã huỷ (đổi tab, đóng hộp chọn) trước khi nạp xong.
				}
				return mod.mount(holder, cfg.config, {
					picker: {
						// false, true/"reset" (Ctrl/Shift để chọn thêm) hoặc "add" (bấm từng file để thêm/bỏ).
						multiple: self.state.get('multiple') === 'add' ? 'add' : !!self.state.get('multiple'),
						types: allowedGroups(library && library.props ? library.props.get('type') : ''),
						selected: self.selection.pluck('id'),
						onChange: function (ids) {
							self.toWordPress(ids, false);
						},
						onChoose: function () {
							self.toWordPress(self.selection.pluck('id'), true);
						}
					}
				});
			}).then(function (app) {
				if (!app) {
					return;
				}
				if (!self.mounting) {
					app.destroy();
					return;
				}
				self.mounting = false;
				self.app = app;
			}).catch(function (err) {
				self.mounting = false;
				holder.dataset.state = 'error';
				var p = document.createElement('p');
				p.className = 'isha-imm__boot';
				p.textContent = cfg.i18n.failed + (err && err.message ? ' (' + err.message + ')' : '');
				holder.replaceChildren(p);
			});
		},

		/**
		 * Đưa phần chọn của ISHA Media vào selection của WordPress. Model chưa có dữ liệu (url, sizes…) được tải trước
		 * khi đưa vào, vì nơi gọi hộp chọn đọc dữ liệu ngay khi bấm "Chọn".
		 *
		 * @param {number[]} ids ID.
		 * @param {boolean} choose Bấm luôn nút chọn sau khi đồng bộ (nhấp đúp).
		 */
		toWordPress: function (ids, choose) {
			var self = this;
			var token = ++this.token;
			var models = ids.map(function (id) {
				return wp.media.attachment(id);
			});
			var pending = models.filter(function (model) {
				return !model.get('url');
			}).map(function (model) {
				return model.fetch();
			});
			jQuery.when.apply(jQuery, pending).always(function () {
				if (token !== self.token) {
					return;
				}
				self.syncing = true;
				self.selection.reset(models);
				if (models.length) {
					self.selection.single(models[models.length - 1]);
				}
				self.syncing = false;
				if (choose && models.length) {
					var button = self.controller.$el.find('.media-frame-toolbar .media-button.button-primary').filter(':visible').first();
					if (button.length && !button.prop('disabled')) {
						button.trigger('click');
					}
				}
			});
		},

		/**
		 * Phần chọn của WordPress đổi từ chỗ khác (vd "Bỏ chọn" ở thanh dưới hộp chọn): cập nhật lưới ISHA Media.
		 */
		fromWordPress: function () {
			if (this.syncing || !this.app) {
				return;
			}
			this.app.setPicked(this.selection.pluck('id'));
		},

		unmount: function () {
			this.mounting = false;
			this.token++;
			if (this.app) {
				this.app.destroy();
				this.app = null;
			}
		},

		remove: function () {
			this.unmount();
			return wp.media.View.prototype.remove.apply(this, arguments);
		}
	});

	var browseRouter = Select.prototype.browseRouter;
	Select.prototype.browseRouter = function (routerView) {
		browseRouter.apply(this, arguments);
		var items = {};
		items[TAB] = { text: cfg.i18n.tab, priority: 10 };
		routerView.set(items);
	};

	var bindHandlers = Select.prototype.bindHandlers;
	Select.prototype.bindHandlers = function () {
		bindHandlers.apply(this, arguments);
		this.on('content:create:' + TAB, function (region) {
			region.view = new Host({ controller: this });
		}, this);

		this.on('open', function () {
			if (!isLibraryState(this)) {
				return;
			}
			if (!this.ishaImmOpened) {
				// Lần mở đầu tiên của hộp chọn này: vào thẳng tab ISHA Media (kể cả khi WordPress nhớ tab "Tải lên").
				this.ishaImmOpened = true;
				var mode = this.content.mode();
				if (mode === 'browse' || mode === 'upload') {
					this.content.mode(TAB);
				}
			} else if (this.content.mode() === TAB) {
				// Mở lại: dựng lại giao diện (đã gỡ khi đóng) để có số liệu và thư mục mới nhất.
				this.content.render();
			}
		}, this);

		this.on('close', function () {
			var view = this.content.get();
			if (view instanceof Host) {
				view.unmount();
			}
		}, this);
	};

	// WordPress nhớ tab cuối cùng (Tải lên / Thư viện) vào cài đặt người dùng "libraryContent". Không lưu tab ISHA Media:
	// nếu sau này tắt tích hợp, hộp chọn không bị mở vào một tab không còn tồn tại.
	var Library = wp.media.controller && wp.media.controller.Library;
	if (Library && Library.prototype.saveContentMode) {
		var saveContentMode = Library.prototype.saveContentMode;
		Library.prototype.saveContentMode = function () {
			if (this.frame && this.frame.content && this.frame.content.mode() === TAB) {
				return;
			}
			return saveContentMode.apply(this, arguments);
		};
	}
})();
