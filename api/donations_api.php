<?php
/**
 * Food Donations API: Filter/Search (GET) & Create/Update/Delete (POST)
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = get_db_connection();
sync_expired_donations($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q        = trim($_GET['q'] ?? '');
    $category = trim($_GET['category'] ?? '');
    $city     = trim($_GET['city'] ?? '');
    $minQty   = isset($_GET['min_qty']) && $_GET['min_qty'] !== '' ? (float)$_GET['min_qty'] : null;
    $expiry   = trim($_GET['expiry'] ?? 'all');
    $status   = trim($_GET['status'] ?? 'active');
    $sort     = trim($_GET['sort'] ?? 'newest');
    $mine     = isset($_GET['mine']) && $_GET['mine'] === '1';

    $where = ['1=1'];
    $params = [];

    if ($mine) {
        $user = require_role('donor');
        $where[] = 'fd.donor_id = ?';
        $params[] = (int)$user['user_id'];
    } else {
        if ($status === 'active') {
            $where[] = "fd.status IN ('Available', 'Requested', 'Partially Collected') AND fd.remaining_quantity > 0 AND fd.expiry_datetime > NOW()";
        } elseif ($status !== 'all' && $status !== '') {
            $where[] = 'fd.status = ?';
            $params[] = $status;
        } else {
            $where[] = "fd.status <> 'Removed'";
        }
    }

    if ($q !== '') {
        $where[] = '(fd.food_name LIKE ? OR fd.description LIKE ? OR fd.pickup_address LIKE ? OR fd.reference_number LIKE ? OR COALESCE(dp.organisation_name, u.full_name) LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    if ($category !== '' && $category !== 'all') {
        $where[] = 'fd.category = ?';
        $params[] = $category;
    }

    if ($city !== '') {
        $where[] = '(fd.city LIKE ? OR fd.pickup_address LIKE ?)';
        $cityLike = '%' . $city . '%';
        $params[] = $cityLike;
        $params[] = $cityLike;
    }

    if ($minQty !== null && $minQty > 0) {
        $where[] = 'fd.remaining_quantity >= ?';
        $params[] = $minQty;
    }

    if ($expiry === 'today') {
        $where[] = 'DATE(fd.expiry_datetime) = CURDATE() AND fd.expiry_datetime > NOW()';
    } elseif ($expiry === '24h') {
        $where[] = 'fd.expiry_datetime > NOW() AND fd.expiry_datetime <= DATE_ADD(NOW(), INTERVAL 24 HOUR)';
    } elseif ($expiry === '48h') {
        $where[] = 'fd.expiry_datetime > NOW() AND fd.expiry_datetime <= DATE_ADD(NOW(), INTERVAL 48 HOUR)';
    }

    $orderBy = match ($sort) {
        'expiry_soon' => 'fd.expiry_datetime ASC',
        'qty_desc'    => 'fd.remaining_quantity DESC',
        'qty_asc'     => 'fd.remaining_quantity ASC',
        default       => 'fd.created_at DESC',
    };

    $sql = "
        SELECT fd.*,
               u.full_name AS donor_name,
               dp.donor_category,
               dp.organisation_name AS donor_organisation
        FROM FoodDonations fd
        INNER JOIN Users u ON u.user_id = fd.donor_id
        LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY {$orderBy}
        LIMIT 100
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $items = array_map(static function (array $row): array {
        $donorDisplay = $row['donor_organisation'] ?: $row['donor_name'];
        return [
            'donation_id'          => (int)$row['donation_id'],
            'reference_number'     => $row['reference_number'],
            'food_name'            => $row['food_name'],
            'category'             => $row['category'],
            'description'          => $row['description'],
            'total_quantity'       => (float)$row['total_quantity'],
            'remaining_quantity'   => (float)$row['remaining_quantity'],
            'qty_display'          => format_qty($row['remaining_quantity'], $row['unit']),
            'total_qty_display'    => format_qty($row['total_quantity'], $row['unit']),
            'unit'                 => $row['unit'],
            'preparation_datetime' => format_datetime_display($row['preparation_datetime']),
            'expiry_datetime'      => format_datetime_display($row['expiry_datetime']),
            'time_remaining'       => time_remaining_label($row['expiry_datetime']),
            'storage_conditions'   => $row['storage_conditions'],
            'pickup_address'       => $row['pickup_address'],
            'city'                 => $row['city'],
            'donor_contact'        => $row['donor_contact'],
            'donor_display'        => $donorDisplay,
            'image_url'            => donation_image_url($row['image_path']),
            'status'               => $row['status'],
            'badge_class'          => status_badge_class($row['status']),
            'detail_url'           => url('donation_detail.php?id=' . (int)$row['donation_id']),
            'is_claimable'         => in_array($row['status'], ['Available', 'Requested', 'Partially Collected'], true)
                                      && (float)$row['remaining_quantity'] > 0
                                      && strtotime($row['expiry_datetime']) > time(),
        ];
    }, $rows);

    json_response(['success' => true, 'count' => count($items), 'donations' => $items]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!verify_csrf_token($csrf)) {
    json_response(['success' => false, 'message' => 'Invalid security token.'], 403);
}

$user = require_role('donor');
$donorId = (int)$user['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'create' || $action === 'update') {
    $foodName   = sanitize_text($_POST['food_name'] ?? '');
    $category   = trim($_POST['category'] ?? '');
    $desc       = sanitize_multiline($_POST['description'] ?? '');
    $qty        = isset($_POST['total_quantity']) ? (float)$_POST['total_quantity'] : 0;
    $unit       = sanitize_text($_POST['unit'] ?? '');
    $prepDt     = parse_datetime_input($_POST['preparation_datetime'] ?? '');
    $expDt      = parse_datetime_input($_POST['expiry_datetime'] ?? '');
    $storage    = sanitize_text($_POST['storage_conditions'] ?? '');
    $address    = sanitize_multiline($_POST['pickup_address'] ?? '');
    $city       = sanitize_text($_POST['city'] ?? '');
    $contact    = sanitize_text($_POST['donor_contact'] ?? '');

    if (mb_strlen($foodName) < 2) {
        json_response(['success' => false, 'message' => 'Food item name is required.'], 422);
    }
    if (!in_array($category, food_categories(), true)) {
        json_response(['success' => false, 'message' => 'Please select a valid food category.'], 422);
    }
    if (mb_strlen($desc) < 5) {
        json_response(['success' => false, 'message' => 'Please provide a brief food description.'], 422);
    }
    if ($qty <= 0) {
        json_response(['success' => false, 'message' => 'Quantity available must be greater than zero.'], 422);
    }
    if ($unit === '') {
        json_response(['success' => false, 'message' => 'Please select or enter a unit of measurement.'], 422);
    }
    if (!$prepDt || !$expDt) {
        json_response(['success' => false, 'message' => 'Valid preparation and expiry date/times are required.'], 422);
    }
    if ($expDt <= $prepDt) {
        json_response(['success' => false, 'message' => 'Expiry date and time must be later than preparation date and time.'], 422);
    }
    if ($expDt <= new DateTimeImmutable('now')) {
        json_response(['success' => false, 'message' => 'Food expiry time must be in the future (safe consumption period).'], 422);
    }
    if ($storage === '' || mb_strlen($address) < 5 || $city === '' || !validate_mobile_number($contact)) {
        json_response(['success' => false, 'message' => 'Please verify storage conditions, pickup address, city, and valid contact number.'], 422);
    }

    $uploadedPath = null;
    if (!empty($_FILES['food_image']) && $_FILES['food_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $upload = handle_file_upload(
            $_FILES['food_image'],
            UPLOAD_FOOD_DIR,
            'uploads/food',
            [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ],
            MAX_FOOD_IMAGE_BYTES,
            'food'
        );
        if (!$upload['success']) {
            json_response(['success' => false, 'message' => $upload['error']], 422);
        }
        $uploadedPath = $upload['path'];
    }

    if ($action === 'create') {
        $ref = generate_reference('RP-DON');
        $stmt = $pdo->prepare('
            INSERT INTO FoodDonations (
                reference_number, donor_id, food_name, category, description,
                total_quantity, remaining_quantity, unit, preparation_datetime,
                expiry_datetime, storage_conditions, pickup_address, city,
                donor_contact, image_path, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $ref,
            $donorId,
            $foodName,
            $category,
            $desc,
            $qty,
            $qty,
            $unit,
            $prepDt->format('Y-m-d H:i:s'),
            $expDt->format('Y-m-d H:i:s'),
            $storage,
            $address,
            $city,
            $contact,
            $uploadedPath,
            'Available',
        ]);
        $newId = (int)$pdo->lastInsertId();

        json_response([
            'success'     => true,
            'message'     => "Food donation listed successfully! Reference: {$ref}",
            'donation_id' => $newId,
            'reference'   => $ref,
            'redirect'    => url('my_donations.php'),
        ], 201);
    }

    // Update existing donation
    $donationId = (int)($_POST['donation_id'] ?? 0);
    $existingStmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? AND donor_id = ? LIMIT 1');
    $existingStmt->execute([$donationId, $donorId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        json_response(['success' => false, 'message' => 'Donation listing not found or access denied.'], 404);
    }
    if (in_array($existing['status'], ['Completed', 'Removed'], true)) {
        json_response(['success' => false, 'message' => 'Completed or removed listings cannot be edited.'], 422);
    }

    $allocatedQty = (float)$existing['total_quantity'] - (float)$existing['remaining_quantity'];
    if ($qty < $allocatedQty) {
        json_response([
            'success' => false,
            'message' => sprintf(
                'Total quantity cannot be less than the already allocated quantity (%s).',
                format_qty($allocatedQty, $existing['unit'])
            ),
        ], 422);
    }

    $newRemaining = max(0, $qty - $allocatedQty);
    $finalImage = $uploadedPath ?? $existing['image_path'];

    $upd = $pdo->prepare('
        UPDATE FoodDonations
        SET food_name = ?, category = ?, description = ?, total_quantity = ?,
            remaining_quantity = ?, unit = ?, preparation_datetime = ?, expiry_datetime = ?,
            storage_conditions = ?, pickup_address = ?, city = ?, donor_contact = ?,
            image_path = ?
        WHERE donation_id = ? AND donor_id = ?
    ');
    $upd->execute([
        $foodName,
        $category,
        $desc,
        $qty,
        $newRemaining,
        $unit,
        $prepDt->format('Y-m-d H:i:s'),
        $expDt->format('Y-m-d H:i:s'),
        $storage,
        $address,
        $city,
        $contact,
        $finalImage,
        $donationId,
        $donorId,
    ]);

    recalculate_donation_status($pdo, $donationId);

    json_response([
        'success'  => true,
        'message'  => 'Food donation updated successfully.',
        'redirect' => url('my_donations.php'),
    ]);
}

if ($action === 'delete') {
    $donationId = (int)($_POST['donation_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? AND donor_id = ? LIMIT 1');
    $stmt->execute([$donationId, $donorId]);
    $don = $stmt->fetch();

    if (!$don) {
        json_response(['success' => false, 'message' => 'Donation not found or permission denied.'], 404);
    }

    $activeTx = $pdo->prepare("SELECT COUNT(*) FROM DonationTransactions WHERE donation_id = ? AND transaction_status = 'In Progress'");
    $activeTx->execute([$donationId]);
    if ((int)$activeTx->fetchColumn() > 0) {
        json_response(['success' => false, 'message' => 'Cannot remove a donation while an approved collection is in progress.'], 409);
    }

    try {
        $pdo->beginTransaction();

        $pendingReqs = $pdo->prepare("SELECT request_id, recipient_id FROM CollectionRequests WHERE donation_id = ? AND status = 'Pending'");
        $pendingReqs->execute([$donationId]);
        foreach ($pendingReqs->fetchAll() as $pr) {
            $pdo->prepare("UPDATE CollectionRequests SET status = 'Rejected', donor_remarks = 'Listing removed by donor.', reviewed_at = NOW() WHERE request_id = ?")
                ->execute([(int)$pr['request_id']]);
            create_notification(
                $pdo,
                (int)$pr['recipient_id'],
                'Donation Listing Removed',
                "The listing '{$don['food_name']}' ({$don['reference_number']}) was removed by the donor.",
                'requests.php'
            );
        }

        $hasHistory = $pdo->prepare('SELECT COUNT(*) FROM CollectionRequests WHERE donation_id = ?');
        $hasHistory->execute([$donationId]);
        if ((int)$hasHistory->fetchColumn() > 0) {
            $pdo->prepare("UPDATE FoodDonations SET status = 'Removed' WHERE donation_id = ?")->execute([$donationId]);
        } else {
            $pdo->prepare('DELETE FROM FoodDonations WHERE donation_id = ?')->execute([$donationId]);
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => 'Food donation listing removed successfully.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['success' => false, 'message' => 'Failed to remove donation listing.'], 500);
    }
}

json_response(['success' => false, 'message' => 'Invalid donation action.'], 400);
