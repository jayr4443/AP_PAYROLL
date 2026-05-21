$(document).ready(function () {
    let employeeCodeTable;
    const rowCache = new Map();
    let editModalInstance = null;
    const lookupCache = new Map();
    let lastDeletedRowsSnapshot = null;

    function loadDataTable() {
        rowCache.clear();

        if ($.fn.DataTable.isDataTable('#employeeCodeTable')) {
            $('#employeeCodeTable').DataTable().destroy();
        }

        employeeCodeTable = $('#employeeCodeTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            createdRow: function (row, data) {
                if (String(data.ec_status) === '0') {
                    $(row).addClass('row-inactive');
                }
            },
            ajax: {
                url: '../../index.php?controller=EmployeeCode&action=getAll',
                type: 'POST',
                data: function (d) {
                    d.status_filter = $('#statusFilter').val() || 'all';
                },
                error: function (xhr) {
                    console.error('AJAX Error:', xhr.responseText);
                    showToast('error', 'Failed to load data. Please try again.');
                }
            },
            columns: [
                {
                    data: 'empid',
                    className: 'text-start',
                    render: function (val) {
                        return escHtml(val || '');
                    }
                },
                // {
                //     data: null,
                //     render: function (row) {
                //         var parts = [row.firstname || '', row.middlename || '', row.lastname || ''];
                //         var name = parts.filter(function (p) { return p; }).join(' ');
                //         return '<span class="fw-medium">' + escHtml(name) + '</span>';
                //     }
                // },
                {
                    data: 'vendor_code',
                    render: function (val) {
                        return escHtml(val || '');
                    }
                },
                {
                    data: 'customer_code',
                    render: function (val) {
                        return escHtml(val || '');
                    }
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function (data, type, row) {
                        if (type !== 'display') return '';
                        return '<button type="button" ' +
                            'class="btn btn-sm btn-icon btn-outline-primary edit-ec-btn" ' +
                            'title="Edit" ' +
                            'data-row="' + escHtml(JSON.stringify(row)) + '">' +
                            '<i class="bx bx-edit-alt"></i></button>';
                    }
                }
            ]
        });
    }

    loadDataTable();
    initGridActionButtons();

    $('#statusFilter').on('change', function () {
        if (employeeCodeTable) {
            employeeCodeTable.ajax.reload(null, true);
        }
    });

    // ═══════════════════════════════════
    //  ADD MODAL — grid
    // ═══════════════════════════════════

    $('#addModal').on('show.bs.modal', function () {
        hideGridError();
        resetDeleteUndoState();
        clearGrid();
        addGridRow();
        updateGridCount();
    });

    $('#addModal').on('shown.bs.modal', function () {
        focusCell(0, 0);
    });

    $('#btnAddRow').on('click', function () {
        addGridRow();
        updateGridCount();
        var rows = $('#addGridBody tr');
        focusCell(rows.length - 1, 0);
    });

    $('#btnClearAll').on('click', function () {
        resetDeleteUndoState();
        clearGrid();
        addGridRow();
        updateGridCount();
        focusCell(0, 0);
    });

    $('#btnSaveGrid').on('click', function () {
        saveGrid();
    });

    function initGridActionButtons() {
        var clearBtn = document.getElementById('btnClearAll');
        if (!clearBtn) return;

        if (!document.getElementById('btnDeleteNotFound')) {
            var deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'btnDeleteNotFound';
            deleteBtn.className = 'btn btn-sm btn-outline-warning';
            deleteBtn.innerHTML = '<i class="bx bx-filter-alt me-1"></i>Delete All Not Found';
            clearBtn.insertAdjacentElement('afterend', deleteBtn);
            deleteBtn.addEventListener('click', deleteNotFoundRows);
        }

        if (!document.getElementById('btnUndoDeleteNotFound')) {
            var undoBtn = document.createElement('button');
            undoBtn.type = 'button';
            undoBtn.id = 'btnUndoDeleteNotFound';
            undoBtn.className = 'btn btn-sm btn-outline-primary';
            undoBtn.innerHTML = '<i class="bx bx-undo me-1"></i>Undo';
            undoBtn.disabled = true;
            clearBtn.insertAdjacentElement('afterend', undoBtn);
            undoBtn.addEventListener('click', undoDeleteRows);
        }
    }

    function resetDeleteUndoState() {
        lastDeletedRowsSnapshot = null;
        var undoBtn = document.getElementById('btnUndoDeleteNotFound');
        if (undoBtn) undoBtn.disabled = true;
    }

    function captureGridSnapshot() {
        var rows = document.getElementById('addGridBody').rows;
        var snapshot = [];
        for (var i = 0; i < rows.length; i++) {
            snapshot.push({
                empid: getCellValue(i, 0),
                vendor_code: getCellValue(i, 1),
                customer_code: getCellValue(i, 2)
            });
        }
        return snapshot;
    }

    function restoreGridSnapshot(snapshot) {
        clearGrid();
        if (!Array.isArray(snapshot) || snapshot.length === 0) {
            addGridRow();
        } else {
            snapshot.forEach(function (row) {
                addGridRow(row.empid || '', row.vendor_code || '', row.customer_code || '');
            });
        }
        renumberGrid();
        updateGridCount();
        hideGridError();
        batchLookupEmployees();
        focusCell(0, 0);
    }

    function isNotFoundRow(rowIdx) {
        var empid = getCellValue(rowIdx, 0);
        if (!empid) return false;

        var employeeId = getEmployeeId(rowIdx);
        if (!employeeId) return true;

        var row = document.getElementById('addGridBody').rows[rowIdx];
        if (!row) return false;
        var empCell = row.cells[1];
        var input = empCell ? empCell.querySelector('.gp-cell-inner') : null;
        return !!(input && input.classList.contains('is-invalid'));
    }

    function deleteNotFoundRows() {
        var tbody = document.getElementById('addGridBody');
        var rows = tbody.rows;
        if (!rows.length) return;

        var removeIndexes = [];
        for (var i = 0; i < rows.length; i++) {
            if (isNotFoundRow(i)) {
                removeIndexes.push(i);
            }
        }

        if (removeIndexes.length === 0) {
            showToast('warning', 'No "Not found" rows to delete.');
            return;
        }

        lastDeletedRowsSnapshot = captureGridSnapshot();
        for (var j = removeIndexes.length - 1; j >= 0; j--) {
            rows[removeIndexes[j]].remove();
        }

        if (rows.length === 0) {
            addGridRow();
        }

        renumberGrid();
        updateGridCount();
        hideGridError();
        focusCell(0, 0);

        var undoBtn = document.getElementById('btnUndoDeleteNotFound');
        if (undoBtn) undoBtn.disabled = false;
        showToast('success', removeIndexes.length + ' "Not found" row' + (removeIndexes.length !== 1 ? 's' : '') + ' deleted.');
    }

    function undoDeleteRows() {
        if (!lastDeletedRowsSnapshot) {
            showToast('warning', 'Nothing to undo.');
            return;
        }
        restoreGridSnapshot(lastDeletedRowsSnapshot);
        resetDeleteUndoState();
        showToast('success', 'Deleted rows restored.');
    }

    var COL_COUNT = 3;

    function addGridRow(empid, vendorCode, customerCode) {
        var tbody = document.getElementById('addGridBody');
        var rowIdx = tbody.rows.length;

        var tr = document.createElement('tr');
        tr.dataset.row = rowIdx;

        var tdNum = document.createElement('td');
        tdNum.className = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        tr.appendChild(makeEmpIdCell(rowIdx, empid || '', 'e.g. EMP001'));
        tr.appendChild(makeCell(rowIdx, 1, vendorCode || '', 'Vendor code'));
        tr.appendChild(makeCell(rowIdx, 2, customerCode || '', 'Customer code'));

        var tdDel = document.createElement('td');
        tdDel.className = 'gp-cell-del';
        var btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.className = 'btn-row-del';
        btnDel.title = 'Remove row';
        btnDel.innerHTML = '<i class="bx bx-x"></i>';
        btnDel.onclick = function () { removeGridRow(tr); };
        tdDel.appendChild(btnDel);
        tr.appendChild(tdDel);

        tbody.appendChild(tr);
        return tr;
    }

    function makeEmpIdCell(rowIdx, value, placeholder) {
        var td = document.createElement('td');
        td.className = 'gp-cell';

        var div = document.createElement('div');
        div.className = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row = rowIdx;
        div.dataset.col = 0;
        div.dataset.employeeId = '';
        div.setAttribute('data-placeholder', placeholder);
        div.textContent = value;

        div.addEventListener('input', function () {
            this.classList.remove('is-invalid', 'pms-matched');
            this.dataset.employeeId = '';
        });

        div.addEventListener('blur', function () {
            var empid = this.textContent.trim();
            if (empid && !this.dataset.employeeId) {
                lookupSingleEmployee(this, empid);
            }
        });

        div.addEventListener('keydown', function (e) {
            gridKeydown.call(this, e);
        });

        td.appendChild(div);
        return td;
    }

    function makeCell(rowIdx, colIdx, value, placeholder) {
        var td = document.createElement('td');
        td.className = 'gp-cell';

        var div = document.createElement('div');
        div.className = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row = rowIdx;
        div.dataset.col = colIdx;
        div.setAttribute('data-placeholder', placeholder);
        div.textContent = value;

        div.addEventListener('input', function () {
            this.classList.remove('is-invalid');
        });

        div.addEventListener('keydown', function (e) {
            gridKeydown.call(this, e);
        });

        td.appendChild(div);
        return td;
    }

    function gridKeydown(e) {
        var r = +this.dataset.row;
        var c = +this.dataset.col;
        var rowCount = document.getElementById('addGridBody').rows.length;

        if (e.key === 'Tab') {
            e.preventDefault();
            if (!e.shiftKey) {
                if (c < COL_COUNT - 1) focusCell(r, c + 1);
                else if (r < rowCount - 1) focusCell(r + 1, 0);
                else { addGridRow(); updateGridCount(); focusCell(rowCount, 0); }
            } else {
                if (c > 0) focusCell(r, c - 1);
                else if (r > 0) focusCell(r - 1, COL_COUNT - 1);
            }
        }

        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            if (r < rowCount - 1) focusCell(r + 1, c);
            else { addGridRow(); updateGridCount(); focusCell(rowCount, c); }
        }

        if (e.key === 'ArrowDown') { e.preventDefault(); if (r < rowCount - 1) focusCell(r + 1, c); }
        if (e.key === 'ArrowUp') { e.preventDefault(); if (r > 0) focusCell(r - 1, c); }
        if (e.key === 'ArrowRight' && isCaretAtEnd(this)) { e.preventDefault(); if (c < COL_COUNT - 1) focusCell(r, c + 1); }
        if (e.key === 'ArrowLeft' && isCaretAtStart(this)) { e.preventDefault(); if (c > 0) focusCell(r, c - 1); }
        if (e.key === 'Escape') { this.blur(); }
    }

    function removeGridRow(tr) {
        lastDeletedRowsSnapshot = captureGridSnapshot();
        tr.remove();
        renumberGrid();
        updateGridCount();
        if (document.getElementById('addGridBody').rows.length === 0) {
            addGridRow();
            updateGridCount();
            focusCell(0, 0);
        }
        var undoBtn = document.getElementById('btnUndoDeleteNotFound');
        if (undoBtn) undoBtn.disabled = false;
    }

    function clearGrid() {
        document.getElementById('addGridBody').innerHTML = '';
    }

    function renumberGrid() {
        var rows = document.getElementById('addGridBody').rows;
        for (var i = 0; i < rows.length; i++) {
            rows[i].dataset.row = i;
            rows[i].querySelector('.gp-row-num').textContent = i + 1;
            rows[i].querySelectorAll('.gp-cell-inner').forEach(function (el) {
                el.dataset.row = i;
            });
        }
    }

    function focusCell(rowIdx, colIdx) {
        var tbody = document.getElementById('addGridBody');
        var row = tbody.rows[rowIdx];
        if (!row) return;
        var cell = row.cells[colIdx + 1];
        if (!cell) return;

        var div = cell.querySelector('.gp-cell-inner');
        if (div) {
            div.focus();
            try {
                var range = document.createRange();
                range.selectNodeContents(div);
                range.collapse(false);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            } catch (e) {}
        }
    }

    function updateGridCount() {
        var count = document.getElementById('addGridBody').rows.length;
        document.getElementById('gridRowCount').textContent = count + ' row' + (count !== 1 ? 's' : '');
    }

    // ═══════════════════════════════════
    //  EMPLOYEE LOOKUP
    // ═══════════════════════════════════

    function lookupSingleEmployee(div, empid) {
        if (lookupCache.has(empid)) {
            applyLookupResult(div, empid, lookupCache.get(empid));
            return;
        }

        $.ajax({
            url: '../../index.php?controller=EmployeeCode&action=lookupEmployee',
            type: 'POST',
            data: { empid: empid },
            dataType: 'json'
        }).done(function (resp) {
            if (resp && resp.status === 'success' && resp.data) {
                lookupCache.set(empid, resp.data);
                applyLookupResult(div, empid, resp.data);
            } else {
                applyLookupResult(div, empid, null);
            }
        }).fail(function () {
            applyLookupResult(div, empid, null);
        });
    }

    function applyLookupResult(div, empid, data) {
        if (data) {
            div.dataset.employeeId = data.id;
            div.classList.remove('is-invalid');
            div.classList.add('pms-matched');
        } else {
            div.dataset.employeeId = '';
            div.classList.remove('pms-matched');
            div.classList.add('is-invalid');
        }
    }

    function batchLookupEmployees(callback) {
        var tbody = document.getElementById('addGridBody');
        var empids = [];
        var divs = [];

        for (var i = 0; i < tbody.rows.length; i++) {
            var cell = tbody.rows[i].cells[1];
            if (!cell) continue;
            var div = cell.querySelector('.gp-cell-inner');
            if (!div) continue;
            var empid = div.textContent.trim();
            if (empid && !div.dataset.employeeId) {
                if (lookupCache.has(empid)) {
                    applyLookupResult(div, empid, lookupCache.get(empid));
                } else {
                    empids.push(empid);
                    divs.push({ div: div, empid: empid });
                }
            }
        }

        if (empids.length === 0) {
            if (callback) callback();
            return;
        }

        var uniqueEmpids = empids.filter(function (v, i, a) { return a.indexOf(v) === i; });

        $.ajax({
            url: '../../index.php?controller=EmployeeCode&action=lookupEmployees',
            type: 'POST',
            data: { empids: JSON.stringify(uniqueEmpids) },
            dataType: 'json'
        }).done(function (resp) {
            if (resp && resp.status === 'success' && resp.data) {
                var map = resp.data;
                divs.forEach(function (item) {
                    var found = map[item.empid] || null;
                    if (found) lookupCache.set(item.empid, found);
                    applyLookupResult(item.div, item.empid, found);
                });
            }
            if (callback) callback();
        }).fail(function () {
            divs.forEach(function (item) {
                applyLookupResult(item.div, item.empid, null);
            });
            if (callback) callback();
        });
    }

    // ═══════════════════════════════════
    //  PASTE HANDLING
    // ═══════════════════════════════════

    document.addEventListener('paste', function (e) {
        var modalOpen = document.getElementById('addModal').classList.contains('show');
        if (!modalOpen) return;

        var focused = document.activeElement;
        var isInGrid = focused && focused.classList.contains('gp-cell-inner');
        if (!isInGrid) return;

        e.preventDefault();

        var raw = (e.clipboardData || window.clipboardData).getData('text');
        if (!raw || !raw.trim()) return;

        var parsedRows = raw.trim()
            .split(/\r?\n/)
            .map(function (r) { return r.split('\t').map(function (c) { return c.trim(); }); })
            .filter(function (r) { return r.some(function (c) { return c !== ''; }); });
        if (!parsedRows.length) return;

        var tbody = document.getElementById('addGridBody');
        var originRow = +(focused.dataset.row || 0);
        var originCol = +(focused.dataset.col || 0);
        var maxCols = Math.max.apply(null, parsedRows.map(function (r) { return r.length; }));

        var isOnlyEmptyRow = tbody.rows.length === 1 &&
            !getCellValue(0, 0) && !getCellValue(0, 1) && !getCellValue(0, 2);
        if (isOnlyEmptyRow) clearGrid();

        parsedRows.forEach(function (cols, ri) {
            var targetRowIdx = isOnlyEmptyRow ? ri : originRow + ri;
            while (document.getElementById('addGridBody').rows.length <= targetRowIdx) {
                addGridRow();
            }

            if (maxCols >= 2) {
                setCellValue(targetRowIdx, 0, cols[0] || '');
                setCellValue(targetRowIdx, 1, cols[1] || '');
                if (maxCols >= 3) {
                    setCellValue(targetRowIdx, 2, cols[2] || '');
                }
            } else {
                setCellValue(targetRowIdx, originCol, cols[0] || '');
            }
            flashRow(targetRowIdx);
        });

        renumberGrid();
        updateGridCount();
        hideGridError();

        batchLookupEmployees();

        var lastRow = isOnlyEmptyRow ? parsedRows.length - 1 : originRow + parsedRows.length - 1;
        focusCell(lastRow, originCol);
    });

    // ═══════════════════════════════════
    //  GRID HELPERS
    // ═══════════════════════════════════

    function getCellValue(rowIdx, colIdx) {
        var tbody = document.getElementById('addGridBody');
        var row = tbody.rows[rowIdx];
        if (!row) return '';
        var cell = row.cells[colIdx + 1];
        if (!cell) return '';
        var div = cell.querySelector('.gp-cell-inner');
        return div ? div.textContent.trim() : '';
    }

    function setCellValue(rowIdx, colIdx, value) {
        var tbody = document.getElementById('addGridBody');
        var row = tbody.rows[rowIdx];
        if (!row) return;
        var cell = row.cells[colIdx + 1];
        if (!cell) return;
        var div = cell.querySelector('.gp-cell-inner');
        if (div) {
            div.textContent = value;
            div.classList.remove('is-invalid');
            if (colIdx === 0) {
                div.dataset.employeeId = '';
                div.classList.remove('pms-matched');
            }
        }
    }

    function flashRow(rowIdx) {
        var tbody = document.getElementById('addGridBody');
        var row = tbody.rows[rowIdx];
        if (!row) return;
        row.classList.remove('gp-row-flash');
        void row.offsetWidth;
        row.classList.add('gp-row-flash');
    }

    function getEmployeeId(rowIdx) {
        var tbody = document.getElementById('addGridBody');
        var row = tbody.rows[rowIdx];
        if (!row) return '';
        var cell = row.cells[1];
        if (!cell) return '';
        var div = cell.querySelector('.gp-cell-inner');
        return div ? (div.dataset.employeeId || '') : '';
    }

    function summarizeEmpCodeConflicts(data) {
        if (!data || !data.conflicts || !data.conflicts.length) return '';
        return data.conflicts.map(function (c) {
            return (c.employee_label || c.empid || '') + ' (' + (c.matched_field || '') + ')';
        }).join(', ');
    }

    function postEmployeeBulkInsert(payload, extraFields, $btn) {
        var data = { rows: JSON.stringify(payload) };
        if (extraFields) {
            Object.keys(extraFields).forEach(function (k) { data[k] = extraFields[k]; });
        }
        $.ajax({
            url: '../../index.php?controller=EmployeeCode&action=bulkInsert',
            type: 'POST',
            data: data,
            dataType: 'json'
        }).done(function (resp) {
            if (resp && resp.status === 'confirm' && resp.data && resp.data.type === 'shared_employee_code') {
                var msg = resp.message || 'Another employee already uses this code.';
                var detail = summarizeEmpCodeConflicts(resp.data);
                showConfirm({
                    title:       'Duplicate vendor / customer code',
                    message:     msg + (detail ? '\n\n' + detail : ''),
                    confirmText: 'Save anyway',
                    onConfirm: function () {
                        postEmployeeBulkInsert(payload, { confirm_shared_emp_code: 1 }, $btn);
                    }
                });
                return;
            }
            if (!resp || resp.status !== 'success' || !resp.data) {
                showToast('error', (resp && resp.message) ? resp.message : 'Bulk save failed.');
                return;
            }
            var saved    = Number(resp.data.saved || 0);
            var failures = Array.isArray(resp.data.failed) ? resp.data.failed : [];
            if (saved > 0) { loadDataTable(); }
            if (failures.length === 0) {
                showToast('success', saved + ' row' + (saved !== 1 ? 's' : '') + ' saved successfully.');
            } else {
                var lines = failures.map(function (f) {
                    return 'Row ' + (f.rowNo != null ? f.rowNo : '?') + ': ' + (f.message || '') +
                        (f.empid ? ' (employee ' + f.empid + ')' : '');
                });
                showToast('error', 'Saved ' + saved + ' row(s); ' + failures.length + ' failed.', {
                    detailLines: lines,
                    detailTitle: 'Employee codes — rows not saved'
                });
            }
        }).fail(function (xhr) {
            showToast('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Bulk save request failed.');
        }).always(function () {
            if ($btn && $btn.length) {
                $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i><span id="saveGridText">Save</span>');
            }
        });
    }

    // ═══════════════════════════════════
    //  SAVE GRID
    // ═══════════════════════════════════

    function saveGrid() {
        hideGridError();

        var tbody = document.getElementById('addGridBody');
        var payload = [];
        var hasError = false;
        var hasNotFound = false;

        for (var i = 0; i < tbody.rows.length; i++) {
            var empidVal = getCellValue(i, 0);
            var vendorCode = getCellValue(i, 1);
            var customerCode = getCellValue(i, 2);
            var employeeId = getEmployeeId(i);

            if (!empidVal && !vendorCode && !customerCode) continue;

            var rowValid = true;

            if (!empidVal) {
                var empIn = tbody.rows[i].cells[1].querySelector('.gp-cell-inner');
                empIn.classList.add('is-invalid');
                empIn.classList.remove('pms-matched');
                rowValid = false;
            } else if (!employeeId) {
                var empIn2 = tbody.rows[i].cells[1].querySelector('.gp-cell-inner');
                empIn2.classList.add('is-invalid');
                empIn2.classList.remove('pms-matched');
                hasNotFound = true;
                rowValid = false;
            }

            if (!vendorCode && !customerCode) {
                tbody.rows[i].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                tbody.rows[i].cells[3].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }

            if (!rowValid) { hasError = true; continue; }

            payload.push({
                rowNo: i + 1,
                employee_id: Number(employeeId),
                empid: empidVal,
                vendor_code: vendorCode,
                customer_code: customerCode,
                ec_status: 1
            });
        }

        if (hasError) {
            if (hasNotFound) {
                showGridError('Some employee IDs were not found. Please check red highlights.');
            } else {
                showGridError('Some rows are invalid or duplicated (highlighted in red).');
            }
            return;
        }
        if (!payload.length) {
            showGridError('Please enter at least one row before saving.');
            return;
        }

        var $addModal = $('#addModal');
        $addModal.removeClass('fade');
        $addModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Employee Codes',
                message:     'Are you sure you want to save ' + payload.length + ' row' + (payload.length !== 1 ? 's' : '') + '?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    var $btn = $('#btnSaveGrid');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
                    postEmployeeBulkInsert(payload, null, $btn);
                }
            });
        });
        $addModal.modal('hide');
    }

    // ═══════════════════════════════════
    //  EDIT MODAL
    // ═══════════════════════════════════

    $(document).on('click', '.edit-ec-btn', function () {
        var tr = $(this).closest('tr');
        var rowData = employeeCodeTable.row(tr).data();
        if (!rowData) { showToast('error', 'Unable to load selected row.'); return; }

        $('#editForm')[0].reset();

        var modalEl = document.getElementById('editModal');
        var $editModal = $(modalEl);
        if (editModalInstance) { editModalInstance.dispose(); editModalInstance = null; }
        modalEl.removeAttribute('aria-hidden');
        modalEl.removeAttribute('inert');

        $('#editId').val(rowData.ec_id);
        var empLabel = (rowData.empid || '') + ' - ' + [rowData.firstname || '', rowData.middlename || '', rowData.lastname || ''].filter(function (p) { return p; }).join(' ');
        $('#editEmployee').val(empLabel);
        $('#editVendorCode').val(rowData.vendor_code || '');
        $('#editCustomerCode').val(rowData.customer_code || '');

        $('#editStatus').val(String(rowData.ec_status ?? ''));

        $editModal.off('shown.bs.modal.syncSelect').one('shown.bs.modal.syncSelect', function () {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#editStatus'), rowData.ec_status);
            }
        });

        editModalInstance = new bootstrap.Modal(modalEl, { backdrop: true, keyboard: true });
        editModalInstance.show();
    });

    $('#editModal').on('hidden.bs.modal', function () {
        this.removeAttribute('aria-hidden');
        this.removeAttribute('inert');
        if (editModalInstance) { editModalInstance.dispose(); editModalInstance = null; }
    });

    $('#editForm').on('submit', function (e) {
        e.preventDefault();

        var id = $('#editId').val().trim();
        var vendorCode = $('#editVendorCode').val().trim();
        var customerCode = $('#editCustomerCode').val().trim();
        var ecStatus = $('#editStatus').val().trim();

        if (!id) {
            showToast('error', 'Invalid record.');
            return;
        }

        if (!vendorCode && !customerCode) {
            showToast('error', 'At least one code (vendor or customer) is required.');
            return;
        }

        var formData = {
            id: id,
            vendor_code: vendorCode,
            customer_code: customerCode,
            ec_status: ecStatus
        };

        var $editModal = $('#editModal');
        $editModal.removeClass('fade');
        $editModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Employee Code',
                message:     'Are you sure you want to save the changes to this employee code?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    var $btn = $('#btnEditSave');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving…');

                    function postEcUpdate(extra) {
                        var fd = $.extend({}, formData, extra || {});
                        $.ajax({
                            url: '../../index.php?controller=EmployeeCode&action=update',
                            type: 'POST',
                            data: fd,
                            dataType: 'json',
                            success: function (response) {
                                if (response.status === 'confirm' && response.data && response.data.type === 'shared_employee_code') {
                                    var detail = summarizeEmpCodeConflicts(response.data);
                                    showConfirm({
                                        title:       'Duplicate vendor / customer code',
                                        message:     (response.message || '') + (detail ? '\n\n' + detail : ''),
                                        confirmText: 'Save anyway',
                                        onConfirm: function () {
                                            postEcUpdate({ confirm_shared_emp_code: 1 });
                                        }
                                    });
                                    return;
                                }
                                if (response.status === 'success') {
                                    loadDataTable();
                                    showToast('success', response.message);
                                } else {
                                    showToast('error', response.message);
                                }
                            },
                            error: function (xhr) {
                                console.error('[editForm] AJAX Error:', xhr.responseText);
                                showToast('error', 'An error occurred. Please check the console.');
                            },
                            complete: function () {
                                $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i>Update');
                            }
                        });
                    }
                    postEcUpdate(null);
                }
            });
        });
        if (editModalInstance) { editModalInstance.hide(); } else { $editModal.modal('hide'); }
    });

    // ═══════════════════════════════════
    //  EXPORT CSV
    // ═══════════════════════════════════

    $('#btnExport').on('click', function () {
        var rows = [['Employee ID', 'Employee Name', 'Vendor Code', 'Customer Code'].join(',')];
        employeeCodeTable.rows({ search: 'applied' }).data().each(function (row) {
            var name = [row.firstname || '', row.middlename || '', row.lastname || ''].filter(function (p) { return p; }).join(' ');
            rows.push([csvEsc(row.empid || ''), csvEsc(name), csvEsc(row.vendor_code || ''), csvEsc(row.customer_code || '')].join(','));
        });
        var blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'employee_codes.csv';
        a.click();
        URL.revokeObjectURL(url);
        showToast('success', 'CSV exported.');
    });

    // ═══════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════

    function showGridError(msg) {
        document.getElementById('gridErrorMsg').textContent = msg;
        document.getElementById('gridError').classList.remove('d-none');
    }

    function hideGridError() {
        document.getElementById('gridError').classList.add('d-none');
    }

    function isCaretAtEnd(el) {
        var sel = window.getSelection();
        if (!sel.rangeCount) return false;
        var range = sel.getRangeAt(0);
        return range.endOffset === (el.textContent || '').length;
    }

    function isCaretAtStart(el) {
        var sel = window.getSelection();
        if (!sel.rangeCount) return false;
        return sel.getRangeAt(0).startOffset === 0;
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function csvEsc(val) {
        val = String(val ?? '');
        return (val.includes(',') || val.includes('"') || val.includes('\n'))
            ? '"' + val.replace(/"/g, '""') + '"'
            : val;
    }
});
