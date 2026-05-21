<?php include_once __DIR__ . '/../layout/header.php'; ?>

<style>
  /* â”€â”€ Step bar (reused from payrollupload) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */
  .pr-step-bar { display: flex; border-radius: .375rem; overflow: hidden; border: 1px solid rgba(67,89,113,.08); background: #fff; margin-bottom: 1.5rem; }
  .pr-step { flex: 1; display: flex; align-items: center; gap: .75rem; padding: .875rem 1.25rem; position: relative; transition: background .15s; }
  .pr-step:not(:last-child)::after { content: ''; position: absolute; right: 0; top: 15%; height: 70%; width: 1px; background: rgba(67,89,113,.08); }
  .pr-step.active { background: rgba(105,108,255,.06); }
  .pr-step.done   { background: rgba(40,199,111,.04); }
  .pr-step-num {
    width: 2rem; height: 2rem; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: .75rem; font-weight: 600; flex-shrink: 0;
    background: rgba(67,89,113,.08); color: #697a8d;
    transition: background .15s, color .15s;
  }
  .pr-step.active .pr-step-num { background: #696cff; color: #fff; }
  .pr-step.done   .pr-step-num { background: #28c76f; color: #fff; }
  .pr-step-title { font-size: .75rem; font-weight: 600; color: #566a7f; line-height: 1; }
  .pr-step.active .pr-step-title { color: #696cff; }
  .pr-step.done   .pr-step-title { color: #28c76f; }
  .pr-step-desc  { font-size: .6875rem; color: #a1acb8; margin-top: .125rem; line-height: 1; }

  /* â”€â”€ Selection strip â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */
  .pr-action-strip {
    display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
    padding: .875rem 1.25rem;
    background: rgba(105,108,255,.05);
    border: 1px solid rgba(105,108,255,.18);
    border-radius: .375rem;
    margin-top: 1rem;
  }
  .pr-action-strip .sel-text { font-size: .8125rem; color: #566a7f; }
  .pr-action-strip .sel-text strong { color: #696cff; }

  /* â”€â”€ Preview section â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */
  #previewSection { display: none; }
  .pr-preview-header {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: .75rem;
    margin-bottom: 1rem;
  }
  .pr-preview-meta { font-size: .8125rem; color: #a1acb8; }

  /* â”€â”€ Column groups in preview table â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */
  .preview-table-wrap { overflow-x: auto; border-radius: .375rem; }
  #previewTable { font-size: .75rem; white-space: nowrap; width: 100%; border-collapse: collapse; }
  #previewTable thead tr:first-child th {
    background: #3e3f91; color: #fff; font-size: .6875rem; font-weight: 700;
    letter-spacing: .04em; text-align: center; padding: .45rem .6rem;
    border-right: 1px solid rgba(255,255,255,.15);
  }
  #previewTable thead tr:first-child th.grp-filled  { background: #3e3f91; }
  #previewTable thead tr:first-child th.grp-blank    { background: #6c6f8e; }
  #previewTable thead tr:last-child th {
    background: #f8f8fb; color: #566a7f; font-size: .6875rem; font-weight: 700;
    padding: .4rem .6rem; border-bottom: 2px solid rgba(67,89,113,.12);
    border-right: 1px solid rgba(67,89,113,.08); text-align: center;
  }
  #previewTable tbody td {
    padding: .4rem .6rem; color: #697a8d;
    border-bottom: 1px solid rgba(67,89,113,.06);
    border-right: 1px solid rgba(67,89,113,.06);
    text-align: center;
  }
  #previewTable tbody tr:hover td { background: rgba(105,108,255,.04); }
  .td-blank { color: #c7cde0 !important; font-style: italic; font-size: .7rem; }

  /* â”€â”€ Empty state â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */
  .pr-empty { text-align: center; padding: 3rem 1rem; }
  .pr-empty-icon { font-size: 2.75rem; color: #c7cde0; display: block; margin-bottom: .625rem; }
  .pr-empty-title { font-size: .9rem; font-weight: 600; color: #566a7f; margin-bottom: .25rem; }
  .pr-empty-sub { font-size: .8125rem; color: #a1acb8; }

  /* â”€â”€ DataTable overrides â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */
  #summaryTable_wrapper .dataTables_filter input { font-size: .8125rem; }
  #summaryTable td, #summaryTable th { vertical-align: middle; }
  #summaryTable td.dt-select { text-align: center; width: 36px; }
</style>

<div class="row">
  <div class="col-12">

    <!-- â”€â”€ Step Tracker â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="pr-step-bar" id="stepTracker">
      <div class="pr-step active" id="step1">
        <div class="pr-step-num" id="stepNum1">
          <i class="bx bx-list-check" style="font-size:.875rem;"></i>
        </div>
        <div>
          <div class="pr-step-title">Select</div>
          <div class="pr-step-desc">Choose payroll runs</div>
        </div>
      </div>
      <div class="pr-step" id="step2">
        <div class="pr-step-num" id="stepNum2">2</div>
        <div>
          <div class="pr-step-title">Generate</div>
          <div class="pr-step-desc">Build accrual rows</div>
        </div>
      </div>
      <div class="pr-step" id="step3">
        <div class="pr-step-num" id="stepNum3">3</div>
        <div>
          <div class="pr-step-title">Export</div>
          <div class="pr-step-desc">Download Excel file</div>
        </div>
      </div>
    </div>

    <!-- â”€â”€ Card 1: Summary Selection â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h5 class="mb-0 fw-bold">Accrual Report Generation</h5>
          <p class="mb-0 text-muted" style="font-size:.8125rem;">Select one or more payroll runs to include in the accrual upload report</p>
        </div>
      </div>

      <div class="card-body">

        <!-- Summary DataTable -->
        <div class="table-responsive">
          <table id="summaryTable" class="table table-hover table-bordered align-middle"
                 style="font-size:.875rem; width:100%;">
            <thead class="table-light">
              <tr>
                <th class="text-center" style="width:36px;">
                  <input type="checkbox" id="selectAll" class="form-check-input mt-0" title="Select all">
                </th>
                <th>Company</th>
                <th>Month &amp; Period</th>
                <th>Period Cover</th>
                <th>Classification</th>
                <th>Run Type</th>
                <th>Uploaded At</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colspan="7" class="text-center py-4 text-muted">
                  <i class="bx bx-loader-alt bx-spin me-1"></i> Loadingâ€¦
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Action Strip -->
        <div class="pr-action-strip" id="actionStrip">
          <p class="sel-text mb-0">
            <i class="bx bx-checkbox-checked text-primary me-1"></i>
            <strong id="selCount">0</strong> record(s) selected
          </p>
          <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" id="previewUploadBtn" disabled
                    title="Preview uploaded source data for one selected summary">
              <i class="bx bx-show-alt me-1"></i>Preview Uploaded
            </button>
            <button class="btn btn-outline-secondary btn-sm d-none" id="debugBtn" disabled
                    title="Diagnose counter resolution for the first selected record">
              <i class="bx bx-bug me-1"></i>Debug Counter
            </button>
            <button class="btn btn-primary" id="generateBtn" disabled>
              <i class="bx bx-cog me-1"></i> Generate Accrual Report
            </button>
          </div>
        </div>

      </div><!-- /card-body -->
    </div><!-- /card 1 -->

    <!-- â”€â”€ Card 2: Accrual Report Preview â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="card mb-4" id="previewSection">
      <div class="card-header">
        <div class="pr-preview-header">
          <div>
            <h5 class="mb-0 fw-bold">Accrual Report Preview</h5>
            <p class="mb-0 pr-preview-meta" id="previewMeta">â€”</p>
          </div>
          <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-outline-secondary btn-sm" id="resetBtn">
              <i class="bx bx-reset me-1"></i>Reset
            </button>
            <button class="btn btn-success" id="exportBtn">
              <i class="bx bx-download me-1"></i>Export to Excel
            </button>
          </div>
        </div>
      </div>

      <div class="card-body p-0">

        <!-- Loading state -->
        <div id="previewLoading" class="pr-empty d-none">
          <i class="bx bx-loader-alt bx-spin pr-empty-icon text-primary"></i>
          <p class="pr-empty-title">Generating reportâ€¦</p>
          <p class="pr-empty-sub">This may take a moment.</p>
        </div>

        <!-- Empty result state -->
        <div id="previewEmpty" class="pr-empty d-none">
          <i class="bx bx-file-blank pr-empty-icon"></i>
          <p class="pr-empty-title">No rows generated</p>
          <p class="pr-empty-sub">The selected summaries did not produce any accrual rows.</p>
        </div>

        <!-- Table -->
        <div class="preview-table-wrap" id="previewTableWrap">
          <table id="previewTable">
            <thead>
              <!-- Group headers -->
              <tr>
                <th class="grp-filled" colspan="11">Document Info</th>
                <th class="grp-blank"  colspan="7">Blank (reserved)</th>
                <th class="grp-blank"  colspan="10">Blank (reserved)</th>
              </tr>
              <!-- Column headers -->
              <tr>
                <th>COUNTER</th>
                <th>DOC DATE</th>
                <th>POSTING DATE</th>
                <th>DOC TYPE</th>
                <th>PERIOD</th>
                <th>CO CODE</th>
                <th>CURRENCY</th>
                <th>REFERENCE</th>
                <th>DOC HEADER TEXT</th>
                <th>ACCOUNT TYPE</th>
                <th>ACCOUNT</th>
                <!-- blank group -->
                <th>SPGL IND.</th>
                <th>AMT IN DC</th>
                <th>TAX CODE</th>
                <th>PMT TERMS</th>
                <th>BASE DATE</th>
                <th>VALUE DATE</th>
                <th>PMT METHOD</th>
                <!-- blank group 2 -->
                <th>COST CTR</th>
                <th>PROFIT CTR</th>
                <th>ASSIGNMENT</th>
                <th>TEXT</th>
                <th>REF KEY 1</th>
                <th>REF KEY 2</th>
                <th>REF KEY 3</th>
                <th>BASE UOM</th>
                <th>QUANTITY</th>
                <th>AMT IN LC</th>
              </tr>
            </thead>
            <tbody id="previewBody"></tbody>
          </table>
        </div>

      </div><!-- /card-body -->
    </div><!-- /card 2 -->

  </div>
</div>

<!-- Debug Modal -->
<div class="modal fade" id="debugModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold">
          <i class="bx bx-bug text-warning me-2"></i>Counter Debug Info
        </h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="font-size:.8125rem;">
        <div id="debugContent">
          <div class="text-center py-4 text-muted">
            <i class="bx bx-loader-alt bx-spin me-1"></i> Loadingâ€¦
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Uploaded Source Preview Modal -->
<div class="modal fade" id="uploadedPreviewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold"><i class="bx bx-show-alt text-primary me-2"></i>Uploaded Report Preview</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="uploadedPreviewLoading" class="text-center text-muted py-4">
          <i class="bx bx-loader-alt bx-spin me-1"></i> Loading uploaded data...
        </div>

        <div id="uploadedPreviewContent" class="d-none">
          <div class="row g-2 mb-3">
            <div class="col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Company</small><strong id="upCompany">—</strong></div></div>
            <div class="col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Month & Period</small><strong id="upMonthPeriod">—</strong></div></div>
            <div class="col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Period Cover</small><strong id="upPeriodCover">—</strong></div></div>
            <div class="col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Classification</small><strong id="upClass">—</strong></div></div>
            <div class="col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Run Type</small><strong id="upRunType">—</strong></div></div>
          </div>

          <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#upRegTab" type="button">Payroll Register</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#upDedTab" type="button">Deduction Register</button></li>
          </ul>

          <div class="tab-content">
            <div class="tab-pane fade show active" id="upRegTab">
              <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle">
                  <thead class="table-light">
                    <tr><th>Department</th><th>Cost Center</th><th class="text-center">Manning</th><th class="text-end">Gross Income</th><th class="text-end">Total Deductions</th><th class="text-end">Net Pay</th></tr>
                  </thead>
                  <tbody id="uploadedRegisterBody"></tbody>
                </table>
              </div>
            </div>
            <div class="tab-pane fade" id="upDedTab">
              <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle">
                  <thead class="table-light">
                    <tr><th>Employee ID</th><th>Name</th><th class="text-end">Total Deductions</th><th>Items</th></tr>
                  </thead>
                  <tbody id="uploadedDeductionBody"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Hidden export form (triggers file download) -->
<form id="exportForm" method="POST"
      action="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=Accrual&action=exportReport"
      style="display:none;">
  <input type="hidden" name="summary_ids" id="exportIds">
</form>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/payroll/accrual.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>

