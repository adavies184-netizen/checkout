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
	var updateSeq = 0;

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

	function useDifferentBilling() {
		var cb = document.getElementById('ssc_use_different_billing');
		return !!(cb && cb.checked);
	}

	function syncBillingFromShipping() {
		// When the shopper has not opted into a different billing address,
		// keep billing_* fields mirrored from shipping.
		if (useDifferentBilling()) {
			return;
		}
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
		map.forEach(function (pair) {
			var src = qs('[name="' + pair[0] + '"]', form);
			var dest = qs('[name="' + pair[1] + '"]', form);
			if (src && dest) {
				dest.value = src.value;
			}
		});
		syncFloatingLabels(document.getElementById('ssc-billing-fields') || form);
	}

	function val(name) {
		var el = qs('[name="' + name + '"]', form);
		return el ? el.value : '';
	}

	function buildOrderReviewPayload() {
		syncBillingFromShipping();
		var shippingMethods = {};
		qsa('input.ssc-shipping-method:checked', form).forEach(function (input) {
			// name like shipping_method[0]
			var m = (input.name || '').match(/shipping_method\[(\d+)\]/);
			if (m) {
				shippingMethods[m[1]] = input.value;
			}
		});

		var payment = qs('input[name="payment_method"]:checked', form);
		var hasAddress = !!(val('shipping_country') && val('shipping_address_1') && (val('shipping_postcode') || val('shipping_city')));

		var data = {
			security: cfg.updateOrderReviewNonce || '',
			payment_method: payment ? payment.value : '',
			country: val('billing_country') || val('shipping_country'),
			state: val('billing_state') || val('shipping_state'),
			postcode: val('billing_postcode') || val('shipping_postcode'),
			city: val('billing_city') || val('shipping_city'),
			address: val('billing_address_1') || val('shipping_address_1'),
			address_2: val('billing_address_2') || val('shipping_address_2'),
			s_country: val('shipping_country'),
			s_state: val('shipping_state'),
			s_postcode: val('shipping_postcode'),
			s_city: val('shipping_city'),
			s_address: val('shipping_address_1'),
			s_address_2: val('shipping_address_2'),
			has_full_address: hasAddress ? 'true' : 'false',
			post_data: window.jQuery ? window.jQuery(form).serialize() : ''
		};

		Object.keys(shippingMethods).forEach(function (i) {
			data['shipping_method[' + i + ']'] = shippingMethods[i];
		});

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

	function applyShippingMethodsHtml(html) {
		if (!html) {
			return;
		}
		var ship = document.getElementById('ssc-shipping-methods');
		if (!ship) {
			return;
		}
		var selected = {};
		qsa('input.ssc-shipping-method:checked', ship).forEach(function (input) {
			selected[input.name] = input.value;
		});

		var wrap = document.createElement('div');
		wrap.innerHTML = html;
		var next = wrap.querySelector('#ssc-shipping-methods') || wrap.firstElementChild;
		if (!next) {
			return;
		}
		ship.replaceWith(next);

		Object.keys(selected).forEach(function (name) {
			var radio = qs('input.ssc-shipping-method[name="' + name + '"][value="' + selected[name] + '"]');
			if (radio) {
				radio.checked = true;
			}
		});
		bindChoiceStyles();
	}

	function triggerCheckoutEvents() {
		if (!window.jQuery) {
			return;
		}
		var $ = window.jQuery;
		// Only fire *updated* events here — `update_checkout` would start another request loop.
		$(document.body).trigger('updated_checkout');
		$(document.body).trigger('payment_method_selected');
		$(document.body).trigger('wc_ppcp_update_checkout');
		$(document).trigger('ppcp_checkout_updated');
		$(document.body).trigger('wc-credit-card-form-init');
		// Help Stripe / Elements remount into visible, interactive containers.
		$(document.body).trigger('wc-stripe-payment-fields-init');
		$(document.body).trigger('stripe_checkout_init');
	}

	function syncPaymentBoxes() {
		qsa('.ssc-payment-option').forEach(function (opt) {
			var input = qs('.ssc-payment-method', opt);
			var panel = qs('.payment_box, .ssc-payment-panel', opt);
			var isSel = !!(input && input.checked);
			opt.classList.toggle('is-selected', isSel);
			if (panel) {
				panel.style.display = isSel ? '' : 'none';
				panel.hidden = false;
			}
		});
	}

	function applyFragments(fragments, opts) {
		opts = opts || {};
		if (!fragments) {
			return;
		}

		if (fragments.ssc_summary_html) {
			replaceSummaries(fragments.ssc_summary_html);
		} else if (fragments['.ssc-summary']) {
			replaceSummaries(fragments['.ssc-summary']);
		}

		if (fragments.ssc_mobile_total) {
			var mt = document.getElementById('ssc-mobile-summary-total');
			if (mt) {
				mt.innerHTML = fragments.ssc_mobile_total;
			}
		} else if (fragments['#ssc-mobile-summary-total']) {
			var mt2 = document.getElementById('ssc-mobile-summary-total');
			if (mt2) {
				mt2.innerHTML = fragments['#ssc-mobile-summary-total'];
			}
		}

		if (!opts.skipShippingHtml) {
			if (fragments.ssc_shipping_html) {
				applyShippingMethodsHtml(fragments.ssc_shipping_html);
			} else if (fragments['#ssc-shipping-methods']) {
				applyShippingMethodsHtml(fragments['#ssc-shipping-methods']);
			}
		}

		bindChoiceStyles();
		syncPaymentBoxes();
	}

	function updateCheckout(opts) {
		opts = opts || {};
		var seq = ++updateSeq;
		setUpdating(true);

		var endpoint = (cfg.wcAjaxUrl || '').replace('%%endpoint%%', 'update_order_review');
		var payload = buildOrderReviewPayload();

		function done(fragments) {
			if (seq !== updateSeq) {
				return;
			}
			applyFragments(fragments || {}, opts);
			if (window.jQuery) {
				window.jQuery(document.body).trigger('updated_checkout', [{ fragments: fragments || {} }]);
			}
			triggerCheckoutEvents();
		}

		function failFallback() {
			// Fallback to our admin-ajax endpoint if WC ajax fails.
			var data = new FormData(form);
			data.append('security', cfg.security || '');
			data.append('action', 'ssc_update_checkout');
			qsa('input.ssc-shipping-method:checked', form).forEach(function (input) {
				if (input.name) {
					data.set(input.name, input.value);
				}
			});
			return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					if (res && res.success && res.data) {
						done({
							ssc_summary_html: res.data.summary_html,
							ssc_shipping_html: res.data.shipping_html,
							ssc_mobile_total: res.data.mobile_total
						});
					}
				});
		}

		if (window.jQuery) {
			window.jQuery
				.ajax({
					type: 'POST',
					url: endpoint,
					data: payload,
					dataType: 'json',
					xhrFields: { withCredentials: true }
				})
				.done(function (res) {
					if (res && res.fragments) {
						done(res.fragments);
					} else {
						failFallback();
					}
				})
				.fail(function () {
					failFallback();
				})
				.always(function () {
					if (seq === updateSeq) {
						setUpdating(false);
					}
				});
			return;
		}

		// No jQuery — POST as form-urlencoded.
		var body = Object.keys(payload)
			.map(function (k) {
				return encodeURIComponent(k) + '=' + encodeURIComponent(payload[k] == null ? '' : payload[k]);
			})
			.join('&');

		fetch(endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: body
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (res) {
				if (res && res.fragments) {
					done(res.fragments);
				} else {
					return failFallback();
				}
			})
			.catch(function () {
				return failFallback();
			})
			.finally(function () {
				if (seq === updateSeq) {
					setUpdating(false);
				}
			});
	}

	function scheduleUpdate(opts) {
		clearTimeout(updateTimer);
		updateTimer = setTimeout(function () {
			updateCheckout(opts || {});
		}, opts && opts.immediate ? 0 : 350);
	}

	function bindChoiceStyles() {
		qsa('.ssc-choice-list').forEach(function (list) {
			// Only top-level shipping/billing choices — not nested PPCP radios.
			qsa(':scope > .ssc-choice, :scope > .ssc-payment-option, :scope > li.ssc-payment-option', list).forEach(function (row) {
				var input = qs(':scope > .ssc-choice .ssc-choice-control input[type="radio"], :scope > .ssc-choice-control input[type="radio"], :scope > label.ssc-choice input[type="radio"]', row);
				if (!input) {
					input = qs('input.ssc-shipping-method, input.ssc-payment-method, input.ssc-billing-same', row);
				}
				if (!input) {
					return;
				}
				row.classList.toggle('is-selected', input.checked);
			});
		});

		qsa('#ssc-shipping-methods .ssc-choice').forEach(function (row) {
			var input = qs('input.ssc-shipping-method', row);
			if (input) {
				row.classList.toggle('is-selected', input.checked);
			}
		});

	}

	function rebuildBillingStateField(country) {
		var field = document.getElementById('ssc-billing-state-field');
		var wrap = document.getElementById('ssc-billing-state-wrap');
		var row = document.getElementById('ssc-billing-city-row');
		if (!field || !wrap || !row) {
			return;
		}
		var states = (cfg.states && cfg.states[country]) || {};
		var keys = states && typeof states === 'object' ? Object.keys(states) : [];
		if (!keys.length) {
			field.hidden = true;
			wrap.innerHTML = '<input type="hidden" name="billing_state" id="billing_state" value="" />';
			row.classList.remove('has-state');
			row.classList.add('no-state');
			return;
		}
		field.hidden = false;
		row.classList.add('has-state');
		row.classList.remove('no-state');
		var html =
			'<select class="ssc-input ssc-select" name="billing_state" id="billing_state" autocomplete="billing address-level1">';
		html += '<option value="">' + ((cfg.i18n && cfg.i18n.stateLabel) || 'State / Province') + '</option>';
		keys.forEach(function (code) {
			html += '<option value="' + code + '">' + states[code] + '</option>';
		});
		html +=
			'</select><label for="billing_state">' +
			((cfg.i18n && cfg.i18n.stateLabel) || 'State / Province') +
			'</label>';
		wrap.innerHTML = html;
		wrap.classList.add('ssc-select-wrap');
	}

	function toggleBillingFields() {
		var panel = document.getElementById('ssc-billing-fields');
		var different = useDifferentBilling();
		if (!panel) {
			return;
		}
		panel.hidden = !different;
		// Only require billing fields when the shopper is entering a different address.
		qsa(
			'#billing_country, #billing_first_name, #billing_last_name, #billing_address_1, #billing_city, #billing_postcode',
			panel
		).forEach(function (el) {
			if (different) {
				el.setAttribute('required', 'required');
			} else {
				el.removeAttribute('required');
			}
		});
		if (!different) {
			syncBillingFromShipping();
		} else {
			syncFloatingLabels(panel);
		}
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

		// Ignore nested radios inside gateway payment boxes (PayPal vault UI, etc.).
		if (t.closest('.payment_box') && !t.classList.contains('ssc-payment-method')) {
			return;
		}

		if (t.matches('#shipping_country')) {
			rebuildStateField(t.value);
			if (!useDifferentBilling()) {
				rebuildBillingStateField(t.value);
			}
			scheduleUpdate();
			return;
		}
		if (t.matches('#billing_country')) {
			rebuildBillingStateField(t.value);
			return;
		}
		if (t.matches('#ssc_use_different_billing')) {
			toggleBillingFields();
			return;
		}
		if (t.matches('.ssc-payment-method') || (t.name === 'payment_method' && t.type === 'radio')) {
			syncPaymentBoxes();
			scheduleUpdate({ skipShippingHtml: true });
			if (window.jQuery) {
				window.jQuery(document.body).trigger('payment_method_selected');
				window.jQuery('body').trigger('updated_checkout');
			}
			return;
		}
		if (t.matches('.ssc-shipping-method')) {
			bindChoiceStyles();
			// Immediate update so Shipping / Total rows refresh without a page reload.
			scheduleUpdate({ immediate: true, skipShippingHtml: true });
			return;
		}
		if (t.matches('#shipping_state, #shipping_postcode, #shipping_city, #shipping_address_1')) {
			scheduleUpdate();
		}
	});

	form.addEventListener('input', function (e) {
		var t = e.target;
		if (
			t &&
			t.matches('#shipping_postcode, #shipping_city, #shipping_address_1, #shipping_first_name, #shipping_last_name')
		) {
			if (!useDifferentBilling()) {
				syncBillingFromShipping();
			}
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
			return;
		}

		var removeItemBtn = e.target.closest('.ssc-remove-item');
		if (removeItemBtn) {
			e.preventDefault();
			var cartKey = removeItemBtn.getAttribute('data-cart-key') || '';
			if (!cartKey) {
				return;
			}
			removeItemBtn.disabled = true;
			var body3 = new FormData();
			body3.append('action', 'ssc_remove_item');
			body3.append('security', cfg.security || '');
			body3.append('cart_key', cartKey);
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body3 })
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					if (!res || !res.success || !res.data) {
						removeItemBtn.disabled = false;
						showNotices((res && res.data && res.data.message) || cfg.i18n.genericError, 'error');
						return;
					}
					if (res.data.empty) {
						window.location = res.data.cart_url || cfg.cartUrl || '/cart/';
						return;
					}
					if (res.data.summary_html) {
						replaceSummaries(res.data.summary_html);
					}
					if (res.data.shipping_html) {
						applyShippingMethodsHtml(res.data.shipping_html);
					}
					if (res.data.mobile_total) {
						var mt3 = document.getElementById('ssc-mobile-summary-total');
						if (mt3) {
							mt3.innerHTML = res.data.mobile_total;
						}
					}
					scheduleUpdate({ immediate: true });
				})
				.catch(function () {
					removeItemBtn.disabled = false;
					showNotices((cfg.i18n && cfg.i18n.genericError) || 'Something went wrong.', 'error');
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

		// If PayPal/PPCP buttons handle the click themselves, let them.
		var selectedGateway = qs('input[name="payment_method"]:checked', form);
		if (selectedGateway && /ppcp|paypal/i.test(selectedGateway.value)) {
			var ppcpBtn = qs(
				'.payment_method_' +
					selectedGateway.value +
					' .paypal-buttons, .payment_method_' +
					selectedGateway.value +
					' .wc-ppcp-pay-button, #wc-ppcp-paypal-button, .payment_box .paypal-buttons'
			);
			if (ppcpBtn && window.jQuery) {
				// Prefer gateway-native flow when a PayPal button is present.
				// Still allow Place Order if merchant enabled "Use Place Order Button".
			}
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
	syncPaymentBoxes();

	// Prevent WooCommerce core checkout.js from double-submitting alongside our handler.
	// Keep the script loaded so gateways can listen to its events.
	if (window.jQuery) {
		try {
			window.jQuery(form).off('submit');
		} catch (e) {
			/* ignore */
		}
	}

	// Let gateway scripts finish mounting, then fire WC checkout events.
	setTimeout(function () {
		if (window.jQuery) {
			try {
				window.jQuery(form).off('submit');
			} catch (e2) {
				/* ignore */
			}
		}
		triggerCheckoutEvents();
		syncPaymentBoxes();
	}, 300);

	setTimeout(function () {
		triggerCheckoutEvents();
		syncPaymentBoxes();
	}, 1200);

	// If address already filled (logged-in customer), refresh rates.
	var postcode = qs('#shipping_postcode', form);
	if (postcode && postcode.value) {
		scheduleUpdate();
	}
})();