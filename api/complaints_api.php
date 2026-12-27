<?php
/**
 * Complaints & Issue Reporting API
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!verify_csrf_token($csrf)) {
    json_response(['success' => false, 'message' => 'Invalid security token.'], 403);
}

$user = require_login();
$pdo = get_db_connection();
$action = $_POST['action'] ?? '';

if ($action === 'create') {
    $subject    = sanitize_text($_POST['subject'] ?? '');
    $category   = trim($_POST['category'] ?? 'Other');
    $donationId = isset($_POST['donation_id']) && $_POST['donation_id'] !== '' ? (int)$_POST['donation_id'] : null;
    $desc       = sanitize_multiline($_POST['description'] ?? '');

    $allowedCats = ['Food Quality', 'No Show / Delay', 'Misleading Listing', 'Account / Verification', 'Platform Issue', 'Other'];
    if (!in_array($category, $allowedCats, true)) {
        $category = 'Other';
    }

    if (mb_strlen($subject) < 4) {
        json_response(['success' => false, 'message' => 'Please enter a descriptive subject (at least 4 characters).'], 422);
    }
    if (mb_strlen($desc) < 10) {
        json_response(['success' => false, 'message' => 'Please describe the issue in at least 10 characters.'], 422);
    }

    if ($donationId !== null) {
        $chk = $pdo->prepare('SELECT donation_id FROM FoodDonations WHERE donation_id = ? LIMIT 1');
        $chk->execute([$donationId]);
        if (!$chk->fetch()) {
            $donationId = null;
        }
    }

    $ticket = generate_reference('RP-CMP');
    $stmt = $pdo->prepare('
        INSERT INTO Complaints (ticket_number, reporter_id, donation_id, subject, category, description, status)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$ticket, (int)$user['user_id'], $donationId, $subject, $category, $desc, 'Open']);

    $admins = $pdo->query("SELECT user_id FROM Users WHERE user_type = 'admin' AND status = 'active'")->fetchAll();
    foreach ($admins as $adm) {
        create_notification(
            $pdo,
            (int)$adm['user_id'],
            'New Issue Reported',
            "{$user['full_name']} submitted ticket {$ticket}: {$subject}.",
            'admin.php?tab=complaints'
        );
    }

    json_response([
        'success' => true,
        'message' => "Issue submitted successfully. Ticket reference: {$ticket}",
        'ticket'  => $ticket,
    ], 201);
}

json_response(['success' => false, 'message' => 'Invalid complaint action.'], 400);
