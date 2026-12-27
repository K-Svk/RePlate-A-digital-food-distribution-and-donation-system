<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: ' . url('index.php'));
    exit;
}

$pageTitle = 'User Registration — RePlate';
$pageScripts = ['assets/js/auth.js'];
require_once __DIR__ . '/includes/header.php';
?>

<section class="panel form-page-panel">
  <div class="page-head">
    <h1>Create a RePlate Account</h1>
    <p>Join as a Food Donor, NGO / Charitable Organisation, or Recipient to help eliminate food waste.</p>
  </div>

  <div id="registerFeedback" class="form-feedback" hidden></div>

  <form id="registerForm" method="POST" action="<?= e(url('api/auth_action.php')) ?>" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="action" value="register">

    <div class="form-grid-2">
      <div class="form-group">
        <label for="userType">Account Type <span class="req">*</span></label>
        <select id="userType" name="user_type" class="form-control" required>
          <option value="donor">Food Donor (Restaurant, Hotel, Supermarket, Event, Individual)</option>
          <option value="ngo">NGO / Charitable Organisation</option>
          <option value="recipient">Individual / Community Recipient</option>
        </select>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="fullName">Full Name / Contact Person Name <span class="req">*</span></label>
        <input type="text" id="fullName" name="full_name" class="form-control" placeholder="e.g. Aarav Mehta or Green Bistro" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="regEmail">Email ID <span class="req">*</span></label>
        <input type="email" id="regEmail" name="email" class="form-control" placeholder="name@organisation.org" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="regPhone">Mobile Number <span class="req">*</span></label>
        <input type="tel" id="regPhone" name="phone" class="form-control" placeholder="+91 9876543210" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="regCity">City / Area <span class="req">*</span></label>
        <input type="text" id="regCity" name="city" class="form-control" placeholder="e.g. Bengaluru" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="regAddress">Complete Address <span class="req">*</span></label>
        <input type="text" id="regAddress" name="address" class="form-control" placeholder="Street, Building, Landmark, PIN" required>
        <small class="field-error"></small>
      </div>
    </div>

    <!-- Conditional Donor Fields -->
    <div id="donorSection" class="conditional-box">
      <h3>Donor Organisation Details</h3>
      <div class="form-grid-2">
        <div class="form-group">
          <label for="donorCategory">Donor Category <span class="req">*</span></label>
          <select id="donorCategory" name="donor_category" class="form-control">
            <option value="restaurant">Restaurant / Cafe</option>
            <option value="hotel">Hotel / Catering</option>
            <option value="supermarket">Supermarket / Grocery</option>
            <option value="event_organiser">Event Organiser</option>
            <option value="individual">Individual Donor</option>
          </select>
        </div>
        <div class="form-group">
          <label for="donorOrgName">Business / Venue Name (if applicable)</label>
          <input type="text" id="donorOrgName" name="organisation_name" class="form-control" placeholder="e.g. Green Leaf Banquet Hall">
        </div>
      </div>
    </div>

    <!-- Conditional NGO Fields -->
    <div id="ngoSection" class="conditional-box" hidden>
      <h3>NGO / Charitable Organisation Verification</h3>
      <p class="text-muted">NGOs require administrator verification before requesting surplus food.</p>
      <div class="form-grid-2">
        <div class="form-group">
          <label for="ngoOrgName">Organisation Name <span class="req">*</span></label>
          <input type="text" id="ngoOrgName" name="organisation_name" class="form-control" placeholder="e.g. HopePlate Foundation">
          <small class="field-error"></small>
        </div>
        <div class="form-group">
          <label for="ngoOrgType">Organisation Type</label>
          <select id="ngoOrgType" name="organisation_type" class="form-control">
            <option value="ngo">Registered NGO</option>
            <option value="charity">Charitable Trust</option>
            <option value="shelter">Homeless / Night Shelter</option>
            <option value="community_kitchen">Community Kitchen</option>
          </select>
        </div>
        <div class="form-group">
          <label for="ngoRegNumber">Registration / Trust Number <span class="req">*</span></label>
          <input type="text" id="ngoRegNumber" name="registration_number" class="form-control" placeholder="e.g. NGO-KA-2021-4892">
          <small class="field-error"></small>
        </div>
        <div class="form-group">
          <label for="ngoCapacity">Daily Serving Capacity (Meals)</label>
          <input type="number" id="ngoCapacity" name="serving_capacity" class="form-control" min="1" placeholder="e.g. 250">
        </div>
        <div class="form-group form-span-2">
          <label for="verificationDoc">Verification Document (PDF, JPG, PNG — Max 5MB) <span class="req">*</span></label>
          <input type="file" id="verificationDoc" name="verification_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
          <small class="field-error"></small>
        </div>
      </div>
    </div>

    <div class="form-grid-2">
      <div class="form-group">
        <label for="regPassword">Password <span class="req">*</span></label>
        <input type="password" id="regPassword" name="password" class="form-control" placeholder="Minimum 8 characters" required>
        <small class="field-error"></small>
      </div>
      <div class="form-group">
        <label for="regConfirmPassword">Confirm Password <span class="req">*</span></label>
        <input type="password" id="regConfirmPassword" name="confirm_password" class="form-control" placeholder="Re-enter password" required>
        <small class="field-error"></small>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary" id="registerSubmitBtn">Create Account</button>
      <a href="<?= e(url('login.php')) ?>" class="btn btn-outline">Already registered? Sign In</a>
    </div>
  </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
