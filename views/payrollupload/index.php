<?php
$extraPageStylesheets = ['/assets/css/payroll/payrollupload-page.css'];
include_once __DIR__ . '/../layout/header.php';

$apPayrollXlsxReadable = (extension_loaded('zip') && class_exists('ZipArchive'))
    || (extension_loaded('zlib') && class_exists(\Shuchkin\SimpleXLSX::class));
?>

<div class="row">
  <div class="col-12">

    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h5 class="mb-0 fw-bold">Payroll Upload</h5>
          <p class="mb-0 text-muted pu-card-header-sub">Import and validate payroll files before processing</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadModal">
          <i class="bx bx-upload me-1"></i> Upload Payroll Files
        </button>
      </div>

      <div class="card-body">

        <?php if (!$apPayrollXlsxReadable): ?>
        <div class="alert alert-warning border-0 pu-payroll-server-notice mb-4" role="alert">
          <div class="d-flex gap-2 align-items-start">
            <i class="bx bx-error-circle fs-4 flex-shrink-0"></i>
            <div>
              <strong class="d-block mb-1">.xlsx uploads cannot run on this PHP build</strong>
              <p class="mb-2 small text-body">
                The app needs either the PHP <code>zip</code> extension or <code>zlib</code> (for the built-in .xlsx reader).
                Both appear missing or unavailable.
              </p>
              <p class="mb-0 small text-muted">
                Ask IT to enable <code>extension=zip</code> and/or <code>extension=zlib</code> in <code>php.ini</code>, then restart the web server.
              </p>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <!-- Shown when opening from notification (?summary_ids=) — saved runs in the system -->
        <div id="puSubmittedPanel" class="alert alert-success border-0 mb-4 d-none pu-submitted-panel" role="alert">
          <div class="d-flex align-items-start gap-2">
            <i class="bx bx-check-circle fs-4 text-success flex-shrink-0 mt-1"></i>
            <div class="flex-grow-1 overflow-hidden">
              <h6 class="alert-heading mb-2 fw-bold pu-submitted-heading">Submitted payroll in the system</h6>
              <p class="mb-2 text-muted pu-submitted-lead">These runs were saved from your recent submission. Upload new files below when ready.</p>
              <div class="table-responsive rounded border bg-white pu-submitted-table-wrap">
                <table class="table table-sm table-hover mb-0 pu-submitted-table">
                  <thead class="table-light pu-submitted-thead">
                    <tr>
                      <th class="text-start">Source file</th>
                      <th class="text-start">Company</th>
                      <th class="text-start">Month / period</th>
                      <th class="text-start">Classification</th>
                      <th class="text-start">Run type</th>
                      <th class="text-start">Saved at</th>
                    </tr>
                  </thead>
                  <tbody id="puSubmittedPanelBody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- File Controls -->
        <div id="fileControlsSection" class="d-none mb-3">
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <label class="form-label fw-semibold text-uppercase text-muted mb-0 pu-file-controls-label">Active file:</label>
            <select class="form-select form-select-sm pu-file-selector" id="fileSelector"></select>
            <span class="badge bg-label-primary rounded-pill" id="fileCountBadge">0 files</span>
            <div class="ms-auto d-flex gap-2">
              <button class="btn btn-sm btn-outline-danger" id="removeFileBtn">
                <i class="bx bx-trash me-1"></i>Remove
              </button>
              <button class="btn btn-sm btn-outline-secondary" id="clearAllBtn">
                <i class="bx bx-x me-1"></i>Clear All
              </button>
            </div>
          </div>
        </div>

        <!-- Payroll Header Info Tiles -->
        <div id="payrollHeaderInfo" class="d-none pu-info-grid">
          <div class="pu-info-tile">
            <div class="pu-info-label">Company</div>
            <div class="pu-info-value" id="headerCompanyName">—</div>
          </div>
          <div class="pu-info-tile">
            <div class="pu-info-label">Month &amp; Period</div>
            <div class="pu-info-value" id="headerMonthPeriod">—</div>
          </div>
          <div class="pu-info-tile">
            <div class="pu-info-label">Period Cover</div>
            <div class="pu-info-value" id="headerPeriodCover">—</div>
          </div>
          <div class="pu-info-tile">
            <div class="pu-info-label">Classification</div>
            <div class="pu-info-value" id="headerClassification">—</div>
          </div>
          <div class="pu-info-tile">
            <div class="pu-info-label">Run Type</div>
            <div class="pu-info-value" id="headerRunType">—</div>
          </div>
        </div>

        <!-- Empty State -->
        <div id="noFileMessage" class="pu-empty-state">
          <i class="bx bx-cloud-upload pu-empty-icon" id="puEmptyIcon"></i>
          <p class="pu-empty-title" id="puEmptyTitle">No payroll files loaded</p>
          <p class="pu-empty-sub mb-0 d-none" id="puEmptySub"></p>
        </div>

        <!-- Tabbed tables -->
        <div id="payrollTableContainer" class="d-none">

          <!-- Tab nav -->
          <ul class="nav nav-tabs mb-3" id="payrollSheetTabs" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active" id="tab-register-btn"
                      data-bs-toggle="tab" data-bs-target="#tab-register"
                      type="button" role="tab">
                <i class="bx bx-table me-1"></i> Payroll Register
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="tab-deductions-btn"
                      data-bs-toggle="tab" data-bs-target="#tab-deductions"
                      type="button" role="tab">
                <i class="bx bx-receipt me-1"></i> Deduction Register
              </button>
            </li>
          </ul>

          <div class="tab-content">

            <!-- Sheet 1: Payroll Register -->
            <div class="tab-pane fade show active" id="tab-register" role="tabpanel">
              <div class="table-responsive">
                <table id="payrollTable" class="table table-hover table-bordered align-middle pu-payroll-table">
                  <thead class="table-light">
                    <tr>
                      <th class="pu-table-expand-col"></th>
                      <th>Department</th>
                      <th class="text-center">Manning</th>
                      <th class="text-end">Gross Income</th>
                      <th class="text-end">Total Deductions</th>
                      <th class="text-end">Net Pay</th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>

            <!-- Sheet 2: Deduction Register -->
            <div class="tab-pane fade" id="tab-deductions" role="tabpanel">
              <div class="table-responsive">
                <table id="deductionTable" class="table table-hover table-bordered align-middle pu-payroll-table">
                  <thead class="table-light">
                    <tr>
                      <th class="pu-table-expand-col"></th>
                      <th>Employee ID</th>
                      <!-- <th>Name</th> -->
                      <th class="text-end">Total Deductions</th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>

          </div><!-- /tab-content -->
        </div><!-- /payrollTableContainer -->

        <!-- Submit Strip -->
        <div id="submitSection" class="d-none pu-submit-strip">
          <p class="info-text mb-0">
            <i class="bx bx-check-circle text-success me-1"></i>
            Ready to process <strong id="totalFilesCount">0</strong> file(s)
          </p>
          <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-success" id="submitAllBtn">
              <i class="bx bx-check-circle me-1"></i>Submit for Processing
            </button>
          </div>
        </div>

      </div><!-- /card-body -->
    </div><!-- /card -->

  </div>
</div>

<!-- Upload Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title fw-semibold">
          <i class="bx bx-upload text-primary me-2"></i>Upload Payroll Files
        </h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        <?php if (!$apPayrollXlsxReadable): ?>
        <div class="alert alert-warning border-0 pu-payroll-server-notice mb-3" role="alert">
          <div class="d-flex gap-2 align-items-start">
            <i class="bx bx-error-circle fs-5 flex-shrink-0"></i>
            <div class="small">
              <strong class="d-block mb-1">Server needs <code>zip</code> or <code>zlib</code> for .xlsx</strong>
              <span class="text-body">If uploads fail, ask IT to enable <code>extension=zip</code> (preferred) or ensure <code>zlib</code> is on.</span>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <!-- Drop Zone -->
        <div class="pu-drop-zone" id="dropZone">
          <input type="file" id="fileInput" class="d-none" accept=".xlsx,.xls" multiple>
          <i class="bx bxs-cloud-upload drop-icon"></i>
          <h6>Drag &amp; drop Excel files here</h6>
          <p class="drop-sub mb-1">Upload your files here</p>
          <button type="button" class="btn btn-outline-primary btn-sm" id="browseBtn">
            <i class="bx bx-folder-open me-1"></i>Browse Files
          </button>
        </div>

        <!-- File Queue -->
        <div id="uploadQueue" class="d-none mt-3">
          <p class="fw-semibold text-muted text-uppercase mb-2 pu-queue-section-label">Queued Files</p>
          <div id="fileList"></div>
        </div>

        <!-- Progress -->
        <div id="uploadProgressSection" class="d-none mt-3">
          <div class="d-flex justify-content-between mb-1 pu-upload-progress-meta">
            <span class="text-muted">
              <i class="bx bx-loader-alt bx-spin me-1 text-primary"></i>
              <span id="uploadProgressFile">Uploading…</span>
            </span>
            <span class="fw-semibold text-primary" id="uploadProgressText">0%</span>
          </div>
          <div class="pu-progress-track">
            <div class="pu-progress-fill" id="uploadProgressBar"></div>
          </div>
        </div>

      </div><!-- /modal-body -->

      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" id="uploadAllBtn" disabled>
          <i class="bx bx-upload me-1"></i>Upload All
        </button>
      </div>

    </div>
  </div>
</div>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/payroll/payrollupload.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>
