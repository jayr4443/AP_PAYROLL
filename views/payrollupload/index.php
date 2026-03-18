<?php include_once '../layout/header.php'; ?>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="mb-0 fw-bold">Payroll Upload</h4>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadModal">
            <i class="bx bx-upload me-1"></i> Upload Payroll Files
        </button>
    </div>
    <div class="card-body">
        
        <!-- File Selector -->
        <div id="fileControlsSection" class="mb-4" style="display: none;">
            <label for="fileSelector" class="form-label fw-semibold small text-muted text-uppercase">Select Payroll File:</label>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <select class="form-select" id="fileSelector" style="max-width: 450px;">
                </select>
                <button type="button" class="btn btn-outline-danger" id="removeFileBtn">
                    <i class="bx bx-trash me-1"></i> Remove
                </button>
                <button type="button" class="btn btn-outline-secondary" id="clearAllBtn">
                    <i class="bx bx-x me-1"></i> Clear All
                </button>
                <span class="badge bg-primary rounded-pill" id="fileCountBadge">0 file(s)</span>
            </div>
        </div>

        <!-- Header Information Display -->
        <div id="payrollHeaderInfo" class="mb-4" style="display: none;">
            <div class="p-3 bg-light rounded border">
                <div class="row">
                    <div class="col-md-6">
                        <div class="row mb-3">
                            <div class="col-4 text-muted">Company:</div>
                            <div class="col-8 fw-bold" id="headerCompanyName">-</div>
                        </div>
                        <div class="row">
                            <div class="col-4 text-muted">Month and Period:</div>
                            <div class="col-8 fw-semibold" id="headerPeriodCover">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="row mb-3">
                            <div class="col-4 text-muted">Period:</div>
                            <div class="col-8 fw-semibold" id="headerPeriodNumber">-</div>
                        </div>
                        <div class="row">
                            <div class="col-4 text-muted">Payroll Run Type:</div>
                            <div class="col-8 fw-semibold" id="headerPayrollRunType">-</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Placeholder -->
        <div id="noFileMessage" class="text-center py-5">
            <i class="bx bx-cloud-upload text-muted" style="font-size: 4rem;"></i>
            <p class="text-muted mt-3">No payroll file uploaded yet. Click "Upload Payroll Files" to begin.</p>
        </div>

        <!-- DataTable Container -->
        <div id="payrollTableContainer" style="display: none;">
            <div class="table-responsive">
                <table id="payrollTable" class="table table-hover table-bordered">
                    <thead>
                        <tr>
                            <th style="width: 40px;"></th>
                            <th>Department</th>
                            <th>Cost Center</th>
                            <th>Manning</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Submit Section -->
        <div id="submitSection" class="mt-4 pt-3 border-top" style="display: none;">
            <div class="d-flex justify-content-between align-items-center">
                <span class="text-muted">Ready to process <strong id="totalFilesCount">0</strong> file(s)</span>
                <button type="button" class="btn btn-success btn-lg" id="submitAllBtn">
                    <i class="bx bx-check-circle me-1"></i> Submit for Processing
                </button>
            </div>
        </div>

    </div>
</div>

<!-- Upload Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Upload Payroll Files</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                
                <!-- Drag & Drop Zone -->
                <div id="dropZone" class="border border-2 border-dashed rounded p-5 text-center mb-3" 
                     style="border-color: #dee2e6; background: #f8f9fa; cursor: pointer;">
                    <i class="bx bx-cloud-upload text-primary" style="font-size: 3rem;"></i>
                    <h5 class="mt-3 mb-2">Drag & Drop Excel Files Here</h5>
                    <p class="text-muted mb-3">or click to browse</p>
                    <input type="file" id="fileInput" class="d-none" accept=".xlsx,.xls" multiple>
                    <button type="button" class="btn btn-outline-primary" id="browseBtn">
                        <i class="bx bx-folder-open me-1"></i> Browse Files
                    </button>
                </div>

                <!-- Upload Queue -->
                <div id="uploadQueue" class="mt-3" style="display: none;">
                    <h6 class="mb-3">Files to Upload:</h6>
                    <div id="fileList" class="list-group"></div>
                </div>

                <!-- Progress -->
                <div id="uploadProgressSection" class="mt-3" style="display: none;">
                    <div class="d-flex justify-content-between mb-1">
                        <span>Uploading...</span>
                        <span id="uploadProgressText">0%</span>
                    </div>
                    <div class="progress">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" 
                             style="width: 0%" id="uploadProgressBar"></div>
                    </div>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="uploadAllBtn" disabled>
                    <i class="bx bx-upload me-1"></i> Upload All
                </button>
            </div>
        </div>
    </div>
</div>

<script src="../../assets/js/payroll/payrollupload.js"></script>
<?php include_once '../layout/footer.php'; ?>