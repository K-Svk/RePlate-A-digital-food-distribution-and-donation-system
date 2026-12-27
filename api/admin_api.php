<?php
/**
 * Administrator Portal API: Stats, User Management, NGO Verification, Moderation & Complaints
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role('admin');
$pdo = get_db_connection();
sync_expired_donations($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'stats';
    if ($action !== 'stats') {
        json_response(['success' => false, 'message' => 'Invalid GET action.'], 400);
    }

    // Monthly donations & redistributed quantities (last 6 months)
    $monthlyStmt = $pdo->query("
        SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
               DATE_FORMAT(created_at, '%b %Y') AS label,
               COUNT(*) AS total_listings,
               COALESCE(SUM(total_quantity), 0) AS total_listed_qty,
               COALESCE(SUM(total_quantity - remaining_quantity), 0) AS redistributed_qty
        FROM FoodDonations
        WHERE status <> 'Removed'
          AND created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
        GROUP BY ym, label
        ORDER BY ym ASC
    ");
    $monthly = $monthlyStmt->fetchAll();

    // Category breakdown
    $catStmt = $pdo->query("
        SELECT category, COUNT(*) AS cnt, COALESCE(SUM(total_quantity), 0) AS qty
        FROM FoodDonations
        WHERE status <> 'Removed'
        GROUP BY category
        ORDER BY cnt DESC
    ");
    $categories = $catStmt->fetchAll();

    // Request status breakdown
    $reqStmt = $pdo->query("
        SELECT status, COUNT(*) AS cnt
        FROM CollectionRequests
        GROUP BY status
    ");
    $requests = $reqStmt->fetchAll();

    json_response([
        'success'    => true,
        'monthly'    => $monthly,
        'categories' => $categories,
        'requests'   => $requests,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!verify_csrf_token($csrf)) {
    json_response(['success' => false, 'message' => 'Invalid security token.'], 403);
}

$action = $_POST['action'] ?? '';
$adminId = (int)$admin['user_id'];

if ($action === 'verify_ngo') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $notes = sanitize_text($_POST['verification_notes'] ?? '');

    if (!in_array($decision, ['verified', 'rejected'], true)) {
        json_response(['success' => false, 'message' => 'Invalid verification decision.'], 422);
    }

    $stmt = $pdo->prepare("SELECT u.user_id, u.full_name, rp.organisation_name FROM Users u INNER JOIN RecipientProfiles rp ON rp.user_id = u.user_id WHERE u.user_id = ? AND u.user_type = 'ngo' LIMIT 1");
    $stmt->execute([$userId]);
    $ngo = $stmt->fetch();

    if (!$ngo) {
        json_response(['success' => false, 'message' => 'NGO profile not found.'], 404);
    }

    $pdo->prepare('
        UPDATE RecipientProfiles
        SET verification_status = ?, verification_notes = ?, verified_by = ?, verified_at = NOW()
        WHERE user_id = ?
    ')->execute([$decision, $notes ?: null, $adminId, $userId]);

    $title = $decision === 'verified' ? 'NGO Verification Approved!' : 'NGO Verification Rejected';
    $msg   = $decision === 'verified'
        ? 'Your NGO account has been verified by an administrator. You can now submit food collection requests.'
        : 'Your NGO verification was rejected. Reason: ' . ($notes ?: 'Please review your organisation details.');

    create_notification($pdo, $userId, $title, $msg, 'profile.php');

    json_response(['success' => true, 'message' => "NGO status updated to {$decision}."]);
}

if ($action === 'update_user_status') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    if ($userId === $adminId) {
        json_response(['success' => false, 'message' => 'You cannot suspend or alter your own active admin status here.'], 422);
    }
    if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
        json_response(['success' => false, 'message' => 'Invalid account status.'], 422);
    }

    $pdo->prepare('UPDATE Users SET status = ? WHERE user_id = ?')->execute([$status, $userId]);
    json_response(['success' => true, 'message' => "User status updated to {$status}."]);
}

if ($action === 'add_user') {
    $fullName = sanitize_text($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = sanitize_text($_POST['phone'] ?? '');
    $address  = sanitize_multiline($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $userType = $_POST['user_type'] ?? '';
    $status   = $_POST['status'] ?? 'active';

    if (mb_strlen($fullName) < 2 || !validate_email_address($email) || !validate_mobile_number($phone) || mb_strlen($address) < 5 || strlen($password) < 8) {
        json_response(['success' => false, 'message' => 'Please complete all fields with valid details (password min 8 chars).'], 422);
    }
    if (!in_array($userType, ['donor', 'ngo', 'recipient', 'admin'], true) || !in_array($status, ['active', 'pending', 'suspended'], true)) {
        json_response(['success' => false, 'message' => 'Invalid user type or status.'], 422);
    }

    $dup = $pdo->prepare('SELECT user_id FROM Users WHERE email = ? LIMIT 1');
    $dup->execute([$email]);
    if ($dup->fetch()) {
        json_response(['success' => false, 'message' => 'Email address is already registered.'], 409);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('
            INSERT INTO Users (full_name, email, phone, address, password_hash, user_type, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ')->execute([$fullName, $email, $phone, $address, password_hash($password, PASSWORD_DEFAULT), $userType, $status]);
        $newId = (int)$pdo->lastInsertId();

        $orgName = sanitize_text($_POST['organisation_name'] ?? '') ?: $fullName;
        $city    = sanitize_text($_POST['city'] ?? '');

        if ($userType === 'donor') {
            $pdo->prepare('INSERT INTO DonorProfiles (user_id, donor_category, organisation_name, default_pickup_address, city) VALUES (?, ?, ?, ?, ?)')
                ->execute([$newId, 'restaurant', $orgName, $address, $city ?: null]);
        } elseif ($userType === 'ngo' || $userType === 'recipient') {
            $ver = ($userType === 'ngo') ? 'verified' : 'not_required';
            $pdo->prepare('INSERT INTO RecipientProfiles (user_id, organisation_name, organisation_type, verification_status, verified_by, verified_at, city) VALUES (?, ?, ?, ?, ?, NOW(), ?)')
                ->execute([$newId, $orgName, $userType === 'ngo' ? 'ngo' : 'individual', $ver, $userType === 'ngo' ? $adminId : null, $city ?: null]);
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => "User {$fullName} created successfully."], 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['success' => false, 'message' => 'Failed to create user.'], 500);
    }
}

if ($action === 'update_user') {
    $userId   = (int)($_POST['user_id'] ?? 0);
    $fullName = sanitize_text($_POST['full_name'] ?? '');
    $phone    = sanitize_text($_POST['phone'] ?? '');
    $address  = sanitize_multiline($_POST['address'] ?? '');
    $status   = $_POST['status'] ?? 'active';

    if ($userId <= 0 || mb_strlen($fullName) < 2 || !validate_mobile_number($phone) || mb_strlen($address) < 5) {
        json_response(['success' => false, 'message' => 'Invalid user update fields.'], 422);
    }
    if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
        json_response(['success' => false, 'message' => 'Invalid status.'], 422);
    }
    if ($userId === $adminId && $status !== 'active') {
        json_response(['success' => false, 'message' => 'Cannot deactivate your own active admin account.'], 422);
    }

    $pdo->prepare('UPDATE Users SET full_name = ?, phone = ?, address = ?, status = ? WHERE user_id = ?')
        ->execute([$fullName, $phone, $address, $status, $userId]);

    json_response(['success' => true, 'message' => 'User details updated successfully.']);
}

if ($action === 'remove_donation') {
    $donationId = (int)($_POST['donation_id'] ?? 0);
    $reason     = sanitize_text($_POST['reason'] ?? 'Removed by administrator for policy/safety review.');

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? FOR UPDATE');
        $stmt->execute([$donationId]);
        $don = $stmt->fetch();

        if (!$don) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Donation listing not found.'], 404);
        }

        $pdo->prepare("UPDATE FoodDonations SET status = 'Removed' WHERE donation_id = ?")->execute([$donationId]);

        $pendingReqs = $pdo->prepare("SELECT request_id, recipient_id FROM CollectionRequests WHERE donation_id = ? AND status = 'Pending'");
        $pendingReqs->execute([$donationId]);
        foreach ($pendingReqs->fetchAll() as $pr) {
            $pdo->prepare("UPDATE CollectionRequests SET status = 'Rejected', donor_remarks = ?, reviewed_at = NOW() WHERE request_id = ?")
                ->execute([$reason, (int)$pr['request_id']]);
            create_notification($pdo, (int)$pr['recipient_id'], 'Listing Removed by Admin', "Listing {$don['food_name']} ({$don['reference_number']}) was removed.", 'requests.php');
        }

        create_notification($pdo, (int)$don['donor_id'], 'Listing Removed by Admin', "Your listing {$don['food_name']} ({$don['reference_number']}) was removed. Reason: {$reason}", 'my_donations.php');

        $pdo->commit();
        json_response(['success' => true, 'message' => 'Food donation listing removed by administrator.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['success' => false, 'message' => 'Failed to remove donation listing.'], 500);
    }
}

if ($action === 'update_complaint') {
    $complaintId = (int)($_POST['complaint_id'] ?? 0);
    $status      = $_POST['status'] ?? '';
    $adminNotes  = sanitize_multiline($_POST['admin_notes'] ?? '');

    if (!in_array($status, ['Open', 'In Review', 'Resolved', 'Dismissed'], true)) {
        json_response(['success' => false, 'message' => 'Invalid complaint status.'], 422);
    }

    $stmt = $pdo->prepare('SELECT * FROM Complaints WHERE complaint_id = ? LIMIT 1');
    $stmt->execute([$complaintId]);
    $cmp = $stmt->fetch();
    if (!$cmp) {
        json_response(['success' => false, 'message' => 'Complaint ticket not found.'], 404);
    }

    $pdo->prepare('UPDATE Complaints SET status = ?, admin_notes = ?, resolved_by = ? WHERE complaint_id = ?')
        ->execute([$status, $adminNotes ?: null, $adminId, $complaintId]);

    create_notification(
        $pdo,
        (int)$cmp['reporter_id'],
        'Complaint Ticket Updated',
        "Ticket {$cmp['ticket_number']} ({$cmp['subject']}) is now marked as {$status}.",
        'complaints.php'
    );

    json_response(['success' => true, 'message' => "Complaint {$cmp['ticket_number']} updated to {$status}."]);
}

json_response(['success' => false, 'message' => 'Invalid admin action.'], 400);
