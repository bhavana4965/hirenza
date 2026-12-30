/*
 * Hirenza table filters.
 * Any <table data-hz-filter='{"search":"Search…","cols":["Status",{"col":"Recruiters","mode":"multi"}]}'>
 * gets a toolbar with a search box and a multi-select checkbox dropdown per listed column.
 *   cols: header label (case-insensitive, prefix match) or {col, label, mode}
 *   mode: "auto" (default: first badge, else bold text, else cell text), "text" (bold text / text without badges), "multi" (every badge in the cell)
 * A cell can override its value with data-filter-value="...".
 */
(function () {
    "use strict";
    var BADGE_SEL = ".badge,.hz-badge,.hz-status-badge,.chip";
    var EMPTY_LABEL = "(Not set)";
    var uid = 0;

    (function injectStyles() {
        if (document.getElementById("hzTfStyles")) return;
        var css = ""
            + ".hz-tf-toolbar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 12px;margin:0 0 12px;background:#faf9fd;border:1px solid #ece7f8;border-radius:12px}"
            + ".hz-tf-search{flex:1 1 220px;min-width:180px;max-width:340px;margin:0!important;min-height:38px;border:1px solid var(--hz-border-input,#d6d1e6);border-radius:10px;padding:0 12px;font:inherit;font-size:14px;background:#fff}"
            + ".hz-tf-multi{position:relative;flex:0 1 auto}"
            + ".hz-tf-btn{display:flex;align-items:center;justify-content:space-between;gap:8px;min-width:150px;max-width:240px;min-height:38px;padding:0 12px;margin:0;background:#fff!important;color:var(--hz-text-primary,#252238)!important;border:1px solid var(--hz-border-input,#d6d1e6)!important;border-radius:10px;box-shadow:none!important;font:inherit;font-weight:400;font-size:13.5px;text-align:left;cursor:pointer}"
            + ".hz-tf-multi.is-active .hz-tf-btn{border-color:#7659d9!important;background:#f6f3ff!important}"
            + ".hz-tf-sum{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}"
            + ".hz-tf-menu{position:absolute;top:calc(100% + 4px);left:0;min-width:100%;width:max-content;max-width:320px;max-height:300px;overflow-y:auto;z-index:80;background:#fff;border:1px solid var(--hz-border,#dcd8e8);border-radius:10px;box-shadow:0 10px 24px rgba(37,34,56,.14);padding:6px}"
            + ".hz-tf-menu label{display:flex;align-items:center;gap:8px;margin:0;padding:7px 10px;border-radius:8px;cursor:pointer;font-weight:400;font-size:13.5px;white-space:nowrap;color:var(--hz-text-primary,#252238)}"
            + ".hz-tf-menu label:hover{background:#f3efff}"
            + ".hz-tf-menu label.hz-tf-all{font-weight:600;border-bottom:1px solid #ece7f8;border-radius:8px 8px 0 0;margin-bottom:2px}"
            + ".hz-tf-menu input{width:auto!important;margin:0!important}"
            + ".hz-tf-menu input.hz-tf-find{display:block;width:100%!important;box-sizing:border-box;min-height:34px;margin:0 0 6px!important;padding:0 10px;border:1px solid var(--hz-border-input,#d6d1e6);border-radius:8px;font:inherit;font-size:13px;background:#fff}"
            + ".hz-tf-menu .hz-tf-none{padding:7px 10px;font-size:12.5px;color:var(--hz-text-secondary,#6f6b7d)}"
            + ".hz-tf-right{margin-left:auto;display:flex;align-items:center;gap:10px}"
            + ".hz-tf-count{font-size:12.5px;color:var(--hz-text-secondary,#6f6b7d);white-space:nowrap}"
            + ".hz-tf-clear{background:none!important;border:0!important;box-shadow:none!important;color:#5f4fcf!important;font:inherit;font-size:12.5px;font-weight:600;padding:0;min-height:0;cursor:pointer;text-decoration:underline}";
        var st = document.createElement("style");
        st.id = "hzTfStyles";
        st.textContent = css;
        (document.head || document.documentElement).appendChild(st);
    })();

    var PLURAL_SPECIAL = {"submitted by": "Submitters", "assigned by": "Assigners", "assigned to": "Assignees"};
    function plural(label) {
        var l = norm(label);
        if (Object.prototype.hasOwnProperty.call(PLURAL_SPECIAL, l.toLowerCase())) return PLURAL_SPECIAL[l.toLowerCase()];
        if (/\s(by|to)$/i.test(l)) return l;
        if (/status$/i.test(l)) return l + "es";
        if (/(s|ed)$/i.test(l)) return l;
        if (/[^aeiou]y$/i.test(l)) return l.slice(0, -1) + "ies";
        return l + "s";
    }
    function norm(s) { return String(s || "").replace(/\s+/g, " ").trim(); }
    function isBlank(v) { return v === "" || v === "—" || v === "-" || v === "--"; }

    function cellValues(td, mode) {
        if (!td) return [EMPTY_LABEL];
        if (td.hasAttribute("data-filter-value")) {
            var fv = norm(td.getAttribute("data-filter-value"));
            return [isBlank(fv) ? EMPTY_LABEL : fv];
        }
        var badges = Array.prototype.slice.call(td.querySelectorAll(BADGE_SEL)).map(function (b) { return norm(b.textContent); }).filter(function (v) { return v !== ""; });
        var strong = td.querySelector("strong,b");
        var v;
        if (mode === "multi") {
            if (badges.length) return badges;
            v = norm(td.textContent);
        } else if (mode === "text") {
            if (strong) { v = norm(strong.textContent); }
            else {
                var c = td.cloneNode(true);
                Array.prototype.forEach.call(c.querySelectorAll(BADGE_SEL + ",button,form,.muted,br"), function (el) { el.remove(); });
                v = norm(c.textContent) || (badges[0] || "");
            }
        } else {
            v = badges.length ? badges[0] : (strong ? norm(strong.textContent) : norm(td.textContent));
        }
        return [isBlank(v) ? EMPTY_LABEL : v];
    }

    function headerRowOf(table) {
        var rows = table.rows;
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].querySelector("th")) return rows[i];
        }
        return null;
    }

    function cellAt(tr, colIdx) {
        // map visual column index -> cell, honouring colspan
        var pos = 0;
        for (var i = 0; i < tr.cells.length; i++) {
            var span = tr.cells[i].colSpan || 1;
            if (colIdx >= pos && colIdx < pos + span) return tr.cells[i];
            pos += span;
        }
        return null;
    }

    // FIX18: a long dropdown gets a box at the top that narrows its options as you type.
    var FIND_MIN = 8;
    function addFind(menu, label, options) {
        if (options.length <= FIND_MIN || menu.querySelector(".hz-tf-find")) return null;
        var find = document.createElement("input");
        find.type = "search";
        find.className = "hz-tf-find";
        find.placeholder = "Type to find a " + norm(label).toLowerCase() + "...";
        find.setAttribute("aria-label", "Find in " + norm(label));
        find.setAttribute("autocomplete", "off");
        var none = document.createElement("div");
        none.className = "hz-tf-none";
        none.textContent = "No matching options.";
        none.style.display = "none";
        menu.insertBefore(find, menu.firstChild);
        menu.appendChild(none);
        find.addEventListener("input", function () {
            var q = norm(find.value).toLowerCase(), shown = 0;
            options.forEach(function (l) { var ok = !q || norm(l.textContent).toLowerCase().indexOf(q) !== -1; l.style.display = ok ? "" : "none"; if (ok) shown++; });
            none.style.display = shown ? "none" : "";
        });
        find.addEventListener("keydown", function (e) { if (e.key === "Enter") e.preventDefault(); });
        return find;
    }

    function buildDropdown(label, values, onChange) {
        var id = "hzTf" + (++uid);
        var wrap = document.createElement("div");
        wrap.className = "hz-tf-multi";
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "hz-tf-btn";
        btn.setAttribute("aria-haspopup", "listbox");
        btn.setAttribute("aria-expanded", "false");
        btn.setAttribute("aria-controls", id);
        var sum = document.createElement("span");
        sum.className = "hz-tf-sum";
        sum.textContent = "All " + plural(label);
        var caret = document.createElement("span");
        caret.setAttribute("aria-hidden", "true");
        caret.textContent = "▾";
        btn.appendChild(sum);
        btn.appendChild(caret);
        var menu = document.createElement("div");
        menu.className = "hz-tf-menu";
        menu.id = id;
        menu.setAttribute("role", "listbox");
        menu.setAttribute("aria-multiselectable", "true");
        menu.style.display = "none";
        var allLbl = document.createElement("label");
        allLbl.className = "hz-tf-all";
        var allCb = document.createElement("input");
        allCb.type = "checkbox";
        allCb.checked = true;
        allLbl.appendChild(allCb);
        allLbl.appendChild(document.createTextNode(" All " + plural(label)));
        menu.appendChild(allLbl);
        var cbs = values.map(function (v) {
            var l = document.createElement("label");
            l.setAttribute("role", "option");
            var cb = document.createElement("input");
            cb.type = "checkbox";
            cb.value = v;
            l.appendChild(cb);
            l.appendChild(document.createTextNode(" " + v));
            menu.appendChild(l);
            return cb;
        });
        var find = addFind(menu, label, cbs.map(function (c) { return c.parentNode; }));
        function selected() { return cbs.filter(function (c) { return c.checked; }).map(function (c) { return c.value; }); }
        function sync() {
            var sel = selected();
            allCb.checked = sel.length === 0;
            sum.textContent = sel.length === 0 ? "All " + plural(label) : (sel.length === 1 ? sel[0] : label + ": " + sel.length + " selected");
            wrap.classList.toggle("is-active", sel.length > 0);
            onChange();
        }
        cbs.forEach(function (c) { c.addEventListener("change", sync); });
        allCb.addEventListener("change", function () { cbs.forEach(function (c) { c.checked = false; }); sync(); });
        btn.addEventListener("click", function (e) {
            e.stopPropagation();
            var open = menu.style.display === "none";
            document.querySelectorAll(".hz-tf-menu").forEach(function (m) { m.style.display = "none"; });
            menu.style.display = open ? "block" : "none";
            btn.setAttribute("aria-expanded", open ? "true" : "false");
            if (open && find) { find.value = ""; find.dispatchEvent(new Event("input")); find.focus(); }
        });
        menu.addEventListener("click", function (e) { e.stopPropagation(); });
        wrap.appendChild(btn);
        wrap.appendChild(menu);
        return {
            el: wrap,
            selected: selected,
            reset: function () { cbs.forEach(function (c) { c.checked = false; }); allCb.checked = true; sum.textContent = "All " + plural(label); wrap.classList.remove("is-active"); }
        };
    }

    function init(table) {
        if (table.getAttribute("data-hz-filter-ready") === "1") return;
        var cfg;
        try { cfg = JSON.parse(table.getAttribute("data-hz-filter") || "{}") || {}; } catch (e) { cfg = {}; }
        var head = headerRowOf(table);
        if (!head) return;
        var headers = [];
        Array.prototype.forEach.call(head.cells, function (th) {
            var span = th.colSpan || 1;
            for (var k = 0; k < span; k++) headers.push(norm(th.textContent));
        });
        var colCount = headers.length;
        var rows = Array.prototype.filter.call(table.rows, function (tr) {
            if (tr === head || tr.querySelector("th") || tr.parentNode.tagName === "THEAD") return false;
            var cells = tr.cells;
            if (!cells.length) return false;
            if (cells.length === 1 && (cells[0].colSpan || 1) > 1) return false; // empty-state placeholder row
            if (tr.style.display === "none") return false;
            return true;
        });
        if (!rows.length) return;
        table.setAttribute("data-hz-filter-ready", "1");

        var filters = [];
        (cfg.cols || []).forEach(function (c) {
            var spec = typeof c === "string" ? { col: c } : (c || {});
            var want = norm(spec.col).toLowerCase();
            var idx = -1;
            headers.forEach(function (h, i) { if (idx === -1 && h.toLowerCase() === want) idx = i; });
            if (idx === -1) headers.forEach(function (h, i) { if (idx === -1 && want && h.toLowerCase().indexOf(want) === 0) idx = i; });
            if (idx === -1) return;
            var mode = spec.mode || "auto";
            var seen = {};
            rows.forEach(function (tr) {
                var vals = cellValues(cellAt(tr, idx), mode);
                tr["_hzTf" + idx] = vals;
                vals.forEach(function (v) { seen[v] = true; });
            });
            var values = Object.keys(seen).sort(function (a, b) {
                if (a === EMPTY_LABEL) return 1;
                if (b === EMPTY_LABEL) return -1;
                return a.localeCompare(b, undefined, { numeric: true, sensitivity: "base" });
            });
            if (values.length < 2 && !spec.always) return; // nothing to choose between
            filters.push({ idx: idx, label: spec.label || headers[idx], values: values, mode: mode });
        });

        var toolbar = document.createElement("div");
        toolbar.className = "hz-tf-toolbar";
        var search = null;
        if (cfg.search !== false) {
            search = document.createElement("input");
            search.type = "search";
            search.className = "hz-tf-search";
            search.placeholder = typeof cfg.search === "string" ? cfg.search : "Search...";
            search.setAttribute("aria-label", search.placeholder);
            toolbar.appendChild(search);
        }
        // FIX19b: no search box configured -> a search on the Candidate / Name / Team Member column only, if there is one.
        var nameIdx = -1;
        if (cfg.search === false && cfg.nameSearch !== false) {
            var nameWant = typeof cfg.nameSearch === "string" ? [norm(cfg.nameSearch).toLowerCase()] : ["candidate", "candidate name", "name", "full name", "team member"];
            headers.forEach(function (h, i) { if (nameIdx === -1 && nameWant.indexOf(h.toLowerCase()) !== -1) nameIdx = i; });
            if (nameIdx !== -1) {
                search = document.createElement("input");
                search.type = "search";
                search.className = "hz-tf-search hz-tf-name";
                search.placeholder = "Search " + headers[nameIdx].toLowerCase() + "...";
                search.setAttribute("aria-label", search.placeholder);
                toolbar.appendChild(search);
            }
        }
        var noMatch = document.createElement("tr");
        noMatch.className = "hz-tf-nomatch";
        noMatch.style.display = "none";
        var nmTd = document.createElement("td");
        nmTd.colSpan = colCount;
        nmTd.className = "muted small";
        nmTd.textContent = "No records match the current filters.";
        noMatch.appendChild(nmTd);
        var body = rows[0].parentNode;
        body.appendChild(noMatch);

        var count = document.createElement("span");
        count.className = "hz-tf-count";
        var clear = document.createElement("button");
        clear.type = "button";
        clear.className = "hz-tf-clear";
        clear.textContent = "Clear filters";
        clear.style.display = "none";

        function apply() {
            var q = search ? norm(search.value).toLowerCase() : "";
            var active = filters.map(function (f) { return { f: f, sel: f.dd.selected() }; }).filter(function (a) { return a.sel.length > 0; });
            var shown = 0;
            rows.forEach(function (tr) {
                var hay = nameIdx !== -1 ? norm((cellAt(tr, nameIdx) || {}).textContent) : norm(tr.textContent);
                var ok = !q || hay.toLowerCase().indexOf(q) !== -1;
                for (var i = 0; ok && i < active.length; i++) {
                    var vals = tr["_hzTf" + active[i].f.idx] || [];
                    ok = vals.some(function (v) { return active[i].sel.indexOf(v) !== -1; });
                }
                tr.style.display = ok ? "" : "none";
                tr._hzTfOk = ok;
                if (ok) shown++;
            });
            var filtering = !!q || active.length > 0;
            noMatch.style.display = shown === 0 ? "" : "none";
            count.textContent = filtering ? ("Showing " + shown + " of " + rows.length) : (rows.length + " record" + (rows.length === 1 ? "" : "s"));
            clear.style.display = filtering ? "" : "none";
            if (table._hzPgRefresh) table._hzPgRefresh(true);
        }

        filters.forEach(function (f) {
            f.dd = buildDropdown(f.label, f.values, apply);
            toolbar.appendChild(f.dd.el);
        });
        if (!search && !filters.length) return;
        var right = document.createElement("div");
        right.className = "hz-tf-right";
        right.appendChild(count);
        right.appendChild(clear);
        toolbar.appendChild(right);
        if (search) search.addEventListener("input", apply);
        clear.addEventListener("click", function () {
            if (search) search.value = "";
            filters.forEach(function (f) { f.dd.reset(); });
            apply();
        });

        var anchor = table.closest(".hz-table-wrap") || (table.parentElement && /overflow/.test(table.parentElement.getAttribute("style") || "") ? table.parentElement : null) || table;
        anchor.parentNode.insertBefore(toolbar, anchor);
        apply();
    }

    // data-hz-page="N": show N rows at a time once a table has more than N rows. Rows hidden by the
    // search/filters above are left out of the count, and any filter change goes back to page 1.
    function initPager(table) {
        if (table._hzPgRefresh) return;
        var per = parseInt(table.getAttribute("data-hz-page"), 10);
        if (!(per > 0)) return;
        var first = per;
        var head = headerRowOf(table);
        var rows = Array.prototype.filter.call(table.rows, function (tr) {
            if (tr === head || tr.querySelector("th") || tr.parentNode.tagName === "THEAD") return false;
            if (tr.classList.contains("hz-tf-nomatch") || !tr.cells.length) return false;
            if (tr.cells.length === 1 && (tr.cells[0].colSpan || 1) > 1) return false;
            if (tr.style.display === "none" && tr._hzTfOk === undefined) return false;
            return true;
        });
        if (rows.length <= per) return;
        var page = 1;
        var bar = document.createElement("div");
        bar.className = "hz-tp-bar";
        var anchor = table.closest(".hz-table-wrap") || (table.parentElement && /overflow/.test(table.parentElement.getAttribute("style") || "") ? table.parentElement : null) || table;
        anchor.parentNode.insertBefore(bar, anchor.nextSibling);
        function refresh(reset) {
            if (reset) page = 1;
            var vis = rows.filter(function (tr) { return tr._hzTfOk !== false; });
            var pages = per > 0 ? Math.max(1, Math.ceil(vis.length / per)) : 1;
            if (page > pages) page = pages;
            rows.forEach(function (tr) { if (tr._hzTfOk === false) tr.style.display = "none"; });
            vis.forEach(function (tr, i) { tr.style.display = (per <= 0 || (i >= (page - 1) * per && i < page * per)) ? "" : "none"; });
            if (vis.length <= first) { bar.innerHTML = ""; return; }
            if (window.hzListPager) window.hzListPager(bar, {
                total: vis.length, page: page, per: per, sizes: [first, 10, 25, 0], label: "rows",
                onPage: function (p) { page = p; refresh(); },
                onPer: function (n) { per = n; refresh(true); }
            });
        }
        table._hzPgRefresh = refresh;
        refresh(true);
    }

    function initAll(root) {
        (root || document).querySelectorAll(".hz-srv-toolbar details.hz-tf-multi").forEach(function (d) {
            var menu = d.querySelector(".hz-tf-menu");
            if (!menu) return;
            var sumEl = d.querySelector(".hz-tf-sum");
            var lbl = menu.getAttribute("aria-label") || (sumEl ? sumEl.textContent.replace(/^All\s+/, "") : "option");
            var find = addFind(menu, lbl, Array.prototype.slice.call(menu.querySelectorAll("label")));
            if (find) d.addEventListener("toggle", function () { if (d.open) find.focus(); });
        });
        (root || document).querySelectorAll("table[data-hz-filter]").forEach(init);
        (root || document).querySelectorAll("table[data-hz-page]").forEach(initPager);
    }

    document.addEventListener("click", function () {
        document.querySelectorAll(".hz-tf-menu").forEach(function (m) {
            if (m.style.display !== "none") {
                m.style.display = "none";
                var b = m.parentNode && m.parentNode.querySelector(".hz-tf-btn");
                if (b) b.setAttribute("aria-expanded", "false");
            }
        });
    });
    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") document.querySelectorAll(".hz-tf-menu").forEach(function (m) { m.style.display = "none"; });
    });

    window.hzInitTableFilters = initAll;
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", function () { initAll(); });
    else initAll();
})();

/*
 * FIX18: table cells show one line; longer content ends in "..." and the full text appears as a tooltip on hover.
 * Cells with buttons, forms or inputs are left as they are, so every action stays visible and usable.
 * Opt out with data-hz-noclamp on the table or the cell.
 * FIX21: cells holding two or more badges or chips (interview levels, Locked + Active) are left as they are, so none is hidden.
 */
(function () {
    "use strict";
    var SKIP_CELL = "form,button,input,select,textarea,details,iframe,canvas,.hz-empty-state,[data-hz-noclamp]";
    (function css() {
        if (document.getElementById("hzClampStyles")) return;
        var st = document.createElement("style");
        st.id = "hzClampStyles";
        st.textContent = ".hz-clamp-in{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:1;line-clamp:1;overflow:hidden!important;width:0;min-width:100%;overflow-wrap:break-word}"
            + "td[data-hz-sz]::before{content:attr(data-hz-sz);display:block;height:0;overflow:hidden;visibility:hidden;max-width:26em;pointer-events:none}"
            + ".hz-clamp-in>div,.hz-clamp-in>p{display:inline!important;margin:0!important}.hz-clamp-in>div::before,.hz-clamp-in>p::before{content:\" \"}.hz-clamp-in br{display:none}"
            + ".hz-clamp-in.is-cut{cursor:pointer}";
        (document.head || document.documentElement).appendChild(st);
    })();
    function fullText(el) {
        var parts = [];
        Array.prototype.forEach.call(el.childNodes, function (n) {
            var t = String(n.textContent || "").replace(/\s+/g, " ").trim();
            if (!t) return;
            var block = n.nodeType === 1 && /^(DIV|P|BR)$/.test(n.tagName);
            if (block || !parts.length) parts.push(t); else parts[parts.length - 1] += " " + t;
        });
        return parts.join(" · ");
    }
    function clampCell(td) {
        if (td._hzClamp) return;
        td._hzClamp = true;
        if (td.closest("[data-hz-noclamp],table.hz-cand-cards,.hz-tf-menu")) return;
        if (td.querySelector(SKIP_CELL)) return;
        if (td.querySelector(".hz-iv-progress") || td.querySelectorAll(".badge,.hz-iv-chip,.chip,.pill").length > 1) return;
        // Bars and other drawn blocks (a <div> with no text) keep their own layout.
        if (Array.prototype.some.call(td.querySelectorAll("div"), function (d) { return !String(d.textContent || "").trim(); })) return;
        var tr = td.parentNode;
        if (tr && tr.cells && tr.cells.length === 1 && (td.colSpan || 1) > 1) return; // empty / message row
        if (!td.firstChild || !String(td.textContent || "").trim()) return;
        var inner = document.createElement("div");
        inner.className = "hz-clamp-in";
        while (td.firstChild) inner.appendChild(td.firstChild);
        td.appendChild(inner);
        td.setAttribute("data-hz-sz", String(inner.textContent || "").replace(/\s+/g, " ").trim());
    }
    function isCut(el) { return el.scrollHeight > el.clientHeight + 1 || el.scrollWidth > el.clientWidth + 1; }
    // Tooltip only when something is hidden; measured on hover so hidden tabs and resized windows are right.
    document.addEventListener("mouseover", function (e) {
        var el = e.target && e.target.closest ? e.target.closest(".hz-clamp-in") : null;
        if (!el) return;
        var cut = isCut(el);
        el.classList.toggle("is-cut", cut);
        if (cut) {
            var t = fullText(el);
            if (el.getAttribute("title") !== t) el.setAttribute("title", t);
        } else if (el.hasAttribute("title")) {
            el.removeAttribute("title");
        }
    }, true);
    // FIX19b: a table with no data shows the empty-state picture above its own message
    // (a single full-width row whose text starts "No ...", "Nothing ...", "None ..." or "There are no ...").
    var EMPTY_RE = /^(no|nothing|none|there (are|is) no)\b|\bno (records|data|results)\b/i;
    var EMPTY_SVG = '<svg class="hz-empty-img" width="120" height="96" viewBox="0 0 120 96" fill="none" aria-hidden="true" focusable="false">'
        + '<ellipse cx="60" cy="86" rx="44" ry="6" fill="#ece7f8"/>'
        + '<path d="M22 50 L34 22 H86 L98 50" stroke="#b9aee6" stroke-width="3" stroke-linejoin="round" fill="#f6f3ff"/>'
        + '<rect x="22" y="50" width="76" height="30" rx="6" fill="#fff" stroke="#b9aee6" stroke-width="3"/>'
        + '<path d="M22 50 H44 C44 58 50 62 60 62 C70 62 76 58 76 50 H98" stroke="#b9aee6" stroke-width="3" stroke-linejoin="round" fill="none"/>'
        + '<path d="M48 34 H72 M52 41 H68" stroke="#d6cdf5" stroke-width="3" stroke-linecap="round"/>'
        + '<circle cx="92" cy="16" r="3" fill="#d6cdf5"/><circle cx="26" cy="12" r="2" fill="#d6cdf5"/></svg>';
    function emptyRow(tr) {
        if (tr._hzEmpty) return;
        var td = tr.cells && tr.cells.length === 1 ? tr.cells[0] : null;
        if (!td || (td.colSpan || 1) < 2 || td.tagName !== "TD") return;
        var txt = String(td.textContent || "").replace(/\s+/g, " ").trim();
        if (!txt || txt.length > 300 || !EMPTY_RE.test(txt)) return;
        if (td.querySelector(".hz-empty-state,img,svg,table,form,input,select,textarea") || td.closest("[data-hz-noempty]")) return;
        tr._hzEmpty = true;
        var box = document.createElement("div");
        box.className = "hz-empty-state";
        box.style.cssText = "display:flex;flex-direction:column;align-items:center;gap:8px;padding:22px 12px;text-align:center";
        box.innerHTML = EMPTY_SVG;
        var msg = document.createElement("div");
        msg.className = "muted small";
        while (td.firstChild) msg.appendChild(td.firstChild);
        box.appendChild(msg);
        td.appendChild(box);
    }
    function run(root) {
        (root || document).querySelectorAll("table tr").forEach(emptyRow);
        (root || document).querySelectorAll("table td").forEach(clampCell);
    }
    var pending = null;
    function later() { if (pending) return; pending = setTimeout(function () { pending = null; run(); }, 120); }
    function start() {
        run();
        if (window.MutationObserver) new MutationObserver(function (ms) {
            for (var i = 0; i < ms.length; i++) { if (ms[i].addedNodes && ms[i].addedNodes.length) { later(); return; } }
        }).observe(document.body, { childList: true, subtree: true });
    }
    window.hzClampCells = run;
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
    else start();
})();
