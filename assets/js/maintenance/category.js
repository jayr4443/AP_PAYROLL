$(document).ready(function () {
    let showOnlyUncategorized = false;
    let selectedItems = new Set();
    let categoryItemTable = null;
    let lastDeletedCategoryRowsSnapshot = null;

    function parseJsonResponse(response) {
        return typeof response === 'string' ? JSON.parse(response) : response;
    }

    function summarizeCategorySimilar(data) {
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

    function handleCategorySaveResponse(res, retrySimilar, retryReassign) {
        if (res.status === 'confirm') {
            if (res.data && res.data.type === 'similar_category_name') {
                var d = summarizeCategorySimilar(res.data);
                showConfirm({
                    title:       'Similar category name',
                    message:     (res.message || '') + (d ? '\n\nMatches: ' + d : ''),
                    confirmText: 'Save anyway',
                    onConfirm: function () { retrySimilar(); }
                });
                return true;
            }
            if (res.data && res.data.type === 'reassign_category') {
                showConfirm({
                    title:       'Change category assignment?',
                    message:     res.message || 'This account already has a category.',
                    confirmText: 'Yes, reassign',
                    onConfirm: function () { retryReassign(); }
                });
                return true;
            }
        }
        return false;
    }

    function escAttr(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/'/g, '&#39;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function resetCategoryForm() {
        $('#categoryForm')[0].reset();
        $('#categoryId').val('');
        $('#categoryAddGridSection').show();
        $('#categoryEditSection').hide();
        $('#categoryStatusDiv').hide();
        $('#categoryStatus').val('1');
        $('#categorySubmitBtn').text('Save');
        $('#categoryModalLabel').text('Add Category');
        resetCategoryDeleteUndoState();
        resetCategoryGrid();
    }

    function addCategoryGridRow(name) {
        const tbody = document.getElementById('categoryAddGridBody');
        const rowIdx = tbody.rows.length;

        const tr = document.createElement('tr');
        tr.dataset.row = rowIdx;

        const tdNum = document.createElement('td');
        tdNum.className = 'gp-row-num';
        tdNum.textContent = rowIdx + 1;
        tr.appendChild(tdNum);

        const tdCell = document.createElement('td');
        tdCell.className = 'gp-cell';
        const div = document.createElement('div');
        div.className = 'gp-cell-inner';
        div.contentEditable = 'true';
        div.dataset.row = rowIdx;
        div.dataset.col = 0;
        div.setAttribute('data-placeholder', 'e.g. Utilities');
        div.textContent = name || '';
        div.addEventListener('input', function () {
            this.classList.remove('is-invalid');
            hideCategoryGridError();
        });
        div.addEventListener('keydown', function (e) {
            const r = +this.dataset.row;
            const rowCount = document.getElementById('categoryAddGridBody').rows.length;

            if (e.key === 'Tab' || (e.key === 'Enter' && !e.shiftKey)) {
                e.preventDefault();
                if (r < rowCount - 1) {
                    focusCategoryCell(r + 1);
                } else {
                    addCategoryGridRow('');
                    renumberCategoryGrid();
                    updateCategoryGridCount();
                    focusCategoryCell(rowCount);
                }
            }
        });
        tdCell.appendChild(div);
        tr.appendChild(tdCell);

        const tdDel = document.createElement('td');
        tdDel.className = 'gp-cell-del';
        const btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.className = 'btn-row-del';
        btnDel.title = 'Remove row';
        btnDel.innerHTML = '<i class="bx bx-x"></i>';
        btnDel.onclick = function () { removeCategoryGridRow(tr); };
        tdDel.appendChild(btnDel);
        tr.appendChild(tdDel);

        tbody.appendChild(tr);
        return tr;
    }

    function renumberCategoryGrid() {
        const rows = document.getElementById('categoryAddGridBody').rows;
        for (let i = 0; i < rows.length; i++) {
            rows[i].dataset.row = i;
            rows[i].querySelector('.gp-row-num').textContent = i + 1;
            const cell = rows[i].querySelector('.gp-cell-inner');
            if (cell) {
                cell.dataset.row = i;
            }
        }
    }

    function updateCategoryGridCount() {
        const count = document.getElementById('categoryAddGridBody').rows.length;
        document.getElementById('categoryGridRowCount').textContent = count + ' row' + (count !== 1 ? 's' : '');
    }

    function focusCategoryCell(rowIdx) {
        const tbody = document.getElementById('categoryAddGridBody');
        const row = tbody.rows[rowIdx];
        if (!row) return;
        const div = row.querySelector('.gp-cell-inner');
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

    function getCategoryGridValue(rowIdx) {
        const row = document.getElementById('categoryAddGridBody').rows[rowIdx];
        if (!row) return '';
        const div = row.querySelector('.gp-cell-inner');
        return div ? div.textContent.trim() : '';
    }

    function setCategoryGridValue(rowIdx, value) {
        const row = document.getElementById('categoryAddGridBody').rows[rowIdx];
        if (!row) return;
        const div = row.querySelector('.gp-cell-inner');
        if (!div) return;
        div.textContent = String(value || '').trim();
        div.classList.remove('is-invalid');
    }

    function showCategoryGridError(msg) {
        $('#categoryGridErrorMsg').text(msg);
        $('#categoryGridError').removeClass('d-none');
    }

    function hideCategoryGridError() {
        $('#categoryGridError').addClass('d-none');
    }

    function resetCategoryGrid() {
        document.getElementById('categoryAddGridBody').innerHTML = '';
        addCategoryGridRow('');
        updateCategoryGridCount();
        hideCategoryGridError();
    }

    function removeCategoryGridRow(tr) {
        lastDeletedCategoryRowsSnapshot = captureCategoryGridSnapshot();
        tr.remove();
        renumberCategoryGrid();
        updateCategoryGridCount();
        if (document.getElementById('categoryAddGridBody').rows.length === 0) {
            addCategoryGridRow('');
            updateCategoryGridCount();
            focusCategoryCell(0);
        }
        const undoBtn = document.getElementById('categoryBtnUndoDelete');
        if (undoBtn) undoBtn.disabled = false;
    }

    function initCategoryGridActionButtons() {
        const clearBtn = document.getElementById('categoryBtnClearAll');
        if (!clearBtn) return;

        if (!document.getElementById('categoryBtnDeleteNotFound')) {
            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'categoryBtnDeleteNotFound';
            deleteBtn.className = 'btn btn-sm btn-outline-warning';
            deleteBtn.innerHTML = '<i class="bx bx-filter-alt me-1"></i>Delete All Not Found';
            clearBtn.insertAdjacentElement('afterend', deleteBtn);
            deleteBtn.addEventListener('click', deleteInvalidCategoryRows);
        }

        if (!document.getElementById('categoryBtnUndoDelete')) {
            const undoBtn = document.createElement('button');
            undoBtn.type = 'button';
            undoBtn.id = 'categoryBtnUndoDelete';
            undoBtn.className = 'btn btn-sm btn-outline-primary';
            undoBtn.innerHTML = '<i class="bx bx-undo me-1"></i>Undo';
            undoBtn.disabled = true;
            clearBtn.insertAdjacentElement('afterend', undoBtn);
            undoBtn.addEventListener('click', undoDeleteCategoryRows);
        }
    }

    function resetCategoryDeleteUndoState() {
        lastDeletedCategoryRowsSnapshot = null;
        const undoBtn = document.getElementById('categoryBtnUndoDelete');
        if (undoBtn) undoBtn.disabled = true;
    }

    function captureCategoryGridSnapshot() {
        const rows = document.getElementById('categoryAddGridBody').rows;
        const snapshot = [];
        for (let i = 0; i < rows.length; i++) {
            snapshot.push({ name: getCategoryGridValue(i) });
        }
        return snapshot;
    }

    function restoreCategoryGridSnapshot(snapshot) {
        document.getElementById('categoryAddGridBody').innerHTML = '';
        if (!Array.isArray(snapshot) || snapshot.length === 0) {
            addCategoryGridRow('');
        } else {
            snapshot.forEach(function (row) {
                addCategoryGridRow(row.name || '');
            });
        }
        renumberCategoryGrid();
        updateCategoryGridCount();
        hideCategoryGridError();
        focusCategoryCell(0);
    }

    function isInvalidCategoryRow(rowIdx) {
        const row = document.getElementById('categoryAddGridBody').rows[rowIdx];
        return !!(row && (row.querySelector('.is-invalid') || !getCategoryGridValue(rowIdx)));
    }

    function deleteInvalidCategoryRows() {
        const tbody = document.getElementById('categoryAddGridBody');
        const rows = tbody.rows;
        if (!rows.length) return;

        const removeIndexes = [];
        for (let i = 0; i < rows.length; i++) {
            if (isInvalidCategoryRow(i)) removeIndexes.push(i);
        }

        if (removeIndexes.length === 0) {
            showToast('warning', 'No "Not found" rows to delete.');
            return;
        }

        lastDeletedCategoryRowsSnapshot = captureCategoryGridSnapshot();
        for (let j = removeIndexes.length - 1; j >= 0; j--) {
            rows[removeIndexes[j]].remove();
        }

        if (rows.length === 0) addCategoryGridRow('');

        renumberCategoryGrid();
        updateCategoryGridCount();
        hideCategoryGridError();
        focusCategoryCell(0);

        const undoBtn = document.getElementById('categoryBtnUndoDelete');
        if (undoBtn) undoBtn.disabled = false;
        showToast('success', removeIndexes.length + ' "Not found" row' + (removeIndexes.length !== 1 ? 's' : '') + ' deleted.');
    }

    function undoDeleteCategoryRows() {
        if (!lastDeletedCategoryRowsSnapshot) {
            showToast('warning', 'Nothing to undo.');
            return;
        }
        restoreCategoryGridSnapshot(lastDeletedCategoryRowsSnapshot);
        resetCategoryDeleteUndoState();
        showToast('success', 'Deleted rows restored.');
    }

    function loadCategoryDataTable() {
        if ($.fn.DataTable.isDataTable('#categoryTable')) {
            $('#categoryTable').DataTable().destroy();
        }

        $('#categoryTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            createdRow: function (row, data) {
                if (String(data.category_status) === '0') {
                    $(row).addClass('row-inactive');
                }
            },
            ajax: {
                url: '../../index.php?controller=category&action=getAll',
                type: 'POST',
                data: function (d) {
                    d.status_filter = $('#categoryStatusFilter').val() || 'all';
                }
            },
            columns: [
                { data: 'category_name', className: 'text-start' },
                {
                    data: null,
                    className: 'text-center',
                    render: function (row) {
                        const json = escAttr(JSON.stringify(row));
                        return '<button type="button" class="btn btn-sm btn-outline-primary edit-btn" data-category="' + json + '">' +
                            '<i class="bx bx-edit-alt"></i></button>';
                    }
                }
            ]
        });
    }

    function updateSelectionUi() {
        const totalVisible = $('.item-checkbox').length;
        let visibleChecked = 0;

        $('.item-checkbox').each(function () {
            const id = Number($(this).data('id'));
            const checked = selectedItems.has(id);
            $(this).prop('checked', checked);
            if (checked) visibleChecked++;
        });

        const count = selectedItems.size;

        if (count > 0) {
            $('#bulkAssignBtn').show().find('.badge').text(count);
        } else {
            $('#bulkAssignBtn').hide();
        }

        $('#selectAllCheckbox').prop('checked', totalVisible > 0 && visibleChecked === totalVisible);
        $('#selectAllCheckbox').prop('indeterminate', visibleChecked > 0 && visibleChecked < totalVisible);
    }

    function updateUncategorizedCount() {
        $.ajax({
            url: '../../index.php?controller=category&action=getUncategorizedCount',
            method: 'POST'
        }).done(function (response) {
            try {
                const res = parseJsonResponse(response);
                const count = Number(res?.data?.count || 0);
                if (res.status === 'success' && count > 0) {
                    $('#uncategorizedBadge').text(count).show();
                } else {
                    $('#uncategorizedBadge').hide();
                }
            } catch (e) {
                $('#uncategorizedBadge').hide();
            }
        });
    }

    function loadCategoryItemDataTable() {
        if ($.fn.DataTable.isDataTable('#categoryItemTable')) {
            $('#categoryItemTable').DataTable().destroy();
        }

        categoryItemTable = $('#categoryItemTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            ajax: {
                url: '../../index.php?controller=category&action=getAllCategoryItems',
                type: 'POST',
                data: function (d) {
                    d.showOnlyUncategorized = showOnlyUncategorized ? 1 : 0;
                }
            },
            columns: [
                {
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    width: '40px',
                    render: function (data, type, row) {
                        return '<input type="checkbox" class="item-checkbox form-check-input" data-id="' + Number(row.account_id) + '">';
                    }
                },
                { data: 'account_name' },
                {
                    data: 'category_name',
                    render: function (data) {
                        return data ? data : '<span class="badge bg-warning">Uncategorized</span>';
                    }
                },
                { data: 'assignment' },
                {
                    data: null,
                    className: 'text-center',
                    render: function (row) {
                        const json = escAttr(JSON.stringify(row));
                        return '<button type="button" class="btn btn-sm btn-outline-primary edit-btn" data-categoryitem="' + json + '">' +
                            '<i class="bx bx-edit-alt"></i></button>';
                    }
                }
            ],
            drawCallback: function () {
                updateSelectionUi();
            }
        });
    }

    function initCategorySelect(selectedId) {
        return window.loadCategory(selectedId || null)
            .then(function (result) {
                const data = Array.isArray(result.data) ? result.data : [];
                const selectedCategoryId = result.selectedId;

                const select = $('#categorySelect');
                const bulkSelect = $('#bulkCategorySelect');

                select.empty().append('<option value="">-- Select Category --</option>');
                bulkSelect.empty().append('<option value="">-- Select Category --</option>');

                data.forEach(function (category) {
                    const option = '<option value="' + Number(category.id) + '">' + category.name + '</option>';
                    select.append(option);
                    bulkSelect.append(option);
                });

                if (selectedCategoryId) {
                    select.val(String(selectedCategoryId));
                }
            })
            .catch(function () {
                showToast('error', 'Failed to load categories.');
            });
    }

    $('#addCategoryBtn').on('click', function () {
        resetCategoryForm();
    });

    $('#categoryBtnAddRow').on('click', function () {
        addCategoryGridRow('');
        renumberCategoryGrid();
        updateCategoryGridCount();
        focusCategoryCell(document.getElementById('categoryAddGridBody').rows.length - 1);
    });

    $('#categoryBtnClearAll').on('click', function () {
        resetCategoryDeleteUndoState();
        resetCategoryGrid();
        focusCategoryCell(0);
    });

    initCategoryGridActionButtons();

    document.addEventListener('paste', function (e) {
        const modalOpen = document.getElementById('categoryModal') &&
            document.getElementById('categoryModal').classList.contains('show');
        if (!modalOpen) return;

        const addSectionVisible = $('#categoryAddGridSection').is(':visible');
        if (!addSectionVisible) return;

        const focused = document.activeElement;
        const isInGrid = focused && focused.classList && focused.classList.contains('gp-cell-inner') &&
            focused.closest('#categoryAddGridBody');
        if (!isInGrid) return;

        e.preventDefault();

        const raw = (e.clipboardData || window.clipboardData).getData('text');
        if (!raw || !raw.trim()) return;

        const normalized = raw.replace(/\r\n/g, '\n').replace(/\r/g, '\n').replace(/\n+$/, '');
        const parsedRows = normalized
            .split('\n')
            .map(function (line) {
                const cols = line.split('\t');
                return (cols[0] || '').trim();
            })
            .filter(function (val) { return val !== ''; });

        if (!parsedRows.length) return;

        const tbody = document.getElementById('categoryAddGridBody');
        const originRow = +(focused.dataset.row || 0);
        const isOnlyEmptyRow = tbody.rows.length === 1 && !getCategoryGridValue(0);

        if (isOnlyEmptyRow) {
            tbody.innerHTML = '';
        }

        parsedRows.forEach(function (val, idx) {
            const targetRow = isOnlyEmptyRow ? idx : originRow + idx;
            while (tbody.rows.length <= targetRow) {
                addCategoryGridRow('');
            }
            setCategoryGridValue(targetRow, val);
        });

        renumberCategoryGrid();
        updateCategoryGridCount();
        hideCategoryGridError();
        focusCategoryCell((isOnlyEmptyRow ? 0 : originRow) + parsedRows.length - 1);
    });

    $('#categoryStatusFilter').on('change', function () {
        if ($.fn.DataTable.isDataTable('#categoryTable')) {
            $('#categoryTable').DataTable().ajax.reload(null, true);
        }
    });

    $(document).on('click', '#categoryTable .edit-btn', function () {
        const raw = $(this).attr('data-category');
        const categoryData = JSON.parse(raw);

        $('#categoryId').val(categoryData.category_id);
        $('#categoryAddGridSection').hide();
        $('#categoryEditSection').show();
        $('#categoryName').val(categoryData.category_name);
        $('#categoryStatusDiv').show();
        $('#categoryStatus').val(String(categoryData.category_status ?? 1));
        $('#categorySubmitBtn').text('Update');
        $('#categoryModalLabel').text('Edit Category');
        $('#categoryModal').modal('show');
    });

    $('#categoryForm').on('submit', function (e) {
        e.preventDefault();

        const categoryId = $('#categoryId').val().trim();
        const isEdit = categoryId !== '';
        let categoryList = [];

        if (isEdit) {
            const name = $('#categoryName').val().trim();
            if (name) categoryList.push(name);
        } else {
            const rows = document.getElementById('categoryAddGridBody').rows;
            let hasInvalid = false;

            for (let i = 0; i < rows.length; i++) {
                const val = getCategoryGridValue(i);
                if (!val) continue;
                categoryList.push(val);
            }

            if (!categoryList.length) {
                const firstCell = rows[0] ? rows[0].querySelector('.gp-cell-inner') : null;
                if (firstCell) firstCell.classList.add('is-invalid');
                hasInvalid = true;
            }

            if (hasInvalid) {
                showCategoryGridError('Please enter at least one category name before saving.');
                return;
            }
        }

        if (!categoryList.length) {
            showToast('warning', 'Category name is required.');
            return;
        }

        if (isEdit && categoryList.length > 1) {
            showToast('warning', 'Editing supports one category name only.');
            return;
        }

        const _isEdit       = isEdit;
        const _categoryList = categoryList;
        const _categoryId   = categoryId;
        const _catStatus    = $('#categoryStatus').val() || '1';

        const $catModal = $('#categoryModal');
        $catModal.removeClass('fade');
        $catModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       _isEdit ? 'Update Category' : 'Save Category',
                message:     _isEdit
                    ? 'Are you sure you want to update this category?'
                    : 'Are you sure you want to save ' + _categoryList.length + ' category entry(s)?',
                confirmText: _isEdit ? 'Yes, Update' : 'Yes, Save',
                onConfirm: function () {
                    if (!_isEdit && _categoryList.length > 1) {
                        const rows = _categoryList.map(function (name, idx) {
                            return { rowNo: idx + 1, category_name: name, category_status: 1 };
                        });
                        function runCatBulk(extra) {
                            const pdata = { rows: JSON.stringify(rows) };
                            if (extra && extra.confirm_similar) {
                                pdata.confirm_similar = 1;
                            }
                            $.ajax({
                                url: '../../index.php?controller=category&action=bulkInsert',
                                method: 'POST',
                                data: pdata,
                                dataType: 'json'
                            }).done(function (response) {
                                const res = parseJsonResponse(response);
                                if (handleCategorySaveResponse(res, function () {
                                    runCatBulk({ confirm_similar: 1 });
                                }, null)) {
                                    return;
                                }
                                if (res.status === 'success') {
                                    const saved  = Number(res?.data?.saved || 0);
                                    const failed = Array.isArray(res?.data?.failed) ? res.data.failed.length : 0;
                                    showToast('success', 'Bulk category save complete. Saved: ' + saved + ', Failed: ' + failed + '.');
                                    loadCategoryDataTable();
                                    if (categoryItemTable) categoryItemTable.ajax.reload(null, false);
                                    resetCategoryForm();
                                    initCategorySelect();
                                } else {
                                    showToast('error', res.message || 'Failed to bulk save categories.');
                                }
                            }).fail(function () {
                                showToast('error', 'Failed to bulk save categories.');
                            });
                        }
                        runCatBulk(null);
                        return;
                    }
                    function runCatSingle(extra) {
                        const pdata = { id: _categoryId, category_name: _categoryList[0], category_status: _catStatus };
                        if (extra && extra.confirm_similar) {
                            pdata.confirm_similar = 1;
                        }
                        $.ajax({
                            url: '../../index.php?controller=category&action=' + (_isEdit ? 'update' : 'insert'),
                            method: 'POST',
                            data: pdata,
                            dataType: 'json'
                        }).done(function (response) {
                            const res = parseJsonResponse(response);
                            if (handleCategorySaveResponse(res, function () {
                                runCatSingle({ confirm_similar: 1 });
                            }, null)) {
                                return;
                            }
                            if (res.status === 'success') {
                                showToast('success', res.message);
                                loadCategoryDataTable();
                                if (categoryItemTable) categoryItemTable.ajax.reload(null, false);
                                resetCategoryForm();
                                initCategorySelect();
                            } else {
                                showToast('error', res.message || 'Failed to save category.');
                            }
                        }).fail(function () {
                            showToast('error', 'Failed to save category.');
                        });
                    }
                    runCatSingle(null);
                }
            });
        });
        $catModal.modal('hide');
    });

    $('#toggleUncategorizedFilter').on('click', function () {
        showOnlyUncategorized = !showOnlyUncategorized;
        $(this).html(showOnlyUncategorized
            ? '<i class="bx bx-filter"></i> Show All Items'
            : '<i class="bx bx-filter-alt"></i> Show Uncategorized Only');
        if (categoryItemTable) {
            categoryItemTable.ajax.reload(null, true);
        }
        updateUncategorizedCount();
    });

    $(document).on('change', '#selectAllCheckbox', function () {
        const checked = $(this).prop('checked');
        $('.item-checkbox').each(function () {
            const id = Number($(this).data('id'));
            if (checked) {
                selectedItems.add(id);
            } else {
                selectedItems.delete(id);
            }
        });
        updateSelectionUi();
    });

    $(document).on('change', '.item-checkbox', function () {
        const id = Number($(this).data('id'));
        if ($(this).prop('checked')) {
            selectedItems.add(id);
        } else {
            selectedItems.delete(id);
        }
        updateSelectionUi();
    });

    $('#bulkAssignBtn').on('click', function () {
        if (!selectedItems.size) {
            showToast('warning', 'Please select at least one account.');
            return;
        }
        $('#bulkCategoryItemModalLabel').text('Assign Category to ' + selectedItems.size + ' Account(s)');
        $('#bulkCategoryItemModal').modal('show');
        initCategorySelect();
    });

    $('#bulkCategoryItemForm').on('submit', function (e) {
        e.preventDefault();

        const categoryId = Number($('#bulkCategorySelect').val() || 0);
        if (!categoryId) {
            showToast('warning', 'Please select a category.');
            return;
        }
        if (!selectedItems.size) {
            showToast('warning', 'Please select at least one account.');
            return;
        }

        const _bulkCatId    = categoryId;
        const _bulkSelected = Array.from(selectedItems);
        const $bulkModal = $('#bulkCategoryItemModal');
        $bulkModal.removeClass('fade');
        $bulkModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Bulk Assign Category',
                message:     'Are you sure you want to assign this category to ' + _bulkSelected.length + ' account(s)?',
                confirmText: 'Yes, Assign',
                confirmClass: 'btn-success',
                onConfirm: function () {
                    function runBulkAssign(extra) {
                        const pdata = {
                            ids: _bulkSelected,
                            category_id: _bulkCatId,
                            cat_item_status: 'ACTIVE'
                        };
                        if (extra && extra.confirm_reassign_category) {
                            pdata.confirm_reassign_category = 1;
                        }
                        $.ajax({
                            url: '../../index.php?controller=category&action=bulkUpdateCategoryItems',
                            method: 'POST',
                            data: pdata,
                            dataType: 'json'
                        }).done(function (response) {
                            const res = parseJsonResponse(response);
                            if (res.status === 'confirm' && res.data && res.data.type === 'reassign_category') {
                                showConfirm({
                                    title:       'Change assignment?',
                                    message:     res.message || 'Some accounts are already categorized.',
                                    confirmText: 'Yes, reassign',
                                    onConfirm: function () {
                                        runBulkAssign({ confirm_reassign_category: 1 });
                                    }
                                });
                                return;
                            }
                            if (res.status === 'success') {
                                showToast('success', 'Successfully assigned category to ' + Number(res?.data?.updated || 0) + ' account(s).');
                                $('#bulkCategoryItemForm')[0].reset();
                                selectedItems.clear();
                                if (categoryItemTable) categoryItemTable.ajax.reload(null, false);
                                updateUncategorizedCount();
                            } else {
                                showToast('error', res.message || 'Bulk assignment failed.');
                            }
                        }).fail(function () {
                            showToast('error', 'Bulk assignment failed.');
                        });
                    }
                    runBulkAssign(null);
                }
            });
        });
        $bulkModal.modal('hide');
    });

    $(document).on('click', '#categoryItemTable .edit-btn', function () {
        const raw = $(this).attr('data-categoryitem');
        const item = JSON.parse(raw);

        $('#categoryItemId').val(item.cat_item_id || '');
        $('#lineItem').val(item.account_name || '');
        $('#accountIdHidden').val(item.account_id || '');
        $('#categoryItemStatusDiv').show();
        $('#categoryItemStatus').val(String(item.cat_item_status) === '0' ? 'INACTIVE' : 'ACTIVE');
        $('#categoryItemSubmitBtn').text('Update');
        $('#categoryItemModalLabel').text('Assign Category');
        $('#categoryItemModal').modal('show');

        initCategorySelect(item.category_id || null);
    });

    $('#categoryItemForm').on('submit', function (e) {
        e.preventDefault();

        const categoryId = Number($('#categorySelect').val() || 0);
        const accountId = Number($('#accountIdHidden').val() || 0);
        if (!accountId) {
            showToast('error', 'Invalid account.');
            return;
        }
        if (!categoryId) {
            showToast('warning', 'Please select a category.');
            return;
        }

        const _itemId     = $('#categoryItemId').val();
        const _accountId  = accountId;
        const _categoryId = categoryId;
        const _status     = $('#categoryItemStatus').val() || 'ACTIVE';

        const $itemModal = $('#categoryItemModal');
        $itemModal.removeClass('fade');
        $itemModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Assign Category',
                message:     'Are you sure you want to assign this category to the selected account?',
                confirmText: 'Yes, Assign',
                onConfirm: function () {
                    function runItemUpdate(extra) {
                        const pdata = {
                            id: _itemId,
                            account_id: _accountId,
                            category_id: _categoryId,
                            cat_item_status: _status
                        };
                        if (extra && extra.confirm_reassign_category) {
                            pdata.confirm_reassign_category = 1;
                        }
                        $.ajax({
                            url: '../../index.php?controller=category&action=updateCategoryItem',
                            method: 'POST',
                            data: pdata,
                            dataType: 'json'
                        }).done(function (response) {
                            const res = parseJsonResponse(response);
                            if (res.status === 'confirm' && res.data && res.data.type === 'reassign_category') {
                                showConfirm({
                                    title:       'Change assignment?',
                                    message:     res.message || 'This account already has a category.',
                                    confirmText: 'Yes, reassign',
                                    onConfirm: function () {
                                        runItemUpdate({ confirm_reassign_category: 1 });
                                    }
                                });
                                return;
                            }
                            if (res.status === 'success') {
                                showToast('success', res.message);
                                $('#categoryItemForm')[0].reset();
                                $('#categoryItemId').val('');
                                if (categoryItemTable) categoryItemTable.ajax.reload(null, false);
                                updateUncategorizedCount();
                            } else {
                                showToast('error', res.message || 'Failed to update category item.');
                            }
                        }).fail(function () {
                            showToast('error', 'Failed to update category item.');
                        });
                    }
                    runItemUpdate(null);
                }
            });
        });
        $itemModal.modal('hide');
    });

    resetCategoryForm();
    loadCategoryDataTable();
    loadCategoryItemDataTable();
    updateUncategorizedCount();
    initCategorySelect();
});