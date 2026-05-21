<?php
include_once __DIR__ . '/../layout/header.php';
$userAccessLevel = (int)($_SESSION['user']['access_level'] ?? 3);
$showCostCenter  = in_array($userAccessLevel, [1, 2, 4], true);
$canExportPayrollReport = AccessControl::canExportPayrollReport($_SESSION['user'] ?? []);

/** Email / notification deep link (?plt=...) — verified server-side, passed to JS as comma-separated IDs */
$prPltSummaryIds = '';
if (!empty($_GET['plt']) && is_string($_GET['plt'])) {
    require_once __DIR__ . '/../../core/PayrollLinkToken.php';
    $verified = PayrollLinkToken::verify($_GET['plt']);
    if (is_array($verified) && $verified !== []) {
        $prPltSummaryIds = implode(',', $verified);
    }
}
?>

<style>
  /* ── Info tiles ──────────────────────────────────────────────────────── */
  .pu-info-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:.75rem; margin-bottom:1.25rem; }
  .pu-info-tile { background:rgba(67,89,113,.04); border:1px solid rgba(67,89,113,.08); border-radius:.375rem; padding:.875rem 1rem; }
  .pu-info-label { font-size:.6875rem; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:#a1acb8; margin-bottom:.25rem; }
  .pu-info-value { font-size:.875rem; font-weight:600; color:#566a7f; }

  /* ── Empty state ─────────────────────────────────────────────────────── */
  .pu-empty-state { text-align:center; padding:3.5rem 1rem; }
  .pu-empty-icon  { font-size:3rem; color:#c7cde0; display:block; margin-bottom:.75rem; }
  .pu-empty-title { font-size:.9375rem; font-weight:600; color:#566a7f; margin-bottom:.25rem; }
  .pu-empty-sub   { font-size:.8125rem; color:#a1acb8; }

  /* ── Action strip (bottom of view) ──────────────────────────────────── */
  .pu-action-strip { display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap; padding:1rem 1.25rem; background:rgba(105,108,255,.06); border:1px solid rgba(105,108,255,.2); border-radius:.375rem; margin-top:1.25rem; }
  .pu-action-strip .info-text { font-size:.8125rem; color:#566a7f; }
  .pu-action-strip .info-text strong { color:#696cff; }

  /* ── Accordion ───────────────────────────────────────────────────────── */
  .pu-cat-section { border:1px solid rgba(67,89,113,.1); border-radius:.375rem; margin-bottom:.625rem; overflow:hidden; }
  .pu-cat-section:last-of-type { margin-bottom:0; }
  .pu-cat-header { display:flex; align-items:center; justify-content:space-between; padding:.5rem .75rem; cursor:pointer; user-select:none; transition:background .15s; gap:.5rem; }
  .pu-cat-header:hover { background:rgba(67,89,113,.04); }
  .pu-cat-header-left { display:flex; align-items:center; gap:.5rem; }
  .pu-cat-dot { width:7px; height:7px; border-radius:50%; flex-shrink:0; }
  .pu-cat-title { font-size:.6875rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; }
  .pu-cat-chevron { display:inline-block; font-size:.75rem; color:#a1acb8; line-height:1; transition:transform .22s; }
  .pu-cat-section.open .pu-cat-chevron { transform:rotate(90deg); }
  .pu-cat-body { display:none; border-top:1px solid rgba(67,89,113,.08); }
  .pu-cat-section.open .pu-cat-body { display:block; }
  .pu-cat-items { width:100%; border-collapse:collapse; }
  .pu-cat-items td { padding:.4rem .75rem; font-size:.8125rem; color:#697a8d; border-bottom:1px solid rgba(67,89,113,.04); }
  .pu-cat-items tr:last-child td { border-bottom:none; }
  .pu-cat-items .item-val { text-align:right; font-family:monospace; font-weight:500; }
  .pu-cat-income    .pu-cat-dot{background:#28c76f}.pu-cat-income    .pu-cat-title{color:#1f9d57}.pu-cat-income    .pu-cat-header{background:rgba(40,199,111,.04)}.pu-cat-income    .item-val{color:#28c76f}
  .pu-cat-deduction .pu-cat-dot{background:#ff3e1d}.pu-cat-deduction .pu-cat-title{color:#cc3318}.pu-cat-deduction .pu-cat-header{background:rgba(255,62,29,.04)}.pu-cat-deduction .item-val{color:#ff3e1d}
  .pu-cat-benefit   .pu-cat-dot{background:#696cff}.pu-cat-benefit   .pu-cat-title{color:#5457e6}.pu-cat-benefit   .pu-cat-header{background:rgba(105,108,255,.04)}.pu-cat-benefit   .item-val{color:#696cff}
  .pu-grand-total { display:flex; align-items:center; justify-content:space-between; margin-top:.875rem; padding:.625rem .375rem .125rem; border-top:1.5px solid rgba(67,89,113,.15); }
  .pu-grand-total-label { font-size:.8125rem; font-weight:700; color:#566a7f; }
  .pu-grand-total-val   { font-size:.9375rem; font-weight:700; color:#696cff; font-family:monospace; }

  /* ── Filter off-canvas ───────────────────────────────────────────────── */
  #filterCanvas { width:380px; }
  @media (max-width:576px) { #filterCanvas { width:100%; } }

  .pr-run-item { display:flex; align-items:flex-start; gap:.75rem; padding:.75rem 1rem; border:1px solid rgba(67,89,113,.1); border-radius:.375rem; background:#fff; margin-bottom:.5rem; cursor:pointer; transition:border-color .15s,background .15s; }
  .pr-run-item:hover { border-color:rgba(105,108,255,.4); background:rgba(105,108,255,.03); }
  .pr-run-item.selected { border-color:#696cff; background:rgba(105,108,255,.06); }
  .pr-run-icon { width:2.25rem; height:2.25rem; border-radius:.375rem; background:rgba(105,108,255,.12); display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:1rem; color:#696cff; }
  .pr-run-main { flex:1; min-width:0; }
  .pr-run-company { font-size:.8125rem; font-weight:600; color:#566a7f; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .pr-run-meta    { font-size:.75rem; color:#a1acb8; margin-top:.125rem; }
  .pr-run-badge   { flex-shrink:0; }

  /* ── Preview table ───────────────────────────────────────────────────── */
  .preview-table-wrap { overflow-x:auto; }
  .preview-table { font-size:.72rem; white-space:nowrap; width:100%; border-collapse:collapse; }
  .preview-table thead tr:first-child th { background:#3e3f91; color:#fff; font-size:.65rem; font-weight:700; letter-spacing:.04em; text-align:center; padding:.4rem .5rem; border-right:1px solid rgba(255,255,255,.15); position:sticky; top:0; z-index:2; }
  .preview-table thead tr:last-child th { background:#f8f8fb; color:#566a7f; font-size:.65rem; font-weight:700; padding:.35rem .5rem; border-bottom:2px solid rgba(67,89,113,.12); border-right:1px solid rgba(67,89,113,.08); text-align:center; position:sticky; top:28px; z-index:2; }
  .preview-table tbody td { padding:.35rem .5rem; color:#697a8d; border-bottom:1px solid rgba(67,89,113,.06); border-right:1px solid rgba(67,89,113,.06); text-align:center; }
  .preview-table tbody tr:hover td { background:rgba(105,108,255,.04); }
  .preview-table tbody tr.pr-row-header td { background:rgba(105,108,255,.05); font-weight:600; color:#3e3f91; }
  .preview-table tbody tr.pr-row-total  td { background:rgba(40,199,111,.06); font-weight:700; color:#1f9d57; border-top:2px solid rgba(40,199,111,.25); }
  .preview-table tbody tr.pr-group-sep  td { background:rgba(67,89,113,.06); color:#566a7f; font-size:.67rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; padding:.3rem .6rem; border-top:2px solid rgba(67,89,113,.15); }
  .td-blank { color:#c7cde0 !important; font-style:italic; }
  .td-num   { text-align:right !important; font-family:monospace; }
</style>

<script>
  const APP_SHOW_COST_CENTER = <?php echo $showCostCenter ? 'true' : 'false'; ?>;
  const APP_IS_SUPER_ADMIN   = <?php echo $userAccessLevel === 1 ? 'true' : 'false'; ?>;
  window.PR_PLT_SUMMARY_IDS = <?php echo json_encode($prPltSummaryIds, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS); ?>;
</script>

<div class="row">
  <div class="col-12">
    <div class="card">

      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h5 class="mb-0 fw-bold">Payroll Report</h5>
          <p class="mb-0 text-muted" style="font-size:.8125rem;">
            <?php echo $canExportPayrollReport
                ? 'View uploaded payroll data and generate reports'
                : 'View uploaded payroll data (download and GL preview are for accounting).'; ?>
          </p>
        </div>
        <button class="btn btn-primary" type="button" data-bs-toggle="offcanvas" data-bs-target="#filterCanvas">
          <i class="bx bx-filter-alt me-1"></i>Select Run
        </button>
      </div>

      <div class="card-body">

        <!-- Empty state -->
        <div id="emptyState" class="pu-empty-state">
          <i class="bx bx-file-find pu-empty-icon"></i>
          <p class="pu-empty-title">No payroll run selected</p>
          <p class="pu-empty-sub">Open <strong>Select Run</strong>, check one or more payroll runs, then click <strong>View selected runs</strong>. Use the <strong>Payroll run</strong> dropdown above the tables to switch runs (like Payroll Upload). Click a row to load that run only.</p>
        </div>

        <!-- Loading state -->
        <div id="loadingState" class="d-none text-center py-5">
          <i class="bx bx-loader-alt bx-spin text-primary" style="font-size:2rem;"></i>
          <p class="text-muted mt-2" style="font-size:.875rem;">Loading payroll data…</p>
        </div>

        <!-- Data view (shown when a run is selected) -->
        <div id="dataView" class="d-none">
          <?php if ($showCostCenter): ?>
          <input type="hidden" id="prCompanyCodeId" value="">
          <?php endif; ?>
          <div id="prSoftRefreshIndicator" class="d-none text-primary small mb-2" style="font-size:.8125rem;">
            <i class="bx bx-loader-alt bx-spin me-1"></i>Updating from maintenance…
          </div>

          <!-- Switch run — above info tiles (multiple selections only; same pattern as Payroll Upload) -->
          <div id="runSelectorWrap" class="d-none mb-3 d-flex align-items-center gap-2 flex-wrap">
            <span class="text-muted mb-0" style="font-size:.8125rem;font-weight:600;">Payroll run</span>
            <select class="form-select form-select-sm" id="runSelector" aria-label="Switch payroll run" style="max-width:420px;"></select>
          </div>

          <!-- Info tiles -->
          <div class="pu-info-grid">
            <div class="pu-info-tile"><div class="pu-info-label">Company</div><div class="pu-info-value" id="infoCompany">—</div></div>
            <div class="pu-info-tile"><div class="pu-info-label">Month &amp; Period</div><div class="pu-info-value" id="infoMonthPeriod">—</div></div>
            <div class="pu-info-tile"><div class="pu-info-label">Period Cover</div><div class="pu-info-value" id="infoPeriodCover">—</div></div>
            <div class="pu-info-tile"><div class="pu-info-label">Classification</div><div class="pu-info-value" id="infoClass">—</div></div>
            <div class="pu-info-tile"><div class="pu-info-label">Run Type</div><div class="pu-info-value" id="infoRunType">—</div></div>
          </div>

          <?php if ($showCostCenter): ?>
          <div id="prCostCenterBanner" class="alert alert-warning d-none mb-3 py-2" role="alert" style="font-size:.8125rem;">
            <i class="bx bx-info-circle me-1"></i>
            <span id="prCostCenterBannerText"></span>
            <button type="button" class="btn btn-link btn-sm p-0 align-baseline alert-link" id="prCostCenterAddBtn">Add cost center</button>
            <span class="text-muted mx-1">·</span>
            <button type="button" class="btn btn-sm btn-outline-dark ms-1" id="prCostCenterRefreshBtn" title="Re-check cost centers from maintenance">
              <i class="bx bx-refresh me-1"></i>Refresh
            </button>
          </div>
          <?php endif; ?>

          <!-- Tabs -->
          <ul class="nav nav-tabs" id="payrollSheetTabs" role="tablist">
            <li class="nav-item">
              <button class="nav-link active" id="tab-register-btn" data-bs-toggle="tab" data-bs-target="#tab-register" type="button">
                <i class="bx bx-table me-1"></i>Payroll Register
              </button>
            </li>
            <li class="nav-item">
              <button class="nav-link" id="tab-deductions-btn" data-bs-toggle="tab" data-bs-target="#tab-deductions" type="button">
                <i class="bx bx-receipt me-1"></i>Deduction Register
              </button>
            </li>
          </ul>

          <div class="tab-content border border-top-0 rounded-bottom mb-0">
            <!-- Payroll Register -->
            <div class="tab-pane fade show active" id="tab-register">
              <div class="table-responsive">
                <table id="registerTable" class="table table-hover table-bordered align-middle mb-0" style="font-size:.875rem;width:100%;">
                  <thead class="table-light">
                    <tr>
                      <th style="width:36px;"></th>
                      <th>Department</th>
                      <?php if ($showCostCenter): ?><th>Cost Center</th><?php endif; ?>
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
            <!-- Deduction Register -->
            <div class="tab-pane fade" id="tab-deductions">
              <div class="table-responsive">
                <table id="deductionTable" class="table table-hover table-bordered align-middle mb-0" style="font-size:.875rem;width:100%;">
                  <thead class="table-light">
                    <tr>
                      <th style="width:36px;"></th>
                      <th>Employee ID</th>
                      <!-- <th>Name</th> -->
                      <th class="text-end">Total Deductions</th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- Action strip -->
          <div class="pu-action-strip">
            <p class="info-text mb-0">
              <i class="bx bx-check-circle text-success me-1"></i>
              Viewing: <strong id="actionStripLabel">—</strong>
            </p>
            <div class="d-flex gap-2 flex-wrap">
              <?php if ($userAccessLevel === 1): ?>
              <button class="btn btn-outline-secondary btn-sm d-none" id="debugBtn">
                <i class="bx bx-bug me-1"></i>Debug Counter
              </button>
              <?php endif; ?>
              <?php if ($canExportPayrollReport): ?>
              <button class="btn btn-outline-primary" id="previewReportBtn">
                <i class="bx bx-show-alt me-1"></i>Preview Report
              </button>
              <button class="btn btn-success" id="downloadBtn">
                <i class="bx bx-download me-1"></i>Download
              </button>
              <?php else: ?>
              <?php endif; ?>
            </div>
          </div>

        </div><!-- /dataView -->

      </div><!-- /card-body -->
    </div><!-- /card -->
  </div>
</div>

<!-- ── Filter Off-canvas ─────────────────────────────────────────────────── -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="filterCanvas" aria-labelledby="filterCanvasLabel">

  <div class="offcanvas-header border-bottom">
    <div>
      <h5 class="offcanvas-title fw-bold mb-0" id="filterCanvasLabel">
        <i class="bx bx-filter-alt text-primary me-2"></i>Filter Payroll Runs
      </h5>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
  </div>

  <div class="offcanvas-body d-flex flex-column p-0" style="overflow:hidden;">

    <!-- Filters -->
    <div class="p-3 border-bottom bg-light" style="flex-shrink:0;">
      <div class="row g-2">
        <div class="col-6">
          <label class="form-label text-muted mb-1" style="font-size:.75rem;font-weight:600;">From</label>
          <input type="date" id="filterFrom" class="form-control form-control-sm">
        </div>
        <div class="col-6">
          <label class="form-label text-muted mb-1" style="font-size:.75rem;font-weight:600;">To</label>
          <input type="date" id="filterTo" class="form-control form-control-sm">
        </div>
        <div class="col-12" style="display:none;">
          <label class="form-label text-muted mb-1" style="font-size:.75rem;font-weight:600; ">Company</label>
          <select id="filterCompany" class="form-select form-select-sm">
            <option value="">All Companies</option>
          </select>
        </div>
        <div class="col-12" style="display:none;">
          <label class="form-label text-muted mb-1" style="font-size:.75rem;font-weight:600;">Classification</label>
          <select id="filterClass" class="form-select form-select-sm">
            <option value="">All Classifications</option>
          </select>
        </div>
        <div class="col-12 d-flex gap-2">
          <button class="btn btn-primary btn-sm flex-grow-1" id="applyFilterBtn">
            <i class="bx bx-search me-1"></i>Apply
          </button>
          <button class="btn btn-outline-secondary btn-sm" id="clearFilterBtn" title="Clear filters">
            <i class="bx bx-x"></i>
          </button>
        </div>
        <div class="col-12">
          <button type="button" class="btn btn-success btn-sm w-100" id="viewSelectedRunsBtn" title="Load checked runs into the main view">
            <i class="bx bx-show me-1"></i>View selected runs
          </button>
        </div>
      </div>
    </div>

    <!-- Results list -->
    <div style="flex:1;overflow-y:auto;padding:1rem;">
      <div id="filterResultsCount" class="text-muted mb-2" style="font-size:.75rem;font-weight:600;letter-spacing:.04em;text-transform:uppercase;"></div>
      <div id="filterResults">
        <div class="text-center py-4 text-muted" style="font-size:.8125rem;">
          <i class="bx bx-loader-alt bx-spin me-1"></i> Loading…
        </div>
      </div>
    </div>

  </div>
</div>

<!-- ── Preview Modal (accounting / admin only) ───────────────────────────── -->
<?php if ($canExportPayrollReport): ?>
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-fullscreen">
    <div class="modal-content">
      <div class="modal-header border-bottom-0 pb-0">
        <div>
          <h5 class="modal-title fw-bold mb-0"><i class="bx bx-show-alt text-primary me-2"></i>Report Preview</h5>
          <p class="text-muted mb-0" style="font-size:.8125rem;" id="previewModalMeta">—</p>
        </div>
        <div class="d-flex gap-2 ms-auto align-items-center">
          <button class="btn btn-success btn-sm" id="downloadFromModal" disabled>
            <i class="bx bx-download me-1"></i>Download Report
          </button>
          <button type="button" class="btn-close ms-2" data-bs-dismiss="modal"></button>
        </div>
      </div>
      <div class="px-4 pt-2">
        <ul class="nav nav-tabs" role="tablist">
          <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#previewGlTab" type="button">
              <i class="bx bx-file-blank me-1"></i>GL Report
              <span class="badge bg-label-primary ms-1" id="glRowCount">—</span>
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#previewAccrualTab" type="button">
              <i class="bx bx-receipt me-1"></i>Accrual
              <span class="badge bg-label-info ms-1" id="accrualRowCount">—</span>
            </button>
          </li>
        </ul>
      </div>
      <div class="modal-body p-0" style="overflow:hidden;">
        <div class="tab-content h-100">
          <div class="tab-pane fade show active h-100" id="previewGlTab" style="overflow:auto;">
            <div id="glLoading" class="text-center py-5"><i class="bx bx-loader-alt bx-spin text-primary" style="font-size:2rem;"></i><p class="text-muted mt-2">Generating GL Report…</p></div>
            <div id="glTableWrap" class="preview-table-wrap d-none">
              <table class="preview-table">
                <thead>
                  <tr><th class="grp-filled" colspan="11">Document Info</th><th class="grp-blank" colspan="7">Blank (reserved)</th><th class="grp-blank" colspan="10">Blank (reserved)</th></tr>
                  <tr><th>COUNTER</th><th>DOC DATE</th><th>POSTING DATE</th><th>DOC TYPE</th><th>PERIOD</th><th>CO CODE</th><th>CURRENCY</th><th>REFERENCE</th><th>DOC HEADER TEXT</th><th>ACCT TYPE</th><th>ACCOUNT</th><th>SPGL</th><th>AMT DC</th><th>TAX</th><th>PMT TERMS</th><th>BASE DATE</th><th>VAL DATE</th><th>PMT METHOD</th><th>COST CTR</th><th>PROFIT CTR</th><th>ASSIGNMENT</th><th>TEXT</th><th>REF 1</th><th>REF 2</th><th>REF 3</th><th>UOM</th><th>QTY</th><th>AMT LC</th></tr>
                </thead>
                <tbody id="glTableBody"></tbody>
              </table>
            </div>
          </div>
          <div class="tab-pane fade h-100" id="previewAccrualTab" style="overflow:auto;">
            <div id="accrualLoading" class="text-center py-5"><i class="bx bx-loader-alt bx-spin text-info" style="font-size:2rem;"></i><p class="text-muted mt-2">Generating Accrual…</p></div>
            <div id="accrualTableWrap" class="preview-table-wrap d-none">
              <table class="preview-table">
                <thead>
                  <tr><th class="grp-filled" colspan="11">Document Info</th><th class="grp-blank" colspan="7">Blank (reserved)</th><th class="grp-blank" colspan="10">Blank (reserved)</th></tr>
                  <tr><th>COUNTER</th><th>DOC DATE</th><th>POSTING DATE</th><th>DOC TYPE</th><th>PERIOD</th><th>CO CODE</th><th>CURRENCY</th><th>REFERENCE</th><th>DOC HEADER TEXT</th><th>ACCT TYPE</th><th>ACCOUNT</th><th>SPGL</th><th>AMT DC</th><th>TAX</th><th>PMT TERMS</th><th>BASE DATE</th><th>VAL DATE</th><th>PMT METHOD</th><th>COST CTR</th><th>PROFIT CTR</th><th>ASSIGNMENT</th><th>TEXT</th><th>REF 1</th><th>REF 2</th><th>REF 3</th><th>UOM</th><th>QTY</th><th>AMT LC</th></tr>
                </thead>
                <tbody id="accrualTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Debug Modal (Super Admin only) -->
<?php if ($userAccessLevel === 1): ?>
<div class="modal fade" id="debugModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold"><i class="bx bx-bug text-warning me-2"></i>Counter Debug Info</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="font-size:.8125rem;">
        <div id="debugContent"><div class="text-center py-4 text-muted"><i class="bx bx-loader-alt bx-spin me-1"></i> Loading…</div></div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($canExportPayrollReport): ?>
<!-- Hidden export form -->
<form id="exportForm" method="POST"
      action="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/index.php?controller=PayrollReport&action=exportCombined"
      style="display:none;">
  <input type="hidden" name="summary_ids" id="exportIds">
</form>
<?php endif; ?>

<?php if ($showCostCenter): ?>
<!-- Add Cost Center (same modal as maintenance; opened from banner / NOT FOUND cells) -->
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
                        <tbody id="addGridBody"></tbody>
                    </table>
                </div>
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
<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/maintenance/costcenter.js"></script>
<?php endif; ?>

<script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/payroll/payrollreport.js"></script>
<?php include_once __DIR__ . '/../layout/footer.php'; ?>
