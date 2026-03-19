$(document).ready(function () {
    let uploadedFiles = [];
    let filesToUpload = [];
    let payrollTable  = null;

    const STATE_KEY = 'payrollUpload_state';

    // ── Session state persistence ──────────────────────────────────────────

    function saveState() {
        try {
            sessionStorage.setItem(STATE_KEY, JSON.stringify(uploadedFiles));
        } catch (e) {
            console.warn('Could not save payroll state:', e);
        }
    }

    function loadState() {
        try {
            const raw = sessionStorage.getItem(STATE_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (Array.isArray(parsed) && parsed.length > 0) {
                    uploadedFiles = parsed;
                    updateFileSelector();
                }
            }
        } catch (e) {
            console.warn('Could not load payroll state:', e);
        }
    }

    function clearState() {
        try { sessionStorage.removeItem(STATE_KEY); } catch (e) { /* ignore */ }
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    function generateFileId() {
        return 'file_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    function formatCurrency(amount) {
        return '₱ ' + parseFloat(amount || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function formatFileSize(bytes) {
        if (bytes < 1024)       return bytes + ' B';
        if (bytes < 1048576)    return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    // Use .removeClass('d-none') / .addClass('d-none') so Bootstrap's
    // "display:none !important" is properly cleared / set.
    function show($el) { $el.removeClass('d-none'); }
    function hide($el) { $el.addClass('d-none');    }

    // ── File-selector & display ────────────────────────────────────────────

    function updateFileSelector() {
        const $selector = $('#fileSelector');
        $selector.empty();

        if (uploadedFiles.length === 0) {
            hide($('#fileControlsSection'));
            hide($('#payrollHeaderInfo'));
            hide($('#payrollTableContainer'));
            hide($('#submitSection'));
            $('#noFileMessage').show();
            return;
        }

        uploadedFiles.forEach(function (file, index) {
            const h           = file.header;
            const companyName = h.company_name  || 'Unknown';
            const monthPeriod = h.month_period  || '';
            const runType     = h.run_type      || '';

            let label = companyName;
            if (monthPeriod) label += ` (${monthPeriod})`;
            if (runType)     label += ` — ${runType}`;

            $selector.append(`<option value="${index}">${label}</option>`);
        });

        $('#fileCountBadge').text(uploadedFiles.length + ' file(s)');
        $('#totalFilesCount').text(uploadedFiles.length);
        $('#noFileMessage').hide();
        show($('#fileControlsSection'));
        show($('#submitSection'));

        displayFile(0);
    }

    function displayFile(index) {
        if (index < 0 || index >= uploadedFiles.length) return;

        const h = uploadedFiles[index].header;

        $('#headerCompanyName').text(h.company_name           || '—');
        $('#headerMonthPeriod').text(h.month_period           || '—');
        $('#headerPeriodCover').text(h.period_cover           || '—');
        $('#headerClassification').text(h.payroll_classification || '—');
        $('#headerRunType').text(h.run_type                   || '—');
        show($('#payrollHeaderInfo'));

        initPayrollTable(uploadedFiles[index].data || []);
        show($('#payrollTableContainer'));
        $('#fileSelector').val(index);
    }

    // ── DataTable ─────────────────────────────────────────────────────────

    function initPayrollTable(data) {
        if ($.fn.DataTable.isDataTable('#payrollTable')) {
            $('#payrollTable').DataTable().destroy();
        }

        payrollTable = $('#payrollTable').DataTable({
            data:        data,
            ordering:    false,
            paging:      true,
            pageLength:  10,
            lengthMenu:  [[10, 25, 50, -1], ['10', '25', '50', 'All']],
            searching:   true,
            info:        true,
            stateSave:   true,
            stateDuration: -1,          // session-scoped (cleared on browser close)
            dom: '<"row align-items-center mb-2"<"col-sm-6"l><"col-sm-6 d-flex justify-content-end"f>>rt<"row align-items-center mt-2"<"col-sm-6"i><"col-sm-6 d-flex justify-content-end"p>>',
            language: {
                search:         '',
                searchPlaceholder: 'Search departments…',
                lengthMenu:     '_MENU_ entries per page',
                info:           'Showing _START_ to _END_ of _TOTAL_ department(s)',
                infoEmpty:      'No departments found',
                emptyTable:     'No department data parsed from this file',
                zeroRecords:    'No departments match the search',
                paginate: {
                    first:    '<i class="bx bx-chevrons-left"></i>',
                    last:     '<i class="bx bx-chevrons-right"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next:     '<i class="bx bx-chevron-right"></i>',
                }
            },
            columns: [
                {
                    className:      'dt-control',
                    orderable:      false,
                    data:           null,
                    defaultContent: '<i class="bx bx-chevron-right text-primary" style="cursor:pointer;font-size:1.25rem;line-height:1;"></i>'
                },
                { data: 'department' },
                {
                    data: 'cost_center',
                    render: function (data) {
                        return data === 'NOT FOUND'
                            ? '<span class="badge bg-label-danger">NOT FOUND</span>'
                            : `<span class="badge bg-label-secondary">${data}</span>`;
                    }
                },
                {
                    data: 'manning',
                    className: 'text-center',
                    render: function (data) {
                        return `<span class="badge bg-label-primary">${data}</span>`;
                    }
                },
                {
                    data: 'gross_income',
                    className: 'text-end',
                    render: function (data) {
                        return `<span class="text-success fw-semibold">${formatCurrency(data)}</span>`;
                    }
                },
                {
                    data: 'total_deductions',
                    className: 'text-end',
                    render: function (data) {
                        return `<span class="text-danger">${formatCurrency(data)}</span>`;
                    }
                },
                {
                    data: 'net_pay',
                    className: 'text-end',
                    render: function (data) {
                        return `<strong class="text-primary">${formatCurrency(data)}</strong>`;
                    }
                }
            ]
        });

        $('#payrollTable tbody').off('click', 'td.dt-control').on('click', 'td.dt-control', function () {
            const tr   = $(this).closest('tr');
            const row  = payrollTable.row(tr);
            const icon = $(this).find('i');

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
                icon.css('transform', '').removeClass('text-danger').addClass('text-primary');
            } else {
                row.child(buildAccordion(row.data())).show();
                tr.addClass('shown');
                icon.css('transform', 'rotate(90deg)').removeClass('text-primary').addClass('text-danger');
            }
        });
    }

    /**
     * Build the 3-group accordion for one department row.
     *
     * Group 1 — Earnings         : Overtime, Gross Income
     * Group 2 — Employee Deduct. : SSS, SSS MPF, PHIC, HDMF, Addl HDMF,
     *                              WTAX, SSS Loan, HDMF Loan, Other Loans
     *                              → Total Deductions (footer)
     * Group 3 — Employer Share   : SSS EC, SSS ER, SSS MPF ER, PHIC ER, HDMF ER
     */
    function buildAccordion(d) {
        const earningsItems = [
            { label: 'Overtime',     value: d.overtime     },
            { label: 'Gross Income', value: d.gross_income },
        ];

        const deductionItems = [
            { label: 'SSS',                    value: d.sss                   },
            { label: 'SSS MPF',                value: d.sss_mpf               },
            { label: 'PHIC',                   value: d.phic                  },
            { label: 'HDMF',                   value: d.hdmf                  },
            { label: 'Additional HDMF',        value: d.additional_hdmf       },
            { label: 'Withholding Tax',        value: d.wtax                  },
            { label: 'SSS Cal/Loan Total',     value: d.sss_cal_loan_total    },
            { label: 'HDMF Cal/Loan Total',    value: d.hdmf_cal_loan_total   },
            { label: 'Other Loan Deductions',  value: d.other_loan_deductions },
        ];

        const employerItems = [
            { label: 'SSS EC Share',   value: d.sss_ec_share  },
            { label: 'SSS ER Share',   value: d.sss_er_share  },
            { label: 'SSS MPF ER',     value: d.sss_mpf_er    },
            { label: 'PHIC ER Share',  value: d.phic_er_share },
            { label: 'HDMF ER Share',  value: d.hdmf_er_share },
        ];

        function itemRows(items) {
            return items.map(function (i) {
                const v = parseFloat(i.value) || 0;
                if (v === 0) return '';
                return `<tr>
                    <td class="ps-3" style="font-size:.8125rem;">${i.label}</td>
                    <td class="text-end pe-3" style="font-size:.8125rem;font-family:monospace;">${formatCurrency(v)}</td>
                </tr>`;
            }).join('');
        }

        function group(title, colorClass, dotColor, items, footer) {
            const rows = itemRows(items);
            const footerHtml = footer
                ? `<tr class="fw-bold" style="border-top:1.5px solid rgba(67,89,113,.15);">
                       <td class="ps-3" style="font-size:.8125rem;">${footer.label}</td>
                       <td class="text-end pe-3" style="font-size:.8125rem;font-family:monospace;color:${footer.color};">
                           ${formatCurrency(parseFloat(footer.value) || 0)}
                       </td>
                   </tr>`
                : '';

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
                    <table class="pu-cat-items w-100">
                        <tbody>${rows}${footerHtml}</tbody>
                    </table>
                </div>
            </div>`;
        }

        const html = `
        <div style="padding:.75rem 1rem .75rem 2.5rem;background:#fafafa;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.625rem;">
                ${group('Earnings',          'pu-cat-income',    '#28c76f', earningsItems,  null)}
                ${group('Employee Deductions','pu-cat-deduction', '#ff3e1d', deductionItems,
                    { label: 'Total Deductions', value: d.total_deductions, color: '#ff3e1d' })}
                ${group('Employer Share',    'pu-cat-benefit',   '#696cff', employerItems,  null)}
            </div>
            <div class="pu-grand-total" style="margin-top:.625rem;">
                <span class="pu-grand-total-label">Net Pay</span>
                <span class="pu-grand-total-val">${formatCurrency(parseFloat(d.net_pay) || 0)}</span>
            </div>
        </div>`;

        return html;
    }

    // ── Drag & drop / file selection ───────────────────────────────────────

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
        this.value = '';          // reset so same file can be re-selected
    });

    function handleFileSelection(files) {
        if (!files || files.length === 0) return;

        const $fileList = $('#fileList');

        Array.from(files).forEach(function (file) {
            const ext = file.name.split('.').pop().toLowerCase();
            if (!['xlsx', 'xls'].includes(ext)) {
                showToast('error', `Invalid file type: ${file.name}`);
                return;
            }
            if (filesToUpload.some(f => f.name === file.name)) {
                showToast('error', `Already queued: ${file.name}`);
                return;
            }

            const fileId = generateFileId();
            filesToUpload.push({ id: fileId, file: file, name: file.name });

            $fileList.append(`
                <div class="pu-file-item" id="${fileId}">
                    <div class="pu-file-item-icon">XLS</div>
                    <span class="pu-file-name" title="${file.name}">${file.name}</span>
                    <span class="pu-file-size">${formatFileSize(file.size)}</span>
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 remove-queue-file"
                            data-id="${fileId}" title="Remove">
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
        const fileId = $(this).data('id');
        filesToUpload = filesToUpload.filter(f => f.id !== fileId);
        $(`#${fileId}`).remove();

        if (filesToUpload.length === 0) {
            hide($('#uploadQueue'));
            $('#uploadAllBtn').prop('disabled', true);
        }
    });

    // ── Upload ─────────────────────────────────────────────────────────────

    $('#uploadAllBtn').on('click', function () {
        if (filesToUpload.length === 0) return;

        const $btn          = $(this);
        const $progress     = $('#uploadProgressSection');
        const $progressBar  = $('#uploadProgressBar');
        const $progressText = $('#uploadProgressText');
        const $progressFile = $('#uploadProgressFile');

        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Uploading...');
        show($progress);
        $progressBar.css('width', '0%');
        $progressText.text('0%');

        let completed = 0;
        const total   = filesToUpload.length;

        function uploadNext(index) {
            if (index >= filesToUpload.length) {
                // All done
                $btn.prop('disabled', false).html('<i class="bx bx-upload me-1"></i> Upload All');
                hide($progress);
                $('#uploadModal').modal('hide');

                filesToUpload = [];
                $('#fileList').empty();
                hide($('#uploadQueue'));
                $('#uploadAllBtn').prop('disabled', true);

                updateFileSelector();
                showToast('success', `Successfully uploaded ${completed} file(s)`);
                return;
            }

            const fileData = filesToUpload[index];
            const formData = new FormData();
            formData.append('payroll_file', fileData.file);

            if ($progressFile && $progressFile.length) {
                $progressFile.text(fileData.name);
            }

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
                            // Per-file progress: map this file's range within overall
                            const fileBase    = (index / total) * 100;
                            const fileContrib = (e.loaded / e.total) * (100 / total);
                            const pct         = Math.round(fileBase + fileContrib);
                            $progressBar.css('width', pct + '%');
                            $progressText.text(pct + '%');
                        }
                    }, false);
                    return xhr;
                },
                success: function (response) {
                    if (response.status === 'success') {
                        uploadedFiles.push({
                            id:       fileData.id,
                            filename: fileData.name,
                            header:   response.header,
                            data:     response.data || []
                        });
                        saveState();
                        completed++;

                        // Snap progress to end of this file's share
                        const pct = Math.round(((index + 1) / total) * 100);
                        $progressBar.css('width', pct + '%');
                        $progressText.text(pct + '%');

                        $(`#${fileData.id}`)
                            .addClass('border-success')
                            .find('.remove-queue-file')
                            .replaceWith('<i class="bx bx-check-circle text-success ms-1"></i>');
                    } else {
                        $(`#${fileData.id}`).addClass('border-danger');
                        showToast('error', `Failed: ${fileData.name} — ${response.message}`);
                    }
                },
                error: function () {
                    $(`#${fileData.id}`).addClass('border-danger');
                    showToast('error', `Error uploading: ${fileData.name}`);
                },
                complete: function () {
                    uploadNext(index + 1);
                }
            });
        }

        uploadNext(0);
    });

    // ── File controls ──────────────────────────────────────────────────────

    $('#fileSelector').on('change', function () {
        displayFile(parseInt($(this).val()));
    });

    $('#removeFileBtn').on('click', function () {
        const index = parseInt($('#fileSelector').val());
        if (index >= 0 && index < uploadedFiles.length) {
            if (confirm(`Remove "${uploadedFiles[index].filename}" from preview?`)) {
                uploadedFiles.splice(index, 1);
                saveState();
                updateFileSelector();
                showToast('success', 'File removed from preview');
            }
        }
    });

    $('#clearAllBtn').on('click', function () {
        if (uploadedFiles.length === 0) return;
        if (confirm('Remove all files from preview?')) {
            uploadedFiles = [];
            clearState();
            updateFileSelector();
            showToast('success', 'All files cleared');
        }
    });

    // ── Submit ─────────────────────────────────────────────────────────────

    $('#submitAllBtn').on('click', function () {
        if (uploadedFiles.length === 0) {
            showToast('error', 'No files to submit');
            return;
        }

        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Saving…');

        // Submit all parsed files one by one
        let index     = 0;
        let succeeded = 0;
        let failed    = 0;

        function submitNext() {
            if (index >= uploadedFiles.length) {
                $btn.prop('disabled', false)
                    .html('<i class="bx bx-check-circle me-1"></i> Submit for Processing');

                if (succeeded > 0) {
                    showToast('success', `${succeeded} file(s) saved to database.`);
                    uploadedFiles = [];
                    clearState();
                    updateFileSelector();
                }
                if (failed > 0) {
                    showToast('error', `${failed} file(s) failed to save.`);
                }
                return;
            }

            const file = uploadedFiles[index];

            $.ajax({
                url:         '../../index.php?controller=PayrollUpload&action=submitPayroll',
                type:        'POST',
                contentType: 'application/json',
                data:        JSON.stringify({ header: file.header, data: file.data }),
                dataType:    'json',
                success: function (res) {
                    if (res.status === 'success') {
                        succeeded++;
                        showToast('success', `"${file.filename}" saved — Summary #${res.summary_id}, ${res.saved_rows} dept(s).`);
                    } else {
                        failed++;
                        showToast('error', `"${file.filename}" failed: ${res.message}`);
                    }
                },
                error: function () {
                    failed++;
                    showToast('error', `Error saving "${file.filename}"`);
                },
                complete: function () {
                    index++;
                    submitNext();
                }
            });
        }

        submitNext();
    });

    // ── Categorized preview ────────────────────────────────────────────────

    function showCategorizedPreview(data) {
        if (!data.by_department || data.by_department.length === 0) {
            showToast('error', 'No categorized data found.');
            return;
        }

        const h = data.header || {};

        let html = `
        <div class="modal fade" id="categorizedModal" tabindex="-1">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">
                            <i class="bx bx-category me-2"></i>
                            ${h.company_name || 'Payroll'} — ${h.period_cover || ''}
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="card mb-4">
                            <div class="card-header bg-success text-white">
                                <h6 class="mb-0"><i class="bx bx-bar-chart me-2"></i>Grand Totals by Category</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Category</th><th>Line Item</th>
                                                <th>GL Account</th><th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>`;

        if (data.grand_totals && data.grand_totals.length > 0) {
            data.grand_totals.forEach(function (item) {
                html += `<tr>
                    <td><strong>${item.category_name || '—'}</strong></td>
                    <td>${item.sub_2 || '—'}</td>
                    <td><code>${item.gl_account || '—'}</code></td>
                    <td class="text-end fw-bold text-primary">${formatCurrency(item.amount)}</td>
                </tr>`;
            });
        } else {
            html += `<tr><td colspan="4" class="text-center text-muted">No totals available</td></tr>`;
        }

        html += `</tbody></table></div></div></div>
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0"><i class="bx bx-buildings me-2"></i>
                                    Breakdown by Department (${data.by_department.length})
                                </h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="accordion accordion-flush" id="deptAccordion">`;

        data.by_department.forEach(function (dept, index) {
            const collapseId = 'collapse-dept-' + index;
            const headerId   = 'heading-dept-'  + index;
            let deptTotal    = 0;
            (dept.items || []).forEach(function (item) { deptTotal += parseFloat(item.amount) || 0; });

            html += `
                <div class="accordion-item">
                    <h2 class="accordion-header" id="${headerId}">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#${collapseId}">
                            <div class="d-flex justify-content-between align-items-center w-100 me-3">
                                <strong>${dept.department || 'Unknown'}</strong>
                                <div>
                                    <span class="badge bg-secondary me-1">CC: ${dept.cost_center || 'N/A'}</span>
                                    <span class="badge bg-primary me-1">Manning: ${dept.manning || 0}</span>
                                    <span class="badge bg-success">${formatCurrency(deptTotal)}</span>
                                </div>
                            </div>
                        </button>
                    </h2>
                    <div id="${collapseId}" class="accordion-collapse collapse">
                        <div class="accordion-body p-0">
                            <table class="table table-sm table-striped mb-0">
                                <thead class="table-secondary">
                                    <tr>
                                        <th>Category</th><th>Line Item</th>
                                        <th>GL Account</th><th class="text-end">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>`;

            (dept.items || []).forEach(function (item) {
                html += `<tr>
                    <td>${item.category_name || '—'}</td>
                    <td>${item.sub_2 || '—'}</td>
                    <td><code>${item.gl_account || '—'}</code></td>
                    <td class="text-end">${formatCurrency(item.amount)}</td>
                </tr>`;
            });

            if (!dept.items || dept.items.length === 0) {
                html += `<tr><td colspan="4" class="text-center text-muted">No items</td></tr>`;
            }

            html += `</tbody></table></div></div></div>`;
        });

        html += `</div></div></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-success" id="exportExcelBtn">
                            <i class="bx bx-download me-1"></i> Export to Excel
                        </button>
                    </div>
                </div>
            </div>
        </div>`;

        $('#categorizedModal').remove();
        $('body').append(html);
        window.categorizedData = data;

        const modal = new bootstrap.Modal(document.getElementById('categorizedModal'));
        modal.show();

        $('#exportExcelBtn').off('click').on('click', function () { exportToExcel(window.categorizedData); });
    }

    function exportToExcel(data) {
        const form = $('<form>', {
            method: 'POST',
            action: '../../index.php?controller=PayrollUpload&action=exportCategorized'
        });
        form.append($('<input>', { type: 'hidden', name: 'data', value: JSON.stringify(data) }));
        $('body').append(form);
        form.submit();
        form.remove();
    }

    // ── Toast ──────────────────────────────────────────────────────────────

    if (typeof showToast !== 'function') {
        window.showToast = function (type, message) {
            const bgClass = type === 'success' ? 'bg-success'
                          : type === 'error'   ? 'bg-danger'
                          : 'bg-info';

            const $toast = $(`
                <div class="toast align-items-center text-white ${bgClass} border-0" role="alert">
                    <div class="d-flex">
                        <div class="toast-body">${message}</div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto"
                                data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `);

            if ($('#toastContainer').length === 0) {
                $('body').append('<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999;"></div>');
            }

            $('#toastContainer').append($toast);
            new bootstrap.Toast($toast[0], { delay: 3500 }).show();
            $toast.on('hidden.bs.toast', function () { $(this).remove(); });
        };
    }

    // ── Accordion group toggle (inside child rows) ─────────────────────────

    $(document).on('click', '.pu-cat-header', function () {
        $(this).closest('.pu-cat-section').toggleClass('open');
    });

    // ── Restore state on page load ─────────────────────────────────────────

    loadState();

    // ── Modal reset ────────────────────────────────────────────────────────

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
});
