    </div><!-- /.container -->
  </main>

  <footer class="site-footer">
    <div class="container footer-grid">
      <div class="footer-brand">
        <div class="footer-title">
          <strong>RePlate</strong> — Food Waste &amp; Donation Management System
        </div>
        <p class="footer-desc">
          Connecting restaurants, hotels, supermarkets, event organisers, and individual donors with verified NGOs and recipients to reduce food wastage.
        </p>
      </div>
      <div class="footer-links">
        <h4>Platform</h4>
        <ul>
          <li><a href="<?= e(url('index.php')) ?>">Home / Dashboard</a></li>
          <li><a href="<?= e(url('donations.php')) ?>">Available Donations</a></li>
          <li><a href="<?= e(url('history.php')) ?>">Donation History &amp; Reports</a></li>
          <li><a href="<?= e(url('complaints.php')) ?>">Report an Issue</a></li>
        </ul>
      </div>
      <div class="footer-links">
        <h4>Account</h4>
        <ul>
          <?php if (is_logged_in()): ?>
            <li><a href="<?= e(url('profile.php')) ?>">My Profile</a></li>
            <li><a href="<?= e(url('tracking.php')) ?>">Collection Tracking</a></li>
            <li><a href="<?= e(url('logout.php')) ?>">Sign Out</a></li>
          <?php else: ?>
            <li><a href="<?= e(url('login.php')) ?>">Login</a></li>
            <li><a href="<?= e(url('register.php')) ?>">Register Donor / NGO</a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
    <div class="container footer-bottom">
      <span>&copy; <?= date('Y') ?> RePlate Food Rescue Platform. Built with HTML, CSS, JavaScript, jQuery, PHP &amp; MySQL.</span>
    </div>
  </footer>

  <!-- Toast Container -->
  <div id="toastContainer" class="toast-container" aria-live="polite"></div>

  <!-- Reusable Confirmation Modal -->
  <div id="confirmModal" class="modal-backdrop" hidden>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
      <div class="modal-header">
        <h3 id="confirmModalTitle">Confirm Action</h3>
        <button type="button" class="modal-close" id="confirmModalClose" aria-label="Close">&times;</button>
      </div>
      <div class="modal-body">
        <p id="confirmModalMessage">Are you sure you want to proceed?</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" id="confirmModalCancel">Cancel</button>
        <button type="button" class="btn btn-danger" id="confirmModalOk">Confirm</button>
      </div>
    </div>
  </div>

  <!-- jQuery & Chart.js -->
  <script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
  <script src="<?= e(url('assets/js/app.js')) ?>"></script>
  <?php if (!empty($pageScripts) && is_array($pageScripts)): ?>
    <?php foreach ($pageScripts as $scriptPath): ?>
      <script src="<?= e(url($scriptPath)) ?>"></script>
    <?php endforeach; ?>
  <?php endif; ?>
</body>
</html>
