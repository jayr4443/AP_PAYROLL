<?php include_once __DIR__ . '/../layout/header.php'; ?>

<div class="nav-align-top">
    <ul class="nav nav-tabs" role="tablist">
        <li class="nav-item">
            <button type="button" class="nav-link active" role="tab"
                data-bs-toggle="tab" data-bs-target="#tab-category-items"
                aria-controls="tab-category-items" aria-selected="true">
                <i class="bx bx-list-ul me-1"></i> Category Items
                <span id="uncategorizedBadge" class="badge bg-danger ms-1" style="display: none;">0</span>
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link" role="tab"
                data-bs-toggle="tab" data-bs-target="#tab-category"
                aria-controls="tab-category" aria-selected="false">
                <i class="bx bx-category me-1"></i> Category
            </button>
        </li>
    </ul>

    <div class="tab-content p-0 bg-transparent border-0 shadow-none">
        <!-- CATEGORY ITEMS TAB -->
        <div class="tab-pane fade show active" id="tab-category-items" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-header border-bottom px-4 py-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="avatar avatar-sm">
                                <span class="avatar-initial rounded bg-label-primary">
                                    <i class="bx bx-list-ul"></i>
                                </span>
                            </span>
                            <div>
                                <h5 class="mb-0 fw-bold">Category Items</h5>
                                <small class="text-muted">Assign categories to GL accounts</small>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-success" id="bulkAssignBtn" style="display: none;">
                                <i class="bx bx-check-double"></i> Bulk Assign
                                <span class="badge bg-white text-success ms-1">0</span>
                            </button>
                            <button type="button" class="btn btn-sm btn-primary" id="toggleUncategorizedFilter">
                                <i class="bx bx-filter-alt"></i> Show Uncategorized Only
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-body px-4">
                    <div class="table-responsive">
                        <table id="categoryItemTable" class="table table-hover align-middle" style="width:100%">
                            <thead>
                                <tr>
                                    <th class="text-center">
                                        <input type="checkbox" id="selectAllCheckbox" class="form-check-input">
                                    </th>
                                    <th>Account Name</th>
                                    <th>Category</th>
                                    <th>Assignment</th>
                                    <th class="text-center" style="width:80px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- CATEGORY TAB -->
        <div class="tab-pane fade" id="tab-category" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-header border-bottom px-4 py-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="avatar avatar-sm">
                                <span class="avatar-initial rounded bg-label-info">
                                    <i class="bx bx-category"></i>
                                </span>
                            </span>
                            <div>
                                <h5 class="mb-0 fw-bold">Categories</h5>
                                <small class="text-muted">Manage category list</small>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <label for="categoryStatusFilter" class="small text-muted mb-0">Status</label>
                            <select id="categoryStatusFilter" class="form-select form-select-sm" style="width:130px;">
                                <option value="all">All</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <button type="button" class="btn btn-sm btn-primary" id="addCategoryBtn" data-bs-toggle="modal" data-bs-target="#categoryModal">
                                <i class="bx bx-plus me-1"></i> Add Category
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-body px-4">
                    <div class="table-responsive">
                        <table id="categoryTable" class="table table-hover align-middle" style="width:100%">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th class="text-center" style="width:80px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Assign Modal -->
<div class="modal fade" id="bulkCategoryItemModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">

            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div>
                        <h5 class="modal-title mb-0">Assign Category</h5>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="bulkCategoryItemForm">
                <div class="modal-body px-4 py-3">
                    <div class="alert alert-warning d-flex align-items-center" role="alert">
                        <i class="bx bx-info-circle me-2"></i>
                        <div>This will assign the selected category to all checked items.</div>
                    </div>
                    <div class="mb-3">
                        <label for="bulkCategorySelect" class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                        <select class="form-select" id="bulkCategorySelect" name="category_id" required>
                            <option value="">-- Select Category --</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bx bx-check-double me-1"></i>Assign to Selected Items
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Single Category Item Modal -->
<div class="modal fade" id="categoryItemModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <h5 class="modal-title" id="categoryItemModalLabel">Assign Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="categoryItemForm">
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="categoryItemId" name="id">
                    <input type="hidden" id="accountIdHidden" name="account_id">
                    <div class="mb-3">
                        <label for="lineItem" class="form-label fw-semibold">Account Name</label>
                        <input type="text" class="form-control" id="lineItem" disabled>
                    </div>
                    <div class="mb-3">
                        <label for="categorySelect" class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                        <select class="form-select" id="categorySelect" name="category_id" required>
                            <option value="">-- Select Category --</option>
                        </select>
                    </div>
                    <div class="mb-3" id="categoryItemStatusDiv" style="display: none;">
                        <label for="categoryItemStatus" class="form-label fw-semibold">Status</label>
                        <select class="form-select" id="categoryItemStatus" name="status">
                            <option value="ACTIVE">ACTIVE</option>
                            <option value="INACTIVE">INACTIVE</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="categoryItemSubmitBtn">
                        <i class="bx bx-save me-1"></i>Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Category Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <h5 class="modal-title" id="categoryModalLabel">Add Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="categoryForm">
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="categoryId" name="id">

                    <!-- Add Mode: Grid -->
                    <div id="categoryAddGridSection">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="categoryBtnAddRow">
                                    <i class="bx bx-plus me-1"></i>Add Row
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" id="categoryBtnClearAll">
                                    <i class="bx bx-trash me-1"></i>Clear
                                </button>
                            </div>
                            <span class="badge bg-label-secondary" id="categoryGridRowCount">1 row</span>
                        </div>

                        <div class="gp-grid-wrap">
                            <table class="gp-grid" id="categoryAddGrid">
                                <thead>
                                    <tr>
                                        <th class="gp-grid-th-num"></th>
                                        <th class="gp-grid-th">Category Name <span class="text-danger">*</span></th>
                                        <th class="gp-grid-th-del"></th>
                                    </tr>
                                </thead>
                                <tbody id="categoryAddGridBody"></tbody>
                            </table>
                        </div>

                        <div class="alert alert-danger d-flex align-items-center gap-2 mt-3 mb-0 py-2 d-none" id="categoryGridError">
                            <i class="bx bx-error-circle fs-5"></i>
                            <span id="categoryGridErrorMsg"></span>
                        </div>
                    </div>

                    <!-- Edit Mode: Single value -->
                    <div id="categoryEditSection" style="display: none;">
                        <div class="mb-3">
                            <label for="categoryName" class="form-label">Category Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="categoryName" class="form-control" placeholder="Enter category name">
                        </div>
                    </div>

                    <div class="mb-3" id="categoryStatusDiv" style="display: none;">
                        <label for="categoryStatus" class="form-label">Status</label>
                        <select class="form-select" id="categoryStatus" name="status">
                            <option value="1">ACTIVE</option>
                            <option value="0">INACTIVE</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="categorySubmitBtn">
                        <i class="bx bx-save me-1"></i>Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/maintenance/category.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>