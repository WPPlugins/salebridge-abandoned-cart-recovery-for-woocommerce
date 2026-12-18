(function () {
	if (!window.sbcrCheckout) {
		return;
	}

	var timer = 0;

	function read(selectors) {
		var i;
		for (i = 0; i < selectors.length; i++) {
			var node = document.querySelector(selectors[i]);
			if (node && typeof node.value === 'string' && node.value.trim() !== '') {
				return node.value.trim();
			}
		}
		return '';
	}

	function details() {
		return {
			email: read(['#billing_email', '#email', 'input[autocomplete="email"]']),
			first_name: read(['#billing_first_name', '#billing-first_name', 'input[autocomplete="given-name"]']),
			last_name: read(['#billing_last_name', '#billing-last_name', 'input[autocomplete="family-name"]']),
			phone: read(['#billing_phone', '#billing-phone', 'input[autocomplete="tel"]'])
		};
	}

	function send(useBeacon) {
		var fields = details();
		if (!fields.email && !fields.first_name && !fields.last_name && !fields.phone) {
			return;
		}
		var body = new window.FormData();
		body.append('action', 'sbcr_capture_checkout');
		body.append('nonce', window.sbcrCheckout.nonce);
		body.append('email', fields.email);
		body.append('first_name', fields.first_name);
		body.append('last_name', fields.last_name);
		body.append('phone', fields.phone);
		if (useBeacon && navigator.sendBeacon) {
			navigator.sendBeacon(window.sbcrCheckout.ajaxUrl, body);
			return;
		}
		window.fetch(window.sbcrCheckout.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
			keepalive: true
		});
	}

	function queue() {
		window.clearTimeout(timer);
		timer = window.setTimeout(function () {
			send(false);
		}, 400);
	}

	document.addEventListener('focusout', function (event) {
		var node = event.target;
		if (!node || !node.matches) {
			return;
		}
		if (node.matches('#billing_email, #billing_first_name, #billing_last_name, #billing_phone, #email, #billing-first_name, #billing-last_name, #billing-phone, input[autocomplete="email"], input[autocomplete="given-name"], input[autocomplete="family-name"], input[autocomplete="tel"]')) {
			queue();
		}
	});

	window.addEventListener('pagehide', function () {
		send(true);
	});
})();
