/* EL Build Access: save a member's module answers to their account, and award the badge. */
(function () {
	'use strict';
	var C = window.ELBA;
	var R = document.getElementById('elt');
	if (!C || !R) { return; }

	var K = 'elt:' + C.slug + ':';
	var F = [].slice.call(R.querySelectorAll('[data-k]'));
	/* Reminder emails link to #elba-wk: give the first weekly check-in that id now and scroll to it. */
	(function () {
		var w1 = R.querySelector('[data-k="wk1"]');
		if (!w1) { return; }
		if (!w1.id) { w1.id = 'elba-wk'; }
		if (location.hash === '#elba-wk') { setTimeout(function () { w1.scrollIntoView({ block: 'center' }); }, 0); }
	})();
	var done = C.done, committed = C.committed;
	var timer = null, inflight = false, again = false;

	function val(e) { return e.type === 'checkbox' ? (e.checked ? '1' : '0') : e.value; }
	function setVal(e, v) { if (e.type === 'checkbox') { e.checked = v === '1'; } else { e.value = v; } }
	function local(k, v) { try { localStorage.setItem(K + k, v); } catch (x) {} }
	var extra = [], pending = false;
	/* While the member hasn't said whether to keep a guest's answers, those are never sent. */
	function all() { var o = {}; F.forEach(function (e) { if (!pending || extra.indexOf(e) < 0) { o[e.dataset.k] = val(e); } }); return o; }

	/* 1. The account wins. Answers already in this browser that the account doesn't have are
	      sent up only if this member typed them; answers from a guest session need a yes first. */
	var saved = C.saved || {}, push = !C.visited;
	var G = window.ELB_GUARD || {}, mine = String(G.prev || '') === String(C.uid);
	F.forEach(function (e) {
		var k = e.dataset.k;
		if (Object.prototype.hasOwnProperty.call(saved, k)) {
			setVal(e, saved[k]);
			local(k, saved[k]);
		} else if (val(e) !== '' && val(e) !== '0') {
			extra.push(e);
		}
	});
	var ask = extra.length > 0 && !mine;
	pending = ask;
	if (extra.length && mine) { push = true; }

	/* 2. The kit says answers stay in this browser; for members they don't. */
	[].slice.call(R.querySelectorAll('#elt-reflect p')).forEach(function (p) {
		if (p.textContent.indexOf('saved only in this browser') > -1) {
			p.innerHTML = p.innerHTML.replace(/Your answers are saved only in this browser\.?/, 'Your answers are saved to your account, so they follow you to any device.');
		}
	});

	/* 3. Save status, beside the Reflect heading. */
	var pill = document.createElement('span');
	pill.className = 'elba-saved';
	pill.setAttribute('role', 'status');
	var rh = R.querySelector('#elt-reflect h2');
	if (rh) { rh.appendChild(pill); }
	/* The same status floats at the bottom of the screen, so it shows wherever the member is working. */
	var toast = document.createElement('div');
	toast.className = 'elba-toast';
	toast.setAttribute('aria-hidden', 'true');
	document.body.appendChild(toast);
	var hide = null;
	function say(t, cls) {
		pill.textContent = t; pill.className = 'elba-saved' + (cls ? ' ' + cls : '');
		toast.textContent = (cls === 'ok' ? '✓ ' : '') + t;
		toast.className = 'elba-toast on' + (cls ? ' ' + cls : '');
		clearTimeout(hide);
		if (cls === 'ok') { hide = setTimeout(function () { toast.className = 'elba-toast ok'; }, 2200); }
	}

	function post(url, body, keep) {
		return fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: !!keep,
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.nonce },
			body: JSON.stringify(body)
		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw j; } return j; }); });
	}

	var tries = 0;
	function save(keep) {
		if (inflight && !keep) { again = true; return; }
		inflight = true;
		say('Saving…');
		post(C.rest, { f: all() }, keep).then(function (j) {
			tries = 0;
			say('Saved to your account', 'ok');
			if (j && typeof j.badges === 'number') { C.badges = j.badges; strip(); }
			if (j && j.awarded && !done) {
				done = today(); update();
				card.classList.add('elba-pop');
			}
		}).catch(function (e) {
			var code = e && e.code ? String(e.code) : '';
			if (/nonce|forbidden|not_logged_in/.test(code)) {
				say('Not saved: your session expired. Reload the page (your answers are kept in this browser).', 'err');
			} else if (tries < 2) {
				tries++;
				say('Retrying…');
				again = true;
			} else {
				say('Not saved: check your connection', 'err');
			}
		}).then(function () {
			inflight = false;
			if (again) { again = false; setTimeout(save, tries ? 2000 : 0); }
		});
	}
	function soon() { clearTimeout(timer); timer = setTimeout(save, 900); update(); }

	F.forEach(function (e) { e.addEventListener(e.type === 'checkbox' ? 'change' : 'input', soon); });
	var clr = R.querySelector('#elt-clear');
	if (clr) { clr.addEventListener('click', function () { setTimeout(soon, 0); }); }
	window.addEventListener('pagehide', function () { if (timer) { clearTimeout(timer); save(true); } });

	/* 4. Journey strip at the top of the module. */
	var bar = document.createElement('div');
	bar.className = 'elba-strip';
	function strip() {
		var pct = Math.round(100 * C.badges / C.total);
		bar.innerHTML = '<span class="elba-strip-l">Your journey</span>' +
			'<span class="elba-strip-m"><span style="width:' + pct + '%"></span></span>' +
			'<span class="elba-strip-n">' + C.badges + ' of ' + C.total + ' badges</span>' +
			'<a href="' + C.dash + '">Dashboard →</a>';
	}
	strip();
	R.insertBefore(bar, R.firstChild);

	/* 5. Completion card after Step 4. */
	var card = document.createElement('section');
	card.className = 'elt-step elba-finish';
	card.id = 'elba-finish';
	var act = R.querySelector('#elt-act');

	/* 5b. Step 5: the module test, open whenever the member is ready (0.7.0). */
	var tcard = document.createElement('section');
	tcard.className = 'elt-step elba-test-step';
	tcard.id = 'elba-test';
	function testOpen() { return !!(C.test && C.test.available); }
	function tested() { return !!(C.test && C.test.tested); }
	function art(stage, wk) { var t = tested() ? 1 : 0; return stage === 'mid' ? C.art.mid[wk][t] : C.art[stage][t]; }
	// Order: Step 4, Step 5 (when the test is open to this member), then the commit/badge box.
	if (act && act.parentNode) {
		var after = act;
		if (testOpen()) { act.parentNode.insertBefore(tcard, act.nextSibling); after = tcard; }
		act.parentNode.insertBefore(card, after.nextSibling);
	}
	if (testOpen() && tcard.parentNode) {
		var nav = R.querySelector('.elt-steps');
		if (nav && !nav.querySelector('a[href="#elba-test"]')) {
			var a5 = document.createElement('a');
			a5.href = '#elba-test';
			a5.innerHTML = '<b>5</b>Test yourself';
			nav.appendChild(a5);
			nav.classList.add('elba-steps5'); // five tighter columns on one line (elb.css)
		}
	}

	function counts() {
		var q = 0, ex = 0;
		F.forEach(function (e) {
			var k = e.dataset.k;
			if (/^q\d+$/.test(k) && e.value.trim() !== '') { q++; }
			if (/^ex\d+$/.test(k) && e.checked) { ex++; }
		});
		var wk = 0;
		F.forEach(function (e) { if (/^wk\d+$/.test(e.dataset.k) && e.checked) { wk++; } });
		return { q: q, ex: ex, wk: wk };
	}
	function item(ok, text, href) {
		return '<li class="' + (ok ? 'ok' : '') + '"><span class="elba-tick" aria-hidden="true">' + (ok ? '✓' : '') + '</span>' +
			(href && !ok ? '<a href="' + href + '">' + text + '</a>' : text) + '</li>';
	}
	/* The share panel (elba-share.js) lives in the card body; keep the same node across re-renders. */
	var sharePanel = document.createElement('div');
	sharePanel.id = 'elba-share-' + C.slug;
	sharePanel.hidden = true;
	function update() {
		render(); wirePrint(card);
		var body = card.querySelector('.elba-finish-body');
		if (body && done && window.ELBA_SHARE) { body.insertBefore(sharePanel, card.querySelector('.elba-print').nextSibling); }
	}
	function render() {
		if (!card.parentNode) { return; }
		var c = counts(), ready = c.q >= C.needQ && c.ex >= C.needEx;
		if (done) {
			card.innerHTML = '<div class="elba-finish-art">' + art('on') + '</div><div class="elba-finish-body">' +
				'<p class="elt-eyebrow">' + (tested() ? 'Badge earned · all three stars' : 'Badge earned') + '</p><h2>' + esc(C.name) + ': complete</h2>' +
				'<p>You earned this badge on ' + esc(done) + '. Keep working your punchlist; your answers stay here whenever you want to look back.</p>' +
				starHint() + actionRow('Undo badge', 'Not finished after all? Undo the badge') + '</div>';
			card.querySelector('.elba-undo').onclick = function () { mark(true); };
			return;
		}
		if (committed) {
			var wk = Math.min(c.wk, C.needWk);
			var wkEl = R.querySelector('[data-k="wk1"]');
			card.innerHTML = '<div class="elba-finish-art">' + art('mid', wk) + '</div><div class="elba-finish-body">' +
				'<p class="elt-eyebrow">Committed</p><h2>' + esc(C.name) + ': now live it</h2>' +
				'<p>You committed on ' + esc(committed) + '. The badge lands as soon as you\'ve ticked every weekly check-in, at your own pace:</p>' +
				'<ul class="elba-reqs">' +
				item(wk >= C.needWk, 'Tick all ' + C.needWk + ' weekly check-ins (' + wk + ' of ' + C.needWk + ')', wkEl ? '#elba-wk' : '') +
				(C.verified ? '' : item(false, 'Confirm your email (<a href="' + C.resend + '">resend the link</a>)', '')) +
				'</ul>' +
				starHint() +
				(C.remind ? '' : '<p class="elba-remind-hint">Want a nudge each week? <a href="' + C.remindUrl + '">Help me stay on track</a></p>') +
				actionRow('Undo', 'Not ready after all? Undo the commitment') + '</div>';
			if (wkEl && !wkEl.id) { wkEl.id = 'elba-wk'; }
			card.querySelector('.elba-undo').onclick = function () { mark(true); };
			return;
		}
		card.innerHTML = '<div class="elba-finish-art">' + art('off') + '</div><div class="elba-finish-body">' +
			'<p class="elt-eyebrow">Commit to it</p><h2>Finish ' + esc(C.name) + '</h2>' +
			'<ul class="elba-reqs">' +
			item(c.q >= C.needQ, 'Answer all ' + C.needQ + ' reflection questions (' + Math.min(c.q, C.needQ) + ' of ' + C.needQ + ')', '#elt-reflect') +
			item(c.ex >= C.needEx, 'Pick at least ' + C.needEx + ' actions for the next 30 days (' + Math.min(c.ex, C.needEx) + ' of ' + C.needEx + ')', '#elt-act') +
			'</ul>' +
			'<p class="elba-finish-btns"><button type="button" class="elba-btn elba-mark' + (ready ? '' : ' elba-wait') + '"' + (ready ? '' : ' aria-disabled="true"') + '>Mark ' + esc(C.name) + ' complete</button>' +
			'<span class="elba-finish-note">' + (ready ? 'Ready when you are. The badge follows once you\'ve ticked the ' + C.needWk + ' weekly check-ins.' : 'Your answers save as you go. You can commit when both are done.') + '</span></p>' +
			starHint() + printLine() + '</div>';
		var b = card.querySelector('.elba-mark');
		b.onclick = ready ? function () { mark(false); } : function () { nudge(c); };
	}
	/* A line pointing at the test star, wherever the member is. */
	function starHint() {
		if (!testOpen()) { return ''; }
		if (tested()) { return '<p class="elba-star-hint">★ Test passed on ' + esc(C.test.tested) + '.</p>'; }
		return '<p class="elba-star-hint">★ One star is for passing the test. <a href="#elba-test">Take it in Step 5</a> whenever you\'re ready.</p>';
	}
	/* Printable Progress Tracker, or the Badge Report once the module is complete. */
	function complete() { return !!done && (tested() || !testOpen()); }
	/* Committed or earned: every action on one row of buttons (stacked on phones). */
	function actionRow(undo, undoTitle) {
		return '<p class="elba-finish-btns elba-menu elba-print elba-row">' +
			(C.next ? '<a class="elba-btn" href="' + C.next.url + '">Next: ' + esc(C.next.name) + ' →</a>' : '') +
			(done && window.ELBA_SHARE ? '<a href="#" class="elba-mbtn elba-mbtn-share elba-share-go" data-what="' + esc(C.slug) + '" title="Make a badge image to share">Share badge</a>' : '') +
			'<a href="' + esc(C.print) + '" class="elba-mbtn elba-print-go" title="' + (complete() ? 'Print your badge report' : 'Print your progress tracker') + '">' + (complete() ? 'Print badge report' : 'Print tracker') + '</a>' +
			'<a href="' + esc(C.printAll) + '" class="elba-mbtn" target="_blank" rel="noopener" title="Print your curriculum report">Curriculum report</a>' +
			'<a class="elba-mbtn" href="' + C.dash + '" title="See all your badges">All badges</a>' +
			'<button type="button" class="elba-undo elba-mbtn elba-mbtn-quiet" title="' + undoTitle + '">' + undo + '</button></p>';
	}
	function printLine() {
		return '<p class="elba-print elba-menu">' +
			'<a href="' + esc(C.print) + '" class="elba-mbtn elba-print-go">' + (complete() ? 'Print your badge report' : 'Print your progress tracker') + '</a>' +
			'<a href="' + esc(C.printAll) + '" class="elba-mbtn" target="_blank" rel="noopener">Curriculum report</a>' +
			(done && window.ELBA_SHARE ? '<a href="#" class="elba-mbtn elba-share-go" data-what="' + esc(C.slug) + '">Share your badge</a>' : '') + '</p>';
	}
	function wirePrint(el) {
		var a = el.querySelector('.elba-print-go');
		if (!a) { return; }
		a.onclick = function (e) {
			e.preventDefault();
			// Open the tab now (so it isn't blocked), save the latest answers, then load the report.
			var w = window.open('', '_blank');
			var go = function () { if (w) { w.location.href = C.print; } else { location.href = C.print; } };
			post(C.rest, { f: all() }).then(go, go);
		};
	}
	function renderTest() {
		if (!tcard.parentNode) { return; }
		var T = C.test;
		tcard.classList.remove('elba-testing');
		var body;
		if (T.tested) {
			body = '<p><strong>Passed on ' + esc(T.tested) + (T.best != null ? ', with ' + T.best + ' of ' + T.ask : '') + '.</strong> That\'s the Tested star for ' + esc(C.name) + '.</p>';
		} else if (T.retryAt && Date.now() / 1000 < T.retryAt) {
			body = '<p class="elba-test-wait">Your last try scored ' + T.lastScore + ' of ' + T.ask + '; you need ' + T.pass + '. You can take the test again from ' + esc(T.retry) + ', with a fresh set of questions.</p>';
		} else {
			body = '<p>' + T.ask + ' questions drawn from this module and its episode, ' + T.pass + ' right to pass. It isn\'t timed, and you can take it whenever you\'re ready, before or after you earn the badge. Passing adds the Tested star.</p>' +
				'<p class="elba-finish-btns"><button type="button" class="elba-btn elba-test-go">Take the test</button></p>';
		}
		tcard.innerHTML = '<p class="elt-eyebrow">Step 5</p><h2>Test yourself</h2>' + body;
		var go = tcard.querySelector('.elba-test-go');
		if (go) { go.onclick = startTest; }
	}
	function startTest() {
		var b = tcard.querySelector('.elba-test-go');
		if (b) { b.disabled = true; b.textContent = 'Loading…'; }
		post(C.testRest + '/start', {}).then(function (j) {
			var qs = j.questions || [];
			tcard.classList.add('elba-testing');
			tcard.innerHTML = '<div class="elba-test"><p class="elt-eyebrow">Step 5 · ' + esc(C.name) + ' test</p><h2>' + qs.length + ' questions</h2>' +
				'<p>Choose one answer for each. ' + j.pass + ' right to pass.</p><form class="elba-test-form">' +
				qs.map(function (q, i) {
					return '<fieldset class="elba-q"><legend><span class="elba-q-n">' + (i + 1) + '</span><span class="elba-q-t">' + esc(q.q) + '</span></legend>' +
						q.options.map(function (o, k) {
							return '<label><input type="radio" name="q' + q.id + '" value="' + k + '" required> <span>' + esc(o) + '</span></label>';
						}).join('') + '</fieldset>';
				}).join('') +
				'<p class="elba-finish-btns"><button type="submit" class="elba-btn">Submit my answers</button>' +
				'<button type="button" class="elba-link elba-test-cancel">Cancel</button></p></form></div>';
			tcard.scrollIntoView({ behavior: 'smooth', block: 'start' });
			tcard.querySelector('.elba-test-cancel').onclick = function () { renderTest(); };
			tcard.querySelector('form').onsubmit = function (e) {
				e.preventDefault();
				var answers = {};
				qs.forEach(function (q) {
					var c = tcard.querySelector('input[name="q' + q.id + '"]:checked');
					if (c) { answers[q.id] = parseInt(c.value, 10); }
				});
				var sb = tcard.querySelector('button[type="submit"]');
				sb.disabled = true; sb.textContent = 'Checking…';
				post(C.testRest + '/submit', { answers: answers }).then(showResult).catch(function (e2) {
					say((e2 && e2.message) || 'Something went wrong. Try again.', 'err');
					sb.disabled = false; sb.textContent = 'Submit my answers';
				});
			};
		}).catch(function (e) {
			say((e && e.message) || 'The test couldn\'t start. Try again.', 'err');
			renderTest();
		});
	}
	function showResult(j) {
		C.test = j.test;
		if (j.passed) {
			renderTest(); update();
			tcard.classList.add('elba-pop'); card.classList.add('elba-pop');
			card.scrollIntoView({ behavior: 'smooth', block: 'center' });
			say('Test passed: ' + j.score + ' of ' + j.total + '. Tested star earned.', 'ok');
			return;
		}
		tcard.innerHTML = '<div class="elba-test"><p class="elt-eyebrow">Not this time</p><h2>' + j.score + ' of ' + j.total + '</h2>' +
			'<p>You need ' + j.test.pass + ' to pass. These are the questions to revisit in the module and the episode:</p>' +
			'<ul class="elba-missed">' + j.missed.map(function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>' +
			'<p>You can take the test again from ' + esc(j.test.retry) + '. You\'ll get a fresh set of questions.</p>' +
			'<p class="elba-finish-btns"><button type="button" class="elba-btn elba-test-back">Back to the module</button></p></div>';
		tcard.scrollIntoView({ behavior: 'smooth', block: 'start' });
		tcard.querySelector('.elba-test-back').onclick = function () { renderTest(); };
	}
	function mark(undo) {
		var b = card.querySelector('button');
		if (b) { b.disabled = true; }
		clearTimeout(timer);
		post(C.rest, { f: all() }).then(function () {
			return post(C.rest + '/complete', undo ? { undo: 1 } : {});
		}).then(function (j) {
			C.badges = j.badges;
			var st = (j && j.status) || {};
			if (undo) { done = ''; committed = ''; }
			else {
				committed = committed || today();
				if (st.done && !done) { done = today(); }
			}
			strip(); update();
			if (!undo) { card.classList.add('elba-pop'); card.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
		}).catch(function (e) {
			say((e && e.message) || 'Something went wrong. Try again.', 'err');
			update();
		});
	}
	/* Clicking the button early takes the member to what is still missing. */
	function nudge(c) {
		var to = null;
		if (c.q < C.needQ) {
			F.some(function (e) { if (/^q\d+$/.test(e.dataset.k) && e.value.trim() === '') { to = e; return true; } return false; });
		} else {
			to = R.querySelector('#elt-ex') || R.querySelector('#elt-act');
		}
		var n = card.querySelector('.elba-finish-note');
		if (n) {
			n.textContent = c.q < C.needQ
				? 'Answer the reflection questions first: ' + c.q + ' of ' + C.needQ + ' done. Taking you there…'
				: 'Pick at least ' + C.needEx + ' actions first: ' + c.ex + ' of ' + C.needEx + ' picked.';
			n.className = 'elba-finish-note err';
		}
		if (to) {
			setTimeout(function () {
				to.scrollIntoView({ behavior: 'smooth', block: 'center' });
				try { to.focus({ preventScroll: true }); } catch (x) {}
			}, 900);
		}
	}
	function today() { return new Date().toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }); }
	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

	/* 6. Answers found in this browser from before signing in: keep them, or start clean. */
	function offer() {
		var box = document.createElement('div');
		box.className = 'elba-keep';
		box.setAttribute('role', 'alert');
		box.innerHTML = '<p><strong>Keep the answers already in this browser?</strong> ' +
			'This browser has ' + extra.length + ' answer' + (extra.length === 1 ? '' : 's') + ' for ' + esc(C.name) +
			' that ' + (extra.length === 1 ? 'isn\'t' : 'aren\'t') + ' in your account.</p>' +
			'<p class="elba-keep-btns"><button type="button" class="elba-btn elba-keep-yes">Yes, keep them</button>' +
			'<button type="button" class="elba-btn elba-btn-ghost elba-keep-no">Discard</button></p>';
		R.insertBefore(box, bar.nextSibling);
		box.querySelector('.elba-keep-yes').onclick = function () {
			box.parentNode.removeChild(box);
			pending = false;
			save(); update();
		};
		box.querySelector('.elba-keep-no').onclick = function () {
			extra.forEach(function (e) { try { localStorage.removeItem(K + e.dataset.k); } catch (x) {} });
			if (C.visited) { location.reload(); return; }
			// Record the visit with only what the account already had, then reload clean.
			var f = {};
			Object.keys(saved).forEach(function (k) { f[k] = saved[k]; });
			post(C.rest, { f: f }).then(function () { location.reload(); }, function () { location.reload(); });
		};
	}

	update();
	renderTest();
	if (location.hash === '#elba-test' && tcard.parentNode) { setTimeout(function () { tcard.scrollIntoView({ block: 'start' }); }, 0); }
	if (ask) { offer(); } else if (push) { save(); }
}());
