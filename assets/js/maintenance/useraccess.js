$(document).ready(function () {
    let userAccessTable;
    const rowCache = new Map();
    let userAccessOpeningForEdit = false;
    let uaSearchTimer = null;
    let uaSearchXHR = null;
    const UA_SEARCH_DEBOUNCE_MS = 280;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function populateAccessLevels(done) {
        $.ajax({
            url: '../../index.php?controller=UserAccess&action=getRoles',
            type: 'GET',
            dataType: 'json'
        })
            .done(function (resp) {
                const $sel = $('#uaAccessLevel');
                const placeholder = $sel.find('option[value=""]').first().clone();
                $sel.empty().append(placeholder.length ? placeholder : $('<option value="">-- Select Access Level --</option>'));
                if (resp && resp.status === 'success' && Array.isArray(resp.data)) {
                    resp.data.forEach(function (r) {
                        if (r && r.role_id != null) {
                            $sel.append(
                                $('<option></option>').attr('value', String(r.role_id)).text(r.role_name || '')
                            );
                        }
                    });
                }
                if (typeof done === 'function') {
                    done();
                }
            })
            .fail(function (xhr) {
                console.error('getRoles:', xhr.responseText);
                showToast('error', 'Failed to load access levels.');
                if (typeof done === 'function') {
                    done();
                }
            });
    }

    function fullName(row) {
        return [row.firstname || '', row.middlename || '', row.lastname || '']
            .filter(Boolean)
            .join(' ');
    }

    function resetModal() {
        if (uaSearchTimer) {
            clearTimeout(uaSearchTimer);
            uaSearchTimer = null;
        }
        if (uaSearchXHR) {
            uaSearchXHR.abort();
            uaSearchXHR = null;
        }
        $('#userAccessForm')[0].reset();
        $('#uaEmployeeId, #uaDeptId, #uaPosId').val('');
        $('#uaSearchKeyword').val('');
        $('#uaSearchResults').empty().addClass('d-none');
        $('#uaSelectedEmployeeCard').addClass('d-none');
        $('#uaSelectedEmployeeName').text('No employee selected');
        $('#uaSelectedEmployeeMeta').text('');
        $('#uaSearchSection').removeClass('d-none');
        $('#userAccessModalTitle').text('Assign User Access');
    }

    function clearEmployeeSearchResults() {
        if (uaSearchXHR) {
            uaSearchXHR.abort();
            uaSearchXHR = null;
        }
        $('#uaSearchResults').empty().addClass('d-none');
    }

    function runEmployeeSearch(keyword) {
        const kw = String(keyword || '').trim();
        if (kw === '') {
            clearEmployeeSearchResults();
            return;
        }

        if (uaSearchXHR) {
            uaSearchXHR.abort();
        }

        uaSearchXHR = $.ajax({
            url: '../../index.php?controller=UserAccess&action=searchEmployees',
            type: 'POST',
            data: { keyword: kw },
            dataType: 'json'
        }).done(function (resp) {
            if (!resp || resp.status !== 'success') {
                showToast('error', (resp && resp.message) ? resp.message : 'Employee search failed.');
                return;
            }

            renderSearchResults(Array.isArray(resp.data) ? resp.data : []);
        }).fail(function (xhr, status) {
            if (status === 'abort') {
                return;
            }
            console.error('AJAX Error:', xhr.responseText);
            showToast('error', 'Employee search failed.');
        }).always(function () {
            uaSearchXHR = null;
        });
    }

    function selectEmployee(row) {
        $('#uaEmployeeId').val(row.id || row.employee_id || '');
        $('#uaDeptId').val(row.deptid || '');
        $('#uaPosId').val(row.posid || '');
        $('#uaSelectedEmployeeName').text(fullName(row) || row.full_name || '');
        $('#uaSelectedEmployeeMeta').text(
            `Department: ${row.department || '-'} | Email: ${row.email || '-'}`
        );
        $('#uaSelectedEmployeeCard').removeClass('d-none');
        $('#uaSearchResults').addClass('d-none');

        if (row.access_level !== undefined && row.access_level !== null && row.access_level !== '') {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#uaAccessLevel'), row.access_level);
            } else {
                $('#uaAccessLevel').val(String(row.access_level));
            }
        }
        if (row.access_status != null) {
            if (typeof window.syncSelectValue === 'function') {
                window.syncSelectValue($('#uaAccessStatus'), row.access_status);
            } else {
                $('#uaAccessStatus').val(String(row.access_status));
            }
        }
    }

    function renderSearchResults(rows) {
        const $results = $('#uaSearchResults');
        $results.empty();

        if (!rows.length) {
            $results
                .removeClass('d-none')
                .append('<div class="list-group-item text-muted">No matching employees found.</div>');
            return;
        }

        rows.forEach(function (row) {
            // Super Admin is role_id 1 — still check != null for "no level" rows
            const label = row.access_level_label && row.access_level != null && row.access_level !== ''
                ? `Current: ${row.access_level_label}`
                : 'No access assigned yet';

            const itemHtml = `
                <button type="button" class="list-group-item list-group-item-action ua-search-item">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="fw-semibold">${escHtml(row.full_name || fullName(row))}</div>
                            <div class="small text-muted">
                                ${escHtml(row.empid || '')} | ${escHtml(row.department || '-')}
                            </div>
                            <div class="small text-muted">${escHtml(row.email || '-')}</div>
                        </div>
                        <span class="badge bg-label-primary">${escHtml(label)}</span>
                    </div>
                </button>
            `;

            const $item = $(itemHtml);
            $item.on('click', function () {
                selectEmployee(row);
            });
            $results.append($item);
        });

        $results.removeClass('d-none');
    }

    function loadDataTable() {
        rowCache.clear();

        if ($.fn.DataTable.isDataTable('#userAccessTable')) {
            $('#userAccessTable').DataTable().destroy();
        }

        userAccessTable = $('#userAccessTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            ajax: {
                url: '../../index.php?controller=UserAccess&action=getAll',
                type: 'POST',
                data: function (d) {
                    d.status_filter = $('#userAccessStatusFilter').val() || 'all';
                },
                error: function (xhr) {
                    console.error('AJAX Error:', xhr.responseText);
                    showToast('error', 'Failed to load user access records.');
                }
            },
            columns: [
                { data: 'empid', render: function (val) { return escHtml(val || ''); } },
                {
                    data: null,
                    render: function (data, type, row) {
                        return `<span class="fw-medium">${escHtml(fullName(row))}</span>`;
                    }
                },
                { data: 'department', render: function (val) { return escHtml(val || '-'); } },
                { data: 'email', render: function (val) { return escHtml(val || '-'); } },
                {
                    data: 'access_level_label',
                    render: function (val) {
                        return `<span class="badge bg-label-primary">${escHtml(val || 'No Access')}</span>`;
                    }
                },
                {
                    data: 'access_status',
                    render: function (val) {
                        const label = String(val) === '1' ? 'Active' : 'Inactive';
                        const klass = String(val) === '1' ? 'success' : 'secondary';
                        return `<span class="badge bg-label-${klass}">${label}</span>`;
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    render: function (data, type, row) {
                        if (type !== 'display') return '';
                        return `<button type="button" class="btn btn-sm btn-icon btn-outline-primary edit-user-access" title="Edit">
                            <i class="bx bx-edit-alt"></i>
                        </button>`;
                    }
                }
            ]
        });
    }

    populateAccessLevels(function () {
        loadDataTable();
    });

    $('#userAccessStatusFilter').on('change', function () {
        if (userAccessTable) {
            userAccessTable.ajax.reload(null, true);
        }
    });

    $('#userAccessModal').on('show.bs.modal', function () {
        if (userAccessOpeningForEdit) {
            userAccessOpeningForEdit = false;
            return;
        }
        resetModal();
    });

    $('#uaSearchKeyword').on('input', function () {
        const raw = $(this).val();
        const kw = raw.trim();

        if (uaSearchTimer) {
            clearTimeout(uaSearchTimer);
            uaSearchTimer = null;
        }

        if (kw === '') {
            clearEmployeeSearchResults();
            return;
        }

        uaSearchTimer = setTimeout(function () {
            uaSearchTimer = null;
            runEmployeeSearch(raw);
        }, UA_SEARCH_DEBOUNCE_MS);
    });

    $('#uaSearchKeyword').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
        }
    });

    $(document).on('click', '.edit-user-access', function () {
        const tr = $(this).closest('tr');
        const row = userAccessTable.row(tr).data();
        if (!row) {
            showToast('error', 'Unable to load selected access record.');
            return;
        }

        userAccessOpeningForEdit = true;
        resetModal();
        selectEmployee(row);
        if (row.access_level !== undefined && row.access_level !== null && row.access_level !== '') {
            $('#uaAccessLevel').val(String(row.access_level));
        }
        $('#uaAccessStatus').val(String(row.access_status ?? '1'));

        const $uaModal = $('#userAccessModal');
        $uaModal.off('shown.bs.modal.syncUa').one('shown.bs.modal.syncUa', function () {
            if (typeof window.syncSelectValue === 'function') {
                if (row.access_level !== undefined && row.access_level !== null && row.access_level !== '') {
                    window.syncSelectValue($('#uaAccessLevel'), row.access_level);
                }
                window.syncSelectValue($('#uaAccessStatus'), row.access_status ?? '1');
            }
        });

        $('#uaSearchSection').addClass('d-none');
        $('#userAccessModalTitle').text('Edit User Access');
        $uaModal.modal('show');
    });

    $('#userAccessForm').on('submit', function (e) {
        e.preventDefault();

        if (!$('#uaEmployeeId').val()) {
            showToast('error', 'Please search and select an employee first.');
            return;
        }

        if (!$('#uaAccessLevel').val()) {
            showToast('error', 'Please choose an access level.');
            return;
        }

        const $parentModal = $('#userAccessModal');
        const serialized = $('#userAccessForm').serialize();

        $parentModal.removeClass('fade');
        $parentModal.off('hidden.bs.modal.confirm').one('hidden.bs.modal.confirm', function () {
            $(this).addClass('fade');
            showConfirm({
                title:       'Save User Access',
                message:     'Are you sure you want to save this access assignment?',
                confirmText: 'Yes, Save',
                onConfirm: function () {
                    const $btn = $('#btnSaveUserAccess');
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                    $.ajax({
                        url: '../../index.php?controller=UserAccess&action=save',
                        type: 'POST',
                        data: serialized,
                        dataType: 'json'
                    }).done(function (resp) {
                        if (resp && resp.status === 'success') {
                            if (userAccessTable) {
                                userAccessTable.ajax.reload(null, false);
                            }
                            showToast('success', resp.message || 'User access saved successfully.');
                            return;
                        }
                        showToast('error', (resp && resp.message) ? resp.message : 'Failed to save user access.');
                    }).fail(function (xhr) {
                        console.error('AJAX Error:', xhr.responseText);
                        showToast('error', 'Failed to save user access.');
                    }).always(function () {
                        $btn.prop('disabled', false).html('<i class="bx bx-save me-1"></i>Save Access');
                    });
                }
            });
        });
        $parentModal.modal('hide');
    });
});
