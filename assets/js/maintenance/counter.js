$(document).ready(function () {
    let counterTable;
    const rowCache = new Map();
    let companyCodeOptions = [];
    let editModalInstance = null;
    let lastDeletedRowsSnapshot = null;

    function loadCounterDataTable() {
        rowCache.clear();

        if ($.fn.DataTable.isDataTable('#counterTable')) {
            $('#counterTable').DataTable().destroy();
        }

        counterTable = $('#counterTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            createdRow: function (row, data) {
                if (String(data.counter_status) === '0') {
                    $(row).addClass('row-inactive');
                }
            },
            ajax: {
                url: '../../index.php?controller=Counter&action=getAll',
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
                    data: 'counter_code',
                    className: 'text-start',
                    render: function (val) {
                        return escHtml(val);
                    }
                },
                {
                    data: 'counter_name',
                    render: function (val) {
                        return `<span class="fw-medium">${escHtml(val)}</span>`;
                    }
                },
                {
                    data: null,
                    render: function (row) {
                        const code = row.company_code ? escHtml(row.company_code) : '-';
                        const name = row.company_name ? escHtml(row.company_name) : '';
                        return name ? `${code} - ${name}` : code;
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
                                    class="btn btn-sm btn-icon btn-outline-primary edit-counter-btn"
                                    title="Edit"
                                    data-row="${escHtml(JSON.stringify(row))}">
                                    <i class="bx bx-edit-alt"></i>
                                </button>`;
                    }
                }
            ]
        });
    }

    loadCounterDataTable();
    initGridActionButtons();

    $('#statusFilter').on('change', function () {
        if (counterTable) {
            counterTable.ajax.reload(null, true);
        }
    });

    $('#counterModal').on('show.bs.modal', function () {
        hideGridError();
        resetDeleteUndoState();
        loadCompanyCodeOptions().then(function () {
            clearGrid();
            addGridRow();
            updateGridCount();
        }).fail(function () {
            showGridError('Failed to load company code options.');
        });
    });

    $('#counterModal').on('shown.bs.modal', function () {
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

        if (!document.getElementById('btnDeleteNotFound')) {
            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'btnDeleteNotFound';
            deleteBtn.className = 'btn btn-sm btn-outline-warning';
            deleteBtn.innerHTML = '<i class="bx bx-filter-alt me-1"></i>Delete All Not Found';
            clearBtn.insertAdjacentElement('afterend', deleteBtn);
            deleteBtn.addEventListener('click', deleteNotFoundRows);
        }

        if (!document.getElementById('btnUndoDeleteNotFound')) {
            const undoBtn = document.createElement('button');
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
        const undoBtn = document.getElementById('btnUndoDeleteNotFound');
        if (undoBtn) undoBtn.disabled = true;
    }

    function captureGridSnapshot() {
        const rows = document.getElementById('addGridBody').rows;
        const snapshot = [];
        for (let i = 0; i < rows.length; i++) {
            const select = getCompanySelect(i);
            snapshot.push({
                counter_code: getCellValue(i, 0),
                counter_name: getCellValue(i, 1),
                company_code_id: getCellValue(i, 2),
                invalid_company_value: select ? (select.dataset.invalidCompanyValue || '') : ''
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
                addGridRow(row.counter_code || '', row.counter_name || '', row.company_code_id || '');
            });
            snapshot.forEach(function (row, idx) {
                const select = getCompanySelect(idx);
                if (select && row.invalid_company_value) {
                    select.dataset.invalidCompanyValue = row.invalid_company_value;
                    select.classList.add('is-invalid');
                }
            });
        }
        renumberGrid();
        updateGridCount();
        hideGridError();
        focusCell(0, 0);
    }

    function isNotFoundRow(rowIdx) {
        const row = document.getElementById('addGridBody').rows[rowIdx];
        if (!row) return false;
        const select = row.cells[3] ? row.cells[3].querySelector('.gp-cell-select') : null;
        return !!(select && select.dataset.invalidCompanyValue);
    }

    function deleteNotFoundRows() {
        const tbody = document.getElementById('addGridBody');
        const rows = tbody.rows;
        if (!rows.length) return;

        const removeIndexes = [];
        for (let i = 0; i < rows.length; i++) {
            if (isNotFoundRow(i)) {
                removeIndexes.push(i);
            }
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

        const undoBtn = document.getElementById('btnUndoDeleteNotFound');
        if (undoBtn) undoBtn.disabled = false;
        showToast('success', `${removeIndexes.length} "Not found" row${removeIndexes.length !== 1 ? 's' : ''} deleted.`);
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

    function addGridRow(code, name, companyCodeId) {
        const tbody = document.getElementById('addGridBody');
        const rowIdx = tbody.rows.length;

        const tr = document.createElement('tr');
        tr.dataset.row = rowIdx;

        const tdNum = document.createElement('td');
        tdNum.className = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        tr.appendChild(makeCell(rowIdx, 0, code || '', 'e.g. CTR001'));
        tr.appendChild(makeCell(rowIdx, 1, name || '', 'e.g. Front Counter'));
        tr.appendChild(makeCompanySelectCell(rowIdx, companyCodeId || ''));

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

    function makeCell(rowIdx, colIdx, value, placeholder) {
        const td = document.createElement('td');
        td.className = 'gp-cell';

        const div = document.createElement('div');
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
            const r = +this.dataset.row;
            const c = +this.dataset.col;
            const colCount = 3;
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

    function makeCompanySelectCell(rowIdx, selectedValue) {
        const td = document.createElement('td');
        td.className = 'gp-cell';

        const select = document.createElement('select');
        select.className = 'form-select form-select-sm gp-cell-select';
        select.dataset.row = rowIdx;
        select.dataset.col = 2;

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '-- Select --';
        select.appendChild(placeholder);

        companyCodeOptions.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item.code_id);
            opt.textContent = item.company_name
                ? `${item.company_code} - ${item.company_name}`
                : item.company_code;
            select.appendChild(opt);
        });

        if (selectedValue !== undefined && selectedValue !== null) {
            select.value = String(selectedValue);
        }

        select.addEventListener('change', function () {
            this.classList.remove('is-invalid');
            delete this.dataset.invalidCompanyValue;
        });

        td.appendChild(select);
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
        const undoBtn = document.getElementById('btnUndoDeleteNotFound');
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
            rows[i].querySelectorAll('.gp-cell-inner, .gp-cell-select').forEach(function (el) {
                el.dataset.row = i;
            });
        }
    }

    function focusCell(rowIdx, colIdx) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return;
        const cell = row.cells[colIdx + 1];
        if (!cell) return;

        const div = cell.querySelector('.gp-cell-inner');
        if (div) {
            div.focus();
            try {
                const range = document.createRange();
                range.selectNodeContents(div);
                range.collapse(false);
                const sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            } catch (e) {}
            return;
        }

        const select = cell.querySelector('.gp-cell-select');
        if (select) select.focus();
    }

    function updateGridCount() {
        const count = document.getElementById('addGridBody').rows.length;
        document.getElementById('gridRowCount').textContent = count + ' row' + (count !== 1 ? 's' : '');
    }

    document.addEventListener('paste', function (e) {
        const modalOpen = document.getElementById('counterModal').classList.contains('show');
        if (!modalOpen) return;

        const focused = document.activeElement;
        const isInGrid = focused && (focused.classList.contains('gp-cell-inner') || focused.classList.contains('gp-cell-select'));
        if (!isInGrid) return;

        e.preventDefault();

        const raw = (e.clipboardData || window.clipboardData).getData('text');
        if (!raw || !raw.trim()) return;

        const parsedRows = raw.trim()
            .split(/\r?\n/)
            .map(r => r.split('\t').map(c => c.trim()))
            .filter(r => r.some(c => c !== ''));
        if (!parsedRows.length) return;

        const tbody = document.getElementById('addGridBody');
        const originRow = +(focused.dataset.row || 0);
        const originCol = +(focused.dataset.col || 0);
        const maxCols = Math.max(...parsedRows.map(r => r.length));

        const isOnlyEmptyRow = tbody.rows.length === 1 &&
            !getCellValue(0, 0) && !getCellValue(0, 1) && !getCellValue(0, 2);
        if (isOnlyEmptyRow) clearGrid();

        const invalidCompanyRows = [];

        parsedRows.forEach(function (cols, ri) {
            const targetRowIdx = isOnlyEmptyRow ? ri : originRow + ri;
            while (document.getElementById('addGridBody').rows.length <= targetRowIdx) {
                addGridRow();
            }

            if (maxCols >= 2) {
                setCellValue(targetRowIdx, 0, cols[0] || '');
                setCellValue(targetRowIdx, 1, cols[1] || '');
                if (maxCols >= 3) {
                    const pastedCompany = cols[2] || '';
                    const resolvedCompanyId = resolveCompanyCodeId(pastedCompany);
                    setCellValue(targetRowIdx, 2, resolvedCompanyId);

                    const select = getCompanySelect(targetRowIdx);
                    if (select) {
                        if (pastedCompany && !resolvedCompanyId) {
                            select.classList.add('is-invalid');
                            select.dataset.invalidCompanyValue = pastedCompany;
                            invalidCompanyRows.push(targetRowIdx + 1);
                        } else {
                            delete select.dataset.invalidCompanyValue;
                        }
                    }
                }
            } else {
                setCellValue(targetRowIdx, originCol, cols[0] || '');
            }
            flashRow(targetRowIdx);
        });

        renumberGrid();
        updateGridCount();
        hideGridError();

        if (invalidCompanyRows.length > 0) {
            showGridError('Company code not found in database. Please check red highlights.');
        }

        const lastRow = isOnlyEmptyRow ? parsedRows.length - 1 : originRow + parsedRows.length - 1;
        focusCell(lastRow, originCol);
    });

    function getCellValue(rowIdx, colIdx) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return '';
        const cell = row.cells[colIdx + 1];
        if (!cell) return '';

        if (colIdx === 2) {
            const select = cell.querySelector('.gp-cell-select');
            return select ? String(select.value).trim() : '';
        }
        const div = cell.querySelector('.gp-cell-inner');
        return div ? div.textContent.trim() : '';
    }

    function setCellValue(rowIdx, colIdx, value) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return;
        const cell = row.cells[colIdx + 1];
        if (!cell) return;

        if (colIdx === 2) {
            const select = cell.querySelector('.gp-cell-select');
            if (select) {
                select.value = String(value ?? '');
                select.classList.remove('is-invalid');
                if (String(value ?? '') !== '') {
                    delete select.dataset.invalidCompanyValue;
                }
            }
            return;
        }
        const div = cell.querySelector('.gp-cell-inner');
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

    function summarizeSimilarCounterNames(data) {
        if (!data) return '';
        if (Array.isArray(data.matches)) {
            return data.matches.map(function (m) { return m.name; }).join(', ');
        }
        if (Array.isArray(data.rows)) {
            return data.rows.map(function (r) {
                var parts = (r.matches || []).map(function (m) { return m.name; });
                return 'Row ' + (r.rowNo || '') + ': ' + parts.join(', ');
            }).join('\n');
        }
        return '';
    }

    function postCounterBulkInsert(payload, extraFields, $btn) {
        var data = { rows: JSON.stringify(payload) };
        if (extraFields) {
            Object.keys(extraFields).forEach(function (k) { data[k] = extraFields[k]; });
        }
        $.ajax({
            url: '../../index.php?controller=Counter&action=bulkInsert',
            type: 'POST',
            data: data,
            dataType: 'json'
        }).done(function (resp) {
            if (resp && resp.status === 'confirm' && resp.data && resp.data.type === 'similar_counter_name') {
                var detail = summarizeSimilarCounterNames(resp.data);
                showConfirm({
                    title:       'Similar counter name',
                    message:     (resp.message || '') + (detail ? '\n\nMatches: ' + detail : ''),
                    confirmText: 'Save anyway',
                    onConfirm: function () {
                        postCounterBulkInsert(payload, { confirm_similar: 1 }, $btn);
                    }
                });
                return;
            }
            if (!resp || resp.status !== 'success' || !resp.data) {
                showToast('error', (resp && resp.message) ? resp.message : 'Bulk save failed.');
                return;
            }
            const saved    = Number(resp.data.saved || 0);
            const failures = Array.isArray(resp.data.failed) ? resp.data.failed : [];
            if (saved > 0) { loadCounterDataTable(); }
            if (failures.length === 0) {
                showToast('success', `${saved} row${saved !== 1 ? 's' : ''} saved successfully.`);
            } else {
                showToast('error', `Saved ${saved}, ${failures.length} failed: ${failures[0].message || 'duplicate or invalid.'}`);
            }
        }).fail(function (xhr) {
            showToast('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Bulk save request failed.');
        }).always(function () {
            if ($btn && $btn.length) {
                $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i><span id="saveGridText">Save</span>');
            }
        });
    }

    function saveGrid() {
        hideGridError();

        const tbody = document.getElementById('addGridBody');
        const payload = [];
        let hasError = false;
        let hasInvalidPastedCompany = false;
        const invalidPastedRows = [];
        const duplicatePairMap = new Map();

        for (let i = 0; i < tbody.rows.length; i++) {
            const code = getCellValue(i, 0);
            const name = getCellValue(i, 1);
            const companyCodeId = getCellValue(i, 2);

            if (!code && !name && !companyCodeId) continue;

            let rowValid = true;
            if (!code) {
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!name) {
                tbody.rows[i].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!companyCodeId) {
                const select = tbody.rows[i].cells[3].querySelector('.gp-cell-select');
                if (select) {
                    select.classList.add('is-invalid');
                    if (select.dataset.invalidCompanyValue) {
                        hasInvalidPastedCompany = true;
                        invalidPastedRows.push(i + 1);
                    }
                }
                rowValid = false;
            }
            if (!rowValid) { hasError = true; continue; }

            const pairKey = normalizeCode(code) + '|' + normalizeName(name) + '|' + String(companyCodeId);
            if (duplicatePairMap.has(pairKey)) {
                hasError = true;
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                tbody.rows[i].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                const currentSelect = tbody.rows[i].cells[3].querySelector('.gp-cell-select');
                if (currentSelect) currentSelect.classList.add('is-invalid');

                const originalIdx = duplicatePairMap.get(pairKey);
                tbody.rows[originalIdx].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                tbody.rows[originalIdx].cells[2].querySelector('.gp-cell-inner').classList.add('is-invalid');
                const originalSelect = tbody.rows[originalIdx].cells[3].querySelector('.gp-cell-select');
                if (originalSelect) originalSelect.classList.add('is-invalid');
                continue;
            }

            duplicatePairMap.set(pairKey, i);
            payload.push({
                rowNo: i + 1,
                counter_code: code,
                counter_name: name,
                company_code_id: Number(companyCodeId),
                counter_status: 1
            });
        }

        if (hasError) {
            if (hasInvalidPastedCompany) {
                showGridError('Company code not found in database. Please check red highlights.');
                return;
            }
            showGridError('Some rows are invalid or duplicated (highlighted in red).');
            return;
        }
        if (!payload.length) {
            showGridError('Please enter at least one row before saving.');
            return;
        }

        const $addModal = $('#counterModal');
        $addModal.removeClass('fade');
        $addModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Counters',
                message:     'Are you sure you want to save ' + payload.length + ' row' + (payload.length !== 1 ? 's' : '') + '?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnSaveGrid');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
                    postCounterBulkInsert(payload, null, $btn);
                }
            });
        });
        $addModal.modal('hide');
    }

    $(document).on('click', '.edit-counter-btn', function () {
        const tr = $(this).closest('tr');
        const counterData = counterTable.row(tr).data();
        if (!counterData) { showToast('error', 'Unable to load selected row.'); return; }

        $('#editForm')[0].reset();

        const modalEl = document.getElementById('editModal');
        const $editModal = $(modalEl);
        if (editModalInstance) { editModalInstance.dispose(); editModalInstance = null; }
        modalEl.removeAttribute('aria-hidden');
        modalEl.removeAttribute('inert');

        $('#editId').val(counterData.counter_id);
        $('#editCode').val(counterData.counter_code);
        $('#editName').val(counterData.counter_name);

        $('#editStatus').val(String(counterData.counter_status ?? ''));

        loadEditCompanyCodes(counterData.company_code_id).then(function () {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#editCompanyCode'), counterData.company_code_id);
                window.syncSelectValue($('#editStatus'), counterData.counter_status);
            }
        });

        $editModal.off('shown.bs.modal.syncSelect').one('shown.bs.modal.syncSelect', function () {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#editCompanyCode'), counterData.company_code_id);
                window.syncSelectValue($('#editStatus'), counterData.counter_status);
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
        const counterCode = $('#editCode').val().trim();
        const counterName = $('#editName').val().trim();
        const companyCodeId = $('#editCompanyCode').val().trim();
        const counterStatus = $('#editStatus').val().trim();

        if (!id || !counterCode || !counterName || !companyCodeId || counterStatus === '') {
            showToast('error', 'All fields are required.');
            return;
        }

        const formData = {
            id: id,
            counter_code: counterCode,
            counter_name: counterName,
            company_code_id: companyCodeId,
            counter_status: counterStatus
        };

        const $editModal = $('#editModal');
        $editModal.removeClass('fade');
        $editModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Counter',
                message:     'Are you sure you want to save the changes to this counter?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnEditSave');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving…');

                    function postCounterUpdate(extra) {
                        const fd = $.extend({}, formData, extra || {});
                        $.ajax({
                            url: '../../index.php?controller=Counter&action=update',
                            type: 'POST',
                            data: fd,
                            dataType: 'json',
                            success: function (response) {
                                if (response.status === 'confirm' && response.data && response.data.type === 'similar_counter_name') {
                                    const detail = summarizeSimilarCounterNames(response.data);
                                    showConfirm({
                                        title:       'Similar counter name',
                                        message:     (response.message || '') + (detail ? '\n\nMatches: ' + detail : ''),
                                        confirmText: 'Save anyway',
                                        onConfirm: function () {
                                            postCounterUpdate({ confirm_similar: 1 });
                                        }
                                    });
                                    return;
                                }
                                if (response.status === 'success') {
                                    loadCounterDataTable();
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
                    postCounterUpdate(null);
                }
            });
        });
        if (editModalInstance) { editModalInstance.hide(); } else { $editModal.modal('hide'); }
    });

    $('#btnExport').on('click', function () {
        const rows = [['Counter Code', 'Counter Name', 'Company Code'].join(',')];
        counterTable.rows({ search: 'applied' }).data().each(function (row) {
            const company = row.company_name ? `${row.company_code} - ${row.company_name}` : (row.company_code || '');
            rows.push([csvEsc(row.counter_code), csvEsc(row.counter_name), csvEsc(company)].join(','));
        });
        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'counter.csv';
        a.click();
        URL.revokeObjectURL(url);
        showToast('success', 'CSV exported.');
    });

    function loadCompanyCodeOptions() {
        return $.ajax({
            url: '../../index.php?controller=Counter&action=getCompanyCodes',
            type: 'POST',
            dataType: 'json'
        }).then(function (resp) {
            if (!resp || resp.status !== 'success' || !Array.isArray(resp.data)) {
                return $.Deferred().reject('Invalid response');
            }
            companyCodeOptions = resp.data;
            return companyCodeOptions;
        });
    }

    function loadEditCompanyCodes(selectedId) {
        const $select = $('#editCompanyCode');
        $select.html('<option value="">— Select Company Code —</option>');

        return loadCompanyCodeOptions().then(function (rows) {
            rows.forEach(function (item) {
                const label = item.company_name
                    ? `${item.company_code} - ${item.company_name}`
                    : item.company_code;
                $select.append(`<option value="${escHtml(String(item.code_id))}">${escHtml(label)}</option>`);
            });
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($select, selectedId);
            } else if (selectedId !== undefined && selectedId !== null) {
                $select.val(String(selectedId));
            }
            return rows;
        }).fail(function () {
            showToast('error', 'Failed to load company codes.');
        });
    }

    function resolveCompanyCodeId(value) {
        const raw = String(value ?? '').trim();
        if (!raw) return '';

        const byCode = companyCodeOptions.find(function (item) {
            return String(item.company_code || '').toUpperCase() === raw.toUpperCase();
        });
        if (byCode) return String(byCode.code_id);

        // Fallback: allow direct code_id paste only if no company_code match was found.
        const byId = companyCodeOptions.find(function (item) { return String(item.code_id) === raw; });
        return byId ? String(byId.code_id) : '';
    }

    function getCompanySelect(rowIdx) {
        const tbody = document.getElementById('addGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return null;
        return row.cells[3] ? row.cells[3].querySelector('.gp-cell-select') : null;
    }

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

    function normalizeCode(value) {
        return String(value ?? '');
    }

    function normalizeName(value) {
        return String(value ?? '');
    }
});