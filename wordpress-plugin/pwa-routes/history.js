/* Sales History: houses that bought, one colour per season, on one map. */
(function () {
	'use strict';
	var C = window.SSH || {};
	var $ = function (s) { return document.querySelector(s); };
	var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var COLORS = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#db2777', '#0891b2', '#dc2626', '#65a30d'];
	var map = L.map('ssh-map', { preferCanvas: true }).setView([41.598, -72.878], 13);
	L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
	var layer = L.layerGroup().addTo(map);
	var data = {}; // season id -> points [lat, lng, count]

	var list = $('#ssh-seasons');
	list.innerHTML = C.seasons.map(function (s, i) {
		return '<li><label><input type="checkbox" value="' + s.id + '"' + (s.orders ? '' : ' disabled') + '> <i class="ssh-dot" style="background:' + COLORS[i % COLORS.length] + '"></i> ' +
			esc(s.label) + ' <span class="ssr-muted">(' + s.orders + ' orders)</span></label></li>';
	}).join('');
	var colorOf = {};
	C.seasons.forEach(function (s, i) { colorOf[s.id] = COLORS[i % COLORS.length]; });

	function ticked() { return Array.prototype.map.call(list.querySelectorAll('input:checked'), function (x) { return +x.value; }); }

	function draw() {
		layer.clearLayers();
		var on = ticked(), only = $('#ssh-repeat').checked;
		// How many ticked seasons each house bought in.
		var seasonsAt = {};
		on.forEach(function (id) { (data[id] || []).forEach(function (p) { var k = p[0] + ',' + p[1]; (seasonsAt[k] = seasonsAt[k] || {})[id] = true; }); });
		var shown = 0, repeat = 0;
		Object.keys(seasonsAt).forEach(function (k) { if (Object.keys(seasonsAt[k]).length > 1) { repeat++; } });
		on.forEach(function (id) {
			(data[id] || []).forEach(function (p) {
				var multi = Object.keys(seasonsAt[p[0] + ',' + p[1]]).length > 1;
				if (only && !multi) { return; }
				shown++;
				L.circleMarker([p[0], p[1]], { radius: multi ? 6 : 4, color: multi ? '#111' : '#fff', weight: multi ? 2 : 1, fillColor: colorOf[id], fillOpacity: 0.85, interactive: false }).addTo(layer);
			});
		});
		$('#ssh-stats').innerHTML = on.length ? Object.keys(seasonsAt).length + ' houses bought in the ticked seasons; ' + repeat + ' of them in more than one (ringed in black).' : '';
	}

	list.onchange = function (e) {
		var id = +e.target.value;
		if (!e.target.checked || data[id]) { draw(); return; }
		e.target.disabled = true;
		fetch(C.api + '?season_id=' + id, { headers: { 'X-WP-Nonce': C.nonce }, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { data[id] = j.points || []; e.target.disabled = false; draw(); })
			.catch(function () { e.target.disabled = false; e.target.checked = false; });
	};
	$('#ssh-repeat').onchange = draw;
})();
