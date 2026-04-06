$(document).ready(function () {

    /* ═══════════════════════════════════════════════════════════════════════
       STATE
    ═══════════════════════════════════════════════════════════════════════ */
    let summaryTable   = null;
    let selectedIds    = [];      // summary_id array of checked rows
    let previewReports = [];
    let currentReportPage = 1;

    /* ═══════════════════════════════════════════════════════════════════════
       STEP HELPERS
    ═══════════════════════════════════════════════════════════════════════ */
    function setStep(num) {
        for (let i = 1; i <= 3; i++) {
            const $step = $('#step' + i);
            $step.removeClass('active done');
            if (i < num)  $step.addClass('done');
            if (i === num) $step.addClass('active');

            const $num = $('#stepNum' + i);
            if (i < num) {
                $num.html('<i class="bx bx-check" style="font-size:.875rem;"></i>');
            } else if (i === num) {
                if (i === 1) $num.html('<i class="bx bx-list-check" style="font-size:.875rem;"></i>');
                else if (i === 2) $num.html('<i class="bx bx-cog bx-spin" style="font-size:.875rem;"></i>');
                else if (i === 3) $num.html('<i class="bx bx-download" style="font-size:.875rem;"></i>');
            } else {
                $num.text(i);
            }
        }
    }

    /* ═══════════════════════════════════════════════════════════════════════
       LOAD SUMMARIES
    ═══════════════════════════════════════════════════════════════════════ */
    function loadSummaries() {
        $.ajax({
            url:  '../../index.php?controller=PayrollReport&action=getSummaries',
            type: 'GET',
            success: function (res) {
                if (res.status !== 'success') {
                    showToast('error', 'Failed to load summaries.');
                    return;
                }
                buildSummaryTable(res.data || []);
            },
            error: function () {
                showToast('error', 'Network error loading summaries.');
            }
        });
    }

    /* ═══════════════════════════════════════════════════════════════════════
       SUMMARY DATATABLE
    ═══════════════════════════════════════════════════════════════════════ */
    function buildSummaryTable(data) {
        if ($.fn.DataTable.isDataTable('#summaryTable')) {
            $('#summaryTable').DataTable().destroy();
        }

        summaryTable = $('#summaryTable').DataTable({
            data:     data,
            ordering: true,
            paging:   true,
            searching: true,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'All']],
            columns: [
                {
                    data:      null,
                    orderable: false,
                    className: 'dt-select',
                    render: function (d, t, row) {
                        return `<input type="checkbox" class="form-check-input row-cb mt-0"
                                       data-id="${row.summary_id}">`;
                    }
                },
                { data: 'company_name',           defaultContent: '—' },
                { data: 'month_period',            defaultContent: '—' },
                { data: 'period_cover',            defaultContent: '—' },
                {
                    data: 'payroll_classification',
                    defaultContent: '—',
                    render: function (val) {
                        if (!val) return '—';
                        const colMap = {
                            'OFFICE':    'bg-label-primary',
                            'WAREHOUSE': 'bg-label-warning',
                            'PROMO':     'bg-label-info',
                            'MANAGER':   'bg-label-success',
                        };
                        const cls = colMap[val.toUpperCase()] || 'bg-label-secondary';
                        return `<span class="badge ${cls} rounded-pill">${val}</span>`;
                    }
                },
                { data: 'run_type',    defaultContent: '—' },
                {
                    data: 'uploaded_at',
                    defaultContent: '—',
                    render: function (val) {
                        if (!val) return '—';
                        const d = new Date(val);
                        return isNaN(d) ? val : d.toLocaleString('en-PH', {
                            year: 'numeric', month: 'short', day: '2-digit',
                            hour: '2-digit', minute: '2-digit'
                        });
                    }
                },
            ],
            language: {
                emptyTable: '<span class="text-muted">No payroll records found.</span>',
                zeroRecords: '<span class="text-muted">No matching records.</span>',
            },
            drawCallback: function () {
                syncSelectAllState();
            }
        });

        setStep(1);
    }

    /* ═══════════════════════════════════════════════════════════════════════
       CHECKBOX LOGIC
    ═══════════════════════════════════════════════════════════════════════ */
    // Row checkbox toggle
    $('#summaryTable').on('change', '.row-cb', function () {
        const id  = parseInt($(this).data('id'), 10);
        const idx = selectedIds.indexOf(id);
        if (this.checked && idx === -1) selectedIds.push(id);
        else if (!this.checked && idx > -1) selectedIds.splice(idx, 1);
        updateSelectionUI();
    });

    // Select-all header checkbox
    $('#selectAll').on('change', function () {
        const checked = this.checked;
        $('#summaryTable .row-cb').each(function () {
            const id = parseInt($(this).data('id'), 10);
            const idx = selectedIds.indexOf(id);
            if (checked && idx === -1) selectedIds.push(id);
            else if (!checked && idx > -1) selectedIds.splice(idx, 1);
            this.checked = checked;
        });
        updateSelectionUI();
    });

    function syncSelectAllState() {
        const $cbs      = $('#summaryTable .row-cb');
        const totalVisible = $cbs.length;
        if (totalVisible === 0) {
            $('#selectAll').prop({ checked: false, indeterminate: false });
            return;
        }

        $cbs.each(function () {
            const id = parseInt($(this).data('id'), 10);
            this.checked = selectedIds.includes(id);
        });

        const checkedCount = $cbs.filter(':checked').length;
        $('#selectAll').prop({
            checked:       checkedCount === totalVisible,
            indeterminate: checkedCount > 0 && checkedCount < totalVisible,
        });

        updateSelectionUI();
    }

    function updateSelectionUI() {
        const count = selectedIds.length;
        $('#selCount').text(count);
        $('#generateBtn').prop('disabled', count === 0);
        $('#debugBtn').prop('disabled', count === 0);
        $('#previewUploadBtn').prop('disabled', count !== 1);
    }

    /* ═══════════════════════════════════════════════════════════════════════
       DEBUG COUNTER
    ═══════════════════════════════════════════════════════════════════════ */
    $('#debugBtn').on('click', function () {
        if (selectedIds.length === 0) return;
        const id = selectedIds[0];

        $('#debugContent').html('<div class="text-center py-4 text-muted"><i class="bx bx-loader-alt bx-spin me-1"></i> Loading…</div>');
        new bootstrap.Modal(document.getElementById('debugModal')).show();

        $.ajax({
            url:  '../../index.php?controller=PayrollReport&action=debugReport&id=' + id,
            type: 'GET',
            success: function (res) {
                if (res.status !== 'success') {
                    $('#debugContent').html('<div class="alert alert-danger">' + (res.message || 'Error') + '</div>');
                    return;
                }
                renderDebug(res.data);
            },
            error: function () {
                $('#debugContent').html('<div class="alert alert-danger">Network error.</div>');
            }
        });
    });

    $('#previewUploadBtn').on('click', function () {
        if (selectedIds.length !== 1) return;
        const id = selectedIds[0];
        const $modalBody = $('#uploadedPreviewLoading');
        $modalBody.removeClass('d-none');
        $('#uploadedPreviewContent').addClass('d-none');

        const modal = new bootstrap.Modal(document.getElementById('uploadedPreviewModal'));
        modal.show();

        $.ajax({
            url: '../../index.php?controller=PayrollReport&action=getUploadedPreview&id=' + id,
            type: 'GET',
            success: function (res) {
                if (res.status !== 'success') {
                    showToast('error', res.message || 'Failed to load uploaded preview.');
                    modal.hide();
                    return;
                }
                renderUploadedPreview(res.data || {});
                $('#uploadedPreviewLoading').addClass('d-none');
                $('#uploadedPreviewContent').removeClass('d-none');
            },
            error: function () {
                showToast('error', 'Network error while loading uploaded preview.');
                modal.hide();
            }
        });
    });

    function renderDebug(d) {
        const derived  = d.derived  || {};
        const counters = d.counters_for_company || [];
        const summary  = d.summary  || {};

        const badge = (v, ok) => `<span class="badge ${ok ? 'bg-label-success' : 'bg-label-danger'}">${v}</span>`;

        let html = `
          <h6 class="text-uppercase fw-bold text-muted mb-2" style="font-size:.6875rem;letter-spacing:.04em;">Summary (DB values)</h6>
          <table class="table table-sm table-bordered mb-3" style="font-size:.8125rem;">
            <tbody>
              <tr><th style="width:40%">month_period</th><td><code>${summary.month_period || '—'}</code></td></tr>
              <tr><th>period_cover</th><td><code>${summary.period_cover || '—'}</code></td></tr>
              <tr><th>payroll_classification</th><td><code>${summary.payroll_classification || '<em class="text-danger">EMPTY</em>'}</code></td></tr>
              <tr><th>company_code_id (FK)</th><td><code>${derived.company_code_id}</code></td></tr>
            </tbody>
          </table>

          <h6 class="text-uppercase fw-bold text-muted mb-2" style="font-size:.6875rem;letter-spacing:.04em;">Derived lookup values</h6>
          <table class="table table-sm table-bordered mb-3" style="font-size:.8125rem;">
            <tbody>
              <tr><th style="width:40%">Period detected</th><td>${badge(derived.is_1st_period ? '1ST period' : '2ND period', true)} &nbsp; keyword: <code>${derived.period_keyword}</code></td></tr>
              <tr>
                <th>Classification (raw → expanded)</th>
                <td>
                  ${derived.classification_raw ? '<code>' + derived.classification_raw + '</code>' : badge('EMPTY', false)}
                  ${(derived.classification_raw && derived.classification_raw !== derived.classification_used)
                      ? ' &rarr; <code class="text-success fw-bold">' + derived.classification_used + '</code> <span class="text-muted">(expanded)</span>'
                      : ' <span class="text-muted">(no expansion needed)</span>'}
                </td>
              </tr>
            </tbody>
          </table>

          <h6 class="text-uppercase fw-bold text-muted mb-2" style="font-size:.6875rem;letter-spacing:.04em;">
            Counters for company_code_id = ${derived.company_code_id}
            <span class="badge bg-label-secondary ms-1">${counters.length} found</span>
          </h6>`;

        if (counters.length === 0) {
            html += `<div class="alert alert-warning">No counters exist for company_code_id = <strong>${derived.company_code_id}</strong>. Check that the counter maintenance has matching company_code_id values.</div>`;
        } else {
            html += `<table class="table table-sm table-bordered mb-3" style="font-size:.8125rem;">
              <thead class="table-light"><tr><th>counter_code</th><th>counter_name</th><th>company_code_id</th><th>status</th><th>period match</th><th>class match</th></tr></thead>
              <tbody>`;
            counters.forEach(function (c) {
                const name       = (c.counter_name || '').toUpperCase();
                const periodHit  = name.includes(derived.period_keyword);
                const classHit   = derived.classification_used ? name.includes(derived.classification_used) : '—';
                const statusOk   = String(c.counter_status) === '1';
                html += `<tr>
                  <td><code>${c.counter_code}</code></td>
                  <td><code>${c.counter_name}</code></td>
                  <td>${c.company_code_id}</td>
                  <td>${badge(c.counter_status === '1' || c.counter_status === 1 ? 'active' : 'inactive', statusOk)}</td>
                  <td>${badge(periodHit ? 'YES' : 'NO', periodHit)}</td>
                  <td>${typeof classHit === 'string' ? classHit : badge(classHit ? 'YES' : 'NO', classHit)}</td>
                </tr>`;
            });
            html += `</tbody></table>`;
        }

        const resolvedOk = d.resolved_counter && d.resolved_counter !== '';
        html += `<h6 class="text-uppercase fw-bold text-muted mb-2" style="font-size:.6875rem;letter-spacing:.04em;">Resolution result</h6>`;
        html += resolvedOk
            ? `<div class="alert alert-success">Counter resolved: <strong>${d.resolved_counter}</strong></div>`
            : `<div class="alert alert-danger">No counter found. See the table above for mismatches.</div>`;

        $('#debugContent').html(html);
    }

    /* ═══════════════════════════════════════════════════════════════════════
       GENERATE REPORT
    ═══════════════════════════════════════════════════════════════════════ */
    $('#generateBtn').on('click', function () {
        if (selectedIds.length === 0) return;
        generateReport(selectedIds.slice());
    });

    function generateReport(ids) {
        setStep(2);

        // Show preview card with loading state
        $('#previewSection').show();
        $('#previewLoading').removeClass('d-none');
        $('#previewEmpty').addClass('d-none');
        $('#previewCards').empty();

        $('html, body').animate({ scrollTop: $('#previewSection').offset().top - 20 }, 300);

        $.ajax({
            url:         '../../index.php?controller=PayrollReport&action=generateReport',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ summary_ids: ids }),
            success: function (res) {
                $('#previewLoading').addClass('d-none');
                if (res.status !== 'success') {
                    showToast('error', res.message || 'Failed to generate report.');
                    setStep(1);
                    return;
                }

                const rows = res.data || [];
                const grouped = splitRowsByReport(rows).filter(r => (r.rows || []).length > 0);

                if (grouped.length === 0) {
                    $('#previewEmpty').removeClass('d-none');
                    setStep(1);
                    return;
                }

                renderPreviews(grouped);
                setStep(3);
            },
            error: function () {
                $('#previewLoading').addClass('d-none');
                showToast('error', 'Network error during report generation.');
                setStep(1);
            }
        });
    }

    /* ═══════════════════════════════════════════════════════════════════════
       RENDER PREVIEW TABLE
    ═══════════════════════════════════════════════════════════════════════ */
    const COLS = [
        'counter', 'doc_date', 'posting_date', 'doc_type', 'period',
        'co_code', 'currency', 'reference', 'doc_header_text',
        'account_type', 'account',
        'spgl_indicator', 'amount_in_dc', 'tax_code', 'payment_terms',
        'baseline_date', 'value_date', 'payment_method',
        'cost_center', 'profit_center', 'assignment', 'text',
        'reference_key_1', 'reference_key_2', 'reference_key_3',
        'base_uom', 'quantity', 'amount_in_lc',
    ];

    // Columns where numbers should be right-aligned and formatted
    const NUM_COLS = new Set(['amount_in_dc', 'quantity', 'amount_in_lc']);

    function fmtAmt(val) {
        const n = parseFloat(val);
        if (isNaN(n)) return val;
        return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function splitRowsByReport(rows) {
        const groups = new Map();
        rows.forEach(function (row) {
            const label = row._group_label || 'Report';
            if (!groups.has(label)) {
                const m = String(label).match(/Summary\s*#\s*(\d+)/i);
                groups.set(label, {
                    summaryId: m ? parseInt(m[1], 10) : null,
                    label: label,
                    rows: []
                });
            }
            groups.get(label).rows.push(row);
        });
        return Array.from(groups.values());
    }

    function renderPreviews(resultSets) {
        const $cards = $('#previewCards').empty();
        let totalRows = 0;
        previewReports = resultSets;
        currentReportPage = 1;
        const now = new Date().toLocaleString('en-PH', {
            month: 'short', day: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });

        resultSets.forEach(function (set) {
            totalRows += (set.rows || []).length;
        });

        $cards.html(`
          <div class="pr-preview-card">
            <div class="pr-preview-card-header">
              <div>
                <h6 class="mb-0 fw-semibold" id="reportPageTitle">—</h6>
                <small class="text-muted" id="reportPageRows">—</small>
              </div>
              <button class="btn btn-success btn-sm" id="exportCurrentBtn">
                <i class="bx bx-download me-1"></i>Export Current Report
              </button>
            </div>
            <div class="preview-table-wrap mb-3">
              ${buildPreviewTableTemplate('previewBodyMain')}
            </div>
            <div class="pr-preview-footer">
              <small class="text-muted" id="reportPageInfo">Page 1 of 1</small>
              <div class="d-flex gap-1">
                <button class="btn btn-outline-secondary btn-sm" id="reportPrevBtn">Prev</button>
                <button class="btn btn-outline-secondary btn-sm" id="reportNextBtn">Next</button>
              </div>
            </div>
          </div>
        `);

        renderCurrentReportPage();

        $('#previewMeta').text(`${resultSets.length} report(s) · ${totalRows} row(s) · ${now}`);
        showToast('success', `${resultSets.length} report preview(s) generated.`);
    }

    function renderCurrentReportPage() {
        const reportCount = previewReports.length;
        if (reportCount === 0) return;
        if (currentReportPage < 1) currentReportPage = 1;
        if (currentReportPage > reportCount) currentReportPage = reportCount;

        const report = previewReports[currentReportPage - 1];
        if (!report) return;
        const rows = report.rows || [];
        const title = report.label || rows.find(r => !!r._group_label)?._group_label || `Summary #${report.summaryId || currentReportPage}`;

        const $tbody = $('#previewBodyMain').empty();
        renderPreviewRows(rows, $tbody);

        $('#reportPageTitle').text(title);
        $('#reportPageRows').text(`${rows.length} row(s)`);
        $('#reportPageInfo').text(`Page ${currentReportPage} of ${reportCount}`);
        $('#reportPrevBtn').prop('disabled', currentReportPage <= 1);
        $('#reportNextBtn').prop('disabled', currentReportPage >= reportCount);
        $('#exportCurrentBtn').prop('disabled', !report.summaryId).attr('data-summary-id', report.summaryId || '');
    }

    function renderPreviewRows(rows, $tbody) {
        let lastGroup = null;

        rows.forEach(function (row) {
            const rowType    = row['_type']        || 'line_row';
            const groupLabel = row['_group_label'] || '';

            // ── Group separator row ──────────────────────────────────────
            if (groupLabel && groupLabel !== lastGroup) {
                lastGroup = groupLabel;
                const $sep = $('<tr class="pr-group-sep">');
                $sep.append(
                    $('<td>').attr('colspan', COLS.length)
                             .html('<i class="bx bx-file-blank me-1"></i>' + groupLabel)
                );
                $tbody.append($sep);
            }

            const $tr = $('<tr>');

            // Row type styling
            if (rowType === 'header_row')  $tr.addClass('pr-row-header');
            if (rowType === 'total_row')   $tr.addClass('pr-row-total');
            if (rowType === 'line_row')    $tr.addClass('pr-row-line');

            COLS.forEach(function (key) {
                const raw = row[key];
                const val = (raw === '' || raw === null || raw === undefined) ? '' : raw;
                const $td = $('<td>');

                if (val === '') {
                    $td.addClass('td-blank').text('—');
                } else if (NUM_COLS.has(key)) {
                    $td.addClass('td-num').text(fmtAmt(val));
                } else {
                    $td.text(val);
                }

                // Account type badge
                if (key === 'account_type' && val !== '') {
                    const cls = val === 'D' ? 'bg-label-primary'
                              : val === 'K' ? 'bg-label-warning'
                              : 'bg-label-secondary';
                    $td.empty().append(`<span class="badge ${cls} rounded-pill">${val}</span>`);
                }

                $tr.append($td);
            });

            $tbody.append($tr);
        });
    }

    /* ═══════════════════════════════════════════════════════════════════════
       EXPORT
    ═══════════════════════════════════════════════════════════════════════ */
    $('#previewCards').on('click', '#exportCurrentBtn', function () {
        const id = String($(this).attr('data-summary-id') || '').trim();
        if (!id) return;
        $('#exportIds').val(id);
        $('#exportForm').submit();
        showToast('success', `Download started for summary ${id}.`);
    });

    $('#previewCards').on('click', '#reportPrevBtn', function () {
        currentReportPage = Math.max(1, currentReportPage - 1);
        renderCurrentReportPage();
    });

    $('#previewCards').on('click', '#reportNextBtn', function () {
        currentReportPage = Math.min(previewReports.length, currentReportPage + 1);
        renderCurrentReportPage();
    });

    function renderUploadedPreview(data) {
        const h = data.header || {};
        const register = data.register || [];
        const deductions = data.deductions || [];

        $('#upCompany').text(h.company_name || '—');
        $('#upMonthPeriod').text(h.month_period || '—');
        $('#upPeriodCover').text(h.period_cover || '—');
        $('#upClass').text(h.payroll_classification || '—');
        $('#upRunType').text(h.run_type || '—');

        const $reg = $('#uploadedRegisterBody').empty();
        register.forEach(function (r) {
            $reg.append(`
              <tr>
                <td>${r.department || '—'}</td>
                <td>${r.cost_center || '—'}</td>
                <td class="text-center">${r.manning ?? 0}</td>
                <td class="text-end">${fmtAmt(r.gross_income ?? 0)}</td>
                <td class="text-end">${fmtAmt(r.total_deductions ?? 0)}</td>
                <td class="text-end">${fmtAmt(r.net_pay ?? 0)}</td>
              </tr>
            `);
        });
        if (register.length === 0) {
            $reg.append('<tr><td colspan="6" class="text-center text-muted py-3">No payroll register rows.</td></tr>');
        }

        const $ded = $('#uploadedDeductionBody').empty();
        deductions.forEach(function (d) {
            const sub = (d.deductions || []).map(function (x) {
                const label = x.label || x.adjustment_name || 'ADJUSTMENT';
                const raw = (x.adjustment_name && x.adjustment_name !== label) ? ` <span class="text-muted">(${x.adjustment_name})</span>` : '';
                return `<div class="small">${label}${raw}: <span class="float-end">${fmtAmt(x.amount || 0)}</span></div>`;
            }).join('');
            $ded.append(`
              <tr>
                <td>${d.employee_id || '—'}</td>
                <td>${d.employee_name || '—'}</td>
                <td class="text-end">${fmtAmt(d.total_deductions || 0)}</td>
                <td style="min-width:280px">${sub || '<span class="text-muted">—</span>'}</td>
              </tr>
            `);
        });
        if (deductions.length === 0) {
            $ded.append('<tr><td colspan="4" class="text-center text-muted py-3">No deduction rows.</td></tr>');
        }
    }

    /* ═══════════════════════════════════════════════════════════════════════
       RESET
    ═══════════════════════════════════════════════════════════════════════ */
    $('#resetBtn').on('click', function () {
        $('#previewSection').hide();
        $('#previewCards').empty();
        $('#previewMeta').text('—');
        previewReports = [];
        currentReportPage = 1;
        selectedIds    = [];
        $('#exportIds').val('');
        updateSelectionUI();
        $('#selectAll').prop({ checked: false, indeterminate: false });
        if (summaryTable) {
            $('#summaryTable .row-cb').prop('checked', false);
        }
        setStep(1);
        $('html, body').animate({ scrollTop: 0 }, 300);
    });

    /* ═══════════════════════════════════════════════════════════════════════
       INIT
    ═══════════════════════════════════════════════════════════════════════ */
    function buildPreviewTableTemplate(tbodyId = '') {
        return `
          <table class="preview-table">
            <thead>
              <tr>
                <th class="grp-filled" colspan="11">Document Info</th>
                <th class="grp-blank"  colspan="7">Blank (reserved)</th>
                <th class="grp-blank"  colspan="10">Blank (reserved)</th>
              </tr>
              <tr>
                <th>COUNTER</th>
                <th>DOC DATE</th>
                <th>POSTING DATE</th>
                <th>DOC TYPE</th>
                <th>PERIOD</th>
                <th>CO CODE</th>
                <th>CURRENCY</th>
                <th>REFERENCE</th>
                <th>DOC HEADER TEXT</th>
                <th>ACCOUNT TYPE</th>
                <th>ACCOUNT</th>
                <th>SPGL IND.</th>
                <th>AMT IN DC</th>
                <th>TAX CODE</th>
                <th>PMT TERMS</th>
                <th>BASE DATE</th>
                <th>VALUE DATE</th>
                <th>PMT METHOD</th>
                <th>COST CTR</th>
                <th>PROFIT CTR</th>
                <th>ASSIGNMENT</th>
                <th>TEXT</th>
                <th>REF KEY 1</th>
                <th>REF KEY 2</th>
                <th>REF KEY 3</th>
                <th>BASE UOM</th>
                <th>QUANTITY</th>
                <th>AMT IN LC</th>
              </tr>
            </thead>
            <tbody ${tbodyId ? `id="${tbodyId}"` : ''}></tbody>
          </table>`;
    }

    loadSummaries();
});
