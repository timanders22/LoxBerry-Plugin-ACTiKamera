/* Betrachter im Reiter Aufnahmen: Einzelbild, Bildserie, Livebild. Ohne dieses Skript oeffnen die Links die Dateien selbst. */
(function () {
	'use strict';
	var d = document.getElementById('ac-medien');
	if (!d || typeof d.showModal !== 'function') { return; }
	var $ = function (n) { return d.querySelector('[data-m=' + n + ']'); };
	var bild = $('bild'), schieber = $('schieber'), lauf = $('lauf');
	var liste = [], platz = 0, nummern = [], nr = 0, takt = 1000, uhr = 0, ende = 0, runde = 0, unten = null, was = '';

	function zahlen(t) {
		var aus = [];
		(t || '').split(',').forEach(function (x) {
			var m = /^(\d+)(?:-(\d+))?$/.exec(x), i;
			if (m) { for (i = +m[1]; i <= +(m[2] || m[1]); i++) { aus.push(i); } }
		});
		return aus;
	}

	function halt() {
		clearTimeout(uhr);
		uhr = 0;
		runde++;
		lauf.textContent = lauf.getAttribute('data-an');
		lauf.setAttribute('aria-pressed', 'false');
	}

	function adresse(i) { return liste[platz].getAttribute('href').replace(/([?&]nr=)\d+/, '$1' + nummern[i]); }

	function zeige(u) {
		$('fehler').hidden = true;
		bild.hidden = false;
		bild.src = u;
		$('original').href = u;
	}

	function serienbild(i) {
		nr = Math.max(0, Math.min(nummern.length - 1, i));
		schieber.value = nr + 1;
		$('stand').textContent = (nr + 1) + ' / ' + nummern.length;
		zeige(adresse(nr));
	}

	function weiter() {
		var ab = Date.now(), naechste = new Image(), ziel = nr + 1, da = false, meine = runde;
		if (nr >= nummern.length - 1) { halt(); return; }
		function dann(gut) {
			if (da || !uhr || meine !== runde) { return; }
			da = true;
			clearTimeout(uhr);
			uhr = setTimeout(function () {
				if (gut) { serienbild(ziel); } else { nr = ziel; }
				weiter();
			}, Math.max(0, takt - (Date.now() - ab)));
		}
		naechste.onload = function () { dann(true); };
		naechste.onerror = function () { dann(false); };
		uhr = setTimeout(function () { dann(false); }, 15000);
		naechste.src = adresse(ziel);
	}

	function start() {
		if (nr >= nummern.length - 1) { serienbild(0); }
		lauf.textContent = lauf.getAttribute('data-aus');
		lauf.setAttribute('aria-pressed', 'true');
		uhr = 1;
		weiter();
	}

	function oeffne(a) {
		var s = a.getAttribute('data-anlass-farbe');
		halt();
		clearTimeout(ende);
		was = a.getAttribute('data-ac');
		liste = was === 'live' ? [a] : Array.prototype.slice.call(document.querySelectorAll('#tab-shots a[data-gruppe="' + a.getAttribute('data-gruppe') + '"]'));
		platz = liste.indexOf(a);
		$('titel').textContent = a.getAttribute('data-titel') || '';
		$('info').textContent = a.getAttribute('data-info') || '';
		$('anlass').textContent = a.getAttribute('data-anlass') || '';
		$('anlass').className = 'ac-schild ac-f' + s;
		$('anlass').hidden = !a.getAttribute('data-anlass');
		$('serie').hidden = was !== 'serie';
		$('neuer').hidden = $('aelter').hidden = $('original').hidden = was === 'live';
		$('neuer').disabled = platz < 1;
		$('aelter').disabled = platz >= liste.length - 1;
		if (!d.open) { d.showModal(); }
		if (was === 'serie') {
			nummern = zahlen(a.getAttribute('data-nr'));
			takt = Math.max(100, Math.min(3000, +a.getAttribute('data-takt') || 1000));
			schieber.max = Math.max(1, nummern.length);
			serienbild(0);
		} else {
			nummern = [];
			zeige(a.getAttribute('href'));
			if (was === 'live') {
				ende = setTimeout(function () { melde(a.getAttribute('data-ende')); }, 120000);
			}
		}
	}

	function melde(t) {
		halt();
		bild.hidden = true;
		bild.removeAttribute('src');
		$('fehler').textContent = t;
		$('fehler').hidden = false;
	}

	function gehe(n) { if (was !== 'live' && liste[platz + n]) { oeffne(liste[platz + n]); } }

	document.getElementById('tab-shots').addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a[data-ac]') : null;
		if (!a || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) { return; }
		e.preventDefault();
		oeffne(a);
	});
	bild.addEventListener('error', function () {
		if (bild.getAttribute('src')) { melde($('fehler').getAttribute(was === 'live' ? 'data-live' : 'data-bild')); }
	});
	$('neuer').addEventListener('click', function () { gehe(-1); });
	$('aelter').addEventListener('click', function () { gehe(1); });
	$('zu').addEventListener('click', function () { d.close(); });
	$('zurueck').addEventListener('click', function () { halt(); serienbild(nr - 1); });
	$('vor').addEventListener('click', function () { halt(); serienbild(nr + 1); });
	lauf.addEventListener('click', function () { if (uhr) { halt(); } else { start(); } });
	schieber.addEventListener('input', function () { halt(); serienbild(schieber.value - 1); });
	d.addEventListener('pointerdown', function (e) { unten = e.target; });
	d.addEventListener('click', function (e) { if (e.target === d && unten === d) { d.close(); } });
	d.addEventListener('close', function () {
		halt();
		clearTimeout(ende);
		bild.removeAttribute('src');
	});
	document.addEventListener('keydown', function (e) {
		var n = e.key === 'ArrowLeft' ? -1 : (e.key === 'ArrowRight' ? 1 : 0);
		if (!n || !d.open || e.target === schieber || e.ctrlKey || e.metaKey || e.altKey) { return; }
		e.preventDefault();
		if (was === 'serie') { halt(); serienbild(nr + n); } else { gehe(n); }
	});
	document.addEventListener('visibilitychange', function () { if (document.hidden && d.open && was === 'live') { d.close(); } });

	var x0 = null, y0 = 0;
	bild.addEventListener('pointerdown', function (e) { if (e.isPrimary) { x0 = e.clientX; y0 = e.clientY; } });
	window.addEventListener('pointerup', function (e) {
		var dx, dy;
		if (x0 === null || !e.isPrimary) { return; }
		dx = e.clientX - x0;
		dy = e.clientY - y0;
		x0 = null;
		if (Math.abs(dx) > 50 && Math.abs(dx) > 2 * Math.abs(dy)) { gehe(dx > 0 ? -1 : 1); }
	});
	window.addEventListener('pointercancel', function () { x0 = null; });
	bild.addEventListener('dragstart', function (e) { e.preventDefault(); });
})();
