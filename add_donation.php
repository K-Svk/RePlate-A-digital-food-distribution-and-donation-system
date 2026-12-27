<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_role('donor');
$pageTitle = 'Add Food Donation — RePlate';
$pageScripts = ['assets/js/donations.js'];
require_once __DIR__ . '/includes/header.php';

$defaultPrep = date('Y-m-d\TH:i');
$defaultExp  = date('Y-m-d\TH:i', strtotime('+6 hours'));
?>

<section class="panel form-page-panel">
  <div class="page-head">
    <div>
      <h1>Add Food Donation</h1>
      <p>List surplus food safely so verified NGOs and recipients can collect it before expiry.</p>
    </div>
    <a href="<?= e(url('my_donations.php')) ?>" class="btn btn-outline btn-sm">My Donations</a>
  </div>

  <div id="donationFormFeedback" class="form-feedback" hidden></div>

  <form id="donationForm" method="POST" action="<?= e(url('api/donations_api.php')) ?>" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="action" value="create">

    <div class="form-grid-2">
      <div class="form-group">
        <label for="foodName">Food Item Name <span class="req">*</span></label>
        <input type="text" id="foodName" name="food_name" class="form-control" placeholder="e.g. Vegetable Biryani &amp; Raita Trays" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="foodCategory">Food Category <span class="req">*</span></label>
        <select id="foodCategory" name="category" class="form-control" required>
          <option value="">Select Category</option>
          <?php foreach (food_categories() as $cat): ?>
            <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="field-error"></small>
      </div>

      <div class="form-group form-span-2">
        <label for="foodDescription">Food Description &amp; Dietary Info <span class="req">*</span></label>
        <textarea id="foodDescription" name="description" class="form-control" rows="3" placeholder="Describe ingredients, vegetarian/non-veg status, packaging, allergens, etc." required></textarea>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="totalQuantity">Quantity Available <span class="req">*</span></label>
        <input type="number" id="totalQuantity" name="total_quantity" class="form-control" step="0.5" min="0.5" placeholder="e.g. 40" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="foodUnit">Unit of Measurement <span class="req">*</span></label>
        <select id="foodUnit" name="unit" class="form-control" required>
          <?php foreach (food_units() as $unit): ?>
            <option value="<?= e($unit) ?>"><?= e($unit) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="prepDatetime">Preparation Date &amp; Time <span class="req">*</span></label>
        <input type="datetime-local" id="prepDatetime" name="preparation_datetime" class="form-control" value="<?= e($defaultPrep) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="expiryDatetime">Expiry / Safe Consumption Deadline <span class="req">*</span></label>
        <input type="datetime-local" id="expiryDatetime" name="expiry_datetime" class="form-control" value="<?= e($defaultExp) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="storageConditions">Food Storage Conditions <span class="req">*</span></label>
        <input type="text" id="storageConditions" name="storage_conditions" class="form-control" placeholder="e.g. Kept hot above 60°C in sealed steel gastronorms" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="donorContact">Donor Contact Number <span class="req">*</span></label>
        <input type="tel" id="donorContact" name="donor_contact" class="form-control" value="<?= e($user['phone']) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="pickupCity">City / Locality <span class="req">*</span></label>
        <input type="text" id="pickupCity" name="city" class="form-control" value="<?= e($user['donor_city'] ?? '') ?>" placeholder="e.g. Bengaluru" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="foodImage">Food Image Upload (JPG, PNG, WEBP — Max 3MB)</label>
        <input type="file" id="foodImage" name="food_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
        <small class="field-error"></small>
      </div>

      <div class="form-group form-span-2">
        <label for="pickupAddress">Pickup Address &amp; Location Landmarks <span class="req">*</span></label>
        <textarea id="pickupAddress" name="pickup_address" class="form-control" rows="2" required><?= e($user['address']) ?></textarea>
        <small class="field-error"></small>
      </div>
    </div>

    <div id="imagePreviewWrap" class="image-preview-wrap" hidden>
      <img id="imagePreview" src="" alt="Food preview">
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary" id="submitDonationBtn">Publish Food Donation</button>
      <a href="<?= e(url('my_donations.php')) ?>" class="btn btn-outline">Cancel</a>
    </div>
  </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
