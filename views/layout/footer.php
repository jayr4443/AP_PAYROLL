</div>
          <!-- Content wrapper -->
        </div>
        <!-- / Layout page -->
      </div>

      <!-- Overlay -->
      <div class="layout-overlay layout-menu-toggle"></div>
    </div>
    <!-- / Layout wrapper -->

    <!-- Global Confirmation Modal -->
    <div class="modal fade" id="globalConfirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width:380px;" role="document">
            <div class="modal-content shadow-lg">
                <div class="modal-header border-bottom py-3">
                    <h6 class="modal-title fw-bold mb-0" id="globalConfirmTitle">Confirm Action</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <p class="mb-1" id="globalConfirmMessage">Are you sure you want to proceed?</p>
                    <p class="mb-0 small text-muted" id="globalConfirmSubMessage"></p>
                </div>
                <div class="modal-footer border-top bg-light py-2 px-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="globalConfirmBtn">Confirm</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Core JS -->
    <!-- build:js assets/vendor/js/core.js -->
    <!-- <script src="../../assets/vendor/libs/jquery/jquery.js"></script> -->
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/popper/popper.js"></script>
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/js/bootstrap.js"></script>
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>


    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/js/menu.js"></script>
    <!-- endbuild -->

    <!-- Vendors JS -->
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/vendor/libs/apex-charts/apexcharts.js"></script>

    <!-- Main JS -->
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/sneat/main.js"></script>
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/main.js"></script>
    <script src="<?php echo htmlspecialchars($appBasePath, ENT_QUOTES); ?>/assets/js/notifications.js"></script>

    <!-- Place this tag in your head or just before your close body tag. -->
    <!-- <script async defer src="https://buttons.github.io/buttons.js"></script> -->
    <script src="https://cdn.datatables.net/v/bs5/dt-2.3.5/rg-1.6.0/sc-2.4.3/sr-1.4.3/datatables.min.js" integrity="sha384-ahkLrhaNXURF4yKVFL1Q/Ko9j3M2NrW4/R18Y1Fi/lfcC+d9S234Z695OC8GCDmY" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
  </body>
</html>
