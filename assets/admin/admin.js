/*
 * WP Mail DKIM Sign: settings page tabs, confirm prompts and copy buttons.
 */

(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		initTabs();
		initConfirms();
		initCopyButtons();
	});

	/**
	 * Show the panel named by the URL hash, defaulting to the first tab.
	 */
	function initTabs() {
		var tabs = document.querySelectorAll('.wpdkm-settings .nav-tab');
		var panels = document.querySelectorAll('.wpdkm-settings .tab-panel');

		if (tabs.length > 0 && panels.length > 0) {
			var activate = function (tabName) {
				for (var tab of tabs) {
					tab.classList.toggle('nav-tab-active', tab.dataset.tab === tabName);
				}
				for (var panel of panels) {
					panel.hidden = panel.id !== tabName + '-panel';
				}
			};

			var activateFromHash = function () {
				activate(window.location.hash.replace(/^#/, '') || tabs[0].dataset.tab);
			};

			for (var tab of tabs) {
				tab.addEventListener('click', function (event) {
					event.preventDefault();
					window.location.hash = event.currentTarget.dataset.tab;
					activateFromHash();
				});
			}

			window.addEventListener('hashchange', activateFromHash);
			activateFromHash();
		}
	}

	/**
	 * Ask for confirmation before submitting a button that carries data-wpdkm-confirm.
	 */
	function initConfirms() {
		for (var button of document.querySelectorAll('[data-wpdkm-confirm]')) {
			button.addEventListener('click', function (event) {
				if (!window.confirm(event.currentTarget.dataset.wpdkmConfirm)) {
					event.preventDefault();
				}
			});
		}
	}

	/**
	 * Copy the value of each copy button's target field to the clipboard.
	 */
	function initCopyButtons() {
		var wrapper = document.querySelector('.wpdkm-settings');

		for (var button of document.querySelectorAll('.wpdkm-copy-button')) {
			var target = document.querySelector(button.dataset.wpdkmCopyTarget || '');

			if (!wrapper || !target) {
				continue;
			}

			button.addEventListener('click', handleCopyClick.bind(null, button, target, wrapper.dataset));
		}
	}

	/**
	 * Copy one target's value and flash the result on its button.
	 *
	 * @param {HTMLButtonElement} button Copy button.
	 * @param {HTMLTextAreaElement} target Field holding the text.
	 * @param {DOMStringMap} labels Translated labels from the page wrapper.
	 */
	function handleCopyClick(button, target, labels) {
		copyText(target.value)
			.then(function () {
				flashButton(button, labels.wpdkmCopiedLabel);
			})
			.catch(function () {
				target.select();
				flashButton(button, labels.wpdkmCopyFailedLabel);
			});
	}

	/**
	 * Copy text with the Clipboard API, falling back to execCommand on insecure origins.
	 *
	 * @param {string} text Text to copy.
	 * @return {Promise<void>}
	 */
	function copyText(text) {
		var result;

		if (navigator.clipboard && navigator.clipboard.writeText) {
			result = navigator.clipboard.writeText(text);
		} else {
			result = new Promise(function (resolve, reject) {
				var scratch = document.createElement('textarea');
				scratch.value = text;
				scratch.setAttribute('readonly', '');
				scratch.className = 'wpdkm-offscreen';
				document.body.appendChild(scratch);
				scratch.select();
				var isCopied = document.execCommand('copy');
				document.body.removeChild(scratch);
				if (isCopied) {
					resolve();
				} else {
					reject(new Error('execCommand copy failed'));
				}
			});
		}

		return result;
	}

	/**
	 * Show a label on a button for a moment, then restore it.
	 *
	 * @param {HTMLButtonElement} button Button.
	 * @param {string} label Temporary label.
	 */
	function flashButton(button, label) {
		var originalLabel = button.textContent;
		button.textContent = label;
		button.disabled = true;
		setTimeout(function () {
			button.textContent = originalLabel;
			button.disabled = false;
		}, 1500);
	}
})();
