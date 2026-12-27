<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_role('donor');
$pdo = get_db_connection();
$donationId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? AND donor_id = ? LIMIT 1');
$stmt->execute([$donationId, (int)$user['user_id']]);
$don = $stmt->fetch();

if (!$don) {
    set_flash('error', 'Donation listing not found or you do not have permission to edit it.');
    header('Location: ' . url('my_donations.php'));
    exit;
}

if (in_array($don['status'], ['Completed', 'Removed'], true)) {
    set_flash('warning', 'Completed or removed donation listings cannot be modified.');
    header('Location: ' . url('my_donations.php'));
    exit;
}

$pageTitle = 'Edit Food Donation — RePlate';
$pageScripts = ['assets/js/donations.js'];
require_once __DIR__ . '/includes/header.php';

$prepVal = date('Y-m-d\TH:i', strtotime($don['preparation_datetime']));
$expVal  = date('Y-m-d\TH:i', strtotime($don['expiry_datetime']));
$allocated = (float)$don['total_quantity'] - (float)$don['remaining_quantity'];
?>

<section class="panel form-page-panel">
  <div class="page-head">
    <div>
      <h1>Edit Food Donation <span class="ref-tag"><?= e($don['reference_number']) ?></span></h1>
      <p>Update quantity, expiry window, or pickup instructions. Allocated so far: <strong><?= e(format_qty($allocated, $don['unit'])) ?></strong>.</p>
    </div>
    <a href="<?= e(url('my_donations.php')) ?>" class="btn btn-outline btn-sm">&larr; Back to My Donations</a>
  </div>

  <div id="donationFormFeedback" class="form-feedback" hidden></div>

  <form id="donationForm" method="POST" action="<?= e(url('api/donations_api.php')) ?>" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="donation_id" value="<?= (int)$don['donation_id'] ?>">

    <div class="form-grid-2">
      <div class="form-group">
        <label for="foodName">Food Item Name <span class="req">*</span></label>
        <input type="text" id="foodName" name="food_name" class="form-control" value="<?= e($don['food_name']) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="foodCategory">Food Category <span class="req">*</span></label>
        <select id="foodCategory" name="category" class="form-control" required>
          <?php foreach (food_categories() as $cat): ?>
            <option value="<?= e($cat) ?>" <?= $don['category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="field-error"></small>
      </div>

      <div class="form-group form-span-2">
        <label for="foodDescription">Food Description <span class="req">*</span></label>
        <textarea id="foodDescription" name="description" class="form-control" rows="3" required><?= e($don['description']) ?></textarea>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="totalQuantity">Total Quantity (Min <?= e(format_qty(max(0.5, $allocated))) ?>) <span class="req">*</span></label>
        <input type="number" id="totalQuantity" name="total_quantity" class="form-control" step="0.5" min="<?= e(max(0.5, $allocated)) ?>" value="<?= e((string)(float)$don['total_quantity']) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="foodUnit">Unit of Measurement <span class="req">*</span></label>
        <select id="foodUnit" name="unit" class="form-control" required>
          <?php foreach (food_units() as $unit): ?>
            <option value="<?= e($unit) ?>" <?= $don['unit'] === $unit ? 'selected' : '' ?>><?= e($unit) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="prepDatetime">Preparation Date &amp; Time <span class="req">*</span></label>
        <input type="datetime-local" id="prepDatetime" name="preparation_datetime" class="form-control" value="<?= e($prepVal) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="expiryDatetime">Expiry Date &amp; Time <span class="req">*</span></label>
        <input type="datetime-local" id="expiryDatetime" name="expiry_datetime" class="form-control" value="<?= e($expVal) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="storageConditions">Storage Conditions <span class="req">*</span></label>
        <input type="text" id="storageConditions" name="storage_conditions" class="form-control" value="<?= e($don['storage_conditions']) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="donorContact">Donor Contact <span class="req">*</span></label>
        <input type="tel" id="donorContact" name="donor_contact" class="form-control" value="<?= e($don['donor_contact']) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="pickupCity">City <span class="req">*</span></label>
        <input type="text" id="pickupCity" name="city" class="form-control" value="<?= e($don['city']) ?>" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="foodImage">Replace Food Image (optional)</label>
        <input type="file" id="foodImage" name="food_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
        <small class="field-error"></small>
      </div>

      <div class="form-group form-span-2">
        <label for="pickupAddress">Pickup Address <span class="req">*</span></label>
        <textarea id="pickupAddress" name="pickup_address" class="form-control" rows="2" required><?= e($don['pickup_address']) ?></textarea>
        <small class="field-error"></small>
      </div>
    </div>

    <div id="imagePreviewWrap" class="image-preview-wrap">
      <img id="imagePreview" src="<?= e(donation_image_url($don['image_path'])) ?>" alt="Current food image">
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary" id="submitDonationBtn">Save Changes</button>
      <a href="<?= e(url('my_donations.php')) ?>" class="btn btn-outline">Cancel</a>
    </div>
  </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
