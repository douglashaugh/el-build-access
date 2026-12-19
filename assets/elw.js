/* What's New: show the "New" badge and menu dots until this visitor has seen the latest note. */
(function () {
	'use strict';
	var KEY = 'elw:seen';
	var C = window.ELW || {};
	var now = Date.now() / 1000;
	var seen = 0;
	try { seen = parseInt(localStorage.getItem(KEY), 10) || 0; } catch (x) {}

	function ready(fn) { if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); } }

	ready(function () {
		var list = document.querySelector('.elw[data-elw-latest]');

		if (list) {
			/* On What's New: mark notes the visitor hasn't seen, then count everything as seen. */
			[].slice.call(list.querySelectorAll('.elw-note')).forEach(function (n) {
				var t = parseInt(n.getAttribute('data-elw-time'), 10) || 0;
				if (seen && t > seen) { var u = n.querySelector('.elw-unseen'); if (u) { u.hidden = false; } }
			});
			var latest = parseInt(list.getAttribute('data-elw-latest'), 10) || 0;
			try { if (latest > seen) { localStorage.setItem(KEY, String(latest)); } } catch (x) {}
			return;
		}

		/* The badge, wherever the shortcode put it. */
		[].slice.call(document.querySelectorAll('.elw-badge')).forEach(function (b) {
			var t = parseInt(b.getAttribute('data-elw-time'), 10) || 0;
			var until = parseInt(b.getAttribute('data-elw-until'), 10) || 0;
			if (t > seen && now < until) { b.hidden = false; }
		});

		/* A dot on menu links to What's New. */
		if (C.page && C.time > seen && now < C.until) {
			[].slice.call(document.querySelectorAll('nav a[href], .fusion-menu a[href], .menu a[href]')).forEach(function (a) {
				var path = a.pathname.replace(/\/$/, '');
				if (path === C.page && a.hostname === location.hostname) { a.classList.add('elw-has-new'); }
			});
		}
	});
}());

/* Help guides: build the "In this guide" list from the section headings. */
(function () {
	'use strict';
	function go() {
		var toc = document.querySelector('.el-guide-toc');
		if (!toc) { return; }
		var secs = [].slice.call(document.querySelectorAll('.el-guide-sec[id] > h2'));
		if (!secs.length) { toc.hidden = true; return; }
		var h = '<p>In this guide</p><ol>';
		secs.forEach(function (s) {
			var t = s.cloneNode(true), n = t.querySelector('.el-guide-n');
			if (n) { n.parentNode.removeChild(n); }
			h += '<li><a href="#' + s.parentNode.id + '">' + t.textContent.trim().replace(/</g, '&lt;') + '</a></li>';
		});
		toc.innerHTML = h + '</ol>';
	}
	if (document.readyState !== 'loading') { go(); } else { document.addEventListener('DOMContentLoaded', go); }
}());
