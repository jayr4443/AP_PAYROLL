<?php include_once __DIR__ . '/../layout/header.php'; ?>

<!-- Main Table Card -->
<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom px-4 py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm">
                    <span class="avatar-initial rounded bg-label-primary">
                        <i class="bx bx-buildings"></i>
                    </span>
                </span>
                <div>
                    <h5 class="mb-0 fw-bold">Counter</h5>
                    <small class="text-muted">Manage counter list</small>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <label for="statusFilter" class="small text-muted mb-0">Status</label>
                    <select class="form-select form-select-sm" id="statusFilter" style="min-width: 140px;">
                        <option value="all">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnExport">
                    <i class="bx bx-export me-1"></i>Export CSV
                </button>
                <button type="button" class="btn btn-sm btn-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#counterModal">
                    <i class="bx bx-plus me-1"></i>Add Counter
                </button>
            </div>
        </div>
    </div>
    <div class="card-body px-4 pt-3 pb-4">
        <div class="table-responsive">
            <table id="counterTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                    <tr>
                        <th>Counter Code</th>
                        <th>Counter Name</th>
                        <th>Company Code</th>
                        <th class="text-center" style="width:100px">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>


<!-- ══════════════════════════════════════
     ADD MODAL  — inline Excel-like grid
══════════════════════════════════════ -->
<div class="modal fade" id="counterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">

            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="avatar avatar-sm">
                        <span class="avatar-initial rounded bg-label-success">
                            <i class="bx bx-plus"></i>
                        </span>
                    </span>
                    <div>
                        <h5 class="modal-title mb-0">Add Counter</h5>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body px-4 py-3">

                <!-- Toolbar -->
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnAddRow">
                            <i class="bx bx-plus me-1"></i>Add Row
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnClearAll">
                            <i class="bx bx-trash me-1"></i>Clear
                        </button>
                    </div>
                    <span class="badge bg-label-secondary" id="gridRowCount">1 row</span>
                </div>

                <!-- Excel-like Grid -->
                <div class="gp-grid-wrap">
                    <table class="gp-grid" id="addGrid">
                        <thead>
                            <tr>
                                <th class="gp-grid-th-num"></th>
                                <th class="gp-grid-th">Counter Code <span class="text-danger">*</span></th>
                                <th class="gp-grid-th">Counter Name <span class="text-danger">*</span></th>
                                <th class="gp-grid-th">Company Code <span class="text-danger">*</span></th>
                                <th class="gp-grid-th-del"></th>
                            </tr>
                        </thead>
                        <tbody id="addGridBody">
                            <!-- rows injected by JS -->
                        </tbody>
                    </table>
                </div>

                <!-- Error -->
                <div class="alert alert-danger d-flex align-items-center gap-2 mt-3 mb-0 py-2 d-none" id="gridError">
                    <i class="bx bx-error-circle fs-5"></i>
                    <span id="gridErrorMsg"></span>
                </div>

            </div>

            <div class="modal-footer border-top bg-light">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="bx bx-x me-1"></i>Cancel
                </button>
                <button type="button" class="btn btn-primary" id="btnSaveGrid">
                    <i class="bx bx-save me-1"></i>
                    <span id="saveGridText">Save</span>
                </button>
            </div>

        </div>
    </div>
</div>


<!-- ══════════════════════════════════════
     EDIT MODAL  — simple form (unchanged)
══════════════════════════════════════ -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">

            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="avatar avatar-sm">
                        <span class="avatar-initial rounded bg-label-warning">
                            <i class="bx bx-edit-alt"></i>
                        </span>
                    </span>
                    <div>
                        <h5 class="modal-title mb-0">Edit Counter</h5>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="editForm">
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="editId" name="counter_id">

                    <div class="mb-3">
                        <label for="editCode" class="form-label fw-semibold">
                            Counter Code <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bx-hash"></i></span>
                            <input type="text" class="form-control text-uppercase"
                                   id="editCode" name="counter_code"
                                   placeholder="e.g. 1090000010"
                                   autocomplete="off" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="editName" class="form-label fw-semibold">
                            Counter Name <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bx-buildings"></i></span>
                            <input type="text" class="form-control"
                                   id="editName" name="counter_name"
                                   autocomplete="off" required>
                        </div>
                    </div>

                    <div class="mb-1">
                        <label for="editCompanyCode" class="form-label fw-semibold">
                            Company Code <span class="text-danger">*</span>
                        </label>
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bx bx-buildings"></i></span>
                            <select class="form-select" id="editCompanyCode" name="company_code_id" required>
                                <option value="">— Select Company Code —</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-1">
                        <label for="editStatus" class="form-label fw-semibold">
                            Status <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bx-toggle-left"></i></span>
                            <select class="form-select" id="editStatus" name="counter_status">
                                <option value="">— Select Status —</option>
                                <option value="ACTIVE">Active</option>
                                <option value="INACTIVE">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="bx bx-x me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" id="btnEditSave">
                        <i class="bx bx-save me-1"></i>Update
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/maintenance/counter.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>