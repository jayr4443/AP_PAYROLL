$(document).ready(function () {
    let glTable;
    const rowCache = new Map();
    let lastDeletedRowsSnapshot = null;

    function loadGlAccountDataTable() {
        rowCache.clear();

        if ($.fn.DataTable.isDataTable('#glAccountTable')) {
            $('#glAccountTable').DataTable().destroy();
        }

        glTable = $('#glAccountTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            createdRow: function (row, data) {
                if (String(data.account_status) === '0') {
                    $(row).addClass('row-inactive');
                }
            },
            ajax: {
                url: '../../index.php?controller=GLAccounts&action=getAll',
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
                    data: 'account_number',
                    className: 'text-start',
                    render: function (val) {
                        return escHtml(val);
                    }
                },
                {
                    data: 'account_name',
                    render: function (val) {
                        return '<span class="fw-medium">' + escHtml(val) + '</span>';
                    }
                },
                {
                    data: 'assignment',
                    render: function (val) {
                        return escHtml(val);
                    }
                },
                {
                    data: 'reference_key',
                    render: function (val) {
                        return escHtml(val);
                    }
                },
                {
                    data: 'account_type',
                    render: function (val) {
                        return escHtml(val);
                    }
                },
                {
                    data: 'spgl_indicator',
                    render: function (val) {
                        return escHtml(val);
                    }
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function (data, type, row) {
                        if (type !== 'display') return '';
                        return '<button type="button" class="btn btn-sm btn-icon btn-outline-primary edit-account-btn" title="Edit" data-row="' +
                            escHtml(JSON.stringify(row)) +
                            '"><i class="bx bx-edit-alt"></i></button>';
                    }
                }
            ]
        });
    }

    loadGlAccountDataTable();
    initGridActionButtons();

    $('#statusFilter').on('change', function () {
        if (glTable) {
            glTable.ajax.reload(null, true);
        }
    });

    $('#glAccountModal').on('show.bs.modal', function () {
        resetDeleteUndoState();
        clearGrid();
        addGridRow();
        updateGridCount();
        hideGridError();
    });

    $('#glAccountModal').on('shown.bs.modal', function () {
        focusCell(0, 0);
    });

    $('#btnAddRow').on('click', function () {
        addGridRow();
        updateGridCount();
        const rows = $('#addGridBody tr');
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
        const clearBtn = document.getElementById('btnClearAll');
        if (!clearBtn) return;

        if (!document.getElementById('btnDeleteInvalid')) {
            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'btnDeleteInvalid';
            deleteBtn.className = 'btn btn-sm btn-outline-warning';
            deleteBtn.innerHTML = '<i class="bx bx-filter-alt me-1"></i>Delete All Not Found';
            clearBtn.insertAdjacentElement('afterend', deleteBtn);
            deleteBtn.addEventListener('click', deleteInvalidRows);
        }

        if (!document.getElementById('btnUndoDeleteInvalid')) {
            const undoBtn = document.createElement('button');
            undoBtn.type = 'button';
            undoBtn.id = 'btnUndoDeleteInvalid';
            undoBtn.className = 'btn btn-sm btn-outline-primary';
            undoBtn.innerHTML = '<i class="bx bx-undo me-1"></i>Undo';
            undoBtn.disabled = true;
            clearBtn.insertAdjacentElement('afterend', undoBtn);
            undoBtn.addEventListener('click', undoDeleteRows);
        }
    }

    function resetDeleteUndoState() {
        lastDeletedRowsSnapshot = null;
        const undoBtn = document.getElementById('btnUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = true;
    }

    function captureGridSnapshot() {
        const rows = document.getElementById('addGridBody').rows;
        const snapshot = [];
        for (let i = 0; i < rows.length; i++) {
            snapshot.push({
                account_number: getCellValue(i, 0),
                account_name: getCellValue(i, 1),
                assignment: getCellValue(i, 2),
                reference_key: getCellValue(i, 3),
                account_type: getCellValue(i, 4),
                spgl_indicator: getCellValue(i, 5)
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
                addGridRow(
                    row.account_number || '',
                    row.account_name || '',
                    row.assignment || '',
                    row.reference_key || '',
                    row.account_type || 'S',
                    row.spgl_indicator || ''
                );
            });
        }
        renumberGrid();
        updateGridCount();
        hideGridError();
        focusCell(0, 0);
    }

    function isInvalidRow(rowIdx) {
        const row = document.getElementById('addGridBody').rows[rowIdx];
        return !!(row && row.querySelector('.is-invalid'));
    }

    function deleteInvalidRows() {
        const tbody = document.getElementById('addGridBody');
        const rows = tbody.rows;
        if (!rows.length) return;

        const removeIndexes = [];
        for (let i = 0; i < rows.length; i++) {
            if (isInvalidRow(i)) removeIndexes.push(i);
        }

        if (removeIndexes.length === 0) {
            showToast('warning', 'No "Not found" rows to delete.');
            return;
        }

        lastDeletedRowsSnapshot = captureGridSnapshot();
        for (let j = removeIndexes.length - 1; j >= 0; j--) {
            rows[removeIndexes[j]].remove();
        }

        if (rows.length === 0) addGridRow();

        renumberGrid();
        updateGridCount();
        hideGridError();
        focusCell(0, 0);

        const undoBtn = document.getElementById('btnUndoDeleteInvalid');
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

    function addGridRow(accountNumber, accountName, assignment, referenceKey, accountType, spglIndicator) {
        const tbody = document.getElementById('addGridBody');
        const rowIdx = tbody.rows.length;

        const tr = document.createElement('tr');
        tr.dataset.row = rowIdx;

        const tdNum = document.createElement('td');
        tdNum.className = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        tr.appendChild(makeCell(rowIdx, 0, accountNumber || '', 'e.g. 1100001000', true));
        tr.appendChild(makeCell(rowIdx, 1, accountName || '', 'e.g. CASH ON HAND', false));
        tr.appendChild(makeCell(rowIdx, 2, assignment || '', 'e.g. AP', false));
        tr.appendChild(makeCell(rowIdx, 3, referenceKey || '', 'e.g. KEY-001', false));
        tr.appendChild(makeCell(rowIdx, 4, accountType || 'S', 'e.g. S', true));
        tr.appendChild(makeCell(rowIdx, 5, spglIndicator || '', 'e.g. A', true));

        const tdDel = document.createElement('td');
        tdDel.className = 'gp-cell-del';
        const btnDel = document.createElement('button');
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

    function makeCell(rowIdx, colIdx, value, placeholder, isUpper) {
        const td = document.createElement('td');
        td.className = 'gp-cell';

        const div = document.createElement('div');
        div.className = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row = rowIdx;
        div.dataset.col = colIdx;
        div.setAttribute('data-placeholder', placeholder);
        div.textContent = value;

        if (isUpper) {
            div.style.textTransform = 'uppercase';
            div.addEventListener('input', function () {
                const sel = window.getSelection();
                const offset = sel && sel.focusOffset ? sel.focusOffset : 0;
                this.textContent = this.textContent.toUpperCase();
                try {
                    const range = document.createRange();
                    range.setStart(this.childNodes[0] || this, Math.min(offset, (this.textContent || '').length));
                    range.collapse(true);
                    if (sel) {
                        sel.removeAllRanges();
                        sel.addRange(range);
                    }
                } catch (e) {}
            });
        }

        div.addEventListener('input', function () {
            this.classList.remove('is-invalid');
        });

        div.addEventListener('keydown', function (e) {
            const r = +this.dataset.row;
            const c = +this.dataset.col;
            const colCount = 6;
            const rowCount = document.getElementById('addGridBody').rows.length;

            if (e.key === 'Tab') {
                e.preventDefault();
                if (!e.shiftKey) {
                    if (c < colCount - 1) {
                        focusCell(r, c + 1);
                    } else if (r < rowCount - 1) {
                        focusCell(r + 1, 0);
                    } else {
                        addGridRow();
                        updateGridCount();
                        focusCell(rowCount, 0);
                    }
                } else if (c > 0) {
                    focusCell(r, c - 1);
                } else if (r > 0) {
                    focusCell(r - 1, colCount - 1);
                }
            }

            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (r < rowCount - 1) {
                    focusCell(r + 1, c);
                } else {
                    addGridRow();
                    updateGridCount();
                    focusCell(rowCount, c);
                }
            }

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (r < rowCount - 1) focusCell(r + 1, c);
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (r > 0) focusCell(r - 1, c);
            }
            if (e.key === 'ArrowRight' && isCaretAtEnd(this)) {
                e.preventDefault();
                if (c < colCount - 1) focusCell(r, c + 1);
            }
            if (e.key === 'ArrowLeft' && isCaretAtStart(this)) {
                e.preventDefault();
                if (c > 0) focusCell(r, c - 1);
            }
            if (e.key === 'Escape') {
                this.blur();
            }
        });

        td.appendChild(div);
        return td;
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
        const undoBtn = document.getElementById('btnUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = false;
    }

    function clearGrid() {
        document.getElementById('addGridBody').innerHTML = '';
    }

    function renumberGrid() {
        const rows = document.getElementById('addGridBody').rows;
        for (let i = 0; i < rows.length; i++) {
            rows[i].dataset.row = i;
            rows[i].querySelector('.gp-row-num').textContent = i + 1;
            rows[i].querySelectorAll('.gp-cell-inner').forEach(function (div) {
                div.dataset.row = i;
            });
        }
    }

    function focusCell(rowIdx, colIdx) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return;
        const div = row.cells[colIdx + 1] && row.cells[colIdx + 1].querySelector('.gp-cell-inner');
        if (!div) return;
        div.focus();
        try {
            const range = document.createRange();
            range.selectNodeContents(div);
            range.collapse(false);
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
        } catch (e) {}
    }

    function updateGridCount() {
        const count = document.getElementById('addGridBody').rows.length;
        document.getElementById('gridRowCount').textContent = count + ' row' + (count !== 1 ? 's' : '');
    }

    function isGridRowEffectivelyEmpty(rowIdx) {
        const accountNumber = getCellValue(rowIdx, 0);
        const accountName = getCellValue(rowIdx, 1);
        const assignment = getCellValue(rowIdx, 2);
        const referenceKey = getCellValue(rowIdx, 3);
        const accountType = getCellValue(rowIdx, 4).toUpperCase();
        const spglIndicator = getCellValue(rowIdx, 5);

        return !accountNumber &&
            !accountName &&
            !assignment &&
            !referenceKey &&
            !spglIndicator &&
            (!accountType || accountType === 'S');
    }

    document.addEventListener('paste', function (e) {
        const modalOpen = document.getElementById('glAccountModal').classList.contains('show');
        if (!modalOpen) return;

        const focused = document.activeElement;
        const isInGrid = focused && focused.classList.contains('gp-cell-inner');
        if (!isInGrid) return;

        e.preventDefault();
        const raw = (e.clipboardData || window.clipboardData).getData('text');
        if (!raw || !raw.trim()) return;

        // Keep trailing empty Excel columns (e.g. blank Reference Key).
        const normalized = raw.replace(/\r\n/g, '\n').replace(/\r/g, '\n').replace(/\n+$/, '');

        const parsedRows = normalized
            .split('\n')
            .map(function (r) { return r.split('\t').map(function (c) { return c.trim(); }); })
            .filter(function (r) { return r.some(function (c) { return c !== ''; }); });

        if (!parsedRows.length) return;

        const tbody = document.getElementById('addGridBody');
        const originRow = +(focused.dataset.row);
        const originCol = +(focused.dataset.col);
        const maxCols = Math.max.apply(null, parsedRows.map(function (r) { return r.length; }));

        const isOnlyEmptyRow = tbody.rows.length === 1 && isGridRowEffectivelyEmpty(0);
        if (isOnlyEmptyRow) clearGrid();

        parsedRows.forEach(function (cols, ri) {
            const targetRowIdx = isOnlyEmptyRow ? ri : originRow + ri;
            while (document.getElementById('addGridBody').rows.length <= targetRowIdx) {
                addGridRow();
            }

            if (maxCols >= 2) {
                // Multi-column paste starts at focused column and flows right up to 6 columns.
                for (let ci = 0; ci < cols.length; ci++) {
                    const targetCol = originCol + ci;
                    if (targetCol > 5) break;
                    const value = targetCol === 0 || targetCol === 4 || targetCol === 5
                        ? (cols[ci] || '').toUpperCase()
                        : (cols[ci] || '');
                    setCellValue(targetRowIdx, targetCol, value);
                }
            } else {
                // Single-column paste goes down on the focused column.
                const val = originCol === 0 || originCol === 4 || originCol === 5
                    ? (cols[0] || '').toUpperCase()
                    : (cols[0] || '');
                setCellValue(targetRowIdx, originCol, val);
            }

            flashRow(targetRowIdx);
        });

        renumberGrid();
        updateGridCount();
        hideGridError();

        const lastRow = isOnlyEmptyRow ? parsedRows.length - 1 : originRow + parsedRows.length - 1;
        focusCell(lastRow, originCol);
    });

    function getCellValue(rowIdx, colIdx) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return '';
        const div = row.cells[colIdx + 1] && row.cells[colIdx + 1].querySelector('.gp-cell-inner');
        return div ? div.textContent.trim() : '';
    }

    function setCellValue(rowIdx, colIdx, value) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return;
        const div = row.cells[colIdx + 1] && row.cells[colIdx + 1].querySelector('.gp-cell-inner');
        if (div) {
            div.textContent = value;
            div.classList.remove('is-invalid');
        }
    }

    function flashRow(rowIdx) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return;
        row.classList.remove('gp-row-flash');
        void row.offsetWidth;
        row.classList.add('gp-row-flash');
    }

    function saveGrid() {
        hideGridError();

        const tbody = document.getElementById('addGridBody');
        const payload = [];
        let hasError = false;

        for (let i = 0; i < tbody.rows.length; i++) {
            const accountNumber = getCellValue(i, 0).toUpperCase();
            const accountName = getCellValue(i, 1);
            const assignment = getCellValue(i, 2);
            const referenceKey = getCellValue(i, 3);
            const accountType = getCellValue(i, 4).toUpperCase();
            const spglIndicator = getCellValue(i, 5).toUpperCase();

            if (isGridRowEffectivelyEmpty(i)) continue;

            let rowValid = true;
            if (!accountNumber) {
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!accountName) {
                tbody.rows[i].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!assignment) {
                tbody.rows[i].cells[3].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!accountType) {
                tbody.rows[i].cells[5].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }

            if (!rowValid) {
                hasError = true;
                continue;
            }

            payload.push({
                rowNo: i + 1,
                account_number: accountNumber,
                account_name: accountName,
                assignment: assignment,
                reference_key: referenceKey,
                account_type: accountType,
                spgl_indicator: spglIndicator,
                account_status: 1
            });
        }

        if (hasError) {
            showGridError('Some rows are missing required fields (highlighted in red).');
            return;
        }

        if (!payload.length) {
            showGridError('Please enter at least one row before saving.');
            return;
        }

        const $addModal = $('#glAccountModal');
        $addModal.removeClass('fade');
        $addModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save GL Accounts',
                message:     'Are you sure you want to save ' + payload.length + ' row' + (payload.length !== 1 ? 's' : '') + '?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnSaveGrid');
                    $btn.prop('disabled', true)
                        .html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                    $.ajax({
                        url: '../../index.php?controller=GLAccounts&action=bulkInsert',
                        type: 'POST',
                        data: { rows: JSON.stringify(payload) },
                        dataType: 'json'
                    }).done(function (resp) {
                        if (!resp || resp.status !== 'success' || !resp.data) {
                            showToast('error', (resp && resp.message) ? resp.message : 'Bulk save failed.');
                            return;
                        }
                        const saved    = Number(resp.data.saved || 0);
                        const failures = Array.isArray(resp.data.failed) ? resp.data.failed : [];
                        if (saved > 0) { loadGlAccountDataTable(); }
                        if (failures.length === 0) {
                            showToast('success', saved + ' row' + (saved !== 1 ? 's' : '') + ' saved successfully.');
                        } else {
                            showToast('error', 'Saved ' + saved + ', ' + failures.length + ' failed: ' + (failures[0].message || 'duplicate or invalid.'));
                        }
                    }).fail(function (xhr) {
                        showToast('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Bulk save request failed.');
                    }).always(function () {
                        $btn.prop('disabled', false)
                            .html('<i class="bx bx-save me-1"></i><span id="saveGridText">Save</span>');
                    });
                }
            });
        });
        $addModal.modal('hide');
    }

    let editModalInstance = null;

    $(document).on('click', '.edit-account-btn', function () {
        const tr = $(this).closest('tr');
        const accountData = glTable.row(tr).data();
        if (!accountData) { showToast('error', 'Unable to load selected row.'); return; }

        $('#editForm')[0].reset();

        const modalEl = document.getElementById('editModal');
        const $editModal = $(modalEl);
        if (editModalInstance) { editModalInstance.dispose(); editModalInstance = null; }
        modalEl.removeAttribute('aria-hidden');
        modalEl.removeAttribute('inert');

        $('#editId').val(accountData.account_id);
        $('#editCode').val(accountData.account_number);
        $('#editName').val(accountData.account_name);
        $('#editAssignment').val(accountData.assignment);
        $('#editReferenceKey').val(accountData.reference_key || '');
        $('#editAccountType').val(accountData.account_type || 'S');
        $('#editSpglIndicator').val(accountData.spgl_indicator || '');

        $('#editStatus').val(String(accountData.account_status ?? ''));

        $editModal.off('shown.bs.modal.syncSelect').one('shown.bs.modal.syncSelect', function () {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#editStatus'), accountData.account_status);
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

        const id = $('#editId').val().trim();
        const accountNumber = $('#editCode').val().trim().toUpperCase();
        const accountName = $('#editName').val().trim();
        const assignment = $('#editAssignment').val().trim();
        const referenceKey = $('#editReferenceKey').val().trim();
        const accountType = $('#editAccountType').val().trim().toUpperCase();
        const spglIndicator = $('#editSpglIndicator').val().trim().toUpperCase();
        const accountStatus = $('#editStatus').val().trim();

        if (!id || !accountNumber || !accountName || !assignment || !accountType || accountStatus === '') {
            showToast('error', 'Account number, account name, assignment, account type, and status are required.');
            return;
        }

        const formData = {
            id: id,
            account_number: accountNumber,
            account_name: accountName,
            assignment: assignment,
            reference_key: referenceKey,
            account_type: accountType,
            spgl_indicator: spglIndicator,
            account_status: accountStatus
        };

        const $editModal = $('#editModal');
        $editModal.removeClass('fade');
        $editModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save GL Account',
                message:     'Are you sure you want to save the changes to this GL account?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnEditSave');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                    $.ajax({
                        url: '../../index.php?controller=GLAccounts&action=update',
                        type: 'POST',
                        data: formData,
                        dataType: 'json',
                        success: function (response) {
                            if (response.status === 'success') {
                                loadGlAccountDataTable();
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
            });
        });
        if (editModalInstance) { editModalInstance.hide(); } else { $editModal.modal('hide'); }
    });

    $('#btnExport').on('click', function () {
        const rows = [['GL Account Number', 'GL Account Name', 'Assignment', 'Reference Key', 'Account Type', 'SPGL Indicator'].join(',')];
        glTable.rows({ search: 'applied' }).data().each(function (row) {
            rows.push([
                csvEsc(row.account_number),
                csvEsc(row.account_name),
                csvEsc(row.assignment),
                csvEsc(row.reference_key),
                csvEsc(row.account_type),
                csvEsc(row.spgl_indicator)
            ].join(','));
        });
        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'gl_accounts.csv';
        a.click();
        URL.revokeObjectURL(url);
        showToast('success', 'CSV exported.');
    });

    function showGridError(msg) {
        document.getElementById('gridErrorMsg').textContent = msg;
        document.getElementById('gridError').classList.remove('d-none');
    }

    function hideGridError() {
        document.getElementById('gridError').classList.add('d-none');
    }

    function isCaretAtEnd(el) {
        const sel = window.getSelection();
        if (!sel.rangeCount) return false;
        const range = sel.getRangeAt(0);
        return range.endOffset === (el.textContent || '').length;
    }

    function isCaretAtStart(el) {
        const sel = window.getSelection();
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
