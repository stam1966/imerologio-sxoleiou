/* Ημερολόγιο Σχολείου – φίλτρα, μηνιαία προβολή. Χωρίς JavaScript φαίνεται η λίστα των προσεχών δράσεων. */
(function () {
  'use strict';
  var MONTHS = ['Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];
  var OF = ['Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
  var DAYS = [['Δευ', 'Δευτέρα'], ['Τρί', 'Τρίτη'], ['Τετ', 'Τετάρτη'], ['Πέμ', 'Πέμπτη'], ['Παρ', 'Παρασκευή'], ['Σάβ', 'Σάββατο'], ['Κυρ', 'Κυριακή']];

  // Η σημερινή ημέρα στην Ελλάδα, όχι της cache ή της συσκευής.
  function today() {
    try { return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Athens', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); } catch (e) { return new Date().toISOString().slice(0, 10); }
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
  function cardsOf(root) { return Array.prototype.slice.call(root.querySelectorAll('.im-card')); }
  var now = today();

  // «Σήμερα», «Αύριο», «Σε 5 ημέρες» για τις δράσεις των επόμενων δύο εβδομάδων.
  function utc(d) { return Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8)); }
  document.querySelectorAll('.im-when').forEach(function (w) {
    var n = Math.round((utc(w.closest('.im-card').dataset.date) - utc(now)) / 864e5);
    if (n < 0 || n > 14) { return; }
    w.textContent = n === 0 ? 'Σήμερα' : n === 1 ? 'Αύριο' : 'Σε ' + n + ' ημέρες';
    if (n < 2) { w.classList.add('im-soon'); }
    w.hidden = false;
  });

  document.querySelectorAll('.im-next').forEach(function (box) {
    var left = +box.dataset.n, shown = 0;
    cardsOf(box).forEach(function (c) { var ok = c.dataset.date >= now && left > 0; c.hidden = !ok; if (ok) { left--; shown++; } });
    box.querySelector('.im-empty').hidden = shown > 0;
  });

  document.querySelectorAll('.im-full').forEach(function (box) {
    var list = box.querySelector('.im-list'), month = box.querySelector('.im-month'), cards = cardsOf(list);
    var toggle = box.querySelector('.im-past-toggle'), empty = box.querySelector('.im-empty'), filters = box.querySelector('.im-filters');
    var more = box.querySelector('.im-more'), groups = list.querySelectorAll('.im-group'), LIMIT = 8;
    var cat = '', past = false, all = false, view = null, picked = '';
    function match(c) { return !cat || c.dataset.cat === cat; }

    function drawList() {
      var before = 0, next = 0, shown = 0;
      cards.forEach(function (c) {
        var old = c.dataset.date < now;
        if (old && match(c)) { before++; }
        if (!old && match(c)) { next++; }
        c.hidden = !match(c) || (old && !past);
        if (!c.hidden) { shown++; }
      });
      // Λίγες στην αρχή, οι υπόλοιπες με ένα κλικ (ποτέ κουμπί για μία ή δύο μόνο).
      if (!all && next > LIMIT + 2) {
        var k = 0;
        cards.forEach(function (c) { if (c.dataset.date >= now && match(c) && ++k > LIMIT) { c.hidden = true; } });
      }
      groups.forEach(function (g) { g.hidden = !g.querySelector('.im-card:not([hidden])'); });
      more.hidden = all || next <= LIMIT + 2;
      more.textContent = 'Όλες οι προσεχείς δράσεις (' + next + ')';
      toggle.hidden = !before;
      toggle.textContent = past ? 'Απόκρυψη προηγούμενων' : 'Προηγούμενες δράσεις (' + before + ')';
      toggle.setAttribute('aria-expanded', String(past));
      empty.hidden = shown > 0;
    }
    toggle.addEventListener('click', function () { past = !past; drawList(); });
    more.addEventListener('click', function () {
      var from = cards.filter(function (c) { return c.dataset.date >= now && match(c) && c.hidden; })[0];
      all = true; drawList();
      if (from) { from.tabIndex = -1; from.focus({ preventScroll: true }); }
    });

    if (filters) {
      filters.hidden = false;
      filters.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) { return; }
        cat = b.dataset.cat; picked = '';
        filters.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
        drawList(); drawMonth();
      });
    }

    var tabs = box.querySelectorAll('[role=tab]');
    box.querySelector('.im-tabs').hidden = false;
    function open(i, focus) {
      tabs.forEach(function (t, k) { t.setAttribute('aria-selected', String(k === i)); t.tabIndex = k === i ? 0 : -1; });
      list.hidden = i !== 0; month.hidden = i !== 1;
      if (i === 1) { drawMonth(); }
      if (focus) { tabs[i].focus(); }
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { open(i); });
      t.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); open(1 - i, true); } });
    });

    /* ---------- μήνας ---------- */
    var first = cards.length && cards[0].dataset.date < now ? cards[0].dataset.date.slice(0, 7) : now.slice(0, 7);
    var last = cards.length && cards[cards.length - 1].dataset.date > now ? cards[cards.length - 1].dataset.date.slice(0, 7) : now.slice(0, 7);
    function shift(ym, n) { var y = +ym.slice(0, 4), m = +ym.slice(5) - 1 + n; y += Math.floor(m / 12); m = ((m % 12) + 12) % 12; return y + '-' + pad(m + 1); }

    function drawMonth(focus) {
      if (month.hidden) { return; }
      view = view || now.slice(0, 7);
      var y = +view.slice(0, 4), m = +view.slice(5) - 1, by = {};
      cards.filter(match).forEach(function (c) { (by[c.dataset.date] = by[c.dataset.date] || []).push(c); });
      month.textContent = '';

      var head = el('div', 'im-mhead'), title = el('h3', '', MONTHS[m] + ' ' + y);
      title.setAttribute('aria-live', 'polite');
      function nav(text, label, step, off) {
        var b = el('button', step ? 'im-arrow' : '', text); b.type = 'button'; b.setAttribute('aria-label', label); b.disabled = off;
        b.addEventListener('click', function () { view = step ? shift(view, step) : now.slice(0, 7); picked = ''; drawMonth(step || 1); });
        return b;
      }
      var prev = nav('‹', 'Προηγούμενος μήνας', -1, view <= first), next = nav('›', 'Επόμενος μήνας', 1, view >= last);
      head.appendChild(title);
      if (view !== now.slice(0, 7)) { head.appendChild(nav('Σήμερα', 'Τρέχων μήνας', 0, false)); }
      head.appendChild(prev); head.appendChild(next); month.appendChild(head);

      var table = el('table', 'im-grid'), tr = el('tr'), thead = el('thead'), body = el('tbody');
      DAYS.forEach(function (d) { var th = el('th', '', d[0]); th.scope = 'col'; th.abbr = d[1]; tr.appendChild(th); });
      thead.appendChild(tr); table.appendChild(thead); table.appendChild(body); month.appendChild(table);
      var skip = (new Date(y, m, 1).getDay() + 6) % 7, days = new Date(y, m + 1, 0).getDate();
      var detail = el('div', 'im-detail');
      for (var i = 0; i < Math.ceil((skip + days) / 7) * 7; i++) {
        if (i % 7 === 0) { tr = el('tr'); body.appendChild(tr); }
        var n = i - skip + 1, td = el('td');
        tr.appendChild(td);
        if (n < 1 || n > days) { td.className = 'im-out'; continue; }
        var iso = view + '-' + pad(n), items = by[iso] || [];
        td.className = (iso === now ? 'im-today' : '') + (i % 7 > 4 ? ' im-we' : '');
        var cell = el(items.length ? 'button' : 'div', 'im-day');
        cell.appendChild(el('span', 'im-num', String(n)));
        items.forEach(function (c) {
          var chip = el('span', 'im-chip', c.querySelector('.im-title').textContent);
          chip.style.setProperty('--c', c.style.getPropertyValue('--c')); cell.appendChild(chip);
        });
        if (items.length) {
          cell.type = 'button';
          cell.setAttribute('aria-pressed', String(iso === picked));
          cell.setAttribute('aria-label', n + ' ' + OF[m] + ': ' + items.map(function (c) { return c.querySelector('.im-title').textContent; }).join(', '));
          cell.addEventListener('click', pick.bind(null, iso, cell));
        }
        td.appendChild(cell);
      }
      month.appendChild(detail);
      fill();
      if (focus) { var b = focus < 0 ? prev : next; (b.disabled ? (focus < 0 ? next : prev) : b).focus(); }

      function pick(day, btn) {
        picked = picked === day ? '' : day;
        body.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === btn && !!picked)); });
        fill();
        if (picked) { detail.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
      }
      function fill() {
        detail.textContent = '';
        var any = false;
        Object.keys(by).sort().forEach(function (d) {
          if (picked ? d !== picked : d.slice(0, 7) !== view) { return; }
          by[d].forEach(function (c) { var k = c.cloneNode(true); k.hidden = false; k.removeAttribute('id'); detail.appendChild(k); any = true; });
        });
        if (!any) { detail.appendChild(el('p', 'im-empty', 'Δεν υπάρχουν δράσεις αυτόν τον μήνα.')); }
      }
    }
    drawList();

    /* ---------- αντιγραφή συνδέσμου συνδρομής ---------- */
    var copy = box.querySelector('.im-copy'), btn = copy.querySelector('button'), field = copy.querySelector('input');
    btn.hidden = false;
    field.addEventListener('focus', function () { field.select(); });
    function said(ok) {
      var t = ok ? 'Αντιγράφηκε' : 'Πατήστε Ctrl+C';
      btn.textContent = t; copy.querySelector('[role=status]').textContent = t;
      setTimeout(function () { btn.textContent = 'Αντιγραφή συνδέσμου'; }, 2500);
    }
    function old() { field.focus(); field.select(); var ok = false; try { ok = document.execCommand('copy'); } catch (e) { ok = false; } said(ok); }
    btn.addEventListener('click', function () {
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(field.value).then(function () { said(true); }, old); } else { old(); }
    });
  });
})();
