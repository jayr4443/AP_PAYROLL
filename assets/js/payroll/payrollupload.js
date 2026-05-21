$(document).ready(function () {

    // uploadedFiles stores ONLY lightweight metadata {file_id, filename, header}.
    // The actual row data lives in the PHP session and is fetched page-by-page
    // via server-side DataTables.
    let uploadedFiles    = [];
    let filesToUpload    = [];
    let payrollTable     = null;
    let deductionTable   = null;
    let currentFileId    = null;
    /** Prevents duplicate submit while save request is in flight (button stays enabled). */
    let payrollSubmitInFlight = false;

    // -- Helpers ------------------------------------------------------------

    function generateFileId() {
        return 'tmp_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    function formatCurrency(amount) {
        return '? ' + parseFloat(amount || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function formatFileSize(bytes) {
        if (bytes < 1024)    return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    // Bootstrap d-none is !important — must use class toggle, not jQuery show/hide.
    function show($el) { $el.removeClass('d-none'); }
    function hide($el) { $el.addClass('d-none');    }

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /** While saving to DB: hide tables / submit strip; show minimal empty-state copy (toast carries primary feedback). */
    function setPayrollSubmitWorkspaceBusy(busy) {
        const $zones = $('#fileControlsSection, #payrollHeaderInfo, #payrollTableContainer, #submitSection');
        const $empty   = $('#noFileMessage');
        const $icon    = $('#puEmptyIcon');
        const $title   = $('#puEmptyTitle');
        const $sub     = $('#puEmptySub');

        if (busy) {
            $zones.addClass('d-none');
            $empty.removeClass('d-none');
            if ($icon.length) {
                $icon.removeClass('bx-cloud-upload').addClass('bx-loader-alt bx-spin').css('color', '#696cff');
            }
            if ($title.length) {
                $title.text('Submitting payroll reports…');
            }
            if ($sub.length) {
                $sub.removeClass('d-none').text('You can keep using the app — we’ll toast you when this finishes.');
            }
        } else {
            if ($icon.length) {
                $icon.removeClass('bx-loader-alt bx-spin').addClass('bx-cloud-upload').css('color', '');
            }
            if ($title.length) {
                $title.text('No payroll files loaded');
            }
            if ($sub.length) {
                $sub.addClass('d-none').text('');
            }
            updateFileSelector();
        }
    }

    /** Remove deep-link params after loading so refresh is clean */
    function stripSubmittedParamsFromUrl() {
        try {
            const u = new URL(window.location.href);
            if (!u.searchParams.has('summary_ids') && !u.searchParams.has('fn')) {
                return;
            }
            u.searchParams.delete('summary_ids');
            u.searchParams.delete('fn');
            const qs  = u.searchParams.toString();
            const next = u.pathname + (qs ? '?' + qs : '') + u.hash;
            window.history.replaceState({}, '', next);
        } catch (e) { /* ignore */ }
    }

    /** Notification link: ?summary_ids=1,2&fn=… — show saved runs in the system */
    function tryLoadSubmittedFromUrl() {
        const params = new URLSearchParams(window.location.search);
        const raw    = (params.get('summary_ids') || '').trim();
        if (!raw) {
            return;
        }

        const fnParam = params.get('fn');
        let filenames = [];
        if (fnParam) {
            try {
                const parsed = JSON.parse(fnParam);
                filenames = Array.isArray(parsed) ? parsed : [];
            } catch (e1) {
                try {
                    const parsed = JSON.parse(decodeURIComponent(fnParam));
                    filenames = Array.isArray(parsed) ? parsed : [];
                } catch (e2) {
                    filenames = [];
                }
            }
        }

        $.ajax({
            url:         '../../index.php?controller=PayrollUpload&action=getSubmittedSummariesMeta',
            type:        'GET',
            data:        { summary_ids: raw },
            dataType:    'json',
            success:     function (res) {
                if (res.status !== 'success' || !res.data || !res.data.length) {
                    showToast('warning', 'Could not load details for your submitted payroll.');
                    stripSubmittedParamsFromUrl();
                    return;
                }
                const ids = raw.split(',').map(function (s) {
                    return parseInt(String(s).trim(), 10);
                }).filter(function (id) {
                    return id > 0;
                });
                const fnBySid = {};
                ids.forEach(function (id, i) {
                    if (filenames[i]) {
                        fnBySid[id] = filenames[i];
                    }
                });

                let rows = '';
                res.data.forEach(function (row) {
                    const sid   = parseInt(row.summary_id, 10);
                    const fname = fnBySid[sid]
                        ? escapeHtml(fnBySid[sid])
                        : '<span class="text-muted">—</span>';
                    rows += '<tr>'
                        + '<td class="text-break">' + fname + '</td>'
                        + '<td>' + escapeHtml(row.company_name || '—') + '</td>'
                        + '<td>' + escapeHtml(row.month_period || '—') + '</td>'
                        + '<td>' + escapeHtml(row.payroll_classification || '—') + '</td>'
                        + '<td>' + escapeHtml(row.run_type || '—') + '</td>'
                        + '<td class="text-nowrap">' + escapeHtml(row.uploaded_at || '—') + '</td>'
                        + '</tr>';
                });
                $('#puSubmittedPanelBody').html(rows);
                $('#puSubmittedPanel').removeClass('d-none');
                setTimeout(function () {
                    const el = document.getElementById('puSubmittedPanel');
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }, 100);
                stripSubmittedParamsFromUrl();
            },
            error: function () {
                showToast('error', 'Network error loading submitted payroll.');
                stripSubmittedParamsFromUrl();
            }
        });
    }

    /** Persist active file dropdown in PHP session (restored on refresh). */
    function saveUploadActiveSession(fileId) {
        $.ajax({
            url:         '../../index.php?controller=PayrollUpload&action=saveActiveFile',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ file_id: fileId || '' })
        });
    }

    // -- File selector & display --------------------------------------------

    /** @param {string|null|undefined} preferredFileId — from session restore */
    function updateFileSelector(preferredFileId) {
        const $selector = $('#fileSelector');
        $selector.empty();

        if (uploadedFiles.length === 0) {
            saveUploadActiveSession('');
            hide($('#fileControlsSection'));
            hide($('#payrollHeaderInfo'));
            hide($('#payrollTableContainer'));
            hide($('#submitSection'));
            $('#noFileMessage').show();
            currentFileId = null;
            if (payrollTable)   { payrollTable.destroy();   payrollTable   = null; }
            if (deductionTable) { deductionTable.destroy(); deductionTable = null; }
            return;
        }

        uploadedFiles.forEach(function (file, index) {
            const h     = file.header;
            let   label = h.company_name || 'Unknown';
            if (h.month_period) label += ` (${h.month_period})`;
            if (h.run_type)     label += ` — ${h.run_type}`;
            $selector.append(`<option value="${index}">${label}</option>`);
        });

        $('#fileCountBadge').text(uploadedFiles.length + ' file(s)');
        $('#totalFilesCount').text(uploadedFiles.length);
        $('#noFileMessage').hide();
        show($('#fileControlsSection'));
        show($('#submitSection'));

        let startIndex = 0;
        if (preferredFileId) {
            const idx = uploadedFiles.findIndex(function (f) { return f.file_id === preferredFileId; });
            if (idx >= 0) {
                startIndex = idx;
            }
        }
        displayFile(startIndex);
    }

    function displayFile(index) {
        if (index < 0 || index >= uploadedFiles.length) return;

        const file = uploadedFiles[index];
        const h    = file.header;

        currentFileId = file.file_id;
        $('#fileSelector').val(index);
        saveUploadActiveSession(file.file_id);

        // Header tiles
        $('#headerCompanyName').text(h.company_name           || '—');
        $('#headerMonthPeriod').text(h.month_period           || '—');
        $('#headerPeriodCover').text(h.period_cover           || '—');
        $('#headerClassification').text(h.payroll_classification || '—');
        $('#headerRunType').text(h.run_type                   || '—');
        show($('#payrollHeaderInfo'));

        // Init or reload both server-side DataTables
        if (payrollTable && $.fn.DataTable.isDataTable('#payrollTable')) {
            payrollTable.ajax.reload(null, false);
        } else {
            initPayrollTable();
        }

        if (deductionTable && $.fn.DataTable.isDataTable('#deductionTable')) {
            deductionTable.ajax.reload(null, false);
        } else {
            initDeductionTable();
        }

        show($('#payrollTableContainer'));
    }

    // -- Server-side DataTable ----------------------------------------------

    function initPayrollTable() {
        if ($.fn.DataTable.isDataTable('#payrollTable')) {
            $('#payrollTable').DataTable().destroy();
        }

        payrollTable = $('#payrollTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave:  true,
            ajax: {
                url:  '../../index.php?controller=PayrollUpload&action=getPagedData',
                type: 'POST',
                data: function (d) {
                    d.file_id = currentFileId;
                },
                error: function (xhr) {
                    console.error('DataTable AJAX error:', xhr.responseText);
                    showToast('error', 'Failed to load payroll data.');
                }
            },
            columns: [
                {
                    data:           null,
                    searchable:     false,
                    className:      'dt-control text-center',
                    defaultContent: '<i class="bx bx-chevron-right text-primary" style="cursor:pointer;font-size:1.2rem;line-height:1;"></i>',
                    width:          '36px'
                },
                { data: 'department', className: 'text-start' },
                {
                    data: 'manning', className: 'text-center',
                    render: function (data) {
                        return `<span class="badge bg-label-primary">${data}</span>`;
                    }
                },
                {
                    data: 'gross_income', className: 'text-end',
                    render: function (data) {
                        return `<span class="text-success">${formatCurrency(data)}</span>`;
                    }
                },
                {
                    data: 'total_deductions', className: 'text-end',
                    render: function (data) {
                        return `<span class="text-danger">${formatCurrency(data)}</span>`;
                    }
                },
                {
                    data: 'net_pay', className: 'text-end',
                    render: function (data) {
                        return `<span class="text-primary">${formatCurrency(data)}</span>`;
                    }
                }
            ]
        });

        // Accordion row toggle
        $('#payrollTable tbody').off('click', 'td.dt-control').on('click', 'td.dt-control', function () {
            const tr   = $(this).closest('tr');
            const row  = payrollTable.row(tr);
            const icon = $(this).find('i');

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
                icon.css('transform', 'rotate(0deg)');
            } else {
                row.child(buildAccordion(row.data())).show();
                tr.addClass('shown');
                icon.css('transform', 'rotate(90deg)');
            }
        });
    }

    // -- Deduction Register DataTable --------------------------------------

    function initDeductionTable() {
        if ($.fn.DataTable.isDataTable('#deductionTable')) {
            $('#deductionTable').DataTable().destroy();
        }

        deductionTable = $('#deductionTable').DataTable({
            processing: true,
            serverSide: true,
            stateSave:  true,
            ajax: {
                url:  '../../index.php?controller=PayrollUpload&action=getDeductionPagedData',
                type: 'POST',
                data: function (d) { d.file_id = currentFileId; },
                error: function (xhr) {
                    console.error('Deduction DT error:', xhr.responseText);
                    showToast('error', 'Failed to load deduction data.');
                }
            },
            columns: [
                {
                    data:           null,
                    orderable:      false,
                    searchable:     false,
                    className:      'dt-control text-center',
                    defaultContent: '<i class="bx bx-chevron-right text-primary" style="cursor:pointer;font-size:1.2rem;line-height:1;"></i>',
                    width:          '36px'
                },
                { data: 'employee_id', className: 'text-start' },
                // {
                //     data: 'employee_name', className: 'text-start',
                //     render: function (data) {
                //         return data
                //             ? data
                //             : '<em class="text-muted">—</em>';
                //     }
                // },
                {
                    data: 'total_deductions', className: 'text-end',
                    render: function (data) {
                        return `<span class="text-danger fw-semibold">${formatCurrency(data)}</span>`;
                    }
                }
            ]
        });

        // Accordion toggle for deduction rows
        $('#deductionTable tbody').off('click', 'td.dt-control').on('click', 'td.dt-control', function () {
            const tr   = $(this).closest('tr');
            const row  = deductionTable.row(tr);
            const icon = $(this).find('i');

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
                icon.css('transform', 'rotate(0deg)');
            } else {
                row.child(buildDeductionAccordion(row.data())).show();
                tr.addClass('shown');
                icon.css('transform', 'rotate(90deg)');
            }
        });
    }

    /**
     * Build a compact grouped list for one employee's deductions.
     *
     * • Single-item groups  ? flat row (no extra click needed)
     * • Multi-item groups   ? collapsible accordion row; clicking the label
     *                         expands the sub-list inside the same table
     *
     *   SSS Loan          (single)                               904.55
     *   HDMF Loan         (single)                               805.79
     *  ? LBR (3 items)   [collapsed]                          1,069.47
     *      LBR 085                                               379.47
     *      LBR 086                                               690.00
     *      …
     *  -----------------------------------------------------------------
     *   Total                                                  2,579.79
     */
    function buildDeductionAccordion(d) {
        const deductions = d.deductions || [];

        if (deductions.length === 0) {
            return '<div class="px-4 py-3 text-muted fst-italic" style="font-size:.8125rem;">No deductions on record.</div>';
        }

        function badgeFor(label) {
            const l = (label || '').toLowerCase();
            if (l.includes('hdmf'))        return 'bg-label-primary';
            if (l.includes('sss'))         return 'bg-label-success';
            if (l.includes('china bank') || l.includes('cbs')) return 'bg-label-info';
            if (l.includes('tendopay'))    return 'bg-label-warning';
            if (l.includes('lbr'))         return 'bg-label-warning';
            if (l.includes('additional'))  return 'bg-label-danger';
            return 'bg-label-secondary';
        }

        // Group by label while preserving insertion order
        const groups = {};
        const order  = [];
        deductions.forEach(function (item) {
            const key = (item.label || '').trim() || item.adjustment_name || '—';
            if (!groups[key]) {
                groups[key] = { label: key, badge: badgeFor(key), items: [] };
                order.push(key);
            }
            groups[key].items.push(item);
        });

        const uid = 'ded_' + Math.random().toString(36).slice(2, 7);

        let rows = '';
        order.forEach(function (key, gIdx) {
            const grp   = groups[key];
            const badge = `<span class="badge ${grp.badge}" style="font-size:.7rem;font-weight:600;">${grp.label}</span>`;

            if (grp.items.length === 1) {
                // -- flat row ---------------------------------------------
                const item     = grp.items[0];
                const rawName  = (item.adjustment_name || '').trim();
                const showSub  = rawName !== ''
                    && !item.from_gl
                    && grp.label.toUpperCase() !== rawName.toUpperCase();
                const sub = showSub
                    ? `<span class="text-muted ms-1" style="font-size:.72rem;">${rawName}</span>`
                    : '';

                rows += `<tr>
                    <td style="padding:.3rem .75rem;font-size:.8125rem;">${badge}${sub}</td>
                    <td style="padding:.3rem .75rem;font-size:.8125rem;text-align:right;font-family:monospace;white-space:nowrap;">${formatCurrency(item.amount)}</td>
                </tr>`;
            } else {
                // -- collapsible group row ---------------------------------
                const groupTotal = grp.items.reduce((s, i) => s + (parseFloat(i.amount) || 0), 0);
                const colId      = `${uid}_g${gIdx}`;

                const subRows = grp.items.map(function (item) {
                    const rawName = (item.adjustment_name || '').trim();
                    // Always show raw name inside a group so each item is distinguishable
                    const sub = rawName !== ''
                        ? `<span class="text-muted" style="font-size:.72rem;">${rawName}</span>`
                        : `<span class="text-muted" style="font-size:.72rem;">${grp.label}</span>`;

                    return `<tr style="background:#f0f4f8;">
                        <td style="padding:.2rem .75rem .2rem 2.25rem;font-size:.8rem;">${sub}</td>
                        <td style="padding:.2rem .75rem;font-size:.8rem;text-align:right;font-family:monospace;white-space:nowrap;">${formatCurrency(item.amount)}</td>
                    </tr>`;
                }).join('');

                rows += `<tr class="ded-group-header" data-bs-toggle="collapse" data-bs-target="#${colId}"
                         style="cursor:pointer;user-select:none;">
                    <td style="padding:.3rem .75rem;font-size:.8125rem;">
                        <i class="bx bx-chevron-right me-1 ded-chevron" style="font-size:.9rem;vertical-align:middle;transition:transform .2s;"></i>
                        ${badge}
                        <span class="ms-1 text-muted" style="font-size:.72rem;">${grp.items.length} items</span>
                    </td>
                    <td style="padding:.3rem .75rem;font-size:.8125rem;text-align:right;font-family:monospace;white-space:nowrap;">${formatCurrency(groupTotal)}</td>
                </tr>
                <tr id="${colId}" class="collapse">
                    <td colspan="2" style="padding:0;">
                        <table style="width:100%;border-collapse:collapse;">${subRows}</table>
                    </td>
                </tr>`;
            }
        });

        const total = parseFloat(d.total_deductions) || 0;

        // Wire up chevron rotation when Bootstrap collapse toggles
        const script = `<script>
        (function(){
            document.querySelectorAll('[data-bs-target^="#${uid}"]').forEach(function(hdr){
                var tid = hdr.getAttribute('data-bs-target');
                var el  = document.querySelector(tid);
                if(!el) return;
                el.addEventListener('show.bs.collapse', function(){
                    hdr.querySelector('.ded-chevron').style.transform = 'rotate(90deg)';
                });
                el.addEventListener('hide.bs.collapse', function(){
                    hdr.querySelector('.ded-chevron').style.transform = '';
                });
            });
        })();
        <\/script>`;

        return `
        <div style="padding:.5rem 1rem .5rem 2.75rem;background:#fafafa;">
            <table style="width:100%;border-collapse:collapse;">
                <tbody>${rows}</tbody>
            </table>
            ${script}
        </div>`;
    }

    // -- 3-group accordion -------------------------------------------------

    function buildAccordion(d) {
        const earningsItems = [
            { label: 'Overtime',     value: d.overtime     },
            { label: 'Gross Income', value: d.gross_income },
        ];
        const deductionItems = [
            { label: 'SSS',                   value: d.sss                   },
            { label: 'SSS MPF',               value: d.sss_mpf               },
            { label: 'PHIC',                  value: d.phic                  },
            { label: 'HDMF',                  value: d.hdmf                  },
            { label: 'Additional HDMF',       value: d.additional_hdmf       },
            { label: 'Withholding Tax',       value: d.wtax                  },
            { label: 'SSS Cal/Loan Total',    value: d.sss_cal_loan_total    },
            { label: 'HDMF Cal/Loan Total',   value: d.hdmf_cal_loan_total   },
            { label: 'Other Loan Deductions', value: d.other_loan_deductions },
        ];
        const employerItems = [
            { label: 'SSS EC Share',  value: d.sss_ec_share  },
            { label: 'SSS ER Share',  value: d.sss_er_share  },
            { label: 'SSS MPF ER',    value: d.sss_mpf_er    },
            { label: 'PHIC ER Share', value: d.phic_er_share },
            { label: 'HDMF ER Share', value: d.hdmf_er_share },
        ];

        function itemRows(items) {
            return items.map(function (i) {
                const v = parseFloat(i.value) || 0;
                if (v === 0) return '';
                return `<tr>
                    <td class="ps-3" style="font-size:.8125rem;">${i.label}</td>
                    <td class="text-end pe-3" style="font-size:.8125rem;font-family:monospace;">
                        ${formatCurrency(v)}
                    </td>
                </tr>`;
            }).join('');
        }

        function group(title, colorClass, dotColor, items, footer) {
            return `
            <div class="pu-cat-section open ${colorClass}">
                <div class="pu-cat-header">
                    <div class="pu-cat-header-left">
                        <span class="pu-cat-dot" style="background:${dotColor};"></span>
                        <span class="pu-cat-title">${title}</span>
                    </div>
                    <span class="pu-cat-chevron bx bx-chevron-right"></span>
                </div>
                <div class="pu-cat-body">
                    <table class="pu-cat-items w-100"><tbody>
                        ${itemRows(items)}
                        ${footer ? `<tr class="fw-bold" style="border-top:1.5px solid rgba(67,89,113,.15);">
                            <td class="ps-3" style="font-size:.8125rem;">${footer.label}</td>
                            <td class="text-end pe-3" style="font-size:.8125rem;font-family:monospace;color:${footer.color};">
                                ${formatCurrency(parseFloat(footer.value) || 0)}
                            </td>
                        </tr>` : ''}
                    </tbody></table>
                </div>
            </div>`;
        }

        return `
        <div style="padding:.75rem 1rem .75rem 2.5rem;background:#fafafa;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.625rem;">
                ${group('Earnings',            'pu-cat-income',    '#28c76f', earningsItems, null)}
                ${group('Employee Deductions', 'pu-cat-deduction', '#ff3e1d', deductionItems,
                    { label: 'Total Deductions', value: d.total_deductions, color: '#ff3e1d' })}
                ${group('Employer Share',      'pu-cat-benefit',   '#696cff', employerItems, null)}
            </div>
            <div class="pu-grand-total">
                <span class="pu-grand-total-label">Net Pay</span>
                <span class="pu-grand-total-val">${formatCurrency(parseFloat(d.net_pay) || 0)}</span>
            </div>
        </div>`;
    }

    // Accordion group collapse toggle
    $(document).on('click', '.pu-cat-header', function () {
        $(this).closest('.pu-cat-section').toggleClass('open');
    });

    // Redraw the deduction table when its tab becomes visible
    // (DataTables initialised in a hidden tab need a redraw to size correctly)
    $('#tab-deductions-btn').on('shown.bs.tab', function () {
        if (deductionTable) deductionTable.columns.adjust().draw(false);
    });
    $('#tab-register-btn').on('shown.bs.tab', function () {
        if (payrollTable) payrollTable.columns.adjust().draw(false);
    });

    // -- Drag & drop / file selection ---------------------------------------

    const $dropZone  = $('#dropZone');
    const $fileInput = $('#fileInput');

    $('#browseBtn').on('click', function (e) {
        e.stopPropagation();
        $fileInput.trigger('click');
    });

    $dropZone.on('click', function (e) {
        if (!$(e.target).is('button') && !$(e.target).closest('button').length) {
            $fileInput.trigger('click');
        }
    });

    $fileInput.on('click', function (e) { e.stopPropagation(); });

    $dropZone.on('dragover', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('dragover');
    });

    $dropZone.on('dragleave drop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
    });

    $dropZone.on('drop', function (e) {
        handleFileSelection(e.originalEvent.dataTransfer.files);
    });

    $fileInput.on('change', function () {
        handleFileSelection(this.files);
        this.value = '';
    });

    function dropZoneError(msg) {
        const $dz = $('#dropZone');
        $dz.removeClass('drop-error dragover');
        void $dz[0].offsetWidth; // force reflow to restart animation
        $dz.addClass('drop-error');
        showToast('error', msg);
        setTimeout(function () { $dz.removeClass('drop-error'); }, 1800);
    }

    function isZipMissingForXlsxMessage(msg) {
        return typeof msg === 'string'
            && (/cannot read this \.xlsx/i.test(msg)
                || /PHP zip extension/i.test(msg)
                || /ensure zlib/i.test(msg));
    }

    function setFileItemError(itemId, response) {
        const isObj = response && typeof response === 'object' && !Array.isArray(response);
        const msg = isObj ? (response.message || 'Parse failed.') : String(response || '');
        const short = isObj && response.message_short ? response.message_short : msg;
        const details = isObj && Array.isArray(response.error_details) ? response.error_details : null;
        const $item = $(`#${itemId}`);
        const fname = $item.find('.pu-file-name').text();
        $item.addClass('border-danger');
        $item.find('.pu-file-item-icon')
             .css({ background: 'rgba(255,62,29,.12)', color: '#ff3e1d' });
        const $err = $item.find(`#err_${itemId}`);
        $err.find('span').text(details && details.length ? short : msg);
        $err.removeClass('d-none');
        // Replace remove button with a retry-friendly X that also triggers toast
        $item.find('.remove-queue-file').replaceWith(
            `<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 remove-queue-file"
                     data-id="${itemId}" title="Remove">
                 <i class="bx bx-x" style="font-size:1.1rem;"></i>
             </button>`
        );
        const toastMsg = isZipMissingForXlsxMessage(msg)
            ? '"' + fname + '" — Ask IT to enable PHP zip or zlib. Details are on the Payroll Upload page.'
            : ('"' + fname + '" — ' + msg);
        if (details && details.length) {
            showToast('error', '"' + fname + '" — ' + short, {
                detailLines: details,
                detailTitle: fname + ' — could not parse'
            });
        } else {
            showToast('error', toastMsg);
        }
    }

    function handleFileSelection(files) {
        if (!files || files.length === 0) return;

        const $fileList = $('#fileList');
        let anyRejected = false;

        Array.from(files).forEach(function (file) {
            const ext = file.name.split('.').pop().toLowerCase();
            if (!['xlsx', 'xls'].includes(ext)) {
                dropZoneError(`Invalid file type: "${file.name}". Only .xlsx and .xls are accepted.`);
                anyRejected = true;
                return;
            }
            if (filesToUpload.some(f => f.name === file.name)) {
                dropZoneError(`"${file.name}" is already in the queue.`);
                anyRejected = true;
                return;
            }

            const tmpId = generateFileId();
            filesToUpload.push({ id: tmpId, file: file, name: file.name });

            $fileList.append(`
                <div class="pu-file-item" id="${tmpId}">
                    <div class="pu-file-item-icon">XLS</div>
                    <div style="flex:1;min-width:0;">
                        <span class="pu-file-name" title="${file.name}">${file.name}</span>
                        <div class="pu-file-error-msg d-none" id="err_${tmpId}">
                            <i class="bx bx-error-circle"></i><span></span>
                        </div>
                    </div>
                    <span class="pu-file-size">${formatFileSize(file.size)}</span>
                    <button type="button"
                            class="btn btn-sm btn-link text-danger p-0 ms-1 remove-queue-file"
                            data-id="${tmpId}" title="Remove">
                        <i class="bx bx-x" style="font-size:1.1rem;"></i>
                    </button>
                </div>
            `);
        });

        if (filesToUpload.length > 0) {
            show($('#uploadQueue'));
            $('#uploadAllBtn').prop('disabled', false);
        }
    }

    $(document).on('click', '.remove-queue-file', function () {
        const id = $(this).data('id');
        filesToUpload = filesToUpload.filter(f => f.id !== id);
        $(`#${id}`).remove();

        if (filesToUpload.length === 0) {
            hide($('#uploadQueue'));
            $('#uploadAllBtn').prop('disabled', true);
        }
    });

    // -- Upload -------------------------------------------------------------

    $('#uploadAllBtn').on('click', function () {
        if (filesToUpload.length === 0) return;

        const $btn          = $(this);
        const $progress     = $('#uploadProgressSection');
        const $progressBar  = $('#uploadProgressBar');
        const $progressText = $('#uploadProgressText');
        const $progressFile = $('#uploadProgressFile');

        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Uploading…');
        show($progress);
        $progressBar.css('width', '0%');
        $progressText.text('0%');

        let completed = 0;
        const total   = filesToUpload.length;
        let duplicateBatch = [];

        const MAX_PARALLEL_UPLOADS = 4;
        const uploadQueue        = filesToUpload.slice();
        let activeUploads        = 0;
        let finishedUploads      = 0;
        const totalBytes         = Math.max(1, uploadQueue.reduce(function (sum, f) {
            return sum + (f.file.size || 0);
        }, 0));
        let bytesUploaded        = 0;
        const activeLoaded       = {};

        function refreshUploadProgress() {
            let numer = bytesUploaded;
            Object.keys(activeLoaded).forEach(function (id) {
                numer += activeLoaded[id] || 0;
            });
            const pct = Math.min(100, Math.round((numer / totalBytes) * 100));
            $progressBar.css('width', pct + '%');
            $progressText.text(pct + '%');
        }

        function finishUploadWizard() {
            $btn.prop('disabled', false).html('<i class="bx bx-upload me-1"></i> Upload All');
            hide($progress);
            $('#uploadModal').modal('hide');
            filesToUpload = [];
            $('#fileList').empty();
            hide($('#uploadQueue'));
            $('#uploadAllBtn').prop('disabled', true);
            updateFileSelector();
            if (completed > 0) {
                showToast('success', `${completed} file(s) parsed successfully.`);
            }
        }

        function formatDupUploadedOn(info) {
            return info.uploaded_at
                ? new Date(info.uploaded_at).toLocaleString('en-PH', {
                    year: 'numeric', month: 'short', day: '2-digit', hour: '2-digit', minute: '2-digit',
                })
                : '—';
        }

        function maybeFinalizeUploads() {
            if (finishedUploads < total || activeUploads > 0) {
                return;
            }
            $progressBar.css('width', '100%');
            $progressText.text('100%');

            if (duplicateBatch.length > 0) {
                const batch = duplicateBatch.slice();
                duplicateBatch = [];

                const cardsHtml = batch.map(function (item) {
                    const info       = item.response.duplicate_info || {};
                    const uploadedOn = formatDupUploadedOn(info);
                    const fname      = escapeHtml(item.fileData.name);
                    return ''
                        + '<div class="border border-warning border-2 rounded p-2 mb-2 bg-white" style="font-size:.8125rem;">'
                        + '<div class="fw-semibold text-break mb-1">' + fname + '</div>'
                        + '<strong>' + escapeHtml(info.company || '—') + '</strong><br>'
                        + escapeHtml(info.month || '—') + ' · ' + escapeHtml(info.class || '—') + ' · ' + escapeHtml(info.run_type || '—')
                        + '<br><span class="text-muted">Previously uploaded: ' + escapeHtml(uploadedOn) + '</span>'
                        + '</div>';
                }).join('');
                const detailsId = 'puDuplicateDetails_' + Date.now();

                showConfirm({
                    title:        'Duplicate uploads detected',
                    variant:      'warning',
                    dialogClass:  'modal-lg pu-duplicate-confirm-dialog',
                    message:      ''
                        + '<div class="d-flex align-items-start gap-2">'
                        + '<span class="badge bg-label-warning rounded-pill flex-shrink-0">' + batch.length + ' duplicate' + (batch.length === 1 ? '' : 's') + '</span>'
                        + '<div class="flex-grow-1">'
                        + '<p class="mb-2">These uploaded file(s) match payroll runs already in the database. Do you want to override the existing data with the corrected upload?</p>'
                        + '<button type="button" class="btn btn-sm btn-outline-warning pu-duplicate-view-more" data-bs-toggle="collapse" data-bs-target="#' + detailsId + '" aria-expanded="false" aria-controls="' + detailsId + '">'
                        + '<i class="bx bx-list-ul me-1"></i>View more'
                        + '</button>'
                        + '</div>'
                        + '</div>',
                    subMessage:   '<div class="collapse mt-3" id="' + detailsId + '">'
                        + '<div class="pu-duplicate-detail-wrap">'
                        + cardsHtml
                        + '</div>'
                        + '</div>'
                        + '<p class="mb-0 mt-3">Override <strong>all</strong> listed runs with these new files?</p>',
                    confirmText:  'Yes, Override All (' + batch.length + ')',
                    confirmClass: 'btn-warning',
                    onConfirm: function () {
                        batch.forEach(function (item) {
                            const response = item.response;
                            const fileData = item.fileData;
                            uploadedFiles.push({
                                file_id:  response.file_id,
                                filename: response.filename,
                                header:   response.header,
                                override: true,
                            });
                            completed++;
                            $(`#${fileData.id}`)
                                .removeClass('pu-file-item-override-pending border-secondary')
                                .addClass('border-success');
                            $(`#${fileData.id}`).find('.remove-queue-file').replaceWith(
                                '<i class="bx bx-check-circle text-success ms-1"></i>'
                            );
                        });
                        updateFileSelector();
                        finishUploadWizard();
                    },
                    onCancel: function () {
                        batch.forEach(function (item) {
                            $.post(
                                '../../index.php?controller=PayrollUpload&action=removeSessionFile',
                                { file_id: item.response.file_id }
                            );
                            $(`#${item.fileData.id}`)
                                .removeClass('pu-file-item-override-pending border-success')
                                .addClass('border-secondary');
                        });
                        finishUploadWizard();
                    },
                });
                return;
            }

            finishUploadWizard();
        }

        function pumpUploadQueue() {
            while (activeUploads < MAX_PARALLEL_UPLOADS && uploadQueue.length > 0) {
                startOneUpload(uploadQueue.shift());
            }
        }

        function startOneUpload(fileData) {
            activeUploads++;
            if ($progressFile.length) {
                $progressFile.text(
                    total > 1
                        ? (finishedUploads + activeUploads) + ' / ' + total + ' · ' + fileData.name
                        : fileData.name
                );
            }

            const formData = new FormData();
            formData.append('payroll_file', fileData.file);

            $.ajax({
                url:         '../../index.php?controller=PayrollUpload&action=uploadExcel',
                type:        'POST',
                data:        formData,
                processData: false,
                contentType: false,
                xhr: function () {
                    const xhr = new window.XMLHttpRequest();
                    xhr.upload.addEventListener('progress', function (e) {
                        if (e.lengthComputable) {
                            activeLoaded[fileData.id] = e.loaded;
                            refreshUploadProgress();
                        }
                    }, false);
                    return xhr;
                },
                success: function (response) {
                    if (response.status === 'success') {
                        if (response.duplicate && response.duplicate_info) {
                            duplicateBatch.push({ fileData: fileData, response: response });
                            $(`#${fileData.id}`)
                                .addClass('pu-file-item-override-pending')
                                .find('.pu-file-size')
                                .before('<span class="badge bg-label-warning rounded-pill pu-file-duplicate-badge">Duplicate</span>');
                        } else {
                            $(`#${fileData.id}`)
                                .addClass('border-success')
                                .find('.remove-queue-file')
                                .replaceWith('<i class="bx bx-check-circle text-success ms-1"></i>');

                            uploadedFiles.push({
                                file_id:  response.file_id,
                                filename: response.filename,
                                header:   response.header,
                                override: false,
                            });
                            completed++;
                        }
                    } else {
                        setFileItemError(fileData.id, response);
                    }
                },
                error: function () {
                    setFileItemError(fileData.id, 'Server error. Please try again.');
                },
                complete: function () {
                    delete activeLoaded[fileData.id];
                    bytesUploaded += (fileData.file.size || 0);
                    activeUploads--;
                    finishedUploads++;
                    refreshUploadProgress();
                    if ($progressFile.length && total > 1) {
                        $progressFile.text(finishedUploads + ' / ' + total + ' uploaded');
                    }
                    pumpUploadQueue();
                    maybeFinalizeUploads();
                },
            });
        }

        pumpUploadQueue();
    });

    // -- File controls ------------------------------------------------------

    $('#fileSelector').on('change', function () {
        displayFile(parseInt($(this).val()));
    });

    $('#removeFileBtn').on('click', function () {
        const index = parseInt($('#fileSelector').val());
        if (index >= 0 && index < uploadedFiles.length) {
            const file = uploadedFiles[index];
            if (confirm(`Remove "${file.filename}" from preview?`)) {
                // Tell the server to drop this file from its session
                $.post(
                    '../../index.php?controller=PayrollUpload&action=removeSessionFile',
                    { file_id: file.file_id }
                );
                uploadedFiles.splice(index, 1);
                updateFileSelector();
                showToast('success', 'File removed.');
            }
        }
    });

    $('#clearAllBtn').on('click', function () {
        if (uploadedFiles.length === 0) return;
        if (confirm('Remove all files from preview?')) {
            uploadedFiles.forEach(function (f) {
                $.post(
                    '../../index.php?controller=PayrollUpload&action=removeSessionFile',
                    { file_id: f.file_id }
                );
            });
            uploadedFiles = [];
            updateFileSelector();
            showToast('success', 'All files cleared.');
        }
    });

    // -- Submit for processing ----------------------------------------------

    $('#sendTestMailBtn').on('click', function () {
        const testEmail = ($(this).data('test-email') || '').toString().trim();
        if (!testEmail) {
            showToast('warning', 'Set MAIL_OVERRIDE_TO in .env first before sending a test email.');
            return;
        }

        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Sending...');

        $.ajax({
            url: '../../index.php?controller=PayrollUpload&action=sendTestNotification',
            type: 'POST',
            dataType: 'json',
            data: { email: testEmail },
            success: function (res) {
                const toastType = res.status === 'success'
                    ? 'success'
                    : res.status === 'error'
                        ? 'error'
                        : 'warning';
                showToast(toastType, res.message || 'Test email request finished.');
            },
            error: function (xhr) {
                let message = 'Failed to send the test email.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                showToast('error', message);
            },
            complete: function () {
                $btn.prop('disabled', false).html('<i class="bx bx-envelope me-1"></i>Send Test Email');
            }
        });
    });

    $('#submitAllBtn').on('click', function () {
        if (uploadedFiles.length === 0) {
            showToast('error', 'No files to submit.');
            return;
        }

        const fileIds    = uploadedFiles.map(f => f.file_id);
        const overrideIds = uploadedFiles.filter(f => f.override).map(f => f.file_id);

        const overrideNote = overrideIds.length > 0
            ? ' <span class="badge bg-label-warning ms-1">' + overrideIds.length + ' override(s)</span>'
            : '';

        showConfirm({
            title:        'Submit for Processing',
            variant:      overrideIds.length > 0 ? 'warning' : '',
            message:      'Are you sure you want to submit ' + fileIds.length + ' file(s) for processing?' + overrideNote,
            confirmText:  'Yes, Submit',
            confirmClass: overrideIds.length > 0 ? 'btn-warning' : 'btn-success',
            onConfirm: function () {
                if (payrollSubmitInFlight) {
                    return;
                }
                payrollSubmitInFlight = true;
                setPayrollSubmitWorkspaceBusy(true);

                const workingToast = (typeof showWorkingToast === 'function')
                    ? showWorkingToast('Submitting payroll reports…')
                    : null;

                $.ajax({
                    url:         '../../index.php?controller=PayrollUpload&action=submitPayroll',
                    type:        'POST',
                    contentType: 'application/json',
                    data:        JSON.stringify({ file_ids: fileIds, override_ids: overrideIds }),
                    dataType:    'json',
                    success: function (res) {
                        if (workingToast && typeof workingToast.dismiss === 'function') {
                            workingToast.dismiss();
                        }

                        const results   = res.results || [];
                        const succeeded = results.filter(r => r.status === 'success');
                        const failed    = results.filter(r => r.status !== 'success');

                        if (succeeded.length > 0) {
                            showToast('success', succeeded.length + ' file(s) submitted successfully.');
                            succeeded.forEach(function (r) {
                                uploadedFiles = uploadedFiles.filter(f => f.file_id !== r.file_id);
                                if ((r.adj_skipped ?? 0) > 0) {
                                    console.warn('[Payroll Submit] Skipped adjustments for ' + r.filename, {
                                        'Missing employee in tbl_employee_codes': r.adj_skip_emp
                                    });
                                    showSkipModal(r);
                                }
                            });
                        }

                        failed.forEach(function (r) {
                            const details = r.error_details;
                            const short = r.message_short || (r.message || '').replace(/^Save failed:\s*/i, '');
                            if (Array.isArray(details) && details.length) {
                                showToast('error', '"' + r.filename + '" could not be saved: ' + short, {
                                    detailLines: details,
                                    detailTitle: r.filename + ' — could not save'
                                });
                            } else {
                                showToast('error', '"' + r.filename + '" could not be saved: ' + (r.message || 'unknown error'));
                            }
                        });

                        if (res.mail && res.mail.message) {
                            const mst = res.mail.status || 'info';
                            const toastType = mst === 'error' ? 'error'
                                : mst === 'skipped' ? 'warning'
                                    : 'info';
                            const errLines = res.mail.errors;
                            if (mst === 'error' && Array.isArray(errLines) && errLines.length) {
                                showToast(toastType, res.mail.message, {
                                    detailLines: errLines,
                                    detailTitle: 'Email notification failed'
                                });
                            } else {
                                showToast(toastType, res.mail.message);
                            }
                        }
                    },
                    error: function () {
                        if (workingToast && typeof workingToast.dismiss === 'function') {
                            workingToast.dismiss();
                        }
                        showToast('error', 'Failed to save. Please try again.');
                    },
                    complete: function () {
                        payrollSubmitInFlight = false;
                        setPayrollSubmitWorkspaceBusy(false);
                    }
                });
            } // end onConfirm
        }); // end showConfirm
    });

    // -- Skip-detail modal -------------------------------------------------

    function showSkipModal(r) {
        const empSkips = r.adj_skip_emp || {};
        const adjSkips = r.adj_skip_adj || {};

        let empRows = Object.entries(empSkips).map(([code, cnt]) =>
            `<tr><td><code>${code}</code></td><td class="text-end">${cnt}</td></tr>`
        ).join('');

        let adjRows = Object.entries(adjSkips).map(([name, cnt]) =>
            `<tr><td><code>${name}</code></td><td class="text-end">${cnt}</td></tr>`
        ).join('');

        let html = `<p class="mb-1 text-muted" style="font-size:.85rem;">
            The following adjustments from <strong>${r.filename}</strong> could not be saved.
            Fix the data and re-upload to include them.</p>`;

        if (empRows) {
            html += `<p class="mt-3 mb-1 fw-semibold">Employee codes not in <code>tbl_employee_codes</code>
                     <span class="badge bg-label-danger ms-1">All their deductions dropped</span></p>
                     <table class="table table-sm table-bordered mb-0" style="font-size:.8rem;">
                       <thead><tr><th>Employee Code</th><th class="text-end">Deductions Dropped</th></tr></thead>
                       <tbody>${empRows}</tbody>
                     </table>`;
        }

        if (adjRows) {
            html += `<p class="mt-3 mb-1 fw-semibold">Adjustment names with no <code>tbl_gl_accounts.reference_key</code> match
                     <span class="badge bg-label-warning ms-1">Add reference_key to GL Accounts</span></p>
                     <table class="table table-sm table-bordered mb-0" style="font-size:.8rem;">
                       <thead><tr><th>Adjustment Name</th><th class="text-end">Count</th></tr></thead>
                       <tbody>${adjRows}</tbody>
                     </table>`;
        }

        // Re-use or create the modal
        let $m = $('#skipDetailModal');
        if ($m.length === 0) {
            $('body').append(`
                <div class="modal fade" id="skipDetailModal" tabindex="-1">
                  <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                      <div class="modal-header bg-warning-subtle">
                        <h5 class="modal-title">? Skipped Adjustments</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                      </div>
                      <div class="modal-body" id="skipDetailBody" style="max-height:65vh;overflow-y:auto;"></div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                      </div>
                    </div>
                  </div>
                </div>`);
            $m = $('#skipDetailModal');
        }

        $('#skipDetailBody').html(html);
        new bootstrap.Modal($m[0]).show();
    }

    // -- Modal reset --------------------------------------------------------

    $('#uploadModal').on('hidden.bs.modal', function () {
        filesToUpload = [];
        $('#fileList').empty();
        hide($('#uploadQueue'));
        $('#uploadAllBtn').prop('disabled', true);
        hide($('#uploadProgressSection'));
        $('#uploadProgressBar').css('width', '0%');
        $('#uploadProgressText').text('0%');
        $('#fileInput').val('');
    });

    // -- Restore state from PHP session on page load ------------------------

    tryLoadSubmittedFromUrl();

    $.get(
        '../../index.php?controller=PayrollUpload&action=getSessionFiles',
        function (res) {
            if (res.status === 'success' && res.files && res.files.length > 0) {
                uploadedFiles = res.files.map(function (f) {
                    return {
                        file_id:  f.file_id,
                        filename: f.filename,
                        header:   f.header,
                    };
                });
                updateFileSelector(res.active_file_id || null);
            }
        }
    );

});
