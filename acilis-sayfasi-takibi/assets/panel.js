/* Günlük çizgi grafiği. Dış kütüphane kullanmaz. */
(function () {
	var kutu = document.getElementById('ast-grafik');
	if (!kutu) { return; }

	var veri = JSON.parse(kutu.getAttribute('data-veri'));
	var NS = 'http://www.w3.org/2000/svg';
	var adet = veri.gunler.length;
	var secili = -1;
	var olcu, isaret, ipucu;

	function rakam(n) { return n.toLocaleString('tr-TR'); }

	function svg(ad, oz, ust) {
		var e = document.createElementNS(NS, ad);
		Object.keys(oz).forEach(function (k) { e.setAttribute(k, oz[k]); });
		if (ust) { ust.appendChild(e); }
		return e;
	}

	function html(ad, metin, ust) {
		var e = document.createElement(ad);
		if (metin) { e.textContent = metin; }
		ust.appendChild(e);
		return e;
	}

	// Eksen adımı 1, 2 veya 5'in katı olur. Ziyaret tam sayı olduğu için en az 1.
	function adimBul(enCok) {
		var ham = Math.max(1, enCok / 4);
		var us = Math.pow(10, Math.floor(Math.log10(ham)));
		var carpan = [1, 2, 5, 10].filter(function (c) { return c * us >= ham; })[0];
		return carpan * us;
	}

	function ciz() {
		var g = kutu.clientWidth, y = kutu.clientHeight;
		if (!g) { return; }
		kutu.textContent = '';

		var enCok = 1;
		veri.seriler.forEach(function (s) { enCok = Math.max(enCok, Math.max.apply(null, s.veri)); });
		var adim = adimBul(enCok);
		var tavan = Math.ceil(enCok / adim) * adim;
		var sol = 16 + rakam(tavan).length * 8, sag = 16, ust = 12, alt = 28;

		olcu = {
			g: g,
			x: function (i) { return sol + (g - sol - sag) * i / (adet - 1); },
			y: function (v) { return y - alt - (y - ust - alt) * v / tavan; },
			sol: sol, sag: sag, ust: ust, taban: y - alt
		};

		var kok = svg('svg', { viewBox: '0 0 ' + g + ' ' + y, 'aria-hidden': 'true' }, kutu);

		for (var v = 0; v <= tavan; v += adim) {
			svg('line', { x1: sol, x2: g - sag, y1: olcu.y(v), y2: olcu.y(v), stroke: v ? '#e1e0d9' : '#c3c2b7', 'stroke-width': 1 }, kok);
			svg('text', { x: sol - 8, y: olcu.y(v) + 4, 'text-anchor': 'end' }, kok).textContent = rakam(v);
		}

		var aralik = Math.max(1, Math.ceil(adet / Math.max(2, Math.floor((g - sol) / 80))));
		for (var i = 0; i < adet; i += aralik) {
			svg('text', {
				x: olcu.x(i), y: y - 8,
				'text-anchor': i === 0 ? 'start' : (i === adet - 1 ? 'end' : 'middle')
			}, kok).textContent = veri.gunler[i][0];
		}

		// Ters sırada çizilir, ilk kaynak (Google organik) en üstte kalır.
		veri.seriler.slice().reverse().forEach(function (s) {
			svg('polyline', {
				points: s.veri.map(function (d, n) { return olcu.x(n).toFixed(1) + ',' + olcu.y(d).toFixed(1); }).join(' '),
				fill: 'none', stroke: s.renk, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round'
			}, kok);
		});

		isaret = svg('g', {}, kok);
		ipucu = html('div', '', kutu);
		ipucu.className = 'ast-ipucu';
		ipucu.setAttribute('role', 'status');
		ipucu.hidden = true;
		if (secili >= 0) { goster(secili); }
	}

	function goster(i) {
		secili = Math.max(0, Math.min(adet - 1, i));
		var x = olcu.x(secili);
		isaret.textContent = '';
		svg('line', { x1: x, x2: x, y1: olcu.ust, y2: olcu.taban, stroke: '#898781', 'stroke-width': 1 }, isaret);

		ipucu.textContent = '';
		html('p', veri.gunler[secili][1], ipucu);
		veri.seriler.forEach(function (s) {
			svg('circle', { cx: x, cy: olcu.y(s.veri[secili]), r: 4, fill: s.renk, stroke: '#fff', 'stroke-width': 2 }, isaret);
			var satir = html('div', '', ipucu);
			html('i', '', satir).style.background = s.renk;
			html('b', rakam(s.veri[secili]), satir);
			html('span', s.ad, satir);
		});
		ipucu.hidden = false;

		var en = ipucu.offsetWidth;
		var konum = x + 14 + en > olcu.g ? x - en - 14 : x + 14;
		ipucu.style.left = Math.max(0, konum) + 'px';
	}

	function gizle() {
		secili = -1;
		if (isaret) { isaret.textContent = ''; ipucu.hidden = true; }
	}

	kutu.tabIndex = 0;
	kutu.setAttribute('role', 'group');
	kutu.setAttribute('aria-label', 'Günlük ziyaret grafiği. Günler arasında sol ve sağ ok tuşlarıyla gezilir. Aynı sayılar aşağıdaki gün gün tablosunda da var.');

	kutu.addEventListener('pointermove', function (e) {
		if (!olcu) { return; }
		var x = e.clientX - kutu.getBoundingClientRect().left;
		goster(Math.round((x - olcu.sol) / (olcu.g - olcu.sol - olcu.sag) * (adet - 1)));
	});
	kutu.addEventListener('pointerleave', gizle);
	kutu.addEventListener('focus', function () { if (olcu && secili < 0) { goster(adet - 1); } });
	kutu.addEventListener('blur', gizle);
	kutu.addEventListener('keydown', function (e) {
		if (!olcu || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) { return; }
		e.preventDefault();
		goster(secili + (e.key === 'ArrowLeft' ? -1 : 1));
	});

	var bekle;
	window.addEventListener('resize', function () {
		clearTimeout(bekle);
		bekle = setTimeout(ciz, 100);
	});
	ciz();
})();
