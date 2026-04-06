$(document).ready(function () {

    /* ═══════════════════════════════════════════════════════════════════════
       STATE
    ═══════════════════════════════════════════════════════════════════════ */
    let summaryTable   = null;
    let selectedIds    = [];      // summary_id array of checked rows
    let lastReportRows = [];      // last generated rows (for export reference)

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
       TOAST
    ═══════════════════════════════════════════════════════════════════════ */
    function showToast(type, message) {
        const icon = type === 'success' ? 'bx-check-circle text-success'
                   : type === 'error'   ? 'bx-x-circle text-danger'
                   : 'bx-info-circle text-primary';
        const id = 'toast-' + Date.now();
        const html = `
          <div id="${id}" class="toast align-items-center border-0 shadow-sm mb-2" role="alert">
            <div class="d-flex">
              <div class="toast-body d-flex align-items-center gap-2" style="font-size:.8125rem;">
                <i class="bx ${icon}" style="font-size:1rem;"></i>
                <span>${message}</span>
              </div>
              <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
          </div>`;
        $('#toast-container').append(html);
        const el = document.getElementById(id);
        if (el) {
            const t = new bootstrap.Toast(el, { delay: 4000 });
            t.show();
            el.addEventListener('hidden.bs.toast', () => el.remove());
        }
    }

    /* ═══════════════════════════════════════════════════════════════════════
       LOAD SUMMARIES
    ═══════════════════════════════════════════════════════════════════════ */
    function loadSummaries() {
        $.ajax({
            url:  '../../index.php?controller=Accrual&action=getSummaries',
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
            url:  '../../index.php?controller=Accrual&action=debugReport&id=' + id,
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
        $('#uploadedPreviewLoading').removeClass('d-none');
        $('#uploadedPreviewContent').addClass('d-none');
        const modal = new bootstrap.Modal(document.getElementById('uploadedPreviewModal'));
        modal.show();

        $.ajax({
            url: '../../index.php?controller=Accrual&action=getUploadedPreview&id=' + id,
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
        $('#previewTableWrap').hide();

        $('html, body').animate({ scrollTop: $('#previewSection').offset().top - 20 }, 300);

        $.ajax({
            url:         '../../index.php?controller=Accrual&action=generateReport',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ summary_ids: ids }),
            success: function (res) {
                $('#previewLoading').addClass('d-none');

                if (res.status !== 'success') {
                    showToast('error', res.message || 'Failed to generate accrual report.');
                    setStep(1);
                    return;
                }

                const rows = res.data || [];
                lastReportRows = rows;

                if (rows.length === 0) {
                    $('#previewEmpty').removeClass('d-none');
                    setStep(1);
                    return;
                }

                renderPreview(rows, ids);
                setStep(3);
            },
            error: function () {
                $('#previewLoading').addClass('d-none');
                showToast('error', 'Network error during accrual report generation.');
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

    function renderPreview(rows, ids) {
        const $tbody = $('#previewBody').empty();

        rows.forEach(function (row) {
            const $tr = $('<tr>');
            COLS.forEach(function (key) {
                const val = row[key] ?? '';
                const $td = $('<td>');
                if (val === '') {
                    $td.addClass('td-blank').text('—');
                } else {
                    $td.text(val);
                }
                $tr.append($td);
            });
            $tbody.append($tr);
        });

        // Update meta
        const now = new Date().toLocaleString('en-PH', {
            month: 'short', day: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
        $('#previewMeta').text(`${rows.length} row(s) generated · ${now}`);

        // Store selected IDs for export
        $('#exportIds').val(ids.join(','));

        $('#previewTableWrap').show();
        showToast('success', `Accrual report generated: ${rows.length} row(s) ready.`);
    }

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
                <td class="text-end">${(parseFloat(r.gross_income || 0)).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2})}</td>
                <td class="text-end">${(parseFloat(r.total_deductions || 0)).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2})}</td>
                <td class="text-end">${(parseFloat(r.net_pay || 0)).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2})}</td>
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
                return `<div class="small">${label}${raw}: <span class="float-end">${(parseFloat(x.amount || 0)).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2})}</span></div>`;
            }).join('');
            $ded.append(`
              <tr>
                <td>${d.employee_id || '—'}</td>
                <td>${d.employee_name || '—'}</td>
                <td class="text-end">${(parseFloat(d.total_deductions || 0)).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2})}</td>
                <td style="min-width:280px">${sub || '<span class="text-muted">—</span>'}</td>
              </tr>
            `);
        });
        if (deductions.length === 0) {
            $ded.append('<tr><td colspan="4" class="text-center text-muted py-3">No deduction rows.</td></tr>');
        }
    }

    /* ═══════════════════════════════════════════════════════════════════════
       EXPORT
    ═══════════════════════════════════════════════════════════════════════ */
    $('#exportBtn').on('click', function () {
        const ids = $('#exportIds').val();
        if (!ids) {
            showToast('error', 'No accrual report to export. Please generate first.');
            return;
        }
        $('#exportForm').submit();
        showToast('success', 'Download started.');
    });

    /* ═══════════════════════════════════════════════════════════════════════
       RESET
    ═══════════════════════════════════════════════════════════════════════ */
    $('#resetBtn').on('click', function () {
        $('#previewSection').hide();
        $('#previewBody').empty();
        $('#previewMeta').text('—');
        lastReportRows = [];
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
    loadSummaries();
});
