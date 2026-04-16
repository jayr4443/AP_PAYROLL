<?php include_once __DIR__ . '/../layout/header.php'; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom px-4 py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm">
                    <span class="avatar-initial rounded bg-label-primary">
                        <i class="bx bx-history"></i>
                    </span>
                </span>
                <div>
                    <h5 class="mb-0 fw-bold">Audit Trail</h5>
                    <small class="text-muted">Activity logged from maintenance and user access changes</small>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="d-flex align-items-center gap-1">
                    <label for="auditDateFrom" class="small text-muted mb-0">From</label>
                    <input type="date" class="form-control form-control-sm" id="auditDateFrom" title="Filter from date" style="width: 142px;">
                </div>
                <div class="d-flex align-items-center gap-1">
                    <label for="auditDateTo" class="small text-muted mb-0">To</label>
                    <input type="date" class="form-control form-control-sm" id="auditDateTo" title="Filter to date" style="width: 142px;">
                </div>
                <div class="d-flex align-items-center gap-1">
                    <label for="auditActionFilter" class="small text-muted mb-0">Action</label>
                    <select class="form-select form-select-sm" id="auditActionFilter" style="min-width: 130px;">
                        <option value="all">All</option>
                        <option value="Add">Add</option>
                        <option value="Update">Update</option>
                    </select>
                </div>
                <div class="d-flex align-items-center gap-1">
                    <label for="auditTableFilter" class="small text-muted mb-0">Table</label>
                    <select class="form-select form-select-sm" id="auditTableFilter" style="min-width: 160px;">
                        <option value="">All tables</option>
                        <option value="tbl_user_access">tbl_user_access</option>
                        <option value="tbl_company_code">tbl_company_code</option>
                        <option value="tbl_cost_center">tbl_cost_center</option>
                        <option value="tbl_store">tbl_store</option>
                        <option value="tbl_counter">tbl_counter</option>
                        <option value="tbl_profit_center">tbl_profit_center</option>
                        <option value="tbl_gl_accounts">tbl_gl_accounts</option>
                        <option value="tbl_employee_codes">tbl_employee_codes</option>
                        <option value="tbl_category">tbl_category</option>
                        <option value="tbl_category_items">tbl_category_items</option>
                    </select>
                </div>
            </div>
        </div>
    </div>
    <div class="card-body px-4 pt-3 pb-4">
        <div class="table-responsive">
            <table id="auditTrailTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                    <tr>
                        <th style="width: 100px;">When</th>
                        <th style="min-width: 160px;">User</th>
                        <th style="width: 90px;">Action</th>
                        <th style="width: 140px;">Table</th>
                        <th style="width: 90px;">Record</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/maintenance/audittrail.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>
