/* The page of the plugin in wp-admin. No build step and no libraries. */
(function () {
	'use strict';
	var cfg = window.wmcAdmin;
	var $ = function (selector, root) { return (root || document).querySelector(selector); };
	var $$ = function (selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); };

	function el(tag, text, className) {
		var node = document.createElement(tag);
		if (text !== undefined && text !== null) { node.textContent = text; }
		if (className) { node.className = className; }
		return node;
	}

	function say(text) { $('#wmc-live').textContent = text; }

	function post(action, data) {
		var body = new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce }, data));
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (response) {
			return response.json().catch(function () { throw new Error('The site gave no usable answer. Reload the page and try again.'); });
		}).then(function (answer) {
			if (answer && answer.success) { return answer.data; }
			var data = answer && answer.data;
			var error = new Error((data && data.message) || (typeof data === 'string' && data) || 'That did not work. Reload the page and try again.');
			error.code = data && data.code;
			throw error;
		});
	}

	/* ---------- Dialog ---------- */

	var dialog = $('#wmc-dialog');

	/** Resolves true when confirmed. Without a yes label it only shows something. */
	function ask(title, content, yes, danger) {
		$('#wmc-dialog-title').textContent = title;
		var box = $('#wmc-dialog-text');
		box.textContent = '';
		box.appendChild(typeof content === 'string' ? el('p', content) : content);
		var yesButton = $('#wmc-dialog-yes');
		yesButton.hidden = !yes;
		yesButton.textContent = yes || '';
		$('#wmc-dialog-no').textContent = yes ? 'Cancel' : 'Close';
		if (!dialog.open) { dialog.showModal(); }
		if (danger) { $('#wmc-dialog-no').focus(); }
		return new Promise(function (resolve) {
			// Answered by the click itself: browsers may deliver the close event much later.
			var answer = function (yes) {
				dialog.onclose = null;
				if (dialog.open) { dialog.close(); }
				resolve(yes);
			};
			yesButton.onclick = function () { answer(true); };
			$('#wmc-dialog-no').onclick = function () { answer(false); };
			// Escape. A late event of the previous question finds the dialog open again and is ignored.
			dialog.onclose = function () { if (!dialog.open) { answer(false); } };
		});
	}

	function failed(error) { return ask('That did not work', error.message); }

	/* ---------- Copy ---------- */

	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-wmc-copy]');
		if (!button) { return; }
		var source = $(button.dataset.wmcCopy);
		var done = function () {
			button.textContent = 'Copied';
			say('Copied');
			setTimeout(function () { button.textContent = 'Copy'; }, 2000);
		};
		var select = function () {
			var range = document.createRange();
			range.selectNodeContents(source);
			var selection = window.getSelection();
			selection.removeAllRanges();
			selection.addRange(range);
			if (document.execCommand('copy')) { done(); }
		};
		// The clipboard API is missing on sites without HTTPS.
		if (navigator.clipboard) { navigator.clipboard.writeText(source.textContent).then(done, select); } else { select(); }
	});

	/* ---------- Connection ---------- */

	var MCP_HEADERS = { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream' };

	function mcp(message, headers, method) {
		return fetch(cfg.mcp, {
			method: method || 'POST',
			credentials: 'omit', // As an app does it, without the login of this browser.
			cache: 'no-store',
			headers: Object.assign({}, MCP_HEADERS, headers),
			body: message ? JSON.stringify(message) : undefined
		});
	}

	/** The same first steps an AI app takes. Resolves with the number of tools it is offered. */
	function tryConnection(basic) {
		var headers = { Authorization: 'Basic ' + basic };
		return mcp({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'Connection test', version: '1' } } }, headers).then(function (response) {
			if (response.status === 401) {
				return arrives().then(function (ok) {
					throw new Error(ok ? 'The site refused the password. A security plugin may block application passwords.' : LOST_HEADER);
				});
			}
			if (!response.ok) { throw new Error('The site answered with error ' + response.status + '. A firewall or security plugin may block the address ' + cfg.mcp); }
			headers['Mcp-Session-Id'] = response.headers.get('Mcp-Session-Id') || '';
			return mcp({ jsonrpc: '2.0', id: 2, method: 'tools/list' }, headers);
		}).then(function (response) { return response.json(); }).then(function (answer) {
			mcp(null, headers, 'DELETE').catch(function () {});
			if (!answer.result || !answer.result.tools || !answer.result.tools.length) { throw new Error('The connection works, but the site offers no tools.'); }
			return answer.result.tools.length;
		});
	}

	var LOST_HEADER = 'The web server drops the Authorization header, so no app can sign in. On Apache, add this line to .htaccess, or ask your host to: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1';

	function arrives() {
		return fetch(cfg.check, { credentials: 'omit', cache: 'no-store', headers: { Authorization: 'Bearer wmc-check' } })
			.then(function (response) { return response.json(); })
			.then(function (answer) { return answer.authorization !== false; }, function () { return true; });
	}

	var json = function (value) { return JSON.stringify(value, null, 2); };
	var named = function (value) { var out = {}; out[cfg.slug] = value; return out; };
	var APPS = {
		code: {
			steps: 'Run this in a terminal, then start Claude Code again.',
			text: function (c) { return 'claude mcp add --transport http --scope user ' + cfg.slug + ' ' + c.url + ' --header "Authorization: Basic ' + c.basic + '"'; }
		},
		cursor: {
			steps: 'Add this to the file .cursor/mcp.json in your home folder. If the file already lists servers, add only the inner part. Then restart Cursor.',
			text: function (c) { return json({ mcpServers: named({ url: c.url, headers: { Authorization: 'Basic ' + c.basic } }) }); }
		},
		vscode: {
			steps: 'In VS Code, run "MCP: Open User Configuration" from the Command Palette and add this. If the file already lists servers, add only the inner part.',
			text: function (c) { return json({ servers: named({ type: 'http', url: c.url, headers: { Authorization: 'Basic ' + c.basic } }) }); }
		},
		desktop: {
			steps: 'Needs Node.js 18 or newer. In Claude Desktop, open Settings > Developer > Edit Config and add this. If the file already lists servers, add only the inner part. Then quit Claude and open it again.',
			text: function (c) { return json({ mcpServers: named({ command: 'npx', args: ['-y', '@automattic/mcp-wordpress-remote@latest'], env: { WP_API_URL: c.url, WP_API_USERNAME: c.username, WP_API_PASSWORD: c.password } }) }); }
		}
	};

	var created = null;
	var createForm = $('#wmc-create');

	function chosenApp() { return $('input[name=wmc-app]:checked').value; }

	function showApp() {
		var app = chosenApp();
		$$('.wmc-how').forEach(function (box) { box.hidden = box.dataset.app.split(' ').indexOf(app) < 0; });
		var show = created && APPS[app];
		$('#wmc-result').hidden = !show;
		if (show) {
			$('#wmc-steps').textContent = APPS[app].steps;
			$('#wmc-snippet').textContent = APPS[app].text(created);
		}
	}

	function state(node, kind, text) {
		node.className = 'wmc-state wmc-' + kind;
		node.textContent = text;
	}

	if (createForm) {
		$$('input[name=wmc-app]').forEach(function (radio) { radio.addEventListener('change', showApp); });
		showApp();

		createForm.addEventListener('submit', function (event) {
			event.preventDefault();
			var button = $('button[type=submit]', createForm);
			button.disabled = true;
			post('wmc_connection_create', { name: createForm.elements.name.value, user_id: createForm.elements.user_id.value }).then(function (connection) {
				created = connection;
				showApp();
				$('#wmc-result').scrollIntoView({ block: 'nearest' });
				var line = $('#wmc-test');
				state(line, 'busy', 'Testing the connection…');
				return tryConnection(connection.basic).then(function () {
					state(line, 'ok', 'Tested: "' + connection.name + '" can sign in and use the tools.');
				}, function (error) {
					state(line, 'bad', error instanceof TypeError ? 'Could not test from this browser. The site did not answer at ' + cfg.mcp : error.message);
				});
			}).catch(failed).then(function () { button.disabled = false; });
		});

		$('#wmc-run-checks').addEventListener('click', function () {
			var list = $('#wmc-checks');
			var button = this;
			button.disabled = true;
			$$('[data-live]', list).forEach(function (item) { item.remove(); });
			var line = function (label, kind, text) {
				var item = el('li', null, 'wmc-' + kind);
				item.dataset.live = '1';
				item.appendChild(el('strong', label));
				item.appendChild(document.createTextNode(' '));
				item.appendChild(el('span', text));
				list.appendChild(item);
			};
			var reach = mcp({ jsonrpc: '2.0', id: 1, method: 'ping' }).then(function (response) {
				if (response.status === 401) { line('Address for apps', 'ok', 'Reachable, and closed to anyone who is not signed in.'); return; }
				line('Address for apps', 'bad', 'Expected a sign-in request but got ' + response.status + '. A firewall, a cache or a security plugin may block ' + cfg.mcp);
			}, function () { line('Address for apps', 'bad', 'No answer from ' + cfg.mcp); });
			var header = arrives().then(function (ok) { line('Sign-in header', ok ? 'ok' : 'bad', ok ? 'Reaches WordPress.' : LOST_HEADER); });
			var discovery = !cfg.discovery ? null : fetch(cfg.discovery, { credentials: 'omit', cache: 'no-store' }).then(function (response) { return response.json(); }).then(function (answer) {
				if (answer.resource !== cfg.mcp) { throw new Error(); }
				line('Sign-in details', 'ok', 'Can be read by apps.');
			}).catch(function () { line('Sign-in details', 'bad', 'Apps cannot read ' + cfg.discovery + '. A security plugin may close the REST API.'); });
			Promise.all([reach, header, discovery]).then(function () { button.disabled = false; say('Test finished'); });
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-wmc-remove], [data-wmc-signin]');
		if (!button) { return; }
		if (button.dataset.wmcRemove) {
			var item = JSON.parse(button.dataset.wmcRemove);
			ask('Disconnect ' + item.name + '?', 'The app loses access at once. To use it again, connect it again.', 'Disconnect', true).then(function (yes) {
				if (!yes) { return; }
				post('wmc_connection_remove', item).then(function () {
					var body = button.closest('tbody');
					button.closest('tr').remove();
					say('Disconnected');
					if (!body.children.length) { body.closest('table').remove(); $('#wmc-none').hidden = false; }
				}, failed);
			});
			return;
		}
		var on = button.dataset.wmcSignin === '1';
		var sure = on ? Promise.resolve(true) : ask('Switch sign-in off?', 'Apps that signed in stop working until you switch it on again. Apps with a password keep working.', 'Switch off', true);
		sure.then(function (yes) {
			if (yes) { post('wmc_signin_switch', { on: on ? 1 : '' }).then(function () { location.reload(); }, failed); }
		});
	});

	/* ---------- Tools ---------- */

	var tools = $('#wmc-tools');
	if (tools) {
		var rows = $$('.wmc-card', tools);
		var box = function (row) { return $('.wmc-switch', row); };
		var wanted = {
			read: function (row) { return row.dataset.badge === 'read' && row.dataset.default === '1'; },
			everyday: function (row) { return row.dataset.default === '1'; },
			full: function () { return true; }
		};
		var initial = rows.map(function (row) { return box(row).checked; });
		var saving = false;
		var changed = function () { return rows.filter(function (row, i) { return box(row).checked !== initial[i]; }).length; };
		var count = function (list) {
			var sum = { all: 0, on: 0 };
			list.forEach(function (row) {
				var tools = Number(row.dataset.tools);
				sum.all += tools;
				if (box(row).checked) { sum.on += tools; }
			});
			return sum;
		};

		var refresh = function () {
			rows.forEach(function (row) { row.classList.toggle('is-off', !box(row).checked); });
			$$('.wmc-group, .wmc-block', tools).forEach(function (part) {
				var sum = count($$('.wmc-card', part));
				$('.wmc-count', part).textContent = sum.on + '/' + sum.all;
				$('.wmc-count', part).title = sum.on + ' of ' + sum.all + ' tools enabled';
			});
			var all = count(rows);
			$('#wmc-stat-on').textContent = all.on;
			$('#wmc-stat-off').textContent = all.all - all.on;
			$$('[data-wmc-preset]', tools).forEach(function (button) {
				var match = rows.every(function (row) { return box(row).checked === wanted[button.dataset.wmcPreset](row); });
				button.setAttribute('aria-pressed', match ? 'true' : 'false');
			});
			var open = changed();
			$('#wmc-save').hidden = !open;
			$('#wmc-unsaved').textContent = open ? open + (open === 1 ? ' switch' : ' switches') + ' changed, not saved yet' : '';
		};

		/** Asks before powerful switches that are normally off go on. */
		var confirmPowerful = function (list) {
			if (!list.length) { return Promise.resolve(true); }
			var content = el('div');
			content.appendChild(el('p', 'These can change or break anything on the site, and undo does not cover all of it. Have a backup, and switch them off when the work is done.'));
			var names = el('ul');
			list.forEach(function (row) { names.appendChild(el('li', $('label', row).textContent)); });
			content.appendChild(names);
			return ask('Switch on powerful tools?', content, 'Switch on', true);
		};
		var powerful = function (row) { return row.dataset.badge === 'danger' && row.dataset.default === '0'; };

		tools.addEventListener('change', function (event) {
			var row = event.target.closest('.wmc-card');
			if (!row) { return; }
			if (event.target.checked && powerful(row)) {
				event.target.checked = false; // Off until the answer is yes.
				confirmPowerful([row]).then(function (yes) { box(row).checked = yes; refresh(); });
			}
			refresh();
		});

		/** Sets every row of a list; asks first when that switches powerful ones on. */
		var setAll = function (list, want) {
			confirmPowerful(list.filter(function (row) { return want(row) && powerful(row) && !box(row).checked; })).then(function (yes) {
				if (!yes) { return; }
				list.forEach(function (row) { box(row).checked = want(row); });
				refresh();
				say($('#wmc-stat-on').textContent + ' tools enabled');
			});
		};
		tools.addEventListener('click', function (event) {
			var button = event.target.closest('[data-wmc-preset], [data-wmc-all], [data-wmc-set]');
			if (!button) { return; }
			if (button.dataset.wmcPreset) { setAll(rows, wanted[button.dataset.wmcPreset]); return; }
			var on = (button.dataset.wmcAll || button.dataset.wmcSet) === '1';
			// During a search only the rows that are shown change.
			var part = button.dataset.wmcAll ? tools : button.closest('.wmc-block') || button.closest('.wmc-group');
			setAll($$('.wmc-card', part).filter(function (row) { return !row.hidden; }), function () { return on; });
		});

		/* Groups fold. What is open is remembered in this browser. */
		var KEY = 'wmcOpenGroups';
		var folds = $$('.wmc-fold', tools);
		var fold = function (button, open) {
			button.setAttribute('aria-expanded', open ? 'true' : 'false');
			document.getElementById(button.getAttribute('aria-controls')).hidden = !open;
		};
		var isOpen = function (button) { return button.getAttribute('aria-expanded') === 'true'; };
		var saved = null;
		try { saved = JSON.parse(localStorage.getItem(KEY)); } catch (e) { saved = null; }
		if (Array.isArray(saved)) { folds.forEach(function (button) { fold(button, saved.indexOf(button.getAttribute('aria-controls')) >= 0); }); }
		folds.forEach(function (button) {
			button.addEventListener('click', function () {
				fold(button, !isOpen(button));
				if ($('#wmc-search').value) { return; }
				try { localStorage.setItem(KEY, JSON.stringify(folds.filter(isOpen).map(function (one) { return one.getAttribute('aria-controls'); }))); } catch (e) { /* Private window. */ }
			});
		});

		var before = null;
		var filter = function () {
			var words = $('#wmc-search').value.toLowerCase().split(/\s+/).filter(Boolean);
			var any = false;
			if (words.length && !before) { before = folds.map(isOpen); }
			$$('.wmc-group', tools).forEach(function (section) {
				var name = $('.wmc-fold', section).textContent.toLowerCase();
				var sectionHit = false;
				$$('.wmc-block', section).forEach(function (block) {
					var heading = name + ' ' + $('h3', block).textContent.toLowerCase();
					var blockHit = false;
					$$('.wmc-card', block).forEach(function (row) {
						var text = heading + ' ' + row.textContent.toLowerCase();
						var hit = words.every(function (word) { return text.indexOf(word) >= 0; });
						row.hidden = !hit;
						blockHit = blockHit || hit;
					});
					block.hidden = !blockHit;
					sectionHit = sectionHit || blockHit;
				});
				section.hidden = !sectionHit;
				if (words.length && sectionHit) { fold($('.wmc-fold', section), true); }
				any = any || sectionHit;
			});
			if (!words.length && before) {
				folds.forEach(function (button, i) { fold(button, before[i]); });
				before = null;
			}
			$('#wmc-nothing').hidden = any;
		};
		$('#wmc-search').addEventListener('input', filter);
		$('#wmc-search').addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); } });

		tools.addEventListener('submit', function () { saving = true; });
		window.addEventListener('beforeunload', function (event) { if (!saving && changed()) { event.preventDefault(); } });
		refresh();
	}

	/* ---------- Changes and undo ---------- */

	var ACTIONS = { created: 'Created', updated: 'Changed', deleted: 'Deleted' };

	var NOISE = /^(ID|guid|to_ping|pinged|post_date_gmt|post_modified(_gmt)?|post_content_filtered|post_mime_type|comment_count|ping_status|post_password)$/;
	var NAMES = { post_title: 'Title', post_content: 'Content', post_excerpt: 'Excerpt', post_status: 'Status', post_name: 'Address (slug)', post_parent: 'Parent', post_type: 'Type', post_date: 'Date', post_author: 'Author', menu_order: 'Order', comment_status: 'Comments', option_value: 'Value', content: 'Content', term_ids: 'Terms' };

	function describe(list) {
		var content = el('div');
		list.changes.forEach(function (change) {
			content.appendChild(el('h3', (ACTIONS[change.action] || change.action) + ': ' + change.object + (change.undo === 'already undone' ? ' (undone)' : '')));
			var fields = el('dl', null, 'wmc-diff');
			change.fields.forEach(function (field) {
				var blank = function (value) { return value === null || value === ''; };
				if (NOISE.test(field.field) || (blank(field.before) && blank(field.after))) { return; }
				var pair = el('div');
				pair.appendChild(el('dt', NAMES[field.field] || field.field.replace(/^meta:/, 'Field ')));
				var value = el('dd');
				if (field.before !== null) { value.appendChild(el('del', field.before === '' ? '(empty)' : field.before)); }
				if (field.after !== null) { value.appendChild(el('ins', field.after === '' ? '(empty)' : field.after)); }
				pair.appendChild(value);
				fields.appendChild(pair);
			});
			content.appendChild(fields);
		});
		if (list.total > list.changes.length) { content.appendChild(el('p', 'And ' + (list.total - list.changes.length) + ' more.')); }
		return content;
	}

	function undo(callId, force) {
		post('wmc_undo', { call_id: callId, force: force ? 1 : '' }).then(function (result) {
			var parts = [];
			if (result.undone.length) { parts.push('Put back: ' + result.undone.map(function (item) { return item.object; }).join(', ') + '.'); }
			result.failed.concat(result.skipped).forEach(function (item) { parts.push(item.object + ': ' + item.reason); });
			ask(result.undone.length ? 'Undone' : 'Nothing was undone', parts.join(' ')).then(function () { location.reload(); });
		}, function (error) {
			if (error.code !== 'wmc_changed_since') { failed(error); return; }
			ask('Somebody edited this since', error.message + ' You can undo it anyway and lose the newer edit.', 'Undo anyway', true).then(function (yes) { if (yes) { undo(callId, true); } });
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-wmc-changes]');
		if (!button) { return; }
		var callId = button.dataset.wmcChanges;
		button.disabled = true;
		post('wmc_changes', { call_id: callId }).then(function (list) {
			var possible = list.changes.some(function (change) { return change.undo === 'possible'; });
			return ask('What changed', describe(list), possible ? 'Undo' : '').then(function (yes) { if (yes) { undo(callId, false); } });
		}).catch(failed).then(function () { button.disabled = false; });
	});

	/* ---------- Modules ---------- */

	document.addEventListener('submit', function (event) {
		var question = event.target.dataset && event.target.dataset.wmcConfirm;
		if (!question || event.target.dataset.sure) { return; }
		event.preventDefault();
		var form = event.target;
		ask(question, form.dataset.wmcText || '', form.dataset.wmcYes || 'Delete', true).then(function (yes) {
			if (yes) { form.dataset.sure = '1'; form.requestSubmit ? form.requestSubmit() : form.submit(); }
		});
	});
	var run = $('#wmc-images-run');
	if (run) {
		run.addEventListener('click', function () {
			run.disabled = true;
			var text = $('#wmc-images-text');
			text.setAttribute('role', 'status');
			(function next() {
				post('wmc_images', {}).then(function (status) {
					text.textContent = status.done + ' of ' + (status.done + status.remaining) + ' images are done, ' + status.saved + ' saved.';
					if (status.remaining && status.converted_now) { next(); return; }
					run.remove();
				}, function (error) { run.disabled = false; failed(error); });
			}());
		});
	}
	$$('[data-wmc-submit]').forEach(function (input) { input.addEventListener('change', function () { input.form.submit(); }); });
}());
