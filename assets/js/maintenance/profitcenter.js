$(document).ready(function () {

    let profitTable;
    const rowCache = new Map();
    let lastDeletedRowsSnapshot = null;

    /* ════════════════════════════════
       DATATABLE
    ════════════════════════════════ */
    function loadCenterDataTable() {
        rowCache.clear();

        if ($.fn.DataTable.isDataTable('#profitTable')) {
            $('#profitTable').DataTable().destroy();
        }

        profitTable = $('#profitTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            createdRow: function (row, data) {
                if (String(data.center_status) === '0') {
                    $(row).addClass('row-inactive');
                }
            },
            ajax: {
                url: '../../index.php?controller=ProfitCenter&action=getAll',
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
                    data: 'center_code',
                    className: 'text-start',
                    render: function (val) {
                        return `${escHtml(val)}`;
                    }
                },
                {
                    data: 'center_description',
                    render: function (val) {
                        return `<span class="fw-medium">${escHtml(val)}</span>`;
                    }
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function (data, type, row) {
                        if (type !== 'display') return '';
                        return `<button type="button"
                                    class="btn btn-sm btn-icon btn-outline-primary edit-center-btn"
                                    title="Edit"
                                    data-row="${escHtml(JSON.stringify(row))}">
                                    <i class="bx bx-edit-alt"></i>
                                </button>`;
                    }
                }
            ]
        });
    }

    loadCenterDataTable();
    initGridActionButtons();

    $('#statusFilter').on('change', function () {
        if (profitTable) {
            profitTable.ajax.reload(null, true);
        }
    });

    /* ════════════════════════════════
       ADD MODAL — Grid
    ════════════════════════════════ */

    // Open: seed 1 empty row
    $('#profitCenterModal').on('show.bs.modal', function () {
        resetDeleteUndoState();
        clearGrid();
        addGridRow();
        updateGridCount();
        hideGridError();
    });

    // Focus first cell after open
    $('#profitCenterModal').on('shown.bs.modal', function () {
        focusCell(0, 0);
    });

    // + Add Row button
    $('#btnAddRow').on('click', function () {
        addGridRow();
        updateGridCount();
        const rows = $('#addGridBody tr');
        focusCell(rows.length - 1, 0);
    });

    // Clear all
    $('#btnClearAll').on('click', function () {
        resetDeleteUndoState();
        clearGrid();
        addGridRow();
        updateGridCount();
        focusCell(0, 0);
    });

    // Save button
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
                center_code: getCellValue(i, 0),
                center_description: getCellValue(i, 1)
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
                addGridRow(row.center_code || '', row.center_description || '');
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

    /* ── Grid: build a row ── */
    function addGridRow(code, name) {
        const tbody = document.getElementById('addGridBody');
        const rowIdx = tbody.rows.length;

        const tr = document.createElement('tr');
        tr.dataset.row = rowIdx;

        // Row number
        const tdNum = document.createElement('td');
        tdNum.className = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        // Profit Center Code cell
        tr.appendChild(makeCell(rowIdx, 0, code || '', 'e.g. 1090000010', true));

        // Profit Center Name cell
        tr.appendChild(makeCell(rowIdx, 1, name || '', 'e.g. HMO100', false));

        // Delete button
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

    function makeCell(rowIdx, colIdx, value, placeholder, isCode) {
        const td = document.createElement('td');
        td.className = 'gp-cell';

        const div = document.createElement('div');
        div.className = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row = rowIdx;
        div.dataset.col = colIdx;
        div.setAttribute('data-placeholder', placeholder);
        div.textContent = value;

        if (isCode) {
            // Keep exactly what user typed for strict matching.
        }

        // Remove invalid styling on input
        div.addEventListener('input', function () {
            this.classList.remove('is-invalid');
        });

        // Keyboard navigation
        div.addEventListener('keydown', function (e) {
            const r = +this.dataset.row;
            const c = +this.dataset.col;
            const colCount = 2;
            const rowCount = document.getElementById('addGridBody').rows.length;

            if (e.key === 'Tab') {
                e.preventDefault();
                if (!e.shiftKey) {
                    if (c < colCount - 1) focusCell(r, c + 1);
                    else if (r < rowCount - 1) focusCell(r + 1, 0);
                    else { addGridRow(); updateGridCount(); focusCell(rowCount, 0); }
                } else {
                    if (c > 0) focusCell(r, c - 1);
                    else if (r > 0) focusCell(r - 1, colCount - 1);
                }
            }

            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (r < rowCount - 1) focusCell(r + 1, c);
                else { addGridRow(); updateGridCount(); focusCell(rowCount, c); }
            }

            if (e.key === 'ArrowDown') { e.preventDefault(); if (r < rowCount - 1) focusCell(r + 1, c); }
            if (e.key === 'ArrowUp') { e.preventDefault(); if (r > 0) focusCell(r - 1, c); }
            if (e.key === 'ArrowRight' && isCaretAtEnd(this)) { e.preventDefault(); if (c < colCount - 1) focusCell(r, c + 1); }
            if (e.key === 'ArrowLeft' && isCaretAtStart(this)) { e.preventDefault(); if (c > 0) focusCell(r, c - 1); }
            if (e.key === 'Escape') { this.blur(); }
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

    /* ════════════════════════════════
       PASTE — Ctrl+V into grid
       • 2 cols  → fills Code + Name (regardless of focused col)
       • 1 col   → fills whichever column is currently focused
       • Starts from the focused row, appends new rows as needed
    ════════════════════════════════ */
    document.addEventListener('paste', function (e) {
        const modalOpen = document.getElementById('profitCenterModal').classList.contains('show');
        if (!modalOpen) return;

        const focused = document.activeElement;
        const isInGrid = focused && focused.classList.contains('gp-cell-inner');
        if (!isInGrid) return;

        e.preventDefault();

        const raw = (e.clipboardData || window.clipboardData).getData('text');
        if (!raw || !raw.trim()) return;

        // Parse clipboard into rows × cols
        const parsedRows = raw.trim()
            .split(/\r?\n/)
            .map(r => r.split('\t').map(c => c.trim()))
            .filter(r => r.some(c => c !== ''));

        if (!parsedRows.length) return;

        const tbody = document.getElementById('addGridBody');
        const originRow = +(focused.dataset.row);   // row where paste begins
        const originCol = +(focused.dataset.col);   // col where paste begins (0 or 1)

        // Detect how many columns were copied
        const maxCols = Math.max(...parsedRows.map(r => r.length));

        // If the grid has only one blank row, wipe it so pasted data starts clean
        const isOnlyEmptyRow = tbody.rows.length === 1 &&
            !getCellValue(0, 0) && !getCellValue(0, 1);
        if (isOnlyEmptyRow) clearGrid();

        parsedRows.forEach(function (cols, ri) {
            const targetRowIdx = isOnlyEmptyRow ? ri : originRow + ri;

            // Grow the grid if needed
            while (document.getElementById('addGridBody').rows.length <= targetRowIdx) {
                addGridRow();
            }

            if (maxCols >= 2) {
                // ── Two-column paste: Code goes to col 0, Name to col 1 ──
                setCellValue(targetRowIdx, 0, cols[0] || '');
                setCellValue(targetRowIdx, 1, cols[1] || '');
            } else {
                // ── Single-column paste: fill only the focused column ──
                const val = originCol === 0
                    ? (cols[0] || '')
                    : cols[0] || '';
                setCellValue(targetRowIdx, originCol, val);
            }

            flashRow(targetRowIdx);
        });

        renumberGrid();
        updateGridCount();
        hideGridError();

        // Leave cursor just after the last pasted row, same column
        const lastRow = isOnlyEmptyRow
            ? parsedRows.length - 1
            : originRow + parsedRows.length - 1;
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

    /* ════════════════════════════════
       SAVE GRID
    ════════════════════════════════ */
    function saveGrid() {
        hideGridError();

        const tbody = document.getElementById('addGridBody');
        const payload = [];
        let hasError = false;
        const duplicatePairMap = new Map();

        for (let i = 0; i < tbody.rows.length; i++) {
            const code = getCellValue(i, 0);
            const name = getCellValue(i, 1);

            if (!code && !name) continue;

            let rowValid = true;
            if (!code) {
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!name) {
                tbody.rows[i].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!rowValid) { hasError = true; continue; }

            const pairKey = normalizeCode(code) + '|' + normalizeName(name);
            if (duplicatePairMap.has(pairKey)) {
                hasError = true;
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                tbody.rows[i].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');

                const originalIdx = duplicatePairMap.get(pairKey);
                tbody.rows[originalIdx].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                tbody.rows[originalIdx].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                continue;
            }

            duplicatePairMap.set(pairKey, i);

            payload.push({
                rowNo: i + 1,
                center_code: code,
                center_description: name,
                center_status: 1
            });
        }

        if (hasError) {
            showGridError('Some rows are invalid or have duplicate Code + Name pairs (highlighted in red).');
            return;
        }
        if (!payload.length) {
            showGridError('Please enter at least one row before saving.');
            return;
        }

        const $addModal = $('#profitCenterModal');
        $addModal.removeClass('fade');
        $addModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Profit Centers',
                message:     'Are you sure you want to save ' + payload.length + ' row' + (payload.length !== 1 ? 's' : '') + '?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnSaveGrid');
                    $btn.prop('disabled', true)
                        .html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                    $.ajax({
                        url: '../../index.php?controller=ProfitCenter&action=bulkInsert',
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
                        if (saved > 0) { loadCenterDataTable(); }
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

    /* ════════════════════════════════
       EDIT MODAL
    ════════════════════════════════ */
    let editModalInstance = null;

    $(document).on('click', '.edit-center-btn', function () {
        const tr = $(this).closest('tr');
        const centerData = profitTable.row(tr).data();
        if (!centerData) { showToast('error', 'Unable to load selected row.'); return; }

        $('#editForm')[0].reset();

        const modalEl = document.getElementById('editModal');
        const $editModal = $(modalEl);
        if (editModalInstance) { editModalInstance.dispose(); editModalInstance = null; }
        modalEl.removeAttribute('aria-hidden');
        modalEl.removeAttribute('inert');

        $('#editId').val(centerData.center_id);
        $('#editCode').val(centerData.center_code);
        $('#editName').val(centerData.center_description);

        $('#editStatus').val(String(centerData.center_status ?? ''));

        $editModal.off('shown.bs.modal.syncSelect').one('shown.bs.modal.syncSelect', function () {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#editStatus'), centerData.center_status);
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
        const centerCode = $('#editCode').val().trim();
        const centerName = $('#editName').val().trim();
        const centerStatus = $('#editStatus').val().trim();

        if (!id || !centerCode || !centerName || centerStatus === '') {
            showToast('error', 'All fields are required.');
            return;
        }

        const formData = {
            id: id,
            center_code: centerCode,
            center_description: centerName,
            center_status: centerStatus
        };

        const $editModal = $('#editModal');
        $editModal.removeClass('fade');
        $editModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Profit Center',
                message:     'Are you sure you want to save the changes to this profit center?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnEditSave');
                    $btn.prop('disabled', true)
                        .html('<span class="spinner-border spinner-border-sm me-1"></span>Saving…');

                    $.ajax({
                        url: '../../index.php?controller=ProfitCenter&action=update',
                        type: 'POST',
                        data: formData,
                        dataType: 'json',
                        success: function (response) {
                            if (response.status === 'success') {
                                loadCenterDataTable();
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
                            $btn.prop('disabled', false)
                                .html('<i class="bx bx-save me-1"></i>Update');
                        }
                    });
                }
            });
        });
        if (editModalInstance) { editModalInstance.hide(); } else { $editModal.modal('hide'); }
    });

    /* ════════════════════════════════
       EXPORT CSV
    ════════════════════════════════ */
    $('#btnExport').on('click', function () {
        const rows = [['Profit Center Code', 'Profit Center Name'].join(',')];
        profitTable.rows({ search: 'applied' }).data().each(function (row) {
            rows.push([csvEsc(row.center_code), csvEsc(row.center_description)].join(','));
        });
        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'profit_centers.csv';
        a.click();
        URL.revokeObjectURL(url);
        showToast('success', 'CSV exported.');
    });

    /* ════════════════════════════════
       HELPERS
    ════════════════════════════════ */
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
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function csvEsc(val) {
        val = String(val ?? '');
        return (val.includes(',') || val.includes('"') || val.includes('\n'))
            ? '"' + val.replace(/"/g, '""') + '"'
            : val;
    }

    function normalizeCode(value) {
        return String(value ?? '');
    }

    function normalizeName(value) {
        return String(value ?? '');
    }
});