$(document).ready(function () {

    let costCenterTable;
    let storeTable;
    let deptStoreOptions   = [];  // [{val:'dept_1'|'store_1', label:'...', group:'Department'|'Store'}]
    let companyCodeOptions = [];  // [{id, company_code, company_name}]
    let editCcModalInstance = null;
    let lastDeletedCcRowsSnapshot = null;
    let lastDeletedStoreRowsSnapshot = null;

    /* ════════════════════════════════
       COST CENTER TABLE
    ════════════════════════════════ */

    function loadCostCenterTable() {
        if ($.fn.DataTable.isDataTable('#costCenterTable')) {
            $('#costCenterTable').DataTable().destroy();
        }
        costCenterTable = $('#costCenterTable').DataTable({
            ordering:   false,
            processing: true,
            serverSide: true,
            stateSave:  true,
            createdRow: function (row, data) {
                if (String(data.cc_status) === '0') $(row).addClass('row-inactive');
            },
            ajax: {
                url:  '../../index.php?controller=CostCenter&action=getAll',
                type: 'POST',
                data: function (d) { d.status_filter = $('#ccStatusFilter').val() || 'all'; },
                error: function (xhr) {
                    console.error('AJAX Error:', xhr.responseText);
                    showToast('error', 'Failed to load cost centers.');
                }
            },
            columns: [
                { data: 'cost_center', className: 'text-start' },
                {
                    data: null, className: 'text-start',
                    render: function (data, type, row) {
                        if (row.department) return escHtml(row.department);
                        if (row.store_name)  return escHtml(row.store_name);
                        return '<em class="text-muted">—</em>';
                    }
                },
                {
                    data: null,
                    render: function (data, type, row) {
                        return row.type_label
                            ? `<span class="badge bg-label-${row.type == 1 ? 'primary' : 'info'}">${escHtml(row.type_label)}</span>`
                            : '—';
                    }
                },
                {
                    data: null,
                    render: function (data, type, row) {
                        const code = row.company_code ? escHtml(row.company_code) : '—';
                        const name = row.company_name ? ` <small class="text-muted">- ${escHtml(row.company_name)}</small>` : '';
                        return code + name;
                    }
                },
                {
                    data: null, orderable: false, searchable: false, className: 'text-center',
                    render: function (data, type, row) {
                        if (type !== 'display') return '';
                        return `<button type="button"
                                    class="btn btn-sm btn-icon btn-outline-primary edit-costcenter-btn"
                                    title="Edit"
                                    data-row="${escHtml(JSON.stringify(row))}">
                                    <i class="bx bx-edit-alt"></i>
                                </button>`;
                    }
                }
            ]
        });
    }

    if ($('#costCenterTable').length) {
        loadCostCenterTable();

        $('#ccStatusFilter').on('change', function () {
            if (costCenterTable) costCenterTable.ajax.reload(null, true);
        });

        $('#btnExport').on('click', function () {
        const rows = [['Cost Center', 'Department/Store', 'Type', 'Company'].join(',')];
        costCenterTable.rows({ search: 'applied' }).data().each(function (row) {
            const owner   = row.department || row.store_name || '';
            const company = row.company_name
                ? `${row.company_code || ''} - ${row.company_name}`
                : (row.company_code || '');
            rows.push([
                csvEsc(row.cost_center),
                csvEsc(owner),
                csvEsc(row.type_label || ''),
                csvEsc(company)
            ].join(','));
        });
        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href = url; a.download = 'cost_centers.csv'; a.click();
        URL.revokeObjectURL(url);
        showToast('success', 'CSV exported.');
        });
    }
    if (document.getElementById('btnClearAll')) {
        initCcGridActionButtons();
    }

    /* ════════════════════════════════
       STORE TABLE
    ════════════════════════════════ */

    function loadStoreTable() {
        if ($.fn.DataTable.isDataTable('#storeTable')) {
            $('#storeTable').DataTable().destroy();
        }
        storeTable = $('#storeTable').DataTable({
            ordering:   false,
            processing: true,
            serverSide: true,
            stateSave:  true,
            createdRow: function (row, data) {
                if (String(data.store_status) === '0') $(row).addClass('row-inactive');
            },
            ajax: {
                url:  '../../index.php?controller=CostCenter&action=getStores',
                type: 'POST',
                data: function (d) { d.status_filter = $('#storeStatusFilter').val() || 'all'; },
                error: function (xhr) {
                    console.error('AJAX Error:', xhr.responseText);
                    showToast('error', 'Failed to load stores.');
                }
            },
            columns: [
                { data: 'store_name', className: 'text-start' },
                {
                    data: null, orderable: false, searchable: false, className: 'text-center',
                    render: function (data, type, row) {
                        if (type !== 'display') return '';
                        return `<button type="button"
                                    class="btn btn-sm btn-icon btn-outline-primary edit-store-btn"
                                    title="Edit"
                                    data-row="${escHtml(JSON.stringify(row))}">
                                    <i class="bx bx-edit-alt"></i>
                                </button>`;
                    }
                }
            ]
        });
    }

    if ($('#storeTable').length) {
        loadStoreTable();
        initStoreGridActionButtons();

        $('#storeStatusFilter').on('change', function () {
            if (storeTable) storeTable.ajax.reload(null, true);
        });
    }

    /* ════════════════════════════════
       ADD COST CENTER MODAL — Grid
    ════════════════════════════════ */

    $('#addCostCenterModal').on('show.bs.modal', function () {
        hideGridError();
        resetCcDeleteUndoState();
        const pf = window.__ccAddModalPrefill || {};
        window.__ccAddModalPrefill = null;
        loadDropdownOptions().then(function () {
            clearGrid();
            let deptVal = '';
            const deptLabel = (pf.departmentLabel || '').trim();
            if (deptLabel) {
                const needle = deptLabel.toLowerCase();
                deptStoreOptions.forEach(function (o) {
                    if (o.group === 'Department' && String(o.label).trim().toLowerCase() === needle) {
                        deptVal = o.val;
                    }
                });
            }
            const cid = pf.companyCodeId != null && pf.companyCodeId !== '' ? String(pf.companyCodeId) : '';
            addGridRow('', deptVal, cid);
            updateGridCount();
        }).catch(function () {
            showGridError('Failed to load dropdown options. Please close and try again.');
        });
    });

    $('#addCostCenterModal').on('shown.bs.modal', function () {
        focusCell(0, 0);
    });

    $('#btnAddRow').on('click', function () {
        addGridRow();
        updateGridCount();
        focusCell(document.getElementById('addGridBody').rows.length - 1, 0);
    });

    $('#btnClearAll').on('click', function () {
        resetCcDeleteUndoState();
        clearGrid();
        addGridRow();
        updateGridCount();
        focusCell(0, 0);
    });

    $('#btnSaveGrid').on('click', function () {
        saveCcGrid();
    });

    function initCcGridActionButtons() {
        const clearBtn = document.getElementById('btnClearAll');
        if (!clearBtn) return;

        if (!document.getElementById('btnCcDeleteInvalid')) {
            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'btnCcDeleteInvalid';
            deleteBtn.className = 'btn btn-sm btn-outline-warning';
            deleteBtn.innerHTML = '<i class="bx bx-filter-alt me-1"></i>Delete All Not Found';
            clearBtn.insertAdjacentElement('afterend', deleteBtn);
            deleteBtn.addEventListener('click', deleteInvalidCcRows);
        }

        if (!document.getElementById('btnCcUndoDeleteInvalid')) {
            const undoBtn = document.createElement('button');
            undoBtn.type = 'button';
            undoBtn.id = 'btnCcUndoDeleteInvalid';
            undoBtn.className = 'btn btn-sm btn-outline-primary';
            undoBtn.innerHTML = '<i class="bx bx-undo me-1"></i>Undo';
            undoBtn.disabled = true;
            clearBtn.insertAdjacentElement('afterend', undoBtn);
            undoBtn.addEventListener('click', undoDeleteCcRows);
        }
    }

    function resetCcDeleteUndoState() {
        lastDeletedCcRowsSnapshot = null;
        const undoBtn = document.getElementById('btnCcUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = true;
    }

    function captureCcGridSnapshot() {
        const rows = document.getElementById('addGridBody').rows;
        const snapshot = [];
        for (let i = 0; i < rows.length; i++) {
            snapshot.push({
                cost_center: getCcCellValue(i, 0),
                dept_store: getCcSelectValue(i, 1),
                company_code_id: getCcSelectValue(i, 2)
            });
        }
        return snapshot;
    }

    function restoreCcGridSnapshot(snapshot) {
        clearGrid();
        if (!Array.isArray(snapshot) || snapshot.length === 0) {
            addGridRow();
        } else {
            snapshot.forEach(function (row) {
                addGridRow(row.cost_center || '', row.dept_store || '', row.company_code_id || '');
            });
        }
        renumberCcGrid();
        updateGridCount();
        hideGridError();
        focusCell(0, 0);
    }

    function isInvalidCcRow(rowIdx) {
        const row = document.getElementById('addGridBody').rows[rowIdx];
        return !!(row && row.querySelector('.is-invalid'));
    }

    function deleteInvalidCcRows() {
        const tbody = document.getElementById('addGridBody');
        const rows = tbody.rows;
        if (!rows.length) return;

        const removeIndexes = [];
        for (let i = 0; i < rows.length; i++) {
            if (isInvalidCcRow(i)) removeIndexes.push(i);
        }

        if (removeIndexes.length === 0) {
            showToast('warning', 'No "Not found" rows to delete.');
            return;
        }

        lastDeletedCcRowsSnapshot = captureCcGridSnapshot();
        for (let j = removeIndexes.length - 1; j >= 0; j--) {
            rows[removeIndexes[j]].remove();
        }

        if (rows.length === 0) addGridRow();

        renumberCcGrid();
        updateGridCount();
        hideGridError();
        focusCell(0, 0);

        const undoBtn = document.getElementById('btnCcUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = false;
        showToast('success', removeIndexes.length + ' "Not found" row' + (removeIndexes.length !== 1 ? 's' : '') + ' deleted.');
    }

    function undoDeleteCcRows() {
        if (!lastDeletedCcRowsSnapshot) {
            showToast('warning', 'Nothing to undo.');
            return;
        }
        restoreCcGridSnapshot(lastDeletedCcRowsSnapshot);
        resetCcDeleteUndoState();
        showToast('success', 'Deleted rows restored.');
    }

    /* ── Dropdown fetchers ── */
    function loadDropdownOptions() {
        return Promise.all([
            fetchDepartmentOptions(),
            fetchStoreOptions(),
            fetchCompanyCodeOptions()
        ]).then(function (results) {
            deptStoreOptions = [];
            (results[0].data || []).forEach(function (d) {
                deptStoreOptions.push({ val: 'dept_' + d.id, label: d.department, group: 'Department' });
            });
            (results[1].data || []).forEach(function (s) {
                deptStoreOptions.push({ val: 'store_' + s.id, label: s.store, group: 'Store' });
            });
            companyCodeOptions = (results[2].data || []).map(function (c) {
                return { id: c.id, company_code: c.company_code, company_name: c.company_name };
            });
        });
    }

    function fetchDepartmentOptions() {
        return $.ajax({ url: '../../index.php?controller=CostCenter&action=getDepartmentOptions', type: 'POST', dataType: 'json' });
    }
    function fetchStoreOptions() {
        return $.ajax({ url: '../../index.php?controller=CostCenter&action=getStoreOptions', type: 'POST', dataType: 'json' });
    }
    function fetchCompanyCodeOptions() {
        return $.ajax({ url: '../../index.php?controller=CostCenter&action=getCompanyCodeOptions', type: 'POST', dataType: 'json' });
    }

    /* ── Build a CC grid row ── */
    function addGridRow(code, deptStoreVal, companyCodeId) {
        const tbody  = document.getElementById('addGridBody');
        const rowIdx = tbody.rows.length;
        const tr     = document.createElement('tr');
        tr.dataset.row = rowIdx;

        const tdNum = document.createElement('td');
        tdNum.className   = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        tr.appendChild(makeCcCell(rowIdx, 0, code || '', 'e.g. CC001'));
        tr.appendChild(makeDeptStoreCell(rowIdx, deptStoreVal || ''));
        tr.appendChild(makeCompanyCodeCell(rowIdx, companyCodeId || ''));

        const tdDel = document.createElement('td');
        tdDel.className = 'gp-cell-del';
        const btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.className = 'btn-row-del';
        btnDel.title = 'Remove row';
        btnDel.innerHTML = '<i class="bx bx-x"></i>';
        btnDel.onclick = function () { removeCcGridRow(tr); };
        tdDel.appendChild(btnDel);
        tr.appendChild(tdDel);

        tbody.appendChild(tr);
        return tr;
    }

    function makeCcCell(rowIdx, colIdx, value, placeholder) {
        const td  = document.createElement('td');
        td.className = 'gp-cell';

        const div = document.createElement('div');
        div.className       = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row     = rowIdx;
        div.dataset.col     = colIdx;
        div.setAttribute('data-placeholder', placeholder);
        div.textContent     = value;
        div.style.textTransform = 'uppercase';

        div.addEventListener('input', function () {
            const sel    = window.getSelection();
            const offset = sel.focusOffset;
            this.textContent = this.textContent.toUpperCase();
            try {
                const range = document.createRange();
                range.setStart(this.childNodes[0] || this, Math.min(offset, (this.textContent || '').length));
                range.collapse(true);
                sel.removeAllRanges();
                sel.addRange(range);
            } catch (e) {}
            this.classList.remove('is-invalid');
        });

        div.addEventListener('keydown', function (e) {
            const r        = +this.dataset.row;
            const c        = +this.dataset.col;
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
            if (e.key === 'ArrowUp')   { e.preventDefault(); if (r > 0) focusCell(r - 1, c); }
            if (e.key === 'ArrowRight' && isCaretAtEnd(this))   { e.preventDefault(); if (c < colCount - 1) focusCell(r, c + 1); }
            if (e.key === 'ArrowLeft'  && isCaretAtStart(this)) { e.preventDefault(); if (c > 0) focusCell(r, c - 1); }
            if (e.key === 'Escape') { this.blur(); }
        });

        td.appendChild(div);
        return td;
    }

    /* ── Dept/Store select (col 1) ── */
    function makeDeptStoreCell(rowIdx, selectedVal) {
        const td     = document.createElement('td');
        td.className = 'gp-cell';

        const select = document.createElement('select');
        select.className   = 'form-select form-select-sm gp-cell-select';
        select.dataset.row = rowIdx;
        select.dataset.col = 1;

        const ph = document.createElement('option');
        ph.value = ''; ph.textContent = '— Select —';
        select.appendChild(ph);

        const deptGroup  = document.createElement('optgroup');
        deptGroup.label  = 'Departments';
        const storeGroup = document.createElement('optgroup');
        storeGroup.label = 'Stores';

        deptStoreOptions.forEach(function (opt) {
            const o = document.createElement('option');
            o.value = opt.val; o.textContent = opt.label;
            if (opt.group === 'Department') deptGroup.appendChild(o);
            else storeGroup.appendChild(o);
        });
        if (deptGroup.children.length)  select.appendChild(deptGroup);
        if (storeGroup.children.length) select.appendChild(storeGroup);
        if (selectedVal) select.value = selectedVal;

        select.addEventListener('change', function () { this.classList.remove('is-invalid'); });
        td.appendChild(select);
        return td;
    }

    /* ── Company Code select (col 2) ── */
    function makeCompanyCodeCell(rowIdx, selectedVal) {
        const td     = document.createElement('td');
        td.className = 'gp-cell';

        const select = document.createElement('select');
        select.className   = 'form-select form-select-sm gp-cell-select';
        select.dataset.row = rowIdx;
        select.dataset.col = 2;

        const ph = document.createElement('option');
        ph.value = ''; ph.textContent = '— Select —';
        select.appendChild(ph);

        companyCodeOptions.forEach(function (c) {
            const opt = document.createElement('option');
            opt.value       = String(c.id);
            opt.textContent = c.company_name ? `${c.company_code} - ${c.company_name}` : c.company_code;
            select.appendChild(opt);
        });
        if (selectedVal) select.value = String(selectedVal);

        select.addEventListener('change', function () { this.classList.remove('is-invalid'); });
        td.appendChild(select);
        return td;
    }

    function removeCcGridRow(tr) {
        lastDeletedCcRowsSnapshot = captureCcGridSnapshot();
        tr.remove();
        renumberCcGrid();
        updateGridCount();
        if (document.getElementById('addGridBody').rows.length === 0) {
            addGridRow(); updateGridCount(); focusCell(0, 0);
        }
        const undoBtn = document.getElementById('btnCcUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = false;
    }

    function clearGrid() { document.getElementById('addGridBody').innerHTML = ''; }

    function renumberCcGrid() {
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
        const row   = tbody.rows[rowIdx];
        if (!row) return;
        const cell  = row.cells[colIdx + 1];
        if (!cell) return;
        const div = cell.querySelector('.gp-cell-inner');
        const sel = cell.querySelector('.gp-cell-select');
        if (div) {
            div.focus();
            try {
                const range = document.createRange();
                range.selectNodeContents(div);
                range.collapse(false);
                const s = window.getSelection();
                s.removeAllRanges(); s.addRange(range);
            } catch (e) {}
        } else if (sel) {
            sel.focus();
        }
    }

    function updateGridCount() {
        const count = document.getElementById('addGridBody').rows.length;
        document.getElementById('gridRowCount').textContent = count + ' row' + (count !== 1 ? 's' : '');
    }

    function getCcCellValue(rowIdx, colIdx) {
        const tbody = document.getElementById('addGridBody');
        const row   = tbody.rows[rowIdx];
        if (!row) return '';
        const div = row.cells[colIdx + 1] && row.cells[colIdx + 1].querySelector('.gp-cell-inner');
        return div ? div.textContent.trim() : '';
    }

    function getCcSelectValue(rowIdx, colIdx) {
        const tbody = document.getElementById('addGridBody');
        const row   = tbody.rows[rowIdx];
        if (!row) return '';
        const sel = row.cells[colIdx + 1] && row.cells[colIdx + 1].querySelector('.gp-cell-select');
        return sel ? sel.value : '';
    }

    function setCcCellValue(rowIdx, colIdx, value) {
        const tbody = document.getElementById('addGridBody');
        const row   = tbody.rows[rowIdx];
        if (!row) return;
        const div = row.cells[colIdx + 1] && row.cells[colIdx + 1].querySelector('.gp-cell-inner');
        if (div) { div.textContent = value; div.classList.remove('is-invalid'); }
    }

    function flashCcRow(rowIdx) {
        const row = document.getElementById('addGridBody').rows[rowIdx];
        if (!row) return;
        row.classList.remove('gp-row-flash');
        void row.offsetWidth;
        row.classList.add('gp-row-flash');
    }

    /* ════════════════════════════════
       SAVE COST CENTER GRID
    ════════════════════════════════ */
    function saveCcGrid() {
        hideGridError();

        const tbody   = document.getElementById('addGridBody');
        const payload = [];
        let hasError  = false;

        for (let i = 0; i < tbody.rows.length; i++) {
            const code      = getCcCellValue(i, 0);
            const deptStore = getCcSelectValue(i, 1);
            const companyId = getCcSelectValue(i, 2);

            if (!code && !deptStore && !companyId) continue;

            let rowValid = true;
            if (!code) {
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                rowValid = false;
            }
            if (!deptStore) {
                tbody.rows[i].cells[2].querySelector('.gp-cell-select').classList.add('is-invalid');
                rowValid = false;
            }
            if (!companyId) {
                tbody.rows[i].cells[3].querySelector('.gp-cell-select').classList.add('is-invalid');
                rowValid = false;
            }
            if (!rowValid) { hasError = true; continue; }

            let departmentId = null, storeId = null, type = 1;
            if (deptStore.startsWith('dept_')) {
                departmentId = parseInt(deptStore.substring(5), 10);
                type = 1;
            } else if (deptStore.startsWith('store_')) {
                storeId = parseInt(deptStore.substring(6), 10);
                type = 0;
            }

            payload.push({
                cost_center:     code,
                department_id:   departmentId,
                store_id:        storeId,
                type:            type,
                company_code_id: parseInt(companyId, 10)
            });
        }

        if (hasError) { showGridError('Some rows are missing required fields (highlighted in red).'); return; }
        if (!payload.length) { showGridError('Please enter at least one row before saving.'); return; }

        const $addModal = $('#addCostCenterModal');
        $addModal.removeClass('fade');
        $addModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Cost Centers',
                message:     'Are you sure you want to save ' + payload.length + ' row' + (payload.length !== 1 ? 's' : '') + '?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnSaveGrid');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                    $.ajax({
                        url:         '../../index.php?controller=CostCenter&action=bulkInsert',
                        type:        'POST',
                        contentType: 'application/json',
                        data:        JSON.stringify({ items: payload }),
                        dataType:    'json'
                    }).done(function (resp) {
                        if (resp && resp.status === 'success') {
                            if ($('#costCenterTable').length) {
                                loadCostCenterTable();
                            }
                            document.dispatchEvent(new CustomEvent('ap_payroll:cost_centers_saved'));
                            showToast('success', resp.message);
                        } else {
                            showToast('error', (resp && resp.message) ? resp.message : 'Save failed.');
                        }
                    }).fail(function (xhr) {
                        showToast('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Request failed.');
                    }).always(function () {
                        $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i><span id="saveGridText">Save</span>');
                    });
                }
            });
        });
        $addModal.modal('hide');
    }

    /* ════════════════════════════════
       EDIT COST CENTER MODAL
    ════════════════════════════════ */

    $(document).on('click', '.edit-costcenter-btn', function () {
        const row = JSON.parse($(this).attr('data-row') || 'null');
        if (!row) { showToast('error', 'Unable to load selected row.'); return; }

        $('#editCostCenterForm')[0].reset();

        const modalEl = document.getElementById('editCostCenterModal');
        if (editCcModalInstance) { editCcModalInstance.dispose(); editCcModalInstance = null; }
        modalEl.removeAttribute('aria-hidden');
        modalEl.removeAttribute('inert');

        $('#editCcId').val(row.cc_id);
        $('#editCcCode').val(row.cost_center);
        $('#editCcStatus').val(String(row.cc_status));

        let currentDeptStore = '';
        if (row.type == 1 && row.department_id) currentDeptStore = 'dept_'  + row.department_id;
        else if (row.type == 0 && row.store_id) currentDeptStore = 'store_' + row.store_id;

        loadDropdownOptions().then(function () {
            populateEditDeptStore(currentDeptStore);
            populateEditCompanyCode(row.company_code_id);
        });
        editCcModalInstance = new bootstrap.Modal(modalEl, { backdrop: true, keyboard: true });
        editCcModalInstance.show();
    });

    function populateEditDeptStore(selectedVal) {
        const $sel      = $('#editDeptStore').empty().append('<option value="">— Select —</option>');
        const hasDepts  = deptStoreOptions.filter(function (o) { return o.group === 'Department'; });
        const hasStores = deptStoreOptions.filter(function (o) { return o.group === 'Store'; });

        if (hasDepts.length) {
            let grp = '<optgroup label="Departments">';
            hasDepts.forEach(function (o) { grp += `<option value="${o.val}">${escHtml(o.label)}</option>`; });
            $sel.append(grp + '</optgroup>');
        }
        if (hasStores.length) {
            let grp = '<optgroup label="Stores">';
            hasStores.forEach(function (o) { grp += `<option value="${o.val}">${escHtml(o.label)}</option>`; });
            $sel.append(grp + '</optgroup>');
        }
        if (selectedVal) $sel.val(selectedVal);
    }

    function populateEditCompanyCode(selectedId) {
        const $sel = $('#editCcCompany').empty().append('<option value="">— Select —</option>');
        companyCodeOptions.forEach(function (c) {
            const label = c.company_name ? `${c.company_code} - ${c.company_name}` : c.company_code;
            $sel.append(`<option value="${c.id}">${escHtml(label)}</option>`);
        });
        if (selectedId) $sel.val(String(selectedId));
    }

    $('#editCostCenterModal').on('hidden.bs.modal', function () {
        this.removeAttribute('aria-hidden');
        this.removeAttribute('inert');
        if (editCcModalInstance) { editCcModalInstance.dispose(); editCcModalInstance = null; }
    });

    $('#editCostCenterForm').on('submit', function (e) {
        e.preventDefault();

        const serializedCc = $('#editCostCenterForm').serialize();
        const $ccModal = $('#editCostCenterModal');
        $ccModal.removeClass('fade');
        $ccModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Cost Center',
                message:     'Are you sure you want to save the changes to this cost center?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnEditCcSave');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving…');

                    $.ajax({
                        url:      '../../index.php?controller=CostCenter&action=update_costcenter',
                        type:     'POST',
                        data:     serializedCc,
                        dataType: 'json',
                        success: function (resp) {
                            if (resp.status === 'success') {
                                loadCostCenterTable();
                                showToast('success', resp.message);
                            } else {
                                showToast('error', resp.message);
                            }
                        },
                        error: function (xhr) {
                            console.error('[editCostCenterForm]', xhr.responseText);
                            showToast('error', 'An error occurred. Please try again.');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i>Update');
                        }
                    });
                }
            });
        });
        if (editCcModalInstance) { editCcModalInstance.hide(); } else { $ccModal.modal('hide'); }
    });

    /* ════════════════════════════════
       ADD STORE MODAL — Grid
    ════════════════════════════════ */

    $(document).on('click', '#addStoreBtn', function () {
        new bootstrap.Modal(document.getElementById('storeAddModal')).show();
    });

    $('#storeAddModal').on('show.bs.modal', function () {
        resetStoreDeleteUndoState();
        clearStoreGrid();
        addStoreGridRow();
        updateStoreGridCount();
        hideStoreGridError();
    });

    $('#storeAddModal').on('shown.bs.modal', function () {
        focusStoreCell(0);
    });

    $('#storeBtnAddRow').on('click', function () {
        addStoreGridRow();
        updateStoreGridCount();
        focusStoreCell(document.getElementById('storeAddGridBody').rows.length - 1);
    });

    $('#storeBtnClearAll').on('click', function () {
        resetStoreDeleteUndoState();
        clearStoreGrid();
        addStoreGridRow();
        updateStoreGridCount();
        focusStoreCell(0);
    });

    $('#storeBtnSaveGrid').on('click', function () {
        saveStoreGrid();
    });

    function initStoreGridActionButtons() {
        const clearBtn = document.getElementById('storeBtnClearAll');
        if (!clearBtn) return;

        if (!document.getElementById('storeBtnDeleteInvalid')) {
            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'storeBtnDeleteInvalid';
            deleteBtn.className = 'btn btn-sm btn-outline-warning';
            deleteBtn.innerHTML = '<i class="bx bx-filter-alt me-1"></i>Delete All Not Found';
            clearBtn.insertAdjacentElement('afterend', deleteBtn);
            deleteBtn.addEventListener('click', deleteInvalidStoreRows);
        }

        if (!document.getElementById('storeBtnUndoDeleteInvalid')) {
            const undoBtn = document.createElement('button');
            undoBtn.type = 'button';
            undoBtn.id = 'storeBtnUndoDeleteInvalid';
            undoBtn.className = 'btn btn-sm btn-outline-primary';
            undoBtn.innerHTML = '<i class="bx bx-undo me-1"></i>Undo';
            undoBtn.disabled = true;
            clearBtn.insertAdjacentElement('afterend', undoBtn);
            undoBtn.addEventListener('click', undoDeleteStoreRows);
        }
    }

    function resetStoreDeleteUndoState() {
        lastDeletedStoreRowsSnapshot = null;
        const undoBtn = document.getElementById('storeBtnUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = true;
    }

    function captureStoreGridSnapshot() {
        const rows = document.getElementById('storeAddGridBody').rows;
        const snapshot = [];
        for (let i = 0; i < rows.length; i++) {
            snapshot.push({ store_name: getStoreCellValue(i) });
        }
        return snapshot;
    }

    function restoreStoreGridSnapshot(snapshot) {
        clearStoreGrid();
        if (!Array.isArray(snapshot) || snapshot.length === 0) {
            addStoreGridRow();
        } else {
            snapshot.forEach(function (row) {
                addStoreGridRow(row.store_name || '');
            });
        }
        renumberStoreGrid();
        updateStoreGridCount();
        hideStoreGridError();
        focusStoreCell(0);
    }

    function isInvalidStoreRow(rowIdx) {
        const row = document.getElementById('storeAddGridBody').rows[rowIdx];
        return !!(row && row.querySelector('.is-invalid'));
    }

    function deleteInvalidStoreRows() {
        const tbody = document.getElementById('storeAddGridBody');
        const rows = tbody.rows;
        if (!rows.length) return;

        const removeIndexes = [];
        for (let i = 0; i < rows.length; i++) {
            if (isInvalidStoreRow(i)) removeIndexes.push(i);
        }

        if (removeIndexes.length === 0) {
            showToast('warning', 'No "Not found" rows to delete.');
            return;
        }

        lastDeletedStoreRowsSnapshot = captureStoreGridSnapshot();
        for (let j = removeIndexes.length - 1; j >= 0; j--) {
            rows[removeIndexes[j]].remove();
        }

        if (rows.length === 0) addStoreGridRow();

        renumberStoreGrid();
        updateStoreGridCount();
        hideStoreGridError();
        focusStoreCell(0);

        const undoBtn = document.getElementById('storeBtnUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = false;
        showToast('success', removeIndexes.length + ' "Not found" row' + (removeIndexes.length !== 1 ? 's' : '') + ' deleted.');
    }

    function undoDeleteStoreRows() {
        if (!lastDeletedStoreRowsSnapshot) {
            showToast('warning', 'Nothing to undo.');
            return;
        }
        restoreStoreGridSnapshot(lastDeletedStoreRowsSnapshot);
        resetStoreDeleteUndoState();
        showToast('success', 'Deleted rows restored.');
    }

    function addStoreGridRow(name) {
        const tbody  = document.getElementById('storeAddGridBody');
        const rowIdx = tbody.rows.length;
        const tr     = document.createElement('tr');
        tr.dataset.row = rowIdx;

        const tdNum = document.createElement('td');
        tdNum.className   = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        tr.appendChild(makeStoreCell(rowIdx, name || '', 'e.g. Main Branch'));

        const tdDel = document.createElement('td');
        tdDel.className = 'gp-cell-del';
        const btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.className = 'btn-row-del';
        btnDel.title = 'Remove row';
        btnDel.innerHTML = '<i class="bx bx-x"></i>';
        btnDel.onclick = function () { removeStoreGridRow(tr); };
        tdDel.appendChild(btnDel);
        tr.appendChild(tdDel);

        tbody.appendChild(tr);
        return tr;
    }

    function makeStoreCell(rowIdx, value, placeholder) {
        const td  = document.createElement('td');
        td.className = 'gp-cell';

        const div = document.createElement('div');
        div.className       = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row     = rowIdx;
        div.dataset.col     = 0;
        div.setAttribute('data-placeholder', placeholder);
        div.textContent = value;

        div.addEventListener('input', function () { this.classList.remove('is-invalid'); });

        div.addEventListener('keydown', function (e) {
            const r        = +this.dataset.row;
            const rowCount = document.getElementById('storeAddGridBody').rows.length;

            if (e.key === 'Tab') {
                e.preventDefault();
                if (!e.shiftKey) {
                    if (r < rowCount - 1) focusStoreCell(r + 1);
                    else { addStoreGridRow(); updateStoreGridCount(); focusStoreCell(rowCount); }
                } else {
                    if (r > 0) focusStoreCell(r - 1);
                }
            }
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (r < rowCount - 1) focusStoreCell(r + 1);
                else { addStoreGridRow(); updateStoreGridCount(); focusStoreCell(rowCount); }
            }
            if (e.key === 'ArrowDown') { e.preventDefault(); if (r < rowCount - 1) focusStoreCell(r + 1); }
            if (e.key === 'ArrowUp')   { e.preventDefault(); if (r > 0) focusStoreCell(r - 1); }
            if (e.key === 'Escape') { this.blur(); }
        });

        td.appendChild(div);
        return td;
    }

    function removeStoreGridRow(tr) {
        lastDeletedStoreRowsSnapshot = captureStoreGridSnapshot();
        tr.remove();
        renumberStoreGrid();
        updateStoreGridCount();
        if (document.getElementById('storeAddGridBody').rows.length === 0) {
            addStoreGridRow(); updateStoreGridCount(); focusStoreCell(0);
        }
        const undoBtn = document.getElementById('storeBtnUndoDeleteInvalid');
        if (undoBtn) undoBtn.disabled = false;
    }

    function clearStoreGrid() { document.getElementById('storeAddGridBody').innerHTML = ''; }

    function renumberStoreGrid() {
        const rows = document.getElementById('storeAddGridBody').rows;
        for (let i = 0; i < rows.length; i++) {
            rows[i].dataset.row = i;
            rows[i].querySelector('.gp-row-num').textContent = i + 1;
            rows[i].querySelectorAll('.gp-cell-inner').forEach(function (div) { div.dataset.row = i; });
        }
    }

    function focusStoreCell(rowIdx) {
        const tbody = document.getElementById('storeAddGridBody');
        const row   = tbody.rows[rowIdx];
        if (!row) return;
        const div = row.cells[1] && row.cells[1].querySelector('.gp-cell-inner');
        if (!div) return;
        div.focus();
        try {
            const range = document.createRange();
            range.selectNodeContents(div);
            range.collapse(false);
            const sel = window.getSelection();
            sel.removeAllRanges(); sel.addRange(range);
        } catch (e) {}
    }

    function updateStoreGridCount() {
        const count = document.getElementById('storeAddGridBody').rows.length;
        document.getElementById('storeGridRowCount').textContent = count + ' row' + (count !== 1 ? 's' : '');
    }

    function getStoreCellValue(rowIdx) {
        const tbody = document.getElementById('storeAddGridBody');
        const row   = tbody.rows[rowIdx];
        if (!row) return '';
        const div = row.cells[1] && row.cells[1].querySelector('.gp-cell-inner');
        return div ? div.textContent.trim() : '';
    }

    function setStoreCellValue(rowIdx, value) {
        const tbody = document.getElementById('storeAddGridBody');
        const row   = tbody.rows[rowIdx];
        if (!row) return;
        const div = row.cells[1] && row.cells[1].querySelector('.gp-cell-inner');
        if (div) { div.textContent = value; div.classList.remove('is-invalid'); }
    }

    function flashStoreRow(rowIdx) {
        const row = document.getElementById('storeAddGridBody').rows[rowIdx];
        if (!row) return;
        row.classList.remove('gp-row-flash');
        void row.offsetWidth;
        row.classList.add('gp-row-flash');
    }

    /* ════════════════════════════════
       SAVE STORE GRID
    ════════════════════════════════ */
    function saveStoreGrid() {
        hideStoreGridError();

        const tbody    = document.getElementById('storeAddGridBody');
        const names    = [];
        let hasError   = false;
        const seen     = new Map();

        for (let i = 0; i < tbody.rows.length; i++) {
            const name = getStoreCellValue(i);
            if (!name) continue;

            // Duplicate check within grid
            const norm = name.replace(/[.\s]+/g, '').toUpperCase();
            if (seen.has(norm)) {
                hasError = true;
                tbody.rows[i].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                const prevIdx = seen.get(norm);
                tbody.rows[prevIdx].cells[1].querySelector('.gp-cell-inner').classList.add('is-invalid');
                continue;
            }
            seen.set(norm, i);
            names.push(name.trim());
        }

        if (hasError) { showStoreGridError('Some rows are duplicated (highlighted in red).'); return; }
        if (!names.length) { showStoreGridError('Please enter at least one store name before saving.'); return; }

        const $storeAddModal = $('#storeAddModal');
        $storeAddModal.removeClass('fade');
        $storeAddModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Stores',
                message:     'Are you sure you want to save ' + names.length + ' store' + (names.length !== 1 ? 's' : '') + '?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#storeBtnSaveGrid');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                    $.ajax({
                        url:      '../../index.php?controller=CostCenter&action=insert_store',
                        type:     'POST',
                        data:     { store_name: names.join('\n') },
                        dataType: 'json'
                    }).done(function (resp) {
                        if (!resp || resp.status !== 'success') {
                            showToast('error', (resp && resp.message) ? resp.message : 'Save failed.');
                            return;
                        }
                        const saved  = Number((resp.data && resp.data.saved) || 0);
                        const failed = Array.isArray(resp.data && resp.data.failed) ? resp.data.failed : [];
                        if (saved > 0) { loadStoreTable(); }
                        if (failed.length === 0) {
                            showToast('success', saved + ' store' + (saved !== 1 ? 's' : '') + ' saved successfully.');
                        } else {
                            showToast('error', 'Saved ' + saved + ', ' + failed.length + ' failed. Please re-add the failed stores.');
                        }
                    }).fail(function (xhr) {
                        showToast('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Request failed.');
                    }).always(function () {
                        $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i><span id="storeSaveGridText">Save</span>');
                    });
                }
            });
        });
        $storeAddModal.modal('hide');
    }

    /* ════════════════════════════════
       EDIT STORE MODAL
    ════════════════════════════════ */

    let storeEditModalInstance = null;

    $(document).on('click', '.edit-store-btn', function () {
        const row = JSON.parse($(this).attr('data-row') || 'null');
        if (!row) { showToast('error', 'Unable to load selected row.'); return; }

        $('#storeEditForm')[0].reset();

        const modalEl = document.getElementById('storeEditModal');
        if (storeEditModalInstance) { storeEditModalInstance.dispose(); storeEditModalInstance = null; }
        modalEl.removeAttribute('aria-hidden');
        modalEl.removeAttribute('inert');

        $('#editStoreId').val(row.store_id);
        $('#editStoreName').val(row.store_name);
        $('#editStoreStatus').val(String(row.store_status));

        storeEditModalInstance = new bootstrap.Modal(modalEl, { backdrop: true, keyboard: true });
        storeEditModalInstance.show();
    });

    $('#storeEditModal').on('hidden.bs.modal', function () {
        this.removeAttribute('aria-hidden');
        this.removeAttribute('inert');
        if (storeEditModalInstance) { storeEditModalInstance.dispose(); storeEditModalInstance = null; }
    });

    $('#storeEditForm').on('submit', function (e) {
        e.preventDefault();

        const id     = $('#editStoreId').val().trim();
        const name   = $('#editStoreName').val().trim();
        const status = $('#editStoreStatus').val().trim();

        if (!id || !name || !status) {
            showToast('error', 'All fields are required.');
            return;
        }

        const storePayload = { id: id, store_name: name, store_status: status };
        const $storeModal = $('#storeEditModal');
        $storeModal.removeClass('fade');
        $storeModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save Store',
                message:     'Are you sure you want to save the changes to this store?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnStoreEditSave');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving…');

                    $.ajax({
                        url:      '../../index.php?controller=CostCenter&action=insert_store',
                        type:     'POST',
                        data:     storePayload,
                        dataType: 'json',
                        success: function (resp) {
                            if (resp.status === 'success') {
                                loadStoreTable();
                                showToast('success', resp.message);
                            } else {
                                showToast('error', resp.message);
                            }
                        },
                        error: function (xhr) {
                            console.error('[storeEditForm]', xhr.responseText);
                            showToast('error', 'An error occurred.');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i>Update');
                        }
                    });
                }
            });
        });
        if (storeEditModalInstance) { storeEditModalInstance.hide(); } else { $storeModal.modal('hide'); }
    });

    /* ════════════════════════════════
       PASTE — Ctrl+V (single handler for both grids)
    ════════════════════════════════ */

    document.addEventListener('paste', function (e) {
        const ccOpen    = document.getElementById('addCostCenterModal').classList.contains('show');
        const storeOpen = document.getElementById('storeAddModal').classList.contains('show');
        if (!ccOpen && !storeOpen) return;

        const focused   = document.activeElement;
        const isInGrid  = focused && (
            focused.classList.contains('gp-cell-inner') ||
            focused.classList.contains('gp-cell-select')
        );
        if (!isInGrid) return;

        e.preventDefault();

        const raw = (e.clipboardData || window.clipboardData).getData('text');
        if (!raw || !raw.trim()) return;

        const parsedRows = raw.trim()
            .split(/\r?\n/)
            .map(function (r) { return r.split('\t').map(function (c) { return c.trim(); }); })
            .filter(function (r) { return r.some(function (c) { return c !== ''; }); });

        if (!parsedRows.length) return;

        if (storeOpen) {
            const tbody      = document.getElementById('storeAddGridBody');
            const originRow  = +(focused.dataset.row) || 0;
            const isOnlyEmpty = tbody.rows.length === 1 && !getStoreCellValue(0);
            if (isOnlyEmpty) clearStoreGrid();

            parsedRows.forEach(function (cols, ri) {
                const tgt = isOnlyEmpty ? ri : originRow + ri;
                while (document.getElementById('storeAddGridBody').rows.length <= tgt) addStoreGridRow();
                setStoreCellValue(tgt, cols[0] || '');
                flashStoreRow(tgt);
            });
            renumberStoreGrid();
            updateStoreGridCount();
            hideStoreGridError();
            focusStoreCell(isOnlyEmpty ? parsedRows.length - 1 : originRow + parsedRows.length - 1);
            return;
        }

        // Cost center grid paste — fills Code (col 0), and tries to match Dept/Store (col 1) and Company Code (col 2)
        const tbody      = document.getElementById('addGridBody');
        const originRow  = +(focused.dataset.row) || 0;
        const originCol  = +(focused.dataset.col) || 0;
        const isOnlyEmpty = tbody.rows.length === 1 &&
            !getCcCellValue(0, 0) && !getCcSelectValue(0, 1) && !getCcSelectValue(0, 2);
        if (isOnlyEmpty) clearGrid();

        parsedRows.forEach(function (cols, ri) {
            const tgt = isOnlyEmpty ? ri : originRow + ri;
            while (document.getElementById('addGridBody').rows.length <= tgt) addGridRow();

            // Col 0: Cost Center Code
            setCcCellValue(tgt, 0, (cols[0] || '').toUpperCase());

            // Col 1: Department / Store — tolerate small missing/extra-letter differences
            if (cols[1]) {
                const match = findBestDeptStoreMatch(cols[1]);
                const rowEl = document.getElementById('addGridBody').rows[tgt];
                const sel   = rowEl && rowEl.cells[2] && rowEl.cells[2].querySelector('.gp-cell-select');
                if (sel) {
                    if (match) setGridSelectValue(sel, match.val, true);
                    else setGridSelectValue(sel, '', false);
                }
            }

            // Col 2: Company Code — match by company_code or company_name
            if (cols[2]) {
                const txt   = cols[2].toLowerCase();
                const match = companyCodeOptions.find(function (c) {
                    return c.company_code.toLowerCase() === txt ||
                           String(c.id) === txt ||
                           (c.company_name && c.company_name.toLowerCase() === txt) ||
                           (c.company_name && (c.company_code + ' - ' + c.company_name).toLowerCase() === txt);
                });
                const rowEl = document.getElementById('addGridBody').rows[tgt];
                const sel   = rowEl && rowEl.cells[3] && rowEl.cells[3].querySelector('.gp-cell-select');
                if (sel) {
                    if (match) setGridSelectValue(sel, String(match.id), true);
                    else setGridSelectValue(sel, '', false);
                }
            }

            flashCcRow(tgt);
        });
        renumberCcGrid();
        updateGridCount();
        hideGridError();
        focusCell(isOnlyEmpty ? parsedRows.length - 1 : originRow + parsedRows.length - 1, originCol);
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
    function showStoreGridError(msg) {
        document.getElementById('storeGridErrorMsg').textContent = msg;
        document.getElementById('storeGridError').classList.remove('d-none');
    }
    function hideStoreGridError() {
        document.getElementById('storeGridError').classList.add('d-none');
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function csvEsc(val) {
        val = String(val ?? '');
        return (val.includes(',') || val.includes('"') || val.includes('\n'))
            ? '"' + val.replace(/"/g, '""') + '"' : val;
    }
    function setGridSelectValue(selectEl, value, isMatched) {
        if (!selectEl) return;
        selectEl.value = value || '';
        selectEl.classList.toggle('is-invalid', !isMatched);
        $(selectEl).trigger('change');
    }
    function normalizeLookupText(value) {
        return String(value ?? '')
            .toUpperCase()
            .replace(/[^A-Z0-9]/g, '');
    }
    function levenshteinDistance(a, b) {
        const left  = String(a ?? '');
        const right = String(b ?? '');
        const dp = Array.from({ length: left.length + 1 }, function (_, rowIdx) {
            return Array.from({ length: right.length + 1 }, function (_, colIdx) {
                if (rowIdx === 0) return colIdx;
                if (colIdx === 0) return rowIdx;
                return 0;
            });
        });

        for (let i = 1; i <= left.length; i++) {
            for (let j = 1; j <= right.length; j++) {
                const cost = left[i - 1] === right[j - 1] ? 0 : 1;
                dp[i][j] = Math.min(
                    dp[i - 1][j] + 1,
                    dp[i][j - 1] + 1,
                    dp[i - 1][j - 1] + cost
                );
            }
        }

        return dp[left.length][right.length];
    }
    function getAllowedLookupDistance(left, right) {
        const maxLen = Math.max(left.length, right.length);
        if (maxLen >= 18) return 4;
        if (maxLen >= 12) return 3;
        if (maxLen >= 7)  return 2;
        return 1;
    }
    function findBestDeptStoreMatch(rawValue) {
        const needle = normalizeLookupText(rawValue);
        if (!needle) return null;

        const candidates = deptStoreOptions
            .map(function (option) {
                return {
                    option: option,
                    normalized: normalizeLookupText(option.label)
                };
            })
            .filter(function (item) { return item.normalized !== ''; });

        const exactMatches = candidates.filter(function (item) {
            return item.normalized === needle;
        });
        if (exactMatches.length === 1) return exactMatches[0].option;
        if (exactMatches.length > 1) return null;

        const partialMatches = candidates.filter(function (item) {
            if (item.normalized === needle) return false;
            const lengthGap = Math.abs(item.normalized.length - needle.length);
            return lengthGap <= 4 &&
                (item.normalized.indexOf(needle) !== -1 || needle.indexOf(item.normalized) !== -1);
        });
        if (partialMatches.length === 1) return partialMatches[0].option;
        if (partialMatches.length > 1) return null;

        const ranked = candidates
            .map(function (item) {
                return {
                    option: item.option,
                    normalized: item.normalized,
                    distance: levenshteinDistance(needle, item.normalized),
                    lengthGap: Math.abs(item.normalized.length - needle.length)
                };
            })
            .sort(function (a, b) {
                return a.distance - b.distance ||
                    a.lengthGap - b.lengthGap ||
                    a.option.label.localeCompare(b.option.label);
            });

        const best = ranked[0];
        const next = ranked[1];
        if (!best) return null;
        if (best.distance > getAllowedLookupDistance(needle, best.normalized)) return null;
        if (next && best.distance === next.distance && best.lengthGap === next.lengthGap) return null;

        return best.option;
    }
    function isCaretAtEnd(el) {
        const sel = window.getSelection();
        if (!sel.rangeCount) return false;
        return sel.getRangeAt(0).endOffset === (el.textContent || '').length;
    }
    function isCaretAtStart(el) {
        const sel = window.getSelection();
        if (!sel.rangeCount) return false;
        return sel.getRangeAt(0).startOffset === 0;
    }

    /**
     * Open Add Cost Center modal (e.g. from Payroll Report). Optional prefill: department label + company_code_id.
     */
    window.openAddCostCenterModal = function (prefill) {
        window.__ccAddModalPrefill = prefill || {};
        const el = document.getElementById('addCostCenterModal');
        if (!el) return;
        bootstrap.Modal.getOrCreateInstance(el).show();
    };
});
