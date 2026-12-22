jQuery(function ($) {
	let tree = new OaHelper.Tree('#oasis_import_cat_tree', {
		onBtnRelation(cat_id, cat_rel_ids) {
			openRelationModal({ mode: 'checkbox', selected: cat_rel_ids })
				.then(items => tree.setRelationItems(cat_id, items));
		}
	});

	// Initialize tooltips
	$('[data-bs-toggle="tooltip"]').each(function () {
		new bootstrap.Tooltip(this);
	});

	function copyInputValue(selector) {
		let el = $(selector);
		let text = el.val();
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).catch(() => {
				el.trigger('select');
				document.execCommand('copy');
			});
		} else {
			el.trigger('select');
			document.execCommand('copy');
		}
	}

	$('#oasis_import_copy_run').on('click', () => copyInputValue('#oasis_import_inp_run'));
	$('#oasis_import_copy_up').on('click', () => copyInputValue('#oasis_import_inp_up'));

	$('#oasis_import_category_rel').on('click', function () {
		let el_value = $(this).find('input[type="hidden"]'),
			el_label = $(this).find('.oa-category-rel'),
			cat_rel_id = el_value.val();

		cat_rel_id = cat_rel_id ? parseInt(cat_rel_id, 10) : null;

		openRelationModal({ mode: 'radio', selected: cat_rel_id }).then(item => {
			el_value.val(item ? item.value : '');
			el_label.text(item ? item.labelPath : '');
		});
	});

	$('#oasis_import_btn_run').on('click', function () {
		$.get(ajaxurl, { action: 'oasis_import_run' });
	});
	$('#oasis_import_btn_up').on('click', function () {
		$.get(ajaxurl, { action: 'oasis_import_up' });
	});

	let i_debbug = 0;
	$('.js-notice').on('click', function () {
		i_debbug++;
		if (i_debbug > 6) {
			$('#oasis_import_btn_run').show();
			$('#oasis_import_btn_up').show();
		}
	});

	function UpProgressBar() {
		$.ajax({
			url: ajaxurl,
			type: 'POST',
			data: { action: 'oasis_get_progress_bar' },
			dataType: 'json',
			success: function (data) {
				$('#oasis_import_bar_step').css('width', data.p_step + '%').html(data.p_step + '%');
				$('#oasis_import_bar_total').css('width', data.p_total + '%').html(data.p_total + '%');

				$('.oasis-process-icon').html(data.progress_icon);
				$('.oasis-process-text').html(data.step_text);

				let isRunning = !!data.is_process;
				$('#oasis_import_bar_total, #oasis_import_bar_step')
					.toggleClass('progress-bar-striped progress-bar-animated', isRunning);
			},
			error: function () {
				$('#oasis_import_bar_total, #oasis_import_bar_step')
					.removeClass('progress-bar-striped progress-bar-animated');
			}
		});
	}
	setInterval(() => UpProgressBar(), 20000);

	function openRelationModal({ mode, selected }) {
		let isMulti = mode === 'checkbox';
		let selectedList = isMulti
			? (Array.isArray(selected) ? selected : (selected ? [selected] : []))
			: selected;

		return new Promise((resolve) => {
			$.post(ajaxurl, {
				action: 'oasis_get_all_categories',
				mode: isMulti ? 'checkbox' : 'radio'
			}, tree_content => {
				let content = $('#oasis_import_m_relation').clone().removeAttr('id');
				content.find('.modal-body').html(tree_content);
				$('body').append(content);

				let btn_ok = content.find('.js-ok'),
					btn_clear = content.find('.js-clear'),
					modal = new bootstrap.Modal(content[0]),
					treeInstance = null;

				content.on('hidden.bs.modal', () => {
					modal.dispose();
					content.remove();
				});

				if (isMulti) {
					treeInstance = new OaHelper.CheckTree(content.find('.oa-tree'));
					treeInstance.values = selectedList;

					btn_ok.removeClass('disabled');
					btn_clear.toggle(selectedList.length > 0);

					btn_ok.on('click', () => {
						let items = treeInstance.items;
						const previousOrder = selectedList.map(String);
						const rank = item => {
							const index = previousOrder.indexOf(String(item.value));
							return index < 0 ? previousOrder.length : index;
						};
						items.sort((a, b) => rank(a) - rank(b));
						modal.hide();
						resolve(items);
					});
					btn_clear.on('click', () => {
						modal.hide();
						resolve([]);
					});
				} else {
					treeInstance = new OaHelper.RadioTree(content.find('.oa-tree'), {
						onChange: item => {
							btn_ok.toggleClass('disabled', !item);
						}
					});
					treeInstance.value = selectedList;

					btn_ok.toggleClass('disabled', !treeInstance.value);
					btn_clear.toggle(!!selectedList);

					btn_ok.on('click', () => {
						let item = treeInstance.item;
						if (item) {
							modal.hide();
							resolve(item);
						}
					});
					btn_clear.on('click', () => {
						modal.hide();
						resolve(null);
					});
				}

				modal.show();
			});
		});
	}
});
