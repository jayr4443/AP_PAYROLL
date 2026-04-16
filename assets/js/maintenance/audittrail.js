$(document).ready(function () {
    let auditTrailTable;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatWhen(val) {
        if (!val) {
            return '—';
        }
        return escHtml(String(val).replace('T', ' '));
    }

    function loadAuditTrailTable() {
        if ($.fn.DataTable.isDataTable('#auditTrailTable')) {
            $('#auditTrailTable').DataTable().destroy();
        }

        auditTrailTable = $('#auditTrailTable').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            stateSave: true,
            pageLength: 25,
            ajax: {
                url: '../../index.php?controller=Audittrail&action=getAll',
                type: 'POST',
                data: function (d) {
                    d.action_filter = $('#auditActionFilter').val() || 'all';
                    d.table_filter = $('#auditTableFilter').val() || '';
                    d.date_from = $('#auditDateFrom').val() || '';
                    d.date_to = $('#auditDateTo').val() || '';
                },
                error: function (xhr) {
                    console.error('AJAX Error:', xhr.responseText);
                    showToast('error', 'Failed to load audit trail.');
                }
            },
            columns: [
                { data: 'created_at', render: function (v) { return `<span class="text-nowrap small">${formatWhen(v)}</span>`; } },
                {
                    data: 'user_name',
                    render: function (v, type, row) {
                        const name = (v && String(v).trim()) ? String(v).trim() : '';
                        if (name) {
                            return `<span class="small">${escHtml(name)}</span>`;
                        }
                        const uid = row.user_id;
                        if (uid !== null && uid !== undefined && uid !== '') {
                            return `<span class="small text-muted">#${escHtml(String(uid))}</span>`;
                        }
                        return '<span class="text-muted">—</span>';
                    }
                },
                { data: 'action', render: function (v) { return `<span class="badge bg-label-secondary">${escHtml(v || '')}</span>`; } },
                { data: 'table_name', render: function (v) { return `<code class="small">${escHtml(v || '')}</code>`; } },
                { data: 'record_id', className: 'text-muted', render: function (v) { return v !== null && v !== '' ? escHtml(String(v)) : '—'; } },
                {
                    data: 'details',
                    render: function (v) {
                        const t = escHtml(v || '');
                        return `<div class="small text-break" style="max-width: 560px;">${t}</div>`;
                    }
                }
            ]
        });
    }

    loadAuditTrailTable();

    $('#auditActionFilter, #auditTableFilter').on('change', function () {
        if (auditTrailTable) {
            auditTrailTable.ajax.reload(null, true);
        }
    });

    $('#auditDateFrom, #auditDateTo').on('change', function () {
        if (auditTrailTable) {
            auditTrailTable.ajax.reload(null, true);
        }
    });
});
