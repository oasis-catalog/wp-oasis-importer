if (!window.OaHelper) {
	window.OaHelper = {};
}

(function ($) {
	const CLASS_HANDLE_P = 'oa-tree-handle-p',
		CLASS_HANDLE_M = 'oa-tree-handle-m',
		CLASS_TREE_NODE = 'oa-tree-node',
		CLASS_TREE_LEAF = 'oa-tree-leaf',
		CLASS_TREE_CHILDS = 'oa-tree-childs',
		CLASS_COLLAPSED = 'oa-tree-collapsed',

		CLASS_LABEL = 'oa-tree-label',
		CLASS_LABEL_RELATION_ACTIVE = 'relation-active',

		CLASS_CTRL_M = 'oa-tree-ctrl-m',
		CLASS_CTRL_P = 'oa-tree-ctrl-p',

		CLASS_RELATION = 'oa-tree-relation',
		CLASS_BTN_RELATION = 'oa-tree-btn-relation',

		CLASS_INP_CAT = 'oa-tree-cb-cat',
		CLASS_INP_REL = 'oa-tree-inp-rel';

	function bindTreeCollapse(el_root, context, onSize) {
		el_root.find('.' + CLASS_HANDLE_P).on('click', (evt) => {
			$(evt.target).closest('.' + CLASS_TREE_NODE).toggleClass(CLASS_COLLAPSED, false);
			onSize && onSize.call(context);
		});
		el_root.find('.' + CLASS_HANDLE_M).on('click', (evt) => {
			$(evt.target).closest('.' + CLASS_TREE_NODE).toggleClass(CLASS_COLLAPSED, true);
			onSize && onSize.call(context);
		});
		el_root.find('.' + CLASS_CTRL_M).on('click', () => {
			el_root.find('.' + CLASS_TREE_NODE).addClass(CLASS_COLLAPSED);
			onSize && onSize.call(context);
		});
		el_root.find('.' + CLASS_CTRL_P).on('click', () => {
			el_root.find('.' + CLASS_TREE_NODE).removeClass(CLASS_COLLAPSED);
			onSize && onSize.call(context);
		});
	}

	function getTreePath(el_root, input_el) {
		let result = '',
			parent_el = input_el;

		while (true) {
			parent_el = parent_el.parent();
			if (parent_el.is(el_root) || parent_el.length === 0) {
				break;
			}
			if (parent_el.hasClass(CLASS_TREE_NODE) || parent_el.hasClass(CLASS_TREE_LEAF)) {
				let txt = parent_el.find('label:first').text().trim();
				result = txt + (result.length > 0 ? ' / ' : '') + result;
			}
		}
		return result;
	}

	window.OaHelper.Tree = class {
		el_root = null;

		constructor(el_root, p) {
			this.el_root = el_root = $(el_root);
			p = p || {};

			bindTreeCollapse(el_root, this, p.onSize);

			el_root.find('input[type="checkbox"]').on('change', (evt) => {
				let tree_node = $(evt.target).closest(`.${CLASS_TREE_NODE}, .${CLASS_TREE_LEAF}`);
				this.checkCheckbox(el_root, tree_node, evt.target.checked);
			});

			el_root.find('.' + CLASS_TREE_LEAF).each((i, node) => {
				this.checkStatusNode(el_root, $(node));
			});

			el_root.find('.' + CLASS_BTN_RELATION).on('click', (evt) => {
				evt.preventDefault();
				evt.stopPropagation();

				let tree_node = $(evt.target).closest(`.${CLASS_TREE_NODE}, .${CLASS_TREE_LEAF}`),
					cat_id = tree_node.find('.' + CLASS_INP_CAT).val(),
					cat_rel_ids = [];

				tree_node.find('.' + CLASS_LABEL + ':first .' + CLASS_INP_REL).each((i, inp) => {
					let val = $(inp).val();
					if (val) {
						let parts = val.split('_');
						if (parts.length >= 2) {
							cat_rel_ids.push(parseInt(parts[1], 10));
						}
					}
				});

				p.onBtnRelation && p.onBtnRelation.call(this, cat_id, cat_rel_ids);
			});
		}

		checkCheckbox(el_root, tree_node, is_checked) {
			tree_node.find('input[type="checkbox"]').prop({
				checked: is_checked,
				indeterminate: false
			});

			this.checkStatusNode(el_root, tree_node);
		}

		checkStatusNode(el_root, tree_node) {
			let parent_el = tree_node;
			while (true) {
				parent_el = parent_el.parent();
				if (parent_el.is(el_root) || parent_el.length === 0) {
					break;
				}
				if (parent_el.hasClass(CLASS_TREE_NODE)) {
					let state = this.checkChildsStatus(parent_el),
						cb = parent_el.find(`.${CLASS_LABEL}:first input[type="checkbox"]`);

					switch (state) {
						case 'indeterminate':
							cb.prop({ checked: false, indeterminate: true });
							break;
						case 'checked':
							cb.prop({ checked: true, indeterminate: false });
							break;
						case 'unchecked':
							cb.prop({ checked: false, indeterminate: false });
							break;
					}
				}
			}
		}

		checkChildsStatus(tree_node) {
			let arr = [];
			tree_node.find(`.${CLASS_TREE_CHILDS}:first input[type="checkbox"]`).each(function (i, node) {
				if (node.indeterminate) {
					arr.push('indeterminate');
				} else if (node.checked) {
					arr.push('checked');
				} else {
					arr.push('unchecked');
				}
			});
			return arr.includes('indeterminate') ? 'indeterminate' :
				arr.includes('unchecked') ?
					(arr.includes('checked') ? 'indeterminate' : 'unchecked') :
					'checked';
		}

		setRelationItem(cat_id, item) {
			this.setRelationItems(cat_id, item ? [item] : []);
		}

		setRelationItems(cat_id, items) {
			this.el_root.find('.' + CLASS_INP_CAT).each((i, inp_node) => {
				if (inp_node.value == cat_id) {
					let tree_node = $(inp_node).closest(`.${CLASS_TREE_NODE}, .${CLASS_TREE_LEAF}`),
						el_label = tree_node.find('.' + CLASS_LABEL + ':first'),
						el_relation = el_label.find('.' + CLASS_RELATION);

					el_label.find('.' + CLASS_INP_REL).remove();
					el_relation.empty();

					if (items && items.length > 0) {
						items.forEach((item) => {
							let val = cat_id + '_' + item.value,
								fullName = item.labelPath || '',
								shortName = fullName.split(' / ').pop() || item.value;

							$('<input>', {
								type: 'hidden',
								class: CLASS_INP_REL,
								name: 'oasis_import_options[cat_relation][]',
								value: val
							}).appendTo(el_label);

							let tag = $('<span>', {
								class: 'oa-tag',
								'data-id': item.value,
								title: fullName
							});
							$('<span>', {
								class: 'oa-tag-name',
								text: shortName
							}).appendTo(tag);
							el_relation.append(tag);
						});
						el_label.addClass(CLASS_LABEL_RELATION_ACTIVE);
					} else {
						el_label.removeClass(CLASS_LABEL_RELATION_ACTIVE);
					}

					return false;
				}
			});
		}
	};

	window.OaHelper.CheckTree = class {
		el_root = null;

		constructor(el_root, p) {
			this.el_root = el_root = $(el_root);
			p = p || {};

			bindTreeCollapse(el_root, this, p.onSize);

			el_root.find('.oa-tree-ctrl-clear').on('click', () => {
				el_root.find('input[type="checkbox"]').prop('checked', false);
				p.onChange && p.onChange.call(this, this.items);
			});

			el_root.find('input[type="checkbox"]').on('change', () => {
				p.onChange && p.onChange.call(this, this.items);
			});
		}

		get items() {
			let result = [];
			this.el_root.find('input[type="checkbox"]:checked').each((i, cb) => {
				if (cb.value && cb.value !== '0') {
					result.push({
						value: cb.value,
						labelPath: getTreePath(this.el_root, $(cb))
					});
				}
			});
			return result;
		}

		set values(arr) {
			if (!Array.isArray(arr)) arr = arr ? [arr] : [];
			let strArr = arr.map(v => String(v));
			this.el_root.find('input[type="checkbox"]').each(function () {
				this.checked = strArr.includes(String(this.value));
				if (this.checked) {
					$(this).closest('.' + CLASS_TREE_NODE + ', .' + CLASS_TREE_LEAF)
						.parents('.' + CLASS_TREE_NODE).removeClass(CLASS_COLLAPSED);
				}
			});
		}
	};

	window.OaHelper.RadioTree = class {
		el_root = null;

		constructor(el_root, p) {
			this.el_root = el_root = $(el_root);
			p = p || {};

			bindTreeCollapse(el_root, this, p.onSize);

			el_root.find('input[type="radio"]').on('change', (evt) => {
				if (evt.target.checked && p.onChange) {
					p.onChange.call(this, {
						value: evt.target.value,
						labelPath: getTreePath(this.el_root, $(evt.target))
					});
				}
			});
		}

		get value() {
			let radio_checked = this.el_root.find('input[type="radio"]:checked');
			return radio_checked.length > 0 ? radio_checked.val() : null;
		}

		get item() {
			let radio_checked = this.el_root.find('input[type="radio"]:checked');
			if (radio_checked.length > 0) {
				return {
					value: radio_checked.val(),
					labelPath: getTreePath(this.el_root, radio_checked)
				};
			}
			return null;
		}

		set value(v) {
			this.el_root.find('[type="radio"]').each(function () {
				if (this.value == v) {
					this.checked = true;
					$(this).closest('.' + CLASS_TREE_NODE + ', .' + CLASS_TREE_LEAF)
						.parents('.' + CLASS_TREE_NODE).removeClass(CLASS_COLLAPSED);
					return false;
				}
			});
		}
	};
})(jQuery);
