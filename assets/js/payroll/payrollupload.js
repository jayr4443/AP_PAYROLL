$(document).ready(function() {
    let uploadedFiles = [];
    let filesToUpload = [];
    let payrollTable = null;

    // =====================
    // UTILITY FUNCTIONS
    // =====================

    function generateFileId() {
        return 'file_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    // Format child row (employee list)
    function formatChildRow(employees) {
        if (!employees || employees.length === 0) {
            return '<div class="p-3 text-muted">No employees found.</div>';
        }
        
        let html = '<table class="table table-sm table-striped mb-0 ms-4" style="width: 95%;">';
        html += '<thead class="table-secondary"><tr>';
        html += '<th>Employee ID</th><th>Name</th><th class="text-end">Gross Income</th>';
        html += '<th class="text-end">Total Deductions</th><th class="text-end">Net Pay</th>';
        html += '</tr></thead><tbody>';
        
        employees.forEach(function(emp) {
            html += `<tr>
                <td>${emp.employee_id}</td>
                <td>${emp.employee_name}</td>
                <td class="text-end">${formatCurrency(emp.gross_income)}</td>
                <td class="text-end text-danger">${formatCurrency(emp.total_deductions)}</td>
                <td class="text-end fw-bold">${formatCurrency(emp.net_pay)}</td>
            </tr>`;
        });
        
        html += '</tbody></table>';
        return html;
    }

    function formatCurrency(amount) {
        return '₱ ' + parseFloat(amount || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // =====================
    // UI UPDATE FUNCTIONS
    // =====================

    function updateFileSelector() {
        const $selector = $('#fileSelector');
        $selector.empty();

        if (uploadedFiles.length === 0) {
            $('#fileControlsSection').hide();
            $('#payrollHeaderInfo').hide();
            $('#payrollTableContainer').hide();
            $('#submitSection').hide();
            $('#noFileMessage').show();
            return;
        }

        uploadedFiles.forEach(function(file, index) {
            const companyName = file.header.company_name || 'Unknown';
            const monthPeriod = file.header.month_period || '';
            const payrollType = file.header.payroll_type || '';
            
            let label = companyName;
            if (monthPeriod) label += ` (${monthPeriod})`;
            if (payrollType) label += ` - ${payrollType}`;
            
            $selector.append(`<option value="${index}">${label}</option>`);
        });

        $('#fileCountBadge').text(uploadedFiles.length + ' file(s)');
        $('#totalFilesCount').text(uploadedFiles.length);
        $('#noFileMessage').hide();
        $('#fileControlsSection').show();
        $('#submitSection').show();

        displayFile(0);
    }

    function displayFile(index) {
        if (index < 0 || index >= uploadedFiles.length) return;

        const file = uploadedFiles[index];
        const header = file.header;
        
        // Update header info
        $('#headerCompanyName').text(header.company_name || '-');
        $('#headerPeriodCover').text(header.period_cover || '-');
        $('#headerPeriodNumber').text(header.period_number || '-');
        $('#headerPayrollRunType').text(header.payroll_run_type || '-');
        $('#payrollHeaderInfo').show();

        // Update DataTable
        initPayrollTable(file.data || []);
        $('#payrollTableContainer').show();
        $('#fileSelector').val(index);
    }

    function initPayrollTable(data) {
        if ($.fn.DataTable.isDataTable('#payrollTable')) {
            $('#payrollTable').DataTable().destroy();
        }

        payrollTable = $('#payrollTable').DataTable({
            data: data,
            ordering: false,
            paging: false,
            searching: false,
            info: false,
            columns: [
                {
                    className: 'dt-control',
                    orderable: false,
                    data: null,
                    defaultContent: '<i class="bx bx-plus-circle text-primary" style="cursor:pointer; font-size: 1.2rem;"></i>'
                },
                { data: 'department' },
                { 
                    data: 'cost_center',
                    render: function(data) {
                        if (data === 'NOT FOUND') {
                            return '<span class="badge bg-label-danger">NOT FOUND</span>';
                        }
                        return data;
                    }
                },
                { 
                    data: 'manning',
                    className: 'text-center',
                    render: function(data) {
                        return `<span class="badge bg-label-primary">${data}</span>`;
                    }
                },
                {
                    data: 'gross_income',
                    className: 'text-end',
                    render: function(data) {
                        return formatCurrency(data);
                    }
                },
                {
                    data: 'total_deductions',
                    className: 'text-end',
                    render: function(data) {
                        return `<span class="text-danger">${formatCurrency(data)}</span>`;
                    }
                },
                {
                    data: 'net_pay',
                    className: 'text-end',
                    render: function(data) {
                        return `<strong class="text-success">${formatCurrency(data)}</strong>`;
                    }
                }
            ]
        });

        // Child row toggle
        $('#payrollTable tbody').off('click', 'td.dt-control').on('click', 'td.dt-control', function() {
            const tr = $(this).closest('tr');
            const row = payrollTable.row(tr);
            const icon = $(this).find('i');

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
                icon.removeClass('bx-minus-circle text-danger').addClass('bx-plus-circle text-primary');
            } else {
                row.child(formatChildRow(row.data())).show();
                tr.addClass('shown');
                icon.removeClass('bx-plus-circle text-primary').addClass('bx-minus-circle text-danger');
            }
        });
    }

    // Format child row - CATEGORIZED BREAKDOWN
    function formatChildRow(data) {
        if (!data.categories) {
            return '<div class="p-3 text-muted">No category data found.</div>';
        }
        
        let html = '<div class="p-3 bg-light">';
        html += '<div class="row">';
        
        // Define category colors
        const categoryColors = {
            'SALARIES': 'primary',
            'STATUTORY DEDUCTIONS': 'warning',
            'LOAN DEDUCTIONS': 'danger',
            'EMPLOYER SHARE': 'info',
            'SUMMARY': 'success'
        };
        
        // Create card for each category
        Object.keys(data.categories).forEach(function(categoryName) {
            const items = data.categories[categoryName];
            const color = categoryColors[categoryName] || 'secondary';
            
            // Calculate category total
            let categoryTotal = 0;
            items.forEach(function(item) {
                categoryTotal += parseFloat(item.amount) || 0;
            });
            
            // Skip if all zeros
            if (categoryTotal === 0) return;
            
            html += `
            <div class="col-md-4 mb-3">
                <div class="card h-100 border-${color}">
                    <div class="card-header bg-${color} text-white py-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong>${categoryName}</strong>
                            <span class="badge bg-white text-${color}">${formatCurrency(categoryTotal)}</span>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm table-striped mb-0">
                            <tbody>`;
            
            items.forEach(function(item) {
                if (parseFloat(item.amount) !== 0) {
                    html += `
                        <tr>
                            <td class="ps-3">${item.name}</td>
                            <td class="text-end pe-3">${formatCurrency(item.amount)}</td>
                        </tr>`;
                }
            });
            
            html += `
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>`;
        });
        
        html += '</div></div>';
        return html;
    }

    // =====================
    // DRAG & DROP HANDLING
    // =====================

    const $dropZone = $('#dropZone');
    const $fileInput = $('#fileInput');

    $('#browseBtn').on('click', function(e) {
        e.stopPropagation();
        $fileInput.trigger('click');
    });

    $dropZone.on('click', function(e) {
        if (!$(e.target).is('button') && !$(e.target).closest('button').length) {
            $fileInput.trigger('click');
        }
    });

    $fileInput.on('click', function(e) {
        e.stopPropagation();
    });

    $dropZone.on('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).css({ 'border-color': '#0d6efd', 'background': '#e7f1ff' });
    });

    $dropZone.on('dragleave drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).css({ 'border-color': '#dee2e6', 'background': '#f8f9fa' });
    });

    $dropZone.on('drop', function(e) {
        const files = e.originalEvent.dataTransfer.files;
        handleFileSelection(files);
    });

    $fileInput.on('change', function() {
        handleFileSelection(this.files);
    });

    function handleFileSelection(files) {
        if (!files || files.length === 0) return;

        const $fileList = $('#fileList');
        
        Array.from(files).forEach(function(file) {
            const ext = file.name.split('.').pop().toLowerCase();
            if (!['xlsx', 'xls'].includes(ext)) {
                showToast('error', `Invalid file type: ${file.name}`);
                return;
            }

            if (filesToUpload.some(f => f.name === file.name)) {
                showToast('error', `File already added: ${file.name}`);
                return;
            }

            const fileId = generateFileId();
            filesToUpload.push({ id: fileId, file: file, name: file.name });

            $fileList.append(`
                <div class="list-group-item d-flex justify-content-between align-items-center" id="${fileId}">
                    <div>
                        <i class="bx bx-file text-success me-2"></i>
                        <span>${file.name}</span>
                        <small class="text-muted ms-2">(${(file.size / 1024).toFixed(1)} KB)</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger remove-queue-file" data-id="${fileId}">
                        <i class="bx bx-x"></i>
                    </button>
                </div>
            `);
        });

        if (filesToUpload.length > 0) {
            $('#uploadQueue').show();
            $('#uploadAllBtn').prop('disabled', false);
        }
    }

    $(document).on('click', '.remove-queue-file', function() {
        const fileId = $(this).data('id');
        filesToUpload = filesToUpload.filter(f => f.id !== fileId);
        $(`#${fileId}`).remove();

        if (filesToUpload.length === 0) {
            $('#uploadQueue').hide();
            $('#uploadAllBtn').prop('disabled', true);
        }
    });

    // =====================
    // UPLOAD HANDLING
    // =====================

    $('#uploadAllBtn').on('click', function() {
        if (filesToUpload.length === 0) return;

        const $btn = $(this);
        const $progress = $('#uploadProgressSection');
        const $progressBar = $('#uploadProgressBar');
        const $progressText = $('#uploadProgressText');

        $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Uploading...');
        $progress.show();

        let completed = 0;
        const total = filesToUpload.length;

        function uploadNext(index) {
            if (index >= filesToUpload.length) {
                $btn.prop('disabled', false).html('<i class="bx bx-upload me-1"></i> Upload All');
                $progress.hide();
                $('#uploadModal').modal('hide');
                
                filesToUpload = [];
                $('#fileList').empty();
                $('#uploadQueue').hide();
                $('#uploadAllBtn').prop('disabled', true);

                updateFileSelector();
                showToast('success', `Successfully uploaded ${completed} file(s)`);
                return;
            }

            const fileData = filesToUpload[index];
            const formData = new FormData();
            formData.append('payroll_file', fileData.file);

            $.ajax({
                url: '../../index.php?controller=PayrollUpload&action=uploadExcel',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    console.log('Upload response:', response);  // Debug log
    
                    if (response.debug) {
                        console.log('Company searched:', response.debug.company_searched);
                        console.log('Available cost centers:', response.debug.available_cost_centers);
                    }
                    if (response.status === 'success') {
                        uploadedFiles.push({
                            id: fileData.id,
                            filename: fileData.name,
                            header: response.header,
                            data: response.data || []
                        });
                        completed++;
                        
                        const percent = Math.round(((index + 1) / total) * 100);
                        $progressBar.css('width', percent + '%');
                        $progressText.text(percent + '%');

                        $(`#${fileData.id}`).addClass('list-group-item-success')
                            .find('.remove-queue-file').remove();
                        $(`#${fileData.id}`).append('<i class="bx bx-check text-success"></i>');
                    } else {
                        $(`#${fileData.id}`).addClass('list-group-item-danger');
                        showToast('error', `Failed: ${fileData.name} - ${response.message}`);
                    }
                },
                error: function() {
                    $(`#${fileData.id}`).addClass('list-group-item-danger');
                    showToast('error', `Error uploading: ${fileData.name}`);
                },
                complete: function() {
                    uploadNext(index + 1);
                }
            });
        }

        uploadNext(0);
    });

    // =====================
    // FILE CONTROLS
    // =====================

    $('#fileSelector').on('change', function() {
        displayFile(parseInt($(this).val()));
    });

    $('#removeFileBtn').on('click', function() {
        const index = parseInt($('#fileSelector').val());
        if (index >= 0 && index < uploadedFiles.length) {
            const filename = uploadedFiles[index].filename;
            if (confirm(`Remove "${filename}" from preview?`)) {
                uploadedFiles.splice(index, 1);
                updateFileSelector();
                showToast('success', 'File removed from preview');
            }
        }
    });

    $('#clearAllBtn').on('click', function() {
        if (uploadedFiles.length === 0) return;
        if (confirm('Remove all files from preview?')) {
            uploadedFiles = [];
            updateFileSelector();
            showToast('success', 'All files cleared');
        }
    });

    $('#submitAllBtn').on('click', function() {
    if (uploadedFiles.length === 0) {
        showToast('error', 'No files to submit');
        return;
    }

    const $btn = $(this);
    $btn.prop('disabled', true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Processing...');

    const file = uploadedFiles[parseInt($('#fileSelector').val())];

    $.ajax({
        url: '../../index.php?controller=PayrollUpload&action=getCategorizedData',
        type: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({
            payrollData: file.data,
            header: file.header
        }),
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                showCategorizedPreview(response);
            } else {
                showToast('error', response.message);
            }
        },
        error: function(xhr) {
            console.error('Error:', xhr.responseText);
            showToast('error', 'Failed to categorize data');
        },
        complete: function() {
            $btn.prop('disabled', false).html('<i class="bx bx-check-circle me-1"></i> Submit for Processing');
        }
    });
});

    function showCategorizedPreview(data) {
        console.log('Categorized data:', data); // Debug log
        
        // Check if data exists
        if (!data.by_department || data.by_department.length === 0) {
            showToast('error', 'No categorized data found. Check reference_key mappings.');
            return;
        }
        
        let html = `
        <div class="modal fade" id="categorizedModal" tabindex="-1">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">
                            <i class="bx bx-category me-2"></i>
                            ${data.header.company_name || 'Payroll'} - ${data.header.period_cover || ''}
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        
                        <!-- Grand Totals -->
                        <div class="card mb-4">
                            <div class="card-header bg-success text-white">
                                <h6 class="mb-0"><i class="bx bx-bar-chart me-2"></i>Grand Totals by Category</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Category</th>
                                                <th>Line Item</th>
                                                <th>GL Account</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>`;
        
        if (data.grand_totals && data.grand_totals.length > 0) {
            data.grand_totals.forEach(function(item) {
                html += `
                    <tr>
                        <td><strong>${item.category_name || '-'}</strong></td>
                        <td>${item.sub_2 || '-'}</td>
                        <td><code>${item.gl_account || '-'}</code></td>
                        <td class="text-end fw-bold text-primary">${formatCurrency(item.amount)}</td>
                    </tr>`;
            });
        } else {
            html += `<tr><td colspan="4" class="text-center text-muted">No totals available</td></tr>`;
        }
        
        html += `
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                        <!-- By Department -->
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0"><i class="bx bx-buildings me-2"></i>Breakdown by Department (${data.by_department.length} departments)</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="accordion accordion-flush" id="deptAccordion">`;
        
        data.by_department.forEach(function(dept, index) {
            const collapseId = 'collapse-dept-' + index;
            const headerId = 'heading-dept-' + index;
            
            // Calculate department total
            let deptTotal = 0;
            if (dept.items && dept.items.length > 0) {
                dept.items.forEach(function(item) {
                    deptTotal += parseFloat(item.amount) || 0;
                });
            }
            
            html += `
                <div class="accordion-item">
                    <h2 class="accordion-header" id="${headerId}">
                        <button class="accordion-button collapsed" type="button" 
                                data-bs-toggle="collapse" data-bs-target="#${collapseId}" 
                                aria-expanded="false" aria-controls="${collapseId}">
                            <div class="d-flex justify-content-between align-items-center w-100 me-3">
                                <div>
                                    <strong>${dept.department || 'Unknown'}</strong>
                                </div>
                                <div>
                                    <span class="badge bg-secondary me-2">CC: ${dept.cost_center || 'N/A'}</span>
                                    <span class="badge bg-primary me-2">Manning: ${dept.manning || 0}</span>
                                    <span class="badge bg-success">${formatCurrency(deptTotal)}</span>
                                </div>
                            </div>
                        </button>
                    </h2>
                    <div id="${collapseId}" class="accordion-collapse collapse" 
                        aria-labelledby="${headerId}" data-bs-parent="#deptAccordion">
                        <div class="accordion-body p-0">
                            <table class="table table-sm table-striped mb-0">
                                <thead class="table-secondary">
                                    <tr>
                                        <th>Category</th>
                                        <th>Line Item</th>
                                        <th>GL Account</th>
                                        <th class="text-end">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>`;
            
            if (dept.items && dept.items.length > 0) {
                dept.items.forEach(function(item) {
                    html += `
                        <tr>
                            <td>${item.category_name || '-'}</td>
                            <td>${item.sub_2 || '-'}</td>
                            <td><code>${item.gl_account || '-'}</code></td>
                            <td class="text-end">${formatCurrency(item.amount)}</td>
                        </tr>`;
                });
            } else {
                html += `<tr><td colspan="4" class="text-center text-muted">No items found for this department</td></tr>`;
            }
            
            html += `
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>`;
        });
        
        html += `
                                </div>
                            </div>
                        </div>
                        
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
        
        // Remove existing modal
        $('#categorizedModal').remove();
        
        // Append new modal
        $('body').append(html);
        
        // Store data for export
        window.categorizedData = data;
        
        // Show modal
        const modalElement = document.getElementById('categorizedModal');
        const modal = new bootstrap.Modal(modalElement);
        modal.show();
        
        // Export handler
        $('#exportExcelBtn').off('click').on('click', function() {
            exportToExcel(window.categorizedData);
        });
    }

    function exportToExcel(data) {
        // Create form and submit to download
        const form = $('<form>', {
            method: 'POST',
            action: '../../index.php?controller=PayrollUpload&action=exportCategorized'
        });
        
        form.append($('<input>', {
            type: 'hidden',
            name: 'data',
            value: JSON.stringify(data)
        }));
        
        $('body').append(form);
        form.submit();
        form.remove();
    }

    // =====================
    // TOAST FUNCTION
    // =====================
    
    if (typeof showToast !== 'function') {
        window.showToast = function(type, message) {
            const bgClass = type === 'success' ? 'bg-success' : 
                           type === 'error' ? 'bg-danger' : 'bg-info';
            
            const toast = $(`
                <div class="toast align-items-center text-white ${bgClass} border-0" role="alert">
                    <div class="d-flex">
                        <div class="toast-body">${message}</div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `);

            if ($('#toastContainer').length === 0) {
                $('body').append('<div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3"></div>');
            }

            $('#toastContainer').append(toast);
            const bsToast = new bootstrap.Toast(toast[0], { delay: 3000 });
            bsToast.show();
            toast.on('hidden.bs.toast', function() { $(this).remove(); });
        };
    }

    // Reset modal on close
    $('#uploadModal').on('hidden.bs.modal', function() {
        filesToUpload = [];
        $('#fileList').empty();
        $('#uploadQueue').hide();
        $('#uploadAllBtn').prop('disabled', true);
        $('#uploadProgressSection').hide();
        $('#uploadProgressBar').css('width', '0%');
        $('#fileInput').val('');
    });
});