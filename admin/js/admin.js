(function () {
	var range = document.querySelector('.aiwc-range select[name="range"]');
	var custom = document.querySelector('.aiwc-custom-range');

	function toggleRange() {
		if (!range || !custom) {
			return;
		}
		custom.style.display = range.value === 'custom' ? 'inline-flex' : 'none';
	}

	if (range) {
		range.addEventListener('change', toggleRange);
		toggleRange();
	}

	var dashboardForm = document.getElementById('aiwc-dashboard-range');
	var dashboardPanels = document.querySelector('.aiwc-dashboard .aiwc-dashboard-panels');
	if (dashboardForm && dashboardPanels && window.sbcrAdmin) {
		var dashboardState = {
			range: range ? range.value : '30',
			start: '',
			end: ''
		};
		var dashboardHtml = dashboardPanels.innerHTML;
		var dashboardLoading = false;
		var dashboardQueued = false;
		var startInput = dashboardForm.querySelector('input[name="start"]');
		var endInput = dashboardForm.querySelector('input[name="end"]');
		if (startInput) {
			dashboardState.start = startInput.value;
		}
		if (endInput) {
			dashboardState.end = endInput.value;
		}

		function paintDashboard(html, showLoader) {
			if (typeof html !== 'string' || html === dashboardHtml) {
				return;
			}
			dashboardHtml = html;
			dashboardPanels.innerHTML = html;
		}

		function loadDashboard(showLoader) {
			if (dashboardLoading) {
				if (showLoader) {
					dashboardQueued = true;
				}
				return;
			}
			dashboardLoading = true;
			var card = document.querySelector('.aiwc-dashboard');
			if (showLoader && card) {
				card.classList.add('is-loading');
			}
			var body = new window.FormData();
			body.append('action', 'sbcr_dashboard');
			body.append('nonce', window.sbcrAdmin.nonce);
			body.append('range', dashboardState.range || '30');
			body.append('start', dashboardState.start || '');
			body.append('end', dashboardState.end || '');
			window.fetch(window.sbcrAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			}).then(function (response) {
				return response.json();
			}).then(function (payload) {
				var html = payload && payload.data ? payload.data.html : '';
				paintDashboard(html, showLoader);
				var url = new URL(window.location.href);
				url.searchParams.set('page', 'aiwc-dashboard');
				url.searchParams.set('range', dashboardState.range || '30');
				if (dashboardState.range === 'custom') {
					url.searchParams.set('start', dashboardState.start || '');
					url.searchParams.set('end', dashboardState.end || '');
				} else {
					url.searchParams.delete('start');
					url.searchParams.delete('end');
				}
				window.history.replaceState({}, '', url);
			}).catch(function () {
				if (showLoader) {
					window.location.reload();
				}
			}).then(function () {
				dashboardLoading = false;
				if (card) {
					card.classList.remove('is-loading');
				}
				if (dashboardQueued) {
					dashboardQueued = false;
					loadDashboard(true);
				}
			});
		}

		function readDashboardForm() {
			dashboardState.range = range ? range.value : '30';
			dashboardState.start = startInput ? startInput.value : '';
			dashboardState.end = endInput ? endInput.value : '';
		}

		dashboardForm.addEventListener('submit', function (event) {
			event.preventDefault();
			readDashboardForm();
			loadDashboard(true);
		});

		if (range) {
			range.addEventListener('change', function () {
				toggleRange();
				if (range.value === 'custom') {
					return;
				}
				readDashboardForm();
				loadDashboard(true);
			});
		}

		window.setInterval(function () {
			if (!document.querySelector('.aiwc-dashboard') || dashboardLoading) {
				return;
			}
			loadDashboard(false);
		}, 8000);
	}

	document.querySelectorAll('.aiwc-test').forEach(function (button) {
		button.addEventListener('click', function () {
			var result = button.parentNode.querySelector('.aiwc-test-result');
			if (!window.sbcrAdmin) {
				return;
			}
			result.textContent = '...';
			var body = new window.FormData();
			body.append('action', 'sbcr_test_connection');
			body.append('nonce', window.sbcrAdmin.nonce);
			body.append('service', button.getAttribute('data-test') || '');
			window.fetch(window.sbcrAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			}).then(function (response) {
				return response.json();
			}).then(function (payload) {
				var message = payload && payload.data && payload.data.message ? payload.data.message : '';
				result.textContent = message;
			}).catch(function () {
				result.textContent = 'Request failed';
			});
		});
	});
	function pad(value) {
		return String(value).padStart(2, '0');
	}

	function paintCountdown(node) {
		var at = parseInt(node.getAttribute('data-at') || '0', 10);
		var left = Math.max(0, at - Math.floor(Date.now() / 1000));
		var hours = Math.floor(left / 3600);
		var minutes = Math.floor((left % 3600) / 60);
		var seconds = left % 60;
		var clock = node.querySelector('.aiwc-countdown');
		if (clock) {
			clock.textContent = pad(hours) + ':' + pad(minutes) + ':' + pad(seconds);
		}
		node.classList.toggle('is-due', left === 0);
	}

	var dueSyncing = false;
	var watchSyncing = false;
	var listing = false;
	var watchAt = 0;
	var listState = null;

	function cartRow(node) {
		return node.closest('tr');
	}

	function replaceCell(row, column, html) {
		var cell = row.querySelector('.column-' + column);
		if (cell) {
			cell.innerHTML = html;
		}
	}

	function visibleCartIds(onlyDue) {
		var now = Math.floor(Date.now() / 1000);
		var ids = [];
		if (!onlyDue) {
			document.querySelectorAll('.aiwc-carts tr[data-cart-id]').forEach(function (row) {
				var cartId = row.getAttribute('data-cart-id') || '';
				if (cartId) {
					ids.push(cartId);
				}
			});
			return ids;
		}
		document.querySelectorAll('.aiwc-next').forEach(function (node) {
			var at = parseInt(node.getAttribute('data-at') || '0', 10);
			var hold = parseInt(node.getAttribute('data-hold') || '0', 10);
			var cartId = node.getAttribute('data-cart') || '';
			if (!cartId) {
				return;
			}
			if (onlyDue && (at < 1 || at > now || hold > now)) {
				return;
			}
			ids.push(cartId);
		});
		return ids;
	}

	function applyCarts(carts, holdWhenDue) {
		Object.keys(carts).forEach(function (id) {
			var row = document.querySelector('.aiwc-carts tr[data-cart-id="' + id + '"]');
			if (!row) {
				return;
			}
			var item = carts[id];
			replaceCell(row, 'status', item.status || '');
			replaceCell(row, 'next', item.next || '—');
			replaceCell(row, 'customer', item.customer || '');
			replaceCell(row, 'email', item.email || '—');
			replaceCell(row, 'products', item.products || '—');
			replaceCell(row, 'total', item.total || '');
			replaceCell(row, 'activity', item.activity || '');
			replaceCell(row, 'attempts', item.attempts || '0');
			replaceCell(row, 'abandoned', item.abandoned || '—');
			var fresh = row.querySelector('.aiwc-next');
			if (!fresh) {
				return;
			}
			var at = parseInt(fresh.getAttribute('data-at') || '0', 10);
			if (holdWhenDue && at > 0 && at <= Math.floor(Date.now() / 1000)) {
				fresh.setAttribute('data-hold', String(Math.floor(Date.now() / 1000) + 4));
			}
			paintCountdown(fresh);
		});
	}

	function pageSize() {
		var state = currentListState();
		var size = parseInt(state.per_page, 10);
		return size === 5 || size === 25 || size === 100 ? size : 25;
	}

	function currentListState() {
		if (listState) {
			return listState;
		}
		var params = new URLSearchParams(window.location.search);
		var select = document.querySelector('.aiwc-per-page');
		var size = select ? parseInt(select.value, 10) : parseInt(params.get('per_page') || '25', 10);
		listState = {
			status: params.get('status') || '',
			search: params.get('s') || '',
			orderby: params.get('orderby') || 'id',
			order: (params.get('order') || 'desc').toLowerCase(),
			paged: parseInt(params.get('paged') || '1', 10) || 1,
			per_page: size === 5 || size === 25 || size === 100 ? size : 25
		};
		return listState;
	}

	function loadList(patch) {
		if (!window.sbcrAdmin || !document.querySelector('.aiwc-carts table.wp-list-table')) {
			return;
		}
		var state = currentListState();
		Object.keys(patch || {}).forEach(function (key) {
			state[key] = patch[key];
		});
		state.paged = parseInt(state.paged, 10) || 1;
		state.per_page = parseInt(state.per_page, 10);
		if (state.per_page !== 5 && state.per_page !== 25 && state.per_page !== 100) {
			state.per_page = 25;
		}
		listing = true;
		var card = document.querySelector('.aiwc-carts');
		if (card) {
			card.classList.add('is-loading');
		}
		var body = new window.FormData();
		body.append('action', 'sbcr_list_carts');
		body.append('nonce', window.sbcrAdmin.nonce);
		body.append('status', state.status || '');
		body.append('search', state.search || '');
		body.append('orderby', state.orderby || 'id');
		body.append('order', state.order || 'desc');
		body.append('paged', String(state.paged));
		body.append('per_page', String(state.per_page));
		window.fetch(window.sbcrAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (response) {
			return response.json();
		}).then(function (payload) {
			var data = payload && payload.data ? payload.data : {};
			var tbody = document.querySelector('.aiwc-carts table.wp-list-table tbody');
			if (tbody && typeof data.rows === 'string') {
				tbody.innerHTML = data.rows;
			}
			if (typeof data.head === 'string') {
				document.querySelectorAll('.aiwc-carts table.wp-list-table thead tr').forEach(function (row) {
					row.innerHTML = data.head;
				});
			}
			if (typeof data.tools === 'string') {
				document.querySelectorAll('.aiwc-carts .aiwc-pager-tools').forEach(function (node) {
					node.outerHTML = data.tools;
				});
			}
			if (typeof data.pager === 'string') {
				document.querySelectorAll('.aiwc-carts .aiwc-pager').forEach(function (node) {
					node.outerHTML = data.pager;
				});
			}
			replaceViews(data.views || '');
			var form = document.getElementById('aiwc-carts-filter');
			var hidden = form ? form.querySelector('input[name="status"]') : null;
			if (form) {
				if (state.status) {
					if (!hidden) {
						hidden = document.createElement('input');
						hidden.type = 'hidden';
						hidden.name = 'status';
						form.appendChild(hidden);
					}
					hidden.value = state.status;
				} else if (hidden) {
					hidden.remove();
				}
			}
			var url = new URL(window.location.href);
			['status', 's', 'orderby', 'order', 'paged', 'per_page'].forEach(function (key) {
				url.searchParams.delete(key);
			});
			url.searchParams.set('page', 'aiwc-carts');
			if (state.status) {
				url.searchParams.set('status', state.status);
			}
			if (state.search) {
				url.searchParams.set('s', state.search);
			}
			if (state.orderby && state.orderby !== 'id') {
				url.searchParams.set('orderby', state.orderby);
			}
			if (state.order && state.order !== 'desc') {
				url.searchParams.set('order', state.order);
			}
			if (state.paged > 1) {
				url.searchParams.set('paged', String(state.paged));
			}
			url.searchParams.set('per_page', String(state.per_page));
			window.history.replaceState({ aiwcList: true }, '', url.toString());
			document.querySelectorAll('.aiwc-next').forEach(paintCountdown);
		}).catch(function () {
			window.location.assign(window.location.href);
		}).then(function () {
			listing = false;
			if (card) {
				card.classList.remove('is-loading');
			}
		});
	}

	function paintPageSummary(total) {
		var size = pageSize();
		var page = parseInt(currentListState().paged || '1', 10);
		if (!page || page < 1) {
			page = 1;
		}
		var from = total < 1 ? 0 : ((page - 1) * size) + 1;
		var to = total < 1 ? 0 : Math.min(total, page * size);
		var text = total < 1 ? 'Showing 0 carts' : 'Showing ' + from + ' to ' + to + ' of ' + total + ' carts';
		document.querySelectorAll('.aiwc-carts .aiwc-pager-summary').forEach(function (node) {
			node.textContent = text;
		});
	}

	function listContext() {
		var rows = document.querySelectorAll('.aiwc-carts tbody tr[data-cart-id]');
		var since = 0;
		rows.forEach(function (row) {
			var id = parseInt(row.getAttribute('data-cart-id') || '0', 10);
			if (id > since) {
				since = id;
			}
		});
		var state = currentListState();
		return {
			status: state.status || '',
			search: state.search || '',
			orderby: state.orderby || 'id',
			order: state.order || 'desc',
			paged: String(state.paged || 1),
			per_page: String(state.per_page || 25),
			since: String(since),
			empty: rows.length ? '0' : '1'
		};
	}

	function insertRows(rows) {
		if (!rows || !rows.length) {
			return;
		}
		var tbody = document.querySelector('.aiwc-carts table.wp-list-table tbody');
		if (!tbody) {
			return;
		}
		var empty = tbody.querySelector('tr.no-items');
		if (empty) {
			empty.remove();
		}
		rows.slice().reverse().forEach(function (row) {
			if (!row || !row.id || tbody.querySelector('tr[data-cart-id="' + row.id + '"]')) {
				return;
			}
			tbody.insertAdjacentHTML('afterbegin', row.html || '');
			var added = tbody.querySelector('tr[data-cart-id="' + row.id + '"]');
			if (!added) {
				return;
			}
			added.classList.add('aiwc-row-new');
			added.querySelectorAll('.aiwc-next').forEach(paintCountdown);
		});
		var shown = tbody.querySelectorAll('tr[data-cart-id]');
		while (shown.length > pageSize()) {
			shown[shown.length - 1].remove();
			shown = tbody.querySelectorAll('tr[data-cart-id]');
		}
		document.querySelectorAll('.aiwc-carts .bulkactions.hidden').forEach(function (node) {
			node.classList.remove('hidden');
		});
	}

	function replaceViews(html) {
		if (!html) {
			return;
		}
		var current = document.querySelector('.aiwc-carts .subsubsub');
		if (!current) {
			return;
		}
		var holder = document.createElement('div');
		holder.innerHTML = html;
		var next = holder.querySelector('.subsubsub');
		if (next) {
			current.replaceWith(next);
		}
	}

	function postCarts(action, ids, holdWhenDue, includeNew) {
		var busy = holdWhenDue ? dueSyncing : watchSyncing;
		if (busy || !window.sbcrAdmin || (!ids.length && !includeNew)) {
			return;
		}
		if (holdWhenDue) {
			dueSyncing = true;
		} else {
			watchSyncing = true;
		}
		var released = false;
		function release() {
			if (released) {
				return;
			}
			released = true;
			if (holdWhenDue) {
				dueSyncing = false;
			} else {
				watchSyncing = false;
			}
		}
		var timer = window.setTimeout(release, 12000);
		var body = new window.FormData();
		body.append('action', action);
		body.append('nonce', window.sbcrAdmin.nonce);
		ids.forEach(function (id) {
			body.append('carts[]', id);
		});
		if (includeNew) {
			var context = listContext();
			body.append('since', context.since);
			body.append('empty', context.empty);
			body.append('status', context.status);
			body.append('search', context.search);
			body.append('orderby', context.orderby);
			body.append('order', context.order);
			body.append('paged', context.paged);
			body.append('per_page', context.per_page);
		}
		window.fetch(window.sbcrAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (response) {
			return response.json();
		}).then(function (payload) {
			var data = payload && payload.data ? payload.data : {};
			applyCarts(data.carts || {}, holdWhenDue);
			if (!includeNew) {
				return;
			}
			if ((data.rows || []).length && (currentListState().paged || 1) <= 1) {
				insertRows(data.rows);
			}
			replaceViews(data.views || '');
			if (typeof data.total !== 'undefined') {
				paintPageSummary(parseInt(data.total, 10) || 0);
			}
		}).catch(function () {
			if (holdWhenDue) {
				ids.forEach(function (id) {
					var node = document.querySelector('.aiwc-next[data-cart="' + id + '"]');
					if (node) {
						node.setAttribute('data-hold', String(Math.floor(Date.now() / 1000) + 4));
					}
				});
			}
		}).then(function () {
			window.clearTimeout(timer);
			release();
		});
	}

	function syncDue() {
		postCarts('sbcr_sync_due_carts', visibleCartIds(true), true);
	}

	function watchCarts() {
		var now = Math.floor(Date.now() / 1000);
		if (now < watchAt || listing || watchSyncing) {
			return;
		}
		var table = document.querySelector('.aiwc-carts table.wp-list-table');
		var ids = visibleCartIds(false);
		if (!table && !ids.length) {
			return;
		}
		watchAt = now + 4;
		postCarts('sbcr_watch_carts', ids, false, !!table);
	}

	if (document.querySelector('.aiwc-carts')) {
		document.querySelectorAll('.aiwc-next').forEach(paintCountdown);
		window.setInterval(function () {
			document.querySelectorAll('.aiwc-next').forEach(paintCountdown);
			syncDue();
			watchCarts();
		}, 1000);
	}

	document.addEventListener('change', function (event) {
		var select = event.target.closest('.aiwc-per-page');
		if (!select || !document.querySelector('.aiwc-carts table.wp-list-table')) {
			return;
		}
		loadList({ per_page: select.value, paged: 1 });
	});

	document.addEventListener('click', function (event) {
		if (!document.querySelector('.aiwc-carts table.wp-list-table')) {
			return;
		}
		var statusLink = event.target.closest('.aiwc-carts .subsubsub a');
		if (statusLink) {
			event.preventDefault();
			var status = statusLink.getAttribute('data-aiwc-status') || 'all';
			loadList({ status: status === 'all' ? '' : status, paged: 1 });
			return;
		}
		var pageLink = event.target.closest('.aiwc-carts a.aiwc-page');
		if (pageLink) {
			event.preventDefault();
			loadList({ paged: parseInt(pageLink.getAttribute('data-page') || '1', 10) || 1 });
			return;
		}
		var sortLink = event.target.closest('.aiwc-carts thead th.sortable a, .aiwc-carts thead th.sorted a');
		if (sortLink) {
			event.preventDefault();
			var sortUrl = new URL(sortLink.href, window.location.origin);
			loadList({
				orderby: sortUrl.searchParams.get('orderby') || 'id',
				order: (sortUrl.searchParams.get('order') || 'asc').toLowerCase(),
				paged: 1
			});
		}
	});

	var cartFilter = document.getElementById('aiwc-carts-filter');
	if (cartFilter) {
		cartFilter.addEventListener('submit', function (event) {
			var submitter = event.submitter;
			if (submitter && (submitter.id === 'doaction' || submitter.id === 'doaction2')) {
				return;
			}
			event.preventDefault();
			var field = document.getElementById('aiwc-cart-search');
			loadList({ search: field ? field.value : '', paged: 1 });
		});
	}

	function toggleRows(masterName, rowClass) {
		var master = document.querySelector('input[type="checkbox"][name="aiwc[' + masterName + ']"]');
		if (!master) {
			return;
		}
		var rows = document.querySelectorAll('tr.' + rowClass);
		var paint = function () {
			rows.forEach(function (row) {
				row.style.display = master.checked ? '' : 'none';
			});
		};
		master.addEventListener('change', paint);
		paint();
	}
	toggleRows('track_carts', 'aiwc-when-track');
	toggleRows('coupon_enabled', 'aiwc-when-coupon');
	toggleRows('recovery_links_enabled', 'aiwc-when-links');

	var logsState = null;

	function currentLogsState() {
		if (logsState) {
			return logsState;
		}
		var params = new URLSearchParams(window.location.search);
		logsState = {
			search: params.get('s') || '',
			orderby: params.get('orderby') || 'created_at',
			order: (params.get('order') || 'desc').toLowerCase(),
			paged: parseInt(params.get('paged') || '1', 10) || 1,
			per_page: parseInt(params.get('per_page') || '25', 10) || 25
		};
		return logsState;
	}

	function loadLogs(patch) {
		if (!window.sbcrAdmin || !document.querySelector('.aiwc-logs table.wp-list-table')) {
			return;
		}
		var state = currentLogsState();
		Object.keys(patch || {}).forEach(function (key) {
			state[key] = patch[key];
		});
		state.paged = parseInt(state.paged, 10) || 1;
		state.per_page = parseInt(state.per_page, 10);
		if (state.per_page !== 5 && state.per_page !== 25 && state.per_page !== 100) {
			state.per_page = 25;
		}
		var card = document.querySelector('.aiwc-logs');
		if (card) {
			card.classList.add('is-loading');
		}
		var body = new window.FormData();
		body.append('action', 'sbcr_list_logs');
		body.append('nonce', window.sbcrAdmin.nonce);
		body.append('search', state.search || '');
		body.append('orderby', state.orderby || 'created_at');
		body.append('order', state.order || 'desc');
		body.append('paged', String(state.paged));
		body.append('per_page', String(state.per_page));
		window.fetch(window.sbcrAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (response) {
			return response.json();
		}).then(function (payload) {
			var data = payload && payload.data ? payload.data : {};
			var tbody = document.querySelector('.aiwc-logs table.wp-list-table tbody');
			if (tbody && typeof data.rows === 'string') {
				tbody.innerHTML = data.rows;
			}
			if (typeof data.head === 'string') {
				document.querySelectorAll('.aiwc-logs table.wp-list-table thead tr').forEach(function (row) {
					row.innerHTML = data.head;
				});
			}
			if (typeof data.tools === 'string') {
				document.querySelectorAll('.aiwc-logs .aiwc-pager-tools').forEach(function (node) {
					node.outerHTML = data.tools;
				});
			}
			if (typeof data.pager === 'string') {
				document.querySelectorAll('.aiwc-logs .aiwc-pager').forEach(function (node) {
					node.outerHTML = data.pager;
				});
			}
		}).catch(function () {
			window.location.reload();
		}).finally(function () {
			if (card) {
				card.classList.remove('is-loading');
			}
		});
	}

	document.addEventListener('change', function (event) {
		var select = event.target.closest('.aiwc-logs .aiwc-per-page');
		if (!select || !document.querySelector('.aiwc-logs table.wp-list-table')) {
			return;
		}
		loadLogs({ per_page: select.value, paged: 1 });
	});

	document.addEventListener('click', function (event) {
		if (!document.querySelector('.aiwc-logs table.wp-list-table')) {
			return;
		}
		var pageLink = event.target.closest('.aiwc-logs a.aiwc-page');
		if (pageLink) {
			event.preventDefault();
			loadLogs({ paged: parseInt(pageLink.getAttribute('data-page') || '1', 10) || 1 });
			return;
		}
		var sortLink = event.target.closest('.aiwc-logs thead th.sortable a, .aiwc-logs thead th.sorted a');
		if (sortLink) {
			event.preventDefault();
			var sortUrl = new URL(sortLink.href, window.location.origin);
			loadLogs({
				orderby: sortUrl.searchParams.get('orderby') || 'created_at',
				order: (sortUrl.searchParams.get('order') || 'asc').toLowerCase(),
				paged: 1
			});
		}
	});

	var logsFilter = document.getElementById('aiwc-logs-filter');
	if (logsFilter) {
		logsFilter.addEventListener('submit', function (event) {
			event.preventDefault();
			var field = document.getElementById('aiwc-log-search');
			loadLogs({ search: field ? field.value : '', paged: 1 });
		});
	}

	document.addEventListener('click', function (event) {
		var campaignDelete = event.target.closest('.aiwc-delete-campaign');
		if (campaignDelete && !window.confirm('Delete this campaign?')) {
			event.preventDefault();
			return;
		}
		var link = event.target.closest('.aiwc-clear-list, .aiwc-delete-row');
		if (!link) {
			return;
		}
		var message = link.classList.contains('aiwc-clear-list')
			? 'Delete every cart in this list?'
			: 'Delete this cart?';
		if (!window.confirm(message)) {
			event.preventDefault();
		}
	});
})();
