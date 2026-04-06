<?php include_once __DIR__ . '/../layout/header.php'; ?>

<style>
  /* ── Sneat-native overrides only ───────────────────────── */
  .pu-step-bar { display: flex; border-radius: .375rem; overflow: hidden; border: 1px solid rgba(67,89,113,.08); background: #fff; margin-bottom: 1.5rem; }
  .pu-step { flex: 1; display: flex; align-items: center; gap: .75rem; padding: .875rem 1.25rem; position: relative; transition: background .15s; }
  .pu-step:not(:last-child)::after { content: ''; position: absolute; right: 0; top: 15%; height: 70%; width: 1px; background: rgba(67,89,113,.08); }
  .pu-step.active { background: rgba(105,108,255,.06); }
  .pu-step.done  { background: rgba(40,199,111,.04); }
  .pu-step-num {
    width: 2rem; height: 2rem; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: .75rem; font-weight: 600; flex-shrink: 0;
    background: rgba(67,89,113,.08); color: #697a8d;
    transition: background .15s, color .15s;
  }
  .pu-step.active .pu-step-num { background: #696cff; color: #fff; }
  .pu-step.done  .pu-step-num { background: #28c76f; color: #fff; }
  .pu-step-title { font-size: .75rem; font-weight: 600; color: #566a7f; line-height: 1; }
  .pu-step.active .pu-step-title { color: #696cff; }
  .pu-step.done  .pu-step-title { color: #28c76f; }
  .pu-step-desc  { font-size: .6875rem; color: #a1acb8; margin-top: .125rem; line-height: 1; }

  .pu-info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: .75rem;
    margin-bottom: 1.25rem;
  }
  .pu-info-tile {
    background: rgba(67,89,113,.04);
    border: 1px solid rgba(67,89,113,.08);
    border-radius: .375rem;
    padding: .875rem 1rem;
  }
  .pu-info-label { font-size: .6875rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: #a1acb8; margin-bottom: .25rem; }
  .pu-info-value { font-size: .875rem; font-weight: 600; color: #566a7f; }

  .pu-empty-state { text-align: center; padding: 3.5rem 1rem; }
  .pu-empty-icon  { font-size: 3rem; color: #c7cde0; display: block; margin-bottom: .75rem; }
  .pu-empty-title { font-size: .9375rem; font-weight: 600; color: #566a7f; margin-bottom: .25rem; }
  .pu-empty-sub   { font-size: .8125rem; color: #a1acb8; }

  .pu-submit-strip {
    display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
    padding: 1rem 1.25rem;
    background: rgba(105,108,255,.06);
    border: 1px solid rgba(105,108,255,.2);
    border-radius: .375rem;
    margin-top: 1.25rem;
  }
  .pu-submit-strip .info-text { font-size: .8125rem; color: #566a7f; }
  .pu-submit-strip .info-text strong { color: #696cff; }

  .pu-drop-zone {
    border: 2px dashed rgba(67,89,113,.2);
    border-radius: .5rem;
    background: rgba(67,89,113,.02);
    padding: 2.5rem 1.5rem;
    text-align: center;
    cursor: pointer;
    transition: border-color .2s, background .2s;
  }
  .pu-drop-zone:hover, .pu-drop-zone.dragover {
    border-color: #696cff;
    background: rgba(105,108,255,.04);
  }
  .pu-drop-zone.drop-error {
    border-color: #ff3e1d !important;
    background: rgba(255,62,29,.05) !important;
    animation: pu-shake .35s ease;
  }
  .pu-drop-zone.drop-error .drop-icon,
  .pu-drop-zone.drop-error h6 { color: #ff3e1d !important; }
  @keyframes pu-shake {
    0%,100% { transform: translateX(0); }
    20%      { transform: translateX(-6px); }
    40%      { transform: translateX(6px); }
    60%      { transform: translateX(-4px); }
    80%      { transform: translateX(4px); }
  }
  .pu-drop-zone .drop-icon { font-size: 2.5rem; color: #696cff; display: block; margin-bottom: .75rem; }
  .pu-drop-zone h6 { font-weight: 600; color: #566a7f; margin-bottom: .25rem; }
  .pu-drop-zone .drop-sub { font-size: .8125rem; color: #a1acb8; margin-bottom: 1rem; }

  .pu-file-item {
    display: flex; align-items: center; gap: .75rem;
    padding: .75rem 1rem;
    border: 1px solid rgba(67,89,113,.1);
    border-radius: .375rem;
    background: #fff;
    margin-bottom: .5rem;
    transition: border-color .2s, background .2s;
  }
  .pu-file-item.border-danger {
    border-color: #ff3e1d !important;
    background: rgba(255,62,29,.04) !important;
  }
  .pu-file-item.border-success {
    border-color: #28c76f !important;
    background: rgba(40,199,111,.04) !important;
  }
  .pu-file-error-msg {
    font-size: .75rem;
    color: #ff3e1d;
    margin-top: .2rem;
    display: flex;
    align-items: center;
    gap: .25rem;
  }
  .pu-file-item-icon {
    width: 2.25rem; height: 2.25rem; border-radius: .375rem;
    background: rgba(40,199,111,.12);
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; font-size: .625rem; font-weight: 700;
    color: #28c76f; letter-spacing: .02em; font-family: monospace;
  }
  .pu-file-name  { font-size: .8125rem; font-weight: 500; color: #566a7f; flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .pu-file-size  { font-size: .75rem; color: #a1acb8; white-space: nowrap; font-family: monospace; }

  .pu-progress-track { height: 6px; background: rgba(67,89,113,.1); border-radius: 3px; overflow: hidden; }
  .pu-progress-fill  { height: 100%; background: linear-gradient(90deg, #696cff, #28c76f); border-radius: 3px; width: 0%; transition: width .3s ease; }

  /* Expand button */
  .pu-expand-btn {
    width: 1.5rem; height: 1.5rem;
    border: 1px solid rgba(67,89,113,.14);
    border-radius: .25rem; background: #fff;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; color: #a1acb8; transition: all .15s; padding: 0;
  }
  .pu-expand-btn:hover, .pu-expand-btn.open { background: rgba(105,108,255,.1); border-color: rgba(105,108,255,.35); color: #696cff; }
  .pu-expand-btn .bx { font-size: .875rem; transition: transform .2s; }
  .pu-expand-btn.open .bx { transform: rotate(90deg); }

  /* Accordion row */
  .pu-acc-row { display: none; }
  .pu-acc-row.show { display: table-row; }
  .pu-acc-row > td { padding: 0; border-bottom: 1px solid rgba(67,89,113,.1); }
  .pu-acc-panel { background: #fafafa; border-top: 1px solid rgba(67,89,113,.07); padding: 1rem 1.25rem 1rem 3rem; }

  /* Category sections — collapsible */
  .pu-cat-section { border: 1px solid rgba(67,89,113,.1); border-radius: .375rem; margin-bottom: .625rem; overflow: hidden; }
  .pu-cat-section:last-of-type { margin-bottom: 0; }

  .pu-cat-header { display: flex; align-items: center; justify-content: space-between; padding: .5rem .75rem; cursor: pointer; user-select: none; transition: background .15s; gap: .5rem; }
  .pu-cat-header:hover { background: rgba(67,89,113,.04); }
  .pu-cat-header-left { display: flex; align-items: center; gap: .5rem; }
  .pu-cat-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
  .pu-cat-title { font-size: .6875rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
  .pu-cat-count { font-size: .6875rem; color: #a1acb8; background: rgba(67,89,113,.08); border-radius: 20px; padding: .1rem .5rem; font-weight: 600; }
  .pu-cat-header-right { display: flex; align-items: center; gap: .625rem; }
  .pu-cat-subtotal { font-size: .75rem; font-family: monospace; font-weight: 700; }
  .pu-cat-chevron { display: inline-block; font-size: .75rem; color: #a1acb8; line-height: 1; transition: transform .22s; transform-origin: center; }
  .pu-cat-section.open .pu-cat-chevron { transform: rotate(90deg); }

  .pu-cat-body { display: none; border-top: 1px solid rgba(67,89,113,.08); }
  .pu-cat-section.open .pu-cat-body { display: block; }
  .pu-cat-items { width: 100%; border-collapse: collapse; }
  .pu-cat-items td { padding: .4rem .75rem; font-size: .8125rem; color: #697a8d; border-bottom: 1px solid rgba(67,89,113,.04); }
  .pu-cat-items tr:last-child td { border-bottom: none; }
  .pu-cat-items .item-val { text-align: right; font-family: monospace; font-weight: 500; }

  /* Color variants — extend with your DB category types */
  .pu-cat-income    .pu-cat-dot { background: #28c76f; } .pu-cat-income    .pu-cat-title { color: #1f9d57; } .pu-cat-income    .pu-cat-subtotal, .pu-cat-income    .item-val { color: #28c76f; } .pu-cat-income    .pu-cat-header { background: rgba(40,199,111,.04); }
  .pu-cat-deduction .pu-cat-dot { background: #ff3e1d; } .pu-cat-deduction .pu-cat-title { color: #cc3318; } .pu-cat-deduction .pu-cat-subtotal, .pu-cat-deduction .item-val { color: #ff3e1d; } .pu-cat-deduction .pu-cat-header { background: rgba(255,62,29,.04); }
  .pu-cat-benefit   .pu-cat-dot { background: #696cff; } .pu-cat-benefit   .pu-cat-title { color: #5457e6; } .pu-cat-benefit   .pu-cat-subtotal, .pu-cat-benefit   .item-val { color: #696cff; } .pu-cat-benefit   .pu-cat-header { background: rgba(105,108,255,.04); }
  .pu-cat-other     .pu-cat-dot { background: #ff9f43; } .pu-cat-other     .pu-cat-title { color: #cc7d2f; } .pu-cat-other     .pu-cat-subtotal, .pu-cat-other     .item-val { color: #ff9f43; } .pu-cat-other     .pu-cat-header { background: rgba(255,159,67,.04); }

  /* Grand total */
  .pu-grand-total { display: flex; align-items: center; justify-content: space-between; margin-top: .875rem; padding: .625rem .375rem .125rem; border-top: 1.5px solid rgba(67,89,113,.15); }
  .pu-grand-total-label { font-size: .8125rem; font-weight: 700; color: #566a7f; }
  .pu-grand-total-val { font-size: .9375rem; font-weight: 700; color: #696cff; font-family: monospace; }

</style>

<div class="row">
  <div class="col-12">

    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h5 class="mb-0 fw-bold">Payroll Upload</h5>
          <p class="mb-0 text-muted" style="font-size:.8125rem;">Import and validate payroll files before processing</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadModal">
          <i class="bx bx-upload me-1"></i> Upload Payroll Files
        </button>
      </div>

      <div class="card-body">

        <!-- Step Tracker -->
        <div class="pu-step-bar" id="stepTracker">
          <div class="pu-step active" id="step1">
            <div class="pu-step-num" id="stepNum1">
              <i class="bx bx-upload" style="font-size:.875rem;"></i>
            </div>
            <div>
              <div class="pu-step-title">Upload</div>
              <div class="pu-step-desc">Select Excel files</div>
            </div>
          </div>
          <div class="pu-step" id="step2">
            <div class="pu-step-num" id="stepNum2">2</div>
            <div>
              <div class="pu-step-title">Review</div>
              <div class="pu-step-desc">Verify parsed data</div>
            </div>
          </div>
          <div class="pu-step" id="step3">
            <div class="pu-step-num" id="stepNum3">3</div>
            <div>
              <div class="pu-step-title">Submit</div>
              <div class="pu-step-desc">Send for processing</div>
            </div>
          </div>
        </div>

        <!-- File Controls -->
        <div id="fileControlsSection" class="d-none mb-3">
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <label class="form-label fw-semibold text-uppercase text-muted mb-0"
                   style="font-size:.6875rem;letter-spacing:.04em;">Active file:</label>
            <select class="form-select form-select-sm" id="fileSelector" style="max-width:360px;"></select>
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
          <i class="bx bx-cloud-upload pu-empty-icon"></i>
          <p class="pu-empty-title">No payroll files loaded</p>
          <p class="pu-empty-sub">Upload one or more Excel files to begin parsing and review.</p>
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
                <table id="payrollTable" class="table table-hover table-bordered align-middle"
                       style="font-size:.875rem; width:100%;">
                  <thead class="table-light">
                    <tr>
                      <th style="width:36px;"></th>
                      <th>Department</th>
                      <th>Cost Center</th>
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
                <table id="deductionTable" class="table table-hover table-bordered align-middle"
                       style="font-size:.875rem; width:100%;">
                  <thead class="table-light">
                    <tr>
                      <th style="width:36px;"></th>
                      <th>Employee ID</th>
                      <th>Name</th>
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
            <button class="btn btn-outline-primary" id="sendTestMailBtn" data-test-email="<?php echo htmlspecialchars((string)($_ENV['MAIL_OVERRIDE_TO'] ?? getenv('MAIL_OVERRIDE_TO') ?: ''), ENT_QUOTES); ?>">
              <i class="bx bx-envelope me-1"></i>Send Test Email
            </button>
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

        <!-- Drop Zone -->
        <div class="pu-drop-zone" id="dropZone">
          <input type="file" id="fileInput" class="d-none" accept=".xlsx,.xls" multiple>
          <i class="bx bxs-cloud-upload drop-icon"></i>
          <h6>Drag &amp; drop Excel files here</h6>
          <p class="drop-sub">Accepts .xlsx and .xls formats &mdash; multiple files supported</p>
          <button type="button" class="btn btn-outline-primary btn-sm" id="browseBtn">
            <i class="bx bx-folder-open me-1"></i>Browse Files
          </button>
        </div>

        <!-- File Queue -->
        <div id="uploadQueue" class="d-none mt-3">
          <p class="fw-semibold text-muted text-uppercase mb-2"
             style="font-size:.6875rem;letter-spacing:.04em;">Queued Files</p>
          <div id="fileList"></div>
        </div>

        <!-- Progress -->
        <div id="uploadProgressSection" class="d-none mt-3">
          <div class="d-flex justify-content-between mb-1" style="font-size:.8125rem;">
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
