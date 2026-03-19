$(document).ready(function () {

    // uploadedFiles stores ONLY lightweight metadata {file_id, filename, header}.
    // The actual row data lives in the PHP session and is fetched page-by-page
    // via server-side DataTables.
    let uploadedFiles  = [];
    let filesToUpload  = [];
    let payrollTable   = null;
    let currentFileId  = null;

    // ── Helpers ────────────────────────────────────────────────────────────

    function generateFileId() {
        return 'tmp_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    function formatCurrency(amount) {
        return '₱ ' + parseFloat(amount || 0).toLocaleString('en-PH', {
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

    // ── File selector & display ────────────────────────────────────────────

    function updateFileSelector() {
        const $selector = $('#fileSelector');
        $selector.empty();

        if (uploadedFiles.length === 0) {
            hide($('#fileControlsSection'));
            hide($('#payrollHeaderInfo'));
            hide($('#payrollTableContainer'));
            hide($('#submitSection'));
            $('#noFileMessage').show();
            currentFileId = null;
            if (payrollTable) {
                payrollTable.destroy();
                payrollTable = null;
            }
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

        displayFile(0);
    }

    function displayFile(index) {
        if (index < 0 || index >= uploadedFiles.length) return;

        const file = uploadedFiles[index];
        const h    = file.header;

        currentFileId = file.file_id;
        $('#fileSelector').val(index);

        // Header tiles
        $('#headerCompanyName').text(h.company_name           || '—');
        $('#headerMonthPeriod').text(h.month_period           || '—');
        $('#headerPeriodCover').text(h.period_cover           || '—');
        $('#headerClassification').text(h.payroll_classification || '—');
        $('#headerRunType').text(h.run_type                   || '—');
        show($('#payrollHeaderInfo'));

        // Init or reload the server-side DataTable
        if (payrollTable && $.fn.DataTable.isDataTable('#payrollTable')) {
            payrollTable.ajax.reload(null, false); // reload, reset page to 0
        } else {
            initPayrollTable();
        }
        show($('#payrollTableContainer'));
    }

    // ── Server-side DataTable ──────────────────────────────────────────────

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
                    data: 'cost_center', className: 'text-start',
                    render: function (data) {
                        return data === 'NOT FOUND'
                            ? '<span class="badge bg-label-danger">NOT FOUND</span>'
                            : `<span class="badge bg-label-secondary">${data}</span>`;
                    }
                },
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

    // ── 3-group accordion ─────────────────────────────────────────────────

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
        this.value = '';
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

            const tmpId = generateFileId();
            filesToUpload.push({ id: tmpId, file: file, name: file.name });

            $fileList.append(`
                <div class="pu-file-item" id="${tmpId}">
                    <div class="pu-file-item-icon">XLS</div>
                    <span class="pu-file-name" title="${file.name}">${file.name}</span>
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

    // ── Upload ─────────────────────────────────────────────────────────────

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

        function uploadNext(index) {
            if (index >= filesToUpload.length) {
                $btn.prop('disabled', false).html('<i class="bx bx-upload me-1"></i> Upload All');
                hide($progress);
                $('#uploadModal').modal('hide');
                filesToUpload = [];
                $('#fileList').empty();
                hide($('#uploadQueue'));
                $('#uploadAllBtn').prop('disabled', true);
                updateFileSelector();
                showToast('success', `${completed} file(s) parsed successfully.`);
                return;
            }

            const fileData = filesToUpload[index];
            if ($progressFile.length) $progressFile.text(fileData.name);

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
                            const base    = (index / total) * 100;
                            const contrib = (e.loaded / e.total) * (100 / total);
                            const pct     = Math.round(base + contrib);
                            $progressBar.css('width', pct + '%');
                            $progressText.text(pct + '%');
                        }
                    }, false);
                    return xhr;
                },
                success: function (response) {
                    if (response.status === 'success') {
                        // Store only lightweight metadata; data lives in PHP session.
                        uploadedFiles.push({
                            file_id:  response.file_id,
                            filename: response.filename,
                            header:   response.header,
                        });
                        completed++;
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
                complete: function () { uploadNext(index + 1); }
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

    // ── Submit for processing ──────────────────────────────────────────────

    $('#submitAllBtn').on('click', function () {
        if (uploadedFiles.length === 0) {
            showToast('error', 'No files to submit.');
            return;
        }

        const $btn    = $(this);
        const fileIds = uploadedFiles.map(f => f.file_id);

        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Saving…');

        $.ajax({
            url:         '../../index.php?controller=PayrollUpload&action=submitPayroll',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ file_ids: fileIds }),
            dataType:    'json',
            success: function (res) {
                (res.results || []).forEach(function (r) {
                    if (r.status === 'success') {
                        showToast('success',
                            `"${r.filename}" saved — Summary #${r.summary_id}, ${r.saved_rows} dept(s).`);
                        uploadedFiles = uploadedFiles.filter(f => f.file_id !== r.file_id);
                    } else {
                        showToast('error', `"${r.filename}" failed: ${r.message}`);
                    }
                });
                updateFileSelector();
            },
            error: function () {
                showToast('error', 'Failed to save. Please try again.');
            },
            complete: function () {
                $btn.prop('disabled', false)
                    .html('<i class="bx bx-check-circle me-1"></i> Submit for Processing');
            }
        });
    });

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
                $('body').append(
                    '<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999;"></div>'
                );
            }
            $('#toastContainer').append($toast);
            new bootstrap.Toast($toast[0], { delay: 3500 }).show();
            $toast.on('hidden.bs.toast', function () { $(this).remove(); });
        };
    }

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

    // ── Restore state from PHP session on page load ────────────────────────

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
                updateFileSelector();
            }
        }
    );

});
