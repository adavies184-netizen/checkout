/**
 * Shopify Style Checkout front-end.
 */
(function () {
	'use strict';

	var cfg = window.sscCheckout || {};
	var form = document.getElementById('ssc-checkout-form');
	var shell = document.getElementById('ssc-shell');
	if (!form || !shell) {
		return;
	}

	var updateTimer = null;
	var isSubmitting = false;

	function qs(sel, root) {
		return (root || document).querySelector(sel);
	}

	function qsa(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}

	function setUpdating(on) {
		shell.classList.toggle('is-updating', !!on);
	}

	function showNotices(htmlOrMessages, type) {
		var box = document.getElementById('ssc-notices');
		if (!box) {
			return;
		}
		box.innerHTML = '';
		if (!htmlOrMessages) {
			return;
		}
		if (typeof htmlOrMessages === 'string') {
			var div = document.createElement('div');
			div.className = 'ssc-alert ssc-alert-' + (type || 'error');
			div.innerHTML = htmlOrMessages;
			box.appendChild(div);
		} else if (Array.isArray(htmlOrMessages)) {
			htmlOrMessages.forEach(function (msg) {
				var d = document.createElement('div');
				d.className = 'ssc-alert ssc-alert-' + (type || 'error');
				d.textContent = msg;
				box.appendChild(d);
			});
		}
		box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	}

	function syncBillingFromShipping() {
		var same = qs('input[name="ssc_billing_same"]:checked');
		var useSame = !same || same.value === '1';
		var map = [
			['shipping_country', 'billing_country'],
			['shipping_first_name', 'billing_first_name'],
			['shipping_last_name', 'billing_last_name'],
			['shipping_company', 'billing_company'],
			['shipping_address_1', 'billing_address_1'],
			['shipping_address_2', 'billing_address_2'],
			['shipping_city', 'billing_city'],
			['shipping_state', 'billing_state'],
			['shipping_postcode', 'billing_postcode']
		];

		if (useSame) {
			map.forEach(function (pair) {
				var src = qs('[name="' + pair[0] + '"]', form);
				var dest = qs('[name="' + pair[1] + '"]', form);
				if (src && dest) {
					dest.value = src.value;
				}
			});
		} else {
			var pairs = {
				ssc_billing_country_ui: 'billing_country',
				ssc_billing_first_name_ui: 'billing_first_name',
				ssc_billing_last_name_ui: 'billing_last_name',
				ssc_billing_address_1_ui: 'billing_address_1',
				ssc_billing_address_2_ui: 'billing_address_2',
				ssc_billing_city_ui: 'billing_city',
				ssc_billing_postcode_ui: 'billing_postcode'
			};
			Object.keys(pairs).forEach(function (ui) {
				var src = document.getElementById(ui);
				var dest = qs('[name="' + pairs[ui] + '"]', form);
				if (src && dest) {
					dest.value = src.value;
				}
			});
		}
	}

	function serializeForm() {
		syncBillingFromShipping();
		var data = new FormData(form);
		data.append('security', cfg.security || '');
		data.append('action', 'ssc_update_checkout');
		return data;
	}

	function replaceSummaries(html) {
		if (!html) {
			return;
		}
		var temp = document.createElement('div');
		temp.innerHTML = html;
		var fresh = temp.querySelector('.ssc-summary');
		if (!fresh) {
			return;
		}
		qsa('.ssc-summary').forEach(function (node, index) {
			var clone = fresh.cloneNode(true);
			clone.id = index === 0 ? 'ssc-order-summary-mobile' : 'ssc-order-summary-desktop';
			node.replaceWith(clone);
		});
	}

	function updateCheckout() {
		setUpdating(true);
		var data = serializeForm();

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: data
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (res) {
				if (!res || !res.success) {
					return;
				}
				var payload = res.data || {};
				if (payload.shipping_html) {
					var ship = document.getElementById('ssc-shipping-methods');
					if (ship) {
						var wrap = document.createElement('div');
						wrap.innerHTML = payload.shipping_html;
						var next = wrap.querySelector('#ssc-shipping-methods') || wrap.firstElementChild;
						if (next) {
							ship.replaceWith(next);
						}
					}
				}
				if (payload.summary_html) {
					replaceSummaries(payload.summary_html);
				}
				if (payload.mobile_total) {
					var mt = document.getElementById('ssc-mobile-summary-total');
					if (mt) {
						mt.innerHTML = payload.mobile_total;
					}
				}
				bindChoiceStyles();
			})
			.catch(function () {
				/* silent — user can still submit */
			})
			.finally(function () {
				setUpdating(false);
			});
	}

	function scheduleUpdate() {
		clearTimeout(updateTimer);
		updateTimer = setTimeout(updateCheckout, 400);
	}

	function bindChoiceStyles() {
		qsa('.ssc-choice-list').forEach(function (list) {
			qsa('.ssc-choice, .ssc-payment-option', list).forEach(function (row) {
				var input = qs('input[type="radio"]', row);
				if (!input) {
					return;
				}
				var target = row.classList.contains('ssc-payment-option') ? row : row;
				target.classList.toggle('is-selected', input.checked);
			});
		});
	}

	function toggleBillingFields() {
		var same = qs('input[name="ssc_billing_same"]:checked');
		var panel = document.getElementById('ssc-billing-fields');
		if (!panel || !same) {
			return;
		}
		if (same.value === '1') {
			panel.hidden = true;
		} else {
			panel.hidden = false;
		}
		qsa('#ssc-billing-choice .ssc-choice').forEach(function (label) {
			var input = qs('input', label);
			label.classList.toggle('is-selected', input && input.checked);
		});
		syncBillingFromShipping();
	}

	/* Mobile summary toggle */
	var mobileToggle = document.getElementById('ssc-mobile-summary-toggle');
	var mobileSummary = document.getElementById('ssc-mobile-summary');
	if (mobileToggle && mobileSummary) {
		mobileToggle.addEventListener('click', function () {
			var open = mobileToggle.getAttribute('aria-expanded') === 'true';
			mobileToggle.setAttribute('aria-expanded', open ? 'false' : 'true');
			mobileSummary.hidden = open;
		});
	}

	function rebuildStateField(country) {
		var field = document.getElementById('ssc-shipping-state-field');
		var wrap = document.getElementById('ssc-shipping-state-wrap');
		var row = document.getElementById('ssc-city-row');
		if (!field || !wrap || !row) {
			return;
		}
		var states = (cfg.states && cfg.states[country]) || {};
		var keys = states && typeof states === 'object' ? Object.keys(states) : [];
		if (!keys.length) {
			field.hidden = true;
			wrap.innerHTML = '<input type="hidden" name="shipping_state" id="shipping_state" value="" />';
			row.classList.remove('has-state');
			row.classList.add('no-state');
			return;
		}
		field.hidden = false;
		row.classList.add('has-state');
		row.classList.remove('no-state');
		var html =
			'<select class="ssc-input ssc-select" name="shipping_state" id="shipping_state" autocomplete="shipping address-level1">';
		html += '<option value="">' + ((cfg.i18n && cfg.i18n.stateLabel) || 'State / Province') + '</option>';
		keys.forEach(function (code) {
			html += '<option value="' + code + '">' + states[code] + '</option>';
		});
		html += '</select><label for="shipping_state">' + ((cfg.i18n && cfg.i18n.stateLabel) || 'State / Province') + '</label>';
		wrap.innerHTML = html;
		wrap.classList.add('ssc-select-wrap');
	}

	/* Live updates on address / shipping / payment */
	form.addEventListener('change', function (e) {
		var t = e.target;
		if (!t) {
			return;
		}
		if (t.matches('#shipping_country')) {
			rebuildStateField(t.value);
			scheduleUpdate();
			return;
		}
		if (t.matches('.ssc-billing-same')) {
			toggleBillingFields();
			return;
		}
		if (t.matches('.ssc-payment-method')) {
			var selected = t.value;
			qsa('.ssc-payment-option').forEach(function (opt) {
				var input = qs('.ssc-payment-method', opt);
				var isSel = input && input.value === selected;
				opt.classList.toggle('is-selected', isSel);
				var panel = qs('.ssc-payment-panel', opt);
				if (panel) {
					panel.hidden = !isSel;
				}
			});
			scheduleUpdate();
			if (window.jQuery) {
				window.jQuery(document.body).trigger('payment_method_selected');
			}
			return;
		}
		if (
			t.matches(
				'#shipping_country, #shipping_state, #shipping_postcode, #shipping_city, #shipping_address_1, .ssc-shipping-method'
			)
		) {
			bindChoiceStyles();
			scheduleUpdate();
		}
	});

	form.addEventListener('input', function (e) {
		var t = e.target;
		if (
			t &&
			t.matches('#shipping_postcode, #shipping_city, #shipping_address_1, #shipping_first_name, #shipping_last_name')
		) {
			scheduleUpdate();
		}
	});

	/* Coupons — event delegation (mobile + desktop summaries) */
	document.addEventListener('click', function (e) {
		var applyBtn = e.target.closest('.ssc-apply-coupon');
		if (applyBtn) {
			e.preventDefault();
			var wrap = applyBtn.closest('.ssc-discount-row');
			var input = wrap ? qs('.ssc-coupon-input', wrap) : null;
			var msg = wrap ? qs('.ssc-coupon-message', wrap) : null;
			var code = input ? input.value.trim() : '';
			if (!code) {
				if (msg) {
					msg.hidden = false;
					msg.className = 'ssc-coupon-message is-error';
					msg.textContent = (cfg.i18n && cfg.i18n.couponEmpty) || 'Please enter a code.';
				}
				return;
			}
			var body = new FormData();
			body.append('action', 'ssc_apply_coupon');
			body.append('security', cfg.security || '');
			body.append('coupon_code', code);
			applyBtn.disabled = true;
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					if (!res.success) {
						if (msg) {
							msg.hidden = false;
							msg.className = 'ssc-coupon-message is-error';
							msg.textContent = (res.data && res.data.message) || cfg.i18n.genericError;
						}
						return;
					}
					if (res.data && res.data.summary_html) {
						replaceSummaries(res.data.summary_html);
					}
					if (res.data && res.data.mobile_total) {
						var mt = document.getElementById('ssc-mobile-summary-total');
						if (mt) {
							mt.innerHTML = res.data.mobile_total;
						}
					}
				})
				.finally(function () {
					applyBtn.disabled = false;
				});
			return;
		}

		var removeBtn = e.target.closest('.ssc-remove-coupon');
		if (removeBtn) {
			e.preventDefault();
			var body2 = new FormData();
			body2.append('action', 'ssc_remove_coupon');
			body2.append('security', cfg.security || '');
			body2.append('coupon_code', removeBtn.getAttribute('data-code') || '');
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body2 })
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					if (res.success && res.data && res.data.summary_html) {
						replaceSummaries(res.data.summary_html);
					}
					if (res.success && res.data && res.data.mobile_total) {
						var mt2 = document.getElementById('ssc-mobile-summary-total');
						if (mt2) {
							mt2.innerHTML = res.data.mobile_total;
						}
					}
				});
		}
	});

	/* Place order via WooCommerce AJAX checkout */
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		if (isSubmitting) {
			return;
		}
		syncBillingFromShipping();

		var noticeAck = document.getElementById('ssc_custom_notice_ack');
		if (noticeAck && !noticeAck.checked) {
			showNotices('Please acknowledge the notice before continuing.', 'error');
			noticeAck.focus();
			return;
		}

		isSubmitting = true;
		var btn = document.getElementById('ssc-place-order');
		if (btn) {
			btn.disabled = true;
			btn.textContent = (cfg.i18n && cfg.i18n.processing) || 'Processing…';
		}
		showNotices('');

		var endpoint = (cfg.wcAjaxUrl || '').replace('%%endpoint%%', 'checkout');
		var data = new FormData(form);

		fetch(endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: data
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (result) {
				if (result.result === 'success' && result.redirect) {
					window.location = result.redirect;
					return;
				}
				var messages = [];
				if (result.messages) {
					var tmp = document.createElement('div');
					tmp.innerHTML = result.messages;
					qsa('li, .woocommerce-error, .woocommerce-message, p', tmp).forEach(function (el) {
						var text = (el.textContent || '').trim();
						if (text) {
							messages.push(text);
						}
					});
					if (!messages.length) {
						showNotices(result.messages, 'error');
					} else {
						showNotices(messages, 'error');
					}
				} else {
					showNotices((cfg.i18n && cfg.i18n.genericError) || 'Something went wrong.', 'error');
				}
				isSubmitting = false;
				if (btn) {
					btn.disabled = false;
					btn.textContent = (cfg.i18n && cfg.i18n.payNow) || 'Pay now';
				}
			})
			.catch(function () {
				showNotices((cfg.i18n && cfg.i18n.genericError) || 'Something went wrong.', 'error');
				isSubmitting = false;
				if (btn) {
					btn.disabled = false;
					btn.textContent = (cfg.i18n && cfg.i18n.payNow) || 'Pay now';
				}
			});
	});

	/* Payment method selection: re-fetch payment partial by soft page approach —
	   reload payment panels when selection changes using a dedicated fragment update.
	   For gateways with fields, swap selected panel visibility from server HTML. */
	function syncFloatingLabels(root) {
		qsa('.ssc-floating', root || document).forEach(function (wrap) {
			var input = qs('.ssc-input, .ssc-select', wrap);
			if (!input) {
				return;
			}
			var filled = false;
			if (input.tagName === 'SELECT') {
				filled = !!input.value;
			} else {
				filled = !!(input.value && String(input.value).length);
			}
			wrap.classList.toggle('is-filled', filled);
		});
	}

	document.addEventListener(
		'focusin',
		function (e) {
			var wrap = e.target && e.target.closest ? e.target.closest('.ssc-floating') : null;
			if (wrap) {
				wrap.classList.add('is-focused');
			}
		},
		true
	);
	document.addEventListener(
		'focusout',
		function (e) {
			var wrap = e.target && e.target.closest ? e.target.closest('.ssc-floating') : null;
			if (wrap) {
				wrap.classList.remove('is-focused');
				syncFloatingLabels(wrap.parentNode || document);
			}
		},
		true
	);
	form.addEventListener('input', function () {
		syncFloatingLabels(form);
	});
	form.addEventListener('change', function () {
		syncFloatingLabels(form);
	});

	// Initial state
	bindChoiceStyles();
	toggleBillingFields();
	syncBillingFromShipping();
	syncFloatingLabels(document);
	qsa('.ssc-payment-option').forEach(function (opt) {
		var input = qs('.ssc-payment-method', opt);
		var panel = qs('.ssc-payment-panel', opt);
		if (panel && input) {
			panel.hidden = !input.checked;
		}
	});

	// If address already filled (logged-in customer), refresh rates.
	var postcode = qs('#shipping_postcode', form);
	if (postcode && postcode.value) {
		scheduleUpdate();
	}
})();