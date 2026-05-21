$(document).ready(function () {

    /* -----------------------------------------------------------------------
       STATE
    ----------------------------------------------------------------------- */
    let allSummaries   = [];   // full list fetched once
    let currentIds     = [];   // selected summary_id values (one or many) — export/preview use all
    let loadedPreviewPayloads = []; // [{ summary_id, data }] after load; dropdown switches without merging rows
    let activeRunIndex = 0;
    let registerTable  = null;
    let deductionTable = null;

    const showCostCenter = (typeof APP_SHOW_COST_CENTER !== 'undefined') ? APP_SHOW_COST_CENTER : true;
    const isSuperAdmin   = (typeof APP_IS_SUPER_ADMIN   !== 'undefined') ? APP_IS_SUPER_ADMIN   : false;
    /* -----------------------------------------------------------------------
       FORMAT HELPERS
    ----------------------------------------------------------------------- */
    function fmt(v) {
        return '? ' + parseFloat(v || 0).toLocaleString('en-PH', { minimumFractionDigits:2, maximumFractionDigits:2 });
    }
    function fmtAmt(v) {
        const n = parseFloat(v);
        return isNaN(n) ? (v || '') : n.toLocaleString('en-US', { minimumFractionDigits:2, maximumFractionDigits:2 });
    }
    function fmtDate(val) {
        if (!val) return '—';
        const d = new Date(val);
        return isNaN(d) ? val : d.toLocaleString('en-PH', { year:'numeric', month:'short', day:'2-digit', hour:'2-digit', minute:'2-digit' });
    }
    function classBadge(val) {
        if (!val) return '—';
        const map = { OFFICE:'bg-label-primary', WAREHOUSE:'bg-label-warning', PROMO:'bg-label-info', MANAGER:'bg-label-success' };
        return '<span class="badge ' + (map[(val||'').toUpperCase()] || 'bg-label-secondary') + ' rounded-pill">' + val + '</span>';
    }

    /* -----------------------------------------------------------------------
       LOAD ALL SUMMARIES (once)
    ----------------------------------------------------------------------- */
    /** @returns {boolean} true if URL had summary_id and load was started */
    function tryPreselectSummaryFromUrl() {
        const params = new URLSearchParams(window.location.search);
        const fromToken = (typeof window.PR_PLT_SUMMARY_IDS === 'string' && window.PR_PLT_SUMMARY_IDS)
            ? window.PR_PLT_SUMMARY_IDS
            : '';
        const rawMulti = fromToken || params.get('summary_ids');
        if (rawMulti && allSummaries.length) {
            const ids = rawMulti.split(',').map(function (s) {
                return parseInt(String(s).trim(), 10);
            }).filter(function (id) {
                return id > 0;
            });
            const seen = Object.create(null);
            const unique = ids.filter(function (id) {
                if (seen[id]) return false;
                seen[id] = true;
                return true;
            });
            const valid = unique.filter(function (id) {
                return allSummaries.some(function (r) {
                    return parseInt(r.summary_id, 10) === id;
                });
            });
            if (valid.length) {
                $('.pr-run-cb').prop('checked', false);
                valid.forEach(function (id) {
                    $('.pr-run-item[data-id="' + id + '"] .pr-run-cb').prop('checked', true);
                });
                loadDetails(valid);
                return true;
            }
        }
        const raw = params.get('summary_id');
        const sid = parseInt(raw, 10);
        if (!sid || !allSummaries.length) {
            return false;
        }
        const row = allSummaries.find(function (r) {
            return parseInt(r.summary_id, 10) === sid;
        });
        if (!row) {
            return false;
        }
        $('.pr-run-cb').prop('checked', false);
        $('.pr-run-item[data-id="' + sid + '"] .pr-run-cb').prop('checked', true);
        loadDetails([sid]);
        return true;
    }

    /** Restore last selection from PHP session (skipped if ?summary_id= is in URL). */
    function tryRestoreReportUiFromSession() {
        $.ajax({
            url:  '../../index.php?controller=PayrollReport&action=getUiState',
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.status !== 'success' || !res.data) {
                    return;
                }
                const ids = res.data.summary_ids || [];
                if (!ids.length) {
                    return;
                }
                const valid = ids.filter(function (id) {
                    return allSummaries.some(function (r) {
                        return parseInt(r.summary_id, 10) === parseInt(id, 10);
                    });
                });
                if (!valid.length) {
                    return;
                }
                const activeIdx = Math.max(0, parseInt(res.data.active_index, 10) || 0);
                $('.pr-run-cb').prop('checked', false);
                valid.forEach(function (id) {
                    $('.pr-run-item[data-id="' + id + '"] .pr-run-cb').prop('checked', true);
                });
                loadDetails(valid, { restoreActiveIndex: activeIdx });
            }
        });
    }

    function savePayrollReportUiSession() {
        if (!currentIds.length) {
            return;
        }
        $.ajax({
            url:         '../../index.php?controller=PayrollReport&action=saveUiState',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({
                summary_ids:  currentIds,
                active_index: activeRunIndex
            })
        });
    }

    function loadSummaries() {
        $.ajax({
            url:  '../../index.php?controller=PayrollReport&action=getSummaries',
            type: 'GET',
            success: function (res) {
                if (res.status !== 'success') { showToast('error', 'Failed to load summaries.'); return; }
                allSummaries = res.data || [];
                populateCompanyFilter();
                populateClassificationFilter();
                renderFilterResults(allSummaries);
                if (!tryPreselectSummaryFromUrl()) {
                    tryRestoreReportUiFromSession();
                }
            },
            error: function () { showToast('error', 'Network error loading summaries.'); }
        });
    }

    function populateCompanyFilter() {
        const $sel = $('#filterCompany');
        $sel.find('option:not(:first)').remove();
        const seen = Object.create(null);
        allSummaries.forEach(function (r) {
            const name = (r.company_name || '').trim();
            if (!name) return;
            const key = name.toLowerCase();
            if (seen[key]) return;
            seen[key] = true;
            $sel.append('<option value="' + escAttr(name) + '">' + escHtml(name) + '</option>');
        });
    }

    /** Distinct payroll_classification values from loaded runs (case-insensitive dedupe). */
    function populateClassificationFilter() {
        const $sel = $('#filterClass');
        $sel.find('option:not(:first)').remove();
        const byLower = Object.create(null);
        allSummaries.forEach(function (r) {
            const raw = (r.payroll_classification || '').trim();
            if (!raw) return;
            const key = raw.toLowerCase();
            if (!byLower[key]) {
                byLower[key] = raw;
            }
        });
        Object.keys(byLower)
            .sort(function (a, b) {
                return byLower[a].localeCompare(byLower[b], undefined, { sensitivity: 'base' });
            })
            .forEach(function (k) {
                const raw = byLower[k];
                $sel.append('<option value="' + escAttr(raw) + '">' + escHtml(raw) + '</option>');
            });
    }

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    function escAttr(s) { return escHtml(s); }

    /* -----------------------------------------------------------------------
       FILTER & RENDER RESULTS
    ----------------------------------------------------------------------- */
    function getFiltered() {
        const from  = $('#filterFrom').val();
        const to    = $('#filterTo').val();
        const comp  = ($('#filterCompany').val() || '').toLowerCase();
        const cls   = ($('#filterClass').val()   || '').toLowerCase();

        return allSummaries.filter(function (r) {
            if (comp && (r.company_name || '').trim().toLowerCase() !== comp) return false;
            if (cls  && (r.payroll_classification || '').trim().toLowerCase() !== cls) return false;
            if (from || to) {
                const d = r.uploaded_at ? new Date(r.uploaded_at) : null;
                if (!d || isNaN(d)) return true;
                if (from && d < new Date(from + 'T00:00:00')) return false;
                if (to   && d > new Date(to   + 'T23:59:59')) return false;
            }
            return true;
        });
    }

    function renderFilterResults(rows) {
        const $wrap = $('#filterResults');
        const $cnt  = $('#filterResultsCount');

        $cnt.text(rows.length + ' RUN' + (rows.length !== 1 ? 'S' : '') + ' FOUND');

        if (rows.length === 0) {
            $wrap.html('<div class="text-center py-4 text-muted" style="font-size:.8125rem;"><i class="bx bx-search-alt mb-2 d-block" style="font-size:2rem;color:#c7cde0;"></i>No runs match your filters.</div>');
            return;
        }

        let html = '';
        rows.forEach(function (r) {
            const sid = parseInt(r.summary_id, 10);
            const isActive = currentIds.indexOf(sid) !== -1;
            const badgeCls = { OFFICE:'bg-label-primary', WAREHOUSE:'bg-label-warning', PROMO:'bg-label-info', MANAGER:'bg-label-success' };
            const cls = (r.payroll_classification || '').toUpperCase();
            const badge = cls ? '<span class="badge ' + (badgeCls[cls] || 'bg-label-secondary') + ' rounded-pill" style="font-size:.65rem;">' + cls + '</span>' : '';
            const chk = isActive ? ' checked' : '';

            html += '<div class="pr-run-item d-flex align-items-start gap-2' + (isActive ? ' selected' : '') + '" data-id="' + r.summary_id + '">' +
                    '<input type="checkbox" class="form-check-input flex-shrink-0 pr-run-cb mt-1"' + chk + ' aria-label="Select run" />' +
                    '<div class="pr-run-icon flex-shrink-0"><i class="bx bx-file-blank"></i></div>' +
                    '<div class="pr-run-main flex-grow-1" style="min-width:0;">' +
                    '<div class="pr-run-company">' + escHtml(r.company_name || '—') + '</div>' +
                    '<div class="pr-run-meta">' + escHtml(r.month_period || '—') + ' · ' + escHtml(r.run_type || '—') + '</div>' +
                    '<div class="pr-run-meta">' + fmtDate(r.uploaded_at) + '</div>' +
                    '</div>' +
                    '<div class="pr-run-badge flex-shrink-0">' + badge + '</div>' +
                    '</div>';
        });
        $wrap.html(html);
    }

    /* Row click = load that run only; checkbox alone = multi-select (use View selected) */
    $(document).on('click', '.pr-run-item', function (e) {
        if ($(e.target).closest('.pr-run-cb').length) return;
        const id = parseInt($(this).data('id'), 10);
        if (!id) return;
        $('.pr-run-cb').prop('checked', false);
        $(this).find('.pr-run-cb').prop('checked', true);
        const oc = bootstrap.Offcanvas.getInstance(document.getElementById('filterCanvas'));
        if (oc) oc.hide();
        loadDetails([id]);
    });

    $('#viewSelectedRunsBtn').on('click', function () {
        const ids = [];
        $('.pr-run-cb:checked').each(function () {
            const sid = parseInt($(this).closest('.pr-run-item').data('id'), 10);
            if (sid) ids.push(sid);
        });
        if (!ids.length) {
            showToast('warning', 'Check one or more payroll runs first.');
            return;
        }
        const oc = bootstrap.Offcanvas.getInstance(document.getElementById('filterCanvas'));
        if (oc) oc.hide();
        loadDetails(ids);
    });

    /* apply/clear filter */
    $('#applyFilterBtn').on('click', function () { renderFilterResults(getFiltered()); });
    $('#clearFilterBtn').on('click', function () {
        $('#filterFrom, #filterTo').val('');
        $('#filterCompany, #filterClass').val('');
        renderFilterResults(allSummaries);
    });

    /* -----------------------------------------------------------------------
       LOAD DETAIL — one run visible at a time; multiple selections use a dropdown (like Payroll Upload)
    ----------------------------------------------------------------------- */
    /** Label for dropdown options (matches Payroll Upload file selector style). */
    function runOptionLabelFromHeader(h) {
        let label = (h.company_name || '').trim() || 'Unknown';
        if (h.month_period) {
            label += ' (' + h.month_period + ')';
        }
        if (h.run_type) {
            label += ' — ' + h.run_type;
        }
        if (h.summary_id != null && h.summary_id !== '') {
            label += ' · #' + h.summary_id;
        }
        return label;
    }

    function populateRunSelector(payloads) {
        const $sel = $('#runSelector');
        $sel.empty();
        payloads.forEach(function (p, idx) {
            const h = (p.data && p.data.header) ? p.data.header : {};
            const label = runOptionLabelFromHeader(h);
            $sel.append($('<option></option>').val(String(idx)).text(label));
        });
    }

    $('#runSelector').on('change', function () {
        const idx = parseInt($(this).val(), 10);
        if (isNaN(idx) || idx === activeRunIndex) {
            return;
        }
        displayRun(idx);
    });

    /** Rebuild tables from cached preview for one run (no merge/join of rows). */
    function displayRun(index) {
        if (index < 0 || index >= loadedPreviewPayloads.length) {
            return;
        }
        activeRunIndex = index;
        const payload = loadedPreviewPayloads[index];
        if (!payload || !payload.data) {
            return;
        }

        if (registerTable  && $.fn.DataTable.isDataTable('#registerTable'))  { registerTable.destroy();  registerTable  = null; }
        if (deductionTable && $.fn.DataTable.isDataTable('#deductionTable')) { deductionTable.destroy(); deductionTable = null; }
        $('#registerTable tbody, #deductionTable tbody').empty();

        renderDetail(payload.data);
        $('#runSelector').val(String(index));
        savePayrollReportUiSession();
    }

    function syncPrRunSelectionInList() {
        $('.pr-run-cb').each(function () {
            const sid = parseInt($(this).closest('.pr-run-item').data('id'), 10);
            $(this).prop('checked', currentIds.indexOf(sid) !== -1);
        });
        $('.pr-run-item').removeClass('selected');
        currentIds.forEach(function (id) {
            $('.pr-run-item[data-id="' + id + '"]').addClass('selected');
        });
    }

    /**
     * @param {number[]} ids
     * @param {{ restoreActiveIndex?: number }} [options] — when reloading from session, which run tab to show
     */
    function loadDetails(ids, options) {
        const seen = Object.create(null);
        const idList = [];
        (ids || []).forEach(function (x) {
            const n = parseInt(x, 10);
            if (n > 0 && !seen[n]) { seen[n] = true; idList.push(n); }
        });
        if (!idList.length) {
            showToast('warning', 'No payroll runs selected.');
            return;
        }
        currentIds = idList;
        const restoreIdx = (options && options.restoreActiveIndex != null)
            ? parseInt(options.restoreActiveIndex, 10)
            : null;
        const softRefresh = !!(options && options.softRefresh);
        const quietRefresh = !!(options && options.quietRefresh);

        $('#emptyState').addClass('d-none');
        if (softRefresh) {
            $('#prSoftRefreshIndicator').removeClass('d-none');
        } else {
            $('#dataView').addClass('d-none');
            $('#loadingState').removeClass('d-none');
        }

        if (registerTable  && $.fn.DataTable.isDataTable('#registerTable'))  { registerTable.destroy();  registerTable  = null; }
        if (deductionTable && $.fn.DataTable.isDataTable('#deductionTable')) { deductionTable.destroy(); deductionTable = null; }
        $('#registerTable tbody, #deductionTable tbody').empty();

        const reqs = idList.map(function (id) {
            return $.ajax({
                url:  '../../index.php?controller=PayrollReport&action=getUploadedPreview&id=' + id,
                type: 'GET',
                dataType: 'json'
            });
        });

        $.when.apply($, reqs).done(function () {
            const payloads = [];
            let failed = false;
            if (idList.length === 1) {
                const res = arguments[0];
                if (!res || res.status !== 'success' || !res.data) {
                    failed = true;
                } else {
                    payloads.push(res.data);
                }
            } else {
                for (let i = 0; i < idList.length; i++) {
                    const pack = arguments[i];
                    const res  = pack && pack[0];
                    if (!res || res.status !== 'success' || !res.data) {
                        failed = true;
                        break;
                    }
                    payloads.push(res.data);
                }
            }
            $('#loadingState').addClass('d-none');
            $('#prSoftRefreshIndicator').addClass('d-none');
            if (failed) {
                showToast('error', 'Failed to load one or more payroll runs.');
                $('#emptyState').removeClass('d-none');
                return;
            }
            loadedPreviewPayloads = idList.map(function (sid, i) {
                return { summary_id: sid, data: payloads[i] };
            });
            if (loadedPreviewPayloads.length > 1) {
                populateRunSelector(loadedPreviewPayloads);
                $('#runSelectorWrap').removeClass('d-none');
            } else {
                $('#runSelectorWrap').addClass('d-none');
                $('#runSelector').empty();
            }
            let startIdx = 0;
            if (restoreIdx !== null && !isNaN(restoreIdx)) {
                startIdx = Math.min(Math.max(0, restoreIdx), loadedPreviewPayloads.length - 1);
            }
            displayRun(startIdx);
            syncPrRunSelectionInList();
            if (softRefresh && !quietRefresh) {
                showToast('success', 'Report refreshed.');
            }
        }).fail(function () {
            $('#loadingState').addClass('d-none');
            $('#prSoftRefreshIndicator').addClass('d-none');
            showToast('error', 'Network error loading payroll data.');
            $('#emptyState').removeClass('d-none');
        });
    }

    /**
     * Re-fetch current run(s) so server backfills cost centers without a full page reload.
     * @param {boolean} soft — keep data view visible, show inline updating indicator
     * @param {boolean} quiet — no success toast (used for automatic tab refocus)
     */
    function refreshCurrentPayrollPreview(soft, quiet) {
        if (!currentIds.length) {
            return;
        }
        loadDetails(currentIds, {
            restoreActiveIndex: activeRunIndex,
            softRefresh:        !!soft,
            quietRefresh:       !!quiet
        });
    }

    $('#prCostCenterRefreshBtn').on('click', function () {
        refreshCurrentPayrollPreview(true, false);
    });

    document.addEventListener('ap_payroll:cost_centers_saved', function () {
        if (currentIds && currentIds.length) {
            refreshCurrentPayrollPreview(true, false);
        }
    });

    $(document).on('click', '#prCostCenterAddBtn', function (e) {
        e.preventDefault();
        if (typeof window.openAddCostCenterModal !== 'function') {
            return;
        }
        window.openAddCostCenterModal({
            departmentLabel: '',
            companyCodeId:   $('#prCompanyCodeId').val()
        });
    });

    $(document).on('click', '#registerTable .pr-cc-open-add', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!registerTable || typeof window.openAddCostCenterModal !== 'function') {
            return;
        }
        const tr = $(this).closest('tr');
        const row = registerTable.row(tr).data();
        if (!row) {
            return;
        }
        window.openAddCostCenterModal({
            departmentLabel: row.department || '',
            companyCodeId:   $('#prCompanyCodeId').val()
        });
    });

    $(document).on('keydown', '#registerTable .pr-cc-open-add', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    /* When you return to this browser tab after adding cost centers elsewhere, refresh automatically. */
    let prTabWasHidden = false;
    $(document).on('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            prTabWasHidden = true;
            return;
        }
        if (!prTabWasHidden) {
            return;
        }
        prTabWasHidden = false;
        if ($('#dataView').hasClass('d-none') || !currentIds.length) {
            return;
        }
        window.clearTimeout(window.prVisRefreshTimer);
        window.prVisRefreshTimer = window.setTimeout(function () {
            refreshCurrentPayrollPreview(true, true);
        }, 400);
    });

    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted || !currentIds.length) {
            return;
        }
        if ($('#dataView').hasClass('d-none')) {
            return;
        }
        refreshCurrentPayrollPreview(true, true);
    });

    function renderDetail(data) {
        const h   = data.header     || {};
        const reg = data.register   || [];
        const ded = data.deductions || [];
        const meta = data.meta || {};
        const missingCc = parseInt(meta.departments_without_cost_center, 10) || 0;
        if ($('#prCostCenterBanner').length) {
            if (missingCc > 0) {
                const label = missingCc === 1 ? 'department' : 'departments';
                $('#prCostCenterBannerText').text(
                    missingCc + ' ' + label + ' still ' + (missingCc === 1 ? 'has' : 'have') +
                    ' no matching cost center. Use Add cost center below (or click NOT FOUND in the table), save, then Refresh — the report updates automatically.'
                );
                $('#prCostCenterBanner').removeClass('d-none');
            } else {
                $('#prCostCenterBanner').addClass('d-none');
            }
        }

        if ($('#prCompanyCodeId').length) {
            $('#prCompanyCodeId').val(h.company_code_id != null && h.company_code_id !== '' ? String(h.company_code_id) : '');
        }

        $('#infoCompany').text(h.company_name             || '—');
        $('#infoMonthPeriod').text(h.month_period          || '—');
        $('#infoPeriodCover').text(h.period_cover          || '—');
        $('#infoClass').html(classBadge(h.payroll_classification));
        $('#infoRunType').text(h.run_type                  || '—');

        $('#actionStripLabel').text(
            (h.company_name || '—') + ' · ' + (h.month_period || '—') +
            (h.payroll_classification ? ' · ' + h.payroll_classification : '')
        );

        const regCols = [
            { data:null, orderable:false, className:'dt-control text-center',
              defaultContent:'<i class="bx bx-chevron-right text-primary" style="cursor:pointer;font-size:1.2rem;line-height:1;"></i>', width:'36px' },
            { data:'department', className:'text-start' }
        ];
        if (showCostCenter) {
            regCols.push({ data:'cost_center', className:'text-start',
                render: function (v) {
                    if (!v || v === 'NOT FOUND') {
                        return '<span class="badge bg-label-danger pr-cc-open-add" style="cursor:pointer;" role="button" tabindex="0" title="Add cost center for this department">' +
                            escHtml(v || 'NOT FOUND') + '</span>';
                    }
                    return '<span class="badge bg-label-secondary">' + escHtml(String(v)) + '</span>';
                }
            });
        }
        regCols.push(
            { data:'manning',          className:'text-center', render: function(v){ return '<span class="badge bg-label-primary">'+(v??0)+'</span>'; } },
            { data:'gross_income',     className:'text-end',    render: function(v){ return '<span class="text-success fw-semibold">'+fmt(v)+'</span>'; } },
            { data:'total_deductions', className:'text-end',    render: function(v){ return '<span class="text-danger fw-semibold">'+fmt(v)+'</span>'; } },
            { data:'net_pay',          className:'text-end',    render: function(v){ return '<span class="text-primary fw-semibold">'+fmt(v)+'</span>'; } }
        );

        registerTable = $('#registerTable').DataTable({
            data:       reg,
            ordering:   false,
            paging:     true,
            searching:  true,
            lengthMenu: [[10,25,50,-1],[10,25,50,'All']],
            columns:    regCols,
            language: { emptyTable:'<span class="text-muted">No register rows.</span>' }
        });

        $('#registerTable tbody').off('click', 'td.dt-control').on('click', 'td.dt-control', function () {
            const tr  = $(this).closest('tr');
            const row = registerTable.row(tr);
            const ico = $(this).find('i');
            if (row.child.isShown()) {
                row.child.hide(); tr.removeClass('shown'); ico.css('transform','');
            } else {
                row.child(buildRegAccordion(row.data())).show(); tr.addClass('shown'); ico.css('transform','rotate(90deg)');
            }
        });

        const dedCols = [
            { data:null, orderable:false, className:'dt-control text-center',
              defaultContent:'<i class="bx bx-chevron-right text-primary" style="cursor:pointer;font-size:1.2rem;line-height:1;"></i>', width:'36px' },
            { data:'employee_id',   className:'text-start' },
            // { data:'employee_name', className:'text-start', render: function(v){ return v||'<em class="text-muted">—</em>'; } },
            { data:'total_deductions', className:'text-end', render: function(v){ return '<span class="text-danger fw-semibold">'+fmt(v)+'</span>'; } }
            ];

        deductionTable = $('#deductionTable').DataTable({
            data:       ded,
            ordering:   false,
            paging:     true,
            searching:  true,
            lengthMenu: [[10,25,50,-1],[10,25,50,'All']],
            columns:    dedCols,
            language: { emptyTable:'<span class="text-muted">No deduction rows.</span>' }
        });

        $('#deductionTable tbody').off('click', 'td.dt-control').on('click', 'td.dt-control', function () {
            const tr  = $(this).closest('tr');
            const row = deductionTable.row(tr);
            const ico = $(this).find('i');
            if (row.child.isShown()) {
                row.child.hide(); tr.removeClass('shown'); ico.css('transform','');
            } else {
                row.child(buildDedAccordion(row.data())).show(); tr.addClass('shown'); ico.css('transform','rotate(90deg)');
            }
        });

        $('#tab-deductions-btn').off('shown.bs.tab').on('shown.bs.tab', function () { if (deductionTable) deductionTable.columns.adjust().draw(false); });
        $('#tab-register-btn').off('shown.bs.tab').on('shown.bs.tab', function () { if (registerTable) registerTable.columns.adjust().draw(false); });

        document.getElementById('tab-register-btn').classList.add('active');
        document.getElementById('tab-deductions-btn').classList.remove('active');
        document.getElementById('tab-register').classList.add('show','active');
        document.getElementById('tab-deductions').classList.remove('show','active');

        $('#dataView').removeClass('d-none');
    }

    /* -----------------------------------------------------------------------
       ACCORDION BUILDERS
    ----------------------------------------------------------------------- */
    function buildRegAccordion(d) {
        function rows(items) {
            return items.map(function (i) {
                const v = parseFloat(i.value) || 0;
                if (v === 0) return '';
                return '<tr><td class="ps-3" style="font-size:.8125rem;">' + i.label + '</td>' +
                       '<td class="text-end pe-3" style="font-size:.8125rem;font-family:monospace;">' + fmt(v) + '</td></tr>';
            }).join('');
        }
        function group(title, cls, dot, items) {
            const body = rows(items);
            if (!body) return '';
            return '<div class="pu-cat-section open ' + cls + '">' +
                   '<div class="pu-cat-header"><div class="pu-cat-header-left">' +
                   '<span class="pu-cat-dot" style="background:' + dot + ';"></span>' +
                   '<span class="pu-cat-title">' + title + '</span></div>' +
                   '<span class="pu-cat-chevron bx bx-chevron-right"></span></div>' +
                   '<div class="pu-cat-body"><table class="pu-cat-items w-100"><tbody>' + body + '</tbody></table></div></div>';
        }
        return '<div style="padding:.75rem 1rem .75rem 2.5rem;background:#fafafa;">' +
               '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.625rem;">' +
               group('Earnings','pu-cat-income','#28c76f',[
                   {label:'Overtime',value:d.overtime},{label:'Gross Income',value:d.gross_income}
               ]) +
               group('Employee Deductions','pu-cat-deduction','#ff3e1d',[
                   {label:'SSS',value:d.sss},{label:'SSS MPF',value:d.sss_mpf},{label:'PHIC',value:d.phic},
                   {label:'HDMF',value:d.hdmf},{label:'Additional HDMF',value:d.additional_hdmf},
                   {label:'Withholding Tax',value:d.wtax},{label:'SSS Cal/Loan',value:d.sss_cal_loan_total},
                   {label:'HDMF Cal/Loan',value:d.hdmf_cal_loan_total},{label:'Other Loans',value:d.other_loan_deductions},
               ]) +
               group('Employer Share','pu-cat-benefit','#696cff',[
                   {label:'SSS EC Share',value:d.sss_ec_share},{label:'SSS ER Share',value:d.sss_er_share},
                   {label:'SSS MPF ER',value:d.sss_mpf_er},{label:'PHIC ER Share',value:d.phic_er_share},
                   {label:'HDMF ER Share',value:d.hdmf_er_share},
               ]) +
               '</div><div class="pu-grand-total"><span class="pu-grand-total-label">Net Pay</span>' +
               '<span class="pu-grand-total-val">' + fmt(d.net_pay) + '</span></div></div>';
    }

    function buildDedAccordion(d) {
        const deductions = d.deductions || [];
        if (deductions.length === 0) return '<div class="px-4 py-3 text-muted fst-italic" style="font-size:.8125rem;">No deductions on record.</div>';

        function badgeFor(l) {
            l = (l||'').toLowerCase();
            if (l.includes('hdmf')) return 'bg-label-primary';
            if (l.includes('sss'))  return 'bg-label-success';
            if (l.includes('lbr'))  return 'bg-label-warning';
            return 'bg-label-secondary';
        }

        const groups = {}, order = [];
        deductions.forEach(function (item) {
            const key = (item.label||'').trim() || item.adjustment_name || '—';
            if (!groups[key]) { groups[key]={label:key,badge:badgeFor(key),items:[]}; order.push(key); }
            groups[key].items.push(item);
        });

        const uid = 'ded_' + Math.random().toString(36).slice(2,7);
        let rowsHtml = '';
        order.forEach(function (key, gIdx) {
            const grp = groups[key];
            const bdg = '<span class="badge ' + grp.badge + '" style="font-size:.7rem;font-weight:600;">' + grp.label + '</span>';
            if (grp.items.length === 1) {
                rowsHtml += '<tr><td style="padding:.3rem .75rem;font-size:.8125rem;">' + bdg + '</td>' +
                            '<td style="padding:.3rem .75rem;font-size:.8125rem;text-align:right;font-family:monospace;">' + fmt(grp.items[0].amount) + '</td></tr>';
            } else {
                const total = grp.items.reduce(function(s,i){ return s+(parseFloat(i.amount)||0); }, 0);
                const colId = uid + '_g' + gIdx;
                const subs  = grp.items.map(function(item){
                    const rawName = (item.adjustment_name||'').trim();
                    const sub = rawName ? '<span class="text-muted" style="font-size:.72rem;">' + rawName + '</span>' : bdg;
                    return '<tr style="background:#f0f4f8;"><td style="padding:.2rem .75rem .2rem 2.25rem;font-size:.8rem;">' + sub + '</td>' +
                           '<td style="padding:.2rem .75rem;font-size:.8rem;text-align:right;font-family:monospace;">' + fmt(item.amount) + '</td></tr>';
                }).join('');
                rowsHtml += '<tr class="ded-group-header" data-bs-toggle="collapse" data-bs-target="#' + colId + '" style="cursor:pointer;user-select:none;">' +
                            '<td style="padding:.3rem .75rem;font-size:.8125rem;"><i class="bx bx-chevron-right me-1 ded-chevron" style="font-size:.9rem;vertical-align:middle;transition:transform .2s;"></i>' +
                            bdg + '<span class="ms-1 text-muted" style="font-size:.72rem;">' + grp.items.length + ' items</span></td>' +
                            '<td style="padding:.3rem .75rem;font-size:.8125rem;text-align:right;font-family:monospace;">' + fmt(total) + '</td></tr>' +
                            '<tr id="' + colId + '" class="collapse"><td colspan="2" style="padding:0;"><table style="width:100%;border-collapse:collapse;">' + subs + '</table></td></tr>';
            }
        });

        const script = '<script>(function(){document.querySelectorAll(\'[data-bs-target^="#' + uid + '"]\').forEach(function(h){var el=document.querySelector(h.getAttribute(\'data-bs-target\'));if(!el)return;el.addEventListener(\'show.bs.collapse\',function(){h.querySelector(\'.ded-chevron\').style.transform=\'rotate(90deg)\';});el.addEventListener(\'hide.bs.collapse\',function(){h.querySelector(\'.ded-chevron\').style.transform=\'\';});});})();<\/script>';
        return '<div style="padding:.5rem 1rem .5rem 2.75rem;background:#fafafa;"><table style="width:100%;border-collapse:collapse;"><tbody>' + rowsHtml + '</tbody></table>' + script + '</div>';
    }

    $(document).on('click', '.pu-cat-header', function () { $(this).closest('.pu-cat-section').toggleClass('open'); });

    /* -----------------------------------------------------------------------
       PREVIEW MODAL
    ----------------------------------------------------------------------- */
    const COLS = ['counter','doc_date','posting_date','doc_type','period','co_code','currency','reference','doc_header_text','account_type','account','spgl_indicator','amount_in_dc','tax_code','payment_terms','baseline_date','value_date','payment_method','cost_center','profit_center','assignment','text','reference_key_1','reference_key_2','reference_key_3','base_uom','quantity','amount_in_lc'];
    const NUM_COLS = new Set(['amount_in_dc','amount_in_lc','quantity']);

    function renderPreviewRows(rows, $tbody) {
        let lastGroup = null;
        rows.forEach(function (row) {
            const type  = row._type        || 'line_row';
            const group = row._group_label || '';
            if (group && group !== lastGroup) {
                lastGroup = group;
                $tbody.append('<tr class="pr-group-sep"><td colspan="' + COLS.length + '">' + group + '</td></tr>');
            }
            const $tr = $('<tr>');
            if (type === 'header_row') $tr.addClass('pr-row-header');
            if (type === 'total_row')  $tr.addClass('pr-row-total');
            COLS.forEach(function (key) {
                const val = row[key];
                const $td = $('<td>');
                if (val === '' || val == null) {
                    $td.addClass('td-blank').text('—');
                } else if (NUM_COLS.has(key)) {
                    $td.addClass('td-num').text(fmtAmt(val));
                } else if (key === 'account_type') {
                    const cls = val==='D'?'bg-label-primary':val==='K'?'bg-label-warning':'bg-label-secondary';
                    $td.html('<span class="badge ' + cls + ' rounded-pill">' + val + '</span>');
                } else {
                    $td.text(val);
                }
                $tr.append($td);
            });
            $tbody.append($tr);
        });
    }

    $('#previewReportBtn').on('click', function () {
        if (!currentIds.length) return;

        $('#glLoading,#accrualLoading').removeClass('d-none');
        $('#glTableWrap,#accrualTableWrap').addClass('d-none');
        $('#glTableBody,#accrualTableBody').empty();
        $('#glRowCount,#accrualRowCount').text('—');
        $('#downloadFromModal').prop('disabled', true);
        $('#previewModalMeta').text('Loading…');

        const modal = new bootstrap.Modal(document.getElementById('previewModal'));
        modal.show();

        $.ajax({
            url:         '../../index.php?controller=PayrollReport&action=generatePreview',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ summary_ids: currentIds }),
            success: function (res) {
                if (res.status !== 'success') {
                    $('#glLoading,#accrualLoading').addClass('d-none');
                    $('#downloadFromModal').prop('disabled', true);
                    const lines = res.detail_lines;
                    if (Array.isArray(lines) && lines.length) {
                        showToast('error', res.message || 'Failed to generate preview.', {
                            detailLines: lines,
                            detailTitle: 'Cost center required'
                        });
                    } else {
                        showToast('error', res.message || 'Failed to generate preview.');
                    }
                    return;
                }
                const rr = res.data.report  || [];
                const ar = res.data.accrual || [];
                renderPreviewRows(rr, $('#glTableBody'));
                renderPreviewRows(ar, $('#accrualTableBody'));
                $('#glLoading,#accrualLoading').addClass('d-none');
                $('#glTableWrap,#accrualTableWrap').removeClass('d-none');
                $('#glRowCount').text(rr.length + ' rows');
                $('#accrualRowCount').text(ar.length + ' rows');
                $('#previewModalMeta').text(rr.length + ' GL rows · ' + ar.length + ' accrual rows');
                $('#downloadFromModal').prop('disabled', false);
            },
            error: function () { showToast('error', 'Network error generating preview.'); }
        });
    });

    $('#downloadFromModal').on('click', function () {
        if (!currentIds.length) return;
        $('#exportIds').val(currentIds.join(','));
        $('#exportForm').submit();
        showToast('success', 'Download started...');
    });

    /* -----------------------------------------------------------------------
       DOWNLOAD
    ----------------------------------------------------------------------- */
    $('#downloadBtn').on('click', function () {
        if (!currentIds.length) return;
        const n = currentIds.length;
        showConfirm({
            title:       'Download Combined Report',
            message:     n === 1
                ? 'Download the Excel report for this payroll run?'
                : 'Download the Excel report for the ' + n + ' selected payroll runs?',
            subMessage:  'File will have two sheets: GL Report and Accrual.',
            confirmText: 'Yes, Download',
            confirmClass:'btn-success',
            onConfirm:   function () {
                $('#exportIds').val(currentIds.join(','));
                $('#exportForm').submit();
                showToast('success', 'Download started...');
            }
        });
    });

    /* -----------------------------------------------------------------------
       DEBUG (Super Admin only)
    ----------------------------------------------------------------------- */
    $('#debugBtn').on('click', function () {
        if (!currentIds.length || !isSuperAdmin) return;
        const debugId = currentIds[0];
        $('#debugContent').html('<div class="text-center py-4 text-muted"><i class="bx bx-loader-alt bx-spin me-1"></i> Loading…</div>');
        new bootstrap.Modal(document.getElementById('debugModal')).show();
        $.ajax({
            url:  '../../index.php?controller=PayrollReport&action=debugReport&id=' + debugId,
            type: 'GET',
            success: function (res) {
                if (res.status !== 'success') { $('#debugContent').html('<div class="alert alert-danger">' + (res.message||'Error') + '</div>'); return; }
                let prefix = '';
                if (currentIds.length > 1) {
                    prefix = '<div class="alert alert-info py-2 small mb-2">Debug is for summary <strong>#' + debugId + '</strong> (first of ' + currentIds.length + ' selected runs).</div>';
                }
                $('#debugContent').html(prefix + renderDebugHtml(res.data));
            },
            error: function () { $('#debugContent').html('<div class="alert alert-danger">Network error.</div>'); }
        });
    });

    function renderDebugHtml(d) {
        const dr = d.derived||{}, counters = d.counters_for_company||[], s = d.summary||{};
        const badge = function(v,ok){ return '<span class="badge '+(ok?'bg-label-success':'bg-label-danger')+'">'+v+'</span>'; };
        let html = '<table class="table table-sm table-bordered mb-3" style="font-size:.8125rem;"><tbody>' +
            '<tr><th style="width:40%">month_period</th><td><code>'+(s.month_period||'—')+'</code></td></tr>' +
            '<tr><th>period_cover</th><td><code>'+(s.period_cover||'—')+'</code></td></tr>' +
            '<tr><th>classification</th><td><code>'+(s.payroll_classification||'<em class="text-danger">EMPTY</em>')+'</code></td></tr>' +
            '<tr><th>company_code_id</th><td><code>'+dr.company_code_id+'</code></td></tr>' +
            '</tbody></table>' +
            '<table class="table table-sm table-bordered mb-3" style="font-size:.8125rem;"><tbody>' +
            '<tr><th style="width:40%">Period</th><td>'+badge(dr.is_1st_period?'1ST':'2ND',true)+' keyword: <code>'+dr.period_keyword+'</code></td></tr>' +
            '<tr><th>Classification</th><td>'+(dr.classification_raw?'<code>'+dr.classification_raw+'</code>':badge('EMPTY',false))+
            (dr.classification_raw!==dr.classification_used?' ? <code class="text-success fw-bold">'+dr.classification_used+'</code>':'')+
            '</td></tr></tbody></table>';
        if (!counters.length) {
            html += '<div class="alert alert-warning">No counters for company_code_id = <strong>'+dr.company_code_id+'</strong>.</div>';
        } else {
            html += '<table class="table table-sm table-bordered" style="font-size:.8125rem;"><thead class="table-light"><tr><th>code</th><th>name</th><th>status</th><th>period</th><th>class</th></tr></thead><tbody>';
            counters.forEach(function(c){
                const n=(c.counter_name||'').toUpperCase(),ph=n.includes(dr.period_keyword),ch=dr.classification_used?n.includes(dr.classification_used):null;
                html+='<tr><td><code>'+c.counter_code+'</code></td><td><code>'+c.counter_name+'</code></td><td>'+badge(c.counter_status==1?'active':'inactive',c.counter_status==1)+'</td><td>'+badge(ph?'YES':'NO',ph)+'</td><td>'+(ch===null?'—':badge(ch?'YES':'NO',ch))+'</td></tr>';
            });
            html += '</tbody></table>';
        }
        html += (d.resolved_counter && d.resolved_counter !== '')
            ? '<div class="alert alert-success mt-2">Resolved: <strong>'+d.resolved_counter+'</strong></div>'
            : '<div class="alert alert-danger mt-2">No counter resolved.</div>';
        return html;
    }

    /* -----------------------------------------------------------------------
       INIT
    ----------------------------------------------------------------------- */
    loadSummaries();
});
