<?php include_once __DIR__ . '/../layout/header.php'; ?>

<div class="nav-align-top">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item">
                            <button type="button" class="nav-link active" role="tab"
                                data-bs-toggle="tab" data-bs-target="#tab-costcenter"
                                aria-controls="tab-costcenter" aria-selected="true">
                                <i class="bx bx-dollar-circle me-1"></i> Cost Center
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link" role="tab"
                                data-bs-toggle="tab" data-bs-target="#tab-store"
                                aria-controls="tab-store" aria-selected="false">
                                <i class="bx bx-store me-1"></i> Store
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content p-0 bg-transparent border-0 shadow-none">

                        <!-- COST CENTER TAB -->
                        <div class="tab-pane fade show active" id="tab-costcenter" role="tabpanel">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header border-bottom px-4 py-3">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="avatar avatar-sm">
                                                <span class="avatar-initial rounded bg-label-primary">
                                                    <i class="bx bx-dollar-circle"></i>
                                                </span>
                                            </span>
                                            <div>
                                                <h5 class="mb-0 fw-bold">Cost Centers</h5>
                                                <small class="text-muted">Manage cost center assignments</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <label for="ccStatusFilter" class="small text-muted mb-0">Status</label>
                                            <select id="ccStatusFilter" class="form-select form-select-sm" style="width:130px;">
                                                <option value="all">All</option>
                                                <option value="active">Active</option>
                                                <option value="inactive">Inactive</option>
                                            </select>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnExport">
                                                <i class="bx bx-export me-1"></i>Export CSV
                                            </button>
                                            <button type="button" class="btn btn-sm btn-primary"
                                                    data-bs-toggle="modal" data-bs-target="#addCostCenterModal">
                                                <i class="bx bx-plus me-1"></i> Add Cost Center
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body px-4">
                                    <div class="table-responsive">
                                        <table id="costCenterTable" class="table table-hover align-middle" style="width:100%">
                                            <thead>
                                                <tr>
                                                    <th>Cost Center</th>
                                                    <th>Department / Store</th>
                                                    <th>Type</th>
                                                    <th>Company</th>
                                                    <th class="text-center" style="width:80px;">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- STORE TAB -->
                        <div class="tab-pane fade" id="tab-store" role="tabpanel">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header border-bottom px-4 py-3">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="avatar avatar-sm">
                                                <span class="avatar-initial rounded bg-label-info">
                                                    <i class="bx bx-store"></i>
                                                </span>
                                            </span>
                                            <div>
                                                <h5 class="mb-0 fw-bold">Stores</h5>
                                                <small class="text-muted">Manage store list</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <label for="storeStatusFilter" class="small text-muted mb-0">Status</label>
                                            <select id="storeStatusFilter" class="form-select form-select-sm" style="width:130px;">
                                                <option value="all">All</option>
                                                <option value="active">Active</option>
                                                <option value="inactive">Inactive</option>
                                            </select>
                                            <button type="button" class="btn btn-sm btn-primary" id="addStoreBtn">
                                                <i class="bx bx-plus me-1"></i> Add Store
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body px-4">
                                    <div class="table-responsive">
                                        <table id="storeTable" class="table table-hover align-middle" style="width:100%">
                                            <thead>
                                                <tr>
                                                    <th>Store Name</th>
                                                    <th class="text-center" style="width:80px;">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div><!-- /tab-content -->
</div>


<!-- ADD COST CENTER MODAL -->
<div class="modal fade" id="addCostCenterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
        <div class="modal-content">

            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="avatar avatar-sm">
                        <span class="avatar-initial rounded bg-label-success">
                            <i class="bx bx-plus"></i>
                        </span>
                    </span>
                    <div>
                        <h5 class="modal-title mb-0">Add Cost Center</h5>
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
                                <th class="gp-grid-th">Cost Center Code <span class="text-danger">*</span></th>
                                <th class="gp-grid-th">Department / Store <span class="text-danger">*</span></th>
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


<!-- EDIT COST CENTER MODAL -->
<div class="modal fade" id="editCostCenterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">

            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="avatar avatar-sm">
                        <span class="avatar-initial rounded bg-label-warning">
                            <i class="bx bx-edit-alt"></i>
                        </span>
                    </span>
                    <div>
                        <h5 class="modal-title mb-0">Edit Cost Center</h5>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="editCostCenterForm">
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="editCcId" name="id">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="editCcCode" class="form-label fw-semibold">
                                Cost Center Code <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bx bx-hash"></i></span>
                                <input type="text" class="form-control text-uppercase"
                                       id="editCcCode" name="cost_center"
                                       maxlength="50" autocomplete="off" required>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="editDeptStore" class="form-label fw-semibold">
                                Department / Store <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bx bx-buildings"></i></span>
                                <select class="form-select" id="editDeptStore" name="dept_store" required>
                                    <option value="">— Select —</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="editCcCompany" class="form-label fw-semibold">
                                Company Code <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bx bx-briefcase"></i></span>
                                <select class="form-select" id="editCcCompany" name="company_code_id" required>
                                    <option value="">— Select —</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="editCcStatus" class="form-label fw-semibold">
                                Status <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bx bx-toggle-left"></i></span>
                                <select class="form-select" id="editCcStatus" name="center_status">
                                    <option value="ACTIVE">Active</option>
                                    <option value="INACTIVE">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="bx bx-x me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" id="btnEditCcSave">
                        <i class="bx bx-save me-1"></i>Update
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>


<!-- STORE ADD MODAL -->
<div class="modal fade" id="storeAddModal" tabindex="-1" aria-hidden="true">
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
                        <h5 class="modal-title mb-0">Add Store</h5>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body px-4 py-3">

                <!-- Toolbar -->
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="storeBtnAddRow">
                            <i class="bx bx-plus me-1"></i>Add Row
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="storeBtnClearAll">
                            <i class="bx bx-trash me-1"></i>Clear
                        </button>
                    </div>
                    <span class="badge bg-label-secondary" id="storeGridRowCount">1 row</span>
                </div>

                <!-- Excel-like Grid -->
                <div class="gp-grid-wrap">
                    <table class="gp-grid" id="storeAddGrid">
                        <thead>
                            <tr>
                                <th class="gp-grid-th-num"></th>
                                <th class="gp-grid-th">Store Name <span class="text-danger">*</span></th>
                                <th class="gp-grid-th-del"></th>
                            </tr>
                        </thead>
                        <tbody id="storeAddGridBody">
                            <!-- rows injected by JS -->
                        </tbody>
                    </table>
                </div>

                <!-- Error -->
                <div class="alert alert-danger d-flex align-items-center gap-2 mt-3 mb-0 py-2 d-none" id="storeGridError">
                    <i class="bx bx-error-circle fs-5"></i>
                    <span id="storeGridErrorMsg"></span>
                </div>

            </div>

            <div class="modal-footer border-top bg-light">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="bx bx-x me-1"></i>Cancel
                </button>
                <button type="button" class="btn btn-primary" id="storeBtnSaveGrid">
                    <i class="bx bx-save me-1"></i>
                    <span id="storeSaveGridText">Save</span>
                </button>
            </div>

        </div>
    </div>
</div>


<!-- STORE EDIT MODAL -->
<div class="modal fade" id="storeEditModal" tabindex="-1" aria-hidden="true">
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
                        <h5 class="modal-title mb-0">Edit Store</h5>
                        <small class="text-muted">Update the details below</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="storeEditForm">
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="editStoreId" name="id">

                    <div class="mb-3">
                        <label for="editStoreName" class="form-label fw-semibold">
                            Store Name <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bx-store"></i></span>
                            <input type="text" class="form-control"
                                   id="editStoreName" name="store_name"
                                   autocomplete="off" required>
                        </div>
                    </div>

                    <div class="mb-1">
                        <label for="editStoreStatus" class="form-label fw-semibold">
                            Status <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bx bx-toggle-left"></i></span>
                            <select class="form-select" id="editStoreStatus" name="store_status">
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
                    <button type="submit" class="btn btn-primary" id="btnStoreEditSave">
                        <i class="bx bx-save me-1"></i>Update
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>


<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/maintenance/costcenter.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>
