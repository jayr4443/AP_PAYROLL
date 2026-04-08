<?php include_once __DIR__ . '/../layout/header.php'; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom px-4 py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm">
                    <span class="avatar-initial rounded bg-label-primary">
                        <i class="bx bx-shield-quarter"></i>
                    </span>
                </span>
                <div>
                    <h5 class="mb-0 fw-bold">User Access</h5>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <label for="userAccessStatusFilter" class="small text-muted mb-0">Status</label>
                    <select class="form-select form-select-sm" id="userAccessStatusFilter" style="min-width: 140px;">
                        <option value="all">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#userAccessModal">
                    <i class="bx bx-plus me-1"></i>Assign Access
                </button>
            </div>
        </div>
    </div>
    <div class="card-body px-4 pt-3 pb-4">
        <div class="table-responsive">
            <table id="userAccessTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                    <tr>
                        <th>Employee ID</th>
                        <th>Employee Name</th>
                        <th>Department</th>
                        <th>Email</th>
                        <th>Access</th>
                        <th>Status</th>
                        <th class="text-center" style="width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="userAccessModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title mb-0">Assign User Access</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="userAccessForm">
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="uaEmployeeId" name="employee_id">
                    <input type="hidden" id="uaDeptId" name="deptid">
                    <input type="hidden" id="uaPosId" name="posid">

                    <div class="mb-3">
                        <label for="uaSearchKeyword" class="form-label fw-semibold">Search Employee</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bx-search"></i></span>
                            <input type="text" class="form-control" id="uaSearchKeyword" placeholder="Start typing name, employee ID, or email" autocomplete="off">
                        </div>
                        <small class="text-muted">Results update as you type. Only approved department and position combinations will appear.</small>
                    </div>

                    <div class="list-group mb-3 d-none" id="uaSearchResults"></div>

                    <div class="border rounded-3 p-3 bg-light d-none" id="uaSelectedEmployeeCard">
                        <div class="fw-semibold mb-1" id="uaSelectedEmployeeName">No employee selected</div>
                        <div class="small text-muted" id="uaSelectedEmployeeMeta"></div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label for="uaAccessLevel" class="form-label fw-semibold">Access Level</label>
                            <select class="form-select" id="uaAccessLevel" name="access_level">
                                <option value="">-- Select Access Level --</option>
                                <option value="upload">Payroll (upload only)</option>
                                <option value="generate">Accounting (generate &amp; accrual)</option>
                                <option value="admin">Admin (all access except User Access)</option>
                                <option value="all">Super Admin (full access)</option>
                            </select>
                            <small class="text-muted d-block mt-1">Payroll is limited to payroll upload. Accounting adds reports and accrual. Admin includes master data and payroll tools but not this User Access screen. Super Admin may assign access to others.</small>
                        </div>
                        <div class="col-md-6">
                            <label for="uaAccessStatus" class="form-label fw-semibold">Status</label>
                            <select class="form-select" id="uaAccessStatus" name="access_status">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveUserAccess">
                        <i class="bx bx-save me-1"></i>Save Access
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/maintenance/useraccess.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>
